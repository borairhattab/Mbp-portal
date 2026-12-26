// ==UserScript==
// @name         Portal → LabPortalen (förbered remisser)
// @namespace    https://minablodprover.se/
// @version      0.5.1
// @description  Förbereder remisser i LabPortalen (Synlab och Unilabs) från portalen: söker patienten, skapar remiss, väljer labb, skriver remisskommentaren och lägger till NIPT (eller, för Provitalia-ordrar, gruppen Provitalia-vikt). Skickar eller sparar ALDRIG remissen: du kontrollerar och trycker själv.
// @match        https://minablodprover.se/portal/*
// @match        https://www.minablodprover.se/portal/*
// @match        https://login.labportalen.se/*
// @match        https://eremiss3.infosolutions.se/*
// @run-at       document-start
// @grant        GM_setValue
// @grant        GM_getValue
// @grant        GM_deleteValue
// @grant        GM_addValueChangeListener
// @grant        unsafeWindow
// ==/UserScript==

/*
 * Så fungerar det
 * ---------------
 * 1. Portalen: knappen "LabPortalen" (bredvid Giddir) skickar BARA personnumret med
 *    window.postMessage (inom samma sida). Skriptet sparar det i Tampermonkeys eget lager (högst 45 minuter).
 * 2. LabPortalen (login.labportalen.se): en ruta nere till höger visar nästa steg. Du klickar "Skapa remiss till Synlab".
 *    Skriptet söker patienten, trycker Skapa remiss → (snabbvalet för dig själv) → OK.
 *    Finns patienten inte stannar det och ber dig trycka "Mot folkbokföringen" + "Spara" själv, sedan "Fortsätt".
 * 3. Remissformuläret (eremiss3.infosolutions.se, en iframe): väljer labb, skriver remisskommentaren och
 *    dubbelklickar NIPT (Provitalia-ordrar: gruppen Provitalia-vikt, och längd/vikt fylls i om portalen skickat dem). Sedan STOPPAR det. Du kontrollerar och trycker Spara/Skicka själv.
 * 4. Tillbaka på patientsidan frågar rutan "Skickade du remissen?" och erbjuder nästa labb.
 *
 * Skriptet trycker aldrig på någon knapp i formuläret (inte Spara, inte Skicka). Inget skickas till någon server.
 * Personnumret raderas när båda remisserna är klara, eller när du trycker Avbryt i rutan.
 */
(function () {
  'use strict';

  var VERSION = '0.5.1';
  var DEBUG = true;                                  // true = lite extra spår i webbläsarens konsol
  var KEY = 'mbp_lp_state';
  var TTL_MS = 45 * 60 * 1000;                       // personnumret gäller i 45 minuter (två remisser tar tid)
  // Vilken sorts remiss portalen vill ha (payload.kind). Äldre portal utan kind = nipt.
  //   group     = namnet på noden i trädet "Grupper" som dubbelklickas (egna grupper i LabPortalen)
  //   labs      = vilka labb som får en remiss, i ordning (båda labben, som NIPT)
  //   expect    = hur många analyser gruppen förväntas ge i "Valda analyser" (bara en kontroll, ingen spärr); expectBy = per labb
  //   bodyLabs  = labb som kräver längd/vikt (Unilabs: eGFR absolut). Synlabs grupp saknar eGFR och har inga sådana krav.
  var KINDS = {
    nipt:       { label: 'NIPT',            comment: 'Provio/Galenius/Niptonline',      group: 'nipt',            labs: ['synlab', 'unilabs'], eget: true,  body: false, expect: 0 },
    provitalia: { label: 'Provitalia-vikt', comment: 'Provio/Galenius/Minablodprover',  group: 'provitalia-vikt', labs: ['synlab', 'unilabs'], eget: false, body: true,  expect: 11,
                  expectBy: { synlab: 10, unilabs: 11 }, bodyLabs: ['unilabs'] }
  };
  function kindOf(st) { return KINDS[st && st.kind] || KINDS.nipt; }
  // Ordningen remisserna görs i. value = alternativet i rullistan "Mottagare" (select#lbxLaboratory).
  var LABS = [
    { key: 'synlab',  name: 'Synlab',  value: '1' },
    { key: 'unilabs', name: 'Unilabs', value: '12' }
  ];
  var FORM_HOST = 'eremiss3.infosolutions.se';
  var PATIENT_URL = 'https://login.labportalen.se/patient?pID=';   // labportalens egen adress för en patient (12 siffror)
  var SEARCH_WAIT_MS = 5000;                         // så länge sökningen får ta innan patienten anses saknas

  var host = location.hostname;
  if (host === 'minablodprover.se' || host === 'www.minablodprover.se') portalSide();
  else if (host === 'login.labportalen.se') { if (window.top === window) labTop(); }
  else if (host === FORM_HOST) { if (window.top !== window) formSide(); }

  /* ------------------------------------------------------------------ */
  /* Gemensamma hjälpare                                                 */
  /* ------------------------------------------------------------------ */
  function log(m) { if (DEBUG && window.console) console.log('[LabPortalen-skript ' + VERSION + '] ' + m); }
  function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }
  function norm(s) { return String(s || '').replace(/\s+/g, ' ').trim().toLowerCase(); }
  function digits(s) { return String(s || '').replace(/\D/g, ''); }
  function visible(e) { return !!(e && (e.offsetWidth || e.offsetHeight || e.getClientRects().length)); }

  function load() {
    var raw = GM_getValue(KEY, '');
    if (!raw) return null;
    try {
      var st = JSON.parse(raw);
      if (!st || !st.exp || st.exp < Date.now() || !st.pnr) { GM_deleteValue(KEY); return null; }
      return st;
    } catch (e) { GM_deleteValue(KEY); return null; }
  }
  function save(st) { st.exp = Date.now() + TTL_MS; GM_setValue(KEY, JSON.stringify(st)); }
  function clear() { GM_deleteValue(KEY); }

  // Personnummer → 12 siffror (ÅÅÅÅMMDDNNNN). 10 siffror: sekel gissas så att datumet inte ligger i framtiden.
  function toPnr12(raw) {
    var d = digits(raw);
    if (d.length === 12) return d;
    if (d.length === 10) {
      var yy = parseInt(d.slice(0, 2), 10), cur = new Date().getFullYear() % 100;
      return String(yy > cur ? 1900 + yy : 2000 + yy) + d.slice(2);
    }
    return '';
  }

  /* Skriv värdet så att Blazor/WebForms märker det (samma händelser som när man skriver själv). */
  function setValue(el, v) {
    var proto = el.tagName === 'TEXTAREA' ? window.HTMLTextAreaElement.prototype : window.HTMLInputElement.prototype;
    var setter = Object.getOwnPropertyDescriptor(proto, 'value').set;
    el.focus();
    setter.call(el, v);
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('keyup', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
    el.dispatchEvent(new Event('blur', { bubbles: true }));
  }

  function waitFor(fn, ms) {
    var end = Date.now() + ms;
    return new Promise(function (resolve) {
      (function poll() {
        var r = null;
        try { r = fn(); } catch (e) { r = null; }
        if (r) return resolve(r);
        if (Date.now() > end) return resolve(null);
        setTimeout(poll, 150);
      })();
    });
  }

  /* Liten ruta nere till höger. Bara textContent används (aldrig innerHTML). */
  function makeBox(side) {
    var box = document.createElement('div');
    box.setAttribute('role', 'status');
    box.style.cssText = 'position:fixed;' + (side || 'right') + ':20px;bottom:20px;z-index:2147483647;max-width:360px;padding:12px 14px;' +
      'background:#1b2b2e;color:#fff;font:600 13px/1.45 -apple-system,Helvetica,Arial,sans-serif;border-radius:12px;' +
      'box-shadow:0 12px 36px -10px rgba(0,0,0,.5);display:none';
    var lastKey = '';
    // Klick på rutans text flyttar den åt andra hållet, så den aldrig täcker en knapp i LabPortalen.
    var curSide = side || 'right';
    box.title = 'Klicka på texten för att flytta rutan';
    box.addEventListener('click', function (ev) {
      if (ev.target && ev.target.closest && ev.target.closest('button')) return;
      var other = curSide === 'right' ? 'left' : 'right';
      box.style[curSide] = ''; box.style[other] = '20px'; curSide = other;
    });
    function mount() { var p = document.body || document.documentElement; if (p && !box.parentNode) p.appendChild(box); }
    return {
      // lines: texter. buttons: [{label, fn}]. key: samma nyckel = rendera inte om (knappar ska inte bytas mitt i ett klick).
      set: function (lines, buttons, key) {
        key = key || lines.join('|') + '#' + (buttons || []).map(function (b) { return b.label; }).join('|');
        mount();
        box.style.display = 'block';
        if (key === lastKey) return;
        lastKey = key;
        while (box.firstChild) box.removeChild(box.firstChild);
        lines.forEach(function (l, i) {
          var d = document.createElement('div');
          d.textContent = l;
          if (i > 0) d.style.cssText = 'font-weight:500;margin-top:3px;opacity:.9';
          box.appendChild(d);
        });
        if (buttons && buttons.length) {
          var row = document.createElement('div');
          row.style.cssText = 'display:flex;gap:8px;flex-wrap:wrap;margin-top:10px';
          buttons.forEach(function (b) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.textContent = b.label;
            btn.style.cssText = 'cursor:pointer;border:0;border-radius:8px;padding:7px 12px;font:700 12.5px -apple-system,Helvetica,Arial,sans-serif;' +
              (b.secondary ? 'background:#3a4c4f;color:#fff' : 'background:#2fbf8f;color:#06231a');
            btn.addEventListener('click', function (ev) { ev.preventDefault(); ev.stopPropagation(); b.fn(); });
            row.appendChild(btn);
          });
          box.appendChild(row);
        }
      },
      hide: function () { box.style.display = 'none'; lastKey = ''; }
    };
  }

  /* ------------------------------------------------------------------ */
  /* Portalsidan: tar emot personnumret                                  */
  /* ------------------------------------------------------------------ */
  function portalSide() {
    function mark() {
      if (document.documentElement) { document.documentElement.setAttribute('data-mbp-lp-script', VERSION); return true; }
      return false;
    }
    if (!mark()) { var t = setInterval(function () { if (mark()) clearInterval(t); }, 20); }

    var page = (typeof unsafeWindow !== 'undefined') ? unsafeWindow : window;
    var lastAt = 0;

    // "Finns labportalen redan öppen i någon flik?": portalen skickar en ping, en öppen labportalen-flik svarar via det
    // delade lagret (GM_addValueChangeListener, inte tidsstyrt, så det fungerar även i bakgrundsflikar), och svaret
    // läggs som attributet data-mbp-lp-pong på <html> där portalen kan läsa det.
    try {
      GM_addValueChangeListener('mbp_lp_pong', function (name, oldV, newV, remote) {
        if (!remote) return;
        try { document.documentElement.setAttribute('data-mbp-lp-pong', String(JSON.parse(newV).id)); } catch (e) { /* ignoreras */ }
      });
    } catch (e) { log('GM_addValueChangeListener saknas: ' + (e && e.message)); }

    function onMessage(ev) {
      var d = ev.data;
      if (d && d.source === 'mbp-portal' && d.type === 'labportalen-ping' && (ev.source === window || ev.source === page) && ev.origin === location.origin) {
        var pid = String(d.payload && d.payload.id || '').slice(0, 40);
        if (pid) GM_setValue('mbp_lp_ping', JSON.stringify({ id: pid, t: Date.now() }));
        return;
      }
      if (!d || d.source !== 'mbp-portal' || d.type !== 'labportalen-fill') return;
      if (Date.now() - lastAt < 300) return;
      lastAt = Date.now();
      var why = null, pnr = '', kind = 'nipt', heightCm = '', weightKg = '';
      if (ev.source !== window && ev.source !== page) why = 'avsändaren är inte portalsidan själv';
      else if (ev.origin !== location.origin) why = 'fel ursprung (' + ev.origin + ')';
      else {
        pnr = toPnr12(d.payload && d.payload.personnummer); if (!pnr) why = 'personnumret saknas eller är ogiltigt';
        if (d.payload && d.payload.kind === 'provitalia') kind = 'provitalia';
        // Längd (cm) och vikt (kg) för eGFR (Provitalia). Bara rimliga tal sparas; annars fyller du i dem själv.
        var h = parseFloat(String(d.payload && d.payload.heightCm || '').replace(',', '.')), w = parseFloat(String(d.payload && d.payload.weightKg || '').replace(',', '.'));
        if (h >= 50 && h <= 250) heightCm = String(Math.round(h));
        if (w >= 10 && w <= 400) weightKg = String(Math.round(w * 10) / 10);   // punkt som decimaltecken (LabPortalen godtar inte komma)
      }
      var b = makeBox('left');
      if (why) {
        log('meddelandet avvisades: ' + why);
        b.set(['LabPortalen-skriptet avvisade uppgifterna: ' + why]);
      } else {
        save({ pnr: pnr, kind: kind, heightCm: heightCm, weightKg: weightKg, done: [], active: null, stage: null });
        b.set([GM_getValue(KEY, '') ? 'LabPortalen-skriptet tog emot personnumret ✓' : 'LabPortalen-skriptet kunde INTE spara personnumret']);
      }
      setTimeout(b.hide, 4000);
    }
    window.addEventListener('message', onMessage, false);
    if (page !== window) page.addEventListener('message', onMessage, false);
  }

  /* ------------------------------------------------------------------ */
  /* LabPortalen (toppsidan, Blazor/MudBlazor)                           */
  /* ------------------------------------------------------------------ */
  function labTop() {
    // Svarar när portalen frågar om labportalen redan är öppen (se portalSide).
    try {
      GM_addValueChangeListener('mbp_lp_ping', function (name, oldV, newV, remote) {
        if (!remote) return;
        try { GM_setValue('mbp_lp_pong', JSON.stringify({ id: JSON.parse(newV).id, t: Date.now() })); } catch (e) { /* ignoreras */ }
      });
    } catch (e) { log('GM_addValueChangeListener saknas: ' + (e && e.message)); }

    var box = makeBox('right');
    var running = false;
    var status = '';
    var paused = '';                                  // text när skriptet väntar på dig

    function labByKey(k) { return LABS.filter(function (l) { return l.key === k; })[0] || null; }
    function labsFor(st) { var ks = kindOf(st).labs; return LABS.filter(function (l) { return ks.indexOf(l.key) >= 0; }); }
    function nextLab(st) { return labsFor(st).filter(function (l) { return st.done.indexOf(l.key) < 0; })[0] || null; }

    // Personnumret i patientens rubrik ("19 860408-5319 Namn"), som 12 siffror. Tom sträng om ingen patient visas.
    function headerPnr() {
      var m = (document.body ? document.body.innerText : '').match(/\b(\d{2})\s(\d{6})-(\d{4})\b/);
      return m ? digits(m[0]) : '';
    }
    function buttonByText(root, text, anyCase) {
      var want = norm(text);
      var all = (root || document).querySelectorAll('button');
      for (var i = 0; i < all.length; i++) {
        if (norm(all[i].textContent) === want && visible(all[i]) && !all[i].disabled) return all[i];
      }
      return null;
    }
    function dialogWith(text) {
      var ds = document.querySelectorAll('.mud-dialog');
      for (var i = 0; i < ds.length; i++) if (norm(ds[i].innerText).indexOf(norm(text)) >= 0 && visible(ds[i])) return ds[i];
      return null;
    }
    function searchDialog() {
      var ds = document.querySelectorAll('.mud-dialog');
      for (var i = 0; i < ds.length; i++) {
        if (!visible(ds[i])) continue;
        if (buttonByText(ds[i], 'Lägg upp ny patient') && buttonByText(ds[i], 'Sök')) return ds[i];
      }
      return null;
    }
    function formIframe() {
      var fs = document.querySelectorAll('iframe');
      for (var i = 0; i < fs.length; i++) if ((fs[i].src || '').indexOf(FORM_HOST) >= 0) return fs[i];
      return null;
    }
    function userStep(msg) { var e = new Error(msg); e.userStep = true; return e; }

    /* 1. Se till att patienten är vald.
     * Labportalen laddar om HELA sidan när man söker (adressen blir /patient?pID=ÅÅÅÅMMDDNNNN), och då dör en pågående körning.
     * Därför går skriptet direkt till den adressen och fortsätter av sig självt när sidan laddats (stage 'nav').
     * Sökrutan används bara som reserv (t.ex. om patienten inte finns och ska läggas upp). */
    function patientReady(st) { return headerPnr() === st.pnr && !!buttonByText(document, 'Skapa remiss'); }

    async function ensurePatient(st) {
      if (patientReady(st)) return;
      if (!st.navTried) {
        st.navTried = true; st.stage = 'nav'; save(st);
        status = 'Öppnar patienten …';
        var ne = new Error('navigerar'); ne.navigating = true;
        location.href = PATIENT_URL + st.pnr;
        throw ne;
      }
      // Sidan har laddats om till patientens adress: vänta tills patientens rubrik och "Skapa remiss" visas.
      status = 'Väntar på patienten …';
      if (await waitFor(function () { return patientReady(st); }, 12000)) return;

      // Reserv: sökrutan.
      status = 'Söker patienten …';
      var dlg = searchDialog();
      if (!dlg) {
        var sb = buttonByText(document, 'Sök patient');
        if (sb) sb.click();
        else {
          var tabs = document.querySelectorAll('[role=tab]');
          for (var i = 0; i < tabs.length; i++) if (norm(tabs[i].textContent) === 'patientöversikt') { tabs[i].click(); break; }
        }
        dlg = await waitFor(searchDialog, 6000);
      }
      if (!dlg) throw userStep('Hittar inte sökrutan. Tryck på Sök patient själv och sök, sedan Fortsätt.');
      var inp = dlg.querySelector('input[type=text]');
      if (!inp) throw userStep('Hittar inte fältet för Patient ID. Skriv personnumret själv och tryck Sök, sedan Fortsätt.');
      setValue(inp, st.pnr);
      await sleep(300);
      var go = buttonByText(dlg, 'Sök');
      if (!go) throw userStep('Hittar inte Sök-knappen. Tryck Sök själv och sedan Fortsätt.');
      var s1 = load(); if (s1) { s1.stage = 'nav'; save(s1); }   // sidan kan laddas om här: då fortsätter skriptet självt
      go.click();
      if (await waitFor(function () { return patientReady(st) && !searchDialog(); }, SEARCH_WAIT_MS)) return;
      var again = searchDialog();
      var add = again && buttonByText(again, 'Lägg upp ny patient');
      if (add) {
        add.click();
        throw userStep('Patienten finns inte hos er än. Tryck "Mot folkbokföringen" och sedan "Spara", och tryck därefter Fortsätt här.');
      }
      throw userStep('Patienten hittades inte. Hitta patienten själv och tryck Fortsätt.');
    }

    /* 2. Skapa remiss → som mig själv → OK.
     * LabPortalen 4.0.13 (2026-12-03) gav dialogen ny titel och döpte om snabbvalsknappen "Skapa remiss som mig själv".
     * Därför matchas dialogen på sin form (en OK-knapp + ordet remittent/själv) och knappen på ordalydelse med flera varianter. */
    function remittentDialog() {
      var ds = document.querySelectorAll('.mud-dialog');
      for (var i = 0; i < ds.length; i++) {
        if (!visible(ds[i]) || searchDialog() === ds[i]) continue;
        var t = norm(ds[i].innerText);
        if (buttonByText(ds[i], 'OK') && (t.indexOf('remittent') >= 0 || t.indexOf('själv') >= 0 || t.indexOf('remiss') >= 0)) return ds[i];
      }
      return null;
    }
    function selfButton(d) {
      var bs = d.querySelectorAll('button'), best = null;
      for (var i = 0; i < bs.length; i++) {
        if (!visible(bs[i]) || bs[i].disabled) continue;
        var t = norm(bs[i].textContent);
        if (t === 'ok' || t === 'avbryt' || t === 'stäng') continue;
        if (/(mig|dig|sig|mej)\s+själv|för mig|för sig|egen remiss|som mig|eget namn|i eget|egna namn/.test(t)) return bs[i];
        if (!best && t.indexOf('själv') >= 0) best = bs[i];
      }
      return best;
    }
    function buttonList(d) {
      var out = [], bs = d.querySelectorAll('button');
      for (var i = 0; i < bs.length; i++) if (visible(bs[i])) out.push('"' + norm(bs[i].textContent) + '"');
      return out.join(', ');
    }
    async function createReferral() {
      var b = buttonByText(document, 'Skapa remiss');
      if (!b) throw userStep('Hittar inte knappen "Skapa remiss". Gå till patientsidan och tryck Fortsätt.');
      b.click();
      var d = await waitFor(remittentDialog, 6000);
      if (!d) throw userStep('Dialogen för ny remiss öppnades inte. Tryck Skapa remiss själv och sedan Fortsätt.');
      // Har dialogen redan en vald remittent (eller ett förifyllt val) räcker det att trycka OK.
      var me = selfButton(d);
      if (me) {
        me.click();
        await sleep(400);
        if (formIframe()) return;                      // snabbvalet kan numera skapa remissen direkt
      } else if (norm(d.innerText).indexOf('vald remittent') < 0) {
        throw userStep('Hittar inte knappen för att skapa remissen i ditt eget namn. Tryck den själv, tryck OK och sedan Fortsätt. (Knappar: ' + buttonList(d) + ')');
      }
      var ok = await waitFor(function () { var dd = remittentDialog() || d; return buttonByText(dd, 'OK'); }, 4000);
      if (!ok) throw userStep('Hittar inte OK-knappen. Tryck OK själv.');
      ok.click();
      var fr = await waitFor(formIframe, 15000);
      if (!fr) throw userStep('Remissformuläret öppnades inte. Kontrollera och tryck Fortsätt.');
    }

    async function runLab(lab, resume) {
      if (running) return;
      running = true; paused = '';
      try {
        var st = load();
        if (!st) return;
        st.active = lab.key; st.stage = 'running'; st.filledAt = null;
        if (!resume) st.navTried = false;            // nytt försök från användaren: gå via adressen igen vid behov
        save(st);
        status = 'Letar upp patienten …';
        await ensurePatient(st);
        status = 'Skapar remiss för ' + lab.name + ' …';
        await createReferral();
        st = load(); if (!st) return;
        st.stage = 'form'; save(st);                  // formuläret (iframen) tar över härifrån
      } catch (e) {
        if (e && e.navigating) return;                // sidan laddas om; skriptet fortsätter då av sig självt
        if (e && e.userStep) {
          var s2 = load(); if (s2) { s2.stage = 'paused'; save(s2); }
          paused = e.message;
        } else {
          log('fel: ' + (e && e.message));
          paused = 'Något gick fel i skriptet (' + ((e && e.message) || 'okänt fel') + '). Gör steget själv och tryck Fortsätt.';
          var s3 = load(); if (s3) { s3.stage = 'paused'; save(s3); }
        }
      } finally { running = false; }
    }

    function cancel() { clear(); running = false; paused = ''; box.hide(); }

    function tick() {
      var st = load();
      if (!st) { box.hide(); return; }
      var cancelBtn = { label: 'Avbryt', secondary: true, fn: cancel };

      if (st.active) {
        var lab = labByKey(st.active);
        if (running) { box.set(['LabPortalen: ' + status], [cancelBtn], 'run:' + status); return; }
        if (st.stage === 'nav') {                      // sidan laddas om / har just laddats om: skriptet fortsätter självt
          box.set(['LabPortalen: öppnar patienten …'], [
            { label: 'Fortsätt', fn: function () { runLab(lab); } }, cancelBtn
          ], 'nav:' + lab.key);
          return;
        }
        if (st.stage === 'paused') {
          box.set(['LabPortalen: ' + (paused || 'Skriptet väntar på dig.')], [
            { label: 'Fortsätt', fn: function () { runLab(lab); } }, cancelBtn
          ], 'paused:' + paused);
          return;
        }
        if (st.stage === 'form') {
          if (formIframe()) {
            box.set(['Remiss till ' + lab.name + ': ' + (st.filledAt ? 'ifylld ✓' : 'fyller i …'),
                     st.filledAt ? 'Kontrollera och tryck Spara/Skicka själv.' : 'Rör ingenting i formuläret än.'], [cancelBtn], 'form:' + !!st.filledAt);
          } else {
            box.set(['Skickade du remissen till ' + lab.name + '?'], [
              { label: 'Ja, den är skickad', fn: function () {
                  var s = load(); if (!s) return;
                  s.done.push(lab.key); s.active = null; s.stage = null; save(s);
                } },
              { label: 'Nej, gör om', secondary: true, fn: function () {
                  var s = load(); if (!s) return;
                  s.active = null; s.stage = null; save(s);
                } },
              cancelBtn
            ], 'asked:' + lab.key);
          }
          return;
        }
        // stage 'running' men ingen körning pågår (sidan laddades om): låt användaren starta om
        box.set(['LabPortalen: avbrutet steg för ' + lab.name], [
          { label: 'Fortsätt', fn: function () { runLab(lab); } }, cancelBtn
        ], 'stale:' + lab.key);
        return;
      }

      var next = nextLab(st);
      if (!next) {
        box.set([labsFor(st).length > 1 ? 'Båda remisserna är klara ✓' : 'Remissen är klar ✓', 'Bocka av ' + (labsFor(st).length > 1 ? 'dem' : 'den') + ' i portalen när du vill.'], [
          { label: 'Stäng', fn: cancel }
        ], 'alldone');
        return;
      }
      var doneTxt = st.done.length ? ' (klart: ' + st.done.map(function (k) { return labByKey(k).name; }).join(', ') + ')' : '';
      box.set(['LabPortalen: redo' + (st.kind === 'provitalia' ? ' (' + kindOf(st).label + ')' : '') + doneTxt], [
        { label: 'Skapa remiss till ' + next.name, fn: function () { runLab(next); } }, cancelBtn
      ], 'ready:' + next.key + ':' + st.done.length);
    }

    setInterval(tick, 500);

    // Sidan laddades om av labportalen (sökning/direktadress) mitt i en körning: fortsätt av sig självt.
    var st0 = load();
    if (st0 && st0.active && st0.stage === 'nav' && labByKey(st0.active)) {
      var resumeLab = labByKey(st0.active);
      var go = function () { setTimeout(function () { runLab(resumeLab, true); }, 800); };
      if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', go); else go();
    }
  }

  /* ------------------------------------------------------------------ */
  /* Remissformuläret (iframe, ASP.NET WebForms + Telerik)               */
  /* ------------------------------------------------------------------ */
  function formSide() {
    var box = makeBox('left');
    var changing = false;
    var attempts = 0, lastDbl = 0;
    var finished = false;

    // Noden med gruppens namn i trädet "Grupper" (NIPT, Provitalia-vikt …). Hela namnet måste stämma (ingen delmatchning).
    function findGroup(name) {
      var root = document.getElementById('blankett1_rtvorggroups') || document.getElementById('divorggroups');
      if (!root) return null;
      var spans = root.querySelectorAll('.rtTemplate > span');
      for (var i = 0; i < spans.length; i++) if (norm(spans[i].textContent) === norm(name)) return spans[i];
      return null;
    }
    // Nodens plats bland trädets översta noder (för Telerik-API:et). -1 om den inte ligger överst.
    function topIndex(node) {
      var li = node.closest ? node.closest('li') : null, ul = li && li.parentNode, root = document.getElementById('blankett1_rtvorggroups');
      if (!li || !ul || !root || ul.parentNode !== root) return -1;
      var n = 0, c = ul.children;
      for (var i = 0; i < c.length; i++) { if (c[i] === li) return n; if (c[i].tagName === 'LI') n++; }
      return -1;
    }
    var page = (typeof unsafeWindow !== 'undefined') ? unsafeWindow : window;
    var diag = [];
    var qWaitStart = 0;

    // Hela musförloppet (som när man klickar själv), med koordinater.
    function mouseSeq(el) {
      var r = el.getBoundingClientRect();
      var o = { bubbles: true, cancelable: true, button: 0, clientX: Math.round(r.left + r.width / 2), clientY: Math.round(r.top + r.height / 2) };
      function fire(type, detail) { var p = {}; for (var k in o) p[k] = o[k]; p.detail = detail; el.dispatchEvent(new MouseEvent(type, p)); }
      fire('mouseover', 0); fire('mousedown', 1); fire('mouseup', 1); fire('click', 1);
      fire('mousedown', 2); fire('mouseup', 2); fire('click', 2); fire('dblclick', 2);
    }
    // Samma förlopp men utfört av sidans egen JavaScript-värld (om Tampermonkeys sandlåda är problemet).
    function mouseSeqInPage(target) {
      target.setAttribute('data-mbp-lp-target', '1');
      var code = '(function(){var n=document.querySelector("[data-mbp-lp-target]");if(!n)return;n.removeAttribute("data-mbp-lp-target");' +
        'var r=n.getBoundingClientRect();var x=Math.round(r.left+r.width/2),y=Math.round(r.top+r.height/2);' +
        'function f(t,d){n.dispatchEvent(new MouseEvent(t,{bubbles:true,cancelable:true,button:0,detail:d,clientX:x,clientY:y}));}' +
        'f("mouseover",0);f("mousedown",1);f("mouseup",1);f("click",1);f("mousedown",2);f("mouseup",2);f("click",2);f("dblclick",2);})();';
      var sc = document.createElement('script');
      sc.textContent = code;
      (document.head || document.documentElement).appendChild(sc);
      sc.parentNode.removeChild(sc);
    }
    // Telerik-trädets eget API: markera noden och anropa sidans dubbelklickshanterare.
    function telerikDouble(idx) {
      try {
        var tree = page.$find && page.$find('blankett1_rtvorggroups');
        if (!tree) return 'API: inget trädobjekt';
        if (idx < 0) return 'API: noden ligger inte överst i trädet';
        var node = tree.get_nodes().getNode(idx);
        node.select();
        var ev = tree.get_events(), list = ev._list || {}, names = Object.keys(list).filter(function (k) { return /dbl|double/i.test(k); });
        names.forEach(function (n) { var h = ev.getHandler(n); if (h) h(tree, new page.Telerik.Web.UI.RadTreeNodeEventArgs(node, null)); });
        return names.length ? 'API: ' + names.join(',') : 'API: ingen dubbelklickshanterare (' + Object.keys(list).join(',') + ')';
      } catch (e) { return 'API-fel: ' + (e && e.message); }
    }
    function addGroup(node, attempt, label) {
      var how;
      if (attempt === 1) { mouseSeq(node); how = 'musförlopp på texten'; }
      else if (attempt === 2) { mouseSeq(node.parentNode); how = 'musförlopp på noden'; }
      else if (attempt === 3) { mouseSeqInPage(node); how = 'musförlopp i sidans värld'; }
      else { how = telerikDouble(topIndex(node)); }
      diag.push(attempt + ': ' + how);
      log(label + ', försök ' + attempt + ' (' + how + ')');
    }

    // Frågor under analyserna som kräver svar (Provitalia: Pt-Kroppslängd (cm) och Pt-Kroppsvikt (kg) för eGFR).
    // Raden hittas på frågetexten; svaret är en textruta (input eller textarea) i samma rad.
    function findAnswerBox(labelPart) {
      var rows = document.querySelectorAll('tr');
      for (var i = 0; i < rows.length; i++) {
        if (rows[i].querySelector('tr')) continue;    // bara den innersta raden
        if (norm(rows[i].textContent).indexOf(labelPart) < 0) continue;
        var b = rows[i].querySelector('textarea, input[type=text], input:not([type])');
        if (b) return b;
      }
      return null;
    }

    // "Har patienten med sig eget provmaterial?" (visas när NIPT är tillagd). Returnerar select-elementet.
    function findProvmaterial() {
      // Säkrast: id/namn slutar på "ddl_EGET PROVMATERIAL" (t.ex. rg1_ctl00_ctl04_ddl_EGET PROVMATERIAL).
      var byId = document.querySelectorAll('select');
      for (var j = 0; j < byId.length; j++) {
        if (/ddl_eget provmaterial$/i.test(byId[j].id || '') || /ddl_eget provmaterial$/i.test(byId[j].name || '')) return byId[j];
      }
      var rows = document.querySelectorAll('tr');
      for (var i = 0; i < rows.length; i++) {
        if (rows[i].querySelector('tr')) continue;    // bara den innersta raden
        if (norm(rows[i].textContent).indexOf('har patienten med sig eget provmaterial') < 0) continue;
        var s = rows[i].querySelector('select');
        if (s) return s;
      }
      return null;
    }
    // Unilabs har samma fråga som en textruta (rg1_ctl00_ctl04_tb_EGETKIT): där skrivs "Ja".
    function findEgetKit() {
      var all = document.querySelectorAll('textarea');
      for (var i = 0; i < all.length; i++) if (/tb_egetkit$/i.test(all[i].id || '') || /tb_egetkit$/i.test(all[i].name || '')) return all[i];
      return null;
    }
    function pickJa(s) {
      for (var i = 0; i < s.options.length; i++) {
        if (norm(s.options[i].textContent) !== 'ja') continue;
        if (s.selectedIndex !== i) {
          s.selectedIndex = i;
          s.dispatchEvent(new Event('input', { bubbles: true }));
          s.dispatchEvent(new Event('change', { bubbles: true }));
        }
        return true;
      }
      return false;
    }

    function step() {
      if (finished) return;
      var st = load();
      if (!st || !st.active || st.stage !== 'form' || st.filledAt) return;
      var lab = LABS.filter(function (l) { return l.key === st.active; })[0];
      var sel = document.getElementById('lbxLaboratory');
      if (!lab || !sel) return;                       // inte remissformuläret (t.ex. en annan sida i iframen)

      // Skydd: står ett annat personnummer i formulärets rubrik gör vi ingenting.
      var m = (document.body ? document.body.innerText : '').match(/\b(\d{2})\s(\d{6})-(\d{4})\b/);
      if (m && digits(m[0]) !== st.pnr) {
        finished = true;
        box.set(['LabPortalen-skriptet stoppade: formuläret gäller en annan patient än den som skickades från portalen.']);
        return;
      }

      // 1. Labb först (ändringen laddar om formuläret, och då börjar skriptet om här).
      if (sel.value !== lab.value) {
        if (changing) return;
        changing = true;
        box.set(['Väljer ' + lab.name + ' …']);
        var setter = Object.getOwnPropertyDescriptor(window.HTMLSelectElement.prototype, 'value').set;
        setter.call(sel, lab.value);
        sel.dispatchEvent(new Event('change', { bubbles: true }));   // kör sidans egen onchange (postback)
        setTimeout(function () { changing = false; }, 8000);
        return;
      }
      if (changing) return;

      // 2. Remisskommentaren (skrivs bara om fältet är tomt: eget innehåll skrivs aldrig över).
      var kind = kindOf(st);
      var ta = document.getElementById('txtComment');
      if (ta && !ta.value.trim()) setValue(ta, kind.comment);

      // 3. Gruppen (NIPT eller Provitalia-vikt): dubbelklick på noden i Grupper tills den är tillagd
      //    (analyser finns i Valda analyser / frågorna visas).
      var lbx = document.getElementById('blankett1_lbxSelected');
      if (!lbx) return;
      var q = kind.eget ? findProvmaterial() : null, kit = kind.eget ? findEgetKit() : null;
      if (lbx.options.length === 0 && !q && !kit) {
        if (Date.now() - lastDbl < 2500) return;
        if (attempts >= 4) {
          finished = true;
          box.set(['Kunde inte lägga till ' + kind.label + ' automatiskt.', 'Dubbelklicka "' + kind.label + '" i Grupper själv (kommentaren är ifylld).',
                   'Felsökning: ' + (diag.join(' | ') || 'ingen')]);
          return;
        }
        var node = findGroup(kind.group);
        if (!node) return;                            // trädet har inte laddats än
        attempts++; lastDbl = Date.now();
        addGroup(node, attempts, kind.label);
        return;
      }

      // 4a. NIPT: eget provmaterial ska alltid vara Ja. Synlab: rullista (Ja väljs). Unilabs: textruta (Ja skrivs, bara om den är tom).
      var qNote = '';
      if (kind.eget) {
        if (!q && !kit) {
          if (!qWaitStart) qWaitStart = Date.now();
          if (Date.now() - qWaitStart < 10000) return; // vänta på att frågorna visas
          qNote = 'kontrollera själv (frågan hittades inte)';
        } else if (q) {
          qNote = pickJa(q) ? 'Ja' : 'kontrollera själv (svaret "Ja" saknas)';
        } else {
          if (!kit.value.trim()) setValue(kit, 'Ja');
          qNote = norm(kit.value) === 'ja' ? 'Ja' : 'kontrollera själv (rutan har annat innehåll)';
        }
      }

      // 4b. Provitalia: eGFR kräver längd (cm) och vikt (kg). Fylls i om portalen skickade dem, annars lämnas rutorna tomma
      //     (de är obligatoriska: du skriver själv). Befintligt innehåll skrivs aldrig över.
      var bodyNote = '';
      if (kind.body && (!kind.bodyLabs || kind.bodyLabs.indexOf(lab.key) >= 0)) {
        var hb = findAnswerBox('kroppslängd'), wb = findAnswerBox('kroppsvikt');
        if (!hb || !wb) {
          if (!qWaitStart) qWaitStart = Date.now();
          if (Date.now() - qWaitStart < 10000) return; // vänta på att frågorna visas
          bodyNote = 'frågorna om längd och vikt hittades inte: fyll i dem själv';
        } else {
          if (!hb.value.trim() && st.heightCm) setValue(hb, st.heightCm);
          if (!wb.value.trim() && st.weightKg) setValue(wb, st.weightKg);
          bodyNote = (hb.value.trim() && wb.value.trim())
            ? 'längd ' + hb.value.trim() + ' cm och vikt ' + wb.value.trim() + ' kg ifyllda'
            : 'FYLL I längd och vikt själv (obligatoriska för eGFR)';
        }
      }

      // 5. Klart: stanna här.
      finished = true;
      st.filledAt = Date.now(); save(st);
      var commentOk = ta && ta.value.trim() === kind.comment;
      var n = lbx.options.length;
      var exp = (kind.expectBy && kind.expectBy[lab.key]) || kind.expect;
      var cnt = exp && n !== exp ? ' (' + n + ' analyser, väntade ' + exp + ': kontrollera gruppen)' : (n ? ' (' + n + ' analyser)' : '');
      box.set(['Remiss till ' + lab.name + ' är ifylld ✓',
               'Kommentar: ' + (commentOk ? 'ifylld' : 'kontrollera (har ett annat innehåll)') + ' · ' + kind.label + ': tillagd' + cnt +
                 (kind.eget ? ' · Eget provmaterial: ' + qNote : '') + (bodyNote ? ' · ' + bodyNote : ''),
               'Kontrollera och tryck Spara/Skicka själv.']);
    }

    setInterval(step, 600);
  }
})();

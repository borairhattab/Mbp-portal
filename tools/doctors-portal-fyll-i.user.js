// ==UserScript==
// @name         Portal → Doctors Portal (fyll i patient)
// @namespace    https://minablodprover.se/
// @version      1.4.0
// @description  Fyller i patientens uppgifter från hälsodeklarationen i Doctors Portal (Geneplanet). Fyller aldrig i ja/nej-frågor, bekräftar ingenting och sparar aldrig: du kontrollerar och trycker själv Lägg till patient.
// @match        https://minablodprover.se/portal/*
// @match        https://www.minablodprover.se/portal/*
// @match        https://doctors.geneplanet.com/*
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
 * 1. I portalen: när du klickar "Fyll i Doctors Portal" i hälsodeklarationens fönster skickar portalen
 *    uppgifterna med window.postMessage (bara inom samma sida). Skriptet sparar dem tillfälligt i
 *    Tampermonkeys eget lager (högst 5 minuter).
 * 2. I Doctors Portal (Lägg till patient): skriptet väntar tills fälten finns (de visas när du valt paket,
 *    t.ex. Basic), fyller i dem, raderar uppgifterna direkt efteråt och visar en ruta med resultatet.
 *    Finns inga sparade uppgifter gör skriptet INGENTING.
 *
 * Inget skickas till någon server. Skriptet trycker aldrig på något annat än att skriva i fälten.
 * Ja/nej-frågorna, kön, antal foster och rutan "Jag bekräftar…" lämnas åt dig.
 *
 * Anpassa vid behov (överst nedan).
 */
(function () {
  'use strict';

  var KEY = 'mbp_doctors_pending';
  var TTL_MS = 5 * 60 * 1000;          // sparade uppgifter gäller i 5 minuter (tid för inloggning + val av paket)
  var VERSION = '1.4.0';
  var DEBUG = true;                    // true = små statusrutor. Sätt false när allt fungerar.

  // Datumformat per fält: 'dmy' = DD.MM.ÅÅÅÅ, 'mdy' = MM.DD.ÅÅÅÅ. Doctors Portal vill ha dag först i alla datumfält
  // (MM.DD.ÅÅÅÅ gav "Födelsedatum är ogiltigt" 2026-11-02). Byt här om något fält skulle kräva annat.
  var DATE_ORDER = { birthday: 'dmy', dueDate: 'dmy', dateOfLastUltrasoundScan: 'dmy', sampleDate: 'dmy' };
  var DATE_SEP = '.';

  // Datumfälten skrivs tecken för tecken (som när du skriver själv). Att klistra in hela datumet på en gång gjorde att
  // sidan bytte året mot innevarande år (1998 -> 2026). Sätt false för att prova den gamla metoden.
  var DATE_TYPING = true;
  var TYPE_DELAY_MS = 25;

  // Doctors Portal tolkar inskrivna datum med formatet DD.MM.ÅÅÅÅ i den svenska versionen. Bokstaven Å är ingen årssymbol, så
  // året du skriver ignoreras och innevarande år används (på engelska, DD.MM.YYYY, fungerar det). Därför väljs datumet i
  // kalendern (som du själv gör): öppna kalendern, välj år, välj månad, klicka dagen. Inskrivning är reserv.
  var DATE_CALENDAR = true;

  // Personnummer i fältet "Personnummer (används som lösenord…)":
  // '10' = ÅÅMMDDNNNN (10 siffror, inga bindestreck), 'asis' = exakt som patienten skrev,
  // '12' = ÅÅÅÅMMDDNNNN, '12dash' = ÅÅÅÅMMDD-NNNN, '10dash' = ÅÅMMDD-NNNN
  var PNR_FORMAT = '10';

  // "Tidigare screeningtest" sätts alltid till detta, oavsett vad patienten svarat i hälsodeklarationen.
  var SCREENING_ALWAYS = 'Inget test utfört';

  // Provtagningsdatumets textfält saknar id: det är det första datumfältet utan id (placeholder DD.MM.ÅÅÅÅ).
  function findSampleDate() {
    var time = document.querySelector('input[type=time]');
    var all = [].slice.call(document.querySelectorAll('input'));
    var i = time ? all.indexOf(time) : -1;
    if (i > 0 && all[i - 1].type === 'text' && !all[i - 1].id) return all[i - 1];       // datumfältet står precis före tidsfältet
    return [].filter.call(document.querySelectorAll('input[type=text][placeholder="DD.MM.ÅÅÅÅ"]'), function (e) { return !e.id; })[0] || null;
  }
  function numberNoId(n) {
    return [].filter.call(document.querySelectorAll('input[type=number]'), function (e) { return !e.id && !e.name; })[n] || null;
  }
  function findSampleTime() { return document.querySelector('input[type=time]'); }

  // Fält i Doctors Portal: id (eller rubrik / egen sökning när id saknas), vilket värde, typ.
  var FIELDS = [
    { id: 'firstName',                label: 'Patientnamn',                  key: 'first_name' },
    { id: 'lastName',                 label: 'Efternamn',                    key: 'last_name' },
    { id: 'documentNumber',           label: 'Personnummer',                 key: 'pnr' },
    { id: 'birthday',                 label: 'Födelsedatum',                 key: 'birthday',   date: true, ord: 'birthday' },
    { id: 'phone',                    label: 'Telefon',                      key: 'phone' },
    { id: 'email',                    label: 'E-post',                       key: 'email' },
    { id: 'height',                   label: 'Längd (cm)',                   key: 'height_cm' },
    { id: 'weight',                   label: 'Vikt (kg)',                    key: 'weight_kg' },
    { id: 'dueDate',                  label: 'Beräknat förlossningsdatum',   key: 'edd',        date: true, ord: 'dueDate' },
    { id: 'dateOfLastUltrasoundScan', label: 'Senaste ultraljud',            key: 'last_ultrasound_date', date: true, ord: 'dateOfLastUltrasoundScan' },
    { id: 'priorScreeningTestType',   label: 'Tidigare screeningtest',       key: 'screening', select: true },
    { find: findSampleDate,           label: 'Provtagningsdatum',            key: 'sampling_date', date: true, ord: 'sampleDate' },
    { find: findSampleTime,           label: 'Provtagningstid',              key: 'sampling_time' },
    { text: 'Antal graviditeter (Gravida)', label: 'Antal graviditeter (Gravida)', key: 'gravida', find: function () { return numberNoId(0) || findByLabel('Antal graviditeter (Gravida)'); } },
    { text: 'Antal födslar (Para)',         label: 'Antal födslar (Para)',         key: 'para',    find: function () { return numberNoId(1) || findByLabel('Antal födslar (Para)'); } }
  ];

  var typing = false;                                      // bara ett fält skrivs åt gången (fokus flyttas)

  var host = location.hostname;
  if (host === 'minablodprover.se' || host === 'www.minablodprover.se') { portalSide(); }
  else if (host === 'doctors.geneplanet.com') { doctorsSide(); }

  function ready(fn) {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn); else fn();
  }
  function log(m) { if (DEBUG && window.console) console.log('[Doctors-skript ' + VERSION + '] ' + m); }

  /* ------------------------------------------------------------------ */
  /* Portalsidan                                                         */
  /* ------------------------------------------------------------------ */
  function portalSide() {
    function mark() {
      if (document.documentElement) { document.documentElement.setAttribute('data-mbp-doctors-script', VERSION); return true; }
      return false;
    }
    if (!mark()) { var t = setInterval(function () { if (mark()) clearInterval(t); }, 20); }

    var page = (typeof unsafeWindow !== 'undefined') ? unsafeWindow : window;
    var lastAt = 0;
    function onMessage(ev) {
      var d = ev.data;
      if (!d || d.source !== 'mbp-portal' || d.type !== 'doctors-fill') return;
      if (Date.now() - lastAt < 300) return;
      lastAt = Date.now();
      var why = null;
      if (ev.source !== window && ev.source !== page) why = 'avsändaren är inte portalsidan själv';
      else if (ev.origin !== location.origin) why = 'fel ursprung (' + ev.origin + ')';
      var p = why ? null : clean(d.payload);
      if (!why && !p) why = 'uppgifterna var ogiltiga eller tomma';
      if (why) {
        log('meddelandet avvisades: ' + why);
        if (DEBUG) { var tr = showToast(['Doctors-skriptet avvisade uppgifterna: ' + why], 'left'); setTimeout(tr.remove, 9000); }
        return;
      }
      GM_setValue(KEY, JSON.stringify({ exp: Date.now() + TTL_MS, p: p }));
      if (DEBUG) {
        var ok = !!GM_getValue(KEY, '');
        var t2 = showToast([ok ? 'Doctors-skriptet tog emot uppgifterna ✓' : 'Doctors-skriptet kunde INTE spara uppgifterna'], 'left');
        setTimeout(t2.remove, 4000);
      }
    }
    window.addEventListener('message', onMessage, false);
    if (page !== window) page.addEventListener('message', onMessage, false);
  }

  function str(v, max) {
    return (typeof v === 'string' || typeof v === 'number' ? String(v) : '').replace(/[\u0000-\u001f\u007f]/g, ' ').trim().slice(0, max || 120);
  }
  function iso(v) { v = str(v, 10); return /^\d{4}-\d{2}-\d{2}$/.test(v) ? v : ''; }

  function clean(src) {
    if (!src || typeof src !== 'object') return null;
    var out = {
      first_name: str(src.first_name), last_name: str(src.last_name),
      phone: str(src.phone, 40), email: str(src.email),
      height_cm: str(src.height_cm, 6), weight_kg: str(src.weight_kg, 6),
      personnummer: str(src.personnummer, 20),
      edd: iso(src.edd), last_ultrasound_date: iso(src.last_ultrasound_date),
      sampling_date: iso(src.sampling_date),
      sampling_time: /^\d{2}:\d{2}$/.test(str(src.sampling_time, 5)) ? str(src.sampling_time, 5) : '',
      gravida: str(src.gravida, 3), para: str(src.para, 3)
    };
    if (!out.first_name && !out.last_name) return null;
    return out;
  }

  /* ------------------------------------------------------------------ */
  /* Värden                                                              */
  /* ------------------------------------------------------------------ */
  // Födelsedatum (ÅÅÅÅ-MM-DD) ur personnummer. 10 siffror: sekel gissas så att datumet inte ligger i framtiden.
  function birthFromPnr(pnr) {
    var d = (pnr || '').replace(/\D/g, '');
    var y, m, day;
    if (d.length === 12) { y = d.slice(0, 4); m = d.slice(4, 6); day = d.slice(6, 8); }
    else if (d.length === 10) {
      var yy = parseInt(d.slice(0, 2), 10);
      var cur = new Date().getFullYear() % 100;
      y = String((yy > cur ? 1900 : 2000) + yy); m = d.slice(2, 4); day = d.slice(4, 6);
    } else return '';
    var dd = parseInt(day, 10);
    if (dd > 60) day = ('0' + (dd - 60)).slice(-2);          // samordningsnummer
    return y + '-' + m + '-' + day;
  }

  function fmtPnr(pnr) {
    var d = (pnr || '').replace(/\D/g, '');
    if (PNR_FORMAT === 'asis' || (d.length !== 10 && d.length !== 12)) return pnr || '';
    if (PNR_FORMAT === '10') return d.slice(-10);
    var b = birthFromPnr(pnr);
    var tail = d.slice(-4), ymd = b.replace(/-/g, '');
    if (PNR_FORMAT === '12') return ymd + tail;
    if (PNR_FORMAT === '12dash') return ymd + '-' + tail;
    if (PNR_FORMAT === '10dash') return ymd.slice(2) + '-' + tail;
    return pnr;
  }

  function fmtDate(isoDate, order) {
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(isoDate || '');
    if (!m) return '';
    return (order === 'mdy' ? [m[2], m[3], m[1]] : [m[3], m[2], m[1]]).join(DATE_SEP);
  }

  function valueFor(f, d) {
    if (f.key === 'birthday') return fmtDate(birthFromPnr(d.personnummer), DATE_ORDER.birthday);
    if (f.key === 'pnr') return fmtPnr(d.personnummer);
    if (f.key === 'screening') return SCREENING_ALWAYS;
    if (f.date) return fmtDate(d[f.key], DATE_ORDER[f.ord]);
    return d[f.key] || '';
  }

  /* ------------------------------------------------------------------ */
  /* Doctors Portal-sidan                                                */
  /* ------------------------------------------------------------------ */
  function readPending() {
    var raw = GM_getValue(KEY, '');
    if (!raw) return null;
    var st = null;
    try { st = JSON.parse(raw); } catch (e) { st = null; }
    if (!st || !st.exp || st.exp < Date.now() || !st.p) { GM_deleteValue(KEY); return null; }
    return st;
  }

  function doctorsSide() {
    if (window.top !== window) return;                    // bara huvudsidan
    var running = false;
    function begin(st) { if (running || !st) return; running = true; fillFlow(st); }

    var st0 = readPending();
    log('aktivt på ' + location.pathname + ', uppgifter väntar: ' + (st0 ? 'ja' : 'nej'));
    if (st0) { begin(st0); return; }
    if (typeof GM_addValueChangeListener === 'function') {
      GM_addValueChangeListener(KEY, function (name, oldV, newV) {
        if (!newV) return;
        try { var s2 = JSON.parse(newV); if (s2 && s2.exp > Date.now() && s2.p) begin(s2); } catch (e) { /* ignorera */ }
      });
    }
    var polls = 0;
    var poll = setInterval(function () {
      var s3 = readPending();
      if (s3) { clearInterval(poll); begin(s3); return; }
      if (++polls >= 12) clearInterval(poll);              // ca 4 sekunder; därefter bara lyssnaren
    }, 350);
  }

  function fillFlow(st) {
    var data = st.p;
    var toast = null, attempts = 0, formSeen = false;
    var results = {};                                      // label -> {wanted, ok, note}
    var settleAt = 0, rewrote = false;                     // efter ifyllnad: vänta lite, kolla att sidan inte ändrat fälten

    ready(function () {
      toast = showToast(['Doctors Portal: väntar på formuläret … välj paket (t.ex. Basic) om det inte redan är valt.']);
      var timer = setInterval(function () {
        attempts++;
        var firstName = document.getElementById('firstName');
        if (firstName && visible(firstName)) {
          formSeen = true;
          fillAll(data, results);
          var wanted = Object.keys(results).filter(function (k) { return results[k].wanted; });
          var allOk = wanted.length > 0 && wanted.every(function (k) { return results[k].ok || ((results[k].tries || 0) >= 4 && !results[k].typing); });   // klart när allt är ifyllt eller försöken är slut
          if ((allOk || attempts > 12 + 40) && !settleAt) settleAt = Date.now() + 1500;
          if (settleAt && Date.now() >= settleAt && !typing) {
            if (!rewrote) {                                // 1:a kontrollen: skriv om fält som sidan ändrat
              rewrote = true;
              if (recheck(data, results, true)) { settleAt = Date.now() + 900; return; }
            }
            clearInterval(timer);
            recheck(data, results, false);                 // slutkontroll: rapportera vad fälten faktiskt visar
            finish();
            return;
          }
        }
        if (Date.now() > st.exp) { clearInterval(timer); finish(); }
      }, 400);
    });

    function finish() {
      GM_deleteValue(KEY);                                 // uppgifterna ska inte ligga kvar
      var lines = [];
      if (!formSeen) {
        lines.push('Hittade inte formuläret innan tiden gick ut. Uppgifterna är raderade; klicka "Fyll i Doctors Portal" i portalen igen.');
      } else {
        var keys = Object.keys(results).filter(function (k) { return results[k].wanted; });
        var okN = keys.filter(function (k) { return results[k].ok; }).length;
        lines.push('Fyllde i ' + okN + ' av ' + keys.length + ' fält. Kontrollera allt, särskilt datumen. Gör ja/nej-frågorna och bekräftelsen själv.');
        keys.forEach(function (k) {
          var r = results[k];
          if (!r.ok) lines.push('✗ ' + k + (r.note ? ' (' + r.note + ')' : ''));
        });
        lines.push('Datumformat: födelsedatum och förlossningsdatum ' + (DATE_ORDER.birthday === 'mdy' ? 'MM.DD.ÅÅÅÅ' : 'DD.MM.ÅÅÅÅ') +
          ', ultraljud ' + (DATE_ORDER.dateOfLastUltrasoundScan === 'mdy' ? 'MM.DD.ÅÅÅÅ' : 'DD.MM.ÅÅÅÅ') + '.');
      }
      if (toast) toast.update(lines);
      setTimeout(function () { if (toast) toast.remove(); }, 30000);
    }
  }

  function fillAll(data, results) {
    FIELDS.forEach(function (f) {
      var value = valueFor(f, data);
      var r = results[f.label] || (results[f.label] = { wanted: !!value, ok: false, note: '' });
      if (!value || r.ok) return;                           // redan ifyllt: rör det inte igen (så att dina egna ändringar inte skrivs över)
      var el = elFor(f);
      if (!el || !visible(el)) { r.note = 'hittades inte'; return; }
      if (f.select) { r.ok = setSelect(el, value); if (!r.ok) r.note = 'alternativet "' + value + '" finns inte i listan'; return; }
      if (el.value && (f.date ? (el.value === value || el.value === r.accepted) : digits(el.value) === digits(value))) { r.ok = true; return; }
      if (f.date && (DATE_CALENDAR || DATE_TYPING)) {       // ett fält i taget (fokus och kalender kan bara användas av ett)
        if (typing || r.typing || (r.tries || 0) >= 4) return;
        var attempt = r.tries = (r.tries || 0) + 1;
        var iso = isoFor(f, data);
        function check(tr) {
          r.typing = false; typing = false;
          // kalendern är facit: visar fältet rätt datum (samma siffror) godtas det, även om sidan formaterar det annorlunda
          r.ok = el.value === value || (useCal && digits(el.value) === digits(value));
          if (r.ok) r.accepted = el.value;
          (r.traces = r.traces || []).push('försök ' + attempt + ': ' + (tr || []).join(' › '));
          if (!r.ok) r.note = 'skrev ' + value + ' men fältet visar ' + (el.value || '(tomt)') + ' [' + r.traces.join(' | ') + ']';
        }
        r.typing = true; typing = true;
        // 1: kalendern. 2: skriv hela datumet. 3: bara siffrorna. 4: hela värdet på en gång.
        var useCal = DATE_CALENDAR && attempt === 1;
        var attemptNo = DATE_CALENDAR ? attempt : attempt + 1;
        if (useCal) { pickViaCalendar(el, iso, check); return; }
        if (attemptNo >= 4 || !DATE_TYPING) { setValue(el, value); setTimeout(function () { check([]); }, 150); return; }
        typeSlow(el, attemptNo === 3 ? value.replace(/\D/g, '') : value, check);
        return;
      }
      setValue(el, value);
      if (f.date && digits(el.value) !== digits(value)) {   // maskerat fält som ignorerade värdet: skriv som tangenttryckningar
        typeInto(el, value);
      }
      r.ok = !!el.value && (!f.date || digits(el.value) === digits(value));
      if (!r.ok) r.note = f.date ? 'fältet tog inte emot datumet' : 'kunde inte fyllas i';
    });
  }

  function elFor(f) { return f.id ? document.getElementById(f.id) : f.find ? f.find() : findByLabel(f.text); }

  /* Kontrollerar att datum/personnummer/tid fortfarande står kvar. fix=true: skriv om det sidan ändrat (returnerar true om något skrevs om).
     fix=false: markera det som inte stämmer som misslyckat, med vad vi skrev och vad fältet visar. */
  function recheck(data, results, fix) {
    var changed = false;
    FIELDS.forEach(function (f) {
      if (!(f.date || f.key === 'pnr' || f.key === 'sampling_time')) return;
      var r = results[f.label];
      if (!r || !r.wanted || !r.ok) return;
      var el = elFor(f), want = valueFor(f, data);
      if (!el || digits(el.value) === digits(want)) return;
      if (fix) { if (f.date && (DATE_CALENDAR || DATE_TYPING)) { r.ok = false; r.tries = 0; } else setValue(el, want); changed = true; }
      else { r.ok = false; r.note = 'skrev ' + want + ' men fältet visar ' + (el.value || '(tomt)'); }
    });
    return changed;
  }

  function isoFor(f, d) { return f.key === 'birthday' ? birthFromPnr(d.personnummer) : (d[f.key] || ''); }

  function setNativeSelect(sel, val) {
    var setter = Object.getOwnPropertyDescriptor(window.HTMLSelectElement.prototype, 'value').set;
    setter.call(sel, val);
    sel.dispatchEvent(new Event('input', { bubbles: true }));
    sel.dispatchEvent(new Event('change', { bubbles: true }));
  }

  /* Väljer datum i kalendern (ng-bootstrap): öppna, årsval, månadsval, klicka dagen. done(spår) när det är klart. */
  function pickViaCalendar(el, iso, done) {
    var trace = [];
    var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso || '');
    if (!m) { done(['ogiltigt datum']); return; }
    var y = String(parseInt(m[1], 10)), mo = String(parseInt(m[2], 10)), dd = String(parseInt(m[3], 10));
    function popup() { return document.querySelector('ngb-datepicker'); }
    function finish() { setTimeout(function () { trace.push('värde: ' + el.value); done(trace); }, 250); }

    el.focus();
    el.click();
    var t0 = Date.now();
    (function waitPopup() {
      var p = popup();
      if (!p) {
        if (Date.now() - t0 > 1800) { trace.push('kalendern öppnades inte'); finish(); return; }
        setTimeout(waitPopup, 80);
        return;
      }
      trace.push('kalender öppen');
      function pick(val, isYear) {
        var cur = popup() || p;
        return [].filter.call(cur.querySelectorAll('select'), function (sl) {
          var big = [].some.call(sl.options, function (o) { return parseInt(o.value, 10) > 31; });
          return big === isYear && [].some.call(sl.options, function (o) { return o.value === val; });
        })[0] || null;
      }
      var ySel = pick(y, true);
      if (!ySel) { trace.push('årsvalet saknar ' + y); finish(); return; }
      setNativeSelect(ySel, y);
      setTimeout(function () {
        var mSel = pick(mo, false);
        if (!mSel) { trace.push('månadsvalet hittades inte'); finish(); return; }
        setNativeSelect(mSel, mo);
        setTimeout(function () {
          var cur = popup() || p;
          var cell = [].filter.call(cur.querySelectorAll('.ngb-dp-day, [role=gridcell]'), function (c) {
            return !c.classList.contains('hidden') && !c.classList.contains('disabled') && !c.querySelector('.outside, .hidden') &&
                   c.textContent.replace(/\s+/g, '') === dd;
          })[0];
          if (!cell) { trace.push('dag ' + dd + ' hittades inte'); finish(); return; }
          cell.click();
          trace.push('klickade dag ' + dd);
          finish();
        }, 150);
      }, 150);
    })();
  }

  /* Rensa fältet och skriv in värdet ett tecken i taget via webbläsarens egen inmatning (samma händelser som när du skriver). */
  function typeSlow(el, v, done, sel) {
    var trace = [];
    el.focus();
    if (sel && el.setSelectionRange) { el.setSelectionRange(sel[0], sel[1]); }       // skriv över en del av värdet
    else {
      if (el.select) el.select();
      try { document.execCommand('delete'); } catch (e) { /* ignorera */ }
      if (el.value) setValue(el, '');
    }
    var i = 0;
    (function step() {
      if (i >= v.length) {
        el.dispatchEvent(new Event('change', { bubbles: true }));
        setTimeout(function () { if (el.blur) el.blur(); setTimeout(function () { trace.push('efter blur: ' + el.value); done(trace); }, 120); }, 60);
        return;
      }
      var ok = false;
      try { ok = document.execCommand('insertText', false, v.charAt(i)); } catch (e) { ok = false; }
      if (!ok) setValue(el, sel ? el.value.slice(0, sel[0]) + v.slice(0, i + 1) : v.slice(0, i + 1));
      trace.push(el.value);
      i++;
      setTimeout(step, TYPE_DELAY_MS);
    })();
  }

  function digits(s) { return String(s || '').replace(/\D/g, ''); }
  function norm(s) { return String(s || '').replace(/\s+/g, ' ').trim().toLowerCase(); }
  function visible(e) { return !!(e && (e.offsetWidth || e.offsetHeight || e.getClientRects().length)); }

  /* Fält utan id: hitta via rubriktexten (gå uppåt tills behållaren har exakt ett inmatningsfält). */
  function ownText(n) { var t = ''; for (var c = n.firstChild; c; c = c.nextSibling) { if (c.nodeType === 3) t += c.nodeValue; } return t; }
  function findByLabel(text) {
    var want = norm(text);
    var nodes = document.querySelectorAll('label, legend, span, div, p');
    for (var i = 0; i < nodes.length; i++) {
      var n = nodes[i];
      if (norm(ownText(n)) !== want || !visible(n)) continue;
      var c = n;
      for (var up = 0; up < 4 && c; up++, c = c.parentElement) {
        var inputs = [].filter.call(c.querySelectorAll('input'), function (x) { return x.type === 'number' || x.type === 'text'; });
        if (inputs.length === 1) return inputs[0];
        if (inputs.length > 1) break;
      }
    }
    return null;
  }

  /* Skriv värdet så att React-formulär märker det (samma som att skriva själv). */
  function setValue(el, v) {
    var proto = el.tagName === 'TEXTAREA' ? window.HTMLTextAreaElement.prototype : window.HTMLInputElement.prototype;
    var setter = Object.getOwnPropertyDescriptor(proto, 'value').set;
    el.focus();
    setter.call(el, v);
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
    el.dispatchEvent(new Event('blur', { bubbles: true }));
    el.dispatchEvent(new Event('focusout', { bubbles: true }));
  }

  /* Reserv för maskerade/datumfält: markera allt och skriv in texten som ett vanligt inmatningshändelseflöde. */
  function typeInto(el, v) {
    el.focus();
    if (el.select) el.select();
    var ok = false;
    try { ok = document.execCommand('insertText', false, v); } catch (e) { ok = false; }
    if (ok) el.dispatchEvent(new Event('blur', { bubbles: true }));
  }

  function setSelect(el, wanted) {
    var w = norm(wanted);
    var opt = [].filter.call(el.options, function (o) { return norm(o.textContent) === w || norm(o.value) === w; })[0] ||
              [].filter.call(el.options, function (o) { return /^(inget|ingen|no test|none)/i.test(o.textContent.trim()); })[0];     // även engelskt gränssnitt
    if (!opt) return false;
    if (el.value === opt.value) return true;
    var setter = Object.getOwnPropertyDescriptor(window.HTMLSelectElement.prototype, 'value').set;
    el.focus();
    setter.call(el, opt.value);
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
    return el.value === opt.value;
  }

  /* Liten ruta längst ned. Använder bara textContent (aldrig innerHTML) för uppgifterna. */
  function showToast(lines, side) {
    var box = document.createElement('div');
    box.setAttribute('role', 'status');
    box.style.cssText = 'position:fixed;' + (side === 'left' ? 'left' : 'right') + ':20px;bottom:20px;z-index:2147483647;max-width:380px;padding:12px 14px;' +
      'background:#1b2b2e;color:#fff;font:600 13px/1.45 -apple-system,Helvetica,Arial,sans-serif;border-radius:12px;' +
      'box-shadow:0 12px 36px -10px rgba(0,0,0,.5)';
    function render(ls) {
      while (box.firstChild) box.removeChild(box.firstChild);
      ls.forEach(function (l, i) {
        var d = document.createElement('div');
        d.textContent = l;
        if (i > 0) d.style.cssText = 'font-weight:500;margin-top:3px;opacity:.9';
        box.appendChild(d);
      });
    }
    render(lines);
    (document.body || document.documentElement).appendChild(box);
    return { update: render, remove: function () { if (box.parentNode) box.parentNode.removeChild(box); } };
  }
})();

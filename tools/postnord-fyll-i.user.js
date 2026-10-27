// ==UserScript==
// @name         Portal → PostNord fraktmall (fyll i)
// @namespace    https://minablodprover.se/
// @version      1.0.4
// @description  Fyller i din PostNord-fraktmall med patientens leveransuppgifter från orderportalen. Sparar eller skickar aldrig något: du kontrollerar och trycker själv Spara.
// @match        https://minablodprover.se/portal/*
// @match        https://www.minablodprover.se/portal/*
// @match        https://portal.postnord.com/shippingtoolpro/*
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
 * 1. På portalsidan: när du klickar PostNord-knappen skickar portalen uppgifterna med window.postMessage
 *    (bara inom samma flik/sida). Skriptet sparar dem tillfälligt i Tampermonkeys eget lager (högst 5 minuter).
 * 2. På PostNords mall: om det ligger sparade uppgifter fyller skriptet i formuläret, raderar uppgifterna
 *    direkt efteråt och visar en liten ruta med resultatet. Finns inga sparade uppgifter gör skriptet INGENTING,
 *    så mallen fungerar som vanligt när du öppnar den själv.
 *
 * Inget skickas till någon server. Skriptet trycker aldrig på Spara.
 *
 * Anpassa vid behov (om PostNord ändrar sin sida eller kräver annat format):
 */
(function () {
  'use strict';

  var KEY = 'mbp_postnord_pending';
  var TTL_MS = 5 * 60 * 1000;          // sparade uppgifter gäller i 5 minuter
  var WAIT_FORM_MS = 90 * 1000;        // så länge vi väntar på att formuläret ska visas (t.ex. efter inloggning)
  var PHONE_FORMAT = 'e164';           // 'e164' = +46701234567, 'national' = 0701234567
  var VERSION = '1.0.4';
  var DEBUG = true;                    // true = små statusrutor som visar var det eventuellt går fel. Sätt false när allt fungerar.

  // Fältens rubriker i PostNords formulär (utan "(valfritt)"), och vilket värde i uppgifterna de ska ha.
  var FIELDS = [
    { label: 'För- och efternamn', key: 'name' },
    { label: 'C/o',                key: 'co' },
    { label: 'Adressrad 1',        key: 'address1' },
    { label: 'Adressrad 2',        key: 'address2' },
    { label: 'Postnummer',         key: 'postcode' },
    { label: 'Postort',            key: 'city' },
    { label: 'Portkod',            key: 'portkod' },
    { label: 'Mobiltelefon',       key: 'phone' },
    { label: 'E-post',             key: 'email' }
  ];

  var host = location.hostname;
  if (host === 'minablodprover.se' || host === 'www.minablodprover.se') { portalSide(); }
  else if (host === 'portal.postnord.com') { postnordSide(); }

  /* ------------------------------------------------------------------ */
  /* Portalsidan                                                         */
  /* ------------------------------------------------------------------ */
  function portalSide() {
    // Talar om för portalen att skriptet är installerat (portalen väljer då automatisk ifyllning).
    function mark() {
      if (document.documentElement) { document.documentElement.setAttribute('data-mbp-postnord-script', VERSION); return true; }
      return false;
    }
    if (!mark()) { var t = setInterval(function () { if (mark()) clearInterval(t); }, 20); }
    if (DEBUG) {
      ready(function () {
        var tt = showToast(['Fyllningsskriptet är aktivt i portalen (v' + VERSION + ')'], 'left');
        setTimeout(tt.remove, 3500);
      });
    }

    // Tampermonkey kör skriptet i en separat miljö där "window" inte alltid är samma objekt som meddelandets
    // avsändare. Därför godtas både window och unsafeWindow (sidans egen). Ramar och andra sidor avvisas fortfarande.
    var page = (typeof unsafeWindow !== 'undefined') ? unsafeWindow : window;
    var lastAt = 0;
    function onMessage(ev) {
      var d = ev.data;
      if (!d || d.source !== 'mbp-portal' || d.type !== 'postnord-fill') return;      // inte vårt meddelande
      if (Date.now() - lastAt < 300) return;                                          // samma meddelande via båda lyssnarna
      lastAt = Date.now();
      var why = null;
      if (ev.source !== window && ev.source !== page) why = 'avsändaren är inte portalsidan själv';
      else if (ev.origin !== location.origin) why = 'fel ursprung (' + ev.origin + ')';
      var p = why ? null : clean(d.payload);
      if (!why && !p) why = 'uppgifterna var ogiltiga eller tomma';
      if (why) {
        log('meddelandet avvisades: ' + why);
        if (DEBUG) { var tr = showToast(['Fyllningsskriptet avvisade uppgifterna: ' + why], 'left'); setTimeout(tr.remove, 9000); }
        return;
      }
      GM_setValue(KEY, JSON.stringify({ exp: Date.now() + TTL_MS, p: p }));
      var back = GM_getValue(KEY, '');
      log('sparade uppgifter (' + back.length + ' tecken)');
      if (DEBUG) {
        var t = showToast([back ? 'Fyllningsskriptet tog emot uppgifterna ✓ (sparade ' + back.length + ' tecken)' : 'Fyllningsskriptet tog emot uppgifterna men kunde INTE spara dem'], 'left');
        setTimeout(t.remove, 5000);
      }
    }
    window.addEventListener('message', onMessage, false);
    if (page !== window) page.addEventListener('message', onMessage, false);
  }

  function clean(src) {
    if (!src || typeof src !== 'object') return null;
    var out = {};
    ['name', 'co', 'address1', 'address2', 'postcode', 'city', 'portkod', 'phone', 'email'].forEach(function (k) {
      var v = src[k];
      out[k] = (typeof v === 'string' ? v : '').replace(/[\u0000-\u001f\u007f]/g, ' ').trim().slice(0, 120);
    });
    if (!out.name && !out.address1) return null;
    return out;
  }

  /* ------------------------------------------------------------------ */
  /* PostNord-sidan                                                      */
  /* ------------------------------------------------------------------ */
  function ready(fn) {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fn); else fn();
  }
  function log(m) { if (DEBUG && window.console) console.log('[PostNord-skript ' + VERSION + '] ' + m); }

  function readPending() {
    var raw = GM_getValue(KEY, '');
    if (!raw) return null;
    var st = null;
    try { st = JSON.parse(raw); } catch (e) { st = null; }
    if (!st || !st.exp || st.exp < Date.now() || !st.p) { GM_deleteValue(KEY); return null; }
    return st;
  }

  function postnordSide() {
    var running = false;
    if (window.top !== window) log('körs i en ram (iframe): ' + location.href);

    function begin(st) {
      if (running || !st) return;
      running = true;
      log('uppgifter mottagna, fyller i');
      fillFlow(st.p);
    }

    var st0 = readPending();
    log('aktivt på ' + location.pathname + ', uppgifter väntar: ' + (st0 ? 'ja' : 'nej'));
    if (st0) { begin(st0); return; }

    // Inget väntar än. Uppgifterna kan komma strax efter (portalen sparar dem medan fliken öppnas):
    // lyssna på ändringar och kolla några gånger, och säg till först om inget kommit efter en stund.
    if (typeof GM_addValueChangeListener === 'function') {
      GM_addValueChangeListener(KEY, function (name, oldV, newV) {
        if (!newV) return;
        try { var s2 = JSON.parse(newV); if (s2 && s2.exp > Date.now() && s2.p) begin(s2); } catch (e) { /* ignorera */ }
      });
    }
    var polls = 0;
    var poll = setInterval(function () {
      polls++;
      var s3 = readPending();
      if (s3) { clearInterval(poll); begin(s3); return; }
      if (polls >= 12) {                                 // ca 4 sekunder
        clearInterval(poll);
        if (!running && DEBUG && window.top === window) {
          ready(function () {
            var stored = GM_getValue(KEY, '');
            var t = showToast(['Fyllningsskriptet är aktivt, men inga uppgifter väntar. Klicka PostNord i portalen först.',
                               'Lagret: ' + (stored ? 'finns något men ogiltigt/utgånget (' + stored.length + ' tecken)' : 'tomt') + '. Sida: ' + location.pathname.slice(0, 60)]);
            setTimeout(t.remove, 7000);
          });
        }
      }
    }, 350);
  }

  function fillFlow(data) {
    var started = Date.now();
    var toast = null;
    var attempts = 0;

    ready(function () {
      toast = showToast(['Fyller i uppgifter från portalen …']);
      var timer = setInterval(function () {
        attempts++;
        var res = fillAll(data);
        var wanted = res.filter(function (r) { return r.wanted; });
        var done = wanted.length > 0 && wanted.every(function (r) { return r.ok; });
        var formSeen = res.some(function (r) { return r.found; });
        var timedOut = Date.now() - started > WAIT_FORM_MS || (formSeen && attempts > 40);
        if (done || timedOut) {
          clearInterval(timer);
          GM_deleteValue(KEY);
          report(res, formSeen);
        }
      }, 400);
    });

    function report(res, formSeen) {
      var lines = [];
      if (!formSeen) {
        lines.push('Hittade inte formuläret. Uppgifterna är raderade; klicka PostNord i portalen igen.');
        if (DEBUG) {
          var inputs = document.querySelectorAll('input, textarea').length;
          var texts = [].slice.call(document.querySelectorAll('label, legend, span, div, p'))
            .filter(function (n) { return n.children.length === 0 && visible(n) && n.textContent.trim().length > 2 && n.textContent.trim().length < 40; })
            .map(function (n) { return n.textContent.trim(); }).slice(0, 12);
          lines.push('Sidan har ' + inputs + ' inmatningsfält. Rubriker jag ser: ' + (texts.join(' | ') || '(inga)'));
          log('formuläret hittades inte; fält: ' + inputs + '; rubriker: ' + texts.join(' | '));
        }
      } else {
        var okN = res.filter(function (r) { return r.wanted && r.ok; }).length;
        var wantN = res.filter(function (r) { return r.wanted; }).length;
        lines.push('Fyllde i ' + okN + ' av ' + wantN + ' fält. Kontrollera och tryck Spara. Inget är sparat än.');
        res.forEach(function (r) { if (r.wanted && !r.ok) lines.push('✗ ' + r.label + (r.found ? ' (kunde inte fyllas i)' : ' (hittades inte)')); });
      }
      if (toast) toast.update(lines);
      setTimeout(function () { if (toast) toast.remove(); }, 20000);
    }
  }

  function fillAll(data) {
    return FIELDS.map(function (f) {
      var value = valueFor(f.key, data);
      var res = { label: f.label, wanted: !!value, found: false, ok: false };
      var el = findField(f.label);
      if (!el) return res;
      res.found = true;
      if (!value) return res;
      if (el.value && norm(el.value) === norm(value)) { res.ok = true; return res; }
      setValue(el, value);
      res.ok = !!el.value;                               // fältet kan formatera om värdet, så vi kollar bara att det inte är tomt
      return res;
    });
  }

  function valueFor(key, d) {
    if (key === 'phone') {
      var digits = (d.phone || '').replace(/[^\d+]/g, '');
      if (!digits) return '';
      if (PHONE_FORMAT === 'national') {
        if (digits.indexOf('+46') === 0) return '0' + digits.slice(3);
        return digits;
      }
      return digits;                                     // portalen skickar redan +46…
    }
    return d[key] || '';
  }

  /* Hitta inmatningsfältet som hör till en rubrik. */
  function norm(s) { return String(s || '').replace(/\(valfritt\)/i, '').replace(/\s+/g, ' ').trim().toLowerCase(); }
  function visible(e) { return !!(e && (e.offsetWidth || e.offsetHeight || e.getClientRects().length)); }

  function findField(labelText) {
    var want = norm(labelText);
    var nodes = document.querySelectorAll('label, legend, span, div, p');
    for (var i = 0; i < nodes.length; i++) {
      var n = nodes[i];
      if (n.children.length > 0 && n.tagName !== 'LABEL') continue;    // bara lövnoder (utom label)
      if (norm(n.textContent) !== want || !visible(n)) continue;
      if (n.tagName === 'LABEL' && n.control && isTextInput(n.control)) return n.control;
      var fid = n.getAttribute && n.getAttribute('for');
      if (fid) { var byId = document.getElementById(fid); if (isTextInput(byId)) return byId; }
      // gå uppåt tills det finns exakt ett textfält i behållaren
      var c = n;
      for (var up = 0; up < 4 && c; up++, c = c.parentElement) {
        var inputs = [].filter.call(c.querySelectorAll('input, textarea'), function (x) { return isTextInput(x) && visible(x); });
        if (inputs.length === 1) return inputs[0];
        if (inputs.length > 1) break;
      }
    }
    return null;
  }

  function isTextInput(el) {
    if (!el || !el.tagName) return false;
    if (el.tagName === 'TEXTAREA') return true;
    if (el.tagName !== 'INPUT') return false;
    var t = (el.getAttribute('type') || 'text').toLowerCase();
    return ['text', 'tel', 'email', 'search', 'number', ''].indexOf(t) !== -1;
  }

  /* Skriv värdet så att React/Angular-formulär märker det (samma som att skriva själv). */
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

  /* Liten ruta längst ned till höger. Använder bara textContent (aldrig innerHTML) för uppgifterna. */
  function showToast(lines, side) {
    var box = document.createElement('div');
    box.setAttribute('role', 'status');
    box.style.cssText = 'position:fixed;' + (side === 'left' ? 'left' : 'right') + ':20px;bottom:20px;z-index:2147483647;max-width:360px;padding:12px 14px;' +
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

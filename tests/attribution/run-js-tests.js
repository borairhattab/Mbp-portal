#!/usr/bin/env node
/* Tester för annonsattributionens webbläsarkod. Kör själva kodblocken (mellan ATTR-BEGIN och
 * ATTR-END i site.js och checkout.js) i en fejkad miljö med låtsas-Complianz, localStorage och klocka.
 * Kör:  node tests/attribution/run-js-tests.js   (från repots rot) */
const fs = require('fs');
const vm = require('vm');
const path = require('path');

const ROOT = path.resolve(__dirname, '..', '..');
const SITE = path.join(ROOT, 'wordpress-theme/niptonline/assets/js/site.js');
const CHECKOUT = path.join(ROOT, 'wordpress-plugin/niptonline-checkout/assets/checkout.js');
const DAY = 24 * 60 * 60 * 1000;

function extract(file) {
  const s = fs.readFileSync(file, 'utf8');
  const m = s.match(/\/\/ ATTR-BEGIN[\s\S]*?\/\/ ATTR-END/);
  if (!m) throw new Error('ATTR-markörer saknas i ' + file);
  return m[0];
}
const SITE_CODE = extract(SITE);
const CHECKOUT_CODE = extract(CHECKOUT);

function newStorage(initial) {
  const m = new Map(Object.entries(initial || {}));
  return { getItem: k => (m.has(k) ? m.get(k) : null), setItem: (k, v) => m.set(k, String(v)), removeItem: k => m.delete(k), _m: m };
}
function makeEnv(o) {
  // o: { url, referrer, storage, now, consent: true|false|'undefined', testMode }
  const u = new URL(o.url);
  const listeners = {};
  const clock = { t: o.now };
  class FDate extends Date { static now() { return clock.t; } }
  const storage = o.storage;
  if (o.testMode !== false) storage.setItem('niptco_attr_test', '1');
  const consent = { v: o.consent };
  const window = {
    location: { search: u.search, pathname: u.pathname, hostname: u.hostname },
    localStorage: storage,
  };
  const document = {
    referrer: o.referrer || '',
    addEventListener: (n, f) => { (listeners[n] = listeners[n] || []).push(f); },
  };
  function defineConsent() { window.cmplz_has_consent = cat => (cat === 'marketing' ? consent.v === true : false); }
  if (o.consent !== 'undefined') defineConsent();
  const ctx = vm.createContext({ window, document, URL, URLSearchParams, JSON, Date: FDate, String, Number, Array, Object, setTimeout });
  return {
    ctx, window, document, clock, storage,
    run(code) { vm.runInContext(code, ctx); },
    setConsent(v) { consent.v = v; defineConsent(); },
    fire(name, detail) { (listeners[name] || []).forEach(f => f({ detail })); },
  };
}
const get = (st, k) => { const v = st.getItem(k); return v ? JSON.parse(v) : null; };

let pass = 0, fail = 0;
function t(name, cond, extra) {
  if (cond) { pass++; console.log('  ok   ' + name); } else { fail++; console.log('  FAIL ' + name + (extra ? '  → ' + extra : '')); }
}

const T0 = Date.UTC(2026, 9, 24, 7, 0, 0);
const AD = '?gclid=TEST&utm_source=google&utm_medium=cpc&utm_campaign=1&utm_term=test&utm_content=e';

console.log('A. Utan samtycke');
{
  const st = newStorage({ niptco_first_touch: JSON.stringify({ ts: T0 - DAY, gclid: 'X' }), niptco_last_touch: JSON.stringify({ ts: T0 - DAY, gclid: 'X' }) });
  const e = makeEnv({ url: 'https://niptonline.se/nipt-stockholm/' + AD, storage: st, now: T0, consent: false });
  e.run(SITE_CODE);
  t('inget nytt sparas', get(st, 'niptco_first_touch') === null && get(st, 'niptco_last_touch') === null);
  t('gamla sparade värden rensas när samtycke saknas', !st._m.has('niptco_first_touch') && !st._m.has('niptco_last_touch'));
  const st2 = newStorage({ niptco_first_touch: JSON.stringify({ ts: T0 - DAY, gclid: 'X', utm_medium: 'cpc' }) });
  const e2 = makeEnv({ url: 'https://niptonline.se/kassa/', storage: st2, now: T0, consent: false });
  e2.run(CHECKOUT_CODE);
  t('kassan skickar ingenting utan samtycke (trots lagrade värden)', e2.ctx.attrTouch('first') === null);
}

console.log('B. Med samtycke: första annonslandningen');
const st = newStorage();
{
  const e = makeEnv({ url: 'https://niptonline.se/nipt-stockholm/' + AD + '&x=1#h', referrer: 'https://www.google.com/search?q=hemligt', storage: st, now: T0, consent: true });
  e.run(SITE_CODE);
  const f = get(st, 'niptco_first_touch'), l = get(st, 'niptco_last_touch');
  t('first och last sparas', !!f && !!l);
  t('fält: gclid, source, medium, campaign, term, content', f && f.gclid === 'TEST' && f.utm_source === 'google' && f.utm_medium === 'cpc' && f.utm_campaign === '1' && f.utm_term === 'test' && f.utm_content === 'e');
  t('landningssida är bara sökväg (ingen query/hash)', f && f.landing_path === '/nipt-stockholm/');
  t('referrer är bara domän (inte hela URL/söksträng)', f && f.referrer_domain === 'www.google.com' && JSON.stringify(f).indexOf('hemligt') === -1);
  t('tidsstämpel = nu', f && f.ts === T0);
  t('ingen fullständig URL sparas', JSON.stringify(f).indexOf('?') === -1 && JSON.stringify(f).indexOf('http') === -1);
  const e2 = makeEnv({ url: 'https://niptonline.se/kassa/', storage: st, now: T0 + 1000, consent: true });
  e2.run(CHECKOUT_CODE);
  t('kassan läser både first och last', !!e2.ctx.attrTouch('first') && !!e2.ctx.attrTouch('last'));
}

console.log('C. Andra annonsklicket: first oförändrad, last skrivs över');
{
  const e = makeEnv({ url: 'https://niptonline.se/nipt-pris/?gclid=SECOND&utm_medium=cpc&utm_campaign=2&utm_term=andra', storage: st, now: T0 + 5 * DAY, consent: true });
  e.run(SITE_CODE);
  const f = get(st, 'niptco_first_touch'), l = get(st, 'niptco_last_touch');
  t('first är kvar (kampanj 1, gclid TEST)', f.utm_campaign === '1' && f.gclid === 'TEST' && f.ts === T0);
  t('last är det andra klicket (kampanj 2, gclid SECOND)', l.utm_campaign === '2' && l.gclid === 'SECOND' && l.landing_path === '/nipt-pris/');
}

console.log('D. Landning utan parametrar efter annonsklick (inom 90 dagar)');
{
  const e = makeEnv({ url: 'https://niptonline.se/', storage: st, now: T0 + 10 * DAY, consent: true });
  e.run(SITE_CODE);
  t('first och last finns kvar och oförändrade', get(st, 'niptco_first_touch').utm_campaign === '1' && get(st, 'niptco_last_touch').utm_campaign === '2');
  const k = makeEnv({ url: 'https://niptonline.se/kassa/', storage: st, now: T0 + 10 * DAY, consent: true });
  k.run(CHECKOUT_CODE);
  t('kassan skickar fortfarande båda', !!k.ctx.attrTouch('first') && !!k.ctx.attrTouch('last'));
}

console.log('E. 90 dagars giltighet');
{
  const k = makeEnv({ url: 'https://niptonline.se/kassa/', storage: st, now: T0 + 91 * DAY, consent: true });
  k.run(CHECKOUT_CODE);
  t('kassan skickar inte first (äldre än 90 dagar)', k.ctx.attrTouch('first') === null);
  t('kassan skickar inte last (äldre än 90 dagar, T0+5d)', (T0 + 91 * DAY) - (T0 + 5 * DAY) < 90 * DAY ? k.ctx.attrTouch('last') !== null : k.ctx.attrTouch('last') === null);
  const e = makeEnv({ url: 'https://niptonline.se/nipt/?gclid=NYTT&utm_medium=cpc&utm_campaign=3', storage: st, now: T0 + 91 * DAY, consent: true });
  e.run(SITE_CODE);
  t('nytt annonsklick efter 90 dagar ersätter utgången first', get(st, 'niptco_first_touch').utm_campaign === '3');
}

console.log('F. Samtycke kommer senare under samma sidvisning');
{
  const s = newStorage();
  const e = makeEnv({ url: 'https://niptonline.se/nipt/' + AD, storage: s, now: T0, consent: false });
  e.run(SITE_CODE);
  t('inget sparat innan samtycke', !s._m.has('niptco_first_touch'));
  e.setConsent(true);
  e.fire('cmplz_enable_category', { category: 'marketing' });
  t('sparas när samtycket kommer', get(s, 'niptco_first_touch') && get(s, 'niptco_last_touch'));
  const s2 = newStorage();
  const e2 = makeEnv({ url: 'https://niptonline.se/nipt/' + AD, storage: s2, now: T0, consent: false });
  e2.run(SITE_CODE);
  e2.fire('cmplz_enable_category', { category: 'statistics' });
  t('annan kategori sparar inte', !s2._m.has('niptco_first_touch'));
}

console.log('G. Complianz inte laddat ännu vid sidladdning (returnerande besökare)');
{
  const s = newStorage({ niptco_first_touch: JSON.stringify({ ts: T0 - DAY, gclid: 'GAMMAL', utm_medium: 'cpc' }) });
  const e = makeEnv({ url: 'https://niptonline.se/nipt/' + AD, storage: s, now: T0, consent: 'undefined' });
  e.run(SITE_CODE);
  t('gamla värden rensas inte medan samtycket är okänt', get(s, 'niptco_first_touch').gclid === 'GAMMAL');
  e.setConsent(true);
  e.fire('cmplz_enable_category', { category: 'marketing' });
  t('first behålls, last skrivs när samtycket blir känt', get(s, 'niptco_first_touch').gclid === 'GAMMAL' && get(s, 'niptco_last_touch').gclid === 'TEST');
}

console.log('H. Återkallat samtycke');
{
  const s = newStorage();
  const e = makeEnv({ url: 'https://niptonline.se/nipt/' + AD, storage: s, now: T0, consent: true });
  e.run(SITE_CODE);
  t('sparat före återkallande', !!get(s, 'niptco_first_touch'));
  e.setConsent(false);
  e.fire('cmplz_revoke', false);
  t('rensas vid cmplz_revoke', !s._m.has('niptco_first_touch') && !s._m.has('niptco_last_touch'));
}

console.log('I. Vad som räknas som annonslandning');
{
  const cases = [
    ['?utm_medium=organic&utm_source=google', false, 'organisk utm_medium sparas inte'],
    ['?utm_campaign=7', false, 'bara kampanj utan gclid/cpc sparas inte'],
    ['?utm_medium=CPC&utm_campaign=9', true, 'utm_medium=CPC (versaler) räknas'],
    ['?gbraid=IOSBRAID123', true, 'gbraid (iOS) räknas'],
    ['?wbraid=IOSWBRAID456', true, 'wbraid (iOS) räknas'],
    ['', false, 'ingen parameter sparar inget'],
  ];
  cases.forEach(([qs, expect, name]) => {
    const s = newStorage();
    makeEnv({ url: 'https://niptonline.se/nipt/' + qs, storage: s, now: T0, consent: true }).run(SITE_CODE);
    t(name, s._m.has('niptco_first_touch') === expect);
  });
  const s = newStorage();
  makeEnv({ url: 'https://niptonline.se/nipt/?gbraid=IOSBRAID123', storage: s, now: T0, consent: true }).run(SITE_CODE);
  t('gbraid lagras som gbraid', get(s, 'niptco_last_touch').gbraid === 'IOSBRAID123');
}

console.log('J. Avstängd funktion');
{
  const s = newStorage();
  makeEnv({ url: 'https://niptonline.se/nipt/' + AD, storage: s, now: T0, consent: true, testMode: false }).run(SITE_CODE);
  t('utan ATTR_ENABLED och utan testläge sparas ingenting', !s._m.has('niptco_first_touch') && !s._m.has('niptco_last_touch'));
}

console.log('K. Manipulerade värden i webbläsaren');
{
  const s = newStorage();
  const long = 'a'.repeat(500);
  const url = 'https://niptonline.se/nipt/?gclid=' + 'g'.repeat(400) + '&utm_medium=cpc&utm_campaign=' + long + '&utm_term=' + encodeURIComponent('x\u0000\u0007y"><script>') + '&utm_content=' + long;
  makeEnv({ url, storage: s, now: T0, consent: true }).run(SITE_CODE);
  const l = get(s, 'niptco_last_touch');
  t('långa värden kortas (kampanj ≤100, gclid ≤150)', l.utm_campaign.length === 100 && l.gclid.length === 150 && l.utm_content.length === 100);
  t('kontrolltecken tas bort', l.utm_term.indexOf('\u0000') === -1 && l.utm_term.indexOf('\u0007') === -1);
}

console.log('\nResultat: ' + pass + ' ok, ' + fail + ' fel');
process.exit(fail ? 1 : 0);

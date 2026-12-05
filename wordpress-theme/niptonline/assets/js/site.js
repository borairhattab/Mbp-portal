// Shared across every page: reveal-on-scroll fade-ins, and the mobile
// sticky "Beställ NIPT-paket" bar (shows after scrolling past the hero,
// hides again once the footer comes into view).

function niptcoItemCategory(slug) {
  return /^twins-/.test(String(slug || '')) ? 'Twins' : 'Singleton';
}

// GA4 – no-op tills besökaren godkänt statistik-kategorin i Complianz.
// Complianz stub-skriptet som definierar gtag() ligger i <head> (prioritet
// 0, functions.php) så gtag finns garanterat redan när den här filen körs
// (den laddas i sidfoten, alltid efter <head>).
function niptcoTrack(name, params) {
  if (typeof gtag === 'function') { gtag('event', name, params); }
}

// GA4 select_item – fångar klick på provpaket-kortens Beställ-knappar
// (front-page.php .tier-cta, länkar till /kassa/?paket=<slug>) så tratten
// syns hela vägen: kort klickat -> begin_checkout -> purchase.
document.addEventListener('click', function (e) {
  var link = e.target.closest('a.tier-cta[href*="/kassa/"]');
  if (!link) return;
  var url = new URL(link.href, window.location.origin);
  var slug = url.searchParams.get('paket');
  if (!slug) return;
  var card = link.closest('.tier-card');
  var nameEl = card && card.querySelector('.tier-name');
  var priceEl = card && card.querySelector('.tier-price');
  var price = priceEl ? parseFloat((priceEl.textContent || '').replace(/[^\d]/g, '')) : undefined;
  niptcoTrack('select_item', {
    item_list_name: 'Provpaket & pris',
    items: [{
      item_id: slug,
      item_name: nameEl ? nameEl.textContent.trim() : slug,
      item_category: niptcoItemCategory(slug),
      price: price,
      quantity: 1
    }],
    transport_type: 'beacon'
  });
});

// GA4 nav_click – vilka sidor i huvudmenyn som faktiskt används (desktop +
// mobil delar samma .nav-link-klass, se header.php).
document.addEventListener('click', function (e) {
  var link = e.target.closest('a.nav-link');
  if (!link) return;
  niptcoTrack('nav_click', {
    link_text: (link.textContent || '').trim(),
    link_url: link.href
  });
});

// Google Ads GCLID – sparas bara om besökaren godkänt marknadsföring
// (samma Complianz-kategori som Provio-kartan). Läses av checkout.js och
// skickas med servern som en framtida Google Ads-koppling kan använda.
// Ren bankning av data nu; ingen Ads-konto-koppling finns än.
(function () {
  var GCLID_KEY = 'niptco_gclid';
  var gclid = new URLSearchParams(window.location.search).get('gclid');
  if (!gclid) return;

  function persist() {
    try { localStorage.setItem(GCLID_KEY, JSON.stringify({ gclid: gclid, ts: Date.now() })); } catch (e) {}
  }

  if (typeof cmplz_has_consent === 'function' && cmplz_has_consent('marketing')) {
    persist();
    return;
  }
  // Marknadsföring inte godkänt ännu vid sidladdning – spara om/när
  // besökaren godkänner senare under samma sidvisning.
  document.addEventListener('cmplz_enable_category', function (e) {
    if (e.detail && e.detail.category === 'marketing') persist();
  });
})();

// ATTR-BEGIN
// Annonsattribution: första och sista annonsklicket (docs/annonsattribution-plan.md).
// Sparas i localStorage BARA om besökaren godkänt marknadsföring (Complianz "marketing"),
// i högst 90 dagar. Sparar aldrig besökarens sökfras, full URL, IP eller enhets-id.
// Avstängt tills ATTR_ENABLED sätts till true. Test i en enskild webbläsare utan att
// påverka andra besökare: localStorage.setItem('niptco_attr_test', '1').
(function () {
 try { // allt i ett try: ett fel här får aldrig stoppa resten av site.js
  var ATTR_ENABLED = false;
  var testMode = false;
  try { testMode = window.localStorage.getItem('niptco_attr_test') === '1'; } catch (e) {}
  if (!ATTR_ENABLED && !testMode) return;

  var FIRST_KEY = 'niptco_first_touch';
  var LAST_KEY = 'niptco_last_touch';
  var TTL = 90 * 24 * 60 * 60 * 1000;
  var CLICK_IDS = ['gclid', 'gbraid', 'wbraid'];
  var PARAMS = CLICK_IDS.concat(['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_adgroup', 'utm_creative']);

  function clip(v, n) {
    return String(v == null ? '' : v).replace(/[\u0000-\u001f\u007f]/g, '').trim().slice(0, n);
  }
  function consentFn() { return typeof window.cmplz_has_consent === 'function'; }
  function hasConsent() { return consentFn() && !!window.cmplz_has_consent('marketing'); }
  function purge() {
    try { window.localStorage.removeItem(FIRST_KEY); window.localStorage.removeItem(LAST_KEY); } catch (e) {}
  }
  // Läser en sparad touch; utgången eller ogiltig rensas.
  function read(key) {
    try {
      var o = JSON.parse(window.localStorage.getItem(key) || 'null');
      if (o && typeof o.ts === 'number' && o.ts <= Date.now() + 60000 && Date.now() - o.ts < TTL) return o;
      if (o) window.localStorage.removeItem(key);
    } catch (e) {}
    return null;
  }
  // Bygger en touch från landningssidans URL, eller null om det inte är en annonslandning.
  function touchFromUrl() {
    var q;
    try { q = new URLSearchParams(window.location.search); } catch (e) { return null; }
    var medium = (q.get('utm_medium') || '').toLowerCase();
    if (!(q.get('gclid') || q.get('gbraid') || q.get('wbraid') || medium === 'cpc')) return null;
    var t = {};
    PARAMS.forEach(function (k) {
      var v = q.get(k);
      if (v) t[k] = clip(v, CLICK_IDS.indexOf(k) > -1 ? 150 : 100);
    });
    t.landing_path = clip(window.location.pathname, 150);       // bara sökväg, aldrig query/hash
    try {
      var h = new URL(document.referrer).hostname.toLowerCase(); // bara domän, aldrig hela URL:en
      if (h && h !== window.location.hostname.toLowerCase()) t.referrer_domain = clip(h, 100);
    } catch (e) {}
    t.ts = Date.now();
    return t;
  }
  function persist(t) {
    if (!t) return;
    try {
      if (!read(FIRST_KEY)) window.localStorage.setItem(FIRST_KEY, JSON.stringify(t)); // första skrivs aldrig över inom 90 dagar
      window.localStorage.setItem(LAST_KEY, JSON.stringify(t));                         // sista skrivs över vid varje annonsklick
    } catch (e) {}
  }

  var touch = touchFromUrl();
  function onConsent() { read(FIRST_KEY); read(LAST_KEY); persist(touch); touch = null; }

  if (hasConsent()) {
    onConsent();
  } else if (consentFn()) {
    purge(); // samtycke finns inte (eller är återkallat): ingenting ska ligga kvar
  }
  // Samtycket kan komma senare under samma sidvisning (och Complianz skickar händelsen
  // vid varje sidladdning för redan godkända kategorier).
  document.addEventListener('cmplz_enable_category', function (e) {
    if (e && e.detail && e.detail.category === 'marketing' && hasConsent()) onConsent();
  });
  document.addEventListener('cmplz_revoke', function () { touch = null; purge(); });
 } catch (e) {}
})();
// ATTR-END

document.addEventListener('DOMContentLoaded', function () {
  var observer = new IntersectionObserver(function (entries) {
    entries.forEach(function (entry) {
      if (entry.isIntersecting) {
        entry.target.classList.add('in-view');
        observer.unobserve(entry.target);
      }
    });
  // threshold 0 (inte 0.12): en andel av elementets höjd kan vara omöjlig att få in i
  // vyn. Klinikslistorna på stadssidorna är 5 000–7 500 px höga, och 12 % av det är mer
  // än en mobilskärm rymmer — då utlöstes aldrig reveal och listan stod kvar osynlig
  // (opacity 0) trots att man scrollat dit (rättat 2026-11-24).
  }, { threshold: 0, rootMargin: '0px 0px -60px 0px' });
  document.querySelectorAll('.reveal').forEach(function (el) { observer.observe(el); });

  // Har kunden valt ett provpaket byts "Beställ" mot en varukorgsikon – det
  // avgörs redan i <head> (klassen .has-nipt-pkg) så inget behöver göras här.
  // Kassan (checkout.js) faller tillbaka på det sparade paketet, så
  // varukorgslänken kan peka rakt på /kassa/ utan ?paket=.

  // GA4 view_item_list – vet om besökare ens NÅR prissektionen (finns bara
  // på startsidan), inte bara vem som klickade en Beställ-knapp.
  (function () {
    var priser = document.getElementById('priser');
    if (!priser) return;
    var fired = false;
    var pObserver = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting || fired) return;
        fired = true;
        pObserver.unobserve(priser);
        var items = [];
        priser.querySelectorAll('.tier-card').forEach(function (card) {
          var link = card.querySelector('a.tier-cta[href*="/kassa/"]');
          var nameEl = card.querySelector('.tier-name');
          var priceEl = card.querySelector('.tier-price');
          if (!link) return;
          var slug = new URL(link.href, window.location.origin).searchParams.get('paket');
          if (!slug) return;
          items.push({
            item_id: slug,
            item_name: nameEl ? nameEl.textContent.trim() : slug,
            item_category: niptcoItemCategory(slug),
            price: priceEl ? parseFloat((priceEl.textContent || '').replace(/[^\d]/g, '')) : undefined,
            quantity: 1
          });
        });
        niptcoTrack('view_item_list', { item_list_name: 'Provpaket & pris', items: items });
      });
    }, { threshold: 0.3 });
    pObserver.observe(priser);
  })();

  (function () {
    var toggle = document.getElementById('mobile-menu-toggle');
    var panel = document.getElementById('mobile-nav-panel');
    if (!toggle || !panel) return;
    var setOpen = function (isOpen) {
      panel.classList.toggle('open', isOpen);
      toggle.classList.toggle('open', isOpen);
      toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    };
    toggle.addEventListener('click', function () {
      setOpen(!panel.classList.contains('open'));
    });
    panel.querySelectorAll('a').forEach(function (a) {
      a.addEventListener('click', function () { setOpen(false); });
    });
  })();

  // Ljus-svep över paketkorten (.tier-card, delas av front-page.php och
  // page-nipt-pris.php): på musenheter (desktop) triggas svepet rent i CSS
  // via :hover (@media (hover:hover) i style.css) – ingen JS behövs där.
  // På touch-enheter (mobil/surfplatta) finns ingen hover, så där sätter vi
  // .is-visible när kortet rullas in i vy istället; CSS:en läser samma
  // .tier-sheen-övergång för båda triggerna.
  (function () {
    var cards = document.querySelectorAll('.tier-card');
    if (!cards.length) return;
    var hoverCapable = window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches;
    if (hoverCapable) return;
    if (!('IntersectionObserver' in window)) {
      cards.forEach(function (c) { c.classList.add('is-visible'); });
      return;
    }
    var sObserver = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        entry.target.classList.toggle('is-visible', entry.isIntersecting);
      });
    }, { threshold: 0.35 });
    cards.forEach(function (c) { sObserver.observe(c); });
  })();

  // Enkelgraviditet/Tvillinggraviditet-växlaren ovanför .tier-grid
  // (niptonline_tier_switch() i functions.php). Ombyggd 2026-10-07 med nytt
  // klassnamn (.nipt-pt-switch) och en vanlig .is-active-klass istället för
  // [aria-pressed]-attributselektorn för själva färgsättningen (aria-pressed
  // sätts fortfarande för tillgänglighet, men styr inte längre utseendet).
  (function () {
    var switches = document.querySelectorAll('.nipt-pt-switch');
    switches.forEach(function (sw) {
      // Griden ligger efter växlaren (ev. med en textrad emellan på landningssidorna).
      var grid = sw.nextElementSibling;
      while (grid && !grid.classList.contains('tier-grid')) { grid = grid.nextElementSibling; }
      if (!grid) return;
      var btns = sw.querySelectorAll('button');
      btns.forEach(function (btn) {
        btn.addEventListener('click', function () {
          btns.forEach(function (b) {
            b.classList.toggle('is-active', b === btn);
            b.setAttribute('aria-pressed', String(b === btn));
          });
          grid.setAttribute('data-active', btn.dataset.set);
        });
      });
    });
  })();

  // Kompakt priskort (mobil): "Visa mer" fäller ut punktlistan. Knappen är en riktig
  // <button> med aria-expanded; CSS döljer den på skrivbord.
  document.querySelectorAll('.tier-more').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var card = btn.closest('.tier-card');
      if (!card) return;
      var open = card.classList.toggle('is-open');
      btn.setAttribute('aria-expanded', String(open));
      btn.textContent = open ? 'Visa mindre' : 'Visa mer';
    });
  });

  // Umami: FAQ-fråga öppnad (cookielöst, bara sidnamn + frågetext, båda offentliga).
  document.querySelectorAll('.nipt-faq-item').forEach(function (d) {
    d.addEventListener('toggle', function () {
      if (!d.open || d.dataset.tracked) return;
      d.dataset.tracked = '1';
      try {
        if (window.umami && typeof window.umami.track === 'function') {
          window.umami.track('faq_oppnad', { sida: location.pathname.replace(/\//g, '') || 'startsida', fraga: (d.getAttribute('data-q') || '').slice(0, 100) });
        }
      } catch (e) {}
    });
  });
});

// Direkt återkoppling när man klickar sig till kassan: kassan är en ny sidladdning
// och kan ta en stund, så knappen får en snurra och en tunn förloppslinje visas
// högst upp. Återställs om man backar (bfcache).
(function () {
  function isKassaLink(a) {
    try {
      var u = new URL(a.href, window.location.href);
      return u.origin === window.location.origin && /^\/kassa\/?$/.test(u.pathname);
    } catch (e) { return false; }
  }
  function reset() {
    var busy = document.querySelectorAll('.nipt-go-loading');
    for (var i = 0; i < busy.length; i++) {
      busy[i].classList.remove('nipt-go-loading');
      busy[i].removeAttribute('aria-busy');
      var s = busy[i].querySelector('.nipt-go-spin');
      if (s) s.parentNode.removeChild(s);
    }
    var bar = document.getElementById('nipt-go-bar');
    if (bar) bar.className = '';
  }
  document.addEventListener('click', function (e) {
    try {
      if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
      if (!a || a.target === '_blank' || !isKassaLink(a) || a.classList.contains('nipt-go-loading')) return;
      a.classList.add('nipt-go-loading');
      a.setAttribute('aria-busy', 'true');
      var s = document.createElement('span');
      s.className = 'nipt-go-spin';
      s.setAttribute('aria-hidden', 'true');
      a.appendChild(s);
      var bar = document.getElementById('nipt-go-bar');
      if (!bar) { bar = document.createElement('div'); bar.id = 'nipt-go-bar'; document.body.appendChild(bar); }
      void bar.offsetWidth;
      bar.className = 'run';
    } catch (err) {}
  }, true);
  window.addEventListener('pageshow', function (e) { if (e.persisted) reset(); });
})();

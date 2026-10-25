<?php
/**
 * Plugin Name: Niptonline – Umami: UTM som sessionsegenskaper
 * Description: Läser utm_* från landningssidans URL och skickar dem med umami.identify() så att de sparas på hela Umami-sessionen (inte bara på landningssidans sidvisning). Skickar ingenting till Google eller andra än Umami. Ingen cookie; sessionStorage (raderas när fliken stängs). Se USE_STORAGE i skriptet.
 *
 * Deployad 2026-10-21 med USE_STORAGE=true (sessionStorage, godkänt av ägaren). Aktiveras genom att filen ligger i wp-content/mu-plugins/,
 * avaktiveras genom att filen tas bort. Rör inga andra inställningar.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'wp_footer', function () {
    // Umami laddas inte på /tack/ (se niptonline_umami_script i temat) – gör likadant här.
    if ( is_admin() || is_page( 'tack' ) ) return;
    ?>
<script>
/* Umami: UTM → sessionsegenskaper. Beroendefri, tyst vid fel, gör inget om Umami saknas.
 *
 * USE_STORAGE = false: inget lagras på enheten. Landningssidans utm_* skickas
 *   en gång med umami.identify(); Umami behåller dem på sessionen för alla följande sidor.
 * USE_STORAGE = true (AKTIV): sparar utm_* i sessionStorage (första landningen vinner) och skickar
 *   dem på varje sida. Lagring på enheten utan samtyckeskoppling – ePrivacy-frågan ligger hos jurist/DPO
 *   (se DPIA risk 10). Byt till false för att helt undvika lagring.
 * Aldrig med: gclid/gbraid/gad_*, query-sträng i övrigt, personuppgifter. */
(function () {
  var USE_STORAGE = true;
  var KEY = 'nipt_utm';
  var FIELDS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];

  function clean(v) { return String(v).replace(/[\u0000-\u001f\u007f]/g, '').trim().slice(0, 100); }

  var data = null;
  try {
    var fresh = null, q = new URLSearchParams(window.location.search);
    if (q.get('utm_medium')) {
      fresh = {};
      FIELDS.forEach(function (k) { var v = q.get(k); if (v) fresh[k] = clean(v); });
      fresh.landing_path = window.location.pathname;
    }
    if (USE_STORAGE) {
      var saved = null;
      try { saved = JSON.parse(window.sessionStorage.getItem(KEY) || 'null'); } catch (e) {}
      if (!saved && fresh) {
        saved = fresh;
        try { window.sessionStorage.setItem(KEY, JSON.stringify(saved)); } catch (e) {}
      }
      data = saved || fresh;
    } else {
      data = fresh;
    }
  } catch (e) { return; }
  if (!data) return;

  var tries = 0;
  function send() {
    try {
      if (window.umami && typeof window.umami.identify === 'function') {
        window.umami.identify(data);
      } else if (++tries < 20) {
        setTimeout(send, 250);
      }
    } catch (e) {}
  }
  if (document.readyState === 'complete') { send(); }
  else { window.addEventListener('load', send); }
})();
</script>
    <?php
}, 99 );

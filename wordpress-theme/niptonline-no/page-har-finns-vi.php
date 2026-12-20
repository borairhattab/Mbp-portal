<?php get_header(); ?>

<?php
niptonline_landing_hero( [
  'eyebrow'         => 'Prøvetaking',
  'h1'              => 'Her finner du oss',
  'lead'            => 'Prøven tas i Sverige. Velg samarbeidsklinikken vår i Strömstad (mandager), eller ett av over ' . niptonline_n_total() . ' andre steder.',
  'center'          => true,
  'h1_size'         => '44px',
  'secondary_label' => 'Til klinikkene',
  'secondary_href'  => '#karta',
  'secondary_event' => 'till_provtagningsstallen',
] );
niptonline_landing_prices();
niptonline_steps_section( 'hur-funkar', '72px' );
niptonline_guide_section();
?>

  <!-- MAP -->
  <section id="karta" style="padding:44px 0 84px;scroll-margin-top:90px;">
    <div class="wrap" style="max-width:1220px;margin:0 auto;">
      <div style="max-width:700px;margin:0 auto 28px;text-align:center;">
        <h2 class="heading-lg" style="font-size:30px;line-height:1.22;">Velg klinikk i Sverige</h2>
      </div>

      <?php /* NO-SJEKK: gatenummer mangler. Bestillingssiden har ikke egen rubrikk for NIPT-prøvetaking i Strömstad ennå (klinikken skal legge den til). */ ?>
      <div style="max-width:700px;margin:0 auto 36px;background:var(--white);border:1px solid var(--rose);border-radius:var(--r-card);padding:26px 28px;">
        <div class="eyebrow" style="margin-bottom:10px;">Nær grensen</div>
        <h3 style="font-size:21px;line-height:1.3;">Ancis BodyMind i Strömstad – på mandager</h3>
        <p style="margin-top:10px;font-size:15px;line-height:1.65;color:var(--body-text);">I Strömstad tar vi prøver <strong>kun på mandager</strong>. Prøvesettet ligger klart for deg på klinikken (0 NOK). Bestill time før du reiser. Etter prøvetakingen leverer du selv prøven hos et PostNord-ombud i Sverige.</p>
        <p style="margin-top:12px;font-size:15px;line-height:1.65;color:var(--ink);"><strong>Adresse:</strong> Salong Inside Out, Östra Klevgatan, Strömstad</p>
        <a class="text-link" href="https://www.bokadirekt.se/places/bodymind-8272" target="_blank" rel="noopener" style="margin-top:10px;margin-right:22px;font-size:14px;">Bestill time →</a>
        <a class="text-link" href="https://www.google.com/maps/search/?api=1&amp;query=Salong+Inside+Out+%C3%96stra+Klevgatan+Str%C3%B6mstad" target="_blank" rel="noopener" style="margin-top:10px;font-size:14px;">Vis på kart →</a>
      </div>

      <div style="max-width:700px;margin:0 auto 28px;text-align:center;">
        <h3 style="font-size:21px;line-height:1.3;margin-bottom:12px;">Andre klinikker</h3>
        <p style="font-size:17px;line-height:1.6;">Velger du en klinikk i kartet, kan du få prøvesettet levert hjem til deg i Norge (200 NOK). Husk å ta det med til prøvetakingen.</p>
        <p style="margin-top:14px;font-size:15px;line-height:1.6;color:#6e1f3b;font-weight:600;">Mange klinikker har drop-in, men noen krever timebestilling — sjekk dette nøye før du reiser.</p>
      </div>
      <style>
        /* 2026-10-13: skalningen (transform:scale + z-index) är borttagen. Den
           skapade en stapelkontext som fångade iframens z-index:9999, så Provios
           mörka overlay (z-index 9998) hamnade OVANPÅ kartan när ett klinikkort
           öppnades. Kartan visas nu i full storlek. Gammal kommentar:
           Card size matches the original (pre-filter-removal) iframe exactly:
           848px * 0.68 desktop, 660px * 0.85 mobile. The widget is no longer
           a fixed-size iframe, so its rendered content is scaled down via JS
           (measured once, then transform:scale'd) to fill that same box with
           no inner scroll and no blank gap, same as before. */
        .nipt-map-card{
          position:relative;
          width:100%;
          min-height:576px;
          border:1px solid var(--mist);
          border-radius:var(--r-card);
          overflow:hidden;
          background:var(--white);
          box-shadow:0 1px 2px rgba(33,36,59,0.04);
        }
        @media (max-width:600px){
          .nipt-map-card{ min-height:561px; }
        }
        .nipt-map-loading{
          position:absolute;
          top:50%;
          left:50%;
          transform:translate(-50%,-50%);
          z-index:1;
          text-align:center;
        }
        .nipt-map-spinner{
          width:56px;
          height:56px;
          border:6px solid var(--rose-pale);
          border-top-color:var(--rose);
          border-radius:50%;
          animation:nipt-map-spin 1s linear infinite;
          margin:0 auto 14px;
        }
        .nipt-map-loading-text{
          font-family:var(--font-sans);
          font-size:15px;
          font-weight:600;
          color:var(--rose-deep);
        }
        @keyframes nipt-map-spin{ to{ transform:rotate(360deg); } }
        @media (prefers-reduced-motion:reduce){
          .nipt-map-spinner{ animation-duration:1.8s; }
        }
        .nipt-map-scale-wrap{
          position:relative;
          width:100%;
        }
        #provio-map{ width:100%; }
        /* Mobil: embed.js sätter iframens höjd till 600px och den ändras aldrig.
           När ett klinikkort fälls ut växer listan inuti ramen och kartan
           krymper till en liggande remsa. Högre ram ger plats åt båda. */
        @media (max-width:767px){
          #provio-map iframe{ height:960px !important; }
        }
        .nipt-map-fallback{
          position:absolute;
          top:50%; left:50%;
          transform:translate(-50%,-50%);
          z-index:3;
          width:min(420px, calc(100% - 48px));
          text-align:center;
        }
        .nipt-map-fallback-h{
          font-family:var(--font-serif);
          font-size:19px; line-height:1.3;
          color:var(--ink); margin:0 0 10px;
        }
        .nipt-map-fallback-b{
          font-size:14px; line-height:1.6;
          color:var(--body-text); margin:0 0 18px;
        }
      </style>

      <div class="nipt-map-card">
        <div class="nipt-map-loading" id="nipt-map-loading">
          <div class="nipt-map-spinner"></div>
          <div class="nipt-map-loading-text">Laster kartet&hellip;</div>
        </div>
        <div class="nipt-map-fallback" id="nipt-map-fallback" hidden>
          <p class="nipt-map-fallback-h">Kartet kunne ikke vises</p>
          <p class="nipt-map-fallback-b">Kartet inneholder Google Maps og vises derfor bare hvis du har godtatt informasjonskapsler for markedsføring.</p>
          <button type="button" class="pill-btn pill-rose pill-sm cmplz-manage-consent" id="nipt-map-consent">Endre innstillinger for informasjonskapsler</button>
        </div>
        <div class="nipt-map-scale-wrap" id="nipt-map-scale-wrap">
          <?php
        /* Djuplänk från kliniklistorna: ?klinik=<provio-id> öppnar den platsen
           direkt i kartan, med öppettider och bokning. Parametern är tom tills
           vi fått plats-id:n från Provio — då börjar den fungera av sig själv. */
        $nipt_sel = isset( $_GET['klinik'] ) ? sanitize_text_field( wp_unslash( $_GET['klinik'] ) ) : '';
        ?>
        <?php /* 2026-11-15: data-services-exclude döljer Göteborgskliniken (konkurrent; unik "Näsprov"). Se niptonline_clinic_blocked_ids(). */ ?>
        <div id="provio-map" data-collection="galenius" data-hide-filters="true" data-services-exclude="<?php echo esc_attr( NIPT_MAP_EXCLUDE_SERVICE ); ?>"<?php
          if ( $nipt_sel ) echo ' data-selected-id="' . esc_attr( $nipt_sel ) . '"';
        ?>></div>
        </div>
      </div>
      <script src="https://provio.nu/embed.js"></script>
      <script>
        (function(){
          var loading = document.getElementById('nipt-map-loading');
          var card = document.querySelector('.nipt-map-card');
          var wrap = document.getElementById('nipt-map-scale-wrap');
          var target = document.getElementById('provio-map');
          if(!loading || !card || !wrap || !target){ return; }
          var fb = document.getElementById('nipt-map-fallback');
          var fbH = fb && fb.querySelector('.nipt-map-fallback-h');
          var fbB = fb && fb.querySelector('.nipt-map-fallback-b');
          var fbBtn = document.getElementById('nipt-map-consent');
          var fbBText = fbB ? fbB.textContent : '';
          var done = false;
          var failTimer = null;

          function hasConsent(){
            try { return typeof cmplz_has_consent === 'function' && cmplz_has_consent('marketing'); } catch(e){ return false; }
          }
          function hideFallback(){ if(fb){ fb.hidden = true; fb.style.display = 'none'; } }
          function showFallback(){
            if(!fb){ return; }
            /* Har besökaren redan godkänt är cookies inte orsaken — visa då en
               annan text och ingen cookieknapp. */
            var ok = hasConsent();
            if(fbH){ fbH.textContent = ok ? 'Kartet kunne ikke lastes' : 'Kartet kunne ikke vises'; }
            if(fbB){ fbB.textContent = ok ? 'Last inn siden på nytt og prøv igjen.' : fbBText; }
            if(fbBtn){ fbBtn.hidden = ok; fbBtn.style.display = ok ? 'none' : ''; }
            fb.style.display = '';
            fb.hidden = false;
          }

          /* Kartan är klar när målet fått höjd. Observatören lever tills dess —
             även efter 6 s-fallbacken — så att en karta som laddas EFTER att
             besökaren godkänt cookies i efterhand döljer både spinnern och
             förklaringsrutan (tidigare låg rutan kvar ovanpå kartan). */
          function fit(){
            if(done || !target.offsetHeight){ return; }
            done = true;
            observer.disconnect();
            if(failTimer){ clearTimeout(failTimer); failTimer = null; }
            loading.style.display = 'none';
            hideFallback();
          }
          var observer = new MutationObserver(fit);
          observer.observe(target, { childList:true, subtree:true });

          function giveUp(){
            failTimer = null;
            if(done){ return; }
            if(target.offsetHeight){ fit(); return; }
            loading.style.display = 'none';
            showFallback();
          }
          /* Sista utväg efter 6 s: har cookie-blockeraren stoppat Provios script
             har ingenting renderats — visa en förklaring i stället för en tom
             ruta eller en evig spinner. */
          failTimer = setTimeout(giveUp, 6000);

          /* Besökaren godkänner marknadsföring EFTER att förklaringsrutan visats:
             Complianz släpper då igenom Provios script utan sidomladdning. Göm
             rutan, visa spinnern och vänta på kartan (max 10 s). */
          document.addEventListener('cmplz_enable_category', function(e){
            var c = e && e.detail && e.detail.category;
            if(c && c !== 'marketing'){ return; }
            if(done){ return; }
            hideFallback();
            loading.style.display = '';
            if(failTimer){ clearTimeout(failTimer); }
            failTimer = setTimeout(giveUp, 10000);
          });

          /* Knappen #nipt-map-consent har klassen cmplz-manage-consent, och
             Complianz 7.x lyssnar på klick på just `button.cmplz-manage-consent`
             och öppnar då samtyckesbannern (cmplz_set_banner_status('show')).
             Inget eget klickhanterare behövs. Den tidigare varianten anropade
             window.cmplz_show_banner / cmplz_manage_consent, som inte finns i
             Complianz, så ingenting hände (särskilt på mobil, där den flytande
             "Hantera samtycke"-fliken är dold: manage_consent_options =
             hover-hide-mobile). */

          /* 2026-10-08: data-selected-id (ovan) sätter bara kartans nål/zoom
             vid första sidladdningen — vänsterkolumnens klinikkort (med
             öppettider och bokning) öppnas INTE av det ensamt, bekräftat av
             ägaren vid test. Provios embed.js exponerar en separat,
             postMessage-baserad metod (ProvioMap.selectLocation(id)) som
             motsvarar ett riktigt klick i listan — den kallas här efter att
             iframen signalerat att den är klar ('ready'-eventet), eftersom
             ett anrop innan dess inte skulle hinna fram till rätt vy. */
          var niptSelId = <?php echo wp_json_encode( $nipt_sel ); ?>;
          if(niptSelId && window.ProvioMap && typeof window.ProvioMap.on === 'function'){
            window.ProvioMap.on('ready', function(){
              window.ProvioMap.selectLocation(niptSelId);
            });
          }

          /* Statistik: vilken klinik/ort som väljs i kartan (Umami, utan besökardata).
             Provio skickar 'locationSelected' men dokumenterar inte fälten, så id
             letas upp i några vanliga fält och slås upp mot vår egen klinikslista.
             Hittas inget id skickas bara fältnamnen (aldrig värden) så vi kan se
             formen i Umami. Embed-skriptet kan laddas först efter cookiesamtycke,
             därför väntar vi på ProvioMap i upp till 2 min. */
          var niptClinics = <?php
            $nipt_by_id = [];
            foreach ( niptonline_clinics( '*' ) as $cid => $cc ) {
              $nipt_by_id[ $cid ] = [ 'o' => $cc['ort'], 'k' => $cc['name'] ];
            }
            echo wp_json_encode( $nipt_by_id );
          ?>;
          function niptTrack(name, data){
            if(window.umami && typeof window.umami.track === 'function'){ window.umami.track(name, data); }
          }
          var niptLastSel = '';
          function niptOnSelect(d){
            var o = d || {}, inner = o.location || o.data || {};
            var id = o.id || o.locationId || o.location_id || inner.id || inner.locationId || '';
            var c = niptClinics[id];
            if(c){
              if(id === niptLastSel){ return; }
              niptLastSel = id;
              niptTrack('clinic_selected', { ort: c.o, klinik: c.k });
            } else {
              niptTrack('clinic_selected_unknown', { falt: Object.keys(o).concat(Object.keys(inner)).join(',').slice(0, 120) });
            }
          }
          var niptTries = 0;
          var niptWait = setInterval(function(){
            niptTries++;
            if(window.ProvioMap && typeof window.ProvioMap.on === 'function'){
              clearInterval(niptWait);
              window.ProvioMap.on('locationSelected', niptOnSelect);
            } else if(niptTries > 240){
              clearInterval(niptWait);
            }
          }, 500);
        })();
      </script>
    </div>
  </section>

<?php
niptonline_faq_section( [], [ 'heading' => 'Vanlige spørsmål om NIPT og prøvetaking' ] );
niptonline_landing_cta( [
  'heading' => 'Bestill NIPT-testen din i dag',
  'lead'    => 'Velg prøvepakke, og deretter klinikken i Sverige som passer deg best.',
] );
?>

<script>
/* Djuplänk /har-finns-vi/#karta (t.ex. från "Så går det till"): se till att sidan faktiskt hamnar vid kartan
   även när layouten ändras efter laddning (bilder, priskort, smooth scroll). */
(function () {
  if (location.hash !== '#karta') return;
  function go() { var el = document.getElementById('karta'); if (el) el.scrollIntoView({ behavior: 'instant', block: 'start' }); }
  window.addEventListener('load', function () { go(); setTimeout(go, 400); });
})();
</script>

<?php get_footer(); ?>

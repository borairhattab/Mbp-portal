<?php get_header(); ?>

<?php
niptonline_landing_hero( [
  'eyebrow'         => 'Provtagning',
  'h1'              => 'Här finns vi',
  'lead'            => 'Vi finns från Ystad till Kiruna. Hitta en av våra anslutna kliniker nära dig.',
  'center'          => true,
  'h1_size'         => '44px',
  'secondary_label' => 'Till provtagningsställen',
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
        <h2 class="heading-lg" style="font-size:30px;line-height:1.22;margin-bottom:16px;">Hitta din närmsta klinik</h2>
        <p style="font-size:17px;line-height:1.6;">När ditt provkit har kommit hem tar du med det till valfri klinik. Hittar du ingen klinik nära dig går det också bra att be din lokala vårdcentral om hjälp med provtagningen — allt som behövs finns redan i provkitet.</p>
        <p style="margin-top:14px;font-size:15px;line-height:1.6;color:#6e1f3b;font-weight:600;">Många kliniker tar emot drop-in, men vissa kräver tidsbokning — kontrollera detta noga innan du åker.</p>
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
          <div class="nipt-map-loading-text">Laddar karta&hellip;</div>
        </div>
        <div class="nipt-map-fallback" id="nipt-map-fallback" hidden>
          <p class="nipt-map-fallback-h">Kartan kunde inte visas</p>
          <p class="nipt-map-fallback-b">Kartan innehåller Google Maps och visas därför bara om du godkänt cookies för marknadsföring. Du hittar alla orter i listan längre ned på sidan.</p>
          <button type="button" class="pill-btn pill-rose pill-sm cmplz-manage-consent" id="nipt-map-consent">Ändra cookieinställningar</button>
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
            if(fbH){ fbH.textContent = ok ? 'Kartan kunde inte laddas' : 'Kartan kunde inte visas'; }
            if(fbB){ fbB.textContent = ok ? 'Ladda om sidan och försök igen. Du hittar alla orter i listan längre ned på sidan.' : fbBText; }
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

  <!-- ORTER -->
  <section id="provtagningsstallen" style="padding:0 0 76px;">
    <div class="wrap" style="max-width:980px;">
      <div class="eyebrow reveal" style="margin-bottom:16px;">Var finns provtagning?</div>
      <h2 class="heading-lg reveal" style="font-size:30px;line-height:1.22;margin-bottom:16px;">Provtagning på över <?php echo (int) niptonline_n_orter(); ?> orter i hela Sverige</h2>
      <p class="reveal" style="font-size:15px;line-height:1.7;max-width:680px;margin-bottom:30px;">
        Totalt finns över <?php echo (int) niptonline_n_total(); ?> provtagningsställen, från Ystad i söder till Kiruna i norr. Här är de största orterna — sök i kartan ovan för att se samtliga, inklusive mindre orter och mobila vårdenheter.
      </p>
      <ul class="nipt-ort-grid reveal">
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-stockholm/' ) ); ?>">Stockholm &rarr;</a><span class="nipt-ort-c"><?php echo esc_html( niptonline_places_text( niptonline_clinic_count( [ 'stockholm_inner', 'stockholm_south', 'stockholm_west' ] ) ) ); ?></span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-goteborg/' ) ); ?>">Göteborg &rarr;</a><span class="nipt-ort-c"><?php echo esc_html( niptonline_places_text( niptonline_clinic_count( [ 'goteborg' ] ) ) ); ?></span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-malmo/' ) ); ?>">Malmö &rarr;</a><span class="nipt-ort-c"><?php echo esc_html( niptonline_places_text( niptonline_clinic_count( [ 'malmo' ] ) ) ); ?></span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-uppsala/' ) ); ?>">Uppsala &rarr;</a><span class="nipt-ort-c"><?php echo esc_html( niptonline_places_text( niptonline_clinic_count( [ 'uppsala' ] ) ) ); ?></span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-vasteras/' ) ); ?>">Västerås &rarr;</a><span class="nipt-ort-c"><?php echo esc_html( niptonline_places_text( niptonline_clinic_count( [ 'vasteras' ] ) ) ); ?></span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-orebro/' ) ); ?>">Örebro &rarr;</a><span class="nipt-ort-c"><?php echo esc_html( niptonline_places_text( niptonline_clinic_count( [ 'orebro' ] ) ) ); ?></span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-linkoping/' ) ); ?>">Linköping &rarr;</a><span class="nipt-ort-c"><?php echo esc_html( niptonline_places_text( niptonline_clinic_count( [ 'linkoping' ] ) ) ); ?></span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-helsingborg/' ) ); ?>">Helsingborg &rarr;</a><span class="nipt-ort-c"><?php echo esc_html( niptonline_places_text( niptonline_clinic_count( [ 'helsingborg' ] ) ) ); ?></span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-jonkoping/' ) ); ?>">Jönköping &rarr;</a><span class="nipt-ort-c"><?php echo esc_html( niptonline_places_text( niptonline_clinic_count( [ 'jonkoping' ] ) ) ); ?></span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-malmo/' ) ); ?>">Lund &rarr;</a><span class="nipt-ort-c"><?php echo esc_html( niptonline_places_text( niptonline_clinic_count( [ 'malmo_region' ], 'Lund' ) ) ); ?></span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-umea/' ) ); ?>">Umeå &rarr;</a><span class="nipt-ort-c"><?php echo esc_html( niptonline_places_text( niptonline_clinic_count( [ 'umea' ] ) ) ); ?></span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-gavle/' ) ); ?>">Gävle &rarr;</a><span class="nipt-ort-c"><?php echo esc_html( niptonline_places_text( niptonline_clinic_count( [ 'gavle' ] ) ) ); ?></span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-boras/' ) ); ?>">Borås &rarr;</a><span class="nipt-ort-c"><?php echo esc_html( niptonline_places_text( niptonline_clinic_count( [ 'boras' ] ) ) ); ?></span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-sodertalje/' ) ); ?>">Södertälje &rarr;</a><span class="nipt-ort-c"><?php echo esc_html( niptonline_places_text( niptonline_clinic_count( [ 'sodertalje' ] ) ) ); ?></span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-eskilstuna/' ) ); ?>">Eskilstuna &rarr;</a><span class="nipt-ort-c"><?php echo esc_html( niptonline_places_text( niptonline_clinic_count( [ 'eskilstuna' ] ) ) ); ?></span></li>
      </ul>
      <p class="reveal" style="font-size:14.5px;line-height:1.7;max-width:680px;margin-top:26px;color:var(--body-text);">
        Hittar du ingen ort nära dig går det bra att be din lokala vårdcentral om hjälp med provtagningen — allt som behövs finns redan i provkitet.
      </p>
    </div>
  </section>

  <!-- FLER ORTER -->
  <section style="padding:0 0 76px;background:var(--blush);padding-top:64px;">
    <div class="wrap" style="max-width:980px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Fler orter</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:16px;">Provtagning i övriga landet</h2>
      <p class="reveal" style="font-size:15px;line-height:1.7;max-width:680px;margin-bottom:28px;">
        I glesare områden täcker varje mottagning ett större upptagningsområde. Varje sida visar vilka orter mottagningen betjänar.
      </p>
      <ul class="nipt-ort-grid reveal">
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-norrkoping/' ) ); ?>">Norrköping &rarr;</a><span class="nipt-ort-c"><?php echo esc_html( niptonline_places_text( niptonline_clinic_count( [ 'norrkoping' ] ) ) ); ?></span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-kalmar/' ) ); ?>">Kalmar &rarr;</a><span class="nipt-ort-c">Kalmar län och Öland</span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-karlstad/' ) ); ?>">Karlstad &rarr;</a><span class="nipt-ort-c">hela Värmland</span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-lulea/' ) ); ?>">Luleå &rarr;</a><span class="nipt-ort-c">Norrbotten</span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-kiruna/' ) ); ?>">Kiruna &rarr;</a><span class="nipt-ort-c">norra Norrbotten</span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-ostersund/' ) ); ?>">Östersund &rarr;</a><span class="nipt-ort-c">hela Jämtland</span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-sundsvall/' ) ); ?>">Sundsvall &rarr;</a><span class="nipt-ort-c">Västernorrland</span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-skelleftea/' ) ); ?>">Skellefteå &rarr;</a><span class="nipt-ort-c">norra Västerbotten</span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-falun/' ) ); ?>">Falun &rarr;</a><span class="nipt-ort-c">Dalarna</span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-vaxjo/' ) ); ?>">Växjö &rarr;</a><span class="nipt-ort-c">hela Kronoberg</span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-karlskrona/' ) ); ?>">Karlskrona &rarr;</a><span class="nipt-ort-c">hela Blekinge</span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-halmstad/' ) ); ?>">Halmstad &rarr;</a><span class="nipt-ort-c">södra Halland</span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-kristianstad/' ) ); ?>">Kristianstad &rarr;</a><span class="nipt-ort-c">östra Skåne</span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-skovde/' ) ); ?>">Skövde &rarr;</a><span class="nipt-ort-c">Skaraborg</span></li>
          <li><a class="nipt-ort-n" href="<?php echo esc_url( home_url( '/nipt-uddevalla/' ) ); ?>">Uddevalla &rarr;</a><span class="nipt-ort-c">Fyrbodal</span></li>
      </ul>
      <div class="reveal" style="margin-top:34px;"><?php niptonline_no_slots_notice( '', true ); ?></div>
    </div>
  </section>

<?php
niptonline_faq_section( [], [ 'heading' => 'Vanliga frågor om NIPT och provtagning' ] );
niptonline_landing_cta( [
  'heading' => 'Beställ ditt NIPT-test idag',
  'lead'    => 'Provkitet skickas hem till dig — sedan väljer du den klinik som passar dig bäst.',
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

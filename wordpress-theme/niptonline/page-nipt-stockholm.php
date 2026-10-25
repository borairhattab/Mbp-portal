<?php get_header(); ?>

<!-- HERO -->
  <section style="padding:40px 0 30px;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow hero-anim-1" style="margin-bottom:18px;">NIPT i Stockholm</div>
      <h1 class="display-h hero-anim-2" style="font-size:40px;line-height:1.16;letter-spacing:-0.01em;">
        NIPT i Stockholm — provtagning på 28 ställen i staden
      </h1>
      <p class="hero-anim-3" style="margin-top:20px;font-size:17px;line-height:1.65;">
        Beställ hem provkitet, lämna blodprovet i din stadsdel och få svar i patientportalen inom 6–10 arbetsdagar. Från 3 990 kr, allt inkluderat.
      </p>
    </div>
  </section>

  <section style="padding:0 0 46px;">
    <div class="wrap"><?php niptonline_trust_row(); ?></div>
  </section>

  <?php niptonline_no_slots_notice( 'Stockholm' ); ?>

  <!-- SÅ GÖR DU -->
  <section style="padding:0 0 60px;">
    <div class="wrap" style="max-width:760px;">
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:16px;">Så gör du i Stockholm</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Du beställer NIPT direkt här på niptonline.se — ingen remiss från barnmorska eller vårdcentral behövs, och ingen väntelista. Vi skickar provkitet till din adress inom 24 timmar efter beställningen, och det innehåller allt som behövs, inklusive förbetald returfrakt.</p>
        <p>Sedan tar du med kitet till ett av 28 provtagningsställen i Stockholms tätort, eller något av de 40 i länet. Det finns provtagning i innerstan, i söderort och i västerort, samt i Solna, Täby, Järfälla, Sollentuna, Södertälje och Norrtälje. Blodprovet tas från graviditetsvecka 10+0. Du betalar ingenting på plats.</p>
        <p>Provet skickas till ett Swedac-ackrediterat laboratorium i Göteborg för analys. Svaret levereras i din krypterade patientportal, och du har en egen ansvarig läkare genom hela processen.</p>
      </div>
    </div>
  </section>

  <!-- PROVTAGNINGSSTÄLLEN -->
  <section style="padding:60px 0;background:var(--blush);">
    <div class="wrap" style="max-width:860px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Provtagningsställen</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:26px;">Här lämnar du blodprovet i Stockholm</h2>
      <div class="reveal">
      <?php niptonline_clinic_list( 'stockholm_inner', 'Innerstan' ); ?>
      <?php niptonline_clinic_list( 'stockholm_south', 'Söderort' ); ?>
      <?php niptonline_clinic_list( 'stockholm_west', 'Västerort' ); ?>
      <h3 class="nipt-cl-h" style="margin-top:32px;">Övriga Stockholms län <span><?php echo count( niptonline_clinics( 'stockholm_county' ) ); ?> st</span></h3>
      <?php niptonline_clinic_list_by_ort( 'stockholm_county' ); ?>
      </div>
      <p class="reveal" style="font-size:14px;line-height:1.7;margin-top:22px;color:var(--body-text);">
        Totalt 40 provtagningsställen i Stockholms län. Många tar emot drop-in, men vissa kräver tidsbokning — kontrollera innan du åker. Se <a href="<?php echo esc_url( home_url( '/har-finns-vi/' ) ); ?>" style="color:var(--rose-deep);font-weight:600;">kartan över samtliga provtagningsställen</a> för öppettider och besöksdagar.
      </p>
    </div>
  </section>

  <!-- ALLT INGÅR -->
  <section style="padding:60px 0;">
    <div class="wrap" style="max-width:860px;"><div class="reveal"><?php niptonline_included_block(); ?></div></div>
  </section>

  <!-- FAQ -->
  <section style="padding:0 0 70px;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Vanliga frågor</div>
      <h2 class="heading-lg reveal" style="font-size:28px;margin-bottom:8px;">NIPT i Stockholm</h2>
      <div class="reveal"><div id="faq-list"></div></div>
    </div>
  </section>

<?php
$nipt_local_faq = [
  'Var kan jag lämna blodprov för NIPT i Stockholm?' => 'På 28 provtagningsställen i tätorten och 40 i länet. I innerstan finns bland annat Unilabs på Hantverkargatan, Fleminggatan, Surbrunnsgatan, Döbelnsgatan, Östermalmsgatan, Grevgatan, Sandhamnsgatan, Liljeholmstorget, Ringvägen och Tideliusgatan, samt SYNLAB vid Sabbatsberg, Sophiahemmet och Stureplan. I söderort och västerort finns provtagning i Älvsjö, Skärholmen, Bagarmossen, Hägersten, Vällingby, Spånga, Kista, Hässelby och Bromma.',
  'Vad kostar NIPT i Stockholm?' => 'Från 3 990 kr, samma pris som i hela landet. Provtagning, frakt, returfrakt, analys och provsvar via läkare ingår — inga avgifter tillkommer och du betalar ingenting till provtagningsstället.',
  'Behöver jag remiss eller tidsbokning?' => 'Ingen remiss behövs — du beställer direkt själv. Många provtagningsställen tar emot drop-in, men vissa kräver tidsbokning. Kontrollera i kartan innan du åker.',
  'Var analyseras provet?' => 'I Göteborg, hos vår samarbetspartner Life Genomics — ett laboratorium ackrediterat av Swedac enligt ISO 15189.',
  'Från vilken graviditetsvecka kan jag ta NIPT?' => 'Från vecka 10+0. Beställ gärna några dagar innan, så att provkitet hinner komma hem.',
  'Hur snabbt får jag svar?' => 'Normalt 6–10 arbetsdagar från att provet kommit fram till laboratoriet. Svaret levereras i din krypterade patientportal.'
];
niptonline_faq_schema( $nipt_local_faq );
niptonline_places_schema( [ 'stockholm_inner', 'stockholm_south', 'stockholm_west', 'stockholm_county' ], 'Stockholm' );
?>
<script>
  var faq = <?php echo wp_json_encode( array_map( function ( $q, $a ) { return [ 'q' => $q, 'a' => $a ]; }, array_keys( $nipt_local_faq ), $nipt_local_faq ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); ?>;
  var list = document.getElementById('faq-list');
  faq.forEach(function (item) {
    var d = document.createElement('div');
    d.style.borderTop = '1px solid var(--mist)';
    d.innerHTML =
      '<div class="faq-q" style="display:flex;align-items:center;justify-content:space-between;padding:20px 2px;cursor:pointer;">' +
        '<h3 style="font-size:16px;font-family:var(--font-sans);font-weight:600;color:var(--ink);margin:0;padding-right:20px;">' + item.q + '</h3>' +
        '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" style="flex-shrink:0;transition:transform 200ms ease;"><path d="M6 9L12 15L18 9" stroke="var(--body-text)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>' +
      '</div>' +
      '<div class="faq-answer" style="overflow:hidden;max-height:0;transition:max-height 280ms ease;"><p style="padding:0 2px 22px;font-size:14px;line-height:1.6;max-width:640px;">' + item.a + '</p></div>';
    var q = d.querySelector('.faq-q'), a = d.querySelector('.faq-answer'), c = d.querySelector('svg');
    q.addEventListener('click', function () {
      var open = a.style.maxHeight && a.style.maxHeight !== '0px';
      a.style.maxHeight = open ? '0px' : a.scrollHeight + 'px';
      c.style.transform = open ? '' : 'rotate(180deg)';
    });
    list.appendChild(d);
  });
</script>

  <!-- CTA -->
  <section style="background:var(--rose-deep);padding:84px 0;">
    <div class="wrap" style="text-align:center;max-width:600px;margin:0 auto;">
      <div class="eyebrow" style="color:var(--rose-pale);margin-bottom:18px;justify-content:center;display:flex;">Redo?</div>
      <h2 class="heading-lg" style="font-size:31px;line-height:1.2;color:var(--white);">Beställ NIPT idag</h2>
      <p style="margin-top:18px;font-size:16px;line-height:1.6;color:rgba(255,255,255,0.82);">Vi skickar provkitet inom 24 timmar. Svar i din patientportal inom 6–10 arbetsdagar.</p>
      <a href="<?php echo esc_url( home_url( '/nipt-pris/' ) ); ?>" class="pill-btn pill-white" style="margin-top:28px;">Se provpaket &amp; pris</a>
    </div>
  </section>
<?php get_footer(); ?>

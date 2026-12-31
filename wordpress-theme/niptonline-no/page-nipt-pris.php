<?php get_header(); ?>

<!-- HERO -->
  <section style="padding:40px 0 34px;text-align:center;">
    <div class="wrap" style="max-width:720px;margin:0 auto;">
      <div class="eyebrow hero-anim-1" style="justify-content:center;display:flex;margin-bottom:20px;">Priser</div>
      <h1 class="display-h hero-anim-2" style="font-size:44px;line-height:1.15;letter-spacing:-0.01em;">
        Hva koster NIPT?
      </h1>
      <p class="hero-anim-3" style="margin-top:20px;font-size:17px;line-height:1.6;">
        NIPT koster fra 5 290 NOK hos oss. Blodprøvetaking i Sverige, analyse og prøvesvar fra lege er inkludert i prisen.
      </p>
    </div>
  </section>

  <section style="padding:0 0 40px;">
    <div class="wrap"><?php niptonline_trust_row(); ?></div>
  </section>

  <!-- PROVPAKET -->
  <section id="priser" style="padding:0 0 56px;">
    <div class="wrap">
      <?php niptonline_tier_switch(); ?>
      <div class="tier-grid" data-active="single">

        <?php niptonline_tier_cards(); ?>
      </div>

      <p class="reveal" style="max-width:720px;margin-top:22px;font-size:12px;line-height:1.5;color:var(--body-text);">
        * Påvisning av Y-kromosom angir «minst én gutt» eller «bare jenter». Ved tvillingsvangerskap kan kjønnet ikke bestemmes for hvert foster, og kjønnskromosomavvik inngår ikke.
      </p>

      <p class="reveal" style="margin-top:18px;">
        <a href="<?php echo esc_url( home_url( '/sammenlign-pakker/' ) ); ?>" class="text-link">Se nøyaktig hva som er med i hver pakke <svg width="13" height="13" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
      </p>
    </div>
  </section>

  <!-- VARSEL: PRØVEN MÅ TAS I SVERIGE -->
  <section style="padding:0 0 24px;">
    <div class="wrap reveal" style="max-width:720px;"><?php niptonline_no_sample_warning(); ?></div>
  </section>

  <!-- LEVERING AV PRØVESETT -->
  <section style="padding:0 0 56px;">
    <div class="wrap reveal" style="max-width:720px;">
      <h2 style="font-size:21px;line-height:1.3;">Velg hvordan du får prøvesettet</h2>
      <div style="margin-top:14px;border:1px solid var(--mist);border-radius:var(--r-card);background:var(--white);overflow:hidden;">
        <div style="display:flex;justify-content:space-between;gap:16px;padding:18px 22px;">
          <span style="font-size:15px;line-height:1.5;">Klart for deg på klinikken i Strömstad <span style="color:var(--body-text);">(kun mandager)</span></span>
          <strong style="font-size:15px;white-space:nowrap;">Gratis</strong>
        </div>
        <div style="display:flex;justify-content:space-between;gap:16px;padding:18px 22px;border-top:1px solid var(--mist);">
          <span style="font-size:15px;line-height:1.5;">Sendt hjem til deg i Norge <span style="display:block;color:var(--body-text);">Husk å ta det med til klinikken i Sverige.</span></span>
          <strong style="font-size:15px;white-space:nowrap;">Gratis</strong>
        </div>
      </div>
    </div>
  </section>

  <!-- ALLT INGÅR -->
  <section style="padding:0 0 56px;">
    <div class="wrap" style="max-width:900px;"><div class="reveal"><?php niptonline_included_block(); ?></div></div>
  </section>

  <!-- PRISMATCHNING -->
  <section style="padding:0 0 64px;">
    <div class="wrap" style="max-width:900px;"><div class="reveal"><?php niptonline_pricematch_box(); ?></div></div>
  </section>

  <!-- VARFÖR PRISET SER UT SÅ HÄR -->
  <section style="padding:64px 0;background:var(--blush);">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:16px;">Hvorfor prisen er som den er</div>
      <h2 class="heading-lg reveal" style="font-size:30px;line-height:1.22;margin-bottom:20px;">En digital modell, ikke en billigere analyse</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Vi har ingen venteliste og ikke noe køsystem. Du bestiller selv, velger klinikk i Sverige og tar blodprøven der.</p>
        <p>Det er denne modellen som gjør prisen mulig – ikke en enklere analyse. Prøven din analyseres på det samme Swedac-akkrediterte laboratoriet uansett hvilken pakke du velger. Forskjellen mellom pakkene er hvor mange kromosomavvik analysen omfatter, ingenting annet.</p>
      </div>
    </div>
  </section>

  <!-- VAR ANALYSERAS -->
  <section style="padding:70px 0;">
    <div class="wrap" style="max-width:980px;"><div class="reveal"><?php niptonline_lab_block(); ?></div></div>
  </section>

  <!-- FAQ -->
  <section style="padding:0 0 76px;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:16px;">Vanlige spørsmål om pris</div>
      <h2 class="heading-lg reveal" style="font-size:30px;margin-bottom:28px;">Det du lurer på om prisen</h2>
      <div class="reveal"><div id="faq-list"></div></div>
      <p class="reveal" style="margin-top:28px;">
        <a href="<?php echo esc_url( home_url( '/vanlige-sporsmal/' ) ); ?>" class="pill-btn pill-rose">Flere vanlige spørsmål</a>
      </p>
    </div>
  </section>

<?php
// Ägaren 2026-12-26: ingen fraktavgift (kit hem till Norge betalas av oss). Strömstad: hämtas på kliniken.
$nipt_pris_faq = [
  'Hva koster NIPT?' => 'NIPT koster fra 5 290 NOK hos Nipt Online. Basic koster 5 290 NOK, Standard 5 990 NOK og Pro 7 490 NOK. Tvillingpakkene koster 5 290 NOK (Twins Basic) og 7 490 NOK (Twins Pro).',
  'Kommer det avgifter i tillegg til prisen?' => 'Blodprøvetakingen, analysen og prøvesvaret fra lege er inkludert i prisen, og du betaler ingenting til klinikken. Velger du en annen klinikk enn Strömstad, sender vi prøvesettet gratis hjem til deg i Norge. Husk da å ta settet med til klinikken i Sverige. Reisen til Sverige dekker du selv.',
  'Er ultralyd inkludert?' => 'Nei. Ultralyd er en egen undersøkelse og inngår ikke i prisen. I Norge tilbys alle gravide gratis tidlig ultralyd i svangerskapsuke 11–14. Et tidlig ultralyd anbefales for å fastslå svangerskapsuke og antall fostre, men det er ikke et krav for å ta NIPT. Oppgi i bestillingen det du vet om svangerskapsuke og eventuelle tvillinger, så har legen din det grunnlaget. NIPT erstatter ikke de vanlige ultralydundersøkelsene i svangerskapsomsorgen.',
  'Når bør jeg bestille?' => 'Testen kan tas fra svangerskapsuke 10+0. Får du prøvesettet sendt hjem, kommer posttiden i tillegg. Bestill derfor i god tid, og husk å ta settet med til klinikken. I Strömstad tar vi prøver kun på mandager.',
  'Kan man få NIPT gratis?' => 'Det offentlige tilbyr gratis NIPT for trisomi 13, 18 og 21 til dem som er 35 år eller eldre ved termin, eller som har en annen indikasjon. Utvidet NIPT med kjønnskromosomavvik og mikrodelesjoner inngår ikke i det offentlige tilbudet.',
  'Kan betalingen deles opp?' => 'Ja. Du betaler ved bestilling, med kort eller Klarna, og kan dele opp betalingen med Klarna.',
  'Hva skjer hvis prøven ikke kan analyseres?' => 'Da får du tilbud om en ny prøve uten ekstra kostnad. Hvis heller ikke den nye prøven gir svar, har du rett til tilbakebetaling av 100 prosent av kjøpesummen.',
  'Hva er forskjellen på ulike NIPT-tester?' => 'Prisen er bare en del av bildet. Analyseomfang, laboratorieakkreditering, helsetjenesteyter og hva som faktisk er inkludert, varierer mellom leverandørene.',
];
niptonline_faq_schema( $nipt_pris_faq );
?>
<script>
  var faq = <?php echo wp_json_encode( array_map( function ( $q, $a ) { return [ 'q' => $q, 'a' => $a ]; }, array_keys( $nipt_pris_faq ), $nipt_pris_faq ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); ?>;
  var list = document.getElementById('faq-list');
  faq.forEach(function (item) {
    var d = document.createElement('div');
    d.style.borderTop = '1px solid var(--mist)';
    d.innerHTML =
      '<div class="faq-q" style="display:flex;align-items:center;justify-content:space-between;padding:22px 2px;cursor:pointer;">' +
        '<h3 style="font-size:16px;font-family:var(--font-sans);font-weight:600;color:var(--ink);margin:0;padding-right:20px;">' + item.q + '</h3>' +
        '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" style="flex-shrink:0;transition:transform 200ms ease;"><path d="M6 9L12 15L18 9" stroke="var(--body-text)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>' +
      '</div>' +
      '<div class="faq-answer" style="overflow:hidden;max-height:0;transition:max-height 280ms ease;"><p style="padding:0 2px 24px;font-size:14px;line-height:1.6;max-width:640px;">' + item.a + '</p></div>';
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
  <section style="background:var(--rose-deep);padding:88px 0;">
    <div class="wrap" style="text-align:center;max-width:600px;margin:0 auto;">
      <div class="eyebrow" style="color:var(--rose-pale);margin-bottom:18px;justify-content:center;display:flex;">Klar?</div>
      <h2 class="heading-lg" style="font-size:32px;line-height:1.2;color:var(--white);">Bestill NIPT i dag</h2>
      <p style="margin-top:18px;font-size:16px;line-height:1.6;color:rgba(255,255,255,0.82);">Svar i pasientportalen din innen 6–10 virkedager.</p>
      <a href="<?php echo esc_url( home_url( '/#priser' ) ); ?>" class="pill-btn pill-white" style="margin-top:30px;">Se prøvepakker og priser</a>
    </div>
  </section>
<?php get_footer(); ?>

<?php get_header(); ?>

  <section style="padding:40px 0 30px;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow hero-anim-1" style="margin-bottom:18px;">Kjønnsbestemmelse</div>
      <h1 class="display-h hero-anim-2" style="font-size:40px;line-height:1.16;letter-spacing:-0.01em;">
        Kan NIPT vise barnets kjønn?
      </h1>
      <p class="hero-anim-3" style="margin-top:20px;font-size:17px;line-height:1.65;">
        Ja — fra samme tidspunkt som de andre resultatene dine. Kjønnsbestemmelse er et gratis tilvalg i alle pakkene våre.
      </p>
    </div>
  </section>

  <section style="padding:0 0 56px;">
    <div class="wrap" style="max-width:760px;">
      <div class="reveal" style="background:var(--white);border:1px solid var(--mist);border-left:3px solid var(--rose);border-radius:var(--r-card-sm);padding:26px 28px;">
        <h2 style="font-family:var(--font-serif);font-size:21px;line-height:1.3;color:var(--ink);margin:0 0 12px;">Slik fungerer det</h2>
        <p style="font-size:14.5px;line-height:1.65;margin:0;">NIPT kan påvise om det finnes Y-kromosom-materiale i prøven, fra samme tidspunkt som de andre resultatene (10+0). Hos niptonline.no er kjønnsbestemmelse et gratis tilvalg i alle pakkene — du velger det når du bestiller, uten ekstra kostnad.</p>
      </div>
    </div>
  </section>

  <section style="padding:56px 0;background:var(--blush);">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Unntak</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:20px;">Ved tvillingsvangerskap</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Ved tvillingsvangerskap kan svaret bare angis som <strong>«bare jenter»</strong> eller <strong>«minst én gutt»</strong> — ikke for hvert foster. Det skyldes måten analysen virker på ved tvillinger, der DNA fra begge fostrene blandes i samme blodprøve.</p>
        <?php if ( niptonline_has_page( 'nipt-tvillingar' ) ) : ?><p><a href="<?php echo esc_url( home_url( '/nipt-tvillingar/' ) ); ?>" style="color:var(--rose-deep);font-weight:600;">Les mer om NIPT ved tvillinger</a>.</p><?php endif; ?>
      </div>
    </div>
  </section>

  <section style="padding:56px 0;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Reglene</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:18px;">Fullt tillatt i Sverige</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>I Norge skal NIPT vanligvis ikke brukes til å få opplysninger om fosterets kjønn. Hos oss tas blodprøven i Sverige, av en svensk helsetjenesteyter og etter svensk regelverk, og der er det fullt tillatt å få vite kjønnet.</p>
        <p>Å ville vite barnets kjønn på forhånd er verken upassende eller uvanlig. Det er en like god grunn til å bestille NIPT som å ville vite sannsynligheten for kromosomavvik. Du velger selv om du vil vite kjønnet eller ikke, uansett hvilken pakke du bestiller.</p>
      </div>
    </div>
  </section>

  <section style="padding:0 0 70px;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Vanlige spørsmål</div>
      <h2 class="heading-lg reveal" style="font-size:28px;margin-bottom:8px;">Om kjønnsbestemmelse</h2>
      <div class="reveal"><div id="faq-list"></div></div>
    </div>
  </section>

<?php
$nipt_page_faq = [
  'Kan NIPT vise barnets kjønn – hvor sikkert?' => 'Ja – NIPT kan påvise om det finnes Y-kromosom-materiale i prøven, fra samme tidspunkt som de andre resultatene (10+0). Hos niptonline.no er kjønnsbestemmelse et gratis tilvalg i alle pakkene – du velger det når du bestiller. Ved tvillingsvangerskap kan svaret bare angis som «bare jenter» eller «minst én gutt», ikke for hvert foster.',
  'Koster kjønnsbestemmelse ekstra?' => 'Nei. Kjønnsbestemmelse er et gratis tilvalg i alle pakkene våre, uansett hvilken pakke du bestiller.',
  'Kan jeg få vite kjønnet på hvert foster ved tvillinger?' => 'Nei. Ved tvillingsvangerskap kan svaret bare angis som «bare jenter» eller «minst én gutt» – ikke for hvert foster.',
  'Er det lov å få vite barnets kjønn med NIPT?' => 'Ja, når prøven tas i Sverige. I Norge skal NIPT vanligvis ikke brukes til dette, men hos oss tas blodprøven i Sverige etter svensk regelverk, og der er det fullt tillatt.',
  'Fra hvilken uke kan jeg få vite kjønnet?' => 'Fra samme tidspunkt som de andre NIPT-resultatene dine, altså fra svangerskapsuke 10+0.',
];
?>
<?php niptonline_faq_schema( $nipt_page_faq ); ?>
<script>
  var faq = <?php echo wp_json_encode( array_map( function ( $q, $a ) { return [ 'q' => $q, 'a' => $a ]; }, array_keys( $nipt_page_faq ), $nipt_page_faq ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); ?>;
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
  <section style="background:var(--rose-deep);padding:84px 0;">
    <div class="wrap" style="text-align:center;max-width:600px;margin:0 auto;">
      <div class="eyebrow" style="color:var(--rose-pale);margin-bottom:18px;justify-content:center;display:flex;">Klar?</div>
      <h2 class="heading-lg" style="font-size:31px;line-height:1.2;color:var(--white);">Bestill NIPT i dag</h2>
      <p style="margin-top:18px;font-size:16px;line-height:1.6;color:rgba(255,255,255,0.82);">Svar i pasientportalen din innen 6–10 virkedager.</p>
      <a href="<?php echo esc_url( home_url( '/nipt-pris/' ) ); ?>" class="pill-btn pill-white" style="margin-top:28px;">Se prøvepakker og priser</a>
    </div>
  </section>
<?php get_footer(); ?>

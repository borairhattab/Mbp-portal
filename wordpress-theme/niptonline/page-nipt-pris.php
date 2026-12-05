<?php get_header(); ?>

<!-- HERO -->
  <section style="padding:40px 0 34px;text-align:center;">
    <div class="wrap" style="max-width:720px;margin:0 auto;">
      <div class="eyebrow hero-anim-1" style="justify-content:center;display:flex;margin-bottom:20px;">Priser</div>
      <h1 class="display-h hero-anim-2" style="font-size:44px;line-height:1.15;letter-spacing:-0.01em;">
        Vad kostar NIPT?
      </h1>
      <p class="hero-anim-3" style="margin-top:20px;font-size:17px;line-height:1.6;">
        NIPT kostar från 4 290 kr hos oss. Priset du ser är hela kostnaden — provtagning, frakt, analys och läkarsvar ingår.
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
        * Y-kromosomdetektion anger ”minst en pojke” eller ”endast flickor”. Vid tvillinggraviditet kan könet inte bestämmas för varje foster, och könskromosomavvikelser ingår inte.
      </p>

      <p class="reveal" style="margin-top:18px;">
        <a href="<?php echo esc_url( home_url( '/jamfor-provpaket/' ) ); ?>" class="text-link">Se exakt vad som ingår i varje paket <svg width="13" height="13" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
      </p>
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
      <div class="eyebrow reveal" style="margin-bottom:16px;">Varför priset ser ut som det gör</div>
      <h2 class="heading-lg reveal" style="font-size:30px;line-height:1.22;margin-bottom:20px;">En digital modell, inte en billigare analys</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Vi har ingen egen mottagning, ingen väntelista och inget kösystem. Du beställer själv, provkitet kommer hem, och du lämnar blodprovet på ett av över <?php echo (int) niptonline_n_total(); ?> provtagningsställen som redan finns där du bor.</p>
        <p>Det är den modellen som gör priset möjligt — inte en enklare analys. Ditt prov analyseras på samma Swedac-ackrediterade laboratorium oavsett vilket paket du väljer. Skillnaden mellan paketen är hur många kromosomavvikelser analysen omfattar, ingenting annat.</p>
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
      <div class="eyebrow reveal" style="margin-bottom:16px;">Vanliga frågor om pris</div>
      <h2 class="heading-lg reveal" style="font-size:30px;margin-bottom:28px;">Det du undrar över priset</h2>
      <div class="reveal"><div id="faq-list"></div></div>
      <p class="reveal" style="margin-top:28px;">
        <a href="<?php echo esc_url( home_url( '/vanliga-fragor/' ) ); ?>" class="pill-btn pill-rose">Fler vanliga frågor</a>
      </p>
    </div>
  </section>

<?php
$nipt_pris_faq = [
  'Vad kostar NIPT?' => 'NIPT kostar från 4 290 kr hos niptonline.se. Basic kostar 4 290 kr, Standard 4 790 kr och Pro 6 490 kr. Tvillingpaketen kostar 4 290 kr (Twins Basic) och 6 490 kr (Twins Pro).',
  'Tillkommer några avgifter utöver priset?' => 'Nej. I priset ingår provkitet hemskickat, frakten, provtagningen på provtagningsklinik, returfrakten, analysen och provsvaret via läkare. Du betalar ingenting till provtagningsstället.',
  'Ingår ultraljud?' => 'Nej. Ultraljud är en separat undersökning som görs inom mödravården, hos din barnmorska, och ingår inte i priset. Ett tidigt ultraljud rekommenderas före NIPT för att fastställa graviditetsvecka och antal foster, men det är inte ett krav — och du behöver inte beställa någon privat undersökning för att kunna göra NIPT. Din barnmorska kan oftast ge dig de uppgifterna. Ange i beställningen vad du vet om graviditetsvecka och eventuell tvillinggraviditet, så har din läkare det underlaget. Observera att NIPT inte ersätter mödravårdens ordinarie ultraljudsundersökningar — dem går du på som vanligt.',
  'När ska jag beställa?' => 'Testet kan göras från graviditetsvecka 10+0. Vi skickar provkitet inom 24 timmar efter din beställning, men själva postgången tillkommer — så beställ gärna några dagar innan du vill ta provet, så hinner kitet fram i tid.',
  'Kan man få NIPT gratis?' => 'Beroende på region och ålder erbjuder den offentliga vården möjligtvis inte NIPT. De flesta erbjuder KUB som förstatest om åldern kvalificerar. Många väljer privat NIPT direkt på grund av KUB:s lägre träffsäkerhet.',
  'Går det att dela upp betalningen?' => 'Ja. Du betalar vid beställningen och kan dela upp betalningen med Klarna.',
  'Vad innebär er prismatchning?' => 'Hittar du samma NIPT till ett lägre totalpris matchar vi det. Testet ska ha samma analysomfattning, analyseras på ett laboratorium ackrediterat enligt ISO 15189, inkludera provtagning på provtagningsklinik, ge provsvar genom läkare, komma från en svensk vårdgivare registrerad hos IVO, och ha allt inkluderat i det annonserade priset.',
  'Vad händer om provet inte kan analyseras?' => 'Då erbjuds du ett nytt prov utan extra kostnad. Om även det nya provet är inkonklusivt har du rätt till återbetalning motsvarande 100 procent av inköpspriset.',
  'Hur skiljer sig NIPT-tester från varandra?' => 'Priset är bara en del av bilden — analysomfattning, labbackreditering, vårdgivare och vad som faktiskt ingår i priset skiljer sig mellan leverantörer. Se vår <a href="' . esc_url( home_url( '/jamforelse/' ) ) . '" style="color:var(--rose-deep);font-weight:600;">jämförelse</a> för en genomgång kriterium för kriterium.',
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
      <div class="eyebrow" style="color:var(--rose-pale);margin-bottom:18px;justify-content:center;display:flex;">Redo?</div>
      <h2 class="heading-lg" style="font-size:32px;line-height:1.2;color:var(--white);">Beställ NIPT idag</h2>
      <p style="margin-top:18px;font-size:16px;line-height:1.6;color:rgba(255,255,255,0.82);">Vi skickar provkitet inom 24 timmar. Svar i din patientportal inom 6–10 arbetsdagar.</p>
      <a href="<?php echo esc_url( home_url( '/#priser' ) ); ?>" class="pill-btn pill-white" style="margin-top:30px;">Se provpaket &amp; pris</a>
    </div>
  </section>
<?php get_footer(); ?>

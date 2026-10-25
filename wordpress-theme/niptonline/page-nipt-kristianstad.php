<?php get_header(); ?>

<!-- HERO -->
  <section style="padding:40px 0 30px;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow hero-anim-1" style="margin-bottom:18px;">NIPT i Kristianstad</div>
      <h1 class="display-h hero-anim-2" style="font-size:38px;line-height:1.17;letter-spacing:-0.01em;">
        NIPT i Kristianstad — provtagning i östra Skåne
      </h1>
      <p class="hero-anim-3" style="margin-top:20px;font-size:17px;line-height:1.65;">
        Beställ hem provkitet, lämna blodprovet på något av åtta ställen i östra Skåne och få svar i patientportalen inom 6–10 arbetsdagar. Från 3 990 kr, allt inkluderat.
      </p>
    </div>
  </section>

  <section style="padding:0 0 46px;">
    <div class="wrap"><?php niptonline_trust_row(); ?></div>
  </section>

  <?php niptonline_no_slots_notice( 'Kristianstad' ); ?>

  <!-- SAMARBETSPARTNERN -->
  <section style="padding:0 0 56px;">
    <div class="wrap" style="max-width:820px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Våra partners i östra Skåne</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:16px;">MedProv och MACC i Kristianstad, plus sex orter runtom</h2>
      <p class="reveal" style="font-size:15px;line-height:1.7;max-width:680px;margin-bottom:24px;">I Kristianstad samarbetar vi med MedProv på Östra Storgatan och MACC på Blekingevägen. Därutöver finns provtagning i Hässleholm, Bjärnum, Osby, Ystad, Simrishamn och Tomelilla — åtta ställen i östra Skåne totalt. Blodprovet tas, och du betalar ingenting på plats.</p>
      <div class="reveal"><?php niptonline_clinic_list( 'kristianstad' ); ?></div>
    </div>
  </section>

  <!-- UPPTAGNINGSOMRÅDE -->
  <section style="padding:56px 0;background:var(--blush);">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Upptagningsområde</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:18px;">Hit kommer gravida från hela östra Skåne</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Mottagningarna täcker Kristianstad, Åhus, Bromölla, Broby, Hässleholm, Perstorp, Osby, Ystad, Simrishamn, Tomelilla och Sjöbotrakten. Flera av ställena är mobila vårdenheter, där dagar och tider varierar. Aktuella tider finns alltid i kartan.</p>
        <p>Du behöver inte bo i Kristianstad för att använda mottagningarna i östra Skåne. Provkitet skickas hem till din adress var du än bor, och du tar med det dit när det passar dig.</p>
      </div>
    </div>
  </section>

  <!-- SÅ GÅR DET TILL -->
  <section style="padding:60px 0;">
    <div class="wrap" style="max-width:760px;">
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:16px;">Så går det till</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Du beställer NIPT direkt här på niptonline.se — ingen remiss från barnmorska eller vårdcentral behövs. Vi skickar provkitet till din adress inom 24 timmar efter beställningen, och det innehåller allt som behövs: provrör, märkning, instruktion till provtagaren och förbetald returfrakt.</p>
        <p>Sedan tar du med kitet till något av de åtta ställena i östra Skåne. Provtagningen tar några minuter och kan göras från graviditetsvecka 10+0.</p>
        <p>Provet analyseras i Göteborg på ett laboratorium ackrediterat av Swedac enligt ISO 15189. Svaret levereras i din krypterade patientportal inom 6–10 arbetsdagar, och du har en egen ansvarig läkare genom hela processen.</p>
        <p style="font-size:14px;color:var(--body-text);">Skulle du föredra att lämna provet någon annanstans går det också bra — allt som behövs finns i kitet, så din vårdcentral kan ta blodprovet. Se <a href="<?php echo esc_url( home_url( '/har-finns-vi/' ) ); ?>" style="color:var(--rose-deep);font-weight:600;">kartan</a> för samtliga provtagningsställen i landet.</p>
      </div>
    </div>
  </section>

  <!-- ALLT INGÅR -->
  <section style="padding:0 0 60px;">
    <div class="wrap" style="max-width:820px;"><div class="reveal"><?php niptonline_included_block(); ?></div></div>
  </section>

  <!-- FAQ -->
  <section style="padding:0 0 70px;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Vanliga frågor</div>
      <h2 class="heading-lg reveal" style="font-size:28px;margin-bottom:8px;">NIPT i Kristianstad</h2>
      <div class="reveal"><div id="faq-list"></div></div>
    </div>
  </section>

<?php
$nipt_local_faq = [
  'Var kan jag lämna blodprov för NIPT i Kristianstad?' => 'Hos MedProv på Östra Storgatan 45 eller MACC på Blekingevägen 2 i Kristianstad. Det finns dessutom provtagning i Hässleholm, Bjärnum, Osby, Ystad, Simrishamn och Tomelilla.',
  'Jag bor inte i Kristianstad — kan jag ändå använda stället?' => 'Ja. De åtta ställena i östra Skåne täcker Kristianstad, Åhus, Bromölla, Hässleholm, Osby, Ystad, Simrishamn och Tomelilla.',
  'Vad kostar NIPT i Kristianstad?' => 'Från 3 990 kr, samma pris som i hela landet. Provtagning, frakt, returfrakt, analys och provsvar via läkare ingår — inga avgifter tillkommer och du betalar ingenting till provtagningsstället.',
  'Behöver jag remiss?' => 'Nej. Privat NIPT beställer du direkt själv — ingen remiss behövs från läkare, barnmorska eller vårdcentral. NIPT ersätter inte den löpande mödravården, utan är ett tillägg du väljer själv.',
  'Var analyseras provet?' => 'I Göteborg, hos vår samarbetspartner Life Genomics — ett laboratorium ackrediterat av Swedac enligt ISO 15189.',
  'Från vilken graviditetsvecka kan jag ta NIPT?' => 'Från vecka 10+0. Beställ gärna några dagar innan, så att provkitet hinner komma hem.',
  'Hur snabbt får jag svar?' => 'Normalt 6–10 arbetsdagar från att provet kommit fram till laboratoriet. Svaret levereras i din krypterade patientportal.',
];
niptonline_faq_schema( $nipt_local_faq );
niptonline_places_schema( [ 'kristianstad' ], 'Kristianstad' );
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

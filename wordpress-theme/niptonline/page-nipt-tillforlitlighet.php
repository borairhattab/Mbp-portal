<?php get_header(); ?>

  <section style="padding:40px 0 30px;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow hero-anim-1" style="margin-bottom:18px;">Träffsäkerhet</div>
      <h1 class="display-h hero-anim-2" style="font-size:40px;line-height:1.16;letter-spacing:-0.01em;">
        Hur tillförlitligt är NIPT?
      </h1>
      <p class="hero-anim-3" style="margin-top:20px;font-size:17px;line-height:1.65;">
        NIPT identifierar omkring 99 procent av fallen av Downs syndrom, med betydligt färre falska larm än traditionell screening. Här är vad som ligger bakom siffrorna — och vad de faktiskt betyder.
      </p>
    </div>
  </section>

  <section style="padding:0 0 56px;">
    <div class="wrap" style="max-width:760px;">
      <div class="reveal" style="background:var(--white);border:1px solid var(--mist);border-left:3px solid var(--rose);border-radius:var(--r-card-sm);padding:26px 28px;">
        <h2 style="font-family:var(--font-serif);font-size:21px;line-height:1.3;color:var(--ink);margin:0 0 12px;">Det viktigaste först: NIPT är ett screeningtest</h2>
        <p style="font-size:14.5px;line-height:1.65;margin:0;">NIPT bedömer <strong>sannolikheten</strong> för vissa kromosomavvikelser — det ger inte en diagnos. Ett avvikande resultat behöver alltid bekräftas med ett diagnostiskt prov, moderkaksprov eller fostervattenprov, innan några slutsatser dras.</p>
      </div>
    </div>
  </section>

  <section style="padding:56px 0;background:var(--blush);">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Siffrorna</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:20px;">Så säkert är testet</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>NIPT innebär bara ett vanligt blodprov från armen — inget ingrepp i livmodern och ingen risk för fostret eller graviditeten. Testet analyserar små bitar arvsmassa från moderkakan (fritt fetalt DNA) som cirkulerar i den gravidas blod.</p>
        <p>NIPT identifierar omkring 99 procent av fallen av Downs syndrom (trisomi 21), medan traditionell KUB kan missa upp till 15 procent. Detektionen för Edwards och Pataus syndrom är liknande. NIPT hos Life Genomics ger omkring 70 gånger färre falska positiva svar än KUB.</p>
        <p>Olika NIPT-märken skiljer sig också åt. Life Genomics kan ge upp till 12 gånger färre falska provsvar än vissa andra märken — inte alla mäter till exempel fetal fraktion, vilket annars kan ge felaktiga resultat baserade enbart på mammans eget DNA.</p>
      </div>
    </div>
  </section>

  <section style="padding:56px 0;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Viktig nyans</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:20px;">Träffsäkerhet och sannolikhet är två olika saker</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Att testet hittar 99 procent av fallen och sällan ger falskt positiva svar är det som gör det träffsäkert. Men <strong>hur stor andel av ett avvikande svar som sedan visar sig stämma är inte en fast egenskap hos testet.</strong> Den beror också på hur vanligt tillståndet är i din situation, bland annat på din ålder — samma testresultat betyder därför olika saker för olika personer. Andelen är genomgående högre vid NIPT än vid KUB, men aldrig en garanti.</p>
        <p>Det är därför ett avvikande resultat alltid bekräftas med ett diagnostiskt prov innan några beslut fattas. <a href="<?php echo esc_url( home_url( '/nipt-begransningar/' ) ); ?>" style="color:var(--rose-deep);font-weight:600;">Läs mer om NIPT:s begränsningar</a>.</p>
      </div>
    </div>
  </section>

  <section style="padding:56px 0;background:var(--blush);">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Vanliga missförstånd</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:20px;">Myter om träffsäkerhet</h2>
      <div style="display:flex;flex-direction:column;">
        <div class="reveal" style="padding:18px 0;border-top:1px solid rgba(33,36,59,0.1);">
          <h3 class="h-benefit" style="font-size:16px;">"NIPT ger ett hundraprocentigt säkert svar"</h3>
          <p style="margin-top:6px;font-size:14.5px;line-height:1.6;color:var(--body-text);">Nej. Det är ett screeningtest, inte en diagnos.</p>
        </div>
        <div class="reveal" style="padding:18px 0;border-top:1px solid rgba(33,36,59,0.1);border-bottom:1px solid rgba(33,36,59,0.1);">
          <h3 class="h-benefit" style="font-size:16px;">"NIPT kan hitta alla genetiska tillstånd"</h3>
          <p style="margin-top:6px;font-size:14.5px;line-height:1.6;color:var(--body-text);">Nej. Testet screenar för ett specifikt urval kromosomavvikelser — vilka beror på vilket paket du väljer.</p>
        </div>
      </div>
    </div>
  </section>

  <section style="padding:0 0 70px;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Vanliga frågor</div>
      <h2 class="heading-lg reveal" style="font-size:28px;margin-bottom:8px;">Om träffsäkerheten</h2>
      <div class="reveal"><div id="faq-list"></div></div>
    </div>
  </section>

<?php
$nipt_page_faq = [
  'Hur tillförlitligt är NIPT?' => 'NIPT identifierar 99 procent av Downs syndrom, medan traditionell KUB kan missa upp till 15 procent. Detektionen för Edwards och Pataus syndrom är liknande. NIPT hos Life Genomics ger 70 gånger färre falska positiva svar än KUB, och olika NIPT-märken skiljer sig åt — Life Genomics kan ge upp till 12 gånger färre falska provsvar än vissa märken.',
  'Kan jag lita på svaret?' => 'NIPT har mycket hög träffsäkerhet — över 99 % för de vanligaste trisomierna, med cirka 70 gånger lägre risk för falskt positivt svar än traditionell screening. Det är dock alltid ett screeningresultat, inte en slutgiltig diagnos.',
  'Är det skillnad på olika NIPT-test?' => 'Ja, det finns flera märken av NIPT med olika specificitet och känslighet. NIPT med hög specificitet ger 12 gånger färre falska provsvar än vissa andra märken. Alla NIPT erbjuder inte könskromosomavvikelser, mikrodeletioner eller mätning av fetal fraktion, vilket skiljer märkena åt betydligt.',
  'Spelar åldern roll för NIPT:s träffsäkerhet?' => 'Sannolikheten för de flesta kromosomavvikelser ökar med den gravidas ålder, men NIPT:s egen träffsäkerhet är i stort sett densamma oavsett ålder. Det som skiljer sig är utgångsläget — något din ansvariga läkare eller en genetisk vägledare kan hjälpa dig sätta i sitt sammanhang.',
  'Är NIPT ett diagnostiskt test?' => 'Nej. NIPT är ett screeningtest som bedömer sannolikhet. Ett avvikande resultat behöver alltid bekräftas med ett diagnostiskt prov — moderkaksprov eller fostervattenprov — innan några slutsatser dras.',
  'Vad är fetal fraktion?' => 'Fetal fraktion är förhållandet mellan fostrets DNA och kvinnans DNA i blodprovet. Life Genomics NIPT inkluderar kvalitetskontroller för fetal fraktion för att säkerställa att det finns tillräckligt med foster-DNA för ett tillförlitligt resultat.',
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
      <div class="eyebrow" style="color:var(--rose-pale);margin-bottom:18px;justify-content:center;display:flex;">Redo?</div>
      <h2 class="heading-lg" style="font-size:31px;line-height:1.2;color:var(--white);">Beställ NIPT idag</h2>
      <p style="margin-top:18px;font-size:16px;line-height:1.6;color:rgba(255,255,255,0.82);">Vi skickar provkitet inom 24 timmar. Svar i din patientportal inom 6–10 arbetsdagar.</p>
      <a href="<?php echo esc_url( home_url( '/nipt-pris/' ) ); ?>" class="pill-btn pill-white" style="margin-top:28px;">Se provpaket &amp; pris</a>
    </div>
  </section>
<?php get_footer(); ?>

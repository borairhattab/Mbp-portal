<?php get_header(); ?>

  <section style="padding:40px 0 30px;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow hero-anim-1" style="margin-bottom:18px;">Privat NIPT</div>
      <h1 class="display-h hero-anim-2" style="font-size:40px;line-height:1.16;letter-spacing:-0.01em;">
        Privat NIPT — utan remiss och utan väntelista
      </h1>
      <p class="hero-anim-3" style="margin-top:20px;font-size:17px;line-height:1.65;">
        Tillgången till NIPT inom den offentliga vården skiljer sig mellan Sveriges regioner, och beror ofta på ålder. Privat NIPT beställer du själv, oavsett var du bor och hur gammal du är.
      </p>
    </div>
  </section>

  <section style="padding:0 0 46px;">
    <div class="wrap"><?php niptonline_trust_row(); ?></div>
  </section>

  <section style="padding:0 0 56px;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Varför många väljer privat</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:20px;">Tre vanliga skäl</h2>
      <div style="display:flex;flex-direction:column;">
        <div class="reveal" style="padding:20px 0;border-top:1px solid var(--mist);">
          <h3 class="h-benefit" style="font-size:16px;">Regionen erbjuder det inte</h3>
          <p style="margin-top:8px;font-size:14.5px;line-height:1.6;color:var(--body-text);">Tillgången varierar. Många regioner erbjuder KUB som förstatest, och NIPT först om KUB visat förhöjd sannolikhet. Väljer du privat behöver du inte gå den vägen.</p>
        </div>
        <div class="reveal" style="padding:20px 0;border-top:1px solid var(--mist);">
          <h3 class="h-benefit" style="font-size:16px;">Åldern kvalificerar inte</h3>
          <p style="margin-top:8px;font-size:14.5px;line-height:1.6;color:var(--body-text);">Offentligt erbjudande är ofta kopplat till ålder. Kromosomavvikelser förekommer i alla åldrar, och sannolikheten är inte noll för att man är ung — därför väljer många att göra testet ändå.</p>
        </div>
        <div class="reveal" style="padding:20px 0;border-top:1px solid var(--mist);border-bottom:1px solid var(--mist);">
          <h3 class="h-benefit" style="font-size:16px;">Man vill ha svar tidigare</h3>
          <p style="margin-top:8px;font-size:14.5px;line-height:1.6;color:var(--body-text);">NIPT kan göras från vecka 10+0, medan KUB görs vecka 11–14. Privat slipper du dessutom vänta på en tid som ska passa in i vårdens planering.</p>
        </div>
      </div>
    </div>
  </section>

  <section style="padding:56px 0;background:var(--blush);">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Så går det till</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:20px;">Ingen remiss behövs</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Du beställer direkt här på sajten — ingen remiss från läkare, barnmorska eller vårdcentral krävs. Vi skickar provkitet inom 24 timmar, du lämnar blodprovet på ett av över 150 provtagningsställen i landet, och svaret kommer i din krypterade patientportal inom 6–10 arbetsdagar.</p>
        <p>Privat NIPT ersätter inte den löpande mödravården. Du går på dina ordinarie besök hos barnmorskan som vanligt — NIPT är ett tillägg du väljer själv.</p>
      </div>
      <div class="reveal" style="margin-top:28px;"><?php niptonline_included_block(); ?></div>
    </div>
  </section>

  <section style="padding:56px 0 70px;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Vanliga frågor</div>
      <h2 class="heading-lg reveal" style="font-size:28px;margin-bottom:8px;">Privat NIPT</h2>
      <div class="reveal"><div id="faq-list"></div></div>
    </div>
  </section>

<?php
$nipt_priv_faq = [
  'Behöver jag remiss för att beställa privat NIPT?' => 'Nej. Privat NIPT beställer du direkt själv — ingen remiss behövs från läkare, barnmorska eller vårdcentral.',
  'Vad kostar privat NIPT?' => 'Från 3 990 kr hos niptonline.se. Provtagning, frakt, returfrakt, analys och provsvar via läkare ingår — inga avgifter tillkommer och du betalar ingenting till provtagningsstället.',
  'Kan man få NIPT gratis?' => 'Beroende på region och ålder erbjuder den offentliga vården möjligtvis inte NIPT. De flesta erbjuder KUB som förstatest om åldern kvalificerar. Om KUB visar förhöjd sannolikhet kan NIPT eller invasiva tester erbjudas. Fråga din barnmorska om vad som gäller där du bor.',
  'Måste jag berätta för min barnmorska att jag gjort NIPT?' => 'Du bestämmer själv, men det är en god idé. Din barnmorska har nytta av informationen i den fortsatta mödravården, särskilt om resultatet visar förhöjd sannolikhet.',
  'Vad händer om resultatet visar förhöjd sannolikhet?' => 'Din ansvariga läkare kontaktar dig och bokar ett digitalt möte för att gå igenom svaret. Du erbjuds alltid uppföljande rådgivning och remiss till diagnostisk testning för ett bekräftat svar.',
  'Är privat NIPT samma test som inom offentlig vård?' => 'Metoden är densamma — analys av fritt fetalt DNA. Det som kan skilja är hur brett testet screenar och vilket laboratorium som utför analysen. Vår analys görs i Göteborg på ett laboratorium ackrediterat av Swedac enligt ISO 15189.',
];
?>

<?php niptonline_faq_schema( $nipt_priv_faq ); ?>
<script>
  var faq = <?php echo wp_json_encode( array_map( function ( $q, $a ) { return [ 'q' => $q, 'a' => $a ]; }, array_keys( $nipt_priv_faq ), $nipt_priv_faq ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); ?>;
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

<?php get_header(); ?>

  <section style="padding:40px 0 30px;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow hero-anim-1" style="margin-bottom:18px;">Jämförelse</div>
      <h1 class="display-h hero-anim-2" style="font-size:40px;line-height:1.16;letter-spacing:-0.01em;">
        NIPT eller KUB — vad är skillnaden?
      </h1>
      <p class="hero-anim-3" style="margin-top:20px;font-size:17px;line-height:1.65;">
        Båda är screeningtest som bedömer sannolikheten för kromosomavvikelser. Skillnaden ligger i vad de mäter, hur träffsäkra de är och när de görs.
      </p>
    </div>
  </section>

  <section style="padding:20px 0 56px;">
    <div class="wrap" style="max-width:860px;">
      <div class="reveal nipt-vs">
        <div class="nipt-vs-col">
          <h2>NIPT</h2>
          <dl>
            <dt>Vad som mäts</dt><dd>Fostrets eget DNA i den gravidas blod</dd>
            <dt>Träffsäkerhet</dt><dd>Cirka 99 % för trisomi 21</dd>
            <dt>Falskt positiva</dt><dd>Cirka 0,1 %</dd>
            <dt>Tidpunkt</dt><dd>Från vecka 10+0, och därefter genom hela graviditeten</dd>
            <dt>Ingår ultraljud</dt><dd>Nej</dd>
            <dt>Så får du det</dt><dd>Privat, utan remiss. Erbjuds i vissa regioner offentligt</dd>
          </dl>
        </div>
        <div class="nipt-vs-col">
          <h2>KUB</h2>
          <dl>
            <dt>Vad som mäts</dt><dd>Graviditetshormoner i blodet, nackuppklarning via ultraljud, och den gravidas ålder</dd>
            <dt>Träffsäkerhet</dt><dd>Cirka 85–86 % för trisomi 21</dd>
            <dt>Falskt positiva</dt><dd>Cirka 5 %, alltså ungefär 1 av 20</dd>
            <dt>Tidpunkt</dt><dd>Vecka 11–14, bäst kring vecka 12</dd>
            <dt>Ingår ultraljud</dt><dd>Ja, det är en del av testet</dd>
            <dt>Så får du det</dt><dd>Oftast inom den offentliga vården, beroende på region och ålder</dd>
          </dl>
        </div>
      </div>
    </div>
  </section>

  <section style="padding:56px 0;background:var(--blush);">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Det viktigaste i skillnaden</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:20px;">Cirka 70 gånger färre falska larm</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>KUB ger ett falskt positivt besked i ungefär 1 fall av 20. NIPT ligger kring 0,1 procent, vilket i praktiken betyder cirka 70 gånger färre falska larm. Skillnaden beror på metoden: KUB skattar sannolikhet utifrån hormonnivåer, ultraljudsmått och ålder, medan NIPT analyserar fostrets kromosomer direkt.</p>
        <p>Ett falskt larm betyder oro, ofta i flera veckor, och inte sällan ett erbjudande om moderkaks- eller fostervattenprov — ingrepp som innebär en liten risk för missfall. Det är den vanligaste anledningen till att många väljer NIPT även när KUB erbjuds.</p>
        <p>Samtidigt har KUB en fördel: ultraljudet ingår, och det kan upptäcka sådant som varken KUB:s eller NIPT:s blodprov ser — till exempel vissa missbildningar.</p>
      </div>
    </div>
  </section>

  <section style="padding:56px 0;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Viktigt att veta</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:20px;">Inget av dem ger ett definitivt svar</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Både NIPT och KUB är screeningtest, inte diagnostiska test. De bedömer sannolikhet. Ett avvikande resultat från något av dem behöver alltid bekräftas med ett diagnostiskt prov — moderkaksprov eller fostervattenprov — innan några slutsatser dras.</p>
        <p>Inget av dem ersätter heller de ultraljudsundersökningar som ingår i den ordinarie mödravården.</p>
      </div>
    </div>
  </section>

  <section style="padding:0 0 70px;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Vanliga frågor</div>
      <h2 class="heading-lg reveal" style="font-size:28px;margin-bottom:8px;">NIPT och KUB</h2>
      <div class="reveal"><div id="faq-list"></div></div>
    </div>
  </section>

<?php
$nipt_kub_faq = [
  'Kan man ta NIPT efter KUB?' => 'Ja. Det är vanligt att NIPT görs efter ett KUB-test som visat förhöjd sannolikhet, eftersom NIPT ger ett betydligt mer träffsäkert besked innan man överväger ett diagnostiskt prov.',
  'Kan man ta KUB efter NIPT?' => 'Ja, men det tillför sällan något om NIPT redan gjorts — NIPT är den mer träffsäkra metoden. Däremot kan ultraljudet i KUB ha ett eget värde, eftersom det kan upptäcka sådant som blodprov inte ser.',
  'Vilket är bäst?' => 'De mäter olika saker. NIPT är klart mer träffsäkert för de vanliga trisomierna och ger färre falska larm. KUB innehåller ett ultraljud, vilket NIPT inte gör. Många gör båda, och valet är i slutändan ditt.',
  'Erbjuds KUB gratis i min region?' => 'Det varierar mellan regioner, och beror ofta på ålder. De flesta regioner erbjuder KUB som förstatest när åldern kvalificerar. Fråga din barnmorska om vad som gäller där du bor.',
  'När i graviditeten görs KUB?' => 'Mellan vecka 11 och 14, med bäst mätvärden kring vecka 12 — nackuppklarningen som mäts med ultraljud är bara tillförlitlig under den perioden. NIPT är inte lika tidskänsligt och kan göras från 10+0 och framåt.',
  'Vad kostar NIPT om jag väljer det privat?' => 'Från 4 290 kr hos niptonline.se. Provtagning, frakt, analys och provsvar via läkare ingår — inga avgifter tillkommer.',
];
?>

<?php niptonline_faq_schema( $nipt_kub_faq ); ?>
<script>
  var faq = <?php echo wp_json_encode( array_map( function ( $q, $a ) { return [ 'q' => $q, 'a' => $a ]; }, array_keys( $nipt_kub_faq ), $nipt_kub_faq ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); ?>;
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

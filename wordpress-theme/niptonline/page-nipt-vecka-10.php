<?php get_header(); ?>

  <section style="padding:40px 0 30px;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow hero-anim-1" style="margin-bottom:18px;">Tidpunkt</div>
      <h1 class="display-h hero-anim-2" style="font-size:40px;line-height:1.16;letter-spacing:-0.01em;">
        Från vilken vecka kan man ta NIPT?
      </h1>
      <p class="hero-anim-3" style="margin-top:20px;font-size:17px;line-height:1.65;">
        Från graviditetsvecka 10 fullbordad (10+0) och därefter genom resten av graviditeten. Här är anledningen — och var NIPT passar in bland de andra undersökningarna.
      </p>
    </div>
  </section>

  <section style="padding:0 0 56px;">
    <div class="wrap" style="max-width:760px;">
      <div class="reveal" style="background:var(--white);border:1px solid var(--mist);border-left:3px solid var(--rose);border-radius:var(--r-card-sm);padding:26px 28px;">
        <h2 style="font-family:var(--font-serif);font-size:21px;line-height:1.3;color:var(--ink);margin:0 0 12px;">Varför just vecka 10?</h2>
        <p style="font-size:14.5px;line-height:1.65;margin:0;">Anledningen är den fetala fraktionen — andelen av fostrets DNA i blodet. Den ökar under graviditeten och når normalt en tillräcklig nivå för ett tillförlitligt resultat först runt 10+0. Därför är det den tidigaste punkten NIPT kan göras, oavsett vilket paket du väljer.</p>
      </div>
    </div>
  </section>

  <section style="padding:56px 0;background:var(--blush);">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Hela graviditeten i korthet</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:20px;">NIPT och graviditetsveckorna</h2>
      <div style="display:flex;flex-direction:column;">
        <div class="reveal" style="padding:18px 0;border-top:1px solid rgba(33,36,59,0.1);">
          <h3 class="h-benefit" style="font-size:16px;">Vecka 10 (10+0)</h3>
          <p style="margin-top:6px;font-size:14.5px;line-height:1.6;color:var(--body-text);">Tidigast möjliga tidpunkt för NIPT. Testet kan i praktiken göras när som helst efter 10+0 under resten av graviditeten — det är inte lika tidskänsligt som KUB.</p>
        </div>
        <div class="reveal" style="padding:18px 0;border-top:1px solid rgba(33,36,59,0.1);">
          <h3 class="h-benefit" style="font-size:16px;">Vecka 11–14</h3>
          <p style="margin-top:6px;font-size:14.5px;line-height:1.6;color:var(--body-text);">KUB:s tidsfönster, med bäst mätvärden kring vecka 12 — nackuppklarningen som mäts med ultraljud är bara tillförlitlig under den perioden. Moderkaksprov (CVS) kan också göras från vecka 11, om det behövs som bekräftande diagnostik.</p>
        </div>
        <div class="reveal" style="padding:18px 0;border-top:1px solid rgba(33,36,59,0.1);">
          <h3 class="h-benefit" style="font-size:16px;">Vecka 15 och framåt</h3>
          <p style="margin-top:6px;font-size:14.5px;line-height:1.6;color:var(--body-text);">Fostervattenprov (amniocentes) kan göras från den här punkten, om ett NIPT-svar behöver bekräftas diagnostiskt.</p>
        </div>
        <div class="reveal" style="padding:18px 0;border-top:1px solid rgba(33,36,59,0.1);border-bottom:1px solid rgba(33,36,59,0.1);">
          <h3 class="h-benefit" style="font-size:16px;">Vecka 18–20</h3>
          <p style="margin-top:6px;font-size:14.5px;line-height:1.6;color:var(--body-text);">Det strukturella ultraljudet — en separat undersökning som NIPT varken ersätter eller föregriper.</p>
        </div>
      </div>
      <p style="margin-top:20px;font-size:14.5px;line-height:1.6;"><a href="<?php echo esc_url( home_url( '/nipt-eller-kub/' ) ); ?>" style="color:var(--rose-deep);font-weight:600;">Läs mer om skillnaden mellan NIPT och KUB</a>.</p>
    </div>
  </section>

  <section style="padding:56px 0;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Praktiskt</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:20px;">Beställ i god tid</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Ett tidigt ultraljud rekommenderas innan blodprovet, för att säkerställa graviditetsvecka och antal foster — men det är inte ett krav. Valet är ditt, och du kan göra NIPT utan.</p>
        <p>Vi skickar provkitet inom 24 timmar efter din beställning, men postgången tillkommer. Beställ därför gärna några dagar innan du vill ta provet, så hinner kitet fram i tid till rätt vecka.</p>
      </div>
    </div>
  </section>

  <section style="padding:0 0 70px;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Vanliga frågor</div>
      <h2 class="heading-lg reveal" style="font-size:28px;margin-bottom:8px;">Om tidpunkten för NIPT</h2>
      <div class="reveal"><div id="faq-list"></div></div>
    </div>
  </section>

<?php
$nipt_page_faq = [
  'Från vilken vecka kan man ta NIPT?' => 'Från graviditetsvecka 10 fullbordad (10+0) och därefter under resten av graviditeten. Anledningen är den fetala fraktionen — andelen av fostrets DNA i blodet — som normalt når en tillräcklig nivå för tillförlitlig analys först runt 10+0.',
  'Varför går det inte att ta NIPT tidigare?' => 'Analysen kräver en viss mängd fritt fetalt DNA i blodet (fetal fraktion). Den ökar under graviditeten och är sällan tillräcklig före vecka 10. Life Genomics NIPT inkluderar kvalitetskontroller för fetal fraktion för att säkerställa ett tillförlitligt resultat.',
  'Hur länge går det att vänta med att ta NIPT?' => 'NIPT kan i praktiken göras när som helst efter 10+0 under resten av graviditeten — det är inte lika tidskänsligt som KUB, som bara är tillförlitligt mellan vecka 11 och 14.',
  'Måste jag göra ultraljud innan NIPT?' => 'Det rekommenderas, för att säkerställa graviditetsvecka och antal foster innan blodprovet — men det är inte ett krav. Valet är ditt, och du kan göra NIPT utan.',
  'Hur lång tid innan jag får svar?' => 'Normalt 6–10 arbetsdagar från att blodprovet tagits, därefter är svaret tillgängligt i din patientportal.',
  'När bör jag beställa provkitet?' => 'Vi skickar provkitet inom 24 timmar efter beställning, men postgången tillkommer. Beställ gärna några dagar innan du vill ta provet, så hinner kitet fram i tid.',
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

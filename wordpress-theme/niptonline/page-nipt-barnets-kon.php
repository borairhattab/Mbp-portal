<?php get_header(); ?>

  <section style="padding:40px 0 30px;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow hero-anim-1" style="margin-bottom:18px;">Könsbestämning</div>
      <h1 class="display-h hero-anim-2" style="font-size:40px;line-height:1.16;letter-spacing:-0.01em;">
        Kan NIPT visa barnets kön?
      </h1>
      <p class="hero-anim-3" style="margin-top:20px;font-size:17px;line-height:1.65;">
        Ja — från samma tidpunkt som dina övriga resultat. Könsbestämning är ett kostnadsfritt tillval som ingår i alla våra paket.
      </p>
    </div>
  </section>

  <section style="padding:0 0 56px;">
    <div class="wrap" style="max-width:760px;">
      <div class="reveal" style="background:var(--white);border:1px solid var(--mist);border-left:3px solid var(--rose);border-radius:var(--r-card-sm);padding:26px 28px;">
        <h2 style="font-family:var(--font-serif);font-size:21px;line-height:1.3;color:var(--ink);margin:0 0 12px;">Så fungerar det</h2>
        <p style="font-size:14.5px;line-height:1.65;margin:0;">NIPT kan avgöra om det finns Y-kromosom-material i provet, från samma tidpunkt som övriga resultat (10+0). Hos niptonline.se är könsbestämning ett kostnadsfritt tillval som ingår i alla paket — du väljer det i samband med beställningen, utan extra kostnad.</p>
      </div>
    </div>
  </section>

  <section style="padding:56px 0;background:var(--blush);">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Undantag</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:20px;">Vid tvillinggraviditet</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Vid tvillinggraviditet kan svaret bara anges som <strong>"endast flickor"</strong> eller <strong>"minst en pojke"</strong> — inte per foster. Det beror på hur analysen fungerar vid tvillingar, där DNA från båda fostren blandas i samma blodprov.</p>
        <p><a href="<?php echo esc_url( home_url( '/nipt-tvillingar/' ) ); ?>" style="color:var(--rose-deep);font-weight:600;">Läs mer om NIPT vid tvillingar</a>.</p>
      </div>
    </div>
  </section>

  <section style="padding:56px 0;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Helt tillåtet</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:18px;">Fullt tillåtet i Sverige</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Att vilja veta barnets kön i förväg är varken opassande eller ovanligt — det är fullt tillåtet i Sverige, och ett lika giltigt skäl att beställa NIPT som att vilja veta sannolikheten för kromosomavvikelser. Du väljer själv om du vill ta del av könsbesked eller inte, oavsett vilket paket du beställer.</p>
      </div>
    </div>
  </section>

  <section style="padding:0 0 70px;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Vanliga frågor</div>
      <h2 class="heading-lg reveal" style="font-size:28px;margin-bottom:8px;">Om könsbestämning</h2>
      <div class="reveal"><div id="faq-list"></div></div>
    </div>
  </section>

<?php
$nipt_page_faq = [
  'Kan NIPT visa barnets kön – hur säkert?' => 'Ja – NIPT kan avgöra om det finns Y-kromosom-material i provet, från samma tidpunkt som övriga resultat (10+0). Hos niptonline.se är könsbestämning ett kostnadsfritt tillval som ingår i alla paket – du väljer det i samband med beställningen. Vid tvillinggraviditet kan svaret bara anges som "endast flickor" eller "minst en pojke", inte per foster.',
  'Kostar könsbestämning extra?' => 'Nej. Könsbestämning är ett kostnadsfritt tillval som ingår i alla våra paket, oavsett vilket paket du beställer.',
  'Kan jag få veta könet per foster vid tvillingar?' => 'Nej. Vid tvillinggraviditet kan svaret bara anges som "endast flickor" eller "minst en pojke" – inte per foster.',
  'Är det opassande att vilja veta barnets kön?' => 'Nej, det är fullt tillåtet i Sverige att vilja veta barnets kön i förväg.',
  'Från vilken vecka kan jag få könsbesked?' => 'Från samma tidpunkt som dina övriga NIPT-resultat, det vill säga från graviditetsvecka 10 fullbordad (10+0).',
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

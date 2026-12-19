<?php get_header(); ?>

  <section style="padding:40px 0 30px;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow hero-anim-1" style="margin-bottom:18px;">Tidspunkt</div>
      <h1 class="display-h hero-anim-2" style="font-size:40px;line-height:1.16;letter-spacing:-0.01em;">
        Fra hvilken uke kan man ta NIPT?
      </h1>
      <p class="hero-anim-3" style="margin-top:20px;font-size:17px;line-height:1.65;">
        Fra fullført svangerskapsuke 10 (10+0) og deretter gjennom resten av svangerskapet. Her er grunnen — og hvor NIPT passer inn blant de andre undersøkelsene.
      </p>
    </div>
  </section>

  <section style="padding:0 0 56px;">
    <div class="wrap" style="max-width:760px;">
      <div class="reveal" style="background:var(--white);border:1px solid var(--mist);border-left:3px solid var(--rose);border-radius:var(--r-card-sm);padding:26px 28px;">
        <h2 style="font-family:var(--font-serif);font-size:21px;line-height:1.3;color:var(--ink);margin:0 0 12px;">Hvorfor akkurat uke 10+0?</h2>
        <p style="font-size:14.5px;line-height:1.65;margin:0;">Grunnen er den føtale fraksjonen — andelen av fosterets DNA i blodet. Den øker gjennom svangerskapet og når vanligvis et tilstrekkelig nivå for et pålitelig resultat først rundt 10+0. Derfor er det det tidligste tidspunktet NIPT kan tas, uansett hvilken pakke du velger.</p>
      </div>
    </div>
  </section>

  <section style="padding:56px 0;background:var(--blush);">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Hele svangerskapet i korte trekk</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:20px;">NIPT og svangerskapsukene</h2>
      <div style="display:flex;flex-direction:column;">
        <div class="reveal" style="padding:18px 0;border-top:1px solid rgba(33,36,59,0.1);">
          <h3 class="h-benefit" style="font-size:16px;">Uke 10+0</h3>
          <p style="margin-top:6px;font-size:14.5px;line-height:1.6;color:var(--body-text);">Tidligste mulige tidspunkt for NIPT. Testen kan i praksis tas når som helst etter 10+0 gjennom resten av svangerskapet — den er ikke like tidsfølsom som KUB.</p>
        </div>
        <div class="reveal" style="padding:18px 0;border-top:1px solid rgba(33,36,59,0.1);">
          <h3 class="h-benefit" style="font-size:16px;">Uke 11–14</h3>
          <p style="margin-top:6px;font-size:14.5px;line-height:1.6;color:var(--body-text);">Tidsvinduet for KUB, med best måleverdier rundt uke 12 — nakkeoppklaringen som måles med ultralyd er bare pålitelig i denne perioden. Morkakeprøve (CVS) kan også tas fra uke 11, hvis det trengs som bekreftende diagnostikk.</p>
        </div>
        <div class="reveal" style="padding:18px 0;border-top:1px solid rgba(33,36,59,0.1);">
          <h3 class="h-benefit" style="font-size:16px;">Uke 15 og utover</h3>
          <p style="margin-top:6px;font-size:14.5px;line-height:1.6;color:var(--body-text);">Fostervannsprøve (amniocentese) kan tas fra dette tidspunktet, hvis et NIPT-svar må bekreftes diagnostisk.</p>
        </div>
        <div class="reveal" style="padding:18px 0;border-top:1px solid rgba(33,36,59,0.1);border-bottom:1px solid rgba(33,36,59,0.1);">
          <h3 class="h-benefit" style="font-size:16px;">Uke 18–20</h3>
          <p style="margin-top:6px;font-size:14.5px;line-height:1.6;color:var(--body-text);">Den strukturelle ultralydundersøkelsen — en egen undersøkelse som NIPT verken erstatter eller foregriper.</p>
        </div>
      </div>
      <p style="margin-top:20px;font-size:14.5px;line-height:1.6;"><a href="<?php echo esc_url( home_url( '/nipt-eller-kub/' ) ); ?>" style="color:var(--rose-deep);font-weight:600;">Les mer om forskjellen mellom NIPT og KUB</a>.</p>
    </div>
  </section>

  <section style="padding:56px 0;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Praktisk</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:20px;">Bestill i god tid</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Tidlig ultralyd anbefales før blodprøven, for å fastslå svangerskapsuke og antall fostre — men det er ikke et krav. Valget er ditt, og du kan ta NIPT uten.</p>
        <?php /* NO-SJEKK: stämmer "24 timmar + postgång" för Norge? Kit via Strömstad eller post med tull. */ ?>
        <p>Vi sender testsettet innen 24 timer etter bestillingen, men posttiden kommer i tillegg. Bestill derfor gjerne noen dager før du vil ta prøven, slik at settet rekker frem i tide til riktig uke.</p>
      </div>
    </div>
  </section>

  <section style="padding:0 0 70px;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Vanlige spørsmål</div>
      <h2 class="heading-lg reveal" style="font-size:28px;margin-bottom:8px;">Om tidspunktet for NIPT</h2>
      <div class="reveal"><div id="faq-list"></div></div>
    </div>
  </section>

<?php
$nipt_page_faq = [
  'Fra hvilken uke kan man ta NIPT?' => 'Fra fullført svangerskapsuke 10 (10+0) og deretter gjennom resten av svangerskapet. Grunnen er den føtale fraksjonen — andelen av fosterets DNA i blodet — som vanligvis når et tilstrekkelig nivå for pålitelig analyse først rundt 10+0.',
  'Hvorfor kan man ikke ta NIPT tidligere?' => 'Analysen krever en viss mengde fritt føtalt DNA i blodet (føtal fraksjon). Den øker gjennom svangerskapet og er sjelden tilstrekkelig før uke 10+0. Life Genomics NIPT har kvalitetskontroller for føtal fraksjon for å sikre et pålitelig resultat.',
  'Hvor lenge kan man vente med å ta NIPT?' => 'NIPT kan i praksis tas når som helst etter 10+0 gjennom resten av svangerskapet — den er ikke like tidsfølsom som KUB, som bare er pålitelig mellom uke 11 og 14.',
  'Må jeg ta ultralyd før NIPT?' => 'Det anbefales, for å fastslå svangerskapsuke og antall fostre før blodprøven — men det er ikke et krav. Valget er ditt, og du kan ta NIPT uten.',
  'Hvor lang tid går det før jeg får svar?' => 'Vanligvis 6–10 virkedager fra blodprøven er tatt, deretter er svaret tilgjengelig i pasientportalen din.',
  'Når bør jeg bestille testsettet?' => 'Vi sender testsettet innen 24 timer etter bestilling, men posttiden kommer i tillegg. Bestill gjerne noen dager før du vil ta prøven, slik at settet rekker frem i tide.',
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
      <p style="margin-top:18px;font-size:16px;line-height:1.6;color:rgba(255,255,255,0.82);">Vi sender testsettet innen 24 timer. Svar i pasientportalen innen 6–10 virkedager.</p>
      <a href="<?php echo esc_url( home_url( '/nipt-pris/' ) ); ?>" class="pill-btn pill-white" style="margin-top:28px;">Se pakker og priser</a>
    </div>
  </section>
<?php get_footer(); ?>

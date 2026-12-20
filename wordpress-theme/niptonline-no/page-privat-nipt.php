<?php get_header(); ?>

  <section style="padding:40px 0 30px;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow hero-anim-1" style="margin-bottom:18px;">Privat NIPT</div>
      <h1 class="display-h hero-anim-2" style="font-size:40px;line-height:1.16;letter-spacing:-0.01em;">
        Privat NIPT — uten henvisning og uten venteliste
      </h1>
      <p class="hero-anim-3" style="margin-top:20px;font-size:17px;line-height:1.65;">
        Det offentlige tilbudet om NIPT avhenger blant annet av alder, og omfatter trisomi 13, 18 og 21. Privat NIPT hos oss bestiller du selv, uansett alder. Prøven tas i Sverige.
      </p>
    </div>
  </section>

  <section style="padding:0 0 46px;">
    <div class="wrap"><?php niptonline_trust_row(); ?></div>
  </section>

  <section style="padding:0 0 56px;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Hvorfor mange velger privat</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:20px;">Tre vanlige grunner</h2>
      <div style="display:flex;flex-direction:column;">
        <div class="reveal" style="padding:20px 0;border-top:1px solid var(--mist);">
          <h3 class="h-benefit" style="font-size:16px;">Man ønsker en utvidet analyse</h3>
          <p style="margin-top:8px;font-size:14.5px;line-height:1.6;color:var(--body-text);">Det offentlige tilbudet omfatter trisomi 13, 18 og 21. Hos oss kan du også få analysert kjønnskromosomer, kjønn og mikrodelesjoner, avhengig av hvilken prøvepakke du velger.</p>
        </div>
        <div class="reveal" style="padding:20px 0;border-top:1px solid var(--mist);">
          <h3 class="h-benefit" style="font-size:16px;">Man får ikke tilbudet i det offentlige</h3>
          <p style="margin-top:8px;font-size:14.5px;line-height:1.6;color:var(--body-text);">Gratis NIPT tilbys dem som er 35 år eller eldre ved termin, eller har en annen indikasjon. Kromosomavvik forekommer i alle aldre, og sannsynligheten er ikke null fordi man er ung — derfor velger mange å ta testen likevel.</p>
        </div>
        <div class="reveal" style="padding:20px 0;border-top:1px solid var(--mist);border-bottom:1px solid var(--mist);">
          <h3 class="h-benefit" style="font-size:16px;">Man vil ha svar tidlig</h3>
          <p style="margin-top:8px;font-size:14.5px;line-height:1.6;color:var(--body-text);">NIPT kan tas fra svangerskapsuke 10+0, mens det offentlige tilbudet om tidlig ultralyd er i uke 11–14. Privat slipper du dessuten å vente på en time i det offentlige.</p>
        </div>
      </div>
    </div>
  </section>

  <section style="padding:56px 0;background:var(--blush);">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Slik går det til</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:20px;">Ingen henvisning nødvendig</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Du bestiller direkte her på nettsiden — du trenger ingen henvisning fra lege eller jordmor. Så velger du klinikk i Sverige og tar blodprøven der. Prøvesettet ligger klart på klinikken i Strömstad (0 NOK), eller sendes hjem til deg i Norge (200 NOK) — da tar du det med til klinikken. Svaret kommer i din krypterte pasientportal innen 6–10 virkedager.</p>
        <p>Privat NIPT erstatter ikke svangerskapsomsorgen. Du går til de vanlige kontrollene hos jordmor eller fastlege — NIPT er et tillegg du velger selv.</p>
      </div>
      <div class="reveal" style="margin-top:28px;"><?php niptonline_included_block(); ?></div>
    </div>
  </section>

  <section style="padding:56px 0 70px;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Vanlige spørsmål</div>
      <h2 class="heading-lg reveal" style="font-size:28px;margin-bottom:8px;">Privat NIPT</h2>
      <div class="reveal"><div id="faq-list"></div></div>
    </div>
  </section>

<?php
$nipt_priv_faq = [
  'Trenger jeg henvisning for å bestille privat NIPT?' => 'Nei. Privat NIPT bestiller du selv direkte — du trenger ingen henvisning fra lege eller jordmor.',
  'Hva koster privat NIPT?' => 'Fra 5 290 NOK hos niptonline.no. Blodprøvetaking, analyse og prøvesvar via lege er inkludert. Prøvesettet ligger klart for deg i Strömstad (0 NOK) eller sendes hjem til deg i Norge (200 NOK). Reisen til Sverige dekker du selv.',
  'Kan man få NIPT gratis?' => 'Det offentlige tilbyr gratis NIPT for trisomi 13, 18 og 21 til dem som er 35 år eller eldre ved termin, eller som har en annen indikasjon. Spør jordmor eller fastlege om hva som gjelder for deg.',
  'Må jeg fortelle jordmoren at jeg har tatt NIPT?' => 'Du bestemmer selv, men det er en god idé. Jordmor eller fastlege har nytte av informasjonen videre i svangerskapet, særlig hvis resultatet viser økt sannsynlighet.',
  'Hva skjer hvis resultatet viser økt sannsynlighet?' => niptonline_text_avvikande_svar(),
  'Er privat NIPT samme test som i det offentlige?' => 'Metoden er den samme — analyse av fritt føtalt DNA. Forskjellen er først og fremst hva testen undersøker: hos oss kan du få analysert mer enn de tre vanligste trisomiene. Analysen gjøres i Gøteborg på et laboratorium akkreditert av Swedac etter ISO 15189.',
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
      <div class="eyebrow" style="color:var(--rose-pale);margin-bottom:18px;justify-content:center;display:flex;">Klar?</div>
      <h2 class="heading-lg" style="font-size:31px;line-height:1.2;color:var(--white);">Bestill NIPT i dag</h2>
      <p style="margin-top:18px;font-size:16px;line-height:1.6;color:rgba(255,255,255,0.82);">Svar i pasientportalen din innen 6–10 virkedager.</p>
      <a href="<?php echo esc_url( home_url( '/nipt-pris/' ) ); ?>" class="pill-btn pill-white" style="margin-top:28px;">Se prøvepakker og priser</a>
    </div>
  </section>
<?php get_footer(); ?>

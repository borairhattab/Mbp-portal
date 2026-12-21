<?php if ( ! defined( 'ABSPATH' ) ) exit;
/* Norsk takkeside for niptonline.no (etappe 3). Tekstene er skrevet av Claude og skal språkgranskes før lansering. */
$niptco_mail = defined( 'NIPTCO_CONTACT_EMAIL' ) ? NIPTCO_CONTACT_EMAIL : 'info@niptonline.se';
?>
<div class="niptco-tack" id="niptco-tack" data-state="loading" lang="nb">

  <div class="niptco-tack-inner">

    <!-- loading -->
    <div class="niptco-tack-view" data-view="loading">
      <div class="niptco-tack-spinner" aria-hidden="true"></div>
      <p>Bekrefter betalingen din…</p>
    </div>

    <!-- bekräftad -->
    <div class="niptco-tack-view" data-view="paid" hidden>
      <div class="niptco-tack-card">

        <div class="niptco-tack-hero">
          <svg class="niptco-tack-hero-wm" viewBox="0 0 200 200" width="260" height="260" fill="none" stroke="#ffffff" stroke-width="5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M92 20c-24 9-40 33-40 60 0 18 7 33 19 43-12 3-21 14-21 26 0 16 13 27 28 27h15c18 0 34-15 34-33v-10c16-5 28-20 28-38 0-22-18-40-40-40-5 0-11 1-15 4" /><circle cx="97" cy="52" r="10" fill="#ffffff" stroke="none" /></svg>

          <div class="niptco-tack-check" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none"><path d="M5 13l4 4L19 7" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg>
          </div>
          <h1>Takk for bestillingen</h1>
          <div class="niptco-tack-order" id="niptco-tack-order" hidden></div>
          <p class="niptco-tack-lead">Betalingen er mottatt. Vi har sendt en ordrebekreftelse på e-post, med lenken til din personlige side der du fyller ut helseerklæringen og følger hele undersøkelsen.</p>
        </div>

        <div class="niptco-tack-body">
          <div class="niptco-tack-eyebrow">Hva skjer nå</div>
          <h2 class="niptco-tack-subhead">Slik går det til</h2>

          <ol class="niptco-steps">
            <li>
              <span class="niptco-step-num">01</span>
              <div>
                <div class="st">Du får din personlige side</div>
                <div class="sd">Fyll ut helseerklæringen så snart du kan. Uten den kan ikke blodprøven analyseres.</div>
              </div>
            </li>
            <li>
              <span class="niptco-step-num">02</span>
              <div>
                <div class="st">Ta blodprøven i Sverige</div>
                <div class="sd">Prøven tas hos klinikken du valgte, fra svangerskapsuke 10+0. Hvis du valgte en annen klinikk enn den i Strömstad, sendes prøvesettet hjem til deg først. Ta med settet og gyldig legitimasjon. Har du bedt om hjelp med timebestilling, tar vi kontakt.</div>
              </div>
            </li>
            <li>
              <span class="niptco-step-num">03</span>
              <div>
                <div class="st">Prøven sendes til laboratoriet</div>
                <div class="sd">Prøven sendes med forhåndsbetalt fraktseddel til laboratoriet i Göteborg.</div>
              </div>
            </li>
            <li>
              <span class="niptco-step-num">04</span>
              <div>
                <div class="st">Prøven analyseres</div>
                <div class="sd">Når prøven er fremme, analyseres den hos samarbeidspartneren vår, Life Genomics, med den nyeste NIPT-teknologien.</div>
              </div>
            </li>
            <li class="niptco-step-final">
              <span class="niptco-step-num">05</span>
              <div>
                <div class="st">Du får svaret</div>
                <div class="sd">Svaret leveres i den krypterte pasientportalen din innen 6–10 virkedager. Ved forhøyet sannsynlighet bestiller vi et digitalt legemøte for å gå gjennom resultatet.</div>
              </div>
            </li>
          </ol>
        </div>

      </div>
    </div>

    <!-- väntar -->
    <div class="niptco-tack-view" data-view="pending" hidden>
      <div class="niptco-tack-check pending" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none"><path d="M12 7v5l3 3" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2.5"/></svg>
      </div>
      <h1>Bestillingen din mottas</h1>
      <p class="niptco-tack-lead">Betalingen behandles fortsatt. Du kan lukke denne siden. Så snart den er ferdig, sender vi bekreftelsen og lenken til din personlige side på e-post.</p>
    </div>

    <!-- fel -->
    <div class="niptco-tack-view" data-view="error" hidden>
      <div class="niptco-tack-check error" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none"><path d="M12 8v5M12 16h.01" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2.5"/></svg>
      </div>
      <h1>Betalingen ble ikke fullført</h1>
      <p class="niptco-tack-lead">Ingen bestilling er lagt og ingen penger er trukket. Du kan enkelt prøve igjen.<br><br>Ble et beløp trukket likevel? Ta kontakt på <a href="mailto:<?php echo esc_attr( $niptco_mail ); ?>"><?php echo esc_html( $niptco_mail ); ?></a>, så ordner vi det.</p>
      <a href="<?php echo esc_url( home_url( niptco_paths()['kassa'] ) ); ?>" class="niptco-tack-follow">Prøv igjen</a>
    </div>

  </div>
</div>

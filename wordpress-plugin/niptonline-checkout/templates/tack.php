<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<div class="niptco-tack" id="niptco-tack" data-state="loading">

  <div class="niptco-tack-inner">

    <!-- loading -->
    <div class="niptco-tack-view" data-view="loading">
      <div class="niptco-tack-spinner" aria-hidden="true"></div>
      <p>Bekräftar din betalning…</p>
    </div>

    <!-- bekräftad -->
    <div class="niptco-tack-view" data-view="paid" hidden>
      <div class="niptco-tack-card">

        <div class="niptco-tack-hero">
          <svg class="niptco-tack-hero-wm" viewBox="0 0 200 200" width="260" height="260" fill="none" stroke="#ffffff" stroke-width="5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M92 20c-24 9-40 33-40 60 0 18 7 33 19 43-12 3-21 14-21 26 0 16 13 27 28 27h15c18 0 34-15 34-33v-10c16-5 28-20 28-38 0-22-18-40-40-40-5 0-11 1-15 4" /><circle cx="97" cy="52" r="10" fill="#ffffff" stroke="none" /></svg>

          <div class="niptco-tack-check" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none"><path d="M5 13l4 4L19 7" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg>
          </div>
          <h1>Tack för din beställning</h1>
          <div class="niptco-tack-order" id="niptco-tack-order" hidden></div>
          <p class="niptco-tack-lead">Betalningen är mottagen. Vi har mejlat en orderbekräftelse till dig. Så snart ditt provkit har skickats får du ett nytt mejl med en länk där du följer hela undersökningen.</p>
        </div>

        <div class="niptco-tack-body">
          <div class="niptco-tack-eyebrow">Vad händer nu</div>
          <h2 class="niptco-tack-subhead">Så går det till</h2>

          <ol class="niptco-steps">
            <li>
              <span class="niptco-step-num">01</span>
              <div>
                <div class="st">Ditt provkit skickas hem</div>
                <div class="sd">Ett provtagningskit med allt du behöver — inklusive en förbetald retursedel — skickas hem till dig.</div>
              </div>
            </li>
            <li>
              <span class="niptco-step-num">02</span>
              <div>
                <div class="st">Hitta din närmaste klinik</div>
                <div class="sd">Sök upp en av våra samarbetande kliniker. Många tar emot drop-in, men vissa kräver tidsbokning — kontrollera det innan du åker. Blodprovet tas enkelt och tryggt, från graviditetsvecka 10+0.</div>
              </div>
            </li>
            <li>
              <span class="niptco-step-num">03</span>
              <div>
                <div class="st">Skicka tillbaka provkit</div>
                <div class="sd">Provkitet med innehållet skickas tillbaka till labbet i Göteborg med förbetald fraktsedel.</div>
              </div>
            </li>
            <li>
              <span class="niptco-step-num">04</span>
              <div>
                <div class="st">Provet analyseras</div>
                <div class="sd">Väl framme analyseras ditt blodprov hos vår samarbetspartner Life Genomics med senaste NIPT-tekniken.</div>
              </div>
            </li>
            <li class="niptco-step-final">
              <span class="niptco-step-num">05</span>
              <div>
                <div class="st">Du får ditt svar</div>
                <div class="sd">Svaret levereras i din krypterade patientportal inom 6–10 arbetsdagar. Vid förhöjd sannolikhet bokar vi in ett digitalt läkarmöte för att gå igenom resultatet.</div>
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
      <h1>Din beställning tas emot</h1>
      <p class="niptco-tack-lead">Betalningen behandlas fortfarande. Du kan stänga den här sidan – så snart den är klar mejlar vi bekräftelsen och länken till din ärendesida.</p>
    </div>

    <!-- fel -->
    <div class="niptco-tack-view" data-view="error" hidden>
      <div class="niptco-tack-check error" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none"><path d="M12 8v5M12 16h.01" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2.5"/></svg>
      </div>
      <h1>Betalningen slutfördes inte</h1>
      <p class="niptco-tack-lead">Ingen order har lagts och inga pengar har dragits. Du kan enkelt försöka igen.<br><br>Drogs ändå ett belopp? Hör av dig till <a href="mailto:info@niptonline.se">info@niptonline.se</a> så reder vi ut det.</p>
      <a href="/kassa/" class="niptco-tack-follow">Försök igen</a>
    </div>

  </div>
</div>

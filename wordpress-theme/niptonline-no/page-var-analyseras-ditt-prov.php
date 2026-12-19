<?php get_header(); ?>

<!-- HERO -->
  <section style="padding:40px 0 34px;text-align:center;">
    <div class="wrap" style="max-width:720px;margin:0 auto;">
      <div class="eyebrow hero-anim-1" style="justify-content:center;display:flex;margin-bottom:20px;">Laboratorium &amp; kvalitet</div>
      <h1 class="display-h hero-anim-2" style="font-size:42px;line-height:1.16;letter-spacing:-0.01em;">
        Hvor analyseres prøven din?
      </h1>
      <p class="hero-anim-3" style="margin-top:20px;font-size:17px;line-height:1.6;">
        Prøven din analyseres i Gøteborg i Sverige, på et laboratorium akkreditert av Swedac etter ISO 15189.
      </p>
    </div>
  </section>

  <section style="padding:0 0 46px;">
    <div class="wrap"><?php niptonline_trust_row(); ?></div>
  </section>

  <!-- FAKTA -->
  <section style="padding:0 0 64px;">
    <div class="wrap" style="max-width:980px;"><div class="reveal"><?php niptonline_lab_block( false ); ?></div></div>
  </section>

  <!-- VAD ACKREDITERING INNEBÄR -->
  <section style="padding:70px 0;background:var(--blush);">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:16px;">Hva akkrediteringen innebærer</div>
      <h2 class="heading-lg reveal" style="font-size:30px;line-height:1.22;margin-bottom:20px;">Kontrollert av en uavhengig myndighet</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Swedac er Sveriges nasjonale akkrediteringsorgan. At et laboratorium er akkreditert etter <strong>ISO 15189</strong> — standarden for medisinske laboratorier — betyr at virksomheten kontrolleres løpende av Swedac, at hver analyse kan spores fra prøverør til svar, og at kompetansekrav, utstyr og metoder er dokumentert og kontrollert.</p>
        <p>Akkrediteringen er altså ikke noe laboratoriet utsteder til seg selv. Den er et myndighetsvedtak som vurderes på nytt, og som kan trekkes tilbake hvis kravene ikke oppfylles.</p>
        <p>Analysen utføres av vår samarbeidspartner <strong>Life Genomics</strong> i Gøteborg, som har utført titusenvis av NIPT siden 2014 og er Sveriges eneste privateide akkrediterte NIPT-laboratorium.</p>
      </div>
    </div>
  </section>

<?php // NO-SJEKK: "prøvesettet du har fått hjem" stämmer inte för den som tar provet i Strömstad; 24-timmarslöftet (CTA) ej beslutat för Norge. ?>
  <!-- PROVETS VÄG -->
  <section style="padding:70px 0;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:16px;">Prøvens vei</div>
      <h2 class="heading-lg reveal" style="font-size:30px;line-height:1.22;margin-bottom:28px;">Fra prøvetakingsstedet til svaret ditt</h2>

      <div style="display:flex;flex-direction:column;">
        <div class="reveal" style="padding:20px 0;border-top:1px solid var(--mist);">
          <h3 class="h-benefit" style="font-size:16px;">1. Prøvetakingen</h3>
          <p style="margin-top:8px;font-size:14.5px;line-height:1.6;color:var(--body-text);">Blodprøven tas på ett av over <?php echo (int) niptonline_n_total(); ?> prøvetakingssteder i Sverige. Alt som trengs ligger i prøvesettet du har fått hjem, inkludert merking og forhåndsbetalt returfrakt.</p>
        </div>
        <div class="reveal" style="padding:20px 0;border-top:1px solid var(--mist);">
          <h3 class="h-benefit" style="font-size:16px;">2. Transporten</h3>
          <p style="margin-top:8px;font-size:14.5px;line-height:1.6;color:var(--body-text);">Prøven sendes direkte til laboratoriet i Gøteborg med den forhåndsbetalte fraktseddelen. Det kommer ingen ekstra kostnad.</p>
        </div>
        <div class="reveal" style="padding:20px 0;border-top:1px solid var(--mist);">
          <h3 class="h-benefit" style="font-size:16px;">3. Samtykket</h3>
          <p style="margin-top:8px;font-size:14.5px;line-height:1.6;color:var(--body-text);">Før analysen starter, signerer du laboratoriets eget samtykkeskjema, som sendes til deg på e-post. Analysen starter ikke før det er signert.</p>
        </div>
        <div class="reveal" style="padding:20px 0;border-top:1px solid var(--mist);">
          <h3 class="h-benefit" style="font-size:16px;">4. Analysen</h3>
          <p style="margin-top:8px;font-size:14.5px;line-height:1.6;color:var(--body-text);">Fritt føtalt DNA i blodet analyseres med sekvensering. Kvalitetskontroller måler blant annet føtal fraksjon, for å sikre at det finnes nok foster-DNA til et pålitelig resultat.</p>
        </div>
        <div class="reveal" style="padding:20px 0;border-top:1px solid var(--mist);border-bottom:1px solid var(--mist);">
          <h3 class="h-benefit" style="font-size:16px;">5. Svaret</h3>
          <p style="margin-top:8px;font-size:14.5px;line-height:1.6;color:var(--body-text);">Resultatet leveres i din krypterte pasientportal innen 6–10 virkedager. Ved økt sannsynlighet avtaler legen din et digitalt møte for å gå gjennom svaret og neste steg.</p>
        </div>
      </div>
    </div>
  </section>

  <!-- SCREENING, INTE DIAGNOS -->
  <section style="padding:0 0 76px;">
    <div class="wrap" style="max-width:760px;">
      <div class="reveal" style="background:var(--white);border:1px solid var(--mist);border-left:3px solid var(--rose);border-radius:var(--r-card-sm);padding:26px 28px;">
        <h3 style="font-family:var(--font-serif);font-size:19px;line-height:1.3;color:var(--ink);margin:0 0 10px;">NIPT er en screeningtest — ikke en diagnose</h3>
        <p style="font-size:14.5px;line-height:1.65;margin:0 0 12px;">Et akkreditert laboratorium øker påliteligheten i analysen, men endrer ikke hva en screeningtest er. NIPT vurderer sannsynligheten for visse kromosomavvik. Et avvikende resultat må alltid bekreftes med en diagnostisk prøve — morkakeprøve eller fostervannsprøve — før man trekker noen konklusjoner.</p>
        <p style="font-size:14.5px;line-height:1.65;margin:0;">Testen erstatter ikke ultralydundersøkelser og kan ikke oppdage alle genetiske tilstander eller misdannelser.</p>
      </div>
    </div>
  </section>

  <!-- CTA -->
  <section style="background:var(--rose-deep);padding:88px 0;">
    <div class="wrap" style="text-align:center;max-width:600px;margin:0 auto;">
      <div class="eyebrow" style="color:var(--rose-pale);margin-bottom:18px;justify-content:center;display:flex;">Klar?</div>
      <h2 class="heading-lg" style="font-size:32px;line-height:1.2;color:var(--white);">Bestill NIPT i dag</h2>
      <p style="margin-top:18px;font-size:16px;line-height:1.6;color:rgba(255,255,255,0.82);">Vi sender prøvesettet innen 24 timer. Svar i pasientportalen din innen 6–10 virkedager.</p>
      <a href="<?php echo esc_url( home_url( '/nipt-pris/' ) ); ?>" class="pill-btn pill-white" style="margin-top:30px;">Se prøvepakker &amp; priser</a>
    </div>
  </section>
<?php get_footer(); ?>

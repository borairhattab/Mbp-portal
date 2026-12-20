<?php get_header(); ?>

<!-- HERO -->
  <section style="padding:40px 0 90px;">
    <div class="wrap hero-grid" style="display:grid;grid-template-columns:1.05fr 0.95fr;gap:64px;align-items:center;">
      <div>
        <div class="eyebrow hero-anim-1" style="margin-bottom:20px;">Om NIPT</div>
        <h1 class="display-h hero-anim-2" style="font-size:46px;line-height:1.14;letter-spacing:-0.01em;">
          Tidlig og pålitelig kunnskap om barnets helse
        </h1>
        <p class="hero-anim-3" style="margin-top:22px;font-size:17px;line-height:1.6;max-width:480px;">
          Å ta NIPT er enkelt. Alt som trengs er en blodprøve som kan tas fra svangerskapsuke 10+0 — og svaret gir deg og familien tid til å forberede dere, uansett hva det viser.
        </p>
        <div class="hero-anim-3" style="display:flex;align-items:center;gap:26px;margin-top:34px;flex-wrap:wrap;">
          <a href="<?php echo esc_url( home_url( '/' ) ); ?>#priser" class="pill-btn pill-rose">Bestill din test</a>
          <a href="<?php echo esc_url( home_url( '/sa-gar-det-till/' ) ); ?>" class="text-link">Slik foregår det <svg width="13" height="13" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
        </div>
      </div>
      <div class="reveal" style="border-radius:var(--r-card);overflow:hidden;height:480px;">
        <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/om-nipt-hero.jpg" alt="Gravid kvinne" style="width:100%;height:100%;object-fit:cover;object-position:75% 30%;display:block;">
      </div>
    </div>
  </section>

  <!-- NIPT ANALYSERAR DNA -->
  <section style="padding:75px 0;background:var(--blush);">
    <div class="wrap info-split" style="display:grid;grid-template-columns:1fr 1fr;gap:56px;align-items:start;">
      <div>
        <div class="eyebrow reveal" style="margin-bottom:16px;">NIPT analyserer DNA</div>
        <h2 class="heading-lg reveal" style="font-size:34px;line-height:1.2;">En blodprøve, full av informasjon</h2>
      </div>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Under svangerskapet inneholder den gravides blod små fragmenter av DNA fra fosteret — såkalt fritt føtalt DNA. NIPT analyserer disse fragmentene for å vurdere sannsynligheten for visse kromosomavvik, uten at det innebærer noen risiko for fosteret.</p>
        <p>Hver celle i kroppen inneholder normalt 46 kromosomer ordnet i 23 par: 22 par autosomer og ett par kjønnskromosomer. NIPT kan oppdage avvik i antall kromosomer (aneuploidier, som monosomi og trisomi) og i noen tilfeller også strukturelle avvik som delesjoner og duplikasjoner.</p>
      </div>
    </div>
  </section>

  <!-- TRYGGHETEN I ATT FÅ SVAR -->
  <section style="padding:75px 0;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:16px;">Tryggheten i å få svar</div>
      <h2 class="heading-lg reveal" style="font-size:34px;line-height:1.2;margin-bottom:24px;">Kunnskap gir deg mulighet til å velge</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Å få informasjon om barnets helse tidlig gir deg og familien tid til å forberede dere — uansett hva svaret viser. For noen handler det om å kunne avtale veiledning eller møte andre familier i lignende situasjon. For andre handler det rett og slett om å kunne puste ut.</p>
        <p>Valget er alltid ditt som forelder, og først og fremst hennes eller hans som bærer barnet. Vår rolle er å gi deg et pålitelig grunnlag — ikke å ta beslutninger for deg.</p>
      </div>
    </div>
  </section>

  <!-- VAD TESTET VISAR -->
  <section style="padding:75px 0;background:var(--blush);">
    <div class="wrap">
      <div style="max-width:640px;margin-bottom:48px;">
        <div class="eyebrow reveal" style="margin-bottom:16px;">Hva testen viser</div>
        <h2 class="heading-lg reveal" style="font-size:34px;line-height:1.2;">Fra de vanligste trisomiene til sjeldne syndromer</h2>
      </div>

      <div class="reveal info-trio" style="display:grid;grid-template-columns:repeat(3,1fr);gap:16px;">
        <div style="background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;">
          <div class="eyebrow" style="margin-bottom:10px;">De vanlige trisomiene</div>
          <p style="font-size:14px;line-height:1.6;">Trisomi 21 (Downs syndrom), trisomi 18 (Edwards syndrom) og trisomi 13 (Pataus syndrom).</p>
        </div>
        <div style="background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;">
          <div class="eyebrow" style="margin-bottom:10px;">Kjønnskromosomavvik</div>
          <p style="font-size:14px;line-height:1.6;">Turners syndrom, Klinefelters syndrom, trippel X-syndrom og Jacobs syndrom (XYY).</p>
        </div>
        <div style="background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;">
          <div class="eyebrow" style="margin-bottom:10px;">Mikrodelesjoner &amp; kjønnssvar</div>
          <p style="font-size:14px;line-height:1.6;">Opptil 92 mikrodelesjons-/duplikasjonssyndromer avhengig av prøvepakke, samt valgfri kjønnsbestemmelse.</p>
        </div>
      </div>

      <a href="<?php echo esc_url( home_url( '/' ) ); ?>#priser" class="pill-btn pill-rose reveal" style="margin-top:36px;">Se alle prøvepakker &amp; priser</a>
    </div>
  </section>

  <!-- NIPT JÄMFÖRT MED ANDRA METODER -->
  <section style="padding:75px 0;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:16px;">NIPT sammenlignet med andre metoder</div>
      <h2 class="heading-lg reveal" style="font-size:34px;line-height:1.2;margin-bottom:32px;">Høyere treffsikkerhet, ingen risiko for spontanabort</h2>

      <div style="display:flex;flex-direction:column;">
        <div class="reveal" style="display:flex;gap:22px;padding:22px 0;border-top:1px solid var(--mist);">
          <div style="flex:1;"><h3 class="h-benefit" style="font-size:17px;">NIPT</h3><p style="margin-top:8px;font-size:14px;line-height:1.6;color:var(--body-text);">&gt;99 % treffsikkerhet og omtrent 70 ganger lavere risiko for falskt positivt svar enn tradisjonell screening i første trimester. Krever bare en blodprøve — ingen risiko for spontanabort.</p></div>
        </div>
        <div class="reveal" style="display:flex;gap:22px;padding:22px 0;border-top:1px solid var(--mist);">
          <div style="flex:1;"><h3 class="h-benefit" style="font-size:17px;">KUB (kombinert ultralyd og blodprøve)</h3><p style="margin-top:8px;font-size:14px;line-height:1.6;color:var(--body-text);">Tradisjonell screening i første trimester som beregner sannsynlighet, men med lavere treffsikkerhet og flere falskt positive svar enn NIPT.</p></div>
        </div>
        <div class="reveal" style="display:flex;gap:22px;padding:22px 0;border-top:1px solid var(--mist);border-bottom:1px solid var(--mist);">
          <div style="flex:1;"><h3 class="h-benefit" style="font-size:17px;">Fostervannsprøve &amp; morkakeprøve</h3><p style="margin-top:8px;font-size:14px;line-height:1.6;color:var(--body-text);">Diagnostiske tester som gir sikre svar, men som er invasive inngrep med en liten risiko for spontanabort — i motsetning til NIPT.</p></div>
        </div>
      </div>
    </div>
  </section>

  <!-- VIKTIGT ATT VETA -->
  <section style="padding:75px 0;background:var(--blush);">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:16px;">Viktig å vite</div>
      <h2 class="heading-lg reveal" style="font-size:30px;line-height:1.2;margin-bottom:20px;">NIPT er en screeningtest, ikke en diagnostisk test</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>NIPT vurderer sannsynligheten for visse kromosomavvik — den gir ikke et endelig svar. Viser testen økt sannsynlighet, går vi gjennom resultatet med deg i et digitalt legemøte. Du får rapporten med deg til lege eller jordmor der du bor, for diagnostisk testing og et bekreftet svar.</p>
        <p>Testen erstatter ikke ultralydundersøkelser og kan ikke oppdage alle genetiske tilstander eller misdannelser.</p>
      </div>
    </div>
  </section>

  <!-- KVALITET -->
  <section style="padding:75px 0;">
    <div class="wrap usp-grid reveal" style="display:grid;grid-template-columns:repeat(4,1fr);gap:32px;text-align:center;">
      <div>
        <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);">Akkreditert laboratorium</h3>
        <p style="margin-top:8px;font-size:13px;line-height:1.5;">Analyseres hos vår samarbeidspartner Life Genomics i Gøteborg — Sveriges eneste privateide akkrediterte NIPT-laboratorium.</p>
      </div>
      <div>
        <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);">Solid kvalitetsstyring</h3>
        <p style="margin-top:8px;font-size:13px;line-height:1.5;">Hver analyse går gjennom et strengt kvalitetsstyringssystem.</p>
      </div>
      <div>
        <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);">10+ års erfaring</h3>
        <p style="margin-top:8px;font-size:13px;line-height:1.5;">Lang erfaring med NIPT-analyse og fosterdiagnostikk.</p>
      </div>
      <div>
        <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);">Over <?php echo (int) niptonline_n_total(); ?> prøvetakingssteder</h3>
        <p style="margin-top:8px;font-size:13px;line-height:1.5;">På over <?php echo (int) niptonline_n_orter(); ?> steder i hele Sverige — prøvetaking og frakt er inkludert i prisen.</p>
      </div>
    </div>
  </section>

  <!-- LÄS MER -->
  <section style="padding:75px 0;background:var(--blush);">
    <div class="wrap">
      <div style="max-width:640px;margin-bottom:32px;">
        <div class="eyebrow reveal" style="margin-bottom:16px;">Les mer</div>
        <h2 class="heading-lg reveal" style="font-size:30px;line-height:1.2;">Fordyp deg i NIPT</h2>
      </div>
      <div class="reveal usp-grid" style="display:grid;grid-template-columns:repeat(4,1fr);gap:16px;">
        <a href="<?php echo esc_url( home_url( '/nipt-eller-kub/' ) ); ?>" class="card-lift" style="display:block;background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;text-decoration:none;">
          <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);margin:0;">NIPT eller KUB?</h3>
          <p style="margin-top:8px;font-size:13px;line-height:1.5;color:var(--body-text);">Forskjellen i treffsikkerhet og tidspunkt.</p>
        </a>
        <a href="<?php echo esc_url( home_url( '/privat-nipt/' ) ); ?>" class="card-lift" style="display:block;background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;text-decoration:none;">
          <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);margin:0;">Privat NIPT</h3>
          <p style="margin-top:8px;font-size:13px;line-height:1.5;color:var(--body-text);">Uten henvisning, fra 4 290 SEK.</p>
        </a>
        <a href="<?php echo esc_url( home_url( '/nipt-tvillingar/' ) ); ?>" class="card-lift" style="display:block;background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;text-decoration:none;">
          <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);margin:0;">NIPT ved tvillinger</h3>
          <p style="margin-top:8px;font-size:13px;line-height:1.5;color:var(--body-text);">Twins Basic og Twins Pro.</p>
        </a>
        <a href="<?php echo esc_url( home_url( '/nipt-begransningar/' ) ); ?>" class="card-lift" style="display:block;background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;text-decoration:none;">
          <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);margin:0;">Begrensninger ved NIPT</h3>
          <p style="margin-top:8px;font-size:13px;line-height:1.5;color:var(--body-text);">Hva testen ikke kan oppdage.</p>
        </a>
        <a href="<?php echo esc_url( home_url( '/nipt-vecka-10/' ) ); ?>" class="card-lift" style="display:block;background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;text-decoration:none;">
          <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);margin:0;">Fra hvilken uke?</h3>
          <p style="margin-top:8px;font-size:13px;line-height:1.5;color:var(--body-text);">Tidligste mulige tidspunkt.</p>
        </a>
        <a href="<?php echo esc_url( home_url( '/nipt-tillforlitlighet/' ) ); ?>" class="card-lift" style="display:block;background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;text-decoration:none;">
          <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);margin:0;">Hvor pålitelig er NIPT?</h3>
          <p style="margin-top:8px;font-size:13px;line-height:1.5;color:var(--body-text);">Treffsikkerhet forklart.</p>
        </a>
        <a href="<?php echo esc_url( home_url( '/nipt-barnets-kon/' ) ); ?>" class="card-lift" style="display:block;background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;text-decoration:none;">
          <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);margin:0;">Kan NIPT vise barnets kjønn?</h3>
          <p style="margin-top:8px;font-size:13px;line-height:1.5;color:var(--body-text);">Gratis tilvalg i alle pakker.</p>
        </a>
        <a href="<?php echo esc_url( home_url( '/vanliga-fragor/' ) ); ?>" class="card-lift" style="display:block;background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;text-decoration:none;">
          <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);margin:0;">Vanlige spørsmål</h3>
          <p style="margin-top:8px;font-size:13px;line-height:1.5;color:var(--body-text);">Alle spørsmål og svar samlet.</p>
        </a>
      </div>
    </div>
  </section>

  <!-- CTA -->
  <section style="background:var(--rose-deep);padding:90px 0;">
    <div class="wrap bottom-grid reveal" style="display:grid;grid-template-columns:1.1fr 0.9fr;gap:56px;align-items:center;">
      <div>
        <div class="eyebrow" style="color:var(--rose-pale);margin-bottom:18px;">Klar for å finne ut mer?</div>
        <h2 class="heading-lg" style="font-size:32px;line-height:1.2;color:var(--white);">Bestill NIPT i dag</h2>
        <p style="margin-top:18px;font-size:16px;line-height:1.6;color:rgba(255,255,255,0.82);max-width:440px;">Trygt, enkelt og pålitelig — med svar innen 6–10 virkedager i din krypterte pasientportal.</p>
        <a href="<?php echo esc_url( home_url( '/' ) ); ?>#priser" class="pill-btn pill-white" style="margin-top:30px;">Se prøvepakker &amp; priser</a>
      </div>
      <div style="position:relative;width:280px;height:280px;margin-left:auto;border-radius:50%;overflow:hidden;">
        <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/break-gravid.jpg" alt="Gravid kvinne" style="width:100%;height:100%;object-fit:cover;object-position:85% 30%;display:block;">
      </div>
    </div>
  </section>
<?php get_footer(); ?>

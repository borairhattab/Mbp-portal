<?php get_header(); ?>

<!-- HERO -->
  <section style="padding:40px 0 90px;">
    <div class="wrap hero-grid" style="display:grid;grid-template-columns:1.05fr 0.95fr;gap:64px;align-items:center;">
      <div>
        <div class="eyebrow hero-anim-1" style="margin-bottom:20px;">Om NIPT</div>
        <h1 class="display-h hero-anim-2" style="font-size:46px;line-height:1.14;letter-spacing:-0.01em;">
          Tidig och tillförlitlig kunskap om ditt barns hälsa
        </h1>
        <p class="hero-anim-3" style="margin-top:22px;font-size:17px;line-height:1.6;max-width:480px;">
          Att ta NIPT är enkelt. Allt som krävs är ett blodprov som kan tas från graviditetsvecka 10+0 — och svaret ger dig och din familj tid att förbereda er, oavsett vad det visar.
        </p>
        <div class="hero-anim-3" style="display:flex;align-items:center;gap:26px;margin-top:34px;flex-wrap:wrap;">
          <a href="<?php echo esc_url( home_url( '/' ) ); ?>#priser" class="pill-btn pill-rose">Beställ ditt test</a>
          <a href="<?php echo esc_url( home_url( '/sa-gar-det-till/' ) ); ?>" class="text-link">Så går det till <svg width="13" height="13" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
        </div>
      </div>
      <div class="reveal" style="border-radius:var(--r-card);overflow:hidden;height:480px;">
        <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/om-nipt-hero.jpg" alt="Gravid kvinna" style="width:100%;height:100%;object-fit:cover;object-position:75% 30%;display:block;">
      </div>
    </div>
  </section>

  <!-- NIPT ANALYSERAR DNA -->
  <section style="padding:75px 0;background:var(--blush);">
    <div class="wrap info-split" style="display:grid;grid-template-columns:1fr 1fr;gap:56px;align-items:start;">
      <div>
        <div class="eyebrow reveal" style="margin-bottom:16px;">NIPT analyserar DNA</div>
        <h2 class="heading-lg reveal" style="font-size:34px;line-height:1.2;">Ett blodprov, fyllt med information</h2>
      </div>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Under graviditeten innehåller den gravidas blod små fragment av DNA från fostret — så kallat fritt fetalt DNA. NIPT analyserar dessa fragment för att bedöma sannolikheten för vissa kromosomavvikelser, utan att det innebär någon risk för fostret.</p>
        <p>Varje cell i kroppen innehåller normalt 46 kromosomer ordnade i 23 par: 22 par autosomer och ett par könskromosomer. NIPT kan upptäcka avvikelser i antalet kromosomer (aneuploidier, som monosomi och trisomi) och i vissa fall även strukturella avvikelser som deletioner och duplikationer.</p>
      </div>
    </div>
  </section>

  <!-- TRYGGHETEN I ATT FÅ SVAR -->
  <section style="padding:75px 0;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:16px;">Tryggheten i att få svar</div>
      <h2 class="heading-lg reveal" style="font-size:34px;line-height:1.2;margin-bottom:24px;">Kunskap ger dig möjlighet att välja</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Att tidigt få information om ditt barns hälsa ger dig och din familj tid att förbereda er — oavsett vad svaret visar. För en del handlar det om att kunna boka in rådgivning eller möta andra familjer i liknande situation. För andra handlar det helt enkelt om att kunna andas ut.</p>
        <p>Valet ligger alltid hos dig som förälder, och framförallt hos den som bär barnet. Vår roll är att ge dig ett tillförlitligt underlag — inte att fatta beslut åt dig.</p>
      </div>
    </div>
  </section>

  <!-- VAD TESTET VISAR -->
  <section style="padding:75px 0;background:var(--blush);">
    <div class="wrap">
      <div style="max-width:640px;margin-bottom:48px;">
        <div class="eyebrow reveal" style="margin-bottom:16px;">Vad testet visar</div>
        <h2 class="heading-lg reveal" style="font-size:34px;line-height:1.2;">Från de vanligaste trisomierna till sällsynta syndrom</h2>
      </div>

      <div class="reveal info-trio" style="display:grid;grid-template-columns:repeat(3,1fr);gap:16px;">
        <div style="background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;">
          <div class="eyebrow" style="margin-bottom:10px;">De vanliga trisomierna</div>
          <p style="font-size:14px;line-height:1.6;">Trisomi 21 (Downs syndrom), trisomi 18 (Edwards syndrom) och trisomi 13 (Pataus syndrom).</p>
        </div>
        <div style="background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;">
          <div class="eyebrow" style="margin-bottom:10px;">Könskromosomavvikelser</div>
          <p style="font-size:14px;line-height:1.6;">Turners syndrom, Klinefelters syndrom, Triple X-syndrom och Jacobs syndrom (XYY).</p>
        </div>
        <div style="background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;">
          <div class="eyebrow" style="margin-bottom:10px;">Mikrodeletioner &amp; könsbesked</div>
          <p style="font-size:14px;line-height:1.6;">Upp till 92 mikrodeletions-/duplikationssyndrom beroende på provpaket, samt valfri könsbestämning.</p>
        </div>
      </div>

      <a href="<?php echo esc_url( home_url( '/' ) ); ?>#priser" class="pill-btn pill-rose reveal" style="margin-top:36px;">Se alla provpaket &amp; pris</a>
    </div>
  </section>

  <!-- NIPT JÄMFÖRT MED ANDRA METODER -->
  <section style="padding:75px 0;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:16px;">NIPT jämfört med andra metoder</div>
      <h2 class="heading-lg reveal" style="font-size:34px;line-height:1.2;margin-bottom:32px;">Högre träffsäkerhet, ingen risk för missfall</h2>

      <div style="display:flex;flex-direction:column;">
        <div class="reveal" style="display:flex;gap:22px;padding:22px 0;border-top:1px solid var(--mist);">
          <div style="flex:1;"><h3 class="h-benefit" style="font-size:17px;">NIPT</h3><p style="margin-top:8px;font-size:14px;line-height:1.6;color:var(--body-text);">&gt;99 % träffsäkerhet och cirka 70 gånger lägre risk för falskt positivt svar än traditionell förstatrimesterscreening. Innebär bara ett blodprov — ingen risk för missfall.</p></div>
        </div>
        <div class="reveal" style="display:flex;gap:22px;padding:22px 0;border-top:1px solid var(--mist);">
          <div style="flex:1;"><h3 class="h-benefit" style="font-size:17px;">KUB (kombinerat ultraljud och blodprov)</h3><p style="margin-top:8px;font-size:14px;line-height:1.6;color:var(--body-text);">Traditionell förstatrimesterscreening som skattar sannolikhet, men med lägre träffsäkerhet och fler falskt positiva svar än NIPT.</p></div>
        </div>
        <div class="reveal" style="display:flex;gap:22px;padding:22px 0;border-top:1px solid var(--mist);border-bottom:1px solid var(--mist);">
          <div style="flex:1;"><h3 class="h-benefit" style="font-size:17px;">Fostervattenprov &amp; moderkaksprov</h3><p style="margin-top:8px;font-size:14px;line-height:1.6;color:var(--body-text);">Diagnostiska tester som ger definitiva svar, men är invasiva ingrepp som innebär en liten risk för missfall — till skillnad från NIPT.</p></div>
        </div>
      </div>
    </div>
  </section>

  <!-- VIKTIGT ATT VETA -->
  <section style="padding:75px 0;background:var(--blush);">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:16px;">Viktigt att veta</div>
      <h2 class="heading-lg reveal" style="font-size:30px;line-height:1.2;margin-bottom:20px;">NIPT är ett screeningtest, inte ett diagnostiskt test</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>NIPT bedömer sannolikheten för vissa kromosomavvikelser — det ger inte ett definitivt svar. Visar testet en förhöjd sannolikhet erbjuds du alltid uppföljande rådgivning och remiss till diagnostisk testning för ett bekräftat svar.</p>
        <p>Testet ersätter inte ultraljudsundersökningar och kan inte upptäcka alla genetiska tillstånd eller missbildningar.</p>
      </div>
    </div>
  </section>

  <!-- KVALITET -->
  <section style="padding:75px 0;">
    <div class="wrap usp-grid reveal" style="display:grid;grid-template-columns:repeat(4,1fr);gap:32px;text-align:center;">
      <div>
        <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);">Ackrediterat laboratorium</h3>
        <p style="margin-top:8px;font-size:13px;line-height:1.5;">Analyseras hos vår samarbetspartner Life Genomics — Sveriges enda privatägda ackrediterade NIPT-laboratorium, i Göteborg.</p>
      </div>
      <div>
        <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);">Robust kvalitetsledning</h3>
        <p style="margin-top:8px;font-size:13px;line-height:1.5;">Varje analys går igenom ett strikt kvalitetsledningssystem.</p>
      </div>
      <div>
        <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);">10+ års erfarenhet</h3>
        <p style="margin-top:8px;font-size:13px;line-height:1.5;">Lång erfarenhet av NIPT-analys och fosterdiagnostik.</p>
      </div>
      <div>
        <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);">Över <?php echo (int) niptonline_n_total(); ?> provtagningsställen</h3>
        <p style="margin-top:8px;font-size:13px;line-height:1.5;">I över <?php echo (int) niptonline_n_orter(); ?> orter i hela Sverige — provtagning och frakt ingår i priset.</p>
      </div>
    </div>
  </section>

  <!-- LÄS MER -->
  <section style="padding:75px 0;background:var(--blush);">
    <div class="wrap">
      <div style="max-width:640px;margin-bottom:32px;">
        <div class="eyebrow reveal" style="margin-bottom:16px;">Läs mer</div>
        <h2 class="heading-lg reveal" style="font-size:30px;line-height:1.2;">Fördjupa dig i NIPT</h2>
      </div>
      <div class="reveal usp-grid" style="display:grid;grid-template-columns:repeat(4,1fr);gap:16px;">
        <a href="<?php echo esc_url( home_url( '/nipt-eller-kub/' ) ); ?>" class="card-lift" style="display:block;background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;text-decoration:none;">
          <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);margin:0;">NIPT eller KUB?</h3>
          <p style="margin-top:8px;font-size:13px;line-height:1.5;color:var(--body-text);">Skillnaden i träffsäkerhet och tidpunkt.</p>
        </a>
        <a href="<?php echo esc_url( home_url( '/privat-nipt/' ) ); ?>" class="card-lift" style="display:block;background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;text-decoration:none;">
          <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);margin:0;">Privat NIPT</h3>
          <p style="margin-top:8px;font-size:13px;line-height:1.5;color:var(--body-text);">Utan remiss, från 4 290 kr.</p>
        </a>
        <a href="<?php echo esc_url( home_url( '/nipt-tvillingar/' ) ); ?>" class="card-lift" style="display:block;background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;text-decoration:none;">
          <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);margin:0;">NIPT vid tvillingar</h3>
          <p style="margin-top:8px;font-size:13px;line-height:1.5;color:var(--body-text);">Twins Basic och Twins Pro.</p>
        </a>
        <a href="<?php echo esc_url( home_url( '/nipt-begransningar/' ) ); ?>" class="card-lift" style="display:block;background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;text-decoration:none;">
          <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);margin:0;">NIPT:s begränsningar</h3>
          <p style="margin-top:8px;font-size:13px;line-height:1.5;color:var(--body-text);">Vad testet inte kan upptäcka.</p>
        </a>
        <a href="<?php echo esc_url( home_url( '/nipt-vecka-10/' ) ); ?>" class="card-lift" style="display:block;background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;text-decoration:none;">
          <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);margin:0;">Från vilken vecka?</h3>
          <p style="margin-top:8px;font-size:13px;line-height:1.5;color:var(--body-text);">Tidigast möjliga tidpunkt.</p>
        </a>
        <a href="<?php echo esc_url( home_url( '/nipt-tillforlitlighet/' ) ); ?>" class="card-lift" style="display:block;background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;text-decoration:none;">
          <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);margin:0;">Hur tillförlitligt är NIPT?</h3>
          <p style="margin-top:8px;font-size:13px;line-height:1.5;color:var(--body-text);">Träffsäkerhet förklarad.</p>
        </a>
        <a href="<?php echo esc_url( home_url( '/nipt-barnets-kon/' ) ); ?>" class="card-lift" style="display:block;background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;text-decoration:none;">
          <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);margin:0;">Kan NIPT visa barnets kön?</h3>
          <p style="margin-top:8px;font-size:13px;line-height:1.5;color:var(--body-text);">Kostnadsfritt tillval i alla paket.</p>
        </a>
        <a href="<?php echo esc_url( home_url( '/vanliga-fragor/' ) ); ?>" class="card-lift" style="display:block;background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;text-decoration:none;">
          <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);margin:0;">Vanliga frågor</h3>
          <p style="margin-top:8px;font-size:13px;line-height:1.5;color:var(--body-text);">Alla frågor och svar samlade.</p>
        </a>
      </div>
    </div>
  </section>

  <!-- CTA -->
  <section style="background:var(--rose-deep);padding:90px 0;">
    <div class="wrap bottom-grid reveal" style="display:grid;grid-template-columns:1.1fr 0.9fr;gap:56px;align-items:center;">
      <div>
        <div class="eyebrow" style="color:var(--rose-pale);margin-bottom:18px;">Redo att ta reda på mer?</div>
        <h2 class="heading-lg" style="font-size:32px;line-height:1.2;color:var(--white);">Beställ NIPT idag</h2>
        <p style="margin-top:18px;font-size:16px;line-height:1.6;color:rgba(255,255,255,0.82);max-width:440px;">Tryggt, enkelt och tillförlitligt — med svar inom 6–10 arbetsdagar i din krypterade patientportal.</p>
        <a href="<?php echo esc_url( home_url( '/' ) ); ?>#priser" class="pill-btn pill-white" style="margin-top:30px;">Se provpaket &amp; pris</a>
      </div>
      <div style="position:relative;width:280px;height:280px;margin-left:auto;border-radius:50%;overflow:hidden;">
        <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/break-gravid.jpg" alt="Gravid kvinna" style="width:100%;height:100%;object-fit:cover;object-position:85% 30%;display:block;">
      </div>
    </div>
  </section>
<?php get_footer(); ?>

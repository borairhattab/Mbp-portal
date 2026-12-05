<?php get_header(); ?>

<!-- HERO -->
  <section style="padding:40px 0 34px;text-align:center;">
    <div class="wrap" style="max-width:720px;margin:0 auto;">
      <div class="eyebrow hero-anim-1" style="justify-content:center;display:flex;margin-bottom:20px;">Laboratorium &amp; kvalitet</div>
      <h1 class="display-h hero-anim-2" style="font-size:42px;line-height:1.16;letter-spacing:-0.01em;">
        Var analyseras ditt prov?
      </h1>
      <p class="hero-anim-3" style="margin-top:20px;font-size:17px;line-height:1.6;">
        Ditt prov analyseras i Göteborg, på ett laboratorium ackrediterat av Swedac enligt ISO 15189.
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
      <div class="eyebrow reveal" style="margin-bottom:16px;">Vad ackrediteringen innebär</div>
      <h2 class="heading-lg reveal" style="font-size:30px;line-height:1.22;margin-bottom:20px;">Granskat av en oberoende myndighet</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Swedac är Sveriges nationella ackrediteringsorgan. Att ett laboratorium är ackrediterat enligt <strong>ISO 15189</strong> — standarden för medicinska laboratorier — betyder att verksamheten granskas löpande av Swedac, att varje analys är spårbar från provrör till svar, och att kompetenskrav, utrustning och metoder är dokumenterade och kontrollerade.</p>
        <p>Ackrediteringen är alltså inte något laboratoriet utfärdar åt sig självt. Den är ett myndighetsbeslut som omprövas, och som kan återkallas om kraven inte uppfylls.</p>
        <p>Analysen utförs av vår samarbetspartner <strong>Life Genomics</strong> i Göteborg, som utfört tiotusentals NIPT sedan 2014 och är Sveriges enda privatägda ackrediterade NIPT-laboratorium.</p>
      </div>
    </div>
  </section>

  <!-- PROVETS VÄG -->
  <section style="padding:70px 0;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:16px;">Provets väg</div>
      <h2 class="heading-lg reveal" style="font-size:30px;line-height:1.22;margin-bottom:28px;">Från provtagningsstället till ditt svar</h2>

      <div style="display:flex;flex-direction:column;">
        <div class="reveal" style="padding:20px 0;border-top:1px solid var(--mist);">
          <h3 class="h-benefit" style="font-size:16px;">1. Provtagningen</h3>
          <p style="margin-top:8px;font-size:14.5px;line-height:1.6;color:var(--body-text);">Blodprovet tas på ett av över <?php echo (int) niptonline_n_total(); ?> provtagningsställen. Allt som behövs finns i provkitet du fått hem, inklusive märkning och förbetald returfrakt.</p>
        </div>
        <div class="reveal" style="padding:20px 0;border-top:1px solid var(--mist);">
          <h3 class="h-benefit" style="font-size:16px;">2. Transporten</h3>
          <p style="margin-top:8px;font-size:14.5px;line-height:1.6;color:var(--body-text);">Provet skickas direkt till laboratoriet i Göteborg med den förbetalda fraktsedeln. Ingen extra kostnad tillkommer.</p>
        </div>
        <div class="reveal" style="padding:20px 0;border-top:1px solid var(--mist);">
          <h3 class="h-benefit" style="font-size:16px;">3. Samtycket</h3>
          <p style="margin-top:8px;font-size:14.5px;line-height:1.6;color:var(--body-text);">Innan analysen påbörjas signerar du laboratoriets eget samtyckesformulär, som mejlas till dig separat. Analysen startar inte förrän det är signerat.</p>
        </div>
        <div class="reveal" style="padding:20px 0;border-top:1px solid var(--mist);">
          <h3 class="h-benefit" style="font-size:16px;">4. Analysen</h3>
          <p style="margin-top:8px;font-size:14.5px;line-height:1.6;color:var(--body-text);">Fritt fetalt DNA i blodet analyseras med sekvensering. Kvalitetskontroller mäter bland annat fetal fraktion, för att säkerställa att det finns tillräckligt med foster-DNA för ett tillförlitligt resultat.</p>
        </div>
        <div class="reveal" style="padding:20px 0;border-top:1px solid var(--mist);border-bottom:1px solid var(--mist);">
          <h3 class="h-benefit" style="font-size:16px;">5. Svaret</h3>
          <p style="margin-top:8px;font-size:14.5px;line-height:1.6;color:var(--body-text);">Resultatet levereras i din krypterade patientportal inom 6–10 arbetsdagar. Vid förhöjd sannolikhet bokar din läkare in ett digitalt möte för att gå igenom svaret och nästa steg.</p>
        </div>
      </div>
    </div>
  </section>

  <!-- SCREENING, INTE DIAGNOS -->
  <section style="padding:0 0 76px;">
    <div class="wrap" style="max-width:760px;">
      <div class="reveal" style="background:var(--white);border:1px solid var(--mist);border-left:3px solid var(--rose);border-radius:var(--r-card-sm);padding:26px 28px;">
        <h3 style="font-family:var(--font-serif);font-size:19px;line-height:1.3;color:var(--ink);margin:0 0 10px;">NIPT är ett screeningtest — inte en diagnos</h3>
        <p style="font-size:14.5px;line-height:1.65;margin:0 0 12px;">Ett ackrediterat laboratorium höjer tillförlitligheten i analysen, men ändrar inte vad ett screeningtest är. NIPT bedömer sannolikheten för vissa kromosomavvikelser. Ett avvikande resultat behöver alltid bekräftas med ett diagnostiskt prov — moderkaksprov eller fostervattenprov — innan några slutsatser dras.</p>
        <p style="font-size:14.5px;line-height:1.65;margin:0;">Testet ersätter inte ultraljudsundersökningar och kan inte upptäcka alla genetiska tillstånd eller missbildningar.</p>
      </div>
    </div>
  </section>

  <!-- CTA -->
  <section style="background:var(--rose-deep);padding:88px 0;">
    <div class="wrap" style="text-align:center;max-width:600px;margin:0 auto;">
      <div class="eyebrow" style="color:var(--rose-pale);margin-bottom:18px;justify-content:center;display:flex;">Redo?</div>
      <h2 class="heading-lg" style="font-size:32px;line-height:1.2;color:var(--white);">Beställ NIPT idag</h2>
      <p style="margin-top:18px;font-size:16px;line-height:1.6;color:rgba(255,255,255,0.82);">Vi skickar provkitet inom 24 timmar. Svar i din patientportal inom 6–10 arbetsdagar.</p>
      <a href="<?php echo esc_url( home_url( '/nipt-pris/' ) ); ?>" class="pill-btn pill-white" style="margin-top:30px;">Se provpaket &amp; pris</a>
    </div>
  </section>
<?php get_footer(); ?>

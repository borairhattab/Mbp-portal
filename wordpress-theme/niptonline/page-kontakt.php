<?php get_header(); ?>

  <section style="padding:40px 0 30px;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow hero-anim-1" style="margin-bottom:18px;">Kontakt</div>
      <h1 class="display-h hero-anim-2" style="font-size:40px;line-height:1.16;letter-spacing:-0.01em;">
        Vi finns här för dig
      </h1>
      <p class="hero-anim-3" style="margin-top:20px;font-size:17px;line-height:1.65;">
        Vi är en digital vårdgivare, så all kontakt sker via e-post och patientportalen. Det gör att du alltid når rätt person, och att allt som rör din undersökning stannar i en säker kanal.
      </p>
    </div>
  </section>

  <section style="padding:20px 0 60px;">
    <div class="wrap" style="max-width:860px;">
      <div class="reveal nipt-kontakt-grid">

        <div class="nipt-kontakt-card">
          <div class="eyebrow" style="margin-bottom:10px;">Har du redan beställt?</div>
          <h2>Skriv till din läkare i patientportalen</h2>
          <p>När du beställt NIPT tilldelas du en egen ansvarig läkare. Frågor om din undersökning, ditt provsvar eller din beställning ställer du direkt till hen via meddelande i patientportalen — det är snabbast och säkrast, eftersom läkaren ser hela ditt ärende.</p>
          <p>Länken till portalen kom i mejlet när ditt provkit skickades. Har du tappat bort den kan du få den skickad på nytt.</p>
          <p style="margin-top:16px;"><a href="<?php echo esc_url( home_url( '/patientportalen/' ) ); ?>" class="pill-btn pill-rose pill-sm">Till patientportalen</a></p>
        </div>

        <div class="nipt-kontakt-card">
          <div class="eyebrow" style="margin-bottom:10px;">Allmänna frågor</div>
          <h2>Mejla kundtjänst</h2>
          <p>Funderar du på om NIPT passar dig, vilket paket du ska välja eller hur beställningen går till? Mejla oss så svarar vi inom 24 timmar — alla dagar, året runt.</p>
          <p style="margin-top:16px;"><a href="mailto:info@niptonline.se" class="pill-btn pill-rose pill-sm">info@niptonline.se</a></p>
          <p style="margin-top:14px;font-size:13.5px;color:var(--body-text);">Många frågor är redan besvarade i <a href="<?php echo esc_url( home_url( '/vanliga-fragor/' ) ); ?>" style="color:var(--rose-deep);font-weight:600;">Vanliga frågor</a> — där finns svar på det mesta om testet, priset och hur det går till.</p>
        </div>

      </div>

      <div class="reveal" style="margin-top:14px;padding:18px 20px;background:var(--blush);border-radius:var(--r-card-sm);">
        <p style="font-size:13.5px;line-height:1.65;margin:0;"><strong>Vid akuta medicinska besvär</strong> ska du inte mejla oss — kontakta din barnmorskemottagning, 1177 Vårdguiden eller vid nödsituation 112.</p>
      </div>
    </div>
  </section>

  <section style="padding:0 0 76px;">
    <div class="wrap" style="max-width:860px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Om verksamheten</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:22px;">Vem står bakom niptonline.se</h2>
      <div class="reveal nipt-lab-facts" style="max-width:520px;">
        <dl>
          <dt>Vårdgivare</dt><dd>Galenius Health AB</dd>
          <dt>Organisationsnummer</dt><dd>559522-9054</dd>
          <dt>Tillsyn</dt><dd>Registrerad vårdgivare hos Inspektionen för vård och omsorg (IVO)</dd>
          <dt>E-post</dt><dd><a href="mailto:info@niptonline.se" style="color:var(--rose-deep);">info@niptonline.se</a></dd>
          <dt>Dataskyddsombud</dt><dd><a href="mailto:dpo@minablodprover.se" style="color:var(--rose-deep);">dpo@minablodprover.se</a></dd>
          <dt>Analys utförs av</dt><dd>Life Genomics, Göteborg — ackrediterat av Swedac enligt ISO 15189</dd>
        </dl>
      </div>
      <p class="reveal" style="font-size:13.5px;line-height:1.7;color:var(--body-text);margin-top:20px;max-width:640px;">
        Se även våra <a href="<?php echo esc_url( home_url( '/kopvillkor/' ) ); ?>" style="color:var(--rose-deep);font-weight:600;">köpvillkor</a> och vår <a href="<?php echo esc_url( home_url( '/integritetspolicy/' ) ); ?>" style="color:var(--rose-deep);font-weight:600;">integritetspolicy</a>.
      </p>
    </div>
  </section>

  <section style="background:var(--rose-deep);padding:84px 0;">
    <div class="wrap" style="text-align:center;max-width:600px;margin:0 auto;">
      <div class="eyebrow" style="color:var(--rose-pale);margin-bottom:18px;justify-content:center;display:flex;">Redo?</div>
      <h2 class="heading-lg" style="font-size:31px;line-height:1.2;color:var(--white);">Beställ NIPT idag</h2>
      <p style="margin-top:18px;font-size:16px;line-height:1.6;color:rgba(255,255,255,0.82);">Vi skickar provkitet inom 24 timmar. Svar i din patientportal inom 6–10 arbetsdagar.</p>
      <a href="<?php echo esc_url( home_url( '/nipt-pris/' ) ); ?>" class="pill-btn pill-white" style="margin-top:28px;">Se provpaket &amp; pris</a>
    </div>
  </section>
<?php get_footer(); ?>

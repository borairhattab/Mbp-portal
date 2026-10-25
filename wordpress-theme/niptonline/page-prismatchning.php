<?php get_header(); ?>

<!-- HERO -->
  <section style="padding:40px 0 34px;text-align:center;">
    <div class="wrap" style="max-width:700px;margin:0 auto;">
      <div class="eyebrow hero-anim-1" style="justify-content:center;display:flex;margin-bottom:20px;">Prismatchning</div>
      <h1 class="display-h hero-anim-2" style="font-size:42px;line-height:1.16;letter-spacing:-0.01em;">
        Vi matchar priset på ett likvärdigt NIPT
      </h1>
      <p class="hero-anim-3" style="margin-top:20px;font-size:17px;line-height:1.6;">
        Hittar du samma NIPT till ett lägre totalpris matchar vi det. Här är exakt vad som räknas som likvärdigt, och hur du gör.
      </p>
    </div>
  </section>

  <!-- VILLKOREN -->
  <section style="padding:0 0 56px;">
    <div class="wrap" style="max-width:820px;"><div class="reveal"><?php niptonline_pricematch_box( true ); ?></div></div>
  </section>

  <!-- VARFÖR TOTALPRIS -->
  <section style="padding:64px 0;background:var(--blush);">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:16px;">Därför jämför vi på totalpris</div>
      <h2 class="heading-lg reveal" style="font-size:30px;line-height:1.22;margin-bottom:20px;">Det annonserade priset är inte alltid hela priset</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Det förekommer att provtagningsavgift eller frakt läggs på senare i beställningen, efter att priset först visats utan dem. Ett test som ser billigare ut i annonsen kan därför kosta mer när allt är betalt.</p>
        <p>Därför jämför vi på totalpris. Tillkommer avgifter senare i beställningen hos den du jämför med, räknas de in.</p>
      </div>
      <div class="reveal" style="margin-top:28px;"><?php niptonline_included_block(); ?></div>
    </div>
  </section>

  <!-- SÅ GÖR DU -->
  <section style="padding:70px 0;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:16px;">Så gör du</div>
      <h2 class="heading-lg reveal" style="font-size:30px;line-height:1.22;margin-bottom:28px;">Tre steg</h2>
      <div style="display:flex;flex-direction:column;">
        <div class="reveal" style="padding:20px 0;border-top:1px solid var(--mist);">
          <h3 class="h-benefit" style="font-size:16px;">1. Mejla oss inom 30 dagar</h3>
          <p style="margin-top:8px;font-size:14.5px;line-height:1.6;color:var(--body-text);">Skicka en länk eller skärmbild till <a href="mailto:info@niptonline.se" style="color:var(--rose-deep);font-weight:600;">info@niptonline.se</a>. Anspråket ska göras inom 30 dagar från din beställning.</p>
        </div>
        <div class="reveal" style="padding:20px 0;border-top:1px solid var(--mist);">
          <h3 class="h-benefit" style="font-size:16px;">2. Vi kontrollerar villkoren</h3>
          <p style="margin-top:8px;font-size:14.5px;line-height:1.6;color:var(--body-text);">Vi stämmer av testet mot de sex kriterierna ovan och hör av oss med besked.</p>
        </div>
        <div class="reveal" style="padding:20px 0;border-top:1px solid var(--mist);border-bottom:1px solid var(--mist);">
          <h3 class="h-benefit" style="font-size:16px;">3. Mellanskillnaden betalas tillbaka</h3>
          <p style="margin-top:8px;font-size:14.5px;line-height:1.6;color:var(--body-text);">Återbetalningen går till samma betalmetod som du använde vid köpet, så snart ärendet är verifierat.</p>
        </div>
      </div>
    </div>
  </section>

  <!-- DEN ANDRA GARANTIN -->
  <section style="padding:0 0 76px;">
    <div class="wrap" style="max-width:760px;">
      <div class="reveal" style="background:var(--white);border:1px solid var(--mist);border-left:3px solid var(--rose);border-radius:var(--r-card-sm);padding:26px 28px;">
        <h3 style="font-family:var(--font-serif);font-size:19px;line-height:1.3;color:var(--ink);margin:0 0 10px;">Om analysen inte lyckas</h3>
        <p style="font-size:14.5px;line-height:1.65;margin:0 0 12px;">Kan ditt prov inte analyseras — till exempel på grund av för låg fetal fraktion — erbjuds du ett nytt prov utan extra kostnad. Är även det nya provet inkonklusivt har du rätt till återbetalning motsvarande 100 procent av inköpspriset.</p>
        <p style="font-size:14.5px;line-height:1.65;margin:0;">Du har dessutom full ångerrätt i 14 dagar så länge förseglingen på provkitet är obruten. Villkoren i sin helhet finns i våra <a href="<?php echo esc_url( home_url( '/kopvillkor/' ) ); ?>" style="color:var(--rose-deep);font-weight:600;">köpvillkor</a>.</p>
      </div>
      <p class="reveal" style="margin-top:18px;font-size:14.5px;"><a href="<?php echo esc_url( home_url( '/jamforelse/' ) ); ?>" class="text-link">Se hur NIPT-tester skiljer sig åt <svg width="13" height="13" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></a></p>
    </div>
  </section>

  <!-- CTA -->
  <section style="background:var(--rose-deep);padding:88px 0;">
    <div class="wrap" style="text-align:center;max-width:600px;margin:0 auto;">
      <div class="eyebrow" style="color:var(--rose-pale);margin-bottom:18px;justify-content:center;display:flex;">Redo?</div>
      <h2 class="heading-lg" style="font-size:32px;line-height:1.2;color:var(--white);">Beställ NIPT idag</h2>
      <p style="margin-top:18px;font-size:16px;line-height:1.6;color:rgba(255,255,255,0.82);">Allt ingår i priset — provtagning, frakt, analys och läkarsvar.</p>
      <a href="<?php echo esc_url( home_url( '/nipt-pris/' ) ); ?>" class="pill-btn pill-white" style="margin-top:30px;">Se provpaket &amp; pris</a>
    </div>
  </section>
<?php get_footer(); ?>

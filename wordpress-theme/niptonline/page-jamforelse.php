<?php get_header(); ?>

<!-- HERO -->
  <section style="padding:40px 0 34px;text-align:center;">
    <div class="wrap" style="max-width:720px;margin:0 auto;">
      <div class="eyebrow hero-anim-1" style="justify-content:center;display:flex;margin-bottom:20px;">Så skiljer sig NIPT-testerna åt</div>
      <h1 class="display-h hero-anim-2" style="font-size:42px;line-height:1.16;letter-spacing:-0.01em;">
        Vi tål att jämföras
      </h1>
      <p class="hero-anim-3" style="margin-top:20px;font-size:17px;line-height:1.6;">
        Priset är bara en del av bilden. Här är de faktorer som faktiskt skiljer NIPT-tester åt — analysomfattning, labbackreditering, vårdgivare och vad priset innehåller — så att du kan jämföra på riktigt.
      </p>
    </div>
  </section>

  <!-- METODNOT -->
  <section style="padding:0 0 40px;">
    <div class="wrap" style="max-width:820px;">
      <div class="reveal" style="background:var(--white);border:1px solid var(--mist);border-left:3px solid var(--rose);border-radius:var(--r-card-sm);padding:24px 26px;">
        <h3 style="font-family:var(--font-serif);font-size:18px;line-height:1.3;color:var(--ink);margin:0 0 10px;">Så har vi jämfört</h3>
        <p style="font-size:14.5px;line-height:1.65;margin:0;">Vi använder samma sex kriterier som styr vår egen <a href="<?php echo esc_url( home_url( '/prismatchning/' ) ); ?>" style="color:var(--rose-deep);font-weight:600;">prismatchning</a>: analysomfattning, labbackreditering, provtagningsform, läkarsvar med uppföljning, svensk vårdgivare registrerad hos IVO, och vad som faktiskt ingår i priset. Alla uppgifter om andra aktörer kommer från deras egna webbplatser och är daterade nedan — hittar du en avvikelse, hör gärna av dig.</p>
      </div>
    </div>
  </section>

  <!-- TABELL -->
  <section style="padding:0 0 70px;">
    <div class="wrap" style="max-width:980px;">
      <div class="reveal"><?php niptonline_comparison_table(); ?></div>
    </div>
  </section>

  <!-- VAD BETYDER DET -->
  <section style="padding:64px 0;background:var(--blush);">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:16px;">Vad betyder det här för dig</div>
      <h2 class="heading-lg reveal" style="font-size:30px;line-height:1.22;margin-bottom:20px;">Ett svenskt, ackrediterat test utan dolda avgifter</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Niptonline.se analyserar hos ett Swedac-ackrediterat laboratorium i Sverige, med en analysomfattning bland de mest omfattande på marknaden, genom en svensk vårdgivare registrerad hos IVO, med läkarsvar och uppföljning vid förhöjd sannolikhet.</p>
        <p>Allt ingår i det pris du ser — provtagning, frakt, returfrakt, analys och läkarsvar. Inga avgifter tillkommer senare i beställningen.</p>
      </div>
      <div class="reveal" style="margin-top:28px;"><?php niptonline_included_block(); ?></div>
    </div>
  </section>

  <!-- CTA -->
  <section style="padding:0 0 12px;">
    <div class="wrap">
      <div class="reveal nipt-pm" style="margin:70px auto 0;max-width:760px;">
        <h3>Hittar du ett likvärdigt test billigare?</h3>
        <p>Vi matchar priset på ett NIPT som uppfyller samma krav som vårt.</p>
        <p><a href="<?php echo esc_url( home_url( '/prismatchning/' ) ); ?>" class="text-link">Så fungerar prismatchningen <svg width="13" height="13" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></a></p>
      </div>
    </div>
  </section>

  <section style="background:var(--rose-deep);padding:88px 0;margin-top:70px;">
    <div class="wrap" style="text-align:center;max-width:600px;margin:0 auto;">
      <div class="eyebrow" style="color:var(--rose-pale);margin-bottom:18px;justify-content:center;display:flex;">Redo?</div>
      <h2 class="heading-lg" style="font-size:32px;line-height:1.2;color:var(--white);">Beställ NIPT idag</h2>
      <p style="margin-top:18px;font-size:16px;line-height:1.6;color:rgba(255,255,255,0.82);">Allt ingår i priset — provtagning, frakt, analys och läkarsvar.</p>
      <a href="<?php echo esc_url( home_url( '/nipt-pris/' ) ); ?>" class="pill-btn pill-white" style="margin-top:30px;">Se provpaket &amp; pris</a>
    </div>
  </section>
<?php get_footer(); ?>

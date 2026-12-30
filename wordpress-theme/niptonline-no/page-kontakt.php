<?php get_header(); ?>

  <section style="padding:40px 0 30px;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow hero-anim-1" style="margin-bottom:18px;">Kontakt</div>
      <h1 class="display-h hero-anim-2" style="font-size:40px;line-height:1.16;letter-spacing:-0.01em;">
        Vi er her for deg
      </h1>
      <p class="hero-anim-3" style="margin-top:20px;font-size:17px;line-height:1.65;">
        Vi er en digital helsetjenesteyter, så all kontakt skjer via e-post og pasientportalen. Slik når du alltid riktig person, og alt som gjelder undersøkelsen din blir værende i en sikker kanal.
      </p>
    </div>
  </section>

  <section style="padding:20px 0 60px;">
    <div class="wrap" style="max-width:860px;">
      <div class="reveal nipt-kontakt-grid">

        <div class="nipt-kontakt-card">
          <div class="eyebrow" style="margin-bottom:10px;">Har du allerede bestilt?</div>
          <h2>Skriv til legen din i pasientportalen</h2>
          <p>Når du har bestilt NIPT, får du en lege hos oss som følger deg. Spørsmål om undersøkelsen, prøvesvaret eller bestillingen stiller du direkte til legen med en melding i pasientportalen – det er raskest og sikrest, siden legen ser hele saken din.</p>
          <p>Lenken til portalen får du i ordrebekreftelsen på e-post. Har du mistet den, kan vi sende den på nytt.</p>
          <p style="margin-top:16px;"><a href="<?php echo esc_url( home_url( '/patientportalen/' ) ); ?>" class="pill-btn pill-rose pill-sm">Til pasientportalen</a></p>
        </div>

        <div class="nipt-kontakt-card">
          <div class="eyebrow" style="margin-bottom:10px;">Generelle spørsmål</div>
          <h2>Send e-post til kundeservice</h2>
          <p>Lurer du på om NIPT passer for deg, hvilken pakke du skal velge eller hvordan bestillingen foregår? Send oss en e-post, så svarer vi innen 24 timer – alle dager, hele året.</p>
          <p style="margin-top:16px;"><a href="mailto:info@niptonline.se" class="pill-btn pill-rose pill-sm">info@niptonline.se</a></p>
          <p style="margin-top:14px;font-size:13.5px;color:var(--body-text);">Mange spørsmål er allerede besvart i <a href="<?php echo esc_url( home_url( '/vanliga-fragor/' ) ); ?>" style="color:var(--rose-deep);font-weight:600;">Vanlige spørsmål</a> – der finner du svar på det meste om testen, prisen og hvordan det foregår.</p>
        </div>

      </div>

      <div class="reveal" style="margin-top:14px;padding:18px 20px;background:var(--blush);border-radius:var(--r-card-sm);">
        <p style="font-size:13.5px;line-height:1.65;margin:0;"><strong>Ved akutte medisinske plager</strong> skal du ikke sende oss e-post – kontakt jordmor eller fastlegen din, eller legevakten på 116 117. Ring 113 i en nødsituasjon.</p>
      </div>
    </div>
  </section>

  <section style="padding:0 0 76px;">
    <div class="wrap" style="max-width:860px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Om virksomheten</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:22px;">Hvem står bak Nipt Online</h2>
      <div class="reveal nipt-lab-facts" style="max-width:520px;">
        <dl>
          <dt>Helsetjenesteyter</dt><dd>Galenius Health AB</dd>
          <dt>Organisasjonsnummer</dt><dd>559522-9054</dd>
          <dt>Tilsyn</dt><dd>Registrert helsetjenesteyter hos Inspektionen för vård och omsorg (IVO) i Sverige</dd>
          <dt>E-post</dt><dd><a href="mailto:info@niptonline.se" style="color:var(--rose-deep);">info@niptonline.se</a></dd>
          <dt>Personvernombud</dt><dd><a href="mailto:dpo@niptonline.se" style="color:var(--rose-deep);">dpo@niptonline.se</a></dd>
          <dt>Analysen utføres av</dt><dd>Life Genomics, Göteborg – akkreditert av Swedac etter ISO 15189</dd>
        </dl>
      </div>
      <p class="reveal" style="font-size:13.5px;line-height:1.7;color:var(--body-text);margin-top:20px;max-width:640px;">
        Se også <a href="<?php echo esc_url( home_url( '/kopvillkor/' ) ); ?>" style="color:var(--rose-deep);font-weight:600;">vilkårene</a> og <a href="<?php echo esc_url( home_url( '/integritetspolicy/' ) ); ?>" style="color:var(--rose-deep);font-weight:600;">personvernerklæringen</a> vår.
      </p>
    </div>
  </section>

  <section style="background:var(--rose-deep);padding:84px 0;">
    <div class="wrap" style="text-align:center;max-width:600px;margin:0 auto;">
      <div class="eyebrow" style="color:var(--rose-pale);margin-bottom:18px;justify-content:center;display:flex;">Klar?</div>
      <h2 class="heading-lg" style="font-size:31px;line-height:1.2;color:var(--white);">Bestill NIPT i dag</h2>
      <p style="margin-top:18px;font-size:16px;line-height:1.6;color:rgba(255,255,255,0.82);">Svar i pasientportalen din innen 6–10 virkedager.</p>
      <a href="<?php echo esc_url( home_url( '/nipt-pris/' ) ); ?>" class="pill-btn pill-white" style="margin-top:28px;">Se prøvepakker og priser</a>
    </div>
  </section>
<?php get_footer(); ?>

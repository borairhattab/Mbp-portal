<?php get_header(); ?>

<!-- HERO -->
  <section style="padding:40px 0 20px;text-align:center;">
    <div class="wrap" style="max-width:620px;margin:0 auto;">
      <div class="eyebrow hero-anim-1" style="justify-content:center;display:flex;margin-bottom:20px;">Pasientportalen</div>
      <h1 class="display-h hero-anim-2" style="font-size:40px;line-height:1.15;letter-spacing:-0.01em;">
        Finn tilbake til NIPT-undersøkelsen din
      </h1>
      <p class="hero-anim-3" style="margin-top:20px;font-size:16px;line-height:1.65;">
        <?php /* NO-SJEKK: Strömstad-flödet lämnar kitet på kliniken, inte med post. Stämmer meningen då? */ ?>Den personlige lenken din til pasientportalen ble sendt i e-posten da testsettet ditt ble sendt. Har du mistet den e-posten, kan vi sende lenken på nytt.
      </p>
    </div>
  </section>

  <!-- FORMULÄR -->
  <section style="padding:24px 0 80px;">
    <div class="wrap" style="max-width:520px;margin:0 auto;">
      <div class="pp-card reveal">
        <form id="pp-form" novalidate>
          <label class="pp-label" for="pp-email">Skriv e-postadressen du brukte da du bestilte</label>
          <input class="pp-input" type="email" id="pp-email" name="email" autocomplete="email" inputmode="email" placeholder="navn@eksempel.no" required>
          <p class="pp-error" id="pp-error" hidden>Sjekk at e-postadressen er skrevet riktig.</p>
          <button type="submit" class="pill-btn pill-rose pp-submit" id="pp-submit">Send meg lenken</button>
        </form>

        <div class="pp-done" id="pp-done" hidden>
          <span class="pp-check" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none"><path d="M5 12.5L10 17.5L19 7.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
          </span>
          <p class="pp-done-h">Takk!</p>
          <p class="pp-done-b">Hvis det finnes en bestilling knyttet til adressen, har vi sendt lenken dit. Sjekk gjerne søppelposten hvis e-posten lar vente på seg.</p>
        </div>

        <p class="pp-note">Av sikkerhetsgrunner sendes lenken alltid til e-postadressen som ble brukt ved bestillingen — aldri til en annen adresse.</p>
      </div>

      <p class="reveal" style="margin-top:28px;font-size:14px;line-height:1.65;color:var(--body-text);text-align:center;">
        Har du ikke bestilt NIPT ennå? <a href="<?php echo esc_url( home_url( '/#priser' ) ); ?>" style="color:var(--rose-deep);text-decoration:underline;font-weight:600;">Se pakker og priser</a>.<br>
        Andre spørsmål? Send e-post til <a href="mailto:info@niptonline.se" style="color:var(--rose-deep);text-decoration:underline;font-weight:600;">info@niptonline.se</a>.
      </p>
    </div>
  </section>

<script>
(function () {
  var form   = document.getElementById('pp-form');
  var email  = document.getElementById('pp-email');
  var err    = document.getElementById('pp-error');
  var done   = document.getElementById('pp-done');
  var submit = document.getElementById('pp-submit');
  if (!form) return;

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var value = (email.value || '').trim();
    if (!value || value.indexOf('@') < 1 || value.indexOf('.') < 0) {
      err.hidden = false;
      email.focus();
      return;
    }
    err.hidden = true;
    submit.disabled = true;
    submit.textContent = 'Sender…';

    fetch('/wp-json/niptco/v1/nipt/niptonline/resend-process-link', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email: value })
    }).catch(function () { /* svaret är ändå neutralt */ })
      .then(function () {
        form.hidden = true;
        done.hidden = false;
      });
  });
})();
</script>

<?php get_footer(); ?>

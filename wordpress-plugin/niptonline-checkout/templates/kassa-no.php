<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<?php /* Norsk kasse for niptonline.no (etappe 3). Samme ider og klasser som kassa.php, så checkout-no.js ligner den svenske.
        Tekstene er skrevet av Claude og skal språkgranskes av en norskspråklig før lansering. */ ?>
<?php /* Skjult norsk kasse på niptonline.se (/no/kassa/): klinikken er fast (Strömstad) och vi bestiller tiden. Ingen klinikkvalg. */
$niptco_fixed = function_exists( 'niptco_on_hidden_no_page' ) && niptco_on_hidden_no_page(); ?>
<div class="niptco niptco-no" id="niptco-kassa" lang="nb">

  <div class="niptco-head">
    <p class="niptco-eyebrow">Kasse</p>
    <h1>Fullfør bestillingen</h1>
    <p class="niptco-lede"><?php echo $niptco_fixed
      ? 'Vi bestiller time for deg hos klinikken i Strömstad i Sverige. Svaret får du digitalt i din personlige pasientportal.'
      : 'Du velger en klinikk i Sverige der du tar blodprøven. Svaret får du digitalt i din personlige pasientportal.'; ?></p>
  </div>

  <nav class="niptco-progress" aria-label="Fremdrift i kassen">
    <span class="step done"><span class="dot" aria-hidden="true">
      <svg viewBox="0 0 24 24" fill="none"><path d="M5 13l4 4L19 7" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </span>Pakke</span>
    <span class="bar"></span>
    <span class="step active"><span class="dot">2</span>Dine opplysninger</span>
    <span class="bar"></span>
    <span class="step"><span class="dot">3</span>Betaling</span>
  </nav>

  <form class="niptco-grid" id="niptco-form" novalidate>

    <div class="niptco-form-col">

      <!-- valgt pakke -->
      <section class="niptco-card niptco-pkg" aria-labelledby="niptco-pkg-h">
        <div class="niptco-card-body">
          <h2 id="niptco-pkg-h" class="niptco-sr">Valgt pakke</h2>
          <div class="niptco-pkg-top">
            <div>
              <div class="niptco-pkg-label">Valgt pakke</div>
              <div class="niptco-pkg-name" id="niptco-pkg-name">–</div>
            </div>
            <div class="niptco-pkg-price"><span id="niptco-pkg-price">–</span><small>engangskostnad</small></div>
          </div>
          <div class="niptco-chips" id="niptco-pkg-chips"></div>

          <div class="niptco-pkg-switch">
            <button type="button" class="niptco-switch-toggle" id="niptco-switch-toggle" aria-expanded="false" aria-controls="niptco-switch-options">
              Bytt pakke
              <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </button>
            <div class="niptco-switch-options" id="niptco-switch-options" role="group" aria-label="Velg pakke"></div>
            <button type="button" class="niptco-pkg-clear" id="niptco-pkg-clear">Fjern valget og begynn på nytt</button>
          </div>
        </div>
      </section>

      <!-- varsel: prøven må tas i Sverige (ägaren 2026-12-26) -->
      <div class="niptco-warn niptco-warn-big" role="note">
        <span class="niptco-warn-ico" aria-hidden="true"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3.2 2.6 19.5a1 1 0 0 0 .87 1.5h17.06a1 1 0 0 0 .87-1.5L12 3.2Z"/><path d="M12 9.5v4.6M12 17.2v.1"/></svg></span>
        <div>
          <strong>Viktig: Prøven må tas i Sverige</strong>
          <p>For å få utvidet NIPT må blodprøven tas hos en klinikk i Sverige. Vi samarbeider dessverre ikke med noen klinikk i Norge. Bruker du prøvesettet vårt til å ta prøven i Norge, kan vi etter gjeldende regelverk ikke tilby analyse utover trisomi 21, 18 og 13.</p>
        </div>
      </div>

      <!-- opplysninger -->
      <section class="niptco-card" aria-labelledby="niptco-det-h">
        <div class="niptco-card-body">
          <h2 id="niptco-det-h">Dine opplysninger</h2>
          <p class="niptco-hint">Hit sender vi ordrebekreftelsen, sammen med lenken til din personlige side der du følger undersøkelsen.</p>

          <div class="niptco-fields">
            <div class="niptco-row-2">
              <div class="niptco-field">
                <label for="niptco-fn">Fornavn</label>
                <input id="niptco-fn" name="first_name" type="text" autocomplete="given-name" required>
                <p class="niptco-msg" data-msg="first_name"></p>
              </div>
              <div class="niptco-field">
                <label for="niptco-en">Etternavn</label>
                <input id="niptco-en" name="last_name" type="text" autocomplete="family-name" required>
                <p class="niptco-msg" data-msg="last_name"></p>
              </div>
            </div>
            <div class="niptco-field">
              <label for="niptco-em">E-postadresse</label>
              <input id="niptco-em" name="email" type="email" autocomplete="email" required>
              <p class="niptco-msg" data-msg="email"></p>
            </div>
            <div class="niptco-field">
              <label for="niptco-tel">Mobilnummer</label>
              <input id="niptco-tel" name="phone" type="tel" autocomplete="tel" placeholder="+47 412 34 567" required>
              <p class="niptco-msg" data-msg="phone"></p>
            </div>
          </div>

          <div class="niptco-divider"></div>

          <h2 class="niptco-h2-sm">Fødselsnummer</h2>
          <p class="niptco-hint">Trengs for prøvesvaret og journalen din. 11 siffer. D-nummer fungerer også.</p>
          <div class="niptco-fields">
            <div class="niptco-row-2">
              <div class="niptco-field">
                <label for="niptco-pnr">Fødselsnummer</label>
                <input id="niptco-pnr" name="pnr" type="text" inputmode="numeric" placeholder="DDMMÅÅXXXXX" autocomplete="off" required>
                <p class="niptco-msg" data-msg="pnr"></p>
              </div>
              <div class="niptco-field">
                <label for="niptco-pnr2">Gjenta fødselsnummer</label>
                <input id="niptco-pnr2" name="pnr_repeat" type="text" inputmode="numeric" placeholder="DDMMÅÅXXXXX" autocomplete="off" required>
                <p class="niptco-msg" data-msg="pnr_repeat"></p>
              </div>
            </div>
            <p class="niptco-msg niptco-msg-soft" data-msg="pnr_soft"></p>
            <p class="niptco-sub">
              <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="2" stroke="currentColor" stroke-width="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3" stroke="currentColor" stroke-width="2"/></svg>
              Krypteres umiddelbart. Bare autorisert helsepersonell kan se det.
            </p>
          </div>

          <div class="niptco-divider"></div>

          <h2 class="niptco-h2-sm">Adresse</h2>
          <p class="niptco-hint"><?php echo $niptco_fixed ? 'Din adresse i Norge.' : 'Hit sender vi prøvesettet hvis du velger en annen klinikk enn den i Strömstad.'; ?></p>
          <div class="niptco-fields">
            <div class="niptco-field">
              <label for="niptco-addr">Gateadresse</label>
              <input id="niptco-addr" name="address_1" type="text" autocomplete="street-address" required>
              <p class="niptco-msg" data-msg="address_1"></p>
            </div>
            <div class="niptco-row-2">
              <div class="niptco-field">
                <label for="niptco-zip">Postnummer</label>
                <input id="niptco-zip" name="postcode" type="text" inputmode="numeric" maxlength="4" autocomplete="postal-code" required>
                <p class="niptco-msg" data-msg="postcode"></p>
              </div>
              <div class="niptco-field">
                <label for="niptco-city">Poststed</label>
                <input id="niptco-city" name="city" type="text" autocomplete="address-level2" required>
                <p class="niptco-msg" data-msg="city"></p>
              </div>
            </div>
            <div class="niptco-field">
              <label for="niptco-co">C/o eller oppgang <span class="niptco-optional">(valgfritt)</span></label>
              <input id="niptco-co" name="address_2" type="text" autocomplete="address-line2">
            </div>
          </div>

          <div class="niptco-divider"></div>

          <?php if ( $niptco_fixed ) : ?>
          <h2 class="niptco-h2-sm">Klinikk og time</h2>
          <div class="niptco-warn" role="note">
            <strong>Salong Inside Out i Strömstad (Sverige)</strong>
            <ul>
              <li>Adresse: Östra Klevgatan 7, 452 30 Strömstad.</li>
              <li>Vi bestiller time for deg og tar kontakt med tidspunkt. Du trenger ikke å bestille selv.</li>
              <li>Prøven tas på klinikken. Du får ikke prøvesett hjem.</li>
              <li>Ta med gyldig legitimasjon.</li>
              <li>Du må være minst i svangerskapsuke 10+0 når prøven tas.</li>
            </ul>
          </div>
          <?php endif; ?>
          <div id="niptco-clinic-section"<?php echo $niptco_fixed ? ' hidden' : ''; ?>>
          <!-- klinikkvalg -->
          <h2 class="niptco-h2-sm" id="niptco-clinic-h">Velg klinikk</h2>
          <p class="niptco-hint">Blodprøven tas hos en klinikk i Sverige. Vi har ikke prøvetaking i Norge.</p>

          <div class="niptco-warn" role="note">
            <strong>Viktig før du bestiller</strong>
            <ul>
              <li>Blodprøven må tas hos klinikken du velger her, i Sverige. Prøvesettet du får hjem er til bruk hos den klinikken.</li>
              <li>Ta med gyldig legitimasjon.</li>
              <li>Du må være minst i svangerskapsuke 10+0 når prøven tas.</li>
              <li>Mange klinikker tar imot uten timebestilling, men noen krever time. Husk å sjekke det før du reiser.</li>
            </ul>
          </div>

          <fieldset class="niptco-clinic" aria-labelledby="niptco-clinic-h">
            <label class="niptco-clinic-opt" id="niptco-opt-stromstad">
              <input type="radio" name="clinic_mode" value="stromstad">
              <span class="niptco-clinic-body">
                <span class="niptco-clinic-title">Klinikken i Strömstad <span class="niptco-dist" id="niptco-dist-stromstad"></span></span>
                <span class="niptco-clinic-sub">Prøven tas på klinikken, bare på mandager. Du trenger ikke prøvesett hjem.</span>
              </span>
            </label>
            <div class="niptco-clinic-detail" id="niptco-stromstad-card" hidden></div>

            <label class="niptco-clinic-opt" id="niptco-opt-other">
              <input type="radio" name="clinic_mode" value="other">
              <span class="niptco-clinic-body">
                <span class="niptco-clinic-title">Annen klinikk i Sverige</span>
                <span class="niptco-clinic-sub" id="niptco-other-sub">Vi sender prøvesettet hjem til deg. Du tar det med til klinikken du velger.</span>
              </span>
            </label>
            <div class="niptco-clinic-detail" id="niptco-other-card" hidden>
              <div class="niptco-field">
                <label for="niptco-ort">By</label>
                <select id="niptco-ort" name="clinic_ort_sel"><option value="">Velg by</option></select>
              </div>
              <div class="niptco-field">
                <label for="niptco-clinic-sel">Klinikk</label>
                <select id="niptco-clinic-sel" name="clinic_sel" disabled><option value="">Velg først by</option></select>
              </div>
              <div class="niptco-clinic-card" id="niptco-clinic-card" hidden></div>
              <p class="niptco-hint" id="niptco-dist-note" hidden>Avstandene er i luftlinje fra postnummeret ditt. Bruk «Veibeskrivelse» for faktisk kjørerute.</p>
            </div>
            <p class="niptco-msg" data-msg="clinic"></p>
          </fieldset>
          </div>

          <div class="niptco-bh" id="niptco-bh" hidden>
            <label class="niptco-consent" id="niptco-bh-consent">
              <input type="checkbox" id="niptco-bh-check" name="booking_help" value="1" checked>
              <span>Jeg vil ha hjelp med timebestilling hos valgt klinikk.</span>
            </label>
            <p class="niptco-hint" id="niptco-bh-hint">Noen klinikker har ikke enkel timebestilling på nett. Da bestiller vi timen for deg og tar kontakt.</p>
            <div class="niptco-field" id="niptco-bw-wrap" hidden>
              <label for="niptco-bw">Ønskede dager og tidspunkt <span class="niptco-optional">(valgfritt)</span></label>
              <textarea id="niptco-bw" name="booking_wishes" rows="2" maxlength="300" placeholder="For eksempel: mandag formiddag"></textarea>
            </div>
          </div>

          <div class="niptco-divider"></div>

          <h2 class="niptco-h2-sm">Før analysen</h2>
          <div class="niptco-fields">
            <fieldset class="niptco-yesno">
              <legend>Vil du vite fosterets kjønn?</legend>
              <div class="niptco-yesno-opts">
                <label class="niptco-yesno-opt">
                  <input type="radio" name="reveal_sex" value="yes">
                  <span>Ja</span>
                </label>
                <label class="niptco-yesno-opt">
                  <input type="radio" name="reveal_sex" value="no">
                  <span>Nei</span>
                </label>
              </div>
              <p class="niptco-msg" data-msg="reveal_sex"></p>
            </fieldset>

            <div class="niptco-field">
              <label for="niptco-extra">Annen viktig informasjon <span class="niptco-optional">(valgfritt)</span></label>
              <textarea id="niptco-extra" name="extra_info" rows="4"
                placeholder="Har du hatt ultralyd? Når ble den tatt? Tvillingsvangerskap? IVF? osv."></textarea>
            </div>
          </div>

          <div class="niptco-divider"></div>

          <div class="niptco-warn niptco-lang" role="group" aria-labelledby="niptco-lang-h">
            <strong id="niptco-lang-h">Språk på prøvesvaret</strong>
            <p>For øyeblikket kan vi bare levere prøvesvar på svensk eller engelsk. Hvilket språk vil du ha rapporten på?</p>
            <label class="niptco-consent">
              <input type="checkbox" id="niptco-lang-sv" name="report_lang_sv" value="sv">
              <span>Svensk</span>
            </label>
            <label class="niptco-consent">
              <input type="checkbox" id="niptco-lang-en" name="report_lang_en" value="en">
              <span>Engelsk</span>
            </label>
            <p class="niptco-msg" data-msg="report_lang" style="text-align:left;"></p>
          </div>

          <label class="niptco-consent">
            <input type="checkbox" id="niptco-sv-ack" name="sv_ack" required>
            <span>Jeg forstår at blodprøven må tas i Sverige, og at prøver tatt i Norge bare kan analyseres for trisomi 21, 18 og 13.</span>
          </label>
          <p class="niptco-msg" data-msg="sv_ack" style="text-align:left;"></p>

          <label class="niptco-consent">
            <input type="checkbox" id="niptco-agree" name="agree" required>
            <span>Jeg har lest og godtar <a href="/kjopsvilkar/" target="_blank" rel="noopener">kjøpsvilkårene</a> og <a href="/personvern/" target="_blank" rel="noopener">personvernerklæringen</a>, og samtykker til at prøven analyseres av Life Genomics.</span>
          </label>
          <p class="niptco-msg" data-msg="agree" style="text-align:left;"></p>
        </div>
      </section>
    </div>

    <!-- oppsummering -->
    <aside class="niptco-rail" aria-label="Din bestilling">
      <div class="niptco-card">
        <div class="niptco-card-body">
          <h2 class="niptco-rail-h">Din bestilling</h2>
          <div class="niptco-sum-pkg">
            <div class="n" id="niptco-sum-name">–</div>
          </div>

          <div class="niptco-sum-rows">
            <!-- Delsummen er skjult (som i den svenske kassen), men elementet må finnes: checkout-no.js skriver til #niptco-sum-sub. -->
            <div class="niptco-sum-row" hidden>
              <span>Delsum</span>
              <span class="v" id="niptco-sum-sub">–</span>
            </div>
            <div class="niptco-sum-row niptco-discount-row" id="niptco-discount-row" hidden>
              <span>Rabatt <span class="niptco-muted" id="niptco-discount-code"></span></span>
              <span class="v" id="niptco-discount-amount">–</span>
            </div>
            <div class="niptco-sum-row" id="niptco-fee-row" hidden>
              <span>Frakt av prøvesett til Norge</span>
              <span class="v" id="niptco-fee-amount">–</span>
            </div>
            <div class="niptco-sum-row free" id="niptco-nofee-row" hidden>
              <span>Prøven tas i Strömstad, du trenger ikke prøvesett hjem</span>
            </div>
            <div class="niptco-sum-row free" id="niptco-lab-row">
              <span>Inkludert i prisen: prøvetaking, frakt av prøvesett og prøve, analyse, legevurdering og oppfølging</span>
            </div>
          </div>

          <div class="niptco-coupon">
            <button type="button" class="niptco-coupon-toggle" id="niptco-coupon-toggle" aria-expanded="false" aria-controls="niptco-coupon-panel">Har du en rabattkode?</button>
            <div class="niptco-coupon-panel" id="niptco-coupon-panel" hidden>
              <div class="niptco-coupon-field">
                <label class="niptco-sr" for="niptco-coupon-input">Rabattkode</label>
                <input type="text" id="niptco-coupon-input" name="coupon" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="Skriv inn kode">
                <button type="button" class="niptco-coupon-apply" id="niptco-coupon-apply">Bruk</button>
              </div>
              <p class="niptco-coupon-msg" id="niptco-coupon-msg" role="status"></p>
            </div>
            <div class="niptco-coupon-applied" id="niptco-coupon-applied" hidden>
              <span><strong id="niptco-coupon-applied-code"></strong> lagt til</span>
              <button type="button" class="niptco-coupon-remove" id="niptco-coupon-remove">Fjern</button>
            </div>
          </div>

          <div class="niptco-sum-total">
            <span class="l">Totalt</span>
            <span class="t" id="niptco-sum-total" aria-live="polite">–</span>
          </div>

          <div class="niptco-pe-wrap">
            <div class="niptco-klarna-msg" id="niptco-klarna-msg"></div>
            <div class="niptco-pe-skel" id="niptco-pe-skel" aria-hidden="true"><span></span><span></span><span class="short"></span></div>
            <div id="niptco-payment-element"></div>
            <p class="niptco-card-errors" id="niptco-card-errors" role="alert"></p>
          </div>

          <button type="submit" class="niptco-pay" id="niptco-pay" disabled>
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="3" y="6" width="18" height="12" rx="2" stroke="currentColor" stroke-width="2"/><path d="M3 10h18" stroke="currentColor" stroke-width="2"/></svg>
            <span id="niptco-pay-label">Betal</span>
          </button>

          <p class="niptco-redirect-note">
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M13 5l7 7-7 7M20 12H4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
            Betalingen håndteres sikkert av Stripe. Kortopplysninger lagres aldri på niptonline.no.
          </p>

          <div class="niptco-error" id="niptco-error" role="alert" hidden></div>

          <div class="niptco-trust">
            <span class="ppair">
              <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="2" stroke="currentColor" stroke-width="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3" stroke="currentColor" stroke-width="2"/></svg>
              Kryptert betaling
            </span>
            <span class="tags">
              <span class="tag">VISA</span>
              <span class="tag">Mastercard</span>
              <span class="tag">Klarna</span>
            </span>
          </div>
        </div>
      </div>
    </aside>

  </form>

  <div class="niptco-overlay" id="niptco-overlay" hidden>
    <div class="niptco-spinner" aria-hidden="true"></div>
    <p>Oppretter bestillingen og sender deg videre til betaling…</p>
  </div>
</div>

<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<div class="niptco" id="niptco-kassa">

  <div class="niptco-head">
    <p class="niptco-eyebrow">Kassa</p>
    <h1>Slutför din beställning</h1>
    <p class="niptco-lede">Provkitet skickas hem till dig. Sedan tar du blodprovet på en av våra samarbetande kliniker. Svaret levereras digitalt i din patientportal.</p>
  </div>

  <nav class="niptco-progress" aria-label="Kassaförlopp">
    <span class="step done"><span class="dot" aria-hidden="true">
      <svg viewBox="0 0 24 24" fill="none"><path d="M5 13l4 4L19 7" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </span>Paket</span>
    <span class="bar"></span>
    <span class="step active"><span class="dot">2</span>Dina uppgifter</span>
    <span class="bar"></span>
    <span class="step"><span class="dot">3</span>Betalning</span>
  </nav>

  <form class="niptco-grid" id="niptco-form" novalidate>

    <div class="niptco-form-col">

      <!-- valt paket -->
      <section class="niptco-card niptco-pkg" aria-labelledby="niptco-pkg-h">
        <div class="niptco-card-body">
          <h2 id="niptco-pkg-h" class="niptco-sr">Valt paket</h2>
          <div class="niptco-pkg-top">
            <div>
              <div class="niptco-pkg-label">Valt paket</div>
              <div class="niptco-pkg-name" id="niptco-pkg-name">–</div>
            </div>
            <div class="niptco-pkg-price"><span id="niptco-pkg-price">–</span><small>engångskostnad</small></div>
          </div>
          <div class="niptco-chips" id="niptco-pkg-chips"></div>

          <div class="niptco-pkg-switch">
            <button type="button" class="niptco-switch-toggle" id="niptco-switch-toggle" aria-expanded="false" aria-controls="niptco-switch-options">
              Byt paket
              <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 9l6 6 6-6" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </button>
            <div class="niptco-switch-options" id="niptco-switch-options" role="group" aria-label="Välj provpaket"></div>
            <button type="button" class="niptco-pkg-clear" id="niptco-pkg-clear">Rensa valet och börja om</button>
          </div>
        </div>
      </section>

      <!-- uppgifter -->
      <section class="niptco-card" aria-labelledby="niptco-det-h">
        <div class="niptco-card-body">
          <h2 id="niptco-det-h">Dina uppgifter</h2>
          <p class="niptco-hint">Hit mejlar vi din orderbekräftelse. Länken där du följer undersökningen kommer när provkitet har skickats.</p>

          <div class="niptco-fields">
            <div class="niptco-row-2">
              <div class="niptco-field">
                <label for="niptco-fn">Förnamn</label>
                <input id="niptco-fn" name="first_name" type="text" autocomplete="given-name" required>
                <p class="niptco-msg" data-msg="first_name"></p>
              </div>
              <div class="niptco-field">
                <label for="niptco-en">Efternamn</label>
                <input id="niptco-en" name="last_name" type="text" autocomplete="family-name" required>
                <p class="niptco-msg" data-msg="last_name"></p>
              </div>
            </div>
            <div class="niptco-field">
              <label for="niptco-em">E-postadress</label>
              <input id="niptco-em" name="email" type="email" autocomplete="email" required>
              <p class="niptco-msg" data-msg="email"></p>
            </div>
            <div class="niptco-field">
              <label for="niptco-tel">Mobilnummer</label>
              <input id="niptco-tel" name="phone" type="tel" autocomplete="tel" required>
              <p class="niptco-msg" data-msg="phone"></p>
            </div>
          </div>

          <div class="niptco-divider"></div>

          <h2 class="niptco-h2-sm">Personnummer</h2>
          <p class="niptco-hint">Krävs för provsvaret och din journal.</p>
          <div class="niptco-fields">
            <div class="niptco-row-2">
              <div class="niptco-field">
                <label for="niptco-pnr">Personnummer</label>
                <input id="niptco-pnr" name="pnr" type="text" inputmode="numeric" placeholder="ÅÅÅÅMMDD-XXXX" autocomplete="off" required>
                <p class="niptco-msg" data-msg="pnr"></p>
              </div>
              <div class="niptco-field">
                <label for="niptco-pnr2">Upprepa personnummer</label>
                <input id="niptco-pnr2" name="pnr_repeat" type="text" inputmode="numeric" placeholder="ÅÅÅÅMMDD-XXXX" autocomplete="off" required>
                <p class="niptco-msg" data-msg="pnr_repeat"></p>
              </div>
            </div>
            <p class="niptco-sub">
              <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="2" stroke="currentColor" stroke-width="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3" stroke="currentColor" stroke-width="2"/></svg>
              Krypteras direkt och hanteras enligt patientdatalagen. Endast behörig vårdpersonal kan se det.
            </p>
          </div>

          <div class="niptco-divider"></div>

          <h2 class="niptco-h2-sm">Leveransadress</h2>
          <p class="niptco-hint">Hit skickar vi provkitet.</p>
          <div class="niptco-fields">
            <div class="niptco-field">
              <label for="niptco-addr">Gatuadress</label>
              <input id="niptco-addr" name="address_1" type="text" autocomplete="street-address" required>
              <p class="niptco-msg" data-msg="address_1"></p>
            </div>
            <div class="niptco-row-2">
              <div class="niptco-field">
                <label for="niptco-zip">Postnummer</label>
                <input id="niptco-zip" name="postcode" type="text" inputmode="numeric" autocomplete="postal-code" required>
                <p class="niptco-msg" data-msg="postcode"></p>
              </div>
              <div class="niptco-field">
                <label for="niptco-city">Ort</label>
                <input id="niptco-city" name="city" type="text" autocomplete="address-level2" required>
                <p class="niptco-msg" data-msg="city"></p>
              </div>
            </div>
            <div class="niptco-field">
              <label for="niptco-co">C/o eller portkod <span class="niptco-optional">(valfritt)</span></label>
              <input id="niptco-co" name="address_2" type="text" autocomplete="address-line2">
            </div>
          </div>

          <div class="niptco-divider"></div>

          <h2 class="niptco-h2-sm">Inför analysen</h2>
          <div class="niptco-fields">
            <fieldset class="niptco-yesno">
              <legend>Vill du veta fostrets kön?</legend>
              <div class="niptco-yesno-opts">
                <label class="niptco-yesno-opt">
                  <input type="radio" name="reveal_sex" value="yes">
                  <span>Ja</span>
                </label>
                <label class="niptco-yesno-opt">
                  <input type="radio" name="reveal_sex" value="no">
                  <span>Nej</span>
                </label>
              </div>
              <p class="niptco-msg" data-msg="reveal_sex"></p>
            </fieldset>

            <div class="niptco-field" style="margin-top:18px">
              <label for="niptco-extra">Annan viktig information <span class="niptco-optional">(valfritt)</span></label>
              <textarea id="niptco-extra" name="extra_info" rows="4"
                placeholder="Har du gjort ultraljudsundersökning? I så fall när gjordes den? Tvillinggraviditet? IVF? m.m."></textarea>
            </div>
          </div>

          <div class="niptco-divider"></div>

          <label class="niptco-consent">
            <input type="checkbox" id="niptco-agree" name="agree" required>
            <span>Jag har läst och godkänner <a href="/kopvillkor/" target="_blank" rel="noopener">köpvillkoren</a> och <a href="/integritetspolicy/" target="_blank" rel="noopener">integritetspolicyn</a>, och samtycker till att provet analyseras av Life Genomics.</span>
          </label>
          <p class="niptco-msg" data-msg="agree" style="text-align:left;"></p>
        </div>
      </section>
    </div>

    <!-- summering -->
    <aside class="niptco-rail" aria-label="Din beställning">
      <div class="niptco-card">
        <div class="niptco-card-body">
          <h2 class="niptco-rail-h">Din beställning</h2>
          <div class="niptco-sum-pkg">
            <div class="n" id="niptco-sum-name">–</div>
            <ul class="niptco-sum-list" id="niptco-sum-list"></ul>
          </div>

          <div class="niptco-sum-rows">
            <div class="niptco-sum-row">
              <span>Delsumma</span>
              <span class="v" id="niptco-sum-sub">–</span>
            </div>
            <div class="niptco-sum-row free">
              <span>Frakt <span class="niptco-muted">– hemleverans</span></span>
              <span class="v">Fri</span>
            </div>
            <div class="niptco-sum-row niptco-discount-row" id="niptco-discount-row" hidden>
              <span>Rabatt <span class="niptco-muted" id="niptco-discount-code"></span></span>
              <span class="v" id="niptco-discount-amount">–</span>
            </div>
          </div>

          <div class="niptco-coupon">
            <button type="button" class="niptco-coupon-toggle" id="niptco-coupon-toggle" aria-expanded="false" aria-controls="niptco-coupon-panel">Har du en rabattkod?</button>
            <div class="niptco-coupon-panel" id="niptco-coupon-panel" hidden>
              <div class="niptco-coupon-field">
                <label class="niptco-sr" for="niptco-coupon-input">Rabattkod</label>
                <input type="text" id="niptco-coupon-input" name="coupon" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="Ange kod">
                <button type="button" class="niptco-coupon-apply" id="niptco-coupon-apply">Använd</button>
              </div>
              <p class="niptco-coupon-msg" id="niptco-coupon-msg" role="status"></p>
            </div>
            <div class="niptco-coupon-applied" id="niptco-coupon-applied" hidden>
              <span><strong id="niptco-coupon-applied-code"></strong> tillagd</span>
              <button type="button" class="niptco-coupon-remove" id="niptco-coupon-remove">Ta bort</button>
            </div>
          </div>

          <div class="niptco-sum-total">
            <span class="l">Totalt</span>
            <span class="t" id="niptco-sum-total" aria-live="polite">–</span>
          </div>

          <div class="niptco-pe-wrap">
            <div id="niptco-payment-element"></div>
            <p class="niptco-card-errors" id="niptco-card-errors" role="alert"></p>
          </div>

          <button type="submit" class="niptco-pay" id="niptco-pay" disabled>
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="3" y="6" width="18" height="12" rx="2" stroke="currentColor" stroke-width="2"/><path d="M3 10h18" stroke="currentColor" stroke-width="2"/></svg>
            <span id="niptco-pay-label">Betala</span>
          </button>

          <p class="niptco-redirect-note">
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M13 5l7 7-7 7M20 12H4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
            Betalningen hanteras säkert av Stripe. Kortuppgifter lagras aldrig på niptonline.se.
          </p>

          <div class="niptco-error" id="niptco-error" role="alert" hidden></div>

          <div style="margin-top:18px;padding-top:16px;border-top:1px solid rgba(0,0,0,0.08);display:flex;flex-direction:column;gap:9px;">
            <span style="display:flex;align-items:flex-start;gap:9px;font-size:12.5px;line-height:1.45;color:#21243b;font-weight:600;">
              <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="#b5677a" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="flex:0 0 auto;margin-top:1px;"><path d="M12 3l7.5 3.2v5.1c0 4.7-3.2 8.4-7.5 10.4-4.3-2-7.5-5.7-7.5-10.4V6.2L12 3Z"/><path d="M8.6 12.2l2.4 2.4 4.6-4.8"/></svg>
              Analyseras i Göteborg &middot; Swedac-ackrediterat laboratorium
            </span>
            <span style="display:flex;align-items:flex-start;gap:9px;font-size:12.5px;line-height:1.45;color:#21243b;font-weight:600;">
              <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="#b5677a" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="flex:0 0 auto;margin-top:1px;"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
              Provtagning, frakt och retur ing&aring;r &mdash; inga avgifter tillkommer
            </span>
          </div>

          <div class="niptco-trust">
            <span class="ppair">
              <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="2" stroke="currentColor" stroke-width="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3" stroke="currentColor" stroke-width="2"/></svg>
              Krypterad betalning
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
    <p>Skapar din beställning och skickar dig vidare till betalningen…</p>
  </div>
</div>

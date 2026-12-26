/* niptonline.se – Kassa. Webbläsaren pratar med niptonline.se:s proxy
   (niptco/v1/checkout) som kör Store API + attach-pnr mot minablodprover.se.
   Betalning: Stripe Payment Element + Confirmation Token (kort, 3DS, Klarna). */
(function () {
  "use strict";
  var CFG = window.NIPTCO || {};
  var root = document.getElementById("niptco-kassa");
  if (!root || !CFG.checkout || !CFG.stripePk || typeof Stripe === "undefined") return;

  // Paketstatistik: egen server-räknare (niptco/v1/pkg-stat), aggregerad per
  // dygn. Skickar bara paket-slug + händelsetyp – inget id, ingen tredje part.
  function niptcoStat(kind, slug) {
    if (!CFG.pkgStat || !slug) return;
    try {
      var body = JSON.stringify({ kind: kind, slug: slug });
      if (navigator.sendBeacon) {
        navigator.sendBeacon(CFG.pkgStat, new Blob([body], { type: "application/json" }));
      } else {
        fetch(CFG.pkgStat, { method: "POST", headers: { "Content-Type": "application/json" }, body: body, keepalive: true });
      }
    } catch (e) {}
  }

  // Umami (cookielöst). Skickas bara händelser UTAN data – inga paketnamn
  // eller fritext till tredje part. Scriptet är `defer` och körs efter den
  // här filen, så köa till window.load om umami inte hunnit laddas.
  function niptcoTrackEvent(name) {
    var send = function () {
      if (window.umami && typeof window.umami.track === "function") window.umami.track(name);
    };
    if (window.umami) send();
    else window.addEventListener("load", send, { once: true });
  }

  // Fast, korrekt casade namn per slug – används både i kassans UI och i
  // Umami-events. Ersätter WooCommerce-produktens rå namn (t.ex. "NIPT test
  // online - NIPT PRO", versalt PRO), som annars visades för kunden och
  // dessutom gav olika namnvarianter i olika events.
  var PKG_DISPLAY_NAME = {
    basic:          "Basic",
    standard:       "Standard",
    pro:            "Pro",
    "twins-basic":  "Twins Basic",
    "twins-pro":    "Twins Pro"
  };
  function gaItemName(slug) {
    return PKG_DISPLAY_NAME[slug] || slug;
  }

  // Sparad av site.js (Del D) när besökaren landat via en Google Ads-annons
  // och godkänt marknadsföring. 90 dagar = Googles rekommenderade fönster.
  function storedGclid() {
    try {
      var raw = JSON.parse(localStorage.getItem("niptco_gclid") || "null");
      if (raw && raw.gclid && (Date.now() - raw.ts) < 90 * 24 * 60 * 60 * 1000) return raw.gclid;
    } catch (e) {}
    return "";
  }

  // ATTR-BEGIN
  // Första/sista annonsklicket (sparas av site.js). Skickas bara om marknadsföring är
  // godkänd NU, inte bara när de sparades. Se docs/annonsattribution-plan.md.
  function attrTouch(which) {
    try {
      if (typeof window.cmplz_has_consent !== "function" || !window.cmplz_has_consent("marketing")) return null;
      var raw = JSON.parse(window.localStorage.getItem("niptco_" + which + "_touch") || "null");
      if (raw && typeof raw.ts === "number" && raw.ts <= Date.now() + 60000 && (Date.now() - raw.ts) < 90 * 24 * 60 * 60 * 1000) return raw;
    } catch (e) {}
    return null;
  }
  // ATTR-END

  var CHIPS = {
    basic:    ["Trisomi 21, 18 & 13", "Fostrets kön – valfritt"],
    standard: ["Trisomi 21, 18 & 13", "Könskromosomer", "Fostrets kön – valfritt"],
    pro:      ["Trisomi 21, 18 & 13", "Könskromosomer", "Trisomi 9, 16 & 22", "92 mikrodeletionssyndrom", "Fostrets kön – valfritt"],
    "twins-basic": ["Trisomi 21, 18 & 13", "Tvillinggraviditet", "Könsbesked (Y-kromosom) – valfritt"],
    "twins-pro":   ["Trisomi 21, 18 & 13", "Trisomi 9, 16 & 22", "92 mikrodeletionssyndrom", "Tvillinggraviditet", "Könsbesked (Y-kromosom) – valfritt"]
  };

  var els = {
    form:        document.getElementById("niptco-form"),
    pkgName:     document.getElementById("niptco-pkg-name"),
    pkgPrice:    document.getElementById("niptco-pkg-price"),
    pkgChips:    document.getElementById("niptco-pkg-chips"),
    switchToggle:document.getElementById("niptco-switch-toggle"),
    switchOpts:  document.getElementById("niptco-switch-options"),
    pkgClear:    document.getElementById("niptco-pkg-clear"),
    sumName:     document.getElementById("niptco-sum-name"),
    sumSub:      document.getElementById("niptco-sum-sub"),
    sumTotal:    document.getElementById("niptco-sum-total"),
    peMount:     document.getElementById("niptco-payment-element"),
    peErrors:    document.getElementById("niptco-card-errors"),
    pay:         document.getElementById("niptco-pay"),
    payLabel:    document.getElementById("niptco-pay-label"),
    agree:       document.getElementById("niptco-agree"),
    error:       document.getElementById("niptco-error"),
    overlay:     document.getElementById("niptco-overlay"),
    cpToggle:    document.getElementById("niptco-coupon-toggle"),
    cpPanel:     document.getElementById("niptco-coupon-panel"),
    cpInput:     document.getElementById("niptco-coupon-input"),
    cpApply:     document.getElementById("niptco-coupon-apply"),
    cpMsg:       document.getElementById("niptco-coupon-msg"),
    cpApplied:   document.getElementById("niptco-coupon-applied"),
    cpAppliedCode: document.getElementById("niptco-coupon-applied-code"),
    cpRemove:    document.getElementById("niptco-coupon-remove"),
    dcRow:       document.getElementById("niptco-discount-row"),
    dcCode:      document.getElementById("niptco-discount-code"),
    dcAmount:    document.getElementById("niptco-discount-amount")
  };

  // state.coupon = { code, discount, total } när en giltig kod är applicerad.
  var state = { packages: [], current: null, peComplete: false, coupon: null, lang: "sv" };

  var stripe = Stripe(CFG.stripePk);
  var elements = null, paymentElement = null;

  var appearance = {
    theme: "stripe",
    variables: {
      fontFamily: "'Inter', 'Helvetica Neue', -apple-system, BlinkMacSystemFont, sans-serif",
      colorPrimary: "#b5677a",
      colorText: "#21243b",
      colorTextSecondary: "#736c66",
      colorDanger: "#b23b4e",
      colorBackground: "#ffffff",
      borderRadius: "12px",
      spacingUnit: "4px",
      fontSizeBase: "15px",
      // Betalmetodsraderna (Kort / Klarna): större och tydligare etikett. Själva
      // betalmetodsikonen/logotypen går inte att förstora via Appearance API.
      accordionItemLabelFontSize: "18px",
      accordionItemLabelFontWeight: "600",
      accordionItemLabelSelectedFontWeight: "700",
      accordionItemSpacing: "12px"
    },
    rules: {
      ".Input": { border: "1px solid #dccfbe", padding: "13px 15px", boxShadow: "none" },
      ".Input:focus": { border: "1px solid #b5677a", boxShadow: "0 0 0 3px #f7dfe2" },
      ".Label": { fontWeight: "600", fontSize: "12.5px", color: "#3b3e56" },
      ".Tab": { border: "1px solid #dccfbe", boxShadow: "none" },
      ".Tab--selected": { border: "1px solid #b5677a", backgroundColor: "#fff6f8" },
      ".AccordionItem": { padding: "20px 18px" }
    }
  };

  function kr(n) { return Math.round(n).toLocaleString("sv-SE") + " kr"; }
  function cents(n) { return Math.round(n * 100); }
  function showError(msg) {
    els.error.textContent = msg;
    els.error.hidden = false;
    els.error.scrollIntoView({ behavior: "smooth", block: "center" });
  }
  function clearError() { els.error.hidden = true; els.error.textContent = ""; }

  function normalizePnr(v) {
    var d = String(v || "").replace(/\D+/g, "");
    if (d.length === 10) {
      var yy = parseInt(d.slice(0, 2), 10);
      var cur = new Date().getFullYear() % 100;
      d = (yy > cur ? "19" : "20") + d;
    }
    return d;
  }
  function luhnOk10(ten) {
    if (!/^\d{10}$/.test(ten)) return false;
    var sum = 0;
    for (var i = 0; i < 10; i++) {
      var x = parseInt(ten[i], 10);
      if (i % 2 === 0) { x *= 2; if (x > 9) x -= 9; }
      sum += x;
    }
    return sum % 10 === 0;
  }
  // Dold länk (?fnr=1): släpper igenom norskt fødselsnummer (11 siffror) för norska patienter innan niptonline.no öppnat.
  // Utan flaggan är valideringen exakt som förut.
  var ALLOW_FNR = /[?&]fnr=1(&|$)/.test(window.location.search);
  function fnrDateOk(d) {
    if (!/^\d{11}$/.test(d)) return false;
    var day = parseInt(d.slice(0, 2), 10), month = parseInt(d.slice(2, 4), 10), year = 2000 + parseInt(d.slice(4, 6), 10);
    if (day > 40) day -= 40;
    var dt = new Date(year, month - 1, day);
    return dt.getFullYear() === year && dt.getMonth() === month - 1 && dt.getDate() === day;
  }
  function pnrValid(v) {
    var p = normalizePnr(v);
    if (ALLOW_FNR && fnrDateOk(p)) return true;
    return /^\d{12}$/.test(p) && luhnOk10(p.slice(2));
  }
  function phoneValid(v) {
    var s = String(v || "").replace(/[^\d+]/g, "");
    // Landskod krävs (2026-12-22): +46 70 123 45 67 eller 0046 70 123 45 67. Nummer utan landskod (07…) godkänns inte.
    s = s.replace(/^00/, "+");
    if (/^\+467\d{8}$/.test(s)) return true;            // svensk mobil
    if (/^\+[1-9]\d{7,14}$/.test(s)) return true;        // annat land: + och rimlig längd
    return false;
  }

  function render() {
    var p = state.current;
    if (!p) return;
    var name = gaItemName(p.slug);
    // Kom ihåg valt paket så sajtens CTA:er kan erbjuda "Fortsätt köpet".
    // Rensas på /tack när köpet är slutfört. "name" här läses av tack.js
    // för GA4 purchase-eventet.
    try {
      localStorage.setItem("niptco_pkg", JSON.stringify({ slug: p.slug, name: gaItemName(p.slug), price: p.price, lang: state.lang }));
    } catch (e) {}
    var due = payable();
    els.pkgName.textContent = name;
    els.pkgPrice.textContent = kr(p.price);
    els.sumName.textContent = "NIPT " + name;   // "Din beställning": NIPT Basic / NIPT Pro …
    els.sumSub.textContent = kr(p.price);
    els.sumTotal.textContent = kr(due);
    els.payLabel.textContent = "Betala " + kr(due);
    mountKlarnaMessaging(due);
    renderCoupon();

    els.pkgChips.innerHTML = "";
    (CHIPS[p.slug] || []).forEach(function (c) {
      var s = document.createElement("span");
      s.className = "niptco-chip";
      s.textContent = c;
      els.pkgChips.appendChild(s);
    });
    Array.prototype.forEach.call(
      els.switchOpts.querySelectorAll(".niptco-opt"),
      function (o) { o.setAttribute("aria-pressed", String(o.dataset.slug === p.slug)); }
    );
    if (elements) { try { elements.update({ amount: cents(due) }); } catch (e) {} }
  }

  /* ---------------- rabattkod ---------------- */

  // Summan som faktiskt ska betalas: paketpriset, eller kupongens nya total.
  function payable() {
    var p = state.current;
    if (!p) return 0;
    return (state.coupon && typeof state.coupon.total === "number") ? state.coupon.total : p.price;
  }

  function renderCoupon() {
    if (!els.dcRow) return;
    var c = state.coupon;
    if (c && c.discount > 0) {
      els.dcRow.hidden = false;
      els.dcCode.textContent = c.code;
      els.dcAmount.textContent = "−" + kr(c.discount);
      els.cpApplied.hidden = false;
      els.cpAppliedCode.textContent = c.code;
      if (els.cpPanel) els.cpPanel.hidden = true;
      if (els.cpToggle) els.cpToggle.hidden = true;
    } else {
      els.dcRow.hidden = true;
      els.cpApplied.hidden = true;
      if (els.cpToggle) els.cpToggle.hidden = false;
    }
  }

  function couponMsg(text, ok) {
    if (!els.cpMsg) return;
    els.cpMsg.textContent = text || "";
    els.cpMsg.classList.toggle("ok", !!ok);
  }

  function clearCoupon() {
    state.coupon = null;
    couponMsg("");
    if (els.cpInput) els.cpInput.value = "";
  }

  function applyCoupon() {
    if (!els.cpInput || !state.current) return;
    var code = els.cpInput.value.trim();
    if (!code) { couponMsg("Fyll i en rabattkod."); return; }
    if (!CFG.coupon) { couponMsg("Rabattkoder kan inte kontrolleras just nu."); return; }

    els.cpApply.disabled = true;
    couponMsg("Kontrollerar…");
    postJSON(CFG.coupon, {
      package_slug: state.current.slug,
      coupon: code,
      email: (els.form.elements.email && els.form.elements.email.value.trim()) || ""
    }).then(function (data) {
      els.cpApply.disabled = false;
      if (!data) { couponMsg("Kunde inte kontrollera koden. Försök igen."); return; }
      if (!data.ok) {
        state.coupon = null;
        couponMsg(data.message || "Koden kunde inte användas.");
        niptcoTrackEvent("coupon_failed");
        render();
        return;
      }
      state.coupon = { code: data.code, discount: Number(data.discount) || 0, total: Number(data.total) };
      couponMsg("");
      niptcoTrackEvent("coupon_applied");
      render();
    }).catch(function () {
      els.cpApply.disabled = false;
      couponMsg("Kunde inte kontrollera koden. Försök igen.");
    });
  }

  function bindCoupon() {
    if (!els.cpToggle) return;
    els.cpToggle.addEventListener("click", function () {
      var open = els.cpPanel.hidden;
      els.cpPanel.hidden = !open;
      els.cpToggle.setAttribute("aria-expanded", String(open));
      if (open) els.cpInput.focus();
    });
    els.cpApply.addEventListener("click", applyCoupon);
    els.cpInput.addEventListener("keydown", function (e) {
      if (e.key === "Enter") { e.preventDefault(); applyCoupon(); }
    });
    els.cpRemove.addEventListener("click", function () {
      clearCoupon();
      if (els.cpPanel) els.cpPanel.hidden = true;
      if (els.cpToggle) els.cpToggle.setAttribute("aria-expanded", "false");
      render();
    });
  }

  function buildSwitcher() {
    els.switchOpts.innerHTML = "";
    state.packages.forEach(function (p) {
      var b = document.createElement("button");
      b.type = "button";
      b.className = "niptco-opt";
      b.dataset.slug = p.slug;
      b.setAttribute("aria-pressed", "false");
      b.innerHTML = '<span class="on"></span><span class="op"></span>';
      b.querySelector(".on").textContent = gaItemName(p.slug);
      b.querySelector(".op").textContent = kr(p.price);
      b.addEventListener("click", function () {
        if (state.current !== p) {
          // Rabatten är uträknad för ett visst paket – byt paket, tappa koden.
          if (state.coupon) clearCoupon();
          niptcoStat("select_item", p.slug);
        }
        state.current = p;
        render();
      });
      els.switchOpts.appendChild(b);
    });
  }

  /* Stripes officiella Klarna-meddelande (Payment Method Messaging Element).
     Texten och informationsrutan (effektiv ränta, totalbelopp, "Att låna kostar
     pengar") kommer oförändrade från Klarna — vi skriver ingenting eget. Belopp =
     det som faktiskt ska betalas. Visas inget om Klarna inte erbjuder delbetalning
     för beloppet. Av/på via wp option niptco_klarna_msg (CFG.klarnaMsg). */
  var klarnaMsgEl = null, klarnaMsgAmount = 0;
  function mountKlarnaMessaging(amountSek) {
    if (!CFG.klarnaMsg) return;
    var host = document.getElementById("niptco-klarna-msg");
    var amount = cents(amountSek);
    if (!host || !amount || amount === klarnaMsgAmount) return;
    try {
      if (klarnaMsgEl) { klarnaMsgEl.destroy(); klarnaMsgEl = null; }
      var msgElements = stripe.elements({
        locale: "sv",
        appearance: { variables: {
          fontFamily: "'Inter', 'Helvetica Neue', -apple-system, BlinkMacSystemFont, sans-serif",
          colorText: "#21243b", colorTextSecondary: "#736c66", fontSizeBase: "14px"
        } }
      });
      klarnaMsgEl = msgElements.create("paymentMethodMessaging", {
        amount: amount, currency: "SEK", countryCode: "SE", paymentMethodTypes: ["klarna"]
      });
      klarnaMsgEl.mount(host);
      klarnaMsgAmount = amount;
    } catch (e) { /* inget meddelande visas – kassan påverkas inte */ }
  }

  function mountPaymentElement() {
    elements = stripe.elements({
      mode: "payment",
      amount: cents(state.current.price),
      currency: "sek",
      paymentMethodTypes: ["card", "klarna"], // ingen Link / "spara mina uppgifter"
      appearance: appearance,
      fonts: [{ cssSrc: "https://niptonline.se/wp-content/themes/niptonline/assets/fonts/fonts.css" }]
    });
    paymentElement = elements.create("payment", {
      layout: { type: "accordion", defaultCollapsed: false, radios: true, spacedAccordionItems: true },
      fields: { billingDetails: { address: "never", name: "never", email: "never", phone: "never" } }
    });
    paymentElement.mount(els.peMount);
    // Göm platshållaren när betalrutan är klar (eller efter 10 s som sista utväg).
    var skel = document.getElementById("niptco-pe-skel");
    function hideSkel() { if (skel) { skel.hidden = true; } }
    paymentElement.on("ready", hideSkel);
    setTimeout(hideSkel, 10000);
    paymentElement.on("change", function (e) {
      state.peComplete = !!e.complete;
      els.peErrors.textContent = "";
    });
  }

  var REQUIRED_LABEL = {
    first_name: "Fyll i förnamn",
    last_name:  "Fyll i efternamn",
    email:      "Fyll i din e-postadress",
    phone:      "Fyll i ditt mobilnummer",
    address_1:  "Fyll i gatuadress",
    postcode:   "Fyll i postnummer",
    city:       "Fyll i ort",
    pnr:        "Fyll i personnummer",
    pnr_repeat: "Upprepa personnumret"
  };

  // Returnerar { fältnamn: meddelande } för allt som är fel/saknas.
  function validate() {
    var f = els.form.elements, errs = {};
    Object.keys(REQUIRED_LABEL).forEach(function (name) {
      if (!f[name] || !String(f[name].value).trim()) errs[name] = REQUIRED_LABEL[name];
    });
    if (!errs.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(f.email.value.trim())) {
      errs.email = "Kontrollera e-postadressen";
    }
    if (!errs.phone && !phoneValid(f.phone.value)) {
      errs.phone = "Ange mobilnumret med landskod, t.ex. +46 70 123 45 67";
    }
    if (!errs.pnr && !pnrValid(f.pnr.value)) {
      errs.pnr = "Ogiltigt personnummer – ange som ÅÅÅÅMMDD-XXXX";
    }
    if (!errs.pnr && !errs.pnr_repeat && normalizePnr(f.pnr.value) !== normalizePnr(f.pnr_repeat.value)) {
      errs.pnr_repeat = "Personnumren matchar inte";
    }
    if (!f.reveal_sex || !f.reveal_sex.value) errs.reveal_sex = "Välj Ja eller Nej";
    if (!els.agree.checked) errs.agree = "Du måste godkänna villkoren för att fortsätta";
    return errs;
  }

  function setMsg(name, text) {
    var el = root.querySelector('.niptco-msg[data-msg="' + name + '"]');
    if (el) el.textContent = text || "";
    var field = els.form.elements[name];
    if (field && field.setAttribute) field.setAttribute("aria-invalid", text ? "true" : "false");
  }
  function clearMsg(name) { setMsg(name, ""); }
  function renderErrors(errs) {
    Object.keys(REQUIRED_LABEL).concat(["reveal_sex", "agree"]).forEach(function (name) {
      setMsg(name, errs[name] || "");
    });
  }
  function focusFirst(errs) {
    var order = ["first_name", "last_name", "email", "phone", "pnr", "pnr_repeat", "address_1", "postcode", "city", "reveal_sex", "agree"];
    for (var i = 0; i < order.length; i++) {
      if (errs[order[i]]) {
        var t = order[i] === "agree" ? els.agree
              : order[i] === "reveal_sex" ? els.form.querySelector('[name="reveal_sex"]')
              : els.form.elements[order[i]];
        if (t && t.focus) { t.focus(); if (t.scrollIntoView) t.scrollIntoView({ behavior: "smooth", block: "center" }); }
        return;
      }
    }
  }

  function fieldVals() {
    var f = els.form.elements;
    return {
      first_name: f.first_name.value.trim(),
      last_name:  f.last_name.value.trim(),
      email:      f.email.value.trim(),
      phone:      f.phone.value.trim(),
      address_1:  f.address_1.value.trim(),
      address_2:  f.address_2.value.trim(),
      postcode:   f.postcode.value.trim(),
      city:       f.city.value.trim(),
      personnummer: f.pnr.value.trim()
    };
  }

  function goTack(orderId, orderKey) {
    var u = new URL(CFG.tackUrl);
    u.searchParams.set("order", orderId);
    u.searchParams.set("key", orderKey);
    window.location.href = u.toString();
  }

  function postJSON(url, body) {
    var ctrl = new AbortController();
    var timer = setTimeout(function () { ctrl.abort(); }, 60000);
    return fetch(url, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(body),
      signal: ctrl.signal
    }).then(function (r) {
      clearTimeout(timer);
      return r.json().catch(function () { return null; });
    });
  }

  function runCheckout() {
    clearError();
    els.pay.disabled = true;
    els.overlay.hidden = false;
    var vals = fieldVals();

    var tackReturn = new URL(CFG.tackUrl);

    elements.submit().then(function (sub) {
      if (sub.error) throw new Error(sub.error.message);
      niptcoStat("add_payment_info", state.current.slug);
      // 1. Servern skapar WC-order + Stripe PaymentIntent.
      return postJSON(CFG.checkout, {
        package_slug: state.current.slug,
        first_name: vals.first_name, last_name: vals.last_name,
        email: vals.email, phone: vals.phone,
        address_1: vals.address_1, address_2: vals.address_2,
        postcode: vals.postcode, city: vals.city,
        personnummer: vals.personnummer,
        allow_fnr: ALLOW_FNR ? "1" : "",
        reveal_sex: (els.form.elements.reveal_sex && els.form.elements.reveal_sex.value) || "no",
        extra_info: (els.form.elements.extra_info && els.form.elements.extra_info.value.trim()) || "",
        // Servern validerar koden på nytt och räknar om beloppet – siffran
        // här i webbläsaren används aldrig som debiteringsunderlag.
        coupon: (state.coupon && state.coupon.code) || "",
        // Sparas bara på ordern för en eventuell framtida Google Ads
        // offline-konverteringsimport – skickas inte vidare någonstans idag.
        gclid: storedGclid(),
        attr_first: attrTouch("first"),
        attr_last: attrTouch("last")
      });
    }).then(function (data) {
      if (!data) throw new Error("Oväntat svar från servern. Försök igen.");
      if (!data.ok || !data.client_secret) throw new Error(data.message || "Kunde inte starta betalningen.");

      tackReturn.searchParams.set("order", data.order_id);
      tackReturn.searchParams.set("key", data.order_key);

      // 2. Webbläsaren bekräftar betalningen. Kort: inline (+ 3DS-popup).
      //    Klarna: confirmPayment redirectar till Klarna och tillbaka till return_url.
      return stripe.confirmPayment({
        elements: elements,
        clientSecret: data.client_secret,
        confirmParams: {
          return_url: tackReturn.toString(),
          payment_method_data: {
            billing_details: {
              name: vals.first_name + " " + vals.last_name,
              email: vals.email,
              phone: vals.phone,
              address: {
                line1: vals.address_1,
                line2: vals.address_2 || "",
                postal_code: vals.postcode,
                city: vals.city,
                state: "",
                country: "SE"
              }
            }
          }
        },
        redirect: "if_required"
      }).then(function (res) {
        if (res.error) throw new Error(res.error.message || "Betalningen kunde inte slutföras.");
        // Kom hit = ingen redirect behövdes (kort). Klarna har redan lämnat sidan.
        goTack(tackReturn.searchParams.get("order"), tackReturn.searchParams.get("key"));
      });
    }).catch(function (err) {
      els.overlay.hidden = true;
      els.pay.disabled = false;
      var msg = (err && err.name === "AbortError")
        ? "Betalningen tog för lång tid. Kontrollera din uppkoppling och försök igen."
        : (err && err.message ? err.message : "Något gick fel. Försök igen om en stund.");
      showError(msg);
    });
  }

  // Rensa ett fälts felmeddelande medan man skriver / bockar i.
  function clearOnEdit(e) { if (e.target && e.target.name) clearMsg(e.target.name); }
  els.form.addEventListener("input", clearOnEdit);
  els.form.addEventListener("change", clearOnEdit);
  els.switchToggle.addEventListener("click", function () {
    var open = els.switchOpts.classList.toggle("open");
    els.switchToggle.setAttribute("aria-expanded", String(open));
  });
  bindCoupon();
  els.form.addEventListener("submit", function (e) {
    e.preventDefault();
    clearError();
    var errs = validate();
    renderErrors(errs);
    if (Object.keys(errs).length) {
      focusFirst(errs);
      return;
    }
    if (!state.current) { showError("Välj ett provpaket först."); return; }
    runCheckout();
  });

  var pkgs = (CFG.packages || []).filter(function (p) { return p.active; });
  if (!pkgs.length) {
    showError("Kunde inte hämta provpaketen just nu. Ladda om sidan eller försök igen om en stund.");
    return;
  }
  state.packages = pkgs;
  // Paket från ?paket=; annars det senast valda (varukorgsikonen länkar hit
  // utan parameter); annars Pro.
  var want = new URLSearchParams(window.location.search).get("paket");
  var urlLang = new URLSearchParams(window.location.search).get("lang");
  var saved = null;
  try { saved = JSON.parse(localStorage.getItem("niptco_pkg") || "null"); } catch (e) {}
  if (!want && saved && saved.slug) want = saved.slug;
  // Vilket språk (sv/en/ar) kunden valde paketet från – ?lang= vid ny
  // beställning, annars det sparade från förra gången (varukorgsikonen
  // länkar hit utan parametrar), annars sv. Används av "Rensa valet"
  // för att skicka tillbaka till rätt startsida.
  state.lang = urlLang || (saved && saved.lang) || "sv";
  state.current =
    pkgs.filter(function (p) { return p.slug === want; })[0] ||
    pkgs.filter(function (p) { return p.slug === "pro"; })[0] ||
    pkgs[0];
  buildSwitcher();
  mountPaymentElement();
  render();

  niptcoStat("begin_checkout", state.current.slug);

  if (els.pkgClear) {
    els.pkgClear.addEventListener("click", function () {
      var lang = state.lang || "sv";
      try { localStorage.removeItem("niptco_pkg"); } catch (e) {}
      try { document.documentElement.classList.remove("has-nipt-pkg"); } catch (e) {}
      var dest = lang === "en" ? "/en/#packages" : lang === "ar" ? "/ar/#packages" : "/#priser";
      window.location.href = dest;
    });
  }

  els.pay.disabled = false; // knappen är alltid klickbar; validering sker vid submit
})();

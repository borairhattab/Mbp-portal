/* niptonline.no – norsk kasse (etappe 3 i docs/norge-kassa-plan.md). Egen fil, så den svenske checkout.js ikke berøres.
   Nettleseren snakker med niptonline.no sin proxy (niptco/v1/checkout), som videresender til minablodprover.se med market=NO.
   Betaling: Stripe Payment Element i NOK (kort og Klarna). Klinikkvalg: bare svenske klinikker, pluss klinikken i Strömstad.
   Ingen annonsesporing (gclid/attribusjon) på den norske kassen. */
(function () {
  "use strict";
  var CFG = window.NIPTCO || {};
  var root = document.getElementById("niptco-kassa");
  if (!root || !CFG.checkout || !CFG.stripePk || typeof Stripe === "undefined") return;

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

  // Umami (uten cookies). Bare hendelser uten data.
  function niptcoTrackEvent(name) {
    var send = function () {
      if (window.umami && typeof window.umami.track === "function") window.umami.track(name);
    };
    if (window.umami) send();
    else window.addEventListener("load", send, { once: true });
  }

  var PKG_DISPLAY_NAME = {
    basic: "Basic", standard: "Standard", pro: "Pro", "twins-basic": "Twins Basic", "twins-pro": "Twins Pro"
  };
  function gaItemName(slug) { return PKG_DISPLAY_NAME[slug] || slug; }

  var CHIPS = {
    basic:    ["Trisomi 21, 18 og 13", "Fosterets kjønn – valgfritt"],
    standard: ["Trisomi 21, 18 og 13", "Kjønnskromosomer", "Fosterets kjønn – valgfritt"],
    pro:      ["Trisomi 21, 18 og 13", "Kjønnskromosomer", "Trisomi 9, 16 og 22", "92 mikrodelesjonssyndromer", "Fosterets kjønn – valgfritt"],
    "twins-basic": ["Trisomi 21, 18 og 13", "Tvillingsvangerskap", "Kjønn (Y-kromosom) – valgfritt"],
    "twins-pro":   ["Trisomi 21, 18 og 13", "Trisomi 9, 16 og 22", "92 mikrodelesjonssyndromer", "Tvillingsvangerskap", "Kjønn (Y-kromosom) – valgfritt"]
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
    langSv:      document.getElementById("niptco-lang-sv"),
    langEn:      document.getElementById("niptco-lang-en"),
    svAck:       document.getElementById("niptco-sv-ack"),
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
    dcAmount:    document.getElementById("niptco-discount-amount"),
    feeRow:      document.getElementById("niptco-fee-row"),
    feeAmount:   document.getElementById("niptco-fee-amount"),
    noFeeRow:    document.getElementById("niptco-nofee-row"),
    ort:         document.getElementById("niptco-ort"),
    clinicSel:   document.getElementById("niptco-clinic-sel"),
    clinicCard:  document.getElementById("niptco-clinic-card"),
    otherCard:   document.getElementById("niptco-other-card"),
    stromCard:   document.getElementById("niptco-stromstad-card"),
    distStrom:   document.getElementById("niptco-dist-stromstad"),
    distNote:    document.getElementById("niptco-dist-note"),
    bh:          document.getElementById("niptco-bh"),
    bhCheck:     document.getElementById("niptco-bh-check"),
    bwWrap:      document.getElementById("niptco-bw-wrap")
  };

  // state.coupon = { code, discount, total }: total er pakkeprisen etter rabatt (uten fraktavgiften).
  var state = { packages: [], current: null, peComplete: false, coupon: null, mode: "", clinic: null };

  var stripe = Stripe(CFG.stripePk, { locale: "nb" });
  var elements = null, paymentElement = null;

  var appearance = {
    theme: "stripe",
    variables: {
      fontFamily: "'Inter', 'Helvetica Neue', -apple-system, BlinkMacSystemFont, sans-serif",
      colorPrimary: "#b5677a", colorText: "#21243b", colorTextSecondary: "#736c66", colorDanger: "#b23b4e",
      colorBackground: "#ffffff", borderRadius: "12px", spacingUnit: "4px", fontSizeBase: "15px",
      accordionItemLabelFontSize: "18px", accordionItemLabelFontWeight: "600",
      accordionItemLabelSelectedFontWeight: "700", accordionItemSpacing: "12px"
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

  function kr(n) { return Math.round(n).toLocaleString("nb-NO") + " NOK"; }
  function cents(n) { return Math.round(n * 100); }
  function showError(msg) {
    els.error.textContent = msg;
    els.error.hidden = false;
    els.error.scrollIntoView({ behavior: "smooth", block: "center" });
  }
  function clearError() { els.error.hidden = true; els.error.textContent = ""; }

  /* ---------------- fødselsnummer, mobil, postnummer ---------------- */

  function fnrDigits(v) { return String(v || "").replace(/\D+/g, ""); }
  // Samme regel som serveren (mbp_fnr_date_ok): 11 siffer og en lesbar dato. D-nummer har dag + 40.
  function fnrValid(v) {
    var d = fnrDigits(v);
    if (!/^\d{11}$/.test(d)) return false;
    var day = parseInt(d.slice(0, 2), 10), month = parseInt(d.slice(2, 4), 10), year = 2000 + parseInt(d.slice(4, 6), 10);
    if (day > 40) day -= 40;
    var dt = new Date(year, month - 1, day);
    return dt.getFullYear() === year && dt.getMonth() === month - 1 && dt.getDate() === day;
  }
  // Kontrollsifrene (mod 11). Bare en advarsel: et nummer som ikke stemmer stopper ikke bestillingen.
  function fnrChecksumOk(v) {
    var d = fnrDigits(v);
    if (!/^\d{11}$/.test(d)) return false;
    var sets = [[3, 7, 6, 1, 8, 9, 4, 5, 2], [5, 4, 3, 2, 7, 6, 5, 4, 3, 2]];
    for (var k = 0; k < sets.length; k++) {
      var sum = 0;
      for (var i = 0; i < sets[k].length; i++) sum += sets[k][i] * parseInt(d[i], 10);
      var c = (11 - (sum % 11)) % 11;
      if (c === 10 || c !== parseInt(d[sets[k].length], 10)) return false;
    }
    return true;
  }
  function phoneValid(v) {
    var s = String(v || "").replace(/[^\d+]/g, "");
    // Landkode kreves (2026-12-22): +47 412 34 567 eller 0047 412 34 567. Nummer uten landkode godkjennes ikke.
    s = s.replace(/^00/, "+");
    if (/^\+47[2-9]\d{7}$/.test(s)) return true;         // norsk mobil/telefon
    if (/^\+[1-9]\d{7,14}$/.test(s)) return true;          // utenlandsk nummer med landkode
    return false;
  }
  function postcodeValid(v) { return /^\d{4}$/.test(String(v || "").trim()); }

  /* ---------------- pris, avgift og sum ---------------- */

  function feeAmount() {
    if (state.mode !== "other") return 0;
    var p = state.current;
    var f = p && typeof p.kit_fee === "number" ? p.kit_fee : parseFloat(p && p.kit_fee);
    return isFinite(f) && f >= 0 ? f : (CFG.kitFeeDefault || 0);
  }
  // Summen som faktisk skal betales: pakkepris (eller kupongens nye total) pluss avgift for prøvesett hjem.
  function payable() {
    var p = state.current;
    if (!p) return 0;
    var base = (state.coupon && typeof state.coupon.total === "number") ? state.coupon.total : p.price;
    return base + feeAmount();
  }

  function render() {
    var p = state.current;
    if (!p) return;
    var name = gaItemName(p.slug);
    try { localStorage.setItem("niptco_pkg", JSON.stringify({ slug: p.slug, name: name, price: p.price })); } catch (e) {}
    var due = payable();
    els.pkgName.textContent = name;
    els.pkgPrice.textContent = kr(p.price);
    els.sumName.textContent = "NIPT " + name;
    els.sumSub.textContent = kr(p.price);
    els.sumTotal.textContent = kr(due);
    els.payLabel.textContent = "Betal " + kr(due);
    var fee = feeAmount();
    els.feeRow.hidden = !(state.mode === "other" && fee > 0);
    els.feeAmount.textContent = kr(fee);
    els.noFeeRow.hidden = state.mode !== "stromstad";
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

  /* ---------------- rabattkode ---------------- */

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
    if (!code) { couponMsg("Skriv inn en rabattkode."); return; }
    if (!CFG.coupon) { couponMsg("Rabattkoder kan ikke kontrolleres akkurat nå."); return; }
    els.cpApply.disabled = true;
    couponMsg("Kontrollerer…");
    postJSON(CFG.coupon, {
      market: "NO",
      package_slug: state.current.slug,
      coupon: code,
      email: (els.form.elements.email && els.form.elements.email.value.trim()) || ""
    }).then(function (data) {
      els.cpApply.disabled = false;
      if (!data) { couponMsg("Kunne ikke kontrollere koden. Prøv igjen."); return; }
      if (!data.ok) {
        state.coupon = null;
        couponMsg(data.message || "Koden kunne ikke brukes.");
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
      couponMsg("Kunne ikke kontrollere koden. Prøv igjen.");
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
          if (state.coupon) clearCoupon();   // rabatten er regnet ut for en bestemt pakke
          niptcoStat("select_item", p.slug);
        }
        state.current = p;
        render();
      });
      els.switchOpts.appendChild(b);
    });
  }

  /* Stripes offisielle Klarna-melding. Teksten kommer uendret fra Klarna. Av/på: wp option update niptco_klarna_msg 0|1. */
  var klarnaMsgEl = null, klarnaMsgAmount = 0;
  function mountKlarnaMessaging(amountNok) {
    if (!CFG.klarnaMsg) return;
    var host = document.getElementById("niptco-klarna-msg");
    var amount = cents(amountNok);
    if (!host || !amount || amount === klarnaMsgAmount) return;
    try {
      if (klarnaMsgEl) { klarnaMsgEl.destroy(); klarnaMsgEl = null; }
      var msgElements = stripe.elements({
        locale: "nb",
        appearance: { variables: {
          fontFamily: "'Inter', 'Helvetica Neue', -apple-system, BlinkMacSystemFont, sans-serif",
          colorText: "#21243b", colorTextSecondary: "#736c66", fontSizeBase: "14px"
        } }
      });
      klarnaMsgEl = msgElements.create("paymentMethodMessaging", {
        amount: amount, currency: "NOK", countryCode: "NO", paymentMethodTypes: ["klarna"]
      });
      klarnaMsgEl.mount(host);
      klarnaMsgAmount = amount;
    } catch (e) { /* ingen melding vises, kassen påvirkes ikke */ }
  }

  function mountPaymentElement() {
    elements = stripe.elements({
      mode: "payment",
      amount: cents(state.current.price),
      currency: "nok",
      locale: "nb",
      paymentMethodTypes: ["card", "klarna"],
      appearance: appearance,
      fonts: [{ cssSrc: window.location.origin + "/wp-content/themes/niptonline/assets/fonts/fonts.css" }]
    });
    paymentElement = elements.create("payment", {
      layout: { type: "accordion", defaultCollapsed: false, radios: true, spacedAccordionItems: true },
      fields: { billingDetails: { address: "never", name: "never", email: "never", phone: "never" } }
    });
    paymentElement.mount(els.peMount);
    var skel = document.getElementById("niptco-pe-skel");
    function hideSkel() { if (skel) { skel.hidden = true; } }
    paymentElement.on("ready", hideSkel);
    setTimeout(hideSkel, 10000);
    paymentElement.on("change", function (e) {
      state.peComplete = !!e.complete;
      els.peErrors.textContent = "";
    });
  }

  /* ---------------- klinikkvalg ---------------- */

  var CLINICS = (CFG.clinics || []).filter(function (c) { return c && c.id && c.n; });
  var PCTABLE = null;          // postnummer -> [lat, lng], lastes første gang et postnummer skrives
  var userPoint = null;        // [lat, lng] for postnummeret, bare i nettleseren
  var BOOK_LABEL = { "Drop-in": "Drop-in", "Tidsbokning": "Timebestilling" };

  function haversineKm(a, b) {
    var R = 6371, rad = Math.PI / 180;
    var dLat = (b[0] - a[0]) * rad, dLng = (b[1] - a[1]) * rad;
    var x = Math.sin(dLat / 2) * Math.sin(dLat / 2) + Math.cos(a[0] * rad) * Math.cos(b[0] * rad) * Math.sin(dLng / 2) * Math.sin(dLng / 2);
    return 2 * R * Math.asin(Math.sqrt(x));
  }
  function distText(km) {
    if (km == null) return "";
    var v = km >= 20 ? Math.round(km / 5) * 5 : Math.round(km);
    return "ca. " + v + " km";
  }
  function clinicKm(c) { return (userPoint && c.la != null && c.lo != null) ? haversineKm(userPoint, [c.la, c.lo]) : null; }

  function orderedOrts() {
    var byOrt = {};
    CLINICS.forEach(function (c) { var o = c.o || "Øvrige"; (byOrt[o] = byOrt[o] || []).push(c); });
    var prio = (CFG.priorityOrts || []).filter(function (o) { return byOrt[o]; });
    var rest = Object.keys(byOrt).filter(function (o) { return prio.indexOf(o) < 0; }).sort(function (a, b) { return a.localeCompare(b, "sv"); });
    return { byOrt: byOrt, list: prio.concat(rest) };
  }
  var ORTS = orderedOrts();

  function nearestKm(list) {
    var best = null;
    list.forEach(function (c) { var k = clinicKm(c); if (k != null && (best == null || k < best)) best = k; });
    return best;
  }

  function buildOrtSelect() {
    var keep = els.ort.value;
    els.ort.innerHTML = "";
    var first = document.createElement("option");
    first.value = ""; first.textContent = "Velg by";
    els.ort.appendChild(first);
    ORTS.list.forEach(function (o) {
      var op = document.createElement("option");
      op.value = o;
      var d = distText(nearestKm(ORTS.byOrt[o]));
      op.textContent = o + " (" + ORTS.byOrt[o].length + (ORTS.byOrt[o].length === 1 ? " sted" : " steder") + (d ? ", " + d : "") + ")";
      els.ort.appendChild(op);
    });
    if (keep && ORTS.byOrt[keep]) els.ort.value = keep;
  }

  function buildClinicSelect() {
    var o = els.ort.value, keep = els.clinicSel.value;
    els.clinicSel.innerHTML = "";
    var first = document.createElement("option");
    first.value = "";
    if (!o) { first.textContent = "Velg først by"; els.clinicSel.appendChild(first); els.clinicSel.disabled = true; return; }
    first.textContent = "Velg klinikk";
    els.clinicSel.appendChild(first);
    var list = (ORTS.byOrt[o] || []).slice().sort(function (a, b) {
      var ka = clinicKm(a), kb = clinicKm(b);
      if (ka != null && kb != null && ka !== kb) return ka - kb;
      return a.n.localeCompare(b.n, "sv");
    });
    list.forEach(function (c) {
      var op = document.createElement("option");
      op.value = c.id;
      var d = distText(clinicKm(c));
      op.textContent = c.n + (d ? " (" + d + ")" : "");
      els.clinicSel.appendChild(op);
    });
    els.clinicSel.disabled = false;
    if (keep && list.some(function (c) { return c.id === keep; })) els.clinicSel.value = keep;
    else if (list.length === 1) els.clinicSel.value = list[0].id;
  }

  function enc(s) { return encodeURIComponent(s); }
  function originText() {
    var f = els.form.elements;
    var a = f.address_1.value.trim(), z = f.postcode.value.trim(), c = f.city.value.trim();
    return (a && z && c) ? (a + ", " + z + " " + c + ", Norge") : "";
  }
  function routeUrl(destText) {
    var origin = originText();
    return "https://www.google.com/maps/dir/?api=1&travelmode=driving&destination=" + enc(destText) + (origin ? "&origin=" + enc(origin) : "");
  }
  function mapUrl(id) {
    var base = CFG.mapUrl || "/";
    return base + (base.indexOf("?") < 0 ? "?" : "&") + "klinik=" + enc(id) + "#provio-map";
  }
  function el(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text != null) e.textContent = text;
    return e;
  }
  function linkBtn(href, text) {
    var a = el("a", "niptco-link-btn", text);
    a.href = href; a.target = "_blank"; a.rel = "noopener";
    return a;
  }

  function renderClinicCard() {
    var c = state.clinic;
    els.clinicCard.innerHTML = "";
    if (!c) { els.clinicCard.hidden = true; return; }
    els.clinicCard.hidden = false;
    els.clinicCard.appendChild(el("div", "niptco-cc-name", c.n));
    var addr = [c.a, [c.z, c.o].filter(Boolean).join(" ")].filter(Boolean).join(", ");
    if (addr) els.clinicCard.appendChild(el("div", "niptco-cc-addr", addr));
    var km = clinicKm(c);
    if (km != null) els.clinicCard.appendChild(el("div", "niptco-cc-dist", distText(km) + " i luftlinje fra postnummeret ditt"));
    if (c.b && c.b.length) {
      var badges = el("div", "niptco-cc-badges");
      c.b.forEach(function (b) { badges.appendChild(el("span", "niptco-badge", BOOK_LABEL[b] || b)); });
      els.clinicCard.appendChild(badges);
    }
    var acts = el("div", "niptco-cc-actions");
    acts.appendChild(linkBtn(mapUrl(c.id), "Åpningstider og booking (åpner kartet i ny fane)"));
    var dest = c.a ? (c.a + ", " + [c.z, c.o].filter(Boolean).join(" ") + ", Sverige") : (c.la != null ? c.la + "," + c.lo : c.n + ", " + c.o + ", Sverige");
    acts.appendChild(linkBtn(routeUrl(dest), "Veibeskrivelse (åpner Google Maps i ny fane)"));
    els.clinicCard.appendChild(acts);
    if (originText()) els.clinicCard.appendChild(el("p", "niptco-hint", "Når du klikker på «Veibeskrivelse», sendes adressen din til Google Maps."));
  }

  function renderStromstadCard() {
    var S = CFG.stromstad || {};
    els.stromCard.innerHTML = "";
    els.stromCard.appendChild(el("div", "niptco-cc-name", "Klinikken i Strömstad"));
    els.stromCard.appendChild(el("div", "niptco-cc-addr", "Prøvetaking bare på mandager."));
    if (S.address) els.stromCard.appendChild(el("div", "niptco-cc-addr", S.address));
    var acts = el("div", "niptco-cc-actions");
    if (S.bookingUrl) acts.appendChild(linkBtn(S.bookingUrl, "Bestill time (åpner i ny fane)"));
    if (S.address) acts.appendChild(linkBtn(routeUrl(S.address + ", Strömstad, Sverige"), "Veibeskrivelse (åpner Google Maps i ny fane)"));
    if (acts.childNodes.length) els.stromCard.appendChild(acts);
    if (S.address && originText()) els.stromCard.appendChild(el("p", "niptco-hint", "Når du klikker på «Veibeskrivelse», sendes adressen din til Google Maps."));
  }

  function refreshClinicUI() {
    buildOrtSelect();
    buildClinicSelect();
    var S = CFG.stromstad || {};
    var kmS = (userPoint && S.lat != null) ? haversineKm(userPoint, [S.lat, S.lng]) : null;
    els.distStrom.textContent = kmS != null ? "· " + distText(kmS) : "";
    els.distNote.hidden = !userPoint;
    state.clinic = CLINICS.filter(function (c) { return c.id === els.clinicSel.value; })[0] || null;
    renderClinicCard();
    renderStromstadCard();
    updateClinicVisibility();
  }

  function updateClinicVisibility() {
    els.stromCard.hidden = state.mode !== "stromstad";
    els.otherCard.hidden = state.mode !== "other";
    var chosen = state.mode === "stromstad" || (state.mode === "other" && !!state.clinic);
    els.bh.hidden = !chosen || !!CFG.fixedClinic; // skjult kasse: ingen önskemålsruta, tiden är redan avstämd med patienten
    els.bwWrap.hidden = !(chosen && els.bhCheck.checked);
    render();
  }

  function loadPostcodes() {
    if (PCTABLE !== null || !CFG.postcodesUrl) return Promise.resolve();
    return fetch(CFG.postcodesUrl, { credentials: "omit" }).then(function (r) { return r.json(); })
      .then(function (t) { PCTABLE = t || {}; }).catch(function () { PCTABLE = {}; });
  }
  function onZipChange() {
    var z = els.form.elements.postcode.value.trim();
    if (!/^\d{4}$/.test(z)) { userPoint = null; refreshClinicUI(); return; }
    loadPostcodes().then(function () {
      var p = PCTABLE && PCTABLE[z];
      userPoint = p ? [p[0], p[1]] : null;
      refreshClinicUI();
    });
  }

  function bindClinic() {
    Array.prototype.forEach.call(els.form.querySelectorAll('input[name="clinic_mode"]'), function (r) {
      r.addEventListener("change", function () {
        state.mode = r.value;
        clearMsg("clinic");
        updateClinicVisibility();
      });
    });
    els.ort.addEventListener("change", function () {
      buildClinicSelect();
      state.clinic = CLINICS.filter(function (c) { return c.id === els.clinicSel.value; })[0] || null;
      renderClinicCard();
      updateClinicVisibility();
    });
    els.clinicSel.addEventListener("change", function () {
      state.clinic = CLINICS.filter(function (c) { return c.id === els.clinicSel.value; })[0] || null;
      renderClinicCard();
      updateClinicVisibility();
    });
    els.bhCheck.addEventListener("change", updateClinicVisibility);
    ["address_1", "postcode", "city"].forEach(function (n) {
      var inp = els.form.elements[n];
      inp.addEventListener("input", function () {
        if (n === "postcode") onZipChange();
        else { renderClinicCard(); renderStromstadCard(); }
      });
      if (n !== "postcode") inp.addEventListener("change", function () { renderClinicCard(); renderStromstadCard(); });
    });
    refreshClinicUI();
  }

  /* ---------------- validering ---------------- */

  var REQUIRED_LABEL = {
    first_name: "Fyll inn fornavn",
    last_name:  "Fyll inn etternavn",
    email:      "Fyll inn e-postadressen din",
    phone:      "Fyll inn mobilnummeret ditt",
    address_1:  "Fyll inn gateadresse",
    postcode:   "Fyll inn postnummer",
    city:       "Fyll inn poststed",
    pnr:        "Fyll inn fødselsnummer",
    pnr_repeat: "Gjenta fødselsnummeret"
  };

  function validate() {
    var f = els.form.elements, errs = {};
    Object.keys(REQUIRED_LABEL).forEach(function (name) {
      if (!f[name] || !String(f[name].value).trim()) errs[name] = REQUIRED_LABEL[name];
    });
    if (!errs.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(f.email.value.trim())) errs.email = "Kontroller e-postadressen";
    if (!errs.phone && !phoneValid(f.phone.value)) errs.phone = "Oppgi mobilnummeret med landkode, for eksempel +47 412 34 567";
    if (!errs.postcode && !postcodeValid(f.postcode.value)) errs.postcode = "Postnummeret har 4 siffer";
    if (!errs.pnr && !fnrValid(f.pnr.value)) errs.pnr = "Ugyldig fødselsnummer. Oppgi 11 siffer (DDMMÅÅXXXXX).";
    if (!errs.pnr && !errs.pnr_repeat && fnrDigits(f.pnr.value) !== fnrDigits(f.pnr_repeat.value)) errs.pnr_repeat = "Fødselsnumrene er ikke like";
    if (!state.mode) errs.clinic = "Velg klinikk";
    else if (state.mode === "other" && !state.clinic) errs.clinic = "Velg by og klinikk";
    if (!f.reveal_sex || !f.reveal_sex.value) errs.reveal_sex = "Velg Ja eller Nei";
    if (!els.langSv.checked && !els.langEn.checked) errs.report_lang = "Velg språk for prøvesvaret (svensk eller engelsk)";
    if (!els.svAck.checked) errs.sv_ack = "Du må bekrefte at prøven må tas i Sverige for å fortsette";
    if (!els.agree.checked) errs.agree = "Du må godta vilkårene for å fortsette";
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
    Object.keys(REQUIRED_LABEL).concat(["reveal_sex", "report_lang", "sv_ack", "agree", "clinic"]).forEach(function (name) { setMsg(name, errs[name] || ""); });
  }
  function focusFirst(errs) {
    var order = ["first_name", "last_name", "email", "phone", "pnr", "pnr_repeat", "address_1", "postcode", "city", "clinic", "reveal_sex", "report_lang", "sv_ack", "agree"];
    for (var i = 0; i < order.length; i++) {
      if (errs[order[i]]) {
        var t = order[i] === "report_lang" ? els.langSv
              : order[i] === "sv_ack" ? els.svAck
              : order[i] === "agree" ? els.agree
              : order[i] === "reveal_sex" ? els.form.querySelector('[name="reveal_sex"]')
              : order[i] === "clinic" ? (state.mode === "other" ? els.ort : els.form.querySelector('[name="clinic_mode"]'))
              : els.form.elements[order[i]];
        if (t && t.focus) { t.focus(); if (t.scrollIntoView) t.scrollIntoView({ behavior: "smooth", block: "center" }); }
        return;
      }
    }
  }

  // Mykt varsel: fødselsnummer med lesbar dato, men feil kontrollsiffer. Stopper ikke bestillingen.
  function softPnrCheck() {
    var v = els.form.elements.pnr.value;
    var msg = (fnrValid(v) && !fnrChecksumOk(v)) ? "Kontroller at fødselsnummeret er riktig skrevet. Du kan likevel gå videre." : "";
    var m = root.querySelector('.niptco-msg[data-msg="pnr_soft"]');
    if (m) m.textContent = msg;
  }

  function fieldVals() {
    var f = els.form.elements;
    return {
      first_name: f.first_name.value.trim(), last_name: f.last_name.value.trim(),
      email: f.email.value.trim(), phone: f.phone.value.trim(),
      address_1: f.address_1.value.trim(), address_2: f.address_2.value.trim(),
      postcode: f.postcode.value.trim(), city: f.city.value.trim(),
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
      method: "POST", credentials: "same-origin",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(body), signal: ctrl.signal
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
    var cl = state.mode === "other" && state.clinic ? state.clinic : null;

    elements.submit().then(function (sub) {
      if (sub.error) throw new Error(sub.error.message);
      niptcoStat("add_payment_info", state.current.slug);
      // 1. Serveren oppretter bestillingen og Stripe PaymentIntent. Beløpet regnes alltid om på serveren.
      return postJSON(CFG.checkout, {
        market: "NO",
        package_slug: state.current.slug,
        first_name: vals.first_name, last_name: vals.last_name,
        email: vals.email, phone: vals.phone,
        address_1: vals.address_1, address_2: vals.address_2,
        postcode: vals.postcode, city: vals.city,
        personnummer: vals.personnummer,
        reveal_sex: (els.form.elements.reveal_sex && els.form.elements.reveal_sex.value) || "no",
        extra_info: (els.form.elements.extra_info && els.form.elements.extra_info.value.trim()) || "",
        clinic_mode: state.mode,
        clinic_id: cl ? cl.id : "", clinic_name: cl ? cl.n : "", clinic_ort: cl ? (cl.o || "") : "",
        report_lang: els.langEn.checked && !els.langSv.checked ? "en" : (els.langSv.checked ? "sv" : ""),
        booking_help: els.bhCheck.checked ? "1" : "",
        booking_wishes: els.bhCheck.checked ? (els.form.elements.booking_wishes.value.trim()) : "",
        coupon: (state.coupon && state.coupon.code) || ""
      });
    }).then(function (data) {
      if (!data) throw new Error("Uventet svar fra serveren. Prøv igjen.");
      if (!data.ok || !data.client_secret) throw new Error(data.message || "Kunne ikke starte betalingen.");

      tackReturn.searchParams.set("order", data.order_id);
      tackReturn.searchParams.set("key", data.order_key);

      // 2. Nettleseren bekrefter betalingen. Kort: på siden (+ 3DS). Klarna: videresending og tilbake til return_url.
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
                line1: vals.address_1, line2: vals.address_2 || "",
                postal_code: vals.postcode, city: vals.city, state: "", country: "NO"
              }
            }
          }
        },
        redirect: "if_required"
      }).then(function (res) {
        if (res.error) throw new Error(res.error.message || "Betalingen kunne ikke fullføres.");
        goTack(tackReturn.searchParams.get("order"), tackReturn.searchParams.get("key"));
      });
    }).catch(function (err) {
      els.overlay.hidden = true;
      els.pay.disabled = false;
      var msg = (err && err.name === "AbortError")
        ? "Betalingen tok for lang tid. Sjekk nettforbindelsen og prøv igjen."
        : (err && err.message ? err.message : "Noe gikk galt. Prøv igjen om litt.");
      showError(msg);
    });
  }

  function clearOnEdit(e) {
    if (e.target && e.target.name) {
      clearMsg(e.target.name);
      if (e.target.name === "pnr") softPnrCheck();
    }
  }
  els.form.addEventListener("input", clearOnEdit);
  els.form.addEventListener("change", clearOnEdit);
  // Språk på prøvesvaret: två kryssruter, men bara ett språk kan gälla. Att kryssa den ena avkryssar den andra.
  [els.langSv, els.langEn].forEach(function (box) {
    box.addEventListener("change", function () {
      if (box.checked) (box === els.langSv ? els.langEn : els.langSv).checked = false;
      clearMsg("report_lang");
    });
  });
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
    if (Object.keys(errs).length) { focusFirst(errs); return; }
    if (!state.current) { showError("Velg en pakke først."); return; }
    runCheckout();
  });

  var pkgs = (CFG.packages || []).filter(function (p) { return p.active; });
  if (!pkgs.length) {
    showError("Kunne ikke hente pakkene akkurat nå. Last inn siden på nytt eller prøv igjen om litt.");
    return;
  }
  state.packages = pkgs;
  var want = new URLSearchParams(window.location.search).get("paket");
  var saved = null;
  try { saved = JSON.parse(localStorage.getItem("niptco_pkg") || "null"); } catch (e) {}
  if (!want && saved && saved.slug) want = saved.slug;
  state.current =
    pkgs.filter(function (p) { return p.slug === want; })[0] ||
    pkgs.filter(function (p) { return p.slug === "pro"; })[0] ||
    pkgs[0];
  buildSwitcher();
  mountPaymentElement();
  bindClinic();
  // Skjult kasse (/no/kassa/): klinikken er fast, Strömstad, og vi bestiller tiden. Valget og kryssruten er skjult men fylles i,
  // så serveren får samme data som ved vanlig valg (klinikk Strömstad + hjelp med timebestilling).
  if (CFG.fixedClinic === "stromstad") {
    var fr = els.form.querySelector('input[name="clinic_mode"][value="stromstad"]');
    if (fr) fr.checked = true;
    state.mode = "stromstad";
    els.bhCheck.checked = true;
    ["niptco-bh-consent", "niptco-bh-hint"].forEach(function (id) { var e = document.getElementById(id); if (e) e.hidden = true; });
    updateClinicVisibility();
  }
  render();

  niptcoStat("begin_checkout", state.current.slug);

  if (els.pkgClear) {
    els.pkgClear.addEventListener("click", function () {
      try { localStorage.removeItem("niptco_pkg"); } catch (e) {}
      try { document.documentElement.classList.remove("has-nipt-pkg"); } catch (e) {}
      window.location.href = "/#priser";
    });
  }

  els.pay.disabled = false; // knappen er alltid klikkbar; validering skjer ved innsending
})();

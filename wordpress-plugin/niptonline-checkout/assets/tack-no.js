/* niptonline.no – /tack (norsk). Pollar mbp/v1/niptonline/order-status via niptonline.no. Kopi av tack.js med norsk ordrenummer. */
(function () {
  "use strict";
  var CFG = window.NIPTCO || {};
  var root = document.getElementById("niptco-tack");
  if (!root || !CFG.orderStatus) return;

  // Städa ev. sparad varukorgs-token (kassan använder en färsk per köp) och
  // det ihågkomna provpaketet, så sajtens CTA:er går tillbaka till "Beställ".
  try { sessionStorage.removeItem("niptco_cart_token"); } catch (e) {}
  try { localStorage.removeItem("niptco_pkg"); } catch (e) {}
  try { document.documentElement.classList.remove("has-nipt-pkg"); } catch (e) {}

  // Ingen spårning alls på /tack (ägarbeslut) – köpstatistik hämtas ur
  // WooCommerce-ordrarna på servern.

  var params = new URLSearchParams(window.location.search);
  var orderId = params.get("order");
  var orderKey = params.get("key");

  var views = {};
  Array.prototype.forEach.call(root.querySelectorAll(".niptco-tack-view"), function (v) {
    views[v.getAttribute("data-view")] = v;
  });

  function show(name) {
    Object.keys(views).forEach(function (k) { views[k].hidden = (k !== name); });
    root.setAttribute("data-state", name);
  }

  function paid(data) {
    var oNo = document.getElementById("niptco-tack-order");
    if (data && data.order_number) {
      oNo.textContent = "Ordrenummer  NOR-" + data.order_number;
      oNo.hidden = false;
    }
    show("paid");
  }

  if (!orderId || !orderKey) { show("error"); return; }

  var tries = 0;
  var maxTries = 14;        // ~14 * 3s ≈ 42s
  var intervalMs = 3000;

  function poll() {
    tries++;
    var url = CFG.orderStatus + "?order=" +
      encodeURIComponent(orderId) + "&key=" + encodeURIComponent(orderKey);

    fetch(url, { method: "GET", credentials: "same-origin" })
      .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, status: r.status, data: d }; }); })
      .then(function (res) {
        if (res.status === 404) { show("error"); return; }
        if (!res.ok || !res.data) {
          if (tries < maxTries) { setTimeout(poll, intervalMs); } else { show("pending"); }
          return;
        }
        if (res.data.paid) { paid(res.data); return; }
        // Avbruten/misslyckad betalning (t.ex. stängd Klarna) – visa fel-vyn,
        // inte "betalningen behandlas fortfarande".
        if (res.data.status === "failed" || res.data.status === "cancelled") { show("error"); return; }
        if (tries < maxTries) {
          if (root.getAttribute("data-state") === "loading" && tries > 2) show("pending");
          setTimeout(poll, intervalMs);
        } else {
          show("pending");
        }
      })
      .catch(function () {
        if (tries < maxTries) { setTimeout(poll, intervalMs); } else { show("pending"); }
      });
  }

  poll();
})();

import base64, re, pathlib

BASE = pathlib.Path(__file__).parent
ASSETS = BASE / "generated-assets"
MAIN = BASE / "Main.dc.html"
OUT = BASE / "om-oss.html"

HOME_URL = "https://claude.ai/code/artifact/e97ead75-1ad8-44b6-8b19-c12db9a3d309"
OM_NIPT_URL = "https://claude.ai/code/artifact/94ffca0b-c9de-4ce2-8e6a-13ff03d46365"
SA_GAR_URL = "https://claude.ai/code/artifact/8d4765d5-9422-4613-941b-6ae4d7f011f6"
VANLIGA_FRAGOR_URL = "https://claude.ai/code/artifact/79077cce-1c7c-43de-b6ed-7fe36133b511"
TESTNIVAER_URL = "https://claude.ai/code/artifact/bd6babc8-6897-4cbd-9d54-5b0db2595be8"

def b64(path, mime):
    return f"data:{mime};base64,{base64.b64encode(path.read_bytes()).decode('ascii')}"

logo = b64(ASSETS / "niptonline-logo.png", "image/png")

src = MAIN.read_text(encoding="utf-8")
style_block = re.search(r"<style>(.*?)</style>", src, re.S).group(1)

page = f"""<!doctype html>
<html lang="sv">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Om oss — niptonline.se</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Lora:wght@500;600&family=Manrope:wght@400;500;600;700&display=swap">
<style>{style_block}
</style>
</head>
<body>
<div style="background:var(--cream);">

  <!-- HEADER -->
  <header style="border-bottom:1px solid var(--mist);">
    <div class="wrap" style="display:flex;align-items:center;justify-content:space-between;height:92px;">
      <a href="{HOME_URL}"><img src="{logo}" alt="niptonline.se" style="height:62px;width:auto;display:block;"></a>
      <nav class="nav-links" style="display:flex;align-items:center;gap:30px;">
        <a class="nav-link" href="#" style="opacity:1;font-weight:700;">Om oss</a>
        <a class="nav-link" href="{OM_NIPT_URL}">Om NIPT</a>
        <a class="nav-link" href="{SA_GAR_URL}">Så går det till</a>
        <a class="nav-link" href="{HOME_URL}">Priser</a>
        <a class="nav-link" href="{VANLIGA_FRAGOR_URL}">Vanliga frågor</a>
      </nav>
      <a href="{HOME_URL}" class="pill-btn pill-rose" style="font-size:13px;padding:13px 22px;">Beställ ditt test</a>
    </div>
  </header>

  <!-- HERO -->
  <section style="padding:76px 0 60px;text-align:center;">
    <div class="wrap" style="max-width:680px;margin:0 auto;">
      <div class="eyebrow hero-anim-1" style="justify-content:center;display:flex;margin-bottom:20px;">Om oss</div>
      <h1 class="display-h hero-anim-2" style="font-size:44px;line-height:1.15;letter-spacing:-0.01em;">
        Tillgänglig fosterdiagnostik, oavsett var du bor
      </h1>
      <p class="hero-anim-3" style="margin-top:20px;font-size:17px;line-height:1.6;">
        Vi är helt digitala — så att kvinnor i hela Sverige, även på mindre orter, ska ha tillgång till samma avancerade undersökningsmetoder.
      </p>
    </div>
  </section>

  <!-- MISSION -->
  <section style="padding:0 0 80px;">
    <div class="wrap" style="max-width:680px;margin:0 auto;text-align:center;">
      <p class="reveal" style="font-size:16px;line-height:1.7;">niptonline.se finns för att NIPT inte ska vara en fråga om var du bor. Genom att vara en helt digital tjänst kan vi göra ett av de mest tillförlitliga fosterdiagnostiska screeningtesten tillgängligt för gravida i hela landet — inte bara i storstäderna.</p>
    </div>
  </section>

  <!-- HOW IT WORKS, DIGITALLY -->
  <section style="background:var(--blush);padding:80px 0;">
    <div class="wrap" style="max-width:760px;margin:0 auto;">
      <div class="eyebrow reveal" style="margin-bottom:16px;">Så fungerar vår digitala modell</div>
      <h2 class="heading-lg reveal" style="font-size:30px;line-height:1.25;margin-bottom:32px;max-width:520px;">Ingen väntelista, ingen resa till en storstadsklinik</h2>
      <div class="reveal" style="display:flex;flex-direction:column;gap:20px;">
        <p style="font-size:15px;line-height:1.7;">Du beställer ditt provkit hos oss och det skickas hem till dig, var du än bor. Sedan väljer du valfritt provtagningsställe ur vår lista med samarbetande kliniker.</p>
        <p style="font-size:15px;line-height:1.7;">Hittar du inget provtagningsställe nära dig går det också bra att be din lokala vårdcentral hjälpa till — allt du behöver för provtagningen finns redan i paketet.</p>
      </div>
    </div>
  </section>

  <!-- WHY US -->
  <section style="padding:80px 0;">
    <div class="wrap">
      <div class="eyebrow reveal" style="justify-content:center;display:flex;margin-bottom:18px;">Varför niptonline.se</div>
      <h2 class="heading-lg reveal" style="font-size:32px;line-height:1.2;text-align:center;margin-bottom:52px;">Byggda för att vara tillgängliga</h2>
      <div class="usp-grid reveal" style="display:grid;grid-template-columns:repeat(4,1fr);gap:32px;text-align:center;">
        <div>
          <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);">Helt digitalt</h3>
          <p style="margin-top:8px;font-size:13px;line-height:1.5;">Beställ, boka provtagning och få ditt svar — utan att någonsin besöka ett kontor.</p>
        </div>
        <div>
          <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);">Tillgängligt i hela Sverige</h3>
          <p style="margin-top:8px;font-size:13px;line-height:1.5;">Oavsett var du bor kan du beställa ditt provkit och hitta en plats att provta dig på.</p>
        </div>
        <div>
          <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);">Ackrediterat laboratorium</h3>
          <p style="margin-top:8px;font-size:13px;line-height:1.5;">Analyseras i vårt eget ackrediterade laboratorium i Göteborg.</p>
        </div>
        <div>
          <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);">Personlig support</h3>
          <p style="margin-top:8px;font-size:13px;line-height:1.5;">Våra rådgivare finns här för dig genom hela processen.</p>
        </div>
      </div>
    </div>
  </section>

  <!-- CONTACT -->
  <section style="background:var(--rose-deep);padding:90px 0;">
    <div class="wrap" style="text-align:center;max-width:560px;margin:0 auto;">
      <div class="eyebrow" style="color:var(--rose-pale);margin-bottom:18px;justify-content:center;display:flex;">Kontakt</div>
      <h2 style="font-size:32px;line-height:1.2;color:var(--white);">Vi finns här för dig</h2>
      <p style="margin-top:18px;font-size:16px;line-height:1.6;color:rgba(255,255,255,0.82);">Har du frågor om testet, din beställning eller något annat? Hör av dig till oss på e-post — vi svarar alltid inom 24 timmar.</p>
      <a href="mailto:info@niptonline.se" class="pill-btn pill-white" style="margin-top:30px;">info@niptonline.se</a>
    </div>
  </section>

  <!-- FOOTER -->
  <footer style="background:var(--ink);padding:64px 0 32px;">
    <div class="wrap footer-grid" style="display:grid;grid-template-columns:1.3fr 1fr 1fr 1fr;gap:40px;">
      <div>
        <img src="{logo}" alt="niptonline.se" style="height:58px;width:auto;display:block;margin-bottom:16px;">
        <p style="font-size:13px;line-height:1.6;color:rgba(255,255,255,0.55);max-width:280px;">Trygg och tillgänglig NIPT-testning för gravida i hela Sverige, analyserad i vårt ackrediterade laboratorium i Göteborg.</p>
      </div>
      <div>
        <div class="eyebrow" style="color:rgba(255,255,255,0.4);margin-bottom:16px;">Tjänsten</div>
        <div style="display:flex;flex-direction:column;gap:11px;">
          <a href="{SA_GAR_URL}" style="font-size:13px;color:rgba(255,255,255,0.75);">Så går det till</a>
          <a href="{HOME_URL}#priser" style="font-size:13px;color:rgba(255,255,255,0.75);">Provpaket &amp; pris</a>
          <a href="{TESTNIVAER_URL}" style="font-size:13px;color:rgba(255,255,255,0.75);">Jämför provpaket</a>
          <a href="{VANLIGA_FRAGOR_URL}" style="font-size:13px;color:rgba(255,255,255,0.75);">Vanliga frågor</a>
        </div>
      </div>
      <div>
        <div class="eyebrow" style="color:rgba(255,255,255,0.4);margin-bottom:16px;">Om oss</div>
        <div style="display:flex;flex-direction:column;gap:11px;">
          <a href="#" style="font-size:13px;color:rgba(255,255,255,0.75);">Om oss</a>
          <a href="{OM_NIPT_URL}" style="font-size:13px;color:rgba(255,255,255,0.75);">Om NIPT</a>
          <a href="#" style="font-size:13px;color:rgba(255,255,255,0.75);">Integritetspolicy</a>
          <a href="#" style="font-size:13px;color:rgba(255,255,255,0.75);">Villkor</a>
        </div>
      </div>
      <div>
        <div class="eyebrow" style="color:rgba(255,255,255,0.4);margin-bottom:16px;">Kontakt</div>
        <div style="display:flex;flex-direction:column;gap:11px;">
          <a href="mailto:info@niptonline.se" style="font-size:13px;color:rgba(255,255,255,0.75);">info@niptonline.se</a>
        </div>
      </div>
    </div>
    <div class="wrap" style="margin-top:48px;padding-top:20px;border-top:1px solid rgba(255,255,255,0.1);">
      <p style="font-size:12px;color:rgba(255,255,255,0.4);">© 2026 niptonline.se. Alla rättigheter förbehållna.</p>
    </div>
  </footer>

  <div id="mobile-sticky-cta">
    <a href="{HOME_URL}#priser" class="pill-btn pill-rose" style="width:100%;justify-content:center;">Beställ NIPT-paket</a>
  </div>

</div>
<script>
  (function() {{
    var bar = document.getElementById('mobile-sticky-cta');
    if (bar) {{
      var footerEl = document.querySelector('footer');
      var footerVisible = false;
      var updateCta = function() {{
        var shouldShow = window.scrollY > 400 && !footerVisible;
        bar.classList.toggle('visible', shouldShow);
      }};
      if (footerEl) {{
        var fObserver = new IntersectionObserver(function(entries) {{
          entries.forEach(function(entry) {{ footerVisible = entry.isIntersecting; updateCta(); }});
        }}, {{ threshold: 0 }});
        fObserver.observe(footerEl);
      }}
      window.addEventListener('scroll', updateCta, {{ passive: true }});
      updateCta();
    }}
  }})();

  var observer = new IntersectionObserver(function(entries) {{
    entries.forEach(function(entry) {{
      if (entry.isIntersecting) {{
        entry.target.classList.add('in-view');
        observer.unobserve(entry.target);
      }}
    }});
  }}, {{ threshold: 0.12, rootMargin: '0px 0px -60px 0px' }});
  document.querySelectorAll('.reveal').forEach(function(el) {{ observer.observe(el); }});
</script>
</body>
</html>
"""

OUT.write_text(page, encoding="utf-8")
print("wrote", OUT, len(page.encode("utf-8")), "bytes")

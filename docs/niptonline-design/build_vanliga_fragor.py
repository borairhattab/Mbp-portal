import base64, re, pathlib, json

BASE = pathlib.Path(__file__).parent
ASSETS = BASE / "generated-assets"
MAIN = BASE / "Main.dc.html"
OUT = BASE / "vanliga-fragor.html"

HOME_URL = "https://claude.ai/code/artifact/e97ead75-1ad8-44b6-8b19-c12db9a3d309"
OM_NIPT_URL = "https://claude.ai/code/artifact/94ffca0b-c9de-4ce2-8e6a-13ff03d46365"
SA_GAR_URL = "https://claude.ai/code/artifact/8d4765d5-9422-4613-941b-6ae4d7f011f6"
OM_OSS_URL = "https://claude.ai/code/artifact/23b230bc-5abf-43fd-af05-dfa5af17a5ca"
TESTNIVAER_URL = "https://claude.ai/code/artifact/bd6babc8-6897-4cbd-9d54-5b0db2595be8"

def b64(path, mime):
    return f"data:{mime};base64,{base64.b64encode(path.read_bytes()).decode('ascii')}"

logo = b64(ASSETS / "niptonline-logo.png", "image/png")

src = MAIN.read_text(encoding="utf-8")
style_block = re.search(r"<style>(.*?)</style>", src, re.S).group(1)

GROUPS = [
    {
        "title": "Om testet",
        "items": [
            {"q": "Vad är NIPT?", "a": "NIPT (Non-Invasive Prenatal Testing) är ett blodprov som analyserar fritt fetalt DNA i den gravidas blod för att bedöma sannolikheten för vissa kromosomavvikelser hos fostret."},
            {"q": "När kan jag ta testet?", "a": "Testet kan genomföras från graviditetsvecka 10."},
            {"q": "Är testet farligt för mig eller mitt barn?", "a": "Nej. NIPT är ett vanligt blodprov från armen och innebär ingen risk för missfall, till skillnad från invasiva tester som fostervattenprov."},
            {"q": "Är NIPT ett diagnostiskt test?", "a": "Nej, NIPT är ett screeningtest, inte ett diagnostiskt test. Det ersätter inte medicinsk rådgivning, diagnos, ultraljud eller behandling. Vid förhöjd sannolikhet erbjuds remiss till diagnostisk testning."},
            {"q": "Vad är skillnaden mellan provpaketen?", "a": "Basic täcker de tre vanligaste trisomierna. Standard lägger till könskromosomavvikelser. Pro är vår mest djupgående analys, med fler kromosomavvikelser och mikrodeletionssyndrom. Väntar du tvillingar väljer du Twins Basic eller Twins Pro istället."},
        ],
    },
    {
        "title": "Provtagning, betalning & leverans",
        "items": [
            {"q": "Hur betalar jag för testet?", "a": "Du betalar enkelt direkt vid beställning med kort, Klarna eller Swish."},
            {"q": "Vad ingår i provkitet?", "a": "Ett provtagningskit med allt du behöver för besöket hos kliniken, inklusive en förbetald fraktsedel för att skicka tillbaka provet."},
            {"q": "Hur går provtagningen till?", "a": "Du söker upp en av våra samarbetande kliniker — många tar emot drop-in, men vissa kräver tidsbokning. En legitimerad vårdgivare tar sedan ditt blodprov, enkelt och tryggt."},
            {"q": "Var analyseras provet?", "a": "Provet analyseras i vårt eget ackrediterade laboratorium i Göteborg — Sveriges enda privatägda ackrediterade NIPT-laboratorium."},
            {"q": "Hur lång tid tar det innan jag får svar?", "a": "Testresultatet levereras normalt inom 6–10 arbetsdagar via din krypterade patientportal."},
        ],
    },
    {
        "title": "Efter du fått ditt svar",
        "items": [
            {"q": "Vad händer om testet visar förhöjd sannolikhet?", "a": "Vi bokar in ett digitalt läkarmöte för att gå igenom resultatet och kontaktar dig med information om nästa steg, till exempel remiss för uppföljande undersökning."},
            {"q": "Kan jag lita på svaret?", "a": "NIPT har mycket hög träffsäkerhet — över 99 % för de vanligaste trisomierna, med cirka 70 gånger lägre risk för falskt positivt svar än traditionell screening. Det är dock alltid ett screeningresultat, inte en slutgiltig diagnos."},
        ],
    },
]

def faq_item(item):
    return f"""
          <div class="faq-item">
            <div class="faq-q" style="display:flex;align-items:center;justify-content:space-between;padding:22px 2px;cursor:pointer;">
              <h3 style="font-size:16px;font-family:var(--font-sans);font-weight:600;color:var(--ink);margin:0;padding-right:20px;">{item['q']}</h3>
              <svg class="faq-chevron" width="18" height="18" viewBox="0 0 24 24" fill="none" style="flex-shrink:0;"><path d="M6 9L12 15L18 9" stroke="var(--body-text)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </div>
            <p class="faq-a" style="display:none;padding:0 2px 24px;font-size:14px;line-height:1.6;max-width:640px;color:var(--body-text);">{item['a']}</p>
          </div>"""

def group_block(group):
    items_html = "".join(faq_item(i) for i in group["items"])
    return f"""
        <div style="margin-bottom:44px;">
          <div class="eyebrow reveal" style="margin-bottom:8px;">{group['title']}</div>
          <div class="reveal">{items_html}
          </div>
        </div>"""

groups_html = "".join(group_block(g) for g in GROUPS)

page = f"""<!doctype html>
<html lang="sv">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Vanliga frågor — niptonline.se</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Lora:wght@500;600&family=Manrope:wght@400;500;600;700&display=swap">
<style>{style_block}
  .faq-item{{border-top:1px solid var(--mist);}}
  .faq-item:last-child{{border-bottom:1px solid var(--mist);}}
  .faq-chevron{{transition:transform 220ms ease;}}
  .faq-item.open .faq-chevron{{transform:rotate(180deg);stroke:var(--rose);}}
  .faq-item.open .faq-a{{display:block !important;}}
</style>
</head>
<body>
<div style="background:var(--cream);">

  <!-- HEADER -->
  <header style="border-bottom:1px solid var(--mist);">
    <div class="wrap" style="display:flex;align-items:center;justify-content:space-between;height:92px;">
      <a href="{HOME_URL}"><img src="{logo}" alt="niptonline.se" style="height:62px;width:auto;display:block;"></a>
      <nav class="nav-links" style="display:flex;align-items:center;gap:30px;">
        <a class="nav-link" href="{OM_OSS_URL}">Om oss</a>
        <a class="nav-link" href="{OM_NIPT_URL}">Om NIPT</a>
        <a class="nav-link" href="{SA_GAR_URL}">Så går det till</a>
        <a class="nav-link" href="{HOME_URL}">Priser</a>
        <a class="nav-link" href="#" style="opacity:1;font-weight:700;">Vanliga frågor</a>
      </nav>
      <a href="{HOME_URL}" class="pill-btn pill-rose" style="font-size:13px;padding:13px 22px;">Beställ ditt test</a>
    </div>
  </header>

  <!-- HERO -->
  <section style="padding:76px 0 50px;text-align:center;">
    <div class="wrap" style="max-width:680px;margin:0 auto;">
      <div class="eyebrow hero-anim-1" style="justify-content:center;display:flex;margin-bottom:20px;">Vanliga frågor</div>
      <h1 class="display-h hero-anim-2" style="font-size:44px;line-height:1.15;letter-spacing:-0.01em;">
        Det du undrar över, samlat
      </h1>
      <p class="hero-anim-3" style="margin-top:20px;font-size:17px;line-height:1.6;">
        Hittar du inte svaret du söker? Hör av dig så hjälper vi dig vidare.
      </p>
    </div>
  </section>

  <!-- FAQ GROUPS -->
  <section style="padding:0 0 90px;">
    <div class="wrap" style="max-width:760px;">
      {groups_html}
    </div>
  </section>

  <!-- CTA -->
  <section style="background:var(--rose-deep);padding:90px 0;">
    <div class="wrap" style="text-align:center;max-width:600px;margin:0 auto;">
      <div class="eyebrow" style="color:var(--rose-pale);margin-bottom:18px;justify-content:center;display:flex;">Redo?</div>
      <h2 style="font-size:32px;line-height:1.2;color:var(--white);">Beställ ditt NIPT-test idag</h2>
      <p style="margin-top:18px;font-size:16px;line-height:1.6;color:rgba(255,255,255,0.82);">Tryggt, enkelt och tillförlitligt — hela vägen till svaret.</p>
      <a href="{HOME_URL}#priser" class="pill-btn pill-white" style="margin-top:30px;">Se provpaket &amp; pris</a>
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
          <a href="#" style="font-size:13px;color:rgba(255,255,255,0.75);">Vanliga frågor</a>
        </div>
      </div>
      <div>
        <div class="eyebrow" style="color:rgba(255,255,255,0.4);margin-bottom:16px;">Om oss</div>
        <div style="display:flex;flex-direction:column;gap:11px;">
          <a href="{OM_OSS_URL}" style="font-size:13px;color:rgba(255,255,255,0.75);">Om oss</a>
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

  document.querySelectorAll('.faq-item').forEach(function(item) {{
    var q = item.querySelector('.faq-q');
    q.addEventListener('click', function() {{
      var isOpen = item.classList.contains('open');
      document.querySelectorAll('.faq-item.open').forEach(function(o) {{
        if (o !== item) o.classList.remove('open');
      }});
      item.classList.toggle('open', !isOpen);
    }});
  }});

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

import base64, re, pathlib

BASE = pathlib.Path(__file__).parent
ASSETS = BASE / "generated-assets"
MAIN = BASE / "Main.dc.html"
OUT = BASE / "om-nipt.html"

HOME_URL = "https://claude.ai/code/artifact/e97ead75-1ad8-44b6-8b19-c12db9a3d309"
SA_GAR_URL = "https://claude.ai/code/artifact/8d4765d5-9422-4613-941b-6ae4d7f011f6"
VANLIGA_FRAGOR_URL = "https://claude.ai/code/artifact/79077cce-1c7c-43de-b6ed-7fe36133b511"
OM_OSS_URL = "https://claude.ai/code/artifact/23b230bc-5abf-43fd-af05-dfa5af17a5ca"
TESTNIVAER_URL = "https://claude.ai/code/artifact/bd6babc8-6897-4cbd-9d54-5b0db2595be8"

def b64(path, mime):
    return f"data:{mime};base64,{base64.b64encode(path.read_bytes()).decode('ascii')}"

logo = b64(ASSETS / "niptonline-logo.png", "image/png")
hero_photo = b64(ASSETS / "om-nipt-hero.jpg", "image/jpeg")
break_photo = b64(ASSETS / "break-gravid.jpg", "image/jpeg")

src = MAIN.read_text(encoding="utf-8")

# Reuse the exact design-system <style> block from the homepage.
style_match = re.search(r"<style>(.*?)</style>", src, re.S)
style_block = style_match.group(1)

page = f"""<!doctype html>
<html lang="sv">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Om NIPT — niptonline.se</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Lora:wght@500;600&family=Manrope:wght@400;500;600;700&display=swap">
<style>{style_block}
  .content p + p{{margin-top:14px;}}
</style>
</head>
<body>
<div style="background:var(--cream);">

  <!-- HEADER -->
  <header style="border-bottom:1px solid var(--mist);">
    <div class="wrap" style="display:flex;align-items:center;justify-content:space-between;height:92px;">
      <a href="{HOME_URL}"><img src="{logo}" alt="niptonline.se" style="height:62px;width:auto;display:block;"></a>
      <nav class="nav-links" style="display:flex;align-items:center;gap:34px;">
        <a class="nav-link" href="{HOME_URL}">Hem</a>
        <a class="nav-link" href="{OM_OSS_URL}">Om oss</a>
        <a class="nav-link" href="#" style="opacity:1;font-weight:700;">Om NIPT</a>
        <a class="nav-link" href="{SA_GAR_URL}">Så går det till</a>
        <a class="nav-link" href="{HOME_URL}">Priser</a>
        <a class="nav-link" href="{VANLIGA_FRAGOR_URL}">Vanliga frågor</a>
      </nav>
      <a href="{HOME_URL}" class="pill-btn pill-rose" style="font-size:13px;padding:13px 22px;">Beställ ditt test</a>
    </div>
  </header>

  <!-- HERO -->
  <section style="padding:76px 0 90px;">
    <div class="wrap hero-grid" style="display:grid;grid-template-columns:1.05fr 0.95fr;gap:64px;align-items:center;">
      <div>
        <div class="eyebrow hero-anim-1" style="margin-bottom:20px;">Om NIPT</div>
        <h1 class="display-h hero-anim-2" style="font-size:46px;line-height:1.14;letter-spacing:-0.01em;">
          Tidig och tillförlitlig kunskap om ditt barns hälsa
        </h1>
        <p class="hero-anim-3" style="margin-top:22px;font-size:17px;line-height:1.6;max-width:480px;">
          Att ta NIPT är enkelt. Allt som krävs är ett blodprov som kan tas från graviditetsvecka 10+0 — och svaret ger dig och din familj tid att förbereda er, oavsett vad det visar.
        </p>
        <div class="hero-anim-3" style="display:flex;align-items:center;gap:26px;margin-top:34px;flex-wrap:wrap;">
          <a href="{HOME_URL}#priser" class="pill-btn pill-rose">Beställ ditt test</a>
          <a href="{SA_GAR_URL}" class="text-link">Så går det till <svg width="13" height="13" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
        </div>
      </div>
      <div class="reveal" style="border-radius:var(--r-card);overflow:hidden;height:480px;">
        <img src="{hero_photo}" alt="Gravid kvinna" style="width:100%;height:100%;object-fit:cover;object-position:75% 30%;display:block;">
      </div>
    </div>
  </section>

  <!-- NIPT ANALYSERAR DNA -->
  <section style="padding:75px 0;background:var(--blush);">
    <div class="wrap info-split" style="display:grid;grid-template-columns:1fr 1fr;gap:56px;align-items:start;">
      <div>
        <div class="eyebrow reveal" style="margin-bottom:16px;">NIPT analyserar DNA</div>
        <h2 class="heading-lg reveal" style="font-size:34px;line-height:1.2;">Ett blodprov, fyllt med information</h2>
      </div>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Under graviditeten innehåller den gravidas blod små fragment av DNA från fostret — så kallat fritt fetalt DNA. NIPT analyserar dessa fragment för att bedöma sannolikheten för vissa kromosomavvikelser, utan att det innebär någon risk för fostret.</p>
        <p>Varje cell i kroppen innehåller normalt 46 kromosomer ordnade i 23 par: 22 par autosomer och ett par könskromosomer. NIPT kan upptäcka avvikelser i antalet kromosomer (aneuploidier, som monosomi och trisomi) och i vissa fall även strukturella avvikelser som deletioner och duplikationer.</p>
      </div>
    </div>
  </section>

  <!-- TRYGGHETEN I ATT FÅ SVAR -->
  <section style="padding:75px 0;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:16px;">Tryggheten i att få svar</div>
      <h2 class="heading-lg reveal" style="font-size:34px;line-height:1.2;margin-bottom:24px;">Kunskap ger dig möjlighet att välja</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Att tidigt få information om ditt barns hälsa ger dig och din familj tid att förbereda er — oavsett vad svaret visar. För en del handlar det om att kunna boka in rådgivning eller möta andra familjer i liknande situation. För andra handlar det helt enkelt om att kunna andas ut.</p>
        <p>Valet ligger alltid hos dig som förälder, och framförallt hos den som bär barnet. Vår roll är att ge dig ett tillförlitligt underlag — inte att fatta beslut åt dig.</p>
      </div>
    </div>
  </section>

  <!-- VAD TESTET VISAR -->
  <section style="padding:75px 0;background:var(--blush);">
    <div class="wrap">
      <div style="max-width:640px;margin-bottom:48px;">
        <div class="eyebrow reveal" style="margin-bottom:16px;">Vad testet visar</div>
        <h2 class="heading-lg reveal" style="font-size:34px;line-height:1.2;">Från de vanligaste trisomierna till sällsynta syndrom</h2>
      </div>

      <div class="reveal info-trio" style="display:grid;grid-template-columns:repeat(3,1fr);gap:16px;">
        <div style="background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;">
          <div class="eyebrow" style="margin-bottom:10px;">De vanliga trisomierna</div>
          <p style="font-size:14px;line-height:1.6;">Trisomi 21 (Downs syndrom), trisomi 18 (Edwards syndrom) och trisomi 13 (Pataus syndrom).</p>
        </div>
        <div style="background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;">
          <div class="eyebrow" style="margin-bottom:10px;">Könskromosomavvikelser</div>
          <p style="font-size:14px;line-height:1.6;">Turners syndrom, Klinefelters syndrom, Triple X-syndrom och Jacobs syndrom (XYY).</p>
        </div>
        <div style="background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;">
          <div class="eyebrow" style="margin-bottom:10px;">Mikrodeletioner &amp; könsbesked</div>
          <p style="font-size:14px;line-height:1.6;">Upp till 92 mikrodeletions-/duplikationssyndrom beroende på provpaket, samt valfri könsbestämning.</p>
        </div>
      </div>

      <a href="{HOME_URL}" class="pill-btn pill-rose reveal" style="margin-top:36px;">Se alla provpaket &amp; pris</a>
    </div>
  </section>

  <!-- NIPT JÄMFÖRT MED ANDRA METODER -->
  <section style="padding:75px 0;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:16px;">NIPT jämfört med andra metoder</div>
      <h2 class="heading-lg reveal" style="font-size:34px;line-height:1.2;margin-bottom:32px;">Högre träffsäkerhet, ingen risk för missfall</h2>

      <div style="display:flex;flex-direction:column;">
        <div class="reveal" style="display:flex;gap:22px;padding:22px 0;border-top:1px solid var(--mist);">
          <div style="flex:1;"><h3 style="font-size:17px;">NIPT</h3><p style="margin-top:8px;font-size:14px;line-height:1.6;color:var(--body-text);">&gt;99 % träffsäkerhet och cirka 70 gånger lägre risk för falskt positivt svar än traditionell förstatrimesterscreening. Innebär bara ett blodprov — ingen risk för missfall.</p></div>
        </div>
        <div class="reveal" style="display:flex;gap:22px;padding:22px 0;border-top:1px solid var(--mist);">
          <div style="flex:1;"><h3 style="font-size:17px;">KUB (kombinerat ultraljud och blodprov)</h3><p style="margin-top:8px;font-size:14px;line-height:1.6;color:var(--body-text);">Traditionell förstatrimesterscreening som skattar sannolikhet, men med lägre träffsäkerhet och fler falskt positiva svar än NIPT.</p></div>
        </div>
        <div class="reveal" style="display:flex;gap:22px;padding:22px 0;border-top:1px solid var(--mist);border-bottom:1px solid var(--mist);">
          <div style="flex:1;"><h3 style="font-size:17px;">Fostervattenprov &amp; moderkaksprov</h3><p style="margin-top:8px;font-size:14px;line-height:1.6;color:var(--body-text);">Diagnostiska tester som ger definitiva svar, men är invasiva ingrepp som innebär en liten risk för missfall — till skillnad från NIPT.</p></div>
        </div>
      </div>
    </div>
  </section>

  <!-- VIKTIGT ATT VETA -->
  <section style="padding:75px 0;background:var(--blush);">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:16px;">Viktigt att veta</div>
      <h2 class="heading-lg reveal" style="font-size:30px;line-height:1.2;margin-bottom:20px;">NIPT är ett screeningtest, inte ett diagnostiskt test</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>NIPT bedömer sannolikheten för vissa kromosomavvikelser — det ger inte ett definitivt svar. Visar testet en förhöjd sannolikhet erbjuds du alltid uppföljande rådgivning och remiss till diagnostisk testning för ett bekräftat svar.</p>
        <p>Testet ersätter inte ultraljudsundersökningar och kan inte upptäcka alla genetiska tillstånd eller missbildningar.</p>
      </div>
    </div>
  </section>

  <!-- KVALITET -->
  <section style="padding:75px 0;">
    <div class="wrap usp-grid reveal" style="display:grid;grid-template-columns:repeat(4,1fr);gap:32px;text-align:center;">
      <div>
        <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);">Ackrediterat laboratorium</h3>
        <p style="margin-top:8px;font-size:13px;line-height:1.5;">Sveriges enda privatägda ackrediterade NIPT-laboratorium, i Göteborg.</p>
      </div>
      <div>
        <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);">Robust kvalitetsledning</h3>
        <p style="margin-top:8px;font-size:13px;line-height:1.5;">Varje analys går igenom ett strikt kvalitetsledningssystem.</p>
      </div>
      <div>
        <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);">10+ års erfarenhet</h3>
        <p style="margin-top:8px;font-size:13px;line-height:1.5;">Lång erfarenhet av NIPT-analys och fosterdiagnostik.</p>
      </div>
      <div>
        <h3 style="font-size:15px;font-family:var(--font-sans);font-weight:700;color:var(--ink);">100+ samarbetande kliniker</h3>
        <p style="margin-top:8px;font-size:13px;line-height:1.5;">I hela Norden, för dig som vill provta på plats.</p>
      </div>
    </div>
  </section>

  <!-- CTA -->
  <section style="background:var(--rose-deep);padding:90px 0;">
    <div class="wrap bottom-grid reveal" style="display:grid;grid-template-columns:1.1fr 0.9fr;gap:56px;align-items:center;">
      <div>
        <div class="eyebrow" style="color:var(--rose-pale);margin-bottom:18px;">Redo att ta reda på mer?</div>
        <h2 style="font-size:32px;line-height:1.2;color:var(--white);">Beställ ditt NIPT-test idag</h2>
        <p style="margin-top:18px;font-size:16px;line-height:1.6;color:rgba(255,255,255,0.82);max-width:440px;">Tryggt, enkelt och tillförlitligt — med svar inom 6–10 arbetsdagar i din krypterade patientportal.</p>
        <a href="{HOME_URL}" class="pill-btn pill-white" style="margin-top:30px;">Se provpaket &amp; pris</a>
      </div>
      <div style="position:relative;width:280px;height:280px;margin-left:auto;border-radius:50%;overflow:hidden;">
        <img src="{break_photo}" alt="Gravid kvinna" style="width:100%;height:100%;object-fit:cover;object-position:85% 30%;display:block;">
      </div>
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
          <a href="{OM_OSS_URL}" style="font-size:13px;color:rgba(255,255,255,0.75);">Om oss</a>
          <a href="#" style="font-size:13px;color:rgba(255,255,255,0.75);">Om NIPT</a>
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
print("wrote", OUT, OUT.stat().st_size, "bytes")

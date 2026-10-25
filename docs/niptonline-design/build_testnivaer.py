import base64, re, pathlib

BASE = pathlib.Path(__file__).parent
ASSETS = BASE / "generated-assets"
MAIN = BASE / "Main.dc.html"
OUT = BASE / "testnivaer.html"

HOME_URL = "https://claude.ai/code/artifact/e97ead75-1ad8-44b6-8b19-c12db9a3d309"
OM_NIPT_URL = "https://claude.ai/code/artifact/94ffca0b-c9de-4ce2-8e6a-13ff03d46365"
SA_GAR_URL = "https://claude.ai/code/artifact/8d4765d5-9422-4613-941b-6ae4d7f011f6"
VANLIGA_FRAGOR_URL = "https://claude.ai/code/artifact/79077cce-1c7c-43de-b6ed-7fe36133b511"
OM_OSS_URL = "https://claude.ai/code/artifact/23b230bc-5abf-43fd-af05-dfa5af17a5ca"

def b64(path, mime):
    return f"data:{mime};base64,{base64.b64encode(path.read_bytes()).decode('ascii')}"

logo = b64(ASSETS / "niptonline-logo.png", "image/png")

src = MAIN.read_text(encoding="utf-8")
style_block = re.search(r"<style>(.*?)</style>", src, re.S).group(1)

# Tier columns, in order. "featured" tints the column (our best-value tiers, matching the
# rose highlight already used for Pro/Twins Pro on the homepage pricing cards).
TIERS = [
    {"name": "Basic", "sub": "", "price": "4 995 kr", "featured": False},
    {"name": "Standard", "sub": "", "price": "5 495 kr", "featured": False},
    {"name": "Pro", "sub": "", "price": "6 495 kr", "featured": True},
    {"name": "Twins Basic", "sub": "Tvilling", "price": "Från [PRIS] kr", "featured": False},
    {"name": "Twins Pro", "sub": "Tvilling", "price": "Från [PRIS] kr", "featured": True},
]

# Row data extracted verbatim (labels + coverage) from the real comparison table at
# fostertest.se/nipt/, with the "Plus" tier excluded per instruction — Basic/Standard/Pro/
# Twins Basic/Twins Pro each keep exactly their own real, independent coverage.
# Each row: (label, [Basic, Standard, Pro, Twins Basic, Twins Pro]) — True=check, string=shown text, False/None=empty.
SECTIONS = [
    {
        "title": "Vanligaste trisomierna",
        "rows": [
            ("Downs syndrom (trisomi 21)", [True, True, True, True, True]),
            ("Edwards syndrom (trisomi 18)", [True, True, True, True, True]),
            ("Pataus syndrom (trisomi 13)", [True, True, True, True, True]),
        ],
    },
    {
        "title": "Könskromosomavvikelser",
        "rows": [
            ("Turners syndrom (monosomi X)", [False, True, True, False, False]),
            ("Klinefelters syndrom (XXY)", [False, True, True, False, False]),
            ("Triple X-syndrom (XXX)", [False, True, True, False, False]),
            ("Jacobs syndrom (XYY)", [False, True, True, False, False]),
        ],
    },
    {
        "title": "Alla andra autosomala avvikelser",
        "rows": [
            ("Trisomi 9, 16, 22", [False, False, True, False, True]),
            ("Alla andra trisomier*", [False, False, True, False, True]),
            ("Alla autosomala monosomier*", [False, False, True, False, True]),
        ],
    },
    {
        "title": "Deletioner / duplikationer",
        "rows": [
            ("60 syndrom", [False, True, False, False, False]),
            ("92 syndrom (inkl. DiGeorge)", [False, False, True, False, True]),
            ("Alla andra mikrodeletioner / duplikationer*", [False, False, True, False, True]),
        ],
    },
    {
        "title": "Tillägg",
        "rows": [
            ("Könsidentifiering**", [True, True, True, True, True]),
        ],
    },
]

# Each tier is its own independent, card-shaped column (like fostertest.se/nipt/'s
# comparison table, which is a row of independently-scrollable flex columns rather
# than an HTML <table> — that structure is what lets each tier read as its own unit
# with its own border/shadow, instead of one flat grid.
#
# Independent flex columns don't get a table's automatic row-height sync, so a
# label that wraps to 2-3 lines while its tier cells only hold a single checkmark
# would push every later row out of alignment between the label column and the
# tier columns. Fix: compute one explicit height per logical row (from the widest
# thing in it, i.e. the label/section-title text) and stamp that same height onto
# the label cell AND every tier cell for that row, so they can never drift apart.
import math

def row_height(text, chars_per_line=17, line_px=17, base_px=52, pad_px=20):
    lines = max(1, math.ceil(len(text) / chars_per_line))
    return max(base_px, lines * line_px + pad_px)

# Flat list of logical rows in order: ("section", title, height) or ("data", label, vals, height).
ROWS = []
for section in SECTIONS:
    ROWS.append(("section", section["title"], row_height(section["title"], chars_per_line=15, base_px=40)))
    for label, vals in section["rows"]:
        ROWS.append(("data", label, vals, row_height(label)))

def label_column_rows():
    html = ""
    for row in ROWS:
        if row[0] == "section":
            _, title, h = row
            html += f'<div class="cmp-row cmp-row-section" style="height:{h}px;">{title}</div>'
        else:
            _, label, _vals, h = row
            html += f'<div class="cmp-row cmp-row-label" style="height:{h}px;">{label}</div>'
    return html

def rows_for_column(tier_index, featured):
    html = ""
    cls = "featured" if featured else ""
    for row in ROWS:
        if row[0] == "section":
            _, _title, h = row
            html += f'<div class="cmp-row cmp-row-section" style="height:{h}px;"></div>'
        else:
            _, _label, vals, h = row
            val = vals[tier_index]
            if val is True:
                html += f'<div class="cmp-row {cls}" style="height:{h}px;"><span class="cmp-check">✓</span></div>'
            elif isinstance(val, str):
                html += f'<div class="cmp-row {cls}" style="height:{h}px;"><span class="cmp-note">{val}</span></div>'
            else:
                html += f'<div class="cmp-row {cls}" style="height:{h}px;"><span class="cmp-dash">–</span></div>'
    return html

def tier_column(i, tier):
    cls = "cmp-col featured" if tier["featured"] else "cmp-col"
    sub = f'<div class="cmp-sub">{tier["sub"]}</div>' if tier["sub"] else ""
    head = (
        f'<div class="cmp-col-head"><div class="cmp-tier-name">{tier["name"]}</div>'
        f'{sub}<div class="cmp-price">{tier["price"]}</div></div>'
    )
    return f'<div class="{cls}">{head}{rows_for_column(i, tier["featured"])}</div>'

label_column_html = (
    '<div class="cmp-col cmp-col-fixed"><div class="cmp-col-head"></div>'
    + label_column_rows() + '</div>'
)
tier_columns_html = "".join(tier_column(i, t) for i, t in enumerate(TIERS))

page = f"""<!doctype html>
<html lang="sv">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Jämför provpaket — niptonline.se</title>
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
      <nav class="nav-links" style="display:flex;align-items:center;gap:28px;">
        <a class="nav-link" href="{OM_OSS_URL}">Om oss</a>
        <a class="nav-link" href="{OM_NIPT_URL}">Om NIPT</a>
        <a class="nav-link" href="{SA_GAR_URL}">Så går det till</a>
        <a class="nav-link" href="{HOME_URL}#priser">Priser</a>
        <a class="nav-link" href="{VANLIGA_FRAGOR_URL}">Vanliga frågor</a>
      </nav>
      <a href="{HOME_URL}#priser" class="pill-btn pill-rose" style="font-size:13px;padding:13px 22px;">Beställ ditt test</a>
    </div>
  </header>

  <!-- HERO -->
  <section style="padding:76px 0 50px;text-align:center;">
    <div class="wrap" style="max-width:680px;margin:0 auto;">
      <div class="eyebrow hero-anim-1" style="justify-content:center;display:flex;margin-bottom:20px;">Provpaket</div>
      <h1 class="display-h hero-anim-2" style="font-size:44px;line-height:1.15;letter-spacing:-0.01em;">
        Vad ingår i varje provpaket?
      </h1>
      <p class="hero-anim-3" style="margin-top:20px;font-size:17px;line-height:1.6;">
        Alla nivåer analyserar fritt fetalt DNA från samma blodprov. Ju högre nivå, desto fler avvikelser täcks och desto högre upplösning.
      </p>
    </div>
  </section>

  <!-- COMPARISON TABLE -->
  <section style="padding:0 0 30px;">
    <div class="wrap">
      <div class="reveal cmp-wrap">
        <div class="cmp-cols">
          {label_column_html}
          {tier_columns_html}
        </div>
      </div>
    </div>
  </section>

  <!-- FOOTNOTES -->
  <section style="padding:0 0 80px;">
    <div class="wrap">
      <div class="reveal cmp-foot" style="max-width:720px;">
        <p style="font-size:12px;line-height:1.6;color:var(--body-text);">* Om du väljer tillvalet incidentella fynd: alla andra trisomier, monosomier och deletioner/duplikationer större än 5 Mbp.</p>
        <p style="font-size:12px;line-height:1.6;color:var(--body-text);">** På begäran. Y-kromosomdetektion för tvillinggraviditeter.</p>
      </div>
    </div>
  </section>

  <!-- CTA -->
  <section style="background:var(--rose-deep);padding:90px 0;">
    <div class="wrap" style="text-align:center;max-width:600px;margin:0 auto;">
      <div class="eyebrow" style="color:var(--rose-pale);margin-bottom:18px;justify-content:center;display:flex;">Redo?</div>
      <h2 style="font-size:32px;line-height:1.2;color:var(--white);">Beställ ditt NIPT-test idag</h2>
      <p style="margin-top:18px;font-size:16px;line-height:1.6;color:rgba(255,255,255,0.82);">Tryggt, enkelt och tillförlitligt — hela vägen till svaret.</p>
      <a href="{HOME_URL}#priser" class="pill-btn pill-white" style="margin-top:30px;">Se priser &amp; beställ</a>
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
          <a href="#" style="font-size:13px;color:rgba(255,255,255,0.75);">Jämför provpaket</a>
          <a href="{VANLIGA_FRAGOR_URL}" style="font-size:13px;color:rgba(255,255,255,0.75);">Vanliga frågor</a>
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

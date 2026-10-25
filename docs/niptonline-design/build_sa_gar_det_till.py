import base64, re, pathlib

BASE = pathlib.Path(__file__).parent
ASSETS = BASE / "generated-assets"
MAIN = BASE / "Main.dc.html"
OUT = BASE / "sa-gar-det-till.html"

HOME_URL = "https://claude.ai/code/artifact/e97ead75-1ad8-44b6-8b19-c12db9a3d309"
OM_NIPT_URL = "https://claude.ai/code/artifact/94ffca0b-c9de-4ce2-8e6a-13ff03d46365"
VANLIGA_FRAGOR_URL = "https://claude.ai/code/artifact/79077cce-1c7c-43de-b6ed-7fe36133b511"
OM_OSS_URL = "https://claude.ai/code/artifact/23b230bc-5abf-43fd-af05-dfa5af17a5ca"
TESTNIVAER_URL = "https://claude.ai/code/artifact/bd6babc8-6897-4cbd-9d54-5b0db2595be8"

def b64(path, mime):
    return f"data:{mime};base64,{base64.b64encode(path.read_bytes()).decode('ascii')}"

logo = b64(ASSETS / "niptonline-logo.png", "image/png")
img1 = b64(ASSETS / "timeline-step1.jpg", "image/jpeg")
img2 = b64(ASSETS / "timeline-step2-real.jpg", "image/jpeg")
img3 = b64(ASSETS / "timeline-step3.jpg", "image/jpeg")
img4 = b64(ASSETS / "timeline-step4-real.jpg", "image/jpeg")
img5 = b64(ASSETS / "timeline-step5.jpg", "image/jpeg")
img6 = b64(ASSETS / "ai-svar.jpg", "image/jpeg")

src = MAIN.read_text(encoding="utf-8")
style_block = re.search(r"<style>(.*?)</style>", src, re.S).group(1)

STEPS = [
    {"label": "Välj &amp; betala", "title": "Välj provpaket och betala", "desc": "Läs igenom provpaketen och välj det som passar dig. Betala enkelt med kort, Klarna eller Swish.", "img": "__IMG1__"},
    {"label": "Provkit hemskickat", "title": "Ditt provkit skickas hem", "desc": "Ett provtagningskit med allt du behöver — inklusive en förbetald retursedel — skickas hem till dig.", "img": "__IMG2__"},
    {"label": "Hitta klinik", "title": "Hitta din närmaste klinik", "desc": "Sök upp en av våra samarbetande kliniker. Många tar emot drop-in, men vissa kräver tidsbokning — kontrollera det innan du åker. En legitimerad vårdgivare tar ditt blodprov — enkelt och tryggt, från graviditetsvecka 10+0.", "img": "__IMG3__"},
    {"label": "Skicka tillbaka", "title": "Skicka tillbaka provkit", "desc": "Provkitet med innehållet skickas tillbaka till labbet i Göteborg med förbetald fraktsedel.", "img": "__IMG4__"},
    {"label": "Analys i labbet", "title": "Provet analyseras", "desc": "Väl framme analyseras ditt blodprov i vårt ackrediterade laboratorium med senaste NIPT-tekniken.", "img": "__IMG5__"},
    {"label": "Få ditt svar", "title": "Du får ditt svar", "desc": "Svaret levereras i din krypterade patientportal inom 6–10 arbetsdagar. Vid förhöjd sannolikhet bokar vi in ett digitalt läkarmöte för att gå igenom resultatet.", "img": "__IMG6__"},
]
N = len(STEPS)

def circle_col(i, step):
    return f"""
        <div class="timeline-step" data-index="{i}" style="position:relative;z-index:2;display:flex;flex-direction:column;align-items:center;">
          <div class="timeline-circle" style="width:48px;height:48px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:15px;font-family:var(--font-sans);transition:background-color 220ms ease, color 220ms ease, transform 220ms ease;">
            <span class="circle-num">{i+1}</span>
          </div>
          <div class="timeline-label" style="margin-top:12px;font-size:12px;font-weight:600;text-align:center;color:var(--body-text);max-width:110px;line-height:1.35;">{step['label']}</div>
        </div>"""

circles_html = "".join(circle_col(i, s) for i, s in enumerate(STEPS))

def mobile_dot(i):
    return f'<span class="mobile-dot{" active" if i == 0 else ""}" data-index="{i}"></span>'

mobile_dots_html = "".join(mobile_dot(i) for i in range(N))

def mobile_card(i, step):
    return f"""
        <div class="mobile-step-card" style="scroll-snap-align:center;flex:0 0 78%;max-width:300px;background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:18px;box-sizing:border-box;">
          <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;">
            <div style="width:30px;height:30px;border-radius:50%;background:var(--rose);color:var(--white);font-weight:700;font-size:13px;font-family:var(--font-sans);display:flex;align-items:center;justify-content:center;flex-shrink:0;">{i + 1}</div>
            <div style="font-size:11.5px;font-weight:700;letter-spacing:0.06em;text-transform:uppercase;color:var(--rose);">Steg {i + 1} av {N}</div>
          </div>
          <div style="border-radius:var(--r-card-sm);overflow:hidden;height:150px;margin-bottom:14px;">
            <img src="{step['img']}" alt="" style="width:100%;height:100%;object-fit:cover;display:block;">
          </div>
          <h3 style="font-size:17px;line-height:1.3;">{step['title']}</h3>
          <p style="margin-top:8px;font-size:13.5px;line-height:1.55;color:var(--body-text);">{step['desc']}</p>
        </div>"""

mobile_cards_html = "".join(mobile_card(i, s) for i, s in enumerate(STEPS))

page = f"""<!doctype html>
<html lang="sv">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Så går det till — niptonline.se</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Lora:wght@500;600&family=Manrope:wght@400;500;600;700&display=swap">
<style>{style_block}
  .timeline-circle{{background:var(--mist);color:var(--body-text);}}
  .timeline-step.completed .timeline-circle{{background:var(--rose);color:var(--white);}}
  .timeline-step.active .timeline-circle{{background:var(--rose);color:var(--white);transform:scale(1.14);}}
  .timeline-step.active .timeline-label{{color:var(--ink);}}
  .timeline-step.completed .timeline-label{{color:var(--ink);}}
  .panel-fade{{transition:opacity 220ms ease;}}
  .mobile-dot{{width:6px;height:6px;border-radius:50%;background:var(--mist);transition:background-color 220ms ease, transform 220ms ease;}}
  .mobile-dot.active{{background:var(--rose);transform:scale(1.35);}}
  .mobile-carousel-track{{scrollbar-width:none;}}
  .mobile-carousel-track::-webkit-scrollbar{{display:none;}}
  @media (max-width: 760px){{
    #timeline-scroll-wrapper{{height:auto !important;}}
    .timeline-sticky{{position:static !important;height:auto !important;min-height:0 !important;max-height:none !important;padding:20px 0 24px !important;}}
    .display-h{{font-size:22px !important;line-height:1.25 !important;}}
    .timeline-lead{{display:none !important;}}
    .timeline-row{{display:none !important;}}
    .timeline-panel{{display:none !important;}}
    .mobile-carousel{{display:block !important;}}
  }}
  @media (min-width: 761px){{
    .mobile-carousel{{display:none !important;}}
  }}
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
        <a class="nav-link" href="#" style="opacity:1;font-weight:700;">Så går det till</a>
        <a class="nav-link" href="{HOME_URL}">Priser</a>
        <a class="nav-link" href="{VANLIGA_FRAGOR_URL}">Vanliga frågor</a>
      </nav>
      <a href="{HOME_URL}" class="pill-btn pill-rose" style="font-size:13px;padding:13px 22px;">Beställ ditt test</a>
    </div>
  </header>

  <!-- SCROLL-DRIVEN TIMELINE (heading stays pinned alongside it) -->
  <section id="timeline-scroll-wrapper" style="position:relative;height:{N * 480}px;">
    <div class="timeline-sticky" style="position:sticky;top:0;height:100vh;min-height:600px;max-height:800px;display:flex;flex-direction:column;justify-content:center;padding:28px 20px;box-sizing:border-box;">
      <div class="wrap" style="width:100%;">

        <div style="max-width:640px;margin:0 auto;text-align:center;">
          <div class="eyebrow hero-anim-1" style="justify-content:center;display:flex;margin-bottom:14px;">Så går det till</div>
          <h1 class="display-h hero-anim-2" style="font-size:34px;line-height:1.15;letter-spacing:-0.01em;">
            Sex enkla steg, från beställning till svar
          </h1>
          <p class="hero-anim-3 timeline-lead" style="margin-top:10px;font-size:15px;line-height:1.5;">
            Scrolla dig igenom hela resan — vi visar exakt vad som händer, och när.
          </p>
        </div>

        <div class="mobile-carousel" style="display:none;margin-top:20px;">
          <div class="mobile-carousel-track" id="mobile-carousel-track" style="display:flex;gap:14px;overflow-x:auto;scroll-snap-type:x mandatory;-webkit-overflow-scrolling:touch;margin:0 -20px;padding:4px 20px 10px;">{mobile_cards_html}
          </div>
          <div class="mobile-dots" style="display:flex;justify-content:center;gap:6px;margin-top:12px;">{mobile_dots_html}</div>
        </div>

        <div class="timeline-row" style="position:relative;display:grid;grid-template-columns:repeat({N},1fr);max-width:900px;margin:32px auto 0;">
          <div class="timeline-line-base" style="position:absolute;top:24px;left:8.333%;right:8.333%;height:3px;background:var(--mist);z-index:0;"></div>
          <div class="timeline-line-fill" id="timeline-fill" style="position:absolute;top:24px;left:8.333%;width:0%;height:3px;background:var(--rose);z-index:1;"></div>
          {circles_html}
        </div>

        <div class="timeline-panel" style="margin-top:32px;max-width:900px;margin-left:auto;margin-right:auto;display:grid;grid-template-columns:0.9fr 1.1fr;gap:40px;align-items:center;">
          <div class="timeline-panel-img panel-fade" id="panel-img-wrap" style="border-radius:var(--r-card);overflow:hidden;height:220px;">
            <img id="panel-img" src="__IMG1__" alt="" style="width:100%;height:100%;object-fit:cover;display:block;">
          </div>
          <div class="panel-fade" id="panel-text-wrap">
            <div class="eyebrow" id="panel-eyebrow">Steg 1 av {N}</div>
            <h2 style="font-size:24px;line-height:1.25;margin-top:8px;" id="panel-title">{STEPS[0]['title']}</h2>
            <p style="margin-top:10px;font-size:14px;line-height:1.6;color:var(--body-text);" id="panel-desc">{STEPS[0]['desc']}</p>
          </div>
        </div>

      </div>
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
          <a href="#" style="font-size:13px;color:rgba(255,255,255,0.75);">Så går det till</a>
          <a href="{HOME_URL}#priser" style="font-size:13px;color:rgba(255,255,255,0.75);">Provpaket &amp; pris</a>
          <a href="{TESTNIVAER_URL}" style="font-size:13px;color:rgba(255,255,255,0.75);">Jämför provpaket</a>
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

  var steps = __STEPS_JSON__;
  var wrapper = document.getElementById('timeline-scroll-wrapper');
  var fill = document.getElementById('timeline-fill');
  var stepEls = Array.prototype.slice.call(document.querySelectorAll('.timeline-step'));
  var panelImg = document.getElementById('panel-img');
  var panelEyebrow = document.getElementById('panel-eyebrow');
  var panelTitle = document.getElementById('panel-title');
  var panelDesc = document.getElementById('panel-desc');
  var imgWrap = document.getElementById('panel-img-wrap');
  var textWrap = document.getElementById('panel-text-wrap');
  var N = steps.length;
  var lastActive = 0;

  function applyStep(i) {{
    imgWrap.style.opacity = '0';
    textWrap.style.opacity = '0';
    setTimeout(function() {{
      panelImg.src = steps[i].img;
      panelEyebrow.textContent = 'Steg ' + (i + 1) + ' av ' + N;
      panelTitle.textContent = steps[i].title;
      panelDesc.textContent = steps[i].desc;
      imgWrap.style.opacity = '1';
      textWrap.style.opacity = '1';
    }}, 180);
  }}

  function update() {{
    var rect = wrapper.getBoundingClientRect();
    var vh = window.innerHeight || document.documentElement.clientHeight;
    var total = rect.height - vh;
    var p = total > 0 ? (-rect.top) / total : 0;
    p = Math.max(0, Math.min(1, p));

    fill.style.width = (p * 83.333) + '%';

    var active = Math.round(p * (N - 1));
    active = Math.max(0, Math.min(N - 1, active));

    stepEls.forEach(function(el, i) {{
      el.classList.remove('completed', 'active');
      var circle = el.querySelector('.circle-num');
      if (i < active) el.classList.add('completed');
      else if (i === active) el.classList.add('active');
      circle.textContent = (i < active) ? '✓' : String(i + 1);
    }});

    if (active !== lastActive || (imgWrap.style.opacity === '' )) {{
      lastActive = active;
      applyStep(active);
    }}
  }}

  var ticking = false;
  function onScroll() {{
    if (ticking) return;
    ticking = true;
    requestAnimationFrame(function() {{ update(); ticking = false; }});
  }}

  window.addEventListener('scroll', onScroll, {{ passive: true }});
  window.addEventListener('resize', onScroll);
  update();

  (function() {{
    var track = document.getElementById('mobile-carousel-track');
    if (!track) return;
    var dots = Array.prototype.slice.call(track.parentElement.querySelectorAll('.mobile-dot'));
    var cards = Array.prototype.slice.call(track.querySelectorAll('.mobile-step-card'));
    if (!dots.length || !cards.length) return;

    var ticking2 = false;
    var updateDots = function() {{
      var trackCenter = track.scrollLeft + track.clientWidth / 2;
      var closest = 0;
      var closestDist = Infinity;
      cards.forEach(function(card, i) {{
        var cardCenter = card.offsetLeft + card.offsetWidth / 2;
        var dist = Math.abs(cardCenter - trackCenter);
        if (dist < closestDist) {{ closestDist = dist; closest = i; }}
      }});
      dots.forEach(function(d, i) {{ d.classList.toggle('active', i === closest); }});
    }};
    track.addEventListener('scroll', function() {{
      if (ticking2) return;
      ticking2 = true;
      requestAnimationFrame(function() {{ updateDots(); ticking2 = false; }});
    }}, {{ passive: true }});
    updateDots();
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

import json

img_map = {"__IMG1__": img1, "__IMG2__": img2, "__IMG3__": img3, "__IMG4__": img4, "__IMG5__": img5, "__IMG6__": img6}

# Build the JS `steps` array with real image data URIs resolved.
steps_for_js = [{"img": img_map[s["img"]], "title": s["title"], "desc": s["desc"], "label": s["label"].replace("&amp;", "&")} for s in STEPS]
steps_json = json.dumps(steps_for_js).replace("</", "<\\/")
page = page.replace("__STEPS_JSON__", steps_json)

# Direct HTML <img> references (initial desktop panel image + all mobile carousel cards)
# still carry raw __IMGn__ tokens; resolve every one of them to real image data.
for token, data in img_map.items():
    page = page.replace(f'src="{token}"', f'src="{data}"')

OUT.write_text(page, encoding="utf-8")
print("wrote", OUT, OUT.stat().st_size, "bytes")

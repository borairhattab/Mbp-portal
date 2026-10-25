import base64, json, pathlib, re

BASE = pathlib.Path(__file__).parent
ASSETS = BASE / "generated-assets"
OUT = BASE / "niptonline-live-preview.html"
MAIN = BASE / "Main.dc.html"

def b64(path, mime):
    data = base64.b64encode(path.read_bytes()).decode("ascii")
    return f"data:{mime};base64,{data}"

# --- Real media, embedded as data URIs ---
logo = b64(ASSETS / "niptonline-logo.png", "image/png")
break_photo = b64(ASSETS / "break-gravid.jpg", "image/jpeg")
provkit = b64(ASSETS / "ai-provkit.jpg", "image/jpeg")
provtagning = b64(ASSETS / "ai-provtagning.jpg", "image/jpeg")
svar = b64(ASSETS / "ai-svar.jpg", "image/jpeg")
hero_video = b64(ASSETS / "hero-video.mp4", "video/mp4")
hero_poster = b64(ASSETS / "hero-video-poster.jpg", "image/jpeg")

# Kit "unboxing" frame sequence — drawn to a <canvas> on scroll instead of
# scrubbing a <video>'s currentTime, which stutters (every seek forces a
# re-decode from the nearest keyframe). A pre-decoded frame sequence drawn
# via drawImage() is the standard smooth technique for scroll-scrubbed motion.
kit_frame_paths = sorted((ASSETS / "kit-frames").glob("frame-*.jpg"))
assert kit_frame_paths, "no kit-frames found — run the frame extraction step first"
kit_frames = [b64(p, "image/jpeg") for p in kit_frame_paths]
kit_poster = b64(ASSETS / "box-closed.jpg", "image/jpeg")

src = MAIN.read_text(encoding="utf-8")

# 1. Pull out the body content between <x-dc> and </x-dc>, dropping the <helmet> wrapper tags
# (their inner <link>/<style> content is kept in place; browsers apply <style> fine outside <head>).
m = re.search(r"<x-dc>(.*)</x-dc>", src, re.S)
body = m.group(1)
body = body.replace("<helmet>", "").replace("</helmet>", "")

# 2. Hero: swap the poster <img> for a real autoplay/loop video.
hero_img_pattern = re.compile(r'<img src="hero-video-poster[^"]*\.jpg"[^>]*>')
hero_replacement = (
    '<video autoplay muted loop playsinline poster="__HERO_POSTER__" '
    'style="width:100%;height:100%;object-fit:cover;object-position:40% 35%;display:block;">'
    '<source src="__HERO_VIDEO__" type="video/mp4"></video>'
)
body, n = hero_img_pattern.subn(hero_replacement, body)
assert n == 1, f"expected 1 hero image match, got {n}"

# 3. Kit section: swap the two crossfade <img> tags for a <canvas> the frame-sequence
# script below draws into (allow attribute order/whitespace to vary a bit for robustness).
kit_pattern = re.compile(
    r'<img[^>]*\bid="kit-img-closed"[^>]*>\s*'
    r'<img[^>]*\bid="kit-img-open"[^>]*>'
)
kit_replacement = (
    '<canvas id="kit-canvas" style="position:absolute;inset:0;width:100%;height:100%;'
    'display:block;background-image:url(__KIT_POSTER__);background-size:cover;'
    'background-position:center;'
    '-webkit-mask-image:radial-gradient(ellipse 62% 62% at center, black 45%, transparent 92%);'
    'mask-image:radial-gradient(ellipse 62% 62% at center, black 45%, transparent 92%);'
    '"></canvas>'
)
body, n = kit_pattern.subn(kit_replacement, body)
assert n == 1, f"expected 1 kit image-pair match, got {n}"

# 4. FAQ: replace the templated sc-for block with a plain container the JS will fill.
faq_pattern = re.compile(r'<sc-for list="\{\{faqItems\}\}".*?</sc-for>', re.S)
body, n = faq_pattern.subn('<div id="faq-list"></div>', body)
assert n == 1, f"expected 1 FAQ template match, got {n}"

# 5. Embed real assets: swap filename references for the base64 data URIs.
replacements = {
    "niptonline-logo.png": logo,
    "break-gravid.jpg": break_photo,
    "ai-provkit.jpg": provkit,
    "ai-provtagning.jpg": provtagning,
    "ai-svar.jpg": svar,
}
for filename, data_uri in replacements.items():
    body = body.replace(f'src="{filename}"', f'src="{data_uri}"')

body = body.replace("__HERO_POSTER__", hero_poster).replace("__HERO_VIDEO__", hero_video)
body = body.replace("__KIT_POSTER__", kit_poster)

# JSON-encode the frame array, guarding the one sequence ("</script") that would
# otherwise prematurely close the <script> tag if it ever appeared inside base64.
kit_frames_json = json.dumps(kit_frames).replace("</", "<\\/")

page = f"""<!doctype html>
<html lang="sv">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>niptonline.se Live-förhandsvisning</title>
</head>
<body>
<div class="badge-note" style="position:fixed;bottom:18px;right:18px;z-index:999;background:#21243b;color:rgba(255,255,255,0.85);font-family:'Manrope',sans-serif;font-size:11px;letter-spacing:0.04em;padding:10px 16px;border-radius:9999px;border:1px solid rgba(255,255,255,0.15);">Live-förhandsvisning · ej den redigerbara designen</div>
{body}
<script>
  // FAQ accordion
  var faq = [
    {{ q: 'Vad är NIPT?', a: 'NIPT (Non-Invasive Prenatal Testing) är ett blodprov som analyserar fritt fetalt DNA i den gravidas blod för att bedöma sannolikheten för vissa kromosomavvikelser hos fostret.' }},
    {{ q: 'När kan jag ta testet?', a: 'Testet kan genomföras från graviditetsvecka 10.' }},
    {{ q: 'Är testet farligt för mig eller mitt barn?', a: 'Nej. NIPT är ett vanligt blodprov från armen och innebär ingen risk för missfall, till skillnad från invasiva tester som fostervattenprov.' }},
    {{ q: 'Hur lång tid tar det innan jag får svar?', a: 'Testresultatet levereras normalt inom 6–10 arbetsdagar via din krypterade patientportal.' }},
    {{ q: 'Vad är skillnaden mellan provpaketen?', a: 'Basic täcker de tre vanligaste trisomierna. Standard lägger till könskromosomavvikelser. Pro är vår mest djupgående analys, med fler kromosomavvikelser och mikrodeletionssyndrom. Väntar du tvillingar väljer du Twins Basic eller Twins Pro istället.' }},
    {{ q: 'Vad händer om testet visar förhöjd sannolikhet?', a: 'Vår personal kontaktar dig och hjälper dig med information om nästa steg, till exempel remiss för uppföljande undersökning.' }}
  ];
  var list = document.getElementById('faq-list');
  faq.forEach(function(item, i) {{
    var wrap = document.createElement('div');
    wrap.className = 'faq-item';
    wrap.innerHTML =
      '<div class="faq-q" style="display:flex;align-items:center;justify-content:space-between;padding:22px 2px;cursor:pointer;user-select:none;">' +
        '<h3 style="font-size:16px;font-family:var(--font-sans);font-weight:600;color:var(--ink);">' + item.q + '</h3>' +
        '<svg class="faq-chevron" width="18" height="18" viewBox="0 0 24 24" fill="none" style="transition:transform 220ms ease;"><path d="M6 9L12 15L18 9" stroke="var(--body-text)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>' +
      '</div>' +
      '<div class="faq-answer" style="overflow:hidden;max-height:0;transition:max-height 280ms ease;"><p style="padding:0 2px 24px;font-size:14px;line-height:1.6;max-width:640px;">' + item.a + '</p></div>';
    var q = wrap.querySelector('.faq-q');
    var answer = wrap.querySelector('.faq-answer');
    var chevron = wrap.querySelector('.faq-chevron');
    if (i === 0) {{ answer.style.maxHeight = '200px'; chevron.style.transform = 'rotate(180deg)'; chevron.style.stroke = 'var(--rose)'; }}
    q.addEventListener('click', function() {{
      var isOpen = answer.style.maxHeight && answer.style.maxHeight !== '0px';
      list.querySelectorAll('.faq-answer').forEach(function(el) {{ el.style.maxHeight = '0px'; }});
      list.querySelectorAll('.faq-chevron').forEach(function(el) {{ el.style.transform = ''; el.style.stroke = 'var(--body-text)'; }});
      if (!isOpen) {{ answer.style.maxHeight = '200px'; chevron.style.transform = 'rotate(180deg)'; chevron.style.stroke = 'var(--rose)'; }}
    }});
    list.appendChild(wrap);
  }});

  // Mobile sticky order bar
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

  // Reveal-on-scroll
  var observer = new IntersectionObserver(function(entries) {{
    entries.forEach(function(entry) {{
      if (entry.isIntersecting) {{
        entry.target.classList.add('in-view');
        observer.unobserve(entry.target);
      }}
    }});
  }}, {{ threshold: 0.12, rootMargin: '0px 0px -60px 0px' }});
  document.querySelectorAll('.reveal').forEach(function(el) {{ observer.observe(el); }});

  // Kit box-opening: a pre-decoded frame sequence drawn to a <canvas> on scroll
  // (opens across the first half of the scroll runway, plays back across the second
  // half to close again). Smooth by construction — no video seek/decode per frame.
  (function() {{
    var wrapper = document.getElementById('kit-scroll-wrapper');
    var canvas = document.getElementById('kit-canvas');
    if (!wrapper || !canvas) return;
    var ctx = canvas.getContext('2d');
    var frameUrls = {kit_frames_json};
    var images = new Array(frameUrls.length);
    var loadedCount = 0;
    var lastIndex = -1;
    var dpr = window.devicePixelRatio || 1;

    function sizeCanvas() {{
      var rect = canvas.getBoundingClientRect();
      canvas.width = Math.max(1, Math.round(rect.width * dpr));
      canvas.height = Math.max(1, Math.round(rect.height * dpr));
    }}

    function drawIndex(i) {{
      var img = images[i];
      if (!img || !img.complete || img.naturalWidth === 0) return;
      var cw = canvas.width, ch = canvas.height;
      var iw = img.naturalWidth, ih = img.naturalHeight;
      var scale = Math.max(cw / iw, ch / ih);
      var dw = iw * scale, dh = ih * scale;
      var dx = (cw - dw) / 2, dy = (ch - dh) / 2;
      ctx.clearRect(0, 0, cw, ch);
      ctx.drawImage(img, dx, dy, dw, dh);
      lastIndex = i;
    }}

    function update() {{
      var rect = wrapper.getBoundingClientRect();
      var vh = window.innerHeight || document.documentElement.clientHeight;
      var total = rect.height - vh;
      var p = total > 0 ? (-rect.top) / total : 0;
      p = Math.max(0, Math.min(1, p));
      var openness = p <= 0.5 ? p / 0.5 : 1 - (p - 0.5) / 0.5;
      openness = Math.max(0, Math.min(1, openness));
      var eased = openness * openness * (3 - 2 * openness);
      var idx = Math.round(eased * (frameUrls.length - 1));
      if (idx !== lastIndex) drawIndex(idx);
    }}

    var ticking = false;
    function onScroll() {{
      if (ticking) return;
      ticking = true;
      requestAnimationFrame(function() {{ update(); ticking = false; }});
    }}

    sizeCanvas();
    frameUrls.forEach(function(url, i) {{
      var img = new Image();
      img.onload = function() {{
        loadedCount++;
        if (i === 0) drawIndex(0);
        if (loadedCount === frameUrls.length) update();
      }};
      img.src = url;
      images[i] = img;
    }});

    window.addEventListener('scroll', onScroll, {{ passive: true }});
    window.addEventListener('resize', function() {{ sizeCanvas(); lastIndex = -1; onScroll(); }});
  }})();
</script>
</body>
</html>
"""

OUT.write_text(page, encoding="utf-8")
print("wrote", OUT, OUT.stat().st_size, "bytes")

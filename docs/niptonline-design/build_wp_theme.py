"""
Builds a real, standalone WordPress theme for niptonline.se out of the
already-designed/approved static pages in this directory. Real image files
(not base64), real WP permalinks (not claude.ai artifact links), PHP
page templates selected by WordPress's page-{slug}.php convention.

Run once locally, then rsync/scp wordpress-theme/niptonline/ to the server
and activate it.
"""
import re, pathlib, shutil, json

DESIGN_DIR = pathlib.Path(__file__).parent
ASSETS_SRC = DESIGN_DIR / "generated-assets"
THEME_DIR = DESIGN_DIR.parent.parent / "wordpress-theme" / "niptonline"
IMG_DST = THEME_DIR / "assets" / "images"
KIT_FRAMES_DST = THEME_DIR / "assets" / "kit-frames"

MAIN = DESIGN_DIR / "Main.dc.html"
OM_NIPT = DESIGN_DIR / "om-nipt.html"
SA_GAR = DESIGN_DIR / "sa-gar-det-till.html"
VANLIGA = DESIGN_DIR / "vanliga-fragor.html"
OM_OSS = DESIGN_DIR / "om-oss.html"
JAMFOR = DESIGN_DIR / "testnivaer.html"

# ---------------------------------------------------------------------------
# 0. Real WP permalinks for cross-page links (replaces claude.ai artifact URLs)
# ---------------------------------------------------------------------------
LINKS = {
    "https://claude.ai/code/artifact/e97ead75-1ad8-44b6-8b19-c12db9a3d309": "<?php echo esc_url( home_url( '/' ) ); ?>",
    "https://claude.ai/code/artifact/94ffca0b-c9de-4ce2-8e6a-13ff03d46365": "<?php echo esc_url( home_url( '/om-nipt/' ) ); ?>",
    "https://claude.ai/code/artifact/8d4765d5-9422-4613-941b-6ae4d7f011f6": "<?php echo esc_url( home_url( '/sa-gar-det-till/' ) ); ?>",
    "https://claude.ai/code/artifact/79077cce-1c7c-43de-b6ed-7fe36133b511": "<?php echo esc_url( home_url( '/vanliga-fragor/' ) ); ?>",
    "https://claude.ai/code/artifact/23b230bc-5abf-43fd-af05-dfa5af17a5ca": "<?php echo esc_url( home_url( '/om-oss/' ) ); ?>",
    "https://claude.ai/code/artifact/bd6babc8-6897-4cbd-9d54-5b0db2595be8": "<?php echo esc_url( home_url( '/jamfor-provpaket/' ) ); ?>",
}

def replace_links(html):
    for url, php in LINKS.items():
        html = html.replace(f'href="{url}#priser"', f'href="{php}#priser"')
        html = html.replace(f'href="{url}"', f'href="{php}"')
        html = html.replace(f"'{url}'", f"'<?php echo esc_url( home_url( '/' ) ); ?>'")  # JS FAQ etc. (no such case expected, safety net)
    return html

def theme_img(filename):
    return "<?php echo NIPT_THEME_URL; ?>/assets/images/" + filename

def replace_local_images(html):
    # src="filename.ext" -> theme asset URL, for the plain-file (non-base64) sources
    def repl(m):
        fname = m.group(1)
        return f'src="{theme_img(fname)}"'
    return re.sub(r'src="([a-zA-Z0-9_.\-]+\.(?:jpg|jpeg|png|svg))"', repl, html)

# ---------------------------------------------------------------------------
# 1. Copy real image + video + kit-frame assets into the theme
# ---------------------------------------------------------------------------
IMG_DST.mkdir(parents=True, exist_ok=True)
KIT_FRAMES_DST.mkdir(parents=True, exist_ok=True)

IMAGE_FILES = [
    "niptonline-logo.png", "hero-video-poster.jpg", "break-gravid.jpg",
    "ai-provkit.jpg", "ai-provtagning.jpg", "ai-svar.jpg",
    "box-closed.jpg", "box-open-items.jpg",
    "om-nipt-hero.jpg",
    "timeline-step1.jpg", "timeline-step2-real.jpg", "timeline-step3.jpg",
    "timeline-step4-real.jpg", "timeline-step5.jpg",
]
for f in IMAGE_FILES:
    shutil.copy(ASSETS_SRC / f, IMG_DST / f)

shutil.copy(ASSETS_SRC / "hero-video.mp4", THEME_DIR / "assets" / "hero-video.mp4")

kit_frame_paths = sorted((ASSETS_SRC / "kit-frames").glob("frame-*.jpg"))
assert kit_frame_paths, "no kit-frames found"
for p in kit_frame_paths:
    shutil.copy(p, KIT_FRAMES_DST / p.name)

print(f"copied {len(IMAGE_FILES)} images, 1 video, {len(kit_frame_paths)} kit frames")

# ---------------------------------------------------------------------------
# 2. Style block (shared design tokens + per-page additions), merged once
# ---------------------------------------------------------------------------
main_src = MAIN.read_text(encoding="utf-8")
base_style = re.search(r"<style>\s*(.*?)</style>", main_src, re.S).group(1)

def page_extra_style(path):
    """Pages built by the python builders embed style_block + extra rules
    inside their own <style> tag; the extra rules come after the (identical)
    base_style content. Diff them out so we don't duplicate base tokens."""
    text = path.read_text(encoding="utf-8")
    full = re.search(r"<style>(.*?)</style>", text, re.S).group(1)
    idx = full.find(base_style)
    assert idx != -1, f"base style not found verbatim in {path.name}"
    return full[idx + len(base_style):]

extra_styles = []
for p in [OM_NIPT, SA_GAR, VANLIGA, OM_OSS, JAMFOR]:
    extra = page_extra_style(p).strip()
    if extra:
        extra_styles.append(f"/* --- extra styles from {p.name} --- */\n" + extra)

full_css = base_style.strip() + "\n\n" + "\n\n".join(extra_styles)
(THEME_DIR / "style.css").write_text(
    "/*\nTheme Name: niptonline\nDescription: Custom theme for niptonline.se\nVersion: 1.0.0\nAuthor: niptonline.se\n*/\n\n" + full_css + "\n",
    encoding="utf-8",
)
print("wrote style.css", len(full_css), "bytes of CSS")

# ---------------------------------------------------------------------------
# 3. Reverse-lookup: base64 data-URI -> real theme image URL, for the pages
#    that were built with embedded base64 (om-nipt.html, sa-gar-det-till.html,
#    vanliga-fragor.html, om-oss.html, testnivaer.html, niptonline-live-preview.html).
#    Exact string match on the base64 payload - deterministic, no fuzzy matching.
# ---------------------------------------------------------------------------
import base64 as b64mod

B64_TO_FILENAME = {}
for f in IMAGE_FILES:
    mime = "image/png" if f.endswith(".png") else "image/jpeg"
    data = b64mod.b64encode((ASSETS_SRC / f).read_bytes()).decode("ascii")
    B64_TO_FILENAME[f"data:{mime};base64,{data}"] = f

def replace_b64_images(html):
    for datauri, fname in B64_TO_FILENAME.items():
        html = html.replace(f'src="{datauri}"', f'src="{theme_img(fname)}"')
    remaining = re.findall(r'src="(data:image/[^"]{0,40})', html)
    if remaining:
        print("  WARNING: unmapped base64 image(s) start with:", remaining)
    return html

def extract_body(path, start_marker, end_marker):
    text = path.read_text(encoding="utf-8")
    start = text.index(start_marker)
    end = text.index(end_marker, start)
    body = text[start:end]
    body = replace_b64_images(body)
    body = replace_local_images(body)
    body = replace_links(body)
    return body.strip()

OUT_DIR = DESIGN_DIR / "wp-body-fragments"
OUT_DIR.mkdir(exist_ok=True)

fragments = {
    "om-nipt": extract_body(OM_NIPT, "<!-- HERO -->", "<!-- FOOTER -->"),
    "sa-gar-det-till": extract_body(SA_GAR, "<!-- SCROLL-DRIVEN TIMELINE", "<!-- FOOTER -->"),
    "vanliga-fragor": extract_body(VANLIGA, "<!-- HERO -->", "<!-- FOOTER -->"),
    "om-oss": extract_body(OM_OSS, "<!-- HERO -->", "<!-- FOOTER -->"),
    "jamfor-provpaket": extract_body(JAMFOR, "<!-- HERO -->", "<!-- FOOTER -->"),
}
for slug, frag in fragments.items():
    (OUT_DIR / f"{slug}.html").write_text(frag, encoding="utf-8")
    print(f"wrote fragment {slug}.html ({len(frag)} bytes)")

# ---------------------------------------------------------------------------
# 4. Page-specific inline JS (sa-gar-det-till's timeline data embeds base64
#    images as bare JSON string values, not src="..." attributes - needs its
#    own replacement pass).
# ---------------------------------------------------------------------------
def replace_b64_in_js(js):
    for datauri, fname in B64_TO_FILENAME.items():
        js = js.replace(f'"{datauri}"', f'"{theme_img(fname)}"')
    remaining = re.findall(r'"(data:image/[^"]{0,40})', js)
    if remaining:
        print("  WARNING: unmapped base64 image(s) in JS start with:", remaining)
    return js

sa_gar_text = SA_GAR.read_text(encoding="utf-8")
js_start = sa_gar_text.index("var steps = ")
# The trailing reveal-observer block duplicates what's already in site.js - cut it.
js_end = sa_gar_text.index("var observer = new IntersectionObserver", js_start)
sa_gar_js = replace_b64_in_js(sa_gar_text[js_start:js_end].rstrip())
(OUT_DIR / "sa-gar-det-till.js").write_text(sa_gar_js, encoding="utf-8")
print(f"wrote sa-gar-det-till.js ({len(sa_gar_js)} bytes)")

# ---------------------------------------------------------------------------
# 5. Homepage (front-page.php) - built straight from Main.dc.html (clean
#    filename-based <img> refs, no base64), with the same hero-video / kit-
#    canvas / FAQ-list transforms build_preview.py already uses, but pointing
#    at real theme asset URLs (incl. the 108 real kit-frame JPGs on disk)
#    instead of embedding everything as base64.
# ---------------------------------------------------------------------------
m = re.search(r"<x-dc>(.*)</x-dc>", main_src, re.S)
home_body = m.group(1).replace("<helmet>", "").replace("</helmet>", "")
# Drop the <style>...</style> block - it's already in style.css via wp_head().
home_body = re.sub(r"<style>.*?</style>", "", home_body, count=1, flags=re.S)
# Drop the Google Fonts <link> - enqueued in functions.php instead.
home_body = re.sub(r'<link rel="stylesheet" href="https://fonts\.googleapis\.com[^"]*">\s*', "", home_body)
# header.php/footer.php already cover the <header>...</header> and
# <footer>...</footer> + sticky-cta chrome - keep only what's between them.
content_start = home_body.index("</header>") + len("</header>")
content_end = home_body.index("<footer")
home_body = home_body[content_start:content_end]

hero_img_pattern = re.compile(r'<img src="hero-video-poster[^"]*\.jpg"[^>]*>')
hero_replacement = (
    '<video autoplay muted loop playsinline poster="__HERO_POSTER__" '
    'style="width:100%;height:100%;object-fit:cover;object-position:40% 35%;display:block;">'
    '<source src="__HERO_VIDEO__" type="video/mp4"></video>'
)
home_body, n = hero_img_pattern.subn(hero_replacement, home_body)
assert n == 1, f"expected 1 hero image match, got {n}"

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
home_body, n = kit_pattern.subn(kit_replacement, home_body)
assert n == 1, f"expected 1 kit image-pair match, got {n}"

faq_pattern = re.compile(r'<sc-for list="\{\{faqItems\}\}".*?</sc-for>', re.S)
home_body, n = faq_pattern.subn('<div id="faq-list"></div>', home_body)
assert n == 1, f"expected 1 FAQ template match, got {n}"

home_body = replace_local_images(home_body)
home_body = replace_links(home_body)
home_body = home_body.replace("__HERO_POSTER__", theme_img("hero-video-poster.jpg"))
home_body = home_body.replace("__HERO_VIDEO__", "<?php echo NIPT_THEME_URL; ?>/assets/hero-video.mp4")
home_body = home_body.replace("__KIT_POSTER__", theme_img("box-closed.jpg"))

(OUT_DIR / "front-page-body.html").write_text(home_body.strip(), encoding="utf-8")
print(f"wrote front-page-body.html ({len(home_body)} bytes)")

kit_frame_names_json = json.dumps([p.name for p in kit_frame_paths])
(OUT_DIR / "kit-frame-names.json").write_text(kit_frame_names_json, encoding="utf-8")
print(f"wrote kit-frame-names.json ({len(kit_frame_paths)} frames)")

#!/bin/bash
# Kontrollerar att assets/nipt-nb.js är exakt det som generatorn (tools/i18n-nb/gen.py) ger av ordlistorna.
# Någon har tidigare lagt rader direkt i den genererade filen; de försvann nästa gång filen genererades om.
# Ändra alltid ordlistorna (dict_app.py / dict_hd.py) och kör: python3 tools/i18n-nb/gen.py
cd "$(dirname "$0")/../.." || exit 2
T="$(mktemp)"; trap 'rm -f "$T"' EXIT
python3 tools/i18n-nb/gen.py "$T" >/dev/null || { echo "FEL: generatorn misslyckades"; exit 1; }
if cmp -s "$T" wordpress-plugin/niptonline-checkout/assets/nipt-nb.js; then echo "ok: nipt-nb.js stämmer med ordlistorna"; else
  echo "FEL: assets/nipt-nb.js skiljer sig från det generatorn ger. Lägg ändringen i tools/i18n-nb/dict_app.py (eller dict_hd.py) och kör: python3 tools/i18n-nb/gen.py"
  diff <(sed 's/", "/"\n"/g' "$T" | sort) <(sed 's/", "/"\n"/g' wordpress-plugin/niptonline-checkout/assets/nipt-nb.js | sort) | head -10; exit 1; fi

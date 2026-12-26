#!/bin/bash
# Körs PÅ SERVERN av tools/deploy-no-install.sh vid återställning. Tar bort BARA det installationen skapade:
#   - mappen $ROOT/$NEWDIR, och bara om den innehåller markören .mbp-no-install
#   - databastabeller vars namn börjar med $PREFIX (kontrolleras en och en)
# Allt annat (den svenska sajten, dess tabeller) lämnas orört.
set -u
ROOT="${ROOT:-public_html}"; NEWDIR="${NEWDIR:-no-ny}"; PREFIX="${PREFIX:-no_}"
D="$ROOT/$NEWDIR"
case "$NEWDIR" in ""|.|..|*/*|public_html) echo "FEL: ogiltigt mappnamn"; exit 2;; esac
[ "$PREFIX" = "no_" ] || { echo "FEL: väntade prefixet no_"; exit 2; }
MAINPREFIX="$(wp --path="$ROOT" --skip-plugins --skip-themes config get table_prefix 2>/dev/null | tail -1)"
[ -n "$MAINPREFIX" ] && [ "$MAINPREFIX" != "$PREFIX" ] || { echo "FEL: oväntat prefix"; exit 2; }
TABLES="$(wp --path="$ROOT" --skip-plugins --skip-themes db query "SHOW TABLES LIKE 'no\\_%'" --skip-column-names 2>/dev/null | grep -E '^no_[A-Za-z0-9_]+$' || true)"
if [ -n "$TABLES" ]; then
  LIST="$(echo "$TABLES" | sed 's/.*/`&`/' | paste -sd, -)"
  wp --path="$ROOT" --skip-plugins --skip-themes db query "DROP TABLE IF EXISTS $LIST" && echo "  tabeller borttagna: $(echo "$TABLES" | wc -l | tr -d ' ') st (prefix $PREFIX)" || echo "  FEL vid borttagning av tabeller"
else
  echo "  inga tabeller med prefixet $PREFIX"
fi
if [ -d "$D" ]; then
  if [ -f "$D/.mbp-no-install" ]; then rm -rf "$D" && echo "  mappen $D borttagen (markör verifierad)"; else echo "  FEL: $D saknar markör – lämnas orörd"; exit 3; fi
else
  echo "  mappen $D finns inte"
fi

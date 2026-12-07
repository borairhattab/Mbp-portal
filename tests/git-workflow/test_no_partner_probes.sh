#!/bin/bash
# Vaktar att deploy-skript inte skickar anrop UTAN nyckel mot /partner/* (varje sådant räknas som felaktigt försök per IP:
# 10 st på 15 min ger 429 och en frisk deploy rullas tillbaka i onödan, se tools/lib-health.sh).
#   bash tests/git-workflow/test_no_partner_probes.sh
# Nya skript ska använda mbp_partner_guard i stället. Undantagen nedan är historiska engångsskript som redan körts, eller
# skript som medvetet testar spärren (retry-after). Lägg inte till nya undantag utan att det finns en tydlig anledning.
cd "$(cd "$(dirname "$0")/../.." && pwd)" || exit 2
ALLOW="deploy-provitalia-steg2.sh deploy-provitalia-steg3.sh deploy-provitalia-steg4.sh deploy-retry-after.sh"
bad=0
for f in tools/deploy-*.sh; do
  b="$(basename "$f")"; case " $ALLOW " in *" $b "*) continue;; esac
  hits="$(grep -v '^[[:space:]]*#' "$f" | grep -n '\(http \|curl\).*partner/\|partner/.*\(http \|curl\)')"
  if [ -n "$hits" ]; then echo "  FEL  $b anropar /partner/ utan nyckel:"; echo "$hits" | sed 's/^/         /'; bad=$((bad+1)); fi
  if grep -q 'partner_noauth' "$f"; then echo "  FEL  $b använder gamla partner_noauth"; bad=$((bad+1)); fi
done
[ -f tools/lib-health.sh ] || { echo "  FEL  tools/lib-health.sh saknas"; bad=$((bad+1)); }
for b in deploy-klocka-sms.sh; do grep -q 'lib-health.sh' "tools/$b" || { echo "  FEL  mallen $b laddar inte lib-health.sh"; bad=$((bad+1)); }; done
if [ "$bad" -eq 0 ]; then echo "Alla tester gick bra (inga anrop utan nyckel mot /partner/ i deploy-skripten)"; else echo "$bad fel"; exit 1; fi

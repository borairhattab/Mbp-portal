#!/bin/bash
# Jämför det som ligger LIVE mot en commit (standard: main) i git. Läser bara, ändrar ingenting.
#   tools/drift-check.sh [ref] [--notify]
# Exporterar commiten till en tillfällig katalog och kör tools/live-sync.sh check där, så att resultatet inte påverkas av
# ocommittade filer i någon arbetsyta. Avslutar med fel om live skiljer sig från commiten ("drift").
# Drift betyder att någon ändrat live utan att det finns i git (eller tvärtom). Åtgärd:
#   tools/new-session.sh drift-$(date +%Y%m%d) ; cd ../mbp-drift-… ; tools/live-sync.sh pull ; granska med git diff ; committa ;
#   tools/ship.sh --no-deploy
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
REF="main"; NOTIFY=0
for a in "$@"; do case "$a" in --notify) NOTIFY=1;; *) REF="$a";; esac; done

T="$(mktemp -d "${TMPDIR:-/tmp}/mbp-drift-XXXXXX")"
trap 'rm -rf "$T"' EXIT
git archive "$REF" 2>/dev/null | tar -x -C "$T" || { echo "FEL: kunde inte exportera $REF"; exit 2; }
OUT="$(cd "$T" && tools/live-sync.sh check 2>&1)"; RC=$?
if [ $RC -eq 0 ]; then
  echo "Ingen drift: live är identisk med $REF ($(git rev-parse --short "$REF"))."
  exit 0
fi
echo "DRIFT: live skiljer sig från $REF ($(git rev-parse --short "$REF")):"
echo "$OUT" | grep -v '^OK ' | head -40
echo "(Kan också bero på att servern inte nåddes. Kör om om du är osäker.)"
[ "$NOTIFY" = 1 ] && command -v osascript >/dev/null && osascript -e 'display notification "Live skiljer sig från main. Kör tools/drift-check.sh" with title "MBP Portal"' >/dev/null 2>&1
exit 1

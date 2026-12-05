#!/bin/bash
# Snabb lägesrapport (några sekunder) som skrivs ut när en Claude-session startar (SessionStart-hook), eller körs för hand.
# Läser bara. Varnar för det som tidigare gjort att main och live hamnade ur synk. Avslutar alltid med 0.
HERE="$(cd "$(dirname "$0")/.." && pwd)"
cd "$HERE" || exit 0
. tools/lib-git.sh
MAIN="$(main_dir)"; [ -n "$MAIN" ] || { echo "[MBP git] hittar ingen main-yta"; exit 0; }
W=0; say() { echo "  $*"; }; flag() { echo "  ⚠ $*"; W=$((W+1)); }

echo "[MBP git-läge] Läs mbp-portal/CLAUDE.md: egen arbetsyta per session, leverera med tools/ship.sh."
here="$(git -C "${CLAUDE_PROJECT_DIR:-$PWD}" rev-parse --show-toplevel 2>/dev/null || true)"
if [ -z "$here" ] || [ "$here" = "$MAIN" ]; then
  flag "Sessionen står inte i en egen arbetsyta. Skapa en innan du ändrar något: tools/new-session.sh <ämne>   (arbeta aldrig direkt i $MAIN)"
else
  say "Arbetsyta: $here (gren $(git -C "$here" rev-parse --abbrev-ref HEAD))"
fi

n="$(dirty_count "$MAIN")"
[ "$n" != "0" ] && flag "Main-ytan har $n ocommittade ändringar (den ska vara ren). Ta reda på vems de är innan något deployas: git -C \"$MAIN\" status"
say "main = $(git -C "$MAIN" rev-parse --short main) ($(git -C "$MAIN" log -1 --format=%cd --date=short main)), senaste live-tagg: $(git -C "$MAIN" tag -l 'live-*' --sort=-creatordate | head -1)"

# Andra arbetsytor: ocommitterat arbete och grenar som ligger efter main
git worktree list --porcelain | awk '/^worktree /{sub(/^worktree /,""); w=$0} /^branch /{sub(/^branch refs\/heads\//,""); print w "|" $0}' | while IFS='|' read -r wt br; do
  [ "$wt" = "$MAIN" ] && continue
  d="$(dirty_count "$wt")"; ahead="$(git rev-list --count main.."$br" 2>/dev/null)"; behind="$(git rev-list --count "$br"..main 2>/dev/null)"
  echo "  arbetsyta $(basename "$wt") ($br): $d ocommittade, $ahead commits före main, $behind efter"
done

# Live-markör: senaste commit som deployades via ship.sh måste finnas i main
if [ "${SHIP_OFFLINE:-0}" != 1 ]; then
  M="$(ssh -i "$HOME/.ssh/mbp_portal" -o BatchMode=yes -o ConnectTimeout=5 minablodprover.se@ssh.simply.com 'cat mbp-backups/DEPLOYED_COMMIT 2>/dev/null' 2>/dev/null | head -1)"
  if [ -z "$M" ]; then say "Live-markör: saknas än (skrivs vid nästa deploy med tools/ship.sh), eller servern nåddes inte. Kör vid behov: tools/drift-check.sh"
  else
    sha="${M%% *}"
    if git -C "$MAIN" merge-base --is-ancestor "$sha" main 2>/dev/null; then say "Live-markör: ${sha:0:7} finns i main ($(echo "$M" | cut -d' ' -f2))"
    else flag "Live-markören ${sha:0:7} finns INTE i main: något har deployats utanför git. Kör tools/drift-check.sh"; fi
  fi
fi
if git -C "$MAIN" remote | grep -q '^origin$'; then
  u="$(git -C "$MAIN" rev-list --count origin/main..main 2>/dev/null)"
  [ -n "$u" ] && [ "$u" != "0" ] && say "$u commits i main väntar på auto-push till GitHub (körs var femte minut)"
  launchctl list 2>/dev/null | grep -q 'se.mbp.auto-push' || flag "Auto-push-jobbet är inte installerat/laddat: GitHub uppdateras inte. Se tools/launchd/se.mbp.auto-push.plist"
  tail -1 "$HOME/Library/Logs/mbp-auto-push.log" 2>/dev/null | grep -q 'LARM' && flag "Auto-push larmade senast: $(tail -1 "$HOME/Library/Logs/mbp-auto-push.log" | cut -c1-150)"
fi
[ $W -eq 0 ] && say "Inga varningar."
echo "  Fullständig kontroll mot live (tar en halv minut): tools/drift-check.sh"
exit 0

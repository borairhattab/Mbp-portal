#!/bin/bash
# Tar bort en sessions arbetsyta och gren, men bara om allt är levererat (sammanslaget i main) och rent.
#   tools/end-session.sh <ämne>
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-git.sh

TOPIC="${1:-}"; [ -n "$TOPIC" ] || die "ange ämnet (som i tools/new-session.sh)"
MAIN="$(main_dir)"; DIR="$(dirname "$MAIN")/mbp-$TOPIC"; BR="feat/$TOPIC"
[ -d "$DIR" ] || die "$DIR finns inte"
[ "$(dirty_count "$DIR")" = "0" ] || die "arbetsytan har ocommittade ändringar. Committa och leverera (tools/ship.sh) eller kasta dem medvetet först"
git -C "$MAIN" merge-base --is-ancestor "$BR" main || die "$BR är inte sammanslagen i main: allt som inte levererats skulle försvinna. Kör tools/ship.sh först"
# node_modules är en symlänk till main-ytans: ta bort länken så att inget följs av misstag.
[ -L "$DIR/portal-frontend/node_modules" ] && rm "$DIR/portal-frontend/node_modules"
git -C "$MAIN" worktree remove --force "$DIR" || die "kunde inte ta bort arbetsytan"
git -C "$MAIN" branch -d "$BR" >/dev/null || die "grenen $BR kunde inte tas bort"
echo "Borttagen: $DIR och grenen $BR (allt fanns i main)."

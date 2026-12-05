#!/bin/bash
# Skapar en egen arbetsyta och gren för en session/uppgift, från aktuell main.
#   tools/new-session.sh <ämne>        t.ex. tools/new-session.sh sms-mall   ->  ../mbp-sms-mall på grenen feat/sms-mall
# Regel: ingen redigerar i main-ytan. Varje session jobbar i sin egen arbetsyta, så att ingen råkar leverera någon annans halvfärdiga arbete.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-git.sh

TOPIC="${1:-}"
[[ "$TOPIC" =~ ^[a-z0-9][a-z0-9-]{1,40}$ ]] || die "ange ett ämne med a-z, 0-9 och bindestreck (t.ex. sms-mall)"
MAIN="$(main_dir)"; [ -n "$MAIN" ] || die "hittar ingen arbetsyta med main utcheckad"
DIR="$(dirname "$MAIN")/mbp-$TOPIC"; BR="feat/$TOPIC"
[ -e "$DIR" ] && die "$DIR finns redan"
git -C "$MAIN" show-ref --verify --quiet "refs/heads/$BR" && die "grenen $BR finns redan (tidigare session?). Välj annat namn eller städa: tools/end-session.sh $TOPIC"

git -C "$MAIN" worktree add -q "$DIR" -b "$BR" main || die "kunde inte skapa arbetsytan"
# Delade beroenden och lokal konfiguration (ignorerade av git) så att bygget fungerar direkt.
mkdir -p "$DIR/portal-frontend"
[ -d "$MAIN/portal-frontend/node_modules" ] && ln -s "$MAIN/portal-frontend/node_modules" "$DIR/portal-frontend/node_modules"
[ -f "$MAIN/portal-frontend/.env.local" ] && cp "$MAIN/portal-frontend/.env.local" "$DIR/portal-frontend/.env.local"
echo "Klart. Din arbetsyta:"
echo "  cd \"$DIR\""
echo "  gren: $BR (utgår från main $(git -C "$MAIN" rev-parse --short main))"
echo "Arbetsgång: ändra -> bygg/testa -> committa -> tools/ship.sh tools/<deploy-skript>.sh   (eller tools/ship.sh --no-deploy för ändringar som inte ska ut på live)"
echo "Städa sedan: tools/end-session.sh $TOPIC"

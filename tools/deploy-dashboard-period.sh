#!/bin/bash
# Driftsättning av portalens periodfilter för försäljning (bara frontend: bundle, css och index.html).
#
#   tools/deploy-dashboard-period.sh check            – läser bara
#   tools/deploy-dashboard-period.sh deploy           – backup, uppladdning, kontroller, automatisk återställning vid fel
#   tools/deploy-dashboard-period.sh rollback <mapp>  – återställer index.html från en backup
#
# index.html laddas upp sist och pekar då på den nya bundlen. Den gamla bundlen ligger kvar (ofarligt).
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
MODE="${1:-check}"
SSH_KEY="$HOME/.ssh/mbp_portal"; HOST="minablodprover.se@ssh.simply.com"
SITE="https://minablodprover.se"; API="$SITE/wp-json/mbp/v1"; PORTAL="public_html/portal"
BASE_COMMIT="7addadc"   # live före ändringen (main)
mk()  { ssh -i "$SSH_KEY" -o BatchMode=yes "$HOST" "$@"; }
up()  { scp -q -i "$SSH_KEY" -o BatchMode=yes "$1" "$HOST:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
[ "$(mk "cat $PORTAL/index.html")" = "$(git show "$BASE_COMMIT:portal-frontend/dist/index.html")" ] && ok "live portal index.html == basversionen" || fail_pre "live index.html skiljer från $BASE_COMMIT"
JS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' portal-frontend/dist/index.html | head -1)"
CSS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.css' portal-frontend/dist/index.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle"
[ -n "$CSS" ] && [ -f "portal-frontend/dist/$CSS" ] && ok "css $CSS finns" || fail_pre "dist saknar css"
grep -q "Eget datumintervall" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen innehåller periodfiltret" || fail_pre "bundlen är byggd före ändringen (kör npm run build)"
[ -z "$(git status --porcelain portal-frontend/src portal-frontend/dist)" ] && ok "arbetsytan är committad" || fail_pre "ocommittade ändringar"
snap() { echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"; echo "packages=$(curl -s -m 20 $API/niptonline/packages | md5s)"; echo "packages_code=$(http $API/niptonline/packages)"; }
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/dashboard-period-$TS"
rollback() { local b="$1"; echo "== ÅTERSTÄLLER från $b"; mk "cp -p $b/portal-index.html $PORTAL/index.html" && echo "  återställt: portalens index.html" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $b"; echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/)"; }
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"; mk "mkdir -p $BK && cp -p $PORTAL/index.html $BK/portal-index.html && ls $BK" || { echo "BACKUP MISSLYCKADES"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== Portalens frontend"
up "portal-frontend/dist/$JS" "$PORTAL/$JS" || die "uppladdning bundle"
up "portal-frontend/dist/$CSS" "$PORTAL/$CSS" || die "uppladdning css"
c="$(http $SITE/portal/$JS)"; [ "$c" = "200" ] && ok "bundlen svarar 200" || die "bundlen svarar $c"
up "portal-frontend/dist/index.html" "$PORTAL/index.html" || die "uppladdning index.html"
curl -s -m 20 "$SITE/portal/" | grep -q "$JS" && ok "portalen pekar på den nya bundlen" || die "portalen pekar inte på $JS"
echo "== Slutkontroll"; check_same "slutkontroll"; ok "sajt, portal och niptonline-kassa oförändrade"
junk="$(mk "find $PORTAL -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-dashboard-period.sh rollback $BK)"

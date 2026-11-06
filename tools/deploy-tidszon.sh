#!/bin/bash
# Driftsättning av tidszonsfixen (orderdatum, betaldatum, orderanteckningar och åtkomstlogg visades 1–2 h fel).
#
#   tools/deploy-tidszon.sh check            – läser bara: förkontroller + utgångsläge, laddar INTE upp
#   tools/deploy-tidszon.sh deploy           – backup, uppladdning, lint, kontroller, automatisk återställning vid fel
#   tools/deploy-tidszon.sh rollback <mapp>  – återställer manuellt från en backup
#
# FILORDNING: db.php först (innehåller den nya hjälpfunktionen), sedan filerna som anropar den, sist frontend.

set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
MODE="${1:-check}"

SSH_KEY="$HOME/.ssh/mbp_portal"
HOST="minablodprover.se@ssh.simply.com"
SITE="https://minablodprover.se"
API="$SITE/wp-json/mbp/v1"
PLUG="public_html/wp-content/plugins/mbp-portal-api"
PORTAL="public_html/portal"
LP="wordpress-plugin/mbp-portal-api"
BASE_COMMIT="12b4944"   # live efter steg 4 (main)
MODIFIED=(includes/db.php includes/rest/orders.php includes/rest/nipt-process.php includes/rest/logs.php)

mk()  { ssh -i "$SSH_KEY" -o BatchMode=yes "$HOST" "$@"; }
up()  { scp -q -i "$SSH_KEY" -o BatchMode=yes "$1" "$HOST:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }

pre_ok=1
fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
for f in "${MODIFIED[@]}"; do
  live="$(mk "cat $PLUG/$f")"
  base="$(git show "$BASE_COMMIT:$LP/$f")"
  [ "$live" = "$base" ] && ok "live $f == basversionen" || fail_pre "live $f skiljer från $BASE_COMMIT (ändrad sedan dess?)"
done
[ "$(mk "cat $PORTAL/index.html")" = "$(git show "$BASE_COMMIT:portal-frontend/dist/index.html")" ] && ok "live portal index.html == basversionen" || fail_pre "live portal index.html skiljer från $BASE_COMMIT"
for f in "${MODIFIED[@]}"; do [ -f "$LP/$f" ] || fail_pre "saknas lokalt: $f"; done
JS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' portal-frontend/dist/index.html | head -1)"
CSS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.css' portal-frontend/dist/index.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle (kör npm run build)"
[ -n "$CSS" ] && [ -f "portal-frontend/dist/$CSS" ] && ok "css $CSS finns" || fail_pre "dist saknar css"
grep -q "Europe/Stockholm" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen innehåller tidszonsfixen" || fail_pre "bundlen är byggd före fixen (kör npm run build)"
[ -z "$(git status --porcelain wordpress-plugin portal-frontend/src portal-frontend/dist)" ] && ok "arbetsytan är committad" || fail_pre "ocommittade ändringar i koden"

snap() {
  echo "home=$(http $SITE/)"
  echo "portal=$(http $SITE/portal/)"
  echo "auth_me=$(http $API/auth/me)"
  echo "packages=$(curl -s -m 20 $API/niptonline/packages | md5s)"
  echo "packages_code=$(http $API/niptonline/packages)"
}
echo "== Utgångsläge på live (före)"
BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "portal=200" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"

if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

# ---------------------------------------------------------------------------
TS="$(date +%Y%m%d-%H%M%S)"
BK="mbp-backups/tidszon-$TS"

rollback() {
  local b="$1"
  echo "== ÅTERSTÄLLER från $b"
  mk "cp -p $b/db.php $PLUG/includes/db.php && cp -p $b/orders.php $PLUG/includes/rest/orders.php && cp -p $b/nipt-process.php $PLUG/includes/rest/nipt-process.php && cp -p $b/logs.php $PLUG/includes/rest/logs.php && cp -p $b/portal-index.html $PORTAL/index.html" \
    && echo "  återställt: db.php, orders.php, nipt-process.php, logs.php, portalens index.html" \
    || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – gör det för hand, backup: $b"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
mk "mkdir -p $BK && cp -p $PLUG/includes/db.php $BK/ && cp -p $PLUG/includes/rest/orders.php $BK/ && cp -p $PLUG/includes/rest/nipt-process.php $BK/ && cp -p $PLUG/includes/rest/logs.php $BK/ && cp -p $PORTAL/index.html $BK/portal-index.html && ls $BK" \
  || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }

die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
# Tre försök med paus: ett enstaka nätverks-/värdhack (svar 000) ska inte ge återställning, men ett bestående fel ska det.
check_same() {
  local a i
  for i in 1 2 3; do
    a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0
    echo "  (försök $i avvek, väntar och provar igen)"; sleep 6
  done
  echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"
}

echo "== 1. db.php (ny hjälpfunktion)"
up "$LP/includes/db.php" "$PLUG/includes/db.php" || die "uppladdning db.php"
mk "php -l $PLUG/includes/db.php" >/dev/null || die "php -l db.php"
sleep 2; check_same "efter db.php"
ok "db.php uppladdad och lintad, sajt och niptonline-kassa oförändrade"

echo "== 2. orders.php, nipt-process.php, logs.php"
for f in includes/rest/orders.php includes/rest/nipt-process.php includes/rest/logs.php; do
  up "$LP/$f" "$PLUG/$f" || die "uppladdning $f"
  mk "php -l $PLUG/$f" >/dev/null || die "php -l $f"
  ok "$f uppladdad och lintad"
done
sleep 2; check_same "efter övriga plugin-filer"
ok "sajt, portal och niptonline-kassa oförändrade"

echo "== 3. Kontroll av den nya funktionen på live"
w="$(mk "cd public_html && wp eval 'echo function_exists(\"mbp_portal_wc_datetime_to_iso\") ? \"fn-ok \" . mbp_portal_wc_datetime_to_iso( new WC_DateTime( \"2026-11-06 08:12:10\", new DateTimeZone( \"UTC\" ) ) ) : \"fn-saknas\";' 2>/dev/null | tail -1")"
[ "$w" = "fn-ok 2026-11-06T09:12:10+01:00" ] && ok "helper ger rätt tid: $w" || die "helper gav '$w' (väntade fn-ok 2026-11-06T09:12:10+01:00)"

echo "== 4. Portalens frontend"
up "portal-frontend/dist/$JS"  "$PORTAL/$JS"  || die "uppladdning bundle"
up "portal-frontend/dist/$CSS" "$PORTAL/$CSS" || die "uppladdning css"
c="$(http $SITE/portal/$JS)"; [ "$c" = "200" ] && ok "bundlen svarar 200" || die "bundlen svarar $c"
up "portal-frontend/dist/index.html" "$PORTAL/index.html" || die "uppladdning index.html"
curl -s -m 20 "$SITE/portal/" | grep -q "$JS" && ok "portalen pekar på den nya bundlen" || die "portalen pekar inte på $JS"

echo "== Slutkontroll"
check_same "slutkontroll"; ok "allt oförändrat där det ska vara"
junk="$(mk "find $PLUG $PORTAL -newer $BK -name '._*' 2>/dev/null | head -3")"
[ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"

echo
echo "KLART. Backup: $BK   (återställ med: tools/deploy-tidszon.sh rollback $BK)"
echo "Kör nu: tools/live-sync.sh check"

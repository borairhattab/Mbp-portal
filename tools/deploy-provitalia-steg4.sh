#!/bin/bash
# Driftsättning av Provitalia steg 4 (provsvar-PDF, hämtning/kvittens, radering, flerval).
#
#   tools/deploy-provitalia-steg4.sh check            – läser bara: förkontroller + utgångsläge, laddar INTE upp
#   tools/deploy-provitalia-steg4.sh deploy           – backup, uppladdning, lint, kontroller, automatisk återställning vid fel
#   tools/deploy-provitalia-steg4.sh rollback <mapp>  – återställer manuellt från en backup
#
# FILORDNING (viktig): ändrade filer anropar funktioner i partner-results.php. Därför:
#   1. partner-results.php (ny, läses ännu inte in av någon)
#   2. mbp-portal-api.php  (läser in filen och registrerar rutterna)
#   3. partner-api.php, partner-webhooks.php, rest/orders.php
#   4. portalens frontend: bundle + css först, index.html sist
# Misslyckas något återställs backupen automatiskt.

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
BASE_COMMIT="035875b"   # live efter steg 3 (main)
MODIFIED=(mbp-portal-api.php includes/partner-api.php includes/partner-webhooks.php includes/rest/orders.php)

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
mk "test ! -e $PLUG/includes/partner-results.php" && ok "partner-results.php finns inte på live än" || fail_pre "partner-results.php finns redan på live"
[ "$(mk "cat $PORTAL/index.html")" = "$(git show "$BASE_COMMIT:portal-frontend/dist/index.html")" ] && ok "live portal index.html == basversionen" || fail_pre "live portal index.html skiljer från $BASE_COMMIT"
for f in "${MODIFIED[@]}" includes/partner-results.php; do [ -f "$LP/$f" ] || fail_pre "saknas lokalt: $f"; done
JS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' portal-frontend/dist/index.html | head -1)"
CSS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.css' portal-frontend/dist/index.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle (kör npm run build)"
[ -n "$CSS" ] && [ -f "portal-frontend/dist/$CSS" ] && ok "css $CSS finns" || fail_pre "dist saknar css"
grep -q "Redo att raderas" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen innehåller steg 4" || fail_pre "bundlen är byggd före steg 4 (kör npm run build)"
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
BK="mbp-backups/provitalia-steg4-$TS"

rollback() {
  local b="$1"
  echo "== ÅTERSTÄLLER från $b"
  mk "cp -p $b/mbp-portal-api.php $PLUG/mbp-portal-api.php && cp -p $b/partner-api.php $PLUG/includes/partner-api.php && cp -p $b/partner-webhooks.php $PLUG/includes/partner-webhooks.php && cp -p $b/orders.php $PLUG/includes/rest/orders.php && rm -f $PLUG/includes/partner-results.php && cp -p $b/portal-index.html $PORTAL/index.html" \
    && echo "  återställt: mbp-portal-api.php, partner-api.php, partner-webhooks.php, orders.php, partner-results.php borttagen, portalens index.html" \
    || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – gör det för hand, backup: $b"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
mk "mkdir -p $BK && cp -p $PLUG/mbp-portal-api.php $BK/ && cp -p $PLUG/includes/partner-api.php $BK/ && cp -p $PLUG/includes/partner-webhooks.php $BK/ && cp -p $PLUG/includes/rest/orders.php $BK/ && cp -p $PORTAL/index.html $BK/portal-index.html && ls $BK" \
  || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }

die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a; a="$(snap)"; [ "$a" = "$BEFORE" ] || { echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }; }

echo "== 1. Ny fil: partner-results.php"
up "$LP/includes/partner-results.php" "$PLUG/includes/partner-results.php" || die "uppladdning partner-results.php"
mk "php -l $PLUG/includes/partner-results.php" >/dev/null || die "php -l partner-results.php"
ok "uppladdad och lintad (ännu inte inläst)"

echo "== 2. Huvudfilen (läser in resultatfilen)"
up "$LP/mbp-portal-api.php" "$PLUG/mbp-portal-api.php" || die "uppladdning mbp-portal-api.php"
mk "php -l $PLUG/mbp-portal-api.php" >/dev/null || die "php -l mbp-portal-api.php"
sleep 2; check_same "efter huvudfilen"
ok "resultatkoden är inläst, sajt och niptonline-kassa oförändrade"

echo "== 3. partner-api.php, partner-webhooks.php, orders.php"
for f in includes/partner-api.php includes/partner-webhooks.php includes/rest/orders.php; do
  up "$LP/$f" "$PLUG/$f" || die "uppladdning $f"
  mk "php -l $PLUG/$f" >/dev/null || die "php -l $f"
  ok "$f uppladdad och lintad"
done
sleep 2; check_same "efter övriga plugin-filer"
ok "sajt, portal och niptonline-kassa oförändrade"

echo "== Kontroller av de nya funktionerna"
c="$(http $API/partner/orders/x/result)"; [ "$c" = "401" ] && ok "/partner/.../result utan nyckel ger 401" || die "/partner/.../result gav $c (väntade 401)"
c="$(curl -s -m 20 -o /dev/null -w '%{http_code}' -X POST $API/partner/orders/x/result/ack)"; [ "$c" = "401" ] && ok "ack utan nyckel ger 401" || die "ack gav $c (väntade 401)"
c="$(curl -s -m 20 -o /dev/null -w '%{http_code}' -X POST $API/provitalia/delete-bulk)"; [ "$c" = "401" ] && ok "bulk-radering utan inloggning ger 401" || die "bulk-radering gav $c (väntade 401)"
c="$(http $API/partner-autodelete)"; [ "$c" = "401" ] && ok "/partner-autodelete utan inloggning ger 401" || die "/partner-autodelete gav $c (väntade 401)"
w="$(mk "cd public_html && wp eval 'echo function_exists(\"mbp_pv_result_store\") && function_exists(\"mbp_pv_delete_many\") && function_exists(\"mbp_pv_stage\") ? \"fn-ok\" : \"fn-saknas\";' 2>/dev/null | tail -1")"
[ "$w" = "fn-ok" ] && ok "pluginet laddar resultatkoden (wp eval)" || echo "  obs   wp eval gav '$w' (wp-cli kan ha avbrutits av värden – verifieras separat)"
mk "cd public_html && wp cron event list --fields=hook,recurrence 2>/dev/null | grep -q mbp_pv_cleanup_cron" && ok "cron-jobbet mbp_pv_cleanup_cron är schemalagt" || echo "  obs   cron-jobbet mbp_pv_cleanup_cron är inte schemalagt än (skapas vid nästa sidladdning, kontrolleras efteråt)"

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
echo "KLART. Backup: $BK   (återställ med: tools/deploy-provitalia-steg4.sh rollback $BK)"
echo "Kör nu: tools/live-sync.sh check"

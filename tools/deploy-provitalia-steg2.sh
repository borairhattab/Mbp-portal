#!/bin/bash
# Driftsättning av Provitalia steg 2 (partner-API) till minablodprover.se.
#
#   tools/deploy-provitalia-steg2.sh check    – läser bara: förkontroller + utgångsläge, laddar INTE upp
#   tools/deploy-provitalia-steg2.sh deploy   – backup, uppladdning, lint, kontroller, automatisk återställning vid fel
#   tools/deploy-provitalia-steg2.sh rollback <backupmapp>  – återställer manuellt från en backup
#
# Ordning (så att ett fel syns innan något är aktivt):
#   1. förkontroller: live är oförändrat sedan basversionen, dist är byggd
#   2. backup på servern
#   3. partner-api.php laddas upp och lintas (läses ännu inte in av någon)
#   4. mbp-portal-api.php laddas upp SIST bland PHP-filerna (det är den som aktiverar den nya koden)
#   5. portalens frontend: bundle + css först, index.html sist
#   6. kontroller: sajten, portalen, niptonline-kassans paketlista oförändrad, nya rutter finns
#   Misslyckas något i 3–6 återställs backupen automatiskt.

set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
MODE="${1:-check}"

SSH_KEY="$HOME/.ssh/mbp_portal"
HOST="minablodprover.se@ssh.simply.com"
SITE="https://minablodprover.se"
PLUG="public_html/wp-content/plugins/mbp-portal-api"
PORTAL="public_html/portal"
LOCAL_PLUG="wordpress-plugin/mbp-portal-api"
BASE_COMMIT="59f3e4c"   # live efter steg 1 + synk av hint-ändringen

mk()  { ssh -i "$SSH_KEY" -o BatchMode=yes "$HOST" "$@"; }
up()  { scp -q -i "$SSH_KEY" -o BatchMode=yes "$1" "$HOST:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }

pre_ok=1
fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
# 1. Filerna som skrivs över måste vara identiska med basversionen (annars har någon ändrat live sedan vi hämtade).
for f in mbp-portal-api.php; do
  live="$(mk "cat $PLUG/$f")"
  base="$(git show "$BASE_COMMIT:$LOCAL_PLUG/$f")"
  [ "$live" = "$base" ] && ok "live $f == basversionen" || fail_pre "live $f skiljer från $BASE_COMMIT (ändrad sedan dess?)"
done
mk "test ! -e $PLUG/includes/partner-api.php" && ok "partner-api.php finns inte på live än" || fail_pre "partner-api.php finns redan på live"
live_idx="$(mk "cat $PORTAL/index.html")"
base_idx="$(git show "$BASE_COMMIT:portal-frontend/dist/index.html")"
[ "$live_idx" = "$base_idx" ] && ok "live portal index.html == basversionen" || fail_pre "live portal index.html skiljer från $BASE_COMMIT"
# 2. Lokalt: dist byggd och refererad bundle finns
JS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' portal-frontend/dist/index.html | head -1)"
CSS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.css' portal-frontend/dist/index.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle (kör npm run build)"
[ -n "$CSS" ] && [ -f "portal-frontend/dist/$CSS" ] && ok "css $CSS finns" || fail_pre "dist saknar css"
grep -q "Partner-API" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen innehåller fliken Partner-API" || fail_pre "bundlen är byggd före steg 2 (kör npm run build)"
[ -f "$LOCAL_PLUG/includes/partner-api.php" ] && ok "partner-api.php finns lokalt" || fail_pre "partner-api.php saknas lokalt"

echo "== Utgångsläge på live (före)"
snap() {
  echo "home=$(http $SITE/)"
  echo "portal=$(http $SITE/portal/)"
  echo "auth_me=$(http $SITE/wp-json/mbp/v1/auth/me)"
  echo "packages=$(curl -s -m 20 $SITE/wp-json/mbp/v1/niptonline/packages | md5sum 2>/dev/null | cut -c1-32 || true)"
  echo "packages_code=$(http $SITE/wp-json/mbp/v1/niptonline/packages)"
}
# md5sum finns inte på macOS: använd md5 -q
if ! command -v md5sum >/dev/null 2>&1; then
  snap() {
    echo "home=$(http $SITE/)"
    echo "portal=$(http $SITE/portal/)"
    echo "auth_me=$(http $SITE/wp-json/mbp/v1/auth/me)"
    echo "packages=$(curl -s -m 20 $SITE/wp-json/mbp/v1/niptonline/packages | md5 -q)"
    echo "packages_code=$(http $SITE/wp-json/mbp/v1/niptonline/packages)"
  }
fi
BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "portal=200" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"

if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

# ---------------------------------------------------------------------------
TS="$(date +%Y%m%d-%H%M%S)"
BK="mbp-backups/provitalia-steg2-$TS"

rollback() {
  local b="$1"
  echo "== ÅTERSTÄLLER från $b"
  mk "cp -p $b/mbp-portal-api.php $PLUG/mbp-portal-api.php && rm -f $PLUG/includes/partner-api.php && cp -p $b/portal-index.html $PORTAL/index.html" \
    && echo "  återställt: mbp-portal-api.php, partner-api.php borttagen, portalens index.html" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – gör det för hand, backup: $b"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $SITE/wp-json/mbp/v1/niptonline/packages)"
}

if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
mk "mkdir -p $BK && cp -p $PLUG/mbp-portal-api.php $BK/ && cp -p $PORTAL/index.html $BK/portal-index.html && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }

die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }

echo "== Uppladdning: PHP"
up "$LOCAL_PLUG/includes/partner-api.php" "$PLUG/includes/partner-api.php" || die "uppladdning partner-api.php"
mk "php -l $PLUG/includes/partner-api.php" >/dev/null || die "php -l partner-api.php"
ok "partner-api.php uppladdad och lintad"
up "$LOCAL_PLUG/mbp-portal-api.php" "$PLUG/mbp-portal-api.php" || die "uppladdning mbp-portal-api.php"
mk "php -l $PLUG/mbp-portal-api.php" >/dev/null || die "php -l mbp-portal-api.php"
ok "mbp-portal-api.php uppladdad och lintad (den nya koden är nu aktiv)"

echo "== Kontroller direkt efter PHP"
sleep 2
AFTER_PHP="$(snap)"
[ "$AFTER_PHP" = "$BEFORE" ] && ok "sajt, portal och niptonline-kassans paketlista är oförändrade" || { echo "$AFTER_PHP" | sed 's/^/  efter: /'; die "svaren skiljer från utgångsläget"; }
c="$(http $SITE/wp-json/mbp/v1/partner/packages)"; [ "$c" = "401" ] && ok "/partner/packages utan nyckel ger 401" || die "/partner/packages utan nyckel gav $c (väntade 401)"
c="$(http $SITE/wp-json/mbp/v1/partner-keys)";     [ "$c" = "401" ] && ok "/partner-keys utan inloggning ger 401" || die "/partner-keys utan inloggning gav $c (väntade 401)"
c="$(curl -s -m 20 -o /dev/null -w '%{http_code}' -X POST -H 'Authorization: Bearer mbpk_falsk' -H 'Content-Type: application/json' -d '{}' $SITE/wp-json/mbp/v1/partner/orders)"
[ "$c" = "401" ] && ok "POST /partner/orders med falsk nyckel ger 401 (och skapar ingen order)" || die "POST med falsk nyckel gav $c (väntade 401)"
w="$(mk "cd public_html && wp eval 'echo function_exists(\"mbp_partner_authenticate\") ? \"fn-ok\" : \"fn-saknas\";' 2>/dev/null | tail -1")"
[ "$w" = "fn-ok" ] && ok "pluginet laddar partner-koden (wp eval)" || die "wp eval: $w"
tbl="$(mk "cd public_html && wp eval 'global \$wpdb; echo \$wpdb->get_var(\"SHOW TABLES LIKE \\\"\" . \$wpdb->prefix . \"mbp_partner_keys\\\"\") ?: \"ingen-tabell-än\";' 2>/dev/null | tail -1")"
ok "partner-tabell: $tbl (skapas vid första nyckeln, det är väntat)"

echo "== Uppladdning: portalens frontend"
up "portal-frontend/dist/$JS"  "$PORTAL/$JS"  || die "uppladdning bundle"
up "portal-frontend/dist/$CSS" "$PORTAL/$CSS" || die "uppladdning css"
c="$(http $SITE/portal/$JS)"; [ "$c" = "200" ] && ok "bundlen svarar 200" || die "bundlen svarar $c"
up "portal-frontend/dist/index.html" "$PORTAL/index.html" || die "uppladdning index.html"
curl -s -m 20 "$SITE/portal/" | grep -q "$JS" && ok "portalen pekar på den nya bundlen" || die "portalen pekar inte på $JS"

echo "== Slutkontroll"
FINAL="$(snap)"; [ "$FINAL" = "$BEFORE" ] && ok "allt oförändrat där det ska vara" || { echo "$FINAL" | sed 's/^/  efter: /'; die "slutkontrollen skiljer från utgångsläget"; }
find_junk="$(mk "find $PLUG $PORTAL -newer $BK -name '._*' 2>/dev/null | head -3")"
[ -z "$find_junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $find_junk"

echo
echo "KLART. Backup: $BK   (återställ med: tools/deploy-provitalia-steg2.sh rollback $BK)"
echo "Kör nu: tools/live-sync.sh check"

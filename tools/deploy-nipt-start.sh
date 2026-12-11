#!/bin/bash
# Driftsättning: niptonline räknas i ekonomin från 1 oktober 2026 (annonser och utgifter före det hör till Mina Blodprover).
#   Backend: ändrad includes/finance-calc.php. Frontend: förklarande text i annonskortet och inställningen. Ingen data ändras.
#
#   tools/deploy-nipt-start.sh check | deploy | rollback <mapp>
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
SSH_KEY="$HOME/.ssh/mbp_portal"; HOST="minablodprover.se@ssh.simply.com"
SITE="https://minablodprover.se"; NIPT="https://niptonline.se"; API="$SITE/wp-json/mbp/v1"
PLUG="public_html/wp-content/plugins/mbp-portal-api"; LP="wordpress-plugin/mbp-portal-api"; PORTAL="public_html/portal"
NEWF=""                                                         # inga nya filer
OLDF="includes/finance-calc.php"                                # ändrad fil
mk()  { ssh -i "$SSH_KEY" -o BatchMode=yes -o ConnectTimeout=30 "$HOST" "$@"; }
up()  { scp -q -i "$SSH_KEY" -o BatchMode=yes "$1" "$HOST:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
for f in $NEWF $OLDF; do [ -f "$LP/$f" ] && ok "finns lokalt: $f" || fail_pre "saknas lokalt: $f"; done
grep -q "MBP_FIN_NIPT_START" "$LP/includes/finance-calc.php" && ok "finance-calc.php har startdatumet" || fail_pre "finance-calc.php saknar startdatumet"
JS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' portal-frontend/dist/index.html | head -1)"
CSS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.css' portal-frontend/dist/index.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle"
[ -n "$CSS" ] && [ -f "portal-frontend/dist/$CSS" ] && ok "css $CSS finns" || fail_pre "dist saknar css"
grep -q "niptonline startade 1 oktober 2026" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen innehåller förklaringen" || fail_pre "bundlen är byggd före ändringen (kör npm run build)"
grep -q "https://minablodprover.se" "portal-frontend/dist/$JS" 2>/dev/null && ok "API-adressen är inbyggd" || fail_pre "API-adressen saknas i bundlen"
[ -z "$(git status --porcelain portal-frontend/src portal-frontend/dist wordpress-plugin)" ] && ok "arbetsytan är committad" || fail_pre "ocommittade ändringar"
tools/run-php-tests.sh >/dev/null 2>&1 && ok "PHP-testerna är gröna" || fail_pre "PHP-testerna är inte gröna (kör tools/run-php-tests.sh)"
[ "$(mk "ls $PLUG/includes/ads.php 2>/dev/null | wc -l" | tr -d ' ')" = "1" ] && ok "annonserna (fas 3) finns på live" || fail_pre "ads.php saknas på live"
[ "$(mk "ls $PORTAL/$JS 2>/dev/null | wc -l" | tr -d ' ')" = "0" ] && ok "bundlen ligger inte redan på live" || fail_pre "bundlen finns redan på live"

# Servern dödar ibland wp-kommandot (exit 137, resursgräns) strax efter PHP-testerna: vänta och försök igen i stället för att tro att något är fel.
partner() { local i g; for i in 1 2 3 4; do g="$(mbp_partner_guard)"; [ "$g" = "ok" ] && break; sleep 20; done; echo "$g"; }
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "packages=$(curl -s -m 20 $API/niptonline/packages | md5s)"
  echo "partner_guard=$(partner)"; echo "nipt_home=$(http $NIPT/)"
}
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" && echo "$BEFORE" | grep -q "nipt_home=200" && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/nipt-start-$TS"
rollback() {
  local b="$1" f
  echo "== ÅTERSTÄLLER från $b"
  for f in $OLDF; do mk "cp -p $b/$(basename $f) $PLUG/$f" && echo "  återställt: $f" || echo "  ÅTERSTÄLLNINGEN AV $f MISSLYCKADES – backup: $b"; done
  for f in $NEWF; do mk "rm -f $PLUG/$f" && echo "  borttagen (ny fil): $f"; done
  mk "cp -p $b/portal-index.html $PORTAL/index.html" && echo "  återställt: portalens index.html"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) partner=$(mbp_partner_guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
mk "mkdir -p $BK && for f in $OLDF; do cp -p $PLUG/\$f $BK/\$(basename \$f); done && cp -p $PORTAL/index.html $BK/portal-index.html && ls $BK" || { echo "BACKUP MISSLYCKADES"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }
wp_eval() {  # kör PHP-fil på servern via wp eval-file, skriver bara ut markörrader (resten är Elementor-brus)
  local b64; b64="$(base64 < "$1" | tr -d '\n')"
  mk "f=/tmp/mbp_ads_\$\$.php; echo $b64 | base64 -d > \$f && cd public_html && wp eval-file \$f 2>/dev/null | grep -o '$2:[^:]*:[^:]*:[^:]*:$2'; rm -f \$f"
}

echo "== Backend: ändrad beräkningsfil"
for f in $NEWF $OLDF; do
  up "$LP/$f" "$PLUG/$f" || die "uppladdning $f"
  mk "php -l $PLUG/$f" >/dev/null || die "php -l $f"
  ok "uppladdad och lintad: $f"
done
sleep 2; check_same "efter backend"
ok "sajt, portal, niptonline och partner-API oförändrade"
C="$(curl -s -o /dev/null -m 20 -w '%{http_code}' "$API/finance/summary")"
[ "$C" = "401" ] && ok "ekonomirutten kräver fortfarande inloggning (401 utan session)" || die "ekonomirutten svarar $C utan inloggning (väntade 401)"
C="$(curl -s -o /dev/null -m 20 -w '%{http_code}' "$API/ads/settings")"
[ "$C" = "401" ] && ok "annonsinställningarna kräver inloggning (401)" || die "annonsinställningarna svarar $C utan inloggning"
R="$(curl -s -m 20 "$API" | grep -Ec 'ads\\?/ingest')"
[ "$R" != "0" ] && ok "annonsrutterna är registrerade" || die "annonsrutterna finns inte i REST-indexet"
for i in 1 2 3 4; do G="$(mbp_partner_guard /mbp/v1/partner/orders/PV-FINNS-INTE)"; [ "$G" = "ok" ] && break; echo "  (partner-kontroll försök $i: $G, provar igen)"; sleep 20; done
[ "$G" = "ok" ] && ok "partner-API:t kräver fortsatt nyckel" || die "partner-kontrollen gav: $G"

echo "== Tabell, rutternas autentisering och kontroll av beräkningen (inga anrop mot rutterna)"
CHK="$(mktemp)"; cat > "$CHK" <<'PHP'
<?php
mbp_ads_maybe_create_table();
global $wpdb;
$have = ( $wpdb->get_var( "SHOW TABLES LIKE '" . esc_sql( mbp_ads_table() ) . "'" ) === mbp_ads_table() );
$want = [ '/mbp/v1/ads/ingest' => 'mbp_ads_authenticate', '/mbp/v1/ads/settings' => 'mbp_portal_agare_required', '/mbp/v1/ads/key' => 'mbp_portal_agare_required', '/mbp/v1/ads/campaign-brand' => 'mbp_portal_agare_required' ];
$routes = rest_get_server()->get_routes(); $bad = 0;
foreach ( $want as $path => $cb ) {
    if ( ! isset( $routes[ $path ] ) ) { $bad++; continue; }
    foreach ( $routes[ $path ] as $h ) if ( ( $h['permission_callback'] ?? null ) !== $cb ) $bad++;
}
$res = mbp_fin_route_summary( new WP_REST_Request( 'GET', '/mbp/v1/finance/summary' ) );
$d = $res->get_data();
echo 'ADS:' . ( $have ? 'tabell-ok' : 'tabell-saknas' ) . ':' . ( $bad === 0 ? 'rutter-ok' : 'rutter-fel' ) . ':' . $d['revenueCents'] . '/' . $d['purchaseCents'] . '/' . $d['adsCents'] . '/' . $d['orders'] . ':ADS';
PHP
OUT="$(wp_eval "$CHK" ADS)"; rm -f "$CHK"
echo "  svar: $OUT"
echo "$OUT" | grep -q "ADS:tabell-ok:rutter-ok:" && ok "tabellen finns, rutterna har rätt autentisering och beräkningen körs" || die "tabell/rutter/beräkning fel ($OUT)"

echo "== Portalens frontend (assets additivt, index.html sist)"
for f in portal-frontend/dist/assets/*; do
  b="$(basename "$f")"
  if [ "$(mk "ls $PORTAL/assets/$b 2>/dev/null | wc -l" | tr -d ' ')" = "0" ]; then up "$f" "$PORTAL/assets/$b" || die "uppladdning $b"; echo "  uppladdad: assets/$b"; fi
done
for f in portal-frontend/dist/assets/*; do c="$(http $SITE/portal/assets/$(basename "$f"))"; [ "$c" = "200" ] || die "assets/$(basename "$f") svarar $c"; done; ok "alla assets i bygget svarar 200"
up "portal-frontend/dist/index.html" "$PORTAL/index.html" || die "uppladdning index.html"
curl -s -m 20 "$SITE/portal/" | grep -q "$JS" && ok "portalen pekar på den nya bundlen" || die "portalen pekar inte på $JS"

echo "== Slutkontroll"
check_same "slutkontroll"; ok "sajt, portal, niptonline och partner-API oförändrade"
junk="$(mk "find $PLUG $PORTAL -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-nipt-start.sh rollback $BK)"

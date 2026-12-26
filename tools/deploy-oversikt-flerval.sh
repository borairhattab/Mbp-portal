#!/bin/bash
# Driftsättning: Översikten kan räkna flera verksamheter ihop (flerval) och har ett eget kort/del för niptonline.no (norska ordrar).
#  - MBP-plugin mbp-portal-api (minablodprover.se): includes/finance-calc.php och includes/finance.php. Ekonomirutten tar nu brand=<del,del,...>
#    (minablodprover, niptonline, niptonline_no, provitalia) och ordrarna får en del (norska niptonline-ordrar = niptonline_no). Utan brand eller med
#    alla delar blir det som förut. Norska ordrar flyttas därmed från niptonline-kortet till niptonline.no i ekonomin (de låg tidigare i niptonline).
#  - Personalportalen (frontend): filter med flerval, fjärde kortet, diagrammet följer valet. Bara index.html byts, assets laddas upp additivt.
# Inget i databasen ändras och inga ordrar rörs. Ordrar och ekonomins totalsummor (alla delar) jämförs före/efter.
#
#   tools/deploy-oversikt-flerval.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
MPLUG="public_html/wp-content/plugins/mbp-portal-api"; LM="wordpress-plugin/mbp-portal-api"; PORTAL="public_html/portal"
MFILES="includes/finance-calc.php includes/finance.php"
SITE="https://minablodprover.se"; NIPT="https://niptonline.se"; API="$SITE/wp-json/mbp/v1"
LIVE_BUNDLE="assets/index-BlNP7e-P.js"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
mup() { scp -q -i "$MKEY" -o BatchMode=yes "$1" "$MH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }
key() { echo "$1" | tr '/' '_'; }

guard() { local r i; for i in 1 2 3 4; do r="$(mbp_partner_guard)"; [ "$r" = "FEL(inget svar från servern)" ] || break; sleep 20; done; echo "$r"; }
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"; echo "finance_route=$(http $API/finance/summary)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "nipt_home=$(http $NIPT/)"
  echo "partner_guard=$(guard)"
}
wp_marker() { # $1 = markör, $2 = php (utan <?php)
  local b64; b64="$(printf '<?php\n%s' "$2" | base64 | tr -d '\n')"
  mk "f=/tmp/mbp_oversikt_\$\$.php; echo $b64 | base64 -d > \$f && cd public_html && wp eval-file \$f 2>/dev/null | grep -o '$1:.*:$1'; rm -f \$f" 2>/dev/null | head -1
}
retry() { local v i; for i in 1 2 3; do v="$("$@")"; [ -n "$v" ] && { echo "$v"; return; }; sleep 5; done; }

CUT="$(date +%s)"; DAY="$(date -v-1d +%Y-%m-%d 2>/dev/null || date -d yesterday +%Y-%m-%d)"
# Kontrollsummor: portalens orderdata, ekonomiunderlagets ordrar (utan det nya fältet market) och ekonomins totalsummor för alla delar.
data_sum() {
  local php
  php='$orders = wc_get_orders( [ "type" => "shop_order", "limit" => 400, "orderby" => "date", "order" => "DESC", "date_created" => "<CUTOFF" ] );
$rows = [];
foreach ( $orders as $o ) {
    if ( count( $rows ) >= 60 || ! $o->get_meta( "_mbp_package_snapshot" ) ) continue;
    $rows[] = [ mbp_portal_order_label( $o ), mbp_portal_format_order( $o ) ];
}
$fin = mbp_fin_collect_orders( "2026-01-01", "UNTIL" );
foreach ( $fin as &$f ) unset( $f["market"] );
unset( $f );
$today = mbp_fin_today();
$r = mbp_fin_summarize( mbp_fin_collect_orders( "2026-01-01", $today ), mbp_fin_load_prices(), mbp_fin_load_expenses(), [ "from" => null, "to" => null, "brand" => "all", "end_month" => substr( $today, 0, 7 ), "months" => 12, "today" => $today, "excluded_products" => mbp_fin_excluded_products(), "ads" => mbp_ads_load_rows() ] );
echo "CHK:" . count( $rows ) . ":" . md5( serialize( $rows ) ) . ":" . count( $fin ) . ":" . md5( serialize( $fin ) ) . ":" . implode( "/", [ $r["revenueCents"], $r["purchaseCents"], $r["expensesCents"], $r["adsCents"], $r["orders"], $r["resultCents"] ] ) . ":CHK";'
  php="${php/CUTOFF/$CUT}"; php="${php/UNTIL/$DAY}"
  wp_marker CHK "$php"
}
# Efter driftsättning: de fyra delarna summerar till totalen, och ett val av två delar räknas ihop.
seg_check() {
  wp_marker SEG '$today = mbp_fin_today();
$orders = mbp_fin_collect_orders( "2026-01-01", $today );
$o = [ "from" => null, "to" => null, "end_month" => substr( $today, 0, 7 ), "months" => 12, "today" => $today, "excluded_products" => mbp_fin_excluded_products(), "ads" => mbp_ads_load_rows() ];
$all = mbp_fin_summarize( $orders, mbp_fin_load_prices(), mbp_fin_load_expenses(), array_merge( $o, [ "brand" => "all" ] ) );
$sum = 0; foreach ( $all["byBrand"] as $b ) $sum += $b["revenueCents"];
$two = mbp_fin_summarize( $orders, mbp_fin_load_prices(), mbp_fin_load_expenses(), array_merge( $o, [ "brand" => mbp_fin_parse_selection( "niptonline,niptonline_no" ) ] ) );
$expect = $all["byBrand"]["niptonline"]["revenueCents"] + $all["byBrand"]["niptonline_no"]["revenueCents"];
echo "SEG:" . ( isset( $all["byBrand"]["niptonline_no"] ) ? "nyckel" : "saknas" ) . ":" . ( $sum === $all["revenueCents"] ? "summan" : "avviker" ) . ":" . ( $two["revenueCents"] === $expect ? "flerval" : "avviker" ) . ":SEG";'
}

echo "== Förkontroller"
for f in $MFILES; do [ -f "$LM/$f" ] || fail_pre "saknas lokalt: $f"; done
DIFF="$(git diff --name-only main -- "$LM" | sed "s|^$LM/||" | sort | tr '\n' ' ')"
LIST="$(for f in $MFILES; do echo "$f"; done | sort | tr '\n' ' ')"
if [ -z "$DIFF" ] || [ "$DIFF" = "$LIST" ]; then ok "fillistan stämmer med vad grenen ändrat"; else fail_pre "fillistan skiljer från grenen: $DIFF"; fi
JS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' portal-frontend/dist/index.html | head -1)"
CSS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.css' portal-frontend/dist/index.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle (kör npm run build)"
[ -n "$CSS" ] && [ -f "portal-frontend/dist/$CSS" ] && ok "css $CSS finns" || fail_pre "dist saknar css"
grep -q "niptonline_no" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "Räknar ihop" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen har flervalet och norska delen" || fail_pre "bundlen är inte byggd efter ändringen"
grep -q "https://minablodprover.se" "portal-frontend/dist/$JS" 2>/dev/null && ok "API-adressen är inbyggd (.env.local användes)" || fail_pre "API-adressen saknas i bundlen"
LIVE_REF="$(curl -s -m 20 "$SITE/portal/" | grep -o 'assets/index-[A-Za-z0-9_-]*\.js' | head -1)"
[ "$LIVE_REF" = "$LIVE_BUNDLE" ] && ok "live pekar på bundlen som bygget utgår från ($LIVE_REF)" || fail_pre "live pekar på $LIVE_REF, väntade $LIVE_BUNDLE"
R=0; for i in 1 2 3; do tools/run-php-tests.sh >/tmp/mbp_oversikt_tests_$$.log 2>&1 && { R=1; break; }; sleep 4; done
[ "$R" = 1 ] && ok "PHP-testerna är gröna" || { fail_pre "PHP-testerna är inte gröna (tre försök)"; tail -15 /tmp/mbp_oversikt_tests_$$.log; }
rm -f /tmp/mbp_oversikt_tests_$$.log
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" \
  && echo "$BEFORE" | grep -q "nipt_home=200" && echo "$BEFORE" | grep -q "finance_route=401" && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
DATA_BEFORE="$(retry data_sum)"; DATA_AGAIN="$(retry data_sum)"
[ -n "$DATA_BEFORE" ] && [ "$DATA_BEFORE" = "$DATA_AGAIN" ] && ok "kontrollsummor för ordrar och ekonomi: $DATA_BEFORE" || fail_pre "kontrollsummorna går inte att läsa stabilt: '$DATA_BEFORE' / '$DATA_AGAIN'"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/oversikt-flerval-$TS"
rollback() {
  local b="$1" f cmd=""
  echo "== ÅTERSTÄLLER från $b"
  mk "cp -p $b/portal-index.html $PORTAL/index.html" && echo "  återställt: portalens index.html" || echo "  ÅTERSTÄLLNINGEN AV index.html MISSLYCKADES – backup: $b"
  for f in $MFILES; do cmd="$cmd cp -p $b/m-$(key $f) $MPLUG/$f &&"; done
  mk "$cmd true" && echo "  återställt: pluginfilerna" || echo "  ÅTERSTÄLLNINGEN AV PLUGINET MISSLYCKADES – backup: $b"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) partner=$(guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
CP=""; for f in $MFILES; do CP="$CP && cp -p $MPLUG/$f $BK/m-$(key $f)"; done
mk "mkdir -p $BK && cp -p $PORTAL/index.html $BK/portal-index.html $CP && ls $BK | wc -l" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== MBP-backend (allt laddas upp och lintas innan något byts)"
for f in $MFILES; do
  mup "$LM/$f" "$MPLUG/$f.ny" && mk "php -l $MPLUG/$f.ny >/dev/null" || die "uppladdning/php -l $f"
done
MV=""; for f in $MFILES; do MV="$MV mv $MPLUG/$f.ny $MPLUG/$f &&"; done
mk "$MV true" || die "filbytet"
ok "filerna bytta"
sleep 2; check_same "efter backend"; ok "sajt, portal, niptonline och partner-API oförändrade"
A=""; for i in 1 2 3; do A="$(data_sum)"; [ "$A" = "$DATA_BEFORE" ] && break; sleep 5; done
[ "$A" = "$DATA_BEFORE" ] && ok "ordrar och ekonomins totalsummor är identiska" || die "data skiljer sig: före $DATA_BEFORE, efter '$A'"
S="$(retry seg_check)"
[ "$S" = "SEG:nyckel:summan:flerval:SEG" ] && ok "norska delen finns, delarna summerar till totalen och flerval räknas ihop" || die "delarna stämmer inte: '$S'"

echo "== Frontend (assets additivt, index.html sist)"
for f in portal-frontend/dist/assets/*; do
  b="$(basename "$f")"
  if [ "$(mk "ls $PORTAL/assets/$b 2>/dev/null | wc -l" | tr -d ' ')" = "0" ]; then mup "$f" "$PORTAL/assets/$b" || die "uppladdning $b"; echo "  uppladdad: assets/$b"; fi
done
for f in $JS $CSS; do c="$(http $SITE/portal/$f)"; [ "$c" = "200" ] || die "$f svarar $c"; done; ok "bundlarna svarar 200"
mup "portal-frontend/dist/index.html" "$PORTAL/index.html" || die "uppladdning index.html"
curl -s -m 20 "$SITE/portal/" | grep -q "$JS" && ok "personalportalen pekar på den nya bundlen" || die "personalportalen pekar inte på $JS"
echo "== Slutkontroll"; check_same "slutkontroll"; ok "sajt, portal och niptonline oförändrade"
junk="$(mk "find $MPLUG $PORTAL -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-oversikt-flerval.sh rollback $BK)"
echo "Nästa: öppna Översikt i personalportalen (hård omladdning). Markera niptonline.se och niptonline.no för att räkna ihop dem."

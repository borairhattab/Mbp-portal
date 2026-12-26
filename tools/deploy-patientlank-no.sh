#!/bin/bash
# Driftsättning: länkarna i mejl och SMS till norska patienter pekar på niptonline.se i stället för niptonline.no (domänen är inte uppsatt än, så
# länkarna gav fel; hittades vid den första skarpa testordern 2026-12-22). En rad i includes/market.php (MBP_NIPTONLINE_NO_ORIGIN).
# Bara MBP-pluginet. Ingen databas, inga frontendfiler. Svenska ordrar oförändrade.
#
#   tools/deploy-patientlank-no.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
MPLUG="public_html/wp-content/plugins/mbp-portal-api"; LM="wordpress-plugin/mbp-portal-api"; PORTAL="public_html/portal"; KLINIK="public_html/klinik"
# Ordningen spelar roll: de nya filerna först, sedan mbp-portal-api.php som hämtar in dem.
NEW=""
CHANGED="includes/market.php"
MFILES="$NEW $CHANGED"
SITE="https://minablodprover.se"; API="$SITE/wp-json/mbp/v1"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
mup() { scp -q -i "$MKEY" -o BatchMode=yes "$1" "$MH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }
key() { echo "$1" | tr '/' '_'; }

guard() { local r i; for i in 1 2 3 4; do r="$(mbp_partner_guard)"; [ "$r" = "FEL(inget svar från servern)" ] || break; sleep 20; done; echo "$r"; }
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "nipt_home=$(http https://niptonline.se/)"
  echo "partner_guard=$(guard)"
}

# Kontrollsummor av det portalen får för befintliga ordrar skapade före $CUT (läser bara; ordrar utan sparad paketkopia hoppas över).
CUT="$(date +%s)"; DAY="$(date -v-1d +%Y-%m-%d 2>/dev/null || date -d yesterday +%Y-%m-%d)"
data_sum() {
  local php b64
  php='<?php
$orders = wc_get_orders( [ "type" => "shop_order", "limit" => 400, "orderby" => "date", "order" => "DESC", "date_created" => "<CUTOFF" ] );
$rows = [];
foreach ( $orders as $o ) {
    if ( count( $rows ) >= 60 || ! $o->get_meta( "_mbp_package_snapshot" ) || mbp_portal_order_market( $o ) === "NO" ) continue;
    $d = mbp_portal_format_order( $o ); unset( $d["clinicId"], $d["clinicSampledAt"], $d["clinicBookedAt"], $d["clinicBookedBy"] );
    $rows[] = [ mbp_portal_order_label( $o ), $d ];
}
$fin = mbp_fin_collect_orders( "2026-01-01", "UNTIL" );
echo "CHK:" . count( $rows ) . ":" . md5( serialize( $rows ) ) . ":" . count( $fin ) . ":" . md5( serialize( $fin ) ) . ":CHK";'
  php="${php/CUTOFF/$CUT}"; php="${php/UNTIL/$DAY}"
  b64="$(printf '%s' "$php" | base64 | tr -d '\n')"
  mk "f=/tmp/mbp_klinik_\$\$.php; echo $b64 | base64 -d > \$f && cd public_html && wp eval-file \$f 2>/dev/null | grep -o 'CHK:.*:CHK'; rm -f \$f" 2>/dev/null | head -1
}

# Länkbasen för norska och svenska niptonline-ordrar, direkt från koden på servern (läser bara).
base_state() {
  local php b64
  php='<?php
$no = null; $se = null;
foreach ( wc_get_orders( [ "type" => "shop_order", "limit" => 60, "orderby" => "date", "order" => "DESC" ] ) as $o ) {
    if ( $o->get_meta( "_mbp_brand" ) !== "niptonline" ) continue;
    if ( mbp_portal_order_market( $o ) === "NO" && $no === null ) $no = mbp_portal_get_patient_portal_base_url( $o );
    if ( mbp_portal_order_market( $o ) === "SE" && $se === null ) $se = mbp_portal_get_patient_portal_base_url( $o );
}
echo "BASE:" . ( $no ?? "-" ) . "|" . ( $se ?? "-" ) . ":BASE";'
  b64="$(printf '%s' "$php" | base64 | tr -d '\n')"
  mk "f=/tmp/mbp_base_\$\$.php; echo $b64 | base64 -d > \$f && cd public_html && wp eval-file \$f 2>/dev/null | grep -o 'BASE:.*:BASE'; rm -f \$f" 2>/dev/null | head -1
}
base_retry() { local v i; for i in 1 2 3; do v="$(base_state)"; [ -n "$v" ] && { echo "$v"; return; }; sleep 5; done; }

echo "== Förkontroller"
for f in $MFILES; do [ -f "$LM/$f" ] || fail_pre "saknas lokalt: $f"; done
DIFF="$(git diff --name-only main -- "$LM" | sed "s|^$LM/||" | sort | tr '\n' ' ')"
LIST="$(printf '%s\n' $MFILES | sort | tr '\n' ' ')"
if [ -z "$DIFF" ] || [ "$DIFF" = "$LIST" ]; then ok "fillistan stämmer med vad grenen ändrat"; else fail_pre "fillistan skiljer från grenen: $DIFF"; fi
grep -q "define( 'MBP_NIPTONLINE_NO_ORIGIN', 'https://niptonline.se' )" "$LM/includes/market.php" && ok "market.php pekar norska patientlänkar på niptonline.se" || fail_pre "market.php har inte ändringen"
R=0; for i in 1 2 3; do tools/run-php-tests.sh >/tmp/mbp_klinik_tests_$$.log 2>&1 && { R=1; break; }; sleep 4; done
[ "$R" = 1 ] && ok "PHP-testerna är gröna" || { fail_pre "PHP-testerna är inte gröna (tre försök)"; tail -15 /tmp/mbp_klinik_tests_$$.log; }
rm -f /tmp/mbp_klinik_tests_$$.log
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
data_sum_retry() { local v i; for i in 1 2 3; do v="$(data_sum)"; [ -n "$v" ] && { echo "$v"; return; }; sleep 5; done; }
DATA_BEFORE="$(data_sum_retry)"; DATA_AGAIN="$(data_sum_retry)"
[ -n "$DATA_BEFORE" ] && [ "$DATA_BEFORE" = "$DATA_AGAIN" ] && ok "kontrollsummor för befintliga ordrar: $DATA_BEFORE" || fail_pre "kontrollsummorna går inte att läsa stabilt: '$DATA_BEFORE' / '$DATA_AGAIN'"
BASE_BEFORE="$(base_retry)"; case "$BASE_BEFORE" in "BASE:https://niptonline.no|"*) ok "live: norska ordrar länkar i dag till niptonline.no ($BASE_BEFORE)";; "BASE:-|"*) ok "inga norska ordrar att jämföra ($BASE_BEFORE)";; *) fail_pre "oväntad länkbas före: '$BASE_BEFORE'";; esac
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/patientlank-no-$TS"
rollback() {
  local b="$1" f cmd=""
  echo "== ÅTERSTÄLLER från $b"
  for f in $CHANGED; do cmd="$cmd cp -p $b/m-$(key $f) $MPLUG/$f &&"; done
  local mv=""
  mk "$cmd true $mv" && echo "  återställt: pluginfilerna" || echo "  ÅTERSTÄLLNINGEN AV PLUGINET MISSLYCKADES – backup: $b"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) partner=$(guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
CP=""; for f in $CHANGED; do CP="$CP && cp -p $MPLUG/$f $BK/m-$(key $f)"; done
mk "mkdir -p $BK $CP && ls $BK | wc -l" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== MBP-backend (allt laddas upp och lintas innan något byts)"
for f in $MFILES; do
  mup "$LM/$f" "$MPLUG/$f.ny" && mk "php -l $MPLUG/$f.ny >/dev/null" || die "uppladdning/php -l $f"
done
ok "alla filer uppladdade och lintade"
MV=""; for f in $MFILES; do MV="$MV mv $MPLUG/$f.ny $MPLUG/$f &&"; done
mk "$MV true" || die "filbytet"
ok "filerna bytta"
sleep 2; check_same "efter backend"; ok "sajt, portal och partner-API oförändrade"
A=""; for i in 1 2 3; do A="$(data_sum)"; [ "$A" = "$DATA_BEFORE" ] && break; sleep 5; done
[ "$A" = "$DATA_BEFORE" ] && ok "befintliga ordrar och ekonomiunderlag är identiska" || die "orderdata skiljer sig: före $DATA_BEFORE, efter '$A'"
BA=""; for i in 1 2 3; do BA="$(base_retry)"; [ -n "$BA" ] && break; sleep 5; done
case "$BA" in "BASE:-|"*|"BASE:https://niptonline.se|"*) ok "norska ordrars patientlänk går nu till niptonline.se ($BA)";; *) die "länkbasen är inte som väntat efter ändringen: '$BA'";; esac
SEB="${BASE_BEFORE#*|}"; SEA="${BA#*|}"; [ "$SEB" = "$SEA" ] && ok "svenska ordrars länkbas oförändrad ($SEA)" || die "svenska ordrars länkbas ändrades: $SEB -> $SEA"
echo "== Slutkontroll"; check_same "slutkontroll"; ok "sajt, portal och niptonline oförändrade"
junk="$(mk "find $MPLUG -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-patientlank-no.sh rollback $BK)"
echo "Nästa: länkar som redan skickats till niptonline.no måste skickas om (\"Skicka processlänken igen\" på ordern)."

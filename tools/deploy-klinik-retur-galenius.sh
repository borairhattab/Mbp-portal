#!/bin/bash
# Driftsättning: knapp "PostNord retur" i orderdetaljen för norska ordrar med vald egen klinik (Strömstad).
# Kitet ligger på lager hos kliniken, så ordern behöver bara en returetikett: PostNord Return (tjänst 24) med Galenius Health AB
# (Gamla vägen 1, 426 77 Västra Frölunda) som avsändare och Life Genomics AB som mottagare, fakturerad Life Genomics (samma kundnummer
# som övriga bokningar). Bokningen går via den manuella fraktsedelns kod, så etiketten hamnar också under Paket på väg, kopplad till ordern.
# Inga patientuppgifter skickas till PostNord. En etikett per order; en extra kräver ett medvetet val.
#  - MBP-plugin mbp-portal-api: ny fil includes/postnord-clinic-return.php (rutten /orders/<id>/postnord/clinic-return, GET = läge, POST = boka),
#    standardavsändaren i includes/postnord.php, och mbp-portal-api.php som hämtar in den nya filen.
#  - Personalportalens frontend (brickan "PostNord retur" i orderremsan). Klinikportalen och kassan berörs inte.
# Samma deploy: "Reservetiketter" i Paket på väg: flera returetiketter i ett svep (Galenius Health AB som avsändare, unika försändelsenummer) till en kartong
# med provkit; markerade som reserv (varnar aldrig för sen retur, visar giltighet 2 månader), utskriftsark med två per A4.
#  - includes/postnord-shipments.php: parametern reserve i den manuella bokningen, markering, giltighet, varningsundantag.
# Ingen försändelse bokas av driftsättningen. Inga ordrar, användare eller inställningar ändras.
#
#   tools/deploy-klinik-retur-galenius.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
MPLUG="public_html/wp-content/plugins/mbp-portal-api"; LM="wordpress-plugin/mbp-portal-api"; PORTAL="public_html/portal"
# Ordningen spelar roll: de nya filerna först, sedan mbp-portal-api.php som hämtar in dem.
NEW="includes/postnord-clinic-return.php"
CHANGED="includes/postnord.php includes/postnord-shipments.php mbp-portal-api.php"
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
    if ( count( $rows ) >= 60 || ! $o->get_meta( "_mbp_package_snapshot" ) ) continue;
    $d = mbp_portal_format_order( $o ); unset( $d["clinicId"], $d["clinicSampledAt"] );
    $rows[] = [ mbp_portal_order_label( $o ), $d ];
}
$fin = mbp_fin_collect_orders( "2026-01-01", "UNTIL" );
echo "CHK:" . count( $rows ) . ":" . md5( serialize( $rows ) ) . ":" . count( $fin ) . ":" . md5( serialize( $fin ) ) . ":CHK";'
  php="${php/CUTOFF/$CUT}"; php="${php/UNTIL/$DAY}"
  b64="$(printf '%s' "$php" | base64 | tr -d '\n')"
  mk "f=/tmp/mbp_retur_\$\$.php; echo $b64 | base64 -d > \$f && cd public_html && wp eval-file \$f 2>/dev/null | grep -o 'CHK:.*:CHK'; rm -f \$f" 2>/dev/null | head -1
}

# Den nya rutten ska finnas och kräva inloggning (401). 404 betyder att pluginet inte laddat den. Inget anrop mot /partner/*.
http_post_code() { curl -s -o /dev/null -m 20 -w "%{http_code}" -X POST -H "Content-Type: application/json" -d "{}" "$1"; }
route_state() { echo "retur_get=$(http $API/orders/1/postnord/clinic-return) retur_post=$(http_post_code $API/orders/1/postnord/clinic-return) pn_state=$(http $API/orders/1/postnord/state)"; }

echo "== Förkontroller"
for f in $MFILES; do [ -f "$LM/$f" ] || fail_pre "saknas lokalt: $f"; done
DIFF="$(git diff --name-only main -- "$LM" | sed "s|^$LM/||" | sort | tr '\n' ' ')"
LIST="$(printf '%s\n' $MFILES | sort | tr '\n' ' ')"
if [ -z "$DIFF" ] || [ "$DIFF" = "$LIST" ]; then ok "fillistan stämmer med vad grenen ändrat"; else fail_pre "fillistan skiljer från grenen: $DIFF"; fi
JS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' portal-frontend/dist/index.html | head -1)"
CSS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.css' portal-frontend/dist/index.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle (kör npm run build)"
[ -n "$CSS" ] && [ -f "portal-frontend/dist/$CSS" ] && ok "css $CSS finns" || fail_pre "dist saknar css"
grep -q "Skapa returetikett" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "clinic-return" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen innehåller returbrickan" || fail_pre "bundlen är byggd före ändringen"
grep -q "Skapa reservetiketter" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen innehåller reservetiketterna" || fail_pre "bundlen saknar reservetiketterna"
grep -q "Öppna klinikportalen" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "Hjälp med tidbokning (norsk patient)" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen innehåller också det som redan är live (klinikländen, portaletiketten)" || fail_pre "bundlen saknar tidigare live-ändringar – bygg om från aktuell main"
grep -q "https://minablodprover.se" "portal-frontend/dist/$JS" 2>/dev/null && ok "API-adressen är inbyggd" || fail_pre "API-adressen saknas i bundlen"
grep -q "Galenius Health AB" "$LM/includes/postnord.php" && grep -q "Gamla vägen 1" "$LM/includes/postnord.php" && ok "standardavsändaren Galenius Health AB finns i koden" || fail_pre "standardavsändaren saknas"
R=0; for i in 1 2 3; do tools/run-php-tests.sh >/tmp/mbp_retur_tests_$$.log 2>&1 && { R=1; break; }; sleep 4; done
[ "$R" = 1 ] && ok "PHP-testerna är gröna" || { fail_pre "PHP-testerna är inte gröna (tre försök)"; tail -15 /tmp/mbp_retur_tests_$$.log; }
rm -f /tmp/mbp_retur_tests_$$.log
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
data_sum_retry() { local v i; for i in 1 2 3; do v="$(data_sum)"; [ -n "$v" ] && { echo "$v"; return; }; sleep 5; done; }
DATA_BEFORE="$(data_sum_retry)"; DATA_AGAIN="$(data_sum_retry)"
[ -n "$DATA_BEFORE" ] && [ "$DATA_BEFORE" = "$DATA_AGAIN" ] && ok "kontrollsummor för befintliga ordrar: $DATA_BEFORE" || fail_pre "kontrollsummorna går inte att läsa stabilt: '$DATA_BEFORE' / '$DATA_AGAIN'"
ROUTE_BEFORE="$(route_state)"; echo "  rutter före: $ROUTE_BEFORE"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/klinik-retur-galenius-$TS"
rollback() {
  local b="$1" f cmd=""
  echo "== ÅTERSTÄLLER från $b"
  mk "cp -p $b/portal-index.html $PORTAL/index.html" && echo "  återställt: portalens index.html" || echo "  ÅTERSTÄLLNINGEN AV index.html MISSLYCKADES – backup: $b"
  for f in $CHANGED; do cmd="$cmd cp -p $b/m-$(key $f) $MPLUG/$f &&"; done
  mk "$cmd true" && echo "  återställt: pluginfilerna" || echo "  ÅTERSTÄLLNINGEN AV PLUGINET MISSLYCKADES – backup: $b"
  # Den nya filen hämtas bara in av den nya mbp-portal-api.php; efter återställningen är den oanvänd och kan tas bort.
  for f in $NEW; do mk "rm -f $MPLUG/$f $MPLUG/$f.ny" >/dev/null 2>&1; done
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) partner=$(guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
CP=""; for f in $CHANGED; do CP="$CP && cp -p $MPLUG/$f $BK/m-$(key $f)"; done
mk "mkdir -p $BK && cp -p $PORTAL/index.html $BK/portal-index.html $CP && ls $BK | wc -l" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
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
RS=""; for i in 1 2 3; do RS="$(route_state)"; [ "$RS" = "retur_get=401 retur_post=401 pn_state=401" ] && break; sleep 4; done
echo "  rutter efter: $RS"
[ "$RS" = "retur_get=401 retur_post=401 pn_state=401" ] && ok "returrutten finns och kräver inloggning (och PostNord-rutten är kvar)" || die "rutterna svarar inte som väntat (401 överallt)"

echo "== Frontend (assets additivt, sidan sist)"
for f in portal-frontend/dist/assets/*; do
  b="$(basename "$f")"
  if [ "$(mk "ls $PORTAL/assets/$b 2>/dev/null | wc -l" | tr -d ' ')" = "0" ]; then mup "$f" "$PORTAL/assets/$b" || die "uppladdning $b"; echo "  uppladdad: assets/$b"; fi
done
for f in $JS $CSS; do c="$(http $SITE/portal/$f)"; [ "$c" = "200" ] || die "$f svarar $c"; done; ok "bundlarna svarar 200"
mup "portal-frontend/dist/index.html" "$PORTAL/index.html" || die "uppladdning index.html"
curl -s -m 20 "$SITE/portal/" | grep -q "$JS" && ok "personalportalen pekar på den nya bundlen" || die "personalportalen pekar inte på $JS"
echo "== Slutkontroll"; check_same "slutkontroll"; ok "sajt, portal och niptonline oförändrade"
[ "$(route_state)" = "retur_get=401 retur_post=401 pn_state=401" ] && ok "rutterna fortfarande på plats" || die "rutterna svarar inte som väntat efter frontend"
junk="$(mk "find $MPLUG $PORTAL -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-klinik-retur-galenius.sh rollback $BK)"
echo "Ingen försändelse har bokats. Nästa: öppna en norsk order med vald klinik och använd brickan PostNord retur, eller Paket på väg > Reservetiketter."

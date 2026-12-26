#!/bin/bash
# Driftsättning: Provitalia kan skicka längd (patient.height_cm) och vikt (patient.weight_kg) med ordern (valfria fält).
# Lagras krypterat (_mbp_pv_body_enc), raderas med övriga patientuppgifter, och följer med personnumrets loggade
# dekryptering till LabPortalen-knappen (Tampermonkey-skriptet fyller i rutorna).
#   Plugin mbp-portal-api: includes/partner-api.php, includes/partner-results.php, includes/rest/pnr.php
#   Portalens frontend: LabPortalen-knappen hämtar och skickar måtten (assets additivt, index.html sist)
# Inget i databasen ändras och inga befintliga ordrar rörs. Rollback återställer filerna från backupen.
#
#   tools/deploy-provitalia-langd-vikt.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
SSH_KEY="$HOME/.ssh/mbp_portal"; HOST="minablodprover.se@ssh.simply.com"
SITE="https://minablodprover.se"; API="$SITE/wp-json/mbp/v1"
SRC_DIR="wordpress-root/minablodprover/provitalia"; DEST="public_html/provitalia"
LP="wordpress-plugin/mbp-portal-api"; PLUG="public_html/wp-content/plugins/mbp-portal-api"; PORTAL="public_html/portal"
mk()  { ssh -i "$SSH_KEY" -o BatchMode=yes -o ConnectTimeout=30 "$HOST" "$@"; }
up()  { scp -q -i "$SSH_KEY" -o BatchMode=yes "$1" "$HOST:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }
# wp-cli kan sluta hastigt (exit 137): tre försök. RES:-rader filtreras fram; radbrytning läggs till efter koden.
wpe() { local code="$1" out i; for i in 1 2 3; do out="$(mk "cd public_html && wp eval '$code echo \"\\n\";' 2>/dev/null" | grep '^RES:' | tail -1)"; [ -n "$out" ] && { echo "${out#RES:}"; return 0; }; sleep 3; done; return 1; }
# Ett internt REST-anrop (räknas inte som felförsök): postnummer -> "namn1|km1;namn2|km2;namn3|km3;approx"
near() { wpe '$r = new WP_REST_Request( "POST", "/mbp/v1/clinics-near" ); $r->set_header( "content-type", "application/json" ); $r->set_body( wp_json_encode( [ "postcode" => "'"$1"'" ] ) ); $d = rest_do_request( $r )->get_data(); $o = []; foreach ( array_slice( $d["clinics"] ?? [], 0, 3 ) as $c ) $o[] = $c["name"] . "|" . $c["distanceKm"]; echo "RES:" . implode( ";", $o ) . ";approx=" . ( ! empty( $d["approx"] ) ? 1 : 0 );'; }



echo "== Förkontroller"
FILES="partner-api.php partner-results.php rest/pnr.php"
for f in $FILES; do [ -f "$LP/includes/$f" ] && ok "finns lokalt: $f" || fail_pre "saknas lokalt: $f"; done
grep -q "_mbp_pv_body_enc" "$LP/includes/partner-api.php" && grep -q "_mbp_pv_body_enc" "$LP/includes/partner-results.php" && grep -q "_mbp_pv_body_enc" "$LP/includes/rest/pnr.php" && ok "koden för längd/vikt finns i alla tre filerna" || fail_pre "koden för längd/vikt saknas"
JS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' portal-frontend/dist/index.html | head -1)"
CSS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.css' portal-frontend/dist/index.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle (kör npm run build)"
[ -n "$CSS" ] && [ -f "portal-frontend/dist/$CSS" ] && ok "css $CSS finns" || fail_pre "dist saknar css"
grep -q 'heightCm:[A-Za-z_$]*==null\|heightCm:[A-Za-z_$.?]*heightCm' "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen skickar längd/vikt till skriptet" || fail_pre "bundlen är byggd före ändringen"
tools/run-php-tests.sh >/dev/null 2>&1 && ok "PHP-testerna är gröna" || fail_pre "PHP-testerna är inte gröna"
snap() { echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "packages_code=$(http $API/niptonline/packages)"; echo "packages=$(curl -s -m 20 $API/niptonline/packages | md5s)"; echo "provitalia=$(http $SITE/provitalia/)"; echo "nipt_home=$(http https://niptonline.se/)"; echo "partner_guard=$(mbp_partner_guard)"; }
BEFORE="$(snap)"; echo "== Utgångsläge"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "partner_guard=ok" && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt"
STAT_BEFORE="$(wpe 'echo "RES:" . implode( ",", array_map( function( $o ) { return $o->get_id() . "=" . $o->get_status(); }, wc_get_orders( [ "limit" => -1, "meta_key" => "_mbp_brand", "meta_value" => "provitalia", "return" => "objects" ] ) ) );')"
echo "  Provitalia-ordrar före (id=status): ${STAT_BEFORE:-inga}"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
[ "$MODE" = "check" ] && { echo; echo "Allt klart (läsläge, inget uppladdat)."; exit 0; }

rollback() {
  local bk="$1"; echo "== ÅTERSTÄLLER från $bk"
  mk "cp -p $bk/partner-api.php $PLUG/includes/partner-api.php && cp -p $bk/partner-results.php $PLUG/includes/partner-results.php && cp -p $bk/pnr.php $PLUG/includes/rest/pnr.php && cp -p $bk/portal-index.html $PORTAL/index.html" && echo "  återställd" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $bk"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) partner=$(mbp_partner_guard)"
}
[ "$MODE" = "rollback" ] && { [ -n "${2:-}" ] || { echo "ange backupmapp"; exit 2; }; rollback "$2"; exit 0; }
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/provitalia-langd-vikt-$TS"
echo "== Backup ($BK)"
mk "mkdir -p $BK && cp -p $PLUG/includes/partner-api.php $BK/ && cp -p $PLUG/includes/partner-results.php $BK/ && cp -p $PLUG/includes/rest/pnr.php $BK/ && cp -p $PORTAL/index.html $BK/portal-index.html && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== Uppladdning (pluginfilerna kontrolleras innan något byts)"
for f in $FILES; do
  up "$LP/includes/$f" "$PLUG/includes/$f.new" || die "uppladdning $f"
  [ "$(mk "md5sum $PLUG/includes/$f.new | cut -c1-32")" = "$(md5s < $LP/includes/$f)" ] && ok "$f uppladdad (md5 stämmer)" || die "$f skadad vid uppladdning"
  mk "php -l $PLUG/includes/$f.new" >/dev/null || die "php -l $f"
done
mk "cd $PLUG/includes && mv partner-api.php.new partner-api.php && mv partner-results.php.new partner-results.php && mv rest/pnr.php.new rest/pnr.php && chmod 644 partner-api.php partner-results.php rest/pnr.php" || die "byte av filer"
ok "pluginfilerna på plats"
sleep 2; check_same "efter pluginuppladdning"; ok "sajt, portal, kassa, niptonline och partner-API oförändrade"
[ "$(wpe 'echo "RES:" . ( function_exists( "mbp_pv_wc_mark_done" ) && function_exists( "mbp_pv_wc_mark_open" ) ? "ja" : "nej" );')" = "ja" ] && ok "nya funktionerna är laddade på live" || die "nya funktionerna saknas på live"
echo "== Portalens frontend (assets additivt, index.html sist)"
for f in portal-frontend/dist/assets/*; do
  b="$(basename "$f")"
  if [ "$(mk "ls $PORTAL/assets/$b 2>/dev/null | wc -l" | tr -d ' ')" = "0" ]; then up "$f" "$PORTAL/assets/$b" || die "uppladdning $b"; echo "  uppladdad: assets/$b"; fi
done
for f in portal-frontend/dist/assets/*; do c="$(http $SITE/portal/assets/$(basename "$f"))"; [ "$c" = "200" ] || die "assets/$(basename "$f") svarar $c"; done; ok "alla assets i bygget svarar 200"
up "portal-frontend/dist/index.html" "$PORTAL/index.html" || die "uppladdning index.html"
curl -s -m 20 "$SITE/portal/" | grep -q "$JS" && ok "portalen pekar på den nya bundlen" || die "portalen pekar inte på $JS"
check_same "efter portalen"; ok "sajt, portal och niptonline oförändrade"
STAT_AFTER="$(wpe 'echo "RES:" . implode( ",", array_map( function( $o ) { return $o->get_id() . "=" . $o->get_status(); }, wc_get_orders( [ "limit" => -1, "meta_key" => "_mbp_brand", "meta_value" => "provitalia", "return" => "objects" ] ) ) );')"
[ "$STAT_AFTER" = "$STAT_BEFORE" ] && ok "inga ordrar ändrade (status oförändrad)" || die "orderstatus ändrades: före=$STAT_BEFORE efter=$STAT_AFTER"
junk="$(mk "find $PLUG/includes $PORTAL \( -name '._*' -o -name '*.new' \) 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-/.new-filer" || bad "kvarlämnat: $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-provitalia-langd-vikt.sh rollback $BK)"

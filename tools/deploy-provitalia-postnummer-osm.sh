#!/bin/bash
# Driftsättning: ny postnummertabell för "närmaste provtagare" på minablodprover.se (OpenStreetMap-bearbetning från Provitalia i
# stället för enbart GeoNames, som gav stadens mitt för de flesta storstadspostnummer).
#   Plugin mbp-portal-api: data/se-postcodes.json (ny tabell), data/se-postcodes.README.txt (källor/licens),
#                          includes/provio-clinics.php (ungefärlig/exakt plats, prefixsnitt av exakta poster)
#   Sida: public_html/provitalia/index.html (källhänvisning OSM/GeoNames i sidfoten)
# Inget i databasen ändras. Rollback återställer filerna från backupen.
#
#   tools/deploy-provitalia-postnummer-osm.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
SSH_KEY="$HOME/.ssh/mbp_portal"; HOST="minablodprover.se@ssh.simply.com"
SITE="https://minablodprover.se"; API="$SITE/wp-json/mbp/v1"
SRC_DIR="wordpress-root/minablodprover/provitalia"; DEST="public_html/provitalia"
LP="wordpress-plugin/mbp-portal-api"; PLUG="public_html/wp-content/plugins/mbp-portal-api"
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
for f in data/se-postcodes.json data/se-postcodes.README.txt includes/provio-clinics.php; do [ -f "$LP/$f" ] && ok "finns lokalt: $f" || fail_pre "saknas lokalt: $f"; done
python3 - "$LP/data/se-postcodes.json" <<'PY' && ok "tabellen är giltig JSON med rimliga värden" || fail_pre "tabellen är trasig eller har orimliga värden"
import json, sys
t = json.load(open(sys.argv[1]))
assert len(t) > 18000 and all(len(z) == 5 and z.isdigit() and len(v) in (2, 3) and 55 <= v[0] <= 69.5 and 10 <= v[1] <= 25 for z, v in t.items())
assert t['11763'] == [59.3099, 18.02185] and t['16555'][0] > 59 and t['41263'] != t['41103']
PY
grep -q "OpenStreetMap" "$SRC_DIR/index.html" && ok "sidans källhänvisning finns" || fail_pre "källhänvisning till OpenStreetMap saknas i sidan"
grep -q 'name="robots" content="noindex' "$SRC_DIR/index.html" && grep -q "var API = '/wp-json/mbp/v1/clinics-near';" "$SRC_DIR/index.html" && ! grep -qi niptonline "$SRC_DIR/index.html" && ok "sidan: noindex, egen endpoint, inget niptonline" || fail_pre "sidans grundkontroller misslyckades"
tools/run-php-tests.sh >/dev/null 2>&1 && ok "PHP-testerna är gröna" || fail_pre "PHP-testerna är inte gröna"
[ "$(wpe 'echo "RES:" . ( defined( "MBP_PROVIO_API_KEY" ) && MBP_PROVIO_API_KEY ? "ja" : "nej" );')" = "ja" ] && ok "synken har sin nyckel" || fail_pre "MBP_PROVIO_API_KEY saknas på live"
snap() { echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "packages_code=$(http $API/niptonline/packages)"; echo "packages=$(curl -s -m 20 $API/niptonline/packages | md5s)"; echo "har_finns_vi=$(http $SITE/har-finns-vi/)"; echo "provitalia=$(http $SITE/provitalia/)"; echo "partner_guard=$(mbp_partner_guard)"; }
BEFORE="$(snap)"; echo "== Utgångsläge"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "provitalia=200" && echo "$BEFORE" | grep -q "partner_guard=ok" && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt"
BEF_L="$(near 11763)"; echo "  före, 117 63: $BEF_L"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
[ "$MODE" = "check" ] && { echo; echo "Allt klart (läsläge, inget uppladdat)."; exit 0; }

rollback() {
  local bk="$1"; echo "== ÅTERSTÄLLER från $bk"
  mk "cp -p $bk/se-postcodes.json $PLUG/data/se-postcodes.json && cp -p $bk/provio-clinics.php $PLUG/includes/provio-clinics.php && cp -p $bk/index.html $DEST/index.html && rm -f $PLUG/data/se-postcodes.README.txt" && echo "  återställd" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $bk"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) /provitalia/=$(http $SITE/provitalia/) partner=$(mbp_partner_guard)"
}
[ "$MODE" = "rollback" ] && { [ -n "${2:-}" ] || { echo "ange backupmapp"; exit 2; }; rollback "$2"; exit 0; }
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/provitalia-postnummer-osm-$TS"
echo "== Backup ($BK)"
mk "mkdir -p $BK && cp -p $PLUG/data/se-postcodes.json $BK/se-postcodes.json && cp -p $PLUG/includes/provio-clinics.php $BK/provio-clinics.php && cp -p $DEST/index.html $BK/index.html && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== Uppladdning (tabellen och koden tillsammans, sidan sist)"
up "$LP/data/se-postcodes.json" "$PLUG/data/se-postcodes.json.new" || die "uppladdning tabell"
[ "$(mk "md5sum $PLUG/data/se-postcodes.json.new | cut -c1-32")" = "$(md5s < $LP/data/se-postcodes.json)" ] && ok "tabellen uppladdad (md5 stämmer)" || die "tabellen skadad vid uppladdning"
up "$LP/includes/provio-clinics.php" "$PLUG/includes/provio-clinics.php.new" || die "uppladdning provio-clinics.php"
mk "php -l $PLUG/includes/provio-clinics.php.new" >/dev/null || die "php -l provio-clinics.php"
up "$LP/data/se-postcodes.README.txt" "$PLUG/data/se-postcodes.README.txt" || die "uppladdning README"
mk "mv $PLUG/data/se-postcodes.json.new $PLUG/data/se-postcodes.json && mv $PLUG/includes/provio-clinics.php.new $PLUG/includes/provio-clinics.php && chmod 644 $PLUG/data/se-postcodes.json $PLUG/data/se-postcodes.README.txt $PLUG/includes/provio-clinics.php" || die "byte av filer"
ok "tabell och kod på plats"
sleep 2; check_same "efter pluginuppladdning"; ok "sajt, portal, kassa och partner-API oförändrade"

echo "== Kontroll mot Alis exempel (internt anrop)"
L="$(near 11763)"; echo "  117 63 Liljeholmen: $L"
echo "$L" | head -c 200 | grep -q "Unilabs Liljeholmen" && ok "Unilabs Liljeholmen kommer med bland de tre första" || die "Liljeholmen: Unilabs Liljeholmen saknas bland de tre första"
H="$(near 16555)"; echo "  165 55 Hässelby: $H"
echo "$H" | grep -q "^Unilabs Hässelby närlaboratorium|0\." && ok "Hässelby ger Unilabs Hässelby (under 1 km)" || die "Hässelby: fel första träff"
G1="$(near 41103)"; G2="$(near 41263)"; G3="$(near 41831)"; echo "  411 03: $G1"; echo "  412 63: $G2"; echo "  418 31: $G3"
[ "$G1" != "$G2" ] && [ "$G1" != "$G3" ] && [ "$G2" != "$G3" ] && ok "tre göteborgska postnummer ger tre olika svar" || die "göteborgska postnummer ger fortfarande samma svar"
E="$(curl -s -m 20 -X POST $API/clinics-near -H 'Content-Type: application/json' -d '{"postcode":"11763"}')"
echo "$E" | grep -q '"ok":true' && ok "endpointen svarar även utifrån (HTTP)" || die "endpointen nås inte utifrån"

echo "== Uppladdning av sidan"
up "$SRC_DIR/index.html" "$DEST/index.html" || die "uppladdning av sidan"
mk "chmod 644 $DEST/index.html"
B="$(curl -s -m 30 -L $SITE/provitalia/)"; c="$(http $SITE/provitalia/)"
[ "$c" = "200" ] && ok "/provitalia/ svarar 200" || die "/provitalia/ svarar $c"
echo "$B" | grep -q 'name="robots" content="noindex' && ok "sidan serveras med noindex" || die "sidan är inte vår fil"
echo "$B" | grep -q 'openstreetmap.org/copyright' && ok "källhänvisningen syns i sidfoten" || die "källhänvisningen saknas i den serverade sidan"
echo "$B" | grep -qi 'niptonline' && die "sidan nämner niptonline" || ok "sidan nämner inte niptonline"
echo "$B" | grep -q "var API = '/wp-json/mbp/v1/clinics-near';" && echo "$B" | grep -q 'postnummer=(' && ok "egen endpoint och postnummerlänk ligger kvar" || die "endpoint/postnummerlänk saknas"
echo "$B" | grep -q 'id="near-form"' && echo "$B" | grep -q 'class="x" role="img"' && echo "$B" | grep -q 'provitalia-ordmarke.png' && ok "kort, kryss och ordmärke ligger kvar" || die "kort/kryss/ordmärke saknas"
echo "$B" | grep -qi 'googletagmanager\|elementor\|wp-content/themes' && die "sidan innehåller spårning eller tema" || ok "inget tema, ingen Tag Manager"
check_same "efter sidan"; ok "sajt, portal, Här finns vi, kassa och partner-API oförändrade"
junk="$(mk "find $DEST $PLUG -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-provitalia-postnummer-osm.sh rollback $BK)"
echo "Läsprov: minablodprover.se/provitalia/#postnummer=11763 -> Unilabs Liljeholmen överst. #postnummer=16555 -> Unilabs Hässelby."

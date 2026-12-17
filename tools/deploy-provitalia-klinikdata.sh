#!/bin/bash
# Driftsättning: minablodprover.se får EGEN klinikdata och egen "närmaste provtagare" (helt utan niptonline), och kartsidan
# /provitalia/ söker direkt på länken /provitalia/#postnummer=41103 (länk från Mitt Provitalia).
#
#   Plugin mbp-portal-api (tre filer):
#     includes/provio-clinics.php  – ny: nattlig synk av Provios /v1/locations (nyckel MBP_PROVIO_API_KEY i wp-config.php),
#                                    POST /wp-json/mbp/v1/clinics-near (öppen, högst 60 anrop / 15 min / IP)
#     data/se-postcodes.json       – ny: postnummer -> koordinat (GeoNames, CC BY 4.0)
#     mbp-portal-api.php           – laddar den nya filen
#   Sida: public_html/provitalia/index.html – anropar /wp-json/mbp/v1/clinics-near (inte längre niptonline) + #postnummer-länken.
#
# FÖRUTSÄTTNING: MBP_PROVIO_API_KEY finns i wp-config.php (förkontrollen kräver det).
# Inget i databasen ändras förutom två nya options (mbp_provio_data, mbp_provio_status) och en ny cron-händelse. Brytare rörs inte.
#
#   tools/deploy-provitalia-klinikdata.sh check | deploy | rollback <backupmapp>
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
# wp-cli på servern kan sluta hastigt (exit 137): försök tre gånger. Utskriften filtreras på RES:-rader (radbrytning läggs till
# efter koden, annars hamnar PHP-notiser från andra plugin på samma rad).
wpe() { local code="$1" out i; for i in 1 2 3; do out="$(mk "cd public_html && wp eval '$code echo \"\\n\";' 2>/dev/null" | grep '^RES:' | tail -1)"; [ -n "$out" ] && { echo "${out#RES:}"; return 0; }; sleep 3; done; return 1; }

echo "== Förkontroller"
for f in includes/provio-clinics.php data/se-postcodes.json mbp-portal-api.php; do [ -f "$LP/$f" ] && ok "finns lokalt: $f" || fail_pre "saknas lokalt: $f"; done
grep -q "includes/provio-clinics.php" "$LP/mbp-portal-api.php" && ok "pluginen laddar provio-clinics.php" || fail_pre "mbp-portal-api.php laddar inte provio-clinics.php"
[ -f "$SRC_DIR/index.html" ] && ok "sidan finns lokalt" || fail_pre "saknar $SRC_DIR/index.html"
grep -q 'name="robots" content="noindex' "$SRC_DIR/index.html" && ok "noindex finns" || fail_pre "noindex saknas"
grep -q 'data-services-exclude="Näsprov"' "$SRC_DIR/index.html" && ok "kartfiltret Näsprov finns" || fail_pre "kartfiltret Näsprov saknas"
grep -q 'data-collection="galenius"' "$SRC_DIR/index.html" && ok "Provio-samlingen galenius" || fail_pre "fel Provio-samling"
! grep -qi 'googletagmanager\|gtag(\|fbq(\|facebook\|clarity' "$SRC_DIR/index.html" && ok "ingen spårningskod i filen" || fail_pre "spårningskod hittad i filen"
grep -q "var API = '/wp-json/mbp/v1/clinics-near';" "$SRC_DIR/index.html" && ok "sidan anropar minablodprovers egen endpoint" || fail_pre "sidan anropar inte /wp-json/mbp/v1/clinics-near"
! grep -qi 'niptonline' "$SRC_DIR/index.html" && ok "sidan nämner inte niptonline" || fail_pre "sidan nämner niptonline"
grep -q 'postnummer=(' "$SRC_DIR/index.html" && ok "postnummerlänken finns i filen" || fail_pre "postnummerlänken saknas i filen"
grep -q 'class="x" role="img"' "$SRC_DIR/index.html" && grep -q 'id="near-more"' "$SRC_DIR/index.html" && grep -q 'id="near-form"' "$SRC_DIR/index.html" && ok "kryss, Visa fler och kortet finns kvar" || fail_pre "kryss/Visa fler/kort saknas i filen"
tools/run-php-tests.sh >/dev/null 2>&1 && ok "PHP-testerna är gröna" || fail_pre "PHP-testerna är inte gröna (kör tools/run-php-tests.sh)"
K="$(wpe 'echo "RES:" . ( defined( "MBP_PROVIO_API_KEY" ) && MBP_PROVIO_API_KEY ? "ja" : "nej" );')"
[ "$K" = "ja" ] && ok "MBP_PROVIO_API_KEY finns i wp-config.php på live" || fail_pre "MBP_PROVIO_API_KEY saknas i wp-config.php (läggs dit först, se docs/live-state.md)"
[ "$(http $SITE/provitalia/)" = "200" ] && ok "live-sidan svarar 200 före" || fail_pre "live-sidan svarar inte 200"

snap() { echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "packages_code=$(http $API/niptonline/packages)"; echo "packages=$(curl -s -m 20 $API/niptonline/packages | md5s)"; echo "har_finns_vi=$(http $SITE/har-finns-vi/)"; echo "provitalia=$(http $SITE/provitalia/)"; echo "partner_guard=$(mbp_partner_guard)"; }
BEFORE="$(snap)"; echo "== Utgångsläge"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "har_finns_vi=200" && echo "$BEFORE" | grep -q "partner_guard=ok" && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
[ "$MODE" = "check" ] && { echo; echo "Allt klart (läsläge, inget uppladdat)."; exit 0; }

rollback() {
  local bk="$1"; echo "== ÅTERSTÄLLER från $bk"
  mk "cp -p $bk/mbp-portal-api.php $PLUG/mbp-portal-api.php && cp -p $bk/index.html $DEST/index.html && rm -f $PLUG/includes/provio-clinics.php $PLUG/data/se-postcodes.json" && echo "  återställd (nya filer borttagna)" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $bk"
  mk "cd public_html && wp cron event delete mbp_provio_sync_event >/dev/null 2>&1; true"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) /provitalia/=$(http $SITE/provitalia/) partner=$(mbp_partner_guard)"
}
[ "$MODE" = "rollback" ] && { [ -n "${2:-}" ] || { echo "ange backupmapp"; exit 2; }; rollback "$2"; exit 0; }
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/provitalia-klinikdata-$TS"
echo "== Backup ($BK)"
mk "mkdir -p $BK && cp -p $PLUG/mbp-portal-api.php $BK/mbp-portal-api.php && cp -p $DEST/index.html $BK/index.html && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== Uppladdning av pluginen (nya filer först, laddaren sist)"
mk "mkdir -p $PLUG/data" || die "skapa data-katalog"
up "$LP/includes/provio-clinics.php" "$PLUG/includes/provio-clinics.php" || die "uppladdning provio-clinics.php"
mk "php -l $PLUG/includes/provio-clinics.php" >/dev/null || die "php -l provio-clinics.php"; ok "provio-clinics.php uppladdad och lintad"
up "$LP/data/se-postcodes.json" "$PLUG/data/se-postcodes.json" || die "uppladdning se-postcodes.json"
[ "$(mk "md5sum $PLUG/data/se-postcodes.json | cut -c1-32")" = "$(md5s < $LP/data/se-postcodes.json)" ] && ok "postnummertabellen uppladdad (md5 stämmer)" || die "postnummertabellen skadad vid uppladdning"
up "$LP/mbp-portal-api.php" "$PLUG/mbp-portal-api.php" || die "uppladdning mbp-portal-api.php"
mk "php -l $PLUG/mbp-portal-api.php" >/dev/null || die "php -l mbp-portal-api.php"; ok "mbp-portal-api.php uppladdad och lintad"
mk "chmod 644 $PLUG/includes/provio-clinics.php $PLUG/data/se-postcodes.json $PLUG/mbp-portal-api.php"
sleep 2; check_same "efter pluginuppladdning"; ok "sajt, portal, kassa och partner-API oförändrade"

echo "== Första synken mot Provio"
S="$(wpe 'echo "RES:" . wp_json_encode( mbp_provio_sync() );')" || die "synken kunde inte köras"
echo "  $S"
echo "$S" | grep -q '"ok":true' || die "synken misslyckades"
N="$(echo "$S" | grep -o '"count":[0-9]*' | cut -d: -f2)"; [ "${N:-0}" -ge 100 ] && ok "$N platser sparade" || die "för få platser ($N)"
C="$(wpe 'echo "RES:" . ( wp_next_scheduled( "mbp_provio_sync_event" ) ? "ja" : "nej" );')"; [ "$C" = "ja" ] && ok "nattlig synk är schemalagd" || die "nattlig synk saknas i cron"

echo "== Endpointen (internt anrop, räknas inte som felförsök)"
T="$(wpe '$r = new WP_REST_Request( "POST", "/mbp/v1/clinics-near" ); $r->set_header( "content-type", "application/json" ); $r->set_body( wp_json_encode( [ "postcode" => "41103" ] ) ); $d = rest_do_request( $r )->get_data(); $names = array_column( $d["clinics"] ?? [], "name" ); echo "RES:" . wp_json_encode( [ "ok" => $d["ok"] ?? null, "n" => count( $names ), "first" => $names[0] ?? "", "gk" => (int) in_array( "Göteborgskliniken", $names, true ) ] );')" || die "endpointen kunde inte anropas"
echo "  $T"
echo "$T" | grep -q '"ok":true' && echo "$T" | grep -q '"n":8' && echo "$T" | grep -q '"gk":0' && ok "41103 ger 8 provtagare, spärrad klinik saknas" || die "endpointen svarar fel"
E="$(curl -s -m 20 -X POST $API/clinics-near -H 'Content-Type: application/json' -d '{"postcode":"41103"}')"
echo "$E" | grep -q '"ok":true' && ok "endpointen svarar även utifrån (HTTP)" || { bad "endpointen svarade inte JSON utifrån (kan vara brandvägg/WAF): $(echo "$E" | head -c 120)"; die "endpointen nås inte utifrån"; }

echo "== Uppladdning av sidan"
up "$SRC_DIR/index.html" "$DEST/index.html" || die "uppladdning av sidan"
mk "chmod 644 $DEST/index.html"
B="$(curl -s -m 30 -L $SITE/provitalia/)"; c="$(http $SITE/provitalia/)"
[ "$c" = "200" ] && ok "/provitalia/ svarar 200" || die "/provitalia/ svarar $c"
echo "$B" | grep -q 'name="robots" content="noindex' && ok "sidan serveras med noindex" || die "sidan är inte vår fil"
echo "$B" | grep -q "var API = '/wp-json/mbp/v1/clinics-near';" && ok "sidan anropar den egna endpointen" || die "sidan anropar inte den egna endpointen"
echo "$B" | grep -qi 'niptonline' && die "sidan nämner niptonline" || ok "sidan nämner inte niptonline"
echo "$B" | grep -q 'postnummer=(' && ok "sidan har postnummerlänken" || die "postnummerlänken saknas i den serverade sidan"
echo "$B" | grep -q 'id="near-form"' && echo "$B" | grep -q 'class="x" role="img"' && ok "kort och kryss ligger kvar" || die "kort/kryss saknas i den serverade sidan"
echo "$B" | grep -q 'provitalia-ordmarke.png' && [ "$(http $SITE/provitalia/provitalia-ordmarke.png)" = "200" ] && ok "ordmärket ligger kvar" || die "ordmärket saknas"
echo "$B" | grep -qi 'googletagmanager\|elementor\|wp-content/themes' && die "sidan innehåller spårning eller tema" || ok "inget tema, ingen Tag Manager"
check_same "efter sidan"; ok "sajt, portal, Här finns vi, kassa och partner-API oförändrade"
junk="$(mk "find $DEST $PLUG -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-provitalia-klinikdata.sh rollback $BK)"
echo "Läsprov: öppna minablodprover.se/provitalia/#postnummer=41103  -> tre provtagare i Göteborg, Citysjukhuset +7 överst. /provitalia/ och #postnummer=411 ska se ut som förut."
echo "Till Provitalia: POST https://minablodprover.se/wp-json/mbp/v1/clinics-near  {\"postcode\":\"41103\"}  (högst 60 anrop / 15 min / IP)"

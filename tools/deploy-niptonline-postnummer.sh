#!/bin/bash
# Driftsättning (niptonline.se): ny postnummertabell för "närmaste provtagare" (OpenStreetMap-bearbetning i stället för enbart
# GeoNames, som gav stadens mitt för de flesta storstadspostnummer). Samma tabell och logik som på minablodprover.se.
#   Plugin niptonline-checkout: data/se-postcodes.json (ny tabell), data/README.txt, includes/nearest-clinics.php (exakt/ungefärlig plats,
#   prefixsnitt av exakta poster), includes/nipt-process.php (källhänvisning OpenStreetMap + GeoNames i patientsidans fotnot).
# Personalportalens "närmaste provtagare" frågar samma endpoint och får den nya tabellen automatiskt (30 min cache per postnummer).
# Inget i databasen ändras. Rollback återställer filerna.
#
#   tools/deploy-niptonline-postnummer.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; NKEY="$HOME/.ssh/niptonline_portal"
MH="minablodprover.se@ssh.simply.com"; NH="niptonline.se@ssh.simply.com"
SITE="https://minablodprover.se"; NIPT="https://niptonline.se"; API="$SITE/wp-json/mbp/v1"
NPLUG="public_html/wp-content/plugins/niptonline-checkout"; LN="wordpress-plugin/niptonline-checkout"
FILES="data/se-postcodes.json data/README.txt includes/nearest-clinics.php includes/nipt-process.php"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
nk()  { ssh -i "$NKEY" -o BatchMode=yes -o ConnectTimeout=30 "$NH" "$@"; }
nup() { scp -q -i "$NKEY" -o BatchMode=yes "$1" "$NH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }
# wp-cli kan sluta hastigt (exit 137): tre försök. RES:-rader filtreras fram; radbrytning läggs till efter koden.
nwpe() { local code="$1" out i; for i in 1 2 3; do out="$(nk "cd public_html && wp eval '$code echo \"\\n\";' 2>/dev/null" | grep '^RES:' | tail -1)"; [ -n "$out" ] && { echo "${out#RES:}"; return 0; }; sleep 3; done; return 1; }
# Internt anrop till niptonlines endpoint: postnummer -> "namn1|km1;namn2|km2;namn3|km3;approx=0/1"
near() { nwpe '$r = new WP_REST_Request( "POST", "/niptco/v1/clinics-near" ); $r->set_header( "content-type", "application/json" ); $r->set_body( wp_json_encode( [ "postcode" => "'"$1"'" ] ) ); $d = rest_do_request( $r )->get_data(); $o = []; foreach ( array_slice( $d["clinics"] ?? [], 0, 3 ) as $c ) $o[] = $c["name"] . "|" . $c["distanceKm"]; echo "RES:" . implode( ";", $o ) . ";approx=" . ( ! empty( $d["approx"] ) ? 1 : 0 );'; }

echo "== Förkontroller"
for f in $FILES; do [ -f "$LN/$f" ] && ok "finns lokalt: $f" || fail_pre "saknas lokalt: $f"; done
python3 - "$LN/data/se-postcodes.json" <<'PY' && ok "tabellen är giltig JSON med rimliga värden" || fail_pre "tabellen är trasig eller har orimliga värden"
import json, sys
t = json.load(open(sys.argv[1]))
assert len(t) > 18000 and all(len(z) == 5 and z.isdigit() and len(v) in (2, 3) and 55 <= v[0] <= 69.5 and 10 <= v[1] <= 25 for z, v in t.items())
assert t['11763'] == [59.3099, 18.02185] and t['16555'][0] > 59 and t['41263'] != t['41103']
PY
cmp -s "$LN/data/se-postcodes.json" wordpress-plugin/mbp-portal-api/data/se-postcodes.json && ok "samma tabell som på minablodprover.se" || fail_pre "tabellen skiljer från minablodprovers"
grep -q "OpenStreetMap" "$LN/includes/nipt-process.php" && ok "patientsidans källhänvisning nämner OpenStreetMap" || fail_pre "källhänvisning saknas i nipt-process.php"
tools/run-php-tests.sh >/dev/null 2>&1 && ok "PHP-testerna är gröna" || fail_pre "PHP-testerna är inte gröna (kör tools/run-php-tests.sh)"
[ "$(nk "ls $NPLUG/data/se-postcodes.json 2>/dev/null | wc -l" | tr -d ' ')" = "1" ] && ok "den gamla tabellen finns på niptonline" || fail_pre "gamla tabellen saknas på niptonline"
# Servern dödar ibland wp-kommandot strax efter PHP-testerna (exit 137): vänta och försök igen i stället för att tro att något är fel.
partner() { local i g; for i in 1 2 3 4; do g="$(mbp_partner_guard)"; [ "$g" = "ok" ] && break; sleep 20; done; echo "$g"; }
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "packages=$(curl -s -m 20 $API/niptonline/packages | md5s)"
  echo "partner_guard=$(partner)"; echo "nipt_home=$(http $NIPT/)"
  echo "nipt_chain=$(curl -s -m 20 -w ' %{http_code}' "$NIPT/wp-json/niptco/v1/nipt/nipt-process/status?token=ogiltig" | grep -o 'mbp_nipt_invalid_link\| [0-9]*$' | tr -d '\n')"
}
echo "== Utgångsläge"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" && echo "$BEFORE" | grep -q "nipt_home=200" && echo "$BEFORE" | grep -q "nipt_chain=mbp_nipt_invalid_link 404" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
echo "  före, 117 63: $(near 11763)"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
[ "$MODE" = "check" ] && { echo; echo "Allt klart (läsläge, inget uppladdat)."; exit 0; }

rollback() {
  local b="$1" f
  echo "== ÅTERSTÄLLER från $b"
  for f in $FILES; do nk "cp -p $b/$(echo $f | tr '/' '_') $NPLUG/$f" && echo "  återställt: $f" || echo "  ÅTERSTÄLLNINGEN AV $f MISSLYCKADES – backup: $b"; done
  echo "  efter: nipt_home=$(http $NIPT/) home=$(http $SITE/) portal=$(http $SITE/portal/)"
}
[ "$MODE" = "rollback" ] && { [ -n "${2:-}" ] || { echo "ange backupmapp"; exit 2; }; rollback "$2"; exit 0; }
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/niptonline-postnummer-$TS"
echo "== Backup på niptonline ($BK)"
nk "mkdir -p $BK && for f in $FILES; do cp -p $NPLUG/\$f $BK/\$(echo \$f | tr '/' '_'); done && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== Uppladdning (tabell och kod tillsammans, patientsidan sist)"
nup "$LN/data/se-postcodes.json" "$NPLUG/data/se-postcodes.json.new" || die "uppladdning tabell"
[ "$(nk "md5sum $NPLUG/data/se-postcodes.json.new | cut -c1-32")" = "$(md5s < $LN/data/se-postcodes.json)" ] && ok "tabellen uppladdad (md5 stämmer)" || die "tabellen skadad vid uppladdning"
nup "$LN/includes/nearest-clinics.php" "$NPLUG/includes/nearest-clinics.php.new" || die "uppladdning nearest-clinics.php"
nk "php -l $NPLUG/includes/nearest-clinics.php.new" >/dev/null || die "php -l nearest-clinics.php"
nup "$LN/data/README.txt" "$NPLUG/data/README.txt" || die "uppladdning README"
nk "mv $NPLUG/data/se-postcodes.json.new $NPLUG/data/se-postcodes.json && mv $NPLUG/includes/nearest-clinics.php.new $NPLUG/includes/nearest-clinics.php && chmod 644 $NPLUG/data/se-postcodes.json $NPLUG/data/README.txt $NPLUG/includes/nearest-clinics.php" || die "byte av filer"
ok "tabell och kod på plats"
sleep 2; check_same "efter tabell och kod"; ok "sajt, portal, niptonline och partner-API oförändrade"

echo "== Kontroll av endpointen (internt anrop)"
L="$(near 11763)"; echo "  117 63 Liljeholmen: $L"
echo "$L" | grep -q "Liljeholmen" && ok "en klinik i Liljeholmen kommer med bland de tre första" || die "Liljeholmen: ingen Liljeholmen-klinik bland de tre första"
H="$(near 16555)"; echo "  165 55 Hässelby: $H"
echo "$H" | grep -q "^[^|]*Hässelby[^|]*|0\." && ok "Hässelby ger en Hässelby-klinik först (under 1 km)" || die "Hässelby: fel första träff"
G1="$(near 41103)"; G2="$(near 41263)"; G3="$(near 41831)"; echo "  411 03: $G1"; echo "  412 63: $G2"; echo "  418 31: $G3"
[ "$G1" != "$G2" ] && [ "$G1" != "$G3" ] && [ "$G2" != "$G3" ] && ok "tre göteborgska postnummer ger tre olika svar" || die "göteborgska postnummer ger fortfarande samma svar"
E="$(curl -s -m 20 -X POST $NIPT/wp-json/niptco/v1/clinics-near -H 'Content-Type: application/json' -d '{"postcode":"11763"}')"
echo "$E" | grep -q '"ok":true' && ok "endpointen svarar även utifrån (HTTP)" || die "endpointen nås inte utifrån"

echo "== Patientsidan"
nup "$LN/includes/nipt-process.php" "$NPLUG/includes/nipt-process.php" || die "uppladdning nipt-process.php"
nk "php -l $NPLUG/includes/nipt-process.php" >/dev/null || die "php -l nipt-process.php"
nk "grep -q 'openstreetmap.org/copyright' $NPLUG/includes/nipt-process.php" && ok "källhänvisningen ligger på niptonline" || die "källhänvisningen ligger inte på niptonline"
sleep 2; check_same "slutkontroll"; ok "sajt, portal och niptonline oförändrade"
junk="$(nk "find $NPLUG -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK på niptonline   (återställ med: tools/deploy-niptonline-postnummer.sh rollback $BK)"
echo "Kör nu: tools/live-sync.sh check"
echo "Läsprov: patientsidan (riktig länk): kortet 'Provtagningsställen nära dig' och fotnoten 'Postnummerdata: © OpenStreetMap-bidragsgivare (ODbL) och GeoNames (CC BY 4.0)'. Personalportalen: en niptonline-order i Liljeholmen."

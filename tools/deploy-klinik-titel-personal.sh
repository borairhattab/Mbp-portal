#!/bin/bash
# Driftsättning: (1) personal (ägare) går in i klinikportalen med personalportalens inloggning, och (2) titel på klinikanvändare (t.ex. Sjuksköterska).
# (1) Ägare som är inloggad i personalportalen ser knappar per klinik på klinikportalens inloggningssida och går direkt in som personal
#     (ingen ny SMS-kod; sessionen dör när personalsessionen dör; allt loggas som staff:<namn>; lösenord/authenticator hanteras i personalportalen).
#     Nya rutter /clinic/staff-clinics och /clinic/staff-login kräver ägarbehörighet. Länk "Öppna klinikportalen" under Inställningar > Kliniker.
# (2) Titel:  Fritext, obligatorisk när man skapar en användare, kan bytas i
# Inställningar > Kliniker. Visas i personalens användarlista, under namnet i klinikportalen och i orderanteckningarna
# ("Provtagning registrerad av kliniken (Anna Svensson, Sjuksköterska)...").
#  - MBP-plugin mbp-portal-api: includes/clinic.php (kolumnen title på mbp_clinic_users, skapas av dbDelta när MBP_CLINIC_DB_VERSION
#    går 2 -> 3; befintliga användare får tom titel) och includes/rest/clinic.php (fältet, ny rutt /clinic-users/<id>/title, anteckningar).
#  - Personalportalens frontend (användarlistan/formuläret) och klinikportalens frontend (rubrik + Konto). Assets additivt, sidorna sist.
# Inga användare, ordrar eller kit ändras; befintliga användare visas med "titel saknas" tills någon sätter den.
#
#   tools/deploy-klinik-titel-personal.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
MPLUG="public_html/wp-content/plugins/mbp-portal-api"; LM="wordpress-plugin/mbp-portal-api"; PORTAL="public_html/portal"; KLINIK="public_html/klinik"
# Ordningen spelar roll: de nya filerna först, sedan mbp-portal-api.php som hämtar in dem.
NEW=""
CHANGED="includes/clinic.php includes/rest/clinic.php"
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
  mk "f=/tmp/mbp_klinik_\$\$.php; echo $b64 | base64 -d > \$f && cd public_html && wp eval-file \$f 2>/dev/null | grep -o 'CHK:.*:CHK'; rm -f \$f" 2>/dev/null | head -1
}

# De nya rutterna ska finnas och kräva inloggning (401). 404 betyder att pluginet inte laddat dem. Inget anrop mot /partner/*.
http_post_code() { curl -s -o /dev/null -m 20 -w "%{http_code}" -X POST -H "Content-Type: application/json" -d "{}" "$1"; }
routes_state() {
  echo "clinic_me=$(http $API/clinic/me)"; echo "clinic_patients=$(http $API/clinic/patients)"; echo "staff_clinics=$(http $API/clinics)"
}
# Tabeller och klinikpost, direkt från databasen (läser bara).
title_col() { mk "cd public_html && wp eval 'global \$wpdb; echo \"COL:\".count(\$wpdb->get_results(\"SHOW COLUMNS FROM {\$wpdb->prefix}mbp_clinic_users LIKE \\\"title\\\"\")).\":COL\";' 2>/dev/null | grep -o 'COL:.*:COL'" 2>/dev/null | head -1; }
db_state() {
  mk "cd public_html && wp eval 'global \$wpdb; \$p=\$wpdb->prefix; echo \"CL:\".\$wpdb->get_var(\"SELECT COUNT(*) FROM {\$p}mbp_clinics\").\":\".\$wpdb->get_var(\"SELECT COUNT(*) FROM {\$p}mbp_clinic_users\").\":\".\$wpdb->get_var(\"SELECT COUNT(*) FROM {\$p}mbp_clinic_kits\").\":\".\$wpdb->get_var(\"SELECT name FROM {\$p}mbp_clinics ORDER BY id LIMIT 1\").\":CL\";' 2>/dev/null | grep -o 'CL:.*:CL'" 2>/dev/null | head -1
}

retry_db() { local v i; for i in 1 2 3; do v="$(db_state)"; [ -n "$v" ] && { echo "$v"; return; }; sleep 5; done; }
echo "== Förkontroller"
for f in $MFILES; do [ -f "$LM/$f" ] || fail_pre "saknas lokalt: $f"; done
DIFF="$(git diff --name-only main -- "$LM" | sed "s|^$LM/||" | sort | tr '\n' ' ')"
LIST="$(printf '%s\n' $MFILES | sort | tr '\n' ' ')"
if [ -z "$DIFF" ] || [ "$DIFF" = "$LIST" ]; then ok "fillistan stämmer med vad grenen ändrat"; else fail_pre "fillistan skiljer från grenen: $DIFF"; fi
JS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' portal-frontend/dist/index.html | head -1)"
CSS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.css' portal-frontend/dist/index.html | head -1)"
KJS="$(grep -o 'assets/klinik-[A-Za-z0-9_-]*\.js' portal-frontend/dist-klinik/klinik.html | head -1)"
KCSS="$(grep -o 'assets/klinik-[A-Za-z0-9_-]*\.css' portal-frontend/dist-klinik/klinik.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle (kör npm run build)"
[ -n "$CSS" ] && [ -f "portal-frontend/dist/$CSS" ] && ok "css $CSS finns" || fail_pre "dist saknar css"
[ -n "$KJS" ] && [ -f "portal-frontend/dist-klinik/$KJS" ] && ok "klinikbundle $KJS finns" || fail_pre "dist-klinik saknar bundle (kör npm run build:klinik)"
[ -n "$KCSS" ] && [ -f "portal-frontend/dist-klinik/$KCSS" ] && ok "klinik-css $KCSS finns" || fail_pre "dist-klinik saknar css"
grep -q "Ändra titel" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "Öppna klinikportalen" "portal-frontend/dist/$JS" 2>/dev/null && ok "personalportalens bundle innehåller titelfunktionen och länken till klinikportalen" || fail_pre "personalportalens bundle är byggd före ändringen"
grep -q "Gå in direkt som personal" "portal-frontend/dist-klinik/$KJS" 2>/dev/null && ok "klinikbundlen innehåller personalinloggningen" || fail_pre "klinikbundlen saknar personalinloggningen"
grep -q "Hjälp med tidbokning (norsk patient)" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen innehåller också portaletiketten (redan live)" || fail_pre "bundlen saknar portaletiketten – bygg om från aktuell main"
grep -q "https://minablodprover.se" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "https://minablodprover.se" "portal-frontend/dist-klinik/$KJS" 2>/dev/null && ok "API-adressen är inbyggd i båda" || fail_pre "API-adressen saknas i en bundle"
[ "$(http $SITE/portal/logo-niptonline.png)" = "200" ] && ok "logotypen finns på servern" || fail_pre "logotypen /portal/logo-niptonline.png saknas på servern"
R=0; for i in 1 2 3; do tools/run-php-tests.sh >/tmp/mbp_klinik_tests_$$.log 2>&1 && { R=1; break; }; sleep 4; done
[ "$R" = 1 ] && ok "PHP-testerna är gröna" || { fail_pre "PHP-testerna är inte gröna (tre försök)"; tail -15 /tmp/mbp_klinik_tests_$$.log; }
rm -f /tmp/mbp_klinik_tests_$$.log
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
data_sum_retry() { local v i; for i in 1 2 3; do v="$(data_sum)"; [ -n "$v" ] && { echo "$v"; return; }; sleep 5; done; }
DATA_BEFORE="$(data_sum_retry)"; DATA_AGAIN="$(data_sum_retry)"
[ -n "$DATA_BEFORE" ] && [ "$DATA_BEFORE" = "$DATA_AGAIN" ] && ok "kontrollsummor för befintliga ordrar: $DATA_BEFORE" || fail_pre "kontrollsummorna går inte att läsa stabilt: '$DATA_BEFORE' / '$DATA_AGAIN'"
KEXIST="$(mk "[ -f $KLINIK/index.html ] && echo finns || echo saknas")"
[ "$KEXIST" = "finns" ] && ok "klinikportalens sida finns (byts)" || fail_pre "public_html/klinik/index.html saknas"
DB_BEFORE="$(retry_db)"; [ -n "$DB_BEFORE" ] && ok "klinikdata före: $DB_BEFORE" || fail_pre "kunde inte läsa klinikdata"
TC_BEFORE="$(title_col)"; [ "$TC_BEFORE" = "COL:0:COL" ] && ok "kolumnen title finns inte sedan förut (skapas)" || fail_pre "kolumnen title: $TC_BEFORE"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/klinik-titel-personal-$TS"
rollback() {
  local b="$1" f cmd=""
  echo "== ÅTERSTÄLLER från $b"
  mk "cp -p $b/portal-index.html $PORTAL/index.html" && echo "  återställt: portalens index.html" || echo "  ÅTERSTÄLLNINGEN AV index.html MISSLYCKADES – backup: $b"
  mk "cp -p $b/klinik-index.html $KLINIK/index.html" && echo "  återställt: klinikportalens index.html" || echo "  ÅTERSTÄLLNINGEN AV KLINIKSIDAN MISSLYCKADES – backup: $b"
  for f in $CHANGED; do cmd="$cmd cp -p $b/m-$(key $f) $MPLUG/$f &&"; done
  # Kolumnen title i databasen lämnas (tom, oanvänd av den gamla koden).
  local mv=""
  mk "$cmd true $mv" && echo "  återställt: pluginfilerna" || echo "  ÅTERSTÄLLNINGEN AV PLUGINET MISSLYCKADES – backup: $b"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) partner=$(guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
CP=""; for f in $CHANGED; do CP="$CP && cp -p $MPLUG/$f $BK/m-$(key $f)"; done
mk "mkdir -p $BK && cp -p $PORTAL/index.html $BK/portal-index.html && cp -p $KLINIK/index.html $BK/klinik-index.html $CP && ls $BK | wc -l" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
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
RS="$(routes_state)"; echo "$RS" | sed 's/^/  /'
[ "$RS" = "$(printf 'clinic_me=401\nclinic_patients=401\nstaff_clinics=401')" ] && ok "klinikrutterna finns och kräver inloggning" || die "klinikrutterna svarar inte som väntat (401 överallt)"
# Första sidladdningen efter filbytet kör dbDelta (init). Ge den en chans och prova kolumnen.
curl -s -o /dev/null -m 20 $SITE/ ; TC=""; for i in 1 2 3 4; do TC="$(title_col)"; [ "$TC" = "COL:1:COL" ] && break; curl -s -o /dev/null -m 20 $SITE/wp-json/mbp/v1/clinic/me; sleep 4; done
[ "$TC" = "COL:1:COL" ] && ok "kolumnen title finns på mbp_clinic_users" || die "kolumnen title saknas efter driftsättningen ($TC)"
DB=""; for i in 1 2 3; do DB="$(db_state)"; [ -n "$DB" ] && break; sleep 5; done; echo "  databas: $DB"
[ "$DB" = "$DB_BEFORE" ] && ok "klinikdata oförändrad (kliniker, användare, kit)" || die "klinikdata ändrades: före $DB_BEFORE, efter $DB"
TR="$(http_post_code $API/clinic-users/1/title)"; [ "$TR" = "401" ] && ok "titelrutten finns och kräver inloggning" || die "titelrutten svarar $TR (väntade 401)"
SC="$(http $API/clinic/staff-clinics)"; SL="$(http_post_code $API/clinic/staff-login)"
[ "$SC" = "401" ] && [ "$SL" = "401" ] && ok "personalrutterna finns och kräver personalinloggning (401 utan session)" || die "personalrutterna svarar $SC/$SL (väntade 401/401)"

echo "== Frontend (assets additivt, sidorna sist)"
for f in portal-frontend/dist/assets/* portal-frontend/dist-klinik/assets/*; do
  b="$(basename "$f")"
  if [ "$(mk "ls $PORTAL/assets/$b 2>/dev/null | wc -l" | tr -d ' ')" = "0" ]; then mup "$f" "$PORTAL/assets/$b" || die "uppladdning $b"; echo "  uppladdad: assets/$b"; fi
done
for f in $JS $CSS $KJS $KCSS; do c="$(http $SITE/portal/$f)"; [ "$c" = "200" ] || die "$f svarar $c"; done; ok "bundlarna svarar 200"
mup "portal-frontend/dist/index.html" "$PORTAL/index.html" || die "uppladdning index.html"
curl -s -m 20 "$SITE/portal/" | grep -q "$JS" && ok "personalportalen pekar på den nya bundlen" || die "personalportalen pekar inte på $JS"
mup "portal-frontend/dist-klinik/klinik.html" "$KLINIK/index.html" || die "uppladdning klinikportalens sida"
KC="$(curl -s -m 20 -o /tmp/mbp_klinik_page_$$.html -w '%{http_code}' $SITE/klinik/)"
[ "$KC" = "200" ] && grep -q "$KJS" /tmp/mbp_klinik_page_$$.html && ok "$SITE/klinik/ svarar 200 och pekar på $KJS" || { rm -f /tmp/mbp_klinik_page_$$.html; die "klinikportalens sida svarar $KC eller pekar fel"; }
rm -f /tmp/mbp_klinik_page_$$.html
echo "== Slutkontroll"; check_same "slutkontroll"; ok "sajt, portal och niptonline oförändrade"
[ "$(routes_state)" = "$(printf 'clinic_me=401\nclinic_patients=401\nstaff_clinics=401')" ] && ok "klinikrutterna fortfarande på plats" || die "klinikrutterna svarar inte som väntat efter frontend"
junk="$(mk "find $MPLUG $PORTAL $KLINIK -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-klinik-titel-personal.sh rollback $BK)"
echo "Nästa: sätt titel på befintliga klinikanvändare i Inställningar > Kliniker (knappen Ändra titel)."

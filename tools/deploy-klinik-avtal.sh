#!/bin/bash
# Driftsättning: AVTAL med samarbetande kliniker (Galenius Health AB <-> kliniken), signerade elektroniskt.
#  - Personalportalen, Inställningar > Avtal (bara ägare): skriv avtalsmall, skicka avtal till en klinik (ägarens klick på "Skicka avtal" är ägarens
#    signatur för Galenius Health AB, texten fryses), påminn, återkalla, se signaturer.
#  - Klinikportalen, menyvalet Avtal: den utsedda personen läser avtalet och signerar med en SMS-kod (46elks, samma sätt som inloggningen). Båda
#    parter får en signerad kopia på mejl.
#  - MBP-plugin mbp-portal-api: NYA filer includes/clinic-agreements.php och includes/rest/clinic-agreements.php, ändrad mbp-portal-api.php (laddar dem).
#    Ny databastabell mbp_clinic_agreements (skapas automatiskt vid första sidladdningen, tom, inget annat ändras). En enda engångsinställning:
#    option mbp_agr_counterparties (Strömstad-klinikens bolagsuppgifter, förifyllda i avtalsformuläret) sätts bara om den saknas.
#  - Samma bygge innehåller klinikportalens anpassning till fönsterhöjd (redan live) och Översiktens kort (redan live): bara avtalen är nytt.
# Assets additivt, sidorna sist. Inga ordrar ändras. Inga SMS skickas av driftsättningen.
#
#   tools/deploy-klinik-avtal.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
MPLUG="public_html/wp-content/plugins/mbp-portal-api"; LM="wordpress-plugin/mbp-portal-api"; PORTAL="public_html/portal"; KLINIK="public_html/klinik"
# Ordningen spelar roll: de nya filerna först, sedan mbp-portal-api.php som hämtar in dem.
NEW="includes/clinic-agreements.php includes/rest/clinic-agreements.php"
CHANGED="mbp-portal-api.php"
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
    $d = mbp_portal_format_order( $o ); unset( $d["clinicId"], $d["clinicSampledAt"], $d["clinicBookedAt"], $d["clinicBookedBy"] );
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
  echo "clinic_me=$(http $API/clinic/me)"; echo "clinic_patients=$(http $API/clinic/patients)"; echo "staff_clinics=$(http $API/clinics)"; echo "order_booking=$(http_post_code $API/orders/1/clinic-booking)"
  echo "agreements=$(http $API/agreements)"; echo "clinic_agreements=$(http $API/clinic/agreements)"; echo "agreement_send=$(http_post_code $API/agreements/send)"
}
# Tabeller och klinikpost, direkt från databasen (läser bara).
db_state() {
  mk "cd public_html && wp eval 'global \$wpdb; \$p=\$wpdb->prefix; echo \"CL:\".\$wpdb->get_var(\"SELECT COUNT(*) FROM {\$p}mbp_clinics\").\":\".\$wpdb->get_var(\"SELECT COUNT(*) FROM {\$p}mbp_clinic_users\").\":\".\$wpdb->get_var(\"SELECT COUNT(*) FROM {\$p}mbp_clinic_kits\").\":\".\$wpdb->get_var(\"SELECT name FROM {\$p}mbp_clinics ORDER BY id LIMIT 1\").\":CL\";' 2>/dev/null | grep -o 'CL:.*:CL'" 2>/dev/null | head -1
}

# Avtalstabellen (skapas av pluginet vid första sidladdningen) och antal avtal i den. Före deployen finns den inte: "NO".
agr_state() {
  local php b64
  php='<?php
global $wpdb; $t = $wpdb->prefix . "mbp_clinic_agreements";
$e = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $t ) );
echo "AG:" . ( $e ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM `$t`" ) : "NO" ) . ":AG";'
  b64="$(printf '%s' "$php" | base64 | tr -d '\n')"
  mk "f=/tmp/mbp_agr_\$\$.php; echo $b64 | base64 -d > \$f && cd public_html && wp eval-file \$f 2>/dev/null | grep -o 'AG:.*:AG'; rm -f \$f" 2>/dev/null | head -1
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
grep -q "Avtal med samarbetande kliniker" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "Skicka avtal" "portal-frontend/dist/$JS" 2>/dev/null && ok "personalportalens bundle innehåller Avtal" || fail_pre "personalportalens bundle är byggd före ändringen"
grep -q "Räknar ihop" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "Skapa reservetiketter" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "Hjälp med tidbokning (norsk patient)" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen innehåller också det som redan är live" || fail_pre "bundlen saknar tidigare live-ändringar – bygg om från aktuell main"
grep -q "Signera avtalet" "portal-frontend/dist-klinik/$KJS" 2>/dev/null && grep -q "Skicka SMS-kod till min mobil" "portal-frontend/dist-klinik/$KJS" 2>/dev/null && ok "klinikbundlen innehåller Avtal och signeringen" || fail_pre "klinikbundlen är byggd före ändringen"
grep -q "Boka en patient den här dagen" "portal-frontend/dist-klinik/$KJS" 2>/dev/null && grep -q "Gå in direkt som personal" "portal-frontend/dist-klinik/$KJS" 2>/dev/null && grep -q "100vh - 270px" "portal-frontend/dist-klinik/$KCSS" 2>/dev/null && ok "klinikbundlen innehåller också det som redan är live (tidbok, personalinloggning, fönsterhöjd)" || fail_pre "klinikbundlen saknar tidigare live-ändringar – bygg om från aktuell main"
LIVE_REF="$(curl -s -m 20 "$SITE/portal/" | grep -o 'assets/index-[A-Za-z0-9_-]*\.js' | head -1)"
[ "$LIVE_REF" = "assets/index-D2sZ3FeM.js" ] && ok "personalportalen på live pekar på bundlen som baslinjen byggdes mot ($LIVE_REF)" || fail_pre "personalportalen på live pekar på $LIVE_REF, väntade assets/index-D2sZ3FeM.js – jämför och bygg om"
LIVE_K="$(curl -s -m 20 "$SITE/klinik/" | grep -o 'assets/klinik-[A-Za-z0-9_-]*\.js' | head -1)"
[ "$LIVE_K" = "assets/klinik-SzGN0lcw.js" ] && ok "klinikportalen på live pekar på bundlen som baslinjen byggdes mot ($LIVE_K)" || fail_pre "klinikportalen på live pekar på $LIVE_K, väntade assets/klinik-SzGN0lcw.js – jämför och bygg om"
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
AG_BEFORE=""; for i in 1 2 3; do AG_BEFORE="$(agr_state)"; [ -n "$AG_BEFORE" ] && break; sleep 5; done
[ "$AG_BEFORE" = "AG:NO:AG" ] && ok "avtalstabellen finns inte än (som väntat)" || fail_pre "avtalstabellen: '$AG_BEFORE' (väntade AG:NO:AG – har avtal redan driftsatts?)"
for f in $NEW; do [ "$(mk "[ -e $MPLUG/$f ] && echo finns || echo saknas")" = "saknas" ] || fail_pre "$f finns redan på servern"; done
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/klinik-avtal-$TS"
rollback() {
  local b="$1" f cmd=""
  echo "== ÅTERSTÄLLER från $b"
  mk "cp -p $b/portal-index.html $PORTAL/index.html" && echo "  återställt: portalens index.html" || echo "  ÅTERSTÄLLNINGEN AV index.html MISSLYCKADES – backup: $b"
  mk "cp -p $b/klinik-index.html $KLINIK/index.html" && echo "  återställt: klinikportalens index.html" || echo "  ÅTERSTÄLLNINGEN AV KLINIKSIDAN MISSLYCKADES – backup: $b"
  for f in $CHANGED; do cmd="$cmd cp -p $b/m-$(key $f) $MPLUG/$f &&"; done
  local mv=""; for f in $NEW; do mv="$mv rm -f $MPLUG/$f $MPLUG/$f.ny;"; done
  mk "$cmd true; $mv true" && echo "  återställt: pluginfilerna" || echo "  ÅTERSTÄLLNINGEN AV PLUGINET MISSLYCKADES – backup: $b"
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
[ "$RS" = "$(printf 'clinic_me=401\nclinic_patients=401\nstaff_clinics=401\norder_booking=401\nagreements=401\nclinic_agreements=401\nagreement_send=401')" ] && ok "klinikrutterna finns och kräver inloggning" || die "klinikrutterna svarar inte som väntat (401 överallt)"
DB=""; for i in 1 2 3; do DB="$(db_state)"; [ -n "$DB" ] && break; sleep 5; done; echo "  databas: $DB"
[ "$DB" = "$DB_BEFORE" ] && ok "klinikdata oförändrad (kliniker, användare, kit)" || die "klinikdata ändrades: före $DB_BEFORE, efter $DB"
AGS=""; for i in 1 2 3; do AGS="$(agr_state)"; [ -n "$AGS" ] && break; sleep 5; done
[ "$AGS" = "AG:0:AG" ] && ok "avtalstabellen är skapad och tom" || die "avtalstabellen: '$AGS' (väntade AG:0:AG)"
# Engångsinställning: Strömstad-klinikens bolagsuppgifter (förifyllda i formuläret). Sätts bara om inställningen saknas.
SEED='<?php
if ( get_option( "mbp_agr_counterparties" ) ) { echo "SEED:finns:SEED"; return; }
$cid = function_exists( "mbp_no_stromstad_clinic_id" ) ? mbp_no_stromstad_clinic_id() : 0;
if ( $cid <= 0 ) { echo "SEED:ingen-klinik:SEED"; return; }
update_option( "mbp_agr_counterparties", wp_json_encode( [ (string) $cid => [ "name" => "Hälso och skönhetsrådet väst AB", "org" => "559270-4380", "address" => "Östra Klevegatan 7, 45230 Strömstad" ] ], JSON_UNESCAPED_UNICODE ), false );
echo "SEED:satt:SEED";'
SB="$(printf '%s' "$SEED" | base64 | tr -d '\n')"
SR=""; for i in 1 2 3; do SR="$(mk "f=/tmp/mbp_seed_\$\$.php; echo $SB | base64 -d > \$f && cd public_html && wp eval-file \$f 2>/dev/null | grep -o 'SEED:.*:SEED'; rm -f \$f" 2>/dev/null | head -1)"; [ -n "$SR" ] && break; sleep 5; done
case "$SR" in SEED:satt:SEED|SEED:finns:SEED) ok "klinikens bolagsuppgifter förifyllda ($SR)";; *) die "engångsinställningen misslyckades: '$SR'";; esac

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
[ "$(routes_state)" = "$(printf 'clinic_me=401\nclinic_patients=401\nstaff_clinics=401\norder_booking=401\nagreements=401\nclinic_agreements=401\nagreement_send=401')" ] && ok "klinikrutterna fortfarande på plats" || die "klinikrutterna svarar inte som väntat efter frontend"
junk="$(mk "find $MPLUG $PORTAL $KLINIK -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-klinik-avtal.sh rollback $BK)"
echo "Nästa: Inställningar > Avtal: fyll i det som står i [hakparentes], spara mallen och skicka avtalet till Ann-Cathrine."

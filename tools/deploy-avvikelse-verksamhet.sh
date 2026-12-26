#!/bin/bash
# Driftsättning: AVVIKELSER PER VERKSAMHET + KLINIKERS BEHÖRIGHET.
#  - Personalportalen, Inställningar > Avvikelser: man väljer verksamhet (Mina Blodprover, niptonline.se, niptonline.no, Provitalia) och
#    ev. order i den verksamheten när man rapporterar. Listan får kolumn och filter för verksamhet och visar om rapporten kom från en klinik.
#  - Klinikportalen: nytt menyval Avvikelser. Kliniken kan bara rapportera för de verksamheter samarbetet gäller (Inställningar > Kliniker,
#    "Samarbetet gäller") och bara med sina egna patienter. Servern kontrollerar båda, listan i appen är bara bekvämlighet.
#  - MBP-plugin mbp-portal-api: NY fil includes/deviation-scope.php; ändrade mbp-portal-api.php, includes/db.php, includes/clinic.php,
#    includes/rest/clinic.php, includes/rest/deviations.php.
#  - DATABAS (engångsmigrering vid första sidladdningen, ingen rad raderas eller skrivs om):
#      wp_mbp_deviation_reports: tre nya kolumner reporter_type, clinic_id, business (+ index). Äldre rapporter får business '' (visas som
#        "Ej angiven", eller härleds från ordern) och reporter_type 'staff'.
#      wp_mbp_clinics: ny kolumn services. Befintliga kliniker (Strömstad) får EN gång services = niptonline_se,niptonline_no.
#    Vid rollback lämnas kolumnerna kvar (de har standardvärden och stör inte den gamla koden).
# Assets additivt, sidorna sist. Inga ordrar ändras. Inga SMS skickas.
#
#   tools/deploy-avvikelse-verksamhet.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
MPLUG="public_html/wp-content/plugins/mbp-portal-api"; LM="wordpress-plugin/mbp-portal-api"; PORTAL="public_html/portal"; KLINIK="public_html/klinik"
NEW="includes/deviation-scope.php"
CHANGED="includes/db.php includes/clinic.php includes/rest/clinic.php includes/rest/deviations.php mbp-portal-api.php"
# Ordningen spelar roll: den nya filen först, sedan mbp-portal-api.php som hämtar in den.
MFILES="$NEW $CHANGED"
SITE="https://minablodprover.se"; API="$SITE/wp-json/mbp/v1"
BASE_PORTAL_JS="assets/index-DHV_B5jA.js"; BASE_KLINIK_JS="assets/klinik-D6TYlPn-.js"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
mup() { scp -q -i "$MKEY" -o BatchMode=yes "$1" "$MH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
http_post_code() { curl -s -o /dev/null -m 20 -w "%{http_code}" -X POST -H "Content-Type: application/json" -d "{}" "$1"; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }
key() { echo "$1" | tr '/' '_'; }

guard() { local r i; for i in 1 2 3 4; do r="$(mbp_partner_guard)"; [ "$r" = "FEL(inget svar från servern)" ] || break; sleep 20; done; echo "$r"; }
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "klinik=$(http $SITE/klinik/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "nipt_home=$(http https://niptonline.se/)"
  echo "partner_guard=$(guard)"
}

# Kontrollsummor av det portalen får för befintliga ordrar (läser bara).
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
  mk "f=/tmp/mbp_avv_\$\$.php; echo $b64 | base64 -d > \$f && cd public_html && wp eval-file \$f 2>/dev/null | grep -o 'CHK:.*:CHK'; rm -f \$f" 2>/dev/null | head -1
}
data_sum_retry() { local v i; for i in 1 2 3; do v="$(data_sum)"; [ -n "$v" ] && { echo "$v"; return; }; sleep 5; done; }

# Avvikelser och kliniker direkt från databasen (läser bara): antal rapporter, en kontrollsumma av de gamla kolumnerna (ska aldrig ändras),
# kolumnerna som migreringen lägger till, och klinikernas verksamheter. Format: DV:<antal>:<md5>:<nya kolumner>:<id=services|...>:DV
dv_state() {
  local php b64
  php='<?php
global $wpdb; $p = $wpdb->prefix; $t = $p . "mbp_deviation_reports";
$e = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $t ) );
if ( ! $e ) { echo "DV:NOTABLE:DV"; return; }
$cols = $wpdb->get_col( "SHOW COLUMNS FROM `$t`", 0 );
$new = []; foreach ( [ "reporter_type", "clinic_id", "business" ] as $c ) if ( in_array( $c, $cols, true ) ) $new[] = $c;
$rows = $wpdb->get_results( "SELECT id, reporter_user_id, order_id, event_date, report_enc, severity, lex_maria, assessment_enc, status, assessed_by, assessed_at, created_at FROM `$t` ORDER BY id", ARRAY_A );
$cc = $wpdb->get_col( "SHOW COLUMNS FROM `{$p}mbp_clinics`", 0 );
$svc = in_array( "services", $cc, true ) ? implode( "|", array_map( fn( $c ) => $c["id"] . "=" . $c["services"], $wpdb->get_results( "SELECT id, services FROM {$p}mbp_clinics ORDER BY id", ARRAY_A ) ) ) : "NOCOL";
echo "DV:" . count( $rows ) . ":" . md5( serialize( $rows ) ) . ":" . implode( ",", $new ) . ":" . $svc . ":DV";'
  b64="$(printf '%s' "$php" | base64 | tr -d '\n')"
  mk "f=/tmp/mbp_dv_\$\$.php; echo $b64 | base64 -d > \$f && cd public_html && wp eval-file \$f 2>/dev/null | grep -o 'DV:.*:DV'; rm -f \$f" 2>/dev/null | head -1
}
dv_state_retry() { local v i; for i in 1 2 3; do v="$(dv_state)"; [ -n "$v" ] && { echo "$v"; return; }; sleep 5; done; }

# Klinik- och personalrutterna ska finnas och kräva inloggning (401). 404 betyder att pluginet inte laddat dem. Inget anrop mot /partner/*.
routes_state() {
  echo "clinic_me=$(http $API/clinic/me)"; echo "clinic_patients=$(http $API/clinic/patients)"; echo "clinics=$(http $API/clinics)"; echo "clinic_agreements=$(http $API/clinic/agreements)"
  echo "clinic_dev_options=$(http $API/clinic/deviations/options)"; echo "clinic_dev_orders=$(http $API/clinic/deviations/orders)"; echo "clinic_dev_submit=$(http_post_code $API/clinic/deviations)"
  echo "dev_list=$(http $API/deviations)"; echo "dev_submit=$(http_post_code $API/deviations)"
}
ROUTES_WANT="$(printf 'clinic_me=401\nclinic_patients=401\nclinics=401\nclinic_agreements=401\nclinic_dev_options=401\nclinic_dev_orders=401\nclinic_dev_submit=401\ndev_list=401\ndev_submit=401')"

echo "== Förkontroller"
for f in $MFILES; do [ -f "$LM/$f" ] || fail_pre "saknas lokalt: $f"; done
DIFF="$(git diff --name-only main -- "$LM" | sed "s|^$LM/||" | sort | tr '\n' ' ')"
LIST="$(printf '%s\n' $MFILES | sort | tr '\n' ' ')"
if [ -z "$DIFF" ] || [ "$DIFF" = "$LIST" ]; then ok "fillistan stämmer med vad grenen ändrat"; else fail_pre "fillistan skiljer från grenen: $DIFF (väntade $LIST)"; fi
JS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' portal-frontend/dist/index.html | head -1)"
CSS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.css' portal-frontend/dist/index.html | head -1)"
KJS="$(grep -o 'assets/klinik-[A-Za-z0-9_-]*\.js' portal-frontend/dist-klinik/klinik.html | head -1)"
KCSS="$(grep -o 'assets/klinik-[A-Za-z0-9_-]*\.css' portal-frontend/dist-klinik/klinik.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle (kör npm run build)"
[ -n "$CSS" ] && [ -f "portal-frontend/dist/$CSS" ] && ok "css $CSS finns" || fail_pre "dist saknar css"
[ -n "$KJS" ] && [ -f "portal-frontend/dist-klinik/$KJS" ] && ok "klinikbundle $KJS finns" || fail_pre "dist-klinik saknar bundle (kör npm run build:klinik)"
[ -n "$KCSS" ] && [ -f "portal-frontend/dist-klinik/$KCSS" ] && ok "klinik-css $KCSS finns" || fail_pre "dist-klinik saknar css"
grep -q "Vilken verksamhet gäller avvikelsen" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "Alla verksamheter" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "Samarbetet gäller" "portal-frontend/dist/$JS" 2>/dev/null && ok "personalportalens bundle innehåller verksamhetsvalet" || fail_pre "personalportalens bundle är byggd före ändringen"
grep -q "Vilken verksamhet gäller avvikelsen" "portal-frontend/dist-klinik/$KJS" 2>/dev/null && grep -q "Rapportera en till" "portal-frontend/dist-klinik/$KJS" 2>/dev/null && ok "klinikbundlen innehåller Avvikelser" || fail_pre "klinikbundlen är byggd före ändringen"
grep -q "Signera avtalet" "portal-frontend/dist-klinik/$KJS" 2>/dev/null && grep -q "Boka en patient den här dagen" "portal-frontend/dist-klinik/$KJS" 2>/dev/null && ok "klinikbundlen innehåller också det som redan är live (avtal, tidbok)" || fail_pre "klinikbundlen saknar tidigare live-ändringar – bygg om från aktuell main"
grep -q "Hjälp med tidbokning (norsk patient)" "portal-frontend/dist/$JS" 2>/dev/null && ok "personalportalens bundle innehåller också det som redan är live" || fail_pre "personalportalens bundle saknar tidigare live-ändringar – bygg om från aktuell main"
LIVE_REF="$(curl -s -m 20 "$SITE/portal/" | grep -o 'assets/index-[A-Za-z0-9_-]*\.js' | head -1)"
[ "$LIVE_REF" = "$BASE_PORTAL_JS" ] && ok "personalportalen på live pekar på bundlen som baslinjen byggdes mot ($LIVE_REF)" || fail_pre "personalportalen på live pekar på $LIVE_REF, väntade $BASE_PORTAL_JS – jämför och bygg om"
LIVE_K="$(curl -s -m 20 "$SITE/klinik/" | grep -o 'assets/klinik-[A-Za-z0-9_-]*\.js' | head -1)"
[ "$LIVE_K" = "$BASE_KLINIK_JS" ] && ok "klinikportalen på live pekar på bundlen som baslinjen byggdes mot ($LIVE_K)" || fail_pre "klinikportalen på live pekar på $LIVE_K, väntade $BASE_KLINIK_JS – jämför och bygg om"
grep -q "https://minablodprover.se" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "https://minablodprover.se" "portal-frontend/dist-klinik/$KJS" 2>/dev/null && ok "API-adressen är inbyggd i båda" || fail_pre "API-adressen saknas i en bundle"
R=0; for i in 1 2 3; do tools/run-php-tests.sh >/tmp/mbp_avv_tests_$$.log 2>&1 && { R=1; break; }; sleep 4; done
[ "$R" = 1 ] && ok "PHP-testerna är gröna" || { fail_pre "PHP-testerna är inte gröna (tre försök)"; tail -15 /tmp/mbp_avv_tests_$$.log; }
rm -f /tmp/mbp_avv_tests_$$.log
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "klinik=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
DATA_BEFORE="$(data_sum_retry)"; DATA_AGAIN="$(data_sum_retry)"
[ -n "$DATA_BEFORE" ] && [ "$DATA_BEFORE" = "$DATA_AGAIN" ] && ok "kontrollsummor för befintliga ordrar: $DATA_BEFORE" || fail_pre "kontrollsummorna går inte att läsa stabilt: '$DATA_BEFORE' / '$DATA_AGAIN'"
DV_BEFORE="$(dv_state_retry)"
case "$DV_BEFORE" in
  DV:NOTABLE:DV) fail_pre "avvikelsetabellen finns inte på live ($DV_BEFORE)";;
  "") fail_pre "kunde inte läsa avvikelsedata";;
  DV:*::NOCOL:DV) ok "avvikelser före: $DV_BEFORE (inga nya kolumner än, som väntat)";;
  *) fail_pre "avvikelse-/klinikdata ser redan migrerad ut: $DV_BEFORE (har detta redan driftsatts?)";;
esac
KEXIST="$(mk "[ -f $KLINIK/index.html ] && echo finns || echo saknas")"
[ "$KEXIST" = "finns" ] && ok "klinikportalens sida finns (byts)" || fail_pre "public_html/klinik/index.html saknas"
for f in $NEW; do [ "$(mk "[ -e $MPLUG/$f ] && echo finns || echo saknas")" = "saknas" ] || fail_pre "$f finns redan på servern"; done
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/avvikelse-verksamhet-$TS"
rollback() {
  local b="$1" f cmd=""
  echo "== ÅTERSTÄLLER från $b"
  mk "cp -p $b/portal-index.html $PORTAL/index.html" && echo "  återställt: portalens index.html" || echo "  ÅTERSTÄLLNINGEN AV index.html MISSLYCKADES – backup: $b"
  mk "cp -p $b/klinik-index.html $KLINIK/index.html" && echo "  återställt: klinikportalens index.html" || echo "  ÅTERSTÄLLNINGEN AV KLINIKSIDAN MISSLYCKADES – backup: $b"
  for f in $CHANGED; do cmd="$cmd cp -p $b/m-$(key $f) $MPLUG/$f &&"; done
  local mv=""; for f in $NEW; do mv="$mv rm -f $MPLUG/$f $MPLUG/$f.ny;"; done
  mk "$cmd true; $mv true" && echo "  återställt: pluginfilerna" || echo "  ÅTERSTÄLLNINGEN AV PLUGINET MISSLYCKADES – backup: $b"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) klinik=$(http $SITE/klinik/) packages=$(http $API/niptonline/packages) partner=$(guard)"
  echo "  OBS: de nya databaskolumnerna lämnas kvar (har standardvärden, stör inte den gamla koden)."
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
[ "$RS" = "$ROUTES_WANT" ] && ok "klinik- och avvikelserutterna finns och kräver inloggning" || die "rutterna svarar inte som väntat (401 överallt)"
# Migreringen körs av första sidladdningen (snap ovan har redan gjort flera). Gamla kolumner ska vara exakt oförändrade.
DV=""; for i in 1 2 3 4; do DV="$(dv_state)"; case "$DV" in *reporter_type,clinic_id,business*) break;; esac; curl -s -o /dev/null -m 20 "$SITE/"; sleep 4; done
echo "  efter: $DV"
OLD_N="$(echo "$DV_BEFORE" | cut -d: -f2)"; OLD_MD5="$(echo "$DV_BEFORE" | cut -d: -f3)"
[ "$(echo "$DV" | cut -d: -f2)" = "$OLD_N" ] && [ "$(echo "$DV" | cut -d: -f3)" = "$OLD_MD5" ] && ok "alla $OLD_N befintliga avvikelser är byte för byte oförändrade" || die "avvikelsedata ändrades: före $DV_BEFORE, efter $DV"
echo "$DV" | grep -q ":reporter_type,clinic_id,business:" && ok "de tre nya kolumnerna finns" || die "migreringen av avvikelsetabellen gick inte igenom: $DV"
SVC="$(echo "$DV" | cut -d: -f5)"
case "$SVC" in *"="|*"=|"*|NOCOL) die "klinikernas verksamheter blev inte som väntat: $SVC";; *) ok "klinikernas verksamheter satta: $SVC";; esac

echo "== Frontend (assets additivt, sidorna sist)"
for f in portal-frontend/dist/assets/* portal-frontend/dist-klinik/assets/*; do
  b="$(basename "$f")"
  if [ "$(mk "ls $PORTAL/assets/$b 2>/dev/null | wc -l" | tr -d ' ')" = "0" ]; then mup "$f" "$PORTAL/assets/$b" || die "uppladdning $b"; echo "  uppladdad: assets/$b"; fi
done
for f in $JS $CSS $KJS $KCSS; do c="$(http $SITE/portal/$f)"; [ "$c" = "200" ] || die "$f svarar $c"; done; ok "bundlarna svarar 200"
mup "portal-frontend/dist/index.html" "$PORTAL/index.html" || die "uppladdning index.html"
curl -s -m 20 "$SITE/portal/" | grep -q "$JS" && ok "personalportalen pekar på den nya bundlen" || die "personalportalen pekar inte på $JS"
mup "portal-frontend/dist-klinik/klinik.html" "$KLINIK/index.html" || die "uppladdning klinikportalens sida"
KC="$(curl -s -m 20 -o /tmp/mbp_avv_page_$$.html -w '%{http_code}' $SITE/klinik/)"
[ "$KC" = "200" ] && grep -q "$KJS" /tmp/mbp_avv_page_$$.html && ok "$SITE/klinik/ svarar 200 och pekar på $KJS" || { rm -f /tmp/mbp_avv_page_$$.html; die "klinikportalens sida svarar $KC eller pekar fel"; }
rm -f /tmp/mbp_avv_page_$$.html
echo "== Slutkontroll"; check_same "slutkontroll"; ok "sajt, portal och niptonline oförändrade"
[ "$(routes_state)" = "$ROUTES_WANT" ] && ok "rutterna fortfarande på plats" || die "rutterna svarar inte som väntat efter frontend"
junk="$(mk "find $MPLUG $PORTAL $KLINIK -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-avvikelse-verksamhet.sh rollback $BK)"
echo "Nästa: Inställningar > Kliniker > Samarbetet gäller: kontrollera att Strömstad har niptonline.se och niptonline.no, och bara de."

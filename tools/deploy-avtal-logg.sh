#!/bin/bash
# Driftsättning: full händelselogg för avtal med kliniker (öppnat, läst, signerat, SMS/mejl, påminnelser, fel, personal som tittat).
#  - Plugin mbp-portal-api: NY includes/clinic-agreement-log.php (tabell mbp_clinic_agreement_events, hashkedja, sammanfattning, återskapning av äldre avtal),
#    includes/clinic-agreements.php (tabellen skapas, kopior som mejlas loggas), includes/rest/clinic-agreements.php (alla steg loggar; två nya rutter:
#    POST /clinic/agreements/<id>/event för klinikens webbläsare och POST /agreements/<id>/view för personalen).
#  - Personalportalen: kolumnen "Kliniken har öppnat" och händelseloggen i Visa. Klinikportalen: rapporterar länk öppnad, text visad, läst till slutet, utskrift.
# Databasen: EN ny tabell skapas (additivt) och fylls en gång med återskapade rader för redan skickade avtal. Befintliga avtalsrader rörs inte (kontrollsumma före/efter).
# Inget skickas av driftsättningen. Assets additivt, sidorna sist. Återställning laddar tillbaka filerna; tabellen och raderna i den lämnas (inget raderas).
#
#   tools/deploy-avtal-logg.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
MPLUG="public_html/wp-content/plugins/mbp-portal-api"; LM="wordpress-plugin/mbp-portal-api"; PORTAL="public_html/portal"; KLINIK="public_html/klinik"
NEW="includes/clinic-agreement-log.php"
CHANGED="includes/clinic-agreements.php includes/rest/clinic-agreements.php"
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
  echo "agreement_view=$(http_post_code $API/agreements/1/view)"; echo "agreement_event=$(http_post_code $API/clinic/agreements/1/event)"
}
# Tabeller och klinikpost, direkt från databasen (läser bara).
db_state() {
  mk "cd public_html && wp eval 'global \$wpdb; \$p=\$wpdb->prefix; echo \"CL:\".\$wpdb->get_var(\"SELECT COUNT(*) FROM {\$p}mbp_clinics\").\":\".\$wpdb->get_var(\"SELECT COUNT(*) FROM {\$p}mbp_clinic_users\").\":\".\$wpdb->get_var(\"SELECT COUNT(*) FROM {\$p}mbp_clinic_kits\").\":\".\$wpdb->get_var(\"SELECT name FROM {\$p}mbp_clinics ORDER BY id LIMIT 1\").\":CL\";' 2>/dev/null | grep -o 'CL:.*:CL'" 2>/dev/null | head -1
}

# Avtalstabellen: antal avtal och kontrollsumma över det som är bevis (text, fingeravtryck, status, signatur). Ska vara oförändrad av deployen.
agr_state() {
  local php b64
  php='<?php
global $wpdb; $t = $wpdb->prefix . "mbp_clinic_agreements";
$e = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $t ) );
$rows = $e ? $wpdb->get_results( "SELECT id, clinic_id, signer_user_id, title, body, body_hash, status, sent_at, signed_at, signed_ip, withdrawn_at FROM `$t` ORDER BY id", ARRAY_A ) : [];
echo "AG:" . ( $e ? count( $rows ) . ":" . md5( serialize( $rows ) ) : "NO" ) . ":AG";'
  b64="$(printf '%s' "$php" | base64 | tr -d '\n')"
  mk "f=/tmp/mbp_agr_\$\$.php; echo $b64 | base64 -d > \$f && cd public_html && wp eval-file \$f 2>/dev/null | grep -o 'AG:.*:AG'; rm -f \$f" 2>/dev/null | head -1
}
# Händelsetabellen: finns den, har varje avtal rader, och är kedjan orörd för alla? Före deployen: "EV:NO:EV".
ev_state() {
  local php b64
  php='<?php
global $wpdb; $t = $wpdb->prefix . "mbp_clinic_agreement_events";
$e = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $t ) );
if ( ! $e ) { echo "EV:NO:EV"; return; }
$ids = $wpdb->get_col( "SELECT id FROM `" . $wpdb->prefix . "mbp_clinic_agreements`" );
$missing = 0; $bad = 0; $total = 0;
foreach ( $ids as $id ) { $r = mbp_agr_events_for( (int) $id ); $total += count( $r ); if ( ! $r ) $missing++; if ( ! mbp_agr_events_verify( $r )[0] ) $bad++; }
echo "EV:" . count( $ids ) . ":" . $missing . ":" . $bad . ":EV";'
  b64="$(printf '%s' "$php" | base64 | tr -d '\n')"
  mk "f=/tmp/mbp_agr_ev_\$\$.php; echo $b64 | base64 -d > \$f && cd public_html && wp eval-file \$f 2>/dev/null | grep -o 'EV:.*:EV'; rm -f \$f" 2>/dev/null | head -1
}
EXPECT="$(printf 'clinic_me=401\nclinic_patients=401\nstaff_clinics=401\norder_booking=401\nagreements=401\nclinic_agreements=401\nagreement_send=401\nagreement_view=401\nagreement_event=401')"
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
grep -q "Kliniken har öppnat" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "Händelselogg" "portal-frontend/dist/$JS" 2>/dev/null && ok "personalportalens bundle innehåller händelseloggen" || fail_pre "personalportalens bundle är byggd före ändringen"
grep -q "read_to_end" "portal-frontend/dist-klinik/$KJS" 2>/dev/null && grep -q "Signera avtalet" "portal-frontend/dist-klinik/$KJS" 2>/dev/null && ok "klinikbundlen rapporterar öppning/läsning och har Avtal" || fail_pre "klinikbundlen saknar förväntat innehåll"
LIVE_REF="$(curl -s -m 20 "$SITE/portal/" | grep -o 'assets/index-[A-Za-z0-9_-]*\.js' | head -1)"
[ "$LIVE_REF" = "assets/index-C0qxDmWN.js" ] && ok "personalportalen på live pekar på bundlen som baslinjen byggdes mot ($LIVE_REF)" || fail_pre "personalportalen på live pekar på $LIVE_REF, väntade assets/index-C0qxDmWN.js – jämför och bygg om"
LIVE_K="$(curl -s -m 20 "$SITE/klinik/" | grep -o 'assets/klinik-[A-Za-z0-9_-]*\.js' | head -1)"
[ "$LIVE_K" = "assets/klinik-Byuc8Krs.js" ] && ok "klinikportalen på live pekar på bundlen som baslinjen byggdes mot ($LIVE_K)" || fail_pre "klinikportalen på live pekar på $LIVE_K, väntade assets/klinik-Byuc8Krs.js – jämför och bygg om"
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
case "$AG_BEFORE" in AG:[0-9]*:*:AG) ok "avtalstabellen finns ($AG_BEFORE)";; *) fail_pre "avtalstabellen: '$AG_BEFORE' (väntade att den finns)";; esac
EV_BEFORE=""; for i in 1 2 3; do EV_BEFORE="$(ev_state)"; [ -n "$EV_BEFORE" ] && break; sleep 5; done
[ "$EV_BEFORE" = "EV:NO:EV" ] && ok "händelsetabellen finns inte än (skapas av deployen)" || fail_pre "händelsetabellen: '$EV_BEFORE' (väntade EV:NO:EV)"
for f in $NEW; do [ "$(mk "[ -e $MPLUG/$f ] && echo finns || echo saknas")" = "saknas" ] || fail_pre "$f finns redan på servern"; done
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/avtal-logg-$TS"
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
RS=""; for i in 1 2 3; do RS="$(routes_state)"; [ "$RS" = "$EXPECT" ] && break; echo "  (försök $i: rutterna svarade inte som väntat, väntar och provar igen)"; echo "$RS" | sed 's/^/    /'; sleep 8; done; echo "$RS" | sed 's/^/  /'
[ "$RS" = "$EXPECT" ] && ok "klinikrutterna finns och kräver inloggning" || die "klinikrutterna svarar inte som väntat (401 överallt)"
DB=""; for i in 1 2 3; do DB="$(db_state)"; [ -n "$DB" ] && break; sleep 5; done; echo "  databas: $DB"
[ "$DB" = "$DB_BEFORE" ] && ok "klinikdata oförändrad (kliniker, användare, kit)" || die "klinikdata ändrades: före $DB_BEFORE, efter $DB"
AGS=""; for i in 1 2 3; do AGS="$(agr_state)"; [ -n "$AGS" ] && break; sleep 5; done
[ "$AGS" = "$AG_BEFORE" ] && ok "avtalstabellen oförändrad, varje avtalsrad byte för byte ($AGS)" || die "avtalstabellen ändrades: '$AGS' (före: '$AG_BEFORE')"
NAG="$(echo "$AG_BEFORE" | cut -d: -f2)"
EVS=""; for i in 1 2 3 4; do EVS="$(ev_state)"; [ "$EVS" = "EV:$NAG:0:0:EV" ] && break; sleep 6; done
[ "$EVS" = "EV:$NAG:0:0:EV" ] && ok "händelsetabellen skapad: $NAG avtal, alla har rader, alla kedjor orörda ($EVS)" || die "händelsetabellen: '$EVS' (väntade EV:$NAG:0:0:EV)"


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
RS2=""; for i in 1 2 3; do RS2="$(routes_state)"; [ "$RS2" = "$EXPECT" ] && break; sleep 8; done
[ "$RS2" = "$EXPECT" ] && ok "klinikrutterna fortfarande på plats" || die "klinikrutterna svarar inte som väntat efter frontend"
junk="$(mk "find $MPLUG $PORTAL $KLINIK -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-avtal-logg.sh rollback $BK)"
echo "Nästa: Inställningar > Avtal > Visa på ett avtal visar händelseloggen. Lägg in i docs/live-state.md."

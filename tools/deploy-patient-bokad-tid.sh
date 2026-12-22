#!/bin/bash
# Driftsättning: kortet "Min bokade tid" på patientens egen sida (svenska och norska). Visas när personalen eller kliniken har angett en bokad tid
# och provtagningen inte är registrerad: tid, kliniknamn, adress, vårdgivare (klinikens aktiva användare med titel, t.ex. "Ann-Cathrine
# Erlandsson, leg. sjuksköterska") och knappen Vägbeskrivning (Google Maps-länk med bara klinikens adress; patientens adress skickas inte).
#  - MBP-plugin mbp-portal-api (minablodprover.se): includes/clinic.php (mbp_clinic_patient_booking) och includes/rest/nipt-process.php
#    (fältet "booking" i patientsidans statussvar, null när ingen tid finns).
#  - Plugin niptonline-checkout (niptonline.se): includes/nipt-process.php (kortet och dess CSS) och assets/nipt-nb.js (norska texter).
# Inget i databasen ändras. Patienter utan bokad tid ser exakt samma sida som förut (skalet jämförs utan script och stil).
#
#   tools/deploy-patient-bokad-tid.sh check | deploy | rollback <backupmapp-mbp> <backupmapp-niptonline>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
NKEY="$HOME/.ssh/niptonline_portal"; NH="niptonline.se@ssh.simply.com"
MPLUG="public_html/wp-content/plugins/mbp-portal-api"; LM="wordpress-plugin/mbp-portal-api"
NPLUG="public_html/wp-content/plugins/niptonline-checkout"; LN="wordpress-plugin/niptonline-checkout"
MFILES="includes/clinic.php includes/rest/nipt-process.php"
NNEW=""; NCHANGED="assets/nipt-nb.js includes/nipt-process.php"
SITE="https://minablodprover.se"; NIPT="https://niptonline.se"; API="$SITE/wp-json/mbp/v1"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
mup() { scp -q -i "$MKEY" -o BatchMode=yes "$1" "$MH:$2"; }
nk()  { ssh -i "$NKEY" -o BatchMode=yes -o ConnectTimeout=30 "$NH" "$@"; }
nup() { scp -q -i "$NKEY" -o BatchMode=yes "$1" "$NH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }
key() { echo "$1" | tr '/' '_'; }

guard() { local r i; for i in 1 2 3 4; do r="$(mbp_partner_guard)"; [ "$r" = "FEL(inget svar från servern)" ] || break; sleep 20; done; echo "$r"; }
WPCLI='$_SERVER["HTTP_HOST"]="niptonline.se"; $_SERVER["REQUEST_URI"]="/"; define("DISABLE_WP_CRON",true); require "wp-load.php"; if(!function_exists("w3tc_flush_url")) exit(3);'
flush() { nk "cd public_html && php -r '$WPCLI w3tc_flush_url(home_url(\"/nipt-process/\")); w3tc_flush_url(home_url(\"/no/nipt-process/\"));'" >/dev/null 2>&1; }
# Patientsidans HTML utan script-delen (skal + CSS): ska vara identisk före och efter. W3 Total Cache lägger en tidsstämpelrad ("Served from") sist: den tas bort. Tomt svar = misslyckad läsning.
page_shell() { local h; h="$(curl -s -m 25 "$NIPT/nipt-process/?token=ogiltig")"; [ -n "$h" ] && echo "$h" | grep -q "mbp-nipt-page" && echo "$h" | sed '/<script>/,/<\/script>/d' | sed '/<style>/,/<\/style>/d' | grep -v 'Served from:' | md5s; }
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "nipt_home=$(http $NIPT/)"
  echo "nipt_page=$(http "$NIPT/nipt-process/?token=ogiltig")"
  echo "nipt_chain=$(curl -s -m 20 -w ' %{http_code}' "$NIPT/wp-json/niptco/v1/nipt/nipt-process/status?token=ogiltig" | grep -o 'mbp_nipt_invalid_link\| [0-9]*$' | tr -d '\n')"
  echo "partner_guard=$(guard)"
}

# Kör ett PHP-skript på servern via wp eval-file och plockar ut raden mellan markörerna. Tomt svar = misslyckad läsning.
wp_marker() { # $1 = markör, $2 = php (utan <?php)
  local b64; b64="$(printf '<?php\n%s' "$2" | base64 | tr -d '\n')"
  mk "f=/tmp/mbp_efterkop_\$\$.php; echo $b64 | base64 -d > \$f && cd public_html && wp eval-file \$f 2>/dev/null | grep -o '$1:.*:$1'; rm -f \$f" 2>/dev/null | head -1
}
retry() { local v i; for i in 1 2 3; do v="$("$@")"; [ -n "$v" ] && { echo "$v"; return; }; sleep 5; done; }

CUT="$(date +%s)"; DAY="$(date -v-1d +%Y-%m-%d 2>/dev/null || date -d yesterday +%Y-%m-%d)"
data_sum() {
  local php
  php='$orders = wc_get_orders( [ "type" => "shop_order", "limit" => 400, "orderby" => "date", "order" => "DESC", "date_created" => "<CUTOFF" ] );
$rows = [];
foreach ( $orders as $o ) {
    if ( count( $rows ) >= 60 || ! $o->get_meta( "_mbp_package_snapshot" ) ) continue;
    $rows[] = [ mbp_portal_order_label( $o ), mbp_portal_format_order( $o ) ];
}
$fin = mbp_fin_collect_orders( "2026-01-01", "UNTIL" );
echo "CHK:" . count( $rows ) . ":" . md5( serialize( $rows ) ) . ":" . count( $fin ) . ":" . md5( serialize( $fin ) ) . ":CHK";'
  php="${php/CUTOFF/$CUT}"; php="${php/UNTIL/$DAY}"
  wp_marker CHK "$php"
}

echo "== Förkontroller"
for f in $MFILES; do [ -f "$LM/$f" ] || fail_pre "saknas lokalt: $f"; done
for f in $NNEW $NCHANGED; do [ -f "$LN/$f" ] || fail_pre "saknas lokalt: $f"; done
DIFF="$(git diff --name-only main -- "$LM" "$LN" | sort | tr '\n' ' ')"
LIST="$( { for f in $MFILES; do echo "$LM/$f"; done; for f in $NNEW $NCHANGED; do echo "$LN/$f"; done; } | sort | tr '\n' ' ')"
if [ -z "$DIFF" ] || [ "$DIFF" = "$LIST" ]; then ok "fillistan stämmer med vad grenen ändrat"; else fail_pre "fillistan skiljer från grenen: $DIFF"; fi
node tests/nb/test_nipt_nb.js >/tmp/mbp_nb_test_$$.log 2>&1 && ok "översättarens test är grönt ($(tail -1 /tmp/mbp_nb_test_$$.log))" || { fail_pre "översättarens test är inte grönt"; tail -8 /tmp/mbp_nb_test_$$.log; }
rm -f /tmp/mbp_nb_test_$$.log
grep -q "'booking'" "$LM/includes/rest/nipt-process.php" && grep -q "'market'" "$LM/includes/rest/nipt-process.php" && ok "statussvaret har booking (och market)" || fail_pre "booking saknas i statussvaret"
grep -q "renderBookingCard" "$LN/includes/nipt-process.php" && grep -q "Min bestilte time" "$LN/assets/nipt-nb.js" && ok "patientsidan har kortet och nipt-nb.js de norska texterna" || fail_pre "kortet eller de norska texterna saknas"
grep -q "NB_HOST" "$LN/includes/nipt-process.php" && grep -q "NIPTCO_URL . 'assets/nipt-nb.js" "$LN/includes/nipt-process.php" && ok "patientsidan laddar nipt-nb.js bara via NB-grenen" || fail_pre "patientsidans krok saknas"
R=0; for i in 1 2 3; do tools/run-php-tests.sh >/tmp/mbp_patientsida_tests_$$.log 2>&1 && { R=1; break; }; sleep 4; done
[ "$R" = 1 ] && ok "PHP-testerna är gröna" || { fail_pre "PHP-testerna är inte gröna (tre försök)"; tail -15 /tmp/mbp_patientsida_tests_$$.log; }
rm -f /tmp/mbp_patientsida_tests_$$.log
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" \
  && echo "$BEFORE" | grep -q "nipt_home=200" && echo "$BEFORE" | grep -q "nipt_page=200" && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
DATA_BEFORE="$(retry data_sum)"; DATA_AGAIN="$(retry data_sum)"
[ -n "$DATA_BEFORE" ] && [ "$DATA_BEFORE" = "$DATA_AGAIN" ] && ok "kontrollsummor för befintliga ordrar: $DATA_BEFORE" || fail_pre "kontrollsummorna går inte att läsa stabilt: '$DATA_BEFORE' / '$DATA_AGAIN'"
SHELL_BEFORE="$(page_shell)"; SHELL_AGAIN="$(page_shell)"
[ -n "$SHELL_BEFORE" ] && [ "$SHELL_BEFORE" = "$SHELL_AGAIN" ] && ok "patientsidans skal (utan script) är stabil: $SHELL_BEFORE" || fail_pre "patientsidans skal går inte att läsa stabilt: '$SHELL_BEFORE' / '$SHELL_AGAIN'"
HAS_OLD="$(nk "[ -e $NPLUG/assets/nipt-nb.js ] && [ -e $NPLUG/includes/nipt-process.php ] && echo finns || echo saknas")"
[ "$HAS_OLD" = "finns" ] && ok "nipt-nb.js och nipt-process.php finns på niptonline (byts)" || fail_pre "filerna saknas på niptonline"
nk "grep -q renderBookingCard $NPLUG/includes/nipt-process.php && echo ja || echo nej" | grep -q nej && ok "live har inte kortet sedan förut" || fail_pre "live har redan renderBookingCard – kontrollera innan något skrivs över"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BKM="mbp-backups/patient-bokad-tid-$TS"; BKN="mbp-backups/patient-bokad-tid-$TS"
rollback() {
  local bm="$1" bn="$2" f cmd=""
  echo "== ÅTERSTÄLLER från $bm (minablodprover) och $bn (niptonline)"
  # Patientsidan och översättningen först, sist MBP-filerna (gamla sidan ignorerar fältet booking).
  for f in $NCHANGED; do nk "cp -p $bn/n-$(key $f) $NPLUG/$f" && echo "  återställt (niptonline): $f" || echo "  ÅTERSTÄLLNINGEN AV $f MISSLYCKADES – backup: $bn"; done
  flush
  for f in $MFILES; do cmd="$cmd cp -p $bm/m-$(key $f) $MPLUG/$f &&"; done
  mk "$cmd true" && echo "  återställt: MBP-pluginfilen" || echo "  ÅTERSTÄLLNINGEN AV MBP-PLUGINET MISSLYCKADES – backup: $bm"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) nipt_home=$(http $NIPT/) packages=$(http $API/niptonline/packages) partner=$(guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp (minablodprover)}" "${3:?ange backupmapp (niptonline)}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BKM på minablodprover, $BKN på niptonline)"
CP=""; for f in $MFILES; do CP="$CP && cp -p $MPLUG/$f $BKM/m-$(key $f)"; done
mk "mkdir -p $BKM $CP && ls $BKM | wc -l" || { echo "BACKUP (minablodprover) MISSLYCKADES – avbryter"; exit 1; }
NCP=""; for f in $NCHANGED; do NCP="$NCP && cp -p $NPLUG/$f $BKN/n-$(key $f)"; done
nk "mkdir -p $BKN $NCP && ls $BKN | wc -l" || { echo "BACKUP (niptonline) MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BKM" "$BKN"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== MBP-backend (statussvaret får booking)"
for f in $MFILES; do
  mup "$LM/$f" "$MPLUG/$f.ny" && mk "php -l $MPLUG/$f.ny >/dev/null" || die "uppladdning/php -l $f"
done
MV=""; for f in $MFILES; do MV="$MV mv $MPLUG/$f.ny $MPLUG/$f &&"; done
mk "$MV true" || die "filbytet (MBP)"
ok "MBP-filen bytt"
sleep 2; check_same "efter MBP-backend"; ok "sajt, portal, niptonline och partner-API oförändrade"
A=""; for i in 1 2 3; do A="$(data_sum)"; [ "$A" = "$DATA_BEFORE" ] && break; sleep 5; done
[ "$A" = "$DATA_BEFORE" ] && ok "befintliga ordrar och ekonomiunderlag är identiska" || die "orderdata skiljer sig: före $DATA_BEFORE, efter '$A'"

echo "== niptonline (översättningen och patientsidan)"
for f in $NCHANGED; do
  nup "$LN/$f" "$NPLUG/$f.ny" && nk "php -l $NPLUG/$f.ny >/dev/null && chmod 644 $NPLUG/$f.ny" || die "uppladdning/php -l $f"
done
NMV=""; for f in $NCHANGED; do NMV="$NMV mv $NPLUG/$f.ny $NPLUG/$f &&"; done
nk "$NMV true" || die "filbytet (niptonline)"
ok "patientsidan och översättningen bytta"
flush
sleep 2; check_same "efter patientsidan"; ok "sajt, portal, niptonline och patientsidans svar oförändrade"
SH=""; for i in 1 2 3; do SH="$(page_shell)"; [ "$SH" = "$SHELL_BEFORE" ] && break; sleep 5; done
[ "$SH" = "$SHELL_BEFORE" ] && ok "patientsidans skal (utan script) är identiskt" || die "patientsidans skal ändrades: före $SHELL_BEFORE, efter '$SH'"
PG=""; for i in 1 2 3; do flush; PG="$(curl -s -m 25 "$NIPT/nipt-process/?token=ogiltig")"; echo "$PG" | grep -q 'mbp-nipt-book-route' && break; sleep 5; done
echo "$PG" | grep -q 'mbp-nipt-book-route' && echo "$PG" | grep -q 'renderBookingCard' && ok "sidan serveras med det nya kortet" || die "sidan serveras inte med det nya kortet"
echo "$PG" | grep -q 'nipt-nb.js?v=' && ok "sidan pekar på nipt-nb.js (laddas bara för norska ordrar)" || die "sidan pekar inte på nipt-nb.js"
[ "$(curl -s -m 20 $NIPT/wp-content/plugins/niptonline-checkout/assets/nipt-nb.js | md5s)" = "$(md5s < $LN/assets/nipt-nb.js)" ] && ok "nipt-nb.js serveras oförändrad (nya texter)" || die "nipt-nb.js serveras inte som den uppladdade"
FE="$(mk "cd public_html && wp eval 'echo function_exists(\"mbp_clinic_patient_booking\") ? \"BK:ja:BK\" : \"BK:nej:BK\";' 2>/dev/null | grep -o 'BK:.*:BK'" 2>/dev/null | head -1)"
[ "$FE" = "BK:ja:BK" ] && ok "funktionen för bokad tid finns på servern" || die "funktionen mbp_clinic_patient_booking finns inte på servern ($FE)"
echo "== Slutkontroll"; check_same "slutkontroll"; ok "sajt, portal och niptonline oförändrade"
junk="$(mk "find $MPLUG -newer $BKM -name '._*' 2>/dev/null | head -3")$(nk "find $NPLUG -newer $BKN -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backuper: $BKM (minablodprover), $BKN (niptonline)"
echo "Återställ med: tools/deploy-patient-bokad-tid.sh rollback $BKM $BKN"
echo "Kortet syns bara för patienter med bokad tid. Alla andra ser samma sida som förut."

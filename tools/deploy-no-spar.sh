#!/bin/bash
# Driftsättning: två spår för norska ordrar (beslut 2026-12-29).
#  - Klinikspår (Strömstad): "Överförd till Dr.Portal" färdigbehandlar ordern i samma svep, utan kundmejl; mejlet "prøvesettet er på vei"
#    stängs av för klinikordrar; Giddir/LabPortalen/PostNord/Paket-fliken döljs; kit-varningarna borta (Provkit-ID kan fortfarande skrivas in).
#  - Annan klinik (kit hem): som svenskt hemkit (remiss först), plus Bokad tid för vald klinik.
#  - Båda: bokningsmejl på norska (klinikens namn, adress, datum, tid, legitimasjon) när en tid sätts, "Hjälp med bokning" släcks,
#    provsvars-SMS på norska med fødselsnummer 11 siffer, patientsidans kit-steg heter "Provtaget på kliniken" för klinikspåret.
#  - Filer: MBP-plugin (ny includes/no-spar.php + ändringar), niptonline-checkout (patientsidan, nipt-nb.js), portalens frontend.
#    Ingen databas ändras, inga ordrar ändras.
#
#   tools/deploy-no-spar.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
MPLUG="public_html/wp-content/plugins/mbp-portal-api"; LM="wordpress-plugin/mbp-portal-api"; PORTAL="public_html/portal"
# Ordningen spelar roll: de nya filerna först, sedan mbp-portal-api.php som hämtar in dem.
NEW="includes/no-spar.php"
CHANGED="includes/clinic.php includes/market-texts.php includes/niptonline-delivery.php includes/niptonline-emails.php includes/rest/clinic.php includes/rest/nipt-process.php includes/rest/orders.php includes/telephony.php mbp-portal-api.php"
MFILES="$NEW $CHANGED"
NKEY="$HOME/.ssh/niptonline_portal"; NH="niptonline.se@ssh.simply.com"; NIPT="https://niptonline.se"
NPLUG="public_html/wp-content/plugins/niptonline-checkout"; LN="wordpress-plugin/niptonline-checkout"
NFILES="assets/nipt-nb.js includes/nipt-process.php"
nk()  { ssh -i "$NKEY" -o BatchMode=yes -o ConnectTimeout=30 "$NH" "$@"; }
nup() { scp -q -i "$NKEY" -o BatchMode=yes "$1" "$NH:$2"; }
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
    $d = mbp_portal_format_order( $o ); unset( $d["noClinic"] );
    $rows[] = [ mbp_portal_order_label( $o ), $d ];
}
$fin = mbp_fin_collect_orders( "2026-01-01", "UNTIL" );
echo "CHK:" . count( $rows ) . ":" . md5( serialize( $rows ) ) . ":" . count( $fin ) . ":" . md5( serialize( $fin ) ) . ":CHK";'
  php="${php/CUTOFF/$CUT}"; php="${php/UNTIL/$DAY}"
  b64="$(printf '%s' "$php" | base64 | tr -d '\n')"
  mk "f=/tmp/mbp_attgora_\$\$.php; echo $b64 | base64 -d > \$f && cd public_html && wp eval-file \$f 2>/dev/null | grep -o 'CHK:.*:CHK'; rm -f \$f" 2>/dev/null | head -1
}

# De nya rutterna ska finnas och kräva inloggning (401). 404 betyder att pluginet inte laddat dem. Inget anrop mot /partner/*.
http_post_code() { curl -s -o /dev/null -m 20 -w "%{http_code}" -X POST -H "Content-Type: application/json" -d "{}" "$1"; }
routes_state() {
  echo "clinic_me=$(http $API/clinic/me)"; echo "clinic_patients=$(http $API/clinic/patients)"; echo "staff_clinics=$(http $API/clinics)"; echo "order_booking=$(http_post_code $API/orders/1/clinic-booking)"
}
# Tabeller och klinikpost, direkt från databasen (läser bara).
db_state() {
  mk "cd public_html && wp eval 'global \$wpdb; \$p=\$wpdb->prefix; echo \"CL:\".\$wpdb->get_var(\"SELECT COUNT(*) FROM {\$p}mbp_clinics\").\":\".\$wpdb->get_var(\"SELECT COUNT(*) FROM {\$p}mbp_clinic_users\").\":\".\$wpdb->get_var(\"SELECT COUNT(*) FROM {\$p}mbp_clinic_kits\").\":\".\$wpdb->get_var(\"SELECT name FROM {\$p}mbp_clinics ORDER BY id LIMIT 1\").\":CL\";' 2>/dev/null | grep -o 'CL:.*:CL'" 2>/dev/null | head -1
}

retry_db() { local v i; for i in 1 2 3; do v="$(db_state)"; [ -n "$v" ] && { echo "$v"; return; }; sleep 5; done; }
echo "== Förkontroller"
for f in $NFILES; do [ -f "$LN/$f" ] && ok "finns lokalt: niptonline $f" || fail_pre "saknas lokalt: niptonline $f"; done
for f in $MFILES; do [ -f "$LM/$f" ] || fail_pre "saknas lokalt: $f"; done
DIFF="$(git diff --name-only main -- "$LM" | sed "s|^$LM/||" | sort | tr '\n' ' ')"
LIST="$(printf '%s\n' $MFILES | sort | tr '\n' ' ')"
if [ -z "$DIFF" ] || [ "$DIFF" = "$LIST" ]; then ok "fillistan stämmer med vad grenen ändrat"; else fail_pre "fillistan skiljer från grenen: $DIFF"; fi
JS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' portal-frontend/dist/index.html | head -1)"
CSS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.css' portal-frontend/dist/index.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle (kör npm run build)"
[ -n "$CSS" ] && [ -f "portal-frontend/dist/$CSS" ] && ok "css $CSS finns" || fail_pre "dist saknar css"
curl -s -m 20 "$SITE/portal/" | grep -q "$JS" && fail_pre "live pekar redan på $JS: bygget är inte nytt (kör npm run build)" || ok "bundlen är ny (live pekar på en annan)"
grep -q "Provtaget på kliniken" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "Ange bokad tid" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "Schemalägg" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "Skicka remissen i" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "Patientens val i kassan" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "Bokad tid hos " "portal-frontend/dist/$JS" 2>/dev/null && grep -q "Öppna klinikportalen" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "Hjälp med tidbokning (norsk patient)" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "Skapa reservetiketter" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen innehåller också det som redan är live" || fail_pre "bundlen saknar tidigare live-ändringar – bygg om från aktuell main"
grep -q "https://minablodprover.se" "portal-frontend/dist/$JS" 2>/dev/null && ok "API-adressen är inbyggd" || fail_pre "API-adressen saknas i bundlen"
[ "$(http $SITE/portal/logo-niptonline.png)" = "200" ] && ok "logotypen finns på servern" || fail_pre "logotypen /portal/logo-niptonline.png saknas på servern"
R=0; for i in 1 2 3; do tools/run-php-tests.sh >/tmp/mbp_attgora_tests_$$.log 2>&1 && { R=1; break; }; sleep 4; done
[ "$R" = 1 ] && ok "PHP-testerna är gröna" || { fail_pre "PHP-testerna är inte gröna (tre försök)"; tail -15 /tmp/mbp_attgora_tests_$$.log; }
rm -f /tmp/mbp_attgora_tests_$$.log
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
data_sum_retry() { local v i; for i in 1 2 3; do v="$(data_sum)"; [ -n "$v" ] && { echo "$v"; return; }; sleep 5; done; }
DATA_BEFORE="$(data_sum_retry)"; DATA_AGAIN="$(data_sum_retry)"
[ -n "$DATA_BEFORE" ] && [ "$DATA_BEFORE" = "$DATA_AGAIN" ] && ok "kontrollsummor för befintliga ordrar: $DATA_BEFORE" || fail_pre "kontrollsummorna går inte att läsa stabilt: '$DATA_BEFORE' / '$DATA_AGAIN'"
DB_BEFORE="$(retry_db)"; [ -n "$DB_BEFORE" ] && ok "klinikdata före: $DB_BEFORE" || fail_pre "kunde inte läsa klinikdata"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/no-spar-$TS"
rollback() {
  local b="$1" f cmd=""
  echo "== ÅTERSTÄLLER från $b"
  mk "cp -p $b/portal-index.html $PORTAL/index.html" && echo "  återställt: portalens index.html" || echo "  ÅTERSTÄLLNINGEN AV index.html MISSLYCKADES – backup: $b"
  for f in $CHANGED; do cmd="$cmd cp -p $b/m-$(key $f) $MPLUG/$f &&"; done
  local mv=""
  for f in $NEW; do cmd="$cmd rm -f $MPLUG/$f $MPLUG/$f.ny &&"; done
  mk "$cmd true $mv" && echo "  återställt: pluginfilerna (nya filen borttagen)" || echo "  ÅTERSTÄLLNINGEN AV PLUGINET MISSLYCKADES – backup: $b"
  for f in $NFILES; do nk "cp -p $b/n-$(key $f) $NPLUG/$f" && echo "  återställt (niptonline): $f" || echo "  ÅTERSTÄLLNINGEN AV niptonline $f MISSLYCKADES – backup: $b"; done
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) partner=$(guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
CP=""; for f in $CHANGED; do CP="$CP && cp -p $MPLUG/$f $BK/m-$(key $f)"; done
mk "mkdir -p $BK && cp -p $PORTAL/index.html $BK/portal-index.html $CP && ls $BK | wc -l" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
NCP=""; for f in $NFILES; do NCP="$NCP && cp -p $NPLUG/$f $BK/n-$(key $f)"; done
nk "mkdir -p $BK $NCP && ls $BK | wc -l" || { echo "BACKUP (niptonline) MISSLYCKADES – avbryter"; exit 1; }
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
[ "$RS" = "$(printf 'clinic_me=401\nclinic_patients=401\nstaff_clinics=401\norder_booking=401')" ] && ok "klinikrutterna finns och kräver inloggning" || die "klinikrutterna svarar inte som väntat (401 överallt)"
DB=""; for i in 1 2 3; do DB="$(db_state)"; [ -n "$DB" ] && break; sleep 5; done; echo "  databas: $DB"
[ "$DB" = "$DB_BEFORE" ] && ok "klinikdata oförändrad (kliniker, användare, kit)" || die "klinikdata ändrades: före $DB_BEFORE, efter $DB"
echo "== Frontend (assets additivt, sidorna sist)"
for f in portal-frontend/dist/assets/*; do
  b="$(basename "$f")"
  if [ "$(mk "ls $PORTAL/assets/$b 2>/dev/null | wc -l" | tr -d ' ')" = "0" ]; then mup "$f" "$PORTAL/assets/$b" || die "uppladdning $b"; echo "  uppladdad: assets/$b"; fi
done
for f in $JS $CSS; do c="$(http $SITE/portal/$f)"; [ "$c" = "200" ] || die "$f svarar $c"; done; ok "bundlarna svarar 200"
mup "portal-frontend/dist/index.html" "$PORTAL/index.html" || die "uppladdning index.html"
curl -s -m 20 "$SITE/portal/" | grep -q "$JS" && ok "personalportalen pekar på den nya bundlen" || die "personalportalen pekar inte på $JS"
echo "== niptonline.se (patientsidan, sist)"
for f in $NFILES; do
  nup "$LN/$f" "$NPLUG/$f.ny" || die "uppladdning niptonline $f"
  case "$f" in *.php) nk "php -l $NPLUG/$f.ny >/dev/null" || die "php -l niptonline $f";; esac
  nk "mv $NPLUG/$f.ny $NPLUG/$f" || die "filbyte niptonline $f"
  ok "uppladdad: niptonline $f"
done
nk "grep -q 'data.clinicTrack' $NPLUG/includes/nipt-process.php" && ok "nya patientsidan ligger på niptonline" || die "nya nipt-process.php ligger inte på niptonline"
echo "== De nya funktionerna ska vara laddade på MBP (läser bara)"
FNB64="$(printf '%s' '<?php echo "NOSPAR:" . (function_exists("mbp_no_is_clinic_track") ? "fn" : "nofn") . (has_filter("woocommerce_email_enabled_customer_completed_order","mbp_no_completed_mail_enabled") ? "+filter" : "-filter") . ":NOSPAR";' | base64 | tr -d '\n')"
FN="$(mk "f=/tmp/mbp_nospar_\$\$.php; echo $FNB64 | base64 -d > \$f && cd public_html && wp eval-file \$f 2>/dev/null | grep -o 'NOSPAR:[^:]*:NOSPAR'; rm -f \$f" 2>/dev/null | head -1)"
[ "$FN" = "NOSPAR:fn+filter:NOSPAR" ] && ok "no-spar.php laddad och mejlfiltret på plats ($FN)" || die "funktionerna/filtret saknas på live ($FN)"
echo "== Slutkontroll"; check_same "slutkontroll"; ok "sajt, portal och niptonline oförändrade"
[ "$(routes_state)" = "$(printf 'clinic_me=401\nclinic_patients=401\nstaff_clinics=401\norder_booking=401')" ] && ok "klinikrutterna fortfarande på plats" || die "klinikrutterna svarar inte som väntat efter frontend"
junk="$(mk "find $MPLUG $PORTAL -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-no-spar.sh rollback $BK)"
echo "Läsprov (rör ingen riktig patient): öppna en norsk order med bokningshjälp och kolla att Att göra visar raden Ange bokad tid."

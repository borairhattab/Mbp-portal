#!/bin/bash
# Driftsättning: dold kopia (Bcc) till ägaren av mejlet "Behandlar beställning" på norska ordrar (marknad NO), där patientens personliga länk ligger.
# Bara MBP-pluginets fil includes/emails.php (ett filter, ingen malländring). Gäller nya norska ordrar; svenska ordrar, andra mejl och
# redan skickade mejl påverkas inte. Ingen frontend, ingen databasändring, inga ordrar ändras.
#
#   tools/deploy-no-order-bcc.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
MPLUG="public_html/wp-content/plugins/mbp-portal-api"; LM="wordpress-plugin/mbp-portal-api"; PORTAL="public_html/portal"; KLINIK="public_html/klinik"
CHANGED="includes/emails.php"
SITE="https://minablodprover.se"; API="$SITE/wp-json/mbp/v1"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
mup() { scp -q -i "$MKEY" -o BatchMode=yes "$1" "$MH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }
key() { echo "$1" | tr '/' '_'; }
http_post_code() { curl -s -o /dev/null -m 20 -w "%{http_code}" -X POST -H "Content-Type: application/json" -d "{}" "$1"; }

guard() { local r i; for i in 1 2 3 4; do r="$(mbp_partner_guard)"; [ "$r" = "FEL(inget svar från servern)" ] || break; sleep 20; done; echo "$r"; }
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "nipt_home=$(http https://niptonline.se/)"
  echo "partner_guard=$(guard)"
}
routes_state() { echo "clinic_me=$(http $API/clinic/me)"; echo "clinic_patients=$(http $API/clinic/patients)"; echo "clinic_booking=$(http_post_code $API/clinic/patients/1/booking)"; }
ROUTES_OK="$(printf 'clinic_me=401\nclinic_patients=401\nclinic_booking=401')"
db_state() {
  mk "cd public_html && wp eval 'global \$wpdb; \$p=\$wpdb->prefix; echo \"CL:\".\$wpdb->get_var(\"SELECT COUNT(*) FROM {\$p}mbp_clinics\").\":\".\$wpdb->get_var(\"SELECT COUNT(*) FROM {\$p}mbp_clinic_users\").\":\".\$wpdb->get_var(\"SELECT COUNT(*) FROM {\$p}mbp_clinic_kits\").\":\".\$wpdb->get_var(\"SELECT name FROM {\$p}mbp_clinics ORDER BY id LIMIT 1\").\":CL\";' 2>/dev/null | grep -o 'CL:.*:CL'" 2>/dev/null | head -1
}
retry_db() { local v i; for i in 1 2 3; do v="$(db_state)"; [ -n "$v" ] && { echo "$v"; return; }; sleep 5; done; }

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

echo "== Förkontroller"
[ -f "$LM/$CHANGED" ] || fail_pre "saknas lokalt: $CHANGED"
DIFF="$(git diff --name-only main -- "$LM" | sed "s|^$LM/||" | sort | tr '\n' ' ')"
if [ -z "$DIFF" ] || [ "$DIFF" = "$CHANGED " ]; then ok "fillistan stämmer med vad grenen ändrat"; else fail_pre "fillistan skiljer från grenen: $DIFF"; fi
R=0; for i in 1 2 3; do tools/run-php-tests.sh >/tmp/mbp_klinik_tests_$$.log 2>&1 && { R=1; break; }; sleep 4; done
[ "$R" = 1 ] && ok "PHP-testerna är gröna" || { fail_pre "PHP-testerna är inte gröna (tre försök)"; tail -15 /tmp/mbp_klinik_tests_$$.log; }
rm -f /tmp/mbp_klinik_tests_$$.log
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
[ "$(routes_state)" = "$ROUTES_OK" ] && ok "klinikrutterna finns och kräver inloggning" || fail_pre "klinikrutterna svarar inte som väntat"
data_sum_retry() { local v i; for i in 1 2 3; do v="$(data_sum)"; [ -n "$v" ] && { echo "$v"; return; }; sleep 5; done; }
DATA_BEFORE="$(data_sum_retry)"; DATA_AGAIN="$(data_sum_retry)"
[ -n "$DATA_BEFORE" ] && [ "$DATA_BEFORE" = "$DATA_AGAIN" ] && ok "kontrollsummor för befintliga ordrar: $DATA_BEFORE" || fail_pre "kontrollsummorna går inte att läsa stabilt: '$DATA_BEFORE' / '$DATA_AGAIN'"
DB_BEFORE="$(retry_db)"; [ -n "$DB_BEFORE" ] && ok "klinikdata före: $DB_BEFORE" || fail_pre "kunde inte läsa klinikdata"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/no-order-bcc-$TS"
rollback() {
  local b="$1"
  echo "== ÅTERSTÄLLER från $b"
  mk "cp -p $b/m-$(key $CHANGED) $MPLUG/$CHANGED" && echo "  återställt: pluginfilen" || echo "  ÅTERSTÄLLNINGEN AV PLUGINET MISSLYCKADES – backup: $b"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) partner=$(guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
mk "mkdir -p $BK && cp -p $MPLUG/$CHANGED $BK/m-$(key $CHANGED) && ls $BK | wc -l" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== MBP-backend (laddas upp och lintas innan något byts)"
mup "$LM/$CHANGED" "$MPLUG/$CHANGED.ny" && mk "php -l $MPLUG/$CHANGED.ny >/dev/null" || die "uppladdning/php -l $CHANGED"
ok "filen uppladdad och lintad"
mk "mv $MPLUG/$CHANGED.ny $MPLUG/$CHANGED" || die "filbytet"
ok "filen bytt"
sleep 2; check_same "efter backend"; ok "sajt, portal och partner-API oförändrade"
A=""; for i in 1 2 3; do A="$(data_sum)"; [ "$A" = "$DATA_BEFORE" ] && break; sleep 5; done
[ "$A" = "$DATA_BEFORE" ] && ok "befintliga ordrar och ekonomiunderlag är identiska" || die "orderdata skiljer sig: före $DATA_BEFORE, efter '$A'"
[ "$(routes_state)" = "$ROUTES_OK" ] && ok "klinikrutterna fortfarande på plats" || die "klinikrutterna svarar inte som väntat efter backend"
HF=""; for i in 1 2 3; do HF="$(mk "cd public_html && wp eval 'echo has_filter(\"woocommerce_email_headers\", \"mbp_portal_bcc_no_processing_email\") ? \"HF:ja\" : \"HF:nej\";' 2>/dev/null | grep -o 'HF:[a-z]*'" 2>/dev/null | head -1)"; [ -n "$HF" ] && break; sleep 5; done
[ "$HF" = "HF:ja" ] && ok "Bcc-filtret är inkopplat i WordPress" || die "Bcc-filtret är inte inkopplat ($HF)"

echo "== Slutkontroll"; check_same "slutkontroll"; ok "sajt, portal och niptonline oförändrade"
[ "$(routes_state)" = "$ROUTES_OK" ] && ok "klinikrutterna fortfarande på plats" || die "klinikrutterna svarar inte som väntat i slutkontrollen"
DB="$(retry_db)"; [ "$DB" = "$DB_BEFORE" ] && ok "klinikdata oförändrad" || die "klinikdata ändrades: före $DB_BEFORE, efter $DB"
junk="$(mk "find $MPLUG -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-no-order-bcc.sh rollback $BK)"
echo "Nästa: nästa norska order som betalas ger ett mejl med dold kopia till ägaren (Bcc), med patientlänken."

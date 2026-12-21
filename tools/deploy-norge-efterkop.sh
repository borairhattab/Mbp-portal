#!/bin/bash
# Driftsättning: norska mejl, SMS och orderbekräftelse (docs/norge-kassa-plan.md, etapp 4a).
#  - MBP-plugin mbp-portal-api: ny includes/market-texts.php; mejlfunktionen, mejlmallarna, SMS-utskicken och orderbekräftelsens
#    mall får en norsk gren som bara slår till för ordrar med marknad NO. Ingen frontend, ingen databasändring.
# Svenska ordrar ska bete sig exakt som förut. Kontrolleras före och efter med (a) kontrollsummor av portalens orderdata för 60 ordrar
# och ekonomiunderlaget, (b) kontrollsumma av den renderade svenska orderbekräftelsen för den senaste svenska niptonline-ordern
# (läser bara, skickar inget) samt (c) att en osparad norsk testorder renderas på norska. Inga patientuppgifter skrivs ut.
#
#   tools/deploy-norge-efterkop.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
MPLUG="public_html/wp-content/plugins/mbp-portal-api"; LM="wordpress-plugin/mbp-portal-api"
# Ordningen spelar roll: den nya filen först, sedan mbp-portal-api.php som hämtar in den (alla byts i ett svep).
NEW="includes/market-texts.php"
CHANGED="includes/niptonline-emails.php includes/niptonline-shortlink.php includes/auto-messages.php includes/niptonline-delivery.php includes/rest/health-declaration.php includes/rest/sampling-time.php includes/rest/niptonline-resend-link.php includes/rest/nipt-process.php includes/rest/messages.php includes/rest/clinic.php templates/emails/niptonline-order-email.php mbp-portal-api.php"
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
# Renderad svensk orderbekräftelse (processing, on-hold, failed) för senaste svenska niptonline-ordern: ska vara oförändrad. Läser bara.
se_render_sum() {
  wp_marker SER '$q = wc_get_orders( [ "type" => "shop_order", "limit" => 60, "orderby" => "date", "order" => "DESC" ] );
$o = null;
foreach ( $q as $c ) { if ( $c->get_meta( "_mbp_brand" ) === "niptonline" && $c->get_meta( "_mbp_market" ) !== "NO" ) { $o = $c; break; } }
if ( ! $o ) { echo "SER:none:SER"; return; }
$emails = WC()->mailer()->get_emails();
$parts = [];
foreach ( [ "WC_Email_Customer_Processing_Order", "WC_Email_Customer_On_Hold_Order", "WC_Email_Customer_Failed_Order" ] as $cls ) {
    if ( empty( $emails[ $cls ] ) ) { $parts[] = "x"; continue; }
    $e = $emails[ $cls ]; $e->object = $o;
    $parts[] = md5( (string) $e->get_content_html() );
}
echo "SER:" . md5( implode( "|", $parts ) ) . ":SER";'
}
# En osparad norsk testorder (inget skrivs) ska renderas på norska, och svenska ord ska inte finnas kvar.
no_render_check() {
  wp_marker NOR '$o = new WC_Order();
$o->set_billing_first_name( "Kari" ); $o->set_currency( "NOK" );
$o->update_meta_data( "_mbp_brand", "niptonline" ); $o->update_meta_data( "_mbp_market", "NO" );
$emails = WC()->mailer()->get_emails();
$e = $emails["WC_Email_Customer_On_Hold_Order"]; $e->object = $o;
$h = (string) $e->get_content_html();
$sub = function_exists( "mbp_mt_order_subject" ) ? (string) mbp_mt_order_subject( $o, "woocommerce_email_subject_customer_processing_order", "1" ) : "";
echo "NOR:" . ( strpos( $h, "Bestilling mottatt" ) !== false ? "no" : "fel" ) . ":" . ( strpos( $h, "Beställning mottagen" ) === false ? "ren" : "svenska" ) . ":" . ( strpos( $sub, "bestilling" ) !== false ? "ämne" : "fel" ) . ":NOR";'
}

echo "== Förkontroller"
for f in $MFILES; do [ -f "$LM/$f" ] || fail_pre "saknas lokalt: $f"; done
DIFF="$(git diff --name-only main -- "$LM" | sed "s|^$LM/||" | sort | tr '\n' ' ')"
LIST="$(printf '%s\n' $MFILES | sort | tr '\n' ' ')"
if [ -z "$DIFF" ] || [ "$DIFF" = "$LIST" ]; then ok "fillistan stämmer med vad grenen ändrat"; else fail_pre "fillistan skiljer från grenen: $DIFF"; fi
R=0; for i in 1 2 3; do tools/run-php-tests.sh >/tmp/mbp_efterkop_tests_$$.log 2>&1 && { R=1; break; }; sleep 4; done
[ "$R" = 1 ] && ok "PHP-testerna är gröna" || { fail_pre "PHP-testerna är inte gröna (tre försök)"; tail -15 /tmp/mbp_efterkop_tests_$$.log; }
rm -f /tmp/mbp_efterkop_tests_$$.log
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
DATA_BEFORE="$(retry data_sum)"; DATA_AGAIN="$(retry data_sum)"
[ -n "$DATA_BEFORE" ] && [ "$DATA_BEFORE" = "$DATA_AGAIN" ] && ok "kontrollsummor för befintliga ordrar: $DATA_BEFORE" || fail_pre "kontrollsummorna går inte att läsa stabilt: '$DATA_BEFORE' / '$DATA_AGAIN'"
SER_BEFORE="$(retry se_render_sum)"; SER_AGAIN="$(retry se_render_sum)"
[ -n "$SER_BEFORE" ] && [ "$SER_BEFORE" = "$SER_AGAIN" ] && ok "svensk orderbekräftelse (renderad): $SER_BEFORE" || fail_pre "den renderade svenska orderbekräftelsen går inte att läsa stabilt: '$SER_BEFORE' / '$SER_AGAIN'"
HAS_NEW="$(mk "[ -e $MPLUG/$NEW ] && echo finns || echo saknas")"
[ "$HAS_NEW" = "saknas" ] && ok "market-texts.php finns inte sedan förut (skapas)" || fail_pre "market-texts.php finns redan på servern – kontrollera innan något skrivs över"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/norge-efterkop-$TS"
rollback() {
  local b="$1" f cmd="" mv=""
  echo "== ÅTERSTÄLLER från $b"
  for f in $CHANGED; do cmd="$cmd cp -p $b/m-$(key $f) $MPLUG/$f &&"; done
  # Den nya filen flyttas undan sist, när mbp-portal-api.php inte längre hämtar in den.
  for f in $NEW; do mv="$mv; [ ! -f $MPLUG/$f ] || mv $MPLUG/$f $b/$(key $f).borttagen"; done
  mk "$cmd true $mv" && echo "  återställt: pluginfilerna" || echo "  ÅTERSTÄLLNINGEN AV PLUGINET MISSLYCKADES – backup: $b"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) partner=$(guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
CP=""; for f in $CHANGED; do CP="$CP && cp -p $MPLUG/$f $BK/m-$(key $f)"; done
mk "mkdir -p $BK $CP && ls $BK | wc -l" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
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
S=""; for i in 1 2 3; do S="$(se_render_sum)"; [ "$S" = "$SER_BEFORE" ] && break; sleep 5; done
[ "$S" = "$SER_BEFORE" ] && ok "svensk orderbekräftelse renderas identiskt" || die "den svenska orderbekräftelsen ändrades: före $SER_BEFORE, efter '$S'"
N=""; for i in 1 2 3; do N="$(no_render_check)"; [ -n "$N" ] && break; sleep 5; done
[ "$N" = "NOR:no:ren:ämne:NOR" ] && ok "en norsk testorder renderas på norska" || die "norsk rendering stämmer inte: '$N'"
echo "== Slutkontroll"; check_same "slutkontroll"; ok "sajt, portal och niptonline oförändrade"
junk="$(mk "find $MPLUG -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-norge-efterkop.sh rollback $BK)"
echo "Inga norska ordrar finns än, så ingen patient har fått norska mejl. Svenska ordrar är oförändrade."

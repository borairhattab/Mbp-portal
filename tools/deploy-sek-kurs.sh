#!/bin/bash
# Driftsättning: kursen till kronor (SEK) hämtas nu för norska ordrar. Orderns transaktions-id är laddningens id (ch_…), men koden letade efter betalningens
# id (pi_…) och hittade aldrig någon kurs, så norska ordrar räknades inte med i omsättning/resultat (NOR3949 stod kvar utan kurs). Nu används
# _stripe_intent_id (där pi_… ligger). Bara MBP-pluginets fil includes/market.php. Ingen frontend, ingen databasändring i sig.
# Kursen hämtas och sparas (en meta, _mbp_sek_ratio, på orderna som saknar den) första gången ekonomin läses efter driftsättningen: skriptets egen kontroll
# gör det, annars ägaren när Översikt öppnas. Det är vad den schemalagda hämtningen alltid avsett, ingen annan orderdata ändras.
# Kontrollsummorna räknar därför bara svenska (SEK) ordrar: en norsk orders siffror ska få ändras när kursen kommer.
#
#   tools/deploy-sek-kurs.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
MPLUG="public_html/wp-content/plugins/mbp-portal-api"; LM="wordpress-plugin/mbp-portal-api"; PORTAL="public_html/portal"
MFILES="includes/market.php"
SITE="https://minablodprover.se"; NIPT="https://niptonline.se"; API="$SITE/wp-json/mbp/v1"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
mup() { scp -q -i "$MKEY" -o BatchMode=yes "$1" "$MH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }
key() { echo "$1" | tr '/' '_'; }

guard() { local r i; for i in 1 2 3 4; do r="$(mbp_partner_guard)"; [ "$r" = "FEL(inget svar från servern)" ] || break; sleep 20; done; echo "$r"; }
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"; echo "finance_route=$(http $API/finance/summary)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "nipt_home=$(http $NIPT/)"
  echo "partner_guard=$(guard)"
}
wp_marker() { # $1 = markör, $2 = php (utan <?php)
  local b64; b64="$(printf '<?php\n%s' "$2" | base64 | tr -d '\n')"
  mk "f=/tmp/mbp_sekkurs_\$\$.php; echo $b64 | base64 -d > \$f && cd public_html && wp eval-file \$f 2>/dev/null | grep -o '$1:.*:$1'; rm -f \$f" 2>/dev/null | head -1
}
retry() { local v i; for i in 1 2 3; do v="$("$@")"; [ -n "$v" ] && { echo "$v"; return; }; sleep 5; done; }

CUT="$(date +%s)"; DAY="$(date -v-1d +%Y-%m-%d 2>/dev/null || date -d yesterday +%Y-%m-%d)"
# Kontrollsummor: portalens orderdata, ekonomiunderlagets ordrar (utan det nya fältet market) och ekonomins totalsummor för alla delar.
data_sum() {
  local php
  php='$orders = wc_get_orders( [ "type" => "shop_order", "limit" => 400, "orderby" => "date", "order" => "DESC", "date_created" => "<CUTOFF" ] );
$rows = [];
foreach ( $orders as $o ) {
    if ( count( $rows ) >= 60 || $o->get_currency() !== "SEK" || ! $o->get_meta( "_mbp_package_snapshot" ) ) continue;
    $rows[] = [ mbp_portal_order_label( $o ), mbp_portal_format_order( $o ) ];
}
$sek_only = static function ( array $l ): array { return array_values( array_filter( $l, static function ( $x ) { return ( $x["market"] ?? "SE" ) !== "NO"; } ) ); };
$fin = $sek_only( mbp_fin_collect_orders( "2026-01-01", "UNTIL" ) );
$today = mbp_fin_today();
$r = mbp_fin_summarize( $sek_only( mbp_fin_collect_orders( "2026-01-01", $today ) ), mbp_fin_load_prices(), mbp_fin_load_expenses(), [ "from" => null, "to" => null, "brand" => "all", "end_month" => substr( $today, 0, 7 ), "months" => 12, "today" => $today, "excluded_products" => mbp_fin_excluded_products(), "ads" => mbp_ads_load_rows() ] );
echo "CHK:" . count( $rows ) . ":" . md5( serialize( $rows ) ) . ":" . count( $fin ) . ":" . md5( serialize( $fin ) ) . ":" . implode( "/", [ $r["revenueCents"], $r["purchaseCents"], $r["expensesCents"], $r["adsCents"], $r["orders"], $r["resultCents"] ] ) . ":CHK";'
  php="${php/CUTOFF/$CUT}"; php="${php/UNTIL/$DAY}"
  wp_marker CHK "$php"
}
# Efter driftsättning: kursuppslaget går mot rätt Stripe-id (läser bara, sparar inget): första norska ordern med betalnings-id ska ge en SEK-transaktion.
rate_probe() {
  wp_marker RATE '$o = wc_get_orders( [ "type" => "shop_order", "limit" => 20, "orderby" => "date", "order" => "DESC", "meta_key" => "_mbp_market", "meta_value" => "NO", "status" => [ "wc-processing", "wc-completed", "wc-on-hold" ] ] );
$n = 0; $ok = 0;
foreach ( $o as $x ) { $pi = (string) $x->get_meta( "_stripe_intent_id" ); if ( strpos( $pi, "pi_" ) !== 0 ) continue; $n++;
  $r = mbp_portal_niptonline_stripe_get( "payment_intents/" . rawurlencode( $pi ) . "?expand[]=latest_charge.balance_transaction" );
  $tx = is_array( $r ) ? ( $r["latest_charge"]["balance_transaction"] ?? null ) : null;
  if ( is_array( $tx ) && strtolower( (string) ( $tx["currency"] ?? "" ) ) === "sek" ) $ok++; }
echo "RATE:" . $ok . "/" . $n . ":RATE";'
}

echo "== Förkontroller"
for f in $MFILES; do [ -f "$LM/$f" ] || fail_pre "saknas lokalt: $f"; done
DIFF="$(git diff --name-only main -- "$LM" | sed "s|^$LM/||" | sort | tr '\n' ' ')"
LIST="$(for f in $MFILES; do echo "$f"; done | sort | tr '\n' ' ')"
if [ -z "$DIFF" ] || [ "$DIFF" = "$LIST" ]; then ok "fillistan stämmer med vad grenen ändrat"; else fail_pre "fillistan skiljer från grenen: $DIFF"; fi
grep -q "_stripe_intent_id" "$LM/includes/market.php" && ok "market.php hämtar kursen via _stripe_intent_id" || fail_pre "market.php saknar ändringen"
R=0; for i in 1 2 3; do tools/run-php-tests.sh >/tmp/mbp_sekkurs_tests_$$.log 2>&1 && { R=1; break; }; sleep 4; done
[ "$R" = 1 ] && ok "PHP-testerna är gröna" || { fail_pre "PHP-testerna är inte gröna (tre försök)"; tail -15 /tmp/mbp_sekkurs_tests_$$.log; }
rm -f /tmp/mbp_sekkurs_tests_$$.log
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" \
  && echo "$BEFORE" | grep -q "nipt_home=200" && echo "$BEFORE" | grep -q "finance_route=401" && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
DATA_BEFORE="$(retry data_sum)"; DATA_AGAIN="$(retry data_sum)"
[ -n "$DATA_BEFORE" ] && [ "$DATA_BEFORE" = "$DATA_AGAIN" ] && ok "kontrollsummor för ordrar och ekonomi: $DATA_BEFORE" || fail_pre "kontrollsummorna går inte att läsa stabilt: '$DATA_BEFORE' / '$DATA_AGAIN'"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/sek-kurs-$TS"
rollback() {
  local b="$1" f cmd=""
  echo "== ÅTERSTÄLLER från $b"
  for f in $MFILES; do cmd="$cmd cp -p $b/m-$(key $f) $MPLUG/$f &&"; done
  mk "$cmd true" && echo "  återställt: pluginfilerna" || echo "  ÅTERSTÄLLNINGEN AV PLUGINET MISSLYCKADES – backup: $b"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) partner=$(guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
CP=""; for f in $MFILES; do CP="$CP && cp -p $MPLUG/$f $BK/m-$(key $f)"; done
mk "mkdir -p $BK $CP && ls $BK | wc -l" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== MBP-backend (allt laddas upp och lintas innan något byts)"
for f in $MFILES; do
  mup "$LM/$f" "$MPLUG/$f.ny" && mk "php -l $MPLUG/$f.ny >/dev/null" || die "uppladdning/php -l $f"
done
MV=""; for f in $MFILES; do MV="$MV mv $MPLUG/$f.ny $MPLUG/$f &&"; done
mk "$MV true" || die "filbytet"
ok "filerna bytta"
sleep 2; check_same "efter backend"; ok "sajt, portal, niptonline och partner-API oförändrade"
A=""; for i in 1 2 3; do A="$(data_sum)"; [ "$A" = "$DATA_BEFORE" ] && break; sleep 5; done
[ "$A" = "$DATA_BEFORE" ] && ok "ordrar och ekonomins totalsummor är identiska" || die "data skiljer sig: före $DATA_BEFORE, efter '$A'"
P="$(retry rate_probe)"
case "$P" in RATE:[1-9]*/*) ok "Stripe ger en SEK-kurs via _stripe_intent_id för norska ordrar ($P)";; RATE:0/0:RATE) ok "inga norska ordrar med betalnings-id att prova mot ($P)";; *) die "kursuppslaget fungerar inte: '$P'";; esac

echo "== Slutkontroll"; check_same "slutkontroll"; ok "sajt, portal och niptonline oförändrade"
junk="$(mk "find $MPLUG -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-sek-kurs.sh rollback $BK)"
echo "Nästa: öppna Översikt i personalportalen en gång: då hämtas och sparas kursen för norska ordrar (NOR3949) och de räknas med."

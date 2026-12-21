#!/bin/bash
# Driftsättning: norska kassan (docs/norge-kassa-plan.md, etapp 3). Allt är avstängt för svenska kunder: nya koden körs bara när
# anropet har market=NO (MBP) eller sajten är niptonline.no / konstanten NIPTCO_MARKET=NO (niptonline-pluginet).
#  - MBP-plugin mbp-portal-api (minablodprover.se): ny includes/market-checkout.php (NOK-priser, fødselsnummer, klinikval, hjälp med tidbokning), samt ändringar i niptonline-shop.php, market-texts.php, orderbekräftelsemallen och mbp-portal-api.php.
#  - Plugin niptonline-checkout (niptonline.se): norsk kassa- och tack-mall, checkout-no.js/css, tack-no.js, market.php, clinic-list.php
#    (ny publik rutt niptco/v1/clinic-list med kliniklistan) samt ändringar i niptonline-checkout.php och rest-checkout.php.
# Här kontrolleras att svenska kunder inte märker något: paketsvaret (kropp, byte för byte), svenska kassan och tack-sidan (HTML utan
# tidsstämpel), portalens orderdata (kontrollsummor, 60 ordrar + ekonomi), sajtens, portalens och partner-API:ts svar. Därefter att
# paketsvaret för market=NO ger NOK-priser och att den nya kliniklistan svarar. Inget i databasen ändras.
# Dessutom skapas tre sidor på niptonline.se (ändring i databasen): en tom föräldersida "no" (noindex, inte länkad) och under den
# "kassa" ([niptonline_kassa]) och "tack" ([niptonline_tack]), alltså /no/kassa/ och /no/tack/. Det är den dolda norska kassan som
# används tills niptonline.no finns. Id:na sparas i backupmappen.
# Rollback återställer filerna, flyttar undan de nya och lägger de tre sidorna i papperskorgen (raderas inte).
#
#   tools/deploy-norge-kassa.sh check | deploy | rollback <backupmapp-mbp> <backupmapp-niptonline>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
NKEY="$HOME/.ssh/niptonline_portal"; NH="niptonline.se@ssh.simply.com"
MPLUG="public_html/wp-content/plugins/mbp-portal-api"; LM="wordpress-plugin/mbp-portal-api"
NPLUG="public_html/wp-content/plugins/niptonline-checkout"; LN="wordpress-plugin/niptonline-checkout"
MNEW="includes/market-checkout.php"
MCHANGED="mbp-portal-api.php includes/market-texts.php includes/rest/niptonline-shop.php templates/emails/niptonline-order-email.php"
NNEW="assets/checkout-no.js assets/checkout-no.css assets/tack-no.js data/no-postcodes.json includes/market.php includes/clinic-list.php templates/kassa-no.php templates/tack-no.php"
NCHANGED="niptonline-checkout.php includes/rest-checkout.php"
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
# Svenska kassan och tack-sidan: hela HTML utan W3 Total Cache-tidsstämpeln ("Served from"). Tomt svar = misslyckad läsning.
page_html() { local h; h="$(curl -s -m 25 "$1")"; [ -n "$h" ] && echo "$h" | grep -q "niptco" && echo "$h" | grep -v 'Served from:' | md5s; }
kassa_sum() { echo "kassa=$(page_html "$NIPT/kassa/") tack=$(page_html "$NIPT/tack/")"; }
# Paketsvaret för svenska kunder (kropp, byte för byte).
pkg_body() { local b; b="$(curl -s -m 25 "$API/niptonline/packages")"; [ -n "$b" ] && echo "$b" | grep -q '"currency":"SEK"' && echo "$b" | md5s; }
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "nipt_home=$(http $NIPT/)"
  echo "kassa=$(http $NIPT/kassa/)"; echo "tack=$(http $NIPT/tack/)"
  echo "nipt_page=$(http "$NIPT/nipt-process/?token=ogiltig")"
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
# Skattekontroll (bara läsning): är moms på i WooCommerce och finns skattesatser? Visas för information, styr inget.
tax_info() { wp_marker TAX 'echo "TAX:enabled=" . ( wc_tax_enabled() ? "ja" : "nej" ) . ",satser=" . count( WC_Tax::get_rates_for_tax_class( "" ) ) . ",priser_inkl_moms=" . get_option( "woocommerce_prices_include_tax" ) . ":TAX";'; }

WPCLI='$_SERVER["HTTP_HOST"]="niptonline.se"; $_SERVER["REQUEST_URI"]="/"; define("DISABLE_WP_CRON",true); require "wp-load.php"; if(!function_exists("w3tc_flush_url")) exit(3);'
flush() { nk "cd public_html && php -r '$WPCLI foreach([\"/kassa/\",\"/tack/\",\"/no/\",\"/no/kassa/\",\"/no/tack/\"] as \$u) w3tc_flush_url(home_url(\$u));'" >/dev/null 2>&1; }
fresh_kassa() { local v i; flush; for i in 1 2 3; do v="$(kassa_sum)"; case "$v" in *"kassa= "*|*"tack="|*"tack= "*) sleep 4;; *) echo "$v"; return;; esac; done; echo "$v"; }

ALLNEW_M="$MNEW"; ALLCH_M="$MCHANGED"
echo "== Förkontroller"
for f in $MNEW $MCHANGED; do [ -f "$LM/$f" ] || fail_pre "saknas lokalt: $LM/$f"; done
for f in $NNEW $NCHANGED; do [ -f "$LN/$f" ] || fail_pre "saknas lokalt: $LN/$f"; done
DIFF="$(git diff --name-only main -- "$LM" "$LN" | sort | tr '\n' ' ')"
LIST="$( { for f in $MNEW $MCHANGED; do echo "$LM/$f"; done; for f in $NNEW $NCHANGED; do echo "$LN/$f"; done; } | sort | tr '\n' ' ')"
if [ -z "$DIFF" ] || [ "$DIFF" = "$LIST" ]; then ok "fillistan stämmer med vad grenen ändrat"; else fail_pre "fillistan skiljer från grenen: $DIFF"; fi
grep -q "market-checkout.php" "$LM/mbp-portal-api.php" && ok "mbp-portal-api.php läser in market-checkout.php" || fail_pre "require av market-checkout.php saknas"
grep -q "mbp_no_requested" "$LM/includes/rest/niptonline-shop.php" && ok "niptonline-shop.php har NO-grenen" || fail_pre "NO-grenen saknas i niptonline-shop.php"
R=0; for i in 1 2 3; do tools/run-php-tests.sh >/tmp/mbp_kassa_tests_$$.log 2>&1 && { R=1; break; }; sleep 4; done
[ "$R" = 1 ] && ok "PHP-testerna är gröna" || { fail_pre "PHP-testerna är inte gröna (tre försök)"; tail -15 /tmp/mbp_kassa_tests_$$.log; }
rm -f /tmp/mbp_kassa_tests_$$.log
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" \
  && echo "$BEFORE" | grep -q "nipt_home=200" && echo "$BEFORE" | grep -q "kassa=200" && echo "$BEFORE" | grep -q "tack=200" && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
DATA_BEFORE="$(retry data_sum)"; DATA_AGAIN="$(retry data_sum)"
[ -n "$DATA_BEFORE" ] && [ "$DATA_BEFORE" = "$DATA_AGAIN" ] && ok "kontrollsummor för befintliga ordrar: $DATA_BEFORE" || fail_pre "kontrollsummorna går inte att läsa stabilt: '$DATA_BEFORE' / '$DATA_AGAIN'"
PKG_BEFORE="$(pkg_body)"; PKG_AGAIN="$(pkg_body)"
[ -n "$PKG_BEFORE" ] && [ "$PKG_BEFORE" = "$PKG_AGAIN" ] && ok "svenska paketsvaret är stabilt: $PKG_BEFORE" || fail_pre "paketsvaret går inte att läsa stabilt: '$PKG_BEFORE' / '$PKG_AGAIN'"
KASSA_BEFORE="$(fresh_kassa)"; KASSA_AGAIN="$(fresh_kassa)"
[ -n "$KASSA_BEFORE" ] && [ "$KASSA_BEFORE" = "$KASSA_AGAIN" ] && ok "svenska kassan och tack-sidan är stabila: $KASSA_BEFORE" || fail_pre "kassa/tack går inte att läsa stabilt: '$KASSA_BEFORE' / '$KASSA_AGAIN'"
echo "  skatteläge på live (bara läsning): $(retry tax_info)"
for f in $MNEW; do [ "$(mk "[ -e $MPLUG/$f ] && echo finns || echo saknas")" = "saknas" ] && ok "$f finns inte på minablodprover (skapas)" || fail_pre "$f finns redan på minablodprover"; done
for f in $NNEW; do [ "$(nk "[ -e $NPLUG/$f ] && echo finns || echo saknas")" = "saknas" ] && ok "$f finns inte på niptonline (skapas)" || fail_pre "$f finns redan på niptonline"; done
[ "$(http $NIPT/wp-json/niptco/v1/clinic-list)" = "404" ] && ok "kliniklistans rutt finns inte sedan förut" || fail_pre "kliniklistans rutt finns redan"
[ "$(nk "cd public_html && wp post list --post_type=page --name=no --post_status=any --field=ID 2>/dev/null | wc -l | tr -d ' '")" = "0" ] && ok "sidan 'no' finns inte sedan förut (skapas)" || fail_pre "sidan 'no' finns redan på niptonline.se"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BKM="mbp-backups/norge-kassa-$TS"; BKN="mbp-backups/norge-kassa-$TS"
rollback() {
  local bm="$1" bn="$2" f cmd=""
  echo "== ÅTERSTÄLLER från $bm (minablodprover) och $bn (niptonline)"
  # De dolda sidorna först i papperskorgen (barn före förälder; inget raderas för gott).
  local ids; ids="$(nk "cat $bn/skapade-sidor.txt 2>/dev/null" | tr '\n' ' ' | sed 's/ *$//')"
  # Reserv om id-filen saknas: förkontrollen har visat att ingen sida 'no' fanns före driftsättningen, så en sådan är vår.
  [ -n "$ids" ] || ids="$(nk "cd public_html && for p in \$(wp post list --post_type=page --name=no --field=ID 2>/dev/null); do echo \$p; wp post list --post_type=page --post_parent=\$p --field=ID 2>/dev/null; done" | tr '\n' ' ' | sed 's/ *$//')"
  if [ -n "$ids" ]; then nk "cd public_html && wp post delete $ids >/dev/null 2>&1" && echo "  sidorna ($ids) ligger i papperskorgen" || echo "  KUNDE INTE FLYTTA SIDORNA ($ids) TILL PAPPERSKORGEN – gör det för hand"; fi
  # Ändrade filer först (så att inget längre pekar på de nya), därefter de nya filerna undan.
  for f in $NCHANGED; do nk "cp -p $bn/n-$(key $f) $NPLUG/$f" && echo "  återställt (niptonline): $f" || echo "  ÅTERSTÄLLNINGEN AV $f MISSLYCKADES – backup: $bn"; done
  for f in $NNEW; do nk "[ ! -f $NPLUG/$f ] || mv $NPLUG/$f $bn/$(key $f).borttagen" && echo "  borttagen (flyttad till backupen): $f" || echo "  KUNDE INTE FLYTTA $f – backup: $bn"; done
  for f in $MCHANGED; do cmd="$cmd cp -p $bm/m-$(key $f) $MPLUG/$f &&"; done
  mk "$cmd true" && echo "  återställt: MBP-pluginfilerna" || echo "  ÅTERSTÄLLNINGEN AV MBP-PLUGINET MISSLYCKADES – backup: $bm"
  for f in $MNEW; do mk "[ ! -f $MPLUG/$f ] || mv $MPLUG/$f $bm/$(key $f).borttagen" && echo "  borttagen (flyttad till backupen): $f" || echo "  KUNDE INTE FLYTTA $f – backup: $bm"; done
  flush
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) nipt_home=$(http $NIPT/) kassa=$(http $NIPT/kassa/) packages=$(http $API/niptonline/packages) partner=$(guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp (minablodprover)}" "${3:?ange backupmapp (niptonline)}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BKM på minablodprover, $BKN på niptonline)"
CP=""; for f in $MCHANGED; do CP="$CP && cp -p $MPLUG/$f $BKM/m-$(key $f)"; done
mk "mkdir -p $BKM $CP && ls $BKM | wc -l" || { echo "BACKUP (minablodprover) MISSLYCKADES – avbryter"; exit 1; }
NCP=""; for f in $NCHANGED; do NCP="$NCP && cp -p $NPLUG/$f $BKN/n-$(key $f)"; done
nk "mkdir -p $BKN $NCP && ls $BKN | wc -l" || { echo "BACKUP (niptonline) MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BKM" "$BKN"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }
check_pkg() { local a i; for i in 1 2 3; do a="$(pkg_body)"; [ "$a" = "$PKG_BEFORE" ] && return 0; sleep 5; done; die "$1: svenska paketsvaret ändrades ('$a' mot '$PKG_BEFORE')"; }

echo "== MBP-backend (nya market-checkout.php, sedan ändrade filer)"
for f in $MNEW $MCHANGED; do
  mup "$LM/$f" "$MPLUG/$f.ny" && mk "php -l $MPLUG/$f.ny >/dev/null" || die "uppladdning/php -l $f"
done
MV=""; for f in $MNEW $MCHANGED; do MV="$MV mv $MPLUG/$f.ny $MPLUG/$f &&"; done
mk "$MV true" || die "filbytet (MBP)"
ok "MBP-filerna bytta"
sleep 2; check_same "efter MBP-backend"; ok "sajt, portal, niptonline och partner-API oförändrade"
check_pkg "efter MBP-backend"; ok "svenska paketsvaret är identiskt byte för byte"
A=""; for i in 1 2 3; do A="$(data_sum)"; [ "$A" = "$DATA_BEFORE" ] && break; sleep 5; done
[ "$A" = "$DATA_BEFORE" ] && ok "befintliga ordrar och ekonomiunderlag är identiska" || die "orderdata skiljer sig: före $DATA_BEFORE, efter '$A'"
NOP=""; for i in 1 2 3; do NOP="$(curl -s -m 25 "$API/niptonline/packages?market=NO")"; [ -n "$NOP" ] && break; sleep 4; done
echo "$NOP" | grep -q '"currency":"NOK"' && echo "$NOP" | grep -q '"price":5290' && echo "$NOP" | grep -q '"price":5990' && echo "$NOP" | grep -q '"price":7490' && echo "$NOP" | grep -q '"kit_fee":0' && ok "market=NO ger NOK-priser (5290/5990/7490) och ingen fraktavgift" || die "market=NO-svaret är fel: $(echo "$NOP" | head -c 300)"

echo "== niptonline (nya filer först, ändrade sist)"
for f in $NNEW; do
  nup "$LN/$f" "$NPLUG/$f" || die "uppladdning $f"
  [ "$(nk "md5sum $NPLUG/$f | cut -c1-32")" = "$(md5s < $LN/$f)" ] && true || die "$f skadad vid uppladdning"
  nk "chmod 644 $NPLUG/$f"
done
ok "nya filer uppladdade (md5 stämmer)"
for f in $NCHANGED; do
  nup "$LN/$f" "$NPLUG/$f.ny" && nk "php -l $NPLUG/$f.ny >/dev/null" || die "uppladdning/php -l $f"
done
for f in $NNEW; do case "$f" in *.php) nk "php -l $NPLUG/$f >/dev/null" || die "php -l $f";; esac; done
NMV=""; for f in $NCHANGED; do NMV="$NMV mv $NPLUG/$f.ny $NPLUG/$f &&"; done
nk "$NMV true" || die "filbytet (niptonline)"
ok "ändrade filer bytta"
# Dolda norska sidor: förälder 'no', barn 'kassa' och 'tack'. Id:na skrivs till backupmappen direkt (rollback läser dem där).
PG="$(nk "cd public_html && P=\$(wp post create --post_type=page --post_status=publish --post_title='Norge' --post_name=no --porcelain) && echo \$P > \$HOME/$BKN/skapade-sidor.txt && T=\$(wp post create --post_type=page --post_status=publish --post_title='Tack' --post_name=tack --post_parent=\$P --post_content='[niptonline_tack]' --porcelain) && echo \$T >> \$HOME/$BKN/skapade-sidor.txt && K=\$(wp post create --post_type=page --post_status=publish --post_title='Kassa' --post_name=kassa --post_parent=\$P --post_content='[niptonline_kassa]' --porcelain) && echo \$K >> \$HOME/$BKN/skapade-sidor.txt && tr '\\n' ' ' < \$HOME/$BKN/skapade-sidor.txt")"
[ -n "$PG" ] && ok "dolda sidor skapade (id: $PG)" || die "kunde inte skapa de dolda sidorna"
flush; sleep 3; check_same "efter niptonline"; ok "sajt, portal, niptonline, svenska kassan och partner-API oförändrade (status)"
check_pkg "efter niptonline"
KA=""; for i in 1 2 3; do KA="$(fresh_kassa)"; [ "$KA" = "$KASSA_BEFORE" ] && break; sleep 5; done
[ "$KA" = "$KASSA_BEFORE" ] && ok "svenska kassan och tack-sidan är identiska (HTML)" || die "kassa/tack ändrades: före $KASSA_BEFORE, efter '$KA'"
NK_HTML="$(curl -s -m 25 $NIPT/no/kassa/)"; NK_HDR="$(curl -s -o /dev/null -m 25 -w '%{http_code} %{url_effective}' -L $NIPT/no/kassa/)"
echo "$NK_HTML" | grep -q '"currency":"NOK"' && echo "$NK_HTML" | grep -q 'niptco-clinic' && echo "$NK_HTML" | grep -q 'noindex' && echo "$NK_HTML" | grep -q 'fixedClinic.:.stromstad' && echo "$NK_HTML" | grep -q '/no/tack/' && [ "$NK_HDR" = "200 $NIPT/no/kassa/" ] \
  && ok "/no/kassa/ svarar 200 med norsk kassa (NOK, kliniker, noindex, tack-länk /no/tack/)" || die "/no/kassa/ är fel ($NK_HDR): $(echo "$NK_HTML" | head -c 200)"
[ "$(curl -s -o /dev/null -m 25 -w '%{http_code}' $NIPT/no/tack/)" = "200" ] && ok "/no/tack/ svarar 200" || die "/no/tack/ svarar inte 200"
[ "$(curl -s -m 25 $NIPT/wp-sitemap-posts-page-1.xml | grep -c '/no/')" = "0" ] && ok "sidorna ligger inte i sitemapen" || die "de dolda sidorna ligger i sitemapen"
CL="$(curl -s -m 25 $NIPT/wp-json/niptco/v1/clinic-list)"
echo "$CL" | grep -q '"clinics"' && echo "$CL" | grep -q 'Strömstad\|Stockholm\|St\\u00f6ckholm\|Stockholm' && ok "kliniklistan svarar ($(echo "$CL" | grep -o '"id"' | wc -l | tr -d ' ') kliniker)" || die "kliniklistan svarar inte rätt: $(echo "$CL" | head -c 200)"
for f in assets/checkout-no.js assets/checkout-no.css assets/tack-no.js data/no-postcodes.json; do [ "$(http $NIPT/wp-content/plugins/niptonline-checkout/$f)" = "200" ] && true || die "$f nås inte utifrån"; done
ok "norska kassans filer serveras (200)"
echo "== Slutkontroll"; check_same "slutkontroll"; ok "sajt, portal och niptonline oförändrade"
junk="$(mk "find $MPLUG -newer $BKM -name '._*' 2>/dev/null | head -3")$(nk "find $NPLUG -newer $BKN -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backuper: $BKM (minablodprover), $BKN (niptonline)"
echo "Återställ med: tools/deploy-norge-kassa.sh rollback $BKM $BKN"
echo "Den norska kassan nås bara via den dolda länken $NIPT/no/kassa/ (inte länkad, noindex). Svenska kunder är oförändrade."

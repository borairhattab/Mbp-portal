#!/bin/bash
# Driftsättning: ordet "redigerad" bort ur personalportalen och patientsidan, och "har anpassats efter dina önskemål" bort ur
# patientens provsvarskort (provsvars-PDF:en är inte alltid redigerad: ibland är det labbets vanliga rapport).
#  - MBP-plugin mbp-portal-api (minablodprover.se): includes/niptonline-delivery.php (ordernoteringar, spärrnotis, förhandsvisningens
#    filnamn provsvar-<ordernr>.pdf), includes/rest/orders.php (bara en kommentar).
#  - Plugin niptonline-checkout (niptonline.se): includes/nipt-process.php (patientens provsvarskort), assets/nipt-nb.js (norsk ordlista,
#    genererad), includes/rest-nipt-proxy.php (bara en kommentar).
#  - Personalportalen (frontend): rubriker och texter i leveranskortet. Bara index.html byts, assets laddas upp additivt.
# Inget i databasen ändras (äldre ordernoteringar behåller sin gamla text). Orderdata jämförs med kontrollsummor före/efter.
#
#   tools/deploy-provsvar-text.sh check | deploy | rollback <backupmapp-mbp> <backupmapp-niptonline>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
NKEY="$HOME/.ssh/niptonline_portal"; NH="niptonline.se@ssh.simply.com"
MPLUG="public_html/wp-content/plugins/mbp-portal-api"; LM="wordpress-plugin/mbp-portal-api"; PORTAL="public_html/portal"
NPLUG="public_html/wp-content/plugins/niptonline-checkout"; LN="wordpress-plugin/niptonline-checkout"
MFILES="includes/niptonline-delivery.php includes/rest/orders.php"
NCHANGED="assets/nipt-nb.js includes/nipt-process.php includes/rest-nipt-proxy.php"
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
# W3 Total Cache kan hålla en gammal patientsida: rensa bara den sidan (best effort, aldrig ett fel).
WPCLI='$_SERVER["HTTP_HOST"]="niptonline.se"; $_SERVER["REQUEST_URI"]="/"; define("DISABLE_WP_CRON",true); require "wp-load.php"; if(!function_exists("w3tc_flush_url")) exit(3);'
flush() { nk "cd public_html && php -r '$WPCLI w3tc_flush_url(home_url(\"/nipt-process/\"));'" >/dev/null 2>&1; }
page_html() { curl -s -m 25 "$NIPT/nipt-process/?token=ogiltig"; }
# Patientsidans HTML utan script-delen (skal + CSS): ska vara identisk före och efter. "Served from"-raden (W3TC) tas bort. Tomt svar = misslyckad läsning.
page_shell() { local h; h="$(page_html)"; [ -n "$h" ] && echo "$h" | grep -q "mbp-nipt-page" && echo "$h" | sed '/<script>/,/<\/script>/d' | grep -v 'Served from:' | md5s; }
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "nipt_home=$(http $NIPT/)"
  echo "nipt_page=$(http "$NIPT/nipt-process/?token=ogiltig")"
  echo "nipt_chain=$(curl -s -m 20 -w ' %{http_code}' "$NIPT/wp-json/niptco/v1/nipt/nipt-process/status?token=ogiltig" | grep -o 'mbp_nipt_invalid_link\| [0-9]*$' | tr -d '\n')"
  echo "partner_guard=$(guard)"
}

wp_marker() { # $1 = markör, $2 = php (utan <?php)
  local b64; b64="$(printf '<?php\n%s' "$2" | base64 | tr -d '\n')"
  mk "f=/tmp/mbp_provsvar_\$\$.php; echo $b64 | base64 -d > \$f && cd public_html && wp eval-file \$f 2>/dev/null | grep -o '$1:.*:$1'; rm -f \$f" 2>/dev/null | head -1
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
for f in $NCHANGED; do [ -f "$LN/$f" ] || fail_pre "saknas lokalt: $f"; done
DIFF="$(git diff --name-only main -- "$LM" "$LN" | sort | tr '\n' ' ')"
LIST="$( { for f in $MFILES; do echo "$LM/$f"; done; for f in $NCHANGED; do echo "$LN/$f"; done; } | sort | tr '\n' ' ')"
if [ -z "$DIFF" ] || [ "$DIFF" = "$LIST" ]; then ok "fillistan stämmer med vad grenen ändrat"; else fail_pre "fillistan skiljer från grenen: $DIFF"; fi
grep -q "'name' => 'Provsvars-PDF'" "$LM/includes/niptonline-delivery.php" && ok "ordernoteringarna heter Provsvars-PDF" || fail_pre "nya namnet saknas i niptonline-delivery.php"
grep -q "'file' => 'provsvar-'" "$LM/includes/niptonline-delivery.php" && ok "förhandsvisningens filnamn är provsvar-<ordernr>" || fail_pre "nya filnamnet saknas"
grep -q "anpassats efter" "$LN/includes/nipt-process.php" && fail_pre "'anpassats efter' finns kvar i patientsidan" || ok "patientsidan säger inte längre 'anpassats efter dina önskemål'"
grep -rqi "redigerad" "$LM/includes/niptonline-delivery.php" "$LN/includes/nipt-process.php" "$LN/assets/nipt-nb.js" && fail_pre "ordet redigerad finns kvar i leveranskoden" || ok "ordet redigerad är borta ur leveranskoden och patientsidan"
JS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' portal-frontend/dist/index.html | head -1)"
CSS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.css' portal-frontend/dist/index.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle (kör npm run build)"
[ -n "$CSS" ] && [ -f "portal-frontend/dist/$CSS" ] && ok "css $CSS finns" || fail_pre "dist saknar css"
grep -q "Provsvars-PDF" "portal-frontend/dist/$JS" 2>/dev/null && ! grep -qi "redigerad provsvars-PDF\|redigerade rapporten\|redigerade PDF" "portal-frontend/dist/$JS" 2>/dev/null \
  && ok "personalportalens bundle har nya texterna och inga gamla" || fail_pre "personalportalens bundle är inte byggd efter ändringen"
grep -q "https://minablodprover.se" "portal-frontend/dist/$JS" 2>/dev/null && ok "API-adressen är inbyggd" || fail_pre "API-adressen saknas i bundlen"
node tests/nb/test_nipt_nb.js >/tmp/mbp_nb_test_$$.log 2>&1 && ok "översättarens test är grönt ($(tail -1 /tmp/mbp_nb_test_$$.log))" || { fail_pre "översättarens test är inte grönt"; tail -8 /tmp/mbp_nb_test_$$.log; }
rm -f /tmp/mbp_nb_test_$$.log
R=0; for i in 1 2 3; do tools/run-php-tests.sh >/tmp/mbp_provsvar_tests_$$.log 2>&1 && { R=1; break; }; sleep 4; done
[ "$R" = 1 ] && ok "PHP-testerna är gröna" || { fail_pre "PHP-testerna är inte gröna (tre försök)"; tail -15 /tmp/mbp_provsvar_tests_$$.log; }
rm -f /tmp/mbp_provsvar_tests_$$.log
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" \
  && echo "$BEFORE" | grep -q "nipt_home=200" && echo "$BEFORE" | grep -q "nipt_page=200" && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
DATA_BEFORE="$(retry data_sum)"; DATA_AGAIN="$(retry data_sum)"
[ -n "$DATA_BEFORE" ] && [ "$DATA_BEFORE" = "$DATA_AGAIN" ] && ok "kontrollsummor för befintliga ordrar: $DATA_BEFORE" || fail_pre "kontrollsummorna går inte att läsa stabilt: '$DATA_BEFORE' / '$DATA_AGAIN'"
SHELL_BEFORE="$(page_shell)"; SHELL_AGAIN="$(page_shell)"
[ -n "$SHELL_BEFORE" ] && [ "$SHELL_BEFORE" = "$SHELL_AGAIN" ] && ok "patientsidans skal (utan script) är stabil: $SHELL_BEFORE" || fail_pre "patientsidans skal går inte att läsa stabilt: '$SHELL_BEFORE' / '$SHELL_AGAIN'"
HAS_NB="$(nk "[ -e $NPLUG/assets/nipt-nb.js ] && echo finns || echo saknas")"
[ "$HAS_NB" = "finns" ] && ok "nipt-nb.js finns på niptonline (ersätts, gamla sparas)" || fail_pre "nipt-nb.js saknas på niptonline – är etapp 4b driftsatt?"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BKM="mbp-backups/provsvar-text-$TS"; BKN="mbp-backups/provsvar-text-$TS"
rollback() {
  local bm="$1" bn="$2" f cmd=""
  echo "== ÅTERSTÄLLER från $bm (minablodprover) och $bn (niptonline)"
  mk "cp -p $bm/portal-index.html $PORTAL/index.html" && echo "  återställt: portalens index.html" || echo "  ÅTERSTÄLLNINGEN AV index.html MISSLYCKADES – backup: $bm"
  for f in $NCHANGED; do nk "cp -p $bn/n-$(key $f) $NPLUG/$f" && echo "  återställt (niptonline): $f" || echo "  ÅTERSTÄLLNINGEN AV $f MISSLYCKADES – backup: $bn"; done
  flush
  for f in $MFILES; do cmd="$cmd cp -p $bm/m-$(key $f) $MPLUG/$f &&"; done
  mk "$cmd true" && echo "  återställt: MBP-pluginfilerna" || echo "  ÅTERSTÄLLNINGEN AV MBP-PLUGINET MISSLYCKADES – backup: $bm"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) nipt_home=$(http $NIPT/) packages=$(http $API/niptonline/packages) partner=$(guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp (minablodprover)}" "${3:?ange backupmapp (niptonline)}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BKM på minablodprover, $BKN på niptonline)"
CP=""; for f in $MFILES; do CP="$CP && cp -p $MPLUG/$f $BKM/m-$(key $f)"; done
mk "mkdir -p $BKM && cp -p $PORTAL/index.html $BKM/portal-index.html $CP && ls $BKM | wc -l" || { echo "BACKUP (minablodprover) MISSLYCKADES – avbryter"; exit 1; }
NCP=""; for f in $NCHANGED; do NCP="$NCP && cp -p $NPLUG/$f $BKN/n-$(key $f)"; done
nk "mkdir -p $BKN $NCP && ls $BKN | wc -l" || { echo "BACKUP (niptonline) MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BKM" "$BKN"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== MBP-backend (allt laddas upp och lintas innan något byts)"
for f in $MFILES; do
  mup "$LM/$f" "$MPLUG/$f.ny" && mk "php -l $MPLUG/$f.ny >/dev/null" || die "uppladdning/php -l $f"
done
MV=""; for f in $MFILES; do MV="$MV mv $MPLUG/$f.ny $MPLUG/$f &&"; done
mk "$MV true" || die "filbytet (MBP)"
ok "MBP-filerna bytta"
[ "$(mk "grep -c \"'name' => 'Provsvars-PDF'\" $MPLUG/includes/niptonline-delivery.php")" = "1" ] && ok "servern har det nya namnet" || die "nya namnet syns inte på servern"
sleep 2; check_same "efter MBP-backend"; ok "sajt, portal, niptonline och partner-API oförändrade"
A=""; for i in 1 2 3; do A="$(data_sum)"; [ "$A" = "$DATA_BEFORE" ] && break; sleep 5; done
[ "$A" = "$DATA_BEFORE" ] && ok "befintliga ordrar och ekonomiunderlag är identiska" || die "orderdata skiljer sig: före $DATA_BEFORE, efter '$A'"

echo "== niptonline (patientens provsvarskort)"
for f in $NCHANGED; do
  nup "$LN/$f" "$NPLUG/$f.ny" || die "uppladdning $f"
  case "$f" in *.php) nk "php -l $NPLUG/$f.ny >/dev/null" || die "php -l $f";; esac
  [ "$(nk "md5sum $NPLUG/$f.ny | cut -c1-32")" = "$(md5s < $LN/$f)" ] || die "$f skadad vid uppladdning"
done
NMV=""; for f in $NCHANGED; do NMV="$NMV mv $NPLUG/$f.ny $NPLUG/$f &&"; done
nk "$NMV true" || die "filbytet (niptonline)"
ok "niptonline-filerna bytta (md5 stämmer)"
flush
sleep 2; check_same "efter patientsidan"; ok "sajt, portal, niptonline och patientsidans svar oförändrade"
SH=""; for i in 1 2 3; do SH="$(page_shell)"; [ "$SH" = "$SHELL_BEFORE" ] && break; sleep 5; done
[ "$SH" = "$SHELL_BEFORE" ] && ok "patientsidans skal (utan script) är identiskt" || die "patientsidans skal ändrades: före $SHELL_BEFORE, efter '$SH'"
NEWTXT=""; for i in 1 2 3 4; do h="$(page_html)"; if echo "$h" | grep -q "Skriv in ditt personnummer, 10 siffror utan bindestreck, för att ladda ner den" && ! echo "$h" | grep -q "anpassats efter dina önskemål"; then NEWTXT=1; break; fi; flush; sleep 5; done
[ "$NEWTXT" = "1" ] && ok "patientsidan har nya texten och inte den gamla" || die "patientsidan visar fortfarande den gamla texten (cache?)"
[ "$(curl -s -m 20 $NIPT/wp-content/plugins/niptonline-checkout/assets/nipt-nb.js | md5s)" = "$(md5s < $LN/assets/nipt-nb.js)" ] && ok "nipt-nb.js serveras oförändrad" || die "nipt-nb.js serveras förvanskad"

echo "== Frontend (assets additivt, index.html sist)"
for f in portal-frontend/dist/assets/*; do
  b="$(basename "$f")"
  if [ "$(mk "ls $PORTAL/assets/$b 2>/dev/null | wc -l" | tr -d ' ')" = "0" ]; then mup "$f" "$PORTAL/assets/$b" || die "uppladdning $b"; echo "  uppladdad: assets/$b"; fi
done
for f in $JS $CSS; do c="$(http $SITE/portal/$f)"; [ "$c" = "200" ] || die "$f svarar $c"; done; ok "bundlarna svarar 200"
mup "portal-frontend/dist/index.html" "$PORTAL/index.html" || die "uppladdning index.html"
curl -s -m 20 "$SITE/portal/" | grep -q "$JS" && ok "personalportalen pekar på den nya bundlen" || die "personalportalen pekar inte på $JS"
echo "== Slutkontroll"; check_same "slutkontroll"; ok "sajt, portal och niptonline oförändrade"
junk="$(mk "find $MPLUG $PORTAL -newer $BKM -name '._*' 2>/dev/null | head -3")$(nk "find $NPLUG -newer $BKN -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backuper: $BKM (minablodprover), $BKN (niptonline)"
echo "Återställ med: tools/deploy-provsvar-text.sh rollback $BKM $BKN"
echo "Äldre ordernoteringar behåller sin gamla text; nya noteringar heter Provsvars-PDF."

#!/bin/bash
# Driftsättning: obligatoriskt val av språk på provsvaret (svenska eller engelska) i norska kassan.
#  - niptonline.se (båda installationerna av pluginet niptonline-checkout: svenska roten och norska /no/):
#    templates/kassa-no.php (varningsruta + två kryssrutor), assets/checkout-no.js (validering, bara ett språk åt gången, skickas med som report_lang),
#    assets/checkout-no.css (utseende).
#  - minablodprover.se (MBP-plugin mbp-portal-api): includes/market-checkout.php och includes/rest/niptonline-shop.php. Norska ordrar utan språk
#    stoppas på servern, språket sparas i _mbp_report_lang och står i kundanteckningen som personalen läser ("Provsvaret ska levereras på …").
#    includes/rest/orders.php: nytt fält niptReportLang i orderdata till portalen (bara en läsning av metafältet, tomt på äldre ordrar).
#  - Personalportalens frontend: språket visas i Dr.Portal-brickans meny, i nästa-steg-kortet (Dr.Portal), i "Från beställningen" (där könsvalet
#    står) och i patientkortet. Assets additivt, sidan (index.html) sist. Klinikportalen rörs inte.
# Ordning: först niptonline (webbläsaren skickar då språket, gamla servern ignorerar det), sedan MBP. Då finns inget fönster där norska kassan nekar alla.
# Svenska kassan, tack-sidan och alla befintliga ordrar ska vara helt oförändrade. Ingen databasändring.
#
#   tools/deploy-no-rapportsprak.sh check | deploy | rollback <backupnamn>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
NKEY="$HOME/.ssh/niptonline_portal"; NH="niptonline.se@ssh.simply.com"
NP_SE="public_html/wp-content/plugins/niptonline-checkout"; NP_NO="public_html/no/wp-content/plugins/niptonline-checkout"; LN="wordpress-plugin/niptonline-checkout"
MPLUG="public_html/wp-content/plugins/mbp-portal-api"; LM="wordpress-plugin/mbp-portal-api"
NFILES="templates/kassa-no.php assets/checkout-no.js assets/checkout-no.css"
MFILES="includes/market-checkout.php includes/rest/niptonline-shop.php includes/rest/orders.php"
PORTAL="public_html/portal"
SITE="https://minablodprover.se"; NIPT="https://niptonline.se"; API="$SITE/wp-json/mbp/v1"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
nk()  { ssh -i "$NKEY" -o BatchMode=yes -o ConnectTimeout=30 "$NH" "$@"; }
mup() { scp -q -i "$MKEY" -o BatchMode=yes "$1" "$MH:$2"; }
nup() { scp -q -i "$NKEY" -o BatchMode=yes "$1" "$NH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }
key() { echo "$1" | tr '/' '_'; }
guard() { local r i; for i in 1 2 3 4; do r="$(mbp_partner_guard)"; [ "$r" = "FEL(inget svar från servern)" ] || break; sleep 20; done; echo "$r"; }
# Svenska kassan och tack-sidan utan W3TC-tidsstämpel och utan versionsnummer (?ver=...). Tomt svar = misslyckad läsning.
page_html() { local h; h="$(curl -s -m 25 "$1")"; [ -n "$h" ] && echo "$h" | grep -q "niptco" && echo "$h" | grep -v 'Served from:' | sed -E 's/ver=[0-9.]+//g' | md5s; }
kassa_sum() { echo "kassa=$(page_html "$NIPT/kassa/") tack=$(page_html "$NIPT/tack/")"; }
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "nipt_home=$(http $NIPT/)"
  echo "kassa=$(http $NIPT/kassa/)"; echo "tack=$(http $NIPT/tack/)"; echo "nokassa=$(http $NIPT/no/kassa/)"; echo "notack=$(http $NIPT/no/tack/)"; echo "partner_guard=$(guard)"
}
WPCLI='$_SERVER["HTTP_HOST"]="niptonline.se"; $_SERVER["REQUEST_URI"]="/"; define("DISABLE_WP_CRON",true); require "wp-load.php"; if(!function_exists("w3tc_flush_url")) exit(3);'
flush() { nk "cd public_html && php -r '$WPCLI w3tc_flush_url(home_url(\"/kassa/\")); w3tc_flush_url(home_url(\"/tack/\")); w3tc_flush_url(home_url(\"/no/kassa/\")); w3tc_flush_url(home_url(\"/no/tack/\"));'" >/dev/null 2>&1; }
fresh_kassa() { local v i; flush; for i in 1 2 3; do v="$(kassa_sum)"; case "$v" in *"kassa= "*|*"tack="|*"tack= "*) sleep 4;; *) echo "$v"; return;; esac; done; echo "$v"; }

# Kontrollsummor av det portalen får för befintliga ordrar skapade före $CUT (läser bara). De nya fälten (niptReportLang, noClinic.reportLang) är med flit
# utelämnade: de är nya i svaret och ska vara tomma på äldre ordrar. Allt annat ska vara identiskt före och efter.
CUT="$(date +%s)"; DAY="$(date -v-1d +%Y-%m-%d 2>/dev/null || date -d yesterday +%Y-%m-%d)"
data_sum() {
  local php b64
  php='<?php
$orders = wc_get_orders( [ "type" => "shop_order", "limit" => 400, "orderby" => "date", "order" => "DESC", "date_created" => "<CUTOFF" ] );
$rows = [];
foreach ( $orders as $o ) {
    if ( count( $rows ) >= 60 || ! $o->get_meta( "_mbp_package_snapshot" ) ) continue;
    $d = mbp_portal_format_order( $o ); unset( $d["noClinic"], $d["niptReportLang"] );
    $rows[] = [ mbp_portal_order_label( $o ), $d ];
}
$fin = mbp_fin_collect_orders( "2026-01-01", "UNTIL" );
echo "CHK:" . count( $rows ) . ":" . md5( serialize( $rows ) ) . ":" . count( $fin ) . ":" . md5( serialize( $fin ) ) . ":CHK";'
  php="${php/CUTOFF/$CUT}"; php="${php/UNTIL/$DAY}"
  b64="$(printf '%s' "$php" | base64 | tr -d '\n')"
  mk "f=/tmp/mbp_rapportsprak_\$\$.php; echo $b64 | base64 -d > \$f && cd public_html && wp eval-file \$f 2>/dev/null | grep -o 'CHK:.*:CHK'; rm -f \$f" 2>/dev/null | head -1
}
data_sum_retry() { local v i; for i in 1 2 3; do v="$(data_sum)"; [ -n "$v" ] && { echo "$v"; return; }; sleep 5; done; }

echo "== Förkontroller"
for x in $NFILES; do [ -f "$LN/$x" ] || fail_pre "saknas lokalt: $LN/$x"; done
for x in $MFILES; do [ -f "$LM/$x" ] || fail_pre "saknas lokalt: $LM/$x"; done
DIFF="$(git diff --name-only main -- wordpress-plugin | sort | tr '\n' ' ')"
WANT="$( { for x in $NFILES; do echo "$LN/$x"; done; for x in $MFILES; do echo "$LM/$x"; done; } | sort | tr '\n' ' ')"
if [ -z "$DIFF" ] || [ "$DIFF" = "$WANT" ]; then ok "bara de sex avsedda pluginfilerna är ändrade mot main"; else fail_pre "andra filer än de avsedda är ändrade: $DIFF"; fi
# Live ska vara samma som main för filerna vi byter (annars har något glidit)
for d in "$NP_SE" "$NP_NO"; do
  for x in $NFILES; do
    [ "$(nk "md5sum $d/$x | cut -c1-32")" = "$(git show main:$LN/$x | md5s)" ] && ok "live == main: $d/$x" || fail_pre "live skiljer från main: $d/$x"
  done
done
for x in $MFILES; do
  [ "$(mk "md5sum $MPLUG/$x | cut -c1-32")" = "$(git show main:$LM/$x | md5s)" ] && ok "live == main: $MPLUG/$x" || fail_pre "live skiljer från main: $MPLUG/$x"
done
JS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' portal-frontend/dist/index.html | head -1)"
CSS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.css' portal-frontend/dist/index.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle (kör npm run build)"
[ -n "$CSS" ] && [ -f "portal-frontend/dist/$CSS" ] && ok "css $CSS finns" || fail_pre "dist saknar css"
[ "$(grep -o 'Språk på provsvaret' "portal-frontend/dist/$JS" 2>/dev/null | wc -l | tr -d ' ')" -ge 4 ] && ok "bundlen visar språket på fyra ställen" || fail_pre "bundlen är byggd före ändringen (kör npm run build)"
grep -q "Patientens val i kassan" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "Hjälp med tidbokning (norsk patient)" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen innehåller det som redan är live" || fail_pre "bundlen saknar tidigare live-ändringar – bygg om från aktuell main"
grep -q "https://minablodprover.se" "portal-frontend/dist/$JS" 2>/dev/null && ok "API-adressen är inbyggd" || fail_pre "API-adressen saknas i bundlen"
grep -c 'niptco-lang-sv' "$LN/templates/kassa-no.php" | grep -q '^1$' && grep -q 'report_lang' "$LN/assets/checkout-no.js" && grep -q 'function mbp_no_report_lang' "$LM/includes/market-checkout.php" && ok "de nya delarna finns i filerna" || fail_pre "de nya delarna saknas i filerna"
NOB="$(curl -s -m 25 "$NIPT/no/kassa/")"; echo "$NOB" | grep -q "niptco-lang-sv" && fail_pre "live har redan språkrutan (redan driftsatt?)" || ok "live har inte språkrutan i dag"
DATA_BEFORE="$(data_sum_retry)"; DATA_AGAIN="$(data_sum_retry)"
[ -n "$DATA_BEFORE" ] && [ "$DATA_BEFORE" = "$DATA_AGAIN" ] && ok "kontrollsummor för befintliga ordrar: $DATA_BEFORE" || fail_pre "kontrollsummorna går inte att läsa stabilt: '$DATA_BEFORE' / '$DATA_AGAIN'"
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" \
  && echo "$BEFORE" | grep -q "nipt_home=200" && echo "$BEFORE" | grep -q "kassa=200" && echo "$BEFORE" | grep -q "tack=200" && echo "$BEFORE" | grep -q "nokassa=200" && echo "$BEFORE" | grep -q "notack=200" && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
KB="$(fresh_kassa)"; KB2="$(fresh_kassa)"
[ -n "$KB" ] && [ "$KB" = "$KB2" ] && ok "svenska kassa/tack är stabila: $KB" || fail_pre "kassa/tack går inte att läsa stabilt: '$KB' / '$KB2'"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BKN="no-rapportsprak-$TS"; BK="mbp-backups/$BKN"
rollback() {
  local n="$1" b="mbp-backups/$1" x cmd=""
  echo "== ÅTERSTÄLLER från $n"
  for x in $NFILES; do cmd="$cmd cp -p $b/se/$(key $x) $NP_SE/$x && cp -p $b/no/$(key $x) $NP_NO/$x &&"; done
  nk "$cmd true" && echo "  återställt: pluginet på niptonline.se (båda installationerna)" || echo "  ÅTERSTÄLLNINGEN PÅ niptonline MISSLYCKADES – backup: $b"
  cmd=""; for x in $MFILES; do cmd="$cmd cp -p $b/$(key $x) $MPLUG/$x &&"; done
  mk "$cmd cp -p $b/portal-index.html $PORTAL/index.html" && echo "  återställt: MBP-pluginfilerna och portalens index.html" || echo "  ÅTERSTÄLLNINGEN AV MBP MISSLYCKADES – backup: $b"
  flush
  echo "  efter: nipt_home=$(http $NIPT/) kassa=$(http $NIPT/kassa/) nokassa=$(http $NIPT/no/kassa/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) partner=$(guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupnamn}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK, hemkatalogen på båda servrarna)"
CP=""; for x in $NFILES; do CP="$CP && cp -p $NP_SE/$x $BK/se/$(key $x) && cp -p $NP_NO/$x $BK/no/$(key $x)"; done
nk "mkdir -p $BK/se $BK/no $CP && test -f $BK/se/$(key templates/kassa-no.php) && test -f $BK/no/$(key assets/checkout-no.css)" || { echo "BACKUP på niptonline MISSLYCKADES – avbryter"; exit 1; }
CP=""; for x in $MFILES; do CP="$CP && cp -p $MPLUG/$x $BK/$(key $x)"; done
mk "mkdir -p $BK $CP && cp -p $PORTAL/index.html $BK/portal-index.html" && mk "test -f $BK/$(key includes/rest/orders.php) && test -f $BK/portal-index.html" || { echo "BACKUP på MBP MISSLYCKADES – avbryter"; exit 1; }
ok "backup klar: $BKN"
die() { bad "$*"; rollback "$BKN"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== 1. niptonline.se (webbläsarsidan): båda installationerna"
for d in "$NP_SE" "$NP_NO"; do
  for x in $NFILES; do
    nup "$LN/$x" "$d/$x.ny" || die "uppladdning av $d/$x"
    case "$x" in *.php) nk "php -l $d/$x.ny >/dev/null" || die "php -l $d/$x";; esac
    [ "$(nk "md5sum $d/$x.ny | cut -c1-32")" = "$(md5s < $LN/$x)" ] && ok "uppladdad: $d/$x (md5 stämmer)" || die "$d/$x skadad vid uppladdning"
  done
done
MV=""; for d in "$NP_SE" "$NP_NO"; do for x in $NFILES; do MV="$MV chmod 644 $d/$x.ny && mv $d/$x.ny $d/$x &&"; done; done
nk "$MV true" || die "filbytet på niptonline"
ok "sex filer bytta"
flush; sleep 3
check_same "efter niptonline"; ok "sajt, portal, niptonline, kassor och partner-API oförändrade (status)"
KA=""; for i in 1 2 3; do KA="$(fresh_kassa)"; [ "$KA" = "$KB" ] && break; sleep 5; done
[ "$KA" = "$KB" ] && ok "svenska kassan och tack-sidan är identiska (HTML, bortsett från versionsnumret)" || die "svenska kassa/tack ändrades: före $KB, efter '$KA'"
NOA=""; for i in 1 2 3 4; do flush; NOA="$(curl -s -m 25 "$NIPT/no/kassa/")"; echo "$NOA" | grep -q 'niptco-lang-sv' && break; sleep 5; done
echo "$NOA" | grep -q 'niptco-lang-sv' && echo "$NOA" | grep -q 'niptco-lang-en' && echo "$NOA" | grep -q 'For øyeblikket kan vi bare levere prøvesvar på svensk eller engelsk' && ok "/no/kassa/ visar språkrutan med Svensk och Engelsk" || die "/no/kassa/ visar inte språkrutan"
echo "$NOA" | grep -q "NOK" && echo "$NOA" | grep -q "noindex" && echo "$NOA" | grep -q 'niptco-sv-ack' && echo "$NOA" | grep -q 'niptco-agree' && ok "/no/kassa/ har fortfarande NOK, noindex och de två befintliga kryssrutorna" || die "/no/kassa/ ser fel ut"
JSF="$(echo "$NOA" | grep -o 'checkout-no.js?ver=[0-9.]*' | head -1)"; [ -n "$JSF" ] && [ "$(curl -s -m 20 "$NIPT/no/wp-content/plugins/niptonline-checkout/assets/$JSF" | grep -c 'report_lang')" -ge 1 ] && ok "webbläsaren får den nya checkout-no.js ($JSF)" || bad "kunde inte bekräfta nya checkout-no.js via $JSF (kontrollera manuellt)"

echo "== 2. minablodprover.se (servern som tar emot ordern)"
for x in $MFILES; do
  mup "$LM/$x" "$MPLUG/$x.ny" && mk "php -l $MPLUG/$x.ny >/dev/null" || die "uppladdning/php -l $x"
  [ "$(mk "md5sum $MPLUG/$x.ny | cut -c1-32")" = "$(md5s < $LM/$x)" ] && ok "uppladdad och lintad: $x (md5 stämmer)" || die "$x skadad vid uppladdning"
done
MV=""; for x in $MFILES; do MV="$MV mv $MPLUG/$x.ny $MPLUG/$x &&"; done
mk "$MV true" || die "filbytet på MBP"
ok "filerna bytta"
sleep 2; check_same "efter MBP"; ok "sajt, portal, niptonline och partner-API oförändrade"
FN="$(mk "cd public_html && wp eval 'echo \"RL:\" . ( function_exists( \"mbp_no_report_lang\" ) ? json_encode( [ mbp_no_report_lang( [ \"report_lang\" => \"sv\" ] ), mbp_no_report_lang( [ \"report_lang\" => \"en\" ] ), mbp_no_report_lang( [] ), mbp_no_report_lang( [ \"report_lang\" => \"no\" ] ) ] ) : \"saknas\" ) . \":RL\";' 2>/dev/null | grep -o 'RL:.*:RL'" 2>/dev/null | head -1)"
[ "$FN" = 'RL:["sv","en",null,null]:RL' ] && ok "servern kräver språk: sv och en godkänns, tomt och norska stoppas ($FN)" || die "mbp_no_report_lang svarar inte som väntat: '$FN'"
A=""; for i in 1 2 3; do A="$(data_sum)"; [ "$A" = "$DATA_BEFORE" ] && break; sleep 5; done
[ "$A" = "$DATA_BEFORE" ] && ok "befintliga ordrar och ekonomiunderlag är identiska" || die "orderdata skiljer sig: före $DATA_BEFORE, efter '$A'"
NL="$(mk "cd public_html && wp eval 'foreach ( wc_get_orders( [ \"limit\" => 30, \"orderby\" => \"date\", \"order\" => \"DESC\", \"meta_key\" => \"_mbp_market\", \"meta_value\" => \"NO\" ] ) as \$o ) { \$d = mbp_portal_format_order( \$o ); \$n[] = array_key_exists( \"niptReportLang\", \$d ) ? ( \$d[\"niptReportLang\"] === \"\" ? \"tomt\" : \$d[\"niptReportLang\"] ) : \"saknas\"; } echo \"NL:\" . json_encode( array_count_values( \$n ?? [] ) ) . \":NL\";' 2>/dev/null | grep -o 'NL:.*:NL'" 2>/dev/null | head -1)"
case "$NL" in *saknas*|"") die "orderdata har inte fältet niptReportLang: '$NL'";; *) ok "fältet niptReportLang finns på norska ordrar (äldre är tomma): $NL";; esac

echo "== 3. Personalportalens frontend (assets additivt, sidan sist)"
for f in portal-frontend/dist/assets/*; do
  b="$(basename "$f")"
  if [ "$(mk "ls $PORTAL/assets/$b 2>/dev/null | wc -l" | tr -d ' ')" = "0" ]; then mup "$f" "$PORTAL/assets/$b" || die "uppladdning $b"; echo "  uppladdad: assets/$b"; fi
done
for f in $JS $CSS; do c="$(http $SITE/portal/$f)"; [ "$c" = "200" ] || die "$f svarar $c"; done; ok "bundlarna svarar 200"
mup "portal-frontend/dist/index.html" "$PORTAL/index.html" || die "uppladdning index.html"
curl -s -m 20 "$SITE/portal/" | grep -q "$JS" && ok "personalportalen pekar på den nya bundlen" || die "personalportalen pekar inte på $JS"
check_same "efter frontend"; ok "sajt, portal, niptonline och partner-API oförändrade"
junk="$(mk "find $PORTAL -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer i portalen" || bad "macOS-skräp: $junk"
junk="$(nk "find $NP_SE $NP_NO -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer på niptonline" || bad "macOS-skräp: $junk"
junk="$(mk "find $MPLUG -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer på MBP" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BKN (hemkatalogen på både niptonline- och MBP-servern)"
echo "Återställ med: tools/deploy-no-rapportsprak.sh rollback $BKN"
echo "Nästa: öppna en norsk order i portalen (språket syns i Från beställningen, Patient och Dr.Portal-brickans meny) och niptonline.se/no/kassa/, prova att gå vidare utan språk (ska stoppas) och sedan med språk. Lägg INTE en riktig order för att testa."

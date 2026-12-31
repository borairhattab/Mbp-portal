#!/bin/bash
# LANSERINGEN av norska sajten: flyttar den från byggadressen niptonline.se/no-ny/ till niptonline.se/no/.
#   - mappen public_html/no-ny -> public_html/no, adresserna i wp-config.php, .htaccess och databasen (bara no_-tabellerna)
#   - sökmotorerna släpps in (blog_public=1)
#   - de gamla dolda norska sidorna 109-111 på svenska installationen (/no/, /no/kassa/, /no/tack/) läggs i papperskorgen
# Rör inte svenska sajtens kod eller övriga tabeller. Vid fel (eller rollback) återställs allt från en backup.
#
#   NO_LAUNCH_CONFIRM=lansera tools/ship.sh tools/deploy-no-cutover.sh      (deploy kräver variabeln, annars stoppar skriptet)
#   tools/deploy-no-cutover.sh check | rollback <backupmapp>
# Förutsättning: byggsajten är klar (juridiska sidor, språkgranskning, testad kassa, ägarens OK). Kör därefter tools/deploy-se-norge-lansering.sh
# (flaggor, prisdöljning, /ar/) och tools/deploy-se-fnr-bort.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
NKEY="$HOME/.ssh/niptonline_portal"; NH="niptonline.se@ssh.simply.com"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
OLD="no-ny"; NEW="no"
SITE="https://minablodprover.se"; NIPT="https://niptonline.se"; API="$SITE/wp-json/mbp/v1"
SLUGS="nipt-pris slik-fungerer-det her-finner-du-oss kassa tack kontakt kjopsvilkar personvern cookie-policy vanlige-sporsmal om-oss om-nipt nipt-treffsikkerhet nipt-begrensninger nipt-barnets-kjonn nipt-tvillinger privat-nipt sammenlign-pakker pasientportalen nipt-process avslojande"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
nk()  { ssh -i "$NKEY" -o BatchMode=yes -o ConnectTimeout=30 "$NH" "$@"; }
nup() { scp -q -i "$NKEY" -o BatchMode=yes "$1" "$NH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }
guard() { local r i; for i in 1 2 3 4; do r="$(mbp_partner_guard)"; [ "$r" = "FEL(inget svar från servern)" ] || break; sleep 20; done; echo "$r"; }
# Svenska sajterna, portalen och partner-API:t (norska adresserna räknas inte med: de ändras med flit)
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "nipt_home=$(http $NIPT/)"; echo "en=$(http $NIPT/en/)"; echo "pris=$(http $NIPT/nipt-pris/)"
  echo "kassa=$(http $NIPT/kassa/)"; echo "tack=$(http $NIPT/tack/)"; echo "partner_guard=$(guard)"
}
WPCLI='$_SERVER["HTTP_HOST"]="niptonline.se"; $_SERVER["REQUEST_URI"]="/"; define("DISABLE_WP_CRON",true); require "wp-load.php"; if(!function_exists("w3tc_flush_url")) exit(3);'
flush() { nk "cd public_html && php -r '$WPCLI foreach([\"/no/\",\"/no/kassa/\",\"/no/tack/\",\"/\"] as \$u) w3tc_flush_url(home_url(\$u));'" >/dev/null 2>&1; }
pages_ok() { local base="$1" s c bp=0; for s in $SLUGS; do c="$(http "$base/$s/")"; [ "$c" = "200" ] || { bad "$base/$s/ svarar $c"; bp=1; }; done; return $bp; }

echo "== Förkontroller"
bash -n tools/no-install/remote-cutover.sh && ok "serverskriptet har giltig syntax" || fail_pre "syntaxfel i remote-cutover.sh"
nk "test -f public_html/$OLD/.mbp-no-install" && ok "$OLD finns (markör)" || fail_pre "$OLD saknas eller saknar markör"
nk "test ! -e public_html/$NEW" && ok "$NEW finns inte än" || fail_pre "public_html/$NEW finns redan"
P="$(nk "cd public_html && for i in 109 110 111; do echo \"\$i=\$(wp --skip-plugins --skip-themes post get \$i --field=post_name 2>/dev/null)/\$(wp --skip-plugins --skip-themes post get \$i --field=post_status 2>/dev/null)\"; done | tr '\n' ' '")"
[ "$P" = "109=no/publish 110=tack/publish 111=kassa/publish " ] && ok "gamla dolda sidorna 109-111 finns (no, tack, kassa, publicerade)" || fail_pre "oväntade sidor 109-111: '$P'"
ET="$(nk "cd public_html && wp --skip-plugins --skip-themes eval 'echo defined(\"EMPTY_TRASH_DAYS\")?EMPTY_TRASH_DAYS:\"-\";' 2>/dev/null")"
[ "${ET:-0}" != "0" ] && [ "$ET" != "-" ] && ok "papperskorgen är på ($ET dagar): sidorna raderas inte permanent" || fail_pre "papperskorgen är avstängd (EMPTY_TRASH_DAYS=$ET) – sidorna skulle raderas för alltid"
nk "command -v mysqldump >/dev/null && cd public_html/$OLD && wp --skip-plugins --skip-themes db tables --all-tables-with-prefix --format=csv | grep -q '^no_'" && ok "mysqldump finns och no_-tabellerna hittas" || fail_pre "kan inte exportera no_-tabellerna"
[ "$(nk "grep -oE \"define\\( 'WP_(HOME|SITEURL)', 'https://niptonline.se/no-ny' \\)\" public_html/$OLD/wp-config.php | wc -l | tr -d ' '")" = "2" ] && ok "wp-config.php har WP_HOME och WP_SITEURL på no-ny" || fail_pre "wp-config.php har inte förväntade adresser"
nk "test \"\$(cd public_html/$OLD && wp --skip-plugins --skip-themes option get blog_public)\" = 0" && ok "byggsajten är noindex (blog_public=0) före flytten" || fail_pre "blog_public är inte 0"
R="$(nk "cd public_html/$OLD && wp --skip-plugins --skip-themes search-replace 'https://niptonline.se/no-ny' 'https://niptonline.se/no' --all-tables-with-prefix --precise --dry-run --format=count 2>&1 | tail -1")"
ok "torrkörning av adressbytet: $R ersättningar (inget ändrat)"
FREE="$(nk "df -Pk public_html | awk 'NR==2{print int(\$4/1024)}'")"; [ "${FREE:-0}" -gt 1000 ] && ok "diskutrymme: $FREE MB" || fail_pre "för lite diskutrymme: $FREE"
pages_ok "$NIPT/$OLD" && ok "alla 21 undersidor + startsidan svarar 200 under /$OLD/" || fail_pre "undersidor under /$OLD/ svarar inte 200"
[ "$(http $NIPT/$OLD/)" = "200" ] && ok "startsidan $OLD svarar 200" || fail_pre "startsidan $OLD svarar inte 200"
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
for k in home=200 portal=200 packages_code=200 partner_guard=ok nipt_home=200 en=200 pris=200 kassa=200 tack=200; do echo "$BEFORE" | grep -qx "$k" || fail_pre "utgångsläget saknar $k"; done
echo "  (i dag svarar /no/ med gamla dolda sidan: $(http $NIPT/no/), /no/kassa/: $(http $NIPT/no/kassa/))"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har ändrats."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för lanseringen (läsläge, inget ändrat)."; echo "Deploy: NO_LAUNCH_CONFIRM=lansera tools/ship.sh tools/deploy-no-cutover.sh"; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/no-cutover-$TS"
rollback() {
  local b="$1"
  echo "== ÅTERSTÄLLER från $b"
  nk "bash $b/remote-cutover.sh cutback $b" 2>&1 | sed 's/^/  | /' || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $b"
  flush
  echo "  efter: nipt_home=$(http $NIPT/) kassa=$(http $NIPT/kassa/) no=$(http $NIPT/no/) no-ny=$(http $NIPT/$OLD/)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }
[ "${NO_LAUNCH_CONFIRM:-}" = "lansera" ] || { echo "STOPP: lanseringen kräver NO_LAUNCH_CONFIRM=lansera (ägarens uttryckliga OK). Inget har ändrats."; exit 1; }

echo "== Förbereder ($BK på niptonline)"
nk "mkdir -p $BK" && nup tools/no-install/remote-cutover.sh "$BK/remote-cutover.sh" || { echo "KUNDE INTE FÖRBEREDA – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "LANSERINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }

echo "== Flyttar norska sajten"
nk "bash $BK/remote-cutover.sh cutover $BK" 2>&1 | sed 's/^/  | /'
[ "${PIPESTATUS[0]}" = 0 ] || die "flytten på servern misslyckades"
flush; sleep 4

echo "== Efterkontroller"
A=""; for i in 1 2 3; do A="$(snap)"; [ "$A" = "$BEFORE" ] && break; sleep 6; done
[ "$A" = "$BEFORE" ] && ok "svenska sajterna, portalen, kassa, tack och partner-API oförändrade" || { echo "$A" | sed 's/^/  efter: /'; die "svaren skiljer från utgångsläget"; }
H="$(curl -s -m 30 $NIPT/no/)"
[ "$(http $NIPT/no/)" = "200" ] && ok "$NIPT/no/ svarar 200" || die "/no/ svarar inte 200"
echo "$H" | grep -q 'hreflang="nb-NO"' && ok "/no/ är den nya norska sajten" || die "/no/ visar inte den nya norska sajten"
echo "$H" | grep -qiE '<meta name=.robots. content=.[^>]*noindex' && die "/no/ är fortfarande noindex" || ok "/no/ är indexerbar"
echo "$H" | grep -q "NOK" && ok "NOK visas" || die "NOK saknas"
echo "$H" | grep -qE "[0-9] ?(SEK|kr)\b" && die "SEK-pris på norska startsidan" || ok "inga SEK-priser"
[ "$(echo "$H" | grep -c 'no-ny')" = "0" ] && ok "inga kvarvarande no-ny-adresser på startsidan" || die "no-ny finns kvar i startsidans HTML"
echo "$H" | grep -q '"cookie_path":"/no/"' && ok "Complianz-cookien gäller /no/" || bad "Complianz cookie_path är inte /no/ (kontrollera banner)"
pages_ok "$NIPT/$NEW" && ok "alla 21 undersidor svarar 200 under /no/" || die "undersida under /no/ svarar inte 200"
K="$(curl -s -m 30 $NIPT/no/kassa/)"
echo "$K" | grep -q 'niptco-sv-ack' && echo "$K" | grep -q 'js.stripe.com' && ok "norska kassan har varning/kryssruta och Stripe" || die "norska kassan ser fel ut"
echo "$K" | grep -q 'no-ny' && die "no-ny finns kvar i kassans HTML" || ok "kassan har inga no-ny-adresser"
[ "$(http $NIPT/$OLD/)" = "404" ] && ok "$NIPT/$OLD/ ger 404 (borta)" || die "$NIPT/$OLD/ svarar inte 404"
[ "$(nk "cd public_html/$NEW && wp --skip-plugins --skip-themes option get blog_public")" = "1" ] && ok "blog_public=1" || die "blog_public är inte 1"
for i in 109 110 111; do [ "$(nk "cd public_html && wp --skip-plugins --skip-themes post get $i --field=post_status")" = "trash" ] || die "sida $i ligger inte i papperskorgen"; done; ok "gamla sidorna 109-111 ligger i papperskorgen"
junk="$(nk "find public_html/$NEW -maxdepth 3 -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"

echo; echo "KLART. Norska sajten ligger nu på $NIPT/no/. Backup: $BK (niptonline)"
echo "Återställ med: tools/deploy-no-cutover.sh rollback $BK"
echo "Nästa: tools/ship.sh tools/deploy-se-norge-lansering.sh och tools/deploy-se-fnr-bort.sh."

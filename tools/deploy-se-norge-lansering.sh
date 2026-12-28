#!/bin/bash
# Driftsättning vid LANSERINGEN av norska sajten: svenska sajtens delar (niptonline.se).
#   - flaggor (svensk, norsk, brittisk) i språkväxlaren, norska flaggan leder till /no/
#   - norska IP-adresser ser inte SEK-priserna (geo-no.php), i stället en länk till norska sajten
#   - hreflang nb-NO, och arabiska sidan (/ar/) tas bort ur växlare och hreflang och sätts till utkast
# Tema niptonline: geo-no.php (ny), functions.php, style.css. Databasen: bara sidan med slug "ar" (publicerad -> utkast).
#
# KÖRS FÖRST NÄR /no/ ÄR DEN NYA NORSKA SAJTEN (se docs/niptonline-no-installation.md, lanseringsdagen). Skriptet vägrar annars.
#
#   tools/deploy-se-norge-lansering.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
NKEY="$HOME/.ssh/niptonline_portal"; NH="niptonline.se@ssh.simply.com"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
TH="public_html/wp-content/themes/niptonline"; LT="wordpress-theme/niptonline"
FILES="geo-no.php functions.php style.css"
SITE="https://minablodprover.se"; NIPT="https://niptonline.se"; API="$SITE/wp-json/mbp/v1"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
nk()  { ssh -i "$NKEY" -o BatchMode=yes -o ConnectTimeout=30 "$NH" "$@"; }
nup() { scp -q -i "$NKEY" -o BatchMode=yes "$1" "$NH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }
guard() { local r i; for i in 1 2 3 4; do r="$(mbp_partner_guard)"; [ "$r" = "FEL(inget svar från servern)" ] || break; sleep 20; done; echo "$r"; }
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "nipt_home=$(http $NIPT/)"; echo "en=$(http $NIPT/en/)"; echo "pris=$(http $NIPT/nipt-pris/)"
  echo "kassa=$(http $NIPT/kassa/)"; echo "tack=$(http $NIPT/tack/)"; echo "no=$(http $NIPT/no/)"; echo "partner_guard=$(guard)"
}
WPCLI='$_SERVER["HTTP_HOST"]="niptonline.se"; $_SERVER["REQUEST_URI"]="/"; define("DISABLE_WP_CRON",true); require "wp-load.php"; if(!function_exists("w3tc_flush_url")) exit(3);'
flush() { nk "cd public_html && php -r '$WPCLI foreach([\"/\",\"/en/\",\"/nipt-pris/\",\"/ar/\"] as \$u) w3tc_flush_url(home_url(\$u));'" >/dev/null 2>&1; }
page() { curl -s -m 25 "$1"; }

echo "== Förkontroller (lokalt)"
for x in $FILES tools/no-install/se-price-filter-check.php; do [ -f "$x" ] || [ -f "$LT/$x" ] || fail_pre "saknas lokalt: $x"; done
PHPB="$(command -v php || echo /opt/homebrew/bin/php)"
for x in $FILES; do case "$x" in *.php) "$PHPB" -l "$LT/$x" >/dev/null 2>&1 && ok "php -l $x" || fail_pre "php -l $x";; esac; done
LASTLIVE="$(git tag --list 'live-*' --sort=-creatordate | head -1)"
DIFF="$(git diff --name-only "$LASTLIVE" HEAD -- wordpress-theme/niptonline | sort | tr '\n' ' ')"
WANT="$(for x in $FILES; do echo "$LT/$x"; done | sort | tr '\n' ' ')"
[ "$DIFF" = "$WANT" ] && ok "bara de tre avsedda temafilerna skiljer mot live" || fail_pre "andra temafiler än de avsedda skiljer mot live: $DIFF"

echo "== Förkontroller (servern, bara läsning)"
# 1. Norska sajten måste redan ligga på /no/ (annars pekar norska flaggan och prislänken mot fel sida)
NOH="$(page $NIPT/no/)"
echo "$NOH" | grep -q 'hreflang="nb-NO"' && ok "/no/ är den nya norska sajten (hreflang nb-NO finns)" || fail_pre "/no/ är inte den nya norska sajten än – kör bara det här skriptet vid lanseringen"
echo "$NOH" | grep -qiE '<meta name=.robots. content=.[^>]*noindex' && fail_pre "/no/ är fortfarande noindex (blog_public=0) – lanseringen är inte klar"
[ "$(http $NIPT/no/kassa/)" = "200" ] && ok "/no/kassa/ svarar 200" || fail_pre "/no/kassa/ svarar inte 200"
# 2. Sidcachen måste vara av: svaret beror på besökarens land
S1="$(page $NIPT/nipt-pris/ | grep -oE 'Served from: [^<]*' | head -1)"; sleep 3; S2="$(page $NIPT/nipt-pris/ | grep -oE 'Served from: [^<]*' | head -1)"
[ -n "$S1" ] && [ "$S1" != "$S2" ] && ok "W3TC-sidcachen är av (tidsstämpeln ändras mellan anrop)" || fail_pre "sidcachen verkar vara PÅ (tidsstämpel '$S1' / '$S2'): landsberoende svar får inte cachas"
# 3. IP Location Block och landsuppslag
GEO="$(nk "cd public_html && wp --skip-themes eval 'echo (class_exists(\"IP_Location_Block\")?IP_Location_Block::get_geolocation(\"84.208.20.110\")[\"code\"]:\"saknas\").\"/\".IP_Location_Block::get_geolocation(\"81.228.8.1\")[\"code\"];' 2>/dev/null")"
[ "$GEO" = "NO/SE" ] && ok "landsuppslaget fungerar (norsk IP -> NO, svensk -> SE)" || fail_pre "landsuppslaget fungerar inte: '$GEO'"
AR_ID="$(nk "cd public_html && wp --skip-plugins --skip-themes post list --post_type=page --name=ar --post_status=any --field=ID 2>/dev/null | head -1")"
AR_ST="$(nk "cd public_html && wp --skip-plugins --skip-themes post get ${AR_ID:-0} --field=post_status 2>/dev/null")"
[ -n "$AR_ID" ] && ok "arabiska sidan hittad (id $AR_ID, status $AR_ST)" || echo "  obs   ingen sida med slug ar (inget att avpublicera)"
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
for k in home=200 portal=200 packages_code=200 partner_guard=ok nipt_home=200 en=200 pris=200 kassa=200 tack=200 no=200; do echo "$BEFORE" | grep -qx "$k" || fail_pre "utgångsläget saknar $k"; done
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget ändrat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/se-norge-$TS"
rollback() {
  local b="$1"
  echo "== ÅTERSTÄLLER från $b"
  for x in functions.php style.css; do nk "cp -p $b/$x $TH/$x" && echo "  återställt: $x" || echo "  ÅTERSTÄLLNINGEN AV $x MISSLYCKADES – backup: $b"; done
  nk "test -f $b/geo-no.php.absent && rm -f $TH/geo-no.php && echo '  geo-no.php borttagen (fanns inte före)'" || true
  nk "test -f $b/ar-status.txt && cd public_html && wp --skip-plugins --skip-themes post update \$(cut -d: -f1 ../$b/ar-status.txt) --post_status=\$(cut -d: -f2 ../$b/ar-status.txt) >/dev/null 2>&1 && echo '  /ar/: status återställd'" || true
  flush
  echo "  efter: nipt_home=$(http $NIPT/) en=$(http $NIPT/en/) pris=$(http $NIPT/nipt-pris/) kassa=$(http $NIPT/kassa/) no=$(http $NIPT/no/)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK på niptonline)"
nk "mkdir -p $BK && cp -p $TH/functions.php $TH/style.css $BK/ && { test -f $TH/geo-no.php && cp -p $TH/geo-no.php $BK/ || touch $BK/geo-no.php.absent; } && { test -n '$AR_ID' && echo '$AR_ID:$AR_ST' > $BK/ar-status.txt || true; } && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }

echo "== Temafiler"
for x in $FILES; do
  nup "$LT/$x" "$TH/$x.ny" || die "uppladdning av $x"
  case "$x" in *.php) nk "php -l $TH/$x.ny >/dev/null" || die "php -l $x";; esac
  [ "$(nk "md5sum $TH/$x.ny | cut -c1-32")" = "$(md5s < $LT/$x)" ] && ok "uppladdad: $x (md5 stämmer)" || die "$x skadad vid uppladdning"
done
# geo-no.php måste ligga på plats innan functions.php (som kräver den) byts
nk "chmod 644 $TH/geo-no.php.ny && mv $TH/geo-no.php.ny $TH/geo-no.php && chmod 644 $TH/functions.php.ny $TH/style.css.ny && mv $TH/functions.php.ny $TH/functions.php && mv $TH/style.css.ny $TH/style.css" || die "filbytet"
ok "tre filer bytta"
if [ -n "$AR_ID" ] && [ "$AR_ST" = "publish" ]; then
  nk "cd public_html && wp --skip-plugins --skip-themes post update $AR_ID --post_status=draft >/dev/null" && ok "/ar/ satt till utkast" || die "kunde inte avpublicera /ar/"
fi
flush; sleep 4

echo "== Efterkontroller"
A=""; for i in 1 2 3; do A="$(snap)"; [ "$A" = "$BEFORE" ] && break; sleep 6; done
[ "$A" = "$BEFORE" ] && ok "sajt, portal, kassa, tack, partner-API och norska sajten svarar som före" || { echo "$A" | sed 's/^/  efter: /'; die "svaren skiljer från utgångsläget"; }
H="$(page $NIPT/)"; HE="$(page $NIPT/en/)"
[ "$(echo "$H" | grep -o 'nipt-lang-flag' | wc -l)" -ge 3 ] && ok "startsidan har tre flaggor i växlaren" || die "flaggorna saknas"
echo "$H" | grep -q 'href="https://niptonline.se/no/"' && ok "norska flaggan leder till /no/" || die "norska flaggan leder inte till /no/"
echo "$H$HE" | grep -q 'hreflang="ar"' && die "hreflang ar finns kvar" || ok "ingen hreflang för arabiska"
echo "$H" | grep -q 'hreflang="nb-NO"' && ok "hreflang nb-NO finns" || die "hreflang nb-NO saknas"
echo "$H" | grep -q 'nipt-no-bar' && die "norska rutan visas för svensk besökare" || ok "svensk besökare ser inga ändringar i priser/ruta"
echo "$(page $NIPT/nipt-pris/)" | grep -q "4 290" && ok "svenska priserna syns som förut (svensk IP)" || die "svenska priserna saknas för svensk besökare"
[ "$(http $NIPT/ar/)" = "404" ] && ok "/ar/ ger 404" || { [ -z "$AR_ID" ] && ok "(ingen /ar/-sida)" || die "/ar/ svarar inte 404 (status $(http $NIPT/ar/))"; }
# Prisfiltret på riktiga sidor med riktig kod på servern: kör filtret på färsk HTML som om besökaren vore norsk
nup tools/no-install/se-price-filter-check.php "$BK/se-price-filter-check.php" || die "uppladdning av filterkontrollen"
for u in / /nipt-pris/ /en/; do
  page "$NIPT$u" > /tmp/mbp-se-norge-page.html
  scp -q -i "$NKEY" -o BatchMode=yes /tmp/mbp-se-norge-page.html "$NH:$BK/page.html"
  R="$(nk "cd public_html && wp --skip-themes eval-file ../$BK/se-price-filter-check.php ../$BK/page.html 2>&1 | tail -1")"
  case "$R" in borta*) ok "prisfiltret (som norsk besökare) tar bort priserna på $u ($R länkar)";; *) die "prisfiltret fungerar inte på $u: '$R'";; esac
done
rm -f /tmp/mbp-se-norge-page.html
junk="$(nk "find $TH -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK (niptonline)"
echo "Återställ med: tools/deploy-se-norge-lansering.sh rollback $BK"

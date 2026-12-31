#!/bin/bash
# Driftsättning: svenska sajten för norska besökare. Hela meningar i stället för "kostar från se norske priser",
# title/meta utan halva fraser och paketkortens "pris" som liten länk i stället för stor serifsiffra.
# Tre temafiler: geo-no.php (omskrivningsreglerna), style.css, functions.php (temaversion 1.38.9). Ingen databas, inga plugins.
#
#   tools/deploy-se-no-prisfilter.sh check | deploy | rollback <tidsstämpel>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
MODE="${1:-check}"
NKEY="$HOME/.ssh/niptonline_portal"; NH="niptonline.se@ssh.simply.com"
NIPT="https://niptonline.se"
TH="public_html/wp-content/themes/niptonline"; LT="wordpress-theme/niptonline"
PHPB="$(command -v php || echo /opt/homebrew/bin/php)"
nk()  { ssh -i "$NKEY" -o BatchMode=yes -o ConnectTimeout=30 "$NH" "$@"; }
nup() { scp -q -i "$NKEY" -o BatchMode=yes "$1" "$NH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
page() { curl -s -m 25 -H "Cache-Control: no-cache" "$1?cb=$(date +%s)$RANDOM"; }
WPCLI='$_SERVER["HTTP_HOST"]="niptonline.se"; $_SERVER["REQUEST_URI"]="/"; define("DISABLE_WP_CRON",true); require "wp-load.php"; if(!function_exists("w3tc_flush_url")) exit(3);'
can_flush() { nk "cd public_html && php -r '$WPCLI'" >/dev/null 2>&1; }
flush() { nk "cd public_html && php -r '$WPCLI w3tc_flush_url(home_url(\"/\")); w3tc_flush_url(home_url(\"/en/\"));'" >/dev/null 2>&1; }
snap() { echo "home=$(http $NIPT/)"; echo "privat=$(http $NIPT/privat-nipt/)"; echo "kassa=$(http $NIPT/kassa/)"; echo "tack=$(http $NIPT/tack/)"; echo "policy=$(http $NIPT/integritetspolicy/)"; echo "cookie=$(http $NIPT/cookie-policy/)"; echo "nokassa=$(http $NIPT/no/kassa/)"; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
for f in geo-no.php style.css functions.php; do [ -f "$LT/$f" ] && ok "finns lokalt: $f" || fail_pre "saknas lokalt: $f"; done
[ -f tools/no-install/se-price-phrase-check.php ] && ok "serverkontrollen finns lokalt" || fail_pre "tools/no-install/se-price-phrase-check.php saknas"
for f in geo-no.php functions.php; do "$PHPB" -l "$LT/$f" >/dev/null 2>&1 && ok "php -l lokalt: $f" || fail_pre "php -l misslyckades lokalt: $f"; done
grep -q "NIPT_THEME_VERSION', '1.38.9'" "$LT/functions.php" && ok "temaversion 1.38.9 lokalt" || fail_pre "temaversionen är inte 1.38.9 lokalt"
grep -q "niptonline_no_price_phrases" "$LT/geo-no.php" && ok "omskrivningsreglerna finns lokalt" || fail_pre "omskrivningsreglerna saknas lokalt"
nk "grep -q \"NIPT_THEME_VERSION', '1.38.8'\" $TH/functions.php" && ok "servern kör temaversion 1.38.8 (förväntat)" || fail_pre "servern kör inte 1.38.8"
nk "grep -q niptonline_no_price_phrases $TH/geo-no.php" && fail_pre "servern har redan omskrivningsreglerna" || ok "servern har inte reglerna ännu"
for u in /vanliga-fragor/ /privat-nipt/ /nipt-boras/ /en/ /nipt-pris/; do [ "$(http $NIPT$u)" = "200" ] && ok "kontrollsidan finns: $u" || fail_pre "kontrollsidan saknas: $u"; done
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
[ "$(echo "$BEFORE" | grep -c '=200')" = "7" ] && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
can_flush && ok "sidans cache kan rensas" || fail_pre "kan inte rensa W3 Total Cache på servern"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/se-no-prisfilter-$TS"
rollback() {
  local b="mbp-backups/se-no-prisfilter-$1"
  echo "== ÅTERSTÄLLER från $1"
  nk "cp -p $b/functions.php $TH/functions.php && cp -p $b/style.css $TH/style.css && cp -p $b/geo-no.php $TH/geo-no.php" && echo "  återställt: functions.php, style.css, geo-no.php" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $b"
  flush && echo "  cachen rensad" || echo "  CACHEN KUNDE INTE RENSAS"
  echo "  efter: home=$(http $NIPT/) kassa=$(http $NIPT/kassa/)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange tidsstämpel}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup (mapp $BK i hemkatalogen)"
nk "mkdir -p $BK && cp -p $TH/functions.php $BK/functions.php && cp -p $TH/style.css $BK/style.css && cp -p $TH/geo-no.php $BK/geo-no.php && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$TS"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
echo "== Temafiler (geo-no.php och style.css först, sedan functions.php)"
nup "$LT/geo-no.php" "$TH/geo-no.php" || die "uppladdning geo-no.php"
nk "php -l $TH/geo-no.php" >/dev/null || die "php -l geo-no.php"
nup "$LT/style.css" "$TH/style.css" || die "uppladdning style.css"
nup "$LT/functions.php" "$TH/functions.php" || die "uppladdning functions.php"
nk "php -l $TH/functions.php" >/dev/null || die "php -l functions.php"
ok "uppladdade och lintade"
sleep 3; flush || die "kunde inte rensa sidans cache"
A="$(snap)"; [ "$A" = "$BEFORE" ] || { echo "$A" | sed 's/^/  efter: /'; sleep 8; A="$(snap)"; }
[ "$A" = "$BEFORE" ] && ok "alla sidor svarar som före" || { echo "$A" | sed 's/^/  efter: /'; die "svaren skiljer från utgångsläget"; }
n=0; T=""; until T="$(page "$NIPT/")"; echo "$T" | grep -q 'style.css?ver=1.38.9'; do n=$((n+1)); [ $n -ge 8 ] && die "startsidan visar inte nya temaversionen efter 70 s"; echo "  (försök $n: gamla versionen syns ännu, väntar 10 s)"; sleep 10; done
ok "startsidan länkar style.css?ver=1.38.9"
echo "$T" | grep -q 'nipt-no-bar' && die "norska rutan visas för svensk besökare" || ok "svensk besökare ser ingen norsk ruta"
page "$NIPT/nipt-pris/" | grep -q "4 290" && ok "svenska priserna syns som förut (svensk IP)" || die "svenska priserna saknas för svensk besökare"
CSS="$(curl -s -m 25 "$NIPT/wp-content/themes/niptonline/style.css?ver=1.38.9&cb=$RANDOM")"
echo "$CSS" | grep -q "tier-price .nipt-no-pris" && ok "nya CSS-reglerna serveras" || die "nya CSS-reglerna serveras inte"
echo "== Prisfiltret med riktig kod på servern, som norsk besökare"
nup tools/no-install/se-price-phrase-check.php "$BK/se-price-phrase-check.php" || die "uppladdning av filterkontrollen"
for u in / /nipt-pris/ /vanliga-fragor/ /privat-nipt/ /nipt-boras/ /en/; do
  page "$NIPT$u" > /tmp/mbp-se-prisfilter-page.html
  scp -q -i "$NKEY" -o BatchMode=yes /tmp/mbp-se-prisfilter-page.html "$NH:$BK/page.html"
  R="$(nk "cd public_html && wp eval-file ../$BK/se-price-phrase-check.php ../$BK/page.html 2>&1 | tail -1")"
  case "$R" in ok*) ok "$u ($R länkar, inga halva meningar)";; *) rm -f /tmp/mbp-se-prisfilter-page.html; die "prisfiltret ger halva meningar på $u: '$R'";; esac
done
rm -f /tmp/mbp-se-prisfilter-page.html
echo; echo "KLART. Backup-tidsstämpel: $TS   (återställ med: tools/deploy-se-no-prisfilter.sh rollback $TS)"

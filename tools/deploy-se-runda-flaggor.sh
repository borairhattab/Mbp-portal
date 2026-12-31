#!/bin/bash
# Driftsättning: runda flaggor i språkväxlaren på niptonline.se (förslag A, godkänt av ägaren 2026-12-31).
# Två temafiler: style.css (runda flaggor, rosa ring på aktuellt språk) och functions.php (SVG 22x22, temaversion 1.38.8
# så att webbläsare hämtar ny CSS). Ingen databas, inga plugins, norska temat orört.
#
#   tools/deploy-se-runda-flaggor.sh check | deploy | rollback <tidsstämpel>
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
for f in style.css functions.php; do [ -f "$LT/$f" ] && ok "finns lokalt: $f" || fail_pre "saknas lokalt: $f"; done
"$PHPB" -l "$LT/functions.php" >/dev/null 2>&1 && ok "php -l functions.php lokalt" || fail_pre "php -l functions.php misslyckades lokalt"
grep -q "NIPT_THEME_VERSION', '1.38.8'" "$LT/functions.php" && ok "temaversion 1.38.8 lokalt" || fail_pre "temaversionen är inte höjd lokalt"
grep -q 'width="22" height="22" viewBox' "$LT/functions.php" && ok "runda SVG-mått lokalt" || fail_pre "SVG-måtten saknas lokalt"
nk "grep -q \"NIPT_THEME_VERSION', '1.38.7'\" $TH/functions.php" && ok "servern kör temaversion 1.38.7 (förväntat)" || fail_pre "servern kör inte 1.38.7"
nk "grep -q 'width=\"20\" height=\"13\"' $TH/functions.php" && ok "servern har de gamla flaggorna" || fail_pre "servern har inte de gamla flaggorna (redan driftsatt?)"
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
[ "$(echo "$BEFORE" | grep -c '=200')" = "7" ] && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
can_flush && ok "sidans cache kan rensas" || fail_pre "kan inte rensa W3 Total Cache på servern"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/se-runda-flaggor-$TS"
rollback() {
  local b="mbp-backups/se-runda-flaggor-$1"
  echo "== ÅTERSTÄLLER från $1"
  nk "cp -p $b/functions.php $TH/functions.php && cp -p $b/style.css $TH/style.css" && echo "  återställt: functions.php, style.css" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $b"
  flush && echo "  cachen rensad" || echo "  CACHEN KUNDE INTE RENSAS"
  echo "  efter: home=$(http $NIPT/) kassa=$(http $NIPT/kassa/)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange tidsstämpel}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup (mapp $BK i hemkatalogen)"
nk "mkdir -p $BK && cp -p $TH/functions.php $BK/functions.php && cp -p $TH/style.css $BK/style.css && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$TS"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
echo "== Temafiler (style.css först, sedan functions.php)"
nup "$LT/style.css" "$TH/style.css" || die "uppladdning style.css"
nup "$LT/functions.php" "$TH/functions.php" || die "uppladdning functions.php"
nk "php -l $TH/functions.php" >/dev/null || die "php -l functions.php"
ok "uppladdade och lintade"
sleep 3; flush || die "kunde inte rensa sidans cache"
A="$(snap)"; [ "$A" = "$BEFORE" ] || { echo "$A" | sed 's/^/  efter: /'; sleep 8; A="$(snap)"; }
[ "$A" = "$BEFORE" ] && ok "alla sidor svarar som före" || { echo "$A" | sed 's/^/  efter: /'; die "svaren skiljer från utgångsläget"; }
n=0; T=""; until T="$(page "$NIPT/")"; echo "$T" | grep -q 'style.css?ver=1.38.8'; do n=$((n+1)); [ $n -ge 8 ] && die "startsidan visar inte nya temaversionen efter 70 s"; echo "  (försök $n: gamla versionen syns ännu, väntar 10 s)"; sleep 10; done
ok "startsidan länkar style.css?ver=1.38.8"
echo "$T" | grep -q 'nipt-lang-badge' && ok "språkväxlaren finns" || die "språkväxlaren saknas"
[ "$(echo "$T" | grep -o '<svg width="22" height="22"' | wc -l | tr -d ' ')" -ge 3 ] && ok "tre runda flaggor på startsidan" || die "färre än tre runda flaggor på startsidan"
echo "$T" | grep -q 'width="20" height="13"' && die "gamla flaggmåtten finns kvar" || ok "inga gamla flaggor"
CSS="$(curl -s -m 25 "$NIPT/wp-content/themes/niptonline/style.css?ver=1.38.8&cb=$RANDOM")"
echo "$CSS" | grep -q "nipt-lang-flag.active{opacity:1;background:none;box-shadow:0 0 0 2px var(--rose)" && ok "nya CSS-reglerna serveras" || die "nya CSS-reglerna serveras inte"
EN="$(page "$NIPT/en/")"; echo "$EN" | grep -q 'width="22" height="22"' && ok "engelska sidan har runda flaggor" || die "engelska sidan saknar runda flaggor"
echo; echo "KLART. Backup-tidsstämpel: $TS   (återställ med: tools/deploy-se-runda-flaggor.sh rollback $TS)"

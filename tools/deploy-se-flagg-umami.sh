#!/bin/bash
# Driftsättning: klick på en språkflagga i svenska headern loggas i Umami som händelsen "sprakbyte" (fran, till, sida).
# En temafil: functions.php. Ingen databas, inga plugins, ingen CSS (temaversionen oförändrad).
#
#   tools/deploy-se-flagg-umami.sh check | deploy | rollback <tidsstämpel>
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
[ -f "$LT/functions.php" ] && ok "finns lokalt: functions.php" || fail_pre "saknas lokalt: functions.php"
"$PHPB" -l "$LT/functions.php" >/dev/null 2>&1 && ok "php -l functions.php lokalt" || fail_pre "php -l functions.php misslyckades lokalt"
grep -q "niptonline_umami_attrs( 'sprakbyte'" "$LT/functions.php" && ok "händelsen finns lokalt" || fail_pre "händelsen saknas lokalt"
nk "grep -q sprakbyte $TH/functions.php" && fail_pre "servern har redan händelsen" || ok "servern har inte händelsen ännu"
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
[ "$(echo "$BEFORE" | grep -c '=200')" = "7" ] && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
can_flush && ok "sidans cache kan rensas" || fail_pre "kan inte rensa W3 Total Cache på servern"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/se-flagg-umami-$TS"
rollback() {
  local b="mbp-backups/se-flagg-umami-$1"
  echo "== ÅTERSTÄLLER från $1"
  nk "cp -p $b/functions.php $TH/functions.php" && echo "  återställt: functions.php" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $b"
  flush && echo "  cachen rensad" || echo "  CACHEN KUNDE INTE RENSAS"
  echo "  efter: home=$(http $NIPT/) kassa=$(http $NIPT/kassa/)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange tidsstämpel}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup (mapp $BK i hemkatalogen)"
nk "mkdir -p $BK && cp -p $TH/functions.php $BK/functions.php && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$TS"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
echo "== Temafil (functions.php)"
nup "$LT/functions.php" "$TH/functions.php" || die "uppladdning functions.php"
nk "php -l $TH/functions.php" >/dev/null || die "php -l functions.php"
ok "uppladdad och lintad"
sleep 3; flush || die "kunde inte rensa sidans cache"
A="$(snap)"; [ "$A" = "$BEFORE" ] || { echo "$A" | sed 's/^/  efter: /'; sleep 8; A="$(snap)"; }
[ "$A" = "$BEFORE" ] && ok "alla sidor svarar som före" || { echo "$A" | sed 's/^/  efter: /'; die "svaren skiljer från utgångsläget"; }
n=0; T=""; until T="$(page "$NIPT/")"; echo "$T" | grep -q 'data-umami-event="sprakbyte"'; do n=$((n+1)); [ $n -ge 8 ] && die "startsidan har inte händelsen efter 70 s"; echo "  (försök $n: händelsen syns ännu inte, väntar 10 s)"; sleep 10; done
ok "startsidan har händelsen"
[ "$(echo "$T" | grep -o 'data-umami-event="sprakbyte"' | wc -l | tr -d ' ')" = "2" ] && ok "två flaggor med händelse (norska och engelska)" || die "fel antal flaggor med händelse på startsidan"
echo "$T" | grep -q 'data-umami-event-till="no"' && ok "norska flaggan loggar till=no" || die "norska flaggan saknar till=no"
echo "$T" | grep -q 'data-umami-event-till="en"' && ok "engelska flaggan loggar till=en" || die "engelska flaggan saknar till=en"
echo "$T" | grep -q 'nipt-no-bar' && die "norska rutan visas för svensk besökare" || ok "svensk besökare ser ingen norsk ruta"
echo "$T" | grep -q 'data-website-id="e8058c0a-b7b2-4688-8029-f53c2d4ed3c1"' && ok "Umami-id oförändrat" || die "Umami-id saknas eller ändrat"
EN="$(page "$NIPT/en/")"; [ "$(echo "$EN" | grep -o 'data-umami-event="sprakbyte"' | wc -l | tr -d ' ')" = "2" ] && ok "engelska sidan: två flaggor med händelse (svenska och norska)" || die "engelska sidan har fel antal händelser"
page "$NIPT/nipt-pris/" | grep -q "4 290" && ok "svenska priserna syns som förut" || die "svenska priserna saknas"
echo; echo "KLART. Backup-tidsstämpel: $TS   (återställ med: tools/deploy-se-flagg-umami.sh rollback $TS)"

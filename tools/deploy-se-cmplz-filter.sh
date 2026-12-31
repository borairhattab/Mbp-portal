#!/bin/bash
# Driftsättning: svenska temat på niptonline.se får ett filter som rättar engelska rester på cookie-sidan
# ("Consent to service" -> "Samtycke till tjänsten", datum "oktober 12, 2026" -> "12 oktober 2026", "maps display").
# Två temafiler: ny cmplz-fixes.php och functions.php (en require-rad). Ingen databas, inga plugins.
#
#   tools/deploy-se-cmplz-filter.sh check | deploy | rollback <tidsstämpel>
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
flush() { nk "cd public_html && php -r '$WPCLI w3tc_flush_url(home_url(\"/cookie-policy/\"));'" >/dev/null 2>&1; }
snap() { echo "home=$(http $NIPT/)"; echo "privat=$(http $NIPT/privat-nipt/)"; echo "kassa=$(http $NIPT/kassa/)"; echo "tack=$(http $NIPT/tack/)"; echo "policy=$(http $NIPT/integritetspolicy/)"; echo "cookie=$(http $NIPT/cookie-policy/)"; echo "nokassa=$(http $NIPT/no/kassa/)"; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
for f in cmplz-fixes.php functions.php; do [ -f "$LT/$f" ] && "$PHPB" -l "$LT/$f" >/dev/null 2>&1 && ok "finns och lintar lokalt: $f" || fail_pre "saknas eller php -l fel lokalt: $f"; done
grep -q "cmplz-fixes.php" "$LT/functions.php" && ok "functions.php kräver cmplz-fixes.php" || fail_pre "require-raden saknas i functions.php"
nk "test ! -e $TH/cmplz-fixes.php" && ok "cmplz-fixes.php finns inte på servern ännu" || fail_pre "cmplz-fixes.php finns redan på servern"
nk "grep -q cmplz-fixes $TH/functions.php" && fail_pre "functions.php på servern kräver redan filen" || ok "functions.php på servern är utan require-raden"
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
[ "$(echo "$BEFORE" | grep -c '=200')" = "7" ] && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
page "$NIPT/cookie-policy/" | grep -q "Consent to service" && ok "cookie-sidan visar engelska raderna i dag" || fail_pre "cookie-sidan visar inte 'Consent to service' (redan åtgärdat?)"
can_flush && ok "sidans cache kan rensas" || fail_pre "kan inte rensa W3 Total Cache på servern"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/se-cmplz-filter-$TS"
rollback() {
  local b="mbp-backups/se-cmplz-filter-$1"
  echo "== ÅTERSTÄLLER från $1"
  nk "cp -p $b/functions.php $TH/functions.php && rm -f $TH/cmplz-fixes.php" && echo "  återställt: functions.php, cmplz-fixes.php borttagen" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $b"
  flush && echo "  cachen rensad" || echo "  CACHEN KUNDE INTE RENSAS"
  echo "  efter: home=$(http $NIPT/) kassa=$(http $NIPT/kassa/) cookie=$(http $NIPT/cookie-policy/)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange tidsstämpel}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup (mapp $BK i hemkatalogen)"
nk "mkdir -p $BK && cp -p $TH/functions.php $BK/functions.php && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$TS"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
echo "== Temafiler (cmplz-fixes.php först, sedan functions.php som läser in den)"
nup "$LT/cmplz-fixes.php" "$TH/cmplz-fixes.php" || die "uppladdning cmplz-fixes.php"
nk "php -l $TH/cmplz-fixes.php" >/dev/null || die "php -l cmplz-fixes.php"
nup "$LT/functions.php" "$TH/functions.php" || die "uppladdning functions.php"
nk "php -l $TH/functions.php" >/dev/null || die "php -l functions.php"
ok "uppladdade och lintade"
sleep 3; flush || die "kunde inte rensa sidans cache"
A="$(snap)"; [ "$A" = "$BEFORE" ] || { echo "$A" | sed 's/^/  efter: /'; sleep 8; A="$(snap)"; }
[ "$A" = "$BEFORE" ] && ok "alla sidor svarar som före" || { echo "$A" | sed 's/^/  efter: /'; die "svaren skiljer från utgångsläget"; }
n=0; T=""; until T="$(page "$NIPT/cookie-policy/")"; ! echo "$T" | grep -q "Consent to service"; do n=$((n+1)); [ $n -ge 8 ] && die "cookie-sidan visar fortfarande engelska raderna efter 70 s"; echo "  (försök $n: engelska raderna syns ännu, väntar 10 s)"; sleep 10; done
echo "$T" | grep -q "Samtycke till tjänsten wordpress" && ok "'Samtycke till tjänsten' visas" || die "ersättningen syns inte"
echo "$T" | grep -q "Vi använder Google Maps för att visa kartor" && ok "Google Maps-raden rättad" || die "Google Maps-raden är inte rättad"
echo "$T" | grep -qE "(januari|februari|mars|april|maj|juni|juli|augusti|september|oktober|november|december) [0-9]{1,2}, 20[0-9]{2}" && die "datum i engelsk ordning finns kvar" || ok "datumen står i svensk ordning"
for s in niptco_gclid niptco_pkg "NIPT Online" "__stripe_mid" "Google Maps API" "wp-settings-"; do echo "$T" | grep -q "$s" && ok "'$s' finns kvar" || die "'$s' saknas på sidan"; done
echo "$T" | grep -q "väntar på utredning" && die "platshållaren är tillbaka" || ok "inga platshållare"
echo; echo "KLART. Backup-tidsstämpel: $TS   (återställ med: tools/deploy-se-cmplz-filter.sh rollback $TS)"

#!/bin/bash
# Driftsättning: ett ord i integritetspolicyns punkt 7 på niptonline.se ("anonymiseras" -> "avidentifieras").
# Bara en temafil (page-integritetspolicy.php). Ingen databas, inga plugins.
#
#   tools/deploy-se-avidentifieras.sh check | deploy | rollback <tidsstämpel>
# Körs via tools/deploy-avidentifieras.sh (tillsammans med norska temat) och tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
MODE="${1:-check}"
NKEY="$HOME/.ssh/niptonline_portal"; NH="niptonline.se@ssh.simply.com"
NIPT="https://niptonline.se"
TH="public_html/wp-content/themes/niptonline"; LT="wordpress-theme/niptonline"
F="page-integritetspolicy.php"
PHPB="$(command -v php || echo /opt/homebrew/bin/php)"
nk()  { ssh -i "$NKEY" -o BatchMode=yes -o ConnectTimeout=30 "$NH" "$@"; }
nup() { scp -q -i "$NKEY" -o BatchMode=yes "$1" "$NH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
page() { curl -s -m 20 -H "Cache-Control: no-cache" "$1?cb=$(date +%s)$RANDOM"; }
WPCLI='$_SERVER["HTTP_HOST"]="niptonline.se"; $_SERVER["REQUEST_URI"]="/"; define("DISABLE_WP_CRON",true); require "wp-load.php"; if(!function_exists("w3tc_flush_url")) exit(3);'
can_flush() { nk "cd public_html && php -r '$WPCLI'" >/dev/null 2>&1; }
flush() { nk "cd public_html && php -r '$WPCLI w3tc_flush_url(home_url(\"/integritetspolicy/\"));'" >/dev/null 2>&1; }
snap() { echo "home=$(http $NIPT/)"; echo "privat=$(http $NIPT/privat-nipt/)"; echo "kassa=$(http $NIPT/kassa/)"; echo "policy=$(http $NIPT/integritetspolicy/)"; echo "villkor=$(http $NIPT/kopvillkor/)"; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller (svenska temat)"
[ -f "$LT/$F" ] && ok "finns lokalt: $F" || fail_pre "saknas lokalt: $F"
grep -q "och avidentifieras därefter" "$LT/$F" && ok "nya ordet finns lokalt" || fail_pre "nya ordet saknas lokalt"
grep -q "och anonymiseras därefter" "$LT/$F" && fail_pre "gamla ordet finns kvar lokalt" || ok "gamla ordet är borta lokalt"
"$PHPB" -l "$LT/$F" >/dev/null 2>&1 && ok "php -l lokalt" || fail_pre "php -l misslyckades lokalt"
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
[ "$(echo "$BEFORE" | grep -c '=200')" = "5" ] && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
page "$NIPT/integritetspolicy/" | grep -q "och anonymiseras därefter" && ok "live visar gamla ordet i dag" || fail_pre "live visar inte gamla ordet (redan driftsatt?)"
can_flush && ok "sidans cache kan rensas" || fail_pre "kan inte rensa W3 Total Cache på servern"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/se-avidentifieras-$TS"
rollback() {
  local b="mbp-backups/se-avidentifieras-$1"
  echo "== ÅTERSTÄLLER från $1"
  nk "cp -p $b/$F $TH/$F" && echo "  återställt: $F" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $b"
  flush && echo "  cachen rensad" || echo "  CACHEN KUNDE INTE RENSAS"
  echo "  efter: home=$(http $NIPT/) policy=$(http $NIPT/integritetspolicy/)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange tidsstämpel}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup (mapp $BK i hemkatalogen)"
nk "mkdir -p $BK && cp -p $TH/$F $BK/$F && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$TS"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
echo "== Temafil"
nup "$LT/$F" "$TH/$F" || die "uppladdning $F"
nk "php -l $TH/$F" >/dev/null || die "php -l $F"
ok "uppladdad och lintad: $F"
sleep 3; flush || die "kunde inte rensa sidans cache"
ok "cachen rensad"
n=0; until page "$NIPT/integritetspolicy/" | grep -q "och avidentifieras därefter"; do n=$((n+1)); [ $n -ge 8 ] && die "/integritetspolicy/ visar inte nya ordet efter 70 s"; echo "  (försök $n: gamla texten syns ännu, väntar 10 s)"; sleep 10; done
ok "/integritetspolicy/ visar 'avidentifieras'"
page "$NIPT/integritetspolicy/" | grep -q "och anonymiseras därefter" && die "gamla ordet syns fortfarande" || ok "gamla ordet är borta"
A="$(snap)"; [ "$A" = "$BEFORE" ] && ok "startsida, privat-nipt, kassa, policy och villkor svarar som före" || { echo "$A" | sed 's/^/  efter: /'; die "svaren skiljer från utgångsläget"; }
echo; echo "KLART. Backup-tidsstämpel: $TS   (återställ med: tools/deploy-se-avidentifieras.sh rollback $TS)"

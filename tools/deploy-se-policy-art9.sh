#!/bin/bash
# Driftsättning: rättar GDPR artikel 9 i integritetspolicyn på niptonline.se: bara hälsouppgifter är en särskild kategori, personnummer är det inte i sig.
#   Tema niptonline: page-integritetspolicy.php (punkt 3, strax före punkt 4).
# Bara en temafil. Ingen databas, inga plugins, inget på minablodprover.se.
#
#   tools/deploy-se-policy-art9.sh check | deploy | rollback <tidsstämpel>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
MODE="${1:-check}"
NKEY="$HOME/.ssh/niptonline_portal"; NH="niptonline.se@ssh.simply.com"
NIPT="https://niptonline.se"
TH="public_html/wp-content/themes/niptonline"; LT="wordpress-theme/niptonline"
F="page-integritetspolicy.php"
NEW='Personnummer är inte i sig en särskild kategori'
OLD='räknas som känsliga personuppgifter enligt GDPR artikel 9'
nk()  { ssh -i "$NKEY" -o BatchMode=yes -o ConnectTimeout=30 "$NH" "$@"; }
nup() { scp -q -i "$NKEY" -o BatchMode=yes "$1" "$NH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
page() { curl -s -m 20 "$1"; }
# W3 Total Cache sparar sidan: rensa bara den sidan, med pluginets egen funktion.
WPCLI='$_SERVER["HTTP_HOST"]="niptonline.se"; $_SERVER["REQUEST_URI"]="/"; define("DISABLE_WP_CRON",true); require "wp-load.php"; if(!function_exists("w3tc_flush_url")) exit(3);'
can_flush() { nk "cd public_html && php -r '$WPCLI'" >/dev/null 2>&1; }
flush() { nk "cd public_html && php -r '$WPCLI w3tc_flush_url(home_url(\"/integritetspolicy/\"));'" >/dev/null 2>&1; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
[ -f "$LT/$F" ] && ok "finns lokalt: $F" || fail_pre "saknas lokalt: $F"
grep -q "$NEW" "$LT/$F" && ok "rättade art. 9-texten finns lokalt" || fail_pre "rättade art. 9-texten saknas lokalt"
grep -q "$OLD" "$LT/$F" && fail_pre "den gamla art. 9-formuleringen finns kvar lokalt" || ok "den gamla art. 9-formuleringen är borta lokalt"
snap() { echo "home=$(http $NIPT/)"; echo "privat=$(http $NIPT/privat-nipt/)"; echo "begr=$(http $NIPT/nipt-begransningar/)"; echo "kassa=$(http $NIPT/kassa/)"; echo "policy=$(http $NIPT/integritetspolicy/)"; }
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
[ "$(echo "$BEFORE" | grep -c '=200')" = "5" ] && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
can_flush && ok "sidans cache kan rensas" || fail_pre "kan inte rensa W3 Total Cache på servern"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/policy-art9-$TS"
rollback() {
  local b="mbp-backups/policy-art9-$1"
  echo "== ÅTERSTÄLLER från $1"
  nk "cp -p $b/$F $TH/$F" && echo "  återställt: $F" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $b"
  flush && echo "  cachen rensad för /integritetspolicy/" || echo "  CACHEN KUNDE INTE RENSAS"
  echo "  efter: home=$(http $NIPT/) policy=$(http $NIPT/integritetspolicy/)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange tidsstämpel}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup (mapp $BK)"
nk "mkdir -p $BK && cp -p $TH/$F $BK/$F && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$TS"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== Temafil"
nup "$LT/$F" "$TH/$F" || die "uppladdning $F"
nk "php -l $TH/$F" >/dev/null || die "php -l $F"
ok "uppladdad och lintad: $F"
sleep 6; flush || die "kunde inte rensa sidans cache"
ok "cachen rensad för /integritetspolicy/"; sleep 2; check_same "efter uppladdning"; ok "startsida, privat-nipt, begränsningar, kassa och integritetspolicy svarar 200"
for p in integritetspolicy/; do
  h="$(page "$NIPT/$p")"
  echo "$h" | grep -q -E "$NEW" && ok "/$p visar rättade art. 9-texten" || die "/$p visar inte rättade art. 9-texten (cache?)"
  echo "$h" | grep -q -E "$OLD" && die "/$p visar fortfarande den gamla art. 9-formuleringen" || ok "/$p: gamla art. 9-formuleringen borta"
done
echo; echo "KLART. Backup-tidsstämpel: $TS   (återställ med: tools/deploy-se-policy-art9.sh rollback $TS)"
echo "Kör nu: tools/live-sync.sh check"

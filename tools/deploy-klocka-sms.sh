#!/bin/bash
# Driftsättning (backend): inget SMS vid rättelsebegäran + klockans flikar per verksamhet + ordernummer med prefix (NO/MBP/PV).
# Sju ändrade filer i pluginet mbp-portal-api.
#   includes/partner-corrections.php   – rättelsebegäran skickar bara mejl och portalhändelse (SMS borttaget, det kom från NiptOnline),
#                                        och texten om fel patient säger "spärra" i stället för "radera"
#   includes/rest/order-events.php     – klockans lista får `brand` per händelse och `brandCounts` (olästa per verksamhet)
#   includes/brand.php                 – hjälpfunktioner för visningsnummer: NO<nr> (niptonline), PV<nr> (Provitalia), MBP<nr>
#   includes/rest/orders.php           – sökning accepterar PV4000 / NO4000 / MBP4000 (och bara siffror som förut)
#   includes/rest/deviations.php       – avvikelselistan får `orderLabel`
#   includes/order-alerts.php          – personalens SMS/mejl om ny order och mejlfel använder visningsnumret
#   includes/partner-cancel.php        – "Radera hela ordern" godtar både 4000 och PV4000 som bekräftelse
# WooCommerce-ordernumret ändras INTE. Partner-API:t, kundmejl och spårning förblir numeriska.
#
#   tools/deploy-klocka-sms.sh check            – läser bara: förkontroller + utgångsläge, laddar INTE upp
#   tools/deploy-klocka-sms.sh deploy           – backup, uppladdning, lint, kontroller, automatisk återställning vid fel
#   tools/deploy-klocka-sms.sh rollback <mapp>  – återställer manuellt från en backup
#
# Gammal portal-frontend mot nytt svar fungerar (extra fält ignoreras). Ny frontend mot gammalt svar fungerar (en lista utan flikar).
# Brytaren för rättelser (mbp_pv_corrections) rörs inte.

set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh   # partner-kontroller utan anrop som räknas som felförsök (se filen)
MODE="${1:-check}"

SSH_KEY="$HOME/.ssh/mbp_portal"
HOST="minablodprover.se@ssh.simply.com"
SITE="https://minablodprover.se"
NIPT="https://niptonline.se"
API="$SITE/wp-json/mbp/v1"
PLUG="public_html/wp-content/plugins/mbp-portal-api"
LP="wordpress-plugin/mbp-portal-api"
# brand.php först: övriga filer anropar funktionerna i den.
OLDF="includes/brand.php includes/partner-corrections.php includes/rest/order-events.php includes/rest/orders.php includes/rest/deviations.php includes/order-alerts.php includes/partner-cancel.php"
# md5 för live-filerna som ändringen byggdes på (läst 2026-12-05). Ändrar en annan session någon av dem avbryts allt.
live_base() { case "$1" in
  includes/brand.php) echo 35decfb74f4ee40ec73750dbc9e22360;;
  includes/partner-corrections.php) echo b47c0cbce546d12b0517129dd2aaf23a;;
  includes/rest/order-events.php) echo 9c2c5dc6e5ad55915411ae818d01cf91;;
  includes/rest/orders.php) echo dc477a893b36223d49544680116ea2c5;;
  includes/rest/deviations.php) echo d71dd7e49341439c7a68a9d2615cd3b4;;
  includes/order-alerts.php) echo aecf6b0f8eaa99c222ee1e86de465bbf;;
  includes/partner-cancel.php) echo 70848527a249232206883c91013549c0;;
esac; }

mk()  { ssh -i "$SSH_KEY" -o BatchMode=yes -o ConnectTimeout=30 "$HOST" "$@"; }
up()  { scp -q -i "$SSH_KEY" -o BatchMode=yes "$1" "$HOST:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }

pre_ok=1
fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
for f in $OLDF; do
  base="$(live_base "$f")"
  live="$(mk "md5sum $PLUG/$f" | cut -c1-32)"
  [ "$live" = "$base" ] && ok "live $f är samma som basen (md5 $base)" || fail_pre "live $f har ändrats sedan basen (live $live, bas $base): hämta live och bygg om"
  [ -f "$LP/$f" ] || fail_pre "saknas lokalt: $f"
done
tools/run-php-tests.sh >/dev/null 2>&1 && ok "PHP-testerna är gröna" || fail_pre "PHP-testerna är inte gröna (kör tools/run-php-tests.sh)"

snap() {
  echo "home=$(http $SITE/)"
  echo "portal=$(http $SITE/portal/)"
  echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"
  echo "packages=$(curl -s -m 20 $API/niptonline/packages | md5s)"
  echo "partner_guard=$(mbp_partner_guard)"
  echo "nipt_home=$(http $NIPT/)"
  echo "nipt_chain=$(curl -s -m 20 -w ' %{http_code}' "$NIPT/wp-json/niptco/v1/nipt/nipt-process/status?token=ogiltig" | grep -o 'mbp_nipt_invalid_link\| [0-9]*$' | tr -d '\n')"
}
echo "== Utgångsläge på live (före)"
BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "partner_guard=ok" && echo "$BEFORE" | grep -q "nipt_home=200" && echo "$BEFORE" | grep -q "nipt_chain=mbp_nipt_invalid_link 404" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"

if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

# ---------------------------------------------------------------------------
TS="$(date +%Y%m%d-%H%M%S)"
BK="mbp-backups/klocka-sms-$TS"

rollback() {
  local b="$1" f
  echo "== ÅTERSTÄLLER från $b"
  for f in $OLDF; do
    mk "cp -p $b/$(basename $f) $PLUG/$f" && echo "  återställt: $f" || echo "  ÅTERSTÄLLNINGEN AV $f MISSLYCKADES – gör det för hand, backup: $b"
  done
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) partner=$(mbp_partner_guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
mk "mkdir -p $BK && for f in $OLDF; do cp -p $PLUG/\$f $BK/\$(basename \$f); done && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }

die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() {
  local a i
  for i in 1 2 3; do
    a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0
    sleep 6
  done
  echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"
}

echo "== Uppladdning"
for f in $OLDF; do
  up "$LP/$f" "$PLUG/$f" || die "uppladdning $f"
  mk "php -l $PLUG/$f" >/dev/null || die "php -l $f"
  ok "uppladdad och lintad: $f"
done
sleep 2; check_same "efter uppladdning"
ok "sajt, portal, niptonline-kassa och partner-API oförändrade"
C="$(curl -s -o /dev/null -m 20 -w '%{http_code}' $API/orders/events/unseen)"
[ "$C" = "401" ] && ok "klockans adress kräver fortfarande inloggning (401)" || die "klockans adress svarar $C utan inloggning (väntade 401)"
[ "$(mk "grep -c mbp_alerts_send_sms $PLUG/includes/partner-corrections.php" | tr -d ' ')" = "0" ] && ok "rättelsenotisen skickar inget SMS längre" || die "SMS-anropet finns kvar i partner-corrections.php"
[ "$(mk "grep -c brandCounts $PLUG/includes/rest/order-events.php" | tr -d ' ')" != "0" ] && ok "klockans svar har brandCounts" || die "order-events.php saknar brandCounts"
[ "$(mk "grep -c 'function mbp_portal_order_label' $PLUG/includes/brand.php" | tr -d ' ')" != "0" ] && ok "brand.php har visningsnumret" || die "brand.php saknar mbp_portal_order_label"
[ "$(mk "grep -c mbp_portal_order_input_matches $PLUG/includes/partner-cancel.php" | tr -d ' ')" != "0" ] && ok "radera-bekräftelsen godtar prefixet" || die "partner-cancel.php saknar prefixkontrollen"
R="$(curl -s -m 20 "$API" | grep -Ec 'orders\\?/events\\?/unseen')"
[ "$R" != "0" ] && ok "klockans rutt är registrerad" || die "klockans rutt finns inte i REST-indexet"
G="$(mbp_partner_guard /mbp/v1/partner/orders/PV-FINNS-INTE)"
[ "$G" = "ok" ] && ok "partner-API:t kräver fortsatt nyckel (autentiseringen sitter kvar)" || die "partner-kontrollen gav: $G"

echo "== Slutkontroll"
SNAP_NOW="$(snap)"
[ "$SNAP_NOW" = "$BEFORE" ] && ok "alla svar oförändrade jämfört med före" || die "slutkontroll: svaren skiljer från utgångsläget"
junk="$(mk "find $PLUG -newer $BK -name '._*' 2>/dev/null | head -3")"
[ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"

echo
echo "KLART. Backup: $BK   (återställ med: tools/deploy-klocka-sms.sh rollback $BK)"
echo "Kör nu: tools/live-sync.sh check"

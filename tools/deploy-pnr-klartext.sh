#!/bin/bash
# Driftsättning: personnummer får inte sparas i klartext på order eller kundprofil.
# En ändrad fil: wordpress-plugin/mbp-pnr-secure/mbp-pnr-secure.php
# WooCommerce sparar alla billing_-fält automatiskt. "billing_personnummer_repeat" raderades aldrig.
#
#   tools/deploy-pnr-klartext.sh check            – läser bara: förkontroller + utgångsläge, laddar INTE upp
#   tools/deploy-pnr-klartext.sh deploy           – backup, uppladdning, lint, kontroller, automatisk återställning vid fel
#   tools/deploy-pnr-klartext.sh rollback <mapp>  – återställer manuellt från en backup
#
# Rensningen av redan sparade värden ingår inte här (engångsåtgärd, se docs/live-state.md).

set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"

SSH_KEY="$HOME/.ssh/mbp_portal"
HOST="minablodprover.se@ssh.simply.com"
SITE="https://minablodprover.se"
API="$SITE/wp-json/mbp/v1"
FILE="public_html/wp-content/plugins/mbp-pnr-secure/mbp-pnr-secure.php"
LF="wordpress-plugin/mbp-pnr-secure/mbp-pnr-secure.php"
TEST_PRODUCT=24   # Sköldkörteltest (enkel produkt), för att kunna ladda kassan. Ingen order läggs.

mk()  { ssh -i "$SSH_KEY" -o BatchMode=yes -o ConnectTimeout=30 "$HOST" "$@"; }
up()  { scp -q -i "$SSH_KEY" -o BatchMode=yes "$1" "$HOST:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 30 -w "%{http_code}" "$1"; }

# Laddar kassan med en vara i en tillfällig varukorg och kontrollerar att båda personnummerfälten finns.
checkout_state() {
  local jar page
  jar="$(mktemp)"
  curl -s -o /dev/null -m 30 -c "$jar" -b "$jar" "$SITE/?add-to-cart=$TEST_PRODUCT"
  page="$(curl -s -m 30 -c "$jar" -b "$jar" -w '\nHTTP=%{http_code}' "$SITE/kassa/")"
  rm -f "$jar"
  local code fields place
  code="$(printf '%s' "$page" | tail -1)"
  fields="$(printf '%s' "$page" | grep -oE 'name="billing_personnummer(_repeat)?"' | sort -u | wc -l | tr -d ' ')"
  place="$(printf '%s' "$page" | grep -c 'id="place_order"' | tr -d ' ')"
  echo "$code falt=$fields knapp=$([ "$place" != "0" ] && echo ja || echo nej)"
}

pre_ok=1
fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
[ -f "$LF" ] && ok "finns lokalt: $LF" || fail_pre "saknas lokalt: $LF"
tools/run-php-tests.sh >/dev/null 2>&1 && ok "PHP-testerna är gröna" || fail_pre "PHP-testerna är inte gröna (kör tools/run-php-tests.sh)"

snap() {
  echo "home=$(http $SITE/)"
  echo "portal=$(http $SITE/portal/)"
  echo "auth_me=$(http $API/auth/me)"
  echo "kassa=$(checkout_state)"
  echo "partner_guard=$(mbp_partner_guard)"
}
echo "== Utgångsläge på live (före)"
BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "kassa=HTTP=200 falt=2 knapp=ja" && echo "$BEFORE" | grep -q "partner_guard=ok" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"

if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

# ---------------------------------------------------------------------------
TS="$(date +%Y%m%d-%H%M%S)"
BK="mbp-backups/pnr-klartext-$TS"

rollback() {
  local b="$1"
  echo "== ÅTERSTÄLLER från $b"
  mk "cp -p $b/mbp-pnr-secure.php $FILE" && echo "  återställt" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – gör det för hand, backup: $b"
  echo "  efter: home=$(http $SITE/) kassa=$(checkout_state)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
mk "mkdir -p $BK && cp -p $FILE $BK/ && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }

die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }

echo "== Uppladdning"
up "$LF" "$FILE" || die "uppladdning"
mk "php -l $FILE" >/dev/null || die "php -l"
ok "uppladdad och lintad"
sleep 3
NOW="$(snap)"
[ "$NOW" = "$BEFORE" ] || { sleep 8; NOW="$(snap)"; }
[ "$NOW" = "$BEFORE" ] || { echo "$NOW" | sed 's/^/  efter: /'; die "svaren skiljer från utgångsläget"; }
ok "sajt, portal, kassa och partner-API oförändrade"
[ "$(mk "grep -c 'function purge_order_plaintext' $FILE" | tr -d ' ')" = "1" ] && ok "rensningen finns på servern" || die "ny kod saknas på servern"

echo
echo "KLART. Backup: $BK   (återställ med: tools/deploy-pnr-klartext.sh rollback $BK)"
echo "Kör nu: tools/live-sync.sh check"

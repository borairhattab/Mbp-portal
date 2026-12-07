#!/bin/bash
# Driftsättning av rättelse på samma order (backend): fem filer i pluginet mbp-portal-api.
#   NY:      includes/partner-corrections.php
#   ÄNDRADE: mbp-portal-api.php, includes/partner-api.php, includes/partner-webhooks.php, includes/partner-results.php
#
#   tools/deploy-rattelse.sh check            – läser bara: förkontroller + utgångsläge, laddar INTE upp
#   tools/deploy-rattelse.sh deploy           – backup, uppladdning, lint, kontroller, automatisk återställning vid fel
#   tools/deploy-rattelse.sh rollback <mapp>  – återställer manuellt från en backup
#
# Brytaren för funktionen (option mbp_pv_corrections) finns inte på live och är därmed AV: efter driftsättningen
# beter sig allt som förut (filbyte efter kvittens ger 409, begäran ger 403). Brytaren slås på av ägaren i portalen
# (Inställningar, Partner-API) först när Provitalia sagt att de tar emot de nya händelserna.
#
# Uppladdningsordning (så att ingen fil någonsin anropar en funktion som inte finns än):
#   1. partner-corrections.php (laddas av ingen än)  2. mbp-portal-api.php (börjar ladda den)  3. resten.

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
NEWF="includes/partner-corrections.php"
OLDF="mbp-portal-api.php includes/partner-api.php includes/partner-webhooks.php includes/partner-results.php"
BASE_COMMIT="c29f8de"   # live-synken som ändringen byggdes på (2026-12-02)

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
  base="$(git show "$BASE_COMMIT:$LP/$f" | md5s)"
  live="$(mk "md5sum $PLUG/$f" | cut -c1-32)"
  [ "$live" = "$base" ] && ok "live $f är samma som basen (md5 $base)" || fail_pre "live $f har ändrats sedan basen (live $live, bas $base): hämta live och bygg om"
  [ -f "$LP/$f" ] || fail_pre "saknas lokalt: $f"
done
[ -f "$LP/$NEWF" ] || fail_pre "saknas lokalt: $NEWF"
[ "$(mk "ls $PLUG/$NEWF 2>/dev/null | wc -l" | tr -d ' ')" = "0" ] && ok "live saknar $NEWF (rätt utgångsläge)" || fail_pre "live har redan $NEWF"
[ "$(mk "cd public_html && wp option get mbp_pv_corrections 2>&1 | grep -c 'Could not get'" )" != "0" ] && ok "brytaren mbp_pv_corrections finns inte på live (AV)" || echo "  obs   kunde inte läsa brytaren (wp-cli), den är i alla fall AV om den saknas"
[ -z "$(git status --porcelain wordpress-plugin tests tools/run-php-tests.sh)" ] && ok "arbetsytan är committad" || fail_pre "ocommittade ändringar i pluginet/testerna"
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
BK="mbp-backups/rattelse-$TS"

rollback() {
  local b="$1" f
  echo "== ÅTERSTÄLLER från $b"
  # Först de ändrade filerna (huvudfilen sist så att ingen fil kräver en fil som tagits bort), därefter den nya filen.
  for f in includes/partner-results.php includes/partner-webhooks.php includes/partner-api.php mbp-portal-api.php; do
    mk "cp -p $b/$(basename $f) $PLUG/$f" && echo "  återställt: $f" || echo "  ÅTERSTÄLLNINGEN AV $f MISSLYCKADES – gör det för hand, backup: $b"
  done
  mk "rm -f $PLUG/$NEWF" && echo "  borttagen: $NEWF"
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
for f in $NEWF mbp-portal-api.php includes/partner-api.php includes/partner-webhooks.php includes/partner-results.php; do
  up "$LP/$f" "$PLUG/$f" || die "uppladdning $f"
  mk "php -l $PLUG/$f" >/dev/null || die "php -l $f"
  ok "uppladdad och lintad: $f"
done
sleep 2; check_same "efter uppladdning"
ok "sajt, portal, niptonline-kassa och partner-API oförändrade"
C="$(mbp_partner_guard /mbp/v1/partner/orders/PV-X/correction-request)"
[ "$C" = "ok" ] && ok "nya adressen /correction-request finns och kräver nyckel" || die "nya adressen: kontrollen gav $C"

w="$(mk "cd public_html && wp eval 'echo (function_exists(\"mbp_pv_corr_enabled\") ? \"fn-ok\" : \"fn-saknas\") . (mbp_pv_corr_enabled() ? \"-PA\" : \"-AV\");' 2>/dev/null | tail -1")"
[ "$w" = "fn-ok-AV" ] && ok "pluginet laddar de nya funktionerna och brytaren är AV (wp eval)" || echo "  obs   wp eval gav: '$w' (wp-cli kan ha avbrutits av värden)"

R="$(curl -s -m 20 "$API" | grep -c 'correction-request')"
[ "$R" != "0" ] && ok "den nya rutten är registrerad" || die "den nya rutten finns inte i REST-indexet"

echo "== Slutkontroll"
SNAP_NOW="$(snap)"
[ "$SNAP_NOW" = "$BEFORE" ] && ok "alla svar oförändrade jämfört med före" || die "slutkontroll: svaren skiljer från utgångsläget"
junk="$(mk "find $PLUG -newer $BK -name '._*' 2>/dev/null | head -3")"
[ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"

echo
echo "KLART. Funktionen är AV. Backup: $BK   (återställ med: tools/deploy-rattelse.sh rollback $BK)"
echo "Kör nu: tools/live-sync.sh check"

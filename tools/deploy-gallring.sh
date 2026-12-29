#!/bin/bash
# Driftsättning (backend): automatisk gallring av personuppgifter på niptonline-ordrar (integritetspolicyn punkt 7).
# Tre filer i pluginet mbp-portal-api:
#   includes/gallring.php               – NY. Daglig körning (cron mbp_gallring_daily): hälsodeklaration 30 dagar efter signerad journalföring,
#                                         personnummer efter avslutat ärende, SMS/samtal/meddelanden 12 månader efter avslut, orderns kunduppgifter efter bokföringstiden.
#   includes/rest/health-declaration.php – raderingen av hälsodeklarationen flyttad till en delad funktion (knappen beter sig som förut)
#   mbp-portal-api.php                  – laddar gallring.php
# LÄGE: standard är "dry" (räknar och loggar, RADERAR INGET). Skriptet sätter inget läge. Att slå på "on" görs först efter att ägaren sett siffrorna:
#   wp option update mbp_gallring_mode on      (tillbaka: dry eller off)
#
#   tools/deploy-gallring.sh check            – läser bara: förkontroller + utgångsläge, laddar INTE upp
#   tools/deploy-gallring.sh deploy           – backup, uppladdning, lint, kontroller, en torrkörning (ändrar inget), automatisk återställning vid fel
#   tools/deploy-gallring.sh rollback <mapp>  – återställer manuellt från en backup (tar bort gallring.php)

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
# gallring.php är NY (finns inte på servern än). Ladda upp den först, mbp-portal-api.php sist (den laddar filen).
NEWF="includes/gallring.php"
OLDF="includes/rest/health-declaration.php mbp-portal-api.php"
# Ingen md5-jämförelse mot live här: tools/ship.sh har redan kontrollerat att live == main innan skriptet körs.

mk()  { ssh -i "$SSH_KEY" -o BatchMode=yes -o ConnectTimeout=30 "$HOST" "$@"; }
up()  { scp -q -i "$SSH_KEY" -o BatchMode=yes "$1" "$HOST:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }

pre_ok=1
fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
for f in $NEWF $OLDF; do
  [ -f "$LP/$f" ] && ok "finns lokalt: $f" || fail_pre "saknas lokalt: $f"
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
BK="mbp-backups/gallring-$TS"

rollback() {
  local b="$1" f
  echo "== ÅTERSTÄLLER från $b"
  for f in $OLDF; do
    mk "cp -p $b/$(basename $f) $PLUG/$f" && echo "  återställt: $f" || echo "  ÅTERSTÄLLNINGEN AV $f MISSLYCKADES – gör det för hand, backup: $b"
  done
  mk "rm -f $PLUG/$NEWF" && echo "  borttagen: $NEWF" || echo "  KUNDE INTE TA BORT $NEWF – gör det för hand"
  mk "cd public_html && wp cron event delete mbp_gallring_daily >/dev/null 2>&1; true"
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
for f in $NEWF $OLDF; do
  up "$LP/$f" "$PLUG/$f" || die "uppladdning $f"
  mk "php -l $PLUG/$f" >/dev/null || die "php -l $f"
  ok "uppladdad och lintad: $f"
done
sleep 2; check_same "efter uppladdning"
ok "sajt, portal, niptonline-kassa och partner-API oförändrade"
FN="$(mk "cd public_html && wp eval 'echo (function_exists(\"mbp_gallring_run\") && function_exists(\"mbp_portal_hd_remove_data\")) ? \"FN=ja\" : \"FN=nej\"; echo \" MODE=\".mbp_gallring_mode();' 2>/dev/null | grep -o 'FN=[a-z]* MODE=[a-z]*' | head -1")"
[ "$FN" = "FN=ja MODE=dry" ] && ok "gallringen är laddad och står i läge dry (raderar inget)" || die "gallringen: väntade 'FN=ja MODE=dry', fick '$FN'"
CRON="$(mk "cd public_html && wp cron event list --fields=hook --format=csv 2>/dev/null | grep -c '^mbp_gallring_daily'" | tr -d ' ')"
[ "$CRON" != "0" ] && ok "daglig körning är schemalagd" || bad "cron mbp_gallring_daily syns inte än (schemaläggs vid nästa sidladdning)"
echo "== Torrkörning (läser, ändrar inga ordrar)"
DRY="$(mk "cd public_html && wp eval '\$r = mbp_gallring_run(); echo \"DRY=\".json_encode(\$r);' 2>/dev/null | grep -o 'DRY={.*}' | head -1")"
echo "  $DRY"
echo "$DRY" | grep -q '"mode":"dry"' && ok "torrkörningen gick igenom" || die "torrkörningen gav inget svar i läge dry"
H="$(curl -s -o /dev/null -m 20 -w '%{http_code}' $API/orders/events/unseen)"
[ "$H" = "401" ] && ok "portalens API kräver fortfarande inloggning (401)" || die "portalens API svarar $H utan inloggning (väntade 401)"
G="$(mbp_partner_guard /mbp/v1/partner/orders/PV-FINNS-INTE)"
[ "$G" = "ok" ] && ok "partner-API:t kräver fortsatt nyckel" || die "partner-kontrollen gav: $G"

echo "== Slutkontroll"
sleep 5
check_same "slutkontroll"   # tre försök med paus (servern svarar ibland tomt när många SSH-anslutningar kommer tätt); skriver ut vad som skilde
ok "alla svar oförändrade jämfört med före"
junk="$(mk "find $PLUG -newer $BK -name '._*' 2>/dev/null | head -3")"
[ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"

echo
echo "KLART. Backup: $BK   (återställ med: tools/deploy-gallring.sh rollback $BK)"
echo "Gallringen står i läge dry. Slå på först när du sett torrkörningens siffror: wp option update mbp_gallring_mode on"
echo "Kör nu: tools/live-sync.sh check"

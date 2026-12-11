#!/bin/bash
# Driftsättning: telefonköns provrutt (fas 0). Tillfällig, AV som standard, ändrar inget för någon.
#   MBP (plugin mbp-portal-api):
#     includes/telephony-probe.php – NY: provrutter under /telephony/probe/* (svarar bara när provläget är på)
#     mbp-portal-api.php           – laddar filen och registrerar rutterna
# Numret rörs INTE av deployen. Det växlas först av tools/telefonko-prov.sh on, och läggs tillbaka av ... off.
#   tools/deploy-telefonko-prov.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
SITE="https://minablodprover.se"; API="$SITE/wp-json/mbp/v1"
MPLUG="public_html/wp-content/plugins/mbp-portal-api"; LM="wordpress-plugin/mbp-portal-api"
NEW="includes/telephony-probe.php"; MAIN="mbp-portal-api.php"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
mup() { scp -q -i "$MKEY" -o BatchMode=yes "$1" "$MH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
for f in $NEW $MAIN; do [ -f "$LM/$f" ] && ok "finns lokalt: $f" || fail_pre "saknas lokalt: $f"; done
grep -q "mbp_tel_probe_register_routes();" "$LM/$MAIN" && grep -q "includes/telephony-probe.php" "$LM/$MAIN" && ok "huvudfilen laddar provrutten" || fail_pre "huvudfilen laddar inte provrutten"
R=0; for i in 1 2 3; do tools/run-php-tests.sh >/tmp/mbp_prov_tests_$$.log 2>&1 && { R=1; break; }; sleep 4; done
[ "$R" = 1 ] && ok "PHP-testerna är gröna" || { fail_pre "PHP-testerna är inte gröna (tre försök)"; tail -15 /tmp/mbp_prov_tests_$$.log; }
rm -f /tmp/mbp_prov_tests_$$.log

guard() { local r i; for i in 1 2 3; do r="$(mbp_partner_guard)"; [ "$r" = "FEL(inget svar från servern)" ] || break; sleep 3; done; echo "$r"; }
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "packages=$(curl -s -m 20 $API/niptonline/packages | md5s)"
  echo "partner_guard=$(guard)"; echo "tel_status=$(http $API/telephony/status)"
}
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/telefonko-prov-$TS"
rollback() {
  local b="$1"
  echo "== ÅTERSTÄLLER från $b"
  # Huvudfilen först: därefter laddar inget provfilen, och den kan tas bort.
  mk "cp -p $b/$MAIN $MPLUG/$MAIN && rm -f $MPLUG/$NEW" && echo "  återställt (MBP): $MAIN, $NEW borttagen" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $b"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) partner=$(guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
mk "mkdir -p $BK && cp -p $MPLUG/$MAIN $BK/$MAIN && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== MBP-backend (nya filen först, huvudfilen sist)"
mup "$LM/$NEW" "$MPLUG/$NEW.ny" && mk "php -l $MPLUG/$NEW.ny >/dev/null && mv $MPLUG/$NEW.ny $MPLUG/$NEW" || die "uppladdning/php -l $NEW"
ok "uppladdad och lintad: $NEW"
mup "$LM/$MAIN" "$MPLUG/$MAIN.ny" && mk "php -l $MPLUG/$MAIN.ny >/dev/null && mv $MPLUG/$MAIN.ny $MPLUG/$MAIN" || die "uppladdning/php -l $MAIN"
ok "uppladdad och lintad: $MAIN"
sleep 2; check_same "efter MBP-backend"; ok "sajt, portal, partner-API och telefoni-status oförändrade"
# Provrutterna ska svara 404 utan token (och aldrig ändra något). Inga anrop mot /partner/*.
C="$(http "$API/telephony/probe/control?cmd=log")"
[ "$C" = "404" ] && ok "provrutten finns men är låst utan token (404)" || die "provrutten svarar $C utan token (väntade 404)"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-telefonko-prov.sh rollback $BK)"
echo "Inget är påslaget. Numret är orört. Starta provet med: tools/telefonko-prov.sh on"

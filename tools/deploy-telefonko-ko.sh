#!/bin/bash
# Driftsättning: telefonkön (46elks). AV som standard: numret är kvar på läge Direkt tills ägaren själv slår på Kö i portalen.
#   MBP (plugin mbp-portal-api):
#     includes/phone-queue.php   – NY: kön, webhooks, länksida, portalrutter (tabell mbp_portal_phone_queue skapas vid första anropet)
#     includes/telephony.php     – numrets voice_start pekar på kön först när läget är Kö
#     mbp-portal-api.php         – laddar kön i stället för provrutten
#     includes/telephony-probe.php – TAS BORT (fas 0-provet är klart, rutten var avstängd)
#     assets/phone-queue/*       – röstklipp, om några finns (annars tillfälliga pip)
#   Portalens frontend: kökortet i Telefoni-fliken.
# Numret hos 46elks rörs INTE av deployen.
#
# FÖRE deploy: cd portal-frontend && npm run build
#   tools/deploy-telefonko-ko.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
SITE="https://minablodprover.se"; API="$SITE/wp-json/mbp/v1"
MPLUG="public_html/wp-content/plugins/mbp-portal-api"; PORTAL="public_html/portal"; LM="wordpress-plugin/mbp-portal-api"
NEW="includes/phone-queue.php"; TEL="includes/telephony.php"; MAIN="mbp-portal-api.php"; PROBE="includes/telephony-probe.php"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
mup() { scp -q -i "$MKEY" -o BatchMode=yes "$1" "$MH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
for f in $NEW $TEL $MAIN; do [ -f "$LM/$f" ] && ok "finns lokalt: $f" || fail_pre "saknas lokalt: $f"; done
grep -q "mbp_pq_register_routes();" "$LM/$MAIN" && grep -q "includes/phone-queue.php" "$LM/$MAIN" && ! grep -q "telephony-probe" "$LM/$MAIN" && ok "huvudfilen laddar kön och inte provrutten" || fail_pre "huvudfilen laddar inte kön (eller laddar fortfarande provrutten)"
grep -q "function mbp_tel_direct_voice_json" "$LM/$TEL" && ok "telephony.php har reservläget (Direkt)" || fail_pre "telephony.php saknar mbp_tel_direct_voice_json"
R=0; for i in 1 2 3; do tools/run-php-tests.sh >/tmp/mbp_ko_tests_$$.log 2>&1 && { R=1; break; }; sleep 4; done
[ "$R" = 1 ] && ok "PHP-testerna är gröna" || { fail_pre "PHP-testerna är inte gröna (tre försök)"; tail -15 /tmp/mbp_ko_tests_$$.log; }
rm -f /tmp/mbp_ko_tests_$$.log
JS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' portal-frontend/dist/index.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle (kör npm run build)"
grep -q "phone-queue/status" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen innehåller kökortet" || fail_pre "bundlen är byggd före ändringen"
grep -q "https://minablodprover.se" "portal-frontend/dist/$JS" 2>/dev/null && ok "API-adressen är inbyggd" || fail_pre "API-adressen saknas i bundlen"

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

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/telefonko-ko-$TS"
rollback() {
  local b="$1"
  echo "== ÅTERSTÄLLER från $b"
  mk "test -f $b/portal-index.html && cp -p $b/portal-index.html $PORTAL/index.html" && echo "  återställt: portalens index.html"
  # Provfilen tillbaka först, sedan huvudfilen (som laddar den), sist tas den nya filen bort.
  mk "cp -p $b/telephony-probe.php $MPLUG/$PROBE && cp -p $b/telephony.php $MPLUG/$TEL && cp -p $b/$MAIN $MPLUG/$MAIN && rm -f $MPLUG/$NEW" && echo "  återställt (MBP): $MAIN, $TEL, $PROBE; $NEW borttagen" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $b"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) partner=$(guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
mk "mkdir -p $BK && cp -p $MPLUG/$MAIN $BK/$MAIN && cp -p $MPLUG/$TEL $BK/telephony.php && cp -p $MPLUG/$PROBE $BK/telephony-probe.php && cp -p $PORTAL/index.html $BK/portal-index.html && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
diag() {  # Visar det verkliga felet från servern (wp-cli med felutskrift) innan återställningen, så att orsaken syns.
  echo "  -- felsökning (wp-cli på servern, stderr synligt):"
  mk "f=/tmp/mbp_diag_\$\$.php; printf '%s' '<?php echo \"ROUTES:\", count( rest_get_server()->get_routes() ), \"\\n\"; echo \"DBV:\", get_option( \"mbp_pq_db_v\" ), \"\\n\";' > \$f; cd public_html && wp eval-file \$f 2>&1 | grep -v Elementor | head -20; rm -f \$f" 2>&1 | sed 's/^/     /'
}
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; diag; die "$1: svaren skiljer från utgångsläget"; }

echo "== MBP-backend (nya filen först, huvudfilen sist)"
mup "$LM/$NEW" "$MPLUG/$NEW.ny" && mk "php -l $MPLUG/$NEW.ny >/dev/null && mv $MPLUG/$NEW.ny $MPLUG/$NEW" || die "uppladdning/php -l $NEW"
ok "uppladdad och lintad: $NEW"
mup "$LM/$TEL" "$MPLUG/$TEL.ny" && mk "php -l $MPLUG/$TEL.ny >/dev/null && mv $MPLUG/$TEL.ny $MPLUG/$TEL" || die "uppladdning/php -l $TEL"
ok "uppladdad och lintad: $TEL"
mk "mkdir -p $MPLUG/assets/phone-queue" || die "kunde inte skapa assets/phone-queue"
for f in "$LM"/assets/phone-queue/*.mp3 "$LM"/assets/phone-queue/*.wav "$LM"/assets/phone-queue/*.ogg; do
  [ -f "$f" ] || continue; mup "$f" "$MPLUG/assets/phone-queue/$(basename "$f")" || die "uppladdning $(basename "$f")"; echo "  uppladdad: röstklipp $(basename "$f")"
done
mup "$LM/$MAIN" "$MPLUG/$MAIN.ny" && mk "php -l $MPLUG/$MAIN.ny >/dev/null && mv $MPLUG/$MAIN.ny $MPLUG/$MAIN" || die "uppladdning/php -l $MAIN"
ok "uppladdad och lintad: $MAIN"
sleep 2; check_same "efter MBP-backend"; ok "sajt, portal, partner-API och telefoni-status oförändrade"
# Kön: rutterna finns och är låsta. Webhooken svarar utan token ett giltigt "lägg på" (46elks får aldrig ett felsvar). Inga anrop mot /partner/*.
C="$(http "$API/phone-queue/status")"; [ "$C" = "401" ] && ok "kö-status kräver inloggning (401)" || die "kö-status svarar $C utan inloggning (väntade 401)"
V="$(curl -s -m 20 "$API/phone-queue/voice")"; echo "$V" | grep -q '"hangup"' && ok "köns webhook svarar giltig JSON utan token ($V)" || die "köns webhook svarade inte med giltig JSON: $V"
mk "rm -f $MPLUG/$PROBE" && ok "provrutten borttagen från servern (finns i backupen)"

echo "== Portalens frontend (assets additivt, index.html sist)"
for f in portal-frontend/dist/assets/*; do
  b="$(basename "$f")"
  if [ "$(mk "ls $PORTAL/assets/$b 2>/dev/null | wc -l" | tr -d ' ')" = "0" ]; then mup "$f" "$PORTAL/assets/$b" || die "uppladdning $b"; echo "  uppladdad: assets/$b"; fi
done
for f in portal-frontend/dist/assets/*; do c="$(http $SITE/portal/assets/$(basename "$f"))"; [ "$c" = "200" ] || die "assets/$(basename "$f") svarar $c"; done; ok "alla assets i bygget svarar 200"
mup "portal-frontend/dist/index.html" "$PORTAL/index.html" || die "uppladdning index.html"
curl -s -m 20 "$SITE/portal/" | grep -q "$JS" && ok "portalen pekar på den nya bundlen $JS" || die "portalen pekar inte på $JS"

echo "== Slutkontroll"; check_same "slutkontroll"; ok "alla svar oförändrade jämfört med före"
T="$(mk "cd public_html && wp db query \"SHOW TABLES LIKE '%mbp_portal_phone_queue'\" 2>/dev/null | tail -1")"
[ -n "$T" ] && ok "köns tabell finns: $T" || echo "  obs   tabellen skapas vid nästa anrop mot sajten (kontrollen fick inget svar)"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-telefonko-ko.sh rollback $BK)"
echo "Telefonkön är AV: numret är kvar på läge Direkt. Slå på Kö i portalen (Telefoni > Telefonkö) när du vill prova."

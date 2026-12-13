#!/bin/bash
# Driftsättning: den som ringer telefonkön igen efter att ha begärt uppringning får börja om från början.
#   Förut spelades bekräftelsen direkt och samtalet lades på. Nu hamnar personen i kön som vanligt, men begäran om uppringning
#   ligger kvar i ring-upp-listan, markerad "Ringde in igen" (nedtonad medan personen väntar i kön), och går att ringa upp manuellt.
#   Trycker personen 1 igen förnyas den gamla begäran (ingen dubblett, inget nytt SMS). SMS vid inringning säger "väntar igen".
#   MBP (plugin mbp-portal-api), en ändrad fil, inga nya:
#     includes/phone-queue.php   – ny kolumn recalled_at (db-version 3), ny logik i mbp_pq_voice / mbp_pq_request_callback, status-API
#   Portalens frontend: kökortet visar raden "Ringde in igen".
# Databasen: kolumnen recalled_at läggs till i köns tabell vid första anropet (dbDelta). Inga ordrar eller patienter ändras.
# Telefonkön (läge Direkt/Kö) rörs inte.
#
# FÖRE deploy: cd portal-frontend && npm run build
#   tools/deploy-telefonko-ring-igen.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
MPLUG="public_html/wp-content/plugins/mbp-portal-api"; PORTAL="public_html/portal"; LM="wordpress-plugin/mbp-portal-api"
MFILES="includes/phone-queue.php"
SITE="https://minablodprover.se"; API="$SITE/wp-json/mbp/v1"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
mup() { scp -q -i "$MKEY" -o BatchMode=yes "$1" "$MH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

guard() { local r i; for i in 1 2 3 4; do r="$(mbp_partner_guard)"; [ "$r" = "FEL(inget svar från servern)" ] || break; sleep 20; done; echo "$r"; }
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "pq_status=$(http $API/phone-queue/status)"; echo "tel_status=$(http $API/telephony/status)"; echo "voice_noauth=$(curl -s -m 20 $API/phone-queue/voice)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "packages=$(curl -s -m 20 $API/niptonline/packages | md5s)"
  echo "partner_guard=$(guard)"
}

echo "== Förkontroller"
for f in $MFILES; do [ -f "$LM/$f" ] && ok "finns lokalt: $f" || fail_pre "saknas lokalt: $f"; done
grep -q "recalled_at" "$LM/includes/phone-queue.php" && ok "backend har recalled_at-logiken" || fail_pre "phone-queue.php saknar recalled_at"
grep -q "MBP_PQ_DB_VERSION', '3'" "$LM/includes/phone-queue.php" && ok "databasversion 3 (kolumnen recalled_at)" || fail_pre "databasversionen är inte 3"
R=0; for i in 1 2 3; do tools/run-php-tests.sh >/tmp/mbp_ringigen_tests_$$.log 2>&1 && { R=1; break; }; sleep 4; done
[ "$R" = 1 ] && ok "PHP-testerna är gröna" || { fail_pre "PHP-testerna är inte gröna (tre försök)"; tail -15 /tmp/mbp_ringigen_tests_$$.log; }
rm -f /tmp/mbp_ringigen_tests_$$.log
JS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' portal-frontend/dist/index.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle (kör npm run build)"
grep -q "Ringde in igen" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen innehåller raden Ringde in igen" || fail_pre "bundlen är byggd före ändringen"
grep -q "https://minablodprover.se" "portal-frontend/dist/$JS" 2>/dev/null && ok "API-adressen är inbyggd" || fail_pre "API-adressen saknas i bundlen"
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" && echo "$BEFORE" | grep -q "pq_status=401" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/telefonko-ringigen-$TS"
rollback() {
  local b="$1" f
  echo "== ÅTERSTÄLLER från $b"
  mk "test -f $b/portal-index.html && cp -p $b/portal-index.html $PORTAL/index.html" && echo "  återställt: portalens index.html"
  for f in $MFILES; do mk "cp -p $b/m-$(echo $f | tr '/' '_') $MPLUG/$f" && echo "  återställt (MBP): $f" || echo "  ÅTERSTÄLLNINGEN AV $f MISSLYCKADES – backup: $b"; done
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) partner=$(guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
CP=""; for f in $MFILES; do CP="$CP && cp -p $MPLUG/$f $BK/m-$(echo $f | tr '/' '_')"; done
mk "mkdir -p $BK && cp -p $PORTAL/index.html $BK/portal-index.html $CP && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== MBP-backend"
for f in $MFILES; do
  mup "$LM/$f" "$MPLUG/$f.ny" && mk "php -l $MPLUG/$f.ny >/dev/null && mv $MPLUG/$f.ny $MPLUG/$f" || die "uppladdning/php -l $f"
  ok "uppladdad och lintad: $f"
done
sleep 2; check_same "efter MBP-backend"; ok "sajt, portal och partner-API oförändrade"
C="$(http "$API/phone-queue/status")"; [ "$C" = "401" ] && ok "kö-status kräver inloggning (401)" || die "kö-status svarar $C utan inloggning (väntade 401)"
V="$(curl -s -m 20 "$API/phone-queue/voice")"; echo "$V" | grep -q '"hangup"' && ok "köns webhook svarar giltig JSON utan token ($V)" || die "köns webhook svarade inte med giltig JSON: $V"
T="$(mk "cd public_html && wp db query \"SELECT COUNT(*) FROM information_schema.COLUMNS WHERE table_schema=DATABASE() AND table_name LIKE '%mbp_portal_phone_queue' AND column_name='recalled_at'\" 2>/dev/null | tail -1")"
[ "$T" = "1" ] && ok "kolumnen recalled_at finns" || echo "  obs   kolumnen läggs till vid nästa anrop mot sajten (kontrollen fick inget svar)"

echo "== Portalens frontend (assets additivt, index.html sist)"
for f in portal-frontend/dist/assets/*; do
  b="$(basename "$f")"
  if [ "$(mk "ls $PORTAL/assets/$b 2>/dev/null | wc -l" | tr -d ' ')" = "0" ]; then mup "$f" "$PORTAL/assets/$b" || die "uppladdning $b"; echo "  uppladdad: assets/$b"; fi
done
for f in portal-frontend/dist/assets/*; do c="$(http $SITE/portal/assets/$(basename "$f"))"; [ "$c" = "200" ] || die "assets/$(basename "$f") svarar $c"; done; ok "alla assets i bygget svarar 200"
mup "portal-frontend/dist/index.html" "$PORTAL/index.html" || die "uppladdning index.html"
curl -s -m 20 "$SITE/portal/" | grep -q "$JS" && ok "portalen pekar på den nya bundlen $JS" || die "portalen pekar inte på $JS"

echo "== Slutkontroll"; check_same "slutkontroll"; ok "alla svar oförändrade jämfört med före"
junk="$(mk "find $MPLUG -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer (MBP)" || bad "macOS-skräp (MBP): $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-telefonko-ring-igen.sh rollback $BK)"
echo "Läsprov: ring in, tryck 1, ring in igen. Samtalet ska börja om, och kökortet visa begäran med raden Ringde in igen och knappen Ring upp."

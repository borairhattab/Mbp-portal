#!/bin/bash
# Driftsättning av portalens frontend: (1) klockan har flikar per verksamhet, (2) Avslå begäran och Ladda upp rättad PDF
# ligger i den gula rutan "Provitalia har begärt rättelse", (3) fakturering kan laddas ner som riktig Excel-fil (.xlsx) med
# summering per paket, (4) "spärra" i stället för "radera" vid fel patient och (5) ordernummer med prefix i portalen:
# NO4000 (niptonline), PV4000 (Provitalia), MBP4000 (minablodprover). Bara visning, WooCommerce-numret ändras inte.
# Bara frontend (assets additivt, index.html sist). Backend (tools/deploy-klocka-sms.sh) ska vara driftsatt först, annars
# visas inga flikar (portalen faller tillbaka på en enda lista, så inget går sönder).
# Bygget jämfördes mot live 2026-12-04: en baslinje byggd utan mina ändringar var byte för byte lika med live-bundlen
# index-MsmedI7H.js, så allt i nya bundlen utöver live är just dessa fem ändringar.
# (Källkoden mot baslinjen kontrollerades 2026-12-05: bara mina filer skiljer; bygget är index-bmOHv_7g.js.)
#
# FÖRE deploy: cd portal-frontend && npm run build   (bygger dist; förkontrollen kräver exakt den verifierade bundlen)
#   tools/deploy-portal-klocka-ui.sh check | deploy | rollback <mapp>
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
MODE="${1:-check}"
SSH_KEY="$HOME/.ssh/mbp_portal"; HOST="minablodprover.se@ssh.simply.com"
SITE="https://minablodprover.se"; API="$SITE/wp-json/mbp/v1"; NIPT="https://niptonline.se"; PORTAL="public_html/portal"
LIVE_INDEX_MD5="c18b9a3e827b000b4540cde004ac0b1a"   # live index.html när ändringen byggdes (2026-12-04)
LIVE_JS="assets/index-MsmedI7H.js"; LIVE_JS_MD5="4877af93b8ccda73d2360cd426b01817"   # live-bundlen som jämförelsen gjordes mot
mk()  { ssh -i "$SSH_KEY" -o BatchMode=yes "$HOST" "$@"; }
up()  { scp -q -i "$SSH_KEY" -o BatchMode=yes "$1" "$HOST:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
[ "$(mk "grep -c brandCounts public_html/wp-content/plugins/mbp-portal-api/includes/rest/order-events.php" | tr -d ' ')" != "0" ] && ok "backend med klockans brandCounts är driftsatt" || fail_pre "backend saknar brandCounts: kör tools/deploy-klocka-sms.sh först"
[ "$(mk "md5sum $PORTAL/index.html" | cut -c1-32)" = "$LIVE_INDEX_MD5" ] && ok "live index.html är den version ändringen byggdes på" || fail_pre "live index.html har ändrats sedan bygget – bygg om"
[ "$(curl -s -m 60 "$SITE/portal/$LIVE_JS" | md5s)" = "$LIVE_JS_MD5" ] && ok "live-bundlen $LIVE_JS är den som jämförelsen gjordes mot (md5 $LIVE_JS_MD5)" || fail_pre "live-bundlen har ändrats sedan jämförelsen – jämför och bygg om"
JS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' portal-frontend/dist/index.html | head -1)"
CSS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.css' portal-frontend/dist/index.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle"
[ -n "$CSS" ] && [ -f "portal-frontend/dist/$CSS" ] && ok "css $CSS finns" || fail_pre "dist saknar css"
EXPECT_JS="assets/index-bmOHv_7g.js"
[ "$JS" = "$EXPECT_JS" ] && ok "bundlen är exakt den som verifierades ($EXPECT_JS)" || fail_pre "dist innehåller $JS, väntade $EXPECT_JS: något har ändrats sedan verifieringen – jämför mot live på nytt"
grep -q "Ladda ner Excel" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "Ingen aktivitet i" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen innehåller Excel-knappen och klockans flikar" || fail_pre "bundlen är byggd före ändringen"
grep -q '"PV"' "portal-frontend/dist/$JS" 2>/dev/null && grep -q 'NO"' "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen innehåller ordernummerprefixen" || fail_pre "bundlen saknar ordernummerprefixen"
grep -q "Radera hela ordern" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen innehåller avbryt/radera (redan live)" || fail_pre "bundlen saknar avbryt/radera"
grep -q "Rättelse på samma order" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "Väntar provsvar" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen innehåller också tidigare ändringar (rättelse, Väntar provsvar)" || fail_pre "bundlen saknar tidigare ändringar"
grep -q "https://minablodprover.se" "portal-frontend/dist/$JS" 2>/dev/null && ok "API-adressen är inbyggd (.env.local användes)" || fail_pre "API-adressen saknas i bundlen"
[ "$(mk "ls $PORTAL/$JS 2>/dev/null | wc -l" | tr -d ' ')" = "0" ] && ok "bundlen ligger inte redan på live" || fail_pre "bundlen finns redan på live"
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "packages=$(curl -s -m 20 $API/niptonline/packages | md5s)"
  echo "nipt_home=$(http $NIPT/)"
  echo "nipt_chain=$(curl -s -m 20 -w ' %{http_code}' "$NIPT/wp-json/niptco/v1/nipt/nipt-process/status?token=ogiltig" | grep -o 'mbp_nipt_invalid_link\| [0-9]*$' | tr -d '\n')"
}
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "nipt_home=200" && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/portal-klocka-ui-$TS"
rollback() { local b="$1"; echo "== ÅTERSTÄLLER från $b"; mk "cp -p $b/portal-index.html $PORTAL/index.html" && echo "  återställt: portalens index.html" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $b"; echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/)"; }
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"; mk "mkdir -p $BK && cp -p $PORTAL/index.html $BK/portal-index.html && ls $BK" || { echo "BACKUP MISSLYCKADES"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== Portalens frontend (assets additivt, index.html sist)"
for f in portal-frontend/dist/assets/*; do
  b="$(basename "$f")"
  if [ "$(mk "ls $PORTAL/assets/$b 2>/dev/null | wc -l" | tr -d ' ')" = "0" ]; then up "$f" "$PORTAL/assets/$b" || die "uppladdning $b"; echo "  uppladdad: assets/$b"; fi
done
c="$(http $SITE/portal/$JS)"; [ "$c" = "200" ] && ok "bundlen svarar 200" || die "bundlen svarar $c"
c="$(http $SITE/portal/$CSS)"; [ "$c" = "200" ] && ok "css svarar 200" || die "css svarar $c"
for f in portal-frontend/dist/assets/*; do c="$(http $SITE/portal/assets/$(basename "$f"))"; [ "$c" = "200" ] || die "assets/$(basename "$f") svarar $c"; done; ok "alla assets i bygget svarar 200"
up "portal-frontend/dist/index.html" "$PORTAL/index.html" || die "uppladdning index.html"
curl -s -m 20 "$SITE/portal/" | grep -q "$JS" && ok "portalen pekar på den nya bundlen" || die "portalen pekar inte på $JS"
echo "== Slutkontroll"; check_same "slutkontroll"; ok "sajt, portal och niptonline oförändrade"
junk="$(mk "find $PORTAL -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-portal-klocka-ui.sh rollback $BK)"

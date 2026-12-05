#!/bin/bash
# Driftsättning av portalens frontend: avbryt order, ångra avbrytandet, radera hela ordern (Provitalia-kortet i orderdetaljen).
# Bara frontend (assets additivt, index.html sist). Backend (tools/deploy-avbryt.sh) ska vara driftsatt först,
# annars svarar knapparna 404.
# Bygget jämfördes mot live 2026-12-03: live-bundlen index-D03HNDN3.js är bit för bit lika med lokala dist före
# ändringen, och allt i den nya bundlen utöver live är avbryt/ångra/radera (15 nya texter, inga borttagna).
#
#   tools/deploy-portal-avbryt-ui.sh check | deploy | rollback <mapp>
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
MODE="${1:-check}"
SSH_KEY="$HOME/.ssh/mbp_portal"; HOST="minablodprover.se@ssh.simply.com"
SITE="https://minablodprover.se"; API="$SITE/wp-json/mbp/v1"; NIPT="https://niptonline.se"; PORTAL="public_html/portal"
LIVE_INDEX_MD5="c680a9f49955d11930c5ab5055bf624b"   # live index.html när ändringen byggdes (2026-12-03)
LIVE_JS="assets/index-D03HNDN3.js"; LIVE_JS_MD5="7999a4c6b15430a6a83fa42ea6463978"   # live-bundlen som jämförelsen gjordes mot
mk()  { ssh -i "$SSH_KEY" -o BatchMode=yes "$HOST" "$@"; }
up()  { scp -q -i "$SSH_KEY" -o BatchMode=yes "$1" "$HOST:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
[ "$(curl -s -m 20 "$API" | grep -c 'provitalia/cancel')" != "0" ] && ok "backend med avbryt/radera är driftsatt (rutten finns)" || fail_pre "backend saknar avbryt/radera: kör tools/deploy-avbryt.sh först"
[ "$(mk "md5sum $PORTAL/index.html" | cut -c1-32)" = "$LIVE_INDEX_MD5" ] && ok "live index.html är den version ändringen byggdes på" || fail_pre "live index.html har ändrats sedan bygget – bygg om"
[ "$(curl -s -m 60 "$SITE/portal/$LIVE_JS" | md5s)" = "$LIVE_JS_MD5" ] && ok "live-bundlen $LIVE_JS är den som jämförelsen gjordes mot (md5 $LIVE_JS_MD5)" || fail_pre "live-bundlen har ändrats sedan jämförelsen – jämför och bygg om"
JS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' portal-frontend/dist/index.html | head -1)"
CSS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.css' portal-frontend/dist/index.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle"
[ -n "$CSS" ] && [ -f "portal-frontend/dist/$CSS" ] && ok "css $CSS finns" || fail_pre "dist saknar css"
grep -q "Radera hela ordern" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen innehåller avbryt/radera" || fail_pre "bundlen är byggd före ändringen"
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

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/portal-avbryt-ui-$TS"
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
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-portal-avbryt-ui.sh rollback $BK)"

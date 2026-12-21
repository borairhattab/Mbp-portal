#!/bin/bash
# Driftsättning: klinikportalen anropar samma adress som sidan visas från på minablodprover.se (med eller utan www, http eller https).
# Bakgrund: servern släpper bara in webbläsaranrop (CORS) från https://minablodprover.se. Den som öppnade www.minablodprover.se/klinik
# fick "Failed to fetch" vid inloggning. Bara frontend: nya klinik-bundlen läggs till bland assets, sedan byts public_html/klinik/index.html.
# Ingen PHP rörs. Baslinjen (bygge utan ändringen) gav exakt den bundle live pekar på (klinik-6JFZmUzg.js).
#
# FÖRE deploy: cd portal-frontend && npm run build:klinik
#   tools/deploy-klinik-adress.sh check | deploy | rollback <mapp>
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
MODE="${1:-check}"
SSH_KEY="$HOME/.ssh/mbp_portal"; HOST="minablodprover.se@ssh.simply.com"
SITE="https://minablodprover.se"; API="$SITE/wp-json/mbp/v1"; NIPT="https://niptonline.se"; PORTAL="public_html/portal"; KLINIK="public_html/klinik"
mk()  { ssh -i "$SSH_KEY" -o BatchMode=yes "$HOST" "$@"; }
up()  { scp -q -i "$SSH_KEY" -o BatchMode=yes "$1" "$HOST:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
JS="$(grep -o 'assets/klinik-[A-Za-z0-9_-]*\.js' portal-frontend/dist-klinik/klinik.html | head -1)"
CSS="$(grep -o 'assets/klinik-[A-Za-z0-9_-]*\.css' portal-frontend/dist-klinik/klinik.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist-klinik/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle"
[ -n "$CSS" ] && [ -f "portal-frontend/dist-klinik/$CSS" ] && ok "css $CSS finns" || fail_pre "dist saknar css"
LIVE_REF="$(curl -s -m 20 "$SITE/klinik/" | grep -o 'assets/klinik-[A-Za-z0-9_-]*\.js' | head -1)"
[ "$LIVE_REF" = "assets/klinik-6JFZmUzg.js" ] && ok "live pekar på bundlen som baslinjen byggdes mot ($LIVE_REF)" || fail_pre "live pekar på $LIVE_REF, väntade assets/klinik-6JFZmUzg.js – jämför och bygg om"
grep -qF '(^|\.)minablodprover\.se$' "portal-frontend/dist-klinik/$JS" 2>/dev/null && ok "bundlen innehåller adressregeln" || fail_pre "bundlen saknar adressregeln"
grep -q "https://minablodprover.se" "portal-frontend/dist-klinik/$JS" 2>/dev/null && ok "API-adressen är inbyggd (.env.local användes)" || fail_pre "API-adressen saknas i bundlen"
[ "$(mk "ls $PORTAL/$JS 2>/dev/null | wc -l" | tr -d ' ')" = "0" ] && ok "bundlen ligger inte redan på live" || fail_pre "bundlen finns redan på live"
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "klinik=$(http $SITE/klinik/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "packages=$(curl -s -m 20 $API/niptonline/packages | md5s)"
  echo "nipt_home=$(http $NIPT/)"
  echo "nipt_chain=$(curl -s -m 20 -w ' %{http_code}' "$NIPT/wp-json/niptco/v1/nipt/nipt-process/status?token=ogiltig" | grep -o 'mbp_nipt_invalid_link\| [0-9]*$' | tr -d '\n')"
}
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "nipt_home=200" && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/klinik-adress-$TS"
rollback() { local b="$1"; echo "== ÅTERSTÄLLER från $b"; mk "cp -p $b/klinik-index.html $KLINIK/index.html" && echo "  återställt: klinikportalens index.html" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $b"; echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/)"; }
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"; mk "mkdir -p $BK && cp -p $KLINIK/index.html $BK/klinik-index.html && ls $BK" || { echo "BACKUP MISSLYCKADES"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== Klinikportalens frontend (assets additivt, index.html sist)"
for f in portal-frontend/dist-klinik/assets/*; do
  b="$(basename "$f")"
  if [ "$(mk "ls $PORTAL/assets/$b 2>/dev/null | wc -l" | tr -d ' ')" = "0" ]; then up "$f" "$PORTAL/assets/$b" || die "uppladdning $b"; echo "  uppladdad: assets/$b"; fi
done
c="$(http $SITE/portal/$JS)"; [ "$c" = "200" ] && ok "bundlen svarar 200" || die "bundlen svarar $c"
c="$(http $SITE/portal/$CSS)"; [ "$c" = "200" ] && ok "css svarar 200" || die "css svarar $c"
for f in portal-frontend/dist-klinik/assets/*; do c="$(http $SITE/portal/assets/$(basename "$f"))"; [ "$c" = "200" ] || die "assets/$(basename "$f") svarar $c"; done; ok "alla assets i bygget svarar 200"
up "portal-frontend/dist-klinik/klinik.html" "$KLINIK/index.html" || die "uppladdning index.html"
curl -s -m 20 "$SITE/klinik/" | grep -q "$JS" && ok "klinikportalen pekar på den nya bundlen" || die "klinikportalen pekar inte på $JS"
echo "== Slutkontroll"; check_same "slutkontroll"; ok "sajt, portal och niptonline oförändrade"
junk="$(mk "find $PORTAL -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-klinik-adress.sh rollback $BK)"

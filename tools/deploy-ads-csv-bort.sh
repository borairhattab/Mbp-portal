#!/bin/bash
# Driftsättning: Google Ads-CSV-exporten (offline-konverteringar) tas bort. FRONTEND + mu-plugin.
# Beslut 2026-12-13: vi rapporterar inget till Google (GDPR). Ägarens OK att ta bort och deploya: 2026-12-30.
#   Frontend: fliken Inställningar > Google Ads (kortet "Köpsignal till Google Ads") och API-anropen mot /ads/conversions är borta.
#   Server:   mu-pluginet public_html/wp-content/mu-plugins/mbp-ads-conversions.php tas bort (efter backup). Rutten /mbp/v1/ads/conversions försvinner.
# RÖRS INTE: Ekonomi > Google Ads (annonskostnader, /ads/ingest, /ads/settings m.m.), gclid/annonsattribution på ordrar, checkout.
#
#   tools/deploy-ads-csv-bort.sh check            – läser bara
#   tools/deploy-ads-csv-bort.sh deploy           – backup, frontend, borttagning, kontroller, automatisk återställning vid fel
#   tools/deploy-ads-csv-bort.sh rollback <mapp>  – återställer mu-pluginet och portalens index.html från en backup
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
SSH_KEY="$HOME/.ssh/mbp_portal"; HOST="minablodprover.se@ssh.simply.com"
SITE="https://minablodprover.se"; NIPT="https://niptonline.se"; API="$SITE/wp-json/mbp/v1"
MU="public_html/wp-content/mu-plugins"; MUF="mbp-ads-conversions.php"; PORTAL="public_html/portal"
mk()  { ssh -i "$SSH_KEY" -o BatchMode=yes -o ConnectTimeout=30 "$HOST" "$@"; }
up()  { scp -q -i "$SSH_KEY" -o BatchMode=yes "$1" "$HOST:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
[ ! -f "wordpress-plugin/mu-plugins/$MUF" ] && ok "mu-pluginet är borttaget lokalt" || fail_pre "mu-pluginet finns kvar lokalt"
JS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' portal-frontend/dist/index.html | head -1)"
CSS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.css' portal-frontend/dist/index.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle"
[ -n "$CSS" ] && [ -f "portal-frontend/dist/$CSS" ] && ok "css $CSS finns" || fail_pre "dist saknar css"
! grep -q "Köpsignal till Google Ads" "portal-frontend/dist/$JS" 2>/dev/null && ! grep -q "ads/conversions" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen saknar Ads-exporten" || fail_pre "bundlen innehåller fortfarande Ads-exporten"
grep -q "Koppla Google Ads" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "Skapa nyckel och skript" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen har kvar ekonomins annonskort" || fail_pre "ekonomins annonskort saknas i bundlen"
grep -q "https://minablodprover.se" "portal-frontend/dist/$JS" 2>/dev/null && ok "API-adressen är inbyggd" || fail_pre "API-adressen saknas i bundlen"
[ -z "$(git status --porcelain portal-frontend/src portal-frontend/dist wordpress-plugin)" ] && ok "arbetsytan är committad" || fail_pre "ocommittade ändringar"
tools/run-php-tests.sh >/dev/null 2>&1 && ok "PHP-testerna är gröna" || fail_pre "PHP-testerna är inte gröna (kör tools/run-php-tests.sh)"
[ "$(mk "ls $MU/$MUF 2>/dev/null | wc -l" | tr -d ' ')" = "1" ] && ok "mu-pluginet finns på live (ska tas bort)" || fail_pre "mu-pluginet finns inte på live"
[ "$(mk "ls $PORTAL/$JS 2>/dev/null | wc -l" | tr -d ' ')" = "0" ] && ok "bundlen ligger inte redan på live" || fail_pre "bundlen finns redan på live"

snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "packages=$(curl -s -m 20 $API/niptonline/packages | md5s)"
  echo "partner_guard=$(mbp_partner_guard)"; echo "nipt_home=$(http $NIPT/)"
  echo "finance=$(http $API/finance/summary)"; echo "ads_settings=$(http $API/ads/settings)"
}
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" && echo "$BEFORE" | grep -q "nipt_home=200" && echo "$BEFORE" | grep -q "finance=401" && echo "$BEFORE" | grep -q "ads_settings=401" && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har ändrats."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget ändrat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/ads-csv-bort-$TS"
rollback() {
  local b="$1"
  echo "== ÅTERSTÄLLER från $b"
  mk "cp -p $b/$MUF $MU/$MUF" && echo "  återställt: mu-pluginet" || echo "  ÅTERSTÄLLNINGEN AV mu-pluginet MISSLYCKADES – backup: $b"
  mk "cp -p $b/portal-index.html $PORTAL/index.html" && echo "  återställt: portalens index.html"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) partner=$(mbp_partner_guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
mk "mkdir -p $BK && cp -p $MU/$MUF $BK/$MUF && cp -p $PORTAL/index.html $BK/portal-index.html && ls $BK" || { echo "BACKUP MISSLYCKADES"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== Portalens frontend (assets additivt, index.html sist)"
for f in portal-frontend/dist/assets/*; do
  b="$(basename "$f")"
  if [ "$(mk "ls $PORTAL/assets/$b 2>/dev/null | wc -l" | tr -d ' ')" = "0" ]; then up "$f" "$PORTAL/assets/$b" || die "uppladdning $b"; echo "  uppladdad: assets/$b"; fi
done
for f in portal-frontend/dist/assets/*; do c="$(http $SITE/portal/assets/$(basename "$f"))"; [ "$c" = "200" ] || die "assets/$(basename "$f") svarar $c"; done; ok "alla assets i bygget svarar 200"
up "portal-frontend/dist/index.html" "$PORTAL/index.html" || die "uppladdning index.html"
curl -s -m 20 "$SITE/portal/" | grep -q "$JS" && ok "portalen pekar på den nya bundlen" || die "portalen pekar inte på $JS"

echo "== Server: mu-pluginet tas bort"
mk "rm -f $MU/$MUF" || die "kunde inte ta bort mu-pluginet"
[ "$(mk "ls $MU/$MUF 2>/dev/null | wc -l" | tr -d ' ')" = "0" ] && ok "mu-pluginet är borta" || die "mu-pluginet ligger kvar"
sleep 2
R="$(curl -s -m 20 "$API" | grep -Ec 'ads\\?/conversions')"
[ "$R" = "0" ] && ok "rutten /ads/conversions finns inte längre" || die "rutten /ads/conversions finns kvar i REST-indexet"
R="$(curl -s -m 20 "$API" | grep -Ec 'ads\\?/ingest')"
[ "$R" != "0" ] && ok "ekonomins annonsrutter är kvar (/ads/ingest)" || die "ekonomins annonsrutter försvann"
for i in 1 2 3; do G="$(mbp_partner_guard /mbp/v1/partner/orders/PV-FINNS-INTE)"; [ "$G" = "ok" ] && break; echo "  (partner-kontroll försök $i: $G, provar igen)"; sleep 8; done
[ "$G" = "ok" ] && ok "partner-API:t kräver fortsatt nyckel" || die "partner-kontrollen gav: $G"

echo "== Slutkontroll"
sleep 5; check_same "slutkontroll"; ok "sajt, portal, niptonline, ekonomi och partner-API oförändrade"
junk="$(mk "find $MU $PORTAL -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-ads-csv-bort.sh rollback $BK)"
echo "Kör nu: tools/live-sync.sh check"

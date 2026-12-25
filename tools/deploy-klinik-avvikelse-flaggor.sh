#!/bin/bash
# Driftsättning: i klinikportalens Avvikelser får niptonline.se en svensk flagga och niptonline.no en norsk flagga framför namnet i verksamhetsvalet
# (små SVG-flaggor, syns även på Windows). Bara klinikportalens frontend (public_html/klinik/index.html + nya assets). Ingen backend, ingen
# databas, personalportalen och pluginet rörs inte.
#
#   tools/deploy-klinik-avvikelse-flaggor.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
PORTAL="public_html/portal"; KLINIK="public_html/klinik"
SITE="https://minablodprover.se"; API="$SITE/wp-json/mbp/v1"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
mup() { scp -q -i "$MKEY" -o BatchMode=yes "$1" "$MH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

guard() { local r i; for i in 1 2 3 4; do r="$(mbp_partner_guard)"; [ "$r" = "FEL(inget svar från servern)" ] || break; sleep 20; done; echo "$r"; }
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "nipt_home=$(http https://niptonline.se/)"
  echo "partner_guard=$(guard)"
}
routes_state() { echo "clinic_me=$(http $API/clinic/me)"; echo "clinic_patients=$(http $API/clinic/patients)"; }
ROUTES_OK="$(printf 'clinic_me=401\nclinic_patients=401')"
db_state() {
  mk "cd public_html && wp eval 'global \$wpdb; \$p=\$wpdb->prefix; echo \"CL:\".\$wpdb->get_var(\"SELECT COUNT(*) FROM {\$p}mbp_clinics\").\":\".\$wpdb->get_var(\"SELECT COUNT(*) FROM {\$p}mbp_clinic_users\").\":\".\$wpdb->get_var(\"SELECT COUNT(*) FROM {\$p}mbp_clinic_kits\").\":\".\$wpdb->get_var(\"SELECT name FROM {\$p}mbp_clinics ORDER BY id LIMIT 1\").\":CL\";' 2>/dev/null | grep -o 'CL:.*:CL'" 2>/dev/null | head -1
}
retry_db() { local v i; for i in 1 2 3; do v="$(db_state)"; [ -n "$v" ] && { echo "$v"; return; }; sleep 5; done; }

echo "== Förkontroller"
KJS="$(grep -o 'assets/klinik-[A-Za-z0-9_-]*\.js' portal-frontend/dist-klinik/klinik.html | head -1)"
KCSS="$(grep -o 'assets/klinik-[A-Za-z0-9_-]*\.css' portal-frontend/dist-klinik/klinik.html | head -1)"
[ -n "$KJS" ] && [ -f "portal-frontend/dist-klinik/$KJS" ] && ok "klinikbundle $KJS finns" || fail_pre "dist-klinik saknar bundle (kör npm run build:klinik)"
[ -n "$KCSS" ] && [ -f "portal-frontend/dist-klinik/$KCSS" ] && ok "klinik-css $KCSS finns" || fail_pre "dist-klinik saknar css"
grep -q "#006AA7" "portal-frontend/dist-klinik/$KJS" 2>/dev/null && grep -q "#BA0C2F" "portal-frontend/dist-klinik/$KJS" 2>/dev/null && ok "klinikbundlen innehåller flaggorna" || fail_pre "klinikbundlen är byggd före ändringen"
grep -q "Vilken verksamhet gäller avvikelsen" "portal-frontend/dist-klinik/$KJS" 2>/dev/null && grep -q "Signera avtalet" "portal-frontend/dist-klinik/$KJS" 2>/dev/null && grep -q "Boka en patient den här dagen" "portal-frontend/dist-klinik/$KJS" 2>/dev/null && ok "bundlen innehåller också Avvikelser, Avtal och Tidbok" || fail_pre "klinikbundlen saknar tidigare live-ändringar – bygg om från aktuell main"
LIVE_K="$(curl -s -m 20 "$SITE/klinik/" | grep -o 'assets/klinik-[A-Za-z0-9_-]*\.js' | head -1)"
[ "$LIVE_K" = "assets/klinik-DajWBzzm.js" ] && ok "klinikportalen på live pekar på bundlen som baslinjen byggdes mot ($LIVE_K)" || fail_pre "klinikportalen på live pekar på $LIVE_K, väntade assets/klinik-DajWBzzm.js – jämför och bygg om"
grep -q "https://minablodprover.se" "portal-frontend/dist-klinik/$KJS" 2>/dev/null && ok "API-adressen är inbyggd" || fail_pre "API-adressen saknas i bundlen"
[ "$(http $SITE/portal/logo-niptonline.png)" = "200" ] && ok "logotypen finns på servern" || fail_pre "logotypen /portal/logo-niptonline.png saknas på servern"
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
[ "$(routes_state)" = "$ROUTES_OK" ] && ok "klinikrutterna finns och kräver inloggning" || fail_pre "klinikrutterna svarar inte som väntat"
KEXIST="$(mk "[ -f $KLINIK/index.html ] && echo finns || echo saknas")"
[ "$KEXIST" = "finns" ] && ok "klinikportalens sida finns (byts)" || fail_pre "public_html/klinik/index.html saknas"
DB_BEFORE="$(retry_db)"; [ -n "$DB_BEFORE" ] && ok "klinikdata före: $DB_BEFORE" || fail_pre "kunde inte läsa klinikdata"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/klinik-avvikelse-flaggor-$TS"
rollback() {
  local b="$1"
  echo "== ÅTERSTÄLLER från $b"
  mk "cp -p $b/klinik-index.html $KLINIK/index.html" && echo "  återställt: klinikportalens index.html" || echo "  ÅTERSTÄLLNINGEN AV KLINIKSIDAN MISSLYCKADES – backup: $b"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) partner=$(guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
mk "mkdir -p $BK && cp -p $KLINIK/index.html $BK/klinik-index.html && ls $BK | wc -l" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== Frontend (assets additivt, sidan sist)"
for f in portal-frontend/dist-klinik/assets/*; do
  b="$(basename "$f")"
  if [ "$(mk "ls $PORTAL/assets/$b 2>/dev/null | wc -l" | tr -d ' ')" = "0" ]; then mup "$f" "$PORTAL/assets/$b" || die "uppladdning $b"; echo "  uppladdad: assets/$b"; fi
done
for f in $KJS $KCSS; do c="$(http $SITE/portal/$f)"; [ "$c" = "200" ] || die "$f svarar $c"; done; ok "bundlarna svarar 200"
mup "portal-frontend/dist-klinik/klinik.html" "$KLINIK/index.html" || die "uppladdning klinikportalens sida"
KC="$(curl -s -m 20 -o /tmp/mbp_klinik_page_$$.html -w '%{http_code}' $SITE/klinik/)"
[ "$KC" = "200" ] && grep -q "$KJS" /tmp/mbp_klinik_page_$$.html && ok "$SITE/klinik/ svarar 200 och pekar på $KJS" || { rm -f /tmp/mbp_klinik_page_$$.html; die "klinikportalens sida svarar $KC eller pekar fel"; }
rm -f /tmp/mbp_klinik_page_$$.html
echo "== Slutkontroll"; check_same "slutkontroll"; ok "sajt, portal och niptonline oförändrade"
[ "$(routes_state)" = "$ROUTES_OK" ] && ok "klinikrutterna fortfarande på plats" || die "klinikrutterna svarar inte som väntat efter frontend"
DB="$(retry_db)"; [ "$DB" = "$DB_BEFORE" ] && ok "klinikdata oförändrad" || die "klinikdata ändrades: före $DB_BEFORE, efter $DB"
junk="$(mk "find $PORTAL $KLINIK -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-klinik-avvikelse-flaggor.sh rollback $BK)"
echo "Nästa: logga in i klinikportalen, öppna Avvikelser och kontrollera flaggorna vid niptonline.se och niptonline.no."

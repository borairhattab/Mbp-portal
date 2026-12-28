#!/bin/bash
# Driftsättning: skanning av Provkit-ID sparar direkt, utan klick på Spara.
#  - Personalportalen (Provkit-ID-fältet på ordern): skanning sparar ID:t direkt. Fel siffra rättas med pennan + Spara. "Nytt kit" och
#    spärr-dialogen "Provkit-ID saknas" är oförändrade (de nollställer/mejlar, så där bekräftar man fortfarande).
#  - Inställningar > Kliniker: skannat kit tilldelas kliniken direkt; avvisad kod hamnar i rutan för rättning.
#  - Klinikportalen: skanna registrerar provtagningen direkt (kräver ikryssad legitimationskontroll); fel kit rättas med "Ångra registreringen".
# Bara frontend (assets additivt, båda index.html sist). Ingen backend, databas eller order ändras av driftsättningen.
#
#   tools/deploy-skanna-spara.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
PORTAL="public_html/portal"; KLINIK="public_html/klinik"
NIPT="https://niptonline.se"; SITE="https://minablodprover.se"; API="$SITE/wp-json/mbp/v1"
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
JS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' portal-frontend/dist/index.html | head -1)"
CSS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.css' portal-frontend/dist/index.html | head -1)"
KJS="$(grep -o 'assets/klinik-[A-Za-z0-9_-]*\.js' portal-frontend/dist-klinik/klinik.html | head -1)"
KCSS="$(grep -o 'assets/klinik-[A-Za-z0-9_-]*\.css' portal-frontend/dist-klinik/klinik.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle (kör npm run build)"
[ -n "$CSS" ] && [ -f "portal-frontend/dist/$CSS" ] && ok "css $CSS finns" || fail_pre "dist saknar css"
[ -n "$KJS" ] && [ -f "portal-frontend/dist-klinik/$KJS" ] && ok "klinikbundle $KJS finns" || fail_pre "dist-klinik saknar bundle (kör npm run build:klinik)"
[ -n "$KCSS" ] && [ -f "portal-frontend/dist-klinik/$KCSS" ] && ok "klinik-css $KCSS finns" || fail_pre "dist-klinik saknar css"
# Klinikportalens klinikbundle och personalportalens ligger båda i dist-klinik/dist; ändringen finns i respektive bygge.
grep -rq "Skanna och registrera" portal-frontend/dist-klinik/assets/ 2>/dev/null && ok "klinikbundlen innehåller 'Skanna och registrera'" || fail_pre "klinikbundlen är byggd före ändringen"
grep -rq "Skannat och sparar" portal-frontend/dist/assets/ 2>/dev/null && ok "personalbundlen innehåller autospar-texten" || fail_pre "personalbundlen är byggd före ändringen"
grep -q "https://minablodprover.se" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "https://minablodprover.se" "portal-frontend/dist-klinik/$KJS" 2>/dev/null && ok "API-adressen är inbyggd i båda" || fail_pre "API-adressen saknas i en bundle"
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
[ "$(routes_state)" = "$ROUTES_OK" ] && ok "klinikrutterna finns och kräver inloggning" || fail_pre "klinikrutterna svarar inte som väntat"
KEXIST="$(mk "[ -f $KLINIK/index.html ] && [ -f $PORTAL/index.html ] && echo finns || echo saknas")"
[ "$KEXIST" = "finns" ] && ok "båda index.html finns på servern (byts)" || fail_pre "index.html saknas för portal eller klinik"
DB_BEFORE="$(retry_db)"; [ -n "$DB_BEFORE" ] && ok "klinikdata före: $DB_BEFORE" || fail_pre "kunde inte läsa klinikdata"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/skanna-spara-$TS"
rollback() {
  local b="$1"
  echo "== ÅTERSTÄLLER från $b"
  mk "cp -p $b/klinik-index.html $KLINIK/index.html && cp -p $b/portal-index.html $PORTAL/index.html" && echo "  återställt: klinikportalens och personalportalens index.html" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $b"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) partner=$(guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
mk "mkdir -p $BK && cp -p $KLINIK/index.html $BK/klinik-index.html && cp -p $PORTAL/index.html $BK/portal-index.html && ls $BK | wc -l" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== Frontend (assets additivt, sidorna sist)"
for f in portal-frontend/dist/assets/* portal-frontend/dist-klinik/assets/*; do
  b="$(basename "$f")"
  if [ "$(mk "ls $PORTAL/assets/$b 2>/dev/null | wc -l" | tr -d ' ')" = "0" ]; then mup "$f" "$PORTAL/assets/$b" || die "uppladdning $b"; echo "  uppladdad: assets/$b"; fi
done
for f in $JS $CSS $KJS $KCSS; do c="$(http $SITE/portal/$f)"; [ "$c" = "200" ] || die "$f svarar $c"; done; ok "bundlarna svarar 200"
mup "portal-frontend/dist/index.html" "$PORTAL/index.html" || die "uppladdning personalportalens sida"
mup "portal-frontend/dist-klinik/klinik.html" "$KLINIK/index.html" || die "uppladdning klinikportalens sida"
PC="$(curl -s -m 20 -o /tmp/mbp_skanna_portal_$$.html -w '%{http_code}' $SITE/portal/)"
[ "$PC" = "200" ] && grep -q "$JS" /tmp/mbp_skanna_portal_$$.html && ok "$SITE/portal/ svarar 200 och pekar på $JS" || { rm -f /tmp/mbp_skanna_portal_$$.html; die "personalportalens sida svarar $PC eller pekar fel"; }
KC="$(curl -s -m 20 -o /tmp/mbp_klinik_page_$$.html -w '%{http_code}' $SITE/klinik/)"
[ "$KC" = "200" ] && grep -q "$KJS" /tmp/mbp_klinik_page_$$.html && ok "$SITE/klinik/ svarar 200 och pekar på $KJS" || { rm -f /tmp/mbp_klinik_page_$$.html /tmp/mbp_skanna_portal_$$.html; die "klinikportalens sida svarar $KC eller pekar fel"; }
rm -f /tmp/mbp_klinik_page_$$.html /tmp/mbp_skanna_portal_$$.html
echo "== Slutkontroll"; check_same "slutkontroll"; ok "sajt, portal och niptonline oförändrade"
[ "$(routes_state)" = "$ROUTES_OK" ] && ok "klinikrutterna fortfarande på plats" || die "klinikrutterna svarar inte som väntat efter frontend"
DB="$(retry_db)"; [ "$DB" = "$DB_BEFORE" ] && ok "klinikdata oförändrad" || die "klinikdata ändrades: före $DB_BEFORE, efter $DB"
junk="$(mk "find $PORTAL $KLINIK -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-skanna-spara.sh rollback $BK)"
echo "Nästa: hård omladdning av portalen och /klinik/ (Cmd+Shift+R), prova sedan en skanning."

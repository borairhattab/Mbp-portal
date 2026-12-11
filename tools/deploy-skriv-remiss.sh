#!/bin/bash
# Driftsättning: "Skriv remiss" i orderdetaljen (niptonline).
#   MBP (plugin mbp-portal-api):
#     includes/rest/referral.php   – NY: GET /orders/{id}/referral-prefill (underlag till formuläret)
#     mbp-portal-api.php           – laddar och registrerar rutten
#     includes/niptonline-delivery.php – nedladdad remiss heter remiss-<ordernummer>.pdf
#   niptonline.se (plugin niptonline-checkout):
#     includes/nipt-process.php    – patientsidan använder serverns filnamn för remissen
#   Portalens frontend: formulär + PDF-bygge. PDF:en sparas via den befintliga remiss-uppladdningen.
# Ingen databas ändras och inget skickas till någon patient.
#
# FÖRE deploy: cd portal-frontend && npm run build
#   tools/deploy-skriv-remiss.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
NKEY="$HOME/.ssh/niptonline_portal"; NH="niptonline.se@ssh.simply.com"; NIPT="https://niptonline.se"
NPLUG="public_html/wp-content/plugins/niptonline-checkout"; LN="wordpress-plugin/niptonline-checkout"; NF="includes/nipt-process.php"
DLV="includes/niptonline-delivery.php"
SITE="https://minablodprover.se"; API="$SITE/wp-json/mbp/v1"
MPLUG="public_html/wp-content/plugins/mbp-portal-api"; PORTAL="public_html/portal"
LM="wordpress-plugin/mbp-portal-api"
NEW="includes/rest/referral.php"; MAIN="mbp-portal-api.php"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
mup() { scp -q -i "$MKEY" -o BatchMode=yes "$1" "$MH:$2"; }
nk()  { ssh -i "$NKEY" -o BatchMode=yes -o ConnectTimeout=30 "$NH" "$@"; }
nup() { scp -q -i "$NKEY" -o BatchMode=yes "$1" "$NH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
[ -f "$LN/$NF" ] && grep -q "content-disposition" "$LN/$NF" && ok "lokal patientsida använder serverns filnamn" || fail_pre "lokal nipt-process.php saknar ändringen"
for f in $NEW $MAIN $DLV; do [ -f "$LM/$f" ] && ok "finns lokalt: $f" || fail_pre "saknas lokalt: $f"; done
grep -q "mbp_portal_register_referral_routes();" "$LM/$MAIN" && grep -q "includes/rest/referral.php" "$LM/$MAIN" && ok "huvudfilen laddar remissrutten" || fail_pre "huvudfilen laddar inte remissrutten"
tools/run-php-tests.sh >/dev/null 2>&1 && ok "PHP-testerna är gröna" || fail_pre "PHP-testerna är inte gröna (kör tools/run-php-tests.sh)"
JS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' portal-frontend/dist/index.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle (kör npm run build)"
grep -q "referral-prefill" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen innehåller Skriv remiss" || fail_pre "bundlen är byggd före ändringen"
grep -q "https://minablodprover.se" "portal-frontend/dist/$JS" 2>/dev/null && ok "API-adressen är inbyggd" || fail_pre "API-adressen saknas i bundlen"

# Servern svarar ibland inte alls på kontrollen (SSH/wp-cli). Prova igen vid uteblivet svar, aldrig vid ett riktigt fel.
guard() { local r i; for i in 1 2 3; do r="$(mbp_partner_guard)"; [ "$r" = "FEL(inget svar från servern)" ] || break; sleep 3; done; echo "$r"; }

snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "packages=$(curl -s -m 20 $API/niptonline/packages | md5s)"
  echo "nipt_home=$(http $NIPT/)"; echo "nipt_chain=$(curl -s -m 20 -w ' %{http_code}' "$NIPT/wp-json/niptco/v1/nipt/nipt-process/status?token=ogiltig" | grep -o 'mbp_nipt_invalid_link\| [0-9]*$' | tr -d '\n')"
  echo "partner_guard=$(guard)"; echo "sampling_form=$(http "$API/sampling-time/form?token=ogiltig")"
}
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" && echo "$BEFORE" | grep -q "nipt_home=200" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/skriv-remiss-$TS"
rollback() {
  local b="$1"
  echo "== ÅTERSTÄLLER från $b"
  mk "test -f $b/portal-index.html && cp -p $b/portal-index.html $PORTAL/index.html" && echo "  återställt: portalens index.html"
  nk "cp -p $b/n-nipt-process.php $NPLUG/$NF" && echo "  återställt (niptonline): $NF" || echo "  ÅTERSTÄLLNINGEN AV niptonline $NF MISSLYCKADES – backup: $b"
  mk "cp -p $b/niptonline-delivery.php $MPLUG/$DLV" && echo "  återställt (MBP): $DLV" || echo "  ÅTERSTÄLLNINGEN AV $DLV MISSLYCKADES – backup: $b"
  # Huvudfilen först: därefter laddar inget den nya filen, och den kan tas bort.
  # Fanns remissfilen före deployen läggs den tillbaka, annars tas den bort.
  mk "cp -p $b/$MAIN $MPLUG/$MAIN && if [ -f $b/referral.php ]; then cp -p $b/referral.php $MPLUG/$NEW; else rm -f $MPLUG/$NEW; fi" && echo "  återställt (MBP): $MAIN och $NEW" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $b"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) partner=$(guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
mk "mkdir -p $BK && cp -p $MPLUG/$MAIN $BK/$MAIN && cp -p $PORTAL/index.html $BK/portal-index.html && cp -p $MPLUG/$DLV $BK/niptonline-delivery.php && { [ ! -f $MPLUG/$NEW ] || cp -p $MPLUG/$NEW $BK/referral.php; } && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
nk "mkdir -p $BK && cp -p $NPLUG/$NF $BK/n-nipt-process.php && ls $BK" || { echo "BACKUP (niptonline) MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== MBP-backend (nya filen först, huvudfilen sist)"
mup "$LM/$NEW" "$MPLUG/$NEW.ny" && mk "php -l $MPLUG/$NEW.ny >/dev/null && mv $MPLUG/$NEW.ny $MPLUG/$NEW" || die "uppladdning/php -l $NEW"
ok "uppladdad och lintad: $NEW"
mup "$LM/$DLV" "$MPLUG/$DLV.ny" && mk "php -l $MPLUG/$DLV.ny >/dev/null && mv $MPLUG/$DLV.ny $MPLUG/$DLV" || die "uppladdning/php -l $DLV"
ok "uppladdad och lintad: $DLV"
mup "$LM/$MAIN" "$MPLUG/$MAIN.ny" && mk "php -l $MPLUG/$MAIN.ny >/dev/null && mv $MPLUG/$MAIN.ny $MPLUG/$MAIN" || die "uppladdning/php -l $MAIN"
ok "uppladdad och lintad: $MAIN"
sleep 2; check_same "efter MBP-backend"; ok "sajt, portal, niptonline-kassa, patientformulär och partner-API oförändrade"
C="$(http "$API/orders/1/referral-prefill")"
[ "$C" = "401" ] && ok "remissrutten finns och kräver inloggning (401)" || die "remissrutten svarar $C utan inloggning (väntade 401)"

echo "== Portalens frontend (assets additivt, index.html sist)"
for f in portal-frontend/dist/assets/*; do
  b="$(basename "$f")"
  if [ "$(mk "ls $PORTAL/assets/$b 2>/dev/null | wc -l" | tr -d ' ')" = "0" ]; then mup "$f" "$PORTAL/assets/$b" || die "uppladdning $b"; echo "  uppladdad: assets/$b"; fi
done
for f in portal-frontend/dist/assets/*; do c="$(http $SITE/portal/assets/$(basename "$f"))"; [ "$c" = "200" ] || die "assets/$(basename "$f") svarar $c"; done; ok "alla assets i bygget svarar 200"
mup "portal-frontend/dist/index.html" "$PORTAL/index.html" || die "uppladdning index.html"
curl -s -m 20 "$SITE/portal/" | grep -q "$JS" && ok "portalen pekar på den nya bundlen $JS" || die "portalen pekar inte på $JS"

echo "== niptonline.se (patientsidan)"
nup "$LN/$NF" "$NPLUG/$NF.ny" && nk "php -l $NPLUG/$NF.ny >/dev/null && mv $NPLUG/$NF.ny $NPLUG/$NF" || die "uppladdning/php -l niptonline $NF"
nk "grep -q 'content-disposition' $NPLUG/$NF" && ok "patientsidan uppladdad och lintad" || die "nya nipt-process.php ligger inte på niptonline"

echo "== Slutkontroll"; check_same "slutkontroll"; ok "alla svar oförändrade jämfört med före"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-skriv-remiss.sh rollback $BK)"
echo "Läsprov: öppna en niptonline-order med ansvarig läkare, fäll ut leveranskortet och tryck Skriv remiss."

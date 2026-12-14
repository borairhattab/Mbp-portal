#!/bin/bash
# Driftsättning: Vivi Care-journalföring (niptonline). Brytaren är AV efter deploy (ägaren slår på i Inställningar > Vivi Care).
#   MBP (plugin mbp-portal-api):
#     includes/vivi-care.php   – NY: BankID, journalpost, inställningar (rutter /vivi/* och /orders/{id}/vivi/*)
#     mbp-portal-api.php       – laddar och registrerar rutterna
#     includes/rest/orders.php   – ordern visar viviHdSentAt (hälsodeklarationen journalförd)
#     includes/rest/referral.php – remissens namn/personnummer: hälsodeklarationens person har företräde (ordern kan vara lagd av någon annan)
#   Portalens frontend: knapp "Skicka till Vivi Care", BankID-/journalfönster, Inställningar > Vivi Care.
# Ingen databas ändras, inget anrop görs mot Vivi Care och inget skickas till någon patient.
# Vivi Care-anrop görs först när ägaren slagit på brytaren, lagt in Tenant-GUID och själv loggat in med BankID.
#
# FÖRE deploy: cd portal-frontend && npm run build
#   tools/deploy-vivi-care.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
NIPT="https://niptonline.se"
SITE="https://minablodprover.se"; API="$SITE/wp-json/mbp/v1"
MPLUG="public_html/wp-content/plugins/mbp-portal-api"; PORTAL="public_html/portal"
LM="wordpress-plugin/mbp-portal-api"
NEW="includes/vivi-care.php"; MAIN="mbp-portal-api.php"; REF="includes/rest/referral.php"; ORD="includes/rest/orders.php"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
mup() { scp -q -i "$MKEY" -o BatchMode=yes "$1" "$MH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
for f in $NEW $MAIN $REF $ORD; do [ -f "$LM/$f" ] && ok "finns lokalt: $f" || fail_pre "saknas lokalt: $f"; done
grep -q "viviHdSentAt" "$LM/$ORD" && ok "orders.php har viviHdSentAt" || fail_pre "orders.php saknar ändringen"
grep -q "mbp_ref_identity" "$LM/$REF" && ok "remissen använder hälsodeklarationens person" || fail_pre "referral.php saknar ändringen"
grep -q "mbp_portal_register_vivi_routes();" "$LM/$MAIN" && grep -q "includes/vivi-care.php" "$LM/$MAIN" && ok "huvudfilen laddar Vivi-rutterna" || fail_pre "huvudfilen laddar inte Vivi-rutterna"
tools/run-php-tests.sh >/dev/null 2>&1 && ok "PHP-testerna är gröna" || fail_pre "PHP-testerna är inte gröna (kör tools/run-php-tests.sh)"
JS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' portal-frontend/dist/index.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle (kör npm run build)"
grep -q "vivi/bankid/start" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen innehåller Vivi Care" || fail_pre "bundlen är byggd före ändringen"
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

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/vivi-care-$TS"
rollback() {
  local b="$1"
  echo "== ÅTERSTÄLLER från $b"
  mk "test -f $b/portal-index.html && cp -p $b/portal-index.html $PORTAL/index.html" && echo "  återställt: portalens index.html"
  # Huvudfilen först: därefter laddar inget den nya filen, och den kan tas bort (den fanns inte före deployen).
  mk "cp -p $b/orders.php $MPLUG/$ORD" && echo "  återställt (MBP): $ORD" || echo "  ÅTERSTÄLLNINGEN AV $ORD MISSLYCKADES – backup: $b"
  mk "cp -p $b/referral.php $MPLUG/$REF" && echo "  återställt (MBP): $REF" || echo "  ÅTERSTÄLLNINGEN AV $REF MISSLYCKADES – backup: $b"
  mk "cp -p $b/$MAIN $MPLUG/$MAIN && if [ -f $b/vivi-care.php ]; then cp -p $b/vivi-care.php $MPLUG/$NEW; else rm -f $MPLUG/$NEW; fi" && echo "  återställt (MBP): $MAIN och $NEW" || echo "  ÅTERSTÄLLNINGEN AV $MAIN MISSLYCKADES – backup: $b"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) partner=$(guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
mk "mkdir -p $BK && { [ ! -f $MPLUG/$NEW ] || cp -p $MPLUG/$NEW $BK/vivi-care.php; } && cp -p $MPLUG/$MAIN $BK/$MAIN && cp -p $MPLUG/$REF $BK/referral.php && cp -p $MPLUG/$ORD $BK/orders.php && cp -p $PORTAL/index.html $BK/portal-index.html && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== MBP-backend (nya filen först, huvudfilen sist)"
mup "$LM/$NEW" "$MPLUG/$NEW.ny" && mk "php -l $MPLUG/$NEW.ny >/dev/null && mv $MPLUG/$NEW.ny $MPLUG/$NEW" || die "uppladdning/php -l $NEW"
ok "uppladdad och lintad: $NEW"
mup "$LM/$ORD" "$MPLUG/$ORD.ny" && mk "php -l $MPLUG/$ORD.ny >/dev/null && mv $MPLUG/$ORD.ny $MPLUG/$ORD" || die "uppladdning/php -l $ORD"
ok "uppladdad och lintad: $ORD"
mup "$LM/$REF" "$MPLUG/$REF.ny" && mk "php -l $MPLUG/$REF.ny >/dev/null && mv $MPLUG/$REF.ny $MPLUG/$REF" || die "uppladdning/php -l $REF"
ok "uppladdad och lintad: $REF"
mup "$LM/$MAIN" "$MPLUG/$MAIN.ny" && mk "php -l $MPLUG/$MAIN.ny >/dev/null && mv $MPLUG/$MAIN.ny $MPLUG/$MAIN" || die "uppladdning/php -l $MAIN"
ok "uppladdad och lintad: $MAIN"
sleep 2; check_same "efter MBP-backend"; ok "sajt, portal, niptonline-kassa, patientformulär och partner-API oförändrade"
C="$(http "$API/vivi/status")"
[ "$C" = "401" ] && ok "Vivi-rutten finns och kräver inloggning (401)" || die "Vivi-rutten svarar $C utan inloggning (väntade 401)"

echo "== Portalens frontend (assets additivt, index.html sist)"
for f in portal-frontend/dist/assets/*; do
  b="$(basename "$f")"
  if [ "$(mk "ls $PORTAL/assets/$b 2>/dev/null | wc -l" | tr -d ' ')" = "0" ]; then mup "$f" "$PORTAL/assets/$b" || die "uppladdning $b"; echo "  uppladdad: assets/$b"; fi
done
for f in portal-frontend/dist/assets/*; do c="$(http $SITE/portal/assets/$(basename "$f"))"; [ "$c" = "200" ] || die "assets/$(basename "$f") svarar $c"; done; ok "alla assets i bygget svarar 200"
mup "portal-frontend/dist/index.html" "$PORTAL/index.html" || die "uppladdning index.html"
curl -s -m 20 "$SITE/portal/" | grep -q "$JS" && ok "portalen pekar på den nya bundlen $JS" || die "portalen pekar inte på $JS"

echo "== Slutkontroll"; check_same "slutkontroll"; ok "alla svar oförändrade jämfört med före"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-vivi-care.sh rollback $BK)"
echo "Vivi Care är AV. Slå på: Inställningar > Vivi Care (Tenant-GUID, Slå på). Inga anrop mot Vivi Care förrän du själv loggar in med BankID."

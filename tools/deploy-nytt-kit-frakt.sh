#!/bin/bash
# Driftsättning: "Nytt kit" ska aldrig slänga en nybokad fraktsedel (order 3846, 2026-12-14).
#   MBP (plugin mbp-portal-api):
#     includes/postnord.php            – arkiveringen sparar etikett-PDF:er, länkar, bokningsnummer och miljö i historiken
#                                        (inget raderas), nya hjälpfunktioner, val "behåll/arkivera" för bokad fraktsedel
#     includes/postnord-shipments.php  – etiketterna går att hämta även efter arkivering (ur historiken)
#     includes/rest/orders.php         – /kit-id/replace tar emot shipping=keep|archive (standard archive), pnBookedAt i order-JSON
#   Portalens frontend: dialogen "Nytt provkit" visar en bokad fraktsedel och kräver att man väljer vilket kit den
#     hör till när den bokats senaste 48 timmarna.
# Ingen databas ändras, inget skickas till någon patient, ingen order rörs av deployen. Bara MBP, inte niptonline.se.
#
# FÖRE deploy: cd portal-frontend && npm run build
#   tools/deploy-nytt-kit-frakt.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh   # partner-kontroller utan anrop som räknas som felförsök (se filen)
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"
MH="minablodprover.se@ssh.simply.com"
SITE="https://minablodprover.se"; API="$SITE/wp-json/mbp/v1"
MPLUG="public_html/wp-content/plugins/mbp-portal-api"; PORTAL="public_html/portal"
LM="wordpress-plugin/mbp-portal-api"
MFILES="includes/postnord.php includes/postnord-shipments.php includes/rest/orders.php"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
mup() { scp -q -i "$MKEY" -o BatchMode=yes "$1" "$MH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
for f in $MFILES; do [ -f "$LM/$f" ] && ok "finns lokalt: $f" || fail_pre "saknas lokalt: $f"; done
grep -q "mbp_pn_kit_change_shipping" "$LM/includes/postnord.php" && grep -q "mbp_pn_history_labels" "$LM/includes/postnord-shipments.php" && grep -q "'shipping'" "$LM/includes/rest/orders.php" && ok "lokal backend har ändringarna" || fail_pre "lokal backend saknar ändringarna"
[ "$(mk "grep -c mbp_pn_kit_change_shipping $MPLUG/includes/postnord.php" | tr -d ' ')" = "0" ] && ok "ändringen finns inte redan på live" || ok "ändringen finns redan på live (omdeploy)"
tools/run-php-tests.sh >/dev/null 2>&1 && ok "PHP-testerna är gröna" || fail_pre "PHP-testerna är inte gröna (kör tools/run-php-tests.sh)"
JS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' portal-frontend/dist/index.html | head -1)"
CSS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.css' portal-frontend/dist/index.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle (kör npm run build)"
[ -n "$CSS" ] && [ -f "portal-frontend/dist/$CSS" ] && ok "css $CSS finns" || fail_pre "dist saknar css"
grep -q "Det finns en nybokad fraktsedel" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "kit-id/replace" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen innehåller fraktsedelvalet" || fail_pre "bundlen är byggd före ändringen"
grep -q "https://minablodprover.se" "portal-frontend/dist/$JS" 2>/dev/null && ok "API-adressen är inbyggd" || fail_pre "API-adressen saknas i bundlen"

snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "packages=$(curl -s -m 20 $API/niptonline/packages | md5s)"
  echo "partner_guard=$(mbp_partner_guard)"
  echo "sampling_form=$(http "$API/sampling-time/form?token=ogiltig")"
}
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/nytt-kit-frakt-$TS"
rollback() {
  local b="$1" f
  echo "== ÅTERSTÄLLER från $b"
  mk "test -f $b/portal-index.html && cp -p $b/portal-index.html $PORTAL/index.html" && echo "  återställt: portalens index.html"
  for f in $MFILES; do mk "cp -p $b/m-$(basename $f) $MPLUG/$f" && echo "  återställt (MBP): $f" || echo "  ÅTERSTÄLLNINGEN AV $f MISSLYCKADES – backup: $b"; done
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) partner=$(mbp_partner_guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
mk "mkdir -p $BK && for f in $MFILES; do cp -p $MPLUG/\$f $BK/m-\$(basename \$f); done && cp -p $PORTAL/index.html $BK/portal-index.html && ls $BK" || { echo "BACKUP (MBP) MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== MBP-backend"
for f in $MFILES; do
  mup "$LM/$f" "$MPLUG/$f" || die "uppladdning $f"
  mk "php -l $MPLUG/$f" >/dev/null || die "php -l $f"
  ok "uppladdad och lintad: $f"
done
sleep 2; check_same "efter MBP-backend"; ok "sajt, portal, niptonline-kassa, patientformulär och partner-API oförändrade"
IDX="$(curl -s -m 20 "$API")"
echo "$IDX" | grep -Eq 'kit-id\\?/replace' && ok "rutten kit-id/replace finns kvar i REST-indexet" || die "rutten kit-id/replace saknas i REST-indexet"
C="$(curl -s -o /dev/null -m 20 -w '%{http_code}' "$API/shipments")"
[ "$C" = "401" ] && ok "paketlistan kräver inloggning (401)" || die "paketlistan svarar $C utan inloggning (väntade 401)"
FN="$(mk "cd public_html && wp eval 'echo function_exists(\"mbp_pn_kit_change_shipping\") && function_exists(\"mbp_pn_history_labels\") ? \"FN=ja\" : \"FN=nej\";' 2>/dev/null | grep -o 'FN=[a-z]*' | head -1")"
[ "$FN" = "FN=ja" ] && ok "backend-funktionen är laddad på live" || die "backend-funktionen saknas på live (svar: $FN)"

echo "== Portalens frontend (assets additivt, index.html sist)"
for f in portal-frontend/dist/assets/*; do
  b="$(basename "$f")"
  if [ "$(mk "ls $PORTAL/assets/$b 2>/dev/null | wc -l" | tr -d ' ')" = "0" ]; then mup "$f" "$PORTAL/assets/$b" || die "uppladdning $b"; echo "  uppladdad: assets/$b"; fi
done
for f in portal-frontend/dist/assets/*; do c="$(http $SITE/portal/assets/$(basename "$f"))"; [ "$c" = "200" ] || die "assets/$(basename "$f") svarar $c"; done; ok "alla assets i bygget svarar 200"
mup "portal-frontend/dist/index.html" "$PORTAL/index.html" || die "uppladdning index.html"
curl -s -m 20 "$SITE/portal/" | grep -q "$JS" && ok "portalen pekar på den nya bundlen $JS" || die "portalen pekar inte på $JS"

echo "== Slutkontroll"; check_same "slutkontroll"; ok "alla svar oförändrade jämfört med före"
junk="$(mk "find $MPLUG $PORTAL -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer (MBP)" || bad "macOS-skräp (MBP): $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-nytt-kit-frakt.sh rollback $BK)"
echo "Inget har skickats till någon patient och ingen order är rörd. Läsprov: öppna en niptonline-order med bokad fraktsedel, tryck Nytt kit och kontrollera att valet Behåll/Arkivera syns (avbryt sedan)."

#!/bin/bash
# Driftsättning: "Byt paket" på lagd niptonline-order (uppgradera/nedgradera).
#   MBP (plugin mbp-portal-api):
#     includes/package-change.php        – NY: beräkning, spärrar, bytet, Stripe-betallänk, återbetalning, rutter
#     mbp-portal-api.php                 – laddar den nya filen
#     includes/rest/niptonline-shop.php  – Stripe-webhooken skickar betallänkar för paketbyte (metadata kind=package_upgrade) till nya koden
#     includes/rest/orders.php           – packageChanges i order-JSON
#   Portalens frontend: knappen "Byt paket" i orderdetaljen, banner och dialogen.
# Ingen databas ändras och ingenting skickas till någon patient eller Stripe av själva deployen. Bara MBP, inte niptonline.se.
#
# FÖRE deploy: cd portal-frontend && npm run build
#   tools/deploy-byt-paket.sh check | deploy | rollback <backupmapp>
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
MFILES="includes/rest/niptonline-shop.php includes/rest/orders.php mbp-portal-api.php"
NEWFILE="includes/package-change.php"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
mup() { scp -q -i "$MKEY" -o BatchMode=yes "$1" "$MH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
for f in $MFILES; do [ -f "$LM/$f" ] && ok "finns lokalt: $f" || fail_pre "saknas lokalt: $f"; done
[ -f "$LM/$NEWFILE" ] && ok "finns lokalt: $NEWFILE" || fail_pre "saknas lokalt: $NEWFILE"
grep -q "package-change.php" "$LM/mbp-portal-api.php" && grep -q "mbp_pkg_webhook_succeeded" "$LM/includes/rest/niptonline-shop.php" && grep -q "packageChanges" "$LM/includes/rest/orders.php" && ok "lokal backend har ändringarna" || fail_pre "lokal backend saknar ändringarna"
[ "$(mk "test -f $MPLUG/$NEWFILE && echo ja || echo nej" | tr -d ' ')" = "nej" ] && ok "paketbytet finns inte redan på live" || ok "paketbytet finns redan på live (omdeploy)"
tools/run-php-tests.sh >/dev/null 2>&1 && ok "PHP-testerna är gröna" || fail_pre "PHP-testerna är inte gröna (kör tools/run-php-tests.sh)"
JS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' portal-frontend/dist/index.html | head -1)"
CSS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.css' portal-frontend/dist/index.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle (kör npm run build)"
[ -n "$CSS" ] && [ -f "portal-frontend/dist/$CSS" ] && ok "css $CSS finns" || fail_pre "dist saknar css"
grep -q "package-change" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "Labbet har bekräftat att bytet går" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen innehåller paketbytet" || fail_pre "bundlen är byggd före ändringen"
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

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/byt-paket-$TS"
rollback() {
  local b="$1" f
  echo "== ÅTERSTÄLLER från $b"
  mk "test -f $b/portal-index.html && cp -p $b/portal-index.html $PORTAL/index.html" && echo "  återställt: portalens index.html"
  # mbp-portal-api.php först (slutar ladda den nya filen), sedan resten, sist tas den nya filen bort
  mk "cp -p $b/m-mbp-portal-api.php $MPLUG/mbp-portal-api.php" && echo "  återställt (MBP): mbp-portal-api.php" || echo "  ÅTERSTÄLLNINGEN AV mbp-portal-api.php MISSLYCKADES – backup: $b"
  for f in includes/rest/niptonline-shop.php includes/rest/orders.php; do mk "cp -p $b/m-$(basename $f) $MPLUG/$f" && echo "  återställt (MBP): $f" || echo "  ÅTERSTÄLLNINGEN AV $f MISSLYCKADES – backup: $b"; done
  mk "if [ -f $b/NEWFILE_ABSENT ]; then rm -f $MPLUG/$NEWFILE && echo '  nya filen borttagen: $NEWFILE'; fi"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) partner=$(mbp_partner_guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
mk "mkdir -p $BK && for f in $MFILES; do cp -p $MPLUG/\$f $BK/m-\$(basename \$f); done && cp -p $PORTAL/index.html $BK/portal-index.html && { test -f $MPLUG/$NEWFILE && cp -p $MPLUG/$NEWFILE $BK/m-package-change.php || touch $BK/NEWFILE_ABSENT; } && ls $BK" || { echo "BACKUP (MBP) MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== MBP-backend"
for f in $NEWFILE $MFILES; do
  mup "$LM/$f" "$MPLUG/$f" || die "uppladdning $f"
  mk "php -l $MPLUG/$f" >/dev/null || die "php -l $f"
  ok "uppladdad och lintad: $f"
done
sleep 2; check_same "efter MBP-backend"; ok "sajt, portal, niptonline-kassa, patientformulär och partner-API oförändrade"
IDX="$(curl -s -m 20 "$API")"
echo "$IDX" | grep -Eq 'package-change' && ok "rutterna för paketbyte är registrerade" || die "rutterna för paketbyte saknas i REST-indexet"
echo "$IDX" | grep -Eq 'niptonline\\?/stripe-webhook|stripe-webhook' && ok "Stripe-webhooken finns kvar i REST-indexet" || die "Stripe-webhooken saknas i REST-indexet"
C="$(curl -s -o /dev/null -m 20 -w '%{http_code}' "$API/orders/1/package-change")"
[ "$C" = "401" ] && ok "paketbyte kräver inloggning (401)" || die "paketbyte svarar $C utan inloggning (väntade 401)"
FN="$(mk "cd public_html && wp eval 'echo function_exists(\"mbp_pkg_apply\") && function_exists(\"mbp_pkg_webhook_succeeded\") ? \"FN=ja\" : \"FN=nej\";' 2>/dev/null | grep -o 'FN=[a-z]*' | head -1")"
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
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-byt-paket.sh rollback $BK)"
echo "Inget har skickats till någon patient och ingen order är rörd. Läsprov: öppna en niptonline-order och kontrollera att "Byt paket" finns under Återbetalning och verktyg. Öppna dialogen och stäng den igen (inget skapas av att bara titta)."

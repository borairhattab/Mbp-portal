#!/bin/bash
# Driftsättning: allmänremiss (PDF) som personalen laddar upp på niptonline-ordrar och som patienten hämtar krypterat.
#   MBP (plugin mbp-portal-api):
#     includes/niptonline-delivery.php   – nytt lagringsfack "remiss" (eget lås, eget mejl, egen radering, nya rutter)
#   Portalens frontend: nytt avsnitt "Allmänremiss" i leveranskortet i orderdetaljen.
#   niptonline.se (plugin niptonline-checkout):
#     includes/rest-nipt-proxy.php       – ny proxy-rutt /niptco/v1/nipt-remiss
#     includes/nipt-process.php          – kortet "Din remiss" överst på patientsidan (syns bara när en remiss finns)
# Ingen databas ändras. Inget skickas till någon patient av deployen: personalen mejlar själv när remissen är uppladdad.
# Ordning: MBP först (nya rutter som gammal frontend ignorerar), portalens frontend, niptonline sist.
#
# FÖRE deploy: cd portal-frontend && npm run build
#   tools/deploy-allmanremiss.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh   # partner-kontroller utan anrop som räknas som felförsök (se filen)
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; NKEY="$HOME/.ssh/niptonline_portal"
MH="minablodprover.se@ssh.simply.com"; NH="niptonline.se@ssh.simply.com"
SITE="https://minablodprover.se"; NIPT="https://niptonline.se"; API="$SITE/wp-json/mbp/v1"
MPLUG="public_html/wp-content/plugins/mbp-portal-api"; NPLUG="public_html/wp-content/plugins/niptonline-checkout"; PORTAL="public_html/portal"
LM="wordpress-plugin/mbp-portal-api"; LN="wordpress-plugin/niptonline-checkout"
MFILES="includes/niptonline-delivery.php"
NFILES="includes/rest-nipt-proxy.php includes/nipt-process.php"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
nk()  { ssh -i "$NKEY" -o BatchMode=yes -o ConnectTimeout=30 "$NH" "$@"; }
mup() { scp -q -i "$MKEY" -o BatchMode=yes "$1" "$MH:$2"; }
nup() { scp -q -i "$NKEY" -o BatchMode=yes "$1" "$NH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
for f in $MFILES; do [ -f "$LM/$f" ] && ok "finns lokalt: $f" || fail_pre "saknas lokalt: $f"; done
for f in $NFILES; do [ -f "$LN/$f" ] && ok "finns lokalt: niptonline $f" || fail_pre "saknas lokalt: niptonline $f"; done
grep -q "mbp_dl_rest_patient_remiss" "$LM/includes/niptonline-delivery.php" && ok "lokal backend har remissen" || fail_pre "lokal niptonline-delivery.php saknar remissen"
grep -q "nipt-remiss" "$LN/includes/rest-nipt-proxy.php" && grep -q "Tryck här för att ladda ner din remiss" "$LN/includes/nipt-process.php" && ok "lokal niptonline har proxy-rutt och remisskort" || fail_pre "lokal niptonline saknar remissen"
[ "$(mk "grep -c mbp_dl_rest_patient_remiss $MPLUG/includes/niptonline-delivery.php" | tr -d ' ')" = "0" ] && ok "remissen finns inte redan på live (MBP)" || ok "remissen finns redan på live (omdeploy)"
tools/run-php-tests.sh >/dev/null 2>&1 && ok "PHP-testerna är gröna" || fail_pre "PHP-testerna är inte gröna (kör tools/run-php-tests.sh)"
JS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' portal-frontend/dist/index.html | head -1)"
CSS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.css' portal-frontend/dist/index.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle (kör npm run build)"
[ -n "$CSS" ] && [ -f "portal-frontend/dist/$CSS" ] && ok "css $CSS finns" || fail_pre "dist saknar css"
grep -q "nipt-delivery/remiss" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "Ladda upp remiss" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen innehåller remiss-avsnittet" || fail_pre "bundlen är byggd före ändringen"
grep -q "https://minablodprover.se" "portal-frontend/dist/$JS" 2>/dev/null && ok "API-adressen är inbyggd" || fail_pre "API-adressen saknas i bundlen"

snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "packages=$(curl -s -m 20 $API/niptonline/packages | md5s)"
  echo "partner_guard=$(mbp_partner_guard)"; echo "nipt_home=$(http $NIPT/)"
  echo "nipt_chain=$(curl -s -m 20 -w ' %{http_code}' "$NIPT/wp-json/niptco/v1/nipt/nipt-process/status?token=ogiltig" | grep -o 'mbp_nipt_invalid_link\| [0-9]*$' | tr -d '\n')"
  echo "sampling_form=$(http "$API/sampling-time/form?token=ogiltig")"
}
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" && echo "$BEFORE" | grep -q "nipt_home=200" && echo "$BEFORE" | grep -q "nipt_chain=mbp_nipt_invalid_link 404" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/allmanremiss-$TS"
rollback() {
  local b="$1" f
  echo "== ÅTERSTÄLLER från $b"
  for f in $NFILES; do nk "cp -p $b/n-$(basename $f) $NPLUG/$f" && echo "  återställt (niptonline): $f" || echo "  ÅTERSTÄLLNINGEN AV niptonline $f MISSLYCKADES – backup: $b"; done
  mk "test -f $b/portal-index.html && cp -p $b/portal-index.html $PORTAL/index.html" && echo "  återställt: portalens index.html"
  for f in $MFILES; do mk "cp -p $b/m-$(basename $f) $MPLUG/$f" && echo "  återställt (MBP): $f" || echo "  ÅTERSTÄLLNINGEN AV $f MISSLYCKADES – backup: $b"; done
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) nipt=$(http $NIPT/) partner=$(mbp_partner_guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK, både MBP och niptonline)"
mk "mkdir -p $BK && for f in $MFILES; do cp -p $MPLUG/\$f $BK/m-\$(basename \$f); done && cp -p $PORTAL/index.html $BK/portal-index.html && ls $BK" || { echo "BACKUP (MBP) MISSLYCKADES – avbryter"; exit 1; }
nk "mkdir -p $BK && for f in $NFILES; do cp -p $NPLUG/\$f $BK/n-\$(basename \$f); done && ls $BK" || { echo "BACKUP (niptonline) MISSLYCKADES – avbryter"; exit 1; }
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
echo "$IDX" | grep -Eq 'nipt-delivery\\?/remiss' && ok "patientrutten nipt-delivery/remiss är registrerad" || die "patientrutten finns inte i REST-indexet"
echo "$IDX" | grep -Eq 'nipt-delivery\\?/remiss\\?/notify' && ok "personalrutterna för remiss är registrerade" || die "personalrutterna finns inte i REST-indexet"
C="$(curl -s -o /dev/null -m 20 -w '%{http_code}' "$API/orders/1/nipt-delivery/remiss")"
[ "$C" = "401" ] && ok "personalrutten kräver inloggning (401)" || die "personalrutten svarar $C utan inloggning (väntade 401)"
FN="$(mk "cd public_html && wp eval 'echo function_exists(\"mbp_dl_rest_patient_remiss\") ? \"FN=ja\" : \"FN=nej\";' 2>/dev/null | grep -o 'FN=[a-z]*' | head -1")"
[ "$FN" = "FN=ja" ] && ok "backend-funktionen är laddad på live" || die "backend-funktionen saknas på live (svar: $FN)"

echo "== Portalens frontend (assets additivt, index.html sist)"
for f in portal-frontend/dist/assets/*; do
  b="$(basename "$f")"
  if [ "$(mk "ls $PORTAL/assets/$b 2>/dev/null | wc -l" | tr -d ' ')" = "0" ]; then mup "$f" "$PORTAL/assets/$b" || die "uppladdning $b"; echo "  uppladdad: assets/$b"; fi
done
for f in portal-frontend/dist/assets/*; do c="$(http $SITE/portal/assets/$(basename "$f"))"; [ "$c" = "200" ] || die "assets/$(basename "$f") svarar $c"; done; ok "alla assets i bygget svarar 200"
mup "portal-frontend/dist/index.html" "$PORTAL/index.html" || die "uppladdning index.html"
curl -s -m 20 "$SITE/portal/" | grep -q "$JS" && ok "portalen pekar på den nya bundlen $JS" || die "portalen pekar inte på $JS"

echo "== niptonline.se (proxy + patientsidan)"
for f in $NFILES; do
  nup "$LN/$f" "$NPLUG/$f" || die "uppladdning niptonline $f"
  nk "php -l $NPLUG/$f" >/dev/null || die "php -l niptonline $f"
  ok "uppladdad och lintad: niptonline $f"
done
sleep 2
nk "grep -q 'Tryck här för att ladda ner din remiss' $NPLUG/includes/nipt-process.php" && ok "patientsidan med remisskortet ligger på niptonline" || die "nya nipt-process.php ligger inte på niptonline"
curl -s -m 20 "$NIPT/wp-json/niptco/v1" | grep -Eq 'nipt-remiss' && ok "proxy-rutten nipt-remiss är registrerad på niptonline" || die "proxy-rutten finns inte i niptonlines REST-index"

echo "== Slutkontroll"; check_same "slutkontroll"; ok "alla svar oförändrade jämfört med före"
junk="$(mk "find $MPLUG $PORTAL -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer (MBP)" || bad "macOS-skräp (MBP): $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-allmanremiss.sh rollback $BK)"
echo "Inget har skickats till någon patient. Läsprov: öppna en niptonline-order i portalen, fäll ut leveranskortet och kontrollera avsnittet Allmänremiss."

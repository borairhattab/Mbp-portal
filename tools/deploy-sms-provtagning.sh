#!/bin/bash
# Driftsättning: provtagningsmejlet (niptonline) förklarar varför tiden måste rapporteras + SMS-mallen "Påminn om provtagning" (ersätter den gamla fasta mallen med samma namn).
#   Backend:  includes/rest/sampling-time.php – ny mejltext för niptonline ("Annars kan Life Genomics inte påbörja analysen", länk i texten + knapp "Rapportera provtagningstid").
#             includes/telephony.php – doctor-sms-template tar ?kind=sampling och returnerar kortversionen (förnamn + kortlänk). Skickar INGET: personalen trycker själv Skicka.
#   Frontend: mall-knappen "Påminn om provtagning" i SmsModal (den gamla fasta mallen med samma namn är borttagen) (bara niptonline-ordrar).
# Ordning: backend först, sedan frontend (assets additivt, index.html sist).
#
# FÖRE deploy: cd portal-frontend && npm run build
#   tools/deploy-sms-provtagning.sh check | deploy | rollback <mapp>
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"

SSH_KEY="$HOME/.ssh/mbp_portal"; HOST="minablodprover.se@ssh.simply.com"
SITE="https://minablodprover.se"; NIPT="https://niptonline.se"; API="$SITE/wp-json/mbp/v1"
PLUG="public_html/wp-content/plugins/mbp-portal-api"; LP="wordpress-plugin/mbp-portal-api"; PORTAL="public_html/portal"
OLDF="includes/telephony.php includes/rest/sampling-time.php"

mk()  { ssh -i "$SSH_KEY" -o BatchMode=yes -o ConnectTimeout=30 "$HOST" "$@"; }
up()  { scp -q -i "$SSH_KEY" -o BatchMode=yes "$1" "$HOST:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
for f in $OLDF; do [ -f "$LP/$f" ] || fail_pre "saknas lokalt: $f"; done
grep -q "function mbp_tel_sampling_reminder_sms_text" "$LP/includes/telephony.php" && ok "lokal telephony.php har provtagningsmallen" || fail_pre "lokal telephony.php saknar mbp_tel_sampling_reminder_sms_text"
grep -q "Life Genomics inte påbörja analysen" "$LP/includes/rest/sampling-time.php" && ok "lokal sampling-time.php har nya mejltexten" || fail_pre "lokal sampling-time.php saknar nya mejltexten"
[ "$(mk "grep -c mbp_tel_sampling_reminder_sms_text $PLUG/includes/telephony.php" | tr -d ' ')" = "0" ] && ok "mallen finns inte redan på live" || fail_pre "live har redan mbp_tel_sampling_reminder_sms_text"
tools/run-php-tests.sh >/dev/null 2>&1 && ok "PHP-testerna är gröna" || fail_pre "PHP-testerna är inte gröna (kör tools/run-php-tests.sh)"
JS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' portal-frontend/dist/index.html | head -1)"
CSS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.css' portal-frontend/dist/index.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle (kör npm run build)"
[ -n "$CSS" ] && [ -f "portal-frontend/dist/$CSS" ] && ok "css $CSS finns" || fail_pre "dist saknar css"
grep -q "Påminn om provtagning" "portal-frontend/dist/$JS" 2>/dev/null && grep -q "kind=" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen innehåller mall-knappen" || fail_pre "bundlen är byggd före ändringen"
grep -q "https://minablodprover.se" "portal-frontend/dist/$JS" 2>/dev/null && ok "API-adressen är inbyggd" || fail_pre "API-adressen saknas i bundlen"

snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "packages=$(curl -s -m 20 $API/niptonline/packages | md5s)"
  echo "partner_guard=$(mbp_partner_guard)"
  echo "nipt_home=$(http $NIPT/)"
  echo "nipt_chain=$(curl -s -m 20 -w ' %{http_code}' "$NIPT/wp-json/niptco/v1/nipt/nipt-process/status?token=ogiltig" | grep -o 'mbp_nipt_invalid_link\| [0-9]*$' | tr -d '\n')"
  echo "sampling_form=$(http "$API/sampling-time/form?token=ogiltig")"
}
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" && echo "$BEFORE" | grep -q "nipt_home=200" && echo "$BEFORE" | grep -q "nipt_chain=mbp_nipt_invalid_link 404" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/sms-provtagning-$TS"
rollback() {
  local b="$1" f
  echo "== ÅTERSTÄLLER från $b"
  mk "test -f $b/portal-index.html && cp -p $b/portal-index.html $PORTAL/index.html" && echo "  återställt: portalens index.html"
  for f in $OLDF; do
    mk "cp -p $b/$(basename $f) $PLUG/$f" && echo "  återställt: $f" || echo "  ÅTERSTÄLLNINGEN AV $f MISSLYCKADES – gör det för hand, backup: $b"
  done
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) partner=$(mbp_partner_guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
mk "mkdir -p $BK && for f in $OLDF; do cp -p $PLUG/\$f $BK/\$(basename \$f); done && cp -p $PORTAL/index.html $BK/portal-index.html && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== Backend"
for f in $OLDF; do
  up "$LP/$f" "$PLUG/$f" || die "uppladdning $f"
  mk "php -l $PLUG/$f" >/dev/null || die "php -l $f"
  ok "uppladdad och lintad: $f"
done
sleep 2; check_same "efter backend"; ok "sajt, portal, niptonline-kassa, patientformulär och partner-API oförändrade"
R="$(curl -s -m 20 "$API" | grep -Ec 'telephony\\?/doctor-sms-template')"
[ "$R" != "0" ] && ok "rutten telephony/doctor-sms-template är registrerad" || die "rutten finns inte i REST-indexet"
C="$(curl -s -o /dev/null -m 20 -w '%{http_code}' "$API/telephony/doctor-sms-template?order_id=1")"
[ "$C" = "401" ] && ok "rutten kräver inloggning (401)" || die "rutten svarar $C utan inloggning (väntade 401)"

echo "== Portalens frontend (assets additivt, index.html sist)"
for f in portal-frontend/dist/assets/*; do
  b="$(basename "$f")"
  if [ "$(mk "ls $PORTAL/assets/$b 2>/dev/null | wc -l" | tr -d ' ')" = "0" ]; then up "$f" "$PORTAL/assets/$b" || die "uppladdning $b"; echo "  uppladdad: assets/$b"; fi
done
for f in portal-frontend/dist/assets/*; do c="$(http $SITE/portal/assets/$(basename "$f"))"; [ "$c" = "200" ] || die "assets/$(basename "$f") svarar $c"; done; ok "alla assets i bygget svarar 200"
up "portal-frontend/dist/index.html" "$PORTAL/index.html" || die "uppladdning index.html"
curl -s -m 20 "$SITE/portal/" | grep -q "$JS" && ok "portalen pekar på den nya bundlen $JS" || die "portalen pekar inte på $JS"

echo "== Slutkontroll"; check_same "slutkontroll"; ok "alla svar oförändrade jämfört med före"
junk="$(mk "find $PLUG $PORTAL -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-sms-provtagning.sh rollback $BK)"

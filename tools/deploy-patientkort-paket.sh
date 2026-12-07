#!/bin/bash
# Driftsättning: patientens paketkort (PostNord) på patientsidan.
#   MBP (plugin mbp-portal-api):
#     includes/postnord-patient.php        (NY)  – översätter sparade PostNord-rader till vad patienten ser
#     includes/rest/nipt-process.php       – statussvaret får fältet "package"
#     mbp-portal-api.php                   – require av den nya filen (laddas upp SIST)
#   niptonline.se (plugin niptonline-checkout):
#     includes/nipt-process.php            – kortet "Ditt test-kit" / "Följ ditt blodprovs väg till labbet" + länken "Spåra ditt paket hos PostNord"
# Ingen databas ändras och patientens besök anropar aldrig PostNord (bara redan sparad status läses).
# Ordning: MBP först (nytt fält som gammal frontend ignorerar), niptonline sist (gammal backend ger inget "package": inget kort).
# Ingen portal-frontend ändras (personalportalen rörs inte).
#
#   tools/deploy-patientkort-paket.sh check | deploy | rollback <tidsstämpel>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh   # partner-kontroller utan anrop som räknas som felförsök (se filen)
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; NKEY="$HOME/.ssh/niptonline_portal"
MH="minablodprover.se@ssh.simply.com"; NH="niptonline.se@ssh.simply.com"
SITE="https://minablodprover.se"; NIPT="https://niptonline.se"; API="$SITE/wp-json/mbp/v1"
MPLUG="public_html/wp-content/plugins/mbp-portal-api"; NPLUG="public_html/wp-content/plugins/niptonline-checkout"
LM="wordpress-plugin/mbp-portal-api"; LN="wordpress-plugin/niptonline-checkout"
MFILES="includes/postnord-patient.php includes/rest/nipt-process.php mbp-portal-api.php"   # i uppladdningsordning
NFILES="includes/nipt-process.php"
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
grep -q "mbp_pnp_for_order" "$LM/includes/rest/nipt-process.php" && ok "statussvaret använder mbp_pnp_for_order" || fail_pre "nipt-process.php saknar package-fältet"
grep -q "postnord-patient.php" "$LM/mbp-portal-api.php" && ok "mbp-portal-api.php laddar den nya filen" || fail_pre "mbp-portal-api.php saknar require"
grep -q "Följ ditt blodprovs väg till labbet" "$LN/includes/nipt-process.php" && ok "patientsidan innehåller returkortet" || fail_pre "patientsidan saknar kortet"
tools/run-php-tests.sh >/dev/null 2>&1 && ok "PHP-testerna är gröna" || fail_pre "PHP-testerna är inte gröna (kör tools/run-php-tests.sh)"
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "packages=$(curl -s -m 20 $API/niptonline/packages | md5s)"
  echo "partner_guard=$(mbp_partner_guard)"; echo "nipt_home=$(http $NIPT/)"
  echo "nipt_chain=$(curl -s -m 20 -w ' %{http_code}' "$NIPT/wp-json/niptco/v1/nipt/nipt-process/status?token=ogiltig" | grep -o 'mbp_nipt_invalid_link\| [0-9]*$' | tr -d '\n')"
}
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" && echo "$BEFORE" | grep -q "nipt_home=200" && echo "$BEFORE" | grep -q "nipt_chain=mbp_nipt_invalid_link 404" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
[ "$(mk "ls $MPLUG/includes/postnord-patient.php 2>/dev/null | wc -l" | tr -d ' ')" = "0" ] && ok "postnord-patient.php finns inte på live än" || ok "postnord-patient.php finns redan på live (omdeploy)"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"
rollback() {
  local ts="$1" f
  local mb="mbp-backups/patientkort-paket-$ts" nb="mbp-backups/patientkort-paket-$ts"
  echo "== ÅTERSTÄLLER från $ts"
  for f in $NFILES; do nk "cp -p $nb/n-$(basename $f) $NPLUG/$f" && echo "  återställt (niptonline): $f" || echo "  ÅTERSTÄLLNINGEN AV niptonline $f MISSLYCKADES – backup: $nb"; done
  # De gamla MBP-filerna återställs; den nya filen tas bort först när mbp-portal-api.php inte längre kräver den
  for f in mbp-portal-api.php includes/rest/nipt-process.php; do mk "cp -p $mb/m-$(echo $f | tr '/' '_') $MPLUG/$f" && echo "  återställt (MBP): $f" || echo "  ÅTERSTÄLLNINGEN AV $f MISSLYCKADES – backup: $mb"; done
  mk "if [ -f $mb/NYFIL ]; then rm -f $MPLUG/includes/postnord-patient.php; fi" && echo "  nya filen borttagen (fanns inte före)"
  mk "if [ -f $mb/m-includes_postnord-patient.php ]; then cp -p $mb/m-includes_postnord-patient.php $MPLUG/includes/postnord-patient.php; fi" && echo "  (om filen fanns före: återställd)"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) nipt=$(http $NIPT/)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange tidsstämpel}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

BKM="mbp-backups/patientkort-paket-$TS"
echo "== Backup (MBP + niptonline, mapp $BKM)"
mk "mkdir -p $BKM && cp -p $MPLUG/mbp-portal-api.php $BKM/m-mbp-portal-api.php && cp -p $MPLUG/includes/rest/nipt-process.php $BKM/m-includes_rest_nipt-process.php && { [ -f $MPLUG/includes/postnord-patient.php ] && cp -p $MPLUG/includes/postnord-patient.php $BKM/m-includes_postnord-patient.php || touch $BKM/NYFIL; } && ls $BKM" || { echo "BACKUP (MBP) MISSLYCKADES – avbryter"; exit 1; }
nk "mkdir -p $BKM && cp -p $NPLUG/includes/nipt-process.php $BKM/n-nipt-process.php && ls $BKM" || { echo "BACKUP (niptonline) MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$TS"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== MBP-backend (ny fil först, mbp-portal-api.php sist)"
for f in $MFILES; do
  mup "$LM/$f" "$MPLUG/$f" || die "uppladdning $f"
  mk "php -l $MPLUG/$f" >/dev/null || die "php -l $f"
  ok "uppladdad och lintad: $f"
done
sleep 2; check_same "efter MBP-backend"; ok "sajt, portal, niptonline-kassa och partner-API oförändrade"
FN="$(mk "cd public_html && wp eval 'echo function_exists(\"mbp_pnp_for_order\") ? \"FN=ja\" : \"FN=nej\";' 2>/dev/null | grep -o 'FN=[a-z]*' | head -1")"
[ "$FN" = "FN=ja" ] && ok "mbp_pnp_for_order är laddad på live" || die "mbp_pnp_for_order saknas på live (svar: $FN)"
C="$(curl -s -o /dev/null -m 20 -w '%{http_code}' "$API/nipt-process/status?token=ogiltig")"
[ "$C" = "404" ] && ok "status-rutten ger 404 för ogiltig länk (som förut)" || die "status-rutten svarar $C för ogiltig länk (väntade 404)"

echo "== niptonline.se (patientsidan)"
nup "$LN/includes/nipt-process.php" "$NPLUG/includes/nipt-process.php" || die "uppladdning niptonline nipt-process.php"
nk "php -l $NPLUG/includes/nipt-process.php" >/dev/null || die "php -l niptonline nipt-process.php"
ok "uppladdad och lintad: niptonline includes/nipt-process.php"
sleep 2
nk "grep -q 'Följ ditt blodprovs väg till labbet' $NPLUG/includes/nipt-process.php" && ok "nya filen ligger på niptonline" || die "nya filen ligger inte på niptonline"

echo "== Slutkontroll"; check_same "slutkontroll"; ok "sajt, portal och niptonline oförändrade"
junk="$(mk "find $MPLUG -newer $BKM -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer (MBP)" || bad "macOS-skräp (MBP): $junk"
echo; echo "KLART. Backup-tidsstämpel: $TS   (återställ med: tools/deploy-patientkort-paket.sh rollback $TS)"
echo "Kör nu: tools/live-sync.sh check"
echo "Läsprov av riktig order (bara läsning): öppna en patients länk och kontrollera kortet; ändra inget i PostNord."

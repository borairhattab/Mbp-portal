#!/bin/bash
# Driftsättning: orderanteckning när patienten aviseras om ett nytt meddelande.
#   MBP (plugin mbp-portal-api): includes/rest/messages.php – mbp_portal_notify_patient_new_message()
#   skriver "Patienten aviserades per mejl om nytt meddelande" i orderanteckningarna, eller VARNING + händelsen
#   "Ordermejl kunde inte skickas" (syns i portalen) om mejlet inte gick iväg eller adress saknas.
#   Inget annat ändras. Mejlets innehåll och mottagare är oförändrade. Gäller även automatiska läkarmeddelanden.
#   tools/deploy-meddelande-notis.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
SITE="https://minablodprover.se"; NIPT="https://niptonline.se"; API="$SITE/wp-json/mbp/v1"
PLUG="public_html/wp-content/plugins/mbp-portal-api"; LP="wordpress-plugin/mbp-portal-api"; F="includes/rest/messages.php"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
up()  { scp -q -i "$MKEY" -o BatchMode=yes "$1" "$MH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
[ -f "$LP/$F" ] && ok "finns lokalt: $F" || fail_pre "saknas lokalt: $F"
grep -q "aviserades per mejl om nytt meddelande" "$LP/$F" && ok "lokal fil har ändringen" || fail_pre "lokal fil saknar ändringen"
[ "$(mk "grep -c 'aviserades per mejl om nytt meddelande' $PLUG/$F" | tr -d ' ')" = "0" ] && ok "ändringen finns inte redan på live" || ok "ändringen finns redan på live (omdeploy)"
tools/run-php-tests.sh >/dev/null 2>&1 && ok "PHP-testerna är gröna" || fail_pre "PHP-testerna är inte gröna (kör tools/run-php-tests.sh)"
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "packages=$(curl -s -m 20 $API/niptonline/packages | md5s)"
  echo "partner_guard=$(mbp_partner_guard)"; echo "nipt_home=$(http $NIPT/)"
  echo "nipt_chain=$(curl -s -m 20 -w ' %{http_code}' "$NIPT/wp-json/niptco/v1/nipt/nipt-process/status?token=ogiltig" | grep -o 'mbp_nipt_invalid_link\| [0-9]*$' | tr -d '\n')"
  echo "msgs_unauth=$(http "$API/nipt-process/messages?token=ogiltig")"
}
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" && echo "$BEFORE" | grep -q "nipt_home=200" && echo "$BEFORE" | grep -q "nipt_chain=mbp_nipt_invalid_link 404" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/meddelande-notis-$TS"
rollback() {
  local b="$1"
  echo "== ÅTERSTÄLLER från $b"
  mk "cp -p $b/messages.php $PLUG/$F" && echo "  återställt: $F" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $b"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) partner=$(mbp_partner_guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
mk "mkdir -p $BK && cp -p $PLUG/$F $BK/messages.php && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== Backend"
up "$LP/$F" "$PLUG/$F" || die "uppladdning"
mk "php -l $PLUG/$F" >/dev/null || die "php -l"
ok "uppladdad och lintad: $F"
sleep 2; check_same "efter backend"; ok "sajt, portal, niptonline, patientmeddelanden och partner-API oförändrade"
FN="$(mk "cd public_html && wp eval 'echo function_exists(\"mbp_portal_notify_patient_new_message\") ? \"FN=ja\" : \"FN=nej\";' 2>/dev/null | grep -o 'FN=[a-z]*' | head -1")"
[ "$FN" = "FN=ja" ] && ok "funktionen är laddad på live" || die "funktionen saknas på live (svar: $FN)"
echo "== Slutkontroll"; check_same "slutkontroll"; ok "alla svar oförändrade jämfört med före"
junk="$(mk "find $PLUG -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-meddelande-notis.sh rollback $BK)"
echo "Nästa meddelande du skickar till en patient ger en anteckning på ordern."

#!/bin/bash
# Driftsättning (niptonline.se): rött kort överst på patientens processida när det finns oläst meddelande från läkaren
# ("Du har 1 nytt meddelande från din läkare" + knappen "Öppna meddelandet" som öppnar Meddelanden-fliken).
# Bakgrund: läsmarkeringen sätts bara när patienten klickar på fliken Meddelanden, så patienter som loggade in men
# inte öppnade fliken stod som "Ej läst" fast de varit inne (order 3936, 2026-12-22).
#   Plugin niptonline-checkout: includes/nipt-process.php (kort, CSS, logik) och assets/nipt-nb.js (norska texter, genererad
#   av tools/i18n-nb/gen.py). Ingen ändring i minablodprover.se, databasen eller läsmarkeringen.
# Inget i databasen ändras. Rollback återställer filerna.
#
#   tools/deploy-olast-meddelande-kort.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; NKEY="$HOME/.ssh/niptonline_portal"
MH="minablodprover.se@ssh.simply.com"; NH="niptonline.se@ssh.simply.com"
SITE="https://minablodprover.se"; NIPT="https://niptonline.se"; API="$SITE/wp-json/mbp/v1"
NPLUG="public_html/wp-content/plugins/niptonline-checkout"; LN="wordpress-plugin/niptonline-checkout"
FILES="includes/nipt-process.php assets/nipt-nb.js"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
nk()  { ssh -i "$NKEY" -o BatchMode=yes -o ConnectTimeout=30 "$NH" "$@"; }
nup() { scp -q -i "$NKEY" -o BatchMode=yes "$1" "$NH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }
key() { echo "$1" | tr '/' '_'; }
# Servern dödar ibland wp-kommandot (exit 137): försök igen i stället för att tro att något är fel.
partner() { local i g; for i in 1 2 3 4; do g="$(mbp_partner_guard)"; [ "$g" = "ok" ] && break; sleep 20; done; echo "$g"; }
# W3 Total Cache: rensa bara patientsidans adress, med pluginets egen funktion. Går det inte är det ingen katastrof
# (sidan med token i adressen cachas normalt inte), men det rapporteras.
WPCLI='$_SERVER["HTTP_HOST"]="niptonline.se"; $_SERVER["REQUEST_URI"]="/"; define("DISABLE_WP_CRON",true); require "wp-load.php"; if(!function_exists("w3tc_flush_url")) exit(3);'
flush() { nk "cd public_html && php -r '$WPCLI w3tc_flush_url(home_url(\"/nipt-process/\"));'" >/dev/null 2>&1; }
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "packages=$(curl -s -m 20 $API/niptonline/packages | md5s)"
  echo "partner_guard=$(partner)"; echo "nipt_home=$(http $NIPT/)"; echo "nipt_page=$(http "$NIPT/nipt-process/?token=ogiltig")"
  echo "nipt_chain=$(curl -s -m 20 -w ' %{http_code}' "$NIPT/wp-json/niptco/v1/nipt/nipt-process/status?token=ogiltig" | grep -o 'mbp_nipt_invalid_link\| [0-9]*$' | tr -d '\n')"
}

echo "== Förkontroller"
for f in $FILES; do [ -f "$LN/$f" ] && ok "finns lokalt: $f" || fail_pre "saknas lokalt: $f"; done
DIFF="$(git diff --name-only main -- "$LN" | sort | tr '\n' ' ')"
LIST="$(for f in $FILES; do echo "$LN/$f"; done | sort | tr '\n' ' ')"
if [ -z "$DIFF" ] || [ "$DIFF" = "$LIST" ]; then ok "fillistan stämmer med vad grenen ändrat"; else fail_pre "fillistan skiljer från grenen: $DIFF"; fi
grep -q "mbp-nipt-unread-card" "$LN/includes/nipt-process.php" && grep -q "Öppna meddelandet" "$LN/includes/nipt-process.php" && ok "kortet finns i patientsidans kod" || fail_pre "kortet saknas i nipt-process.php"
grep -q "Åpne meldingen" "$LN/assets/nipt-nb.js" && ok "norska texter finns i nipt-nb.js" || fail_pre "norska texter saknas i nipt-nb.js"
node tests/nb/test_nipt_nb.js >/tmp/mbp_nb_test_$$.log 2>&1 && ok "översättarens test är grönt ($(tail -1 /tmp/mbp_nb_test_$$.log))" || { fail_pre "översättarens test är inte grönt"; tail -8 /tmp/mbp_nb_test_$$.log; }
rm -f /tmp/mbp_nb_test_$$.log
R=0; for i in 1 2 3; do tools/run-php-tests.sh >/tmp/mbp_olast_tests_$$.log 2>&1 && { R=1; break; }; sleep 4; done
[ "$R" = 1 ] && ok "PHP-testerna är gröna" || { fail_pre "PHP-testerna är inte gröna (tre försök)"; tail -15 /tmp/mbp_olast_tests_$$.log; }
rm -f /tmp/mbp_olast_tests_$$.log
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" \
  && echo "$BEFORE" | grep -q "nipt_home=200" && echo "$BEFORE" | grep -q "nipt_page=200" && echo "$BEFORE" | grep -q "nipt_chain=mbp_nipt_invalid_link 404" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
curl -s -m 25 "$NIPT/nipt-process/?token=ogiltig" | grep -q "mbp-nipt-unread-card" && fail_pre "kortet finns redan på live" || ok "kortet finns inte på live sedan förut"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

rollback() {
  local b="$1" f
  echo "== ÅTERSTÄLLER från $b"
  for f in $FILES; do nk "cp -p $b/$(key $f) $NPLUG/$f" && echo "  återställt: $f" || echo "  ÅTERSTÄLLNINGEN AV $f MISSLYCKADES – backup: $b"; done
  flush && echo "  patientsidans cache rensad" || echo "  (cachen kunde inte rensas – sidan med token cachas normalt inte)"
  echo "  efter: nipt_home=$(http $NIPT/) nipt_page=$(http "$NIPT/nipt-process/?token=ogiltig") home=$(http $SITE/) portal=$(http $SITE/portal/)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/olast-meddelande-kort-$TS"
echo "== Backup på niptonline ($BK)"
CP=""; for f in $FILES; do CP="$CP && cp -p $NPLUG/$f $BK/$(key $f)"; done
nk "mkdir -p $BK $CP && ls $BK | wc -l" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== Uppladdning (norska texter först, patientsidan sist)"
for f in assets/nipt-nb.js includes/nipt-process.php; do
  nup "$LN/$f" "$NPLUG/$f.ny" || die "uppladdning $f"
  [ "$(nk "md5sum $NPLUG/$f.ny | cut -c1-32")" = "$(md5s < $LN/$f)" ] && ok "$f uppladdad (md5 stämmer)" || die "$f skadad vid uppladdning"
done
nk "php -l $NPLUG/includes/nipt-process.php.ny" >/dev/null || die "php -l nipt-process.php"
nk "mv $NPLUG/assets/nipt-nb.js.ny $NPLUG/assets/nipt-nb.js && mv $NPLUG/includes/nipt-process.php.ny $NPLUG/includes/nipt-process.php && chmod 644 $NPLUG/assets/nipt-nb.js $NPLUG/includes/nipt-process.php" || die "byte av filer"
ok "filerna på plats"
flush && ok "patientsidans cache rensad" || bad "cachen kunde inte rensas (sidan med token cachas normalt inte)"
sleep 3; check_same "efter uppladdning"; ok "sajt, portal, niptonline, partner-API och patientsidans svar oförändrade"
curl -s -m 25 "$NIPT/nipt-process/?token=ogiltig" | grep -q "mbp-nipt-unread-card" && ok "patientsidan serveras med det nya kortet" || die "patientsidan visar inte det nya kortet (cache?)"
[ "$(curl -s -m 20 "$NIPT/wp-content/plugins/niptonline-checkout/assets/nipt-nb.js" | md5s)" = "$(md5s < $LN/assets/nipt-nb.js)" ] && ok "nipt-nb.js serveras oförändrad" || die "nipt-nb.js serveras förvanskad"
echo "== Slutkontroll"; check_same "slutkontroll"; ok "allt oförändrat"
junk="$(nk "find $NPLUG -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK på niptonline   (återställ med: tools/deploy-olast-meddelande-kort.sh rollback $BK)"
echo "Läsprov: be någon med ett oläst meddelande öppna sin patientlänk: rött kort överst på Process med knappen 'Öppna meddelandet'."

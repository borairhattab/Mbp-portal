#!/bin/bash
# Driftsättning: knappen "Avsluta ärende" heter "Journalför och avsluta ärende" när Vivi Care är på, du får journalföra och ordern inte är journalförd.
#   Den öppnar då journalfönstret och, när journalföringen lyckats, bekräftelsen för att avsluta. Annars som förut. Bara portalens frontend.
#   Ingen backend, ingen databas, Vivi-brytaren rörs inte.
#
#   tools/deploy-journalfor-avsluta.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
MPLUG="public_html/wp-content/plugins/mbp-portal-api"; PORTAL="public_html/portal"; LM="wordpress-plugin/mbp-portal-api"
MFILES=""
SITE="https://minablodprover.se"; API="$SITE/wp-json/mbp/v1"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
mup() { scp -q -i "$MKEY" -o BatchMode=yes "$1" "$MH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

guard() { local r i; for i in 1 2 3 4; do r="$(mbp_partner_guard)"; [ "$r" = "FEL(inget svar från servern)" ] || break; sleep 20; done; echo "$r"; }
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "pq_status=$(http $API/phone-queue/status)"; echo "tel_status=$(http $API/telephony/status)"; echo "voice_noauth=$(curl -s -m 20 $API/phone-queue/voice)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "packages=$(curl -s -m 20 $API/niptonline/packages | md5s)"
  echo "partner_guard=$(guard)"
}

echo "== Förkontroller"
JS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' portal-frontend/dist/index.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle (kör npm run build)"
grep -q "Din inloggning har gått ut" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen innehåller utloggningsbeskedet" || fail_pre "bundlen är byggd före ändringen"
grep -q "https://minablodprover.se" "portal-frontend/dist/$JS" 2>/dev/null && ok "API-adressen är inbyggd" || fail_pre "API-adressen saknas i bundlen"
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" && echo "$BEFORE" | grep -q "pq_status=401" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/journalfor-avsluta-$TS"
rollback() {
  local b="$1" f
  echo "== ÅTERSTÄLLER från $b"
  mk "test -f $b/portal-index.html && cp -p $b/portal-index.html $PORTAL/index.html" && echo "  återställt: portalens index.html"
  for f in $MFILES; do mk "cp -p $b/m-$(echo $f | tr '/' '_') $MPLUG/$f" && echo "  återställt (MBP): $f" || echo "  ÅTERSTÄLLNINGEN AV $f MISSLYCKADES – backup: $b"; done
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) partner=$(guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
CP=""; for f in $MFILES; do CP="$CP && cp -p $MPLUG/$f $BK/m-$(echo $f | tr '/' '_')"; done
mk "mkdir -p $BK && cp -p $PORTAL/index.html $BK/portal-index.html $CP && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== MBP-backend"
for f in $MFILES; do
  mup "$LM/$f" "$MPLUG/$f.ny" && mk "php -l $MPLUG/$f.ny >/dev/null && mv $MPLUG/$f.ny $MPLUG/$f" || die "uppladdning/php -l $f"
  ok "uppladdad och lintad: $f"
done
sleep 2; check_same "efter MBP-backend"; ok "sajt, portal och partner-API oförändrade"
echo "== Portalens frontend (assets additivt, index.html sist)"
for f in portal-frontend/dist/assets/*; do
  b="$(basename "$f")"
  if [ "$(mk "ls $PORTAL/assets/$b 2>/dev/null | wc -l" | tr -d ' ')" = "0" ]; then mup "$f" "$PORTAL/assets/$b" || die "uppladdning $b"; echo "  uppladdad: assets/$b"; fi
done
for f in portal-frontend/dist/assets/*; do c="$(http $SITE/portal/assets/$(basename "$f"))"; [ "$c" = "200" ] || die "assets/$(basename "$f") svarar $c"; done; ok "alla assets i bygget svarar 200"
mup "portal-frontend/dist/index.html" "$PORTAL/index.html" || die "uppladdning index.html"
curl -s -m 20 "$SITE/portal/" | grep -q "$JS" && ok "portalen pekar på den nya bundlen $JS" || die "portalen pekar inte på $JS"

echo "== Slutkontroll"; check_same "slutkontroll"; ok "alla svar oförändrade jämfört med före"
junk="$(mk "find $MPLUG -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer (MBP)" || bad "macOS-skräp (MBP): $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-journalfor-avsluta.sh rollback $BK)"

echo "Läsprov: slå på Vivi Care, öppna en niptonline-order som inte är journalförd. Knappen ska heta Journalför och avsluta ärende. Utan Vivi eller efter journalföring heter den Avsluta ärende."
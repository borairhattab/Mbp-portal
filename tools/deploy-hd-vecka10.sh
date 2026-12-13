#!/bin/bash
# Driftsättning: varning i hälsodeklarationen när patienten bekräftar en graviditetsvecka före 10+0.
#   Patienten får "Du kan inte ta ditt prov innan du är i vecka 10+0. Det blir tidigast dd-mm-åå" med knapparna
#   "Jag har förstått" (bekräftelsen släpps igenom) och "Avbryt" (valet tas bort). Ren frontend-JS i de tre formulären:
#   MBP (plugin mbp-portal-api): includes/shortcode-health-declaration.php, includes/shortcode-nipt-process.php
#   niptonline.se (plugin niptonline-checkout): includes/nipt-process.php
# Servern ändras inte (den kräver fortfarande vecka 4+0 till 42+6 och edd_confirmed). Ingen databas, inget skickas.
# Ordning: MBP först, niptonline sist. Rollback återställer filerna från backupmappen.
#   tools/deploy-hd-vecka10.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
NKEY="$HOME/.ssh/niptonline_portal"; NH="niptonline.se@ssh.simply.com"; NIPT="https://niptonline.se"
MPLUG="public_html/wp-content/plugins/mbp-portal-api"; PORTAL="public_html/portal"
NPLUG="public_html/wp-content/plugins/niptonline-checkout"
LM="wordpress-plugin/mbp-portal-api"; LN="wordpress-plugin/niptonline-checkout"
MFILES="includes/shortcode-health-declaration.php includes/shortcode-nipt-process.php"
NFILES="includes/nipt-process.php"
SITE="https://minablodprover.se"; API="$SITE/wp-json/mbp/v1"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
mup() { scp -q -i "$MKEY" -o BatchMode=yes "$1" "$MH:$2"; }
nk()  { ssh -i "$NKEY" -o BatchMode=yes -o ConnectTimeout=30 "$NH" "$@"; }
nup() { scp -q -i "$NKEY" -o BatchMode=yes "$1" "$NH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

# Servern dödar ibland wp-cli (exit 137) strax efter tester/uppladdning. Prova igen vid uteblivet svar, aldrig vid ett riktigt fel.
guard() { local r i; for i in 1 2 3 4; do r="$(mbp_partner_guard)"; [ "$r" = "FEL(inget svar från servern)" ] || break; sleep 20; done; echo "$r"; }
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "packages=$(curl -s -m 20 $API/niptonline/packages | md5s)"
  echo "nipt_home=$(http $NIPT/)"; echo "nipt_chain=$(curl -s -m 20 -w ' %{http_code}' "$NIPT/wp-json/niptco/v1/nipt/nipt-process/status?token=ogiltig" | grep -o 'mbp_nipt_invalid_link\| [0-9]*$' | tr -d '\n')"
  echo "partner_guard=$(guard)"
}

echo "== Förkontroller"
for f in $MFILES; do [ -f "$LM/$f" ] && ok "finns lokalt: $f" || fail_pre "saknas lokalt: $f"; done
for f in $NFILES; do [ -f "$LN/$f" ] && ok "finns lokalt: niptonline $f" || fail_pre "saknas lokalt: niptonline $f"; done
for f in $MFILES; do grep -q "hdEarlyWarning" "$LM/$f" && ok "varningen finns i $f" || fail_pre "$f saknar hdEarlyWarning"; done
grep -q "hdEarlyWarning" "$LN/includes/nipt-process.php" && ok "varningen finns i niptonline nipt-process.php" || fail_pre "niptonline nipt-process.php saknar hdEarlyWarning"
tools/run-php-tests.sh >/dev/null 2>&1 && ok "PHP-testerna är gröna" || fail_pre "PHP-testerna är inte gröna (kör tools/run-php-tests.sh)"
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" && echo "$BEFORE" | grep -q "nipt_home=200" && echo "$BEFORE" | grep -q "nipt_chain=mbp_nipt_invalid_link 404" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/hd-vecka10-$TS"
rollback() {
  local b="$1" f
  echo "== ÅTERSTÄLLER från $b"
  # niptonline först (patientsidan slutar anropa nya rutten), sedan portalen, sist MBP-backend
  for f in $NFILES; do nk "cp -p $b/n-$(basename $f) $NPLUG/$f" && echo "  återställt (niptonline): $f" || echo "  ÅTERSTÄLLNINGEN AV niptonline $f MISSLYCKADES – backup: $b"; done
  for f in $MFILES; do mk "cp -p $b/m-$(echo $f | tr '/' '_') $MPLUG/$f" && echo "  återställt (MBP): $f" || echo "  ÅTERSTÄLLNINGEN AV $f MISSLYCKADES – backup: $b"; done
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) nipt=$(http $NIPT/) partner=$(guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
CP=""; for f in $MFILES; do CP="$CP && cp -p $MPLUG/$f $BK/m-$(echo $f | tr '/' '_')"; done
mk "mkdir -p $BK $CP && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
CP=""; for f in $NFILES; do CP="$CP && cp -p $NPLUG/$f $BK/n-$(basename $f)"; done
nk "mkdir -p $BK $CP && ls $BK" || { echo "BACKUP (niptonline) MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== MBP-backend "
for f in $MFILES; do
  mup "$LM/$f" "$MPLUG/$f.ny" && mk "php -l $MPLUG/$f.ny >/dev/null && mv $MPLUG/$f.ny $MPLUG/$f" || die "uppladdning/php -l $f"
  ok "uppladdad och lintad: $f"
done
sleep 2; check_same "efter MBP-backend"; ok "sajt, portal, niptonline-kassa och partner-API oförändrade"

echo "== niptonline.se (patientsidan)"
for f in $NFILES; do
  nup "$LN/$f" "$NPLUG/$f.ny" && nk "php -l $NPLUG/$f.ny >/dev/null && mv $NPLUG/$f.ny $NPLUG/$f" || die "uppladdning/php -l niptonline $f"
  ok "uppladdad och lintad: niptonline $f"
done
nk "grep -q 'hdEarlyWarning' $NPLUG/includes/nipt-process.php" && ok "nya patientsidan ligger på niptonline" || die "nya nipt-process.php ligger inte på niptonline"

echo "== Slutkontroll"; check_same "slutkontroll"; ok "alla svar oförändrade jämfört med före"
junk="$(mk "find $MPLUG -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer (MBP)" || bad "macOS-skräp (MBP): $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-hd-vecka10.sh rollback $BK)"
echo "Kör nu: tools/live-sync.sh check"
echo "Läsprov: öppna patientens hälsodeklaration på en testorder, fyll i ett beräknat förlossningsdatum som ger vecka under 10+0 och tryck Ja, det stämmer: varningen ska komma."

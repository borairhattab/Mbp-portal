#!/bin/bash
# Driftsättning: patientsidan ska fungera på återbetalda/avbrutna ordrar tills personalen avslutat ärendet.
#   niptonline.se (plugin niptonline-checkout): includes/nipt-process.php – på en avbruten/återbetald order visas
#   flikarna Process och Meddelanden (läsa/skriva till läkaren), remissen och ev. provsvars-PDF, samt beskedet
#   "Beställningen har avbrutits". Förloppsraden döljs. Avslutat ärende ("Avsluta ärende") spärrar sidan som förut.
# Bara den filen ändras, ingen backend, ingen databas, inget skickas till någon patient.
#   tools/deploy-patientsida-avbruten.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
NKEY="$HOME/.ssh/niptonline_portal"; NH="niptonline.se@ssh.simply.com"
SITE="https://minablodprover.se"; NIPT="https://niptonline.se"; API="$SITE/wp-json/mbp/v1"
NPLUG="public_html/wp-content/plugins/niptonline-checkout"; LN="wordpress-plugin/niptonline-checkout"; F="includes/nipt-process.php"
mk()  { ssh -i "$HOME/.ssh/mbp_portal" -o BatchMode=yes -o ConnectTimeout=30 "minablodprover.se@ssh.simply.com" "$@"; }   # krävs av mbp_partner_guard
nk()  { ssh -i "$NKEY" -o BatchMode=yes -o ConnectTimeout=30 "$NH" "$@"; }
nup() { scp -q -i "$NKEY" -o BatchMode=yes "$1" "$NH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
[ -f "$LN/$F" ] && ok "finns lokalt: $F" || fail_pre "saknas lokalt: $F"
grep -q "Avbruten/återbetald order: patienten ska ändå nå sin sida" "$LN/$F" && ok "lokal fil har ändringen" || fail_pre "lokal fil saknar ändringen"
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "partner_guard=$(mbp_partner_guard)"; echo "nipt_home=$(http $NIPT/)"
  echo "nipt_chain=$(curl -s -m 20 -w ' %{http_code}' "$NIPT/wp-json/niptco/v1/nipt/nipt-process/status?token=ogiltig" | grep -o 'mbp_nipt_invalid_link\| [0-9]*$' | tr -d '\n')"
}
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "partner_guard=ok" && echo "$BEFORE" | grep -q "nipt_home=200" && echo "$BEFORE" | grep -q "nipt_chain=mbp_nipt_invalid_link 404" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/patientsida-avbruten-$TS"
rollback() {
  local b="$1"
  echo "== ÅTERSTÄLLER från $b"
  nk "cp -p $b/n-nipt-process.php $NPLUG/$F" && echo "  återställt (niptonline): $F" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $b"
  echo "  efter: nipt=$(http $NIPT/) home=$(http $SITE/)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
nk "mkdir -p $BK && cp -p $NPLUG/$F $BK/n-nipt-process.php && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== niptonline.se"
nup "$LN/$F" "$NPLUG/$F" || die "uppladdning"
nk "php -l $NPLUG/$F" >/dev/null || die "php -l"
ok "uppladdad och lintad: $F"
sleep 2
nk "grep -q 'Avbruten/återbetald order: patienten ska ändå nå sin sida' $NPLUG/$F" && ok "nya filen ligger på niptonline" || die "nya filen ligger inte på niptonline"
echo "== Slutkontroll"; check_same "slutkontroll"; ok "alla svar oförändrade jämfört med före"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-patientsida-avbruten.sh rollback $BK)"

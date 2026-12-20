#!/bin/bash
# Driftsättning: rätta meningen om bekräftande prov vid avvikande NIPT-svar (niptonline.se).
#   Tema niptonline: landing-components.php (niptonline_text_avvikande_svar).
# Bara en temafil. Ingen databas, inga plugins, inget på minablodprover.se.
#
#   tools/deploy-se-avvikande-mening.sh check | deploy | rollback <tidsstämpel>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
MODE="${1:-check}"
NKEY="$HOME/.ssh/niptonline_portal"; NH="niptonline.se@ssh.simply.com"
NIPT="https://niptonline.se"
TH="public_html/wp-content/themes/niptonline"; LT="wordpress-theme/niptonline"
F="landing-components.php"
NEW='Vid s(ä|\\u00e4)llsynta avvikelser'
OLD='F(ö|\\u00f6)r de flesta avvikande'
nk()  { ssh -i "$NKEY" -o BatchMode=yes -o ConnectTimeout=30 "$NH" "$@"; }
nup() { scp -q -i "$NKEY" -o BatchMode=yes "$1" "$NH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
page() { curl -s -m 20 "$1"; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
[ -f "$LT/$F" ] && ok "finns lokalt: $F" || fail_pre "saknas lokalt: $F"
grep -q "Vid sällsynta avvikelser" "$LT/$F" && ok "nya meningen finns lokalt" || fail_pre "nya meningen saknas lokalt"
grep -q "För de flesta avvikande" "$LT/$F" && fail_pre "gamla meningen finns kvar lokalt" || ok "gamla meningen är borta lokalt"
snap() { echo "home=$(http $NIPT/)"; echo "privat=$(http $NIPT/privat-nipt/)"; echo "begr=$(http $NIPT/nipt-begransningar/)"; echo "kassa=$(http $NIPT/kassa/)"; echo "vanliga=$(http $NIPT/vanliga-fragor/)"; }
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
[ "$(echo "$BEFORE" | grep -c '=200')" = "5" ] && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/avvikande-mening-$TS"
rollback() {
  local b="mbp-backups/avvikande-mening-$1"
  echo "== ÅTERSTÄLLER från $1"
  nk "cp -p $b/$F $TH/$F" && echo "  återställt: $F" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $b"
  echo "  efter: home=$(http $NIPT/) privat=$(http $NIPT/privat-nipt/)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange tidsstämpel}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup (mapp $BK)"
nk "mkdir -p $BK && cp -p $TH/$F $BK/$F && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$TS"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== Temafil"
nup "$LT/$F" "$TH/$F" || die "uppladdning $F"
nk "php -l $TH/$F" >/dev/null || die "php -l $F"
ok "uppladdad och lintad: $F"
sleep 2; check_same "efter uppladdning"; ok "startsida, privat-nipt, begränsningar, kassa och vanliga frågor svarar 200"
for p in "" privat-nipt/ nipt-begransningar/; do
  h="$(page "$NIPT/$p")"
  echo "$h" | grep -q -E "$NEW" && ok "/$p visar nya meningen" || die "/$p visar inte nya meningen (cache?)"
  echo "$h" | grep -q -E "$OLD" && die "/$p visar fortfarande gamla meningen" || ok "/$p: gamla meningen borta"
done
echo; echo "KLART. Backup-tidsstämpel: $TS   (återställ med: tools/deploy-se-avvikande-mening.sh rollback $TS)"
echo "Kör nu: tools/live-sync.sh check"

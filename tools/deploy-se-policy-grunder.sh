#!/bin/bash
# Driftsättning: svenska integritetspolicyn (rättsliga grunder, roller) och köpvillkoren (punkt 7 och 11) på niptonline.se.
#   Tema niptonline: page-integritetspolicy.php, page-kopvillkor.php.
# Bara två temafiler. Ingen databas, inga plugins, inget på minablodprover.se.
#
#   tools/deploy-se-policy-grunder.sh check | deploy | rollback <tidsstämpel>
# Körs via tools/deploy-policy-grunder.sh (tillsammans med norska temat) och tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
MODE="${1:-check}"
NKEY="$HOME/.ssh/niptonline_portal"; NH="niptonline.se@ssh.simply.com"
NIPT="https://niptonline.se"
TH="public_html/wp-content/themes/niptonline"; LT="wordpress-theme/niptonline"
FILES="page-integritetspolicy.php page-kopvillkor.php"
nk()  { ssh -i "$NKEY" -o BatchMode=yes -o ConnectTimeout=30 "$NH" "$@"; }
nup() { scp -q -i "$NKEY" -o BatchMode=yes "$1" "$NH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
page() { curl -s -m 20 "$1"; }
WPCLI='$_SERVER["HTTP_HOST"]="niptonline.se"; $_SERVER["REQUEST_URI"]="/"; define("DISABLE_WP_CRON",true); require "wp-load.php"; if(!function_exists("w3tc_flush_url")) exit(3);'
can_flush() { nk "cd public_html && php -r '$WPCLI'" >/dev/null 2>&1; }
flush() { nk "cd public_html && php -r '$WPCLI w3tc_flush_url(home_url(\"/integritetspolicy/\")); w3tc_flush_url(home_url(\"/kopvillkor/\"));'" >/dev/null 2>&1; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
for f in $FILES; do [ -f "$LT/$f" ] && ok "finns lokalt: $f" || fail_pre "saknas lokalt: $f"; done
grep -q "Patientenkät för vårt kvalitetsarbete" "$LT/page-integritetspolicy.php" && ok "nya policytexten finns lokalt" || fail_pre "nya policytexten saknas lokalt"
grep -q "Fullgjord tjänst och återbetalning" "$LT/page-kopvillkor.php" && ok "nya villkorstexten finns lokalt" || fail_pre "nya villkorstexten saknas lokalt"
grep -q "konsumentköplagens bestämmelser" "$LT/page-kopvillkor.php" && fail_pre "gamla reklamationstexten finns kvar lokalt" || ok "gamla reklamationstexten är borta lokalt"
snap() { echo "home=$(http $NIPT/)"; echo "privat=$(http $NIPT/privat-nipt/)"; echo "begr=$(http $NIPT/nipt-begransningar/)"; echo "kassa=$(http $NIPT/kassa/)"; echo "policy=$(http $NIPT/integritetspolicy/)"; echo "villkor=$(http $NIPT/kopvillkor/)"; }
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
[ "$(echo "$BEFORE" | grep -c '=200')" = "6" ] && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
for u in integritetspolicy kopvillkor; do page "$NIPT/$u/" | grep -q "konsumentköplagen\|berättigat intresse</strong> att följa upp" && ok "/$u/ visar gamla texten i dag" || fail_pre "/$u/ visar inte gamla texten (redan driftsatt?)"; done
can_flush && ok "sidornas cache kan rensas" || fail_pre "kan inte rensa W3 Total Cache på servern"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/policy-grunder-$TS"
rollback() {
  local b="mbp-backups/policy-grunder-$1" f
  echo "== ÅTERSTÄLLER från $1"
  for f in $FILES; do nk "cp -p $b/$f $TH/$f" && echo "  återställt: $f" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $b"; done
  flush && echo "  cachen rensad" || echo "  CACHEN KUNDE INTE RENSAS"
  echo "  efter: home=$(http $NIPT/) policy=$(http $NIPT/integritetspolicy/) villkor=$(http $NIPT/kopvillkor/)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange tidsstämpel}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup (mapp $BK)"
nk "mkdir -p $BK && for f in $FILES; do cp -p $TH/\$f $BK/\$f; done && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$TS"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== Temafiler"
for f in $FILES; do
  nup "$LT/$f" "$TH/$f" || die "uppladdning $f"
  nk "php -l $TH/$f" >/dev/null || die "php -l $f"
  ok "uppladdad och lintad: $f"
done
sleep 6; flush || die "kunde inte rensa sidornas cache"
ok "cachen rensad"; sleep 2; check_same "efter uppladdning"; ok "startsida, privat-nipt, begränsningar, kassa, policy och villkor svarar 200"
h="$(page "$NIPT/integritetspolicy/")"
echo "$h" | grep -q "Patientenkät för vårt kvalitetsarbete" && ok "/integritetspolicy/ visar nya texten" || die "/integritetspolicy/ visar inte nya texten (cache?)"
echo "$h" | grep -q "Stripe</strong> hanterar din betalning" && ok "Stripe står som egen ansvarig" || die "Stripe-raden saknas"
h="$(page "$NIPT/kopvillkor/")"
echo "$h" | grep -q "Fullgjord tjänst och återbetalning" && ok "/kopvillkor/ visar nya punkt 7" || die "/kopvillkor/ visar inte nya punkt 7 (cache?)"
echo "$h" | grep -q "domstol där du har hemvist" && ok "/kopvillkor/ visar nya punkt 11" || die "/kopvillkor/ visar inte nya punkt 11"
echo "$h" | grep -q "konsumentköplagens" && die "/kopvillkor/ visar fortfarande gamla reklamationstexten" || ok "gamla reklamationstexten är borta"
echo; echo "KLART. Backup-tidsstämpel: $TS   (återställ med: tools/deploy-se-policy-grunder.sh rollback $TS)"

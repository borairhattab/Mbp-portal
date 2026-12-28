#!/bin/bash
# Driftsättning vid lanseringen av norska sajten: tar bort det dolda undantaget ?fnr=1 på SVENSKA kassan
# (norskt fødselsnummer släpptes igenom på svenska kassan innan norska sajten fanns). Efter lanseringen kräver svenska kassan alltid svenskt personnummer.
#   niptonline.se:      plugin niptonline-checkout, assets/checkout.js (flaggan ALLOW_FNR borta)
#   minablodprover.se:  plugin mbp-portal-api, includes/rest/niptonline-shop.php (svenska kassan ignorerar allow_fnr)
# Norska kassan (NIPTCO_MARKET=NO) och klinikportalens hantering av norska ordrar är oförändrade.
#
#   tools/deploy-se-fnr-bort.sh check | deploy | rollback <tidsstämpel>
# Kör via tools/ship.sh, EFTER tools/deploy-no-cutover.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
NKEY="$HOME/.ssh/niptonline_portal"; NH="niptonline.se@ssh.simply.com"
SITE="https://minablodprover.se"; NIPT="https://niptonline.se"; API="$SITE/wp-json/mbp/v1"
JSF="wordpress-plugin/niptonline-checkout/assets/checkout.js"; JSR="public_html/wp-content/plugins/niptonline-checkout/assets/checkout.js"
PHF="wordpress-plugin/mbp-portal-api/includes/rest/niptonline-shop.php"; PHR="public_html/wp-content/plugins/mbp-portal-api/includes/rest/niptonline-shop.php"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
nk()  { ssh -i "$NKEY" -o BatchMode=yes -o ConnectTimeout=30 "$NH" "$@"; }
mup() { scp -q -i "$MKEY" -o BatchMode=yes "$1" "$MH:$2"; }
nup() { scp -q -i "$NKEY" -o BatchMode=yes "$1" "$NH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }
guard() { local r i; for i in 1 2 3 4; do r="$(mbp_partner_guard)"; [ "$r" = "FEL(inget svar från servern)" ] || break; sleep 20; done; echo "$r"; }
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"; echo "packages_code=$(http $API/niptonline/packages)"
  echo "nipt_home=$(http $NIPT/)"; echo "kassa=$(http $NIPT/kassa/)"; echo "tack=$(http $NIPT/tack/)"; echo "nokassa=$(http $NIPT/no/kassa/)"; echo "partner_guard=$(guard)"
}

echo "== Förkontroller"
[ -f "$JSF" ] && [ -f "$PHF" ] || fail_pre "filer saknas lokalt"
node --check "$JSF" 2>/dev/null && ok "node --check checkout.js" || fail_pre "checkout.js har syntaxfel"
PHPB="$(command -v php || echo /opt/homebrew/bin/php)"; "$PHPB" -l "$PHF" >/dev/null 2>&1 && ok "php -l niptonline-shop.php" || fail_pre "php -l niptonline-shop.php"
"$PHPB" tests/marknad/test_se_fnr_gate.php 2>&1 | tail -1 | grep -q " 0 fel" && ok "test_se_fnr_gate.php: 0 fel" || fail_pre "test_se_fnr_gate.php har fel"
grep -qE 'ALLOW_FNR|allow_fnr|fnr=1' "$JSF" && fail_pre "checkout.js har kvar fnr-undantaget" || ok "checkout.js saknar undantaget"
grep -q 'pnr_accept( $pnr, false )' "$PHF" && ok "backend ignorerar allow_fnr på svenska kassan" || fail_pre "backend-ändringen saknas"
# main == live (ship har kontrollerat det); jämför arbetsträdet mot main
D1="$(git diff --name-only main -- wordpress-plugin | sort | tr '\n' ' ')"
[ "$D1" = "$PHF $JSF " ] && ok "bara dessa två plugin-filer skiljer mot live" || fail_pre "andra plugin-filer skiljer mot live: $D1"
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
for k in home=200 portal=200 packages_code=200 partner_guard=ok nipt_home=200 kassa=200 tack=200; do echo "$BEFORE" | grep -qx "$k" || fail_pre "utgångsläget saknar $k"; done
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BKN="mbp-backups/se-fnr-bort-$TS"; BKM="mbp-backups/se-fnr-bort-$TS"
rollback() {
  local t="$1"
  echo "== ÅTERSTÄLLER ($t)"
  nk "cp -p mbp-backups/se-fnr-bort-$t/checkout.js $JSR" && echo "  återställt: checkout.js (niptonline)" || echo "  ÅTERSTÄLLNINGEN AV checkout.js MISSLYCKADES – backup: mbp-backups/se-fnr-bort-$t"
  mk "cp -p mbp-backups/se-fnr-bort-$t/niptonline-shop.php $PHR" && echo "  återställt: niptonline-shop.php (minablodprover)" || echo "  ÅTERSTÄLLNINGEN AV niptonline-shop.php MISSLYCKADES – backup: mbp-backups/se-fnr-bort-$t"
  echo "  efter: kassa=$(http $NIPT/kassa/) packages_code=$(http $API/niptonline/packages)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange tidsstämpel}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup"
nk "mkdir -p $BKN && cp -p $JSR $BKN/checkout.js && ls $BKN" && mk "mkdir -p $BKM && cp -p $PHR $BKM/niptonline-shop.php && ls $BKM" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$TS"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
echo "== minablodprover.se: backend först (ignorerar allow_fnr)"
mup "$PHF" "$PHR.ny" || die "uppladdning niptonline-shop.php"
mk "php -l $PHR.ny >/dev/null" || die "php -l niptonline-shop.php"
[ "$(mk "md5sum $PHR.ny | cut -c1-32")" = "$(md5s < $PHF)" ] && ok "md5 stämmer" || die "niptonline-shop.php skadad"
mk "chmod 644 $PHR.ny && mv $PHR.ny $PHR" || die "filbyte niptonline-shop.php"
echo "== niptonline.se: checkout.js"
nup "$JSF" "$JSR.ny" || die "uppladdning checkout.js"
[ "$(nk "md5sum $JSR.ny | cut -c1-32")" = "$(md5s < $JSF)" ] && ok "md5 stämmer" || die "checkout.js skadad"
nk "chmod 644 $JSR.ny && mv $JSR.ny $JSR" || die "filbyte checkout.js"
sleep 4
echo "== Efterkontroller"
A=""; for i in 1 2 3; do A="$(snap)"; [ "$A" = "$BEFORE" ] && break; sleep 6; done
[ "$A" = "$BEFORE" ] && ok "sajter, portal, kassa, tack, norska kassan och partner-API svarar som före" || { echo "$A" | sed 's/^/  efter: /'; die "svaren skiljer från utgångsläget"; }
[ "$(nk "grep -c 'ALLOW_FNR' $JSR")" = "0" ] && ok "checkout.js på servern saknar undantaget" || die "checkout.js på servern har kvar ALLOW_FNR"
[ "$(mk "grep -c 'pnr_accept( \$pnr, false )' $PHR")" = "1" ] && ok "backend på servern ignorerar allow_fnr" || die "backend-ändringen finns inte på servern"
KS="$(curl -s -m 25 $NIPT/kassa/)"; echo "$KS" | grep -q "niptco" && ok "svenska kassan renderas" || die "svenska kassan renderas inte"
echo; echo "KLART. Backup: mbp-backups/se-fnr-bort-$TS (både niptonline och minablodprover)"
echo "Återställ med: tools/deploy-se-fnr-bort.sh rollback $TS"

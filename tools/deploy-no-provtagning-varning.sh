#!/bin/bash
# Driftsättning: lägger till varningsrutan "Prøven må tas i Sverige" överst i den dolda norska kassan (/no/kassa/) och en obligatorisk kryssruta före köpvillkoren
# (ägarens begäran 2026-12-26). Bara templates/kassa-no.php, assets/checkout-no.js och assets/checkout-no.css. Svenska kassan och tack-sidan ska vara helt oförändrade.
#
#   tools/deploy-no-provtagning-varning.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
NKEY="$HOME/.ssh/niptonline_portal"; NH="niptonline.se@ssh.simply.com"
NPLUG="public_html/wp-content/plugins/niptonline-checkout"; LN="wordpress-plugin/niptonline-checkout"
FILES="templates/kassa-no.php assets/checkout-no.js assets/checkout-no.css"
F="templates/kassa-no.php"
SITE="https://minablodprover.se"; NIPT="https://niptonline.se"; API="$SITE/wp-json/mbp/v1"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
nk()  { ssh -i "$NKEY" -o BatchMode=yes -o ConnectTimeout=30 "$NH" "$@"; }
nup() { scp -q -i "$NKEY" -o BatchMode=yes "$1" "$NH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }
guard() { local r i; for i in 1 2 3 4; do r="$(mbp_partner_guard)"; [ "$r" = "FEL(inget svar från servern)" ] || break; sleep 20; done; echo "$r"; }
# Kassa- och tack-sidan utan W3TC-tidsstämpel och utan versionsnumret på CSS/JS (?ver=...). Tomt svar = misslyckad läsning.
page_html() { local h; h="$(curl -s -m 25 "$1")"; [ -n "$h" ] && echo "$h" | grep -q "niptco" && echo "$h" | grep -v 'Served from:' | sed -E 's/ver=[0-9.]+//g' | md5s; }
kassa_sum() { echo "kassa=$(page_html "$NIPT/kassa/") tack=$(page_html "$NIPT/tack/")"; }
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "nipt_home=$(http $NIPT/)"
  echo "kassa=$(http $NIPT/kassa/)"; echo "tack=$(http $NIPT/tack/)"; echo "nokassa=$(http $NIPT/no/kassa/)"; echo "notack=$(http $NIPT/no/tack/)"; echo "partner_guard=$(guard)"
}
WPCLI='$_SERVER["HTTP_HOST"]="niptonline.se"; $_SERVER["REQUEST_URI"]="/"; define("DISABLE_WP_CRON",true); require "wp-load.php"; if(!function_exists("w3tc_flush_url")) exit(3);'
flush() { nk "cd public_html && php -r '$WPCLI w3tc_flush_url(home_url(\"/kassa/\")); w3tc_flush_url(home_url(\"/tack/\")); w3tc_flush_url(home_url(\"/no/kassa/\")); w3tc_flush_url(home_url(\"/no/tack/\"));'" >/dev/null 2>&1; }
fresh_kassa() { local v i; flush; for i in 1 2 3; do v="$(kassa_sum)"; case "$v" in *"kassa= "*|*"tack="|*"tack= "*) sleep 4;; *) echo "$v"; return;; esac; done; echo "$v"; }

echo "== Förkontroller"
for x in $FILES; do [ -f "$LN/$x" ] || fail_pre "saknas lokalt: $LN/$x"; done
LASTLIVE="$(git tag --list 'live-*' --sort=-creatordate | head -1)"  # main har redan ändringen (sammanslagen utan deploy), så jämför mot senaste live-taggen
DIFF="$(git diff --name-only "$LASTLIVE" HEAD -- wordpress-plugin | sort | tr '\n' ' ')"
WANT="$(for x in $FILES; do echo "$LN/$x"; done | sort | tr '\n' ' ')"
if [ "$DIFF" = "$WANT" ]; then ok "bara de tre avsedda filerna är ändrade mot main"; else fail_pre "andra filer än de avsedda är ändrade: $DIFF"; fi
grep -q "sv_ack" "$LN/assets/checkout-no.js" && ok "JS har kontrollen för kryssrutan" || fail_pre "JS saknar kryssrutekontrollen"
[ "$(grep -c "Prøven må tas i Sverige" "$LN/$F")" = "1" ] && ok "mallen har varningsrutan (en gång, gäller båda varianterna)" || fail_pre "mallen har inte varningen exakt en gång"
NOB="$(curl -s -m 25 "$NIPT/no/kassa/")"; echo "$NOB" | grep -q "Prøven må tas i Sverige" && fail_pre "varningen finns redan på live" || ok "live saknar varningen i dag"; echo "$NOB" | grep -q "Östra Klevgatan 7, 452 30" && ok "live har Östra Klevgatan 7" || fail_pre "live har inte förväntad adress"
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" \
  && echo "$BEFORE" | grep -q "nipt_home=200" && echo "$BEFORE" | grep -q "kassa=200" && echo "$BEFORE" | grep -q "tack=200" && echo "$BEFORE" | grep -q "nokassa=200" && echo "$BEFORE" | grep -q "notack=200" && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
KB="$(fresh_kassa)"; KB2="$(fresh_kassa)"
[ -n "$KB" ] && [ "$KB" = "$KB2" ] && ok "kassa/tack är stabila (utan versionsnummer): $KB" || fail_pre "kassa/tack går inte att läsa stabilt: '$KB' / '$KB2'"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/no-provtagning-varning-$TS"
rollback() {
  local b="$1"
  echo "== ÅTERSTÄLLER från $b"
  nk "cp -p $b/templates/kassa-no.php $NPLUG/templates/kassa-no.php && cp -p $b/assets/checkout-no.js $b/assets/checkout-no.css $NPLUG/assets/" && echo "  återställt: $FILES" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $b"
  flush
  echo "  efter: nipt_home=$(http $NIPT/) kassa=$(http $NIPT/kassa/) tack=$(http $NIPT/tack/) nokassa=$(http $NIPT/no/kassa/)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK på niptonline)"
nk "mkdir -p $BK/templates $BK/assets && cp -p $NPLUG/templates/kassa-no.php $BK/templates/ && cp -p $NPLUG/assets/checkout-no.js $NPLUG/assets/checkout-no.css $BK/assets/ && find $BK -type f | wc -l" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
echo "== niptonline"
for x in $FILES; do
  nup "$LN/$x" "$NPLUG/$x.ny" || die "uppladdning av $x"
  case "$x" in *.php) nk "php -l $NPLUG/$x.ny >/dev/null" || die "php -l $x";; esac
  [ "$(nk "md5sum $NPLUG/$x.ny | cut -c1-32")" = "$(md5s < $LN/$x)" ] && ok "uppladdad: $x (md5 stämmer)" || die "$x skadad vid uppladdning"
done
for x in $FILES; do nk "chmod 644 $NPLUG/$x.ny && mv $NPLUG/$x.ny $NPLUG/$x" || die "filbytet av $x"; done
ok "tre filer bytta"
flush; sleep 3
A=""; for i in 1 2 3; do A="$(snap)"; [ "$A" = "$BEFORE" ] && break; sleep 6; done
[ "$A" = "$BEFORE" ] && ok "sajt, portal, niptonline, kassa, tack och partner-API oförändrade (status)" || { echo "$A" | sed 's/^/  efter: /'; die "svaren skiljer från utgångsläget"; }
KA=""; for i in 1 2 3; do KA="$(fresh_kassa)"; [ "$KA" = "$KB" ] && break; sleep 5; done
[ "$KA" = "$KB" ] && ok "kassa och tack är identiska (HTML, bortsett från versionsnumret)" || die "kassa/tack ändrades: före $KB, efter '$KA'"
NOA=""; for i in 1 2 3; do flush; NOA="$(curl -s -m 25 "$NIPT/no/kassa/")"; echo "$NOA" | grep -q "Prøven må tas i Sverige" && break; sleep 4; done
echo "$NOA" | grep -q "Prøven må tas i Sverige" && echo "$NOA" | grep -q "Östra Klevgatan 7, 452 30" && ok "/no/kassa/ visar varningen och Östra Klevgatan 7" || die "/no/kassa/ visar inte varningen"
[ "$(nk "grep -c sv_ack $NPLUG/assets/checkout-no.js")" -ge 1 ] && ok "checkout-no.js på servern har kryssrutekontrollen" || die "checkout-no.js på servern saknar kontrollen"
echo "$NOA" | grep -q "niptco-sv-ack" && ok "/no/kassa/ har kryssrutan" || die "/no/kassa/ saknar kryssrutan"
echo "$NOA" | grep -q "NOK" && echo "$NOA" | grep -q "noindex" && ok "/no/kassa/ visar fortfarande NOK och noindex" || die "/no/kassa/ ser fel ut"
junk="$(nk "find $NPLUG -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK (niptonline)"
echo "Återställ med: tools/deploy-no-provtagning-varning.sh rollback $BK"

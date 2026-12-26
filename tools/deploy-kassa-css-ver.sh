#!/bin/bash
# Driftsättning: höjer versionsnumret på niptonline-checkouts filer (NIPTCO_VER 0.11.1 -> 0.11.2) så att den nya knappstilen (checkout.css) når
# besökare som redan cachat gamla CSS:en (servern ger 1 år cache och URL:en hade samma ?ver). Bara en rad i niptonline-checkout.php.
# Kassans HTML ska vara identisk förutom versionsnumret (?ver=).
#
#   tools/deploy-kassa-css-ver.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
NKEY="$HOME/.ssh/niptonline_portal"; NH="niptonline.se@ssh.simply.com"
NPLUG="public_html/wp-content/plugins/niptonline-checkout"; LN="wordpress-plugin/niptonline-checkout"
F="niptonline-checkout.php"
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
  echo "kassa=$(http $NIPT/kassa/)"; echo "tack=$(http $NIPT/tack/)"; echo "partner_guard=$(guard)"
}
WPCLI='$_SERVER["HTTP_HOST"]="niptonline.se"; $_SERVER["REQUEST_URI"]="/"; define("DISABLE_WP_CRON",true); require "wp-load.php"; if(!function_exists("w3tc_flush_url")) exit(3);'
flush() { nk "cd public_html && php -r '$WPCLI w3tc_flush_url(home_url(\"/kassa/\")); w3tc_flush_url(home_url(\"/tack/\"));'" >/dev/null 2>&1; }
fresh_kassa() { local v i; flush; for i in 1 2 3; do v="$(kassa_sum)"; case "$v" in *"kassa= "*|*"tack="|*"tack= "*) sleep 4;; *) echo "$v"; return;; esac; done; echo "$v"; }

echo "== Förkontroller"
[ -f "$LN/$F" ] || fail_pre "saknas lokalt: $LN/$F"
DIFF="$(git diff --name-only main -- wordpress-plugin | sort | tr '\n' ' ')"
if [ -z "$DIFF" ] || [ "$DIFF" = "$LN/$F " ]; then ok "bara $F är ändrad mot main"; else fail_pre "fler filer ändrade än $F: $DIFF"; fi
grep -q "define( 'NIPTCO_VER', '0.11.2' )" "$LN/$F" && ok "versionen är 0.11.2" || fail_pre "versionen är inte 0.11.2"
grep -q "Tydlig knapp" "$LN/assets/checkout.css" && ok "knappstilen ligger i checkout.css (deployad)" || fail_pre "knappstilen saknas"
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" \
  && echo "$BEFORE" | grep -q "nipt_home=200" && echo "$BEFORE" | grep -q "kassa=200" && echo "$BEFORE" | grep -q "tack=200" && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
KB="$(fresh_kassa)"; KB2="$(fresh_kassa)"
[ -n "$KB" ] && [ "$KB" = "$KB2" ] && ok "kassa/tack är stabila (utan versionsnummer): $KB" || fail_pre "kassa/tack går inte att läsa stabilt: '$KB' / '$KB2'"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/kassa-css-ver-$TS"
rollback() {
  local b="$1"
  echo "== ÅTERSTÄLLER från $b"
  nk "cp -p $b/plugin-main.php $NPLUG/$F" && echo "  återställt: $F" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $b"
  flush
  echo "  efter: nipt_home=$(http $NIPT/) kassa=$(http $NIPT/kassa/) tack=$(http $NIPT/tack/)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK på niptonline)"
nk "mkdir -p $BK && cp -p $NPLUG/$F $BK/plugin-main.php && ls $BK | wc -l" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
echo "== niptonline"
nup "$LN/$F" "$NPLUG/$F.ny" || die "uppladdning"
nk "php -l $NPLUG/$F.ny >/dev/null" || die "php -l"
[ "$(nk "md5sum $NPLUG/$F.ny | cut -c1-32")" = "$(md5s < $LN/$F)" ] && ok "uppladdad (md5 stämmer)" || die "filen skadad vid uppladdning"
nk "chmod 644 $NPLUG/$F.ny && mv $NPLUG/$F.ny $NPLUG/$F" || die "filbytet"
ok "niptonline-checkout.php bytt"
flush; sleep 3
A=""; for i in 1 2 3; do A="$(snap)"; [ "$A" = "$BEFORE" ] && break; sleep 6; done
[ "$A" = "$BEFORE" ] && ok "sajt, portal, niptonline, kassa, tack och partner-API oförändrade (status)" || { echo "$A" | sed 's/^/  efter: /'; die "svaren skiljer från utgångsläget"; }
KA=""; for i in 1 2 3; do KA="$(fresh_kassa)"; [ "$KA" = "$KB" ] && break; sleep 5; done
[ "$KA" = "$KB" ] && ok "kassa och tack är identiska (HTML, bortsett från versionsnumret)" || die "kassa/tack ändrades: före $KB, efter '$KA'"
VV=""; for i in 1 2 3; do VV="$(curl -s -m 25 "$NIPT/kassa/" | grep -o 'checkout.css?ver=0.11.2' | head -1)"; [ -n "$VV" ] && break; flush; sleep 4; done
[ -n "$VV" ] && ok "kassan pekar på checkout.css?ver=0.11.2" || die "kassan har inte fått nya versionsnumret"
junk="$(nk "find $NPLUG -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK (niptonline)"
echo "Återställ med: tools/deploy-kassa-css-ver.sh rollback $BK"

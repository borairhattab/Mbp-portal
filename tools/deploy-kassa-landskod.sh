#!/bin/bash
# Driftsättning: mobilnumret i kassan kräver landskod (ägarens önskan 2026-12-22) och fältet visar landskod i platshållaren.
# Svenska kassan: +46 70 123 45 67. Norska kassan: +47 412 34 567. Fem filer i niptonline-checkout (mallar, JS, versionsnummer 0.11.4).
# Servern normaliserar som förut; tack-sidan ska vara helt oförändrad.
#
#   tools/deploy-kassa-landskod.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
NKEY="$HOME/.ssh/niptonline_portal"; NH="niptonline.se@ssh.simply.com"
NPLUG="public_html/wp-content/plugins/niptonline-checkout"; LN="wordpress-plugin/niptonline-checkout"
FILES="niptonline-checkout.php assets/checkout.js assets/checkout-no.js templates/kassa.php templates/kassa-no.php"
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
kassa_sum() { echo "tack=$(page_html "$NIPT/tack/")"; }
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "nipt_home=$(http $NIPT/)"
  echo "kassa=$(http $NIPT/kassa/)"; echo "tack=$(http $NIPT/tack/)"; echo "nokassa=$(http $NIPT/no/kassa/)"; echo "notack=$(http $NIPT/no/tack/)"; echo "partner_guard=$(guard)"
}
WPCLI='$_SERVER["HTTP_HOST"]="niptonline.se"; $_SERVER["REQUEST_URI"]="/"; define("DISABLE_WP_CRON",true); require "wp-load.php"; if(!function_exists("w3tc_flush_url")) exit(3);'
flush() { nk "cd public_html && php -r '$WPCLI w3tc_flush_url(home_url(\"/kassa/\")); w3tc_flush_url(home_url(\"/tack/\")); w3tc_flush_url(home_url(\"/no/kassa/\")); w3tc_flush_url(home_url(\"/no/tack/\"));'" >/dev/null 2>&1; }
fresh_kassa() { local v i; flush; for i in 1 2 3; do v="$(kassa_sum)"; case "$v" in *"tack="|*"tack= "*) sleep 4;; *) echo "$v"; return;; esac; done; echo "$v"; }

echo "== Förkontroller"
for f in $FILES; do [ -f "$LN/$f" ] || fail_pre "saknas lokalt: $LN/$f"; done
DIFF="$(git diff --name-only main -- wordpress-plugin | sort | tr '\n' ' ')"; WANT="$(for f in $FILES; do echo "$LN/$f"; done | sort | tr '\n' ' ')"
[ "$DIFF" = "$WANT" ] && ok "bara de fem filerna är ändrade mot main" || fail_pre "andra filer ändrade än de fem: $DIFF"
grep -q 'placeholder="+46 70 123 45 67"' "$LN/templates/kassa.php" && grep -q 'placeholder="+47 412 34 567"' "$LN/templates/kassa-no.php" && ok "mallarna har platshållare med landskod" || fail_pre "platshållare saknas i mallarna"
grep -q "NIPTCO_VER', '0.11.4'" "$LN/niptonline-checkout.php" && ok "versionsnumret är 0.11.4" || fail_pre "versionsnumret är inte bumpat"
NOB="$(curl -s -m 25 "$NIPT/no/kassa/")"; echo "$NOB" | grep -q 'placeholder="412 34 567"' && ok "live visar i dag gammal norsk platshållare" || fail_pre "live visar inte förväntad gammal platshållare"
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" \
  && echo "$BEFORE" | grep -q "nipt_home=200" && echo "$BEFORE" | grep -q "kassa=200" && echo "$BEFORE" | grep -q "tack=200" && echo "$BEFORE" | grep -q "nokassa=200" && echo "$BEFORE" | grep -q "notack=200" && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
KB="$(fresh_kassa)"; KB2="$(fresh_kassa)"
[ -n "$KB" ] && [ "$KB" = "$KB2" ] && ok "kassa/tack är stabila (utan versionsnummer): $KB" || fail_pre "kassa/tack går inte att läsa stabilt: '$KB' / '$KB2'"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/kassa-landskod-$TS"
rollback() {
  local b="$1"
  echo "== ÅTERSTÄLLER från $b"
  nk "for f in $FILES; do cp -p $b/\$(basename \$f) $NPLUG/\$f; done" && echo "  återställt: $FILES" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $b"
  flush
  echo "  efter: nipt_home=$(http $NIPT/) kassa=$(http $NIPT/kassa/) tack=$(http $NIPT/tack/) nokassa=$(http $NIPT/no/kassa/)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK på niptonline)"
nk "mkdir -p $BK && for f in $FILES; do cp -p $NPLUG/\$f $BK/\$(basename \$f); done; ls $BK | wc -l" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
echo "== niptonline"
for f in $FILES; do
  nup "$LN/$f" "$NPLUG/$f.ny" || die "uppladdning $f"
  case "$f" in *.php) nk "php -l $NPLUG/$f.ny >/dev/null" || die "php -l $f";; esac
  [ "$(nk "md5sum $NPLUG/$f.ny | cut -c1-32")" = "$(md5s < $LN/$f)" ] && ok "uppladdad $f (md5 stämmer)" || die "$f skadad vid uppladdning"
done
for f in $FILES; do nk "chmod 644 $NPLUG/$f.ny && mv $NPLUG/$f.ny $NPLUG/$f" || die "filbytet $f"; done
ok "alla fem filer bytta"
flush; sleep 3
A=""; for i in 1 2 3; do A="$(snap)"; [ "$A" = "$BEFORE" ] && break; sleep 6; done
[ "$A" = "$BEFORE" ] && ok "sajt, portal, niptonline, kassa, tack och partner-API oförändrade (status)" || { echo "$A" | sed 's/^/  efter: /'; die "svaren skiljer från utgångsläget"; }
KA=""; for i in 1 2 3; do KA="$(fresh_kassa)"; [ "$KA" = "$KB" ] && break; sleep 5; done
[ "$KA" = "$KB" ] && ok "kassa och tack är identiska (HTML, bortsett från versionsnumret)" || die "kassa/tack ändrades: före $KB, efter '$KA'"
SEA=""; NOA=""; for i in 1 2 3; do flush; SEA="$(curl -s -m 25 "$NIPT/kassa/")"; NOA="$(curl -s -m 25 "$NIPT/no/kassa/")"; echo "$SEA" | grep -q 'placeholder="+46 70 123 45 67"' && echo "$NOA" | grep -q 'placeholder="+47 412 34 567"' && break; sleep 4; done
echo "$SEA" | grep -q 'placeholder="+46 70 123 45 67"' && ok "/kassa/ visar +46-platshållaren" || die "/kassa/ visar inte nya platshållaren"
echo "$NOA" | grep -q 'placeholder="+47 412 34 567"' && ok "/no/kassa/ visar +47-platshållaren" || die "/no/kassa/ visar inte nya platshållaren"
echo "$NOA" | grep -q "NOK" && echo "$NOA" | grep -q "noindex" && ok "/no/kassa/ visar fortfarande NOK och noindex" || die "/no/kassa/ ser fel ut"
echo "$SEA" | grep -q "ver=0.11.4" && ok "/kassa/ laddar JS med versionsnummer 0.11.4" || die "/kassa/ har inte nya versionsnumret"
JSU="$(echo "$SEA" | grep -o 'https://niptonline.se/[^"]*checkout\.js?ver=[0-9.]*' | head -1)"
[ -n "$JSU" ] && [ "$(curl -s -m 25 "$JSU" | grep -c 'mobilnumret med landskod')" -ge 1 ] && ok "den publicerade checkout.js har nya valideringen" || die "publicerade checkout.js är inte den nya"
JSN="$(echo "$NOA" | grep -o 'https://niptonline.se/[^"]*checkout-no\.js?ver=[0-9.]*' | head -1)"
[ -n "$JSN" ] && [ "$(curl -s -m 25 "$JSN" | grep -c 'mobilnummeret med landkode')" -ge 1 ] && ok "den publicerade checkout-no.js har nya valideringen" || die "publicerade checkout-no.js är inte den nya"
junk="$(nk "find $NPLUG -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK (niptonline)"
echo "Återställ med: tools/deploy-kassa-landskod.sh rollback $BK"

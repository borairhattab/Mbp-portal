#!/bin/bash
# Driftsättning: uppdaterar tema och plugin i den norska byggsajten (public_html/no-ny på niptonline.se) från grenen.
# Rör inte databasen, svenska sajten eller Complianz. Används för texter/design under byggfasen.
#
#   tools/deploy-no-theme.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh. Förutsätter att tools/deploy-no-install.sh redan körts (mappen no-ny med markör finns).
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
NKEY="$HOME/.ssh/niptonline_portal"; NH="niptonline.se@ssh.simply.com"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
NEWDIR="no-ny"
# Efter lanseringen ligger sajten i public_html/no (indexerbar, blog_public=1); under bygget i no-ny (noindex)
if ssh -i "$HOME/.ssh/niptonline_portal" -o BatchMode=yes -o ConnectTimeout=30 niptonline.se@ssh.simply.com "test -f public_html/no/.mbp-no-install" 2>/dev/null; then NEWDIR="no"; fi
ND="public_html/$NEWDIR"; TH="$ND/wp-content/themes/niptonline"; PL="$ND/wp-content/plugins/niptonline-checkout"
LT="wordpress-theme/niptonline-no"; LN="wordpress-plugin/niptonline-checkout"
SITE="https://minablodprover.se"; NIPT="https://niptonline.se"; API="$SITE/wp-json/mbp/v1"; NEWURL="$NIPT/$NEWDIR"
SLUGS="nipt-pris slik-fungerer-det her-finner-du-oss kassa tack kontakt kjopsvilkar personvern cookie-policy vanlige-sporsmal om-oss om-nipt nipt-treffsikkerhet nipt-begrensninger nipt-barnets-kjonn nipt-tvillinger privat-nipt sammenlign-pakker pasientportalen nipt-process avslojande"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
nk()  { ssh -i "$NKEY" -o BatchMode=yes -o ConnectTimeout=30 "$NH" "$@"; }
nup() { scp -q -i "$NKEY" -o BatchMode=yes "$1" "$NH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }
guard() { local r i; for i in 1 2 3 4; do r="$(mbp_partner_guard)"; [ "$r" = "FEL(inget svar från servern)" ] || break; sleep 20; done; echo "$r"; }
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "nipt_home=$(http $NIPT/)"; echo "kassa=$(http $NIPT/kassa/)"; echo "tack=$(http $NIPT/tack/)"
  echo "nokassa=$(http $NIPT/no/kassa/)"; echo "nyhem=$(http $NEWURL/)"; echo "partner_guard=$(guard)"
}
pages_ok() { local s c bp=0; for s in $SLUGS; do c="$(http "$NEWURL/$s/")"; [ "$c" = "200" ] || { bad "$NEWURL/$s/ svarar $c"; bp=1; }; done; return $bp; }

echo "== Förkontroller"
for x in "$LT/functions.php" "$LT/style.css" "$LN/niptonline-checkout.php"; do [ -f "$x" ] || fail_pre "saknas lokalt: $x"; done
PHPB="$(command -v php || echo /opt/homebrew/bin/php)"
lintfail=0; for f in $(find "$LT" "$LN" -name '*.php' -not -path '*/_backups/*' -not -name '._*'); do "$PHPB" -l "$f" >/dev/null 2>&1 || { bad "php -l: $f"; lintfail=1; }; done
[ "$lintfail" = 0 ] && ok "php -l klart för tema och plugin" || pre_ok=0
JUNK="$(find -L "$LT" "$LN" \( -name '._*' -o -name '.DS_Store' \) -not -path '*/_backups/*' | head -3)"; [ -z "$JUNK" ] && ok "inga skräpfiler" || fail_pre "skräpfiler: $JUNK"
nk "test -f $ND/.mbp-no-install && test -d $TH && test -d $PL" && ok "no-ny finns (markör, tema, plugin)" || fail_pre "no-ny saknas eller är ofullständig – kör först deploy-no-install.sh"
echo "== Skillnader mellan servern och grenen (bara läsning)"
NK="ssh -i $NKEY -o BatchMode=yes"
EXT="--exclude=/assets/images --exclude=/assets/fonts --exclude=/assets/kit-frames --exclude=/assets/hero-video.mp4 --exclude=._* --exclude=.DS_Store"
D1="$(rsync -rnci $EXT -e "$NK" "$LT/" "$NH:/var/www/niptonline.se/$TH/" 2>/dev/null | grep -E '^<f|^\*deleting' | sed 's/^/        tema: /')"
D2="$(rsync -rnci --exclude=_backups --exclude=._* --exclude=.DS_Store -e "$NK" "$LN/" "$NH:/var/www/niptonline.se/$PL/" 2>/dev/null | grep -E '^<f|^\*deleting' | sed 's/^/        plugin: /')"
echo "${D1}${D2:+
$D2}" | grep . | head -40; [ -z "$D1$D2" ] && echo "        (inga skillnader)"
echo "== Utgångsläge"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
for k in home=200 portal=200 packages_code=200 partner_guard=ok nipt_home=200 kassa=200 tack=200 nokassa=200 nyhem=200; do echo "$BEFORE" | grep -qx "$k" || fail_pre "utgångsläget saknar $k"; done
pages_ok && ok "alla 21 undersidor på $NEWDIR svarar 200 i dag" || fail_pre "undersidor svarar inte 200 före"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart (läsläge, inget ändrat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/no-theme-$TS"
rollback() {
  local b="$1"
  echo "== ÅTERSTÄLLER från $b"
  nk "test -d $b/theme.bak && test -d $b/plugin.bak && rsync -a --delete $b/theme.bak/ $TH/ && rsync -a --delete $b/plugin.bak/ $PL/" && echo "  återställt tema och plugin" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $b"
  echo "  efter: $NEWURL/=$(http $NEWURL/) nipt_home=$(http $NIPT/)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK på niptonline)"
nk "mkdir -p $BK && cp -a $TH $BK/theme.bak && cp -a $PL $BK/plugin.bak && find $BK -type f | wc -l" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }

echo "== Bygger paketet"
WORK="$(mktemp -d "${TMPDIR:-/tmp}/no-theme.XXXXXX")"
mkdir -p "$WORK/wp-content/themes" "$WORK/wp-content/plugins"
cp -RL "$LT" "$WORK/wp-content/themes/niptonline"
rsync -a --exclude='_backups' --exclude='._*' --exclude='.DS_Store' "$LN/" "$WORK/wp-content/plugins/niptonline-checkout/"
find "$WORK" \( -name '._*' -o -name '.DS_Store' \) -delete
COPYFILE_DISABLE=1 tar czf "$WORK/bundle.tgz" -C "$WORK" wp-content
nup "$WORK/bundle.tgz" "$BK/bundle.tgz" || { rm -rf "$WORK"; die "uppladdning av paketet"; }
[ "$(nk "md5sum $BK/bundle.tgz | cut -c1-32")" = "$(md5s < "$WORK/bundle.tgz")" ] && ok "paketet oskadat på servern (md5)" || { rm -rf "$WORK"; die "paketet skadades vid uppladdning"; }
rm -rf "$WORK"
nk "mkdir $BK/new && tar xzf $BK/bundle.tgz -C $BK/new 2>/dev/null; test -f $BK/new/wp-content/themes/niptonline/functions.php && test -f $BK/new/wp-content/plugins/niptonline-checkout/niptonline-checkout.php" || die "paketet gick inte att packa upp"
nk "find $BK/new -name '*.php' -exec php -l {} \; 2>&1 | grep -v '^No syntax errors' | head -3" | grep -q . && die "php -l misslyckades på servern"
ok "php -l klart på servern"
echo "== Byter tema och plugin"
nk "rsync -a --delete $BK/new/wp-content/themes/niptonline/ $TH/ && rsync -a --delete $BK/new/wp-content/plugins/niptonline-checkout/ $PL/" || die "filbytet"
nk "cd $ND && wp rewrite flush >/dev/null 2>&1" || true
sleep 2

echo "== Efterkontroller"
A=""; for i in 1 2 3; do A="$(snap)"; [ "$A" = "$BEFORE" ] && break; sleep 6; done
[ "$A" = "$BEFORE" ] && ok "svenska sajterna, portalen, kassa, tack, partner-API och nya sajten svarar som före" || { echo "$A" | sed 's/^/  efter: /'; die "svaren skiljer från utgångsläget"; }
pages_ok && ok "alla 21 undersidor svarar 200" || die "undersida svarar inte 200"
H="$(curl -s -m 25 "$NEWURL/")"
if [ "$NEWDIR" = "no" ]; then echo "$H" | grep -qiE '<meta name=.robots. content=.[^>]*noindex' && die "sajten är noindex efter lanseringen" || ok "sajten är indexerbar"; else echo "$H" | grep -qi noindex && ok "noindex kvar" || die "noindex saknas"; fi
echo "$H" | grep -q NOK && ok "NOK visas" || die "NOK visas inte"
echo "$H" | grep -qiE "niptonline\.no" && die "texten niptonline.no finns kvar på startsidan" || ok "ingen 'niptonline.no' i startsidans text"
echo "$H" | grep -qE "[0-9] ?(SEK|kr)\b" && die "SEK-pris på startsidan" || ok "inga SEK-priser"
WANT_BP=0; [ "$NEWDIR" = "no" ] && WANT_BP=1
[ "$(nk "cd $ND && wp --skip-plugins --skip-themes option get blog_public")" = "$WANT_BP" ] && ok "blog_public=$WANT_BP" || die "blog_public ändrad"
junk="$(nk "find $TH $PL -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK (niptonline)"
echo "Återställ med: tools/deploy-no-theme.sh rollback $BK"

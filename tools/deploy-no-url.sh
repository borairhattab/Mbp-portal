#!/bin/bash
# Driftsättning: norska URL-namn. Elva sidor får norska namn (t.ex. kopvillkor -> kjopsvilkar), se docs/no-url-namn.md.
# Ett enda steg så att tema, sidnamn i databasen och pluginfilerna byts samtidigt:
#   1. tema + plugin i byggsajten (public_html/no-ny), som deploy-no-theme.sh
#   2. sidornas post_name i no-ny-databasen (bara de elva sidorna; gamla namn sparas i backupen för återställning)
#   3. tre pluginfiler i det vanliga pluginet på niptonline.se (templates/kassa-no.php, includes/market.php,
#      includes/nearest-clinics.php). Svenska beteendet ska vara oförändrat (kontrolleras nedan).
# Rör inte patientdata, partner-API:t eller svenska sajtens sidor.
#
#   tools/deploy-no-url.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh. Kör alltid check först.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
NKEY="$HOME/.ssh/niptonline_portal"; NH="niptonline.se@ssh.simply.com"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
NEWDIR="no-ny"; ND="public_html/$NEWDIR"; TH="$ND/wp-content/themes/niptonline"; PL="$ND/wp-content/plugins/niptonline-checkout"
NPLUG="public_html/wp-content/plugins/niptonline-checkout"
LT="wordpress-theme/niptonline-no"; LN="wordpress-plugin/niptonline-checkout"
SITE="https://minablodprover.se"; NIPT="https://niptonline.se"; API="$SITE/wp-json/mbp/v1"; NEWURL="$NIPT/$NEWDIR"
# gammalt:nytt
PAIRS="sa-gar-det-till:slik-fungerer-det har-finns-vi:her-finner-du-oss kopvillkor:kjopsvilkar integritetspolicy:personvern vanliga-fragor:vanlige-sporsmal nipt-tillforlitlighet:nipt-treffsikkerhet nipt-begransningar:nipt-begrensninger nipt-barnets-kon:nipt-barnets-kjonn nipt-tvillingar:nipt-tvillinger jamfor-provpaket:sammenlign-pakker patientportalen:pasientportalen"
KEEP="nipt-pris kassa tack kontakt cookie-policy om-oss om-nipt privat-nipt nipt-process avslojande"
OLD_SLUGS="$KEEP $(for p in $PAIRS; do echo -n "${p%%:*} "; done)"
NEW_SLUGS="$KEEP $(for p in $PAIRS; do echo -n "${p##*:} "; done)"
SEFILES="templates/kassa-no.php includes/market.php includes/nearest-clinics.php"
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
pages_ok() { local s c bp=0; for s in $1; do c="$(http "$NEWURL/$s/")"; [ "$c" = "200" ] || { bad "$NEWURL/$s/ svarar $c"; bp=1; }; done; return $bp; }
WPCLI='$_SERVER["HTTP_HOST"]="niptonline.se"; $_SERVER["REQUEST_URI"]="/"; define("DISABLE_WP_CRON",true); require "wp-load.php"; if(!function_exists("w3tc_flush_url")) exit(3);'
flush() { nk "cd public_html && php -r '$WPCLI w3tc_flush_url(home_url(\"/kassa/\")); w3tc_flush_url(home_url(\"/tack/\")); w3tc_flush_url(home_url(\"/no/kassa/\")); w3tc_flush_url(home_url(\"/no/tack/\"));'" >/dev/null 2>&1; }
# Kassa- och tack-sidan utan W3TC-tidsstämpel och utan versionsnumret på CSS/JS. Tomt svar = misslyckad läsning.
page_html() { local h; h="$(curl -s -m 25 "$1")"; [ -n "$h" ] && echo "$h" | grep -q "niptco" && echo "$h" | grep -v 'Served from:' | sed -E 's/ver=[0-9.]+//g' | md5s; }
kassa_sum() { echo "kassa=$(page_html "$NIPT/kassa/") tack=$(page_html "$NIPT/tack/")"; }
fresh_kassa() { local v i; flush; for i in 1 2 3; do v="$(kassa_sum)"; case "$v" in *"kassa= "*|*"tack="|*"tack= "*) sleep 4;; *) echo "$v"; return;; esac; done; echo "$v"; }

echo "== Förkontroller"
for x in "$LT/functions.php" "$LT/style.css" "$LN/niptonline-checkout.php" $(for x in $SEFILES; do echo "$LN/$x"; done); do [ -f "$x" ] || fail_pre "saknas lokalt: $x"; done
for p in $PAIRS; do [ -f "$LT/page-${p##*:}.php" ] && [ ! -f "$LT/page-${p%%:*}.php" ] && continue; fail_pre "mallfilerna stämmer inte för ${p}"; done
PHPB="$(command -v php || echo /opt/homebrew/bin/php)"
lintfail=0; for f in $(find "$LT" "$LN" -name '*.php' -not -path '*/_backups/*' -not -name '._*'); do "$PHPB" -l "$f" >/dev/null 2>&1 || { bad "php -l: $f"; lintfail=1; }; done
[ "$lintfail" = 0 ] && ok "php -l klart för tema och plugin" || pre_ok=0
JUNK="$(find -L "$LT" "$LN" \( -name '._*' -o -name '.DS_Store' \) -not -path '*/_backups/*' | head -3)"; [ -z "$JUNK" ] && ok "inga skräpfiler" || fail_pre "skräpfiler: $JUNK"
# Inga gamla namn kvar i kod som levereras (style.css-kommentarer och pluginets kortlänkskommentar undantagna)
LEFT="$(grep -rIn -E "(^|[^a-z-])(sa-gar-det-till|har-finns-vi|kopvillkor|integritetspolicy|vanliga-fragor|nipt-tillforlitlighet|nipt-begransningar|nipt-barnets-kon|nipt-tvillingar|jamfor-provpaket|patientportalen)([^a-z-]|$)" "$LT" --include=*.php --include=*.js | head -3)"
[ -z "$LEFT" ] && ok "inga gamla sidnamn kvar i temat" || fail_pre "gamla sidnamn kvar i temat: $LEFT"
nk "test -f $ND/.mbp-no-install && test -d $TH && test -d $PL && test -d $NPLUG" && ok "no-ny och pluginet på niptonline.se finns" || fail_pre "no-ny eller pluginet saknas"
echo "== Databasen i no-ny (bara läsning)"
for p in $PAIRS; do
  o="${p%%:*}"; n="${p##*:}"
  ido="$(nk "cd $ND && wp --skip-plugins --skip-themes post list --post_type=page --name=$o --field=ID 2>/dev/null" | head -1)"
  idn="$(nk "cd $ND && wp --skip-plugins --skip-themes post list --post_type=page --name=$n --field=ID 2>/dev/null" | head -1)"
  [ -n "$ido" ] && [ -z "$idn" ] && ok "sidan $o (id $ido) finns, $n är ledigt" || fail_pre "sida $o/$n: gammal='$ido' ny='$idn'"
done
echo "== Skillnader mellan servern och grenen (bara läsning)"
NK="ssh -i $NKEY -o BatchMode=yes"
EXT="--exclude=/assets/images --exclude=/assets/fonts --exclude=/assets/kit-frames --exclude=/assets/hero-video.mp4 --exclude=._* --exclude=.DS_Store"
D1="$(rsync -rnci $EXT -e "$NK" "$LT/" "$NH:/var/www/niptonline.se/$TH/" 2>/dev/null | grep -E '^<f|^\*deleting' | sed 's/^/        tema: /')"
D2="$(rsync -rnci --exclude=_backups --exclude=._* --exclude=.DS_Store -e "$NK" "$LN/" "$NH:/var/www/niptonline.se/$PL/" 2>/dev/null | grep -E '^<f|^\*deleting' | sed 's/^/        plugin no-ny: /')"
echo "${D1}${D2:+
$D2}" | grep . | head -60; [ -z "$D1$D2" ] && echo "        (inga skillnader)"
LASTLIVE="$(git tag --list 'live-*' --sort=-creatordate | head -1)"
DIFFP="$(git diff --name-only "$LASTLIVE" HEAD -- wordpress-plugin | sort | tr '\n' ' ')"
WANTP="$(for x in $SEFILES; do echo "$LN/$x"; done | sort | tr '\n' ' ')"
[ "$DIFFP" = "$WANTP" ] && ok "bara de tre avsedda pluginfilerna är ändrade mot senaste live" || fail_pre "andra pluginfiler än de avsedda är ändrade: $DIFFP"
echo "== Utgångsläge"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
for k in home=200 portal=200 packages_code=200 partner_guard=ok nipt_home=200 kassa=200 tack=200 nokassa=200 nyhem=200; do echo "$BEFORE" | grep -qx "$k" || fail_pre "utgångsläget saknar $k"; done
pages_ok "$OLD_SLUGS" && ok "alla 21 undersidor på $NEWDIR svarar 200 med de gamla namnen i dag" || fail_pre "undersidor svarar inte 200 före"
KB="$(fresh_kassa)"; KB2="$(fresh_kassa)"
[ -n "$KB" ] && [ "$KB" = "$KB2" ] && ok "svenska kassan/tack är stabila: $KB" || fail_pre "kassa/tack går inte att läsa stabilt: '$KB' / '$KB2'"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart (läsläge, inget ändrat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/no-url-$TS"
rollback() {
  local b="$1"
  echo "== ÅTERSTÄLLER från $b"
  nk "test -d $b/theme.bak && test -d $b/plugin.bak && rsync -a --delete $b/theme.bak/ $TH/ && rsync -a --delete $b/plugin.bak/ $PL/" && echo "  återställt tema och plugin i no-ny" || echo "  ÅTERSTÄLLNINGEN AV no-ny MISSLYCKADES – backup: $b"
  # sidnamn tillbaka (id gammalt nytt)
  nk "H=\$PWD; test -f $b/slugs.txt && { cd $ND && while read id o n; do wp --skip-plugins --skip-themes post update \$id --post_name=\$o >/dev/null 2>&1 && echo \"  sidnamn tillbaka: \$n -> \$o\"; done < \$H/$b/slugs.txt; wp --skip-plugins --skip-themes rewrite flush >/dev/null 2>&1; }; true"
  nk "test -d $b/seplugin.bak && cp -p $b/seplugin.bak/templates/kassa-no.php $NPLUG/templates/kassa-no.php && cp -p $b/seplugin.bak/includes/market.php $b/seplugin.bak/includes/nearest-clinics.php $NPLUG/includes/" && echo "  återställt pluginfilerna på niptonline.se" || echo "  ÅTERSTÄLLNINGEN AV pluginfilerna MISSLYCKADES – backup: $b"
  flush
  echo "  efter: $NEWURL/=$(http $NEWURL/) nipt_home=$(http $NIPT/) kassa=$(http $NIPT/kassa/) nokassa=$(http $NIPT/no/kassa/)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK på niptonline)"
nk "mkdir -p $BK/seplugin.bak/templates $BK/seplugin.bak/includes && cp -a $TH $BK/theme.bak && cp -a $PL $BK/plugin.bak && cp -p $NPLUG/templates/kassa-no.php $BK/seplugin.bak/templates/ && cp -p $NPLUG/includes/market.php $NPLUG/includes/nearest-clinics.php $BK/seplugin.bak/includes/ && find $BK -type f | wc -l" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
: > /tmp/.no-url-slugs.$$
for p in $PAIRS; do
  o="${p%%:*}"; n="${p##*:}"
  id="$(nk "cd $ND && wp --skip-plugins --skip-themes post list --post_type=page --name=$o --field=ID 2>/dev/null" | head -1)"
  echo "$id $o $n" >> /tmp/.no-url-slugs.$$
done
[ "$(wc -l < /tmp/.no-url-slugs.$$ | tr -d ' ')" = "11" ] && ! grep -q "^ " /tmp/.no-url-slugs.$$ || { rm -f /tmp/.no-url-slugs.$$; echo "Kunde inte läsa alla elva sid-id – avbryter"; exit 1; }
nup /tmp/.no-url-slugs.$$ "$BK/slugs.txt" && rm -f /tmp/.no-url-slugs.$$ || { echo "kunde inte spara sid-id i backupen – avbryter"; exit 1; }
ok "backup klar, sid-id sparade i $BK/slugs.txt"
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }

echo "== Bygger paketet"
WORK="$(mktemp -d "${TMPDIR:-/tmp}/no-url.XXXXXX")"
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

echo "== Byter tema och plugin i no-ny samt sidnamnen (en följd)"
nk "rsync -a --delete $BK/new/wp-content/themes/niptonline/ $TH/ && rsync -a --delete $BK/new/wp-content/plugins/niptonline-checkout/ $PL/" || die "filbytet i no-ny"
nk "H=\$PWD; cd $ND && while read id o n; do wp --skip-plugins --skip-themes post update \$id --post_name=\$n >/dev/null 2>&1 || exit 1; done < \$H/$BK/slugs.txt" || die "sidnamnen kunde inte ändras"
nk "cd $ND && wp --skip-plugins --skip-themes rewrite flush >/dev/null 2>&1; wp --skip-plugins --skip-themes option delete cmplz_transients >/dev/null 2>&1; true"
ok "elva sidnamn bytta, permalänkar och Complianz-cachen rensade"
echo "== Pluginfilerna på niptonline.se"
for x in $SEFILES; do
  nup "$LN/$x" "$NPLUG/$x.ny" || die "uppladdning av $x"
  nk "php -l $NPLUG/$x.ny >/dev/null" || die "php -l $x"
  [ "$(nk "md5sum $NPLUG/$x.ny | cut -c1-32")" = "$(md5s < $LN/$x)" ] && ok "uppladdad: $x (md5 stämmer)" || die "$x skadad vid uppladdning"
done
for x in $SEFILES; do nk "chmod 644 $NPLUG/$x.ny && mv $NPLUG/$x.ny $NPLUG/$x" || die "filbytet av $x"; done
ok "tre pluginfiler bytta"
flush; sleep 3

echo "== Efterkontroller"
A=""; for i in 1 2 3; do A="$(snap)"; [ "$A" = "$BEFORE" ] && break; sleep 6; done
[ "$A" = "$BEFORE" ] && ok "svenska sajterna, portalen, kassa, tack, partner-API och nya sajten svarar som före" || { echo "$A" | sed 's/^/  efter: /'; die "svaren skiljer från utgångsläget"; }
KA=""; for i in 1 2 3; do KA="$(fresh_kassa)"; [ "$KA" = "$KB" ] && break; sleep 5; done
[ "$KA" = "$KB" ] && ok "svenska kassan och tack-sidan är identiska (HTML, bortsett från versionsnumret)" || die "kassa/tack ändrades: före $KB, efter '$KA'"
pages_ok "$NEW_SLUGS" && ok "alla 21 undersidor svarar 200 med de nya namnen" || die "undersida svarar inte 200"
for p in $PAIRS; do o="${p%%:*}"; c="$(http "$NEWURL/$o/")"; [ "$c" = "404" ] || [ "$c" = "301" ] || { bad "gamla /$o/ svarar $c (väntade 404 eller 301)"; die "gammalt namn lever kvar"; }; done
ok "de elva gamla namnen svarar inte längre som egna sidor"
H="$(curl -s -m 25 "$NEWURL/")"
echo "$H" | grep -qiE "$NEWDIR/(sa-gar-det-till|har-finns-vi|kopvillkor|integritetspolicy|vanliga-fragor|nipt-tillforlitlighet|nipt-begransningar|nipt-barnets-kon|nipt-tvillingar|jamfor-provpaket|patientportalen)/" && die "startsidan länkar fortfarande till gamla namn" || ok "startsidan länkar bara till nya namn"
for s in $NEW_SLUGS; do
  PH="$(curl -s -m 25 "$NEWURL/$s/")"
  echo "$PH" | grep -qiE "href=\"[^\"]*/(sa-gar-det-till|har-finns-vi|kopvillkor|integritetspolicy|vanliga-fragor|nipt-tillforlitlighet|nipt-begransningar|nipt-barnets-kon|nipt-tvillingar|jamfor-provpaket|patientportalen)/" && { bad "/$s/ länkar till gammalt namn"; die "gammal länk på /$s/"; }
done
ok "inga länkar till gamla namn på någon av de 21 sidorna"
echo "$H" | grep -qi noindex && ok "noindex kvar" || die "noindex saknas"
echo "$H" | grep -q NOK && ok "NOK visas" || die "NOK visas inte"
echo "$H" | grep -qiE "niptonline\.no" && die "texten niptonline.no finns kvar på startsidan" || ok "ingen 'niptonline.no' i startsidans text"
echo "$H" | grep -qE "[0-9] ?(SEK|kr)\b" && die "SEK-pris på startsidan" || ok "inga SEK-priser"
[ "$(nk "cd $ND && wp --skip-plugins --skip-themes option get blog_public")" = "0" ] && ok "blog_public=0" || die "blog_public ändrad"
NOK="$(curl -s -m 25 "$NIPT/no/kassa/")"; echo "$NOK" | grep -q "NOK" && echo "$NOK" | grep -q "noindex" && ok "/no/kassa/ visar NOK och noindex" || die "/no/kassa/ ser fel ut"
KN="$(curl -s -m 25 "$NEWURL/kassa/")"; echo "$KN" | grep -q 'href="/kjopsvilkar/"' && echo "$KN" | grep -q 'href="/personvern/"' && ok "norska kassan länkar till /kjopsvilkar/ och /personvern/" || die "norska kassan har inte nya vilkårslänkar"
junk="$(nk "find $TH $PL $NPLUG -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK (niptonline)"
echo "Återställ med: tools/deploy-no-url.sh rollback $BK"

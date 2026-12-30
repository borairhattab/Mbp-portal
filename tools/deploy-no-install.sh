#!/bin/bash
# Driftsättning: skapar den avskalade norska sajten som en EGEN WordPress-installation i mappen public_html/no-ny på niptonline.se
# (byggs här, flyttas till /no/ vid lanseringen). Eget tabellprefix no_, noindex, 22 sidor, ingen Complianz aktiverad än.
# Lägger dessutom in "bokningshjälp förbockad" i den dolda norska kassan på den svenska sajten (templates/kassa-no.php).
#
#   tools/deploy-no-install.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh. Läser och skapar bara det som beskrivs i docs/niptonline-no-installation.md.
# Admin-lösenordet slumpas på servern, visas aldrig och sparas inte: ägaren sätter eget lösenord efteråt (se slutet av utskriften).
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
NKEY="$HOME/.ssh/niptonline_portal"; NH="niptonline.se@ssh.simply.com"
NPLUG="public_html/wp-content/plugins/niptonline-checkout"; LN="wordpress-plugin/niptonline-checkout"; LT="wordpress-theme/niptonline-no"
NEWDIR="no-ny"; ND="public_html/$NEWDIR"; PREFIX="no_"
SITE="https://minablodprover.se"; NIPT="https://niptonline.se"; API="$SITE/wp-json/mbp/v1"; NEWURL="$NIPT/$NEWDIR"
SEC="templates/kassa-no.php"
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
page_html() { local h; h="$(curl -s -m 25 "$1")"; [ -n "$h" ] && echo "$h" | grep -q "niptco" && echo "$h" | grep -v 'Served from:' | sed -E 's/ver=[0-9.]+//g' | md5s; }
kassa_sum() { echo "kassa=$(page_html "$NIPT/kassa/") tack=$(page_html "$NIPT/tack/")"; }
# Statusläge för allt som INTE ska ändras av den här driftsättningen
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "nipt_home=$(http $NIPT/)"; echo "nipt_pris=$(http $NIPT/nipt-pris/)"
  echo "kassa=$(http $NIPT/kassa/)"; echo "tack=$(http $NIPT/tack/)"; echo "nokassa=$(http $NIPT/no/kassa/)"; echo "notack=$(http $NIPT/no/tack/)"
  echo "partner_guard=$(guard)"
}
WPCLI='$_SERVER["HTTP_HOST"]="niptonline.se"; $_SERVER["REQUEST_URI"]="/"; define("DISABLE_WP_CRON",true); require "wp-load.php"; if(!function_exists("w3tc_flush_url")) exit(3);'
flush() { nk "cd public_html && php -r '$WPCLI w3tc_flush_url(home_url(\"/kassa/\")); w3tc_flush_url(home_url(\"/tack/\")); w3tc_flush_url(home_url(\"/no/kassa/\")); w3tc_flush_url(home_url(\"/no/tack/\"));'" >/dev/null 2>&1; }
fresh_kassa() { local v i; flush; for i in 1 2 3; do v="$(kassa_sum)"; case "$v" in *"kassa= "*|*"tack="|*"tack= "*) sleep 4;; *) echo "$v"; return;; esac; done; echo "$v"; }

echo "== Förkontroller (lokalt)"
for x in "$LT/functions.php" "$LT/style.css" "$LT/front-page.php" "$LN/niptonline-checkout.php" "$LN/$SEC" tools/no-install/seed-pages.php tools/no-install/remote-install.sh tools/no-install/remote-rollback.sh; do
  [ -f "$x" ] || fail_pre "saknas lokalt: $x"
done
PHPB="$(command -v php || echo /opt/homebrew/bin/php)"
lintfail=0; for f in $(find "$LT" "$LN" tools/no-install -name '*.php' -not -path '*/_backups/*' -not -name '._*'); do "$PHPB" -l "$f" >/dev/null 2>&1 || { bad "php -l: $f"; lintfail=1; }; done
[ "$lintfail" = 0 ] && ok "php -l klart för tema, plugin och seed-skript" || pre_ok=0
bash -n tools/no-install/remote-install.sh && bash -n tools/no-install/remote-rollback.sh && ok "serverskripten har giltig syntax" || fail_pre "syntaxfel i serverskripten"
LASTLIVE="$(git tag --list 'live-*' --sort=-creatordate | head -1)"
DIFF="$(git diff --name-only "$LASTLIVE" HEAD -- wordpress-plugin | sort | tr '\n' ' ')"
[ "$DIFF" = "$LN/$SEC " ] && ok "pluginet skiljer sig mot live bara i $SEC" || fail_pre "pluginet skiljer sig i andra filer än avsett: $DIFF"
grep -q 'id="niptco-bh-check" name="booking_help" value="1" checked' "$LN/$SEC" && ok "kassa-no.php har bokningshjälp förbockad" || fail_pre "kassa-no.php saknar förbockad bokningshjälp"
grep -q "NIPTONLINE_LITE" "$LT/functions.php" && ok "temat har lite-läget" || fail_pre "temat saknar lite-läget"
BAD_S="$(find -L "$LT" -name '._*' -o -name '.DS_Store' | head -3)"; [ -z "$BAD_S" ] && ok "inga ._-filer i temat" || fail_pre "skräpfiler i temat: $BAD_S"

echo "== Förkontroller (servern, bara läsning)"
if nk "test ! -e $ND" ; then ok "$NEWDIR finns inte än"; else fail_pre "$ND finns redan på servern"; fi
NT="$(nk "wp --path=public_html --skip-plugins --skip-themes db query \"SHOW TABLES LIKE 'no\\\\_%'\" --skip-column-names 2>/dev/null | grep -c '^no_'" || true)"
[ "${NT:-x}" = "0" ] && ok "inga tabeller med prefixet $PREFIX" || fail_pre "tabeller med prefixet $PREFIX finns redan (eller kunde inte läsas): '${NT:-}'"
CFG="$(nk "grep -cE \"^[[:space:]]*define\\([[:space:]]*'(DB_NAME|DB_USER|DB_PASSWORD|DB_HOST|DB_CHARSET|DB_COLLATE|NIPTCO_STRIPE_PK|NIPTCO_PROVIO_API_KEY)'\" public_html/wp-config.php")"
[ "$CFG" = "8" ] && ok "wp-config.php har de 8 raderna som kopieras (värdena visas inte)" || fail_pre "väntade 8 konfigurationsrader, hittade '$CFG'"
nk "command -v wp >/dev/null && command -v openssl >/dev/null && command -v tar >/dev/null" && ok "wp-cli, openssl och tar finns" || fail_pre "wp-cli/openssl/tar saknas på servern"
CHK="$(nk "wp --path=public_html --skip-plugins --skip-themes core verify-checksums 2>&1 | tail -2")"
echo "$CHK" | grep -qi "success" && ok "WordPress-kärnan på servern är oförändrad (verify-checksums)" || { echo "$CHK" | sed 's/^/        /'; fail_pre "kärnfilerna på servern kunde inte verifieras – de kopieras till den nya sajten"; }
FREE="$(nk "df -Pk public_html | awk 'NR==2{print int(\$4/1024)}'")"; [ "${FREE:-0}" -gt 2000 ] && ok "diskutrymme: ${FREE} MB ledigt" || fail_pre "för lite diskutrymme: '$FREE' MB"
[ "$(nk "ls public_html/wp-content/plugins | grep -c complianz-gdpr")" = "1" ] && ok "Complianz finns på servern (kopieras, aktiveras inte)" || echo "  obs   Complianz hittades inte på servern, installeras då i admin"
OPTS="$(nk "wp --path=public_html --skip-plugins --skip-themes option list --search='niptonline_provio_data*' --field=option_name 2>/dev/null | sort | tr '\n' ' '")"
echo "$OPTS" | grep -q "niptonline_provio_data " && ok "kliniklistan (Provio-synk) finns i den svenska installationen" || echo "  obs   ingen Provio-kliniklista att kopiera (temats reservlista gäller): '$OPTS'"
NOHTTP="$(http $NIPT/$NEWDIR/)"; [ "$NOHTTP" = "404" ] && ok "$NIPT/$NEWDIR/ är 404 i dag" || fail_pre "$NIPT/$NEWDIR/ svarar $NOHTTP (väntade 404)"

echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
for k in home=200 portal=200 packages_code=200 partner_guard=ok nipt_home=200 nipt_pris=200 kassa=200 tack=200 nokassa=200 notack=200; do echo "$BEFORE" | grep -qx "$k" || fail_pre "utgångsläget saknar $k"; done
[ "$pre_ok" = 1 ] && ok "utgångsläget är friskt"
KB="$(fresh_kassa)"; KB2="$(fresh_kassa)"
[ -n "$KB" ] && [ "$KB" = "$KB2" ] && ok "kassa/tack är stabila (utan versionsnummer)" || fail_pre "kassa/tack går inte att läsa stabilt: '$KB' / '$KB2'"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then
  echo; echo "Allt klart för driftsättning (läsläge, inget skapat på servern)."
  echo "Vid deploy skapas: mappen $ND, tabeller med prefixet $PREFIX i databasen, och $SEC byts på den svenska sajten."
  exit 0
fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/no-install-$TS"
rollback() {
  local b="$1"
  echo "== ÅTERSTÄLLER ($b)"
  if nk "test -f $b/.rb-ready" ; then
    nk "ROOT=public_html NEWDIR=$NEWDIR PREFIX=$PREFIX bash $b/remote-rollback.sh" || echo "  ÅTERSTÄLLNINGEN AV NYA SAJTEN SA FEL – kontrollera $ND och no_-tabellerna för hand"
  fi
  if nk "test -f $b/templates/kassa-no.php"; then
    nk "cp -p $b/templates/kassa-no.php $NPLUG/templates/kassa-no.php" && echo "  återställt: $SEC" || echo "  ÅTERSTÄLLNINGEN AV $SEC MISSLYCKADES – backup: $b"
  fi
  flush
  echo "  efter: nipt_home=$(http $NIPT/) kassa=$(http $NIPT/kassa/) tack=$(http $NIPT/tack/) nokassa=$(http $NIPT/no/kassa/) no-ny=$(http $NIPT/$NEWDIR/)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK på niptonline)"
nk "mkdir -p $BK/templates && cp -p $NPLUG/$SEC $BK/templates/ && find $BK -type f | wc -l" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
nup tools/no-install/remote-rollback.sh "$BK/remote-rollback.sh" && nk "touch $BK/.rb-ready" || { echo "KUNDE INTE LÄGGA ÅTERSTÄLLNINGSSKRIPTET PÅ SERVERN – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }

echo "== Svenska sajten: $SEC (bokningshjälp förbockad)"
nup "$LN/$SEC" "$NPLUG/$SEC.ny" || die "uppladdning av $SEC"
nk "php -l $NPLUG/$SEC.ny >/dev/null" || die "php -l $SEC"
[ "$(nk "md5sum $NPLUG/$SEC.ny | cut -c1-32")" = "$(md5s < $LN/$SEC)" ] && ok "uppladdad (md5 stämmer)" || die "$SEC skadad vid uppladdning"
nk "chmod 644 $NPLUG/$SEC.ny && mv $NPLUG/$SEC.ny $NPLUG/$SEC" || die "filbytet av $SEC"
flush

echo "== Bygger paketet lokalt"
WORK="$(mktemp -d "${TMPDIR:-/tmp}/no-install.XXXXXX")"
mkdir -p "$WORK/wp-content/themes" "$WORK/wp-content/plugins"
cp -RL "$LT" "$WORK/wp-content/themes/niptonline"
rsync -a --exclude='_backups' --exclude='._*' --exclude='.DS_Store' "$LN/" "$WORK/wp-content/plugins/niptonline-checkout/"
find "$WORK" \( -name '._*' -o -name '.DS_Store' \) -delete
COPYFILE_DISABLE=1 tar czf "$WORK/bundle.tgz" -C "$WORK" wp-content && ok "paket: $(du -h "$WORK/bundle.tgz" | cut -f1)" || { rm -rf "$WORK"; die "kunde inte bygga paketet"; }
nup "$WORK/bundle.tgz" "$BK/bundle.tgz" && nup tools/no-install/seed-pages.php "$BK/seed-pages.php" && nup tools/no-install/remote-install.sh "$BK/remote-install.sh" || { rm -rf "$WORK"; die "uppladdning av paketet"; }
[ "$(nk "md5sum $BK/bundle.tgz | cut -c1-32")" = "$(md5s < "$WORK/bundle.tgz")" ] && ok "paketet oskadat på servern (md5)" || { rm -rf "$WORK"; die "paketet skadades vid uppladdning"; }
rm -rf "$WORK"

echo "== Skapar den norska sajten på servern"
nk "cd && ROOT=public_html NEWDIR=$NEWDIR PREFIX=$PREFIX SITEURL=$NEWURL BUNDLE=$BK/bundle.tgz SEED=\$PWD/$BK/seed-pages.php ADMIN_USER=nositeadmin ADMIN_EMAIL=info@niptonline.se bash $BK/remote-install.sh" 2>&1 | sed 's/^/  | /'
RC=${PIPESTATUS[0]}
[ "$RC" = 0 ] || die "installationsskriptet på servern misslyckades (kod $RC)"

echo "== Efterkontroller"
sleep 2
A=""; for i in 1 2 3; do A="$(snap)"; [ "$A" = "$BEFORE" ] && break; sleep 6; done
[ "$A" = "$BEFORE" ] && ok "svenska sajterna, portalen, kassa, tack och partner-API oförändrade (status)" || { echo "$A" | sed 's/^/  efter: /'; die "svaren skiljer från utgångsläget"; }
KA=""; for i in 1 2 3; do KA="$(fresh_kassa)"; [ "$KA" = "$KB" ] && break; sleep 5; done
[ "$KA" = "$KB" ] && ok "svenska kassan och tack-sidan identiska" || die "kassa/tack ändrades: före $KB, efter '$KA'"
NOA="$(curl -s -m 25 "$NIPT/no/kassa/")"
echo "$NOA" | grep -q 'id="niptco-bh-check"[^>]*checked' && ok "/no/kassa/ har bokningshjälp förbockad" || die "/no/kassa/ saknar förbockad bokningshjälp"
echo "$NOA" | grep -q "Prøven må tas i Sverige" && echo "$NOA" | grep -q "niptco-sv-ack" && ok "/no/kassa/ har fortfarande varning och kryssruta" || die "/no/kassa/ tappade varningen"

HOME_H="$(curl -s -m 25 "$NEWURL/")"
[ "$(http $NEWURL/)" = "200" ] && ok "$NEWURL/ svarar 200" || die "$NEWURL/ svarar inte 200"
echo "$HOME_H" | grep -qi 'noindex' && ok "startsidan är noindex" || die "startsidan saknar noindex"
echo "$HOME_H" | grep -q "NOK" && ok "startsidan visar NOK" || die "startsidan visar inte NOK"
echo "$HOME_H" | grep -qE "[0-9] ?(SEK|kr)\b" && die "startsidan visar svenska priser" || ok "inga SEK-priser på startsidan"
echo "$HOME_H" | grep -qi "bankid" && die "startsidan nämner BankID" || ok "ingen BankID"
badp=0; for s in $SLUGS; do c="$(http "$NEWURL/$s/")"; if [ "$c" = "200" ]; then :; else bad "$NEWURL/$s/ svarar $c"; badp=1; fi; done
[ "$badp" = 0 ] && ok "alla 21 undersidor svarar 200" || die "någon undersida svarar inte 200"
CL="$(curl -s -m 25 "$NEWURL/wp-json/niptco/v1/clinic-list")"
echo "$CL" | head -c 2 | grep -q '[{[]' && ok "kliniklistan (REST) svarar" || die "kliniklistan svarar inte: $(echo "$CL" | head -c 100)"
[ "$(nk "cd $ND && wp --skip-plugins --skip-themes option get blog_public")" = "0" ] && ok "blog_public=0 (sökmotorer stängda ute)" || die "blog_public är inte 0"
[ "$(nk "cd $ND && wp --skip-plugins --skip-themes plugin list --status=active --field=name | sort | tr '\n' ' '")" = "niptonline-checkout " ] && ok "bara niptonline-checkout är aktivt i nya sajten" || bad "oväntade aktiva plugin i nya sajten"
junk="$(nk "find $ND public_html/wp-content/plugins/niptonline-checkout -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
[ "$(nk "cd $ND && wp --skip-plugins --skip-themes user list --field=user_login | tr '\n' ' '")" = "nositeadmin " ] && ok "en adminanvändare: nositeadmin" || bad "oväntade användare"

echo; echo "KLART. Backup/arbetsmapp: $BK (niptonline). Sajten: $NEWURL/ (noindex)."
echo "Återställ med: tools/deploy-no-install.sh rollback $BK"
echo
echo "SÄTT ADMIN-LÖSENORD (gör själv i Terminal, jag ser det inte):"
echo "  ssh -t -i ~/.ssh/niptonline_portal niptonline.se@ssh.simply.com 'cd public_html/$NEWDIR && wp user update nositeadmin --prompt=user_pass'"
echo "Inloggning: $NEWURL/wp-login.php (användare nositeadmin)"

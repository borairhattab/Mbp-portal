#!/bin/bash
# Driftsättning: annonsattributionen (första/sista annonsklicket på ordern) tas bort. Den var aldrig påslagen
# (ATTR_ENABLED = false) och inga ordrar hade några _mbp_attr_*-data (kontrollerat 2026-12-30). Ägarens OK: 2026-12-30.
#   minablodprover.se: plugin mbp-portal-api (niptonline-attribution.php -> niptonline-gclid.php med bara gclid-delen,
#                      orders.php, niptonline-shop.php, mbp-portal-api.php) + portalens frontend (AttributionCard borta).
#   niptonline.se:     temats site.js och pluginets checkout.js (attributionsblocken borta).
#   niptonline.se/no-ny: samma två filer i den norska byggsajten.
# RÖRS INTE: gclid-hanteringen (sparas på ordern 90 dagar, "Annons"-märkning, Ekonomi), Umami/utm-skriptet, databasen.
#
#   tools/deploy-annonsattribution-bort.sh check            – läser bara
#   tools/deploy-annonsattribution-bort.sh deploy           – backup, uppladdning, kontroller, automatisk återställning vid fel
#   tools/deploy-annonsattribution-bort.sh rollback <tid>   – återställer allt från backuperna med tidsstämpeln <tid>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
NKEY="$HOME/.ssh/niptonline_portal"; NH="niptonline.se@ssh.simply.com"
SITE="https://minablodprover.se"; NIPT="https://niptonline.se"; API="$SITE/wp-json/mbp/v1"; NEWURL="$NIPT/no-ny"
PLUG="public_html/wp-content/plugins/mbp-portal-api"; LP="wordpress-plugin/mbp-portal-api"; PORTAL="public_html/portal"
NW="public_html/wp-content"; NNW="public_html/no-ny/wp-content"
LSE_JS="wordpress-theme/niptonline/assets/js/site.js"; LNO_JS="wordpress-theme/niptonline-no/assets/js/site.js"
LCO_JS="wordpress-plugin/niptonline-checkout/assets/checkout.js"
# Filer i mbp-portal-api (relativt pluginet). Den nya filen läggs till, den gamla tas bort.
PFILES="mbp-portal-api.php includes/rest/orders.php includes/rest/niptonline-shop.php"
NEWF="includes/niptonline-gclid.php"; OLDF="includes/niptonline-attribution.php"
# Filer på niptonline-servern (sökväg på servern | lokal fil)
NFILES="$NW/themes/niptonline/assets/js/site.js|$LSE_JS
$NW/plugins/niptonline-checkout/assets/checkout.js|$LCO_JS
$NNW/themes/niptonline/assets/js/site.js|$LNO_JS
$NNW/plugins/niptonline-checkout/assets/checkout.js|$LCO_JS"
mk()  { ssh -n -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
up()  { scp -q -i "$MKEY" -o BatchMode=yes "$1" "$MH:$2" </dev/null; }
nk()  { ssh -n -i "$NKEY" -o BatchMode=yes -o ConnectTimeout=30 "$NH" "$@"; }
nup() { scp -q -i "$NKEY" -o BatchMode=yes "$1" "$NH:$2" </dev/null; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }
guard() { local r i; for i in 1 2 3 4; do r="$(mbp_partner_guard)"; [ "$r" = "FEL(inget svar från servern)" ] || break; sleep 20; done; echo "$r"; }

echo "== Förkontroller"
PHPB="$(command -v php || echo /opt/homebrew/bin/php)"
for f in $PFILES $NEWF; do [ -f "$LP/$f" ] && "$PHPB" -l "$LP/$f" >/dev/null 2>&1 && ok "finns och lintar: $f" || fail_pre "saknas eller php -l fel: $f"; done
[ ! -f "$LP/$OLDF" ] && ok "gamla attributionsfilen är borttagen lokalt" || fail_pre "gamla filen finns kvar lokalt"
for f in "$LSE_JS" "$LNO_JS" "$LCO_JS"; do
  node --check "$f" 2>/dev/null && ok "node --check: $f" || fail_pre "JS-fel: $f"
  # Den norska byggsajten har ingen gclid-lagring längre (egen ändring 2026-12-30); där räcker det att attributionen är borta.
  if [ "$f" = "$LNO_JS" ]; then NEED=""; else NEED="niptco_gclid"; fi
  ! grep -q "ATTR_ENABLED\|attrTouch\|attr_first" "$f" && { [ -z "$NEED" ] || grep -q "$NEED" "$f"; } && ok "$f: attribution borta${NEED:+, gclid kvar}" || fail_pre "$f: fel innehåll"
done
JS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.js' portal-frontend/dist/index.html | head -1)"
CSS="$(grep -o 'assets/index-[A-Za-z0-9_-]*\.css' portal-frontend/dist/index.html | head -1)"
[ -n "$JS" ] && [ -f "portal-frontend/dist/$JS" ] && ok "bundle $JS finns" || fail_pre "dist saknar bundle"
[ -n "$CSS" ] && [ -f "portal-frontend/dist/$CSS" ] && ok "css $CSS finns" || fail_pre "dist saknar css"
! grep -q "Annonsattribution" "portal-frontend/dist/$JS" 2>/dev/null && ok "bundlen saknar attributionskortet" || fail_pre "bundlen har kvar attributionskortet"
grep -q "https://minablodprover.se" "portal-frontend/dist/$JS" 2>/dev/null && ok "API-adressen är inbyggd" || fail_pre "API-adressen saknas i bundlen"
[ -z "$(git status --porcelain portal-frontend/src portal-frontend/dist wordpress-plugin wordpress-theme)" ] && ok "arbetsytan är committad" || fail_pre "ocommittade ändringar"
tools/run-php-tests.sh >/dev/null 2>&1 && ok "PHP-testerna är gröna" || fail_pre "PHP-testerna är inte gröna (kör tools/run-php-tests.sh)"
[ "$(mk "ls $PLUG/$OLDF 2>/dev/null | wc -l" | tr -d ' ')" = "1" ] && ok "gamla attributionsfilen finns på live (ska tas bort)" || fail_pre "gamla filen finns inte på live"
[ "$(mk "ls $PORTAL/$JS 2>/dev/null | wc -l" | tr -d ' ')" = "0" ] && ok "bundlen ligger inte redan på live" || fail_pre "bundlen finns redan på live"
while IFS='|' read -r rpath lpath; do
  [ "$(nk "ls $rpath 2>/dev/null | wc -l" | tr -d ' ')" = "1" ] && ok "finns på niptonline: $rpath" || fail_pre "saknas på niptonline: $rpath"
done <<< "$NFILES"

snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "orders=$(http $API/orders)"; echo "finance=$(http $API/finance/summary)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "packages=$(curl -s -m 20 $API/niptonline/packages | md5s)"
  echo "partner_guard=$(guard)"; echo "nipt_home=$(http $NIPT/)"; echo "kassa=$(http $NIPT/kassa/)"; echo "tack=$(http $NIPT/tack/)"
  echo "nyhem=$(http $NEWURL/)"
}
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
for k in home=200 portal=200 packages_code=200 partner_guard=ok nipt_home=200 kassa=200 tack=200 nyhem=200 orders=401 finance=401; do echo "$BEFORE" | grep -qx "$k" || fail_pre "utgångsläget saknar $k"; done
[ "$pre_ok" -eq 1 ] && ok "utgångsläget är friskt"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har ändrats."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget ändrat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BKM="mbp-backups/annonsattribution-bort-$TS"; BKN="mbp-backups/annonsattribution-bort-$TS"
rollback() {
  local t="$1" b="mbp-backups/annonsattribution-bort-$1" i=0 rpath lpath
  echo "== ÅTERSTÄLLER (backuper $b på båda servrarna)"
  mk "cd $b && cp -p mbp-portal-api.php $PLUG/mbp-portal-api.php && cp -p orders.php $PLUG/includes/rest/orders.php && cp -p niptonline-shop.php $PLUG/includes/rest/niptonline-shop.php && cp -p niptonline-attribution.php $PLUG/$OLDF && cp -p portal-index.html $PORTAL/index.html" \
    && echo "  återställt: mbp-portal-api och portalens index.html" || echo "  ÅTERSTÄLLNINGEN PÅ minablodprover.se MISSLYCKADES – backup: $b"
  while IFS='|' read -r rpath lpath; do
    i=$((i+1))
    nk "cp -p $b/njs$i $rpath" && echo "  återställt: $rpath" || echo "  ÅTERSTÄLLNINGEN AV $rpath MISSLYCKADES – backup: $b/njs$i"
  done <<< "$NFILES"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) nipt=$(http $NIPT/) kassa=$(http $NIPT/kassa/) partner=$(mbp_partner_guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange tidsstämpel}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BKM på båda servrarna)"
mk "mkdir -p $BKM && cp -p $PLUG/mbp-portal-api.php $BKM/mbp-portal-api.php && cp -p $PLUG/includes/rest/orders.php $BKM/orders.php && cp -p $PLUG/includes/rest/niptonline-shop.php $BKM/niptonline-shop.php && cp -p $PLUG/$OLDF $BKM/niptonline-attribution.php && cp -p $PORTAL/index.html $BKM/portal-index.html && ls $BKM" || { echo "BACKUP PÅ minablodprover.se MISSLYCKADES – avbryter"; exit 1; }
i=0; nk "mkdir -p $BKN" || { echo "BACKUP-MAPPEN PÅ niptonline MISSLYCKADES – avbryter"; exit 1; }
while IFS='|' read -r rpath lpath; do i=$((i+1)); nk "cp -p $rpath $BKN/njs$i" || { echo "BACKUP AV $rpath MISSLYCKADES – avbryter"; exit 1; }; done <<< "$NFILES"
ok "backuper klara"
die() { bad "$*"; rollback "$TS"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== Plugin på minablodprover.se (stegas på servern, byts i ett svep, php -l före)"
mk "mkdir -p $BKM/new/includes/rest" || die "kunde inte skapa stegmappen"
up "$LP/mbp-portal-api.php" "$BKM/new/mbp-portal-api.php" || die "uppladdning mbp-portal-api.php"
up "$LP/includes/rest/orders.php" "$BKM/new/includes/rest/orders.php" || die "uppladdning orders.php"
up "$LP/includes/rest/niptonline-shop.php" "$BKM/new/includes/rest/niptonline-shop.php" || die "uppladdning niptonline-shop.php"
up "$LP/$NEWF" "$BKM/new/niptonline-gclid.php" || die "uppladdning niptonline-gclid.php"
for f in mbp-portal-api.php includes/rest/orders.php includes/rest/niptonline-shop.php niptonline-gclid.php; do mk "php -l $BKM/new/$f" >/dev/null || die "php -l $f"; done
ok "uppladdat och lintat på servern"
mk "cp -p $BKM/new/niptonline-gclid.php $PLUG/$NEWF && cp -p $BKM/new/includes/rest/orders.php $PLUG/includes/rest/orders.php && cp -p $BKM/new/includes/rest/niptonline-shop.php $PLUG/includes/rest/niptonline-shop.php && cp -p $BKM/new/mbp-portal-api.php $PLUG/mbp-portal-api.php" || die "filbytet"
sleep 2; check_same "efter pluginbytet"; ok "sajt, portal, kassa och partner-API oförändrade"
mk "rm -f $PLUG/$OLDF" || die "kunde inte ta bort gamla filen"
[ "$(mk "ls $PLUG/$OLDF 2>/dev/null | wc -l" | tr -d ' ')" = "0" ] && ok "niptonline-attribution.php är borta" || die "gamla filen ligger kvar"
[ "$(mk "grep -rl 'mbp_portal_attr_' $PLUG --include=*.php --exclude-dir=_backups 2>/dev/null | wc -l" | tr -d ' ')" = "0" ] && ok "inga kvarvarande anrop till attributionsfunktionerna" || die "attributionsfunktioner anropas fortfarande"
E="$(mk "cd public_html && wp eval 'echo (function_exists(\"mbp_portal_gclid_gallring\") && function_exists(\"mbp_portal_gclid_from_ads\") && !function_exists(\"mbp_portal_attr_save_from_request\")) ? \"JA\" : \"NEJ\";' 2>/dev/null | grep -o 'JA\|NEJ' | head -1")"
[ "$E" = "JA" ] && ok "gclid-funktionerna laddas, attributionsfunktionerna finns inte" || die "WordPress laddar inte rätt funktioner ($E)"
[ "$(mk "cd public_html && wp cron event list --fields=hook 2>/dev/null | grep -c mbp_attr_gallring_daily" | tr -d ' ')" != "0" ] && ok "gclid-gallringens cron är kvar" || die "cron mbp_attr_gallring_daily saknas"

echo "== Portalens frontend (assets additivt, index.html sist)"
for f in portal-frontend/dist/assets/*; do
  b="$(basename "$f")"
  if [ "$(mk "ls $PORTAL/assets/$b 2>/dev/null | wc -l" | tr -d ' ')" = "0" ]; then up "$f" "$PORTAL/assets/$b" || die "uppladdning $b"; echo "  uppladdad: assets/$b"; fi
done
for f in portal-frontend/dist/assets/*; do c="$(http $SITE/portal/assets/$(basename "$f"))"; [ "$c" = "200" ] || die "assets/$(basename "$f") svarar $c"; done; ok "alla assets i bygget svarar 200"
up "portal-frontend/dist/index.html" "$PORTAL/index.html" || die "uppladdning index.html"
curl -s -m 20 "$SITE/portal/" | grep -q "$JS" && ok "portalen pekar på den nya bundlen" || die "portalen pekar inte på $JS"

echo "== niptonline.se och no-ny: temats site.js och pluginets checkout.js"
while IFS='|' read -r rpath lpath; do
  nup "$lpath" "$rpath" || die "uppladdning $rpath"
  [ "$(nk "md5sum $rpath | cut -c1-32")" = "$(md5s < "$lpath")" ] && ok "uppladdad (md5 stämmer): $rpath" || die "md5 skiljer: $rpath"
done <<< "$NFILES"
sleep 3
for u in "$NIPT/wp-content/themes/niptonline/assets/js/site.js" "$NIPT/wp-content/plugins/niptonline-checkout/assets/checkout.js" "$NEWURL/wp-content/themes/niptonline/assets/js/site.js"; do
  t="$(curl -s -m 25 "$u")"
  NEED="niptco_gclid"; case "$u" in "$NEWURL"*) NEED="";; esac
  { [ -z "$NEED" ] || echo "$t" | grep -q "$NEED"; } && [ -n "$t" ] && ! echo "$t" | grep -q "ATTR_ENABLED\|attr_first\|attrTouch" && ok "live: $(echo "$u" | sed 's#https://niptonline.se##') – attribution borta" || die "fel innehåll via HTTP: $u"
done

echo "== Slutkontroll"
sleep 5; check_same "slutkontroll"; ok "alla svar oförändrade jämfört med före"
junk="$(mk "find $PLUG $PORTAL -newer $BKM/mbp-portal-api.php -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup-tidsstämpel: $TS   (återställ med: tools/deploy-annonsattribution-bort.sh rollback $TS)"
echo "Kör nu: tools/live-sync.sh check"

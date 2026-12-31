#!/bin/bash
# Datarättning i Complianz på SVENSKA niptonline.se (tabellerna clk0b4b042a7b_cmplz_*), bara databasen, inga filer:
#   - cookies som inte kommer från vår sajt markeras som borttagna (deleted=1, så de inte läggs tillbaka):
#     _ga, _ga_HM9RDGY9R1 (ingen Google Analytics finns), WP_PREFERENCES_USER_1 och wp-settings-time-1 (inloggad personal),
#     ilbSettingsMode (pluginet IP Location Block, bara admin), umami.disabled (Umamis egen avstängningsflagga)
#   - niptco_gclid (finns på riktigt: sparas i webbläsarens localStorage i 90 dagar, bara om marknadsföring godkänts) får ändamål,
#     funktion och en egen tjänst "NIPT Online" i stället för gruppen "Övrigt"
#   - niptco_pkg (localStorage, valt paket i kassan; finns i header.php) läggs till som funktionell under samma tjänst
#   - automatisk cookieskanning stängs av (disable_automatic_cookiescan=1)
#   - nya/ändrade rader får sync=0 så att synk mot cookiedatabase.org inte skriver över dem
#   -> platshållarna "Syfte under utredning" och "Delning av data väntar på utredning" och gruppen "Övrigt" försvinner från /cookie-policy/
#
#   tools/deploy-se-cmplz-data.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh (inga filer ändras, så live == grenen gäller före och efter).
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
P="clk0b4b042a7b_"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
NKEY="$HOME/.ssh/niptonline_portal"; NH="niptonline.se@ssh.simply.com"
NIPT="https://niptonline.se"; SITE="https://minablodprover.se"; API="$SITE/wp-json/mbp/v1"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
nk()  { ssh -i "$NKEY" -o BatchMode=yes -o ConnectTimeout=30 "$NH" "$@"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }
guard() { local r i; for i in 1 2 3 4; do r="$(mbp_partner_guard)"; [ "$r" = "FEL(inget svar från servern)" ] || break; sleep 20; done; echo "$r"; }
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "nipt_home=$(http $NIPT/)"
  echo "kassa=$(http $NIPT/kassa/)"; echo "tack=$(http $NIPT/tack/)"; echo "nokassa=$(http $NIPT/no/kassa/)"
  echo "policy=$(http $NIPT/integritetspolicy/)"; echo "cookie=$(http $NIPT/cookie-policy/)"; echo "partner_guard=$(guard)"
}
q()   { echo "$1" | nk "cd public_html && wp db query --skip-column-names"; }
cookie_text() { curl -s -m 25 -H "Cache-Control: no-cache" "$NIPT/cookie-policy/?cb=$(date +%s)$RANDOM"; }
WPCLI='$_SERVER["HTTP_HOST"]="niptonline.se"; $_SERVER["REQUEST_URI"]="/"; define("DISABLE_WP_CRON",true); require "wp-load.php"; if(!function_exists("w3tc_flush_url")) exit(3);'
flush() { nk "cd public_html && php -r '$WPCLI w3tc_flush_url(home_url(\"/cookie-policy/\"));'" >/dev/null 2>&1; }
rollback() {
  local b="$1"
  case "$b" in /*) ;; *) b="$(nk "cd $b && pwd")" ;; esac
  echo "== ÅTERSTÄLLER från $b"
  nk "cd public_html && wp db import $b/cmplz-tabeller.sql && wp option update cmplz_options --format=json < $b/cmplz_options.json >/dev/null; wp option delete cmplz_transients" >/dev/null 2>&1 \
    && { flush; echo "  återställt: Complianz-tabeller och inställningar"; } || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $b"
}
[ "$MODE" = "rollback" ] && { rollback "${2:?ange backupmapp}"; exit 0; }

echo "== Förkontroller"
NSV="$(q "SELECT COUNT(*) FROM ${P}cmplz_services WHERE name='NIPT Online'")"
[ "$NSV" = "0" ] && ok "tjänsten NIPT Online finns inte ännu" || fail_pre "tjänsten NIPT Online finns redan ($NSV rader)"
DEL="$(q "SELECT COUNT(*) FROM ${P}cmplz_cookies WHERE name IN ('_ga','_ga_HM9RDGY9R1','WP_PREFERENCES_USER_1','wp-settings-time-1','ilbSettingsMode','umami.disabled') AND deleted=0")"
[ "$DEL" = "12" ] && ok "de 6 cookienamnen ligger som 12 aktiva rader (sv och en)" || fail_pre "förväntade 12 aktiva rader att ta bort, fann $DEL"
G="$(q "SELECT COUNT(*) FROM ${P}cmplz_cookies WHERE name='niptco_gclid' AND serviceID=0 AND deleted=0")"
[ "$G" = "2" ] && ok "niptco_gclid ligger utan tjänst på 2 rader" || fail_pre "niptco_gclid: förväntade 2 rader utan tjänst, fann $G"
K="$(q "SELECT COUNT(*) FROM ${P}cmplz_cookies WHERE name='niptco_pkg'")"
[ "$K" = "0" ] && ok "niptco_pkg finns inte ännu" || fail_pre "niptco_pkg finns redan ($K rader)"
T="$(cookie_text)"
echo "$T" | grep -q "väntar på utredning" && ok "cookie-sidan visar platshållaren för delning i dag" || fail_pre "platshållaren för delning syns inte (redan åtgärdad?)"
echo "$T" | grep -q "Syfte under utredning" && ok "cookie-sidan visar platshållaren för syfte i dag" || fail_pre "platshållaren för syfte syns inte"
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
for k in home=200 portal=200 packages_code=200 nipt_home=200 kassa=200 tack=200 nokassa=200 policy=200 cookie=200 partner_guard=ok; do
  echo "$BEFORE" | grep -q "^$k\$" || fail_pre "utgångsläget är inte friskt: $k saknas"
done
nk "cd public_html && php -r '$WPCLI'" >/dev/null 2>&1 && ok "sidans cache kan rensas" || fail_pre "kan inte rensa W3 Total Cache"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har ändrats."; exit 1; fi
[ "$MODE" = "check" ] && { echo; echo "Allt klart för driftsättning (läsläge, inget ändrat)."; exit 0; }
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/se-cmplz-data-$TS"
die() { bad "$*"; rollback "$BK"; exit 1; }
echo "== Backup ($BK på niptonline, i hemkatalogen, aldrig under public_html)"
nk "mkdir -p $BK && cd public_html && wp db export ~/$BK/cmplz-tabeller.sql --tables=${P}cmplz_cookies,${P}cmplz_services,${P}cmplz_cookiebanners >/dev/null 2>&1 && wp option get cmplz_options --format=json > ~/$BK/cmplz_options.json && chmod 700 ~/$BK" && ok "backup klar" || { bad "backup misslyckades"; exit 1; }
BK="$(nk "cd $BK && pwd")"

echo "== Ändrar Complianz-data"
NOW="$(date +%s)"
nk "cd public_html && wp db query" <<SQL || die "SQL misslyckades"
INSERT INTO ${P}cmplz_services (name,slug,serviceType,category,thirdParty,sharesData,secondParty,privacyStatementURL,language,isTranslationFrom,sync,lastUpdatedDate)
  VALUES ('NIPT Online','nipt-online','remember the selected package and the ad click ID','',0,0,0,'','en',0,0,$NOW);
SET @en = LAST_INSERT_ID();
INSERT INTO ${P}cmplz_services (name,slug,serviceType,category,thirdParty,sharesData,secondParty,privacyStatementURL,language,isTranslationFrom,sync,lastUpdatedDate)
  VALUES ('NIPT Online','nipt-online','att komma ihåg valt paket och annonsklicks-ID','',0,0,0,'','sv',@en,0,$NOW);
SET @sv = LAST_INSERT_ID();
UPDATE ${P}cmplz_cookies SET serviceID=@en, purpose='Marketing', retention='90 days', cookieFunction='store the Google Ads click ID (gclid) on your device, only if you have accepted marketing', sync=0, lastUpdatedDate=$NOW WHERE name='niptco_gclid' AND language='en' AND serviceID=0;
UPDATE ${P}cmplz_cookies SET serviceID=@sv, purpose='Marknadsföring', retention='90 dagar', cookieFunction='spara Googles annonsklicks-ID (gclid) på din enhet, bara om du har godkänt marknadsföring', sync=0, lastUpdatedDate=$NOW WHERE name='niptco_gclid' AND language='sv' AND serviceID=0;
INSERT INTO ${P}cmplz_cookies (name,slug,sync,ignored,retention,type,serviceID,cookieFunction,collectedPersonalData,purpose,language,isTranslationFrom,isOwnDomainCookie,domain,deleted,isMembersOnly,showOnPolicy,lastUpdatedDate,lastAddDate,firstAddDate)
  VALUES ('niptco_pkg','',0,0,'until the order is completed','localstorage',@en,'remember the selected package in the checkout','','Functional','en',0,0,'self',0,0,1,$NOW,$NOW,$NOW);
SET @ck = LAST_INSERT_ID();
INSERT INTO ${P}cmplz_cookies (name,slug,sync,ignored,retention,type,serviceID,cookieFunction,collectedPersonalData,purpose,language,isTranslationFrom,isOwnDomainCookie,domain,deleted,isMembersOnly,showOnPolicy,lastUpdatedDate,lastAddDate,firstAddDate)
  VALUES ('niptco_pkg','',0,0,'tills beställningen är genomförd','localstorage',@sv,'komma ihåg valt paket i kassan','','Funktionell','sv',@ck,0,'self',0,0,1,$NOW,$NOW,$NOW);
UPDATE ${P}cmplz_cookies SET deleted=1, sync=0 WHERE name IN ('_ga','_ga_HM9RDGY9R1','WP_PREFERENCES_USER_1','wp-settings-time-1','ilbSettingsMode','umami.disabled');
SQL
ok "tjänst skapad, niptco_gclid och niptco_pkg beskrivna, sex cookies borttagna"
nk "cd public_html && wp option delete cmplz_transients >/dev/null 2>&1; wp eval '\$o=get_option(\"cmplz_options\"); if(empty(\$o[\"disable_automatic_cookiescan\"])){\$o[\"disable_automatic_cookiescan\"]=1; update_option(\"cmplz_options\",\$o); echo \"satte\";} else echo \"redan-av\";'" | sed 's/^/  automatisk cookieskanning: /'
flush; sleep 3

echo; echo "== Efterkontroller"
T=""; for i in 1 2 3 4 5 6; do
  T="$(cookie_text)"
  echo "$T" | grep -q "väntar på utredning" || break
  echo "  (försök $i: platshållaren syns ännu, väntar 10 s)"; sleep 10
done
if echo "$T" | grep -q "väntar på utredning"; then
  echo "  --- diagnostik (utan att ändra något) ---"
  echo "  rader i databasen nu:"
  q "SELECT CONCAT(ID,' ',name,' ',language,' tjänst=',serviceID,' deleted=',deleted,' syfte=',purpose) FROM ${P}cmplz_cookies WHERE name IN ('_ga','_ga_HM9RDGY9R1','niptco_gclid','niptco_pkg','umami.disabled','ilbSettingsMode','WP_PREFERENCES_USER_1') ORDER BY name,language" | sed 's/^/    /'
  echo "  tjänster: $(q "SELECT COUNT(*) FROM ${P}cmplz_services WHERE name='NIPT Online'")  skanning: $(nk "cd public_html && wp eval 'echo (int)get_option(\"cmplz_options\")[\"disable_automatic_cookiescan\"];'")"
  echo "  text kring platshållaren:"; echo "$T" | sed 's/<[^>]*>/ /g' | tr -s ' \n' ' ' | grep -o ".\{160\}väntar på utredning.\{40\}" | head -3 | sed 's/^/    /'
fi
for s in "väntar på utredning" "Syfte under utredning" "_ga_HM9RDGY9R1" "ilbSettingsMode" "WP_PREFERENCES_USER_1" "umami.disabled" "wp-settings-time-1"; do
  echo "$T" | grep -q "$s" && die "'$s' syns fortfarande"
done
ok "platshållarna och de sex cookienamnen är borta från sidan"
for s in "niptco_gclid" "niptco_pkg" "NIPT Online" "Google Maps API" "__stripe_mid" "wp-settings-"; do
  echo "$T" | grep -q "$s" && ok "'$s' finns kvar på sidan" || die "'$s' saknas på sidan"
done
echo "$T" | grep -q ">Övrigt<" && bad "gruppen Övrigt syns fortfarande (ej kritiskt)" || ok "gruppen Övrigt är borta"
AFTER="$(snap)"; echo "$AFTER" | sed 's/^/  /'
for k in home=200 portal=200 packages_code=200 nipt_home=200 kassa=200 tack=200 nokassa=200 policy=200 cookie=200 partner_guard=ok; do
  echo "$AFTER" | grep -q "^$k\$" || die "efter: $k saknas"
done
ok "allt svarar som före"
echo; echo "KLART. Backup: $BK (niptonline)"
echo "Återställ med: tools/deploy-se-cmplz-data.sh rollback $BK"

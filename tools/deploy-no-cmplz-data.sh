#!/bin/bash
# Datarättning i Complianz på den norska byggsajten (niptonline.se/no-ny/), bara databasen, inga filer:
#   - cookien wp-settings-time-1 (WordPress inloggningscookie som skanningen råkade lägga till, tomt ändamål) markeras som borttagen
#     (deleted=1, samma sätt som övriga bortvalda cookies, så att den inte läggs tillbaka)
#   - niptco_pkg (vår egen kassacookie) får en egen tjänst "NIPT Online" i stället för gruppen "Diverse"
#     -> försvinner "Deling av data venter på revidering" och "Formål venter på kontroll" på cookie-sidan
#   - kontrollerar att automatisk cookieskanning är avstängd (disable_automatic_cookiescan=1) och sätter den om den inte är det
#   - de nya raderna får sync=0 så att synk mot cookiedatabase.org inte skriver över dem
#
#   tools/deploy-no-cmplz-data.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh (inga filer ändras, så live == grenen gäller före och efter).
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
NKEY="$HOME/.ssh/niptonline_portal"; NH="niptonline.se@ssh.simply.com"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
NIPT="https://niptonline.se"; NO="$NIPT/no-ny"; SITE="https://minablodprover.se"; API="$SITE/wp-json/mbp/v1"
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
  echo "nyhem=$(http $NO/)"; echo "cookie=$(http $NO/cookie-policy/)"; echo "partner_guard=$(guard)"
}
sql() { nk "cd public_html/no-ny && wp db query" ; }
q()   { echo "$1" | nk "cd public_html/no-ny && wp db query --skip-column-names"; }
cookie_text() { curl -s -m 25 "$NO/cookie-policy/"; }

rollback() {
  local b="$1"
  case "$b" in /*) ;; *) b="$(nk "cd $b && pwd")" ;; esac
  echo "== ÅTERSTÄLLER från $b"
  nk "cd public_html/no-ny && wp db import $b/cmplz-tabeller.sql && wp option update cmplz_options --format=json < $b/cmplz_options.json >/dev/null; wp option delete cmplz_transients" >/dev/null 2>&1 \
    && echo "  återställt: Complianz-tabeller och inställningar" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $b"
}
[ "$MODE" = "rollback" ] && { rollback "${2:?ange backupmapp}"; exit 0; }

echo "== Förkontroller"
NSV="$(q "SELECT COUNT(*) FROM no_cmplz_services WHERE name='NIPT Online'")"
[ "$NSV" = "0" ] && ok "tjänsten NIPT Online finns inte ännu" || fail_pre "tjänsten NIPT Online finns redan ($NSV rader)"
W="$(q "SELECT COUNT(*) FROM no_cmplz_cookies WHERE name='wp-settings-time-1' AND deleted=0")"
[ "$W" = "2" ] && ok "wp-settings-time-1 ligger som 2 aktiva rader (en och nb)" || fail_pre "wp-settings-time-1: förväntade 2 aktiva rader, fann $W"
P="$(q "SELECT COUNT(*) FROM no_cmplz_cookies WHERE name='niptco_pkg' AND serviceID=0 AND deleted=0")"
[ "$P" = "2" ] && ok "niptco_pkg ligger utan tjänst på 2 rader" || fail_pre "niptco_pkg: förväntade 2 rader utan tjänst, fann $P"
T="$(cookie_text)"
echo "$T" | grep -q "venter på revidering" && ok "cookie-sidan visar platshållaren för delning i dag" || fail_pre "platshållaren för delning syns inte (redan åtgärdad?)"
echo "$T" | grep -q "venter på kontroll" && ok "cookie-sidan visar platshållaren för formål i dag" || fail_pre "platshållaren för formål syns inte (redan åtgärdad?)"
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
for k in home=200 portal=200 packages_code=200 nipt_home=200 kassa=200 tack=200 nokassa=200 nyhem=200 cookie=200 partner_guard=ok; do
  echo "$BEFORE" | grep -q "^$k\$" || fail_pre "utgångsläget är inte friskt: $k saknas"
done
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har ändrats."; exit 1; fi
[ "$MODE" = "check" ] && { echo; echo "Allt klart för driftsättning (läsläge, inget ändrat)."; exit 0; }

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/no-cmplz-data-$TS"
die() { bad "$*"; rollback "$BK"; exit 1; }

echo "== Backup ($BK på niptonline)"
# Backupen läggs i hemkatalogen (~/mbp-backups), ALDRIG under public_html: den innehåller Complianz-inställningar med en klienthemlighet.
nk "mkdir -p $BK && cd public_html/no-ny && wp db export ~/$BK/cmplz-tabeller.sql --tables=no_cmplz_cookies,no_cmplz_services,no_cmplz_cookiebanners >/dev/null 2>&1 && wp option get cmplz_options --format=json > ~/$BK/cmplz_options.json && chmod 700 ~/$BK" && ok "backup klar" || { bad "backup misslyckades"; exit 1; }
BK="$(nk "cd $BK && pwd")"

echo "== Ändrar Complianz-data"
NOW="$(date +%s)"
nk "cd public_html/no-ny && wp db query" <<SQL || die "SQL misslyckades"
INSERT INTO no_cmplz_services (name,slug,serviceType,category,thirdParty,sharesData,secondParty,privacyStatementURL,language,isTranslationFrom,sync,lastUpdatedDate)
  VALUES ('NIPT Online','nipt-online','remember the selected package at checkout','',0,0,0,'','en',0,0,$NOW);
SET @en = LAST_INSERT_ID();
INSERT INTO no_cmplz_services (name,slug,serviceType,category,thirdParty,sharesData,secondParty,privacyStatementURL,language,isTranslationFrom,sync,lastUpdatedDate)
  VALUES ('NIPT Online','nipt-online','å huske valgt pakke i kassen','',0,0,0,'','nb',@en,0,$NOW);
SET @nb = LAST_INSERT_ID();
UPDATE no_cmplz_cookies SET serviceID=@en, sync=0 WHERE name='niptco_pkg' AND language='en' AND serviceID=0;
UPDATE no_cmplz_cookies SET serviceID=@nb, sync=0 WHERE name='niptco_pkg' AND language='nb' AND serviceID=0;
UPDATE no_cmplz_cookies SET deleted=1, sync=0 WHERE name='wp-settings-time-1';
SQL
ok "tjänst skapad, niptco_pkg kopplad, wp-settings-time-1 borttagen"
nk "cd public_html/no-ny && wp option delete cmplz_transients >/dev/null 2>&1; wp eval '\$o=get_option(\"cmplz_options\"); if(empty(\$o[\"disable_automatic_cookiescan\"])){\$o[\"disable_automatic_cookiescan\"]=1; update_option(\"cmplz_options\",\$o); echo \"satte\";} else echo \"redan-av\";'" | sed 's/^/  automatisk cookieskanning: /'
nk "cd public_html && php -r '\$_SERVER[\"HTTP_HOST\"]=\"niptonline.se\"; \$_SERVER[\"REQUEST_URI\"]=\"/\"; define(\"DISABLE_WP_CRON\",true); require \"wp-load.php\"; if(function_exists(\"w3tc_flush_url\")) w3tc_flush_url(home_url(\"/no-ny/cookie-policy/\"));'" >/dev/null 2>&1
sleep 3

echo "== Efterkontroller"
T="$(cookie_text)"
echo "$T" | grep -q "venter på revidering" && die "platshållaren för delning syns fortfarande"
ok "platshållaren för delning är borta"
echo "$T" | grep -q "venter på kontroll" && die "platshållaren för formål syns fortfarande"
ok "platshållaren för formål är borta"
echo "$T" | grep -q "wp-settings-time-1" && die "wp-settings-time-1 syns fortfarande"
ok "wp-settings-time-1 syns inte"
echo "$T" | grep -q "niptco_pkg" && ok "niptco_pkg finns kvar på sidan" || die "niptco_pkg försvann från sidan"
echo "$T" | grep -q "NIPT Online" && ok "tjänsten NIPT Online syns" || die "tjänsten NIPT Online syns inte"
echo "$T" | grep -q "Diverse" && bad "Diverse syns fortfarande (ej kritiskt)" || ok "gruppen Diverse är borta"
for u in "$NO/" "$NO/kassa/" "$NO/personvern/"; do [ "$(http "$u")" = "200" ] && ok "200: $u" || die "svarar inte 200: $u"; done
AFTER="$(snap)"; echo "$AFTER" | sed 's/^/  /'
for k in home=200 portal=200 packages_code=200 nipt_home=200 kassa=200 tack=200 nokassa=200 nyhem=200 cookie=200 partner_guard=ok; do
  echo "$AFTER" | grep -q "^$k\$" || die "efter: $k saknas"
done
ok "allt svarar som före"
echo; echo "KLART. Backup: $BK (niptonline)"
echo "Återställ med: tools/deploy-no-cmplz-data.sh rollback $BK"

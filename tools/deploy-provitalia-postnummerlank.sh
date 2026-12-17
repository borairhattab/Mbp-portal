#!/bin/bash
# Driftsättning: minablodprover.se/provitalia/#postnummer=41103 söker direkt på postnumret (länk från Mitt Provitalia).
#   Postnumret ligger efter # och skickas därför aldrig till vår server. Sidan fyller i fältet, rullar till kortet och anropar clinics-near
#   precis som när patienten skriver själv. Bara fem siffror godtas; allt annat ser ut som i dag.
#   En fil: public_html/provitalia/index.html (bara JavaScript). Inget i WordPress, databasen eller portalen ändras.
#
#   tools/deploy-provitalia-postnummerlank.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
MODE="${1:-check}"
SSH_KEY="$HOME/.ssh/mbp_portal"; HOST="minablodprover.se@ssh.simply.com"
SITE="https://minablodprover.se"; API="$SITE/wp-json/mbp/v1"
SRC_DIR="wordpress-root/minablodprover/provitalia"; DEST="public_html/provitalia"
mk()  { ssh -i "$SSH_KEY" -o BatchMode=yes -o ConnectTimeout=20 "$HOST" "$@"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
[ -f "$SRC_DIR/index.html" ] && ok "filen finns lokalt" || fail_pre "saknar $SRC_DIR/index.html"
grep -q 'name="robots" content="noindex' "$SRC_DIR/index.html" && ok "noindex finns" || fail_pre "noindex saknas"
grep -q 'data-services-exclude="Näsprov"' "$SRC_DIR/index.html" && ok "kartfiltret Näsprov finns" || fail_pre "kartfiltret Näsprov saknas"
grep -q 'data-collection="galenius"' "$SRC_DIR/index.html" && ok "Provio-samlingen galenius" || fail_pre "fel Provio-samling"
! grep -qi 'googletagmanager\|gtag(\|fbq(\|facebook\|clarity' "$SRC_DIR/index.html" && ok "ingen spårningskod i filen" || fail_pre "spårningskod hittad i filen"
grep -q 'postnummer=(' "$SRC_DIR/index.html" && ok "postnummerlänken finns i filen" || fail_pre "postnummerlänken saknas i filen"
grep -q 'class="x" role="img"' "$SRC_DIR/index.html" && ok "krysset mellan loggorna finns kvar" || fail_pre "krysset saknas i filen"
grep -q 'id="near-more"' "$SRC_DIR/index.html" && grep -q 'Visa på kartan' "$SRC_DIR/index.html" && ok "Visa fler och Visa på kartan finns i filen" || fail_pre "Visa fler / Visa på kartan saknas i filen"
grep -q 'id="near-form"' "$SRC_DIR/index.html" && ok "kortet Hitta din närmsta provtagare finns kvar" || fail_pre "kortet saknas i filen"
grep -q 'niptonline.se/wp-json/niptco/v1/clinics-near' "$SRC_DIR/index.html" && ok "sidan anropar clinics-near" || fail_pre "anropet till clinics-near saknas"
[ "$(http $SITE/provitalia/)" = "200" ] && ok "live-sidan svarar 200 före" || fail_pre "live-sidan svarar inte 200"
cors="$(curl -s -m 20 -X POST https://niptonline.se/wp-json/niptco/v1/clinics-near -H 'Origin: https://minablodprover.se' -H 'Content-Type: application/json' -d '{"postcode":"11122"}' -D - | tr -d '\r')"
echo "$cors" | grep -qi '^access-control-allow-origin: https://minablodprover.se' && echo "$cors" | grep -q '"ok":true' && ok "clinics-near svarar och tillåter minablodprover.se" || fail_pre "clinics-near svarar inte som väntat (CORS eller data)"
snap() { echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "packages_code=$(http $API/niptonline/packages)"; echo "har_finns_vi=$(http $SITE/har-finns-vi/)"; echo "provitalia=$(http $SITE/provitalia/)"; }
BEFORE="$(snap)"; echo "== Utgångsläge"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "har_finns_vi=200" && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
[ "$MODE" = "check" ] && { echo; echo "Allt klart (läsläge, inget uppladdat)."; exit 0; }

rollback() {
  local bk="$1"; echo "== ÅTERSTÄLLER från $bk"
  mk "cp -p $bk/index.html $DEST/index.html" && echo "  återställd" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES"
  echo "  efter: /provitalia/=$(http $SITE/provitalia/)"
}
[ "$MODE" = "rollback" ] && { [ -n "${2:-}" ] || { echo "ange backupmapp"; exit 2; }; rollback "$2"; exit 0; }
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/provitalia-postnummerlank-$TS"
echo "== Backup ($BK)"
mk "mkdir -p $BK && cp -p $DEST/index.html $BK/index.html && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }

echo "== Uppladdning"
scp -q -i "$SSH_KEY" -o BatchMode=yes "$SRC_DIR/index.html" "$HOST:$DEST/index.html" || die "uppladdning av sidan"
mk "chmod 644 $DEST/index.html"
B="$(curl -s -m 30 -L $SITE/provitalia/)"; c="$(http $SITE/provitalia/)"
[ "$c" = "200" ] && ok "/provitalia/ svarar 200" || die "/provitalia/ svarar $c"
echo "$B" | grep -q 'name="robots" content="noindex' && ok "sidan serveras med noindex" || die "sidan är inte vår fil"
echo "$B" | grep -q 'postnummer=(' && ok "sidan har postnummerlänken" || die "postnummerlänken saknas i den serverade sidan"
echo "$B" | grep -q 'class="x" role="img"' && ok "krysset mellan loggorna ligger kvar" || die "krysset saknas i den serverade sidan"
echo "$B" | grep -q 'id="near-more"' && echo "$B" | grep -q 'Visa på kartan' && ok "sidan har Visa fler och Visa på kartan" || die "Visa fler / Visa på kartan saknas i den serverade sidan"
echo "$B" | grep -q 'id="near-form"' && ok "kortet Hitta din närmsta provtagare ligger kvar" || die "kortet saknas i den serverade sidan"
echo "$B" | grep -q 'i samarbete med</span>' && die "den gamla texten mellan loggorna ligger kvar" || ok "ingen gammal text mellan loggorna"
echo "$B" | grep -q 'provitalia-ordmarke.png' && ok "ordmärket ligger kvar" || die "ordmärket saknas"
[ "$(http $SITE/provitalia/provitalia-ordmarke.png)" = "200" ] && ok "ordmärkesbilden svarar 200" || die "ordmärkesbilden svarar inte"
echo "$B" | grep -qi 'googletagmanager\|elementor\|wp-content/themes' && die "sidan innehåller spårning eller tema" || ok "inget tema, ingen Tag Manager"
AFTER="$(snap)"; [ "$AFTER" = "$BEFORE" ] && ok "sajt, portal, Här finns vi och kassa oförändrade" || die "svaren skiljer från utgångsläget"
junk="$(mk "find $DEST -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-provitalia-postnummerlank.sh rollback $BK)"
echo "Läsprov: öppna minablodprover.se/provitalia/#postnummer=41103  -> tre provtagare i Göteborg, Citysjukhuset +7 överst. /provitalia/ och #postnummer=411 ska se ut som förut."

#!/bin/bash
# Driftsättning: kartsidan minablodprover.se/provitalia/ får Provitalias riktiga ordmärke (genomskinlig PNG, bara text) i stället
#   för textlogotypen med krämfärgad ruta bakom. Två filer: public_html/provitalia/index.html och provitalia-ordmarke.png.
#   Inget i WordPress, databasen eller portalen ändras.
#   tools/deploy-provitalia-logga.sh check | deploy | rollback <backupmapp>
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
[ -f "$SRC_DIR/index.html" ] && [ -f "$SRC_DIR/provitalia-ordmarke.png" ] && ok "båda filerna finns lokalt" || fail_pre "saknar filer i $SRC_DIR"
grep -q 'name="robots" content="noindex' "$SRC_DIR/index.html" && ok "noindex finns" || fail_pre "noindex saknas"
grep -q 'data-services-exclude="Näsprov"' "$SRC_DIR/index.html" && ok "kartfiltret Näsprov finns" || fail_pre "kartfiltret Näsprov saknas"
grep -q 'data-collection="galenius"' "$SRC_DIR/index.html" && ok "Provio-samlingen galenius" || fail_pre "fel Provio-samling"
! grep -qi 'googletagmanager\|gtag(\|fbq(\|facebook\|clarity' "$SRC_DIR/index.html" && ok "ingen spårningskod i filen" || fail_pre "spårningskod hittad i filen"
grep -q 'provitalia-ordmarke.png' "$SRC_DIR/index.html" && ok "sidan pekar på ordmärket" || fail_pre "sidan pekar inte på ordmärket"
python3 - "$SRC_DIR/provitalia-ordmarke.png" <<'PY' && ok "PNG-filen är genomskinlig i hörnen (ingen bakgrundsfärg)" || fail_pre "PNG-filen har bakgrund"
import sys
from PIL import Image
im = Image.open(sys.argv[1]).convert('RGBA'); w, h = im.size
sys.exit(0 if all(im.getpixel(p)[3] == 0 for p in [(0, 0), (w - 1, 0), (0, h - 1), (w - 1, h - 1)]) else 1)
PY
[ "$(http $SITE/provitalia/)" = "200" ] && ok "live-sidan svarar 200 före" || fail_pre "live-sidan svarar inte 200"
snap() { echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "packages_code=$(http $API/niptonline/packages)"; echo "har_finns_vi=$(http $SITE/har-finns-vi/)"; echo "provitalia=$(http $SITE/provitalia/)"; }
BEFORE="$(snap)"; echo "== Utgångsläge"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "har_finns_vi=200" && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
[ "$MODE" = "check" ] && { echo; echo "Allt klart (läsläge, inget uppladdat)."; exit 0; }

rollback() {
  local bk="$1"; echo "== ÅTERSTÄLLER från $bk"
  mk "cp -p $bk/index.html $DEST/index.html && rm -f $DEST/provitalia-ordmarke.png" && echo "  återställd" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES"
  echo "  efter: /provitalia/=$(http $SITE/provitalia/) logga=$(http $SITE/provitalia/provitalia-ordmarke.png)"
}
[ "$MODE" = "rollback" ] && { [ -n "${2:-}" ] || { echo "ange backupmapp"; exit 2; }; rollback "$2"; exit 0; }
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/provitalia-logga-$TS"
echo "== Backup ($BK)"
mk "mkdir -p $BK && cp -p $DEST/index.html $BK/index.html && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }

echo "== Uppladdning (bilden först, sidan sist)"
scp -q -i "$SSH_KEY" -o BatchMode=yes "$SRC_DIR/provitalia-ordmarke.png" "$HOST:$DEST/provitalia-ordmarke.png" || die "uppladdning av bilden"
mk "chmod 644 $DEST/provitalia-ordmarke.png"
ct="$(curl -s -o /dev/null -m 20 -w '%{http_code} %{content_type}' $SITE/provitalia/provitalia-ordmarke.png)"
[ "$ct" = "200 image/png" ] && ok "bilden svarar: $ct" || die "bilden svarar: $ct"
scp -q -i "$SSH_KEY" -o BatchMode=yes "$SRC_DIR/index.html" "$HOST:$DEST/index.html" || die "uppladdning av sidan"
mk "chmod 644 $DEST/index.html"
B="$(curl -s -m 30 -L $SITE/provitalia/)"; c="$(http $SITE/provitalia/)"
[ "$c" = "200" ] && ok "/provitalia/ svarar 200" || die "/provitalia/ svarar $c"
echo "$B" | grep -q 'name="robots" content="noindex' && ok "sidan serveras med noindex" || die "sidan är inte vår fil"
echo "$B" | grep -q 'provitalia-ordmarke.png' && ok "sidan visar ordmärket" || die "sidan pekar inte på ordmärket"
echo "$B" | grep -q 'fff9f1' && die "den krämfärgade rutan ligger kvar i sidan" || ok "ingen krämfärgad ruta kvar"
echo "$B" | grep -qi 'googletagmanager\|elementor\|wp-content/themes' && die "sidan innehåller spårning eller tema" || ok "inget tema, ingen Tag Manager"
AFTER="$(snap)"; [ "$AFTER" = "$BEFORE" ] && ok "sajt, portal, Här finns vi och kassa oförändrade" || die "svaren skiljer från utgångsläget"
junk="$(mk "find $DEST -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-provitalia-logga.sh rollback $BK)"
echo "Läsprov: öppna minablodprover.se/provitalia/. Provitalias logga ska vara bara text, utan ruta bakom."

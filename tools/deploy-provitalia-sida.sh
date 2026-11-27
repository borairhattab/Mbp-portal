#!/bin/bash
# Publicerar den fristående sidan minablodprover.se/provitalia/ (en HTML-fil, utan WordPress-tema, utan annonsspårning).
# Filen ligger i wordpress-root/minablodprover/provitalia/index.html. Inget i WordPress eller databasen ändras.
#   tools/deploy-provitalia-sida.sh check | deploy | rollback   (rollback = tar bort sidan igen)
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
MODE="${1:-check}"
SSH_KEY="$HOME/.ssh/mbp_portal"; HOST="minablodprover.se@ssh.simply.com"
SITE="https://minablodprover.se"; API="$SITE/wp-json/mbp/v1"; NIPT="https://niptonline.se"
SRC="wordpress-root/minablodprover/provitalia/index.html"; DEST="public_html/provitalia"
mk()  { ssh -i "$SSH_KEY" -o BatchMode=yes "$HOST" "$@"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
[ -f "$SRC" ] && ok "filen finns lokalt" || fail_pre "saknar $SRC"
grep -q 'name="robots" content="noindex' "$SRC" && ok "noindex finns" || fail_pre "noindex saknas"
grep -q 'data-services-exclude="Näsprov"' "$SRC" && ok "kartfiltret som döljer Göteborgskliniken (Näsprov) finns" || fail_pre "kartfiltret Näsprov saknas"
grep -q 'data-collection="galenius"' "$SRC" && ok "Provio-samlingen galenius" || fail_pre "fel Provio-samling"
! grep -qi 'googletagmanager\|gtag(\|fbq(\|facebook\|clarity' "$SRC" && ok "ingen spårningskod i filen" || fail_pre "spårningskod hittad i filen"
[ "$(mk "ls -d $DEST 2>/dev/null | wc -l" | tr -d ' ')" = "0" ] && ok "live saknar /provitalia/ (inget skrivs över)" || fail_pre "live har redan $DEST"
[ "$(http $SITE/provitalia/)" != "200" ] && ok "adressen svarar inte 200 i dag ($(http $SITE/provitalia/))" || fail_pre "adressen svarar redan 200"
snap() { echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "packages_code=$(http $API/niptonline/packages)"; echo "har_finns_vi=$(http $SITE/har-finns-vi/)"; echo "nipt_home=$(http $NIPT/)"; }
BEFORE="$(snap)"; echo "== Utgångsläge"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "har_finns_vi=200" && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
[ "$MODE" = "check" ] && { echo; echo "Allt klart (läsläge, inget uppladdat)."; exit 0; }

rollback() { echo "== TAR BORT sidan"; mk "rm -f $DEST/index.html && rmdir $DEST" && echo "  borttagen" || echo "  BORTTAGNINGEN MISSLYCKADES"; echo "  efter: /provitalia/=$(http $SITE/provitalia/) home=$(http $SITE/)"; }
[ "$MODE" = "rollback" ] && { rollback; exit 0; }
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }
die() { bad "$*"; rollback; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }

echo "== Uppladdning"
mk "mkdir -m 755 $DEST" || die "kunde inte skapa katalogen"
scp -q -i "$SSH_KEY" -o BatchMode=yes "$SRC" "$HOST:$DEST/index.html" || die "uppladdning"
mk "chmod 644 $DEST/index.html"
B="$(curl -s -m 30 -L $SITE/provitalia/)"; c="$(http $SITE/provitalia/)"
[ "$c" = "200" ] && ok "/provitalia/ svarar 200" || die "/provitalia/ svarar $c"
echo "$B" | grep -q 'name="robots" content="noindex' && ok "sidan serveras med noindex" || die "sidan är inte vår fil (WordPress tog över?)"
echo "$B" | grep -qi 'googletagmanager\|elementor\|wp-content/themes' && die "sidan innehåller spårning eller tema" || ok "inget tema, ingen Tag Manager i svaret"
c2="$(http $SITE/provitalia)"; ok "/provitalia utan snedstreck: $c2"
curl -s -m 30 "$SITE/wp-sitemap.xml" "$SITE/wp-sitemap-posts-page-1.xml" | grep -qi "provitalia" && bad "sidan syns i sajtkartan" || ok "sidan finns inte i sajtkartan"
AFTER="$(snap)"; [ "$AFTER" = "$BEFORE" ] && ok "sajt, portal, Här finns vi, kassa och niptonline oförändrade" || die "svaren skiljer från utgångsläget"
echo; echo "KLART. Ta bort igen med: tools/deploy-provitalia-sida.sh rollback"

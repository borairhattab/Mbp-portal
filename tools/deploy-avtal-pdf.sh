#!/bin/bash
# Driftsättning: signerade avtal får en PDF-kopia som bilaga på mejlet till båda parter (tidigare bara text i mejlet).
#   Plugin mbp-portal-api: NY includes/clinic-agreements-pdf.php (egen PDF-skrivare utan bibliotek), ÄNDRAD includes/clinic-agreements.php
#   (laddar den nya filen, bifogar PDF:en, mejltexten säger "bifogade PDF"). Går PDF-skapandet fel skickas mejlet ändå utan bilaga.
# Inget i databasen, inga ordrar, inga SMS och inga frontendfiler ändras. Inget skickas av driftsättningen.
#
#   tools/deploy-avtal-pdf.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
SSH_KEY="$HOME/.ssh/mbp_portal"; HOST="minablodprover.se@ssh.simply.com"
SITE="https://minablodprover.se"; NIPT="https://niptonline.se"; API="$SITE/wp-json/mbp/v1"
PLUG="public_html/wp-content/plugins/mbp-portal-api"; LP="wordpress-plugin/mbp-portal-api"
NEWF="includes/clinic-agreements-pdf.php"
OLDF="includes/clinic-agreements.php"
mk()  { ssh -i "$SSH_KEY" -o BatchMode=yes -o ConnectTimeout=30 "$HOST" "$@"; }
up()  { scp -q -i "$SSH_KEY" -o BatchMode=yes "$1" "$HOST:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

# Skapar en PDF av ett påhittat avtal direkt i WordPress på servern (ren funktion: skriver ingenting, rör ingen databas, skickar inget).
pdf_selftest() {
  local php b64
  php='<?php
if ( ! function_exists( "mbp_agr_pdf" ) ) { echo "PDF:saknas:PDF"; return; }
$a = [ "id" => 0, "title" => "Självtest", "body" => "# Test\n\nText med åäö (parentes).\n\n- punkt", "body_hash" => str_repeat( "0", 64 ), "sent_by_name" => "Test", "sent_at" => "", "sent_ip" => "", "signer_name" => "Test", "signed_at" => "", "signed_mobile_masked" => "", "signed_ip" => "", "counterparty_name" => "Test AB" ];
$p = mbp_agr_pdf( $a, "Test" );
echo "PDF:" . ( strncmp( $p, "%PDF-", 5 ) === 0 && substr( $p, -6 ) === "%%EOF\n" && strlen( $p ) > 1000 ? "ok" : "fel" ) . ":PDF";'
  b64="$(printf '%s' "$php" | base64 | tr -d '\n')"
  mk "f=/tmp/mbp_pdft_\$\$.php; echo $b64 | base64 -d > \$f && cd public_html && wp eval-file \$f 2>/dev/null | grep -o 'PDF:.*:PDF'; rm -f \$f" 2>/dev/null | head -1
}

echo "== Förkontroller"
for f in $OLDF $NEWF; do [ -f "$LP/$f" ] || fail_pre "saknas lokalt: $f"; done
[ "$(mk "[ -e $PLUG/$NEWF ] && echo finns || echo saknas")" = "saknas" ] && ok "live saknar $NEWF (rätt utgångsläge)" || fail_pre "live har redan $NEWF"
R=0; for i in 1 2 3; do tools/run-php-tests.sh >/tmp/mbp_avtalpdf_tests_$$.log 2>&1 && { R=1; break; }; sleep 4; done
[ "$R" = 1 ] && ok "PHP-testerna är gröna" || { fail_pre "PHP-testerna är inte gröna (tre försök)"; tail -15 /tmp/mbp_avtalpdf_tests_$$.log; }
rm -f /tmp/mbp_avtalpdf_tests_$$.log

snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "klinik=$(http $SITE/klinik/)"
  echo "auth_me=$(http $API/auth/me)"; echo "packages_code=$(http $API/niptonline/packages)"
  echo "agreements=$(http $API/agreements)"; echo "clinic_agreements=$(http $API/clinic/agreements)"
  echo "partner_guard=$(mbp_partner_guard)"; echo "nipt_home=$(http $NIPT/)"
}
echo "== Utgångsläge på live (före)"
BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "klinik=200" && echo "$BEFORE" | grep -q "agreements=401" && echo "$BEFORE" | grep -q "clinic_agreements=401" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" && echo "$BEFORE" | grep -q "nipt_home=200" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
ST="$(pdf_selftest)"; [ "$ST" = "PDF:saknas:PDF" ] && ok "PDF-funktionen finns inte än (som väntat)" || fail_pre "självtestet före gav: '$ST' (väntade PDF:saknas:PDF)"

if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/avtal-pdf-$TS"
rollback() {
  local b="$1"
  echo "== ÅTERSTÄLLER från $b"
  mk "cp -p $b/clinic-agreements.php $PLUG/$OLDF" && echo "  återställt: $OLDF" || echo "  ÅTERSTÄLLNINGEN AV $OLDF MISSLYCKADES – gör det för hand, backup: $b"
  mk "rm -f $PLUG/$NEWF $PLUG/$NEWF.ny $PLUG/$OLDF.ny" && echo "  borttagen: $NEWF"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) klinik=$(http $SITE/klinik/) agreements=$(http $API/agreements) partner=$(mbp_partner_guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
mk "mkdir -p $BK && cp -p $PLUG/$OLDF $BK/clinic-agreements.php && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() {
  local a i
  for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done
  echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"
}

echo "== Uppladdning (nya filen först, sedan den som laddar den)"
for f in $NEWF $OLDF; do
  up "$LP/$f" "$PLUG/$f.ny" || die "uppladdning $f"
  mk "php -l $PLUG/$f.ny" >/dev/null || die "php -l $f"
  ok "uppladdad och lintad: $f"
done
mk "mv $PLUG/$NEWF.ny $PLUG/$NEWF && mv $PLUG/$OLDF.ny $PLUG/$OLDF" || die "kunde inte byta på plats"
ok "filerna på plats"
sleep 2; check_same "efter uppladdning"
ok "sajt, portal, klinikportal, avtalsrutter, niptonline och partner-API oförändrade"
ST=""; for i in 1 2 3; do ST="$(pdf_selftest)"; [ -n "$ST" ] && break; sleep 5; done
[ "$ST" = "PDF:ok:PDF" ] && ok "PDF skapas på servern (självtest: giltig PDF)" || die "PDF-självtestet gav: '$ST' (väntade PDF:ok:PDF)"
G="$(mbp_partner_guard /mbp/v1/partner/orders/PV-FINNS-INTE)"
[ "$G" = "ok" ] && ok "partner-API:t kräver fortsatt nyckel" || die "partner-kontrollen gav: $G"

echo "== Slutkontroll"
[ "$(snap)" = "$BEFORE" ] && ok "alla svar oförändrade jämfört med före" || die "slutkontroll: svaren skiljer från utgångsläget"
junk="$(mk "find $PLUG -newer $BK -name '._*' 2>/dev/null | head -3")"
[ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo
echo "KLART. Backup: $BK   (återställ med: tools/deploy-avtal-pdf.sh rollback $BK)"

#!/bin/bash
# Driftsättning av Retry-After på 429 i partner-API:t (en enda fil: includes/partner-api.php).
#
#   tools/deploy-retry-after.sh check            – läser bara: förkontroller + utgångsläge, laddar INTE upp
#   tools/deploy-retry-after.sh deploy           – backup, uppladdning, lint, kontroller, automatisk återställning vid fel
#   tools/deploy-retry-after.sh rollback <mapp>  – återställer manuellt från en backup
#
# Efter uppladdning provas funktionen skarpt: 11 anrop med fel nyckel från den här datorn ger 429 med
# Retry-After. Det spärrar bara den här datorns IP på /partner/-anropen i upp till 15 minuter (ingen annan
# trafik berörs); skriptet rensar spärren efteråt (bara transienterna mbp_pv_fail_*).

set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
MODE="${1:-check}"

SSH_KEY="$HOME/.ssh/mbp_portal"
HOST="minablodprover.se@ssh.simply.com"
SITE="https://minablodprover.se"
NIPT="https://niptonline.se"
API="$SITE/wp-json/mbp/v1"
PLUG="public_html/wp-content/plugins/mbp-portal-api"
LP="wordpress-plugin/mbp-portal-api"
F="includes/partner-api.php"
# Live ändrades av andra sessioner mellan 13 och 26 november utan att repot uppdaterades (t.ex. "Remisser skickade"
# i referral_sent-statusen), så git-historiken är inte längre basen. Filen här är live-filen + Retry-After, och
# basen kontrolleras mot live-filens md5 så att inget som ändrats efter det skrivs över.
LIVE_BASE_MD5="cb84b415a6f1e48b03fe105ad3635f36"   # md5 av live-filen när ändringen byggdes (2026-11-26)

mk()  { ssh -i "$SSH_KEY" -o BatchMode=yes "$HOST" "$@"; }
up()  { scp -q -i "$SSH_KEY" -o BatchMode=yes "$1" "$HOST:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }

pre_ok=1
fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
live_md5="$(mk "md5sum $PLUG/$F" | cut -c1-32)"
[ "$live_md5" = "$LIVE_BASE_MD5" ] && ok "live $F är den version ändringen byggdes på (md5 $LIVE_BASE_MD5)" || fail_pre "live $F har ändrats sedan ändringen byggdes (md5 $live_md5, väntade $LIVE_BASE_MD5) – bygg om ändringen på den nya live-filen"
[ -f "$LP/$F" ] || fail_pre "saknas lokalt: $F"
grep -q "mbp_partner_add_retry_after_header" "$LP/$F" && ok "lokala filen innehåller Retry-After-koden" || fail_pre "lokala filen saknar Retry-After-koden"
[ "$(mk "grep -c mbp_partner_add_retry_after_header $PLUG/$F")" = "0" ] && ok "live saknar koden än (rätt utgångsläge)" || fail_pre "live har redan Retry-After-koden"
grep -q "_mbp_remisser_done_at" "$LP/$F" && ok "lokala filen har live-raden för \"Remisser skickade\" (skrivs inte över)" || fail_pre "lokala filen saknar live-ändringen _mbp_remisser_done_at"
[ -z "$(git status --porcelain wordpress-plugin portal-frontend/src)" ] && ok "arbetsytan är committad" || fail_pre "ocommittade ändringar i koden"

snap() {
  echo "home=$(http $SITE/)"
  echo "portal=$(http $SITE/portal/)"
  echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"
  echo "packages=$(curl -s -m 20 $API/niptonline/packages | md5s)"
  echo "partner_noauth=$(http $API/partner/packages)"
  # niptonline.se: startsida + hela proxykedjan niptonline.se -> minablodprover.se (ogiltig token ger portalens eget 404-svar)
  echo "nipt_home=$(http $NIPT/)"
  echo "nipt_chain=$(curl -s -m 20 -w ' %{http_code}' "$NIPT/wp-json/niptco/v1/nipt/nipt-process/status?token=ogiltig" | grep -o 'mbp_nipt_invalid_link\| [0-9]*$' | tr -d '\n')"
}
echo "== Utgångsläge på live (före)"
BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "partner_noauth=401" && echo "$BEFORE" | grep -q "nipt_home=200" && echo "$BEFORE" | grep -q "nipt_chain=mbp_nipt_invalid_link 404" \
  && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"

if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

# ---------------------------------------------------------------------------
TS="$(date +%Y%m%d-%H%M%S)"
BK="mbp-backups/retry-after-$TS"

rollback() {
  local b="$1"
  echo "== ÅTERSTÄLLER från $b"
  mk "cp -p $b/partner-api.php $PLUG/$F" \
    && echo "  återställt: $F" \
    || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – gör det för hand, backup: $b"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) partner=$(http $API/partner/packages)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
mk "mkdir -p $BK && cp -p $PLUG/$F $BK/partner-api.php && ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }

die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
# Tolerant jämförelse: sajten kan blippa direkt efter en filuppladdning, så upp till 3 försök.
check_same() {
  local a i
  for i in 1 2 3; do
    a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0
    sleep 6
  done
  echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"
}

echo "== Uppladdning av $F"
up "$LP/$F" "$PLUG/$F" || die "uppladdning $F"
mk "php -l $PLUG/$F" >/dev/null || die "php -l $F"
ok "uppladdad och lintad"
sleep 2; check_same "efter partner-api.php"
ok "sajt, portal, niptonline-kassa och partner-API (401 utan nyckel) oförändrade"

w="$(mk "cd public_html && wp eval 'echo function_exists(\"mbp_partner_add_retry_after_header\") ? \"fn-ok\" : \"fn-saknas\";' 2>/dev/null | tail -1")"
[ "$w" = "fn-ok" ] && ok "pluginet laddar den nya funktionen (wp eval)" || echo "  obs   wp eval gav: '$w' (wp-cli kan ha avbrutits av värden, kontrolleras via skarpt prov nedan)"

echo "== Skarpt prov: 11 anrop med fel nyckel, sedan 429 med Retry-After"
i=0; while [ $i -lt 11 ]; do curl -s -o /dev/null -m 20 -H "Authorization: Bearer mbpk_felnyckel_provet" "$API/partner/packages"; i=$((i+1)); done
H="$(curl -s -D - -o /dev/null -m 20 -H "Authorization: Bearer mbpk_felnyckel_provet" "$API/partner/packages")"
code="$(echo "$H" | head -1 | tr -d '\r')"
ra="$(echo "$H" | grep -i '^retry-after:' | tr -d '\r' | awk '{print $2}')"
echo "  svar: $code   Retry-After: ${ra:-saknas}"
echo "$code" | grep -q " 429" && ok "IP-spärren ger 429" || echo "  obs   väntade 429, fick: $code"
case "$ra" in ''|*[!0-9]*) bad "Retry-After saknas eller är inte hela sekunder: '${ra:-saknas}'";; *) if [ "$ra" -ge 1 ] && [ "$ra" -le 900 ]; then ok "Retry-After = $ra sekunder (hela tal, 1–900)"; else bad "Retry-After utanför 1–900: $ra"; fi;; esac
RA_OK=0; case "$ra" in ''|*[!0-9]*) ;; *) RA_OK=1;; esac

echo "== Rensar IP-spärren från provet (bara transienter mbp_pv_fail_*)"
CL="$(mktemp)"; cat > "$CL" <<'PHPEOF'
<?php
global $wpdb; $n = 0;
foreach ( $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '%mbp_pv_fail_%'" ) as $o ) {
    if ( strpos( $o, '_transient_mbp_pv_fail_' ) === 0 ) { delete_transient( substr( $o, strlen( '_transient_' ) ) ); $n++; }
}
echo "RENSAT:" . $n . "\n";
PHPEOF
up "$CL" "$BK/cleanup.php"; rm -f "$CL"
cleaned=""
for t in 1 2 3; do
  cleaned="$(mk "cd public_html && wp eval-file ~/$BK/cleanup.php 2>/dev/null | grep RENSAT")"
  [ -n "$cleaned" ] && break; sleep 5
done
[ -n "$cleaned" ] && ok "$cleaned" || echo "  obs   kunde inte rensa spärren (wp-cli avbröts). Den går ut av sig själv inom 15 minuter och gäller bara /partner/-anrop från den här datorn."
c="$(http $API/partner/packages)"; echo "  /partner/packages utan nyckel efteråt: $c (förväntat 401, eller 429 om spärren ännu inte rensats)"

echo "== Slutkontroll"
SNAP_NOW="$(snap | grep -v partner_noauth)"; SNAP_BEF="$(echo "$BEFORE" | grep -v partner_noauth)"
[ "$SNAP_NOW" = "$SNAP_BEF" ] && ok "sajt, portal och niptonline-kassa oförändrade" || die "slutkontroll: svaren skiljer från utgångsläget"
[ "$RA_OK" -eq 1 ] || die "Retry-After kom inte med"
junk="$(mk "find $PLUG -newer $BK -name '._*' 2>/dev/null | head -3")"
[ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"

echo
echo "KLART. Backup: $BK   (återställ med: tools/deploy-retry-after.sh rollback $BK)"
echo "Kör nu: tools/live-sync.sh check"

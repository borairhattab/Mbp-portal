#!/bin/bash
# Driftsättning: bara telefonköns röstklipp (MP3/WAV/OGG i assets/phone-queue). Ingen kod ändras, kön förblir som den är (AV = läge Direkt).
# Kontrollerar att varje fil svarar 200 med rätt storlek och ljud-typ, och att sajt, portal och API är oförändrade.
#   tools/deploy-telefonko-klipp.sh check | deploy | rollback <backupmapp>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-health.sh
MODE="${1:-check}"
MKEY="$HOME/.ssh/mbp_portal"; MH="minablodprover.se@ssh.simply.com"
SITE="https://minablodprover.se"; API="$SITE/wp-json/mbp/v1"
MPLUG="public_html/wp-content/plugins/mbp-portal-api"; LM="wordpress-plugin/mbp-portal-api"
CLIPDIR="$MPLUG/assets/phone-queue"; CLIPURL="$SITE/wp-content/plugins/mbp-portal-api/assets/phone-queue"
mk()  { ssh -i "$MKEY" -o BatchMode=yes -o ConnectTimeout=30 "$MH" "$@"; }
mup() { scp -q -i "$MKEY" -o BatchMode=yes "$1" "$MH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
md5s() { if command -v md5sum >/dev/null 2>&1; then md5sum | cut -c1-32; else md5 -q; fi; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }
fsize() { stat -f%z "$1" 2>/dev/null || stat -c%s "$1"; }

FILES=(); for f in "$LM"/assets/phone-queue/*.mp3 "$LM"/assets/phone-queue/*.wav "$LM"/assets/phone-queue/*.ogg; do [ -f "$f" ] && FILES+=("$f"); done

guard() { local r i; for i in 1 2 3; do r="$(mbp_partner_guard)"; [ "$r" = "FEL(inget svar från servern)" ] || break; sleep 3; done; echo "$r"; }
snap() {
  echo "home=$(http $SITE/)"; echo "portal=$(http $SITE/portal/)"; echo "auth_me=$(http $API/auth/me)"
  echo "packages_code=$(http $API/niptonline/packages)"; echo "packages=$(curl -s -m 20 $API/niptonline/packages | md5s)"
  echo "partner_guard=$(guard)"; echo "tel_status=$(http $API/telephony/status)"; echo "pq_status=$(http $API/phone-queue/status)"
}

echo "== Förkontroller"
[ "${#FILES[@]}" -gt 0 ] && ok "${#FILES[@]} röstklipp lokalt" || fail_pre "inga röstklipp i $LM/assets/phone-queue"
for n in forsta-7 forsta-9 forsta-flera igen-7 igen-9 igen-flera bekraftelse; do
  ls "$LM"/assets/phone-queue/$n.* >/dev/null 2>&1 && ok "finns: $n" || echo "  obs   saknas: $n (pip spelas)"
done
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
echo "$BEFORE" | grep -q "home=200" && echo "$BEFORE" | grep -q "portal=200" && echo "$BEFORE" | grep -q "packages_code=200" && echo "$BEFORE" | grep -q "partner_guard=ok" && echo "$BEFORE" | grep -q "pq_status=401" \
  && ok "utgångsläget är friskt (kön finns live)" || fail_pre "utgångsläget är inte friskt – avbryter"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/telefonko-klipp-$TS"
rollback() {
  local b="$1" f
  echo "== ÅTERSTÄLLER från $b"
  for f in "${FILES[@]}"; do mk "rm -f $CLIPDIR/$(basename "$f")"; done
  mk "if ls $b/phone-queue/* >/dev/null 2>&1; then cp -p $b/phone-queue/* $CLIPDIR/; fi" && echo "  återställt: ljudmappen som den var före" || echo "  ÅTERSTÄLLNINGEN MISSLYCKADES – backup: $b"
  echo "  efter: home=$(http $SITE/) portal=$(http $SITE/portal/) packages=$(http $API/niptonline/packages) partner=$(guard)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange backupmapp}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup ($BK)"
mk "mkdir -p $BK/phone-queue $CLIPDIR && cp -p $CLIPDIR/* $BK/phone-queue/ 2>/dev/null; ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$BK"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== Röstklipp"
for f in "${FILES[@]}"; do
  b="$(basename "$f")"
  mup "$f" "$CLIPDIR/$b" || die "uppladdning $b"
  echo "  uppladdad: $b"
done
for f in "${FILES[@]}"; do
  b="$(basename "$f")"; want="$(fsize "$f")"
  h="$(curl -sI -m 20 "$CLIPURL/$b")"
  code="$(echo "$h" | head -1 | awk '{print $2}')"; len="$(echo "$h" | tr -d '\r' | awk 'tolower($1)=="content-length:"{print $2}')"; ct="$(echo "$h" | tr -d '\r' | awk 'tolower($1)=="content-type:"{print $2}')"
  [ "$code" = "200" ] && [ "$len" = "$want" ] && echo "$ct" | grep -qi "audio\|ogg\|octet" && ok "$b: 200, $len byte, $ct" || die "$b: svar $code, längd $len (väntade $want), typ $ct"
done

echo "== Slutkontroll"; check_same "slutkontroll"; ok "alla svar oförändrade jämfört med före"
echo; echo "KLART. Backup: $BK   (återställ med: tools/deploy-telefonko-klipp.sh rollback $BK)"
echo "Telefonkön är kvar som den var (AV tills du slår på Kö i portalen)."

#!/bin/bash
# Driftsättning: trust-kort på Om oss (niptonline.se), under "Från söder till norr"-kortet.
#   Tema niptonline (public_html/wp-content/themes/niptonline):
#     page-om-oss.php  – nytt kort "Under tillsyn och ackrediterat" (IVO-tillsyn + Swedac-ackrediterat NIPT-labb)
#     style.css        – stil för kortet (.omoss-trust-*), mission-kortets bottenmarginal minskad
#     functions.php    – NIPT_THEME_VERSION 1.38.6 -> 1.38.7 (cache-bust så att besökare får ny CSS)
# Bara temafiler. Ingen databas, inga plugins, inget på minablodprover.se.
#
#   tools/deploy-om-oss-trust.sh check | deploy | rollback <tidsstämpel>
# Kör via tools/ship.sh.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
MODE="${1:-check}"
NKEY="$HOME/.ssh/niptonline_portal"; NH="niptonline.se@ssh.simply.com"
NIPT="https://niptonline.se"
TH="public_html/wp-content/themes/niptonline"; LT="wordpress-theme/niptonline"
ASSETS="assets/images/ivo-logo.svg assets/images/life-genomics-logo.svg"   # NYA filer: logotyper (rena SVG), laddas upp först
FILES="style.css page-om-oss.php functions.php"   # functions.php sist (höjer versionen när CSS redan ligger där)
nk()  { ssh -i "$NKEY" -o BatchMode=yes -o ConnectTimeout=30 "$NH" "$@"; }
nup() { scp -q -i "$NKEY" -o BatchMode=yes "$1" "$NH:$2"; }
ok()  { echo "  ok    $*"; }
bad() { echo "  FEL   $*"; }
http() { curl -s -o /dev/null -m 20 -w "%{http_code}" "$1"; }
pre_ok=1; fail_pre() { bad "$*"; pre_ok=0; }

echo "== Förkontroller"
for f in $ASSETS $FILES; do [ -f "$LT/$f" ] && ok "finns lokalt: $f" || fail_pre "saknas lokalt: $f"; done
for a in $ASSETS; do grep -q "$(basename $a)" "$LT/page-om-oss.php" && ok "sidan visar $(basename $a)" || fail_pre "page-om-oss.php refererar inte $(basename $a)"; done
for a in $ASSETS; do grep -q -i "<svg" "$LT/$a" && ! grep -q -i -E "<script|<image|foreignObject|onload" "$LT/$a" && ok "$(basename $a) är ren SVG (inga skript eller inbäddade bilder)" || fail_pre "$(basename $a) innehåller skript/inbäddat innehåll"; done
grep -q "omoss-trust-card" "$LT/page-om-oss.php" && ok "sidan innehåller trust-kortet" || fail_pre "page-om-oss.php saknar kortet"
grep -q "\.omoss-trust-card" "$LT/style.css" && ok "style.css innehåller kortets stil" || fail_pre "style.css saknar kortets stil"
grep -q "'NIPT_THEME_VERSION', '1.38.7'" "$LT/functions.php" && ok "temaversionen är 1.38.7" || fail_pre "functions.php har inte version 1.38.7"
snap() { echo "home=$(http $NIPT/)"; echo "om_oss=$(http $NIPT/om-oss/)"; echo "kassa=$(http $NIPT/kassa/)"; echo "vanliga=$(http $NIPT/vanliga-fragor/)"; }
echo "== Utgångsläge på live (före)"; BEFORE="$(snap)"; echo "$BEFORE" | sed 's/^/  /'
[ "$(echo "$BEFORE" | grep -c '=200')" = "4" ] && ok "utgångsläget är friskt" || fail_pre "utgångsläget är inte friskt – avbryter"
if [ "$pre_ok" -ne 1 ]; then echo; echo "FÖRKONTROLLERNA MISSLYCKADES – inget har laddats upp."; exit 1; fi
if [ "$MODE" = "check" ]; then echo; echo "Allt klart för driftsättning (läsläge, inget uppladdat)."; exit 0; fi

TS="$(date +%Y%m%d-%H%M%S)"; BK="mbp-backups/om-oss-trust-$TS"
rollback() {
  local ts="$1" f b="mbp-backups/om-oss-trust-$1"
  echo "== ÅTERSTÄLLER från $ts"
  for f in functions.php page-om-oss.php style.css; do
    nk "cp -p $b/$f $TH/$f" && echo "  återställt: $f" || echo "  ÅTERSTÄLLNINGEN AV $f MISSLYCKADES – backup: $b"
  done
  for a in $ASSETS; do n="$(basename $a)"; nk "if [ -f $b/NYFIL_$n ]; then rm -f $TH/$a && echo '  $n borttagen (fanns inte före)'; elif [ -f $b/$n ]; then cp -p $b/$n $TH/$a && echo '  $n återställd'; fi"; done
  echo "  efter: home=$(http $NIPT/) om-oss=$(http $NIPT/om-oss/)"
}
if [ "$MODE" = "rollback" ]; then rollback "${2:?ange tidsstämpel}"; exit 0; fi
[ "$MODE" = "deploy" ] || { echo "okänt läge: $MODE"; exit 2; }

echo "== Backup (mapp $BK)"
nk "mkdir -p $BK && for f in $FILES; do cp -p $TH/\$f $BK/\$f || exit 1; done; for a in $ASSETS; do n=\$(basename \$a); if [ ! -f $TH/\$a ]; then touch $BK/NYFIL_\$n; else cp -p $TH/\$a $BK/\$n; fi; done; ls $BK" || { echo "BACKUP MISSLYCKADES – avbryter"; exit 1; }
die() { bad "$*"; rollback "$TS"; echo; echo "DRIFTSÄTTNINGEN AVBRÖTS OCH ÅTERSTÄLLDES."; exit 1; }
check_same() { local a i; for i in 1 2 3; do a="$(snap)"; [ "$a" = "$BEFORE" ] && return 0; echo "  (försök $i avvek, väntar och provar igen)"; sleep 6; done; echo "$a" | sed 's/^/  efter: /'; die "$1: svaren skiljer från utgångsläget"; }

echo "== Logotyp (ny fil)"
for a in $ASSETS; do nup "$LT/$a" "$TH/$a" || die "uppladdning $a"; done
for a in $ASSETS; do LC="$(curl -s -o /dev/null -m 20 -w '%{http_code} %{content_type}' "$NIPT/wp-content/themes/niptonline/$a")"; case "$LC" in "200 image/svg+xml"*) ok "$(basename $a) serveras som image/svg+xml";; *) die "$(basename $a) serveras inte som SVG (svar: $LC)";; esac; done
echo "== Temafiler"
for f in $FILES; do
  nup "$LT/$f" "$TH/$f" || die "uppladdning $f"
  nk "php -l $TH/$f" >/dev/null || die "php -l $f"
  ok "uppladdad och lintad: $f"
done
sleep 2; check_same "efter uppladdning"; ok "startsida, om-oss, kassa och vanliga frågor svarar 200"
curl -s -m 20 "$NIPT/om-oss/" | grep -q "omoss-trust-card" && ok "Om oss visar trust-kortet" || die "Om oss visar inte kortet (cache? fel fil?)"
for a in $ASSETS; do curl -s -m 20 "$NIPT/om-oss/" | grep -q "$(basename $a)" && ok "Om oss refererar $(basename $a)" || die "Om oss refererar inte $(basename $a)"; done
curl -s -m 20 "$NIPT/om-oss/" | grep -q "style.css?ver=1.38.7" && ok "sidan hämtar style.css?ver=1.38.7" || die "sidan hämtar inte nya versionen av style.css"
junk="$(nk "find $TH -newer $BK -name '._*' 2>/dev/null | head -3")"; [ -z "$junk" ] && ok "inga ._-filer" || bad "macOS-skräp: $junk"
echo; echo "KLART. Backup-tidsstämpel: $TS   (återställ med: tools/deploy-om-oss-trust.sh rollback $TS)"
echo "Kör nu: tools/live-sync.sh check"

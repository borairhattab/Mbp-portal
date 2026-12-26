#!/bin/bash
# Jämför (check) eller hämtar (pull) live-koden för minablodprover.se och niptonline.se
# mot de lokala kopiorna i det här repot. Se docs/teknisk-arkitektur.md avsnitt 11.
#
#   tools/live-sync.sh check   – läser bara, ändrar ingenting; avslutar med fel om något skiljer
#   tools/live-sync.sh pull    – hämtar live -> lokalt; filer som skrivs över sparas först i
#                                <katalog>/_backups/<datum>/
#
# Regel: live och lokalt ska alltid vara identiska. Kör `check` före varje ändring
# (hämta live först om något skiljer) och `check` igen efter varje deploy.
# Skriptet LADDAR ALDRIG UPP något. Deploy görs separat (scp + backup + php -l).

set -u
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT" || exit 2
MODE="${1:-check}"
DATE="$(date +%F)"

NK="ssh -i $HOME/.ssh/niptonline_portal -o BatchMode=yes"
MK="ssh -i $HOME/.ssh/mbp_portal -o BatchMode=yes"
N="niptonline.se@ssh.simply.com"
NW="/var/www/niptonline.se/public_html/wp-content"
NR="/var/www/niptonline.se/public_html"   # webbroten (utanför wp-content)
M="minablodprover.se@ssh.simply.com"
MW="public_html/wp-content"

# Skräp som aldrig ska jämföras: macOS-filer, backuper, byggda äldre portalbuilds hanteras separat.
EXCL=(--exclude='._*' --exclude='.DS_Store' --exclude='*.bak*' --exclude='_backups')

# namn | ssh-kommando | remote-källa | lokal katalog | extra rsync-flaggor
PAIRS=(
  "niptonline-checkout|$NK|$N:$NW/plugins/niptonline-checkout/|wordpress-plugin/niptonline-checkout|"
  "tema niptonline|$NK|$N:$NW/themes/niptonline/|wordpress-theme/niptonline|"
  # Norska sajten (egen installation i public_html/no-ny, flyttas till /no/ vid lanseringen: ändra sökvägen då). Temats assets är länkar till svenska temat och jämförs där.
  "norska sajten: tema|$NK|$N:/var/www/niptonline.se/public_html/no-ny/wp-content/themes/niptonline/|wordpress-theme/niptonline-no|--exclude=/assets/images --exclude=/assets/fonts --exclude=/assets/kit-frames --exclude=/assets/hero-video.mp4"
  "norska sajten: niptonline-checkout|$NK|$N:/var/www/niptonline.se/public_html/no-ny/wp-content/plugins/niptonline-checkout/|wordpress-plugin/niptonline-checkout|"
  "niptonline mu-plugins|$NK|$N:$NW/mu-plugins/|wordpress-plugin/mu-plugins-niptonline|"
  # klinisk-kemi.json är avsiktligt en export från databasen, se docs/analyskatalog.md
  "mbp-portal-api|$MK|$M:$MW/plugins/mbp-portal-api/|wordpress-plugin/mbp-portal-api|--exclude=data/klinisk-kemi.json"
  "mbp-tack-giddir|$MK|$M:$MW/plugins/mbp-tack-giddir/|wordpress-plugin/mbp-tack-giddir|"
  "mbp-pnr-secure|$MK|$M:$MW/plugins/mbp-pnr-secure/|wordpress-plugin/mbp-pnr-secure|"
  "mbp mu-plugins|$MK|$M:$MW/mu-plugins/|wordpress-plugin/mu-plugins|"
  "Blocksy-child|$MK|$M:$MW/themes/Blocksy-child/|wordpress-theme/Blocksy-child|"
)

bad=0
for p in "${PAIRS[@]}"; do
  IFS='|' read -r name ssh_cmd src dst extra <<< "$p"
  mkdir -p "$dst"
  # shellcheck disable=SC2086
  diffs="$(rsync -rnci "${EXCL[@]}" $extra -e "$ssh_cmd" "$src" "$dst/" | grep -E '^>f|^\*deleting' )"
  if [ -z "$diffs" ]; then
    echo "OK    $name"
    continue
  fi
  n=$(echo "$diffs" | wc -l | tr -d ' ')
  echo "SKILJER $name ($n filer, live är källan):"
  echo "$diffs" | sed 's/^/        /' | head -15
  bad=1
  if [ "$MODE" = "pull" ]; then
    echo "$diffs" | grep '^>fc' | cut -d' ' -f2- | while IFS= read -r f; do
      [ -z "$f" ] && continue
      mkdir -p "$dst/_backups/$DATE/$(dirname "$f")"; cp -p "$dst/$f" "$dst/_backups/$DATE/$f"
    done
    # shellcheck disable=SC2086
    rsync -rtc "${EXCL[@]}" $extra -e "$ssh_cmd" "$src" "$dst/" && echo "        -> hämtat"
  fi
done

# Portalens frontend: index.html namnger aktuell bundle, räcker som jämförelse
live_idx="$($MK $M 'cat public_html/portal/index.html' 2>/dev/null)"
if [ "$live_idx" = "$(cat portal-frontend/dist/index.html 2>/dev/null)" ]; then
  echo "OK    portal-frontend/dist/index.html"
else
  echo "SKILJER portal-frontend/dist/index.html (bygg om lokalt eller hämta live)"; bad=1
  if [ "$MODE" = "pull" ]; then
    mkdir -p portal-frontend/dist/assets
    scp -q -i "$HOME/.ssh/mbp_portal" "$M:public_html/portal/index.html" portal-frontend/dist/index.html
    for f in $(echo "$live_idx" | grep -o 'assets/[A-Za-z0-9._-]*'); do
      scp -q -i "$HOME/.ssh/mbp_portal" "$M:public_html/portal/$f" "portal-frontend/dist/$f"
    done
    echo "        -> hämtat (källkoden i portal-frontend/src jämförs inte, kontrollera den för hand)"
  fi
fi

# Klinikportalen (Strömstad): egen sida public_html/klinik/index.html. Saknas den både live och i git är det OK (före första utläggningen).
live_k="$($MK $M 'cat public_html/klinik/index.html' 2>/dev/null)"
if [ "$live_k" = "$(cat portal-frontend/dist-klinik/klinik.html 2>/dev/null)" ]; then
  echo "OK    portal-frontend/dist-klinik/klinik.html"
else
  echo "SKILJER portal-frontend/dist-klinik/klinik.html (klinikportalens sida)"; bad=1
  if [ "$MODE" = "pull" ] && [ -n "$live_k" ]; then
    mkdir -p portal-frontend/dist-klinik/assets
    scp -q -i "$HOME/.ssh/mbp_portal" "$M:public_html/klinik/index.html" portal-frontend/dist-klinik/klinik.html
    for f in $(echo "$live_k" | grep -o 'assets/[A-Za-z0-9._-]*'); do
      scp -q -i "$HOME/.ssh/mbp_portal" "$M:public_html/portal/$f" "portal-frontend/dist-klinik/$f"
    done
    echo "        -> hämtat"
  fi
fi

# Uppladdade filer (inte kod) som ska vara identiska med live: namn | ssh-kommando | host | fjärrsökväg | lokal fil
FILES=(
  "info-blankett till provtagare (PDF, på niptonline.se, används av patient och personal)|$NK|$N|$NW/uploads/2026/10/Information-till-provtagare-niptonline.pdf|docs/blanketter/Information-till-provtagare-niptonline.pdf"
  # Webbrotsfiler på niptonline.se (SEO/favicon 2026-11-04). Google-filen får aldrig tas bort (Search Console).
  "niptonline webbrot: google-verifieringsfil|$NK|$N|$NR/google6b3f5b8974bd45f1.html|wordpress-root/niptonline/google6b3f5b8974bd45f1.html"
  "niptonline webbrot: favicon.ico|$NK|$N|$NR/favicon.ico|wordpress-root/niptonline/favicon.ico"
  "niptonline ikon 48px|$NK|$N|$NW/uploads/2026/09/nip-v2-48x48.png|wordpress-root/niptonline/uploads-2026-09/nip-v2-48x48.png"
  "niptonline ikon 96px|$NK|$N|$NW/uploads/2026/09/nip-v2-96x96.png|wordpress-root/niptonline/uploads-2026-09/nip-v2-96x96.png"
  "niptonline ikon 180px|$NK|$N|$NW/uploads/2026/09/nip-v2-180x180.png|wordpress-root/niptonline/uploads-2026-09/nip-v2-180x180.png"
  "niptonline ikon 192px|$NK|$N|$NW/uploads/2026/09/nip-v2-192x192.png|wordpress-root/niptonline/uploads-2026-09/nip-v2-192x192.png"
  "niptonline ikon 270px|$NK|$N|$NW/uploads/2026/09/nip-v2-270x270.png|wordpress-root/niptonline/uploads-2026-09/nip-v2-270x270.png"
)
for f in "${FILES[@]}"; do
  IFS='|' read -r name ssh_cmd host remote local <<< "$f"
  live_sum="$($ssh_cmd "$host" "md5sum '$remote'" 2>/dev/null | cut -d' ' -f1)"
  loc_sum="$(md5 -q "$local" 2>/dev/null || md5sum "$local" 2>/dev/null | cut -d' ' -f1)"
  if [ -n "$live_sum" ] && [ "$live_sum" = "$loc_sum" ]; then
    echo "OK    $name"
  else
    echo "SKILJER $name (live md5 ${live_sum:-saknas}, lokal md5 ${loc_sum:-saknas})"; bad=1
    if [ "$MODE" = "pull" ] && [ -n "$live_sum" ]; then
      mkdir -p "$(dirname "$local")/_backups/$DATE"
      [ -f "$local" ] && cp -p "$local" "$(dirname "$local")/_backups/$DATE/$(basename "$local")"
      key="$(echo "$ssh_cmd" | sed -E 's/.*-i ([^ ]+).*/\1/')"
      scp -q -i "$key" "$host:$remote" "$local" && echo "        -> hämtat"
    fi
  fi
done

find wordpress-plugin wordpress-theme -type d -empty -delete 2>/dev/null

if [ "$MODE" = "check" ]; then
  [ $bad -eq 0 ] && echo "ALLT I SYNK" || { echo "NÅGOT SKILJER – kör 'tools/live-sync.sh pull' (live är källan) innan du ändrar något"; exit 1; }
fi

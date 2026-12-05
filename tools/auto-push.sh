#!/bin/bash
# Pushar main och nya live-taggar till origin (GitHub). Körs av macOS (launchd) var femte minut, oberoende av Claude-sessioner,
# så att GitHub aldrig hamnar efter. Se tools/launchd/se.mbp.auto-push.plist.
#   tools/auto-push.sh            kör en gång
# Säkerhet: aldrig --force; pushar bara om origin/main är en förfader till main (ren fast-forward); stannar och larmar om
# historiken har divergerat eller GitHub ligger före; pushar bara taggar som börjar på live- eller main-before-.
# Logg: ~/Library/Logs/mbp-auto-push.log (testning: AUTO_PUSH_LOG=…, AUTO_PUSH_NO_NOTIFY=1)
set -u
export PATH=/usr/bin:/bin:/usr/sbin:/sbin:/opt/homebrew/bin:/usr/local/bin
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-git.sh
LOG="${AUTO_PUSH_LOG:-$HOME/Library/Logs/mbp-auto-push.log}"; STATE="$LOG.state"
mkdir -p "$(dirname "$LOG")"
log() { echo "$(date '+%F %T') $*" >> "$LOG"; }
# Larm via macOS-notis, högst en gång i timmen per unikt meddelande (annars var femte minut).
alarm() {
  log "LARM: $*"
  local h now last; h="$(echo "$*" | md5 -q 2>/dev/null || echo "$*" | md5sum | cut -c1-32)"; now="$(date +%s)"
  last="$(grep "^$h " "$STATE" 2>/dev/null | cut -d' ' -f2)"
  if [ -z "$last" ] || [ $((now - last)) -gt 3600 ]; then
    { grep -v "^$h " "$STATE" 2>/dev/null; echo "$h $now"; } > "$STATE.tmp" && mv "$STATE.tmp" "$STATE"
    [ "${AUTO_PUSH_NO_NOTIFY:-0}" = 1 ] || osascript -e "display notification \"$*\" with title \"MBP Portal: GitHub-push\"" >/dev/null 2>&1
  fi
}

MAIN="$(main_dir)"; [ -n "$MAIN" ] || { alarm "hittar ingen main-yta"; exit 1; }
git -C "$MAIN" remote | grep -q '^origin$' || { log "ingen origin: inget att göra"; exit 0; }

LOCK="$(common_dir)/autopush.lock"
if ! mkdir "$LOCK" 2>/dev/null; then
  PID="$(cat "$LOCK/pid" 2>/dev/null)"; if [ -n "$PID" ] && kill -0 "$PID" 2>/dev/null; then exit 0; fi
  rm -rf "$LOCK"; mkdir "$LOCK" || exit 0
fi
echo $$ > "$LOCK/pid"; trap 'rm -rf "$LOCK"' EXIT

OUT="$(git -C "$MAIN" fetch -q origin 2>&1)" || { alarm "kunde inte nå GitHub (fetch): $(echo "$OUT" | head -1)"; exit 1; }
LOCAL="$(git -C "$MAIN" rev-parse main)"; REMOTE="$(git -C "$MAIN" rev-parse -q --verify origin/main || true)"
rc=0
if [ "$LOCAL" = "$REMOTE" ]; then :
elif [ -z "$REMOTE" ]; then
  OUT="$(git -C "$MAIN" push -q origin main 2>&1)" && log "första pushen av main ($(git -C "$MAIN" rev-parse --short main))" || { alarm "första pushen av main misslyckades: $(echo "$OUT" | head -1)"; rc=1; }
elif git -C "$MAIN" merge-base --is-ancestor origin/main main; then
  OUT="$(git -C "$MAIN" push -q origin main 2>&1)" && log "pushade main ($(git -C "$MAIN" rev-parse --short main)), $(git -C "$MAIN" rev-list --count origin/main..main 2>/dev/null) före" \
    || { alarm "push av main misslyckades: $(echo "$OUT" | head -1)"; rc=1; }
elif git -C "$MAIN" merge-base --is-ancestor main origin/main; then
  alarm "GitHub ligger FÖRE lokala main (någon har pushat därifrån?). Inget pushas. Kontrollera."; rc=1
else
  alarm "main och origin/main har divergerat. Inget pushas. Kontrollera git log --graph."; rc=1
fi

# Taggar som saknas på GitHub
REMOTE_TAGS="$(git -C "$MAIN" ls-remote --tags origin 2>/dev/null | awk '{print $2}')"
for t in $(git -C "$MAIN" tag -l 'live-*' 'main-before-*'); do
  echo "$REMOTE_TAGS" | grep -qx "refs/tags/$t" && continue
  OUT="$(git -C "$MAIN" push -q origin "refs/tags/$t" 2>&1)" && log "pushade tagg $t" || { alarm "push av tagg $t misslyckades: $(echo "$OUT" | head -1)"; rc=1; }
done
exit $rc

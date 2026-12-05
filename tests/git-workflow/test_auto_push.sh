#!/bin/bash
# Testar tools/auto-push.sh mot ett lokalt "GitHub" (bare-repo) i en tillfällig katalog. Rör inget riktigt.
#   bash tests/git-workflow/test_auto_push.sh
set -u
SRC="$(cd "$(dirname "$0")/../.." && pwd)"
T="$(mktemp -d "${TMPDIR:-/tmp}/mbp-ap-XXXXXX")"; trap 'rm -rf "$T"' EXIT
export GIT_AUTHOR_NAME=t GIT_AUTHOR_EMAIL=t@t GIT_COMMITTER_NAME=t GIT_COMMITTER_EMAIL=t@t AUTO_PUSH_NO_NOTIFY=1 AUTO_PUSH_LOG="$T/log"
ok=0; bad=0; t() { if [ "$2" = 0 ]; then ok=$((ok+1)); echo "  ok   $1"; else bad=$((bad+1)); echo "  FEL  $1"; fi; }
git init -q --bare "$T/origin.git"
M="$T/mbp-portal"; mkdir -p "$M/tools"; cd "$M" && git init -q -b main . && cp "$SRC"/tools/{lib-git,auto-push}.sh tools/ && echo a > a && git add -A && git commit -qm bas
git remote add origin "$T/origin.git"
rem() { git --git-dir="$T/origin.git" rev-parse -q --verify "$1" 2>/dev/null; }

echo "== auto-push"
tools/auto-push.sh; t "första körningen pushar main" $([ "$(rem refs/heads/main)" = "$(git rev-parse main)" ] && echo 0 || echo 1)
echo b >> a; git commit -qam "två"; git tag -a live-test1 -m t; git tag lokal-tagg
tools/auto-push.sh
t "nytt commit pushas" $([ "$(rem refs/heads/main)" = "$(git rev-parse main)" ] && echo 0 || echo 1)
t "live-tagg pushas" $([ -n "$(rem refs/tags/live-test1)" ] && echo 0 || echo 1)
t "andra taggar pushas inte" $([ -z "$(rem refs/tags/lokal-tagg)" ] && echo 0 || echo 1)
before="$(rem refs/heads/main)"; tools/auto-push.sh; t "oförändrat läge: inget händer, rc 0" $([ $? = 0 ] && [ "$(rem refs/heads/main)" = "$before" ] && echo 0 || echo 1)

echo "== skydd"
git clone -q "$T/origin.git" "$T/annan" && (cd "$T/annan" && echo x > x && git add x && git commit -qm "någon annan" && git push -q origin HEAD:main)
echo c >> a; git commit -qam "tre"          # lokalt och GitHub har nu varsin ny commit = divergerat
tools/auto-push.sh; rc=$?
t "divergerat: pushar inte (ingen force), rc 1" $([ $rc = 1 ] && [ "$(rem refs/heads/main)" != "$(git rev-parse main)" ] && echo 0 || echo 1)
t "divergens loggas som larm" $(grep -q 'divergerat' "$T/log" && echo 0 || echo 1)
git reset -q --hard HEAD~1; git fetch -q origin; git reset -q --hard origin/main; git rev-parse main > "$T/m"
git reset -q --hard HEAD~1   # lokalt BAKOM GitHub
tools/auto-push.sh; rc=$?
t "GitHub före lokalt: pushar inte, rc 1" $([ $rc = 1 ] && grep -q 'FÖRE' "$T/log" && echo 0 || echo 1)
t "inget raderades på GitHub" $([ "$(rem refs/heads/main)" = "$(cat "$T/m")" ] && echo 0 || echo 1)

echo "== ingen origin / lås"
git remote remove origin; tools/auto-push.sh; t "ingen origin: rc 0, gör inget" $([ $? = 0 ] && echo 0 || echo 1)
git remote add origin "$T/origin.git"; git fetch -q origin; git reset -q --hard origin/main
mkdir .git/autopush.lock; echo $$ > .git/autopush.lock/pid
echo d >> a; git commit -qam fyra; tools/auto-push.sh
t "pågående körning (levande pid): hoppar över" $([ "$(rem refs/heads/main)" != "$(git rev-parse main)" ] && echo 0 || echo 1)
rm -rf .git/autopush.lock; tools/auto-push.sh; t "när låset är borta pushas det" $([ "$(rem refs/heads/main)" = "$(git rev-parse main)" ] && echo 0 || echo 1)
echo; echo "$ok ok, $bad fel"; [ $bad -eq 0 ]

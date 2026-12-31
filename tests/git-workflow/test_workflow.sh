#!/bin/bash
# Testar arbetsflödesverktygen (new-session, ship, end-session, pre-commit) i ett tillfälligt repo. Rör varken live eller det riktiga repot.
#   bash tests/git-workflow/test_workflow.sh
set -u
SRC="$(cd "$(dirname "$0")/../.." && pwd)"
T="$(mktemp -d "${TMPDIR:-/tmp}/mbp-wf-XXXXXX")"; trap 'rm -rf "$T"' EXIT
export SHIP_OFFLINE=1 GIT_AUTHOR_NAME=t GIT_AUTHOR_EMAIL=t@t GIT_COMMITTER_NAME=t GIT_COMMITTER_EMAIL=t@t
ok=0; bad=0
t() { if [ "$2" = 0 ]; then ok=$((ok+1)); echo "  ok   $1"; else bad=$((bad+1)); echo "  FEL  $1"; fi; }
fails() { "$@" >/dev/null 2>&1; [ $? -ne 0 ]; }

M="$T/mbp-portal"; mkdir -p "$M" && cd "$M" && git init -q -b main . && git config core.hooksPath .githooks
mkdir -p tools .githooks portal-frontend; cp "$SRC"/tools/{lib-git,new-session,end-session,ship,drift-check}.sh tools/; cp "$SRC/.githooks/pre-commit" .githooks/
printf 'node_modules\n.env.local\n' > .gitignore; echo hej > a.txt; touch portal-frontend/.env.local; mkdir portal-frontend/node_modules
cat > tools/dummy-deploy-ok.sh <<'X'
#!/bin/bash
[ "$1" = deploy ] && echo "dummy deploy kördes"; exit 0
X
cat > tools/dummy-deploy-fail.sh <<'X'
#!/bin/bash
exit 7
X
git add -A && git commit -qm bas

echo "== new-session"
tools/new-session.sh test1 >/dev/null; t "arbetsytan skapas" $([ -d "$T/mbp-test1" ] && echo 0 || echo 1)
t "gren feat/test1" $([ "$(git -C "$T/mbp-test1" rev-parse --abbrev-ref HEAD)" = feat/test1 ] && echo 0 || echo 1)
t ".env.local kopierad, node_modules länkad" $([ -f "$T/mbp-test1/portal-frontend/.env.local" ] && [ -L "$T/mbp-test1/portal-frontend/node_modules" ] && echo 0 || echo 1)
t "samma ämne två gånger vägras" $(fails tools/new-session.sh test1 && echo 0 || echo 1)
t "ogiltigt namn vägras" $(fails tools/new-session.sh "Bad Name" && echo 0 || echo 1)

echo "== ship: skydd"
cd "$M"; t "ship från main vägras" $(fails tools/ship.sh --no-deploy && echo 0 || echo 1)
cd "$T/mbp-test1"
t "inget att leverera vägras" $(fails tools/ship.sh --no-deploy && echo 0 || echo 1)
echo ändring >> a.txt
t "ocommitterat vägras" $(fails tools/ship.sh --no-deploy && echo 0 || echo 1)
git add -A && git commit -qm "ändring i test1"
t "deploy-skript saknas vägras" $(fails tools/ship.sh && echo 0 || echo 1)
t "misslyckad deploy slår inte ihop" $(fails tools/ship.sh tools/dummy-deploy-fail.sh && [ "$(git rev-parse main)" != "$(git rev-parse HEAD)" ] && echo 0 || echo 1)
printf '#!/bin/bash\necho "röd test"; exit 1\n' > tools/run-all-tests.sh; chmod +x tools/run-all-tests.sh; git add -A && git commit -qm "röd testkörning (tillfällig)"
H0="$(git rev-parse main)"
t "röda tester stoppar deploy före deploy-skriptet" $(OUT2="$(SHIP_OFFLINE=0 tools/ship.sh --skip-drift tools/dummy-deploy-ok.sh 2>&1)"; rc=$?; [ $rc != 0 ] && echo "$OUT2" | grep -q "testerna är röda" && ! echo "$OUT2" | grep -q "dummy deploy kördes" && [ "$(git rev-parse main)" = "$H0" ] && echo 0 || echo 1)
git rm -q -f tools/run-all-tests.sh && git commit -qm "ta bort tillfällig testkörning"
echo "x" > "$M/stray.txt"
t "smutsig main-yta vägras" $(fails tools/ship.sh --no-deploy && echo 0 || echo 1)
rm "$M/stray.txt"

echo "== ship: lås"
mkdir -p "$(cd "$(git rev-parse --git-common-dir)" && pwd)/ship.lock"; echo $$ > "$(cd "$(git rev-parse --git-common-dir)" && pwd)/ship.lock/pid"
t "pågående leverans (levande pid) vägras" $(fails tools/ship.sh --no-deploy && echo 0 || echo 1)
rm -rf "$(cd "$(git rev-parse --git-common-dir)" && pwd)/ship.lock"

echo "== ship: lyckad leverans med deploy"
OUT="$(tools/ship.sh tools/dummy-deploy-ok.sh 2>&1)"; rc=$?
t "ship lyckas (rc 0)" $([ $rc = 0 ] && echo 0 || { echo "$OUT"; echo 1; })
t "deploy-skriptet kördes" $(echo "$OUT" | grep -q "dummy deploy kördes" && echo 0 || echo 1)
t "main = grenen (fast-forward)" $([ "$(git -C "$M" rev-parse main)" = "$(git rev-parse HEAD)" ] && echo 0 || echo 1)
t "main-ytans fil uppdaterad" $(grep -q ändring "$M/a.txt" && echo 0 || echo 1)
t "live-tagg skapad" $([ -n "$(git -C "$M" tag -l 'live-*')" ] && echo 0 || echo 1)
t "låset släppt" $([ ! -d "$(cd "$(git rev-parse --git-common-dir)" && pwd)/ship.lock" ] && echo 0 || echo 1)

echo "== ship: main har flyttat sig"
tools/new-session.sh test2 >/dev/null; cd "$T/mbp-test2"; echo b > b.txt; git add -A; git commit -qm "test2"
cd "$T/mbp-test1"; echo c >> a.txt; git commit -qam "test1 igen"; tools/ship.sh --no-deploy >/dev/null 2>&1
cd "$T/mbp-test2"; t "gren som ligger efter main vägras" $(fails tools/ship.sh --no-deploy && echo 0 || echo 1)
git merge -q main -m "merge main"; t "efter merge av main går det" $(tools/ship.sh --no-deploy >/dev/null 2>&1 && echo 0 || echo 1)
t "--no-deploy skapar ingen ny tagg" $([ "$(git -C "$M" tag -l 'live-*' | wc -l | tr -d ' ')" = 1 ] && echo 0 || echo 1)

echo "== end-session"
cd "$M"; tools/new-session.sh test3 >/dev/null; cd "$T/mbp-test3"; echo z > z.txt; git add -A; git commit -qm z; cd "$M"
t "osammanslagen gren vägras" $(fails tools/end-session.sh test3 && echo 0 || echo 1)
t "levererad session städas" $(tools/end-session.sh test1 >/dev/null 2>&1 && [ ! -d "$T/mbp-test1" ] && ! git show-ref -q refs/heads/feat/test1 && echo 0 || echo 1)
t "node_modules-målet orört efter städning" $([ -d "$M/portal-frontend/node_modules" ] && echo 0 || echo 1)

echo "== pre-commit"
cd "$M"; git config core.hooksPath .githooks
K="sk_li""ve_abcdefghijklmnop1234"; echo "k = \"$K\"" > nyckel.php; git add nyckel.php; t "stripe live-nyckel spärras" $(fails git commit -qm x && echo 0 || echo 1); git reset -q; rm nyckel.php
mkdir -p .secrets; echo x > .secrets/a.txt; git add -f .secrets/a.txt; t "fil i .secrets spärras" $(fails git commit -qm x && echo 0 || echo 1); git reset -q; rm -rf .secrets
P="19850312""-1234"; echo "person $P" > p.txt; git add p.txt; t "personnummer spärras" $(fails git commit -qm x && echo 0 || echo 1); git reset -q; rm p.txt
P="19900101""-1234"; echo "test $P" > p.txt; git add p.txt; t "testpersonnummer släpps igenom" $(git commit -qm x >/dev/null 2>&1 && echo 0 || echo 1)

echo; echo "$ok ok, $bad fel"; [ $bad -eq 0 ]

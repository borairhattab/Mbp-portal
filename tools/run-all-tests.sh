#!/bin/bash
# Kör ALLA tester som finns i repot och stoppar (exit 1) om något är rött. Körs automatiskt av tools/ship.sh före varje deploy.
#   tools/run-all-tests.sh            alla
# Delarna:
#   1. PHP-tester på servern (tools/run-php-tests.sh: Provitalia, kassa, journal, kliniker, meddelanden, ekonomi m.fl.)
#   2. Gallringstestet (raderar patientuppgifter, går inte att ångra: ska alltid vara grönt)
#   3. Norska översättaren och att översättningsfilen stämmer med ordlistan
#   4. Arbetsflödesverktygen (ship, new-session, pre-commit) och att inget deploy-skript anropar /partner/* utan nyckel
#   5. Personalportalens "Att göra nu"-plan (kräver esbuild från main-ytans node_modules; hoppas över om det saknas)
# Inga tester rör live-data. Ny testmapp: lägg den i tools/run-php-tests.sh (PHP) eller här.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-git.sh 2>/dev/null
PHP="$(command -v php || echo /opt/homebrew/bin/php)"
FAILED=""; SKIPPED=""
run() { local name="$1"; shift; echo "== $name"; if "$@"; then echo "   -> grönt"; else echo "   -> RÖTT: $name"; FAILED="$FAILED\n  - $name"; fi; }
skip() { echo "== $1"; echo "   -> hoppas över: $2"; SKIPPED="$SKIPPED\n  - $1 ($2)"; }

run "PHP-tester på servern" bash tools/run-php-tests.sh
if [ -x "$PHP" ]; then run "Gallring" "$PHP" tests/gallring/test_gallring.php wordpress-plugin/mbp-portal-api/includes/gallring.php
else skip "Gallring" "php saknas på datorn"; fi
if [ -x "$PHP" ]; then run "Prisfiltret för norska besökare" "$PHP" tests/se-prisfilter/test_no_price_phrases.php
else skip "Prisfiltret för norska besökare" "php saknas på datorn"; fi
if command -v node >/dev/null 2>&1; then
  run "Norska översättaren" node tests/nb/test_nipt_nb.js
  run "Översättningsfilen stämmer med ordlistan" bash tests/nb/test_nb_gen_in_sync.sh
else skip "Norska översättaren" "node saknas"; fi
run "Arbetsflödesverktygen" bash tests/git-workflow/test_workflow.sh
run "Inga anrop utan nyckel mot /partner/" bash tests/git-workflow/test_no_partner_probes.sh
MAIN="$(main_dir 2>/dev/null)"; ESB="$MAIN/portal-frontend/node_modules/.bin/esbuild"
if [ -n "$MAIN" ] && [ -x "$ESB" ] && command -v node >/dev/null 2>&1; then
  TMP="$(mktemp -d)"; trap 'rm -rf "$TMP"' EXIT
  run "Att göra nu-planen (portalen)" bash -c "'$ESB' tests/portal-frontend/todo_plan.ts --bundle --platform=node --format=cjs --outfile='$TMP/todo_plan.cjs' --log-level=error && node '$TMP/todo_plan.cjs'"
else skip "Att göra nu-planen (portalen)" "esbuild saknas i main-ytans portal-frontend/node_modules"; fi

echo
[ -n "$SKIPPED" ] && printf "Hoppades över:$SKIPPED\n"
if [ -n "$FAILED" ]; then printf "RÖTT, följande tester misslyckades:$FAILED\n"; exit 1; fi
echo "ALLA TESTER GRÖNA"

#!/bin/bash
# Kör Provitalias PHP-tester på servern (datorn saknar PHP). Skickar bara pluginets filer och testerna
# till en tillfällig katalog, kör, och tar bort katalogen igen. Rör ingenting på sajten.
#   tools/run-php-tests.sh            alla tester
#   tools/run-php-tests.sh test_results.php   ett test
set -u
cd "$(dirname "$0")/.." || exit 2
KEY="$HOME/.ssh/mbp_portal"; HOST="minablodprover.se@ssh.simply.com"
T="${1:-}"
D="tmp-phptest-$$"
COPYFILE_DISABLE=1 tar cf - --exclude=data wordpress-plugin/mbp-portal-api wordpress-plugin/niptonline-checkout/includes wordpress-plugin/mbp-pnr-secure tests/checkout tests/provitalia tests/auto-messages tests/postnord-patient tests/dashboard tests/hd tests/niptonline-delivery tests/messages tests/telefonko tests/notiser tests/vivi tests/postnord-kit tests/package-change tests/marknad tests/klinik 2>/dev/null \
 | ssh -i "$KEY" -o BatchMode=yes -o ConnectTimeout=30 "$HOST" "mkdir -p $D && tar xf - -C $D 2>/dev/null && cd $D && rc=0; for f in tests/provitalia/test_*.php tests/auto-messages/test_*.php tests/postnord-patient/test_*.php tests/dashboard/test_*.php tests/hd/test_*.php tests/niptonline-delivery/test_*.php tests/messages/test_*.php tests/telefonko/test_*.php tests/notiser/test_*.php tests/vivi/test_*.php tests/postnord-kit/test_*.php tests/package-change/test_*.php tests/marknad/test_*.php tests/klinik/test_*.php tests/checkout/test_*.php; do [ -n '$T' ] && [ \"\$(basename \$f)\" != '$T' ] && continue; echo \"=== \$(basename \$f)\"; php \$f wordpress-plugin/mbp-portal-api 2>&1 | grep -v '^  ok' ; [ \${PIPESTATUS[0]} -ne 0 ] && rc=1; done; cd ..; rm -rf $D; exit \$rc"

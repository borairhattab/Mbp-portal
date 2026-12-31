#!/bin/bash
# Driftsättning: "avidentifieras" i policyns punkt 7, svenska och norska sajten. Kör i ordning:
#   1. tools/deploy-se-avidentifieras.sh  (svenska temat, en fil)
#   2. tools/deploy-no-theme.sh           (norska temat på no-ny)
#   tools/deploy-avidentifieras.sh check | deploy | rollback <tidsstämpel svenska> <backupmapp norska>
# Kör via tools/ship.sh. Misslyckas steg 2 ligger steg 1 kvar: återställ med deploy-se-avidentifieras.sh rollback <tidsstämpel>.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
MODE="${1:-check}"
case "$MODE" in
  check)    bash tools/deploy-se-avidentifieras.sh check && bash tools/deploy-no-theme.sh check ;;
  deploy)   bash tools/deploy-se-avidentifieras.sh deploy || exit $?
            bash tools/deploy-no-theme.sh deploy || { echo "STEG 2 MISSLYCKADES. Steg 1 (svenska temat) ligger kvar: återställ vid behov med tools/deploy-se-avidentifieras.sh rollback <tidsstämpeln ovan>"; exit 1; } ;;
  rollback) bash tools/deploy-no-theme.sh rollback "${3:?ange backupmapp för norska temat}"; bash tools/deploy-se-avidentifieras.sh rollback "${2:?ange tidsstämpel för svenska temat}" ;;
  *) echo "okänt läge: $MODE"; exit 2 ;;
esac

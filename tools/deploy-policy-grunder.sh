#!/bin/bash
# Driftsättning: rättsliga grunder, roller, köpvillkorens punkt 7 och 11 samt Begrensninger-sidan, svenska och norska sajten.
# Kör två skript i ordning så att live == grenen överallt:
#   1. tools/deploy-se-policy-grunder.sh   (svenska temat på niptonline.se)
#   2. tools/deploy-no-theme.sh            (norska temat på byggsajten no-ny; inga pluginändringar)
#
#   tools/deploy-policy-grunder.sh check | deploy | rollback <tidsstämpel svenska> <backupmapp norska>
# Kör via tools/ship.sh. Misslyckas steg 2 ligger steg 1 kvar: återställ med deploy-se-policy-grunder.sh rollback <tidsstämpel>.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
MODE="${1:-check}"
case "$MODE" in
  check)    bash tools/deploy-se-policy-grunder.sh check && bash tools/deploy-no-theme.sh check ;;
  deploy)   bash tools/deploy-se-policy-grunder.sh deploy || exit $?
            bash tools/deploy-no-theme.sh deploy || { echo "STEG 2 MISSLYCKADES. Steg 1 (svenska temat) ligger kvar: återställ vid behov med tools/deploy-se-policy-grunder.sh rollback <tidsstämpeln ovan>"; exit 1; } ;;
  rollback) bash tools/deploy-no-theme.sh rollback "${3:?ange backupmapp för norska temat}"; bash tools/deploy-se-policy-grunder.sh rollback "${2:?ange tidsstämpel för svenska temat}" ;;
  *) echo "okänt läge: $MODE"; exit 2 ;;
esac

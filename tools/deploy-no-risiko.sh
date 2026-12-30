#!/bin/bash
# Driftsättning: 'risiko' i stället för 'sannsynlighet' och rättad cookie-sida på den norska sajten.
# Kör två skript i ordning så att live == grenen på alla ställen (no-ny-kopian och det vanliga pluginet på niptonline.se):
#   1. tools/deploy-no-theme.sh   (tema och plugin i no-ny)
#   2. tools/deploy-no-tack-risiko.sh   (tack-no.php i det vanliga pluginet)
#
#   tools/deploy-no-risiko.sh check | deploy | rollback <backupmapp för temat> <backupmapp för tack-sidan>
# Kör via tools/ship.sh. Misslyckas steg 2 återställer det sig självt; steg 1 ligger då kvar (återställ med deploy-no-theme.sh rollback).
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
MODE="${1:-check}"
case "$MODE" in
  check)    bash tools/deploy-no-theme.sh check && bash tools/deploy-no-tack-risiko.sh check ;;
  deploy)   bash tools/deploy-no-theme.sh deploy || exit $?
            bash tools/deploy-no-tack-risiko.sh deploy || { echo "STEG 2 MISSLYCKADES. Steg 1 (tema/plugin i no-ny) ligger kvar: återställ vid behov med tools/deploy-no-theme.sh rollback <backupmappen ovan>"; exit 1; } ;;
  rollback) bash tools/deploy-no-tack-risiko.sh rollback "${3:?ange backupmapp för tack-sidan}"; bash tools/deploy-no-theme.sh rollback "${2:?ange backupmapp för temat}" ;;
  *) echo "okänt läge: $MODE"; exit 2 ;;
esac

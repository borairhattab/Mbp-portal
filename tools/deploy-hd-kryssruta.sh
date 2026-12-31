#!/bin/bash
# Driftsättning: hälsodeklarationens kryssruta (patientsidan, svenska och norska). Kör två skript i ordning så att live == grenen på alla ställen:
#   1. tools/deploy-no-theme.sh   (no-ny-kopian av pluginet och temat)
#   2. tools/deploy-hd-kryssruta-plugin.sh   (det vanliga pluginet på niptonline.se: includes/nipt-process.php och assets/nipt-nb.js)
#
#   tools/deploy-hd-kryssruta.sh check | deploy | rollback <backupmapp för temat/no-ny> <backupmapp för pluginet>
# Kör via tools/ship.sh. Misslyckas steg 2 återställer det sig självt; steg 1 ligger då kvar (återställ med deploy-no-theme.sh rollback).
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
MODE="${1:-check}"
case "$MODE" in
  check)    bash tools/deploy-no-theme.sh check && bash tools/deploy-hd-kryssruta-plugin.sh check ;;
  deploy)   bash tools/deploy-no-theme.sh deploy || exit $?
            bash tools/deploy-hd-kryssruta-plugin.sh deploy || { echo "STEG 2 MISSLYCKADES. Steg 1 (tema/plugin i no-ny) ligger kvar: återställ vid behov med tools/deploy-no-theme.sh rollback <backupmappen ovan>"; exit 1; } ;;
  rollback) bash tools/deploy-hd-kryssruta-plugin.sh rollback "${3:?ange backupmapp för plugin-filerna}"; bash tools/deploy-no-theme.sh rollback "${2:?ange backupmapp för temat}" ;;
  *) echo "okänt läge: $MODE"; exit 2 ;;
esac

#!/bin/bash
# LANSERINGEN i ett svep, så att live == grenen när ship.sh kontrollerar (annars stannar ship efter steg 1 och main uppdateras inte):
#   0. tools/deploy-no-theme.sh              norska temat till no-ny (hreflang nb-NO: det är så flytten känner igen den nya sajten)
#   1. tools/deploy-no-cutover.sh            norska sajten no-ny -> /no/, indexerbar, gamla dolda sidorna i papperskorgen
#   2. tools/deploy-se-norge-lansering.sh    flaggor, prisdöljning för norska IP, hreflang nb-NO, /ar/ bort
#   3. tools/deploy-se-fnr-bort.sh           ?fnr=1-undantaget bort på svenska kassan
#
#   NO_LAUNCH_CONFIRM=lansera tools/ship.sh tools/deploy-norge-lansering.sh
#   tools/deploy-norge-lansering.sh check
#   tools/deploy-norge-lansering.sh rollback <backupmapp cutover> <backupmapp lansering> <tidsstämpel fnr>
# Check kör bara steg 0, 1 och 3 (steg 2 vägrar före flytten, med flit). Varje steg har egen backup och egen automatisk återställning.
# Misslyckas steg 2 eller 3 ligger föregående steg kvar (sajterna fungerar, men inte alla delar är på plats): skriptet skriver ut exakt vad som gäller.
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
MODE="${1:-check}"
case "$MODE" in
  check)
    bash tools/deploy-no-theme.sh check && bash tools/deploy-no-cutover.sh check && bash tools/deploy-se-fnr-bort.sh check
    echo; echo "(Steg 2, tools/deploy-se-norge-lansering.sh, kontrolleras först efter flytten: det vägrar köra före den.)" ;;
  deploy)
    [ "${NO_LAUNCH_CONFIRM:-}" = "lansera" ] || { echo "STOPP: lanseringen kräver NO_LAUNCH_CONFIRM=lansera (ägarens uttryckliga OK). Inget har ändrats."; exit 1; }
    # Återupptagning: är flytten redan gjord (/no/ är den nya sajten och /no-ny/ finns inte) hoppas steg 0 och 1 över.
    if curl -s -m 30 "https://niptonline.se/no/?cb=$RANDOM$RANDOM" | grep -q 'hreflang="nb-NO"' && [ "$(curl -s -o /dev/null -m 20 -w '%{http_code}' https://niptonline.se/no-ny/)" = "404" ]; then
      echo "  (flytten är redan gjord: steg 0 och 1 hoppas över)"; B1="${NO_CUTOVER_BACKUP:-<backupmappen från flytten>}"
    else
      OUT0="$(mktemp)"; bash tools/deploy-no-theme.sh deploy 2>&1 | tee "$OUT0"; [ "${PIPESTATUS[0]}" = 0 ] || { echo "STEG 0 (norska temat till no-ny) MISSLYCKADES och återställdes av sitt skript. Inget annat har körts."; exit 1; }
      B0="$(grep -o 'mbp-backups/no-theme-[0-9-]*' "$OUT0" | tail -1)"
      curl -s -m 30 "https://niptonline.se/no-ny/?cb=$RANDOM$RANDOM" | grep -q 'hreflang="nb-NO"' || { echo "STOPP: no-ny visar inte hreflang nb-NO efter temauppladdningen. Flytten har inte startat. Temat kan backas: tools/deploy-no-theme.sh rollback $B0"; exit 1; }
      echo "  ok    no-ny har hreflang nb-NO (flytten kan känna igen den nya sajten)"
      OUT1="$(mktemp)"; bash tools/deploy-no-cutover.sh deploy 2>&1 | tee "$OUT1"; [ "${PIPESTATUS[0]}" = 0 ] || { echo "STEG 1 (flytten) MISSLYCKADES och återställdes av skriptet självt. Inget annat har körts."; exit 1; }
      B1="$(grep -o 'mbp-backups/no-cutover-[0-9-]*' "$OUT1" | tail -1)"
    fi
    OUT2="$(mktemp)"; bash tools/deploy-se-norge-lansering.sh deploy 2>&1 | tee "$OUT2"; [ "${PIPESTATUS[0]}" = 0 ] || { echo; echo "STEG 2 MISSLYCKADES (och återställdes av sitt eget skript). Norska sajten ligger KVAR på /no/ och fungerar, men flaggor/prisdöljning saknas och fnr-undantaget är kvar. Rätta och kör steg 2 och 3 för hand (se skripten), eller backa flytten: tools/deploy-no-cutover.sh rollback $B1"; exit 1; }
    B2="$(grep -o 'mbp-backups/se-norge-[0-9-]*' "$OUT2" | tail -1)"
    OUT3="$(mktemp)"; bash tools/deploy-se-fnr-bort.sh deploy 2>&1 | tee "$OUT3"; [ "${PIPESTATUS[0]}" = 0 ] || { echo; echo "STEG 3 MISSLYCKADES (och återställdes av sitt eget skript). Steg 1 och 2 ligger kvar och fungerar; ?fnr=1-undantaget finns kvar på svenska kassan. Kör tools/deploy-se-fnr-bort.sh deploy igen när felet rättats."; exit 1; }
    T3="$(grep -o 'rollback [0-9]\{8\}-[0-9]\{6\}' "$OUT3" | tail -1 | sed 's/rollback //')"
    rm -f "${OUT0:-}" "${OUT1:-}" "${OUT2:-}" "${OUT3:-}"
    echo; echo "LANSERINGEN KLAR. Återställ allt med: tools/deploy-norge-lansering.sh rollback $B1 $B2 $T3" ;;
  rollback)
    bash tools/deploy-se-fnr-bort.sh rollback "${4:?ange tidsstämpel för fnr-steget}"
    bash tools/deploy-se-norge-lansering.sh rollback "${3:?ange backupmapp för lanseringssteget}"
    bash tools/deploy-no-cutover.sh rollback "${2:?ange backupmapp för flytten}" ;;
  *) echo "okänt läge: $MODE"; exit 2 ;;
esac

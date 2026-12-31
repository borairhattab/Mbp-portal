#!/bin/bash
# Levererar en sessions arbete: (valfritt) deploy till live, sedan sammanslagning till main, tagg, server-markör och push.
#
#   tools/ship.sh <deploy-skript> [extra argument]   kör "<deploy-skript> deploy" och slår därefter ihop grenen i main
#   tools/ship.sh --no-deploy                        bara sammanslagning till main (docs, verktyg, tester: inget går ut på live)
#   --skip-drift                                     hoppa över kontrollen att live == main före deploy (undantag, loggas)
#   --skip-tests                                     hoppa över tools/run-all-tests.sh före deploy (undantag, loggas)
#
# Före deploy kontrolleras: egen gren (inte main), allt committat, grenen innehåller senaste main, main-ytan ren,
# inget annat deploy pågår (lås) och att live är identisk med main (ingen drift).
# Efter lyckad deploy kontrolleras att live == grenen; sedan fast-forward av main, tagg live-<datum-tid>,
# markör på servern (mbp-backups/DEPLOYED_COMMIT). Skriptet skriver ut push-kommandona för GitHub.
# Misslyckas deploy-skriptet slås ingenting ihop (skripten återställer själva).
# Provkörning utan server: SHIP_OFFLINE=1 (hoppar över drift-kontroll och markör).
set -u
cd "$(cd "$(dirname "$0")/.." && pwd)" || exit 2
. tools/lib-git.sh

NO_DEPLOY=0; SKIP_DRIFT=0; SKIP_TESTS=0; SCRIPT=""
while [ $# -gt 0 ]; do
  case "$1" in
    --no-deploy) NO_DEPLOY=1;;
    --skip-drift) SKIP_DRIFT=1;;
    --skip-tests) SKIP_TESTS=1;;
    *) SCRIPT="$1"; shift; break;;
  esac; shift
done
ARGS=("$@")
OFFLINE="${SHIP_OFFLINE:-0}"
[ "$NO_DEPLOY" = 1 ] && [ -n "$SCRIPT" ] && die "--no-deploy kan inte kombineras med ett deploy-skript"
[ "$NO_DEPLOY" = 0 ] && [ -z "$SCRIPT" ] && die "ange deploy-skript, eller --no-deploy. Exempel: tools/ship.sh tools/deploy-min-ändring.sh"
[ -n "$SCRIPT" ] && [ ! -f "$SCRIPT" ] && die "deploy-skriptet $SCRIPT finns inte"

echo "== Förkontroller"
BR="$(git rev-parse --abbrev-ref HEAD)"
[ "$BR" = "main" ] && die "du står på main. Jobba i en egen arbetsyta: tools/new-session.sh <ämne>"
[ "$BR" = "HEAD" ] && die "frånkopplad HEAD: stå på en gren"
[ "$(dirty_count .)" = "0" ] || die "ocommittade ändringar finns (git status). Deploy sker bara från committad kod: bygg, committa, kör sedan ship"
git merge-base --is-ancestor main HEAD || die "main har flyttat sig sedan grenen skapades. Kör: git merge main, testa om, och försök igen"
[ "$(git rev-parse HEAD)" != "$(git rev-parse main)" ] || die "grenen har inga commits utöver main: inget att leverera"
MAIN="$(main_dir)"; [ -n "$MAIN" ] || die "hittar inte main-ytan"
[ "$(dirty_count "$MAIN")" = "0" ] || die "main-ytan ($MAIN) har ocommittade ändringar. Den ska alltid vara ren: ta reda på vem som redigerat där"
[ "$(git -C "$MAIN" rev-parse --abbrev-ref HEAD)" = "main" ] || die "main-ytan står inte på main"
info "ok: gren $BR, ren, à jour med main, main-ytan ren"

LOCK="$(common_dir)/ship.lock"
if ! mkdir "$LOCK" 2>/dev/null; then
  PID="$(cat "$LOCK/pid" 2>/dev/null)"
  if [ -n "$PID" ] && kill -0 "$PID" 2>/dev/null; then die "en annan leverans pågår (pid $PID, gren $(cat "$LOCK/branch" 2>/dev/null)). Vänta tills den är klar"; fi
  rm -rf "$LOCK"; mkdir "$LOCK" || die "kunde inte ta låset"
fi
echo $$ > "$LOCK/pid"; echo "$BR" > "$LOCK/branch"
trap 'rm -rf "$LOCK"' EXIT
info "ok: låset taget"

if [ "$NO_DEPLOY" = 0 ] && [ "$OFFLINE" != 1 ]; then
  if [ "$SKIP_DRIFT" = 1 ]; then warn "kontrollen live == main hoppas över (--skip-drift)"
  else tools/drift-check.sh main || die "live är inte identisk med main (drift). Åtgärda först enligt tools/drift-check.sh"; fi
fi

if [ "$NO_DEPLOY" = 0 ]; then
  if [ "$SKIP_TESTS" = 1 ]; then warn "testerna hoppas över (--skip-tests)"
  elif [ "$OFFLINE" != 1 ]; then
    echo "== Tester (tools/run-all-tests.sh)"
    tools/run-all-tests.sh || die "testerna är röda. Rätta felet och försök igen (undantag: --skip-tests, säg till ägaren först)"
  fi
fi

if [ "$NO_DEPLOY" = 0 ]; then
  echo "== Deploy: $SCRIPT"
  bash "$SCRIPT" deploy "${ARGS[@]+"${ARGS[@]}"}"; RC=$?
  [ $RC -eq 0 ] || { echo; echo "Deploy-skriptet misslyckades (kod $RC). Ingenting slogs ihop med main. Skriptet ska ha återställt live själv: kontrollera."; exit $RC; }
  if [ "$OFFLINE" != 1 ]; then
    echo "== Kontroll: live == $BR"
    tools/drift-check.sh HEAD || { echo "Deployen gick igenom men live matchar inte grenen $BR. Main har INTE uppdaterats. Committa det som saknas (t.ex. dist/index.html) eller återställ, och kör: tools/ship.sh --no-deploy"; exit 3; }
  fi
fi

echo "== Sammanslagning till main"
git -C "$MAIN" merge --ff-only -q "$BR" || { echo "Kunde inte fast-forwarda main (main flyttade sig?)."; [ "$NO_DEPLOY" = 0 ] && echo "OBS: deployen är redan gjord. Merga main i grenen, och kör: tools/ship.sh --no-deploy"; exit 4; }
info "main = $(git -C "$MAIN" rev-parse --short main)"

if [ "$NO_DEPLOY" = 0 ]; then
  TAG="live-$(date +%Y%m%d-%H%M)"; n=1; while git rev-parse -q --verify "refs/tags/$TAG" >/dev/null; do n=$((n+1)); TAG="live-$(date +%Y%m%d-%H%M)-$n"; done
  git -C "$MAIN" tag -a "$TAG" -m "Live: $(basename "$SCRIPT") från $BR" main && info "tagg: $TAG"
  if [ "$OFFLINE" != 1 ]; then
    MARK="$(git -C "$MAIN" rev-parse main) $TAG $(date -u +%FT%TZ) $BR"
    ssh -i "$HOME/.ssh/mbp_portal" -o BatchMode=yes -o ConnectTimeout=15 minablodprover.se@ssh.simply.com "mkdir -p mbp-backups && echo '$MARK' > mbp-backups/DEPLOYED_COMMIT" 2>/dev/null \
      && info "server-markör skriven (mbp-backups/DEPLOYED_COMMIT)" || warn "kunde inte skriva server-markören (inte kritiskt)"
  fi
fi

# Push till GitHub görs INTE här: Claude Codes auto-läge blockerar pushar från sessioner och ägaren har beslutat att pusha manuellt.
# Skriptet skriver i stället ut de exakta kommandona att klistra in i Terminal.
echo
echo "KLART. Städa sessionen när du är färdig: tools/end-session.sh ${BR#feat/}"
if git remote | grep -q '^origin$'; then
  echo; echo "Pusha till GitHub (klistra in i Terminal):"
  echo "  cd \"$MAIN\" && git push origin main${TAG:+ && git push origin $TAG}"
fi

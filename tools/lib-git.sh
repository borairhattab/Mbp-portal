#!/bin/bash
# Gemensamma hjälpfunktioner för arbetsflödet (new-session, ship, end-session, drift-check, session-status).
# Sourcas, körs inte direkt. Se CLAUDE.md för reglerna.

die()  { echo "FEL: $*" >&2; exit 1; }
warn() { echo "VARNING: $*" >&2; }
info() { echo "  $*"; }

# Sökvägen till arbetsytan där main är utcheckad (main-ytan). Fungerar från vilken arbetsyta som helst.
main_dir() {
  git worktree list --porcelain 2>/dev/null | awk '/^worktree /{sub(/^worktree /,""); w=$0} /^branch refs\/heads\/main$/{print w}' | head -1
}

# Absolut sökväg till den delade .git-katalogen (samma för alla arbetsytor).
common_dir() { (cd "$(git rev-parse --git-common-dir)" && pwd); }

# Antal ocommittade rader (spårade ändringar + nya filer som inte är ignorerade) i en katalog.
dirty_count() { git -C "$1" status --porcelain 2>/dev/null | wc -l | tr -d ' '; }

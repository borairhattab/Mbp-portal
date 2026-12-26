#!/bin/bash
# Lokal stagingmiljö för niptonline-temat och pluginet. Allt körs på din Mac, inget rör live.
#
#   tools/stage-local.sh setup            ladda ner WordPress + SQLite-plugin till ~/.cache/mbp-stage (en gång)
#   tools/stage-local.sh start [se|no|nolite|dk] bygg (första gången) och starta på http://localhost:8767
#   tools/stage-local.sh stop             stäng servrarna som skriptet startat
#   tools/stage-local.sh status           visa vad som körs
#   tools/stage-local.sh check [marknad]  gå igenom alla sidor (HTTP-status, PHP-fel, vilka anrop mot låtsas-backenden)
#   tools/stage-local.sh reset [marknad]  radera den lokala kopian (byggs om vid nästa start). Rör bara .stage/
#
# Säkerhet (ska aldrig ändras utan att ägaren sagt det):
#  - WordPress får bara göra utgående anrop till localhost (WP_HTTP_BLOCK_EXTERNAL). Backenden är en
#    påhittad lokal server (tools/stage/mock-backend.js), aldrig minablodprover.se. Inga ordrar skapas.
#  - Cron, mejl, uppdateringar och Provio-synk är avstängda. Inga hemligheter används eller läses.
#  - Webbläsaren använder alltid port 8767 (låtsas-backenden är server-till-server på 8768).
#  - Servrar stoppas bara via sina egna PID-filer.
set -u
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PHP="${STAGE_PHP:-/opt/homebrew/opt/php@8.5/bin/php}"
NODE="$(command -v node || echo /usr/local/bin/node)"
CACHE="$HOME/.cache/mbp-stage"
S="$ROOT/.stage"
PORT=8767
MOCK_PORT=8768

die() { echo "FEL: $*" >&2; exit 1; }

theme_for() {
  case "$1" in
    se) echo niptonline ;;
    no) if [ -d "$ROOT/wordpress-theme/niptonline-no" ]; then echo niptonline-no; else echo niptonline; fi ;;  # utan norskt tema provas den norska kassan på det svenska temat
    nolite) echo niptonline-no ;;  # avskalade norska sajten (niptonline.se/no/): samma tema, bara urvalet av sidor, NIPTONLINE_LITE
    dk) echo niptonline-dk ;;
    *)  die "okänd marknad '$1' (se, no, nolite eller dk)" ;;
  esac
}

need_tools() {
  [ -x "$PHP" ] || die "hittar inte PHP på $PHP (installera: brew install php@8.5, eller sätt STAGE_PHP)"
  "$PHP" -m | grep -qi '^pdo_sqlite$' || die "PHP saknar pdo_sqlite"
  [ -x "$NODE" ] || die "hittar inte node"
}

cmd_setup() {
  mkdir -p "$CACHE/dl"
  cd "$CACHE/dl" || exit 1
  if [ ! -f wordpress-latest.zip ]; then
    echo "Laddar ner WordPress (wordpress.org/latest.zip) ..."
    curl -fsSL -o wordpress-latest.zip https://wordpress.org/latest.zip || die "nedladdning misslyckades"
    curl -fsSL -o wordpress-latest.zip.sha1 https://wordpress.org/latest.zip.sha1 || die "kunde inte hämta kontrollsumma"
  fi
  [ "$(shasum -a 1 wordpress-latest.zip | cut -d' ' -f1)" = "$(cat wordpress-latest.zip.sha1)" ] || die "kontrollsumman för WordPress stämmer inte, radera $CACHE/dl och försök igen"
  if [ ! -f sqlite-database-integration.zip ]; then
    echo "Laddar ner SQLite Database Integration (downloads.wordpress.org) ..."
    curl -fsSL -o sqlite-database-integration.zip https://downloads.wordpress.org/plugin/sqlite-database-integration.latest-stable.zip || die "nedladdning av pluginet misslyckades"
  fi
  if [ ! -d "$CACHE/core/wordpress" ]; then
    rm -rf "$CACHE/core"; mkdir -p "$CACHE/core"; unzip -q wordpress-latest.zip -d "$CACHE/core" || die "kunde inte packa upp WordPress"
  fi
  if [ ! -d "$CACHE/plugin/sqlite-database-integration" ]; then
    rm -rf "$CACHE/plugin"; mkdir -p "$CACHE/plugin"; unzip -q sqlite-database-integration.zip -d "$CACHE/plugin" || die "kunde inte packa upp pluginet"
  fi
  echo "Klart: WordPress $(grep -m1 'wp_version =' "$CACHE/core/wordpress/wp-includes/version.php" | cut -d"'" -f2) i $CACHE"
}

build_site() {
  local m="$1" theme site pass
  theme="$(theme_for "$m")"
  [ -d "$ROOT/wordpress-theme/$theme" ] || die "temat wordpress-theme/$theme finns inte än (marknaden '$m' kan inte byggas ännu)"
  [ -d "$CACHE/core/wordpress" ] && [ -d "$CACHE/plugin/sqlite-database-integration" ] || cmd_setup
  site="$S/$m"
  echo "Bygger lokal kopia för '$m' (tema $theme) ..."
  rm -rf "$site"; mkdir -p "$site"
  cp -R "$CACHE/core/wordpress" "$site/wp" || die "kunde inte kopiera WordPress"
  local W="$site/wp"
  mkdir -p "$W/wp-content/plugins" "$W/wp-content/themes" "$W/wp-content/mu-plugins" "$W/wp-content/database"
  cp -R "$CACHE/plugin/sqlite-database-integration" "$W/wp-content/plugins/"
  sed -e "s|{SQLITE_IMPLEMENTATION_FOLDER_PATH}|$W/wp-content/plugins/sqlite-database-integration|g" \
      -e "s|{SQLITE_PLUGIN}|sqlite-database-integration/load.php|g" \
      "$W/wp-content/plugins/sqlite-database-integration/db.copy" > "$W/wp-content/db.php"
  # Alltid mappnamnet "niptonline": pluginet och temat har sökvägen themes/niptonline/ hårdkodad.
  ln -s "$ROOT/wordpress-theme/$theme" "$W/wp-content/themes/niptonline"
  ln -s "$ROOT/wordpress-plugin/niptonline-checkout" "$W/wp-content/plugins/niptonline-checkout"
  for f in "$ROOT"/wordpress-plugin/mu-plugins-niptonline/*.php; do ln -s "$f" "$W/wp-content/mu-plugins/$(basename "$f")"; done
  salt() { LC_ALL=C tr -dc 'A-Za-z0-9' < /dev/urandom | head -c 64; }
  mkt_defs=""
  if [ "$m" = no ] || [ "$m" = nolite ]; then mkt_defs="define( 'NIPTCO_MARKET', 'NO' ); define( 'NIPTCO_STROMSTAD_ADDRESS', 'Teststrand 1, 452 30 Strömstad' );"; fi
  if [ "$m" = nolite ]; then mkt_defs="$mkt_defs define( 'NIPTONLINE_LITE', true );"; fi
  cat > "$W/wp-config.php" <<PHPCFG
<?php
// Lokal stagingkopia (skapad av tools/stage-local.sh). Inga riktiga hemligheter här.
define( 'DB_NAME', 'stage' ); define( 'DB_USER', '' ); define( 'DB_PASSWORD', '' ); define( 'DB_HOST', 'localhost' );
define( 'DB_CHARSET', 'utf8' ); define( 'DB_COLLATE', '' );
define( 'AUTH_KEY', '$(salt)' ); define( 'SECURE_AUTH_KEY', '$(salt)' ); define( 'LOGGED_IN_KEY', '$(salt)' ); define( 'NONCE_KEY', '$(salt)' );
define( 'AUTH_SALT', '$(salt)' ); define( 'SECURE_AUTH_SALT', '$(salt)' ); define( 'LOGGED_IN_SALT', '$(salt)' ); define( 'NONCE_SALT', '$(salt)' );
\$table_prefix = 'wp_';
define( 'WP_HOME', 'http://localhost:$PORT' ); define( 'WP_SITEURL', 'http://localhost:$PORT' );
define( 'WP_ENVIRONMENT_TYPE', 'local' );
define( 'WP_DEBUG', true ); define( 'WP_DEBUG_LOG', '$site/php-debug.log' ); define( 'WP_DEBUG_DISPLAY', false );
// Säkerhet: bara anrop till localhost, ingen cron, inga uppdateringar, ingen Provio-mejl/cache.
define( 'WP_HTTP_BLOCK_EXTERNAL', true ); define( 'WP_ACCESSIBLE_HOSTS', 'localhost,127.0.0.1' );
define( 'DISABLE_WP_CRON', true ); define( 'AUTOMATIC_UPDATER_DISABLED', true ); define( 'WP_AUTO_UPDATE_CORE', false );
define( 'DISALLOW_FILE_MODS', true );
define( 'NIPTCO_BACKEND_BASE', 'http://127.0.0.1:$MOCK_PORT' );
${mkt_defs}
define( 'NIPT_PROVIO_NOMAIL', true ); define( 'NIPT_PROVIO_NOFLUSH', true );
if ( ! defined( 'ABSPATH' ) ) define( 'ABSPATH', __DIR__ . '/' );
require_once ABSPATH . 'wp-settings.php';
PHPCFG
  pass="$(LC_ALL=C tr -dc 'A-Za-z0-9' < /dev/urandom | head -c 20)"
  printf 'Lokal admin (bara staging): användare stageadmin, lösenord %s\nLogga in på http://localhost:%s/wp-login.php\n' "$pass" "$PORT" > "$site/admin-login.txt"
  chmod 600 "$site/admin-login.txt"
  "$PHP" -d display_errors=1 "$ROOT/tools/stage/install.php" "$W" niptonline "$pass" || die "WordPress-installationen misslyckades"
  if [ "$m" = nolite ]; then
    "$PHP" -d display_errors=1 "$ROOT/tools/no-install/seed-pages.php" "$W" || die "kunde inte skapa sidorna (nolite)"
  else
    "$PHP" -d display_errors=1 "$ROOT/tools/stage/seed.php" "$W" "$ROOT/wordpress-theme/$theme" || die "kunde inte skapa sidorna"
  fi
  touch "$site/.ready"
  echo "Klart. Lokal admin-inloggning finns i $site/admin-login.txt"
}

pid_alive() { [ -f "$1" ] && kill -0 "$(cat "$1")" 2>/dev/null; }

cmd_start() {
  need_tools
  local m="${1:-se}"; theme_for "$m" >/dev/null
  mkdir -p "$S/run"
  if pid_alive "$S/run/php.pid"; then die "stagingservern körs redan (marknad: $(cat "$S/run/market" 2>/dev/null)). Kör 'tools/stage-local.sh stop' först."; fi
  if lsof -nP -iTCP:$PORT -sTCP:LISTEN >/dev/null 2>&1; then die "port $PORT används redan av något annat. Stoppa det först (jag stänger inget som inte är mitt)."; fi
  [ -f "$S/$m/.ready" ] || build_site "$m"
  : > "$S/mock.log"
  if ! pid_alive "$S/run/mock.pid"; then
    nohup "$NODE" "$ROOT/tools/stage/mock-backend.js" $MOCK_PORT "$S/mock.log" > "$S/mock.out" 2>&1 &
    echo $! > "$S/run/mock.pid"
  fi
  : > "$S/php-server.log"; : > "$S/$m/php-error.log"; : > "$S/$m/php-debug.log"
  PHP_CLI_SERVER_WORKERS=4 nohup "$PHP" -d memory_limit=512M -d display_errors=0 -d log_errors=1 -d error_log="$S/$m/php-error.log" \
    -S "localhost:$PORT" -t "$S/$m/wp" "$ROOT/tools/stage/router.php" > "$S/php-server.log" 2>&1 &
  echo $! > "$S/run/php.pid"
  echo "$m" > "$S/run/market"
  for i in 1 2 3 4 5 6 7 8 9 10; do
    curl -s -o /dev/null --max-time 5 "http://localhost:$PORT/" && break; sleep 1
  done
  echo "Staging '$m' körs på http://localhost:$PORT  (låtsas-backend på 127.0.0.1:$MOCK_PORT)"
  echo "Stäng med: tools/stage-local.sh stop"
}

cmd_stop() {
  local any=0 pid kids
  for n in php mock; do
    if pid_alive "$S/run/$n.pid"; then
      pid="$(cat "$S/run/$n.pid")"
      kids="$(pgrep -P "$pid" 2>/dev/null)"   # PHP-serverns arbetarprocesser (våra egna barn)
      kill "$pid" $kids 2>/dev/null; any=1; echo "stoppade $n (pid $pid)"
    fi
    rm -f "$S/run/$n.pid"
  done
  rm -f "$S/run/market"
  [ $any -eq 1 ] || echo "inget körde"
}

cmd_status() {
  for n in php mock; do
    if pid_alive "$S/run/$n.pid"; then echo "$n: körs (pid $(cat "$S/run/$n.pid"))"; else echo "$n: körs inte"; fi
  done
  [ -f "$S/run/market" ] && echo "marknad: $(cat "$S/run/market")  http://localhost:$PORT"
}

cmd_check() {
  local m="${1:-$(cat "$S/run/market" 2>/dev/null || echo se)}"
  pid_alive "$S/run/php.pid" || die "stagingservern körs inte (starta med: tools/stage-local.sh start $m)"
  [ -f "$S/$m/pages.txt" ] || die "ingen sidlista för '$m'"
  local ok=0 bad=0 slug code
  : > "$S/$m/check-failures.txt"
  : > "$S/$m/links.txt"
  while IFS= read -r slug; do
    code="$(curl -s -o "$S/run/body.html" -w '%{http_code}' --max-time 30 "http://localhost:$PORT/${slug:+$slug/}")"
    # nipt-process och avslojande svarar 200 men är fristående sidor; kassa/tack likaså.
    if [ "$code" = "200" ]; then ok=$((ok+1)); else bad=$((bad+1)); echo "  $code  /${slug}" | tee -a "$S/$m/check-failures.txt"; fi
    # Interna länkar på sidan (utan filer, API och WordPress egna adresser), för kontroll av döda länkar.
    grep -oE "href=\"http://localhost:$PORT/[^\"#?]*" "$S/run/body.html" | sed "s|^href=\"http://localhost:$PORT||" \
      | grep -vE '^/(wp-|xmlrpc|feed|comments)|\.[a-z0-9]{2,5}$' | sed "s|\$| /$slug|" >> "$S/$m/links.txt"
  done < "$S/$m/pages.txt"
  rm -f "$S/run/body.html"
  echo "Sidor: $ok ok, $bad med fel av $((ok+bad))"
  local dead=0 link from
  while read -r link; do
    code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 30 "http://localhost:$PORT$link")"
    case "$code" in
      200|301|302) ;;
      *) dead=$((dead+1)); from="$(awk -v l="$link" '$1==l{n++} END{print n+0}' "$S/$m/links.txt")"
         echo "  död länk $code  $link  (på $from sidor)" | tee -a "$S/$m/check-failures.txt" ;;
    esac
  done < <(cut -d' ' -f1 "$S/$m/links.txt" | sort -u)
  echo "Döda interna länkar: $dead"
  local perr=0
  [ -f "$S/$m/php-error.log" ] && perr="$(grep -ciE 'fatal|warning|notice|deprecated|parse error' "$S/$m/php-error.log")"
  [ -f "$S/$m/php-debug.log" ] && perr=$((perr + $(grep -ciE 'fatal|warning|notice|deprecated|parse error' "$S/$m/php-debug.log")))
  echo "PHP-varningar/fel i loggarna: $perr  ($S/$m/php-error.log, php-debug.log)"
  echo "Anrop mot låtsas-backenden (antal per sökväg):"
  sort "$S/mock.log" 2>/dev/null | awk '{print $2" "$3}' | sort | uniq -c | sort -rn | sed 's/^/  /'
  [ "$bad" -eq 0 ] && [ "$dead" -eq 0 ]
}

cmd_reset() {
  local m="${1:-se}"; theme_for "$m" >/dev/null
  pid_alive "$S/run/php.pid" && die "stoppa servern först (tools/stage-local.sh stop)"
  [ -d "$S/$m" ] || { echo "inget att radera för '$m'"; exit 0; }
  rm -rf "$S/$m"; echo "raderade $S/$m (bara den lokala kopian)"
}

case "${1:-}" in
  setup)  cmd_setup ;;
  start)  cmd_start "${2:-se}" ;;
  stop)   cmd_stop ;;
  status) cmd_status ;;
  check)  cmd_check "${2:-}" ;;
  reset)  cmd_reset "${2:-se}" ;;
  *) sed -n '2,12p' "$0" | sed 's/^# \{0,1\}//'; exit 1 ;;
esac

#!/bin/bash
# Körs PÅ SERVERN av tools/deploy-no-cutover.sh (via ssh, från hemkatalogen). Flyttar den norska sajten från public_html/no-ny till public_html/no.
#   remote-cutover.sh cutover <backupmapp>   flytta, byt adresser, slå på sökmotorer, lägg gamla dolda sidorna 109-111 i papperskorgen
#   remote-cutover.sh cutback <backupmapp>   återställ allt från backupmappen (mapp, filer, tabeller, sidstatus)
# Rör bara: mappen no-ny/no (markör .mbp-no-install krävs), tabeller med prefixet no_, och status på sidorna 109-111 i den svenska installationen.
set -eu
MODE="${1:?läge}"; BK="${2:?backupmapp}"
ROOT=public_html; OLD=no-ny; NEW=no
URL_OLD='https://niptonline.se/no-ny'; URL_NEW='https://niptonline.se/no'
step() { echo "STEG: $*"; }
die()  { echo "FEL: $*" >&2; exit 1; }
MAIN() { wp --path="$ROOT" --skip-plugins --skip-themes "$@"; }

if [ "$MODE" = "cutover" ]; then
  [ -f "$ROOT/$OLD/.mbp-no-install" ] || die "markör saknas i $ROOT/$OLD"
  [ ! -e "$ROOT/$NEW" ] || die "$ROOT/$NEW finns redan"
  mkdir -p "$BK"
  step "backup av konfiguration, tabeller och sidstatus"
  cp -p "$ROOT/$OLD/wp-config.php" "$BK/wp-config.php"; cp -p "$ROOT/$OLD/.htaccess" "$BK/.htaccess"
  TABLES="$(wp --path="$ROOT/$OLD" --skip-plugins --skip-themes db tables --all-tables-with-prefix --format=csv)"
  case "$TABLES" in no_*) ;; *) die "oväntad tabelllista: ${TABLES:0:60}";; esac
  wp --path="$ROOT/$OLD" --skip-plugins --skip-themes db export "$BK/no-tables.sql" --tables="$TABLES" >/dev/null
  [ -s "$BK/no-tables.sql" ] || die "databasexporten blev tom"
  : > "$BK/main-pages.txt"
  for id in 109 110 111; do echo "$id:$(MAIN post get $id --field=post_status)" >> "$BK/main-pages.txt"; done
  step "flyttar mappen $OLD -> $NEW"
  mv "$ROOT/$OLD" "$ROOT/$NEW"
  step "byter adress i wp-config.php och .htaccess"
  sed "s#niptonline\.se/no-ny#niptonline.se/no#g" "$ROOT/$NEW/wp-config.php" > "$ROOT/$NEW/wp-config.php.ny" && chmod 640 "$ROOT/$NEW/wp-config.php.ny" && mv "$ROOT/$NEW/wp-config.php.ny" "$ROOT/$NEW/wp-config.php"
  grep -q "$URL_NEW'" "$ROOT/$NEW/wp-config.php" || die "wp-config.php fick inte nya adressen"
  sed "s#/no-ny/#/no/#g" "$ROOT/$NEW/.htaccess" > "$ROOT/$NEW/.htaccess.ny" && chmod 644 "$ROOT/$NEW/.htaccess.ny" && mv "$ROOT/$NEW/.htaccess.ny" "$ROOT/$NEW/.htaccess"
  grep -q "RewriteBase /no/" "$ROOT/$NEW/.htaccess" || die ".htaccess fick inte nya sökvägen"
  php -l "$ROOT/$NEW/wp-config.php" >/dev/null || die "wp-config.php har syntaxfel"
  step "byter adress i databasen (bara no_-tabeller)"
  wp --path="$ROOT/$NEW" --skip-plugins --skip-themes search-replace "$URL_OLD" "$URL_NEW" --all-tables-with-prefix --precise --quiet
  wp --path="$ROOT/$NEW" --skip-plugins --skip-themes search-replace 'https:\/\/niptonline.se\/no-ny' 'https:\/\/niptonline.se\/no' --all-tables-with-prefix --precise --quiet
  [ "$(wp --path="$ROOT/$NEW" --skip-plugins --skip-themes option get home)" = "$URL_NEW" ] || die "home är inte $URL_NEW efter byte"
  [ "$(wp --path="$ROOT/$NEW" --skip-plugins --skip-themes option get siteurl)" = "$URL_NEW" ] || die "siteurl är inte $URL_NEW efter byte"
  step "släpper in sökmotorerna (blog_public=1) och uppdaterar rewrite-reglerna"
  wp --path="$ROOT/$NEW" --skip-plugins --skip-themes option update blog_public 1 >/dev/null
  wp --path="$ROOT/$NEW" rewrite flush >/dev/null 2>&1 || true
  step "gamla dolda sidorna 109-111 i den svenska installationen -> papperskorgen"
  for id in 111 110 109; do MAIN post delete $id >/dev/null; done
  echo "klart"
elif [ "$MODE" = "cutback" ]; then
  [ -d "$BK" ] && [ -f "$BK/no-tables.sql" ] || die "backupmappen $BK saknas eller är ofullständig"
  if [ -d "$ROOT/$NEW" ]; then
    [ -f "$ROOT/$NEW/.mbp-no-install" ] || die "$ROOT/$NEW saknar markör (rör inte)"
    [ ! -e "$ROOT/$OLD" ] || die "$ROOT/$OLD finns redan"
    step "flyttar tillbaka $NEW -> $OLD"; mv "$ROOT/$NEW" "$ROOT/$OLD"
  fi
  [ -f "$ROOT/$OLD/.mbp-no-install" ] || die "ingen $OLD-mapp med markör att återställa"
  step "återställer konfiguration och tabeller"
  cp -p "$BK/wp-config.php" "$ROOT/$OLD/wp-config.php"; cp -p "$BK/.htaccess" "$ROOT/$OLD/.htaccess"
  wp --path="$ROOT/$OLD" --skip-plugins --skip-themes db import "$BK/no-tables.sql" >/dev/null
  wp --path="$ROOT/$OLD" rewrite flush >/dev/null 2>&1 || true
  step "återställer sidstatus 109-111"
  while IFS=: read -r id st; do [ -n "$id" ] && MAIN post update "$id" --post_status="$st" >/dev/null; done < "$BK/main-pages.txt"
  echo "klart"
else
  die "okänt läge $MODE"
fi

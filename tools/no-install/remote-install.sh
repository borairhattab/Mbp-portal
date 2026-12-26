#!/bin/bash
# Körs PÅ SERVERN av tools/deploy-no-install.sh (via ssh). Skapar den avskalade norska sajten som en egen WordPress
# i mappen $ROOT/$NEWDIR (standard public_html/no-ny) på samma webbhotell som niptonline.se.
#
# Rör ingenting utanför den nya mappen och tabeller med prefixet $PREFIX. Läser (kopierar) bara från den befintliga installationen:
#   - WordPress-kärnfiler (samma version som körs)
#   - databasuppgifter, Stripe-publishable key och Provio-nyckel ur wp-config.php (skrivs aldrig ut)
#   - Provio-synkad kliniklista (två rader ur options-tabellen)
#   - Complianz-pluginet (kopieras men aktiveras INTE: ägaren ställer in det i admin)
# Admin-lösenordet är slumpat, används en gång och sparas ingenstans. Ägaren sätter sitt eget lösenord direkt efteråt.
#
# Miljövariabler (sätts av deploy-skriptet; standardvärden finns för provkörning):
#   ROOT NEWDIR PREFIX SITEURL BUNDLE (tar.gz med wp-content/themes/niptonline + wp-content/plugins/niptonline-checkout) SEED (seed-pages.php)
#   ADMIN_USER ADMIN_EMAIL STROMSTAD_ADDRESS
set -eu
ROOT="${ROOT:-public_html}"; NEWDIR="${NEWDIR:-no-ny}"; PREFIX="${PREFIX:-no_}"
SITEURL="${SITEURL:?SITEURL saknas}"; BUNDLE="${BUNDLE:?BUNDLE saknas}"; SEED="${SEED:?SEED saknas}"
ADMIN_USER="${ADMIN_USER:-nositeadmin}"; ADMIN_EMAIL="${ADMIN_EMAIL:-info@niptonline.se}"
STROMSTAD_ADDRESS="${STROMSTAD_ADDRESS:-Östra Klevgatan 7, 452 30 Strömstad}"
D="$ROOT/$NEWDIR"
step() { echo "STEG: $*"; }
die()  { echo "FEL: $*" >&2; exit "${2:-1}"; }
MAINWP() { wp --path="$ROOT" --skip-plugins --skip-themes "$@"; }
NEWWP()  { wp --path="$D" --skip-plugins --skip-themes "$@"; }

[ -f "$ROOT/wp-config.php" ] || die "hittar inte $ROOT/wp-config.php"
[ ! -e "$D" ] || die "$D finns redan (avbryter, inget ändrat)" 10
[ -f "$BUNDLE" ] && [ -f "$SEED" ] || die "bundle eller seed-skript saknas"
MAINPREFIX="$(MAINWP config get table_prefix 2>/dev/null | tail -1)"
[ -n "$MAINPREFIX" ] && [ "$MAINPREFIX" != "$PREFIX" ] || die "oväntat tabellprefix ($MAINPREFIX / $PREFIX)"

step "skapar $D"
mkdir "$D"
printf 'Skapad av tools/deploy-no-install.sh %s. Bara mappar och tabeller med prefixet %s skapade av skriptet raderas vid återställning.\n' "$(date '+%F %T')" "$PREFIX" > "$D/.mbp-no-install"

step "kopierar WordPress-kärnfiler"
for f in wp-admin wp-includes index.php license.txt readme.html wp-activate.php wp-blog-header.php wp-comments-post.php wp-cron.php \
         wp-links-opml.php wp-load.php wp-login.php wp-mail.php wp-settings.php wp-signup.php wp-trackback.php xmlrpc.php; do
  [ -e "$ROOT/$f" ] || die "kärnfil saknas i den befintliga installationen: $f"
  cp -a "$ROOT/$f" "$D/"
done
mkdir -p "$D/wp-content/themes" "$D/wp-content/plugins" "$D/wp-content/mu-plugins" "$D/wp-content/uploads"
for x in "$D/wp-content" "$D/wp-content/themes" "$D/wp-content/plugins"; do printf '<?php\n// Silence is golden.\n' > "$x/index.php"; done

step "packar upp tema och plugin"
tar xzf "$BUNDLE" -C "$D"
[ -f "$D/wp-content/themes/niptonline/functions.php" ] || die "temat saknas efter uppackning"
[ -f "$D/wp-content/plugins/niptonline-checkout/niptonline-checkout.php" ] || die "pluginet saknas efter uppackning"
if [ -d "$ROOT/wp-content/plugins/complianz-gdpr" ]; then
  cp -a "$ROOT/wp-content/plugins/complianz-gdpr" "$D/wp-content/plugins/"
  echo "  Complianz kopierat (inte aktiverat)"
fi

step "skriver wp-config.php (hemligheter kopieras, skrivs inte ut)"
salt() { openssl rand -base64 90 | tr -dc 'A-Za-z0-9' | head -c 64; }
COPYLINES="$(grep -E "^[[:space:]]*define\([[:space:]]*'(DB_NAME|DB_USER|DB_PASSWORD|DB_HOST|DB_CHARSET|DB_COLLATE|NIPTCO_STRIPE_PK|NIPTCO_PROVIO_API_KEY)'" "$ROOT/wp-config.php" || true)"
[ "$(printf '%s\n' "$COPYLINES" | grep -c .)" = "8" ] || die "väntade 8 konfigurationsrader i $ROOT/wp-config.php, hittade $(printf '%s\n' "$COPYLINES" | grep -c .)"
{
  echo '<?php'
  echo "// Norska sajten (egen WordPress, eget tabellprefix). Skapad av tools/deploy-no-install.sh."
  printf '%s\n' "$COPYLINES"
  for k in AUTH_KEY SECURE_AUTH_KEY LOGGED_IN_KEY NONCE_KEY AUTH_SALT SECURE_AUTH_SALT LOGGED_IN_SALT NONCE_SALT; do echo "define( '$k', '$(salt)' );"; done
  echo "\$table_prefix = '$PREFIX';"
  echo "define( 'WP_HOME', '$SITEURL' ); define( 'WP_SITEURL', '$SITEURL' );"
  echo "define( 'NIPTCO_MARKET', 'NO' ); define( 'NIPTONLINE_LITE', true );"
  echo "define( 'NIPTCO_STROMSTAD_ADDRESS', '$STROMSTAD_ADDRESS' );"
  echo "define( 'WP_DEBUG', false ); define( 'WP_MEMORY_LIMIT', '256M' ); define( 'WP_POST_REVISIONS', 5 );"
  echo "define( 'WP_AUTO_UPDATE_CORE', false ); define( 'DISALLOW_FILE_EDIT', true );"
  echo "if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', __DIR__ . '/' ); }"
  echo "require_once ABSPATH . 'wp-settings.php';"
} > "$D/wp-config.php"
chmod 640 "$D/wp-config.php"
php -l "$D/wp-config.php" >/dev/null || die "wp-config.php har syntaxfel"

step "skriver .htaccess (egen omskrivning i undermappen)"
cat > "$D/.htaccess" <<HT
# BEGIN WordPress
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
RewriteBase /$NEWDIR/
RewriteRule ^index\.php\$ - [L]
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule . /$NEWDIR/index.php [L]
</IfModule>
# END WordPress
HT

step "installerar WordPress (slumpat engångslösenord, sparas inte)"
PASS="$(openssl rand -base64 48 | tr -dc 'A-Za-z0-9' | head -c 28)"
NEWWP core install --url="$SITEURL" --title="NiptOnline" --admin_user="$ADMIN_USER" --admin_password="$PASS" --admin_email="$ADMIN_EMAIL" --skip-email >/dev/null
unset PASS
NEWWP user list --field=user_login | grep -qx "$ADMIN_USER" || die "adminanvändaren skapades inte"

step "aktiverar tema och plugin, skapar sidorna"
NEWWP theme activate niptonline >/dev/null
NEWWP plugin activate niptonline-checkout >/dev/null
wp --path="$D" --skip-plugins --skip-themes eval-file "$SEED"
NEWWP option update blogdescription "NIPT for gravide i Norge" >/dev/null
NEWWP option update default_comment_status closed >/dev/null
wp --path="$D" rewrite flush >/dev/null 2>&1 || true  # utan --skip-plugins: pluginets egna rutter ska med

step "kopierar den Provio-synkade kliniklistan (två rader)"
NEWWP db query "INSERT IGNORE INTO ${PREFIX}options (option_name, option_value, autoload) SELECT option_name, option_value, 'no' FROM ${MAINPREFIX}options WHERE option_name IN ('niptonline_provio_data','niptonline_provio_data_status')"
NEWWP option get niptonline_provio_data --format=json 2>/dev/null | head -c 80 | grep -q . && echo "  kliniklistan finns i den nya installationen" || echo "  OBS: ingen kliniklista kopierades (temats reservlista gäller)"

step "klart"
echo "Installerat i $D ($SITEURL). Sajten är noindex. Aktivera Complianz och sätt admin-lösenordet i nästa steg."

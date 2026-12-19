<?php
/**
 * Installerar WordPress i en lokal stagingkopia (körs av tools/stage-local.sh, bara via PHP CLI).
 *   php install.php <wp-katalog> <tema-mapp> <admin-lösenord>
 * Ingen nätverksåtkomst behövs. Ändrar bara den lokala SQLite-databasen i .stage/.
 */
if ( PHP_SAPI !== 'cli' ) exit( 1 );
[ , $stage_dir, $stage_theme, $stage_pass ] = $argv + [ null, '', '', '' ];
if ( ! is_file( $stage_dir . '/wp-load.php' ) || $stage_theme === '' || $stage_pass === '' ) { fwrite( STDERR, "användning: install.php <wp-katalog> <tema> <lösenord>\n" ); exit( 2 ); }

$_SERVER['HTTP_HOST']   = 'localhost:8767';
$_SERVER['SERVER_NAME'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REQUEST_METHOD'] = 'GET';
define( 'WP_INSTALLING', true );
require $stage_dir . '/wp-load.php';
require ABSPATH . 'wp-admin/includes/upgrade.php';

if ( ! is_blog_installed() ) {
	wp_install( 'Staging', 'stageadmin', 'stage@localhost.invalid', false, '', $stage_pass );
	echo "WordPress installerat\n";
}

update_option( 'permalink_structure', '/%postname%/' );
update_option( 'blog_public', '0' );
update_option( 'timezone_string', 'Europe/Stockholm' );
switch_theme( $stage_theme );
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$r = activate_plugin( 'niptonline-checkout/niptonline-checkout.php', '', false, true );
if ( is_wp_error( $r ) ) { fwrite( STDERR, 'Kunde inte aktivera niptonline-checkout: ' . $r->get_error_message() . "\n" ); exit( 3 ); }
global $wp_rewrite;
$wp_rewrite->set_permalink_structure( '/%postname%/' );
$wp_rewrite->flush_rules( false );
echo "Tema '$stage_theme' och plugin niptonline-checkout aktiverade\n";

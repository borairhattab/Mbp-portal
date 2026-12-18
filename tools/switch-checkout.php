<?php
/**
 * Byter mellan gamla och nya kassan i ett steg. Gamla delar stängs av, inget raderas.
 *
 *   wp eval-file switch-checkout.php status   visar läget, ändrar inget
 *   wp eval-file switch-checkout.php on       nya kassan (mbp-site) på
 *   wp eval-file switch-checkout.php off      tillbaka till de gamla delarna
 *
 * Testmiljön kör samma fil via en tillfällig mu-plugin, med $args satt.
 */

defined( 'ABSPATH' ) || exit;

require_once ABSPATH . 'wp-admin/includes/plugin.php';

$mode = $args[0] ?? 'status';
if ( ! in_array( $mode, [ 'status', 'on', 'off' ], true ) ) {
	echo "Okänt läge: $mode (status, on eller off)\n";
	return;
}

$new_plugin  = 'mbp-site/mbp-site.php';
// mu-plugins/mbp-checkout-clickfix.php ligger under plugins/ och är alltså ett vanligt plugin.
$old_plugins = [ 'mbp-pnr-secure/mbp-pnr-secure.php', 'mbp-tack-giddir/mbp-tack-giddir.php', 'mu-plugins/mbp-checkout-clickfix.php' ];
$old_mu      = WPMU_PLUGIN_DIR . '/mbp-log-test.php';
$snippets    = [ 25, 26, 28 ];        // anteckningsfältets text, varukorgens utseende, personnummerfält
$css_js      = [ 416, 417, 368 ];     // kassautseende, personnummerkontroll i webbläsaren, "Layout woo"

if ( $mode === 'on' ) {
	if ( ! file_exists( WP_PLUGIN_DIR . "/$new_plugin" ) ) {
		echo "Avbryter: $new_plugin finns inte på plats.\n";
		return;
	}
	$result = activate_plugin( $new_plugin );
	if ( is_wp_error( $result ) ) {
		echo 'Avbryter: ' . $result->get_error_message() . "\n";
		return;
	}
}

if ( $mode !== 'status' ) {
	$on = $mode === 'on';

	foreach ( $old_plugins as $plugin ) {
		if ( ! file_exists( WP_PLUGIN_DIR . "/$plugin" ) ) continue;
		$on ? deactivate_plugins( $plugin ) : activate_plugin( $plugin );
	}
	if ( $on && file_exists( $old_mu ) ) rename( $old_mu, "$old_mu.avstangd" );
	if ( ! $on && file_exists( "$old_mu.avstangd" ) ) rename( "$old_mu.avstangd", $old_mu );

	foreach ( $snippets as $id ) {
		$on ? \Code_Snippets\deactivate_snippet( $id ) : \Code_Snippets\activate_snippet( $id );
	}

	foreach ( $css_js as $id ) {
		if ( get_post_type( $id ) === 'custom-css-js' ) update_post_meta( $id, '_active', $on ? 'no' : 'yes' );
	}
	// custom-css-js bygger en egen lista över aktiva filer, som måste byggas om.
	if ( ! class_exists( 'CustomCSSandJS_Admin' ) ) require_once WP_PLUGIN_DIR . '/custom-css-js/includes/admin-screens.php';
	$admin = new CustomCSSandJS_Admin();
	$build = new ReflectionMethod( $admin, 'build_search_tree' );
	$build->setAccessible( true );
	$build->invoke( $admin );

	if ( ! $on ) deactivate_plugins( $new_plugin );
}

/* ---------- Läget just nu ---------- */
$state = function ( bool $active ) { return $active ? 'på' : 'av'; };
foreach ( array_merge( [ $new_plugin ], $old_plugins ) as $plugin ) {
	if ( file_exists( WP_PLUGIN_DIR . "/$plugin" ) ) echo "STATUS $plugin: " . $state( is_plugin_active( $plugin ) ) . "\n";
}
echo 'STATUS mu-plugins/mbp-log-test.php: ' . $state( file_exists( $old_mu ) ) . "\n";
global $wpdb;
foreach ( $snippets as $id ) {
	$active = (int) $wpdb->get_var( $wpdb->prepare( "SELECT active FROM {$wpdb->prefix}snippets WHERE id = %d", $id ) );
	echo "STATUS snutt $id: " . $state( $active === 1 ) . "\n";
}
foreach ( $css_js as $id ) {
	echo "STATUS css/js $id: " . $state( get_post_meta( $id, '_active', true ) !== 'no' ) . "\n";
}

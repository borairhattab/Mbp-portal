<?php
/**
 * Skapar sidorna i den lokala stagingkopian (körs av tools/stage-local.sh, bara via PHP CLI).
 *   php seed.php <wp-katalog> <tema-mapp-i-repot>
 *
 * Temat väljer mall efter sidans slug (page-<slug>.php), så det räcker att en sida med rätt slug finns.
 * Faktakollens tillståndssidor ligger under /faktakollen/. Sidorna kassa, tack, nipt-process och
 * avslojande får sin shortcode som innehåll, precis som på niptonline.se (där ligger de i databasen).
 * Idempotent: befintliga sidor lämnas orörda.
 */
if ( PHP_SAPI !== 'cli' ) exit( 1 );
[ , $stage_dir, $stage_themedir ] = $argv + [ null, '', '' ];
if ( ! is_file( $stage_dir . '/wp-load.php' ) || ! is_dir( $stage_themedir ) ) { fwrite( STDERR, "användning: seed.php <wp-katalog> <tema-mapp>\n" ); exit( 2 ); }

$_SERVER['HTTP_HOST']   = 'localhost:8767';
$_SERVER['SERVER_NAME'] = 'localhost';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REQUEST_METHOD'] = 'GET';
require $stage_dir . '/wp-load.php';

$shortcodes = [
	'kassa'        => '[niptonline_kassa]',
	'tack'         => '[niptonline_tack]',
	'nipt-process' => '[mbp_nipt_process]',
	'avslojande'   => '[mbp_nipt_reveal]',
];
// Sidor som bara finns i databasen på live (ingen mallfil i temat).
$db_only = [ 'nipt-process', 'avslojande', 'cookie-policy' ];

$stage_slugs = [];
$stage_fkl   = [];
foreach ( glob( $stage_themedir . '/page-*.php' ) as $f ) {
	$slug = substr( basename( $f, '.php' ), 5 );
	if ( $slug === '' ) continue;
	$stage_slugs[] = $slug;
	if ( strpos( (string) file_get_contents( $f ), 'niptonline_render_faktakollen_syndrom_page' ) !== false ) $stage_fkl[] = $slug;
}
foreach ( $db_only as $s ) if ( ! in_array( $s, $stage_slugs, true ) ) $stage_slugs[] = $s;
sort( $stage_slugs );

function stage_make_page( string $slug, string $content, int $parent = 0 ): int {
	$ex = get_page_by_path( $parent ? 'faktakollen/' . $slug : $slug );
	if ( $ex ) return (int) $ex->ID;
	$id = wp_insert_post( [
		'post_type' => 'page', 'post_status' => 'publish', 'post_name' => $slug,
		'post_title' => ucfirst( str_replace( '-', ' ', $slug ) ), 'post_content' => $content, 'post_parent' => $parent,
	], true );
	if ( is_wp_error( $id ) ) { fwrite( STDERR, "Kunde inte skapa $slug: " . $id->get_error_message() . "\n" ); return 0; }
	return (int) $id;
}

// Förälder först.
$stage_parent = stage_make_page( 'faktakollen', '' );
$stage_made = [];
foreach ( $stage_slugs as $slug ) {
	if ( $slug === 'faktakollen' ) continue;
	$is_child = in_array( $slug, $stage_fkl, true );
	$id = stage_make_page( $slug, $shortcodes[ $slug ] ?? '', $is_child ? $stage_parent : 0 );
	if ( $id ) $stage_made[] = ( $is_child ? 'faktakollen/' : '' ) . $slug;
}
$stage_made[] = 'faktakollen';

// Dolda norska kassan på .se: /no/ (tom förälder) med /no/kassa/ och /no/tack/ som barn (samma sidnamn som de vanliga sidorna).
$stage_no = (int) ( get_page_by_path( 'no' )->ID ?? 0 );
if ( ! $stage_no ) $stage_no = (int) wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'no', 'post_title' => 'No', 'post_content' => '' ] );
foreach ( [ 'kassa' => '[niptonline_kassa]', 'tack' => '[niptonline_tack]' ] as $stage_slug => $stage_sc ) {
	if ( ! get_page_by_path( 'no/' . $stage_slug ) ) wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => $stage_slug, 'post_title' => ucfirst( $stage_slug ), 'post_content' => $stage_sc, 'post_parent' => $stage_no ] );
	$stage_made[] = 'no/' . $stage_slug;
}
$stage_made[] = 'no';

// Startsida (front-page.php i temat används oavsett, men WordPress vill ha en statisk förstasida).
$stage_front = stage_make_page( 'startsida', '' );
if ( $stage_front ) { update_option( 'show_on_front', 'page' ); update_option( 'page_on_front', $stage_front ); }

// Lista över sidor som `check` ska gå igenom.
$stage_out = array_merge( [ '' ], array_map( static fn( $s ) => $s, $stage_made ) );
sort( $stage_out );
file_put_contents( dirname( rtrim( $stage_dir, '/' ) ) . '/pages.txt', implode( "\n", $stage_out ) . "\n" );
echo count( $stage_made ) + 1, " sidor skapade/kontrollerade\n";

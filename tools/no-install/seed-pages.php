<?php
/**
 * Skapar sidorna för den avskalade norska sajten (egen WordPress i niptonline.se/no/ eller lokal staging).
 *
 * Körs med WP-CLI i installationen:      wp --path=<wp-katalog> eval-file tools/no-install/seed-pages.php
 * Provkörning utan att skriva något:     NO_SEED_DRY=1 wp --path=<wp-katalog> eval-file tools/no-install/seed-pages.php
 * Utan WP-CLI (lokalt):                  php tools/no-install/seed-pages.php <wp-katalog>
 *
 * Idempotent: sidor som redan finns lämnas orörda. Temat väljer mall efter sidans slug (page-<slug>.php).
 * Sidlistan måste hållas lika med niptonline_lite_pages() i temats functions.php (konstanten NIPTONLINE_LITE
 * i wp-config gör att länkar till andra sidor döljs). Raderar ingenting: WordPress standardinnehåll flyttas till papperskorgen.
 */
if ( ! function_exists( 'wp_insert_post' ) ) {
	if ( PHP_SAPI !== 'cli' ) exit( 1 );
	$dir = $argv[1] ?? '';
	if ( ! is_file( $dir . '/wp-load.php' ) ) { fwrite( STDERR, "användning: php seed-pages.php <wp-katalog>  (eller via wp eval-file)\n" ); exit( 2 ); }
	$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost'; $_SERVER['REQUEST_URI'] = '/'; $_SERVER['REQUEST_METHOD'] = 'GET';
	require $dir . '/wp-load.php';
}
$dry = (bool) getenv( 'NO_SEED_DRY' );

// slug => [ titel, innehåll (shortcode för sidor som bara finns i databasen) ]
$pages = [
	'forsiden'              => [ 'Forside', '' ],
	'nipt-pris'             => [ 'Priser', '' ],
	'slik-fungerer-det'       => [ 'Slik går det til', '' ],
	'her-finner-du-oss'          => [ 'Her finner du oss', '' ],
	'kassa'                 => [ 'Kassa', '[niptonline_kassa]' ],
	'tack'                  => [ 'Takk', '[niptonline_tack]' ],
	'kontakt'               => [ 'Kontakt', '' ],
	'kjopsvilkar'            => [ 'Kjøpsvilkår', '' ],
	'personvern'     => [ 'Personvern', '' ],
	'cookie-policy'         => [ 'Informasjonskapsler', '' ],
	'vanlige-sporsmal'        => [ 'Vanlige spørsmål', '' ],
	'om-oss'                => [ 'Om oss', '' ],
	'om-nipt'               => [ 'Om NIPT', '' ],
	'nipt-treffsikkerhet' => [ 'Hvor pålitelig er NIPT?', '' ],
	'nipt-begrensninger'    => [ 'Begrensninger ved NIPT', '' ],
	'nipt-barnets-kjonn'      => [ 'Kan NIPT vise barnets kjønn?', '' ],
	'nipt-tvillinger'       => [ 'NIPT ved tvillinger', '' ],
	'privat-nipt'           => [ 'Privat NIPT', '' ],
	'sammenlign-pakker'      => [ 'Sammenlign pakker', '' ],
	'pasientportalen'       => [ 'Pasientportalen', '' ],
	'nipt-process'          => [ 'Din NIPT-side', '[mbp_nipt_process]' ],
	'avslojande'            => [ 'Det store øyeblikket', '[mbp_nipt_reveal]' ],
];

$made = $kept = 0;
foreach ( $pages as $slug => [ $title, $content ] ) {
	if ( get_page_by_path( $slug ) ) { $kept++; echo "  finns   $slug\n"; continue; }
	echo ( $dry ? "  skulle skapa " : "  skapar  " ) . "$slug\n";
	if ( $dry ) continue;
	$id = wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => $slug, 'post_title' => $title, 'post_content' => $content ], true );
	if ( is_wp_error( $id ) ) { fwrite( STDERR, "FEL $slug: " . $id->get_error_message() . "\n" ); continue; }
	$made++;
}

// Startsida: statisk förstasida (temats front-page.php används oavsett).
$front = get_page_by_path( 'forsiden' );
$settings = [
	'show_on_front'      => 'page',
	'page_on_front'      => $front ? (int) $front->ID : 0,
	'permalink_structure'=> '/%postname%/',
	'blogname'           => 'NiptOnline',
	'timezone_string'    => 'Europe/Oslo',
	'blog_public'        => '0', // noindex tills sajten lanseras (sätt 1 vid lansering)
];
foreach ( $settings as $k => $v ) {
	if ( $dry ) { echo "  skulle sätta $k = $v\n"; continue; }
	if ( get_option( $k ) != $v ) { update_option( $k, $v ); echo "  inställning $k = $v\n"; }
}

// WordPress standardinnehåll (exempelsida och första inlägget) till papperskorgen, bara om det är orört.
foreach ( [ [ 'hello-world', 'post' ], [ 'sample-page', 'page' ] ] as [ $slug, $type ] ) {
	$p = get_page_by_path( $slug, OBJECT, $type );
	if ( $p && $p->post_status === 'publish' && ! $dry ) { wp_trash_post( $p->ID ); echo "  papperskorg: $slug\n"; }
}
if ( isset( $dir ) && ! $dry ) { // lokal staging: lista över sidor som `stage-local.sh check` går igenom
	$list = array_merge( [ '' ], array_diff( array_keys( $pages ), [ 'forsiden' ] ) ); sort( $list );
	file_put_contents( dirname( rtrim( $dir, '/' ) ) . '/pages.txt', implode( "\n", $list ) . "\n" );
}
echo "Klart: $made skapade, $kept fanns redan" . ( $dry ? ' (provkörning, inget skrivet)' : '' ) . ".\n";

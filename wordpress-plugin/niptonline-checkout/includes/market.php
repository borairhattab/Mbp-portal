<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/*
 * Marknad för den här sajten (docs/norge-kassa-plan.md, etapp 3).
 *
 * niptonline.se är 'SE' och beter sig exakt som förut. niptonline.no är 'NO': egen kassa (templates/kassa-no.php,
 * assets/checkout-no.js), priser i NOK och klinikval ur den svenska kliniklistan.
 * Marknaden bestäms av sajtens adress, eller av konstanten NIPTCO_MARKET i wp-config.php (lokal staging).
 */
function niptco_market(): string {
	if ( defined( 'NIPTCO_MARKET' ) ) return NIPTCO_MARKET === 'NO' ? 'NO' : 'SE';
	$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	if ( $host === 'niptonline.no' || substr( $host, -13 ) === '.niptonline.no' ) return 'NO';
	return niptco_on_hidden_no_page() ? 'NO' : 'SE';
}

/**
 * Dold norsk kassa på niptonline.se innan niptonline.no öppnat: olänkade sidor /no/kassa/ och /no/tack/ (sidnamnen kassa och tack
 * under en tom förälder med sidnamnet no; innehåll [niptonline_kassa] respektive [niptonline_tack]). Sidnamnen är samma som på de
 * vanliga sidorna, så temat (mall page-kassa.php, utan sidhuvud/spårning osv.) behandlar dem likadant. På de sidorna beter sig
 * pluginet som niptonline.no. Utanför de sidorna (och i REST-anrop) ändras ingenting.
 */
function niptco_on_hidden_no_page(): bool {
	global $wp_query;
	if ( ! ( $wp_query instanceof WP_Query ) || ! did_action( 'wp' ) || ! is_page( [ 'kassa', 'tack' ] ) ) return false;
	$id     = (int) get_queried_object_id();
	$parent = $id ? (int) wp_get_post_parent_id( $id ) : 0;
	return $parent > 0 && get_post_field( 'post_name', $parent ) === 'no';
}

/** Förälderssidan /no/ (tom) ska inte heller indexeras. */
function niptco_on_no_parent_page(): bool {
	global $wp_query;
	if ( ! ( $wp_query instanceof WP_Query ) || ! did_action( 'wp' ) || ! is_page( 'no' ) ) return false;
	$id = (int) get_queried_object_id();
	return $id > 0 && (int) wp_get_post_parent_id( $id ) === 0;
}

/** Adresser till kassan och tack-sidan: på riktiga niptonline.no (eller konstanten) /kassa/ och /tack/, på dolda sidorna på .se /no/kassa/ och /no/tack/. */
function niptco_paths(): array {
	$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	$real_no = defined( 'NIPTCO_MARKET' ) ? NIPTCO_MARKET === 'NO' : ( $host === 'niptonline.no' || substr( $host, -13 ) === '.niptonline.no' );
	if ( $real_no || ! niptco_on_hidden_no_page() ) return [ 'kassa' => '/kassa/', 'tack' => '/tack/' ];
	return [ 'kassa' => '/no/kassa/', 'tack' => '/no/tack/' ];
}

/** Marknaden för ett REST-anrop: sajten själv (norsk sajt) eller att den norska kassans JS uttryckligen ber om NO. Annars SE. */
function niptco_market_for_request( array $p ): string {
	if ( niptco_market() === 'NO' ) return 'NO';
	return ( isset( $p['market'] ) && $p['market'] === 'NO' ) ? 'NO' : 'SE';
}

/* De dolda sidorna ska inte indexeras. */
add_filter( 'wp_robots', function ( $robots ) {
	if ( niptco_on_hidden_no_page() || niptco_on_no_parent_page() ) { $robots['noindex'] = true; $robots['nofollow'] = true; unset( $robots['max-image-preview'] ); }
	return $robots;
} );

/* ...och inte heller stå i sitemapen (föräldersidan "no" och dess barn). */
add_filter( 'wp_sitemaps_posts_query_args', function ( $args, $post_type ) {
	if ( 'page' !== $post_type ) return $args;
	$no = get_page_by_path( 'no' );
	if ( $no && (int) $no->post_parent === 0 ) {
		$ids = get_posts( [ 'post_type' => 'page', 'post_parent' => $no->ID, 'fields' => 'ids', 'numberposts' => 20, 'post_status' => 'any' ] );
		$args['post__not_in'] = array_merge( $args['post__not_in'] ?? [], [ $no->ID ], $ids );
	}
	return $args;
}, 10, 2 );

/**
 * Det norska kassan behöver utöver niptco_config(): kliniklistan, ordningen på orterna, kartsidan, avgiften för kit hem
 * och uppgifter om kliniken i Strömstad (adress och bokningslänk läggs in när de är klara: NIPTCO_STROMSTAD_ADDRESS / _BOOKING_URL).
 */
function niptco_config_no(): array {
	$pc_file = NIPTCO_DIR . 'data/no-postcodes.json';
	return [
		'market'        => 'NO',
		'fixedClinic'   => niptco_on_hidden_no_page() ? 'stromstad' : '',
		'currency'      => 'NOK',
		'clinics'       => niptco_get_clinic_list(),
		// Orterna närmast gränsen först (ägarens ordning 2026-12-21), sedan resten i bokstavsordning. Strömstad är kliniken i klinikportalen.
		'priorityOrts'  => [ 'Karlstad', 'Östersund', 'Hede', 'Kiruna', 'Stockholm', 'Göteborg' ],
		'mapUrl'        => home_url( defined( 'NIPTCO_MAP_PATH' ) ? NIPTCO_MAP_PATH : '/her-finner-du-oss/' ),
		'kitFeeDefault' => 0, // används bara om paketsvaret saknar kit_fee; frakten ingår i priset
		'stromstad'     => [
			'address'    => defined( 'NIPTCO_STROMSTAD_ADDRESS' ) ? (string) NIPTCO_STROMSTAD_ADDRESS : '',
			'bookingUrl' => defined( 'NIPTCO_STROMSTAD_BOOKING_URL' ) ? (string) NIPTCO_STROMSTAD_BOOKING_URL : '',
			'lat'        => 58.9396,
			'lng'        => 11.1707,
		],
		// Postnummer -> koordinater för avstånd (luftlinje). Tomt tills tabellen finns: avståndet visas då inte.
		'postcodesUrl'  => is_readable( $pc_file ) ? NIPTCO_URL . 'data/no-postcodes.json?v=' . filemtime( $pc_file ) : '',
	];
}

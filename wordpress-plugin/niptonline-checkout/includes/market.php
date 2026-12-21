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
	return ( $host === 'niptonline.no' || substr( $host, -13 ) === '.niptonline.no' ) ? 'NO' : 'SE';
}

/**
 * Det norska kassan behöver utöver niptco_config(): kliniklistan, ordningen på orterna, kartsidan, avgiften för kit hem
 * och uppgifter om kliniken i Strömstad (adress och bokningslänk läggs in när de är klara: NIPTCO_STROMSTAD_ADDRESS / _BOOKING_URL).
 */
function niptco_config_no(): array {
	$pc_file = NIPTCO_DIR . 'data/no-postcodes.json';
	return [
		'market'        => 'NO',
		'currency'      => 'NOK',
		'clinics'       => niptco_get_clinic_list(),
		// Orterna närmast gränsen först (ägarens ordning 2026-12-21), sedan resten i bokstavsordning. Strömstad är kliniken i klinikportalen.
		'priorityOrts'  => [ 'Karlstad', 'Östersund', 'Hede', 'Kiruna', 'Stockholm', 'Göteborg' ],
		'mapUrl'        => home_url( defined( 'NIPTCO_MAP_PATH' ) ? NIPTCO_MAP_PATH : '/har-finns-vi/' ),
		'kitFeeDefault' => 200, // används bara om paketsvaret saknar kit_fee; riktiga avgiften kommer med paketen (backendens mbp_no_kit_fee)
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

<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/*
 * Närmaste provtagningsställen för patientsidan (/nipt-process/).
 *
 *   POST /wp-json/niptco/v1/clinics-near
 *   body: { "postcode": "58231" }  eller  { "lat": 58.41, "lng": 15.62 }
 *
 * Returnerar de 8 närmaste synliga klinikerna ur den nattliga Provio-synken
 * (option niptonline_provio_data via temats niptonline_clinics_live()), sorterade på
 * fågelväg. Mobila enheter sorteras på sin adress precis som övriga.
 *
 * Startpunkt från postnummer slås upp i data/se-postcodes.json: OpenStreetMap-bearbetning (ODbL 1.0, © OpenStreetMap contributors)
 * med GeoNames (CC BY 4.0) som reserv för postnummer som saknas där. Byggs av tools/build-se-postcodes.py.
 * Ingen extern geokodare anropas och inget om patienten lagras eller loggas här.
 * Koordinater från webbläsarens position används bara i detta anrop.
 * Göteborgskliniken och kliniker som ännu inte öppnat filtreras av niptonline_clinic_visible().
 */

add_action( 'rest_api_init', function () {
	register_rest_route( 'niptco/v1', '/clinics-near', [
		'methods'             => 'POST',
		'callback'            => 'niptco_rest_clinics_near',
		'permission_callback' => '__return_true',
	] );
} );

function niptco_postcode_table(): array {
	static $t = null;
	if ( $t !== null ) return $t;
	$file = NIPTCO_DIR . 'data/se-postcodes.json';
	$raw  = is_readable( $file ) ? (string) file_get_contents( $file ) : '';
	$d    = json_decode( $raw, true );
	return $t = ( is_array( $d ) ? $d : [] );
}

/**
 * Postnummer (5 siffror) -> [ lat, lng, exact(bool) ] eller null.
 * Tabellen (data/se-postcodes.json) har [lat, lng] för exakt plats och [lat, lng, 0] för ungefärlig (grannpostnummers mitt
 * eller ortens mitt). Saknas numret helt används snittet av närmaste prefix, helst av tabellens exakta poster.
 */
function niptco_postcode_point( string $zip ): ?array {
	$zip = preg_replace( '/\D/', '', $zip );
	if ( strlen( $zip ) !== 5 ) return null;
	$t = niptco_postcode_table();
	if ( ! $t ) return null;
	if ( isset( $t[ $zip ] ) ) return [ (float) $t[ $zip ][0], (float) $t[ $zip ][1], ! ( isset( $t[ $zip ][2] ) && (int) $t[ $zip ][2] === 0 ) ];
	foreach ( [ 4, 3 ] as $n ) {
		$pre = substr( $zip, 0, $n );
		$sum = [ 'x' => [ 0.0, 0.0, 0 ], 'a' => [ 0.0, 0.0, 0 ] ];   // x = exakta poster, a = alla
		foreach ( $t as $k => $p ) {
			if ( strncmp( (string) $k, $pre, $n ) !== 0 ) continue;
			$sum['a'][0] += $p[0]; $sum['a'][1] += $p[1]; $sum['a'][2]++;
			if ( ! ( isset( $p[2] ) && (int) $p[2] === 0 ) ) { $sum['x'][0] += $p[0]; $sum['x'][1] += $p[1]; $sum['x'][2]++; }
		}
		$use = $sum['x'][2] ? $sum['x'] : $sum['a'];
		if ( $use[2] ) return [ $use[0] / $use[2], $use[1] / $use[2], false ];
	}
	return null;
}

/** Fågelvägen i km (haversine). */
function niptco_haversine_km( float $lat1, float $lng1, float $lat2, float $lng2 ): float {
	$r = 6371.0;
	$d_lat = deg2rad( $lat2 - $lat1 );
	$d_lng = deg2rad( $lng2 - $lng1 );
	$a = sin( $d_lat / 2 ) ** 2 + cos( deg2rad( $lat1 ) ) * cos( deg2rad( $lat2 ) ) * sin( $d_lng / 2 ) ** 2;
	return 2 * $r * asin( min( 1.0, sqrt( $a ) ) );
}

/** Sorterade närmaste kliniker från en punkt. Ren funktion över en klinik-array (testbar). */
function niptco_nearest_clinics( array $clinics, float $lat, float $lng, int $limit = 8 ): array {
	$rows = [];
	foreach ( $clinics as $c ) {
		if ( ! is_array( $c ) ) continue;
		if ( function_exists( 'niptonline_clinic_visible' ) && ! niptonline_clinic_visible( $c ) ) continue;
		if ( ! isset( $c['lat'], $c['lng'] ) || ! is_numeric( $c['lat'] ) || ! is_numeric( $c['lng'] ) ) continue;
		$clat = (float) $c['lat']; $clng = (float) $c['lng'];
		if ( abs( $clat ) < 0.0001 && abs( $clng ) < 0.0001 ) continue;
		$dist = niptco_haversine_km( $lat, $lng, $clat, $clng );
		$book = (string) ( $c['book_url'] ?? '' );
		$id   = (string) ( $c['id'] ?? '' );
		$rows[] = [
			'id'         => $id,
			'name'       => (string) ( $c['name'] ?? '' ),
			'addr'       => (string) ( $c['addr'] ?? '' ),
			'zip'        => (string) ( $c['zip'] ?? '' ),
			'ort'        => (string) ( $c['ort'] ?? '' ),
			'distanceKm' => round( $dist, 1 ),
			'booking'    => array_values( array_filter( array_map( 'strval', (array) ( $c['booking'] ?? [] ) ) ) ),
			'mobile'     => ! empty( $c['mobile'] ),
			'hours'      => (string) ( $c['hours'] ?? '' ),
			'phone'      => (string) ( $c['phone'] ?? '' ),
			'tel'        => (string) ( $c['tel'] ?? '' ),
			'bookUrl'    => ( stripos( $book, 'https://' ) === 0 ) ? $book : '',
			'mapUrl'     => $id !== '' ? home_url( ( ( function_exists( 'niptco_market' ) && 'NO' === niptco_market() ) ? '/her-finner-du-oss/' : '/har-finns-vi/' ) . '?klinik=' . rawurlencode( $id ) . '#provio-map' ) : '',
			'_d'         => $dist,
		];
	}
	usort( $rows, static function ( $a, $b ) { return $a['_d'] <=> $b['_d']; } );
	$rows = array_slice( $rows, 0, max( 1, $limit ) );
	foreach ( $rows as &$r ) unset( $r['_d'] );
	return $rows;
}

function niptco_rest_clinics_near( WP_REST_Request $req ) {
	$ip  = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
	$key = 'niptco_near_rl_' . md5( $ip );
	$n   = (int) get_transient( $key );
	if ( $n >= 60 ) {
		return niptco_nipt_proxy_nocache( new WP_REST_Response( [ 'ok' => false, 'reason' => 'rate' ], 429 ) );
	}
	set_transient( $key, $n + 1, 15 * MINUTE_IN_SECONDS );

	$body = $req->get_json_params();
	$body = is_array( $body ) ? $body : [];

	$lat = $lng = null; $mode = ''; $label = ''; $approx = false;
	if ( isset( $body['lat'], $body['lng'] ) && is_numeric( $body['lat'] ) && is_numeric( $body['lng'] ) ) {
		$lat = (float) $body['lat']; $lng = (float) $body['lng'];
		if ( $lat < 40 || $lat > 80 || $lng < -10 || $lng > 40 ) {
			return niptco_nipt_proxy_nocache( new WP_REST_Response( [ 'ok' => false, 'reason' => 'bad_position' ], 400 ) );
		}
		$mode = 'position';
	} elseif ( isset( $body['postcode'] ) ) {
		$zip = preg_replace( '/\D/', '', (string) $body['postcode'] );
		$pt  = niptco_postcode_point( $zip );
		if ( ! $pt ) {
			return niptco_nipt_proxy_nocache( new WP_REST_Response( [ 'ok' => false, 'reason' => 'bad_postcode' ], 200 ) );
		}
		$lat = $pt[0]; $lng = $pt[1]; $approx = ! $pt[2];
		$mode  = 'postcode';
		$label = substr( $zip, 0, 3 ) . ' ' . substr( $zip, 3, 2 );
	} else {
		return niptco_nipt_proxy_nocache( new WP_REST_Response( [ 'ok' => false, 'reason' => 'no_input' ], 400 ) );
	}

	$clinics = function_exists( 'niptonline_clinics_live' ) ? niptonline_clinics_live() : [];
	if ( ! $clinics ) {
		return niptco_nipt_proxy_nocache( new WP_REST_Response( [ 'ok' => false, 'reason' => 'no_data' ], 200 ) );
	}

	return niptco_nipt_proxy_nocache( new WP_REST_Response( [
		'ok'      => true,
		'mode'    => $mode,
		'label'   => $label,
		'approx'  => $approx,
		'clinics' => niptco_nearest_clinics( $clinics, $lat, $lng, 8 ),
	], 200 ) );
}

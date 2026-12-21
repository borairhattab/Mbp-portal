<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/*
 * Kliniklistan till norska kassan (etapp 3). Norska patienter väljer bara bland de svenska provtagningsställena.
 *
 *   GET /wp-json/niptco/v1/clinic-list   (niptonline.se, där Provio-synken körs)
 *
 * På niptonline.se läses listan direkt ur temats niptonline_clinics() (nattlig Provio-synk, spärrade kliniker bortfiltrerade).
 * På niptonline.no hämtas den från niptonline.se (NIPTCO_CLINICS_SOURCE) och sparas i 6 timmar, med en reservkopia som
 * används om niptonline.se inte svarar. Bara öppen platsinformation (samma som kartan visar), ingenting om patienter.
 * Kompakta fält: id, n = namn, o = ort, a = adress, z = postnummer, la/lo = koordinater, b = bokningssätt, m = mobil enhet.
 */

add_action( 'rest_api_init', function () {
	register_rest_route( 'niptco/v1', '/clinic-list', [
		'methods'             => 'GET',
		'callback'            => function () {
			$list = niptco_clinic_list_local();
			$res  = new WP_REST_Response( [ 'clinics' => $list ], 200 );
			$res->header( 'Cache-Control', 'public, max-age=900' );
			return $res;
		},
		'permission_callback' => '__return_true',
	] );
} );

/** Listan ur temat på den här sajten, eller tom om temat saknar kliniklistan. */
function niptco_clinic_list_local(): array {
	if ( ! function_exists( 'niptonline_clinics' ) ) return [];
	$out = [];
	foreach ( niptonline_clinics( '*' ) as $id => $c ) {
		if ( function_exists( 'niptonline_clinic_visible' ) && ! niptonline_clinic_visible( $c ) ) continue;
		$name = trim( (string) ( $c['name'] ?? '' ) );
		if ( $name === '' || empty( $c['id'] ) ) continue;
		$row = [
			'id' => (string) $c['id'], 'n' => $name, 'o' => (string) ( $c['ort'] ?? '' ),
			'a'  => (string) ( $c['addr'] ?? '' ), 'z' => (string) ( $c['zip'] ?? '' ),
		];
		if ( isset( $c['lat'], $c['lng'] ) && is_numeric( $c['lat'] ) && is_numeric( $c['lng'] ) ) { $row['la'] = round( (float) $c['lat'], 5 ); $row['lo'] = round( (float) $c['lng'], 5 ); }
		if ( ! empty( $c['booking'] ) && is_array( $c['booking'] ) ) $row['b'] = array_values( array_map( 'strval', $c['booking'] ) );
		if ( ! empty( $c['mobile'] ) ) $row['m'] = 1;
		$out[] = $row;
	}
	return $out;
}

/** Kliniklistan för kassan: lokal om temat har den, annars hämtad från niptonline.se. */
function niptco_get_clinic_list(): array {
	$local = niptco_clinic_list_local();
	if ( $local ) return $local;

	$cached = get_transient( 'niptco_clinic_list' );
	if ( is_array( $cached ) && $cached ) return $cached;

	$base = defined( 'NIPTCO_CLINICS_SOURCE' ) ? rtrim( NIPTCO_CLINICS_SOURCE, '/' ) : 'https://niptonline.se';
	$r    = wp_remote_get( $base . '/wp-json/niptco/v1/clinic-list', [ 'timeout' => 10 ] );
	$list = [];
	if ( ! is_wp_error( $r ) && (int) wp_remote_retrieve_response_code( $r ) === 200 ) {
		$d = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( is_array( $d ) && ! empty( $d['clinics'] ) && is_array( $d['clinics'] ) ) $list = $d['clinics'];
	}
	if ( $list ) {
		set_transient( 'niptco_clinic_list', $list, 6 * HOUR_IN_SECONDS );
		update_option( 'niptco_clinic_list_fallback', $list, false );
		return $list;
	}
	$stale = get_option( 'niptco_clinic_list_fallback' );
	return is_array( $stale ) ? $stale : [];
}

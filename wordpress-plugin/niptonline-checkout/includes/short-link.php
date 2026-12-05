<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/*
 * Kortlänk till patientportalen: https://niptonline.se/p/<8 tecken>
 *
 * Är bara en genväg till den vanliga processlänken (/nipt-process/?token=…),
 * som fortsätter fungera som förut. Koden slås upp server-till-server mot
 * minablodprover.se (mbp/v1/niptonline/short-resolve), som svarar med
 * orderns aktiva token om och bara om ordern har en giltig processlänk.
 * Patienten skickas sedan vidare med 302 till patientsidan.
 *
 * Hanteras tidigt på 'init' (ingen rewrite-regel/flush behövs, ingen sida
 * "p" måste finnas). Strypt per IP. Svaret cachas aldrig och skickar ingen
 * referer vidare. Ogiltig/utgången kod → patientsidan utan token, som visar
 * "Länken är ogiltig eller har gått ut".
 */
add_action( 'init', 'niptco_short_link_maybe_handle', 1 );

function niptco_short_link_maybe_handle(): void {
	if ( ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) !== 'GET' && ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'HEAD' ) return;
	$path = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH );
	if ( ! preg_match( '#^/p/([2-9A-HJ-NP-Za-km-z]{8})/?$#', $path, $m ) ) return;

	if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
	nocache_headers();
	header( 'Referrer-Policy: no-referrer' );
	header( 'X-Robots-Tag: noindex, nofollow' );

	$page = home_url( '/nipt-process/' );
	$ip   = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
	$key  = 'niptco_short_rl_' . md5( $ip );
	$n    = (int) get_transient( $key );
	if ( $n >= 30 ) {
		status_header( 429 );
		header( 'Retry-After: 900' );
		echo 'För många försök. Vänta en stund och försök igen.';
		exit;
	}
	set_transient( $key, $n + 1, 15 * MINUTE_IN_SECONDS );

	$token = '';
	$r = wp_remote_post( niptco_backend_base() . '/wp-json/mbp/v1/niptonline/short-resolve', [
		'timeout' => 12,
		'headers' => [ 'Origin' => untrailingslashit( home_url() ), 'Content-Type' => 'application/json' ],
		'body'    => wp_json_encode( [ 'code' => $m[1] ] ),
	] );
	if ( ! is_wp_error( $r ) && (int) wp_remote_retrieve_response_code( $r ) === 200 ) {
		$d = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( is_array( $d ) && ! empty( $d['ok'] ) && ! empty( $d['token'] ) && preg_match( '/^[a-f0-9]{64}$/', (string) $d['token'] ) ) {
			$token = (string) $d['token'];
			// Lyckat uppslag räknas inte mot spärren.
			set_transient( $key, max( 0, $n ), 15 * MINUTE_IN_SECONDS );
		}
	}

	// go=1: patientsidan öppnar nästa åtgärds formulär direkt (hälsodeklaration/provtagning), se nipt-process.php.
	wp_redirect( $token !== '' ? add_query_arg( [ 'token' => $token, 'go' => '1' ], $page ) : $page, 302 );
	exit;
}

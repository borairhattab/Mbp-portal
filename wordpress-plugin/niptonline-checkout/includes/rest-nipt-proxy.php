<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/*
 * Server-side proxy för patientens NIPT-processsida (Fas 4).
 *
 * niptonline.se har inte mbp-portal-api installerat – patientsidan
 * (/nipt-process/) körs som en shortcode här och pratar med
 * minablodprover.se:s publika, token-autentiserade mbp/v1-endpoints
 * genom den här proxyn (samma mönster som kassan, se rest-checkout.php:
 * Simply.coms bot-vägg blockerar cross-origin-XHR från webbläsaren men
 * släpper igenom wp_remote_* server-till-server).
 *
 * Route:  GET|POST  /wp-json/niptco/v1/nipt/<path>
 *   där <path> måste finnas i allowlisten nedan. Vidarebefordras till
 *   https://minablodprover.se/wp-json/mbp/v1/<path> med query/body oförändrat.
 *   Token följer med i query (GET) eller i JSON-body (POST) precis som
 *   patient-JS:et skickar det.
 */

/** path => tillåten metod. Ingen öppen proxy. */
function niptco_nipt_proxy_allow(): array {
	return [
		'nipt-process/status'            => 'GET',
		'nipt-process/messages'          => 'GET',
		'nipt-process/messages/send'     => 'POST',
		'nipt-process/messages/mark-read' => 'POST',
		'nipt-process/survey'            => 'GET',
		'nipt-process/survey/submit'     => 'POST',
		'hd/form'                        => 'GET',
		'hd/submit'                      => 'POST',
		'sampling-time/form'             => 'GET',
		'sampling-time/submit'           => 'POST',
		'niptonline/resend-process-link' => 'POST',
	];
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'niptco/v1', '/nipt/(?P<path>[a-z0-9\-/]+)', [
		'methods'             => [ 'GET', 'POST' ],
		'callback'            => 'niptco_rest_nipt_proxy',
		'permission_callback' => '__return_true',
	] );
} );

function niptco_rest_nipt_proxy( WP_REST_Request $req ) {
	$path  = trim( (string) $req->get_param( 'path' ), '/' );
	$allow = niptco_nipt_proxy_allow();

	if ( ! isset( $allow[ $path ] ) ) {
		return new WP_REST_Response( [ 'error' => 'unknown_path' ], 404 );
	}

	$method = strtoupper( $req->get_method() );
	if ( $method !== $allow[ $path ] ) {
		return new WP_REST_Response( [ 'error' => 'method_not_allowed' ], 405 );
	}

	// Återutskick av processlänk: strypt per IP (backend stryper per adress).
	// Svaret är medvetet samma som ett lyckat anrop – ingen signal om att
	// gränsen slagit i, och inget att läsa ut om vilka adresser som finns.
	if ( $path === 'niptonline/resend-process-link' ) {
		$ip  = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
		$key = 'niptco_resend_rl_' . md5( $ip );
		$n   = (int) get_transient( $key );
		if ( $n >= 8 ) {
			return niptco_nipt_proxy_nocache( new WP_REST_Response( [
				'ok'      => true,
				'message' => 'Om det finns en beställning kopplad till adressen har vi mejlat länken dit.',
			], 200 ) );
		}
		set_transient( $key, $n + 1, 30 * MINUTE_IN_SECONDS );
	}

	$upstream = niptco_backend_base() . '/wp-json/mbp/v1/' . $path;
	$headers  = [ 'Origin' => untrailingslashit( home_url() ) ];

	if ( $method === 'GET' ) {
		$q = $req->get_query_params();
		unset( $q['path'], $q['rest_route'], $q['_locale'] );
		$r = wp_remote_get( add_query_arg( $q, $upstream ), [
			'timeout' => 20,
			'headers' => $headers,
		] );
	} else {
		$body = $req->get_json_params();
		if ( ! is_array( $body ) ) $body = $req->get_body_params();
		$r = wp_remote_post( $upstream, [
			'timeout' => 30,
			'headers' => $headers + [ 'Content-Type' => 'application/json' ],
			'body'    => wp_json_encode( is_array( $body ) ? $body : [] ),
		] );
	}

	if ( is_wp_error( $r ) ) {
		return niptco_nipt_proxy_nocache( new WP_REST_Response( [ 'error' => 'upstream', 'detail' => $r->get_error_message() ], 502 ) );
	}

	$code = (int) wp_remote_retrieve_response_code( $r );
	$data = json_decode( wp_remote_retrieve_body( $r ), true );
	return niptco_nipt_proxy_nocache( new WP_REST_Response( is_array( $data ) ? $data : [ 'error' => 'bad_upstream' ], $code ?: 502 ) );
}

/*
 * Patientens processtatus (HD/provtagning ifylld?) ändras löpande men
 * token:et i URL:en är konstant → utan detta cachar webbläsaren/W3TC
 * GET-svaret och patienten ser gammal status (t.ex. "fyll i
 * hälsodeklarationen" fast den redan är inskickad). WP skickar bara
 * no-cache-headers på REST för inloggade – patienten är alltid utloggad.
 */
function niptco_nipt_proxy_nocache( WP_REST_Response $res ): WP_REST_Response {
	$res->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
	$res->header( 'Pragma', 'no-cache' );
	$res->header( 'Expires', '0' );
	return $res;
}

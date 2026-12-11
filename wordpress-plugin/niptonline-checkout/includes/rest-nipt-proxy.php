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
		'hd/answers'                     => 'GET',
		'hd/submit'                      => 'POST',
		'sampling-time/form'             => 'GET',
		'sampling-time/submit'           => 'POST',
		'niptonline/resend-process-link' => 'POST',
		// Reveal-sidan (/avslojande/): neutral status + "Visa". Könet följer bara med svaret på nipt-reveal/open.
		'nipt-reveal/status'             => 'GET',
		'nipt-reveal/open'               => 'POST',
		'nipt-reveal/share'              => 'POST',
	];
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'niptco/v1', '/nipt/(?P<path>[a-z0-9\-/]+)', [
		'methods'             => [ 'GET', 'POST' ],
		'callback'            => 'niptco_rest_nipt_proxy',
		'permission_callback' => '__return_true',
	] );
} );

/*
 * Redigerad provsvars-PDF. Eget anrop (inte i allowlisten ovan) eftersom svaret är binärt: PDF:en
 * hämtas server-till-server från minablodprover.se och skickas till patienten från niptonline.se,
 * så att patienten aldrig ser en annan domän. Token och personnummer går bara i POST-body.
 * Strypt per IP här (där patientens riktiga adress syns).
 */
add_action( 'rest_api_init', function () {
	register_rest_route( 'niptco/v1', '/nipt-pdf', [
		'methods'             => 'POST',
		'callback'            => 'niptco_rest_nipt_pdf',
		'permission_callback' => '__return_true',
	] );
} );

function niptco_rest_nipt_pdf( WP_REST_Request $req ) {
	return niptco_proxy_pdf( $req, 'nipt-delivery/pdf', 'niptco_pdf_rl_' );
}

// Allmänremiss (PDF som personalen laddat upp): samma skydd som provsvars-PDF:en, eget spärrfack i backend.
add_action( 'rest_api_init', function () {
	register_rest_route( 'niptco/v1', '/nipt-remiss', [
		'methods'             => 'POST',
		'callback'            => function ( WP_REST_Request $req ) { return niptco_proxy_pdf( $req, 'nipt-delivery/remiss', 'niptco_remiss_rl_' ); },
		'permission_callback' => '__return_true',
	] );
} );

// Reveal-sidans enkla läge: PDF med bara könsuppgiften (samma skydd, egen väg i backend).
add_action( 'rest_api_init', function () {
	register_rest_route( 'niptco/v1', '/nipt-reveal-pdf', [
		'methods'             => 'POST',
		'callback'            => function ( WP_REST_Request $req ) { return niptco_proxy_pdf( $req, 'nipt-reveal/pdf', 'niptco_rvpdf_rl_' ); },
		'permission_callback' => '__return_true',
	] );
} );

function niptco_proxy_pdf( WP_REST_Request $req, string $upstream_path, string $rl_prefix ) {
	$ip  = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
	$key = $rl_prefix . md5( $ip );
	$n   = (int) get_transient( $key );
	if ( $n >= 12 ) {
		return niptco_nipt_proxy_nocache( new WP_REST_Response( [ 'message' => 'För många försök. Vänta en stund och försök igen.' ], 429 ) );
	}
	set_transient( $key, $n + 1, 15 * MINUTE_IN_SECONDS );

	$body = $req->get_json_params();
	$body = is_array( $body ) ? $body : [];
	$r = wp_remote_post( niptco_backend_base() . '/wp-json/mbp/v1/' . $upstream_path, [
		'timeout' => 40,
		'headers' => [ 'Origin' => untrailingslashit( home_url() ), 'Content-Type' => 'application/json' ],
		'body'    => wp_json_encode( [
			'token' => (string) ( $body['token'] ?? '' ),
			'pnr'   => (string) ( $body['pnr'] ?? '' ),
		] ),
	] );
	if ( is_wp_error( $r ) ) {
		return niptco_nipt_proxy_nocache( new WP_REST_Response( [ 'message' => 'Kunde inte nå servern. Försök igen om en stund.' ], 502 ) );
	}

	$code = (int) wp_remote_retrieve_response_code( $r );
	$ct   = (string) wp_remote_retrieve_header( $r, 'content-type' );
	$raw  = (string) wp_remote_retrieve_body( $r );

	if ( $code === 200 && stripos( $ct, 'application/pdf' ) === 0 && strncmp( $raw, '%PDF-', 5 ) === 0 ) {
		// Ett lyckat hämtning räknas inte mot spärren.
		set_transient( $key, max( 0, $n ), 15 * MINUTE_IN_SECONDS );
		$disp = (string) wp_remote_retrieve_header( $r, 'content-disposition' );
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Length: ' . strlen( $raw ) );
		header( $disp !== '' ? 'Content-Disposition: ' . $disp : 'Content-Disposition: attachment; filename="provsvar.pdf"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: no-store' );
		header( 'Referrer-Policy: no-referrer' );
		echo $raw;
		exit;
	}

	$data = json_decode( $raw, true );
	return niptco_nipt_proxy_nocache( new WP_REST_Response( is_array( $data ) ? $data : [ 'message' => 'Något gick fel. Försök igen.' ], $code >= 400 ? $code : 502 ) );
}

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

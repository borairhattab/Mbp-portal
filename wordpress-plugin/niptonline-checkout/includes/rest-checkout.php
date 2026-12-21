<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/*
 * Server-side kassaproxy. Webbläsaren på niptonline.se POST:ar hit (samma
 * origin – ingen CORS), och den här koden vidarebefordrar server-till-
 * server till minablodprover.se:s mbp/v1/niptonline-endpoints. Anledning:
 * Simply.coms bot-vägg blockerar cross-origin-XHR direkt från webbläsaren
 * mot minablodprover.se, men wp_remote_* från niptonline.se:s PHP går igenom.
 *
 * Route:  POST /wp-json/niptco/v1/checkout
 *         → mbp/v1/niptonline/create-payment (skapar WC-order + Stripe
 *           PaymentIntent, krypterar personnummer). Svarar med
 *           { ok, order_id, order_key, client_secret }; webbläsaren
 *           bekräftar sedan PI:t med stripe.confirmPayment.
 *
 * Route:  POST /wp-json/niptco/v1/confirm   { order_id, order_key,
 *           payment_intent_id, verification_endpoint }
 *         Anropas efter ev. 3DS – triggar intent-uppslag/verifiering
 *         server-till-server så /tack blir självläkande.
 *
 * Route:  GET  /wp-json/niptco/v1/order-status?order=&key=
 *         Speglar mbp/v1/niptonline/order-status för /tack-pollningen.
 *
 * Route:  POST /wp-json/niptco/v1/ga-confirm   { order, key }
 *         Talar om för minablodprover.se att GA4-purchase redan fyrats i
 *         webbläsaren, så serverside-fallbacken (Measurement Protocol,
 *         schemalagd i mbp_portal_niptonline_finalize_order) inte
 *         dubbelräknar samma köp. Best effort, inget kritiskt svar behövs.
 */

add_action( 'rest_api_init', function () {
    register_rest_route( 'niptco/v1', '/checkout', [
        'methods'             => 'POST',
        'callback'            => 'niptco_rest_checkout',
        'permission_callback' => '__return_true',
    ] );
    register_rest_route( 'niptco/v1', '/confirm', [
        'methods'             => 'POST',
        'callback'            => 'niptco_rest_confirm',
        'permission_callback' => '__return_true',
    ] );
    register_rest_route( 'niptco/v1', '/validate-coupon', [
        'methods'             => 'POST',
        'callback'            => 'niptco_rest_validate_coupon',
        'permission_callback' => '__return_true',
    ] );
    register_rest_route( 'niptco/v1', '/order-status', [
        'methods'             => 'GET',
        'callback'            => 'niptco_rest_order_status',
        'permission_callback' => '__return_true',
        'args'                => [
            'order' => [ 'required' => true ],
            'key'   => [ 'required' => true ],
        ],
    ] );
    register_rest_route( 'niptco/v1', '/ga-confirm', [
        'methods'             => 'POST',
        'callback'            => 'niptco_rest_ga_confirm',
        'permission_callback' => '__return_true',
    ] );
} );

/**
 * Proxy: talar om för minablodprover.se att klienten redan hann skicka
 * GA4-purchase, så serverside-fallbacken inte dubbelräknar. Best effort –
 * tystar fel istället för att bubbla upp dem till webbläsaren, eftersom
 * /tack redan visat "betalt" oavsett vad som händer med den här pingen.
 */
function niptco_rest_ga_confirm( WP_REST_Request $req ) {
    $p = $req->get_json_params();
    if ( ! is_array( $p ) ) $p = $req->get_params();

    wp_remote_post( niptco_backend_base() . '/wp-json/mbp/v1/niptonline/ga-confirm', [
        'timeout' => 10,
        'headers' => [ 'Content-Type' => 'application/json' ],
        'body'    => wp_json_encode( [
            'order' => $p['order'] ?? '',
            'key'   => $p['key'] ?? '',
        ] ),
    ] );

    return new WP_REST_Response( [ 'ok' => true ], 200 );
}

/**
 * Proxy för rabattkod: speglar mbp/v1/niptonline/validate-coupon server-till-
 * server. Svaret är bara en förhandsvisning – det belopp som debiteras räknas
 * alltid om av create-payment på minablodprover.se.
 */
function niptco_rest_validate_coupon( WP_REST_Request $req ) {
    $p = $req->get_json_params();
    if ( ! is_array( $p ) ) $p = $req->get_params();

    $r = wp_remote_post( niptco_backend_base() . '/wp-json/mbp/v1/niptonline/validate-coupon', [
        'timeout' => 15,
        'headers' => [
            'Content-Type' => 'application/json',
            'Origin'       => untrailingslashit( home_url() ),
        ],
        'body'    => wp_json_encode( [
            'package_slug' => (string) ( $p['package_slug'] ?? '' ),
            'coupon'       => (string) ( $p['coupon'] ?? '' ),
            'email'        => (string) ( $p['email'] ?? '' ),
        ] + ( niptco_market_for_request( $p ) === 'NO' ? [ 'market' => 'NO' ] : [] ) ),
    ] );
    if ( is_wp_error( $r ) ) {
        return new WP_REST_Response( [ 'ok' => false, 'message' => 'Kunde inte kontrollera rabattkoden just nu. Försök igen.' ], 200 );
    }
    $data = json_decode( wp_remote_retrieve_body( $r ), true );
    if ( ! is_array( $data ) ) {
        return new WP_REST_Response( [ 'ok' => false, 'message' => 'Oväntat svar från servern. Försök igen.' ], 200 );
    }
    return new WP_REST_Response( $data, 200 );
}

/**
 * Proxy för /tack/: speglar mbp/v1/niptonline/order-status server-till-server
 * (webbläsaren kan inte nå minablodprover.se cross-origin, se not ovan).
 */
function niptco_rest_order_status( WP_REST_Request $req ) {
    $oid = absint( $req->get_param( 'order' ) );
    $key = (string) $req->get_param( 'key' );

    // Slutför ordern om Stripe-PI:t lyckats (ingen webhook uppsatt än) – gör
    // /tack självläkande även om webbläsaren stängdes innan /confirm.
    wp_remote_get( add_query_arg(
        [ 'order_id' => $oid, 'order_key' => $key ],
        niptco_backend_base() . '/wp-json/mbp/v1/niptonline/intent'
    ), [ 'timeout' => 15 ] );

    $url = add_query_arg(
        [ 'order' => $oid, 'key' => $key ],
        niptco_backend_base() . '/wp-json/mbp/v1/niptonline/order-status'
    );
    $r = wp_remote_get( $url, [ 'timeout' => 15 ] );
    if ( is_wp_error( $r ) ) {
        return new WP_REST_Response( [ 'error' => 'upstream' ], 502 );
    }
    $code = (int) wp_remote_retrieve_response_code( $r );
    $body = json_decode( wp_remote_retrieve_body( $r ), true );
    return new WP_REST_Response( is_array( $body ) ? $body : [ 'error' => 'bad' ], $code ?: 502 );
}

/**
 * Hämtar paketlistan (slug, namn, pris, included) från minablodprover.se
 * server-till-server och sparar den. Anropas ALDRIG från en kunds sidvisning om
 * det går att undvika (se niptco_get_packages) — första anropet mot en "kall"
 * minablodprover.se kunde ta ~2,2 s och blockerade hela kassasidan.
 * Sparas dels som transient (färsk kopia), dels som option (reservkopia).
 */
function niptco_fetch_packages(): array {
    // Norska kassan hämtar paketen i NOK (?market=NO) och har egna kopior. Svenska anropet är oförändrat.
    $no = niptco_market() === 'NO';
    $r = wp_remote_get( niptco_backend_base() . '/wp-json/mbp/v1/niptonline/packages' . ( $no ? '?market=NO' : '' ), [ 'timeout' => 15 ] );
    if ( is_wp_error( $r ) ) return [];
    $data = json_decode( wp_remote_retrieve_body( $r ), true );
    $pkgs = ( isset( $data['packages'] ) && is_array( $data['packages'] ) ) ? $data['packages'] : [];
    if ( $pkgs ) {
        set_transient( $no ? 'niptco_packages_no' : 'niptco_packages', $pkgs, 10 * MINUTE_IN_SECONDS );
        update_option( $no ? 'niptco_packages_fallback_no' : 'niptco_packages_fallback', $pkgs, false );
    }
    return $pkgs;
}

/**
 * Paketlistan till kassan (inlinas via wp_localize_script).
 * 1) Färsk transient → direkt.  2) Utgången → servera reservkopian direkt och
 * uppdatera EFTER att svaret skickats (kunden väntar aldrig).  3) Först när
 * ingen kopia alls finns hämtas den blockerande. Dessutom håller ett cron-jobb
 * (niptco_refresh_packages_cron, var 4:e minut) kopian färsk och minablodprover.se varm.
 * Efter prisändring: wp eval 'niptco_fetch_packages();' (inte bara transient delete).
 */
function niptco_get_packages(): array {
    $no = niptco_market() === 'NO';
    $cached = get_transient( $no ? 'niptco_packages_no' : 'niptco_packages' );
    if ( is_array( $cached ) && $cached ) return $cached;

    $stale = get_option( $no ? 'niptco_packages_fallback_no' : 'niptco_packages_fallback' );
    if ( is_array( $stale ) && $stale ) {
        niptco_refresh_after_response();
        return $stale;
    }
    return niptco_fetch_packages();
}

function niptco_refresh_after_response(): void {
    static $queued = false;
    if ( $queued ) return;
    $queued = true;
    add_action( 'shutdown', function () {
        if ( get_transient( 'niptco_pkg_lock' ) ) return;
        set_transient( 'niptco_pkg_lock', 1, 60 );
        // Släpp kunden först (LiteSpeed/FPM), hämta sedan.
        if ( function_exists( 'fastcgi_finish_request' ) ) {
            fastcgi_finish_request();
        } elseif ( function_exists( 'litespeed_finish_request' ) ) {
            litespeed_finish_request();
        }
        niptco_fetch_packages();
        delete_transient( 'niptco_pkg_lock' );
    }, 99 );
}

add_filter( 'cron_schedules', function ( $s ) {
    $s['niptco_4min'] = [ 'interval' => 240, 'display' => 'Var 4:e minut (niptonline-checkout)' ];
    return $s;
} );
add_action( 'niptco_refresh_packages_cron', 'niptco_fetch_packages' );
add_action( 'init', function () {
    if ( ! wp_next_scheduled( 'niptco_refresh_packages_cron' ) ) {
        wp_schedule_event( time() + 60, 'niptco_4min', 'niptco_refresh_packages_cron' );
    }
} );

function niptco_rest_checkout( WP_REST_Request $req ) {
    // Vidarebefordrar till mbp/v1/niptonline/create-payment på minablodprover.se
    // (skapar WC-order + Stripe PaymentIntent direkt). Webbläsaren bekraftar
    // sedan PI:t med stripe.confirmPayment. Se rest/niptonline-shop.php.
    $p = $req->get_json_params();
    if ( ! is_array( $p ) ) $p = $req->get_params();
    // Marknaden bestäms av sajten (niptonline.no), aldrig av webbläsaren. Svenska anrop får ingen ny parameter.
    if ( niptco_market_for_request( $p ) === 'NO' ) $p['market'] = 'NO'; else unset( $p['market'] );

    $r = wp_remote_post( niptco_backend_base() . '/wp-json/mbp/v1/niptonline/create-payment', [
        'timeout' => 30,
        'headers' => [
            'Content-Type' => 'application/json',
            'Origin'       => untrailingslashit( home_url() ),
        ],
        'body'    => wp_json_encode( $p ),
    ] );
    if ( is_wp_error( $r ) ) {
        return niptco_checkout_err( 'Kunde inte na betalningen just nu. Forsok igen om en stund.', $r->get_error_message() );
    }
    $code = (int) wp_remote_retrieve_response_code( $r );
    $data = json_decode( wp_remote_retrieve_body( $r ), true );
    if ( ! is_array( $data ) ) {
        return niptco_checkout_err( 'Ovantat svar fran servern. Forsok igen.', 'create-payment http ' . $code );
    }
    if ( empty( $data['ok'] ) ) {
        return new WP_REST_Response( [ 'ok' => false, 'message' => $data['message'] ?? 'Kunde inte starta betalningen.' ], 200 );
    }

    return new WP_REST_Response( [
        'ok'            => true,
        'order_id'      => $data['order_id'] ?? 0,
        'order_key'     => $data['order_key'] ?? '',
        'client_secret' => $data['client_secret'] ?? '',
    ], 200 );
}

/**
 * Efter att webbläsaren klarat 3DS: trigga minablodprover.se:s
 * wc_stripe_verify_intent server-till-server (den bekräftar PaymentIntent
 * och sätter order-status), och verifiera att ordern nu är betald.
 */
function niptco_rest_confirm( WP_REST_Request $req ) {
    $p = $req->get_json_params();
    if ( ! is_array( $p ) ) $p = $req->get_params();

    $order_id  = absint( $p['order_id'] ?? 0 );
    $order_key = sanitize_text_field( $p['order_key'] ?? '' );
    $vurl      = esc_url_raw( $p['verification_endpoint'] ?? '' );
    if ( ! $order_id || ! $order_key ) {
        return new WP_REST_Response( [ 'ok' => false, 'message' => 'Saknar orderuppgifter.' ], 200 );
    }

    // 1. Trigga ev. klassisk verifierings-endpoint (deferred PM-flödet).
    if ( $vurl && strpos( $vurl, niptco_backend_base() ) === 0 ) {
        wp_remote_get( $vurl, [
            'timeout'     => 30,
            'redirection' => 0,
            'headers'     => [ 'Origin' => untrailingslashit( home_url() ) ],
        ] );
    }

    // 2. Fråga intent-tillståndet – den endpointen slutför ordern om PI:t
    //    hunnit bli 'succeeded' (vi har ingen Stripe-webhook uppsatt än).
    $ir = wp_remote_get( add_query_arg(
        [ 'order_id' => $order_id, 'order_key' => $order_key ],
        niptco_backend_base() . '/wp-json/mbp/v1/niptonline/intent'
    ), [ 'timeout' => 20 ] );
    $idata = is_wp_error( $ir ) ? [] : json_decode( wp_remote_retrieve_body( $ir ), true );

    if ( is_array( $idata ) && ! empty( $idata['paid'] ) ) {
        return new WP_REST_Response( [ 'ok' => true ], 200 );
    }
    // Kan behöva några sekunder. /tack pollar vidare.
    return new WP_REST_Response( [ 'ok' => true, 'pending' => true ], 200 );
}

/* ---------------- helpers ---------------- */

function niptco_checkout_err( string $msg, string $detail = '' ) {
    if ( $detail !== '' ) {
        error_log( 'niptco checkout: ' . $msg . ' :: ' . $detail );
    }
    return new WP_REST_Response( [ 'ok' => false, 'message' => $msg ], 200 );
}

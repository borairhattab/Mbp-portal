<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// REST-namespaces som ska vara nåbara cross-origin: vårt eget mbp/v1-API,
// och WooCommerce Store API (headless kassa på niptonline.se, Fas 3).
function mbp_portal_is_cors_route( string $path_or_route ): bool {
    return strpos( $path_or_route, '/mbp/v1' ) !== false
        || strpos( $path_or_route, '/wc/store' ) !== false;
}

// Hantera OPTIONS preflight TIDIGT, innan WordPress hinner skicka sin egen header
add_action( 'init', function () {
    if ( isset( $_SERVER['REQUEST_METHOD'] ) && $_SERVER['REQUEST_METHOD'] === 'OPTIONS' &&
         mbp_portal_is_cors_route( $_SERVER['REQUEST_URI'] ?? '' ) ) {
        mbp_portal_send_cors_headers();
        status_header( 200 );
        exit;
    }
} );

// Överskrid WordPresss standardmässiga wildcard Access-Control-Allow-Origin
// för mbp/v1- och wc/store-routes så att credentials-cookies fungerar.
add_filter( 'rest_pre_serve_request', function ( $served, $result, $request ) {
    if ( mbp_portal_is_cors_route( $request->get_route() ) ) {
        mbp_portal_send_cors_headers();
    }
    return $served;
}, 10, 3 );

function mbp_portal_send_cors_headers(): void {
    $origin  = MBP_PORTAL_ORIGIN;
    $allowed = $_SERVER['HTTP_ORIGIN'] ?? '';

    // niptonline.se pratar med samma backend headless (se docs/niptonline-plan.md,
    // Fas 2/3) och behöver därför också stå på allowlistan, precis som localhost
    // under utveckling.
    $brand_origins = [ 'https://niptonline.se', 'https://www.niptonline.se' ];
    $dev_origins   = [ 'http://localhost:5173', 'http://localhost:3000' ];
    if ( in_array( $allowed, array_merge( $brand_origins, $dev_origins ), true ) ) {
        $origin = $allowed;
    }

    header( 'Access-Control-Allow-Origin: ' . $origin );
    header( 'Access-Control-Allow-Credentials: true' );
    header( 'Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS' );
    // Cart-Token/Nonce: WooCommerce Store API:s egna headers för att hålla
    // varukorgs-sessionen vid liv cross-origin (ingen delad cookie-domän).
    header( 'Access-Control-Allow-Headers: Content-Type, X-WP-Nonce, X-MBP-Actor, Accept, Cart-Token, Nonce' );
    header( 'Access-Control-Expose-Headers: X-WP-Total, X-WP-TotalPages, Cart-Token, Nonce' );
    header( 'Vary: Origin' );
}

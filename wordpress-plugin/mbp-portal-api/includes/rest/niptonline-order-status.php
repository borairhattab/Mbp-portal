<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/*
 * Publik, minimal orderstatus-endpoint för niptonline.se:s /tack/-sida
 * (se docs/niptonline-plan.md, Fas 3).
 *
 * /tack/ ligger på niptonline.se och kan inte läsa minablodprover.se:s
 * session/cookies, så den bekräftar betald status via ett cross-origin-GET
 * hit med order-id + order_key – samma delade hemlighet som WooCommerce
 * själv skyddar sin order-received-sida med. Endpointen returnerar bara
 * det /tack/ behöver för att visa "betalning mottagen" eller "väntar";
 * ingen patient-/personuppgift. Enbart niptonline-märkta ordrar svarar,
 * och alla felfall ger samma 404 (ingen order-id-enumerering).
 *
 * CORS: /mbp/v1-routes är redan cross-origin-öppnade för niptonline.se i
 * includes/cors.php (Fas 2), så inget extra behövs här.
 */

define( 'MBP_NOL_RATE_MAX',    120 );
define( 'MBP_NOL_RATE_WINDOW', 5 * MINUTE_IN_SECONDS );

function mbp_portal_register_niptonline_order_status_routes(): void {
    register_rest_route( 'mbp/v1', '/niptonline/order-status', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_niptonline_order_status',
        'permission_callback' => '__return_true',
        'args'                => [
            'order' => [ 'required' => true ],
            'key'   => [ 'required' => true ],
        ],
    ] );
}

function mbp_portal_niptonline_order_status( WP_REST_Request $req ) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $rl = 'mbp_nol_rl_' . md5( (string) $ip );
    $hits = (int) get_transient( $rl );
    if ( $hits >= MBP_NOL_RATE_MAX ) {
        return new WP_Error( 'mbp_rate_limited', 'För många förfrågningar. Vänta en stund.', [ 'status' => 429 ] );
    }
    set_transient( $rl, $hits + 1, MBP_NOL_RATE_WINDOW );

    // Enhetligt avslag oavsett orsak – avslöja inte om ett order-id finns.
    $deny = static function () {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    };

    $id    = absint( $req->get_param( 'order' ) );
    $key   = (string) $req->get_param( 'key' );
    $order = $id ? wc_get_order( $id ) : null;

    if ( ! ( $order instanceof WC_Order ) ) return $deny();
    if ( $key === '' || ! hash_equals( $order->get_order_key(), $key ) ) return $deny();
    if ( $order->get_meta( '_mbp_brand' ) !== 'niptonline' ) return $deny();

    return rest_ensure_response( [
        'status'       => $order->get_status(),   // pending / failed / processing / completed …
        'paid'         => (bool) $order->is_paid(),
        'total'        => $order->get_total(),
        'currency'     => $order->get_currency(),
        'order_number' => (string) $order->get_order_number(),
    ] );
}

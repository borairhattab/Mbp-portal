<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/*
 * Personalportalen: närmaste provtagningsställen för en niptonline-order, samma uppgifter som patienten ser på sin sida.
 *
 * Klinikdatan (Provio-synk) och postnummertabellen ligger på niptonline.se (plugin niptonline-checkout,
 * POST niptco/v1/clinics-near). Det här endpointet slår upp ordens postnummer (leverans-, annars faktureringsadress),
 * frågar niptonline.se server-till-server (bara postnumret skickas, inga patientuppgifter) och skickar svaret vidare.
 * Resultatet cachas 30 min per postnummer.
 */
add_action( 'rest_api_init', function () {
    register_rest_route( 'mbp/v1', '/orders/(?P<id>\d+)/nearest-clinics', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_staff_nearest_clinics',
        'permission_callback' => 'mbp_portal_auth_required',
    ] );
} );

function mbp_portal_staff_nearest_clinics( WP_REST_Request $req ) {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }
    if ( $order->get_meta( '_mbp_brand' ) !== 'niptonline' ) {
        return new WP_Error( 'mbp_bad_request', 'Gäller bara niptonline-ordrar.', [ 'status' => 400 ] );
    }
    $zip = preg_replace( '/\D/', '', (string) ( $order->get_shipping_postcode() ?: $order->get_billing_postcode() ) );
    if ( ! preg_match( '/^\d{5}$/', $zip ) ) {
        return rest_ensure_response( [ 'ok' => false, 'reason' => 'no_postcode' ] );
    }

    $key = 'mbp_nc_' . $zip;
    $hit = get_transient( $key );
    if ( is_array( $hit ) ) return rest_ensure_response( $hit );

    $r = wp_remote_post( rtrim( MBP_NIPTONLINE_ORIGIN, '/' ) . '/wp-json/niptco/v1/clinics-near', [
        'timeout' => 15,
        'headers' => [ 'Content-Type' => 'application/json', 'Origin' => MBP_NIPTONLINE_ORIGIN ],
        'body'    => wp_json_encode( [ 'postcode' => $zip ] ),
    ] );
    if ( is_wp_error( $r ) || (int) wp_remote_retrieve_response_code( $r ) !== 200 ) {
        return rest_ensure_response( [ 'ok' => false, 'reason' => 'upstream' ] );
    }
    $d = json_decode( wp_remote_retrieve_body( $r ), true );
    if ( ! is_array( $d ) ) return rest_ensure_response( [ 'ok' => false, 'reason' => 'upstream' ] );

    if ( ! empty( $d['ok'] ) ) set_transient( $key, $d, 30 * MINUTE_IN_SECONDS );
    return rest_ensure_response( $d );
}

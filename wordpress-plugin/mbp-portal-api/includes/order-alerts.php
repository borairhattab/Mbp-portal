<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/*
 * Aviseringar till ägaren via SMS (46elks) – oberoende av e-post.
 *
 * Bakgrund: 2026-11-13 föll två ordermejl för order #3816 bort (Simplys SMTP
 * svarade "Server configuration error") och ingen märkte det. Larmet här
 * fungerar även när e-post är nere:
 *
 *  1. "Ny order": ett SMS när en niptonline-order blir betald (status
 *     "Behandlas"), en gång per order. Ingen persondata i texten.
 *  2. "Ordermejl misslyckades": SMS + en händelse i portalens klocka när ett
 *     WooCommerce-mejl för en order inte kunde skickas.
 *
 * Inställningar (option mbp_alerts): newOrderSms, mailFailSms, number.
 * Ägaren ändrar dem under Telefoni. Använder 46elks-kopplingen i telephony.php.
 */

define( 'MBP_ALERT_MAILFAIL_SMS_PER_HOUR', 5 );

/** Inställningar med standardvärden. Numret faller tillbaka på ägarens sparade mobil / vidarekopplingsnumret. */
function mbp_alerts_settings(): array {
    $s = (array) get_option( 'mbp_alerts', [] );
    $number = (string) ( $s['number'] ?? '' );
    if ( $number === '' ) {
        $map = (array) get_option( 'mbp_tel_user_mobiles', [] );
        $first = reset( $map );
        $number = $first ? (string) $first : (string) mbp_tel_forwarding_state()['number'];
    }
    return [
        'newOrderSms' => (bool) ( $s['newOrderSms'] ?? true ),
        'mailFailSms' => (bool) ( $s['mailFailSms'] ?? true ),
        'number'      => $number,
    ];
}

/** Skickar ett SMS till ägaren. Returnerar true om 46elks tog emot det. */
function mbp_alerts_send_sms( string $text ): bool {
    $set = mbp_alerts_settings();
    $to  = $set['number'] !== '' ? mbp_tel_normalize( $set['number'] ) : null;
    if ( ! $to || mbp_tel_creds() === null ) return false;

    $res = mbp_tel_elks( 'POST', '/sms', [
        'from'    => mbp_tel_sms_sender(),
        'to'      => $to,
        'message' => $text,
    ] );
    if ( is_wp_error( $res ) ) {
        error_log( '[mbp-alerts] SMS misslyckades: ' . $res->get_error_message() );
        return false;
    }
    mbp_tel_log_insert( [
        'kind' => 'sms', 'direction' => 'out', 'peer' => $to,
        'body_enc' => mbp_portal_encrypt_message( $text ),
        'elks_id'  => isset( $res['id'] ) ? (string) $res['id'] : null, 'status' => 'alert',
    ] );
    return true;
}

/* ---------- 1. Ny niptonline-order ---------- */

add_action( 'woocommerce_order_status_processing', 'mbp_alerts_new_order', 20, 2 );
function mbp_alerts_new_order( $order_id, $order = null ): void {
    $order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
    if ( ! $order || $order->get_meta( '_mbp_brand' ) !== 'niptonline' ) return;
    if ( $order->get_meta( '_mbp_alert_neworder_sms' ) ) return;

    $set = mbp_alerts_settings();
    if ( ! $set['newOrderSms'] ) return;

    // Markera först så att ett dubbelt statusbyte aldrig ger två SMS.
    $order->update_meta_data( '_mbp_alert_neworder_sms', current_time( 'mysql' ) );
    $order->save();

    $pkg = '';
    foreach ( $order->get_items() as $item ) { $pkg = (string) $item->get_name(); break; }
    $pkg = trim( preg_replace( '/^NIPT test online\s*-\s*/u', '', $pkg ) );

    $text = sprintf( 'Ny order %s%s, %s %s.', mbp_portal_order_label( $order ), $pkg !== '' ? ' (' . $pkg . ')' : '', (int) round( (float) $order->get_total() ), mbp_portal_order_market( $order ) === 'NO' ? 'NOK' : 'kr' );
    mbp_alerts_send_sms( $text );
}

/* ---------- 2. Ordermejl som inte gick iväg ---------- */

add_action( 'woocommerce_email_sent', 'mbp_alerts_email_sent', 20, 3 );
function mbp_alerts_email_sent( $success, $email_id = '', $email = null ): void {
    if ( $success ) return;
    $order = ( $email && isset( $email->object ) && $email->object instanceof WC_Order ) ? $email->object : null;
    if ( ! $order ) return;

    $oid = $order->get_id();
    // En händelse/ett SMS per order och mejltyp (WC kan trigga om samma mejl flera gånger).
    $key = 'mbp_alert_mf_' . md5( $oid . '|' . $email_id );
    if ( get_transient( $key ) ) return;
    set_transient( $key, 1, 6 * HOUR_IN_SECONDS );

    mbp_portal_insert_order_event( $oid, 'email_failed' );

    $set = mbp_alerts_settings();
    if ( ! $set['mailFailSms'] ) return;

    // Skydd mot SMS-kaskad vid ett längre mejlstopp.
    $n = (int) get_transient( 'mbp_alert_mf_sms_count' );
    if ( $n >= MBP_ALERT_MAILFAIL_SMS_PER_HOUR ) return;
    set_transient( 'mbp_alert_mf_sms_count', $n + 1, HOUR_IN_SECONDS );

    $title = $email && method_exists( $email, 'get_title' ) ? (string) $email->get_title() : (string) $email_id;
    mbp_alerts_send_sms( sprintf( 'OBS: mejlet "%s" för order %s kunde inte skickas. Kolla ordern i portalen.', $title, mbp_portal_order_label( $order ) ) );
}

/* ---------- REST (ägare) ---------- */

add_action( 'rest_api_init', function () {
    register_rest_route( 'mbp/v1', '/telephony/alerts', [
        'methods' => 'POST', 'callback' => 'mbp_alerts_route_save', 'permission_callback' => 'mbp_portal_agare_required',
    ] );
    register_rest_route( 'mbp/v1', '/telephony/alerts/test', [
        'methods' => 'POST', 'callback' => 'mbp_alerts_route_test', 'permission_callback' => 'mbp_portal_agare_required',
    ] );
} );

function mbp_alerts_route_save( WP_REST_Request $req ) {
    $cur = mbp_alerts_settings();
    $new = [
        'newOrderSms' => $req->has_param( 'newOrderSms' ) ? (bool) $req->get_param( 'newOrderSms' ) : $cur['newOrderSms'],
        'mailFailSms' => $req->has_param( 'mailFailSms' ) ? (bool) $req->get_param( 'mailFailSms' ) : $cur['mailFailSms'],
        'number'      => $cur['number'],
    ];
    if ( $req->has_param( 'number' ) ) {
        $raw = trim( (string) $req->get_param( 'number' ) );
        $n   = $raw === '' ? '' : mbp_tel_normalize( $raw );
        if ( $raw !== '' && ! $n ) return new WP_Error( 'mbp_alert_bad_number', 'Ogiltigt telefonnummer.', [ 'status' => 400 ] );
        $new['number'] = (string) $n;
    }
    update_option( 'mbp_alerts', $new, false );
    return rest_ensure_response( [ 'alerts' => mbp_alerts_settings() ] );
}

function mbp_alerts_route_test( WP_REST_Request $req ) {
    $ok = mbp_alerts_send_sms( 'Test: aviseringar från NiptOnline-portalen fungerar.' );
    if ( ! $ok ) return new WP_Error( 'mbp_alert_send_failed', 'Kunde inte skicka. Kontrollera nummer och 46elks-koppling.', [ 'status' => 502 ] );
    return rest_ensure_response( [ 'ok' => true ] );
}

<?php
/**
 * Partner-API (Provitalia): rättelse av ett provsvar på SAMMA order.
 *
 * Två vägar, båda bakom en ägarbrytare (option mbp_pv_corrections, AV som standard, tills
 * Provitalia sagt att de tar emot händelserna):
 *
 *  A. Personalen laddar upp en ny PDF på en redan kvitterad order (egen rättelse). Filen sparas
 *     som ny version, kvittensen nollställs (ordern är result_ready igen) och händelsen
 *     result_corrected skickas. Den gamla filen raderas (bara metadata sparas i historiken).
 *  B. Provitalia begär rättelse: POST /partner/orders/{id}/correction-request { request_id, reason }.
 *     Begäran syns i portalen på ordern (badge, filter, mejl/SMS). Personalen rättar (väg A, då
 *     blir begäran "corrected") eller avslår (händelsen correction_declined).
 *
 * Inga personuppgifter i anropet eller i händelserna. Orsaken är en fast lista, ingen fritext.
 * Så länge en begäran är öppen kan varken patientuppgifter eller PDF raderas (se partner-results.php).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const MBP_PV_CORRECTION_REASONS = [
    'wrong_file'    => 'Fel fil',
    'wrong_patient' => 'Fel patient (avvikelse)',
    'unreadable'    => 'Oläslig fil',
    'incomplete'    => 'Ofullständigt provsvar',
    'other'         => 'Annan orsak',
];

/* =============================================================
   BRYTARE OCH DATA
   ============================================================= */

function mbp_pv_corr_enabled(): bool {
    $o = get_option( 'mbp_pv_corrections' );
    return is_array( $o ) && ! empty( $o['enabled'] );
}

/** Alla begäranden på ordern, äldst först. */
function mbp_pv_corr_all( WC_Order $order ): array {
    $raw = $order->get_meta( '_mbp_pv_corrections' );
    $l   = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
    return is_array( $l ) ? array_values( $l ) : [];
}

function mbp_pv_corr_save( WC_Order $order, array $list ): void {
    $order->update_meta_data( '_mbp_pv_corrections', wp_json_encode( array_values( $list ) ) );
    $order->save();
}

/** Den öppna begäran (högst en åt gången) eller null. */
function mbp_pv_corr_open( WC_Order $order ): ?array {
    foreach ( mbp_pv_corr_all( $order ) as $c ) if ( ( $c['state'] ?? '' ) === 'open' ) return $c;
    return null;
}

/** Senaste begäran eller null. */
function mbp_pv_corr_latest( WC_Order $order ): ?array {
    $l = mbp_pv_corr_all( $order );
    return $l ? $l[ count( $l ) - 1 ] : null;
}

/** Begäran så som partnern får se den. */
function mbp_pv_corr_public( array $c ): array {
    return [
        'request_id'   => (string) $c['request_id'],
        'reason'       => (string) $c['reason'],
        'requested_at' => $c['requested_at'] ?? null,
        'state'        => (string) $c['state'],
    ];
}

/** Begäran så som portalen får se den. */
function mbp_pv_corr_view( WC_Order $order ): ?array {
    $c = mbp_pv_corr_latest( $order );
    if ( ! $c ) return null;
    return [
        'requestId'   => (string) $c['request_id'],
        'reason'      => (string) $c['reason'],
        'reasonLabel' => MBP_PV_CORRECTION_REASONS[ $c['reason'] ] ?? (string) $c['reason'],
        'state'       => (string) $c['state'],
        'requestedAt' => $c['requested_at'] ?? null,
        'resolvedAt'  => $c['resolved_at'] ?? null,
        'resolvedBy'  => $c['resolved_by'] ?? null,
        'count'       => count( mbp_pv_corr_all( $order ) ),
    ];
}

/* =============================================================
   NOTIS TILL PERSONALEN
   ============================================================= */

function mbp_pv_corr_notify( WC_Order $order, array $c ): void {
    $num   = $order->get_order_number();
    $label = MBP_PV_CORRECTION_REASONS[ $c['reason'] ] ?? $c['reason'];
    try {
        if ( function_exists( 'mbp_portal_insert_order_event' ) ) mbp_portal_insert_order_event( $order->get_id(), 'correction_requested' );
    } catch ( \Throwable $e ) { /* notisen får aldrig stoppa begäran */ }

    try {
        $to = '';
        $s  = get_option( 'woocommerce_new_order_settings' );
        if ( is_array( $s ) && ! empty( $s['recipient'] ) ) $to = (string) $s['recipient'];
        if ( $to === '' ) $to = (string) get_option( 'admin_email' );
        if ( $to !== '' && function_exists( 'wp_mail' ) ) {
            $body = "Provitalia har begärt rättelse av provsvaret på order #{$num}.\n\nOrsak: {$label}\n\nÖppna ordern i portalen, ladda upp en rättad PDF eller avslå begäran.";
            if ( $c['reason'] === 'wrong_patient' ) $body .= "\n\nOBS: orsaken är Fel patient. Det kan betyda att en annan patients provsvar har skickats till Provitalia. Hantera det som en avvikelse och be Provitalia radera den felaktiga filen.";
            wp_mail( $to, "Rättelse begärd: Provitalia-order #{$num}", $body );
        }
    } catch ( \Throwable $e ) { /* se ovan */ }

    try {
        if ( function_exists( 'mbp_alerts_send_sms' ) && function_exists( 'mbp_alerts_settings' ) && mbp_alerts_settings()['newOrderSms'] ) {
            mbp_alerts_send_sms( "Rättelse begärd på Provitalia-order #{$num} ({$label}). Öppna portalen." );
        }
    } catch ( \Throwable $e ) { /* se ovan */ }
}

/* =============================================================
   B. PARTNER: BEGÄR RÄTTELSE
   ============================================================= */

function mbp_pv_partner_correction_request( WP_REST_Request $req ) {
    if ( ! mbp_pv_corr_enabled() ) {
        return new WP_Error( 'corrections_disabled', 'Rättelse på samma order är inte påslagen än.', [ 'status' => 403 ] );
    }
    $pid   = (string) $req['partner_order_id'];
    $order = mbp_partner_valid_partner_order_id( $pid ) ? mbp_partner_find_order( $pid ) : null;
    if ( ! $order ) return new WP_Error( 'order_not_found', 'Ordern finns inte.', [ 'status' => 404 ] );

    $body = $req->get_json_params();
    $body = is_array( $body ) ? $body : [];
    $rid  = $body['request_id'] ?? null;
    $why  = $body['reason'] ?? null;
    $errors = [];
    if ( ! is_string( $rid ) || ! preg_match( '/^[A-Za-z0-9._:\-]{1,64}$/', $rid ) ) $errors['request_id'] = '1 till 64 tecken ur A-Z a-z 0-9 . _ : -';
    if ( ! is_string( $why ) || ! isset( MBP_PV_CORRECTION_REASONS[ $why ] ) ) $errors['reason'] = 'Ett av: ' . implode( ', ', array_keys( MBP_PV_CORRECTION_REASONS ) );
    if ( $errors ) return new WP_Error( 'validation_failed', 'Ogiltiga fält.', [ 'status' => 422, 'errors' => $errors ] );

    // Samma request_id igen: samma svar, ingen ny begäran.
    foreach ( mbp_pv_corr_all( $order ) as $c ) {
        if ( $c['request_id'] === $rid ) {
            return new WP_REST_Response( mbp_partner_order_view( $order ), 200 );
        }
    }
    if ( $order->get_meta( '_mbp_pv_data_deleted_at' ) ) {
        return new WP_Error( 'result_purged', 'Ordern är raderad hos oss. Lägg en ny order för rättelsen.', [ 'status' => 409 ] );
    }
    if ( mbp_pv_corr_open( $order ) ) {
        return new WP_Error( 'correction_open', 'En begäran om rättelse är redan öppen på ordern.', [ 'status' => 409 ] );
    }
    if ( ! $order->get_meta( '_mbp_pv_result_acked_at' ) ) {
        return new WP_Error( 'not_correctable', 'Ordern har inget kvitterat provsvar.', [ 'status' => 409 ] );
    }

    $c    = [ 'request_id' => $rid, 'reason' => $why, 'requested_at' => gmdate( 'c' ), 'state' => 'open' ];
    $list = mbp_pv_corr_all( $order );
    $list[] = $c;
    mbp_pv_corr_save( $order, $list );
    $order->add_order_note( sprintf( 'Provitalia begärde rättelse av provsvaret (%s).', MBP_PV_CORRECTION_REASONS[ $why ] ), false );
    mbp_pv_corr_notify( $order, $c );
    return new WP_REST_Response( mbp_partner_order_view( $order ), 201 );
}

/* =============================================================
   A. VID UPPLADDNING AV NY FIL EFTER KVITTENS (anropas från partner-results.php)
   ============================================================= */

/** Markerar en öppen begäran som rättad och skickar result_corrected. */
function mbp_pv_corr_on_uploaded( WC_Order $order, array $meta, string $by ): void {
    $list = mbp_pv_corr_all( $order );
    $had  = false;
    foreach ( $list as $i => $c ) {
        if ( ( $c['state'] ?? '' ) !== 'open' ) continue;
        $list[ $i ]['state']       = 'corrected';
        $list[ $i ]['resolved_at'] = gmdate( 'c' );
        $list[ $i ]['resolved_by'] = $by;
        $had = true;
    }
    if ( $had ) mbp_pv_corr_save( $order, $list );
    $order->add_order_note( sprintf( 'Rättat provsvar (version %d, PDF, %s) uppladdat av %s.%s', (int) $meta['versions'], size_format( $meta['size'] ), $by !== '' ? $by : '?', $had ? ' Begäran från Provitalia är besvarad.' : ' (Egen rättelse, ingen begäran från Provitalia.)' ), false );
    mbp_pv_wh_enqueue( $order, 'result_corrected' );
}

/* =============================================================
   PERSONAL: AVSLÅ BEGÄRAN, BRYTARE
   ============================================================= */

function mbp_pv_rest_correction_decline( WP_REST_Request $req ) {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || ! mbp_portal_is_provitalia_order( $order ) ) return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    $list = mbp_pv_corr_all( $order );
    $op   = (array) mbp_portal_get_current_user();
    $by   = (string) ( $op['name'] ?? '' );
    $done = false;
    foreach ( $list as $i => $c ) {
        if ( ( $c['state'] ?? '' ) !== 'open' ) continue;
        $list[ $i ]['state']       = 'declined';
        $list[ $i ]['resolved_at'] = gmdate( 'c' );
        $list[ $i ]['resolved_by'] = $by;
        $done = true;
    }
    if ( ! $done ) return new WP_Error( 'mbp_not_allowed', 'Ingen öppen begäran om rättelse.', [ 'status' => 409 ] );
    mbp_pv_corr_save( $order, $list );
    $order->add_order_note( 'Begäran om rättelse avslogs av ' . ( $by !== '' ? $by : '?' ) . ' (filen bedömdes vara rätt).', false );
    mbp_portal_write_extended_log( 'PROVITALIA-RATTELSE-AVSLAGEN', $order->get_id(), $op );
    mbp_pv_wh_enqueue( $order, 'correction_declined' );
    return rest_ensure_response( [ 'provitalia' => mbp_pv_order_view( $order ) ] );
}

function mbp_pv_rest_corrections_get( WP_REST_Request $req ) {
    return rest_ensure_response( [ 'enabled' => mbp_pv_corr_enabled() ] );
}

function mbp_pv_rest_corrections_put( WP_REST_Request $req ) {
    $on = (bool) rest_sanitize_boolean( $req->get_param( 'enabled' ) );
    update_option( 'mbp_pv_corrections', [ 'enabled' => $on ], false );
    mbp_portal_write_extended_log( $on ? 'PROVITALIA-RATTELSE-PA' : 'PROVITALIA-RATTELSE-AV', 0, (array) mbp_portal_get_current_user() );
    return rest_ensure_response( [ 'enabled' => mbp_pv_corr_enabled() ] );
}

/* =============================================================
   ROUTER
   ============================================================= */

function mbp_portal_register_partner_correction_routes(): void {
    $ns    = 'mbp/v1';
    $auth  = 'mbp_portal_auth_required';
    $owner = 'mbp_portal_agare_required';

    register_rest_route( $ns, '/partner/orders/(?P<partner_order_id>[A-Za-z0-9._:\-]{1,64})/correction-request', [
        'methods' => 'POST', 'callback' => 'mbp_pv_partner_correction_request', 'permission_callback' => 'mbp_partner_authenticate',
    ] );
    register_rest_route( $ns, '/orders/(?P<id>\d+)/provitalia/correction/decline', [
        'methods' => 'POST', 'callback' => 'mbp_pv_rest_correction_decline', 'permission_callback' => $auth,
    ] );
    register_rest_route( $ns, '/partner-corrections', [
        [ 'methods' => 'GET', 'callback' => 'mbp_pv_rest_corrections_get', 'permission_callback' => $owner ],
        [ 'methods' => 'PUT', 'callback' => 'mbp_pv_rest_corrections_put', 'permission_callback' => $owner ],
    ] );
}

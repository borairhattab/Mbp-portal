<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function mbp_portal_register_pnr_routes(): void {
    $ns   = 'mbp/v1';
    $auth = 'mbp_portal_auth_required';

    register_rest_route( $ns, '/orders/(?P<id>\d+)/pnr', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_pnr_masked',
        'permission_callback' => $auth,
    ] );

    register_rest_route( $ns, '/orders/(?P<id>\d+)/pnr/reveal', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_pnr_reveal',
        'permission_callback' => $auth,
    ] );

    register_rest_route( $ns, '/orders/(?P<id>\d+)/giddir', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_giddir_move',
        'permission_callback' => $auth,
    ] );
}

/* ---------- Dekryptering (speglar mbp-pnr-secure) ---------- */

function mbp_portal_get_pnr_key(): ?string {
    if ( ! defined( 'MBP_PNR_KEY_B64' ) ) return null;
    $raw = base64_decode( MBP_PNR_KEY_B64, true );
    return ( $raw && strlen( $raw ) === 32 ) ? $raw : null;
}

function mbp_portal_decrypt_pnr( string $payload ): ?string {
    $key = mbp_portal_get_pnr_key();
    if ( ! $key ) return null;

    // AES-256-GCM fallback
    if ( strpos( $payload, 'gcm:' ) === 0 ) {
        $raw = base64_decode( substr( $payload, 4 ), true );
        if ( $raw === false || strlen( $raw ) < 29 ) return null;
        $iv     = substr( $raw, 0, 12 );
        $tag    = substr( $raw, 12, 16 );
        $ct     = substr( $raw, 28 );
        $plain  = openssl_decrypt( $ct, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
        return $plain !== false ? $plain : null;
    }

    // libsodium secretbox
    if ( function_exists( 'sodium_crypto_secretbox_open' ) ) {
        $raw = base64_decode( $payload, true );
        if ( $raw === false || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) return null;
        $nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
        $cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
        $plain  = sodium_crypto_secretbox_open( $cipher, $nonce, $key );
        return $plain !== false ? $plain : null;
    }

    return null;
}

function mbp_portal_mask_pnr( string $pnr12 ): string {
    if ( strlen( $pnr12 ) === 11 ) return substr( $pnr12, 0, 6 ) . '-*****'; // norskt: födelsedatumet syns, resten döljs
    return substr( $pnr12, 0, 8 ) . '-****';
}

// Hjälpfunktion för orders.php: maskar direkt från krypterat värde
function mbp_portal_mask_from_enc( string $enc ): string {
    $plain = mbp_portal_decrypt_pnr( $enc );
    return $plain ? mbp_portal_mask_pnr( $plain ) : '';
}

/* ---------- Handlers ---------- */

function mbp_portal_pnr_masked( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }

    $enc = $order->get_meta( '_mbp_pnr_enc' );
    if ( ! $enc ) {
        return rest_ensure_response( [ 'pnr_masked' => null, 'redacted' => true ] );
    }

    $masked = $order->get_meta( '_mbp_pnr_masked' ) ?: mbp_portal_mask_from_enc( $enc );
    return rest_ensure_response( [ 'pnr_masked' => $masked, 'redacted' => false ] );
}

function mbp_portal_pnr_reveal( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }

    $enc = $order->get_meta( '_mbp_pnr_enc' );
    if ( ! $enc ) {
        return new WP_Error( 'mbp_no_pnr', 'Personnumret är raderat.', [ 'status' => 404 ] );
    }

    if ( ! mbp_portal_get_pnr_key() ) {
        return new WP_Error( 'mbp_no_key', 'Krypteringsnyckeln (MBP_PNR_KEY_B64) saknas i wp-config.php.', [ 'status' => 500 ] );
    }

    $plain = mbp_portal_decrypt_pnr( $enc );
    if ( ! $plain ) {
        return new WP_Error( 'mbp_decrypt_failed', 'Dekryptering misslyckades.', [ 'status' => 500 ] );
    }

    // Logga dekryptering
    $operator = mbp_portal_get_current_user();
    mbp_portal_write_extended_log( 'PNR-DEKRYPTERING', $order->get_id(), $operator );

    $out = [
        'pnr'      => $plain,
        'order_id' => $order->get_id(),
    ];
    // Provitalia: längd/vikt (om Provitalia skickat dem) följer med samma loggade dekryptering. Används av LabPortalen-knappen (eGFR).
    if ( function_exists( 'mbp_portal_is_provitalia_order' ) && mbp_portal_is_provitalia_order( $order ) && $order->get_meta( '_mbp_pv_body_enc' ) ) {
        $bp = mbp_portal_decrypt_pnr( (string) $order->get_meta( '_mbp_pv_body_enc' ) );
        $bd = $bp ? json_decode( $bp, true ) : null;
        if ( is_array( $bd ) ) {
            if ( isset( $bd['height_cm'] ) ) $out['heightCm'] = (int) $bd['height_cm'];
            if ( isset( $bd['weight_kg'] ) ) $out['weightKg'] = (float) $bd['weight_kg'];
        }
    }
    return rest_ensure_response( $out );
}

function mbp_portal_giddir_move( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }

    // Provitalia-ordrar: personnumret (och övriga patientuppgifter) ligger kvar tills Provitalia
    // har kvitterat att de hämtat provsvaret. Aldrig via "flytta till journal".
    if ( mbp_portal_is_provitalia_order( $order ) ) {
        return new WP_Error( 'mbp_provitalia_keep_pnr', 'Provitalia-ordrar raderas först när Provitalia har kvitterat hämtat provsvar.', [ 'status' => 403 ] );
    }

    $enc = $order->get_meta( '_mbp_pnr_enc' );
    if ( ! $enc ) {
        return rest_ensure_response( [
            'ok'       => true,
            'already'  => true,
            'giddirAt' => $order->get_meta( '_mbp_giddir_moved_at' ),
        ] );
    }

    $operator = mbp_portal_get_current_user();
    $ip       = mbp_portal_get_client_ip();

    // Radera personnummer
    $order->delete_meta_data( '_mbp_pnr_enc' );
    $order->delete_meta_data( '_mbp_pnr_masked' );

    // Sätt timestamp-flagga
    $moved_at = current_time( 'mysql' );
    $order->update_meta_data( '_mbp_giddir_moved_at', $moved_at );
    $order->save();

    // Logga radering
    if ( function_exists( 'mbp_log_delete_access' ) ) {
        mbp_log_delete_access( $order->get_id() );
    }
    mbp_portal_write_extended_log( 'RADERING', $order->get_id(), $operator );

    $order->add_order_note(
        sprintf( 'MBP Portal: Personnummer raderat av %s (IP: %s). Flytt till Giddir bekräftad.', $operator['name'], $ip ),
        false
    );
    $order->save();

    return rest_ensure_response( [
        'ok'       => true,
        'giddirAt' => $moved_at,
    ] );
}

/* ---------- Utökad loggning ---------- */

function mbp_portal_write_extended_log( string $action, int $order_id, array $operator ): void {
    $ip      = mbp_portal_get_client_ip();
    $message = sprintf(
        'Portal-%s av "%s" <%s> (roll: %s, IP: %s) för order %d',
        $action, $operator['name'], $operator['email'], $operator['role'], $ip, $order_id
    );

    if ( function_exists( 'mbp_wc_log' ) ) {
        mbp_wc_log( $message );
    }

    global $wpdb;
    $wpdb->insert(
        $wpdb->prefix . 'mbp_portal_access_log',
        [
            'user_id'      => (int) $operator['id'],
            'action'       => $action,
            'order_number' => (string) $order_id,
            'ip'           => $ip,
            'created_at'   => current_time( 'mysql' ),
        ],
        [ '%d', '%s', '%s', '%s', '%s' ]
    );
}

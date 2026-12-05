<?php
/**
 * Partner-API (Provitalia): avbryta, ångra och radera en order.
 *
 * Tre åtgärder i portalen, alla bara för Provitalia-ordrar:
 *   1. Avbryt order     – WooCommerce-status "cancelled". Provitalia ser `status: cancelled` när de frågar om ordern (de
 *                          frågar redan regelbundet), så ingen ny händelse eller ändring hos dem behövs. Kan ångras.
 *   2. Ångra avbrytande – ordern får sin förra status tillbaka (tills ordern raderats).
 *   3. Radera hela ordern – bara ägare, bara avbruten order som inte kvitterats och inte fakturerats. Ordern, PDF-filen,
 *                          patientens rad i Analytics samt orderns händelser/meddelanden i portalen raderas.
 *                          Kvar blir (a) en "gravsten" med Provitalias eget order-id och tidpunkter (inga personuppgifter),
 *                          så att Provitalia fortsatt får `cancelled` i stället för 404, och (b) åtkomstloggen (sparas för evigt).
 *
 * Patientuppgifter och PDF på en avbruten order kan också raderas för sig (utan kvittens) via befintliga raderingen.
 * Vi kontaktar aldrig patienten, vare sig vid avbrytande eller radering: allt går via Provitalia.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const MBP_PV_CANCEL_REASONS = [
    'duplicate'       => 'Dubblett (samma patient lagd två gånger)',
    'wrong_order'     => 'Felaktig order',
    'patient_declined' => 'Patienten ska inte provtas',
    'test'            => 'Testorder',
    'other'           => 'Annan anledning',
];

/* =============================================================
   STATUS OCH VILLKOR
   ============================================================= */

/** Är ordern avbruten (av oss eller i WooCommerce)? */
function mbp_pv_is_cancelled( WC_Order $o ): bool {
    return in_array( $o->get_status(), [ 'cancelled', 'failed', 'refunded' ], true );
}

/** Orsak (på svenska) till att ordern inte kan avbrytas, eller '' om den kan. */
function mbp_pv_cancel_block_reason( WC_Order $o ): string {
    if ( ! mbp_portal_is_provitalia_order( $o ) ) return 'Gäller bara Provitalia-ordrar.';
    if ( mbp_pv_is_cancelled( $o ) ) return 'Ordern är redan avbruten.';
    if ( $o->get_meta( '_mbp_pv_result_acked_at' ) ) return 'Provitalia har redan kvitterat provsvaret. En levererad order avbryts inte; radera i stället patientuppgifterna när det är dags.';
    if ( function_exists( 'mbp_pv_corr_open' ) && mbp_pv_corr_open( $o ) ) return 'Provitalia har begärt rättelse. Hantera begäran först.';
    if ( $o->get_meta( '_mbp_pv_invoiced_at' ) ) return 'Ordern är markerad som fakturerad. Ta bort faktureringsmarkeringen först.';
    return '';
}

function mbp_pv_can_cancel( WC_Order $o ): bool { return mbp_pv_cancel_block_reason( $o ) === ''; }

/** Kan avbrytandet ångras? (avbruten av oss, ordern finns kvar) */
function mbp_pv_can_restore( WC_Order $o ): bool {
    return mbp_portal_is_provitalia_order( $o ) && (bool) $o->get_meta( '_mbp_pv_cancelled_at' ) && $o->get_status() === 'cancelled'
        && ! $o->get_meta( '_mbp_pv_data_deleted_at' ) && ! $o->get_meta( '_mbp_pv_result_purged_at' );
}

/** Orsak till att hela ordern inte kan raderas, eller '' om den kan. */
function mbp_pv_destroy_block_reason( WC_Order $o ): string {
    if ( ! mbp_portal_is_provitalia_order( $o ) ) return 'Gäller bara Provitalia-ordrar.';
    if ( ! mbp_pv_is_cancelled( $o ) ) return 'Avbryt ordern först. Bara en avbruten order kan raderas helt.';
    if ( $o->get_meta( '_mbp_pv_result_acked_at' ) ) return 'Provitalia har kvitterat provsvaret. En levererad order raderas inte helt; radera patientuppgifterna i stället.';
    if ( $o->get_meta( '_mbp_pv_invoiced_at' ) ) return 'Ordern är markerad som fakturerad. Den raderas inte helt.';
    if ( mbp_pv_has_deviation( $o->get_id() ) ) return 'Det finns en avvikelserapport kopplad till ordern. Den raderas inte helt.';
    return '';
}

function mbp_pv_can_destroy( WC_Order $o ): bool { return mbp_pv_destroy_block_reason( $o ) === ''; }

/** Finns en avvikelserapport som pekar på ordern? (kvalitetsunderlag som inte ska tappa sin koppling) */
function mbp_pv_has_deviation( int $order_id ): bool {
    global $wpdb;
    $t = $wpdb->prefix . 'mbp_deviation_reports';
    if ( ! $wpdb->get_var( "SHOW TABLES LIKE '{$t}'" ) ) return false;
    return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE order_id = %d", $order_id ) ) > 0;
}

/** Portalens bild av avbrytandet (null om ordern inte avbrutits av oss). */
function mbp_pv_cancel_view( WC_Order $o ): ?array {
    $at = (string) $o->get_meta( '_mbp_pv_cancelled_at' );
    if ( $at === '' ) return null;
    $r = (string) $o->get_meta( '_mbp_pv_cancel_reason' );
    return [
        'cancelledAt' => $at,
        'cancelledBy' => (string) $o->get_meta( '_mbp_pv_cancelled_by' ) ?: null,
        'reason'      => $r ?: null,
        'reasonLabel' => MBP_PV_CANCEL_REASONS[ $r ] ?? null,
    ];
}

/** Knappar/villkor till portalen. */
function mbp_pv_cancel_flags( WC_Order $o ): array {
    $cb = mbp_pv_cancel_block_reason( $o );
    $db = mbp_pv_destroy_block_reason( $o );
    return [
        'cancel'          => mbp_pv_cancel_view( $o ),
        'cancelled'       => mbp_pv_is_cancelled( $o ),
        'canCancel'       => $cb === '',
        'cancelBlocked'   => ( $cb !== '' && ! mbp_pv_is_cancelled( $o ) ) ? $cb : null,
        'canRestore'      => mbp_pv_can_restore( $o ),
        'canDestroy'      => $db === '',
        'destroyBlocked'  => $db !== '' ? $db : null,
        'remissSent'      => (bool) $o->get_meta( '_mbp_remisser_done_at' ),
        // Gäller även ordrar utan provsvar (avbrutna ordrar har ofta ingen PDF), därför här och inte bara i result.
        'canDeletePatient' => mbp_pv_can_delete_patient( $o ),
    ];
}

/* =============================================================
   AVBRYTA / ÅNGRA
   ============================================================= */

/** @return true|WP_Error */
function mbp_pv_cancel_order( WC_Order $o, string $reason, array $operator ) {
    $block = mbp_pv_cancel_block_reason( $o );
    if ( $block !== '' ) return new WP_Error( 'mbp_not_allowed', $block, [ 'status' => 409 ] );
    if ( ! isset( MBP_PV_CANCEL_REASONS[ $reason ] ) ) return new WP_Error( 'mbp_bad_request', 'Välj en anledning.', [ 'status' => 400 ] );
    $by = (string) ( $operator['name'] ?? '' );

    $o->update_meta_data( '_mbp_pv_cancel_prev_status', $o->get_status() );
    $o->update_meta_data( '_mbp_pv_cancelled_at', gmdate( 'c' ) );
    $o->update_meta_data( '_mbp_pv_cancelled_by', $by );
    $o->update_meta_data( '_mbp_pv_cancel_reason', $reason );
    $o->set_status( 'cancelled', 'Provitalia-ordern avbröts av ' . $by . ' (' . MBP_PV_CANCEL_REASONS[ $reason ] . ').' );
    $o->save();
    $o->add_order_note( 'Order avbruten' . ( $by !== '' ? ' av ' . $by : '' ) . ': ' . MBP_PV_CANCEL_REASONS[ $reason ] . '. Provitalia ser status "cancelled" när de frågar om ordern.', false );
    mbp_portal_write_extended_log( 'PROVITALIA-ORDER-AVBRUTEN', $o->get_id(), $operator );
    return true;
}

/** @return true|WP_Error */
function mbp_pv_restore_order( WC_Order $o, array $operator ) {
    if ( ! mbp_pv_can_restore( $o ) ) return new WP_Error( 'mbp_not_allowed', 'Avbrytandet kan inte ångras.', [ 'status' => 409 ] );
    $by   = (string) ( $operator['name'] ?? '' );
    $prev = (string) $o->get_meta( '_mbp_pv_cancel_prev_status' );
    if ( ! in_array( $prev, [ 'pending', 'on-hold', 'processing', 'completed' ], true ) ) $prev = 'processing';
    foreach ( [ '_mbp_pv_cancelled_at', '_mbp_pv_cancelled_by', '_mbp_pv_cancel_reason', '_mbp_pv_cancel_prev_status' ] as $k ) $o->delete_meta_data( $k );
    $o->set_status( $prev, 'Avbrytandet ångrades av ' . $by . '.' );
    $o->save();
    $o->add_order_note( 'Avbrytandet ångrades' . ( $by !== '' ? ' av ' . $by : '' ) . '. Provitalia ser ordern som öppen igen.', false );
    mbp_portal_write_extended_log( 'PROVITALIA-ORDER-AVBROTT-ANGRAT', $o->get_id(), $operator );
    return true;
}

/* =============================================================
   GRAVSTEN (efter radering): Provitalias eget order-id, inga personuppgifter
   ============================================================= */

function mbp_pv_tombstones(): array {
    $t = get_option( 'mbp_pv_tombstones', [] );
    return is_array( $t ) ? $t : [];
}

function mbp_pv_tombstone( string $partner_order_id ): ?array {
    $t = mbp_pv_tombstones();
    return isset( $t[ $partner_order_id ] ) && is_array( $t[ $partner_order_id ] ) ? $t[ $partner_order_id ] : null;
}

/** Vad Provitalia ser när de frågar om en raderad, avbruten order. */
function mbp_pv_tombstone_view( string $partner_order_id, array $t ): array {
    return [
        'partner_order_id' => $partner_order_id,
        'order_number'     => null,
        'package'          => (string) ( $t['package'] ?? '' ),
        'status'           => 'cancelled',
        'created_at'       => $t['created_at'] ?? null,
        'cancelled_at'     => $t['cancelled_at'] ?? null,
        'deleted'          => true,
    ];
}

/* =============================================================
   RADERA HELA ORDERN
   ============================================================= */

/** Raderar PDF-filerna på disk som hör till ordern (även äldre versioner om några finns kvar). */
function mbp_pv_destroy_files( WC_Order $o ): void {
    $m = function_exists( 'mbp_pv_result_meta' ) ? mbp_pv_result_meta( $o ) : null;
    if ( $m && ! empty( $m['file'] ) ) @unlink( mbp_pv_result_dir() . '/' . basename( (string) $m['file'] ) );
}

/** @return true|WP_Error */
function mbp_pv_destroy_order( WC_Order $o, string $confirm, array $operator ) {
    global $wpdb;
    $block = mbp_pv_destroy_block_reason( $o );
    if ( $block !== '' ) return new WP_Error( 'mbp_not_allowed', $block, [ 'status' => 409 ] );
    $id = $o->get_id();
    if ( ! mbp_portal_order_input_matches( $o, $confirm ) ) {
        return new WP_Error( 'mbp_confirm_mismatch', 'Skriv ordernumret för att bekräfta raderingen.', [ 'status' => 400 ] );
    }

    // 1. Gravstenen först: lyckas den inte raderar vi inget (annars skulle Provitalia få 404 i stället för "cancelled").
    $pid = (string) $o->get_meta( '_mbp_partner_order_id' );
    if ( $pid !== '' ) {
        $t    = mbp_pv_tombstones();
        $made = $o->get_date_created();
        $t[ $pid ] = [
            'package'      => (string) $o->get_meta( '_mbp_partner_package_key' ),
            'created_at'   => $made ? gmdate( 'c', $made->getTimestamp() ) : null,
            'cancelled_at' => (string) $o->get_meta( '_mbp_pv_cancelled_at' ) ?: gmdate( 'c' ),
            'deleted_at'   => gmdate( 'c' ),
        ];
        update_option( 'mbp_pv_tombstones', $t, false );
        if ( ! isset( mbp_pv_tombstones()[ $pid ] ) ) return new WP_Error( 'mbp_failed', 'Kunde inte spara gravstenen. Inget raderades.', [ 'status' => 500 ] );
    }

    // 2. Patientens rad i Analytics, PDF-filen, orderns händelser och meddelanden i portalen.
    if ( function_exists( 'mbp_pv_wipe_lookup' ) ) mbp_pv_wipe_lookup( $id );
    mbp_pv_destroy_files( $o );
    foreach ( [ 'mbp_portal_order_events', 'mbp_portal_messages' ] as $tbl ) {
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}{$tbl} WHERE order_id = %d", $id ) );
    }

    // 3. Själva ordern (permanent, inte papperskorg).
    $ok = $o->delete( true );
    if ( ! $ok ) {
        if ( $pid !== '' ) { $t = mbp_pv_tombstones(); unset( $t[ $pid ] ); update_option( 'mbp_pv_tombstones', $t, false ); }
        return new WP_Error( 'mbp_failed', 'Ordern kunde inte raderas.', [ 'status' => 500 ] );
    }
    mbp_portal_write_extended_log( 'PROVITALIA-ORDER-RADERAD', $id, $operator );
    return true;
}

/* =============================================================
   REST
   ============================================================= */

function mbp_pv_cancel_load( WP_REST_Request $req ) {
    $o = wc_get_order( (int) $req['id'] );
    if ( ! $o || ! mbp_portal_is_provitalia_order( $o ) ) return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    return $o;
}

function mbp_pv_rest_cancel( WP_REST_Request $req ) {
    $o = mbp_pv_cancel_load( $req );
    if ( is_wp_error( $o ) ) return $o;
    $r = mbp_pv_cancel_order( $o, (string) $req->get_param( 'reason' ), (array) mbp_portal_get_current_user() );
    if ( is_wp_error( $r ) ) return $r;
    return rest_ensure_response( [ 'ok' => true, 'provitalia' => mbp_pv_order_view( wc_get_order( $o->get_id() ) ) ] );
}

function mbp_pv_rest_restore( WP_REST_Request $req ) {
    $o = mbp_pv_cancel_load( $req );
    if ( is_wp_error( $o ) ) return $o;
    $r = mbp_pv_restore_order( $o, (array) mbp_portal_get_current_user() );
    if ( is_wp_error( $r ) ) return $r;
    return rest_ensure_response( [ 'ok' => true, 'provitalia' => mbp_pv_order_view( wc_get_order( $o->get_id() ) ) ] );
}

function mbp_pv_rest_destroy( WP_REST_Request $req ) {
    $o = mbp_pv_cancel_load( $req );
    if ( is_wp_error( $o ) ) return $o;
    $r = mbp_pv_destroy_order( $o, (string) $req->get_param( 'confirm' ), (array) mbp_portal_get_current_user() );
    if ( is_wp_error( $r ) ) return $r;
    return rest_ensure_response( [ 'ok' => true, 'deleted' => true ] );
}

function mbp_portal_register_partner_cancel_routes(): void {
    $ns    = 'mbp/v1';
    $auth  = 'mbp_portal_auth_required';
    $owner = 'mbp_portal_agare_required';

    register_rest_route( $ns, '/orders/(?P<id>\d+)/provitalia/cancel',  [ 'methods' => 'POST', 'callback' => 'mbp_pv_rest_cancel',  'permission_callback' => $auth ] );
    register_rest_route( $ns, '/orders/(?P<id>\d+)/provitalia/restore', [ 'methods' => 'POST', 'callback' => 'mbp_pv_rest_restore', 'permission_callback' => $auth ] );
    register_rest_route( $ns, '/orders/(?P<id>\d+)/provitalia/destroy', [ 'methods' => 'POST', 'callback' => 'mbp_pv_rest_destroy', 'permission_callback' => $owner ] );
}

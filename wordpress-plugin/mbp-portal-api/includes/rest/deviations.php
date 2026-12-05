<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   AVVIKELSEHANTERING
   Alla inloggade (agare + lakare) kan rapportera en avvikelse.
   Bara agare (MAL-funktionen) ser inkomna rapporter och bedömer
   allvarlighetsgrad/Lex Maria. Fritextinnehållet krypteras
   (deviation-crypto.php) i två separata blobbar: report_enc sätts
   en gång vid rapportering, assessment_enc kan sparas om flera
   gånger även efter att status blivit "handled" (löpande
   uppföljning). Se docs/avvikelsehantering-plan.md.
   ============================================================= */

function mbp_portal_register_deviation_routes(): void {
    $ns = 'mbp/v1';

    register_rest_route( $ns, '/deviations', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_submit_deviation',
        'permission_callback' => 'mbp_portal_auth_required',
    ] );

    register_rest_route( $ns, '/deviations', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_list_deviations',
        'permission_callback' => 'mbp_portal_agare_required',
    ] );

    register_rest_route( $ns, '/deviations/unhandled-count', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_deviation_unhandled_count',
        'permission_callback' => 'mbp_portal_agare_required',
    ] );

    register_rest_route( $ns, '/deviations/(?P<id>\d+)', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_get_deviation_route',
        'permission_callback' => 'mbp_portal_agare_required',
    ] );

    register_rest_route( $ns, '/deviations/(?P<id>\d+)/assess', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_assess_deviation',
        'permission_callback' => 'mbp_portal_agare_required',
    ] );
}

/* =============================================================
   HJÄLPFUNKTIONER
   ============================================================= */

function mbp_portal_deviation_text( ?string $val, int $max = 4000 ): string {
    $val = trim( (string) ( $val ?? '' ) );
    return mb_strlen( $val ) > $max ? mb_substr( $val, 0, $max ) : $val;
}

function mbp_portal_deviation_order_summary( ?int $order_id ): array {
    if ( ! $order_id ) return [ 'orderId' => null, 'orderNumber' => null, 'orderLabel' => null ];
    $order = wc_get_order( $order_id );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) return [ 'orderId' => null, 'orderNumber' => null, 'orderLabel' => null ];
    return [ 'orderId' => $order->get_id(), 'orderNumber' => $order->get_order_number(), 'orderLabel' => mbp_portal_order_label( $order ) ];
}

function mbp_portal_deviation_reporter_summary( int $user_id ): array {
    $user = mbp_portal_get_user_by_id( $user_id );
    return $user
        ? [ 'id' => (int) $user['id'], 'name' => $user['name'], 'email' => $user['email'] ]
        : [ 'id' => $user_id, 'name' => 'Okänd', 'email' => '' ];
}

/**
 * Loggar en avvikelseåtgärd i den befintliga åtkomstloggen. order_number-
 * fältet återanvänds för att hålla avvikelse-id (samma trick som pnr.php
 * gör med order-id i mbp_portal_write_extended_log()).
 */
function mbp_portal_write_deviation_log( string $action, int $deviation_id, array $operator ): void {
    global $wpdb;
    $wpdb->insert(
        $wpdb->prefix . 'mbp_portal_access_log',
        [
            'user_id'      => (int) $operator['id'],
            'action'       => $action,
            'order_number' => 'avvikelse-' . $deviation_id,
            'ip'           => mbp_portal_get_client_ip(),
            'created_at'   => current_time( 'mysql' ),
        ],
        [ '%d', '%s', '%s', '%s', '%s' ]
    );
}

/* =============================================================
   RAPPORTERA (alla roller)
   ============================================================= */

function mbp_portal_submit_deviation( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $what_happened = mbp_portal_deviation_text( $req->get_param( 'whatHappened' ) );
    if ( $what_happened === '' ) {
        return new WP_Error( 'mbp_bad_request', 'Fältet "Vad hände" är obligatoriskt.', [ 'status' => 400 ] );
    }

    $order_id = $req->get_param( 'orderId' ) ? (int) $req->get_param( 'orderId' ) : null;
    $order    = mbp_portal_deviation_order_summary( $order_id );

    $payload = [
        'whatHappened'  => $what_happened,
        'probableCause' => mbp_portal_deviation_text( $req->get_param( 'probableCause' ) ),
        'howDiscovered' => mbp_portal_deviation_text( $req->get_param( 'howDiscovered' ) ),
        'consequence'   => mbp_portal_deviation_text( $req->get_param( 'consequence' ) ),
        'preventable'   => mbp_portal_deviation_text( $req->get_param( 'preventable' ) ),
        'patientRef'    => $order['orderId'] ? '' : mbp_portal_deviation_text( $req->get_param( 'patientRef' ), 255 ),
    ];

    $enc = mbp_portal_encrypt_deviation( wp_json_encode( $payload ) );
    if ( ! $enc ) {
        return new WP_Error( 'mbp_no_key', 'Krypteringsnyckeln (MBP_AVVIKELSE_KEY_B64) saknas i wp-config.php.', [ 'status' => 500 ] );
    }

    $event_date_raw = (string) ( $req->get_param( 'eventDate' ) ?? '' );
    $event_date     = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $event_date_raw ) ? $event_date_raw : null;

    $operator = mbp_portal_get_current_user();
    $id       = mbp_portal_insert_deviation( (int) $operator['id'], $order['orderId'], $event_date, $enc );

    mbp_portal_write_deviation_log( 'AVVIKELSE-RAPPORTERAD', $id, $operator );

    return rest_ensure_response( [ 'ok' => true, 'id' => $id ] );
}

/* =============================================================
   GRANSKA / BEDÖMA (bara agare)
   ============================================================= */

function mbp_portal_list_deviations( WP_REST_Request $req ): WP_REST_Response {
    $status = $req->get_param( 'status' ) === 'handled' ? 'handled' : 'open';
    $rows   = mbp_portal_get_deviations( $status );

    $out = [];
    foreach ( $rows as $row ) {
        $plain   = mbp_portal_decrypt_deviation( $row['report_enc'] );
        $decoded = $plain ? json_decode( $plain, true ) : null;
        $summary = is_array( $decoded ) ? mb_substr( (string) ( $decoded['whatHappened'] ?? '' ), 0, 140 ) : '';

        $out[] = array_merge(
            [
                'id'          => (int) $row['id'],
                'createdAt'   => mbp_portal_wp_datetime_to_iso( $row['created_at'] ),
                'eventDate'   => $row['event_date'],
                'reporter'    => mbp_portal_deviation_reporter_summary( (int) $row['reporter_user_id'] ),
                'severity'    => $row['severity'],
                'lexMaria'    => $row['lex_maria'],
                'status'      => $row['status'],
                'summary'     => $summary,
            ],
            mbp_portal_deviation_order_summary( $row['order_id'] ? (int) $row['order_id'] : null )
        );
    }

    return rest_ensure_response( $out );
}

function mbp_portal_deviation_unhandled_count( WP_REST_Request $req ): WP_REST_Response {
    return rest_ensure_response( [ 'count' => mbp_portal_get_unhandled_deviation_count() ] );
}

function mbp_portal_format_deviation_detail( array $row ): array {
    $report  = mbp_portal_decrypt_deviation( $row['report_enc'] );
    $report  = $report ? ( json_decode( $report, true ) ?: [] ) : [];

    $assessment = null;
    if ( $row['assessment_enc'] ) {
        $plain      = mbp_portal_decrypt_deviation( $row['assessment_enc'] );
        $assessment = $plain ? ( json_decode( $plain, true ) ?: null ) : null;
    }

    return array_merge(
        [
            'id'                 => (int) $row['id'],
            'createdAt'          => mbp_portal_wp_datetime_to_iso( $row['created_at'] ),
            'eventDate'          => $row['event_date'],
            'reporter'           => mbp_portal_deviation_reporter_summary( (int) $row['reporter_user_id'] ),
            'whatHappened'       => $report['whatHappened'] ?? '',
            'probableCause'      => $report['probableCause'] ?? '',
            'howDiscovered'      => $report['howDiscovered'] ?? '',
            'consequence'        => $report['consequence'] ?? '',
            'preventable'        => $report['preventable'] ?? '',
            'patientRef'         => $report['patientRef'] ?? '',
            'severity'           => $row['severity'],
            'lexMaria'           => $row['lex_maria'],
            'status'             => $row['status'],
            'assessment'         => $assessment ? [
                'lexMariaMotivation' => $assessment['lexMariaMotivation'] ?? '',
                'action'             => $assessment['action'] ?? '',
                'followupNotes'      => $assessment['followupNotes'] ?? '',
            ] : null,
            'assessedBy'         => $row['assessed_by'] ? mbp_portal_deviation_reporter_summary( (int) $row['assessed_by'] ) : null,
            'assessedAt'         => $row['assessed_at'] ? mbp_portal_wp_datetime_to_iso( $row['assessed_at'] ) : null,
        ],
        mbp_portal_deviation_order_summary( $row['order_id'] ? (int) $row['order_id'] : null )
    );
}

function mbp_portal_get_deviation_route( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $row = mbp_portal_get_deviation( (int) $req['id'] );
    if ( ! $row ) {
        return new WP_Error( 'mbp_not_found', 'Avvikelserapporten hittades inte.', [ 'status' => 404 ] );
    }

    mbp_portal_write_deviation_log( 'AVVIKELSE-OPPNAD', (int) $row['id'], mbp_portal_get_current_user() );

    return rest_ensure_response( mbp_portal_format_deviation_detail( $row ) );
}

function mbp_portal_assess_deviation( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $row = mbp_portal_get_deviation( (int) $req['id'] );
    if ( ! $row ) {
        return new WP_Error( 'mbp_not_found', 'Avvikelserapporten hittades inte.', [ 'status' => 404 ] );
    }

    $severity = (string) ( $req->get_param( 'severity' ) ?? '' );
    if ( ! in_array( $severity, [ 'lindrig', 'mattlig', 'allvarlig' ], true ) ) {
        return new WP_Error( 'mbp_bad_request', 'Ogiltig allvarlighetsgrad.', [ 'status' => 400 ] );
    }

    $lex_maria             = (string) ( $req->get_param( 'lexMaria' ) ?? 'none' );
    $lex_maria_motivation  = mbp_portal_deviation_text( $req->get_param( 'lexMariaMotivation' ) );
    if ( $severity === 'allvarlig' ) {
        if ( ! in_array( $lex_maria, [ 'ja', 'nej' ], true ) ) {
            return new WP_Error( 'mbp_bad_request', 'Lex Maria-bedömning (Ja/Nej) krävs vid Allvarlig.', [ 'status' => 400 ] );
        }
        if ( $lex_maria_motivation === '' ) {
            return new WP_Error( 'mbp_bad_request', 'Motivering till IVO krävs vid Lex Maria-bedömning.', [ 'status' => 400 ] );
        }
    } else {
        $lex_maria = 'none';
    }

    $assessment_payload = [
        'lexMariaMotivation' => $lex_maria_motivation,
        'action'             => mbp_portal_deviation_text( $req->get_param( 'action' ) ),
        'followupNotes'      => mbp_portal_deviation_text( $req->get_param( 'followupNotes' ) ),
    ];

    $enc = mbp_portal_encrypt_deviation( wp_json_encode( $assessment_payload ) );
    if ( ! $enc ) {
        return new WP_Error( 'mbp_no_key', 'Krypteringsnyckeln (MBP_AVVIKELSE_KEY_B64) saknas i wp-config.php.', [ 'status' => 500 ] );
    }

    $operator = mbp_portal_get_current_user();
    mbp_portal_save_deviation_assessment( (int) $row['id'], [
        'severity'       => $severity,
        'lex_maria'      => $lex_maria,
        'assessment_enc' => $enc,
        'assessed_by'    => (int) $operator['id'],
    ] );

    mbp_portal_write_deviation_log( 'AVVIKELSE-HANTERAD', (int) $row['id'], $operator );

    $updated = mbp_portal_get_deviation( (int) $row['id'] );
    return rest_ensure_response( mbp_portal_format_deviation_detail( $updated ) );
}

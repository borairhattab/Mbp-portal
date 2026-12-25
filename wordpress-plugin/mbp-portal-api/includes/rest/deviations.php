<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   AVVIKELSEHANTERING
   Alla inloggade (agare + lakare) kan rapportera en avvikelse, för vilken verksamhet som helst. Klinikanvändare
   (klinikportalen) kan också rapportera, men bara för de verksamheter kliniken har samarbete kring och bara med
   kliniken egna ordrar (includes/deviation-scope.php). Kliniken ser aldrig inkomna rapporter efter inskick.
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

    // Klinikportalen (egen inloggning, klinik-id kommer alltid från inloggningen, aldrig från anropet)
    register_rest_route( $ns, '/clinic/deviations/options', [
        'methods'             => 'GET',
        'callback'            => 'mbp_clinic_deviation_options',
        'permission_callback' => 'mbp_clinic_auth_required',
    ] );
    register_rest_route( $ns, '/clinic/deviations/orders', [
        'methods'             => 'GET',
        'callback'            => 'mbp_clinic_deviation_orders',
        'permission_callback' => 'mbp_clinic_auth_required',
    ] );
    register_rest_route( $ns, '/clinic/deviations', [
        'methods'             => 'POST',
        'callback'            => 'mbp_clinic_deviation_submit',
        'permission_callback' => 'mbp_clinic_auth_required',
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

/** Rapportören: personal (mbp_portal_users) eller klinikanvändare (mbp_clinic_users). Id-serierna är skilda, så typen avgör. */
function mbp_portal_deviation_reporter_summary( int $user_id, string $type = 'staff', ?int $clinic_id = null ): array {
    if ( $type === 'clinic' ) {
        $cu     = mbp_clinic_user_get( $user_id );
        $clinic = mbp_clinic_get( (int) ( $cu['clinic_id'] ?? $clinic_id ?? 0 ) );
        return [ 'id' => $user_id, 'name' => $cu ? mbp_clinic_user_label( $cu ) : 'Okänd klinikanvändare', 'email' => '', 'clinic' => $clinic ? $clinic['name'] : null ];
    }
    $user = mbp_portal_get_user_by_id( $user_id );
    $out  = $user
        ? [ 'id' => (int) $user['id'], 'name' => $user['name'], 'email' => $user['email'] ]
        : [ 'id' => $user_id, 'name' => 'Okänd', 'email' => '' ];
    // Personal som rapporterat inifrån klinikportalen: visa vilken klinik.
    $out['clinic'] = $clinic_id ? ( mbp_clinic_get( $clinic_id )['name'] ?? null ) : null;
    return $out;
}

/** Radens verksamhet. Äldre rapporter (före verksamhetsvalet) saknar den: då härleds den från ordern, annars tom. */
function mbp_portal_deviation_row_business( array $row ): string {
    $b = (string) ( $row['business'] ?? '' );
    if ( mbp_portal_business_valid( $b ) ) return $b;
    if ( ! empty( $row['order_id'] ) ) {
        $o = wc_get_order( (int) $row['order_id'] );
        if ( $o && ! is_a( $o, 'WC_Order_Refund' ) ) return mbp_portal_order_business( $o );
    }
    return '';
}

function mbp_portal_deviation_row_meta( array $row ): array {
    $b    = mbp_portal_deviation_row_business( $row );
    $type = ( $row['reporter_type'] ?? 'staff' ) === 'clinic' ? 'clinic' : 'staff';
    return [
        'business'      => $b,
        'businessLabel' => $b !== '' ? mbp_portal_business_label( $b ) : '',
        'reporterType'  => $type,
        'reporter'      => mbp_portal_deviation_reporter_summary( (int) $row['reporter_user_id'], $type, ! empty( $row['clinic_id'] ) ? (int) $row['clinic_id'] : null ),
    ];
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

/**
 * Gemensamt för personal och klinik: bygger och sparar rapporten. $scope kommer från mbp_portal_deviation_resolve_scope().
 * Returnerar nya id:t eller WP_Error.
 */
function mbp_portal_deviation_create( WP_REST_Request $req, array $scope, string $reporter_type, int $reporter_id, ?int $clinic_id ) {
    $what_happened = mbp_portal_deviation_text( $req->get_param( 'whatHappened' ) );
    if ( $what_happened === '' ) {
        return new WP_Error( 'mbp_bad_request', 'Fältet "Vad hände" är obligatoriskt.', [ 'status' => 400 ] );
    }
    $order = $scope['order'];

    $payload = [
        'whatHappened'  => $what_happened,
        'probableCause' => mbp_portal_deviation_text( $req->get_param( 'probableCause' ) ),
        'howDiscovered' => mbp_portal_deviation_text( $req->get_param( 'howDiscovered' ) ),
        'consequence'   => mbp_portal_deviation_text( $req->get_param( 'consequence' ) ),
        'preventable'   => mbp_portal_deviation_text( $req->get_param( 'preventable' ) ),
        'patientRef'    => $order ? '' : mbp_portal_deviation_text( $req->get_param( 'patientRef' ), 255 ),
    ];

    $enc = mbp_portal_encrypt_deviation( wp_json_encode( $payload ) );
    if ( ! $enc ) {
        return new WP_Error( 'mbp_no_key', 'Krypteringsnyckeln (MBP_AVVIKELSE_KEY_B64) saknas i wp-config.php.', [ 'status' => 500 ] );
    }

    $event_date_raw = (string) ( $req->get_param( 'eventDate' ) ?? '' );
    $event_date     = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $event_date_raw ) ? $event_date_raw : null;

    return mbp_portal_insert_deviation( $reporter_id, $order ? $order->get_id() : null, $event_date, $enc, $scope['business'], $reporter_type, $clinic_id );
}

function mbp_portal_submit_deviation( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order_id = $req->get_param( 'orderId' ) ? (int) $req->get_param( 'orderId' ) : null;
    $scope    = mbp_portal_deviation_resolve_scope( trim( (string) ( $req->get_param( 'business' ) ?? '' ) ), $order_id, null );
    if ( is_wp_error( $scope ) ) return $scope;

    $operator = mbp_portal_get_current_user();
    $id       = mbp_portal_deviation_create( $req, $scope, 'staff', (int) $operator['id'], null );
    if ( is_wp_error( $id ) ) return $id;

    mbp_portal_write_deviation_log( 'AVVIKELSE-RAPPORTERAD', $id, $operator );

    return rest_ensure_response( [ 'ok' => true, 'id' => $id ] );
}

/* =============================================================
   RAPPORTERA FRÅN KLINIKPORTALEN
   Kliniken ser bara sina behöriga verksamheter (mbp_clinics.services) och sina egna ordrar. Allt loggas i klinikens
   revisionslogg (mbp_clinic_audit). Personal som är inne i klinikportalen rapporterar som personal (id = personalens),
   med kliniken angiven, och omfattas av samma begränsning till den klinikens verksamheter.
   ============================================================= */

function mbp_clinic_deviation_context(): array {
    $user   = mbp_clinic_current_user();
    $clinic = $user ? mbp_clinic_get( (int) $user['clinic_id'] ) : null;
    return [ $user, $clinic ];
}

function mbp_clinic_deviation_options( WP_REST_Request $req ) {
    [ $user, $clinic ] = mbp_clinic_deviation_context();
    if ( ! $user || ! $clinic ) return mbp_clinic_err( 'mbp_clinic_unauthorized', 'Inte inloggad.', 401 );
    return rest_ensure_response( [ 'clinic' => [ 'id' => (int) $clinic['id'], 'name' => $clinic['name'] ], 'businesses' => mbp_portal_businesses_payload( mbp_clinic_services( $clinic ) ) ] );
}

/** Kliniken egna ordrar (för att koppla en avvikelse till en patient). Bara namn och ordernummer, aldrig personnummer. Högst 30 träffar. */
function mbp_clinic_deviation_orders( WP_REST_Request $req ) {
    [ $user, $clinic ] = mbp_clinic_deviation_context();
    if ( ! $user || ! $clinic ) return mbp_clinic_err( 'mbp_clinic_unauthorized', 'Inte inloggad.', 401 );
    $allowed = mbp_clinic_services( $clinic );
    $q       = strtolower( trim( (string) $req->get_param( 'q' ) ) );
    $orders  = wc_get_orders( [
        'type' => 'shop_order', 'status' => [ 'processing', 'completed', 'on-hold', 'refunded' ], 'limit' => 300,
        'orderby' => 'date', 'order' => 'DESC', 'meta_key' => '_mbp_clinic_id', 'meta_value' => (string) (int) $clinic['id'],
    ] );
    $out = [];
    foreach ( $orders as $o ) {
        if ( ! $o instanceof WC_Order || (int) $o->get_meta( '_mbp_clinic_id' ) !== (int) $clinic['id'] ) continue;
        $b = mbp_portal_order_business( $o );
        if ( ! in_array( $b, $allowed, true ) ) continue;
        $name  = trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() );
        $label = mbp_portal_order_label( $o );
        if ( $q !== '' && ! str_contains( strtolower( $name ), $q ) && ! str_contains( strtolower( $label ), $q ) ) continue;
        $out[] = [ 'id' => $o->get_id(), 'orderNumber' => $label, 'name' => $name, 'business' => $b ];
        if ( count( $out ) >= 30 ) break;
    }
    return rest_ensure_response( [ 'orders' => $out ] );
}

function mbp_clinic_deviation_submit( WP_REST_Request $req ) {
    [ $user, $clinic ] = mbp_clinic_deviation_context();
    if ( ! $user || ! $clinic ) return mbp_clinic_err( 'mbp_clinic_unauthorized', 'Inte inloggad.', 401 );

    // Skydd mot översvämning: högst 10 rapporter per timme och användare.
    $rkey = 'mbp_cdev_rate_' . ( $user['id'] ?: 's' . (int) ( $user['staff_id'] ?? 0 ) );
    $cnt  = (int) get_transient( $rkey );
    if ( $cnt >= 10 ) return mbp_clinic_err( 'mbp_clinic_rate', 'Du har skickat många rapporter den senaste timmen. Vänta en stund.', 429 );

    $order_id = $req->get_param( 'orderId' ) ? (int) $req->get_param( 'orderId' ) : null;
    $scope    = mbp_portal_deviation_resolve_scope( trim( (string) ( $req->get_param( 'business' ) ?? '' ) ), $order_id, $clinic );
    if ( is_wp_error( $scope ) ) return $scope;

    $is_staff = ! empty( $user['staff_id'] );
    $id = mbp_portal_deviation_create(
        $req, $scope,
        $is_staff ? 'staff' : 'clinic',
        $is_staff ? (int) $user['staff_id'] : (int) $user['id'],
        (int) $clinic['id']
    );
    if ( is_wp_error( $id ) ) return $id;

    set_transient( $rkey, $cnt + 1, HOUR_IN_SECONDS );
    mbp_clinic_audit( $user, 'DEVIATION_REPORTED', $scope['order'] ? $scope['order']->get_id() : null, 'avvikelse-' . $id . ' ' . $scope['business'] );

    return rest_ensure_response( [ 'ok' => true, 'id' => $id ] );
}

/* =============================================================
   GRANSKA / BEDÖMA (bara agare)
   ============================================================= */

function mbp_portal_list_deviations( WP_REST_Request $req ): WP_REST_Response {
    $status = $req->get_param( 'status' ) === 'handled' ? 'handled' : 'open';
    $rows   = mbp_portal_get_deviations( $status );
    $filter = (string) ( $req->get_param( 'business' ) ?? '' );

    $out = [];
    foreach ( $rows as $row ) {
        $meta = mbp_portal_deviation_row_meta( $row );
        if ( $filter !== '' && $meta['business'] !== $filter ) continue;
        $plain   = mbp_portal_decrypt_deviation( $row['report_enc'] );
        $decoded = $plain ? json_decode( $plain, true ) : null;
        $summary = is_array( $decoded ) ? mb_substr( (string) ( $decoded['whatHappened'] ?? '' ), 0, 140 ) : '';

        $out[] = array_merge(
            $meta,
            [
                'id'          => (int) $row['id'],
                'createdAt'   => mbp_portal_wp_datetime_to_iso( $row['created_at'] ),
                'eventDate'   => $row['event_date'],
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
        mbp_portal_deviation_row_meta( $row ),
        [
            'id'                 => (int) $row['id'],
            'createdAt'          => mbp_portal_wp_datetime_to_iso( $row['created_at'] ),
            'eventDate'          => $row['event_date'],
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

<?php
if ( ! defined( 'ABSPATH' ) ) exit;

define( 'MBP_SAMPLING_TOKEN_TTL', 7 * DAY_IN_SECONDS );

function mbp_portal_register_sampling_time_routes(): void {
    $ns   = 'mbp/v1';
    $auth = 'mbp_portal_auth_required';

    register_rest_route( $ns, '/orders/(?P<id>\d+)/sampling-time/send', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_sampling_send',
        'permission_callback' => $auth,
    ] );

    // Personalen raderar en felaktig provtagningsrapport (patienten kan sedan rapportera på nytt).
    register_rest_route( $ns, '/orders/(?P<id>\d+)/sampling-time/delete', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_sampling_delete',
        'permission_callback' => $auth,
    ] );

    register_rest_route( $ns, '/sampling-time/form', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_sampling_get_form',
        'permission_callback' => '__return_true',
    ] );

    register_rest_route( $ns, '/sampling-time/submit', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_sampling_submit',
        'permission_callback' => '__return_true',
    ] );
}

/* =============================================================
   RATE LIMITING (samma mönster som hälsodeklarationen)
   ============================================================= */

define( 'MBP_SAMPLING_RATE_MAX',    20 );
define( 'MBP_SAMPLING_RATE_WINDOW', 15 * MINUTE_IN_SECONDS );

function mbp_sampling_rate_key( string $ip ): string {
    return 'mbp_sampling_rl_' . md5( $ip );
}

function mbp_sampling_check_rate_limit( string $ip ): bool {
    return (int) get_transient( mbp_sampling_rate_key( $ip ) ) < MBP_SAMPLING_RATE_MAX;
}

function mbp_sampling_record_attempt( string $ip ): void {
    $key      = mbp_sampling_rate_key( $ip );
    $attempts = (int) get_transient( $key );
    set_transient( $key, $attempts + 1, MBP_SAMPLING_RATE_WINDOW );
}

/* =============================================================
   TOKEN -> ORDER
   Till skillnad från hälsodeklarationen konsumeras token INTE vid
   inskick – patienten ska kunna ändra sitt svar så länge länken
   inte har gått ut.

   Accepterar även NIPT-processlänken (rest/nipt-process.php), men
   bara efter att hälsodeklarationen är inskickad – provtagningssteget
   ska inte vara tillgängligt tidigare i patientresan.
   ============================================================= */

function mbp_portal_sampling_resolve_token( string $token ): ?WC_Order {
    if ( strlen( $token ) < 32 ) return null;

    $hash   = hash( 'sha256', $token );
    $orders = wc_get_orders( [
        'type'       => 'shop_order',
        'limit'      => 1,
        'meta_key'   => '_mbp_sampling_token_hash',
        'meta_value' => $hash,
    ] );
    $order = $orders[0] ?? null;
    if ( $order instanceof WC_Order ) {
        $expires = $order->get_meta( '_mbp_sampling_token_expires' );
        if ( $expires && strtotime( $expires ) >= time() ) return $order;
    }

    $process_order = mbp_portal_nipt_resolve_process_token( $hash );
    if (
        $process_order
        && ! mbp_portal_nipt_is_closed( $process_order )
        && ( $process_order->get_meta( '_mbp_hd_status' ) ?: 'none' ) === 'submitted'
    ) {
        return $process_order;
    }

    return null;
}

/* =============================================================
   PERSONAL-ENDPOINT
   ============================================================= */

function mbp_portal_sampling_send( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }

    $to_email = $order->get_billing_email();
    if ( ! $to_email ) {
        return new WP_Error( 'mbp_no_email', 'Ordern saknar en e-postadress att skicka till.', [ 'status' => 400 ] );
    }

    $token   = bin2hex( random_bytes( 32 ) );
    $hash    = hash( 'sha256', $token );
    $expires = date( 'Y-m-d H:i:s', time() + MBP_SAMPLING_TOKEN_TTL );
    $sent_at = current_time( 'mysql' );

    $order->update_meta_data( '_mbp_sampling_token_hash', $hash );
    $order->update_meta_data( '_mbp_sampling_token_expires', $expires );
    $order->update_meta_data( '_mbp_sampling_status', 'sent' );
    $order->update_meta_data( '_mbp_sampling_sent_at', $sent_at );
    $order->save();

    $link       = mbp_portal_patient_step_link( $order, 'provtagningstid', $token );
    $first_name = $order->get_billing_first_name() ?: 'där';
    $is_nipt    = $order->get_meta( '_mbp_brand' ) === 'niptonline';

    if ( $is_nipt ) {
        // niptonline.se: knappen går till hela processidan (/nipt-process/),
        // inte ett fristående formulär – texten säger det rakt ut.
        $intro = '<p>Hej ' . esc_html( $first_name ) . ',</p>'
               . '<p>När du har tagit blodprovet och skickat paketet till Life Genomics behöver du rapportera din provtagningstid i '
               . '<a href="' . esc_url( $link ) . '" style="color:#b5677a;text-decoration:underline;">patientportalen</a>. '
               . 'Annars kan Life Genomics inte påbörja analysen av ditt prov.</p>';
        $btn   = 'Rapportera provtagningstid';
        $outro = '<p>Har du inte fyllt i hälsodeklarationen än gör du det på samma sida först. Du använder samma länk genom hela undersökningen.</p>';
    } else {
        $intro = '<p>Hej ' . esc_html( $first_name ) . ',</p>'
               . '<p>När du har tagit ditt blodprov behöver vi veta exakt datum och klockslag för provtagningen.</p>';
        $btn   = 'Ange datum och tid';
        $outro = '<p>Länken är giltig i 7 dagar och du kan använda den flera gånger om du behöver ändra uppgifterna.</p>';
    }

    $sent = mbp_portal_send_patient_mail(
        $order, $to_email, 'Har du tagit ditt prov?',
        $intro, $btn, $link, $outro,
        'Ange tid för provtagning – Mina Blodprover',
        'Ange tid för provtagning – niptonline.se',
        'sampling_reminder'
    );

    if ( ! $sent ) {
        return new WP_Error( 'mbp_mail_failed', 'Mejlet kunde inte skickas. Kontrollera SMTP-inställningarna.', [ 'status' => 500 ] );
    }

    $operator = mbp_portal_get_current_user();
    mbp_portal_write_extended_log( 'PROVTAGNINGSTID-SKICKAT', $order->get_id(), $operator );
    $order->add_order_note( sprintf( 'Förfrågan om provtagningstid skickad till patient av %s.', $operator['name'] ), false );
    $order->save();

    return rest_ensure_response( [ 'ok' => true, 'status' => 'sent', 'sentAt' => $sent_at ] );
}

/**
 * Radera patientens rapporterade provtagning (t.ex. fel datum/tid). Datum, tid, kommentar och
 * inskickningstid tas bort och patienten är tillbaka på steget "Provtagning" och kan rapportera igen.
 * De gamla värdena sparas i en privat ordernotering så att det går att se/återställa vad som stod.
 * Status blir "sent" om en förfrågan tidigare skickats (gamla MBP-flödet), annars "none".
 * Idempotent: finns ingen rapport svarar den ok + already.
 */
function mbp_portal_sampling_delete( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }

    $sent_at = (string) $order->get_meta( '_mbp_sampling_sent_at' );
    $status  = $sent_at !== '' ? 'sent' : 'none';

    if ( ( $order->get_meta( '_mbp_sampling_status' ) ?: 'none' ) !== 'submitted' ) {
        return rest_ensure_response( [ 'ok' => true, 'already' => true, 'status' => $order->get_meta( '_mbp_sampling_status' ) ?: 'none' ] );
    }

    $old_date    = (string) $order->get_meta( '_mbp_sampling_date' );
    $old_time    = (string) $order->get_meta( '_mbp_sampling_time' );
    $old_sub     = (string) $order->get_meta( '_mbp_sampling_submitted_at' );
    $old_comment = trim( (string) $order->get_meta( '_mbp_sampling_comment' ) );

    foreach ( [ '_mbp_sampling_date', '_mbp_sampling_time', '_mbp_sampling_comment', '_mbp_sampling_submitted_at' ] as $k ) {
        $order->delete_meta_data( $k );
    }
    $order->update_meta_data( '_mbp_sampling_status', $status );
    $order->save();

    $operator = mbp_portal_get_current_user();
    $order->add_order_note( sprintf(
        'Rapporterad provtagning raderad av %s. Tidigare: %s %s (inskickad %s)%s.',
        $operator['name'], $old_date ?: '?', $old_time ?: '?', $old_sub ?: '?',
        $old_comment !== '' ? ', kommentar: ' . ( function_exists( 'mb_substr' ) ? mb_substr( $old_comment, 0, 300 ) : substr( $old_comment, 0, 300 ) ) : ''
    ), false );
    mbp_portal_write_extended_log( 'PROVTAGNING-RADERAD', $order->get_id(), $operator );

    return rest_ensure_response( [ 'ok' => true, 'status' => $status, 'sentAt' => $sent_at !== '' ? $sent_at : null ] );
}

/* =============================================================
   PUBLIKA ENDPOINTS (patienten – token istället för session)
   ============================================================= */

function mbp_portal_sampling_get_form( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $ip = mbp_portal_get_client_ip();
    if ( ! mbp_sampling_check_rate_limit( $ip ) ) {
        return new WP_Error( 'mbp_rate_limited', 'För många förfrågningar. Försök igen senare.', [ 'status' => 429 ] );
    }

    $token = sanitize_text_field( $req->get_param( 'token' ) ?? '' );
    $order = $token ? mbp_portal_sampling_resolve_token( $token ) : null;

    if ( ! $order ) {
        mbp_sampling_record_attempt( $ip );
        return new WP_Error( 'mbp_sampling_invalid_link', 'Länken är ogiltig eller har gått ut. Kontakta oss för en ny länk.', [ 'status' => 404 ] );
    }

    return rest_ensure_response( [
        'valid'   => true,
        'date'    => $order->get_meta( '_mbp_sampling_date' ) ?: null,
        'time'    => $order->get_meta( '_mbp_sampling_time' ) ?: null,
        'comment' => $order->get_meta( '_mbp_sampling_comment' ) ?: null,
    ] );
}

function mbp_portal_sampling_submit( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $ip = mbp_portal_get_client_ip();
    if ( ! mbp_sampling_check_rate_limit( $ip ) ) {
        return new WP_Error( 'mbp_rate_limited', 'För många förfrågningar. Försök igen senare.', [ 'status' => 429 ] );
    }

    $token = sanitize_text_field( $req->get_param( 'token' ) ?? '' );
    $order = $token ? mbp_portal_sampling_resolve_token( $token ) : null;

    if ( ! $order ) {
        mbp_sampling_record_attempt( $ip );
        return new WP_Error( 'mbp_sampling_invalid_link', 'Länken är ogiltig eller har gått ut. Kontakta oss för en ny länk.', [ 'status' => 404 ] );
    }

    $date    = sanitize_text_field( (string) ( $req->get_param( 'date' ) ?? '' ) );
    $time    = sanitize_text_field( (string) ( $req->get_param( 'time' ) ?? '' ) );
    $comment = sanitize_textarea_field( (string) ( $req->get_param( 'comment' ) ?? '' ) );

    if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
        return new WP_Error( 'mbp_bad_request', 'Ogiltigt datum.', [ 'status' => 400 ] );
    }
    if ( ! preg_match( '/^\d{2}:\d{2}$/', $time ) ) {
        return new WP_Error( 'mbp_bad_request', 'Ogiltig tid.', [ 'status' => 400 ] );
    }
    if ( mb_strlen( $comment ) > 1000 ) {
        return new WP_Error( 'mbp_bad_request', 'Kommentaren är för lång.', [ 'status' => 400 ] );
    }

    $submitted_at = current_time( 'mysql' );

    $order->update_meta_data( '_mbp_sampling_date', $date );
    $order->update_meta_data( '_mbp_sampling_time', $time );
    $order->update_meta_data( '_mbp_sampling_comment', $comment );
    $order->update_meta_data( '_mbp_sampling_status', 'submitted' );
    $order->update_meta_data( '_mbp_sampling_submitted_at', $submitted_at );
    $order->save();

    $order->add_order_note( sprintf( 'Provtagningstid angiven av patient: %s %s.', $date, $time ), false );
    $order->save();

    mbp_portal_insert_order_event( $order->get_id(), 'sampling_submitted' );

    // Intern avisering till personal – ingen känslig fritext i mejlet.
    $admin_email = get_option( 'admin_email' );
    if ( $admin_email ) {
        $onum = $order->get_order_number();
        mbp_portal_send_patient_mail(
            $order, $admin_email, 'Provtagningstid rapporterad',
            '<p>Patienten har rapporterat sin provtagningstid för order #' . esc_html( $onum ) . '.</p>'
            . '<p>Logga in i operatörsportalen för att se datum, tid och en eventuell kommentar.</p>',
            'Öppna ordern i portalen', home_url( '/portal/?order=' . $order->get_id() ), '',
            'Provtagningstid rapporterad – order #' . $onum,
            '[niptonline.se] Provtagningstid rapporterad – order #' . $onum
        );
    }

    return rest_ensure_response( [ 'ok' => true, 'date' => $date, 'time' => $time, 'comment' => $comment ] );
}

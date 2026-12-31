<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   MEDDELANDEN – patient ↔ läkare, per order
   Trådens innehåll krypteras (message-crypto.php) på samma sätt som
   hälsodeklarationen. Publika endpoints är token-skyddade med samma
   NIPT-processlänk som resten av patientsidan (rest/nipt-process.php).

   Trådstatus (öppen/stängd) är en lättviktig funktion för personalen
   att markera "klart för nu" – patienten kan återöppna genom att
   skriva igen. Det är SKILT från att avsluta hela ärendet (se
   mbp_portal_nipt_process_close() i rest/nipt-process.php), som
   spärrar hela processlänken permanent och även stänger tråden utan
   möjlighet för patienten att återöppna den.
   ============================================================= */

function mbp_portal_register_message_routes(): void {
    $ns   = 'mbp/v1';
    $auth = 'mbp_portal_auth_required';

    // Personal
    register_rest_route( $ns, '/orders/(?P<id>\d+)/messages', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_get_messages_route',
        'permission_callback' => $auth,
    ] );

    register_rest_route( $ns, '/orders/(?P<id>\d+)/messages', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_send_staff_message',
        'permission_callback' => $auth,
    ] );

    register_rest_route( $ns, '/orders/(?P<id>\d+)/messages/close', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_close_message_thread',
        'permission_callback' => $auth,
    ] );

    // Publikt (patienten, token istället för session)
    register_rest_route( $ns, '/nipt-process/messages', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_get_patient_messages',
        'permission_callback' => '__return_true',
    ] );

    register_rest_route( $ns, '/nipt-process/messages/send', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_send_patient_message',
        'permission_callback' => '__return_true',
    ] );

    register_rest_route( $ns, '/nipt-process/messages/mark-read', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_mark_patient_messages_read',
        'permission_callback' => '__return_true',
    ] );
}

/* =============================================================
   RATE LIMITING (samma mönster som övriga publika endpoints)
   ============================================================= */

define( 'MBP_MSG_RATE_MAX',    30 );
define( 'MBP_MSG_RATE_WINDOW', 15 * MINUTE_IN_SECONDS );

function mbp_msg_rate_key( string $ip ): string {
    return 'mbp_msg_rl_' . md5( $ip );
}

function mbp_msg_check_rate_limit( string $ip ): bool {
    return (int) get_transient( mbp_msg_rate_key( $ip ) ) < MBP_MSG_RATE_MAX;
}

function mbp_msg_record_attempt( string $ip ): void {
    $key      = mbp_msg_rate_key( $ip );
    $attempts = (int) get_transient( $key );
    set_transient( $key, $attempts + 1, MBP_MSG_RATE_WINDOW );
}

/* =============================================================
   HJÄLPFUNKTIONER
   ============================================================= */

function mbp_portal_message_thread_status( WC_Order $order ): string {
    return $order->get_meta( '_mbp_message_thread_status' ) ?: 'open';
}

function mbp_portal_format_messages( int $order_id ): array {
    $rows = mbp_portal_get_messages( $order_id );
    $out  = [];
    foreach ( $rows as $row ) {
        $text = mbp_portal_decrypt_message( $row['body_enc'] );
        if ( $text === null ) continue; // korrupt/odekrypterbar post – hoppa tyst över
        $out[] = [
            'id'        => (int) $row['id'],
            'sender'    => $row['sender'],
            'text'      => $text,
            // Sparas med current_time() (WP-tid), därför tolkas de i WP:s tidszon.
            'createdAt' => mbp_portal_wp_datetime_to_iso( $row['created_at'] ),
            'readAt'    => $row['read_by_patient_at']
                ? mbp_portal_wp_datetime_to_iso( $row['read_by_patient_at'] )
                : null,
        ];
    }
    return $out;
}

/* =============================================================
   PERSONAL-ENDPOINTS
   ============================================================= */

function mbp_portal_get_messages_route( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }

    $res = [
        'status'   => mbp_portal_message_thread_status( $order ),
        'messages' => mbp_portal_format_messages( $order->get_id() ),
    ];
    // Schemalagda meddelanden (väntar på sin tid, syns bara för personalen).
    if ( function_exists( 'mbp_sm_format' ) ) $res['scheduled'] = mbp_sm_format( $order );
    // Läge för det automatiska läkarmeddelandet (spärrknappen i meddelandekortet). Bara niptonline-ordrar.
    if ( function_exists( 'mbp_am_doctor_msg_info' ) && $order->get_meta( '_mbp_brand' ) === 'niptonline' ) {
        $res['autoDoctorMsg'] = mbp_am_doctor_msg_info( $order );
    }
    return rest_ensure_response( $res );
}

function mbp_portal_send_staff_message( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }

    $text = trim( (string) ( $req->get_param( 'text' ) ?? '' ) );
    if ( $text === '' ) {
        return new WP_Error( 'mbp_bad_request', 'Meddelandet får inte vara tomt.', [ 'status' => 400 ] );
    }
    if ( mb_strlen( $text ) > 4000 ) {
        return new WP_Error( 'mbp_bad_request', 'Meddelandet är för långt.', [ 'status' => 400 ] );
    }

    $enc = mbp_portal_encrypt_message( $text );
    if ( ! $enc ) {
        return new WP_Error( 'mbp_no_key', 'Krypteringsnyckeln (MBP_MESSAGE_KEY_B64) saknas i wp-config.php.', [ 'status' => 500 ] );
    }

    $operator = mbp_portal_get_current_user();
    mbp_portal_insert_message( $order->get_id(), 'staff', (int) $operator['id'], $enc );

    // Personalens svar öppnar automatiskt en stängd tråd igen.
    $order->update_meta_data( '_mbp_message_thread_status', 'open' );
    $order->save();

    mbp_portal_notify_patient_new_message( $order );

    $res = [
        'status'   => mbp_portal_message_thread_status( $order ),
        'messages' => mbp_portal_format_messages( $order->get_id() ),
    ];
    if ( function_exists( 'mbp_sm_format' ) ) $res['scheduled'] = mbp_sm_format( $order );
    return rest_ensure_response( $res );
}

/**
 * Avisera patienten – utan meddelandeinnehåll i mejlet, men med en fungerande länk direkt till deras
 * processida (dekrypterad kopia av den redan aktiva token, se nipt-token-crypto.php).
 * Används både när personal skriver och av det automatiska läkarmeddelandet (auto-messages.php).
 */
function mbp_portal_notify_patient_new_message( WC_Order $order ): void {
    // Provitalia-patienter mejlas aldrig av portalen (all kontakt går via Provitalia): inget att notera här.
    $provitalia = function_exists( 'mbp_portal_is_provitalia_order' ) && mbp_portal_is_provitalia_order( $order );

    $to_email = $order->get_billing_email();
    if ( ! $to_email ) {
        if ( ! $provitalia ) {
            $order->add_order_note( 'VARNING: patienten kunde inte aviseras om det nya meddelandet. Ordern saknar e-postadress.', false );
            mbp_portal_insert_order_event( $order->get_id(), 'email_failed' );
        }
        return;
    }
    $link = mbp_portal_nipt_get_current_link( $order );
    $sent = mbp_portal_send_patient_mail(
        $order, $to_email, 'Nytt meddelande från din läkare',
        '<p>Hej,</p><p>Du har fått ett nytt meddelande från din läkare om order #' . esc_html( $order->get_order_number() ) . '.</p>',
        $link ? 'Läs meddelandet' : '',
        $link ?: '',
        $link ? '' : '<p>Logga in på din personliga sida (samma länk du fått tidigare via mejl) för att läsa det.</p>',
        'Meddelande från din läkare på minablodprover.se',
        'Meddelande från din läkare på niptonline.se',
        $link ? 'new_message' : 'new_message_nolink'
    );
    if ( $provitalia ) return;
    // Spår i orderanteckningarna: utan det går det inte att se om aviseringen skickades. Mejlet visar bara att ett
    // meddelande finns, aldrig innehållet. "Mottagaren kan ändå inte öppna sidan" fångas av patientsidan, inte här.
    if ( $sent ) {
        $order->add_order_note( sprintf( 'Patienten aviserades per mejl om nytt meddelande%s.', $link ? ' (med länk till patientsidan)' : ' (utan länk: ingen aktiv processlänk finns)' ), false );
    } else {
        $order->add_order_note( 'VARNING: aviseringsmejlet om nytt meddelande kunde inte skickas. Kontakta patienten på annat sätt (SMS/telefon).', false );
        mbp_portal_insert_order_event( $order->get_id(), 'email_failed' );
    }
}

function mbp_portal_close_message_thread( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }

    $order->update_meta_data( '_mbp_message_thread_status', 'closed' );
    $order->save();

    $operator = mbp_portal_get_current_user();
    $order->add_order_note( sprintf( 'Meddelandetråden stängd av %s.', $operator['name'] ), false );
    $order->save();

    return rest_ensure_response( [ 'ok' => true, 'status' => 'closed' ] );
}

/* =============================================================
   PUBLIKA ENDPOINTS (patienten – processlänk-token)
   ============================================================= */

function mbp_portal_get_patient_messages( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $ip = mbp_portal_get_client_ip();
    if ( ! mbp_msg_check_rate_limit( $ip ) ) {
        return new WP_Error( 'mbp_rate_limited', 'För många förfrågningar. Försök igen senare.', [ 'status' => 429 ] );
    }

    $token = sanitize_text_field( $req->get_param( 'token' ) ?? '' );
    $order = $token ? mbp_portal_nipt_resolve_process_token_from_raw( $token ) : null;

    if ( ! $order || mbp_portal_nipt_is_closed( $order ) ) {
        mbp_msg_record_attempt( $ip );
        return new WP_Error( 'mbp_nipt_invalid_link', 'Länken är ogiltig eller har gått ut. Kontakta oss för en ny länk.', [ 'status' => 404 ] );
    }

    return rest_ensure_response( [
        'valid'       => true,
        'status'      => mbp_portal_message_thread_status( $order ),
        'messages'    => mbp_portal_format_messages( $order->get_id() ),
        'unreadCount' => mbp_portal_get_unread_staff_message_count( $order->get_id() ),
    ] );
}

/**
 * Anropas när patienten öppnar "Meddelanden"-fliken – nollställer den röda
 * siffran genom att markera personalens meddelanden som lästa.
 */
function mbp_portal_mark_patient_messages_read( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $ip = mbp_portal_get_client_ip();
    if ( ! mbp_msg_check_rate_limit( $ip ) ) {
        return new WP_Error( 'mbp_rate_limited', 'För många förfrågningar. Försök igen senare.', [ 'status' => 429 ] );
    }

    $token = sanitize_text_field( $req->get_param( 'token' ) ?? '' );
    $order = $token ? mbp_portal_nipt_resolve_process_token_from_raw( $token ) : null;

    if ( ! $order || mbp_portal_nipt_is_closed( $order ) ) {
        mbp_msg_record_attempt( $ip );
        return new WP_Error( 'mbp_nipt_invalid_link', 'Länken är ogiltig eller har gått ut. Kontakta oss för en ny länk.', [ 'status' => 404 ] );
    }

    mbp_portal_mark_staff_messages_read( $order->get_id() );

    return rest_ensure_response( [ 'ok' => true ] );
}

function mbp_portal_send_patient_message( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $ip = mbp_portal_get_client_ip();
    if ( ! mbp_msg_check_rate_limit( $ip ) ) {
        return new WP_Error( 'mbp_rate_limited', 'För många förfrågningar. Försök igen senare.', [ 'status' => 429 ] );
    }

    $token = sanitize_text_field( $req->get_param( 'token' ) ?? '' );
    $order = $token ? mbp_portal_nipt_resolve_process_token_from_raw( $token ) : null;

    if ( ! $order || mbp_portal_nipt_is_closed( $order ) ) {
        mbp_msg_record_attempt( $ip );
        return new WP_Error( 'mbp_nipt_invalid_link', 'Länken är ogiltig eller har gått ut. Kontakta oss för en ny länk.', [ 'status' => 404 ] );
    }

    $text = trim( (string) ( $req->get_param( 'text' ) ?? '' ) );
    if ( $text === '' ) {
        return new WP_Error( 'mbp_bad_request', 'Meddelandet får inte vara tomt.', [ 'status' => 400 ] );
    }
    if ( mb_strlen( $text ) > 4000 ) {
        return new WP_Error( 'mbp_bad_request', 'Meddelandet är för långt.', [ 'status' => 400 ] );
    }

    $enc = mbp_portal_encrypt_message( $text );
    if ( ! $enc ) {
        return new WP_Error( 'mbp_no_key', 'Krypteringsnyckeln saknas. Kontakta oss direkt via kundtjänst.', [ 'status' => 500 ] );
    }

    // Om det redan finns en osedd "nytt meddelande"-händelse för ordern har
    // personalen redan aviserats om den här tråden – undvik att skicka ett
    // mejl per meddelande om patienten skriver flera i rad innan någon hunnit
    // kolla portalen.
    $already_notified = in_array( 'message_received', mbp_portal_get_unseen_event_types_for_order( $order->get_id() ), true );

    mbp_portal_insert_message( $order->get_id(), 'patient', null, $enc );

    // Patientens meddelande öppnar automatiskt en stängd tråd igen och
    // dyker upp som en ny händelse i personalportalen.
    $order->update_meta_data( '_mbp_message_thread_status', 'open' );
    $order->save();
    mbp_portal_insert_order_event( $order->get_id(), 'message_received' );

    if ( ! $already_notified ) {
        $admin_email = get_option( 'admin_email' );
        if ( $admin_email ) {
            $onum = $order->get_order_number();
            mbp_portal_send_patient_mail(
                $order, $admin_email, 'Nytt patientmeddelande',
                '<p>Ett nytt meddelande har kommit in från en patient om order #' . esc_html( $onum ) . '.</p>',
                'Öppna meddelandet i portalen', home_url( '/portal/?order=' . $order->get_id() . '&focus=messages' ), '',
                'Nytt meddelande från patient – order #' . $onum . ' – Mina Blodprover',
                '[niptonline.se] Nytt patientmeddelande – order #' . $onum
            );
        }
    }

    return rest_ensure_response( [
        'ok'       => true,
        'status'   => mbp_portal_message_thread_status( $order ),
        'messages' => mbp_portal_format_messages( $order->get_id() ),
    ] );
}

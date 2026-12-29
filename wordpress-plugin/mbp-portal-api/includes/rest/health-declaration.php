<?php
if ( ! defined( 'ABSPATH' ) ) exit;

define( 'MBP_HD_TOKEN_TTL', 7 * DAY_IN_SECONDS );

function mbp_portal_register_health_declaration_routes(): void {
    $ns   = 'mbp/v1';
    $auth = 'mbp_portal_auth_required';

    // Personal (kräver inloggning i operatörsportalen)
    register_rest_route( $ns, '/orders/(?P<id>\d+)/health-declaration/send', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_hd_send',
        'permission_callback' => $auth,
    ] );

    register_rest_route( $ns, '/orders/(?P<id>\d+)/health-declaration/reveal', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_hd_reveal',
        'permission_callback' => $auth,
    ] );

    register_rest_route( $ns, '/orders/(?P<id>\d+)/health-declaration/delete', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_hd_delete',
        'permission_callback' => $auth,
    ] );

    // Öppna den inskickade deklarationen för rättelse (patienten får formuläret igen med tidigare svar ifyllda) eller stäng den igen.
    register_rest_route( $ns, '/orders/(?P<id>\d+)/health-declaration/reopen', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_hd_reopen',
        'permission_callback' => $auth,
    ] );

    // Vad patienten får se av sin inskickade deklaration: none (inget, standard), view (läsa) eller edit (läsa och rätta själv).
    register_rest_route( $ns, '/orders/(?P<id>\d+)/health-declaration/access', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_hd_set_access',
        'permission_callback' => $auth,
    ] );

    // Publikt (patienten, token-skyddat i handlern istället för session)
    register_rest_route( $ns, '/hd/answers', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_hd_get_answers',
        'permission_callback' => '__return_true',
    ] );

    register_rest_route( $ns, '/hd/form', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_hd_get_form',
        'permission_callback' => '__return_true',
    ] );

    register_rest_route( $ns, '/hd/submit', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_hd_submit',
        'permission_callback' => '__return_true',
    ] );
}

/* =============================================================
   RATE LIMITING (samma transient-mönster som inloggningsförsök i auth.php)
   ============================================================= */

define( 'MBP_HD_RATE_MAX',     20 );
define( 'MBP_HD_RATE_WINDOW',  15 * MINUTE_IN_SECONDS );

function mbp_hd_rate_key( string $ip ): string {
    return 'mbp_hd_rl_' . md5( $ip );
}

function mbp_hd_check_rate_limit( string $ip ): bool {
    return (int) get_transient( mbp_hd_rate_key( $ip ) ) < MBP_HD_RATE_MAX;
}

function mbp_hd_record_attempt( string $ip ): void {
    $key      = mbp_hd_rate_key( $ip );
    $attempts = (int) get_transient( $key );
    set_transient( $key, $attempts + 1, MBP_HD_RATE_WINDOW );
}

/* =============================================================
   TOKEN → ORDER
   ============================================================= */

/** Inskickad deklaration som personalen öppnat för rättelse (svaren finns kvar tills patienten skickat in igen). */
function mbp_hd_is_reopened( WC_Order $order ): bool {
    return $order->get_meta( '_mbp_hd_status' ) === 'submitted'
        && (string) $order->get_meta( '_mbp_hd_reopened_at' ) !== ''
        && (string) $order->get_meta( '_mbp_hd_enc' ) !== '';
}

/**
 * Vad patienten får göra med sin inskickade deklaration: 'none' (standard, patienten ser ingenting), 'view' eller 'edit'.
 * Personalen väljer per order. Gäller bara en inskickad, ej raderad deklaration på en niptonline-order.
 */
function mbp_hd_patient_access( WC_Order $order ): string {
    if ( $order->get_meta( '_mbp_hd_status' ) !== 'submitted' || (string) $order->get_meta( '_mbp_hd_enc' ) === '' ) return 'none';
    $m = (string) $order->get_meta( '_mbp_hd_patient_access' );
    return in_array( $m, [ 'view', 'edit' ], true ) ? $m : 'none';
}

/** Patienten får rätta själv: personalen har öppnat rättelse, eller gett "läsa och rätta". */
function mbp_hd_can_correct( WC_Order $order ): bool {
    return mbp_hd_is_reopened( $order ) || mbp_hd_patient_access( $order ) === 'edit';
}

/** Dekrypterade svar eller null. */
function mbp_hd_decrypt_answers( WC_Order $order ): ?array {
    $enc = (string) $order->get_meta( '_mbp_hd_enc' );
    if ( $enc === '' || ! mbp_portal_hd_key_bin() ) return null;
    $json = mbp_portal_decrypt_hd( $enc );
    $a = $json === null ? null : json_decode( $json, true );
    return is_array( $a ) ? $a : null;
}

function mbp_portal_hd_find_order_by_token_hash( string $hash ): ?WC_Order {
    $orders = wc_get_orders( [
        'type'       => 'shop_order',
        'limit'      => 1,
        'meta_key'   => '_mbp_hd_token_hash',
        'meta_value' => $hash,
    ] );
    $order = $orders[0] ?? null;
    return ( $order instanceof WC_Order ) ? $order : null;
}

/**
 * Slår upp och validerar en token: antingen hälsodeklarationens egen
 * engångstoken (status "sent", inte utgången), eller – om ingen sådan
 * matchar – NIPT-processlänken (se rest/nipt-process.php), som gäller
 * genom hela patientresan och därför inte kräver att personalen skickat
 * en separat hd-länk. Returnerar null om inget av detta stämmer, utan
 * att avslöja varför (skydd mot enumerering).
 */
function mbp_portal_hd_resolve_token( string $token ): ?WC_Order {
    if ( strlen( $token ) < 32 ) return null;

    $hash  = hash( 'sha256', $token );
    $order = mbp_portal_hd_find_order_by_token_hash( $hash );
    if ( $order ) {
        $expires = $order->get_meta( '_mbp_hd_token_expires' );
        if ( $order->get_meta( '_mbp_hd_status' ) === 'sent' && $expires && strtotime( $expires ) >= time() ) {
            return $order;
        }
    }

    $process_order = mbp_portal_nipt_resolve_process_token( $hash );
    if (
        $process_order
        && ! mbp_portal_nipt_is_closed( $process_order )
        && ( in_array( $process_order->get_meta( '_mbp_hd_status' ) ?: 'none', [ 'none', 'sent' ], true ) || mbp_hd_can_correct( $process_order ) )
    ) {
        return $process_order;
    }

    return null;
}

/* =============================================================
   PERSONAL-ENDPOINTS
   ============================================================= */

function mbp_portal_hd_send( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }

    // Hälsodeklaration hör bara till NIPT-flödet.
    if ( ! mbp_nipt_order_is_nipt( $order ) ) {
        return new WP_Error( 'mbp_not_nipt', 'Hälsodeklaration kan bara skickas för NIPT-ordrar.', [ 'status' => 400 ] );
    }

    $to_email = $order->get_billing_email();
    if ( ! $to_email ) {
        return new WP_Error( 'mbp_no_email', 'Ordern saknar en e-postadress att skicka till.', [ 'status' => 400 ] );
    }

    $token   = bin2hex( random_bytes( 32 ) );
    $hash    = hash( 'sha256', $token );
    $expires = date( 'Y-m-d H:i:s', time() + MBP_HD_TOKEN_TTL );
    $sent_at = current_time( 'mysql' );

    $order->update_meta_data( '_mbp_hd_token_hash', $hash );
    $order->update_meta_data( '_mbp_hd_token_expires', $expires );
    $order->update_meta_data( '_mbp_hd_status', 'sent' );
    $order->update_meta_data( '_mbp_hd_sent_at', $sent_at );
    $order->save();

    $link       = mbp_portal_patient_step_link( $order, 'halsodeklaration', $token );
    $first_name = $order->get_billing_first_name() ?: 'där';
    $onum       = esc_html( $order->get_order_number() );
    $is_nipt    = $order->get_meta( '_mbp_brand' ) === 'niptonline';

    // OBS: WC_Emails (WC()->mailer()) har wrap_message()+send() som publika metoder,
    // men INTE style_inline() – den hör till WC_Email (singular, per-mall-klassen).
    // Hjälparen nedan ger niptonline-ordrar ett eget skal (design B) och byter
    // avsändare; övriga ordrar får butikens standard-wrap.
    if ( $is_nipt ) {
        // niptonline.se: knappen går till hela processidan (/nipt-process/),
        // där hälsodeklarationen är första steget.
        $intro = '<p>Hej ' . esc_html( $first_name ) . ',</p>'
               . '<p>Inför din provtagning behöver du fylla i en kort hälsodeklaration på din personliga NIPT-sida (order #' . $onum . ').</p>';
        $btn   = 'Till min NIPT-sida';
        $outro = '<p>Hälsodeklarationen är första steget på sidan. Du använder samma länk genom hela undersökningen.</p>';
    } else {
        $intro = '<p>Hej ' . esc_html( $first_name ) . ',</p>'
               . '<p>Vi behöver att du fyller i en hälsodeklaration inför din provtagning (order #' . $onum . ').</p>';
        $btn   = 'Fyll i hälsodeklarationen';
        $outro = '<p>Länken är giltig i 7 dagar och kan bara användas en gång.</p>';
    }

    $sent = mbp_portal_send_patient_mail(
        $order, $to_email, 'Hälsodeklaration väntar på dig',
        $intro, $btn, $link, $outro,
        'Hälsodeklaration – Mina Blodprover',
        'Hälsodeklaration – niptonline.se', 'hd_request'
    );

    if ( ! $sent ) {
        return new WP_Error( 'mbp_mail_failed', 'Mejlet kunde inte skickas. Kontrollera SMTP-inställningarna.', [ 'status' => 500 ] );
    }

    $operator = mbp_portal_get_current_user();
    mbp_portal_write_extended_log( 'HD-SKICKAT', $order->get_id(), $operator );
    $order->add_order_note( sprintf( 'Hälsodeklaration skickad till patient av %s.', $operator['name'] ), false );
    $order->save();

    return rest_ensure_response( [ 'ok' => true, 'status' => 'sent', 'sentAt' => $sent_at ] );
}

function mbp_portal_hd_reveal( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }

    $enc = $order->get_meta( '_mbp_hd_enc' );
    if ( ! $enc ) {
        return new WP_Error( 'mbp_no_hd', 'Ingen hälsodeklaration inskickad ännu.', [ 'status' => 404 ] );
    }

    if ( ! mbp_portal_hd_key_bin() ) {
        return new WP_Error( 'mbp_no_key', 'Krypteringsnyckeln (MBP_HD_KEY_B64) saknas i wp-config.php.', [ 'status' => 500 ] );
    }

    $json = mbp_portal_decrypt_hd( $enc );
    if ( $json === null ) {
        return new WP_Error( 'mbp_decrypt_failed', 'Dekryptering misslyckades.', [ 'status' => 500 ] );
    }

    $answers = json_decode( $json, true );
    if ( ! is_array( $answers ) ) {
        return new WP_Error( 'mbp_bad_data', 'Sparad data kunde inte tolkas.', [ 'status' => 500 ] );
    }

    $operator = mbp_portal_get_current_user();
    mbp_portal_write_extended_log( 'HD-DEKRYPTERING', $order->get_id(), $operator );

    return rest_ensure_response( [
        'order_id'    => $order->get_id(),
        'answers'     => $answers,
        'schema'      => mbp_hd_schema(),
        'submittedAt' => $order->get_meta( '_mbp_hd_submitted_at' ),
    ] );
}

/**
 * Tar bort hälsodeklarationens data och åtkomstnycklar på ordern och märker den raderad. Sparar INTE ordern.
 * Delas av knappen "Radera hälsodeklaration" och den automatiska gallringen (includes/gallring.php).
 */
function mbp_portal_hd_remove_data( WC_Order $order ): string {
    $order->delete_meta_data( '_mbp_hd_enc' );
    $order->delete_meta_data( '_mbp_hd_token_hash' );
    $order->delete_meta_data( '_mbp_hd_token_expires' );
    $order->delete_meta_data( '_mbp_hd_reopened_at' );
    $order->delete_meta_data( '_mbp_hd_patient_access' );

    $deleted_at = current_time( 'mysql' );
    $order->update_meta_data( '_mbp_hd_status', 'deleted' );
    $order->update_meta_data( '_mbp_hd_deleted_at', $deleted_at );
    return $deleted_at;
}

function mbp_portal_hd_delete( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }

    $enc = $order->get_meta( '_mbp_hd_enc' );
    if ( ! $enc ) {
        return rest_ensure_response( [ 'ok' => true, 'already' => true ] );
    }

    $deleted_at = mbp_portal_hd_remove_data( $order );
    $order->save();

    $operator = mbp_portal_get_current_user();
    mbp_portal_write_extended_log( 'HD-RADERING', $order->get_id(), $operator );
    $order->add_order_note( sprintf( 'Hälsodeklaration raderad av %s efter överföring till journal.', $operator['name'] ), false );
    $order->save();

    return rest_ensure_response( [ 'ok' => true, 'deletedAt' => $deleted_at ] );
}

/**
 * Personal: öppna en inskickad deklaration för rättelse (open=true) eller stäng den igen (open=false).
 * Svaren ligger kvar (krypterade) tills patienten skickat in den rättade versionen. Bara niptonline-ordrar (patientsidan har formuläret).
 */
function mbp_portal_hd_set_access( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }
    if ( $order->get_meta( '_mbp_brand' ) !== 'niptonline' ) {
        return new WP_Error( 'mbp_hd_access_brand', 'Det här gäller bara niptonline-ordrar.', [ 'status' => 400 ] );
    }
    $mode = (string) $req->get_param( 'mode' );
    if ( ! in_array( $mode, [ 'none', 'view', 'edit' ], true ) ) {
        return new WP_Error( 'mbp_bad_request', 'Ogiltigt läge.', [ 'status' => 400 ] );
    }
    if ( $order->get_meta( '_mbp_hd_status' ) !== 'submitted' || (string) $order->get_meta( '_mbp_hd_enc' ) === '' ) {
        return new WP_Error( 'mbp_hd_not_submitted', 'Det finns ingen inskickad hälsodeklaration (den kan vara raderad).', [ 'status' => 409 ] );
    }
    $operator = mbp_portal_get_current_user();
    if ( $mode === mbp_hd_patient_access( $order ) ) return rest_ensure_response( [ 'ok' => true, 'access' => $mode, 'already' => true ] );

    if ( $mode === 'none' ) $order->delete_meta_data( '_mbp_hd_patient_access' );
    else $order->update_meta_data( '_mbp_hd_patient_access', $mode );
    $labels = [ 'none' => 'dold för patienten', 'view' => 'synlig för patienten (bara läsa)', 'edit' => 'synlig för patienten, som även kan rätta själv' ];
    $order->add_order_note( sprintf( 'Hälsodeklarationen %s (ändrat av %s).', $labels[ $mode ], $operator['name'] ), false );
    $order->save();
    mbp_portal_write_extended_log( 'HD-SYNLIGHET-' . strtoupper( $mode ), $order->get_id(), $operator );
    return rest_ensure_response( [ 'ok' => true, 'access' => $mode ] );
}

function mbp_portal_hd_reopen( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }
    if ( $order->get_meta( '_mbp_brand' ) !== 'niptonline' ) {
        return new WP_Error( 'mbp_hd_reopen_brand', 'Rättelse kan bara öppnas för niptonline-ordrar.', [ 'status' => 400 ] );
    }
    if ( $order->get_meta( '_mbp_hd_status' ) !== 'submitted' || (string) $order->get_meta( '_mbp_hd_enc' ) === '' ) {
        return new WP_Error( 'mbp_hd_not_submitted', 'Det finns ingen inskickad hälsodeklaration att öppna (den kan vara raderad).', [ 'status' => 409 ] );
    }
    $operator = mbp_portal_get_current_user();
    $open = rest_sanitize_boolean( $req->get_param( 'open' ) );

    if ( ! $open ) {
        $order->delete_meta_data( '_mbp_hd_reopened_at' );
        $order->add_order_note( sprintf( 'Rättelse av hälsodeklaration stängd av %s.', $operator['name'] ), false );
        $order->save();
        mbp_portal_write_extended_log( 'HD-RATTELSE-STANGD', $order->get_id(), $operator );
        return rest_ensure_response( [ 'ok' => true, 'reopened' => false ] );
    }

    if ( mbp_hd_is_reopened( $order ) ) return rest_ensure_response( [ 'ok' => true, 'reopened' => true, 'already' => true ] );

    $order->update_meta_data( '_mbp_hd_reopened_at', current_time( 'mysql' ) );
    $order->add_order_note( sprintf( 'Hälsodeklarationen öppnad för rättelse av %s. Patienten ser sina tidigare svar och kan skicka in igen.', $operator['name'] ), false );
    $order->save();
    mbp_portal_write_extended_log( 'HD-OPPNAD-FOR-RATTELSE', $order->get_id(), $operator );

    $to = $order->get_billing_email();
    $mailed = false;
    if ( $to ) {
        $first = $order->get_billing_first_name() ?: 'där';
        $mailed = (bool) mbp_portal_send_patient_mail(
            $order, $to, 'Du kan rätta din hälsodeklaration',
            '<p>Hej ' . esc_html( $first ) . ',</p>'
            . '<p>Vi har öppnat din hälsodeklaration (order #' . esc_html( $order->get_order_number() ) . ') så att du kan kontrollera och rätta dina svar. Dina tidigare svar är ifyllda.</p>',
            'Till min NIPT-sida',
            mbp_portal_patient_step_link( $order, 'halsodeklaration', '' ),
            '<p>Kontrollera uppgifterna och skicka in hälsodeklarationen igen. Du använder samma länk som tidigare.</p>',
            'Hälsodeklaration – Mina Blodprover',
            'Hälsodeklaration – niptonline.se',
            'hd_reopen'
        );
    }
    return rest_ensure_response( [ 'ok' => true, 'reopened' => true, 'mailed' => $mailed ] );
}

/* =============================================================
   PUBLIKA ENDPOINTS (patienten – token istället för session)
   ============================================================= */

function mbp_portal_hd_get_form( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $ip = mbp_portal_get_client_ip();
    if ( ! mbp_hd_check_rate_limit( $ip ) ) {
        return new WP_Error( 'mbp_rate_limited', 'För många förfrågningar. Försök igen senare.', [ 'status' => 429 ] );
    }

    $token = sanitize_text_field( $req->get_param( 'token' ) ?? '' );
    $order = $token ? mbp_portal_hd_resolve_token( $token ) : null;

    if ( ! $order ) {
        mbp_hd_record_attempt( $ip );
        return new WP_Error( 'mbp_hd_invalid_link', 'Länken är ogiltig eller har gått ut. Kontakta oss för en ny länk.', [ 'status' => 404 ] );
    }

    $res = [
        'valid'     => true,
        'firstName' => $order->get_billing_first_name(),
        'email'     => $order->get_billing_email(),
        'schema'    => mbp_hd_schema(),
    ];
    // Öppnad för rättelse: tidigare svar följer med så att formuläret kan fyllas i på förhand (samma token som formuläret).
    if ( mbp_hd_can_correct( $order ) ) {
        $prev = mbp_hd_decrypt_answers( $order );
        if ( $prev !== null ) $res['prefill'] = $prev;
    }
    return rest_ensure_response( $res );
}

/**
 * Patientens skrivskyddade vy av sina inskickade svar. Bara med den personliga processlänken (inte engångstoken, den är förbrukad),
 * så länge ärendet är öppet och deklarationen inte raderats. Personnumret är maskerat. Visningen loggas.
 */
function mbp_portal_hd_get_answers( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $ip = mbp_portal_get_client_ip();
    if ( ! mbp_hd_check_rate_limit( $ip ) ) {
        return new WP_Error( 'mbp_rate_limited', 'För många förfrågningar. Försök igen senare.', [ 'status' => 429 ] );
    }
    $token = sanitize_text_field( $req->get_param( 'token' ) ?? '' );
    $order = $token ? mbp_portal_nipt_resolve_process_token_from_raw( $token ) : null;
    if ( ! $order || mbp_portal_nipt_is_closed( $order ) ) {
        mbp_hd_record_attempt( $ip );
        return new WP_Error( 'mbp_hd_invalid_link', 'Länken är ogiltig eller har gått ut. Kontakta oss för en ny länk.', [ 'status' => 404 ] );
    }
    if ( $order->get_meta( '_mbp_hd_status' ) !== 'submitted' ) {
        return new WP_Error( 'mbp_no_hd', 'Det finns ingen inskickad hälsodeklaration att visa.', [ 'status' => 404 ] );
    }
    // Personalen styr per order om patienten får se svaren (standard: nej).
    if ( mbp_hd_patient_access( $order ) === 'none' ) {
        return new WP_Error( 'mbp_hd_not_shared', 'Dina svar visas inte här. Kontakta oss om du vill granska dem.', [ 'status' => 403 ] );
    }
    $answers = mbp_hd_decrypt_answers( $order );
    if ( $answers === null ) {
        return new WP_Error( 'mbp_hd_unavailable', 'Svaren kunde inte visas just nu. Kontakta oss.', [ 'status' => 500 ] );
    }
    mbp_portal_write_extended_log( 'HD-VISAD-FOR-PATIENT', $order->get_id(), [ 'id' => 0, 'name' => 'Patient', 'email' => '-', 'role' => 'patient' ] );
    return rest_ensure_response( [
        'valid'       => true,
        'submittedAt' => $order->get_meta( '_mbp_hd_submitted_at' ) ?: null,
        'reopened'    => mbp_hd_is_reopened( $order ),
        'access'      => mbp_hd_patient_access( $order ),
        'sections'    => mbp_hd_readable_answers( mbp_hd_schema(), $answers ),
    ] );
}

function mbp_portal_hd_submit( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $ip = mbp_portal_get_client_ip();
    if ( ! mbp_hd_check_rate_limit( $ip ) ) {
        return new WP_Error( 'mbp_rate_limited', 'För många förfrågningar. Försök igen senare.', [ 'status' => 429 ] );
    }

    $token = sanitize_text_field( $req->get_param( 'token' ) ?? '' );
    $order = $token ? mbp_portal_hd_resolve_token( $token ) : null;

    if ( ! $order ) {
        mbp_hd_record_attempt( $ip );
        return new WP_Error( 'mbp_hd_invalid_link', 'Länken är ogiltig eller har gått ut. Kontakta oss för en ny länk.', [ 'status' => 404 ] );
    }

    if ( $req->get_param( 'consent' ) !== true ) {
        return new WP_Error( 'mbp_hd_no_consent', 'Du måste bekräfta samtycket för att skicka in formuläret.', [ 'status' => 400 ] );
    }

    $answers_raw = $req->get_param( 'answers' );
    if ( ! is_array( $answers_raw ) ) {
        return new WP_Error( 'mbp_bad_request', 'Svarsdata saknas.', [ 'status' => 400 ] );
    }

    $clean = mbp_hd_validate_answers( $answers_raw, mbp_portal_order_market( $order ) );
    if ( is_wp_error( $clean ) ) {
        return $clean;
    }

    if ( ! mbp_portal_hd_key_bin() ) {
        return new WP_Error( 'mbp_no_key', 'Krypteringsnyckeln (MBP_HD_KEY_B64) saknas i wp-config.php.', [ 'status' => 500 ] );
    }

    $enc = mbp_portal_encrypt_hd( wp_json_encode( $clean ) );
    if ( ! $enc ) {
        return new WP_Error( 'mbp_encrypt_failed', 'Kryptering misslyckades.', [ 'status' => 500 ] );
    }

    $submitted_at = current_time( 'mysql' );

    $was_correction = mbp_hd_can_correct( $order );
    $order->update_meta_data( '_mbp_hd_enc', $enc );
    $order->update_meta_data( '_mbp_hd_status', 'submitted' );
    $order->delete_meta_data( '_mbp_hd_reopened_at' );
    // En rättelse förbrukar tillståndet "rätta själv": därefter kan patienten bara läsa (personalen har fått besked och kan öppna igen).
    if ( $order->get_meta( '_mbp_hd_patient_access' ) === 'edit' ) $order->update_meta_data( '_mbp_hd_patient_access', 'view' );
    $order->update_meta_data( '_mbp_hd_submitted_at', $submitted_at );
    // Token konsumeras direkt – enkelriktat, går inte att skicka in igen.
    $order->delete_meta_data( '_mbp_hd_token_hash' );
    $order->delete_meta_data( '_mbp_hd_token_expires' );
    $order->save();

    $order->add_order_note( $was_correction ? 'Rättad hälsodeklaration inkommen från patient (ersätter tidigare svar).' : 'Hälsodeklaration inkommen från patient.', false );
    $order->save();

    mbp_portal_insert_order_event( $order->get_id(), 'hd_submitted' );

    // Intern avisering till personal – ingen känslig information i mejlet.
    // Brandmedveten (niptonline-skal + [niptonline.se]-ämne) för niptonline-ordrar
    // så personalen ser vilket varumärke det gäller.
    $admin_email = get_option( 'admin_email' );
    if ( $admin_email ) {
        $onum = $order->get_order_number();
        mbp_portal_send_patient_mail(
            $order, $admin_email, $was_correction ? 'Rättad hälsodeklaration inkommen' : 'Hälsodeklaration inkommen',
            '<p>' . ( $was_correction ? 'En rättad hälsodeklaration (ersätter den tidigare)' : 'En hälsodeklaration' ) . ' har kommit in för order #' . esc_html( $onum ) . '.</p>'
            . '<p>Logga in i operatörsportalen för att granska och föra in den i journalsystemet.</p>',
            'Öppna ordern i portalen', home_url( '/portal/?order=' . $order->get_id() ), '',
            'Hälsodeklaration inkommen – order #' . $onum,
            '[niptonline.se] Hälsodeklaration inkommen – order #' . $onum
        );
    }

    return rest_ensure_response( [ 'ok' => true ] );
}

<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   NIPT-PROCESSLÄNK – EN länk för hela patientresan
   [mbp_nipt_process] (se ../shortcode-nipt-process.php) läses av med
   en enda långlivad token som, till skillnad från hälsodeklarationens
   engångstoken och provtagningstidens 7-dagarstoken, gäller genom hela
   flödet: kit -> hälsodeklaration -> provtagning -> provsvar.

   mbp_portal_nipt_resolve_process_token_from_raw() används även av
   rest/health-declaration.php och rest/sampling-time.php så att samma
   processlänk kan fylla i/skicka in de formulären utan en egen
   engångslänk per steg.
   ============================================================= */

define( 'MBP_NIPT_TOKEN_TTL', 180 * DAY_IN_SECONDS );

function mbp_portal_register_nipt_process_routes(): void {
    $ns   = 'mbp/v1';
    $auth = 'mbp_portal_auth_required';

    // Personal (kräver inloggning i operatörsportalen)
    register_rest_route( $ns, '/orders/(?P<id>\d+)/nipt-process/send', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_nipt_process_send',
        'permission_callback' => $auth,
    ] );

    register_rest_route( $ns, '/orders/(?P<id>\d+)/nipt-process/revoke', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_nipt_process_revoke',
        'permission_callback' => $auth,
    ] );

    register_rest_route( $ns, '/orders/(?P<id>\d+)/nipt-process/result-delivered', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_nipt_process_mark_result_delivered',
        'permission_callback' => $auth,
    ] );

    register_rest_route( $ns, '/orders/(?P<id>\d+)/nipt-process/close', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_nipt_process_close',
        'permission_callback' => $auth,
    ] );

    // Publikt (patienten, token-skyddat i handlern istället för session)
    register_rest_route( $ns, '/nipt-process/status', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_nipt_process_get_status',
        'permission_callback' => '__return_true',
    ] );
}

/* =============================================================
   RATE LIMITING (samma transient-mönster som hd/provtagningstid)
   ============================================================= */

define( 'MBP_NIPT_RATE_MAX',    30 );
define( 'MBP_NIPT_RATE_WINDOW', 15 * MINUTE_IN_SECONDS );

function mbp_nipt_rate_key( string $ip ): string {
    return 'mbp_nipt_rl_' . md5( $ip );
}

function mbp_nipt_check_rate_limit( string $ip ): bool {
    return (int) get_transient( mbp_nipt_rate_key( $ip ) ) < MBP_NIPT_RATE_MAX;
}

function mbp_nipt_record_attempt( string $ip ): void {
    $key      = mbp_nipt_rate_key( $ip );
    $attempts = (int) get_transient( $key );
    set_transient( $key, $attempts + 1, MBP_NIPT_RATE_WINDOW );
}

/* =============================================================
   TOKEN → ORDER
   ============================================================= */

/**
 * Slår upp en processlänk-token (redan hashad). Returnerar null om
 * token saknas, är spärrad eller har gått ut – utan att avslöja vilket
 * (skydd mot enumerering).
 */
function mbp_portal_nipt_resolve_process_token( string $hash ): ?WC_Order {
    $orders = wc_get_orders( [
        'type'       => 'shop_order',
        'limit'      => 1,
        'meta_key'   => '_mbp_nipt_token_hash',
        'meta_value' => $hash,
    ] );
    $order = $orders[0] ?? null;
    if ( ! ( $order instanceof WC_Order ) ) return null;

    $expires = $order->get_meta( '_mbp_nipt_token_expires' );
    if ( ! $expires || strtotime( $expires ) < time() ) return null;

    return $order;
}

/**
 * Samma som ovan men tar emot råtoken (från query-strängen) och hashar den.
 * Delas med rest/health-declaration.php och rest/sampling-time.php så att
 * processlänken kan användas för att fylla i/skicka in de formulären.
 */
function mbp_portal_nipt_resolve_process_token_from_raw( string $token ): ?WC_Order {
    if ( strlen( $token ) < 32 ) return null;
    return mbp_portal_nipt_resolve_process_token( hash( 'sha256', $token ) );
}

/**
 * Genererar en ny processlänk-token för ordern, sparar hashad + giltighetstid
 * på ordern och returnerar råtoken (som annars bara finns i minnet). Delas av
 * det manuella "Skicka länk"-flödet och auto-inkluderingen i
 * "Färdigbehandlad"-mejlet nedan, så tokenlogiken bara finns på ett ställe.
 *
 * Utöver hashen (som används för uppslagning och inte går att vända tillbaka)
 * sparas även en krypterad, återställbar kopia – se nipt-token-crypto.php.
 * Det gör att systemet kan bifoga patientens redan aktiva länk i t.ex. ett
 * "du har fått svar"-mejl (rest/messages.php) utan att behöva ogiltigförklara
 * den och tvinga fram en ny.
 */
function mbp_portal_nipt_mint_token( WC_Order $order ): string {
    $token   = bin2hex( random_bytes( 32 ) );
    $hash    = hash( 'sha256', $token );
    $expires = date( 'Y-m-d H:i:s', time() + MBP_NIPT_TOKEN_TTL );
    $sent_at = current_time( 'mysql' );

    // Skriver över en ev. tidigare länk – gammal token slutar fungera direkt
    // (spec: "kunna spärras" / "kunna ersättas").
    $order->update_meta_data( '_mbp_nipt_token_hash', $hash );
    $order->update_meta_data( '_mbp_nipt_token_expires', $expires );
    $order->update_meta_data( '_mbp_nipt_token_sent_at', $sent_at );

    $enc = mbp_portal_encrypt_nipt_token( $token );
    if ( $enc ) {
        $order->update_meta_data( '_mbp_nipt_token_enc', $enc );
    } else {
        // Krypteringsnyckeln saknas – token fungerar fortfarande som vanligt
        // (hashen räcker för uppslagning), men länken kan inte återges senare.
        $order->delete_meta_data( '_mbp_nipt_token_enc' );
    }

    $order->save();

    return $token;
}

/**
 * Hämtar patientens nuvarande, aktiva processlänk (om någon) genom att
 * dekryptera den återställbara kopian. Returnerar null om ingen länk är
 * aktiv, om nyckeln saknas, eller om dekrypteringen misslyckas – anroparen
 * ska då falla tillbaka på en generisk text istället för en trasig länk.
 */
function mbp_portal_nipt_get_current_link( WC_Order $order ): ?string {
    $enc = $order->get_meta( '_mbp_nipt_token_enc' );
    if ( ! $enc ) return null;

    $expires = $order->get_meta( '_mbp_nipt_token_expires' );
    if ( ! $expires || strtotime( $expires ) < time() ) return null;

    $token = mbp_portal_decrypt_nipt_token( $enc );
    if ( ! $token ) return null;

    return mbp_portal_get_patient_portal_base_url( $order ) . '/nipt-process/?token=' . $token;
}

/**
 * Samma "är det här en NIPT-order?"-avgöring som personalportalen använder
 * (produktnamnet innehåller "nipt") – behövs här eftersom mejl-hooken
 * nedan körs helt på serversidan, utan React.
 */
function mbp_nipt_order_is_nipt( WC_Order $order ): bool {
    foreach ( $order->get_items() as $item ) {
        if ( str_contains( strtolower( $item->get_name() ), 'nipt' ) ) return true;
    }
    return false;
}

/**
 * Har personal avslutat hela NIPT-ärendet (efter levererat provsvar)?
 * Skiljer sig från en spärrad/utgången token: en avslutad order ska visa
 * ett vänligt "ärendet är avslutat"-meddelande på patientsidan istället för
 * ett generiskt "länken är ogiltig"-fel, men blockerar precis lika mycket
 * (ingen hälsodeklaration/provtagning/meddelande kan skickas in längre).
 */
function mbp_portal_nipt_is_closed( WC_Order $order ): bool {
    return (bool) $order->get_meta( '_mbp_nipt_closed_at' );
}

/* =============================================================
   PERSONAL-ENDPOINTS
   ============================================================= */

function mbp_portal_nipt_process_send( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }

    $to_email = $order->get_billing_email();
    if ( ! $to_email ) {
        return new WP_Error( 'mbp_no_email', 'Ordern saknar en e-postadress att skicka till.', [ 'status' => 400 ] );
    }

    $token   = mbp_portal_nipt_mint_token( $order );
    $sent_at = $order->get_meta( '_mbp_nipt_token_sent_at' );

    $link       = mbp_portal_get_patient_portal_base_url( $order ) . '/nipt-process/?token=' . $token;
    $first_name = $order->get_billing_first_name() ?: 'där';

    $sent = mbp_portal_send_patient_mail(
        $order, $to_email, 'Din NIPT-undersökning',
        '<p>Hej ' . esc_html( $first_name ) . ',</p>'
        . '<p>Här är din personliga sida där du kan följa din NIPT-beställning steg för steg – fylla i hälsodeklaration, ange provtagningstid och se när provsvaret är klart.</p>',
        'Till min NIPT-undersökning', $link,
        '<p>Spara gärna länken – du använder samma länk genom hela processen.</p>',
        'Din personliga sida för NIPT-beställningen – Mina Blodprover',
        'Din personliga sida för NIPT-undersökningen – niptonline.se',
        'process_link'
    );

    if ( ! $sent ) {
        return new WP_Error( 'mbp_mail_failed', 'Mejlet kunde inte skickas. Kontrollera SMTP-inställningarna.', [ 'status' => 500 ] );
    }

    $operator = mbp_portal_get_current_user();
    mbp_portal_write_extended_log( 'NIPT-LANK-SKICKAT', $order->get_id(), $operator );
    $order->add_order_note( sprintf( 'NIPT-processlänk skickad till patient av %s.', $operator['name'] ), false );
    $order->save();

    return rest_ensure_response( [ 'ok' => true, 'sentAt' => $sent_at ] );
}

function mbp_portal_nipt_process_revoke( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }

    $order->delete_meta_data( '_mbp_nipt_token_hash' );
    $order->delete_meta_data( '_mbp_nipt_token_expires' );
    $order->delete_meta_data( '_mbp_nipt_token_enc' );
    $order->save();

    $operator = mbp_portal_get_current_user();
    mbp_portal_write_extended_log( 'NIPT-LANK-SPARRAD', $order->get_id(), $operator );
    $order->add_order_note( sprintf( 'NIPT-processlänk spärrad av %s.', $operator['name'] ), false );
    $order->save();

    return rest_ensure_response( [ 'ok' => true ] );
}

function mbp_portal_nipt_process_mark_result_delivered( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }

    $operator = mbp_portal_get_current_user();

    // SMS först (kontrollen kräver att ordern ännu inte är markerad), men aldrig så att markeringen blockeras.
    $sms = null;
    if ( filter_var( $req->get_param( 'sendSms' ), FILTER_VALIDATE_BOOLEAN ) && function_exists( 'mbp_tel_send_result_sms' ) ) {
        [ $sms_status, $sms_msg ] = mbp_tel_send_result_sms( $order, $operator );
        $sms = [ 'status' => $sms_status, 'message' => $sms_msg ];
    }

    $delivered_at = current_time( 'mysql' );
    $order->update_meta_data( '_mbp_nipt_result_delivered_at', $delivered_at );
    $order->save();

    mbp_portal_write_extended_log( 'NIPT-SVAR-LEVERERAT', $order->get_id(), $operator );
    $order->add_order_note( sprintf( 'Provsvar markerat som rapporterat (via externt system) av %s.', $operator['name'] ), false );
    $order->save();

    return rest_ensure_response( [ 'ok' => true, 'deliveredAt' => $delivered_at, 'sms' => $sms ] );
}

/**
 * Avslutar hela NIPT-ärendet – för användning efter att provsvaret är
 * levererat, så att patienten inte kan fortsätta nå sin processida eller
 * skicka meddelanden långt senare. Skiljer sig från "Spärra länk" (som är
 * till för säkerhetsincidenter/felskickade länkar) genom namn och loggning,
 * men återanvänder samma tekniska spärr av processlänken – och stänger
 * även en ev. öppen meddelandetråd. Kan inte ångras av patienten; en ny
 * länk måste i så fall skickas manuellt av personal igen.
 */
function mbp_portal_nipt_process_close( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }

    $closed_at = current_time( 'mysql' );
    $operator  = mbp_portal_get_current_user();

    $order->update_meta_data( '_mbp_nipt_closed_at', $closed_at );
    $order->update_meta_data( '_mbp_nipt_closed_by', (int) $operator['id'] );
    $order->update_meta_data( '_mbp_message_thread_status', 'closed' );
    // Hashen får stå kvar (så statusendpointen fortfarande kan visa ett
    // vänligt "ärendet är avslutat"-meddelande), men den återställbara
    // kopian tas bort – ingen ska kunna återskapa en fungerande länk till
    // ett avslutat ärende, inte ens av misstag via mejlfunktionen.
    $order->delete_meta_data( '_mbp_nipt_token_enc' );
    $order->save();

    mbp_portal_write_extended_log( 'NIPT-ARENDE-AVSLUTAT', $order->get_id(), $operator );
    $order->add_order_note( sprintf( 'NIPT-ärendet avslutat av %s. Patientens processlänk är inte längre aktiv.', $operator['name'] ), false );
    $order->save();

    return rest_ensure_response( [ 'ok' => true, 'closedAt' => $closed_at ] );
}

/* =============================================================
   PUBLIK ENDPOINT (patienten – token istället för session)
   ============================================================= */

function mbp_portal_nipt_process_get_status( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $ip = mbp_portal_get_client_ip();
    if ( ! mbp_nipt_check_rate_limit( $ip ) ) {
        return new WP_Error( 'mbp_rate_limited', 'För många förfrågningar. Försök igen senare.', [ 'status' => 429 ] );
    }

    $token = sanitize_text_field( $req->get_param( 'token' ) ?? '' );
    $order = $token ? mbp_portal_nipt_resolve_process_token_from_raw( $token ) : null;

    if ( ! $order ) {
        mbp_nipt_record_attempt( $ip );
        return new WP_Error( 'mbp_nipt_invalid_link', 'Länken är ogiltig eller har gått ut. Kontakta oss för en ny länk.', [ 'status' => 404 ] );
    }

    if ( mbp_portal_nipt_is_closed( $order ) ) {
        return rest_ensure_response( [ 'valid' => true, 'closed' => true ] );
    }

    // Senast inne (bara senaste tidpunkten, ingen historik). Skrivs högst var tionde minut (listan
    // "Senast inloggad" i portalen visar klockslaget) och bara när patientens sida frågar efter status,
    // så mejlskannrar som hämtar HTML räknas inte.
    $last_seen = $order->get_meta( '_mbp_nipt_last_seen_at' );
    if ( ! $last_seen || ( current_time( 'timestamp' ) - (int) strtotime( (string) $last_seen ) ) >= 10 * MINUTE_IN_SECONDS ) {
        $order->update_meta_data( '_mbp_nipt_last_seen_at', current_time( 'mysql' ) );
        $order->save_meta_data();
    }

    $wc_status = $order->get_status();
    $cancelled = in_array( $wc_status, [ 'refunded', 'cancelled', 'failed' ], true );

    $hd_status       = $order->get_meta( '_mbp_hd_status' ) ?: 'none';
    $sampling_status = $order->get_meta( '_mbp_sampling_status' ) ?: 'none';
    $result_delivered_at = $order->get_meta( '_mbp_nipt_result_delivered_at' ) ?: null;

    return rest_ensure_response( [
        'valid'         => true,
        'closed'        => false,
        'orderNumber'   => $order->get_order_number(),
        // 'NO' för norska ordrar: patientsidan visar då norsk text (assets/nipt-nb.js). Svenska ordrar: oförändrat.
        'market'        => function_exists( 'mbp_portal_order_market' ) ? mbp_portal_order_market( $order ) : 'SE',
        'orderCreated'  => mbp_portal_wc_datetime_to_iso( $order->get_date_created() ),
        'firstName'     => $order->get_billing_first_name(),
        // Patientens eget postnummer (5 siffror) – används av patientsidan för "provtagningsställen nära dig".
        // Bara postnumret, inte adressen; skickas bara till den som har den personliga processlänken.
        'postcode'      => preg_replace( '/\D/', '', (string) ( $order->get_shipping_postcode() ?: $order->get_billing_postcode() ) ),
        'cancelled'     => $cancelled,
        'paid'          => $order->is_paid(),
        'paidAt'        => mbp_portal_wc_datetime_to_iso( $order->get_date_paid() ),
        'kitShipped'    => $wc_status === 'completed',
        // Norsk order med provtagning på kliniken (Strömstad): inget kit skickas hem, så patientsidan visar "provtas på kliniken" i stället för leveransstatus.
        'clinicTrack'   => function_exists( 'mbp_no_is_clinic_track' ) && mbp_no_is_clinic_track( $order ),
        'hd'            => [
            'status'      => $hd_status,
            'sentAt'      => $order->get_meta( '_mbp_hd_sent_at' ) ?: null,
            'submittedAt' => $order->get_meta( '_mbp_hd_submitted_at' ) ?: null,
            'reopened'    => function_exists( 'mbp_hd_is_reopened' ) && mbp_hd_is_reopened( $order ),
            'access'      => function_exists( 'mbp_hd_patient_access' ) ? mbp_hd_patient_access( $order ) : 'none',
        ],
        'sampling'      => [
            'status'      => $sampling_status,
            'date'        => $order->get_meta( '_mbp_sampling_date' ) ?: null,
            'time'        => $order->get_meta( '_mbp_sampling_time' ) ?: null,
            'comment'     => $order->get_meta( '_mbp_sampling_comment' ) ?: null,
            'submittedAt' => $order->get_meta( '_mbp_sampling_submitted_at' ) ?: null,
        ],
        'result'        => [
            'deliveredAt' => $result_delivered_at,
        ],
        'survey'        => [
            'done' => (bool) $order->get_meta( '_mbp_nipt_survey_done_at' ),
            // Personalen har skickat enkäten (patientsidan visar steg 5 + enkätkortet först då).
            'sent' => (bool) ( $order->get_meta( '_mbp_nipt_survey_sent_at' ) ?: $order->get_meta( '_mbp_nipt_survey_shown_at' ) ),
        ],
        'documents'     => mbp_nipt_get_documents(),
        'delivery'      => mbp_dl_patient_status( $order ),
        // Paketkort (PostNord): sparad status från bakgrundsjobbet, patientens besök anropar aldrig PostNord.
        'package'       => ( ! $cancelled && function_exists( 'mbp_pnp_for_order' ) ) ? mbp_pnp_for_order( $order ) : null,
        // Bokad tid hos kliniken (kortet "Min bokade tid"): bara när personalen eller kliniken har angett en tid och provet inte är taget.
        'booking'       => ( ! $cancelled && function_exists( 'mbp_clinic_patient_booking' ) ) ? mbp_clinic_patient_booking( $order ) : null,
    ] );
}

/* =============================================================
   AUTO-INKLUDERING I "FÄRDIGBEHANDLAD"-MEJLET
   För NIPT-ordrar behöver personalen inte längre klicka "Skicka länk"
   separat. Processlänken genereras och läggs till direkt i
   WooCommerces befintliga "Beställning slutförd"-mejl
   (customer_completed_order), som redan skickas automatiskt när
   personalportalen sätter ordern till "Färdigbehandlad"
   (mbp_portal_update_order_status() i rest/orders.php).

   Krokar in på 'mbp_nipt_before_order_summary', en egen action som
   temats e-postmall (wordpress-theme/Blocksy-child/woocommerce/emails/
   customer-completed-order.php) avfyrar precis före ordersammanfattningen
   – WooCommerce har ingen inbyggd krok exakt där. Fungerar bara för
   HTML-versionen av mejlet (temat har ingen anpassad plain text-mall).

   "Skicka länk"-knappen i personalportalen finns kvar som manuell
   återutskicksväg (t.ex. om detta mejl av någon anledning inte gick
   fram, eller om länken behöver bytas ut).
   ============================================================= */

add_action( 'mbp_nipt_before_order_summary', 'mbp_nipt_append_process_link_to_completed_email', 10, 4 );
function mbp_nipt_append_process_link_to_completed_email( $order, $sent_to_admin, $plain_text, $email ): void {
    if ( $sent_to_admin ) return;
    if ( ! ( $order instanceof WC_Order ) ) return;
    if ( ! $email || $email->id !== 'customer_completed_order' ) return;
    if ( ! mbp_nipt_order_is_nipt( $order ) ) return;

    // Redan skickad tidigare (automatiskt eller manuellt via "Skicka länk") – rör inte.
    if ( $order->get_meta( '_mbp_nipt_token_sent_at' ) ) return;

    if ( ! $order->get_billing_email() ) return;

    $token = mbp_portal_nipt_mint_token( $order );
    $link  = mbp_portal_get_patient_portal_base_url( $order ) . '/nipt-process/?token=' . $token;

    if ( $plain_text ) {
        echo "\n" . 'Din NIPT-undersökning' . "\n"
           . 'Här kan du följa din NIPT-undersökning steg för steg – fylla i hälsodeklaration, ange provtagningstid och se när provsvaret är klart:' . "\n"
           . $link . "\n\n"
           . 'Spara gärna länken – du använder samma länk genom hela processen.' . "\n";
    } else {
        echo '<h2 style="margin:28px 0 8px;color:#113a41;font-size:17px;">Din NIPT-undersökning</h2>'
           . '<p>Här kan du följa din NIPT-undersökning steg för steg – fylla i hälsodeklaration, ange provtagningstid och se när provsvaret är klart.</p>'
           . '<p style="margin:20px 0;"><a href="' . esc_url( $link ) . '" style="display:inline-block;padding:14px 28px;background-color:#1D8A98;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:600;font-size:15px;">Till min NIPT-undersökning</a></p>'
           . '<p>Spara gärna länken – du använder samma länk genom hela processen.</p>';
    }

    $order->add_order_note( 'NIPT-processlänk automatiskt inkluderad i mejlet om slutförd beställning.', false );
    $order->save();

    // SMS med kortlänk samtidigt som mejlet (bara niptonline, en gång per order, blockerar aldrig mejlet).
    if ( function_exists( 'mbp_nipt_send_kit_sms' ) ) {
        mbp_nipt_send_kit_sms( $order );
    }
    if ( function_exists( 'mbp_am_schedule_for_order' ) ) {
        mbp_am_schedule_for_order( $order );
    }
}

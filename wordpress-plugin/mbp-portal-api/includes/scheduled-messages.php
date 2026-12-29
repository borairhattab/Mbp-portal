<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   SCHEMALAGDA MEDDELANDEN I CHATTEN (personal -> patient)
   Personalen skriver ett svar nu och väljer när det ska skickas (t.ex. kl. 08:00 efter ett nattligt svar).

   - Texten sparas KRYPTERAD (message-crypto.php, samma nyckel som tråden) i ett metafält på ordern
     (_mbp_sched_msgs, JSON-lista). Schemaläggaren (WooCommerces Action Scheduler) får bara order-id och
     ett slumpat id, aldrig texten.
   - Patienten ser ingenting och får ingen notis förrän meddelandet skickas. Då beter det sig som ett vanligt
     personalsvar: läggs i tråden med skicktidpunkten, öppnar en stängd tråd och patienten mejlas en notis.
   - Tid anges i WP:s tidszon (Europe/Stockholm). Action Scheduler körs via WP-cron, normalt 1-2 minuter efter
     tiden, som mest ett tiotal minuter.
   - Skickas högst en gång: posten tas bort från listan INNAN meddelandet läggs i tråden. Ångra och "Skicka nu"
     tar bort posten på samma sätt. Ett kvarglömt schemalagt jobb utan post gör ingenting.
   - Vid körning kontrolleras ordern igen: avslutat ärende, återbetald/avbruten/raderad order eller raderade
     patientuppgifter stoppar utskicket (orderanteckning förklarar varför).
   ============================================================= */

define( 'MBP_SM_META',  '_mbp_sched_msgs' );
define( 'MBP_SM_GROUP', 'mbp-scheduled-messages' );
define( 'MBP_SM_HOOK',  'mbp_sm_send' );
define( 'MBP_SM_MAX_PER_ORDER', 10 );
define( 'MBP_SM_MAX_DAYS', 90 );

add_action( 'rest_api_init', function () {
    $auth = 'mbp_portal_auth_required';
    register_rest_route( 'mbp/v1', '/orders/(?P<id>\d+)/messages/schedule', [
        'methods' => 'POST', 'callback' => 'mbp_sm_route_schedule', 'permission_callback' => $auth,
    ] );
    register_rest_route( 'mbp/v1', '/orders/(?P<id>\d+)/messages/scheduled/(?P<sid>[a-f0-9]{16})/cancel', [
        'methods' => 'POST', 'callback' => 'mbp_sm_route_cancel', 'permission_callback' => $auth,
    ] );
    register_rest_route( 'mbp/v1', '/orders/(?P<id>\d+)/messages/scheduled/(?P<sid>[a-f0-9]{16})/send-now', [
        'methods' => 'POST', 'callback' => 'mbp_sm_route_send_now', 'permission_callback' => $auth,
    ] );
} );
add_action( MBP_SM_HOOK, 'mbp_sm_run', 10, 2 );

/* ---------- Lagring ---------- */

/** Alla väntande poster på ordern: [ [ id, enc, at (unix), by (användar-id), byName, created (WP-tid) ], ... ] */
function mbp_sm_load( WC_Order $order ): array {
    $raw  = (string) $order->get_meta( MBP_SM_META );
    $list = $raw !== '' ? json_decode( $raw, true ) : [];
    if ( ! is_array( $list ) ) return [];
    return array_values( array_filter( $list, static fn( $i ) => is_array( $i ) && ! empty( $i['id'] ) && ! empty( $i['enc'] ) ) );
}

function mbp_sm_store( WC_Order $order, array $list ): void {
    if ( $list ) $order->update_meta_data( MBP_SM_META, wp_json_encode( array_values( $list ) ) );
    else $order->delete_meta_data( MBP_SM_META );
    $order->save();
}

/** Tar bort en post och returnerar den (null om den inte fanns). Läser ordern på nytt så att två anrop inte båda får den. */
function mbp_sm_claim( int $order_id, string $sid ): ?array {
    $order = wc_get_order( $order_id );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) return null;
    $list = mbp_sm_load( $order ); $found = null; $rest = [];
    foreach ( $list as $i ) { if ( $i['id'] === $sid && $found === null ) $found = $i; else $rest[] = $i; }
    if ( $found === null ) return null;
    mbp_sm_store( $order, $rest );
    return $found;
}

function mbp_sm_unschedule( int $order_id, string $sid ): void {
    if ( function_exists( 'as_unschedule_action' ) ) as_unschedule_action( MBP_SM_HOOK, [ $order_id, $sid ], MBP_SM_GROUP );
    if ( function_exists( 'wp_clear_scheduled_hook' ) ) wp_clear_scheduled_hook( MBP_SM_HOOK, [ $order_id, $sid ] );
}

/** Det personalen ser i meddelandekortet. patientRepliedSince = patienten har skrivit sedan meddelandet schemalades. */
function mbp_sm_format( WC_Order $order ): array {
    $list = mbp_sm_load( $order ); $out = [];
    if ( ! $list ) return $out;
    $last_patient = '';
    foreach ( mbp_portal_get_messages( $order->get_id() ) as $row ) {
        if ( $row['sender'] === 'patient' && $row['created_at'] > $last_patient ) $last_patient = $row['created_at'];
    }
    usort( $list, static fn( $a, $b ) => (int) $a['at'] <=> (int) $b['at'] );
    foreach ( $list as $i ) {
        $text = mbp_portal_decrypt_message( (string) $i['enc'] );
        if ( $text === null ) continue;
        $out[] = [
            'id'                  => $i['id'],
            'text'                => $text,
            'sendAt'              => wp_date( 'c', (int) $i['at'] ),
            'by'                  => (string) ( $i['byName'] ?? '' ),
            'createdAt'           => ! empty( $i['created'] ) ? mbp_portal_wp_datetime_to_iso( (string) $i['created'] ) : null,
            'patientRepliedSince' => $last_patient !== '' && ! empty( $i['created'] ) && $last_patient > $i['created'],
        ];
    }
    return $out;
}

/** Svar till portalen: samma form som meddelandelistan. */
function mbp_sm_response( WC_Order $order ) {
    return rest_ensure_response( [
        'status'    => mbp_portal_message_thread_status( $order ),
        'messages'  => mbp_portal_format_messages( $order->get_id() ),
        'scheduled' => mbp_sm_format( $order ),
    ] );
}

/* ---------- Tid ---------- */

/** "ÅÅÅÅ-MM-DD TT:MM" i WP:s tidszon -> unix-tid, eller null om formatet är fel. */
function mbp_sm_parse_time( string $s ): ?int {
    $s = trim( str_replace( 'T', ' ', $s ) );
    $d = DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $s, wp_timezone() );
    if ( ! $d || $d->format( 'Y-m-d H:i' ) !== $s ) return null;   // avvisar t.ex. 2026-02-30
    return $d->getTimestamp();
}

/* ---------- Rutter ---------- */

function mbp_sm_order_for_route( WP_REST_Request $req ) {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    if ( function_exists( 'mbp_portal_is_provitalia_order' ) && mbp_portal_is_provitalia_order( $order ) ) {
        return new WP_Error( 'mbp_bad_request', 'Provitalia-ordrar har ingen chatt mot patienten.', [ 'status' => 400 ] );
    }
    return $order;
}

function mbp_sm_route_schedule( WP_REST_Request $req ) {
    $order = mbp_sm_order_for_route( $req );
    if ( is_wp_error( $order ) ) return $order;

    $text = trim( (string) ( $req->get_param( 'text' ) ?? '' ) );
    if ( $text === '' ) return new WP_Error( 'mbp_bad_request', 'Meddelandet får inte vara tomt.', [ 'status' => 400 ] );
    if ( mb_strlen( $text ) > 4000 ) return new WP_Error( 'mbp_bad_request', 'Meddelandet är för långt.', [ 'status' => 400 ] );

    $ts = mbp_sm_parse_time( (string) ( $req->get_param( 'sendAt' ) ?? '' ) );
    if ( $ts === null ) return new WP_Error( 'mbp_bad_request', 'Ogiltig tid.', [ 'status' => 400 ] );
    if ( $ts < time() + 60 ) return new WP_Error( 'mbp_bad_request', 'Tiden måste ligga minst en minut framåt.', [ 'status' => 400 ] );
    if ( $ts > time() + MBP_SM_MAX_DAYS * DAY_IN_SECONDS ) return new WP_Error( 'mbp_bad_request', 'Tiden får ligga högst ' . MBP_SM_MAX_DAYS . ' dagar framåt.', [ 'status' => 400 ] );
    if ( $order->get_meta( '_mbp_nipt_closed_at' ) ) return new WP_Error( 'mbp_bad_request', 'Ärendet är avslutat.', [ 'status' => 400 ] );

    $list = mbp_sm_load( $order );
    if ( count( $list ) >= MBP_SM_MAX_PER_ORDER ) return new WP_Error( 'mbp_bad_request', 'Det finns redan ' . MBP_SM_MAX_PER_ORDER . ' schemalagda meddelanden på ordern.', [ 'status' => 400 ] );

    $enc = mbp_portal_encrypt_message( $text );
    if ( ! $enc ) return new WP_Error( 'mbp_no_key', 'Krypteringsnyckeln (MBP_MESSAGE_KEY_B64) saknas i wp-config.php.', [ 'status' => 500 ] );

    $op  = mbp_portal_get_current_user();
    $sid = bin2hex( random_bytes( 8 ) );
    $list[] = [ 'id' => $sid, 'enc' => $enc, 'at' => $ts, 'by' => (int) ( $op['id'] ?? 0 ), 'byName' => (string) ( $op['name'] ?? '' ), 'created' => current_time( 'mysql' ) ];
    mbp_sm_store( $order, $list );

    if ( function_exists( 'as_schedule_single_action' ) ) as_schedule_single_action( $ts, MBP_SM_HOOK, [ $order->get_id(), $sid ], MBP_SM_GROUP );
    else wp_schedule_single_event( $ts, MBP_SM_HOOK, [ $order->get_id(), $sid ] );

    $order->add_order_note( sprintf( 'Meddelande till patienten schemalagt till %s%s.', wp_date( 'Y-m-d H:i', $ts ), $op ? ' av ' . $op['name'] : '' ), false );
    if ( $op ) mbp_portal_write_extended_log( 'MEDDELANDE-SCHEMALAGT', $order->get_id(), $op );
    return mbp_sm_response( wc_get_order( $order->get_id() ) );
}

function mbp_sm_route_cancel( WP_REST_Request $req ) {
    $order = mbp_sm_order_for_route( $req );
    if ( is_wp_error( $order ) ) return $order;
    $sid = (string) $req['sid'];
    if ( mbp_sm_claim( $order->get_id(), $sid ) === null ) return new WP_Error( 'mbp_not_found', 'Meddelandet finns inte längre (det kan redan ha skickats).', [ 'status' => 404 ] );
    mbp_sm_unschedule( $order->get_id(), $sid );
    $op = mbp_portal_get_current_user();
    $o2 = wc_get_order( $order->get_id() );
    $o2->add_order_note( 'Schemalagt meddelande ångrat' . ( $op ? ' av ' . $op['name'] : '' ) . '.', false );
    if ( $op ) mbp_portal_write_extended_log( 'MEDDELANDE-SCHEMALAGT-ANGRAT', $order->get_id(), $op );
    return mbp_sm_response( $o2 );
}

function mbp_sm_route_send_now( WP_REST_Request $req ) {
    $order = mbp_sm_order_for_route( $req );
    if ( is_wp_error( $order ) ) return $order;
    $sid  = (string) $req['sid'];
    $item = mbp_sm_claim( $order->get_id(), $sid );
    if ( $item === null ) return new WP_Error( 'mbp_not_found', 'Meddelandet finns inte längre (det kan redan ha skickats).', [ 'status' => 404 ] );
    mbp_sm_unschedule( $order->get_id(), $sid );
    $err = mbp_sm_deliver( $order->get_id(), $item, 'Skickades nu i stället för vid den schemalagda tiden' );
    if ( $err ) return new WP_Error( 'mbp_bad_request', $err, [ 'status' => 400 ] );
    $op = mbp_portal_get_current_user();
    if ( $op ) mbp_portal_write_extended_log( 'MEDDELANDE-SCHEMALAGT-SKICKAT-NU', $order->get_id(), $op );
    return mbp_sm_response( wc_get_order( $order->get_id() ) );
}

/* ---------- Utskick ---------- */

/** Varför ordern inte ska få något meddelande längre, eller null om det är fritt fram. */
function mbp_sm_block_reason( WC_Order $o ): ?string {
    if ( in_array( $o->get_status(), [ 'cancelled', 'refunded', 'failed', 'trash' ], true ) ) return 'ordern är avbruten, återbetald eller raderad';
    if ( $o->get_meta( '_mbp_nipt_closed_at' ) ) return 'ärendet är avslutat';
    if ( $o->get_meta( '_mbp_pv_data_deleted_at' ) ) return 'patientuppgifterna är raderade';
    return null;
}

/**
 * Lägger meddelandet i tråden och avisera patienten. Posten är redan borttagen från listan (claim) när detta körs.
 * Returnerar felmeddelande (inget skickat) eller null.
 */
function mbp_sm_deliver( int $order_id, array $item, string $how ): ?string {
    $o = wc_get_order( $order_id );
    if ( ! $o || is_a( $o, 'WC_Order_Refund' ) ) return 'Ordern hittades inte.';
    $why = mbp_sm_block_reason( $o );
    if ( $why !== null ) {
        $o->add_order_note( sprintf( 'Schemalagt meddelande (av %s) skickades inte: %s.', $item['byName'] ?? '?', $why ), false );
        return 'Meddelandet skickades inte: ' . $why . '.';
    }
    $o->update_meta_data( '_mbp_message_thread_status', 'open' );   // personalens svar öppnar en stängd tråd, som vid ett vanligt svar
    $o->save();
    mbp_portal_insert_message( $order_id, 'staff', ! empty( $item['by'] ) ? (int) $item['by'] : null, (string) $item['enc'] );
    if ( function_exists( 'mbp_portal_notify_patient_new_message' ) ) mbp_portal_notify_patient_new_message( $o );
    $o->add_order_note( sprintf( 'Schemalagt meddelande från %s skickat i chatten (%s). Patienten fick vanlig mejlnotis.', $item['byName'] ?? 'personal', $how ), false );
    return null;
}

/** Action Scheduler-jobbet. */
function mbp_sm_run( $order_id, $sid = '' ): void {
    try {
        $order_id = (int) $order_id; $sid = (string) $sid;
        if ( $order_id <= 0 || $sid === '' ) return;
        $item = mbp_sm_claim( $order_id, $sid );   // finns posten inte (ångrad/skickad) händer ingenting
        if ( $item === null ) return;
        mbp_sm_deliver( $order_id, $item, 'på den schemalagda tiden' );
    } catch ( \Throwable $e ) {
        // Får aldrig fatalfela i cron. Posten är redan borttagen, så ett fel ger ett uteblivet utskick, aldrig ett dubbelt.
        $o = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $order_id ) : null;
        if ( $o ) $o->add_order_note( 'VARNING: ett schemalagt meddelande kunde inte skickas (tekniskt fel). Kontrollera tråden och skriv om det vid behov.', false );
    }
}

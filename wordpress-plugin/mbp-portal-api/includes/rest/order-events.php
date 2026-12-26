<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   ORDERHÄNDELSER – AKTIVITETSMÄRKNING
   Enkel händelselogg (wp_mbp_portal_order_events, se includes/db.php)
   som markerar när patienten gjort något som personalen behöver se:
   hälsodeklaration inskickad, provtagning registrerad, nytt meddelande.
   Klockan i portalens header och etiketterna i orderlistan bygger på
   den här endpointen. Samma mekanism återanvänds rakt av av
   rest/messages.php för "nytt meddelande"-händelser.
   ============================================================= */

function mbp_portal_register_order_events_routes(): void {
    $ns   = 'mbp/v1';
    $auth = 'mbp_portal_auth_required';

    register_rest_route( $ns, '/orders/events/unseen', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_get_unseen_order_events',
        'permission_callback' => $auth,
    ] );

    register_rest_route( $ns, '/orders/(?P<id>\d+)/events/mark-seen', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_mark_order_events_seen_route',
        'permission_callback' => $auth,
    ] );

    // Klockan: "Visa fler". Äldre aktiviteter (lästa och olästa) i sidor, nyast först, valfritt för en verksamhet.
    register_rest_route( $ns, '/orders/events/history', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_get_order_events_history',
        'permission_callback' => $auth,
    ] );

    // Klockan: markera EN händelse som läst eller oläst (rad för rad).
    register_rest_route( $ns, '/orders/events/(?P<event_id>\d+)/mark-seen', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_mark_one_event_seen_route',
        'permission_callback' => $auth,
    ] );
    register_rest_route( $ns, '/orders/events/(?P<event_id>\d+)/mark-unread', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_mark_one_event_unread_route',
        'permission_callback' => $auth,
    ] );

    // "Markera som oläst": lägger en osedd händelse på ordern så att den får prick/etikett i
    // orderlistan, räknas i klockan och fångas av filtret "Olästa meddelanden". Gemensam för
    // all personal (samma modell som övriga händelser).
    register_rest_route( $ns, '/orders/(?P<id>\d+)/events/mark-unread', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_mark_order_unread_route',
        'permission_callback' => $auth,
    ] );
}

/** Så många av de senaste aktiviteterna klockan alltid visar, även när allt är avbockat. */
const MBP_PORTAL_BELL_MIN_EVENTS = 5;

/** En händelse i klockans format, eller null om ordern inte längre finns (raderad/återbetalning). */
function mbp_portal_bell_format_event( array $row, bool $seen ): ?array {
    $order = wc_get_order( (int) $row['order_id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) return null;
    return [
        'id'           => (int) $row['id'],
        'orderId'      => (int) $row['order_id'],
        'orderNumber'  => $order->get_order_number(),
        'customerName' => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
        'type'         => $row['type'],
        'createdAt'    => mbp_portal_wp_datetime_to_iso( $row['created_at'] ),
        'seen'         => $seen,
        'brand'        => mbp_portal_order_brand( $order ), // klockans flikar per verksamhet
        'market'       => mbp_portal_order_market( $order ),
    ];
}

/**
 * Klockans lista: alla osedda händelser (som förut, högst 30) och, om det är färre än fem, de senaste redan sedda
 * som fyller upp till fem. Nyast först. 'seen' skiljer dem åt. 'count' är fortfarande antalet OSEDDA (siffran på klockan).
 */
function mbp_portal_get_unseen_order_events( WP_REST_Request $req ): WP_REST_Response {
    $format = 'mbp_portal_bell_format_event';

    $events = [];
    foreach ( mbp_portal_get_unseen_events( 30 ) as $row ) {
        $e = $format( $row, false );
        if ( $e ) $events[] = $e;
    }

    $need = MBP_PORTAL_BELL_MIN_EVENTS - count( $events );
    if ( $need > 0 ) {
        $added = 0;
        // Några extra rader om en händelse hör till en order som raderats.
        foreach ( mbp_portal_get_recent_seen_events( $need + 10 ) as $row ) {
            $e = $format( $row, true );
            if ( ! $e ) continue;
            $events[] = $e;
            if ( ++$added >= $need ) break;
        }
    }

    usort( $events, static fn( $a, $b ) => strcmp( $b['createdAt'], $a['createdAt'] ) ?: $b['id'] <=> $a['id'] );

    // Olästa per verksamhet (exakt, över alla osedda och inte bara de 30 som listas) till flikarna i klockan.
    $brand_counts = [ 'minablodprover' => 0, 'niptonline' => 0, 'provitalia' => 0 ];
    $brand_of     = [];
    foreach ( mbp_portal_get_unseen_events( 2000 ) as $row ) {
        $oid = (int) $row['order_id'];
        if ( ! array_key_exists( $oid, $brand_of ) ) {
            $o = wc_get_order( $oid );
            $brand_of[ $oid ] = ( $o && ! is_a( $o, 'WC_Order_Refund' ) ) ? mbp_portal_order_brand( $o ) : null;
        }
        if ( $brand_of[ $oid ] !== null ) $brand_counts[ $brand_of[ $oid ] ]++;
    }

    return rest_ensure_response( [
        // Bara olästa som går att visa (order finns kvar). En oläst händelse på en raderad order gav en röd prick
        // som ingen kunde bocka av. Summan av flikarna = siffran på klockan.
        'count'       => array_sum( $brand_counts ),
        'brandCounts' => $brand_counts,
        'events'      => $events,
    ] );
}

/**
 * Klockans "Visa fler": äldre aktiviteter, lästa och olästa, nyast först. offset räknar råa rader (så att sidor hänger ihop
 * även när rader hoppas över för raderade ordrar eller en annan verksamhet), 'next' är nästa offset och 'hasMore' om det finns mer.
 * Parametrar: offset (0), limit (20, högst 50), brand (valfri: minablodprover | niptonline | provitalia).
 */
function mbp_portal_get_order_events_history( WP_REST_Request $req ): WP_REST_Response {
    global $wpdb;
    $table  = $wpdb->prefix . 'mbp_portal_order_events';
    $offset = max( 0, (int) $req->get_param( 'offset' ) );
    $limit  = (int) $req->get_param( 'limit' ); if ( $limit < 1 ) $limit = 20; if ( $limit > 50 ) $limit = 50;
    $brand  = (string) $req->get_param( 'brand' );
    if ( ! in_array( $brand, [ 'minablodprover', 'niptonline', 'provitalia' ], true ) ) $brand = '';

    $events = []; $hasMore = false; $scanned = 0; $maxScan = 600;
    while ( count( $events ) < $limit && $scanned < $maxScan ) {
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT id, order_id, type, created_at, seen_at FROM {$table} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d",
            100, $offset
        ), ARRAY_A ) ?: [];
        if ( ! $rows ) { $hasMore = false; break; }
        foreach ( $rows as $i => $row ) {
            $offset++; $scanned++;
            $e = mbp_portal_bell_format_event( $row, $row['seen_at'] !== null );
            if ( $e && ( $brand === '' || $e['brand'] === $brand ) ) $events[] = $e;
            if ( count( $events ) >= $limit ) { $hasMore = true; break 2; }
        }
        if ( count( $rows ) < 100 ) break;
        $hasMore = true;
    }
    // Hoppade vi ur på maxScan kan det finnas mer; annars slut om sista sidan var kortare än 100.
    return rest_ensure_response( [ 'events' => $events, 'next' => $offset, 'hasMore' => $hasMore ] );
}

function mbp_portal_mark_order_events_seen_route( WP_REST_Request $req ): WP_REST_Response {
    $order_id = (int) $req['id'];
    $operator = mbp_portal_get_current_user();

    mbp_portal_mark_order_events_seen( $order_id, (int) $operator['id'] );

    return rest_ensure_response( [ 'ok' => true ] );
}

/** Klockan: bocka av en enskild händelse. */
function mbp_portal_mark_one_event_seen_route( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $operator = mbp_portal_get_current_user();
    if ( ! mbp_portal_set_event_seen( (int) $req['event_id'], true, (int) ( $operator['id'] ?? 0 ) ) ) {
        return new WP_Error( 'mbp_not_found', 'Händelsen hittades inte.', [ 'status' => 404 ] );
    }
    return rest_ensure_response( [ 'ok' => true ] );
}

/** Klockan: gör en enskild händelse oläst igen (räknas i siffran, får prick/etikett i orderlistan). */
function mbp_portal_mark_one_event_unread_route( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    if ( ! mbp_portal_set_event_seen( (int) $req['event_id'], false, 0 ) ) {
        return new WP_Error( 'mbp_not_found', 'Händelsen hittades inte.', [ 'status' => 404 ] );
    }
    return rest_ensure_response( [ 'ok' => true ] );
}

/**
 * Egen händelsetyp ('message_unread') – INTE 'message_received'. Patientmeddelandets kod
 * (rest/messages.php) skickar bara aviseringsmejl till personalen om det inte redan finns en osedd
 * 'message_received' på ordern; återanvände vi den typen skulle nästa riktiga patientmeddelande
 * efter en oläst-markering inte ge något mejl.
 */
function mbp_portal_mark_order_unread_route( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }

    // Dubbelklick ska inte ge flera händelser.
    if ( ! in_array( 'message_unread', mbp_portal_get_unseen_event_types_for_order( $order->get_id() ), true ) ) {
        mbp_portal_insert_order_event( $order->get_id(), 'message_unread' );
    }

    return rest_ensure_response( [ 'ok' => true ] );
}

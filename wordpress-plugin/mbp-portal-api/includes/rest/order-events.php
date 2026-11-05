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
}

function mbp_portal_get_unseen_order_events( WP_REST_Request $req ): WP_REST_Response {
    $rows = mbp_portal_get_unseen_events( 30 );

    $events = [];
    foreach ( $rows as $row ) {
        $order = wc_get_order( (int) $row['order_id'] );
        if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) continue;

        $events[] = [
            'id'           => (int) $row['id'],
            'orderId'      => (int) $row['order_id'],
            'orderNumber'  => $order->get_order_number(),
            'customerName' => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
            'type'         => $row['type'],
            'createdAt'    => mbp_portal_wp_datetime_to_iso( $row['created_at'] ),
        ];
    }

    return rest_ensure_response( [
        'count'  => mbp_portal_get_unseen_event_count(),
        'events' => $events,
    ] );
}

function mbp_portal_mark_order_events_seen_route( WP_REST_Request $req ): WP_REST_Response {
    $order_id = (int) $req['id'];
    $operator = mbp_portal_get_current_user();

    mbp_portal_mark_order_events_seen( $order_id, (int) $operator['id'] );

    return rest_ensure_response( [ 'ok' => true ] );
}

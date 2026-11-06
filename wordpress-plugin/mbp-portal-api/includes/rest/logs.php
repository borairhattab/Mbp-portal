<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function mbp_portal_register_log_routes(): void {
    register_rest_route( 'mbp/v1', '/logs', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_get_logs',
        'permission_callback' => 'mbp_portal_auth_required',
    ] );
}

function mbp_portal_get_logs( WP_REST_Request $req ): WP_REST_Response {
    global $wpdb;

    $filter = sanitize_text_field( $req->get_param( 'filter' ) ?? 'all' );
    $export = $req->get_param( 'export' ) === '1';
    $page   = max( 1, (int) $req->get_param( 'page' ) );
    $limit  = $export ? 9999 : 50;
    $offset = $export ? 0 : ( $page - 1 ) * $limit;

    $where = '';
    if ( $filter === 'visningar' ) {
        $where = "AND l.action IN ('PNR-DEKRYPTERING', 'HD-DEKRYPTERING')";
    } elseif ( $filter === 'raderingar' ) {
        $where = "AND l.action IN ('RADERING', 'HD-RADERING')";
    }

    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT l.*, u.name AS user_name, u.email AS user_email, u.role AS user_role, u.title AS user_title
         FROM {$wpdb->prefix}mbp_portal_access_log l
         LEFT JOIN {$wpdb->prefix}mbp_portal_users u ON u.id = l.user_id
         WHERE 1=1 {$where}
         ORDER BY l.created_at DESC
         LIMIT %d OFFSET %d",
        $limit,
        $offset
    ), ARRAY_A );

    $total = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM {$wpdb->prefix}mbp_portal_access_log l WHERE 1=1 {$where}"
    );

    $formatted = array_map( function ( $row ) {
        return [
            'id'          => (int) $row['id'],
            't'           => mbp_portal_wp_datetime_to_iso( (string) $row['created_at'] ),
            'action'      => $row['action'],
            'orderNumber' => $row['order_number'],
            'ip'          => $row['ip'],
            'user'        => [
                'id'    => (int) $row['user_id'],
                'name'  => $row['user_name'] ?? 'Okänd',
                'email' => $row['user_email'] ?? '',
                'role'  => $row['user_role'] ?? '',
                'title' => $row['user_title'] ?? '',
            ],
        ];
    }, $rows ?: [] );

    $response = rest_ensure_response( $formatted );
    $response->header( 'X-WP-Total', $total );
    return $response;
}

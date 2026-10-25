<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function mbp_portal_register_catalog_routes(): void {
    $ns    = 'mbp/v1';
    $auth  = 'mbp_portal_auth_required';
    $owner = 'mbp_portal_agare_required';

    // Provkatalog
    register_rest_route( $ns, '/catalog', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_get_catalog',
        'permission_callback' => $auth,
    ] );

    register_rest_route( $ns, '/catalog', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_add_catalog_entry',
        'permission_callback' => $owner,
    ] );

    register_rest_route( $ns, '/catalog/(?P<kod>[A-Za-z0-9_-]+)', [
        'methods'             => 'PATCH',
        'callback'            => 'mbp_portal_update_catalog_entry',
        'permission_callback' => $owner,
    ] );

    // Seed-endpoint – anropas en gång av ägaren efter aktivering
    register_rest_route( $ns, '/catalog/seed', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_seed_catalog',
        'permission_callback' => $owner,
    ] );

    // Provpaket (WooCommerce-produkter med mbp-meta)
    register_rest_route( $ns, '/paket', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_get_paket',
        'permission_callback' => $auth,
    ] );

    register_rest_route( $ns, '/paket/(?P<id>\d+)', [
        'methods'             => 'PATCH',
        'callback'            => 'mbp_portal_update_paket',
        'permission_callback' => $owner,
    ] );
}

/* ---------- Catalog handlers ---------- */

function mbp_portal_get_catalog( WP_REST_Request $req ): WP_REST_Response {
    global $wpdb;
    $search = sanitize_text_field( $req->get_param( 'search' ) ?? '' );

    $where = '';
    $args  = [];
    if ( $search ) {
        $like  = '%' . $wpdb->esc_like( $search ) . '%';
        $where = $wpdb->prepare( 'WHERE (kod LIKE %s OR namn LIKE %s OR kategori LIKE %s)', $like, $like, $like );
    }

    $rows = $wpdb->get_results(
        "SELECT * FROM {$wpdb->prefix}mbp_portal_catalog {$where} ORDER BY kategori, namn",
        ARRAY_A
    );

    return rest_ensure_response( $rows ?: [] );
}

function mbp_portal_add_catalog_entry( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    global $wpdb;

    $kod       = strtoupper( sanitize_text_field( $req->get_param( 'kod' ) ?? '' ) );
    $namn      = sanitize_text_field( $req->get_param( 'namn' ) ?? '' );
    $material  = sanitize_text_field( $req->get_param( 'material' ) ?? '' );
    $kategori  = sanitize_text_field( $req->get_param( 'kategori' ) ?? 'Övrigt' );
    $visnings  = sanitize_text_field( $req->get_param( 'visningsnamn' ) ?? '' );

    if ( ! $kod || ! $namn ) {
        return new WP_Error( 'mbp_bad_request', 'Kod och namn krävs.', [ 'status' => 400 ] );
    }

    $exists = $wpdb->get_var( $wpdb->prepare(
        "SELECT id FROM {$wpdb->prefix}mbp_portal_catalog WHERE kod = %s", $kod
    ) );

    if ( $exists ) {
        return new WP_Error( 'mbp_duplicate', "Analyskoden {$kod} finns redan.", [ 'status' => 409 ] );
    }

    $wpdb->insert(
        $wpdb->prefix . 'mbp_portal_catalog',
        compact( 'kod', 'namn', 'material', 'kategori' ) + [ 'visningsnamn' => $visnings ?: null ],
        [ '%s', '%s', '%s', '%s', '%s' ]
    );

    $entry = $wpdb->get_row( $wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}mbp_portal_catalog WHERE kod = %s", $kod
    ), ARRAY_A );

    return rest_ensure_response( $entry );
}

function mbp_portal_update_catalog_entry( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    global $wpdb;
    $kod = strtoupper( sanitize_text_field( $req['kod'] ) );

    $allowed = [ 'namn', 'material', 'kategori', 'visningsnamn' ];
    $patch   = [];
    $fmts    = [];
    foreach ( $allowed as $f ) {
        if ( $req->get_param( $f ) !== null ) {
            $patch[ $f ] = sanitize_text_field( $req->get_param( $f ) );
            $fmts[]      = '%s';
        }
    }

    if ( empty( $patch ) ) {
        return new WP_Error( 'mbp_bad_request', 'Inget att uppdatera.', [ 'status' => 400 ] );
    }

    $updated = $wpdb->update( $wpdb->prefix . 'mbp_portal_catalog', $patch, [ 'kod' => $kod ], $fmts, [ '%s' ] );

    if ( $updated === false ) {
        return new WP_Error( 'mbp_not_found', 'Analyskoden hittades inte.', [ 'status' => 404 ] );
    }

    return rest_ensure_response( $wpdb->get_row(
        $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mbp_portal_catalog WHERE kod = %s", $kod ),
        ARRAY_A
    ) );
}

function mbp_portal_seed_catalog( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    global $wpdb;

    // Skapa katalogtabell om den saknas
    mbp_portal_create_catalog_table();

    $entries = $req->get_json_params();
    if ( ! is_array( $entries ) || empty( $entries ) ) {
        return new WP_Error( 'mbp_bad_request', 'Skicka en JSON-array med analyser i request-bodyn.', [ 'status' => 400 ] );
    }

    $inserted = 0;
    $skipped  = 0;

    foreach ( $entries as $e ) {
        $kod = strtoupper( sanitize_text_field( $e['kod'] ?? '' ) );
        if ( ! $kod ) continue;

        $exists = $wpdb->get_var( $wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}mbp_portal_catalog WHERE kod = %s", $kod
        ) );

        if ( $exists ) {
            $skipped++;
            continue;
        }

        $wpdb->insert(
            $wpdb->prefix . 'mbp_portal_catalog',
            [
                'kod'         => $kod,
                'namn'        => sanitize_text_field( $e['namn'] ?? '' ),
                'material'    => sanitize_text_field( $e['material'] ?? '' ),
                'kategori'    => sanitize_text_field( $e['kategori'] ?? 'Övrigt' ),
                'visningsnamn'=> null,
            ],
            [ '%s', '%s', '%s', '%s', '%s' ]
        );
        $inserted++;
    }

    return rest_ensure_response( [ 'inserted' => $inserted, 'skipped' => $skipped ] );
}

function mbp_portal_create_catalog_table(): void {
    global $wpdb;
    $charset = $wpdb->get_charset_collate();
    $sql     = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}mbp_portal_catalog (
        id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        kod          VARCHAR(32)     NOT NULL,
        namn         VARCHAR(255)    NOT NULL,
        material     VARCHAR(64)     NOT NULL DEFAULT '',
        kategori     VARCHAR(128)    NOT NULL DEFAULT 'Övrigt',
        visningsnamn VARCHAR(255)    NULL DEFAULT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY kod (kod)
    ) {$charset};";
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql );
}

/* ---------- Provpaket handlers ---------- */

function mbp_portal_get_paket( WP_REST_Request $req ): WP_REST_Response {
    global $wpdb;

    $products = wc_get_products( [
        'limit'   => 100,
        'status'  => 'publish',
        'orderby' => 'title',
        'order'   => 'ASC',
    ] );

    $result = [];
    foreach ( $products as $product ) {
        $koder_raw = $product->get_meta( '_mbp_package_tests' );
        $koder     = [];
        if ( $koder_raw ) {
            $decoded = is_array( $koder_raw ) ? $koder_raw : json_decode( $koder_raw, true );
            if ( is_array( $decoded ) ) $koder = $decoded;
        }

        // Hämta analyser för dessa koder
        $analyser = [];
        if ( ! empty( $koder ) ) {
            $placeholders = implode( ',', array_fill( 0, count( $koder ), '%s' ) );
            $analyser     = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT * FROM {$wpdb->prefix}mbp_portal_catalog WHERE kod IN ({$placeholders})",
                    ...$koder
                ),
                ARRAY_A
            ) ?: [];
        }

        $result[] = [
            'id'       => $product->get_id(),
            'name'     => $product->get_name(),
            'sku'      => $product->get_sku(),
            'status'   => $product->get_status(),
            'price'    => $product->get_price(),
            'koder'    => array_values( $koder ),
            'analyses' => array_values( $analyser ),
        ];
    }

    return rest_ensure_response( $result );
}

function mbp_portal_update_paket( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $product = wc_get_product( (int) $req['id'] );
    if ( ! $product ) {
        return new WP_Error( 'mbp_not_found', 'Produkten hittades inte.', [ 'status' => 404 ] );
    }

    $koder = $req->get_param( 'koder' );
    if ( ! is_array( $koder ) ) {
        return new WP_Error( 'mbp_bad_request', 'koder måste vara en array.', [ 'status' => 400 ] );
    }

    $koder = array_values( array_unique( array_map( 'strtoupper', array_map( 'sanitize_text_field', $koder ) ) ) );
    $product->update_meta_data( '_mbp_package_tests', json_encode( $koder ) );
    $product->save();

    return rest_ensure_response( [ 'id' => $product->get_id(), 'koder' => $koder ] );
}

/* Hook: spara snapshot vid betalning */
add_action( 'woocommerce_payment_complete', 'mbp_portal_save_package_snapshot' );
add_action( 'woocommerce_order_status_processing', 'mbp_portal_save_package_snapshot' );

function mbp_portal_save_package_snapshot( int $order_id ): void {
    $order = wc_get_order( $order_id );
    if ( ! $order ) return;
    if ( $order->get_meta( '_mbp_package_snapshot' ) ) return; // Redan sparad

    global $wpdb;
    $snapshot = [];

    foreach ( $order->get_items() as $item ) {
        $product = $item->get_product();
        if ( ! $product ) continue;

        $koder_raw = $product->get_meta( '_mbp_package_tests' );
        if ( ! $koder_raw ) continue;

        $koder = is_array( $koder_raw ) ? $koder_raw : json_decode( $koder_raw, true );
        if ( ! is_array( $koder ) || empty( $koder ) ) continue;

        $placeholders = implode( ',', array_fill( 0, count( $koder ), '%s' ) );
        $analyser     = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT kod, namn, material, kategori, visningsnamn
                 FROM {$wpdb->prefix}mbp_portal_catalog WHERE kod IN ({$placeholders})",
                ...$koder
            ),
            ARRAY_A
        ) ?: [];

        foreach ( $analyser as $a ) {
            $snapshot[] = array_merge( $a, [
                'product_id'  => $product->get_id(),
                'product_name'=> $product->get_name(),
                'product_sku' => $product->get_sku(),
            ] );
        }
    }

    if ( ! empty( $snapshot ) ) {
        $order->update_meta_data( '_mbp_package_snapshot', json_encode( $snapshot ) );
        $order->save();
    }
}

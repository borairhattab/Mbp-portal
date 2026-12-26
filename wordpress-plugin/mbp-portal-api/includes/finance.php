<?php
/*
 * Ekonomi i översikten (bara ägare, kontrollerat på servern):
 *   GET    /mbp/v1/finance/summary?from=&to=&brand=&end_month=   (brand: all eller kommaseparerade delar, t.ex. niptonline,niptonline_no)   intäkt, inköp, utgifter, resultat, per månad/verksamhet/paket
 *   GET    /mbp/v1/finance/products                              produkter som sålts + inköpspris + uteslutna
 *   PUT    /mbp/v1/finance/cost-price                            nytt inköpspris (gäller från datum)
 *   DELETE /mbp/v1/finance/cost-price/{id}                       tar bort en rad i prishistoriken
 *   PUT    /mbp/v1/finance/product-excluded                      markera/avmarkera produkt som "räknas inte" (t.ex. testprodukt)
 *   GET/POST /mbp/v1/finance/expenses, DELETE /mbp/v1/finance/expenses/{id}
 *   POST   /mbp/v1/finance/orders/{id}/exclude                   markera en order som test (räknas inte)
 *
 * Beräkningarna ligger i finance-calc.php (rena funktioner, testade utan WordPress). Allt i hela öre, exklusive moms.
 * Tabellerna skapas här (som partnernycklarna) och ändrar inga befintliga tabeller eller ordrar.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

require_once __DIR__ . '/finance-calc.php';
require_once __DIR__ . '/ads.php';   // Google Ads-kostnad (fas 3)

define( 'MBP_FIN_DB_VERSION', '1' );
define( 'MBP_FIN_ALL_TIME', '2000-01-01' );

function mbp_fin_prices_table(): string   { global $wpdb; return $wpdb->prefix . 'mbp_cost_prices'; }
function mbp_fin_expenses_table(): string { global $wpdb; return $wpdb->prefix . 'mbp_expenses'; }

add_action( 'init', 'mbp_fin_maybe_create_tables' );
function mbp_fin_maybe_create_tables(): void {
    if ( get_option( 'mbp_fin_db_v' ) === MBP_FIN_DB_VERSION ) return;
    global $wpdb;
    $charset = $wpdb->get_charset_collate();
    $p = mbp_fin_prices_table(); $e = mbp_fin_expenses_table();
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( "CREATE TABLE {$p} (
        id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        product_key VARCHAR(32)     NOT NULL,
        name        VARCHAR(190)    NOT NULL DEFAULT '',
        cost_cents  BIGINT          NOT NULL,
        valid_from  DATE            NOT NULL,
        created_at  DATETIME        NOT NULL,
        created_by  BIGINT UNSIGNED NULL DEFAULT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY key_from (product_key, valid_from)
    ) {$charset};" );
    dbDelta( "CREATE TABLE {$e} (
        id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        exp_date    DATE            NOT NULL,
        category    VARCHAR(60)     NOT NULL DEFAULT '',
        brand       VARCHAR(16)     NOT NULL DEFAULT '',
        cents       BIGINT          NOT NULL,
        note        VARCHAR(255)    NOT NULL DEFAULT '',
        recurring   TINYINT(1)      NOT NULL DEFAULT 0,
        rec_from    DATE            NULL DEFAULT NULL,
        rec_to      DATE            NULL DEFAULT NULL,
        created_at  DATETIME        NOT NULL,
        created_by  BIGINT UNSIGNED NULL DEFAULT NULL,
        deleted_at  DATETIME        NULL DEFAULT NULL,
        PRIMARY KEY  (id),
        KEY exp_date (exp_date)
    ) {$charset};" );
    update_option( 'mbp_fin_db_v', MBP_FIN_DB_VERSION, true );
}

/* ---------- Läsning från databasen ---------- */

function mbp_fin_load_prices(): array {
    global $wpdb;
    $rows = $wpdb->get_results( 'SELECT id, product_key, name, cost_cents, valid_from FROM ' . mbp_fin_prices_table() . ' ORDER BY product_key, valid_from', ARRAY_A ) ?: [];
    return array_map( static fn( $r ) => [ 'id' => (int) $r['id'], 'key' => $r['product_key'], 'name' => $r['name'], 'from' => $r['valid_from'], 'cents' => (int) $r['cost_cents'] ], $rows );
}

function mbp_fin_load_expenses(): array {
    global $wpdb;
    $rows = $wpdb->get_results( 'SELECT id, exp_date, category, brand, cents, note, recurring, rec_from, rec_to FROM ' . mbp_fin_expenses_table() . ' WHERE deleted_at IS NULL ORDER BY exp_date DESC, id DESC', ARRAY_A ) ?: [];
    return array_map( static fn( $r ) => [
        'id' => (int) $r['id'], 'date' => $r['exp_date'], 'category' => $r['category'], 'brand' => $r['brand'], 'cents' => (int) $r['cents'],
        'note' => $r['note'], 'recurring' => (bool) $r['recurring'], 'rfrom' => (string) $r['rec_from'], 'rto' => (string) $r['rec_to'],
    ], $rows );
}

function mbp_fin_excluded_products(): array {
    $v = get_option( 'mbp_fin_excluded_products', [] );
    return is_array( $v ) ? array_values( array_map( 'strval', $v ) ) : [];
}

function mbp_fin_stockholm_day( $dt ): string {
    if ( ! $dt ) return '';
    $c = clone $dt;
    return $c->setTimezone( new DateTimeZone( 'Europe/Stockholm' ) )->format( 'Y-m-d' );
}

/**
 * Plattar ut WooCommerce-ordrar till orderposter (se finance-calc.php). Samma urval som orderlistan: betalda/behandlas/klara/väntar,
 * inte återbetalda (helt), misslyckade eller avbrutna. $from_day/$to_day ('ÅÅÅÅ-MM-DD') begränsar (med en dags marginal för tidszon).
 */
function mbp_fin_collect_orders( string $from_day, string $to_day ): array {
    if ( ! function_exists( 'wc_get_orders' ) ) return [];
    $a = gmdate( 'Y-m-d', strtotime( $from_day . ' -1 day' ) ); $b = gmdate( 'Y-m-d', strtotime( $to_day . ' +1 day' ) );
    $orders = wc_get_orders( [
        'type' => 'shop_order', 'limit' => -1, 'orderby' => 'date', 'order' => 'ASC',
        'status' => [ 'wc-processing', 'wc-completed', 'wc-on-hold' ],
        'date_created' => $a . '...' . $b,
    ] );
    $out = [];
    foreach ( $orders as $o ) {
        if ( ! ( $o instanceof WC_Order ) ) continue;
        $day = mbp_fin_stockholm_day( $o->get_date_created() );
        if ( $day === '' || $day < $from_day || $day > $to_day ) continue;
        $ratio = mbp_market_sek_ratio( $o ); // 1.0 för svenska ordrar, annars Stripes faktiska kurs
        $sek   = $ratio ?? 0.0;
        $items = [];
        foreach ( $o->get_items() as $it ) {
            $items[] = [
                'key'  => mbp_fin_item_key( (int) $it->get_variation_id(), (int) $it->get_product_id() ),
                'name' => (string) $it->get_name(), 'qty' => (int) $it->get_quantity(),
                'line' => (int) round( (float) $it->get_subtotal() * 100 * $sek ),
            ];
        }
        $out[] = [
            'id' => $o->get_id(), 'day' => $day, 'brand' => mbp_portal_order_brand( $o ), 'market' => mbp_portal_order_market( $o ),
            'net' => mbp_fin_net_cents( (float) $o->get_total() * $sek, (float) $o->get_total_tax() * $sek, (float) $o->get_total_refunded() * $sek ),
            'excluded' => $ratio === null || (bool) $o->get_meta( '_mbp_finance_exclude' ),
            'gclid' => (string) $o->get_meta( '_mbp_gclid' ) !== '',   // kom via Google-annons
            'items' => $items,
        ];
    }
    return $out;
}

/* ---------- Indata ---------- */

function mbp_fin_day_param( $v ): ?string {
    $v = is_string( $v ) ? trim( $v ) : '';
    return mbp_fin_valid_day( $v ) ? $v : null;
}

function mbp_fin_kr_to_cents( $v ): ?int {
    if ( is_string( $v ) ) $v = str_replace( [ ' ', "\xc2\xa0" ], '', str_replace( ',', '.', $v ) );
    if ( ! is_numeric( $v ) ) return null;
    $c = (int) round( (float) $v * 100 );
    return ( $c < 0 || $c > 100000000000 ) ? null : $c;
}

/* ---------- Rutter ---------- */

add_action( 'rest_api_init', function () {
    $own = 'mbp_portal_agare_required';
    register_rest_route( 'mbp/v1', '/finance/summary', [ 'methods' => 'GET', 'callback' => 'mbp_fin_route_summary', 'permission_callback' => $own ] );
    register_rest_route( 'mbp/v1', '/finance/products', [ 'methods' => 'GET', 'callback' => 'mbp_fin_route_products', 'permission_callback' => $own ] );
    register_rest_route( 'mbp/v1', '/finance/cost-price', [ 'methods' => 'PUT', 'callback' => 'mbp_fin_route_set_price', 'permission_callback' => $own ] );
    register_rest_route( 'mbp/v1', '/finance/cost-price/(?P<id>\d+)', [ 'methods' => 'DELETE', 'callback' => 'mbp_fin_route_delete_price', 'permission_callback' => $own ] );
    register_rest_route( 'mbp/v1', '/finance/product-excluded', [ 'methods' => 'PUT', 'callback' => 'mbp_fin_route_product_excluded', 'permission_callback' => $own ] );
    register_rest_route( 'mbp/v1', '/finance/expenses', [
        [ 'methods' => 'GET',  'callback' => 'mbp_fin_route_expenses', 'permission_callback' => $own ],
        [ 'methods' => 'POST', 'callback' => 'mbp_fin_route_add_expense', 'permission_callback' => $own ],
    ] );
    register_rest_route( 'mbp/v1', '/finance/expenses/(?P<id>\d+)', [ 'methods' => 'DELETE', 'callback' => 'mbp_fin_route_delete_expense', 'permission_callback' => $own ] );
    register_rest_route( 'mbp/v1', '/finance/orders/(?P<id>\d+)/exclude', [ 'methods' => 'POST', 'callback' => 'mbp_fin_route_order_exclude', 'permission_callback' => $own ] );
} );

function mbp_fin_today(): string { return mbp_fin_stockholm_day( new DateTime( 'now', new DateTimeZone( 'UTC' ) ) ); }

function mbp_fin_route_summary( WP_REST_Request $req ) {
    $today = mbp_fin_today();
    $from  = mbp_fin_day_param( $req->get_param( 'from' ) );
    $to    = mbp_fin_day_param( $req->get_param( 'to' ) );
    if ( $from !== null && $to !== null && $from > $to ) { [ $from, $to ] = [ $to, $from ]; }
    $brand = mbp_fin_parse_selection( $req->get_param( 'brand' ) );   // 'all' eller en lista delar (flerval)
    $end_month = (string) $req->get_param( 'end_month' );
    if ( ! preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $end_month ) ) $end_month = substr( $to ?? $today, 0, 7 );
    if ( $end_month > substr( $today, 0, 7 ) ) $end_month = substr( $today, 0, 7 );
    $months = 12;
    $series_from = mbp_fin_month_start( mbp_fin_shift_month( $end_month, -( $months - 1 ) ) );
    $load_from = min( $from ?? MBP_FIN_ALL_TIME, $series_from );
    $load_to   = max( $to ?? $today, mbp_fin_month_end( $end_month ) );

    $orders = mbp_fin_collect_orders( $load_from, $load_to );
    $res = mbp_fin_summarize( $orders, mbp_fin_load_prices(), mbp_fin_load_expenses(), [
        'from' => $from, 'to' => $to, 'brand' => $brand, 'end_month' => $end_month, 'months' => $months, 'today' => $today,
        'excluded_products' => mbp_fin_excluded_products(),
        'ads' => mbp_ads_load_rows(),
    ] );
    $res['ads']['configured'] = (string) get_option( 'mbp_ads_key_hash', '' ) !== '';
    $last = get_option( 'mbp_ads_last_ingest', null );
    $res['ads']['lastIngestAt'] = is_array( $last ) ? (string) ( $last['at'] ?? '' ) : '';
    $res['range'] = [ 'from' => $from, 'to' => $to, 'brand' => is_array( $brand ) ? implode( ',', $brand ) : $brand, 'endMonth' => $end_month ];
    return rest_ensure_response( $res );
}

/** Alla produkter som förekommer i ordrar (för prislistan), med nuvarande pris, historik och om de är uteslutna. */
function mbp_fin_route_products( WP_REST_Request $req ) {
    $today = mbp_fin_today();
    $orders = mbp_fin_collect_orders( MBP_FIN_ALL_TIME, $today );
    $prices = mbp_fin_load_prices(); $excl = array_flip( mbp_fin_excluded_products() );
    $by = [];
    foreach ( $orders as $o ) foreach ( $o['items'] as $it ) {
        $k = $it['key'];
        if ( ! isset( $by[ $k ] ) ) $by[ $k ] = [ 'key' => $k, 'name' => $it['name'], 'qty' => 0, 'last' => '', 'brands' => [] ];
        $by[ $k ]['qty'] += $it['qty'];
        $by[ $k ]['brands'][ $o['brand'] ] = true;
        if ( $o['day'] >= $by[ $k ]['last'] ) { $by[ $k ]['last'] = $o['day']; $by[ $k ]['name'] = $it['name']; }
    }
    foreach ( $prices as $p ) if ( ! isset( $by[ $p['key'] ] ) ) $by[ $p['key'] ] = [ 'key' => $p['key'], 'name' => $p['name'], 'qty' => 0, 'last' => '', 'brands' => [] ];
    $list = [];
    foreach ( $by as $k => $p ) {
        $hist = array_values( array_filter( $prices, static fn( $x ) => $x['key'] === $k ) );
        usort( $hist, static fn( $a, $b ) => strcmp( $b['from'], $a['from'] ) );
        $cur = mbp_fin_price_at( $prices, $k, $today );
        $list[] = [
            'key' => $k, 'name' => $p['name'], 'qty' => $p['qty'], 'currentCents' => $cur,
            'excluded' => isset( $excl[ $k ] ),
            // Alla ordrar för produkten kommer från verksamheter där inköpspriset varierar: saknat pris är då ingen varning.
            'costVaries' => $p['brands'] && ! array_diff( array_keys( $p['brands'] ), MBP_FIN_COST_FREE_BRANDS ),
            'history' => array_map( static fn( $h ) => [ 'id' => $h['id'], 'from' => $h['from'], 'cents' => $h['cents'] ], $hist ),
        ];
    }
    usort( $list, static fn( $a, $b ) => $b['qty'] <=> $a['qty'] ?: strcmp( $a['name'], $b['name'] ) );
    return rest_ensure_response( [ 'products' => $list ] );
}

function mbp_fin_audit( string $what, array $me ): void {
    if ( function_exists( 'mbp_portal_write_extended_log' ) ) mbp_portal_write_extended_log( $what, 0, $me );
}

/** Sätter ett inköpspris (öre) för en produkt som gäller från ett datum. Samma produkt + samma datum skriver över raden. */
function mbp_fin_set_price( string $key, string $name, int $cents, string $from, ?int $user_id ): bool {
    global $wpdb;
    $t = mbp_fin_prices_table();
    $r = $wpdb->query( $wpdb->prepare(
        "INSERT INTO {$t} (product_key, name, cost_cents, valid_from, created_at, created_by) VALUES (%s, %s, %d, %s, %s, %d)
         ON DUPLICATE KEY UPDATE cost_cents = VALUES(cost_cents), name = VALUES(name), created_by = VALUES(created_by)",
        $key, mb_substr( $name, 0, 190 ), $cents, $from, current_time( 'mysql' ), (int) $user_id
    ) );
    return $r !== false;
}

function mbp_fin_route_set_price( WP_REST_Request $req ) {
    $key = (string) $req->get_param( 'key' );
    if ( ! preg_match( '/^[vp]\d{1,12}$/', $key ) ) return new WP_Error( 'mbp_fin_bad_key', 'Ogiltig produkt.', [ 'status' => 400 ] );
    $cents = mbp_fin_kr_to_cents( $req->get_param( 'priceKr' ) );
    if ( $cents === null ) return new WP_Error( 'mbp_fin_bad_price', 'Ange inköpspriset i kronor (0 eller mer).', [ 'status' => 400 ] );
    $from = mbp_fin_day_param( $req->get_param( 'validFrom' ) ) ?? MBP_FIN_ALL_TIME;
    $me = mbp_portal_get_current_user();
    if ( ! mbp_fin_set_price( $key, (string) $req->get_param( 'name' ), $cents, $from, (int) $me['id'] ) )
        return new WP_Error( 'mbp_fin_db', 'Kunde inte spara priset.', [ 'status' => 500 ] );
    mbp_fin_audit( 'EKONOMI-INKOPSPRIS-' . $key, $me );
    return mbp_fin_route_products( $req );
}

function mbp_fin_route_delete_price( WP_REST_Request $req ) {
    global $wpdb;
    $wpdb->delete( mbp_fin_prices_table(), [ 'id' => (int) $req['id'] ], [ '%d' ] );
    mbp_fin_audit( 'EKONOMI-INKOPSPRIS-RADERAD', mbp_portal_get_current_user() );
    return mbp_fin_route_products( $req );
}

function mbp_fin_route_product_excluded( WP_REST_Request $req ) {
    $key = (string) $req->get_param( 'key' );
    if ( ! preg_match( '/^[vp]\d{1,12}$/', $key ) ) return new WP_Error( 'mbp_fin_bad_key', 'Ogiltig produkt.', [ 'status' => 400 ] );
    $list = array_diff( mbp_fin_excluded_products(), [ $key ] );
    if ( rest_sanitize_boolean( $req->get_param( 'excluded' ) ) ) $list[] = $key;
    update_option( 'mbp_fin_excluded_products', array_values( array_unique( $list ) ), false );
    mbp_fin_audit( 'EKONOMI-PRODUKT-UTESLUTEN-' . $key, mbp_portal_get_current_user() );
    return mbp_fin_route_products( $req );
}

function mbp_fin_route_expenses( WP_REST_Request $req ) {
    return rest_ensure_response( [ 'expenses' => mbp_fin_load_expenses() ] );
}

function mbp_fin_route_add_expense( WP_REST_Request $req ) {
    global $wpdb;
    $cents = mbp_fin_kr_to_cents( $req->get_param( 'amountKr' ) );
    if ( $cents === null || $cents === 0 ) return new WP_Error( 'mbp_fin_bad_amount', 'Ange ett belopp i kronor, större än 0.', [ 'status' => 400 ] );
    $date = mbp_fin_day_param( $req->get_param( 'date' ) );
    if ( $date === null ) return new WP_Error( 'mbp_fin_bad_date', 'Ange ett giltigt datum (ÅÅÅÅ-MM-DD).', [ 'status' => 400 ] );
    $category = mb_substr( trim( (string) $req->get_param( 'category' ) ), 0, 60 );
    if ( $category === '' ) return new WP_Error( 'mbp_fin_bad_category', 'Ange en kategori.', [ 'status' => 400 ] );
    $brand = (string) $req->get_param( 'brand' );
    if ( $brand !== '' && ! in_array( $brand, MBP_FIN_BRANDS, true ) ) return new WP_Error( 'mbp_fin_bad_brand', 'Ogiltig verksamhet.', [ 'status' => 400 ] );
    $note = mb_substr( trim( (string) $req->get_param( 'note' ) ), 0, 255 );
    $rec = rest_sanitize_boolean( $req->get_param( 'recurring' ) );
    $rfrom = $rec ? substr( $date, 0, 7 ) . '-01' : null;
    $rto = null;
    if ( $rec ) {
        $t = mbp_fin_day_param( $req->get_param( 'recurringTo' ) );
        if ( $t !== null ) {
            if ( $t < $rfrom ) return new WP_Error( 'mbp_fin_bad_range', 'Slutdatumet ligger före startdatumet.', [ 'status' => 400 ] );
            $rto = substr( $t, 0, 7 ) . '-01';
        }
    }
    $me = mbp_portal_get_current_user();
    $ok = $wpdb->insert( mbp_fin_expenses_table(), [
        'exp_date' => $date, 'category' => $category, 'brand' => $brand, 'cents' => $cents, 'note' => $note,
        'recurring' => $rec ? 1 : 0, 'rec_from' => $rfrom, 'rec_to' => $rto, 'created_at' => current_time( 'mysql' ), 'created_by' => (int) $me['id'],
    ], [ '%s', '%s', '%s', '%d', '%s', '%d', '%s', '%s', '%s', '%d' ] );
    if ( ! $ok ) return new WP_Error( 'mbp_fin_db', 'Kunde inte spara utgiften.', [ 'status' => 500 ] );
    mbp_fin_audit( 'EKONOMI-UTGIFT-NY', $me );
    return mbp_fin_route_expenses( $req );
}

/** Utgifter tas bort mjukt (deleted_at), så att inget försvinner spårlöst. */
function mbp_fin_route_delete_expense( WP_REST_Request $req ) {
    global $wpdb;
    $wpdb->query( $wpdb->prepare( 'UPDATE ' . mbp_fin_expenses_table() . ' SET deleted_at = %s WHERE id = %d AND deleted_at IS NULL', current_time( 'mysql' ), (int) $req['id'] ) );
    mbp_fin_audit( 'EKONOMI-UTGIFT-BORTTAGEN', mbp_portal_get_current_user() );
    return mbp_fin_route_expenses( $req );
}

function mbp_fin_route_order_exclude( WP_REST_Request $req ) {
    $order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $req['id'] ) : null;
    if ( ! $order || $order instanceof WC_Order_Refund ) return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    $on = rest_sanitize_boolean( $req->get_param( 'exclude' ) );
    if ( $on ) $order->update_meta_data( '_mbp_finance_exclude', '1' ); else $order->delete_meta_data( '_mbp_finance_exclude' );
    $order->save();
    mbp_portal_write_extended_log( $on ? 'EKONOMI-ORDER-UTESLUTEN' : 'EKONOMI-ORDER-MED', $order->get_id(), mbp_portal_get_current_user() );
    return rest_ensure_response( [ 'excluded' => $on ] );
}

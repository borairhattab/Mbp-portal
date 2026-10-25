<?php
/**
 * Paketstatistik i kassan – egen, aggregerad räknare (ingen tredje part).
 * Lagrar bara antal per dygn + timme/paket/händelse. Ingen IP, inget
 * besökar-id, ingen cookie. Köp hämtas (read-only) från minablodprover.se.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const NIPTCO_PKG_SLUGS = [
    'basic'       => 'Basic',
    'standard'    => 'Standard',
    'pro'         => 'Pro',
    'twins-basic' => 'Twins Basic',
    'twins-pro'   => 'Twins Pro',
];

const NIPTCO_PKG_KINDS = [
    'begin_checkout'   => 'Kassa öppnad',
    'select_item'      => 'Bytt till paketet i kassan',
    'add_payment_info' => 'Betalning påbörjad',
];

function niptco_pkgstat_table(): string {
    global $wpdb;
    return $wpdb->prefix . 'niptco_pkg_stats';
}

add_action( 'init', 'niptco_pkgstat_maybe_install' );
function niptco_pkgstat_maybe_install() {
    $v = get_option( 'niptco_pkgstat_db' );
    if ( $v === '2' ) return;
    global $wpdb;
    $table = niptco_pkgstat_table();
    if ( $v === '1' ) {
        // v1 saknade timme: befintliga rader får hr=255 ("okänd timme").
        $wpdb->query( "ALTER TABLE $table ADD COLUMN hr tinyint unsigned NOT NULL DEFAULT 255 AFTER day" );
        $wpdb->query( "ALTER TABLE $table DROP PRIMARY KEY, ADD PRIMARY KEY (day,hr,slug,kind)" );
    } else {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        dbDelta( "CREATE TABLE $table (
            day date NOT NULL,
            hr tinyint unsigned NOT NULL DEFAULT 255,
            slug varchar(20) NOT NULL,
            kind varchar(20) NOT NULL,
            n int unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (day,hr,slug,kind)
        ) $charset;" );
    }
    update_option( 'niptco_pkgstat_db', '2', false );
}

add_action( 'rest_api_init', function () {
    register_rest_route( 'niptco/v1', '/pkg-stat', [
        'methods'             => 'POST',
        'callback'            => 'niptco_pkgstat_record',
        'permission_callback' => '__return_true',
    ] );
} );

function niptco_pkgstat_record( WP_REST_Request $req ) {
    $ok = new WP_REST_Response( [ 'ok' => true ], 200 );

    $ua = (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' );
    if ( $ua === '' || preg_match( '/bot|crawl|spider|headless|curl|wget|python|monitor|preview|lighthouse/i', $ua ) ) return $ok;

    $site_host = wp_parse_url( home_url(), PHP_URL_HOST );
    foreach ( [ 'HTTP_ORIGIN', 'HTTP_REFERER' ] as $h ) {
        if ( ! empty( $_SERVER[ $h ] ) && wp_parse_url( $_SERVER[ $h ], PHP_URL_HOST ) !== $site_host ) return $ok;
    }

    $p    = $req->get_json_params();
    $slug = is_array( $p ) ? (string) ( $p['slug'] ?? '' ) : '';
    $kind = is_array( $p ) ? (string) ( $p['kind'] ?? '' ) : '';
    if ( ! isset( NIPTCO_PKG_SLUGS[ $slug ] ) || ! isset( NIPTCO_PKG_KINDS[ $kind ] ) ) return $ok;

    global $wpdb;
    $table = niptco_pkgstat_table();
    $wpdb->query( $wpdb->prepare(
        "INSERT INTO $table (day, hr, slug, kind, n) VALUES (%s, %d, %s, %s, 1) ON DUPLICATE KEY UPDATE n = n + 1",
        wp_date( 'Y-m-d' ), (int) wp_date( 'G' ), $slug, $kind
    ) );
    return $ok;
}

function niptco_pkgstat_rows( int $days ): array {
    global $wpdb;
    $table = niptco_pkgstat_table();
    $from  = wp_date( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
    return (array) $wpdb->get_results( $wpdb->prepare(
        "SELECT day, hr, slug, kind, n FROM $table WHERE day >= %s ORDER BY day DESC, hr DESC, slug, kind", $from
    ), ARRAY_A );
}

/** Betalda niptonline-ordrar (tid + paket, inga personuppgifter) från minablodprover.se. null = ej tillgängligt. */
function niptco_pkgstat_sales( int $days ): ?array {
    if ( ! defined( 'NIPTCO_STATS_KEY' ) || NIPTCO_STATS_KEY === '' ) return null;
    $ck = 'niptco_pkgsales_' . $days;
    $c  = get_transient( $ck );
    if ( is_array( $c ) ) return $c;
    $r = wp_remote_get( niptco_backend_base() . '/wp-json/mbp/v1/niptonline/pkg-sales?days=' . $days, [
        'timeout' => 10,
        'headers' => [ 'X-Niptco-Key' => NIPTCO_STATS_KEY ],
    ] );
    if ( is_wp_error( $r ) || wp_remote_retrieve_response_code( $r ) !== 200 ) return null;
    $j = json_decode( wp_remote_retrieve_body( $r ), true );
    if ( ! is_array( $j ) || ! isset( $j['orders'] ) || ! is_array( $j['orders'] ) ) return null;
    set_transient( $ck, $j['orders'], 5 * MINUTE_IN_SECONDS );
    return $j['orders'];
}

/** Slår ihop räknarrader (timme) och köp (exakt minut) till en lista, nyast först. */
function niptco_pkgstat_events( int $days ): array {
    $out = [];
    foreach ( niptco_pkgstat_rows( $days ) as $r ) {
        $hr  = (int) $r['hr'];
        $out[] = [
            'sort'   => $r['day'] . ' ' . ( $hr === 255 ? '00:00' : sprintf( '%02d:00', $hr ) ),
            'day'    => $r['day'],
            'time'   => $hr === 255 ? 'okänd timme' : sprintf( '%02d:00–%02d:59', $hr, $hr ),
            'paket'  => NIPTCO_PKG_SLUGS[ $r['slug'] ] ?? $r['slug'],
            'event'  => NIPTCO_PKG_KINDS[ $r['kind'] ] ?? $r['kind'],
            'n'      => (int) $r['n'],
        ];
    }
    $sales = niptco_pkgstat_sales( $days );
    foreach ( (array) $sales as $o ) {
        $t = (string) ( $o['t'] ?? '' );
        if ( ! preg_match( '/^(\d{4}-\d{2}-\d{2}) (\d{2}:\d{2})$/', $t, $m ) ) continue;
        $out[] = [
            'sort'  => $t,
            'day'   => $m[1],
            'time'  => $m[2],
            'paket' => NIPTCO_PKG_SLUGS[ $o['slug'] ?? '' ] ?? (string) ( $o['slug'] ?? '' ),
            'event' => 'Köp (betalt)',
            'n'     => 1,
        ];
    }
    usort( $out, fn( $a, $b ) => strcmp( $b['sort'], $a['sort'] ) );
    return [ $out, $sales !== null ];
}

add_action( 'wp_dashboard_setup', function () {
    if ( ! current_user_can( 'manage_options' ) ) return;
    wp_add_dashboard_widget( 'niptco_pkgstat', 'Paketval i kassan', 'niptco_pkgstat_widget' );
} );

function niptco_pkgstat_widget() {
    [ $events, $sales_ok ] = niptco_pkgstat_events( 30 );
    $week = wp_date( 'Y-m-d', time() - 6 * DAY_IN_SECONDS );
    $kinds = NIPTCO_PKG_KINDS + [ 'purchase' => 'Köp (betalt)' ];
    $labels = array_flip( $kinds );
    $t7 = $t30 = [];
    foreach ( $events as $e ) {
        $k = $labels[ $e['event'] ] ?? null;
        $s = array_search( $e['paket'], NIPTCO_PKG_SLUGS, true );
        if ( $k === null || $s === false ) continue;
        $t30[ $s ][ $k ] = ( $t30[ $s ][ $k ] ?? 0 ) + $e['n'];
        if ( $e['day'] >= $week ) $t7[ $s ][ $k ] = ( $t7[ $s ][ $k ] ?? 0 ) + $e['n'];
    }
    echo '<table class="widefat striped"><thead><tr><th>Paket</th>';
    foreach ( $kinds as $label ) echo '<th>' . esc_html( $label ) . '<br><small>7 d / 30 d</small></th>';
    echo '</tr></thead><tbody>';
    foreach ( NIPTCO_PKG_SLUGS as $slug => $name ) {
        echo '<tr><td><strong>' . esc_html( $name ) . '</strong></td>';
        foreach ( array_keys( $kinds ) as $k ) {
            if ( $k === 'purchase' && ! $sales_ok ) { echo '<td>–</td>'; continue; }
            printf( '<td>%d / %d</td>', $t7[ $slug ][ $k ] ?? 0, $t30[ $slug ][ $k ] ?? 0 );
        }
        echo '</tr>';
    }
    echo '</tbody></table>';
    if ( ! $sales_ok ) echo '<p class="description"><strong>Köp kunde inte hämtas</strong> från minablodprover.se just nu.</p>';

    $shown = array_slice( array_filter( $events, fn( $e ) => $e['day'] >= wp_date( 'Y-m-d', time() - 2 * DAY_IN_SECONDS ) ), 0, 300 );
    echo '<h4 style="margin:16px 0 6px;">Händelser, senaste 3 dagarna</h4>';
    echo '<div style="max-height:340px;overflow:auto;"><table class="widefat striped"><thead><tr><th>Datum</th><th>Klockslag</th><th>Paket</th><th>Händelse</th><th>Antal</th></tr></thead><tbody>';
    foreach ( $shown as $e ) {
        printf( '<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%d</td></tr>',
            esc_html( $e['day'] ), esc_html( $e['time'] ), esc_html( $e['paket'] ), esc_html( $e['event'] ), $e['n'] );
    }
    if ( ! $shown ) echo '<tr><td colspan="5">Inga händelser ännu.</td></tr>';
    echo '</tbody></table></div>';
    echo '<p class="description">Kassahändelser räknas per timme (antal sidvisningar/klick, inte unika besökare). Köp visas med exakt minut. Ingen IP, cookie eller besökar-id sparas, och inga personuppgifter om köparna visas.</p>';
    $url = wp_nonce_url( admin_url( 'admin-post.php?action=niptco_pkg_csv' ), 'niptco_pkg_csv' );
    echo '<p><a class="button" href="' . esc_url( $url ) . '">Ladda ner CSV (365 dagar)</a></p>';
}

add_action( 'admin_post_niptco_pkg_csv', function () {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Åtkomst nekad.' );
    check_admin_referer( 'niptco_pkg_csv' );
    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename="paketval-' . wp_date( 'Y-m-d' ) . '.csv"' );
    $out = fopen( 'php://output', 'w' );
    fwrite( $out, "\xEF\xBB\xBF" );
    fputcsv( $out, [ 'datum', 'klockslag', 'paket', 'handelse', 'antal' ], ';' );
    [ $events ] = niptco_pkgstat_events( 365 );
    foreach ( $events as $e ) {
        fputcsv( $out, [ $e['day'], $e['time'], $e['paket'], $e['event'], $e['n'] ], ';' );
    }
    fclose( $out );
    exit;
} );

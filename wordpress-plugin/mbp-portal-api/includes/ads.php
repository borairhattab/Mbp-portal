<?php
/*
 * Google Ads-kostnad i ekonomin.
 *   POST   /mbp/v1/ads/ingest           Google Ads-skriptet (körs varje natt i annonskontot) skickar kostnad per dag och kampanj.
 *                                       Autentiseras med en hemlig nyckel i rubriken X-MBP-Ads-Key (INTE ägarinloggning).
 *   GET    /mbp/v1/ads/settings         (ägare) status, senaste synk, kampanjer och vilken verksamhet de hör till
 *   POST   /mbp/v1/ads/key              (ägare) skapar en ny nyckel (visas en gång, tidigare nyckel slutar gälla)
 *   DELETE /mbp/v1/ads/key              (ägare) stänger av inläsningen
 *   PUT    /mbp/v1/ads/campaign-brand   (ägare) kopplar en kampanj till en verksamhet (campaignId '*' = standard för nya kampanjer)
 *
 * Bara ett hashvärde av nyckeln sparas (option mbp_ads_key_hash). Tabellen wp_mbp_ads_spend skapas här (som övriga ekonomitabeller)
 * och rör inga befintliga tabeller eller ordrar. Rader skrivs över per (dag, kampanj): skriptet kan skicka om de senaste dagarna.
 * Belopp lagras i hela öre i kontots valuta, som måste vara SEK.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

define( 'MBP_ADS_DB_VERSION', '1' );
define( 'MBP_ADS_MAX_FAILS', 10 );        // felaktiga nycklar per IP och 15 min innan 429 (samma regel som partner-API:t)
define( 'MBP_ADS_MAX_ROWS', 3000 );       // rader per anrop

function mbp_ads_table(): string { global $wpdb; return $wpdb->prefix . 'mbp_ads_spend'; }

add_action( 'init', 'mbp_ads_maybe_create_table' );
function mbp_ads_maybe_create_table(): void {
    if ( get_option( 'mbp_ads_db_v' ) === MBP_ADS_DB_VERSION ) return;
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $t = mbp_ads_table();
    dbDelta( "CREATE TABLE {$t} (
        id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        day           DATE            NOT NULL,
        campaign_id   VARCHAR(32)     NOT NULL,
        campaign_name VARCHAR(190)    NOT NULL DEFAULT '',
        cost_cents    BIGINT          NOT NULL DEFAULT 0,
        clicks        INT UNSIGNED    NOT NULL DEFAULT 0,
        impressions   INT UNSIGNED    NOT NULL DEFAULT 0,
        conversions   DECIMAL(12,2)   NOT NULL DEFAULT 0,
        updated_at    DATETIME        NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY day_campaign (day, campaign_id)
    ) " . $wpdb->get_charset_collate() . ";" );
    update_option( 'mbp_ads_db_v', MBP_ADS_DB_VERSION, true );
}

/* ---------- Verksamhet per kampanj ---------- */

function mbp_ads_brand_map(): array {
    $v = get_option( 'mbp_ads_brands', [] );
    return is_array( $v ) ? $v : [];
}

/** Verksamhet för en kampanj: egen koppling, annars standard ('*'), annars niptonline. */
function mbp_ads_brand_for( string $campaign_id, array $map ): string {
    foreach ( [ $campaign_id, '*' ] as $k ) {
        if ( isset( $map[ $k ] ) && in_array( $map[ $k ], MBP_FIN_BRANDS, true ) ) return $map[ $k ];
    }
    return 'niptonline';
}

/** Alla annonsrader, med verksamhet påsatt (format för mbp_fin_summarize). */
function mbp_ads_load_rows(): array {
    global $wpdb;
    $map = mbp_ads_brand_map();
    $rows = $wpdb->get_results( 'SELECT day, campaign_id, campaign_name, cost_cents, clicks, impressions, conversions FROM ' . mbp_ads_table(), ARRAY_A ) ?: [];
    return array_map( static fn( $r ) => [
        'day' => $r['day'], 'campaignId' => $r['campaign_id'], 'campaign' => $r['campaign_name'], 'brand' => mbp_ads_brand_for( $r['campaign_id'], $map ),
        'cents' => (int) $r['cost_cents'], 'clicks' => (int) $r['clicks'], 'impressions' => (int) $r['impressions'], 'conversions' => (float) $r['conversions'],
    ], $rows );
}

/* ---------- Nyckel ---------- */

function mbp_ads_hash_key( string $key ): string { return hash( 'sha256', $key ); }

function mbp_ads_generate_key(): string { return 'mbpads_' . bin2hex( random_bytes( 20 ) ); }

function mbp_ads_extract_key( WP_REST_Request $req ): string {
    $k = trim( (string) $req->get_header( 'x_mbp_ads_key' ) );
    return preg_match( '/^mbpads_[0-9a-f]{40}$/', $k ) ? $k : '';
}

/** permission_callback för /ads/ingest. Felaktiga nycklar räknas per IP (10 på 15 min ger 429), som för /partner/. */
function mbp_ads_authenticate( WP_REST_Request $req ) {
    $ip = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
    $fail_key = 'mbp_ads_fail_' . md5( $ip );
    if ( (int) get_transient( $fail_key ) >= MBP_ADS_MAX_FAILS )
        return new WP_Error( 'rate_limited', 'För många felaktiga försök. Vänta en stund.', [ 'status' => 429 ] );
    $stored = (string) get_option( 'mbp_ads_key_hash', '' );
    $key = mbp_ads_extract_key( $req );
    if ( $stored === '' || $key === '' || ! hash_equals( $stored, mbp_ads_hash_key( $key ) ) ) {
        set_transient( $fail_key, (int) get_transient( $fail_key ) + 1, 15 * MINUTE_IN_SECONDS );
        return new WP_Error( 'invalid_api_key', 'Ogiltig eller avstängd nyckel.', [ 'status' => 401 ] );
    }
    return true;
}

/* ---------- Rutter ---------- */

add_action( 'rest_api_init', function () {
    $own = 'mbp_portal_agare_required';
    register_rest_route( 'mbp/v1', '/ads/ingest', [ 'methods' => 'POST', 'callback' => 'mbp_ads_route_ingest', 'permission_callback' => 'mbp_ads_authenticate' ] );
    register_rest_route( 'mbp/v1', '/ads/settings', [ 'methods' => 'GET', 'callback' => 'mbp_ads_route_settings', 'permission_callback' => $own ] );
    register_rest_route( 'mbp/v1', '/ads/key', [
        [ 'methods' => 'POST',   'callback' => 'mbp_ads_route_new_key',    'permission_callback' => $own ],
        [ 'methods' => 'DELETE', 'callback' => 'mbp_ads_route_revoke_key', 'permission_callback' => $own ],
    ] );
    register_rest_route( 'mbp/v1', '/ads/campaign-brand', [ 'methods' => 'PUT', 'callback' => 'mbp_ads_route_campaign_brand', 'permission_callback' => $own ] );
} );

function mbp_ads_route_ingest( WP_REST_Request $req ) {
    global $wpdb;
    $currency = strtoupper( trim( (string) $req->get_param( 'currency' ) ) );
    if ( $currency !== 'SEK' )
        return new WP_Error( 'mbp_ads_currency', 'Annonskontot måste använda SEK (fick "' . $currency . '"). Inget sparades.', [ 'status' => 400 ] );
    $rows_in = $req->get_param( 'rows' );
    if ( ! is_array( $rows_in ) ) return new WP_Error( 'mbp_ads_rows', 'Saknar rader.', [ 'status' => 400 ] );
    if ( count( $rows_in ) > MBP_ADS_MAX_ROWS ) return new WP_Error( 'mbp_ads_rows', 'För många rader i ett anrop (högst ' . MBP_ADS_MAX_ROWS . ').', [ 'status' => 413 ] );
    [ $rows, $bad ] = mbp_ads_normalize_rows( $rows_in, mbp_fin_today() );
    $t = mbp_ads_table(); $now = current_time( 'mysql' ); $saved = 0;
    foreach ( $rows as $r ) {
        $ok = $wpdb->query( $wpdb->prepare(
            "INSERT INTO {$t} (day, campaign_id, campaign_name, cost_cents, clicks, impressions, conversions, updated_at) VALUES (%s, %s, %s, %d, %d, %d, %f, %s)
             ON DUPLICATE KEY UPDATE campaign_name = VALUES(campaign_name), cost_cents = VALUES(cost_cents), clicks = VALUES(clicks),
                                     impressions = VALUES(impressions), conversions = VALUES(conversions), updated_at = VALUES(updated_at)",
            $r['day'], $r['campaignId'], $r['campaign'], $r['cents'], $r['clicks'], $r['impressions'], $r['conversions'], $now
        ) );
        if ( $ok !== false ) $saved++;
    }
    update_option( 'mbp_ads_last_ingest', [ 'at' => $now, 'rows' => $saved, 'rejected' => $bad ], false );
    return rest_ensure_response( [ 'saved' => $saved, 'rejected' => $bad ] );
}

function mbp_ads_settings_payload(): array {
    global $wpdb;
    $map = mbp_ads_brand_map();
    $rows = $wpdb->get_results(
        'SELECT campaign_id, SUBSTRING_INDEX(GROUP_CONCAT(campaign_name ORDER BY day DESC SEPARATOR "\n"), "\n", 1) AS name, SUM(cost_cents) AS cost, MIN(day) AS first_day, MAX(day) AS last_day
         FROM ' . mbp_ads_table() . ' GROUP BY campaign_id ORDER BY cost DESC', ARRAY_A ) ?: [];
    $last = get_option( 'mbp_ads_last_ingest', null );
    return [
        'configured'   => (string) get_option( 'mbp_ads_key_hash', '' ) !== '',
        'lastIngest'   => is_array( $last ) ? $last : null,
        'defaultBrand' => mbp_ads_brand_for( '*', $map ),
        'campaigns'    => array_map( static fn( $r ) => [
            'id' => $r['campaign_id'], 'name' => (string) $r['name'], 'costCents' => (int) $r['cost'], 'firstDay' => $r['first_day'], 'lastDay' => $r['last_day'],
            'brand' => isset( $map[ $r['campaign_id'] ] ) ? (string) $map[ $r['campaign_id'] ] : '',
        ], $rows ),
        'ingestUrl'    => rest_url( 'mbp/v1/ads/ingest' ),
    ];
}

function mbp_ads_route_settings( WP_REST_Request $req ) { return rest_ensure_response( mbp_ads_settings_payload() ); }

function mbp_ads_route_new_key( WP_REST_Request $req ) {
    $key = mbp_ads_generate_key();
    update_option( 'mbp_ads_key_hash', mbp_ads_hash_key( $key ), false );
    mbp_fin_audit( 'EKONOMI-ADS-NYCKEL-NY', mbp_portal_get_current_user() );
    return rest_ensure_response( array_merge( mbp_ads_settings_payload(), [ 'key' => $key ] ) );
}

function mbp_ads_route_revoke_key( WP_REST_Request $req ) {
    delete_option( 'mbp_ads_key_hash' );
    mbp_fin_audit( 'EKONOMI-ADS-NYCKEL-AVSTAND', mbp_portal_get_current_user() );
    return rest_ensure_response( mbp_ads_settings_payload() );
}

function mbp_ads_route_campaign_brand( WP_REST_Request $req ) {
    $cid = (string) $req->get_param( 'campaignId' );
    $brand = (string) $req->get_param( 'brand' );
    if ( $cid !== '*' && ! preg_match( '/^[0-9A-Za-z_-]{1,32}$/', $cid ) ) return new WP_Error( 'mbp_ads_bad_campaign', 'Ogiltig kampanj.', [ 'status' => 400 ] );
    if ( $brand !== '' && ! in_array( $brand, MBP_FIN_BRANDS, true ) ) return new WP_Error( 'mbp_fin_bad_brand', 'Ogiltig verksamhet.', [ 'status' => 400 ] );
    if ( $cid === '*' && $brand === '' ) return new WP_Error( 'mbp_fin_bad_brand', 'Välj en verksamhet som standard.', [ 'status' => 400 ] );
    $map = mbp_ads_brand_map();
    if ( $brand === '' ) unset( $map[ $cid ] ); else $map[ $cid ] = $brand;
    update_option( 'mbp_ads_brands', $map, false );
    mbp_fin_audit( 'EKONOMI-ADS-KOPPLING-' . $cid, mbp_portal_get_current_user() );
    return rest_ensure_response( mbp_ads_settings_payload() );
}

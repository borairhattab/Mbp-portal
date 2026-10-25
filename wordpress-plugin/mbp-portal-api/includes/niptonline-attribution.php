<?php
/*
 * Annonsattribution på niptonline-ordrar: första och sista annonsklicket.
 * Plan, fältlista, rättslig grund och gallring: docs/annonsattribution-plan.md.
 *
 * Webbläsaren (site.js/checkout.js) skickar attr_first/attr_last bara om besökaren
 * godkänt marknadsföring. Servern litar ändå inte på något: allt går genom en
 * vitlista med teckenregler och längdgränser innan det sparas som ordermeta
 * (_mbp_attr_first / _mbp_attr_last, JSON). Sparar aldrig besökarens sökfras,
 * IP, enhets-id eller full URL.
 *
 * Sanitizer-funktionerna nedan använder medvetet inga WordPress-funktioner, så att de
 * kan testas fristående (tests/attribution/test_sanitize.php).
 */

if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! defined( 'MBP_ATTR_RETENTION_MONTHS' ) )  define( 'MBP_ATTR_RETENTION_MONTHS', 24 ); // attribution på ordern
if ( ! defined( 'MBP_GCLID_RETENTION_DAYS' ) )   define( 'MBP_GCLID_RETENTION_DAYS', 90 );  // gclid på ordern (Googles fönster)

/* ---------------- sanitering (rena funktioner) ---------------- */

/** Fritext ur en UTM-parameter: bara bokstäver/siffror/mellanslag och ett fåtal tecken, max $max. */
function mbp_portal_attr_clean_text( $v, int $max = 100 ): string {
    if ( ! is_scalar( $v ) ) return '';
    $s = strip_tags( (string) $v );
    $s = preg_replace( '/[^\p{L}\p{N}\p{M} _\-.+:,|()\/%=@#{}\[\]*]/u', '', $s ) ?? '';
    $s = trim( preg_replace( '/\s+/u', ' ', $s ) ?? '' );
    return mb_substr( $s, 0, $max );
}

/** Klick-id (gclid/gbraid/wbraid): bara A-Za-z0-9_-, 1–150 tecken. Ogiltigt kortas inte, det släpps. */
function mbp_portal_attr_clean_click_id( $v ): string {
    if ( ! is_scalar( $v ) ) return '';
    $s = (string) $v;
    return preg_match( '/^[A-Za-z0-9_\-]{1,150}$/', $s ) ? $s : '';
}

/** Landningssida: bara sökväg. Query och hash klipps bort, måste börja med "/". */
function mbp_portal_attr_clean_path( $v ): string {
    if ( ! is_scalar( $v ) ) return '';
    $parts = preg_split( '/[?#]/', (string) $v, 2 );
    $s     = $parts[0] ?? '';
    if ( $s === '' || $s[0] !== '/' ) return '';
    return preg_match( '#^[A-Za-z0-9/_\-.~%]{1,150}$#', $s ) ? $s : '';
}

/** Referrer: bara domän. */
function mbp_portal_attr_clean_domain( $v ): string {
    if ( ! is_scalar( $v ) ) return '';
    $s = strtolower( (string) $v );
    return preg_match( '/^[a-z0-9]([a-z0-9.\-]{0,98}[a-z0-9])?$/', $s ) ? $s : '';
}

/** Klickets tidpunkt (ms sedan epoch från webbläsaren) -> ISO 8601 UTC. Orimligt värde ersätts med serverns tid. */
function mbp_portal_attr_clean_ts( $v, int $now ): string {
    if ( is_numeric( $v ) ) {
        $sec = (int) floor( (float) $v / 1000 );
        if ( $sec >= $now - 100 * 86400 && $sec <= $now + 600 ) return gmdate( 'c', $sec );
    }
    return gmdate( 'c', $now );
}

/**
 * Sanerar en touch. Returnerar null om det inte är en giltig annonslandning
 * (måste ha gclid/gbraid/wbraid eller utm_medium=cpc) eller om resultatet är för stort (> 4 kB;
 * skyddsnät: varje enskilt fält är redan begränsat, så giltiga värden ryms alltid).
 * Okända nycklar tas bort (vitlista).
 */
function mbp_portal_attr_sanitize_touch( $raw, ?int $now = null ): ?array {
    $now = $now ?? time();
    if ( ! is_array( $raw ) ) return null;

    $out = [];
    foreach ( [ 'gclid', 'gbraid', 'wbraid' ] as $k ) {
        if ( isset( $raw[ $k ] ) ) {
            $v = mbp_portal_attr_clean_click_id( $raw[ $k ] );
            if ( $v !== '' ) $out[ $k ] = $v;
        }
    }
    foreach ( [ 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_adgroup', 'utm_creative' ] as $k ) {
        if ( isset( $raw[ $k ] ) ) {
            $v = mbp_portal_attr_clean_text( $raw[ $k ], 100 );
            if ( $v !== '' ) $out[ $k ] = $v;
        }
    }

    $is_ad = isset( $out['gclid'] ) || isset( $out['gbraid'] ) || isset( $out['wbraid'] )
          || strtolower( $out['utm_medium'] ?? '' ) === 'cpc';
    if ( ! $is_ad ) return null;

    if ( isset( $raw['landing_path'] ) ) {
        $v = mbp_portal_attr_clean_path( $raw['landing_path'] );
        if ( $v !== '' ) $out['landing_path'] = $v;
    }
    if ( isset( $raw['referrer_domain'] ) ) {
        $v = mbp_portal_attr_clean_domain( $raw['referrer_domain'] );
        if ( $v !== '' ) $out['referrer_domain'] = $v;
    }
    $out['ts'] = mbp_portal_attr_clean_ts( $raw['ts'] ?? null, $now );

    $json = json_encode( $out, JSON_UNESCAPED_UNICODE );
    if ( $json === false || strlen( $json ) > 4096 ) return null;
    return $out;
}

/* ---------------- lagring på ordern (create-payment) ---------------- */

/** Sparar first/last från kassans anrop som ordermeta. Gör inget om fälten saknas eller är ogiltiga. */
function mbp_portal_attr_save_from_request( WC_Order $order, array $p ): void {
    // Attributionen är ett tillägg: ett fel här får aldrig stoppa en betalning.
    try {
        foreach ( [ 'first' => 'attr_first', 'last' => 'attr_last' ] as $which => $param ) {
            $t = mbp_portal_attr_sanitize_touch( $p[ $param ] ?? null );
            if ( $t ) {
                $order->update_meta_data( '_mbp_attr_' . $which, wp_json_encode( $t, JSON_UNESCAPED_UNICODE ) );
            }
        }
    } catch ( \Throwable $e ) {
        error_log( 'mbp-attr: kunde inte spara attribution (' . get_class( $e ) . ')' );
    }
}

/* ---------------- läsning för portalen ---------------- */

/** Läser en sparad touch ur ordermeta. $order behöver bara ha get_meta(). */
function mbp_portal_attr_read( $order, string $which ): ?array {
    $raw = (string) $order->get_meta( '_mbp_attr_' . $which );
    if ( $raw === '' ) return null;
    $d = json_decode( $raw, true );
    return is_array( $d ) ? $d : null;
}

/** Touch till portalen: klick-id:t självt lämnar aldrig servern, bara vilken typ det var. */
function mbp_portal_attr_public_touch( ?array $t ): ?array {
    if ( ! $t ) return null;
    $click = null;
    foreach ( [ 'gclid', 'gbraid', 'wbraid' ] as $k ) {
        if ( ! empty( $t[ $k ] ) ) { $click = $k; unset( $t[ $k ] ); }
    }
    $t['clickId'] = $click;
    return $t;
}

/** Är den som frågar ägare (rollen "agare")? Cachas per anrop (orderlistan formaterar många ordrar). */
function mbp_portal_attr_viewer_is_owner(): bool {
    static $cache = null;
    if ( $cache === null ) {
        try {
            $u     = function_exists( 'mbp_portal_get_current_user' ) ? mbp_portal_get_current_user() : null;
            $cache = is_array( $u ) && ( $u['role'] ?? '' ) === 'agare';
        } catch ( \Throwable $e ) {
            $cache = false;
        }
    }
    return $cache;
}

/**
 * Fält till portalens order-JSON. Bara ägaren får se attributionen; övriga får null.
 * adCampaign/adTerm till orderlistan: sista klicket, med första som reserv.
 */
function mbp_portal_attr_portal_fields( $order, bool $is_owner ): array {
    $none = [ 'attribution' => null, 'adCampaign' => null, 'adTerm' => null ];
    if ( ! $is_owner ) return $none;
    try {
        $first = mbp_portal_attr_read( $order, 'first' );
        $last  = mbp_portal_attr_read( $order, 'last' );
        if ( ! $first && ! $last ) return $none;
        $pick = $last ?: $first;
        return [
            'attribution' => [
                'first' => mbp_portal_attr_public_touch( $first ),
                'last'  => mbp_portal_attr_public_touch( $last ),
            ],
            'adCampaign'  => $pick['utm_campaign'] ?? null,
            'adTerm'      => $pick['utm_term'] ?? null,
        ];
    } catch ( \Throwable $e ) {
        return $none; // ordervisningen får aldrig haverera på grund av attributionen
    }
}

/** "Annons"-märkningen: gclid på ordern (som förut), eller flagga efter gallrat gclid, eller sparad attribution (iOS utan gclid). */
function mbp_portal_attr_from_ads( $order ): bool {
    return (string) $order->get_meta( '_mbp_gclid' ) !== ''
        || (string) $order->get_meta( '_mbp_from_ads' ) === '1'
        || (string) $order->get_meta( '_mbp_attr_first' ) !== ''
        || (string) $order->get_meta( '_mbp_attr_last' ) !== '';
}

/* ---------------- radering och gallring ---------------- */

// WooCommerces dataraderingsverktyg sparar ordern INNAN den här kroken körs, så vi sparar själva.
add_action( 'woocommerce_privacy_remove_order_personal_data', function ( $order ) {
    if ( ! ( $order instanceof WC_Order ) ) return;
    foreach ( [ '_mbp_attr_first', '_mbp_attr_last', '_mbp_gclid', '_mbp_from_ads' ] as $k ) {
        $order->delete_meta_data( $k );
    }
    $order->save();
} );

/**
 * Daglig gallring:
 *  - _mbp_attr_first/_last på ordrar äldre än MBP_ATTR_RETENTION_MONTHS tas bort.
 *  - _mbp_gclid på ordrar äldre än MBP_GCLID_RETENTION_DAYS tas bort; flaggan _mbp_from_ads
 *    sätts först så att "Annons"-märkningen i portalen finns kvar.
 * Returnerar antal gallrade ordrar (inga personuppgifter i loggen).
 */
function mbp_portal_attr_gallring( int $limit = 200 ): array {
    $done = [ 'attr' => 0, 'gclid' => 0 ];
    if ( ! function_exists( 'wc_get_orders' ) ) return $done;

    $attr_cut = strtotime( '-' . MBP_ATTR_RETENTION_MONTHS . ' months' );
    $ids = wc_get_orders( [
        'type'         => 'shop_order',
        'limit'        => $limit,
        'return'       => 'ids',
        'date_created' => '<' . $attr_cut,
        'meta_query'   => [
            'relation' => 'OR',
            [ 'key' => '_mbp_attr_first', 'compare' => 'EXISTS' ],
            [ 'key' => '_mbp_attr_last',  'compare' => 'EXISTS' ],
        ],
    ] );
    foreach ( (array) $ids as $id ) {
        $o = wc_get_order( $id );
        if ( ! $o ) continue;
        $o->delete_meta_data( '_mbp_attr_first' );
        $o->delete_meta_data( '_mbp_attr_last' );
        $o->update_meta_data( '_mbp_from_ads', '1' );
        $o->save();
        $done['attr']++;
    }

    $gclid_cut = time() - MBP_GCLID_RETENTION_DAYS * DAY_IN_SECONDS;
    $ids = wc_get_orders( [
        'type'         => 'shop_order',
        'limit'        => $limit,
        'return'       => 'ids',
        'date_created' => '<' . $gclid_cut,
        'meta_key'     => '_mbp_gclid',
        'meta_compare' => 'EXISTS',
    ] );
    foreach ( (array) $ids as $id ) {
        $o = wc_get_order( $id );
        if ( ! $o ) continue;
        $o->update_meta_data( '_mbp_from_ads', '1' );
        $o->delete_meta_data( '_mbp_gclid' );
        $o->save();
        $done['gclid']++;
    }

    if ( ( $done['attr'] || $done['gclid'] ) && function_exists( 'wc_get_logger' ) ) {
        wc_get_logger()->info(
            sprintf( 'attribution-gallring: %d ordrar (attribution), %d ordrar (gclid)', $done['attr'], $done['gclid'] ),
            [ 'source' => 'mbp-attr' ]
        );
    }
    return $done;
}

add_action( 'mbp_attr_gallring_daily', 'mbp_portal_attr_gallring' );
add_action( 'init', function () {
    if ( ! wp_next_scheduled( 'mbp_attr_gallring_daily' ) ) {
        wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'mbp_attr_gallring_daily' );
    }
} );

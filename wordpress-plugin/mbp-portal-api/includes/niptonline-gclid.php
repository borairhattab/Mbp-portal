<?php
/*
 * Google Ads-klick-id (gclid) på niptonline-ordrar.
 *
 * Kassan skickar gclid bara om besökaren godkänt marknadsföringscookies. Det sparas på ordern
 * (_mbp_gclid) i högst MBP_GCLID_RETENTION_DAYS dagar och används för att märka ordern "Annons"
 * i portalen och för annonsintäkten i Ekonomi. Klick-id:t visas aldrig i portalen och skickas
 * inte vidare till någon.
 *
 * Efter gallringen finns bara flaggan _mbp_from_ads kvar, så "Annons"-märkningen består.
 *
 * (Den tidigare annonsattributionen med första och sista annonsklicket, _mbp_attr_first/_last,
 * togs bort 2026-12-30: den hade aldrig varit påslagen och ingen order hade några sådana data.)
 */

if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! defined( 'MBP_GCLID_RETENTION_DAYS' ) ) define( 'MBP_GCLID_RETENTION_DAYS', 90 ); // gclid på ordern (Googles fönster)

/** "Annons"-märkningen: gclid på ordern, eller flagga efter gallrat gclid. */
function mbp_portal_gclid_from_ads( $order ): bool {
    return (string) $order->get_meta( '_mbp_gclid' ) !== ''
        || (string) $order->get_meta( '_mbp_from_ads' ) === '1';
}

/* ---------------- radering och gallring ---------------- */

// WooCommerces dataraderingsverktyg sparar ordern INNAN den här kroken körs, så vi sparar själva.
// De två första nycklarna är den borttagna attributionens; de rensas även här utifall något skulle finnas.
add_action( 'woocommerce_privacy_remove_order_personal_data', function ( $order ) {
    if ( ! ( $order instanceof WC_Order ) ) return;
    foreach ( [ '_mbp_attr_first', '_mbp_attr_last', '_mbp_gclid', '_mbp_from_ads' ] as $k ) {
        $order->delete_meta_data( $k );
    }
    $order->save();
} );

/**
 * Daglig gallring: _mbp_gclid på ordrar äldre än MBP_GCLID_RETENTION_DAYS tas bort.
 * Flaggan _mbp_from_ads sätts först så att "Annons"-märkningen i portalen finns kvar.
 * Returnerar antal gallrade ordrar (inga personuppgifter i loggen).
 */
function mbp_portal_gclid_gallring( int $limit = 200 ): array {
    $done = [ 'gclid' => 0 ];
    if ( ! function_exists( 'wc_get_orders' ) ) return $done;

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

    if ( $done['gclid'] && function_exists( 'wc_get_logger' ) ) {
        wc_get_logger()->info(
            sprintf( 'gclid-gallring: %d ordrar', $done['gclid'] ),
            [ 'source' => 'mbp-attr' ]
        );
    }
    return $done;
}

// Samma cron-händelse som förut (redan schemalagd på servern), så ingen ny schemaläggning behövs.
add_action( 'mbp_attr_gallring_daily', 'mbp_portal_gclid_gallring' );
add_action( 'init', function () {
    if ( ! wp_next_scheduled( 'mbp_attr_gallring_daily' ) ) {
        wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'mbp_attr_gallring_daily' );
    }
} );

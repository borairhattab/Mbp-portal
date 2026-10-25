<?php
/**
 * Plugin Name: MBP – Google Ads offline-konverteringar (niptonline)
 * Description: Bygger en CSV för manuell uppladdning i Google Ads (Mål > Uppladdningar).
 *
 * INTEGRITET – det här är hela datamängden som lämnar systemet, och bara när ägaren själv laddar upp filen:
 *   - gclid (annonsklicket – sparas bara om besökaren godkänt marknadsföring)
 *   - tidpunkt för köpet (UTC)
 *   - ett FASTSTÄLLT värde (1 SEK) – aldrig ordervärdet, eftersom priset avslöjar paketet (t.ex. tvillingar)
 *   - ett neutralt konverteringsnamn
 * Inga namn, e-post, ordernummer, paket eller andra personuppgifter. Inget skickas automatiskt.
 *
 * Endast ägare. Varje nedladdning loggas i åtkomstloggen (ADS-EXPORT).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! defined( 'MBP_ADS_CONVERSION_NAME' ) ) define( 'MBP_ADS_CONVERSION_NAME', 'Kop import' );
if ( ! defined( 'MBP_ADS_CONVERSION_VALUE' ) ) define( 'MBP_ADS_CONVERSION_VALUE', '1' );

add_action( 'rest_api_init', function () {
	register_rest_route( 'mbp/v1', '/ads/conversions', [
		[ 'methods' => 'GET',  'callback' => 'mbp_ads_conv_preview', 'permission_callback' => 'mbp_portal_agare_required' ],
		[ 'methods' => 'POST', 'callback' => 'mbp_ads_conv_export',  'permission_callback' => 'mbp_portal_agare_required' ],
	] );
} );

/** Ordrar som ska med: niptonline, har gclid, ej tidigare exporterade, betalda och inte återbetalda/avbrutna, högst 90 dagar gamla. */
function mbp_ads_conv_pending_orders(): array {
	$orders = wc_get_orders( [
		'type'         => 'shop_order',
		'limit'        => -1,
		'status'       => [ 'wc-processing', 'wc-completed' ],
		'meta_key'     => '_mbp_gclid',
		'meta_compare' => 'EXISTS',
		'date_created' => '>' . ( time() - 90 * DAY_IN_SECONDS ),
	] );
	$out = [];
	foreach ( $orders as $o ) {
		if ( $o->get_meta( '_mbp_brand' ) !== 'niptonline' ) continue;
		if ( (string) $o->get_meta( '_mbp_gclid' ) === '' ) continue;
		if ( (string) $o->get_meta( '_mbp_gclid_exported_at' ) !== '' ) continue;
		if ( ! $o->is_paid() ) continue;
		$out[] = $o;
	}
	return $out;
}

function mbp_ads_conv_preview(): WP_REST_Response {
	return rest_ensure_response( [
		'pending'        => count( mbp_ads_conv_pending_orders() ),
		'conversionName' => MBP_ADS_CONVERSION_NAME,
		'value'          => MBP_ADS_CONVERSION_VALUE,
	] );
}

function mbp_ads_conv_export(): WP_REST_Response|WP_Error {
	$orders = mbp_ads_conv_pending_orders();
	$lines  = [ 'Google Click ID,Conversion Name,Conversion Time,Conversion Value,Conversion Currency' ];
	$now    = current_time( 'mysql', true );

	foreach ( $orders as $o ) {
		$paid = $o->get_date_paid() ?: $o->get_date_created();
		$ts   = $paid ? $paid->getTimestamp() : time();
		$gcl  = preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $o->get_meta( '_mbp_gclid' ) );
		if ( $gcl === '' ) continue;
		$lines[] = implode( ',', [ $gcl, MBP_ADS_CONVERSION_NAME, gmdate( 'Y-m-d H:i:s', $ts ) . '+0000', MBP_ADS_CONVERSION_VALUE, 'SEK' ] );
		$o->update_meta_data( '_mbp_gclid_exported_at', $now );
		$o->save();
	}

	$count = count( $lines ) - 1;
	if ( $count > 0 && function_exists( 'mbp_portal_get_current_user' ) && function_exists( 'mbp_portal_write_extended_log' ) ) {
		$op = mbp_portal_get_current_user();
		if ( $op ) mbp_portal_write_extended_log( 'ADS-EXPORT', 0, $op );
	}

	return rest_ensure_response( [
		'count'    => $count,
		'filename' => 'ads-konverteringar-' . gmdate( 'Y-m-d' ) . '.csv',
		'csv'      => implode( "\n", $lines ) . "\n",
	] );
}

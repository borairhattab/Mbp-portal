<?php
/**
 * Tacksidan: WooCommerces egen bekräftelsesida (så att betaltilläggens efterkontroll körs), med samma text
 * som tidigare och knappen till Giddir.
 */

defined( 'ABSPATH' ) || exit;

const MBP_SITE_GIDDIR_URL = 'https://minablodprover.giddir.com/';

/*
 * Spårningstillägget (GTM Server Side) skickar annars namn, e-post, telefon, adress och testnamn till Google
 * från bekräftelsesidan. Den sidan har aldrig nåtts tidigare, och det ska inte börja av att kassan byggs om.
 * Slås på först tillsammans med en lösning för samtycke. Av samma skäl kör mallen thankyou.php inte de
 * allmänna krokarna woocommerce_before_thankyou och woocommerce_thankyou.
 */
add_filter( 'gtm_server_side_is_order_confirmation_page', '__return_false' );

add_filter( 'document_title_parts', function ( $parts ) {
	if ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) {
		$parts['title'] = 'Tack för din beställning';
	}
	return $parts;
} );

/** Köphändelsen i dataLayer, samma innehåll som tidigare: ordernummer, belopp och valuta. */
function mbp_site_purchase_event( WC_Order $order ): void {
	$event = [
		'event'     => 'purchase',
		'ecommerce' => [
			'transaction_id' => (string) $order->get_id(),
			'value'          => (float) $order->get_total(),
			'currency'       => $order->get_currency(),
		],
	];
	echo '<script>window.dataLayer=window.dataLayer||[];window.dataLayer.push(' . wp_json_encode( $event ) . ');</script>';
}

/** Innehållet på tacksidan. $order är null när någon öppnar /tack/ utan giltig orderlänk. */
function mbp_site_thankyou_content( ?WC_Order $order ): void {
	include MBP_SITE_DIR . '/templates/thankyou-content.php';
}

/* Gamla länkar till /tack/?order_id=…&key=… ska fortsätta fungera. Ingen köphändelse därifrån. */
add_shortcode( 'mbp_thankyou_giddir', function () {
	$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$key      = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$order    = ( $order_id && $key ) ? wc_get_order( $order_id ) : null;
	if ( ! $order instanceof WC_Order || ! $order->key_is_valid( $key ) ) $order = null;

	ob_start();
	mbp_site_thankyou_content( $order );
	return ob_get_clean();
} );

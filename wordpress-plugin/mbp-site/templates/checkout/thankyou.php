<?php
/**
 * Bekräftelsesidan. Betalda ordrar får vår tacksida; allt annat (misslyckad eller väntande betalning) får
 * WooCommerces egen, som visar status och låter kunden försöka igen. Ersätter woocommerce/checkout/thankyou.php.
 *
 * @var WC_Order|false $order
 * @version 8.1.0
 */

defined( 'ABSPATH' ) || exit;

if ( ! $order || ! $order->is_paid() ) {
	include WC()->plugin_path() . '/templates/checkout/thankyou.php';
	return;
}

mbp_site_progress( 2 );
mbp_site_purchase_event( $order );
mbp_site_thankyou_content( $order );

// Betalsättets egen efterbehandling.
do_action( 'woocommerce_thankyou_' . $order->get_payment_method(), $order->get_id() );

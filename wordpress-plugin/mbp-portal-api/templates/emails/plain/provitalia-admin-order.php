<?php
/**
 * Textversion av adminmejlet för Provitalia-ordrar. Bara ordernummer, paket och
 * länk till portalen – inga patientuppgifter. Se ../provitalia-admin-order.php.
 *
 * Variabler från WooCommerce: $order, $email_heading, $email.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

$mbp_pv_names = [];
foreach ( $order->get_items() as $mbp_pv_item ) {
	$mbp_pv_names[] = $mbp_pv_item->get_name();
}

echo '= ' . esc_html( wp_strip_all_tags( $email_heading ) ) . " =\n\n";
echo 'Provitalia-order #' . esc_html( $order->get_order_number() ) . ( $mbp_pv_names ? ' - ' . esc_html( implode( ', ', $mbp_pv_names ) ) : '' ) . "\n\n";
echo 'Öppna ordern i portalen: ' . esc_url_raw( home_url( '/portal/?order=' . $order->get_id() ) ) . "\n";

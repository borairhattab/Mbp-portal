<?php
/**
 * Adminmejl för Provitalia-ordrar (ny, avbruten, misslyckad): bara ordernummer,
 * paket och länk till portalen. Inga patientuppgifter (namn, e-post, telefon,
 * adress) och inga belopp i mejlet. Ersätter WooCommerce standardmall via
 * filtret wc_get_template (includes/provitalia.php).
 *
 * Variabler från WooCommerce: $order, $email_heading, $email.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

$mbp_pv_names = [];
foreach ( $order->get_items() as $mbp_pv_item ) {
	$mbp_pv_names[] = $mbp_pv_item->get_name();
}
$mbp_pv_url = home_url( '/portal/?order=' . $order->get_id() );

do_action( 'woocommerce_email_header', $email_heading, $email );
?>

<p>Provitalia-order #<?php echo esc_html( $order->get_order_number() ); ?><?php echo $mbp_pv_names ? ' · ' . esc_html( implode( ', ', $mbp_pv_names ) ) : ''; ?></p>
<p><a href="<?php echo esc_url( $mbp_pv_url ); ?>">Öppna ordern i portalen</a></p>

<?php
do_action( 'woocommerce_email_footer', $email );

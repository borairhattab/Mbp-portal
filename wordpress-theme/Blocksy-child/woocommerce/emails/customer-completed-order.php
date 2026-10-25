<?php
/**
 * Customer completed order email
 *
 * @package WooCommerce\Templates\Emails
 * @version 9.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Output the email header
 */
do_action( 'woocommerce_email_header', $email_heading, $email );

/* translators: %s: Customer first name */
printf(
	'<p>Hej %s,</p>',
	esc_html( $order->get_billing_first_name() ? $order->get_billing_first_name() : __( 'där', 'woocommerce' ) )
);

// NIPT-beställningar skickar ett provtagningskit hem till kunden istället för
// att hänvisa till en provtagningsenhet, så första raden i mejlet skrivs om.
$mbp_is_nipt_order = false;
foreach ( $order->get_items() as $mbp_order_item ) {
	if ( stripos( $mbp_order_item->get_name(), 'NIPT' ) !== false ) {
		$mbp_is_nipt_order = true;
		break;
	}
}

// niptonline.se-ordrar länkar till sin egen kartsida (samma Provio-karta).
$mbp_map_base = function_exists( 'mbp_portal_get_patient_portal_base_url' )
	? mbp_portal_get_patient_portal_base_url( $order )
	: 'https://minablodprover.se';
$mbp_map_url = untrailingslashit( $mbp_map_base ) . '/har-finns-vi/';
?>

<?php if ( $mbp_is_nipt_order ) : ?>
<p>
	<strong>Remissen är skickad och ditt NIPT prov-kit är på väg till dig</strong> med allt du behöver för att kunna ta provet.
</p>
<?php else : ?>
<p>
	<strong>Din remiss är nu skickad.</strong> Du kan gå till provtagning när det passar dig på en av våra provtagningsenheter.
</p>
<?php endif; ?>

<p>
	<a href="<?php echo esc_url( $mbp_map_url ); ?>" target="_blank" rel="noopener noreferrer">
		Klicka här
	</a>
	för att se var ditt närmsta provtagningsställe finns och vilka öppettider som gäller.
	<?php if ( $mbp_is_nipt_order ) : ?>
	När provsvaren har kommit får du en mejlnotifikation från Life Genomics med länk till resultatet. Här loggar du in med ditt personnummer, 10 siffror.
	<?php else : ?>
	När provsvaren har kommit får du en mejlnotifikation.
	<?php endif; ?>
</p>

<?php if ( $mbp_is_nipt_order ) : ?>
<p>
	<strong>Obs! Ta med giltig legitimation</strong> när du går till provtagning.
</p>
<?php else : ?>
<p>
	<strong>Obs! Ta med giltig legitimation</strong> när du går till provtagning. Kontrollera även om du behöver vara fastande inför provtagningen, denna information hittar du på sidan för ditt beställda blodprovspaket.
</p>
<?php endif; ?>

<?php
/**
 * Krok för NIPT-processlänken (se mbp-portal-api/includes/rest/nipt-process.php).
 * Ligger medvetet här, precis före ordersammanfattningen, istället för att
 * hänga på en WooCommerce-standardkrok längre ner i mejlet.
 */
do_action( 'mbp_nipt_before_order_summary', $order, $sent_to_admin, $plain_text, $email );
?>

<p>
	Här är en sammanfattning av din beställning:
</p>

<?php
/**
 * Order details
 */
do_action( 'woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email );

do_action( 'woocommerce_email_order_meta', $order, $sent_to_admin, $plain_text, $email );

do_action( 'woocommerce_email_customer_details', $order, $sent_to_admin, $plain_text, $email );

/**
 * Additional content (set in WooCommerce email settings)
 */
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

/**
 * Output the email footer
 */
do_action( 'woocommerce_email_footer', $email );

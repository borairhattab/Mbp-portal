<?php
/**
 * Customer processing order email
 *
 * @package WooCommerce\Templates\Emails
 * @version 10.4.0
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

// niptonline.se-ordrar har en helt egen process (provkit hem → processlänk i
// eget mejl → klinik ur kartan). Ingen Giddir/BankID/"Mina sidor" här.
$mbp_is_niptonline = ( $order->get_meta( '_mbp_brand' ) === 'niptonline' );
$mbp_map_base      = function_exists( 'mbp_portal_get_patient_portal_base_url' )
	? mbp_portal_get_patient_portal_base_url( $order )
	: 'https://minablodprover.se';
$mbp_map_url = untrailingslashit( $mbp_map_base ) . '/har-finns-vi/';
?>

<?php if ( $mbp_is_niptonline ) : ?>

<p style="margin: 0 0 16px 0; color:#555;">
	Du får det här mejlet för att du har gjort en beställning på <strong>niptonline.se</strong>.
</p>

<p>
	Vi har tagit emot din beställning och förbereder ditt provkit. Så snart det har
	skickats hem till dig får du ett nytt mejl med en länk där du följer hela
	undersökningen steg för steg.
</p>

<p>
	På
	<a href="<?php echo esc_url( $mbp_map_url ); ?>" target="_blank" rel="noopener noreferrer">vår kartsida</a>
	ser du våra anslutna kliniker. Många tar emot drop-in, men vissa kräver tidsbokning –
	kontrollera vad som gäller innan du åker.
</p>

<?php else : ?>

<p style="margin: 0 0 16px 0; color:#555;">
	Du får detta mejl eftersom du har gjort en beställning på <strong>Minablodprover.se</strong>.
</p>

<p>
	Vi har tagit emot din beställning och den behandlas för tillfället.
	Så fort läkaren har utfärdat din remiss kommer du att få en bekräftelse.
	<a href="<?php echo esc_url( $mbp_map_url ); ?>" target="_blank" rel="noopener noreferrer">
		Klicka här
	</a>
	för att se var ditt närmsta provtagningsställe finns.
</p>
<p style="margin: 20px 0 10px 0; font-weight: 600; color:#1D8A98;">
	Viktigt – aktivera Mina sidor
</p>

<p style="margin: 0 0 16px 0; color:#555;">
	För att få <strong>notiser när dina provsvar är klara</strong> behöver du logga in med BankID
	och verifiera din e-postadress i Mina sidor om du inte har gjort det tidigare.
</p>

<p style="margin: 0 0 24px 0;">
	<a href="https://minablodprover.giddir.com/"
	   style="display:inline-block;padding:10px 18px;border-radius:9999px;background:#1D8A98;color:#ffffff;text-decoration:none;font-weight:600;">
		Logga in i Mina sidor
	</a>
</p>

<?php endif; ?>

<p>
	Här är en påminnelse om vad du beställt:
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
 * This is where text like:
 * "Tack för din beställning! Kontakta oss på {store_email} ..."
 * should live.
 */
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

/**
 * Output the email footer
 */
do_action( 'woocommerce_email_footer', $email );

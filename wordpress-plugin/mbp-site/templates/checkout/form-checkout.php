<?php
/**
 * Kassan: uppgifter och betalning till vänster, beställningen till höger. Ersätter woocommerce/checkout/form-checkout.php
 * och behåller WooCommerces krokar, klasser och id:n, som betaltilläggen och kassaskriptet bygger på.
 *
 * Sammanfattningen och rabattkoden ligger utanför formuläret: rabattkoden har ett eget formulär.
 *
 * @var WC_Checkout $checkout
 * @version 9.4.0
 */

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_before_checkout_form', $checkout );

if ( ! $checkout->is_registration_enabled() && $checkout->is_registration_required() && ! is_user_logged_in() ) {
	echo esc_html( apply_filters( 'woocommerce_checkout_must_be_logged_in_message', __( 'You must be logged in to checkout.', 'woocommerce' ) ) );
	return;
}
?>
<div class="mbp-errors" id="mbp-errors" role="alert" tabindex="-1" hidden></div>

<div class="mbp-co">
	<form name="checkout" method="post" class="checkout woocommerce-checkout mbp-co__form" action="<?php echo esc_url( wc_get_checkout_url() ); ?>" enctype="multipart/form-data" aria-label="<?php echo esc_attr__( 'Checkout', 'woocommerce' ); ?>" novalidate>

		<?php if ( $checkout->get_checkout_fields() ) : ?>
			<?php do_action( 'woocommerce_checkout_before_customer_details' ); ?>
			<div id="customer_details">
				<div class="mbp-panel"><?php do_action( 'woocommerce_checkout_billing' ); ?></div>
				<div class="mbp-panel"><?php do_action( 'woocommerce_checkout_shipping' ); ?></div>
			</div>
			<?php do_action( 'woocommerce_checkout_after_customer_details' ); ?>
		<?php endif; ?>

		<div class="mbp-panel">
			<h3>Betalning</h3>
			<?php woocommerce_checkout_payment(); ?>
		</div>
	</form>

	<aside class="mbp-co__summary">
		<button type="button" class="mbp-co__toggle" aria-expanded="false" aria-controls="mbp-co-details">
			<span><?php esc_html_e( 'Your order', 'woocommerce' ); ?></span>
			<?php echo mbp_site_summary_total(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</button>
		<div class="mbp-co__details" id="mbp-co-details">
			<?php do_action( 'woocommerce_checkout_before_order_review_heading' ); ?>
			<h3 id="order_review_heading"><?php esc_html_e( 'Your order', 'woocommerce' ); ?></h3>
			<?php do_action( 'woocommerce_checkout_before_order_review' ); ?>
			<div id="order_review" class="woocommerce-checkout-review-order">
				<?php do_action( 'woocommerce_checkout_order_review' ); ?>
			</div>
			<?php do_action( 'woocommerce_checkout_after_order_review' ); ?>
			<?php woocommerce_checkout_coupon_form(); ?>
		</div>
	</aside>
</div>

<?php do_action( 'woocommerce_after_checkout_form', $checkout ); ?>

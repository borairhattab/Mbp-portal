<?php
/**
 * Utseende och uppbyggnad av varukorg, kassa och tacksida.
 *
 * Sidorna får en egen avskalad sidmall (logga, innehåll, sidfot) och egen CSS. Temats stilmallar laddas inte
 * där, så inga !important behövs. Själva kassan är WooCommerces klassiska kassa, så betaltilläggen fungerar
 * som förut.
 */

defined( 'ABSPATH' ) || exit;

function mbp_site_is_checkout_view(): bool {
	if ( ! function_exists( 'is_cart' ) ) return false;
	return is_cart() || is_checkout() || is_page( 'tack' );
}

/* ---------- Sidmall och WooCommerce-mallar ---------- */

add_filter( 'template_include', function ( $template ) {
	return mbp_site_is_checkout_view() ? MBP_SITE_DIR . '/templates/page.php' : $template;
}, 100 );

add_filter( 'wc_get_template', function ( $template, $name ) {
	$own = [ 'checkout/form-checkout.php', 'checkout/form-coupon.php', 'checkout/thankyou.php' ];
	return in_array( $name, $own, true ) ? MBP_SITE_DIR . '/templates/' . $name : $template;
}, 100, 2 );

/* ---------- Stilmallar och skript ---------- */

add_action( 'wp_enqueue_scripts', function () {
	if ( ! mbp_site_is_checkout_view() ) return;

	// Temats, sidbyggarens och WooCommerces utseende byts mot checkout.css.
	$styles = wp_styles();
	foreach ( $styles->queue as $handle ) {
		if ( preg_match( '/^(ct-|blocksy|elementor|eael|woocommerce-(layout|general|smallscreen|blocktheme)|global-styles|classic-theme)/', $handle ) ) {
			wp_dequeue_style( $handle );
		}
	}

	wp_enqueue_style( 'mbp-checkout', MBP_SITE_URL . 'assets/checkout.css', [], mbp_site_asset_version( 'assets/checkout.css' ) );
	wp_enqueue_script( 'mbp-checkout', MBP_SITE_URL . 'assets/checkout.js', [ 'jquery' ], mbp_site_asset_version( 'assets/checkout.js' ), true );
}, 1000 );

function mbp_site_asset_version( string $file ): string {
	$time = @filemtime( MBP_SITE_DIR . '/' . $file );
	return $time ? (string) $time : MBP_SITE_VERSION;
}

/* Övriga sidor: de regler ur de gamla kassasnuttarna som också gällde produkt- och butikssidor. */
add_action( 'wp_head', function () {
	if ( mbp_site_is_checkout_view() ) return;
	printf( '<link rel="stylesheet" href="%s">' . "\n", esc_url( add_query_arg( 'ver', mbp_site_asset_version( 'assets/legacy.css' ), MBP_SITE_URL . 'assets/legacy.css' ) ) );
}, 999 );

/* ---------- Kassans delar ---------- */

add_action( 'wp', function () {
	// Betalningen ligger i vänsterspalten och ordersammanfattningen för sig (se form-checkout.php).
	remove_action( 'woocommerce_checkout_order_review', 'woocommerce_checkout_payment', 20 );
} );

add_action( 'init', function () {
	// Rabattkoden visas under beställningen i stället för överst på sidan.
	remove_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_coupon_form', 10 );
	// Integritetstexten i kassan är medvetet dold.
	remove_action( 'woocommerce_checkout_terms_and_conditions', 'wc_checkout_privacy_policy_text', 20 );
	// Villkoren visas i en hopfällbar ruta i stället för WooCommerces dolda div.
	remove_action( 'woocommerce_checkout_terms_and_conditions', 'wc_terms_and_conditions_page_content', 30 );
	add_action( 'woocommerce_checkout_terms_and_conditions', 'mbp_site_terms_box', 30 );
} );

function mbp_site_terms_box(): void {
	$page = get_post( wc_terms_and_conditions_page_id() );
	if ( ! $page || $page->post_status !== 'publish' || ! $page->post_content ) return;
	echo '<details class="mbp-terms" id="mbp-terms"><summary>Allmänna villkor</summary>';
	echo '<div class="mbp-terms__text" tabindex="0">' . wp_kses_post( wc_format_content( $page->post_content ) ) . '</div>';
	echo '</details>';
}

add_action( 'woocommerce_after_checkout_validation', function ( $data, $errors ) {
	if ( $errors->get_error_message( 'terms' ) ) {
		$errors->remove( 'terms' );
		$errors->add( 'terms', 'Du måste godkänna villkoren för att lägga beställningen.', [ 'id' => 'terms' ] );
	}
}, 10, 2 );

/** Totalsumman på knappen som fäller ut sammanfattningen i mobilen. */
function mbp_site_summary_total(): string {
	return '<span class="mbp-co__total">' . ( WC()->cart ? wp_kses_post( WC()->cart->get_total() ) : '' ) . '</span>';
}

add_filter( 'woocommerce_update_order_review_fragments', function ( $fragments ) {
	$fragments['.mbp-co__total'] = mbp_site_summary_total();
	return $fragments;
} );

/** Stegraden Varukorg – Kassa – Klart. $now: 0, 1 eller 2. */
function mbp_site_progress( int $now ): void {
	echo '<ol class="mbp-progress" aria-label="Steg i beställningen">';
	foreach ( [ 'Varukorg', 'Kassa', 'Klart' ] as $i => $label ) {
		$state = $i === $now ? ' aria-current="step"' : ( $i < $now ? ' class="is-done"' : '' );
		$text  = '<span>' . ( $i + 1 ) . '</span>' . esc_html( $label );
		if ( $i === 0 && $now === 1 ) $text = '<a href="' . esc_url( wc_get_cart_url() ) . '">' . $text . '</a>';
		echo '<li' . $state . '>' . $text . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
	echo '</ol>';
}

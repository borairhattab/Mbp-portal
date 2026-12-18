<?php
/**
 * Blocksy Child functions
 */

/**
 * Ladda parent- och child-styles korrekt
 */
add_action( 'wp_enqueue_scripts', function () {
	$parent = wp_get_theme( 'blocksy' );

	// Parent style
	wp_enqueue_style(
		'blocksy-parent-style',
		get_template_directory_uri() . '/style.css',
		[],
		$parent->get( 'Version' )
	);

	// Child style
	wp_enqueue_style(
		'blocksy-child-style',
		get_stylesheet_uri(),
		[ 'blocksy-parent-style' ],
		wp_get_theme()->get( 'Version' )
	);
}, 20 );

/**
 * Anpassad footer i WooCommerce e-post
 */
add_filter( 'woocommerce_email_footer_text', function( $text ) {
	$logo_url = 'https://minablodprover.se/wp-content/uploads/2026/01/LogoMB.png';

	return '
		<p style="text-align:center;margin:0 0 8px 0;">
			<img src="' . esc_url( $logo_url ) . '" alt="Mina blodprover" width="110" style="width:110px;max-width:110px;height:auto;display:block;margin:0 auto;" />
		</p>
		<p style="text-align:center;font-size:12px;color:#888;margin:0;">
			© ' . esc_html( gmdate( 'Y' ) ) . ' Mina blodprover
		</p>
	';
} );

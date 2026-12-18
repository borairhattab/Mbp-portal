<?php
/**
 * Avskalad sidmall för varukorg, kassa och tacksida: ingen meny som lockar bort mitt i ett köp.
 */

defined( 'ABSPATH' ) || exit;

$is_thanks = is_order_received_page() || is_page( 'tack' );
$logo_id   = (int) get_theme_mod( 'custom_logo' );
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<link rel="preload" href="<?php echo esc_url( MBP_SITE_URL . 'assets/fonts/inter-latin.woff2' ); ?>" as="font" type="font/woff2" crossorigin>
	<link rel="preload" href="<?php echo esc_url( MBP_SITE_URL . 'assets/fonts/manrope-latin.woff2' ); ?>" as="font" type="font/woff2" crossorigin>
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'mbp-page' . ( $is_thanks ? ' mbp-page--thanks' : '' ) ); ?>>
<?php wp_body_open(); ?>
<a class="mbp-skip" href="#mbp-main">Hoppa till innehållet</a>

<header class="mbp-header">
	<div class="mbp-wrap">
		<a class="mbp-header__logo" href="<?php echo esc_url( home_url( '/' ) ); ?>">
			<?php
			if ( $logo_id ) {
				echo wp_get_attachment_image( $logo_id, 'medium', false, [ 'alt' => 'Mina Blodprover – till startsidan', 'loading' => 'eager' ] );
			} else {
				echo 'Mina Blodprover';
			}
			?>
		</a>
		<?php if ( ! $is_thanks ) : ?>
			<a class="mbp-header__back" href="<?php echo esc_url( home_url( '/' ) ); ?>">← Till butiken</a>
		<?php endif; ?>
	</div>
</header>

<main id="mbp-main" class="mbp-wrap mbp-main">
	<?php
	if ( is_cart() ) mbp_site_progress( 0 );
	elseif ( is_checkout() && ! is_order_received_page() ) mbp_site_progress( 1 );

	while ( have_posts() ) {
		the_post();
		// Tacksidan har sin egen rubrik i innehållet.
		if ( ! $is_thanks ) echo '<h1>' . esc_html( get_the_title() ) . '</h1>';
		the_content();
	}
	?>
</main>

<footer class="mbp-footer">
	<div class="mbp-wrap">
		<p>Mina Blodprover är en del av Galenius Health AB som är registrerad vårdgivare hos Inspektionen för Vård och Omsorg, IVO.</p>
		<p class="mbp-footer__links">
			<a href="<?php echo esc_url( home_url( '/kopvillkor/' ) ); ?>" target="_blank" rel="noopener">Allmänna villkor</a>
			<a href="<?php echo esc_url( home_url( '/integritetspolicy/' ) ); ?>" target="_blank" rel="noopener">Integritetspolicy</a>
			<a href="<?php echo esc_url( home_url( '/cookie-policy-eu/' ) ); ?>" target="_blank" rel="noopener">Cookiepolicy</a>
		</p>
	</div>
</footer>
<?php wp_footer(); ?>
</body>
</html>

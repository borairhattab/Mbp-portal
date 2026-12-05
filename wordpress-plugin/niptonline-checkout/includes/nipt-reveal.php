<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/*
 * Patientens "stora ögonblick" (gender reveal) – fristående sida på niptonline.se.
 *
 *   Sida:      /avslojande/?token=<länk-token>      (WordPress-sida med shortcoden [mbp_nipt_reveal]; personalens länk eller anhörigas delade länk)
 *   Förhandsvisning (personal, ingen server): /avslojande/?demo=girl  eller  ?demo=boy
 *
 * Sidan innehåller ingen patientdata och inget kön. Allt hämtas via proxyn (rest-nipt-proxy.php) mot
 * minablodprover.se när patienten trycker "Visa". Token ligger i URL:en, så Referrer-Policy: no-referrer
 * hindrar att den läcker vidare, och sidan indexeras/cachas aldrig.
 */

add_shortcode( 'mbp_nipt_reveal', function () { return ''; } );

add_action( 'template_redirect', function () {
	global $post;
	if ( ! $post || ! has_shortcode( $post->post_content, 'mbp_nipt_reveal' ) ) return;

	nocache_headers();
	header( 'Referrer-Policy: no-referrer' );
	header( 'X-Robots-Tag: noindex, nofollow' );

	$logo = home_url( '/wp-content/themes/niptonline/assets/images/niptonline-logo.png' );
	$api  = home_url( '/wp-json/niptco/v1/nipt' );
	?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex, nofollow">
	<meta name="referrer" content="no-referrer">
	<title>Ditt stora ögonblick – niptonline.se</title>
	<link href="<?php echo esc_url( content_url( 'themes/niptonline/assets/fonts/fonts.css' ) ); ?>" rel="stylesheet">
	<link href="<?php echo esc_url( NIPTCO_URL . 'assets/reveal.css?v=' . NIPTCO_VER ); ?>" rel="stylesheet">
</head>
<body style="margin:0">
	<div id="rv-root" data-api="<?php echo esc_attr( $api ); ?>" data-logo="<?php echo esc_attr( $logo ); ?>">
		<noscript><p style="font-family:sans-serif;padding:24px;text-align:center">Sidan kräver JavaScript. Aktivera det i webbläsaren och ladda om sidan.</p></noscript>
	</div>
	<script src="<?php echo esc_url( NIPTCO_URL . 'assets/reveal.js?v=' . NIPTCO_VER ); ?>"></script>
</body>
</html>
	<?php
	exit;
} );

<?php
/**
 * Plugin Name: Noindex – integritetspolicy
 * Description: Håller integritetspolicy- och cookiepolicysidorna borta från sökmotorer. Sidan förblir publik och länkad i sidfoten.
 *
 * Gör tre saker (sidan måste förbli crawlbar – lägg ALDRIG in den i robots.txt, då ser inte Google noindex):
 *  1. <meta name="robots" content="noindex, follow"> via WordPress wp_robots-filter
 *  2. HTTP-huvudet X-Robots-Tag: noindex, follow
 *  3. Tar bort sidan ur WordPress inbyggda sitemap (wp-sitemap.xml)
 *
 * Lägg fler sidor i listan nedan om fler ska hållas utanför Google (slug = sidans adressdel).
 */

if ( ! defined( 'ABSPATH' ) ) exit;

function mbp_noindex_legal_slugs(): array {
	return [ 'integritetspolicy', 'cookie-policy', 'cookie-policy-eu' ];
}

function mbp_noindex_is_legal_page(): bool {
	if ( ! is_page() ) return false;
	if ( function_exists( 'is_privacy_policy' ) && is_privacy_policy() ) return true;
	return is_page( mbp_noindex_legal_slugs() );
}

add_filter( 'wp_robots', function ( array $robots ): array {
	if ( mbp_noindex_is_legal_page() ) {
		$robots['noindex'] = true;
		$robots['follow']  = true;
		unset( $robots['nofollow'], $robots['max-image-preview'] );
	}
	return $robots;
}, 99 );

add_action( 'template_redirect', function () {
	if ( mbp_noindex_is_legal_page() && ! headers_sent() ) {
		header( 'X-Robots-Tag: noindex, follow', true );
	}
} );

add_filter( 'wp_sitemaps_posts_query_args', function ( array $args, string $post_type ): array {
	if ( $post_type !== 'page' ) return $args;
	$ids = [];
	foreach ( mbp_noindex_legal_slugs() as $slug ) {
		$p = get_page_by_path( $slug );
		if ( $p ) $ids[] = (int) $p->ID;
	}
	$privacy = (int) get_option( 'wp_page_for_privacy_policy' );
	if ( $privacy ) $ids[] = $privacy;
	if ( $ids ) {
		$args['post__not_in'] = array_values( array_unique( array_merge( (array) ( $args['post__not_in'] ?? [] ), $ids ) ) );
	}
	return $args;
}, 10, 2 );

<?php
/*
Plugin Name: niptonline.se – Kassa
Description: Headless kassa + patientprocess för niptonline.se mot minablodprover.se:s delade WooCommerce/mbp-portal-api (se mbp-portal/docs/niptonline-plan.md, Fas 3–4). Egen ensidig kassa i niptonline-design, betalning via niptonlines fristående Stripe-konto (kort + Klarna), personnummer krypteras server-till-server. Innehåller även proxy + shortcode för patientens processsida (/nipt-process/).
Author: niptonline.se
Version: 0.1.0
*/

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'NIPTCO_DIR', plugin_dir_path( __FILE__ ) );
define( 'NIPTCO_URL', plugin_dir_url( __FILE__ ) );
define( 'NIPTCO_VER', '0.11.4' );

require_once NIPTCO_DIR . 'includes/market.php';
require_once NIPTCO_DIR . 'includes/rest-checkout.php';
require_once NIPTCO_DIR . 'includes/clinic-list.php';
require_once NIPTCO_DIR . 'includes/rest-nipt-proxy.php';
require_once NIPTCO_DIR . 'includes/nearest-clinics.php';
require_once NIPTCO_DIR . 'includes/short-link.php';
require_once NIPTCO_DIR . 'includes/nipt-process.php';
require_once NIPTCO_DIR . 'includes/nipt-reveal.php';
require_once NIPTCO_DIR . 'includes/pkg-stats.php';
require_once NIPTCO_DIR . 'includes/reviews.php';

/**
 * niptonline.se:s egna Stripe-publika nyckel (fristående konto, testläge).
 * Går att override:a i wp-config.php. Bara den PUBLIKA nyckeln – den
 * hemliga bor bara på minablodprover.se (woocommerce_stripe_settings).
 */
function niptco_stripe_pk(): string {
    if ( defined( 'NIPTCO_STRIPE_PK' ) ) return NIPTCO_STRIPE_PK;
    return 'pk_test_51U9SBTCfmw2ZBDdyX41hVmIqXmqQtdMfd40XfKSIUBKblUeAMXhVaYidouLGFCJw64Nq6PDW6nAZZVGQX5e9C8Eg00cvoUMMaT';
}

/**
 * Bas-URL:er för den delade backenden på minablodprover.se.
 * Går att override:a med konstanter i wp-config.php vid behov (t.ex. staging).
 */
function niptco_backend_base(): string {
    return defined( 'NIPTCO_BACKEND_BASE' ) ? rtrim( NIPTCO_BACKEND_BASE, '/' ) : 'https://minablodprover.se';
}

function niptco_config(): array {
    $base = niptco_backend_base();
    return [
        'checkout'    => rest_url( 'niptco/v1/checkout' ),
        'confirm'     => rest_url( 'niptco/v1/confirm' ),
        'coupon'      => rest_url( 'niptco/v1/validate-coupon' ),
        'orderStatus' => rest_url( 'niptco/v1/order-status' ),
        'pkgStat'     => rest_url( 'niptco/v1/pkg-stat' ),
        'tackUrl'     => home_url( niptco_paths()['tack'] ),
        'kassaUrl'    => home_url( niptco_paths()['kassa'] ),
        'stripePk'    => niptco_stripe_pk(),
        // Stripes officiella Klarna-meddelande ovanför betalningsrutan. Av/på: wp option update niptco_klarna_msg 0|1
        'klarnaMsg'   => get_option( 'niptco_klarna_msg', '1' ) !== '0',
        // Stripe Payment Element visar själv de metoder kontot har aktiva
        // (kort + Klarna). Ingen egen metodväljare behövs.
    ];
}

/* ============================================================
   Assets
   ============================================================ */

add_action( 'wp_enqueue_scripts', 'niptco_enqueue' );
function niptco_enqueue() {
    if ( ! is_singular() ) return;
    global $post;
    $content = $post->post_content ?? '';

    $has_kassa = has_shortcode( $content, 'niptonline_kassa' );
    $has_tack  = has_shortcode( $content, 'niptonline_tack' );
    if ( ! $has_kassa && ! $has_tack ) return;
    $no = niptco_market() === 'NO';

    wp_enqueue_style(
        'niptco-fonts',
        content_url( 'themes/niptonline/assets/fonts/fonts.css' ),
        [], null
    );

    if ( $has_kassa && $no ) {
        // Norska kassan (niptonline.no): egen mall och eget skript, så den svenska kassan inte berörs.
        wp_enqueue_style( 'niptco-checkout', NIPTCO_URL . 'assets/checkout.css', [ 'niptco-fonts' ], NIPTCO_VER );
        wp_enqueue_style( 'niptco-checkout-no', NIPTCO_URL . 'assets/checkout-no.css', [ 'niptco-checkout' ], NIPTCO_VER . '.' . filemtime( NIPTCO_DIR . 'assets/checkout-no.css' ) );
        wp_enqueue_script( 'niptco-stripe', 'https://js.stripe.com/v3/', [], null, [ 'in_footer' => false, 'strategy' => 'defer' ] );
        wp_enqueue_script( 'niptco-checkout', NIPTCO_URL . 'assets/checkout-no.js', [ 'niptco-stripe' ], NIPTCO_VER . '.' . filemtime( NIPTCO_DIR . 'assets/checkout-no.js' ), [ 'in_footer' => true, 'strategy' => 'defer' ] );
        wp_localize_script( 'niptco-checkout', 'NIPTCO', niptco_config() + niptco_config_no() + [ 'packages' => niptco_get_packages() ] );
    } elseif ( $has_kassa ) {
        wp_enqueue_style( 'niptco-checkout', NIPTCO_URL . 'assets/checkout.css', [ 'niptco-fonts' ], NIPTCO_VER );
        // Stripe i <head> med defer (laddas parallellt med sidan i stället för
        // sist i sidfoten); checkout.js körs efter Stripe i dokumentordning.
        wp_enqueue_script( 'niptco-stripe', 'https://js.stripe.com/v3/', [], null, [ 'in_footer' => false, 'strategy' => 'defer' ] );
        wp_enqueue_script( 'niptco-checkout', NIPTCO_URL . 'assets/checkout.js', [ 'niptco-stripe' ], NIPTCO_VER, [ 'in_footer' => true, 'strategy' => 'defer' ] );
        wp_localize_script( 'niptco-checkout', 'NIPTCO', niptco_config() + [ 'packages' => niptco_get_packages() ] );
    }
    if ( $has_tack ) {
        wp_enqueue_style( 'niptco-tack', NIPTCO_URL . 'assets/tack.css', [ 'niptco-fonts' ], NIPTCO_VER );
        wp_enqueue_script( 'niptco-tack', NIPTCO_URL . 'assets/' . ( $no ? 'tack-no.js' : 'tack.js' ), [], NIPTCO_VER . ( $no ? '.' . filemtime( NIPTCO_DIR . 'assets/tack-no.js' ) : '' ), true );
        wp_localize_script( 'niptco-tack', 'NIPTCO', niptco_config() );
    }
}

/* Förhandsanslutning till Stripe på kassan (DNS + TLS klart innan Stripe.js behövs). */
add_filter( 'wp_resource_hints', function ( $urls, $relation ) {
    if ( 'preconnect' === $relation && is_page( 'kassa' ) ) {
        $urls[] = 'https://js.stripe.com';
        $urls[] = 'https://api.stripe.com';
    }
    return $urls;
}, 10, 2 );

/* ============================================================
   Shortcodes
   ============================================================ */

/**
 * [niptonline_kassa] – renderar kassans skal. All data (paket, priser)
 * hämtas klientsidan från mbp/v1/niptonline/packages så inget pris
 * hårdkodas här.
 */
add_shortcode( 'niptonline_kassa', 'niptco_render_kassa' );
function niptco_render_kassa(): string {
    ob_start();
    include NIPTCO_DIR . ( niptco_market() === 'NO' ? 'templates/kassa-no.php' : 'templates/kassa.php' );
    return ob_get_clean();
}

/**
 * [niptonline_tack] – bekräftelsesida. Läser ?order=&key= och pollar
 * mbp/v1/niptonline/order-status.
 */
add_shortcode( 'niptonline_tack', 'niptco_render_tack' );
function niptco_render_tack(): string {
    ob_start();
    include NIPTCO_DIR . ( niptco_market() === 'NO' ? 'templates/tack-no.php' : 'templates/tack.php' );
    return ob_get_clean();
}

/**
 * [niptonline_bestall paket="pro" etikett="Beställ NIPT PRO"] – knapp för
 * infosidorna. Länkar till /kassa/?paket=<slug>.
 */
add_shortcode( 'niptonline_bestall', 'niptco_render_bestall' );
function niptco_render_bestall( $atts ): string {
    $a = shortcode_atts( [
        'paket'   => 'standard',
        'etikett' => '',
        'klass'   => '',
    ], $atts, 'niptonline_bestall' );

    $slug  = sanitize_key( $a['paket'] );
    $label = $a['etikett'] !== '' ? $a['etikett'] : 'Beställ ' . ucfirst( $slug );
    $href  = add_query_arg( 'paket', $slug, home_url( '/kassa/' ) );

    return sprintf(
        '<a class="niptco-bestall-btn %s" href="%s">%s</a>',
        esc_attr( $a['klass'] ),
        esc_url( $href ),
        esc_html( $label )
    );
}

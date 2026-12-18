<?php
/**
 * Plugin Name: MBP – Sajt (varukorg, kassa och tacksida)
 * Description: Minablodprover.se:s egen varukorg, kassa och tacksida. Ersätter de tidigare snuttarna för personnummer, kassautseende och tacksida.
 * Version: 1.0.0
 * Author: Minablodprover.se
 *
 * Gäller bara den klassiska kassan på minablodprover.se. niptonline.se beställer via REST och berörs inte.
 */

defined( 'ABSPATH' ) || exit;

define( 'MBP_SITE_VERSION', '1.0.0' );
define( 'MBP_SITE_DIR', __DIR__ );
define( 'MBP_SITE_URL', plugin_dir_url( __FILE__ ) );

require __DIR__ . '/includes/checkout/class-mbp-pnr.php';
require __DIR__ . '/includes/checkout/fields.php';
require __DIR__ . '/includes/checkout/layout.php';
require __DIR__ . '/includes/checkout/thankyou.php';

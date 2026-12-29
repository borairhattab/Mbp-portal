<?php
/*
Plugin Name: MBP Portal API
Description: REST API-backend för den fristående MBP-orderportalen. Hanterar autentisering (email+lösenord+TOTP), operatörsanvändare, orderproxy mot WooCommerce och provkatalog. Kompanjong till MBP Personnummer Rapporter.
Author: Minablodprover.se
Version: 1.0.0
*/

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'MBP_PORTAL_DIR', plugin_dir_path( __FILE__ ) );
define( 'MBP_PORTAL_VERSION', '1.0.0' );

// Origin-headern webbläsaren skickar för portalen (schema+host, ingen path –
// portalen ligger på minablodprover.se/portal, inte en egen subdomän).
if ( ! defined( 'MBP_PORTAL_ORIGIN' ) ) {
    define( 'MBP_PORTAL_ORIGIN', 'https://minablodprover.se' );
}

require_once MBP_PORTAL_DIR . 'includes/db.php';
require_once MBP_PORTAL_DIR . 'includes/brand.php';
require_once MBP_PORTAL_DIR . 'includes/market.php';
require_once MBP_PORTAL_DIR . 'includes/market-texts.php';
require_once MBP_PORTAL_DIR . 'includes/market-checkout.php';
require_once MBP_PORTAL_DIR . 'includes/no-spar.php';
require_once MBP_PORTAL_DIR . 'includes/niptonline-checkout.php';
require_once MBP_PORTAL_DIR . 'includes/auth.php';
require_once MBP_PORTAL_DIR . 'includes/cors.php';
require_once MBP_PORTAL_DIR . 'includes/emails.php';
require_once MBP_PORTAL_DIR . 'includes/niptonline-emails.php';
require_once MBP_PORTAL_DIR . 'includes/provitalia.php';
require_once MBP_PORTAL_DIR . 'includes/provio-clinics.php';
require_once MBP_PORTAL_DIR . 'includes/partner-api.php';
require_once MBP_PORTAL_DIR . 'includes/partner-webhooks.php';
require_once MBP_PORTAL_DIR . 'includes/partner-results.php';
require_once MBP_PORTAL_DIR . 'includes/partner-corrections.php';
require_once MBP_PORTAL_DIR . 'includes/partner-cancel.php';
require_once MBP_PORTAL_DIR . 'includes/niptonline-delivery.php';
require_once MBP_PORTAL_DIR . 'includes/partner-invoicing.php';
require_once MBP_PORTAL_DIR . 'includes/hd-schema.php';
require_once MBP_PORTAL_DIR . 'includes/hd-crypto.php';
require_once MBP_PORTAL_DIR . 'includes/message-crypto.php';
require_once MBP_PORTAL_DIR . 'includes/deviation-crypto.php';
require_once MBP_PORTAL_DIR . 'includes/deviation-scope.php';
require_once MBP_PORTAL_DIR . 'includes/nipt-token-crypto.php';
require_once MBP_PORTAL_DIR . 'includes/shortcode-health-declaration.php';
require_once MBP_PORTAL_DIR . 'includes/shortcode-sampling-time.php';
require_once MBP_PORTAL_DIR . 'includes/shortcode-nipt-process.php';
require_once MBP_PORTAL_DIR . 'includes/admin-nipt-documents.php';
require_once MBP_PORTAL_DIR . 'includes/rest/auth.php';
require_once MBP_PORTAL_DIR . 'includes/rest/orders.php';
require_once MBP_PORTAL_DIR . 'includes/rest/pnr.php';
require_once MBP_PORTAL_DIR . 'includes/rest/users.php';
require_once MBP_PORTAL_DIR . 'includes/rest/logs.php';
require_once MBP_PORTAL_DIR . 'includes/rest/catalog.php';
require_once MBP_PORTAL_DIR . 'includes/rest/nipt-process.php';
require_once MBP_PORTAL_DIR . 'includes/rest/health-declaration.php';
require_once MBP_PORTAL_DIR . 'includes/rest/sampling-time.php';
require_once MBP_PORTAL_DIR . 'includes/rest/order-events.php';
require_once MBP_PORTAL_DIR . 'includes/rest/messages.php';
require_once MBP_PORTAL_DIR . 'includes/telephony.php';
require_once MBP_PORTAL_DIR . 'includes/phone-queue.php';
require_once MBP_PORTAL_DIR . 'includes/order-alerts.php';
require_once MBP_PORTAL_DIR . 'includes/rest/survey.php';
require_once MBP_PORTAL_DIR . 'includes/rest/referral.php';
require_once MBP_PORTAL_DIR . 'includes/vivi-care.php';
require_once MBP_PORTAL_DIR . 'includes/rest/deviations.php';
require_once MBP_PORTAL_DIR . 'includes/rest/niptonline-order-status.php';
require_once MBP_PORTAL_DIR . 'includes/niptonline-attribution.php';
require_once MBP_PORTAL_DIR . 'includes/gallring.php';
require_once MBP_PORTAL_DIR . 'includes/rest/niptonline-shop.php';
require_once MBP_PORTAL_DIR . 'includes/rest/niptonline-resend-link.php';
require_once MBP_PORTAL_DIR . 'includes/niptonline-shortlink.php';
require_once MBP_PORTAL_DIR . 'includes/auto-messages.php';
require_once MBP_PORTAL_DIR . 'includes/scheduled-messages.php';
require_once MBP_PORTAL_DIR . 'includes/rest/staff-nearest-clinics.php';
require_once MBP_PORTAL_DIR . 'includes/postnord.php';
require_once MBP_PORTAL_DIR . 'includes/postnord-shipments.php';
require_once MBP_PORTAL_DIR . 'includes/package-change.php';
require_once MBP_PORTAL_DIR . 'includes/postnord-patient.php';
require_once MBP_PORTAL_DIR . 'includes/finance.php';
require_once MBP_PORTAL_DIR . 'includes/clinic.php';
require_once MBP_PORTAL_DIR . 'includes/rest/clinic.php';
require_once MBP_PORTAL_DIR . 'includes/clinic-report.php';
require_once MBP_PORTAL_DIR . 'includes/clinic-agreements.php';
require_once MBP_PORTAL_DIR . 'includes/rest/clinic-agreements.php';

add_action( 'init', 'mbp_portal_deviation_maybe_migrate' ); // lägger till verksamhet/klinik på avvikelsetabellen en gång (includes/db.php)

register_activation_hook( __FILE__, 'mbp_portal_activate' );
function mbp_portal_activate() {
    mbp_portal_create_tables();
    mbp_portal_maybe_seed_catalog();
}

add_action( 'rest_api_init', 'mbp_portal_register_all_routes' );
function mbp_portal_register_all_routes() {
    mbp_portal_register_auth_routes();
    mbp_portal_register_order_routes();
    mbp_portal_register_pnr_routes();
    mbp_portal_register_user_routes();
    mbp_portal_register_log_routes();
    mbp_portal_register_catalog_routes();
    mbp_portal_register_health_declaration_routes();
    mbp_portal_register_sampling_time_routes();
    mbp_portal_register_nipt_process_routes();
    mbp_portal_register_order_events_routes();
    mbp_portal_register_message_routes();
    mbp_portal_register_telephony_routes();
    mbp_pq_register_routes();
    mbp_portal_register_survey_routes();
    mbp_portal_register_referral_routes();
    mbp_portal_register_vivi_routes();
    mbp_portal_register_deviation_routes();
    mbp_portal_register_niptonline_order_status_routes();
    mbp_portal_register_niptonline_shop_routes();
    mbp_portal_register_partner_routes();
    mbp_portal_register_partner_webhook_routes();
    mbp_portal_register_partner_result_routes();
    mbp_portal_register_partner_correction_routes();
    mbp_portal_register_partner_cancel_routes();
    mbp_portal_register_nipt_delivery_routes();
    mbp_portal_register_partner_invoicing_routes();
    mbp_portal_register_clinic_routes();
    mbp_portal_register_clinic_agreement_routes();
}

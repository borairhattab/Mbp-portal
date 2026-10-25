<?php
if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! defined( 'MBP_PORTAL_COMPLETED_ORDER_BCC' ) ) {
    define( 'MBP_PORTAL_COMPLETED_ORDER_BCC', 'borair@hotmail.com' );
}

add_filter( 'woocommerce_email_headers', 'mbp_portal_bcc_completed_order_email', 10, 4 );
function mbp_portal_bcc_completed_order_email( string $headers, string $email_id, $order, $email ): string {
    if ( $email_id !== 'customer_completed_order' ) {
        return $headers;
    }
    return $headers . 'Bcc: ' . MBP_PORTAL_COMPLETED_ORDER_BCC . "\r\n";
}

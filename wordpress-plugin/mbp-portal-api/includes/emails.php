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

// Dold kopia (Bcc) till ägaren av mejlet "Behandlar beställning" på norska ordrar (marknad NO). Där ligger patientens personliga länk
// (norska ordrar får den redan vid orderbekräftelsen, och inget "provkit på väg"-mejl skickas eftersom kitet delas ut på kliniken), så ägaren
// kan se patientsidan som patienten ser den, som på svenska ordrar via kund-mejlet "slutförd order" ovan. Byt mottagare med
// define( 'MBP_PORTAL_NO_ORDER_BCC', 'adress' ); stäng av med define( 'MBP_PORTAL_NO_ORDER_BCC', '' ); i wp-config.php.
if ( ! defined( 'MBP_PORTAL_NO_ORDER_BCC' ) ) {
    define( 'MBP_PORTAL_NO_ORDER_BCC', 'borair@hotmail.com' );
}

add_filter( 'woocommerce_email_headers', 'mbp_portal_bcc_no_processing_email', 20, 4 );
function mbp_portal_bcc_no_processing_email( $headers, $email_id = '', $order = null, $email = null ) {
    if ( $email_id !== 'customer_processing_order' ) {
        return $headers;
    }
    if ( ! ( $order instanceof WC_Order ) || ! function_exists( 'mbp_portal_order_market' ) || mbp_portal_order_market( $order ) !== 'NO' ) {
        return $headers;
    }
    $bcc = (string) MBP_PORTAL_NO_ORDER_BCC;
    if ( $bcc === '' || ! is_email( $bcc ) || stripos( (string) $headers, 'bcc:' ) !== false ) {
        return $headers;
    }
    return rtrim( (string) $headers, "\r\n" ) . "\r\nBcc: " . $bcc . "\r\n";
}

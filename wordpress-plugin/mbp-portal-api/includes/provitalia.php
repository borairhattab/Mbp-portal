<?php
/*
 * Provitalia – grund för partnersamarbetet (ordrar utan betalning som
 * Provitalia skickar via API, faktureras i efterhand).
 *
 * Hit hör det som gäller alla Provitalia-ordrar oavsett hur de skapas:
 *
 *   1. Inga mejl till patienten, aldrig. All patientkommunikation går via
 *      Provitalia. Alla WooCommerce-kundmejl stängs av för ordrar märkta
 *      _mbp_brand = provitalia. Adminmejlet "Ny beställning" skickas fortfarande,
 *      men bara med ordernummer och paket (inga patientuppgifter).
 *      Portalens egna patientmejl spärras i mbp_portal_send_patient_mail()
 *      (niptonline-emails.php) och mbp_portal_send_customer_email() (rest/orders.php).
 *   2. Partnerpaket på produkter. Varje Provitalia-paket är en egen dold
 *      WooCommerce-produkt med en unik paketnyckel (det Provitalia anger som
 *      "package" i API:et) och en instruktion till patienten som Provitalia får
 *      hämta. Nya paket kräver ingen kod – bara en ny produkt.
 *
 * Själva beställnings-API:et, fliken och PDF-flödet ligger i egna filer.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   1. INGA PATIENTMEJL
   ============================================================= */

/**
 * Registrerar spärren för varje kundmejl (id börjar på customer_) så fort
 * WooCommerce byggt sin mejllista. Går via listan i stället för en fast
 * förteckning, så att kundmejl som WooCommerce lägger till senare också
 * täcks (t.ex. leveransmejl).
 */
add_filter( 'woocommerce_email_classes', 'mbp_portal_provitalia_block_customer_emails', 9999 );
function mbp_portal_provitalia_block_customer_emails( $emails ) {
    foreach ( (array) $emails as $email ) {
        $id = ( is_object( $email ) && isset( $email->id ) ) ? (string) $email->id : '';
        if ( strpos( $id, 'customer_' ) !== 0 ) continue;
        add_filter( 'woocommerce_email_enabled_' . $id,   'mbp_portal_provitalia_email_enabled',   9999, 2 );
        add_filter( 'woocommerce_email_recipient_' . $id, 'mbp_portal_provitalia_email_recipient', 9999, 2 );
    }
    return $emails;
}

function mbp_portal_provitalia_email_enabled( $enabled, $object = null ) {
    return mbp_portal_is_provitalia_order( $object ) ? false : $enabled;
}

// Dubbelt skydd: även om ett mejl skulle vara påslaget saknar det mottagare.
function mbp_portal_provitalia_email_recipient( $recipient, $object = null ) {
    return mbp_portal_is_provitalia_order( $object ) ? '' : $recipient;
}

/**
 * Adminmejlen (ny, avbruten, misslyckad order) använder en minimal mall för
 * Provitalia-ordrar: ordernummer, paket och länk till portalen. WooCommerce
 * standardmall skulle annars lägga patientens namn, e-post, telefon och
 * adress i mejlet.
 */
add_filter( 'wc_get_template', 'mbp_portal_provitalia_admin_email_template', 10, 3 );
function mbp_portal_provitalia_admin_email_template( $template, $template_name, $args ) {
    static $covered = [
        'emails/admin-new-order.php'             => 'provitalia-admin-order.php',
        'emails/admin-cancelled-order.php'       => 'provitalia-admin-order.php',
        'emails/admin-failed-order.php'          => 'provitalia-admin-order.php',
        'emails/plain/admin-new-order.php'       => 'plain/provitalia-admin-order.php',
        'emails/plain/admin-cancelled-order.php' => 'plain/provitalia-admin-order.php',
        'emails/plain/admin-failed-order.php'    => 'plain/provitalia-admin-order.php',
    ];
    if ( empty( $covered[ $template_name ] ) || ! is_array( $args ) ) {
        return $template;
    }

    $order = null;
    if ( isset( $args['order'] ) && $args['order'] instanceof WC_Order ) {
        $order = $args['order'];
    } elseif ( isset( $args['email'] ) && is_object( $args['email'] ) && isset( $args['email']->object ) ) {
        $order = $args['email']->object;
    }
    if ( ! mbp_portal_is_provitalia_order( $order ) ) {
        return $template;
    }

    $custom = MBP_PORTAL_DIR . 'templates/emails/' . $covered[ $template_name ];
    return file_exists( $custom ) ? $custom : $template;
}

/* =============================================================
   2. PARTNERPAKET PÅ PRODUKTER
   ============================================================= */

/**
 * Fält i produktens "Allmänt"-flik: partner, paketnyckel och instruktion till
 * patienten. Sparas som produktmeta:
 *   _mbp_partner                      'provitalia' (saknas för vanliga produkter)
 *   _mbp_partner_package_key          unik nyckel, t.ex. 'obesitas'
 *   _mbp_partner_patient_instruction  fritext som Provitalia hämtar via API:et
 */
add_action( 'woocommerce_product_options_general_product_data', 'mbp_portal_provitalia_product_fields' );
function mbp_portal_provitalia_product_fields(): void {
    echo '<div class="options_group">';
    woocommerce_wp_select( [
        'id'          => '_mbp_partner',
        'label'       => 'Partner',
        'options'     => [ '' => '— Vanlig produkt —', 'provitalia' => 'Provitalia-paket' ],
        'desc_tip'    => true,
        'description' => 'Ett Provitalia-paket kan bara beställas via partner-API:et. Produkten döljs i butiken och går inte att köpa på webbplatsen.',
    ] );
    woocommerce_wp_text_input( [
        'id'          => '_mbp_partner_package_key',
        'label'       => 'Paketnyckel',
        'placeholder' => 'obesitas',
        'desc_tip'    => true,
        'description' => 'Det Provitalia anger som "package" när de beställer. Små bokstäver, siffror, bindestreck och understreck (2–40 tecken). Måste vara unik. Ändra den inte efter att Provitalia börjat använda den.',
    ] );
    woocommerce_wp_textarea_input( [
        'id'          => '_mbp_partner_patient_instruction',
        'label'       => 'Instruktion till patient',
        'rows'        => 5,
        'desc_tip'    => true,
        'description' => 'T.ex. om patienten ska vara fastande. Provitalia hämtar texten via API:et och visar den för patienten. Provlistan hämtas från paketets provkoder (Provpaket i portalen).',
    ] );
    echo '</div>';
}

add_action( 'woocommerce_admin_process_product_object', 'mbp_portal_provitalia_save_product_fields' );
function mbp_portal_provitalia_save_product_fields( $product ): void {
    // WooCommerce har redan kontrollerat nonce och behörighet innan den här hooken körs.
    // phpcs:disable WordPress.Security.NonceVerification.Missing
    if ( ! isset( $_POST['_mbp_partner'] ) ) return;

    $partner = sanitize_key( wp_unslash( $_POST['_mbp_partner'] ) );

    if ( $partner !== 'provitalia' ) {
        // Vanlig produkt: ta bort partnermarkeringen och nyckeln, men låt synligheten vara.
        $product->delete_meta_data( '_mbp_partner' );
        $product->delete_meta_data( '_mbp_partner_package_key' );
        $product->delete_meta_data( '_mbp_partner_patient_instruction' );
        return;
    }

    $key = isset( $_POST['_mbp_partner_package_key'] ) ? sanitize_key( wp_unslash( $_POST['_mbp_partner_package_key'] ) ) : '';
    $instruction = isset( $_POST['_mbp_partner_patient_instruction'] )
        ? sanitize_textarea_field( wp_unslash( $_POST['_mbp_partner_patient_instruction'] ) )
        : '';
    // phpcs:enable WordPress.Security.NonceVerification.Missing

    $error = mbp_portal_provitalia_validate_package_key( $key, (int) $product->get_id() );
    if ( $error !== '' ) {
        // Spara inget av partnerfälten, så att produkten inte blir halvkonfigurerad.
        if ( class_exists( 'WC_Admin_Meta_Boxes' ) ) {
            WC_Admin_Meta_Boxes::add_error( 'Provitalia-paketet sparades inte: ' . $error );
        }
        return;
    }

    $product->update_meta_data( '_mbp_partner', 'provitalia' );
    $product->update_meta_data( '_mbp_partner_package_key', $key );
    $product->update_meta_data( '_mbp_partner_patient_instruction', $instruction );
    // Partnerpaket ska aldrig synas i butiken.
    $product->set_catalog_visibility( 'hidden' );
}

/** Tom sträng om nyckeln är giltig och unik, annars felmeddelandet. */
function mbp_portal_provitalia_validate_package_key( string $key, int $product_id ): string {
    if ( ! preg_match( '/^[a-z0-9][a-z0-9_-]{1,39}$/', $key ) ) {
        return 'Paketnyckeln måste vara 2–40 tecken: små bokstäver, siffror, bindestreck eller understreck.';
    }
    $others = get_posts( [
        'post_type'   => 'product',
        'post_status' => [ 'publish', 'draft', 'pending', 'private' ],
        'meta_key'    => '_mbp_partner_package_key', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        'meta_value'  => $key,                       // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        'exclude'     => [ $product_id ],
        'fields'      => 'ids',
        'numberposts' => 1,
    ] );
    if ( ! empty( $others ) ) {
        return 'Paketnyckeln "' . $key . '" används redan av en annan produkt (ID ' . (int) $others[0] . ').';
    }
    return '';
}

/** Partnerpaket kan inte läggas i varukorgen eller köpas via webbplatsen. */
add_filter( 'woocommerce_is_purchasable', 'mbp_portal_provitalia_not_purchasable', 20, 2 );
function mbp_portal_provitalia_not_purchasable( $purchasable, $product ) {
    if ( $product instanceof WC_Product && $product->get_meta( '_mbp_partner' ) === 'provitalia' ) {
        return false;
    }
    return $purchasable;
}

/**
 * Partnerpaket ska inte ligga i WordPress egen sitemap (wp-sitemap.xml). Sidan är 404 för besökare,
 * så en sitemap-post vore ett fel i Search Console och avslöjar att paketet finns.
 */
add_filter( 'wp_sitemaps_posts_query_args', 'mbp_portal_provitalia_sitemap_args', 10, 2 );
function mbp_portal_provitalia_sitemap_args( $args, $post_type ) {
    if ( $post_type !== 'product' ) return $args;
    $args['meta_query'] = array_merge( (array) ( $args['meta_query'] ?? [] ), [ [
        'relation' => 'OR',
        [ 'key' => '_mbp_partner', 'compare' => 'NOT EXISTS' ],
        [ 'key' => '_mbp_partner', 'value' => 'provitalia', 'compare' => '!=' ],
    ] ] );
    return $args;
}

/**
 * Produktsidan för ett partnerpaket finns inte för besökare (404). Inloggade
 * med produktbehörighet kan förhandsgranska.
 */
add_action( 'template_redirect', 'mbp_portal_provitalia_hide_product_page', 1 );
function mbp_portal_provitalia_hide_product_page(): void {
    if ( ! function_exists( 'is_product' ) || ! is_product() ) return;
    if ( current_user_can( 'edit_products' ) ) return;
    $product = wc_get_product( get_queried_object_id() );
    if ( $product && $product->get_meta( '_mbp_partner' ) === 'provitalia' ) {
        global $wp_query;
        $wp_query->set_404();
        status_header( 404 );
        nocache_headers();
    }
}

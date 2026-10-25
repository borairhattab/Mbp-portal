<?php
/*
 * niptonline.se:s headless kassa mot minablodprover.se:s delade WooCommerce
 * (se docs/niptonline-plan.md, Fas 3).
 *
 * niptonline.se betalar via ett fristående Stripe-konto (pluginet
 * woocommerce-gateway-stripe), installerat vid sidan av minablodprover.se:s
 * WooPayments. Det här filtren gör tre saker, alla varumärkes-/origin-
 * gate:ade så att minablodprover.se:s egen kassa är fullständigt oförändrad:
 *
 *   1. Märker ordrar som skapas från niptonline.se:s frontend med
 *      _mbp_brand = 'niptonline' (komplement till brand.php:s default
 *      'minablodprover').
 *   2. Visar ENBART niptonlines Stripe-gatewayer för niptonline-origin, och
 *      döljer dem för alla andra – minablodprover.se:s kunder ska bara se
 *      WooPayments + Klarna.
 *   3. Skickar kunden tillbaka till https://niptonline.se/tack/ efter
 *      betalning istället för minablodprover.se:s order-received-sida
 *      (behövs t.ex. för Klarnas retur). Metoden
 *      $order->get_checkout_order_received_url() kör WooCommerce-kärnans
 *      filter woocommerce_get_checkout_order_received_url, som vi hakar här.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * niptonline.se betalar via ett fristående Stripe-konto (pluginet
 * woocommerce-gateway-stripe, skilt från minablodprover.se:s WooPayments).
 * Dess gatewayer heter `stripe` och `stripe_*` (stripe_klarna, stripe_link,
 * …). Minablodprover.se:s egen Stripe (WooPayments) heter `woocommerce_payments*`
 * och matchas INTE här.
 */
function mbp_portal_is_niptonline_gateway_id( string $id ): bool {
    return $id === 'stripe' || strpos( $id, 'stripe_' ) === 0;
}

/**
 * Märk ordrar från niptonline.se:s frontend med _mbp_brand = 'niptonline'.
 * Körs på både klassisk checkout och Store API-checkout, på tidig
 * prioritet så att brand.php:s default-hook (som sätter 'minablodprover'
 * om omärkt) ser märkningen och tar sin tidiga return.
 *
 * niptonline.se:s egen kassa går via mbp/v1/niptonline/create-payment (som
 * sätter _mbp_brand direkt), men hookarna behålls som skyddsnät om ett
 * niptonline-anrop någon gång skulle gå via WooCommerce-kärnans checkout.
 */
add_action( 'woocommerce_checkout_order_created', 'mbp_portal_tag_niptonline_brand_from_origin', 5 );
add_action( 'woocommerce_store_api_checkout_update_order_from_request', 'mbp_portal_tag_niptonline_brand_from_origin', 5 );
add_action( 'woocommerce_store_api_checkout_order_processed', 'mbp_portal_tag_niptonline_brand_from_origin', 5 );
function mbp_portal_tag_niptonline_brand_from_origin( $order ): void {
    if ( ! ( $order instanceof WC_Order ) ) return;
    if ( $order->get_meta( '_mbp_brand' ) === 'niptonline' ) return;
    if ( ! mbp_portal_request_from_niptonline() ) return;

    $order->update_meta_data( '_mbp_brand', 'niptonline' );
    $order->save();
}

/**
 * Villkora vilka betalgatewayer som visas i kassan på anropets origin:
 *   - Anrop från niptonline.se  → visa ENBART niptonlines Stripe-gatewayer.
 *   - Alla andra anrop          → dölj niptonlines Stripe helt, så
 *     minablodprover.se:s kunder bara ser sina vanliga betalsätt
 *     (WooPayments + Klarna). Beslutspunkt 5 i planen.
 *
 * Konstanten MBP_NIPTONLINE_PAY_ALLOW_EVERYWHERE = true i wp-config.php
 * visar niptonline-betalsätten även i minablodprover.se:s vanliga kassa
 * (t.ex. vid uppsättning/felsökning).
 */
add_filter( 'woocommerce_available_payment_gateways', 'mbp_portal_filter_gateways_by_brand', 100 );
function mbp_portal_filter_gateways_by_brand( $gateways ) {
    if ( ! is_array( $gateways ) ) return $gateways;

    // Rör inte wp-admin (manuell orderhantering, gateway-inställningar).
    // Frontend-kassan och Store API-anrop (REST_REQUEST) är det som gäller.
    if ( is_admin() ) return $gateways;

    $from_niptonline = mbp_portal_request_from_niptonline();
    $allow_everywhere = defined( 'MBP_NIPTONLINE_PAY_ALLOW_EVERYWHERE' ) && MBP_NIPTONLINE_PAY_ALLOW_EVERYWHERE;

    foreach ( array_keys( $gateways ) as $id ) {
        $id = (string) $id;

        if ( $from_niptonline ) {
            if ( ! mbp_portal_is_niptonline_gateway_id( $id ) ) {
                unset( $gateways[ $id ] );                          // niptonline: bara Stripe
            }
        } elseif ( mbp_portal_is_niptonline_gateway_id( $id ) && ! $allow_everywhere ) {
            unset( $gateways[ $id ] );                              // minablodprover: aldrig niptonline-betalsätt
        }
    }

    return $gateways;
}

/**
 * Skicka niptonline-märkta ordrar till https://niptonline.se/tack/ efter
 * betalning istället för minablodprover.se:s order-received-sida. Kassans
 * JS sätter visserligen sin egen return_url till /tack/, men filtret
 * gäller även den länk som WooCommerce bygger i "visa order"-länkar,
 * mejl m.m. – niptonline-kunder ska aldrig landa på minablodprover.se.
 *
 * /tack/-sidan på niptonline.se bekräftar själv betald status mot
 * minablodprover.se:s API (order-id + order_key) innan den visar
 * bekräftelse – parametrarna här är bara för det uppslaget, inte ett
 * bevis på betalning i sig.
 *
 * Prioritet PHP_INT_MAX: mbp-tack-giddir skriver om ALLA ordrar till
 * minablodprover.se/tack vid prio 10 och laddas efter det här pluginet,
 * så vår omskrivning måste köra sist för niptonline-märkta ordrar.
 */
add_filter( 'woocommerce_get_checkout_order_received_url', 'mbp_portal_niptonline_order_received_url', PHP_INT_MAX, 2 );
function mbp_portal_niptonline_order_received_url( $url, $order ) {
    if ( ! ( $order instanceof WC_Order ) ) return $url;
    if ( $order->get_meta( '_mbp_brand' ) !== 'niptonline' ) return $url;

    return add_query_arg(
        [
            'order' => $order->get_id(),
            'key'   => $order->get_order_key(),
        ],
        trailingslashit( MBP_NIPTONLINE_ORIGIN ) . 'tack/'
    );
}

/*
 * Dölj tvillingvarianterna (NIPT Twins Basic #3706 / NIPT Twins Pro #3707)
 * i minablodprover.se:s frontend-variantväljare på /produkt/nipt/ (produkt 33).
 * De behövs bara för niptonline.se:s headless-kassa, som slår upp varianterna
 * via ID server-till-server – oberoende av den här barnlistan. wp-admin och
 * admin-ajax lämnas orörda, så varianterna går att hantera/prissätta som
 * vanligt. Tas bort när minablodprover.se byggs om (då kan Twins läggas till
 * även där).
 */
add_filter( 'woocommerce_get_children', 'mbp_portal_hide_twin_variations_on_mbp', 20, 2 );
function mbp_portal_hide_twin_variations_on_mbp( $children, $product ) {
    if ( is_admin() ) {
        return $children;
    }
    $pid = ( $product instanceof WC_Product ) ? $product->get_id() : (int) $product;
    if ( $pid !== 33 ) {
        return $children;
    }
    return array_values( array_diff( array_map( 'intval', (array) $children ), array( 3706, 3707 ) ) );
}


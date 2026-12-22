<?php
/**
 * Marknad på niptonline-ordrar (docs/norge-kassa-plan.md, etapp 1).
 *
 * En norsk order är en vanlig niptonline-order (_mbp_brand = niptonline) med _mbp_market = NO.
 * Allt annat räknas som Sverige, så befintliga ordrar beter sig exakt som förut.
 *
 * Här finns också det som gäller norska personnummer (fødselsnummer/D-nummer, 11 siffror)
 * och omräkningen av norska belopp till svenska kronor för ekonomiöversikten.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! defined( 'MBP_NIPTONLINE_NO_ORIGIN' ) ) {
    // Patientsidan (länkar i mejl och SMS) för norska ordrar. Domänen niptonline.no är inte uppsatt än (etapp 5), så tills dess ligger den
    // på niptonline.se (sidan väljer norska av ordern, inte av domänen). Byt till https://niptonline.no när sajten är live (eller sätt konstanten i wp-config).
    define( 'MBP_NIPTONLINE_NO_ORIGIN', 'https://niptonline.se' );
}

/** 'NO' för norska niptonline-ordrar, annars 'SE'. */
function mbp_portal_order_market( $order ): string {
    if ( ! ( $order instanceof WC_Order ) || $order->get_meta( '_mbp_brand' ) !== 'niptonline' ) return 'SE';
    return $order->get_meta( '_mbp_market' ) === 'NO' ? 'NO' : 'SE';
}

/**
 * Datumdelen i ett fødselsnummer (DDMMÅÅ) måste gå att tolka. D-nummer har dag + 40.
 * Testnummer från Skatteetaten (månad + 40 eller + 80) godkänns inte.
 */
function mbp_fnr_date_ok( string $digits ): bool {
    if ( ! preg_match( '/^\d{11}$/', $digits ) ) return false;
    $day   = (int) substr( $digits, 0, 2 );
    $month = (int) substr( $digits, 2, 2 );
    $year  = (int) substr( $digits, 4, 2 );
    if ( $day > 40 ) $day -= 40;
    // Seklet går inte att veta säkert här; 2000 är skottår, så 29 februari nekas inte i onödan.
    return checkdate( $month, $day, 2000 + $year );
}

/** Kontrollsiffrorna (mod 11). Används bara som varning: ett nummer som inte stämmer stoppas inte. */
function mbp_fnr_checksum_ok( string $digits ): bool {
    if ( ! preg_match( '/^\d{11}$/', $digits ) ) return false;
    foreach ( [ [ 3, 7, 6, 1, 8, 9, 4, 5, 2 ], [ 5, 4, 3, 2, 7, 6, 5, 4, 3, 2 ] ] as $weights ) {
        $sum = 0;
        foreach ( $weights as $i => $w ) $sum += $w * (int) $digits[ $i ];
        $control = ( 11 - $sum % 11 ) % 11;
        if ( $control === 10 || $control !== (int) $digits[ count( $weights ) ] ) return false;
    }
    return true;
}

/** Fødselsnummer utan blanksteg och bindestreck, eller null om det inte är 11 siffror med ett rimligt datum. */
function mbp_fnr_normalize( string $input ): ?string {
    $v = preg_replace( '/[\s-]/', '', $input );
    return mbp_fnr_date_ok( $v ) ? $v : null;
}

/** Sparad kurs utan att fråga Stripe (orderlistan får aldrig vänta på ett externt anrop). */
function mbp_market_sek_ratio_saved( WC_Order $order ): ?float {
    if ( strtoupper( (string) $order->get_currency() ) === 'SEK' ) return 1.0;
    $saved = (float) $order->get_meta( '_mbp_sek_ratio' );
    return $saved > 0 ? $saved : null;
}

/* Kursen hämtas i bakgrunden en stund efter betalningen, så att betalningsflödet inte påverkas. */
add_action( 'woocommerce_order_status_processing', function ( $order_id ) {
    $order = wc_get_order( $order_id );
    if ( ! $order || strtoupper( (string) $order->get_currency() ) === 'SEK' ) return;
    foreach ( [ 5 * 60, 2 * 60 * 60 ] as $delay ) {
        wp_schedule_single_event( time() + $delay, 'mbp_market_fetch_sek_ratio', [ (int) $order_id ] );
    }
}, 30 );
add_action( 'mbp_market_fetch_sek_ratio', function ( $order_id ) {
    $order = wc_get_order( $order_id );
    if ( $order ) mbp_market_sek_ratio( $order );
} );

/**
 * Hur många SEK en krona i orderns valuta blev, enligt Stripe. 1.0 för svenska ordrar.
 * Hämtas en gång per order (balanstransaktionen finns först en stund efter betalningen)
 * och sparas. Null betyder att kursen inte är känd än.
 */
function mbp_market_sek_ratio( WC_Order $order ): ?float {
    if ( strtoupper( (string) $order->get_currency() ) === 'SEK' ) return 1.0;

    $saved = (float) $order->get_meta( '_mbp_sek_ratio' );
    if ( $saved > 0 ) return $saved;

    // Betalningens id (pi_…) ligger i _stripe_intent_id. Orderns transaktions-id är oftast laddningens id (ch_…) och duger inte här.
    $pi_id = (string) $order->get_meta( '_stripe_intent_id' );
    if ( strpos( $pi_id, 'pi_' ) !== 0 ) $pi_id = (string) $order->get_transaction_id();
    if ( strpos( $pi_id, 'pi_' ) !== 0 || ! function_exists( 'mbp_portal_niptonline_stripe_get' ) ) return null;

    $pi = mbp_portal_niptonline_stripe_get( 'payment_intents/' . rawurlencode( $pi_id ) . '?expand[]=latest_charge.balance_transaction' );
    $tx = is_array( $pi ) ? ( $pi['latest_charge']['balance_transaction'] ?? null ) : null;
    if ( ! is_array( $tx ) || strtolower( (string) ( $tx['currency'] ?? '' ) ) !== 'sek' ) return null;

    $sek  = (float) ( $tx['amount'] ?? 0 );
    $paid = (float) ( $pi['amount_received'] ?? 0 );
    if ( $sek <= 0 || $paid <= 0 ) return null;

    $ratio = $sek / $paid;
    $order->update_meta_data( '_mbp_sek_ratio', (string) $ratio );
    $order->save();
    return $ratio;
}

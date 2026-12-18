<?php
/**
 * Kassans egna fält: personnummer (två gånger) och justeringar av WooCommerce fält.
 *
 * Personnummerfälten registreras medvetet INTE i woocommerce_checkout_fields. Då sparar WooCommerce dem
 * aldrig automatiskt på ordern eller kundprofilen, och de kan inte följa med i mejl. Den enda vägen till
 * databasen är mbp_site_save_pnr(), som krypterar.
 */

defined( 'ABSPATH' ) || exit;

const MBP_SITE_PNR_FIELD        = 'mbp_personnummer';
const MBP_SITE_PNR_REPEAT_FIELD = 'mbp_personnummer_repeat';

add_filter( 'woocommerce_checkout_fields', function ( $fields ) {
	if ( isset( $fields['order']['order_comments'] ) ) {
		$fields['order']['order_comments']['placeholder'] = 'T.ex. annan information till läkaren';
	}
	if ( isset( $fields['billing']['billing_address_2'] ) ) {
		$fields['billing']['billing_address_2']['label_class'] = [];
	}
	return $fields;
}, 1000 );

add_action( 'woocommerce_after_checkout_billing_form', function () {
	$attributes = [ 'inputmode' => 'numeric', 'maxlength' => '14' ];
	echo '<div class="mbp-fields mbp-fields--pnr">';
	woocommerce_form_field( MBP_SITE_PNR_FIELD, [
		'label'             => 'Personnummer',
		'placeholder'       => 'ÅÅÅÅMMDD-XXXX',
		'required'          => true,
		'autocomplete'      => 'off',
		'custom_attributes' => $attributes,
	] );
	woocommerce_form_field( MBP_SITE_PNR_REPEAT_FIELD, [
		'label'             => 'Upprepa personnummer',
		'required'          => true,
		'autocomplete'      => 'off',
		'custom_attributes' => $attributes,
	] );
	echo '</div>';
} );

/** Det inskickade värdet. Nonce är redan kontrollerad av WooCommerce när kassans krokar körs. */
function mbp_site_posted( string $field ): string {
	return isset( $_POST[ $field ] ) && is_string( $_POST[ $field ] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
		? trim( sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
		: '';
}

add_action( 'woocommerce_checkout_process', function () {
	$first  = mbp_site_posted( MBP_SITE_PNR_FIELD );
	$repeat = mbp_site_posted( MBP_SITE_PNR_REPEAT_FIELD );
	$error  = function ( string $message, string $field ) {
		wc_add_notice( $message, 'error', [ 'id' => $field ] );
	};

	if ( $first === '' ) {
		$error( 'Fyll i personnummer.', MBP_SITE_PNR_FIELD );
	} elseif ( MBP_PNR::normalize( $first ) === null ) {
		$error( 'Kontrollera personnumret (format ÅÅÅÅMMDD-XXXX).', MBP_SITE_PNR_FIELD );
	}

	if ( $repeat === '' ) {
		$error( 'Upprepa personnumret.', MBP_SITE_PNR_REPEAT_FIELD );
	} elseif ( preg_replace( '/\D+/', '', $repeat ) !== preg_replace( '/\D+/', '', $first ) ) {
		$error( 'Personnumren matchar inte.', MBP_SITE_PNR_REPEAT_FIELD );
	}
} );

add_action( 'woocommerce_checkout_create_order', 'mbp_site_save_pnr', 10, 1 );
function mbp_site_save_pnr( $order ): void {
	$pnr = MBP_PNR::normalize( mbp_site_posted( MBP_SITE_PNR_FIELD ) );
	if ( $pnr === null ) return; // valideringen ovan har redan stoppat en kassa utan giltigt nummer

	try {
		$cipher = MBP_PNR::encrypt( $pnr );
	} catch ( RuntimeException $e ) {
		// WooCommerce visar texten för kunden och avbryter beställningen.
		throw new Exception( 'Tekniskt fel vid säker lagring av personnummer. Kontakta support.' );
	}
	$order->update_meta_data( MBP_PNR::META_CIPHER, $cipher );
	$order->update_meta_data( MBP_PNR::META_MASKED, MBP_PNR::mask( $pnr ) );
}

/* ---------- Administration ---------- */

add_action( 'woocommerce_admin_order_data_after_billing_address', function ( $order ) {
	$masked = $order->get_meta( MBP_PNR::META_MASKED );
	if ( ! $masked ) return;
	echo '<p><strong>Personnummer:</strong> ' . esc_html( $masked ) . '</p>';
	echo '<p><em>Fullständigt personnummer lagras krypterat och visas inte här.</em></p>';
} );

add_action( 'admin_notices', function () {
	if ( MBP_PNR::key() || ! current_user_can( 'manage_options' ) ) return;
	echo '<div class="notice notice-error"><p><strong>Kassan:</strong> Ingen giltig krypteringsnyckel (MBP_PNR_KEY_B64) i wp-config.php. Beställningar kan inte läggas.</p></div>';
} );

<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/*
 * Publikt endpoint: patienten begär att få sin processlänk mejlad igen.
 *
 * Bakgrund: processlänken (/nipt-process/?token=…) skickas i "Ditt provkit är
 * på väg"-mejlet. Raderar patienten det mejlet finns ingen annan väg tillbaka
 * in i patientportalen. Det här endpointet mejlar den ALLTID till den
 * registrerade beställningsadressen – aldrig till en adress som anges i
 * formuläret, och länken visas aldrig i webbläsaren.
 *
 * Säkerhet:
 *  - Svaret är identiskt oavsett om adressen finns eller inte (ingen
 *    enumerering av vilka som beställt NIPT).
 *  - Rate limiting per e-postadress här; per IP sköts i proxyn på
 *    niptonline.se (där REMOTE_ADDR är den faktiska besökaren).
 *  - Endast ordrar där en processlänk redan skickats (_mbp_nipt_token_sent_at)
 *    och ärendet inte är avslutat. Inga nya länkar skapas i förtid.
 *  - Har den aktiva token gått ut mintas en ny (samma flöde som personalens
 *    "Skicka länk"), annars återanvänds den befintliga så att en länk
 *    patienten redan har kvar någonstans fortsätter fungera.
 */

define( 'MBP_NIPT_RESEND_MAIL_MAX',    3 );
define( 'MBP_NIPT_RESEND_MAIL_WINDOW', HOUR_IN_SECONDS );

add_action( 'rest_api_init', 'mbp_portal_niptonline_resend_link_routes' );
function mbp_portal_niptonline_resend_link_routes(): void {
	register_rest_route( 'mbp/v1', '/niptonline/resend-process-link', [
		'methods'             => 'POST',
		'callback'            => 'mbp_portal_niptonline_resend_process_link',
		'permission_callback' => '__return_true',
	] );
}

function mbp_portal_niptonline_resend_rate_key( string $email ): string {
	return 'mbp_nipt_resend_' . md5( strtolower( $email ) );
}

/**
 * Alltid samma svar utåt – anropas både när vi skickat ett mejl och när vi
 * inte hittade någon order.
 */
function mbp_portal_niptonline_resend_ok(): WP_REST_Response {
	return new WP_REST_Response( [
		'ok'      => true,
		'message' => 'Om det finns en beställning kopplad till adressen har vi mejlat länken dit.',
	], 200 );
}

function mbp_portal_niptonline_resend_process_link( WP_REST_Request $req ): WP_REST_Response {
	$email = trim( (string) $req->get_param( 'email' ) );

	if ( ! is_email( $email ) ) {
		// Samma neutrala svar även vid ogiltig adress – inget att läcka.
		return mbp_portal_niptonline_resend_ok();
	}

	// Rate limiting per adress: max 3 utskick i timmen, oavsett avsändare.
	$key      = mbp_portal_niptonline_resend_rate_key( $email );
	$attempts = (int) get_transient( $key );
	if ( $attempts >= MBP_NIPT_RESEND_MAIL_MAX ) {
		return mbp_portal_niptonline_resend_ok();
	}
	set_transient( $key, $attempts + 1, MBP_NIPT_RESEND_MAIL_WINDOW );

	$orders = wc_get_orders( [
		'type'          => 'shop_order',
		'limit'         => 10,
		'orderby'       => 'date',
		'order'         => 'DESC',
		'billing_email' => $email,
	] );

	$target = null;
	foreach ( $orders as $order ) {
		if ( ! ( $order instanceof WC_Order ) ) continue;
		if ( $order->get_meta( '_mbp_brand' ) !== 'niptonline' ) continue;
		if ( ! $order->get_meta( '_mbp_nipt_token_sent_at' ) ) continue;  // kitet inte skickat än
		if ( mbp_portal_nipt_is_closed( $order ) ) continue;              // ärendet avslutat
		$target = $order;
		break;
	}

	if ( ! $target ) {
		return mbp_portal_niptonline_resend_ok();
	}

	$link = mbp_portal_nipt_get_current_link( $target );
	if ( ! $link ) {
		// Token utgången eller ej återställbar – skapa en ny.
		if ( ! function_exists( 'mbp_portal_nipt_mint_token' ) ) {
			return mbp_portal_niptonline_resend_ok();
		}
		$token = mbp_portal_nipt_mint_token( $target );
		$link  = untrailingslashit( mbp_portal_get_patient_portal_base_url( $target ) )
			. '/nipt-process/?token=' . $token;
	}

	$onum = $target->get_order_number();

	mbp_portal_send_patient_mail(
		$target,
		$target->get_billing_email(),
		'Din länk till patientportalen',
		'<p>Hej,</p><p>Här är din personliga länk till patientportalen för order #' . esc_html( $onum ) . '. '
			. 'Där fyller du i hälsodeklarationen, rapporterar provtagningstid, skriver till din ansvariga läkare och hämtar ditt provsvar.</p>',
		'Till min NIPT-undersökning',
		$link,
		'<p>Spara gärna det här mejlet – du använder samma länk genom hela undersökningen. '
			. 'Om du inte har begärt den här länken kan du bortse från mejlet.</p>',
		'Din länk till patientportalen – order #' . $onum,
		'Din länk till patientportalen – order #' . $onum,
		'resend_link'
	);

	if ( function_exists( 'mbp_portal_insert_order_event' ) ) {
		mbp_portal_insert_order_event( $target->get_id(), 'nipt_link_resent' );
	}
	$target->add_order_note( 'Patienten begärde processlänken på nytt via /patientportalen/ – länken mejlades till beställningsadressen.' );

	return mbp_portal_niptonline_resend_ok();
}

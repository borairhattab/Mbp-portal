<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/*
 * Returetikett för norska patienter som valt en egen klinik (Strömstad).
 *
 * Kitet ligger på lager hos kliniken, så ordern behöver ingen utgående försändelse. Däremot behövs en
 * returetikett: PostNord Return (tjänst 24) med Galenius Health AB som avsändare och Life Genomics AB som
 * mottagare, fakturerad Life Genomics (kundnumret i inställningarna). Bokningen går via den manuella
 * fraktsedelns kod (mbp_pnx_book_manual) så att allt hamnar i Paket på väg, kopplat till ordern, med
 * samma dubbelbokningsskydd, ordernotering och logg. Inga patientuppgifter skickas till PostNord.
 */

/** Norsk order med vald egen klinik (kit på lager)? Då visas returetikett-knappen. */
function mbp_pn_clinic_return_eligible( WC_Order $order ): bool {
	if ( function_exists( 'mbp_portal_order_market' ) && mbp_portal_order_market( $order ) !== 'NO' ) return false;
	$cid = (int) $order->get_meta( '_mbp_clinic_id' );
	if ( $cid <= 0 ) return false;
	$clinic = function_exists( 'mbp_clinic_get' ) ? mbp_clinic_get( $cid ) : null;
	return is_array( $clinic ) && (string) ( $clinic['type'] ?? '' ) === 'own';
}

/** Varför en returetikett inte kan skapas för ordern, eller null om det går. */
function mbp_pn_clinic_return_reason( WC_Order $order ): ?string {
	$s = mbp_pn_settings();
	if ( empty( $s['enabled'] ) ) return 'PostNord-API är avstängt i inställningarna.';
	if ( mbp_pn_key() === '' ) return 'PostNord-nyckel saknas.';
	if ( ! mbp_pn_clinic_return_eligible( $order ) ) return 'Returetikett via API gäller bara norska ordrar med vald egen klinik.';
	if ( $order->get_meta( '_mbp_pv_data_deleted_at' ) || $order->get_meta( '_mbp_giddir_moved_at' ) ) return 'Ordern är överförd/raderad.';
	if ( in_array( $order->get_status(), [ 'cancelled', 'refunded', 'failed' ], true ) ) return 'Ordern är avbruten eller återbetald.';
	$rs = $s['returnSender'] ?? [];
	if ( trim( (string) ( $rs['name'] ?? '' ) ) === '' || trim( (string) ( $rs['street'] ?? '' ) ) === '' || ! preg_match( '/^\d{5}$/', (string) ( $rs['postcode'] ?? '' ) ) || trim( (string) ( $rs['city'] ?? '' ) ) === '' ) {
		return 'Avsändaren för returen (Galenius Health AB) är ofullständig i inställningarna.';
	}
	return null;
}

function mbp_pn_clinic_return_state( WC_Order $order ): array {
	$s      = mbp_pn_settings();
	$reason = mbp_pn_clinic_return_reason( $order );
	$list   = json_decode( (string) $order->get_meta( '_mbp_pn_clinic_returns' ), true );
	$list   = is_array( $list ) ? $list : [];
	return [
		'eligible' => mbp_pn_clinic_return_eligible( $order ),
		'canBook'  => $reason === null,
		'reason'   => $reason,
		'env'      => $s['env'],
		'sender'   => (string) ( $s['returnSender']['name'] ?? '' ),
		'count'    => count( $list ),
		'last'     => $list ? $list[0] : null,   // { trackingId, shipmentId, bookedAt, bookedBy }, nyast först
	];
}

/**
 * Bokar en returetikett för ordern. Redan skapad etikett ger fel om inte $again är satt (då skapas en extra, t.ex. om
 * den första tappats bort; varje etikett kostar bara när den används, men dubbletter ska vara ett medvetet val).
 */
function mbp_pn_book_clinic_return( int $order_id, array $operator, bool $again = false ) {
	if ( ! mbp_pn_lock( $order_id + 200000000 ) ) {
		return new WP_Error( 'mbp_pn_busy', 'En bokning för ordern pågår redan. Vänta en stund.', [ 'status' => 409 ] );
	}
	try {
		$order = wc_get_order( $order_id );
		if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
		$reason = mbp_pn_clinic_return_reason( $order );
		if ( $reason !== null ) return new WP_Error( 'mbp_pn_not_allowed', $reason, [ 'status' => 409 ] );
		$st = mbp_pn_clinic_return_state( $order );
		if ( $st['count'] > 0 && ! $again ) {
			return new WP_Error( 'mbp_pn_exists', 'Det finns redan en returetikett för ordern (' . ( $st['last']['trackingId'] ?? '' ) . '). Bekräfta om du vill skapa en till.', [ 'status' => 409 ] );
		}
		$s  = mbp_pn_settings();
		$rs = $s['returnSender'];
		$res = mbp_pnx_book_manual( [
			'mode'        => 'return',
			'delivery'    => 'label',
			'name'        => (string) $rs['name'],
			'address1'    => (string) $rs['street'],
			'postcode'    => (string) $rs['postcode'],
			'city'        => (string) $rs['city'],
			'note'        => 'Retur från klinik, norsk patient (avsändare Galenius Health AB)',
			'orderNumber' => (string) $order->get_id(),
			'requestId'   => 'clret-' . $order->get_id() . '-' . wp_generate_password( 10, false ),
		], $operator );
		if ( is_wp_error( $res ) ) return $res;
		$row = $res['rows'][0] ?? null;
		if ( ! $row ) return new WP_Error( 'mbp_pn_no_labels', 'PostNord skapade ingen etikett. Kontrollera i PostNords portal.', [ 'status' => 502 ] );

		$order = wc_get_order( $order_id );
		$list  = json_decode( (string) $order->get_meta( '_mbp_pn_clinic_returns' ), true );
		$list  = is_array( $list ) ? $list : [];
		array_unshift( $list, [
			'trackingId' => (string) ( $row['trackingId'] ?? '' ),
			'shipmentId' => (int) ( $row['id'] ?? 0 ),
			'bookedAt'   => current_time( 'mysql' ),
			'bookedBy'   => (string) $operator['name'],
		] );
		$order->update_meta_data( '_mbp_pn_clinic_returns', wp_json_encode( $list ) );
		$order->save();
		return mbp_pn_clinic_return_state( wc_get_order( $order_id ) );
	} finally {
		mbp_pn_unlock( $order_id + 200000000 );
	}
}

/* ------------------------------------------------------------------ REST-rutter */

function mbp_pn_clinic_return_routes(): void {
	register_rest_route( 'mbp/v1', '/orders/(?P<id>\d+)/postnord/clinic-return', [
		[ 'methods' => 'GET',  'callback' => 'mbp_pn_route_clinic_return_state', 'permission_callback' => 'mbp_portal_auth_required' ],
		[ 'methods' => 'POST', 'callback' => 'mbp_pn_route_clinic_return_book',  'permission_callback' => 'mbp_portal_auth_required' ],
	] );
}
add_action( 'rest_api_init', 'mbp_pn_clinic_return_routes' );

function mbp_pn_route_clinic_return_state( WP_REST_Request $req ) {
	$o = wc_get_order( (int) $req['id'] );
	if ( ! $o || is_a( $o, 'WC_Order_Refund' ) ) return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
	return rest_ensure_response( mbp_pn_clinic_return_state( $o ) );
}

function mbp_pn_route_clinic_return_book( WP_REST_Request $req ) {
	if ( ! rest_sanitize_boolean( $req->get_param( 'confirm' ) ) ) return new WP_Error( 'mbp_pn_confirm', 'Bekräftelse saknas.', [ 'status' => 400 ] );
	$operator = mbp_portal_get_current_user();
	if ( ! is_array( $operator ) ) return new WP_Error( 'mbp_unauthorized', 'Inte inloggad.', [ 'status' => 401 ] );
	$r = mbp_pn_book_clinic_return( (int) $req['id'], $operator, rest_sanitize_boolean( $req->get_param( 'again' ) ) );
	return is_wp_error( $r ) ? $r : rest_ensure_response( $r );
}

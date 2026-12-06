<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/*
 * Patientens paketkort ("Ditt test-kit" / "Följ ditt blodprovs väg till labbet").
 *
 * Läser bara de rader som bakgrundsjobbet i postnord-shipments.php redan sparat (tabellen mbp_pn_shipments).
 * Patientens besök anropar ALDRIG PostNord (flera patienter som laddar om sidan skulle ge 429). Statusen är
 * därför högst ett par kvartar gammal, vilket kortet säger.
 *
 * Kit och retur visas aldrig samtidigt:
 *   - utgående kit ej levererat hos PostNord  -> kortet "Ditt test-kit"
 *   - utgående kit levererat                  -> kortet "Följ ditt blodprovs väg till labbet"
 *     (väntläge utan status tills PostNord registrerat returen, sedan förlopp Inlämnat / På väg / Framme)
 *
 * Bara fas, tider, PostNords egna händelsetexter och spårningslänk lämnar servern. Inga namn, adresser eller
 * kundnummer. Okänd status visar PostNords egen text, aldrig en gissning. Stopp/fel visas som gul ruta.
 */

/** Patientsäker tolkning av två sparade rader (utgående + retur). Ren funktion, inget WordPress-anrop. */
function mbp_pnp_build( ?array $out, ?array $ret ): ?array {
	if ( ! $out ) return null;

	$problem = defined( 'MBP_PNX_PROBLEM' ) ? MBP_PNX_PROBLEM : [ 'STOPPED', 'RETURNED', 'EXCEPTION', 'DELIVERY_FAILED', 'DELIVERY_REFUSED', 'DELIVERY_IMPOSSIBLE' ];
	$out_delivered = (string) ( $out['status'] ?? '' ) === 'DELIVERED';

	// Kit ej levererat -> kit-kortet. Retur visas inte.
	if ( ! $out_delivered ) {
		return mbp_pnp_card( 'kit', $out, [ 'Skickat', 'På väg', 'Levererat' ], $problem );
	}

	// Kit levererat -> retur-kortet. Utan registrerad retur finns inget att följa (äldre order).
	if ( ! $ret ) return null;
	$status = (string) ( $ret['status'] ?? '' );
	if ( ( $status === '' || $status === 'INFORMED' ) && empty( $ret['handed_in_at'] ) ) {
		return [
			'phase' => 'return', 'wait' => true, 'steps' => [], 'now' => -1, 'ok' => false, 'warn' => false,
			'head' => '', 'body' => '', 'whenPrefix' => '', 'whenAt' => null, 'events' => [], 'trackUrl' => null,
		];
	}
	return mbp_pnp_card( 'return', $ret, [ 'Inlämnat', 'På väg', 'Framme' ], $problem );
}

/** Ett kort för en försändelse. $kind = 'kit' | 'return'. */
function mbp_pnp_card( string $kind, array $r, array $steps, array $problem ): array {
	$status = (string) ( $r['status'] ?? '' );
	$handed = ! empty( $r['handed_in_at'] );
	$card   = [
		'phase' => $kind, 'wait' => false, 'steps' => $steps, 'now' => 0, 'ok' => false, 'warn' => false,
		'head' => '', 'body' => '', 'whenPrefix' => '', 'whenAt' => null,
		'events' => mbp_pnp_events( $r ),
		'trackUrl' => 'https://tracking.postnord.com/se/?id=' . rawurlencode( (string) $r['tracking_id'] ),
	];
	$last = ! empty( $r['last_event_at'] ) ? mbp_pnp_iso( $r['last_event_at'] ) : null;

	if ( in_array( $status, $problem, true ) ) {
		$card['now']  = 1;
		$card['warn'] = true;
		$card['head'] = 'Vi kollar upp det här';
		$card['body'] = 'PostNord har rapporterat ett stopp för paketet. Du behöver inte göra något just nu. Vi hör av oss, och du kan alltid skriva till oss under Meddelanden.';
		$card['whenPrefix'] = 'Senast';
		$card['whenAt']     = $last;
		return $card;
	}

	if ( $kind === 'kit' ) {
		if ( $status === '' || $status === 'INFORMED' ) {
			$card['now']  = 0;
			$card['head'] = 'Kitet är på väg till PostNord';
			$card['body'] = 'Så snart PostNord har tagit emot det visas här var det är. Du får också ett SMS från PostNord.';
			$card['whenPrefix'] = 'Beställt';
			$card['whenAt']     = mbp_pnp_iso( $r['booked_at'] ?? '' );
		} elseif ( $status === 'EN_ROUTE' ) {
			$card['now']  = 1;
			$card['head'] = 'På väg till dig';
			$card['body'] = 'Kitet har lämnats till PostNord och är på väg. Du får ett SMS från PostNord när det är framme.';
			$card['whenPrefix'] = 'Senast';
			$card['whenAt']     = $last;
		} elseif ( $status === 'AVAILABLE_FOR_DELIVERY' ) {
			$card['now']  = 1;
			$card['head'] = 'Snart framme';
			$card['body'] = 'Kitet är nära dig. Det lämnas oftast vid din dörr, ibland hos ett ombud. PostNords SMS visar vad som gäller för ditt kit.';
			$card['whenPrefix'] = 'Senast';
			$card['whenAt']     = $last;
		} else {
			return mbp_pnp_unknown( $card, $r, $handed, $last );
		}
		return $card;
	}

	// retur
	if ( $status === 'EN_ROUTE' ) {
		$card['now']  = 1;
		$card['head'] = 'Provet är på väg till labbet';
		$card['body'] = 'PostNord har tagit emot ditt paket. Här ser du när det är framme.';
		$card['whenPrefix'] = 'Senast';
		$card['whenAt']     = $last;
	} elseif ( $status === 'AVAILABLE_FOR_DELIVERY' ) {
		$card['now']  = 1;
		$card['head'] = 'Under hantering';
		$card['body'] = 'PostNord hanterar paketet på väg till labbet.';
		$card['whenPrefix'] = 'Senast';
		$card['whenAt']     = $last;
	} elseif ( $status === 'DELIVERED' ) {
		$card['now']  = 2;
		$card['ok']   = true;
		$card['head'] = 'Framme hos Life Genomics';
		$card['body'] = 'Ditt prov har kommit fram. Nästa steg är att labbet analyserar det.';
		$card['whenPrefix'] = 'Levererat';
		$card['whenAt']     = mbp_pnp_iso( $r['delivered_at'] ?? '' ) ?: $last;
	} else {
		return mbp_pnp_unknown( $card, $r, $handed, $last );
	}
	return $card;
}

/** Okänd status: PostNords egen text ordagrant (aldrig en gissning). */
function mbp_pnp_unknown( array $card, array $r, bool $handed, ?string $last ): array {
	$header = trim( (string) ( $r['status_header'] ?? '' ) );
	$card['now']  = $handed ? 1 : 0;
	$card['head'] = $header !== '' ? $header : 'Status från PostNord';
	$card['body'] = '';
	$card['whenPrefix'] = 'Senast';
	$card['whenAt']     = $last;
	return $card;
}

/** 'Y-m-d H:i:s' (svensk lokal tid från PostNord) -> 'Y-m-dTH:i:s' som webbläsare tolkar likadant överallt. */
function mbp_pnp_iso( $dt ): ?string {
	$dt = trim( (string) $dt );
	if ( $dt === '' || ! strtotime( $dt ) ) return null;
	return str_replace( ' ', 'T', substr( $dt, 0, 19 ) );
}

/** PostNords händelser, nyast först. Tid + text (+ ort). Bara fält som är säkra att visa för patienten. */
function mbp_pnp_events( array $r ): array {
	$ev  = json_decode( (string) ( $r['events_json'] ?? '' ), true );
	$out = [];
	foreach ( is_array( $ev ) ? $ev : [] as $e ) {
		if ( ! is_array( $e ) || empty( $e['t'] ) ) continue;
		$text = trim( (string) ( $e['text'] ?? '' ) );
		if ( $text === '' ) continue;
		$place = trim( (string) ( $e['place'] ?? '' ) );
		$at    = mbp_pnp_iso( str_replace( 'T', ' ', substr( (string) $e['t'], 0, 19 ) ) );
		if ( ! $at ) continue;
		$out[] = [ 'at' => $at, 'text' => $text . ( $place !== '' ? ', ' . $place : '' ) ];
		if ( count( $out ) >= 12 ) break;
	}
	return $out;
}

/** Paketkortet för en order, eller null. Läser bara sparade rader. */
function mbp_pnp_for_order( WC_Order $order ): ?array {
	if ( ! function_exists( 'mbp_pnx_table' ) || ! function_exists( 'mbp_pn_settings' ) ) return null;
	$s = mbp_pn_settings();
	if ( empty( $s['enabled'] ) ) return null;
	mbp_pnx_ensure_table();
	global $wpdb;
	$t   = mbp_pnx_table();
	$oid = $order->get_id();
	$out = $wpdb->get_row( $wpdb->prepare(
		"SELECT * FROM {$t} WHERE order_id = %d AND dir = 'out' AND env = %s ORDER BY booked_at DESC, id DESC LIMIT 1",
		$oid, $s['env']
	), ARRAY_A );
	if ( ! $out ) return null;
	$ret = null;
	if ( (string) $out['group_id'] !== '' ) {
		$ret = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$t} WHERE order_id = %d AND dir = 'in' AND env = %s AND group_id = %s ORDER BY id DESC LIMIT 1",
			$oid, $s['env'], $out['group_id']
		), ARRAY_A );
	}
	if ( ! $ret ) {
		$ret = $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$t} WHERE order_id = %d AND dir = 'in' AND env = %s AND booked_at >= %s ORDER BY booked_at DESC, id DESC LIMIT 1",
			$oid, $s['env'], $out['booked_at']
		), ARRAY_A );
	}
	return mbp_pnp_build( $out, $ret ?: null );
}

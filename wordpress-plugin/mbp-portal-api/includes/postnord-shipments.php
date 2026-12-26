<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/*
 * Paketlistan ("Paket på väg") och manuella PostNord-fraktsedlar. Bygger på postnord.php.
 *
 *  - Tabell mbp_pn_shipments: EN rad per försändelse (utgående "out" eller retur "in"), från order eller manuell.
 *    Ordrar lagrar inga personuppgifter här (namnet hämtas från ordern vid visning). Manuella rader lagrar namn,
 *    adress, telefon, e-post och etikett, och rensas automatiskt N dagar efter leverans (inställning, standard 30).
 *  - Status hämtas i bakgrunden (WP-cron var 15:e minut, bara för ej levererade) och sparas, så att listorna
 *    öppnas direkt och går att sortera. PostNord kan bara svara på en försändelse per anrop.
 *  - Manuell fraktsedel: kit + retur (som order), eller bara retur. Bara retur kan levereras som utskriven
 *    etikett eller som QR-kod som PostNord skickar till kunden via SMS och e-post (Mypack Return Drop Off).
 */

const MBP_PNX_DB_OPT = 'mbp_pnx_db_version';

function mbp_pnx_table(): string {
	global $wpdb;
	return $wpdb->prefix . 'mbp_pn_shipments';
}

/* ------------------------------------------------------------------ tabell */

function mbp_pnx_ensure_table(): void {
	if ( get_option( MBP_PNX_DB_OPT ) === '1' ) return;
	global $wpdb;
	$t       = mbp_pnx_table();
	$charset = $wpdb->get_charset_collate();
	$sql = "CREATE TABLE {$t} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		dir VARCHAR(3) NOT NULL,
		tracking_id VARCHAR(40) NOT NULL,
		env VARCHAR(8) NOT NULL DEFAULT 'prod',
		source VARCHAR(8) NOT NULL DEFAULT 'order',
		kind VARCHAR(8) NOT NULL DEFAULT 'label',
		order_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
		group_id VARCHAR(48) NOT NULL DEFAULT '',
		service VARCHAR(8) NOT NULL DEFAULT '',
		booked_at DATETIME NOT NULL,
		booked_by VARCHAR(100) NOT NULL DEFAULT '',
		party_name VARCHAR(120) NOT NULL DEFAULT '',
		party_enc LONGTEXT NULL,
		note VARCHAR(255) NOT NULL DEFAULT '',
		label_b64 LONGTEXT NULL,
		qr_b64 MEDIUMTEXT NULL,
		qr_code VARCHAR(32) NOT NULL DEFAULT '',
		qr_sent VARCHAR(16) NOT NULL DEFAULT '',
		status VARCHAR(32) NOT NULL DEFAULT '',
		status_header VARCHAR(120) NOT NULL DEFAULT '',
		last_event_at DATETIME NULL,
		last_event_place VARCHAR(80) NOT NULL DEFAULT '',
		last_event_text VARCHAR(255) NOT NULL DEFAULT '',
		handed_in_at DATETIME NULL,
		eta DATETIME NULL,
		delivered_at DATETIME NULL,
		events_json MEDIUMTEXT NULL,
		synced_at DATETIME NULL,
		sync_error VARCHAR(190) NOT NULL DEFAULT '',
		is_final TINYINT(1) NOT NULL DEFAULT 0,
		purged_at DATETIME NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY uniq_track (tracking_id, env),
		KEY order_id (order_id),
		KEY dir_final (dir, is_final),
		KEY group_id (group_id)
	) {$charset};";
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );
	if ( $wpdb->get_var( "SHOW TABLES LIKE '{$t}'" ) === $t ) {
		update_option( MBP_PNX_DB_OPT, '1', false );
		mbp_pnx_backfill();
	}
}
add_action( 'init', 'mbp_pnx_ensure_table', 20 );

/** Lägger in en rad om försändelsen inte redan finns. Returnerar radens id. */
function mbp_pnx_insert( array $r ): int {
	global $wpdb;
	$t = mbp_pnx_table();
	$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE tracking_id = %s AND env = %s", $r['tracking_id'], $r['env'] ?? 'prod' ) );
	if ( $exists ) return (int) $exists;
	$r = array_merge( [
		'env' => 'prod', 'source' => 'order', 'kind' => 'label', 'order_id' => 0, 'group_id' => '', 'service' => '',
		'booked_at' => current_time( 'mysql' ), 'booked_by' => '',
	], $r );
	$wpdb->insert( $t, $r );
	return (int) $wpdb->insert_id;
}

/** Order bokad via API: lägg in utgående och retur i paketlistan. */
function mbp_pnx_register_order_booking( WC_Order $order, array $found, array $s, array $operator, string $booking_id ): void {
	mbp_pnx_ensure_table();
	foreach ( [ 'out' => [ 'out', $s['serviceOut'] ], 'ret' => [ 'in', $s['serviceRet'] ] ] as $k => $def ) {
		if ( empty( $found[ $k ] ) ) continue;
		mbp_pnx_insert( [
			'dir' => $def[0], 'tracking_id' => $found[ $k ]['id'], 'env' => $s['env'], 'source' => 'order',
			'order_id' => $order->get_id(), 'group_id' => $booking_id, 'service' => $def[1],
			'booked_by' => (string) ( $operator['name'] ?? '' ),
		] );
	}
}

/** Engångskörning när tabellen skapas: ta med försändelser som redan bokats på ordrar (inkl. arkiverade vid nytt kit). */
function mbp_pnx_backfill(): void {
	if ( ! function_exists( 'wc_get_orders' ) ) return;
	$s = mbp_pn_settings();
	$ids = [];
	foreach ( [ '_mbp_pn_out_id', '_mbp_pn_ret_id', '_mbp_pn_history' ] as $mk ) {
		$found = wc_get_orders( [ 'limit' => -1, 'return' => 'ids', 'meta_key' => $mk, 'meta_compare' => 'EXISTS' ] );
		$ids = array_merge( $ids, (array) $found );
	}
	foreach ( array_unique( $ids ) as $oid ) {
		$o = wc_get_order( $oid );
		if ( ! $o ) continue;
		$env = (string) $o->get_meta( '_mbp_pn_env' ) ?: $s['env'];
		$at  = (string) $o->get_meta( '_mbp_pn_booked_at' ) ?: current_time( 'mysql' );
		$by  = (string) $o->get_meta( '_mbp_pn_booked_by' );
		$bk  = (string) $o->get_meta( '_mbp_pn_booking_id' );
		foreach ( [ 'out' => [ 'out', $s['serviceOut'] ], 'ret' => [ 'in', $s['serviceRet'] ] ] as $k => $def ) {
			$id = (string) $o->get_meta( '_mbp_pn_' . $k . '_id' );
			if ( $id !== '' ) mbp_pnx_insert( [ 'dir' => $def[0], 'tracking_id' => $id, 'env' => $env, 'order_id' => $oid, 'group_id' => $bk, 'service' => $def[1], 'booked_at' => $at, 'booked_by' => $by ] );
		}
		$hist = json_decode( (string) $o->get_meta( '_mbp_pn_history' ), true );
		foreach ( is_array( $hist ) ? $hist : [] as $h ) {
			foreach ( [ 'outId' => [ 'out', $s['serviceOut'] ], 'retId' => [ 'in', $s['serviceRet'] ] ] as $hk => $def ) {
				if ( ! empty( $h[ $hk ] ) ) mbp_pnx_insert( [ 'dir' => $def[0], 'tracking_id' => (string) $h[ $hk ], 'env' => $env, 'order_id' => $oid, 'service' => $def[1], 'booked_at' => (string) ( $h['bookedAt'] ?? $at ) ?: $at, 'booked_by' => (string) ( $h['bookedBy'] ?? '' ) ] );
			}
		}
	}
}

/* ----------------------------------------------------------- statusuppdatering */

function mbp_pnx_dt( $iso ): ?string {
	$iso = trim( (string) $iso );
	if ( $iso === '' || ! strtotime( $iso ) ) return null;
	return str_replace( 'T', ' ', substr( $iso, 0, 19 ) );   // PostNords tider är redan svensk lokal tid
}

/** Fält att spara ur ett spårningssvar (mbp_pn_track). */
function mbp_pnx_fields_from_track( array $t ): array {
	$events = array_values( array_filter( (array) ( $t['events'] ?? [] ), 'is_array' ) );   // nyast först
	$status = (string) ( $t['status'] ?? '' );
	$last   = $events[0] ?? null;
	$handed = null;
	foreach ( array_reverse( $events ) as $e ) {
		if ( ( $e['status'] ?? '' ) !== 'INFORMED' && ! empty( $e['t'] ) ) { $handed = mbp_pnx_dt( $e['t'] ); break; }
	}
	$delivered = null;
	if ( $status === 'DELIVERED' ) {
		foreach ( $events as $e ) { if ( ( $e['status'] ?? '' ) === 'DELIVERED' && ! empty( $e['t'] ) ) { $delivered = mbp_pnx_dt( $e['t'] ); break; } }
		if ( ! $delivered && $last ) $delivered = mbp_pnx_dt( $last['t'] ?? '' );
	}
	$eta = null;
	if ( ! empty( $t['eta'] ) && strtotime( (string) $t['eta'] ) ) $eta = str_replace( 'T', ' ', substr( (string) $t['eta'], 0, 19 ) );
	return [
		'status'           => mbp_pn_clean_str( $status, 32 ),
		'status_header'    => mbp_pn_clean_str( $t['header'] ?? '', 120 ),
		'last_event_at'    => $last ? mbp_pnx_dt( $last['t'] ?? '' ) : null,
		'last_event_place' => $last ? mbp_pn_clean_str( $last['place'] ?? '', 80 ) : '',
		'last_event_text'  => $last ? mbp_pn_clean_str( $last['text'] ?? '', 255 ) : '',
		'handed_in_at'     => $handed,
		'eta'              => $eta,
		'delivered_at'     => $delivered,
		'events_json'      => wp_json_encode( array_slice( $events, 0, 25 ) ),
		'synced_at'        => current_time( 'mysql' ),
		'sync_error'       => '',
		'is_final'         => in_array( $status, [ 'DELIVERED', 'RETURNED' ], true ) ? 1 : 0,
	];
}

/**
 * Hämtar status från PostNord för ej levererade försändelser (äldst uppdaterade först) och sparar den.
 * $only_id = bara den raden. Stannar efter ca 20 sekunder.
 */
function mbp_pnx_sync( int $limit = 25, ?int $only_id = null ): array {
	mbp_pnx_ensure_table();
	$s = mbp_pn_settings();
	if ( empty( $s['enabled'] ) || mbp_pn_key() === '' ) return [ 'skipped' => true, 'updated' => 0, 'errors' => 0 ];
	global $wpdb;
	$t = mbp_pnx_table();
	if ( $only_id ) {
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, tracking_id FROM {$t} WHERE id = %d AND env = %s", $only_id, $s['env'] ), ARRAY_A );
	} else {
		$cut  = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - 60 * DAY_IN_SECONDS );
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT id, tracking_id FROM {$t} WHERE is_final = 0 AND env = %s AND booked_at > %s ORDER BY (synced_at IS NULL) DESC, synced_at ASC LIMIT %d",
			$s['env'], $cut, $limit
		), ARRAY_A );
	}
	$updated = 0; $errors = 0; $t0 = time();
	foreach ( (array) $rows as $r ) {
		if ( time() - $t0 > 20 ) break;
		$tr = mbp_pn_track( (string) $r['tracking_id'], true );
		if ( is_wp_error( $tr ) ) {
			$errors++;
			$wpdb->update( $t, [ 'synced_at' => current_time( 'mysql' ), 'sync_error' => mbp_pn_clean_str( $tr->get_error_message(), 190 ) ], [ 'id' => (int) $r['id'] ] );
			continue;
		}
		if ( empty( $tr['found'] ) ) {
			$wpdb->update( $t, [ 'synced_at' => current_time( 'mysql' ), 'sync_error' => '' ], [ 'id' => (int) $r['id'] ] );
			$updated++;
			continue;
		}
		$wpdb->update( $t, mbp_pnx_fields_from_track( $tr ), [ 'id' => (int) $r['id'] ] );
		$updated++;
	}
	update_option( 'mbp_pnx_last_sync', time(), false );
	return [ 'skipped' => false, 'updated' => $updated, 'errors' => $errors ];
}

add_filter( 'cron_schedules', static function ( $s ) {
	$s['mbp_15min'] = [ 'interval' => 900, 'display' => 'Var 15:e minut (MBP)' ];
	return $s;
} );
add_action( 'init', static function () {
	if ( ! wp_next_scheduled( 'mbp_pnx_sync_cron' ) ) wp_schedule_event( time() + 120, 'mbp_15min', 'mbp_pnx_sync_cron' );
	if ( ! wp_next_scheduled( 'mbp_pnx_purge_cron' ) ) wp_schedule_event( time() + 3600, 'daily', 'mbp_pnx_purge_cron' );
} );
add_action( 'mbp_pnx_sync_cron', static function () { mbp_pnx_sync( 25 ); } );
add_action( 'mbp_pnx_purge_cron', 'mbp_pnx_purge' );

/** Listan öppnas: om statusen är äldre än 10 minuter, be cron uppdatera i bakgrunden (blockerar inte svaret). */
function mbp_pnx_maybe_kick(): void {
	if ( time() - (int) get_option( 'mbp_pnx_last_kick', 0 ) < 600 ) return;
	update_option( 'mbp_pnx_last_kick', time(), false );
	wp_schedule_single_event( time(), 'mbp_pnx_sync_cron' );
	if ( function_exists( 'spawn_cron' ) ) spawn_cron();
}

/* ------------------------------------------------------------------- radering */

/** Rensar kunduppgifter, etiketter och QR på manuella rader N dagar efter leverans (försändelse-ID och status finns kvar). */
function mbp_pnx_purge(): int {
	mbp_pnx_ensure_table();
	global $wpdb;
	$t    = mbp_pnx_table();
	$days = max( 7, (int) mbp_pn_settings()['retentionDays'] );
	$cut  = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - $days * DAY_IN_SECONDS );
	$cut2 = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - 90 * DAY_IN_SECONDS );
	$n = $wpdb->query( $wpdb->prepare(
		"UPDATE {$t} SET party_name = '', party_enc = NULL, note = '', label_b64 = NULL, qr_b64 = NULL, qr_code = '', purged_at = %s
		 WHERE source = 'manual' AND purged_at IS NULL
		   AND ( ( is_final = 1 AND COALESCE(delivered_at, last_event_at, booked_at) < %s ) OR booked_at < %s )",
		current_time( 'mysql' ), $cut, $cut2
	) );
	return (int) $n;
}

/* ---------------------------------------------------------------------- lista */

const MBP_PNX_PROBLEM = [ 'STOPPED', 'RETURNED', 'EXCEPTION', 'DELIVERY_FAILED', 'DELIVERY_REFUSED', 'DELIVERY_IMPOSSIBLE' ];

function mbp_pnx_order_visible( ?WC_Order $o ): bool {
	return $o && ! is_a( $o, 'WC_Order_Refund' ) && ! $o->get_meta( '_mbp_pv_data_deleted_at' ) && ! $o->get_meta( '_mbp_giddir_moved_at' );
}

function mbp_pnx_public_row( array $r, array $ctx, bool $with_events = false ): array {
	$now  = current_time( 'timestamp' );
	$oid  = (int) $r['order_id'];
	$name = '';
	$onr  = '';
	if ( $oid ) {
		static $ocache = [];
		if ( ! array_key_exists( $oid, $ocache ) ) $ocache[ $oid ] = wc_get_order( $oid ) ?: null;
		$o = $ocache[ $oid ];
		if ( $o && ! is_a( $o, 'WC_Order_Refund' ) ) {
			$onr = (string) $o->get_order_number();
			if ( $r['source'] === 'order' && mbp_pnx_order_visible( $o ) ) $name = (string) mbp_portal_ship_to( $o )['name'];
		}
	}
	if ( $r['source'] === 'manual' ) $name = $r['purged_at'] ? '' : (string) $r['party_name'];

	$flags  = [];
	$is_reserve = mbp_pnx_is_reserve( (string) $r['note'] );
	$final  = (int) $r['is_final'] === 1;
	$booked = strtotime( (string) $r['booked_at'] ) ?: $now;
	$handed = $r['handed_in_at'] ? strtotime( (string) $r['handed_in_at'] ) : 0;
	if ( ! $final ) {
		if ( in_array( (string) $r['status'], MBP_PNX_PROBLEM, true ) ) $flags[] = 'problem';
		if ( $r['dir'] === 'out' && ! $handed && $now - $booked > (int) $ctx['s']['warnOutDays'] * DAY_IN_SECONDS ) $flags[] = 'late_out';
		if ( $r['dir'] === 'in' && ! $handed ) {
			$sib = $r['group_id'] !== '' ? ( $ctx['out_by_group'][ $r['group_id'] ] ?? null ) : null;
			$ref = $sib === null ? $booked : ( $sib ? strtotime( $sib ) : 0 );   // kitet ej levererat än: ingen varning
			if ( $ref && ! mbp_pnx_is_reserve( (string) $r['note'] ) && $now - $ref > (int) $ctx['s']['warnInDays'] * DAY_IN_SECONDS ) $flags[] = 'late_in';
		}
		if ( $handed && $r['last_event_at'] && $now - strtotime( (string) $r['last_event_at'] ) > 5 * DAY_IN_SECONDS ) $flags[] = 'stalled';
	}
	$row = [
		'id'            => (int) $r['id'],
		'dir'           => $r['dir'],
		'trackingId'    => $r['tracking_id'],
		'trackUrl'      => 'https://tracking.postnord.com/se/?id=' . rawurlencode( (string) $r['tracking_id'] ),
		'source'        => $r['source'],
		'kind'          => $r['kind'],
		'orderId'       => $oid ?: null,
		'orderNumber'   => $onr ?: null,
		'name'          => $name,
		'purged'        => (bool) $r['purged_at'],
		'note'          => mbp_pnx_is_reserve( (string) $r['note'] ) ? mbp_pnx_reserve_text( (string) $r['note'] ) : (string) $r['note'],
		'reserve'       => $is_reserve,
		'expiresAt'     => $is_reserve && ! $handed && ! $final ? mbp_pnx_reserve_expiry( (string) $r['booked_at'] ) : null,
		'bookedAt'      => $r['booked_at'],
		'bookedBy'      => $r['booked_by'],
		'status'        => $r['status'],
		'statusHeader'  => $r['status_header'],
		'lastEventAt'   => $r['last_event_at'],
		'lastEventPlace'=> $r['last_event_place'],
		'lastEventText' => $r['last_event_text'],
		'handedInAt'    => $r['handed_in_at'],
		'eta'           => $r['eta'],
		'deliveredAt'   => $r['delivered_at'],
		'syncedAt'      => $r['synced_at'],
		'syncError'     => $r['sync_error'] ?: null,
		'final'         => $final,
		'flags'         => $flags,
		'hasLabels'     => $r['source'] === 'manual' ? ( (string) $r['label_b64'] !== '' ) : null,
		'hasQr'         => (string) $r['qr_b64'] !== '',
		'qrSent'        => $r['qr_sent'] !== '' ? explode( ',', (string) $r['qr_sent'] ) : [],
		'env'           => $r['env'],
	];
	if ( $with_events ) $row['events'] = json_decode( (string) $r['events_json'], true ) ?: [];
	return $row;
}

function mbp_pnx_ctx( array $rows = [] ): array {
	global $wpdb;
	$t = mbp_pnx_table();
	$out = [];
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT group_id, delivered_at FROM {$t} WHERE dir = 'out' AND group_id <> '' AND env = %s", mbp_pn_settings()['env'] ), ARRAY_A ) as $g ) {
		$out[ $g['group_id'] ] = $g['delivered_at'] ?: 0;
	}
	return [ 's' => mbp_pn_settings(), 'orders' => [], 'out_by_group' => $out ];
}

function mbp_pnx_list( string $dir, string $scope, int $order_id = 0 ): array {
	mbp_pnx_ensure_table();
	global $wpdb;
	$t   = mbp_pnx_table();
	$env = mbp_pn_settings()['env'];
	$w   = [ $wpdb->prepare( 'env = %s', $env ) ];
	if ( in_array( $dir, [ 'out', 'in' ], true ) ) $w[] = $wpdb->prepare( 'dir = %s', $dir );
	if ( $order_id ) $w[] = $wpdb->prepare( 'order_id = %d', $order_id );
	$recent = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - 14 * DAY_IN_SECONDS );
	if ( $scope === 'active' ) $w[] = 'is_final = 0';
	elseif ( $scope === 'delivered' ) $w[] = $wpdb->prepare( 'is_final = 1 AND COALESCE(delivered_at, last_event_at, booked_at) > %s', $recent );
	elseif ( $order_id === 0 ) $w[] = $wpdb->prepare( '(is_final = 0 OR COALESCE(delivered_at, last_event_at, booked_at) > %s)', $recent );
	$rows = $wpdb->get_results( "SELECT * FROM {$t} WHERE " . implode( ' AND ', $w ) . ' ORDER BY booked_at DESC, id DESC LIMIT 500', ARRAY_A );
	$ctx  = mbp_pnx_ctx();
	return array_map( static fn( $r ) => mbp_pnx_public_row( $r, $ctx ), (array) $rows );
}

function mbp_pnx_summary(): array {
	$out = mbp_pnx_list( 'out', 'active' );
	$in  = mbp_pnx_list( 'in', 'active' );
	$flag = static fn( array $a ) => count( array_filter( $a, static fn( $r ) => ! empty( $r['flags'] ) ) );
	return [ 'out' => count( $out ), 'in' => count( $in ), 'flagged' => $flag( $out ) + $flag( $in ), 'flaggedOut' => $flag( $out ), 'flaggedIn' => $flag( $in ), 'lastSync' => (int) get_option( 'mbp_pnx_last_sync', 0 ) ];
}

function mbp_pnx_get( int $id ): ?array {
	global $wpdb;
	mbp_pnx_ensure_table();
	$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . mbp_pnx_table() . ' WHERE id = %d', $id ), ARRAY_A );
	return $r ?: null;
}

/* ------------------------------------------------------------ reservetiketter */

/*
 * Reservetiketter: returetiketter med Galenius Health AB som avsändare som bokas i förväg och läggs i en kartong med provkit
 * till kliniken. Varje bokning ger egna försändelsenummer, så de är unika. De är markerade i anteckningsfältet och
 * varnar aldrig för "retur ej inlämnad" (de ska ligga i väntan på en patient). En etikett är giltig i 2 månader hos PostNord
 * (ägaren 2026-12-21); oanvända etiketter debiteras inte. Giltighetstiden visas i listan.
 */
const MBP_PNX_RESERVE_TAG   = '[reserv]';
const MBP_PNX_RESERVE_VALID = '+2 months';

function mbp_pnx_is_reserve( string $note ): bool {
	return strncmp( $note, MBP_PNX_RESERVE_TAG, strlen( MBP_PNX_RESERVE_TAG ) ) === 0;
}

/** Anteckning med markering först (användarens text efter), högst 255 tecken. */
function mbp_pnx_reserve_note( string $note ): string {
	$note = trim( preg_replace( '/^' . preg_quote( MBP_PNX_RESERVE_TAG, '/' ) . '\s*/', '', $note ) );
	return mbp_pn_clean_str( MBP_PNX_RESERVE_TAG . ( $note !== '' ? ' ' . $note : '' ), 255 );
}

function mbp_pnx_reserve_text( string $note ): string {
	return trim( preg_replace( '/^' . preg_quote( MBP_PNX_RESERVE_TAG, '/' ) . '\s*/', '', $note ) );
}

/** Sista dag etiketten gäller (Y-m-d), räknat från bokningen. */
function mbp_pnx_reserve_expiry( string $booked_at ): ?string {
	$t = strtotime( $booked_at );
	return $t ? gmdate( 'Y-m-d', strtotime( MBP_PNX_RESERVE_VALID, $t ) ) : null;
}

/** Avsändaruppgifterna för en reservetikett (Galenius Health AB ur inställningarna). */
function mbp_pnx_reserve_party( array $s ): array {
	$rs = (array) ( $s['returnSender'] ?? [] );
	return [ 'name' => (string) ( $rs['name'] ?? '' ), 'address1' => (string) ( $rs['street'] ?? '' ), 'postcode' => (string) ( $rs['postcode'] ?? '' ), 'city' => (string) ( $rs['city'] ?? '' ) ];
}

/* ------------------------------------------------------------ manuell bokning */

function mbp_pnx_booking_error(): ?WP_Error {
	$s = mbp_pn_settings();
	if ( empty( $s['enabled'] ) ) return new WP_Error( 'mbp_pn_off', 'PostNord-API är avstängt i inställningarna.', [ 'status' => 409 ] );
	if ( mbp_pn_key() === '' ) return new WP_Error( 'mbp_pn_nokey', 'PostNord-nyckel saknas.', [ 'status' => 409 ] );
	return null;
}

/**
 * Skapar en manuell fraktsedel. $in: mode (pair|return), delivery (label|qr, bara retur), name, address1, address2,
 * postcode, city, phone, email, note, orderNumber (valfri koppling), requestId (skydd mot dubbelbokning).
 */
function mbp_pnx_book_manual( array $in, array $operator ) {
	$s = mbp_pn_settings();
	if ( $e = mbp_pnx_booking_error() ) return $e;

	$rid = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) ( $in['requestId'] ?? '' ) );
	if ( strlen( $rid ) < 8 ) return new WP_Error( 'mbp_pn_bad_request', 'Saknar begärans id.', [ 'status' => 400 ] );
	$cached = get_transient( 'mbp_pnx_req_' . md5( $rid ) );
	if ( is_array( $cached ) ) return $cached;
	$lockid = (int) sprintf( '%u', crc32( $rid ) ) + 100000000;
	if ( ! mbp_pn_lock( $lockid ) ) return new WP_Error( 'mbp_pn_busy', 'Bokningen pågår redan. Vänta en stund.', [ 'status' => 409 ] );

	try {
		$reserve  = ! empty( $in['reserve'] );
		if ( $reserve ) {
			// Reservetikett: alltid bara retur som utskriven etikett, avsändare Galenius Health AB ur inställningarna, ingen orderkoppling.
			if ( trim( (string) ( $in['orderNumber'] ?? '' ) ) !== '' ) return new WP_Error( 'mbp_pn_bad_request', 'En reservetikett kan inte kopplas till en order när den skapas.', [ 'status' => 400 ] );
			$in = array_merge( $in, mbp_pnx_reserve_party( $s ), [ 'mode' => 'return', 'delivery' => 'label', 'phone' => '', 'email' => '', 'address2' => '', 'note' => mbp_pnx_reserve_note( (string) ( $in['note'] ?? '' ) ) ] );
		}
		$mode     = ( $in['mode'] ?? '' ) === 'return' ? 'return' : 'pair';
		$delivery = ( $mode === 'return' && ( $in['delivery'] ?? '' ) === 'qr' ) ? 'qr' : 'label';

		$name = mbp_pn_clean_str( $in['name'] ?? '', 60 );
		$mail = trim( (string) ( $in['email'] ?? '' ) );
		$ph_raw = trim( (string) ( $in['phone'] ?? '' ) );
		$phone = $ph_raw !== '' && function_exists( 'mbp_tel_normalize' ) ? mbp_tel_normalize( $ph_raw, true ) : null;
		if ( $name === '' ) return new WP_Error( 'mbp_pn_no_name', 'Namn saknas.', [ 'status' => 422 ] );
		if ( $ph_raw !== '' && ! $phone ) return new WP_Error( 'mbp_pn_bad_phone', 'Telefonnumret ser inte giltigt ut.', [ 'status' => 422 ] );
		if ( $mail !== '' && ! is_email( $mail ) ) return new WP_Error( 'mbp_pn_bad_mail', 'E-postadressen ser inte giltig ut.', [ 'status' => 422 ] );
		if ( $delivery === 'qr' && ( ! $phone || $mail === '' ) ) {
			return new WP_Error( 'mbp_pn_qr_contact', 'För QR-kod behövs både mobilnummer och e-post, eftersom PostNord skickar koden som SMS och e-post.', [ 'status' => 422 ] );
		}

		$order = null;
		$onum  = trim( (string) ( $in['orderNumber'] ?? '' ) );
		if ( $onum !== '' ) {
			$order = ctype_digit( $onum ) ? wc_get_order( (int) $onum ) : null;
			if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) return new WP_Error( 'mbp_pn_no_order', 'Ordernumret hittades inte.', [ 'status' => 422 ] );
		}

		$t = [
			'name' => $name, 'address1' => mbp_pn_clean_str( $in['address1'] ?? '', 120 ), 'address2' => mbp_pn_clean_str( $in['address2'] ?? '', 120 ),
			'postcode' => (string) ( $in['postcode'] ?? '' ), 'city' => (string) ( $in['city'] ?? '' ), 'country' => 'SE',
			'phone' => $phone ?: '', 'email' => $mail,
		];
		$ref2 = $order ? 'Order ' . $order->get_order_number() : 'Manuell';
		$edi  = mbp_pn_build_edi_for( $t, $ref2, 'mbp-man', $s, $mode, $delivery === 'qr' );
		if ( is_wp_error( $edi ) ) return $edi;

		if ( $delivery === 'qr' ) {
			$res = mbp_pn_api( 'POST', '/rest/shipment/v3/returns/edi', [ 'emailQRcode' => 'true', 'smsQRcode' => 'true', 'locale' => 'sv' ], $edi );
		} else {
			$res = mbp_pn_api( 'POST', '/rest/shipment/v3/edi/labels/pdf', [ 'paperSize' => 'LABEL' ], $edi );
		}
		if ( is_wp_error( $res ) ) return $res;
		if ( $res['code'] >= 400 || ! is_array( $res['data'] ) ) {
			return new WP_Error( 'mbp_pn_rejected', 'PostNord avvisade bokningen: ' . mbp_pn_fault_text( $res['data'], $res['code'] ), [ 'status' => 502 ] );
		}
		$d = $res['data'];
		$booking_id = (string) ( $d['bookingResponse']['bookingId'] ?? '' );

		$found = [ 'out' => null, 'ret' => null ];
		$qr    = null;
		foreach ( (array) ( $d['labelPrintout'] ?? [] ) as $p ) {
			$pt   = $p['printout'] ?? [];
			$data = (string) ( $pt['data'] ?? '' );
			if ( ( $pt['type'] ?? '' ) === 'QRCODE' ) {
				$raw = $data !== '' ? base64_decode( $data, true ) : false;
				if ( $raw !== false && strncmp( $raw, "\x89PNG", 4 ) === 0 ) $qr = [ 'png' => $data, 'code' => mbp_pn_clean_str( $pt['dataValue'] ?? '', 32 ) ];
				continue;
			}
			$it   = $p['itemIds'][0] ?? [];
			$code = (string) ( $it['basicServiceCode'] ?? '' );
			$id   = (string) ( $it['itemIds'] ?? '' );
			$raw  = $data !== '' ? base64_decode( $data, true ) : false;
			$kind = $code === $s['serviceRet'] ? 'ret' : ( $code === $s['serviceOut'] ? 'out' : null );
			if ( $kind && $id !== '' && $raw !== false && strncmp( $raw, '%PDF', 4 ) === 0 && ( $it['status'] ?? 'OK' ) === 'OK' ) $found[ $kind ] = [ 'id' => $id, 'pdf' => $data ];
		}
		$item_ids = []; $return_id = '';
		foreach ( (array) ( $d['bookingResponse']['idInformation'] ?? [] ) as $info ) {
			if ( ( $info['status'] ?? 'OK' ) !== 'OK' ) continue;
			foreach ( (array) ( $info['ids'] ?? [] ) as $idrow ) {
				if ( ( $idrow['idType'] ?? '' ) === 'itemId' ) $item_ids[] = (string) $idrow['value'];
				if ( ( $idrow['idType'] ?? '' ) === 'returnId' ) $return_id = (string) $idrow['value'];
			}
		}
		if ( $delivery === 'qr' ) {
			if ( ! $item_ids || ! $qr ) return new WP_Error( 'mbp_pn_no_qr', 'PostNord skapade ingen QR-kod. Kontrollera i PostNords portal.', [ 'status' => 502 ] );
			$found['ret'] = [ 'id' => $item_ids[0], 'pdf' => '' ];
		} elseif ( ! $found['out'] && ! $found['ret'] ) {
			return new WP_Error( 'mbp_pn_no_labels', 'PostNord skapade inga etiketter. Kontrollera i PostNords portal.', [ 'status' => 502 ] );
		}

		$enc = function_exists( 'mbp_portal_encrypt_message' ) ? mbp_portal_encrypt_message( wp_json_encode( [
			'address1' => $t['address1'], 'address2' => $t['address2'], 'postcode' => preg_replace( '/\s+/', '', $t['postcode'] ), 'city' => $t['city'], 'phone' => $t['phone'], 'email' => $t['email'],
		] ) ) : null;
		$base = [
			'env' => $s['env'], 'source' => 'manual', 'order_id' => $order ? $order->get_id() : 0, 'group_id' => $booking_id,
			'booked_at' => current_time( 'mysql' ), 'booked_by' => (string) $operator['name'],
			'party_name' => $name, 'party_enc' => $enc, 'note' => mbp_pn_clean_str( $in['note'] ?? '', 255 ),
		];
		$ids = [];
		if ( $found['out'] ) $ids[] = mbp_pnx_insert( $base + [ 'dir' => 'out', 'tracking_id' => $found['out']['id'], 'service' => $s['serviceOut'], 'label_b64' => $found['out']['pdf'] ] );
		if ( $found['ret'] ) {
			$ids[] = mbp_pnx_insert( $base + [ 'dir' => 'in', 'tracking_id' => $found['ret']['id'], 'service' => $s['serviceRet'],
				'kind' => $delivery === 'qr' ? 'qr' : 'label', 'label_b64' => $found['ret']['pdf'] ?: null,
				'qr_b64' => $qr['png'] ?? null, 'qr_code' => $qr['code'] ?? $return_id, 'qr_sent' => $delivery === 'qr' ? 'sms,email' : '' ] );
		}
		$ids = array_values( array_filter( $ids ) );

		$partial = '';
		if ( $mode === 'pair' ) $partial = ( ! $found['out'] ? 'Utgående försändelse saknas.' : '' ) . ( ! $found['ret'] ? ' Returförsändelse saknas.' : '' );

		if ( $order ) {
			$order->add_order_note( sprintf(
				'Manuell PostNord-fraktsedel kopplad till ordern av %s (%s). %s%s%s',
				$operator['name'], $s['env'] === 'prod' ? 'skarp' : 'TEST',
				$found['out'] ? 'Utgående: ' . $found['out']['id'] . '. ' : '', $found['ret'] ? 'Retur: ' . $found['ret']['id'] . '.' : '',
				$delivery === 'qr' ? ' QR-kod skickad till kunden via SMS och e-post.' : ''
			), false );
		}
		if ( function_exists( 'mbp_portal_write_extended_log' ) ) mbp_portal_write_extended_log( 'POSTNORD-MANUELL', $order ? $order->get_id() : 0, $operator );

		$ctx  = mbp_pnx_ctx();
		$rows = [];
		foreach ( $ids as $rid_row ) { $row = mbp_pnx_get( $rid_row ); if ( $row ) $rows[] = mbp_pnx_public_row( $row, $ctx ); }
		if ( trim( $partial ) !== '' ) {
			return new WP_Error( 'mbp_pn_partial', 'PostNord skapade bara en del av bokningen: ' . trim( $partial ) . ' Kontrollera i PostNords portal.', [ 'status' => 502 ] );
		}
		$result = [ 'rows' => $rows, 'mode' => $mode, 'delivery' => $delivery, 'qr' => $qr ? [ 'png' => $qr['png'], 'code' => $qr['code'] ] : null, 'env' => $s['env'] ];
		set_transient( 'mbp_pnx_req_' . md5( $rid ), $result, 10 * MINUTE_IN_SECONDS );
		return $result;
	} finally {
		mbp_pn_unlock( $lockid );
	}
}

/* ------------------------------------------------------------------ REST-rutter */

function mbp_pnx_register_routes(): void {
	$ns   = 'mbp/v1';
	$auth = 'mbp_portal_auth_required';
	register_rest_route( $ns, '/shipments', [
		[ 'methods' => 'GET', 'callback' => 'mbp_pnx_route_list', 'permission_callback' => $auth ],
	] );
	register_rest_route( $ns, '/shipments/summary', [ 'methods' => 'GET', 'callback' => 'mbp_pnx_route_summary', 'permission_callback' => $auth ] );
	register_rest_route( $ns, '/shipments/refresh', [ 'methods' => 'POST', 'callback' => 'mbp_pnx_route_refresh', 'permission_callback' => $auth ] );
	register_rest_route( $ns, '/shipments/manual', [ 'methods' => 'POST', 'callback' => 'mbp_pnx_route_manual', 'permission_callback' => $auth ] );
	register_rest_route( $ns, '/shipments/(?P<id>\d+)', [
		[ 'methods' => 'GET', 'callback' => 'mbp_pnx_route_get', 'permission_callback' => $auth ],
		[ 'methods' => 'PATCH', 'callback' => 'mbp_pnx_route_patch', 'permission_callback' => $auth ],
	] );
	register_rest_route( $ns, '/shipments/(?P<id>\d+)/labels', [ 'methods' => 'GET', 'callback' => 'mbp_pnx_route_labels', 'permission_callback' => $auth ] );
}
add_action( 'rest_api_init', 'mbp_pnx_register_routes' );

function mbp_pnx_route_list( WP_REST_Request $req ) {
	$dir   = (string) $req->get_param( 'dir' );
	$scope = (string) $req->get_param( 'scope' );
	$scope = in_array( $scope, [ 'active', 'delivered', 'all' ], true ) ? $scope : 'active';
	mbp_pnx_maybe_kick();
	$rows = mbp_pnx_list( $dir, $scope, (int) $req->get_param( 'orderId' ) );
	return rest_ensure_response( [ 'rows' => $rows, 'lastSync' => (int) get_option( 'mbp_pnx_last_sync', 0 ), 'thresholds' => [ 'out' => (int) mbp_pn_settings()['warnOutDays'], 'in' => (int) mbp_pn_settings()['warnInDays'] ] ] );
}

function mbp_pnx_route_summary() {
	return rest_ensure_response( mbp_pnx_summary() );
}

function mbp_pnx_route_get( WP_REST_Request $req ) {
	$r = mbp_pnx_get( (int) $req['id'] );
	if ( ! $r ) return new WP_Error( 'mbp_not_found', 'Försändelsen hittades inte.', [ 'status' => 404 ] );
	return rest_ensure_response( mbp_pnx_public_row( $r, mbp_pnx_ctx(), true ) );
}

function mbp_pnx_route_refresh( WP_REST_Request $req ) {
	$id  = (int) ( $req->get_json_params()['id'] ?? 0 );
	if ( ! $id ) {
		if ( get_transient( 'mbp_pnx_refresh_all' ) ) return rest_ensure_response( [ 'skipped' => true, 'updated' => 0, 'errors' => 0 ] );
		set_transient( 'mbp_pnx_refresh_all', 1, 20 );
	}
	$res = mbp_pnx_sync( $id ? 1 : 25, $id ?: null );
	return rest_ensure_response( $res );
}

function mbp_pnx_route_manual( WP_REST_Request $req ) {
	$who = mbp_portal_get_current_user();
	if ( ! is_array( $who ) ) return new WP_Error( 'mbp_forbidden', 'Du måste vara inloggad.', [ 'status' => 401 ] );
	$in = (array) $req->get_json_params();
	if ( empty( $in['confirm'] ) ) return new WP_Error( 'mbp_pn_confirm', 'Bokningen måste bekräftas.', [ 'status' => 400 ] );
	$res = mbp_pnx_book_manual( $in, $who );
	return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
}

function mbp_pnx_route_patch( WP_REST_Request $req ) {
	$r = mbp_pnx_get( (int) $req['id'] );
	if ( ! $r ) return new WP_Error( 'mbp_not_found', 'Försändelsen hittades inte.', [ 'status' => 404 ] );
	if ( $r['source'] !== 'manual' ) return new WP_Error( 'mbp_pn_bad_request', 'Bara manuella fraktsedlar kan kopplas om.', [ 'status' => 400 ] );
	$in = (array) $req->get_json_params();
	global $wpdb;
	if ( array_key_exists( 'orderNumber', $in ) ) {
		$onum = trim( (string) $in['orderNumber'] );
		$oid  = 0; $order = null;
		if ( $onum !== '' ) {
			$order = ctype_digit( $onum ) ? wc_get_order( (int) $onum ) : null;
			if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) return new WP_Error( 'mbp_pn_no_order', 'Ordernumret hittades inte.', [ 'status' => 422 ] );
			$oid = $order->get_id();
		}
		// Hela paret (samma bokning) kopplas tillsammans.
		$where = $r['group_id'] !== '' ? [ 'group_id' => $r['group_id'], 'source' => 'manual' ] : [ 'id' => (int) $r['id'] ];
		$wpdb->update( mbp_pnx_table(), [ 'order_id' => $oid ], $where );
		$who = mbp_portal_get_current_user();
		if ( $order ) $order->add_order_note( sprintf( 'Manuell PostNord-fraktsedel %s kopplad till ordern av %s.', $r['tracking_id'], is_array( $who ) ? $who['name'] : '?' ), false );
	}
	if ( array_key_exists( 'note', $in ) && ! $r['purged_at'] ) {
		$new_note = mbp_pnx_is_reserve( (string) $r['note'] ) ? mbp_pnx_reserve_note( (string) $in['note'] ) : mbp_pn_clean_str( $in['note'], 255 );
		$wpdb->update( mbp_pnx_table(), [ 'note' => $new_note ], [ 'id' => (int) $r['id'] ] );
	}
	return rest_ensure_response( mbp_pnx_public_row( mbp_pnx_get( (int) $req['id'] ), mbp_pnx_ctx(), true ) );
}

function mbp_pnx_route_labels( WP_REST_Request $req ) {
	global $wpdb;
	$r = mbp_pnx_get( (int) $req['id'] );
	if ( ! $r ) return new WP_Error( 'mbp_not_found', 'Försändelsen hittades inte.', [ 'status' => 404 ] );
	$out = ''; $ret = ''; $qr = null;
	if ( $r['source'] === 'manual' ) {
		$group = $r['group_id'] !== '' ? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . mbp_pnx_table() . " WHERE group_id = %s AND source = 'manual'", $r['group_id'] ), ARRAY_A ) : [ $r ];
		foreach ( (array) $group as $g ) {
			if ( $g['dir'] === 'out' ) $out = (string) $g['label_b64'];
			if ( $g['dir'] === 'in' ) {
				$ret = (string) $g['label_b64'];
				if ( (string) $g['qr_b64'] !== '' ) $qr = [ 'png' => (string) $g['qr_b64'], 'code' => (string) $g['qr_code'] ];
			}
		}
	} else {
		$o = wc_get_order( (int) $r['order_id'] );
		if ( $o && (string) $o->get_meta( '_mbp_pn_' . ( $r['dir'] === 'out' ? 'out' : 'ret' ) . '_id' ) === $r['tracking_id'] ) {
			$out = (string) $o->get_meta( '_mbp_pn_label_out' );
			$ret = (string) $o->get_meta( '_mbp_pn_label_ret' );
		} elseif ( $o && function_exists( 'mbp_pn_history_labels' ) ) {
			// Arkiverad vid nytt kit: etiketterna ligger kvar i ordens historik.
			$h = mbp_pn_history_labels( $o, (string) $r['tracking_id'] );
			if ( $h ) { $out = $h['out']; $ret = $h['ret']; }
		}
	}
	if ( $out === '' && $ret === '' && ! $qr ) return new WP_Error( 'mbp_pn_no_labels', 'Etiketterna finns inte kvar (raderade eller ersatta av nytt kit).', [ 'status' => 404 ] );
	$who = mbp_portal_get_current_user();
	if ( is_array( $who ) && function_exists( 'mbp_portal_write_extended_log' ) ) mbp_portal_write_extended_log( 'POSTNORD-ETIKETT', (int) $r['order_id'], $who );
	$resp = rest_ensure_response( [ 'out' => $out ?: null, 'ret' => $ret ?: null, 'qr' => $qr, 'orderNumber' => (string) $r['tracking_id'] ] );
	$resp->header( 'Cache-Control', 'no-store' );
	return $resp;
}

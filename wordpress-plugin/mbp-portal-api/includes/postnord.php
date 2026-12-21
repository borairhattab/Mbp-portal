<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/*
 * PostNord-integration (Booking API v3 + Track & Trace v5), se docs/postnord-api-plan.md.
 *
 *  - Bokar utgående kit (tjänst 86, Home Small Prio) OCH retur (tjänst 24, PostNord Return) i ETT anrop,
 *    sparar båda försändelsenumren + etikett-PDF:erna på ordern.
 *  - Spårning via sparade försändelsenummer (cachad 10 min). Visar aldrig mottagaruppgifter.
 *  - Allt styrs av inställningarna nedan; `enabled=false` (standard) stänger av hela API-vägen
 *    och personalen använder den gamla mallknappen som förut.
 *  - API-nycklarna lagras krypterade (som 46elks), visas aldrig igen och skrivs aldrig i loggar.
 */

const MBP_PN_SETTINGS_OPT = 'mbp_postnord_settings';
const MBP_PN_KEYS_OPT     = 'mbp_postnord_keys_enc';

function mbp_pn_defaults(): array {
	return [
		'enabled'        => false,
		'env'            => 'prod',            // prod | sandbox
		'applicationId'  => 1438,
		'applicationName'=> 'MBP Portal',
		'customerNumber' => '20999769',        // Life Genomics AB (betalar)
		'sender'         => [
			'name'     => 'Life Genomics AB',
			'street'   => 'Odinsgatan 28',
			'postcode' => '41103',
			'city'     => 'Göteborg',
			'country'  => 'SE',
			'email'    => 'info@lifegenomics.se',
		],
		// Avsändare på returetiketter för norska patienter hos klinik (Strömstad): Galenius Health AB, fakturerat Life Genomics.
		'returnSender'   => [
			'name'     => 'Galenius Health AB',
			'street'   => 'Gamla vägen 1',
			'postcode' => '42677',
			'city'     => 'Västra Frölunda',
		],
		'reference'      => 'Niptonline.se',
		'serviceOut'     => '86',              // PostNord Home Small Prio (Varubrev 1:a klass)
		'serviceRet'     => '24',              // PostNord Return
		'weightKg'       => 0.5,
		// Paketlistan: varning när kit ej lämnats in efter N dagar / retur ej lämnats in efter N dagar; radering av manuella kunduppgifter.
		'warnOutDays'    => 2,
		'warnInDays'     => 7,
		'retentionDays'  => 30,
	];
}

function mbp_pn_settings(): array {
	$stored = get_option( MBP_PN_SETTINGS_OPT, [] );
	return array_replace_recursive( mbp_pn_defaults(), is_array( $stored ) ? $stored : [] );
}

function mbp_pn_clean_str( $v, int $max ): string {
	$v = trim( wp_strip_all_tags( (string) $v ) );
	return function_exists( 'mb_substr' ) ? mb_substr( $v, 0, $max ) : substr( $v, 0, $max );
}

/** Sanerar och sparar ändringar i inställningarna. Okända fält ignoreras. */
function mbp_pn_save_settings( array $in ): array {
	$cur = mbp_pn_settings();
	if ( array_key_exists( 'enabled', $in ) ) $cur['enabled'] = (bool) rest_sanitize_boolean( $in['enabled'] );
	if ( isset( $in['env'] ) && in_array( $in['env'], [ 'prod', 'sandbox' ], true ) ) $cur['env'] = $in['env'];
	if ( isset( $in['applicationId'] ) ) $cur['applicationId'] = max( 1, (int) $in['applicationId'] );
	if ( isset( $in['applicationName'] ) ) $cur['applicationName'] = mbp_pn_clean_str( $in['applicationName'], 40 ) ?: 'MBP Portal';
	if ( isset( $in['customerNumber'] ) ) {
		$n = preg_replace( '/\D+/', '', (string) $in['customerNumber'] );
		if ( $n !== '' ) $cur['customerNumber'] = substr( $n, 0, 12 );
	}
	if ( isset( $in['sender'] ) && is_array( $in['sender'] ) ) {
		foreach ( [ 'name' => 40, 'street' => 60, 'city' => 35, 'email' => 80 ] as $k => $max ) {
			if ( isset( $in['sender'][ $k ] ) ) $cur['sender'][ $k ] = mbp_pn_clean_str( $in['sender'][ $k ], $max );
		}
		if ( isset( $in['sender']['postcode'] ) ) $cur['sender']['postcode'] = substr( preg_replace( '/\D+/', '', (string) $in['sender']['postcode'] ), 0, 5 );
		if ( isset( $in['sender']['country'] ) ) $cur['sender']['country'] = strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', (string) $in['sender']['country'] ), 0, 2 ) ) ?: 'SE';
	}
	if ( isset( $in['reference'] ) ) $cur['reference'] = mbp_pn_clean_str( $in['reference'], 35 ) ?: 'Niptonline.se';
	foreach ( [ 'serviceOut', 'serviceRet' ] as $k ) {
		if ( isset( $in[ $k ] ) && preg_match( '/^\d{2}$/', (string) $in[ $k ] ) ) $cur[ $k ] = (string) $in[ $k ];
	}
	if ( isset( $in['weightKg'] ) ) $cur['weightKg'] = min( 3.0, max( 0.05, round( (float) $in['weightKg'], 2 ) ) );
	foreach ( [ 'warnOutDays' => [ 1, 30 ], 'warnInDays' => [ 1, 60 ], 'retentionDays' => [ 7, 365 ] ] as $k => $rng ) {
		if ( isset( $in[ $k ] ) ) $cur[ $k ] = min( $rng[1], max( $rng[0], (int) $in[ $k ] ) );
	}
	update_option( MBP_PN_SETTINGS_OPT, $cur, false );
	return $cur;
}

/* ------------------------------------------------------------------ nycklar */

function mbp_pn_keys(): array {
	$enc = (string) get_option( MBP_PN_KEYS_OPT, '' );
	if ( $enc === '' ) return [];
	$json = function_exists( 'mbp_portal_decrypt_message' ) ? mbp_portal_decrypt_message( $enc ) : null;
	$d    = $json ? json_decode( $json, true ) : null;
	return is_array( $d ) ? $d : [];
}

function mbp_pn_key( ?string $env = null ): string {
	$env = $env ?: mbp_pn_settings()['env'];
	$k   = mbp_pn_keys();
	return isset( $k[ $env ] ) ? (string) $k[ $env ] : '';
}

function mbp_pn_set_key( string $env, string $key ): bool {
	if ( ! in_array( $env, [ 'prod', 'sandbox' ], true ) || ! preg_match( '/^[A-Za-z0-9]{16,64}$/', $key ) ) return false;
	$all         = mbp_pn_keys();
	$all[ $env ] = $key;
	$enc         = function_exists( 'mbp_portal_encrypt_message' ) ? mbp_portal_encrypt_message( wp_json_encode( $all ) ) : null;
	if ( ! $enc ) return false;
	update_option( MBP_PN_KEYS_OPT, $enc, false );
	return true;
}

function mbp_pn_base( ?string $env = null ): string {
	$env = $env ?: mbp_pn_settings()['env'];
	return $env === 'sandbox' ? 'https://atapi2.postnord.com' : 'https://api2.postnord.com';
}

/* ---------------------------------------------------------------- API-anrop */

/**
 * Ett anrop mot PostNord. Nyckeln skickas som query-param (PostNords krav) och får aldrig loggas;
 * felmeddelanden rensas därför från nyckeln. Returnerar ['code','data'] eller WP_Error.
 */
function mbp_pn_api( string $method, string $path, array $query = [], ?array $body = null, ?string $env = null ) {
	$key = mbp_pn_key( $env );
	if ( $key === '' ) return new WP_Error( 'mbp_pn_no_key', 'PostNord-nyckel saknas.', [ 'status' => 503 ] );
	$url  = mbp_pn_base( $env ) . $path . '?' . http_build_query( array_merge( [ 'apikey' => $key ], $query ) );
	$args = [ 'method' => strtoupper( $method ), 'timeout' => 40, 'redirection' => 0, 'headers' => [ 'Accept' => 'application/json' ] ];
	if ( $body !== null ) {
		$args['headers']['Content-Type'] = 'application/json';
		$args['body']                    = wp_json_encode( $body, JSON_UNESCAPED_UNICODE );
	}
	$res = wp_remote_request( $url, $args );
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'mbp_pn_http', 'Kunde inte nå PostNord: ' . str_replace( $key, '***', $res->get_error_message() ), [ 'status' => 502 ] );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	return [ 'code' => $code, 'data' => is_array( $data ) ? $data : null ];
}

/** Läsbar felutskrift ur PostNords svar (utan nycklar eller personuppgifter). */
function mbp_pn_fault_text( $data, int $code ): string {
	$out = [];
	if ( is_array( $data ) ) {
		$faults = $data['compositeFault']['faults'] ?? [];
		if ( is_array( $faults ) ) {
			foreach ( $faults as $f ) {
				if ( ! empty( $f['explanationText'] ) ) $out[] = (string) $f['explanationText'];
			}
		}
		if ( ! $out && ! empty( $data['message'] ) ) $out[] = (string) $data['message'];
		if ( ! $out && ! empty( $data['detail'] ) ) $out[] = (string) $data['detail'];
		if ( ! $out && ! empty( $data['error']['message'] ) ) $out[] = (string) $data['error']['message'];
	}
	$txt = $out ? implode( '; ', array_slice( $out, 0, 4 ) ) : 'PostNord svarade med fel (HTTP ' . $code . ').';
	return mbp_pn_clean_str( $txt, 400 );
}

/* --------------------------------------------------------------- adressdelning */

/** PHP-port av portal-frontend/src/lib/address.ts (splitAddress). Håll dem lika. */
function mbp_pn_split_address( string $address1, string $address2 ): array {
	$street = trim( $address1 );
	$codes  = [];
	$extras = [];

	$APARTMENT    = '/^(.*?\S)[\s,]+((?:lgh|lägenhet(?:snummer|snr)?|apt|apartment|vån(?:ing)?)\.?\s*[A-Za-z]?\d.*)$/iu';
	$PORTKOD_TAIL = '/^(.*?\S)[\s,]+(?:port\s*kod|dörr\s*kod)\b[\s:.\-]*([A-Za-z0-9#*][A-Za-z0-9#*\s\-]{0,15})$/iu';
	$CO           = '/^c\/?o\b\.?\s*/iu';
	$PORTKOD_KW   = '/^(?:port\s*kod|dörr\s*kod|kod)\b[\s:.\-]*(\S.*)$/iu';
	$PORT_CODE    = '/^port\b[\s:.\-]*([A-Za-z0-9#*]{3,12})$/iu';
	$BARE_CODE    = '/^[#*]?[A-Za-z]?\d{3,8}[A-Za-z#*]?$/u';

	if ( preg_match( $PORTKOD_TAIL, $street, $m ) ) {
		$street  = rtrim( $m[1], " \t\n\r,;" );
		$codes[] = trim( $m[2] );
	}
	if ( preg_match( $APARTMENT, $street, $m ) ) {
		$street   = rtrim( $m[1], " \t\n\r,;" );
		$extras[] = trim( $m[2] );
	}

	$co_parts = [];
	$rest     = [];
	$parts    = preg_split( '/\s*[,;\n]\s*/u', (string) $address2 ) ?: [];
	foreach ( $parts as $part ) {
		$part = trim( $part );
		if ( $part === '' ) continue;
		if ( preg_match( $CO, $part ) ) { $co_parts[] = trim( preg_replace( $CO, '', $part ) ); continue; }
		if ( preg_match( $PORTKOD_KW, $part, $m ) || preg_match( $PORT_CODE, $part, $m ) ) { $codes[] = trim( $m[1] ); continue; }
		if ( preg_match( $BARE_CODE, $part ) ) { $codes[] = $part; continue; }
		$rest[] = $part;
	}

	return [
		'address1' => $street,
		'co'       => implode( ' ', array_filter( $co_parts ) ),
		'address2' => implode( ', ', array_filter( array_merge( $extras, $rest ) ) ),
		'portkod'  => implode( ', ', array_filter( $codes ) ),
	];
}

/* ------------------------------------------------------------ bokningsunderlag */

/**
 * Bygger EDI-instruktionen för BÅDA försändelserna (utgående + retur). Validerar i förväg och
 * returnerar WP_Error med klartext om något PostNord skulle avvisa. Innehåller inga hälsouppgifter.
 */
function mbp_pn_build_edi( WC_Order $order, array $s ) {
	$onr = (string) $order->get_order_number();
	return mbp_pn_build_edi_for( mbp_portal_ship_to( $order ), $onr !== '' ? 'Order ' . $onr : '', 'mbp-' . $order->get_id(), $s, 'pair', false );
}

/**
 * Bygger EDI-anropet från rena mottagaruppgifter, så att samma kod används för order och för manuella fraktsedlar.
 *   $mode 'pair'   = utgående kit (till patienten) + retur (till Life Genomics)
 *   $mode 'return' = bara retur (patienten är avsändare, Life Genomics mottagare)
 *   $qr            = patientens kontaktuppgifter läggs på returens avsändare (PostNord skickar QR-koden dit)
 *   $ref2          = andra referensen (ordernummer eller "Manuell"); skrivs inte ut på etiketten
 */
function mbp_pn_build_edi_for( array $t, string $ref2, string $idseed, array $s, string $mode = 'pair', bool $qr = false ) {

	$country = strtoupper( $t['country'] ?: 'SE' );
	if ( $country !== 'SE' ) {
		return new WP_Error( 'mbp_pn_foreign', 'Adressen ligger utanför Sverige (' . $country . '). Skapa fraktsedeln manuellt hos PostNord.', [ 'status' => 422 ] );
	}
	$name = mbp_pn_clean_str( $t['name'], 60 );
	if ( $name === '' ) return new WP_Error( 'mbp_pn_no_name', 'Mottagarens namn saknas på ordern.', [ 'status' => 422 ] );
	$zip = preg_replace( '/\s+/', '', (string) $t['postcode'] );
	if ( ! preg_match( '/^\d{5}$/', $zip ) ) {
		return new WP_Error( 'mbp_pn_bad_zip', 'Postnumret måste vara fem siffror (nu: "' . mbp_pn_clean_str( $t['postcode'], 12 ) . '").', [ 'status' => 422 ] );
	}
	$city = mbp_pn_clean_str( $t['city'], 35 );
	if ( $city === '' ) return new WP_Error( 'mbp_pn_no_city', 'Postort saknas på ordern.', [ 'status' => 422 ] );
	$sp = mbp_pn_split_address( $t['address1'], $t['address2'] );
	if ( $sp['address1'] === '' ) return new WP_Error( 'mbp_pn_no_street', 'Gatuadress saknas på ordern.', [ 'status' => 422 ] );

	// Adressrader: gata, c/o, övrigt, portkod. PostNords modell har inget eget portkodsfält i EDI, så
	// koden läggs som sista rad (max tre rader; resten slås ihop på sista raden).
	$lines = [ mbp_pn_clean_str( $sp['address1'], 60 ) ];
	if ( $sp['co'] !== '' ) $lines[] = 'c/o ' . mbp_pn_clean_str( $sp['co'], 55 );
	if ( $sp['address2'] !== '' ) $lines[] = mbp_pn_clean_str( $sp['address2'], 60 );
	if ( $sp['portkod'] !== '' ) $lines[] = 'Portkod ' . mbp_pn_clean_str( $sp['portkod'], 30 );
	if ( count( $lines ) > 3 ) {
		$lines = [ $lines[0], $lines[1], implode( ', ', array_slice( $lines, 2 ) ) ];
	}

	$contact = [ 'contactName' => $name ];
	$mail    = (string) $t['email'];
	if ( $mail !== '' && is_email( $mail ) ) $contact['emailAddress'] = $mail;
	$phone = function_exists( 'mbp_tel_normalize' ) ? mbp_tel_normalize( (string) $t['phone'], true ) : null;
	if ( $phone ) $contact['smsNo'] = $phone;

	$patient = [
		'nameIdentification' => [ 'name' => $name ],
		'address'            => [ 'streets' => $lines, 'postalCode' => $zip, 'city' => $city, 'countryCode' => 'SE' ],
	];
	$sd = $s['sender'];
	$lg = [
		'nameIdentification' => [ 'name' => $sd['name'] ],
		'address'            => [
			'streets'     => [ $sd['street'] ],
			'postalCode'  => preg_replace( '/\D+/', '', (string) $sd['postcode'] ),
			'city'        => $sd['city'],
			'countryCode' => $sd['country'] ?: 'SE',
		],
	];
	if ( ! empty( $sd['email'] ) && is_email( $sd['email'] ) ) $lg['contact'] = [ 'emailAddress' => $sd['email'] ];
	if ( ! preg_match( '/^\d{5}$/', (string) $lg['address']['postalCode'] ) || $sd['name'] === '' || $sd['street'] === '' ) {
		return new WP_Error( 'mbp_pn_bad_sender', 'Avsändaruppgifterna i PostNord-inställningarna är ofullständiga.', [ 'status' => 500 ] );
	}

	$cust = [ 'issuerCode' => 'Z12', 'partyIdentification' => [ 'partyId' => $s['customerNumber'], 'partyIdType' => '160' ] ];
	$refs = [ [ 'referenceNo' => $s['reference'], 'referenceType' => 'CU' ] ];
	if ( $ref2 !== '' ) $refs[] = [ 'referenceNo' => mbp_pn_clean_str( $ref2, 35 ), 'referenceType' => 'CU' ];

	$weight = (float) $s['weightKg'];
	$common = static function ( string $service ) use ( $refs, $weight ): array {
		return [
			'shipmentIdentification' => [ 'shipmentId' => '0' ],
			'dateAndTimes'           => [ 'loadingDate' => wp_date( 'Y-m-d\TH:i:s.000P' ) ],
			'service'                => [ 'basicServiceCode' => $service ],
			'numberOfPackages'       => [ 'value' => 1 ],
			'totalGrossWeight'       => [ 'value' => $weight, 'unit' => 'KGM' ],
			'references'             => $refs,
			'goodsItem'              => [ [ 'packageTypeCode' => 'PC', 'items' => [ [ 'itemIdentification' => [ 'itemId' => '0' ], 'grossWeight' => [ 'value' => $weight, 'unit' => 'KGM' ] ] ] ] ],
		];
	};

	$out = $common( $s['serviceOut'] ) + [
		'parties' => [
			'consignor' => $cust + [ 'party' => $lg ],
			'consignee' => [ 'party' => $patient + [ 'contact' => $contact ] ],
		],
	];
	$ret = $common( $s['serviceRet'] ) + [
		'parties' => [
			'consignor' => $cust + [ 'party' => $qr ? ( $patient + [ 'contact' => $contact ] ) : $patient ],
			'consignee' => [ 'party' => $lg ],
		],
	];

	return [
		'messageDate'    => wp_date( 'Y-m-d\TH:i:s.000P' ),
		'messageFunction'=> 'Instruction',
		'messageId'      => $idseed . '-' . wp_generate_password( 10, false ),
		'application'    => [ 'applicationId' => (int) $s['applicationId'], 'name' => $s['applicationName'], 'version' => '1.0' ],
		'updateIndicator'=> 'Original',
		'shipment'       => $mode === 'return' ? [ $ret ] : [ $out, $ret ],
	];
}

/* --------------------------------------------------------------------- bokning */

function mbp_pn_booking_reason( WC_Order $order, array $s ): ?string {
	if ( empty( $s['enabled'] ) ) return 'PostNord-API är avstängt i inställningarna.';
	if ( mbp_pn_key() === '' ) return 'PostNord-nyckel saknas.';
	if ( function_exists( 'mbp_portal_order_brand' ) && mbp_portal_order_brand( $order ) !== 'niptonline' ) return 'Fraktsedel via API gäller bara niptonline-ordrar.';
	if ( $order->get_meta( '_mbp_pv_data_deleted_at' ) || $order->get_meta( '_mbp_giddir_moved_at' ) ) return 'Ordern är överförd/raderad, fraktsedel kan inte skapas.';
	if ( in_array( $order->get_status(), [ 'cancelled', 'refunded', 'failed' ], true ) ) return 'Ordern är avbruten eller återbetald.';
	if ( (string) $order->get_meta( '_mbp_pn_out_id' ) !== '' ) return 'Fraktsedeln är redan skapad via API.';
	return null;
}

function mbp_pn_state( WC_Order $order ): array {
	$s      = mbp_pn_settings();
	$out_id = (string) $order->get_meta( '_mbp_pn_out_id' );
	$ret_id = (string) $order->get_meta( '_mbp_pn_ret_id' );
	$reason = mbp_pn_booking_reason( $order, $s );
	return [
		'enabled'   => (bool) $s['enabled'] && mbp_pn_key() !== '',
		'env'       => $s['env'],
		'canBook'   => $reason === null,
		'reason'    => $reason,
		'booked'    => $out_id !== '',
		'outId'     => $out_id ?: null,
		'retId'     => $ret_id ?: null,
		'outUrl'    => (string) $order->get_meta( '_mbp_pn_out_url' ) ?: null,
		'retUrl'    => (string) $order->get_meta( '_mbp_pn_ret_url' ) ?: null,
		'bookedAt'  => (string) $order->get_meta( '_mbp_pn_booked_at' ) ?: null,
		'bookedBy'  => (string) $order->get_meta( '_mbp_pn_booked_by' ) ?: null,
		'hasLabels' => (string) $order->get_meta( '_mbp_pn_label_out' ) !== '' && (string) $order->get_meta( '_mbp_pn_label_ret' ) !== '',
		'partial'   => (string) $order->get_meta( '_mbp_pn_partial' ) ?: null,
		'warning'   => (string) $order->get_meta( '_mbp_pn_warning' ) ?: null,
		'reference' => $s['reference'],
	];
}

function mbp_pn_lock( int $order_id ): bool {
	$name = 'mbp_pn_lock_' . $order_id;
	if ( add_option( $name, time(), '', 'no' ) ) return true;
	// Gammalt lås (kraschat anrop) tas över efter 3 minuter.
	if ( time() - (int) get_option( $name, 0 ) > 180 ) {
		delete_option( $name );
		return (bool) add_option( $name, time(), '', 'no' );
	}
	return false;
}

function mbp_pn_unlock( int $order_id ): void {
	delete_option( 'mbp_pn_lock_' . $order_id );
}

/**
 * Bokar utgående + retur för ordern. Dubbelklick/parallella anrop spärras med lås. Sparar allt PostNord
 * hunnit skapa även om bara en av de två lyckas (då markeras ordern "partial" och felet visas).
 */
function mbp_pn_book_order( int $order_id, array $operator ) {
	if ( ! mbp_pn_lock( $order_id ) ) {
		return new WP_Error( 'mbp_pn_busy', 'En bokning för ordern pågår redan. Vänta en stund.', [ 'status' => 409 ] );
	}
	try {
		$order = wc_get_order( $order_id );
		if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
		$s      = mbp_pn_settings();
		$reason = mbp_pn_booking_reason( $order, $s );
		if ( $reason !== null ) return new WP_Error( 'mbp_pn_not_allowed', $reason, [ 'status' => 409 ] );

		$edi = mbp_pn_build_edi( $order, $s );
		if ( is_wp_error( $edi ) ) return $edi;

		$res = mbp_pn_api( 'POST', '/rest/shipment/v3/edi/labels/pdf', [ 'paperSize' => 'LABEL' ], $edi );
		if ( is_wp_error( $res ) ) return $res;
		if ( $res['code'] >= 400 || ! is_array( $res['data'] ) ) {
			return new WP_Error( 'mbp_pn_rejected', 'PostNord avvisade bokningen: ' . mbp_pn_fault_text( $res['data'], $res['code'] ), [ 'status' => 502 ] );
		}
		$d = $res['data'];

		// Koppla ihop försändelsenummer, etiketter och spårningslänkar per tjänstekod.
		$found = [ 'out' => null, 'ret' => null ];
		foreach ( (array) ( $d['labelPrintout'] ?? [] ) as $p ) {
			$it   = $p['itemIds'][0] ?? [];
			$code = (string) ( $it['basicServiceCode'] ?? '' );
			$id   = (string) ( $it['itemIds'] ?? '' );
			$pdf  = (string) ( $p['printout']['data'] ?? '' );
			$kind = $code === $s['serviceRet'] ? 'ret' : ( $code === $s['serviceOut'] ? 'out' : null );
			$raw  = $pdf !== '' ? base64_decode( $pdf, true ) : false;
			if ( $kind && $id !== '' && $raw !== false && strncmp( $raw, '%PDF', 4 ) === 0 && ( $it['status'] ?? 'OK' ) === 'OK' ) {
				$found[ $kind ] = [ 'id' => $id, 'pdf' => $pdf, 'url' => '' ];
			}
		}
		$warning = '';
		foreach ( (array) ( $d['bookingResponse']['idInformation'] ?? [] ) as $info ) {
			foreach ( (array) ( $info['ids'] ?? [] ) as $idrow ) {
				foreach ( [ 'out', 'ret' ] as $k ) {
					if ( $found[ $k ] && $found[ $k ]['id'] === (string) ( $idrow['value'] ?? '' ) ) {
						foreach ( (array) ( $info['urls'] ?? [] ) as $u ) {
							if ( ( $u['type'] ?? '' ) === 'TRACKING' && ! empty( $u['url'] ) ) $found[ $k ]['url'] = esc_url_raw( (string) $u['url'] );
						}
					}
				}
			}
			if ( $warning === '' && ! empty( $info['errorResponse'] ) ) $warning = mbp_pn_fault_text( $info['errorResponse'], 200 );
		}

		if ( ! $found['out'] && ! $found['ret'] ) {
			$why = '';
			foreach ( (array) ( $d['bookingResponse']['idInformation'] ?? [] ) as $info ) {
				if ( ( $info['status'] ?? '' ) !== 'OK' ) $why .= ' ' . mbp_pn_fault_text( $info['errorResponse'] ?? $info, 200 );
			}
			return new WP_Error( 'mbp_pn_no_labels', 'PostNord skapade inga etiketter.' . ( $why !== '' ? ' ' . trim( $why ) : '' ), [ 'status' => 502 ] );
		}

		foreach ( [ 'out', 'ret' ] as $k ) {
			if ( $found[ $k ] ) {
				$order->update_meta_data( '_mbp_pn_' . $k . '_id', $found[ $k ]['id'] );
				$order->update_meta_data( '_mbp_pn_' . $k . '_url', $found[ $k ]['url'] );
				$order->update_meta_data( '_mbp_pn_label_' . $k, $found[ $k ]['pdf'] );
			}
		}
		$order->update_meta_data( '_mbp_pn_booking_id', (string) ( $d['bookingResponse']['bookingId'] ?? '' ) );
		$order->update_meta_data( '_mbp_pn_booked_at', current_time( 'mysql' ) );
		$order->update_meta_data( '_mbp_pn_booked_by', (string) $operator['name'] );
		$order->update_meta_data( '_mbp_pn_env', $s['env'] );
		if ( $warning !== '' ) $order->update_meta_data( '_mbp_pn_warning', $warning ); else $order->delete_meta_data( '_mbp_pn_warning' );
		$partial = ( ! $found['out'] ? 'Utgående försändelse saknas.' : '' ) . ( ! $found['ret'] ? ' Returförsändelse saknas.' : '' );
		if ( trim( $partial ) !== '' ) $order->update_meta_data( '_mbp_pn_partial', trim( $partial ) ); else $order->delete_meta_data( '_mbp_pn_partial' );
		// Samma "Fraktsedel skapad"-markering som den manuella vägen, så vyer och filter fungerar oförändrat.
		if ( (string) $order->get_meta( '_mbp_postnord_at' ) === '' ) {
			$order->update_meta_data( '_mbp_postnord_at', current_time( 'mysql' ) );
			$order->update_meta_data( '_mbp_postnord_by', (string) $operator['name'] );
		}
		$order->save();
		if ( function_exists( 'mbp_pnx_register_order_booking' ) ) mbp_pnx_register_order_booking( $order, $found, $s, $operator, (string) ( $d['bookingResponse']['bookingId'] ?? '' ) );

		$order->add_order_note( sprintf(
			'Fraktsedel skapad via PostNord-API av %s (%s). Utgående: %s. Retur: %s.%s',
			$operator['name'], $s['env'] === 'prod' ? 'skarp' : 'TEST',
			$found['out']['id'] ?? 'saknas', $found['ret']['id'] ?? 'saknas',
			$partial !== '' ? ' OBS: ' . trim( $partial ) : ''
		), false );
		if ( function_exists( 'mbp_portal_write_extended_log' ) ) mbp_portal_write_extended_log( 'POSTNORD-BOKAD', $order->get_id(), $operator );

		if ( trim( $partial ) !== '' ) {
			return new WP_Error( 'mbp_pn_partial', 'PostNord skapade bara en del av bokningen: ' . trim( $partial ) . ' Kontrollera i PostNords portal.', [ 'status' => 502 ] );
		}
		return mbp_pn_state( wc_get_order( $order_id ) );
	} finally {
		mbp_pn_unlock( $order_id );
	}
}

/** Nytt provkit: arkivera nuvarande fraktsedel-ID:n och rensa etiketterna så nya kan bokas. */
function mbp_pn_archive_booking( WC_Order $order ): void {
	$out = (string) $order->get_meta( '_mbp_pn_out_id' );
	$ret = (string) $order->get_meta( '_mbp_pn_ret_id' );
	if ( $out === '' && $ret === '' ) return;
	$hist = json_decode( (string) $order->get_meta( '_mbp_pn_history' ), true );
	$hist = is_array( $hist ) ? $hist : [];
	// Allt som behövs för att kunna återställa bokningen eller skriva ut etiketterna igen sparas i historiken
	// (etikett-PDF:erna, spårningslänkarna, bokningsnumret). Inget raderas.
	$entry = [
		'outId' => $out ?: null, 'retId' => $ret ?: null,
		'bookedAt' => (string) $order->get_meta( '_mbp_pn_booked_at' ) ?: null,
		'bookedBy' => (string) $order->get_meta( '_mbp_pn_booked_by' ) ?: null,
	];
	foreach ( [ 'out_url' => 'outUrl', 'ret_url' => 'retUrl', 'label_out' => 'labelOut', 'label_ret' => 'labelRet', 'booking_id' => 'bookingId', 'env' => 'env' ] as $meta => $key ) {
		$v = (string) $order->get_meta( '_mbp_pn_' . $meta );
		if ( $v !== '' ) $entry[ $key ] = $v;
	}
	array_unshift( $hist, $entry );
	$order->update_meta_data( '_mbp_pn_history', wp_json_encode( $hist ) );
	foreach ( [ 'out_id', 'ret_id', 'out_url', 'ret_url', 'label_out', 'label_ret', 'booking_id', 'booked_at', 'booked_by', 'env', 'warning', 'partial' ] as $k ) {
		$order->delete_meta_data( '_mbp_pn_' . $k );
	}
}

/** Bokad fraktsedel (PostNord-API) som just nu hänger på ordern, eller null. Används av "Nytt kit". */
function mbp_pn_booking_info( WC_Order $order ): ?array {
	$out = (string) $order->get_meta( '_mbp_pn_out_id' );
	$ret = (string) $order->get_meta( '_mbp_pn_ret_id' );
	if ( $out === '' && $ret === '' ) return null;
	return [
		'outId' => $out ?: null, 'retId' => $ret ?: null,
		'bookedAt' => (string) $order->get_meta( '_mbp_pn_booked_at' ) ?: null,
		'bookedBy' => (string) $order->get_meta( '_mbp_pn_booked_by' ) ?: null,
	];
}

/** Etiketterna för ett försändelsenummer som arkiverats i ordens historik (efter nytt kit), eller null. */
function mbp_pn_history_labels( WC_Order $order, string $tracking_id ): ?array {
	if ( $tracking_id === '' ) return null;
	$hist = json_decode( (string) $order->get_meta( '_mbp_pn_history' ), true );
	foreach ( is_array( $hist ) ? $hist : [] as $h ) {
		if ( ( $h['outId'] ?? '' ) === $tracking_id || ( $h['retId'] ?? '' ) === $tracking_id ) {
			$out = (string) ( $h['labelOut'] ?? '' ); $ret = (string) ( $h['labelRet'] ?? '' );
			return ( $out !== '' || $ret !== '' ) ? [ 'out' => $out, 'ret' => $ret ] : null;
		}
	}
	return null;
}

/**
 * Vad "Nytt kit" gör med en redan bokad fraktsedel. $mode:
 *  - 'archive' (standard): fraktsedeln hörde till det gamla kitet. Flyttas till historiken, "Fraktsedel skapad" nollställs.
 *  - 'keep': fraktsedeln bokades för det nya kitet. Allt ligger kvar orört.
 * Returnerar 'archived', 'kept' eller 'none' (ingen bokning fanns).
 */
function mbp_pn_kit_change_shipping( WC_Order $order, string $mode ): string {
	if ( mbp_pn_booking_info( $order ) === null ) return 'none';
	if ( $mode === 'keep' ) return 'kept';
	mbp_pn_archive_booking( $order );
	return 'archived';
}

/* -------------------------------------------------------------------- spårning */

/** Spårar ett försändelsenummer. Returnerar bara status och händelser (aldrig mottagaruppgifter). Cachas 10 min. */
function mbp_pn_track( string $id, bool $force = false ) {
	if ( ! preg_match( '/^[A-Za-z0-9]{8,40}$/', $id ) ) return new WP_Error( 'mbp_pn_bad_id', 'Ogiltigt försändelsenummer.', [ 'status' => 400 ] );
	$ckey   = 'mbp_pn_t_' . md5( mbp_pn_settings()['env'] . $id );
	$cached = get_transient( $ckey );
	if ( is_array( $cached ) && ( ! $force || time() - (int) $cached['at'] < 60 ) ) return $cached['data'];

	$res = mbp_pn_api( 'GET', '/rest/shipment/v5/trackandtrace/findByIdentifier.json', [ 'id' => $id, 'locale' => 'sv' ] );
	if ( is_wp_error( $res ) ) return $res;
	if ( $res['code'] >= 400 ) return new WP_Error( 'mbp_pn_track_failed', 'Kunde inte hämta status: ' . mbp_pn_fault_text( $res['data'], $res['code'] ), [ 'status' => 502 ] );

	$sh = $res['data']['TrackingInformationResponse']['shipments'][0] ?? null;
	if ( ! is_array( $sh ) ) {
		$data = [ 'found' => false, 'id' => $id ];
	} else {
		$events = [];
		foreach ( (array) ( $sh['items'][0]['events'] ?? [] ) as $e ) {
			$events[] = [
				't'      => (string) ( $e['eventTime'] ?? '' ),
				'text'   => mbp_pn_clean_str( $e['eventDescription'] ?? '', 200 ),
				'place'  => mbp_pn_clean_str( $e['location']['displayName'] ?? ( $e['location']['city'] ?? '' ), 60 ),
				'status' => (string) ( $e['status'] ?? '' ),
			];
		}
		usort( $events, static fn( $a, $b ) => strcmp( $b['t'], $a['t'] ) );
		$data = [
			'found'   => true,
			'id'      => $id,
			'status'  => (string) ( $sh['status'] ?? '' ),
			'header'  => mbp_pn_clean_str( $sh['statusText']['header'] ?? '', 120 ),
			'body'    => mbp_pn_clean_str( $sh['statusText']['body'] ?? '', 400 ),
			'service' => mbp_pn_clean_str( $sh['service']['name'] ?? '', 60 ),
			'eta'     => mbp_pn_clean_str( $sh['estimatedTimeOfArrival'] ?? ( $sh['items'][0]['estimatedTimeOfArrival'] ?? ( $sh['deliveryDate'] ?? ( $sh['items'][0]['deliveryDate'] ?? '' ) ) ), 40 ),
			'events'  => array_slice( $events, 0, 25 ),
		];
	}
	// 'at' = när PostNord frågades (unix-tid), så portalen kan visa hur färsk statusen är.
	$data['at'] = time();
	set_transient( $ckey, [ 'at' => $data['at'], 'data' => $data ], 2 * MINUTE_IN_SECONDS );
	return $data;
}

/* ------------------------------------------------------------------ REST-rutter */

function mbp_pn_register_routes(): void {
	$ns   = 'mbp/v1';
	$auth = 'mbp_portal_auth_required';

	register_rest_route( $ns, '/orders/(?P<id>\d+)/postnord/state', [
		'methods' => 'GET', 'callback' => 'mbp_pn_route_state', 'permission_callback' => $auth,
	] );
	register_rest_route( $ns, '/orders/(?P<id>\d+)/postnord/book', [
		'methods' => 'POST', 'callback' => 'mbp_pn_route_book', 'permission_callback' => $auth,
	] );
	register_rest_route( $ns, '/orders/(?P<id>\d+)/postnord/tracking', [
		'methods' => 'GET', 'callback' => 'mbp_pn_route_tracking', 'permission_callback' => $auth,
	] );
	register_rest_route( $ns, '/orders/(?P<id>\d+)/postnord/labels', [
		'methods' => 'GET', 'callback' => 'mbp_pn_route_labels', 'permission_callback' => $auth,
	] );
	register_rest_route( $ns, '/settings/postnord', [
		[ 'methods' => 'GET', 'callback' => 'mbp_pn_route_settings_get', 'permission_callback' => 'mbp_portal_agare_required' ],
		[ 'methods' => 'PUT', 'callback' => 'mbp_pn_route_settings_put', 'permission_callback' => 'mbp_portal_agare_required' ],
	] );
	register_rest_route( $ns, '/settings/postnord/check', [
		'methods' => 'POST', 'callback' => 'mbp_pn_route_settings_check', 'permission_callback' => 'mbp_portal_agare_required',
	] );
}
add_action( 'rest_api_init', 'mbp_pn_register_routes' );

function mbp_pn_order_or_error( WP_REST_Request $req ) {
	$order = wc_get_order( (int) $req['id'] );
	if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
	return $order;
}

function mbp_pn_route_state( WP_REST_Request $req ) {
	$o = mbp_pn_order_or_error( $req );
	if ( is_wp_error( $o ) ) return $o;
	return rest_ensure_response( mbp_pn_state( $o ) );
}

function mbp_pn_route_book( WP_REST_Request $req ) {
	$o = mbp_pn_order_or_error( $req );
	if ( is_wp_error( $o ) ) return $o;
	// Kräver uttrycklig bekräftelse från klienten (skydd mot oavsiktliga anrop; bokningen kostar).
	if ( ! rest_sanitize_boolean( $req->get_param( 'confirm' ) ) ) {
		return new WP_Error( 'mbp_pn_confirm', 'Bekräftelse saknas.', [ 'status' => 400 ] );
	}
	$operator = mbp_portal_get_current_user();
	if ( ! is_array( $operator ) ) return new WP_Error( 'mbp_unauthorized', 'Inte inloggad.', [ 'status' => 401 ] );
	$r        = mbp_pn_book_order( $o->get_id(), $operator );
	if ( is_wp_error( $r ) ) return $r;
	return rest_ensure_response( $r );
}

function mbp_pn_route_tracking( WP_REST_Request $req ) {
	$o = mbp_pn_order_or_error( $req );
	if ( is_wp_error( $o ) ) return $o;
	$force = rest_sanitize_boolean( $req->get_param( 'refresh' ) );
	$res   = [ 'out' => null, 'ret' => null ];
	$err   = null;
	foreach ( [ 'out' => '_mbp_pn_out_id', 'ret' => '_mbp_pn_ret_id' ] as $k => $meta ) {
		$id = (string) $o->get_meta( $meta );
		if ( $id === '' ) continue;
		$t = mbp_pn_track( $id, $force );
		if ( is_wp_error( $t ) ) { $err = $t; continue; }
		$res[ $k ] = $t;
	}
	if ( $err && ! $res['out'] && ! $res['ret'] ) return $err;
	return rest_ensure_response( $res + [ 'error' => $err ? $err->get_error_message() : null ] );
}

function mbp_pn_route_labels( WP_REST_Request $req ) {
	$o = mbp_pn_order_or_error( $req );
	if ( is_wp_error( $o ) ) return $o;
	$out = (string) $o->get_meta( '_mbp_pn_label_out' );
	$ret = (string) $o->get_meta( '_mbp_pn_label_ret' );
	if ( $out === '' && $ret === '' ) return new WP_Error( 'mbp_pn_no_labels', 'Inga etiketter sparade för ordern.', [ 'status' => 404 ] );
	$who = mbp_portal_get_current_user();
	if ( is_array( $who ) && function_exists( 'mbp_portal_write_extended_log' ) ) mbp_portal_write_extended_log( 'POSTNORD-ETIKETT', $o->get_id(), $who );
	$resp = rest_ensure_response( [ 'out' => $out ?: null, 'ret' => $ret ?: null, 'orderNumber' => (string) $o->get_order_number() ] );
	$resp->header( 'Cache-Control', 'no-store' );
	return $resp;
}

function mbp_pn_settings_public(): array {
	$s    = mbp_pn_settings();
	$keys = mbp_pn_keys();
	$s['hasKeyProd']    = ! empty( $keys['prod'] );
	$s['hasKeySandbox'] = ! empty( $keys['sandbox'] );
	return $s;
}

function mbp_pn_route_settings_get() {
	return rest_ensure_response( mbp_pn_settings_public() );
}

function mbp_pn_route_settings_put( WP_REST_Request $req ) {
	$in = (array) $req->get_json_params();
	if ( isset( $in['keys'] ) && is_array( $in['keys'] ) ) {
		foreach ( [ 'prod', 'sandbox' ] as $env ) {
			if ( isset( $in['keys'][ $env ] ) && trim( (string) $in['keys'][ $env ] ) !== '' ) {
				if ( ! mbp_pn_set_key( $env, trim( (string) $in['keys'][ $env ] ) ) ) {
					return new WP_Error( 'mbp_pn_bad_key', 'Nyckeln ser inte giltig ut.', [ 'status' => 400 ] );
				}
			}
		}
	}
	mbp_pn_save_settings( $in );
	return rest_ensure_response( mbp_pn_settings_public() );
}

/** Läsbar nyckelkontroll: spårar ett påhittat nummer (skapar och kostar ingenting). */
function mbp_pn_route_settings_check( WP_REST_Request $req ) {
	$env = (string) $req->get_param( 'env' );
	$env = in_array( $env, [ 'prod', 'sandbox' ], true ) ? $env : mbp_pn_settings()['env'];
	$r   = mbp_pn_api( 'GET', '/rest/shipment/v5/trackandtrace/findByIdentifier.json', [ 'id' => '00000000000000000', 'locale' => 'sv' ], null, $env );
	if ( is_wp_error( $r ) ) return rest_ensure_response( [ 'ok' => false, 'env' => $env, 'message' => $r->get_error_message() ] );
	return rest_ensure_response( [ 'ok' => $r['code'] === 200, 'env' => $env, 'message' => $r['code'] === 200 ? 'Nyckeln fungerar.' : mbp_pn_fault_text( $r['data'], $r['code'] ) ] );
}

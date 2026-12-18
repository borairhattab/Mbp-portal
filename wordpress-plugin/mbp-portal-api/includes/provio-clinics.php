<?php
/**
 * Provitalia / minablodprover.se: egen klinikdata från Provio och "närmaste provtagare".
 *
 *   POST /wp-json/mbp/v1/clinics-near
 *   body: { "postcode": "41103" }  eller  { "lat": 57.7, "lng": 11.97 }
 *   svar: { ok, mode, label, approx, clinics: [ { id, name, addr, zip, ort, distanceKm, booking, mobile, hours, phone, tel, bookUrl } ] }
 *   fel:  { ok:false, reason: bad_postcode | bad_position | no_input | no_data | rate }
 *
 * Helt fristående (egen data, egen nyckel): nattlig synk av Provios GET /v1/locations (samma Provio-konto som
 * minablodprover.se alltid haft), sparad i optionen `mbp_provio_data`. Nyckel: MBP_PROVIO_API_KEY i wp-config.php.
 * Inget anrop görs mot Provio vid sidvisning. Inget om patienten sparas eller loggas; postnumret används bara i det anropet.
 *
 * Används av kartsidan minablodprover.se/provitalia/ och av Provitalia (server till server, högst 60 anrop / 15 min / IP).
 * Postnummer -> koordinat: data/se-postcodes.json, byggd av tools/build-se-postcodes.py ur OpenStreetMap-data (ODbL 1.0,
 * © OpenStreetMap contributors) och GeoNames (CC BY 4.0) för postnummer som saknas i OSM-utdraget.
 *
 *  - Manuell synk:  wp eval 'print_r( mbp_provio_sync() );'
 *  - Göteborgskliniken är spärrad (konkurrent, ägarens beslut 2026-11-15, samma som kartans filter "Näsprov").
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const MBP_PROVIO_URL    = 'https://api.provio.nu/v1/locations';
const MBP_PROVIO_OPTION = 'mbp_provio_data';
const MBP_PROVIO_STATUS = 'mbp_provio_status';

/** Kliniker som medvetet inte visas. */
function mbp_provio_blocked_ids(): array {
    return [ '1350e31e-e5f3-4889-8611-b1c4788b2721' => 'Göteborgskliniken (Göteborg Hälsoklinik AB)' ];
}

/** Klinik som ännu inte öppnat eller är spärrad visas inte i listan. */
function mbp_provio_clinic_visible( array $c ): bool {
    if ( isset( $c['id'] ) && isset( mbp_provio_blocked_ids()[ $c['id'] ] ) ) return false;
    return ( $c['status'] ?? 'active' ) !== 'in_progress';
}

/* ============================================================
   NORMALISERING
   ============================================================ */

/** Kompakta öppettider av Provios `weekly`: "mån–fre 08:00–16:00, lör 09:00–12:00". Tom sträng om inget går att läsa. */
function mbp_provio_fmt_hours( $weekly ) {
    if ( ! is_array( $weekly ) || ! $weekly ) return '';
    $names = [ 'monday' => 'mån', 'tuesday' => 'tis', 'wednesday' => 'ons', 'thursday' => 'tors',
               'friday' => 'fre', 'saturday' => 'lör', 'sunday' => 'sön' ];
    $by = [];
    foreach ( $weekly as $r ) {
        $d = is_array( $r ) ? (string) ( $r['day'] ?? '' ) : '';
        $o = is_array( $r ) ? (string) ( $r['opens'] ?? '' ) : '';
        $c = is_array( $r ) ? (string) ( $r['closes'] ?? '' ) : '';
        if ( ! isset( $names[ $d ] ) || ! preg_match( '/^\d{2}:\d{2}$/', $o ) || ! preg_match( '/^\d{2}:\d{2}$/', $c ) ) continue;
        $by[ $d ][] = $o . '–' . $c;
    }
    if ( ! $by ) return '';
    $groups = [];
    $gi     = null;
    foreach ( array_keys( $names ) as $d ) {
        if ( ! isset( $by[ $d ] ) ) { $gi = null; continue; }
        sort( $by[ $d ] );
        $sig = implode( ' & ', $by[ $d ] );
        if ( $gi !== null && $groups[ $gi ]['sig'] === $sig ) {
            $groups[ $gi ]['to'] = $d;
        } else {
            $groups[] = [ 'from' => $d, 'to' => $d, 'sig' => $sig ];
            $gi = count( $groups ) - 1;
        }
    }
    $parts = [];
    foreach ( array_slice( $groups, 0, 4 ) as $g ) {
        $label   = $g['from'] === $g['to'] ? $names[ $g['from'] ] : $names[ $g['from'] ] . '–' . $names[ $g['to'] ];
        $parts[] = $label . ' ' . $g['sig'];
    }
    return implode( ', ', $parts ) . ( count( $groups ) > 4 ? ' …' : '' );
}

/**
 * Telefonfältet är fritext hos Provio ("Boka tid genom att ringa 026107560" förekommer). Bara värden som
 * ser ut som ett rent telefonnummer används. Returnerar [ visningstext, tel-länk ] eller [ '', '' ].
 */
function mbp_provio_clean_phone( $raw ) {
    $raw = trim( (string) $raw );
    if ( $raw === '' || ! preg_match( '/^[+0-9()\s.\-]{6,24}$/', $raw ) ) return [ '', '' ];
    $raw    = str_replace( '(0)', '', $raw );
    $digits = preg_replace( '/[^0-9+]/', '', $raw );
    if ( strlen( preg_replace( '/\D/', '', $digits ) ) < 6 ) return [ '', '' ];
    $disp = preg_replace( '/^\+46\s*/', '0', $raw );   // +46 70 … -> 070 …
    return [ trim( $disp ), $digits ];
}

/** Ett Provio-objekt -> vår kompakta post. Null om id/namn saknas. */
function mbp_provio_normalise( $l ) {
    if ( ! is_array( $l ) || empty( $l['id'] ) || empty( $l['name'] ) ) return null;
    $a     = is_array( $l['address'] ?? null ) ? $l['address'] : [];
    $line1 = trim( (string) ( $a['line1'] ?? '' ) );
    $line2 = rtrim( trim( (string) ( $a['line2'] ?? '' ) ), ' .' );
    $addr  = $line1;
    // Radtillägget ("Plan 4", "ICA Tornet") är ofta till hjälp, men ibland en hel vägbeskrivning – då utelämnas det.
    if ( $line2 !== '' && mb_strlen( $line2 ) <= 40 ) $addr = $addr !== '' ? $addr . ', ' . $line2 : $line2;
    if ( $addr === '' ) $addr = trim( explode( ',', (string) ( $a['display'] ?? '' ) )[0] );

    $zd  = preg_replace( '/\D/', '', (string) ( $a['postcode'] ?? '' ) );
    $zip = strlen( $zd ) === 5 ? substr( $zd, 0, 3 ) . ' ' . substr( $zd, 3 ) : trim( (string) ( $a['postcode'] ?? '' ) );
    $ort = trim( preg_replace( '/,\s*Sverige$/u', '', (string) ( $a['city'] ?? '' ) ) );

    $sv = function ( $list ) {
        $out = [];
        foreach ( (array) $list as $x ) {
            $t = is_array( $x ) ? trim( (string) ( $x['sv'] ?? '' ) ) : '';
            if ( $t !== '' ) $out[] = $t;
        }
        return $out;
    };
    $booking = $sv( $l['booking_types'] ?? [] );
    $mobile  = in_array( 'Mobil enhet', $sv( $l['location_types'] ?? [] ), true )
            || false !== stripos( (string) $l['name'], 'mobil vårdenhet' );

    $oh     = is_array( $l['opening_hours'] ?? null ) ? $l['opening_hours'] : [];
    $weekly = $oh['weekly'] ?? [];
    if ( ! $weekly ) {
        foreach ( (array) ( $oh['periods'] ?? [] ) as $p ) {
            if ( ! empty( $p['is_default'] ) && ! empty( $p['weekly'] ) ) { $weekly = $p['weekly']; break; }
        }
    }

    $contact = is_array( $l['contact'] ?? null ) ? $l['contact'] : [];
    list( $phone, $tel ) = mbp_provio_clean_phone( $contact['phone'] ?? '' );
    $book = trim( (string) ( $l['booking_url'] ?? '' ) );
    if ( ! preg_match( '#^https://[^\s]+$#i', $book ) ) $book = '';

    $co = is_array( $l['coordinates'] ?? null ) ? $l['coordinates'] : [];
    return [
        'id'          => (string) $l['id'],
        'name'        => trim( (string) $l['name'] ),
        'addr'        => $addr,
        'zip'         => $zip,
        'ort'         => $ort,
        'county'      => trim( (string) ( $l['county'] ?? '' ) ),
        'lat'         => isset( $co['lat'] ) ? round( (float) $co['lat'], 5 ) : null,
        'lng'         => isset( $co['lng'] ) ? round( (float) $co['lng'], 5 ) : null,
        'phone'       => $phone,
        'tel'         => $tel,
        'book_url'    => $book,
        'booking'     => $booking,
        'hours'       => mbp_provio_fmt_hours( $weekly ),
        'mobile'      => $mobile,
        'status'      => (string) ( $l['status'] ?? 'active' ),
        'active_from' => $l['active_from'] ?? null,
        'last_day'    => $l['last_day_shown'] ?? null,
    ];
}


/* ============================================================
   HÄMTNING OCH SYNK
   ============================================================ */

/** Rå lista av Provio-platser, eller WP_Error. */
function mbp_provio_fetch() {
    if ( ! defined( 'MBP_PROVIO_API_KEY' ) || ! MBP_PROVIO_API_KEY ) {
        return new WP_Error( 'no_key', 'MBP_PROVIO_API_KEY saknas i wp-config.php.' );
    }
    $res = wp_remote_get( MBP_PROVIO_URL, [
        'timeout'    => 25,
        'user-agent' => 'minablodprover.se/provio-sync',
        'headers'    => [ 'Authorization' => 'Bearer ' . MBP_PROVIO_API_KEY, 'Accept' => 'application/json' ],
    ] );
    if ( is_wp_error( $res ) ) return $res;
    $code = (int) wp_remote_retrieve_response_code( $res );
    if ( $code !== 200 ) return new WP_Error( 'http_' . $code, 'Provio svarade HTTP ' . $code . '.' );
    $json = json_decode( wp_remote_retrieve_body( $res ), true );
    if ( ! is_array( $json ) || ! isset( $json['locations'] ) || ! is_array( $json['locations'] ) ) {
        return new WP_Error( 'bad_json', 'Oväntat svar från Provio (ingen locations-lista).' );
    }
    return $json['locations'];
}

/**
 * Hämtar, normaliserar och sparar. Gamla datan behålls vid fel eller om antalet platser rasar.
 * @return array{ok:bool, count?:int, reason?:string, message?:string}
 */
function mbp_provio_sync(): array {
    $old    = get_option( MBP_PROVIO_OPTION, [] );
    $oldmap = ( is_array( $old ) && is_array( $old['map'] ?? null ) ) ? $old['map'] : [];
    $st     = get_option( MBP_PROVIO_STATUS, [] );
    $st     = is_array( $st ) ? $st : [];

    $fail = function ( string $reason, string $msg ) use ( $st ) {
        $st['fails']      = (int) ( $st['fails'] ?? 0 ) + 1;
        $st['last_error'] = gmdate( 'c' ) . ' ' . $reason . ': ' . $msg;
        update_option( MBP_PROVIO_STATUS, $st, false );
        if ( $st['fails'] === 3 && function_exists( 'wp_mail' ) ) {
            @wp_mail( get_option( 'admin_email' ), 'Provio-synken på minablodprover.se har misslyckats 3 nätter i rad',
                "Närmaste-provtagare på /provitalia/ visar fortfarande den senast sparade listan.\n\nSenaste fel: " . $st['last_error'] . "\n\nKör manuellt: wp eval 'print_r( mbp_provio_sync() );'" );
        }
        return [ 'ok' => false, 'reason' => $reason, 'message' => $msg ];
    };

    $raw = mbp_provio_fetch();
    if ( is_wp_error( $raw ) ) return $fail( $raw->get_error_code(), $raw->get_error_message() );

    $map = [];
    foreach ( $raw as $l ) {
        $n = mbp_provio_normalise( $l );
        if ( $n ) $map[ $n['id'] ] = $n;
    }
    $floor = $oldmap ? max( 20, (int) floor( count( $oldmap ) * 0.6 ) ) : 20;
    if ( count( $map ) < $floor ) {
        return $fail( 'too_few', 'Provio gav bara ' . count( $map ) . ' platser (förväntade minst ' . $floor . '). Gamla listan behålls.' );
    }

    update_option( MBP_PROVIO_OPTION, [ 'map' => $map, 'synced_at' => gmdate( 'c' ), 'count' => count( $map ) ], false );
    update_option( MBP_PROVIO_STATUS, [ 'fails' => 0, 'last_ok' => gmdate( 'c' ), 'last_error' => $st['last_error'] ?? '' ], false );
    $GLOBALS['mbp_provio_cache'] = null;
    return [ 'ok' => true, 'count' => count( $map ) ];
}

/** Sparade platser: id => post. Tom array om ingen synk körts än. */
function mbp_provio_clinics(): array {
    if ( isset( $GLOBALS['mbp_provio_cache'] ) && is_array( $GLOBALS['mbp_provio_cache'] ) ) return $GLOBALS['mbp_provio_cache'];
    $d = get_option( MBP_PROVIO_OPTION, [] );
    return $GLOBALS['mbp_provio_cache'] = ( is_array( $d ) && is_array( $d['map'] ?? null ) ) ? $d['map'] : [];
}

add_action( 'mbp_provio_sync_event', 'mbp_provio_sync' );
add_action( 'init', static function () {
    if ( function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( 'mbp_provio_sync_event' ) ) {
        wp_schedule_event( time() + 300, 'daily', 'mbp_provio_sync_event' );
    }
} );

/* ============================================================
   POSTNUMMER, AVSTÅND, SÖKNING
   ============================================================ */

function mbp_provio_postcode_table(): array {
    static $t = null;
    if ( $t !== null ) return $t;
    $file = defined( 'MBP_PROVIO_POSTCODES_FILE' ) ? MBP_PROVIO_POSTCODES_FILE : MBP_PORTAL_DIR . 'data/se-postcodes.json';
    $raw  = is_readable( $file ) ? (string) file_get_contents( $file ) : '';
    $d    = json_decode( $raw, true );
    return $t = ( is_array( $d ) ? $d : [] );
}

/**
 * Postnummer (5 siffror) -> [ lat, lng, exact(bool) ] eller null.
 * Tabellen (data/se-postcodes.json) har [lat, lng] för exakt plats och [lat, lng, 0] för ungefärlig (grannpostnummers mitt
 * eller ortens mitt). Saknas numret helt används snittet av närmaste prefix, helst av tabellens exakta poster.
 */
function mbp_provio_postcode_point( string $zip ): ?array {
    $zip = preg_replace( '/\D/', '', $zip );
    if ( strlen( $zip ) !== 5 ) return null;
    $t = mbp_provio_postcode_table();
    if ( ! $t ) return null;
    if ( isset( $t[ $zip ] ) ) return [ (float) $t[ $zip ][0], (float) $t[ $zip ][1], ! ( isset( $t[ $zip ][2] ) && (int) $t[ $zip ][2] === 0 ) ];
    foreach ( [ 4, 3 ] as $n ) {
        $pre = substr( $zip, 0, $n );
        $sum = [ 'x' => [ 0.0, 0.0, 0 ], 'a' => [ 0.0, 0.0, 0 ] ];   // x = exakta poster, a = alla
        foreach ( $t as $k => $p ) {
            if ( strncmp( (string) $k, $pre, $n ) !== 0 ) continue;
            $sum['a'][0] += $p[0]; $sum['a'][1] += $p[1]; $sum['a'][2]++;
            if ( ! ( isset( $p[2] ) && (int) $p[2] === 0 ) ) { $sum['x'][0] += $p[0]; $sum['x'][1] += $p[1]; $sum['x'][2]++; }
        }
        $use = $sum['x'][2] ? $sum['x'] : $sum['a'];
        if ( $use[2] ) return [ $use[0] / $use[2], $use[1] / $use[2], false ];
    }
    return null;
}

/** Fågelvägen i km (haversine). */
function mbp_provio_haversine_km( float $lat1, float $lng1, float $lat2, float $lng2 ): float {
    $r = 6371.0;
    $d_lat = deg2rad( $lat2 - $lat1 );
    $d_lng = deg2rad( $lng2 - $lng1 );
    $a = sin( $d_lat / 2 ) ** 2 + cos( deg2rad( $lat1 ) ) * cos( deg2rad( $lat2 ) ) * sin( $d_lng / 2 ) ** 2;
    return 2 * $r * asin( min( 1.0, sqrt( $a ) ) );
}

/** Sorterade närmaste kliniker från en punkt. Ren funktion över en klinik-array (testbar). */
function mbp_provio_nearest( array $clinics, float $lat, float $lng, int $limit = 8 ): array {
    $rows = [];
    foreach ( $clinics as $c ) {
        if ( ! is_array( $c ) || ! mbp_provio_clinic_visible( $c ) ) continue;
        if ( ! isset( $c['lat'], $c['lng'] ) || ! is_numeric( $c['lat'] ) || ! is_numeric( $c['lng'] ) ) continue;
        $clat = (float) $c['lat']; $clng = (float) $c['lng'];
        if ( abs( $clat ) < 0.0001 && abs( $clng ) < 0.0001 ) continue;
        $dist = mbp_provio_haversine_km( $lat, $lng, $clat, $clng );
        $book = (string) ( $c['book_url'] ?? '' );
        $rows[] = [
            'id'         => (string) ( $c['id'] ?? '' ),
            'name'       => (string) ( $c['name'] ?? '' ),
            'addr'       => (string) ( $c['addr'] ?? '' ),
            'zip'        => (string) ( $c['zip'] ?? '' ),
            'ort'        => (string) ( $c['ort'] ?? '' ),
            'distanceKm' => round( $dist, 1 ),
            'booking'    => array_values( array_filter( array_map( 'strval', (array) ( $c['booking'] ?? [] ) ) ) ),
            'mobile'     => ! empty( $c['mobile'] ),
            'hours'      => (string) ( $c['hours'] ?? '' ),
            'phone'      => (string) ( $c['phone'] ?? '' ),
            'tel'        => (string) ( $c['tel'] ?? '' ),
            'bookUrl'    => ( stripos( $book, 'https://' ) === 0 ) ? $book : '',
            '_d'         => $dist,
        ];
    }
    usort( $rows, static function ( $a, $b ) { return $a['_d'] <=> $b['_d']; } );
    $rows = array_slice( $rows, 0, max( 1, $limit ) );
    foreach ( $rows as &$r ) unset( $r['_d'] );
    return $rows;
}

/* ============================================================
   REST
   ============================================================ */

add_action( 'rest_api_init', function () {
    register_rest_route( 'mbp/v1', '/clinics-near', [
        'methods'             => 'POST',
        'callback'            => 'mbp_provio_rest_clinics_near',
        'permission_callback' => '__return_true',
    ] );
} );

function mbp_provio_nocache( $res ) {
    if ( method_exists( $res, 'header' ) ) {
        $res->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
        $res->header( 'Pragma', 'no-cache' );
        $res->header( 'Expires', '0' );
    }
    return $res;
}

function mbp_provio_rest_clinics_near( WP_REST_Request $req ) {
    $ip  = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
    $key = 'mbp_near_rl_' . md5( $ip );
    $n   = (int) get_transient( $key );
    if ( $n >= 60 ) return mbp_provio_nocache( new WP_REST_Response( [ 'ok' => false, 'reason' => 'rate' ], 429 ) );
    set_transient( $key, $n + 1, 15 * MINUTE_IN_SECONDS );

    $body = $req->get_json_params();
    $body = is_array( $body ) ? $body : [];

    $lat = $lng = null; $mode = ''; $label = ''; $approx = false;
    if ( isset( $body['lat'], $body['lng'] ) && is_numeric( $body['lat'] ) && is_numeric( $body['lng'] ) ) {
        $lat = (float) $body['lat']; $lng = (float) $body['lng'];
        if ( $lat < 40 || $lat > 80 || $lng < -10 || $lng > 40 ) {
            return mbp_provio_nocache( new WP_REST_Response( [ 'ok' => false, 'reason' => 'bad_position' ], 400 ) );
        }
        $mode = 'position';
    } elseif ( isset( $body['postcode'] ) ) {
        $zip = preg_replace( '/\D/', '', (string) $body['postcode'] );
        $pt  = mbp_provio_postcode_point( $zip );
        if ( ! $pt ) return mbp_provio_nocache( new WP_REST_Response( [ 'ok' => false, 'reason' => 'bad_postcode' ], 200 ) );
        $lat = $pt[0]; $lng = $pt[1]; $approx = ! $pt[2];
        $mode  = 'postcode';
        $label = substr( $zip, 0, 3 ) . ' ' . substr( $zip, 3, 2 );
    } else {
        return mbp_provio_nocache( new WP_REST_Response( [ 'ok' => false, 'reason' => 'no_input' ], 400 ) );
    }

    $clinics = mbp_provio_clinics();
    if ( ! $clinics ) return mbp_provio_nocache( new WP_REST_Response( [ 'ok' => false, 'reason' => 'no_data' ], 200 ) );

    return mbp_provio_nocache( new WP_REST_Response( [
        'ok'      => true,
        'mode'    => $mode,
        'label'   => $label,
        'approx'  => $approx,
        'clinics' => mbp_provio_nearest( $clinics, $lat, $lng, 8 ),
    ], 200 ) );
}

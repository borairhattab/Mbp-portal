<?php
/**
 * Partner-API (Provitalia), steg 2: API-nycklar, paketlista och orderskapande.
 *
 * Server-till-server, ingen webbläsare: anrop autentiseras med en API-nyckel
 * (Authorization: Bearer <nyckel> eller X-Api-Key) och går aldrig via portalens
 * sessionscookie. Nycklarna skapas/spärras av ägaren i portalen (2FA-skyddat) och
 * lagras bara som SHA-256-hash; hela nyckeln visas en enda gång när den skapas.
 *
 * Slutpunkter (namnrymd mbp/v1):
 *   GET  /partner/packages              paketlista med ingående prover + patientinstruktion
 *   POST /partner/orders                skapa order (idempotent på partner_order_id)
 *   GET  /partner/orders/{id}           status för en order (id = partner_order_id)
 *   GET/POST/PATCH /partner-keys[...]   nyckelhantering, bara ägare i portalen
 *
 * Ordrar skapas direkt som "processing" (aldrig "completed", se includes/provitalia.php)
 * med _mbp_brand = provitalia, så alla kundmejl är spärrade och adminmejlet "Ny
 * beställning" går ut som vanligt. Personnumret krypteras som i övriga flöden.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const MBP_PARTNER_DB_VERSION   = '1';
const MBP_PARTNER_RATE_PER_MIN = 120;   // anrop per nyckel och minut
const MBP_PARTNER_MAX_FAILS    = 10;    // felaktiga nycklar per IP och 15 min

/* =============================================================
   TABELL
   ============================================================= */

function mbp_partner_keys_table(): string {
    global $wpdb;
    return $wpdb->prefix . 'mbp_partner_keys';
}

/** Skapar tabellen första gången (pluginet är redan aktivt, så activation-hooken räcker inte). */
function mbp_partner_ensure_table(): void {
    if ( get_option( 'mbp_partner_db_version' ) === MBP_PARTNER_DB_VERSION ) return;
    global $wpdb;
    $table   = mbp_partner_keys_table();
    $charset = $wpdb->get_charset_collate();
    $sql = "CREATE TABLE {$table} (
        id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        partner      VARCHAR(32)     NOT NULL DEFAULT 'provitalia',
        label        VARCHAR(100)    NOT NULL DEFAULT '',
        key_prefix   VARCHAR(16)     NOT NULL DEFAULT '',
        key_hash     CHAR(64)        NOT NULL,
        ip_allowlist TEXT            NULL,
        created_at   DATETIME        NOT NULL,
        created_by   BIGINT UNSIGNED NULL DEFAULT NULL,
        last_used_at DATETIME        NULL DEFAULT NULL,
        last_used_ip VARCHAR(64)     NULL DEFAULT NULL,
        revoked_at   DATETIME        NULL DEFAULT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY key_hash (key_hash)
    ) {$charset};";
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql );
    update_option( 'mbp_partner_db_version', MBP_PARTNER_DB_VERSION, true );
}

/* =============================================================
   NYCKLAR (rena hjälpfunktioner)
   ============================================================= */

function mbp_partner_generate_key(): string {
    return 'mbpk_' . bin2hex( random_bytes( 24 ) );
}

function mbp_partner_hash_key( string $key ): string {
    return hash( 'sha256', $key );
}

/** Plockar nyckeln ur Authorization: Bearer … eller X-Api-Key. Tom sträng om ingen finns. */
function mbp_partner_extract_key( string $authorization, string $x_api_key ): string {
    if ( preg_match( '/^\s*Bearer\s+(\S+)\s*$/i', $authorization, $m ) ) return $m[1];
    return trim( $x_api_key );
}

/** Rensar en IP-lista (komma/mellanslag/radbrytning) till giltiga IP-adresser eller IPv4-CIDR. Ogiltiga poster returneras i $bad. */
function mbp_partner_parse_allowlist( string $raw, array &$bad = [] ): array {
    $out = [];
    foreach ( preg_split( '/[\s,;]+/', trim( $raw ) ) as $item ) {
        if ( $item === '' ) continue;
        if ( filter_var( $item, FILTER_VALIDATE_IP ) ) { $out[] = $item; continue; }
        if ( preg_match( '#^(\d{1,3}(?:\.\d{1,3}){3})/(\d{1,2})$#', $item, $m )
             && filter_var( $m[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) && (int) $m[2] <= 32 ) { $out[] = $item; continue; }
        $bad[] = $item;
    }
    return array_values( array_unique( $out ) );
}

function mbp_partner_ip_allowed( string $ip, array $allowlist ): bool {
    if ( ! $allowlist ) return true; // tom lista = ingen begränsning
    foreach ( $allowlist as $entry ) {
        if ( strpos( $entry, '/' ) === false ) {
            if ( inet_pton( $entry ) !== false && inet_pton( $ip ) === inet_pton( $entry ) ) return true;
            continue;
        }
        [ $net, $bits ] = explode( '/', $entry );
        $ipl = ip2long( $ip ); $netl = ip2long( $net );
        if ( $ipl === false || $netl === false ) continue;
        $mask = (int) $bits === 0 ? 0 : ( -1 << ( 32 - (int) $bits ) );
        if ( ( $ipl & $mask ) === ( $netl & $mask ) ) return true;
    }
    return false;
}

/** Anroparens IP. Bara REMOTE_ADDR: X-Forwarded-For skickas av klienten och kan förfalskas. */
function mbp_partner_remote_ip(): string {
    $ip = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
    return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : 'okänd';
}

/* =============================================================
   AUTENTISERING (permission_callback för /partner/*)
   ============================================================= */

/**
 * Retry-After på 429 (Provitalias krav K21). Autentiseringen ligger i en permission_callback som bara kan
 * returnera ett WP_Error, så väntetiden sparas här och sätts som rubrik av filtret nedan.
 */
function mbp_partner_note_retry_after( int $seconds ): void {
    $GLOBALS['mbp_partner_retry_after'] = max( 1, $seconds );
}

/** Sekunder kvar av IP-spärren efter för många felaktiga nycklar (högst 15 minuter). */
function mbp_partner_fail_block_seconds( string $fail_key ): int {
    $left = (int) get_option( '_transient_timeout_' . $fail_key ) - time();
    return $left > 0 ? min( 15 * MINUTE_IN_SECONDS, $left ) : 15 * MINUTE_IN_SECONDS;
}

/** rest_post_dispatch-filter: lägger Retry-After (hela sekunder) på ett 429-svar från /partner/-autentiseringen. */
function mbp_partner_add_retry_after_header( $result ) {
    if ( isset( $GLOBALS['mbp_partner_retry_after'] ) ) {
        $seconds = (int) $GLOBALS['mbp_partner_retry_after'];
        unset( $GLOBALS['mbp_partner_retry_after'] );
        if ( $result instanceof WP_REST_Response && $result->get_status() === 429 && $seconds > 0 ) {
            $result->header( 'Retry-After', (string) $seconds );
        }
    }
    return $result;
}

function mbp_partner_authenticate( WP_REST_Request $req ) {
    mbp_partner_ensure_table();
    global $wpdb;
    $ip      = mbp_partner_remote_ip();
    $fail_key = 'mbp_pv_fail_' . md5( $ip );

    if ( (int) get_transient( $fail_key ) >= MBP_PARTNER_MAX_FAILS ) {
        mbp_partner_note_retry_after( mbp_partner_fail_block_seconds( $fail_key ) );
        return new WP_Error( 'rate_limited', 'För många felaktiga försök. Vänta en stund.', [ 'status' => 429 ] );
    }

    $key = mbp_partner_extract_key( (string) $req->get_header( 'authorization' ), (string) $req->get_header( 'x_api_key' ) );
    $row = null;
    if ( $key !== '' ) {
        $row = $wpdb->get_row(
            $wpdb->prepare( 'SELECT * FROM ' . mbp_partner_keys_table() . ' WHERE key_hash = %s', mbp_partner_hash_key( $key ) ),
            ARRAY_A
        );
    }
    if ( ! $row || $row['revoked_at'] !== null ) {
        set_transient( $fail_key, (int) get_transient( $fail_key ) + 1, 15 * MINUTE_IN_SECONDS );
        return new WP_Error( 'invalid_api_key', 'Ogiltig eller spärrad API-nyckel.', [ 'status' => 401 ] );
    }

    $raw_allow = trim( (string) $row['ip_allowlist'] );
    $allow     = mbp_partner_parse_allowlist( $raw_allow );
    // En lista som finns men inte går att tolka ska neka alla (säkerhetsregler misslyckas stängt),
    // inte tolkas som "ingen begränsning".
    if ( ( $raw_allow !== '' && ! $allow ) || ! mbp_partner_ip_allowed( $ip, $allow ) ) {
        return new WP_Error( 'ip_not_allowed', 'Anropet kommer från en IP-adress som inte är tillåten för nyckeln.', [ 'status' => 403 ] );
    }

    $rl = 'mbp_pv_rl_' . $row['id'] . '_' . gmdate( 'YmdHi' );
    $n  = (int) get_transient( $rl ) + 1;
    set_transient( $rl, $n, 2 * MINUTE_IN_SECONDS );
    if ( $n > MBP_PARTNER_RATE_PER_MIN ) {
        mbp_partner_note_retry_after( 60 - ( time() % 60 ) ); // räknefönstret är kalenderminuten (gmdate YmdHi)
        return new WP_Error( 'rate_limited', 'För många anrop per minut.', [ 'status' => 429 ] );
    }

    $wpdb->update( mbp_partner_keys_table(),
        [ 'last_used_at' => current_time( 'mysql' ), 'last_used_ip' => $ip ],
        [ 'id' => (int) $row['id'] ], [ '%s', '%s' ], [ '%d' ] );
    $GLOBALS['mbp_partner_key'] = $row;
    return true;
}

/* =============================================================
   VALIDERING
   ============================================================= */

function mbp_partner_valid_partner_order_id( $v ): bool {
    return is_string( $v ) && (bool) preg_match( '/^[A-Za-z0-9._:\-]{1,64}$/', $v );
}

/** Svenskt person-/samordningsnummer: 12 siffror, Luhn på de sista 10, giltigt datum (samordningsnummer = dag + 60). */
function mbp_partner_valid_pnr12( string $pnr12 ): bool {
    if ( ! preg_match( '/^\d{12}$/', $pnr12 ) ) return false;
    if ( ! mbp_portal_niptonline_pnr_luhn_ok( substr( $pnr12, 2 ) ) ) return false;
    $y = (int) substr( $pnr12, 0, 4 ); $m = (int) substr( $pnr12, 4, 2 ); $d = (int) substr( $pnr12, 6, 2 );
    if ( $d > 60 ) $d -= 60;
    return $y >= 1900 && $y <= (int) gmdate( 'Y' ) && checkdate( $m, $d, $y );
}

/** Telefon: siffror med valfritt inledande +; 7–15 siffror. Returnerar rensat nummer eller ''. */
function mbp_partner_clean_phone( $v ): string {
    if ( ! is_string( $v ) ) return '';
    $p = preg_replace( '/[^\d+]/', '', $v );
    if ( substr_count( (string) $p, '+' ) > 1 || strpos( (string) $p, '+' ) > 0 ) return '';
    $digits = preg_replace( '/\D/', '', (string) $p );
    return ( strlen( $digits ) >= 7 && strlen( $digits ) <= 15 ) ? $p : '';
}

/**
 * Validerar och rensar patientfälten. Returnerar [ $clean, $errors ]; $errors är fält => meddelande.
 */
function mbp_partner_validate_patient( $patient ): array {
    $errors = []; $clean = [];
    if ( ! is_array( $patient ) ) return [ [], [ 'patient' => 'Objektet patient saknas.' ] ];

    foreach ( [ 'first_name' => 'Förnamn', 'last_name' => 'Efternamn' ] as $f => $label ) {
        $v = isset( $patient[ $f ] ) && is_string( $patient[ $f ] ) ? trim( sanitize_text_field( $patient[ $f ] ) ) : '';
        if ( $v === '' || mb_strlen( $v ) > 60 ) $errors[ "patient.$f" ] = "$label krävs (högst 60 tecken).";
        else $clean[ $f ] = $v;
    }
    $email = isset( $patient['email'] ) && is_string( $patient['email'] ) ? sanitize_email( $patient['email'] ) : '';
    if ( $email === '' || ! is_email( $email ) ) $errors['patient.email'] = 'Ogiltig e-postadress.';
    else $clean['email'] = $email;

    $phone = mbp_partner_clean_phone( $patient['phone'] ?? null );
    if ( $phone === '' ) $errors['patient.phone'] = 'Ogiltigt telefonnummer.';
    else $clean['phone'] = $phone;

    $pnr12 = mbp_portal_niptonline_pnr_normalize12( (string) ( $patient['personnummer'] ?? '' ) );
    if ( ! mbp_partner_valid_pnr12( $pnr12 ) ) $errors['patient.personnummer'] = 'Ogiltigt personnummer. Formatet är ÅÅÅÅMMDD-XXXX.';
    else $clean['pnr12'] = $pnr12;

    // Valfria mått (labbet räknar eGFR med dem): längd i cm och vikt i kg. Tal eller text; komma eller punkt som decimaltecken.
    foreach ( [ 'height_cm' => [ 50, 250, 'Längd (cm)' ], 'weight_kg' => [ 10, 400, 'Vikt (kg)' ] ] as $f => [ $lo, $hi, $label ] ) {
        if ( ! array_key_exists( $f, $patient ) || $patient[ $f ] === null || $patient[ $f ] === '' ) continue;
        $raw = $patient[ $f ];
        if ( is_string( $raw ) ) $raw = str_replace( ',', '.', trim( $raw ) );
        $num = ( is_int( $raw ) || is_float( $raw ) || ( is_string( $raw ) && preg_match( '/^\d{1,3}(\.\d{1,2})?$/', $raw ) ) ) ? (float) $raw : null;
        if ( $num === null || $num < $lo || $num > $hi ) { $errors[ "patient.$f" ] = "$label måste vara ett tal mellan $lo och $hi."; continue; }
        $clean[ $f ] = $f === 'height_cm' ? (int) round( $num ) : round( $num, 1 );
    }

    return [ $clean, $errors ];
}

/* =============================================================
   PAKET
   ============================================================= */

/** Hittar den publicerade Provitalia-produkten med den paketnyckeln, eller null. */
function mbp_partner_find_package( string $key ): ?WC_Product {
    if ( ! preg_match( '/^[a-z0-9][a-z0-9_-]{1,39}$/', $key ) ) return null;
    $ids = get_posts( [
        'post_type'   => 'product',
        'post_status' => 'publish',
        'numberposts' => 1,
        'fields'      => 'ids',
        'meta_query'  => [
            [ 'key' => '_mbp_partner', 'value' => 'provitalia' ],
            [ 'key' => '_mbp_partner_package_key', 'value' => $key ],
        ],
    ] );
    $p = $ids ? wc_get_product( (int) $ids[0] ) : null;
    return $p instanceof WC_Product ? $p : null;
}

/** Proverna i ett paket (från produktens _mbp_package_tests mot provkatalogen). */
function mbp_partner_package_tests( WC_Product $product ): array {
    global $wpdb;
    $raw   = $product->get_meta( '_mbp_package_tests' );
    $koder = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
    if ( ! is_array( $koder ) || ! $koder ) return [];
    $ph   = implode( ',', array_fill( 0, count( $koder ), '%s' ) );
    $rows = $wpdb->get_results(
        $wpdb->prepare( "SELECT kod, namn, material, kategori, visningsnamn FROM {$wpdb->prefix}mbp_portal_catalog WHERE kod IN ({$ph}) ORDER BY kategori, namn", ...$koder ),
        ARRAY_A
    ) ?: [];
    return array_map( static fn( $r ) => [
        'code'     => $r['kod'],
        'name'     => $r['visningsnamn'] !== '' && $r['visningsnamn'] !== null ? $r['visningsnamn'] : $r['namn'],
        'material' => $r['material'],
        'category' => $r['kategori'],
    ], $rows );
}

function mbp_partner_packages( WP_REST_Request $req ) {
    $ids = get_posts( [
        'post_type'   => 'product',
        'post_status' => 'publish',
        'numberposts' => 200,
        'fields'      => 'ids',
        'meta_query'  => [ [ 'key' => '_mbp_partner', 'value' => 'provitalia' ] ],
    ] );
    $out = [];
    foreach ( $ids as $id ) {
        $p = wc_get_product( (int) $id );
        if ( ! $p ) continue;
        $key = (string) $p->get_meta( '_mbp_partner_package_key' );
        if ( $key === '' ) continue;
        $out[] = [
            'package'             => $key,
            'name'                => $p->get_name(),
            'patient_instruction' => (string) $p->get_meta( '_mbp_partner_patient_instruction' ),
            'tests'               => mbp_partner_package_tests( $p ),
        ];
    }
    return rest_ensure_response( [ 'packages' => $out ] );
}

/* =============================================================
   ORDRAR
   ============================================================= */

/** Befintlig Provitalia-order för partnerns eget order-id, eller null. */
function mbp_partner_find_order( string $partner_order_id ): ?WC_Order {
    $found = wc_get_orders( [
        'limit'      => 1,
        'meta_key'   => '_mbp_partner_order_id',
        'meta_value' => $partner_order_id,
    ] );
    foreach ( $found as $o ) {
        if ( mbp_portal_is_provitalia_order( $o ) ) return $o;
    }
    return null;
}

/** Statusen Provitalia ser: received -> referral_sent -> result_ready -> completed (kvitterat), eller cancelled. */
function mbp_partner_order_status( WC_Order $order ): string {
    if ( in_array( $order->get_status(), [ 'cancelled', 'failed', 'refunded' ], true ) ) return 'cancelled';
    if ( $order->get_meta( '_mbp_pv_result_acked_at' ) ) return 'completed';
    if ( $order->get_meta( '_mbp_pv_result' ) ) return 'result_ready';
    if ( $order->get_meta( '_mbp_remisser_done_at' ) ) return 'referral_sent'; // "Remisser skickade" (Giddir + LabPortalen)
    return 'received';
}

function mbp_partner_order_view( WC_Order $order ): array {
    $created = $order->get_date_created();
    $view = [
        'partner_order_id' => (string) $order->get_meta( '_mbp_partner_order_id' ),
        'order_number'     => (string) $order->get_order_number(),
        'package'          => (string) $order->get_meta( '_mbp_partner_package_key' ),
        'status'           => mbp_partner_order_status( $order ),
        'created_at'       => $created ? gmdate( 'c', $created->getTimestamp() ) : null,
    ];
    $raw = $order->get_meta( '_mbp_pv_result' );
    $m   = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
    if ( is_array( $m ) && ! empty( $m['file'] ) && ! $order->get_meta( '_mbp_pv_result_purged_at' ) ) {
        $ver = max( 1, (int) ( $m['versions'] ?? 1 ) );
        $view['result'] = [
            'uploaded_at'  => $m['uploaded_at'] ?? null,
            'size'         => (int) ( $m['size'] ?? 0 ),
            'sha256'       => $m['sha256'] ?? null,
            'version'      => $ver,
            'corrected_at' => $ver > 1 ? ( $m['uploaded_at'] ?? null ) : null,
        ];
    }
    if ( function_exists( 'mbp_pv_corr_latest' ) && ( $c = mbp_pv_corr_latest( $order ) ) ) $view['correction'] = mbp_pv_corr_public( $c );
    return $view;
}

function mbp_partner_get_order( WP_REST_Request $req ) {
    $pid = (string) $req['partner_order_id'];
    $order = mbp_partner_valid_partner_order_id( $pid ) ? mbp_partner_find_order( $pid ) : null;
    // Raderad avbruten order: Provitalia ser fortfarande status cancelled (gravsten utan personuppgifter), inte 404.
    if ( ! $order && function_exists( 'mbp_pv_tombstone' ) && mbp_partner_valid_partner_order_id( $pid ) && ( $t = mbp_pv_tombstone( $pid ) ) ) return rest_ensure_response( mbp_pv_tombstone_view( $pid, $t ) );
    if ( ! $order ) return new WP_Error( 'order_not_found', 'Ordern finns inte.', [ 'status' => 404 ] );
    return rest_ensure_response( mbp_partner_order_view( $order ) );
}

function mbp_partner_create_order( WP_REST_Request $req ) {
    global $wpdb;
    $body = $req->get_json_params();
    if ( ! is_array( $body ) ) $body = $req->get_params();

    $errors = [];
    $pid = $body['partner_order_id'] ?? null;
    if ( ! mbp_partner_valid_partner_order_id( $pid ) ) {
        $errors['partner_order_id'] = 'Krävs: 1–64 tecken (A–Z, a–z, 0–9, . _ : -).';
    }
    $pkg_key = isset( $body['package'] ) && is_string( $body['package'] ) ? $body['package'] : '';
    [ $patient, $perrors ] = mbp_partner_validate_patient( $body['patient'] ?? null );
    $errors += $perrors;
    if ( $pkg_key === '' ) $errors['package'] = 'Paketnyckel krävs.';
    if ( $errors ) {
        return new WP_Error( 'validation_failed', 'Ogiltiga fält.', [ 'status' => 422, 'errors' => $errors ] );
    }

    $product = mbp_partner_find_package( $pkg_key );
    if ( ! $product ) {
        return new WP_Error( 'unknown_package', 'Okänd paketnyckel. Hämta giltiga paket med GET /partner/packages.', [ 'status' => 422, 'errors' => [ 'package' => 'Okänt paket.' ] ] );
    }

    // Lås per partner_order_id så att två samtidiga anrop inte skapar två ordrar.
    $lock = 'mbp_pv_' . md5( $pid );
    $got  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $lock ) );
    if ( ! $got ) return new WP_Error( 'busy', 'Försök igen strax.', [ 'status' => 503 ] );
    try {
        $existing = mbp_partner_find_order( $pid );
        if ( $existing ) {
            if ( (string) $existing->get_meta( '_mbp_partner_package_key' ) !== $pkg_key ) {
                return new WP_Error( 'partner_order_id_conflict', 'partner_order_id används redan för ett annat paket.', [ 'status' => 409 ] );
            }
            $res = rest_ensure_response( [ 'duplicate' => true ] + mbp_partner_order_view( $existing ) );
            $res->set_status( 200 );
            return $res;
        }
        // Avbruten och raderad order: samma partner_order_id används inte på nytt (ett omförsök ska inte väcka liv i den).
        if ( function_exists( 'mbp_pv_tombstone' ) && mbp_pv_tombstone( $pid ) ) {
            return new WP_Error( 'order_cancelled', 'Ordern är avbruten och raderad. Använd ett nytt partner_order_id för en ny order.', [ 'status' => 409 ] );
        }

        // Kryptera personnumret FÖRE ordern skapas: lyckas det inte skapas ingen order.
        $cipher = mbp_portal_niptonline_pnr_encrypt( $patient['pnr12'] );
        if ( $cipher === false ) {
            return new WP_Error( 'enc_failed', 'Kunde inte lagra personnumret säkert.', [ 'status' => 500 ] );
        }

        // Längd/vikt (valfria) lagras krypterade som personnumret och raderas tillsammans med patientuppgifterna.
        $body_enc = '';
        $body     = array_intersect_key( $patient, [ 'height_cm' => 1, 'weight_kg' => 1 ] );
        if ( $body ) {
            $body_enc = mbp_portal_niptonline_pnr_encrypt( wp_json_encode( $body ) );
            if ( $body_enc === false ) return new WP_Error( 'enc_failed', 'Kunde inte lagra uppgifterna säkert.', [ 'status' => 500 ] );
        }

        $order = wc_create_order( [ 'status' => 'pending', 'created_via' => 'provitalia_api' ] );
        if ( is_wp_error( $order ) ) {
            return new WP_Error( 'order_failed', 'Kunde inte skapa ordern.', [ 'status' => 500 ] );
        }
        $order->add_product( $product, 1 );
        $order->set_address( [
            'first_name' => $patient['first_name'],
            'last_name'  => $patient['last_name'],
            'email'      => $patient['email'],
            'phone'      => $patient['phone'],
            'country'    => 'SE',
        ], 'billing' );
        $order->set_payment_method( 'provitalia' );
        $order->set_payment_method_title( 'Faktura (Provitalia)' );
        // Märkningen måste vara satt innan statusbytet nedan, så att mejlspärrarna slår till.
        $order->update_meta_data( '_mbp_brand', 'provitalia' );
        $order->update_meta_data( '_mbp_partner_order_id', $pid );
        $order->update_meta_data( '_mbp_partner_package_key', $pkg_key );
        $order->update_meta_data( '_mbp_partner_key_id', (int) ( $GLOBALS['mbp_partner_key']['id'] ?? 0 ) );
        $order->update_meta_data( '_mbp_pnr_enc', $cipher );
        $order->update_meta_data( '_mbp_pnr_masked', substr( $patient['pnr12'], 0, 8 ) . '-****' );
        if ( $body_enc !== '' ) $order->update_meta_data( '_mbp_pv_body_enc', $body_enc );
        $order->calculate_totals();
        $order->save();
        // processing (aldrig completed): triggar adminmejlet "Ny beställning" och paket-snapshoten.
        $order->update_status( 'processing', 'Provitalia-order mottagen via API (nyckel: ' . ( $GLOBALS['mbp_partner_key']['label'] ?? '?' ) . ').' );
    } finally {
        $wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
    }

    $res = rest_ensure_response( [ 'duplicate' => false ] + mbp_partner_order_view( $order ) );
    $res->set_status( 201 );
    return $res;
}

/* =============================================================
   NYCKELHANTERING (ägare i portalen, 2FA-skyddat)
   ============================================================= */

function mbp_partner_key_view( array $r ): array {
    $by = ! empty( $r['created_by'] ) ? mbp_portal_get_user_by_id( (int) $r['created_by'] ) : null;
    return [
        'id'           => (int) $r['id'],
        'label'        => $r['label'],
        'prefix'       => $r['key_prefix'],
        'ip_allowlist' => (string) $r['ip_allowlist'],
        'created_at'   => $r['created_at'],
        'created_by'   => $by['name'] ?? null,
        'last_used_at' => $r['last_used_at'],
        'last_used_ip' => $r['last_used_ip'],
        'revoked_at'   => $r['revoked_at'],
        'active'       => $r['revoked_at'] === null,
    ];
}

function mbp_partner_keys_list( WP_REST_Request $req ) {
    mbp_partner_ensure_table();
    global $wpdb;
    $rows = $wpdb->get_results( 'SELECT * FROM ' . mbp_partner_keys_table() . ' ORDER BY id DESC', ARRAY_A ) ?: [];
    return rest_ensure_response( array_map( 'mbp_partner_key_view', $rows ) );
}

function mbp_partner_keys_create( WP_REST_Request $req ) {
    mbp_partner_ensure_table();
    global $wpdb;
    $label = trim( sanitize_text_field( (string) $req->get_param( 'label' ) ) );
    if ( $label === '' || mb_strlen( $label ) > 100 ) {
        return new WP_Error( 'mbp_bad_request', 'Ange en beteckning (högst 100 tecken).', [ 'status' => 400 ] );
    }
    $bad   = [];
    $allow = mbp_partner_parse_allowlist( (string) $req->get_param( 'ip_allowlist' ), $bad );
    if ( $bad ) {
        return new WP_Error( 'mbp_bad_request', 'Ogiltig IP-adress: ' . implode( ', ', $bad ), [ 'status' => 400 ] );
    }
    $key  = mbp_partner_generate_key();
    $user = mbp_portal_get_current_user();
    $wpdb->insert( mbp_partner_keys_table(), [
        'partner'      => 'provitalia',
        'label'        => $label,
        'key_prefix'   => substr( $key, 0, 9 ),
        'key_hash'     => mbp_partner_hash_key( $key ),
        'ip_allowlist' => implode( "\n", $allow ),
        'created_at'   => current_time( 'mysql' ),
        'created_by'   => $user ? (int) $user['id'] : null,
    ] );
    $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . mbp_partner_keys_table() . ' WHERE id = %d', (int) $wpdb->insert_id ), ARRAY_A );
    // Hela nyckeln finns bara i det här svaret och går inte att hämta igen.
    return rest_ensure_response( [ 'key' => $key, 'record' => mbp_partner_key_view( $row ) ] );
}

function mbp_partner_keys_update( WP_REST_Request $req ) {
    mbp_partner_ensure_table();
    global $wpdb;
    $bad   = [];
    $allow = mbp_partner_parse_allowlist( (string) $req->get_param( 'ip_allowlist' ), $bad );
    if ( $bad ) {
        return new WP_Error( 'mbp_bad_request', 'Ogiltig IP-adress: ' . implode( ', ', $bad ), [ 'status' => 400 ] );
    }
    $n = $wpdb->update( mbp_partner_keys_table(), [ 'ip_allowlist' => implode( "\n", $allow ) ], [ 'id' => (int) $req['id'] ], [ '%s' ], [ '%d' ] );
    if ( $n === false ) return new WP_Error( 'mbp_failed', 'Kunde inte spara.', [ 'status' => 500 ] );
    $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . mbp_partner_keys_table() . ' WHERE id = %d', (int) $req['id'] ), ARRAY_A );
    if ( ! $row ) return new WP_Error( 'mbp_not_found', 'Nyckeln finns inte.', [ 'status' => 404 ] );
    return rest_ensure_response( mbp_partner_key_view( $row ) );
}

function mbp_partner_keys_revoke( WP_REST_Request $req ) {
    mbp_partner_ensure_table();
    global $wpdb;
    $id  = (int) $req['id'];
    $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . mbp_partner_keys_table() . ' WHERE id = %d', $id ), ARRAY_A );
    if ( ! $row ) return new WP_Error( 'mbp_not_found', 'Nyckeln finns inte.', [ 'status' => 404 ] );
    if ( $row['revoked_at'] === null ) {
        $wpdb->update( mbp_partner_keys_table(), [ 'revoked_at' => current_time( 'mysql' ) ], [ 'id' => $id ], [ '%s' ], [ '%d' ] );
        $row['revoked_at'] = current_time( 'mysql' );
    }
    return rest_ensure_response( mbp_partner_key_view( $row ) );
}

/* =============================================================
   ROUTER
   ============================================================= */

function mbp_portal_register_partner_routes(): void {
    add_filter( 'rest_post_dispatch', 'mbp_partner_add_retry_after_header' );

    $ns    = 'mbp/v1';
    $owner = 'mbp_portal_agare_required';

    register_rest_route( $ns, '/partner/packages', [
        'methods' => 'GET', 'callback' => 'mbp_partner_packages', 'permission_callback' => 'mbp_partner_authenticate',
    ] );
    register_rest_route( $ns, '/partner/orders', [
        'methods' => 'POST', 'callback' => 'mbp_partner_create_order', 'permission_callback' => 'mbp_partner_authenticate',
    ] );
    register_rest_route( $ns, '/partner/orders/(?P<partner_order_id>[A-Za-z0-9._:\-]{1,64})', [
        'methods' => 'GET', 'callback' => 'mbp_partner_get_order', 'permission_callback' => 'mbp_partner_authenticate',
    ] );

    register_rest_route( $ns, '/partner-keys', [
        [ 'methods' => 'GET',  'callback' => 'mbp_partner_keys_list',   'permission_callback' => $owner ],
        [ 'methods' => 'POST', 'callback' => 'mbp_partner_keys_create', 'permission_callback' => $owner ],
    ] );
    register_rest_route( $ns, '/partner-keys/(?P<id>\d+)', [
        'methods' => 'PATCH', 'callback' => 'mbp_partner_keys_update', 'permission_callback' => $owner,
    ] );
    register_rest_route( $ns, '/partner-keys/(?P<id>\d+)/revoke', [
        'methods' => 'POST', 'callback' => 'mbp_partner_keys_revoke', 'permission_callback' => $owner,
    ] );
}

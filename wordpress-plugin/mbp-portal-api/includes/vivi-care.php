<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   VIVI CARE (journalföring av niptonline-ordrar)

   Samma API som Göta Vaccin använder (Vivi Cares public/v1, ett gemensamt Galenius-konto).
   Plan och beslut: docs/vivi-care-plan.md.

   Flöde: personalen (BankID, personligt) loggar in via QR-kod, ser en förhandsvisning och skickar
   hälsodeklarationen och/eller en remisstext, med en kort bedömning, som EGNA journalposter:
   en post "Hälsodeklaration", en post "Remiss" (och en post "Bedömning" om bara den skickas).
   Bedömningen följer med som rubrik i den första posten.
     POST /bankid/start  ->  POST /bankid/status (poll)  ->  POST /journal
   Posten SIGNERAS INTE här (manuell signering i Vivi Care, beslut 2026-12-13).
   Inget raderas automatiskt efter journalföring (manuell radering, beslut 2026-12-13).
   I journalen hamnar bara hälsodeklaration, remisstext och läkarens bedömning. Inte provsvar,
   meddelanden, SMS eller samtalsloggar.

   SÄKERHET
   - Av som standard (brytare). Tenant-GUID sparas som inställning, aldrig i koden.
   - Vivi Care-token (access/refresh) sparas bara krypterad i en transient per portalanvändare (~58 min).
   - Personnummer och hälsodeklaration läses och dekrypteras bara på servern vid inskick, och loggas
     (PNR-DEKRYPTERING, HD-DEKRYPTERING, VIVI-JOURNAL).
   - Inga anrop mot Vivi Care görs om brytaren är av eller tenant saknas.

   Meta på ordern:
     _mbp_vivi_records      JSON-lista [ { id, at, by, parts[], signed } ]  (en post per inskick)
     _mbp_vivi_hd_sent_at   när hälsodeklarationen först skickades
   Inställningar: option mbp_vivi_settings = { enabled, tenantId, allowDoctors }.
   ============================================================= */

const MBP_VIVI_API         = 'https://api.vivi.care/public/v1';
const MBP_VIVI_TOKEN_TTL   = 3500;   // ~58 min (access-token gäller ~60 min)
const MBP_VIVI_MAX_ASSESS  = 4000;
const MBP_VIVI_MAX_REFERRAL = 8000;
const MBP_VIVI_MAX_HD       = 30000;
/** Journalpostens namn (recordName) och rubriken inuti (recordItems[].name) per del. */
const MBP_VIVI_NAME_HD         = 'Hälsodeklaration';
const MBP_VIVI_NAME_REFERRAL   = 'Remiss';
const MBP_VIVI_NAME_ASSESSMENT = 'Bedömning';
// Journalpostens rubrik (recordName) för hälsodeklarationen och en fristående bedömning. Delrubrikerna inuti posten behåller sina namn.
const MBP_VIVI_RECORD_NAME    = 'Nipt journal';

function mbp_portal_register_vivi_routes(): void {
    $ns   = 'mbp/v1';
    $auth = 'mbp_portal_auth_required';
    $own  = 'mbp_portal_agare_required';
    $routes = [
        [ '/vivi/status',           'GET',  'mbp_vivi_route_status',        $auth ],
        [ '/vivi/settings',         'GET',  'mbp_vivi_route_settings_get',  $own  ],
        [ '/vivi/settings',         'POST', 'mbp_vivi_route_settings_set',  $own  ],
        [ '/vivi/bankid/start',     'POST', 'mbp_vivi_route_bankid_start',  $auth ],
        [ '/vivi/bankid/poll',      'POST', 'mbp_vivi_route_bankid_poll',   $auth ],
        [ '/vivi/logout',           'POST', 'mbp_vivi_route_logout',        $auth ],
        [ '/orders/(?P<id>\d+)/vivi/prefill', 'GET',  'mbp_vivi_route_prefill', $auth ],
        [ '/orders/(?P<id>\d+)/vivi/journal', 'POST', 'mbp_vivi_route_journal', $auth ],
    ];
    foreach ( $routes as [ $path, $method, $cb, $perm ] ) {
        register_rest_route( $ns, $path, [ 'methods' => $method, 'callback' => $cb, 'permission_callback' => $perm ] );
    }
}

/* ---------------------------------------------------------------- inställningar */

function mbp_vivi_settings(): array {
    $s = get_option( 'mbp_vivi_settings', [] );
    $s = is_array( $s ) ? $s : [];
    return [
        'enabled'      => ! empty( $s['enabled'] ),
        'tenantId'     => trim( (string) ( $s['tenantId'] ?? '' ) ),
        'allowDoctors' => ! empty( $s['allowDoctors'] ),
    ];
}

function mbp_vivi_tenant_valid( string $t ): bool {
    return (bool) preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $t );
}

function mbp_vivi_enabled(): bool {
    $s = mbp_vivi_settings();
    return $s['enabled'] && mbp_vivi_tenant_valid( $s['tenantId'] );
}

/** Ägare får alltid journalföra. Läkare bara om ägaren tillåtit det. */
function mbp_vivi_can_journal( ?array $user ): bool {
    if ( ! $user || ( $user['status'] ?? '' ) !== 'active' ) return false;
    if ( ( $user['role'] ?? '' ) === 'agare' ) return true;
    return ( $user['role'] ?? '' ) === 'lakare' && mbp_vivi_settings()['allowDoctors'];
}

/* ---------------------------------------------------------------- ren logik (testas utan WordPress) */

/** Personnummer som 12 siffror (ÅÅÅÅMMDDNNNN), annars null. 10 siffror får sekel så att åldern blir 10–70 år. */
function mbp_vivi_pnr12( string $raw, ?int $year_now = null ): ?string {
    $d = preg_replace( '/\D/', '', $raw );
    if ( $d === null ) return null;
    $y = $year_now ?? (int) gmdate( 'Y' );
    if ( strlen( $d ) === 12 ) {
        $yy = (int) substr( $d, 0, 4 );
        return ( $yy >= $y - 120 && $yy <= $y ) ? $d : null;
    }
    if ( strlen( $d ) !== 10 ) return null;
    $yy = (int) substr( $d, 0, 2 );
    foreach ( [ 2000 + $yy, 1900 + $yy ] as $full ) {
        $age = $y - $full;
        if ( $age >= 10 && $age <= 70 ) return $full . substr( $d, 2 );
    }
    return null;
}

/** Personnummer för visning: 8 första siffrorna, resten dolt. */
function mbp_vivi_mask_ssn( ?string $ssn ): string {
    return $ssn ? substr( $ssn, 0, 8 ) . '-••••' : '–';
}

/**
 * Vem posten gäller. Hälsodeklarationen är ifylld av patienten själv och har företräde: ordern kan ha lagts av någon annan
 * (annat namn och personnummer på köpet). Finns ingen läsbar hälsodeklaration används ordern.
 * $order_id och $hd_id: [ 'ssn' => 12 siffror|null, 'given' => str, 'family' => str ].
 * mismatch = personnumren skiljer sig (spärr tills personalen bekräftat). nameDiffers = bara namnen skiljer sig (varning).
 */
function mbp_vivi_identity( array $order_id, ?array $hd_id ): array {
    $use_hd = $hd_id !== null && ! empty( $hd_id['ssn'] );
    $c      = $use_hd ? $hd_id : $order_id;
    $mis    = $use_hd && ! empty( $order_id['ssn'] ) && substr( (string) $hd_id['ssn'], -10 ) !== substr( (string) $order_id['ssn'], -10 );
    $norm   = static fn( array $i ) => mb_strtolower( trim( ( $i['given'] ?? '' ) . ' ' . ( $i['family'] ?? '' ) ) );
    return [
        'ssn'         => $c['ssn'] ?? null,
        'givenName'   => (string) ( $c['given'] ?? '' ),
        'familyName'  => (string) ( $c['family'] ?? '' ),
        'source'      => $use_hd ? 'halsodeklaration' : 'order',
        'mismatch'    => $mis,
        'nameDiffers' => $use_hd && $norm( $hd_id ) !== '' && $norm( $order_id ) !== '' && $norm( $hd_id ) !== $norm( $order_id ),
        'orderSsn'    => $order_id['ssn'] ?? null,
    ];
}

/** Hälsodeklarationens svar som journaltext. Identitetsfälten (namn, kontakt, personnummer) lämnas utanför: de finns i patientobjektet. */
function mbp_vivi_hd_text( array $schema, array $answers, string $submitted_at ): string {
    unset( $schema['patient'] );
    $when = $submitted_at !== '' ? substr( $submitted_at, 0, 10 ) : '';
    $lines   = [];
    $lines[] = 'Digital hälsodeklaration inför NIPT ifylld av patienten' . ( $when !== '' ? ' ' . $when : '' ) . '.';
    $fields_by_label = [];
    foreach ( $schema as $section ) foreach ( $section['fields'] as $f ) {
        if ( ( $f['validate'] ?? '' ) === 'personnummer' ) $fields_by_label[ $f['label'] ] = true;
    }
    foreach ( mbp_hd_readable_answers( $schema, $answers ) as $section ) {
        $rows = [];
        foreach ( $section['rows'] as $row ) {
            if ( isset( $fields_by_label[ $row['label'] ] ) ) continue;
            $rows[] = '- ' . $row['label'] . ' ' . $row['value'];
        }
        if ( ! $rows ) continue;
        $lines[] = '';
        $lines[] = $section['title'] . ':';
        foreach ( $rows as $r ) $lines[] = $r;
    }
    return implode( "\n", $lines );
}

/** En journalpost: patient + postens namn + rubriker (tomma rubriker utelämnas). Inga vaccinationer. */
function mbp_vivi_build_payload( array $patient, string $record_name, array $items_in, string $date_iso ): array {
    $items = [];
    foreach ( $items_in as $name => $value ) {
        $value = trim( (string) $value );
        if ( $value === '' ) continue;
        $items[] = [ 'name' => (string) $name, 'value' => $value, 'sortOrder' => count( $items ) + 1 ];
    }
    $p = [ 'ssn' => (string) $patient['ssn'] ];
    // Bara namn och personnummer. E-post och telefon skickas MEDVETET inte: Vivi Care skapar patienten om personnumret är nytt,
    // och vi vet inte om de då skickar något till patienten. Utan kontaktuppgifter finns inget att skicka till.
    foreach ( [ 'givenName', 'familyName' ] as $k ) {
        if ( ! empty( $patient[ $k ] ) ) $p[ $k ] = (string) $patient[ $k ];
    }
    return [
        'patient'     => $p,
        'language'    => 'sv',
        'date'        => $date_iso,
        'recordName'  => $record_name,
        'recordItems' => $items,
    ];
}

/**
 * Delarna som journalposter, i den ordning de skickas: Hälsodeklaration, Remiss.
 * Bedömningen följer med i den första posten; finns bara bedömningen blir det en egen post "Bedömning".
 * Returnerar [ [ 'part' => 'Hälsodeklaration', 'payload' => … ], … ]. Tomma delar ger ingen post.
 */
function mbp_vivi_build_payloads( array $patient, array $parts, string $date_iso ): array {
    $hd  = trim( (string) ( $parts['hd'] ?? '' ) );
    $ref = trim( (string) ( $parts['referral'] ?? '' ) );
    $ass = trim( (string) ( $parts['assessment'] ?? '' ) );
    $out = [];
    $ass_left = $ass;
    if ( $hd !== '' ) {
        $items = [ MBP_VIVI_NAME_HD => $hd ];
        if ( $ass_left !== '' ) { $items[ MBP_VIVI_NAME_ASSESSMENT ] = $ass_left; $ass_left = ''; }
        $out[] = [ 'part' => MBP_VIVI_NAME_HD, 'payload' => mbp_vivi_build_payload( $patient, MBP_VIVI_RECORD_NAME, $items, $date_iso ) ];
    }
    if ( $ref !== '' ) {
        $items = [ MBP_VIVI_NAME_REFERRAL => $ref ];
        if ( $ass_left !== '' ) { $items[ MBP_VIVI_NAME_ASSESSMENT ] = $ass_left; $ass_left = ''; }
        $out[] = [ 'part' => MBP_VIVI_NAME_REFERRAL, 'payload' => mbp_vivi_build_payload( $patient, MBP_VIVI_NAME_REFERRAL, $items, $date_iso ) ];
    }
    if ( $ass_left !== '' ) {
        $out[] = [ 'part' => MBP_VIVI_NAME_ASSESSMENT, 'payload' => mbp_vivi_build_payload( $patient, MBP_VIVI_RECORD_NAME, [ MBP_VIVI_NAME_ASSESSMENT => $ass_left ], $date_iso ) ];
    }
    return $out;
}

/** Svar från /bankid/status till ett enkelt tillstånd. */
function mbp_vivi_parse_bankid_status( array $res ): array {
    $top  = (string) ( $res['status'] ?? '' );
    $data = is_array( $res['data'] ?? null ) ? $res['data'] : [];
    $st   = (string) ( $data['status'] ?? $top );
    if ( $st === 'OK' ) {
        $access  = (string) ( $data['tokens']['accessToken'] ?? '' );
        $refresh = (string) ( $data['tokens']['refreshToken'] ?? '' );
        if ( $access !== '' ) return [ 'state' => 'authenticated', 'access' => $access, 'refresh' => $refresh ];
        return [ 'state' => 'failed' ];
    }
    if ( $st === 'FAILED' ) return [ 'state' => 'failed' ];
    return [ 'state' => 'pending', 'qr' => (string) ( $data['qr'] ?? '' ) ];
}

/* ---------------------------------------------------------------- Vivi Care-anrop */

/**
 * Anrop mot Vivi Care. Returnerar [ httpkod, avkodad json ] eller WP_Error.
 * Filtret 'mbp_vivi_http' (tester) kan svara i stället för nätverket.
 */
function mbp_vivi_request( string $method, string $path, array $body = [], string $access = '' ) {
    $s = mbp_vivi_settings();
    if ( ! mbp_vivi_enabled() ) return new WP_Error( 'mbp_vivi_off', 'Vivi Care är inte påslaget eller saknar Tenant-GUID.', [ 'status' => 409 ] );

    $headers = [ 'Content-Type' => 'application/json', 'tenant' => $s['tenantId'] ];
    if ( $access !== '' ) $headers['Authorization'] = 'Bearer ' . $access;
    $args = [ 'method' => strtoupper( $method ), 'headers' => $headers, 'timeout' => 20 ];
    if ( $body ) $args['body'] = wp_json_encode( $body );

    $fake = apply_filters( 'mbp_vivi_http', null, $method, $path, $body );
    if ( is_array( $fake ) ) return $fake;

    $resp = wp_remote_request( MBP_VIVI_API . $path, $args );
    if ( is_wp_error( $resp ) ) return new WP_Error( 'mbp_vivi_net', 'Kunde inte nå Vivi Care.', [ 'status' => 502 ] );
    $code = (int) wp_remote_retrieve_response_code( $resp );
    $data = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
    return [ $code, is_array( $data ) ? $data : [] ];
}

/** Signerar en journalpost (låser den). Misslyckas det finns posten kvar osignerad i Vivi Care. */
function mbp_vivi_sign_record( string $record_id, string $access, int $user_id ): bool {
    $id = preg_replace( '/[^0-9a-zA-Z\-]/', '', $record_id );
    if ( $id === '' ) return false;
    $r = mbp_vivi_request( 'POST', '/journal/' . $id . '/sign', [], $access );
    if ( is_wp_error( $r ) ) return false;
    [ $code, $data ] = $r;
    if ( $code === 401 ) { mbp_vivi_token_clear( $user_id ); return false; }
    return $code < 400 && ( $data['status'] ?? '' ) === 'success';
}

function mbp_vivi_error_message( int $code, array $data ): string {
    $m = $data['message'] ?? $data['error'] ?? '';
    return is_string( $m ) && $m !== '' ? $m : 'Vivi Care svarade med fel (HTTP ' . $code . ').';
}

/* ---------------------------------------------------------------- token (per portalanvändare, krypterad) */

function mbp_vivi_token_key( int $user_id ): string { return 'mbp_vivi_tok_' . $user_id; }

function mbp_vivi_token_store( int $user_id, string $access, string $refresh ): bool {
    $enc = function_exists( 'mbp_portal_encrypt_hd' ) ? mbp_portal_encrypt_hd( wp_json_encode( [ 'a' => $access, 'r' => $refresh ] ) ) : null;
    if ( ! $enc ) return false;   // utan nyckel sparas ingen token i klartext
    set_transient( mbp_vivi_token_key( $user_id ), $enc, MBP_VIVI_TOKEN_TTL );
    return true;
}

function mbp_vivi_token_get( int $user_id ): string {
    $enc = get_transient( mbp_vivi_token_key( $user_id ) );
    if ( ! is_string( $enc ) || $enc === '' ) return '';
    $json = mbp_portal_decrypt_hd( $enc );
    $d    = $json !== null ? json_decode( $json, true ) : null;
    return is_array( $d ) ? (string) ( $d['a'] ?? '' ) : '';
}

function mbp_vivi_token_clear( int $user_id ): void { delete_transient( mbp_vivi_token_key( $user_id ) ); }

/* ---------------------------------------------------------------- rutter: status, inställningar, BankID */

function mbp_vivi_guard(): array|WP_Error {
    $user = mbp_portal_get_current_user();
    if ( ! mbp_vivi_enabled() ) return new WP_Error( 'mbp_vivi_off', 'Vivi Care är inte påslaget.', [ 'status' => 409 ] );
    if ( ! mbp_vivi_can_journal( $user ) ) return new WP_Error( 'mbp_forbidden', 'Du har inte behörighet att journalföra.', [ 'status' => 403 ] );
    return $user;
}

function mbp_vivi_route_status() {
    $user = mbp_portal_get_current_user();
    $can  = mbp_vivi_enabled() && mbp_vivi_can_journal( $user );
    return rest_ensure_response( [
        'enabled'       => mbp_vivi_enabled(),
        'canJournal'    => $can,
        'authenticated' => $can && mbp_vivi_token_get( (int) $user['id'] ) !== '',
    ] );
}

function mbp_vivi_route_settings_get() {
    return rest_ensure_response( mbp_vivi_settings() );
}

function mbp_vivi_route_settings_set( WP_REST_Request $req ) {
    $cur    = mbp_vivi_settings();
    $tenant = $req->get_param( 'tenantId' );
    $tenant = $tenant === null ? $cur['tenantId'] : trim( (string) $tenant );
    if ( $tenant !== '' && ! mbp_vivi_tenant_valid( $tenant ) ) {
        return new WP_Error( 'mbp_bad_request', 'Tenant-GUID har fel format (xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx).', [ 'status' => 400 ] );
    }
    $enabled = $req->get_param( 'enabled' ) === null ? $cur['enabled'] : rest_sanitize_boolean( $req->get_param( 'enabled' ) );
    if ( $enabled && $tenant === '' ) {
        return new WP_Error( 'mbp_bad_request', 'Ange Tenant-GUID innan Vivi Care slås på.', [ 'status' => 400 ] );
    }
    $allow = $req->get_param( 'allowDoctors' ) === null ? $cur['allowDoctors'] : rest_sanitize_boolean( $req->get_param( 'allowDoctors' ) );
    update_option( 'mbp_vivi_settings', [ 'enabled' => $enabled, 'tenantId' => $tenant, 'allowDoctors' => $allow ], false );

    $op = mbp_portal_get_current_user();
    mbp_portal_write_extended_log( $enabled ? 'VIVI-INSTALLNING-PA' : 'VIVI-INSTALLNING-AV', 0, $op );
    return rest_ensure_response( mbp_vivi_settings() );
}

function mbp_vivi_route_bankid_start() {
    $user = mbp_vivi_guard();
    if ( is_wp_error( $user ) ) return $user;
    $r = mbp_vivi_request( 'POST', '/bankid/start', [ 'qr' => true ] );
    if ( is_wp_error( $r ) ) return $r;
    [ $code, $data ] = $r;
    if ( $code >= 400 || ( $data['status'] ?? '' ) !== 'success' || empty( $data['data']['id'] ) ) {
        return new WP_Error( 'mbp_vivi_bankid', 'Kunde inte starta BankID.', [ 'status' => 502 ] );
    }
    return rest_ensure_response( [
        'id'             => (string) $data['data']['id'],
        'qr'             => (string) ( $data['data']['qr'] ?? '' ),
        'autostartToken' => (string) ( $data['data']['bankIdAutoStartToken'] ?? '' ),
    ] );
}

function mbp_vivi_route_bankid_poll( WP_REST_Request $req ) {
    $user = mbp_vivi_guard();
    if ( is_wp_error( $user ) ) return $user;
    $id = preg_replace( '/[^0-9a-fA-F\-]/', '', (string) $req->get_param( 'id' ) );
    if ( $id === '' ) return new WP_Error( 'mbp_bad_request', 'Saknar BankID-id.', [ 'status' => 400 ] );
    $r = mbp_vivi_request( 'POST', '/bankid/status', [ 'id' => $id ] );
    if ( is_wp_error( $r ) ) return $r;
    [ $code, $data ] = $r;
    if ( $code >= 400 ) return new WP_Error( 'mbp_vivi_bankid', mbp_vivi_error_message( $code, $data ), [ 'status' => 502 ] );
    $st = mbp_vivi_parse_bankid_status( $data );
    if ( $st['state'] === 'authenticated' ) {
        if ( ! mbp_vivi_token_store( (int) $user['id'], $st['access'], $st['refresh'] ) ) {
            return new WP_Error( 'mbp_vivi_key', 'Kunde inte spara inloggningen säkert (krypteringsnyckel saknas).', [ 'status' => 500 ] );
        }
        mbp_portal_write_extended_log( 'VIVI-INLOGGNING', 0, $user );
        return rest_ensure_response( [ 'state' => 'authenticated' ] );
    }
    if ( $st['state'] === 'failed' ) {
        mbp_vivi_token_clear( (int) $user['id'] );
        return rest_ensure_response( [ 'state' => 'failed' ] );
    }
    return rest_ensure_response( [ 'state' => 'pending', 'qr' => $st['qr'] ] );
}

function mbp_vivi_route_logout() {
    $user = mbp_portal_get_current_user();
    if ( $user ) mbp_vivi_token_clear( (int) $user['id'] );
    return rest_ensure_response( [ 'ok' => true ] );
}

/* ---------------------------------------------------------------- rutter: förhandsvisning och journalföring */

function mbp_vivi_order_records( WC_Order $order ): array {
    $raw = json_decode( (string) $order->get_meta( '_mbp_vivi_records' ), true );
    return is_array( $raw ) ? array_values( $raw ) : [];
}

function mbp_vivi_load_hd( WC_Order $order ): array|WP_Error {
    $enc = (string) $order->get_meta( '_mbp_hd_enc' );
    if ( $enc === '' ) return new WP_Error( 'mbp_no_hd', 'Ordern har ingen hälsodeklaration (den kan redan vara raderad).', [ 'status' => 404 ] );
    $json    = mbp_portal_decrypt_hd( $enc );
    $answers = $json !== null ? json_decode( $json, true ) : null;
    if ( ! is_array( $answers ) ) return new WP_Error( 'mbp_decrypt_failed', 'Hälsodeklarationen kunde inte läsas.', [ 'status' => 500 ] );
    return $answers;
}

function mbp_vivi_load_identity( WC_Order $order, ?array $answers, array $user ): array {
    $pnr_raw = '';
    $pnr_enc = (string) $order->get_meta( '_mbp_pnr_enc' );
    if ( $pnr_enc !== '' ) {
        $plain = mbp_portal_decrypt_pnr( $pnr_enc );
        if ( $plain ) { $pnr_raw = (string) $plain; mbp_portal_write_extended_log( 'PNR-DEKRYPTERING', $order->get_id(), $user ); }
    }
    $order_id = [ 'ssn' => mbp_vivi_pnr12( $pnr_raw ), 'given' => trim( (string) $order->get_billing_first_name() ), 'family' => trim( (string) $order->get_billing_last_name() ) ];
    $hd_id = null;
    if ( is_array( $answers ) ) {
        $hd_id = [ 'ssn' => mbp_vivi_pnr12( (string) ( $answers['personnummer'] ?? '' ) ), 'given' => trim( (string) ( $answers['first_name'] ?? '' ) ), 'family' => trim( (string) ( $answers['last_name'] ?? '' ) ) ];
    }
    return mbp_vivi_identity( $order_id, $hd_id );
}

function mbp_vivi_identity_message( array $id ): string {
    return 'Personnumret på ordern (' . mbp_vivi_mask_ssn( $id['orderSsn'] ) . ') skiljer sig från hälsodeklarationens (' . mbp_vivi_mask_ssn( $id['ssn'] ) . '). Journalposten skapas på hälsodeklarationens person. Kontrollera att det är rätt person.';
}

function mbp_vivi_route_prefill( WP_REST_Request $req ) {
    $user = mbp_vivi_guard();
    if ( is_wp_error( $user ) ) return $user;
    $order = wc_get_order( (int) $req['id'] );
    if ( ! function_exists( 'mbp_dl_is_niptonline' ) || ! mbp_dl_is_niptonline( $order ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte (gäller bara niptonline-ordrar).', [ 'status' => 404 ] );
    }
    $records = mbp_vivi_order_records( $order );
    $hd_text = '';
    $warnings = [];
    $answers = mbp_vivi_load_hd( $order );
    if ( is_wp_error( $answers ) ) {
        $warnings[] = $answers->get_error_message();
    } else {
        $hd_text = mbp_vivi_hd_text( mbp_hd_schema(), $answers, (string) $order->get_meta( '_mbp_hd_submitted_at' ) );
        mbp_portal_write_extended_log( 'HD-DEKRYPTERING', $order->get_id(), $user );
    }
    $id = mbp_vivi_load_identity( $order, is_array( $answers ) ? $answers : null, $user );
    if ( $id['ssn'] === null ) $warnings[] = 'Personnummer saknas eller är ogiltigt. Det går inte att journalföra utan.';
    if ( $id['mismatch'] ) $warnings[] = mbp_vivi_identity_message( $id );
    elseif ( $id['nameDiffers'] ) $warnings[] = 'Namnet i hälsodeklarationen skiljer sig från namnet på ordern. Journalposten skapas på hälsodeklarationens uppgifter.';
    return rest_ensure_response( [
        'identity'      => [ 'name' => trim( $id['givenName'] . ' ' . $id['familyName'] ), 'pnr' => mbp_vivi_mask_ssn( $id['ssn'] ), 'source' => $id['source'], 'mismatch' => $id['mismatch'] ],
        'hdText'        => $hd_text,
        'hdSentAt'      => (string) $order->get_meta( '_mbp_vivi_hd_sent_at' ) ?: null,
        'records'       => $records,
        'authenticated' => mbp_vivi_token_get( (int) $user['id'] ) !== '',
        'warnings'      => $warnings,
    ] );
}

function mbp_vivi_route_journal( WP_REST_Request $req ) {
    $user = mbp_vivi_guard();
    if ( is_wp_error( $user ) ) return $user;
    $order = wc_get_order( (int) $req['id'] );
    if ( ! function_exists( 'mbp_dl_is_niptonline' ) || ! mbp_dl_is_niptonline( $order ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte (gäller bara niptonline-ordrar).', [ 'status' => 404 ] );
    }
    $access = mbp_vivi_token_get( (int) $user['id'] );
    if ( $access === '' ) return new WP_Error( 'mbp_vivi_auth', 'Inte inloggad i Vivi Care. Logga in med BankID först.', [ 'status' => 409, 'need_auth' => true ] );

    $include_hd = rest_sanitize_boolean( $req->get_param( 'includeHd' ) );
    $resend     = rest_sanitize_boolean( $req->get_param( 'confirmResend' ) );
    $assessment = mb_substr( trim( sanitize_textarea_field( wp_unslash( (string) $req->get_param( 'assessment' ) ) ) ), 0, MBP_VIVI_MAX_ASSESS );
    $referral   = mb_substr( trim( sanitize_textarea_field( wp_unslash( (string) $req->get_param( 'referral' ) ) ) ), 0, MBP_VIVI_MAX_REFERRAL );
    // Signera direkt efter inskick (standard). Posten låses då i Vivi Care.
    $sign_param = $req->get_param( 'sign' );
    $do_sign    = $sign_param === null ? true : rest_sanitize_boolean( $sign_param );
    // Hälsodeklarationstexten kan ha redigerats i rutan (t.ex. ett felifyllt svar). Tom text = den som portalen genererar.
    $hd_edit    = mb_substr( trim( sanitize_textarea_field( wp_unslash( (string) $req->get_param( 'hdText' ) ) ) ), 0, MBP_VIVI_MAX_HD );
    if ( ! $include_hd && $assessment === '' && $referral === '' ) {
        return new WP_Error( 'mbp_bad_request', 'Det finns inget att skicka. Välj hälsodeklaration eller skriv en remiss eller bedömning.', [ 'status' => 400 ] );
    }
    if ( strpos( $assessment, '___' ) !== false || strpos( $referral, '___' ) !== false ) {
        return new WP_Error( 'mbp_vivi_blank', 'Texten innehåller en ifyllnadslucka (___). Fyll i den innan du skickar.', [ 'status' => 400 ] );
    }
    if ( $include_hd && (string) $order->get_meta( '_mbp_vivi_hd_sent_at' ) !== '' && ! $resend ) {
        return new WP_Error( 'mbp_vivi_hd_sent', 'Hälsodeklarationen är redan skickad till Vivi Care.', [ 'status' => 409 ] );
    }

    $answers   = null;
    $hd_text   = '';
    $hd_edited = false;
    if ( $include_hd ) {
        $answers = mbp_vivi_load_hd( $order );
        if ( is_wp_error( $answers ) ) return $answers;
        $hd_text = mbp_vivi_hd_text( mbp_hd_schema(), $answers, (string) $order->get_meta( '_mbp_hd_submitted_at' ) );
        mbp_portal_write_extended_log( 'HD-DEKRYPTERING', $order->get_id(), $user );
        if ( $hd_edit !== '' ) {
            $hd_edited = $hd_edit !== trim( sanitize_textarea_field( $hd_text ) );
            $hd_text   = $hd_edit;
        }
    }

    // Vem posten gäller: hälsodeklarationens person (patienten fyller i den själv), annars ordern.
    if ( ! is_array( $answers ) ) {
        $hd_try = mbp_vivi_load_hd( $order );
        $answers = is_array( $hd_try ) ? $hd_try : null;
        if ( $answers !== null ) mbp_portal_write_extended_log( 'HD-DEKRYPTERING', $order->get_id(), $user );
    }
    $id = mbp_vivi_load_identity( $order, $answers, $user );
    if ( $id['ssn'] === null ) return new WP_Error( 'mbp_vivi_pnr', 'Personnummer saknas eller är ogiltigt. Det går inte att journalföra utan.', [ 'status' => 422 ] );
    if ( $id['mismatch'] && ! rest_sanitize_boolean( $req->get_param( 'confirmIdentity' ) ) ) {
        return new WP_Error( 'mbp_vivi_identity', mbp_vivi_identity_message( $id ), [ 'status' => 409 ] );
    }
    $patient = [ 'ssn' => $id['ssn'], 'givenName' => $id['givenName'], 'familyName' => $id['familyName'] ];
    $posts = mbp_vivi_build_payloads( $patient, [ 'hd' => $hd_text, 'referral' => $referral, 'assessment' => $assessment ], gmdate( 'Y-m-d\TH:i:s\Z' ) );

    // En journalpost per del. Går en post bra men nästa inte sparas de som gick bra ändå (de ligger redan i Vivi Care).
    $records  = mbp_vivi_order_records( $order );
    $sent     = [];
    $unsigned = [];
    $failure  = null;
    foreach ( $posts as $post ) {
        $r = mbp_vivi_request( 'POST', '/journal', $post['payload'], $access );
        if ( is_wp_error( $r ) ) { $failure = $r; break; }
        [ $code, $data ] = $r;
        if ( $code === 401 ) {
            mbp_vivi_token_clear( (int) $user['id'] );
            $failure = new WP_Error( 'mbp_vivi_auth', 'Inloggningen i Vivi Care har gått ut. Logga in med BankID igen.', [ 'status' => 409, 'need_auth' => true ] );
            break;
        }
        if ( $code >= 400 || ( $data['status'] ?? '' ) !== 'success' ) {
            mbp_portal_write_extended_log( 'VIVI-JOURNAL-FEL', $order->get_id(), $user );
            $failure = new WP_Error( 'mbp_vivi_error', mbp_vivi_error_message( $code, $data ), [ 'status' => 502 ] );
            break;
        }
        $now      = current_time( 'mysql' );
        $sent[]   = $post['part'];
        $rec_id   = (string) ( $data['data']['recordId'] ?? '' );
        $signed   = false;
        if ( $do_sign ) {
            $signed = $rec_id !== '' && mbp_vivi_sign_record( $rec_id, $access, (int) $user['id'] );
            if ( ! $signed ) $unsigned[] = $post['part'];
            mbp_portal_write_extended_log( $signed ? 'VIVI-SIGNERA' : 'VIVI-SIGNERA-FEL', $order->get_id(), $user );
        }
        $records[] = [ 'id' => $rec_id, 'at' => $now, 'by' => (string) $user['name'], 'parts' => [ $post['part'] ], 'signed' => $signed ];
        if ( $post['part'] === MBP_VIVI_NAME_HD && (string) $order->get_meta( '_mbp_vivi_hd_sent_at' ) === '' ) $order->update_meta_data( '_mbp_vivi_hd_sent_at', $now );
    }

    if ( $sent ) {
        $order->update_meta_data( '_mbp_vivi_records', wp_json_encode( $records ) );
        $order->save();
        $order->add_order_note( sprintf( 'Journalförd i Vivi Care av %s (%s)%s%s.', $user['name'], implode( ', ', $sent ),
            $do_sign ? ( $unsigned ? '; signering misslyckades för ' . implode( ', ', $unsigned ) : ' och signerad' ) : ', ej signerad',
            $hd_edited ? '; hälsodeklarationens text redigerades före inskick' : '' ), false );
        mbp_portal_write_extended_log( 'VIVI-JOURNAL', $order->get_id(), $user );
    }
    if ( $failure ) {
        if ( $sent ) {
            $d = $failure->get_error_data(); $d = is_array( $d ) ? $d : [];
            return new WP_Error( 'mbp_vivi_partial', 'Skickades till Vivi Care: ' . implode( ', ', $sent ) . '. Nästa del misslyckades: ' . $failure->get_error_message(), $d + [ 'status' => 502, 'sent' => $sent ] );
        }
        return $failure;
    }

    return rest_ensure_response( [ 'ok' => true, 'sent' => $sent, 'unsigned' => $unsigned, 'signed' => $do_sign && ! $unsigned, 'records' => $records ] );
}

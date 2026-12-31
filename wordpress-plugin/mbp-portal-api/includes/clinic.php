<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   KLINIKPORTALEN (docs/norge-klinik-plan.md, etapp 2)

   En klinik (första: Kliniken i Strömstad) får en egen, begränsad yta där sjuksköterskan registrerar provtagningar.
   Allt här är skilt från personalens inloggning:
     - egna användare (mbp_clinic_users), exakt en klinik per användare
     - egen sessionscookie (mbp_clinic_session) som personalens API aldrig godtar
     - klinik-id tas alltid från inloggningen, aldrig från anropet
     - provkit tilldelas kliniken av personalen (mbp_clinic_kits); sjuksköterskan kan bara välja bland dem
     - allt kliniken gör skrivs i en revisionslogg (mbp_clinic_audit)
   En order syns hos kliniken bara om ordern har metafältet _mbp_clinic_id = kliniken (patienten valde kliniken i kassan).
   ============================================================= */

define( 'MBP_CLINIC_DB_VERSION', '4' );
define( 'MBP_CLINIC_SESSION_COOKIE', 'mbp_clinic_session' );
define( 'MBP_CLINIC_SESSION_TTL', 10 * HOUR_IN_SECONDS );
define( 'MBP_CLINIC_MAX_FAILS', 5 );
define( 'MBP_CLINIC_LOCK_SECONDS', 15 * MINUTE_IN_SECONDS );
define( 'MBP_CLINIC_OTP_TTL', 10 * MINUTE_IN_SECONDS );
define( 'MBP_CLINIC_UNDO_SECONDS', 12 * HOUR_IN_SECONDS );

/* ---------- Tabeller ---------- */

add_action( 'init', 'mbp_clinic_maybe_create_tables' );
function mbp_clinic_maybe_create_tables(): void {
    $old_v = (string) get_option( 'mbp_clinic_db_v' );
    if ( $old_v === MBP_CLINIC_DB_VERSION ) return;
    global $wpdb;
    $charset = $wpdb->get_charset_collate();
    $p       = $wpdb->prefix;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';

    dbDelta( "CREATE TABLE {$p}mbp_clinics (
        id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        name        VARCHAR(160) NOT NULL,
        country     VARCHAR(2) NOT NULL DEFAULT 'SE',
        type        VARCHAR(16) NOT NULL DEFAULT 'own',
        booking_url VARCHAR(255) NOT NULL DEFAULT '',
        address     VARCHAR(255) NOT NULL DEFAULT '',
        phone       VARCHAR(40) NOT NULL DEFAULT '',
        email       VARCHAR(160) NOT NULL DEFAULT '',
        notes       VARCHAR(500) NOT NULL DEFAULT '',
        services    VARCHAR(120) NOT NULL DEFAULT '',
        active      TINYINT(1) NOT NULL DEFAULT 1,
        created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id)
    ) {$charset};" );

    dbDelta( "CREATE TABLE {$p}mbp_clinic_users (
        id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        clinic_id        BIGINT UNSIGNED NOT NULL,
        username         VARCHAR(64) NOT NULL,
        name             VARCHAR(160) NOT NULL,
        title            VARCHAR(80) NOT NULL DEFAULT '',
        mobile           VARCHAR(24) NOT NULL DEFAULT '',
        password_hash    VARCHAR(255) NOT NULL DEFAULT '',
        must_change      TINYINT(1) NOT NULL DEFAULT 1,
        totp_secret      VARCHAR(64) NULL DEFAULT NULL,
        totp_pending     VARCHAR(64) NULL DEFAULT NULL,
        totp_enrolled_at DATETIME NULL DEFAULT NULL,
        status           VARCHAR(12) NOT NULL DEFAULT 'active',
        failed_attempts  INT NOT NULL DEFAULT 0,
        locked_until     DATETIME NULL DEFAULT NULL,
        last_login_at    DATETIME NULL DEFAULT NULL,
        created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        UNIQUE KEY username (username),
        KEY clinic_id (clinic_id)
    ) {$charset};" );

    dbDelta( "CREATE TABLE {$p}mbp_clinic_kits (
        kit_id      VARCHAR(40) NOT NULL,
        clinic_id   BIGINT UNSIGNED NOT NULL,
        status      VARCHAR(12) NOT NULL DEFAULT 'assigned',
        assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        assigned_by BIGINT UNSIGNED NULL DEFAULT NULL,
        used_by     BIGINT UNSIGNED NULL DEFAULT NULL,
        used_at     DATETIME NULL DEFAULT NULL,
        order_id    BIGINT UNSIGNED NULL DEFAULT NULL,
        PRIMARY KEY  (kit_id),
        KEY clinic_id (clinic_id),
        KEY order_id (order_id)
    ) {$charset};" );

    dbDelta( "CREATE TABLE {$p}mbp_clinic_audit (
        id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        clinic_id  BIGINT UNSIGNED NULL DEFAULT NULL,
        user_id    BIGINT UNSIGNED NULL DEFAULT NULL,
        actor      VARCHAR(64) NOT NULL DEFAULT '',
        action     VARCHAR(32) NOT NULL,
        order_id   BIGINT UNSIGNED NULL DEFAULT NULL,
        detail     VARCHAR(255) NOT NULL DEFAULT '',
        ip         VARCHAR(64) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY clinic_id (clinic_id),
        KEY order_id (order_id)
    ) {$charset};" );

    if ( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}mbp_clinics" ) === 0 ) {
        $wpdb->insert( "{$p}mbp_clinics", [
            'name' => 'Kliniken i Strömstad', 'country' => 'SE', 'type' => 'own', 'active' => 1,
            'services' => 'niptonline_se,niptonline_no', 'created_at' => current_time( 'mysql' ),
        ] );
    }
    // Version 4 (avvikelser per verksamhet): klinikerna som fanns innan dess arbetar bara med niptonline (klinikportalen
    // hanterar bara niptonline-ordrar), svenska och norska. De får den behörigheten en gång; ägaren kan ändra i Inställningar > Kliniker.
    if ( $old_v !== '' && (int) $old_v < 4 ) {
        $wpdb->query( "UPDATE {$p}mbp_clinics SET services = 'niptonline_se,niptonline_no' WHERE services = ''" );
    }
    update_option( 'mbp_clinic_db_v', MBP_CLINIC_DB_VERSION, false );
}

/* ---------- Hjälpare: kliniker, användare, kit ---------- */

function mbp_clinic_get( int $id ): ?array {
    global $wpdb;
    $r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mbp_clinics WHERE id = %d", $id ), ARRAY_A );
    return $r ?: null;
}

function mbp_clinic_all(): array {
    global $wpdb;
    return $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}mbp_clinics ORDER BY id ASC", ARRAY_A ) ?: [];
}

/** Titel som fritext (t.ex. Sjuksköterska), högst 80 tecken, blanksteg hopdragna. Tom sträng = ingen. */
function mbp_clinic_clean_title( $raw ): string {
    return mb_substr( trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $raw ) ) ), 0, 80 );
}

/** "Anna Svensson, Sjuksköterska" (bara namnet om titel saknas). Används i orderanteckningar och loggar. */
function mbp_clinic_user_label( array $user ): string {
    $t = trim( (string) ( $user['title'] ?? '' ) );
    return $t !== '' ? $user['name'] . ', ' . $t : (string) $user['name'];
}

function mbp_clinic_user_get( int $id ): ?array {
    global $wpdb;
    $r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mbp_clinic_users WHERE id = %d", $id ), ARRAY_A );
    return $r ?: null;
}

function mbp_clinic_user_by_username( string $username ): ?array {
    global $wpdb;
    $r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mbp_clinic_users WHERE username = %s", strtolower( trim( $username ) ) ), ARRAY_A );
    return $r ?: null;
}

function mbp_clinic_user_update( int $id, array $data ): bool {
    global $wpdb;
    return $wpdb->update( "{$wpdb->prefix}mbp_clinic_users", $data, [ 'id' => $id ] ) !== false;
}

/** Tillfälligt lösenord utan lättförväxlade tecken (visas en gång för personalen). */
function mbp_clinic_generate_password(): string {
    $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $out = '';
    for ( $i = 0; $i < 14; $i++ ) $out .= $alphabet[ random_int( 0, strlen( $alphabet ) - 1 ) ];
    return $out;
}

/** Kit-ID: samma regler som personalens fält (siffror, bokstäver, bindestreck, högst 40 tecken). */
function mbp_clinic_kit_id_valid( string $id ): bool {
    return $id !== '' && strlen( $id ) <= 40 && (bool) preg_match( '/^[A-Za-z0-9][A-Za-z0-9\-]*$/', $id );
}

function mbp_clinic_kit_get( string $kit_id ): ?array {
    global $wpdb;
    $r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mbp_clinic_kits WHERE kit_id = %s", $kit_id ), ARRAY_A );
    return $r ?: null;
}

/** Är ID:t redan registrerat på en aktiv order? (Samma regel som personalens kit-ID-fält.) */
function mbp_clinic_kit_on_active_order( string $kit_id, int $except_order_id = 0 ): bool {
    $args = [
        'type' => 'shop_order', 'status' => [ 'pending', 'processing', 'on-hold', 'completed' ], 'limit' => 1,
        'meta_key' => '_mbp_kit_id', 'meta_value' => $kit_id, 'return' => 'ids',
    ];
    if ( $except_order_id ) $args['exclude'] = [ $except_order_id ];
    return ! empty( wc_get_orders( $args ) );
}

/** Kit som sköterskan sparat i förväg på en annan aktiv order (reserverat, ej registrerat än). Returnerar order-id eller 0. */
function mbp_clinic_kit_reserved_by( string $kit_id, int $clinic_id, int $except_order_id = 0 ): int {
    $args = [
        'type' => 'shop_order', 'status' => [ 'pending', 'processing', 'on-hold', 'completed' ], 'limit' => 1,
        'meta_key' => '_mbp_clinic_prekit', 'meta_value' => $kit_id, 'return' => 'ids',
    ];
    if ( $except_order_id ) $args['exclude'] = [ $except_order_id ];
    $ids = wc_get_orders( $args );
    foreach ( (array) $ids as $oid ) {
        $o = wc_get_order( (int) $oid );
        if ( $o && (int) $o->get_meta( '_mbp_clinic_id' ) === $clinic_id && (string) $o->get_meta( '_mbp_clinic_sampled_at' ) === '' ) return (int) $oid;
    }
    return 0;
}

/* ---------- Radering: bara det som aldrig använts. Annars avaktiveras (historik och fakturaunderlag ska finnas kvar). ---------- */

/** Användare som aldrig loggat in och inte finns i loggen eller på något kit kan raderas. Annars: stäng av. */
function mbp_clinic_user_deletable( array $u ): bool {
    global $wpdb;
    $p = $wpdb->prefix; $id = (int) $u['id'];
    if ( ! empty( $u['last_login_at'] ) ) return false;
    if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$p}mbp_clinic_audit WHERE user_id = %d", $id ) ) > 0 ) return false;
    if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$p}mbp_clinic_kits WHERE used_by = %d", $id ) ) > 0 ) return false;
    return true;
}

/** Kliniken kan raderas bara om den aldrig haft provkit, ingen order pekar på den och inga användare använts. Annars: avaktivera. */
function mbp_clinic_deletable( int $clinic_id ): bool {
    global $wpdb;
    $p = $wpdb->prefix;
    if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$p}mbp_clinic_kits WHERE clinic_id = %d", $clinic_id ) ) > 0 ) return false;
    $orders = wc_get_orders( [
        'type' => 'shop_order', 'status' => [ 'pending', 'processing', 'on-hold', 'completed', 'cancelled', 'refunded', 'failed' ], 'limit' => 1,
        'meta_key' => '_mbp_clinic_id', 'meta_value' => $clinic_id, 'return' => 'ids',
    ] );
    if ( ! empty( $orders ) ) return false;
    $users = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$p}mbp_clinic_users WHERE clinic_id = %d", $clinic_id ), ARRAY_A ) ?: [];
    foreach ( $users as $u ) if ( ! mbp_clinic_user_deletable( $u ) ) return false;
    return true;
}

/* ---------- Revisionslogg ---------- */

function mbp_clinic_audit( ?array $user, string $action, ?int $order_id = null, string $detail = '', ?int $clinic_id = null, string $actor = '' ): void {
    global $wpdb;
    $wpdb->insert( "{$wpdb->prefix}mbp_clinic_audit", [
        'clinic_id'  => $user ? (int) $user['clinic_id'] : $clinic_id,
        'user_id'    => ( $user && empty( $user['staff_id'] ) ) ? (int) $user['id'] : null,
        'actor'      => $user ? (string) $user['username'] : $actor,
        'action'     => $action,
        'order_id'   => $order_id,
        'detail'     => mb_substr( $detail, 0, 250 ),
        'ip'         => function_exists( 'mbp_portal_get_client_ip' ) ? mbp_portal_get_client_ip() : '',
        'created_at' => current_time( 'mysql' ),
    ] );
}

/* ---------- Session (egen cookie och egna transienter, aldrig personalens) ---------- */

function mbp_clinic_create_session( int $user_id ): string {
    $token = bin2hex( random_bytes( 32 ) );
    set_transient( 'mbp_csess_' . hash( 'sha256', $token ), [ 'user_id' => $user_id, 'created_at' => time() ], MBP_CLINIC_SESSION_TTL );
    return $token;
}

/** Session för personal (ägare) som öppnat klinikportalen från personalportalen: ingen klinikanvändare, bara personalens id + vald klinik. */
function mbp_clinic_create_staff_session( int $staff_id, int $clinic_id ): string {
    $token = bin2hex( random_bytes( 32 ) );
    set_transient( 'mbp_csess_' . hash( 'sha256', $token ), [ 'staff_id' => $staff_id, 'clinic_id' => $clinic_id, 'created_at' => time() ], MBP_CLINIC_SESSION_TTL );
    return $token;
}

/** Den "användare" klinikkoden arbetar med när personal är inne: id 0, markerad med staff_id. Allt loggas som staff:<namn>. */
function mbp_clinic_staff_virtual_user( array $staff, int $clinic_id ): array {
    return [
        'id' => 0, 'staff_id' => (int) $staff['id'], 'clinic_id' => $clinic_id, 'username' => 'staff:' . $staff['name'],
        'name' => (string) $staff['name'], 'title' => 'Personal', 'mobile' => '', 'password_hash' => '', 'must_change' => 0,
        'status' => 'active', 'totp_enrolled_at' => null, 'totp_pending' => null,
    ];
}

function mbp_clinic_destroy_session( string $token ): void {
    delete_transient( 'mbp_csess_' . hash( 'sha256', $token ) );
}

function mbp_clinic_cookie_params( int $expires ): array {
    return [
        'expires' => $expires, 'path' => '/', 'domain' => '.' . parse_url( home_url(), PHP_URL_HOST ),
        'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Strict',
    ];
}

function mbp_clinic_set_cookie( string $token ): void {
    setcookie( MBP_CLINIC_SESSION_COOKIE, $token, mbp_clinic_cookie_params( 0 ) );
}

function mbp_clinic_clear_cookie(): void {
    setcookie( MBP_CLINIC_SESSION_COOKIE, '', mbp_clinic_cookie_params( time() - HOUR_IN_SECONDS ) );
}

function mbp_clinic_current_user(): ?array {
    $token = $_COOKIE[ MBP_CLINIC_SESSION_COOKIE ] ?? '';
    if ( ! is_string( $token ) || strlen( $token ) < 32 ) return null;
    $data = get_transient( 'mbp_csess_' . hash( 'sha256', $token ) );
    if ( $data && ! empty( $data['staff_id'] ) ) {
        // Personalsession: gäller bara så länge ägaren fortfarande är inloggad i personalportalen (utloggning där stänger även här).
        $staff = function_exists( 'mbp_portal_get_current_user' ) ? mbp_portal_get_current_user() : null;
        if ( ! $staff || (int) $staff['id'] !== (int) $data['staff_id'] || $staff['status'] !== 'active' || $staff['role'] !== 'agare' ) return null;
        $clinic = mbp_clinic_get( (int) ( $data['clinic_id'] ?? 0 ) );
        if ( ! $clinic || ! (int) $clinic['active'] ) return null;
        return mbp_clinic_staff_virtual_user( $staff, (int) $clinic['id'] );
    }
    if ( ! $data || empty( $data['user_id'] ) ) return null;
    $user = mbp_clinic_user_get( (int) $data['user_id'] );
    if ( ! $user || $user['status'] !== 'active' ) return null;
    $clinic = mbp_clinic_get( (int) $user['clinic_id'] );
    if ( ! $clinic || ! (int) $clinic['active'] ) return null;
    return $user;
}

/** Behörighet för klinikens REST-rutter. Tvingar bytt lösenord innan något annat går att göra. */
function mbp_clinic_auth_required( WP_REST_Request $request ) {
    $user = mbp_clinic_current_user();
    if ( ! $user ) return new WP_Error( 'mbp_clinic_unauthorized', 'Inte inloggad.', [ 'status' => 401 ] );
    if ( (int) $user['must_change'] ) return new WP_Error( 'mbp_clinic_must_change', 'Byt lösenord först.', [ 'status' => 403 ] );
    return true;
}

/** Som ovan men släpper igenom användare som måste byta lösenord (för me och change-password). */
function mbp_clinic_session_required( WP_REST_Request $request ) {
    return mbp_clinic_current_user() ? true : new WP_Error( 'mbp_clinic_unauthorized', 'Inte inloggad.', [ 'status' => 401 ] );
}

/* ---------- SMS ---------- */

/** Skickar SMS via 46elks. Returnerar true eller WP_Error. $log: order-id om det ska loggas som order-SMS. */
function mbp_clinic_send_sms( string $to_e164, string $text, ?int $order_id = null, bool $log = true ) {
    $res = mbp_tel_elks( 'POST', '/sms', [
        'from' => mbp_tel_sms_sender(), 'to' => $to_e164, 'message' => $text,
    ] );
    if ( is_wp_error( $res ) ) return $res;
    if ( $log ) {
        mbp_tel_log_insert( [
            'kind' => 'sms', 'direction' => 'out', 'order_id' => $order_id, 'peer' => $to_e164,
            'body_enc' => mbp_portal_encrypt_message( $text ),
            'elks_id' => isset( $res['id'] ) ? (string) $res['id'] : null, 'status' => 'sent',
        ] );
    }
    return true;
}

function mbp_clinic_mask_mobile( string $mobile ): string {
    return strlen( $mobile ) > 6 ? substr( $mobile, 0, 3 ) . str_repeat( '•', max( 0, strlen( $mobile ) - 5 ) ) . substr( $mobile, -2 ) : '';
}

/* ---------- Order: åtkomst och format ---------- */

/** Ordern, men bara om den hör till kliniken, är betald och är en niptonline-order. Annars null (samma svar som "finns inte"). */
function mbp_clinic_get_order( int $order_id, int $clinic_id ): ?WC_Order {
    $order = wc_get_order( $order_id );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) return null;
    if ( (int) $order->get_meta( '_mbp_clinic_id' ) !== $clinic_id || $clinic_id <= 0 ) return null;
    if ( $order->get_meta( '_mbp_brand' ) !== 'niptonline' ) return null;
    if ( ! in_array( $order->get_status(), [ 'processing', 'completed', 'on-hold' ], true ) ) return null;
    return $order;
}

function mbp_clinic_format_pnr( string $plain ): string {
    $d = preg_replace( '/\D/', '', $plain );
    if ( strlen( $d ) === 11 ) return substr( $d, 0, 6 ) . ' ' . substr( $d, 6 );
    if ( strlen( $d ) === 12 ) return substr( $d, 0, 8 ) . '-' . substr( $d, 8 );
    return $plain;
}

function mbp_clinic_order_pnr( WC_Order $order ): ?string {
    $enc = (string) $order->get_meta( '_mbp_pnr_enc' );
    if ( $enc === '' ) return null;
    $plain = mbp_portal_decrypt_pnr( $enc );
    return $plain ? preg_replace( '/\D/', '', $plain ) : null;
}

/** Graviditetsvecka "12+3" från beräknat förlossningsdatum i den inskickade hälsodeklarationen, annars null. */
function mbp_clinic_order_week( WC_Order $order ): ?string {
    $enc = (string) $order->get_meta( '_mbp_hd_enc' );
    if ( $enc === '' || ! function_exists( 'mbp_portal_decrypt_hd' ) ) return null;
    $json = mbp_portal_decrypt_hd( $enc );
    $a    = $json ? json_decode( $json, true ) : null;
    $edd  = is_array( $a ) ? (string) ( $a['edd'] ?? '' ) : '';
    if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $edd ) ) return null;
    $ga = mbp_hd_ga_from_edd( $edd );
    return ( $ga['weeks'] >= 4 && $ga['weeks'] <= 42 ) ? $ga['weeks'] . '+' . $ga['d'] : null;
}

function mbp_clinic_order_hd_status( WC_Order $order ): string {
    $s = (string) $order->get_meta( '_mbp_hd_status' );
    return in_array( $s, [ 'sent', 'submitted' ], true ) ? $s : 'none';
}

/** Radformat för listan: ingen känslig data utöver det kliniken behöver. $full lägger till fullt nummer och mobil. */
/** Bokad tid hos kliniken ("Y-m-d H:i", lokal tid), satt av personalen i portalen. Null om ingen tid är bokad. */
function mbp_clinic_booking_at( WC_Order $order ): ?string {
    $v = (string) $order->get_meta( '_mbp_clinic_booked_at' );
    return preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $v ) ? $v : null;
}

/**
 * Tolkar datum + klockslag för en bokad tid. Datumet får inte vara före idag och högst ett år fram, klockslaget 06:00-21:59.
 * Returnerar "Y-m-d H:i" eller WP_Error med klartext. $now är lokal tid som tidsstämpel.
 */
function mbp_clinic_parse_booking( string $date, string $time, int $now ) {
    $date = trim( $date ); $time = trim( $time );
    if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $d ) || ! checkdate( (int) $d[2], (int) $d[3], (int) $d[1] ) ) {
        return new WP_Error( 'mbp_clinic_bad_request', 'Ange ett giltigt datum (ÅÅÅÅ-MM-DD).', [ 'status' => 400 ] );
    }
    if ( ! preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $t ) ) {
        return new WP_Error( 'mbp_clinic_bad_request', 'Ange klockslag som TT:MM.', [ 'status' => 400 ] );
    }
    if ( (int) $t[1] < 6 || (int) $t[1] > 21 ) return new WP_Error( 'mbp_clinic_bad_request', 'Klockslaget måste vara mellan 06:00 och 21:59.', [ 'status' => 400 ] );
    $today = gmdate( 'Y-m-d', $now );
    if ( $date < $today ) return new WP_Error( 'mbp_clinic_bad_request', 'Datumet har redan varit.', [ 'status' => 400 ] );
    if ( $date > gmdate( 'Y-m-d', $now + 366 * 86400 ) ) return new WP_Error( 'mbp_clinic_bad_request', 'Datumet ligger för långt fram.', [ 'status' => 400 ] );
    return $date . ' ' . $time;
}

/**
 * "Min bokade tid" på patientens egen sida: bokad tid, klinikens namn och adress samt vårdgivare (klinikens aktiva användare som har en titel,
 * t.ex. "Ann-Cathrine Erlandsson, leg. sjuksköterska"). Null när ingen tid är bokad, provtagningen redan är gjord eller kliniken är avstängd.
 * Skickas bara till den som har patientens personliga länk. Ingen annan personuppgift än vårdgivarens namn och titel.
 */
function mbp_clinic_patient_booking( WC_Order $order ): ?array {
    $at  = mbp_clinic_booking_at( $order );
    $cid = (int) $order->get_meta( '_mbp_clinic_id' );
    // Norsk order med annan klinik (kit hem): ingen klinik i klinikportalen, men tiden personalen bokat visas på patientens sida.
    if ( $at !== null && $cid <= 0 && function_exists( 'mbp_no_is_other_track' ) && mbp_no_is_other_track( $order ) && (string) $order->get_meta( '_mbp_sampling_status' ) !== 'submitted' ) {
        [ $nm, $ad ] = mbp_no_booking_place( $order );
        return [ 'at' => $at, 'clinic' => $nm, 'address' => $ad, 'country' => 'Sverige', 'providers' => [] ];
    }
    if ( $at === null || $cid <= 0 || (string) $order->get_meta( '_mbp_clinic_sampled_at' ) !== '' ) return null;
    $clinic = mbp_clinic_get( $cid );
    if ( ! $clinic || ! (int) $clinic['active'] ) return null;
    global $wpdb;
    $users = $wpdb->get_results( $wpdb->prepare( "SELECT name, title, status FROM {$wpdb->prefix}mbp_clinic_users WHERE clinic_id = %d ORDER BY id ASC", $cid ), ARRAY_A ) ?: [];
    $providers = [];
    foreach ( $users as $u ) {
        $title = trim( (string) ( $u['title'] ?? '' ) );
        if ( $title === '' || ( $u['status'] ?? 'active' ) !== 'active' ) continue;
        $providers[] = [ 'name' => trim( (string) $u['name'] ), 'title' => $title ];
    }
    return [
        'at'        => $at,
        'clinic'    => (string) $clinic['name'],
        'address'   => (string) $clinic['address'],
        'country'   => (string) $clinic['country'],
        'providers' => $providers,
    ];
}

function mbp_clinic_format_order( WC_Order $order, bool $full = false ): array {
    $pnr = mbp_clinic_order_pnr( $order );
    $row = [
        'id'          => $order->get_id(),
        'orderNumber' => mbp_portal_order_label( $order ),
        'name'        => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
        'pnrMasked'   => $pnr ? mbp_portal_mask_pnr( $pnr ) : '',
        'week'        => mbp_clinic_order_week( $order ),
        'hd'          => mbp_clinic_order_hd_status( $order ),
        'kit'         => (string) $order->get_meta( '_mbp_clinic_kit_id' ) ?: null,
        'prekit'      => (string) $order->get_meta( '_mbp_clinic_sampled_at' ) === '' ? ( (string) $order->get_meta( '_mbp_clinic_prekit' ) ?: null ) : null,
        'sampledAt'   => (string) $order->get_meta( '_mbp_clinic_sampled_at' ) ?: null,
        'bookedAt'    => mbp_clinic_booking_at( $order ),
        'hdSentAt'    => (string) $order->get_meta( '_mbp_hd_sent_at' ) ?: null,
    ];
    if ( $full ) {
        $phone = trim( (string) $order->get_billing_phone() );
        $row['pnr']      = $pnr ? mbp_clinic_format_pnr( $pnr ) : '';
        $row['phone']    = $phone;
        $row['canUndo']  = mbp_clinic_can_undo( $order );
    }
    return $row;
}

function mbp_clinic_can_undo( WC_Order $order ): bool {
    $at = (string) $order->get_meta( '_mbp_clinic_sampled_at' );
    if ( $at === '' ) return false;
    $ts = strtotime( $at );
    return $ts && ( current_time( 'timestamp' ) - $ts ) <= MBP_CLINIC_UNDO_SECONDS;
}

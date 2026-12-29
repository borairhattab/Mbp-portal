<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   TELEFONI – 46elks (niptonline-numret)
   - Vidarekoppling av inkommande samtal (Numbers-API: voice_start)
   - Skicka SMS från numret (patienten kan svara)
   - Uppringning via callback: 46elks ringer personalens mobil först och
     kopplar sedan patienten – patienten ser niptonline-numret.
   - Inkommande SMS (sms_url) + leveransrapporter (whendelivered)

   46elks-uppgifterna sparas krypterade (message-crypto) och visas aldrig
   igen efter att de sparats. De kan alternativt läggas som konstanterna
   MBP_ELKS_USER / MBP_ELKS_PASS i wp-config.php.
   ============================================================= */

define( 'MBP_TEL_DEFAULT_NUMBER', '+46766851112' );
define( 'MBP_TEL_DB_VERSION', '1' );
define( 'MBP_TEL_SMS_MAX_CHARS', 640 );

/* ---------- Tabell ---------- */

add_action( 'init', 'mbp_tel_maybe_create_table' );
function mbp_tel_maybe_create_table(): void {
    if ( get_option( 'mbp_tel_db_v' ) === MBP_TEL_DB_VERSION ) return;
    global $wpdb;
    $charset = $wpdb->get_charset_collate();
    $sql     = "CREATE TABLE {$wpdb->prefix}mbp_portal_telephony_log (
        id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        kind       VARCHAR(8)  NOT NULL,
        direction  VARCHAR(8)  NOT NULL,
        order_id   BIGINT UNSIGNED NULL DEFAULT NULL,
        user_id    BIGINT UNSIGNED NULL DEFAULT NULL,
        peer       VARCHAR(32) NOT NULL DEFAULT '',
        body_enc   TEXT NULL,
        elks_id    VARCHAR(64) NULL DEFAULT NULL,
        status     VARCHAR(16) NOT NULL DEFAULT '',
        read_at    DATETIME NULL DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY order_id (order_id),
        KEY peer (peer),
        KEY elks_id (elks_id)
    ) {$charset};";
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql );
    update_option( 'mbp_tel_db_v', MBP_TEL_DB_VERSION, false );
}

/* ---------- Hjälpfunktioner ---------- */

function mbp_tel_number(): string {
    return (string) get_option( 'mbp_tel_number', MBP_TEL_DEFAULT_NUMBER );
}

/**
 * Avsändarnamn för utgående SMS (alfanumeriskt, max 11 tecken, som Göta vaccins "GotaVaccin").
 * Patienten ser namnet men kan inte svara på det. Samtal (callback) använder fortfarande numret.
 */
function mbp_tel_sms_sender(): string {
    $s = preg_replace( '/[^A-Za-z0-9 ]/', '', (string) get_option( 'mbp_tel_sms_sender', 'NiptOnline' ) );
    $s = substr( trim( $s ), 0, 11 );
    return $s !== '' ? $s : 'NiptOnline';
}

/** Normaliserar till E.164. Bara svenska nummer, utan betalnummer (0900/0939/0944). */
function mbp_tel_normalize( string $raw, bool $allow_foreign = false ): ?string {
    $p = preg_replace( '/[\s\-\(\)\.]/', '', trim( $raw ) );
    if ( $p === '' || $p === null ) return null;
    if ( str_starts_with( $p, '00' ) )      $p = '+' . substr( $p, 2 );
    elseif ( str_starts_with( $p, '0' ) )   $p = '+46' . substr( $p, 1 );
    elseif ( preg_match( '/^46\d/', $p ) )  $p = '+' . $p;
    // Utländskt nummer (bara för SMS, där patienten själv angett numret på ordern eller personalen skrivit in det).
    if ( $allow_foreign && preg_match( '/^\+(?!46)[1-9]\d{7,14}$/', $p ) ) return $p;
    if ( ! preg_match( '/^\+46[1-9]\d{6,9}$/', $p ) ) return null;
    if ( preg_match( '/^\+46(900|939|944)/', $p ) ) return null;
    return $p;
}

function mbp_tel_creds(): ?array {
    if ( defined( 'MBP_ELKS_USER' ) && defined( 'MBP_ELKS_PASS' ) ) {
        return [ MBP_ELKS_USER, MBP_ELKS_PASS ];
    }
    $enc = (string) get_option( 'mbp_tel_elks_cred_enc', '' );
    if ( $enc === '' ) return null;
    $json = mbp_portal_decrypt_message( $enc );
    $d    = $json ? json_decode( $json, true ) : null;
    return ( is_array( $d ) && ! empty( $d['u'] ) && ! empty( $d['p'] ) ) ? [ $d['u'], $d['p'] ] : null;
}

function mbp_tel_elks( string $method, string $path, array $body = [] ) {
    $c = mbp_tel_creds();
    if ( ! $c ) return new WP_Error( 'mbp_tel_no_creds', '46elks-inloggning saknas.' );

    $args = [
        'method'  => strtoupper( $method ),
        'headers' => [ 'Authorization' => 'Basic ' . base64_encode( $c[0] . ':' . $c[1] ) ],
        'timeout' => 15,
    ];
    if ( $body ) $args['body'] = $body;

    $res = wp_remote_request( 'https://api.46elks.com/a1' . $path, $args );
    if ( is_wp_error( $res ) ) return $res;

    $code = (int) wp_remote_retrieve_response_code( $res );
    $raw  = wp_remote_retrieve_body( $res );
    $data = json_decode( $raw, true );
    if ( $code >= 400 ) {
        $msg = is_array( $data ) && ! empty( $data['message'] ) ? $data['message'] : ( is_string( $raw ) && $raw !== '' ? $raw : 'HTTP ' . $code );
        return new WP_Error( 'mbp_tel_elks_error', '46elks: ' . $msg );
    }
    return is_array( $data ) ? $data : [];
}

function mbp_tel_webhook_token(): string {
    $t = (string) get_option( 'mbp_tel_webhook_token', '' );
    if ( $t === '' ) {
        $t = wp_generate_password( 32, false, false );
        update_option( 'mbp_tel_webhook_token', $t, false );
    }
    return $t;
}

function mbp_tel_webhook_url( string $route ): string {
    return add_query_arg( 'token', mbp_tel_webhook_token(), rest_url( 'mbp/v1/telephony/' . $route ) );
}

function mbp_tel_check_token( WP_REST_Request $req ): bool {
    $given = (string) $req->get_param( 'token' );
    return $given !== '' && hash_equals( mbp_tel_webhook_token(), $given );
}

/** Numrets id hos 46elks (hittas via GET /numbers och cachas). */
function mbp_tel_number_id() {
    $id = (string) get_option( 'mbp_tel_number_id', '' );
    if ( $id !== '' ) return $id;

    $res = mbp_tel_elks( 'GET', '/numbers' );
    if ( is_wp_error( $res ) ) return $res;
    foreach ( $res['data'] ?? [] as $n ) {
        if ( ( $n['number'] ?? '' ) === mbp_tel_number() ) {
            update_option( 'mbp_tel_number_id', $n['id'], false );
            return (string) $n['id'];
        }
    }
    return new WP_Error( 'mbp_tel_number_not_found', 'Numret ' . mbp_tel_number() . ' finns inte på 46elks-kontot med dessa uppgifter.' );
}

function mbp_tel_forwarding_state(): array {
    return [
        'enabled' => (bool) get_option( 'mbp_tel_forward_enabled', false ),
        'number'  => (string) get_option( 'mbp_tel_forward_number', '' ),
    ];
}

/** Numrets voice_start: läge Kö pekar på köns webhook (includes/phone-queue.php), annars den fasta vidarekopplingen. */
function mbp_tel_voice_start_json(): string {
    if ( function_exists( 'mbp_pq_mode' ) && mbp_pq_mode() === 'queue' ) return mbp_pq_hook_url( 'voice' );
    return mbp_tel_direct_voice_json();
}

/** Den fasta vidarekopplingen (läge Direkt). Även reservläge om kön får ett fel. */
function mbp_tel_direct_voice_json(): string {
    $f = mbp_tel_forwarding_state();
    // Utan "callerid" – då visas patientens eget nummer på mobilen (verifieras vid första testsamtalet).
    if ( $f['enabled'] && $f['number'] !== '' ) {
        return wp_json_encode( [ 'connect' => $f['number'] ] );
    }
    return wp_json_encode( [ 'hangup' => 'reject' ] );
}

/** Skickar numrets inställningar till 46elks. $what: 'voice' | 'sms' | 'all'. */
function mbp_tel_apply_number_config( string $what = 'all' ) {
    $id = mbp_tel_number_id();
    if ( is_wp_error( $id ) ) return $id;

    $body = [];
    if ( $what === 'voice' || $what === 'all' ) $body['voice_start'] = mbp_tel_voice_start_json();
    if ( $what === 'sms'   || $what === 'all' ) $body['sms_url']     = mbp_tel_webhook_url( 'sms-incoming' );

    $res = mbp_tel_elks( 'POST', '/numbers/' . $id, $body );
    return is_wp_error( $res ) ? $res : true;
}

/* ---------- Logg ---------- */

function mbp_tel_log_insert( array $row ): int {
    global $wpdb;
    $wpdb->insert(
        $wpdb->prefix . 'mbp_portal_telephony_log',
        array_merge( [
            'order_id' => null, 'user_id' => null, 'body_enc' => null, 'elks_id' => null,
            'status' => '', 'read_at' => null, 'created_at' => current_time( 'mysql' ),
        ], $row )
    );
    return (int) $wpdb->insert_id;
}

function mbp_tel_user_name( ?int $id ): string {
    static $cache = [];
    if ( ! $id ) return '';
    if ( ! isset( $cache[ $id ] ) ) {
        $u = mbp_portal_get_user_by_id( $id );
        $cache[ $id ] = $u ? (string) $u['name'] : '';
    }
    return $cache[ $id ];
}

function mbp_tel_row_out( array $r ): array {
    $body = null;
    if ( ! empty( $r['body_enc'] ) ) $body = mbp_portal_decrypt_message( $r['body_enc'] );
    return [
        'id'        => (int) $r['id'],
        'kind'      => $r['kind'],
        'direction' => $r['direction'],
        'orderId'   => $r['order_id'] ? (int) $r['order_id'] : null,
        'peer'      => $r['peer'],
        'text'      => $body,
        'status'    => $r['status'],
        'userName'  => mbp_tel_user_name( $r['user_id'] ? (int) $r['user_id'] : null ),
        'read'      => $r['direction'] === 'out' || ! empty( $r['read_at'] ),
        'createdAt' => mbp_portal_wp_datetime_to_iso( $r['created_at'] ),
    ];
}

function mbp_tel_unread_count(): int {
    global $wpdb;
    return (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM {$wpdb->prefix}mbp_portal_telephony_log
         WHERE kind = 'sms' AND direction = 'in' AND read_at IS NULL"
    );
}

/* ---------- Order- och mottagarhjälp ---------- */

function mbp_tel_order_phone( WC_Order $order, bool $allow_foreign = false ): ?string {
    $raw = '';
    if ( method_exists( $order, 'get_shipping_phone' ) ) $raw = trim( (string) $order->get_shipping_phone() );
    if ( $raw === '' ) $raw = trim( (string) $order->get_billing_phone() );
    return $raw !== '' ? mbp_tel_normalize( $raw, $allow_foreign ) : null;
}

/** Returnerar [WC_Order, E.164] för en niptonline-order, annars WP_Error. */
function mbp_tel_resolve_order_target( int $order_id, bool $allow_foreign = false ) {
    $order = wc_get_order( $order_id );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_tel_no_order', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }
    if ( $order->get_meta( '_mbp_brand' ) !== 'niptonline' ) {
        return new WP_Error( 'mbp_tel_wrong_brand', 'Telefoni gäller bara niptonline-ordrar.', [ 'status' => 400 ] );
    }
    $phone = mbp_tel_order_phone( $order, $allow_foreign );
    if ( ! $phone ) {
        return new WP_Error( 'mbp_tel_no_phone', $allow_foreign ? 'Ordern saknar ett giltigt telefonnummer.' : 'Ordern saknar ett giltigt svenskt telefonnummer (samtal går bara till svenska nummer).', [ 'status' => 400 ] );
    }
    return [ $order, $phone ];
}

function mbp_tel_rate_ok( int $user_id ): bool {
    $key = 'mbp_tel_rl_' . $user_id;
    $n   = (int) get_transient( $key );
    if ( $n >= 30 ) return false;
    set_transient( $key, $n + 1, 10 * MINUTE_IN_SECONDS );
    return true;
}

/** Personalens mobil för uppringning: eget nummer, annars vidarekopplingsnumret. */
function mbp_tel_user_mobile( int $user_id ): ?string {
    $map = (array) get_option( 'mbp_tel_user_mobiles', [] );
    if ( ! empty( $map[ $user_id ] ) ) return (string) $map[ $user_id ];
    $f = mbp_tel_forwarding_state();
    return $f['number'] !== '' ? $f['number'] : null;
}

/* ---------- Provsvars-SMS (när personalen markerar "provsvar rapporterat") ---------- */

/** Tecken som ryms i GSM 7-bit (ett SMS-segment = 153 tecken). Övriga tvingar UCS-2 (70 tecken per segment). */
function mbp_tel_gsm_char_ok( string $ch ): bool {
    return mb_strpos( "@£\$¥èéùìòÇ\nØø\rÅåÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà", $ch ) !== false;
}

/** Förnamn i läsbar form för SMS: "ANDREAS" -> "Andreas", sällsynta tecken (ë, ć …) byts mot närmaste vanliga bokstav, resten tas bort. */
function mbp_tel_sms_first_name( string $raw ): string {
    $raw = trim( preg_replace( '/\s+/u', ' ', $raw ) );
    if ( $raw === '' ) return '';
    $out = '';
    foreach ( mb_str_split( $raw ) as $ch ) {
        if ( ! mbp_tel_gsm_char_ok( $ch ) ) $ch = (string) remove_accents( $ch );
        if ( $ch !== '' && preg_match( '/^[\p{L} \-]$/u', $ch ) && mbp_tel_gsm_char_ok( $ch ) ) $out .= $ch;
    }
    $out = trim( preg_replace( '/\s+/u', ' ', $out ) );
    if ( mb_strlen( $out ) > 30 || $out === '' ) return '';
    return mb_convert_case( mb_strtolower( $out ), MB_CASE_TITLE, 'UTF-8' );
}

function mbp_tel_result_sms_text( WC_Order $order ): string {
    if ( function_exists( 'mbp_no_result_sms_text' ) && ( $no = mbp_no_result_sms_text( $order ) ) !== null ) return $no;   // norska ordrar: fødselsnummer, 11 siffror
    $name = mbp_tel_sms_first_name( (string) $order->get_billing_first_name() );
    $hej  = $name !== '' ? 'Hej ' . $name . '!' : 'Hej!';
    return $hej . "\n"
        . 'Ditt provsvar är klart. Det har skickats till dig i ett lösenordsskyddat mail från Life Genomics. Ditt lösenord är ditt personnummer, 10 siffror utan bindestreck.' . "\n"
        . "Vänliga hälsningar\n"
        . 'NiptOnline';
}

/** Kan ett provsvars-SMS skickas för ordern? [ok, skäl, nummer, text] */
function mbp_tel_result_sms_check( WC_Order $order ): array {
    if ( $order->get_meta( '_mbp_brand' ) !== 'niptonline' ) return [ false, 'SMS skickas bara för niptonline-ordrar.', '', '' ];
    if ( $order->get_meta( '_mbp_pv_data_deleted_at' ) ) return [ false, 'Patientuppgifterna är raderade.', '', '' ];
    if ( $order->get_meta( '_mbp_nipt_result_delivered_at' ) ) return [ false, 'Provsvaret är redan markerat som rapporterat.', '', '' ];
    if ( $order->get_meta( '_mbp_result_sms_sent_at' ) ) return [ false, 'Provsvars-SMS har redan skickats.', '', '' ];
    if ( mbp_tel_creds() === null ) return [ false, '46elks är inte kopplat.', '', '' ];
    $to = mbp_tel_order_phone( $order, true );
    if ( ! $to ) return [ false, 'Ordern saknar ett giltigt telefonnummer.', '', '' ];
    return [ true, '', $to, mbp_tel_result_sms_text( $order ) ];
}

/** Skickar provsvars-SMS. Returnerar [status, meddelande]. status: sent | skipped | failed. */
function mbp_tel_send_result_sms( WC_Order $order, array $operator ): array {
    [ $ok, $why, $to, $text ] = mbp_tel_result_sms_check( $order );
    if ( ! $ok ) return [ 'skipped', $why ];
    if ( ! mbp_tel_rate_ok( (int) $operator['id'] ) ) return [ 'failed', 'För många utskick just nu, SMS:et skickades inte.' ];

    // Markera före sändning: ett dubbelklick får aldrig ge två SMS.
    $order->update_meta_data( '_mbp_result_sms_sent_at', current_time( 'mysql' ) );
    $order->save();

    $res = mbp_tel_elks( 'POST', '/sms', [
        'from'          => mbp_tel_sms_sender(),
        'to'            => $to,
        'message'       => $text,
        'whendelivered' => mbp_tel_webhook_url( 'sms-dlr' ),
    ] );
    if ( is_wp_error( $res ) ) {
        $order->delete_meta_data( '_mbp_result_sms_sent_at' );
        $order->add_order_note( 'Provsvars-SMS kunde inte skickas: ' . $res->get_error_message(), false );
        $order->save();
        return [ 'failed', $res->get_error_message() ];
    }
    mbp_tel_log_insert( [
        'kind' => 'sms', 'direction' => 'out', 'order_id' => $order->get_id(), 'user_id' => (int) $operator['id'],
        'peer' => $to, 'body_enc' => mbp_portal_encrypt_message( $text ),
        'elks_id' => isset( $res['id'] ) ? (string) $res['id'] : null, 'status' => 'sent',
    ] );
    $order->add_order_note( sprintf( 'Provsvars-SMS skickat till patienten av %s.', $operator['name'] ), false );
    return [ 'sent', 'SMS skickat till patienten.' ];
}

function mbp_tel_route_result_sms_preview( WP_REST_Request $req ) {
    $order = wc_get_order( (int) $req->get_param( 'order_id' ) );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) return new WP_Error( 'mbp_tel_no_order', 'Ordern hittades inte.', [ 'status' => 404 ] );
    [ $ok, $why, $to, $text ] = mbp_tel_result_sms_check( $order );
    return rest_ensure_response( [ 'canSend' => $ok, 'reason' => $why, 'number' => $to, 'text' => $text ] );
}

/**
 * Färdig SMS-mall "Nytt meddelande från din läkare" (niptonline). Skickas bara manuellt:
 * personalen klickar på mallen i SMS-fönstret, texten fylls i med förnamn + kortlänk och
 * personalen trycker själv på Skicka (vanliga /telephony/sms). Inget skickas här.
 */
function mbp_tel_doctor_message_sms_text( string $first_name, string $link ): string {
    $name = mbp_tel_sms_first_name( $first_name );
    $hej  = $name !== '' ? 'Hej ' . $name . '!' : 'Hej!';
    return $hej . "\n"
        . "Du har ett nytt meddelande från din läkare på Nipt Online.\n"
        . "Vänligen logga in i patientportalen för att läsa och besvara. Följ länken:\n"
        . $link . "\n"
        . "Vänliga hälsningar\n"
        . 'Nipt Online';
}

/**
 * SMS-mall "Påminn om provtagning" (niptonline): kortversion av mejlet "Har du tagit ditt prov?". Skickas bara manuellt, samma flöde som läkarmallen.
 */
function mbp_tel_sampling_reminder_sms_text( string $first_name, string $link ): string {
    $name = mbp_tel_sms_first_name( $first_name );
    $hej  = $name !== '' ? 'Hej ' . $name . '!' : 'Hej!';
    return $hej . "\n"
        . "När du har tagit blodprovet och skickat paketet: rapportera din provtagningstid i patientportalen. Annars kan Life Genomics inte påbörja analysen av ditt prov. Följ länken:\n"
        . $link . "\n"
        . "Vänliga hälsningar\n"
        . 'Nipt Online';
}

function mbp_tel_route_doctor_sms_template( WP_REST_Request $req ) {
    $order = wc_get_order( (int) $req->get_param( 'order_id' ) );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) return new WP_Error( 'mbp_tel_no_order', 'Ordern hittades inte.', [ 'status' => 404 ] );
    if ( $order->get_meta( '_mbp_brand' ) !== 'niptonline' ) return new WP_Error( 'mbp_tel_not_nipt', 'Mallen finns bara för niptonline-ordrar.', [ 'status' => 400 ] );
    if ( $order->get_meta( '_mbp_pv_data_deleted_at' ) ) return new WP_Error( 'mbp_tel_deleted', 'Patientuppgifterna är raderade.', [ 'status' => 400 ] );
    $link = function_exists( 'mbp_nipt_short_link_for_order' ) ? mbp_nipt_short_link_for_order( $order ) : null;
    if ( ! $link ) return new WP_Error( 'mbp_tel_no_link', 'Ordern har ingen aktiv portallänk (länken har gått ut eller ordern är avslutad). Skicka en ny länk först.', [ 'status' => 409 ] );
    if ( (string) $req->get_param( 'kind' ) === 'sampling' ) {
        return rest_ensure_response( [ 'text' => mbp_tel_sampling_reminder_sms_text( (string) $order->get_billing_first_name(), $link ) ] );
    }
    return rest_ensure_response( [ 'text' => mbp_tel_doctor_message_sms_text( (string) $order->get_billing_first_name(), $link ) ] );
}

/* ---------- REST ---------- */

function mbp_portal_register_telephony_routes(): void {
    $ns    = 'mbp/v1';
    $auth  = 'mbp_portal_auth_required';
    $owner = 'mbp_portal_agare_required';

    $routes = [
        [ '/telephony/status',      'GET',  'mbp_tel_route_status',      $auth  ],
        [ '/telephony/credentials', 'POST', 'mbp_tel_route_credentials', $owner ],
        [ '/telephony/forwarding',  'POST', 'mbp_tel_route_forwarding',  $owner ],
        [ '/telephony/sync',        'POST', 'mbp_tel_route_sync',        $owner ],
        [ '/telephony/my-mobile',   'POST', 'mbp_tel_route_my_mobile',   $auth  ],
        [ '/telephony/sms',         'POST', 'mbp_tel_route_sms',         $auth  ],
        [ '/telephony/call',        'POST', 'mbp_tel_route_call',        $auth  ],
        [ '/telephony/log',         'GET',  'mbp_tel_route_log',         $auth  ],
        [ '/telephony/read',        'POST', 'mbp_tel_route_read',        $auth  ],
        [ '/telephony/result-sms-preview', 'GET', 'mbp_tel_route_result_sms_preview', $auth ],
        [ '/telephony/doctor-sms-template', 'GET', 'mbp_tel_route_doctor_sms_template', $auth ],
    ];
    foreach ( $routes as [ $path, $method, $cb, $perm ] ) {
        register_rest_route( $ns, $path, [ 'methods' => $method, 'callback' => $cb, 'permission_callback' => $perm ] );
    }

    // Publikt (46elks): skyddas av hemlig token i URL:en.
    register_rest_route( $ns, '/telephony/sms-incoming', [
        'methods' => 'POST', 'callback' => 'mbp_tel_route_sms_incoming', 'permission_callback' => '__return_true',
    ] );
    register_rest_route( $ns, '/telephony/sms-dlr', [
        'methods' => 'POST', 'callback' => 'mbp_tel_route_sms_dlr', 'permission_callback' => '__return_true',
    ] );
}

function mbp_tel_route_status( WP_REST_Request $req ): WP_REST_Response {
    $me = mbp_portal_get_current_user();
    $f  = mbp_tel_forwarding_state();
    $map = (array) get_option( 'mbp_tel_user_mobiles', [] );
    return rest_ensure_response( [
        'configured' => mbp_tel_creds() !== null,
        'number'     => mbp_tel_number(),
        'smsSender'  => mbp_tel_sms_sender(),
        'linked'     => (string) get_option( 'mbp_tel_number_id', '' ) !== '',
        'forwarding' => $f,
        'myMobile'   => (string) ( $map[ (int) $me['id'] ] ?? '' ),
        'callbackTo' => mbp_tel_user_mobile( (int) $me['id'] ),
        'unread'     => mbp_tel_unread_count(),
        'alerts'     => ( $me['role'] ?? '' ) === 'agare' && function_exists( 'mbp_alerts_settings' ) ? mbp_alerts_settings() : null,
    ] );
}

function mbp_tel_route_credentials( WP_REST_Request $req ) {
    $u = trim( (string) $req->get_param( 'username' ) );
    $p = trim( (string) $req->get_param( 'password' ) );
    if ( $u === '' || $p === '' ) {
        return new WP_Error( 'mbp_tel_bad_input', 'Både användarnamn och lösenord måste anges.', [ 'status' => 400 ] );
    }
    $enc = mbp_portal_encrypt_message( wp_json_encode( [ 'u' => $u, 'p' => $p ] ) );
    if ( ! $enc ) {
        return new WP_Error( 'mbp_tel_no_key', 'Krypteringsnyckeln saknas på servern.', [ 'status' => 500 ] );
    }
    update_option( 'mbp_tel_elks_cred_enc', $enc, false );
    delete_option( 'mbp_tel_number_id' );

    // Koppla numret: hitta det på kontot och peka inkommande SMS hit.
    $res = mbp_tel_apply_number_config( 'sms' );
    if ( is_wp_error( $res ) ) {
        return new WP_Error( 'mbp_tel_connect_failed', 'Uppgifterna sparades men numret kunde inte kopplas: ' . $res->get_error_message(), [ 'status' => 502 ] );
    }
    return rest_ensure_response( [ 'ok' => true ] );
}

function mbp_tel_route_forwarding( WP_REST_Request $req ) {
    $f = mbp_tel_forwarding_state();

    if ( $req->has_param( 'number' ) ) {
        $n = mbp_tel_normalize( (string) $req->get_param( 'number' ) );
        if ( ! $n ) return new WP_Error( 'mbp_tel_bad_number', 'Ogiltigt telefonnummer.', [ 'status' => 400 ] );
        $f['number'] = $n;
    }
    if ( $req->has_param( 'enabled' ) ) $f['enabled'] = (bool) $req->get_param( 'enabled' );
    if ( $f['enabled'] && $f['number'] === '' ) {
        return new WP_Error( 'mbp_tel_no_forward', 'Ange ett nummer att vidarekoppla till först.', [ 'status' => 400 ] );
    }

    $old = mbp_tel_forwarding_state();
    update_option( 'mbp_tel_forward_number', $f['number'], false );
    update_option( 'mbp_tel_forward_enabled', $f['enabled'] ? 1 : 0, false );

    $res = mbp_tel_apply_number_config( 'voice' );
    if ( is_wp_error( $res ) ) {
        // Återställ så att portalen inte visar något som inte gäller hos 46elks.
        update_option( 'mbp_tel_forward_number', $old['number'], false );
        update_option( 'mbp_tel_forward_enabled', $old['enabled'] ? 1 : 0, false );
        return new WP_Error( 'mbp_tel_apply_failed', $res->get_error_message(), [ 'status' => 502 ] );
    }
    return rest_ensure_response( [ 'forwarding' => mbp_tel_forwarding_state() ] );
}

function mbp_tel_route_sync( WP_REST_Request $req ) {
    $res = mbp_tel_apply_number_config( 'all' );
    if ( is_wp_error( $res ) ) {
        return new WP_Error( 'mbp_tel_apply_failed', $res->get_error_message(), [ 'status' => 502 ] );
    }
    return rest_ensure_response( [ 'ok' => true ] );
}

function mbp_tel_route_my_mobile( WP_REST_Request $req ) {
    $me  = mbp_portal_get_current_user();
    $raw = trim( (string) $req->get_param( 'number' ) );
    $map = (array) get_option( 'mbp_tel_user_mobiles', [] );
    if ( $raw === '' ) {
        unset( $map[ (int) $me['id'] ] );
    } else {
        $n = mbp_tel_normalize( $raw );
        if ( ! $n ) return new WP_Error( 'mbp_tel_bad_number', 'Ogiltigt telefonnummer.', [ 'status' => 400 ] );
        $map[ (int) $me['id'] ] = $n;
    }
    update_option( 'mbp_tel_user_mobiles', $map, false );
    return rest_ensure_response( [ 'myMobile' => (string) ( $map[ (int) $me['id'] ] ?? '' ) ] );
}

/** Mottagare: antingen en niptonline-order (nummer hämtas serverside) eller ett fritt nummer. */
function mbp_tel_resolve_target( WP_REST_Request $req, bool $allow_foreign = false ) {
    $order_id = (int) $req->get_param( 'order_id' );
    if ( $order_id > 0 ) {
        $r = mbp_tel_resolve_order_target( $order_id, $allow_foreign );
        if ( is_wp_error( $r ) ) return $r;
        return [ $r[0], $r[1], $order_id ];
    }
    $to = mbp_tel_normalize( (string) $req->get_param( 'to' ), $allow_foreign );
    if ( ! $to ) return new WP_Error( 'mbp_tel_bad_number', $allow_foreign ? 'Ogiltigt telefonnummer. Utländska nummer anges med landskod, t.ex. +31 6 12345678.' : 'Ogiltigt telefonnummer (samtal går bara till svenska nummer).', [ 'status' => 400 ] );
    return [ null, $to, null ];
}

function mbp_tel_route_sms( WP_REST_Request $req ) {
    $me = mbp_portal_get_current_user();
    $text = trim( (string) $req->get_param( 'message' ) );
    if ( $text === '' ) return new WP_Error( 'mbp_tel_empty', 'Skriv ett meddelande.', [ 'status' => 400 ] );
    if ( mb_strlen( $text ) > MBP_TEL_SMS_MAX_CHARS ) {
        return new WP_Error( 'mbp_tel_too_long', 'Meddelandet är för långt (max ' . MBP_TEL_SMS_MAX_CHARS . ' tecken).', [ 'status' => 400 ] );
    }
    $t = mbp_tel_resolve_target( $req, true );
    if ( is_wp_error( $t ) ) return $t;
    [ $order, $to, $order_id ] = $t;

    if ( ! mbp_tel_rate_ok( (int) $me['id'] ) ) {
        return new WP_Error( 'mbp_tel_rate', 'För många utskick just nu, försök igen om en stund.', [ 'status' => 429 ] );
    }

    $res = mbp_tel_elks( 'POST', '/sms', [
        'from'          => mbp_tel_sms_sender(),
        'to'            => $to,
        'message'       => $text,
        'whendelivered' => mbp_tel_webhook_url( 'sms-dlr' ),
    ] );
    if ( is_wp_error( $res ) ) {
        return new WP_Error( 'mbp_tel_send_failed', $res->get_error_message(), [ 'status' => 502 ] );
    }

    mbp_tel_log_insert( [
        'kind' => 'sms', 'direction' => 'out', 'order_id' => $order_id, 'user_id' => (int) $me['id'],
        'peer' => $to, 'body_enc' => mbp_portal_encrypt_message( $text ),
        'elks_id' => isset( $res['id'] ) ? (string) $res['id'] : null, 'status' => 'sent',
    ] );
    if ( $order ) $order->add_order_note( sprintf( 'SMS skickat till patienten av %s.', $me['name'] ), false );

    return rest_ensure_response( [ 'ok' => true ] );
}

function mbp_tel_route_call( WP_REST_Request $req ) {
    $me = mbp_portal_get_current_user();
    $t  = mbp_tel_resolve_target( $req );
    if ( is_wp_error( $t ) ) return $t;
    [ $order, $to, $order_id ] = $t;

    $mobile = mbp_tel_user_mobile( (int) $me['id'] );
    if ( ! $mobile ) {
        return new WP_Error( 'mbp_tel_no_mobile', 'Ange ditt mobilnummer under Telefoni först – det är dit samtalet kopplas.', [ 'status' => 400 ] );
    }
    if ( ! mbp_tel_rate_ok( (int) $me['id'] ) ) {
        return new WP_Error( 'mbp_tel_rate', 'För många samtal just nu, försök igen om en stund.', [ 'status' => 429 ] );
    }

    $res = mbp_tel_elks( 'POST', '/calls', [
        'from'        => mbp_tel_number(),
        'to'          => $mobile,
        'voice_start' => wp_json_encode( [ 'connect' => $to, 'callerid' => mbp_tel_number() ] ),
    ] );
    if ( is_wp_error( $res ) ) {
        return new WP_Error( 'mbp_tel_call_failed', $res->get_error_message(), [ 'status' => 502 ] );
    }

    mbp_tel_log_insert( [
        'kind' => 'call', 'direction' => 'out', 'order_id' => $order_id, 'user_id' => (int) $me['id'],
        'peer' => $to, 'elks_id' => isset( $res['id'] ) ? (string) $res['id'] : null, 'status' => 'started',
    ] );
    if ( $order ) $order->add_order_note( sprintf( 'Samtal till patienten startat av %s.', $me['name'] ), false );

    return rest_ensure_response( [ 'ok' => true, 'ringing' => $mobile ] );
}

function mbp_tel_route_log( WP_REST_Request $req ): WP_REST_Response {
    global $wpdb;
    $t        = $wpdb->prefix . 'mbp_portal_telephony_log';
    $order_id = (int) $req->get_param( 'order_id' );
    $limit    = max( 1, min( 200, (int) ( $req->get_param( 'limit' ) ?: 100 ) ) );

    if ( $order_id > 0 ) {
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$t} WHERE order_id = %d ORDER BY created_at ASC, id ASC LIMIT %d", $order_id, $limit
        ), ARRAY_A );
    } else {
        $rows = array_reverse( $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$t} ORDER BY created_at DESC, id DESC LIMIT %d", $limit
        ), ARRAY_A ) );
    }

    $out = array_map( 'mbp_tel_row_out', $rows ?: [] );
    // Orderkontext till Telefoni-listan (ordernummer + patientnamn).
    foreach ( $out as &$r ) {
        if ( $r['orderId'] && ( $o = wc_get_order( $r['orderId'] ) ) && ! is_a( $o, 'WC_Order_Refund' ) ) {
            $r['orderNumber']  = $o->get_order_number();
            $r['market']       = mbp_portal_order_market( $o );
            $r['customerName'] = trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() );
        }
    }
    unset( $r );

    return rest_ensure_response( [ 'items' => $out, 'unread' => mbp_tel_unread_count() ] );
}

function mbp_tel_route_read( WP_REST_Request $req ): WP_REST_Response {
    global $wpdb;
    $t        = $wpdb->prefix . 'mbp_portal_telephony_log';
    $order_id = (int) $req->get_param( 'order_id' );
    $peer     = mbp_tel_normalize( (string) $req->get_param( 'peer' ) );
    $now      = current_time( 'mysql' );

    if ( $order_id > 0 ) {
        $wpdb->query( $wpdb->prepare(
            "UPDATE {$t} SET read_at = %s WHERE kind='sms' AND direction='in' AND read_at IS NULL AND order_id = %d", $now, $order_id
        ) );
    } elseif ( $peer ) {
        $wpdb->query( $wpdb->prepare(
            "UPDATE {$t} SET read_at = %s WHERE kind='sms' AND direction='in' AND read_at IS NULL AND peer = %s", $now, $peer
        ) );
    }
    return rest_ensure_response( [ 'unread' => mbp_tel_unread_count() ] );
}

/* ---------- Webhooks från 46elks ---------- */

function mbp_tel_route_sms_dlr( WP_REST_Request $req ) {
    if ( ! mbp_tel_check_token( $req ) ) return new WP_REST_Response( null, 403 );

    $id     = sanitize_text_field( (string) $req->get_param( 'id' ) );
    $status = sanitize_text_field( (string) $req->get_param( 'status' ) );
    if ( $id !== '' && in_array( $status, [ 'delivered', 'failed' ], true ) ) {
        global $wpdb;
        $wpdb->update( $wpdb->prefix . 'mbp_portal_telephony_log', [ 'status' => $status ], [ 'elks_id' => $id, 'direction' => 'out' ] );
    }
    return new WP_REST_Response( null, 200 );
}

function mbp_tel_find_order_for_peer( string $peer ): ?int {
    global $wpdb;
    $t  = $wpdb->prefix . 'mbp_portal_telephony_log';
    $id = $wpdb->get_var( $wpdb->prepare(
        "SELECT order_id FROM {$t} WHERE peer = %s AND order_id IS NOT NULL ORDER BY id DESC LIMIT 1", $peer
    ) );
    if ( $id ) return (int) $id;

    // Annars: senaste niptonline-order med detta nummer (olika skrivsätt provas).
    $local    = '0' . substr( $peer, 3 );
    $variants = [ $peer, $local, substr( $peer, 1 ) ];
    foreach ( $variants as $v ) {
        $orders = wc_get_orders( [
            'limit' => 1, 'orderby' => 'date', 'order' => 'DESC', 'return' => 'ids',
            'billing_phone' => $v, 'meta_key' => '_mbp_brand', 'meta_value' => 'niptonline',
        ] );
        if ( ! empty( $orders ) ) return (int) $orders[0];
    }
    return null;
}

function mbp_tel_route_sms_incoming( WP_REST_Request $req ) {
    if ( ! mbp_tel_check_token( $req ) ) return new WP_REST_Response( null, 403 );

    $elks_id = sanitize_text_field( (string) $req->get_param( 'id' ) );
    $from    = sanitize_text_field( (string) $req->get_param( 'from' ) );
    $message = trim( (string) wp_unslash( $req->get_param( 'message' ) ) );
    if ( $from === '' || $message === '' ) return new WP_REST_Response( null, 200 );

    global $wpdb;
    $t = $wpdb->prefix . 'mbp_portal_telephony_log';
    if ( $elks_id !== '' && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE elks_id = %s AND direction = 'in' LIMIT 1", $elks_id ) ) ) {
        return new WP_REST_Response( null, 200 ); // dubblett
    }

    $peer     = mbp_tel_normalize( $from ) ?: substr( $from, 0, 32 );
    $order_id = str_starts_with( $peer, '+' ) ? mbp_tel_find_order_for_peer( $peer ) : null;

    mbp_tel_log_insert( [
        'kind' => 'sms', 'direction' => 'in', 'order_id' => $order_id, 'peer' => $peer,
        'body_enc' => mbp_portal_encrypt_message( mb_substr( $message, 0, 1600 ) ),
        'elks_id' => $elks_id !== '' ? $elks_id : null, 'status' => 'received',
    ] );

    if ( $order_id ) {
        if ( ! in_array( 'sms_received', mbp_portal_get_unseen_event_types_for_order( $order_id ), true ) ) {
            mbp_portal_insert_order_event( $order_id, 'sms_received' );
        }
        if ( $order = wc_get_order( $order_id ) ) $order->add_order_note( 'SMS-svar inkom från patienten.', false );
    }
    return new WP_REST_Response( null, 200 );
}

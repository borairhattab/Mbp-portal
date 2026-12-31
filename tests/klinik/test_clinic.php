<?php
/* PHP-tester för klinikportalen (docs/norge-klinik-plan.md), utan WordPress/databas:
 *   php tests/klinik/test_clinic.php <sökväg till wordpress-plugin/mbp-portal-api>
 * Körs på servern (datorn saknar PHP), se tools/run-php-tests.sh. Allt är påhittat: inga riktiga nummer eller patienter. */
ob_start();
define( 'ABSPATH', '/fake/wp/' );
define( 'DAY_IN_SECONDS', 86400 ); define( 'HOUR_IN_SECONDS', 3600 ); define( 'MINUTE_IN_SECONDS', 60 );
define( 'MBP_NIPTONLINE_ORIGIN', 'https://niptonline.se' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'MBP_HD_TOKEN_TTL', 7 * DAY_IN_SECONDS );
define( 'MBP_PNR_KEY_B64', base64_encode( str_repeat( 'k', 32 ) ) ); // testnyckel
$plugin_dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );

$GLOBALS['actions'] = [];
function add_action( ...$a ) {} function add_filter( ...$a ) {} function register_rest_route( ...$a ) { $GLOBALS['routes'][] = $a; }
function home_url( $p = '' ) { return 'https://mbp.example' . $p; }
function untrailingslashit( $s ) { return rtrim( $s, '/' ); }
function wp_date( $f, $ts = null ) { return gmdate( $f, $ts ?? $GLOBALS['now'] ); }
function current_time( $t ) { return $t === 'timestamp' ? $GLOBALS['now'] : gmdate( 'Y-m-d H:i:s', $GLOBALS['now'] ); }
function get_option( $k, $d = false ) { return $k === 'admin_email' ? 'admin@mbp.example' : $d; }
function update_option( ...$a ) {}
function get_transient( $k ) { return $GLOBALS['transients'][ $k ] ?? false; }
function set_transient( $k, $v, $ttl = 0 ) { $GLOBALS['transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); return true; }
function wp_salt( $s = 'auth' ) { return 'salt-' . $s; }
function sanitize_text_field( $s ) { return trim( (string) $s ); }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s ); }
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function rest_ensure_response( $v ) { return $v; }
function rest_sanitize_boolean( $v ) { return filter_var( $v, FILTER_VALIDATE_BOOLEAN ); }
function is_ssl() { return true; }
function parse_url_stub() {}
function wc_get_order( $id ) { return $GLOBALS['orders'][ $id ] ?? false; }
function is_email( $e ) { return (bool) filter_var( $e, FILTER_VALIDATE_EMAIL ); }
function wc_get_orders( $args ) {
    if ( ( $args['meta_key'] ?? '' ) === '_mbp_clinic_prekit' ) return array_values( array_diff( $GLOBALS['prekit_ids'] ?? [], $args['exclude'] ?? [] ) );                       // vem har kitet sparat i förväg
    if ( ( $args['meta_query'][0]['key'] ?? '' ) === '_mbp_clinic_prekit' ) return $GLOBALS['prekit_orders'] ?? [];        // alla ordrar med förval (objekt)
    return $GLOBALS['dupes'] ?? [];
}
function mbp_portal_insert_order_event( $id, $type ) { $GLOBALS['events'][] = [ $id, $type ]; }
function mbp_portal_send_patient_mail( ...$a ) { $GLOBALS['mails'][] = $a; return true; }
function mbp_portal_decrypt_hd( $enc ) { return str_starts_with( $enc, 'enc:' ) ? substr( $enc, 4 ) : null; }
function mbp_portal_encrypt_message( $s ) { return 'enc:' . $s; }
function mbp_tel_log_insert( $row ) { $GLOBALS['smslog'][] = $row; return 1; }
function mbp_tel_elks( $m, $p, $body = [] ) { $GLOBALS['sms'][] = $body; return [ 'id' => 'x1' ]; }
function mbp_tel_sms_sender() { return 'NiptOnline'; }
function mbp_tel_sms_first_name( $s ) { return trim( $s ); }
function mbp_portal_get_user_by_id( int $id ): ?array { return [ 'id' => $id, 'name' => 'Personal', 'email' => 'p@example.invalid', 'role' => 'agare', 'status' => 'active' ]; }
function mbp_tel_normalize( string $raw, bool $f = false ): ?string { $p = preg_replace( '/[\s\-]/', '', $raw ); if ( str_starts_with( $p, '0' ) ) $p = '+46' . substr( $p, 1 ); return preg_match( '/^\+[1-9]\d{7,14}$/', $p ) ? $p : null; } // förenklad kopia av den riktiga
function mbp_tel_order_phone( $o, $f = false ) { return '+4700000001'; }

class WP_Error {
    public array $data;
    function __construct( public string $code = '', public string $message = '', $data = [] ) { $this->data = (array) $data; }
    function get_error_message() { return $this->message; }
}
class WP_REST_Response {}
class WP_REST_Request implements ArrayAccess {
    function __construct( public array $p = [] ) {}
    function get_param( $k ) { return $this->p[ $k ] ?? null; }
    function offsetExists( $o ): bool { return isset( $this->p[ $o ] ); } function offsetGet( $o ): mixed { return $this->p[ $o ] ?? null; }
    function offsetSet( $o, $v ): void { $this->p[ $o ] = $v; } function offsetUnset( $o ): void { unset( $this->p[ $o ] ); }
}
abstract class WC_Order_Refund {}
class WC_Order {
    public array $m = []; public array $notes = []; public string $status = 'processing'; public int $saves = 0;
    function __construct( public int $id = 1 ) {}
    function get_id() { return $this->id; } function get_status() { return $this->status; }
    function get_meta( $k ) { return $this->m[ $k ] ?? ''; } function update_meta_data( $k, $v ) { $this->m[ $k ] = $v; } function delete_meta_data( $k ) { unset( $this->m[ $k ] ); }
    function add_order_note( $n, $c = false ) { $this->notes[] = $n; } function save() { $this->saves++; }
    function get_order_number() { return (string) ( 2800 + $this->id ); }
    function get_billing_first_name() { return 'Kari'; } function get_billing_last_name() { return 'Eksempel'; }
    function get_billing_email() { return 'kari@example.invalid'; } function get_billing_phone() { return '+4700000001'; }
    function get_currency() { return 'NOK'; }
}

/* Minimal fejk-databas: förstår bara de frågor klinikkoden ställer. */
class FakeDb {
    public string $prefix = 'wp_'; public int $insert_id = 0;
    public array $users = [], $clinics = [], $kits = [], $audit = [];
    public bool $race = false;
    function prepare( $q, ...$args ) {
        $i = 0; return preg_replace_callback( '/%[ds]/', function ( $m ) use ( &$i, $args ) { $v = $args[ $i++ ]; return $m[0] === '%d' ? (string) (int) $v : "'" . addslashes( (string) $v ) . "'"; }, $q );
    }
    function get_row( $sql, $out = null ) {
        if ( preg_match( '/mbp_clinic_users WHERE id = (\d+)/', $sql, $m ) ) return $this->users[ (int) $m[1] ] ?? null;
        if ( preg_match( '/mbp_clinics WHERE id = (\d+)/', $sql, $m ) ) return $this->clinics[ (int) $m[1] ] ?? null;
        if ( preg_match( "/mbp_clinic_users WHERE username = '([^']*)'/", $sql, $m ) ) { foreach ( $this->users as $u ) if ( $u['username'] === stripslashes( $m[1] ) ) return $u; return null; }
        if ( preg_match( "/mbp_clinic_kits WHERE kit_id = '([^']*)'/", $sql, $m ) ) return $this->kits[ stripslashes( $m[1] ) ] ?? null;
        return null;
    }
    function get_results( $sql, $out = null ) {
        if ( str_contains( $sql, 'mbp_clinic_kits' ) && str_contains( $sql, 'used_at >=' ) && preg_match( "/clinic_id = (\d+) AND status = 'used' AND used_at >= '([^']*)' AND used_at < '([^']*)'/", $sql, $m ) ) {
            return array_values( array_filter( $this->kits, fn( $k ) => (int) $k['clinic_id'] === (int) $m[1] && $k['status'] === 'used' && ! empty( $k['used_at'] ) && $k['used_at'] >= $m[2] && $k['used_at'] < $m[3] ) );
        }
        if ( str_contains( $sql, 'mbp_clinic_kits' ) && str_contains( $sql, "status IN ('assigned','used')" ) && preg_match( '/clinic_id = (\d+)/', $sql, $m ) ) {
            return array_values( array_map( fn( $k ) => $k + [ 'used_at' => null, 'order_id' => null ], array_filter( $this->kits, fn( $k ) => (int) $k['clinic_id'] === (int) $m[1] && in_array( $k['status'], [ 'assigned', 'used' ], true ) ) ) );
        }
        if ( preg_match( '/mbp_clinic_users WHERE clinic_id = (\d+)/', $sql, $m ) ) return array_values( array_filter( $this->users, fn( $u ) => (int) $u['clinic_id'] === (int) $m[1] ) );
        return str_contains( $sql, 'mbp_clinics' ) ? array_values( $this->clinics ) : [];
    }
    function get_var( $sql ) {
        if ( preg_match( '/mbp_clinic_audit WHERE user_id = (\d+)/', $sql, $m ) ) return count( array_filter( $this->audit, fn( $a ) => (int) ( $a['user_id'] ?? 0 ) === (int) $m[1] ) );
        if ( preg_match( '/mbp_clinic_kits WHERE used_by = (\d+)/', $sql, $m ) ) return count( array_filter( $this->kits, fn( $k ) => (int) ( $k['used_by'] ?? 0 ) === (int) $m[1] ) );
        if ( preg_match( '/mbp_clinic_kits WHERE clinic_id = (\d+)/', $sql, $m ) ) return count( array_filter( $this->kits, fn( $k ) => (int) $k['clinic_id'] === (int) $m[1] ) );
        return null;
    }
    function delete( $t, $where ) {
        if ( str_ends_with( $t, 'mbp_clinic_users' ) ) { foreach ( $this->users as $id => $u ) if ( ( isset( $where['id'] ) && (int) $id === (int) $where['id'] ) || ( isset( $where['clinic_id'] ) && (int) $u['clinic_id'] === (int) $where['clinic_id'] ) ) unset( $this->users[ $id ] ); }
        if ( str_ends_with( $t, 'mbp_clinics' ) ) unset( $this->clinics[ (int) $where['id'] ] );
        return 1;
    }
    function query( $sql ) {
        if ( preg_match( "/SET status = 'used'.*WHERE kit_id = '([^']*)' AND clinic_id = (\d+) AND status = 'assigned'/s", $sql, $m ) ) {
            $k = stripslashes( $m[1] );
            if ( $this->race || ! isset( $this->kits[ $k ] ) || (int) $this->kits[ $k ]['clinic_id'] !== (int) $m[2] || $this->kits[ $k ]['status'] !== 'assigned' ) return 0;
            $this->kits[ $k ]['status'] = 'used'; $this->kits[ $k ]['order_id'] = 1; return 1;
        }
        if ( preg_match( "/SET status = 'assigned'.*WHERE kit_id = '([^']*)' AND clinic_id = (\d+) AND order_id = (\d+)/s", $sql, $m ) ) {
            $k = stripslashes( $m[1] );
            if ( isset( $this->kits[ $k ] ) && (int) $this->kits[ $k ]['order_id'] === (int) $m[3] ) { $this->kits[ $k ]['status'] = 'assigned'; $this->kits[ $k ]['order_id'] = null; return 1; }
            return 0;
        }
        return 0;
    }
    function insert( $t, $row ) {
        if ( str_ends_with( $t, 'mbp_clinic_audit' ) ) $this->audit[] = $row;
        if ( str_ends_with( $t, 'mbp_clinic_kits' ) ) $this->kits[ $row['kit_id'] ] = $row;
        if ( str_ends_with( $t, 'mbp_clinic_users' ) ) { $id = max( array_keys( $this->users ) ) + 1; $this->users[ $id ] = $row + [ 'id' => $id, 'failed_attempts' => 0, 'locked_until' => null, 'totp_secret' => null, 'totp_enrolled_at' => null ]; $this->insert_id = $id; return 1; }
        if ( str_ends_with( $t, 'mbp_clinics' ) ) { $id = max( array_keys( $this->clinics ) ) + 1; $this->clinics[ $id ] = $row + [ 'id' => $id ]; $this->insert_id = $id; return 1; }
        $this->insert_id = 1; return 1;
    }
    function update( $t, $data, $where ) { if ( str_ends_with( $t, 'mbp_clinics' ) && isset( $this->clinics[ $where['id'] ] ) ) $this->clinics[ $where['id'] ] = $data + $this->clinics[ $where['id'] ]; if ( str_ends_with( $t, 'mbp_clinic_kits' ) && isset( $this->kits[ $where['kit_id'] ] ) ) $this->kits[ $where['kit_id'] ] = $data + $this->kits[ $where['kit_id'] ]; if ( str_ends_with( $t, 'mbp_clinic_users' ) && isset( $this->users[ $where['id'] ] ) ) $this->users[ $where['id'] ] = $data + $this->users[ $where['id'] ]; return 1; }
}

$n = 0; $fel = 0;
function t( string $name, $got, $want ): void {
    global $n, $fel; $n++;
    if ( $got !== $want ) { $fel++; echo "FEL $name\n  fick   " . json_encode( $got ) . "\n  väntade " . json_encode( $want ) . "\n"; }
}
function code_of( $r ): string { return $r instanceof WP_Error ? $r->code : 'ok'; }

$GLOBALS['now'] = strtotime( '2026-12-21 10:00:00 UTC' );
$GLOBALS['transients'] = []; $GLOBALS['events'] = []; $GLOBALS['mails'] = []; $GLOBALS['sms'] = []; $GLOBALS['smslog'] = []; $GLOBALS['orders'] = []; $GLOBALS['dupes'] = [];

require $plugin_dir . '/includes/brand.php';
require_once $plugin_dir . '/includes/market.php';
require $plugin_dir . '/includes/hd-schema.php';
require $plugin_dir . '/includes/rest/pnr.php';
require_once $plugin_dir . '/includes/rest/niptonline-shop.php';
require $plugin_dir . '/includes/auth.php';
require $plugin_dir . '/includes/deviation-scope.php';
require $plugin_dir . '/includes/clinic.php';
require $plugin_dir . '/includes/clinic-report.php';
require $plugin_dir . '/includes/rest/clinic.php';

$db = new FakeDb(); $GLOBALS['wpdb'] = $db;
$db->clinics[1] = [ 'id' => 1, 'name' => 'Kliniken i Strömstad', 'country' => 'SE', 'active' => 1 ];
$db->clinics[2] = [ 'id' => 2, 'name' => 'Annan klinik', 'country' => 'SE', 'active' => 1 ];
$db->users[10] = [ 'id' => 10, 'clinic_id' => 1, 'username' => 'ancis', 'name' => 'Ancis', 'mobile' => '+4700000002', 'password_hash' => password_hash( 'korrekt-hest-batteri', PASSWORD_DEFAULT ), 'must_change' => 0, 'status' => 'active', 'totp_secret' => null, 'totp_enrolled_at' => null, 'failed_attempts' => 0, 'locked_until' => null ];
$db->users[11] = [ 'id' => 11, 'clinic_id' => 2, 'username' => 'annan', 'name' => 'Annan', 'mobile' => '', 'password_hash' => '', 'must_change' => 0, 'status' => 'active', 'totp_secret' => null, 'totp_enrolled_at' => null, 'failed_attempts' => 0, 'locked_until' => null ];
$db->users[12] = [ 'id' => 12, 'clinic_id' => 1, 'username' => 'ny', 'name' => 'Ny', 'mobile' => '', 'password_hash' => '', 'must_change' => 1, 'status' => 'active', 'totp_secret' => null, 'totp_enrolled_at' => null, 'failed_attempts' => 0, 'locked_until' => null ];
foreach ( [ 'K-0001', 'K-0002' ] as $k ) $db->kits[ $k ] = [ 'kit_id' => $k, 'clinic_id' => 1, 'status' => 'assigned', 'order_id' => null ];
$db->kits['K-ANNAN'] = [ 'kit_id' => 'K-ANNAN', 'clinic_id' => 2, 'status' => 'assigned', 'order_id' => null ];
$db->kits['K-ANVAND'] = [ 'kit_id' => 'K-ANVAND', 'clinic_id' => 1, 'status' => 'used', 'order_id' => 99 ];

function enc_pnr( string $p ): string { $nonce = str_repeat( 'n', SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ); return base64_encode( $nonce . sodium_crypto_secretbox( $p, $nonce, str_repeat( 'k', 32 ) ) ); }
function login_as( int $uid ): void {
    $tok = str_repeat( 'a', 64 ) . $uid; $_COOKIE[ MBP_CLINIC_SESSION_COOKIE ] = $tok;
    $GLOBALS['transients'][ 'mbp_csess_' . hash( 'sha256', $tok ) ] = [ 'user_id' => $uid, 'created_at' => time() ];
}
function mk_order( int $id, array $meta = [], string $status = 'processing' ): WC_Order {
    $o = new WC_Order( $id ); $o->status = $status;
    $o->m = array_merge( [ '_mbp_brand' => 'niptonline', '_mbp_market' => 'NO', '_mbp_clinic_id' => 1, '_mbp_pnr_enc' => enc_pnr( '01019000000' ), '_mbp_hd_status' => 'submitted',
        '_mbp_hd_enc' => 'enc:' . json_encode( [ 'edd' => gmdate( 'Y-m-d', $GLOBALS['now'] + 168 * DAY_IN_SECONDS ) ] ) ], $meta );
    $GLOBALS['orders'][ $id ] = $o; return $o;
}

/* ---------- Rena hjälpare ---------- */
t( 'kit-ID giltiga', [ mbp_clinic_kit_id_valid( 'K-0001' ), mbp_clinic_kit_id_valid( '26B00000001' ) ], [ true, true ] );
t( 'kit-ID ogiltiga', [ mbp_clinic_kit_id_valid( '' ), mbp_clinic_kit_id_valid( 'a b' ), mbp_clinic_kit_id_valid( '-x' ), mbp_clinic_kit_id_valid( str_repeat( 'a', 41 ) ), mbp_clinic_kit_id_valid( "x'; DROP" ) ], [ false, false, false, false, false ] );
t( 'personnummer formateras', [ mbp_clinic_format_pnr( '01019000000' ), mbp_clinic_format_pnr( '199001010000' ) ], [ '010190 00000', '19900101-0000' ] );
t( 'mobil maskas', mbp_clinic_mask_mobile( '+4700000002' ), '+47••••••02' );
t( 'lösenord: 14 tecken utan o/0/l/1/I', (bool) preg_match( '/^[a-hj-km-np-zA-HJ-NP-Z2-9]{14}$/', mbp_clinic_generate_password() ), true );
t( 'engångskod hashas, inte klartext', mbp_clinic_otp_hash( '123456' ) !== '123456' && mbp_clinic_otp_hash( '123456' ) === mbp_clinic_otp_hash( '123456' ), true );

/* ---------- Åtkomst: kliniken ser bara sina egna betalda ordrar ---------- */
mk_order( 1 ); mk_order( 2, [ '_mbp_clinic_id' => 2 ] ); mk_order( 3, [], 'refunded' ); mk_order( 4, [ '_mbp_brand' => 'provitalia' ] ); mk_order( 5, [], 'pending' ); mk_order( 6, [ '_mbp_clinic_id' => '' ] );
t( 'egen order syns', mbp_clinic_get_order( 1, 1 ) instanceof WC_Order, true );
t( 'annan kliniks order syns inte', mbp_clinic_get_order( 2, 1 ), null );
t( 'återbetald order syns inte', mbp_clinic_get_order( 3, 1 ), null );
t( 'annat varumärke syns inte', mbp_clinic_get_order( 4, 1 ), null );
t( 'obetald order syns inte', mbp_clinic_get_order( 5, 1 ), null );
t( 'order utan klinik syns inte', mbp_clinic_get_order( 6, 1 ), null );
t( 'order som inte finns', mbp_clinic_get_order( 77, 1 ), null );
t( 'klinik 0 ser aldrig något', mbp_clinic_get_order( 6, 0 ), null );

/* ---------- Session ---------- */
unset( $_COOKIE[ MBP_CLINIC_SESSION_COOKIE ] );
t( 'ingen cookie = ingen användare', mbp_clinic_current_user(), null );
login_as( 10 ); t( 'inloggad klinikanvändare', mbp_clinic_current_user()['username'], 'ancis' );
t( 'behörighet ok', mbp_clinic_auth_required( new WP_REST_Request() ), true );
login_as( 12 ); t( 'måste byta lösenord: spärrar vanliga rutter', code_of( mbp_clinic_auth_required( new WP_REST_Request() ) ), 'mbp_clinic_must_change' );
t( '...men släpps igenom till byte av lösenord', mbp_clinic_session_required( new WP_REST_Request() ), true );
$db->users[10]['status'] = 'inactive'; login_as( 10 ); t( 'avstängd användare förlorar sessionen', mbp_clinic_current_user(), null ); $db->users[10]['status'] = 'active';
$_COOKIE[ MBP_CLINIC_SESSION_COOKIE ] = 'kort'; t( 'trasig cookie', mbp_clinic_current_user(), null );
t( 'personalens cookie ger ingen klinikinloggning', MBP_CLINIC_SESSION_COOKIE !== 'mbp_session', true );

/* ---------- Lista och detalj ---------- */
login_as( 10 );
$d = mbp_clinic_route_patient( new WP_REST_Request( [ 'id' => 1 ] ) );
t( 'detalj: fullt personnummer och vecka', [ $d['pnr'], $d['week'], $d['hd'], $d['orderNumber'] ], [ '010190 00000', '16+0', 'submitted', 'NOR2801' ] );
t( 'visning loggas', end( $db->audit )['action'], 'PATIENT_VIEW' );
$cnt = count( $db->audit ); mbp_clinic_route_patient( new WP_REST_Request( [ 'id' => 1 ] ) );
t( 'upprepad uppdatering loggas inte igen', count( $db->audit ), $cnt );
t( 'annan kliniks patient: 404', code_of( mbp_clinic_route_patient( new WP_REST_Request( [ 'id' => 2 ] ) ) ), 'mbp_clinic_not_found' );
$l = mbp_clinic_format_order( mk_order( 8, [ '_mbp_hd_status' => 'sent', '_mbp_hd_enc' => '' ] ) );
t( 'lista visar maskat nummer, ingen mobil', [ $l['pnrMasked'], isset( $l['pnr'] ), isset( $l['phone'] ), $l['hd'], $l['week'] ], [ '010190-*****', false, false, 'sent', null ] );

/* ---------- Registrera provtagning ---------- */
function sample( int $oid, array $p ) { return mbp_clinic_route_sample( new WP_REST_Request( [ 'id' => $oid ] + $p ) ); }
$GLOBALS['orders'] = []; mk_order( 1 ); mk_order( 2, [ '_mbp_clinic_id' => 2 ] ); mk_order( 3, [ '_mbp_hd_status' => 'sent' ] );
t( 'utan ifylld hälsodeklaration: stopp', code_of( sample( 3, [ 'kitId' => 'K-0001', 'idChecked' => true ] ) ), 'mbp_clinic_no_hd' );
t( 'utan legitimationskontroll: stopp', code_of( sample( 1, [ 'kitId' => 'K-0001' ] ) ), 'mbp_clinic_no_idcheck' );
t( 'legitimation "false" som text räknas som nej', code_of( sample( 1, [ 'kitId' => 'K-0001', 'idChecked' => 'false' ] ) ), 'mbp_clinic_no_idcheck' );
t( 'ogiltigt kit-ID', code_of( sample( 1, [ 'kitId' => "x y", 'idChecked' => true ] ) ), 'mbp_clinic_bad_kit' );
t( 'kit som kliniken inte har', code_of( sample( 1, [ 'kitId' => 'K-ANNAN', 'idChecked' => true ] ) ), 'mbp_clinic_bad_kit' );
t( 'kit som inte finns', code_of( sample( 1, [ 'kitId' => 'K-9999', 'idChecked' => true ] ) ), 'mbp_clinic_bad_kit' );
t( 'redan använt kit', code_of( sample( 1, [ 'kitId' => 'K-ANVAND', 'idChecked' => true ] ) ), 'mbp_clinic_kit_used' );
t( 'annan kliniks order går inte att registrera', code_of( sample( 2, [ 'kitId' => 'K-0001', 'idChecked' => true ] ) ), 'mbp_clinic_not_found' );
$GLOBALS['dupes'] = [ 55 ]; t( 'kit som redan sitter på en order', code_of( sample( 1, [ 'kitId' => 'K-0001', 'idChecked' => true ] ) ), 'mbp_clinic_kit_used' ); $GLOBALS['dupes'] = [];
$db->race = true; t( 'två samtidiga: förloraren stoppas', code_of( sample( 1, [ 'kitId' => 'K-0001', 'idChecked' => true ] ) ), 'mbp_clinic_kit_used' ); $db->race = false;
t( '...och inget skrevs på ordern', $GLOBALS['orders'][1]->get_meta( '_mbp_kit_id' ), '' );
t( 'inget av misslyckandena skickade notis', [ count( $GLOBALS['events'] ), count( $GLOBALS['mails'] ) ], [ 0, 0 ] );

$r = sample( 1, [ 'kitId' => 'K-0001', 'idChecked' => true ] );
$o = $GLOBALS['orders'][1];
t( 'lyckad registrering', code_of( $r ), 'ok' );
t( 'ordern får kit, provtagningstid och status som vid patientens rapport', [ $o->get_meta( '_mbp_kit_id' ), $o->get_meta( '_mbp_sampling_date' ), $o->get_meta( '_mbp_sampling_time' ), $o->get_meta( '_mbp_sampling_status' ) ], [ 'K-0001', '2026-12-21', '10:00', 'submitted' ] );
t( 'kliniken markerad som registrerare', [ $o->get_meta( '_mbp_clinic_sampled_by' ), $o->get_meta( '_mbp_clinic_kit_id' ) ], [ 10, 'K-0001' ] );
t( 'kitet är förbrukat', $db->kits['K-0001']['status'], 'used' );
t( 'klockan får en händelse och personalen ett mejl', [ $GLOBALS['events'], count( $GLOBALS['mails'] ) ], [ [ [ 1, 'sampling_submitted' ] ], 1 ] );
t( 'revisionslogg', end( $db->audit )['action'], 'SAMPLED' );
t( 'svaret visar att det går att ångra', $r['canUndo'], true );
t( 'andra försöket på samma order stoppas', code_of( sample( 1, [ 'kitId' => 'K-0002', 'idChecked' => true ] ) ), 'mbp_clinic_already' );

/* ---------- Ångra ---------- */
$u = mbp_clinic_route_undo( new WP_REST_Request( [ 'id' => 1 ] ) );
t( 'ångra lyckas', code_of( $u ), 'ok' );
t( 'kit frigjort och provtagning struken', [ $db->kits['K-0001']['status'], $o->get_meta( '_mbp_kit_id' ), $o->get_meta( '_mbp_sampling_status' ), $o->get_meta( '_mbp_clinic_sampled_at' ) ], [ 'assigned', '', '', '' ] );
t( 'ångra loggas', end( $db->audit )['action'], 'UNDO' );
t( 'går att registrera igen med samma kit', code_of( sample( 1, [ 'kitId' => 'K-0001', 'idChecked' => true ] ) ), 'ok' );
$GLOBALS['now'] += 13 * HOUR_IN_SECONDS;
t( 'efter 12 timmar går det inte längre att ångra', code_of( mbp_clinic_route_undo( new WP_REST_Request( [ 'id' => 1 ] ) ) ), 'mbp_clinic_undo_late' );
$GLOBALS['now'] -= 13 * HOUR_IN_SECONDS;

/* ---------- Kit sparas i förväg (reserveras), registreras senare ---------- */
function prekit( int $oid, string $kit ) { return mbp_clinic_route_prekit( new WP_REST_Request( [ 'id' => $oid, 'kitId' => $kit ] ) ); }
$GLOBALS['orders'] = []; mk_order( 1 ); mk_order( 2, [ '_mbp_clinic_id' => 2 ] ); mk_order( 3, [ '_mbp_hd_status' => 'sent' ] ); mk_order( 4 );
$db->kits['K-0001']['status'] = 'assigned';
$ev0 = count( $GLOBALS['events'] ); $ml0 = count( $GLOBALS['mails'] );
$pr = prekit( 3, 'K-0001' );
t( 'förval sparas på ordern, även innan hälsodeklarationen är ifylld', [ code_of( $pr ), $GLOBALS['orders'][3]->get_meta( '_mbp_clinic_prekit' ), $pr['prekit'] ], [ 'ok', 'K-0001', 'K-0001' ] );
t( 'förval förbrukar inte kitet och registrerar ingen provtagning', [ $db->kits['K-0001']['status'], $GLOBALS['orders'][3]->get_meta( '_mbp_clinic_sampled_at' ), $GLOBALS['orders'][3]->get_meta( '_mbp_kit_id' ) ], [ 'assigned', '', '' ] );
t( 'förval loggas', end( $db->audit )['action'], 'KIT_RESERVED' );
t( 'inget mejl eller klockhändelse av förval', [ count( $GLOBALS['events'] ) - $ev0, count( $GLOBALS['mails'] ) - $ml0 ], [ 0, 0 ] );
$GLOBALS['prekit_ids'] = [ 3 ];
t( 'kit sparat för en annan patient kan inte sparas igen', code_of( prekit( 4, 'K-0001' ) ), 'mbp_clinic_kit_reserved' );
t( '...och kan inte registreras på en annan patient', code_of( sample( 4, [ 'kitId' => 'K-0001', 'idChecked' => true ] ) ), 'mbp_clinic_kit_reserved' );
$GLOBALS['prekit_ids'] = [];
t( 'kit som kliniken inte har kan inte förväljas', code_of( prekit( 3, 'K-ANNAN' ) ), 'mbp_clinic_bad_kit' );
t( 'ogiltigt kit-ID kan inte förväljas', code_of( prekit( 3, 'x y' ) ), 'mbp_clinic_bad_kit' );
t( 'använt kit kan inte förväljas', code_of( prekit( 3, 'K-ANVAND' ) ), 'mbp_clinic_kit_used' );
t( 'annan kliniks order: 404', code_of( prekit( 2, 'K-0001' ) ), 'mbp_clinic_not_found' );
$ch = prekit( 3, 'K-0002' );
t( 'byte av förval', [ code_of( $ch ), $GLOBALS['orders'][3]->get_meta( '_mbp_clinic_prekit' ) ], [ 'ok', 'K-0002' ] );
$cl = prekit( 3, '' );
t( 'tomt kit tar bort förvalet', [ code_of( $cl ), $GLOBALS['orders'][3]->get_meta( '_mbp_clinic_prekit' ), $cl['prekit'], end( $db->audit )['action'] ], [ 'ok', '', null, 'KIT_UNRESERVED' ] );
// registrera efter förval: förvalet förbrukas
prekit( 4, 'K-0002' );
$GLOBALS['prekit_ids'] = [ 4 ];   // ordern själv hoppas över (exclude), så det är ingen konflikt
$rs = sample( 4, [ 'kitId' => 'K-0002', 'idChecked' => true ] );
t( 'registrering av förvalt kit lyckas och förvalet försvinner', [ code_of( $rs ), $GLOBALS['orders'][4]->get_meta( '_mbp_clinic_prekit' ), array_key_exists( 'prekit', (array) $rs ) ? $rs['prekit'] : 'saknas', $db->kits['K-0002']['status'] ], [ 'ok', '', null, 'used' ] );
$GLOBALS['prekit_ids'] = [];
t( 'efter registrering går det inte att spara förval', code_of( prekit( 4, 'K-0001' ) ), 'mbp_clinic_already' );
$GLOBALS['now'] += 13 * HOUR_IN_SECONDS; $GLOBALS['now'] -= 13 * HOUR_IN_SECONDS;
// kitlistan visar reserverade kit
$GLOBALS['orders'][3]->m['_mbp_clinic_prekit'] = 'K-0001'; $GLOBALS['prekit_orders'] = [ $GLOBALS['orders'][3] ];
$kl = mbp_clinic_route_kits( new WP_REST_Request() );
$k1 = array_values( array_filter( $kl['kits'], fn( $k ) => $k['kitId'] === 'K-0001' ) )[0] ?? [];
t( 'kitlistan: reserverat kit visar order och patient', [ $k1['reservedOrderId'] ?? null, $k1['reservedFor'] ?? null ], [ 3, 'Kari Eksempel' ] );
$GLOBALS['prekit_orders'] = []; unset( $GLOBALS['orders'][3]->m['_mbp_clinic_prekit'] );
// återställ det som blocket ovan förbrukade, så att senare tester ser samma utgångsläge som förut
$db->kits['K-0002']['status'] = 'assigned'; $db->kits['K-0002']['order_id'] = null; $db->kits['K-0002']['used_by'] = null; $db->kits['K-0002']['used_at'] = null;
$GLOBALS['orders'] = []; mk_order( 1 ); mk_order( 2, [ '_mbp_clinic_id' => 2 ] ); mk_order( 3, [ '_mbp_hd_status' => 'sent' ] );

/* ---------- Skicka hälsodeklarationen från kliniken ---------- */
$GLOBALS['orders'] = []; mk_order( 3, [ '_mbp_hd_status' => 'none', '_mbp_hd_enc' => '' ] ); $GLOBALS['mails'] = []; $GLOBALS['sms'] = [];
$h = mbp_clinic_route_hd_send( new WP_REST_Request( [ 'id' => 3 ] ) );
t( 'HD skickas som SMS och mejl', [ code_of( $h ), $h['sms'], $h['mail'] ], [ 'ok', true, true ] );
t( 'ordern markeras som skickad', [ $GLOBALS['orders'][3]->get_meta( '_mbp_hd_status' ), $GLOBALS['orders'][3]->get_meta( '_mbp_hd_token_hash' ) !== '' ], [ 'sent', true ] );
t( 'norskt SMS på norsk marknad', str_contains( $GLOBALS['sms'][0]['message'], 'helseerklæringen' ) && str_contains( $GLOBALS['sms'][0]['message'], 'https://niptonline.se/halsodeklaration/?token=' ), true );
t( 'SMS skickas från Nipt Online-avsändaren', $GLOBALS['sms'][0]['from'], 'NiptOnline' );
for ( $i = 0; $i < 3; $i++ ) mbp_clinic_route_hd_send( new WP_REST_Request( [ 'id' => 3 ] ) );
t( 'spärr efter fyra utskick per timme', code_of( mbp_clinic_route_hd_send( new WP_REST_Request( [ 'id' => 3 ] ) ) ), 'mbp_clinic_rate' );
mk_order( 4, [ '_mbp_hd_status' => 'submitted' ] );
t( 'redan ifylld deklaration skickas inte om', code_of( mbp_clinic_route_hd_send( new WP_REST_Request( [ 'id' => 4 ] ) ) ), 'mbp_clinic_hd_done' );

/* ---------- Rutter: allt klinikens kräver klinikinloggning, personalens kräver personalens ---------- */
$GLOBALS['routes'] = []; mbp_portal_register_clinic_routes();
$perm = []; foreach ( $GLOBALS['routes'] as $r ) $perm[ $r[1] ] = $r[2]['permission_callback'];
$open = array_keys( array_filter( $perm, fn( $p ) => $p === '__return_true' ) );
sort( $open ); t( 'bara inloggningsstegen är öppna', $open, [ '/clinic/login', '/clinic/logout', '/clinic/verify' ] );
// Undantag: de två rutterna där ägaren går in från personalportalen (kräver ägarbehörighet, testas separat längre ned).
$STAFF_ENTRY = [ '/clinic/staff-clinics', '/clinic/staff-login' ];
$clinic_routes_staff_perm = array_filter( $perm, fn( $p, $route ) => str_starts_with( $route, '/clinic/' ) && ! in_array( $route, $STAFF_ENTRY, true ) && str_starts_with( $p, 'mbp_portal_' ), ARRAY_FILTER_USE_BOTH );
t( 'klinikens rutter använder aldrig personalens behörighet (utom ägarens ingång)', $clinic_routes_staff_perm, [] );
$staff_with_clinic_perm = array_filter( $perm, fn( $p, $route ) => ! str_starts_with( $route, '/clinic/' ) && str_starts_with( $p, 'mbp_clinic_' ), ARRAY_FILTER_USE_BOTH );
t( 'personalens rutter använder aldrig klinikens behörighet', $staff_with_clinic_perm, [] );
foreach ( [ '/clinics/(?P<id>\d+)', '/clinics/(?P<id>\d+)/active', '/clinics/(?P<id>\d+)/delete', '/clinic-users/(?P<id>\d+)/delete', '/clinic-users/(?P<id>\d+)/mobile' ] as $rt ) t( "ägare krävs: $rt", $perm[ $rt ] ?? null, 'mbp_portal_agare_required' );
t( 'hantering av klinikanvändare kräver ägare', [ $perm['/clinics/(?P<id>\d+)/users'], $perm['/clinic-users/(?P<id>\d+)/reset-password'] ], [ 'mbp_portal_agare_required', 'mbp_portal_agare_required' ] );


/* ---------- Inloggning ---------- */
$db->users[20] = [ 'id' => 20, 'clinic_id' => 1, 'username' => 'sara', 'name' => 'Sara', 'mobile' => '+4700000003', 'password_hash' => password_hash( 'ratt-losenord-1', PASSWORD_DEFAULT ), 'must_change' => 0, 'status' => 'active',
    'totp_secret' => null, 'totp_pending' => null, 'totp_enrolled_at' => null, 'failed_attempts' => 0, 'locked_until' => null ];
$db->users[21] = [ 'id' => 21, 'clinic_id' => 1, 'username' => 'stangd', 'name' => 'Stängd', 'mobile' => '+4700000004', 'password_hash' => password_hash( 'ratt-losenord-1', PASSWORD_DEFAULT ), 'must_change' => 0, 'status' => 'inactive',
    'totp_secret' => null, 'totp_pending' => null, 'totp_enrolled_at' => null, 'failed_attempts' => 0, 'locked_until' => null ];
function login( array $p ) { return mbp_clinic_route_login( new WP_REST_Request( $p ) ); }
$GLOBALS['transients'] = []; $GLOBALS['sms'] = []; $GLOBALS['smslog'] = [];

$a = login( [ 'username' => 'finns-inte', 'password' => 'x', 'method' => 'sms' ] ); $b = login( [ 'username' => 'sara', 'password' => 'fel', 'method' => 'sms' ] );
t( 'okänd användare och fel lösenord ger samma svar', [ code_of( $a ), $a->message ], [ code_of( $b ), $b->message ] );
t( 'saknade fält', code_of( login( [ 'username' => 'sara', 'password' => 'x', 'method' => 'brev' ] ) ), 'mbp_clinic_bad_request' );
t( 'avstängd användare får samma svar som fel lösenord', login( [ 'username' => 'stangd', 'password' => 'ratt-losenord-1', 'method' => 'sms' ] )->message, $b->message );
t( 'authenticator utan aktivering avvisas', code_of( login( [ 'username' => 'sara', 'password' => 'ratt-losenord-1', 'method' => 'app' ] ) ), 'mbp_clinic_no_totp' );
t( 'inget SMS skickades hittills', count( $GLOBALS['sms'] ), 0 );

$l = login( [ 'username' => 'sara', 'password' => 'ratt-losenord-1', 'method' => 'sms' ] );
t( 'SMS-inloggning ger steg-token och maskat nummer', [ code_of( $l ), strlen( $l['stepToken'] ), $l['mobileMasked'] ], [ 'ok', 32, '+47••••••03' ] );
t( 'koden gick som SMS till rätt nummer', [ count( $GLOBALS['sms'] ), $GLOBALS['sms'][0]['to'], $GLOBALS['sms'][0]['from'] ], [ 1, '+4700000003', 'NiptOnline' ] );
preg_match( '/\b(\d{6})\b/', $GLOBALS['sms'][0]['message'], $m ); $code = $m[1];
t( 'koden loggas inte i SMS-loggen', $GLOBALS['smslog'], [] );
$wrong = $code === '000000' ? '111111' : '000000';
t( 'fel kod avvisas', code_of( mbp_clinic_route_verify( new WP_REST_Request( [ 'stepToken' => $l['stepToken'], 'code' => $wrong ] ) ) ), 'mbp_clinic_bad_code' );
$v = mbp_clinic_route_verify( new WP_REST_Request( [ 'stepToken' => $l['stepToken'], 'code' => $code ] ) );
t( 'rätt kod loggar in', [ code_of( $v ), $v['username'], $v['clinic']['name'] ], [ 'ok', 'sara', 'Kliniken i Strömstad' ] );
t( 'sessionen skapades och steget förbrukades', [ count( array_filter( array_keys( $GLOBALS['transients'] ), fn( $k ) => str_starts_with( $k, 'mbp_csess_' ) ) ) >= 1, isset( $GLOBALS['transients'][ 'mbp_clinic_step_' . $l['stepToken'] ] ) ], [ true, false ] );
t( 'samma kod fungerar inte två gånger', code_of( mbp_clinic_route_verify( new WP_REST_Request( [ 'stepToken' => $l['stepToken'], 'code' => $code ] ) ) ), 'mbp_clinic_step' );

$l2 = login( [ 'username' => 'sara', 'password' => 'ratt-losenord-1', 'method' => 'sms' ] );
for ( $i = 0; $i < 5; $i++ ) mbp_clinic_route_verify( new WP_REST_Request( [ 'stepToken' => $l2['stepToken'], 'code' => '999999' ] ) );
preg_match( '/\b(\d{6})\b/', end( $GLOBALS['sms'] )['message'], $m2 );
t( 'efter fem felaktiga koder dör steget, även med rätt kod', code_of( mbp_clinic_route_verify( new WP_REST_Request( [ 'stepToken' => $l2['stepToken'], 'code' => $m2[1] ] ) ) ), 'mbp_clinic_step' );

$GLOBALS['transients'] = []; $db->users[20]['failed_attempts'] = 0;
foreach ( range( 1, 4 ) as $i ) { $db->users[20]['failed_attempts'] = $i - 1; login( [ 'username' => 'sara', 'password' => 'fel', 'method' => 'sms' ] ); }
$db->users[20]['failed_attempts'] = 4; login( [ 'username' => 'sara', 'password' => 'fel', 'method' => 'sms' ] );
t( 'femte felet låser kontot', (bool) $db->users[20]['locked_until'], true );
t( 'låst konto släpps inte in ens med rätt lösenord', code_of( login( [ 'username' => 'sara', 'password' => 'ratt-losenord-1', 'method' => 'sms' ] ) ), 'mbp_clinic_locked' );
$db->users[20]['locked_until'] = null; $db->users[20]['failed_attempts'] = 0;
$GLOBALS['transients']['mbp_clinic_smscount_20'] = 5;
t( 'SMS-spärr: högst fem koder i timmen', code_of( login( [ 'username' => 'sara', 'password' => 'ratt-losenord-1', 'method' => 'sms' ] ) ), 'mbp_clinic_sms_rate' );

/* authenticator */
$secret = mbp_totp_generate_secret(); $db->users[20]['totp_secret'] = $secret; $db->users[20]['totp_enrolled_at'] = '2026-12-01 00:00:00';
$GLOBALS['transients'] = [];
$la = login( [ 'username' => 'sara', 'password' => 'ratt-losenord-1', 'method' => 'app' ] );
t( 'authenticator: ingen SMS-kod och inget nummer', [ code_of( $la ), $la['mobileMasked'] ], [ 'ok', null ] );
function totp_now( string $secret ): string { $key = mbp_totp_base32_decode( $secret ); $t = (int) floor( time() / 30 ); $h = hash_hmac( 'sha1', pack( 'N*', 0 ) . pack( 'N*', $t ), $key, true ); $o = ord( $h[19] ) & 0xf; return str_pad( (string) ( ( unpack( 'N', substr( $h, $o, 4 ) )[1] & 0x7fffffff ) % 1000000 ), 6, '0', STR_PAD_LEFT ); }
t( 'authenticator: rätt kod loggar in', code_of( mbp_clinic_route_verify( new WP_REST_Request( [ 'stepToken' => $la['stepToken'], 'code' => totp_now( $secret ) ] ) ) ), 'ok' );

/* byte av lösenord */
login_as( 12 ); $db->users[12]['password_hash'] = password_hash( 'tillfalligt-pw-1', PASSWORD_DEFAULT );
t( 'byte kräver rätt nuvarande lösenord', code_of( mbp_clinic_route_change_password( new WP_REST_Request( [ 'current' => 'fel', 'new' => 'ett-langt-nytt-pw' ] ) ) ), 'mbp_clinic_bad_password' );
t( 'för kort nytt lösenord', code_of( mbp_clinic_route_change_password( new WP_REST_Request( [ 'current' => 'tillfalligt-pw-1', 'new' => 'kort' ] ) ) ), 'mbp_clinic_weak' );
t( 'nytt lösenord på 7 tecken avvisas', code_of( mbp_clinic_route_change_password( new WP_REST_Request( [ 'current' => 'tillfalligt-pw-1', 'new' => 'abcdefg' ] ) ) ), 'mbp_clinic_weak' );
t( 'samma lösenord igen avvisas', code_of( mbp_clinic_route_change_password( new WP_REST_Request( [ 'current' => 'tillfalligt-pw-1', 'new' => 'tillfalligt-pw-1' ] ) ) ), 'mbp_clinic_weak' );

/* ---------- Personalens rutter ---------- */
$_COOKIE['mbp_session'] = str_repeat( 'b', 64 ); $GLOBALS['transients'][ 'mbp_sess_' . hash( 'sha256', $_COOKIE['mbp_session'] ) ] = [ 'user_id' => 1 ];
unset( $_COOKIE[ MBP_CLINIC_SESSION_COOKIE ] );
t( 'personalens inloggning ger ingen klinikinloggning', mbp_clinic_current_user(), null );
t( 'och klinikens inloggning ger ingen personalbehörighet', [ mbp_portal_get_current_user()['name'], ( login_as( 10 ) ?? true ) && mbp_portal_auth_required( new WP_REST_Request() ) ], [ 'Personal', true ] );
function staff( string $fn, array $p ) { return $fn( new WP_REST_Request( $p ) ); }
$GLOBALS['dupes'] = [];
$r = staff( 'mbp_clinic_staff_kits_add', [ 'id' => 1, 'ids' => "N-0001\nN-0002, K-0002\nbad!id\nK-ANNAN\nK-ANVAND\nN-0001" ] );
t( 'nya kit tilldelas (dubbletter i indata slås ihop)', $r['added'], [ 'N-0001', 'N-0002' ] );
t( 'avvisade kit förklaras', array_column( $r['rejected'], 'reason', 'id' ), [ 'K-0002' => 'redan tilldelat kliniken', 'bad!id' => 'ogiltigt ID', 'K-ANNAN' => 'redan tilldelat en annan klinik', 'K-ANVAND' => 'redan använt' ] );
t( 'tilldelade kit är lediga hos rätt klinik', [ $db->kits['N-0001']['status'], $db->kits['N-0001']['clinic_id'] ], [ 'assigned', 1 ] );
$GLOBALS['dupes'] = [ 77 ]; $r = staff( 'mbp_clinic_staff_kits_add', [ 'id' => 1, 'ids' => 'N-0003' ] );
t( 'kit som sitter på en order tilldelas inte', [ $r['added'], $r['rejected'][0]['reason'] ], [ [], 'finns redan på en order' ] ); $GLOBALS['dupes'] = [];
t( 'tom lista', code_of( staff( 'mbp_clinic_staff_kits_add', [ 'id' => 1, 'ids' => '  ' ] ) ), 'mbp_clinic_bad_request' );
t( 'okänd klinik', code_of( staff( 'mbp_clinic_staff_kits_add', [ 'id' => 9, 'ids' => 'X-1' ] ) ), 'mbp_clinic_not_found' );
t( 'ta tillbaka ett oanvänt kit', [ code_of( staff( 'mbp_clinic_staff_kit_recall', [ 'id' => 1, 'kitId' => 'N-0002' ] ) ), $db->kits['N-0002']['status'] ], [ 'ok', 'recalled' ] );
t( 'använt kit går inte att ta tillbaka', code_of( staff( 'mbp_clinic_staff_kit_recall', [ 'id' => 1, 'kitId' => 'K-ANVAND' ] ) ), 'mbp_clinic_kit_used' );
t( 'annan kliniks kit går inte att ta tillbaka', code_of( staff( 'mbp_clinic_staff_kit_recall', [ 'id' => 1, 'kitId' => 'K-ANNAN' ] ) ), 'mbp_clinic_not_found' );
$r = staff( 'mbp_clinic_staff_kits_add', [ 'id' => 2, 'ids' => 'N-0002' ] );
t( 'återtaget kit kan tilldelas om (även till annan klinik)', [ $r['added'], $db->kits['N-0002']['clinic_id'], $db->kits['N-0002']['status'] ], [ [ 'N-0002' ], 2, 'assigned' ] );

$r = staff( 'mbp_clinic_staff_create', [ 'name' => '  Klinik   Oslo ', 'country' => 'no', 'type' => 'partner' ] );
t( 'ny klinik skapas (namn städas, land versaliseras)', [ code_of( $r ), $r['name'], $r['country'], $db->clinics[ $r['id'] ]['type'], (int) $db->clinics[ $r['id'] ]['active'] ], [ 'ok', 'Klinik Oslo', 'NO', 'partner', 1 ] );
t( 'ny klinik syns i listan med egna tomma kit och användare', array_values( array_filter( staff( 'mbp_clinic_staff_list', [] )['clinics'], fn( $c ) => $c['name'] === 'Klinik Oslo' ) )[0]['users'], [] );
t( 'klinikskapande loggas', end( $db->audit )['action'], 'CLINIC_CREATED' );
t( 'klinikens namn måste vara unikt', code_of( staff( 'mbp_clinic_staff_create', [ 'name' => 'kliniken i strömstad' ] ) ), 'mbp_clinic_taken' );
t( 'tomt namn', code_of( staff( 'mbp_clinic_staff_create', [ 'name' => '   ' ] ) ), 'mbp_clinic_bad_request' );
t( 'ogiltigt land', code_of( staff( 'mbp_clinic_staff_create', [ 'name' => 'X', 'country' => 'FI' ] ) ), 'mbp_clinic_bad_request' );
t( 'ogiltig typ', code_of( staff( 'mbp_clinic_staff_create', [ 'name' => 'X', 'type' => 'annat' ] ) ), 'mbp_clinic_bad_request' );
t( 'att skapa klinik kräver ägare', array_values( array_map( fn( $r ) => $r[2]['permission_callback'], array_filter( $GLOBALS['routes'], fn( $r ) => $r[1] === '/clinics' && $r[2]['methods'] === 'POST' ) ) )[0] ?? null, 'mbp_portal_agare_required' );
/* ---------- Uppgifter, avaktivera, radera ---------- */
$GLOBALS['dupes'] = [];
$r = staff( 'mbp_clinic_staff_update', [ 'id' => 3, 'name' => 'Klinik Oslo Sentrum', 'country' => 'NO', 'type' => 'partner', 'address' => ' Storgata 1,  0155 Oslo ', 'phone' => '+47 22 00 00 00', 'email' => 'post@oslo.example', 'notes' => 'Kontakt: Kari' ] );
t( 'klinikens uppgifter sparas', [ code_of( $r ), $db->clinics[3]['name'], $db->clinics[3]['address'], $db->clinics[3]['phone'], $db->clinics[3]['email'] ], [ 'ok', 'Klinik Oslo Sentrum', 'Storgata 1, 0155 Oslo', '+47 22 00 00 00', 'post@oslo.example' ] );
t( 'uppdatering loggas', end( $db->audit )['action'], 'CLINIC_UPDATED' );
t( 'ogiltig e-post', code_of( staff( 'mbp_clinic_staff_update', [ 'id' => 3, 'name' => 'Klinik Oslo Sentrum', 'email' => 'inte-en-epost' ] ) ), 'mbp_clinic_bad_request' );
t( 'ogiltigt telefonnummer', code_of( staff( 'mbp_clinic_staff_update', [ 'id' => 3, 'name' => 'Klinik Oslo Sentrum', 'phone' => 'ring mig' ] ) ), 'mbp_clinic_bad_request' );
t( 'namnet får inte krocka med en annan klinik', code_of( staff( 'mbp_clinic_staff_update', [ 'id' => 3, 'name' => 'ANNAN klinik' ] ) ), 'mbp_clinic_taken' );
t( 'klinikens eget namn går bra att behålla', code_of( staff( 'mbp_clinic_staff_update', [ 'id' => 3, 'name' => 'klinik oslo sentrum', 'country' => 'NO', 'type' => 'partner', 'phone' => '+47 22 00 00 00', 'email' => 'post@oslo.example' ] ) ), 'ok' );
t( 'okänd klinik vid uppdatering', code_of( staff( 'mbp_clinic_staff_update', [ 'id' => 99, 'name' => 'X' ] ) ), 'mbp_clinic_not_found' );
$lst = array_values( array_filter( staff( 'mbp_clinic_staff_list', [] )['clinics'], fn( $c ) => $c['id'] === 3 ) )[0];
t( 'listan har adress, telefon, e-post och raderbar-flagga', [ $lst['address'], $lst['phone'], $lst['email'], $lst['deletable'], $lst['type'] ], [ '', '+47 22 00 00 00', 'post@oslo.example', true, 'partner' ] );
$r = staff( 'mbp_clinic_staff_active', [ 'id' => 3, 'active' => false ] );
t( 'avaktivera klinik', [ code_of( $r ), (int) $db->clinics[3]['active'], end( $db->audit )['action'] ], [ 'ok', 0, 'CLINIC_DISABLED' ] );
t( 'kit kan inte tilldelas en avaktiverad klinik', code_of( staff( 'mbp_clinic_staff_kits_add', [ 'id' => 3, 'ids' => 'N-9001' ] ) ), 'mbp_clinic_inactive' );
t( 'order kan inte kopplas till avaktiverad klinik', code_of( ( function () { $GLOBALS['orders'] = []; mk_order( 31, [ '_mbp_clinic_id' => '' ] ); return staff( 'mbp_clinic_staff_order_clinic', [ 'id' => 31, 'clinicId' => 3 ] ); } )() ), 'mbp_clinic_not_found' );
$r = staff( 'mbp_clinic_staff_active', [ 'id' => 3, 'active' => true ] );
t( 'aktivera klinik igen', [ code_of( $r ), (int) $db->clinics[3]['active'], end( $db->audit )['action'] ], [ 'ok', 1, 'CLINIC_ENABLED' ] );
t( 'klinik med kit kan inte raderas', code_of( staff( 'mbp_clinic_staff_delete', [ 'id' => 1 ] ) ), 'mbp_clinic_in_use' );
$GLOBALS['dupes'] = [ 55 ];
t( 'klinik med order kan inte raderas', code_of( staff( 'mbp_clinic_staff_delete', [ 'id' => 3 ] ) ), 'mbp_clinic_in_use' );
$GLOBALS['dupes'] = [];
$mk = staff( 'mbp_clinic_staff_create', [ 'name' => 'Testklinik att radera' ] );
$tu = staff( 'mbp_clinic_staff_user_create', [ 'id' => $mk['id'], 'username' => 'rader.mig', 'title' => 'Sjuksköterska', 'name' => 'Radera', 'mobile' => '070 000 00 07' ] );
t( 'ny klinik med oanvänd användare är raderbar', array_values( array_filter( staff( 'mbp_clinic_staff_list', [] )['clinics'], fn( $c ) => $c['id'] === $mk['id'] ) )[0]['deletable'], true );
$db->users[ $tu['id'] ]['last_login_at'] = '2026-12-21 09:00:00';
t( 'klinik med en användare som loggat in kan inte raderas', code_of( staff( 'mbp_clinic_staff_delete', [ 'id' => $mk['id'] ] ) ), 'mbp_clinic_in_use' );
$db->users[ $tu['id'] ]['last_login_at'] = null;
$r = staff( 'mbp_clinic_staff_delete', [ 'id' => $mk['id'] ] );
t( 'oanvänd klinik raderas med sina användare och loggas', [ code_of( $r ), isset( $db->clinics[ $mk['id'] ] ), isset( $db->users[ $tu['id'] ] ), end( $db->audit )['action'] ], [ 'ok', false, false, 'CLINIC_DELETED' ] );
$tu2 = staff( 'mbp_clinic_staff_user_create', [ 'id' => 1, 'username' => 'rader.mig2', 'title' => 'Sjuksköterska', 'name' => 'Radera2', 'mobile' => '070 000 00 08' ] );
t( 'användare som aldrig loggat in kan raderas', [ code_of( staff( 'mbp_clinic_staff_user_delete', [ 'id' => $tu2['id'] ] ) ), isset( $db->users[ $tu2['id'] ] ), end( $db->audit )['action'] ], [ 'ok', false, 'USER_DELETED' ] );
t( 'användare med loggad aktivitet kan inte raderas', code_of( staff( 'mbp_clinic_staff_user_delete', [ 'id' => 10 ] ) ), 'mbp_clinic_in_use' );
$tu3 = staff( 'mbp_clinic_staff_user_create', [ 'id' => 1, 'username' => 'rader.mig3', 'title' => 'Sjuksköterska', 'name' => 'Radera3', 'mobile' => '070 000 00 08' ] );
$db->users[ $tu3['id'] ]['last_login_at'] = '2026-12-21 09:00:00';
t( 'användare som loggat in kan inte raderas', code_of( staff( 'mbp_clinic_staff_user_delete', [ 'id' => $tu3['id'] ] ) ), 'mbp_clinic_in_use' );
unset( $db->users[ $tu3['id'] ] );
t( 'okänd användare vid radering', code_of( staff( 'mbp_clinic_staff_user_delete', [ 'id' => 999 ] ) ), 'mbp_clinic_not_found' );
$new_perm = []; foreach ( $GLOBALS['routes'] ?? [] as $rt ) $new_perm[ $rt[1] ] = $rt[2]['permission_callback'];
$r = staff( 'mbp_clinic_staff_user_create', [ 'id' => 1, 'username' => 'Lisa.K', 'title' => 'Sjuksköterska', 'name' => 'Lisa K', 'mobile' => '070 000 00 05' ] );
t( 'användare skapas med tillfälligt lösenord', [ code_of( $r ), $r['username'], strlen( $r['password'] ) ], [ 'ok', 'lisa.k', 14 ] );
$u = end( $db->users );
t( 'lösenordet lagras bara hashat, kräver byte och mobilen normaliseras', [ password_verify( $r['password'], $u['password_hash'] ), $u['password_hash'] !== $r['password'], (int) $u['must_change'], $u['mobile'], $u['clinic_id'] ], [ true, true, 1, '+46700000005', 1 ] );
t( 'upptaget användarnamn', code_of( staff( 'mbp_clinic_staff_user_create', [ 'id' => 1, 'username' => 'ancis', 'title' => 'Sjuksköterska', 'name' => 'X', 'mobile' => '070 000 00 06' ] ) ), 'mbp_clinic_taken' );
t( 'ogiltigt användarnamn', code_of( staff( 'mbp_clinic_staff_user_create', [ 'id' => 1, 'username' => 'a b', 'name' => 'X' ] ) ), 'mbp_clinic_bad_request' );
t( 'mobilnummer krävs (första inloggningen sker med SMS)', code_of( staff( 'mbp_clinic_staff_user_create', [ 'id' => 1, 'username' => 'pelle', 'name' => 'X' ] ) ), 'mbp_clinic_bad_request' );
t( 'ogiltigt mobilnummer', code_of( staff( 'mbp_clinic_staff_user_create', [ 'id' => 1, 'username' => 'pelle', 'name' => 'X', 'mobile' => 'abc' ] ) ), 'mbp_clinic_bad_request' );
$rown = staff( 'mbp_clinic_staff_user_create', [ 'id' => 1, 'username' => 'eget.pw', 'title' => 'leg. sjuksköterska', 'name' => 'Eget Pw', 'mobile' => '070 000 00 07', 'password' => 'enkelt12' ] );
$uo = end( $db->users );
t( 'eget tillfälligt lösenord: sätts, visas inte tillbaka, kräver byte', [ code_of( $rown ), $rown['password'], password_verify( 'enkelt12', $uo['password_hash'] ), (int) $uo['must_change'] ], [ 'ok', null, true, 1 ] );
t( 'för kort eget lösenord avvisas', code_of( staff( 'mbp_clinic_staff_user_create', [ 'id' => 1, 'username' => 'kort.pw', 'title' => 'S', 'name' => 'X', 'mobile' => '070 000 00 08', 'password' => 'abcdefg' ] ) ), 'mbp_clinic_bad_request' );
t( 'eget lösenord lika med användarnamnet avvisas', code_of( staff( 'mbp_clinic_staff_user_create', [ 'id' => 1, 'username' => 'samma.pw', 'title' => 'S', 'name' => 'X', 'mobile' => '070 000 00 08', 'password' => 'Samma.PW' ] ) ), 'mbp_clinic_bad_request' );
t( 'avvisat eget lösenord skapar ingen användare', array_values( array_filter( array_column( $db->users, 'username' ), fn( $n ) => in_array( $n, [ 'kort.pw', 'samma.pw' ], true ) ) ), [] );
$rr = staff( 'mbp_clinic_staff_user_reset', [ 'id' => 10, 'password' => 'nytt-enkelt' ] );
t( 'återställning med eget lösenord', [ code_of( $rr ), $rr['password'], password_verify( 'nytt-enkelt', $db->users[10]['password_hash'] ), (int) $db->users[10]['must_change'] ], [ 'ok', null, true, 1 ] );
t( 'återställning med för kort eget lösenord ändrar inget', [ code_of( staff( 'mbp_clinic_staff_user_reset', [ 'id' => 10, 'password' => '1234567' ] ) ), password_verify( 'nytt-enkelt', $db->users[10]['password_hash'] ) ], [ 'mbp_clinic_bad_request', true ] );
t( 'eget lösenord skrivs aldrig i revisionsloggen', array_filter( $db->audit, fn( $a ) => str_contains( $a['detail'], 'enkelt' ) ), [] );
$old = $db->users[10]['password_hash']; $r = staff( 'mbp_clinic_staff_user_reset', [ 'id' => 10 ] );
t( 'återställning ger nytt lösenord och kräver byte', [ $db->users[10]['password_hash'] !== $old, (int) $db->users[10]['must_change'], strlen( $r['password'] ) ], [ true, 1, 14 ] );
t( 'stäng av användare', [ code_of( staff( 'mbp_clinic_staff_user_status', [ 'id' => 10, 'status' => 'inactive' ] ) ), $db->users[10]['status'] ], [ 'ok', 'inactive' ] );
$rm = staff( 'mbp_clinic_staff_user_mobile', [ 'id' => 10, 'mobile' => '070 000 00 09' ] );
t( 'byt mobilnummer normaliseras', [ code_of( $rm ), str_starts_with( $db->users[10]['mobile'], '+46' ) ], [ 'ok', true ] );
t( 'ogiltigt nytt mobilnummer', code_of( staff( 'mbp_clinic_staff_user_mobile', [ 'id' => 10, 'mobile' => 'abc' ] ) ), 'mbp_clinic_bad_request' );
t( 'byte av mobil kräver ägare', array_values( array_map( fn( $r ) => $r[2]['permission_callback'], array_filter( $GLOBALS['routes'], fn( $r ) => $r[1] === '/clinic-users/(?P<id>\d+)/mobile' ) ) )[0] ?? null, 'mbp_portal_agare_required' );
t( 'ogiltig status', code_of( staff( 'mbp_clinic_staff_user_status', [ 'id' => 10, 'status' => 'x' ] ) ), 'mbp_clinic_bad_request' );
$db->users[10]['status'] = 'active';
t( 'revisionslogg skriver aldrig lösenord', array_filter( $db->audit, fn( $a ) => str_contains( $a['detail'], $r['password'] ) ), [] );

$GLOBALS['orders'] = []; $o = mk_order( 30, [ '_mbp_clinic_id' => '' ] );
t( 'sätt klinik på en order', [ code_of( staff( 'mbp_clinic_staff_order_clinic', [ 'id' => 30, 'clinicId' => 1 ] ) ), $o->get_meta( '_mbp_clinic_id' ) ], [ 'ok', 1 ] );
t( '...då syns den hos kliniken', mbp_clinic_get_order( 30, 1 ) instanceof WC_Order, true );
t( 'ta bort klinik', [ code_of( staff( 'mbp_clinic_staff_order_clinic', [ 'id' => 30, 'clinicId' => null ] ) ), $o->get_meta( '_mbp_clinic_id' ) ], [ 'ok', '' ] );
t( 'okänd klinik på order', code_of( staff( 'mbp_clinic_staff_order_clinic', [ 'id' => 30, 'clinicId' => 9 ] ) ), 'mbp_clinic_not_found' );
$o->m['_mbp_clinic_id'] = 1; $o->m['_mbp_clinic_sampled_at'] = '2026-12-21 10:00:00';
t( 'klinik går inte att byta efter registrerad provtagning', code_of( staff( 'mbp_clinic_staff_order_clinic', [ 'id' => 30, 'clinicId' => 2 ] ) ), 'mbp_clinic_sampled' );
mk_order( 31, [ '_mbp_brand' => 'provitalia' ] );
t( 'bara niptonline-ordrar kan få klinik', code_of( staff( 'mbp_clinic_staff_order_clinic', [ 'id' => 31, 'clinicId' => 1 ] ) ), 'mbp_clinic_not_found' );

// Bokad tid hos kliniken (personalen anger, sjuksköterskan ser)
$today = gmdate( 'Y-m-d', $GLOBALS['now'] ); $in10 = gmdate( 'Y-m-d', $GLOBALS['now'] + 10 * DAY_IN_SECONDS ); $yday = gmdate( 'Y-m-d', $GLOBALS['now'] - DAY_IN_SECONDS );
t( 'tid tolkas till datum + klockslag', mbp_clinic_parse_booking( $in10, '10:30', $GLOBALS['now'] ), $in10 . ' 10:30' );
t( 'dagens datum går', mbp_clinic_parse_booking( $today, '08:00', $GLOBALS['now'] ), $today . ' 08:00' );
foreach ( [ [ $yday, '10:00', 'datum som varit' ], [ gmdate( 'Y-m-d', $GLOBALS['now'] + 400 * DAY_IN_SECONDS ), '10:00', 'för långt fram' ], [ '2026-02-30', '10:00', 'omöjligt datum' ], [ 'imorgon', '10:00', 'text som datum' ], [ $in10, '25:00', 'klockslag utanför dygnet' ], [ $in10, '5:30', 'klockslag utan nolla' ], [ $in10, '03:00', 'klockslag mitt i natten' ], [ $in10, '22:00', 'klockslag sent på kvällen' ] ] as [ $d, $tm, $why ] ) {
    t( 'ogiltig tid avvisas: ' . $why, is_wp_error( mbp_clinic_parse_booking( $d, $tm, $GLOBALS['now'] ) ), true );
}
$GLOBALS['orders'] = []; $ob = mk_order( 40, [ '_mbp_clinic_id' => 1 ] );
t( 'ingen tid från början', [ mbp_clinic_booking_at( $ob ), mbp_clinic_format_order( $ob )['bookedAt'] ], [ null, null ] );
t( 'personalen sätter tid', [ code_of( staff( 'mbp_clinic_staff_order_booking', [ 'id' => 40, 'date' => $in10, 'time' => '10:30' ] ) ), $ob->get_meta( '_mbp_clinic_booked_at' ), $ob->get_meta( '_mbp_clinic_booked_by' ) ], [ 'ok', $in10 . ' 10:30', 'Personal' ] );
t( 'tiden syns hos kliniken (lista och patient)', [ mbp_clinic_format_order( $ob )['bookedAt'], mbp_clinic_format_order( $ob, true )['bookedAt'] ], [ $in10 . ' 10:30', $in10 . ' 10:30' ] );
t( 'ordern får anteckning och klinikloggen en rad', [ str_contains( end( $ob->notes ), 'Bokad tid hos kliniken satt av' ), end( $db->audit )['action'], end( $db->audit )['order_id'], str_starts_with( end( $db->audit )['actor'], 'staff:' ) ], [ true, 'BOOKING_SET', 40, true ] );
$saves = $ob->saves; staff( 'mbp_clinic_staff_order_booking', [ 'id' => 40, 'date' => $in10, 'time' => '10:30' ] );
t( 'samma tid igen ändrar inget', $ob->saves, $saves );
staff( 'mbp_clinic_staff_order_booking', [ 'id' => 40, 'date' => $in10, 'time' => '11:00' ] );
t( 'ändrad tid ersätter den förra och loggar den gamla', [ $ob->get_meta( '_mbp_clinic_booked_at' ), str_contains( end( $ob->notes ), 'var ' . $in10 . ' 10:30' ) ], [ $in10 . ' 11:00', true ] );
t( 'ogiltig tid rör inte ordern', [ code_of( staff( 'mbp_clinic_staff_order_booking', [ 'id' => 40, 'date' => $yday, 'time' => '10:00' ] ) ), $ob->get_meta( '_mbp_clinic_booked_at' ) ], [ 'mbp_clinic_bad_request', $in10 . ' 11:00' ] );
t( 'ta bort tiden', [ code_of( staff( 'mbp_clinic_staff_order_booking', [ 'id' => 40, 'clear' => true ] ) ), mbp_clinic_booking_at( $ob ), $ob->get_meta( '_mbp_clinic_booked_by' ), end( $db->audit )['action'] ], [ 'ok', null, '', 'BOOKING_CLEARED' ] );
t( 'ta bort när ingen tid finns är ofarligt', code_of( staff( 'mbp_clinic_staff_order_booking', [ 'id' => 40, 'clear' => true ] ) ), 'ok' );
$o2 = mk_order( 41, [ '_mbp_clinic_id' => '' ] );
t( 'order utan vald klinik kan inte få tid', code_of( staff( 'mbp_clinic_staff_order_booking', [ 'id' => 41, 'date' => $in10, 'time' => '10:00' ] ) ), 'mbp_clinic_no_clinic' );
$o3 = mk_order( 42, [ '_mbp_clinic_sampled_at' => '2026-12-21 10:00:00' ] );
t( 'provtagning redan gjord: ingen ny tid', code_of( staff( 'mbp_clinic_staff_order_booking', [ 'id' => 42, 'date' => $in10, 'time' => '10:00' ] ) ), 'mbp_clinic_sampled' );
$o4 = mk_order( 43, [], 'refunded' );
t( 'återbetald order: ingen tid', code_of( staff( 'mbp_clinic_staff_order_booking', [ 'id' => 43, 'date' => $in10, 'time' => '10:00' ] ) ), 'mbp_clinic_closed' );
mk_order( 44, [ '_mbp_brand' => 'provitalia' ] );
t( 'bara niptonline-ordrar kan få tid', code_of( staff( 'mbp_clinic_staff_order_booking', [ 'id' => 44, 'date' => $in10, 'time' => '10:00' ] ) ), 'mbp_clinic_not_found' );
t( 'rutten för bokad tid kräver personalinloggning, inte klinikinloggning', array_values( array_map( fn( $r ) => $r[2]['permission_callback'], array_filter( $GLOBALS['routes'], fn( $r ) => $r[1] === '/orders/(?P<id>\d+)/clinic-booking' ) ) )[0] ?? null, 'mbp_portal_auth_required' );
// Kliniken sätter tiden själv
$GLOBALS['orders'] = []; $oc = mk_order( 45, [ '_mbp_clinic_id' => 1 ] ); login_as( 10 );
function cbook( int $oid, array $p ) { return mbp_clinic_route_booking( new WP_REST_Request( [ 'id' => $oid ] + $p ) ); }
t( 'kliniken sätter tid', [ code_of( cbook( 45, [ 'date' => $in10, 'time' => '09:30' ] ) ), $oc->get_meta( '_mbp_clinic_booked_at' ) ], [ 'ok', $in10 . ' 09:30' ] );
t( '...loggas på ordern och i klinikens logg med användaren', [ str_contains( end( $oc->notes ), 'Bokad tid hos kliniken satt av' ), end( $db->audit )['action'], end( $db->audit )['actor'], end( $db->audit )['order_id'] ], [ true, 'BOOKING_SET', 'ancis', 45 ] );
t( '...syns i listan', mbp_clinic_format_order( $oc )['bookedAt'], $in10 . ' 09:30' );
$saves = $oc->saves; cbook( 45, [ 'date' => $in10, 'time' => '09:30' ] );
t( 'samma tid igen ändrar inget', $oc->saves, $saves );
cbook( 45, [ 'date' => $in10, 'time' => '14:00' ] );
t( 'kliniken ändrar tiden', [ $oc->get_meta( '_mbp_clinic_booked_at' ), str_contains( end( $oc->notes ), 'var ' . $in10 . ' 09:30' ) ], [ $in10 . ' 14:00', true ] );
t( 'ogiltig tid avvisas utan att röra ordern', [ code_of( cbook( 45, [ 'date' => $yday, 'time' => '10:00' ] ) ), code_of( cbook( 45, [ 'date' => $in10, 'time' => '23:00' ] ) ), $oc->get_meta( '_mbp_clinic_booked_at' ) ], [ 'mbp_clinic_bad_request', 'mbp_clinic_bad_request', $in10 . ' 14:00' ] );
t( 'kliniken tar bort tiden', [ code_of( cbook( 45, [ 'clear' => true ] ) ), mbp_clinic_booking_at( $oc ), end( $db->audit )['action'] ], [ 'ok', null, 'BOOKING_CLEARED' ] );
t( 'ta bort när ingen tid finns är ofarligt', code_of( cbook( 45, [ 'clear' => true ] ) ), 'ok' );
$oc2 = mk_order( 46, [ '_mbp_clinic_id' => 2 ] );
t( 'kan inte sätta tid på en annan kliniks patient', code_of( cbook( 46, [ 'date' => $in10, 'time' => '10:00' ] ) ), 'mbp_clinic_not_found' );
$oc3 = mk_order( 47, [ '_mbp_clinic_sampled_at' => '2026-12-21 10:00:00' ] );
t( 'provtagning gjord: tiden går inte att ändra', code_of( cbook( 47, [ 'date' => $in10, 'time' => '10:00' ] ) ), 'mbp_clinic_sampled' );
mk_order( 48, [ '_mbp_brand' => 'provitalia' ] );
t( 'bara niptonline-ordrar', code_of( cbook( 48, [ 'date' => $in10, 'time' => '10:00' ] ) ), 'mbp_clinic_not_found' );
t( 'klinikens bokningsrutt kräver klinikinloggning', array_values( array_map( fn( $r ) => $r[2]['permission_callback'], array_filter( $GLOBALS['routes'], fn( $r ) => $r[1] === '/clinic/patients/(?P<id>\d+)/booking' ) ) )[0] ?? null, 'mbp_clinic_auth_required' );
// "Min bokade tid" på patientens egen sida
$GLOBALS['orders'] = []; $pb = mk_order( 60, [ '_mbp_clinic_id' => 1 ] );
$saved_users = $db->users; $saved_clinic = $db->clinics[1];
$db->users = array_filter( $db->users, fn( $u ) => ! in_array( $u['username'], [ 'lisa.k', 'eget.pw' ], true ) );   // användare som tidigare test skapat
$db->clinics[1] += [ 'address' => 'Östra Klevgatan 7, 452 30 Strömstad' ];
t( 'ingen tid: inget kort', mbp_clinic_patient_booking( $pb ), null );
$pb->m['_mbp_clinic_booked_at'] = $in10 . ' 10:30';
$pbk = mbp_clinic_patient_booking( $pb );
t( 'kort med tid, kliniknamn och adress', [ $pbk['at'], $pbk['clinic'], $pbk['address'], $pbk['country'] ], [ $in10 . ' 10:30', 'Kliniken i Strömstad', 'Östra Klevgatan 7, 452 30 Strömstad', 'SE' ] );
t( 'ingen vårdgivare utan titel på någon användare', $pbk['providers'], [] );
$db->users[10]['title'] = 'leg. sjuksköterska'; $db->users[10]['name'] = 'Ann-Cathrine Erlandsson';
t( 'vårdgivare = klinikens användare med titel (inte kontot utan titel, inte andra kliniker)', mbp_clinic_patient_booking( $pb )['providers'], [ [ 'name' => 'Ann-Cathrine Erlandsson', 'title' => 'leg. sjuksköterska' ] ] );
$db->users[11]['title'] = 'Läkare'; $db->users[12]['title'] = 'Sjuksköterska'; $db->users[12]['status'] = 'inactive';
t( 'avstängd användare och annan klinik räknas inte', array_column( mbp_clinic_patient_booking( $pb )['providers'], 'name' ), [ 'Ann-Cathrine Erlandsson' ] );
$pb->m['_mbp_clinic_sampled_at'] = '2026-12-21 10:00:00';
t( 'provtagning gjord: kortet försvinner', mbp_clinic_patient_booking( $pb ), null );
unset( $pb->m['_mbp_clinic_sampled_at'] ); $db->clinics[1]['active'] = 0;
t( 'avstängd klinik: inget kort', mbp_clinic_patient_booking( $pb ), null );
$db->clinics[1]['active'] = 1; $pb->m['_mbp_clinic_id'] = '';
t( 'ingen klinik vald: inget kort', mbp_clinic_patient_booking( $pb ), null );
$db->users = $saved_users; $db->clinics[1] = $saved_clinic;
// Listan: bokade tider först i tidsordning, övriga därefter
$GLOBALS['orders'] = [];
$mk = function ( int $id, ?string $at ) { $m = [ '_mbp_clinic_id' => 1 ]; if ( $at ) $m['_mbp_clinic_booked_at'] = $at; return mk_order( $id, $m ); };
$a = $mk( 50, $in10 . ' 13:00' ); $b = $mk( 51, null ); $c = $mk( 52, $in10 . ' 09:00' ); $d = $mk( 53, null ); $e = $mk( 54, $today . ' 15:00' );
$sorted = mbp_clinic_sort_waiting( array_map( fn( $o ) => mbp_clinic_format_order( $o ), [ $b, $a, $d, $c, $e ] ) );   // ordning som wc_get_orders ger (nyast först)
t( 'klinikens väntelista sorteras: tidigast bokad först, obokade sist (nyast först bland dem)', array_column( $sorted, 'id' ), [ 54, 52, 50, 51, 53 ] );

// Fakturaunderlag per månad
$db->kits['R-1'] = [ 'kit_id' => 'R-1', 'clinic_id' => 1, 'status' => 'used', 'order_id' => 30, 'used_at' => '2026-11-30 23:59:59' ];
$db->kits['R-2'] = [ 'kit_id' => 'R-2', 'clinic_id' => 1, 'status' => 'used', 'order_id' => 30, 'used_at' => '2026-12-01 00:00:00' ];
$db->kits['R-3'] = [ 'kit_id' => 'R-3', 'clinic_id' => 1, 'status' => 'used', 'order_id' => 31, 'used_at' => '2026-12-31 23:59:59' ];
$db->kits['R-4'] = [ 'kit_id' => 'R-4', 'clinic_id' => 1, 'status' => 'assigned', 'order_id' => null, 'used_at' => null ];
$db->kits['R-5'] = [ 'kit_id' => 'R-5', 'clinic_id' => 2, 'status' => 'used', 'order_id' => 30, 'used_at' => '2026-12-15 10:00:00' ];
$db->kits['R-6'] = [ 'kit_id' => 'R-6', 'clinic_id' => 1, 'status' => 'used', 'order_id' => 30, 'used_at' => '2027-01-01 00:00:00' ];
mk_order( 30, [ '_mbp_market' => 'NO' ] ); mk_order( 31, [ '_mbp_market' => 'SE' ] );
$rep = staff( 'mbp_clinic_staff_report', [ 'id' => 1, 'month' => '2026-12' ] );
t( 'rapport: bara klinikens genomförda provtagningar i månaden (gränser inkluderade/exkluderade rätt)', [ $rep['count'], array_column( $rep['rows'], 'kitId' ) ], [ 2, [ 'R-2', 'R-3' ] ] );
t( 'rapport: inga personuppgifter i raderna', array_keys( $rep['rows'][0] ), [ 'orderNumber', 'sampledAt', 'kitId', 'country', 'amount' ] );
t( 'rapport: land per order och ersättning enligt Bilaga A (norsk 500, svensk 300), summor', [ array_column( $rep['rows'], 'country' ), array_column( $rep['rows'], 'amount' ), $rep['total'], $rep['currency'] ], [ [ 'NO', 'SE' ], [ 500.0, 300.0 ], 800.0, 'SEK' ] );
t( 'rapport: summa per land', array_map( fn( $c ) => [ $c['country'], $c['count'], $c['amount'] ], $rep['byCountry'] ), [ [ 'NO', 1, 500.0 ], [ 'SE', 1, 300.0 ] ] );
// Klinikens egen rapport: bara den egna klinikens rader, valideringsfel ger 422 (aldrig 401, då loggas användaren ut)
login_as( 10 ); $own = mbp_clinic_route_report( new WP_REST_Request( [ 'month' => '2026-12' ] ) );
t( 'klinikens rapport: samma underlag som personalens, bara egen klinik', [ array_column( $own['rows'], 'kitId' ), $own['total'], $own['clinic'] ], [ [ 'R-2', 'R-3' ], 800.0, $db->clinics[1]['name'] ] );
t( 'klinikens rapport: ogiltig månad ger 422', mbp_clinic_route_report( new WP_REST_Request( [ 'month' => 'x' ] ) )->data['status'] ?? null, 422 );
t( 'klinikens rapport kräver klinikinloggning', array_values( array_map( fn( $r ) => $r[2]['permission_callback'], array_filter( $GLOBALS['routes'], fn( $r ) => $r[1] === '/clinic/report' ) ) )[0] ?? null, 'mbp_clinic_auth_required' );
login_as( 11 ); $other = mbp_clinic_route_report( new WP_REST_Request( [ 'month' => '2026-12' ] ) );
t( 'klinikens rapport: en annan klinik ser bara sina egna rader', array_column( $other['rows'], 'kitId' ), [ 'R-5' ] );
unset( $_COOKIE[ MBP_CLINIC_SESSION_COOKIE ] );
t( 'klinikens rapport utan inloggning ger ingen data', mbp_clinic_current_user(), null );
t( 'rapport: november och tom månad', [ staff( 'mbp_clinic_staff_report', [ 'id' => 1, 'month' => '2026-11' ] )['count'], staff( 'mbp_clinic_staff_report', [ 'id' => 1, 'month' => '2026-10' ] )['count'] ], [ 1, 0 ] );
t( 'rapport: årsskifte (januari)', staff( 'mbp_clinic_staff_report', [ 'id' => 1, 'month' => '2027-01' ] )['count'], 1 );
t( 'rapport: ogiltig månad', code_of( staff( 'mbp_clinic_staff_report', [ 'id' => 1, 'month' => '2026-13' ] ) ), 'mbp_clinic_bad_request' );
t( 'rapport: okänd klinik', code_of( staff( 'mbp_clinic_staff_report', [ 'id' => 9, 'month' => '2026-12' ] ) ), 'mbp_clinic_not_found' );

/* ---------- Sköterskan rättar personnummer (allt påhittat; Luhn-giltiga testnummer) ---------- */
$GLOBALS['orders'] = []; login_as( 10 );
function cpnr( int $oid, string $pnr ) { return mbp_clinic_route_pnr( new WP_REST_Request( [ 'id' => $oid, 'pnr' => $pnr ] ) ); }
$on = mk_order( 60, [ '_mbp_clinic_id' => 1 ] );                                         // norsk order, fødselsnummer 01019000000
$r = cpnr( 60, '020291 00000' );
t( 'NO: nytt fødselsnummer sparas (blanksteg ok), krypterat och maskat', [ code_of( $r ), mbp_clinic_order_pnr( $on ), $on->get_meta( '_mbp_pnr_masked' ), $r['pnr'], $r['pnrMasked'] ], [ 'ok', '02029100000', '020291-*****', '020291 00000', '020291-*****' ] );
t( 'NO: ordern får anteckning och klinikloggen en rad utan fullt nummer', [ str_contains( end( $on->notes ), 'Personnummer rättat av' ), str_contains( end( $on->notes ), '02029100000' ), end( $db->audit )['action'], end( $db->audit )['order_id'], end( $db->audit )['actor'], str_contains( end( $db->audit )['detail'], '02029100000' ) ], [ true, false, 'PNR_CORRECTED', 60, 'ancis', false ] );
$saves = $on->saves; cpnr( 60, '02029100000' );
t( 'samma nummer igen ändrar inget', $on->saves, $saves );
t( 'NO: svenskt personnummer godtas också (sparas som 12 siffror)', [ code_of( cpnr( 60, '900101-0009' ) ), mbp_clinic_order_pnr( $on ), $on->get_meta( '_mbp_pnr_masked' ) ], [ 'ok', '199001010009', '19900101-****' ] );
t( 'NO: ogiltigt nummer avvisas och rör inte ordern', [ code_of( cpnr( 60, '19900101-0000' ) ), code_of( cpnr( 60, 'abc' ) ), code_of( cpnr( 60, '' ) ), code_of( cpnr( 60, '99999999999' ) ), mbp_clinic_order_pnr( $on ) ], [ 'mbp_clinic_bad_request', 'mbp_clinic_bad_request', 'mbp_clinic_bad_request', 'mbp_clinic_bad_request', '199001010009' ] );
$os = mk_order( 61, [ '_mbp_clinic_id' => 1, '_mbp_market' => 'SE', '_mbp_pnr_enc' => enc_pnr( '198503150008' ) ] );   // svensk order
t( 'SE: fødselsnummer (11 siffror) godtas inte', [ code_of( cpnr( 61, '02029100000' ) ), mbp_clinic_order_pnr( $os ) ], [ 'mbp_clinic_bad_request', '198503150008' ] );
t( 'SE: Luhn-fel avvisas', code_of( cpnr( 61, '198503150001' ) ), 'mbp_clinic_bad_request' );
t( 'SE: tiosiffrigt nummer med bindestreck blir 12 siffror', [ code_of( cpnr( 61, '900101-0009' ) ), mbp_clinic_order_pnr( $os ) ], [ 'ok', '199001010009' ] );
$of = mk_order( 62, [ '_mbp_clinic_id' => 1, '_mbp_market' => 'SE', '_mbp_pnr_enc' => enc_pnr( '01019000000' ) ] );      // svensk order som redan har ett fødselsnummer
t( 'SE-order som redan har fødselsnummer: nytt fødselsnummer godtas', [ code_of( cpnr( 62, '02029100000' ) ), mbp_clinic_order_pnr( $of ) ], [ 'ok', '02029100000' ] );
$om = mk_order( 63, [ '_mbp_clinic_id' => 1, '_mbp_pnr_enc' => '' ] );
t( 'saknat nummer kan anges, anteckningen säger "saknades"', [ code_of( cpnr( 63, '02029100000' ) ), mbp_clinic_order_pnr( $om ), str_contains( end( $om->notes ), 'saknades' ) ], [ 'ok', '02029100000', true ] );
mk_order( 64, [ '_mbp_clinic_id' => 1, '_mbp_clinic_sampled_at' => '2026-12-21 10:00:00' ] );
t( 'efter registrerad provtagning går det inte att ändra', [ code_of( cpnr( 64, '02029100000' ) ), mbp_clinic_order_pnr( $GLOBALS['orders'][64] ) ], [ 'mbp_clinic_sampled', '01019000000' ] );
mk_order( 65, [ '_mbp_clinic_id' => 2 ] );
t( 'annan klinikens patient hittas inte', [ code_of( cpnr( 65, '02029100000' ) ), mbp_clinic_order_pnr( $GLOBALS['orders'][65] ) ], [ 'mbp_clinic_not_found', '01019000000' ] );
t( 'rutten kräver klinikinloggning', array_values( array_map( fn( $r ) => $r[2]['permission_callback'], array_filter( $GLOBALS['routes'], fn( $r ) => $r[1] === '/clinic/patients/(?P<id>\\d+)/pnr' ) ) )[0] ?? null, 'mbp_clinic_auth_required' );

/* ---------- Titel på klinikanvändare ---------- */
t( 'titel krävs vid skapande', code_of( staff( 'mbp_clinic_staff_user_create', [ 'id' => 1, 'username' => 'utan.titel', 'name' => 'Utan', 'mobile' => '070 000 00 11' ] ) ), 'mbp_clinic_bad_request' );
t( 'bara blanksteg räknas som tom titel', code_of( staff( 'mbp_clinic_staff_user_create', [ 'id' => 1, 'username' => 'utan.titel', 'name' => 'Utan', 'title' => '   ', 'mobile' => '070 000 00 11' ] ) ), 'mbp_clinic_bad_request' );
$rt = staff( 'mbp_clinic_staff_user_create', [ 'id' => 1, 'username' => 'med.titel', 'name' => 'Med Titel', 'title' => "  Barnmorska \n på  kliniken <b>x</b> ", 'mobile' => '070 000 00 12' ] );
t( 'titel städas (blanksteg, taggar) och sparas', [ code_of( $rt ), $db->users[ $rt['id'] ]['title'] ], [ 'ok', 'Barnmorska på kliniken x' ] );
$long = staff( 'mbp_clinic_staff_user_create', [ 'id' => 1, 'username' => 'lang.titel', 'name' => 'Lång', 'title' => str_repeat( 'å', 120 ), 'mobile' => '070 000 00 13' ] );
t( 'titel kapas vid 80 tecken', mb_strlen( $db->users[ $long['id'] ]['title'] ), 80 );
$lst = staff( 'mbp_clinic_staff_list', [] );
$found = null; foreach ( $lst['clinics'] as $c ) foreach ( $c['users'] as $u ) if ( $u['id'] === $rt['id'] ) $found = $u;
t( 'personallistan visar titeln', $found['title'] ?? null, 'Barnmorska på kliniken x' );
$rb = staff( 'mbp_clinic_staff_user_title', [ 'id' => $rt['id'], 'title' => 'Läkare' ] );
t( 'byte av titel sparas och loggas', [ code_of( $rb ), $db->users[ $rt['id'] ]['title'], end( $db->audit )['action'] ], [ 'ok', 'Läkare', 'TITLE_CHANGED' ] );
t( 'tom titel vid byte avvisas', code_of( staff( 'mbp_clinic_staff_user_title', [ 'id' => $rt['id'], 'title' => ' ' ] ) ), 'mbp_clinic_bad_request' );
t( 'okänd användare vid titelbyte', code_of( staff( 'mbp_clinic_staff_user_title', [ 'id' => 999, 'title' => 'X' ] ) ), 'mbp_clinic_not_found' );
t( 'titelbyte kräver ägare', array_values( array_map( fn( $r ) => $r[2]['permission_callback'], array_filter( $GLOBALS['routes'], fn( $r ) => $r[1] === '/clinic-users/(?P<id>\d+)/title' ) ) )[0] ?? null, 'mbp_portal_agare_required' );
t( 'etikett med titel', mbp_clinic_user_label( [ 'name' => 'Anna Svensson', 'title' => 'Sjuksköterska' ] ), 'Anna Svensson, Sjuksköterska' );
t( 'etikett utan titel (äldre användare)', mbp_clinic_user_label( [ 'name' => 'Anna Svensson' ] ), 'Anna Svensson' );
t( 'me-svaret har titel', mbp_clinic_me_payload( [ 'clinic_id' => 1, 'name' => 'Anna', 'title' => 'Läkare', 'username' => 'a', 'must_change' => 0, 'mobile' => '+4700000002' ] )['title'], 'Läkare' );
t( 'me-svaret utan titel ger tom sträng', mbp_clinic_me_payload( [ 'clinic_id' => 1, 'name' => 'Anna', 'username' => 'a', 'must_change' => 0, 'mobile' => '' ] )['title'], '' );

/* ---------- Personal (ägare) går in i klinikportalen med personalportalens inloggning ---------- */
$_COOKIE['mbp_session'] = str_repeat( 'b', 64 ); $GLOBALS['transients'][ 'mbp_sess_' . hash( 'sha256', $_COOKIE['mbp_session'] ) ] = [ 'user_id' => 1 ];
unset( $_COOKIE[ MBP_CLINIC_SESSION_COOKIE ] );
$sc = mbp_clinic_route_staff_clinics( new WP_REST_Request( [] ) );
t( 'ägaren ser aktiva kliniker att öppna', [ $sc['name'], count( $sc['clinics'] ) > 0, array_key_exists( 'id', $sc['clinics'][0] ) ], [ 'Personal', true, true ] );
t( 'okänd klinik vid personalinloggning', code_of( mbp_clinic_route_staff_login( new WP_REST_Request( [ 'clinicId' => 999 ] ) ) ), 'mbp_clinic_not_found' );
$db->clinics[2]['active'] = 0;
t( 'avstängd klinik kan inte öppnas av personal', code_of( mbp_clinic_route_staff_login( new WP_REST_Request( [ 'clinicId' => 2 ] ) ) ), 'mbp_clinic_not_found' );
$db->clinics[2]['active'] = 1;
$before_keys = array_keys( $GLOBALS['transients'] );
$me = mbp_clinic_route_staff_login( new WP_REST_Request( [ 'clinicId' => 1 ] ) );
t( 'personalinloggning ger me-svar med staff och vald klinik', [ code_of( $me ), $me['staff'], $me['clinic']['id'], $me['mustChange'], $me['title'] ], [ 'ok', true, 1, false, 'Personal' ] );
$new = array_values( array_diff( array_keys( $GLOBALS['transients'] ), $before_keys ) );
$sess = $GLOBALS['transients'][ $new[0] ] ?? [];
t( 'personalsessionen lagrar bara personal-id och klinik (inget lösenord)', [ count( $new ), array_keys( $sess ) === [ 'staff_id', 'clinic_id', 'created_at' ], $sess['staff_id'] ?? null, $sess['clinic_id'] ?? null ], [ 1, true, 1, 1 ] );
t( 'personalloggning loggas som staff, utan användar-id', [ end( $db->audit )['action'], end( $db->audit )['actor'], end( $db->audit )['user_id'] ], [ 'STAFF_LOGIN', 'staff:Personal', null ] );
$GLOBALS['staff_token'] = str_repeat( 'c', 64 ); $GLOBALS['transients'][ 'mbp_csess_' . hash( 'sha256', $GLOBALS['staff_token'] ) ] = $sess;
$_COOKIE[ MBP_CLINIC_SESSION_COOKIE ] = $GLOBALS['staff_token'];
$cu = mbp_clinic_current_user();
t( 'klinikkoden ser personalen som virtuell användare', [ $cu['id'], $cu['staff_id'], $cu['clinic_id'], $cu['name'] ], [ 0, 1, 1, 'Personal' ] );
t( 'virtuell användare släpps in utan lösenordsbyte', mbp_clinic_auth_required( new WP_REST_Request( [] ) ), true );
t( 'personal kan inte byta lösenord i klinikportalen', code_of( mbp_clinic_route_change_password( new WP_REST_Request( [ 'current' => 'x', 'new' => 'ett-langt-nytt-losenord' ] ) ) ), 'mbp_clinic_staff' );
t( 'personal kan inte aktivera authenticator i klinikportalen', code_of( mbp_clinic_route_totp_setup( new WP_REST_Request( [] ) ) ), 'mbp_clinic_staff' );
t( 'personal får patientlistan för vald klinik', isset( mbp_clinic_route_patients( new WP_REST_Request( [ 'seg' => 'wait' ] ) )['patients'] ), true );
mbp_clinic_audit( $cu, 'PATIENT_VIEW', 1 );
t( 'handlingar som personal loggas med staff-namn, aldrig som klinikanvändare', [ end( $db->audit )['actor'], end( $db->audit )['user_id'], end( $db->audit )['clinic_id'] ], [ 'staff:Personal', null, 1 ] );
t( 'etikett i orderanteckningar för personal', mbp_clinic_user_label( $cu ), 'Personal, Personal' );
unset( $_COOKIE['mbp_session'] );
t( 'utloggning ur personalportalen stänger även klinikportalen', mbp_clinic_current_user(), null );
$_COOKIE['mbp_session'] = str_repeat( 'b', 64 );
t( 'personalsessionen lever igen när personalen är inloggad', mbp_clinic_current_user() !== null, true );
$GLOBALS['transients'][ 'mbp_csess_' . hash( 'sha256', $GLOBALS['staff_token'] ) ]['clinic_id'] = 999;
t( 'personalsession mot borttagen/okänd klinik fungerar inte', mbp_clinic_current_user(), null );
unset( $_COOKIE[ MBP_CLINIC_SESSION_COOKIE ] );
$perm_ok = true; foreach ( [ '/clinic/staff-clinics', '/clinic/staff-login' ] as $rt ) { $f = array_values( array_filter( $GLOBALS['routes'], fn( $r ) => $r[1] === $rt ) ); $perm_ok = $perm_ok && ( $f[0][2]['permission_callback'] ?? '' ) === 'mbp_portal_agare_required'; }
t( 'personalrutterna kräver ägare', $perm_ok, true );

echo "\n$n kontroller, $fel fel\n";
$out = ob_get_clean(); fwrite( STDOUT, $out );
exit( $fel ? 1 : 0 );

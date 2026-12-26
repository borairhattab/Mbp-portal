<?php
/* PHP-tester för avvikelser per verksamhet och klinikers behörighet att rapportera, utan WordPress/databas:
 *   php tests/klinik/test_deviations.php <sökväg till wordpress-plugin/mbp-portal-api>
 * Körs på servern (datorn saknar PHP), se tools/run-php-tests.sh. Allt är påhittat: inga riktiga nummer eller patienter.
 * Det viktiga: en klinik kan bara rapportera för sina verksamheter och sina egna ordrar, aldrig för Provitalia/Mina Blodprover. */
ob_start();
define( 'ABSPATH', '/fake/wp/' );
define( 'DAY_IN_SECONDS', 86400 ); define( 'HOUR_IN_SECONDS', 3600 ); define( 'MINUTE_IN_SECONDS', 60 );
define( 'MBP_NIPTONLINE_ORIGIN', 'https://niptonline.se' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'MBP_AVVIKELSE_KEY_B64', base64_encode( str_repeat( 'd', 32 ) ) ); // testnyckel
$plugin_dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );

function add_action( ...$a ) {} function add_filter( ...$a ) {} function register_rest_route( ...$a ) { $GLOBALS['routes'][] = $a; }
function home_url( $p = '' ) { return 'https://mbp.example' . $p; }
function untrailingslashit( $s ) { return rtrim( $s, '/' ); }
function wp_date( $f, $ts = null ) { return gmdate( $f, $ts ?? $GLOBALS['now'] ); }
function current_time( $t ) { return $t === 'timestamp' ? $GLOBALS['now'] : gmdate( 'Y-m-d H:i:s', $GLOBALS['now'] ); }
function get_option( $k, $d = false ) { return $GLOBALS['options'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['options'][ $k ] = $v; }
function get_transient( $k ) { return $GLOBALS['transients'][ $k ] ?? false; }
function set_transient( $k, $v, $ttl = 0 ) { $GLOBALS['transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); return true; }
function wp_salt( $s = 'auth' ) { return 'salt-' . $s; }
function sanitize_text_field( $s ) { return trim( (string) $s ); }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function wp_json_encode( $v ) { return json_encode( $v, JSON_UNESCAPED_UNICODE ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s ); }
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function rest_ensure_response( $v ) { return new WP_REST_Response( $v ); }
function is_ssl() { return true; }
function wc_get_order( $id ) { return $GLOBALS['orders'][ $id ] ?? false; }
function wc_get_orders( $args ) { return array_values( array_filter( $GLOBALS['orders'], fn( $o ) => (string) $o->get_meta( '_mbp_clinic_id' ) === (string) ( $args['meta_value'] ?? '' ) && in_array( $o->get_status(), $args['status'], true ) ) ); }
function is_email( $e ) { return (bool) filter_var( $e, FILTER_VALIDATE_EMAIL ); }
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function mbp_portal_get_current_user(): ?array { return $GLOBALS['staff'] ?? null; }
function mbp_portal_get_client_ip() { return '203.0.113.9'; }

class WP_Error {
    public array $data;
    function __construct( public string $code = '', public string $message = '', $data = [] ) { $this->data = (array) $data; }
    function get_error_message() { return $this->message; }
}
class WP_REST_Response extends ArrayObject {}
class WP_REST_Request implements ArrayAccess {
    function __construct( public array $p = [] ) {}
    function get_param( $k ) { return $this->p[ $k ] ?? null; }
    function offsetExists( $o ): bool { return isset( $this->p[ $o ] ); } function offsetGet( $o ): mixed { return $this->p[ $o ] ?? null; }
    function offsetSet( $o, $v ): void { $this->p[ $o ] = $v; } function offsetUnset( $o ): void { unset( $this->p[ $o ] ); }
}
abstract class WC_Order_Refund {}
class WC_Order {
    public array $m = []; public string $status = 'processing';
    function __construct( public int $id = 1 ) {}
    function get_id() { return $this->id; } function get_status() { return $this->status; }
    function get_meta( $k ) { return $this->m[ $k ] ?? ''; }
    function get_order_number() { return (string) ( 2800 + $this->id ); }
    function get_billing_first_name() { return 'Kari'; } function get_billing_last_name() { return 'Eksempel' . $this->id; }
}

/* Minimal fejk-databas: klinik, klinikanvändare, avvikelser och revisionslogg. */
class FakeDb {
    public string $prefix = 'wp_'; public int $insert_id = 0;
    public array $users = [], $clinics = [], $audit = [], $dev = [];
    function prepare( $q, ...$args ) { $i = 0; return preg_replace_callback( '/%[ds]/', function ( $m ) use ( &$i, $args ) { $v = $args[ $i++ ]; return $m[0] === '%d' ? (string) (int) $v : "'" . addslashes( (string) $v ) . "'"; }, $q ); }
    function get_row( $sql, $out = null ) {
        if ( preg_match( '/mbp_clinic_users WHERE id = (\d+)/', $sql, $m ) ) return $this->users[ (int) $m[1] ] ?? null;
        if ( preg_match( '/mbp_clinics WHERE id = (\d+)/', $sql, $m ) ) return $this->clinics[ (int) $m[1] ] ?? null;
        if ( preg_match( '/mbp_deviation_reports WHERE id = (\d+)/', $sql, $m ) ) return $this->dev[ (int) $m[1] ] ?? null;
        return null;
    }
    function get_results( $sql, $out = null ) { return str_contains( $sql, 'mbp_deviation_reports' ) ? array_values( $this->dev ) : []; }
    function get_var( $sql ) { return null; }
    function insert( $t, $row ) {
        if ( str_ends_with( $t, 'mbp_clinic_audit' ) ) $this->audit[] = $row;
        if ( str_ends_with( $t, 'mbp_deviation_reports' ) ) { $id = count( $this->dev ) + 1; $this->dev[ $id ] = $row + [ 'id' => $id, 'severity' => 'none', 'lex_maria' => 'none', 'status' => 'open', 'assessment_enc' => null, 'assessed_by' => null, 'assessed_at' => null ]; $this->insert_id = $id; return 1; }
        return 1;
    }
    function update( $t, $data, $where ) { if ( str_ends_with( $t, 'mbp_clinics' ) && isset( $this->clinics[ $where['id'] ] ) ) $this->clinics[ $where['id'] ] = $data + $this->clinics[ $where['id'] ]; return 1; }
    function query( $sql ) { return 0; }
}

$n = 0; $fel = 0;
function t( string $name, $got, $want ): void {
    global $n, $fel; $n++;
    if ( $got !== $want ) { $fel++; echo "FEL $name\n  fick   " . json_encode( $got ) . "\n  väntade " . json_encode( $want ) . "\n"; }
}
function code_of( $r ): string { return $r instanceof WP_Error ? $r->code : 'ok'; }
function status_of( $r ): int { return $r instanceof WP_Error ? (int) ( $r->data['status'] ?? 0 ) : 200; }

$GLOBALS['now'] = strtotime( '2026-12-25 10:00:00 UTC' );
$GLOBALS['transients'] = []; $GLOBALS['options'] = []; $GLOBALS['orders'] = [];

require $plugin_dir . '/includes/brand.php';
require_once $plugin_dir . '/includes/market.php';
require $plugin_dir . '/includes/clinic.php';
require $plugin_dir . '/includes/rest/clinic.php';
require $plugin_dir . '/includes/db.php';
require $plugin_dir . '/includes/deviation-crypto.php';
require $plugin_dir . '/includes/deviation-scope.php';
require $plugin_dir . '/includes/rest/deviations.php';

$db = new FakeDb(); $GLOBALS['wpdb'] = $db;
// Klinik 1 = Strömstad: niptonline.se + niptonline.no. Klinik 2: bara niptonline.se. Klinik 3: ingen behörighet alls (t.ex. nyskapad).
$db->clinics[1] = [ 'id' => 1, 'name' => 'Kliniken i Strömstad', 'country' => 'SE', 'active' => 1, 'services' => 'niptonline_se,niptonline_no' ];
$db->clinics[2] = [ 'id' => 2, 'name' => 'Annan klinik', 'country' => 'SE', 'active' => 1, 'services' => 'niptonline_se' ];
$db->clinics[3] = [ 'id' => 3, 'name' => 'Ny klinik', 'country' => 'SE', 'active' => 1, 'services' => '' ];
foreach ( [ 10 => 1, 11 => 2, 12 => 3 ] as $uid => $cid ) {
    $db->users[ $uid ] = [ 'id' => $uid, 'clinic_id' => $cid, 'username' => "u$uid", 'name' => "Användare $uid", 'title' => 'Sjuksköterska', 'must_change' => 0, 'status' => 'active' ];
}
function login_as( int $uid ): void {
    $tok = str_repeat( 'a', 64 ) . $uid; $_COOKIE[ MBP_CLINIC_SESSION_COOKIE ] = $tok;
    $GLOBALS['transients'][ 'mbp_csess_' . hash( 'sha256', $tok ) ] = [ 'user_id' => $uid, 'created_at' => time() ];
}
function mk_order( int $id, array $meta = [], string $status = 'processing' ): WC_Order {
    $o = new WC_Order( $id ); $o->status = $status;
    $o->m = array_merge( [ '_mbp_brand' => 'niptonline', '_mbp_clinic_id' => 1 ], $meta );
    $GLOBALS['orders'][ $id ] = $o; return $o;
}
function body( array $extra = [] ): array { return $extra + [ 'whatHappened' => 'Fel etikett på provröret.', 'probableCause' => 'Stress' ]; }
function req( array $p ): WP_REST_Request { return new WP_REST_Request( $p ); }

/* ---------- Verksamhet ur order ---------- */
$o_se  = mk_order( 1 );                                                   // niptonline.se hos klinik 1
$o_no  = mk_order( 2, [ '_mbp_market' => 'NO' ] );                         // niptonline.no hos klinik 1
$o_pv  = mk_order( 3, [ '_mbp_brand' => 'provitalia', '_mbp_clinic_id' => 1 ] ); // Provitalia (borde aldrig ha klinik, men om det skulle hända)
$o_mbp = mk_order( 4, [ '_mbp_brand' => '', '_mbp_clinic_id' => '' ] );   // omärkt = Mina Blodprover
$o_oth = mk_order( 5, [ '_mbp_clinic_id' => 2 ] );                         // niptonline.se hos klinik 2
$o_ref = mk_order( 6, [], 'refunded' );                                    // återbetald hos klinik 1
t( 'niptonline utan marknad = niptonline.se', mbp_portal_order_business( $o_se ), 'niptonline_se' );
t( 'niptonline NO = niptonline.no', mbp_portal_order_business( $o_no ), 'niptonline_no' );
t( 'Provitalia', mbp_portal_order_business( $o_pv ), 'provitalia' );
t( 'omärkt order = Mina Blodprover', mbp_portal_order_business( $o_mbp ), 'minablodprover' );

/* ---------- Behörighetslistor ---------- */
t( 'verksamhetslista rensas och sorteras', mbp_portal_business_list( 'niptonline_no, foo,niptonline_se,niptonline_se' ), [ 'niptonline_se', 'niptonline_no' ] );
t( 'tom lista', mbp_portal_business_list( '' ), [] );
t( 'lista som array', mbp_portal_business_list( [ 'provitalia', 'x' ] ), [ 'provitalia' ] );
t( 'klinik 1 verksamheter', mbp_clinic_services( $db->clinics[1] ), [ 'niptonline_se', 'niptonline_no' ] );
t( 'klinik utan services-kolumn (gammal rad) = ingen behörighet', mbp_clinic_services( [ 'id' => 9 ] ), [] );

/* ---------- Personal: alla verksamheter, ordern måste stämma ---------- */
$r = mbp_portal_deviation_resolve_scope( 'provitalia', null, null );
t( 'personal: Provitalia utan order går bra', [ code_of( $r ), $r['business'] ?? null ], [ 'ok', 'provitalia' ] );
t( 'personal: verksamhet krävs', code_of( mbp_portal_deviation_resolve_scope( '', null, null ) ), 'mbp_bad_request' );
t( 'personal: okänd verksamhet', code_of( mbp_portal_deviation_resolve_scope( 'galenius', null, null ) ), 'mbp_bad_request' );
t( 'personal: order från annan verksamhet nekas', code_of( mbp_portal_deviation_resolve_scope( 'provitalia', 1, null ) ), 'mbp_bad_request' );
t( 'personal: rätt order går bra', code_of( mbp_portal_deviation_resolve_scope( 'niptonline_no', 2, null ) ), 'ok' );
t( 'personal: verksamheten härleds ur ordern om den utelämnas', mbp_portal_deviation_resolve_scope( '', 3, null )['business'], 'provitalia' );
t( 'personal: order som inte finns', code_of( mbp_portal_deviation_resolve_scope( 'niptonline_se', 999, null ) ), 'mbp_not_found' );

/* ---------- Klinik: bara egna verksamheter och egna ordrar ---------- */
$c1 = $db->clinics[1]; $c2 = $db->clinics[2]; $c3 = $db->clinics[3];
t( 'klinik 1: niptonline.se', code_of( mbp_portal_deviation_resolve_scope( 'niptonline_se', null, $c1 ) ), 'ok' );
t( 'klinik 1: niptonline.no', code_of( mbp_portal_deviation_resolve_scope( 'niptonline_no', null, $c1 ) ), 'ok' );
t( 'klinik 1: Provitalia nekas (403)', [ code_of( $r = mbp_portal_deviation_resolve_scope( 'provitalia', null, $c1 ) ), status_of( $r ) ], [ 'mbp_forbidden', 403 ] );
t( 'klinik 1: Mina Blodprover nekas (403)', [ code_of( $r = mbp_portal_deviation_resolve_scope( 'minablodprover', null, $c1 ) ), status_of( $r ) ], [ 'mbp_forbidden', 403 ] );
t( 'klinik 2: niptonline.no nekas (har bara .se)', code_of( mbp_portal_deviation_resolve_scope( 'niptonline_no', null, $c2 ) ), 'mbp_forbidden' );
t( 'klinik utan behörighet kan inte rapportera något', [ code_of( mbp_portal_deviation_resolve_scope( 'niptonline_se', null, $c3 ) ), code_of( mbp_portal_deviation_resolve_scope( 'niptonline_no', null, $c3 ) ) ], [ 'mbp_forbidden', 'mbp_forbidden' ] );
t( 'klinik: verksamhet krävs, härleds inte', code_of( mbp_portal_deviation_resolve_scope( '', 1, $c1 ) ), 'mbp_bad_request' );
t( 'klinik: egen order går bra', code_of( mbp_portal_deviation_resolve_scope( 'niptonline_se', 1, $c1 ) ), 'ok' );
t( 'klinik: egen återbetald order går bra', code_of( mbp_portal_deviation_resolve_scope( 'niptonline_se', 6, $c1 ) ), 'ok' );
t( 'klinik: annan kliniks order ser ut som "finns inte" (404)', [ code_of( $r = mbp_portal_deviation_resolve_scope( 'niptonline_se', 5, $c1 ) ), status_of( $r ) ], [ 'mbp_not_found', 404 ] );
t( 'klinik: order utan klinik ser ut som "finns inte"', code_of( mbp_portal_deviation_resolve_scope( 'minablodprover', 4, $c1 ) ), 'mbp_not_found' );
t( 'klinik: Provitalia-order nekas även om den har klinik-id (verksamheten saknar behörighet)', code_of( mbp_portal_deviation_resolve_scope( 'provitalia', 3, $c1 ) ), 'mbp_forbidden' );
t( 'klinik: egen order men fel verksamhet vald', code_of( mbp_portal_deviation_resolve_scope( 'niptonline_no', 1, $c1 ) ), 'mbp_bad_request' );
t( 'klinik: klinik-id 0 når aldrig någon order', code_of( mbp_portal_deviation_resolve_scope( 'niptonline_se', 1, [ 'id' => 0, 'services' => 'niptonline_se' ] ) ), 'mbp_not_found' );

/* ---------- Klinikens REST-rutter ---------- */
t( 'ej inloggad: alternativ nekas', code_of( mbp_clinic_deviation_options( req( [] ) ) ), 'mbp_clinic_unauthorized' );
login_as( 10 );
$opt = mbp_clinic_deviation_options( req( [] ) );
t( 'klinik 1 får bara sina verksamheter som val', array_column( $opt['businesses'], 'key' ), [ 'niptonline_se', 'niptonline_no' ] );
login_as( 11 );
t( 'klinik 2 får bara niptonline.se', array_column( mbp_clinic_deviation_options( req( [] ) )['businesses'], 'key' ), [ 'niptonline_se' ] );
login_as( 12 );
t( 'klinik utan behörighet får inga val', mbp_clinic_deviation_options( req( [] ) )['businesses'], [] );

login_as( 10 );
$ids = array_column( mbp_clinic_deviation_orders( req( [] ) )['orders'], 'id' );
sort( $ids );
t( 'orderlistan innehåller bara klinikens egna ordrar i behöriga verksamheter', $ids, [ 1, 2, 6 ] );
t( 'orderlistan kan sökas på namn', array_column( mbp_clinic_deviation_orders( req( [ 'q' => 'eksempel2' ] ) )['orders'], 'id' ), [ 2 ] );
t( 'orderlistan röjer inget personnummer', array_keys( mbp_clinic_deviation_orders( req( [] ) )['orders'][0] ), [ 'id', 'orderNumber', 'name', 'business' ] );
login_as( 11 );
t( 'klinik 2 ser bara sin egen order', array_column( mbp_clinic_deviation_orders( req( [] ) )['orders'], 'id' ), [ 5 ] );

// Skicka in
login_as( 10 ); $db->audit = [];
$res = mbp_clinic_deviation_submit( req( body( [ 'business' => 'niptonline_no', 'orderId' => 2 ] ) ) );
t( 'klinik rapporterar för niptonline.no med egen order', [ code_of( $res ), $res['id'] ?? null ], [ 'ok', 1 ] );
$row = $db->dev[1];
t( 'raden får verksamhet, klinik och rapportörtyp', [ $row['business'], $row['reporter_type'], $row['clinic_id'], $row['reporter_user_id'], $row['order_id'] ], [ 'niptonline_no', 'clinic', 1, 10, 2 ] );
t( 'rapporten är krypterad', str_contains( $row['report_enc'], 'Fel etikett' ), false );
t( 'rapporten loggas i klinikens revisionslogg', [ $db->audit[0]['action'], $db->audit[0]['order_id'], $db->audit[0]['clinic_id'], $db->audit[0]['detail'] ], [ 'DEVIATION_REPORTED', 2, 1, 'avvikelse-1 niptonline_no' ] );
$n_before = count( $db->dev );
t( 'klinik kan inte rapportera för Provitalia', code_of( mbp_clinic_deviation_submit( req( body( [ 'business' => 'provitalia' ] ) ) ) ), 'mbp_forbidden' );
t( 'klinik kan inte rapportera för Mina Blodprover', code_of( mbp_clinic_deviation_submit( req( body( [ 'business' => 'minablodprover' ] ) ) ) ), 'mbp_forbidden' );
t( 'klinik kan inte koppla annan kliniks order', code_of( mbp_clinic_deviation_submit( req( body( [ 'business' => 'niptonline_se', 'orderId' => 5 ] ) ) ) ), 'mbp_not_found' );
t( 'inget sparades vid nekade försök', count( $db->dev ), $n_before );
t( 'whatHappened krävs', code_of( mbp_clinic_deviation_submit( req( [ 'business' => 'niptonline_se' ] ) ) ), 'mbp_bad_request' );
$res = mbp_clinic_deviation_submit( req( body( [ 'business' => 'niptonline_se', 'patientRef' => 'Kari, sista siffror 1234' ] ) ) );
t( 'fritextpatient sparas krypterat när ingen order är vald', [ code_of( $res ), $db->dev[ $res['id'] ]['order_id'] ], [ 'ok', null ] );
login_as( 12 );
t( 'klinik utan behörighet nekas', code_of( mbp_clinic_deviation_submit( req( body( [ 'business' => 'niptonline_se' ] ) ) ) ), 'mbp_forbidden' );

// Översvämningsskydd: 10 per timme och användare
login_as( 11 ); $codes = [];
for ( $i = 0; $i < 12; $i++ ) $codes[] = code_of( mbp_clinic_deviation_submit( req( body( [ 'business' => 'niptonline_se' ] ) ) ) );
t( 'högst 10 rapporter per timme', [ count( array_keys( $codes, 'ok' ) ), $codes[11] ], [ 10, 'mbp_clinic_rate' ] );

// Personal inne i klinikportalen rapporterar som personal, med kliniken angiven, men begränsas av klinikens verksamheter
$staff_tok = str_repeat( 's', 64 ); $_COOKIE[ MBP_CLINIC_SESSION_COOKIE ] = $staff_tok;
$GLOBALS['transients'][ 'mbp_csess_' . hash( 'sha256', $staff_tok ) ] = [ 'staff_id' => 7, 'clinic_id' => 1, 'created_at' => time() ];
$GLOBALS['staff'] = [ 'id' => 7, 'name' => 'Ägare', 'role' => 'agare', 'status' => 'active' ];
$res = mbp_clinic_deviation_submit( req( body( [ 'business' => 'niptonline_se' ] ) ) );
$row = $db->dev[ $res['id'] ];
t( 'personal i klinikportalen: rapporteras som personal med klinik', [ $row['reporter_type'], $row['reporter_user_id'], $row['clinic_id'] ], [ 'staff', 7, 1 ] );
t( 'personal i klinikportalen: begränsas av klinikens verksamheter', code_of( mbp_clinic_deviation_submit( req( body( [ 'business' => 'provitalia' ] ) ) ) ), 'mbp_forbidden' );
unset( $GLOBALS['staff'] ); unset( $_COOKIE[ MBP_CLINIC_SESSION_COOKIE ] );

/* ---------- Personalens rapportering och lista ---------- */
$GLOBALS['staff'] = [ 'id' => 7, 'name' => 'Ägare', 'role' => 'agare', 'status' => 'active' ];
$res = mbp_portal_submit_deviation( req( body( [ 'business' => 'provitalia' ] ) ) );
t( 'personal rapporterar för Provitalia', [ code_of( $res ), $db->dev[ $res['id'] ]['business'], $db->dev[ $res['id'] ]['reporter_type'], $db->dev[ $res['id'] ]['clinic_id'] ], [ 'ok', 'provitalia', 'staff', null ] );
t( 'personal utan verksamhet och order nekas', code_of( mbp_portal_submit_deviation( req( body() ) ) ), 'mbp_bad_request' );
t( 'personal: order och verksamhet måste stämma', code_of( mbp_portal_submit_deviation( req( body( [ 'business' => 'provitalia', 'orderId' => 1 ] ) ) ) ), 'mbp_bad_request' );

// Äldre rapport utan verksamhet: härleds ur ordern
$db->dev[100] = [ 'id' => 100, 'reporter_user_id' => 7, 'reporter_type' => 'staff', 'clinic_id' => null, 'business' => '', 'order_id' => 3, 'event_date' => null, 'report_enc' => mbp_portal_encrypt_deviation( '{"whatHappened":"gammal"}' ), 'severity' => 'none', 'lex_maria' => 'none', 'assessment_enc' => null, 'status' => 'open', 'assessed_by' => null, 'assessed_at' => null, 'created_at' => '2026-01-01 00:00:00' ];
$db->dev[101] = [ 'business' => '', 'order_id' => null ] + $db->dev[100]; $db->dev[101]['id'] = 101;
$list = mbp_portal_list_deviations( req( [ 'status' => 'open' ] ) )->getArrayCopy();
$by = array_column( $list, null, 'id' );
t( 'äldre rapport får verksamhet från sin order', $by[100]['business'], 'provitalia' );
t( 'äldre rapport utan order: verksamhet tom', $by[101]['business'], '' );
t( 'klinikrapport i listan visar typ och klinik', [ $by[1]['reporterType'], $by[1]['reporter']['clinic'], $by[1]['businessLabel'] ], [ 'clinic', 'Kliniken i Strömstad', 'niptonline.no' ] );
t( 'filter på verksamhet', array_column( mbp_portal_list_deviations( req( [ 'status' => 'open', 'business' => 'niptonline_no' ] ) )->getArrayCopy(), 'id' ), [ 1 ] );
t( 'filter inkluderar äldre rapporter via ordern', in_array( 100, array_column( mbp_portal_list_deviations( req( [ 'status' => 'open', 'business' => 'provitalia' ] ) )->getArrayCopy(), 'id' ), true ), true );
$detail = mbp_portal_format_deviation_detail( $db->dev[1] );
t( 'detaljen har verksamhet och klinik', [ $detail['business'], $detail['reporter']['clinic'], $detail['whatHappened'] ], [ 'niptonline_no', 'Kliniken i Strömstad', 'Fel etikett på provröret.' ] );

/* ---------- Rutter: klinikrutterna kräver klinikinloggning, personalrutterna personal ---------- */
$GLOBALS['routes'] = []; mbp_portal_register_deviation_routes();
$perm = []; foreach ( $GLOBALS['routes'] as $r ) $perm[ $r[1] . ' ' . ( $r[2]['methods'] ) ] = $r[2]['permission_callback'];
t( 'klinikrutterna kräver klinikinloggning', [ $perm['/clinic/deviations POST'], $perm['/clinic/deviations/options GET'], $perm['/clinic/deviations/orders GET'] ], [ 'mbp_clinic_auth_required', 'mbp_clinic_auth_required', 'mbp_clinic_auth_required' ] );
t( 'personalens lista och bedömning kräver ägare', [ $perm['/deviations GET'], $perm['/deviations/(?P<id>\d+)/assess POST'] ], [ 'mbp_portal_agare_required', 'mbp_portal_agare_required' ] );

/* ---------- Personalens hantering av klinikens verksamheter ---------- */
$db->clinics[4] = [ 'id' => 4, 'name' => 'Klinik fyra', 'country' => 'SE', 'type' => 'partner', 'active' => 1, 'services' => '', 'address' => '', 'phone' => '', 'email' => '', 'notes' => '' ];
$res = mbp_clinic_staff_update( new WP_REST_Request( [ 'id' => 4, 'name' => 'Klinik fyra', 'services' => [ 'niptonline_se', 'provitalia', 'skräp' ] ] ) );
t( 'ägaren sätter verksamheter (okända rensas)', [ code_of( $res ), $db->clinics[4]['services'] ], [ 'ok', 'niptonline_se,provitalia' ] );
mbp_clinic_staff_update( new WP_REST_Request( [ 'id' => 4, 'name' => 'Klinik fyra ändrad' ] ) );
t( 'utelämnade verksamheter lämnar behörigheten oförändrad', $db->clinics[4]['services'], 'niptonline_se,provitalia' );
mbp_clinic_staff_update( new WP_REST_Request( [ 'id' => 4, 'name' => 'Klinik fyra ändrad', 'services' => [] ] ) );
t( 'tom lista tar bort all behörighet', $db->clinics[4]['services'], '' );
t( 'ändringen loggas', str_contains( end( $db->audit )['detail'], 'verksamheter: inga' ), true );

echo "\n$n kontroller, $fel fel\n";
$out = ob_get_clean(); fwrite( STDOUT, $out );
exit( $fel ? 1 : 0 );

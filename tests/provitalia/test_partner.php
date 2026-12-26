<?php
/* PHP-tester för Provitalia steg 2 (partner-API) – kör utan WordPress eller databas:
 *   php tests/provitalia/test_partner.php <sökväg till wordpress-plugin/mbp-portal-api>
 * Datorn saknar PHP, så testet körs på servern. WP/WC är fejkat nedan. */
define( 'ABSPATH', '/fake/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'ARRAY_A', 'ARRAY_A' );
$plugin_dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );
define( 'MBP_PORTAL_DIR', $plugin_dir . '/' );
// Testnyckel för PNR-krypteringen (32 byte)
define( 'MBP_PNR_KEY_B64', base64_encode( str_repeat( 'k', 32 ) ) );

/* ---------- Fejkade WP-funktioner ---------- */
$GLOBALS['options'] = [ 'mbp_partner_db_version' => '1' ]; // tabellen "finns"
$GLOBALS['transients'] = [];
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function get_option( $k, $d = false ) { return $GLOBALS['options'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['options'][ $k ] = $v; return true; }
function get_transient( $k ) { return $GLOBALS['transients'][ $k ] ?? false; }
function set_transient( $k, $v, $t = 0 ) { $GLOBALS['transients'][ $k ] = $v; return true; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_email( $s ) { return trim( (string) $s ); }
function is_email( $s ) { return (bool) filter_var( $s, FILTER_VALIDATE_EMAIL ); }
function current_time( $t ) { return '2026-11-05 12:00:00'; }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function rest_ensure_response( $d ) { return $d instanceof WP_REST_Response ? $d : new WP_REST_Response( $d ); }
class WP_Error { function __construct( public $code = '', public $message = '', public $data = [] ) {} function status() { return $this->data['status'] ?? 0; } }
class WP_REST_Response { public array $headers = []; function __construct( public $data = null, public $status = 200 ) {} function set_status( $s ) { $this->status = $s; } function get_status() { return $this->status; } function header( $k, $v, $replace = true ) { $this->headers[ $k ] = $v; } }
function add_filter( $tag, $cb, $prio = 10, $args = 1 ) { $GLOBALS['filters'][ $tag ][] = $cb; }
class WP_REST_Request implements ArrayAccess {
    function __construct( public array $headers = [], public array $body = [], public array $params = [] ) {}
    function get_header( $k ) { return $this->headers[ strtolower( str_replace( '-', '_', $k ) ) ] ?? null; }
    function get_json_params() { return $this->body; }
    function get_params() { return $this->body; }
    function get_param( $k ) { return $this->body[ $k ] ?? ( $this->params[ $k ] ?? null ); }
    function offsetGet( $o ): mixed { return $this->params[ $o ] ?? null; }
    function offsetExists( $o ): bool { return isset( $this->params[ $o ] ); }
    function offsetSet( $o, $v ): void {} function offsetUnset( $o ): void {}
}
function register_rest_route( $ns, $route, $args ) { $GLOBALS['routes'][ $route ] = $args; }
function mbp_portal_get_user_by_id( $id ) { return [ 'id' => $id, 'name' => 'Ägaren' ]; }
function mbp_portal_get_current_user() { return [ 'id' => 1, 'name' => 'Ägaren' ]; }
function mbp_portal_is_provitalia_order( $o ) { return $o instanceof WC_Order && $o->get_meta( '_mbp_brand' ) === 'provitalia'; }
function mbp_portal_niptonline_pnr_normalize12( string $pnr ): string {
    $digits = preg_replace( '/\D+/', '', $pnr );
    if ( strlen( $digits ) === 10 ) { $yy = (int) substr( $digits, 0, 2 ); $digits = ( $yy > (int) date( 'y' ) ? '19' : '20' ) . $digits; }
    return $digits;
}
function mbp_portal_niptonline_pnr_luhn_ok( string $ten ): bool {
    if ( ! preg_match( '/^\d{10}$/', $ten ) ) return false;
    $sum = 0;
    for ( $i = 0; $i < 10; $i++ ) { $d = (int) $ten[ $i ]; if ( $i % 2 === 0 ) { $d *= 2; if ( $d > 9 ) $d -= 9; } $sum += $d; }
    return $sum % 10 === 0;
}
// Äkta krypteringsfunktion från pluginet (testar att den faktiskt går att dekryptera)
$shop = file_get_contents( $plugin_dir . '/includes/rest/niptonline-shop.php' );
preg_match( '/function mbp_portal_niptonline_pnr_encrypt\(.*?\n}\n/s', $shop, $m );
eval( $m[0] );

/* ---------- Fejkad databas ($wpdb) ---------- */
class Fake_WPDB {
    public $prefix = 'wp_'; public $insert_id = 5; public array $keys = []; public array $log = [];
    function prepare( $q, ...$a ) { $a = is_array( $a[0] ?? null ) ? $a[0] : $a; return vsprintf( str_replace( [ '%s', '%d' ], [ "'%s'", '%d' ], $q ), $a ); }
    function get_row( $q, $t = null ) { foreach ( $this->keys as $h => $row ) if ( strpos( $q, $h ) !== false ) return $row; return null; }
    function get_results( $q, $t = null ) { return $GLOBALS['catalog_rows'] ?? []; }
    function get_var( $q ) { $this->log[] = 'GET_LOCK'; return 1; }
    function query( $q ) { $this->log[] = 'RELEASE_LOCK'; return 1; }
    function update( $t, $d, $w, $f = null, $wf = null ) { $this->log[] = [ 'update', $d, $w ]; return 1; }
    function insert( $t, $d, $f = null ) { $this->log[] = [ 'insert', $d ]; return 1; }
}
$wpdb = new Fake_WPDB;

/* ---------- Fejkade WC-objekt ---------- */
$GLOBALS['events'] = []; // ordning på händelser
class WC_Product {
    public array $meta = [];
    function __construct( public int $id = 100, public string $name = 'Obesitaspaket' ) {}
    function get_id() { return $this->id; } function get_name() { return $this->name; }
    function get_meta( $k ) { return $this->meta[ $k ] ?? ''; }
}
class WC_Order {
    public array $meta = []; public string $status = 'pending'; public array $billing = []; public $product = null;
    function __construct( public int $id = 321 ) {}
    function get_id() { return $this->id; } function get_order_number() { return (string) $this->id; }
    function get_meta( $k ) { return $this->meta[ $k ] ?? ''; }
    function update_meta_data( $k, $v ) { $GLOBALS['events'][] = "meta:$k"; $this->meta[ $k ] = $v; }
    function add_product( $p, $q ) { $this->product = $p; }
    function set_address( $a, $t ) { $this->billing = $a; }
    function set_payment_method( $m ) {} function set_payment_method_title( $m ) {}
    function calculate_totals() { $GLOBALS['events'][] = 'calc'; }
    function save() { $GLOBALS['events'][] = 'save'; }
    function update_status( $s, $note = '' ) { $GLOBALS['events'][] = "status:$s"; $this->status = $s; }
    function get_status() { return $this->status; }
    function get_date_created() { return new class { function getTimestamp() { return 1793880000; } }; }
}
$GLOBALS['orders'] = []; $GLOBALS['create_calls'] = 0; $GLOBALS['create_args'] = null;
function wc_create_order( $args ) { $GLOBALS['create_calls']++; $GLOBALS['create_args'] = $args; $GLOBALS['events'][] = 'create'; $o = new WC_Order( 321 + $GLOBALS['create_calls'] ); $GLOBALS['orders'][] = $o; return $o; }
function wc_get_orders( $args ) { foreach ( $GLOBALS['orders'] as $o ) if ( $o->get_meta( $args['meta_key'] ) === $args['meta_value'] ) return [ $o ]; return []; }
$GLOBALS['products'] = []; $GLOBALS['product_posts'] = [];
function get_posts( $a ) {
    $want = []; foreach ( $a['meta_query'] as $mq ) $want[ $mq['key'] ] = $mq['value'];
    $ids = [];
    foreach ( $GLOBALS['products'] as $p ) { $ok = true; foreach ( $want as $k => $v ) if ( $p->get_meta( $k ) !== $v ) $ok = false; if ( $ok ) $ids[] = $p->id; }
    return $ids;
}
function wc_get_product( $id ) { foreach ( $GLOBALS['products'] as $p ) if ( $p->id === $id ) return $p; return null; }
function rest_url() { return ''; }

require $plugin_dir . '/includes/partner-api.php';
require $plugin_dir . '/includes/partner-cancel.php';

$pass = 0; $fail = 0;
function t( string $name, bool $cond, $extra = '' ) {
    global $pass, $fail;
    if ( $cond ) { $pass++; echo "  ok   $name\n"; } else { $fail++; echo "  FAIL $name  -> " . ( is_string( $extra ) ? $extra : json_encode( $extra, JSON_UNESCAPED_UNICODE ) ) . "\n"; }
}

echo "Nycklar\n";
$k = mbp_partner_generate_key();
t( 'nyckel har prefix mbpk_ och 53 tecken', strpos( $k, 'mbpk_' ) === 0 && strlen( $k ) === 53, $k );
t( 'två nycklar är olika', $k !== mbp_partner_generate_key() );
t( 'hash är 64 hex och skiljer sig från nyckeln', preg_match( '/^[a-f0-9]{64}$/', mbp_partner_hash_key( $k ) ) && mbp_partner_hash_key( $k ) !== $k );
t( 'Bearer plockas ut', mbp_partner_extract_key( 'Bearer abc123', '' ) === 'abc123' );
t( 'Bearer är skiftlägesokänsligt', mbp_partner_extract_key( 'bearer abc123', '' ) === 'abc123' );
t( 'X-Api-Key som reserv', mbp_partner_extract_key( '', ' abc123 ' ) === 'abc123' );
t( 'Basic-auth ger ingen nyckel', mbp_partner_extract_key( 'Basic dXNlcjpwYXNz', '' ) === '' );
t( 'tomma headers ger tom nyckel', mbp_partner_extract_key( '', '' ) === '' );

echo "IP-lista\n";
$bad = [];
$list = mbp_partner_parse_allowlist( "203.0.113.5, 198.51.100.0/24\n2001:db8::1; nonsense 300.1.1.1 10.0.0.0/33", $bad );
t( 'giltiga poster behålls', $list === [ '203.0.113.5', '198.51.100.0/24', '2001:db8::1' ], $list );
t( 'ogiltiga poster rapporteras', $bad === [ 'nonsense', '300.1.1.1', '10.0.0.0/33' ], $bad );
t( 'tom lista = alla tillåtna', mbp_partner_ip_allowed( '1.2.3.4', [] ) );
t( 'exakt IP', mbp_partner_ip_allowed( '203.0.113.5', $list ) && ! mbp_partner_ip_allowed( '203.0.113.6', $list ) );
t( 'CIDR /24', mbp_partner_ip_allowed( '198.51.100.77', $list ) && ! mbp_partner_ip_allowed( '198.51.101.1', $list ) );
t( 'IPv6 exakt', mbp_partner_ip_allowed( '2001:db8::1', $list ) && ! mbp_partner_ip_allowed( '2001:db8::2', $list ) );
t( 'IPv4-CIDR släpper inte in IPv6', ! mbp_partner_ip_allowed( '2001:db8::5', [ '198.51.100.0/24' ] ) );
t( 'okänd IP nekas när lista finns', ! mbp_partner_ip_allowed( 'okänd', $list ) );

echo "Autentisering\n";
$good = [ 'id' => 5, 'label' => 'Provitalia prod', 'revoked_at' => null, 'ip_allowlist' => '' ];
$wpdb->keys[ mbp_partner_hash_key( 'mbpk_good' ) ] = $good;
$wpdb->keys[ mbp_partner_hash_key( 'mbpk_revoked' ) ] = [ 'id' => 6, 'label' => 'gammal', 'revoked_at' => '2026-11-01 10:00:00', 'ip_allowlist' => '' ];
$wpdb->keys[ mbp_partner_hash_key( 'mbpk_locked' ) ] = [ 'id' => 7, 'label' => 'låst', 'revoked_at' => null, 'ip_allowlist' => "203.0.113.5" ];
$_SERVER['REMOTE_ADDR'] = '198.51.100.9';
$r = mbp_partner_authenticate( new WP_REST_Request( [ 'authorization' => 'Bearer mbpk_good' ] ) );
t( 'giltig nyckel släpps in', $r === true, $r );
t( 'nyckeln finns tillgänglig för hanteraren', ( $GLOBALS['mbp_partner_key']['id'] ?? 0 ) === 5 );
t( 'last_used uppdateras', (bool) array_filter( $wpdb->log, fn( $l ) => is_array( $l ) && $l[0] === 'update' && isset( $l[1]['last_used_ip'] ) && $l[1]['last_used_ip'] === '198.51.100.9' ) );
$r = mbp_partner_authenticate( new WP_REST_Request( [ 'x_api_key' => 'mbpk_good' ] ) );
t( 'X-Api-Key fungerar', $r === true );
$r = mbp_partner_authenticate( new WP_REST_Request( [] ) );
t( 'ingen nyckel -> 401', $r instanceof WP_Error && $r->status() === 401 );
$r = mbp_partner_authenticate( new WP_REST_Request( [ 'authorization' => 'Bearer mbpk_nope' ] ) );
t( 'okänd nyckel -> 401', $r instanceof WP_Error && $r->status() === 401 );
$r = mbp_partner_authenticate( new WP_REST_Request( [ 'authorization' => 'Bearer mbpk_revoked' ] ) );
t( 'spärrad nyckel -> 401', $r instanceof WP_Error && $r->status() === 401 );
$r = mbp_partner_authenticate( new WP_REST_Request( [ 'authorization' => 'Bearer mbpk_locked' ] ) );
t( 'nyckel med IP-lista från fel IP -> 403', $r instanceof WP_Error && $r->status() === 403 );
$wpdb->keys[ mbp_partner_hash_key( 'mbpk_broken' ) ] = [ 'id' => 8, 'label' => 'trasig lista', 'revoked_at' => null, 'ip_allowlist' => "skräp\n10.0.0.0/33" ];
$r = mbp_partner_authenticate( new WP_REST_Request( [ 'authorization' => 'Bearer mbpk_broken' ] ) );
t( 'IP-lista som inte går att tolka nekar alla (stängt, inte öppet) -> 403', $r instanceof WP_Error && $r->status() === 403, $r );
$_SERVER['REMOTE_ADDR'] = '203.0.113.5';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '1.1.1.1';
$r = mbp_partner_authenticate( new WP_REST_Request( [ 'authorization' => 'Bearer mbpk_locked' ] ) );
t( 'rätt IP släpps in', $r === true );
$_SERVER['REMOTE_ADDR'] = '198.51.100.9'; $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.5';
$r = mbp_partner_authenticate( new WP_REST_Request( [ 'authorization' => 'Bearer mbpk_locked' ] ) );
t( 'förfalskad X-Forwarded-For hjälper inte', $r instanceof WP_Error && $r->status() === 403 );
$GLOBALS['transients'] = [];
$_SERVER['REMOTE_ADDR'] = '192.0.2.50';
for ( $i = 0; $i < 10; $i++ ) mbp_partner_authenticate( new WP_REST_Request( [ 'authorization' => 'Bearer fel' . $i ] ) );
$r = mbp_partner_authenticate( new WP_REST_Request( [ 'authorization' => 'Bearer mbpk_good' ] ) );
t( 'efter 10 felaktiga nycklar spärras IP:n (429), även med rätt nyckel', $r instanceof WP_Error && $r->status() === 429 );
$resp = mbp_partner_add_retry_after_header( new WP_REST_Response( [ 'code' => 'rate_limited' ], 429 ) );
t( 'IP-spärr: Retry-After är hela sekunder, 1 till 900', isset( $resp->headers['Retry-After'] ) && ctype_digit( $resp->headers['Retry-After'] ) && (int) $resp->headers['Retry-After'] >= 1 && (int) $resp->headers['Retry-After'] <= 900, $resp->headers );
t( 'IP-spärr utan känd tidsstämpel: 900 sekunder', $resp->headers['Retry-After'] === '900' );
$GLOBALS['options']['_transient_timeout_mbp_pv_fail_' . md5( '192.0.2.50' )] = time() + 120;
mbp_partner_authenticate( new WP_REST_Request( [ 'authorization' => 'Bearer mbpk_good' ] ) );
$resp = mbp_partner_add_retry_after_header( new WP_REST_Response( [], 429 ) );
t( 'IP-spärr med känd tidsstämpel: återstående tid (cirka 120 s)', (int) ( $resp->headers['Retry-After'] ?? 0 ) >= 118 && (int) $resp->headers['Retry-After'] <= 120, $resp->headers );
unset( $GLOBALS['options']['_transient_timeout_mbp_pv_fail_' . md5( '192.0.2.50' )] );
$GLOBALS['transients'] = []; $_SERVER['REMOTE_ADDR'] = '198.51.100.9';
for ( $i = 0; $i < MBP_PARTNER_RATE_PER_MIN; $i++ ) mbp_partner_authenticate( new WP_REST_Request( [ 'authorization' => 'Bearer mbpk_good' ] ) );
$r = mbp_partner_authenticate( new WP_REST_Request( [ 'authorization' => 'Bearer mbpk_good' ] ) );
t( 'för många anrop per minut -> 429', $r instanceof WP_Error && $r->status() === 429 );
$resp = mbp_partner_add_retry_after_header( new WP_REST_Response( [ 'code' => 'rate_limited' ], 429 ) );
t( 'för många anrop per minut: Retry-After är hela sekunder 1 till 60 (resten av kalenderminuten)', isset( $resp->headers['Retry-After'] ) && ctype_digit( $resp->headers['Retry-After'] ) && (int) $resp->headers['Retry-After'] >= 1 && (int) $resp->headers['Retry-After'] <= 60, $resp->headers );
t( 'Retry-After sätts bara en gång (nästa svar påverkas inte)', ! isset( mbp_partner_add_retry_after_header( new WP_REST_Response( [], 429 ) )->headers['Retry-After'] ) );
mbp_partner_authenticate( new WP_REST_Request( [ 'authorization' => 'Bearer mbpk_good' ] ) );
$resp = mbp_partner_add_retry_after_header( new WP_REST_Response( [ 'ok' => true ], 200 ) );
t( 'inget Retry-After på andra statuskoder än 429, och flaggan nollställs', ! isset( $resp->headers['Retry-After'] ) && ! isset( $GLOBALS['mbp_partner_retry_after'] ) );
$GLOBALS['transients'] = [];
$_SERVER['REMOTE_ADDR'] = '198.51.100.9';
$resp = mbp_partner_add_retry_after_header( new WP_REST_Response( [ 'code' => 'invalid_api_key' ], 401 ) );
t( 'en 401 får aldrig Retry-After', ! isset( $resp->headers['Retry-After'] ) );

echo "Validering\n";
t( 'partner_order_id: giltiga', mbp_partner_valid_partner_order_id( 'PV-2026_11:0001.a' ) );
foreach ( [ '', str_repeat( 'a', 65 ), 'med mellanslag', 'åäö', 'a/b', 123, null ] as $b ) t( 'partner_order_id ogiltigt: ' . json_encode( $b ), ! mbp_partner_valid_partner_order_id( $b ) );
function mk_pnr( string $nine_digits_with_century ): string { // 12 siffror -> lägg till rätt Luhn-siffra
    $nine = substr( $nine_digits_with_century, 2 ); $sum = 0;
    for ( $i = 0; $i < 9; $i++ ) { $d = (int) $nine[ $i ]; if ( $i % 2 === 0 ) { $d *= 2; if ( $d > 9 ) $d -= 9; } $sum += $d; }
    return $nine_digits_with_century . ( ( 10 - $sum % 10 ) % 10 );
}
$ok_pnr = mk_pnr( '19900101123' );
t( 'Luhn-korrekt personnummer godtas: ' . $ok_pnr, mbp_partner_valid_pnr12( $ok_pnr ) );
t( 'fel kontrollsiffra avvisas', ! mbp_partner_valid_pnr12( substr( $ok_pnr, 0, 11 ) . ( ( (int) $ok_pnr[11] + 1 ) % 10 ) ) );
t( 'samordningsnummer (dag+60) godtas', mbp_partner_valid_pnr12( mk_pnr( '19900161123' ) ) );
t( 'omöjligt datum (31 feb) avvisas', ! mbp_partner_valid_pnr12( mk_pnr( '19900231123' ) ) );
t( 'framtida år avvisas', ! mbp_partner_valid_pnr12( mk_pnr( '29900101123' ) ) );
t( 'inte 12 siffror avvisas', ! mbp_partner_valid_pnr12( '1990010112' ) && ! mbp_partner_valid_pnr12( 'abc' ) );
foreach ( [ '0701234567', '+46 70-123 45 67', '070 123 45 67' ] as $ph ) t( "telefon ok: $ph", mbp_partner_clean_phone( $ph ) !== '' );
t( 'telefon rensas till siffror/+', mbp_partner_clean_phone( '+46 70-123 45 67' ) === '+46701234567' );
foreach ( [ '123', '', 'abcdefg', '46+701234567', '++46701234567', str_repeat( '1', 16 ), null ] as $ph ) t( 'telefon ogiltigt: ' . json_encode( $ph ), mbp_partner_clean_phone( $ph ) === '' );
$good_patient = [ 'first_name' => 'Anna', 'last_name' => 'Testsson', 'email' => 'anna@example.com', 'phone' => '0701234567', 'personnummer' => '19900101-' . substr( $ok_pnr, 8 ) ];
[ $c, $e ] = mbp_partner_validate_patient( $good_patient );
t( 'komplett patient godkänns', ! $e && $c['pnr12'] === $ok_pnr && $c['first_name'] === 'Anna', [ $c, $e ] );
[ $c, $e ] = mbp_partner_validate_patient( [ 'first_name' => '<b>Anna</b>', 'last_name' => 'T', 'email' => 'a@b.se', 'phone' => '0701234567', 'personnummer' => $ok_pnr ] );
t( 'taggar tas bort ur namn', ! $e && $c['first_name'] === 'Anna', [ $c, $e ] );
[ $c, $e ] = mbp_partner_validate_patient( [] );
t( 'tom patient: alla fem fält rapporteras', count( $e ) === 5, $e );
[ $c, $e ] = mbp_partner_validate_patient( 'text' );
t( 'patient som sträng avvisas', isset( $e['patient'] ) );
[ $c, $e ] = mbp_partner_validate_patient( [ 'first_name' => 'A', 'last_name' => 'B', 'email' => 'inte-mejl', 'phone' => '0701234567', 'personnummer' => $ok_pnr ] );
t( 'ogiltig e-post pekas ut', array_keys( $e ) === [ 'patient.email' ], $e );

[ $c, $e ] = mbp_partner_validate_patient( $good_patient );
t( 'utan mått: inga mått i resultatet, inga fel', ! isset( $c['height_cm'] ) && ! isset( $c['weight_kg'] ) && ! $e );
[ $c, $e ] = mbp_partner_validate_patient( $good_patient + [ 'height_cm' => 171, 'weight_kg' => 90.3 ] );
t( 'längd och vikt som tal godtas', ! $e && $c['height_cm'] === 171 && $c['weight_kg'] === 90.3, [ $c, $e ] );
[ $c, $e ] = mbp_partner_validate_patient( $good_patient + [ 'height_cm' => '171', 'weight_kg' => '90,3' ] );
t( 'text med komma godtas (90,3 blir 90.3)', ! $e && $c['height_cm'] === 171 && $c['weight_kg'] === 90.3, [ $c, $e ] );
[ $c, $e ] = mbp_partner_validate_patient( $good_patient + [ 'height_cm' => null, 'weight_kg' => '' ] );
t( 'null och tom text räknas som utelämnat', ! $e && ! isset( $c['height_cm'] ) && ! isset( $c['weight_kg'] ) );
foreach ( [ [ 'height_cm', 49 ], [ 'height_cm', 251 ], [ 'height_cm', 'lång' ], [ 'height_cm', true ], [ 'height_cm', [ 1 ] ], [ 'weight_kg', 9 ], [ 'weight_kg', 401 ], [ 'weight_kg', '1e2' ], [ 'weight_kg', '90,123' ], [ 'weight_kg', 'NaN' ] ] as [ $f, $v ] ) {
    [ $c, $e ] = mbp_partner_validate_patient( $good_patient + [ $f => $v ] );
    t( "ogiltigt $f " . json_encode( $v ) . ' pekas ut', array_keys( $e ) === [ "patient.$f" ] && ! isset( $c[ $f ] ), [ $c, $e ] );
}

echo "Paket\n";
$p1 = new WC_Product( 100, 'Obesitaspaket' ); $p1->meta = [ '_mbp_partner' => 'provitalia', '_mbp_partner_package_key' => 'obesitas', '_mbp_partner_patient_instruction' => 'Fastande 8 h.', '_mbp_package_tests' => '["GLU","HBA1C"]' ];
$p2 = new WC_Product( 101, 'Testosteronpaket' ); $p2->meta = [ '_mbp_partner' => 'provitalia', '_mbp_partner_package_key' => 'testosteron' ];
$p3 = new WC_Product( 102, 'Vanlig produkt' ); $p3->meta = [ '_mbp_partner_package_key' => 'obesitas2' ]; // inte partnerprodukt
$GLOBALS['products'] = [ $p1, $p2, $p3 ];
t( 'paket hittas på nyckel', mbp_partner_find_package( 'obesitas' ) === $p1 && mbp_partner_find_package( 'testosteron' ) === $p2 );
t( 'okänd nyckel ger null', mbp_partner_find_package( 'finns-inte' ) === null );
t( 'produkt utan partner=provitalia ger null trots nyckel', mbp_partner_find_package( 'obesitas2' ) === null );
t( 'ogiltigt nyckelformat ger null utan sökning', mbp_partner_find_package( 'Obesitas!' ) === null && mbp_partner_find_package( '' ) === null );
$GLOBALS['catalog_rows'] = [ [ 'kod' => 'GLU', 'namn' => 'Glukos', 'material' => 'P', 'kategori' => 'Metabolt', 'visningsnamn' => 'Blodsocker' ], [ 'kod' => 'HBA1C', 'namn' => 'HbA1c', 'material' => 'B', 'kategori' => 'Metabolt', 'visningsnamn' => '' ] ];
$tests = mbp_partner_package_tests( $p1 );
t( 'prover: kod, visningsnamn före namn, material, kategori', $tests[0] === [ 'code' => 'GLU', 'name' => 'Blodsocker', 'material' => 'P', 'category' => 'Metabolt' ] && $tests[1]['name'] === 'HbA1c', $tests );
t( 'paket utan provkoder ger tom lista', mbp_partner_package_tests( $p2 ) === [] );
$resp = mbp_partner_packages( new WP_REST_Request );
$pk = $resp->data['packages'];
t( 'GET packages listar båda partnerpaketen (inte vanliga produkter)', count( $pk ) === 2 && $pk[0]['package'] === 'obesitas' && $pk[1]['package'] === 'testosteron', $pk );
t( 'patientinstruktion följer med', $pk[0]['patient_instruction'] === 'Fastande 8 h.' && $pk[1]['patient_instruction'] === '' );
t( 'inget pris eller produkt-ID läcker i paketlistan', ! isset( $pk[0]['price'] ) && ! isset( $pk[0]['id'] ) && array_keys( $pk[0] ) === [ 'package', 'name', 'patient_instruction', 'tests' ], array_keys( $pk[0] ) );

echo "Skapa order\n";
$GLOBALS['mbp_partner_key'] = $good;
$body = [ 'partner_order_id' => 'PV-1001', 'package' => 'obesitas', 'patient' => $good_patient ];
$GLOBALS['events'] = [];
$res = mbp_partner_create_order( new WP_REST_Request( [], $body ) );
$o = $GLOBALS['orders'][0] ?? null;
t( 'skapar order, svar 201', $res instanceof WP_REST_Response && $res->status === 201 && $o !== null, $res );
t( 'svar: partner_order_id, status received, paket, duplicate=false', $res->data['partner_order_id'] === 'PV-1001' && $res->data['status'] === 'received' && $res->data['package'] === 'obesitas' && $res->data['duplicate'] === false, $res->data );
t( 'ordern skapas via provitalia_api', $GLOBALS['create_args']['created_via'] === 'provitalia_api' );
t( 'märkt provitalia, partner-id, paketnyckel, nyckel-id', $o->meta['_mbp_brand'] === 'provitalia' && $o->meta['_mbp_partner_order_id'] === 'PV-1001' && $o->meta['_mbp_partner_package_key'] === 'obesitas' && $o->meta['_mbp_partner_key_id'] === 5 );
$ev = $GLOBALS['events'];
t( 'märkningen sätts FÖRE statusbytet (annars slår mejlspärren inte till)', array_search( 'meta:_mbp_brand', $ev ) < array_search( 'status:processing', $ev ), $ev );
t( 'ordern sparas före statusbytet, och bytet är det sista som händer', array_search( 'save', $ev ) < array_search( 'status:processing', $ev ) && end( $ev ) === 'status:processing', $ev );
t( 'status blir processing, aldrig completed', $o->status === 'processing' && ! in_array( 'status:completed', $ev, true ) );
t( 'produkten läggs på ordern', $o->product === $p1 );
t( 'patientens uppgifter på faktureringsadressen', $o->billing['first_name'] === 'Anna' && $o->billing['email'] === 'anna@example.com' && $o->billing['phone'] === '0701234567' && $o->billing['country'] === 'SE', $o->billing );
$dec = base64_decode( $o->meta['_mbp_pnr_enc'] );
$nonce = substr( $dec, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
t( 'personnumret är krypterat och går att dekryptera', sodium_crypto_secretbox_open( substr( $dec, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $nonce, str_repeat( 'k', 32 ) ) === $ok_pnr );
t( 'maskat personnummer sparas utan sista fyra', $o->meta['_mbp_pnr_masked'] === substr( $ok_pnr, 0, 8 ) . '-****' );
t( 'klartext-personnummer finns inte i någon meta', ! array_filter( $o->meta, fn( $v ) => is_string( $v ) && strpos( $v, $ok_pnr ) !== false ) );
t( 'låset tas och släpps', $wpdb->log && in_array( 'GET_LOCK', $wpdb->log, true ) && in_array( 'RELEASE_LOCK', $wpdb->log, true ) );

echo "Skapa order med längd och vikt\n";
$nord = count( $GLOBALS['orders'] );
$resb = mbp_partner_create_order( new WP_REST_Request( [], [ 'partner_order_id' => 'PV-1002', 'package' => 'obesitas', 'patient' => $good_patient + [ 'height_cm' => 171, 'weight_kg' => '90,3' ] ] ) );
$ob = $GLOBALS['orders'][ $nord ] ?? null;
t( 'order med mått skapas (201)', $resb instanceof WP_REST_Response && $resb->status === 201 && $ob !== null, $resb );
$bdec = base64_decode( (string) ( $ob->meta['_mbp_pv_body_enc'] ?? '' ) );
$bplain = sodium_crypto_secretbox_open( substr( $bdec, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $bdec, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), str_repeat( 'k', 32 ) );
t( 'måtten är krypterade och går att dekryptera', is_string( $bplain ) && json_decode( $bplain, true ) === [ 'height_cm' => 171, 'weight_kg' => 90.3 ], $bplain );
t( 'måtten finns inte i klartext i någon meta eller i svaret', ! array_filter( $ob->meta, fn( $v ) => is_string( $v ) && strpos( $v, '90.3' ) !== false ) && strpos( json_encode( $resb->data ), '90.3' ) === false && strpos( json_encode( $resb->data ), '171' ) === false );
t( 'order utan mått får ingen mått-meta', ! isset( $GLOBALS['orders'][0]->meta['_mbp_pv_body_enc'] ) );
array_pop( $GLOBALS['orders'] ); $GLOBALS['create_calls']--;

echo "Idempotens\n";
$res2 = mbp_partner_create_order( new WP_REST_Request( [], $body ) );
t( 'samma partner_order_id igen: 200 och duplicate=true, ingen ny order', $res2->status === 200 && $res2->data['duplicate'] === true && $GLOBALS['create_calls'] === 1, [ $res2, $GLOBALS['create_calls'] ] );
t( 'samma ordernummer i båda svaren', $res2->data['order_number'] === $res->data['order_number'] );
$res3 = mbp_partner_create_order( new WP_REST_Request( [], [ 'package' => 'testosteron' ] + $body ) );
t( 'samma partner_order_id men annat paket: 409', $res3 instanceof WP_Error && $res3->status() === 409 && $GLOBALS['create_calls'] === 1 );
$pnr_mismatch = $body; $pnr_mismatch['partner_order_id'] = 'PV-1002';
$res4 = mbp_partner_create_order( new WP_REST_Request( [], $pnr_mismatch ) );
t( 'nytt partner_order_id skapar ny order', $res4->status === 201 && $GLOBALS['create_calls'] === 2 );
t( 'låset släpps även vid dubblett/konflikt', count( array_keys( $wpdb->log, 'GET_LOCK' ) ) === count( array_keys( $wpdb->log, 'RELEASE_LOCK' ) ) );
$other = new WC_Order( 900 ); $other->meta = [ '_mbp_partner_order_id' => 'PV-9' ]; // utan provitalia-märkning
$GLOBALS['orders'][] = $other;
t( 'order utan provitalia-märkning räknas inte som dubblett', mbp_partner_find_order( 'PV-9' ) === null );

echo "Raderad avbruten order (gravsten)\n";
$GLOBALS['options']['mbp_pv_tombstones'] = [ 'PV-7000' => [ 'package' => 'obesitas', 'created_at' => '2026-12-01T10:00:00+00:00', 'cancelled_at' => '2026-12-02T10:00:00+00:00', 'deleted_at' => '2026-12-03T10:00:00+00:00' ] ];
$n = $GLOBALS['create_calls'];
$r = mbp_partner_create_order( new WP_REST_Request( [], [ 'partner_order_id' => 'PV-7000' ] + $body ) );
t( 'samma partner_order_id som en raderad avbruten order nekas (409 order_cancelled), ingen ny order', $r instanceof WP_Error && $r->status() === 409 && $r->code === 'order_cancelled' && $GLOBALS['create_calls'] === $n, $r );
t( 'låset släpps även då', count( array_keys( $wpdb->log, 'GET_LOCK' ) ) === count( array_keys( $wpdb->log, 'RELEASE_LOCK' ) ) );
$g = mbp_partner_get_order( new WP_REST_Request( [], [], [ 'partner_order_id' => 'PV-7000' ] ) );
t( 'GET på raderad avbruten order: 200 cancelled (inte 404)', $g instanceof WP_REST_Response && $g->data['status'] === 'cancelled' && $g->data['deleted'] === true, $g );
$g = mbp_partner_get_order( new WP_REST_Request( [], [], [ 'partner_order_id' => 'PV-8888' ] ) );
t( 'okänt id ger fortfarande 404', $g instanceof WP_Error && $g->status() === 404 );
unset( $GLOBALS['options']['mbp_pv_tombstones'] );

echo "Felhantering\n";
$n = $GLOBALS['create_calls'];
$r = mbp_partner_create_order( new WP_REST_Request( [], [] ) );
t( 'tom body: 422 med alla fel, ingen order', $r instanceof WP_Error && $r->status() === 422 && isset( $r->data['errors']['partner_order_id'], $r->data['errors']['package'], $r->data['errors']['patient'] ) && $GLOBALS['create_calls'] === $n, $r );
$r = mbp_partner_create_order( new WP_REST_Request( [], [ 'package' => 'finns-inte' ] + $body ) );
t( 'okänt paket: 422 unknown_package', $r instanceof WP_Error && $r->code === 'unknown_package' && $r->status() === 422 && $GLOBALS['create_calls'] === $n );
$badpnr = $body; $badpnr['partner_order_id'] = 'PV-3'; $badpnr['patient']['personnummer'] = '19900101-0000';
$r = mbp_partner_create_order( new WP_REST_Request( [], $badpnr ) );
t( 'ogiltigt personnummer: 422, ingen order', $r instanceof WP_Error && isset( $r->data['errors']['patient.personnummer'] ) && $GLOBALS['create_calls'] === $n );
$r = mbp_partner_create_order( new WP_REST_Request( [], [ 'partner_order_id' => [ 'x' ], 'package' => [ 'y' ], 'patient' => 5 ] ) );
t( 'fel typer (array/tal) kraschar inte', $r instanceof WP_Error && $r->status() === 422 );
t( 'valideringsfelet avslöjar inte personnumret', strpos( json_encode( $r ), $ok_pnr ) === false );

echo "Status\n";
$o2 = $GLOBALS['orders'][0];
t( 'GET order: hittar på partner_order_id', mbp_partner_get_order( new WP_REST_Request( [], [], [ 'partner_order_id' => 'PV-1001' ] ) )->data['order_number'] === $o2->get_order_number() );
$nf = mbp_partner_get_order( new WP_REST_Request( [], [], [ 'partner_order_id' => 'PV-nope' ] ) );
t( 'okänd order: 404', $nf instanceof WP_Error && $nf->status() === 404 );
$o2->status = 'cancelled';
t( 'avbruten order visas som cancelled', mbp_partner_order_view( $o2 )['status'] === 'cancelled' );
t( 'orderns vy innehåller inga patientuppgifter', ! array_diff( array_keys( mbp_partner_order_view( $o2 ) ), [ 'partner_order_id', 'order_number', 'package', 'status', 'created_at' ] ) );

echo "Nyckelhantering (ägare)\n";
$GLOBALS['wpdb']->keys = [];
$wpdb->keys['WHERE id = 5'] = [ 'id' => 5, 'partner' => 'provitalia', 'label' => 'x', 'key_prefix' => 'mbpk_ab12', 'key_hash' => 'h', 'ip_allowlist' => '', 'created_at' => '2026-11-05 10:00:00', 'created_by' => 1, 'last_used_at' => null, 'last_used_ip' => null, 'revoked_at' => null ];
$wpdb->log = [];
$r = mbp_partner_keys_create( new WP_REST_Request( [], [ 'label' => ' Provitalia prod ', 'ip_allowlist' => '203.0.113.5 198.51.100.0/24' ] ) );
t( 'skapa nyckel returnerar hela nyckeln en gång', $r instanceof WP_REST_Response && preg_match( '/^mbpk_[a-f0-9]{48}$/', $r->data['key'] ), $r );
$ins = array_values( array_filter( $wpdb->log, fn( $l ) => is_array( $l ) && $l[0] === 'insert' ) )[0][1];
t( 'bara hashen lagras, inte nyckeln', $ins['key_hash'] === mbp_partner_hash_key( $r->data['key'] ) && ! in_array( $r->data['key'], $ins, true ) );
t( 'prefix, beteckning, IP-lista och skapare sparas', $ins['key_prefix'] === substr( $r->data['key'], 0, 9 ) && $ins['label'] === 'Provitalia prod' && $ins['ip_allowlist'] === "203.0.113.5\n198.51.100.0/24" && $ins['created_by'] === 1, $ins );
t( 'listvyn innehåller varken hash eller hela nyckeln', ! isset( $r->data['record']['key_hash'] ) && ! isset( $r->data['record']['key'] ) );
$r = mbp_partner_keys_create( new WP_REST_Request( [], [ 'label' => '' ] ) );
t( 'tom beteckning avvisas', $r instanceof WP_Error && $r->status() === 400 );
$r = mbp_partner_keys_create( new WP_REST_Request( [], [ 'label' => 'x', 'ip_allowlist' => '300.1.1.1' ] ) );
t( 'ogiltig IP avvisas', $r instanceof WP_Error && $r->status() === 400 );
$r = mbp_partner_keys_revoke( new WP_REST_Request( [], [], [ 'id' => 5 ] ) );
t( 'spärra sätter revoked_at och active=false', $r->data['active'] === false && $r->data['revoked_at'] !== null, $r );
$r = mbp_partner_keys_revoke( new WP_REST_Request( [], [], [ 'id' => 99 ] ) );
t( 'spärra okänd nyckel: 404', $r instanceof WP_Error && $r->status() === 404 );
$routes = $GLOBALS['routes'] ?? [];
mbp_portal_register_partner_routes();
t( 'filtret är registrerat på rest_post_dispatch', ! empty( $GLOBALS['filters']['rest_post_dispatch'] ) );
$r = $GLOBALS['routes'];
t( 'alla /partner/-rutter kräver nyckel-autentisering', $r['/partner/packages']['permission_callback'] === 'mbp_partner_authenticate' && $r['/partner/orders']['permission_callback'] === 'mbp_partner_authenticate' );
t( 'nyckelhantering kräver ägarrollen', $r['/partner-keys'][0]['permission_callback'] === 'mbp_portal_agare_required' && $r['/partner-keys'][1]['permission_callback'] === 'mbp_portal_agare_required' && $r['/partner-keys/(?P<id>\d+)']['permission_callback'] === 'mbp_portal_agare_required' && $r['/partner-keys/(?P<id>\d+)/revoke']['permission_callback'] === 'mbp_portal_agare_required' );

echo "\nResultat: $pass ok, $fail fel\n";
exit( $fail ? 1 : 0 );

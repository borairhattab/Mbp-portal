<?php
/* PHP-tester för telefonkön (includes/phone-queue.php), utan WordPress men med riktig SQL (SQLite):
 *   php tests/telefonko/test_queue.php <sökväg till wordpress-plugin/mbp-portal-api> */
define( 'ABSPATH', '/fake/wp/' ); define( 'HOUR_IN_SECONDS', 3600 ); define( 'MINUTE_IN_SECONDS', 60 ); define( 'ARRAY_A', 'ARRAY_A' );
$P = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' ) . '/';
define( 'MBP_PORTAL_DIR', $P );
$GLOBALS['opt'] = [ 'mbp_pq_db_v' => '3', 'mbp_pq_mode' => 'queue', 'mbp_tel_forward_number' => '+46700000009' ];
$GLOBALS['tr'] = []; $GLOBALS['elks'] = []; $GLOBALS['elks_fail'] = false; $GLOBALS['apply'] = []; $GLOBALS['apply_fail'] = false;
function get_option( $k, $d = false ) { return $GLOBALS['opt'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opt'][ $k ] = $v; return true; }
function get_transient( $k ) { return $GLOBALS['tr'][ $k ] ?? false; }
function set_transient( $k, $v, $e = 0 ) { $GLOBALS['tr'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['tr'][ $k ] ); return true; }
function add_action() {}
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function rest_url( $p ) { return 'https://example.test/wp-json/' . $p; }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function plugins_url( $p, $f ) { return 'https://example.test/wp-content/plugins/mbp-portal-api/' . $p; }
function add_query_arg( $k, $v = null, $u = null ) { if ( is_array( $k ) ) { $q = $k; $url = $v; } else { $q = [ $k => $v ]; $url = $u; } return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . http_build_query( $q ); }
function rest_ensure_response( $d ) { return $d; }
function register_rest_route() {}
function nocache_headers() {}
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_generate_password( $n = 12, $s = true, $e = false ) { return substr( bin2hex( random_bytes( $n ) ), 0, $n ); }
function mbp_portal_encrypt_message( $s ) { return 'enc:' . base64_encode( $s ); }
function mbp_portal_decrypt_message( $s ) { return str_starts_with( (string) $s, 'enc:' ) ? base64_decode( substr( $s, 4 ) ) : null; }
function mbp_tel_webhook_token() { return 'tok'; }
function mbp_tel_check_token( WP_REST_Request $r ) { return $r->get_param( 'token' ) === 'tok'; }
function mbp_tel_normalize( string $raw, bool $f = false ) { $p = preg_replace( '/[\s\-]/', '', $raw ); if ( preg_match( '/^0[1-9]\d{7,8}$/', $p ) ) $p = '+46' . substr( $p, 1 ); return preg_match( '/^\+46\d{8,9}$/', $p ) ? $p : null; }
function mbp_tel_number() { return '+46700000001'; }
function mbp_tel_sms_sender() { return 'NiptOnline'; }
function mbp_tel_creds() { return [ 'u', 'p' ]; }
function mbp_tel_forwarding_state() { return [ 'enabled' => true, 'number' => (string) get_option( 'mbp_tel_forward_number', '' ) ]; }
function mbp_tel_direct_voice_json() { $f = mbp_tel_forwarding_state(); return $f['number'] !== '' ? wp_json_encode( [ 'connect' => $f['number'] ] ) : wp_json_encode( [ 'hangup' => 'reject' ] ); }
function mbp_tel_apply_number_config( $w = 'all' ) { $GLOBALS['apply'][] = [ $w, mbp_pq_mode() ]; return $GLOBALS['apply_fail'] ? new WP_Error( 'x', '46elks nekar' ) : true; }
function mbp_tel_elks( $m, $p, $b = [] ) { $GLOBALS['elks'][] = [ $m, $p, $b ]; return $GLOBALS['elks_fail'] ? new WP_Error( 'elks', 'nere' ) : [ 'id' => 'e' ]; }
class WC_Order_Refund {}
class FakeDate { function __construct( private int $t ) {} function getTimestamp() { return $this->t; } }
class FakeOrder {
    function __construct( public int $id, public string $brand, public string $first, public string $bill, public string $ship, public string $created, public bool $deleted = false ) {}
    function get_id() { return $this->id; } function get_order_number() { return (string) ( 3000 + $this->id ); }
    function get_meta( $k ) { return $k === '_mbp_brand' ? $this->brand : ( $k === '_mbp_pv_data_deleted_at' && $this->deleted ? '2026-12-01' : '' ); }
    function get_billing_phone() { return $this->bill; } function get_shipping_phone() { return $this->ship; }
    function get_billing_first_name() { return $this->first; } function get_date_created() { return new FakeDate( strtotime( $this->created ) ); }
}
$GLOBALS['orders'] = [
    501 => new FakeOrder( 501, 'niptonline', 'Anna', '070-725 25 17', '', '2026-12-01' ),
    502 => new FakeOrder( 502, 'niptonline', 'Anna', '', '+46707252517', '2026-12-10' ),
    503 => new FakeOrder( 503, 'minablodprover', 'Bo', '0701112233', '', '2026-12-05' ),
    504 => new FakeOrder( 504, 'niptonline', 'Cia', '0709998877', '', '2026-12-05', true ),
    505 => new FakeOrder( 505, 'niptonline', 'Åsa', '073 123 45 67', '', '2026-12-06' ),
];
function wc_get_order( $id ) { if ( $id === 999 ) throw new RuntimeException( 'WooCommerce nere' ); return $GLOBALS['orders'][ $id ] ?? false; }
function mbp_tel_sms_first_name( string $raw ): string { return trim( preg_replace( '/[^\p{L} \-]/u', '', $raw ) ); }
class WP_Error { function __construct( public $code = '', public $message = '', public $data = [] ) {} function get_error_message() { return $this->message; } function get_error_code() { return $this->code; } }
class WP_REST_Request { function __construct( public array $p = [] ) {} function get_param( $k ) { return $this->p[ $k ] ?? null; } function has_param( $k ) { return isset( $this->p[ $k ] ); } }

class FakeWpdb {
    public string $prefix = 'wp_'; public string $postmeta = 'wp_postmeta'; public int $insert_id = 0; public PDO $pdo;
    function __construct() {
        $this->pdo = new PDO( 'sqlite::memory:' );
        $this->pdo->exec( "CREATE TABLE wp_mbp_portal_phone_queue (id INTEGER PRIMARY KEY AUTOINCREMENT, callid TEXT UNIQUE, token_hash TEXT, token_enc TEXT, from_hash TEXT, number_enc TEXT, status TEXT, created_at TEXT, last_step TEXT, callback_at TEXT, rung_at TEXT, order_enc TEXT, recalled_at TEXT)" );
        $this->pdo->exec( "CREATE TABLE wp_postmeta (meta_id INTEGER PRIMARY KEY AUTOINCREMENT, post_id INT, meta_key TEXT, meta_value TEXT)" );
        @$this->pdo->sqliteCreateFunction( 'pq_right', fn( $s, $n ) => substr( (string) $s, -(int) $n ) );   // SQLite har inte RIGHT() (reserverat ord); MySQL har det
    }
    function prepare( $sql, ...$args ) {
        if ( count( $args ) === 1 && is_array( $args[0] ) ) $args = $args[0];
        $i = 0;
        return preg_replace_callback( '/%[sd]/', function ( $m ) use ( &$i, $args ) { $v = $args[ $i++ ]; return $m[0] === '%d' ? (string) (int) $v : $this->pdo->quote( (string) $v ); }, $sql );
    }
    function get_row( $sql, $o = null ) { $r = $this->pdo->query( $sql )->fetch( PDO::FETCH_ASSOC ); return $r ?: null; }
    function get_col( $sql ) { return $this->pdo->query( str_replace( 'RIGHT(', 'pq_right(', $sql ) )->fetchAll( PDO::FETCH_COLUMN ); }
    function get_var( $sql ) { $r = $this->pdo->query( $sql )->fetch( PDO::FETCH_NUM ); return $r ? $r[0] : null; }
    function get_results( $sql, $o = null ) { return $this->pdo->query( $sql )->fetchAll( PDO::FETCH_ASSOC ); }
    function query( $sql ) { return $this->pdo->exec( $sql ); }
    function insert( $t, $d ) { $c = implode( ',', array_keys( $d ) ); $v = implode( ',', array_map( fn( $x ) => $x === null ? 'NULL' : $this->pdo->quote( (string) $x ), $d ) ); $ok = $this->pdo->exec( "INSERT INTO $t ($c) VALUES ($v)" ); $this->insert_id = (int) $this->pdo->lastInsertId(); return $ok; }
    function update( $t, $d, $w ) { $s = implode( ',', array_map( fn( $k, $x ) => "$k=" . $this->pdo->quote( (string) $x ), array_keys( $d ), $d ) ); $c = implode( ' AND ', array_map( fn( $k, $x ) => "$k=" . $this->pdo->quote( (string) $x ), array_keys( $w ), $w ) ); return $this->pdo->exec( "UPDATE $t SET $s WHERE $c" ); }
    function delete( $t, $w ) { $c = implode( ' AND ', array_map( fn( $k, $x ) => "$k=" . $this->pdo->quote( (string) $x ), array_keys( $w ), $w ) ); return $this->pdo->exec( "DELETE FROM $t WHERE $c" ); }
}
$wpdb = new FakeWpdb();
require $P . 'includes/phone-queue.php';

$fail = 0;
function check( $name, $cond ) { global $fail; echo ( $cond ? '  ok   ' : '  FAIL ' ) . $name . "\n"; if ( ! $cond ) $fail++; }
function call( string $callid, string $from = '+46700001234', array $x = [] ) { return mbp_pq_voice( new WP_REST_Request( $x + [ 'token' => 'tok', 'callid' => $callid, 'from' => $from ] ) ); }
function step( string $callid, array $x = [] ) { return mbp_pq_step( new WP_REST_Request( $x + [ 'token' => 'tok', 'callid' => $callid ] ) ); }
function rows() { global $wpdb; return $wpdb->get_results( 'SELECT * FROM wp_mbp_portal_phone_queue ORDER BY id' ); }
function row( $callid ) { return mbp_pq_row_by( 'callid', $callid ); }
function age( $callid, int $secs, string $col = 'last_step' ) { global $wpdb; $wpdb->query( "UPDATE wp_mbp_portal_phone_queue SET $col='" . gmdate( 'Y-m-d H:i:s', time() - $secs ) . "' WHERE callid='$callid'" ); }
function sms_count() { return count( array_filter( $GLOBALS['elks'], fn( $e ) => $e[1] === '/sms' ) ); }
function last_sms() { $s = array_values( array_filter( $GLOBALS['elks'], fn( $e ) => $e[1] === '/sms' ) ); return $s ? end( $s )[2]['message'] : ''; }
function reset_all() { global $wpdb; $wpdb->query( 'DELETE FROM wp_mbp_portal_phone_queue' ); $GLOBALS['elks'] = []; $GLOBALS['tr'] = []; $GLOBALS['opt']['mbp_pq_mode'] = 'queue'; $GLOBALS['opt']['mbp_pq_settings'] = []; }
$hangup = [ 'hangup' => 'reject' ];

echo "-- Platsnummer som sägs\n";
check( 'plats 1 hör 7, 2–3 hör 9, 4+ hör flera', [ mbp_pq_bucket( 1 ), mbp_pq_bucket( 2 ), mbp_pq_bucket( 3 ), mbp_pq_bucket( 4 ), mbp_pq_bucket( 20 ) ] === [ '7', '9', '9', 'flera', 'flera' ] );

echo "-- Skydd och läge\n";
check( 'fel token: hangup, ingen rad', call( 'x', '+46700001234', [ 'token' => 'nej' ] ) === $hangup && count( rows() ) === 0 );
$GLOBALS['opt']['mbp_pq_mode'] = 'direct';
check( 'läge Direkt: vidarekoppling som förut, ingen rad', call( 'a1' ) === [ 'connect' => '+46700000009' ] && count( rows() ) === 0 );
$GLOBALS['opt']['mbp_pq_mode'] = 'queue';

echo "-- Nytt samtal\n";
$a = call( 'a1' );
check( 'första kunden hör klippet forsta-7, valfri knapp avbryter', $a['skippable'] === true && str_contains( $a['play'], 'forsta-7' ) && str_contains( $a['next'], 'phone-queue/step' ) && str_contains( $a['next'], 'e=w' ) );
check( 'en rad och ett SMS till ägarens mobil med länk', count( rows() ) === 1 && sms_count() === 1 && $GLOBALS['elks'][0][2]['to'] === '+46700000009' && preg_match( '#https://example\.test/\?mbpq=[A-Za-z0-9]{32}#', last_sms() ) );
check( 'numret sparas krypterat, token som hash', ! str_contains( json_encode( rows() ), '700001234' ) && ! str_contains( json_encode( rows() ), 'mbpq' ) );
call( 'a1' );
check( 'samma callid igen (46elks försöker om): ingen ny rad/SMS', count( rows() ) === 1 && sms_count() === 1 );
call( 'a2', '+46700001234' );
check( 'samma nummer igen medan det väntar: platsen behålls (ingen ny rad/SMS)', count( rows() ) === 1 && sms_count() === 1 && row( 'a2' ) !== null && row( 'a1' ) === null );
$b = call( 'b1', '+46700005555' );
check( 'andra kunden hör 9 (verklig plats 2)', str_contains( $b['play'], 'forsta-9' ) );
$c = call( 'c1', '+46700006666' ); $d = call( 'd1', '+46700007777' );
check( 'tredje hör 9, fjärde "flera"', str_contains( $c['play'], 'forsta-9' ) && str_contains( $d['play'], 'forsta-flera' ) );
check( 'ett SMS per ny kund', sms_count() === 4 );

echo "-- Väntecykel\n";
age( 'a2', 20 );
$s = step( 'a2', [ 'e' => 'w', 'n' => 1, 'result' => 'ok' ] );
check( 'efter klippet: kort upprepning igen-7, nästa steg räknar upp', str_contains( $s['play'], 'igen-7' ) && str_contains( $s['next'], 'n=2' ) );
check( 'okänt samtal i step: hangup', step( 'finns-inte', [ 'e' => 'w' ] ) === $hangup );

echo "-- Knapp = ring upp mig\n";
$GLOBALS['elks'] = [];
$s = step( 'b1', [ 'e' => 'w', 'n' => 1, 'result' => 'failed', 'why' => 'skipped' ] );
check( 'bekräftelse, sedan lägg på', str_contains( $s['play'], 'bekraftelse' ) && $s['skippable'] === false && $s['next'] === $hangup );
check( 'raden blir callback, SMS med numret och länk', row( 'b1' )['status'] === 'callback' && sms_count() === 1 && str_contains( last_sms(), '+46700005555' ) && str_contains( last_sms(), '?mbpq=' ) );
step( 'b1', [ 'e' => 'w', 'n' => 2, 'result' => 'failed', 'why' => 'skipped' ] );
check( 'ett tryck till ger inget nytt SMS', sms_count() === 1 );
check( 'kunden som ligger i uppringningslistan räknas inte i köplatsen (c får plats 2)', mbp_pq_position( row( 'c1' ) ) === 2 );
$GLOBALS['elks'] = [];
$x = call( 'b2', '+46700005555' );
check( 'ringer igen efter begärd uppringning: samtalet börjar om från början (kö, inte bekräftelse)', str_contains( $x['play'], 'forsta-' ) && $x['skippable'] === true && row( 'b2' )['status'] === 'waiting' );
check( 'begäran ligger kvar som callback och är markerad "ringde in igen"', row( 'b1' )['status'] === 'callback' && ! empty( row( 'b1' )['recalled_at'] ) && ! empty( row( 'b1' )['number_enc'] ) );
check( 'SMS till ägaren säger att uppringningen ligger kvar', sms_count() === 1 && str_contains( last_sms(), 'väntar igen' ) );
$out = mbp_pq_row_out( row( 'b1' ), [ hash( 'sha256', '+46700005555' ) => true ] );
check( 'portalen får recalledSeconds och reCalling=true medan personen väntar', $out['recalledSeconds'] !== null && $out['reCalling'] === true && $out['number'] === '+46700005555' );
$out = mbp_pq_row_out( row( 'b1' ), [] );
check( 'reCalling=false när personen lagt på igen', $out['recalledSeconds'] !== null && $out['reCalling'] === false );
check( 'en vanlig begäran har inga recalled-fält', mbp_pq_row_out( array_merge( row( 'b1' ), [ 'recalled_at' => null ] ) )['recalledSeconds'] === null );
$GLOBALS['elks'] = [];
$b2id = row( 'b2' )['id'];
$x = call( 'b3', '+46700005555' );
check( 'tredje samtalet medan b2 väntar: samma rad (ingen dubblett), börjar om', $x['skippable'] === true && row( 'b3' )['id'] === $b2id && row( 'b2' ) === null && row( 'b3' )['status'] === 'waiting' && sms_count() === 0 );
$s = step( 'b3', [ 'e' => 'w', 'n' => 1, 'result' => 'failed', 'why' => 'skipped' ] );
check( 'trycker 1 igen: bekräftelse, nya raden blir begäran (länken i väntar-SMS:et gäller), gamla ersätts', str_contains( $s['play'], 'bekraftelse' ) && row( 'b3' )['status'] === 'callback' && row( 'b1' ) === null && empty( row( 'b3' )['recalled_at'] ) );
check( 'ägaren får SMS med numret och en länk som går att öppna', sms_count() === 1 && str_contains( last_sms(), '+46700005555' ) && preg_match( '/\\?mbpq=([A-Za-z0-9]{32})/', last_sms(), $mm ) === 1 && mbp_pq_row_by( 'token_hash', hash( 'sha256', $mm[1] ) )['callid'] === 'b3' );
check( 'länken från väntar-SMS:et (b2/b3-raden) finns kvar', row( 'b3' ) !== null && mbp_pq_token_of( row( 'b3' ) ) === $mm[1] );
$n = 0; foreach ( rows() as $r ) if ( $r['from_hash'] === hash( 'sha256', '+46700005555' ) ) $n++;
check( 'bara en rad för numret', $n === 1 );
$GLOBALS['elks'] = [];
$GLOBALS['opt']['mbp_tel_forward_number'] = '+46700000009';
[ $ok ] = mbp_pq_do_action( row( 'b3' ), 'ring' );
check( 'manuell uppringning fungerar fortfarande för begäran som ringt in igen', $ok === true && row( 'b3' )['status'] === 'calling' );
$GLOBALS['elks'] = [];
call( 'b4', '+46700005555' );
check( 'ringer igen medan uppringning pågår: ny kö-rad, begäran (calling) ligger kvar och markeras', row( 'b4' )['status'] === 'waiting' && row( 'b3' )['status'] === 'calling' && ! empty( row( 'b3' )['recalled_at'] ) );
mbp_pq_delete( (int) row( 'b4' )['id'] );

echo "-- Dolt nummer\n";
$h = call( 'h1', 'hidden' ); $GLOBALS['elks'] = [];
check( 'dolt nummer får vänta i kön', $h['skippable'] === true && row( 'h1' )['number_enc'] === null );
$s = step( 'h1', [ 'e' => 'w', 'n' => 1, 'result' => 'failed', 'why' => 'skipped' ] );
check( 'tryck: ej-uppringning, tillbaka till kön, inget SMS', str_contains( $s['play'], 'ej-uppringning' ) && str_contains( $s['next'], 'e=w' ) && row( 'h1' )['status'] === 'waiting' && sms_count() === 0 );
mbp_pq_delete( (int) row( 'h1' )['id'] );

echo "-- Koppla till mig\n";
reset_all();
call( 'k1' ); $k = row( 'k1' ); $GLOBALS['elks'] = [];
[ $ok, $msg ] = mbp_pq_do_action( $k, 'connect' );
check( 'koppla: begäran noteras', $ok && row( 'k1' )['status'] === 'connect_req' );
[ $ok2 ] = mbp_pq_do_action( row( 'k1' ), 'connect' );
check( 'dubbelklick ger ingen ny begäran', ! $ok2 );
$s = step( 'k1', [ 'e' => 'w', 'n' => 1, 'result' => 'ok' ] );
check( 'nästa steg: connect till ägarens mobil, timeout 20 s, tillbaka hit efteråt', $s['connect'] === '+46700000009' && $s['timeout'] === 20 && str_contains( $s['next'], 'e=c' ) && row( 'k1' )['status'] === 'connecting' );
$s = step( 'k1', [ 'e' => 'c', 'n' => 1, 'result' => 'busy' ] );
check( 'avvisat/busy: tillbaka i kön på samma plats', row( 'k1' )['status'] === 'waiting' && isset( $s['play'] ) && mbp_pq_position( row( 'k1' ) ) === 1 );
mbp_pq_do_action( row( 'k1' ), 'connect' ); step( 'k1', [ 'e' => 'w', 'n' => 2 ] );
$s = step( 'k1', [ 'e' => 'c', 'n' => 2, 'result' => 'success' ] );
check( 'samtalet togs och är slut: raden raderas, lägg på', $s === $hangup && row( 'k1' ) === null );
call( 'k2', '+46700002222' ); age( 'k2', 300 );
[ $ok ] = mbp_pq_do_action( row( 'k2' ), 'connect' );
check( 'koppla till någon som lagt på nekas', ! $ok && row( 'k2' )['status'] === 'waiting' );
call( 'k3', '+46700003333' );
$s = step( 'k3', [ 'e' => 'w', 'n' => 1 ] ); mbp_pq_do_action( row( 'k3' ), 'connect' );
$s = step( 'k3', [ 'e' => 'w', 'n' => 2, 'why' => 'skipped', 'result' => 'failed' ] );
check( 'koppla + knapp samtidigt: kopplingen vinner, ingen uppringning', isset( $s['connect'] ) && row( 'k3' )['status'] === 'connecting' );

echo "-- Maxtid, SMS-spärr, snabb slinga\n";
reset_all();
call( 'm1' ); age( 'm1', 31 * 60, 'created_at' ); age( 'm1', 30 );
$s = step( 'm1', [ 'e' => 'w', 'n' => 4 ] );
check( 'efter 30 min: maxtid-meddelandet', str_contains( $s['play'], 'maxtid' ) && str_contains( $s['next'], 'e=m' ) );
$s2 = step( 'm1', [ 'e' => 'm', 'n' => 4, 'why' => 'noinput' ] );
check( 'inget tryck efter maxtid: raden raderas, lägg på', $s2 === $hangup && row( 'm1' ) === null );
call( 'm2' ); age( 'm2', 31 * 60, 'created_at' ); $GLOBALS['elks'] = [];
$s = step( 'm2', [ 'e' => 'm', 'n' => 4, 'why' => 'skipped', 'result' => 'failed' ] );
check( 'tryck efter maxtid: uppringning begärd', row( 'm2' )['status'] === 'callback' && sms_count() === 1 );
reset_all(); $GLOBALS['opt']['mbp_pq_settings'] = [ 'smsPerHour' => 2 ];
call( 's1', '+46700000011' ); call( 's2', '+46700000012' ); call( 's3', '+46700000013' );
check( 'SMS-spärr: bara 2 signal/timme, tredje kunden köas ändå', sms_count() === 2 && count( rows() ) === 3 );
reset_all(); call( 'f1' ); $s = null;
for ( $i = 1; $i <= 7; $i++ ) { $s = step( 'f1', [ 'e' => 'w', 'n' => $i, 'result' => 'ok' ] ); if ( $s === $hangup ) break; }
check( 'snabb slinga (klipp som inte spelas) avslutas efter några steg', $s === $hangup && $i <= 6 );

echo "-- Fel hos 46elks\n";
reset_all(); $GLOBALS['elks_fail'] = true;
$a = call( 'e1' );
check( 'SMS misslyckas: kunden köas ändå', isset( $a['play'] ) && count( rows() ) === 1 );
$GLOBALS['elks_fail'] = false;

echo "-- Ring upp (återuppringning)\n";
reset_all(); call( 'r1', '+46700008888' ); step( 'r1', [ 'e' => 'w', 'n' => 1, 'why' => 'skipped', 'result' => 'failed' ] ); $GLOBALS['elks'] = [];
[ $ok, $msg ] = mbp_pq_do_action( row( 'r1' ), 'ring' );
$calls = array_values( array_filter( $GLOBALS['elks'], fn( $e ) => $e[1] === '/calls' ) );
check( 'ring upp: 46elks ringer ägarens mobil och kopplar kunden, tjänstenumret som avsändare', $ok && count( $calls ) === 1 && $calls[0][2]['to'] === '+46700000009' && $calls[0][2]['from'] === '+46700000001' && json_decode( $calls[0][2]['voice_start'], true ) === [ 'connect' => '+46700008888', 'callerid' => '+46700000001' ] );
[ $ok ] = mbp_pq_do_action( row( 'r1' ), 'ring' );
check( 'nytt klick inom 30 s ger ingen dubbel uppringning', ! $ok && count( array_filter( $GLOBALS['elks'], fn( $e ) => $e[1] === '/calls' ) ) === 1 );
age( 'r1', 60, 'rung_at' ); [ $ok ] = mbp_pq_do_action( row( 'r1' ), 'ring' );
check( 'efter en stund går "ring igen"', $ok );
[ $ok ] = mbp_pq_do_action( row( 'r1' ), 'done' );
check( 'markera hanterad raderar raden', $ok && row( 'r1' ) === null );
call( 'r2' ); [ $ok ] = mbp_pq_do_action( row( 'r2' ), 'ring' );
check( 'ring upp utan begärd uppringning nekas', ! $ok );
call( 'r3', '+46700004444' ); step( 'r3', [ 'e' => 'w', 'n' => 1, 'why' => 'skipped', 'result' => 'failed' ] ); $GLOBALS['elks_fail'] = true;
[ $ok ] = mbp_pq_do_action( row( 'r3' ), 'ring' ); $GLOBALS['elks_fail'] = false;
check( 'misslyckad uppringning återställs så att man kan försöka igen', ! $ok && row( 'r3' )['status'] === 'callback' );

echo "-- Länksidan\n";
reset_all(); call( 'p1', '+46700001111' ); $r = row( 'p1' ); $tok = mbp_pq_token_of( $r );
$h = mbp_pq_page_html( $r );
check( 'väntande: knappen Koppla till mig, ingen siffra visas, uppdateras av sig själv', str_contains( $h, 'Koppla till mig' ) && ! str_contains( $h, '700001111' ) && str_contains( $h, 'http-equiv="refresh"' ) && str_contains( $h, 'method="post"' ) );
step( 'p1', [ 'e' => 'w', 'n' => 1, 'why' => 'skipped', 'result' => 'failed' ] );
$h = mbp_pq_page_html( row( 'p1' ) );
check( 'uppringning begärd: numret och Ring upp visas', str_contains( $h, '+46700001111' ) && str_contains( $h, 'Ring upp' ) );
check( 'okänd/ogiltig länk', str_contains( mbp_pq_page_html( null ), 'gäller inte längre' ) && mbp_pq_row_by( 'token_hash', hash( 'sha256', 'x' ) ) === null );
check( 'länken hittar raden via hash av token', mbp_pq_row_by( 'token_hash', hash( 'sha256', $tok ) )['callid'] === 'p1' );
call( 'p2', '+46700002223' ); age( 'p2', 400 );
check( 'har lagt på: ingen kopplingsknapp', str_contains( mbp_pq_page_html( row( 'p2' ) ), 'lagt på' ) && ! str_contains( mbp_pq_page_html( row( 'p2' ) ), 'Koppla till mig' ) );

echo "-- Läge och städning\n";
reset_all(); $GLOBALS['opt']['mbp_pq_mode'] = 'direct';
check( 'växla till Kö: nummerinställningen skickas med läget redan satt', mbp_pq_set_mode( 'queue' ) === true && mbp_pq_mode() === 'queue' && end( $GLOBALS['apply'] ) === [ 'voice', 'queue' ] );
$GLOBALS['apply_fail'] = true;
check( 'nekas av 46elks: läget återställs', is_wp_error( mbp_pq_set_mode( 'direct' ) ) && mbp_pq_mode() === 'queue' );
$GLOBALS['apply_fail'] = false;
$GLOBALS['opt']['mbp_tel_forward_number'] = '';
$GLOBALS['opt']['mbp_pq_mode'] = 'direct';
check( 'Kö utan mobilnummer nekas', is_wp_error( mbp_pq_set_mode( 'queue' ) ) && mbp_pq_mode() === 'direct' );
$GLOBALS['opt']['mbp_tel_forward_number'] = '+46700000009';
$GLOBALS['opt']['mbp_pq_mode'] = 'queue'; call( 'q1' ); call( 'q2', '+46700009991' ); call( 'q3', '+46700009992' ); age( 'q1', 700 ); age( 'q2', 49 * 3600, 'created_at' );
$GLOBALS['opt']['mbp_pq_mode'] = 'queue'; call( 'q4', '+46700009993' ); step( 'q4', [ 'e' => 'w', 'n' => 1, 'why' => 'skipped', 'result' => 'failed' ] ); age( 'q4', 49 * 3600, 'created_at' );
$GLOBALS['tr'] = []; mbp_pq_cleanup();
check( 'städning: hängande väntande och gamla uppringningar bort, aktiv rad kvar', row( 'q1' ) === null && row( 'q4' ) === null && row( 'q3' ) !== null );
check( 'inga rader har nummer i klartext', ! preg_match( '/\+46\d{8}/', json_encode( rows() ) ) );

echo "-- Order som numret hör till\n";
reset_all();
foreach ( [ [ 501, '_billing_phone', '070-725 25 17' ], [ 502, '_shipping_phone', '+46707252517' ], [ 503, '_billing_phone', '0701112233' ], [ 504, '_billing_phone', '0709998877' ], [ 505, '_billing_phone', '073 123 45 67' ], [ 999, '_billing_phone', '0703334455' ] ] as $m )
    $wpdb->query( "INSERT INTO wp_postmeta (post_id,meta_key,meta_value) VALUES ({$m[0]},'{$m[1]}','{$m[2]}')" );
$r = mbp_pq_find_order( '+46731234567' );
check( 'nummer med mellanslag på ordern hittas, förnamn och ordernummer', $r && $r['id'] === 505 && $r['name'] === 'Åsa' && $r['number'] === '3505' && $r['more'] === 0 );
$r = mbp_pq_find_order( '+46707252517' );
check( 'två ordrar på samma nummer (faktura- och leveransnummer): senaste väljs, +1 till', $r && $r['id'] === 502 && $r['more'] === 1 );
check( 'order från annan verksamhet än niptonline ger ingen träff', mbp_pq_find_order( '+46701112233' ) === null );
check( 'order med raderade patientuppgifter hoppas över', mbp_pq_find_order( '+46709998877' ) === null );
check( 'okänt nummer ger null', mbp_pq_find_order( '+46709990000' ) === null );
check( 'fel i WooCommerce ger null, aldrig ett undantag', mbp_pq_find_order( '+46703334455' ) === null );

call( 'o1', '+46731234567' );
check( 'SMS vid ny väntande innehåller förnamn och ordernummer', str_contains( last_sms(), 'Åsa, order 3505 väntar' ) && ! str_contains( last_sms(), 'niptonline' ) );
$ro = mbp_pq_row_out( row( 'o1' ) );
check( 'portalraden har order {id, number, name}', $ro['order']['id'] === 505 && $ro['order']['name'] === 'Åsa' && $ro['order']['number'] === '3505' );
check( 'ordern ligger krypterad i databasen (inget namn i klartext)', ! str_contains( json_encode( rows() ), 'Åsa' ) );
check( 'länksidan visar vem det gäller', str_contains( mbp_pq_page_html( row( 'o1' ) ), 'Åsa, order 3505' ) );
step( 'o1', [ 'e' => 'w', 'n' => 1, 'result' => 'failed', 'why' => 'skipped' ] );
check( 'SMS vid "ring upp" innehåller namn, order och numret', str_contains( last_sms(), 'ring upp Åsa, order 3505, +46731234567' ) );

call( 'o2', '+46709990000' );
check( 'okänt nummer: SMS som förut ("någon väntar") och order = null', str_contains( last_sms(), 'någon väntar' ) && mbp_pq_row_out( row( 'o2' ) )['order'] === null );
call( 'o3', '+46703334455' );
check( 'samtalet går vidare trots fel i uppslaget (rad finns, väntar)', row( 'o3' ) !== null && row( 'o3' )['status'] === 'waiting' );
call( 'o4', '', [ 'from' => 'hidden' ] );
check( 'dolt nummer: ingen order, ingen fråga', mbp_pq_row_out( row( 'o4' ) )['order'] === null );

echo "-- Filer och kopplingar\n";
$tel = file_get_contents( $P . 'includes/telephony.php' ); $main = file_get_contents( $P . 'mbp-portal-api.php' );
check( 'telephony.php pekar voice_start på kön i läge Kö', str_contains( $tel, "mbp_pq_hook_url( 'voice' )" ) && str_contains( $tel, 'function mbp_tel_direct_voice_json' ) );
check( 'huvudfilen laddar kön och registrerar rutterna; provrutten är borta', str_contains( $main, "includes/phone-queue.php" ) && str_contains( $main, 'mbp_pq_register_routes();' ) && ! str_contains( $main, 'probe' ) && ! file_exists( $P . 'includes/telephony-probe.php' ) );
check( 'placeholder-ljud är en giltig WAV', str_starts_with( mbp_pq_placeholder_wav( 'forsta-7' ), 'RIFF' ) && strlen( mbp_pq_placeholder_wav( 'bekraftelse' ) ) < strlen( mbp_pq_placeholder_wav( 'forsta-7' ) ) );
check( 'okänt klippnamn ger 404', mbp_pq_audio( new WP_REST_Request( [ 'token' => 'tok', 'name' => '../../etc/passwd' ] ) ) instanceof WP_Error );

echo $fail ? "\n$fail MISSLYCKADES\n" : "\nAlla tester gröna\n";
exit( $fail ? 1 : 0 );

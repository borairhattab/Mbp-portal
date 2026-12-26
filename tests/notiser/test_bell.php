<?php
/* PHP-tester för klockan (includes/rest/order-events.php): "Visa fler" (historik i sidor) och olästa-siffran.
 * Utan WordPress men med riktig SQL (SQLite):  php tests/notiser/test_bell.php <sökväg till wordpress-plugin/mbp-portal-api> */
define( 'ABSPATH', '/fake/wp/' ); define( 'ARRAY_A', 'ARRAY_A' );
$P = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' ) . '/';
function register_rest_route() {}
class WP_REST_Response { function __construct( public $data = null ) {} }
function rest_ensure_response( $d ) { return new WP_REST_Response( $d ); }
function current_time( $t ) { return '2026-12-12 12:00:00'; }
function wp_timezone() { return new DateTimeZone( 'Europe/Stockholm' ); }
function mbp_portal_get_current_user() { return [ 'id' => 1 ]; }
class WP_Error { function __construct( public $code = '', public $message = '', public $data = [] ) {} }
class WP_REST_Request { function __construct( public array $p = [] ) {} function get_param( $k ) { return $this->p[ $k ] ?? null; } function __get( $k ) { return $this->p[ $k ] ?? null; } }
class WC_Order_Refund {}
class FakeOrder { function __construct( public int $id, public string $brand ) {} function get_order_number() { return (string) ( 3000 + $this->id ); } function get_billing_first_name() { return 'Kund'; } function get_billing_last_name() { return (string) $this->id; } }
// Ordrar 1-4 finns (1-2 niptonline, 3 minablodprover, 4 provitalia). Order 99 är raderad.
function wc_get_order( $id ) { $m = [ 1 => 'niptonline', 2 => 'niptonline', 3 => 'minablodprover', 4 => 'provitalia' ]; return isset( $m[ $id ] ) ? new FakeOrder( $id, $m[ $id ] ) : false; }
function mbp_portal_order_brand( $o ) { return $o->brand; }
class FakeWpdb {
    public string $prefix = 'wp_'; public PDO $pdo;
    function __construct() { $this->pdo = new PDO( 'sqlite::memory:' ); $this->pdo->exec( "CREATE TABLE wp_mbp_portal_order_events (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INT, type TEXT, created_at TEXT, seen_at TEXT, seen_by INT)" ); }
    function prepare( $sql, ...$args ) { if ( count( $args ) === 1 && is_array( $args[0] ) ) $args = $args[0]; $i = 0; return preg_replace_callback( '/%[sd]/', function ( $m ) use ( &$i, $args ) { $v = $args[ $i++ ]; return $m[0] === '%d' ? (string) (int) $v : $this->pdo->quote( (string) $v ); }, $sql ); }
    function get_var( $sql ) { $r = $this->pdo->query( $sql )->fetch( PDO::FETCH_NUM ); return $r ? $r[0] : null; }
    function get_results( $sql, $o = null ) { return $this->pdo->query( $sql )->fetchAll( PDO::FETCH_ASSOC ); }
    function query( $sql ) { return $this->pdo->exec( $sql ); }
}
$wpdb = new FakeWpdb();
require $P . 'includes/db.php';
if ( ! function_exists( 'add_action' ) ) { function add_action( ...$a ) {} }
require $P . 'includes/market.php';
require $P . 'includes/rest/order-events.php';

$fail = 0;
function check( string $name, bool $cond ) { global $fail; echo ( $cond ? '  ok ' : '  FAIL ' ) . $name . "\n"; if ( ! $cond ) $fail++; }
function ev( int $order, string $at, bool $seen ) { global $wpdb; $s = $seen ? "'2026-12-12 09:00:00'" : 'NULL'; $wpdb->query( "INSERT INTO wp_mbp_portal_order_events (order_id,type,created_at,seen_at) VALUES ($order,'hd_submitted','$at',$s)" ); }

// 14 händelser: 2 olästa på riktiga ordrar, 1 oläst på RADERAD order (den som gav en röd prick som ingen kunde släcka), 11 lästa (varav 1 på raderad order).
ev( 1, '2026-12-12 10:00:00', false ); ev( 3, '2026-12-12 09:30:00', false ); ev( 99, '2026-12-11 22:00:00', false );
for ( $i = 0; $i < 10; $i++ ) ev( [ 1, 2, 3, 4 ][ $i % 4 ], sprintf( '2026-12-10 1%d:00:00', $i ), true );
ev( 99, '2026-12-09 08:00:00', true );

echo "-- Olästa-siffran\n";
$u = mbp_portal_get_unseen_order_events( new WP_REST_Request() )->data;
check( 'siffran räknar bara olästa som går att visa (2, inte 3)', $u['count'] === 2 );
check( 'siffran = summan av flikarna', $u['count'] === array_sum( $u['brandCounts'] ) );
check( 'olästa först, sedan de senaste lästa upp till fem', count( $u['events'] ) === 5 && $u['events'][0]['seen'] === false );

echo "-- Visa fler (historik)\n";
$all = []; $off = 0; $pages = 0;
do {
    $r = mbp_portal_get_order_events_history( new WP_REST_Request( [ 'offset' => $off, 'limit' => 4 ] ) )->data;
    foreach ( $r['events'] as $e ) $all[] = $e['id'];
    $off = $r['next']; $pages++;
} while ( $r['hasMore'] && $pages < 20 );
check( 'alla 12 händelser på ordrar som finns hämtas, i sidor', count( $all ) === 12 );
check( 'inga dubbletter mellan sidorna', count( array_unique( $all ) ) === count( $all ) );
check( 'raderade ordrars händelser hoppas över (id 3 och 14)', ! in_array( 3, $all, true ) && ! in_array( 14, $all, true ) );
check( 'nyast först', $all[0] === 1 );
check( 'sista sidan säger hasMore=false', $r['hasMore'] === false );
$first = mbp_portal_get_order_events_history( new WP_REST_Request( [ 'offset' => 0, 'limit' => 4 ] ) )->data;
check( 'fyra per sida när limit=4, hasMore=true', count( $first['events'] ) === 4 && $first['hasMore'] === true );
check( 'lästa och olästa kommer med (seen-flaggan stämmer)', $first['events'][0]['seen'] === false && $first['events'][2]['seen'] === true );

echo "-- Per verksamhet\n";
$b = mbp_portal_get_order_events_history( new WP_REST_Request( [ 'offset' => 0, 'limit' => 50, 'brand' => 'niptonline' ] ) )->data;
check( 'bara niptonline-händelser', count( $b['events'] ) > 0 && count( array_filter( $b['events'], fn( $e ) => $e['brand'] !== 'niptonline' ) ) === 0 );
$p = mbp_portal_get_order_events_history( new WP_REST_Request( [ 'offset' => 0, 'limit' => 50, 'brand' => 'provitalia' ] ) )->data;
check( 'bara provitalia-händelser (order 4: 2 st)', count( $p['events'] ) === 2 );
$x = mbp_portal_get_order_events_history( new WP_REST_Request( [ 'offset' => 0, 'limit' => 50, 'brand' => '../etc' ] ) )->data;
check( 'okänd verksamhet ignoreras (alla 12 tillbaka)', count( $x['events'] ) === 12 );
$big = mbp_portal_get_order_events_history( new WP_REST_Request( [ 'offset' => 0, 'limit' => 9999 ] ) )->data;
check( 'limit tak 50', count( $big['events'] ) <= 50 );
$neg = mbp_portal_get_order_events_history( new WP_REST_Request( [ 'offset' => -5, 'limit' => -1 ] ) )->data;
check( 'negativa värden ger standard (offset 0, 20 st)', count( $neg['events'] ) === 12 );

echo "-- Äldre markeras\n";
mbp_portal_set_event_seen( 5, false, 0 );
$u2 = mbp_portal_get_unseen_order_events( new WP_REST_Request() )->data;
check( 'äldre läst händelse görs oläst och räknas (3)', $u2['count'] === 3 );
mbp_portal_set_event_seen( 5, true, 1 );
check( 'och bockas av igen (2)', mbp_portal_get_unseen_order_events( new WP_REST_Request() )->data['count'] === 2 );

echo $fail ? "\n$fail MISSLYCKADES\n" : "\nAlla tester gröna\n";
exit( $fail ? 1 : 0 );

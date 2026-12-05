<?php
/* PHP-tester för spärren av det automatiska läkarmeddelandet per order – utan WordPress/databas:
 *   php tests/auto-messages/test_block.php <sökväg till wordpress-plugin/mbp-portal-api>
 * Körs på servern (datorn saknar PHP). WP/WC/Action Scheduler är fejkat nedan. */
define( 'ABSPATH', '/fake/wp/' );
define( 'MBP_PORTAL_DIR', rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' ) . '/' );
$GLOBALS['opts'] = []; $GLOBALS['orders'] = []; $GLOBALS['as'] = []; $GLOBALS['logs'] = []; $GLOBALS['msgs'] = [];
function add_action() {} function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function rest_ensure_response( $d ) { return $d; }
function register_rest_route() {}
function wp_date( $f, $t = null ) { return gmdate( $f, $t ?? time() ); }
function current_time( $t ) { return gmdate( 'Y-m-d H:i:s' ); }
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function wc_get_order( $id ) { return $GLOBALS['orders'][ (int) $id ] ?? null; }
function mbp_portal_get_current_user() { return [ 'id' => 1, 'name' => 'Ägaren', 'email' => 'a@example.com', 'role' => 'agare' ]; }
function mbp_portal_write_extended_log( $a, $id, array $u ) { $GLOBALS['logs'][] = $a . ':' . $id; }
function mbp_portal_encrypt_message( $t ) { return 'enc:' . $t; }
function mbp_portal_insert_message( $id, $who, $uid, $enc ) { $GLOBALS['msgs'][] = $id; }
$GLOBALS['wpdb'] = new class { public $prefix = 'wp_'; function get_var( $q ) { return 1; } };
// Action Scheduler
function as_next_scheduled_action( $hook, $args, $group ) { foreach ( $GLOBALS['as'] as $a ) if ( $a[0] === $hook && $a[1] === $args ) return $a[2]; return false; }
function as_has_scheduled_action( $hook, $args, $group ) { return as_next_scheduled_action( $hook, $args, $group ) !== false; }
function as_schedule_single_action( $ts, $hook, $args, $group ) { $GLOBALS['as'][] = [ $hook, $args, $ts ]; }
function as_unschedule_all_actions( $hook, $args, $group ) { $GLOBALS['as'] = array_values( array_filter( $GLOBALS['as'], fn( $a ) => ! ( $a[0] === $hook && $a[1] === $args ) ) ); }
class WP_Error { function __construct( public $code = '', public $message = '', public $data = [] ) {} }
class WP_REST_Request implements ArrayAccess { function __construct( public array $p = [] ) {}
    function offsetGet( $o ): mixed { return $this->p[ $o ] ?? null; } function offsetExists( $o ): bool { return isset( $this->p[ $o ] ); }
    function offsetSet( $o, $v ): void {} function offsetUnset( $o ): void {} }
class WC_Order { public array $meta = []; public array $notes = []; public string $status = 'completed';
    function __construct( public int $id, string $brand = 'niptonline' ) { $this->meta['_mbp_brand'] = $brand; }
    function get_id() { return $this->id; } function get_status() { return $this->status; }
    function get_meta( $k ) { return $this->meta[ $k ] ?? ''; } function update_meta_data( $k, $v ) { $this->meta[ $k ] = $v; }
    function delete_meta_data( $k ) { unset( $this->meta[ $k ] ); } function save() {}
    function add_order_note( $n, $c = false ) { $this->notes[] = $n; } function get_billing_first_name() { return 'Anna'; } }
class WC_Order_Refund extends WC_Order {}
require MBP_PORTAL_DIR . 'includes/auto-messages.php';

$fail = 0;
function check( $name, $cond ) { global $fail; echo ( $cond ? '  ok   ' : '  FAIL ' ) . $name . "\n"; if ( ! $cond ) $fail++; }
function fresh( $id, $brand = 'niptonline' ) { $o = new WC_Order( $id, $brand ); $GLOBALS['orders'][ $id ] = $o; return $o; }
$GLOBALS['opts'][ MBP_AM_OPTION ] = [ 'enabled' => true, 'doctorMsg' => [ 'enabled' => true, 'day' => 1, 'time' => '10:00', 'text' => 'Hej {förnamn}!' ] ];

// 1. Läge
$o = fresh( 1 );              check( 'pending när påslaget och inte skickat', mbp_am_doctor_msg_state( $o ) === 'pending' );
$o = fresh( 2 ); $o->meta['_mbp_am_doctor_msg_at'] = '2026-12-05 10:00:01'; check( 'sent när skickat', mbp_am_doctor_msg_state( $o ) === 'sent' );
$o = fresh( 3 ); $o->meta['_mbp_am_doctor_msg_at'] = 'blockerad-manuellt 2026-12-04 16:16:55'; check( 'äldre manuell markering = blocked', mbp_am_doctor_msg_state( $o ) === 'blocked' );
$o = fresh( 4, 'mbp' );       check( 'off för annat varumärke', mbp_am_doctor_msg_state( $o ) === 'off' );
$o = fresh( 5 ); $o->meta['_mbp_nipt_closed_at'] = '2026-12-01'; check( 'off när ärendet avslutats', mbp_am_doctor_msg_state( $o ) === 'off' );
$o = fresh( 6 ); $o->status = 'cancelled'; check( 'off när ordern avbruten', mbp_am_doctor_msg_state( $o ) === 'off' );
$GLOBALS['opts'][ MBP_AM_OPTION ]['doctorMsg']['enabled'] = false;
$o = fresh( 7 );              check( 'off när utskicket är avstängt globalt', mbp_am_doctor_msg_state( $o ) === 'off' );
$o = fresh( 8 ); $o->meta['_mbp_am_doctor_msg_blocked_at'] = 'x'; check( 'blocked syns även när globalt avstängt', mbp_am_doctor_msg_state( $o ) === 'blocked' );
$GLOBALS['opts'][ MBP_AM_OPTION ]['doctorMsg']['enabled'] = true;

// 2. Blockera med planerat jobb
$o = fresh( 10 ); $when = time() + 7200; as_schedule_single_action( $when, 'mbp_am_run_doctor_message', [ 10 ], MBP_AM_GROUP );
$r = mbp_am_route_block_doctor_msg( new WP_REST_Request( [ 'id' => 10 ] ) );
check( 'block ger state blocked', $r['state'] === 'blocked' );
check( 'jobbet är avbrutet', ! as_has_scheduled_action( 'mbp_am_run_doctor_message', [ 10 ], MBP_AM_GROUP ) );
check( 'planerad tid sparad för ångra', (int) $o->meta['_mbp_am_doctor_msg_blocked_ts'] === $when );
check( 'orderanteckning finns', count( $o->notes ) === 1 );
check( 'loggat', in_array( 'LAKARMEDDELANDE-BLOCKERAT:10', $GLOBALS['logs'], true ) );
// körning efter spärr skickar inget
mbp_am_run_doctor_message( 10 );
check( 'körning skickar inget när blockerad', $GLOBALS['msgs'] === [] && empty( $o->meta['_mbp_am_doctor_msg_at'] ) );
// omschemaläggning (kit-mejl igen) hoppar över
mbp_am_schedule_for_order( $o );
check( 'schemaläggning hoppar över blockerad order', ! as_has_scheduled_action( 'mbp_am_run_doctor_message', [ 10 ], MBP_AM_GROUP ) );

// 3. Ångra: samma tid läggs tillbaka
$r = mbp_am_route_unblock_doctor_msg( new WP_REST_Request( [ 'id' => 10 ] ) );
check( 'unblock ger pending', $r['state'] === 'pending' );
check( 'jobbet tillbaka på samma tid', as_next_scheduled_action( 'mbp_am_run_doctor_message', [ 10 ], MBP_AM_GROUP ) === $when );

// 4. Blockera utan jobb (kit ej skickat) och ångra: inget schemaläggs
$o = fresh( 11 );
mbp_am_route_block_doctor_msg( new WP_REST_Request( [ 'id' => 11 ] ) );
$r = mbp_am_route_unblock_doctor_msg( new WP_REST_Request( [ 'id' => 11 ] ) );
check( 'ångra utan tidigare jobb schemalägger inget', ! as_has_scheduled_action( 'mbp_am_run_doctor_message', [ 11 ], MBP_AM_GROUP ) && $r['state'] === 'pending' );

// 5. Ångra efter passerad tid: nästa dag
$o = fresh( 12 ); as_schedule_single_action( time() - 3600, 'mbp_am_run_doctor_message', [ 12 ], MBP_AM_GROUP );
mbp_am_route_block_doctor_msg( new WP_REST_Request( [ 'id' => 12 ] ) );
mbp_am_route_unblock_doctor_msg( new WP_REST_Request( [ 'id' => 12 ] ) );
$t = as_next_scheduled_action( 'mbp_am_run_doctor_message', [ 12 ], MBP_AM_GROUP );
check( 'ångra efter passerad tid -> nästa dag', $t !== false && $t > time() + 3600 );

// 6. Redan skickat: kan inte blockeras
$o = fresh( 13 ); $o->meta['_mbp_am_doctor_msg_at'] = '2026-12-05 10:00:01';
$r = mbp_am_route_block_doctor_msg( new WP_REST_Request( [ 'id' => 13 ] ) );
check( 'block av skickat ger 409', $r instanceof WP_Error && $r->data['status'] === 409 && empty( $o->meta['_mbp_am_doctor_msg_blocked_at'] ) );

// 7. Äldre manuell markering kan ångras
$o = fresh( 14 ); $o->meta['_mbp_am_doctor_msg_at'] = 'blockerad-manuellt 2026-12-04 16:16:55';
$r = mbp_am_route_unblock_doctor_msg( new WP_REST_Request( [ 'id' => 14 ] ) );
check( 'äldre markering tas bort vid ångra', empty( $o->meta['_mbp_am_doctor_msg_at'] ) && $r['state'] === 'pending' );

// 8. Vanlig körning skickar fortfarande
$o = fresh( 15 ); mbp_am_run_doctor_message( 15 );
check( 'oblockerad körning skickar', $GLOBALS['msgs'] === [ 15 ] && ! empty( $o->meta['_mbp_am_doctor_msg_at'] ) );

echo $fail ? "\n$fail FEL\n" : "\nAlla tester gick igenom\n"; exit( $fail ? 1 : 0 );

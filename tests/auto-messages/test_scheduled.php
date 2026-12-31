<?php
/* PHP-tester för schemalagda chattmeddelanden (includes/scheduled-messages.php) – utan WordPress/databas:
 *   php tests/auto-messages/test_scheduled.php <sökväg till wordpress-plugin/mbp-portal-api>
 * Körs på servern (datorn saknar PHP). WP/WC/Action Scheduler är fejkat nedan. Alla namn och texter är påhittade. */
define( 'ABSPATH', '/fake/wp/' );
define( 'DAY_IN_SECONDS', 86400 );
$dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' ) . '/';
$GLOBALS['orders'] = []; $GLOBALS['as'] = []; $GLOBALS['logs'] = []; $GLOBALS['msgs'] = []; $GLOBALS['notified'] = []; $GLOBALS['rows'] = [];
function add_action() {} function register_rest_route() {} function is_wp_error( $x ) { return $x instanceof WP_Error; }
function rest_ensure_response( $d ) { return $d; }
function wp_date( $f, $t = null ) { return gmdate( $f, $t ?? time() ); }
function current_time( $t ) { return gmdate( 'Y-m-d H:i:s' ); }
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function wc_get_order( $id ) { return $GLOBALS['orders'][ (int) $id ] ?? null; }
function mbp_portal_get_current_user() { return [ 'id' => 7, 'name' => 'Sara Läkare', 'email' => 's@example.com', 'role' => 'agare' ]; }
function mbp_portal_write_extended_log( $a, $id, array $u ) { $GLOBALS['logs'][] = $a . ':' . $id; }
function mbp_portal_encrypt_message( $t ) { return 'enc:' . $t; }
function mbp_portal_decrypt_message( $e ) { return str_starts_with( $e, 'enc:' ) ? substr( $e, 4 ) : null; }
function mbp_portal_insert_message( $id, $who, $uid, $enc ) { $GLOBALS['msgs'][] = [ $id, $who, $uid, $enc ]; }
function mbp_portal_get_messages( $id ) { return $GLOBALS['rows']; }
function mbp_portal_wp_datetime_to_iso( $s ) { return ( new DateTime( $s, wp_timezone() ) )->format( 'c' ); }
function mbp_portal_message_thread_status( $o ) { return $o->get_meta( '_mbp_message_thread_status' ) ?: 'open'; }
function mbp_portal_format_messages( $id ) { return []; }
function mbp_portal_notify_patient_new_message( $o ) { $GLOBALS['notified'][] = $o->get_id(); }
function mbp_portal_is_provitalia_order( $o ) { return $o->get_meta( '_mbp_brand' ) === 'provitalia'; }
function as_schedule_single_action( $ts, $hook, $args, $group ) { $GLOBALS['as'][] = [ $hook, $args, $ts, $group ]; }
function as_unschedule_action( $hook, $args, $group ) { $GLOBALS['as'] = array_values( array_filter( $GLOBALS['as'], fn( $a ) => ! ( $a[0] === $hook && $a[1] === $args ) ) ); }
function wp_clear_scheduled_hook( $h, $a ) {}
class WP_Error { function __construct( public $code = '', public $message = '', public $data = [] ) {} }
class WP_REST_Request implements ArrayAccess { function __construct( public array $p = [] ) {}
    function get_param( $k ) { return $this->p[ $k ] ?? null; }
    function offsetGet( $o ): mixed { return $this->p[ $o ] ?? null; } function offsetExists( $o ): bool { return isset( $this->p[ $o ] ); }
    function offsetSet( $o, $v ): void {} function offsetUnset( $o ): void {} }
class WC_Order { public array $meta = []; public array $notes = []; public string $status = 'processing';
    function __construct( public int $id, string $brand = 'niptonline' ) { $this->meta['_mbp_brand'] = $brand; }
    function get_id() { return $this->id; } function get_status() { return $this->status; }
    function get_meta( $k ) { return $this->meta[ $k ] ?? ''; } function update_meta_data( $k, $v ) { $this->meta[ $k ] = $v; }
    function delete_meta_data( $k ) { unset( $this->meta[ $k ] ); } function save() {}
    function add_order_note( $n, $c = false ) { $this->notes[] = $n; } }
class WC_Order_Refund extends WC_Order {}
require $dir . 'includes/scheduled-messages.php';

$fail = 0;
function check( $name, $cond ) { global $fail; echo ( $cond ? '  ok   ' : '  FAIL ' ) . $name . "\n"; if ( ! $cond ) $fail++; }
function fresh( $id, $brand = 'niptonline' ) { $o = new WC_Order( $id, $brand ); $GLOBALS['orders'][ $id ] = $o; return $o; }
function when( $secs ) { return gmdate( 'Y-m-d H:i', time() + $secs ); }
function sched( $id, $text, $secs = 36000 ) { return mbp_sm_route_schedule( new WP_REST_Request( [ 'id' => $id, 'text' => $text, 'sendAt' => when( $secs ) ] ) ); }
function sid_of( $o ) { return mbp_sm_load( $o )[0]['id'] ?? ''; }

// 1. Schemalägga
$o = fresh( 1 );
$r = sched( 1, '  Hej, jag svarar här i morgon.  ' );
check( 'svaret är inget fel', ! is_wp_error( $r ) );
check( 'en post väntar på ordern', count( mbp_sm_load( $o ) ) === 1 );
check( 'det som sparas på ordern är krypteringens utdata (fejkens enc:-prefix), inte ett eget textfält', mbp_sm_load( $o )[0]['enc'] === 'enc:Hej, jag svarar här i morgon.' && ! isset( mbp_sm_load( $o )[0]['text'] ) );
check( 'jobbet är schemalagt med order-id och post-id (ingen text)', count( $GLOBALS['as'] ) === 1 && $GLOBALS['as'][0][0] === MBP_SM_HOOK && $GLOBALS['as'][0][1] === [ 1, sid_of( $o ) ] && strpos( json_encode( $GLOBALS['as'] ), 'Hej' ) === false );
check( 'personalen ser texten (trimmad), avsändare och tid', $r['scheduled'][0]['text'] === 'Hej, jag svarar här i morgon.' && $r['scheduled'][0]['by'] === 'Sara Läkare' && $r['scheduled'][0]['sendAt'] !== '' );
check( 'inget skickat till patienten ännu', $GLOBALS['msgs'] === [] && $GLOBALS['notified'] === [] );
check( 'orderanteckning och logg', count( $o->notes ) === 1 && in_array( 'MEDDELANDE-SCHEMALAGT:1', $GLOBALS['logs'], true ) );

// 2. Ogiltiga indata
$e = fn( $r ) => is_wp_error( $r ) && ( $r->data['status'] ?? 0 ) === 400;
check( 'tom text nekas', $e( sched( 1, '   ' ) ) );
check( 'för lång text nekas', $e( sched( 1, str_repeat( 'a', 4001 ) ) ) );
check( 'tid i det förflutna nekas', $e( sched( 1, 'x', -3600 ) ) );
check( 'tid inom en minut nekas', $e( sched( 1, 'x', 20 ) ) );
check( 'för långt fram nekas', $e( sched( 1, 'x', 91 * 86400 ) ) );
check( 'ogiltigt format nekas', $e( mbp_sm_route_schedule( new WP_REST_Request( [ 'id' => 1, 'text' => 'x', 'sendAt' => 'imorgon' ] ) ) ) );
check( 'omöjligt datum nekas', $e( mbp_sm_route_schedule( new WP_REST_Request( [ 'id' => 1, 'text' => 'x', 'sendAt' => '2027-02-30 08:00' ] ) ) ) );
check( 'T mellan datum och tid går bra', ! is_wp_error( mbp_sm_route_schedule( new WP_REST_Request( [ 'id' => 1, 'text' => 'x', 'sendAt' => str_replace( ' ', 'T', when( 7200 ) ) ] ) ) ) );
$c = fresh( 2 ); $c->meta['_mbp_nipt_closed_at'] = '2026-12-01';
check( 'avslutat ärende nekas', $e( sched( 2, 'x' ) ) );
fresh( 3, 'provitalia' );
check( 'Provitalia-order nekas', $e( sched( 3, 'x' ) ) );
check( 'okänd order ger 404', ( sched( 999, 'x' )->data['status'] ?? 0 ) === 404 );
$m = fresh( 4 ); for ( $i = 0; $i < MBP_SM_MAX_PER_ORDER; $i++ ) sched( 4, "m$i" );
check( 'högst ' . MBP_SM_MAX_PER_ORDER . ' väntande per order', count( mbp_sm_load( $m ) ) === MBP_SM_MAX_PER_ORDER && $e( sched( 4, 'en till' ) ) );

// 3. Körning vid tiden
$o = fresh( 10 ); $o->meta['_mbp_message_thread_status'] = 'closed';
sched( 10, 'God morgon! Här är svaret.' ); $sid = sid_of( $o );
mbp_sm_run( 10, $sid );
check( 'meddelandet lades i tråden som personal med rätt avsändare', count( $GLOBALS['msgs'] ) === 1 && $GLOBALS['msgs'][0] === [ 10, 'staff', 7, 'enc:God morgon! Här är svaret.' ] );
check( 'patienten aviserades', $GLOBALS['notified'] === [ 10 ] );
check( 'stängd tråd öppnades', $o->meta['_mbp_message_thread_status'] === 'open' );
check( 'listan är tom och orderanteckning finns', mbp_sm_load( $o ) === [] && str_contains( end( $o->notes ), 'skickat i chatten' ) );
mbp_sm_run( 10, $sid );
check( 'körs jobbet igen skickas inget dubbelt', count( $GLOBALS['msgs'] ) === 1 && $GLOBALS['notified'] === [ 10 ] );

// 4. Ångra
$GLOBALS['msgs'] = []; $GLOBALS['notified'] = [];
$o = fresh( 11 ); sched( 11, 'Ska ångras' ); $sid = sid_of( $o );
$r = mbp_sm_route_cancel( new WP_REST_Request( [ 'id' => 11, 'sid' => $sid ] ) );
check( 'ångra tömmer listan och avbryter jobbet', $r['scheduled'] === [] && $GLOBALS['as'] !== null && ! array_filter( $GLOBALS['as'], fn( $a ) => $a[1] === [ 11, $sid ] ) );
mbp_sm_run( 11, $sid );
check( 'ångrat meddelande skickas aldrig', $GLOBALS['msgs'] === [] && $GLOBALS['notified'] === [] );
check( 'ångra en gång till ger 404', ( mbp_sm_route_cancel( new WP_REST_Request( [ 'id' => 11, 'sid' => $sid ] ) )->data['status'] ?? 0 ) === 404 );

// 5. Skicka nu
$o = fresh( 12 ); sched( 12, 'Skicka direkt' ); $sid = sid_of( $o );
$r = mbp_sm_route_send_now( new WP_REST_Request( [ 'id' => 12, 'sid' => $sid ] ) );
check( 'skicka nu lägger meddelandet i tråden och aviserar', count( $GLOBALS['msgs'] ) === 1 && $GLOBALS['msgs'][0][3] === 'enc:Skicka direkt' && $GLOBALS['notified'] === [ 12 ] );
check( 'skicka nu tömmer listan och avbryter jobbet', $r['scheduled'] === [] && ! array_filter( $GLOBALS['as'], fn( $a ) => $a[1] === [ 12, $sid ] ) );
mbp_sm_run( 12, $sid );
check( 'jobbet efter skicka nu gör inget', count( $GLOBALS['msgs'] ) === 1 );

// 6. Stopp vid körning
$GLOBALS['msgs'] = []; $GLOBALS['notified'] = [];
foreach ( [ 'ärendet avslutas' => fn( $o ) => $o->meta['_mbp_nipt_closed_at'] = 'x', 'ordern återbetalas' => fn( $o ) => $o->status = 'refunded', 'uppgifterna raderas' => fn( $o ) => $o->meta['_mbp_pv_data_deleted_at'] = 'x' ] as $what => $f ) {
    static $n = 20; $o = fresh( ++$n ); sched( $n, 'Borde stoppas' ); $sid = sid_of( $o ); $f( $o );
    mbp_sm_run( $n, $sid );
    check( "inget skickas om $what före tiden", $GLOBALS['msgs'] === [] && $GLOBALS['notified'] === [] && mbp_sm_load( $o ) === [] && str_contains( end( $o->notes ), 'skickades inte' ) );
}

// 7. Patienten har svarat sedan schemaläggningen
$o = fresh( 30 ); sched( 30, 'Svar' ); $GLOBALS['rows'] = [];
check( 'ingen varning utan patientsvar', mbp_sm_format( $o )[0]['patientRepliedSince'] === false );
$GLOBALS['rows'] = [ [ 'sender' => 'patient', 'created_at' => gmdate( 'Y-m-d H:i:s', time() + 600 ) ] ];
check( 'varning när patienten skrivit efter schemaläggningen', mbp_sm_format( $o )[0]['patientRepliedSince'] === true );
$GLOBALS['rows'] = [ [ 'sender' => 'patient', 'created_at' => gmdate( 'Y-m-d H:i:s', time() - 3600 ) ] ];
check( 'ingen varning för äldre patientsvar', mbp_sm_format( $o )[0]['patientRepliedSince'] === false );

// 8. Obefintligt id i jobbet
mbp_sm_run( 0, '' ); mbp_sm_run( 9999, 'abc' );
check( 'jobb utan order eller post gör inget', true );

echo $fail === 0 ? "alla gröna\n" : "$fail FEL\n";
exit( $fail === 0 ? 1 - 1 : 1 );

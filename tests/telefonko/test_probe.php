<?php
/* PHP-tester för telefonköns provrutt (fas 0), utan WordPress:
 *   php tests/telefonko/test_probe.php <sökväg till wordpress-plugin/mbp-portal-api> */
define( 'ABSPATH', '/fake/wp/' ); define( 'HOUR_IN_SECONDS', 3600 );
$P = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' ) . '/';
$GLOBALS['opt'] = []; $GLOBALS['tr'] = []; $GLOBALS['elks'] = [ 'voice_start' => '{"connect":"+46700000000"}' ]; $GLOBALS['elks_calls'] = [];
function get_option( $k, $d = false ) { return $GLOBALS['opt'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opt'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opt'][ $k ] ); return true; }
function get_transient( $k ) { return $GLOBALS['tr'][ $k ] ?? false; }
function set_transient( $k, $v, $e = 0 ) { $GLOBALS['tr'][ $k ] = $v; return true; }
function add_action() {}
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function rest_url( $p ) { return 'https://example.test/wp-json/' . $p; }
function add_query_arg( array $a, string $u ) { return $u . ( str_contains( $u, '?' ) ? '&' : '?' ) . http_build_query( $a ); }
function rest_ensure_response( $d ) { return $d; }
function register_rest_route() {}
function nocache_headers() {}
function mbp_tel_webhook_token() { return 'tok'; }
function mbp_tel_check_token( WP_REST_Request $r ) { return $r->get_param( 'token' ) === 'tok'; }
function mbp_tel_normalize( string $raw ) { return preg_match( '/^\+46\d{8,9}$/', $raw ) ? $raw : null; }
function mbp_tel_number_id() { return 'n1'; }
function mbp_tel_number() { return '+46700000001'; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function mbp_tel_elks( $m, $p, $b = [] ) { $GLOBALS['elks_calls'][] = [ $m, $p, $b ]; if ( $p === '/numbers' ) return [ 'data' => [ [ 'number' => '+46700000001' ], [ 'number' => '+46700000002' ] ] ]; if ( $p === '/calls' ) return [ 'id' => 'c' ]; if ( $m === 'POST' && isset( $b['voice_start'] ) ) $GLOBALS['elks']['voice_start'] = $b['voice_start']; return $GLOBALS['elks']; }
class WP_Error { function __construct( public $code = '', public $message = '', public $data = [] ) {} }
class WP_REST_Request { function __construct( public array $p = [] ) {} function get_param( $k ) { return $this->p[ $k ] ?? null; } function get_params() { return $this->p; } }
require $P . 'includes/telephony-probe.php';

$fail = 0;
function check( $name, $cond ) { global $fail; echo ( $cond ? '  ok   ' : '  FAIL ' ) . $name . "\n"; if ( ! $cond ) $fail++; }
function req( array $p ) { return new WP_REST_Request( $p + [ 'token' => 'tok', 'callid' => 'c1', 'from' => '+46700001234' ] ); }

// Avstängt: allt svarar nej, och till 46elks ett giltigt hangup (aldrig felsvar)
check( 'avstängt: start ger hangup', mbp_tel_probe_route_start( req( [] ) ) === [ 'hangup' => 'reject' ] );
check( 'avstängt: step ger hangup', mbp_tel_probe_route_step( req( [ 'n' => 1 ] ) ) === [ 'hangup' => 'reject' ] );
check( 'avstängt: styrning ger 404', mbp_tel_probe_route_control( req( [ 'cmd' => 'log' ] ) ) instanceof WP_Error );

// Påslaget men fel token
update_option( 'mbp_tel_probe_on', 1 );
check( 'fel token: step ger hangup', mbp_tel_probe_route_step( req( [ 'n' => 1, 'token' => 'x' ] ) ) === [ 'hangup' => 'reject' ] );

// Samtal in
$a = mbp_tel_probe_route_start( req( [] ) );
check( 'start spelar klipp 1 med ivr och en siffra', isset( $a['ivr'] ) && $a['digits'] === 1 && str_contains( $a['next'], 'probe/step' ) && str_contains( $a['next'], 'n=1' ) );
$log = get_option( 'mbp_tel_probe_log' );
check( 'numret loggas bara som fyra sista siffror', $log[0]['from'] === '1234' && ! str_contains( json_encode( $log ), '700001234' ) );

// Inget tryck: nästa klipp
$a = mbp_tel_probe_route_step( req( [ 'n' => 1, 'result' => 'failed', 'why' => 'noinput' ] ) );
check( 'inget tryck ger nästa klipp', str_contains( $a['next'], 'n=2' ) );

// Knapp 1 under play-läget: svar före klippets slut betyder tryck
mbp_tel_probe_route_control( req( [ 'cmd' => 'cfg', 'mode' => 'play', 'seconds' => 10 ] ) );
$c = mbp_tel_probe_clip_action( 3 );
check( 'play-läge: play med skippable och klipplängd i adressen', $c['play'] !== null && $c['skippable'] === true && str_contains( $c['play'], 's=10' ) && str_contains( $c['next'], 'm=play' ) );
mbp_tel_probe_save( 'c9', [ 'n' => 1, 'started' => microtime( true ) - 20, 'sent_at' => microtime( true ) - 3 ] );
$a = mbp_tel_probe_route_step( req( [ 'callid' => 'c9', 'n' => 1, 's' => 10, 'm' => 'play', 'result' => 'ok' ] ) );
check( 'play-läge: svar efter 3 s av 10 s tolkas som knapptryck', $a['play'] === 'sound/beep' );
mbp_tel_probe_save( 'c9', [ 'n' => 1, 'started' => microtime( true ) - 20, 'sent_at' => microtime( true ) - 3.3 ] );
$a = mbp_tel_probe_route_step( req( [ 'callid' => 'c9', 'n' => 1, 's' => 10, 'm' => 'play', 'result' => 'failed', 'why' => 'skipped' ] ) );
check( 'play-läge: why=skipped är ett tryck även sent i klippet', $a['play'] === 'sound/beep' );
mbp_tel_probe_save( 'c9', [ 'n' => 1, 'started' => microtime( true ) - 20, 'sent_at' => microtime( true ) - 10.6 ] );
$a = mbp_tel_probe_route_step( req( [ 'callid' => 'c9', 'n' => 1, 's' => 10, 'm' => 'play', 'result' => 'ok' ] ) );
check( 'play-läge: svar efter hela klippet är inget tryck', isset( $a['play'] ) && $a['play'] !== 'sound/beep' );
check( 'ogiltig inställning faller tillbaka', ( mbp_tel_probe_route_control( req( [ 'cmd' => 'cfg', 'mode' => 'x', 'seconds' => 7 ] ) ) === [ 'mode' => 'ivr', 'seconds' => 5 ] ) );
mbp_tel_probe_route_control( req( [ 'cmd' => 'cfg', 'mode' => 'ivr', 'seconds' => 5 ] ) );

// Knapp 1
$a = mbp_tel_probe_route_step( req( [ 'n' => 2, 'result' => '1' ] ) );
check( 'knapp 1 ger bekräftelse och loggas', $a['play'] === 'sound/beep' && array_slice( get_option( 'mbp_tel_probe_log' ), -1 )[0]['e'] === 'key1' );

// Koppla: begärs via styrningen, används en gång
check( 'koppla avvisar ogiltigt nummer', mbp_tel_probe_route_control( req( [ 'cmd' => 'connect', 'to' => '123' ] ) ) instanceof WP_Error );
mbp_tel_probe_route_control( req( [ 'cmd' => 'connect', 'to' => '+46700000000', 'timeout' => 8 ] ) );
$a = mbp_tel_probe_route_step( req( [ 'n' => 3, 'result' => 'failed' ] ) );
check( 'koppla ger connect med timeout och återvänder via after', $a['connect'] === '+46700000000' && $a['timeout'] === 8 && str_contains( $a['next'], 'probe/after' ) );
$a = mbp_tel_probe_route_step( req( [ 'n' => 4, 'result' => 'failed' ] ) );
check( 'begäran används bara en gång', isset( $a['ivr'] ) );
$a = mbp_tel_probe_route_after( req( [ 'n' => 3, 'result' => 'failed' ] ) );
check( 'efter connect: tillbaka till klipp 4', str_contains( $a['next'], 'n=4' ) );
$a = mbp_tel_probe_route_step( req( [ 'n' => 60, 'result' => 'failed' ] ) );
check( 'spärr efter 60 klipp', $a === [ 'hangup' => 'reject' ] );

// Ljudet
$w = mbp_tel_probe_wav( 3 );
check( 'ljudklippet är en giltig WAV på 5 s (8 kHz, 16 bit, mono)', substr( $w, 0, 4 ) === 'RIFF' && substr( $w, 8, 4 ) === 'WAVE' && strlen( $w ) === 44 + 5 * 8000 * 2 && unpack( 'V', substr( $w, 24, 4 ) )[1] === 8000 );
check( 'klipplängd styrs', strlen( mbp_tel_probe_wav( 1, 10 ) ) === 44 + 10 * 8000 * 2 );
$at = static fn( $wav, $i ) => unpack( 'v', substr( $wav, 44 + 2 * $i, 2 ) )[1];
check( 'klipp 3 börjar med pip, klipp 0 med tystnad', $at( $w, 413 ) !== 0 && $at( mbp_tel_probe_wav( 0 ), 413 ) === 0 && $at( $w, 4 * 8000 + 13 ) !== 0 );
check( 'reset tömmer loggen', ( mbp_tel_probe_route_control( req( [ 'cmd' => 'reset' ] ) ) && get_option( 'mbp_tel_probe_log' ) === [] ) );

// Maskinsamtal från ett annat av kontots nummer
update_option( 'mbp_tel_probe_on', 0 );
check( 'maskinsamtal kräver påslaget provläge', mbp_tel_probe_call_in( '+46700000002' ) instanceof WP_Error );
update_option( 'mbp_tel_probe_on', 1 );
check( 'maskinsamtal nekas från provnumret självt och från okända nummer', mbp_tel_probe_call_in( '+46700000001' ) instanceof WP_Error && mbp_tel_probe_call_in( '+46799999999' ) instanceof WP_Error );
$GLOBALS['elks_calls'] = [];
check( 'maskinsamtal beställs från det andra numret till provnumret', mbp_tel_probe_call_in( '+46700000002' ) === true && ( $c = array_slice( $GLOBALS["elks_calls"], -1 )[0] ) && $c[0] === "POST" && $c[2]["from"] === "+46700000002" && $c[2]["to"] === "+46700000001" );

check( 'tonsignalsläget ger play med DTMF 1 efter N pauser och lever vidare', ( $d = mbp_tel_probe_caller_action( 'dtmf:6' ) ) && $d['play'] === 'sound/dtmf/PPPPPP1' && isset( $d['next']['ivr'] ) );
check( 'ogiltigt tonsignalsläge blir vanligt', isset( mbp_tel_probe_caller_action( 'dtmf:x' )['ivr'] ) );
$l = mbp_tel_probe_caller_action( 'long' ); $depth = 0; while ( isset( $l['next'] ) ) { $l = $l['next']; $depth++; }
check( 'långt läge är en kedja av block, vanligt läge ett block', $depth === 6 && mbp_tel_probe_caller_action( 'listen' )['repeat'] === 7 && ! isset( mbp_tel_probe_caller_action( 'listen' )['next'] ) );

check( 'maskinsamtal med inbyggd koppling lägger in begäran', mbp_tel_probe_call_in( '+46700000002', 'listen', '+46700000009', 8 ) === true && ( $x = get_option( 'mbp_tel_probe_ctl' ) ) && $x['to'] === '+46700000009' && $x['timeout'] === 8 );
update_option( 'mbp_tel_probe_ctl', [] );
check( 'ogiltigt kopplingsnummer avvisas innan något ringer', ( $n0 = count( $GLOBALS['elks_calls'] ) ) >= 0 && mbp_tel_probe_call_in( '+46700000002', 'listen', '123', 8 ) instanceof WP_Error && count( $GLOBALS['elks_calls'] ) === $n0 + 1 );

// På/av mot 46elks
update_option( 'mbp_tel_probe_on', 0 );
$orig = $GLOBALS['elks']['voice_start'];
check( 'start sätter voice_start till provrutten och sparar originalet', mbp_tel_probe_start() === true && str_contains( $GLOBALS['elks']['voice_start'], 'probe/start' ) && get_option( 'mbp_tel_probe_restore' ) === $orig && get_option( 'mbp_tel_probe_on' ) === 1 && get_option( 'mbp_tel_probe_until' ) > time() );
check( 'start två gånger skriver inte över originalet', mbp_tel_probe_start() === true && get_option( 'mbp_tel_probe_restore' ) === $orig );
check( 'stopp lägger tillbaka originalet ordagrant', mbp_tel_probe_stop() === true && $GLOBALS['elks']['voice_start'] === $orig && get_option( 'mbp_tel_probe_on' ) === 0 && ! get_option( 'mbp_tel_probe_restore' ) );
check( 'stopp när inget är påslaget gör inget mot 46elks', ( $n = count( $GLOBALS['elks_calls'] ) ) >= 0 && mbp_tel_probe_stop() === true && count( $GLOBALS['elks_calls'] ) === $n );

echo $fail ? "\n$fail FEL\n" : "\nAlla gröna\n";
exit( $fail ? 1 : 0 );

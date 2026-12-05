<?php
/* PHP-tester för Provitalia steg 3 (webhooks, remiss-markering, spärr mot radering) – utan WordPress/databas:
 *   php tests/provitalia/test_webhooks.php <sökväg till wordpress-plugin/mbp-portal-api>
 * Körs på servern (datorn saknar PHP). WP/WC är fejkat nedan. */
define( 'ABSPATH', '/fake/' );
$plugin_dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );
define( 'MBP_PORTAL_DIR', $plugin_dir . '/' );

/* ---------- Fejkat WordPress ---------- */
$GLOBALS['options'] = []; $GLOBALS['transients'] = []; $GLOBALS['filters'] = []; $GLOBALS['http'] = []; $GLOBALS['responses'] = [];
$GLOBALS['orders'] = []; $GLOBALS['routes'] = []; $GLOBALS['logs'] = [];
function get_option( $k, $d = false ) { return $GLOBALS['options'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['options'][ $k ] = $v; return true; }
function get_transient( $k ) { return $GLOBALS['transients'][ $k ] ?? false; }
function set_transient( $k, $v, $t = 0 ) { $GLOBALS['transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); return true; }
function wp_salt( $s = 'auth' ) { return 'test-salt-' . $s; }
function wp_json_encode( $d ) { return json_encode( $d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); }
function wp_parse_url( $u ) { return parse_url( $u ); }
function wp_http_validate_url( $u ) { $h = parse_url( $u, PHP_URL_HOST ); return $h && ! preg_match( '/^(localhost|127\.|10\.|192\.168\.)/', $h ); }
function esc_url_raw( $u ) { return (string) $u; }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function rest_ensure_response( $d ) { return $d instanceof WP_REST_Response ? $d : new WP_REST_Response( $d ); }
function rest_sanitize_boolean( $v ) { return filter_var( $v, FILTER_VALIDATE_BOOLEAN ); }
function register_rest_route( $ns, $route, $args ) { $GLOBALS['routes'][ $route ] = $args; }
function add_filter( $tag, $cb, $p = 10, $a = 1 ) { $GLOBALS['filters'][ $tag ][] = $cb; }
function add_action( $tag, $cb, $p = 10, $a = 1 ) { $GLOBALS['filters'][ $tag ][] = $cb; }
function wp_next_scheduled( $h ) { return false; }
function wp_schedule_event( $t, $r, $h ) { $GLOBALS['scheduled'][] = [ $r, $h ]; return true; }
function mbp_portal_get_current_user() { return [ 'id' => 1, 'name' => 'Ägaren', 'email' => 'agare@example.com', 'role' => 'agare' ]; }
function mbp_portal_get_client_ip() { return '203.0.113.9'; }
function current_time( $t ) { return '2026-11-06 01:00:00'; }
class Fake_WPDB { public $prefix = 'wp_'; function insert( $t, $d, $f = null ) { $GLOBALS['logs'][] = $d['action']; return 1; } }
$wpdb = new Fake_WPDB;
function wp_remote_retrieve_response_code( $r ) { return $r['response']['code'] ?? 0; }
class WP_Error { function __construct( public $code = '', public $message = '', public $data = [] ) {} function get_error_message() { return $this->message; } function status() { return $this->data['status'] ?? 0; } }
class WP_REST_Response { function __construct( public $data = null, public $status = 200 ) {} }
class WP_REST_Request implements ArrayAccess {
    function __construct( public array $params = [] ) {}
    function get_param( $k ) { return $this->params[ $k ] ?? null; }
    function offsetGet( $o ): mixed { return $this->params[ $o ] ?? null; } function offsetExists( $o ): bool { return isset( $this->params[ $o ] ); }
    function offsetSet( $o, $v ): void {} function offsetUnset( $o ): void {}
}
// Webbanrop: svar styrs av $GLOBALS['responses'] (kö av heltal eller WP_Error); standard 200.
function wp_remote_post( $url, $args ) {
    $GLOBALS['http'][] = [ 'url' => $url, 'args' => $args ];
    $r = array_shift( $GLOBALS['responses'] );
    if ( $r instanceof WP_Error ) return $r;
    return [ 'response' => [ 'code' => $r ?? 200 ] ];
}
class WC_Order {
    public array $meta = []; public array $notes = [];
    function __construct( public int $id, array $meta = [] ) { $this->meta = $meta; $GLOBALS['orders'][ $id ] = $this; }
    function get_id() { return $this->id; } function get_status() { return 'processing'; } function get_order_number() { return (string) $this->id; } function get_date_created() { return null; }
    function get_meta( $k ) { return $this->meta[ $k ] ?? ''; }
    function update_meta_data( $k, $v ) { $this->meta[ $k ] = $v; }
    function delete_meta_data( $k ) { unset( $this->meta[ $k ] ); }
    function save() {}
    function add_order_note( $t, $c = false ) { $this->notes[] = $t; }
}
function wc_get_order( $id ) { return $GLOBALS['orders'][ $id ] ?? null; }
function is_a_order( $o ) { return false; }

require $plugin_dir . '/includes/brand.php';
define( 'DAY_IN_SECONDS', 86400 );
require $plugin_dir . '/includes/partner-webhooks.php';
require $plugin_dir . '/includes/partner-results.php';
require $plugin_dir . '/includes/partner-corrections.php';
require $plugin_dir . '/includes/partner-cancel.php';
require $plugin_dir . '/includes/rest/orders.php';
require $plugin_dir . '/includes/rest/pnr.php';

$pass = 0; $fail = 0;
function t( string $name, bool $cond, $extra = '' ) {
    global $pass, $fail;
    if ( $cond ) { $pass++; echo "  ok   $name\n"; } else { $fail++; echo "  FAIL $name  -> " . ( is_string( $extra ) ? $extra : json_encode( $extra, JSON_UNESCAPED_UNICODE ) ) . "\n"; }
}
function reset_world() { $GLOBALS['options'] = []; $GLOBALS['transients'] = []; $GLOBALS['http'] = []; $GLOBALS['responses'] = []; $GLOBALS['orders'] = []; $GLOBALS['logs'] = []; }
function configure() { // adress + hemlighet via de riktiga REST-hanterarna
    $r = mbp_pv_wh_rest_put( new WP_REST_Request( [ 'url' => 'https://api.provitalia.example/hooks/mbp' ] ) );
    $s = mbp_pv_wh_rest_secret( new WP_REST_Request );
    return $s->data['secret'];
}
function mk_pv( int $id = 100 ) { return new WC_Order( $id, [ '_mbp_brand' => 'provitalia', '_mbp_partner_order_id' => 'PV-1001', '_mbp_partner_package_key' => 'obesitas', '_mbp_pnr_enc' => 'ENC', '_mbp_pnr_masked' => '19900101-****' ] ); }

echo "Hemlighet och adress\n";
reset_world();
$sec = mbp_pv_wh_generate_secret();
t( 'hemligheten har formen whsec_ + 48 hex och är slumpmässig', preg_match( '/^whsec_[a-f0-9]{48}$/', $sec ) && $sec !== mbp_pv_wh_generate_secret() );
$secret = configure();
t( 'hemligheten returneras en gång och går att dekryptera', mbp_pv_wh_secret() === $secret );
t( 'hemligheten lagras krypterad (inte i klartext)', strpos( json_encode( get_option( 'mbp_partner_webhook' ) ), substr( $secret, 6 ) ) === false );
$v = mbp_pv_wh_rest_get( new WP_REST_Request )->data;
t( 'GET visar adress, att hemlighet finns och prefix, aldrig hemligheten', $v['url'] === 'https://api.provitalia.example/hooks/mbp' && $v['hasSecret'] === true && $v['secretPrefix'] === substr( $secret, 0, 10 ) && strpos( json_encode( $v ), substr( $secret, 12 ) ) === false, $v );
foreach ( [ 'http://x.example/h' => 'http', 'https://u:p@x.example/h' => 'inloggning i adressen', 'https://localhost/h' => 'intern adress', 'https://10.0.0.5/h' => 'privat IP', 'ftp://x.example' => 'fel protokoll', 'inte-en-url' => 'ingen url', 'https://x.example/' . str_repeat( 'a', 500 ) => 'för lång' ] as $u => $why ) {
    t( "ogiltig adress avvisas: $why", mbp_pv_wh_validate_url( $u ) !== '' );
}
$r = mbp_pv_wh_rest_put( new WP_REST_Request( [ 'url' => 'http://x.example' ] ) );
t( 'PUT med http-adress: 400 och adressen ändras inte', $r instanceof WP_Error && $r->status() === 400 && mbp_pv_wh_settings()['url'] === 'https://api.provitalia.example/hooks/mbp' );
$r = mbp_pv_wh_rest_put( new WP_REST_Request( [ 'url' => '' ] ) );
t( 'tom adress tar bort adressen (hemligheten finns kvar)', $r->data['url'] === '' && $r->data['hasSecret'] === true );

echo "Signering\n";
t( 'signaturen är sha256=HMAC(hemlighet, tid.body)', mbp_pv_wh_signature( 'k', 1700000000, '{"a":1}' ) === 'sha256=' . hash_hmac( 'sha256', '1700000000.{"a":1}', 'k' ) );

echo "Händelse utan inställningar väntar\n";
reset_world();
$o = mk_pv();
$ev = mbp_pv_wh_enqueue( $o, 'referral_sent' );
t( 'inget anrop görs, händelsen väntar', $ev['status'] === 'waiting' && $ev['attempts'] === 0 && ! $GLOBALS['http'] );
t( 'händelsen sparas på ordern och ordern hamnar i kön', count( mbp_pv_wh_events( $o ) ) === 1 && get_option( 'mbp_pv_wh_queue' ) === [ 100 ] );
t( 'händelse-id har formen evt_ + 16 hex', preg_match( '/^evt_[a-f0-9]{16}$/', $ev['id'] ) === 1 );
$secret = configure();
t( 'när adress och hemlighet läggs in skickas den väntande händelsen direkt', count( $GLOBALS['http'] ) >= 1 && mbp_pv_wh_events( $o )[0]['status'] === 'delivered', mbp_pv_wh_events( $o ) );
$call = $GLOBALS['http'][0];
$body = $call['args']['body']; $h = $call['args']['headers'];
t( 'anropet går till den inlagda adressen', $call['url'] === 'https://api.provitalia.example/hooks/mbp' );
t( 'anropet följer inga omdirigeringar och avvisar osäkra adresser', $call['args']['redirection'] === 0 && $call['args']['reject_unsafe_urls'] === true );
t( 'signaturen i anropet går att verifiera med hemligheten', $h['X-MBP-Signature'] === 'sha256=' . hash_hmac( 'sha256', $h['X-MBP-Timestamp'] . '.' . $body, $secret ) );
t( 'tidsstämpeln är färsk', abs( time() - (int) $h['X-MBP-Timestamp'] ) < 5 );
t( 'rubriker: event och event-id', $h['X-MBP-Event'] === 'referral_sent' && $h['X-MBP-Event-Id'] === $ev['id'] && $h['Content-Type'] === 'application/json' );
$pl = json_decode( $body, true );
t( 'innehållet är bara event, event_id, occurred_at, partner_order_id', array_keys( $pl ) === [ 'event', 'event_id', 'occurred_at', 'partner_order_id' ] && $pl['partner_order_id'] === 'PV-1001' && $pl['event'] === 'referral_sent', $pl );
t( 'inga personuppgifter eller personnummer i anropet', ! preg_match( '/ENC|1990|Testsson|@|070/', $body . json_encode( $h ) ) );
t( 'leverans noteras på ordern', (bool) array_filter( $o->notes, fn( $n ) => strpos( $n, 'levererad' ) !== false ) );
t( 'kön töms när inget är öppet', get_option( 'mbp_pv_wh_queue' ) === [] );

echo "Omförsök och uppgivning\n";
reset_world(); $secret = configure(); $o = mk_pv();
$GLOBALS['responses'] = [ 500 ];
$ev = mbp_pv_wh_enqueue( $o, 'referral_sent' );
t( 'HTTP 500: händelsen blir pending med nytt försök om ~60 s', $ev['status'] === 'pending' && $ev['attempts'] === 1 && $ev['last_http'] === 500 && $ev['last_error'] === 'HTTP 500' && abs( $ev['next_attempt'] - ( time() + 60 ) ) <= 2, $ev );
t( 'ordern ligger kvar i kön', get_option( 'mbp_pv_wh_queue' ) === [ 100 ] );
$n = count( $GLOBALS['http'] );
t( 'cron före förfallotid gör inget', mbp_pv_wh_run_queue() === 0 && count( $GLOBALS['http'] ) === $n );
$ids = [ $ev['id'] ];
$delays = [];
for ( $i = 2; $i <= 6; $i++ ) {
    $evs = mbp_pv_wh_events( $o ); $evs[0]['next_attempt'] = time() - 1; mbp_pv_wh_save_events( $o, $evs ); // gör den förfallen
    $GLOBALS['responses'] = [ 503 ];
    mbp_pv_wh_run_queue();
    $e = mbp_pv_wh_events( $o )[0]; $delays[] = $e['next_attempt'] - time(); $ids[] = $e['id'];
}
t( 'väntetiden växer: 5 min, 30 min, 2 h, 12 h, 24 h', abs( $delays[0] - 300 ) <= 2 && abs( $delays[1] - 1800 ) <= 2 && abs( $delays[2] - 7200 ) <= 2 && abs( $delays[3] - 43200 ) <= 2 && abs( $delays[4] - 86400 ) <= 2, $delays );
t( 'samma event-id i alla försök', count( array_unique( $ids ) ) === 1 );
$evs = mbp_pv_wh_events( $o ); $evs[0]['next_attempt'] = time() - 1; mbp_pv_wh_save_events( $o, $evs );
$GLOBALS['responses'] = [ 500 ]; mbp_pv_wh_run_queue();
$e = mbp_pv_wh_events( $o )[0];
t( 'efter 7 misslyckade försök ges det upp (failed) och försöken slutar', $e['status'] === 'failed' && $e['attempts'] === 7 && $e['next_attempt'] === null, $e );
t( 'uppgivandet noteras på ordern', (bool) array_filter( $o->notes, fn( $x ) => strpos( $x, 'kom inte fram' ) !== false ) );
t( 'ordern lämnar kön', get_option( 'mbp_pv_wh_queue' ) === [] );
$n = count( $GLOBALS['http'] ); mbp_pv_wh_run_queue();
t( 'cron skickar inte en failed-händelse igen', count( $GLOBALS['http'] ) === $n );
$GLOBALS['responses'] = [ 200 ];
$e2 = mbp_pv_wh_resend( $o, $e['id'] );
t( 'manuell omsändning nollställer och levererar', $e2['status'] === 'delivered' && $e2['attempts'] === 1 && $e2['id'] === $e['id'], $e2 );
t( 'omsändning av okänd händelse ger null', mbp_pv_wh_resend( $o, 'evt_0000000000000000' ) === null );

echo "Nätverksfel och kodintervall\n";
reset_world(); configure(); $o = mk_pv();
$GLOBALS['responses'] = [ new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ) ];
$ev = mbp_pv_wh_enqueue( $o, 'referral_sent' );
t( 'timeout: pending, ingen http-kod, felet sparas', $ev['status'] === 'pending' && $ev['last_http'] === null && strpos( $ev['last_error'], 'timed out' ) !== false, $ev );
foreach ( [ 200, 201, 204 ] as $c ) { reset_world(); configure(); $o = mk_pv(); $GLOBALS['responses'] = [ $c ]; t( "HTTP $c räknas som levererat", mbp_pv_wh_enqueue( $o, 'x' )['status'] === 'delivered' ); }
foreach ( [ 301, 302, 400, 404, 500 ] as $c ) { reset_world(); configure(); $o = mk_pv(); $GLOBALS['responses'] = [ $c ]; t( "HTTP $c räknas som misslyckat (omförsök)", mbp_pv_wh_enqueue( $o, 'x' )['status'] === 'pending' ); }
reset_world(); configure(); $o = mk_pv();
$GLOBALS['transients']['mbp_pv_wh_lock'] = 1; $ev = mbp_pv_wh_enqueue( $o, 'a' ); $evs = mbp_pv_wh_events( $o );
t( 'cron kör inte parallellt (lås)', mbp_pv_wh_run_queue() === 0 );
t( 'cron-schema för 5 minuter och schemalagd händelse är registrerade', isset( apply_cron_schedules()['mbp_5min'] ) && apply_cron_schedules()['mbp_5min']['interval'] === 300 );
function apply_cron_schedules() { $s = []; foreach ( $GLOBALS['filters']['cron_schedules'] as $cb ) $s = $cb( $s ); return $s; }

echo "Remisser skickade (portalens knappar: Giddir, LabPortalen, Remisser skickade)\n";
function rq( array $p ) { return new WP_REST_Request( $p ); }
function giddir( int $id, bool $sent = true ) { return mbp_portal_set_remiss_giddir( rq( [ 'id' => $id, 'sent' => $sent ] ) ); }
function lp( int $id, bool $sent = true ) { return mbp_portal_set_remiss_lp( rq( [ 'id' => $id, 'sent' => $sent ] ) ); }
function done( int $id, bool $sent = true ) { return mbp_portal_set_remisser_done( rq( [ 'id' => $id, 'sent' => $sent ] ) ); }
reset_world(); $secret = configure();
$pv = mk_pv( 200 );
$r = giddir( 200 );
t( 'Giddir-markeringen sätts och loggas', $r->data['remissGiddirAt'] !== null && $pv->meta['_mbp_remiss_giddir_at'] !== '' && in_array( 'REMISS-GIDDIR-SATT', $GLOBALS['logs'], true ), $GLOBALS['logs'] );
t( 'Giddir-markeringen skickar ingen webhook och ändrar inte steget', ! $GLOBALS['http'] && mbp_pv_wh_events( $pv ) === [] && $r->data['provitalia']['stage'] === 'ny', $r->data );
$r = done( 200 );
t( 'Remisser skickade med bara Giddir: 409 och ingenting skickas', $r instanceof WP_Error && $r->status() === 409 && $r->code === 'mbp_remisser_missing' && ! $GLOBALS['http'] && ! isset( $pv->meta['_mbp_remisser_done_at'] ), $r );
$r = lp( 200 );
t( 'LabPortalen-markeringen sätts och loggas', $r->data['remissLpAt'] !== null && $pv->meta['_mbp_remiss_lp_at'] !== '' && in_array( 'REMISS-LP-SATT', $GLOBALS['logs'], true ) );
t( 'LabPortalen-markeringen skickar ingen webhook', ! $GLOBALS['http'] && mbp_pv_wh_events( $pv ) === [] );
$r = done( 200 );
t( 'Remisser skickade med båda markeringarna: sätts, loggas och noteras', $r instanceof WP_REST_Response && $r->data['remisserDoneAt'] !== null && $r->data['remisserDoneBy'] === 'Ägaren' && $pv->meta['_mbp_remisser_done_at'] !== '' && in_array( 'REMISSER-KLARA-SATT', $GLOBALS['logs'], true ) && (bool) array_filter( $pv->notes, fn( $n ) => strpos( $n, 'Remisser markerade som skickade' ) !== false ), $r instanceof WP_Error ? $r->message : $r->data );
t( 'webhooken referral_sent skickades och kom fram', $r->data['provitalia']['events'][0]['event'] === 'referral_sent' && $r->data['provitalia']['events'][0]['status'] === 'delivered' && count( $GLOBALS['http'] ) === 1, $r->data );
t( 'steget är remiss_skickad och partnerstatus referral_sent', $r->data['provitalia']['stage'] === 'remiss_skickad' && mbp_pv_stage( $pv ) === 'remiss_skickad' );
t( 'personnumret är kvar (raderas inte av remissmarkeringen)', $pv->meta['_mbp_pnr_enc'] === 'ENC' && $pv->meta['_mbp_pnr_masked'] === '19900101-****' && ! isset( $pv->meta['_mbp_giddir_moved_at'] ) );
$first = $pv->meta['_mbp_remisser_done_at']; $n = count( $GLOBALS['http'] );
$r = done( 200 );
t( 'markera igen: ingen ny webhook, tidpunkten oförändrad', count( $GLOBALS['http'] ) === $n && count( mbp_pv_wh_events( $pv ) ) === 1 && $pv->meta['_mbp_remisser_done_at'] === $first );
$r = giddir( 200, false );
t( 'ångra Giddir medan Remisser skickade är satt: 409', $r instanceof WP_Error && $r->status() === 409 && $r->code === 'mbp_remisser_done' && $pv->meta['_mbp_remiss_giddir_at'] !== '' );
$r = lp( 200, false );
t( 'ångra LabPortalen medan Remisser skickade är satt: 409', $r instanceof WP_Error && $r->status() === 409 && $r->code === 'mbp_remisser_done' && $pv->meta['_mbp_remiss_lp_at'] !== '' );
$r = done( 200, false );
t( 'ångra Remisser skickade efter levererad notis: 409 och markeringen ligger kvar', $r instanceof WP_Error && $r->status() === 409 && $r->code === 'mbp_provitalia_notified' && $pv->meta['_mbp_remisser_done_at'] === $first );

// utan adress: händelsen väntar och går att ångra
reset_world(); $pv = mk_pv( 300 );
giddir( 300 ); lp( 300 );
$r = done( 300 );
t( 'utan inställd adress: markeringen sätts och händelsen väntar', $r->data['provitalia']['events'][0]['status'] === 'waiting' && ! $GLOBALS['http'] && get_option( 'mbp_pv_wh_queue' ) === [ 300 ] );
$r = done( 300, false );
t( 'ångra innan notisen skickats: markeringen och händelsen tas bort', $r instanceof WP_REST_Response && ! isset( $pv->meta['_mbp_remisser_done_at'] ) && ! isset( $pv->meta['_mbp_remisser_done_by'] ) && mbp_pv_wh_events( $pv ) === [] && get_option( 'mbp_pv_wh_queue' ) === [] && in_array( 'REMISSER-KLARA-BORTTAGEN', $GLOBALS['logs'], true ), $r instanceof WP_Error ? $r->message : $r->data );
t( 'efter ångra går Giddir- och LabPortalen-markeringarna att ta bort', giddir( 300, false ) instanceof WP_REST_Response && lp( 300, false ) instanceof WP_REST_Response && ! isset( $pv->meta['_mbp_remiss_giddir_at'] ) && ! isset( $pv->meta['_mbp_remiss_lp_at'] ) );
$secret = configure();
t( 'ångrad händelse skickas aldrig senare', ! $GLOBALS['http'] );
$r = done( 300, false );
t( 'ångra när inget är satt: ingen ändring och inget fel', $r instanceof WP_REST_Response && $r->data['remisserDoneAt'] === null );

// vanliga ordrar: Giddir/LabPortalen fungerar som förut, Remisser skickade gäller bara Provitalia
reset_world(); $secret = configure();
$plain = new WC_Order( 201, [] );
$r = giddir( 201 );
t( 'vanlig order: Giddir-markeringen sätts', $r instanceof WP_REST_Response && $r->data['remissGiddirAt'] !== null && $plain->meta['_mbp_remiss_giddir_at'] !== '', $r );
t( 'vanlig order: ingen webhook och inget provitalia-objekt', ! $GLOBALS['http'] && array_key_exists( 'provitalia', $r->data ) && $r->data['provitalia'] === null && mbp_pv_wh_events( $plain ) === [] );
$r = lp( 201 );
t( 'vanlig order: LabPortalen-markeringen sätts', $r instanceof WP_REST_Response && $plain->meta['_mbp_remiss_lp_at'] !== '' );
$r = done( 201 );
t( 'vanlig order: Remisser skickade avvisas (400) och sätter inget', $r instanceof WP_Error && $r->status() === 400 && ! isset( $plain->meta['_mbp_remisser_done_at'] ) && ! $GLOBALS['http'] );
$r = giddir( 201, false );
t( 'vanlig order: ångra Giddir fungerar som förut', $r instanceof WP_REST_Response && ! isset( $plain->meta['_mbp_remiss_giddir_at'] ) );
t( 'okänd order: 404', done( 999 ) instanceof WP_Error && done( 999 )->status() === 404 );

echo "Spärr mot radering av personnummer\n";
reset_world(); $pv = mk_pv( 400 );
$r = mbp_portal_giddir_move( new WP_REST_Request( [ 'id' => 400 ] ) );
t( 'flytta till journal på Provitalia-order: 403', $r instanceof WP_Error && $r->status() === 403 && $r->code === 'mbp_provitalia_keep_pnr', $r );
t( 'personnumret och patientdata orörda', $pv->meta['_mbp_pnr_enc'] === 'ENC' && $pv->meta['_mbp_pnr_masked'] === '19900101-****' && ! isset( $pv->meta['_mbp_giddir_moved_at'] ) );

echo "Orderobjekt till portalen\n";
reset_world(); configure(); $pv = mk_pv( 500 ); $plain = new WC_Order( 501, [] );
t( 'vanlig order: null', mbp_pv_order_view( $plain ) === null );
$v = mbp_pv_order_view( $pv );
t( 'ny order: steg ny, partner-id och paketnyckel, inga händelser', $v['stage'] === 'ny' && $v['partnerOrderId'] === 'PV-1001' && $v['packageKey'] === 'obesitas' && $v['events'] === [] );
giddir( 500 ); lp( 500 ); done( 500 );
$v = mbp_pv_order_view( $pv );
t( 'efter remiss: steg remiss_skickad', $v['stage'] === 'remiss_skickad' );
$j = json_encode( $v );
t( 'händelserna innehåller varken hemlighet, adress eller signatur', ! preg_match( '/whsec|provitalia\.example|sha256|secret/', $j ), $j );
t( 'händelsens fält', array_keys( $v['events'][0] ) === [ 'id', 'event', 'status', 'attempts', 'createdAt', 'lastAttemptAt', 'lastHttp', 'lastError', 'deliveredAt' ] );

echo "REST: testanrop, omsändning, rutter\n";
reset_world();
$r = mbp_pv_wh_rest_test( new WP_REST_Request );
t( 'ping utan inställningar: 400', $r instanceof WP_Error && $r->status() === 400 );
configure(); $GLOBALS['http'] = [];
$r = mbp_pv_wh_rest_test( new WP_REST_Request );
$pl = json_decode( $GLOBALS['http'][0]['args']['body'], true );
t( 'ping lyckas och visar http-kod', $r->data === [ 'ok' => true, 'http' => 200, 'error' => '' ], $r->data );
t( 'ping innehåller inget order-id', array_keys( $pl ) === [ 'event', 'event_id', 'occurred_at' ] && $pl['event'] === 'ping' );
$GLOBALS['responses'] = [ 500 ];
$r = mbp_pv_wh_rest_test( new WP_REST_Request );
t( 'ping mot felande mottagare visar ok=false och koden', $r->data['ok'] === false && $r->data['http'] === 500 );
$pv = mk_pv( 600 ); $GLOBALS['responses'] = [ 500 ];
$ev = mbp_pv_wh_enqueue( $pv, 'referral_sent' );
$GLOBALS['responses'] = [ 200 ];
$r = mbp_pv_wh_rest_resend( new WP_REST_Request( [ 'id' => 600, 'event_id' => $ev['id'] ] ) );
t( 'omsändning via REST levererar', $r->data['status'] === 'delivered' );
t( 'omsändning av okänd order: 404', mbp_pv_wh_rest_resend( new WP_REST_Request( [ 'id' => 999, 'event_id' => $ev['id'] ] ) )->status() === 404 );
$plain = new WC_Order( 601, [] );
t( 'omsändning på vanlig order: 404', mbp_pv_wh_rest_resend( new WP_REST_Request( [ 'id' => 601, 'event_id' => $ev['id'] ] ) )->status() === 404 );
t( 'omsändning av okänd händelse: 404', mbp_pv_wh_rest_resend( new WP_REST_Request( [ 'id' => 600, 'event_id' => 'evt_0000000000000000' ] ) )->status() === 404 );
mbp_portal_register_partner_webhook_routes();
$R = $GLOBALS['routes'];
t( 'inställningarna kräver ägarrollen', $R['/partner-webhook'][0]['permission_callback'] === 'mbp_portal_agare_required' && $R['/partner-webhook'][1]['permission_callback'] === 'mbp_portal_agare_required' && $R['/partner-webhook/secret']['permission_callback'] === 'mbp_portal_agare_required' && $R['/partner-webhook/test']['permission_callback'] === 'mbp_portal_agare_required' );
t( 'omsändning kräver inloggning', $R['/orders/(?P<id>\d+)/partner-events/(?P<event_id>evt_[a-f0-9]{16})/resend']['permission_callback'] === 'mbp_portal_auth_required' );

echo "\nResultat: $pass ok, $fail fel\n";
exit( $fail ? 1 : 0 );

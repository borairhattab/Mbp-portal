<?php
/* PHP-tester för rättelse av provsvar på samma order (egen rättelse, begäran, avslag, radering) – utan WordPress/databas:
 *   php tests/provitalia/test_corrections.php <sökväg till wordpress-plugin/mbp-portal-api>
 * Körs på servern (datorn saknar PHP). WP/WC är fejkat nedan. */
define( 'ABSPATH', '/fake/wp/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'UPLOAD_ERR_OK_X', 0 );
define( 'MBP_PV_ALLOW_ANY_UPLOAD', true );
define( 'MBP_PNR_KEY_B64', base64_encode( str_repeat( 'k', 32 ) ) );
$TMP = sys_get_temp_dir() . '/mbp_pv_test_' . bin2hex( random_bytes( 4 ) );
define( 'MBP_PV_RESULT_DIR', $TMP . '/mbp-private/provitalia-results' );
$plugin_dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );
define( 'MBP_PORTAL_DIR', $plugin_dir . '/' );

/* ---------- Fejkat WordPress ---------- */
$GLOBALS['options'] = []; $GLOBALS['transients'] = []; $GLOBALS['filters'] = []; $GLOBALS['http'] = []; $GLOBALS['responses'] = [];
$GLOBALS['orders'] = []; $GLOBALS['routes'] = []; $GLOBALS['logs'] = []; $GLOBALS['sent'] = null; $GLOBALS['db'] = []; $GLOBALS['mails'] = []; $GLOBALS['events'] = []; $GLOBALS['sms'] = [];
function wp_mail( $to, $s, $b ) { $GLOBALS['mails'][] = compact( 'to', 's', 'b' ); return true; }
function mbp_portal_insert_order_event( $id, $t ) { $GLOBALS['events'][] = $id . ':' . $t; }
function mbp_alerts_settings() { return [ 'newOrderSms' => true ]; }
function mbp_alerts_send_sms( $t ) { $GLOBALS['sms'][] = $t; return true; }
function admin_email_dummy() {}
function get_option( $k, $d = false ) { return $GLOBALS['options'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['options'][ $k ] = $v; return true; }
function get_transient( $k ) { return $GLOBALS['transients'][ $k ] ?? false; }
function set_transient( $k, $v, $t = 0 ) { $GLOBALS['transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); return true; }
function wp_salt( $s = 'auth' ) { return 'test-salt-' . $s; }
function wp_json_encode( $d ) { return json_encode( $d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); }
function wp_parse_url( $u ) { return parse_url( $u ); }
function wp_http_validate_url( $u ) { return true; }
function esc_url_raw( $u ) { return (string) $u; }
function size_format( $b ) { return $b . ' B'; }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function rest_ensure_response( $d ) { return $d instanceof WP_REST_Response ? $d : new WP_REST_Response( $d ); }
function rest_sanitize_boolean( $v ) { return filter_var( $v, FILTER_VALIDATE_BOOLEAN ); }
function register_rest_route( $ns, $route, $args ) { $GLOBALS['routes'][ $route ] = $args; }
function add_filter( $tag, $cb, $p = 10, $a = 1 ) { $GLOBALS['filters'][ $tag ][] = $cb; }
function add_action( $tag, $cb, $p = 10, $a = 1 ) { $GLOBALS['filters'][ $tag ][] = $cb; }
function wp_next_scheduled( $h ) { return false; }
function wp_schedule_event( $t, $r, $h ) { return true; }
function mbp_portal_get_current_user() { return [ 'id' => 1, 'name' => 'Ägaren', 'email' => 'a@example.com', 'role' => 'agare' ]; }
function mbp_portal_write_extended_log( $a, $id, $u ) { $GLOBALS['logs'][] = $a . ':' . $id; }
function wp_remote_retrieve_response_code( $r ) { return $r['response']['code'] ?? 0; }
function wp_remote_post( $url, $args ) { $GLOBALS['http'][] = [ 'url' => $url, 'args' => $args ]; return [ 'response' => [ 'code' => 200 ] ]; }
function mbp_portal_niptonline_pnr_normalize12( $s ) { return $s; }
function mbp_portal_niptonline_pnr_luhn_ok( $s ) { return true; }
class WP_Error { function __construct( public $code = '', public $message = '', public $data = [] ) {} function get_error_message() { return $this->message; } function status() { return $this->data['status'] ?? 0; } }
class WP_REST_Response { function __construct( public $data = null, public $status = 200 ) {} }
class WP_REST_Request implements ArrayAccess {
    function __construct( public array $params = [], public array $files = [], public array $json = [] ) {}
    function get_param( $k ) { return $this->params[ $k ] ?? null; }
    function get_file_params() { return $this->files; }
    function get_json_params() { return $this->json ?: null; }
    function get_header( $k ) { return null; }
    function offsetGet( $o ): mixed { return $this->params[ $o ] ?? null; } function offsetExists( $o ): bool { return isset( $this->params[ $o ] ); }
    function offsetSet( $o, $v ): void {} function offsetUnset( $o ): void {}
}
// PDF skickas inte på riktigt i testet: anropet registreras.
function mbp_pv_send_pdf( string $pdf, string $filename, array $extra = [], bool $inline = false ): void { $GLOBALS['sent'] = compact( 'pdf', 'filename', 'extra', 'inline' ); }
class Fake_WPDB {
    public $prefix = 'wp_'; public array $log = []; public int $left = 0;
    function get_var( $q ) { if ( strpos( $q, 'SHOW TABLES' ) !== false ) return 'wp_wc_customer_lookup'; if ( strpos( $q, 'SELECT customer_id' ) !== false ) return 7; if ( strpos( $q, 'COUNT(*)' ) !== false ) return $this->left; return null; }
    function prepare( $q, ...$a ) { return vsprintf( str_replace( [ '%s', '%d' ], [ "'%s'", '%d' ], $q ), $a ); }
    function update( $t, $d, $w, $f = null, $wf = null ) { $this->log[] = 'UPDATE ' . $t . ' ' . json_encode( $d ); return 1; }
    function query( $q ) { $this->log[] = $q; return 1; }
}
$wpdb = new Fake_WPDB;
class WC_Order {
    public array $meta = []; public array $notes = []; public array $f = []; public string $status = 'processing';
    function __construct( public int $id, array $meta = [], array $f = [] ) { $this->meta = $meta; $this->f = $f; $GLOBALS['orders'][ $id ] = $this; }
    function get_id() { return $this->id; } function get_order_number() { return (string) $this->id; } function get_status() { return $this->status; }
    function get_meta( $k ) { return $this->meta[ $k ] ?? ''; }
    function update_meta_data( $k, $v ) { $this->meta[ $k ] = $v; } function delete_meta_data( $k ) { unset( $this->meta[ $k ] ); }
    function save() {} function add_order_note( $t, $c = false ) { $this->notes[] = $t; }
    function update_status( $s, $n = '' ) { $this->status = $s; if ( $n !== '' ) $this->notes[] = $n; }
    function get_date_created() { return new class { function getTimestamp() { return 1793880000; } }; }
    function __call( $n, $a ) { if ( strpos( $n, 'set_' ) === 0 ) { $this->f[ substr( $n, 4 ) ] = $a[0]; return null; } if ( strpos( $n, 'get_' ) === 0 ) return $this->f[ substr( $n, 4 ) ] ?? ''; throw new Error( "ofejkad metod $n" ); }
}
function wc_get_order( $id ) { return $GLOBALS['orders'][ $id ] ?? null; }
function wc_get_orders( $args ) {
    $out = [];
    foreach ( $GLOBALS['orders'] as $o ) {
        $v = $o->get_meta( $args['meta_key'] );
        if ( isset( $args['meta_compare'] ) && $args['meta_compare'] === 'EXISTS' ) { if ( $v !== '' ) $out[] = $o; }
        elseif ( $v === ( $args['meta_value'] ?? null ) ) $out[] = $o;
    }
    return $out;
}

require $plugin_dir . '/includes/brand.php';
require $plugin_dir . '/includes/partner-api.php';
require $plugin_dir . '/includes/partner-webhooks.php';
require $plugin_dir . '/includes/partner-results.php';
require $plugin_dir . '/includes/partner-corrections.php';
require $plugin_dir . '/includes/partner-cancel.php';


$pass = 0; $fail = 0;
function t( string $name, bool $cond, $extra = '' ) {
    global $pass, $fail;
    if ( $cond ) { $pass++; echo "  ok   $name\n"; } else { $fail++; echo "  FAIL $name  -> " . ( is_string( $extra ) ? $extra : json_encode( $extra, JSON_UNESCAPED_UNICODE ) ) . "\n"; }
}
function status_of( $pid ) { global $GLOBALS; $o = null; foreach ( $GLOBALS['orders'] as $x ) if ( $x->get_meta( '_mbp_partner_order_id' ) === $pid ) $o = $x; return mbp_partner_order_status( $o ); }
function world() {
    global $wpdb; $GLOBALS['orders'] = []; $GLOBALS['logs'] = []; $GLOBALS['http'] = []; $GLOBALS['sent'] = null; $GLOBALS['options'] = []; $GLOBALS['mails'] = []; $GLOBALS['events'] = []; $GLOBALS['sms'] = [];
    $wpdb->log = []; $wpdb->left = 0; foreach ( glob( MBP_PV_RESULT_DIR . '/*' ) ?: [] as $f ) @unlink( $f );
    $GLOBALS['options']['woocommerce_new_order_settings'] = [ 'recipient' => 'staff@example.com' ];
    configure_hook();
}
$PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\ntrailer<</Root 1 0 R/Size 4>>\n%%EOF\n";
$PDF2 = $PDF . "% rättad version 2\n";
$PDF3 = $PDF . "% rättad version 3\n";
function mk_pv( int $id = 100, array $extra = [] ) { return new WC_Order( $id, [ '_mbp_brand' => 'provitalia', '_mbp_partner_order_id' => 'PV-' . $id, '_mbp_partner_package_key' => 'obesitas', '_mbp_pnr_enc' => 'ENC', '_mbp_pnr_masked' => '19900101-****' ] + $extra, [
    'billing_first_name' => 'Test', 'billing_last_name' => 'Testsson', 'billing_email' => 'test@example.com', 'billing_phone' => '0701234567', 'total' => 1249.0 ] ); }
function upload( WC_Order $o, string $bytes, array $extra = [] ) {
    $tmp = tempnam( sys_get_temp_dir(), 'pvup' ); file_put_contents( $tmp, $bytes );
    $r = mbp_pv_rest_upload_result( new WP_REST_Request( [ 'id' => $o->get_id() ] + $extra, [ 'file' => [ 'tmp_name' => $tmp, 'error' => 0, 'size' => strlen( $bytes ), 'name' => 'svar.pdf' ] ] ) );
    @unlink( $tmp ); return $r;
}
function configure_hook() { $GLOBALS['options']['mbp_partner_webhook'] = [ 'url' => 'https://api.provitalia.example/h', 'secret_enc' => mbp_pv_wh_encrypt_secret( 'whsec_x' ), 'secret_prefix' => 'whsec_x' ]; }
function partner_get( $pid ) { $GLOBALS['sent'] = null; return mbp_pv_partner_get_result( new WP_REST_Request( [ 'partner_order_id' => $pid ] ) ); }
function partner_ack( $pid, $json = [] ) { return mbp_pv_partner_ack_result( new WP_REST_Request( [ 'partner_order_id' => $pid ], [], $json ) ); }
function creq( $pid, $json ) { return mbp_pv_partner_correction_request( new WP_REST_Request( [ 'partner_order_id' => $pid ], [], $json ) ); }
function code_of( $r ) { return $r instanceof WP_Error ? $r->status() . ':' . $r->code : ( $r instanceof WP_REST_Response ? (string) $r->status : '?' ); }
function enable( bool $on = true ) { $GLOBALS['options']['mbp_pv_corrections'] = [ 'enabled' => $on ]; }
/** En order som är uppladdad, hämtad och kvitterad (completed). */
function completed_order( int $id, string $pdf ) { $o = mk_pv( $id ); upload( $o, $pdf ); partner_get( 'PV-' . $id ); partner_ack( 'PV-' . $id ); return $o; }
function events_of( WC_Order $o ) { return array_map( fn( $e ) => $e['event'], mbp_pv_wh_events( $o ) ); }
function last_body() { $h = end( $GLOBALS['http'] ); return $h ? json_decode( $h['args']['body'], true ) : null; }

/* ============================================================ */
echo "Brytare AV (standard): inget ändras\n";
world();
$o = completed_order( 100, $PDF );
t( 'utgångsläge: completed', mbp_partner_order_status( $o ) === 'completed' );
$r = creq( 'PV-100', [ 'request_id' => 'r1', 'reason' => 'wrong_file' ] );
t( 'begäran ger 403 corrections_disabled', code_of( $r ) === '403:corrections_disabled', code_of( $r ) );
$r = upload( $o, $PDF2, [ 'correction' => true ] );
t( 'filbyte efter kvittens ger 409 mbp_acked som förut', code_of( $r ) === '409:mbp_acked', code_of( $r ) );
t( 'ordern är orörd (version 1, completed, inga begäranden)', mbp_pv_result_meta( $o )['versions'] === 1 && mbp_partner_order_status( $o ) === 'completed' && mbp_pv_corr_all( $o ) === [] );
t( 'orderobjektet visar correctionsEnabled=false', mbp_pv_order_view( $o )['correctionsEnabled'] === false && mbp_pv_order_view( $o )['correction'] === null );

echo "Begäran från Provitalia (R4, R5)\n";
world(); enable();
$o = completed_order( 100, $PDF );
$ev_before = count( mbp_pv_wh_events( $o ) );
$r = creq( 'PV-100', [ 'request_id' => 'req-1', 'reason' => 'wrong_file' ] );
t( 'R4: 201', code_of( $r ) === '201', code_of( $r ) );
$c = $r->data['correction'] ?? [];
t( 'svaret har correction med request_id, reason, requested_at, state=open', ( $c['request_id'] ?? '' ) === 'req-1' && ( $c['reason'] ?? '' ) === 'wrong_file' && ! empty( $c['requested_at'] ) && ( $c['state'] ?? '' ) === 'open', $c );
t( 'svaret innehåller inga personuppgifter', strpos( json_encode( $r->data ), 'Testsson' ) === false && strpos( json_encode( $r->data ), 'test@example.com' ) === false );
t( 'ordern är fortfarande completed medan begäran är öppen', mbp_partner_order_status( $o ) === 'completed' );
t( 'ordern har en orderanteckning', (bool) array_filter( $o->notes, fn( $n ) => strpos( $n, 'begärde rättelse' ) !== false ) );
t( 'personalen får mejl (utan personuppgifter) och portalhändelse, men inget SMS (SMS-avsändaren är NiptOnline)', count( $GLOBALS['mails'] ) === 1 && $GLOBALS['mails'][0]['to'] === 'staff@example.com' && strpos( $GLOBALS['mails'][0]['b'], 'Fel fil' ) !== false && strpos( $GLOBALS['mails'][0]['b'] . $GLOBALS['mails'][0]['s'], 'Testsson' ) === false && $GLOBALS['events'] === [ '100:correction_requested' ] && count( $GLOBALS['sms'] ) === 0 );
t( 'mejlets ämne och text använder PV-numret (PV100), inte #100', strpos( $GLOBALS['mails'][0]['s'], 'Provitalia-order PV100' ) !== false && strpos( $GLOBALS['mails'][0]['b'], 'order PV100' ) !== false && strpos( $GLOBALS['mails'][0]['s'] . $GLOBALS['mails'][0]['b'], '#100' ) === false );
t( 'ingen webhook skickas när Provitalia själva begär', count( mbp_pv_wh_events( $o ) ) === $ev_before );
$r = creq( 'PV-100', [ 'request_id' => 'req-1', 'reason' => 'wrong_file' ] );
t( 'R5: samma request_id igen ger 200', code_of( $r ) === '200', code_of( $r ) );
t( 'R5: ingen ny begäran, inget nytt mejl', count( mbp_pv_corr_all( $o ) ) === 1 && count( $GLOBALS['mails'] ) === 1 );
$r = creq( 'PV-100', [ 'request_id' => 'req-2', 'reason' => 'other' ] );
t( 'ny begäran medan en är öppen ger 409 correction_open', code_of( $r ) === '409:correction_open', code_of( $r ) );
t( 'GET order visar correction', mbp_partner_order_view( $o )['correction']['state'] === 'open' );

echo "Validering och spärrar\n";
foreach ( [
    [ 'ingen kropp', [] ],
    [ 'saknar reason', [ 'request_id' => 'x1' ] ],
    [ 'fritext som reason', [ 'request_id' => 'x1', 'reason' => 'patienten heter Anna' ] ],
    [ 'okänd reason', [ 'request_id' => 'x1', 'reason' => 'bad' ] ],
    [ 'saknar request_id', [ 'reason' => 'other' ] ],
    [ 'request_id med mellanslag', [ 'request_id' => 'a b', 'reason' => 'other' ] ],
    [ 'request_id på 65 tecken', [ 'request_id' => str_repeat( 'a', 65 ), 'reason' => 'other' ] ],
    [ 'reason som lista', [ 'request_id' => 'x1', 'reason' => [ 'other' ] ] ],
] as [ $n, $j ] ) { world(); enable(); completed_order( 100, $PDF ); $r = creq( 'PV-100', $j ); t( "ogiltigt ($n): 422 validation_failed", code_of( $r ) === '422:validation_failed', code_of( $r ) ); }
foreach ( [ 'wrong_file', 'wrong_patient', 'unreadable', 'incomplete', 'other' ] as $why ) { world(); enable(); completed_order( 100, $PDF ); $r = creq( 'PV-100', [ 'request_id' => 'r-' . $why, 'reason' => $why ] ); t( "orsak $why godkänns", code_of( $r ) === '201', code_of( $r ) ); }
world(); enable();
$r = creq( 'PV-999', [ 'request_id' => 'a', 'reason' => 'other' ] );
t( 'okänd order: 404', code_of( $r ) === '404:order_not_found', code_of( $r ) );
$o = mk_pv( 100 ); upload( $o, $PDF );
$r = creq( 'PV-100', [ 'request_id' => 'a', 'reason' => 'other' ] );
t( 'uppladdad men inte kvitterad: 409 not_correctable', code_of( $r ) === '409:not_correctable', code_of( $r ) );
$o2 = mk_pv( 101 );
$r = creq( 'PV-101', [ 'request_id' => 'a', 'reason' => 'other' ] );
t( 'inget provsvar alls: 409 not_correctable', code_of( $r ) === '409:not_correctable', code_of( $r ) );

echo "Radering väntar medan begäran är öppen\n";
world(); enable();
$o = completed_order( 100, $PDF ); creq( 'PV-100', [ 'request_id' => 'a', 'reason' => 'wrong_file' ] );
t( 'kan inte radera patientuppgifter', ! mbp_pv_can_delete_patient( $o ) && mbp_pv_wipe_patient_data( $o, 'x' ) === false );
t( 'kan inte radera PDF', ! mbp_pv_can_delete_pdf( $o ) && mbp_pv_purge_pdf( $o, 'x' ) === false );
$res = mbp_pv_delete_many( [ 100 ], 'patient', [ 'name' => 'x' ] ); $res2 = mbp_pv_delete_many( [ 100 ], 'pdf', [ 'name' => 'x' ] );
t( 'radering ger tydligt skäl', strpos( $res[0]['error'] ?? '', 'Rättelse begärd' ) !== false && strpos( $res2[0]['error'] ?? '', 'Rättelse begärd' ) !== false, [ $res, $res2 ] );
$GLOBALS['options']['mbp_pv_autodelete'] = [ 'enabled' => true, 'patient_days' => 1 ];
$o->update_meta_data( '_mbp_pv_result_acked_at', gmdate( 'c', time() - 90 * 86400 ) );
t( 'automatisk radering rör inte ordern', mbp_pv_run_cleanup() === 0 && $o->get_meta( '_mbp_pnr_enc' ) === 'ENC' && ! $o->get_meta( '_mbp_pv_result_purged_at' ) );
t( 'portalens vy: canDeletePatient/canDeletePdf är false', mbp_pv_result_view( $o )['canDeletePatient'] === false && mbp_pv_result_view( $o )['canDeletePdf'] === false );

echo "Rättelse: personalen laddar upp ny fil (R2, R3, R6, R9)\n";
world(); enable();
$o = completed_order( 100, $PDF ); $old_sha = hash( 'sha256', $PDF );
creq( 'PV-100', [ 'request_id' => 'req-1', 'reason' => 'wrong_file' ] );
$r = upload( $o, $PDF2 );
t( 'utan bekräftelse: 409 mbp_correction_confirm, inget ändras', code_of( $r ) === '409:mbp_correction_confirm' && mbp_pv_result_meta( $o )['versions'] === 1 && $o->get_meta( '_mbp_pv_result_acked_at' ) !== '', code_of( $r ) );
$http_before = count( $GLOBALS['http'] );
$r = upload( $o, $PDF2, [ 'correction' => true ] );
t( 'med bekräftelse: godkänd', $r instanceof WP_REST_Response, code_of( $r ) );
t( 'R2: ordern är result_ready igen', mbp_partner_order_status( $o ) === 'result_ready', mbp_partner_order_status( $o ) );
$v = mbp_partner_order_view( $o );
t( 'R2: result.version = 2 och corrected_at satt, sha256 för nya filen', $v['result']['version'] === 2 && ! empty( $v['result']['corrected_at'] ) && $v['result']['sha256'] === hash( 'sha256', $PDF2 ), $v );
t( 'begäran är corrected', $v['correction']['state'] === 'corrected' && $v['correction']['request_id'] === 'req-1' );
t( 'R2: webhook result_corrected skickad (ett anrop)', count( $GLOBALS['http'] ) === $http_before + 1 && last_body()['event'] === 'result_corrected', last_body() );
t( 'webhook-kroppen har bara event, event_id, occurred_at, partner_order_id', array_keys( last_body() ) === [ 'event', 'event_id', 'occurred_at', 'partner_order_id' ] && last_body()['partner_order_id'] === 'PV-100' );
t( 'inget nytt result_ready skickades', events_of( $o ) === [ 'result_ready', 'result_corrected' ], events_of( $o ) );
t( 'gamla filen är raderad från disk (en fil kvar)', count( glob( MBP_PV_RESULT_DIR . '/*.bin' ) ) === 1 );
$h = mbp_pv_result_meta( $o )['history'];
t( 'historiken har bara metadata om version 1 (sha, kvitterad)', count( $h ) === 1 && $h[0]['version'] === 1 && $h[0]['sha256'] === $old_sha && ! empty( $h[0]['acked_at'] ) && ! isset( $h[0]['file'] ), $h );
t( 'kvittens och hämtning är nollställda', $o->get_meta( '_mbp_pv_result_acked_at' ) === '' && $o->get_meta( '_mbp_pv_result_fetched_at' ) === '' );
t( 'steg i portalen: svar_uppladdat', mbp_pv_stage( $o ) === 'svar_uppladdat' );
t( 'radering är spärrad tills ny kvittens', ! mbp_pv_can_delete_patient( $o ) && ! mbp_pv_can_delete_pdf( $o ) );
t( 'ordern har anteckning om rättat provsvar', (bool) array_filter( $o->notes, fn( $n ) => strpos( $n, 'Rättat provsvar (version 2' ) !== false && strpos( $n, 'besvarad' ) !== false ) );
t( 'loggat som rättelse', in_array( 'PROVITALIA-PDF-RATTELSE:100', $GLOBALS['logs'], true ) );
$r = partner_ack( 'PV-100' );
t( 'kvittens utan hämtning: 409 not_fetched', code_of( $r ) === '409:not_fetched', code_of( $r ) );
partner_get( 'PV-100' );
t( 'GET result ger nya filen med rubrik X-MBP-Result-Version: 2 och ny sha', $GLOBALS['sent']['pdf'] === $PDF2 && $GLOBALS['sent']['extra']['X-MBP-Result-Version'] === '2' && $GLOBALS['sent']['extra']['X-MBP-Result-Sha256'] === hash( 'sha256', $PDF2 ) );
$r = partner_ack( 'PV-100', [ 'sha256' => $old_sha ] );
t( 'R9: kvittens med sha256 för gamla versionen ger 422 sha256_mismatch', code_of( $r ) === '422:sha256_mismatch', code_of( $r ) );
$r = partner_ack( 'PV-100', [ 'sha256' => hash( 'sha256', $PDF2 ) ] );
t( 'R3: kvittens med rätt sha256: 200, completed, result_version 2', $r instanceof WP_REST_Response && $r->data['status'] === 'completed' && $r->data['result_version'] === 2, $r );
t( 'R3: ordern är completed igen', mbp_partner_order_status( $o ) === 'completed' );
t( 'radering går att göra igen, räknat från den nya kvittensen', mbp_pv_can_delete_patient( $o ) && mbp_pv_can_delete_pdf( $o ) && abs( mbp_pv_ts( $r->data['acked_at'] ) - time() ) < 5 );

echo "Egen rättelse utan begäran (väg A)\n";
world(); enable();
$o = completed_order( 100, $PDF );
$r = upload( $o, $PDF2, [ 'correction' => true ] );
t( 'godkänd, result_corrected skickad', $r instanceof WP_REST_Response && events_of( $o ) === [ 'result_ready', 'result_corrected' ] );
t( 'ingen begäran skapades, orderanteckning säger egen rättelse', mbp_pv_corr_all( $o ) === [] && (bool) array_filter( $o->notes, fn( $n ) => strpos( $n, 'Egen rättelse' ) !== false ) );
t( 'ingen correction i API-vyn', ! isset( mbp_partner_order_view( $o )['correction'] ) );
partner_get( 'PV-100' ); partner_ack( 'PV-100' );
$r = upload( $o, $PDF3, [ 'correction' => 'true' ] );
t( 'en tredje version: version 3, historik med två poster', $r instanceof WP_REST_Response && mbp_pv_result_meta( $o )['versions'] === 3 && count( mbp_pv_result_meta( $o )['history'] ) === 2 );
t( 'fortfarande bara en fil på disk', count( glob( MBP_PV_RESULT_DIR . '/*.bin' ) ) === 1 );

echo "Avslag (R7)\n";
world(); enable();
$o = completed_order( 100, $PDF );
creq( 'PV-100', [ 'request_id' => 'req-1', 'reason' => 'unreadable' ] );
$before = count( $GLOBALS['http'] );
$r = mbp_pv_rest_correction_decline( new WP_REST_Request( [ 'id' => 100 ] ) );
t( 'avslag: ok, begäran declined', $r instanceof WP_REST_Response && $r->data['provitalia']['correction']['state'] === 'declined' && $r->data['provitalia']['correction']['resolvedBy'] === 'Ägaren', $r );
t( 'R7: correction_declined skickad', count( $GLOBALS['http'] ) === $before + 1 && last_body()['event'] === 'correction_declined' && last_body()['partner_order_id'] === 'PV-100' );
t( 'R7: ordern är fortfarande completed, filen oförändrad (version 1)', mbp_partner_order_status( $o ) === 'completed' && mbp_pv_result_meta( $o )['versions'] === 1 );
t( 'API-vyn visar state declined', mbp_partner_order_view( $o )['correction']['state'] === 'declined' );
t( 'radering går att göra igen', mbp_pv_can_delete_patient( $o ) );
$r = mbp_pv_rest_correction_decline( new WP_REST_Request( [ 'id' => 100 ] ) );
t( 'avslå utan öppen begäran: 409', code_of( $r ) === '409:mbp_not_allowed', code_of( $r ) );
$r = creq( 'PV-100', [ 'request_id' => 'req-1', 'reason' => 'unreadable' ] );
t( 'samma request_id efter avslag ger 200 (ingen ny begäran)', code_of( $r ) === '200' && count( mbp_pv_corr_all( $o ) ) === 1 );
$r = creq( 'PV-100', [ 'request_id' => 'req-2', 'reason' => 'incomplete' ] );
t( 'ny begäran med nytt id efter avslag: 201', code_of( $r ) === '201' && count( mbp_pv_corr_all( $o ) ) === 2 );
t( 'bara den senaste visas', mbp_partner_order_view( $o )['correction']['request_id'] === 'req-2' && mbp_pv_corr_view( $o )['count'] === 2 );
$plain = new WC_Order( 200, [] );
$r = mbp_pv_rest_correction_decline( new WP_REST_Request( [ 'id' => 200 ] ) );
t( 'avslag på vanlig order: 404', code_of( $r ) === '404:mbp_not_found', code_of( $r ) );

echo "Raderad order (R8) och raderad PDF\n";
world(); enable();
$o = completed_order( 100, $PDF );
mbp_pv_wipe_patient_data( $o, 'x' );
$r = creq( 'PV-100', [ 'request_id' => 'a', 'reason' => 'other' ] );
t( 'R8: patientuppgifter raderade: 409 result_purged', code_of( $r ) === '409:result_purged', code_of( $r ) );
$r = upload( $o, $PDF2, [ 'correction' => true ] );
t( 'filbyte på raderad order: 409', $r instanceof WP_Error && $r->status() === 409, code_of( $r ) );
world(); enable();
$o = completed_order( 101, $PDF );
mbp_pv_purge_pdf( $o, 'x' );
t( 'bara PDF raderad (patienten finns kvar): begäran godkänns', code_of( creq( 'PV-101', [ 'request_id' => 'a', 'reason' => 'wrong_file' ] ) ) === '201' );
$r = upload( $o, $PDF2, [ 'correction' => true ] );
t( 'ny fil kan laddas upp, purged-flaggan nollställs, filen går att hämta', $r instanceof WP_REST_Response && ! $o->get_meta( '_mbp_pv_result_purged_at' ) && partner_get( 'PV-101' ) === null && $GLOBALS['sent']['pdf'] === $PDF2 );

echo "Före kvittens: filbyte som förut (result_ready, inte result_corrected)\n";
world(); enable();
$o = mk_pv( 100 ); upload( $o, $PDF ); partner_get( 'PV-100' );
$r = upload( $o, $PDF2 );
t( 'byte före kvittens kräver ingen bekräftelse', $r instanceof WP_REST_Response && mbp_pv_result_meta( $o )['versions'] === 2 );
t( 'nytt result_ready, inget result_corrected', events_of( $o ) === [ 'result_ready', 'result_ready' ], events_of( $o ) );
t( 'hämtad nollställd: kvittens ger 409 not_fetched', code_of( partner_ack( 'PV-100' ) ) === '409:not_fetched' );
t( 'kvittens med gamla sha256 ger 422', code_of( partner_ack( 'PV-100', [ 'sha256' => hash( 'sha256', $PDF ) ] ) ) === '422:sha256_mismatch' );

echo "Fel patient\n";
world(); enable();
$o = completed_order( 100, $PDF );
creq( 'PV-100', [ 'request_id' => 'a', 'reason' => 'wrong_patient' ] );
t( 'mejlet varnar för avvikelse och att filen ska spärras hos Provitalia (inte raderas)', strpos( $GLOBALS['mails'][0]['b'], 'avvikelse' ) !== false && strpos( $GLOBALS['mails'][0]['b'], 'spärra' ) !== false && strpos( $GLOBALS['mails'][0]['b'], 'radera' ) === false );
t( 'portalens vy har orsaken med etikett', mbp_pv_corr_view( $o )['reasonLabel'] === 'Fel patient (avvikelse)' );

echo "Brytare och rutter\n";
world();
mbp_portal_register_partner_correction_routes();
t( 'rutterna finns', isset( $GLOBALS['routes']['/partner/orders/(?P<partner_order_id>[A-Za-z0-9._:\-]{1,64})/correction-request'], $GLOBALS['routes']['/orders/(?P<id>\d+)/provitalia/correction/decline'], $GLOBALS['routes']['/partner-corrections'] ) );
t( 'partner-rutten kräver nyckel, avslag kräver inloggning, brytaren kräver ägare', $GLOBALS['routes']['/partner/orders/(?P<partner_order_id>[A-Za-z0-9._:\-]{1,64})/correction-request']['permission_callback'] === 'mbp_partner_authenticate' && $GLOBALS['routes']['/orders/(?P<id>\d+)/provitalia/correction/decline']['permission_callback'] === 'mbp_portal_auth_required' && $GLOBALS['routes']['/partner-corrections'][1]['permission_callback'] === 'mbp_portal_agare_required' );
t( 'brytaren är AV som standard', mbp_pv_rest_corrections_get( new WP_REST_Request )->data === [ 'enabled' => false ] );
$r = mbp_pv_rest_corrections_put( new WP_REST_Request( [ 'enabled' => 'true' ] ) );
t( 'PUT slår på och loggar', $r->data === [ 'enabled' => true ] && mbp_pv_corr_enabled() && in_array( 'PROVITALIA-RATTELSE-PA:0', $GLOBALS['logs'], true ) );
$r = mbp_pv_rest_corrections_put( new WP_REST_Request( [ 'enabled' => false ] ) );
t( 'PUT slår av', $r->data === [ 'enabled' => false ] && ! mbp_pv_corr_enabled() );

echo "\nWooCommerce-status: färdigbehandlad vid kvittens\n";
world(); enable();
$o = mk_pv( 100 );
t( 'ny order: behandlas', $o->get_status() === 'processing' );
upload( $o, $PDF );
t( 'efter uppladdning, före kvittens: fortfarande behandlas', $o->get_status() === 'processing' );
partner_get( 'PV-100' );
t( 'efter hämtning, före kvittens: fortfarande behandlas', $o->get_status() === 'processing' );
partner_ack( 'PV-100' );
t( 'kvittens: completed (färdigbehandlad) med anteckning', $o->get_status() === 'completed' && (bool) array_filter( $o->notes, fn( $n ) => strpos( $n, 'Färdigbehandlad' ) !== false ) );
partner_ack( 'PV-100' );
t( 'upprepad kvittens ändrar inget', $o->get_status() === 'completed' );
creq( 'PV-100', [ 'request_id' => 'sx-1', 'reason' => 'wrong_file' ] );
t( 'öppen rättelsebegäran: tillbaka till behandlas', $o->get_status() === 'processing' );
mbp_pv_rest_correction_decline( new WP_REST_Request( [ 'id' => 100 ] ) );
t( 'avslagen begäran (filen står kvar kvitterad): completed igen', $o->get_status() === 'completed' );
creq( 'PV-100', [ 'request_id' => 'sx-2', 'reason' => 'wrong_file' ] );
upload( $o, $PDF2, [ 'correction' => true ] );
t( 'rättad fil laddad upp, ej kvitterad: behandlas', $o->get_status() === 'processing' );
partner_get( 'PV-100' ); partner_ack( 'PV-100' );
t( 'rättelsen kvitterad: completed', $o->get_status() === 'completed' );
$c = mk_pv( 101 ); upload( $c, $PDF ); partner_get( 'PV-101' ); $c->status = 'cancelled'; partner_ack( 'PV-101' );
t( 'avbruten order rörs aldrig av kvittensen', $c->status === 'cancelled' );
world(); $d = mk_pv( 102 ); $d->status = 'refunded'; upload( $d, $PDF ); partner_get( 'PV-102' ); partner_ack( 'PV-102' );
t( 'återbetald order rörs aldrig', $d->status === 'refunded' );

echo "\nResultat: $pass ok, $fail fel\n";
exit( $fail ? 1 : 0 );

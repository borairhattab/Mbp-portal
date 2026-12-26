<?php
/* PHP-tester för rättelse av provsvar på samma order (egen rättelse, begäran, avslag, radering) – utan WordPress/databas:
 *   php tests/provitalia/test_cancel.php <sökväg till wordpress-plugin/mbp-portal-api>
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
$GLOBALS['orders'] = []; $GLOBALS['deleted'] = []; $GLOBALS['routes'] = []; $GLOBALS['logs'] = []; $GLOBALS['sent'] = null; $GLOBALS['db'] = []; $GLOBALS['mails'] = []; $GLOBALS['events'] = []; $GLOBALS['sms'] = [];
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
    public $prefix = 'wp_'; public array $log = []; public int $left = 0; public int $dev = 0;
    function get_var( $q ) { if ( strpos( $q, 'mbp_deviation_reports' ) !== false && strpos( $q, 'COUNT(*)' ) !== false ) return $this->dev; if ( strpos( $q, 'SHOW TABLES' ) !== false ) return 'wp_wc_customer_lookup'; if ( strpos( $q, 'SELECT customer_id' ) !== false ) return 7; if ( strpos( $q, 'COUNT(*)' ) !== false ) return $this->left; return null; }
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
    function set_status( $s, $n = '' ) { $this->status = $s; } function delete( $force = false ) { if ( ! empty( $GLOBALS['delete_fails'] ) ) return false; unset( $GLOBALS['orders'][ $this->id ] ); $GLOBALS['deleted'][] = $this->id; return true; }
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
    $wpdb->log = []; $wpdb->left = 0; $wpdb->dev = 0; $GLOBALS['deleted'] = []; $GLOBALS['delete_fails'] = false; foreach ( glob( MBP_PV_RESULT_DIR . '/*' ) ?: [] as $f ) @unlink( $f );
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
echo "Avbryta\n";
world();
$o = mk_pv( 200, [ '_mbp_remisser_done_at' => '2026-12-02T10:00:00+00:00' ] );
$o->status = 'processing';
t( 'öppen order kan avbrytas', mbp_pv_can_cancel( $o ) && mbp_pv_cancel_flags( $o )['canCancel'] );
$r = mbp_pv_rest_cancel( new WP_REST_Request( [ 'id' => 200, 'reason' => 'test' ] ) );
t( 'avbryt ger ok', ! ( $r instanceof WP_Error ) && $r->data['ok'] === true, code_of( $r ) );
t( 'WooCommerce-status är cancelled', $o->get_status() === 'cancelled' );
t( 'Provitalia ser status cancelled', mbp_partner_order_status( $o ) === 'cancelled' );
t( 'förra statusen sparad', $o->get_meta( '_mbp_pv_cancel_prev_status' ) === 'processing' );
t( 'anledning, tid och person sparade', $o->get_meta( '_mbp_pv_cancel_reason' ) === 'test' && $o->get_meta( '_mbp_pv_cancelled_at' ) !== '' && $o->get_meta( '_mbp_pv_cancelled_by' ) === 'Ägaren' );
t( 'loggad', in_array( 'PROVITALIA-ORDER-AVBRUTEN:200', $GLOBALS['logs'], true ) );
t( 'orderanteckning finns', (bool) array_filter( $o->notes, fn( $n ) => strpos( $n, 'Order avbruten' ) === 0 ) );
t( 'inget mejl, ingen SMS, ingen webhook, ingen patientkontakt', $GLOBALS['mails'] === [] && $GLOBALS['sms'] === [] && $GLOBALS['http'] === [] );
$v = mbp_pv_order_view( $o );
t( 'portalbilden: cancelled, cancel-objekt, remissSent, canRestore', $v['cancelled'] === true && $v['cancel']['reasonLabel'] === 'Testorder' && $v['remissSent'] === true && $v['canRestore'] === true && $v['canCancel'] === false );
$r = mbp_pv_rest_cancel( new WP_REST_Request( [ 'id' => 200, 'reason' => 'test' ] ) );
t( 'avbryt igen -> 409', code_of( $r ) === '409:mbp_not_allowed', code_of( $r ) );

world();
$o = mk_pv( 201 );
$r = mbp_pv_rest_cancel( new WP_REST_Request( [ 'id' => 201, 'reason' => '' ] ) );
t( 'utan anledning -> 400', code_of( $r ) === '400:mbp_bad_request', code_of( $r ) );
$r = mbp_pv_rest_cancel( new WP_REST_Request( [ 'id' => 201, 'reason' => 'hittepå' ] ) );
t( 'okänd anledning -> 400 och ordern orörd', code_of( $r ) === '400:mbp_bad_request' && $o->get_status() === 'processing' );
$r = mbp_pv_rest_cancel( new WP_REST_Request( [ 'id' => 999, 'reason' => 'test' ] ) );
t( 'okänd order -> 404', code_of( $r ) === '404:mbp_not_found', code_of( $r ) );
$n = new WC_Order( 202, [ '_mbp_brand' => 'niptonline' ] );
$r = mbp_pv_rest_cancel( new WP_REST_Request( [ 'id' => 202, 'reason' => 'test' ] ) );
t( 'niptonline-order går inte att avbryta här (404)', code_of( $r ) === '404:mbp_not_found' && $n->get_status() === 'processing', code_of( $r ) );

echo "Spärrar för avbryt\n";
world();
$a = completed_order( 210, $PDF );
t( 'kvitterad order kan inte avbrytas', ! mbp_pv_can_cancel( $a ) && strpos( mbp_pv_cancel_block_reason( $a ), 'kvitterat' ) !== false );
world(); enable();
$c = completed_order( 211, $PDF ); creq( 'PV-211', [ 'request_id' => 'r1', 'reason' => 'wrong_file' ] );
$c->meta['_mbp_pv_result_acked_at'] = ''; // även utan kvittens: öppen rättelse spärrar
t( 'öppen rättelse spärrar avbryt', ! mbp_pv_can_cancel( $c ) && strpos( mbp_pv_cancel_block_reason( $c ), 'rättelse' ) !== false );
world();
$i = mk_pv( 212, [ '_mbp_pv_invoiced_at' => '2026-12-01T10:00:00+01:00' ] );
t( 'fakturerad order kan inte avbrytas', ! mbp_pv_can_cancel( $i ) && strpos( mbp_pv_cancel_block_reason( $i ), 'fakturerad' ) !== false );

echo "Ångra\n";
world();
$o = mk_pv( 220 ); $o->status = 'on-hold';
mbp_pv_rest_cancel( new WP_REST_Request( [ 'id' => 220, 'reason' => 'wrong_order' ] ) );
$r = mbp_pv_rest_restore( new WP_REST_Request( [ 'id' => 220 ] ) );
t( 'ångra ger ok och förra statusen tillbaka', ! ( $r instanceof WP_Error ) && $o->get_status() === 'on-hold', code_of( $r ) );
t( 'Provitalia ser ordern som öppen igen', mbp_partner_order_status( $o ) === 'received' );
t( 'avbrottsmetan borttagen', $o->get_meta( '_mbp_pv_cancelled_at' ) === '' && $o->get_meta( '_mbp_pv_cancel_reason' ) === '' && mbp_pv_cancel_view( $o ) === null );
t( 'loggad', in_array( 'PROVITALIA-ORDER-AVBROTT-ANGRAT:220', $GLOBALS['logs'], true ) );
$r = mbp_pv_rest_restore( new WP_REST_Request( [ 'id' => 220 ] ) );
t( 'ångra på öppen order -> 409', code_of( $r ) === '409:mbp_not_allowed', code_of( $r ) );
$o = mk_pv( 221 ); $o->status = 'cancelled'; // avbruten i WooCommerce, inte av oss
t( 'avbruten utanför portalen kan inte ångras här', ! mbp_pv_can_restore( $o ) );
$o = mk_pv( 222 ); mbp_pv_rest_cancel( new WP_REST_Request( [ 'id' => 222, 'reason' => 'test' ] ) ); $o->meta['_mbp_pv_data_deleted_at'] = '2026-12-03T10:00:00+00:00';
t( 'efter raderade patientuppgifter går avbrottet inte att ångra', ! mbp_pv_can_restore( $o ) );
$o = mk_pv( 223 ); $o->status = 'weird'; mbp_pv_rest_cancel( new WP_REST_Request( [ 'id' => 223, 'reason' => 'test' ] ) ); mbp_pv_restore_order( $o, [ 'name' => 'x' ] );
t( 'okänd förra status faller tillbaka till processing', $o->get_status() === 'processing' );

echo "Radera patientuppgifter och PDF på avbruten order (utan kvittens)\n";
world();
$o = mk_pv( 230 ); upload( $o, $PDF );
t( 'före avbrott: inte raderbar (inte kvitterad)', ! mbp_pv_can_delete_patient( $o ) && ! mbp_pv_can_delete_pdf( $o ) );
mbp_pv_rest_cancel( new WP_REST_Request( [ 'id' => 230, 'reason' => 'patient_declined' ] ) );
t( 'efter avbrott: båda raderbara', mbp_pv_can_delete_patient( $o ) && mbp_pv_can_delete_pdf( $o ) );
$r = mbp_pv_delete_many( [ 230 ], 'pdf', [ 'name' => 'Ägaren' ] );
t( 'PDF raderas utan kvittens', $r[0]['ok'] === true && $o->get_meta( '_mbp_pv_result_purged_at' ) !== '' && glob( MBP_PV_RESULT_DIR . '/*.pdf*' ) === [] );
$r = mbp_pv_delete_many( [ 230 ], 'patient', [ 'name' => 'Ägaren' ] );
t( 'patientuppgifter raderas utan kvittens', $r[0]['ok'] === true && $o->get_meta( '_mbp_pv_data_deleted_at' ) !== '' && $o->get_meta( '_mbp_pnr_enc' ) === '' && $o->get_billing_email() === '' );
$o = mk_pv( 231 );
$r = mbp_pv_delete_many( [ 231 ], 'patient', [ 'name' => 'Ägaren' ] );
t( 'öppen, ej avbruten order är fortfarande spärrad', $r[0]['ok'] === false && strpos( $r[0]['error'], 'inte avbruten' ) !== false, $r );

$o = mk_pv( 232 ); mbp_pv_rest_cancel( new WP_REST_Request( [ 'id' => 232, 'reason' => 'duplicate' ] ) );
t( 'avbruten order utan provsvar: canDeletePatient finns på orderobjektet (portalen har inget result-objekt)', mbp_pv_order_view( $o )['result'] === null && mbp_pv_order_view( $o )['canDeletePatient'] === true && mbp_pv_order_view( $o )['canCancel'] === false );
$o = mk_pv( 233 );
t( 'öppen order: canDeletePatient false', mbp_pv_order_view( $o )['canDeletePatient'] === false && mbp_pv_order_view( $o )['canCancel'] === true );

echo "Spärr mot uppladdning och remiss på avbruten order\n";
world();
$o = mk_pv( 240 ); mbp_pv_rest_cancel( new WP_REST_Request( [ 'id' => 240, 'reason' => 'test' ] ) );
$r = upload( $o, $PDF );
t( 'uppladdning på avbruten order -> 409 mbp_cancelled', code_of( $r ) === '409:mbp_cancelled', code_of( $r ) );
t( 'ingen PDF sparades', mbp_pv_result_meta( $o ) === null );

echo "Radera hela ordern\n";
world();
$o = mk_pv( 300, [ '_mbp_remisser_done_at' => '2026-12-02T10:00:00+00:00' ] ); upload( $o, $PDF );
$file = mbp_pv_result_meta( $o )['file'];
t( 'PDF finns på disk före radering', is_file( MBP_PV_RESULT_DIR . '/' . $file ) );
$r = mbp_pv_rest_destroy( new WP_REST_Request( [ 'id' => 300, 'confirm' => '300' ] ) );
t( 'öppen order går inte att radera helt', code_of( $r ) === '409:mbp_not_allowed' && isset( $GLOBALS['orders'][300] ), code_of( $r ) );
mbp_pv_rest_cancel( new WP_REST_Request( [ 'id' => 300, 'reason' => 'wrong_order' ] ) );
t( 'avbruten order med skickad remiss kan raderas (flaggan)', mbp_pv_cancel_flags( $o )['canDestroy'] === true && $o->get_meta( '_mbp_remisser_done_at' ) !== '' );
$r = mbp_pv_rest_destroy( new WP_REST_Request( [ 'id' => 300, 'confirm' => '999' ] ) );
t( 'fel bekräftelse -> 400 och inget raderat', code_of( $r ) === '400:mbp_confirm_mismatch' && isset( $GLOBALS['orders'][300] ) && mbp_pv_tombstone( 'PV-300' ) === null && is_file( MBP_PV_RESULT_DIR . '/' . $file ), code_of( $r ) );
$r = mbp_pv_rest_destroy( new WP_REST_Request( [ 'id' => 300, 'confirm' => '' ] ) );
t( 'tom bekräftelse -> 400', code_of( $r ) === '400:mbp_confirm_mismatch', code_of( $r ) );
$r = mbp_pv_rest_destroy( new WP_REST_Request( [ 'id' => 300, 'confirm' => 'MBP300' ] ) );
t( 'fel prefix (MBP300 på en Provitalia-order) stämmer inte -> 400, inget raderat', code_of( $r ) === '400:mbp_confirm_mismatch' && isset( $GLOBALS['orders'][300] ), code_of( $r ) );
$r = mbp_pv_rest_destroy( new WP_REST_Request( [ 'id' => 300, 'confirm' => ' pv 300 ' ] ) );
t( 'rätt etikett (PV300, med blanksteg och gemener) ger ok', ! ( $r instanceof WP_Error ) && $r->data['deleted'] === true, code_of( $r ) );
t( 'ordern är borta', ! isset( $GLOBALS['orders'][300] ) && $GLOBALS['deleted'] === [ 300 ] );
t( 'PDF-filen är raderad från disk', ! is_file( MBP_PV_RESULT_DIR . '/' . $file ) );
t( 'orderns händelser och meddelanden raderade', (bool) array_filter( $wpdb->log, fn( $q ) => strpos( $q, 'DELETE FROM wp_mbp_portal_order_events WHERE order_id = 300' ) !== false ) && (bool) array_filter( $wpdb->log, fn( $q ) => strpos( $q, 'DELETE FROM wp_mbp_portal_messages WHERE order_id = 300' ) !== false ), $wpdb->log );
t( 'patientens Analytics-rad rensad', (bool) array_filter( $wpdb->log, fn( $q ) => strpos( $q, 'DELETE FROM wp_wc_customer_lookup' ) !== false ), $wpdb->log );
t( 'loggad', in_array( 'PROVITALIA-ORDER-RADERAD:300', $GLOBALS['logs'], true ) );
$ts = mbp_pv_tombstone( 'PV-300' );
t( 'gravsten finns med bara id, paket och tider', is_array( $ts ) && $ts['package'] === 'obesitas' && ! empty( $ts['deleted_at'] ) && ! empty( $ts['cancelled_at'] ) && count( $ts ) === 4, $ts );
t( 'gravstenen innehåller inga personuppgifter', strpos( json_encode( $GLOBALS['options']['mbp_pv_tombstones'] ), 'Test' ) === false && strpos( json_encode( $GLOBALS['options']['mbp_pv_tombstones'] ), '@' ) === false );

echo "Vad Provitalia ser efter radering\n";
$r = mbp_partner_get_order( new WP_REST_Request( [ 'partner_order_id' => 'PV-300' ] ) );
t( 'GET ger 200 med status cancelled och deleted', ! ( $r instanceof WP_Error ) && $r->data['status'] === 'cancelled' && $r->data['deleted'] === true && $r->data['partner_order_id'] === 'PV-300', code_of( $r ) );
t( 'inga personuppgifter eller filer i svaret', ! isset( $r->data['result'] ) && ! isset( $r->data['patient'] ) && strpos( json_encode( $r->data ), '@' ) === false );
$r = mbp_partner_get_order( new WP_REST_Request( [ 'partner_order_id' => 'PV-OKAND' ] ) );
t( 'okänt id ger fortfarande 404', code_of( $r ) === '404:order_not_found', code_of( $r ) );
$r = partner_get( 'PV-300' );
t( 'hämta provsvar på raderad order -> 404', $r instanceof WP_Error && $r->status() === 404, code_of( $r ) );

echo "Radera hela ordern: spärrar\n";
world();
$a = completed_order( 310, $PDF ); $a->status = 'cancelled';
t( 'kvitterad order raderas inte helt, även om den är avbruten i WooCommerce', ! mbp_pv_can_destroy( $a ) && strpos( mbp_pv_destroy_block_reason( $a ), 'kvitterat' ) !== false );
world();
$i = mk_pv( 311, [ '_mbp_pv_invoiced_at' => '2026-12-01T10:00:00+01:00' ] ); $i->status = 'cancelled';
t( 'fakturerad order raderas inte helt', ! mbp_pv_can_destroy( $i ) && strpos( mbp_pv_destroy_block_reason( $i ), 'fakturerad' ) !== false );
world();
$d = mk_pv( 312 ); $d->status = 'cancelled'; $wpdb->dev = 1;
t( 'order med avvikelserapport raderas inte helt', ! mbp_pv_can_destroy( $d ) && strpos( mbp_pv_destroy_block_reason( $d ), 'avvikelse' ) !== false );
$wpdb->dev = 0;
t( 'utan avvikelse går det', mbp_pv_can_destroy( $d ) );
world();
$n = new WC_Order( 313, [ '_mbp_brand' => 'niptonline' ] ); $n->status = 'cancelled';
t( 'niptonline-order raderas aldrig här', ! mbp_pv_can_destroy( $n ) );
$r = mbp_pv_rest_destroy( new WP_REST_Request( [ 'id' => 313, 'confirm' => '313' ] ) );
t( 'niptonline-order via rutten -> 404 och kvar', code_of( $r ) === '404:mbp_not_found' && isset( $GLOBALS['orders'][313] ) );
world();
$f = mk_pv( 314 ); $f->status = 'cancelled'; $GLOBALS['delete_fails'] = true;
$r = mbp_pv_rest_destroy( new WP_REST_Request( [ 'id' => 314, 'confirm' => '314' ] ) );
t( 'misslyckas själva raderingen tas gravstenen bort igen', code_of( $r ) === '500:mbp_failed' && mbp_pv_tombstone( 'PV-314' ) === null && isset( $GLOBALS['orders'][314] ), code_of( $r ) );

echo "Rutter och behörighet\n";
mbp_portal_register_partner_cancel_routes();
$R = $GLOBALS['routes'];
t( 'tre rutter finns', isset( $R['/orders/(?P<id>\d+)/provitalia/cancel'], $R['/orders/(?P<id>\d+)/provitalia/restore'], $R['/orders/(?P<id>\d+)/provitalia/destroy'] ) );
t( 'avbryt/ångra kräver inloggad personal, radera hela kräver ägare', $R['/orders/(?P<id>\d+)/provitalia/cancel']['permission_callback'] === 'mbp_portal_auth_required' && $R['/orders/(?P<id>\d+)/provitalia/restore']['permission_callback'] === 'mbp_portal_auth_required' && $R['/orders/(?P<id>\d+)/provitalia/destroy']['permission_callback'] === 'mbp_portal_agare_required' );
t( 'inga partnerrutter för avbryt/radera (Provitalia kan inte avbryta eller radera själva)', ! array_filter( array_keys( $R ), fn( $k ) => strpos( $k, '/partner/' ) === 0 && ( strpos( $k, 'cancel' ) !== false || strpos( $k, 'destroy' ) !== false ) ) );

echo "\n$pass ok, $fail fel\n";
exit( $fail ? 1 : 0 );

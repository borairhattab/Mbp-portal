<?php
/* PHP-tester för Provitalia steg 4 (provsvar, hämtning, kvittens, radering) – utan WordPress/databas:
 *   php tests/provitalia/test_results.php <sökväg till wordpress-plugin/mbp-portal-api>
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
$GLOBALS['orders'] = []; $GLOBALS['routes'] = []; $GLOBALS['logs'] = []; $GLOBALS['sent'] = null; $GLOBALS['db'] = [];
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
function reset_world() { global $wpdb; $GLOBALS['orders'] = []; $GLOBALS['logs'] = []; $GLOBALS['http'] = []; $GLOBALS['sent'] = null; $GLOBALS['options'] = []; $wpdb->log = []; $wpdb->left = 0; foreach ( glob( MBP_PV_RESULT_DIR . '/*' ) ?: [] as $f ) @unlink( $f ); }
$PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\ntrailer<</Root 1 0 R/Size 4>>\n%%EOF\n";
function mk_pv( int $id = 100, array $extra = [] ) { return new WC_Order( $id, [ '_mbp_brand' => 'provitalia', '_mbp_partner_order_id' => 'PV-' . $id, '_mbp_partner_package_key' => 'obesitas', '_mbp_pnr_enc' => 'ENC', '_mbp_pnr_masked' => '19900101-****' ] + $extra, [
    'billing_first_name' => 'Test', 'billing_last_name' => 'Testsson', 'billing_email' => 'test@example.com', 'billing_phone' => '0701234567', 'billing_address_1' => 'Gatan 1', 'billing_city' => 'Stad', 'billing_postcode' => '12345', 'billing_country' => 'SE', 'shipping_first_name' => 'Test', 'customer_note' => 'hej', 'total' => 1249.0 ] ); }
function upload( WC_Order $o, string $bytes, string $name = 'svar.pdf' ) {
    $tmp = tempnam( sys_get_temp_dir(), 'pvup' ); file_put_contents( $tmp, $bytes );
    $r = mbp_pv_rest_upload_result( new WP_REST_Request( [ 'id' => $o->get_id() ], [ 'file' => [ 'tmp_name' => $tmp, 'error' => 0, 'size' => strlen( $bytes ), 'name' => $name ] ] ) );
    @unlink( $tmp ); return $r;
}
function configure_hook() { $GLOBALS['options']['mbp_partner_webhook'] = [ 'url' => 'https://api.provitalia.example/h', 'secret_enc' => mbp_pv_wh_encrypt_secret( 'whsec_x' ), 'secret_prefix' => 'whsec_x' ]; }
function partner_get( $pid ) { $GLOBALS['sent'] = null; return mbp_pv_partner_get_result( new WP_REST_Request( [ 'partner_order_id' => $pid ] ) ); }
function partner_ack( $pid, $json = [] ) { return mbp_pv_partner_ack_result( new WP_REST_Request( [ 'partner_order_id' => $pid ], [], $json ) ); }

echo "Kryptering och filkontroll\n";
$blob = mbp_pv_result_encrypt( $PDF );
t( 'kryptering ger data utan klartext', is_string( $blob ) && strpos( $blob, '%PDF' ) === false && strpos( $blob, 'Catalog' ) === false );
t( 'dekryptering ger tillbaka exakt samma PDF', mbp_pv_result_decrypt( $blob ) === $PDF );
$bad = $blob; $bad[ 40 ] = chr( ord( $bad[ 40 ] ) ^ 1 );
t( 'manipulerad fil avvisas', mbp_pv_result_decrypt( $bad ) === false );
t( 'för kort data avvisas', mbp_pv_result_decrypt( 'abc' ) === false );
t( 'två krypteringar av samma fil skiljer sig (slumpad nonce)', mbp_pv_result_encrypt( $PDF ) !== $blob );
t( 'giltig PDF godkänns', mbp_pv_result_validate_bytes( $PDF ) === '' );
t( 'tom fil avvisas', mbp_pv_result_validate_bytes( '' ) !== '' );
t( 'text avvisas', mbp_pv_result_validate_bytes( 'hej, jag är ingen pdf' ) !== '' );
t( 'PNG avvisas', mbp_pv_result_validate_bytes( "\x89PNG\r\n\x1a\n" . str_repeat( 'x', 50 ) ) !== '' );
t( 'Word/zip med .pdf-namn avvisas', mbp_pv_result_validate_bytes( "PK\x03\x04" . str_repeat( 'x', 50 ) ) !== '' );
t( 'exakt 10 MB godkänns, 10 MB + 1 avvisas', mbp_pv_result_validate_bytes( '%PDF-1.4' . str_repeat( ' ', MBP_PV_RESULT_MAX_BYTES - 8 ) ) === '' && strpos( mbp_pv_result_validate_bytes( '%PDF-1.4' . str_repeat( ' ', MBP_PV_RESULT_MAX_BYTES - 7 ) ), '10 MB' ) !== false );
t( 'lagringsmappen ligger utanför webbroten (ABSPATH)', strpos( mbp_pv_result_dir(), ABSPATH ) !== 0 );

echo "Uppladdning\n";
reset_world(); configure_hook();
$pv = mk_pv( 100 ); $plain = new WC_Order( 101, [] );
$r = upload( $plain, $PDF );
t( 'vanlig order: 404', $r instanceof WP_Error && $r->status() === 404 );
$r = mbp_pv_rest_upload_result( new WP_REST_Request( [ 'id' => 100 ], [] ) );
t( 'ingen fil: 400', $r instanceof WP_Error && $r->status() === 400 );
$r = upload( $pv, 'inte en pdf' );
t( 'inte en PDF: 422 och inget sparas', $r instanceof WP_Error && $r->status() === 422 && ! mbp_pv_result_meta( $pv ) && ! ( glob( MBP_PV_RESULT_DIR . '/*.bin' ) ) );
$r = upload( $pv, $PDF );
t( 'giltig PDF: svar med steg svar_uppladdat', $r instanceof WP_REST_Response && $r->data['provitalia']['stage'] === 'svar_uppladdat', $r );
$m = mbp_pv_result_meta( $pv ); $files = glob( MBP_PV_RESULT_DIR . '/*.bin' );
t( 'en krypterad fil med slumpat namn finns i lagringsmappen', count( $files ) === 1 && preg_match( '/^[a-f0-9]{32}\.bin$/', basename( $files[0] ) ) && basename( $files[0] ) === $m['file'] );
t( 'filen innehåller ingen klartext', strpos( file_get_contents( $files[0] ), '%PDF' ) === false );
t( 'filrättigheter 0600', ( fileperms( $files[0] ) & 0777 ) === 0600 );
t( 'lagringsmappen har spärrfiler', file_exists( MBP_PV_RESULT_DIR . '/.htaccess' ) && file_exists( MBP_PV_RESULT_DIR . '/index.php' ) );
t( 'metadata: storlek, sha256, uppladdad av', $m['size'] === strlen( $PDF ) && $m['sha256'] === hash( 'sha256', $PDF ) && $m['uploaded_by'] === 'Ägaren' && $m['versions'] === 1 );
t( 'webhook result_ready köades/skickades', count( $GLOBALS['http'] ) === 1 && json_decode( $GLOBALS['http'][0]['args']['body'], true )['event'] === 'result_ready' );
t( 'uppladdningen loggas', in_array( 'PROVITALIA-PDF-UPPLADDAD:100', $GLOBALS['logs'], true ) );
t( 'webhooken innehåller inget från PDF:en eller patienten', ! preg_match( '/Test|PDF|sha256|@/', $GLOBALS['http'][0]['args']['body'] ) );
$old = $m['file'];
$r = upload( $pv, $PDF . "% ny version\n" );
$m2 = mbp_pv_result_meta( $pv );
t( 'byta fil: den gamla raderas, den nya sparas, versionen räknas upp', ! file_exists( MBP_PV_RESULT_DIR . '/' . $old ) && count( glob( MBP_PV_RESULT_DIR . '/*.bin' ) ) === 1 && $m2['versions'] === 2 && $m2['sha256'] !== $m['sha256'] );
t( 'byta fil skickar en ny result_ready', count( $GLOBALS['http'] ) === 2 );

echo "Provitalia hämtar\n";
reset_world(); configure_hook(); $pv = mk_pv( 200 ); $plain = new WC_Order( 201, [ '_mbp_brand' => 'minablodprover' ] );
$r = partner_get( 'PV-200' );
t( 'ingen fil än: 404 result_not_ready', $r instanceof WP_Error && $r->code === 'result_not_ready' && $r->status() === 404 );
$r = partner_get( 'NOPE' );
t( 'okänd order: 404', $r instanceof WP_Error && $r->code === 'order_not_found' );
upload( $pv, $PDF ); $sha = hash( 'sha256', $PDF );
$r = partner_get( 'PV-200' );
t( 'hämtning skickar exakt PDF:en', $r === null && $GLOBALS['sent']['pdf'] === $PDF );
t( 'kontrollsumma i rubrik, hämtas som bilaga', $GLOBALS['sent']['extra']['X-MBP-Result-Sha256'] === $sha && $GLOBALS['sent']['inline'] === false && $GLOBALS['sent']['filename'] === 'provsvar-PV-200.pdf' );
t( 'första hämtningen markeras och noteras', $pv->get_meta( '_mbp_pv_result_fetched_at' ) !== '' && (bool) array_filter( $pv->notes, fn( $n ) => strpos( $n, 'hämtade' ) !== false ) );
$n = count( $pv->notes ); $r = partner_get( 'PV-200' );
t( 'flera hämtningar tillåtna, ingen ny notering', $GLOBALS['sent']['pdf'] === $PDF && count( $pv->notes ) === $n );
$file = MBP_PV_RESULT_DIR . '/' . mbp_pv_result_meta( $pv )['file']; $keep = file_get_contents( $file );
file_put_contents( $file, substr( $keep, 0, -3 ) . 'xyz' );
$r = partner_get( 'PV-200' );
t( 'skadad/manipulerad fil: 500 och inget skickas', $r instanceof WP_Error && $r->status() === 500 && $GLOBALS['sent'] === null );
file_put_contents( $file, $keep );

echo "Kvittens\n";
reset_world(); configure_hook(); $pv = mk_pv( 300 );
$r = partner_ack( 'PV-300' );
t( 'kvittens utan fil: 404', $r instanceof WP_Error && $r->status() === 404 );
upload( $pv, $PDF ); $sha = hash( 'sha256', $PDF );
$r = partner_ack( 'PV-300' );
t( 'kvittens före hämtning: 409 not_fetched', $r instanceof WP_Error && $r->code === 'not_fetched' && $r->status() === 409 );
partner_get( 'PV-300' );
$r = partner_ack( 'PV-300', [ 'sha256' => str_repeat( 'a', 64 ) ] );
t( 'fel kontrollsumma: 422 och ingen kvittens', $r instanceof WP_Error && $r->status() === 422 && ! $pv->get_meta( '_mbp_pv_result_acked_at' ) );
$r = partner_ack( 'PV-300', [ 'sha256' => strtoupper( $sha ) ] );
t( 'rätt kontrollsumma (skiftlägesokänslig): kvitterad, status completed', $r instanceof WP_REST_Response && $r->data['status'] === 'completed' && $pv->get_meta( '_mbp_pv_result_acked_at' ) !== '', $r );
t( 'svaret anger hur länge PDF:en finns (10 dagar)', abs( strtotime( $r->data['result_available_until'] ) - strtotime( $r->data['acked_at'] ) - 10 * DAY_IN_SECONDS ) <= 1 );
$first = $r->data['acked_at'];
$r = partner_ack( 'PV-300' );
t( 'kvittens igen: samma tidpunkt (idempotent)', $r->data['acked_at'] === $first );
t( 'kvittensen noteras', (bool) array_filter( $pv->notes, fn( $n ) => strpos( $n, 'kvitterat' ) !== false ) );
t( 'ingenting raderades av kvittensen (patientuppgifter och personnummer kvar)', $pv->get_billing_email() === 'test@example.com' && $pv->get_meta( '_mbp_pnr_enc' ) === 'ENC' && count( glob( MBP_PV_RESULT_DIR . '/*.bin' ) ) === 1 );
$r = upload( $pv, $PDF );
t( 'efter kvittens går filen inte att byta (409)', $r instanceof WP_Error && $r->status() === 409 );

echo "Statuskedja och vyer\n";
reset_world(); configure_hook(); $pv = mk_pv( 400 );
$st = fn() => [ mbp_pv_stage( $pv ), mbp_partner_order_status( $pv ) ];
t( 'ny order', $st() === [ 'ny', 'received' ] );
$pv->update_meta_data( '_mbp_remiss_giddir_at', '2026-11-06 10:00:00' );
t( 'bara Giddir-markeringen ändrar inte steget', $st() === [ 'ny', 'received' ] );
$pv->update_meta_data( '_mbp_remisser_done_at', '2026-11-06 10:30:00' ); // "Remisser skickade" (Giddir + LabPortalen)
t( 'efter remiss', $st() === [ 'remiss_skickad', 'referral_sent' ] );
upload( $pv, $PDF );
t( 'efter uppladdning', $st() === [ 'svar_uppladdat', 'result_ready' ] );
$v = mbp_partner_order_view( $pv );
t( 'partnern ser kontrollsumma, storlek och tid för filen', $v['result']['sha256'] === hash( 'sha256', $PDF ) && $v['result']['size'] === strlen( $PDF ) && isset( $v['result']['uploaded_at'] ) );
t( 'partnern ser aldrig filnamn eller sökväg', ! preg_match( '/\.bin|mbp-private|file/', json_encode( $v ) ) );
$rv = mbp_pv_result_view( $pv );
t( 'ingen varning direkt efter uppladdning', $rv['noAckWarning'] === false && $rv['canDeletePatient'] === false && $rv['canDeletePdf'] === false );
$m = mbp_pv_result_meta( $pv ); $m['uploaded_at'] = gmdate( 'c', time() - 4 * DAY_IN_SECONDS ); $pv->update_meta_data( '_mbp_pv_result', json_encode( $m ) );
t( 'varning när det gått mer än 3 dagar utan kvittens', mbp_pv_result_view( $pv )['noAckWarning'] === true );
$m['uploaded_at'] = gmdate( 'c', time() - 2 * DAY_IN_SECONDS ); $pv->update_meta_data( '_mbp_pv_result', json_encode( $m ) );
t( 'ingen varning vid 2 dagar', mbp_pv_result_view( $pv )['noAckWarning'] === false );
$m['uploaded_at'] = gmdate( 'c', time() - 4 * DAY_IN_SECONDS ); $pv->update_meta_data( '_mbp_pv_result', json_encode( $m ) );
partner_get( 'PV-400' ); partner_ack( 'PV-400' );
$rv = mbp_pv_result_view( $pv );
t( 'efter kvittens: steg hamtat, completed, ingen varning, kan raderas', mbp_pv_stage( $pv ) === 'hamtat' && mbp_partner_order_status( $pv ) === 'completed' && $rv['noAckWarning'] === false && $rv['canDeletePatient'] && $rv['canDeletePdf'] );
t( 'deleteAfter = kvittens + 10 dagar', abs( strtotime( $rv['deleteAfter'] ) - strtotime( $rv['ackedAt'] ) - 10 * DAY_IN_SECONDS ) <= 1 );

echo "Manuell radering: patientuppgifter\n";
reset_world(); configure_hook(); $a = mk_pv( 500, [ '_mbp_pv_body_enc' => 'BODYENC' ] ); $b = mk_pv( 501 ); $c = mk_pv( 502 );
foreach ( [ $a, $b ] as $o ) { upload( $o, $PDF ); partner_get( 'PV-' . $o->get_id() ); partner_ack( 'PV-' . $o->get_id() ); }
upload( $c, $PDF ); // ej kvitterad
$op = mbp_portal_get_current_user();
$r = mbp_pv_delete_many( [ 502 ], 'patient', $op );
t( 'ej kvitterad order går inte att radera (och inget ändras)', $r[0]['ok'] === false && strpos( $r[0]['error'], 'Inte kvitterad' ) !== false && $c->get_billing_email() === 'test@example.com' && $c->get_meta( '_mbp_pnr_enc' ) === 'ENC' );
$wpdb->left = 0;
$r = mbp_pv_delete_many( [ 500 ], 'patient', $op );
t( 'kvitterad order raderas', $r[0]['ok'] === true );
$flds = [ 'billing_first_name', 'billing_last_name', 'billing_email', 'billing_phone', 'billing_address_1', 'billing_city', 'billing_postcode', 'shipping_first_name', 'customer_note' ];
t( 'alla personuppgifter är tomma', ! array_filter( $flds, fn( $f ) => $a->f[ $f ] !== '' ), $a->f );
t( 'personnumret (krypterat och maskerat) är borta', $a->get_meta( '_mbp_pnr_enc' ) === '' && $a->get_meta( '_mbp_pnr_masked' ) === '' );
t( 'längd/vikt (krypterade) är borta', $a->get_meta( '_mbp_pv_body_enc' ) === '' );
t( 'ordernummer, paket, belopp och partner-id finns kvar (fakturaunderlag)', $a->get_order_number() === '500' && $a->get_meta( '_mbp_partner_package_key' ) === 'obesitas' && $a->f['total'] === 1249.0 && $a->get_meta( '_mbp_partner_order_id' ) === 'PV-500' );
t( 'raderingen märks med tid och vem, steget är raderad', $a->get_meta( '_mbp_pv_data_deleted_at' ) !== '' && $a->get_meta( '_mbp_pv_data_deleted_by' ) === 'Ägaren' && mbp_pv_stage( $a ) === 'raderad' );
t( 'noteras och loggas', (bool) array_filter( $a->notes, fn( $n ) => strpos( $n, 'Patientuppgifter raderade' ) !== false ) && in_array( 'PROVITALIA-RADERING:500', $GLOBALS['logs'], true ) );
t( 'analystabellens kundrad rensas när ingen annan order pekar på den', (bool) array_filter( $wpdb->log, fn( $l ) => strpos( $l, 'DELETE FROM wp_wc_customer_lookup' ) !== false ) );
$wpdb->log = []; $wpdb->left = 2;
mbp_pv_delete_many( [ 501 ], 'patient', $op );
t( 'analystabellens kundrad behålls om en annan order fortfarande pekar på den', ! array_filter( $wpdb->log, fn( $l ) => strpos( $l, 'DELETE FROM' ) !== false ) && (bool) array_filter( $wpdb->log, fn( $l ) => strpos( $l, 'UPDATE wp_wc_order_stats' ) !== false ) );
$r = mbp_pv_delete_many( [ 500 ], 'patient', $op );
t( 'redan raderad: hoppas över', $r[0]['ok'] === false && $r[0]['error'] === 'Redan raderad' );
t( 'PDF:en finns kvar efter att patientuppgifterna raderats (Provitalia kan hämta igen)', mbp_pv_can_delete_pdf( $a ) && partner_get( 'PV-500' ) === null && $GLOBALS['sent']['pdf'] === $PDF );
$v = mbp_pv_order_view( $a );
t( 'orderobjektet: patientDeletedAt satt', $v['patientDeletedAt'] !== null && $v['stage'] === 'raderad' );

echo "Manuell radering: PDF\n";
reset_world(); configure_hook(); $a = mk_pv( 600 ); $c = mk_pv( 601 );
upload( $a, $PDF ); partner_get( 'PV-600' ); upload( $c, $PDF );
$r = mbp_pv_delete_many( [ 600 ], 'pdf', $op );
t( 'PDF går inte att radera före kvittens', $r[0]['ok'] === false && count( glob( MBP_PV_RESULT_DIR . '/*.bin' ) ) === 2 );
partner_ack( 'PV-600' );
$file = MBP_PV_RESULT_DIR . '/' . mbp_pv_result_meta( $a )['file'];
$r = mbp_pv_delete_many( [ 600 ], 'pdf', $op );
t( 'efter kvittens: filen raderas från servern', $r[0]['ok'] === true && ! file_exists( $file ) && count( glob( MBP_PV_RESULT_DIR . '/*.bin' ) ) === 1 );
t( 'purged_at satt, filreferensen tom, noterat och loggat', $a->get_meta( '_mbp_pv_result_purged_at' ) !== '' && mbp_pv_result_meta( $a )['file'] === '' && in_array( 'PROVITALIA-PDF-RADERING:600', $GLOBALS['logs'], true ) );
$r = partner_get( 'PV-600' );
t( 'Provitalia får 410 Gone efter radering', $r instanceof WP_Error && $r->status() === 410 && $r->code === 'result_purged' );
t( 'patientuppgifterna är orörda av PDF-raderingen', $a->get_billing_email() === 'test@example.com' && $a->get_meta( '_mbp_pnr_enc' ) === 'ENC' );
t( 'partnerns vy visar inget resultat när filen raderats', ! isset( mbp_partner_order_view( $a )['result'] ) );
$r = mbp_pv_delete_many( [ 600 ], 'pdf', $op );
t( 'redan raderad PDF: hoppas över', $r[0]['ok'] === false && $r[0]['error'] === 'Redan raderad' );
$r = mbp_pv_delete_many( [ 999 ], 'pdf', $op );
t( 'order utan fil/okänd: hoppas över', $r[0]['ok'] === false );

echo "Flera ordrar åt gången\n";
reset_world(); configure_hook(); $o = [];
foreach ( [ 700, 701, 702, 703 ] as $id ) { $o[ $id ] = mk_pv( $id ); upload( $o[ $id ], $PDF ); }
foreach ( [ 700, 701, 702 ] as $id ) { partner_get( "PV-$id" ); partner_ack( "PV-$id" ); } // 703 ej kvitterad
$plain = new WC_Order( 704, [] );
$r = mbp_pv_rest_delete_bulk( new WP_REST_Request( [ 'order_ids' => [ 700, 701, 703, 704, 999, 700 ], 'what' => 'patient' ] ) );
t( '2 raderade, 3 hoppade över (703 ej kvitterad, 704 ej Provitalia, 999 saknas); dubblett räknas en gång', $r->data['deleted'] === 2 && $r->data['skipped'] === 3 && count( $r->data['results'] ) === 5, $r->data );
t( 'varje order får sitt eget resultat med orsak', $r->data['results'][2]['id'] === 703 && $r->data['results'][2]['error'] === 'Inte kvitterad av Provitalia och inte avbruten' && $r->data['results'][3]['error'] === 'Hittades inte' );
t( 'rätt ordrar raderade, övriga orörda', $o[700]->get_billing_email() === '' && $o[701]->get_billing_email() === '' && $o[702]->get_billing_email() === 'test@example.com' && $o[703]->get_billing_email() === 'test@example.com' && $plain->get_meta( '_mbp_pv_data_deleted_at' ) === '' );
$r = mbp_pv_rest_delete_bulk( new WP_REST_Request( [ 'order_ids' => [], 'what' => 'patient' ] ) );
t( 'tom lista: 400', $r instanceof WP_Error && $r->status() === 400 );
$r = mbp_pv_rest_delete_bulk( new WP_REST_Request( [ 'order_ids' => [ 700, 701, 702 ], 'what' => 'pdf' ] ) );
t( 'flera PDF-filer åt gången', $r->data['deleted'] === 3 && count( glob( MBP_PV_RESULT_DIR . '/*.bin' ) ) === 1 );
$ids = range( 1, 130 ); $r = mbp_pv_delete_many( $ids, 'patient', $op );
t( 'högst 100 ordrar per anrop', count( $r ) === 100 );
$r = mbp_pv_rest_delete_one( new WP_REST_Request( [ 'id' => 703, 'what' => 'patient' ] ) );
t( 'radera en enskild order som inte är kvitterad: 409', $r instanceof WP_Error && $r->status() === 409 );
$r = mbp_pv_rest_delete_one( new WP_REST_Request( [ 'id' => 702, 'what' => 'patient' ] ) );
t( 'radera en enskild order: ok och uppdaterad vy', $r instanceof WP_REST_Response && $r->data['ok'] === true && $r->data['provitalia']['stage'] === 'raderad' );

echo "Automatisk radering (av som standard)\n";
reset_world(); configure_hook(); $o = [];
foreach ( [ 800, 801, 802 ] as $id ) { $o[ $id ] = mk_pv( $id ); upload( $o[ $id ], $PDF ); partner_get( "PV-$id" ); }
partner_ack( 'PV-800' ); partner_ack( 'PV-801' ); // 802 ej kvitterad
$o[800]->update_meta_data( '_mbp_pv_result_acked_at', gmdate( 'c', time() - 40 * DAY_IN_SECONDS ) );
$o[801]->update_meta_data( '_mbp_pv_result_acked_at', gmdate( 'c', time() - 12 * DAY_IN_SECONDS ) );
$o[802]->update_meta_data( '_mbp_remiss_giddir_at', 'x' );
t( 'standard: avstängd, 30 dagar', mbp_pv_autodelete_settings() === [ 'enabled' => false, 'patient_days' => 30 ] );
t( 'avstängd: ingenting raderas, även för gamla ordrar', mbp_pv_run_cleanup() === 0 && $o[800]->get_billing_email() === 'test@example.com' && count( glob( MBP_PV_RESULT_DIR . '/*.bin' ) ) === 3 );
$r = mbp_pv_rest_autodelete_put( new WP_REST_Request( [ 'enabled' => true, 'patient_days' => 0 ] ) );
t( 'ogiltigt antal dagar avvisas', $r instanceof WP_Error && $r->status() === 400 && ! mbp_pv_autodelete_settings()['enabled'] );
$r = mbp_pv_rest_autodelete_put( new WP_REST_Request( [ 'enabled' => true, 'patient_days' => 5000 ] ) );
t( 'för många dagar avvisas', $r instanceof WP_Error );
$r = mbp_pv_rest_autodelete_put( new WP_REST_Request( [ 'enabled' => true, 'patient_days' => 30 ] ) );
t( 'påslagen via REST', $r->data === [ 'enabled' => true, 'patient_days' => 30 ] );
$n = mbp_pv_run_cleanup();
t( '800 (40 dagar): PDF och patientuppgifter raderas', $o[800]->get_meta( '_mbp_pv_result_purged_at' ) !== '' && $o[800]->get_billing_email() === '' );
t( '801 (12 dagar): bara PDF raderas, patientuppgifterna finns kvar', $o[801]->get_meta( '_mbp_pv_result_purged_at' ) !== '' && $o[801]->get_billing_email() === 'test@example.com' );
t( '802 (ej kvitterad): orörd', $o[802]->get_meta( '_mbp_pv_result_purged_at' ) === '' && $o[802]->get_billing_email() === 'test@example.com' && $n === 3, $n );
t( 'raderingen anger "automatisk radering" som utförare', $o[800]->get_meta( '_mbp_pv_data_deleted_by' ) === 'automatisk radering' );
$n = mbp_pv_run_cleanup();
t( 'ny körning gör inget mer (idempotent)', $n === 0 );
mbp_pv_rest_autodelete_put( new WP_REST_Request( [ 'enabled' => false, 'patient_days' => 30 ] ) );
$o[802]->update_meta_data( '_mbp_pv_result_acked_at', gmdate( 'c', time() - 99 * DAY_IN_SECONDS ) );
t( 'avstängd igen: inget raderas', mbp_pv_run_cleanup() === 0 && $o[802]->get_billing_email() === 'test@example.com' );

echo "Personal: visa PDF\n";
reset_world(); configure_hook(); $pv = mk_pv( 900 ); $plain = new WC_Order( 901, [] );
$r = mbp_pv_rest_view_result( new WP_REST_Request( [ 'id' => 901 ] ) );
t( 'vanlig order: 404', $r instanceof WP_Error && $r->status() === 404 );
$r = mbp_pv_rest_view_result( new WP_REST_Request( [ 'id' => 900 ] ) );
t( 'ingen fil: 404', $r instanceof WP_Error && $r->status() === 404 );
upload( $pv, $PDF ); $GLOBALS['sent'] = null;
mbp_pv_rest_view_result( new WP_REST_Request( [ 'id' => 900 ] ) );
t( 'visas inline och loggas', $GLOBALS['sent']['pdf'] === $PDF && $GLOBALS['sent']['inline'] === true && in_array( 'PROVITALIA-PDF-VISNING:900', $GLOBALS['logs'], true ) );
t( 'personalens visning räknas inte som att Provitalia hämtat', $pv->get_meta( '_mbp_pv_result_fetched_at' ) === '' );

echo "Rutter och behörigheter\n";
mbp_portal_register_partner_result_routes(); $R = $GLOBALS['routes'];
t( 'uppladdning/visning och radering kräver inloggning', $R['/orders/(?P<id>\d+)/provitalia/result'][0]['permission_callback'] === 'mbp_portal_auth_required' && $R['/orders/(?P<id>\d+)/provitalia/result'][1]['permission_callback'] === 'mbp_portal_auth_required' && $R['/orders/(?P<id>\d+)/provitalia/delete']['permission_callback'] === 'mbp_portal_auth_required' && $R['/provitalia/delete-bulk']['permission_callback'] === 'mbp_portal_auth_required' );
t( 'automatisk radering kan bara ställas av ägaren', $R['/partner-autodelete'][0]['permission_callback'] === 'mbp_portal_agare_required' && $R['/partner-autodelete'][1]['permission_callback'] === 'mbp_portal_agare_required' );
t( 'hämta och kvittera kräver partnerns API-nyckel', $R['/partner/orders/(?P<partner_order_id>[A-Za-z0-9._:\-]{1,64})/result']['permission_callback'] === 'mbp_partner_authenticate' && $R['/partner/orders/(?P<partner_order_id>[A-Za-z0-9._:\-]{1,64})/result/ack']['permission_callback'] === 'mbp_partner_authenticate' );

// städa
foreach ( glob( MBP_PV_RESULT_DIR . '/{,.}*', GLOB_BRACE ) ?: [] as $f ) if ( is_file( $f ) ) @unlink( $f );
@rmdir( MBP_PV_RESULT_DIR ); @rmdir( dirname( MBP_PV_RESULT_DIR ) ); @rmdir( $TMP );
echo "\nResultat: $pass ok, $fail fel\n";
exit( $fail ? 1 : 0 );

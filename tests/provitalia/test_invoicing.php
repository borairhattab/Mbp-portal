<?php
/* PHP-tester för Provitalia steg 5 (faktureringsunderlag) – utan WordPress/databas:
 *   php tests/provitalia/test_invoicing.php <sökväg till wordpress-plugin/mbp-portal-api>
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
function wp_timezone() { return new DateTimeZone( 'Europe/Stockholm' ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
// De riktiga tidshjälparna hämtas ur db.php (som inte går att läsa in utan WordPress) och körs oförändrade.
$dbsrc = file_get_contents( $plugin_dir . '/includes/db.php' );
foreach ( [ 'mbp_portal_wp_datetime_to_iso', 'mbp_portal_wc_datetime_to_iso' ] as $fn ) {
    if ( ! preg_match( '/^function ' . $fn . '\(.*?^}$/ms', $dbsrc, $mm ) ) { echo "FAIL kunde inte läsa $fn ur db.php\n"; exit( 1 ); }
    eval( $mm[0] );
}
class Inv_Item { function __construct( public string $n ) {} function get_name() { return $this->n; } }
class Inv_Order extends WC_Order {
    function get_date_created() { $ts = $this->f['ts']; return new class( $ts ) extends DateTime { function __construct( private int $t ) { parent::__construct( '@' . $t ); } }; }
    function get_items() { return [ new Inv_Item( $this->f['pkgname'] ?? 'Paket' ) ]; }
    function get_total_tax() { return $this->f['tax'] ?? 0; }
    function get_currency() { return 'SEK'; }
}
function wc_get_order( $id ) { return $GLOBALS['orders'][ $id ] ?? null; }
function wc_get_orders( $args ) {
    $out = [];
    [ $from, $to ] = array_map( 'intval', explode( '...', $args['date_created'] ?? '0...99999999999' ) );
    foreach ( $GLOBALS['orders'] as $o ) {
        if ( $o->get_meta( $args['meta_key'] ) !== $args['meta_value'] ) continue;
        $ts = $o->f['ts'] ?? 0; if ( $ts < $from || $ts > $to ) continue;
        $out[] = ( $args['return'] ?? '' ) === 'ids' ? $o->get_id() : $o;
    }
    return $out;
}

require $plugin_dir . '/includes/brand.php';
require $plugin_dir . '/includes/partner-api.php';
require $plugin_dir . '/includes/partner-webhooks.php';
require $plugin_dir . '/includes/partner-results.php';
require $plugin_dir . '/includes/partner-corrections.php';
require $plugin_dir . '/includes/partner-cancel.php';
require $plugin_dir . '/includes/partner-invoicing.php';

$pass = 0; $fail = 0;
function t( string $name, bool $cond, $extra = '' ) {
    global $pass, $fail;
    if ( $cond ) { $pass++; echo "  ok   $name\n"; } else { $fail++; echo "  FAIL $name  -> " . ( is_string( $extra ) ? $extra : json_encode( $extra, JSON_UNESCAPED_UNICODE ) ) . "\n"; }
}
function ts( string $local ) { return ( new DateTimeImmutable( $local, new DateTimeZone( 'Europe/Stockholm' ) ) )->getTimestamp(); }
function reset_world() { $GLOBALS['orders'] = []; $GLOBALS['logs'] = []; $GLOBALS['options'] = []; }
function inv_order( int $id, string $local, float $total, string $pkg = 'obesitas', array $meta = [], string $name = '' ) {
    return new Inv_Order( $id, [ '_mbp_brand' => 'provitalia', '_mbp_partner_order_id' => 'PV-' . $id, '_mbp_partner_package_key' => $pkg ] + $meta,
        [ 'ts' => ts( $local ), 'total' => $total, 'pkgname' => $name ?: ucfirst( $pkg ), 'billing_first_name' => 'Hemlig', 'billing_email' => 'hemlig@example.com' ] );
}
function api( string $month = '' ) { return mbp_pv_rest_invoicing( new WP_REST_Request( $month === '' ? [] : [ 'month' => $month ] ) ); }
function mark( array $ids, bool $inv, string $ref = '' ) { return mbp_pv_rest_invoicing_mark( new WP_REST_Request( [ 'order_ids' => $ids, 'invoiced' => $inv, 'reference' => $ref ] ) ); }

echo "Månadsintervall\n";
$r = mbp_pv_invoice_month_range( '2026-11' );
t( 'november 2026 börjar 1 nov 00:00 svensk tid', $r[0] === ts( '2026-11-01 00:00:00' ) );
t( 'november slutar 30 nov 23:59:59 svensk tid', $r[1] === ts( '2026-11-30 23:59:59' ) );
$r = mbp_pv_invoice_month_range( '2026-03' );
t( 'mars (sommartidsbyte) är 31 dagar minus en timme, inte 31*24', $r[1] - $r[0] + 1 === 31 * 86400 - 3600, $r[1] - $r[0] + 1 );
t( 'december går över årsskiftet', mbp_pv_invoice_month_range( '2026-12' )[1] === ts( '2026-12-31 23:59:59' ) );
foreach ( [ '2026-13', '2026-00', '26-11', '2026-1', '2026-11-01', '', 'abc', '1999-05', '2101-01', "2026-11\n" ] as $bad ) t( 'ogiltig månad avvisas: ' . json_encode( $bad ), mbp_pv_invoice_month_range( $bad ) === null );
t( 'ogiltig månad i anropet ger 400', ( $e = api( '2026-99' ) ) instanceof WP_Error && $e->status() === 400 );
t( 'icke-sträng avvisas', mbp_pv_invoice_month_range( [ '2026-11' ] ) === null && mbp_pv_invoice_month_range( null ) === null );

echo "Rader och månadsgränser\n";
reset_world();
inv_order( 1, '2026-10-31 23:59:59', 1000 );   // oktober
inv_order( 2, '2026-11-01 00:00:00', 1249 );   // första sekunden i november
inv_order( 3, '2026-11-15 12:00:00', 1249, 'obesitas', [ '_mbp_pv_invoiced_at' => '2026-12-02T10:00:00+01:00', '_mbp_pv_invoice_ref' => 'F-1001' ] );
inv_order( 4, '2026-11-30 23:59:59', 2499.5, 'hormon', [], 'Hormonpaket' );   // sista sekunden
inv_order( 5, '2026-12-01 00:00:00', 1249 );   // december
$cancel = inv_order( 6, '2026-11-10 09:00:00', 1249 ); $cancel->status = 'cancelled';
$plain = new Inv_Order( 7, [], [ 'ts' => ts( '2026-11-10 09:00:00' ), 'total' => 500 ] );    // inte Provitalia
$d = api( '2026-11' )->data;
t( 'rätt ordrar i november (2, 3, 4)', array_column( $d['rows'], 'orderId' ) === [ 2, 3, 4 ], array_column( $d['rows'], 'orderId' ) );
t( 'avbruten order ingår inte men räknas', $d['cancelled'] === 1 );
t( 'vanlig (icke-Provitalia) order ingår inte', ! in_array( 7, array_column( $d['rows'], 'orderId' ), true ) );
t( 'ordern 31/10 23:59:59 hamnar i oktober, inte november', ! in_array( 1, array_column( $d['rows'], 'orderId' ), true ) );
t( 'ordern 30/11 23:59:59 hamnar i november, inte december', in_array( 4, array_column( $d['rows'], 'orderId' ), true ) );
$row = $d['rows'][2];
t( 'radens belopp i öre: 2499,5 kr = 249950', $row['totalCents'] === 249950, $row['totalCents'] );
t( 'tid med svensk tidszon', $d['rows'][0]['createdAt'] === '2026-11-01T00:00:00+01:00', $d['rows'][0]['createdAt'] );
t( 'fakturerad rad bär datum och referens', $d['rows'][1]['invoicedAt'] === '2026-12-02T10:00:00+01:00' && $d['rows'][1]['invoiceRef'] === 'F-1001' );
t( 'ofakturerad rad: invoicedAt null', $d['rows'][0]['invoicedAt'] === null && $d['rows'][0]['invoiceRef'] === null );
$json = json_encode( $d, JSON_UNESCAPED_UNICODE );
t( 'inga personuppgifter i svaret (namn, e-post, telefon, personnummer)', stripos( $json, 'Hemlig' ) === false && stripos( $json, 'hemlig@' ) === false && stripos( $json, 'pnr' ) === false && stripos( $json, 'phone' ) === false );
t( 'standardmånad = innevarande månad (inget fel)', api() instanceof WP_REST_Response );

echo "Summering per paket\n";
t( 'två paket, sorterade på nyckel', array_column( $d['byPackage'], 'packageKey' ) === [ 'hormon', 'obesitas' ] );
$ob = $d['byPackage'][1]; $ho = $d['byPackage'][0];
t( 'obesitas: 2 ordrar, 249800 öre, varav 1 fakturerad', $ob['count'] === 2 && $ob['totalCents'] === 249800 && $ob['invoicedCount'] === 1 && $ob['invoicedCents'] === 124900 && $ob['openCount'] === 1 && $ob['openCents'] === 124900, $ob );
t( 'hormon: 1 order, paketnamn från produkten', $ho['count'] === 1 && $ho['totalCents'] === 249950 && $ho['packageName'] === 'Hormonpaket' && $ho['openCount'] === 1 );
t( 'totalt: 3 ordrar, 499750 öre, öppet 374850 / fakturerat 124900', $d['totals']['count'] === 3 && $d['totals']['totalCents'] === 499750 && $d['totals']['openCents'] === 374850 && $d['totals']['invoicedCents'] === 124900, $d['totals'] );
t( 'totalt = summan av paketen', array_sum( array_column( $d['byPackage'], 'totalCents' ) ) === $d['totals']['totalCents'] );
$many = []; for ( $i = 0; $i < 10; $i++ ) $many[] = [ 'packageKey' => 'x', 'packageName' => 'X', 'totalCents' => mbp_pv_cents( 0.1 ), 'invoicedAt' => null ];
t( 'tio gånger 0,10 kr blir exakt 1,00 kr (öre, inte flyttal)', mbp_pv_invoice_summarize( $many )[1]['totalCents'] === 100 );
t( 'tom månad ger tomma summor', ( $e = api( '2026-01' )->data ) && $e['rows'] === [] && $e['totals']['count'] === 0 && $e['byPackage'] === [] );

echo "Ofakturerat från tidigare månader\n";
$d = api( '2026-12' )->data;
t( 'december: tidigare ofakturerat = order 1 (okt) + order 2 (nov) + order 4 (nov); order 3 är fakturerad, 6 avbruten', $d['earlierOpen']['count'] === 3 && $d['earlierOpen']['totalCents'] === 100000 + 124900 + 249950 && $d['earlierOpen']['oldestMonth'] === '2026-10', $d['earlierOpen'] );
t( 'oktober: inget tidigare', api( '2026-10' )->data['earlierOpen']['count'] === 0 && api( '2026-10' )->data['earlierOpen']['oldestMonth'] === null );

echo "Markera fakturerad\n";
$r = mark( [ 2, 4 ], true, 'F-2001' );
t( 'två ordrar markeras', $r->data['changed'] === 2 && $r->data['skipped'] === 0, $r->data );
$o2 = wc_get_order( 2 );
t( 'metadata: tid, av vem, referens', preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', $o2->get_meta( '_mbp_pv_invoiced_at' ) ) && $o2->get_meta( '_mbp_pv_invoiced_by' ) === 'Ägaren' && $o2->get_meta( '_mbp_pv_invoice_ref' ) === 'F-2001' );
t( 'orderanteckning skrivs (intern)', count( $o2->notes ) === 1 && strpos( $o2->notes[0], 'F-2001' ) !== false );
t( 'orderns WooCommerce-status ändras inte', $o2->get_status() === 'processing' );
t( 'åtgärden loggas', in_array( 'PROVITALIA-FAKTURERAD:2', $GLOBALS['logs'], true ) && in_array( 'PROVITALIA-FAKTURERAD:4', $GLOBALS['logs'], true ) );
$r = mark( [ 2 ], true );
t( 'redan fakturerad hoppas över', $r->data['changed'] === 0 && $r->data['results'][0]['error'] === 'Redan fakturerad' );
$r = mark( [ 3 ], true );
t( 'redan fakturerad (från början) rörs inte: referensen F-1001 finns kvar', $r->data['skipped'] === 1 && wc_get_order( 3 )->get_meta( '_mbp_pv_invoice_ref' ) === 'F-1001' );
$r = mark( [ 6 ], true );
t( 'avbruten order kan inte faktureras', $r->data['results'][0]['error'] === 'Avbruten order faktureras inte' && ! wc_get_order( 6 )->get_meta( '_mbp_pv_invoiced_at' ) );
$r = mark( [ 7, 9999 ], true );
t( 'icke-Provitalia och okänd order avvisas', $r->data['skipped'] === 2 && ! wc_get_order( 7 )->get_meta( '_mbp_pv_invoiced_at' ) );
$r = mark( [ 5 ], true );
t( 'utan referens: ingen referens sparas', $r->data['changed'] === 1 && wc_get_order( 5 )->get_meta( '_mbp_pv_invoice_ref' ) === '' );
$d = api( '2026-11' )->data;
t( 'summan efter markering: allt fakturerat i november', $d['totals']['openCount'] === 0 && $d['totals']['invoicedCount'] === 3 );
t( 'tidigare-ofakturerat minskar (december-vyn): bara oktober kvar', api( '2026-12' )->data['earlierOpen']['count'] === 1 );

echo "Ångra\n";
$r = mark( [ 2 ], false );
t( 'markeringen tas bort', $r->data['changed'] === 1 && wc_get_order( 2 )->get_meta( '_mbp_pv_invoiced_at' ) === '' && wc_get_order( 2 )->get_meta( '_mbp_pv_invoice_ref' ) === '' && wc_get_order( 2 )->get_meta( '_mbp_pv_invoiced_by' ) === '' );
t( 'ångra loggas och får anteckning', in_array( 'PROVITALIA-FAKTURERING-ANGRAD:2', $GLOBALS['logs'], true ) && count( wc_get_order( 2 )->notes ) === 2 );
$r = mark( [ 2 ], false );
t( 'ångra något som inte är markerat hoppas över', $r->data['skipped'] === 1 && $r->data['results'][0]['error'] === 'Inte markerad som fakturerad' );

echo "Indata\n";
t( 'inga ordrar valda: 400', ( $e = mark( [], true ) ) instanceof WP_Error && $e->status() === 400 );
t( 'order_ids som inte är en lista: 400', ( $e = mbp_pv_rest_invoicing_mark( new WP_REST_Request( [ 'order_ids' => 'abc', 'invoiced' => true ] ) ) ) instanceof WP_Error );
t( 'för lång referens (61 tecken): 400', ( $e = mark( [ 2 ], true, str_repeat( 'x', 61 ) ) ) instanceof WP_Error && $e->status() === 400 );
t( 'referens på exakt 60 tecken går bra', mark( [ 2 ], true, str_repeat( 'x', 60 ) ) instanceof WP_REST_Response );
t( 'HTML i referensen tas bort', ( function () { mark( [ 4 ], false ); mark( [ 4 ], true, 'F<b>1</b>' ); return wc_get_order( 4 )->get_meta( '_mbp_pv_invoice_ref' ) === 'F1'; } )() );
$ids = range( 1000, 1000 + MBP_PV_INVOICE_MAX_IDS ); // 501 stycken
t( 'fler än 500 ordrar åt gången: 400', ( $e = mark( $ids, true ) ) instanceof WP_Error && $e->status() === 400 );
t( 'dubbletter räknas en gång', ( function () { $r = mbp_pv_invoice_mark_many( [ 5, 5, 5 ], false, '', [ 'name' => 'x' ] ); return count( $r ) === 1; } )() );

echo "Radering av patientuppgifter påverkar inte underlaget\n";
reset_world();
$w = inv_order( 20, '2026-11-05 10:00:00', 1249, 'obesitas', [ '_mbp_pnr_enc' => 'ENC', '_mbp_pv_result_acked_at' => '2026-11-06T10:00:00+00:00', '_mbp_pv_invoiced_at' => '2026-12-01T10:00:00+01:00', '_mbp_pv_invoice_ref' => 'F-9' ] );
global $wpdb; $wpdb->left = 0;
$ok = mbp_pv_wipe_patient_data( $w, 'Ägaren' );
$d = api( '2026-11' )->data;
t( 'raderad order finns kvar i underlaget med belopp, paket och fakturamarkering', $ok && count( $d['rows'] ) === 1 && $d['rows'][0]['totalCents'] === 124900 && $d['rows'][0]['invoiceRef'] === 'F-9' && $d['rows'][0]['stage'] === 'raderad', $d );
t( 'order_view visar fakturamarkering för kortet', mbp_pv_order_view( $w )['invoicedAt'] === '2026-12-01T10:00:00+01:00' && mbp_pv_order_view( $w )['invoiceRef'] === 'F-9' );

echo "Rutter\n";
mbp_portal_register_partner_invoicing_routes();
t( 'båda rutterna är ägar-skyddade', ( $GLOBALS['routes']['/provitalia/invoicing']['permission_callback'] ?? '' ) === 'mbp_portal_agare_required' && ( $GLOBALS['routes']['/provitalia/invoicing/mark']['permission_callback'] ?? '' ) === 'mbp_portal_agare_required' );

echo "\n$pass ok, $fail fel\n";
exit( $fail ? 1 : 0 );

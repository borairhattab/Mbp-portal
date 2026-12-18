<?php
/* PHP-tester för egen klinikdata + clinics-near på minablodprover.se (utan WordPress):
 *   php tests/provitalia/test_clinics.php <sökväg till wordpress-plugin/mbp-portal-api>
 * Körs på servern (datorn saknar PHP). WP är fejkat nedan. */
define( 'ABSPATH', '/fake/wp/' );
define( 'MINUTE_IN_SECONDS', 60 );
$plugin_dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );
define( 'MBP_PORTAL_DIR', $plugin_dir . '/' );
$TMP = sys_get_temp_dir() . '/mbp_clinics_test_' . bin2hex( random_bytes( 4 ) );
mkdir( $TMP );
file_put_contents( $TMP . '/pc.json', json_encode( [ '41103' => [ 57.703, 11.967 ], '41104' => [ 57.704, 11.968 ], '41105' => [ 58.9, 12.9, 0 ], '11122' => [ 59.334, 18.063 ] ] ) );
define( 'MBP_PROVIO_POSTCODES_FILE', $TMP . '/pc.json' );
define( 'MBP_PROVIO_API_KEY', 'test-key' );

$GLOBALS['options'] = []; $GLOBALS['transients'] = []; $GLOBALS['actions'] = []; $GLOBALS['routes'] = []; $GLOBALS['http'] = []; $GLOBALS['http_res'] = null; $GLOBALS['mails'] = [];
function get_option( $k, $d = false ) { return $GLOBALS['options'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['options'][ $k ] = $v; return true; }
function get_transient( $k ) { return $GLOBALS['transients'][ $k ] ?? false; }
function set_transient( $k, $v, $t = 0 ) { $GLOBALS['transients'][ $k ] = $v; return true; }
function add_action( $tag, $cb, $p = 10, $a = 1 ) { $GLOBALS['actions'][ $tag ][] = $cb; }
function register_rest_route( $ns, $route, $args ) { $GLOBALS['routes'][ $ns . $route ] = $args; }
function wp_next_scheduled( $h ) { return false; }
function wp_schedule_event( $t, $r, $h ) { $GLOBALS['scheduled'][] = [ $h, $r ]; return true; }
function wp_mail( $to, $s, $b ) { $GLOBALS['mails'][] = [ $to, $s ]; return true; }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function wp_remote_get( $url, $args ) { $GLOBALS['http'][] = [ 'url' => $url, 'args' => $args ]; return $GLOBALS['http_res']; }
function wp_remote_retrieve_response_code( $r ) { return $r['code'] ?? 0; }
function wp_remote_retrieve_body( $r ) { return $r['body'] ?? ''; }
class WP_Error { function __construct( public $code = '', public $message = '' ) {} function get_error_code() { return $this->code; } function get_error_message() { return $this->message; } }
class WP_REST_Response { public $headers = []; function __construct( public $data = null, public $status = 200 ) {} function header( $k, $v ) { $this->headers[ $k ] = $v; } }
class WP_REST_Request { function __construct( public array $json = [] ) {} function get_json_params() { return $this->json ?: null; } }

require $plugin_dir . '/includes/provio-clinics.php';

$pass = 0; $fail = 0;
function t( $name, $ok ) { global $pass, $fail; if ( $ok ) { $pass++; echo "  ok  $name\n"; } else { $fail++; echo "FEL   $name\n"; } }

function loc( $id, $name, $lat, $lng, $extra = [] ) {
    return array_merge( [ 'id' => $id, 'name' => $name, 'address' => [ 'line1' => 'Storgatan 1', 'postcode' => '41103', 'city' => 'Göteborg, Sverige' ], 'coordinates' => [ 'lat' => $lat, 'lng' => $lng ],
        'booking_types' => [ [ 'sv' => 'Drop-in' ] ], 'contact' => [ 'phone' => '031-123 45' ], 'booking_url' => 'https://bok.example/x',
        'opening_hours' => [ 'weekly' => [ [ 'day' => 'monday', 'opens' => '08:00', 'closes' => '16:00' ], [ 'day' => 'tuesday', 'opens' => '08:00', 'closes' => '16:00' ] ] ], 'status' => 'active' ], $extra );
}
function many( int $n ) { $o = []; for ( $i = 0; $i < $n; $i++ ) $o[] = loc( 'id' . $i, 'K' . $i, 57.7 + $i * 0.01, 11.9 ); return $o; }

echo "== Normalisering\n";
$n = mbp_provio_normalise( loc( 'a1', 'Citysjukhuset +7', 57.7, 11.97 ) );
t( 'id/namn/ort', $n['id'] === 'a1' && $n['name'] === 'Citysjukhuset +7' && $n['ort'] === 'Göteborg' && $n['zip'] === '411 03' );
t( 'öppettider mån–tis', $n['hours'] === 'mån–tis 08:00–16:00' );
t( 'telefon rensas', $n['phone'] === '031-123 45' && $n['tel'] === '031123' . '45' );
t( 'bokningslänk bara https', mbp_provio_normalise( loc( 'a2', 'X', 1, 1, [ 'booking_url' => 'http://x' ] ) )['book_url'] === '' );
t( 'saknat id/namn -> null', mbp_provio_normalise( [ 'name' => 'x' ] ) === null );

echo "== Synk\n";
$GLOBALS['http_res'] = [ 'code' => 200, 'body' => json_encode( [ 'locations' => many( 30 ) ] ) ];
$r = mbp_provio_sync();
t( 'lyckad synk sparar 30', $r['ok'] === true && $r['count'] === 30 && count( mbp_provio_clinics() ) === 30 );
t( 'anrop mot Provio med Bearer-nyckel', $GLOBALS['http'][0]['url'] === MBP_PROVIO_URL && $GLOBALS['http'][0]['args']['headers']['Authorization'] === 'Bearer test-key' );
t( 'inget niptonline i anropet', strpos( json_encode( $GLOBALS['http'] ), 'niptonline' ) === false );
$GLOBALS['http_res'] = [ 'code' => 500, 'body' => '' ];
$r = mbp_provio_sync();
t( 'HTTP 500 behåller gamla listan', $r['ok'] === false && count( mbp_provio_clinics() ) === 30 && ( get_option( MBP_PROVIO_STATUS )['fails'] ?? 0 ) === 1 );
$GLOBALS['http_res'] = [ 'code' => 200, 'body' => json_encode( [ 'locations' => many( 5 ) ] ) ];
$r = mbp_provio_sync();
t( 'för få platser behåller gamla listan', $r['ok'] === false && $r['reason'] === 'too_few' && count( get_option( MBP_PROVIO_OPTION )['map'] ) === 30 );
$GLOBALS['http_res'] = [ 'code' => 200, 'body' => 'inte json' ];
$r = mbp_provio_sync();
t( 'trasig JSON behåller gamla listan; 3:e felet mejlar', $r['reason'] === 'bad_json' && count( $GLOBALS['mails'] ) === 1 );
$GLOBALS['http_res'] = [ 'code' => 200, 'body' => json_encode( [ 'locations' => many( 31 ) ] ) ];
$r = mbp_provio_sync();
t( 'lyckad synk nollställer fel och uppdaterar', $r['ok'] && ( get_option( MBP_PROVIO_STATUS )['fails'] ?? 9 ) === 0 && count( mbp_provio_clinics() ) === 31 );
t( 'cron schemalagd dagligen vid init', isset( $GLOBALS['actions']['mbp_provio_sync_event'] ) && isset( $GLOBALS['actions']['init'] ) );
( $GLOBALS['actions']['init'][0] )();
t( 'init schemalägger daglig synk', ( $GLOBALS['scheduled'][0] ?? [] ) === [ 'mbp_provio_sync_event', 'daily' ] );

echo "== Närmaste\n";
$clin = [
    'far'   => [ 'id' => 'far', 'name' => 'Långt', 'lat' => 59.3, 'lng' => 18.0, 'status' => 'active' ],
    'near'  => [ 'id' => 'near', 'name' => 'Citysjukhuset +7', 'lat' => 57.704, 'lng' => 11.968, 'status' => 'active', 'booking' => [ 'Drop-in' ], 'book_url' => 'http://x', 'hours' => 'mån 08–16' ],
    'mid'   => [ 'id' => 'mid', 'name' => 'Mitten', 'lat' => 57.9, 'lng' => 12.0, 'status' => 'active' ],
    'blk'   => [ 'id' => '1350e31e-e5f3-4889-8611-b1c4788b2721', 'name' => 'Spärrad', 'lat' => 57.703, 'lng' => 11.967, 'status' => 'active' ],
    'soon'  => [ 'id' => 'soon', 'name' => 'Öppnar snart', 'lat' => 57.703, 'lng' => 11.967, 'status' => 'in_progress' ],
    'nocoo' => [ 'id' => 'nocoo', 'name' => 'Utan koordinater', 'status' => 'active' ],
    'zero'  => [ 'id' => 'zero', 'name' => 'Nollpunkt', 'lat' => 0, 'lng' => 0, 'status' => 'active' ],
];
$rows = mbp_provio_nearest( $clin, 57.703, 11.967, 8 );
t( 'sorterad på avstånd', array_column( $rows, 'id' ) === [ 'near', 'mid', 'far' ] );
t( 'spärrad, ej öppnad, utan koordinater och nollpunkt döljs', ! in_array( 'blk', array_column( $rows, 'id' ), true ) && ! in_array( 'soon', array_column( $rows, 'id' ), true ) && count( $rows ) === 3 );
t( 'bokningslänk utan https tas bort', $rows[0]['bookUrl'] === '' && $rows[0]['booking'] === [ 'Drop-in' ] );
t( 'limit respekteras', count( mbp_provio_nearest( $clin, 57.703, 11.967, 2 ) ) === 2 );
t( 'ingen intern _d i svaret', ! isset( $rows[0]['_d'] ) );

echo "== Postnummer\n";
t( 'exakt postnummer', mbp_provio_postcode_point( '411 03' ) === [ 57.703, 11.967, true ] );
$p = mbp_provio_postcode_point( '41199' );
t( 'saknat postnummer ger prefixsnitt (ungefärligt)', $p && $p[2] === false && abs( $p[0] - 57.7035 ) < 0.01 );
t( 'fel längd ger null', mbp_provio_postcode_point( '411' ) === null && mbp_provio_postcode_point( 'abcde' ) === null );
t( 'post med 0 som tredje värde är ungefärlig', mbp_provio_postcode_point( '41105' ) === [ 58.9, 12.9, false ] );
t( 'exakt post utan tredje värde är exakt', mbp_provio_postcode_point( '41104' )[2] === true );
t( 'prefixsnittet bortser från ungefärliga poster när exakta finns', abs( mbp_provio_postcode_point( '41199' )[0] - 57.7035 ) < 0.001 );
t( 'okänt prefix ger null', mbp_provio_postcode_point( '99999' ) === null );

echo "== REST\n";
( $GLOBALS['actions']['rest_api_init'][0] )();
t( 'route registrerad som POST, öppen', ( $GLOBALS['routes']['mbp/v1/clinics-near']['methods'] ?? '' ) === 'POST' && ( $GLOBALS['routes']['mbp/v1/clinics-near']['permission_callback'] ?? '' ) === '__return_true' );
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
$call = fn( $b ) => mbp_provio_rest_clinics_near( new WP_REST_Request( $b ) );
$res = $call( [ 'postcode' => '41103' ] );
t( 'postnummer ger ok + tre närmaste först i listan', $res->status === 200 && $res->data['ok'] === true && $res->data['mode'] === 'postcode' && $res->data['label'] === '411 03' && $res->data['approx'] === false && count( $res->data['clinics'] ) === 8 );
t( 'no-store-huvuden', ( $res->headers['Cache-Control'] ?? '' ) === 'no-store, no-cache, must-revalidate, max-age=0' );
t( 'position fungerar', $call( [ 'lat' => 57.7, 'lng' => 11.97 ] )->data['mode'] === 'position' );
t( 'position utanför Norden -> 400 bad_position', ( $r = $call( [ 'lat' => 10, 'lng' => 11 ] ) )->status === 400 && $r->data['reason'] === 'bad_position' );
t( 'fel postnummer -> bad_postcode', $call( [ 'postcode' => '99999' ] )->data['reason'] === 'bad_postcode' );
t( 'ingen indata -> 400 no_input', ( $r = $call( [] ) )->status === 400 && $r->data['reason'] === 'no_input' );
$saved = $GLOBALS['options'][ MBP_PROVIO_OPTION ]; unset( $GLOBALS['options'][ MBP_PROVIO_OPTION ] ); $GLOBALS['mbp_provio_cache'] = null;
t( 'ingen synkad data -> no_data', $call( [ 'postcode' => '41103' ] )->data['reason'] === 'no_data' );
$GLOBALS['options'][ MBP_PROVIO_OPTION ] = $saved; $GLOBALS['mbp_provio_cache'] = null;
$GLOBALS['transients'] = []; $last = null;
for ( $i = 0; $i < 61; $i++ ) $last = $call( [ 'postcode' => '41103' ] );
t( 'anrop nr 61 inom 15 min -> 429 rate', $last->status === 429 && $last->data['reason'] === 'rate' );
$_SERVER['REMOTE_ADDR'] = '203.0.113.8';
t( 'annan IP har egen räknare', $call( [ 'postcode' => '41103' ] )->status === 200 );

echo "== Fristående från niptonline\n";
$all = file_get_contents( $plugin_dir . '/includes/provio-clinics.php' );
$code = implode( "\n", array_filter( explode( "\n", $all ), fn( $l ) => ! preg_match( '#^\s*(/\*|\*|//)#', $l ) ) );
t( 'filen nämner inte niptonline någonstans', stripos( $all, 'niptonline' ) === false );
t( 'bara Provios och vår egen adress finns som URL i koden', preg_match_all( '#https?://[a-z0-9.\-]+#i', $code, $m ) && array_unique( $m[0] ) === [ 'https://api.provio.nu' ] );

array_map( 'unlink', glob( $TMP . '/*' ) ); @rmdir( $TMP );
echo "\n$pass ok, $fail fel\n";
exit( $fail ? 1 : 0 );

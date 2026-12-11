<?php
/* PHP-tester för "Skriv remiss" – utan WordPress/databas:
 *   php tests/niptonline-delivery/test_referral.php <sökväg till wordpress-plugin/mbp-portal-api>
 * Påhittade uppgifter. WP/WC är fejkat nedan. */
define( 'ABSPATH', '/fake/wp/' ); define( 'DAY_IN_SECONDS', 86400 );
$P = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' ) . '/';
$GLOBALS['logs'] = []; $GLOBALS['orders'] = []; $GLOBALS['me'] = [ 'id' => 1, 'name' => 'Ägaren', 'email' => 'a@example.com', 'role' => 'agare' ];
function wp_date( $f, $t = null ) { return gmdate( $f, $t ?? time() ); }
function register_rest_route() {}
function rest_ensure_response( $d ) { return $d; }
function wc_get_order( $id ) { return $GLOBALS['orders'][ (int) $id ] ?? null; }
function mbp_portal_get_current_user() { return $GLOBALS['me']; }
function mbp_portal_get_user_by_id( $id ) { return $id === 7 ? [ 'id' => 7, 'name' => 'Test Läkare', 'title' => 'Leg. läkare' ] : null; }
function mbp_portal_write_extended_log( $a, $id, array $u ) { $GLOBALS['logs'][] = $a; }
function mbp_portal_decrypt_hd( $e ) { return str_starts_with( $e, 'enc:' ) ? substr( $e, 4 ) : null; }
function mbp_portal_decrypt_pnr( $e ) { return str_starts_with( $e, 'enc:' ) ? substr( $e, 4 ) : null; }
function mbp_dl_is_niptonline( $o ) { return $o instanceof WC_Order && $o->get_meta( '_mbp_brand' ) === 'niptonline'; }
class WP_Error { function __construct( public $code = '', public $message = '', public $data = [] ) {} }
class WP_REST_Request implements ArrayAccess { function __construct( public array $p = [] ) {}
    function offsetGet( $o ): mixed { return $this->p[ $o ] ?? null; } function offsetExists( $o ): bool { return isset( $this->p[ $o ] ); }
    function offsetSet( $o, $v ): void {} function offsetUnset( $o ): void {} }
class Item { function get_name() { return 'NIPT Pro'; } }
class WC_Order { public array $meta = [ '_mbp_brand' => 'niptonline' ];
    function get_id() { return 5; } function get_order_number() { return '5'; }
    function get_meta( $k ) { return $this->meta[ $k ] ?? ''; } function get_items() { return [ new Item() ]; }
    function get_billing_first_name() { return 'Anna'; } function get_billing_last_name() { return 'Testsson'; }
    function get_billing_address_1() { return 'Provgatan 1'; } function get_billing_address_2() { return ''; }
    function get_billing_postcode() { return '111 11'; } function get_billing_city() { return 'Teststad'; }
    function get_billing_phone() { return '070-000 00 00'; } function get_shipping_phone() { return ''; } }
require $P . 'includes/hd-schema.php';
require $P . 'includes/rest/referral.php';

$fail = 0;
function check( $name, $cond ) { global $fail; echo ( $cond ? '  ok   ' : '  FAIL ' ) . $name . "\n"; if ( ! $cond ) $fail++; }
function run() { return mbp_ref_route_prefill( new WP_REST_Request( [ 'id' => 5 ] ) ); }

$hd = [ 'personnummer' => '19900101-0000', 'height_cm' => 168, 'weight_kg' => 66, 'edd' => '2027-06-20', 'fetus_count' => '2', 'separate_placentas' => 'Ja',
        'ivf' => 'ja', 'ivf_egg_source' => 'Eget ägg', 'heparin' => 'nej', 'previous_screening' => 'KUB', 'reveal_fetal_sex' => 'Ja',
        'gravida' => 2, 'para' => 1, 'genetic_affected_pregnancy' => 'nej', 'family_genetic_history' => 'vet_ej', 'family_genetic_history_info' => 'Osäker',
        'cancer_history' => 'ja', 'transplant' => 'ja', 'blood_transfusion' => 'ja', 'phone' => '0700000000', 'email' => 'x@example.com' ];
$o = new WC_Order(); $GLOBALS['orders'][5] = $o;

$r = run();
check( 'utan ansvarig läkare: 409', $r instanceof WP_Error && $r->data['status'] === 409 );
check( 'utan ansvarig läkare läses inget', $GLOBALS['logs'] === [] );

$o->meta += [ '_mbp_portal_assignee' => 7, '_mbp_hd_enc' => 'enc:' . json_encode( $hd ), '_mbp_pnr_enc' => 'enc:199001010000', '_mbp_sampling_date' => '2026-12-01' ];
$r = run();
check( 'läkaren kommer från ordern', $r['doctor'] === 'Test Läkare, Leg. läkare' );
check( 'personnummer formaterat', $r['pnr'] === '19900101-0000' );
check( 'enheten förifylld', str_contains( $r['unit'], 'Gamla vägen 1' ) );
check( 'mottagaren tom', $r['receiver'] === '' );
check( 'adress på två rader', $r['address'] === "Provgatan 1\n111 11 Teststad" );
$a = $r['anamnes'];
// 2027-06-20 - 280 dagar = 2026-09-13; till 2026-12-01 är det 79 dagar = 11+2
check( 'graviditetsvecka vid provtagning 11+2', str_contains( $a, 'Graviditetsvecka vid provtagning: 11+2' ) );
check( 'analys med', str_contains( $a, 'Analys: NIPT Pro' ) );
check( 'BMI 23,4 under aktuell graviditet', strpos( $a, 'BMI: 23,4' ) > strpos( $a, 'Aktuell graviditet' ) && strpos( $a, 'BMI: 23,4' ) < strpos( $a, 'Tidigare graviditeter och födslar' ) );
check( 'börjar med rubriken Provtagning', str_starts_with( $a, "Provtagning\n" ) );
check( 'följdfråga moderkaka', str_contains( $a, 'varsin moderkaka?: Ja' ) );
check( 'kliniska rubriker utan du-tilltal', str_contains( $a, 'Behandling med heparin eller heparinanalog: Nej' ) );
check( 'önskemål om fostrets kön tas inte med', mb_stripos( $a, 'kön' ) === false );
check( 'IVF med äggkälla', str_contains( $a, 'IVF: Ja (Äggkälla: Eget ägg)' ) );
check( 'tidigare graviditeter och födslar', str_contains( $a, 'inkl. nuvarande: 2' ) && str_contains( $a, 'Antal tidigare födslar: 1' ) );
check( 'ärftlighet med mer info', str_contains( $a, 'Vet ej – Osäker' ) );
foreach ( [ 'cancer', 'transplantation', 'blodtransfusion', 'serumalbumin', 'stamcell', 'x@example.com', '0700000000' ] as $x ) check( "utelämnat: $x", stripos( $a, $x ) === false );
check( 'inga varningar', $r['warnings'] === [] );
check( 'läsningar loggade', $GLOBALS['logs'] === [ 'HD-DEKRYPTERING', 'PNR-DEKRYPTERING', 'REMISS-UNDERLAG' ] );

unset( $o->meta['_mbp_pnr_enc'], $o->meta['_mbp_sampling_date'] );
$r = run();
check( 'personnummer ur deklarationen när ordern saknar', $r['pnr'] === '19900101-0000' && count( $r['warnings'] ) === 2 );
check( 'utan provtagning: tom vecka', str_contains( $r['anamnes'], "Graviditetsvecka vid provtagning: \n" ) );

unset( $o->meta['_mbp_hd_enc'] );
$r = run();
check( 'utan deklaration: varning och bara huvudrader', ! str_contains( $r['anamnes'], 'Aktuell graviditet' ) && count( $r['warnings'] ) === 3 );

$GLOBALS['me']['role'] = 'annan'; $r = run(); check( 'annan roll: 403', $r instanceof WP_Error && $r->data['status'] === 403 );
$GLOBALS['me']['role'] = 'lakare'; $o->meta['_mbp_brand'] = 'mbp'; $r = run(); check( 'annat varumärke: 404', $r instanceof WP_Error && $r->data['status'] === 404 );

echo $fail ? "\n$fail FEL\n" : "\nAlla gröna\n";
exit( $fail ? 1 : 0 );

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
function mbp_portal_kit_history( $o ) { return $o->history; }
function mbp_dl_is_niptonline( $o ) { return $o instanceof WC_Order && $o->get_meta( '_mbp_brand' ) === 'niptonline'; }
class WP_Error { function __construct( public $code = '', public $message = '', public $data = [] ) {} }
class WP_REST_Request implements ArrayAccess { function __construct( public array $p = [] ) {}
    function offsetGet( $o ): mixed { return $this->p[ $o ] ?? null; } function offsetExists( $o ): bool { return isset( $this->p[ $o ] ); }
    function offsetSet( $o, $v ): void {} function offsetUnset( $o ): void {} }
class Item { function get_name() { return 'NIPT Pro'; } }
class WC_Order { public array $meta = [ '_mbp_brand' => 'niptonline' ]; public array $history = [];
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
$a = $r['templates'][0]['anamnes'];
// 2027-06-20 - 280 dagar = 2026-09-13. Till 2026-12-01 är det 79 dagar = 11+2.
check( 'börjar med hälsningen', str_starts_with( $a, "Bäste kollega!\n\nTidigare frisk kvinna, 1 para, 2 gravida. Idag gravid i v " ) );
check( 'tvilling och IVF nämns', str_contains( $a, 'Tvillinggraviditet. IVF-graviditet (eget ägg).' ) );
check( 'oklar ärftlighet', str_contains( $a, 'Oklar ärftlighet för genetisk sjukdom. BMI 23,4.' ) );
check( 'första provtagningen', str_contains( $a, 'den 1 december och var då gravid i v 11+2.' ) || str_contains( $a, 'den 1 december 2026 och var då gravid i v 11+2.' ) );
check( 'utan nytt kit: omtaget tomt', str_contains( $a, 'nytt prov togs i v ___ den ___.' ) );
check( 'avslutas som mallen', str_ends_with( $a, "vid inkonklusivt NIPT.\n\nTacksam för bedömning och utredning!" ) );
foreach ( [ 'cancer', 'kön', 'x@example.com', '0700000000', 'heparin' ] as $x ) check( "utelämnat: $x", mb_stripos( $a, $x ) === false );
check( 'inga allmänna varningar', $r['warnings'] === [] );
check( 'varning om "Tidigare frisk" och bara en provtagning', count( $r['templates'][0]['warnings'] ) === 2 && str_contains( $r['templates'][0]['warnings'][1], 'Har du haft cancersjukdom' ) );
$h = $r['templates'][1];
check( 'högrisk: etikett och fråga', $h['label'] === 'Högrisk NIPT' && $h['question'] === MBP_REF_QUESTION_HIGH_RISK );
check( 'högrisk: datum, vecka och lucka för tillståndet', str_contains( $h['anamnes'], 'och var då gravid i v 11+2. Provet har visat hög risk för ___.' ) );
check( 'högrisk: inget om omtag', ! str_contains( $h['anamnes'], 'inkonklusiv' ) && str_contains( $h['anamnes'], 'utredning vid högrisk NIPT.' ) && count( $h['warnings'] ) === 1 && str_contains( $h['warnings'][0], 'Tidigare frisk' ) );
$t = $r['templates'][2];
$raw = "\n" . $t['anamnes'] . "\n";
check( 'tom remiss: etikett, ingen fråga', $t['label'] === 'Tom remiss' && $t['question'] === '' );
foreach ( [ 'Längd (cm): 168', 'BMI: 23,4', 'Antal foster: 2', 'Vet du om fostren har varsin moderkaka? Ja', 'IVF: Ja', 'Äggkälla: Eget ägg',
    'Tidigare screeningtest: KUB', 'Familjehistoria av genetiska sjukdomar: Vet ej', 'Mer info: Osäker', 'Har du haft cancersjukdom? Ja', 'Provtagningsdatum: 2026-12-01 (v 11+2)' ] as $x )
    check( "tom remiss har raden: $x", str_contains( $raw, "\n$x\n" ) );
foreach ( [ 'Bäste kollega', 'veta fostrets kön', 'x@example.com', '0700000000', '19900101', '___' ] as $x ) check( "tom remiss utan: $x", ! str_contains( $raw, $x ) );
check( 'tom remiss: bara påminnelsen om att stryka', count( $t['warnings'] ) === 1 && str_contains( $t['warnings'][0], 'Stryk det' ) );
check( 'frågeställningen förifylld', $r['templates'][0]['question'] === MBP_REF_QUESTION_INCONCLUSIVE );
check( 'läsningar loggade', $GLOBALS['logs'] === [ 'HD-DEKRYPTERING', 'PNR-DEKRYPTERING', 'REMISS-UNDERLAG' ] );

// Nytt kit: gamla datumet i historiken, nya på ordern
$o->history = [ [ 'id' => 'A', 'samplingDate' => '2026-11-20' ] ];
$r = run();
check( 'två provtagningar fylls i', str_contains( $r['templates'][0]['anamnes'], '20 november' ) && str_contains( $r['templates'][0]['anamnes'], 'v 9+5.' ) && str_contains( $r['templates'][0]['anamnes'], 'nytt prov togs i v 11+2 den 1 december' ) );
check( 'inga provtagningsvarningar för inkonklusivt', count( $r['templates'][0]['warnings'] ) === 1 );
check( 'tom remiss listar båda provtagningarna', str_contains( $r['templates'][2]['anamnes'], "Provtagning 1: 2026-11-20 (v 9+5)\nProvtagning 2: 2026-12-01 (v 11+2)" ) );
check( 'högrisk använder senaste provet', str_contains( $r['templates'][1]['anamnes'], 'den 1 december' ) && ! str_contains( $r['templates'][1]['anamnes'], '20 november' ) && count( $r['templates'][1]['warnings'] ) === 2 );
$o->history = [ [ 'id' => 'B', 'samplingDate' => '2026-11-30' ], [ 'id' => 'A', 'samplingDate' => '2026-11-20' ] ];
$r = run();
check( 'tre prov: äldsta och senaste, plus varning', str_contains( $r['templates'][0]['anamnes'], '20 november' ) && ! str_contains( $r['templates'][0]['anamnes'], '30 november' ) && str_contains( implode( ' ', $r['templates'][0]['warnings'] ), '3 provtagningar' ) );
check( 'år skrivs ut när det skiljer', mbp_ref_date_text( '2025-12-01', '2026-01-10' ) === '1 december 2025' );

$o->history = [];
unset( $o->meta['_mbp_pnr_enc'], $o->meta['_mbp_sampling_date'] );
$r = run();
check( 'personnummer ur deklarationen när ordern saknar', $r['pnr'] === '19900101-0000' );
check( 'utan provtagning: tomma luckor', str_contains( $r['templates'][0]['anamnes'], 'den ___ och var då gravid i v ___.' ) );

unset( $o->meta['_mbp_hd_enc'] );
$r = run();
check( 'utan deklaration: luckor i stället för gissningar', str_contains( $r['templates'][0]['anamnes'], '___ para, ___ gravida' ) && str_contains( $r['templates'][0]['anamnes'], 'BMI ___.' ) && str_contains( $r['templates'][0]['anamnes'], 'Ärftlighet för genetisk sjukdom: ___.' ) );
check( 'tom remiss utan deklaration: bara provtagningen', $r['templates'][2]['anamnes'] === 'Provtagningsdatum: ej rapporterad' && $r['templates'][2]['warnings'] === [] );

$GLOBALS['me']['role'] = 'annan'; $r = run(); check( 'annan roll: 403', $r instanceof WP_Error && $r->data['status'] === 403 );
$GLOBALS['me']['role'] = 'lakare'; $o->meta['_mbp_brand'] = 'mbp'; $r = run(); check( 'annat varumärke: 404', $r instanceof WP_Error && $r->data['status'] === 404 );

echo $fail ? "\n$fail FEL\n" : "\nAlla gröna\n";
exit( $fail ? 1 : 0 );

<?php
/* PHP-tester för norska ordrar (marknad NO), utan WordPress/databas:
 *   php tests/marknad/test_market.php <sökväg till wordpress-plugin/mbp-portal-api>
 * Körs på servern (datorn saknar PHP), se tools/run-php-tests.sh. Alla nummer räknas fram här, inga riktiga. */
define( 'ABSPATH', '/fake/wp/' );
define( 'DAY_IN_SECONDS', 86400 ); define( 'MINUTE_IN_SECONDS', 60 );
define( 'MBP_NIPTONLINE_ORIGIN', 'https://niptonline.se' );
$plugin_dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );
function add_action( ...$a ) {} function add_filter( ...$a ) {} function register_rest_route( ...$a ) {}
function home_url() { return 'https://mbp.example'; }
function untrailingslashit( $s ) { return rtrim( $s, '/' ); }
function wp_date( $f, $ts = null ) { return gmdate( $f, $ts ?? time() ); }
function sanitize_text_field( $s ) { return trim( (string) $s ); }
function sanitize_email( $s ) { return trim( (string) $s ); }
function sanitize_textarea_field( $s ) { return trim( (string) $s ); }
function is_email( $s ) { return strpos( (string) $s, '@' ) !== false; }
function is_wp_error( $v ) { return $v instanceof WP_Error; }
class WP_Error { function __construct( public string $code = '', public string $message = '' ) {} function get_error_message() { return $this->message; } }
class WP_REST_Request {} class WP_REST_Response {}
class WC_Order {
    public array $m = []; public string $currency = 'SEK'; public string $tx = ''; public int $saves = 0;
    function get_meta( $k ) { return $this->m[ $k ] ?? ''; } function update_meta_data( $k, $v ) { $this->m[ $k ] = $v; }
    function get_currency() { return $this->currency; } function get_transaction_id() { return $this->tx; }
    function get_order_number() { return '2831'; } function save() { $this->saves++; }
}
$GLOBALS['stripe'] = null; $GLOBALS['stripe_calls'] = 0;
function mbp_portal_niptonline_stripe_get( string $path ) { $GLOBALS['stripe_calls']++; $GLOBALS['stripe_path'] = $path; return $GLOBALS['stripe']; }

$n = 0; $fel = 0;
function t( string $name, $got, $want ): void {
    global $n, $fel; $n++;
    if ( $got !== $want ) { $fel++; echo "FEL $name\n  fick   " . json_encode( $got ) . "\n  väntade " . json_encode( $want ) . "\n"; }
}

require $plugin_dir . '/includes/brand.php';
require_once $plugin_dir . '/includes/market.php';
require $plugin_dir . '/includes/hd-schema.php';
require $plugin_dir . '/includes/rest/pnr.php';

function ord_( array $meta ): WC_Order { $o = new WC_Order(); $o->m = $meta; return $o; }
$se = ord_( [ '_mbp_brand' => 'niptonline' ] );
$no = ord_( [ '_mbp_brand' => 'niptonline', '_mbp_market' => 'NO' ] );
$pv = ord_( [ '_mbp_brand' => 'provitalia', '_mbp_market' => 'NO' ] );

t( 'niptonline utan marknad är Sverige', mbp_portal_order_market( $se ), 'SE' );
t( 'norsk order', mbp_portal_order_market( $no ), 'NO' );
t( 'andra varumärken blir aldrig norska', mbp_portal_order_market( $pv ), 'SE' );
t( 'ordernamn', [ mbp_portal_order_label( $se ), mbp_portal_order_label( $no ), mbp_portal_order_label( $pv ) ], [ 'NO2831', 'NOR2831', 'PV2831' ] );
t( 'sökning på ordernamn', [ mbp_portal_order_label_number( 'NOR2831' ), mbp_portal_order_label_number( 'nor #2831' ), mbp_portal_order_label_number( 'NO2831' ) ], [ '2831', '2831', '2831' ] );
t( 'patientlänkar följer marknaden', [ mbp_portal_get_patient_portal_base_url( $se ), mbp_portal_get_patient_portal_base_url( $no ) ], [ 'https://niptonline.se', 'https://niptonline.se' ] ); // .no inte uppsatt än: norska patientlänkar går till niptonline.se

/* Fødselsnummer: kontrollsiffrorna räknas fram så att inga riktiga nummer finns i repot. */
function with_controls( string $nine ): ?string {
    foreach ( [ [ 3, 7, 6, 1, 8, 9, 4, 5, 2 ], [ 5, 4, 3, 2, 7, 6, 5, 4, 3, 2 ] ] as $w ) {
        $s = 0; foreach ( $w as $i => $x ) $s += $x * (int) $nine[ $i ];
        $c = ( 11 - $s % 11 ) % 11; if ( $c === 10 ) return null; $nine .= $c;
    }
    return $nine;
}
$valid = null; for ( $i = 100; $i < 130 && ! $valid; $i++ ) $valid = with_controls( '010190' . $i );
$d_number = null; for ( $i = 100; $i < 130 && ! $d_number; $i++ ) $d_number = with_controls( '410190' . $i );
$wrong = substr( $valid, 0, 10 ) . ( ( (int) $valid[10] + 1 ) % 10 );
t( 'giltigt nummer', [ mbp_fnr_checksum_ok( $valid ), mbp_fnr_normalize( $valid ) ], [ true, $valid ] );
t( 'D-nummer (dag + 40)', mbp_fnr_normalize( $d_number ), $d_number );
t( 'fel kontrollsiffra: varning men godkänt', [ mbp_fnr_checksum_ok( $wrong ), mbp_fnr_normalize( $wrong ) ], [ false, $wrong ] );
t( 'blanksteg tas bort', mbp_fnr_normalize( substr( $valid, 0, 6 ) . ' ' . substr( $valid, 6 ) ), $valid );
t( 'omöjligt datum nekas', mbp_fnr_normalize( '99999999999' ), null );
t( 'svenskt 12-siffrigt nekas som norskt', mbp_fnr_normalize( '199001011234' ), null );
t( 'maskning i portalen', mbp_portal_mask_pnr( $valid ), substr( $valid, 0, 6 ) . '-*****' );
t( 'svensk maskning oförändrad', mbp_portal_mask_pnr( '199001011234' ), '19900101-****' );
t( 'maskning för patienten', mbp_hd_mask_pnr( $valid ), substr( $valid, 0, 6 ) . '-•••••' );

/* Hälsodeklarationen: norskt nummer går igenom bara på norska ordrar. */
$answers = [
    'first_name' => 'Kari', 'last_name' => 'Nordmann', 'phone' => '+4799999999', 'email' => 'a@example.no',
    'height_cm' => '170', 'weight_kg' => '65', 'personnummer' => $valid,
    'edd' => gmdate( 'Y-m-d', time() + 120 * 86400 ), 'edd_confirmed' => 'ja', 'fetus_count' => '1',
    'ivf' => 'nej', 'heparin' => 'nej', 'previous_screening' => 'KUB', 'reveal_fetal_sex' => 'Nej',
    'gravida' => '1', 'para' => '0', 'genetic_affected_pregnancy' => 'nej', 'family_genetic_history' => 'vet_ej', 'cancer_history' => 'nej',
];
// Ja/nej-frågor som inte står ovan besvaras med nej, listval med första alternativet.
foreach ( mbp_hd_schema() as $section ) foreach ( $section['fields'] as $f ) {
    if ( isset( $answers[ $f['key'] ] ) || empty( $f['required'] ) ) continue;
    $answers[ $f['key'] ] = $f['type'] === 'yesno' ? 'nej' : (string) array_values( $f['options'] ?? [ 'Test' ] )[0];
}
$r_no = mbp_hd_validate_answers( $answers, 'NO' );
$r_se = mbp_hd_validate_answers( $answers );
t( 'hälsodeklaration, norsk order', is_wp_error( $r_no ) ? $r_no->message : $r_no['personnummer'], $valid );
t( 'hälsodeklaration, svensk order nekar 11 siffror', is_wp_error( $r_se ) ? $r_se->message : 'godkänt', 'Ogiltigt personnummer.' );

/* Kursen till SEK. */
t( 'svensk order: 1.0 utan Stripe', [ mbp_market_sek_ratio( $se ), $GLOBALS['stripe_calls'] ], [ 1.0, 0 ] );
$o = ord_( $no->m ); $o->currency = 'NOK'; $o->tx = 'pi_test';
t( 'ingen sparad kurs: inget anrop från orderlistan', [ mbp_market_sek_ratio_saved( $o ), $GLOBALS['stripe_calls'] ], [ null, 0 ] );
$GLOBALS['stripe'] = [ 'amount_received' => 529000, 'latest_charge' => [ 'balance_transaction' => null ] ];
t( 'Stripe har ingen kurs än', [ mbp_market_sek_ratio( $o ), $o->saves ], [ null, 0 ] );
$GLOBALS['stripe'] = [ 'amount_received' => 529000, 'latest_charge' => [ 'balance_transaction' => [ 'currency' => 'sek', 'amount' => 502550 ] ] ];
t( 'kursen hämtas och sparas', [ mbp_market_sek_ratio( $o ), mbp_market_sek_ratio_saved( $o ), $o->saves ], [ 0.95, 0.95, 1 ] );
$calls = $GLOBALS['stripe_calls']; mbp_market_sek_ratio( $o );
t( 'sparad kurs frågar inte Stripe igen', $GLOBALS['stripe_calls'], $calls );

/* Verklig order: transaktions-id är laddningens id (ch_…), betalningens id ligger i _stripe_intent_id. */
$o2 = ord_( $no->m + [ '_stripe_intent_id' => 'pi_real' ] ); $o2->currency = 'NOK'; $o2->tx = 'ch_real';
$GLOBALS['stripe_calls'] = 0; $GLOBALS['stripe_path'] = '';
t( 'kursen hämtas via _stripe_intent_id när transaktions-id är ch_', [ mbp_market_sek_ratio( $o2 ), $GLOBALS['stripe_calls'], strpos( $GLOBALS['stripe_path'], 'payment_intents/pi_real' ) === 0 ], [ 0.95, 1, true ] );
$o3 = ord_( $no->m ); $o3->currency = 'NOK'; $o3->tx = 'ch_utan_pi';
$GLOBALS['stripe_calls'] = 0;
t( 'bara ch_ och ingen betalnings-id: inget anrop, ingen kurs', [ mbp_market_sek_ratio( $o3 ), $GLOBALS['stripe_calls'] ], [ null, 0 ] );

echo $fel ? "\n$fel av $n fel\n" : "alla $n gröna\n";
exit( $fel ? 1 : 0 );

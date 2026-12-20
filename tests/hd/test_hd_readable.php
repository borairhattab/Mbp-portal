<?php
/* PHP-tester för patientens skrivskyddade vy av hälsodeklarationen och rättelseläget (utan WordPress/databas):
 *   php tests/hd/test_hd_readable.php <sökväg till wordpress-plugin/mbp-portal-api>
 * Körs på servern (datorn saknar PHP), se tools/run-php-tests.sh. */
define( 'ABSPATH', '/fake/wp/' );
define( 'DAY_IN_SECONDS', 86400 ); define( 'MINUTE_IN_SECONDS', 60 );
$plugin_dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );
$GLOBALS['routes'] = [];
function register_rest_route( $ns, $route, $args ) { $GLOBALS['routes'][ $route ] = $args; }
function wp_date( $f, $ts = null ) { return gmdate( $f, $ts ?? time() ); }
class WC_Order { public array $m = []; function get_meta( $k ) { return $this->m[ $k ] ?? ''; } } class WP_Error {} class WP_REST_Request {} class WP_REST_Response {}

$n = 0; $f = 0;
function t( string $name, $got, $want ): void {
    global $n, $f; $n++;
    if ( $got !== $want ) { $f++; echo "FEL $name\n  fick   " . json_encode( $got, JSON_UNESCAPED_UNICODE ) . "\n  väntade " . json_encode( $want, JSON_UNESCAPED_UNICODE ) . "\n"; }
}

require $plugin_dir . '/includes/hd-schema.php';
require $plugin_dir . '/includes/rest/health-declaration.php';

t( 'personnummer 12 siffror maskas', mbp_hd_mask_pnr( '19900101-1234' ), '19900101-••••' );
t( 'personnummer 10 siffror maskas', mbp_hd_mask_pnr( '900101-1234' ), '900101-••••' );
t( 'skräp maskas helt', mbp_hd_mask_pnr( 'abc' ), '••••' );

$answers = [
    'first_name' => 'Anna', 'last_name' => 'Svensson', 'phone' => '0701234567', 'email' => 'a@example.se',
    'height_cm' => '170', 'weight_kg' => '65', 'personnummer' => '199001011234',
    'edd' => '2027-03-01', 'edd_confirmed' => 'ja', 'fetus_count' => '2', 'separate_placentas' => 'Vet ej',
    'ivf' => 'ja', 'ivf_info' => 'Cykel 2', 'ivf_egg_source' => 'Eget ägg',
    'heparin' => 'nej', 'heparin_info' => '', 'last_ultrasound_date' => '', 'previous_screening' => 'KUB', 'reveal_fetal_sex' => 'Nej',
    'gravida' => '2', 'para' => '1', 'genetic_affected_pregnancy' => 'nej', 'family_genetic_history' => 'vet_ej',
    'cancer_history' => 'ja', 'cancer_status' => 'Friskförklarad',
];
$heparin = function ( string $brand ): string {
    foreach ( mbp_hd_schema( $brand )['pregnancy']['fields'] as $f ) if ( $f['key'] === 'heparin' ) return $f['yes_warning'];
    return '';
};
t( 'heparintexten för niptonline nämner läkaren på Nipt Online', strpos( $heparin( 'niptonline' ), 'din läkare på Nipt Online.' ) !== false, true );
t( 'heparintexten för andra varumärken nämner inte Nipt Online', strpos( $heparin( '' ), 'Nipt Online' ), false );

$r = mbp_hd_readable_answers( mbp_hd_schema(), $answers );
$flat = [];
foreach ( $r as $s ) foreach ( $s['rows'] as $row ) $flat[ $row['label'] ] = $row['value'];
t( 'sektioner i schemats ordning', array_column( $r, 'title' ), [ 'Information om dig', 'Ytterligare information om dig', 'Aktuell graviditet', 'Medicinska uppgifter' ] );
t( 'namn och e-post', [ $flat['Förnamn'], $flat['E-post'] ], [ 'Anna', 'a@example.se' ] );
t( 'personnumret är maskat', $flat['Personnummer'], '19900101-••••' );
t( 'datum visas', $flat['Beräknat förlossningsdatum'], '2027-03-01' );
t( 'veckobekräftelsen visas inte', array_key_exists( 'edd_confirmed', $flat ) || in_array( 'ja', array_values( array_filter( $flat, fn( $k ) => str_contains( $k, 'bekräft' ), ARRAY_FILTER_USE_KEY ) ), true ), false );
t( 'två foster ger följdfrågan', $flat['Vet du om fostren har varsin moderkaka?'], 'Vet ej' );
t( 'ja med mer info', $flat['IVF'], 'Ja – Cykel 2' );
t( 'ja med följdfråga', $flat['IVF – Äggkälla'], 'Eget ägg' );
t( 'nej utan info', $flat['Genomgår du behandling med heparin eller heparinanalog (t.ex. heparin, enoxaparin,..)?'], 'Nej' );
t( 'vet ej', $flat['Familjehistoria av genetiska sjukdomar'], 'Vet ej' );
t( 'tomt valfritt fält blir tankstreck', $flat['Datum för senaste ultraljudsundersökning'], '–' );
t( 'cancer: svar och status', [ $flat['Har du haft cancersjukdom?'], $flat['Har du haft cancersjukdom? – Status'] ], [ 'Ja', 'Friskförklarad' ] );
$one = mbp_hd_readable_answers( mbp_hd_schema(), array_merge( $answers, [ 'fetus_count' => '1' ] ) );
$flat1 = []; foreach ( $one as $s ) foreach ( $s['rows'] as $row ) $flat1[ $row['label'] ] = $row['value'];
t( 'ett foster: ingen följdfråga om moderkaka', array_key_exists( 'Vet du om fostren har varsin moderkaka?', $flat1 ), false );
$no = mbp_hd_readable_answers( mbp_hd_schema(), array_merge( $answers, [ 'ivf' => 'nej' ] ) );
$flatn = []; foreach ( $no as $s ) foreach ( $s['rows'] as $row ) $flatn[ $row['label'] ] = $row['value']; 
t( 'nej: ingen följdfråga och ingen info', [ $flatn['IVF'], array_key_exists( 'IVF – Äggkälla', $flatn ) ], [ 'Nej', false ] );
t( 'tomma svar ger bara tankstreck, inget kraschar', count( mbp_hd_readable_answers( mbp_hd_schema(), [] ) ), 4 );

mbp_portal_register_health_declaration_routes();
$perm = static fn( string $r ) => $GLOBALS['routes'][ $r ]['permission_callback'] ?? 'saknas';
t( 'rättelse kräver personalinloggning', $perm( '/orders/(?P<id>\d+)/health-declaration/reopen' ), 'mbp_portal_auth_required' );
t( 'patientens vy är token-skyddad i handlern', [ $perm( '/hd/answers' ), $GLOBALS['routes']['/hd/answers']['callback'] ], [ '__return_true', 'mbp_portal_hd_get_answers' ] );

$o = new WC_Order();
$sub = [ '_mbp_hd_status' => 'submitted', '_mbp_hd_enc' => 'x' ];
$o->m = $sub;
t( 'standard: patienten ser ingenting', [ mbp_hd_patient_access( $o ), mbp_hd_can_correct( $o ) ], [ 'none', false ] );
$o->m = $sub + [ '_mbp_hd_patient_access' => 'view' ];
t( 'view: kan läsa, inte rätta', [ mbp_hd_patient_access( $o ), mbp_hd_can_correct( $o ) ], [ 'view', false ] );
$o->m = $sub + [ '_mbp_hd_patient_access' => 'edit' ];
t( 'edit: kan läsa och rätta', [ mbp_hd_patient_access( $o ), mbp_hd_can_correct( $o ) ], [ 'edit', true ] );
$o->m = $sub + [ '_mbp_hd_reopened_at' => '2026-12-12 10:00:00' ];
t( 'öppnad för rättelse räcker för att rätta (utan läsrätt)', [ mbp_hd_patient_access( $o ), mbp_hd_can_correct( $o ) ], [ 'none', true ] );
$o->m = [ '_mbp_hd_status' => 'deleted', '_mbp_hd_enc' => '', '_mbp_hd_patient_access' => 'edit' ];
t( 'raderad deklaration: inget synligt trots sparat läge', [ mbp_hd_patient_access( $o ), mbp_hd_can_correct( $o ) ], [ 'none', false ] );
$o->m = [ '_mbp_hd_status' => 'sent', '_mbp_hd_patient_access' => 'view' ];
t( 'ej inskickad: inget synligt', mbp_hd_patient_access( $o ), 'none' );
$o->m = $sub + [ '_mbp_hd_patient_access' => 'knas' ];
t( 'okänt värde tolkas som none', mbp_hd_patient_access( $o ), 'none' );
t( 'synlighet kräver personalinloggning', $perm( '/orders/(?P<id>\d+)/health-declaration/access' ), 'mbp_portal_auth_required' );

echo ( $n - $f ) . "/$n ok\n";
exit( $f ? 1 : 0 );

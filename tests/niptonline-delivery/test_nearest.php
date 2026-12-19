<?php
/* PHP-tester för niptonlines "närmaste provtagare": postnummer -> plats (exakt/ungefärlig) och sortering (utan WordPress):
 *   php tests/niptonline-delivery/test_nearest.php <sökväg till wordpress-plugin/mbp-portal-api>
 * Körs på servern (datorn saknar PHP). Pluginen niptonline-checkout hämtas relativt arg 1 (../niptonline-checkout). */
define( 'ABSPATH', '/fake/wp/' );
$plugin_dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );
$nipt = dirname( $plugin_dir ) . '/niptonline-checkout';
$TMP = sys_get_temp_dir() . '/niptco_test_' . bin2hex( random_bytes( 4 ) );
mkdir( $TMP . '/data', 0777, true );
file_put_contents( $TMP . '/data/se-postcodes.json', json_encode( [ '41103' => [ 57.703, 11.967 ], '41104' => [ 57.704, 11.968 ], '41105' => [ 58.9, 12.9, 0 ] ] ) );
define( 'NIPTCO_DIR', $TMP . '/' );
function add_action() {} function register_rest_route() {} function home_url( $p = '' ) { return 'https://niptonline.test' . $p; }
function niptco_nipt_proxy_nocache( $r ) { return $r; }
class WP_REST_Request {} class WP_REST_Response { function __construct( public $data = null, public $status = 200 ) {} }
require $nipt . '/includes/nearest-clinics.php';

$pass = 0; $fail = 0;
function t( $n, $ok ) { global $pass, $fail; if ( $ok ) { $pass++; echo "  ok  $n\n"; } else { $fail++; echo "FEL   $n\n"; } }

echo "== Postnummer\n";
t( 'exakt postnummer', niptco_postcode_point( '411 03' ) === [ 57.703, 11.967, true ] );
t( 'post med 0 som tredje värde är ungefärlig', niptco_postcode_point( '41105' ) === [ 58.9, 12.9, false ] );
$p = niptco_postcode_point( '41199' );
t( 'saknat postnummer ger prefixsnitt av exakta poster (ungefärligt)', $p && $p[2] === false && abs( $p[0] - 57.7035 ) < 0.001 );
t( 'fel längd ger null', niptco_postcode_point( '411' ) === null && niptco_postcode_point( 'abcde' ) === null );
t( 'okänt prefix ger null', niptco_postcode_point( '99999' ) === null );

echo "== Närmaste\n";
$clin = [
	'far'  => [ 'id' => 'far',  'name' => 'Långt', 'lat' => 59.3, 'lng' => 18.0 ],
	'near' => [ 'id' => 'near', 'name' => 'Nära',  'lat' => 57.704, 'lng' => 11.968, 'booking' => [ 'Drop-in' ], 'book_url' => 'http://x' ],
	'zero' => [ 'id' => 'zero', 'name' => 'Nollpunkt', 'lat' => 0, 'lng' => 0 ],
	'none' => [ 'id' => 'none', 'name' => 'Utan koordinater' ],
];
$rows = niptco_nearest_clinics( $clin, 57.703, 11.967, 8 );
t( 'sorterad på avstånd, nollpunkt och saknade koordinater döljs', array_column( $rows, 'id' ) === [ 'near', 'far' ] );
t( 'bokningslänk utan https tas bort', $rows[0]['bookUrl'] === '' && $rows[0]['booking'] === [ 'Drop-in' ] );

echo "== Riktig tabell (om den följer med)\n";
$real = $nipt . '/data/se-postcodes.json';
if ( is_readable( $real ) ) {
	$r = json_decode( file_get_contents( $real ), true );
	t( 'tabellen har över 18 000 postnummer med giltiga värden', count( $r ) > 18000 );
	t( 'Liljeholmen 11763 och Hässelby 16555 ligger rätt', abs( $r['11763'][0] - 59.31 ) < 0.01 && abs( $r['16555'][0] - 59.368 ) < 0.01 );
	t( 'tre göteborgska postnummer har olika plats', $r['41103'] !== $r['41263'] && $r['41103'] !== $r['41831'] );
} else { echo "  (tabellen ingår inte i testkopian, hoppar över)\n"; }
array_map( 'unlink', glob( $TMP . '/data/*' ) ); @rmdir( $TMP . '/data' ); @rmdir( $TMP );
echo "\n$pass ok, $fail fel\n";
exit( $fail ? 1 : 0 );

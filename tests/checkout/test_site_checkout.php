<?php
/* PHP-test: nya kassan (mbp-site). Personnummerregler, kryptering och vad som sparas på ordern.
 *   php tests/checkout/test_site_checkout.php
 * Alla nummer är påhittade testnummer (test = test data, ingen riktig person). */
define( 'ABSPATH', '/fake/' );
$hooks = []; $notices = [];
function add_action( $hook, $cb, $prio = 10, $args = 1 ) { global $hooks; $hooks[ $hook ][ $prio ][] = [ $cb, $args ]; }
function add_filter( ...$a ) { add_action( ...$a ); }
function run_hook( $hook, ...$a ) { global $hooks; $h = $hooks[ $hook ] ?? []; ksort( $h );
    foreach ( $h as $list ) foreach ( $list as [ $cb, $n ] ) $cb( ...array_slice( $a, 0, $n ) ); }
function sanitize_text_field( $s ) { return trim( $s ); }
function wp_unslash( $s ) { return $s; }
function wc_add_notice( $message, $type, $data = [] ) { global $notices; $notices[] = [ $data['id'] ?? '', $message ]; }
class Meta { public array $m = []; function update_meta_data( $k, $v ) { $this->m[ $k ] = $v; } }

$src = __DIR__ . '/../../wordpress-plugin/mbp-site/includes/checkout';
require "$src/class-mbp-pnr.php";
require "$src/fields.php";

$fail = 0;
function ok( $cond, $what ) { global $fail; if ( $cond ) echo "  ok    $what\n"; else { $fail++; echo "  FEL   $what\n"; } }
$today = '20261218';

/* ---------- Regler ---------- */
ok( MBP_PNR::normalize( '19800101-0001', $today ) === '198001010001', 'med bindestreck' ); // test
ok( MBP_PNR::normalize( ' 19800101 0001 ', $today ) === '198001010001', 'med mellanslag' ); // test
ok( MBP_PNR::normalize( '19800161-0008', $today ) === '198001610008', 'samordningsnummer' ); // test
ok( MBP_PNR::normalize( '8001010001', $today ) === null, 'tio siffror godtas inte' );
ok( MBP_PNR::normalize( '19800101-0002', $today ) === null, 'fel kontrollsiffra' ); // test
ok( MBP_PNR::normalize( '19800230-0000', $today ) === null, 'datum som inte finns' ); // test
ok( MBP_PNR::normalize( '20261219-0000', $today ) === null, 'framtida datum' ); // test
ok( MBP_PNR::normalize( "19800101-0001x", $today ) === null, 'skräp efter numret' ); // test
ok( MBP_PNR::normalize( '', $today ) === null, 'tomt' );
ok( MBP_PNR::mask( '198001010001' ) === '19800101-****', 'maskering' );

/* ---------- Validering i kassan ---------- */
function check( array $post ): array { global $notices; $notices = []; $_POST = $post; run_hook( 'woocommerce_checkout_process' ); return array_column( $notices, 0 ); }
$good = [ 'mbp_personnummer' => '19800101-0001', 'mbp_personnummer_repeat' => '198001010001' ]; // test
ok( check( $good ) === [], 'giltigt nummer, skrivet på två sätt, går igenom' );
ok( check( [] ) === [ 'mbp_personnummer', 'mbp_personnummer_repeat' ], 'utan fält stoppas beställningen' );
ok( check( [ 'mbp_personnummer' => '19800101-0002', 'mbp_personnummer_repeat' => '19800101-0002' ] ) === [ 'mbp_personnummer' ], 'ogiltigt nummer stoppas' ); // test
ok( check( [ 'mbp_personnummer' => '19800101-0001', 'mbp_personnummer_repeat' => '19800101-0019' ] ) === [ 'mbp_personnummer_repeat' ], 'olika nummer stoppas' ); // test

/* ---------- Lagring ---------- */
$_POST = $good;
$order = new Meta();
try { run_hook( 'woocommerce_checkout_create_order', $order ); $threw = false; } catch ( Exception $e ) { $threw = true; }
ok( $threw && $order->m === [], 'utan nyckel avbryts beställningen och inget sparas' );

define( 'MBP_PNR_KEY_B64', base64_encode( str_repeat( 'k', 32 ) ) ); // testnyckel, inte den riktiga
$order = new Meta();
run_hook( 'woocommerce_checkout_create_order', $order );
ok( array_keys( $order->m ) === [ '_mbp_pnr_enc', '_mbp_pnr_masked' ], 'bara krypterat och maskerat sparas' );
ok( $order->m['_mbp_pnr_masked'] === '19800101-****', 'maskerat värde' );
/* Läs tillbaka på samma sätt som portalen: libsodium om det finns, annars reservformatet (AES-256-GCM). */
$enc = $order->m['_mbp_pnr_enc'];
if ( strpos( $enc, 'gcm:' ) === 0 ) {
	$raw   = base64_decode( substr( $enc, 4 ) );
	$plain = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', str_repeat( 'k', 32 ), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );
} else {
	$raw   = base64_decode( $enc );
	$plain = sodium_crypto_secretbox_open( substr( $raw, 24 ), substr( $raw, 0, 24 ), str_repeat( 'k', 32 ) );
}
ok( $plain === '198001010001', 'samma krypteringsformat som portalen läser, tolv siffror' );

echo $fail ? "$fail FEL\n" : "alla gröna\n";
exit( $fail ? 1 : 0 );

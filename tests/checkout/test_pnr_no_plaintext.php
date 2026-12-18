<?php
/* PHP-test: personnummerfälten får aldrig sparas i klartext på order eller kundprofil.
 *   php tests/checkout/test_pnr_no_plaintext.php   (körs på servern av tools/run-php-tests.sh) */
define( 'ABSPATH', '/fake/' );
$hooks = [];
function add_action( $hook, $cb, $prio = 10, $args = 1 ) { global $hooks; $hooks[ $hook ][ $prio ][] = [ $cb, $args ]; }
function add_filter( ...$a ) { add_action( ...$a ); }
function run_hook( $hook, ...$a ) { global $hooks; $h = $hooks[ $hook ] ?? []; ksort( $h );
    foreach ( $h as $list ) foreach ( $list as [ $cb, $n ] ) $cb( ...array_slice( $a, 0, $n ) ); }
class WooCommerce {}
class Meta { public array $m = [];
    function update_meta_data( $k, $v ) { $this->m[ $k ] = $v; } function delete_meta_data( $k ) { unset( $this->m[ $k ] ); } }

require __DIR__ . '/../../wordpress-plugin/mbp-pnr-secure/mbp-pnr-secure.php';
define( 'MBP_PNR_KEY_B64', base64_encode( str_repeat( 'k', 32 ) ) ); // testnyckel, inte den riktiga
run_hook( 'plugins_loaded' );

$fail = 0;
function ok( $cond, $what ) { global $fail; if ( $cond ) echo "  ok    $what\n"; else { $fail++; echo "  FEL   $what\n"; } }

/* Påhittat testnummer, inte en riktig person. (Kontrollsiffran prövas inte här.) */
$pnr = '19800101-0008';
$_POST = [ 'billing_personnummer' => $pnr, 'billing_personnummer_repeat' => $pnr ];

$order = new Meta();
$order->m = [ '_billing_personnummer' => $pnr, '_billing_personnummer_repeat' => $pnr, '_billing_annat' => 'kvar' ]; // så lämnar WooCommerce ordern
run_hook( 'woocommerce_checkout_create_order', $order, [] );
ok( ! isset( $order->m['_billing_personnummer'] ), 'ingen klartext i första fältet' );
ok( ! isset( $order->m['_billing_personnummer_repeat'] ), 'ingen klartext i upprepningsfältet' );
ok( ! empty( $order->m['_mbp_pnr_enc'] ), 'krypterat personnummer sparas fortfarande' );
ok( ( $order->m['_mbp_pnr_masked'] ?? '' ) === '19800101-****', 'maskerat personnummer sparas fortfarande' );
ok( $order->m['_billing_annat'] === 'kvar', 'andra fält rörs inte' );
ok( ! in_array( $pnr, $order->m, true ) && ! in_array( '198001010008', $order->m, true ), 'numret finns inte någonstans i klartext' );

$customer = new Meta();
$customer->m = [ 'billing_personnummer' => $pnr, 'billing_personnummer_repeat' => $pnr, 'billing_annat' => 'kvar' ];
run_hook( 'woocommerce_checkout_update_customer', $customer, [] );
ok( $customer->m === [ 'billing_annat' => 'kvar' ], 'kundprofilen har ingen klartext kvar' );

/* Utan personnummerfält i formuläret (annan kassa) rensas ändå det som ligger på ordern. */
$_POST = [];
$other = new Meta();
$other->m = [ '_billing_personnummer_repeat' => $pnr ];
run_hook( 'woocommerce_checkout_create_order', $other, [] );
ok( $other->m === [], 'rensas även när inga fält skickats' );

echo $fail ? "$fail FEL\n" : "alla gröna\n";
exit( $fail ? 1 : 0 );

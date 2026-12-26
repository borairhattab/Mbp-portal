<?php
/* PHP-test: dold kopia (Bcc) till ägaren av "Behandlar beställning" på norska ordrar, och bara där.
 *   php tests/marknad/test_no_order_bcc.php <sökväg till wordpress-plugin/mbp-portal-api>
 * Körs på servern eller lokalt (se tools/run-php-tests.sh). Allt är påhittat. */
define( 'ABSPATH', '/fake/wp/' );
$plugin_dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );
$GLOBALS['filters'] = [];
function add_action( ...$a ) {} function add_filter( $tag, $cb, $prio = 10, $args = 1 ) { $GLOBALS['filters'][ $tag ][] = $cb; }
function is_email( $s ) { return strpos( (string) $s, '@' ) !== false; }
class WC_Order { public array $m = []; function get_meta( $k ) { return $this->m[ $k ] ?? ''; } }
$n = 0; $fel = 0;
function t( string $name, $got, $want ): void {
    global $n, $fel; $n++;
    if ( $got !== $want ) { $fel++; echo "FEL $name\n  fick   " . json_encode( $got ) . "\n  väntade " . json_encode( $want ) . "\n"; }
}
require_once $plugin_dir . '/includes/market.php';
require $plugin_dir . '/includes/emails.php';
function ord_( array $m ): WC_Order { $o = new WC_Order(); $o->m = $m; return $o; }
function hdr( string $id, $order, string $h = "Content-Type: text/html\r\n" ): string { return mbp_portal_bcc_no_processing_email( $h, $id, $order, null ); }

$no = ord_( [ '_mbp_brand' => 'niptonline', '_mbp_market' => 'NO' ] );
$se = ord_( [ '_mbp_brand' => 'niptonline' ] );
$pv = ord_( [ '_mbp_brand' => 'provitalia', '_mbp_market' => 'NO' ] );
t( 'filtret är anslutet till WooCommerce-rubrikerna', in_array( 'mbp_portal_bcc_no_processing_email', $GLOBALS['filters']['woocommerce_email_headers'] ?? [], true ), true );
t( 'norsk order: Bcc läggs på "Behandlar beställning"', hdr( 'customer_processing_order', $no ), "Content-Type: text/html\r\nBcc: borair@hotmail.com\r\n" );
t( 'svensk order: ingen Bcc', hdr( 'customer_processing_order', $se ), "Content-Type: text/html\r\n" );
t( 'annat varumärke: ingen Bcc', hdr( 'customer_processing_order', $pv ), "Content-Type: text/html\r\n" );
t( 'andra mejl på norsk order: ingen Bcc', [ hdr( 'new_order', $no ), hdr( 'customer_refunded_order', $no ), hdr( 'customer_invoice', $no ) ], array_fill( 0, 3, "Content-Type: text/html\r\n" ) );
t( 'redan en Bcc: läggs inte på igen', hdr( 'customer_processing_order', $no, "Bcc: annan@example.invalid\r\n" ), "Bcc: annan@example.invalid\r\n" );
t( 'inget orderobjekt: oförändrat', mbp_portal_bcc_no_processing_email( 'H', 'customer_processing_order', null, null ), 'H' );
echo "$n kontroller, $fel fel\n";
exit( $fel ? 1 : 0 );

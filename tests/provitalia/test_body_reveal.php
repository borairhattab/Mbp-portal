<?php
/* Längd/vikt följer med personnumrets loggade dekryptering (pnr/reveal) – bara för Provitalia-ordrar med sparade mått. */
define( 'ABSPATH', '/' );
define( 'MBP_PNR_KEY_B64', base64_encode( str_repeat( 'k', 32 ) ) );
$plugin_dir = $argv[1] ?? 'wordpress-plugin/mbp-portal-api';
$pass = 0; $fail = 0;
function t( string $n, bool $c, $x = '' ) { global $pass, $fail; if ( $c ) { $pass++; echo "  ok   $n\n"; } else { $fail++; echo "  FAIL $n -> " . json_encode( $x ) . "\n"; } }
class WP_Error { public $code; public $data; function __construct( $c = '', $m = '', $d = [] ) { $this->code = $c; $this->data = $d; } }
class WP_REST_Response { function __construct( public $data = null ) {} }
class WP_REST_Request implements ArrayAccess { function __construct( public array $p = [] ) {} function offsetGet( $k ): mixed { return $this->p[ $k ] ?? null; } function offsetExists( $k ): bool { return isset( $this->p[ $k ] ); } function offsetSet( $k, $v ): void {} function offsetUnset( $k ): void {} }
class WC_Order_Refund {}
class WC_Order { public array $m; function __construct( public int $id, array $m = [] ) { $this->m = $m; $GLOBALS['orders'][ $id ] = $this; } function get_id() { return $this->id; } function get_meta( $k ) { return $this->m[ $k ] ?? ''; } }
$GLOBALS['logs'] = [];
function wc_get_order( $id ) { return $GLOBALS['orders'][ $id ] ?? null; }
function rest_ensure_response( $d ) { return new WP_REST_Response( $d ); }
function mbp_portal_get_current_user() { return [ 'id' => 1, 'name' => 'Test', 'email' => 't@example.com', 'role' => 'admin' ]; }
function mbp_portal_get_client_ip() { return '127.0.0.1'; }
function mbp_wc_log( $m ) { $GLOBALS['logs'][] = $m; }
function current_time( $t ) { return '2026-12-21 10:00:00'; }
class Fake_DB { public $prefix = 'wp_'; function insert( $t, $d, $f ) { $GLOBALS['dblog'][] = $d['action'] . ':' . $d['order_number']; } }
$wpdb = new Fake_DB;
$GLOBALS['dblog'] = [];
function mbp_portal_is_provitalia_order( $o ): bool { return $o instanceof WC_Order && $o->get_meta( '_mbp_brand' ) === 'provitalia'; }
function register_rest_route() {}
require $plugin_dir . '/includes/rest/pnr.php';
$shop = file_get_contents( $plugin_dir . '/includes/rest/niptonline-shop.php' );
preg_match( '/function mbp_portal_niptonline_pnr_encrypt\(.*?\n}\n/s', $shop, $m );
eval( $m[0] );

$pnr  = '199001011239';
$body = mbp_portal_niptonline_pnr_encrypt( json_encode( [ 'height_cm' => 171, 'weight_kg' => 90.3 ] ) );
$req  = fn( $id ) => new WP_REST_Request( [ 'id' => $id ] );

echo "pnr/reveal med längd och vikt\n";
new WC_Order( 1, [ '_mbp_brand' => 'provitalia', '_mbp_pnr_enc' => mbp_portal_niptonline_pnr_encrypt( $pnr ), '_mbp_pv_body_enc' => $body ] );
$r = mbp_portal_pnr_reveal( $req( 1 ) );
t( 'Provitalia med mått: pnr, längd och vikt', $r->data['pnr'] === $pnr && $r->data['heightCm'] === 171 && $r->data['weightKg'] === 90.3, $r->data );
t( 'dekrypteringen loggas (en gång, samma som för personnumret)', $GLOBALS['dblog'] === [ 'PNR-DEKRYPTERING:1' ], $GLOBALS['dblog'] );
new WC_Order( 2, [ '_mbp_brand' => 'provitalia', '_mbp_pnr_enc' => mbp_portal_niptonline_pnr_encrypt( $pnr ) ] );
$r = mbp_portal_pnr_reveal( $req( 2 ) );
t( 'Provitalia utan mått: bara pnr (inga mått-nycklar)', $r->data['pnr'] === $pnr && ! array_key_exists( 'heightCm', $r->data ) && ! array_key_exists( 'weightKg', $r->data ), $r->data );
new WC_Order( 3, [ '_mbp_brand' => 'niptonline', '_mbp_pnr_enc' => mbp_portal_niptonline_pnr_encrypt( $pnr ), '_mbp_pv_body_enc' => $body ] );
$r = mbp_portal_pnr_reveal( $req( 3 ) );
t( 'andra varumärken får aldrig mått med', $r->data['pnr'] === $pnr && ! array_key_exists( 'heightCm', $r->data ), $r->data );
new WC_Order( 4, [ '_mbp_brand' => 'provitalia', '_mbp_pnr_enc' => mbp_portal_niptonline_pnr_encrypt( $pnr ), '_mbp_pv_body_enc' => 'skräp' ] );
$r = mbp_portal_pnr_reveal( $req( 4 ) );
t( 'trasig mått-post ger bara pnr, inget fel', $r->data['pnr'] === $pnr && ! array_key_exists( 'heightCm', $r->data ), $r->data );
new WC_Order( 5, [ '_mbp_brand' => 'provitalia', '_mbp_pv_body_enc' => $body ] );
$r = mbp_portal_pnr_reveal( $req( 5 ) );
t( 'raderat personnummer: 404, inga mått läcker', $r instanceof WP_Error && $r->data['status'] === 404 );

echo "\nResultat: $pass ok, $fail fel\n";
exit( $fail ? 1 : 0 );

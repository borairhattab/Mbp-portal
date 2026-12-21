<?php
/* PHP-test: returetikett för norska patienter hos klinik (Strömstad): Galenius Health AB som avsändare, ingen utgående,
 * dubbelbokningsskydd, spärrar. Bokningen mot PostNord är fejkad (inget anrop, ingen kostnad).
 *   php tests/postnord-kit/test_clinic_return.php <sökväg till wordpress-plugin/mbp-portal-api>   (körs på servern) */
define( 'ABSPATH', '/fake/' );
$plugin_dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );
$GLOBALS['opts'] = [];
function add_action( ...$a ) {}
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function add_option( $k, $v, $d = '', $a = 'yes' ) { if ( isset( $GLOBALS['opts'][ $k ] ) ) return false; $GLOBALS['opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opts'][ $k ] ); return true; }
function mbp_portal_decrypt_message( $x ) { return $x; }
function current_time( $t ) { return '2026-12-21 22:00:00'; }
function wp_generate_password( $n = 12, $s = true ) { return 'abcdefghij'; }
class WP_Error { public $c; public $m; function __construct( $c = '', $m = '', $d = [] ) { $this->c = $c; $this->m = $m; } function get_error_message() { return $this->m; } function get_error_code() { return $this->c; } }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
class WC_Order_Refund {}
class WC_Order {
    public array $m = []; public int $id = 3944; public string $status = 'on-hold'; public array $notes = [];
    function get_id() { return $this->id; }
    function get_status() { return $this->status; }
    function get_meta( $k ) { return $this->m[ $k ] ?? ''; }
    function update_meta_data( $k, $v ) { $this->m[ $k ] = $v; }
    function delete_meta_data( $k ) { unset( $this->m[ $k ] ); }
    function save() { $GLOBALS['saved'] = true; }
}
$GLOBALS['order'] = null; $GLOBALS['clinics'] = [ 1 => [ 'id' => 1, 'type' => 'own' ], 2 => [ 'id' => 2, 'type' => 'provio' ] ];
function wc_get_order( $id ) { return $GLOBALS['order']; }
function mbp_portal_order_market( $o ) { return $o->m['_mbp_market'] === 'NO' ? 'NO' : 'SE'; }
function mbp_clinic_get( int $id ): ?array { return $GLOBALS['clinics'][ $id ] ?? null; }
$GLOBALS['calls'] = [];
function mbp_pnx_book_manual( array $in, array $op ) {
    $GLOBALS['calls'][] = $in;
    if ( ! empty( $GLOBALS['fail'] ) ) return new WP_Error( 'mbp_pn_rejected', 'PostNord avvisade bokningen: test', [ 'status' => 502 ] );
    $n = count( $GLOBALS['calls'] );
    return [ 'rows' => [ [ 'id' => 90 + $n, 'trackingId' => '0057313290000000000' . $n, 'dir' => 'in' ] ], 'mode' => 'return', 'env' => 'prod' ];
}
require $plugin_dir . '/includes/postnord.php';
require $plugin_dir . '/includes/postnord-clinic-return.php';
$pass = 0; $fail = 0;
function t( $n, $c ) { global $pass, $fail; if ( $c ) { $pass++; echo "  ok   $n\n"; } else { $fail++; echo "  FAIL $n\n"; } }
function mkorder( array $m = [], string $status = 'on-hold' ): WC_Order {
    $o = new WC_Order(); $o->status = $status;
    $o->m = $m + [ '_mbp_market' => 'NO', '_mbp_clinic_id' => 1 ];
    $GLOBALS['order'] = $o; return $o;
}
$op = [ 'name' => 'Test Testsson', 'id' => 1, 'email' => 'x@example.test', 'role' => 'agare' ];
// PostNord på, nyckel finns (dekrypteringen är fejkad: värdet är JSON)
update_option( MBP_PN_SETTINGS_OPT, [ 'enabled' => true, 'env' => 'prod' ] );
update_option( MBP_PN_KEYS_OPT, '{"prod":"abcdefghijklmnop1234"}' );

echo "Behörighet och spärrar\n";
t( 'norsk order med egen klinik: får skapa returetikett', mbp_pn_clinic_return_reason( mkorder() ) === null && mbp_pn_clinic_return_state( mkorder() )['canBook'] === true );
$o = mkorder( [ '_mbp_market' => 'SE' ] );
t( 'svensk order: inte aktuell (ingen knapp)', mbp_pn_clinic_return_state( $o )['eligible'] === false && mbp_pn_clinic_return_state( $o )['canBook'] === false );
t( 'norsk order utan klinik: inte aktuell', mbp_pn_clinic_return_state( mkorder( [ '_mbp_clinic_id' => 0 ] ) )['eligible'] === false );
t( 'annan klinik än egen (Provio): inte aktuell', mbp_pn_clinic_return_state( mkorder( [ '_mbp_clinic_id' => 2 ] ) )['eligible'] === false );
t( 'okänd klinik: inte aktuell', mbp_pn_clinic_return_state( mkorder( [ '_mbp_clinic_id' => 99 ] ) )['eligible'] === false );
t( 'återbetald order: aktuell men kan inte bokas, med förklaring', ( $s = mbp_pn_clinic_return_state( mkorder( [], 'refunded' ) ) ) && $s['eligible'] === true && $s['canBook'] === false && $s['reason'] !== null );
t( 'raderad/överförd order spärras', mbp_pn_clinic_return_reason( mkorder( [ '_mbp_pv_data_deleted_at' => 'x' ] ) ) !== null );
update_option( MBP_PN_SETTINGS_OPT, [ 'enabled' => false ] );
t( 'PostNord avstängt: kan inte bokas', mbp_pn_clinic_return_state( mkorder() )['canBook'] === false );
update_option( MBP_PN_SETTINGS_OPT, [ 'enabled' => true, 'env' => 'prod', 'returnSender' => [ 'postcode' => '12' ] ] );
t( 'ofullständig avsändare spärras med tydlig text', strpos( (string) mbp_pn_clinic_return_reason( mkorder() ), 'Galenius' ) !== false );
update_option( MBP_PN_SETTINGS_OPT, [ 'enabled' => true, 'env' => 'prod' ] );

echo "\nBokning\n";
$GLOBALS['calls'] = []; $o = mkorder();
$r = mbp_pn_book_clinic_return( 3944, $op );
$c = $GLOBALS['calls'][0] ?? [];
t( 'bokar en retur (bara retur, inget utgående), etikett som PDF', ! is_wp_error( $r ) && count( $GLOBALS['calls'] ) === 1 && $c['mode'] === 'return' && $c['delivery'] === 'label' );
t( 'avsändare är Galenius Health AB, Gamla vägen 1, 426 77 Västra Frölunda', $c['name'] === 'Galenius Health AB' && $c['address1'] === 'Gamla vägen 1' && $c['postcode'] === '42677' && $c['city'] === 'Västra Frölunda' );
t( 'kopplas till ordern, ingen patientuppgift skickas (ingen mobil, e-post eller patientnamn)', $c['orderNumber'] === '3944' && ! isset( $c['phone'] ) && ! isset( $c['email'] ) && strpos( json_encode( $c ), 'Test Testsson' ) === false );
t( 'ordern kommer ihåg etiketten (nummer, paketlista-id, tid, vem)', $r['count'] === 1 && $r['last']['trackingId'] === '00573132900000000001' && $r['last']['shipmentId'] === 91 && $r['last']['bookedBy'] === 'Test Testsson' );
$before = count( $GLOBALS['calls'] );
$r2 = mbp_pn_book_clinic_return( 3944, $op );
t( 'andra klicket utan bekräftelse stoppas (ingen dubblett)', is_wp_error( $r2 ) && $r2->c === 'mbp_pn_exists' && count( $GLOBALS['calls'] ) === $before );
$r3 = mbp_pn_book_clinic_return( 3944, $op, true );
t( 'med medvetet val skapas en till, nyast först, båda sparade', ! is_wp_error( $r3 ) && $r3['count'] === 2 && $r3['last']['trackingId'] === '00573132900000000002' );
t( 'låset släpps efter bokningen', mbp_pn_lock( 3944 + 200000000 ) === true );
mbp_pn_unlock( 3944 + 200000000 );

echo "\nFel hos PostNord\n";
$GLOBALS['fail'] = true; $o = mkorder(); $GLOBALS['calls'] = [];
$r = mbp_pn_book_clinic_return( 3944, $op );
t( 'PostNord avvisar: felet visas och inget sparas på ordern', is_wp_error( $r ) && $r->c === 'mbp_pn_rejected' && ! isset( $o->m['_mbp_pn_clinic_returns'] ) );
t( 'efter fel går det att försöka igen (låset släppt)', mbp_pn_lock( 3944 + 200000000 ) === true );
mbp_pn_unlock( 3944 + 200000000 );
$GLOBALS['fail'] = false;
$o = mkorder( [], 'refunded' ); $GLOBALS['calls'] = [];
$r = mbp_pn_book_clinic_return( 3944, $op );
t( 'spärrad order bokas aldrig (inget anrop)', is_wp_error( $r ) && $r->c === 'mbp_pn_not_allowed' && count( $GLOBALS['calls'] ) === 0 );

echo "\nStandardvärden\n";
$d = mbp_pn_defaults();
t( 'standardavsändare för retur är Galenius Health AB', $d['returnSender']['name'] === 'Galenius Health AB' && $d['returnSender']['postcode'] === '42677' );
t( 'Life Genomics är fortfarande betalare och mottagare (kundnummer och retur-tjänst oförändrade)', $d['customerNumber'] === '20999769' && $d['serviceRet'] === '24' && $d['sender']['name'] === 'Life Genomics AB' );
echo "\n$pass ok, $fail fel\n"; exit( $fail ? 1 : 0 );

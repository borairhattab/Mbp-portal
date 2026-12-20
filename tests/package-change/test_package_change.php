<?php
/* PHP-test: paketbyte på niptonline-order (beräkning, spärrar, bytet, idempotens, webhook).
 *   php tests/package-change/test_package_change.php <sökväg till wordpress-plugin/mbp-portal-api>   (körs på servern) */
define( 'ABSPATH', '/fake/' );
$plugin_dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );
function add_action( ...$a ) {}
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s ); }
function sanitize_key( $s ) { return strtolower( preg_replace( '/[^a-zA-Z0-9_\-]/', '', (string) $s ) ); }
function current_time( $t ) { return '2026-12-15 12:00:00'; }
function wp_date( $f, $ts = null ) { return gmdate( $f, $ts ?? 0 ); }
class WP_Error { function __construct( public $code = '', public $message = '', public $data = [] ) {} function get_error_message() { return $this->message; } }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
class WP_REST_Request {}
class WC_Product { function __construct( public int $id, public string $name, public float $price, public array $attrs ) {}
    function get_id() { return $this->id; } function get_name() { return $this->name; } function get_price() { return $this->price; } function get_attributes() { return $this->attrs; } }
class WC_Order_Item { public array $m = [];
    function __construct( public int $variation, public string $name, public float $sub, public float $total ) { $this->m['nipt-paket'] = $name; }
    function get_variation_id() { return $this->variation; } function set_variation_id( $v ) { $this->variation = $v; }
    function get_name() { return $this->name; } function set_name( $n ) { $this->name = $n; }
    function get_subtotal() { return $this->sub; } function set_subtotal( $v ) { $this->sub = $v; }
    function get_total() { return $this->total; } function set_total( $v ) { $this->total = $v; }
    function get_meta( $k ) { return $this->m[ $k ] ?? ''; } function update_meta_data( $k, $v ) { $this->m[ $k ] = $v; } function save() {} }
class WC_Order { public array $m = []; public array $notes = []; public array $items = []; public string $status = 'completed'; public float $refunded = 0; public float $noise = 0; public float $bump = 0; public int $calc = 0;
    function __construct( public int $id = 3891 ) { $this->m['_mbp_brand'] = 'niptonline'; }
    function get_id() { return $this->id; } function get_order_number() { return (string) $this->id; } function get_status() { return $this->status; }
    function get_meta( $k ) { return $this->m[ $k ] ?? ''; } function update_meta_data( $k, $v ) { $this->m[ $k ] = $v; } function delete_meta_data( $k ) { unset( $this->m[ $k ] ); }
    function get_items() { return $this->items; } function get_total_refunded() { return $this->refunded; }
    function get_total() { $t = $this->noise; foreach ( $this->items as $i ) $t += $i->total; return (float) $t; }
    function calculate_totals( $x = true ) { $this->calc++; $this->noise += $this->bump; } function save() {}
    function add_order_note( $t, $c = false ) { $this->notes[] = $t; }
    function get_billing_email() { return 'pat@example.com'; } function get_billing_first_name() { return 'Anna'; } }
class WPDB { function prepare( $q, ...$a ) { return $q; } function get_var( $q ) { return 1; } }
$wpdb = new WPDB();
$GLOBALS['order'] = null; $GLOBALS['mails'] = 0; $GLOBALS['logs'] = [];
function wc_get_order( $id ) { return $GLOBALS['order']; }
function wc_get_orders( $a ) { return []; }
function wc_get_product( $id ) {
    $d = [ 2716 => [ 'NIPT test online - NIPT Basic', 4290, 'NIPT Basic' ], 2717 => [ 'NIPT test online - NIPT Standard', 4790, 'NIPT Standard' ], 2718 => [ 'NIPT test online - NIPT Pro', 6490, 'NIPT Pro' ],
           3706 => [ 'NIPT test online - NIPT Twins Basic', 4290, 'NIPT Twins Basic' ], 3707 => [ 'NIPT test online - NIPT Twins Pro', 6490, 'NIPT Twins Pro' ] ];
    return isset( $d[ $id ] ) ? new WC_Product( $id, $d[ $id ][0], $d[ $id ][1], [ 'nipt-paket' => $d[ $id ][2] ] ) : null;
}
function mbp_portal_niptonline_package_map(): array { return [ 'basic' => 2716, 'standard' => 2717, 'pro' => 2718, 'twins-basic' => 3706, 'twins-pro' => 3707 ]; }
function mbp_portal_write_extended_log( $a, $id, $op ) { $GLOBALS['logs'][] = $a; }
function mbp_portal_send_patient_mail( ...$a ) { $GLOBALS['mails']++; return true; }
require $plugin_dir . '/includes/market.php';
require $plugin_dir . '/includes/package-change.php';
$pass = 0; $fail = 0;
function t( $n, $c ) { global $pass, $fail; if ( $c ) { $pass++; echo "  ok   $n\n"; } else { $fail++; echo "  FAIL $n\n"; } }
function mk( int $var = 2716, float $sub = 4290, float $tot = 4290 ): WC_Order {
    $o = new WC_Order(); $o->items = [ 602 => new WC_Order_Item( $var, wc_get_product( $var )->get_name(), $sub, $tot ) ];
    $o->m['_mbp_package_slug'] = array_flip( mbp_portal_niptonline_package_map() )[ $var ]; $o->m['_mbp_package_snapshot'] = '[1]';
    $GLOBALS['order'] = $o; $GLOBALS['mails'] = 0; $GLOBALS['logs'] = []; return $o;
}
$op = [ 'id' => 5, 'name' => 'Tester', 'email' => 't@x', 'role' => 'owner' ];

echo "Paket, priser, val\n";
t( 'grupper', mbp_pkg_group( 'basic' ) === 'single' && mbp_pkg_group( 'twins-pro' ) === 'twins' && mbp_pkg_group( 'x' ) === null );
$o = mk(); $opts = mbp_pkg_options( $o );
t( 'Basic: Standard +500 och Pro +2200, ingen nedgradering', count( $opts ) === 2 && $opts[0]['slug'] === 'standard' && $opts[0]['direction'] === 'up' && $opts[0]['amount'] == 500 && $opts[1]['slug'] === 'pro' && $opts[1]['amount'] == 2200 );
$o = mk( 2718, 6490, 6490 ); $opts = mbp_pkg_options( $o );
t( 'Pro: nedgradering till Basic (2200) och Standard (1700)', count( $opts ) === 2 && $opts[0]['slug'] === 'basic' && $opts[0]['direction'] === 'down' && $opts[0]['amount'] == 2200 && $opts[1]['slug'] === 'standard' && $opts[1]['amount'] == 1700 );
$o = mk( 3706, 4290, 4290 ); $opts = mbp_pkg_options( $o );
t( 'Twins Basic kan bara bli Twins Pro (aldrig enkelpaket)', count( $opts ) === 1 && $opts[0]['slug'] === 'twins-pro' && $opts[0]['amount'] == 2200 );

echo "\nSpärrar\n";
$o = mk(); t( 'betald niptonline-order är OK', mbp_pkg_eligibility( $o )[0] === true );
$o = mk(); $o->m['_mbp_market'] = 'NO'; t( 'norsk order kan inte byta paket', mbp_pkg_eligibility( $o )[0] === false );
foreach ( [ 'pending', 'refunded', 'cancelled', 'failed' ] as $s ) { $o = mk(); $o->status = $s; t( "status $s spärras", mbp_pkg_eligibility( $o )[0] === false ); }
$o = mk(); $o->m['_mbp_nipt_closed_at'] = 'x'; t( 'avslutat ärende spärras', mbp_pkg_eligibility( $o )[0] === false );
$o = mk(); $o->m['_mbp_nipt_result_delivered_at'] = 'x'; t( 'levererat provsvar spärras', mbp_pkg_eligibility( $o )[0] === false );
$o = mk(); $o->refunded = 100; t( 'order med återbetalning spärras', mbp_pkg_eligibility( $o )[0] === false );
$o = mk(); $o->m['_mbp_brand'] = 'minablodprover'; t( 'annat varumärke spärras', mbp_pkg_eligibility( $o )[0] === false );
$o = mk(); $o->items[603] = new WC_Order_Item( 2717, 'x', 1, 1 ); t( 'två orderrader spärras', mbp_pkg_eligibility( $o )[0] === false );
$o = mk(); $o->items = [ 1 => new WC_Order_Item( 999, 'Okänd', 100, 100 ) ]; t( 'okänd variant spärras', mbp_pkg_eligibility( $o )[0] === false );
$o = mk(); $o->m['_mbp_remiss_lp_at'] = 'x'; $o->m['_mbp_dr_portal_at'] = 'y'; $o->m['_mbp_sampling_status'] = 'submitted';
t( 'varningar när labbet redan fått uppgifter (3 st)', count( mbp_pkg_warnings( $o ) ) === 3 && count( mbp_pkg_warnings( mk() ) ) === 0 );

echo "\nUppgradering Basic -> Standard\n";
$o = mk(); $o->m['_mbp_remiss_lp_at'] = 'x'; $o->m['_mbp_pkg_pending'] = '{"url":"u"}';
$r = mbp_pkg_apply( $o, 'standard', [ 'kind' => 'upgrade', 'amount' => 500, 'ref' => 'pi_A', 'via' => 'Stripe-betallänk', 'by' => 'Tester', 'lab_by' => 'Tester', 'operator' => $op, 'notify' => true ] );
$it = $o->items[602];
t( 'status applied', is_array( $r ) && $r['status'] === 'applied' );
t( 'orderraden är Standard, variant 2717, 4790 kr', $it->variation === 2717 && $it->name === 'NIPT test online - NIPT Standard' && $it->total == 4790 && $it->sub == 4790 && $it->m['nipt-paket'] === 'NIPT Standard' );
t( 'ordern räknades om och slug är standard', $o->calc === 1 && $o->m['_mbp_package_slug'] === 'standard' && $o->get_total() == 4790 );
$log = json_decode( $o->m['_mbp_package_changes'], true ); $pay = json_decode( $o->m['_mbp_extra_payments'], true );
t( 'bytet loggat med från/till/belopp/ref/vem', count( $log ) === 1 && $log[0]['from'] === 'basic' && $log[0]['to'] === 'standard' && $log[0]['diff'] == 500 && $log[0]['ref'] === 'pi_A' && $log[0]['labConfirmedBy'] === 'Tester' && $log[0]['totalBefore'] == 4290 && $log[0]['totalAfter'] == 4790 );
t( 'betalningen registrerad', count( $pay ) === 1 && $pay[0]['ref'] === 'pi_A' && $pay[0]['kind'] === 'upgrade' && $pay[0]['amount'] == 500 );
t( 'snapshot och väntande länk rensade, remissmarkering orörd utan reset', ! isset( $o->m['_mbp_package_snapshot'] ) && ! isset( $o->m['_mbp_pkg_pending'] ) && isset( $o->m['_mbp_remiss_lp_at'] ) );
t( 'orderanteckning, åtkomstlogg och bekräftelsemejl', count( $o->notes ) === 1 && strpos( $o->notes[0], 'Paketbyte NIPT Basic → NIPT Standard (+500 kr' ) === 0 && $GLOBALS['logs'] === [ 'PAKETBYTE' ] && $GLOBALS['mails'] === 1 );
$r = mbp_pkg_apply( $o, 'standard', [ 'kind' => 'upgrade', 'amount' => 500, 'ref' => 'pi_A', 'operator' => $op ] );
t( 'samma betalning igen är idempotent (ingen ny logg, ingen ny summa)', $r['status'] === 'already' && count( json_decode( $o->m['_mbp_package_changes'], true ) ) === 1 && $o->get_total() == 4790 );

echo "\nReset, rabatt, nedgradering\n";
$o = mk(); foreach ( [ '_mbp_remiss_giddir_at', '_mbp_remiss_lp_at', '_mbp_remisser_done_at', '_mbp_dr_portal_at' ] as $k ) $o->m[ $k ] = 'x';
mbp_pkg_apply( $o, 'standard', [ 'kind' => 'upgrade', 'amount' => 500, 'ref' => 'pi_B', 'reset' => true ] );
t( 'reset nollställer remiss- och Dr.Portal-markeringar', ! isset( $o->m['_mbp_remiss_giddir_at'] ) && ! isset( $o->m['_mbp_remiss_lp_at'] ) && ! isset( $o->m['_mbp_remisser_done_at'] ) && ! isset( $o->m['_mbp_dr_portal_at'] ) && strpos( $o->notes[0], 'nollställdes' ) !== false );
$o = mk( 2716, 4290, 3990 ); // rabatterad order (300 kr)
mbp_pkg_apply( $o, 'standard', [ 'kind' => 'upgrade', 'amount' => 500, 'ref' => 'pi_C' ] );
t( 'rabattad order behåller sin rabatt: 3990 + 500 = 4490, listpris på raden', $o->get_total() == 4490 && $o->items[602]->sub == 4790 );
$o = mk( 2717, 4790, 4790 );
$r = mbp_pkg_apply( $o, 'basic', [ 'kind' => 'downgrade', 'amount' => 500, 'ref' => 're_D', 'force' => true, 'notify' => true ] );
t( 'nedgradering Standard -> Basic: 4790 -> 4290, loggad som downgrade, mejl skickat', $r['status'] === 'applied' && $o->get_total() == 4290 && $o->items[602]->variation === 2716 && json_decode( $o->m['_mbp_package_changes'], true )[0]['kind'] === 'downgrade' && $GLOBALS['mails'] === 1 && strpos( $o->notes[0], '−500 kr' ) !== false );
$o = mk( 2717, 4790, 400 ); $r = mbp_pkg_apply( $o, 'basic', [ 'kind' => 'downgrade', 'amount' => 500, 'ref' => 're_E', 'force' => true ] );
t( 'nedgradering större än betalt belopp avvisas', is_wp_error( $r ) && $o->items[602]->variation === 2717 );

echo "\nSkydd mot felaktiga byten\n";
$o = mk(); $r = mbp_pkg_apply( $o, 'standard', [ 'kind' => 'upgrade', 'amount' => 0, 'ref' => 'x' ] ); t( 'belopp 0 avvisas', is_wp_error( $r ) && $o->items[602]->variation === 2716 );
$o = mk(); $r = mbp_pkg_apply( $o, 'twins-pro', [ 'kind' => 'upgrade', 'amount' => 500, 'ref' => 'x' ] ); t( 'byte mellan enkel- och tvillingpaket avvisas', is_wp_error( $r ) && $o->items[602]->variation === 2716 );
$o = mk(); $r = mbp_pkg_apply( $o, 'basic', [ 'kind' => 'upgrade', 'amount' => 500, 'ref' => 'x' ] ); t( 'byte till samma paket avvisas', is_wp_error( $r ) );
$o = mk(); $o->status = 'refunded'; $r = mbp_pkg_apply( $o, 'standard', [ 'kind' => 'upgrade', 'amount' => 500, 'ref' => 'x' ] ); t( 'spärrad order avvisas utan force', is_wp_error( $r ) && $o->items[602]->variation === 2716 );
$o = mk(); $o->status = 'refunded'; $o->m['_mbp_nipt_closed_at'] = 'x'; $r = mbp_pkg_apply( $o, 'standard', [ 'kind' => 'upgrade', 'amount' => 500, 'ref' => 'x', 'force' => true ] ); t( 'redan betald betalning genomförs med force trots spärr', is_array( $r ) );
$o = mk(); $o->bump = 10;
$r = mbp_pkg_apply( $o, 'standard', [ 'kind' => 'upgrade', 'amount' => 500, 'ref' => 'x' ] );
t( 'summan stämmer inte efter omräkning: byte rullas tillbaka', is_wp_error( $r ) && $o->items[602]->variation === 2716 && $o->items[602]->total == 4290 && ! isset( $o->m['_mbp_package_changes'] ) );

echo "\nBetalningskontroll\n";
$pi = [ 'id' => 'pi_X', 'status' => 'succeeded', 'currency' => 'sek', 'amount' => 50000 ];
$o = mk(); t( 'rätt betalning genomförs', is_array( mbp_pkg_settle( $o, $pi, 'standard', 50000, [ 'operator' => $op ] ) ) && $o->get_total() == 4790 );
foreach ( [ [ 'status' => 'requires_payment_method' ], [ 'currency' => 'eur' ], [ 'amount' => 40000 ] ] as $bad ) { $o = mk(); $r = mbp_pkg_settle( $o, array_merge( $pi, $bad ), 'standard', 50000, [] ); t( 'avvisas: ' . json_encode( $bad ), is_wp_error( $r ) && $o->items[602]->variation === 2716 ); }

echo "\nWebhook\n";
$pend = [ 'to' => 'standard', 'amount' => 500, 'url' => 'https://buy.stripe.com/x', 'link_id' => 'plink_1', 'labConfirmedBy' => 'Tester', 'reset' => false ];
$wpi = [ 'id' => 'pi_W', 'status' => 'succeeded', 'currency' => 'sek', 'amount' => 50000, 'metadata' => [ 'order_id' => '3891', 'kind' => 'package_upgrade', 'to' => 'standard' ] ];
$o = mk(); $o->m['_mbp_pkg_pending'] = json_encode( $pend ); mbp_pkg_webhook_succeeded( $wpi );
t( 'betalning som matchar väntande länk byter paket automatiskt', $o->get_total() == 4790 && $o->m['_mbp_package_slug'] === 'standard' && ! isset( $o->m['_mbp_pkg_pending'] ) && $GLOBALS['mails'] === 1 );
mbp_pkg_webhook_succeeded( $wpi );
t( 'webhook levererad två gånger ändrar inget mer', $o->get_total() == 4790 && count( json_decode( $o->m['_mbp_package_changes'], true ) ) === 1 );
$o = mk(); mbp_pkg_webhook_succeeded( $wpi );
t( 'utan väntande länk: ingen ändring men VARNING på ordern', $o->get_total() == 4290 && strpos( $o->notes[0] ?? '', 'VARNING' ) === 0 );
$o = mk(); $o->m['_mbp_pkg_pending'] = json_encode( $pend ); $w2 = $wpi; $w2['amount'] = 60000; mbp_pkg_webhook_succeeded( $w2 );
t( 'fel belopp: ingen ändring, VARNING', $o->get_total() == 4290 && strpos( $o->notes[0] ?? '', 'VARNING' ) === 0 );
$o = mk(); $o->m['_mbp_brand'] = 'minablodprover'; $o->m['_mbp_pkg_pending'] = json_encode( $pend ); mbp_pkg_webhook_succeeded( $wpi );
t( 'order som inte är niptonline rörs aldrig', $o->get_total() == 4290 && $o->notes === [] );
$o = mk(); $o->status = 'completed'; $o->m['_mbp_nipt_closed_at'] = 'x'; $o->m['_mbp_pkg_pending'] = json_encode( $pend ); mbp_pkg_webhook_succeeded( $wpi );
t( 'redan betald länk genomförs även om ärendet hunnit avslutas', $o->get_total() == 4790 );
echo "\n$pass ok, $fail fel\n"; exit( $fail ? 1 : 0 );

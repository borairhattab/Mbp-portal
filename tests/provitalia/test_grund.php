<?php
/* PHP-tester för Provitalia-grunden (steg 1) – kör utan WordPress eller databas:
 *   php tests/provitalia/test_grund.php <sökväg till wordpress-plugin/mbp-portal-api>
 * Datorn saknar PHP, så testet körs på servern (se docs/provitalia-logg.md).
 * WordPress/WooCommerce-funktioner som filerna använder är fejkade nedan. */
define( 'ABSPATH', '/fake/' );
$plugin_dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );
define( 'MBP_PORTAL_DIR', $plugin_dir . '/' );

/* ---------- Fejkad hook-motor ---------- */
$GLOBALS['filters'] = [];
function add_filter( $tag, $cb, $prio = 10, $args = 1 ) { $GLOBALS['filters'][ $tag ][ $prio ][] = [ $cb, $args ]; }
function add_action( $tag, $cb, $prio = 10, $args = 1 ) { add_filter( $tag, $cb, $prio, $args ); }
function apply_filters( $tag, $value, ...$extra ) {
    if ( empty( $GLOBALS['filters'][ $tag ] ) ) return $value;
    ksort( $GLOBALS['filters'][ $tag ] );
    foreach ( $GLOBALS['filters'][ $tag ] as $cbs ) {
        foreach ( $cbs as [ $cb, $n ] ) {
            $value = $cb( ...array_slice( array_merge( [ $value ], $extra ), 0, $n ) );
        }
    }
    return $value;
}
function do_action( $tag, ...$args ) { echo '[' . $tag . ']'; }

/* ---------- Fejkade WP/WC-funktioner ---------- */
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $s ) { return (string) $s; }
function esc_url_raw( $s ) { return (string) $s; }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function home_url( $p = '' ) { return 'https://minablodprover.se' . $p; }
function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ); }
function wp_unslash( $s ) { return $s; }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function get_posts( $args ) {
    $key = $args['meta_value'] ?? '';
    $id  = $GLOBALS['key_owner'][ $key ] ?? null;
    if ( $id === null || in_array( $id, $args['exclude'] ?? [], true ) ) return [];
    return [ $id ];
}
class WC_Admin_Meta_Boxes { public static array $errors = []; static function add_error( $m ) { self::$errors[] = $m; } }

class WC_Order_Item { function __construct( public string $name ) {} function get_name() { return $this->name; } }
class WC_Order {
    function __construct( public array $meta = [], public int $id = 7 ) {}
    function get_meta( $k ) { return $this->meta[ $k ] ?? ''; }
    function get_id() { return $this->id; }
    function get_order_number() { return (string) $this->id; }
    function get_items() { return [ new WC_Order_Item( 'Obesitaspaket' ) ]; }
    // Patientuppgifter som aldrig får hamna i adminmejlet:
    function get_billing_first_name() { return 'Anna'; }
    function get_billing_last_name() { return 'Testsson'; }
    function get_billing_email() { return 'anna.testsson@example.com'; }
    function get_billing_phone() { return '0701234567'; }
}
class WC_Product {
    public array $meta = []; public string $visibility = 'visible';
    function __construct( public int $id = 100 ) {}
    function get_id() { return $this->id; }
    function get_meta( $k ) { return $this->meta[ $k ] ?? ''; }
    function update_meta_data( $k, $v ) { $this->meta[ $k ] = $v; }
    function delete_meta_data( $k ) { unset( $this->meta[ $k ] ); }
    function set_catalog_visibility( $v ) { $this->visibility = $v; }
}
class Fake_Email { function __construct( public string $id ) {} }

require $plugin_dir . '/includes/brand.php';
require $plugin_dir . '/includes/niptonline-emails.php';
require $plugin_dir . '/includes/provitalia.php';

$pass = 0; $fail = 0;
function t( string $name, bool $cond, $extra = '' ) {
    global $pass, $fail;
    if ( $cond ) { $pass++; echo "  ok   $name\n"; } else { $fail++; echo "  FAIL $name  -> " . ( is_string( $extra ) ? $extra : json_encode( $extra, JSON_UNESCAPED_UNICODE ) ) . "\n"; }
}

$pv   = new WC_Order( [ '_mbp_brand' => 'provitalia' ], 11 );
$nipt = new WC_Order( [ '_mbp_brand' => 'niptonline' ], 12 );
$mbp  = new WC_Order( [], 13 );

echo "Varumärke\n";
t( 'Provitalia-order känns igen', mbp_portal_is_provitalia_order( $pv ) );
t( 'niptonline och omärkt order är inte Provitalia', ! mbp_portal_is_provitalia_order( $nipt ) && ! mbp_portal_is_provitalia_order( $mbp ) );
t( 'null, sträng och annat objekt är inte Provitalia (mejlfiltrens $object)', ! mbp_portal_is_provitalia_order( null ) && ! mbp_portal_is_provitalia_order( 'x' ) && ! mbp_portal_is_provitalia_order( new stdClass ) );
t( 'portalens varumärke: provitalia / niptonline / minablodprover', mbp_portal_order_brand( $pv ) === 'provitalia' && mbp_portal_order_brand( $nipt ) === 'niptonline' && mbp_portal_order_brand( $mbp ) === 'minablodprover' );
t( 'okänt varumärke i meta räknas som minablodprover', mbp_portal_order_brand( new WC_Order( [ '_mbp_brand' => 'annat' ] ) ) === 'minablodprover' );

echo "Inga patientmejl\n";
$emails = [ new Fake_Email( 'customer_processing_order' ), new Fake_Email( 'customer_completed_order' ), new Fake_Email( 'customer_note' ),
            new Fake_Email( 'customer_invoice' ), new Fake_Email( 'new_order' ), new Fake_Email( 'customer_new_account' ) ];
$back = apply_filters( 'woocommerce_email_classes', $emails );
t( 'mejllistan returneras oförändrad', $back === $emails );
foreach ( [ 'customer_processing_order', 'customer_completed_order', 'customer_note', 'customer_invoice' ] as $id ) {
    t( "$id: avstängt för Provitalia", apply_filters( 'woocommerce_email_enabled_' . $id, true, $pv ) === false );
    t( "$id: mottagare tom för Provitalia", apply_filters( 'woocommerce_email_recipient_' . $id, 'a@b.se', $pv ) === '' );
    t( "$id: oförändrat för vanlig order", apply_filters( 'woocommerce_email_enabled_' . $id, true, $mbp ) === true && apply_filters( 'woocommerce_email_recipient_' . $id, 'a@b.se', $mbp ) === 'a@b.se' );
    t( "$id: oförändrat för niptonline", apply_filters( 'woocommerce_email_enabled_' . $id, true, $nipt ) === true );
}
t( 'avstängt mejl förblir avstängt för vanlig order', apply_filters( 'woocommerce_email_enabled_customer_completed_order', false, $mbp ) === false );
t( 'adminmejlet new_order stängs inte av', apply_filters( 'woocommerce_email_enabled_new_order', true, $pv ) === true );
t( 'customer_new_account (inget order-objekt) oförändrat', apply_filters( 'woocommerce_email_enabled_customer_new_account', true, null ) === true );

echo "Portalens patientmejl spärras\n";
t( 'mbp_portal_send_patient_mail returnerar false för Provitalia utan att röra WooCommerce', mbp_portal_send_patient_mail( $pv, 'a@b.se', 'h', '<p>x</p>', '', '', '', 's' ) === false );

echo "Adminmejl utan patientuppgifter\n";
$args = [ 'order' => $pv, 'email_heading' => 'Ny beställning: #11', 'email' => new stdClass ];
$p = apply_filters( 'wc_get_template', '/wc/emails/admin-new-order.php', 'emails/admin-new-order.php', $args );
t( 'Provitalia får egen mall (HTML)', $p === MBP_PORTAL_DIR . 'templates/emails/provitalia-admin-order.php' && file_exists( $p ), $p );
$pp = apply_filters( 'wc_get_template', '/wc/emails/plain/admin-new-order.php', 'emails/plain/admin-new-order.php', $args );
t( 'Provitalia får egen mall (text)', $pp === MBP_PORTAL_DIR . 'templates/emails/plain/provitalia-admin-order.php' && file_exists( $pp ), $pp );
foreach ( [ 'admin-cancelled-order', 'admin-failed-order' ] as $n ) {
    t( "$n täcks", apply_filters( 'wc_get_template', '/wc/x', "emails/$n.php", $args ) === MBP_PORTAL_DIR . 'templates/emails/provitalia-admin-order.php' );
}
t( 'vanlig order behåller WooCommerce-mallen', apply_filters( 'wc_get_template', '/wc/x', 'emails/admin-new-order.php', [ 'order' => $mbp, 'email_heading' => 'h', 'email' => new stdClass ] ) === '/wc/x' );
t( 'andra mallar rörs inte', apply_filters( 'wc_get_template', '/wc/x', 'emails/customer-completed-order.php', $args ) === '/wc/x' );
foreach ( [ $p, $pp ] as $tpl ) {
    $email_heading = 'Ny beställning: #11'; $order = $pv; $email = new stdClass;
    ob_start(); include $tpl; $out = ob_get_clean();
    $leak = (bool) preg_match( '/Anna|Testsson|example\.com|0701234567/', $out );
    t( basename( dirname( $tpl ) ) . '/' . basename( $tpl ) . ': ordernummer, paket och portallänk', strpos( $out, '#11' ) !== false && strpos( $out, 'Obesitaspaket' ) !== false && strpos( $out, '/portal/?order=11' ) !== false, $out );
    t( basename( dirname( $tpl ) ) . '/' . basename( $tpl ) . ': inga patientuppgifter', ! $leak, $out );
}

echo "Paketnyckel\n";
$GLOBALS['key_owner'] = [ 'obesitas' => 55 ];
t( 'giltig ny nyckel', mbp_portal_provitalia_validate_package_key( 'testosteron', 100 ) === '' );
t( 'nyckel med bindestreck och siffror', mbp_portal_provitalia_validate_package_key( 'test-2_a', 100 ) === '' );
foreach ( [ '', 'a', '-abc', 'Obesitas', 'med mellanslag', 'åäö', str_repeat( 'a', 41 ) ] as $bad ) {
    t( 'ogiltig nyckel avvisas: "' . $bad . '"', mbp_portal_provitalia_validate_package_key( $bad, 100 ) !== '' );
}
t( 'exakt 40 tecken godtas', mbp_portal_provitalia_validate_package_key( str_repeat( 'a', 40 ), 100 ) === '' );
$err = mbp_portal_provitalia_validate_package_key( 'obesitas', 100 );
t( 'nyckel som en annan produkt har avvisas och nämner produkt-ID', $err !== '' && strpos( $err, '55' ) !== false, $err );
t( 'produkten får behålla sin egen nyckel', mbp_portal_provitalia_validate_package_key( 'obesitas', 55 ) === '' );

echo "Spara produktfält\n";
$_POST = [ '_mbp_partner' => 'provitalia', '_mbp_partner_package_key' => 'Testosteron', '_mbp_partner_patient_instruction' => " Fastande 8 timmar. <b>x</b> " ];
$prod = new WC_Product( 100 );
mbp_portal_provitalia_save_product_fields( $prod );
t( 'partner, nyckel (gemener) och instruktion sparas', $prod->meta === [ '_mbp_partner' => 'provitalia', '_mbp_partner_package_key' => 'testosteron', '_mbp_partner_patient_instruction' => 'Fastande 8 timmar. x' ], $prod->meta );
t( 'produkten döljs i butiken', $prod->visibility === 'hidden' );

$_POST = [ '_mbp_partner' => 'provitalia', '_mbp_partner_package_key' => 'obesitas', '_mbp_partner_patient_instruction' => 'x' ];
$prod2 = new WC_Product( 101 ); WC_Admin_Meta_Boxes::$errors = [];
mbp_portal_provitalia_save_product_fields( $prod2 );
t( 'dubblettnyckel: inget sparas, produkten förblir synlig och felet visas', $prod2->meta === [] && $prod2->visibility === 'visible' && count( WC_Admin_Meta_Boxes::$errors ) === 1, [ $prod2->meta, WC_Admin_Meta_Boxes::$errors ] );

$_POST = [ '_mbp_partner' => 'provitalia', '_mbp_partner_package_key' => '', '_mbp_partner_patient_instruction' => 'x' ];
$prod3 = new WC_Product( 102 ); WC_Admin_Meta_Boxes::$errors = [];
mbp_portal_provitalia_save_product_fields( $prod3 );
t( 'tom nyckel: inget sparas och felet visas', $prod3->meta === [] && count( WC_Admin_Meta_Boxes::$errors ) === 1 );

$_POST = [ '_mbp_partner' => '' ];
$prod->visibility = 'hidden';
mbp_portal_provitalia_save_product_fields( $prod );
t( 'vanlig produkt: partnerfälten tas bort (synligheten lämnas)', $prod->meta === [] && $prod->visibility === 'hidden', $prod->meta );

$_POST = [];
$prod4 = new WC_Product( 103 ); $prod4->meta = [ '_mbp_partner' => 'provitalia', '_mbp_partner_package_key' => 'x1' ];
mbp_portal_provitalia_save_product_fields( $prod4 );
t( 'formulär utan partnerfält (t.ex. snabbredigering) rör inget', $prod4->meta === [ '_mbp_partner' => 'provitalia', '_mbp_partner_package_key' => 'x1' ] );

echo "Köpspärr\n";
$pp1 = new WC_Product( 1 ); $pp1->meta = [ '_mbp_partner' => 'provitalia' ];
$pp2 = new WC_Product( 2 );
t( 'Provitalia-paket kan inte köpas', apply_filters( 'woocommerce_is_purchasable', true, $pp1 ) === false );
t( 'vanlig produkt påverkas inte', apply_filters( 'woocommerce_is_purchasable', true, $pp2 ) === true && apply_filters( 'woocommerce_is_purchasable', false, $pp2 ) === false );

echo "Sitemap\n";
$sm = apply_filters( 'wp_sitemaps_posts_query_args', [ 'post_type' => 'product', 'meta_query' => [ [ 'key' => 'x', 'value' => '1' ] ] ], 'product' );
t( 'produkter: partnerpaket utesluts ur sitemap (OR-villkor) och befintligt villkor bevaras', count( $sm['meta_query'] ) === 2 && $sm['meta_query'][0]['key'] === 'x' && $sm['meta_query'][1]['relation'] === 'OR'
    && $sm['meta_query'][1][0] === [ 'key' => '_mbp_partner', 'compare' => 'NOT EXISTS' ] && $sm['meta_query'][1][1] === [ 'key' => '_mbp_partner', 'value' => 'provitalia', 'compare' => '!=' ], $sm );
$other = [ 'post_type' => 'page' ];
t( 'andra posttyper rörs inte', apply_filters( 'wp_sitemaps_posts_query_args', $other, 'page' ) === $other );


echo "Ordernummer med prefix (visning)\n";
$po = new WC_Order( [ '_mbp_brand' => 'provitalia' ], 3882 );
$no = new WC_Order( [ '_mbp_brand' => 'niptonline' ], 3790 );
$mo = new WC_Order( [ '_mbp_brand' => 'minablodprover' ], 3825 );
$un = new WC_Order( [], 3000 );
t( 'Provitalia får PV', mbp_portal_order_label( $po ) === 'PV3882' );
t( 'niptonline får NO', mbp_portal_order_label( $no ) === 'NO3790' );
t( 'minablodprover får MBP', mbp_portal_order_label( $mo ) === 'MBP3825' );
t( 'omärkt order räknas som minablodprover (MBP)', mbp_portal_order_label( $un ) === 'MBP3000' );
t( 'okänt varumärke ger MBP', mbp_portal_order_prefix( 'okant' ) === 'MBP' && mbp_portal_order_prefix( 'provitalia' ) === 'PV' && mbp_portal_order_prefix( 'niptonline' ) === 'NO' );
foreach ( [ 'PV3882' => '3882', 'pv3882' => '3882', 'pv 3882' => '3882', ' MBP#3825 ' => '3825', 'NO 3790' => '3790', 'no#3790' => '3790' ] as $in => $want ) {
    t( 'sökning "' . $in . '" blir ordernummer ' . $want, mbp_portal_order_label_number( $in ) === $want );
}
foreach ( [ '3882', '', 'PV', 'PVX3882', 'PV3882abc', 'ABC123', 'PV 38 82', 'Anna Andersson', 'NOPE3790' ] as $in ) {
    t( 'sökning "' . $in . '" är inte en etikett (söks som den står)', mbp_portal_order_label_number( $in ) === null );
}
foreach ( [ '3882', ' 3882 ', 'PV3882', 'pv 3882', '#PV3882', '#3882' ] as $in ) t( 'bekräftelse "' . $in . '" godtas för PV3882', mbp_portal_order_input_matches( $po, $in ) );
foreach ( [ '', '388', 'MBP3882', 'NO3882', 'PV3883', 'PV', '38820' ] as $in ) t( 'bekräftelse "' . $in . '" godtas inte för PV3882', ! mbp_portal_order_input_matches( $po, $in ) );

echo "\nResultat: $pass ok, $fail fel\n";
exit( $fail ? 1 : 0 );

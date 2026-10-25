<?php
/* PHP-tester för includes/niptonline-attribution.php – kör utan WordPress eller databas:
 *   php tests/attribution/test_sanitize.php <sökväg till niptonline-attribution.php>
 * WordPress-funktioner som filen använder är fejkade nedan. */
define( 'ABSPATH', '/fake/' );
define( 'DAY_IN_SECONDS', 86400 ); define( 'HOUR_IN_SECONDS', 3600 );

$GLOBALS['hooks'] = [];
function add_action( $n, $cb ) { $GLOBALS['hooks'][ $n ] = $cb; }
function wp_next_scheduled( $h ) { return true; }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function wc_get_logger() { return new class { function info( $m, $c = [] ) { $GLOBALS['log'][] = $m; } }; }

/** Fejkad order med ordermeta i en array. */
class WC_Order {
    public array $meta; public bool $saved = false; public int $id;
    function __construct( array $meta = [], int $id = 1 ) { $this->meta = $meta; $this->id = $id; }
    function get_meta( $k ) { return $this->meta[ $k ] ?? ''; }
    function update_meta_data( $k, $v ) { $this->meta[ $k ] = $v; }
    function delete_meta_data( $k ) { unset( $this->meta[ $k ] ); }
    function save() { $this->saved = true; }
}
// Fejkade wc_get_orders/wc_get_order för gallringstestet
$GLOBALS['orders'] = [];
function wc_get_order( $id ) { return $GLOBALS['orders'][ $id ] ?? null; }
function wc_get_orders( $args ) {
    $ids = [];
    foreach ( $GLOBALS['orders'] as $id => $o ) {
        if ( ! empty( $args['meta_key'] ) ) {                                  // gclid-frågan
            if ( ! array_key_exists( $args['meta_key'], $o->meta ) ) continue;
        } elseif ( ! array_key_exists( '_mbp_attr_first', $o->meta ) && ! array_key_exists( '_mbp_attr_last', $o->meta ) ) continue; // attribution-frågan
        $cut = (int) ltrim( $args['date_created'], '<' );
        if ( $o->meta['_created'] < $cut ) $ids[] = $id;
    }
    return $ids;
}

require $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api/includes/niptonline-attribution.php';

$pass = 0; $fail = 0;
function t( string $name, bool $cond, $extra = '' ) {
    global $pass, $fail;
    if ( $cond ) { $pass++; echo "  ok   $name\n"; } else { $fail++; echo "  FAIL $name  -> " . ( is_string( $extra ) ? $extra : json_encode( $extra, JSON_UNESCAPED_UNICODE ) ) . "\n"; }
}
$NOW = gmmktime( 7, 0, 0, 10, 24, 2026 );
$ok  = [ 'gclid' => 'TEST', 'utm_source' => 'google', 'utm_medium' => 'cpc', 'utm_campaign' => '1', 'utm_term' => 'test', 'utm_content' => 'e',
         'landing_path' => '/nipt-stockholm/', 'referrer_domain' => 'www.google.com', 'ts' => $NOW * 1000 ];

echo "Sanitizer: giltig touch\n";
$r = mbp_portal_attr_sanitize_touch( $ok, $NOW );
t( 'alla fält bevaras', $r && $r['gclid'] === 'TEST' && $r['utm_campaign'] === '1' && $r['utm_term'] === 'test' && $r['utm_content'] === 'e' && $r['landing_path'] === '/nipt-stockholm/' && $r['referrer_domain'] === 'www.google.com', $r );
t( 'ts blir ISO 8601 UTC', $r['ts'] === '2026-10-24T07:00:00+00:00', $r['ts'] ?? '' );
t( 'å/ä/ö i sökord bevaras', ( mbp_portal_attr_sanitize_touch( [ 'utm_medium' => 'cpc', 'utm_term' => 'gravid ultraljud åäö' ], $NOW )['utm_term'] ?? '' ) === 'gravid ultraljud åäö' );
t( 'gbraid (iOS) räknas som annons', ( mbp_portal_attr_sanitize_touch( [ 'gbraid' => 'IOS_braid-1' ], $NOW )['gbraid'] ?? '' ) === 'IOS_braid-1' );
t( 'wbraid (iOS) räknas som annons', ( mbp_portal_attr_sanitize_touch( [ 'wbraid' => 'WB-1_x' ], $NOW )['wbraid'] ?? '' ) === 'WB-1_x' );
t( 'utm_medium=CPC (versaler) räknas', mbp_portal_attr_sanitize_touch( [ 'utm_medium' => 'CPC' ], $NOW ) !== null );

echo "Sanitizer: avvisas / filtreras\n";
t( 'inte en array -> null', mbp_portal_attr_sanitize_touch( 'text', $NOW ) === null && mbp_portal_attr_sanitize_touch( null, $NOW ) === null && mbp_portal_attr_sanitize_touch( 123, $NOW ) === null );
t( 'inte en annonslandning (utm_medium=organic) -> null', mbp_portal_attr_sanitize_touch( [ 'utm_medium' => 'organic', 'utm_campaign' => '5' ], $NOW ) === null );
t( 'tom array -> null', mbp_portal_attr_sanitize_touch( [], $NOW ) === null );
$r = mbp_portal_attr_sanitize_touch( $ok + [ 'email' => 'x@y.se', 'ip' => '1.2.3.4', 'personnummer' => '19900101-1234', 'query' => 'hemlig sökning', 'url' => 'https://x/?q=1' ], $NOW );
t( 'okända nycklar (vitlista) tas bort', $r && ! isset( $r['email'], $r['ip'], $r['personnummer'], $r['query'], $r['url'] ), array_keys( $r ?? [] ) );
$r = mbp_portal_attr_sanitize_touch( [ 'gclid' => 'abc', 'utm_term' => '"><script>alert(1)</script>\'', 'utm_campaign' => "a\x00b\x07c" ], $NOW );
t( 'HTML, citattecken och kontrolltecken tas bort', $r && ! preg_match( '/[<>"\'\x00-\x08]/', $r['utm_term'] . $r['utm_campaign'] ), $r );
$r = mbp_portal_attr_sanitize_touch( [ 'gclid' => 'abc', 'utm_campaign' => str_repeat( 'x', 500 ), 'utm_term' => str_repeat( 'å', 500 ) ], $NOW );
t( 'långa strängar kortas till 100 tecken (även multibyte)', strlen( $r['utm_campaign'] ) === 100 && mb_strlen( $r['utm_term'] ) === 100, [ strlen( $r['utm_campaign'] ), mb_strlen( $r['utm_term'] ) ] );
t( 'gclid med ogiltiga tecken släpps', mbp_portal_attr_sanitize_touch( [ 'gclid' => 'ab<c>d"e' ], $NOW ) === null );
t( 'gclid längre än 150 släpps (kortas inte)', mbp_portal_attr_sanitize_touch( [ 'gclid' => str_repeat( 'a', 151 ) ], $NOW ) === null );
t( 'gclid på exakt 150 godtas', isset( mbp_portal_attr_sanitize_touch( [ 'gclid' => str_repeat( 'a', 150 ) ], $NOW )['gclid'] ) );
$r = mbp_portal_attr_sanitize_touch( [ 'gclid' => 'a', 'utm_term' => [ 'x' ], 'utm_campaign' => new stdClass(), 'utm_source' => [ 'a' => [ 'b' ] ] ], $NOW );
t( 'array/objekt som värde ger inga fält (ingen krasch)', $r && ! isset( $r['utm_term'], $r['utm_campaign'], $r['utm_source'] ), $r );
$r = mbp_portal_attr_sanitize_touch( [ 'gclid' => 'a', 'landing_path' => '/nipt/?x=1&email=a@b.se#h' ], $NOW );
t( 'landningssida: query och hash klipps bort', ( $r['landing_path'] ?? '' ) === '/nipt/', $r );
t( 'landningssida utan inledande / släpps', ! isset( mbp_portal_attr_sanitize_touch( [ 'gclid' => 'a', 'landing_path' => 'nipt/x' ], $NOW )['landing_path'] ) );
t( 'landningssida med HTML/mellanslag släpps', ! isset( mbp_portal_attr_sanitize_touch( [ 'gclid' => 'a', 'landing_path' => '/<script>/' ], $NOW )['landing_path'] ) && ! isset( mbp_portal_attr_sanitize_touch( [ 'gclid' => 'a', 'landing_path' => '/a b/' ], $NOW )['landing_path'] ) );
t( 'landningssida längre än 150 släpps', ! isset( mbp_portal_attr_sanitize_touch( [ 'gclid' => 'a', 'landing_path' => '/' . str_repeat( 'a', 200 ) ], $NOW )['landing_path'] ) );
t( 'referrer: gemener och bara domän', ( mbp_portal_attr_sanitize_touch( [ 'gclid' => 'a', 'referrer_domain' => 'WWW.Google.COM' ], $NOW )['referrer_domain'] ?? '' ) === 'www.google.com' );
t( 'referrer: hel URL eller sökväg släpps', ! isset( mbp_portal_attr_sanitize_touch( [ 'gclid' => 'a', 'referrer_domain' => 'https://evil.com/x?q=1' ], $NOW )['referrer_domain'] ) && ! isset( mbp_portal_attr_sanitize_touch( [ 'gclid' => 'a', 'referrer_domain' => 'a.com/path' ], $NOW )['referrer_domain'] ) );
t( 'ts: orimligt (framtid, text, saknas) ersätts av serverns tid', ( mbp_portal_attr_sanitize_touch( [ 'gclid' => 'a', 'ts' => ( $NOW + 999999 ) * 1000 ], $NOW )['ts'] ?? '' ) === gmdate( 'c', $NOW ) && ( mbp_portal_attr_sanitize_touch( [ 'gclid' => 'a', 'ts' => 'abc' ], $NOW )['ts'] ?? '' ) === gmdate( 'c', $NOW ) && ( mbp_portal_attr_sanitize_touch( [ 'gclid' => 'a' ], $NOW )['ts'] ?? '' ) === gmdate( 'c', $NOW ) );
t( 'ts: över 100 dagar gammalt ersätts av serverns tid', ( mbp_portal_attr_sanitize_touch( [ 'gclid' => 'a', 'ts' => ( $NOW - 101 * 86400 ) * 1000 ], $NOW )['ts'] ?? '' ) === gmdate( 'c', $NOW ) );
$huge = []; for ( $i = 0; $i < 5000; $i++ ) $huge[ 'k' . $i ] = str_repeat( 'x', 100 ); $huge['gclid'] = 'a';
$r = mbp_portal_attr_sanitize_touch( $huge, $NOW );
t( 'enorm payload: okända nycklar ignoreras, resultatet < 4 kB', $r !== null && strlen( json_encode( $r ) ) < 4096 );
$worst = [ 'gclid' => str_repeat( 'a', 150 ), 'gbraid' => str_repeat( 'b', 150 ), 'wbraid' => str_repeat( 'c', 150 ), 'landing_path' => '/' . str_repeat( 'p', 149 ), 'referrer_domain' => 'a' . str_repeat( 'b', 98 ) . 'c' ];
foreach ( [ 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_adgroup', 'utm_creative' ] as $k ) $worst[ $k ] = str_repeat( 'ö', 100 );
$worst['utm_medium'] = 'cpc';
$r = mbp_portal_attr_sanitize_touch( $worst, $NOW );
t( 'värsta tillåtna fall (alla fält fulla) ryms under 4 kB-gränsen', $r !== null && strlen( json_encode( $r, JSON_UNESCAPED_UNICODE ) ) <= 4096, $r ? strlen( json_encode( $r, JSON_UNESCAPED_UNICODE ) ) : 'null' );

echo "Lagring på ordern\n";
$o = new WC_Order();
mbp_portal_attr_save_from_request( $o, [ 'attr_first' => $ok, 'attr_last' => [ 'gclid' => 'SECOND', 'utm_medium' => 'cpc', 'utm_campaign' => '2' ], 'gclid' => 'TEST' ] );
t( '_mbp_attr_first och _mbp_attr_last sparas som JSON', isset( $o->meta['_mbp_attr_first'], $o->meta['_mbp_attr_last'] ) && json_decode( $o->meta['_mbp_attr_first'], true )['utm_campaign'] === '1' && json_decode( $o->meta['_mbp_attr_last'], true )['utm_campaign'] === '2' );
$o = new WC_Order();
mbp_portal_attr_save_from_request( $o, [ 'attr_first' => null, 'attr_last' => 'skräp' ] );
t( 'null/skräp sparar inget', $o->meta === [] );
$o = new WC_Order();
mbp_portal_attr_save_from_request( $o, [] );
t( 'saknade fält sparar inget', $o->meta === [] );

echo "Portalen\n";
$stored = new WC_Order( [ '_mbp_attr_first' => json_encode( [ 'gclid' => 'SECRETCLICKID', 'utm_campaign' => '1', 'utm_term' => 'forsta', 'ts' => '2026-10-17T07:59:00+00:00' ] ),
                          '_mbp_attr_last'  => json_encode( [ 'gbraid' => 'IOSID', 'utm_campaign' => '2', 'utm_term' => 'sista', 'utm_content' => 'p', 'ts' => '2026-10-24T07:00:00+00:00' ] ) ] );
$f = mbp_portal_attr_portal_fields( $stored, true );
t( 'ägare får attribution med first och last', $f['attribution']['first']['utm_campaign'] === '1' && $f['attribution']['last']['utm_campaign'] === '2' );
t( 'orderlistan: sista klickets kampanj och sökord', $f['adCampaign'] === '2' && $f['adTerm'] === 'sista' );
t( 'klick-id-värdet lämnar aldrig servern (bara typen)', strpos( json_encode( $f ), 'SECRETCLICKID' ) === false && strpos( json_encode( $f ), 'IOSID' ) === false && $f['attribution']['first']['clickId'] === 'gclid' && $f['attribution']['last']['clickId'] === 'gbraid' );
$f = mbp_portal_attr_portal_fields( $stored, false );
t( 'icke-ägare (läkare) får null', $f['attribution'] === null && $f['adCampaign'] === null && $f['adTerm'] === null );
$only_first = new WC_Order( [ '_mbp_attr_first' => json_encode( [ 'utm_campaign' => '9', 'utm_term' => 'enda', 'utm_medium' => 'cpc' ] ) ] );
$f = mbp_portal_attr_portal_fields( $only_first, true );
t( 'bara first finns: reserv i listan', $f['adCampaign'] === '9' && $f['adTerm'] === 'enda' && $f['attribution']['last'] === null );
$f = mbp_portal_attr_portal_fields( new WC_Order(), true );
t( 'gammal order utan nya fält: attribution null', $f['attribution'] === null && $f['adCampaign'] === null );
t( 'trasig JSON ger null utan krasch', mbp_portal_attr_portal_fields( new WC_Order( [ '_mbp_attr_last' => '{trasig' ] ), true )['attribution'] === null );

echo "\"Annons\"-märkningen (fromAds)\n";
t( 'gammal order med bara _mbp_gclid: som förut = true', mbp_portal_attr_from_ads( new WC_Order( [ '_mbp_gclid' => 'abc' ] ) ) === true );
t( 'gammal order utan något: false', mbp_portal_attr_from_ads( new WC_Order() ) === false );
t( 'efter gallrat gclid finns _mbp_from_ads: true', mbp_portal_attr_from_ads( new WC_Order( [ '_mbp_from_ads' => '1' ] ) ) === true );
t( 'iOS-order utan gclid men med attribution: true', mbp_portal_attr_from_ads( new WC_Order( [ '_mbp_attr_last' => '{"gbraid":"x"}' ] ) ) === true );
t( 'tomt _mbp_gclid räknas inte', mbp_portal_attr_from_ads( new WC_Order( [ '_mbp_gclid' => '' ] ) ) === false );

echo "Radering (WooCommerce dataraderingsverktyg)\n";
$o = new WC_Order( [ '_mbp_attr_first' => 'x', '_mbp_attr_last' => 'y', '_mbp_gclid' => 'z', '_mbp_from_ads' => '1', '_mbp_package_slug' => 'basic' ] );
$GLOBALS['hooks']['woocommerce_privacy_remove_order_personal_data']( $o );
t( 'attribution, gclid och flagga raderas, övriga fält orörda', ! isset( $o->meta['_mbp_attr_first'], $o->meta['_mbp_attr_last'], $o->meta['_mbp_gclid'], $o->meta['_mbp_from_ads'] ) && $o->meta['_mbp_package_slug'] === 'basic' );
t( 'ordern sparas av kroken (WC sparar före kroken)', $o->saved === true );

echo "Gallring\n";
$NOWR = time();
$GLOBALS['orders'] = [
  1 => new WC_Order( [ '_created' => $NOWR - 800 * 86400, '_mbp_attr_first' => 'a', '_mbp_attr_last' => 'b', '_mbp_gclid' => 'g' ] ),   // äldre än 24 mån
  2 => new WC_Order( [ '_created' => $NOWR - 400 * 86400, '_mbp_attr_first' => 'a', '_mbp_attr_last' => 'b' ] ),                          // 13 mån: behålls
  3 => new WC_Order( [ '_created' => $NOWR - 100 * 86400, '_mbp_gclid' => 'g3' ] ),                                                         // gclid >90 dagar
  4 => new WC_Order( [ '_created' => $NOWR - 10 * 86400,  '_mbp_gclid' => 'g4', '_mbp_attr_last' => 'b' ] ),                              // färsk: behålls helt
];
$d = mbp_portal_attr_gallring();
t( 'attribution äldre än 24 månader raderas, yngre behålls', ! isset( $GLOBALS['orders'][1]->meta['_mbp_attr_first'] ) && isset( $GLOBALS['orders'][2]->meta['_mbp_attr_first'] ) );
t( 'gclid äldre än 90 dagar raderas men flagga sätts (märkningen kvar)', ! isset( $GLOBALS['orders'][3]->meta['_mbp_gclid'] ) && ( $GLOBALS['orders'][3]->meta['_mbp_from_ads'] ?? '' ) === '1' && mbp_portal_attr_from_ads( $GLOBALS['orders'][3] ) );
t( 'färsk order orörd (gclid och attribution kvar)', isset( $GLOBALS['orders'][4]->meta['_mbp_gclid'], $GLOBALS['orders'][4]->meta['_mbp_attr_last'] ) );
t( 'gammal order med både attribution och gclid: båda borta, märkningen kvar', ! isset( $GLOBALS['orders'][1]->meta['_mbp_gclid'] ) && mbp_portal_attr_from_ads( $GLOBALS['orders'][1] ) );
t( 'antal rapporteras utan personuppgifter', $d['attr'] === 1 && $d['gclid'] === 2 && ! empty( $GLOBALS['log'] ) && ! preg_match( '/@|\d{6,}/', implode( ' ', $GLOBALS['log'] ) ), [ $d, $GLOBALS['log'] ?? [] ] );

echo "\nResultat: $pass ok, $fail fel\n";
exit( $fail ? 1 : 0 );

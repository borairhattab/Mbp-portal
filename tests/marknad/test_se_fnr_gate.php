<?php
/* PHP-test: den svenska kassan släpper bara igenom norskt fødselsnummer med den dolda flaggan (?fnr=1 -> allow_fnr).
 *   php tests/marknad/test_se_fnr_gate.php <sökväg till wordpress-plugin/mbp-portal-api>
 * Alla nummer räknas fram här, inga riktiga. */
define( 'ABSPATH', '/fake/wp/' );
define( 'DAY_IN_SECONDS', 86400 ); define( 'MINUTE_IN_SECONDS', 60 );
$plugin_dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );
function add_action( ...$a ) {} function add_filter( ...$a ) {} function register_rest_route( ...$a ) {}
require_once $plugin_dir . '/includes/market.php';
require $plugin_dir . '/includes/rest/niptonline-shop.php';

$n = 0; $fel = 0;
function t( string $name, $got, $want ): void {
    global $n, $fel; $n++;
    if ( $got === $want ) { echo "  ok    $name\n"; return; }
    $fel++; echo "  FEL   $name\n        fick: " . var_export( $got, true ) . "\n        väntade: " . var_export( $want, true ) . "\n";
}

// Ett svenskt personnummer med riktig kontrollsiffra, framräknat här.
$ten = '8001010'; $sum = 0;
foreach ( str_split( '800101' . '123' ) as $i => $c ) { $x = (int) $c * ( $i % 2 === 0 ? 2 : 1 ); if ( $x > 9 ) $x -= 9; $sum += $x; }
$ten = '800101123' . ( ( 10 - $sum % 10 ) % 10 );
$se12 = '19' . $ten;
$no = '15049012345'; // påhittat: 15 april 1990, löpnummer 12345 (kontrollsiffrorna spelar ingen roll här)

t( 'svenskt nummer godtas utan flagga (12 siffror)', mbp_portal_niptonline_pnr_accept( $ten ), $se12 );
t( 'svenskt nummer med bindestreck', mbp_portal_niptonline_pnr_accept( substr( $se12, 0, 8 ) . '-' . substr( $se12, 8 ) ), $se12 );
t( 'norskt nummer nekas utan flagga', mbp_portal_niptonline_pnr_accept( $no ), null );
t( 'norskt nummer nekas med flagga satt till false', mbp_portal_niptonline_pnr_accept( $no, false ), null );
t( 'norskt nummer godtas med flagga', mbp_portal_niptonline_pnr_accept( $no, true ), $no );
t( 'norskt nummer med blanksteg och flagga', mbp_portal_niptonline_pnr_accept( '150490 12345', true ), $no );
t( 'svenskt nummer fungerar fortfarande med flagga', mbp_portal_niptonline_pnr_accept( $ten, true ), $se12 );
t( 'ogiltigt datum nekas även med flagga', mbp_portal_niptonline_pnr_accept( '99999912345', true ), null );
t( 'tio siffror med fel kontrollsiffra nekas med flagga', mbp_portal_niptonline_pnr_accept( '8001011234', true ) === ( '8001011234' === $ten ? $se12 : null ), true );
t( 'tomt nekas', mbp_portal_niptonline_pnr_accept( '', true ), null );
t( 'för kort nekas', mbp_portal_niptonline_pnr_accept( '12345', true ), null );

// Svenska kassans anrop får inte längre skicka vidare allow_fnr (undantaget ?fnr=1 är borttaget)
$src = file_get_contents( $plugin_dir . '/includes/rest/niptonline-shop.php' );
t( 'svenska kassan läser inte allow_fnr', preg_match( "/g\( 'allow_fnr' \)/", $src ), 0 );
t( 'svenska kassan anropar pnr_accept med false', strpos( $src, 'mbp_portal_niptonline_pnr_accept( $pnr, false )' ) !== false, true );
$js = file_get_contents( __DIR__ . '/../../wordpress-plugin/niptonline-checkout/assets/checkout.js' );
t( 'checkout.js har inget fnr-undantag', preg_match( '/ALLOW_FNR|allow_fnr|fnr=1/', $js ), 0 );

echo "\n$n kontroller, $fel fel\n";
exit( $fel ? 1 : 0 );

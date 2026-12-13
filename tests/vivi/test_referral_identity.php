<?php
/* PHP-tester: vem remissen gäller (hälsodeklarationens person har företräde), utan WordPress.
 *   php tests/vivi/test_referral_identity.php <sökväg till wordpress-plugin/mbp-portal-api> */
define( 'ABSPATH', '/fake/wp/' );
$plugin_dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );
$n = 0; $f = 0;
function t( string $name, $got, $want ): void {
    global $n, $f; $n++;
    if ( $got !== $want ) { $f++; echo "FEL $name\n  fick   " . json_encode( $got, JSON_UNESCAPED_UNICODE ) . "\n  väntade " . json_encode( $want, JSON_UNESCAPED_UNICODE ) . "\n"; }
    else echo "  ok $name\n";
}
require $plugin_dir . '/includes/rest/referral.php';

$order = [ 'name' => 'Erik Svensson', 'pnr' => '19900101-1234' ];
$hd    = [ 'name' => 'Anna Svensson', 'pnr' => '920303-4321', 'phone' => '0701112233' ];

$r = mbp_ref_identity( $order, $hd );
t( 'maken lagd order, frun i hälsodeklarationen: frun förifylls', [ $r['name'], $r['pnr'], $r['phone'], $r['source'] ], [ 'Anna Svensson', '920303-4321', '0701112233', 'halsodeklaration' ] );
t( 'det varnas', count( $r['warnings'] ), 1 );

$r = mbp_ref_identity( $order, [ 'name' => 'Erik Svensson', 'pnr' => '199001011234', 'phone' => '0709999999' ] );
t( 'samma person: ordern gäller, ingen varning, ordens telefon behålls', [ $r['name'], $r['phone'], $r['warnings'] ], [ 'Erik Svensson', '', [] ] );

$r = mbp_ref_identity( $order, [ 'name' => 'Erika Svensson', 'pnr' => '199001011234', 'phone' => '' ] );
t( 'samma personnummer men annat namn: hälsodeklarationens namn och en varning', [ $r['name'], count( $r['warnings'] ) ], [ 'Erika Svensson', 1 ] );

$r = mbp_ref_identity( [ 'name' => 'Erik S', 'pnr' => '' ], $hd );
t( 'ordern saknar personnummer: hälsodeklarationens, varning', [ $r['pnr'], $r['source'], count( $r['warnings'] ) ], [ '920303-4321', 'halsodeklaration', 1 ] );

$r = mbp_ref_identity( $order, null );
t( 'ingen hälsodeklaration: ordern, ingen varning', [ $r['name'], $r['pnr'], $r['source'], $r['warnings'] ], [ 'Erik Svensson', '19900101-1234', 'order', [] ] );

$r = mbp_ref_identity( [ 'name' => 'Erik', 'pnr' => '' ], null );
t( 'inget personnummer alls: varning', [ $r['pnr'], count( $r['warnings'] ) ], [ '', 1 ] );

$r = mbp_ref_identity( $order, [ 'name' => '', 'pnr' => '', 'phone' => '' ] );
t( 'hälsodeklaration utan personnummer: ordern används', [ $r['source'], $r['pnr'] ], [ 'order', '19900101-1234' ] );

echo "\n$n tester, $f fel\n";
exit( $f ? 1 : 0 );

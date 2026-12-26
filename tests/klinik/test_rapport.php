<?php
/* PHP-tester för klinikens månadsrapport (ersättning per land, summor, månadsgränser), utan WordPress/databas:
 *   php tests/klinik/test_rapport.php <sökväg till wordpress-plugin/mbp-portal-api>
 * Körs på servern, se tools/run-php-tests.sh. */
define( 'ABSPATH', '/fake/wp/' );
$plugin_dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );
function get_option( $k, $d = false ) { return $GLOBALS['opt'][ $k ] ?? $d; }
$n = 0; $fel = 0;
function t( string $name, $got, $want ): void {
    global $n, $fel; $n++;
    if ( $got !== $want ) { $fel++; echo "FEL $name\n  fick   " . json_encode( $got ) . "\n  väntade " . json_encode( $want ) . "\n"; }
}
require $plugin_dir . '/includes/clinic-report.php';

// Priser enligt Bilaga A, exkl. moms
t( 'priser: standard', mbp_clinic_report_rates(), [ 'NO' => 500, 'SE' => 300 ] );
$GLOBALS['opt']['mbp_clinic_report_rates'] = [ 'NO' => '550', 'SE' => -5, 'XX' => 9 ];
t( 'priser: giltigt värde används, negativt och okänt land ignoreras', mbp_clinic_report_rates(), [ 'NO' => 550.0, 'SE' => 300 ] );
unset( $GLOBALS['opt'] );

// Summor
$rows = [
    [ 'orderNumber' => 'NOR1', 'country' => 'NO' ],
    [ 'orderNumber' => 'N2',   'country' => 'SE' ],
    [ 'orderNumber' => 'NOR3', 'country' => 'NO' ],
    [ 'orderNumber' => 'N4' ],
    [ 'orderNumber' => 'N5',   'country' => 'DK' ],
];
$s = mbp_clinic_report_summarize( $rows, mbp_clinic_report_rates() );
t( 'summor: antal totalt', $s['count'], 5 );
t( 'summor: norska', [ $s['byCountry'][0]['country'], $s['byCountry'][0]['count'], $s['byCountry'][0]['amount'] ], [ 'NO', 2, 1000.0 ] );
t( 'summor: svenska (okänt land räknas som SE)', [ $s['byCountry'][1]['country'], $s['byCountry'][1]['count'], $s['byCountry'][1]['amount'] ], [ 'SE', 3, 900.0 ] );
t( 'summor: totalt', $s['total'], 1900.0 );
t( 'summor: valuta', $s['currency'], 'SEK' );
t( 'summor: belopp per rad', array_column( $s['rows'], 'amount' ), [ 500.0, 300.0, 500.0, 300.0, 300.0 ] );
t( 'summor: land normaliseras på raden', array_column( $s['rows'], 'country' ), [ 'NO', 'SE', 'NO', 'SE', 'SE' ] );
t( 'summor: tom månad', mbp_clinic_report_summarize( [], mbp_clinic_report_rates() )['total'], 0.0 );

// Månadsgränser
t( 'månad: vanlig', mbp_clinic_report_range( '2026-12' ), [ '2026-12-01 00:00:00', '2027-01-01 00:00:00' ] );
t( 'månad: mitt i året', mbp_clinic_report_range( '2026-02' ), [ '2026-02-01 00:00:00', '2026-03-01 00:00:00' ] );
t( 'månad: ogiltig 13', mbp_clinic_report_range( '2026-13' ), null );
t( 'månad: ogiltigt format', mbp_clinic_report_range( '2026-1' ), null );
t( 'månad: tom', mbp_clinic_report_range( '' ), null );

echo "$n kontroller, $fel fel\n";
exit( $fel ? 1 : 0 );

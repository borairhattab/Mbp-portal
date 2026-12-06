<?php
/* PHP-tester för patientens paketkort (statusöversättning) – utan WordPress/databas:
 *   php tests/postnord-patient/test_package.php <sökväg till wordpress-plugin/mbp-portal-api>
 * Körs på servern (datorn saknar PHP). Bara den rena funktionen mbp_pnp_build testas. */
define( 'ABSPATH', '/fake/wp/' );
const MBP_PNX_PROBLEM = [ 'STOPPED', 'RETURNED', 'EXCEPTION', 'DELIVERY_FAILED', 'DELIVERY_REFUSED', 'DELIVERY_IMPOSSIBLE' ];
$dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );
require $dir . '/includes/postnord-patient.php';

$fail = 0;
function check( $name, $cond ) { global $fail; echo ( $cond ? '  ok   ' : '  FAIL ' ) . $name . "\n"; if ( ! $cond ) $fail++; }
function row( array $o = [] ): array {
	return array_merge( [ 'tracking_id' => 'UI123456789SE', 'status' => '', 'status_header' => '', 'handed_in_at' => null,
		'last_event_at' => null, 'delivered_at' => null, 'booked_at' => '2026-12-02 08:19:06', 'events_json' => '' ], $o );
}
$ev = json_encode( [
	[ 't' => '2026-12-02T08:59:37+01:00', 'text' => 'Försändelsen har lämnats av avsändaren', 'place' => 'Stockholm', 'status' => 'EN_ROUTE' ],
	[ 't' => '2026-12-02T08:19:06', 'text' => 'PostNord har fått beställningen', 'place' => '', 'status' => 'INFORMED' ],
] );

// --- ingen utgående rad -> inget kort
check( 'utan rader inget kort', mbp_pnp_build( null, null ) === null );

// --- kit, ej levererat
$c = mbp_pnp_build( row(), null );
check( 'kit osynkat: kit-fas, steg 0', $c['phase'] === 'kit' && $c['now'] === 0 && ! $c['wait'] && ! $c['warn'] );
check( 'kit osynkat: "Beställt" med bokningstid', $c['whenPrefix'] === 'Beställt' && $c['whenAt'] === '2026-12-02T08:19:06' );
$c = mbp_pnp_build( row( [ 'status' => 'INFORMED' ] ), row( [ 'status' => 'EN_ROUTE', 'handed_in_at' => '2026-12-04 10:00:00' ] ) );
check( 'kit INFORMED visar kit även om retur har status (aldrig båda)', $c['phase'] === 'kit' && $c['now'] === 0 );
$c = mbp_pnp_build( row( [ 'status' => 'EN_ROUTE', 'handed_in_at' => '2026-12-02 08:59:37', 'last_event_at' => '2026-12-02 08:59:37', 'events_json' => $ev ] ), null );
check( 'kit EN_ROUTE: steg 1 På väg', $c['now'] === 1 && $c['head'] === 'På väg till dig' && $c['whenPrefix'] === 'Senast' && $c['whenAt'] === '2026-12-02T08:59:37' );
check( 'kit: spårningslänk med försändelsenummer', $c['trackUrl'] === 'https://tracking.postnord.com/se/?id=UI123456789SE' );
check( 'kit: händelser med tid, text och ort', count( $c['events'] ) === 2 && $c['events'][0]['text'] === 'Försändelsen har lämnats av avsändaren, Stockholm' && $c['events'][0]['at'] === '2026-12-02T08:59:37' );
$c = mbp_pnp_build( row( [ 'status' => 'AVAILABLE_FOR_DELIVERY', 'last_event_at' => '2026-12-03 14:22:00' ] ), null );
check( 'kit AVAILABLE_FOR_DELIVERY: "Snart framme" utan ombud/dörr-påstående', $c['head'] === 'Snart framme' && $c['now'] === 1 && strpos( $c['head'] . $c['body'], 'ombud' ) !== false && strpos( $c['body'], 'oftast vid din dörr, ibland hos ett ombud' ) !== false );
foreach ( MBP_PNX_PROBLEM as $p ) {
	$c = mbp_pnp_build( row( [ 'status' => $p ] ), null );
	check( "kit $p: gul ruta", $c['warn'] === true && $c['head'] === 'Vi kollar upp det här' && $c['phase'] === 'kit' );
}
$c = mbp_pnp_build( row( [ 'status' => 'NYKOD', 'status_header' => 'PostNords egen text' ] ), null );
check( 'okänd status: PostNords text ordagrant, ingen gissning', $c['head'] === 'PostNords egen text' && ! $c['warn'] && $c['body'] === '' );
$c = mbp_pnp_build( row( [ 'status' => 'NYKOD', 'status_header' => '' ] ), null );
check( 'okänd status utan text: neutral rubrik', $c['head'] === 'Status från PostNord' );

// --- kit levererat -> retur
$kit_ok = row( [ 'status' => 'DELIVERED', 'delivered_at' => '2026-12-03 14:30:00' ] );
check( 'kit levererat utan retur: inget kort', mbp_pnp_build( $kit_ok, null ) === null );
$c = mbp_pnp_build( $kit_ok, row( [ 'tracking_id' => '00573132902159350425' ] ) );
check( 'retur ej inlämnad: väntläge utan status/steg/länk', $c['phase'] === 'return' && $c['wait'] === true && $c['steps'] === [] && $c['trackUrl'] === null );
$c = mbp_pnp_build( $kit_ok, row( [ 'status' => 'INFORMED' ] ) );
check( 'retur INFORMED: väntläge', $c['wait'] === true );
$c = mbp_pnp_build( $kit_ok, row( [ 'status' => 'EN_ROUTE', 'handed_in_at' => '2026-12-04 17:05:00', 'last_event_at' => '2026-12-05 07:40:00', 'tracking_id' => '00573132902159350425' ] ) );
check( 'retur EN_ROUTE: steg 1', $c['phase'] === 'return' && $c['wait'] === false && $c['now'] === 1 && $c['head'] === 'Provet är på väg till labbet' && $c['steps'] === [ 'Inlämnat', 'På väg', 'Framme' ] );
check( 'retur: egen spårningslänk', $c['trackUrl'] === 'https://tracking.postnord.com/se/?id=00573132902159350425' );
$c = mbp_pnp_build( $kit_ok, row( [ 'status' => 'DELIVERED', 'handed_in_at' => '2026-12-04 17:05:00', 'delivered_at' => '2026-12-08 09:12:00' ] ) );
check( 'retur DELIVERED: framme, grön, steg 2', $c['now'] === 2 && $c['ok'] === true && $c['head'] === 'Framme hos Life Genomics' && $c['whenPrefix'] === 'Levererat' && $c['whenAt'] === '2026-12-08T09:12:00' );
$c = mbp_pnp_build( $kit_ok, row( [ 'status' => 'STOPPED', 'handed_in_at' => '2026-12-04 17:05:00' ] ) );
check( 'retur STOPPED: gul ruta', $c['warn'] === true && $c['phase'] === 'return' );
$c = mbp_pnp_build( $kit_ok, row( [ 'status' => 'RETURNED', 'handed_in_at' => '2026-12-04 17:05:00' ] ) );
check( 'retur RETURNED (tillbaka till avsändaren): gul ruta', $c['warn'] === true );
$c = mbp_pnp_build( row( [ 'status' => 'RETURNED' ] ), row() );
check( 'kit RETURNED räknas inte som levererat: kit-kortet med gul ruta, aldrig retur', $c['phase'] === 'kit' && $c['warn'] === true );

// --- inga personuppgifter i svaret
$all = json_encode( mbp_pnp_build( $kit_ok, row( [ 'status' => 'EN_ROUTE', 'handed_in_at' => '2026-12-04 17:05:00', 'party_name' => 'Anna Svensson', 'party_enc' => 'x' ] ) ) );
check( 'svaret innehåller inga namn/adressfält', strpos( $all, 'Anna' ) === false && strpos( $all, 'party' ) === false );

echo $fail ? "\n$fail FEL\n" : "\nAlla tester gick bra\n";
exit( $fail ? 1 : 0 );

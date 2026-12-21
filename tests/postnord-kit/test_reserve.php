<?php
/* PHP-test: reservetiketter (returetiketter med Galenius Health AB som avsändare, bokade i förväg till en kartong med kit).
 * Hjälpfunktionerna: markering i anteckningen, giltighet 2 månader, avsändaren, och att reserver aldrig varnar "retur ej inlämnad".
 *   php tests/postnord-kit/test_reserve.php <sökväg till wordpress-plugin/mbp-portal-api>   (körs på servern) */
define( 'ABSPATH', '/fake/' );
define( 'DAY_IN_SECONDS', 86400 );
$plugin_dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );
$GLOBALS['now'] = strtotime( '2026-12-21 22:00:00' );
function add_action( ...$a ) {}
function add_filter( ...$a ) {}
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function current_time( $t ) { return $t === 'timestamp' ? $GLOBALS['now'] : date( 'Y-m-d H:i:s', $GLOBALS['now'] ); }
class WP_Error {}
class WC_Order_Refund {}
$GLOBALS['opts'] = [];
require $plugin_dir . '/includes/postnord.php';
require $plugin_dir . '/includes/postnord-shipments.php';
$pass = 0; $fail = 0;
function t( $n, $c ) { global $pass, $fail; if ( $c ) { $pass++; echo "  ok   $n\n"; } else { $fail++; echo "  FAIL $n\n"; } }

echo "Markering och anteckning\n";
t( 'markeringen känns igen först i anteckningen, inte mitt i', mbp_pnx_is_reserve( '[reserv] Kartong 1' ) && ! mbp_pnx_is_reserve( 'Kartong 1 [reserv]' ) && ! mbp_pnx_is_reserve( '' ) );
t( 'ny anteckning får markering + användarens text', mbp_pnx_reserve_note( 'Kartong 1' ) === '[reserv] Kartong 1' && mbp_pnx_reserve_note( '' ) === '[reserv]' );
t( 'markeringen dubbleras inte om texten redan har den', mbp_pnx_reserve_note( '[reserv] Kartong 2' ) === '[reserv] Kartong 2' );
t( 'texten utan markering ges tillbaka för visning', mbp_pnx_reserve_text( '[reserv] Kartong 1' ) === 'Kartong 1' && mbp_pnx_reserve_text( '[reserv]' ) === '' );
t( 'högst 255 tecken', mb_strlen( mbp_pnx_reserve_note( str_repeat( 'å', 400 ) ) ) === 255 );
t( 'HTML i texten tas bort', strpos( mbp_pnx_reserve_note( '<b>x</b>' ), '<' ) === false );

echo "\nGiltighet (2 månader hos PostNord)\n";
t( 'sista dag = två månader efter bokningen', mbp_pnx_reserve_expiry( '2026-12-21 20:58:19' ) === '2027-02-21' );
t( 'ogiltigt datum ger null', mbp_pnx_reserve_expiry( 'inte ett datum' ) === null );

echo "\nAvsändare\n";
$p = mbp_pnx_reserve_party( mbp_pn_settings() );
t( 'Galenius Health AB, Gamla vägen 1, 42677 Västra Frölunda', $p['name'] === 'Galenius Health AB' && $p['address1'] === 'Gamla vägen 1' && $p['postcode'] === '42677' && $p['city'] === 'Västra Frölunda' );
t( 'saknas inställningen blir det tomt (bokningen stoppas då av valideringen)', mbp_pnx_reserve_party( [] ) === [ 'name' => '', 'address1' => '', 'postcode' => '', 'city' => '' ] );

echo "\nVarningar i paketlistan\n";
$row = function ( string $note, string $handed = '' ) {
    return [ 'id' => 1, 'order_id' => 0, 'source' => 'manual', 'party_name' => 'Galenius Health AB', 'purged_at' => null, 'is_final' => 0, 'booked_at' => '2026-12-01 10:00:00',
             'handed_in_at' => $handed ?: null, 'dir' => 'in', 'group_id' => 'G1', 'status' => 'INFORMED', 'last_event_at' => null, 'tracking_id' => 'X', 'kind' => 'label',
             'note' => $note, 'booked_by' => 'a', 'status_header' => '', 'last_event_place' => '', 'last_event_text' => '', 'eta' => null, 'delivered_at' => null, 'synced_at' => null,
             'sync_error' => '', 'label_b64' => 'x', 'qr_b64' => null, 'qr_sent' => '', 'env' => 'prod' ];
};
$ctx = [ 's' => [ 'warnOutDays' => 2, 'warnInDays' => 7 ], 'out_by_group' => [] ];
$norm = mbp_pnx_public_row( $row( 'vanlig anteckning' ), $ctx );
t( 'vanlig retur som legat 20 dagar utan inlämning varnar', in_array( 'late_in', $norm['flags'], true ) && $norm['reserve'] === false && $norm['expiresAt'] === null );
$res = mbp_pnx_public_row( $row( '[reserv] Kartong 1' ), $ctx );
t( 'reservetikett varnar INTE för sen retur', ! in_array( 'late_in', $res['flags'], true ) );
t( 'reserv: markerad, giltig till visas, anteckningen utan markering', $res['reserve'] === true && $res['expiresAt'] === '2027-02-01' && $res['note'] === 'Kartong 1' );
$used = mbp_pnx_public_row( $row( '[reserv] Kartong 1', '2026-12-10 09:00:00' ), $ctx );
t( 'inlämnad reserv: ingen giltighetstid att visa längre', $used['reserve'] === true && $used['expiresAt'] === null );
echo "\n$pass ok, $fail fel\n"; exit( $fail ? 1 : 0 );

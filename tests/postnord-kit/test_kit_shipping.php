<?php
/* PHP-test: "Nytt kit" och redan bokad fraktsedel (PostNord). Etiketterna får aldrig försvinna, och fraktsedeln
 * kan behållas när den bokats för det nya kitet.
 *   php tests/postnord-kit/test_kit_shipping.php <sökväg till wordpress-plugin/mbp-portal-api>   (körs på servern) */
define( 'ABSPATH', '/fake/' );
$plugin_dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );
function add_action( ...$a ) {}
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
class WC_Order {
    public array $m = [];
    function get_meta( $k ) { return $this->m[ $k ] ?? ''; }
    function update_meta_data( $k, $v ) { $this->m[ $k ] = $v; }
    function delete_meta_data( $k ) { unset( $this->m[ $k ] ); }
}
require $plugin_dir . '/includes/postnord.php';
$pass = 0; $fail = 0;
function t( $n, $c ) { global $pass, $fail; if ( $c ) { $pass++; echo "  ok   $n\n"; } else { $fail++; echo "  FAIL $n\n"; } }
function booked(): WC_Order {
    $o = new WC_Order();
    $o->m = [
        '_mbp_pn_out_id' => 'UI000000001SE', '_mbp_pn_ret_id' => '00573132900000000001',
        '_mbp_pn_out_url' => 'https://tracking.postnord.com/se/?id=UI000000001SE', '_mbp_pn_ret_url' => 'https://tracking.postnord.com/se/?id=00573132900000000001',
        '_mbp_pn_label_out' => 'T1VUUERG', '_mbp_pn_label_ret' => 'UkVUUERG', '_mbp_pn_booking_id' => 'ILPN001ABC',
        '_mbp_pn_booked_at' => '2026-12-14 14:36:15', '_mbp_pn_booked_by' => 'Test Testsson', '_mbp_pn_env' => 'prod',
        '_mbp_pn_warning' => 'w', '_mbp_pn_partial' => 'p', '_mbp_postnord_at' => '2026-12-14 14:36:15', '_mbp_postnord_by' => 'Test Testsson',
    ];
    return $o;
}

echo "Arkivering sparar allt\n";
$o = booked(); mbp_pn_archive_booking( $o );
$h = json_decode( $o->m['_mbp_pn_history'], true );
t( 'en historikpost med nummer, tid och vem', count( $h ) === 1 && $h[0]['outId'] === 'UI000000001SE' && $h[0]['retId'] === '00573132900000000001' && $h[0]['bookedAt'] === '2026-12-14 14:36:15' && $h[0]['bookedBy'] === 'Test Testsson' );
t( 'etikett-PDF:erna, länkarna, bokningsnumret och miljön sparas i historiken', $h[0]['labelOut'] === 'T1VUUERG' && $h[0]['labelRet'] === 'UkVUUERG' && $h[0]['bookingId'] === 'ILPN001ABC' && $h[0]['env'] === 'prod' && strpos( $h[0]['outUrl'], 'UI000000001SE' ) !== false );
t( 'ordern är avbokad (inga aktiva fält kvar)', mbp_pn_booking_info( $o ) === null && ! isset( $o->m['_mbp_pn_label_out'] ) && ! isset( $o->m['_mbp_pn_booking_id'] ) && ! isset( $o->m['_mbp_pn_warning'] ) );
$g = mbp_pn_history_labels( $o, 'UI000000001SE' );
t( 'etiketterna går att hämta ur historiken via utgående nummer', $g && $g['out'] === 'T1VUUERG' && $g['ret'] === 'UkVUUERG' );
t( 'och via returnumret', ( mbp_pn_history_labels( $o, '00573132900000000001' )['ret'] ?? '' ) === 'UkVUUERG' );
t( 'okänt nummer ger null', mbp_pn_history_labels( $o, 'UI999' ) === null && mbp_pn_history_labels( $o, '' ) === null );
$o->m['_mbp_pn_out_id'] = 'UI000000002SE'; $o->m['_mbp_pn_booked_at'] = '2026-12-15 09:00:00'; $o->m['_mbp_pn_label_out'] = 'TllQ';
mbp_pn_archive_booking( $o );
$h = json_decode( $o->m['_mbp_pn_history'], true );
t( 'nästa arkivering lägger nyast först och behåller den äldre', count( $h ) === 2 && $h[0]['outId'] === 'UI000000002SE' && $h[1]['outId'] === 'UI000000001SE' && $h[1]['labelOut'] === 'T1VUUERG' );
$old = new WC_Order(); $old->m['_mbp_pn_history'] = json_encode( [ [ 'outId' => 'UI1', 'retId' => 'R1', 'bookedAt' => 'x', 'bookedBy' => 'y' ] ] );
t( 'gammal historikpost utan etiketter ger null (ingen krasch)', mbp_pn_history_labels( $old, 'UI1' ) === null );

echo "\nVal vid nytt kit\n";
$o = booked(); $r = mbp_pn_kit_change_shipping( $o, 'archive' );
t( 'archive: arkiverad, ordern avbokad', $r === 'archived' && mbp_pn_booking_info( $o ) === null && isset( $o->m['_mbp_pn_history'] ) );
$o = booked(); $before = $o->m; $r = mbp_pn_kit_change_shipping( $o, 'keep' );
t( 'keep: bokningen, etiketterna och numren ligger kvar orörda', $r === 'kept' && $o->m === $before && ! isset( $o->m['_mbp_pn_history'] ) );
$o = new WC_Order(); $r = mbp_pn_kit_change_shipping( $o, 'archive' );
t( 'ingen bokning: none och inget skrivs', $r === 'none' && $o->m === [] );
$o = new WC_Order(); $r = mbp_pn_kit_change_shipping( $o, 'keep' );
t( 'ingen bokning + keep: none', $r === 'none' && $o->m === [] );
$o = booked(); $r = mbp_pn_kit_change_shipping( $o, 'vadsomhelst' );
t( 'okänt läge faller tillbaka på det säkra: arkivera (inget raderas)', $r === 'archived' && ( mbp_pn_history_labels( $o, 'UI000000001SE' )['out'] ?? '' ) === 'T1VUUERG' );
$b = mbp_pn_booking_info( booked() );
t( 'booking_info ger nummer, tid och vem', $b['outId'] === 'UI000000001SE' && $b['bookedAt'] === '2026-12-14 14:36:15' && $b['bookedBy'] === 'Test Testsson' );
echo "\n$pass ok, $fail fel\n"; exit( $fail ? 1 : 0 );

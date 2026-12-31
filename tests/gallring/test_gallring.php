<?php
/* PHP-tester för includes/gallring.php – kör utan WordPress eller databas:
 *   php tests/gallring/test_gallring.php [sökväg till gallring.php]
 * WordPress-funktionerna som filen använder är fejkade nedan. */
define( 'ABSPATH', '/fake/' );
define( 'HOUR_IN_SECONDS', 3600 );

$GLOBALS['opts'] = []; $GLOBALS['log'] = []; $GLOBALS['orders'] = [];
function add_action( $n, $cb ) {}
function wp_next_scheduled( $h ) { return true; }
function get_option( $k, $d = false ) { return $GLOBALS['opts'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opts'][ $k ] = $v; return true; }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function current_time( $t ) { return '2026-12-29 12:00:00'; }
function wc_get_logger() { return new class { function info( $m, $c = [] ) { $GLOBALS['log'][] = $m; } }; }
function mbp_portal_write_extended_log( $action, $id, $actor ) { $GLOBALS['audit'][] = [ $action, $id, $actor['name'] ]; }
function mbp_portal_hd_remove_data( $o ) {
    foreach ( [ '_mbp_hd_enc', '_mbp_hd_token_hash', '_mbp_hd_reopened_at' ] as $k ) $o->delete_meta_data( $k );
    $o->update_meta_data( '_mbp_hd_status', 'deleted' );
    return current_time( 'mysql' );
}

class FakeDate { function __construct( public int $ts ) {} function getTimestamp() { return $this->ts; } }
class WC_Order {
    public array $meta; public int $saves = 0; public array $notes = []; public int $created;
    function __construct( public int $id, array $meta, int $created ) { $this->meta = $meta; $this->created = $created; }
    function get_meta( $k ) { return $this->meta[ $k ] ?? ''; }
    function update_meta_data( $k, $v ) { $this->meta[ $k ] = $v; }
    function delete_meta_data( $k ) { unset( $this->meta[ $k ] ); }
    function add_order_note( $n, $c = false ) { $this->notes[] = $n; }
    function get_date_created() { return new FakeDate( $this->created ); }
    function save() { $this->saves++; }
}
class WC_Privacy_Erasers { static function remove_order_personal_data( $o ) { $o->meta['_anonymized'] = 'yes'; $GLOBALS['anon'][] = $o->id; } }
function wc_get_order( $id ) { return $GLOBALS['orders'][ $id ] ?? null; }
function wc_get_orders( $args ) {
    $all = array_keys( $GLOBALS['orders'] );
    return array_slice( $all, (int) $args['offset'], (int) $args['limit'] );
}
class FakeWpdb {
    public string $prefix = 'wp_'; public array $deleted = []; public array $rows = [];
    function suppress_errors( $b ) {}
    function delete( $table, $where, $fmt ) { $this->deleted[] = [ $table, $where['order_id'] ]; return $this->rows[ $table ][ $where['order_id'] ] ?? 0; }
    function prepare( $q, ...$a ) { return [ $q, $a ]; }
    function get_var( $p ) { preg_match( '/FROM (\S+)/', $p[0], $m ); return $this->rows[ $m[1] ][ $p[1][0] ] ?? 0; }
}
$wpdb = new FakeWpdb();

require $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api/includes/gallring.php';

$pass = 0; $fail = 0;
function ok( $name, $cond ) { global $pass, $fail; if ( $cond ) { $pass++; } else { $fail++; echo "FAIL: $name\n"; } }

$now  = strtotime( '2026-12-29 12:00:00' );
$day  = 86400;
$ago  = fn( int $d ) => gmdate( 'Y-m-d H:i:s', $now - $d * $day );
$recs = fn( array $rows ) => json_encode( $rows );
$rec  = fn( int $d, bool $signed = true ) => [ 'id' => 'r', 'at' => $ago( $d ), 'by' => 'x', 'parts' => [ 'Hälsodeklaration' ], 'signed' => $signed ];

/* ---- ren logik ---- */
$j31 = mbp_gallring_journal_state( $recs( [ $rec( 31 ) ] ), $ago( 31 ) );
$j29 = mbp_gallring_journal_state( $recs( [ $rec( 29 ) ] ), $ago( 29 ) );
ok( 'hd efter 31 dagar', mbp_gallring_hd_due( $j31, $now ) );
ok( 'hd inte efter 29 dagar', ! mbp_gallring_hd_due( $j29, $now ) );
ok( 'osignerad post: inget raderas', ! mbp_gallring_hd_due( mbp_gallring_journal_state( $recs( [ $rec( 90, false ) ] ), $ago( 90 ) ), $now ) );
ok( 'en osignerad av två: inget raderas', ! mbp_gallring_hd_due( mbp_gallring_journal_state( $recs( [ $rec( 90 ), $rec( 90, false ) ] ), $ago( 90 ) ), $now ) );
ok( 'ingen hd skickad: inget raderas', ! mbp_gallring_hd_due( mbp_gallring_journal_state( $recs( [ $rec( 90 ) ] ), '' ), $now ) );
ok( 'tom/ogiltig journal: inget raderas', ! mbp_gallring_journal_state( '', $ago( 5 ) )['ok'] && ! mbp_gallring_journal_state( 'x', $ago( 5 ) )['ok'] );
ok( 'senaste posten styr', ! mbp_gallring_hd_due( mbp_gallring_journal_state( $recs( [ $rec( 90 ), $rec( 10 ) ] ), $ago( 90 ) ), $now ) );
ok( 'pnr väntar på avslut', ! mbp_gallring_pnr_due( $j31, '', $now ) );
ok( 'pnr efter avslut + 30 dagar', mbp_gallring_pnr_due( $j31, $ago( 3 ), $now ) );
ok( 'pnr inte innan 30 dagar trots avslut', ! mbp_gallring_pnr_due( $j29, $ago( 3 ), $now ) );
$j400 = mbp_gallring_journal_state( $recs( [ $rec( 400 ) ] ), $ago( 400 ) );
ok( 'pnr efter 12 månader utan avslut', mbp_gallring_pnr_due( $j400, '', $now ) );
ok( 'meddelanden: 11 månader efter avslut = nej', ! mbp_gallring_msgs_due( $ago( 330 ), $now ) );
ok( 'meddelanden: 13 månader efter avslut = ja', mbp_gallring_msgs_due( $ago( 400 ), $now ) );
ok( 'meddelanden: ej avslutat = nej', ! mbp_gallring_msgs_due( '', $now ) );
ok( 'order 2026 behålls 2033-12-31', ! mbp_gallring_order_due( strtotime( '2026-06-01' ), strtotime( '2033-12-31' ) ) );
ok( 'order 2026 gallras 2034-01-01', mbp_gallring_order_due( strtotime( '2026-06-01' ), strtotime( '2034-01-01' ) ) );
ok( 'order 2026 behålls 2026', ! mbp_gallring_order_due( strtotime( '2026-06-01' ), $now ) );

/* ---- körning ---- */
function fresh_orders( $ago, $recs, $rec, $now ) {
    $GLOBALS['orders'] = [
        // 1: journalförd+signerad för 40 dagar sedan, avslutad för 13 månader sedan: allt ska bort
        1 => new WC_Order( 1, [ '_mbp_brand' => 'niptonline', '_mbp_hd_enc' => 'x', '_mbp_pnr_enc' => 'y', '_mbp_pnr_masked' => '19900101-••••',
            '_mbp_vivi_records' => $recs( [ $rec( 40 ) ] ), '_mbp_vivi_hd_sent_at' => $ago( 40 ), '_mbp_nipt_closed_at' => $ago( 400 ) ], $now - 500 * 86400 ),
        // 2: journalförd för 40 dagar sedan men ärendet öppet: hälsodeklarationen bort, personnumret kvar
        2 => new WC_Order( 2, [ '_mbp_brand' => 'niptonline', '_mbp_hd_enc' => 'x', '_mbp_pnr_enc' => 'y',
            '_mbp_vivi_records' => $recs( [ $rec( 40 ) ] ), '_mbp_vivi_hd_sent_at' => $ago( 40 ) ], $now - 60 * 86400 ),
        // 3: journalförd men osignerad: inget
        3 => new WC_Order( 3, [ '_mbp_brand' => 'niptonline', '_mbp_hd_enc' => 'x', '_mbp_pnr_enc' => 'y',
            '_mbp_vivi_records' => $recs( [ $rec( 90, false ) ] ), '_mbp_vivi_hd_sent_at' => $ago( 90 ), '_mbp_nipt_closed_at' => $ago( 5 ) ], $now - 100 * 86400 ),
        // 4: ej journalförd: inget
        4 => new WC_Order( 4, [ '_mbp_brand' => 'niptonline', '_mbp_hd_enc' => 'x', '_mbp_pnr_enc' => 'y' ], $now - 300 * 86400 ),
        // 5: journalförd men patienten har hälsodeklarationen öppen för rättelse: hälsodeklarationen kvar
        5 => new WC_Order( 5, [ '_mbp_brand' => 'niptonline', '_mbp_hd_enc' => 'x', '_mbp_hd_reopened_at' => $ago( 2 ),
            '_mbp_vivi_records' => $recs( [ $rec( 40 ) ] ), '_mbp_vivi_hd_sent_at' => $ago( 40 ) ], $now - 60 * 86400 ),
    ];
    $GLOBALS['audit'] = []; $GLOBALS['anon'] = []; $GLOBALS['log'] = [];
}

// off
fresh_orders( $ago, $recs, $rec, $now ); $GLOBALS['opts']['mbp_gallring_mode'] = 'off';
$r = mbp_gallring_run();
ok( 'off: ingenting kollas', $r['mode'] === 'off' && $r['checked'] === 0 );

// standardläge = dry; ändrar inget men räknar
fresh_orders( $ago, $recs, $rec, $now ); unset( $GLOBALS['opts']['mbp_gallring_mode'] );
$wpdb->rows = [ 'wp_mbp_portal_messages' => [ 1 => 7 ], 'wp_mbp_portal_telephony_log' => [ 1 => 3 ] ]; $wpdb->deleted = [];
$r = mbp_gallring_run();
ok( 'standardläge är dry', $r['mode'] === 'dry' );
ok( 'dry: räknar hd (order 1, 2)', $r['hd'] === 2 );
ok( 'dry: räknar pnr (bara order 1)', $r['pnr'] === 1 );
ok( 'dry: räknar meddelanderader', $r['msgOrders'] === 1 && $r['msgRows'] === 10 );
ok( 'dry: ändrar ingen order', $GLOBALS['orders'][1]->get_meta( '_mbp_hd_enc' ) === 'x' && $GLOBALS['orders'][1]->get_meta( '_mbp_pnr_enc' ) === 'y' && $GLOBALS['orders'][1]->saves === 0 );
ok( 'dry: raderar inga meddelanden', $wpdb->deleted === [] );
ok( 'dry: skriver ingen granskningslogg', $GLOBALS['audit'] === [] );
ok( 'dry: resultatet sparas', isset( $GLOBALS['opts']['mbp_gallring_last'] ) );

// on
fresh_orders( $ago, $recs, $rec, $now ); $GLOBALS['opts']['mbp_gallring_mode'] = 'on'; $wpdb->deleted = [];
$r = mbp_gallring_run();
$o1 = $GLOBALS['orders'][1]; $o2 = $GLOBALS['orders'][2]; $o3 = $GLOBALS['orders'][3]; $o4 = $GLOBALS['orders'][4]; $o5 = $GLOBALS['orders'][5];
ok( 'on: order 1 hd bort', $o1->get_meta( '_mbp_hd_enc' ) === '' && $o1->get_meta( '_mbp_hd_status' ) === 'deleted' );
ok( 'on: order 1 pnr bort inkl. maskat', $o1->get_meta( '_mbp_pnr_enc' ) === '' && $o1->get_meta( '_mbp_pnr_masked' ) === '' );
ok( 'on: order 1 behåller journalposterna', $o1->get_meta( '_mbp_vivi_records' ) !== '' );
ok( 'on: order 2 hd bort men pnr kvar', $o2->get_meta( '_mbp_hd_enc' ) === '' && $o2->get_meta( '_mbp_pnr_enc' ) === 'y' );
ok( 'on: order 3 (osignerad) orörd', $o3->get_meta( '_mbp_hd_enc' ) === 'x' && $o3->get_meta( '_mbp_pnr_enc' ) === 'y' );
ok( 'on: order 4 (ej journalförd) orörd', $o4->get_meta( '_mbp_hd_enc' ) === 'x' && $o4->get_meta( '_mbp_pnr_enc' ) === 'y' && $o4->saves === 0 );
ok( 'on: order 5 (öppen för rättelse) behåller hd', $o5->get_meta( '_mbp_hd_enc' ) === 'x' );
ok( 'on: meddelanden raderas för order 1', in_array( [ 'wp_mbp_portal_messages', 1 ], $wpdb->deleted, true ) && in_array( [ 'wp_mbp_portal_telephony_log', 1 ], $wpdb->deleted, true ) );
ok( 'on: inga meddelanden raderas för andra', count( $wpdb->deleted ) === 2 );
ok( 'on: markör mot omkörning', $o1->get_meta( '_mbp_gallring_msgs_at' ) !== '' );
ok( 'on: granskningslogg skriven', count( array_filter( $GLOBALS['audit'], fn( $a ) => $a[2] === 'System (gallring)' ) ) === count( $GLOBALS['audit'] ) && count( $GLOBALS['audit'] ) === 4 );
ok( 'on: orderanteckning', count( $o1->notes ) >= 2 );
ok( 'on: ingen order anonymiserad (för nya)', $GLOBALS['anon'] === [] );

// körs en gång till: inget nytt att radera för order 1
$wpdb->deleted = [];
$r2 = mbp_gallring_run();
ok( 'omkörning: idempotent', $r2['pnr'] === 0 && $r2['msgOrders'] === 0 && $wpdb->deleted === [] );

// B3: en order från 2024 anonymiseras 2033? Här: simulera gammal order via tid
$GLOBALS['orders'] = [ 9 => new WC_Order( 9, [ '_mbp_brand' => 'niptonline', '_mbp_pnr_enc' => 'y' ], strtotime( '2018-03-01' ) ) ];
$r3 = mbp_gallring_run();
ok( 'B3: gammal order anonymiseras', $r3['orders'] === 1 && $GLOBALS['anon'] === [ 9 ] && $GLOBALS['orders'][9]->get_meta( '_mbp_pnr_enc' ) === '' );
$r4 = mbp_gallring_run();
ok( 'B3: anonymiseras bara en gång', $r4['orders'] === 0 );

echo "\n$pass ok, $fail fel\n";
exit( $fail ? 1 : 0 );

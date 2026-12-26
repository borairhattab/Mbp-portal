<?php
/* PHP-tester för avtalets händelselogg (clinic-agreement-log.php): kedja, manipulationsupptäckt, sammanfattning, återskapning, speglingen
 * till revisionsloggen och att varje steg i avtalsflödet faktiskt loggar. Utan WordPress/databas (en enkel låtsas-$wpdb):
 *   php tests/klinik/test_avtal_logg.php <sökväg till wordpress-plugin/mbp-portal-api>
 * Körs på servern (datorn saknar PHP), se tools/run-php-tests.sh. */
define( 'ABSPATH', '/fake/wp/' ); define( 'MINUTE_IN_SECONDS', 60 ); define( 'ARRAY_A', 'ARRAY_A' );
$plugin_dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );
function add_action( ...$a ) {} function add_filter( ...$a ) {}
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function wp_salt( $x = '' ) { return 'testsalt'; }
function get_option( $k, $d = false ) { return $GLOBALS['opt'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opt'][ $k ] = $v; return true; }
function is_email( $e ) { return (bool) filter_var( $e, FILTER_VALIDATE_EMAIL ); }
function current_time( $t ) { return $GLOBALS['now'] ?? '2026-12-26 10:00:00'; }
function mbp_portal_get_client_ip() { return '203.0.113.7'; }
$AUDIT = [];
function mbp_clinic_audit( ?array $user, string $action, ?int $order_id = null, string $detail = '', ?int $clinic_id = null, string $actor = '' ): void {
    $GLOBALS['AUDIT'][] = [ 'action' => $action, 'detail' => $detail, 'clinic_id' => $user ? $user['clinic_id'] : $clinic_id, 'actor' => $user ? $user['username'] : $actor ];
}
class FakeDb {
    public $prefix = 'wp_'; public $rows = []; public $insert_id = 0; public $agreements = []; public $audit = [];
    public function prepare( $q, ...$a ) { return [ $q, $a ]; }
    public function get_var( $q ) {
        [ $sql, $args ] = is_array( $q ) ? $q : [ $q, [] ];
        if ( strpos( $sql, 'GET_LOCK' ) !== false ) return 1;
        if ( strpos( $sql, 'RELEASE_LOCK' ) !== false ) return 1;
        if ( strpos( $sql, 'SELECT COUNT(*)' ) !== false ) { $c = 0; foreach ( $this->rows as $r ) if ( $r['agreement_id'] == $args[0] ) $c++; return $c; }
        if ( strpos( $sql, 'SELECT chain_hash' ) !== false ) { $last = null; foreach ( $this->rows as $r ) if ( $r['agreement_id'] == $args[0] ) $last = $r; return $last ? $last['chain_hash'] : null; }
        return null;
    }
    public function insert( $t, $row ) { $this->insert_id = count( $this->rows ) + 1; $row['id'] = $this->insert_id; $this->rows[] = $row; return 1; }
    public function get_results( $q, $o = null ) {
        [ $sql, $args ] = is_array( $q ) ? $q : [ $q, [] ];
        if ( strpos( $sql, 'mbp_clinic_agreements' ) !== false ) return $this->agreements;
        if ( strpos( $sql, 'mbp_clinic_audit' ) !== false ) return array_values( array_filter( $this->audit, fn( $r ) => $r['detail'] === $args[1] && $r['clinic_id'] == $args[0] ) );
        if ( strpos( $sql, 'agreement_events' ) !== false ) return array_values( array_filter( $this->rows, fn( $r ) => $r['agreement_id'] == $args[0] ) );
        return [];
    }
}
$wpdb = new FakeDb();
$n = 0; $fel = 0;
function t( string $name, $got, $want ): void {
    global $n, $fel; $n++;
    if ( $got !== $want ) { $fel++; echo "FEL $name\n  fick   " . json_encode( $got ) . "\n  väntade " . json_encode( $want ) . "\n"; }
}
require $plugin_dir . '/includes/clinic-agreements.php';

$A = [ 'id' => 7, 'clinic_id' => 1, 'signer_user_id' => 5, 'signer_name' => 'Anna S' ];
$clinicUser = [ 'id' => 5, 'clinic_id' => 1, 'name' => 'Anna S', 'username' => 'anna' ];
$otherUser  = [ 'id' => 6, 'clinic_id' => 1, 'name' => 'Bo B', 'username' => 'bo' ];
$staffInClinic = [ 'id' => 0, 'staff_id' => 3, 'clinic_id' => 1, 'username' => 'staff:Bora' ];
$operator = [ 'id' => 3, 'name' => 'Bora' ];

// Aktörer
t( 'aktör: klinikanvändare', mbp_agr_actor( $clinicUser, null ), [ 'clinic', 5, 'Anna S (anna)' ] );
t( 'aktör: personal i klinikportalen räknas som personal', mbp_agr_actor( $staffInClinic, null ), [ 'staff', 3, 'staff:Bora' ] );
t( 'aktör: personal i personalportalen', mbp_agr_actor( null, $operator ), [ 'staff', 3, 'Bora' ] );
t( 'aktör: systemet', mbp_agr_actor( null, null ), [ 'system', 0, '' ] );

// Skriva händelser: kedja
$GLOBALS['now'] = '2026-12-26 10:00:00'; t( 'logg: sent sparas', mbp_agr_log( $A, 'sent', [ 'staff' => $operator, 'detail' => 'Till Anna' ] ), true );
$GLOBALS['now'] = '2026-12-26 10:00:02'; mbp_agr_log( $A, 'sms_sent', [ 'staff' => $operator, 'detail' => 'Mobil 07x' ] );
$GLOBALS['now'] = '2026-12-26 11:30:00'; mbp_agr_log( $A, 'link_opened', [ 'user' => $clinicUser, 'source' => 'browser' ] );
$GLOBALS['now'] = '2026-12-26 11:30:01'; mbp_agr_log( $A, 'viewed', [ 'user' => $clinicUser, 'source' => 'browser' ] );
$GLOBALS['now'] = '2026-12-26 11:31:10'; mbp_agr_log( $A, 'read_to_end', [ 'user' => $clinicUser, 'source' => 'browser' ] );
$GLOBALS['now'] = '2026-12-26 11:40:00'; mbp_agr_log( $A, 'viewed', [ 'user' => $staffInClinic, 'source' => 'browser' ] );
$GLOBALS['now'] = '2026-12-26 12:00:00'; mbp_agr_log( $A, 'viewed', [ 'user' => $otherUser, 'source' => 'browser' ] );
$GLOBALS['now'] = '2026-12-26 12:01:00'; mbp_agr_log( $A, 'signed', [ 'user' => $clinicUser, 'detail' => 'Rätt SMS-kod' ] );
$rows = $wpdb->rows;
t( 'logg: åtta rader', count( $rows ), 8 );
t( 'logg: första raden har tom föregående hash', $rows[0]['prev_hash'], '' );
t( 'logg: varje rad pekar på föregåendes hash', $rows[3]['prev_hash'], $rows[2]['chain_hash'] );
t( 'logg: hash är 64 tecken', strlen( $rows[0]['chain_hash'] ), 64 );
t( 'logg: IP och tid sparas', [ $rows[0]['ip'], $rows[0]['created_at'] ], [ '203.0.113.7', '2026-12-26 10:00:00' ] );
t( 'logg: browser-källa behålls, okänd blir server', [ $rows[2]['source'], $rows[0]['source'] ], [ 'browser', 'server' ] );
t( 'logg: okänd källa tvingas till server', ( function () use ( $A, $wpdb ) { mbp_agr_log( $A, 'x', [ 'source' => 'hackare' ] ); return end( $wpdb->rows )['source']; } )(), 'server' );
$wpdb->rows = array_slice( $wpdb->rows, 0, 8 );
t( 'kedja: orörd är ok', mbp_agr_events_verify( $rows ), [ true, null ] );

// Manipulation upptäcks
$x = $rows; $x[2]['actor_name'] = 'Någon annan';
t( 'kedja: ändrad rad upptäcks (rad 3)', mbp_agr_events_verify( $x ), [ false, 3 ] );
$x = $rows; unset( $x[4] ); $x = array_values( $x );
t( 'kedja: borttagen rad upptäcks (rad 6 pekar fel)', mbp_agr_events_verify( $x ), [ false, 6 ] );
$x = $rows; $x[1]['created_at'] = '2026-12-25 09:00:00';
t( 'kedja: ändrad tid upptäcks', mbp_agr_events_verify( $x )[0], false );
$x = $rows; $tmp = $x[2]; $x[2] = $x[3]; $x[3] = $tmp;
t( 'kedja: omkastade rader upptäcks', mbp_agr_events_verify( $x )[0], false );
$x = $rows; $x[7]['chain_hash'] = str_repeat( 'a', 64 );
t( 'kedja: förfalskad sista hash upptäcks', mbp_agr_events_verify( $x ), [ false, 8 ] );
t( 'kedja: tom logg är ok', mbp_agr_events_verify( [] ), [ true, null ] );

// Sammanfattning: bara klinikanvändare räknas som att kliniken öppnat
$s = mbp_agr_summarize( $rows, 5 );
t( 'sammanfattning: notifierad', $s['notified'], true );
t( 'sammanfattning: länk öppnad', $s['linkOpenedAt'], '2026-12-26 11:30:00' );
t( 'sammanfattning: första/sista visning', [ $s['firstViewedAt'], $s['lastViewedAt'] ], [ '2026-12-26 11:30:01', '2026-12-26 12:00:00' ] );
t( 'sammanfattning: personal räknas inte (2 visningar av klinikanvändare)', $s['viewCount'], 2 );
t( 'sammanfattning: vilka som öppnat', $s['viewedBy'], [ 'Anna S (anna)', 'Bo B (bo)' ] );
t( 'sammanfattning: läst till slutet', [ $s['readToEndAt'], $s['readToEndBy'] ], [ '2026-12-26 11:31:10', 'Anna S (anna)' ] );
t( 'sammanfattning: signeraren har öppnat', $s['signerViewed'], true );
t( 'sammanfattning: senaste händelse', $s['lastEventAt'], '2026-12-26 12:01:00' );
$s0 = mbp_agr_summarize( array_slice( $rows, 0, 2 ), 5 );
t( 'sammanfattning: ej öppnat än', [ $s0['viewCount'], $s0['firstViewedAt'], $s0['readToEndAt'], $s0['signerViewed'] ], [ 0, null, null, false ] );
$sOnlyStaff = mbp_agr_summarize( [ $rows[5] ], 5 );
t( 'sammanfattning: bara personal som tittat = ej öppnat av kliniken', $sOnlyStaff['viewCount'], 0 );
t( 'sammanfattning: annan person öppnade, inte signeraren', mbp_agr_summarize( [ $rows[6] ], 5 )['signerViewed'], false );

// Spegling till revisionsloggen
$ac = array_column( $GLOBALS['AUDIT'], 'action' );
t( 'spegling: sent -> AGREEMENT_SENT, signed -> AGREEMENT_SIGNED, viewed -> AGREEMENT_VIEWED', [ in_array( 'AGREEMENT_SENT', $ac, true ), in_array( 'AGREEMENT_SIGNED', $ac, true ), in_array( 'AGREEMENT_VIEWED', $ac, true ) ], [ true, true, true ] );
t( 'spegling: personal loggas med staff:-namn, klinikanvändare med användarnamn', [ $GLOBALS['AUDIT'][0]['actor'], $GLOBALS['AUDIT'][2]['actor'] ], [ 'staff:Bora', 'anna' ] );
t( 'spegling: avtalsnumret i detaljen', strpos( $GLOBALS['AUDIT'][0]['detail'], '#7' ), 0 );

// Återskapning av äldre avtal (inga duplikat, rätt ordning, markerade backfill, ingen spegling)
$wpdb = new FakeDb(); $GLOBALS['AUDIT'] = []; unset( $GLOBALS['opt']['mbp_agr_events_bf'] );
$wpdb->agreements = [ [ 'id' => 2, 'clinic_id' => 1, 'signer_user_id' => 5, 'signer_name' => 'Anna S', 'status' => 'signed', 'sent_at' => '2026-12-23 10:00:00', 'sent_by_staff_id' => 3, 'sent_by_name' => 'Bora',
    'sent_ip' => '1.1.1.1', 'sent_ua' => 'UA1', 'signed_at' => '2026-12-23 12:00:00', 'signed_ip' => '2.2.2.2', 'signed_ua' => 'UA2', 'signed_username' => 'anna', 'withdrawn_at' => null, 'withdrawn_by' => '' ] ];
$wpdb->audit = [
    [ 'action' => 'AGREEMENT_CODE_FAILED', 'actor' => 'anna', 'ip' => '2.2.2.2', 'created_at' => '2026-12-23 11:58:00', 'detail' => '#2', 'clinic_id' => 1 ],
    [ 'action' => 'AGREEMENT_CODE_SENT', 'actor' => 'anna', 'ip' => '2.2.2.2', 'created_at' => '2026-12-23 11:55:00', 'detail' => '#2', 'clinic_id' => 1 ],
    [ 'action' => 'AGREEMENT_CODE_SENT', 'actor' => 'anna', 'ip' => '9.9.9.9', 'created_at' => '2026-12-23 11:55:00', 'detail' => '#3', 'clinic_id' => 1 ],
];
mbp_agr_backfill_events();
t( 'återskapning: sent, kod begärd, fel kod, signerat i tidsordning', array_column( $wpdb->rows, 'event' ), [ 'sent', 'code_sent', 'code_failed', 'signed' ] );
t( 'återskapning: andra avtalets revisionsrader följer inte med', count( $wpdb->rows ), 4 );
t( 'återskapning: markerade backfill med ursprunglig tid och IP', [ $wpdb->rows[3]['source'], $wpdb->rows[3]['created_at'], $wpdb->rows[3]['ip'], $wpdb->rows[3]['ua'] ], [ 'backfill', '2026-12-23 12:00:00', '2.2.2.2', 'UA2' ] );
t( 'återskapning: kedjan är hel', mbp_agr_events_verify( $wpdb->rows ), [ true, null ] );
t( 'återskapning: ingen ny spegling till revisionsloggen', $GLOBALS['AUDIT'], [] );
t( 'återskapning: körs bara en gång', ( function () use ( $wpdb ) { mbp_agr_backfill_events(); return count( $wpdb->rows ); } )(), 4 );

unset( $GLOBALS['opt']['mbp_agr_events_bf'] );
t( 'återskapning: avbrutet jobb tas om utan dubbletter (avtal med rader hoppas över)', ( function () use ( $wpdb ) { mbp_agr_backfill_events(); return count( $wpdb->rows ); } )(), 4 );
t( 'återskapning: flaggan sätts när allt är klart', get_option( 'mbp_agr_events_bf' ), '1' );

// Händelser som webbläsaren får rapportera
t( 'webbläsarhändelser: exakt fyra', MBP_AGR_BROWSER_EVENTS, [ 'link_opened', 'viewed', 'read_to_end', 'printed' ] );
t( 'webbläsarhändelser: kan inte låtsas vara signerat', in_array( 'signed', MBP_AGR_BROWSER_EVENTS, true ) || in_array( 'sent', MBP_AGR_BROWSER_EVENTS, true ), false );

// Att varje steg i flödet loggar (mot källkoden: ett steg som tappar sin loggrad ska slå larm)
$rest = file_get_contents( $plugin_dir . '/includes/rest/clinic-agreements.php' );
$core = file_get_contents( $plugin_dir . '/includes/clinic-agreements.php' );
foreach ( [ 'sent', 'sms_sent', 'sms_failed', 'mail_sent', 'mail_failed', 'reminder_sent', 'withdrawn', 'staff_viewed', 'denied', 'code_sent', 'code_sms_failed', 'code_rate_limited',
            'code_expired', 'code_locked', 'code_failed', 'sign_rejected', 'signed' ] as $ev ) {
    t( "flöde: loggar $ev", strpos( $rest, "'$ev'" ) !== false, true );
}
t( 'flöde: kopior mejlas loggas (skickat/misslyckat)', strpos( $core, "'copy_mailed'" ) !== false && strpos( $core, "'copy_failed'" ) !== false, true );
t( 'flöde: inga gamla direkta revisionsanrop kvar för avtalets steg (undviker dubbletter)', preg_match( "/mbp_clinic_audit\\( [^)]*'AGREEMENT_(SENT|WITHDRAWN|CODE_SENT|CODE_FAILED|SIGNED)'/", $rest ), 0 );
t( 'flöde: mallen som sparas loggas', strpos( $rest, 'AGREEMENT_TEMPLATE_SAVED' ) !== false, true );
t( 'flöde: webbläsarrutten kräver klinikinloggning och finns', preg_match( "/clinic\\/agreements\\/\\(\\?P<id>\\\\d\\+\\)\\/event'.*mbp_clinic_auth_required/", $rest ), 1 );
t( 'flöde: personalens visning kräver ägare', preg_match( "/agreements\\/\\(\\?P<id>\\\\d\\+\\)\\/view'.*mbp_portal_agare_required/", $rest ), 1 );
t( 'logg: tabellen skapas med versionsbump', strpos( $core, "define( 'MBP_AGR_DB_VERSION', '2' )" ) !== false && strpos( $core, 'mbp_agr_events_schema' ) !== false, true );
t( 'logg: ingen UPDATE eller DELETE mot händelsetabellen någonstans', preg_match( '/(UPDATE|DELETE FROM)\s+\{?\$?[a-z_>\-{}]*agreement_events/i', file_get_contents( $plugin_dir . '/includes/clinic-agreement-log.php' ) . $rest . $core ), 0 );

echo "\n$n kontroller, $fel fel\n";
exit( $fel ? 1 : 0 );

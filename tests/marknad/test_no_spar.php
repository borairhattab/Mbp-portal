<?php
/* PHP-tester för de norska spåren (includes/no-spar.php), utan WordPress/databas:
 *   php tests/marknad/test_no_spar.php <sökväg till wordpress-plugin/mbp-portal-api>
 * Alla namn och adresser är påhittade (klinikens uppgifter är sådana som redan är publika). */
define( 'ABSPATH', '/fake/wp/' );
define( 'MBP_NIPTONLINE_ORIGIN', 'https://niptonline.se' );
$plugin_dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );
$GLOBALS['filters'] = [];
function add_action( ...$a ) {} function add_filter( ...$a ) { $GLOBALS['filters'][ $a[0] ] = $a[1]; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return filter_var( (string) $s, FILTER_VALIDATE_URL ) ? (string) $s : ''; }
function is_email( $s ) { return strpos( (string) $s, '@' ) !== false; }
function untrailingslashit( $s ) { return rtrim( $s, '/' ); }
function current_time( $t ) { return '2026-12-29 10:00:00'; }
class WC_Order {
    public array $m = []; public string $status = 'processing'; public array $notes = []; public int $saves = 0;
    function get_meta( $k ) { return $this->m[ $k ] ?? ''; }
    function update_meta_data( $k, $v ) { $this->m[ $k ] = $v; }
    function delete_meta_data( $k ) { unset( $this->m[ $k ] ); }
    function get_order_number() { return '2831'; } function get_id() { return 2831; }
    function get_billing_first_name() { return 'Kari'; } function get_billing_email() { return $this->m['_email'] ?? 'kari@example.test'; }
    function get_status() { return $this->status; }
    function update_status( $s, $note = '' ) { $this->status = $s; $this->notes[] = $note; }
    function add_order_note( $n, $c = false ) { $this->notes[] = $n; } function save() { $this->saves++; }
}
$GLOBALS['sent'] = [];
class Fake_Mailer {
    function send( $to, $subject, $html, $headers ) { $GLOBALS['sent'][] = [ $to, $subject, $html ]; return true; }
    function wrap_message( $heading, $body ) { return '[wrap:' . $heading . ']' . $body; }
}
function WC() { return new class { function mailer() { return new Fake_Mailer(); } }; }
function mbp_clinic_get( $id ) { return (int) $id === 1 ? [ 'name' => 'Salong Inside Out Strömstad', 'address' => 'Östra Klevgatan 7, 452 30 Strömstad' ] : null; }
function mbp_portal_nipt_get_current_link( $o ) { return 'https://niptonline.se/nipt-process/?token=abc'; }
function mbp_provio_clinics() { return [ 'aaaaaaaa-0000-0000-0000-000000000001' => [ 'addr' => 'Storgatan 1', 'zip' => '652 24', 'ort' => 'Karlstad' ] ]; }
function mbp_tel_sms_first_name( $s ) { return $s; }

$n = 0; $fel = 0;
function t( string $name, $got, $want ): void {
    global $n, $fel; $n++;
    if ( $got !== $want ) { $fel++; echo "FEL $name\n  fick   " . json_encode( $got, JSON_UNESCAPED_UNICODE ) . "\n  väntade " . json_encode( $want, JSON_UNESCAPED_UNICODE ) . "\n"; }
}
function has( string $hay, string $needle ): bool { return strpos( $hay, $needle ) !== false; }

require $plugin_dir . '/includes/brand.php';
require_once $plugin_dir . '/includes/market.php';
require_once $plugin_dir . '/includes/market-texts.php';
require $plugin_dir . '/includes/niptonline-emails.php';
require $plugin_dir . '/includes/no-spar.php';

function ord_( array $meta, string $status = 'processing' ): WC_Order { $o = new WC_Order(); $o->m = $meta; $o->status = $status; return $o; }
$other_choice = json_encode( [ 'mode' => 'other', 'id' => 'aaaaaaaa-0000-0000-0000-000000000001', 'name' => 'Kliniken i Karlstad', 'ort' => 'Karlstad' ] );
$base = [ '_mbp_brand' => 'niptonline', '_mbp_market' => 'NO' ];

/* Spår */
$clin = ord_( $base + [ '_mbp_clinic_id' => 1 ] );
$oth  = ord_( $base + [ '_mbp_no_clinic_choice' => $other_choice ] );
$se   = ord_( [ '_mbp_brand' => 'niptonline', '_mbp_clinic_id' => 1 ] );
t( 'klinikspår: norsk order med klinik', [ mbp_no_is_clinic_track( $clin ), mbp_no_is_other_track( $clin ) ], [ true, false ] );
t( 'annan klinik: norsk order utan klinikkonto', [ mbp_no_is_clinic_track( $oth ), mbp_no_is_other_track( $oth ) ], [ false, true ] );
t( 'svensk klinikorder är aldrig norskt spår', [ mbp_no_is_clinic_track( $se ), mbp_no_is_other_track( $se ) ], [ false, false ] );

/* Inget "på vei"-mejl för klinikordrar */
t( 'mejlfiltret är kopplat', $GLOBALS['filters']['woocommerce_email_enabled_customer_completed_order'] ?? '', 'mbp_no_completed_mail_enabled' );
t( 'klinikorder: completed-mejlet av', mbp_no_completed_mail_enabled( true, $clin ), false );
t( 'annan klinik: completed-mejlet kvar', mbp_no_completed_mail_enabled( true, $oth ), true );
t( 'svensk order: completed-mejlet kvar', mbp_no_completed_mail_enabled( true, $se ), true );

/* Överförd till Dr.Portal färdigbehandlar klinikorder */
$o = ord_( $base + [ '_mbp_clinic_id' => 1, '_mbp_kit_id' => '12345' ] );
$r = mbp_no_dr_portal_completes( $o, true, 'Test' );
t( 'Dr.Portal + Provkit-ID: färdigbehandlad', [ $r['completed'], $o->status ], [ true, 'completed' ] );
$r = mbp_no_dr_portal_completes( $o, false, 'Test' );
t( 'ångra: tillbaka till Behandlas', [ $r['completed'], $o->status, $o->get_meta( '_mbp_completed_by_dr_portal' ) ], [ false, 'processing', '' ] );
$o = ord_( $base + [ '_mbp_clinic_id' => 1 ] );
$r = mbp_no_dr_portal_completes( $o, true, 'Test' );
t( 'utan Provkit-ID: inte färdigbehandlad, varning', [ $r['completed'], $o->status, $r['warning'] !== null ], [ false, 'processing', true ] );
$o = ord_( $base + [ '_mbp_clinic_id' => 1, '_mbp_kit_id' => '1' ], 'completed' );
mbp_no_dr_portal_completes( $o, false, 'Test' );
t( 'ångra rör inte en order som personalen färdigbehandlat själv', $o->status, 'completed' );
$o = ord_( $base + [ '_mbp_clinic_id' => 1, '_mbp_kit_id' => '1' ], 'cancelled' );
mbp_no_dr_portal_completes( $o, true, 'Test' );
t( 'avbruten order rörs inte', $o->status, 'cancelled' );
$o = ord_( $base + [ '_mbp_no_clinic_choice' => $other_choice, '_mbp_kit_id' => '1' ] );
$r = mbp_no_dr_portal_completes( $o, true, 'Test' );
t( 'annan klinik: Dr.Portal färdigbehandlar inte', [ $r['completed'], $o->status ], [ false, 'processing' ] );
$o = ord_( [ '_mbp_brand' => 'niptonline', '_mbp_clinic_id' => 1, '_mbp_kit_id' => '1' ] );
mbp_no_dr_portal_completes( $o, true, 'Test' );
t( 'svensk klinikorder: Dr.Portal färdigbehandlar inte', $o->status, 'processing' );

/* Datum på norska */
t( 'datumtext', mbp_no_when_text( '2027-01-11 09:30' ), 'mandag 11. januar 2027 kl. 09:30' );
t( 'datumtext lørdag/desember', mbp_no_when_text( '2026-12-26 14:05' ), 'lørdag 26. desember 2026 kl. 14:05' );

/* Plats */
t( 'plats: klinikportalens klinik', mbp_no_booking_place( $clin ), [ 'Salong Inside Out Strömstad', 'Östra Klevgatan 7, 452 30 Strömstad' ] );
t( 'plats: annan klinik med adress ur Provio-cachen', mbp_no_booking_place( $oth ), [ 'Kliniken i Karlstad', 'Storgatan 1, 652 24 Karlstad' ] );

/* Bokningsmejl + släck bokningshjälp */
$o = ord_( $base + [ '_mbp_clinic_id' => 1, '_mbp_booking_help' => '1', '_mbp_portal_flagged' => '1', '_mbp_portal_flagged_by' => 'Kassan', '_mbp_portal_flagged_note' => 'Vill ha hjälp med tidbokning' ] );
$ok = mbp_no_after_booking_set( $o, '2027-01-11 09:30', null );
$mail = $GLOBALS['sent'][0] ?? [ '', '', '' ];
t( 'bokningsmejl skickat', $ok, true );
t( 'mejl: mottagare och ämne', [ $mail[0], $mail[1] ], [ 'kari@example.test', 'Timen din er bestilt – niptonline.no' ] );
t( 'mejl: klinikens namn, adress, datum och tid', [ has( $mail[2], 'Salong Inside Out Strömstad' ), has( $mail[2], 'Östra Klevgatan 7, 452 30 Strömstad' ), has( $mail[2], 'mandag 11. januar 2027 kl. 09:30' ) ], [ true, true, true ] );
t( 'mejl: legitimasjon, utan kit för klinikspåret', [ has( $mail[2], 'legitimasjon' ), has( $mail[2], 'prøvesettet' ), has( $mail[2], 'returposen' ) ], [ true, false, false ] );
t( 'mejl: länk till patientsidan', has( $mail[2], 'token=abc' ), true );
t( 'flaggan från kassan släckt', [ $o->get_meta( '_mbp_portal_flagged' ), $o->get_meta( '_mbp_booking_help_done_at' ) !== '' ], [ '', true ] );
t( 'samma tid mejlas inte två gånger', mbp_no_after_booking_set( $o, '2027-01-11 09:30', null ), false );
t( 'ny tid mejlas igen med "endret"', [ mbp_no_after_booking_set( $o, '2027-01-18 10:00', '2027-01-11 09:30' ), has( $GLOBALS['sent'][1][2], 'Tidspunktet er endret' ) ], [ true, true ] );
$o2 = ord_( $base + [ '_mbp_no_clinic_choice' => $other_choice ] );
mbp_no_after_booking_set( $o2, '2027-02-01 11:00', null );
t( 'annan klinik: mejlet säger att kitet tas med', has( $GLOBALS['sent'][2][2], 'Ta med prøvesettet, returposen' ) && has( $GLOBALS['sent'][2][2], 'gyldig legitimasjon' ) && has( $GLOBALS['sent'][2][2], 'Storgatan 1' ), true );
$o3 = ord_( [ '_mbp_brand' => 'niptonline', '_mbp_clinic_id' => 1, '_mbp_booking_help' => '1' ] );
$before = count( $GLOBALS['sent'] );
t( 'svensk order: inget mejl, ingen ändring', [ mbp_no_after_booking_set( $o3, '2027-02-01 11:00', null ), count( $GLOBALS['sent'] ), $o3->get_meta( '_mbp_booking_help_done_at' ) ], [ false, $before, '' ] );
$o4 = ord_( $base + [ '_mbp_clinic_id' => 1, '_mbp_portal_flagged' => '1', '_mbp_portal_flagged_by' => 'Anna', '_mbp_booking_help' => '1' ] );
mbp_no_after_booking_set( $o4, '2027-02-01 11:00', null );
t( 'flagga som personal satt själv lämnas', $o4->get_meta( '_mbp_portal_flagged' ), '1' );

/* Provsvars-SMS och felmeddelande */
$sms = mbp_no_result_sms_text( $clin );
t( 'norskt provsvars-SMS: 11 siffer', [ has( (string) $sms, '11 siffer' ), has( (string) $sms, '10 siffror' ) ], [ true, false ] );
t( 'svenskt provsvars-SMS lämnas till den svenska funktionen', mbp_no_result_sms_text( $se ), null );
t( 'felmeddelande per marknad', [ mbp_no_wrong_pnr_text( $clin ), mbp_no_wrong_pnr_text( $se ) ], [ 'Fødselsnummeret stemmer ikke. Oppgi 11 siffer uten bindestrek.', 'Personnumret stämmer inte. Ange 10 siffror utan bindestreck.' ] );

echo "\n$n kontroller, $fel fel\n";
exit( $fel ? 1 : 0 );

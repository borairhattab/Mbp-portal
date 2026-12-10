<?php
/* PHP-test: aviseringsmejlet om nytt meddelande lämnar spår i orderanteckningarna (och larmar vid fel).
 *   php tests/messages/test_notify.php <sökväg till wordpress-plugin/mbp-portal-api>   (körs på servern) */
define( 'ABSPATH', '/fake/' ); define( 'MINUTE_IN_SECONDS', 60 );
$plugin_dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );
$GLOBALS['mail_ok'] = true; $GLOBALS['mails'] = []; $GLOBALS['events'] = [];
function esc_html( $s ) { return htmlspecialchars( (string) $s ); }
function mbp_portal_insert_order_event( int $id, string $t ): void { $GLOBALS['events'][] = "$id:$t"; }
function mbp_portal_nipt_get_current_link( $o ) { return $o->link; }
function mbp_portal_is_provitalia_order( $o ): bool { return $o->brand === 'provitalia'; }
function mbp_portal_send_patient_mail( $o, $to, $h, $i, $bl, $bu, $out, $s1, $s2 = '' ): bool { $GLOBALS['mails'][] = [ $to, $bu ]; return $GLOBALS['mail_ok']; }
class WC_Order {
    public array $notes = [];
    function __construct( public string $email = 'pat@example.com', public ?string $link = 'https://niptonline.se/nipt-process/?token=x', public string $brand = 'niptonline' ) {}
    function get_billing_email() { return $this->email; } function get_id() { return 7; } function get_order_number() { return '7'; }
    function add_order_note( $t, $c = false ) { $this->notes[] = $t; }
}
require $plugin_dir . '/includes/rest/messages.php';
$pass = 0; $fail = 0;
function t( $n, $c ) { global $pass, $fail; if ( $c ) { $pass++; echo "  ok   $n\n"; } else { $fail++; echo "  FAIL $n\n"; } }
function reset_w() { $GLOBALS['mails'] = []; $GLOBALS['events'] = []; $GLOBALS['mail_ok'] = true; }

echo "Avisering om nytt meddelande\n";
reset_w(); $o = new WC_Order(); mbp_portal_notify_patient_new_message( $o );
t( 'mejl skickas till patienten med länk', count( $GLOBALS['mails'] ) === 1 && $GLOBALS['mails'][0][0] === 'pat@example.com' && $GLOBALS['mails'][0][1] !== '' );
t( 'anteckning: aviserad, utan varning och utan larm', count( $o->notes ) === 1 && strpos( $o->notes[0], 'aviserades per mejl' ) !== false && strpos( $o->notes[0], 'VARNING' ) === false && $GLOBALS['events'] === [] );
t( 'anteckningen innehåller ingen e-postadress', strpos( $o->notes[0], '@' ) === false );
reset_w(); $o = new WC_Order( 'pat@example.com', null ); mbp_portal_notify_patient_new_message( $o );
t( 'utan aktiv länk: mejlet skickas ändå och anteckningen säger det', count( $GLOBALS['mails'] ) === 1 && strpos( $o->notes[0], 'utan länk' ) !== false );
reset_w(); $GLOBALS['mail_ok'] = false; $o = new WC_Order(); mbp_portal_notify_patient_new_message( $o );
t( 'misslyckat utskick: VARNING-anteckning och larm i portalen', strpos( $o->notes[0], 'VARNING' ) === 0 && $GLOBALS['events'] === [ '7:email_failed' ] );
reset_w(); $o = new WC_Order( '' ); mbp_portal_notify_patient_new_message( $o );
t( 'saknad e-postadress: inget mejl, VARNING och larm', count( $GLOBALS['mails'] ) === 0 && strpos( $o->notes[0], 'saknar e-postadress' ) !== false && $GLOBALS['events'] === [ '7:email_failed' ] );
reset_w(); $GLOBALS['mail_ok'] = false; $o = new WC_Order( 'p@example.com', null, 'provitalia' ); mbp_portal_notify_patient_new_message( $o );
t( 'Provitalia-order: varken anteckning eller larm (portalen mejlar aldrig dem)', $o->notes === [] && $GLOBALS['events'] === [] );
echo "\n$pass ok, $fail fel\n"; exit( $fail ? 1 : 0 );

<?php
/* PHP-tester för norska patienttexter (etapp 4: market-texts.php, mejlfunktionen, SMS-mallar), utan WordPress/databas:
 *   php tests/marknad/test_market_texts.php <sökväg till wordpress-plugin/mbp-portal-api>
 * Alla namn och nummer är påhittade. Svenska ordrar ska få exakt samma text som före etapp 4. */
define( 'ABSPATH', '/fake/wp/' );
define( 'MBP_NIPTONLINE_ORIGIN', 'https://niptonline.se' );
$plugin_dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );
function add_action( ...$a ) {} function add_filter( ...$a ) {}
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return filter_var( (string) $s, FILTER_VALIDATE_URL ) ? (string) $s : ''; }
function is_email( $s ) { return strpos( (string) $s, '@' ) !== false; }
function untrailingslashit( $s ) { return rtrim( $s, '/' ); }
class WC_Order {
    public array $m = [];
    function get_meta( $k ) { return $this->m[ $k ] ?? ''; }
    function get_order_number() { return '2831'; }
    function get_billing_first_name() { return $this->m['_first'] ?? 'Kari'; }
}
$GLOBALS['sent'] = [];
class Fake_Mailer {
    function send( $to, $subject, $html, $headers ) { $GLOBALS['sent'][] = [ $to, $subject, $html ]; return true; }
    function wrap_message( $heading, $body ) { return '[wrap:' . $heading . ']' . $body; }
}
function WC() { return new class { function mailer() { return new Fake_Mailer(); } }; }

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

function ord_( array $meta ): WC_Order { $o = new WC_Order(); $o->m = $meta; return $o; }
$se = ord_( [ '_mbp_brand' => 'niptonline' ] );
$no = ord_( [ '_mbp_brand' => 'niptonline', '_mbp_market' => 'NO', '_first' => 'Kari <b>' ] );
$mb = ord_( [ '_mbp_brand' => 'mbp', '_mbp_market' => 'NO' ] );
$pv = ord_( [ '_mbp_brand' => 'provitalia', '_mbp_market' => 'NO' ] );

/* Svenska ordrar och andra varumärken påverkas aldrig */
t( 'svensk order: ingen norsk mall', mbp_mt_mail( $se, 'hd_request', [ 'first' => 'Anna' ] ), null );
t( 'minablodprover: ingen norsk mall', mbp_mt_mail( $mb, 'hd_request', [] ), null );
t( 'provitalia: ingen norsk mall', mbp_mt_mail( $pv, 'hd_request', [] ), null );
t( 'svensk order: ingen norsk SMS-mall', mbp_mt_sms_template( $se, 'kitSms' ), null );
t( 'svensk order: ingen norsk ämnesrad', mbp_mt_order_subject( $se, 'woocommerce_email_subject_customer_processing_order', '1' ), null );
t( 'okänd nyckel ger null', mbp_mt_mail( $no, 'finns_inte', [] ), null );

/* Alla mallar är kompletta och norska */
$keys = array_keys( mbp_mt_mail_templates() );
t( 'alla elva mejlmallar finns', count( $keys ), 11 );
$bad = []; $sv_words = [ 'hälsodeklaration', 'personnummer', 'Hej ', 'Vänliga', 'provtagning', 'provsvar', 'Din remiss', 'läkare', 'beställning' ];
foreach ( $keys as $k ) {
    $m = mbp_mt_mail( $no, $k, [ 'first' => 'Kari', 'link' => 'https://niptonline.no/nipt-process/?token=abc' ] );
    foreach ( [ 'heading', 'intro', 'btn', 'outro', 'subject' ] as $f ) if ( ! array_key_exists( $f, $m ) ) $bad[] = "$k.$f saknas";
    $all = implode( ' ', $m );
    foreach ( $sv_words as $w ) if ( stripos( $all, $w ) !== false ) $bad[] = "$k innehåller svenska '$w'";
    if ( preg_match( '/[äÄöÖ]/u', $all ) ) $bad[] = "$k har ä/ö (norska använder æ/ø)";
    if ( strpos( $all, '{' ) !== false ) $bad[] = "$k har kvarlämnad platshållare";
}
t( 'mallarna är kompletta och utan svenska ord', $bad, [] );

/* Variabler och säkerhet */
$m = mbp_mt_mail( $no, 'hd_request', [ 'first' => 'Kari <b>', 'link' => 'https://x.no/a?b=1&c=2' ] );
t( 'förnamnet escapeas', has( $m['intro'], 'Hei Kari &lt;b&gt;,' ), true );
t( 'ordernummer ifyllt', has( $m['intro'], 'ordre #2831' ), true );
$m = mbp_mt_mail( $no, 'sampling_reminder', [ 'first' => 'Kari', 'link' => 'https://niptonline.no/nipt-process/?token=abc' ] );
t( 'länken i texten är ifylld', has( $m['intro'], 'href="https://niptonline.no/nipt-process/?token=abc"' ), true );
$m = mbp_mt_mail( $no, 'hd_request', [ 'first' => '' ] );
t( 'saknat förnamn ger "der"', has( $m['intro'], 'Hei der,' ), true );
$m = mbp_mt_mail( $no, 'resend_link', [] );
t( 'ämnesraden är ren text med ordernummer', $m['subject'], 'Din lenke til pasientportalen – ordre #2831' );
t( 'fødselsnummer har 11 siffer i provsvarsmejlet', has( mbp_mt_mail( $no, 'result_ready', [] )['outro'], '11 siffer' ), true );
t( 'Det store øyeblikket utan fødselsnummer', has( mbp_mt_mail( $no, 'big_moment', [] )['outro'], 'fødselsnummer' ), false );
t( 'Det store øyeblikket med fødselsnummer', has( mbp_mt_mail( $no, 'big_moment_pnr', [] )['outro'], 'fødselsnummer' ), true );

/* Mejlfunktionen: norska ordrar byter text, svenska är oförändrade */
function send_( WC_Order $o, string $key = '', string $link = 'https://niptonline.se/nipt-process/?token=abc', string $btn = 'Till min NIPT-sida' ): array {
    $GLOBALS['sent'] = [];
    $ok = mbp_portal_send_patient_mail( $o, 'a@example.test', 'Hälsodeklaration väntar på dig', '<p>Hej Anna,</p>', $btn, $link, '<p>Länken är giltig.</p>', 'Hälsodeklaration – Mina Blodprover', 'Hälsodeklaration – niptonline.se', $key );
    return [ $ok, $GLOBALS['sent'][0] ?? null ];
}
[ $ok, $mail ] = send_( $se, 'hd_request' );
t( 'svensk order med nyckel: svensk ämnesrad', $mail[1], 'Hälsodeklaration – niptonline.se' );
t( 'svensk order: svensk sidfot', has( $mail[2], 'Frågor?' ) && has( $mail[2], 'lang="sv"' ) && has( $mail[2], 'Analyserat i ackrediterat laboratorium' ), true );
t( 'svensk order: svensk text kvar', has( $mail[2], 'Hej Anna' ) && has( $mail[2], 'Länken är giltig' ), true );
[ $ok, $mail ] = send_( $se, '' );
t( 'svensk order utan nyckel: oförändrad', [ $mail[1], has( $mail[2], 'lang="sv"' ) ], [ 'Hälsodeklaration – niptonline.se', true ] );
[ $ok, $mail ] = send_( $no, 'hd_request' );
t( 'norsk order: norsk ämnesrad', $mail[1], 'Helseerklæring – niptonline.no' );
t( 'norsk order: norsk text och sidfot', has( $mail[2], 'Helseerklæring venter på deg' ) && has( $mail[2], 'Spørsmål?' ) && has( $mail[2], 'lang="nb"' ) && has( $mail[2], 'Analysert ved akkreditert laboratorium' ), true );
t( 'norsk order: svenska är borta', has( $mail[2], 'Hej Anna' ) || has( $mail[2], 'Länken är giltig' ) || has( $mail[2], 'Frågor?' ), false );
t( 'norsk order: knappen finns och går till samma länk', has( $mail[2], 'Til min NIPT-side' ) && has( $mail[2], 'token=abc' ), true );
t( 'norsk order: förnamnet escapeas i mejlet', has( $mail[2], 'Kari &lt;b&gt;' ) && ! has( $mail[2], 'Kari <b>' ), true );
t( 'norsk order: kontaktadress är svenska brevlådan tills niptonline.no har en', has( $mail[2], 'info@niptonline.se' ), true );
[ $ok, $mail ] = send_( $no, '' );
t( 'norsk order utan nyckel (mejl till personal): oförändrat svenskt', [ $mail[1], has( $mail[2], 'lang="sv"' ) ], [ 'Hälsodeklaration – niptonline.se', true ] );
[ $ok, $mail ] = send_( $no, 'new_message_nolink', '', '' );
t( 'utan länk: ingen knapp, norsk förklaring', [ has( $mail[2], 'Logg inn på din personlige side' ), has( $mail[2], 'Les meldingen' ) ], [ true, false ] );
[ $ok, $mail ] = send_( $pv, 'hd_request' );
t( 'provitalia mejlas aldrig', [ $ok, $mail ], [ false, null ] );

/* SMS-mallar */
foreach ( [ 'kitSms', 'reminderHd', 'reminderSampling', 'doctorMsg' ] as $k ) {
    $s = mbp_mt_sms_template( $no, $k );
    t( "SMS $k finns och är norsk", is_string( $s ) && has( $s, 'Hei {förnamn}' ) && ! preg_match( '/[äÄöÖ]/u', str_replace( [ '{förnamn}', '{länk}' ], '', $s ) ), true );
    t( "SMS $k signeras Nipt Online", has( $s, 'Nipt Online' ), true );
}
t( 'kit-SMS och påminnelserna har länkplatshållare', [ has( mbp_mt_sms_template( $no, 'kitSms' ), '{länk}' ), has( mbp_mt_sms_template( $no, 'reminderHd' ), '{länk}' ), has( mbp_mt_sms_template( $no, 'doctorMsg' ), '{länk}' ) ], [ true, true, false ] );
t( 'okänd SMS-nyckel', mbp_mt_sms_template( $no, 'x' ), null );

/* Kit-SMS och påminnelser: norska ordrar får norsk text, svenska den inställda svenska */
function get_option( $k, $d = false ) { return $d; }
function mbp_tel_sms_first_name( string $raw ): string { return $raw === '' ? '' : ucfirst( strtolower( preg_replace( '/[^A-Za-z -]/', '', $raw ) ) ); }
function register_rest_route( ...$a ) {} function wp_timezone() { return new DateTimeZone( 'UTC' ); }
require_once $plugin_dir . '/includes/auto-messages.php';
require_once $plugin_dir . '/includes/niptonline-shortlink.php';
$no_k = ord_( [ '_mbp_brand' => 'niptonline', '_mbp_market' => 'NO', '_first' => 'Kari' ] );
$se_k = ord_( [ '_mbp_brand' => 'niptonline', '_first' => 'Anna' ] );
$ts = mbp_nipt_kit_sms_text( $no_k, 'https://niptonline.no/p/abc' );
t( 'norsk kit-SMS', [ has( $ts, 'Hei Kari!' ), has( $ts, 'helseerklæringen' ), has( $ts, 'https://niptonline.no/p/abc' ) ], [ true, true, true ] );
$ts = mbp_nipt_kit_sms_text( $se_k, 'https://niptonline.se/p/abc' );
t( 'svensk kit-SMS oförändrad', [ has( $ts, 'Hej Anna!' ), has( $ts, 'Ditt provkit är nu på väg' ) ], [ true, true ] );

/* Orderbekräftelsen */
$ids = [ 'customer_processing_order', 'customer_invoice', 'customer_completed_order', 'customer_on_hold_order', 'customer_failed_order', 'customer_cancelled_order', 'customer_refunded_order', 'customer_partially_refunded_order' ];
$bad = [];
foreach ( $ids as $id ) foreach ( [ false, true ] as $clinic ) {
    $o = mbp_mt_order_email( $id, [ 'first' => 'Kari', 'clinic' => $clinic, 'process_link' => 'https://niptonline.no/x', 'amt_txt' => '5 290 NOK', 'order_total_txt' => '5 290 NOK', 'full_refund' => $id === 'customer_refunded_order', 'partial_rest' => false ] );
    foreach ( [ 'badge', 'h1', 'intro', 'steps', 'notice', 'cta_label' ] as $f ) if ( ! array_key_exists( $f, $o ) ) $bad[] = "$id.$f saknas";
    $all = json_encode( $o, JSON_UNESCAPED_UNICODE );
    if ( preg_match( '/[äÄöÖ]/u', $all ) ) $bad[] = "$id har ä/ö";
    foreach ( $o['steps'] as $s ) if ( count( $s ) !== 2 ) $bad[] = "$id steg fel";
}
t( 'orderbekräftelsens texter är kompletta och norska', $bad, [] );
$c = mbp_mt_order_email( 'customer_processing_order', [ 'first' => 'Kari', 'clinic' => true, 'process_link' => 'https://x' ] );
$h = mbp_mt_order_email( 'customer_processing_order', [ 'first' => 'Kari', 'clinic' => false, 'process_link' => null ] );
t( 'klinikval: inget prøvesett hem, 4 steg', [ count( $c['steps'] ), has( $c['intro'], 'trenger ikke vente' ) ], [ 4, true ] );
t( 'hemskickat kit: första steget är prøvesettet', [ $h['steps'][0][0], count( $h['steps'] ) ], [ 'Prøvesettet sendes hjem', 4 ] );
$hl = mbp_mt_order_email( 'customer_processing_order', [ 'first' => 'Kari', 'clinic' => false, 'process_link' => 'https://x' ] );
t( 'kit hem med länk: knapp till portalen, inget "senare mejl"', [ $hl['cta_label'], has( $hl['intro'], 'Her er din personlige side' ), has( $hl['intro'], 'egen e-post' ) ], [ 'Til min NIPT-undersøkelse', true, false ] );
t( 'kit hem utan länk: ingen falsk knapp', [ $h['cta_label'], has( $h['intro'], 'egen e-post' ) ], [ 'Se våre klinikker', true ] );
t( 'refusjon hel', has( mbp_mt_order_email( 'customer_refunded_order', [ 'amt_txt' => '5 290 NOK', 'full_refund' => true ] )['intro'], 'refundert hele bestillingen din, 5 290 NOK' ), true );
t( 'refusjon delvis', has( mbp_mt_order_email( 'customer_partially_refunded_order', [ 'amt_txt' => '500 NOK' ] )['intro'], 'refundert 500 NOK av bestillingen' ), true );
t( 'refusjon: resten', has( mbp_mt_order_email( 'customer_refunded_order', [ 'amt_txt' => '100 NOK', 'order_total_txt' => '5 290 NOK', 'full_refund' => true, 'partial_rest' => true ] )['intro'], 'resterende 100 NOK' ), true );
t( 'hälsning utan förnamn', mbp_mt_order_email( 'customer_failed_order', [ 'first' => '' ] )['h1'], 'Hei!' );
$L_se = mbp_mt_order_labels( false ); $L_no = mbp_mt_order_labels( true );
t( 'svenska etiketter oförändrade', [ $L_se['payment'], $L_se['total'], $L_se['lab'], $L_se['questions'], $L_se['contact'], $L_se['lang'] ], [ 'Betalning', 'Totalt', 'Analyserat i ackrediterat laboratorium i Göteborg', 'Frågor?', 'info@niptonline.se', 'sv' ] );
t( 'norska etiketter', [ $L_no['payment'], $L_no['total'], $L_no['questions'], $L_no['lang'], $L_no['domain'] ], [ 'Betaling', 'Totalt', 'Spørsmål?', 'nb', 'niptonline.no' ] );

/* Ämnesrader */
$f = 'woocommerce_email_subject_customer_';
t( 'ämne: orderbekräftelse', mbp_mt_order_subject( $no, $f . 'processing_order', '2831' ), 'Din bestilling hos niptonline.no (ordre #2831)' );
t( 'ämne: kit på väg', mbp_mt_order_subject( $no, $f . 'completed_order', '2831' ), 'Prøvesettet ditt er på vei – ordre #2831' );
t( 'ämne: delvis refusjon', mbp_mt_order_subject( $no, $f . 'partially_refunded_order', '2831' ), 'Delvis refusjon – ordre #2831' );
t( 'ämne: hel refusjon', mbp_mt_order_subject( $no, $f . 'refunded_order', '2831' ), 'Din refusjon – ordre #2831' );
t( 'ämne: misslyckad betalning', mbp_mt_order_subject( $no, $f . 'failed_order', '2831' ), 'Betalingen gikk ikke gjennom – ordre #2831' );
t( 'ämne: mejl till personalen lämnas', [ mbp_mt_order_subject( $no, 'woocommerce_email_subject_new_order', '1' ), mbp_mt_order_subject( $no, 'woocommerce_email_subject_failed_order', '1' ) ], [ null, null ] );
t( 'kontaktadress', mbp_mt_contact_email(), 'info@niptonline.se' );

echo "\n$n kontroller, $fel fel\n";
exit( $fel ? 1 : 0 );

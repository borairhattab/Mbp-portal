<?php
/* PHP-tester för niptonline-leveransen (redigerad PDF + reveal) – utan WordPress/databas:
 *   php tests/niptonline-delivery/test_delivery.php <sökväg till wordpress-plugin/mbp-portal-api>
 * Körs på servern (datorn saknar PHP). WP/WC är fejkat nedan. */
define( 'ABSPATH', '/fake/wp/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MBP_DL_ALLOW_ANY_UPLOAD', true );
define( 'MBP_PNR_KEY_B64', base64_encode( str_repeat( 'k', 32 ) ) );
$TMP = sys_get_temp_dir() . '/mbp_dl_test_' . bin2hex( random_bytes( 4 ) );
define( 'MBP_DL_DIR', $TMP . '/mbp-private/niptonline-delivery' );
$plugin_dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );
define( 'MBP_PORTAL_DIR', $plugin_dir . '/' );

$GLOBALS['sent'] = null; $GLOBALS['logs'] = []; $GLOBALS['events'] = []; $GLOBALS['mails'] = []; $GLOBALS['orders'] = []; $GLOBALS['closed'] = []; $GLOBALS['rate_ok'] = true;
function add_action( $t, $cb, $p = 10, $a = 1 ) {} function wp_next_scheduled( $h ) { return false; } function wp_schedule_event( $t, $r, $h ) { return true; }
function wp_json_encode( $d ) { return json_encode( $d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); }
function size_format( $b ) { return $b . ' B'; } function is_wp_error( $x ) { return $x instanceof WP_Error; }
function sanitize_text_field( $s ) { return trim( (string) $s ); } function wp_date( $f, $t ) { return gmdate( $f, $t ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s ); }
function rest_ensure_response( $d ) { return $d instanceof WP_REST_Response ? $d : new WP_REST_Response( $d ); }
function rest_sanitize_boolean( $v ) { return filter_var( $v, FILTER_VALIDATE_BOOLEAN ); }
function mbp_portal_get_current_user() { return [ 'id' => 1, 'name' => 'Ägaren', 'email' => 'a@example.com', 'role' => 'agare' ]; }
function mbp_portal_write_extended_log( $a, $id, array $u ) { foreach ( [ 'id', 'name', 'email', 'role' ] as $k ) if ( ! array_key_exists( $k, $u ) ) throw new Error( "loggfunktionen saknar fält $k" ); $GLOBALS['logs'][] = $a . ':' . $id; }
function mbp_portal_insert_order_event( int $id, string $type ): void { $GLOBALS['events'][] = $id . ':' . $type; }
function mbp_portal_get_client_ip(): string { return '1.2.3.4'; }
function mbp_nipt_check_rate_limit( $ip ) { return $GLOBALS['rate_ok']; } function mbp_nipt_record_attempt( $ip ) {}
function mbp_portal_get_patient_portal_base_url( $o ): string { return 'https://niptonline.se'; }
function mbp_portal_nipt_is_closed( $o ): bool { return in_array( $o->get_id(), $GLOBALS['closed'], true ); }
function mbp_portal_nipt_resolve_process_token_from_raw( string $t ): ?WC_Order { if ( strlen( $t ) < 32 ) return null; foreach ( $GLOBALS['orders'] as $o ) if ( $o->get_meta( '_proc_token' ) === $t ) return $o; return null; }
function mbp_portal_nipt_get_current_link( $o ): ?string { return $o->get_meta( '_cur_link' ) ?: null; }
function mbp_portal_nipt_mint_token( $o ): string { $o->update_meta_data( '_cur_link', 'https://niptonline.se/nipt-process/?token=' . str_repeat( 'n', 64 ) ); return str_repeat( 'n', 64 ); }
function mbp_portal_send_patient_mail( $o, $to, $h, $i, $bl, $bu, $out, $s1, $s2 = '' ): bool { $GLOBALS['mails'][] = compact( 'to', 'h', 'i', 'bl', 'bu', 'out', 's1', 's2' ); return true; }
class WP_Error { function __construct( public $code = '', public $message = '', public $data = [] ) {} function get_error_message() { return $this->message; } function status() { return $this->data['status'] ?? 0; } }
class WP_REST_Response { public array $headers = []; function __construct( public $data = null, public $status = 200 ) {} function header( $k, $v ) { $this->headers[ $k ] = $v; } }
class WP_REST_Request implements ArrayAccess {
    function __construct( public array $params = [], public array $files = [], public array $json = [] ) {}
    function get_param( $k ) { return $this->params[ $k ] ?? null; } function get_file_params() { return $this->files; }
    function get_json_params() { return $this->json ?: null; }
    function offsetGet( $o ): mixed { return $this->params[ $o ] ?? null; } function offsetExists( $o ): bool { return isset( $this->params[ $o ] ); }
    function offsetSet( $o, $v ): void {} function offsetUnset( $o ): void {}
}
// PDF skickas inte på riktigt: anropet registreras.
function mbp_dl_send_pdf( string $pdf, string $filename, bool $inline = false ): void { $GLOBALS['sent'] = compact( 'pdf', 'filename', 'inline' ); }
class WC_Order {
    public array $meta = []; public array $notes = []; public array $f = [];
    function __construct( public int $id, array $meta = [], array $f = [] ) { $this->meta = $meta; $this->f = $f; $GLOBALS['orders'][ $id ] = $this; }
    function get_id() { return $this->id; } function get_order_number() { return (string) $this->id; }
    function get_meta( $k ) { return $this->meta[ $k ] ?? ''; }
    function update_meta_data( $k, $v ) { $this->meta[ $k ] = $v; } function delete_meta_data( $k ) { unset( $this->meta[ $k ] ); }
    function save() {} function add_order_note( $t, $c = false ) { $this->notes[] = $t; }
    function get_billing_email() { return $this->f['email'] ?? ''; } function get_billing_first_name() { return $this->f['first'] ?? ''; }
}
function wc_get_order( $id ) { return $GLOBALS['orders'][ $id ] ?? null; }
function wc_get_orders( $args ) {
    $out = [];
    foreach ( $GLOBALS['orders'] as $o ) {
        $v = $o->get_meta( $args['meta_key'] );
        if ( isset( $args['meta_compare'] ) && $args['meta_compare'] === 'EXISTS' ) { if ( $v !== '' ) $out[] = $o; }
        elseif ( $v === ( $args['meta_value'] ?? null ) ) $out[] = $o;
    }
    return $out;
}

// Samma format som rest/pnr.php (libsodium secretbox, base64(nonce+chiffer)).
function mbp_portal_decrypt_pnr( string $payload ): ?string {
    $raw = base64_decode( $payload, true ); $key = base64_decode( MBP_PNR_KEY_B64 );
    if ( $raw === false || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) return null;
    $p = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $key );
    return $p === false ? null : $p;
}
require $plugin_dir . '/includes/niptonline-delivery.php';

$pass = 0; $fail = 0;
function t( string $name, bool $cond, $extra = '' ) {
    global $pass, $fail;
    if ( $cond ) { $pass++; echo "  ok   $name\n"; } else { $fail++; echo "  FAIL $name  -> " . ( is_string( $extra ) ? $extra : json_encode( $extra, JSON_UNESCAPED_UNICODE ) ) . "\n"; }
}
function enc_pnr( string $p12 ): string { $n = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ); return base64_encode( $n . sodium_crypto_secretbox( $p12, $n, base64_decode( MBP_PNR_KEY_B64 ) ) ); }
function reset_world() { $GLOBALS['orders'] = []; $GLOBALS['logs'] = []; $GLOBALS['events'] = []; $GLOBALS['mails'] = []; $GLOBALS['sent'] = null; $GLOBALS['closed'] = []; $GLOBALS['rate_ok'] = true; foreach ( glob( MBP_DL_DIR . '/*' ) ?: [] as $f ) @unlink( $f ); }
$TOKEN = str_repeat( 'a', 64 );
function mk( int $id = 200, array $extra = [] ) { global $TOKEN; return new WC_Order( $id, [ '_mbp_brand' => 'niptonline', '_mbp_pnr_enc' => enc_pnr( '199001011234' ), '_proc_token' => $TOKEN ] + $extra, [ 'email' => 'pat@example.com', 'first' => 'Anna' ] ); }
$PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\ntrailer<</Root 1 0 R/Size 4>>\n%%EOF\n";
function upload( WC_Order $o, string $bytes ) {
    $tmp = tempnam( sys_get_temp_dir(), 'dlup' ); file_put_contents( $tmp, $bytes );
    $r = mbp_dl_rest_pdf_upload( new WP_REST_Request( [ 'id' => $o->get_id() ], [ 'file' => [ 'tmp_name' => $tmp, 'error' => 0, 'size' => strlen( $bytes ), 'name' => 'x.pdf' ] ] ) );
    @unlink( $tmp ); return $r;
}
function sex_upload( WC_Order $o, string $bytes ) {
    $tmp = tempnam( sys_get_temp_dir(), 'dlsx' ); file_put_contents( $tmp, $bytes );
    $r = mbp_dl_rest_sex_upload( new WP_REST_Request( [ 'id' => $o->get_id() ], [ 'file' => [ 'tmp_name' => $tmp, 'error' => 0, 'size' => strlen( $bytes ), 'name' => 'k.pdf' ] ] ) );
    @unlink( $tmp ); return $r;
}
function rv_pdf( $token, $pnr = null ) { $GLOBALS['sent'] = null; return mbp_dl_rest_reveal_pdf( new WP_REST_Request( [], [], array_filter( [ 'token' => $token, 'pnr' => $pnr ], fn( $v ) => $v !== null ) ) ); }
function dl_pdf( $token, $pnr ) { $GLOBALS['sent'] = null; return mbp_dl_rest_patient_pdf( new WP_REST_Request( [], [], [ 'token' => $token, 'pnr' => $pnr ] ) ); }
function rv_set( WC_Order $o, array $p = [] ) { return mbp_dl_rest_reveal_set( new WP_REST_Request( array_merge( [ 'id' => $o->get_id(), 'sex' => 'girl', 'confirmed' => true ], $p ) ) ); }
function rv_link( WC_Order $o, array $p = [] ) { return mbp_dl_rest_reveal_link( new WP_REST_Request( [ 'id' => $o->get_id() ] + $p ) ); }
function rv_open( $token, $pnr = null ) { return mbp_dl_rest_reveal_open( new WP_REST_Request( [], [], array_filter( [ 'token' => $token, 'pnr' => $pnr ], fn( $v ) => $v !== null ) ) ); }
function rv_share( $token, $pnr = null, $regen = false ) { return mbp_dl_rest_reveal_share( new WP_REST_Request( [], [], array_filter( [ 'token' => $token, 'pnr' => $pnr, 'regenerate' => $regen ?: null ], fn( $v ) => $v !== null ) ) ); }
function rv_status( $token ) { return mbp_dl_rest_reveal_status( new WP_REST_Request( [ 'token' => $token ] ) ); }
function token_from( $link ) { return substr( $link, strpos( $link, 'token=' ) + 6 ); }

echo "Kryptering och filkontroll\n";
$blob = mbp_dl_encrypt( 'pdf', $PDF );
t( 'kryptering ger data utan klartext', is_string( $blob ) && strpos( $blob, '%PDF' ) === false );
t( 'dekryptering ger samma PDF', mbp_dl_decrypt( 'pdf', $blob ) === $PDF );
t( 'PDF-nyckel och reveal-nyckel är olika (fel kontext avvisas)', mbp_dl_decrypt( 'reveal', $blob ) === false );
$bad = $blob; $bad[ 40 ] = chr( ord( $bad[ 40 ] ) ^ 1 );
t( 'manipulerad fil avvisas', mbp_dl_decrypt( 'pdf', $bad ) === false );
t( 'giltig PDF godkänns', mbp_dl_validate_pdf( $PDF ) === '' );
t( 'text avvisas', mbp_dl_validate_pdf( 'hej' ) !== '' );
t( 'zip med .pdf-namn avvisas', mbp_dl_validate_pdf( "PK\x03\x04" . str_repeat( 'x', 50 ) ) !== '' );
t( 'över 10 MB avvisas', mbp_dl_validate_pdf( '%PDF-1.4' . str_repeat( ' ', MBP_DL_MAX_BYTES ) ) !== '' );
t( 'lagringsmappen ligger utanför webbroten', strpos( mbp_dl_dir(), ABSPATH ) !== 0 );

echo "Personnummerkontroll\n";
reset_world(); $o = mk();
t( '10 siffror stämmer', mbp_dl_pnr_matches( $o, '9001011234' ) );
t( '12 siffror stämmer', mbp_dl_pnr_matches( $o, '199001011234' ) );
t( 'med bindestreck stämmer', mbp_dl_pnr_matches( $o, '900101-1234' ) );
t( 'med blanksteg stämmer', mbp_dl_pnr_matches( $o, ' 900101 1234 ' ) );
t( 'fel sista siffra avvisas', ! mbp_dl_pnr_matches( $o, '9001011235' ) );
t( 'för kort avvisas', ! mbp_dl_pnr_matches( $o, '90010112' ) );
t( 'tomt avvisas', ! mbp_dl_pnr_matches( $o, '' ) );
t( 'order utan sparat personnummer: aldrig match', ! mbp_dl_pnr_matches( new WC_Order( 201, [ '_mbp_brand' => 'niptonline' ] ), '9001011234' ) );

echo "Uppladdning (personal)\n";
reset_world(); $o = mk(); $other = new WC_Order( 202, [ '_mbp_brand' => 'provitalia' ] );
$r = upload( $other, $PDF );
t( 'order som inte är niptonline: 404', is_wp_error( $r ) && $r->status() === 404 );
$r = upload( $o, 'inte en pdf' );
t( 'fel filtyp: 422', is_wp_error( $r ) && $r->status() === 422 );
$r = mbp_dl_rest_pdf_upload( new WP_REST_Request( [ 'id' => 200 ], [] ) );
t( 'ingen fil: 400', is_wp_error( $r ) && $r->status() === 400 );
$r = upload( $o, $PDF );
t( 'giltig PDF: ok', ! is_wp_error( $r ) && $r->data['delivery']['pdf']['size'] === strlen( $PDF ), $r instanceof WP_Error ? $r->message : '' );
$files = glob( MBP_DL_DIR . '/*.bin' );
t( 'exakt en krypterad fil på disk, utan klartext', count( $files ) === 1 && strpos( file_get_contents( $files[0] ), '%PDF' ) === false );
t( 'mappen har spärrfiler', file_exists( MBP_DL_DIR . '/.htaccess' ) && file_exists( MBP_DL_DIR . '/index.php' ) );
$purge = strtotime( $o->get_meta( '_mbp_dl_pdf_purge_at' ) );
t( 'raderas senast om 30 dagar', abs( $purge - ( time() + 30 * 86400 ) ) < 5 );
$first_file = basename( $files[0] );
$r = upload( $o, $PDF . "%x\n" );
$files = glob( MBP_DL_DIR . '/*.bin' );
t( 'ny uppladdning ersätter filen (gamla raderas)', count( $files ) === 1 && basename( $files[0] ) !== $first_file );
t( 'orderanteckningen nämner inte kön', ! preg_match( '/flicka|pojke|girl|boy/i', implode( ' ', $o->notes ) ) );

echo "Patientens nedladdning\n";
$o->update_meta_data( '_mbp_dl_pdf_purge_at', gmdate( 'c', time() + 30 * 86400 ) );
$st = mbp_dl_patient_status( $o );
t( 'status: tillgänglig', $st['pdf']['available'] === true && $st['pdf']['locked'] === false );
$r = dl_pdf( 'x', '9001011234' );
t( 'kort/okänd token: 404', is_wp_error( $r ) && $r->status() === 404 );
$r = dl_pdf( str_repeat( 'b', 64 ), '9001011234' );
t( 'fel token: 404', is_wp_error( $r ) && $r->status() === 404 );
$GLOBALS['rate_ok'] = false; $r = dl_pdf( $TOKEN, '9001011234' );
t( 'IP-spärr: 429', is_wp_error( $r ) && $r->status() === 429 ); $GLOBALS['rate_ok'] = true;
foreach ( [ 1, 2, 3, 4 ] as $i ) { $r = dl_pdf( $TOKEN, '9001010000' ); }
t( 'fyra fel: fortfarande 403, inte låst', is_wp_error( $r ) && $r->status() === 403 && ! mbp_dl_is_locked( $o, 'pdf' ) );
$r = dl_pdf( $TOKEN, '9001010000' );
t( 'femte fel: 423 och låst', is_wp_error( $r ) && $r->status() === 423 && mbp_dl_is_locked( $o, 'pdf' ) );
t( 'händelse "delivery_locked" skapad', in_array( '200:delivery_locked', $GLOBALS['events'], true ) );
$r = dl_pdf( $TOKEN, '9001011234' );
t( 'rätt personnummer hjälper inte när låst', is_wp_error( $r ) && $r->status() === 423 && $GLOBALS['sent'] === null );
t( 'status visar låst', mbp_dl_patient_status( $o )['pdf']['locked'] === true );
mbp_dl_rest_unlock( new WP_REST_Request( [ 'id' => 200, 'scope' => 'pdf' ] ) );
t( 'personal kan låsa upp', ! mbp_dl_is_locked( $o, 'pdf' ) );
$r = dl_pdf( $TOKEN, '900101-1234' );
$sent = $GLOBALS['sent'];
t( 'rätt personnummer: PDF levereras byte för byte', $sent && substr( $sent['pdf'], 0, 5 ) === '%PDF-' && strlen( $sent['pdf'] ) === strlen( $PDF ) + 3 );
t( 'som bilaga (attachment), inte inline', $sent && $sent['inline'] === false );
$m = mbp_dl_json( $o->get_meta( '_mbp_dl_pdf' ) );
t( 'första nedladdning registrerad', ! empty( $m['first_download_at'] ) && $m['downloads'] === 1 );
$purge = strtotime( $o->get_meta( '_mbp_dl_pdf_purge_at' ) );
t( 'raderas nu om 7 dagar', abs( $purge - ( time() + 7 * 86400 ) ) < 5 );
dl_pdf( $TOKEN, '9001011234' );
$m = mbp_dl_json( $o->get_meta( '_mbp_dl_pdf' ) );
t( 'andra nedladdning ökar räknaren men flyttar inte raderingen', $m['downloads'] === 2 && strtotime( $o->get_meta( '_mbp_dl_pdf_purge_at' ) ) === $purge );
t( 'felräknaren nollställs vid lyckad nedladdning', (int) $o->get_meta( '_mbp_dl_fails_pdf' ) === 0 );
$GLOBALS['closed'][] = 200; $r = dl_pdf( $TOKEN, '9001011234' );
t( 'avslutat ärende: 404', is_wp_error( $r ) && $r->status() === 404 ); $GLOBALS['closed'] = [];
t( 'inga personnummer i loggarna', ! preg_match( '/\d{10}/', implode( ' ', $GLOBALS['logs'] ) . implode( ' ', $o->notes ) ) );

echo "Radering av PDF\n";
$r = mbp_dl_rest_pdf_delete( new WP_REST_Request( [ 'id' => 200 ] ) );
t( 'personal kan radera', ! is_wp_error( $r ) && $r->data['delivery']['pdf']['purgedAt'] !== null );
t( 'filen är borta från disk', count( glob( MBP_DL_DIR . '/*.bin' ) ) === 0 );
$r = dl_pdf( $TOKEN, '9001011234' );
t( 'efter radering: 410', is_wp_error( $r ) && $r->status() === 410 );
t( 'status: inte tillgänglig', mbp_dl_patient_status( $o )['pdf']['available'] === false );
$r = mbp_dl_rest_pdf_delete( new WP_REST_Request( [ 'id' => 200 ] ) );
t( 'radera igen: 409', is_wp_error( $r ) && $r->status() === 409 );

echo "Reveal: inställning (personal)\n";
reset_world(); $o = mk();
$r = mbp_dl_rest_reveal_set( new WP_REST_Request( [ 'id' => 200, 'sex' => 'girl' ] ) );
t( 'utan bekräftelse: 400', is_wp_error( $r ) && $r->status() === 400 );
$r = mbp_dl_rest_reveal_set( new WP_REST_Request( [ 'id' => 200, 'sex' => 'cat', 'confirmed' => true ] ) );
t( 'ogiltigt värde: 400', is_wp_error( $r ) && $r->status() === 400 );
$nopnr = mk( 210 ); $nopnr->delete_meta_data( '_mbp_pnr_enc' );
$r = rv_set( $nopnr );
t( 'order utan personnummer + personnummerkrav: 409', is_wp_error( $r ) && $r->status() === 409 );
$r = rv_set( $o, [ 'unlockAt' => 'inte ett datum' ] );
t( 'ogiltigt datum: 400', is_wp_error( $r ) && $r->status() === 400 );
$r = rv_set( $o );
t( 'ok', ! is_wp_error( $r ) && $r->data['delivery']['reveal']['isSet'] === true );
t( 'sparat krypterat (ingen klartext på ordern)', ! preg_match( '/girl|boy/', $o->get_meta( '_mbp_rv_enc' ) ) && strlen( $o->get_meta( '_mbp_rv_enc' ) ) > 30 );
t( 'personalvyn innehåller inte könet', ! preg_match( '/girl|boy|flicka|pojke/i', json_encode( mbp_dl_order_view( $o ) ) ) );
t( 'orderanteckningar innehåller inte könet', ! preg_match( '/girl|boy|flicka|pojke/i', implode( ' ', $o->notes ) ) );
$r = mbp_dl_rest_reveal_value( new WP_REST_Request( [ 'id' => 200 ] ) );
t( 'personalens kontroll visar vad som är inställt', ! is_wp_error( $r ) && $r->data['sex'] === 'girl' && $r->data['label'] === 'Flicka' );
t( 'kontrollen loggas', in_array( 'NIPT-REVEAL-KONTROLL:200', $GLOBALS['logs'], true ) );
$r = mbp_dl_rest_reveal_link( new WP_REST_Request( [ 'id' => 210 ] ) );
t( 'länk utan inlagt kön: 409', is_wp_error( $r ) && $r->status() === 409 );

echo "Reveal: länk och patientens sida\n";
$r = rv_link( $o ); $link = $r->data['url']; $rt = token_from( $link );
t( 'länk går till niptonline.se/avslojande/', strpos( $link, 'https://niptonline.se/avslojande/?token=' ) === 0 && strlen( $rt ) === 64 );
t( 'bara hashen sparas', $o->get_meta( '_mbp_rv_token_hash' ) === hash( 'sha256', $rt ) && strpos( json_encode( $o->meta ), $rt ) === false );
t( 'inget mejl skickat som standard', count( $GLOBALS['mails'] ) === 0 && $r->data['mailed'] === false );
$s = rv_status( $rt );
t( 'status: giltig, kräver personnummer, förnamn med', ! is_wp_error( $s ) && $s->data['valid'] && $s->data['requirePnr'] && $s->data['firstName'] === 'Anna' );
t( 'status avslöjar inte könet', ! preg_match( '/girl|boy|flicka|pojke|sex/i', json_encode( $s->data ) ) );
$s = rv_status( str_repeat( 'c', 64 ) );
t( 'fel token: 404', is_wp_error( $s ) && $s->status() === 404 );
$r = rv_link( $o, [ 'sendMail' => true ] ); $rt2 = token_from( $r->data['url'] );
t( 'ny länk gör den gamla ogiltig', is_wp_error( rv_status( $rt ) ) && ! is_wp_error( rv_status( $rt2 ) ) );
t( 'mejl skickat till patienten', count( $GLOBALS['mails'] ) === 1 && $GLOBALS['mails'][0]['to'] === 'pat@example.com' && $r->data['mailed'] );
t( 'mejlet innehåller inte könet', ! preg_match( '/girl|boy|flicka|pojke|tårta|kön/iu', json_encode( $GLOBALS['mails'][0] ) ) );
$rt = $rt2;

echo "Reveal: öppna\n";
$r = rv_open( $rt );
t( 'utan personnummer: 403', is_wp_error( $r ) && $r->status() === 403 );
$r = rv_open( $rt, '9001010000' );
t( 'fel personnummer: 403', is_wp_error( $r ) && $r->status() === 403 );
$r = rv_open( 'x', '9001011234' );
t( 'fel token: 404', is_wp_error( $r ) && $r->status() === 404 );
$r = rv_open( $rt, '9001011234' );
t( 'rätt personnummer: könet levereras', ! is_wp_error( $r ) && $r->data['sex'] === 'girl' );
t( 'svaret får inte cachas', ( $r->headers['Cache-Control'] ?? '' ) === 'no-store' );
$exp = strtotime( $o->get_meta( '_mbp_rv_expires_at' ) );
t( 'giltig i 7 dagar efter första visning', abs( $exp - ( time() + 7 * 86400 ) ) < 5 );
t( 'raderas efter 7 dagar', abs( strtotime( $o->get_meta( '_mbp_rv_purge_at' ) ) - $exp ) < 2 );
$r = rv_open( $rt, '9001011234' );
t( 'kan spelas upp igen', ! is_wp_error( $r ) && $r->data['sex'] === 'girl' );
t( 'andra visningen flyttar inte utgångstiden', strtotime( $o->get_meta( '_mbp_rv_expires_at' ) ) === $exp );
$o->update_meta_data( '_mbp_rv_expires_at', gmdate( 'c', time() - 60 ) );
$r = rv_open( $rt, '9001011234' );
t( 'efter utgång: 410', is_wp_error( $r ) && $r->status() === 410 );
t( 'status säger utgången', rv_status( $rt )->data['expired'] === true );
t( 'kön finns inte i loggar och anteckningar', ! preg_match( '/girl|boy|flicka|pojke/i', implode( ' ', $GLOBALS['logs'] ) . implode( ' ', $o->notes ) ) );

echo "Reveal: datumlås och personnummer av\n";
reset_world(); $o = mk(); rv_set( $o, [ 'unlockAt' => gmdate( 'c', time() + 3600 ) ] ); $rt = token_from( rv_link( $o )->data['url'] );
$s = rv_status( $rt );
t( 'status visar låst + tidpunkt', $s->data['isLocked'] === true && ! empty( $s->data['unlockAt'] ) );
$r = rv_open( $rt, '9001011234' );
t( 'före tidpunkten: 403 med tidpunkt', is_wp_error( $r ) && $r->status() === 403 && ! empty( $r->data['unlockAt'] ) );
t( 'fel personnummer före tidpunkten räknas inte som försök', (int) $o->get_meta( '_mbp_rv_fails' ) === 0 );
$o->update_meta_data( '_mbp_rv_unlock_at', gmdate( 'c', time() - 5 ) );
$r = rv_open( $rt, '9001011234' );
t( 'efter tidpunkten: öppnas', ! is_wp_error( $r ) && $r->data['sex'] === 'girl' );
reset_world(); $o = mk(); rv_set( $o, [ 'sex' => 'boy', 'requirePnr' => false ] ); $rt = token_from( rv_link( $o )->data['url'] );
t( 'status: ingen personnummerkontroll', rv_status( $rt )->data['requirePnr'] === false );
$r = rv_open( $rt );
t( 'utan personnummerkrav öppnas direkt (pojke)', ! is_wp_error( $r ) && $r->data['sex'] === 'boy' );

echo "Reveal: låsning\n";
reset_world(); $o = mk(); rv_set( $o ); $rt = token_from( rv_link( $o )->data['url'] );
for ( $i = 0; $i < 4; $i++ ) $r = rv_open( $rt, '0000000000' );
t( 'fyra fel: inte låst', is_wp_error( $r ) && $r->status() === 403 );
$r = rv_open( $rt, '0000000000' );
t( 'femte fel: låst (423)', is_wp_error( $r ) && $r->status() === 423 );
$r = rv_open( $rt, '9001011234' );
t( 'rätt personnummer hjälper inte när låst', is_wp_error( $r ) && $r->status() === 423 );
t( 'status visar blockerad', rv_status( $rt )->data['blocked'] === true );
$rt = token_from( rv_link( $o )->data['url'] );
t( 'ny länk upphäver låsningen', ! mbp_dl_is_locked( $o, 'rv' ) && ! is_wp_error( rv_open( $rt, '9001011234' ) ) );


echo "Kön-PDF och enkel PDF-sida (läge 'pdf')\n";
reset_world(); $o = mk( 400 );
$SEX = $PDF . "% bara kon\n";
$r = mbp_dl_rest_reveal_set( new WP_REST_Request( [ 'id' => 400, 'mode' => 'pdf' ] ) );
t( 'pdf-läge utan uppladdad kön-PDF: 409', is_wp_error( $r ) && $r->status() === 409 );
$r = sex_upload( new WC_Order( 401, [ '_mbp_brand' => 'provitalia' ] ), $SEX );
t( 'kön-PDF på order som inte är niptonline: 404', is_wp_error( $r ) && $r->status() === 404 );
$r = sex_upload( $o, 'inte pdf' );
t( 'kön-PDF: fel filtyp 422', is_wp_error( $r ) && $r->status() === 422 );
$r = sex_upload( $o, $SEX );
t( 'kön-PDF uppladdad', ! is_wp_error( $r ) && $r->data['delivery']['sexPdf']['size'] === strlen( $SEX ) && $r->data['delivery']['pdf'] === null );
$files = glob( MBP_DL_DIR . '/*.bin' );
t( 'kön-PDF ligger krypterad på disk', count( $files ) === 1 && strpos( file_get_contents( $files[0] ), '%PDF' ) === false );
t( 'kön-PDF och provsvars-PDF har olika nycklar', mbp_dl_decrypt( 'pdf', file_get_contents( $files[0] ) ) === false && mbp_dl_decrypt( 'sexpdf', file_get_contents( $files[0] ) ) === $SEX );
t( 'kön-PDF raderas senast om 30 dagar', abs( strtotime( $o->get_meta( '_mbp_dl_sex_purge_at' ) ) - ( time() + 30 * 86400 ) ) < 5 );
upload( $o, $PDF );
t( 'provsvars-PDF och kön-PDF kan ligga samtidigt', count( glob( MBP_DL_DIR . '/*.bin' ) ) === 2 && mbp_dl_patient_status( $o )['pdf']['available'] );
t( 'patientens vanliga status avslöjar inget om kön-PDF', ! preg_match( '/sex|kön/i', json_encode( mbp_dl_patient_status( $o ) ) ) );
$r = mbp_dl_rest_reveal_set( new WP_REST_Request( [ 'id' => 400, 'mode' => 'pdf', 'unlockAt' => gmdate( 'c', time() - 5 ) ] ) );
t( 'pdf-läge sparas utan kön och utan bekräftelsefråga', ! is_wp_error( $r ) && $r->data['delivery']['reveal']['mode'] === 'pdf' && $r->data['delivery']['reveal']['isSet'] === true );
t( 'inget kön som text lagras i pdf-läget', $o->get_meta( '_mbp_rv_enc' ) === '' );
$r = mbp_dl_rest_reveal_value( new WP_REST_Request( [ 'id' => 400 ] ) );
t( 'kontroll av kön-text ger 404 i pdf-läget', is_wp_error( $r ) && $r->status() === 404 );
$r = rv_link( $o, [ 'sendMail' => true ] ); $pt = token_from( $r->data['url'] );
t( 'länk skapad och mejlad', ! is_wp_error( $r ) && count( $GLOBALS['mails'] ) === 1 );
t( 'mejlet nämner det stora ögonblicket men inget om kön', strpos( json_encode( $GLOBALS['mails'][0], JSON_UNESCAPED_UNICODE ), 'stora ögonblick' ) !== false && ! preg_match( '/flicka|pojke|girl|boy|kön|tårta/iu', json_encode( $GLOBALS['mails'][0], JSON_UNESCAPED_UNICODE ) ) );
$s = rv_status( $pt );
t( 'status säger läge pdf', ! is_wp_error( $s ) && $s->data['mode'] === 'pdf' );
$r = rv_open( $pt, '9001011234' );
t( 'tårt-endpointen vägrar en pdf-länk (404)', is_wp_error( $r ) && $r->status() === 404 );
$r = rv_pdf( $pt );
t( 'utan personnummer: 403', is_wp_error( $r ) && $r->status() === 403 && $GLOBALS['sent'] === null );
$r = rv_pdf( $pt, '9001010000' );
t( 'fel personnummer: 403', is_wp_error( $r ) && $r->status() === 403 );
$r = rv_pdf( 'x', '9001011234' );
t( 'fel token: 404', is_wp_error( $r ) && $r->status() === 404 );
$r = rv_pdf( $pt, '900101-1234' );
$sent = $GLOBALS['sent'];
t( 'rätt personnummer: kön-PDF levereras byte för byte som bilaga', $sent && $sent['pdf'] === $SEX && $sent['inline'] === false && strpos( $sent['filename'], 'information-400' ) === 0 );
t( 'filnamnet avslöjar inget', ! preg_match( '/kon|kön|sex|flicka|pojke/i', $sent['filename'] ) );
$exp = strtotime( $o->get_meta( '_mbp_rv_expires_at' ) );
t( 'giltig 7 dagar efter första nedladdning', abs( $exp - ( time() + 7 * 86400 ) ) < 5 );
$m = mbp_dl_json( $o->get_meta( '_mbp_dl_sex' ) );
t( 'nedladdningen räknas', $m['downloads'] === 1 && ! empty( $m['first_download_at'] ) );
$r = rv_pdf( $pt, '9001011234' );
t( 'kan hämtas igen inom veckan', $GLOBALS['sent'] && $GLOBALS['sent']['pdf'] === $SEX );
t( 'andra nedladdningen flyttar inte utgångstiden', strtotime( $o->get_meta( '_mbp_rv_expires_at' ) ) === $exp );
t( 'orderanteckningarna nämner inte kön', ! preg_match( '/flicka|pojke|girl|boy/i', implode( ' ', $o->notes ) ) );
for ( $i = 0; $i < 5; $i++ ) $r = rv_pdf( $pt, '0000000000' );
t( 'fem fel låser pdf-sidan (423)', is_wp_error( $r ) && $r->status() === 423 && mbp_dl_is_locked( $o, 'rv' ) );
$r = rv_pdf( $pt, '9001011234' );
t( 'rätt personnummer hjälper inte när låst', is_wp_error( $r ) && $r->status() === 423 && $GLOBALS['sent'] === null );
mbp_dl_rest_unlock( new WP_REST_Request( [ 'id' => 400, 'scope' => 'rv' ] ) );
t( 'personal kan låsa upp', ! is_wp_error( rv_pdf( $pt, '9001011234' ) ) && $GLOBALS['sent'] !== null );

echo "Kön-PDF: datumlås, utgång och radering\n";
reset_world(); $o = mk( 410 ); sex_upload( $o, $SEX );
mbp_dl_rest_reveal_set( new WP_REST_Request( [ 'id' => 410, 'mode' => 'pdf', 'unlockAt' => gmdate( 'c', time() + 3600 ) ] ) );
$pt = token_from( rv_link( $o )->data['url'] );
$r = rv_pdf( $pt, '9001011234' );
t( 'före datumlåset: 403 med tidpunkt, ingen fil', is_wp_error( $r ) && $r->status() === 403 && ! empty( $r->data['unlockAt'] ) && $GLOBALS['sent'] === null );
$o->update_meta_data( '_mbp_rv_unlock_at', gmdate( 'c', time() - 5 ) );
rv_pdf( $pt, '9001011234' );
t( 'efter datumlåset levereras filen', $GLOBALS['sent'] !== null );
$o->update_meta_data( '_mbp_rv_expires_at', gmdate( 'c', time() - 60 ) );
$r = rv_pdf( $pt, '9001011234' );
t( 'efter utgång: 410', is_wp_error( $r ) && $r->status() === 410 );
$o->update_meta_data( '_mbp_rv_purge_at', gmdate( 'c', time() - 10 ) );
t( 'cron raderar reveal och kön-PDF-filen', mbp_dl_run_cleanup() >= 1 && count( glob( MBP_DL_DIR . '/*.bin' ) ) === 0 && $o->get_meta( '_mbp_rv_token_hash' ) === '' );
t( 'kön-PDF markerad raderad', mbp_dl_order_view( $o )['sexPdf']['purgedAt'] !== null );

reset_world(); $o = mk( 411 ); sex_upload( $o, $SEX );
mbp_dl_rest_reveal_set( new WP_REST_Request( [ 'id' => 411, 'mode' => 'pdf' ] ) ); $pt = token_from( rv_link( $o )->data['url'] );
$r = mbp_dl_rest_pdf_delete( new WP_REST_Request( [ 'id' => 411 ] ), 'sex' );
t( 'personal kan radera kön-PDF:en', ! is_wp_error( $r ) && count( glob( MBP_DL_DIR . '/*.bin' ) ) === 0 );
t( 'då är länken ogiltig (inget att visa)', is_wp_error( rv_status( $pt ) ) );

reset_world(); $o = mk( 412 ); sex_upload( $o, $SEX );
mbp_dl_rest_reveal_set( new WP_REST_Request( [ 'id' => 412, 'mode' => 'pdf' ] ) ); rv_link( $o );
$r = mbp_dl_rest_reveal_delete( new WP_REST_Request( [ 'id' => 412 ] ) );
t( 'radera reveal tar även bort kön-PDF:en och länken', ! is_wp_error( $r ) && count( glob( MBP_DL_DIR . '/*.bin' ) ) === 0 && $o->get_meta( '_mbp_rv_token_hash' ) === '' );

reset_world(); $o = mk( 413 ); rv_set( $o ); $at = token_from( rv_link( $o )->data['url'] );
$r = rv_pdf( $at, '9001011234' );
t( 'tårt-länk vägras av pdf-endpointen (404)', is_wp_error( $r ) && $r->status() === 404 );
sex_upload( $o, $SEX ); mbp_dl_rest_reveal_set( new WP_REST_Request( [ 'id' => 413, 'mode' => 'pdf' ] ) );
t( 'text + PDF ger läget valsida (choice) med båda alternativen', mbp_dl_rv_mode( $o ) === 'choice' && mbp_dl_order_view( $o )['reveal']['hasText'] && mbp_dl_order_view( $o )['reveal']['hasPdf'] );



echo "Det stora ögonblicket: valsida och delbar länk\n";
reset_world(); $o = mk( 600 ); sex_upload( $o, $SEX ); rv_set( $o );
$main = token_from( rv_link( $o )->data['url'] );
$s = rv_status( $main );
t( 'status: personal-länk med båda alternativen', ! is_wp_error( $s ) && $s->data['kind'] === 'main' && $s->data['options'] === [ 'pdf' => true, 'moment' => true ] && $s->data['mode'] === 'choice' );
t( 'status avslöjar inget om kön', ! preg_match( '/girl|boy|flicka|pojke/i', json_encode( $s->data ) ) );
$r = rv_pdf( $main, '9001011234' );
t( 'valsidan: kön-PDF kan hämtas', $GLOBALS['sent'] && $GLOBALS['sent']['pdf'] === $SEX );
$r = rv_open( $main, '9001011234' );
t( 'valsidan: patienten kan öppna avslöjandet själv', ! is_wp_error( $r ) && $r->data['sex'] === 'girl' );

$r = rv_share( $main );
t( 'dela utan personnummer: 403', is_wp_error( $r ) && $r->status() === 403 && ! $o->get_meta( '_mbp_rv_share_hash' ) );
$r = rv_share( 'x', '9001011234' );
t( 'dela med fel token: 404', is_wp_error( $r ) && $r->status() === 404 );
$r = rv_share( $main, '9001011234' ); $share_url = $r->data['url']; $share = token_from( $share_url );
t( 'dela med personnummer: länk skapas', ! is_wp_error( $r ) && strpos( $share_url, 'https://niptonline.se/avslojande/?token=' ) === 0 && strlen( $share ) === 64 );
t( 'svaret innehåller bara länk och utgångstid, inget kön', array_keys( $r->data ) === [ 'url', 'expiresAt' ] && ! preg_match( '/girl|boy|flicka|pojke/i', json_encode( $r->data ) ) );
t( 'bara hashen och en krypterad kopia sparas', $o->get_meta( '_mbp_rv_share_hash' ) === hash( 'sha256', $share ) && strpos( json_encode( $o->meta ), $share ) === false );
t( 'delad länk gäller 7 dagar från skapandet', abs( strtotime( $o->get_meta( '_mbp_rv_share_expires_at' ) ) - ( time() + 7 * 86400 ) ) < 5 );
t( 'innehållet raderas inte före den delade länken gått ut (+1 dygn)', strtotime( $o->get_meta( '_mbp_rv_purge_at' ) ) >= strtotime( $o->get_meta( '_mbp_rv_share_expires_at' ) ) + 86400 - 2 );
$r2 = rv_share( $main, '9001011234' );
t( 'dela igen ger samma länk (kan visas igen)', ! is_wp_error( $r2 ) && $r2->data['url'] === $share_url );
t( 'ingen kön eller personnummer i orderanteckningar/loggar', ! preg_match( '/flicka|pojke|girl|boy|\d{10}/i', implode( ' ', $o->notes ) . implode( ' ', $GLOBALS['logs'] ) ) );

$ss = rv_status( $share );
t( 'delad länk: status utan namn, personnummer och datumlås', ! is_wp_error( $ss ) && $ss->data['kind'] === 'share' && $ss->data['requirePnr'] === false && $ss->data['firstName'] === '' && $ss->data['unlockAt'] === null && $ss->data['options'] === [ 'pdf' => false, 'moment' => true ] );
t( 'delad länk: status avslöjar inget om kön', ! preg_match( '/girl|boy|flicka|pojke/i', json_encode( $ss->data ) ) );
$r = rv_open( $share );
t( 'delad länk: öppnas utan personnummer', ! is_wp_error( $r ) && $r->data['sex'] === 'girl' && ( $r->headers['Cache-Control'] ?? '' ) === 'no-store' );
t( 'delad länk: öppning räknas', (int) $o->get_meta( '_mbp_rv_share_opens' ) === 1 && $o->get_meta( '_mbp_rv_share_first_at' ) !== '' );
$exp_main = $o->get_meta( '_mbp_rv_expires_at' );
rv_open( $share );
t( 'delad länk: ändrar inte personal-länkens utgång', $o->get_meta( '_mbp_rv_expires_at' ) === $exp_main );
$r = rv_pdf( $share );
t( 'delad länk: kan inte hämta kön-PDF (404)', is_wp_error( $r ) && $r->status() === 404 );
$r = rv_share( $share, '9001011234' );
t( 'delad länk: kan inte skapa en ny delad länk (404)', is_wp_error( $r ) && $r->status() === 404 );
for ( $i = 0; $i < 5; $i++ ) rv_open( $main, '0000000000' );
t( 'personal-länken låst efter fem fel', mbp_dl_is_locked( $o, 'rv' ) );
t( 'delad länk fungerar fortfarande när personal-länken är låst', ! is_wp_error( rv_open( $share ) ) );
mbp_dl_rest_unlock( new WP_REST_Request( [ 'id' => 600, 'scope' => 'rv' ] ) );

$r = rv_share( $main, '9001011234', true ); $new = token_from( $r->data['url'] );
t( 'ny delad länk byter ut den gamla', $new !== $share && is_wp_error( rv_status( $share ) ) && ! is_wp_error( rv_status( $new ) ) );
$o->update_meta_data( '_mbp_rv_share_expires_at', gmdate( 'c', time() - 60 ) );
$r = rv_open( $new );
t( 'delad länk efter 7 dagar: 410', is_wp_error( $r ) && $r->status() === 410 );
t( 'status säger utgången', rv_status( $new )->data['expired'] === true );
$o->update_meta_data( '_mbp_rv_expires_at', gmdate( 'c', time() - 60 ) );
$r = rv_open( $main, '9001011234' );
t( 'personal-länken utgången: 410', is_wp_error( $r ) && $r->status() === 410 );
$r = rv_share( $main, '9001011234' );
t( 'kan inte skapa delad länk när personal-länken gått ut', is_wp_error( $r ) && $r->status() === 410 );

reset_world(); $o = mk( 601 ); sex_upload( $o, $SEX ); mbp_dl_rest_reveal_set( new WP_REST_Request( [ 'id' => 601 ] ) );
$pm = token_from( rv_link( $o )->data['url'] );
t( 'bara kön-PDF: status visar bara filen', rv_status( $pm )->data['options'] === [ 'pdf' => true, 'moment' => false ] && rv_status( $pm )->data['mode'] === 'pdf' );
$r = rv_share( $pm, '9001011234' );
t( 'bara kön-PDF: delning ger 404 (inget digitalt avslöjande finns)', is_wp_error( $r ) && $r->status() === 404 );
$r = rv_open( $pm, '9001011234' );
t( 'bara kön-PDF: digitalt avslöjande ger 404', is_wp_error( $r ) && $r->status() === 404 );

reset_world(); $o = mk( 602 ); rv_set( $o ); $tm = token_from( rv_link( $o )->data['url'] );
t( 'bara kön som text: status visar bara avslöjandet', rv_status( $tm )->data['options'] === [ 'pdf' => false, 'moment' => true ] && rv_status( $tm )->data['mode'] === 'animation' );
$r = rv_pdf( $tm, '9001011234' );
t( 'bara kön som text: kön-PDF ger 404', is_wp_error( $r ) && $r->status() === 404 );
$sh = token_from( rv_share( $tm, '9001011234' )->data['url'] );
rv_set( $o, [ 'sex' => 'boy' ] );
t( 'nytt kön gör den tidigare delade länken ogiltig', is_wp_error( rv_status( $sh ) ) && $o->get_meta( '_mbp_rv_share_hash' ) === '' );
$r = mbp_dl_rest_reveal_set( new WP_REST_Request( [ 'id' => 602 ] ) );
t( 'ny inställning utan kön behåller det befintliga', ! is_wp_error( $r ) && mbp_dl_reveal_read( $o ) === 'boy' );
$r = mbp_dl_rest_reveal_set( new WP_REST_Request( [ 'id' => 603 ] ) );
t( 'order som inte finns: 404', is_wp_error( $r ) && $r->status() === 404 );
$empty = mk( 604 ); $r = mbp_dl_rest_reveal_set( new WP_REST_Request( [ 'id' => 604 ] ) );
t( 'varken kön eller PDF: 409', is_wp_error( $r ) && $r->status() === 409 );

reset_world(); $o = mk( 605 ); sex_upload( $o, $SEX ); rv_set( $o ); $m5 = token_from( rv_link( $o )->data['url'] ); $sh5 = token_from( rv_share( $m5, '9001011234' )->data['url'] );
$o->update_meta_data( '_mbp_rv_purge_at', gmdate( 'c', time() - 10 ) );
mbp_dl_run_cleanup();
t( 'cron raderar allt: kön, kön-PDF och båda länkarna', is_wp_error( rv_status( $m5 ) ) && is_wp_error( rv_status( $sh5 ) ) && count( glob( MBP_DL_DIR . '/*.bin' ) ) === 0 && $o->get_meta( '_mbp_rv_share_hash' ) === '' );

echo "Avisera patienten (mejl att provsvaret finns)\n";
reset_world(); $o = mk( 500 );
$r = mbp_dl_rest_notify( new WP_REST_Request( [ 'id' => 500 ] ) );
t( 'utan uppladdad PDF: 409 och inget mejl', is_wp_error( $r ) && $r->status() === 409 && count( $GLOBALS['mails'] ) === 0 );
upload( $o, $PDF );
$r = mbp_dl_rest_notify( new WP_REST_Request( [ 'id' => 501 ] ) );
t( 'order som inte finns: 404', is_wp_error( $r ) && $r->status() === 404 );
$GLOBALS['closed'][] = 500; $r = mbp_dl_rest_notify( new WP_REST_Request( [ 'id' => 500 ] ) );
t( 'avslutat ärende: 409', is_wp_error( $r ) && $r->status() === 409 && count( $GLOBALS['mails'] ) === 0 ); $GLOBALS['closed'] = [];
$o->f['email'] = ''; $r = mbp_dl_rest_notify( new WP_REST_Request( [ 'id' => 500 ] ) );
t( 'utan e-postadress: 400', is_wp_error( $r ) && $r->status() === 400 ); $o->f['email'] = 'pat@example.com';
$r = mbp_dl_rest_notify( new WP_REST_Request( [ 'id' => 500 ] ) );
t( 'mejlet skickas', ! is_wp_error( $r ) && count( $GLOBALS['mails'] ) === 1 && $GLOBALS['mails'][0]['to'] === 'pat@example.com' );
t( 'ny processlänk skapas när ingen går att återskapa', $r->data['newLink'] === true && strpos( $GLOBALS['mails'][0]['bu'], '/nipt-process/?token=' ) !== false );
t( 'mejlet innehåller inget om kön', ! preg_match( '/flicka|pojke|girl|boy|kön|tårta/iu', json_encode( $GLOBALS['mails'][0], JSON_UNESCAPED_UNICODE ) ) );
t( 'markerat som aviserat i personalvyn', $r->data['delivery']['pdf']['notifiedAt'] !== null );
t( 'orderanteckningen nämner inte kön', ! preg_match( '/flicka|pojke|girl|boy/i', implode( ' ', $o->notes ) ) );
$r = mbp_dl_rest_notify( new WP_REST_Request( [ 'id' => 500 ] ) );
t( 'andra gången används den befintliga länken (ingen ny skapas)', ! is_wp_error( $r ) && $r->data['newLink'] === false && $GLOBALS['mails'][1]['bu'] === $GLOBALS['mails'][0]['bu'] );
upload( $o, $PDF . "%ny\n" );
t( 'ny fil nollställer "aviserad"', mbp_dl_order_view( $o )['pdf']['notifiedAt'] === null );

echo "Automatisk radering\n";
reset_world(); $o = mk( 300 ); upload( $o, $PDF ); rv_set( $o ); rv_link( $o );
$o2 = mk( 301 ); upload( $o2, $PDF ); rv_set( $o2 ); rv_link( $o2 );
t( 'inget raderas i förtid', mbp_dl_run_cleanup() === 0 && count( glob( MBP_DL_DIR . '/*.bin' ) ) === 2 );
$o->update_meta_data( '_mbp_dl_pdf_purge_at', gmdate( 'c', time() - 10 ) );
$o->update_meta_data( '_mbp_rv_purge_at', gmdate( 'c', time() - 10 ) );
t( 'utgången order rensas (PDF + kön)', mbp_dl_run_cleanup() === 2 );
t( 'bara den utgångna ordern berördes', count( glob( MBP_DL_DIR . '/*.bin' ) ) === 1 && $o2->get_meta( '_mbp_rv_enc' ) !== '' && $o->get_meta( '_mbp_rv_enc' ) === '' && $o->get_meta( '_mbp_rv_token_hash' ) === '' );
t( 'raderad reveal-länk fungerar inte längre', is_wp_error( rv_status( str_repeat( 'a', 64 ) ) ) );
t( 'kör man igen händer inget', mbp_dl_run_cleanup() === 0 );

echo "Allmänremiss (eget fack, eget lås, eget mejl)\n";
function remiss_upload( WC_Order $o, string $bytes ) {
    $tmp = tempnam( sys_get_temp_dir(), 'dlrm' ); file_put_contents( $tmp, $bytes );
    $r = mbp_dl_rest_remiss_upload( new WP_REST_Request( [ 'id' => $o->get_id() ], [ 'file' => [ 'tmp_name' => $tmp, 'error' => 0, 'size' => strlen( $bytes ), 'name' => 'r.pdf' ] ] ) );
    @unlink( $tmp ); return $r;
}
function dl_remiss( $token, $pnr ) { $GLOBALS['sent'] = null; return mbp_dl_rest_patient_remiss( new WP_REST_Request( [], [], [ 'token' => $token, 'pnr' => $pnr ] ) ); }
reset_world(); $o = mk( 600 ); $other = new WC_Order( 601, [ '_mbp_brand' => 'provitalia' ] );
$r = remiss_upload( $other, $PDF );
t( 'remiss: order som inte är niptonline: 404', is_wp_error( $r ) && $r->status() === 404 );
$r = remiss_upload( $o, 'inte en pdf' );
t( 'remiss: fel filtyp: 422', is_wp_error( $r ) && $r->status() === 422 );
$r = remiss_upload( $o, $PDF );
t( 'remiss: giltig PDF godkänns', ! is_wp_error( $r ) && $r->data['delivery']['remiss']['size'] === strlen( $PDF ), $r instanceof WP_Error ? $r->message : '' );
t( 'remiss: provsvars-PDF:en och kön-PDF:en berörs inte', $r->data['delivery']['pdf'] === null && $r->data['delivery']['sexPdf'] === null );
$files = glob( MBP_DL_DIR . '/*.bin' );
t( 'remiss: en krypterad fil på disk utan klartext', count( $files ) === 1 && strpos( file_get_contents( $files[0] ), '%PDF' ) === false );
t( 'remiss: egen krypteringsnyckel (provsvarsfacket kan inte läsa den)', mbp_dl_decrypt( 'pdf', file_get_contents( $files[0] ) ) === false && mbp_dl_decrypt( 'remisspdf', file_get_contents( $files[0] ) ) === $PDF );
t( 'remiss: raderas senast om 30 dagar', abs( strtotime( $o->get_meta( '_mbp_dl_remiss_purge_at' ) ) - ( time() + 30 * 86400 ) ) < 5 );
t( 'remiss: anteckning och logg utan personnummer', ! preg_match( '/\d{10}/', implode( ' ', $o->notes ) . implode( ' ', $GLOBALS['logs'] ) ) && in_array( 'NIPT-LEVERANS-REMISS-UPPLADDAD:600', $GLOBALS['logs'], true ) );
$st = mbp_dl_patient_status( $o );
t( 'remiss: patientstatus visar remiss men inget provsvar', $st['remiss']['available'] === true && $st['pdf']['available'] === false );
// Hämtning
$GLOBALS['sent'] = null; $r = mbp_dl_rest_remiss_view( new WP_REST_Request( [ 'id' => 600 ] ) );
t( 'remiss: personalens visning är inline med remissnamn', $GLOBALS['sent'] && $GLOBALS['sent']['inline'] === true && strpos( $GLOBALS['sent']['filename'], 'allmanremiss-600' ) === 0 );
$r = dl_remiss( 'x', '9001011234' );
t( 'remiss: okänd token: 404', is_wp_error( $r ) && $r->status() === 404 );
foreach ( [ 1, 2, 3, 4 ] as $i ) $r = dl_remiss( $TOKEN, '9001010000' );
t( 'remiss: fyra fel: 403, inte låst', is_wp_error( $r ) && $r->status() === 403 && ! mbp_dl_is_locked( $o, 'remiss' ) );
$r = dl_remiss( $TOKEN, '9001010000' );
t( 'remiss: femte fel: 423 och låst', is_wp_error( $r ) && $r->status() === 423 && mbp_dl_is_locked( $o, 'remiss' ) );
t( 'remiss: låset gäller bara remissen, inte provsvar eller reveal', ! mbp_dl_is_locked( $o, 'pdf' ) && ! mbp_dl_is_locked( $o, 'rv' ) );
t( 'remiss: lås syns i status och personalvy', mbp_dl_patient_status( $o )['remiss']['locked'] === true && mbp_dl_order_view( $o )['remiss']['locked'] === true && mbp_dl_order_view( $o )['pdf'] === null );
$r = dl_remiss( $TOKEN, '9001011234' );
t( 'remiss: rätt personnummer hjälper inte när låst', is_wp_error( $r ) && $r->status() === 423 && $GLOBALS['sent'] === null );
mbp_dl_rest_unlock( new WP_REST_Request( [ 'id' => 600, 'scope' => 'remiss' ] ) );
t( 'remiss: personal kan låsa upp', ! mbp_dl_is_locked( $o, 'remiss' ) );
$r = dl_remiss( $TOKEN, '900101-1234' ); $sent = $GLOBALS['sent'];
t( 'remiss: rätt personnummer levererar PDF som bilaga med remissnamn', $sent && $sent['pdf'] === $PDF && $sent['inline'] === false && $sent['filename'] === 'remiss-600.pdf' );
$m = mbp_dl_json( $o->get_meta( '_mbp_dl_remiss' ) );
t( 'remiss: första nedladdning registrerad, raderas om 7 dagar', $m['downloads'] === 1 && abs( strtotime( $o->get_meta( '_mbp_dl_remiss_purge_at' ) ) - ( time() + 7 * 86400 ) ) < 5 );
t( 'remiss: loggen heter REMISS-NEDLADDAD', in_array( 'NIPT-LEVERANS-REMISS-NEDLADDAD:600', $GLOBALS['logs'], true ) );
t( 'remiss: provsvarsfacket påverkades inte av nedladdningen', $o->get_meta( '_mbp_dl_pdf' ) === '' && $o->get_meta( '_mbp_dl_pdf_purge_at' ) === '' );
$GLOBALS['closed'][] = 600; $r = dl_remiss( $TOKEN, '9001011234' );
t( 'remiss: avslutat ärende: 404', is_wp_error( $r ) && $r->status() === 404 ); $GLOBALS['closed'] = [];
// Provsvars-PDF och remiss samtidigt
upload( $o, $PDF . "%p\n" );
$r = dl_pdf( $TOKEN, '9001011234' );
t( 'remiss: provsvars-PDF och remiss kan finnas samtidigt, var sin fil', $GLOBALS['sent'] && strlen( $GLOBALS['sent']['pdf'] ) === strlen( $PDF ) + 3 && count( glob( MBP_DL_DIR . '/*.bin' ) ) === 2 );
$r = dl_remiss( $TOKEN, '9001011234' );
t( 'remiss: och remissen ger fortfarande sin egen fil', $GLOBALS['sent'] && $GLOBALS['sent']['pdf'] === $PDF );
// Mejl
$GLOBALS['mails'] = []; $o->f['email'] = 'pat@example.com';
$r = mbp_dl_rest_remiss_notify( new WP_REST_Request( [ 'id' => 600 ] ) );
t( 'remiss: mejlet skickas med remisstext och processlänk', ! is_wp_error( $r ) && count( $GLOBALS['mails'] ) === 1 && $GLOBALS['mails'][0]['h'] === 'Din remiss finns nu' && strpos( $GLOBALS['mails'][0]['bu'], '/nipt-process/?token=' ) !== false );
t( 'remiss: mejlet säger inget om provsvar', stripos( json_encode( $GLOBALS['mails'][0], JSON_UNESCAPED_UNICODE ), 'provsvar' ) === false );
t( 'remiss: markerat som aviserat bara för remissen', $r->data['delivery']['remiss']['notifiedAt'] !== null && $r->data['delivery']['pdf']['notifiedAt'] === null );
t( 'remiss: logg för avisering', in_array( 'NIPT-LEVERANS-REMISS-AVISERING:600', $GLOBALS['logs'], true ) );
upload( $o, $PDF . "%q\n" );
t( 'remiss: ny provsvars-PDF nollställer inte remissens aviserad-status', mbp_dl_order_view( $o )['remiss']['notifiedAt'] !== null );
remiss_upload( $o, $PDF . "%ny\n" );
t( 'remiss: ny remissfil nollställer "aviserad" och ersätter filen', mbp_dl_order_view( $o )['remiss']['notifiedAt'] === null && count( glob( MBP_DL_DIR . '/*.bin' ) ) === 2 );
$e = mk( 602 ); $e->f['email'] = 'pat@example.com';
$r = mbp_dl_rest_remiss_notify( new WP_REST_Request( [ 'id' => 602 ] ) );
t( 'remiss: mejla utan uppladdad remiss: 409', is_wp_error( $r ) && $r->status() === 409 );
// Radering
$r = mbp_dl_rest_remiss_delete( new WP_REST_Request( [ 'id' => 600 ] ) );
t( 'remiss: personal kan radera, filen försvinner, provsvaret finns kvar', ! is_wp_error( $r ) && $r->data['delivery']['remiss']['purgedAt'] !== null && $r->data['delivery']['pdf']['purgedAt'] === null && count( glob( MBP_DL_DIR . '/*.bin' ) ) === 1 );
$r = dl_remiss( $TOKEN, '9001011234' );
t( 'remiss: efter radering: 410', is_wp_error( $r ) && $r->status() === 410 );
$r = mbp_dl_rest_remiss_delete( new WP_REST_Request( [ 'id' => 600 ] ) );
t( 'remiss: radera igen: 409', is_wp_error( $r ) && $r->status() === 409 );
// Automatisk radering
reset_world(); $o = mk( 610 ); $o2 = mk( 611 ); remiss_upload( $o, $PDF ); remiss_upload( $o2, $PDF );
t( 'remiss: inget raderas i förtid', mbp_dl_run_cleanup() === 0 && count( glob( MBP_DL_DIR . '/*.bin' ) ) === 2 );
$o->update_meta_data( '_mbp_dl_remiss_purge_at', gmdate( 'c', time() - 10 ) );
t( 'remiss: utgången remiss rensas av cron, bara den', mbp_dl_run_cleanup() === 1 && count( glob( MBP_DL_DIR . '/*.bin' ) ) === 1 && mbp_dl_order_view( $o )['remiss']['purgedAt'] !== null && mbp_dl_order_view( $o2 )['remiss']['purgedAt'] === null );

echo "\n$pass ok, $fail fel\n";
function rrmdir( $d ) { foreach ( glob( $d . '/{,.}*', GLOB_BRACE ) ?: [] as $f ) { if ( in_array( basename( $f ), [ '.', '..' ] ) ) continue; is_dir( $f ) ? rrmdir( $f ) : @unlink( $f ); } @rmdir( $d ); }
rrmdir( $TMP );
exit( $fail ? 1 : 0 );

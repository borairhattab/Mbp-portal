<?php
/* PHP-tester för Vivi Care-journalföringen (utan WordPress, databas och nätverk):
 *   php tests/vivi/test_vivi.php <sökväg till wordpress-plugin/mbp-portal-api>
 * Körs på servern (datorn saknar PHP), se tools/run-php-tests.sh. Inga anrop mot Vivi Care. */
define( 'ABSPATH', '/fake/wp/' );
define( 'DAY_IN_SECONDS', 86400 ); define( 'MINUTE_IN_SECONDS', 60 );
$plugin_dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );

$GLOBALS['routes'] = []; $GLOBALS['opt'] = []; $GLOBALS['trans'] = []; $GLOBALS['logs'] = []; $GLOBALS['http'] = []; $GLOBALS['user'] = null; $GLOBALS['cur_order'] = null; $GLOBALS['fake'] = null;
function register_rest_route( $ns, $route, $args ) { $GLOBALS['routes'][ $route ] = $args; }
function wp_date( $f, $ts = null ) { return gmdate( $f, $ts ?? time() ); }
function get_option( $k, $d = false ) { return $GLOBALS['opt'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['opt'][ $k ] = $v; return true; }
function get_transient( $k ) { return $GLOBALS['trans'][ $k ] ?? false; }
function set_transient( $k, $v, $t = 0 ) { $GLOBALS['trans'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['trans'][ $k ] ); return true; }
function apply_filters( $tag, $val, ...$args ) { if ( $tag === 'mbp_vivi_http' && $GLOBALS['fake'] ) { $GLOBALS['http'][] = $args; return ( $GLOBALS['fake'] )( ...$args ); } return $val; }
function wp_json_encode( $v ) { return json_encode( $v, JSON_UNESCAPED_UNICODE ); }
function wp_remote_request() { throw new Exception( 'Nätverksanrop i test!' ); }
function rest_ensure_response( $v ) { return $v; }
function rest_sanitize_boolean( $v ) { return in_array( $v, [ true, 1, '1', 'true', 'yes' ], true ); }
function sanitize_textarea_field( $v ) { return trim( strip_tags( (string) $v ) ); }
function wp_unslash( $v ) { return $v; }
function current_time( $t ) { return '2026-12-14 09:00:00'; }
function mbp_portal_get_current_user() { return $GLOBALS['user']; }
function mbp_portal_encrypt_hd( $s ) { return 'ENC:' . base64_encode( $s ); }
function mbp_portal_decrypt_hd( $s ) { return str_starts_with( $s, 'ENC:' ) ? base64_decode( substr( $s, 4 ) ) : null; }
function mbp_portal_decrypt_pnr( $s ) { return str_starts_with( $s, 'PNR:' ) ? substr( $s, 4 ) : null; }
function mbp_portal_write_extended_log( $a, $id, $u ) { $GLOBALS['logs'][] = $a; }
function mbp_dl_is_niptonline( $o ) { return $o instanceof WC_Order; }
function wc_get_order( $id ) { return $GLOBALS['cur_order']; }
function mbp_tel_normalize( $p, $f = false ) { return $p === '' ? null : '+46' . ltrim( preg_replace( '/\D/', '', $p ), '0' ); }
class WP_Error { public $c; public $m; public $d; function __construct( $c = '', $m = '', $d = [] ) { $this->c = $c; $this->m = $m; $this->d = $d; } function get_error_message() { return $this->m; } function get_error_code() { return $this->c; } function get_error_data() { return $this->d; } }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
class WP_REST_Response {}
class WP_REST_Request implements ArrayAccess { public array $p = [];
    function __construct( array $p = [] ) { $this->p = $p; }
    function get_param( $k ) { return $this->p[ $k ] ?? null; }
    function offsetExists( $o ): bool { return isset( $this->p[ $o ] ); } function offsetGet( $o ): mixed { return $this->p[ $o ] ?? null; }
    function offsetSet( $o, $v ): void { $this->p[ $o ] = $v; } function offsetUnset( $o ): void { unset( $this->p[ $o ] ); } }
class WC_Order { public array $m = []; public array $notes = [];
    function get_meta( $k ) { return $this->m[ $k ] ?? ''; } function update_meta_data( $k, $v ) { $this->m[ $k ] = $v; } function save() {}
    function get_id() { return 77; } function add_order_note( $n, $c = false ) { $this->notes[] = $n; }
    function get_billing_first_name() { return 'Anna'; } function get_billing_last_name() { return 'Svensson'; }
    function get_billing_email() { return 'anna@example.se'; } function get_billing_phone() { return '0701234567'; } }

$n = 0; $f = 0;
function t( string $name, $got, $want ): void {
    global $n, $f; $n++;
    if ( $got !== $want ) { $f++; echo "FEL $name\n  fick   " . json_encode( $got, JSON_UNESCAPED_UNICODE ) . "\n  väntade " . json_encode( $want, JSON_UNESCAPED_UNICODE ) . "\n"; }
    else echo "  ok $name\n";
}

require $plugin_dir . '/includes/hd-schema.php';
require $plugin_dir . '/includes/vivi-care.php';

$TENANT = '11111111-2222-3333-4444-555555555555';

/* ---- personnummer ---- */
t( 'pnr 12 siffror med bindestreck', mbp_vivi_pnr12( '19900101-1234', 2026 ), '199001011234' );
t( 'pnr 10 siffror 90 -> 1990', mbp_vivi_pnr12( '900101-1234', 2026 ), '199001011234' );
t( 'pnr 10 siffror 05 -> 2005', mbp_vivi_pnr12( '050101-1234', 2026 ), '200501011234' );
t( 'pnr för kort', mbp_vivi_pnr12( '9001', 2026 ), null );
t( 'pnr framtida år', mbp_vivi_pnr12( '203001011234', 2026 ), null );
t( 'pnr orimlig ålder (10 siffror, 1926/2026)', mbp_vivi_pnr12( '260101-1234', 2026 ), null );

/* ---- tenant ---- */
t( 'tenant giltig', mbp_vivi_tenant_valid( $TENANT ), true );
t( 'tenant ogiltig', mbp_vivi_tenant_valid( 'abc' ), false );

/* ---- hälsodeklarationstext ---- */
$answers = [ 'first_name' => 'Anna', 'last_name' => 'Svensson', 'phone' => '0701234567', 'email' => 'a@example.se', 'height_cm' => '170', 'weight_kg' => '65', 'personnummer' => '199001011234', 'edd' => '2027-03-01', 'ivf' => 'ja', 'ivf_info' => 'Cykel 2' ];
$txt = mbp_vivi_hd_text( mbp_hd_schema(), $answers, '2026-12-10 08:00:00' );
t( 'text börjar med ingress och datum', str_starts_with( $txt, 'Digital hälsodeklaration inför NIPT ifylld av patienten 2026-12-10.' ), true );
t( 'text har inte namn, telefon eller e-post', [ str_contains( $txt, 'Svensson' ), str_contains( $txt, '0701234567' ), str_contains( $txt, 'a@example.se' ) ], [ false, false, false ] );
t( 'text har inte personnummer', [ str_contains( $txt, '1990' . '0101' ), str_contains( $txt, 'Personnummer' ) ], [ false, false ] );
t( 'text har hälsosvar', [ str_contains( $txt, '- IVF Ja – Cykel 2' ), str_contains( $txt, 'Längd (cm) 170' ) ], [ true, true ] );

/* ---- journalposternas form ---- */
$patient = [ 'ssn' => '199001011234', 'givenName' => 'Anna', 'familyName' => 'Svensson', 'email' => 'a@example.se', 'phoneNo' => '' ];
$posts = mbp_vivi_build_payloads( $patient, [ 'hd' => 'HD-text', 'referral' => 'Remisstext', 'assessment' => 'Bedömning här' ], '2026-12-14T09:00:00Z' );
t( 'hälsodeklaration och remiss blir två egna poster i den ordningen', array_column( $posts, 'part' ), [ 'Hälsodeklaration', 'Remiss' ] );
t( 'postnamn och språk', [ $posts[0]['payload']['recordName'], $posts[1]['payload']['recordName'], $posts[0]['payload']['language'] ], [ 'Hälsodeklaration', 'Remiss', 'sv' ] );
t( 'bedömningen följer med i den första posten', array_map( fn( $i ) => $i['name'], $posts[0]['payload']['recordItems'] ), [ 'Hälsodeklaration', 'Bedömning' ] );
t( 'remissposten har bara remissrubriken', array_map( fn( $i ) => [ $i['name'], $i['sortOrder'] ], $posts[1]['payload']['recordItems'] ), [ [ 'Remiss', 1 ] ] );
t( 'bara personnummer och namn skickas om patienten (aldrig e-post eller telefon)', array_keys( $posts[0]['payload']['patient'] ), [ 'ssn', 'givenName', 'familyName' ] );
t( 'inga vaccinationer skickas', array_key_exists( 'vaccinations', $posts[0]['payload'] ), false );
$ref_only = mbp_vivi_build_payloads( $patient, [ 'hd' => '', 'referral' => 'Remiss', 'assessment' => 'Kommentar' ], '2026-12-14T09:00:00Z' );
t( 'bara remiss + bedömning: en post, bedömningen med', [ array_column( $ref_only, 'part' ), array_map( fn( $i ) => $i['name'], $ref_only[0]['payload']['recordItems'] ) ], [ [ 'Remiss' ], [ 'Remiss', 'Bedömning' ] ] );
$ass_only = mbp_vivi_build_payloads( $patient, [ 'hd' => '', 'referral' => '  ', 'assessment' => 'Bara bedömning' ], '2026-12-14T09:00:00Z' );
t( 'bara bedömning blir en egen post', [ array_column( $ass_only, 'part' ), $ass_only[0]['payload']['recordName'] ], [ [ 'Bedömning' ], 'Bedömning' ] );
t( 'inget att skicka ger inga poster', mbp_vivi_build_payloads( $patient, [ 'hd' => '', 'referral' => '', 'assessment' => '' ], 'x' ), [] );

/* ---- vem posten gäller ---- */
$oid = [ 'ssn' => '199001011234', 'given' => 'Erik', 'family' => 'Svensson' ];
$hid = [ 'ssn' => '199203034321', 'given' => 'Anna', 'family' => 'Svensson' ];
$i1 = mbp_vivi_identity( $oid, $hid );
t( 'annat personnummer i hälsodeklarationen: hälsodeklarationens person används och det flaggas', [ $i1['ssn'], $i1['givenName'], $i1['source'], $i1['mismatch'] ], [ '199203034321', 'Anna', 'halsodeklaration', true ] );
$i2 = mbp_vivi_identity( $oid, [ 'ssn' => '199001011234', 'given' => 'Erik', 'family' => 'Svensson' ] );
t( 'samma person: ingen flagga', [ $i2['mismatch'], $i2['nameDiffers'], $i2['source'] ], [ false, false, 'halsodeklaration' ] );
$i3 = mbp_vivi_identity( $oid, [ 'ssn' => '199001011234', 'given' => 'Erika', 'family' => 'Svensson' ] );
t( 'samma personnummer men annat namn: bara varning', [ $i3['mismatch'], $i3['nameDiffers'] ], [ false, true ] );
$i4 = mbp_vivi_identity( $oid, null );
t( 'ingen hälsodeklaration: ordern används', [ $i4['ssn'], $i4['givenName'], $i4['source'], $i4['mismatch'] ], [ '199001011234', 'Erik', 'order', false ] );
$i5 = mbp_vivi_identity( [ 'ssn' => null, 'given' => 'Erik', 'family' => 'S' ], $hid );
t( 'ordern saknar personnummer: hälsodeklarationens används utan flagga', [ $i5['ssn'], $i5['mismatch'] ], [ '199203034321', false ] );
t( 'personnumret maskas', [ mbp_vivi_mask_ssn( '199203034321' ), mbp_vivi_mask_ssn( null ) ], [ '19920303-••••', '–' ] );

/* ---- BankID-svar ---- */
t( 'bankid: väntar', mbp_vivi_parse_bankid_status( [ 'status' => 'pending-user-action', 'data' => [ 'status' => 'PENDING', 'qr' => 'q1' ] ] ), [ 'state' => 'pending', 'qr' => 'q1' ] );
t( 'bankid: klart', mbp_vivi_parse_bankid_status( [ 'status' => 'success', 'data' => [ 'status' => 'OK', 'tokens' => [ 'accessToken' => 'A', 'refreshToken' => 'R' ] ] ] ), [ 'state' => 'authenticated', 'access' => 'A', 'refresh' => 'R' ] );
t( 'bankid: OK utan token räknas som misslyckat', mbp_vivi_parse_bankid_status( [ 'status' => 'success', 'data' => [ 'status' => 'OK' ] ] )['state'], 'failed' );
t( 'bankid: misslyckat', mbp_vivi_parse_bankid_status( [ 'status' => 'success', 'data' => [ 'status' => 'FAILED' ] ] )['state'], 'failed' );

/* ---- brytare och behörighet ---- */
t( 'standard: av', mbp_vivi_enabled(), false );
$owner = [ 'id' => 1, 'name' => 'Ägare', 'role' => 'agare', 'status' => 'active' ];
$doc   = [ 'id' => 2, 'name' => 'Läkare', 'role' => 'lakare', 'status' => 'active' ];
t( 'ägare får journalföra', mbp_vivi_can_journal( $owner ), true );
t( 'läkare får inte som standard', mbp_vivi_can_journal( $doc ), false );
$GLOBALS['opt']['mbp_vivi_settings'] = [ 'enabled' => true, 'tenantId' => $TENANT, 'allowDoctors' => true ];
t( 'på med giltig tenant', mbp_vivi_enabled(), true );
t( 'läkare får när ägaren tillåtit', mbp_vivi_can_journal( $doc ), true );
t( 'inaktiv användare får inte', mbp_vivi_can_journal( [ 'role' => 'agare', 'status' => 'inactive' ] ), false );
$GLOBALS['opt']['mbp_vivi_settings'] = [ 'enabled' => true, 'tenantId' => '', 'allowDoctors' => false ];
t( 'på utan tenant räknas som av', mbp_vivi_enabled(), false );

/* ---- rutter registrerade med rätt behörighet ---- */
mbp_portal_register_vivi_routes();
$perm = static fn( string $r ) => $GLOBALS['routes'][ $r ]['permission_callback'] ?? 'saknas';
t( 'inställningar kräver ägare', [ $perm( '/vivi/settings' ), $perm( '/vivi/status' ) ], [ 'mbp_portal_agare_required', 'mbp_portal_auth_required' ] );
t( 'journalrutten kräver inloggning', $perm( '/orders/(?P<id>\d+)/vivi/journal' ), 'mbp_portal_auth_required' );

/* ---- anrop när det är av: inget nätverk ---- */
$GLOBALS['opt']['mbp_vivi_settings'] = [ 'enabled' => false, 'tenantId' => $TENANT, 'allowDoctors' => false ];
$GLOBALS['user'] = $owner;
$r = mbp_vivi_route_bankid_start();
t( 'av: BankID start nekas', [ is_wp_error( $r ), $r->c ?? '' ], [ true, 'mbp_vivi_off' ] );
t( 'av: inga HTTP-anrop gjordes', count( $GLOBALS['http'] ), 0 );

/* ---- inställningar ---- */
$GLOBALS['opt']['mbp_vivi_settings'] = [];
$bad = mbp_vivi_route_settings_set( new WP_REST_Request( [ 'tenantId' => 'fel', 'enabled' => true ] ) );
t( 'inställningar: ogiltig tenant nekas', is_wp_error( $bad ), true );
$bad2 = mbp_vivi_route_settings_set( new WP_REST_Request( [ 'enabled' => true ] ) );
t( 'inställningar: på utan tenant nekas', is_wp_error( $bad2 ), true );
$ok = mbp_vivi_route_settings_set( new WP_REST_Request( [ 'tenantId' => $TENANT, 'enabled' => true ] ) );
t( 'inställningar: sparas', [ $ok['enabled'], $ok['tenantId'], $ok['allowDoctors'] ], [ true, $TENANT, false ] );

$GLOBALS['sign_reply'] = [ 200, [ 'status' => 'success' ] ];
/* ---- BankID-inloggning med fejkat Vivi Care ---- */
$GLOBALS['fake'] = function ( $method, $path, $body ) {
    if ( $path === '/bankid/start' ) return [ 200, [ 'status' => 'success', 'data' => [ 'id' => 'abc-123', 'qr' => 'bankid.qr.0', 'bankIdAutoStartToken' => 'tok' ] ] ];
    if ( $path === '/bankid/status' ) return [ 200, [ 'status' => 'success', 'data' => [ 'status' => 'OK', 'tokens' => [ 'accessToken' => 'ACCESS-1', 'refreshToken' => 'REFRESH-1' ] ] ] ];
    if ( $path === '/journal' ) return $GLOBALS['journal_reply'];
    if ( preg_match( '#^/journal/[^/]+/sign$#', $path ) ) return $GLOBALS['sign_reply'];
    return [ 404, [] ];
};
$s = mbp_vivi_route_bankid_start();
t( 'BankID start ger id och qr', [ $s['id'], $s['qr'] ], [ 'abc-123', 'bankid.qr.0' ] );
t( 'ej inloggad före poll', mbp_vivi_route_status()['authenticated'], false );
$pl = mbp_vivi_route_bankid_poll( new WP_REST_Request( [ 'id' => 'abc-123' ] ) );
t( 'poll ger inloggad', $pl['state'], 'authenticated' );
t( 'token sparas krypterat, aldrig i klartext', [ str_starts_with( $GLOBALS['trans']['mbp_vivi_tok_1'], 'ENC:' ), str_contains( $GLOBALS['trans']['mbp_vivi_tok_1'], 'ACCESS-1' ) ], [ true, false ] );
t( 'inloggad efter poll', mbp_vivi_route_status()['authenticated'], true );
t( 'läkare utan tillstånd ser inte inloggning', ( function () use ( $doc ) { $GLOBALS['user'] = $doc; $x = mbp_vivi_route_status(); $GLOBALS['user'] = [ 'id' => 1, 'name' => 'Ägare', 'role' => 'agare', 'status' => 'active' ]; return $x['canJournal']; } )(), false );

/* ---- journalföring ---- */
$order = new WC_Order();
$order->m = [
    '_mbp_hd_enc' => mbp_portal_encrypt_hd( json_encode( $answers ) ),
    '_mbp_hd_submitted_at' => '2026-12-10 08:00:00',
    '_mbp_pnr_enc' => 'PNR:900101-1234',
];
$GLOBALS['cur_order'] = $order;
$GLOBALS['journal_reply'] = [ 200, [ 'status' => 'success', 'data' => [ 'recordId' => 'rec-1' ] ] ];
$GLOBALS['http'] = []; $GLOBALS['logs'] = [];

$nothing = mbp_vivi_route_journal( new WP_REST_Request( [ 'id' => 77 ] ) );
t( 'inget att skicka nekas', [ is_wp_error( $nothing ), count( $GLOBALS['http'] ) ], [ true, 0 ] );

$res = mbp_vivi_route_journal( new WP_REST_Request( [ 'id' => 77, 'sign' => false, 'includeHd' => true, 'assessment' => 'Kort bedömning.' ] ) );
t( 'journalfört', [ $res['ok'] ?? null, $res['sent'] ?? null ], [ true, [ 'Hälsodeklaration' ] ] );
$call = end( $GLOBALS['http'] );
t( 'anropet gick till /journal', [ $call[0], $call[1] ], [ 'POST', '/journal' ] );
t( 'personnummer expanderat till 12 siffror', $call[2]['patient']['ssn'], '199001011234' );
t( 'en post "Hälsodeklaration" med hälsodeklaration och bedömning', [ $call[2]['recordName'], array_column( $call[2]['recordItems'], 'name' ), count( $GLOBALS['http'] ) ], [ 'Hälsodeklaration', [ 'Hälsodeklaration', 'Bedömning' ], 1 ] );
t( 'e-post och telefon skickas inte till Vivi Care', [ array_key_exists( 'email', $call[2]['patient'] ), array_key_exists( 'phoneNo', $call[2]['patient'] ) ], [ false, false ] );
t( 'ordern markerad och noterad', [ $order->get_meta( '_mbp_vivi_hd_sent_at' ) !== '', count( json_decode( $order->get_meta( '_mbp_vivi_records' ), true ) ), count( $order->notes ) ], [ true, 1, 1 ] );
t( 'dekryptering och journalföring loggades', array_values( array_intersect( $GLOBALS['logs'], [ 'HD-DEKRYPTERING', 'PNR-DEKRYPTERING', 'VIVI-JOURNAL' ] ) ), [ 'HD-DEKRYPTERING', 'PNR-DEKRYPTERING', 'VIVI-JOURNAL' ] );
t( 'sign:false signerar inte', array_filter( $GLOBALS['http'], fn( $h ) => str_contains( $h[1], 'sign' ) ), [] );

$again = mbp_vivi_route_journal( new WP_REST_Request( [ 'id' => 77, 'sign' => false, 'includeHd' => true ] ) );
t( 'hälsodeklarationen skickas inte två gånger av misstag', [ is_wp_error( $again ), $again->c ?? '' ], [ true, 'mbp_vivi_hd_sent' ] );
$later = mbp_vivi_route_journal( new WP_REST_Request( [ 'id' => 77, 'sign' => false, 'referral' => 'Remiss för fostermedicinsk bedömning.' ] ) );
t( 'remiss kan skickas senare utan hälsodeklarationen', [ $later['ok'] ?? null, count( $later['records'] ?? [] ) ], [ true, 2 ] );
t( 'andra posten heter Remiss och har bara remissrubriken', [ end( $GLOBALS['http'] )[2]['recordName'], array_column( end( $GLOBALS['http'] )[2]['recordItems'], 'name' ) ], [ 'Remiss', [ 'Remiss' ] ] );

/* Båda delarna i ett klick: två anrop. Går andra sönder sparas den första ändå. */
$order3 = new WC_Order(); $order3->m = [ '_mbp_hd_enc' => mbp_portal_encrypt_hd( json_encode( $answers ) ), '_mbp_pnr_enc' => 'PNR:900101-1234' ];
$GLOBALS['cur_order'] = $order3; $GLOBALS['http'] = [];
$n_calls = 0;
$GLOBALS['journal_reply'] = [ 200, [ 'status' => 'success', 'data' => [ 'recordId' => 'rec-x' ] ] ];
$both = mbp_vivi_route_journal( new WP_REST_Request( [ 'id' => 77, 'sign' => false, 'includeHd' => true, 'referral' => 'Remiss X', 'assessment' => 'Ok.' ] ) );
t( 'två delar ger två anrop i ordning', [ $both['sent'] ?? null, array_map( fn( $h ) => $h[2]['recordName'], $GLOBALS['http'] ) ], [ [ 'Hälsodeklaration', 'Remiss' ], [ 'Hälsodeklaration', 'Remiss' ] ] );
t( 'bedömningen skickades en gång (första posten)', array_map( fn( $h ) => in_array( 'Bedömning', array_column( $h[2]['recordItems'], 'name' ), true ), $GLOBALS['http'] ), [ true, false ] );
$order4 = new WC_Order(); $order4->m = [ '_mbp_hd_enc' => mbp_portal_encrypt_hd( json_encode( $answers ) ), '_mbp_pnr_enc' => 'PNR:900101-1234' ];
$GLOBALS['cur_order'] = $order4; $GLOBALS['http'] = [];
$GLOBALS['fake'] = function ( $method, $path, $body ) {
    if ( $path === '/journal' ) { static $c = 0; $c++; return $c === 1 ? [ 200, [ 'status' => 'success', 'data' => [ 'recordId' => 'rec-1' ] ] ] : [ 500, [ 'message' => 'Sönder' ] ]; }
    if ( preg_match( '#^/journal/[^/]+/sign$#', $path ) ) return $GLOBALS['sign_reply'];
    return [ 404, [] ];
};
$part = mbp_vivi_route_journal( new WP_REST_Request( [ 'id' => 77, 'sign' => false, 'includeHd' => true, 'referral' => 'Remiss Y' ] ) );
t( 'andra posten sönder: delvis lyckat besked', [ $part->c ?? '', $part->d['sent'] ?? null ], [ 'mbp_vivi_partial', [ 'Hälsodeklaration' ] ] );
t( 'den första sparades ändå på ordern', [ count( json_decode( $order4->get_meta( '_mbp_vivi_records' ), true ) ), $order4->get_meta( '_mbp_vivi_hd_sent_at' ) !== '' ], [ 1, true ] );
$GLOBALS['fake'] = function ( $method, $path, $body ) { if ( $path === '/journal' ) return $GLOBALS['journal_reply']; if ( preg_match( '#^/journal/[^/]+/sign$#', $path ) ) return $GLOBALS['sign_reply']; return [ 404, [] ]; };
/* ---- signering direkt vid inskick + redigerad hälsodeklaration ---- */
$order5 = new WC_Order(); $order5->m = [ '_mbp_hd_enc' => mbp_portal_encrypt_hd( json_encode( $answers ) ), '_mbp_pnr_enc' => 'PNR:900101-1234' ];
$GLOBALS['cur_order'] = $order5; $GLOBALS['http'] = []; $GLOBALS['logs'] = [];
$GLOBALS['journal_reply'] = [ 200, [ 'status' => 'success', 'data' => [ 'recordId' => 'rec-sig-1' ] ] ];
$GLOBALS['sign_reply'] = [ 200, [ 'status' => 'success' ] ];
$sg = mbp_vivi_route_journal( new WP_REST_Request( [ 'id' => 77, 'includeHd' => true, 'hdText' => "Hälsodeklaration\nBF: 1 st rättad", 'assessment' => 'Ok.' ] ) );
$paths = array_map( fn( $h ) => $h[0] . ' ' . $h[1], $GLOBALS['http'] );
t( 'signerar som standard direkt efter posten', $paths, [ 'POST /journal', 'POST /journal/rec-sig-1/sign' ] );
t( 'svar: signerad, inga osignerade', [ $sg['signed'] ?? null, $sg['unsigned'] ?? null ], [ true, [] ] );
t( 'posten sparad som signerad', json_decode( $order5->get_meta( '_mbp_vivi_records' ), true )[0]['signed'], true );
t( 'signeringen loggades', in_array( 'VIVI-SIGNERA', $GLOBALS['logs'], true ), true );
t( 'notisen säger signerad och redigerad text', [ str_contains( end( $order5->notes ), 'och signerad' ), str_contains( end( $order5->notes ), 'redigerades' ) ], [ true, true ] );
$hd_item = array_values( array_filter( $GLOBALS['http'][0][2]['recordItems'], fn( $i ) => $i['name'] === 'Hälsodeklaration' ) )[0]['value'] ?? '';
t( 'den redigerade hälsodeklarationstexten skickas (inte den genererade)', $hd_item, "Hälsodeklaration\nBF: 1 st rättad" );

$order6 = new WC_Order(); $order6->m = [ '_mbp_hd_enc' => mbp_portal_encrypt_hd( json_encode( $answers ) ), '_mbp_pnr_enc' => 'PNR:900101-1234' ];
$GLOBALS['cur_order'] = $order6; $GLOBALS['http'] = [];
$gen = mbp_vivi_route_journal( new WP_REST_Request( [ 'id' => 77, 'includeHd' => true ] ) );
$gen_item = array_values( array_filter( $GLOBALS['http'][0][2]['recordItems'], fn( $i ) => $i['name'] === 'Hälsodeklaration' ) )[0]['value'] ?? '';
t( 'utan hdText används den genererade texten och noten säger inte redigerad', [ $gen_item !== '' && ! str_contains( $gen_item, 'BF: 1 st' ), str_contains( end( $order6->notes ), 'redigerades' ) ], [ true, false ] );

$order7 = new WC_Order(); $order7->m = [ '_mbp_hd_enc' => mbp_portal_encrypt_hd( json_encode( $answers ) ), '_mbp_pnr_enc' => 'PNR:900101-1234' ];
$GLOBALS['cur_order'] = $order7; $GLOBALS['http'] = []; $GLOBALS['logs'] = [];
$GLOBALS['sign_reply'] = [ 500, [ 'message' => 'Kan inte signera' ] ];
$bad = mbp_vivi_route_journal( new WP_REST_Request( [ 'id' => 77, 'includeHd' => true, 'assessment' => 'Ok.' ] ) );
t( 'signering misslyckas: posten är ändå skickad och markeras osignerad', [ $bad['ok'] ?? null, $bad['sent'] ?? null, $bad['unsigned'] ?? null, $bad['signed'] ?? null ], [ true, [ 'Hälsodeklaration' ], [ 'Hälsodeklaration' ], false ] );
t( 'misslyckad signering sparas som signed=false och noteras', [ json_decode( $order7->get_meta( '_mbp_vivi_records' ), true )[0]['signed'], str_contains( end( $order7->notes ), 'signering misslyckades' ), in_array( 'VIVI-SIGNERA-FEL', $GLOBALS['logs'], true ) ], [ false, true, true ] );
$GLOBALS['sign_reply'] = [ 200, [ 'status' => 'success' ] ];
$GLOBALS['cur_order'] = $order; mbp_vivi_token_store( 1, 'ACCESS-9', 'R' );

/* Ordern på en annan person än hälsodeklarationen: spärr tills bekräftat, därefter journalförs hälsodeklarationens person. */
$other = $answers; $other['personnummer'] = '199203034321'; $other['first_name'] = 'Maja'; $other['last_name'] = 'Berg';
$order5 = new WC_Order(); $order5->m = [ '_mbp_hd_enc' => mbp_portal_encrypt_hd( json_encode( $other ) ), '_mbp_pnr_enc' => 'PNR:900101-1234' ];
$GLOBALS['cur_order'] = $order5; $GLOBALS['http'] = [];
$GLOBALS['journal_reply'] = [ 200, [ 'status' => 'success', 'data' => [ 'recordId' => 'rec-m' ] ] ];
$blocked = mbp_vivi_route_journal( new WP_REST_Request( [ 'id' => 77, 'sign' => false, 'includeHd' => true ] ) );
t( 'avvikande personnummer spärras utan bekräftelse', [ $blocked->c ?? '', count( $GLOBALS['http'] ) ], [ 'mbp_vivi_identity', 0 ] );
$okid = mbp_vivi_route_journal( new WP_REST_Request( [ 'id' => 77, 'sign' => false, 'includeHd' => true, 'confirmIdentity' => true ] ) );
t( 'efter bekräftelse journalförs hälsodeklarationens person', [ $okid['ok'] ?? null, $GLOBALS['http'][0][2]['patient']['ssn'] ?? '', $GLOBALS['http'][0][2]['patient']['givenName'] ?? '' ], [ true, '199203034321', 'Maja' ] );
$pre5 = mbp_vivi_route_prefill( new WP_REST_Request( [ 'id' => 77 ] ) );
t( 'förhandsvisningen varnar och visar vem posten gäller', [ $pre5['identity']['name'], $pre5['identity']['pnr'], $pre5['identity']['mismatch'], count( $pre5['warnings'] ) ], [ 'Maja Berg', '19920303-••••', true, 1 ] );
$GLOBALS['cur_order'] = $order; mbp_vivi_token_store( 1, 'ACCESS-8', 'R' );

$GLOBALS['journal_reply'] = [ 401, [ 'message' => 'Unauthorized' ] ];
$exp = mbp_vivi_route_journal( new WP_REST_Request( [ 'id' => 77, 'sign' => false, 'assessment' => 'Mer.' ] ) );
t( 'utgången token: ber om ny BankID (inte portalens 401)', [ is_wp_error( $exp ), $exp->c ?? '', $exp->d['status'] ?? 0 ], [ true, 'mbp_vivi_auth', 409 ] );
t( 'token rensad efter 401', mbp_vivi_token_get( 1 ), '' );
mbp_vivi_token_store( 1, 'ACCESS-9', 'R' );
$cnt = count( $GLOBALS['http'] );
$blank = mbp_vivi_route_journal( new WP_REST_Request( [ 'id' => 77, 'sign' => false, 'assessment' => 'Nipt visar hög risk för ___. Informationssamtal förs.' ] ) );
t( 'kvarvarande lucka (___) i bedömningen spärras utan anrop till Vivi', [ $blank->c ?? '', $blank->d['status'] ?? 0, count( $GLOBALS['http'] ) ], [ 'mbp_vivi_blank', 400, $cnt ] );
$blank2 = mbp_vivi_route_journal( new WP_REST_Request( [ 'id' => 77, 'sign' => false, 'referral' => 'Remiss för ___' ] ) );
t( 'kvarvarande lucka i remissen spärras', $blank2->c ?? '', 'mbp_vivi_blank' );
mbp_vivi_token_clear( 1 );
$none = mbp_vivi_route_journal( new WP_REST_Request( [ 'id' => 77, 'sign' => false, 'assessment' => 'Mer.' ] ) );
t( 'utan token: ber om BankID utan att anropa Vivi Care', [ $none->c ?? '', count( $GLOBALS['http'] ) ], [ 'mbp_vivi_auth', count( $GLOBALS['http'] ) ] );

$order2 = new WC_Order(); $order2->m = [ '_mbp_hd_enc' => mbp_portal_encrypt_hd( json_encode( [ 'edd' => '2027-03-01' ] ) ) ];
$GLOBALS['cur_order'] = $order2;
mbp_vivi_token_store( 1, 'ACCESS-2', 'R' );
$nopnr = mbp_vivi_route_journal( new WP_REST_Request( [ 'id' => 77, 'sign' => false, 'includeHd' => true ] ) );
t( 'saknat personnummer nekas', [ is_wp_error( $nopnr ), $nopnr->c ?? '' ], [ true, 'mbp_vivi_pnr' ] );

$GLOBALS['cur_order'] = $order; mbp_vivi_token_store( 1, 'ACCESS-3', 'R' );
$GLOBALS['journal_reply'] = [ 500, [ 'message' => 'Serverfel hos Vivi' ] ];
$err = mbp_vivi_route_journal( new WP_REST_Request( [ 'id' => 77, 'sign' => false, 'assessment' => 'Försök.' ] ) );
t( 'serverfel visas och ordern ändras inte', [ $err->c ?? '', count( json_decode( $order->get_meta( '_mbp_vivi_records' ), true ) ) ], [ 'mbp_vivi_error', 2 ] );

$GLOBALS['cur_order'] = null;
$GLOBALS['cur_order'] = new stdClass();
$nf = mbp_vivi_route_journal( new WP_REST_Request( [ 'id' => 1, 'assessment' => 'x' ] ) );
t( 'ej niptonline-order: 404', $nf->d['status'] ?? 0, 404 );

echo "\n$n tester, $f fel\n";
exit( $f ? 1 : 0 );

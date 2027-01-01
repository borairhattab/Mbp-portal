<?php
/* PHP-tester för norska kassan (etapp 3: market-checkout.php), utan WordPress/databas:
 *   php tests/marknad/test_market_checkout.php <sökväg till wordpress-plugin/mbp-portal-api>
 * Alla namn och nummer är påhittade. */
define( 'ABSPATH', '/fake/wp/' );
define( 'MBP_NIPTONLINE_ORIGIN', 'https://niptonline.se' );
$plugin_dir = rtrim( $argv[1] ?? __DIR__ . '/../../wordpress-plugin/mbp-portal-api', '/' );
$GLOBALS['opt'] = []; $GLOBALS['events'] = []; $GLOBALS['clinics'] = [];
function add_action( ...$a ) {} function add_filter( ...$a ) {}
function get_option( $k, $d = false ) { return $GLOBALS['opt'][ $k ] ?? $d; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function current_time( $t ) { return '2026-12-21 12:00:00'; }
function mbp_clinic_get( int $id ): ?array { foreach ( $GLOBALS['clinics'] as $c ) if ( (int) $c['id'] === $id ) return $c; return null; }
function mbp_clinic_all(): array { return $GLOBALS['clinics']; }
function mbp_portal_insert_order_event( int $order_id, string $type ): void { $GLOBALS['events'][] = [ $order_id, $type ]; }
function wc_get_order( $id ) { return null; }
class WC_Order_Item_Fee {
    public array $d = [];
    function set_name( $v ) { $this->d['name'] = $v; } function set_amount( $v ) { $this->d['amount'] = $v; }
    function set_total( $v ) { $this->d['total'] = $v; } function set_tax_status( $v ) { $this->d['tax'] = $v; }
}
class WC_Order {
    public array $m = []; public string $currency = 'SEK'; public array $items = []; public array $notes = []; public int $saves = 0;
    function get_meta( $k ) { return $this->m[ $k ] ?? ''; } function update_meta_data( $k, $v ) { $this->m[ $k ] = $v; }
    function set_currency( $c ) { $this->currency = $c; } function get_currency() { return $this->currency; }
    function add_item( $i ) { $this->items[] = $i; } function save() { $this->saves++; }
    function add_order_note( $n, $c = false ) { $this->notes[] = $n; } function get_id() { return 77; }
}
class FakeCoupon { function __construct( public string $type ) {} function get_discount_type() { return $this->type; } }

$n = 0; $fel = 0;
function t( string $name, $got, $want ): void {
    global $n, $fel; $n++;
    if ( $got !== $want ) { $fel++; echo "FEL $name\n  fick   " . json_encode( $got, JSON_UNESCAPED_UNICODE ) . "\n  väntade " . json_encode( $want, JSON_UNESCAPED_UNICODE ) . "\n"; }
}

require $plugin_dir . '/includes/brand.php';
require_once $plugin_dir . '/includes/market.php';
require_once $plugin_dir . '/includes/market-checkout.php';

/* ---- marknad ---- */
t( 'bara market=NO räknas', [ mbp_no_requested( [ 'market' => 'NO' ] ), mbp_no_requested( [ 'market' => 'no' ] ), mbp_no_requested( [] ), mbp_no_requested( [ 'market' => 'SE' ] ), mbp_no_requested( [ 'market' => 'DK' ] ) ], [ true, true, false, false, false ] );

/* ---- priser och avgift ---- */
t( 'standardpriser i NOK', [ mbp_no_price( 'basic' ), mbp_no_price( 'standard' ), mbp_no_price( 'pro' ), mbp_no_price( 'twins-basic' ), mbp_no_price( 'twins-pro' ), mbp_no_price( 'okand' ) ], [ 5290.0, 5990.0, 7490.0, 5290.0, 7490.0, null ] );
$GLOBALS['opt']['mbp_no_prices'] = '{"basic":5490,"pro":"abc","finns-inte":1}';
t( 'sparade priser skriver över bara giltiga paket', [ mbp_no_price( 'basic' ), mbp_no_price( 'pro' ), mbp_no_price( 'finns-inte' ) ], [ 5490.0, 7490.0, null ] );
$GLOBALS['opt']['mbp_no_prices'] = [ 'standard' => 6000 ];
t( 'sparade priser som array', mbp_no_price( 'standard' ), 6000.0 );
$GLOBALS['opt']['mbp_no_prices'] = [];
t( 'ingen avgift för kit hem som standard (frakt ingår)', mbp_no_kit_fee(), 0.0 );
$GLOBALS['opt']['mbp_no_kit_fee'] = '250';
t( 'avgiften går att ändra', mbp_no_kit_fee(), 250.0 );
$GLOBALS['opt']['mbp_no_kit_fee'] = 'x';
t( 'ogiltig avgift ger ingen avgift', mbp_no_kit_fee(), 0.0 );
t( 'ingen avgift i något läge som standard', [ mbp_no_fee_for_mode( 'stromstad' ), mbp_no_fee_for_mode( 'other' ) ], [ 0.0, 0.0 ] );
$GLOBALS['opt']['mbp_no_kit_fee'] = 200;
t( 'om en avgift införs tas den bara för annan klinik, aldrig Strömstad', [ mbp_no_fee_for_mode( 'stromstad' ), mbp_no_fee_for_mode( 'other' ) ], [ 0.0, 200.0 ] );

/* ---- mobilnummer och postnummer ---- */
t( 'norska mobilnummer normaliseras', [
    mbp_no_phone_normalize( '412 34 567' ), mbp_no_phone_normalize( '+47 912 34 567' ), mbp_no_phone_normalize( '0047-91234567' ),
    mbp_no_phone_normalize( '12345678' ), mbp_no_phone_normalize( '4123456' ), mbp_no_phone_normalize( '+46701234567' ), mbp_no_phone_normalize( 'abc' ),
], [ '+4741234567', '+4791234567', '+4791234567', null, null, '+46701234567', null ] );
t( 'norskt postnummer är fyra siffror', [ mbp_no_postcode_ok( '7600' ), mbp_no_postcode_ok( ' 0150 ' ), mbp_no_postcode_ok( '760' ), mbp_no_postcode_ok( '41115' ), mbp_no_postcode_ok( 'ABCD' ) ], [ true, true, false, false, false ] );

/* ---- klinikval ---- */
$uuid = '0373cc1d-a21c-44fc-9c06-18e7ba8060f4';
t( 'Strömstad', mbp_no_clean_clinic_choice( [ 'clinic_mode' => 'stromstad' ] ), [ 'mode' => 'stromstad', 'id' => '', 'name' => 'Kliniken i Strömstad', 'ort' => 'Strömstad' ] );
t( 'annan klinik', mbp_no_clean_clinic_choice( [ 'clinic_mode' => 'other', 'clinic_id' => strtoupper( $uuid ), 'clinic_name' => ' SYNLAB <b>Göteborg</b> ', 'clinic_ort' => 'Göteborg' ] ),
    [ 'mode' => 'other', 'id' => $uuid, 'name' => 'SYNLAB Göteborg', 'ort' => 'Göteborg' ] );
t( 'klinikval saknas eller är fel', [
    isset( mbp_no_clean_clinic_choice( [] )['error'] ),
    isset( mbp_no_clean_clinic_choice( [ 'clinic_mode' => 'other', 'clinic_id' => 'inte-ett-id', 'clinic_name' => 'X' ] )['error'] ),
    isset( mbp_no_clean_clinic_choice( [ 'clinic_mode' => 'other', 'clinic_id' => $uuid, 'clinic_name' => '' ] )['error'] ),
    isset( mbp_no_clean_clinic_choice( [ 'clinic_mode' => 'hemma' ] )['error'] ),
], [ true, true, true, true ] );
t( 'långt klinikanamn kapas', mb_strlen( mbp_no_clean_clinic_choice( [ 'clinic_mode' => 'other', 'clinic_id' => $uuid, 'clinic_name' => str_repeat( 'å', 400 ) ] )['name'] ), 160 );

/* ---- hjälp med tidbokning ---- */
t( 'ingen hjälp utan kryss, önskemål sparas inte', [ mbp_no_booking_help( [] ), mbp_no_booking_help( [ 'booking_wishes' => 'tisdag' ] ), mbp_no_booking_help( [ 'booking_help' => '0' ] ) ],
    [ [ 'help' => false, 'wishes' => '' ], [ 'help' => false, 'wishes' => '' ], [ 'help' => false, 'wishes' => '' ] ] );
t( 'hjälp med önskemål', mbp_no_booking_help( [ 'booking_help' => '1', 'booking_wishes' => ' Måndag förmiddag <script>x</script> ' ] ), [ 'help' => true, 'wishes' => 'Måndag förmiddag x' ] );
t( 'önskemål kapas vid 300 tecken', mb_strlen( mbp_no_booking_help( [ 'booking_help' => 'true', 'booking_wishes' => str_repeat( 'a', 500 ) ] )['wishes'] ), 300 );

/* ---- språk på provsvaret (obligatoriskt) ---- */
t( 'språk: sv och en godkänns', [ mbp_no_report_lang( [ 'report_lang' => 'sv' ] ), mbp_no_report_lang( [ 'report_lang' => ' EN ' ] ) ], [ 'sv', 'en' ] );
t( 'språk: tomt, saknas eller annat språk stoppar ordern', [ mbp_no_report_lang( [] ), mbp_no_report_lang( [ 'report_lang' => '' ] ), mbp_no_report_lang( [ 'report_lang' => 'no' ] ), mbp_no_report_lang( [ 'report_lang' => 'sv,en' ] ) ], [ null, null, null, null ] );

/* ---- anteckning till personalen ---- */
$st = [ 'mode' => 'stromstad', 'id' => '', 'name' => 'Kliniken i Strömstad', 'ort' => 'Strömstad' ];
$ot = [ 'mode' => 'other', 'id' => $uuid, 'name' => 'SYNLAB Göteborg', 'ort' => 'Göteborg' ];
$h0 = [ 'help' => false, 'wishes' => '' ]; $h1 = [ 'help' => true, 'wishes' => 'måndagar' ];
t( 'anteckning Strömstad', mbp_no_note_lines( $st, $h0 ), [ 'Norsk beställning (NOK).', 'Klinik: Kliniken i Strömstad (provtagning på kliniken, inget kit hem).' ] );
t( 'anteckning annan klinik med hjälp', mbp_no_note_lines( $ot, $h1 ), [ 'Norsk beställning (NOK).', 'Klinik: SYNLAB Göteborg, Göteborg (kit skickas hem till patienten).', 'Patienten vill ha hjälp med tidbokning hos vald klinik. Önskemål: måndagar' ] );

t( 'anteckning med språk svenska', array_slice( mbp_no_note_lines( $st, $h0, 'sv' ), -1 ), [ 'Provsvaret ska levereras på svenska.' ] );
t( 'anteckning med språk engelska', array_slice( mbp_no_note_lines( $st, $h0, 'en' ), -1 ), [ 'Provsvaret ska levereras på engelska.' ] );

/* ---- på ordern ---- */
$GLOBALS['clinics'] = [ [ 'id' => 4, 'name' => 'Salong Inside Out Strömstad', 'active' => 1 ], [ 'id' => 9, 'name' => 'Gammal Strömstad', 'active' => 0 ] ];
t( 'Strömstad-kliniken hittas på namnet', mbp_no_stromstad_clinic_id(), 4 );
$GLOBALS['opt']['mbp_no_stromstad_clinic_id'] = 9;
t( 'inaktiv sparad klinik hoppas över', mbp_no_stromstad_clinic_id(), 4 );
$GLOBALS['opt']['mbp_no_stromstad_clinic_id'] = 4;
t( 'sparad klinik används', mbp_no_stromstad_clinic_id(), 4 );
$GLOBALS['clinics'] = [];
t( 'ingen klinik att hitta', mbp_no_stromstad_clinic_id(), 0 );
$GLOBALS['clinics'] = [ [ 'id' => 4, 'name' => 'Salong Inside Out Strömstad', 'active' => 1 ] ];

$o1 = new WC_Order(); $o1->m = [ '_mbp_brand' => 'niptonline' ];
mbp_no_apply_to_order( $o1, $st, $h0 );
t( 'Strömstad: NOK, marknad NO, klinik kopplad, ingen avgift', [ $o1->currency, $o1->m['_mbp_market'], $o1->m['_mbp_clinic_id'], count( $o1->items ), isset( $o1->m['_mbp_booking_help'] ) ], [ 'NOK', 'NO', 4, 0, false ] );
t( 'ordern räknas som norsk', mbp_portal_order_market( $o1 ), 'NO' );

$o1l = new WC_Order(); $o1l->m = [ '_mbp_brand' => 'niptonline' ];
mbp_no_apply_to_order( $o1l, $st, $h0, 'en' );
t( 'språket sparas på ordern (och inte när det saknas)', [ $o1l->m['_mbp_report_lang'], isset( $o1->m['_mbp_report_lang'] ) ], [ 'en', false ] );

$o2 = new WC_Order(); $o2->m = [ '_mbp_brand' => 'niptonline' ];
mbp_no_apply_to_order( $o2, $ot, $h1 );
t( 'annan klinik: avgift 200, ingen klinikkoppling, hjälp sparad', [ $o2->items[0]->d['total'], $o2->items[0]->d['tax'], $o2->items[0]->d['name'], isset( $o2->m['_mbp_clinic_id'] ), $o2->m['_mbp_booking_help'], $o2->m['_mbp_booking_wishes'] ],
    [ 200.0, 'none', 'Frakt av prøvesett til Norge', false, '1', 'måndagar' ] );
$GLOBALS['opt']['mbp_no_kit_fee'] = 0;
$o2b = new WC_Order(); $o2b->m = [ '_mbp_brand' => 'niptonline' ];
mbp_no_apply_to_order( $o2b, $ot, $h1 );
t( 'annan klinik utan avgift (frakt ingår): ingen avgiftsrad, valet sparat', [ count( $o2b->items ), $o2b->m['_mbp_booking_help'] ], [ 0, '1' ] );
$GLOBALS['opt']['mbp_no_kit_fee'] = 200;
t( 'valet sparas som json', json_decode( $o2->m['_mbp_no_clinic_choice'], true ), [ 'mode' => 'other', 'id' => $uuid, 'name' => 'SYNLAB Göteborg', 'ort' => 'Göteborg' ] );
t( 'text för kundmejlet', [ mbp_no_chosen_clinic_text( $o2 ), mbp_no_chosen_clinic_text( $o1 ), mbp_no_chosen_clinic_text( new WC_Order() ) ], [ 'SYNLAB Göteborg, Göteborg', '', '' ] );

/* ---- flagga och klocka när ordern är betald ---- */
function wc_get_order_stub() {}
mbp_no_booking_help_notify( 77, $o2 );
t( 'flaggad med anledning, klockan, notering', [ $o2->m['_mbp_portal_flagged'], $o2->m['_mbp_portal_flagged_by'], $o2->m['_mbp_portal_flagged_note'], $GLOBALS['events'], count( $o2->notes ) ],
    [ '1', 'Kassan', 'Vill ha hjälp med tidbokning: SYNLAB Göteborg, Göteborg', [ [ 77, 'booking_help' ] ], 1 ] );
mbp_no_booking_help_notify( 77, $o2 );
t( 'en gång per order', [ count( $GLOBALS['events'] ), count( $o2->notes ) ], [ 1, 1 ] );
mbp_no_booking_help_notify( 77, $o1 );
t( 'ingen hjälp = ingen flagga', [ isset( $o1->m['_mbp_portal_flagged'] ), count( $GLOBALS['events'] ) ], [ false, 1 ] );
$o3 = new WC_Order(); $o3->m = [ '_mbp_brand' => 'niptonline', '_mbp_booking_help' => '1', '_mbp_portal_flagged' => '1', '_mbp_portal_flagged_by' => 'Anna', '_mbp_portal_flagged_note' => 'egen' ];
mbp_no_booking_help_notify( 78, $o3 );
t( 'svensk order rörs aldrig', [ count( $GLOBALS['events'] ), isset( $o3->m['_mbp_booking_help_notified'] ) ], [ 1, false ] );
$o4 = new WC_Order(); $o4->m = [ '_mbp_brand' => 'niptonline', '_mbp_market' => 'NO', '_mbp_booking_help' => '1', '_mbp_portal_flagged' => '1', '_mbp_portal_flagged_by' => 'Anna', '_mbp_portal_flagged_note' => 'egen' ];
mbp_no_booking_help_notify( 79, $o4 );
t( 'befintlig flagga skrivs inte över', [ $o4->m['_mbp_portal_flagged_by'], $o4->m['_mbp_portal_flagged_note'], count( $GLOBALS['events'] ) ], [ 'Anna', 'egen', 2 ] );

/* ---- felmeddelanden och rabattkoder ---- */
t( 'meddelanden på norska, okända oförändrade', [ mbp_no_msg( 'Ange ett giltigt mobilnummer.' ), mbp_no_msg( 'Välj klinik.' ), mbp_no_msg( 'Något helt annat' ) ], [ 'Oppgi et gyldig mobilnummer.', 'Velg klinikk.', 'Något helt annat' ] );
t( 'procentkod godkänns', mbp_no_coupon_filter( [ 'ok' => true, 'coupon' => new FakeCoupon( 'percent' ), 'discount' => 10 ] )['ok'], true );
$fixed = mbp_no_coupon_filter( [ 'ok' => true, 'coupon' => new FakeCoupon( 'fixed_cart' ), 'discount' => 100 ] );
t( 'fast belopp nekas (svenska kronor)', [ $fixed['ok'], mbp_no_msg( $fixed['message'] ) ], [ false, 'Rabattkoden gjelder ikke for denne bestillingen.' ] );
$GLOBALS['opt']['mbp_no_fixed_coupons'] = [ 'Norge1000' ];
$ok1 = mbp_no_coupon_filter( [ 'ok' => true, 'coupon' => new FakeCoupon( 'fixed_cart' ), 'code' => 'norge1000', 'discount' => 1000 ] );
$no1 = mbp_no_coupon_filter( [ 'ok' => true, 'coupon' => new FakeCoupon( 'fixed_cart' ), 'code' => 'ANNAN', 'discount' => 1000 ] );
$no2 = mbp_no_coupon_filter( [ 'ok' => true, 'coupon' => new FakeCoupon( 'fixed_product' ), 'code' => 'norge1000', 'discount' => 1000 ] );
t( 'godkänd fast NOK-kod (oavsett versaler) gäller, andra fasta och fixed_product nekas', [ $ok1['ok'], $no1['ok'], $no2['ok'] ], [ true, false, false ] );
$GLOBALS['opt']['mbp_no_fixed_coupons'] = '["norge1000"]';
t( 'listan kan ligga som json-sträng', mbp_no_coupon_filter( [ 'ok' => true, 'coupon' => new FakeCoupon( 'fixed_cart' ), 'code' => 'NORGE1000', 'discount' => 1000 ] )['ok'], true );
unset( $GLOBALS['opt']['mbp_no_fixed_coupons'] );
t( 'redan nekad kod rörs inte', mbp_no_coupon_filter( [ 'ok' => false, 'message' => 'Koden hittades inte.' ] ), [ 'ok' => false, 'message' => 'Koden hittades inte.' ] );

/* ---- orderbekräftelsens texter ---- */
require_once $plugin_dir . '/includes/market-texts.php';
$kit = mbp_mt_order_email( 'customer_processing_order', [ 'first' => 'Kari', 'process_link' => 'https://x', 'clinic' => false, 'chosen' => 'SYNLAB Göteborg, Göteborg', 'booking_help' => true ] );
t( 'kit hem med vald klinik och hjälp', [ $kit['steps'][2][0], $kit['steps'][2][1] ], [ 'Lever prøven', 'Ta med prøvesettet og gyldig legitimasjon til SYNLAB Göteborg, Göteborg. Vi bestiller timen for deg og tar kontakt.' ] );
$kit2 = mbp_mt_order_email( 'customer_processing_order', [ 'first' => 'Kari', 'process_link' => 'https://x', 'clinic' => false, 'chosen' => 'SYNLAB Göteborg, Göteborg' ] );
t( 'kit hem med vald klinik utan hjälp', $kit2['steps'][2][1], 'Ta med prøvesettet og gyldig legitimasjon til SYNLAB Göteborg, Göteborg.' );
$old = mbp_mt_order_email( 'customer_processing_order', [ 'first' => 'Kari', 'process_link' => 'https://x', 'clinic' => false ] );
t( 'äldre norska ordrar får samma text som förut', $old['steps'][2][1], 'Hos en valgfri klinikk fra kartet vårt – drop-in eller timebestilling.' );
$sv = mbp_mt_order_email( 'customer_processing_order', [ 'first' => 'Kari', 'clinic' => true, 'booking_help' => true ] );
t( 'Strömstad med hjälp', $sv['steps'][1][1], 'Vi hjelper deg med å bestille time og tar kontakt. Prøvetaking skjer bare på mandager.' );
$sv0 = mbp_mt_order_email( 'customer_processing_order', [ 'first' => 'Kari', 'clinic' => true ] );
t( 'Strömstad utan hjälp som förut', $sv0['steps'][1][1], 'Bestill time hos klinikken. Prøvetaking skjer bare på mandager.' );

/* ---- klinikvalet till personalportalen (lista och orderdetalj) ---- */
$mk = function ( array $m ): WC_Order { $o = new WC_Order(); $o->m = $m + [ '_mbp_brand' => 'niptonline', '_mbp_market' => 'NO' ]; return $o; };
$GLOBALS['clinics'] = [ [ 'id' => 4, 'name' => 'Kliniken i Strömstad', 'active' => 1 ], [ 'id' => 5, 'name' => 'Annan klinikpost', 'active' => 1 ] ];
$other = $mk( [ '_mbp_no_clinic_choice' => json_encode( [ 'mode' => 'other', 'id' => 'x', 'name' => 'SYNLAB Göteborg', 'ort' => 'Göteborg' ], JSON_UNESCAPED_UNICODE ), '_mbp_booking_help' => '1', '_mbp_booking_wishes' => 'Gärna förmiddag' ] );
t( 'annan klinik: namn, ort, bokningshjälp och önskemål', mbp_no_clinic_choice_view( $other ), [ 'mode' => 'other', 'name' => 'SYNLAB Göteborg', 'ort' => 'Göteborg', 'bookingHelp' => true, 'bookingWishes' => 'Gärna förmiddag', 'reportLang' => '' ] );
$str = $mk( [ '_mbp_no_clinic_choice' => json_encode( [ 'mode' => 'stromstad', 'id' => '', 'name' => 'Kliniken i Strömstad', 'ort' => 'Strömstad' ], JSON_UNESCAPED_UNICODE ), '_mbp_clinic_id' => 4 ] );
t( 'Strömstad kopplad till klinik: mode clinic, ingen bokningshjälp', mbp_no_clinic_choice_view( $str ), [ 'mode' => 'clinic', 'name' => 'Kliniken i Strömstad', 'ort' => 'Strömstad', 'bookingHelp' => false, 'bookingWishes' => '', 'reportLang' => '' ] );
$bytt = $mk( [ '_mbp_no_clinic_choice' => json_encode( [ 'mode' => 'stromstad', 'name' => 'Kliniken i Strömstad', 'ort' => 'Strömstad' ], JSON_UNESCAPED_UNICODE ), '_mbp_clinic_id' => 5 ] );
t( 'personalen har bytt klinik på ordern: klinikens namn gäller, kassans ort tas bort', [ mbp_no_clinic_choice_view( $bytt )['name'], mbp_no_clinic_choice_view( $bytt )['ort'] ], [ 'Annan klinikpost', '' ] );
$gammal = $mk( [] );
t( 'norsk order utan sparat val', mbp_no_clinic_choice_view( $gammal ), [ 'mode' => '', 'name' => '', 'ort' => '', 'bookingHelp' => false, 'bookingWishes' => '', 'reportLang' => '' ] );
$se = new WC_Order(); $se->m = [ '_mbp_brand' => 'niptonline', '_mbp_no_clinic_choice' => '{"mode":"other","name":"X"}' ];
t( 'svenska ordrar får inget klinikval', mbp_no_clinic_choice_view( $se ), null );
$GLOBALS['clinics'] = [];

echo $fel === 0 ? "$n kontroller, 0 fel\n" : "$n kontroller, $fel fel\n";
exit( $fel === 0 ? 0 : 1 );

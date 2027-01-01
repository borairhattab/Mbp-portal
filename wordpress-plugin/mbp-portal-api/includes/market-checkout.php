<?php
/**
 * Norska kassan (docs/norge-kassa-plan.md, etapp 3): allt som skiljer en norsk beställning från en svensk.
 *
 * Svenska beställningar går aldrig genom något här: create-payment, packages och validate-coupon anropar
 * de här funktionerna bara när anropet är markerat market=NO. Inget i den svenska vägen ändras.
 *
 *  - Priser i NOK, allt inkluderat (provtagning, frakt av provkit hem och retur till labb, läkarbedömning, uppföljning). Ingen fraktavgift: mbp_no_kit_fee är 0 och kan sättas om det skulle ändras.
 *  - Fødselsnummer (11 siffror) och norskt mobilnummer.
 *  - Klinikval: Strömstad (ordern kopplas till klinikportalen) eller annan svensk klinik (kit hem).
 *  - "Hjälp med tidbokning": personalen bokar åt patienten. Ordern flaggas och en händelse läggs i klockan när den är betald.
 *
 * Priser och avgift kan ändras utan kodändring: wp option update mbp_no_prices '{"basic":5290,...}' --format=json
 * och (bara om en avgift för kit hem skulle införas) wp option update mbp_no_kit_fee <belopp>.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/** Är anropet ett norskt kassaanrop? Bara ett uttryckligt market=NO räknas. */
function mbp_no_requested( array $p ): bool {
    return isset( $p['market'] ) && strtoupper( trim( (string) $p['market'] ) ) === 'NO';
}

/** Paketpriser i NOK (preliminära, tvillingpaketen antas kosta som Basic och Pro). */
function mbp_no_prices(): array {
    $defaults = [ 'basic' => 5290, 'standard' => 5990, 'pro' => 7490, 'twins-basic' => 5290, 'twins-pro' => 7490 ];
    $saved = get_option( 'mbp_no_prices' );
    if ( is_string( $saved ) ) $saved = json_decode( $saved, true );
    if ( is_array( $saved ) ) {
        foreach ( $saved as $slug => $price ) {
            if ( isset( $defaults[ $slug ] ) && is_numeric( $price ) && (float) $price > 0 ) $defaults[ $slug ] = (float) $price;
        }
    }
    return $defaults;
}

function mbp_no_price( string $slug ): ?float {
    $all = mbp_no_prices();
    return isset( $all[ $slug ] ) ? (float) $all[ $slug ] : null;
}

/** Fast avgift i NOK för provkit hem till Norge (frakt + tullhantering). */
function mbp_no_kit_fee(): float {
    $v = get_option( 'mbp_no_kit_fee', 0 );
    return ( is_numeric( $v ) && (float) $v > 0 ) ? (float) $v : 0.0;
}

/** Klinikportalens klinik i Strömstad: sparad inställning, annars första aktiva kliniken med Strömstad i namnet. */
function mbp_no_stromstad_clinic_id(): int {
    $saved = (int) get_option( 'mbp_no_stromstad_clinic_id', 0 );
    if ( $saved > 0 && function_exists( 'mbp_clinic_get' ) ) {
        $c = mbp_clinic_get( $saved );
        if ( $c && (int) ( $c['active'] ?? 0 ) === 1 ) return $saved;
    }
    if ( function_exists( 'mbp_clinic_all' ) ) {
        foreach ( mbp_clinic_all() as $c ) {
            if ( (int) ( $c['active'] ?? 0 ) === 1 && stripos( (string) ( $c['name'] ?? '' ), 'strömstad' ) !== false ) return (int) $c['id'];
        }
    }
    return 0;
}

/** Norska mobilnummer: 8 siffror som börjar på 2-9, med eller utan +47/0047. Utländska nummer med + godkänns också. Returnerar +47XXXXXXXX eller null. */
function mbp_no_phone_normalize( string $input ): ?string {
    $s = preg_replace( '/[^\d+]/', '', $input );
    if ( preg_match( '/^(?:\+47|0047)?([2-9]\d{7})$/', $s, $m ) ) return '+47' . $m[1];
    if ( preg_match( '/^\+[1-9]\d{7,14}$/', $s ) ) return $s;
    return null;
}

function mbp_no_postcode_ok( string $z ): bool {
    return (bool) preg_match( '/^\d{4}$/', trim( $z ) );
}

/**
 * Rensar klinikvalet från kassan. 'stromstad' (kliniken i klinikportalen) eller 'other' (svensk klinik, kit hem).
 * Provios plats-id är UUID; namn och ort sparas bara för personalens skull.
 * Returnerar [ 'mode' => ..., 'id' => ..., 'name' => ..., 'ort' => ... ] eller [ 'error' => text ].
 */
function mbp_no_clean_clinic_choice( array $p ): array {
    $mode = isset( $p['clinic_mode'] ) ? (string) $p['clinic_mode'] : '';
    if ( $mode === 'stromstad' ) return [ 'mode' => 'stromstad', 'id' => '', 'name' => 'Kliniken i Strömstad', 'ort' => 'Strömstad' ];
    if ( $mode !== 'other' ) return [ 'error' => 'Välj klinik.' ];

    $id = strtolower( trim( (string) ( $p['clinic_id'] ?? '' ) ) );
    if ( ! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id ) ) return [ 'error' => 'Välj klinik.' ];
    $cut  = static function ( string $s, int $n ) { $s = trim( sanitize_text_field( $s ) ); return function_exists( 'mb_substr' ) ? mb_substr( $s, 0, $n ) : substr( $s, 0, $n ); };
    $name = $cut( (string) ( $p['clinic_name'] ?? '' ), 160 );
    $ort  = $cut( (string) ( $p['clinic_ort'] ?? '' ), 80 );
    if ( $name === '' ) return [ 'error' => 'Välj klinik.' ];
    return [ 'mode' => 'other', 'id' => $id, 'name' => $name, 'ort' => $ort ];
}

/** Hjälp med tidbokning: [ 'help' => bool, 'wishes' => text (högst 300 tecken) ]. Önskemål utan kryss sparas inte. */
function mbp_no_booking_help( array $p ): array {
    $help = ! empty( $p['booking_help'] ) && in_array( strtolower( (string) $p['booking_help'] ), [ '1', 'true', 'yes', 'on' ], true );
    if ( ! $help ) return [ 'help' => false, 'wishes' => '' ];
    $w = trim( sanitize_textarea_field( (string) ( $p['booking_wishes'] ?? '' ) ) );
    $w = function_exists( 'mb_substr' ) ? mb_substr( $w, 0, 300 ) : substr( $w, 0, 300 );
    return [ 'help' => true, 'wishes' => $w ];
}

/**
 * Språk på provsvaret (obligatoriskt i norska kassan): 'sv' eller 'en'. Allt annat (tomt, 'no', båda) ger null, och kassan stoppar ordern.
 * Vi kan för tillfället bara leverera svar på svenska eller engelska.
 */
function mbp_no_report_lang( array $p ): ?string {
    $v = strtolower( trim( (string) ( $p['report_lang'] ?? '' ) ) );
    return in_array( $v, [ 'sv', 'en' ], true ) ? $v : null;
}

/** Avgift för kit hem. Standard 0 (frakten ingår i priset); ingen avgift för kliniken i Strömstad i något fall. */
function mbp_no_fee_for_mode( string $mode ): float {
    return $mode === 'other' ? mbp_no_kit_fee() : 0.0;
}

/** Rader i kundens anteckning på ordern (personalen läser den, därför på svenska). */
function mbp_no_note_lines( array $clinic, array $help, string $report_lang = '' ): array {
    $lines = [ 'Norsk beställning (NOK).' ];
    $lines[] = $clinic['mode'] === 'stromstad'
        ? 'Klinik: Kliniken i Strömstad (provtagning på kliniken, inget kit hem).'
        : 'Klinik: ' . $clinic['name'] . ( $clinic['ort'] !== '' ? ', ' . $clinic['ort'] : '' ) . ' (kit skickas hem till patienten).';
    if ( $help['help'] ) {
        $lines[] = 'Patienten vill ha hjälp med tidbokning hos vald klinik.' . ( $help['wishes'] !== '' ? ' Önskemål: ' . $help['wishes'] : '' );
    }
    if ( $report_lang !== '' ) {
        $lines[] = 'Provsvaret ska levereras på ' . ( $report_lang === 'en' ? 'engelska' : 'svenska' ) . '.';
    }
    return $lines;
}

/**
 * Sätter det norska på en ny order (före calculate_totals): valuta, land, marknad, klinik, hjälp med tidbokning, avgift för kit hem.
 * Priset på paketraden sätts av create-payment (NOK-priset), inte här.
 */
function mbp_no_apply_to_order( WC_Order $order, array $clinic, array $help, string $report_lang = '' ): void {
    $order->set_currency( 'NOK' );
    $order->update_meta_data( '_mbp_market', 'NO' );
    if ( $report_lang !== '' ) $order->update_meta_data( '_mbp_report_lang', $report_lang );

    if ( $clinic['mode'] === 'stromstad' ) {
        $cid = mbp_no_stromstad_clinic_id();
        if ( $cid > 0 ) $order->update_meta_data( '_mbp_clinic_id', $cid );
    }
    $order->update_meta_data( '_mbp_no_clinic_choice', wp_json_encode( [
        'mode' => $clinic['mode'], 'id' => $clinic['id'], 'name' => $clinic['name'], 'ort' => $clinic['ort'],
    ], JSON_UNESCAPED_UNICODE ) );

    if ( $help['help'] ) {
        $order->update_meta_data( '_mbp_booking_help', '1' );
        if ( $help['wishes'] !== '' ) $order->update_meta_data( '_mbp_booking_wishes', $help['wishes'] );
    }

    $fee = mbp_no_fee_for_mode( $clinic['mode'] );
    if ( $fee > 0 ) {
        $item = new WC_Order_Item_Fee();
        $item->set_name( 'Frakt av prøvesett til Norge' );
        $item->set_amount( $fee );
        $item->set_total( $fee );
        $item->set_tax_status( 'none' );
        $order->add_item( $item );
    }
}

/**
 * Patientens klinikval på en norsk order, till personalportalen (lista och orderdetalj). null för andra marknader.
 *  - mode 'clinic': Strömstad-kliniken (klinikportalen), provtagning på plats, inget kit hem. Är ordern kopplad till en klinik
 *    (personalen kan ha bytt) gäller klinikens namn, annars kassans val.
 *  - mode 'other': annan klinik i Sverige, kit skickas hem. Namn och ort är det patienten valde i kassan.
 *  - mode '': inget val sparat (ordrar lagda före klinikvalet fanns).
 * Önskemålen är patientens egen text (högst 300 tecken) och visas bara som text i portalen.
 */
function mbp_no_clinic_choice_view( WC_Order $order ): ?array {
    if ( mbp_portal_order_market( $order ) !== 'NO' ) return null;
    $choice = json_decode( (string) $order->get_meta( '_mbp_no_clinic_choice' ), true );
    $choice = is_array( $choice ) ? $choice : [];
    $name   = trim( (string) ( $choice['name'] ?? '' ) );
    $ort    = trim( (string) ( $choice['ort'] ?? '' ) );
    $mode   = ( $choice['mode'] ?? '' ) === 'other' ? 'other' : ( $name !== '' ? 'clinic' : '' );

    $cid = (int) $order->get_meta( '_mbp_clinic_id' );
    if ( $cid > 0 && function_exists( 'mbp_clinic_get' ) ) {
        $c = mbp_clinic_get( $cid );
        if ( $c && trim( (string) $c['name'] ) !== '' ) {
            $mode = 'clinic';
            if ( trim( (string) $c['name'] ) !== $name ) $ort = '';
            $name = trim( (string) $c['name'] );
        }
    }

    return [
        'mode'          => $mode,
        'name'          => $name,
        'ort'           => $ort,
        'bookingHelp'   => $order->get_meta( '_mbp_booking_help' ) === '1',
        'bookingWishes' => (string) $order->get_meta( '_mbp_booking_wishes' ),
        'reportLang'    => (string) $order->get_meta( '_mbp_report_lang' ),
    ];
}

/**
 * När den norska ordern är betald: flagga den för personalen och lägg en händelse i klockan om patienten vill ha hjälp med tidbokning.
 * Flagga och händelse sätts först här så att övergivna kassasessioner aldrig syns.
 */
add_action( 'woocommerce_order_status_processing', 'mbp_no_booking_help_notify', 25, 2 );
function mbp_no_booking_help_notify( $order_id, $order = null ): void {
    $order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
    if ( ! $order || mbp_portal_order_market( $order ) !== 'NO' ) return;
    if ( $order->get_meta( '_mbp_booking_help' ) !== '1' || $order->get_meta( '_mbp_booking_help_notified' ) ) return;

    $choice = json_decode( (string) $order->get_meta( '_mbp_no_clinic_choice' ), true );
    $where  = is_array( $choice ) ? trim( ( $choice['name'] ?? '' ) . ( ! empty( $choice['ort'] ) ? ', ' . $choice['ort'] : '' ) ) : '';
    $note   = 'Vill ha hjälp med tidbokning' . ( $where !== '' ? ': ' . $where : '' );
    $note   = function_exists( 'mb_substr' ) ? mb_substr( $note, 0, 140 ) : substr( $note, 0, 140 );

    $order->update_meta_data( '_mbp_booking_help_notified', current_time( 'mysql' ) );
    if ( ! $order->get_meta( '_mbp_portal_flagged' ) ) {
        $order->update_meta_data( '_mbp_portal_flagged', '1' );
        $order->update_meta_data( '_mbp_portal_flagged_by', 'Kassan' );
        $order->update_meta_data( '_mbp_portal_flagged_at', current_time( 'mysql' ) );
        $order->update_meta_data( '_mbp_portal_flagged_note', $note );
    }
    $order->save();
    $order->add_order_note( 'Patienten vill ha hjälp med tidbokning' . ( $where !== '' ? ' hos ' . $where : '' ) . '.', false );
    if ( function_exists( 'mbp_portal_insert_order_event' ) ) mbp_portal_insert_order_event( $order->get_id(), 'booking_help' );
}

/** "Klinikknamn, By" för kundmejlet, eller tom sträng om patienten inte valt en annan klinik (Strömstad eller äldre ordrar). */
function mbp_no_chosen_clinic_text( WC_Order $order ): string {
    $c = json_decode( (string) $order->get_meta( '_mbp_no_clinic_choice' ), true );
    if ( ! is_array( $c ) || ( $c['mode'] ?? '' ) !== 'other' ) return '';
    return trim( (string) ( $c['name'] ?? '' ) . ( ! empty( $c['ort'] ) ? ', ' . $c['ort'] : '' ) );
}

/** Kassans felmeddelanden på norska. Okända meddelanden returneras oförändrade. */
function mbp_no_msg( string $sv ): string {
    static $map = [
        'Fyll i alla obligatoriska fält.'                    => 'Fyll ut alle obligatoriske felt.',
        'Ogiltig e-postadress.'                               => 'Ugyldig e-postadresse.',
        'Välj språk för provsvaret.'                          => 'Velg språk for prøvesvaret (svensk eller engelsk).',
        'Ange ett giltigt mobilnummer.'                       => 'Oppgi et gyldig mobilnummer.',
        'Det valda provpaketet kunde inte hittas.'            => 'Den valgte pakken ble ikke funnet.',
        'Kunde inte skapa order.'                             => 'Kunne ikke opprette bestillingen.',
        'Betalningen kunde inte startas. Försök igen.'        => 'Betalingen kunne ikke startes. Prøv igjen.',
        'Ange en rabattkod.'                                  => 'Oppgi en rabattkode.',
        'Koden hittades inte.'                                => 'Koden ble ikke funnet.',
        'Koden har gått ut.'                                  => 'Koden er utløpt.',
        'Koden har redan använts max antal gånger.'           => 'Koden er brukt maksimalt antall ganger.',
        'Koden gäller inte för det valda paketet.'            => 'Koden gjelder ikke for den valgte pakken.',
        'Ordersumman är för låg för den här koden.'           => 'Bestillingssummen er for lav for denne koden.',
        'Ordersumman är för hög för den här koden.'           => 'Bestillingssummen er for høy for denne koden.',
        'Okänt provpaket.'                                    => 'Ukjent pakke.',
        'Ogiltigt fødselsnummer.'                             => 'Ugyldig fødselsnummer. Oppgi 11 siffer.',
        'Ogiltigt postnummer.'                                => 'Ugyldig postnummer. Oppgi 4 siffer.',
        'Välj klinik.'                                        => 'Velg klinikk.',
        'Rabattkoden gäller inte för norska beställningar.'   => 'Rabattkoden gjelder ikke for denne bestillingen.',
    ];
    return $map[ $sv ] ?? $sv;
}

/**
 * Procentkoder gäller även i Norge. Koder med fast belopp är i svenska kronor och godkänns därför inte på norska beställningar.
 * $result är svaret från mbp_portal_niptonline_coupon_check().
 */
function mbp_no_coupon_filter( array $result ): array {
    if ( empty( $result['ok'] ) || empty( $result['coupon'] ) ) return $result;
    $type = $result['coupon']->get_discount_type();
    if ( $type === 'percent' ) return $result;
    // Fasta belopp är i SEK i butiken och får inte råka gälla som NOK. De koder som uttryckligen är avsedda för norska
    // beställningar (belopp i NOK) står i optionen mbp_no_fixed_coupons (lista med koder), t.ex. wp option update mbp_no_fixed_coupons '["norge1000"]' --format=json
    $allowed = get_option( 'mbp_no_fixed_coupons', [] );
    if ( is_string( $allowed ) ) $allowed = json_decode( $allowed, true );
    $allowed = is_array( $allowed ) ? array_map( static function ( $c ) { return strtolower( trim( (string) $c ) ); }, $allowed ) : [];
    if ( $type === 'fixed_cart' && in_array( strtolower( (string) ( $result['code'] ?? '' ) ), $allowed, true ) ) return $result;
    return [ 'ok' => false, 'message' => 'Rabattkoden gäller inte för norska beställningar.' ];
}

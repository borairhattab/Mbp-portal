<?php
/**
 * Norska ordrar: två spår i personalportalen (beslut 2026-12-29).
 *
 *  A. Klinikspår (Strömstad): ordern är kopplad till en klinik i klinikportalen (_mbp_clinic_id). Inget kit skickas hem, sköterskan
 *     registrerar provtagningen. Ordern markeras färdigbehandlad (WooCommerce "completed") i samma svep som personalen markerar
 *     "Överförd till Dr.Portal", och kunden får aldrig mejlet "Prøvesettet er på vei".
 *  B. Annan klinik: kit skickas hem (som svenska ordrar). Färdigbehandlad = "Provkit skickat", mejlet är rätt.
 *
 * Gemensamt: patienten får ett mejl på norska när en tid bokats (klinikens namn, adress, datum och tid, samt påminnelse om
 * legitimasjon), och flaggan "vill ha hjälp med tidbokning" släcks när tiden är satt.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/** Klinikspår: norsk order kopplad till en klinik i klinikportalen (Strömstad). */
function mbp_no_is_clinic_track( $order ): bool {
    return $order instanceof WC_Order
        && function_exists( 'mbp_portal_order_market' ) && mbp_portal_order_market( $order ) === 'NO'
        && (int) $order->get_meta( '_mbp_clinic_id' ) > 0;
}

/** Patientens val "annan klinik" i kassan (kit hem, inget klinikkonto). */
function mbp_no_is_other_track( $order ): bool {
    if ( ! ( $order instanceof WC_Order ) || ! function_exists( 'mbp_portal_order_market' ) || mbp_portal_order_market( $order ) !== 'NO' ) return false;
    if ( (int) $order->get_meta( '_mbp_clinic_id' ) > 0 ) return false;
    $choice = json_decode( (string) $order->get_meta( '_mbp_no_clinic_choice' ), true );
    return is_array( $choice ) && ( $choice['mode'] ?? '' ) === 'other' && trim( (string) ( $choice['name'] ?? '' ) ) !== '';
}

/* ---------- Inget "prøvesettet er på vei"-mejl på klinikordrar ---------- */

add_filter( 'woocommerce_email_enabled_customer_completed_order', 'mbp_no_completed_mail_enabled', 9998, 2 );
function mbp_no_completed_mail_enabled( $enabled, $object = null ) {
    return mbp_no_is_clinic_track( $object ) ? false : $enabled;
}

/* ---------- Klinikens/valda klinikens uppgifter till bokningsmejlet och patientsidan ---------- */

/** [ namn, adress ] för platsen där patienten ska provtas. Adress kan vara tom (annan klinik utan sparad adress). */
function mbp_no_booking_place( WC_Order $order ): array {
    $cid = (int) $order->get_meta( '_mbp_clinic_id' );
    if ( $cid > 0 && function_exists( 'mbp_clinic_get' ) ) {
        $c = mbp_clinic_get( $cid );
        if ( $c && trim( (string) $c['name'] ) !== '' ) return [ trim( (string) $c['name'] ), trim( (string) ( $c['address'] ?? '' ) ) ];
    }
    $choice = json_decode( (string) $order->get_meta( '_mbp_no_clinic_choice' ), true );
    if ( ! is_array( $choice ) ) return [ '', '' ];
    $name = trim( (string) ( $choice['name'] ?? '' ) );
    $ort  = trim( (string) ( $choice['ort'] ?? '' ) );
    $addr = '';
    $id   = (string) ( $choice['id'] ?? '' );
    if ( $id !== '' && function_exists( 'mbp_provio_clinics' ) ) {
        $all = mbp_provio_clinics();
        $c   = $all[ $id ] ?? null;
        if ( is_array( $c ) ) {
            $addr = trim( implode( ', ', array_filter( [ trim( (string) ( $c['addr'] ?? '' ) ), trim( trim( (string) ( $c['zip'] ?? '' ) ) . ' ' . trim( (string) ( $c['ort'] ?? '' ) ) ) ] ) ) );
        }
    }
    if ( $addr === '' && $ort !== '' ) $addr = $ort;
    return [ $name, $addr ];
}

/** "mandag 11. januar 2027 kl. 09:30" ur "2027-01-11 09:30". */
function mbp_no_when_text( string $at ): string {
    if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})$/', $at, $m ) ) return $at;
    $days   = [ 'søndag', 'mandag', 'tirsdag', 'onsdag', 'torsdag', 'fredag', 'lørdag' ];
    $months = [ 'januar', 'februar', 'mars', 'april', 'mai', 'juni', 'juli', 'august', 'september', 'oktober', 'november', 'desember' ];
    $ts = gmmktime( 12, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1] );
    return sprintf( '%s %d. %s %d kl. %s:%s', $days[ (int) gmdate( 'w', $ts ) ], (int) $m[3], $months[ (int) $m[2] - 1 ], (int) $m[1], $m[4], $m[5] );
}

/* ---------- Bokad tid: mejl till patienten + släck "vill ha hjälp med tidbokning" ---------- */

/**
 * Anropas när personalen eller kliniken har satt (eller ändrat) en bokad tid på en norsk order.
 * Skickar bokningsmejlet (norska, niptonline.no) en gång per ny tid och släcker flaggan "Vill ha hjälp med tidbokning".
 * Svenska ordrar berörs inte. Returnerar true om mejlet skickades.
 */
function mbp_no_after_booking_set( WC_Order $order, string $at, ?string $old = null ): bool {
    if ( ! function_exists( 'mbp_portal_order_market' ) || mbp_portal_order_market( $order ) !== 'NO' ) return false;
    mbp_no_clear_booking_help( $order );

    $to = $order->get_billing_email();
    if ( ! $to || ! function_exists( 'mbp_portal_send_patient_mail' ) ) return false;
    [ $name, $addr ] = mbp_no_booking_place( $order );
    if ( $name === '' ) return false;
    // Samma tid skickas inte två gånger (t.ex. satt, borttagen och satt igen på samma tid).
    $sent_for = (string) $order->get_meta( '_mbp_booking_mail_for' );
    if ( $sent_for === $at ) return false;

    $home_kit = mbp_no_is_other_track( $order );
    $vars = [
        'clinic'  => esc_html( $name ),
        'address' => esc_html( $addr !== '' ? $addr : 'Se klinikens side' ),
        'when'    => esc_html( mbp_no_when_text( $at ) ),
        'bring'   => esc_html( $home_kit ? 'Ta med prøvesettet, returposen for forsendelse til laboratoriet og gyldig legitimasjon (pass, førerkort eller nasjonalt ID-kort). Returposen trenger du for å sende prøven til laboratoriet etter prøvetakingen.' : 'Ta med gyldig legitimasjon (pass, førerkort eller nasjonalt ID-kort).' ),
        'changed' => esc_html( $old ? 'Tidspunktet er endret. Dette er den nye timen din.' : '' ),
    ];
    $link = function_exists( 'mbp_portal_nipt_get_current_link' ) ? (string) mbp_portal_nipt_get_current_link( $order ) : '';
    $ok = mbp_portal_send_patient_mail( $order, $to, '', '', '', $link, '', '', '', 'booking_set', $vars );
    if ( $ok ) {
        $order->update_meta_data( '_mbp_booking_mail_for', $at );
        $order->update_meta_data( '_mbp_booking_mail_at', current_time( 'mysql' ) );
        $order->add_order_note( 'Bokningsmejl skickat till patienten (' . $name . ', ' . $at . ').', false );
    } else {
        $order->add_order_note( 'Bokningsmejlet kunde inte skickas till patienten (' . $name . ', ' . $at . '). Meddela tiden i chatten.', false );
    }
    $order->save();
    return (bool) $ok;
}

/** Släcker flaggan som kassan satte för "Vill ha hjälp med tidbokning". Rör inte flaggor som personalen satt själv. */
function mbp_no_clear_booking_help( WC_Order $order ): void {
    if ( $order->get_meta( '_mbp_booking_help' ) !== '1' || $order->get_meta( '_mbp_booking_help_done_at' ) ) return;
    $order->update_meta_data( '_mbp_booking_help_done_at', current_time( 'mysql' ) );
    if ( $order->get_meta( '_mbp_portal_flagged_by' ) === 'Kassan' && $order->get_meta( '_mbp_portal_flagged' ) ) {
        foreach ( [ '_mbp_portal_flagged', '_mbp_portal_flagged_by', '_mbp_portal_flagged_at', '_mbp_portal_flagged_note' ] as $k ) $order->delete_meta_data( $k );
    }
}

/* ---------- Överförd till Dr.Portal = färdigbehandlad på klinikordrar ---------- */

/**
 * Klinikspåret: när personalen markerar "Överförd till Dr.Portal" sätts ordern till färdigbehandlad (completed) i samma svep, utan mejl.
 * Kräver Provkit-ID (sköterskan registrerar det vid provtagningen; personalen kan skriva in det själv). Saknas det markeras bara Dr.Portal
 * och personalen får en varning. Ångra (sent=false) sätter tillbaka ordern till Behandlas om det var vi som färdigbehandlade den.
 *
 * @return array{completed:bool,warning:?string}
 */
function mbp_no_dr_portal_completes( WC_Order $order, bool $sent, string $operator_name ): array {
    $none = [ 'completed' => false, 'warning' => null ];
    if ( ! mbp_no_is_clinic_track( $order ) ) return $none;

    if ( $sent ) {
        if ( $order->get_status() === 'completed' ) return [ 'completed' => true, 'warning' => null ];
        if ( $order->get_status() !== 'processing' ) return $none; // avbruten/återbetald m.m.: rör inte
        if ( trim( (string) $order->get_meta( '_mbp_kit_id' ) ) === '' ) {
            return [ 'completed' => false, 'warning' => 'Provkit-ID saknas, så ordern markerades inte som färdigbehandlad. Fyll i Provkit-ID och markera Provtaget på kliniken.' ];
        }
        $order->update_meta_data( '_mbp_completed_by_dr_portal', current_time( 'mysql' ) );
        $order->update_status( 'completed', 'Färdigbehandlad (provtaget på kliniken) när ' . $operator_name . ' markerade Överförd till Dr.Portal. Inget kundmejl skickas.' );
        return [ 'completed' => true, 'warning' => null ];
    }

    if ( $order->get_meta( '_mbp_completed_by_dr_portal' ) && $order->get_status() === 'completed' ) {
        $order->delete_meta_data( '_mbp_completed_by_dr_portal' );
        $order->update_status( 'processing', 'Tillbaka till Behandlas: ' . $operator_name . ' tog bort Överförd till Dr.Portal.' );
    }
    return $none;
}

/* ---------- Provsvars-SMS på norska (fødselsnummer 11 siffer) ---------- */

/** Norsk text till provsvars-SMS, eller null för svenska ordrar. */
function mbp_no_result_sms_text( WC_Order $order ): ?string {
    if ( ! function_exists( 'mbp_portal_order_market' ) || mbp_portal_order_market( $order ) !== 'NO' ) return null;
    $name = function_exists( 'mbp_tel_sms_first_name' ) ? mbp_tel_sms_first_name( (string) $order->get_billing_first_name() ) : '';
    return ( $name !== '' ? 'Hei ' . $name . '!' : 'Hei!' ) . "\n"
        . 'Prøvesvaret ditt er klart. Det er sendt til deg i en passordbeskyttet e-post fra Life Genomics. Passordet ditt er fødselsnummeret ditt, 11 siffer uten bindestrek.' . "\n"
        . "Vennlig hilsen\n"
        . 'Nipt Online';
}

/** Felmeddelande vid fel personnummer: 11 siffer för norska ordrar, annars 10. */
function mbp_no_wrong_pnr_text( WC_Order $order ): string {
    return function_exists( 'mbp_portal_order_market' ) && mbp_portal_order_market( $order ) === 'NO'
        ? 'Fødselsnummeret stemmer ikke. Oppgi 11 siffer uten bindestrek.'
        : 'Personnumret stämmer inte. Ange 10 siffror utan bindestreck.';
}

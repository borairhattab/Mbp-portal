<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   SKRIV REMISS (niptonline)
   GET /orders/{id}/referral-prefill samlar underlaget till formuläret i portalen. PDF:en byggs i
   webbläsaren och sparas i det befintliga remiss-facket (niptonline-delivery.php).
   Här sparas ingenting. Läsning av personnummer och hälsodeklaration loggas.
   ============================================================= */

const MBP_REF_UNIT     = "Nipt Online\nGalenius Health AB\nGamla vägen 1\n426 77 Västra Frölunda";
const MBP_REF_QUESTION = 'Förhöjd sannolikhet för ___ vid NIPT. Tacksam för bedömning och vidare utredning.';

/** Vilka svar ur hälsodeklarationen som får följa med i anamnesen (ägarens val). BMI räknas separat. */
const MBP_REF_HD_BLOCKS = [
    'Aktuell graviditet'               => [ 'edd', 'fetus_count', 'ivf', 'heparin', 'last_ultrasound_date', 'previous_screening', 'reveal_fetal_sex' ],
    'Tidigare graviditeter och födslar' => [ 'gravida', 'para', 'genetic_affected_pregnancy', 'family_genetic_history' ],
];

function mbp_portal_register_referral_routes(): void {
    register_rest_route( 'mbp/v1', '/orders/(?P<id>\d+)/referral-prefill', [
        'methods' => 'GET', 'callback' => 'mbp_ref_route_prefill', 'permission_callback' => 'mbp_portal_auth_required',
    ] );
}

/** Kliniska rubriker i remissen där formulärets fråga är ställd till patienten. */
const MBP_REF_LABELS = [ 'heparin' => 'Behandling med heparin eller heparinanalog', 'reveal_fetal_sex' => 'Önskar veta fostrets kön' ];

/** Svaret på en fråga som text, inklusive följdfråga och "Mer info". '' om obesvarad. */
function mbp_ref_answer( array $field, array $a ): string {
    $raw = $a[ $field['key'] ] ?? '';
    if ( $raw === '' || $raw === null ) return '';
    $out = $field['type'] === 'yesno' ? ( MBP_HD_YESNO_OPTIONS[ $raw ] ?? (string) $raw ) : (string) $raw;

    foreach ( [ $field['yes_followup'] ?? null, $field['value_followup'] ?? null ] as $fu ) {
        if ( $fu && ! empty( $a[ $fu['key'] ] ) ) $out .= ' (' . $fu['label'] . ': ' . $a[ $fu['key'] ] . ')';
    }
    $info = trim( (string) ( $a[ $field['key'] . '_info' ] ?? '' ) );
    if ( $info !== '' ) $out .= ' – ' . $info;
    return $out;
}

function mbp_ref_bmi( array $a ): string {
    $h = (float) ( $a['height_cm'] ?? 0 );
    $w = (float) ( $a['weight_kg'] ?? 0 );
    return ( $h > 0 && $w > 0 ) ? number_format( $w / ( ( $h / 100 ) ** 2 ), 1, ',', '' ) : '';
}

/** Anamnestexten. $answers = null när deklaration saknas. */
function mbp_ref_anamnes( ?array $answers, string $analysis, string $sampling_date ): string {
    $lines = [];
    if ( $analysis !== '' ) $lines[] = 'Analys: ' . $analysis;
    $lines[] = 'Provtagningsdatum: ' . ( $sampling_date !== '' ? $sampling_date : '' );

    $edd = (string) ( $answers['edd'] ?? '' );
    $ga  = '';
    if ( $sampling_date !== '' && $edd !== '' ) {
        $g = mbp_hd_ga_from_edd( $edd, $sampling_date );
        if ( $g['days'] > 0 ) $ga = $g['weeks'] . '+' . $g['d'] . ' (beräknad utifrån beräknad förlossning ' . $edd . ')';
    }
    $lines[] = 'Graviditetsvecka vid provtagning: ' . $ga;
    if ( $answers === null ) return implode( "\n", $lines );

    $fields = [];
    foreach ( mbp_hd_schema() as $section ) foreach ( $section['fields'] as $f ) $fields[ $f['key'] ] = $f;

    foreach ( MBP_REF_HD_BLOCKS as $title => $keys ) {
        $block = [];
        foreach ( $keys as $key ) {
            if ( ! isset( $fields[ $key ] ) ) continue;
            $val = mbp_ref_answer( $fields[ $key ], $answers );
            if ( $val === '' ) continue;
            $label   = MBP_REF_LABELS[ $key ] ?? rtrim( $fields[ $key ]['label'], ':' );
            $block[] = $label . ( str_ends_with( $label, '?' ) ? ' ' : ': ' ) . $val;
        }
        if ( $block ) { $lines[] = ''; $lines[] = $title; array_push( $lines, ...$block ); }
    }

    $bmi = mbp_ref_bmi( $answers );
    if ( $bmi !== '' ) { $lines[] = ''; $lines[] = 'BMI: ' . $bmi; }
    return implode( "\n", $lines );
}

function mbp_ref_format_pnr( string $raw ): string {
    $d = preg_replace( '/\D/', '', $raw );
    if ( strlen( $d ) === 12 ) return substr( $d, 0, 8 ) . '-' . substr( $d, 8 );
    if ( strlen( $d ) === 10 ) return substr( $d, 0, 6 ) . '-' . substr( $d, 6 );
    return trim( $raw );
}

function mbp_ref_route_prefill( WP_REST_Request $req ) {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! mbp_dl_is_niptonline( $order ) ) return new WP_Error( 'mbp_not_found', 'Ordern hittades inte (gäller bara niptonline-ordrar).', [ 'status' => 404 ] );

    $me = mbp_portal_get_current_user();
    if ( ! $me || ! in_array( $me['role'], [ 'agare', 'lakare' ], true ) ) {
        return new WP_Error( 'mbp_forbidden', 'Bara ägare och läkare kan skriva remiss.', [ 'status' => 403 ] );
    }

    $doctor_id = (int) $order->get_meta( '_mbp_portal_assignee' );
    $doctor    = $doctor_id ? mbp_portal_get_user_by_id( $doctor_id ) : null;
    if ( ! $doctor ) return new WP_Error( 'mbp_no_assignee', 'Välj ansvarig läkare på ordern först. Remitterande läkare tas därifrån.', [ 'status' => 409 ] );

    $warnings = [];

    $answers = null;
    $enc     = (string) $order->get_meta( '_mbp_hd_enc' );
    if ( $enc !== '' ) {
        $json    = mbp_portal_decrypt_hd( $enc );
        $decoded = $json !== null ? json_decode( $json, true ) : null;
        if ( is_array( $decoded ) ) {
            $answers = $decoded;
            mbp_portal_write_extended_log( 'HD-DEKRYPTERING', $order->get_id(), $me );
        } else {
            $warnings[] = 'Hälsodeklarationen kunde inte läsas.';
        }
    } else {
        $warnings[] = 'Ingen hälsodeklaration finns på ordern. Fyll i anamnesen för hand.';
    }

    $pnr     = '';
    $pnr_enc = (string) $order->get_meta( '_mbp_pnr_enc' );
    if ( $pnr_enc !== '' ) {
        $plain = mbp_portal_decrypt_pnr( $pnr_enc );
        if ( $plain ) {
            $pnr = (string) $plain;
            mbp_portal_write_extended_log( 'PNR-DEKRYPTERING', $order->get_id(), $me );
        }
    }
    $hd_pnr = (string) ( $answers['personnummer'] ?? '' );
    if ( $pnr === '' && $hd_pnr !== '' ) {
        $pnr        = $hd_pnr;
        $warnings[] = 'Ordern saknar personnummer, så det är hämtat ur hälsodeklarationen. Patienten kan då inte öppna remissen på sin sida.';
    } elseif ( $pnr === '' ) {
        $warnings[] = 'Personnummer saknas. Skriv in det för hand.';
    } elseif ( $hd_pnr !== '' && substr( preg_replace( '/\D/', '', $pnr ), -10 ) !== substr( preg_replace( '/\D/', '', $hd_pnr ), -10 ) ) {
        $warnings[] = 'Personnumret på ordern skiljer sig från det i hälsodeklarationen. Kontrollera.';
    }

    $sampling = (string) $order->get_meta( '_mbp_sampling_date' );
    if ( $sampling === '' ) $warnings[] = 'Patienten har inte rapporterat provtagningstid. Fyll i datum och graviditetsvecka för hand.';

    $items = [];
    foreach ( $order->get_items() as $item ) $items[] = $item->get_name();

    $address = array_filter( [
        $order->get_billing_address_1(),
        $order->get_billing_address_2(),
        trim( $order->get_billing_postcode() . ' ' . $order->get_billing_city() ),
    ] );
    $phone = $order->get_billing_phone();
    if ( $phone === '' && method_exists( $order, 'get_shipping_phone' ) ) $phone = $order->get_shipping_phone();

    mbp_portal_write_extended_log( 'REMISS-UNDERLAG', $order->get_id(), $me );

    $title = trim( (string) ( $doctor['title'] ?? '' ) );
    return rest_ensure_response( [
        'orderNumber' => (string) $order->get_order_number(),
        'unit'        => MBP_REF_UNIT,
        'doctor'      => $doctor['name'] . ( $title !== '' ? ', ' . $title : '' ),
        'receiver'    => '',
        'pnr'         => mbp_ref_format_pnr( $pnr ),
        'name'        => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
        'address'     => implode( "\n", $address ),
        'phone'       => (string) $phone,
        'question'    => MBP_REF_QUESTION,
        'date'        => wp_date( 'Y-m-d' ),
        'anamnes'     => mbp_ref_anamnes( $answers, implode( ', ', $items ), $sampling ),
        'warnings'    => $warnings,
    ] );
}

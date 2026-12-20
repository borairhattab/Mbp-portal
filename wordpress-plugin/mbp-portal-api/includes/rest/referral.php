<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   SKRIV REMISS (niptonline)
   GET /orders/{id}/referral-prefill samlar underlaget till formuläret i portalen. PDF:en byggs i
   webbläsaren och sparas i det befintliga remiss-facket (niptonline-delivery.php).
   Här sparas ingenting. Läsning av personnummer och hälsodeklaration loggas.
   ============================================================= */

const MBP_REF_UNIT     = "Nipt Online\nGalenius Health AB\nGamla vägen 1\n426 77 Västra Frölunda";
/* Mallarna (ägarens texter) byggs i mbp_ref_templates(). `___` = måste fyllas i innan remissen kan sparas. */
const MBP_REF_QUESTION_INCONCLUSIVE = 'Inkonklusivt NIPT. Fostermedicinsk bedömning och utredning?';
const MBP_REF_QUESTION_HIGH_RISK    = 'Högrisk NIPT. Fostermedicinsk bedömning och utredning?';

/** Ja-svar här gör att "Tidigare frisk" bör kontrolleras. Visas som varning i formuläret, aldrig i remissen. */
const MBP_REF_HEALTH_KEYS = [ 'cancer_history', 'chromosomal_carrier', 'serum_albumin', 'cellular_immunotherapy', 'stem_cell_therapy', 'transplant', 'blood_transfusion' ];

function mbp_portal_register_referral_routes(): void {
    register_rest_route( 'mbp/v1', '/orders/(?P<id>\d+)/referral-prefill', [
        'methods' => 'GET', 'callback' => 'mbp_ref_route_prefill', 'permission_callback' => 'mbp_portal_auth_required',
    ] );
}

function mbp_ref_bmi( array $a ): string {
    $h = (float) ( $a['height_cm'] ?? 0 );
    $w = (float) ( $a['weight_kg'] ?? 0 );
    return ( $h > 0 && $w > 0 ) ? number_format( $w / ( ( $h / 100 ) ** 2 ), 1, ',', '' ) : '';
}

/** "1 december" (år bara om det inte är samma som remissens). '___' om datum saknas. */
function mbp_ref_date_text( string $date, string $today ): string {
    if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) ) return '___';
    $months = [ 'januari', 'februari', 'mars', 'april', 'maj', 'juni', 'juli', 'augusti', 'september', 'oktober', 'november', 'december' ];
    $out    = (int) $m[3] . ' ' . $months[ (int) $m[2] - 1 ];
    return $m[1] === substr( $today, 0, 4 ) ? $out : $out . ' ' . $m[1];
}

/** Graviditetsvecka "12+3" ett visst datum, '___' om den inte kan räknas. */
function mbp_ref_ga_text( string $edd, string $date ): string {
    if ( $edd === '' || $date === '' ) return '___';
    $g = mbp_hd_ga_from_edd( $edd, $date );
    return $g['days'] > 0 ? $g['weeks'] . '+' . $g['d'] : '___';
}

/**
 * Första och senaste provtagningsdatum. Vid "Nytt kit" sparas det gamla datumet i orderns historik.
 * Utan historik är den rapporterade provtagningen den första och omtaget okänt.
 * Returnerar [ första, andra, antal provtagningar ].
 */
function mbp_ref_sampling_dates( array $history, string $current ): array {
    if ( ! $history ) return [ $current, '', 1 ];
    $oldest = end( $history ); // historiken är nyast först
    return [ (string) ( $oldest['samplingDate'] ?? '' ), $current, count( $history ) + 1 ];
}

/** Meningarna som är gemensamma för mallarna: patienten, graviditeten idag, ärftlighet och BMI. */
function mbp_ref_intro( array $a, string $today ): array {
    $edd  = (string) ( $a['edd'] ?? '' );
    $num  = static fn( $k ) => isset( $a[ $k ] ) && $a[ $k ] !== '' ? (string) (int) $a[ $k ] : '___';
    $info = static function ( $k ) use ( $a ) {
        $t = rtrim( trim( (string) ( $a[ $k . '_info' ] ?? '' ) ), '.' );
        return $t !== '' ? ': ' . $t : '';
    };

    $s   = [];
    $s[] = 'Tidigare frisk kvinna, ' . $num( 'para' ) . ' para, ' . $num( 'gravida' ) . ' gravida.';
    $s[] = 'Idag gravid i v ' . mbp_ref_ga_text( $edd, $today ) . '.';
    if ( ( $a['fetus_count'] ?? '' ) === '2' ) $s[] = 'Tvillinggraviditet.';
    if ( ( $a['ivf'] ?? '' ) === 'ja' ) $s[] = 'IVF-graviditet' . ( ! empty( $a['ivf_egg_source'] ) ? ' (' . mb_strtolower( $a['ivf_egg_source'] ) . ')' : '' ) . '.';
    if ( ( $a['heparin'] ?? '' ) === 'ja' ) $s[] = 'Behandlas med heparin.';

    $family = (string) ( $a['family_genetic_history'] ?? '' );
    if ( $family === 'ja' )         $s[] = 'Ärftlighet för genetisk sjukdom' . $info( 'family_genetic_history' ) . '.';
    elseif ( $family === 'nej' )    $s[] = 'Ingen känd ärftlighet för genetisk sjukdom.';
    elseif ( $family === 'vet_ej' ) $s[] = 'Oklar ärftlighet för genetisk sjukdom.';
    else                            $s[] = 'Ärftlighet för genetisk sjukdom: ___.';
    if ( ( $a['genetic_affected_pregnancy'] ?? '' ) === 'ja' ) $s[] = 'Tidigare graviditet påverkad av genetisk sjukdom' . $info( 'genetic_affected_pregnancy' ) . '.';

    $s[] = 'BMI ' . ( mbp_ref_bmi( $a ) ?: '___' ) . '.';
    return $s;
}

/** "Patienten har gjort NIPT ... och var då gravid i v X." */
function mbp_ref_nipt_sentence( array $a, string $date, string $today ): string {
    return 'Patienten har gjort NIPT via Life Genomics labb i Göteborg den ' . mbp_ref_date_text( $date, $today )
        . ' och var då gravid i v ' . mbp_ref_ga_text( (string) ( $a['edd'] ?? '' ), $date ) . '.';
}

function mbp_ref_letter( array $sentences, string $reason ): string {
    return "Bäste kollega!\n\n" . implode( ' ', $sentences )
        . "\n\nEnligt rådande nationella riktlinjer bör patienten remitteras till specialistmödravård för fostermedicinsk utredning vid " . $reason . '.'
        . "\n\nTacksam för bedömning och utredning!";
}

/**
 * Underlaget till "Tom remiss": hälsodeklarationen rad för rad och provtagningsdatumen, ingen löptext.
 * Namn, kontaktuppgifter och personnummer står redan i patientrutorna. Önskemål om att veta fostrets
 * kön tas aldrig med.
 */
function mbp_ref_raw_text( array $a, array $history, string $current, string $current_time ): string {
    $lines = [];
    $line  = static function ( string $label, string $value ) use ( &$lines ) {
        $lines[] = $label . ( str_ends_with( $label, '?' ) ? ' ' : ': ' ) . $value;
    };
    foreach ( $a ? mbp_hd_schema() : [] as $section_key => $section ) {
        if ( $section_key === 'patient' ) continue;
        foreach ( $section['fields'] as $f ) {
            if ( in_array( $f['key'], [ 'personnummer', 'reveal_fetal_sex' ], true ) ) continue;
            $v = (string) ( $a[ $f['key'] ] ?? '' );
            if ( $v === '' ) continue;
            $line( $f['label'], $f['type'] === 'yesno' ? ( MBP_HD_YESNO_OPTIONS[ $v ] ?? $v ) : $v );
            $info = trim( (string) ( $a[ $f['key'] . '_info' ] ?? '' ) );
            if ( $info !== '' ) $line( 'Mer info', $info );
            foreach ( [ 'yes_followup', 'value_followup' ] as $kind ) {
                $fu = $f[ $kind ] ?? null;
                if ( $fu && (string) ( $a[ $fu['key'] ] ?? '' ) !== '' ) $line( $fu['label'], (string) $a[ $fu['key'] ] );
            }
            if ( $f['key'] === 'weight_kg' && mbp_ref_bmi( $a ) !== '' ) $line( 'BMI', mbp_ref_bmi( $a ) );
        }
    }

    $samples = [];
    foreach ( array_reverse( $history ) as $h ) $samples[] = [ (string) ( $h['samplingDate'] ?? '' ), (string) ( $h['samplingTime'] ?? '' ) ];
    $samples[] = [ $current, $current_time ];
    if ( $lines ) $lines[] = '';
    foreach ( $samples as $i => [ $date, $time ] ) {
        $value = 'ej rapporterad';
        if ( $date !== '' ) {
            $ga    = mbp_ref_ga_text( (string) ( $a['edd'] ?? '' ), $date );
            $value = $date . ( $time !== '' ? ' kl ' . $time : '' ) . ( $ga !== '___' ? ' (v ' . $ga . ')' : '' );
        }
        $line( count( $samples ) > 1 ? 'Provtagning ' . ( $i + 1 ) : 'Provtagningsdatum', $value );
    }
    return implode( "\n", $lines );
}

/** Mallarna, färdigifyllda, med de varningar som gäller just den mallen. $a = [] när deklaration saknas. */
function mbp_ref_templates( array $a, array $history, string $current, string $today, string $current_time = '' ): array {
    [ $first, $second, $count ] = mbp_ref_sampling_dates( $history, $current );
    $edd    = (string) ( $a['edd'] ?? '' );
    $health = mbp_ref_health_warning( $a ); // gäller bara mallarna som säger "Tidigare frisk"

    // Inkonklusivt: första provet och omtaget.
    $w = [];
    if ( $first === '' )      $w[] = 'Datum för första provtagningen saknas. Fyll i datum och graviditetsvecka för hand.';
    if ( $count === 1 )       $w[] = 'Ordern har bara en provtagning (inget nytt kit registrerat). Fyll i eller stryk meningen om omtaget.';
    elseif ( $second === '' ) $w[] = 'Omtaget har ingen rapporterad provtagningstid. Fyll i för hand.';
    if ( $count > 2 )         $w[] = 'Ordern har ' . $count . ' provtagningar. Mallen nämner bara den första och den senaste.';
    if ( $health !== '' )     $w[] = $health;
    $s   = mbp_ref_intro( $a, $today );
    $s[] = mbp_ref_nipt_sentence( $a, $first, $today );
    $s[] = 'Provet var inkonklusivt och nytt prov togs i v ' . mbp_ref_ga_text( $edd, $second ) . ' den ' . mbp_ref_date_text( $second, $today ) . '.';
    $s[] = 'Detta var också inkonklusivt.';
    $inconclusive = [ 'key' => 'inkonklusiv', 'label' => 'Inkonklusivt NIPT', 'question' => MBP_REF_QUESTION_INCONCLUSIVE,
        'anamnes' => mbp_ref_letter( $s, 'inkonklusivt NIPT' ), 'warnings' => $w ];

    // Högrisk: det senaste provet är det som gett svaret.
    $latest = $count > 1 ? $second : $first;
    $w = [];
    if ( $latest === '' ) $w[] = 'Datum för provtagningen saknas. Fyll i datum och graviditetsvecka för hand.';
    if ( $count > 1 )     $w[] = 'Ordern har ' . $count . ' provtagningar. Högriskmallen nämner bara den senaste.';
    if ( $health !== '' ) $w[] = $health;
    $s   = mbp_ref_intro( $a, $today );
    $s[] = mbp_ref_nipt_sentence( $a, $latest, $today );
    $s[] = 'Provet har visat hög risk för ___.';
    $high = [ 'key' => 'hogrisk', 'label' => 'Högrisk NIPT', 'question' => MBP_REF_QUESTION_HIGH_RISK,
        'anamnes' => mbp_ref_letter( $s, 'högrisk NIPT' ), 'warnings' => $w ];

    // Tom remiss: bara underlaget, läkaren skriver själv.
    $empty = [ 'key' => 'tom', 'label' => 'Tom remiss', 'question' => '', 'anamnes' => mbp_ref_raw_text( $a, $history, $current, $current_time ),
        'warnings' => $a ? [ 'Hela hälsodeklarationen är inklistrad i anamnesen. Stryk det som mottagaren inte behöver innan du sparar.' ] : [] ];

    return [ $inconclusive, $high, $empty ];
}

/** Varning om deklarationen har ja-svar som talar emot "Tidigare frisk". '' annars. */
function mbp_ref_health_warning( array $a ): string {
    $hits = [];
    foreach ( mbp_hd_schema() as $section ) foreach ( $section['fields'] as $f ) {
        if ( in_array( $f['key'], MBP_REF_HEALTH_KEYS, true ) && ( $a[ $f['key'] ] ?? '' ) === 'ja' ) $hits[] = rtrim( $f['label'], '?:' );
    }
    return $hits ? 'Mallen säger "Tidigare frisk", men deklarationen har ja på: ' . implode( '; ', $hits ) . '. Kontrollera anamnesen.' : '';
}

function mbp_ref_format_pnr( string $raw ): string {
    $d = preg_replace( '/\D/', '', $raw );
    if ( strlen( $d ) === 12 ) return substr( $d, 0, 8 ) . '-' . substr( $d, 8 );
    if ( strlen( $d ) === 11 ) return substr( $d, 0, 6 ) . '-' . substr( $d, 6 );
    if ( strlen( $d ) === 10 ) return substr( $d, 0, 6 ) . '-' . substr( $d, 6 );
    return trim( $raw );
}

/**
 * Vem remissen gäller. Hälsodeklarationen är ifylld av patienten själv och har företräde: ordern kan vara lagd av någon annan
 * (annat namn och personnummer på köpet). Ren funktion (testas utan WordPress).
 * $order: [ 'name', 'pnr' ]. $hd: [ 'name', 'pnr', 'phone' ] eller null (ingen läsbar hälsodeklaration).
 * Returnerar [ 'name', 'pnr', 'phone' (tom = använd ordern), 'source' => 'halsodeklaration'|'order', 'warnings' => [] ].
 */
function mbp_ref_identity( array $order, ?array $hd ): array {
    $digits   = static fn( string $v ) => preg_replace( '/\D/', '', $v );
    $o_pnr    = trim( (string) ( $order['pnr'] ?? '' ) );
    $h_pnr    = $hd ? trim( (string) ( $hd['pnr'] ?? '' ) ) : '';
    $warnings = [];
    if ( $h_pnr !== '' ) {
        $same = $o_pnr !== '' && substr( $digits( $o_pnr ), -10 ) === substr( $digits( $h_pnr ), -10 );
        if ( $o_pnr === '' ) {
            $warnings[] = 'Ordern saknar personnummer, så personnumret och namnet är hämtade ur hälsodeklarationen. Patienten kan då inte öppna remissen på sin sida.';
        } elseif ( ! $same ) {
            $warnings[] = 'Ordern är lagd på en annan person än hälsodeklarationen. Remissen är förifylld med hälsodeklarationens namn och personnummer. Adressen är från ordern: kontrollera den.';
        }
        $h_name = trim( (string) ( $hd['name'] ?? '' ) );
        if ( $same && $h_name !== '' && mb_strtolower( $h_name ) !== mb_strtolower( trim( (string) ( $order['name'] ?? '' ) ) ) && trim( (string) ( $order['name'] ?? '' ) ) !== '' ) {
            $warnings[] = 'Namnet i hälsodeklarationen skiljer sig från namnet på ordern. Remissen är förifylld med hälsodeklarationens.';
        }
        return [ 'name' => $h_name !== '' ? $h_name : trim( (string) ( $order['name'] ?? '' ) ), 'pnr' => $h_pnr, 'phone' => $same ? '' : trim( (string) ( $hd['phone'] ?? '' ) ),
                 'source' => 'halsodeklaration', 'warnings' => $warnings ];
    }
    if ( $o_pnr === '' ) $warnings[] = 'Personnummer saknas. Skriv in det för hand.';
    return [ 'name' => trim( (string) ( $order['name'] ?? '' ) ), 'pnr' => $o_pnr, 'phone' => '', 'source' => 'order', 'warnings' => $warnings ];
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
    $idn = mbp_ref_identity(
        [ 'name' => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ), 'pnr' => $pnr ],
        is_array( $answers ) ? [ 'name' => trim( (string) ( $answers['first_name'] ?? '' ) . ' ' . (string) ( $answers['last_name'] ?? '' ) ), 'pnr' => (string) ( $answers['personnummer'] ?? '' ), 'phone' => (string) ( $answers['phone'] ?? '' ) ] : null
    );
    foreach ( $idn['warnings'] as $w ) $warnings[] = $w;

    $today = wp_date( 'Y-m-d' );
    $address = array_filter( [
        $order->get_billing_address_1(),
        $order->get_billing_address_2(),
        trim( $order->get_billing_postcode() . ' ' . $order->get_billing_city() ),
    ] );
    $phone = $order->get_billing_phone();
    if ( $phone === '' && method_exists( $order, 'get_shipping_phone' ) ) $phone = $order->get_shipping_phone();
    if ( $idn['phone'] !== '' ) $phone = $idn['phone'];   // ordern är lagd på någon annan: patientens eget nummer ur hälsodeklarationen

    mbp_portal_write_extended_log( 'REMISS-UNDERLAG', $order->get_id(), $me );

    $title = trim( (string) ( $doctor['title'] ?? '' ) );
    return rest_ensure_response( [
        'orderNumber' => (string) $order->get_order_number(),
        'unit'        => MBP_REF_UNIT,
        'doctor'      => $doctor['name'] . ( $title !== '' ? ', ' . $title : '' ),
        'receiver'    => '',
        'pnr'         => mbp_ref_format_pnr( $idn['pnr'] ),
        'name'        => $idn['name'],
        'address'     => implode( "\n", $address ),
        'phone'       => (string) $phone,
        'date'        => $today,
        'templates'   => mbp_ref_templates( $answers ?? [], mbp_portal_kit_history( $order ), (string) $order->get_meta( '_mbp_sampling_date' ), $today, (string) $order->get_meta( '_mbp_sampling_time' ) ),
        'warnings'    => $warnings,
    ] );
}

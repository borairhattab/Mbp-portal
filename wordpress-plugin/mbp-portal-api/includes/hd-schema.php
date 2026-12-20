<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   HÄLSODEKLARATION – FORMULÄRSCHEMA
   Delas mellan den publika formulärsidan (shortcode-health-declaration.php,
   renderar fälten) och REST-valideringen (rest/health-declaration.php,
   litar ALDRIG på klientvalidering). Redigera fritt här – inget
   byggsteg krävs.
   ============================================================= */

// Graviditetslängd i dagar (vecka*7 + dag): 4+0 = 28 dagar, 42+6 = 300 dagar. Beräknat förlossningsdatum = 280 dagar.
const MBP_HD_GA_MIN_DAYS = 28;
const MBP_HD_GA_MAX_DAYS = 300;

/**
 * Graviditetslängd idag utifrån beräknat förlossningsdatum (ÅÅÅÅ-MM-DD).
 * Ren datumaritmetik i UTC (inga sommartidsfel): ga = 280 - (edd - idag) dagar.
 * Samma formel finns i formulärens JS (funktionen hdGaFromEdd, i alla tre formulär: hälsodeklarationssidan,
 * patientsidan på minablodprover.se och patientsidan på niptonline.se) – ändra dem tillsammans.
 * Returnerar [ 'days' => total dagar, 'weeks' => vecka, 'd' => dag ].
 */
function mbp_hd_ga_from_edd( string $edd, ?string $today = null ): array {
    $today = $today ?: wp_date( 'Y-m-d' );
    $diff  = (int) round( ( strtotime( $edd . ' 00:00:00 UTC' ) - strtotime( $today . ' 00:00:00 UTC' ) ) / DAY_IN_SECONDS );
    $ga    = 280 - $diff;
    return [ 'days' => $ga, 'weeks' => intdiv( $ga, 7 ), 'd' => $ga % 7 ];
}

function mbp_hd_schema(): array {
    // Gränser som både formuläret (min/max-attribut) och servern (validering) använder.
    $today      = wp_date( 'Y-m-d' );
    // Beräknat förlossningsdatum måste motsvara graviditetsvecka 4+0 till 42+6 idag (se mbp_hd_ga_from_edd()).
    $edd_min    = wp_date( 'Y-m-d', time() - ( MBP_HD_GA_MAX_DAYS - 280 ) * DAY_IN_SECONDS );
    $edd_max    = wp_date( 'Y-m-d', time() + ( 280 - MBP_HD_GA_MIN_DAYS ) * DAY_IN_SECONDS );
    $us_min     = wp_date( 'Y-m-d', time() - 400 * DAY_IN_SECONDS );

    return [
        'patient' => [
            'title'  => 'Information om dig',
            'fields' => [
                [ 'key' => 'first_name', 'label' => 'Förnamn',   'type' => 'text',  'required' => true ],
                [ 'key' => 'last_name',  'label' => 'Efternamn', 'type' => 'text',  'required' => true ],
                [ 'key' => 'phone',      'label' => 'Telefon',   'type' => 'tel',   'required' => true ],
                [ 'key' => 'email',      'label' => 'E-post',    'type' => 'email', 'required' => true, 'locked' => true ],
            ],
        ],
        'additional' => [
            'title'  => 'Ytterligare information om dig',
            'fields' => [
                [ 'key' => 'height_cm',    'label' => 'Längd (cm)',     'type' => 'number', 'required' => true, 'min' => 100, 'max' => 230 ],
                [ 'key' => 'weight_kg',    'label' => 'Vikt (kg)',      'type' => 'number', 'required' => true, 'min' => 30, 'max' => 250 ],
                [ 'key' => 'personnummer', 'label' => 'Personnummer',   'type' => 'text',   'required' => true, 'validate' => 'personnummer' ],
            ],
        ],
        'pregnancy' => [
            'title'  => 'Aktuell graviditet',
            'fields' => [
                // Patienten anger bara beräknat förlossningsdatum. Formuläret räknar ut graviditetsveckan och
                // låter patienten bekräfta den (ga_check) – fältet edd_confirmed skickas med och kontrolleras av servern.
                [ 'key' => 'edd',                   'label' => 'Beräknat förlossningsdatum', 'type' => 'date',   'required' => true, 'min' => $edd_min, 'max' => $edd_max, 'ga_check' => true ],
                [ 'key' => 'fetus_count',           'label' => 'Antal foster', 'type' => 'radio', 'options' => [ '1', '2' ], 'required' => true,
                    // Visas och krävs bara vid 2 foster. Fylls INTE i automatiskt i Doctors Portal (korionicitet) – personalen gör det själv.
                    'value_followup' => [ 'when' => '2', 'key' => 'separate_placentas', 'label' => 'Vet du om fostren har varsin moderkaka?', 'options' => [ 'Ja', 'Nej', 'Vet ej' ] ],
                ],
                [ 'key' => 'ivf',                   'label' => 'IVF', 'type' => 'yesno', 'required' => true,
                    'yes_followup' => [ 'key' => 'ivf_egg_source', 'label' => 'Äggkälla', 'options' => [ 'Eget ägg', 'Donatorägg' ] ],
                ],
                [ 'key' => 'heparin',               'label' => 'Genomgår du behandling med heparin eller heparinanalog (t.ex. heparin, enoxaparin,..)?', 'type' => 'yesno', 'required' => true,
                    'yes_warning' => 'Det är viktigt att inte ta sprutan 24 timmar innan provtagningen. Därför måste en individuell plan läggas upp tillsammans med din läkare på Nipt Online.',
                ],
                [ 'key' => 'last_ultrasound_date',  'label' => 'Datum för senaste ultraljudsundersökning', 'type' => 'date', 'required' => false, 'min' => $us_min, 'max' => $today ],
                [ 'key' => 'previous_screening',    'label' => 'Tidigare screeningtest', 'type' => 'select', 'options' => [ 'Inget test utfört', 'KUB', 'Viabilitetsultraljud' ], 'required' => true ],
                [ 'key' => 'reveal_fetal_sex',      'label' => 'Vill du veta fostrets kön?', 'type' => 'radio', 'options' => [ 'Ja', 'Nej' ], 'required' => true ],
            ],
        ],
        'medical' => [
            'title'  => 'Medicinska uppgifter',
            'fields' => [
                [ 'key' => 'gravida',                     'label' => 'Antal tidigare graviditeter inkl. nuvarande', 'type' => 'number', 'required' => true, 'default' => 1, 'integer' => true, 'min' => 1, 'max' => 25 ],
                [ 'key' => 'para',                        'label' => 'Antal tidigare födslar',       'type' => 'number', 'required' => true, 'default' => 0, 'integer' => true, 'min' => 0, 'max' => 25 ],
                [ 'key' => 'genetic_affected_pregnancy',  'label' => 'Tidigare graviditeter som påverkats av genetisk sjukdom', 'type' => 'yesno', 'required' => true ],
                [ 'key' => 'family_genetic_history',      'label' => 'Familjehistoria av genetiska sjukdomar', 'type' => 'yesno', 'required' => true ],
                [ 'key' => 'chromosomal_carrier',         'label' => 'Är du bärare av en kromosomavvikelse (t.ex. translokation, inversion, deletion osv.)?', 'type' => 'yesno', 'required' => true,
                    'yes_warning' => 'På grund av metodens begränsningar kan analysen ej utföras om modern bär på en kromosomavvikelse.',
                ],
                [ 'key' => 'cancer_history',               'label' => 'Har du haft cancersjukdom?', 'type' => 'yesno', 'required' => true,
                    'yes_followup' => [
                        'key'      => 'cancer_status',
                        'label'    => 'Status',
                        'options'  => [ 'Friskförklarad', 'Ej friskförklarad' ],
                        'warnings' => [ 'Ej friskförklarad' => 'På grund av metodens begränsningar kan analys ej utföras.' ],
                    ],
                ],
                [ 'key' => 'serum_albumin',                'label' => 'Behandlas du med humant serumalbumin?', 'type' => 'yesno', 'required' => true,
                    'yes_followup' => [ 'key' => 'serum_albumin_recent_dose', 'label' => 'Har det gått mer än 4 veckor sedan senaste dosen?', 'options' => [ 'Ja', 'Nej' ] ],
                ],
                [ 'key' => 'cellular_immunotherapy',       'label' => 'Har du fått cellulär immunterapi med exogent DNA?', 'type' => 'yesno', 'required' => true,
                    'yes_followup' => [ 'key' => 'cellular_immunotherapy_recent_dose', 'label' => 'Har det gått mer än 4 veckor sedan senaste dosen?', 'options' => [ 'Ja', 'Nej' ] ],
                ],
                [ 'key' => 'stem_cell_therapy',            'label' => 'Har du mottagit stamcellsterapi, donerad från annan part?', 'type' => 'yesno', 'required' => true,
                    'yes_warning' => 'På grund av metodens begränsningar kan analys ej utföras.',
                ],
                [ 'key' => 'transplant',                   'label' => 'Har du mottagit transplantation, donerad från annan part?', 'type' => 'yesno', 'required' => true,
                    'yes_warning' => 'På grund av metodens begränsningar kan analys ej utföras.',
                ],
                [ 'key' => 'blood_transfusion',            'label' => 'Har du fått blodtransfusion?', 'type' => 'yesno', 'required' => true,
                    'yes_followup' => [ 'key' => 'blood_transfusion_over_1y', 'label' => 'Har det gått mer än 1 år sedan blodtransfusion?', 'options' => [ 'Ja', 'Nej' ] ],
                ],
            ],
        ],
    ];
}

const MBP_HD_YESNO_OPTIONS = [ 'ja' => 'Ja', 'nej' => 'Nej', 'vet_ej' => 'Vet ej' ];

/**
 * Personnummer för visning till patienten: datumdelen syns, de fyra sista siffrorna döljs (länken kan ha vidarebefordrats).
 */
function mbp_hd_mask_pnr( string $v ): string {
    $d = preg_replace( '/\D/', '', $v );
    if ( strlen( $d ) === 12 ) return substr( $d, 0, 8 ) . '-••••';
    if ( strlen( $d ) === 10 ) return substr( $d, 0, 6 ) . '-••••';
    if ( strlen( $d ) === 11 ) return substr( $d, 0, 6 ) . '-•••••';
    return '••••';
}

/**
 * Svaren i läsbar form för patientens skrivskyddade vy: [ [ 'title' => ..., 'rows' => [ [ 'label' => ..., 'value' => ... ] ] ] ].
 * Ren funktion (schema + svar in). Ja/Nej skrivs ut, "Mer info" och uppföljningsfrågor följer med, personnumret maskas.
 * Nycklar som slutar på _confirmed (veckobekräftelsen) visas inte.
 */
function mbp_hd_readable_answers( array $schema, array $answers ): array {
    $out = [];
    foreach ( $schema as $section ) {
        $rows = [];
        foreach ( $section['fields'] as $f ) {
            $k = $f['key']; $v = $answers[ $k ] ?? '';
            if ( ( $f['type'] ?? '' ) === 'yesno' ) {
                $val = MBP_HD_YESNO_OPTIONS[ $v ] ?? ( (string) $v === '' ? '–' : (string) $v );
                $info = trim( (string) ( $answers[ $k . '_info' ] ?? '' ) );
                if ( $v === 'ja' && $info !== '' ) $val .= ' – ' . $info;
                $rows[] = [ 'label' => $f['label'], 'value' => $val ];
                if ( $v === 'ja' && isset( $f['yes_followup'] ) ) {
                    $fv = trim( (string) ( $answers[ $f['yes_followup']['key'] ] ?? '' ) );
                    if ( $fv !== '' ) $rows[] = [ 'label' => $f['label'] . ' – ' . $f['yes_followup']['label'], 'value' => $fv ];
                }
                continue;
            }
            $val = trim( (string) $v );
            if ( ( $f['validate'] ?? '' ) === 'personnummer' && $val !== '' ) $val = mbp_hd_mask_pnr( $val );
            $rows[] = [ 'label' => $f['label'], 'value' => $val === '' ? '–' : $val ];
            if ( isset( $f['value_followup'] ) && (string) $v === (string) $f['value_followup']['when'] ) {
                $fv = trim( (string) ( $answers[ $f['value_followup']['key'] ] ?? '' ) );
                if ( $fv !== '' ) $rows[] = [ 'label' => $f['value_followup']['label'], 'value' => $fv ];
            }
        }
        $out[] = [ 'title' => $section['title'], 'rows' => $rows ];
    }
    return $out;
}

/* ---------- Validering (server-side, aldrig lita på klienten) ---------- */

function mbp_hd_validate_personnummer( string $pnr ): bool {
    $digits = preg_replace( '/[^0-9]/', '', $pnr );
    if ( strlen( $digits ) === 12 ) $digits = substr( $digits, 2 ); // strip sekel
    if ( strlen( $digits ) !== 10 ) return false;

    $sum = 0;
    for ( $i = 0; $i < 10; $i++ ) {
        $d = (int) $digits[ $i ];
        if ( $i % 2 === 0 ) {
            $d *= 2;
            if ( $d > 9 ) $d -= 9;
        }
        $sum += $d;
    }
    return $sum % 10 === 0;
}

/**
 * Personnumrets datumdel måste vara ett riktigt datum som inte ligger i framtiden
 * (Luhn-kontrollen ensam godkänner t.ex. 261207-xxxx som blir ett födelsedatum i framtiden).
 * Samordningsnummer (dag + 60) godkänns. Tiosiffrigt: sekel gissas så att datumet inte hamnar i framtiden.
 */
function mbp_hd_personnummer_date_ok( string $pnr ): bool {
    $d = preg_replace( '/[^0-9]/', '', $pnr );
    if ( strlen( $d ) === 12 ) {
        $y = (int) substr( $d, 0, 4 );
        $m = (int) substr( $d, 4, 2 );
        $day = (int) substr( $d, 6, 2 );
    } elseif ( strlen( $d ) === 10 ) {
        $yy  = (int) substr( $d, 0, 2 );
        $cur = (int) wp_date( 'y' );
        $y   = ( $yy > $cur ? 1900 : 2000 ) + $yy;
        $m   = (int) substr( $d, 2, 2 );
        $day = (int) substr( $d, 4, 2 );
    } else {
        return false;
    }
    if ( $day > 60 ) $day -= 60;
    if ( ! checkdate( $m, $day, $y ) ) return false;
    return sprintf( '%04d-%02d-%02d', $y, $m, $day ) <= wp_date( 'Y-m-d' );
}

/**
 * Validerar/saniterar inskickade svar mot mbp_hd_schema().
 * Returnerar antingen en sanitized array (redo att JSON-kodas + krypteras)
 * eller en WP_Error om något obligatoriskt fält saknas/är ogiltigt.
 */
function mbp_hd_validate_answers( array $answers, string $market = 'SE' ) {
    $clean = [];

    foreach ( mbp_hd_schema() as $section_key => $section ) {
        foreach ( $section['fields'] as $field ) {
            $key      = $field['key'];
            $raw      = $answers[ $key ] ?? null;
            $required = ! empty( $field['required'] );

            if ( ( $raw === null || $raw === '' ) ) {
                if ( $required ) {
                    return new WP_Error(
                        'mbp_hd_missing_field',
                        sprintf( 'Fältet "%s" är obligatoriskt.', $field['label'] ),
                        [ 'status' => 400 ]
                    );
                }
                $clean[ $key ] = $field['default'] ?? '';
                continue;
            }

            switch ( $field['type'] ) {
                case 'yesno':
                    $val = is_string( $raw ) ? strtolower( trim( $raw ) ) : '';
                    if ( ! isset( MBP_HD_YESNO_OPTIONS[ $val ] ) ) {
                        return new WP_Error( 'mbp_hd_bad_value', sprintf( 'Ogiltigt svar för "%s".', $field['label'] ), [ 'status' => 400 ] );
                    }
                    $clean[ $key ] = $val;
                    // Valfritt fritextfält ("Mer info") som visas i formuläret när svaret är "Ja".
                    $clean[ $key . '_info' ] = sanitize_textarea_field( (string) ( $answers[ $key . '_info' ] ?? '' ) );

                    // Valfri uppföljningsfråga (t.ex. IVF → äggkälla) som bara krävs när svaret är "Ja".
                    if ( isset( $field['yes_followup'] ) ) {
                        $fu     = $field['yes_followup'];
                        $fu_key = $fu['key'];
                        $fu_raw = (string) ( $answers[ $fu_key ] ?? '' );

                        if ( $val === 'ja' ) {
                            if ( ! in_array( $fu_raw, $fu['options'], true ) ) {
                                return new WP_Error( 'mbp_hd_missing_field', sprintf( 'Fältet "%s" är obligatoriskt.', $fu['label'] ), [ 'status' => 400 ] );
                            }
                            $clean[ $fu_key ] = $fu_raw;
                        } else {
                            $clean[ $fu_key ] = '';
                        }
                    }
                    break;

                case 'select':
                case 'radio':
                    $val = (string) $raw;
                    if ( ! in_array( $val, $field['options'], true ) ) {
                        return new WP_Error( 'mbp_hd_bad_value', sprintf( 'Ogiltigt val för "%s".', $field['label'] ), [ 'status' => 400 ] );
                    }
                    $clean[ $key ] = $val;

                    // Följdfråga som bara gäller för ett visst val (t.ex. 2 foster → moderkaka). Krävs då, töms annars.
                    if ( isset( $field['value_followup'] ) ) {
                        $vf     = $field['value_followup'];
                        $vf_raw = (string) ( $answers[ $vf['key'] ] ?? '' );
                        if ( $val === $vf['when'] ) {
                            if ( ! in_array( $vf_raw, $vf['options'], true ) ) {
                                return new WP_Error( 'mbp_hd_missing_field', sprintf( 'Fältet "%s" är obligatoriskt.', $vf['label'] ), [ 'status' => 400 ] );
                            }
                            $clean[ $vf['key'] ] = $vf_raw;
                        } else {
                            $clean[ $vf['key'] ] = '';
                        }
                    }
                    break;

                case 'number':
                    if ( ! is_numeric( $raw ) ) {
                        return new WP_Error( 'mbp_hd_bad_value', sprintf( '"%s" måste vara ett tal.', $field['label'] ), [ 'status' => 400 ] );
                    }
                    $num = $raw + 0;
                    if ( ! empty( $field['integer'] ) && floor( $num ) != $num ) {
                        return new WP_Error( 'mbp_hd_bad_value', sprintf( '"%s" måste vara ett heltal.', $field['label'] ), [ 'status' => 400 ] );
                    }
                    if ( isset( $field['min'], $field['max'] ) && ( $num < $field['min'] || $num > $field['max'] ) ) {
                        return new WP_Error(
                            'mbp_hd_bad_value',
                            sprintf( '"%s" måste vara mellan %s och %s.', $field['label'], $field['min'], $field['max'] ),
                            [ 'status' => 400 ]
                        );
                    }
                    $clean[ $key ] = $num;
                    break;

                case 'date':
                    $val = sanitize_text_field( (string) $raw );
                    if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $val, $dm ) || ! checkdate( (int) $dm[2], (int) $dm[3], (int) $dm[1] ) ) {
                        return new WP_Error( 'mbp_hd_bad_value', sprintf( '"%s" måste vara ett giltigt datum (ÅÅÅÅ-MM-DD).', $field['label'] ), [ 'status' => 400 ] );
                    }
                    if ( ! empty( $field['ga_check'] ) ) {
                        // Datumet måste ge graviditetsvecka 4–42 idag, och patienten måste ha bekräftat den beräknade veckan.
                        $ga = mbp_hd_ga_from_edd( $val );
                        if ( $ga['days'] < MBP_HD_GA_MIN_DAYS || $ga['days'] > MBP_HD_GA_MAX_DAYS ) {
                            return new WP_Error(
                                'mbp_hd_bad_value',
                                '"Beräknat förlossningsdatum" ger en graviditetslängd utanför vecka 4–42. Kontrollera datumet (särskilt årtalet).',
                                [ 'status' => 400 ]
                            );
                        }
                        if ( ( $answers[ $key . '_confirmed' ] ?? '' ) !== 'ja' ) {
                            return new WP_Error(
                                'mbp_hd_bad_value',
                                'Bekräfta att den beräknade graviditetsveckan stämmer innan du skickar in.',
                                [ 'status' => 400 ]
                            );
                        }
                        $clean[ $key . '_confirmed' ] = 'ja';
                    } elseif ( isset( $field['min'], $field['max'] ) && ( $val < $field['min'] || $val > $field['max'] ) ) {
                        return new WP_Error(
                            'mbp_hd_bad_value',
                            sprintf( '"%s" ligger utanför det som går att ange (kontrollera årtalet). Tillåtet: %s till %s.', $field['label'], $field['min'], $field['max'] ),
                            [ 'status' => 400 ]
                        );
                    }
                    $clean[ $key ] = $val;
                    break;

                case 'email':
                    $val = sanitize_email( (string) $raw );
                    if ( ! is_email( $val ) ) {
                        return new WP_Error( 'mbp_hd_bad_value', 'Ogiltig e-postadress.', [ 'status' => 400 ] );
                    }
                    $clean[ $key ] = $val;
                    break;

                default: // text, tel
                    $val = sanitize_text_field( (string) $raw );
                    if ( ( $field['validate'] ?? '' ) === 'personnummer' && $market === 'NO' ) {
                        // Norska ordrar: fødselsnummer eller D-nummer. Fel kontrollsiffra stoppar inte.
                        $val = mbp_fnr_normalize( $val );
                        if ( $val === null ) return new WP_Error( 'mbp_hd_bad_value', 'Ogiltigt fødselsnummer (11 siffror).', [ 'status' => 400 ] );
                    } elseif ( ( $field['validate'] ?? '' ) === 'personnummer' && ( ! mbp_hd_validate_personnummer( $val ) || ! mbp_hd_personnummer_date_ok( $val ) ) ) {
                        return new WP_Error( 'mbp_hd_bad_value', 'Ogiltigt personnummer.', [ 'status' => 400 ] );
                    }
                    $clean[ $key ] = $val;
            }
        }
    }

    return $clean;
}

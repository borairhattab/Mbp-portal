<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   HÄLSODEKLARATION – FORMULÄRSCHEMA
   Delas mellan den publika formulärsidan (shortcode-health-declaration.php,
   renderar fälten) och REST-valideringen (rest/health-declaration.php,
   litar ALDRIG på klientvalidering). Redigera fritt här – inget
   byggsteg krävs.
   ============================================================= */

function mbp_hd_schema(): array {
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
                [ 'key' => 'height_cm',    'label' => 'Längd (cm)',     'type' => 'number', 'required' => false ],
                [ 'key' => 'weight_kg',    'label' => 'Vikt (kg)',      'type' => 'number', 'required' => false ],
                [ 'key' => 'personnummer', 'label' => 'Personnummer',   'type' => 'text',   'required' => true, 'validate' => 'personnummer' ],
            ],
        ],
        'pregnancy' => [
            'title'  => 'Aktuell graviditet',
            'fields' => [
                [ 'key' => 'edd',                   'label' => 'Beräknat förlossningsdatum', 'type' => 'date',   'required' => true ],
                [ 'key' => 'ga_weeks',              'label' => 'Graviditetslängd – veckor', 'type' => 'number', 'required' => true ],
                [ 'key' => 'ga_days',               'label' => 'Graviditetslängd – dagar',  'type' => 'number', 'required' => true ],
                [ 'key' => 'fetus_count',           'label' => 'Antal foster', 'type' => 'radio', 'options' => [ '1', '2' ], 'required' => true ],
                [ 'key' => 'ivf',                   'label' => 'IVF', 'type' => 'yesno', 'required' => true,
                    'yes_followup' => [ 'key' => 'ivf_egg_source', 'label' => 'Äggkälla', 'options' => [ 'Eget ägg', 'Donatorägg' ] ],
                ],
                [ 'key' => 'heparin',               'label' => 'Genomgår du behandling med heparin eller heparinanalog (t.ex. heparin, enoxaparin,..)?', 'type' => 'yesno', 'required' => true,
                    'yes_warning' => 'Det är mycket viktigt att inte ta sprutan 24 timmar innan provtagningen.',
                ],
                [ 'key' => 'last_ultrasound_date',  'label' => 'Datum för senaste ultraljudsundersökning', 'type' => 'date', 'required' => false ],
                [ 'key' => 'previous_screening',    'label' => 'Tidigare screeningtest', 'type' => 'select', 'options' => [ 'Inget test utfört', 'KUB', 'Viabilitetsultraljud' ], 'required' => true ],
                [ 'key' => 'reveal_fetal_sex',      'label' => 'Vill du veta fostrets kön?', 'type' => 'radio', 'options' => [ 'Ja', 'Nej' ], 'required' => true ],
            ],
        ],
        'medical' => [
            'title'  => 'Medicinska uppgifter',
            'fields' => [
                [ 'key' => 'gravida',                     'label' => 'Antal tidigare graviditeter inkl. nuvarande', 'type' => 'number', 'required' => true, 'default' => 1 ],
                [ 'key' => 'para',                        'label' => 'Antal tidigare födslar',       'type' => 'number', 'required' => true, 'default' => 0 ],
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
 * Validerar/saniterar inskickade svar mot mbp_hd_schema().
 * Returnerar antingen en sanitized array (redo att JSON-kodas + krypteras)
 * eller en WP_Error om något obligatoriskt fält saknas/är ogiltigt.
 */
function mbp_hd_validate_answers( array $answers ) {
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
                    break;

                case 'number':
                    if ( ! is_numeric( $raw ) ) {
                        return new WP_Error( 'mbp_hd_bad_value', sprintf( '"%s" måste vara ett tal.', $field['label'] ), [ 'status' => 400 ] );
                    }
                    $clean[ $key ] = $raw + 0;
                    break;

                case 'date':
                    $val = sanitize_text_field( (string) $raw );
                    if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $val ) ) {
                        return new WP_Error( 'mbp_hd_bad_value', sprintf( '"%s" måste vara ett datum (ÅÅÅÅ-MM-DD).', $field['label'] ), [ 'status' => 400 ] );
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
                    if ( ( $field['validate'] ?? '' ) === 'personnummer' && ! mbp_hd_validate_personnummer( $val ) ) {
                        return new WP_Error( 'mbp_hd_bad_value', 'Ogiltigt personnummer.', [ 'status' => 400 ] );
                    }
                    $clean[ $key ] = $val;
            }
        }
    }

    return $clean;
}

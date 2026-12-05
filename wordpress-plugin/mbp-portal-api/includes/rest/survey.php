<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   PATIENTENKÄT – sista steget på NIPT-processidan
   Visas när provsvaret är levererat (_mbp_nipt_result_delivered_at).
   Svaren är ANONYMA: raden i mbp_nipt_survey har inget ordernummer
   och bara datum (inte klockslag). På ordern sparas bara markören
   _mbp_nipt_survey_done_at = '1' så att enkäten inte visas igen.
   Hela svaret (även betygen) krypteras med meddelandenyckeln
   (message-crypto.php) eftersom fritext kan innehålla hälsouppgifter.

   Omdömen på webbplatsen: patienten kan kryssa i ett samtycke och
   ange sin ålder. Då får raden publish_status = 'pending'; först när
   ägaren godkänner den i portalen blir svaret på "Vad var bäst?"
   (tillsammans med åldern, aldrig något namn) synligt via
   GET /survey/reviews. Återkallat samtycke hanteras manuellt: ägaren
   sätter omdömet till 'rejected' (raden går inte att koppla till en order).

   Patienten når enkäten med samma processlänk som resten av sidan
   (rest/nipt-process.php). Ägaren läser sammanställningen i portalen
   (fliken Enkät). Observera: "Avsluta ärendet" spärrar processlänken,
   så enkäten måste hinna besvaras innan ärendet avslutas.
   ============================================================= */

define( 'MBP_SURVEY_VERSION', 1 );
define( 'MBP_SURVEY_DB_OPTION', 'mbp_nipt_survey_db_v1' );

function mbp_portal_register_survey_routes(): void {
    $ns = 'mbp/v1';

    // Publikt (patienten, token istället för session)
    register_rest_route( $ns, '/nipt-process/survey', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_survey_get_form',
        'permission_callback' => '__return_true',
    ] );

    register_rest_route( $ns, '/nipt-process/survey/submit', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_survey_submit',
        'permission_callback' => '__return_true',
    ] );

    // Publikt: bara godkända omdömen (hämtas server-till-server av niptonline.se)
    register_rest_route( $ns, '/survey/reviews', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_survey_public_reviews',
        'permission_callback' => '__return_true',
    ] );

    // Personal: skicka enkätmejlet till en patient (manuellt, per order)
    register_rest_route( $ns, '/orders/(?P<id>\d+)/survey/send', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_survey_send',
        'permission_callback' => 'mbp_portal_auth_required',
    ] );

    // Personal: gör enkäten synlig för patienten på patientsidan UTAN att skicka mejl (läkaren kontaktar patienten själv)
    register_rest_route( $ns, '/orders/(?P<id>\d+)/survey/show', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_survey_show',
        'permission_callback' => 'mbp_portal_auth_required',
    ] );

    // Bara ägare
    register_rest_route( $ns, '/survey/summary', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_survey_summary',
        'permission_callback' => 'mbp_portal_agare_required',
    ] );

    register_rest_route( $ns, '/survey/(?P<id>\d+)/review', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_survey_set_review_status',
        'permission_callback' => 'mbp_portal_agare_required',
    ] );
}

/* =============================================================
   FRÅGOR – en enda källa för patientformuläret, valideringen
   och sammanställningen i portalen.
   type: rating (1–5) | nps (0–10) | radio | multi | text
   ============================================================= */

function mbp_portal_survey_schema(): array {
    return [
        [ 'key' => 'found', 'section' => 'Före beställningen', 'type' => 'radio',
          'label' => 'Hur hittade du till oss?',
          'options' => [ 'Googlesökning', 'Annons', 'Barnmorska eller annan vårdpersonal', 'Vän eller bekant', 'Sociala medier', 'Annat' ] ],
        [ 'key' => 'hesitation', 'section' => 'Före beställningen', 'type' => 'multi',
          'label' => 'Upplevde du att något var otydligt innan du beställde? (välj gärna flera)',
          'options' => [ 'Priset', 'Hur tillförlitligt testet är', 'Vad testet kan och inte kan visa', 'Hur provtagningen går till', 'Hur jag får mitt svar', 'Annat', 'Inget särskilt' ],
          'exclusive' => 'Inget särskilt', 'other' => 'Annat' ],
        [ 'key' => 'info', 'section' => 'Före beställningen', 'type' => 'rating',
          'label' => 'Hur nöjd var du med informationen på sajten innan du beställde?' ],

        [ 'key' => 'sampling', 'section' => 'Beställning och provtagning', 'type' => 'rating',
          'label' => 'Hur nöjd var du med hur enkelt det var att ordna provtagningen?' ],
        [ 'key' => 'portal', 'section' => 'Beställning och provtagning', 'type' => 'rating',
          'label' => 'Hur nöjd var du med patientportalen (hälsodeklaration, rapportera provtagning, meddelanden)?' ],

        [ 'key' => 'result_clear', 'section' => 'Svaret', 'type' => 'rating',
          'label' => 'Hur tydligt var det att förstå hur du skulle få ditt provsvar?',
          'low' => 'mycket otydligt', 'high' => 'mycket tydligt' ],
        [ 'key' => 'contact', 'section' => 'Svaret', 'type' => 'radio',
          'label' => 'Behövde du kontakta oss under resan?',
          'options' => [ 'Nej', 'Ja – och jag fick den hjälp jag behövde', 'Ja – men jag fick inte den hjälp jag behövde' ] ],

        [ 'key' => 'trust', 'section' => 'Helhet', 'type' => 'rating',
          'label' => 'Hur trygg kände du dig med oss under hela resan?' ],
        [ 'key' => 'nps', 'section' => 'Helhet', 'type' => 'nps',
          'label' => 'Hur troligt är det att du skulle rekommendera oss till någon annan som är gravid?' ],
        [ 'key' => 'best', 'section' => 'Helhet', 'type' => 'text',
          'label' => 'Vad var bäst?' ],
        [ 'key' => 'improve', 'section' => 'Helhet', 'type' => 'text',
          'label' => 'Vad kan vi göra bättre?' ],
        [ 'key' => 'publish', 'section' => 'Helhet', 'type' => 'consent',
          'label' => 'Jag godkänner att mitt svar på "Vad var bäst?" får visas på niptonline.se anonymt (enbart ålder, inget namn eller annat som pekar ut mig visas).',
          'note'  => 'Du kan när som helst be oss ta bort det genom att mejla info@niptonline.se.' ],
        [ 'key' => 'age', 'section' => 'Helhet', 'type' => 'age', 'min' => 15, 'max' => 60,
          'label' => 'Din ålder (visas bara om du godkänner ovan)' ],
    ];
}

/* =============================================================
   TABELL – skapas första gången den behövs (pluginets
   aktiveringskrok körs inte på den redan installerade live-sajten)
   ============================================================= */

function mbp_portal_survey_ensure_table(): void {
    if ( get_option( MBP_SURVEY_DB_OPTION ) ) return;

    global $wpdb;
    $charset = $wpdb->get_charset_collate();
    $sql     = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}mbp_nipt_survey (
        id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        answered_on  DATE NOT NULL,
        version      SMALLINT UNSIGNED NOT NULL DEFAULT 1,
        answers_enc  TEXT NOT NULL,
        publish_status VARCHAR(10) NOT NULL DEFAULT 'none',
        PRIMARY KEY (id),
        KEY answered_on (answered_on),
        KEY publish_status (publish_status)
    ) {$charset};";
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql );
    update_option( MBP_SURVEY_DB_OPTION, 1, false );
}

/* =============================================================
   PATIENTEN
   ============================================================= */

/** Slår upp ordern från token med samma rate limit som övriga publika endpoints. */
function mbp_portal_survey_order_from_request( string $token ): WC_Order|WP_Error {
    $ip = mbp_portal_get_client_ip();
    if ( ! mbp_nipt_check_rate_limit( $ip ) ) {
        return new WP_Error( 'mbp_rate_limited', 'För många förfrågningar. Försök igen senare.', [ 'status' => 429 ] );
    }

    $token = sanitize_text_field( $token );
    $order = $token ? mbp_portal_nipt_resolve_process_token_from_raw( $token ) : null;
    if ( ! $order ) {
        mbp_nipt_record_attempt( $ip );
        return new WP_Error( 'mbp_nipt_invalid_link', 'Länken är ogiltig eller har gått ut. Kontakta oss för en ny länk.', [ 'status' => 404 ] );
    }
    return $order;
}

function mbp_portal_survey_state( WC_Order $order ): array {
    $delivered = (bool) $order->get_meta( '_mbp_nipt_result_delivered_at' );
    $done      = (bool) $order->get_meta( '_mbp_nipt_survey_done_at' );
    return [
        'done'      => $done,
        'available' => $delivered && ! $done && ! mbp_portal_nipt_is_closed( $order ),
    ];
}

function mbp_portal_survey_get_form( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = mbp_portal_survey_order_from_request( (string) ( $req->get_param( 'token' ) ?? '' ) );
    if ( is_wp_error( $order ) ) return $order;

    $state = mbp_portal_survey_state( $order );
    return rest_ensure_response( [
        'valid'     => true,
        'available' => $state['available'],
        'done'      => $state['done'],
        'schema'    => $state['available'] ? mbp_portal_survey_schema() : [],
    ] );
}

/** Rensar och validerar svaren mot schemat. Okända nycklar och ogiltiga värden släpps. */
function mbp_portal_survey_clean_answers( $raw ): array {
    if ( ! is_array( $raw ) ) return [];
    $clean = [];

    foreach ( mbp_portal_survey_schema() as $q ) {
        $key = $q['key'];
        if ( ! array_key_exists( $key, $raw ) ) continue;
        $val = $raw[ $key ];

        switch ( $q['type'] ) {
            case 'rating':
            case 'nps':
                if ( ! is_numeric( $val ) || (string) $val === '' ) break;
                $n   = (int) $val;
                $min = $q['type'] === 'nps' ? 0 : 1;
                $max = $q['type'] === 'nps' ? 10 : 5;
                if ( $n >= $min && $n <= $max ) $clean[ $key ] = $n;

                // Betyg 1–2 på en betygsfråga får en fritextkommentar (<fråga>_more).
                if ( $q['type'] === 'rating' && isset( $clean[ $key ] ) && $clean[ $key ] <= 2
                     && isset( $raw[ $key . '_more' ] ) && is_string( $raw[ $key . '_more' ] ) ) {
                    $more = trim( sanitize_textarea_field( $raw[ $key . '_more' ] ) );
                    if ( $more !== '' ) $clean[ $key . '_more' ] = mb_substr( $more, 0, 1500 );
                }
                break;

            case 'radio':
                if ( is_string( $val ) && in_array( $val, $q['options'], true ) ) $clean[ $key ] = $val;
                break;

            case 'multi':
                if ( ! is_array( $val ) ) break;
                $picked = array_values( array_unique( array_filter(
                    $val,
                    fn( $v ) => is_string( $v ) && in_array( $v, $q['options'], true )
                ) ) );
                if ( isset( $q['exclusive'] ) && in_array( $q['exclusive'], $picked, true ) && count( $picked ) > 1 ) {
                    $picked = [ $q['exclusive'] ];
                }
                if ( $picked ) $clean[ $key ] = $picked;

                // "Annat" öppnar en fritextkommentar (<fråga>_more), sparad bara om "Annat" är valt.
                if ( $picked && isset( $q['other'] ) && in_array( $q['other'], $picked, true )
                     && isset( $raw[ $key . '_more' ] ) && is_string( $raw[ $key . '_more' ] ) ) {
                    $more = trim( sanitize_textarea_field( $raw[ $key . '_more' ] ) );
                    if ( $more !== '' ) $clean[ $key . '_more' ] = mb_substr( $more, 0, 1500 );
                }
                break;

            case 'text':
                if ( ! is_string( $val ) ) break;
                $t = trim( sanitize_textarea_field( $val ) );
                if ( $t !== '' ) $clean[ $key ] = mb_substr( $t, 0, 1500 );
                break;

            case 'consent':
                if ( $val === true || $val === 'true' || $val === 1 || $val === '1' ) $clean[ $key ] = true;
                break;

            case 'age':
                if ( ! is_numeric( $val ) ) break;
                $n = (int) $val;
                if ( $n >= $q['min'] && $n <= $q['max'] ) $clean[ $key ] = $n;
                break;
        }
    }
    return $clean;
}

function mbp_portal_survey_submit( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $body  = $req->get_json_params();
    $body  = is_array( $body ) ? $body : [];
    $order = mbp_portal_survey_order_from_request( (string) ( $body['token'] ?? '' ) );
    if ( is_wp_error( $order ) ) return $order;

    $state = mbp_portal_survey_state( $order );
    if ( $state['done'] ) {
        return new WP_Error( 'mbp_survey_done', 'Du har redan svarat på enkäten. Tack!', [ 'status' => 409 ] );
    }
    if ( ! $state['available'] ) {
        return new WP_Error( 'mbp_survey_unavailable', 'Enkäten är inte tillgänglig just nu.', [ 'status' => 403 ] );
    }

    $answers = mbp_portal_survey_clean_answers( $body['answers'] ?? null );
    if ( ! $answers ) {
        return new WP_Error( 'mbp_survey_empty', 'Svara på minst en fråga innan du skickar in.', [ 'status' => 400 ] );
    }

    // Samtycke till publicering kräver både ålder och ett svar på "Vad var bäst?".
    // Ålder sparas aldrig utan samtycke.
    $publish = ! empty( $answers['publish'] );
    if ( $publish && ( empty( $answers['age'] ) || empty( $answers['best'] ) ) ) {
        return new WP_Error( 'mbp_survey_publish', 'Om vi får visa ditt omdöme behöver du fylla i din ålder och svara på "Vad var bäst?".', [ 'status' => 400 ] );
    }
    if ( ! $publish ) {
        unset( $answers['publish'], $answers['age'] );
        if ( ! $answers ) {
            return new WP_Error( 'mbp_survey_empty', 'Svara på minst en fråga innan du skickar in.', [ 'status' => 400 ] );
        }
    }

    $enc = mbp_portal_encrypt_message( wp_json_encode( $answers ) );
    if ( ! $enc ) {
        return new WP_Error( 'mbp_survey_crypto', 'Kunde inte spara svaret just nu. Försök igen senare.', [ 'status' => 500 ] );
    }

    // Markören sätts först så att ett dubbelklick inte ger två svar.
    $order->update_meta_data( '_mbp_nipt_survey_done_at', '1' );
    $order->save();

    mbp_portal_survey_ensure_table();
    global $wpdb;
    $ok = $wpdb->insert(
        $wpdb->prefix . 'mbp_nipt_survey',
        [
            'answered_on' => current_time( 'Y-m-d' ),
            'version'     => MBP_SURVEY_VERSION,
            'answers_enc' => $enc,
            'publish_status' => $publish ? 'pending' : 'none',
        ],
        [ '%s', '%d', '%s', '%s' ]
    );
    if ( ! $ok ) {
        $order->delete_meta_data( '_mbp_nipt_survey_done_at' );
        $order->save();
        return new WP_Error( 'mbp_survey_save', 'Kunde inte spara svaret just nu. Försök igen senare.', [ 'status' => 500 ] );
    }

    mbp_portal_survey_notify_admin( (bool) $publish );

    return rest_ensure_response( [ 'ok' => true ] );
}

/**
 * Avisering till personal om ett nytt enkätsvar. Avsiktligt utan ordernummer, svarsinnehåll och
 * klockslag, eftersom svaret inte får gå att koppla till en order. Högst ett mejl tills
 * ägaren öppnat enkätsammanställningen (option mbp_survey_notify_pending rensas där).
 * Ett misslyckat mejl får aldrig fälla inskickningen.
 */
function mbp_portal_survey_notify_admin( bool $has_review ): void {
    if ( get_option( 'mbp_survey_notify_pending' ) ) {
        return;
    }
    $admin_email = get_option( 'admin_email' );
    if ( ! $admin_email ) {
        return;
    }
    try {
        // Osparad order i minnet, bara för att få niptonline-varumärket på mejlet.
        $brand_order = new WC_Order();
        $brand_order->update_meta_data( '_mbp_brand', 'niptonline' );
        $sent = mbp_portal_send_patient_mail(
            $brand_order, $admin_email, 'Nytt enkätsvar',
            '<p>Ett nytt enkätsvar har kommit in.</p>'
            . ( $has_review ? '<p>Patienten har godkänt att svaret på "Vad var bäst?" får visas på webbplatsen. Omdömet väntar på ditt godkännande.</p>' : '' ),
            'Öppna enkäten i portalen', home_url( '/portal/?view=survey' ), '',
            'Nytt enkätsvar – Mina Blodprover',
            '[niptonline.se] Nytt enkätsvar'
        );
        if ( $sent ) {
            update_option( 'mbp_survey_notify_pending', '1', false );
        }
    } catch ( Throwable $e ) {
        // Avisering är bara en bekvämlighet.
    }
}

/* =============================================================
   PERSONAL: SKICKA ENKÄTEN
   Provsvaret når patienten i Life Genomics eget mejl, och
   "Provsvar levererat" skickar inget mejl härifrån – därför går
   enkäten ut som ett eget mejl, manuellt och per order, så att
   personalen själv avgör om och när (t.ex. inte direkt efter ett
   avvikande svar). Mejlet länkar till patientens processlänk med
   ?survey=1, vilket öppnar enkäten direkt.
   ============================================================= */

function mbp_portal_survey_send( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }
    if ( $order->get_meta( '_mbp_brand' ) !== 'niptonline' ) {
        return new WP_Error( 'mbp_bad_request', 'Enkäten gäller bara niptonline-ordrar.', [ 'status' => 400 ] );
    }
    if ( mbp_portal_nipt_is_closed( $order ) ) {
        return new WP_Error( 'mbp_survey_closed', 'Ärendet är avslutat och patientens länk är inte längre aktiv.', [ 'status' => 409 ] );
    }
    if ( ! $order->get_meta( '_mbp_nipt_result_delivered_at' ) ) {
        return new WP_Error( 'mbp_survey_not_delivered', 'Provsvaret är inte markerat som levererat ännu.', [ 'status' => 400 ] );
    }
    if ( $order->get_meta( '_mbp_nipt_survey_done_at' ) ) {
        return new WP_Error( 'mbp_survey_done', 'Patienten har redan besvarat enkäten.', [ 'status' => 409 ] );
    }

    $to_email = $order->get_billing_email();
    if ( ! $to_email ) {
        return new WP_Error( 'mbp_no_email', 'Ordern saknar en e-postadress att skicka till.', [ 'status' => 400 ] );
    }

    // Patientens redan aktiva länk används. Finns ingen (utgången/spärrad) skapas en ny;
    // då fungerade den gamla länken ändå inte.
    $link = mbp_portal_nipt_get_current_link( $order );
    if ( ! $link ) {
        $token = mbp_portal_nipt_mint_token( $order );
        $link  = mbp_portal_get_patient_portal_base_url( $order ) . '/nipt-process/?token=' . $token;
    }
    $link .= '&survey=1';

    // TILLFÄLLIGT: kopia till ägaren så mejlets utseende kan kontrolleras. Ta bort konstanten + de två raderna med $bcc_cb när det är godkänt.
    if ( ! defined( 'MBP_PORTAL_SURVEY_BCC' ) ) {
        define( 'MBP_PORTAL_SURVEY_BCC', 'borair@hotmail.com' );
    }
    $bcc_cb = static function ( array $args ): array {
        $headers = $args['headers'] ?? [];
        if ( ! is_array( $headers ) ) {
            $headers = preg_split( '/\r\n|\r|\n/', (string) $headers, -1, PREG_SPLIT_NO_EMPTY );
        }
        $headers[] ='Bcc: ' . MBP_PORTAL_SURVEY_BCC;
        $args['headers'] = $headers;
        return $args;
    };
    add_filter( 'wp_mail', $bcc_cb );

    $first_name = $order->get_billing_first_name() ?: 'där';
    $sent = mbp_portal_send_patient_mail(
        $order, $to_email, 'Din åsikt gör oss bättre',
        '<p>Hej ' . esc_html( $first_name ) . ',</p>'
        . '<p>Kvaliteten på vår tjänst är helt beroende av våra patienters upplevelser och vi strävar ständigt efter att bli bättre. Därför skulle vi uppskatta om du kunde svara på ett par snabba frågor. Alla frågor är valfria och dina svar är anonyma.</p>',
        'Svara på enkäten', $link,
        '<p>Tack för att du hjälper oss att bli bättre.</p>',
        'Din åsikt gör oss bättre – Mina Blodprover',
        'Din åsikt gör oss bättre – niptonline.se'
    );
    remove_filter( 'wp_mail', $bcc_cb );
    if ( ! $sent ) {
        return new WP_Error( 'mbp_mail_failed', 'Mejlet kunde inte skickas. Kontrollera SMTP-inställningarna.', [ 'status' => 500 ] );
    }

    $operator = mbp_portal_get_current_user();
    $sent_at  = current_time( 'mysql' );
    $order->update_meta_data( '_mbp_nipt_survey_sent_at', $sent_at );
    $order->save();

    mbp_portal_write_extended_log( 'NIPT-ENKAT-SKICKAD', $order->get_id(), $operator );
    $order->add_order_note( sprintf( 'Patientenkät skickad till patienten av %s.', $operator['name'] ), false );
    $order->save();

    return rest_ensure_response( [ 'ok' => true, 'sentAt' => $sent_at ] );
}

/**
 * "Visa enkät": gör enkäten (steg 5 + kortet) synlig på patientsidan utan att skicka något mejl.
 * Samma villkor som "Skicka enkät". Sätter _mbp_nipt_survey_shown_at, som (precis som _sent_at) räknas
 * som "enkäten är skickad" av patientsidan (nipt-process/status -> survey.sent).
 */
function mbp_portal_survey_show( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }
    if ( $order->get_meta( '_mbp_brand' ) !== 'niptonline' ) {
        return new WP_Error( 'mbp_bad_request', 'Enkäten gäller bara niptonline-ordrar.', [ 'status' => 400 ] );
    }
    if ( mbp_portal_nipt_is_closed( $order ) ) {
        return new WP_Error( 'mbp_survey_closed', 'Ärendet är avslutat och patientens länk är inte längre aktiv.', [ 'status' => 409 ] );
    }
    if ( ! $order->get_meta( '_mbp_nipt_result_delivered_at' ) ) {
        return new WP_Error( 'mbp_survey_not_delivered', 'Provsvaret är inte markerat som levererat ännu.', [ 'status' => 400 ] );
    }
    if ( $order->get_meta( '_mbp_nipt_survey_done_at' ) ) {
        return new WP_Error( 'mbp_survey_done', 'Patienten har redan besvarat enkäten.', [ 'status' => 409 ] );
    }

    $operator = mbp_portal_get_current_user();
    $shown_at = current_time( 'mysql' );
    $order->update_meta_data( '_mbp_nipt_survey_shown_at', $shown_at );
    $order->save();

    mbp_portal_write_extended_log( 'NIPT-ENKAT-VISAD', $order->get_id(), $operator );
    $order->add_order_note( sprintf( 'Enkäten gjordes synlig på patientsidan av %s (inget mejl skickades).', $operator['name'] ), false );
    $order->save();

    return rest_ensure_response( [ 'ok' => true, 'shownAt' => $shown_at ] );
}

/* =============================================================
   ÄGARENS SAMMANSTÄLLNING
   ============================================================= */

function mbp_portal_survey_summary( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    // Ägaren har öppnat sammanställningen: nästa nya svar får aviseras med ett nytt mejl.
    delete_option( 'mbp_survey_notify_pending' );
    mbp_portal_survey_ensure_table();
    global $wpdb;

    $rows = $wpdb->get_results(
        "SELECT id, answered_on, answers_enc, publish_status FROM {$wpdb->prefix}mbp_nipt_survey ORDER BY answered_on DESC, id DESC",
        ARRAY_A
    ) ?: [];

    $responses = [];
    foreach ( $rows as $row ) {
        $plain = mbp_portal_decrypt_message( (string) $row['answers_enc'] );
        $data  = $plain !== null ? json_decode( $plain, true ) : null;
        if ( is_array( $data ) ) {
            $responses[] = [ 'id' => (int) $row['id'], 'date' => $row['answered_on'], 'status' => $row['publish_status'], 'a' => $data ];
        }
    }

    $questions = [];
    foreach ( mbp_portal_survey_schema() as $q ) {
        $key = $q['key'];
        if ( in_array( $q['type'], [ 'consent', 'age' ], true ) ) continue; // visas som omdömen, inte som fråga
        $out = [ 'key' => $key, 'section' => $q['section'], 'type' => $q['type'], 'label' => $q['label'] ];

        switch ( $q['type'] ) {
            case 'rating':
            case 'nps':
                $max  = $q['type'] === 'nps' ? 10 : 5;
                $min  = $q['type'] === 'nps' ? 0 : 1;
                $dist = array_fill( $min, $max - $min + 1, 0 );
                $sum  = 0; $n = 0; $comments = [];
                foreach ( $responses as $r ) {
                    if ( ! isset( $r['a'][ $key ] ) ) continue;
                    $v = (int) $r['a'][ $key ];
                    if ( ! isset( $dist[ $v ] ) ) continue;
                    $dist[ $v ]++; $sum += $v; $n++;
                    if ( ! empty( $r['a'][ $key . '_more' ] ) ) {
                        $comments[] = [ 'date' => $r['date'], 'score' => $v, 'text' => $r['a'][ $key . '_more' ] ];
                    }
                }
                $out['count'] = $n;
                $out['dist']  = $dist;
                if ( $q['type'] === 'rating' ) $out['comments'] = $comments;
                $out['avg']   = $n ? round( $sum / $n, 2 ) : null;
                if ( $q['type'] === 'nps' ) {
                    $prom = 0; $det = 0;
                    foreach ( $dist as $score => $c ) {
                        if ( $score >= 9 ) $prom += $c;
                        elseif ( $score <= 6 ) $det += $c;
                    }
                    $out['score'] = $n ? (int) round( ( $prom - $det ) / $n * 100 ) : null;
                }
                break;

            case 'radio':
            case 'multi':
                $counts = array_fill_keys( $q['options'], 0 );
                $n = 0; $comments = [];
                foreach ( $responses as $r ) {
                    if ( ! isset( $r['a'][ $key ] ) ) continue;
                    $n++;
                    if ( ! empty( $r['a'][ $key . '_more' ] ) ) {
                        $comments[] = [ 'date' => $r['date'], 'text' => $r['a'][ $key . '_more' ] ];
                    }
                    foreach ( (array) $r['a'][ $key ] as $v ) {
                        if ( isset( $counts[ $v ] ) ) $counts[ $v ]++;
                    }
                }
                $out['count']  = $n;
                $out['counts'] = $counts;
                if ( isset( $q['other'] ) ) $out['comments'] = $comments;
                break;

            case 'text':
                $items = [];
                foreach ( $responses as $r ) {
                    if ( ! empty( $r['a'][ $key ] ) ) $items[] = [ 'date' => $r['date'], 'text' => $r['a'][ $key ] ];
                }
                $out['count'] = count( $items );
                $out['items'] = $items;
                break;
        }
        $questions[] = $out;
    }

    // Omdömen patienten godkänt att visa; ägaren godkänner/avvisar dem i portalen.
    $reviews = [];
    foreach ( $responses as $r ) {
        if ( $r['status'] === 'none' || empty( $r['a']['best'] ) || empty( $r['a']['age'] ) ) continue;
        $reviews[] = [
            'id'     => $r['id'],
            'date'   => $r['date'],
            'status' => $r['status'],
            'age'    => (int) $r['a']['age'],
            'text'   => $r['a']['best'],
        ];
    }

    // Svarsfrekvens: levererade svar mot besvarade enkäter (räknat på ordrarna, inte på svaren).
    $delivered = wc_get_orders( [
        'type'       => 'shop_order',
        'limit'      => 1,
        'paginate'   => true,
        'return'     => 'ids',
        'meta_query' => [ [ 'key' => '_mbp_nipt_result_delivered_at', 'compare' => 'EXISTS' ] ],
    ] );
    $answered = wc_get_orders( [
        'type'       => 'shop_order',
        'limit'      => 1,
        'paginate'   => true,
        'return'     => 'ids',
        'meta_query' => [ [ 'key' => '_mbp_nipt_survey_done_at', 'compare' => 'EXISTS' ] ],
    ] );

    return rest_ensure_response( [
        'responses'   => count( $responses ),
        'delivered'   => (int) ( $delivered->total ?? 0 ),
        'answered'    => (int) ( $answered->total ?? 0 ),
        'firstDate'   => $responses ? end( $responses )['date'] : null,
        'lastDate'    => $responses ? $responses[0]['date'] : null,
        'questions'   => $questions,
        'reviews'     => $reviews,
    ] );
}

/** Ägaren godkänner, avvisar eller återställer (pending) ett omdöme. */
function mbp_portal_survey_set_review_status( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $status = (string) ( $req->get_json_params()['status'] ?? '' );
    if ( ! in_array( $status, [ 'approved', 'rejected', 'pending' ], true ) ) {
        return new WP_Error( 'mbp_bad_request', 'Ogiltig status.', [ 'status' => 400 ] );
    }

    mbp_portal_survey_ensure_table();
    global $wpdb;
    $table = $wpdb->prefix . 'mbp_nipt_survey';
    $id    = (int) $req['id'];

    // Bara rader där patienten gett samtycke kan påverkas.
    $current = $wpdb->get_var( $wpdb->prepare( "SELECT publish_status FROM {$table} WHERE id = %d", $id ) );
    if ( ! $current || $current === 'none' ) {
        return new WP_Error( 'mbp_not_found', 'Omdömet hittades inte.', [ 'status' => 404 ] );
    }

    $wpdb->update( $table, [ 'publish_status' => $status ], [ 'id' => $id ], [ '%s' ], [ '%d' ] );
    delete_transient( 'mbp_survey_public_reviews' );

    return rest_ensure_response( [ 'ok' => true, 'status' => $status ] );
}

/** Publikt: bara godkända omdömen – text, ålder och datum. Aldrig id, ordernummer eller övriga svar. */
function mbp_portal_survey_public_reviews( WP_REST_Request $req ): WP_REST_Response {
    $cached = get_transient( 'mbp_survey_public_reviews' );
    if ( is_array( $cached ) ) return rest_ensure_response( $cached );

    mbp_portal_survey_ensure_table();
    global $wpdb;
    $rows = $wpdb->get_results(
        "SELECT answered_on, answers_enc FROM {$wpdb->prefix}mbp_nipt_survey
         WHERE publish_status = 'approved' ORDER BY answered_on DESC, id DESC LIMIT 30",
        ARRAY_A
    ) ?: [];

    $out = [];
    foreach ( $rows as $row ) {
        $plain = mbp_portal_decrypt_message( (string) $row['answers_enc'] );
        $data  = $plain !== null ? json_decode( $plain, true ) : null;
        if ( ! is_array( $data ) || empty( $data['best'] ) || empty( $data['age'] ) ) continue;
        $out[] = [ 'text' => $data['best'], 'age' => (int) $data['age'], 'date' => $row['answered_on'] ];
    }

    set_transient( 'mbp_survey_public_reviews', $out, HOUR_IN_SECONDS );
    return rest_ensure_response( $out );
}

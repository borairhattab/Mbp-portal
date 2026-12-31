<?php
/**
 * Texter till patienten på norska (docs/norge-kassa-plan.md, etapp 4).
 *
 * Norska niptonline-ordrar (_mbp_market = NO) får mejl och SMS på norsk bokmål. Allt annat är oförändrat:
 * svenska ordrar och minablodprover.se går aldrig genom den här filen (alla funktioner ger null/false för dem).
 *
 * Mejlmallarna anropas via nyckel från mbp_portal_send_patient_mail() (sista parametern). Mejl till personalen
 * har ingen nyckel och är kvar på svenska.
 *
 * Texterna är skrivna av Claude och SKA språkgranskas av en norskspråkig före lansering (öppen punkt i planen).
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/** True för norska niptonline-ordrar. */
function mbp_mt_is_no( $order ): bool {
    return $order instanceof WC_Order && function_exists( 'mbp_portal_order_market' ) && mbp_portal_order_market( $order ) === 'NO';
}

/**
 * Kontaktadress i norska mejl. Tills niptonline.no har en egen brevlåda (etapp 5) går svaren till svenska adressen,
 * så att inget patientsvar hamnar i en brevlåda som inte finns. Sätt MBP_NIPTONLINE_NO_EMAIL i wp-config.php när den finns.
 */
function mbp_mt_contact_email(): string {
    return defined( 'MBP_NIPTONLINE_NO_EMAIL' ) && is_email( (string) MBP_NIPTONLINE_NO_EMAIL ) ? (string) MBP_NIPTONLINE_NO_EMAIL : 'info@niptonline.se';
}

/** Fyller i {första}, {onum}, {link} och {tid} i en mall. Värden escapeas av anroparen där de behöver det. */
function mbp_mt_fill( string $tpl, array $v ): string {
    $map = [];
    foreach ( $v as $k => $val ) $map[ '{' . $k . '}' ] = (string) $val;
    return strtr( $tpl, $map );
}

/**
 * Mejlmallar per nyckel: heading, intro (html), btn (knapptext, tom = ingen), outro (html), subject.
 * Variabler: {first} (redan escapead), {onum}, {link} (redan escapead URL).
 */
function mbp_mt_mail_templates(): array {
    $hei = '<p>Hei {first},</p>';
    $p   = static fn( string $s ): string => '<p>' . $s . '</p>';
    return [
        // Helseerklæring (portalens "skicka hälsodeklaration" och klinikportalens knapp)
        'hd_request' => [
            'heading' => 'Helseerklæring venter på deg',
            'intro'   => $hei . $p( 'Før prøvetakingen må du fylle ut en kort helseerklæring på din personlige NIPT-side (ordre #{onum}).' ),
            'btn'     => 'Til min NIPT-side',
            'outro'   => $p( 'Helseerklæringen er det første steget på siden. Du bruker samme lenke gjennom hele undersøkelsen.' ),
            'subject' => 'Helseerklæring – niptonline.no',
        ],
        'hd_reopen' => [
            'heading' => 'Du kan rette helseerklæringen din',
            'intro'   => $hei . $p( 'Vi har åpnet helseerklæringen din (ordre #{onum}) slik at du kan kontrollere og rette svarene dine. De tidligere svarene er fylt ut.' ),
            'btn'     => 'Til min NIPT-side',
            'outro'   => $p( 'Kontroller opplysningene og send inn helseerklæringen på nytt. Du bruker samme lenke som tidligere.' ),
            'subject' => 'Helseerklæring – niptonline.no',
        ],
        // Prøvetidspunkt (påminnelse om att rapportera provtagning)
        'sampling_reminder' => [
            'heading' => 'Har du tatt prøven?',
            'intro'   => $hei . $p( 'Når du har tatt blodprøven og sendt pakken til Life Genomics, må du melde fra om tidspunktet for prøvetakingen i <a href="{link}" style="color:#b5677a;text-decoration:underline;">pasientportalen</a>. Ellers kan ikke Life Genomics starte analysen av prøven din.' ),
            'btn'     => 'Meld fra om prøvetidspunkt',
            'outro'   => $p( 'Har du ikke fylt ut helseerklæringen ennå, gjør du det først på samme side. Du bruker samme lenke gjennom hele undersøkelsen.' ),
            'subject' => 'Oppgi tidspunkt for prøvetaking – niptonline.no',
        ],
        // "Skicka processlänken igen" (patienten begär den själv)
        'resend_link' => [
            'heading' => 'Din lenke til pasientportalen',
            'intro'   => '<p>Hei,</p>' . $p( 'Her er din personlige lenke til pasientportalen for ordre #{onum}. Der fyller du ut helseerklæringen, melder fra om prøvetidspunkt, skriver til din ansvarlige lege og henter prøvesvaret.' ),
            'btn'     => 'Til min NIPT-undersøkelse',
            'outro'   => $p( 'Ta vare på denne e-posten – du bruker samme lenke gjennom hele undersøkelsen. Hvis du ikke har bedt om denne lenken, kan du se bort fra e-posten.' ),
            'subject' => 'Din lenke til pasientportalen – ordre #{onum}',
        ],
        // Personlig sida (processlänk)
        'process_link' => [
            'heading' => 'Din NIPT-undersøkelse',
            'intro'   => $hei . $p( 'Her er din personlige side der du kan følge NIPT-bestillingen din steg for steg – fylle ut helseerklæring, oppgi prøvetidspunkt og se når prøvesvaret er klart.' ),
            'btn'     => 'Til min NIPT-undersøkelse',
            'outro'   => $p( 'Ta gjerne vare på lenken – du bruker samme lenke gjennom hele prosessen.' ),
            'subject' => 'Din personlige side for NIPT-undersøkelsen – niptonline.no',
        ],
        // Ny chattmeddelande från läkaren
        'new_message' => [
            'heading' => 'Ny melding fra legen din',
            'intro'   => '<p>Hei,</p>' . $p( 'Du har fått en ny melding fra legen din om ordre #{onum}.' ),
            'btn'     => 'Les meldingen',
            'outro'   => '',
            'subject' => 'Melding fra legen din på niptonline.no',
        ],
        'new_message_nolink' => [
            'heading' => 'Ny melding fra legen din',
            'intro'   => '<p>Hei,</p>' . $p( 'Du har fått en ny melding fra legen din om ordre #{onum}.' ),
            'btn'     => '',
            'outro'   => $p( 'Logg inn på din personlige side (samme lenke som du har fått tidligere på e-post) for å lese den.' ),
            'subject' => 'Melding fra legen din på niptonline.no',
        ],
        // Bokad tid hos klinikken (personalen eller kliniken har satt tiden)
        'booking_set' => [
            'heading' => 'Timen din er bestilt',
            'intro'   => $hei . $p( 'Vi har bestilt time for prøvetaking for deg.' ) . '{changed_p}'
                . '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:12px 0 16px;font-size:15px;line-height:1.5;">'
                . '<tr><td style="padding:2px 14px 2px 0;color:#6b6b6b;">Klinikk</td><td style="padding:2px 0;"><strong>{clinic}</strong></td></tr>'
                . '<tr><td style="padding:2px 14px 2px 0;color:#6b6b6b;">Adresse</td><td style="padding:2px 0;">{address}</td></tr>'
                . '<tr><td style="padding:2px 14px 2px 0;color:#6b6b6b;">Tid</td><td style="padding:2px 0;"><strong>{when}</strong></td></tr>'
                . '</table>',
            'btn'     => 'Til min NIPT-side',
            'outro'   => $p( '{bring}' ) . $p( 'Passer ikke tidspunktet? Skriv til oss i chatten på din personlige side, så finner vi en ny tid.' ),
            'subject' => 'Timen din er bestilt – niptonline.no',
        ],
        // Remiss / provsvar / Det stora ögonblicket
        'referral_ready' => [
            'heading' => 'Henvisningen din er klar',
            'intro'   => $hei . $p( 'Henvisningen din kan nå lastes ned på din personlige side.' ),
            'btn'     => 'Til min henvisning',
            'outro'   => $p( 'Du trenger fødselsnummeret ditt (11 siffer, uten bindestrek) for å laste ned filen. Ta kontakt med oss hvis du har spørsmål.' ),
            'subject' => 'Henvisningen din er klar – niptonline.no',
        ],
        'result_ready' => [
            'heading' => 'Prøvesvaret ditt er klart',
            'intro'   => $hei . $p( 'Prøvesvaret ditt kan nå lastes ned på din personlige side.' ),
            'btn'     => 'Til mitt prøvesvar',
            'outro'   => $p( 'Du trenger fødselsnummeret ditt (11 siffer, uten bindestrek) for å laste ned filen. Ta kontakt med oss hvis du har spørsmål.' ),
            'subject' => 'Prøvesvaret ditt er klart – niptonline.no',
        ],
        'big_moment' => [
            'heading' => 'Det store øyeblikket venter',
            'intro'   => $hei . $p( 'Her er din personlige lenke. Der velger du selv når og hvordan du vil åpne det.' ),
            'btn'     => 'Åpne det store øyeblikket',
            'outro'   => $p( 'Lenken er personlig og gjelder i en uke etter at du først har åpnet den.' ),
            'subject' => 'Det store øyeblikket venter – niptonline.no',
        ],
        'big_moment_pnr' => [
            'heading' => 'Det store øyeblikket venter',
            'intro'   => $hei . $p( 'Her er din personlige lenke. Der velger du selv når og hvordan du vil åpne det.' ),
            'btn'     => 'Åpne det store øyeblikket',
            'outro'   => $p( 'Lenken er personlig og gjelder i en uke etter at du først har åpnet den. Du trenger fødselsnummeret ditt (11 siffer, uten bindestrek) for å åpne den.' ),
            'subject' => 'Det store øyeblikket venter – niptonline.no',
        ],
    ];
}

/**
 * Norsk mejlmall för en order, eller null (svensk order, okänd nyckel). $v: first (rå text), onum, link (rå URL).
 * @return array{heading:string,intro:string,btn:string,outro:string,subject:string}|null
 */
function mbp_mt_mail( $order, string $key, array $v = [] ): ?array {
    if ( ! mbp_mt_is_no( $order ) ) return null;
    $all = mbp_mt_mail_templates();
    if ( ! isset( $all[ $key ] ) ) return null;
    $first = trim( (string) ( $v['first'] ?? '' ) );
    $vars  = [
        'first' => esc_html( $first !== '' ? $first : 'der' ),
        'onum'  => esc_html( (string) ( $v['onum'] ?? $order->get_order_number() ) ),
        'link'  => esc_url( (string) ( $v['link'] ?? '' ) ),
    ];
    // Extra, redan escapeade värden (t.ex. bokningsmejlet: clinic, address, when, bring, changed).
    foreach ( [ 'clinic', 'address', 'when', 'bring' ] as $k ) $vars[ $k ] = (string) ( $v[ $k ] ?? '' );
    $vars['changed_p'] = ! empty( $v['changed'] ) ? '<p>' . (string) $v['changed'] . '</p>' : '';
    $out = [];
    foreach ( $all[ $key ] as $field => $tpl ) $out[ $field ] = mbp_mt_fill( $tpl, $vars );
    // Rubrik och ämne är ren text (inte html): ta bort entiteter som onum/first kan ha fått.
    $out['subject'] = html_entity_decode( $out['subject'], ENT_QUOTES, 'UTF-8' );
    return $out;
}

/** Sidfot i norska mejl: [lab-rad, "Spørsmål?"-text]. */
function mbp_mt_footer(): array {
    return [ 'Analysert ved akkreditert laboratorium i Göteborg', 'Spørsmål?' ];
}

/* ---------- SMS och automatiska utskick ---------- */

/**
 * Norska standardtexter för de automatiska utskicken, med samma platshållare som de svenska ({förnamn}, {länk}).
 * Hämtas av auto-messages.php för norska ordrar i stället för de svenska inställningstexterna.
 */
function mbp_mt_sms_template( $order, string $key ): ?string {
    if ( ! mbp_mt_is_no( $order ) ) return null;
    $t = [
        'kitSms'       => "Hei {förnamn}!\nDu må fylle ut helseerklæringen i pasientportalen før prøvetakingen. Følg lenken:\n{länk}\nVennlig hilsen\nNipt Online",
        'reminderHd'   => "Hei {förnamn}! Ikke glem å fylle ut helseerklæringen før prøvetakingen. Det tar bare et par minutter:\n{länk}\nVennlig hilsen\nNipt Online",
        'reminderSampling' => "Hei {förnamn}! Når du har levert prøven, må du melde fra om prøvetakingsdagen her i portalen:\n{länk}\nVennlig hilsen\nNipt Online",
        'doctorMsg'    => "Hei {förnamn}!\nJeg er din ansvarlige lege hos Nipt Online. Her er de tre viktigste tingene før testen din:\n1. Fyll ut helseerklæringen her i portalen i god tid før prøvetakingen. Det tar bare et par minutter.\n2. Ta prøven på en klinikk, og meld fra om prøvetakingsdagen her i portalen etterpå.\n3. Lever prøvesettet hos et PostNord-ombud. Det kan ikke legges i en vanlig postkasse.\nTa kontakt her i chatten hvis du har spørsmål.\nAnsvarlig lege, Nipt Online",
    ];
    return $t[ $key ] ?? null;
}

/* ---------- Orderbekräftelsen (WooCommerce-mallen) ---------- */

/** Fasta etiketter i orderbekräftelsen: svenska (standard) eller norska. */
function mbp_mt_order_labels( bool $no ): array {
    if ( $no ) {
        return [
            'lang' => 'nb', 'payment' => 'Betaling', 'order_total' => 'Ordresum', 'refunded' => 'Refundert', 'net_paid' => 'Betalt etter refusjon',
            'total' => 'Totalt', 'order_number' => 'Ordrenummer', 'important' => 'Viktig:', 'see_clinics' => 'Eller se våre tilknyttede klinikker:',
            'lab' => 'Analysert ved akkreditert laboratorium i Göteborg', 'questions' => 'Spørsmål?', 'domain' => 'niptonline.no',
            'map_label' => 'niptonline.no/har-finns-vi', 'contact' => mbp_mt_contact_email(),
        ];
    }
    return [
        'lang' => 'sv', 'payment' => 'Betalning', 'order_total' => 'Ordersumma', 'refunded' => 'Återbetalat', 'net_paid' => 'Betalt efter återbetalning',
        'total' => 'Totalt', 'order_number' => 'Ordernummer', 'important' => 'Viktigt:', 'see_clinics' => 'Eller se våra anslutna kliniker:',
        'lab' => 'Analyserat i ackrediterat laboratorium i Göteborg', 'questions' => 'Frågor?', 'domain' => 'niptonline.se',
        'map_label' => 'niptonline.se/har-finns-vi', 'contact' => 'info@niptonline.se',
    ];
}

/**
 * Norska texter till orderbekräftelsen för e-posttypen $id. Returnerar bara de fält som ska ersättas
 * (badge, h1, intro, notice, steps, cta_label), eller null för e-posttyper som inte gäller kunden.
 * $v: first, process_link (eller null), clinic (true om kliniken är vald = provtagning på kliniken), amt_txt/order_total_txt/full_refund/partial_rest för återbetalning.
 */
function mbp_mt_order_email( string $id, array $v ): ?array {
    $first = trim( (string) ( $v['first'] ?? '' ) );
    $hei   = trim( 'Hei' . ( $first !== '' ? ', ' . $first : '' ) ) . '!';
    $takk  = trim( 'Takk' . ( $first !== '' ? ', ' . $first : '' ) ) . '!';
    $clinic = ! empty( $v['clinic'] );
    $step_kit   = [ 'Prøvesettet sendes hjem', 'Sendes innen 24 timer.' ];
    $step_hd    = [ 'Fyll ut helseerklæringen', 'Et kort skjema på din personlige side – tar noen minutter.' ];
    // Norska kassan (etapp 3): patienten har redan valt klinik och kan ha bett om hjälp med tidbokning.
    $chosen = trim( (string) ( $v['chosen'] ?? '' ) );
    $help   = ! empty( $v['booking_help'] );
    $step_leave = [ 'Lever prøven', $chosen !== ''
        ? 'Ta med prøvesettet og gyldig legitimasjon til ' . $chosen . '.' . ( $help ? ' Vi bestiller timen for deg og tar kontakt.' : '' )
        : 'Hos en valgfri klinikk fra kartet vårt – drop-in eller timebestilling.' ];
    $step_visit = [ 'Ta prøven på klinikken', $help
        ? 'Vi hjelper deg med å bestille time og tar kontakt. Prøvetaking skjer bare på mandager.'
        : 'Bestill time hos klinikken. Prøvetaking skjer bare på mandager.' ];
    $step_post  = [ 'Send prøven med PostNord', 'Du finner veiledningen på din personlige side.' ];
    $step_res   = [ 'Svaret kommer digitalt', 'I din pasientportal, vanligvis innen 6–10 virkedager.' ];

    switch ( $id ) {
        case 'customer_completed_order':
            return [
                'badge' => 'Prøvesettet ditt er på vei',
                'h1'    => trim( 'Vi har sendt prøvesettet ditt' . ( $first !== '' ? ', ' . $first : '' ) ),
                'intro' => 'Henvisningen din er utstedt og prøvesettet er på vei hjem til deg. '
                    . ( ! empty( $v['process_link'] )
                        ? 'Her er din personlige side – ta vare på lenken, du bruker den gjennom hele undersøkelsen.'
                        : 'Vi sender deg din personlige lenke til undersøkelsen i en egen e-post.' ),
                'steps' => [ $step_hd, $step_leave, $step_res ],
                'notice' => 'Uten utfylt helseerklæring kan ikke blodprøven analyseres. Fyll den ut så snart du kan – det tar bare noen minutter.',
                'cta_label' => ! empty( $v['process_link'] ) ? 'Til min NIPT-undersøkelse' : 'Se våre klinikker',
            ];
        case 'customer_on_hold_order':
            return [
                'badge' => 'Bestilling mottatt', 'h1' => $takk,
                'intro' => 'Betalingen din behandles nå. Så snart den er godkjent bekrefter vi ordren din og begynner å forberede prøven – du trenger ikke gjøre noe mer akkurat nå.',
                'steps' => [], 'cta_label' => '', 'notice' => '',
            ];
        case 'customer_failed_order':
        case 'customer_cancelled_order':
            $avbrutt = ( $id === 'customer_cancelled_order' );
            return [
                'badge' => $avbrutt ? 'Bestillingen ble avbrutt' : 'Betalingen gikk ikke gjennom', 'h1' => $hei,
                'intro' => 'Bestillingen din på niptonline.no kunne ikke fullføres – betalingen ' . ( $avbrutt ? 'ble avbrutt' : 'gikk ikke gjennom' )
                    . '. Ingen penger er trukket. Du kan enkelt prøve igjen med knappen under.',
                'steps' => [], 'cta_label' => 'Prøv igjen', 'notice' => '',
            ];
        case 'customer_partially_refunded_order':
        case 'customer_refunded_order':
            $amt = (string) ( $v['amt_txt'] ?? '' ); $tot = (string) ( $v['order_total_txt'] ?? '' );
            if ( ! empty( $v['full_refund'] ) && ! empty( $v['partial_rest'] ) ) $head = 'Vi har refundert de resterende ' . $amt . '. Hele bestillingen din (' . $tot . ') er nå refundert. ';
            elseif ( ! empty( $v['full_refund'] ) ) $head = 'Vi har refundert hele bestillingen din, ' . $amt . '. ';
            else $head = 'Vi har refundert ' . $amt . ' av bestillingen din. ';
            return [
                'badge' => ! empty( $v['full_refund'] ) ? 'Refusjon' : 'Delvis refusjon', 'h1' => $hei,
                'intro' => $head . 'Beløpet går tilbake til kortet eller betalingsmåten du betalte med, og vises vanligvis på kontoen din innen 5–10 bankdager. Har du spørsmål, er du velkommen til å kontakte oss på ' . mbp_mt_contact_email() . '.',
                'steps' => [], 'cta_label' => '', 'notice' => '',
            ];
        default: // customer_processing_order, customer_invoice
            if ( $clinic ) {
                return [
                    'badge' => 'Ordrebekreftelse', 'h1' => $takk,
                    'intro' => 'Vi har mottatt bestillingen din. Prøven tas på klinikken du har valgt, så du trenger ikke vente på noe prøvesett. Under finner du den personlige siden din der du følger hele undersøkelsen.',
                    'steps' => [ $step_hd, $step_visit, $step_post, $step_res ],
                    'notice' => 'Uten utfylt helseerklæring kan ikke blodprøven tas. Fyll den ut så snart du kan – det tar bare noen minutter.',
                    'cta_label' => ! empty( $v['process_link'] ) ? 'Til min NIPT-undersøkelse' : 'Se våre klinikker',
                ];
            }
            // Kit hjem: portallänken finns redan i det här mejlet (norska ordrar får den vid orderbekräftelsen).
            $has_link = ! empty( $v['process_link'] );
            return [
                'badge' => 'Ordrebekreftelse', 'h1' => $takk,
                'intro' => 'Vi har mottatt bestillingen din og forbereder prøvesettet ditt. '
                    . ( $has_link ? 'Her er din personlige side – ta vare på lenken, du bruker den gjennom hele undersøkelsen.' : 'Du får din personlige lenke til undersøkelsen i en egen e-post.' ),
                'steps' => [ $step_kit, $step_hd, $step_leave, $step_res ],
                'notice' => $has_link ? 'Uten utfylt helseerklæring kan ikke blodprøven analyseres. Fyll den ut så snart du kan – det tar bare noen minutter.' : '',
                'cta_label' => $has_link ? 'Til min NIPT-undersøkelse' : 'Se våre klinikker',
            ];
    }
}

/** Norsk ämnesrad för kundmejl om en order, eller null (svensk order eller mejl till personalen). $filter = current_filter() i ämnesfiltret. */
function mbp_mt_order_subject( $order, string $filter, string $n, bool $partial = false ): ?string {
    if ( ! mbp_mt_is_no( $order ) || strpos( $filter, 'customer_' ) === false ) return null;
    if ( strpos( $filter, 'customer_failed_order' ) !== false )    return sprintf( 'Betalingen gikk ikke gjennom – ordre #%s', $n );
    if ( strpos( $filter, 'customer_cancelled_order' ) !== false ) return sprintf( 'Bestillingen din ble avbrutt – ordre #%s', $n );
    if ( strpos( $filter, 'refunded_order' ) !== false )           return $partial || strpos( $filter, 'partially_refunded_order' ) !== false
        ? sprintf( 'Delvis refusjon – ordre #%s', $n ) : sprintf( 'Din refusjon – ordre #%s', $n );
    if ( strpos( $filter, 'completed_order' ) !== false )          return sprintf( 'Prøvesettet ditt er på vei – ordre #%s', $n );
    if ( strpos( $filter, 'on_hold_order' ) !== false )            return sprintf( 'Vi har mottatt bestillingen din – ordre #%s', $n );
    return sprintf( 'Din bestilling hos niptonline.no (ordre #%s)', $n );
}

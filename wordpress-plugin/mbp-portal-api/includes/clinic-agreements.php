<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   AVTAL MED SAMARBETANDE KLINIKER (Galenius Health AB <-> kliniken)

   Personalen (ägaren) skriver en avtalsmall (Inställningar > Avtal) och skickar den till en klinik. Samtidigt som ägaren klickar
   "Skicka avtal" signerar ägaren elektroniskt för Galenius Health AB. Den utsedda personen på kliniken loggar in i klinikportalen,
   läser avtalet och signerar med en SMS-kod som skickas till personens mobil. Båda parter får en signerad kopia på mejl.

   Det som sparas per avtal är en FRYST kopia av texten (ändringar i mallen efteråt påverkar inte skickade avtal), ett fingeravtryck
   (SHA-256) av titel + text, och bevis för båda signaturerna: namn, tidpunkt, IP-adress, webbläsare och hur personen bekräftades.
   Allt skrivs också i klinikens revisionslogg (mbp_clinic_audit). Inget raderas. Varje händelse (öppnat, läst, signerat m.m.) loggas per avtal,
   se clinic-agreement-log.php.
   ============================================================= */

define( 'MBP_AGR_DB_VERSION', '2' );
define( 'MBP_AGR_COMPANY', 'Galenius Health AB' );
define( 'MBP_AGR_CODE_TTL', 10 * MINUTE_IN_SECONDS );
define( 'MBP_AGR_MAX_BODY', 60000 );

require_once __DIR__ . '/clinic-agreements-pdf.php';
require_once __DIR__ . '/clinic-agreement-log.php';

add_action( 'init', 'mbp_agr_maybe_create_tables' );
function mbp_agr_maybe_create_tables(): void {
    if ( get_option( 'mbp_agr_db_v' ) === MBP_AGR_DB_VERSION && get_option( 'mbp_agr_events_bf' ) === '1' ) return;
    global $wpdb;
    $charset = $wpdb->get_charset_collate();
    $p       = $wpdb->prefix;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( "CREATE TABLE {$p}mbp_clinic_agreements (
        id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        clinic_id            BIGINT UNSIGNED NOT NULL,
        signer_user_id       BIGINT UNSIGNED NOT NULL,
        signer_name          VARCHAR(200) NOT NULL DEFAULT '',
        counterparty_name    VARCHAR(200) NOT NULL DEFAULT '',
        counterparty_org     VARCHAR(32) NOT NULL DEFAULT '',
        counterparty_address VARCHAR(255) NOT NULL DEFAULT '',
        title                VARCHAR(200) NOT NULL,
        body                 LONGTEXT NOT NULL,
        body_hash            CHAR(64) NOT NULL,
        status               VARCHAR(12) NOT NULL DEFAULT 'sent',
        sent_at              DATETIME NOT NULL,
        sent_by_staff_id     BIGINT UNSIGNED NOT NULL,
        sent_by_name         VARCHAR(160) NOT NULL DEFAULT '',
        sent_ip              VARCHAR(64) NOT NULL DEFAULT '',
        sent_ua              VARCHAR(255) NOT NULL DEFAULT '',
        signed_at            DATETIME NULL DEFAULT NULL,
        signed_ip            VARCHAR(64) NOT NULL DEFAULT '',
        signed_ua            VARCHAR(255) NOT NULL DEFAULT '',
        signed_username      VARCHAR(64) NOT NULL DEFAULT '',
        signed_mobile_masked VARCHAR(24) NOT NULL DEFAULT '',
        withdrawn_at         DATETIME NULL DEFAULT NULL,
        withdrawn_by         VARCHAR(160) NOT NULL DEFAULT '',
        PRIMARY KEY  (id),
        KEY clinic_id (clinic_id),
        KEY status (status)
    ) {$charset};" );
    dbDelta( mbp_agr_events_schema( $charset ) );
    mbp_agr_backfill_events();
    update_option( 'mbp_agr_db_v', MBP_AGR_DB_VERSION, false );
}

/* ---------- Text ---------- */

/** Ren text: radbrytningar normaliserade, inga taggar, blanksteg i radslut borta. */
function mbp_agr_clean_text( $raw ): string {
    $s = str_replace( [ "\r\n", "\r" ], "\n", (string) $raw );
    $s = wp_strip_all_tags( $s );
    $s = preg_replace( '/[ \t]+\n/', "\n", $s );
    $s = preg_replace( "/\n{3,}/", "\n\n", $s );
    return trim( (string) $s );
}

/** Platshållare i hakparentes ("[belopp]") som någon glömt fylla i. Avtal med sådana skickas inte. */
function mbp_agr_placeholders( string $body ): array {
    preg_match_all( '/\[[^\]\n]{1,600}\]/u', $body, $m );
    return array_values( array_unique( $m[0] ?? [] ) );
}

/**
 * Enkel formatering: "# Rubrik", "## Underrubrik", "- punkt", tomma rader mellan stycken. Allt annat blir brödtext.
 * Returnerar säker HTML (allt escapas).
 */
function mbp_agr_body_html( string $body ): string {
    $out = ''; $list = false; $para = [];
    $flush = function () use ( &$out, &$para ) {
        if ( $para ) { $out .= '<p style="margin:0 0 12px;line-height:1.6">' . implode( '<br>', array_map( 'esc_html', $para ) ) . '</p>'; $para = []; }
    };
    foreach ( explode( "\n", $body ) as $line ) {
        if ( preg_match( '/^-\s+(.*)$/u', $line, $m ) ) {
            $flush();
            if ( ! $list ) { $out .= '<ul style="margin:0 0 12px;padding-left:22px;line-height:1.6">'; $list = true; }
            $out .= '<li>' . esc_html( $m[1] ) . '</li>';
            continue;
        }
        if ( $list ) { $out .= '</ul>'; $list = false; }
        if ( preg_match( '/^##\s+(.*)$/u', $line, $m ) )      { $flush(); $out .= '<h3 style="margin:18px 0 6px;font-size:15px">' . esc_html( $m[1] ) . '</h3>'; }
        elseif ( preg_match( '/^#\s+(.*)$/u', $line, $m ) )   { $flush(); $out .= '<h2 style="margin:22px 0 8px;font-size:17px">' . esc_html( $m[1] ) . '</h2>'; }
        elseif ( trim( $line ) === '' )                         { $flush(); }
        else                                                    { $para[] = $line; }
    }
    $flush();
    if ( $list ) $out .= '</ul>';
    return $out;
}

/** Fingeravtryck av det som signeras: titel och text. Samma text ger alltid samma värde. */
function mbp_agr_hash( string $title, string $body ): string {
    return hash( 'sha256', $title . "\n\n" . $body );
}

/** SMS-kodens hash är bunden till avtalet och användaren, så en kod kan inte användas för något annat. */
function mbp_agr_code_hash( string $code, int $agreement_id, int $user_id ): string {
    return hash_hmac( 'sha256', $agreement_id . '|' . $user_id . '|' . $code, wp_salt( 'auth' ) );
}

/* ---------- Mall (ett enda aktuellt utkast, sparas i en option) ---------- */

function mbp_agr_template(): array {
    $t = get_option( 'mbp_agr_template' );
    if ( is_string( $t ) ) $t = json_decode( $t, true );
    return [
        'title' => is_array( $t ) ? (string) ( $t['title'] ?? '' ) : '',
        'body'  => is_array( $t ) ? (string) ( $t['body'] ?? '' ) : '',
        'updatedAt' => is_array( $t ) ? (string) ( $t['updatedAt'] ?? '' ) : '',
        'updatedBy' => is_array( $t ) ? (string) ( $t['updatedBy'] ?? '' ) : '',
    ];
}

/* ---------- Läsning ---------- */

function mbp_agr_get( int $id ): ?array {
    global $wpdb;
    $r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mbp_clinic_agreements WHERE id = %d", $id ), ARRAY_A );
    return $r ?: null;
}

/** Avtalet som JSON till frontend. Texten följer med (den är liten och behövs för att läsa avtalet). */
function mbp_agr_format( array $a, ?array $clinic = null ): array {
    $status = (string) $a['status'];
    return [
        'id'         => (int) $a['id'],
        'clinicId'   => (int) $a['clinic_id'],
        'clinicName' => $clinic ? (string) $clinic['name'] : '',
        'title'      => (string) $a['title'],
        'body'       => (string) $a['body'],
        'hash'       => (string) $a['body_hash'],
        'status'     => $status,
        'signerUserId' => (int) $a['signer_user_id'],
        'signerName' => (string) $a['signer_name'],
        'company'    => MBP_AGR_COMPANY,
        'counterpartyName'    => (string) $a['counterparty_name'],
        'counterpartyOrg'     => (string) $a['counterparty_org'],
        'counterpartyAddress' => (string) $a['counterparty_address'],
        'sentAt'     => (string) $a['sent_at'],
        'sentBy'     => (string) $a['sent_by_name'],
        'sentIp'     => (string) $a['sent_ip'],
        'signedAt'   => $a['signed_at'] ?: null,
        'signedIp'   => (string) $a['signed_ip'],
        'signedUsername' => (string) $a['signed_username'],
        'signedMobile'   => (string) $a['signed_mobile_masked'],
        'withdrawnAt'=> $a['withdrawn_at'] ?: null,
        'withdrawnBy'=> (string) $a['withdrawn_by'],
    ];
}

function mbp_agr_user_agent(): string {
    return mb_substr( (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ), 0, 255 );
}

/* ---------- Mejl med signerad kopia ---------- */

function mbp_agr_signed_mail_html( array $a, string $clinic_name, bool $has_pdf = false ): string {
    if ( ! empty( $a['counterparty_name'] ) ) $clinic_name = (string) $a['counterparty_name'];
    $row = static function ( string $k, string $v ): string {
        return '<tr><td style="padding:4px 14px 4px 0;color:#5b6b70;vertical-align:top;white-space:nowrap">' . esc_html( $k ) . '</td><td style="padding:4px 0">' . esc_html( $v ) . '</td></tr>';
    };
    $html  = '<p style="margin:0 0 14px">' . ( $has_pdf
        ? 'Avtalet är signerat av båda parter. Det bifogade PDF-dokumentet är er kopia. Samma text finns också här nedanför.'
        : 'Avtalet nedan är signerat av båda parter. Spara det här mejlet som er kopia.' ) . '</p>';
    $html .= '<h2 style="margin:18px 0 4px;font-size:18px">' . esc_html( $a['title'] ) . '</h2>';
    $html .= '<p style="margin:0 0 14px;color:#5b6b70">Mellan ' . esc_html( MBP_AGR_COMPANY ) . ' och ' . esc_html( $clinic_name ) . '</p>';
    $html .= mbp_agr_body_html( (string) $a['body'] );
    $html .= '<hr style="border:none;border-top:1px solid #d9e2e4;margin:22px 0">';
    $html .= '<h3 style="margin:0 0 8px;font-size:15px">Elektroniska signaturer</h3>';
    $html .= '<table style="border-collapse:collapse;font-size:14px;margin-bottom:14px">';
    $html .= $row( 'För ' . MBP_AGR_COMPANY, (string) $a['sent_by_name'] );
    $html .= $row( 'Signerade', (string) $a['sent_at'] . ' (vid utskick av avtalet)' );
    $html .= $row( 'IP-adress', (string) $a['sent_ip'] );
    $html .= '</table><table style="border-collapse:collapse;font-size:14px;margin-bottom:14px">';
    $html .= $row( 'För ' . $clinic_name, (string) $a['signer_name'] );
    $html .= $row( 'Signerade', (string) $a['signed_at'] );
    $html .= $row( 'Bekräftat med', 'SMS-kod till mobil ' . (string) $a['signed_mobile_masked'] . ', efter inloggning med användarnamn, lösenord och SMS-kod' );
    $html .= $row( 'IP-adress', (string) $a['signed_ip'] );
    $html .= '</table>';
    $html .= '<p style="margin:0;font-size:12px;color:#5b6b70;word-break:break-all">Avtalets fingeravtryck (SHA-256): ' . esc_html( (string) $a['body_hash'] ) . '<br>Avtals-ID: ' . (int) $a['id'] . '</p>';
    return $html;
}

/**
 * Dold kopia (Bcc) av alla avtalsmejl till ägaren, så att ägaren ser att de går iväg och hur de ser ut. Standard är ägarens adress.
 * Stäng av genom att spara en tom option mbp_agr_bcc (eller ange en annan adress där).
 */
function mbp_agr_bcc_address(): string {
    $v = get_option( 'mbp_agr_bcc', 'borair@hotmail.com' );
    $v = is_string( $v ) ? trim( $v ) : '';
    return is_email( $v ) ? $v : '';
}

/**
 * Skickar ett avtalsmejl i niptonline-designen (samma skal och avsändare som patientmejlen). Saknas mallen faller det tillbaka på WooCommerce-mallen.
 * $body_html är redan escapead HTML.
 */
function mbp_agr_send_branded_mail( string $to, string $subject, string $heading, string $body_html, array $files = [] ): bool {
    if ( ! function_exists( 'WC' ) ) return false;
    $mailer  = WC()->mailer();
    $headers = [ 'Content-Type: text/html; charset=UTF-8' ];
    $bcc = mbp_agr_bcc_address();
    if ( $bcc !== '' && strtolower( $bcc ) !== strtolower( $to ) ) $headers[] = 'Bcc: ' . $bcc;
    if ( ! function_exists( 'mbp_niptonline_notice_email_html' ) || ! class_exists( 'MBP_Niptonline_Email_State' ) ) {
        return (bool) $mailer->send( $to, $subject, $mailer->wrap_message( $heading, $body_html ), $headers, $files );
    }
    MBP_Niptonline_Email_State::$header_brand  = true;
    MBP_Niptonline_Email_State::$sending_brand = true;
    try {
        $html = mbp_niptonline_notice_email_html( $heading, $body_html, false, MBP_AGR_COMPANY . ', org.nr 559522-9054' );
        return (bool) $mailer->send( $to, $subject, $html, $headers, $files );
    } finally {
        MBP_Niptonline_Email_State::$header_brand  = false;
        MBP_Niptonline_Email_State::$sending_brand = false;
    }
}

function mbp_agr_send_signed_copies( array $a ): array {
    $clinic = mbp_clinic_get( (int) $a['clinic_id'] );
    $cname  = ! empty( $a['counterparty_name'] ) ? (string) $a['counterparty_name'] : ( $clinic ? (string) $clinic['name'] : 'kliniken' );
    $to     = [];
    $admin  = (string) get_option( 'admin_email' );
    if ( is_email( $admin ) ) $to[] = $admin;
    if ( $clinic && is_email( (string) $clinic['email'] ) ) $to[] = (string) $clinic['email'];
    $to = array_values( array_unique( $to ) );
    if ( ! $to || ! function_exists( 'WC' ) ) return [];
    // PDF-kopia som bilaga. Går det inte att skapa PDF:en skickas mejlet ändå (texten finns i mejlet), och det loggas.
    $files = []; $dir = '';
    try {
        $pdf = mbp_agr_pdf( $a, $cname );
        $dir = trailingslashit( get_temp_dir() ) . 'mbp-agr-' . wp_generate_password( 12, false );
        if ( strncmp( $pdf, '%PDF-', 5 ) === 0 && wp_mkdir_p( $dir ) ) {
            $f = $dir . '/' . mbp_agr_pdf_filename( $a );
            if ( file_put_contents( $f, $pdf ) !== false ) $files[] = $f;
        }
    } catch ( \Throwable $e ) {
        error_log( 'mbp_agr_pdf misslyckades för avtal ' . (int) $a['id'] . ': ' . $e->getMessage() );
    }
    if ( ! $files ) error_log( 'mbp_agr: signerad kopia skickas utan PDF för avtal ' . (int) $a['id'] );
    $body   = mbp_agr_signed_mail_html( $a, $cname, (bool) $files );
    $sent   = [];
    foreach ( $to as $addr ) {
        $ok = mbp_agr_send_branded_mail( $addr, 'Signerat avtal: ' . $a['title'] . ' (' . $cname . ')', 'Signerat avtal', $body, $files );
        if ( $ok ) $sent[] = $addr;
        mbp_agr_log( $a, $ok ? 'copy_mailed' : 'copy_failed', [ 'detail' => $addr . ( $files ? ', med PDF' : ', utan PDF' ) ] );
    }
    foreach ( $files as $f ) @unlink( $f );
    if ( $dir !== '' && is_dir( $dir ) ) @rmdir( $dir );
    return $sent;
}

/* ---------- Motpartens bolagsuppgifter (fylls i avtalstexten vid utskick) ---------- */

/** Platshållare i dubbla klamrar ({{klinik_bolag}} m.fl.) byts mot uppgifterna som anges när avtalet skickas. */
function mbp_agr_fill( string $text, array $v ): string {
    return strtr( $text, [
        '{{klinik_bolag}}'   => (string) ( $v['name'] ?? '' ),
        '{{klinik_orgnr}}'   => (string) ( $v['org'] ?? '' ),
        '{{klinik_adress}}'  => (string) ( $v['address'] ?? '' ),
        '{{signerare}}'      => (string) ( $v['signer'] ?? '' ),
    ] );
}

/** Senast använda bolagsuppgifter per klinik (id => [name, org, address]), så att de inte behöver skrivas om. */
function mbp_agr_counterparties(): array {
    $c = get_option( 'mbp_agr_counterparties' );
    if ( is_string( $c ) ) $c = json_decode( $c, true );
    return is_array( $c ) ? $c : [];
}

function mbp_agr_save_counterparty( int $clinic_id, array $v ): void {
    $all = mbp_agr_counterparties();
    $all[ (string) $clinic_id ] = [ 'name' => (string) $v['name'], 'org' => (string) $v['org'], 'address' => (string) $v['address'] ];
    update_option( 'mbp_agr_counterparties', wp_json_encode( $all, JSON_UNESCAPED_UNICODE ), false );
}

/** Avtalstext (utkast) för samarbete med provtagande klinik, inkl. Bilaga A (ersättning) och Bilaga B (PUB-avtal). Bör läsas av jurist innan det skickas. */
function mbp_agr_draft_body(): string {
    return <<<'TXT'
# Samarbetsavtal om provtagning

## Parter
Galenius Health AB, org.nr 559522-9054, Gamla vägen 1, 426 77 Västra Frölunda ("Galenius"), som driver tjänsterna niptonline och Mina Blodprover.

{{klinik_bolag}}, org.nr {{klinik_orgnr}}, {{klinik_adress}} ("Kliniken").

## 1. Bakgrund och bilagor
Galenius erbjuder NIPT (icke-invasivt prenatalt test) till patienter. Patienter som har beställt testet kan lämna blodprovet hos Kliniken. Det här avtalet reglerar uppdraget och hur Kliniken och Galenius samarbetar.

Till avtalet hör Bilaga A (ersättning) och Bilaga B (personuppgiftsbiträdesavtal). Bilagorna är en del av avtalet. Vid motstridighet i frågor om personuppgifter gäller Bilaga B före övriga delar.

## 2. Uppdraget
Kliniken tar blodprov på patienter som har beställt av Galenius. I uppdraget ingår:
- legitimering av patienten,
- venös blodprovtagning,
- förpackning av blodprovet enligt Galenius instruktion,
- registrering av provkit-ID i klinikportalen.

Om patienten inte har fyllt i hälsodeklarationen före besöket ska Kliniken hjälpa patienten genom att skicka hälsodeklarationen från klinikportalen till patienten.

I uppdraget ingår inte rådgivning om resultat, tolkning, medicinsk bedömning eller uppföljning. Det sköts uteslutande av Galenius.

## 3. Ansvarsfördelning
Galenius är vårdgivare för verksamheten och har det övergripande ansvaret för vården, patientsäkerheten, journalen, remissen, provsvaret och uppföljningen därefter, tillsammans med ansvarig läkare hos Galenius.

Kliniken utför provtagningen som uppdragstagare åt Galenius och inom Galenius verksamhet. Kliniken ansvarar för att provtagningen utförs korrekt enligt avtalet och Galenius instruktioner.

## 4. Klinikens åtaganden
Kliniken ska under hela avtalstiden
- ha ansvarsförsäkring och patientförsäkring som omfattar uppdraget,
- säkerställa att provtagningen utförs av utbildad personal med den kompetens som behövs för venös blodprovtagning,
- arbeta enligt Galenius ledningssystem, rutiner och instruktioner och medverka i Galenius egenkontroll enligt patientsäkerhetsreglerna, bland annat genom att lämna den information Galenius behöver,
- anmäla avvikelser till Galenius utan fördröjning enligt punkt 9,
- lagerhålla provkit som Galenius skickar, förvara dem enligt Galenius anvisningar och bara använda provkit som Galenius har tilldelat Kliniken. Provkiten tillhör Galenius. Skadade provkit, eller provkit som passerat sista användningsdag, ska inte användas.

## 5. Galenius åtaganden
Galenius ska
- tillhandahålla tillgång till klinikportalen, provkit, tidbok och support,
- tillhandahålla provtagningsinstruktion,
- se till att patienterna är informerade och att de har fått hälsodeklarationen att fylla i,
- göra den medicinska bedömningen av om ett test är lämpligt för patienten.

Patienten ska i första hand kontakta ansvarig läkare hos Galenius eller Galenius kundtjänst. Kliniken förväntas inte erbjuda kundtjänst, förutom för bokad tid och administrationen av den, såsom ombokning och avbokning.

## 6. Ersättning och fakturering
Ersättning till Kliniken per provtagning framgår av Bilaga A. Kliniken fakturerar Galenius månadsvis med betalningsvillkor 30 dagar. Belopp anges exklusive moms. Kliniken fakturerar utan moms så länge verksamheten är momsbefriad (sjukvård).

Patienten betalar ingenting till Kliniken på plats. Patienten betalar till Galenius, och Kliniken fakturerar Galenius för provtagningarna.

## 7. Uteblivna och avbokade besök
Ett besök ska avbokas senast 24 timmar före den bokade tiden. Då utgår ingen avgift. Avbokas besöket mindre än 24 timmar före den bokade tiden, eller uteblir patienten, har Kliniken rätt till ersättning med 50 procent av ersättningen för en provtagning enligt Bilaga A.

## 8. Personuppgifter och säkerhet
Galenius är personuppgiftsansvarig och Kliniken är personuppgiftsbiträde. Därför ingår Bilaga B, ett personuppgiftsbiträdesavtal enligt artikel 28 i dataskyddsförordningen (GDPR).

Så fungerar inloggning och säkerhet i klinikportalen:
- Varje användare hos Kliniken har ett eget användarnamn. Delade inloggningar får inte förekomma.
- Inloggning kräver användarnamn, lösenord och en engångskod, antingen som SMS till användarens mobiltelefon eller från en autentiseringsapp.
- Galenius skapar och avaktiverar användare. Kliniken ska genast meddela Galenius när en användare slutar eller inte längre ska ha tillgång.
- Åtgärder i klinikportalen loggas.

Galenius ansvarar för patientjournalen, och dokumentationen av provtagningen görs i klinikportalen på Galenius uppdrag. Patientuppgifterna lagras i klinikportalen och raderas enligt rutin hos den av Galenius verksamheter som ansvarar för beställningen. Kliniken får inte kopiera, fotografera, skriva ner eller på annat sätt spara patientuppgifter utanför klinikportalen, inte heller kopia av patientens legitimation.

En tid kan bokas av patienten själv eller av Galenius för patientens räkning. Bokas tiden direkt hos Kliniken, till exempel via Boka Direkt, får Kliniken del av patientens uppgifter genom bokningen enligt Klinikens avtal med Boka Direkt, oavsett om det är patienten eller Galenius som bokar. Galenius lämnar då bara de uppgifter som behövs för bokningen. Uppgifter som gäller den bokade tiden, till exempel namn, kontaktuppgifter, tid och tjänstens namn ("Provtagning - NIPT"), lagras då hos Kliniken och hanteras enligt Klinikens egna rutiner. Eftersom tjänstens namn visar att patienten ska lämna ett prenatalt test är bokningen en känslig uppgift. Kliniken ska därför hantera den med särskild aktsamhet, bara ge tillgång till personal som behöver den för bokningen och provtagningen, och inte använda den för något annat ändamål. Kliniken får inte lagra några andra personuppgifter om patienten än de som gäller den bokade tiden.

Kliniken ska anmäla en personuppgiftsincident, eller misstanke om en sådan, till Galenius inom 24 timmar från det Kliniken fick vetskap om den.

När avtalet upphör upphör också Klinikens tillgång till klinikportalen.

## 9. Avvikelser och kvalitet
Fel och avvikelser, till exempel felmärkt prov, fel patient, patientskada eller saknade eller skadade provkit, ska rapporteras inom 24 timmar. Rapporteringen sker i det kvalitetsledningssystem som Galenius tillhandahåller i klinikportalen, eller på det sätt Galenius skriftligt anvisar om funktionen inte är tillgänglig.

Rapporten utreds av medicinskt ansvarig läkare hos Galenius, som tar ställning till om ytterligare åtgärd behöver vidtas. Galenius ansvarar som vårdgivare för utredning och eventuell anmälan enligt lex Maria. Kliniken ska medverka i utredningen och lämna de uppgifter som behövs.

## 10. Sekretess
Parterna och deras personal ska hålla patientuppgifter och affärsuppgifter hemliga och inte lämna ut dem till utomstående. Sekretessen gäller även efter att avtalet har upphört.

## 11. Ansvar och försäkring
Galenius ska ha patientförsäkring och ansvarsförsäkring som omfattar verksamheten. Kliniken ska ha ansvarsförsäkring och patientförsäkring som omfattar uppdraget. Båda parter ska behålla sina försäkringar under avtalstiden. Parterna ansvarar enligt allmänna skadeståndsrättsliga regler för skada de orsakar. Ingen part ansvarar för försening eller underlåtenhet som beror på omständigheter utanför dess kontroll, såsom strömavbrott, krig, naturhändelser eller myndighetsbeslut.

## 12. Varumärke och exklusivitet
Kliniken får använda varumärkena niptonline och Mina Blodprover, deras logotyper och Galenius beskrivning av tjänsten för att informera om att Kliniken tar blodprov inom samarbetet. Rätten gäller bara under avtalstiden och i den form Galenius tillhandahåller.

Under avtalstiden åtar sig Kliniken att inte erbjuda sina tjänster till konkurrerande NIPT-verksamhet, det vill säga annan verksamhet som erbjuder NIPT till patienter. Åtagandet gäller bara NIPT och begränsar inte Kliniken i övrig verksamhet.

## 13. Avtalstid och uppsägning
Avtalet gäller från och med 2026-12-23 eller, om det signeras senare, från den dag då båda parter har signerat det, och gäller tills vidare. Vardera parten kan säga upp avtalet med tre månaders skriftlig uppsägningstid.

Vid allvarligt avtalsbrott har båda parter rätt att frånträda avtalet med omedelbar verkan. Som allvarligt avtalsbrott räknas till exempel brott mot sekretess eller Bilaga B, att Kliniken förlorar sin försäkring, att personal utan rätt kompetens utför provtagning, att personal som utför provtagning förlorar sin legitimation, eller upprepade avvikelser som äventyrar patientsäkerheten.

Vid uppsägning eller frånträdande ska parterna komma överens om hur pågående patienter ska hanteras, så att risken för att patienter drabbas av uppsägningen blir så liten som möjligt. Kliniken ska lämna tillbaka oanvända provkit till Galenius.

## 14. Ändringar
Ändringar och tillägg till avtalet, inklusive ändringar av Bilaga A, ska göras skriftligt och godkännas av båda parter.

## 15. Överlåtelse
Ingen part får överlåta sina rättigheter eller skyldigheter enligt avtalet utan den andra partens skriftliga godkännande.

## 16. Tillämplig lag och tvist
Svensk lag gäller för avtalet. Vid tvist ska parterna i första hand försöka hitta en överenskommelse för att lösa tvisten. Kan parterna inte enas avgörs tvisten av svensk allmän domstol, med Göteborgs tingsrätt som första instans.

## 17. Signering
Avtalet signeras elektroniskt. Galenius signerar när avtalet skickas till Kliniken. Kliniken signerar genom {{signerare}} i klinikportalen med en SMS-kod. Båda parter får en signerad kopia som PDF på mejl.

# Bilaga A. Ersättning

## Ersättning per genomförd provtagning
Alla belopp är i svenska kronor (SEK) och anges exklusive moms.
- Norsk patient: 500 kronor per provtagning.
- Svensk patient: 300 kronor per provtagning.
- Sent avbokat besök (mindre än 24 timmar före) eller uteblivet besök: 50 procent av ersättningen per provtagning, det vill säga 250 kronor för norsk patient och 150 kronor för svensk patient.

Provtagningen ersätts även om analysen senare inte kan genomföras eller om patienten får återbetalning av Galenius.

## Fakturering och betalning
Kliniken fakturerar Galenius Health AB, org.nr 559522-9054, månadsvis i efterskott. Fakturan ska bifoga fakturaunderlag i form av rapportutdrag ur klinikportalen där samtliga månadens provtagningar är registrerade. Uteblivna och sent avbokade besök redovisas på fakturan eller i en bilaga till den.

Betalning sker inom 30 dagar från fakturadatum. Vid dröjsmål med betalning utgår dröjsmålsränta enligt räntelagen.

Patienten betalar ingenting på plats hos Kliniken. Patientens betalning sker till Galenius Health AB.

# Bilaga B. Personuppgiftsbiträdesavtal

## 1. Parter och bakgrund
Galenius Health AB, org.nr 559522-9054 ("Personuppgiftsansvarig"), och {{klinik_bolag}}, org.nr {{klinik_orgnr}} ("Biträdet"), har ingått Samarbetsavtal om provtagning ("Huvudavtalet"). Detta personuppgiftsbiträdesavtal ingår som Bilaga B och uppfyller kraven i artikel 28 i dataskyddsförordningen (EU 2016/679).

## 2. Roller
Personuppgiftsansvarig bestämmer ändamålen och medlen för behandlingen. Biträdet behandlar personuppgifter för den Personuppgiftsansvariges räkning.

Galenius är vårdgivare och ansvarar för patientjournalen. Biträdet utför provtagningen som uppdragstagare inom Galenius verksamhet och för ingen egen journal. Dokumentationen av provtagningen görs i klinikportalen på Personuppgiftsansvariges uppdrag.

En tid kan bokas av patienten själv eller av Personuppgiftsansvarig för patientens räkning. Bokas en tid direkt hos Biträdet, till exempel via Boka Direkt, får Biträdet uppgifter om patienten och den bokade tiden (till exempel namn, kontaktuppgifter, tid och tjänstens namn, "Provtagning - NIPT") genom bokningen, oavsett om det är patienten eller Personuppgiftsansvarig som bokar. Personuppgiftsansvarig lämnar då bara de uppgifter som behövs för bokningen. Den behandlingen sker för Biträdets egna bokningsändamål, enligt Biträdets avtal med Boka Direkt och Biträdets egna rutiner. Biträdet är själv personuppgiftsansvarigt för den behandlingen och ansvarar för att informera patienten om den. Den omfattas inte av det här avtalet, och Personuppgiftsansvarig ansvarar inte för den. Eftersom tjänstens namn visar att patienten ska lämna ett prenatalt test är bokningen en känslig uppgift, som Biträdet ska hantera med särskild aktsamhet, bara ge tillgång till personal som behöver den för bokningen och provtagningen, och inte använda för något annat ändamål. Biträdet får inte lagra andra personuppgifter om patienten än de som gäller den bokade tiden.

## 3. Vad som behandlas
De uppgifter som Biträdet behandlar för Personuppgiftsansvariges räkning enligt det här avtalet kallas nedan "Personuppgifterna".
- Ändamål: genomföra provtagning åt Personuppgiftsansvarig, det vill säga legitimera patienten, registrera provtagningen i klinikportalen, hantera bokad tid i klinikportalens tidbok och skicka hälsodeklarationen till patienten.
- Registrerade: patienter som har beställt test av Personuppgiftsansvarig och som valt Biträdet för provtagning.
- Personuppgifter: namn, person- eller identitetsnummer, kontaktuppgifter, bokad tid, ordernummer, provkit-ID samt uppgift om att patienten beställt ett prenatalt test och om hälsodeklarationen är ifylld. Uppgifterna rör hälsa och är därför känsliga personuppgifter.
- Behandlingens varaktighet: så länge Huvudavtalet gäller.
- Bokningsuppgifter som Biträdet själv får genom en bokning direkt hos Biträdet enligt punkt 2 ingår inte i Personuppgifterna.

## 4. Instruktioner
Biträdet får bara behandla Personuppgifterna enligt Personuppgiftsansvariges dokumenterade instruktioner. Huvudavtalet och Personuppgiftsansvariges anvisningar i klinikportalen är sådana instruktioner. Anser Biträdet att en instruktion strider mot dataskyddsreglerna ska Biträdet genast underrätta Personuppgiftsansvarig.

## 5. Sekretess och personal
Biträdet ska se till att alla som behandlar Personuppgifterna är bundna av tystnadsplikt eller sekretessåtagande och bara har tillgång till uppgifterna i den utsträckning arbetet kräver. Biträdet ska instruera personalen om detta avtal.

## 6. Säkerhet
Biträdet ska vidta lämpliga tekniska och organisatoriska säkerhetsåtgärder enligt artikel 32. Det innebär minst att
- varje användare har ett eget användarnamn och lösenord samt engångskod via SMS eller autentiseringsapp, och att inloggningar aldrig delas,
- inloggade enheter hålls uppdaterade och låsta när de inte används, och att klinikportalen inte används på offentliga eller delade datorer,
- patientuppgifter inte kopieras, fotograferas eller sparas utanför klinikportalen, med undantag för uppgifter om en bokad tid enligt punkt 2,
- användare som slutar meddelas till Personuppgiftsansvarig utan dröjsmål.

## 7. Underbiträden och tredjeland
Biträdet får inte anlita underbiträde utan Personuppgiftsansvariges föregående skriftliga godkännande. Biträdet får inte föra över Personuppgifterna till land utanför EU/EES. Biträdets eget bokningssystem, till exempel Boka Direkt, är inte underbiträde eftersom Personuppgifterna inte behandlas där. Biträdet får inte föra in Personuppgifterna i sådana system.

## 8. Hjälp till Personuppgiftsansvarig
Biträdet ska utan dröjsmål vidarebefordra en begäran från en registrerad till Personuppgiftsansvarig och inte själv besvara den. Biträdet ska i rimlig utsträckning hjälpa Personuppgiftsansvarig att uppfylla sina skyldigheter enligt artiklarna 32 till 36, bland annat vid registrerades rättigheter, konsekvensbedömningar och kontakt med tillsynsmyndighet.

## 9. Personuppgiftsincident
Biträdet ska anmäla en personuppgiftsincident, eller misstanke om en sådan, till Personuppgiftsansvarig inom 24 timmar från det Biträdet fick vetskap om den. Anmälan ska så långt det går beskriva incidenten, vilka uppgifter och hur många registrerade den berör, de sannolika följderna och vilka åtgärder som vidtagits. Det gäller inte bokningsuppgifter enligt punkt 2, som Biträdet själv ansvarar för.

## 10. Radering och återlämnande
De patientuppgifter som Biträdet behandlar för Personuppgiftsansvariges räkning finns i klinikportalen och lagras inte hos Biträdet. När Huvudavtalet upphör stängs Biträdets tillgång till klinikportalen. Uppgifter som Biträdet trots förbudet i punkt 6 har sparat utanför klinikportalen, utöver bokningsuppgifter enligt punkt 2, ska utan dröjsmål raderas eller lämnas till Personuppgiftsansvarig, om inte lag kräver att de sparas. Biträdet ska på begäran bekräfta detta skriftligt.

## 11. Granskning
Biträdet ska på begäran lämna den information som behövs för att visa att detta avtal följs och ska medge granskning, med rimligt varsel, av Personuppgiftsansvarig eller av en revisor som denne utsett.

## 12. Ansvar och giltighet
Ansvar för skada på grund av behandling av personuppgifter bestäms av artikel 82 i dataskyddsförordningen. Avtalet gäller så länge Biträdet behandlar personuppgifter för Personuppgiftsansvarigs räkning. Det signeras tillsammans med Huvudavtalet.
TXT;
}

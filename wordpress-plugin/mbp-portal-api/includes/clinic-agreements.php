<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   AVTAL MED SAMARBETANDE KLINIKER (Galenius Health AB <-> kliniken)

   Personalen (ägaren) skriver en avtalsmall (Inställningar > Avtal) och skickar den till en klinik. Samtidigt som ägaren klickar
   "Skicka avtal" signerar ägaren elektroniskt för Galenius Health AB. Den utsedda personen på kliniken loggar in i klinikportalen,
   läser avtalet och signerar med en SMS-kod som skickas till personens mobil. Båda parter får en signerad kopia på mejl.

   Det som sparas per avtal är en FRYST kopia av texten (ändringar i mallen efteråt påverkar inte skickade avtal), ett fingeravtryck
   (SHA-256) av titel + text, och bevis för båda signaturerna: namn, tidpunkt, IP-adress, webbläsare och hur personen bekräftades.
   Allt skrivs också i klinikens revisionslogg (mbp_clinic_audit). Inget raderas.
   ============================================================= */

define( 'MBP_AGR_DB_VERSION', '1' );
define( 'MBP_AGR_COMPANY', 'Galenius Health AB' );
define( 'MBP_AGR_CODE_TTL', 10 * MINUTE_IN_SECONDS );
define( 'MBP_AGR_MAX_BODY', 60000 );

add_action( 'init', 'mbp_agr_maybe_create_tables' );
function mbp_agr_maybe_create_tables(): void {
    if ( get_option( 'mbp_agr_db_v' ) === MBP_AGR_DB_VERSION ) return;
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

function mbp_agr_signed_mail_html( array $a, string $clinic_name ): string {
    if ( ! empty( $a['counterparty_name'] ) ) $clinic_name = (string) $a['counterparty_name'];
    $row = static function ( string $k, string $v ): string {
        return '<tr><td style="padding:4px 14px 4px 0;color:#5b6b70;vertical-align:top;white-space:nowrap">' . esc_html( $k ) . '</td><td style="padding:4px 0">' . esc_html( $v ) . '</td></tr>';
    };
    $html  = '<p style="margin:0 0 14px">Avtalet nedan är signerat av båda parter. Spara det här mejlet som er kopia.</p>';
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

function mbp_agr_send_signed_copies( array $a ): array {
    $clinic = mbp_clinic_get( (int) $a['clinic_id'] );
    $cname  = ! empty( $a['counterparty_name'] ) ? (string) $a['counterparty_name'] : ( $clinic ? (string) $clinic['name'] : 'kliniken' );
    $to     = [];
    $admin  = (string) get_option( 'admin_email' );
    if ( is_email( $admin ) ) $to[] = $admin;
    if ( $clinic && is_email( (string) $clinic['email'] ) ) $to[] = (string) $clinic['email'];
    $to = array_values( array_unique( $to ) );
    if ( ! $to || ! function_exists( 'WC' ) ) return [];
    $mailer = WC()->mailer();
    $html   = $mailer->wrap_message( 'Signerat avtal', mbp_agr_signed_mail_html( $a, $cname ) );
    $sent   = [];
    foreach ( $to as $addr ) {
        if ( $mailer->send( $addr, 'Signerat avtal: ' . $a['title'] . ' (' . $cname . ')', $html, [ 'Content-Type: text/html; charset=UTF-8' ] ) ) $sent[] = $addr;
    }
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

/** Utkast till avtalstext. Ägaren granskar och fyller i det som står inom [hakparentes] innan avtalet går att skicka. Bör läsas av jurist. */
function mbp_agr_draft_body(): string {
    return <<<'TXT'
# Samarbetsavtal om provtagning

## Parter
Galenius Health AB, org.nr 559522-9054, Gamla vägen 1, 426 77 Västra Frölunda ("Galenius"), som driver tjänsten Nipt Online.

{{klinik_bolag}}, org.nr {{klinik_orgnr}}, {{klinik_adress}} ("Kliniken").

## 1. Bakgrund
Galenius erbjuder NIPT (icke-invasivt prenatalt test) till patienter via Nipt Online. Patienter som beställt testet kan välja att lämna blodprovet hos Kliniken. Det här avtalet reglerar hur Kliniken och Galenius samarbetar kring detta.

## 2. Kliniken åtar sig att
- ta blodprov på patienter som har beställt NIPT hos Galenius och valt Kliniken,
- kontrollera patientens legitimation innan provet tas,
- kontrollera att patientens hälsodeklaration är ifylld innan provet tas,
- registrera varje provtagning i klinikportalen med rätt provkit-ID i samband med provtagningen,
- hantera, förvara och lämna ut provet och provkitet enligt Galenius anvisningar,
- bara använda provkit som Galenius har tilldelat Kliniken.

## 3. Galenius åtar sig att
- tillhandahålla provkit, anvisningar och tillgång till klinikportalen,
- hantera patientens beställning, hälsodeklaration, analys och provsvar,
- fakturera inte patienten för Klinikens provtagning, utan ersätta Kliniken enligt punkt 4.

## 4. Ersättning och fakturering
Galenius betalar Kliniken [belopp] kr exklusive moms för varje genomförd provtagning som registrerats i klinikportalen. En provtagning som ångrats i portalen ersätts inte.

Kliniken fakturerar Galenius en gång i månaden. Fakturaunderlaget hämtas från klinikportalen och visar antal genomförda provtagningar. Betalningsvillkor: [antal] dagar netto.

## 5. Uteblivna och avbokade besök
[Ange vad som gäller vid uteblivna eller sent avbokade besök, till exempel om någon avgift ska utgå.]

## 6. Personuppgifter
Kliniken kommer att behandla uppgifter om patienterna, såsom namn, personnummer eller fødselsnummer och uppgifter om graviditet och hälsa. Kliniken ska:
- bara behandla uppgifterna för att utföra provtagningen enligt det här avtalet,
- använda sin personliga inloggning till klinikportalen och aldrig dela den med någon annan,
- inte kopiera eller spara patientuppgifter utanför klinikportalen,
- omedelbart underrätta Galenius om en misstänkt säkerhetsincident eller om uppgifter kommit på avvägar.

[Parternas roller enligt dataskyddsförordningen (personuppgiftsansvarig eller personuppgiftsbiträde) och vid behov ett separat personuppgiftsbiträdesavtal ska bekräftas innan avtalet skickas.]

## 7. Sekretess
Parterna ska inte lämna ut information om patienter, priser eller andra förhållanden som de får del av genom avtalet till någon utomstående. Sekretessen gäller även efter att avtalet har upphört.

## 8. Ansvar
Parterna ansvarar för skada som de orsakar genom oaktsamhet i arbetet enligt avtalet. Ingen part ansvarar för indirekta skador, och ingen part är ansvarig för förseningar som beror på omständigheter utanför dess kontroll, till exempel strömavbrott, krig eller myndighetsbeslut.

## 9. Avtalstid och uppsägning
Avtalet gäller från den dag det har signerats av båda parter och tills vidare. Vardera parten kan säga upp avtalet med [antal] månaders skriftlig uppsägningstid. Vid uppsägning ska Kliniken lämna tillbaka oanvända provkit till Galenius.

## 10. Ändringar
Ändringar och tillägg till avtalet ska göras skriftligt och godkännas av båda parter.

## 11. Tillämplig lag och tvist
Svensk lag gäller för avtalet. Tvister ska avgöras av svensk allmän domstol med [tingsrätt] som första instans.

## 12. Signering
Avtalet signeras elektroniskt. Galenius signerar när avtalet skickas från Nipt Onlines personalportal. Kliniken signerar genom {{signerare}} i klinikportalen med en SMS-kod. Båda parter får en signerad kopia på mejl.
TXT;
}

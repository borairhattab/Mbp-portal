<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   HÄNDELSELOGG FÖR AVTAL (se clinic-agreements.php)

   Varje sak som händer med ett avtal skrivs som en rad i mbp_clinic_agreement_events: skickat, SMS/mejl skickat (eller misslyckat),
   påminnelse, länk öppnad, avtalstexten visad, läst till slutet, utskrift, SMS-kod begärd, fel kod, signerat, kopia mejlad, återkallat,
   personal som tittat. Varje rad har vem (klinikanvändare, personal eller systemet), när, IP och webbläsare.

   * Inget raderas och inget skrivs över (bara INSERT). Loggen sparas för evigt, som övriga loggar.
   * Raderna är sammanlänkade med en kedja av SHA-256 (varje rad innehåller föregående rads hash), så att en ändrad, borttagen eller
     insmugglad rad syns när kedjan kontrolleras (mbp_agr_events_verify).
   * Samma händelser speglas i klinikens revisionslogg (mbp_clinic_audit) som AGREEMENT_<HÄNDELSE>.
   * Händelser som webbläsaren rapporterar (länk öppnad, visad, läst till slutet, utskrift) är markerade source=browser:
     de visar vad kliniken fick se, inte något servern kan bevisa på egen hand. Allt annat är source=server.
   ============================================================= */

/** Händelser som klinikens webbläsare får rapportera (allt annat skriver servern själv). */
const MBP_AGR_BROWSER_EVENTS = [ 'link_opened', 'viewed', 'read_to_end', 'printed' ];

function mbp_agr_events_table(): string {
    global $wpdb;
    return $wpdb->prefix . 'mbp_clinic_agreement_events';
}

function mbp_agr_events_schema( string $charset ): string {
    $t = mbp_agr_events_table();
    return "CREATE TABLE {$t} (
        id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        agreement_id BIGINT UNSIGNED NOT NULL,
        clinic_id    BIGINT UNSIGNED NOT NULL,
        event        VARCHAR(32) NOT NULL,
        actor_type   VARCHAR(8) NOT NULL DEFAULT 'system',
        actor_id     BIGINT UNSIGNED NOT NULL DEFAULT 0,
        actor_name   VARCHAR(200) NOT NULL DEFAULT '',
        source       VARCHAR(8) NOT NULL DEFAULT 'server',
        ip           VARCHAR(64) NOT NULL DEFAULT '',
        ua           VARCHAR(255) NOT NULL DEFAULT '',
        detail       VARCHAR(255) NOT NULL DEFAULT '',
        created_at   DATETIME NOT NULL,
        prev_hash    CHAR(64) NOT NULL DEFAULT '',
        chain_hash   CHAR(64) NOT NULL DEFAULT '',
        PRIMARY KEY  (id),
        KEY agreement_id (agreement_id),
        KEY event (event)
    ) {$charset};";
}

/** Kedjans hash för en rad: föregående hash + alla fält som ska gå att lita på. */
function mbp_agr_event_hash( string $prev, array $r ): string {
    $parts = [ $prev, (int) $r['agreement_id'], (int) $r['clinic_id'], (string) $r['event'], (string) $r['actor_type'], (int) $r['actor_id'],
               (string) $r['actor_name'], (string) $r['source'], (string) $r['ip'], (string) $r['ua'], (string) $r['detail'], (string) $r['created_at'] ];
    return hash( 'sha256', implode( "\x1f", $parts ) );
}

/** Vem som gjorde det, ur en klinikanvändare (klinikportalen), en personalanvändare eller ingen (systemet). */
function mbp_agr_actor( ?array $clinic_user, ?array $operator ): array {
    if ( $clinic_user && ! empty( $clinic_user['staff_id'] ) ) {
        return [ 'staff', (int) $clinic_user['staff_id'], (string) ( $clinic_user['username'] ?? 'personal' ) ];
    }
    if ( $clinic_user ) {
        $name = trim( (string) ( $clinic_user['name'] ?? '' ) );
        $un   = (string) ( $clinic_user['username'] ?? '' );
        return [ 'clinic', (int) ( $clinic_user['id'] ?? 0 ), $name !== '' ? $name . ( $un !== '' ? ' (' . $un . ')' : '' ) : $un ];
    }
    if ( $operator ) return [ 'staff', (int) ( $operator['id'] ?? 0 ), (string) ( $operator['name'] ?? '' ) ];
    return [ 'system', 0, '' ];
}

/**
 * Skriver en händelse i avtalets logg (och speglar den i klinikens revisionslogg). Returnerar false om raden inte kunde sparas,
 * men kastar aldrig: loggningen får inte stoppa det som användaren gör (signering, utskick).
 * $o: user (klinikanvändare), staff (personal), detail, source ('server' eller 'browser'), at (tidpunkt, bara för återskapade rader).
 */
function mbp_agr_log( array $agreement, string $event, array $o = [] ): bool {
    global $wpdb;
    [ $atype, $aid, $aname ] = mbp_agr_actor( $o['user'] ?? null, $o['staff'] ?? null );
    $row = [
        'agreement_id' => (int) $agreement['id'], 'clinic_id' => (int) $agreement['clinic_id'], 'event' => mb_substr( $event, 0, 32 ),
        'actor_type' => $atype, 'actor_id' => $aid, 'actor_name' => mb_substr( $aname, 0, 200 ),
        'source' => ( $o['source'] ?? 'server' ) === 'browser' ? 'browser' : ( ( $o['source'] ?? '' ) === 'backfill' ? 'backfill' : 'server' ),
        'ip'  => array_key_exists( 'ip', $o ) ? (string) $o['ip'] : ( function_exists( 'mbp_portal_get_client_ip' ) ? (string) mbp_portal_get_client_ip() : '' ),
        'ua'  => array_key_exists( 'ua', $o ) ? mb_substr( (string) $o['ua'], 0, 255 ) : ( function_exists( 'mbp_agr_user_agent' ) ? mbp_agr_user_agent() : '' ),
        'detail' => mb_substr( (string) ( $o['detail'] ?? '' ), 0, 255 ),
        'created_at' => (string) ( $o['at'] ?? current_time( 'mysql' ) ),
    ];
    $t = mbp_agr_events_table();
    // Ett lås så att två samtidiga händelser inte hämtar samma föregående hash (kedjan skulle då se bruten ut).
    $locked = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', 'mbp_agr_ev_' . (int) $agreement['id'] ) );
    try {
        $prev = (string) $wpdb->get_var( $wpdb->prepare( "SELECT chain_hash FROM {$t} WHERE agreement_id = %d ORDER BY id DESC LIMIT 1", (int) $agreement['id'] ) );
        $row['prev_hash']  = $prev;
        $row['chain_hash'] = mbp_agr_event_hash( $prev, $row );
        $ok = (bool) $wpdb->insert( $t, $row );
    } finally {
        if ( $locked ) $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', 'mbp_agr_ev_' . (int) $agreement['id'] ) );
    }
    if ( ! $ok ) error_log( 'mbp_agr_log: kunde inte spara händelsen ' . $event . ' för avtal ' . (int) $agreement['id'] );
    // Spegla i klinikens revisionslogg (inte återskapade rader: de kommer redan därifrån).
    if ( $ok && $row['source'] !== 'backfill' && function_exists( 'mbp_clinic_audit' ) ) {
        $user = $o['user'] ?? null;
        mbp_clinic_audit( $user, 'AGREEMENT_' . strtoupper( $event ), null, '#' . (int) $agreement['id'] . ( $row['detail'] !== '' ? ' ' . $row['detail'] : '' ),
            (int) $agreement['clinic_id'], $user ? '' : ( $atype === 'staff' ? 'staff:' . $aname : 'system' ) );
    }
    return $ok;
}

/** Kontrollerar kedjan för ett avtal. Returnerar [ok, första felande radens id eller null]. */
function mbp_agr_events_verify( array $rows ): array {
    $prev = '';
    foreach ( $rows as $r ) {
        if ( (string) $r['prev_hash'] !== $prev || ! hash_equals( mbp_agr_event_hash( $prev, $r ), (string) $r['chain_hash'] ) ) return [ false, (int) $r['id'] ];
        $prev = (string) $r['chain_hash'];
    }
    return [ true, null ];
}

function mbp_agr_events_for( int $agreement_id ): array {
    global $wpdb;
    $t = mbp_agr_events_table();
    return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE agreement_id = %d ORDER BY id ASC", $agreement_id ), ARRAY_A ) ?: [];
}

/** Rad till JSON för frontend (utan hashfälten, som bara används av kontrollen). */
function mbp_agr_event_format( array $r ): array {
    return [
        'id' => (int) $r['id'], 'event' => (string) $r['event'], 'actorType' => (string) $r['actor_type'], 'actorName' => (string) $r['actor_name'],
        'source' => (string) $r['source'], 'ip' => (string) $r['ip'], 'ua' => (string) $r['ua'], 'detail' => (string) $r['detail'], 'at' => (string) $r['created_at'],
    ];
}

/**
 * Sammanfattning per avtal ur dess händelser: har kliniken öppnat, läst till slutet, av vem och när.
 * Bara klinikanvändare räknas som "kliniken" (personal som tittar i klinikportalen eller i personalportalen räknas inte).
 */
function mbp_agr_summarize( array $rows, int $signer_user_id = 0 ): array {
    $s = [ 'notified' => false, 'linkOpenedAt' => null, 'firstViewedAt' => null, 'lastViewedAt' => null, 'viewCount' => 0, 'viewedBy' => [],
           'readToEndAt' => null, 'readToEndBy' => null, 'signerViewed' => false, 'lastEventAt' => null, 'eventCount' => count( $rows ) ];
    foreach ( $rows as $r ) {
        $e = (string) $r['event']; $at = (string) $r['created_at'];
        $s['lastEventAt'] = $at;
        $clinic = (string) $r['actor_type'] === 'clinic';
        if ( in_array( $e, [ 'sms_sent', 'mail_sent' ], true ) ) $s['notified'] = true;
        if ( ! $clinic ) continue;
        if ( $e === 'link_opened' && ! $s['linkOpenedAt'] ) $s['linkOpenedAt'] = $at;
        if ( $e === 'viewed' ) {
            $s['viewCount']++;
            if ( ! $s['firstViewedAt'] ) $s['firstViewedAt'] = $at;
            $s['lastViewedAt'] = $at;
            $n = (string) $r['actor_name'];
            if ( $n !== '' && ! in_array( $n, $s['viewedBy'], true ) ) $s['viewedBy'][] = $n;
            if ( $signer_user_id && (int) $r['actor_id'] === $signer_user_id ) $s['signerViewed'] = true;
        }
        if ( $e === 'read_to_end' && ! $s['readToEndAt'] ) { $s['readToEndAt'] = $at; $s['readToEndBy'] = (string) $r['actor_name']; }
    }
    return $s;
}

/** Sammanfattningar för många avtal på en gång (personalens lista): en fråga, grupperat i PHP. */
function mbp_agr_summaries( array $agreements ): array {
    global $wpdb;
    $ids = array_values( array_filter( array_map( fn( $a ) => (int) $a['id'], $agreements ) ) );
    if ( ! $ids ) return [];
    $t = mbp_agr_events_table();
    $rows = $wpdb->get_results( "SELECT id, agreement_id, event, actor_type, actor_id, actor_name, created_at FROM {$t} WHERE agreement_id IN (" . implode( ',', $ids ) . ') ORDER BY id ASC', ARRAY_A ) ?: [];
    $by = [];
    foreach ( $rows as $r ) $by[ (int) $r['agreement_id'] ][] = $r;
    $out = [];
    foreach ( $agreements as $a ) $out[ (int) $a['id'] ] = mbp_agr_summarize( $by[ (int) $a['id'] ] ?? [], (int) $a['signer_user_id'] );
    return $out;
}

/**
 * Loggen börjar med den här funktionen; avtal som skickades innan den fanns återskapas EN gång ur avtalsraden
 * (skickat, signerat, återkallat) och revisionsloggen (SMS-kod begärd, fel kod). Raderna är markerade source=backfill.
 */
function mbp_agr_backfill_events(): void {
    global $wpdb;
    if ( get_option( 'mbp_agr_events_bf' ) === '1' ) return;
    // Bara en process i taget återskapar (två sidladdningar samtidigt vid första starten skulle annars ge dubbla rader). Den som inte får låset
    // lämnar jobbet; flaggan sätts först när allt är klart, så ett avbrutet jobb tas om vid nästa sidladdning (avtal som redan har rader hoppas över).
    if ( ! (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', 'mbp_agr_backfill' ) ) ) return;
    $p = $wpdb->prefix;
    $agrs = $wpdb->get_results( "SELECT * FROM {$p}mbp_clinic_agreements ORDER BY id ASC", ARRAY_A ) ?: [];
    $note = 'Återskapad efter att loggen infördes';
    foreach ( $agrs as $a ) {
        if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . mbp_agr_events_table() . ' WHERE agreement_id = %d', (int) $a['id'] ) ) > 0 ) continue;
        $ev = [ [ (string) $a['sent_at'], 'sent', 'staff', (int) $a['sent_by_staff_id'], (string) $a['sent_by_name'], (string) $a['sent_ip'], (string) $a['sent_ua'] ] ];
        if ( ! empty( $a['signed_at'] ) ) $ev[] = [ (string) $a['signed_at'], 'signed', 'clinic', (int) $a['signer_user_id'], trim( (string) $a['signer_name'] . ' (' . (string) $a['signed_username'] . ')' ), (string) $a['signed_ip'], (string) $a['signed_ua'] ];
        if ( ! empty( $a['withdrawn_at'] ) ) $ev[] = [ (string) $a['withdrawn_at'], 'withdrawn', 'staff', 0, (string) $a['withdrawn_by'], '', '' ];
        $aud = $wpdb->get_results( $wpdb->prepare(
            "SELECT action, actor, ip, created_at FROM {$p}mbp_clinic_audit WHERE clinic_id = %d AND detail = %s AND action IN ('AGREEMENT_CODE_SENT','AGREEMENT_CODE_FAILED')",
            (int) $a['clinic_id'], '#' . (int) $a['id']
        ), ARRAY_A ) ?: [];
        foreach ( $aud as $r ) $ev[] = [ (string) $r['created_at'], $r['action'] === 'AGREEMENT_CODE_SENT' ? 'code_sent' : 'code_failed', 'clinic', (int) $a['signer_user_id'], (string) $r['actor'], (string) $r['ip'], '' ];
        usort( $ev, fn( $x, $y ) => strcmp( $x[0], $y[0] ) );
        foreach ( $ev as $e ) {
            mbp_agr_log( $a, $e[1], [ 'source' => 'backfill', 'at' => $e[0], 'detail' => $note, 'ip' => $e[5], 'ua' => $e[6],
                'user' => $e[2] === 'clinic' ? [ 'id' => $e[3], 'name' => '', 'username' => $e[4] ] : null,
                'staff' => $e[2] === 'staff' ? [ 'id' => $e[3], 'name' => $e[4] ] : null ] );
        }
    }
    update_option( 'mbp_agr_events_bf', '1', true );
    $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', 'mbp_agr_backfill' ) );
}

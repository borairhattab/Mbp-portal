<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function mbp_portal_create_tables() {
    global $wpdb;
    $charset = $wpdb->get_charset_collate();
    $table   = $wpdb->prefix . 'mbp_portal_users';

    $sql = "CREATE TABLE IF NOT EXISTS {$table} (
        id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        name          VARCHAR(255)    NOT NULL,
        email         VARCHAR(255)    NOT NULL,
        password_hash VARCHAR(255)    NOT NULL DEFAULT '',
        role          ENUM('agare','lakare') NOT NULL DEFAULT 'lakare',
        title         VARCHAR(100)    NOT NULL DEFAULT '',
        status        ENUM('active','invited','inactive') NOT NULL DEFAULT 'invited',
        totp_secret   VARCHAR(64)     NULL DEFAULT NULL,
        totp_enrolled_at DATETIME     NULL DEFAULT NULL,
        totp_pending  VARCHAR(64)     NULL DEFAULT NULL,
        last_active_at DATETIME       NULL DEFAULT NULL,
        invited_by    BIGINT UNSIGNED NULL DEFAULT NULL,
        invite_token  VARCHAR(64)     NULL DEFAULT NULL,
        created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY email (email)
    ) {$charset};";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql );
}

/* ---------- User helpers ---------- */

function mbp_portal_get_user_by_id( int $id ): ?array {
    global $wpdb;
    $row = $wpdb->get_row(
        $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mbp_portal_users WHERE id = %d", $id ),
        ARRAY_A
    );
    return $row ?: null;
}

function mbp_portal_get_user_by_email( string $email ): ?array {
    global $wpdb;
    $row = $wpdb->get_row(
        $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mbp_portal_users WHERE email = %s", $email ),
        ARRAY_A
    );
    return $row ?: null;
}

function mbp_portal_get_all_users(): array {
    global $wpdb;
    return $wpdb->get_results(
        "SELECT id, name, email, role, title, status, totp_enrolled_at, last_active_at, invited_by, created_at
         FROM {$wpdb->prefix}mbp_portal_users
         ORDER BY created_at ASC",
        ARRAY_A
    ) ?: [];
}

function mbp_portal_create_user( array $data ): int {
    global $wpdb;
    $wpdb->insert(
        $wpdb->prefix . 'mbp_portal_users',
        [
            'name'         => $data['name'],
            'email'        => $data['email'],
            'password_hash'=> isset( $data['password'] ) ? password_hash( $data['password'], PASSWORD_BCRYPT ) : '',
            'role'         => $data['role'] ?? 'lakare',
            'status'       => $data['status'] ?? 'invited',
            'invited_by'   => $data['invited_by'] ?? null,
            'invite_token' => $data['invite_token'] ?? null,
        ],
        [ '%s', '%s', '%s', '%s', '%s', '%d', '%s' ]
    );
    return (int) $wpdb->insert_id;
}

function mbp_portal_update_user( int $id, array $data ): bool {
    global $wpdb;
    $fields  = [];
    $formats = [];

    $allowed = [ 'name', 'email', 'role', 'title', 'status', 'totp_secret', 'totp_enrolled_at',
                 'totp_pending', 'last_active_at', 'invite_token' ];

    foreach ( $allowed as $key ) {
        if ( array_key_exists( $key, $data ) ) {
            $fields[ $key ] = $data[ $key ];
            $formats[]      = '%s';
        }
    }
    if ( isset( $data['password'] ) ) {
        $fields['password_hash'] = password_hash( $data['password'], PASSWORD_BCRYPT );
        $formats[]               = '%s';
    }

    if ( empty( $fields ) ) return false;

    return (bool) $wpdb->update(
        $wpdb->prefix . 'mbp_portal_users',
        $fields,
        [ 'id' => $id ],
        $formats,
        [ '%d' ]
    );
}

function mbp_portal_delete_user( int $id ): bool {
    global $wpdb;
    return (bool) $wpdb->delete(
        $wpdb->prefix . 'mbp_portal_users',
        [ 'id' => $id ],
        [ '%d' ]
    );
}

/* ---------- Access log ---------- */

function mbp_portal_log_access( int $user_id, string $action, string $order_number, string $ip ): void {
    global $wpdb;
    // Loggposten sparas i WC-loggarna via MBP Personnummer Rapporter-pluginen.
    // Den här tabellen är en spegling för portalens Åtkomstlogg-vy.
    $wpdb->insert(
        $wpdb->prefix . 'mbp_portal_access_log',
        [
            'user_id'      => $user_id,
            'action'       => $action,
            'order_number' => $order_number,
            'ip'           => $ip,
            'created_at'   => current_time( 'mysql' ),
        ],
        [ '%d', '%s', '%s', '%s', '%s' ]
    );
}

function mbp_portal_create_log_table(): void {
    global $wpdb;
    $charset = $wpdb->get_charset_collate();
    $sql     = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}mbp_portal_access_log (
        id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        user_id      BIGINT UNSIGNED NOT NULL,
        action       VARCHAR(32) NOT NULL,
        order_number VARCHAR(64) NOT NULL,
        ip           VARCHAR(64) NOT NULL DEFAULT '',
        created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY user_id (user_id),
        KEY created_at (created_at)
    ) {$charset};";
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql );
}

/* ---------- Orderhändelser (aktivitetsmärkning) ---------- */

function mbp_portal_create_order_events_table(): void {
    global $wpdb;
    $charset = $wpdb->get_charset_collate();
    $sql     = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}mbp_portal_order_events (
        id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        order_id   BIGINT UNSIGNED NOT NULL,
        type       VARCHAR(32) NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        seen_at    DATETIME NULL DEFAULT NULL,
        seen_by    BIGINT UNSIGNED NULL DEFAULT NULL,
        PRIMARY KEY (id),
        KEY order_id (order_id),
        KEY seen_at (seen_at)
    ) {$charset};";
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql );
}

function mbp_portal_insert_order_event( int $order_id, string $type ): void {
    global $wpdb;
    $wpdb->insert(
        $wpdb->prefix . 'mbp_portal_order_events',
        [
            'order_id'   => $order_id,
            'type'       => $type,
            'created_at' => current_time( 'mysql' ),
        ],
        [ '%d', '%s', '%s' ]
    );
}

function mbp_portal_get_unseen_event_count(): int {
    global $wpdb;
    return (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM {$wpdb->prefix}mbp_portal_order_events WHERE seen_at IS NULL"
    );
}

function mbp_portal_get_unseen_events( int $limit = 20 ): array {
    global $wpdb;
    return $wpdb->get_results(
        $wpdb->prepare(
            "SELECT id, order_id, type, created_at FROM {$wpdb->prefix}mbp_portal_order_events
             WHERE seen_at IS NULL ORDER BY created_at DESC LIMIT %d",
            $limit
        ),
        ARRAY_A
    ) ?: [];
}

/**
 * De senaste redan sedda ("avbockade") händelserna, nyast först. Klockan fyller på med dem så att den visar
 * minst de senaste aktiviteterna även när allt är avbockat.
 */
function mbp_portal_get_recent_seen_events( int $limit = 5 ): array {
    global $wpdb;
    return $wpdb->get_results(
        $wpdb->prepare(
            "SELECT id, order_id, type, created_at, seen_at FROM {$wpdb->prefix}mbp_portal_order_events
             WHERE seen_at IS NOT NULL ORDER BY created_at DESC, id DESC LIMIT %d",
            $limit
        ),
        ARRAY_A
    ) ?: [];
}

/**
 * Markerar EN händelse som sedd eller osedd (klockans knapp per rad). Returnerar false om händelsen inte finns.
 * Den här är per händelse. mbp_portal_mark_order_events_seen() nedan avbockar alla osedda på en order.
 */
function mbp_portal_set_event_seen( int $event_id, bool $seen, int $by ): bool {
    global $wpdb;
    $table = $wpdb->prefix . 'mbp_portal_order_events';
    if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE id = %d", $event_id ) ) ) return false;
    if ( $seen ) {
        $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET seen_at = %s, seen_by = %d WHERE id = %d AND seen_at IS NULL", current_time( 'mysql' ), $by, $event_id ) );
    } else {
        $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET seen_at = NULL, seen_by = NULL WHERE id = %d", $event_id ) );
    }
    return true;
}

/**
 * Osedda händelsetyper för en specifik order, t.ex. ['hd_submitted'] – används
 * av orderlistan för att visa en etikett utan ett extra anrop per order.
 */
function mbp_portal_get_unseen_event_types_for_order( int $order_id ): array {
    global $wpdb;
    $rows = $wpdb->get_col(
        $wpdb->prepare(
            "SELECT DISTINCT type FROM {$wpdb->prefix}mbp_portal_order_events
             WHERE order_id = %d AND seen_at IS NULL",
            $order_id
        )
    );
    return $rows ?: [];
}

function mbp_portal_mark_order_events_seen( int $order_id, int $seen_by ): void {
    global $wpdb;
    $wpdb->update(
        $wpdb->prefix . 'mbp_portal_order_events',
        [ 'seen_at' => current_time( 'mysql' ), 'seen_by' => $seen_by ],
        [ 'order_id' => $order_id, 'seen_at' => null ],
        [ '%s', '%d' ],
        [ '%d', '%s' ]
    );
}

/**
 * DATETIME-värden sparas med current_time('mysql') = WP-tid (Europe/Stockholm).
 * PHP:s standardzon i WordPress är UTC, så date('c', strtotime($x)) skulle
 * stämpla lokal tid som UTC och visa tiden 1–2 h fel i webbläsaren. Tolka
 * därför alltid värdet i WP:s tidszon.
 */
function mbp_portal_wp_datetime_to_iso( string $mysql_datetime ): string {
    return ( new DateTime( $mysql_datetime, wp_timezone() ) )->format( 'c' );
}

/**
 * WooCommerce-datum (WC_DateTime: skapad, betald, orderanteckningar) till ISO 8601 med riktig tidszon.
 * WC_DateTime::date('c') ger LOKAL tid märkt +00:00, så webbläsaren visade tiden 1–2 h fel.
 * Utgå i stället från den exakta tidpunkten och skriv ut den i WP:s tidszon (t.ex. +01:00).
 */
function mbp_portal_wc_datetime_to_iso( $dt ): ?string {
    if ( ! $dt instanceof DateTimeInterface ) return null;
    return ( new DateTimeImmutable( '@' . $dt->getTimestamp() ) )->setTimezone( wp_timezone() )->format( 'c' );
}

/* ---------- Meddelanden (patient ↔ läkare) ---------- */

function mbp_portal_create_messages_table(): void {
    global $wpdb;
    $charset = $wpdb->get_charset_collate();
    $sql     = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}mbp_portal_messages (
        id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        order_id           BIGINT UNSIGNED NOT NULL,
        sender             ENUM('patient','staff') NOT NULL,
        sender_user_id     BIGINT UNSIGNED NULL DEFAULT NULL,
        body_enc           TEXT NOT NULL,
        created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        read_by_patient_at DATETIME NULL DEFAULT NULL,
        PRIMARY KEY (id),
        KEY order_id (order_id)
    ) {$charset};";
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql );
}

function mbp_portal_insert_message( int $order_id, string $sender, ?int $sender_user_id, string $body_enc ): int {
    global $wpdb;
    $wpdb->insert(
        $wpdb->prefix . 'mbp_portal_messages',
        [
            'order_id'       => $order_id,
            'sender'         => $sender,
            'sender_user_id' => $sender_user_id,
            'body_enc'       => $body_enc,
            'created_at'     => current_time( 'mysql' ),
        ],
        [ '%d', '%s', '%d', '%s', '%s' ]
    );
    return (int) $wpdb->insert_id;
}

function mbp_portal_get_messages( int $order_id ): array {
    global $wpdb;
    return $wpdb->get_results(
        $wpdb->prepare(
            "SELECT id, sender, sender_user_id, body_enc, created_at, read_by_patient_at
             FROM {$wpdb->prefix}mbp_portal_messages
             WHERE order_id = %d ORDER BY created_at ASC",
            $order_id
        ),
        ARRAY_A
    ) ?: [];
}

/**
 * Antal personal-meddelanden patienten inte öppnat "Meddelanden"-fliken och
 * sett än – driver den röda siffran på fliken på patientsidan.
 */
function mbp_portal_get_unread_staff_message_count( int $order_id ): int {
    global $wpdb;
    return (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}mbp_portal_messages
         WHERE order_id = %d AND sender = 'staff' AND read_by_patient_at IS NULL",
        $order_id
    ) );
}

function mbp_portal_mark_staff_messages_read( int $order_id ): void {
    global $wpdb;
    $wpdb->query( $wpdb->prepare(
        "UPDATE {$wpdb->prefix}mbp_portal_messages
         SET read_by_patient_at = %s
         WHERE order_id = %d AND sender = 'staff' AND read_by_patient_at IS NULL",
        current_time( 'mysql' ), $order_id
    ) );
}

/* ---------- Avvikelserapporter ---------- */

function mbp_portal_create_deviations_table(): void {
    global $wpdb;
    $charset = $wpdb->get_charset_collate();
    $sql     = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}mbp_deviation_reports (
        id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        reporter_user_id  BIGINT UNSIGNED NOT NULL,
        reporter_type     VARCHAR(8) NOT NULL DEFAULT 'staff',
        clinic_id         BIGINT UNSIGNED NULL DEFAULT NULL,
        business          VARCHAR(20) NOT NULL DEFAULT '',
        order_id          BIGINT UNSIGNED NULL DEFAULT NULL,
        event_date        DATE NULL DEFAULT NULL,
        report_enc        TEXT NOT NULL,
        severity          ENUM('none','lindrig','mattlig','allvarlig') NOT NULL DEFAULT 'none',
        lex_maria         ENUM('none','ja','nej') NOT NULL DEFAULT 'none',
        assessment_enc    TEXT NULL DEFAULT NULL,
        status            ENUM('open','handled') NOT NULL DEFAULT 'open',
        assessed_by       BIGINT UNSIGNED NULL DEFAULT NULL,
        assessed_at       DATETIME NULL DEFAULT NULL,
        created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY status (status),
        KEY created_at (created_at),
        KEY order_id (order_id),
        KEY business (business),
        KEY clinic_id (clinic_id)
    ) {$charset};";
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql );
}

/**
 * Lägger till verksamhet, rapportörtyp och klinik på en redan skapad avvikelsetabell (version 2). Körs en gång vid första
 * sidladdningen efter uppdateringen. Bara ALTER TABLE ADD COLUMN: inga rader ändras. Äldre rapporter får business = ''
 * (visas som "Ej angiven", eller härleds från ordern om den finns) och reporter_type = 'staff'.
 * Skapar också hela tabellen om den saknas, så ordningen mot aktiveringen spelar ingen roll.
 */
define( 'MBP_DEVIATION_DB_VERSION', '2' );
function mbp_portal_deviation_maybe_migrate(): void {
    if ( get_option( 'mbp_deviation_db_v' ) === MBP_DEVIATION_DB_VERSION ) return;
    global $wpdb;
    $t = $wpdb->prefix . 'mbp_deviation_reports';
    if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) ) {
        mbp_portal_create_deviations_table();
    } else {
        $have = $wpdb->get_col( "SHOW COLUMNS FROM `{$t}`", 0 ) ?: [];
        if ( ! in_array( 'reporter_type', $have, true ) ) $wpdb->query( "ALTER TABLE `{$t}` ADD COLUMN reporter_type VARCHAR(8) NOT NULL DEFAULT 'staff' AFTER reporter_user_id" );
        if ( ! in_array( 'clinic_id', $have, true ) )     $wpdb->query( "ALTER TABLE `{$t}` ADD COLUMN clinic_id BIGINT UNSIGNED NULL DEFAULT NULL AFTER reporter_type" );
        if ( ! in_array( 'business', $have, true ) )      $wpdb->query( "ALTER TABLE `{$t}` ADD COLUMN business VARCHAR(20) NOT NULL DEFAULT '' AFTER clinic_id" );
        $have = $wpdb->get_col( "SHOW COLUMNS FROM `{$t}`", 0 ) ?: [];
        if ( ! in_array( 'business', $have, true ) || ! in_array( 'clinic_id', $have, true ) || ! in_array( 'reporter_type', $have, true ) ) return; // försök igen nästa gång
        $idx = $wpdb->get_col( "SHOW INDEX FROM `{$t}`", 2 ) ?: [];
        if ( ! in_array( 'business', $idx, true ) )  $wpdb->query( "ALTER TABLE `{$t}` ADD KEY business (business)" );
        if ( ! in_array( 'clinic_id', $idx, true ) ) $wpdb->query( "ALTER TABLE `{$t}` ADD KEY clinic_id (clinic_id)" );
    }
    update_option( 'mbp_deviation_db_v', MBP_DEVIATION_DB_VERSION, false );
}

function mbp_portal_insert_deviation( int $reporter_user_id, ?int $order_id, ?string $event_date, string $report_enc, string $business = '', string $reporter_type = 'staff', ?int $clinic_id = null ): int {
    global $wpdb;
    $wpdb->insert(
        $wpdb->prefix . 'mbp_deviation_reports',
        [
            'reporter_user_id' => $reporter_user_id,
            'reporter_type'    => $reporter_type === 'clinic' ? 'clinic' : 'staff',
            'clinic_id'        => $clinic_id,
            'business'         => $business,
            'order_id'         => $order_id,
            'event_date'       => $event_date,
            'report_enc'       => $report_enc,
            'created_at'       => current_time( 'mysql' ),
        ],
        [ '%d', '%s', '%d', '%s', '%d', '%s', '%s', '%s' ]
    );
    return (int) $wpdb->insert_id;
}

function mbp_portal_get_deviations( string $status ): array {
    global $wpdb;
    return $wpdb->get_results(
        $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}mbp_deviation_reports
             WHERE status = %s ORDER BY created_at DESC",
            $status
        ),
        ARRAY_A
    ) ?: [];
}

function mbp_portal_get_deviation( int $id ): ?array {
    global $wpdb;
    $row = $wpdb->get_row(
        $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mbp_deviation_reports WHERE id = %d", $id ),
        ARRAY_A
    );
    return $row ?: null;
}

function mbp_portal_save_deviation_assessment( int $id, array $data ): bool {
    global $wpdb;
    return (bool) $wpdb->update(
        $wpdb->prefix . 'mbp_deviation_reports',
        [
            'severity'       => $data['severity'],
            'lex_maria'      => $data['lex_maria'],
            'assessment_enc' => $data['assessment_enc'],
            'status'         => 'handled',
            'assessed_by'    => $data['assessed_by'],
            'assessed_at'    => current_time( 'mysql' ),
        ],
        [ 'id' => $id ],
        [ '%s', '%s', '%s', '%s', '%d', '%s' ],
        [ '%d' ]
    );
}

function mbp_portal_get_unhandled_deviation_count(): int {
    global $wpdb;
    return (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM {$wpdb->prefix}mbp_deviation_reports WHERE status = 'open'"
    );
}

/* ---------- Catalog seed ---------- */

function mbp_portal_maybe_seed_catalog(): void {
    mbp_portal_create_log_table();
    mbp_portal_create_order_events_table();
    mbp_portal_create_messages_table();
    mbp_portal_create_deviations_table();
    // Seeding av provkatalog sker via REST-endpoint POST /catalog/seed
    // som anropas manuellt av ägaren efter aktivering.
}

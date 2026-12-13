<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   TELEFONKÖ (46elks)
   Läge "Direkt" = som förut (numret vidarekopplas). Läge "Kö" = numrets voice_start pekar hit.
   Beslut och bakgrund: docs/telefonko-plan.md.

   Flödet för den som ringer:
     1. Kunden hamnar i kön (aldrig direkt till ägarens mobil). Ägaren får ett SMS med länk.
     2. Kunden hör ett inspelat meddelande med "plats"-nummer + väntemusik. Numret som sägs är INTE den
        verkliga platsen utan ett argument för uppringning (mbp_pq_bucket): första kunden hör "7".
     3. Valfri knapp under klippet (play + skippable) = "ring upp mig": kunden behåller sin plats, lägger på,
        ägaren får SMS med numret och en länk med knappen "Ring upp".
     4. På länken kan ägaren välja "Koppla till mig": nästa gång klippet tar slut kopplas kunden till
        ägarens mobil (timeout 20 s, avvisat/ej svar = tillbaka till samma plats i kön).

   Säkerhet: inga medicinska uppgifter, ingen inspelning, inget namn/ordersamband. Numret sparas krypterat
   och raden raderas när ärendet är klart. Webhooks skyddas av samma hemliga token som övrig telefoni; svar
   är alltid 200 med giltig JSON (46elks försöker annars igen i timmar). Går något fel vidarekopplas
   samtalet som i läge Direkt. Länken kräver en lång slumpad token, och knapparna är POST
   (en förhandsvisning av länken kan aldrig utlösa något).
   ============================================================= */

define( 'MBP_PQ_DB_VERSION', '3' );
/** Högsta verkliga plats => nummer som sägs (resten: "flera"). Klippen heter forsta-<n>/igen-<n>. */
const MBP_PQ_BUCKETS      = [ 1 => '7', 3 => '9' ];
const MBP_PQ_CLIPS        = [ 'forsta-7', 'forsta-9', 'forsta-flera', 'igen-7', 'igen-9', 'igen-flera', 'bekraftelse', 'maxtid', 'ej-uppringning' ];
const MBP_PQ_LIVE_SECONDS = 120;           // ingen webhook på så här länge = kunden har lagt på
const MBP_PQ_ELKS_IPS     = [ '176.10.154.199', '85.24.146.132', '185.39.146.243', '2001:9b0:2:902::199' ];

/* ---------- Tabell ---------- */

add_action( 'init', 'mbp_pq_maybe_create_table' );
function mbp_pq_maybe_create_table(): void {
    if ( get_option( 'mbp_pq_db_v' ) === MBP_PQ_DB_VERSION ) return;
    global $wpdb;
    $charset = $wpdb->get_charset_collate();
    $sql     = "CREATE TABLE {$wpdb->prefix}mbp_portal_phone_queue (
        id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        callid      VARCHAR(64) NOT NULL,
        token_hash  CHAR(64) NOT NULL,
        token_enc   TEXT NULL,
        from_hash   CHAR(64) NULL DEFAULT NULL,
        number_enc  TEXT NULL,
        status      VARCHAR(12) NOT NULL DEFAULT 'waiting',
        created_at  DATETIME NOT NULL,
        last_step   DATETIME NOT NULL,
        callback_at DATETIME NULL DEFAULT NULL,
        rung_at     DATETIME NULL DEFAULT NULL,
        order_enc   TEXT NULL,
        recalled_at DATETIME NULL DEFAULT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY callid (callid),
        KEY token_hash (token_hash),
        KEY from_hash (from_hash)
    ) {$charset};";
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql );
    update_option( 'mbp_pq_db_v', MBP_PQ_DB_VERSION, false );
}

/** Städar: hängande väntande, gamla kopplingar och gamla återuppringningar. Högst var tionde minut. */
add_action( 'init', 'mbp_pq_cleanup', 20 );
function mbp_pq_cleanup(): void {
    if ( get_transient( 'mbp_pq_clean' ) ) return;
    set_transient( 'mbp_pq_clean', 1, 10 * MINUTE_IN_SECONDS );
    if ( get_option( 'mbp_pq_db_v' ) !== MBP_PQ_DB_VERSION ) return;
    global $wpdb;
    $t = mbp_pq_table();
    $wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE status IN ('waiting','connect_req') AND last_step < %s", mbp_pq_ago( 600 ) ) );
    $wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE status IN ('connecting','connected') AND last_step < %s", mbp_pq_ago( 3 * 3600 ) ) );
    $wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE status IN ('callback','calling') AND created_at < %s", mbp_pq_ago( 48 * 3600 ) ) );
}

/* ---------- Inställningar och hjälpare ---------- */

function mbp_pq_table(): string { global $wpdb; return $wpdb->prefix . 'mbp_portal_phone_queue'; }
function mbp_pq_now(): string { return gmdate( 'Y-m-d H:i:s' ); }
function mbp_pq_ago( int $seconds ): string { return gmdate( 'Y-m-d H:i:s', time() - $seconds ); }
function mbp_pq_age( ?string $dt ): int { return $dt ? max( 0, time() - (int) strtotime( $dt . ' UTC' ) ) : 0; }

function mbp_pq_settings(): array {
    $s = get_option( 'mbp_pq_settings', [] );
    $s = is_array( $s ) ? $s : [];
    return [
        'maxWaitMinutes'  => max( 1, min( 120, (int) ( $s['maxWaitMinutes'] ?? 30 ) ) ),
        'connectTimeout'  => max( 8, min( 30, (int) ( $s['connectTimeout'] ?? 20 ) ) ),
        'smsPerHour'      => max( 1, min( 60, (int) ( $s['smsPerHour'] ?? 8 ) ) ),
        'mobile'          => (string) ( $s['mobile'] ?? '' ),
    ];
}

function mbp_pq_mode(): string { return get_option( 'mbp_pq_mode', 'direct' ) === 'queue' ? 'queue' : 'direct'; }

/** Ägarens mobil: eget nummer i kö-inställningarna, annars vidarekopplingsnumret. */
function mbp_pq_owner_mobile(): ?string {
    $s = mbp_pq_settings();
    if ( $s['mobile'] !== '' ) { $n = mbp_tel_normalize( $s['mobile'] ); if ( $n ) return $n; }
    $f = mbp_tel_forwarding_state();
    return $f['number'] !== '' ? $f['number'] : null;
}

/** Vilket klippnummer som sägs för en verklig plats. Första kunden ska aldrig höra "1". */
function mbp_pq_bucket( int $pos ): string {
    foreach ( MBP_PQ_BUCKETS as $max => $label ) if ( $pos <= $max ) return $label;
    return 'flera';
}

function mbp_pq_hook_url( string $route, array $q = [] ): string {
    return add_query_arg( array_merge( [ 'token' => mbp_tel_webhook_token() ], $q ), rest_url( 'mbp/v1/phone-queue/' . $route ) );
}

function mbp_pq_link( string $token ): string { return add_query_arg( 'mbpq', $token, home_url( '/' ) ); }

function mbp_pq_json( array $action ) { return rest_ensure_response( $action ); }

/** Då något är fel eller kön är av: samma sak som läge Direkt (kunden tappas aldrig). */
function mbp_pq_fallback_action(): array {
    $a = json_decode( mbp_tel_direct_voice_json(), true );
    return is_array( $a ) ? $a : [ 'hangup' => 'reject' ];
}

/** Ljudklipp: egen fil i pluginets assets/phone-queue/<namn>.mp3|wav|ogg, annars ett tillfälligt pip. */
function mbp_pq_clip_file( string $name ): ?string {
    if ( ! in_array( $name, MBP_PQ_CLIPS, true ) ) return null;
    foreach ( [ 'mp3', 'wav', 'ogg' ] as $ext ) {
        $f = MBP_PORTAL_DIR . 'assets/phone-queue/' . $name . '.' . $ext;
        if ( is_file( $f ) ) return $f;
    }
    return null;
}

function mbp_pq_clip_url( string $name ): string {
    $f = mbp_pq_clip_file( $name );
    if ( $f ) return plugins_url( 'assets/phone-queue/' . basename( $f ), MBP_PORTAL_DIR . 'mbp-portal-api.php' );
    return mbp_pq_hook_url( 'audio', [ 'name' => $name ] );
}

/* ---------- Rader ---------- */

function mbp_pq_row_by( string $col, string $val ): ?array {
    global $wpdb;
    $t = mbp_pq_table();
    $r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE {$col} = %s ORDER BY id DESC LIMIT 1", $val ), ARRAY_A );
    return is_array( $r ) ? $r : null;
}
function mbp_pq_row_by_id( int $id ): ?array {
    global $wpdb;
    $t = mbp_pq_table();
    $r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ), ARRAY_A );
    return is_array( $r ) ? $r : null;
}
function mbp_pq_delete( int $id ): void { global $wpdb; $wpdb->delete( mbp_pq_table(), [ 'id' => $id ] ); }

/** Atomisk statusändring: lyckas bara om raden fortfarande har någon av de gamla statusarna. */
function mbp_pq_transition( int $id, array $from, string $to, array $set = [] ): bool {
    global $wpdb;
    $t = mbp_pq_table();
    $sets = [ 'status = %s' ]; $args = [ $to ];
    foreach ( $set as $k => $v ) { $sets[] = "{$k} = %s"; $args[] = $v; }
    $args[] = $id;
    $in = implode( ',', array_fill( 0, count( $from ), '%s' ) );
    $args = array_merge( $args, $from );
    $n = $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET " . implode( ', ', $sets ) . " WHERE id = %d AND status IN ({$in})", $args ) );
    return (int) $n === 1;
}

function mbp_pq_touch( int $id ): void { global $wpdb; $wpdb->update( mbp_pq_table(), [ 'last_step' => mbp_pq_now() ], [ 'id' => $id ] ); }

function mbp_pq_row_live( array $row ): bool { return mbp_pq_age( $row['last_step'] ) <= MBP_PQ_LIVE_SECONDS; }

/** Verklig plats (1 = först). Räknar bara väntande som fortfarande är kvar i samtalet. */
function mbp_pq_position( array $row ): int {
    global $wpdb;
    $t = mbp_pq_table();
    $n = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM {$t} WHERE status IN ('waiting','connect_req') AND last_step >= %s AND id < %d",
        mbp_pq_ago( MBP_PQ_LIVE_SECONDS ), (int) $row['id']
    ) );
    return $n + 1;
}

function mbp_pq_waiting_count(): int {
    global $wpdb;
    $t = mbp_pq_table();
    return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE status IN ('waiting','connect_req') AND last_step >= %s", mbp_pq_ago( MBP_PQ_LIVE_SECONDS ) ) );
}

function mbp_pq_token_of( array $row ): ?string {
    $tok = ! empty( $row['token_enc'] ) ? mbp_portal_decrypt_message( $row['token_enc'] ) : null;
    return $tok ?: null;
}

function mbp_pq_number_of( array $row ): ?string {
    $n = ! empty( $row['number_enc'] ) ? mbp_portal_decrypt_message( $row['number_enc'] ) : null;
    return $n ?: null;
}

/* ---------- SMS till ägaren ---------- */

/**
 * Slår upp en niptonline-order på numret som ringer (faktura- eller leveransnummer, i valfritt skrivsätt).
 * Jämför de sista nio siffrorna i databasen (tål mellanslag, bindestreck, +46 och 0) och kontrollerar sedan exakt i PHP.
 * Returnerar [ id, number, name, more ] för den senaste ordern, eller null. Aldrig ett undantag: ett fel ger null,
 * så att samtalet alltid går vidare. Ingen medicinsk information hämtas.
 */
function mbp_pq_find_order( string $e164 ): ?array {
    try {
        global $wpdb;
        $digits = preg_replace( '/\D/', '', $e164 );
        if ( strlen( $digits ) < 9 ) return null;
        $tail = substr( $digits, -9 );
        $strip = static fn( string $col ) => "REPLACE(REPLACE(REPLACE(REPLACE({$col},' ',''),'-',''),'(',''),')','')";
        $hpos = class_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        if ( $hpos ) {
            $ids = $wpdb->get_col( $wpdb->prepare(
                "SELECT DISTINCT order_id FROM {$wpdb->prefix}wc_order_addresses WHERE phone <> '' AND RIGHT(" . $strip( 'phone' ) . ", 9) = %s LIMIT 30", $tail ) );
        } else {
            $ids = $wpdb->get_col( $wpdb->prepare(
                "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ('_billing_phone','_shipping_phone') AND RIGHT(" . $strip( 'meta_value' ) . ", 9) = %s LIMIT 30", $tail ) );
        }
        $hits = [];
        foreach ( (array) $ids as $id ) {
            $o = wc_get_order( (int) $id );
            if ( ! $o || is_a( $o, 'WC_Order_Refund' ) ) continue;
            if ( $o->get_meta( '_mbp_brand' ) !== 'niptonline' || $o->get_meta( '_mbp_pv_data_deleted_at' ) ) continue;
            $match = false;
            foreach ( [ (string) $o->get_billing_phone(), method_exists( $o, 'get_shipping_phone' ) ? (string) $o->get_shipping_phone() : '' ] as $ph ) {
                if ( $ph !== '' && mbp_tel_normalize( $ph, true ) === $e164 ) { $match = true; break; }
            }
            if ( ! $match ) continue;
            $hits[] = [ 'ts' => $o->get_date_created() ? $o->get_date_created()->getTimestamp() : 0, 'o' => $o ];
        }
        if ( ! $hits ) return null;
        usort( $hits, static fn( $a, $b ) => $b['ts'] <=> $a['ts'] );
        $o = $hits[0]['o'];
        return [
            'id' => (int) $o->get_id(), 'number' => (string) $o->get_order_number(),
            'name' => mbp_tel_sms_first_name( (string) $o->get_billing_first_name() ), 'more' => count( $hits ) - 1,
        ];
    } catch ( \Throwable $e ) {
        return null;
    }
}

/** Orden som hör till en köpost (lagrad krypterad vid första samtalet), eller null. */
function mbp_pq_order_of( array $row ): ?array {
    if ( empty( $row['order_enc'] ) ) return null;
    $j = mbp_portal_decrypt_message( $row['order_enc'] );
    $a = $j ? json_decode( $j, true ) : null;
    return is_array( $a ) && ! empty( $a['id'] ) ? $a : null;
}

/** Kort text om vem det gäller i SMS: "Anna, order 3922" (tomt om numret inte hör till någon order). */
function mbp_pq_who( array $row ): string {
    $o = mbp_pq_order_of( $row );
    if ( ! $o ) return '';
    return trim( ( $o['name'] !== '' ? $o['name'] . ', ' : '' ) . 'order ' . $o['number'] . ( ! empty( $o['more'] ) ? ' (+' . (int) $o['more'] . ' till)' : '' ) );
}

/** Skickar SMS till ägarens mobil (ingen loggning i telefoniloggen, som är kopplad till ordrar). */
function mbp_pq_sms_owner( string $text ): bool {
    $to = mbp_pq_owner_mobile();
    if ( ! $to ) return false;
    $res = mbp_tel_elks( 'POST', '/sms', [ 'from' => mbp_tel_sms_sender(), 'to' => $to, 'message' => $text ] );
    return ! is_wp_error( $res );
}

/** Spärr mot SMS-storm: högst så här många "någon väntar"-SMS per timme. */
function mbp_pq_signal_allowed(): bool {
    $n = (int) get_transient( 'mbp_pq_sms_hour' );
    if ( $n >= mbp_pq_settings()['smsPerHour'] ) return false;
    set_transient( 'mbp_pq_sms_hour', $n + 1, HOUR_IN_SECONDS );
    return true;
}

/* ---------- 46elks-webhooks ---------- */

/** Loggar bara om anropet kommer från 46elks kända adresser (inget spärras ännu). */
function mbp_pq_note_ip(): void {
    $ip = (string) ( $_SERVER['REMOTE_ADDR'] ?? '' );
    $s  = get_option( 'mbp_pq_ipstat', [] );
    $s  = is_array( $s ) ? $s : [];
    $s += [ 'ok' => 0, 'other' => 0, 'last' => [] ];
    if ( in_array( $ip, MBP_PQ_ELKS_IPS, true ) ) { $s['ok']++; }
    else { $s['other']++; $s['last'] = array_slice( array_merge( [ $ip ], array_diff( (array) $s['last'], [ $ip ] ) ), 0, 5 ); }
    update_option( 'mbp_pq_ipstat', $s, false );
}

/** Nästa ljudklipp i väntan. $n = 0 första gången (hälsning), därefter korta upprepningar. */
function mbp_pq_wait_action( array $row, int $n ): array {
    $label = mbp_pq_bucket( mbp_pq_position( $row ) );
    $clip  = ( $n === 0 ? 'forsta-' : 'igen-' ) . $label;
    return [ 'play' => mbp_pq_clip_url( $clip ), 'skippable' => true, 'next' => mbp_pq_hook_url( 'step', [ 'e' => 'w', 'n' => $n + 1 ] ) ];
}

function mbp_pq_play_then_hangup( string $clip ): array {
    return [ 'play' => mbp_pq_clip_url( $clip ), 'skippable' => false, 'next' => [ 'hangup' => 'reject' ] ];
}

function mbp_pq_voice( WP_REST_Request $req ) {
    try {
        if ( ! mbp_tel_check_token( $req ) ) return mbp_pq_json( [ 'hangup' => 'reject' ] );
        mbp_pq_note_ip();
        if ( mbp_pq_mode() !== 'queue' ) return mbp_pq_json( mbp_pq_fallback_action() );
        $callid = substr( (string) $req->get_param( 'callid' ), 0, 64 );
        if ( $callid === '' ) return mbp_pq_json( mbp_pq_fallback_action() );

        // 46elks upprepade samma anrop: svara som förra gången, skapa inget nytt.
        $row = mbp_pq_row_by( 'callid', $callid );
        if ( $row ) return mbp_pq_json( mbp_pq_wait_action( $row, 0 ) );

        $num  = mbp_tel_normalize( (string) $req->get_param( 'from' ) );   // null = dolt eller utländskt nummer
        $hash = $num ? hash( 'sha256', $num ) : null;

        $again = false;   // personen har en begäran om uppringning som ligger kvar och ringde nu in igen
        if ( $hash ) {
            global $wpdb;
            $t   = mbp_pq_table();
            $cur = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE from_hash = %s AND status IN ('waiting','connect_req') ORDER BY id DESC LIMIT 1", $hash ), ARRAY_A );
            if ( is_array( $cur ) ) {                                           // nytt samtal från samma nummer: behåll platsen
                $wpdb->update( $t, [ 'callid' => $callid, 'last_step' => mbp_pq_now() ], [ 'id' => (int) $cur['id'] ] );
                return mbp_pq_json( mbp_pq_wait_action( $cur, 0 ) );
            }
            // Begäran om uppringning ligger kvar i listan (den tas inte bort), men samtalet börjar om från början.
            $again = (int) $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET recalled_at = %s WHERE from_hash = %s AND status IN ('callback','calling')", mbp_pq_now(), $hash ) ) > 0;
        }

        $token = wp_generate_password( 32, false, false );
        global $wpdb;
        $now = mbp_pq_now();
        $ord = $num ? mbp_pq_find_order( $num ) : null;   // vilken order numret hör till (ingen träff eller fel = null)
        $ok  = $wpdb->insert( mbp_pq_table(), [
            'callid' => $callid, 'token_hash' => hash( 'sha256', $token ), 'token_enc' => mbp_portal_encrypt_message( $token ),
            'from_hash' => $hash, 'number_enc' => $num ? mbp_portal_encrypt_message( $num ) : null,
            'order_enc' => $ord ? mbp_portal_encrypt_message( wp_json_encode( $ord ) ) : null,
            'status' => 'waiting', 'created_at' => $now, 'last_step' => $now,
        ] );
        if ( ! $ok ) return mbp_pq_json( mbp_pq_fallback_action() );
        $row = mbp_pq_row_by_id( (int) $wpdb->insert_id );
        if ( ! $row ) return mbp_pq_json( mbp_pq_fallback_action() );

        if ( mbp_pq_signal_allowed() ) {
            $who = mbp_pq_who( $row );
            mbp_pq_sms_owner( 'Telefonkö: ' . ( $who !== '' ? $who . ' väntar' : 'någon väntar' ) . ( $again ? ' igen (uppringning ligger kvar i listan)' : '' ) . ' (' . mbp_pq_waiting_count() . ' i kön). Koppla eller låt vänta: ' . mbp_pq_link( $token ) );
        }
        return mbp_pq_json( mbp_pq_wait_action( $row, 0 ) );
    } catch ( \Throwable $e ) {
        return mbp_pq_json( mbp_pq_fallback_action() );
    }
}

/** Kunden tryckte en knapp: ring upp mig. */
function mbp_pq_request_callback( array $row ): array {
    if ( empty( $row['number_enc'] ) ) {
        // Dolt eller utländskt nummer: vi kan inte ringa upp. Säg det och gå tillbaka till kön.
        return [ 'play' => mbp_pq_clip_url( 'ej-uppringning' ), 'skippable' => false, 'next' => mbp_pq_hook_url( 'step', [ 'e' => 'w', 'n' => 1 ] ) ];
    }
    if ( ! empty( $row['from_hash'] ) ) {
        // Samma person har redan en begäran i listan: förnya den i stället för att skapa en dubblett.
        global $wpdb;
        $t   = mbp_pq_table();
        $old = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE from_hash = %s AND id <> %d AND status IN ('callback','calling') ORDER BY id DESC LIMIT 1", $row['from_hash'], (int) $row['id'] ), ARRAY_A );
        if ( is_array( $old ) ) {
            $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET callback_at = %s, recalled_at = NULL WHERE id = %d", mbp_pq_now(), (int) $old['id'] ) );
            mbp_pq_delete( (int) $row['id'] );
            return mbp_pq_play_then_hangup( 'bekraftelse' );
        }
    }
    if ( mbp_pq_transition( (int) $row['id'], [ 'waiting', 'connect_req' ], 'callback', [ 'callback_at' => mbp_pq_now() ] ) ) {
        $tok = mbp_pq_token_of( $row );
        $who = mbp_pq_who( $row );
        mbp_pq_sms_owner( 'Telefonkö: ring upp ' . ( $who !== '' ? $who . ', ' : '' ) . mbp_pq_number_of( $row ) . ( $tok ? '. Knapp: ' . mbp_pq_link( $tok ) : '' ) );
    }
    return mbp_pq_play_then_hangup( 'bekraftelse' );
}

function mbp_pq_step( WP_REST_Request $req ) {
    try {
        if ( ! mbp_tel_check_token( $req ) ) return mbp_pq_json( [ 'hangup' => 'reject' ] );
        mbp_pq_note_ip();
        $row = mbp_pq_row_by( 'callid', substr( (string) $req->get_param( 'callid' ), 0, 64 ) );
        if ( ! $row ) return mbp_pq_json( [ 'hangup' => 'reject' ] );

        $e       = (string) $req->get_param( 'e' );
        $n       = max( 0, (int) $req->get_param( 'n' ) );
        $result  = (string) $req->get_param( 'result' );
        $skipped = (string) $req->get_param( 'why' ) === 'skipped';   // verifierat i fas 0: ett tryck under klippet
        $prev    = mbp_pq_age( $row['last_step'] );
        mbp_pq_touch( (int) $row['id'] );

        if ( $e === 'c' ) {                                           // efter "koppla till mig"
            if ( $result === 'success' ) { mbp_pq_delete( (int) $row['id'] ); return mbp_pq_json( [ 'hangup' => 'reject' ] ); }
            mbp_pq_transition( (int) $row['id'], [ 'connecting' ], 'waiting' );   // avvisat/ingen svar: tillbaka på samma plats
            $row['status'] = 'waiting';
            return mbp_pq_json( mbp_pq_wait_action( $row, max( 1, $n ) ) );
        }
        if ( $e === 'm' ) {                                           // efter maxtid-meddelandet
            if ( $skipped ) return mbp_pq_json( mbp_pq_request_callback( $row ) );
            mbp_pq_delete( (int) $row['id'] );
            return mbp_pq_json( [ 'hangup' => 'reject' ] );
        }

        // Väntecykel. Ägarens begäran om koppling går före ett knapptryck.
        $mobile = mbp_pq_owner_mobile();
        if ( $row['status'] === 'connect_req' && $mobile && mbp_pq_transition( (int) $row['id'], [ 'connect_req' ], 'connecting' ) ) {
            return mbp_pq_json( [ 'connect' => $mobile, 'timeout' => mbp_pq_settings()['connectTimeout'], 'next' => mbp_pq_hook_url( 'step', [ 'e' => 'c', 'n' => $n ] ) ] );
        }
        if ( $skipped ) return mbp_pq_json( mbp_pq_request_callback( $row ) );

        // Skydd mot snabb slinga (t.ex. om ett klipp inte går att hämta): fem steg i sekunden-takt avslutar samtalet.
        $key = 'mbp_pq_fast_' . md5( $row['callid'] );
        if ( $prev < 2 ) { $f = (int) get_transient( $key ) + 1; set_transient( $key, $f, 300 ); if ( $f >= 6 ) return mbp_pq_json( [ 'hangup' => 'reject' ] ); }
        else delete_transient( $key );

        if ( mbp_pq_age( $row['created_at'] ) > mbp_pq_settings()['maxWaitMinutes'] * 60 ) {
            return mbp_pq_json( [ 'play' => mbp_pq_clip_url( 'maxtid' ), 'skippable' => true, 'next' => mbp_pq_hook_url( 'step', [ 'e' => 'm', 'n' => $n ] ) ] );
        }
        return mbp_pq_json( mbp_pq_wait_action( $row, $n ) );
    } catch ( \Throwable $e ) {
        return mbp_pq_json( mbp_pq_fallback_action() );
    }
}

/* ---------- Ljud (tillfälliga pip tills riktiga filer lagts i assets/phone-queue/) ---------- */

/** Mono 8 kHz, 16 bitar. Antal pip visar vilket klipp det är (7 -> 3 pip, 9 -> 4, flera -> 5; övriga ett eller två). */
function mbp_pq_placeholder_wav( string $name ): string {
    $beeps = str_ends_with( $name, '-7' ) ? 3 : ( str_ends_with( $name, '-9' ) ? 4 : ( str_ends_with( $name, '-flera' ) ? 5 : ( $name === 'maxtid' ? 3 : ( $name === 'bekraftelse' ? 2 : 1 ) ) ) );
    $secs  = in_array( $name, [ 'bekraftelse', 'maxtid', 'ej-uppringning' ], true ) ? 3 : 8;
    $rate  = 8000; $len = $secs * $rate; $pcm = '';
    for ( $i = 0; $i < $len; $i++ ) {
        $t = $i / $rate; $v = 0.0;
        if ( $t < $beeps * 0.4 && fmod( $t, 0.4 ) < 0.15 ) $v = 0.4 * sin( 2 * M_PI * 880 * $t );
        $pcm .= pack( 'v', (int) round( $v * 32767 ) & 0xFFFF );
    }
    return 'RIFF' . pack( 'V', 36 + strlen( $pcm ) ) . 'WAVEfmt ' . pack( 'VvvVVvv', 16, 1, 1, $rate, $rate * 2, 2, 16 ) . 'data' . pack( 'V', strlen( $pcm ) ) . $pcm;
}

function mbp_pq_audio( WP_REST_Request $req ) {
    $name = (string) $req->get_param( 'name' );
    if ( ! mbp_tel_check_token( $req ) || ! in_array( $name, MBP_PQ_CLIPS, true ) ) return new WP_Error( 'mbp_not_found', 'Inte hittad.', [ 'status' => 404 ] );
    nocache_headers();
    $f = mbp_pq_clip_file( $name );
    if ( $f ) {
        $mime = [ 'mp3' => 'audio/mpeg', 'wav' => 'audio/wav', 'ogg' => 'audio/ogg' ][ pathinfo( $f, PATHINFO_EXTENSION ) ] ?? 'application/octet-stream';
        header( 'Content-Type: ' . $mime ); header( 'Content-Length: ' . filesize( $f ) ); readfile( $f ); exit;
    }
    $wav = mbp_pq_placeholder_wav( $name );
    header( 'Content-Type: audio/wav' ); header( 'Content-Length: ' . strlen( $wav ) ); echo $wav; exit;
}

/* ---------- Åtgärder (länksidan och portalen delar dem) ---------- */

/** @return array [lyckades, meddelande] */
function mbp_pq_do_action( array $row, string $action ): array {
    $id = (int) $row['id'];
    if ( $action === 'connect' ) {
        if ( ! mbp_pq_owner_mobile() ) return [ false, 'Ägarens mobilnummer saknas.' ];
        if ( ! mbp_pq_row_live( $row ) ) return [ false, 'Personen har lagt på.' ];
        if ( mbp_pq_transition( $id, [ 'waiting' ], 'connect_req' ) ) return [ true, 'Kopplar så fort pågående ljudklipp är slut (högst en halv minut). Svara på mobilen.' ];
        return [ false, 'Går inte att koppla nu (redan hanterad eller avslutad).' ];
    }
    if ( $action === 'ring' ) {
        $num = mbp_pq_number_of( $row ); $mobile = mbp_pq_owner_mobile();
        if ( ! $num || ! $mobile ) return [ false, 'Numret eller ägarens mobil saknas.' ];
        if ( ! in_array( $row['status'], [ 'callback', 'calling' ], true ) ) return [ false, 'Ingen uppringning är begärd.' ];
        if ( $row['status'] === 'calling' && mbp_pq_age( $row['rung_at'] ) < 30 ) return [ false, 'Uppringningen är precis startad. Vänta en stund.' ];
        $n = (int) get_transient( 'mbp_pq_rings' );
        if ( $n >= 20 ) return [ false, 'För många uppringningar just nu.' ];
        if ( ! mbp_pq_transition( $id, [ 'callback', 'calling' ], 'calling', [ 'rung_at' => mbp_pq_now() ] ) ) return [ false, 'Redan hanterad.' ];
        set_transient( 'mbp_pq_rings', $n + 1, HOUR_IN_SECONDS );
        // Samma uppringning som i telefonifliken men utan loggrad (numret ska inte sparas i telefoniloggen).
        $res = mbp_tel_elks( 'POST', '/calls', [ 'from' => mbp_tel_number(), 'to' => $mobile, 'voice_start' => wp_json_encode( [ 'connect' => $num, 'callerid' => mbp_tel_number() ] ) ] );
        if ( is_wp_error( $res ) ) { mbp_pq_transition( $id, [ 'calling' ], 'callback' ); return [ false, 'Uppringningen misslyckades: ' . $res->get_error_message() ]; }
        return [ true, 'Din mobil ringer. Svara, så kopplas kunden.' ];
    }
    if ( $action === 'done' ) { mbp_pq_delete( $id ); return [ true, 'Klart.' ]; }
    return [ false, 'Okänd åtgärd.' ];
}

/* ---------- Länksidan (https://sajten/?mbpq=<token>) ---------- */

add_action( 'template_redirect', 'mbp_pq_page' );
function mbp_pq_page(): void {
    if ( ! isset( $_GET['mbpq'] ) ) return;
    $token = (string) $_GET['mbpq'];
    nocache_headers();
    if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
    header( 'X-Robots-Tag: noindex, nofollow' ); header( 'Referrer-Policy: no-referrer' );
    $row = preg_match( '/^[A-Za-z0-9]{32}$/', $token ) ? mbp_pq_row_by( 'token_hash', hash( 'sha256', $token ) ) : null;
    $msg = '';
    if ( $row && $_SERVER['REQUEST_METHOD'] === 'POST' ) {
        [ , $msg ] = mbp_pq_do_action( $row, (string) ( $_POST['a'] ?? '' ) );
        $row = mbp_pq_row_by_id( (int) $row['id'] );
    }
    header( 'Content-Type: text/html; charset=utf-8' );
    echo mbp_pq_page_html( $row, $msg );
    exit;
}

function mbp_pq_page_html( ?array $row, string $msg = '' ): string {
    $e    = fn( $s ) => htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
    $btn  = fn( $a, $label, $primary = true ) => '<form method="post"><input type="hidden" name="a" value="' . $a . '"><button class="' . ( $primary ? 'p' : 's' ) . '">' . $e( $label ) . '</button></form>';
    $body = ''; $refresh = false;
    if ( ! $row ) {
        $body = '<h1>Länken gäller inte längre</h1><p>Ärendet är klart eller har gått ut.</p>';
    } elseif ( $row['status'] === 'waiting' || $row['status'] === 'connect_req' ) {
        if ( ! mbp_pq_row_live( $row ) ) {
            $body = '<h1>Personen har lagt på</h1><p>Ingen uppringning är begärd.</p>' . $btn( 'done', 'Markera klar', false );
        } else {
            $w = mbp_pq_age( $row['created_at'] );
            $body = '<h1>Någon väntar i kön</h1><p>Har väntat ' . intdiv( $w, 60 ) . ' min ' . ( $w % 60 ) . ' s. Plats ' . mbp_pq_position( $row ) . ' i kön.</p>'
                . ( $row['status'] === 'connect_req' ? '<p class="n">Kopplar vid nästa ljudklipp. Svara på mobilen.</p>' : $btn( 'connect', 'Koppla till mig' ) );
            $refresh = true;
        }
    } elseif ( $row['status'] === 'connecting' ) {
        $body = '<h1>Kopplar…</h1><p>Din mobil ringer. Svara för att prata med kunden.</p>'; $refresh = true;
    } elseif ( $row['status'] === 'connected' ) {
        $body = '<h1>Samtalet pågår</h1>' . $btn( 'done', 'Markera klar', false );
    } else {   // callback | calling
        $num  = mbp_pq_number_of( $row );
        $body = '<h1>Vill bli uppringd</h1><p class="num">' . $e( $num ) . '</p><p>Begärde uppringning för ' . intdiv( mbp_pq_age( $row['callback_at'] ), 60 ) . ' min sedan.</p>'
            . ( ! empty( $row['recalled_at'] ) ? '<p class="n">Personen ringde in igen för ' . intdiv( mbp_pq_age( $row['recalled_at'] ), 60 ) . ' min sedan. Begäran ligger kvar.</p>' : '' )
            . $btn( 'ring', $row['status'] === 'calling' ? 'Ring igen' : 'Ring upp' ) . $btn( 'done', 'Markera hanterad', false );
    }
    if ( $row && ( $who = mbp_pq_who( $row ) ) !== '' ) $body = preg_replace( '#</h1>#', '</h1><p><strong>' . $e( $who ) . '</strong></p>', $body, 1 );   // vem det gäller (om numret hör till en order)
    return '<!DOCTYPE html><html lang="sv"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">'
        . ( $refresh ? '<meta http-equiv="refresh" content="8">' : '' ) . '<title>Telefonkö</title><style>'
        . 'body{font-family:system-ui,sans-serif;max-width:420px;margin:0 auto;padding:28px 20px;color:#1c1b19;background:#f7f5f1}h1{font-size:1.4rem;margin:0 0 .6rem}'
        . 'p{line-height:1.45}.num{font-size:1.5rem;font-weight:600;letter-spacing:.02em}.n{background:#fff3d6;padding:10px 12px;border-radius:10px}.m{background:#e7f1ea;padding:10px 12px;border-radius:10px}'
        . 'button{display:block;width:100%;padding:16px;margin:12px 0 0;border:0;border-radius:12px;font-size:1.05rem;font-weight:600}.p{background:#1f5f4a;color:#fff}.s{background:#e6e2da;color:#1c1b19}</style></head><body>'
        . ( $msg !== '' ? '<p class="m">' . $e( $msg ) . '</p>' : '' ) . $body . '</body></html>';
}

/* ---------- Läge och portal ---------- */

/** Sätter läge Direkt/Kö och skickar numrets inställning till 46elks. Återställer om 46elks nekar. */
function mbp_pq_set_mode( string $mode ) {
    $mode = $mode === 'queue' ? 'queue' : 'direct';
    $old  = mbp_pq_mode();
    if ( $mode === 'queue' ) {
        if ( mbp_tel_creds() === null ) return new WP_Error( 'mbp_pq_no_creds', '46elks är inte kopplat.' );
        if ( ! mbp_pq_owner_mobile() )  return new WP_Error( 'mbp_pq_no_mobile', 'Ange ditt mobilnummer (vidarekopplingsnumret) först.' );
    }
    update_option( 'mbp_pq_mode', $mode, false );
    $res = mbp_tel_apply_number_config( 'voice' );
    if ( is_wp_error( $res ) ) { update_option( 'mbp_pq_mode', $old, false ); return $res; }
    return true;
}

function mbp_pq_row_out( array $r, array $liveHashes = [] ): array {
    $cb = in_array( $r['status'], [ 'callback', 'calling' ], true );
    return [
        'id' => (int) $r['id'], 'status' => $r['status'], 'live' => mbp_pq_row_live( $r ),
        'position' => in_array( $r['status'], [ 'waiting', 'connect_req' ], true ) ? mbp_pq_position( $r ) : null,
        'waitedSeconds' => mbp_pq_age( $r['created_at'] ),
        'number' => $cb ? mbp_pq_number_of( $r ) : null, 'hasNumber' => ! empty( $r['number_enc'] ),
        'link' => ( $t = mbp_pq_token_of( $r ) ) ? mbp_pq_link( $t ) : null,
        'order' => mbp_pq_order_of( $r ),   // { id, number, name, more } eller null
        // Begäran som ligger kvar medan personen ringt in igen: när, och om hen är i kön just nu.
        'recalledSeconds' => ( $cb && ! empty( $r['recalled_at'] ) ) ? mbp_pq_age( $r['recalled_at'] ) : null,
        'reCalling' => $cb && ! empty( $r['recalled_at'] ) && ! empty( $r['from_hash'] ) && isset( $liveHashes[ $r['from_hash'] ] ),
    ];
}

function mbp_pq_route_status( WP_REST_Request $req ) {
    global $wpdb;
    $t    = mbp_pq_table();
    $rows = get_option( 'mbp_pq_db_v' ) === MBP_PQ_DB_VERSION ? $wpdb->get_results( "SELECT * FROM {$t} ORDER BY id ASC", ARRAY_A ) : [];
    $live = [];   // nummer (hash) som just nu finns i kön eller i samtal
    foreach ( $rows ?: [] as $r ) if ( ! empty( $r['from_hash'] ) && in_array( $r['status'], [ 'waiting', 'connect_req', 'connecting', 'connected' ], true ) && mbp_pq_row_live( $r ) ) $live[ $r['from_hash'] ] = true;
    $audio = [];
    foreach ( MBP_PQ_CLIPS as $c ) $audio[ $c ] = mbp_pq_clip_file( $c ) !== null;
    return rest_ensure_response( [
        'mode' => mbp_pq_mode(), 'settings' => mbp_pq_settings(), 'ownerMobile' => mbp_pq_owner_mobile(),
        'items' => array_map( fn( $r ) => mbp_pq_row_out( $r, $live ), $rows ?: [] ), 'audio' => $audio, 'ipStat' => get_option( 'mbp_pq_ipstat', null ),
    ] );
}

function mbp_pq_route_mode( WP_REST_Request $req ) {
    $r = mbp_pq_set_mode( (string) $req->get_param( 'mode' ) );
    if ( is_wp_error( $r ) ) return new WP_Error( $r->get_error_code(), $r->get_error_message(), [ 'status' => 502 ] );
    return rest_ensure_response( [ 'mode' => mbp_pq_mode() ] );
}

function mbp_pq_route_settings( WP_REST_Request $req ) {
    $s = mbp_pq_settings();
    if ( $req->has_param( 'maxWaitMinutes' ) ) $s['maxWaitMinutes'] = (int) $req->get_param( 'maxWaitMinutes' );
    if ( $req->has_param( 'connectTimeout' ) ) $s['connectTimeout'] = (int) $req->get_param( 'connectTimeout' );
    if ( $req->has_param( 'smsPerHour' ) )     $s['smsPerHour']     = (int) $req->get_param( 'smsPerHour' );
    if ( $req->has_param( 'mobile' ) ) {
        $raw = trim( (string) $req->get_param( 'mobile' ) );
        $n   = $raw === '' ? '' : mbp_tel_normalize( $raw );
        if ( $n === null ) return new WP_Error( 'mbp_bad_number', 'Ogiltigt telefonnummer.', [ 'status' => 400 ] );
        $s['mobile'] = $n;
    }
    update_option( 'mbp_pq_settings', $s, false );
    return rest_ensure_response( mbp_pq_settings() );
}

function mbp_pq_route_action( WP_REST_Request $req ) {
    $row = mbp_pq_row_by_id( (int) $req->get_param( 'id' ) );
    if ( ! $row ) return new WP_Error( 'mbp_not_found', 'Hittades inte.', [ 'status' => 404 ] );
    [ $ok, $msg ] = mbp_pq_do_action( $row, (string) $req->get_param( 'action' ) );
    return rest_ensure_response( [ 'ok' => $ok, 'message' => $msg ] );
}

function mbp_pq_register_routes(): void {
    $ns  = 'mbp/v1';
    $pub = [ 'methods' => [ 'GET', 'POST' ], 'permission_callback' => '__return_true' ];
    register_rest_route( $ns, '/phone-queue/voice', $pub + [ 'callback' => 'mbp_pq_voice' ] );
    register_rest_route( $ns, '/phone-queue/step',  $pub + [ 'callback' => 'mbp_pq_step' ] );
    register_rest_route( $ns, '/phone-queue/audio', $pub + [ 'callback' => 'mbp_pq_audio' ] );
    register_rest_route( $ns, '/phone-queue/status',   [ 'methods' => 'GET',  'callback' => 'mbp_pq_route_status',   'permission_callback' => 'mbp_portal_auth_required' ] );
    register_rest_route( $ns, '/phone-queue/action',   [ 'methods' => 'POST', 'callback' => 'mbp_pq_route_action',   'permission_callback' => 'mbp_portal_auth_required' ] );
    register_rest_route( $ns, '/phone-queue/mode',     [ 'methods' => 'POST', 'callback' => 'mbp_pq_route_mode',     'permission_callback' => 'mbp_portal_agare_required' ] );
    register_rest_route( $ns, '/phone-queue/settings', [ 'methods' => 'POST', 'callback' => 'mbp_pq_route_settings', 'permission_callback' => 'mbp_portal_agare_required' ] );
}

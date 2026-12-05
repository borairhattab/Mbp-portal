<?php
/**
 * Partner-API (Provitalia), steg 3: webhooks från oss till Provitalia.
 *
 * Händelser: referral_sent (remiss skickad), result_ready (steg 4), result_corrected och correction_declined
 * (rättelse på samma order, se partner-corrections.php) och ping (test).
 * Innehållet är bara händelsenamn, händelse-id, partnerns eget order-id och tidpunkt:
 * inga personuppgifter. Anropet signeras (Stripe-liknande):
 *
 *   X-MBP-Timestamp:  unix-tid för just det här försöket
 *   X-MBP-Signature:  sha256=<hex HMAC-SHA256(hemlighet, "<timestamp>.<rå body>")>
 *   X-MBP-Event, X-MBP-Event-Id
 *
 * Mottagaren svarar 2xx. Annars görs omförsök med växande väntetid (1 min, 5 min, 30 min,
 * 2 h, 12 h, 24 h), därefter ges det upp och ägaren kan skicka igen manuellt. Samma
 * event_id används i alla försök så att mottagaren kan avduplicera.
 *
 * Händelserna lagras på ordern (_mbp_pv_events). Webhook-adress och hemlighet ställs in av
 * ägaren i portalen (fliken Partner-API). Finns ingen adress ännu vänter händelsen
 * ("waiting") och skickas så fort adressen och hemligheten är inlagda.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const MBP_PV_WH_BACKOFF   = [ 60, 300, 1800, 7200, 43200, 86400 ]; // väntetid efter försök 1..6
const MBP_PV_WH_MAX_TRIES = 7;
const MBP_PV_WH_TIMEOUT   = 8;

/* =============================================================
   INSTÄLLNINGAR (adress + hemlighet)
   ============================================================= */

function mbp_pv_wh_settings(): array {
    $o = get_option( 'mbp_partner_webhook' );
    $o = is_array( $o ) ? $o : [];
    return [
        'url'           => (string) ( $o['url'] ?? '' ),
        'secret_enc'    => (string) ( $o['secret_enc'] ?? '' ),
        'secret_prefix' => (string) ( $o['secret_prefix'] ?? '' ),
    ];
}

function mbp_pv_wh_save_settings( array $s ): void {
    update_option( 'mbp_partner_webhook', $s, false ); // autoload av: innehåller krypterad hemlighet
}

function mbp_pv_wh_crypto_key(): string {
    return sodium_crypto_generichash( 'mbp-partner-webhook|' . wp_salt( 'auth' ), '', 32 );
}

function mbp_pv_wh_encrypt_secret( string $secret ): string {
    $nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
    return base64_encode( $nonce . sodium_crypto_secretbox( $secret, $nonce, mbp_pv_wh_crypto_key() ) );
}

function mbp_pv_wh_secret(): string {
    $enc = mbp_pv_wh_settings()['secret_enc'];
    if ( $enc === '' ) return '';
    $raw = base64_decode( $enc, true );
    if ( ! is_string( $raw ) || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) return '';
    $plain = sodium_crypto_secretbox_open(
        substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
        substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
        mbp_pv_wh_crypto_key()
    );
    return is_string( $plain ) ? $plain : '';
}

function mbp_pv_wh_generate_secret(): string {
    return 'whsec_' . bin2hex( random_bytes( 24 ) );
}

/** Returnerar '' om adressen duger, annars ett felmeddelande. Bara https, ingen inloggning i adressen, inga interna adresser. */
function mbp_pv_wh_validate_url( string $url ): string {
    if ( strlen( $url ) > 500 ) return 'Adressen är för lång.';
    $p = wp_parse_url( $url );
    if ( ! is_array( $p ) || ( $p['scheme'] ?? '' ) !== 'https' || empty( $p['host'] ) ) return 'Adressen måste börja med https://';
    if ( isset( $p['user'] ) || isset( $p['pass'] ) ) return 'Adressen får inte innehålla användarnamn eller lösenord.';
    if ( ! wp_http_validate_url( $url ) ) return 'Adressen går inte att använda (okänd eller intern adress).';
    return '';
}

/* =============================================================
   SIGNERING OCH UTSKICK
   ============================================================= */

function mbp_pv_wh_signature( string $secret, int $timestamp, string $body ): string {
    return 'sha256=' . hash_hmac( 'sha256', $timestamp . '.' . $body, $secret );
}

/** Skickar ETT anrop. Returnerar [ http-kod|0, felmeddelande|'' ]. 2xx räknas som lyckat av anroparen. */
function mbp_pv_wh_post( string $event, string $event_id, string $occurred_at, ?string $partner_order_id ): array {
    $s      = mbp_pv_wh_settings();
    $secret = mbp_pv_wh_secret();
    if ( $s['url'] === '' || $secret === '' ) return [ 0, 'no_config' ];

    $payload = [ 'event' => $event, 'event_id' => $event_id, 'occurred_at' => $occurred_at ];
    if ( $partner_order_id !== null ) $payload['partner_order_id'] = $partner_order_id;
    $body = wp_json_encode( $payload );
    $ts   = time();

    $res = wp_remote_post( $s['url'], [
        'timeout'            => MBP_PV_WH_TIMEOUT,
        'redirection'        => 0,
        'reject_unsafe_urls' => true,
        'headers'            => [
            'Content-Type'      => 'application/json',
            'User-Agent'        => 'MinaBlodprover-Webhook/1',
            'X-MBP-Event'       => $event,
            'X-MBP-Event-Id'    => $event_id,
            'X-MBP-Timestamp'   => (string) $ts,
            'X-MBP-Signature'   => mbp_pv_wh_signature( $secret, $ts, $body ),
        ],
        'body'               => $body,
    ] );
    if ( is_wp_error( $res ) ) return [ 0, mb_substr( $res->get_error_message(), 0, 200 ) ];
    $code = (int) wp_remote_retrieve_response_code( $res );
    return [ $code, ( $code >= 200 && $code < 300 ) ? '' : 'HTTP ' . $code ];
}

/* =============================================================
   HÄNDELSER PÅ ORDERN
   ============================================================= */

function mbp_pv_wh_events( WC_Order $order ): array {
    $raw = $order->get_meta( '_mbp_pv_events' );
    $ev  = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
    return is_array( $ev ) ? array_values( $ev ) : [];
}

function mbp_pv_wh_open( array $ev ): bool {
    return in_array( $ev['status'] ?? '', [ 'waiting', 'pending' ], true );
}

function mbp_pv_wh_save_events( WC_Order $order, array $events ): void {
    $order->update_meta_data( '_mbp_pv_events', wp_json_encode( array_values( $events ) ) );
    $order->save();
    // Kön: ordrar med öppna händelser, så att cron inte behöver söka bland alla ordrar.
    $queue = get_option( 'mbp_pv_wh_queue', [] );
    $queue = is_array( $queue ) ? $queue : [];
    $id    = $order->get_id();
    $has   = (bool) array_filter( $events, 'mbp_pv_wh_open' );
    $queue = $has ? array_values( array_unique( array_merge( $queue, [ $id ] ) ) ) : array_values( array_diff( $queue, [ $id ] ) );
    update_option( 'mbp_pv_wh_queue', $queue, false );
}

/** Ett försök för en händelse. Uppdaterar och returnerar händelsen (sparas av anroparen). */
function mbp_pv_wh_attempt( WC_Order $order, array $ev ): array {
    [ $code, $err ] = mbp_pv_wh_post( $ev['event'], $ev['id'], $ev['created_at'], (string) $order->get_meta( '_mbp_partner_order_id' ) );
    if ( $err === 'no_config' ) {
        $ev['status'] = 'waiting'; // adress/hemlighet saknas: inget försök räknas
        return $ev;
    }
    $ev['attempts']        = (int) $ev['attempts'] + 1;
    $ev['last_attempt_at'] = gmdate( 'c' );
    $ev['last_http']       = $code ?: null;
    if ( $code >= 200 && $code < 300 ) {
        $ev['status']       = 'delivered';
        $ev['delivered_at'] = gmdate( 'c' );
        $ev['last_error']   = '';
        $ev['next_attempt'] = null;
        $order->add_order_note( sprintf( 'Webhook "%s" levererad till Provitalia (försök %d).', $ev['event'], $ev['attempts'] ), false );
        return $ev;
    }
    $ev['last_error'] = $err;
    if ( $ev['attempts'] >= MBP_PV_WH_MAX_TRIES ) {
        $ev['status']       = 'failed';
        $ev['next_attempt'] = null;
        $order->add_order_note( sprintf( 'Webhook "%s" kom inte fram till Provitalia efter %d försök (%s). Skicka igen från ordern.', $ev['event'], $ev['attempts'], $err ), false );
    } else {
        $ev['status']       = 'pending';
        $ev['next_attempt'] = time() + MBP_PV_WH_BACKOFF[ $ev['attempts'] - 1 ];
    }
    return $ev;
}

/** Skapar en händelse och gör första försöket direkt. Kraschar aldrig anroparen. */
function mbp_pv_wh_enqueue( WC_Order $order, string $event ): array {
    $ev = [
        'id'              => 'evt_' . bin2hex( random_bytes( 8 ) ),
        'event'           => $event,
        'created_at'      => gmdate( 'c' ),
        'status'          => 'waiting',
        'attempts'        => 0,
        'last_attempt_at' => null,
        'last_http'       => null,
        'last_error'      => '',
        'delivered_at'    => null,
        'next_attempt'    => null,
    ];
    try {
        $ev = mbp_pv_wh_attempt( $order, $ev );
    } catch ( \Throwable $e ) {
        $ev['status'] = 'pending'; $ev['last_error'] = 'internt fel'; $ev['next_attempt'] = time() + 60;
    }
    $events   = mbp_pv_wh_events( $order );
    $events[] = $ev;
    mbp_pv_wh_save_events( $order, $events );
    return $ev;
}

/** Skicka igen manuellt (nollställer försöksräknaren). Returnerar uppdaterad händelse eller null. */
function mbp_pv_wh_resend( WC_Order $order, string $event_id ): ?array {
    $events = mbp_pv_wh_events( $order );
    foreach ( $events as $i => $ev ) {
        if ( $ev['id'] !== $event_id ) continue;
        $ev['attempts'] = 0; $ev['status'] = 'pending'; $ev['last_error'] = '';
        $events[ $i ] = mbp_pv_wh_attempt( $order, $ev );
        mbp_pv_wh_save_events( $order, $events );
        return $events[ $i ];
    }
    return null;
}

/** Händelsen så som portalen får se den (ingen hemlighet, ingen adress). */
function mbp_pv_wh_public( array $ev ): array {
    return [
        'id'            => $ev['id'],
        'event'         => $ev['event'],
        'status'        => $ev['status'],
        'attempts'      => (int) $ev['attempts'],
        'createdAt'     => $ev['created_at'],
        'lastAttemptAt' => $ev['last_attempt_at'],
        'lastHttp'      => $ev['last_http'],
        'lastError'     => $ev['last_error'],
        'deliveredAt'   => $ev['delivered_at'],
    ];
}

/** Provitalia-data för portalens orderobjekt (null för andra ordrar). */
function mbp_pv_order_view( WC_Order $order ): ?array {
    if ( ! mbp_portal_is_provitalia_order( $order ) ) return null;
    return mbp_pv_cancel_flags( $order ) + [
        'partnerOrderId'   => (string) $order->get_meta( '_mbp_partner_order_id' ),
        'packageKey'       => (string) $order->get_meta( '_mbp_partner_package_key' ),
        'stage'            => mbp_pv_stage( $order ),
        'events'           => array_map( 'mbp_pv_wh_public', mbp_pv_wh_events( $order ) ),
        'result'           => mbp_pv_result_view( $order ),
        'correction'       => mbp_pv_corr_view( $order ),
        'correctionsEnabled' => mbp_pv_corr_enabled(),
        'patientDeletedAt' => (string) $order->get_meta( '_mbp_pv_data_deleted_at' ) ?: null,
        'patientDeletedBy' => (string) $order->get_meta( '_mbp_pv_data_deleted_by' ) ?: null,
        'invoicedAt'       => (string) $order->get_meta( '_mbp_pv_invoiced_at' ) ?: null,
        'invoiceRef'       => (string) $order->get_meta( '_mbp_pv_invoice_ref' ) ?: null,
    ];
}

/* =============================================================
   CRON: omförsök och väntande händelser
   ============================================================= */

add_filter( 'cron_schedules', static function ( $s ) {
    $s['mbp_5min'] = [ 'interval' => 300, 'display' => 'Var 5:e minut (MBP)' ];
    return $s;
} );
add_action( 'init', static function () {
    if ( ! wp_next_scheduled( 'mbp_pv_wh_cron' ) ) wp_schedule_event( time() + 60, 'mbp_5min', 'mbp_pv_wh_cron' );
} );
add_action( 'mbp_pv_wh_cron', 'mbp_pv_wh_run_queue' );

function mbp_pv_wh_run_queue(): int {
    if ( get_transient( 'mbp_pv_wh_lock' ) ) return 0; // pågående körning
    set_transient( 'mbp_pv_wh_lock', 1, 120 );
    $done  = 0;
    $queue = get_option( 'mbp_pv_wh_queue', [] );
    $has_config = mbp_pv_wh_settings()['url'] !== '' && mbp_pv_wh_secret() !== '';
    foreach ( is_array( $queue ) ? $queue : [] as $oid ) {
        $order = wc_get_order( (int) $oid );
        if ( ! $order ) { update_option( 'mbp_pv_wh_queue', array_values( array_diff( $queue, [ $oid ] ) ), false ); continue; }
        $events = mbp_pv_wh_events( $order );
        $dirty  = false;
        foreach ( $events as $i => $ev ) {
            $due = ( $ev['status'] === 'pending' && (int) $ev['next_attempt'] <= time() ) || ( $ev['status'] === 'waiting' && $has_config );
            if ( ! $due ) continue;
            $events[ $i ] = mbp_pv_wh_attempt( $order, $ev );
            $dirty = true; $done++;
        }
        if ( $dirty ) mbp_pv_wh_save_events( $order, $events );
    }
    delete_transient( 'mbp_pv_wh_lock' );
    return $done;
}

/* =============================================================
   REST: inställningar (ägare) och omsändning (inloggad)
   ============================================================= */

function mbp_portal_register_partner_webhook_routes(): void {
    $ns    = 'mbp/v1';
    $owner = 'mbp_portal_agare_required';
    register_rest_route( $ns, '/partner-webhook', [
        [ 'methods' => 'GET', 'callback' => 'mbp_pv_wh_rest_get', 'permission_callback' => $owner ],
        [ 'methods' => 'PUT', 'callback' => 'mbp_pv_wh_rest_put', 'permission_callback' => $owner ],
    ] );
    register_rest_route( $ns, '/partner-webhook/secret', [
        'methods' => 'POST', 'callback' => 'mbp_pv_wh_rest_secret', 'permission_callback' => $owner,
    ] );
    register_rest_route( $ns, '/partner-webhook/test', [
        'methods' => 'POST', 'callback' => 'mbp_pv_wh_rest_test', 'permission_callback' => $owner,
    ] );
    register_rest_route( $ns, '/orders/(?P<id>\d+)/partner-events/(?P<event_id>evt_[a-f0-9]{16})/resend', [
        'methods' => 'POST', 'callback' => 'mbp_pv_wh_rest_resend', 'permission_callback' => 'mbp_portal_auth_required',
    ] );
}

function mbp_pv_wh_view(): array {
    $s = mbp_pv_wh_settings();
    return [ 'url' => $s['url'], 'hasSecret' => $s['secret_enc'] !== '', 'secretPrefix' => $s['secret_prefix'] ];
}

function mbp_pv_wh_rest_get( WP_REST_Request $req ) {
    return rest_ensure_response( mbp_pv_wh_view() );
}

function mbp_pv_wh_rest_put( WP_REST_Request $req ) {
    $url = trim( (string) $req->get_param( 'url' ) );
    if ( $url !== '' ) {
        $err = mbp_pv_wh_validate_url( $url );
        if ( $err !== '' ) return new WP_Error( 'mbp_bad_request', $err, [ 'status' => 400 ] );
    }
    $s = mbp_pv_wh_settings();
    $s['url'] = esc_url_raw( $url );
    mbp_pv_wh_save_settings( $s );
    mbp_pv_wh_run_queue(); // väntande händelser skickas nu om både adress och hemlighet finns
    return rest_ensure_response( mbp_pv_wh_view() );
}

/** Skapar (eller byter) hemligheten. Den visas bara i det här svaret. */
function mbp_pv_wh_rest_secret( WP_REST_Request $req ) {
    $secret = mbp_pv_wh_generate_secret();
    $s = mbp_pv_wh_settings();
    $s['secret_enc']    = mbp_pv_wh_encrypt_secret( $secret );
    $s['secret_prefix'] = substr( $secret, 0, 10 );
    mbp_pv_wh_save_settings( $s );
    mbp_pv_wh_run_queue();
    return rest_ensure_response( [ 'secret' => $secret ] + mbp_pv_wh_view() );
}

/** Skickar en testhändelse (ping) och visar svaret direkt, så att man ser att mottagaren fungerar. */
function mbp_pv_wh_rest_test( WP_REST_Request $req ) {
    $s = mbp_pv_wh_settings();
    if ( $s['url'] === '' || $s['secret_enc'] === '' ) {
        return new WP_Error( 'mbp_bad_request', 'Ange adress och skapa en hemlighet först.', [ 'status' => 400 ] );
    }
    [ $code, $err ] = mbp_pv_wh_post( 'ping', 'evt_' . bin2hex( random_bytes( 8 ) ), gmdate( 'c' ), null );
    return rest_ensure_response( [ 'ok' => $code >= 200 && $code < 300, 'http' => $code ?: null, 'error' => $err ] );
}

function mbp_pv_wh_rest_resend( WP_REST_Request $req ) {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || ! mbp_portal_is_provitalia_order( $order ) ) {
        return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    }
    $ev = mbp_pv_wh_resend( $order, (string) $req['event_id'] );
    if ( ! $ev ) return new WP_Error( 'mbp_not_found', 'Händelsen hittades inte.', [ 'status' => 404 ] );
    return rest_ensure_response( mbp_pv_wh_public( $ev ) );
}

<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   TELEFONKÖ – FAS 0: PROVRUTT (tillfällig, tas bort efter proven)
   Svarar på tre frågor innan kön byggs (docs/telefonko-plan.md avsnitt 4):
     1. Fångar 46elks knapp 1 medan ett ljudklipp spelas?
     2. Hur lång är fördröjningen från "koppla" tills samtalet styrs, och hörs skarvarna?
     3. Funkar `timeout` på connect, och vad händer när mobilsvararen svarar?

   AV som standard: alla rutter svarar 404 om inte optionen mbp_tel_probe_on = 1.
   Skyddas av samma hemliga token som övriga telefoni-webhooks.
   Ingen kund- eller orderdata. Numret loggas bara som sista fyra siffror, och loggen
   (option mbp_tel_probe_log, max 300 händelser) raderas av proven själva ("reset").
   Fel svarar alltid 200 med giltig JSON (46elks försöker annars igen i timmar).
   ============================================================= */

const MBP_TEL_PROBE_CLIP_SECONDS = 5; // standard, kan ändras med "cfg"

/** Provets inställningar: klippläge ('ivr' = lyssnar efter siffra i ett väntefönster, 'play' = avbryts av valfri knapp) och klipplängd. */
function mbp_tel_probe_cfg(): array {
    $c = get_option( 'mbp_tel_probe_cfg', [] );
    $c = is_array( $c ) ? $c : [];
    return [ 'mode' => ( $c['mode'] ?? 'ivr' ) === 'play' ? 'play' : 'ivr', 'seconds' => in_array( (int) ( $c['seconds'] ?? 0 ), [ 2, 3, 5, 10, 20 ], true ) ? (int) $c['seconds'] : MBP_TEL_PROBE_CLIP_SECONDS ];
}
const MBP_TEL_PROBE_MINUTES      = 20; // provläget stänger av sig självt efter så här lång tid

/**
 * Sätter på provläget: numrets voice_start pekar på provrutten i högst MBP_TEL_PROBE_MINUTES minuter.
 * Det ursprungliga värdet sparas ordagrant och läggs tillbaka av mbp_tel_probe_stop().
 */
function mbp_tel_probe_start() {
    $id = mbp_tel_number_id();
    if ( is_wp_error( $id ) ) return $id;
    $cur = mbp_tel_elks( 'GET', '/numbers/' . $id );
    if ( is_wp_error( $cur ) ) return $cur;
    $orig = (string) ( $cur['voice_start'] ?? '' );
    if ( $orig === '' ) return new WP_Error( 'mbp_tel_probe_no_orig', 'Numret har inget voice_start att återställa till. Avbryter.' );
    if ( ! str_contains( $orig, '/telephony/probe/' ) ) update_option( 'mbp_tel_probe_restore', $orig, false );
    update_option( 'mbp_tel_probe_on', 1, false );
    update_option( 'mbp_tel_probe_until', time() + MBP_TEL_PROBE_MINUTES * 60, false );
    $r = mbp_tel_elks( 'POST', '/numbers/' . $id, [ 'voice_start' => mbp_tel_probe_url( 'start' ) ] );
    if ( is_wp_error( $r ) ) { mbp_tel_probe_stop(); return $r; }
    mbp_tel_probe_log( 'probe_on' );
    return true;
}

/**
 * Vad den ringande maskinen gör:
 *   listen  spelar tystnad/ton i cirka 42 s och lägger på
 *   long    som listen men upprepat i en kedja av block à 7 upprepningar, cirka 5 minuter (prov E: håller 46elks stegen igång?)
 *   dtmf:N  väntar N gånger 0,5 s och skickar sedan tonsignalen för siffran 1 (prov F: fångas knapp 1 under ett klipp?),
 *           och fortsätter därefter som listen så att samtalet lever kvar
 */
function mbp_tel_probe_caller_action( string $mode ): array {
    $tail = [ 'ivr' => mbp_tel_probe_url( 'tone', [ 'n' => 0 ] ), 'digits' => 1, 'timeout' => 1, 'repeat' => 7 ];
    if ( preg_match( '/^dtmf:(\d{1,20})$/', $mode, $m ) ) return [ 'play' => 'sound/dtmf/' . str_repeat( 'P', (int) $m[1] ) . '1', 'skippable' => false, 'next' => $tail ];
    $block = [ 'ivr' => mbp_tel_probe_url( 'tone', [ 'n' => 0 ] ), 'digits' => 1, 'timeout' => 1, 'repeat' => 7 ];
    if ( $mode === 'long' ) {
        for ( $i = 0; $i < 6; $i++ ) $block = [ 'ivr' => $block['ivr'], 'digits' => 1, 'timeout' => 1, 'repeat' => 7, 'next' => $block ];
    }
    return $block;
}

/**
 * Låter 46elks ringa från ett annat av kontots nummer (t.ex. ett som inte används i provet) till provnumret,
 * så att ingen andra telefon behövs. Det anropande numrets egna inställningar rörs inte.
 * Bara när provläget är på. Den ringande sidan spelar ljud i cirka 35 s och lägger sedan på.
 */
function mbp_tel_probe_call_in( string $from, string $mode = 'listen', string $connect_to = '', int $connect_timeout = 0 ) {
    if ( ! mbp_tel_probe_on() ) return new WP_Error( 'mbp_tel_probe_off', 'Provläget är inte påslaget.' );
    $list = mbp_tel_elks( 'GET', '/numbers' );
    if ( is_wp_error( $list ) ) return $list;
    $mine = array_column( $list['data'] ?? [], 'number' );
    if ( ! in_array( $from, $mine, true ) || $from === mbp_tel_number() ) {
        return new WP_Error( 'mbp_tel_probe_from', 'Avsändarnumret måste vara ett annat nummer på kontot.' );
    }
    // Valfritt: lägg in kopplingen direkt, så att den görs vid första steget. Då räcker ett enda kommando mot servern.
    if ( $connect_to !== '' ) {
        $to = mbp_tel_normalize( $connect_to );
        if ( ! $to ) return new WP_Error( 'mbp_bad_number', 'Ogiltigt nummer att koppla till.' );
        update_option( 'mbp_tel_probe_ctl', [ 'connect' => true, 'to' => $to, 'timeout' => $connect_timeout > 0 ? $connect_timeout : null, 'at' => microtime( true ) ], false );
    }
    $r = mbp_tel_elks( 'POST', '/calls', [
        'from'        => $from,
        'to'          => mbp_tel_number(),
        'voice_start' => wp_json_encode( mbp_tel_probe_caller_action( $mode ) ),
    ] );
    if ( is_wp_error( $r ) ) return $r;
    mbp_tel_probe_log( 'machine_call_placed', [ 'mode' => $mode, 'connect_timeout' => $connect_to !== '' ? $connect_timeout : null ] );
    return true;
}

/** Stänger av provläget och lägger tillbaka numrets ursprungliga voice_start. Returnerar true bara om 46elks bekräftar. */
function mbp_tel_probe_stop() {
    $orig = (string) get_option( 'mbp_tel_probe_restore', '' );
    update_option( 'mbp_tel_probe_on', 0, false );
    delete_option( 'mbp_tel_probe_until' );
    if ( $orig === '' ) return true; // provläget var aldrig påslaget
    $id = mbp_tel_number_id();
    if ( is_wp_error( $id ) ) return $id;
    $r = mbp_tel_elks( 'POST', '/numbers/' . $id, [ 'voice_start' => $orig ] );
    if ( is_wp_error( $r ) ) return $r;
    $now = mbp_tel_elks( 'GET', '/numbers/' . $id );
    if ( is_wp_error( $now ) ) return $now;
    if ( (string) ( $now['voice_start'] ?? '' ) !== $orig ) return new WP_Error( 'mbp_tel_probe_restore', 'Återställningen bekräftades inte av 46elks.' );
    delete_option( 'mbp_tel_probe_restore' );
    mbp_tel_probe_log( 'probe_off' );
    return true;
}

/** Säkerhetsnät: går tiden ut stängs provläget av vid nästa anrop mot sajten (portalen pollar ofta). */
add_action( 'init', function () {
    $until = (int) get_option( 'mbp_tel_probe_until', 0 );
    if ( $until && time() > $until ) mbp_tel_probe_stop();
} );

function mbp_tel_probe_on(): bool { return (bool) get_option( 'mbp_tel_probe_on', false ); }

function mbp_tel_probe_url( string $step, array $q = [] ): string {
    return add_query_arg( array_merge( [ 'token' => mbp_tel_webhook_token() ], $q ), rest_url( 'mbp/v1/telephony/probe/' . $step ) );
}

function mbp_tel_probe_log( string $event, array $data = [] ): void {
    $log   = get_option( 'mbp_tel_probe_log', [] );
    $log   = is_array( $log ) ? $log : [];
    $log[] = [ 't' => round( microtime( true ), 3 ), 'e' => $event ] + $data;
    update_option( 'mbp_tel_probe_log', array_slice( $log, -300 ), false );
}

function mbp_tel_probe_gate( WP_REST_Request $req ): bool {
    return mbp_tel_probe_on() && mbp_tel_check_token( $req );
}

/** 46elks-svar: JSON med giltig status. Används även vid fel, så att 46elks aldrig ser ett felsvar. */
function mbp_tel_probe_json( array $action ) {
    return rest_ensure_response( $action );
}

function mbp_tel_probe_state( string $callid ): array {
    $s = get_transient( 'mbp_tel_probe_' . md5( $callid ) );
    return is_array( $s ) ? $s : [ 'n' => 0, 'started' => microtime( true ) ];
}
function mbp_tel_probe_save( string $callid, array $s ): void { set_transient( 'mbp_tel_probe_' . md5( $callid ), $s, HOUR_IN_SECONDS ); }

/** Nästa ljudklipp: ett kort pip först, så att man hör var skarvarna ligger. */
function mbp_tel_probe_clip_action( int $n ): array {
    $cfg  = mbp_tel_probe_cfg();
    $tone = mbp_tel_probe_url( 'tone', [ 'n' => 1, 's' => $cfg['seconds'] ] );
    $next = mbp_tel_probe_url( 'step', [ 'n' => $n, 's' => $cfg['seconds'], 'm' => $cfg['mode'] ] );
    if ( $cfg['mode'] === 'play' ) return [ 'play' => $tone, 'skippable' => true, 'next' => $next ];
    return [ 'ivr' => $tone, 'digits' => 1, 'timeout' => 1, 'repeat' => 1, 'next' => $next ];
}

function mbp_tel_probe_register_routes(): void {
    $pub = [ 'methods' => [ 'GET', 'POST' ], 'permission_callback' => '__return_true' ];
    register_rest_route( 'mbp/v1', '/telephony/probe/start',   $pub + [ 'callback' => 'mbp_tel_probe_route_start' ] );
    register_rest_route( 'mbp/v1', '/telephony/probe/step',    $pub + [ 'callback' => 'mbp_tel_probe_route_step' ] );
    register_rest_route( 'mbp/v1', '/telephony/probe/after',   $pub + [ 'callback' => 'mbp_tel_probe_route_after' ] );
    register_rest_route( 'mbp/v1', '/telephony/probe/tone',    $pub + [ 'callback' => 'mbp_tel_probe_route_tone' ] );
    register_rest_route( 'mbp/v1', '/telephony/probe/control', $pub + [ 'callback' => 'mbp_tel_probe_route_control' ] );
}

/** voice_start: samtalet kommer in. Loggar och spelar första klippet. */
function mbp_tel_probe_route_start( WP_REST_Request $req ) {
    if ( ! mbp_tel_probe_gate( $req ) ) return mbp_tel_probe_json( [ 'hangup' => 'reject' ] );
    $callid = (string) $req->get_param( 'callid' );
    $from   = (string) $req->get_param( 'from' );
    mbp_tel_probe_save( $callid, [ 'n' => 0, 'started' => microtime( true ), 'sent_at' => microtime( true ) ] );
    mbp_tel_probe_log( 'start', [ 'call' => substr( md5( $callid ), 0, 6 ), 'from' => substr( preg_replace( '/\D/', '', $from ), -4 ), 'direction' => (string) $req->get_param( 'direction' ), 'result' => (string) $req->get_param( 'result' ), 'params' => array_keys( $req->get_params() ) ] );
    return mbp_tel_probe_json( mbp_tel_probe_clip_action( 1 ) );
}

/** Efter varje klipp: knapp 1? Har "koppla" begärts? Annars nästa klipp. */
function mbp_tel_probe_route_step( WP_REST_Request $req ) {
    if ( ! mbp_tel_probe_gate( $req ) ) return mbp_tel_probe_json( [ 'hangup' => 'reject' ] );
    $callid = (string) $req->get_param( 'callid' );
    $n      = (int) $req->get_param( 'n' );
    $result = (string) $req->get_param( 'result' );
    $why    = (string) $req->get_param( 'why' );
    $s      = mbp_tel_probe_state( $callid );
    $call   = substr( md5( $callid ), 0, 6 );
    $secs   = (int) $req->get_param( 's' ) ?: MBP_TEL_PROBE_CLIP_SECONDS;
    $since  = isset( $s['sent_at'] ) ? microtime( true ) - $s['sent_at'] : null; // tid sedan klippet beställdes
    // I play-läget säger 46elks inte vilken knapp, men markerar att klippet hoppades över (why=skipped). Kom svaret före klippets slut
    // räknas det också som ett tryck.
    $early  = $req->get_param( 'm' ) === 'play' && ( $why === 'skipped' || ( $since !== null && $since < $secs - 0.2 ) );
    mbp_tel_probe_log( 'step', [ 'call' => $call, 'clip' => $n, 'result' => $result, 'why' => $why, 'since_start' => round( microtime( true ) - $s['started'], 1 ),
        'after_clip_sent' => $since !== null ? round( $since, 1 ) : null, 'clip_s' => $secs, 'early' => $early ] );

    if ( $result === '1' || $early ) {
        mbp_tel_probe_log( 'key1', [ 'call' => $call, 'clip' => $n ] );
        return mbp_tel_probe_json( [ 'play' => 'sound/beep', 'skippable' => false, 'next' => [ 'play' => 'sound/beep', 'skippable' => false, 'next' => [ 'hangup' => 'reject' ] ] ] );
    }

    $ctl = get_option( 'mbp_tel_probe_ctl', [] );
    if ( is_array( $ctl ) && ! empty( $ctl['connect'] ) && ! empty( $ctl['to'] ) ) {
        $requested = (float) ( $ctl['at'] ?? 0 );
        mbp_tel_probe_log( 'connect', [ 'call' => $call, 'delay_from_request' => round( microtime( true ) - $requested, 1 ), 'timeout' => $ctl['timeout'] ?? null ] );
        update_option( 'mbp_tel_probe_ctl', [], false );
        $action = [ 'connect' => $ctl['to'], 'next' => mbp_tel_probe_url( 'after', [ 'n' => $n ] ) ];
        if ( ! empty( $ctl['timeout'] ) ) $action['timeout'] = (int) $ctl['timeout'];
        return mbp_tel_probe_json( $action );
    }

    if ( $n >= 60 ) return mbp_tel_probe_json( [ 'hangup' => 'reject' ] );
    $s['sent_at'] = microtime( true ); mbp_tel_probe_save( $callid, $s );
    return mbp_tel_probe_json( mbp_tel_probe_clip_action( $n + 1 ) );
}

/** Efter connect: loggar utfallet och går tillbaka till klippen (som kön gör när ingen svarar). */
function mbp_tel_probe_route_after( WP_REST_Request $req ) {
    if ( ! mbp_tel_probe_gate( $req ) ) return mbp_tel_probe_json( [ 'hangup' => 'reject' ] );
    $callid = (string) $req->get_param( 'callid' );
    $s      = mbp_tel_probe_state( $callid );
    mbp_tel_probe_log( 'after_connect', [ 'call' => substr( md5( $callid ), 0, 6 ), 'result' => (string) $req->get_param( 'result' ), 'since_start' => round( microtime( true ) - $s['started'], 1 ) ] );
    $s['sent_at'] = microtime( true ); mbp_tel_probe_save( $callid, $s );
    return mbp_tel_probe_json( mbp_tel_probe_clip_action( (int) $req->get_param( 'n' ) + 1 ) );
}

/**
 * Styr provet utifrån: ?cmd=connect&to=+46...&timeout=8 | ?cmd=log | ?cmd=reset
 * (Anropas från utvecklarens dator med webhook-token. Loggar bara, ändrar inget annat.)
 */
function mbp_tel_probe_route_control( WP_REST_Request $req ) {
    if ( ! mbp_tel_probe_gate( $req ) ) return new WP_Error( 'mbp_not_found', 'Inte hittad.', [ 'status' => 404 ] );
    $cmd = (string) $req->get_param( 'cmd' );
    if ( $cmd === 'connect' ) {
        $to = mbp_tel_normalize( (string) $req->get_param( 'to' ) );
        if ( ! $to ) return new WP_Error( 'mbp_bad_number', 'Ogiltigt nummer.', [ 'status' => 400 ] );
        $timeout = (int) $req->get_param( 'timeout' );
        update_option( 'mbp_tel_probe_ctl', [ 'connect' => true, 'to' => $to, 'timeout' => $timeout > 0 ? $timeout : null, 'at' => microtime( true ) ], false );
        mbp_tel_probe_log( 'connect_requested', [ 'timeout' => $timeout ] );
        return rest_ensure_response( [ 'ok' => true ] );
    }
    if ( $cmd === 'cfg' ) {
        update_option( 'mbp_tel_probe_cfg', [ 'mode' => (string) $req->get_param( 'mode' ), 'seconds' => (int) $req->get_param( 'seconds' ) ], false );
        mbp_tel_probe_log( 'cfg', mbp_tel_probe_cfg() );
        return rest_ensure_response( mbp_tel_probe_cfg() );
    }
    if ( $cmd === 'reset' ) {
        update_option( 'mbp_tel_probe_log', [], false );
        update_option( 'mbp_tel_probe_ctl', [], false );
        return rest_ensure_response( [ 'ok' => true ] );
    }
    return rest_ensure_response( [ 'log' => get_option( 'mbp_tel_probe_log', [] ), 'pending' => get_option( 'mbp_tel_probe_ctl', [] ) ] );
}

/**
 * Ljudklipp: 5 sekunder, 8 kHz, 16 bitar, mono (WAV). Klippet börjar med ett kort pip och fortsätter som en mjuk ton,
 * så att man hör var skarvarna ligger.
 */
function mbp_tel_probe_wav( int $n, int $seconds = MBP_TEL_PROBE_CLIP_SECONDS ): string {
    $n    = $n > 0 ? 1 : 0; // ett enda kort pip i början (0 = tystnad först, för maskinsidan)
    $rate = 8000;
    $len  = max( 1, min( 30, $seconds ) ) * $rate;
    $pcm  = '';
    for ( $i = 0; $i < $len; $i++ ) {
        $t   = $i / $rate;
        $v   = 0.0;
        $beep = $n > 0 && $t < $n * 0.35 && fmod( $t, 0.35 ) < 0.15;
        if ( $beep ) $v = 0.45 * sin( 2 * M_PI * 880 * $t );
        elseif ( $t >= $n * 0.35 + 0.2 ) $v = 0.12 * sin( 2 * M_PI * 392 * $t ) * ( 0.7 + 0.3 * sin( 2 * M_PI * 0.5 * $t ) );
        $pcm .= pack( 'v', (int) round( $v * 32767 ) & 0xFFFF );
    }
    return 'RIFF' . pack( 'V', 36 + strlen( $pcm ) ) . 'WAVEfmt ' . pack( 'VvvVVvv', 16, 1, 1, $rate, $rate * 2, 2, 16 ) . 'data' . pack( 'V', strlen( $pcm ) ) . $pcm;
}

function mbp_tel_probe_route_tone( WP_REST_Request $req ) {
    if ( ! mbp_tel_probe_gate( $req ) ) return new WP_Error( 'mbp_not_found', 'Inte hittad.', [ 'status' => 404 ] );
    $t0  = microtime( true );
    $wav = mbp_tel_probe_wav( (int) $req->get_param( 'n' ), (int) $req->get_param( 's' ) ?: MBP_TEL_PROBE_CLIP_SECONDS );
    mbp_tel_probe_log( 'tone_fetched', [ 'n' => (int) $req->get_param( 'n' ), 'gen_ms' => (int) round( ( microtime( true ) - $t0 ) * 1000 ) ] );
    nocache_headers();
    header( 'Content-Type: audio/wav' );
    header( 'Content-Length: ' . strlen( $wav ) );
    echo $wav;
    exit;
}

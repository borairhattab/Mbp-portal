<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   SESSION-HANTERING  (WordPress transients)
   ============================================================= */

define( 'MBP_SESSION_COOKIE',  'mbp_session' );
define( 'MBP_SESSION_TTL',     8 * HOUR_IN_SECONDS );
define( 'MBP_REMEMBER_TTL',    30 * DAY_IN_SECONDS );

function mbp_portal_create_session( int $user_id, bool $remember = false ): string {
    $token = bin2hex( random_bytes( 32 ) ); // 64 hex chars
    $ttl   = $remember ? MBP_REMEMBER_TTL : MBP_SESSION_TTL;
    set_transient( 'mbp_sess_' . hash( 'sha256', $token ), [
        'user_id'    => $user_id,
        'created_at' => time(),
        'remember'   => $remember,
    ], $ttl );
    return $token;
}

function mbp_portal_get_session_user( string $token ): ?int {
    $data = get_transient( 'mbp_sess_' . hash( 'sha256', $token ) );
    return ( $data && isset( $data['user_id'] ) ) ? (int) $data['user_id'] : null;
}

function mbp_portal_destroy_session( string $token ): void {
    delete_transient( 'mbp_sess_' . hash( 'sha256', $token ) );
}

function mbp_portal_set_cookie( string $token, bool $remember = false ): void {
    $ttl    = $remember ? time() + MBP_REMEMBER_TTL : 0;
    $domain = '.' . parse_url( home_url(), PHP_URL_HOST );
    $secure = is_ssl();
    setcookie( MBP_SESSION_COOKIE, $token, [
        'expires'  => $ttl,
        'path'     => '/',
        'domain'   => $domain,
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ] );
}

function mbp_portal_clear_cookie(): void {
    $domain = '.' . parse_url( home_url(), PHP_URL_HOST );
    setcookie( MBP_SESSION_COOKIE, '', [
        'expires'  => time() - HOUR_IN_SECONDS,
        'path'     => '/',
        'domain'   => $domain,
        'secure'   => is_ssl(),
        'httponly' => true,
        'samesite' => 'Lax',
    ] );
}

function mbp_portal_get_token_from_request(): ?string {
    return $_COOKIE[ MBP_SESSION_COOKIE ] ?? null;
}

function mbp_portal_get_current_user(): ?array {
    $token = mbp_portal_get_token_from_request();
    if ( ! $token ) return null;
    $user_id = mbp_portal_get_session_user( $token );
    if ( ! $user_id ) return null;
    return mbp_portal_get_user_by_id( $user_id );
}

/* =============================================================
   PERMISSION CALLBACKS  (för register_rest_route)
   ============================================================= */

function mbp_portal_auth_required( WP_REST_Request $request ): bool|WP_Error {
    $user = mbp_portal_get_current_user();
    if ( ! $user ) {
        return new WP_Error( 'mbp_unauthorized', 'Inte inloggad.', [ 'status' => 401 ] );
    }
    if ( $user['status'] !== 'active' ) {
        return new WP_Error( 'mbp_inactive', 'Kontot är inaktivt.', [ 'status' => 403 ] );
    }
    return true;
}

function mbp_portal_agare_required( WP_REST_Request $request ): bool|WP_Error {
    $result = mbp_portal_auth_required( $request );
    if ( is_wp_error( $result ) ) return $result;
    $user = mbp_portal_get_current_user();
    if ( $user['role'] !== 'agare' ) {
        return new WP_Error( 'mbp_forbidden', 'Endast ägare har åtkomst.', [ 'status' => 403 ] );
    }
    return true;
}

/* =============================================================
   RATE LIMITING  (inloggningsförsök per IP)
   ============================================================= */

define( 'MBP_LOGIN_MAX_ATTEMPTS', 5 );
define( 'MBP_LOGIN_LOCKOUT',      15 * MINUTE_IN_SECONDS );

function mbp_portal_login_key( string $ip ): string {
    return 'mbp_login_' . md5( $ip );
}

function mbp_portal_check_rate_limit( string $ip ): bool {
    $attempts = (int) get_transient( mbp_portal_login_key( $ip ) );
    return $attempts < MBP_LOGIN_MAX_ATTEMPTS;
}

function mbp_portal_record_failed_login( string $ip ): void {
    $key      = mbp_portal_login_key( $ip );
    $attempts = (int) get_transient( $key );
    set_transient( $key, $attempts + 1, MBP_LOGIN_LOCKOUT );
}

function mbp_portal_clear_rate_limit( string $ip ): void {
    delete_transient( mbp_portal_login_key( $ip ) );
}

/* =============================================================
   TOTP  (RFC 6238, ren PHP utan Composer)
   ============================================================= */

function mbp_totp_base32_decode( string $base32 ): string {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $base32   = strtoupper( preg_replace( '/[^A-Z2-7]/', '', $base32 ) );
    $bits     = '';
    foreach ( str_split( $base32 ) as $char ) {
        $pos   = strpos( $alphabet, $char );
        if ( $pos === false ) continue;
        $bits .= str_pad( decbin( $pos ), 5, '0', STR_PAD_LEFT );
    }
    $bytes = '';
    foreach ( array_chunk( str_split( $bits ), 8 ) as $chunk ) {
        if ( count( $chunk ) === 8 ) {
            $bytes .= chr( bindec( implode( '', $chunk ) ) );
        }
    }
    return $bytes;
}

function mbp_totp_base32_encode( string $bytes ): string {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits     = '';
    foreach ( str_split( $bytes ) as $byte ) {
        $bits .= str_pad( decbin( ord( $byte ) ), 8, '0', STR_PAD_LEFT );
    }
    $result = '';
    foreach ( array_chunk( str_split( $bits . str_repeat( '0', ( 5 - strlen( $bits ) % 5 ) % 5 ) ), 5 ) as $chunk ) {
        $result .= $alphabet[ bindec( implode( '', $chunk ) ) ];
    }
    return $result;
}

function mbp_totp_generate_secret(): string {
    return mbp_totp_base32_encode( random_bytes( 20 ) );
}

function mbp_totp_verify( string $secret, string $code, int $window = 1 ): bool {
    $key  = mbp_totp_base32_decode( $secret );
    $time = (int) floor( time() / 30 );
    for ( $i = -$window; $i <= $window; $i++ ) {
        $t      = $time + $i;
        $msg    = pack( 'N*', 0 ) . pack( 'N*', $t );
        $hash   = hash_hmac( 'sha1', $msg, $key, true );
        $offset = ord( $hash[19] ) & 0xf;
        $otp    = ( unpack( 'N', substr( $hash, $offset, 4 ) )[1] & 0x7fffffff ) % 1000000;
        if ( str_pad( (string) $otp, 6, '0', STR_PAD_LEFT ) === (string) $code ) {
            return true;
        }
    }
    return false;
}

function mbp_totp_get_uri( string $secret, string $email ): string {
    return sprintf(
        'otpauth://totp/%s?secret=%s&issuer=%s&algorithm=SHA1&digits=6&period=30',
        rawurlencode( 'Mina Blodprover:' . $email ),
        $secret,
        rawurlencode( 'Mina Blodprover' )
    );
}

/* =============================================================
   HELPERS
   ============================================================= */

function mbp_portal_get_client_ip(): string {
    foreach ( [ 'HTTP_X_FORWARDED_FOR', 'HTTP_CLIENT_IP', 'REMOTE_ADDR' ] as $key ) {
        if ( ! empty( $_SERVER[ $key ] ) ) {
            $ip = trim( explode( ',', $_SERVER[ $key ] )[0] );
            if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) return $ip;
        }
    }
    return 'okänd';
}

function mbp_portal_sanitize_user( array $user ): array {
    unset( $user['password_hash'], $user['totp_secret'], $user['totp_pending'], $user['invite_token'] );
    $user['twofa'] = ! empty( $user['totp_enrolled_at'] );
    // $wpdb->get_results() ger alla kolumner som strängar – frontenden jämför
    // user.id (number) mot order.assignee (number), så en sträng-id gör att
    // "Ansvarig läkare"-valet aldrig visas som valt trots att det sparats.
    if ( array_key_exists( 'id', $user ) ) {
        $user['id'] = (int) $user['id'];
    }
    if ( array_key_exists( 'invited_by', $user ) ) {
        $user['invited_by'] = ( $user['invited_by'] === null || $user['invited_by'] === '' )
            ? null : (int) $user['invited_by'];
    }
    return $user;
}

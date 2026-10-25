<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function mbp_portal_register_auth_routes(): void {
    $ns = 'mbp/v1';

    register_rest_route( $ns, '/auth/login', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_login',
        'permission_callback' => '__return_true',
    ] );

    register_rest_route( $ns, '/auth/totp', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_verify_totp',
        'permission_callback' => '__return_true',
    ] );

    register_rest_route( $ns, '/auth/logout', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_logout',
        'permission_callback' => '__return_true',
    ] );

    register_rest_route( $ns, '/auth/me', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_me',
        'permission_callback' => 'mbp_portal_auth_required',
    ] );

    // Inbjudningslänk – sätt lösenord + aktivera konto
    register_rest_route( $ns, '/auth/accept-invite', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_accept_invite',
        'permission_callback' => '__return_true',
    ] );

    // TOTP-enrolment (inloggad användare, eget konto)
    register_rest_route( $ns, '/auth/totp-setup', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_totp_setup_init',
        'permission_callback' => 'mbp_portal_auth_required',
    ] );

    register_rest_route( $ns, '/auth/totp-setup/confirm', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_totp_setup_confirm',
        'permission_callback' => 'mbp_portal_auth_required',
    ] );

    register_rest_route( $ns, '/auth/change-password', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_change_password',
        'permission_callback' => 'mbp_portal_auth_required',
    ] );
}

/* ---------- Handlers ---------- */

function mbp_portal_login( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $ip = mbp_portal_get_client_ip();

    if ( ! mbp_portal_check_rate_limit( $ip ) ) {
        return new WP_Error( 'mbp_rate_limited', 'För många inloggningsförsök. Försök igen om 15 minuter.', [ 'status' => 429 ] );
    }

    $email    = sanitize_email( $req->get_param( 'email' ) ?? '' );
    $password = $req->get_param( 'password' ) ?? '';

    if ( ! $email || ! $password ) {
        return new WP_Error( 'mbp_bad_request', 'E-post och lösenord krävs.', [ 'status' => 400 ] );
    }

    $user = mbp_portal_get_user_by_email( $email );

    if ( ! $user || ! password_verify( $password, $user['password_hash'] ) ) {
        mbp_portal_record_failed_login( $ip );
        return new WP_Error( 'mbp_invalid_credentials', 'Fel e-post eller lösenord.', [ 'status' => 401 ] );
    }

    if ( $user['status'] === 'inactive' ) {
        return new WP_Error( 'mbp_inactive', 'Kontot är inaktiverat.', [ 'status' => 403 ] );
    }

    mbp_portal_clear_rate_limit( $ip );

    // Konto inbjudet men ej aktiverat (ska gå via accept-invite)
    if ( $user['status'] === 'invited' ) {
        return new WP_Error( 'mbp_not_activated', 'Kontot är inte aktiverat. Kontrollera din inbjudningslänk.', [ 'status' => 403 ] );
    }

    // Steg 1 klart – spara user_id i kortlivad transient och begär TOTP
    $step_token = bin2hex( random_bytes( 16 ) );
    set_transient( 'mbp_login_step_' . $step_token, $user['id'], 5 * MINUTE_IN_SECONDS );

    return rest_ensure_response( [
        'step'       => 'totp',
        'step_token' => $step_token,
        'email'      => $user['email'],
    ] );
}

function mbp_portal_verify_totp( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $step_token = sanitize_text_field( $req->get_param( 'step_token' ) ?? '' );
    $code       = sanitize_text_field( $req->get_param( 'code' ) ?? '' );
    $remember   = (bool) $req->get_param( 'remember' );

    if ( ! $step_token || ! $code ) {
        return new WP_Error( 'mbp_bad_request', 'Saknar step_token eller kod.', [ 'status' => 400 ] );
    }

    $user_id = get_transient( 'mbp_login_step_' . $step_token );
    if ( ! $user_id ) {
        return new WP_Error( 'mbp_invalid_step', 'Ogiltig eller utgången session. Börja om.', [ 'status' => 401 ] );
    }

    $user = mbp_portal_get_user_by_id( (int) $user_id );
    if ( ! $user ) {
        return new WP_Error( 'mbp_not_found', 'Användaren hittades inte.', [ 'status' => 404 ] );
    }

    // Användare utan 2FA (t.ex. direkt efter inbjudan) – tillåt inloggning men markera att 2FA saknas
    $totp_ok = true;
    if ( $user['totp_secret'] && $user['totp_enrolled_at'] ) {
        $totp_ok = mbp_totp_verify( $user['totp_secret'], $code );
    }

    if ( ! $totp_ok ) {
        return new WP_Error( 'mbp_bad_totp', 'Felaktig kod. Försök igen.', [ 'status' => 401 ] );
    }

    delete_transient( 'mbp_login_step_' . $step_token );

    // Uppdatera last_active
    mbp_portal_update_user( (int) $user_id, [ 'last_active_at' => current_time( 'mysql' ) ] );

    $token = mbp_portal_create_session( (int) $user_id, $remember );
    mbp_portal_set_cookie( $token, $remember );

    return rest_ensure_response( [
        'user'       => mbp_portal_sanitize_user( $user ),
        'totp_setup' => empty( $user['totp_enrolled_at'] ),
    ] );
}

function mbp_portal_logout( WP_REST_Request $req ): WP_REST_Response {
    $token = mbp_portal_get_token_from_request();
    if ( $token ) {
        mbp_portal_destroy_session( $token );
    }
    mbp_portal_clear_cookie();
    return rest_ensure_response( [ 'ok' => true ] );
}

function mbp_portal_me( WP_REST_Request $req ): WP_REST_Response {
    $user = mbp_portal_get_current_user();
    mbp_portal_update_user( (int) $user['id'], [ 'last_active_at' => current_time( 'mysql' ) ] );
    return rest_ensure_response( mbp_portal_sanitize_user( $user ) );
}

function mbp_portal_accept_invite( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $invite_token = sanitize_text_field( $req->get_param( 'invite_token' ) ?? '' );
    $password     = $req->get_param( 'password' ) ?? '';

    if ( ! $invite_token || strlen( $password ) < 8 ) {
        return new WP_Error( 'mbp_bad_request', 'Ogiltig token eller för kort lösenord (min 8 tecken).', [ 'status' => 400 ] );
    }

    global $wpdb;
    $user = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}mbp_portal_users WHERE invite_token = %s AND status = 'invited'",
            $invite_token
        ),
        ARRAY_A
    );

    if ( ! $user ) {
        return new WP_Error( 'mbp_invalid_token', 'Ogiltig eller redan använd inbjudningslänk.', [ 'status' => 404 ] );
    }

    mbp_portal_update_user( (int) $user['id'], [
        'password'     => $password,
        'status'       => 'active',
        'invite_token' => null,
    ] );

    return rest_ensure_response( [ 'ok' => true, 'email' => $user['email'] ] );
}

function mbp_portal_totp_setup_init( WP_REST_Request $req ): WP_REST_Response {
    $user   = mbp_portal_get_current_user();
    $secret = mbp_totp_generate_secret();

    // Lagra som pending tills bekräftad
    mbp_portal_update_user( (int) $user['id'], [ 'totp_pending' => $secret ] );

    return rest_ensure_response( [
        'secret' => $secret,
        'uri'    => mbp_totp_get_uri( $secret, $user['email'] ),
    ] );
}

function mbp_portal_totp_setup_confirm( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $user = mbp_portal_get_current_user();
    $code = sanitize_text_field( $req->get_param( 'code' ) ?? '' );

    $fresh = mbp_portal_get_user_by_id( (int) $user['id'] );
    if ( ! $fresh || ! $fresh['totp_pending'] ) {
        return new WP_Error( 'mbp_no_pending', 'Ingen pågående 2FA-konfiguration. Starta om.', [ 'status' => 400 ] );
    }

    if ( ! mbp_totp_verify( $fresh['totp_pending'], $code ) ) {
        return new WP_Error( 'mbp_bad_totp', 'Felaktig kod. Prova igen.', [ 'status' => 401 ] );
    }

    mbp_portal_update_user( (int) $user['id'], [
        'totp_secret'     => $fresh['totp_pending'],
        'totp_enrolled_at'=> current_time( 'mysql' ),
        'totp_pending'    => null,
    ] );

    return rest_ensure_response( [ 'ok' => true ] );
}

function mbp_portal_change_password( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $user        = mbp_portal_get_current_user();
    $current     = $req->get_param( 'current_password' ) ?? '';
    $new_password= $req->get_param( 'new_password' ) ?? '';

    $fresh = mbp_portal_get_user_by_id( (int) $user['id'] );
    if ( ! password_verify( $current, $fresh['password_hash'] ) ) {
        return new WP_Error( 'mbp_bad_password', 'Nuvarande lösenord är fel.', [ 'status' => 401 ] );
    }
    if ( strlen( $new_password ) < 8 ) {
        return new WP_Error( 'mbp_weak_password', 'Nytt lösenord måste vara minst 8 tecken.', [ 'status' => 400 ] );
    }

    mbp_portal_update_user( (int) $user['id'], [ 'password' => $new_password ] );

    return rest_ensure_response( [ 'ok' => true ] );
}

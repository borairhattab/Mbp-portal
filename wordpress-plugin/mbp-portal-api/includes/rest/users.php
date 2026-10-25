<?php
if ( ! defined( 'ABSPATH' ) ) exit;

function mbp_portal_register_user_routes(): void {
    $ns    = 'mbp/v1';
    $auth  = 'mbp_portal_auth_required';
    $owner = 'mbp_portal_agare_required';

    register_rest_route( $ns, '/users', [
        'methods'             => 'GET',
        'callback'            => 'mbp_portal_list_users',
        'permission_callback' => $owner,
    ] );

    register_rest_route( $ns, '/users/invite', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_invite_user',
        'permission_callback' => $owner,
    ] );

    register_rest_route( $ns, '/users/(?P<id>\d+)', [
        'methods'             => 'PATCH',
        'callback'            => 'mbp_portal_update_user_endpoint',
        'permission_callback' => $owner,
    ] );

    register_rest_route( $ns, '/users/(?P<id>\d+)', [
        'methods'             => 'DELETE',
        'callback'            => 'mbp_portal_delete_user_endpoint',
        'permission_callback' => $owner,
    ] );

    register_rest_route( $ns, '/users/(?P<id>\d+)/reset-2fa', [
        'methods'             => 'POST',
        'callback'            => 'mbp_portal_reset_user_2fa',
        'permission_callback' => $owner,
    ] );
}

function mbp_portal_list_users( WP_REST_Request $req ): WP_REST_Response {
    $users = mbp_portal_get_all_users();
    return rest_ensure_response( array_map( 'mbp_portal_sanitize_user', $users ) );
}

function mbp_portal_invite_user( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $name  = sanitize_text_field( $req->get_param( 'name' ) ?? '' );
    $email = sanitize_email( $req->get_param( 'email' ) ?? '' );
    $role  = in_array( $req->get_param( 'role' ), [ 'agare', 'lakare' ], true )
             ? $req->get_param( 'role' ) : 'lakare';

    if ( ! $name || ! $email ) {
        return new WP_Error( 'mbp_bad_request', 'Namn och e-post krävs.', [ 'status' => 400 ] );
    }

    if ( mbp_portal_get_user_by_email( $email ) ) {
        return new WP_Error( 'mbp_duplicate', 'Det finns redan ett konto med den e-postadressen.', [ 'status' => 409 ] );
    }

    $operator     = mbp_portal_get_current_user();
    $invite_token = bin2hex( random_bytes( 24 ) );

    $new_id = mbp_portal_create_user( [
        'name'         => $name,
        'email'        => $email,
        'role'         => $role,
        'status'       => 'invited',
        'invited_by'   => $operator['id'],
        'invite_token' => $invite_token,
    ] );

    // Skicka inbjudningsmejl
    $portal_url   = MBP_PORTAL_ORIGIN . '/#/accept-invite?token=' . $invite_token;
    $subject      = 'Inbjudan till Mina Blodprover Orderportal';
    $message      = "Hej {$name},\n\nDu har blivit inbjuden till Mina Blodprover Orderportal.\n\n"
                  . "Klicka på länken nedan för att aktivera ditt konto och sätta ett lösenord:\n"
                  . $portal_url . "\n\n"
                  . "Länken gäller i 7 dagar.\n\nMina Blodprover";
    $headers      = [ 'From: ' . get_bloginfo( 'name' ) . ' <' . get_option( 'admin_email' ) . '>' ];

    wp_mail( $email, $subject, $message, $headers );

    $user = mbp_portal_get_user_by_id( $new_id );
    return rest_ensure_response( mbp_portal_sanitize_user( $user ) );
}

function mbp_portal_update_user_endpoint( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $target_id = (int) $req['id'];
    $operator  = mbp_portal_get_current_user();

    // Titel (visningstext, t.ex. "Specialistläkare") får ändras på sig själv; roll och status inte.
    if ( $target_id === (int) $operator['id'] && ( $req->get_param( 'role' ) !== null || $req->get_param( 'status' ) !== null ) ) {
        return new WP_Error( 'mbp_self_modify', 'Du kan inte ändra din egen roll eller status här. Använd Säkerhet & 2FA.', [ 'status' => 400 ] );
    }

    $user = mbp_portal_get_user_by_id( $target_id );
    if ( ! $user ) {
        return new WP_Error( 'mbp_not_found', 'Användaren hittades inte.', [ 'status' => 404 ] );
    }

    $patch = [];

    if ( $req->get_param( 'title' ) !== null ) {
        $title = trim( sanitize_text_field( (string) $req->get_param( 'title' ) ) );
        if ( mb_strlen( $title ) > 100 ) {
            return new WP_Error( 'mbp_bad_request', 'Titeln är för lång (max 100 tecken).', [ 'status' => 400 ] );
        }
        $patch['title'] = $title;
    }

    if ( $req->get_param( 'role' ) !== null ) {
        $role = $req->get_param( 'role' );
        if ( ! in_array( $role, [ 'agare', 'lakare' ], true ) ) {
            return new WP_Error( 'mbp_bad_request', 'Ogiltig roll.', [ 'status' => 400 ] );
        }
        $patch['role'] = $role;
    }

    if ( $req->get_param( 'status' ) !== null ) {
        $status = $req->get_param( 'status' );
        if ( ! in_array( $status, [ 'active', 'inactive' ], true ) ) {
            return new WP_Error( 'mbp_bad_request', 'Ogiltigt status.', [ 'status' => 400 ] );
        }
        $patch['status'] = $status;
    }

    if ( ! empty( $patch ) ) {
        mbp_portal_update_user( $target_id, $patch );
    }

    return rest_ensure_response( mbp_portal_sanitize_user( mbp_portal_get_user_by_id( $target_id ) ) );
}

function mbp_portal_delete_user_endpoint( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $target_id = (int) $req['id'];
    $operator  = mbp_portal_get_current_user();

    if ( $target_id === (int) $operator['id'] ) {
        return new WP_Error( 'mbp_self_delete', 'Du kan inte ta bort ditt eget konto.', [ 'status' => 400 ] );
    }

    if ( ! mbp_portal_get_user_by_id( $target_id ) ) {
        return new WP_Error( 'mbp_not_found', 'Användaren hittades inte.', [ 'status' => 404 ] );
    }

    mbp_portal_delete_user( $target_id );
    return rest_ensure_response( [ 'ok' => true ] );
}

function mbp_portal_reset_user_2fa( WP_REST_Request $req ): WP_REST_Response|WP_Error {
    $target_id = (int) $req['id'];
    $user      = mbp_portal_get_user_by_id( $target_id );

    if ( ! $user ) {
        return new WP_Error( 'mbp_not_found', 'Användaren hittades inte.', [ 'status' => 404 ] );
    }

    mbp_portal_update_user( $target_id, [
        'totp_secret'      => null,
        'totp_enrolled_at' => null,
        'totp_pending'     => null,
    ] );

    return rest_ensure_response( [ 'ok' => true ] );
}

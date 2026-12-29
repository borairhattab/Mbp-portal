<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   KLINIKPORTALEN: REST-rutter (se includes/clinic.php)
   /clinic/*   klinikens egen yta (egen cookie, klinik-id alltid från inloggningen)
   /clinics/*  personalens hantering av kliniker, kit och användare (personalens inloggning)
   ============================================================= */

function mbp_portal_register_clinic_routes(): void {
    $ns = 'mbp/v1';
    $r = function ( string $route, string $method, string $cb, string $perm ) use ( $ns ) {
        register_rest_route( $ns, $route, [ 'methods' => $method, 'callback' => $cb, 'permission_callback' => $perm ] );
    };
    // Klinikens yta
    $r( '/clinic/login',                          'POST', 'mbp_clinic_route_login',          '__return_true' );
    $r( '/clinic/verify',                         'POST', 'mbp_clinic_route_verify',         '__return_true' );
    $r( '/clinic/logout',                         'POST', 'mbp_clinic_route_logout',         '__return_true' );
    $r( '/clinic/me',                             'GET',  'mbp_clinic_route_me',             'mbp_clinic_session_required' );
    $r( '/clinic/staff-clinics',                  'GET',  'mbp_clinic_route_staff_clinics',  'mbp_portal_agare_required' );
    $r( '/clinic/staff-login',                    'POST', 'mbp_clinic_route_staff_login',    'mbp_portal_agare_required' );
    $r( '/clinic/change-password',                'POST', 'mbp_clinic_route_change_password', 'mbp_clinic_session_required' );
    $r( '/clinic/totp-setup',                     'GET',  'mbp_clinic_route_totp_setup',     'mbp_clinic_auth_required' );
    $r( '/clinic/totp-setup/confirm',             'POST', 'mbp_clinic_route_totp_confirm',   'mbp_clinic_auth_required' );
    $r( '/clinic/patients',                       'GET',  'mbp_clinic_route_patients',       'mbp_clinic_auth_required' );
    $r( '/clinic/patients/(?P<id>\d+)',           'GET',  'mbp_clinic_route_patient',        'mbp_clinic_auth_required' );
    $r( '/clinic/patients/(?P<id>\d+)/booking',   'POST', 'mbp_clinic_route_booking',        'mbp_clinic_auth_required' );
    $r( '/clinic/patients/(?P<id>\d+)/pnr',       'POST', 'mbp_clinic_route_pnr',            'mbp_clinic_auth_required' );
    $r( '/clinic/patients/(?P<id>\d+)/hd-send',   'POST', 'mbp_clinic_route_hd_send',        'mbp_clinic_auth_required' );
    $r( '/clinic/patients/(?P<id>\d+)/sample',    'POST', 'mbp_clinic_route_sample',         'mbp_clinic_auth_required' );
    $r( '/clinic/patients/(?P<id>\d+)/prekit',    'POST', 'mbp_clinic_route_prekit',         'mbp_clinic_auth_required' );
    $r( '/clinic/patients/(?P<id>\d+)/undo',      'POST', 'mbp_clinic_route_undo',           'mbp_clinic_auth_required' );
    $r( '/clinic/kits',                           'GET',  'mbp_clinic_route_kits',           'mbp_clinic_auth_required' );
    $r( '/clinic/report',                         'GET',  'mbp_clinic_route_report',         'mbp_clinic_auth_required' );
    // Personalen
    $r( '/clinics',                               'GET',  'mbp_clinic_staff_list',           'mbp_portal_auth_required' );
    $r( '/clinics',                               'POST', 'mbp_clinic_staff_create',         'mbp_portal_agare_required' );
    $r( '/clinics/(?P<id>\d+)',                    'POST', 'mbp_clinic_staff_update',         'mbp_portal_agare_required' );
    $r( '/clinics/(?P<id>\d+)/active',             'POST', 'mbp_clinic_staff_active',         'mbp_portal_agare_required' );
    $r( '/clinics/(?P<id>\d+)/delete',             'POST', 'mbp_clinic_staff_delete',         'mbp_portal_agare_required' );
    $r( '/clinic-users/(?P<id>\d+)/delete',        'POST', 'mbp_clinic_staff_user_delete',    'mbp_portal_agare_required' );
    $r( '/clinics/(?P<id>\d+)/kits',              'POST', 'mbp_clinic_staff_kits_add',       'mbp_portal_auth_required' );
    $r( '/clinics/(?P<id>\d+)/kits/recall',       'POST', 'mbp_clinic_staff_kit_recall',     'mbp_portal_auth_required' );
    $r( '/clinics/(?P<id>\d+)/audit',             'GET',  'mbp_clinic_staff_audit',          'mbp_portal_auth_required' );
    $r( '/clinics/(?P<id>\d+)/report',            'GET',  'mbp_clinic_staff_report',         'mbp_portal_auth_required' );
    $r( '/clinics/(?P<id>\d+)/users',             'POST', 'mbp_clinic_staff_user_create',    'mbp_portal_agare_required' );
    $r( '/clinic-users/(?P<id>\d+)/reset-password', 'POST', 'mbp_clinic_staff_user_reset',   'mbp_portal_agare_required' );
    $r( '/clinic-users/(?P<id>\d+)/status',       'POST', 'mbp_clinic_staff_user_status',    'mbp_portal_agare_required' );
    $r( '/clinic-users/(?P<id>\d+)/mobile',          'POST', 'mbp_clinic_staff_user_mobile',   'mbp_portal_agare_required' );
    $r( '/clinic-users/(?P<id>\d+)/title',           'POST', 'mbp_clinic_staff_user_title',    'mbp_portal_agare_required' );
    $r( '/orders/(?P<id>\d+)/clinic',             'POST', 'mbp_clinic_staff_order_clinic',   'mbp_portal_auth_required' );
    $r( '/orders/(?P<id>\d+)/clinic-booking',     'POST', 'mbp_clinic_staff_order_booking',  'mbp_portal_auth_required' );
}

function mbp_clinic_err( string $code, string $msg, int $status = 400 ): WP_Error {
    return new WP_Error( $code, $msg, [ 'status' => $status ] );
}

/* =============================================================
   INLOGGNING: användarnamn + lösenord + SMS-kod eller authenticator
   ============================================================= */

function mbp_clinic_otp_hash( string $code ): string {
    return hash_hmac( 'sha256', $code, wp_salt( 'auth' ) );
}

function mbp_clinic_me_payload( array $user ): array {
    $clinic = mbp_clinic_get( (int) $user['clinic_id'] );
    return [
        'name'         => $user['name'],
        'staff'        => ! empty( $user['staff_id'] ),
        'title'        => (string) ( $user['title'] ?? '' ),
        'username'     => $user['username'],
        'clinic'       => [ 'id' => (int) $user['clinic_id'], 'name' => $clinic ? $clinic['name'] : '' ],
        'mustChange'   => (bool) (int) $user['must_change'],
        'totpEnrolled' => ! empty( $user['totp_enrolled_at'] ),
        'hasMobile'    => $user['mobile'] !== '',
    ];
}

function mbp_clinic_route_login( WP_REST_Request $req ) {
    $ip     = mbp_portal_get_client_ip();
    $ipkey  = 'mbp_clinic_ip_' . md5( $ip );
    $ipfail = (int) get_transient( $ipkey );
    if ( $ipfail >= 20 ) return mbp_clinic_err( 'mbp_clinic_rate', 'För många försök. Vänta en stund och försök igen.', 429 );

    $username = strtolower( trim( (string) $req->get_param( 'username' ) ) );
    $password = (string) $req->get_param( 'password' );
    $method   = (string) $req->get_param( 'method' );
    if ( $username === '' || $password === '' || ! in_array( $method, [ 'sms', 'app' ], true ) ) {
        return mbp_clinic_err( 'mbp_clinic_bad_request', 'Fyll i användarnamn, lösenord och välj hur du vill bekräfta.' );
    }

    $user = mbp_clinic_user_by_username( $username );
    $bad  = function () use ( $ipkey, $ipfail ) {
        set_transient( $ipkey, $ipfail + 1, 15 * MINUTE_IN_SECONDS );
        return mbp_clinic_err( 'mbp_clinic_invalid', 'Fel användarnamn eller lösenord.', 401 );
    };
    if ( ! $user ) { password_verify( $password, '$2y$10$' . str_repeat( '.', 53 ) ); return $bad(); } // (kontrollen kör full bcrypt så att svarstiden inte avslöjar om användaren finns)

    if ( $user['locked_until'] && strtotime( $user['locked_until'] ) > current_time( 'timestamp' ) ) {
        return mbp_clinic_err( 'mbp_clinic_locked', 'Kontot är låst en stund efter för många försök. Försök igen om en kvart.', 429 );
    }
    if ( ! password_verify( $password, $user['password_hash'] ) ) {
        $fails = (int) $user['failed_attempts'] + 1;
        if ( $fails >= MBP_CLINIC_MAX_FAILS ) {
            mbp_clinic_user_update( (int) $user['id'], [ 'failed_attempts' => 0, 'locked_until' => date( 'Y-m-d H:i:s', current_time( 'timestamp' ) + MBP_CLINIC_LOCK_SECONDS ) ] );
        } else {
            mbp_clinic_user_update( (int) $user['id'], [ 'failed_attempts' => $fails ] );
        }
        mbp_clinic_audit( $user, 'LOGIN_FAILED', null, 'fel lösenord' );
        return $bad();
    }
    $clinic = mbp_clinic_get( (int) $user['clinic_id'] );
    if ( $user['status'] !== 'active' || ! $clinic || ! (int) $clinic['active'] ) return $bad();
    mbp_clinic_user_update( (int) $user['id'], [ 'failed_attempts' => 0, 'locked_until' => null ] );

    $step = [ 'user_id' => (int) $user['id'], 'method' => $method, 'attempts' => 0 ];
    if ( $method === 'app' ) {
        if ( empty( $user['totp_enrolled_at'] ) || empty( $user['totp_secret'] ) ) {
            return mbp_clinic_err( 'mbp_clinic_no_totp', 'Authenticator är inte aktiverad för ditt konto. Välj SMS-kod.' );
        }
    } else {
        $mobile = (string) $user['mobile'];
        if ( $mobile === '' ) return mbp_clinic_err( 'mbp_clinic_no_mobile', 'Ditt konto har inget mobilnummer. Kontakta Nipt Online.' );
        $skey  = 'mbp_clinic_smscount_' . (int) $user['id'];
        $count = (int) get_transient( $skey );
        if ( $count >= 5 ) return mbp_clinic_err( 'mbp_clinic_sms_rate', 'För många SMS-koder den senaste timmen. Använd authenticator eller vänta en stund.', 429 );
        $code = str_pad( (string) random_int( 0, 999999 ), 6, '0', STR_PAD_LEFT );
        $sent = mbp_clinic_send_sms( $mobile, 'Din kod till Nipt Onlines klinikportal: ' . $code . '. Den gäller i 10 minuter.', null, false );
        if ( is_wp_error( $sent ) ) return mbp_clinic_err( 'mbp_clinic_sms_failed', 'Kunde inte skicka SMS just nu. Försök igen eller använd authenticator.', 502 );
        set_transient( $skey, $count + 1, HOUR_IN_SECONDS );
        $step['code_hash'] = mbp_clinic_otp_hash( $code );
    }

    $token = bin2hex( random_bytes( 16 ) );
    set_transient( 'mbp_clinic_step_' . $token, $step, MBP_CLINIC_OTP_TTL );
    return rest_ensure_response( [
        'stepToken' => $token, 'method' => $method,
        'mobileMasked' => $method === 'sms' ? mbp_clinic_mask_mobile( (string) $user['mobile'] ) : null,
    ] );
}

function mbp_clinic_route_verify( WP_REST_Request $req ) {
    $token = preg_replace( '/[^a-f0-9]/', '', (string) $req->get_param( 'stepToken' ) );
    $code  = preg_replace( '/\D/', '', (string) $req->get_param( 'code' ) );
    $step  = $token !== '' ? get_transient( 'mbp_clinic_step_' . $token ) : false;
    if ( ! is_array( $step ) ) return mbp_clinic_err( 'mbp_clinic_step', 'Inloggningen har gått ut. Börja om.', 401 );

    if ( (int) $step['attempts'] >= 5 ) {
        delete_transient( 'mbp_clinic_step_' . $token );
        return mbp_clinic_err( 'mbp_clinic_step', 'För många felaktiga koder. Börja om.', 429 );
    }
    $user = mbp_clinic_user_get( (int) $step['user_id'] );
    if ( ! $user || $user['status'] !== 'active' ) return mbp_clinic_err( 'mbp_clinic_step', 'Inloggningen har gått ut. Börja om.', 401 );

    $ok = false;
    if ( strlen( $code ) === 6 ) {
        $ok = $step['method'] === 'app'
            ? mbp_totp_verify( (string) $user['totp_secret'], $code )
            : hash_equals( (string) ( $step['code_hash'] ?? '' ), mbp_clinic_otp_hash( $code ) );
    }
    if ( ! $ok ) {
        $step['attempts'] = (int) $step['attempts'] + 1;
        set_transient( 'mbp_clinic_step_' . $token, $step, MBP_CLINIC_OTP_TTL );
        mbp_clinic_audit( $user, 'LOGIN_FAILED', null, 'fel kod (' . $step['method'] . ')' );
        return mbp_clinic_err( 'mbp_clinic_bad_code', 'Felaktig kod. Försök igen.', 401 );
    }
    delete_transient( 'mbp_clinic_step_' . $token );
    mbp_clinic_user_update( (int) $user['id'], [ 'last_login_at' => current_time( 'mysql' ) ] );
    mbp_clinic_set_cookie( mbp_clinic_create_session( (int) $user['id'] ) );
    mbp_clinic_audit( $user, 'LOGIN', null, $step['method'] === 'app' ? 'authenticator' : 'sms' );
    return rest_ensure_response( mbp_clinic_me_payload( $user ) );
}

function mbp_clinic_route_logout( WP_REST_Request $req ) {
    $user  = mbp_clinic_current_user();
    $token = $_COOKIE[ MBP_CLINIC_SESSION_COOKIE ] ?? '';
    if ( is_string( $token ) && $token !== '' ) mbp_clinic_destroy_session( $token );
    mbp_clinic_clear_cookie();
    if ( $user ) mbp_clinic_audit( $user, 'LOGOUT' );
    return rest_ensure_response( [ 'ok' => true ] );
}

/** Klinikerna ägaren kan öppna klinikportalen för (kräver giltig personalsession som ägare). */
function mbp_clinic_route_staff_clinics( WP_REST_Request $req ) {
    $staff = mbp_portal_get_current_user();
    $out = [];
    foreach ( mbp_clinic_all() as $c ) if ( (int) $c['active'] ) $out[] = [ 'id' => (int) $c['id'], 'name' => $c['name'] ];
    return rest_ensure_response( [ 'name' => $staff['name'], 'clinics' => $out ] );
}

/** Ägare som redan är inloggad i personalportalen (med sin tvåstegsinloggning) går in i klinikportalen för vald klinik, utan eget klinikkonto. */
function mbp_clinic_route_staff_login( WP_REST_Request $req ) {
    $staff  = mbp_portal_get_current_user();
    $clinic = mbp_clinic_get( (int) $req->get_param( 'clinicId' ) );
    if ( ! $clinic || ! (int) $clinic['active'] ) return mbp_clinic_err( 'mbp_clinic_not_found', 'Kliniken finns inte.', 404 );
    mbp_clinic_set_cookie( mbp_clinic_create_staff_session( (int) $staff['id'], (int) $clinic['id'] ) );
    $user = mbp_clinic_staff_virtual_user( $staff, (int) $clinic['id'] );
    mbp_clinic_audit( $user, 'STAFF_LOGIN', null, $clinic['name'] );
    return rest_ensure_response( mbp_clinic_me_payload( $user ) );
}

function mbp_clinic_route_me( WP_REST_Request $req ) {
    return rest_ensure_response( mbp_clinic_me_payload( mbp_clinic_current_user() ) );
}

function mbp_clinic_route_change_password( WP_REST_Request $req ) {
    $user = mbp_clinic_current_user();
    if ( ! empty( $user['staff_id'] ) ) return mbp_clinic_err( 'mbp_clinic_staff', 'Personal byter lösenord i personalportalen.', 403 );
    $cur  = (string) $req->get_param( 'current' );
    $new  = (string) $req->get_param( 'new' );
    if ( ! password_verify( $cur, $user['password_hash'] ) ) return mbp_clinic_err( 'mbp_clinic_bad_password', 'Nuvarande lösenord stämmer inte.', 403 );
    if ( strlen( $new ) < 8 ) return mbp_clinic_err( 'mbp_clinic_weak', 'Lösenordet måste vara minst 8 tecken.' );
    if ( $new === $cur || strtolower( $new ) === $user['username'] ) return mbp_clinic_err( 'mbp_clinic_weak', 'Välj ett nytt lösenord som skiljer sig från det gamla.' );
    mbp_clinic_user_update( (int) $user['id'], [ 'password_hash' => password_hash( $new, PASSWORD_DEFAULT ), 'must_change' => 0 ] );
    mbp_clinic_audit( $user, 'PASSWORD_CHANGED' );
    return rest_ensure_response( [ 'ok' => true ] );
}

function mbp_clinic_route_totp_setup( WP_REST_Request $req ) {
    $user   = mbp_clinic_current_user();
    if ( ! empty( $user['staff_id'] ) ) return mbp_clinic_err( 'mbp_clinic_staff', 'Personal använder personalportalens inloggning.', 403 );
    $secret = mbp_totp_generate_secret();
    mbp_clinic_user_update( (int) $user['id'], [ 'totp_pending' => $secret ] );
    return rest_ensure_response( [ 'secret' => $secret, 'uri' => mbp_totp_get_uri( $secret, $user['username'] ) ] );
}

function mbp_clinic_route_totp_confirm( WP_REST_Request $req ) {
    $user = mbp_clinic_current_user();
    if ( ! empty( $user['staff_id'] ) ) return mbp_clinic_err( 'mbp_clinic_staff', 'Personal använder personalportalens inloggning.', 403 );
    $code = preg_replace( '/\D/', '', (string) $req->get_param( 'code' ) );
    if ( empty( $user['totp_pending'] ) || ! mbp_totp_verify( (string) $user['totp_pending'], $code ) ) {
        return mbp_clinic_err( 'mbp_clinic_bad_code', 'Felaktig kod. Försök igen.', 401 );
    }
    mbp_clinic_user_update( (int) $user['id'], [ 'totp_secret' => $user['totp_pending'], 'totp_pending' => null, 'totp_enrolled_at' => current_time( 'mysql' ) ] );
    mbp_clinic_audit( $user, 'TOTP_ENROLLED' );
    return rest_ensure_response( [ 'ok' => true ] );
}

/* =============================================================
   PATIENTER
   ============================================================= */

/** Väntande patienter: de med bokad tid först, i tidsordning; övriga därefter i ursprunglig ordning (nyast först). */
function mbp_clinic_sort_waiting( array $rows ): array {
    usort( $rows, function ( $a, $b ) {
        $x = (string) ( $a['bookedAt'] ?? '' ); $y = (string) ( $b['bookedAt'] ?? '' );
        if ( $x !== '' && $y !== '' ) return strcmp( $x, $y );
        if ( $x !== '' ) return -1;
        if ( $y !== '' ) return 1;
        return 0;   // usort är stabil från PHP 8.0: ursprungsordningen behålls
    } );
    return $rows;
}

function mbp_clinic_route_patients( WP_REST_Request $req ) {
    $user      = mbp_clinic_current_user();
    $clinic_id = (int) $user['clinic_id'];
    $seg       = $req->get_param( 'seg' ) === 'done' ? 'done' : 'wait';
    $q         = strtolower( trim( (string) $req->get_param( 'q' ) ) );
    $qd        = preg_replace( '/\D/', '', $q );

    $orders = wc_get_orders( [
        'type' => 'shop_order', 'status' => [ 'processing', 'completed', 'on-hold' ], 'limit' => 300,
        'orderby' => 'date', 'order' => 'DESC', 'meta_key' => '_mbp_clinic_id', 'meta_value' => (string) $clinic_id,
    ] );
    $rows = []; $n_wait = 0; $n_done = 0;
    foreach ( $orders as $o ) {
        if ( ! $o instanceof WC_Order || $o->get_meta( '_mbp_brand' ) !== 'niptonline' ) continue;
        $done = (string) $o->get_meta( '_mbp_clinic_sampled_at' ) !== '';
        $done ? $n_done++ : $n_wait++;
        if ( $done !== ( $seg === 'done' ) ) continue;
        $row = mbp_clinic_format_order( $o );
        if ( $q !== '' ) {
            $hit = str_contains( strtolower( $row['name'] ), $q ) || str_contains( strtolower( $row['orderNumber'] ), $q );
            if ( ! $hit && strlen( $qd ) >= 6 ) { $p = mbp_clinic_order_pnr( $o ); $hit = $p && str_contains( $p, $qd ); }
            if ( ! $hit ) continue;
        }
        $rows[] = $row;
    }
    if ( $seg === 'done' ) usort( $rows, fn( $a, $b ) => strcmp( (string) $b['sampledAt'], (string) $a['sampledAt'] ) );
    else $rows = mbp_clinic_sort_waiting( $rows );
    return rest_ensure_response( [ 'patients' => $rows, 'counts' => [ 'wait' => $n_wait, 'done' => $n_done ] ] );
}

function mbp_clinic_route_patient( WP_REST_Request $req ) {
    $user  = mbp_clinic_current_user();
    $order = mbp_clinic_get_order( (int) $req['id'], (int) $user['clinic_id'] );
    if ( ! $order ) return mbp_clinic_err( 'mbp_clinic_not_found', 'Patienten hittades inte.', 404 );
    // Loggar att personnumret visats, men inte varje tio sekunders uppdatering.
    $seen = 'mbp_clinic_seen_' . ( $user['id'] ?: 's' . (int) ( $user['staff_id'] ?? 0 ) ) . '_' . $order->get_id();
    if ( ! get_transient( $seen ) ) {
        set_transient( $seen, 1, 10 * MINUTE_IN_SECONDS );
        mbp_clinic_audit( $user, 'PATIENT_VIEW', $order->get_id() );
    }
    return rest_ensure_response( mbp_clinic_format_order( $order, true ) );
}

/* ---------- Hälsodeklarationen skickas till patienten (SMS och mejl) ---------- */

function mbp_clinic_route_hd_send( WP_REST_Request $req ) {
    $user  = mbp_clinic_current_user();
    $order = mbp_clinic_get_order( (int) $req['id'], (int) $user['clinic_id'] );
    if ( ! $order ) return mbp_clinic_err( 'mbp_clinic_not_found', 'Patienten hittades inte.', 404 );
    if ( mbp_clinic_order_hd_status( $order ) === 'submitted' ) return mbp_clinic_err( 'mbp_clinic_hd_done', 'Hälsodeklarationen är redan ifylld.', 409 );

    $rkey = 'mbp_clinic_hdsend_' . $order->get_id();
    $cnt  = (int) get_transient( $rkey );
    if ( $cnt >= 4 ) return mbp_clinic_err( 'mbp_clinic_rate', 'Länken har skickats flera gånger den senaste timmen. Vänta en stund.', 429 );

    $token   = bin2hex( random_bytes( 32 ) );
    $sent_at = current_time( 'mysql' );
    $order->update_meta_data( '_mbp_hd_token_hash', hash( 'sha256', $token ) );
    $order->update_meta_data( '_mbp_hd_token_expires', date( 'Y-m-d H:i:s', time() + MBP_HD_TOKEN_TTL ) );
    $order->update_meta_data( '_mbp_hd_status', 'sent' );
    $order->update_meta_data( '_mbp_hd_sent_at', $sent_at );
    $order->save();

    $link  = mbp_portal_patient_step_link( $order, 'halsodeklaration', $token );
    $first = $order->get_billing_first_name() ?: '';
    $no    = mbp_portal_order_market( $order ) === 'NO';
    $name  = mbp_tel_sms_first_name( $first );

    $mail_ok = false;
    $email   = $order->get_billing_email();
    if ( $email ) {
        $onum = esc_html( $order->get_order_number() );
        // Norska ordrar får den norska mallen 'hd_request' (market-texts.php) via mejlfunktionen.
        $intro = '<p>Hej ' . esc_html( $first ?: 'där' ) . ',</p><p>Inför din provtagning behöver du fylla i en kort hälsodeklaration på din personliga NIPT-sida (order #' . $onum . ').</p>';
        $btn = 'Till min NIPT-sida'; $outro = '<p>Hälsodeklarationen är första steget på sidan. Du använder samma länk genom hela undersökningen.</p>';
        $head = 'Hälsodeklaration väntar på dig';
        $mail_ok = (bool) mbp_portal_send_patient_mail( $order, $email, $head, $intro, $btn, $link, $outro, 'Hälsodeklaration – Mina Blodprover', 'Hälsodeklaration – Nipt Online', 'hd_request' );
    }

    $sms_ok = false;
    $to     = mbp_tel_order_phone( $order, true );
    if ( $to ) {
        $text = $no
            ? ( $name !== '' ? 'Hei ' . $name . '!' : 'Hei!' ) . "\nDu må fylle ut helseerklæringen før prøvetakingen. Følg lenken:\n" . $link . "\nVennlig hilsen\nNipt Online"
            : ( $name !== '' ? 'Hej ' . $name . '!' : 'Hej!' ) . "\nDu behöver fylla i hälsodeklarationen före provtagningen. Följ länken:\n" . $link . "\nVänliga hälsningar\nNipt Online";
        $sms_ok = mbp_clinic_send_sms( $to, $text, $order->get_id() ) === true;
    }

    if ( ! $mail_ok && ! $sms_ok ) return mbp_clinic_err( 'mbp_clinic_send_failed', 'Varken SMS eller mejl gick att skicka. Kontrollera patientens kontaktuppgifter.', 502 );

    set_transient( $rkey, $cnt + 1, HOUR_IN_SECONDS );
    $clinic = mbp_clinic_get( (int) $user['clinic_id'] );
    $order->add_order_note( sprintf( 'Hälsodeklaration skickad till patienten från %s (%s)%s%s.', $clinic ? $clinic['name'] : 'kliniken', mbp_clinic_user_label( $user ), $sms_ok ? ', SMS' : '', $mail_ok ? ', mejl' : '' ), false );
    $order->save();
    mbp_clinic_audit( $user, 'HD_SENT', $order->get_id(), ( $sms_ok ? 'sms ' : '' ) . ( $mail_ok ? 'mejl' : '' ) );
    return rest_ensure_response( [ 'ok' => true, 'sentAt' => $sent_at, 'sms' => $sms_ok, 'mail' => $mail_ok ] );
}

/* ---------- Bokad tid: kliniken sätter, ändrar eller tar bort tiden själv ---------- */

/**
 * Sjuksköterskan (eller personal inloggad i klinikportalen) sätter eller tar bort bokad tid på en av klinikens patienter.
 * Samma fält och regler som personalens rutt (mbp_clinic_staff_order_booking); loggas på ordern och i klinikens logg.
 * Params: date (ÅÅÅÅ-MM-DD) + time (TT:MM), eller clear=true.
 */
function mbp_clinic_route_booking( WP_REST_Request $req ) {
    $user  = mbp_clinic_current_user();
    $order = mbp_clinic_get_order( (int) $req['id'], (int) $user['clinic_id'] );
    if ( ! $order ) return mbp_clinic_err( 'mbp_clinic_not_found', 'Patienten hittades inte.', 404 );
    if ( (string) $order->get_meta( '_mbp_clinic_sampled_at' ) !== '' ) return mbp_clinic_err( 'mbp_clinic_sampled', 'Provtagningen är redan registrerad, tiden går inte att ändra.', 409 );
    $label = mbp_clinic_user_label( $user );
    $clinic = mbp_clinic_get( (int) $user['clinic_id'] );
    $cname  = $clinic ? $clinic['name'] : 'kliniken';
    $old = mbp_clinic_booking_at( $order );

    if ( rest_sanitize_boolean( $req->get_param( 'clear' ) ) ) {
        if ( $old === null ) return rest_ensure_response( [ 'bookedAt' => null ] );
        $order->delete_meta_data( '_mbp_clinic_booked_at' ); $order->delete_meta_data( '_mbp_clinic_booked_by' ); $order->delete_meta_data( '_mbp_clinic_booked_set_at' );
        $order->add_order_note( sprintf( 'Bokad tid hos kliniken borttagen av %s (%s, var %s).', $cname, $label, $old ), false );
        $order->save();
        mbp_clinic_audit( $user, 'BOOKING_CLEARED', $order->get_id(), 'Var ' . $old );
        return rest_ensure_response( [ 'bookedAt' => null ] );
    }

    $at = mbp_clinic_parse_booking( (string) $req->get_param( 'date' ), (string) $req->get_param( 'time' ), current_time( 'timestamp' ) );
    if ( is_wp_error( $at ) ) return $at;
    if ( $at === $old ) return rest_ensure_response( [ 'bookedAt' => $at ] );
    $order->update_meta_data( '_mbp_clinic_booked_at', $at );
    $order->update_meta_data( '_mbp_clinic_booked_by', $cname . ' (' . $label . ')' );
    $order->update_meta_data( '_mbp_clinic_booked_set_at', current_time( 'mysql' ) );
    $order->add_order_note( sprintf( 'Bokad tid hos kliniken satt av %s (%s): %s%s.', $cname, $label, $at, $old ? ' (var ' . $old . ')' : '' ), false );
    $order->save();
    mbp_clinic_audit( $user, 'BOOKING_SET', $order->get_id(), $at . ( $old ? ' (var ' . $old . ')' : '' ) );
    if ( function_exists( 'mbp_no_after_booking_set' ) ) mbp_no_after_booking_set( $order, $at, $old );   // norska ordrar: bokningsmejl + släck bokningshjälp
    return rest_ensure_response( [ 'bookedAt' => $at ] );
}

/* ---------- Personnummer: sköterskan rättar ett felskrivet nummer ---------- */

/**
 * Sköterskan jämför personnumret med patientens legitimation. Stämmer det inte (felskrivet i kassan) rättar hon det här, innan provet tas.
 * Samma regler som i kassan: svenskt personnummer (10 eller 12 siffror, Luhn-kontrollerat) sparas som 12 siffror; norska ordrar (och
 * ordrar som redan har ett fødselsnummer) godtar även 11 siffror med rimligt datum. Efter registrerad provtagning går det inte att ändra här.
 * Loggas på ordern och i klinikens logg med maskade nummer (aldrig det fulla numret). Param: pnr.
 */
function mbp_clinic_route_pnr( WP_REST_Request $req ) {
    $user  = mbp_clinic_current_user();
    $order = mbp_clinic_get_order( (int) $req['id'], (int) $user['clinic_id'] );
    if ( ! $order ) return mbp_clinic_err( 'mbp_clinic_not_found', 'Patienten hittades inte.', 404 );
    if ( (string) $order->get_meta( '_mbp_clinic_sampled_at' ) !== '' ) return mbp_clinic_err( 'mbp_clinic_sampled', 'Provtagningen är redan registrerad, personnumret går inte att ändra här. Kontakta Nipt Online.', 409 );

    $old       = mbp_clinic_order_pnr( $order );
    $allow_fnr = mbp_portal_order_market( $order ) === 'NO' || ( $old !== null && strlen( $old ) === 11 );
    $new       = mbp_portal_niptonline_pnr_accept( (string) $req->get_param( 'pnr' ), $allow_fnr );
    if ( $new === null ) {
        return mbp_clinic_err( 'mbp_clinic_bad_request', $allow_fnr
            ? 'Personnumret stämmer inte. Ange svenskt personnummer (ÅÅÅÅMMDD-XXXX) eller norskt fødselsnummer (11 siffror).'
            : 'Personnumret stämmer inte. Ange ÅÅÅÅMMDD-XXXX (12 siffror) eller ÅÅMMDD-XXXX.' );
    }
    if ( $new === $old ) return rest_ensure_response( mbp_clinic_format_order( $order, true ) );

    $cipher = mbp_portal_niptonline_pnr_encrypt( $new );
    if ( ! is_string( $cipher ) || $cipher === '' ) return mbp_clinic_err( 'mbp_clinic_failed', 'Personnumret kunde inte sparas. Försök igen eller kontakta Nipt Online.', 500 );

    $clinic = mbp_clinic_get( (int) $user['clinic_id'] );
    $cname  = $clinic ? $clinic['name'] : 'kliniken';
    $from   = $old !== null ? mbp_portal_mask_pnr( $old ) : 'saknades';
    $to     = mbp_portal_mask_pnr( $new );
    $order->update_meta_data( '_mbp_pnr_enc', $cipher );
    $order->update_meta_data( '_mbp_pnr_masked', $to );
    $order->add_order_note( sprintf( 'Personnummer rättat av %s (%s): %s → %s.', $cname, mbp_clinic_user_label( $user ), $from, $to ), false );
    $order->save();
    mbp_clinic_audit( $user, 'PNR_CORRECTED', $order->get_id(), $from . ' → ' . $to );
    return rest_ensure_response( mbp_clinic_format_order( $order, true ) );
}

/* ---------- Kit sparas i förväg (reserveras för patienten), provtagningen registreras först när provet är taget ---------- */

function mbp_clinic_route_prekit( WP_REST_Request $req ) {
    $user      = mbp_clinic_current_user();
    $clinic_id = (int) $user['clinic_id'];
    $order     = mbp_clinic_get_order( (int) $req['id'], $clinic_id );
    if ( ! $order ) return mbp_clinic_err( 'mbp_clinic_not_found', 'Patienten hittades inte.', 404 );
    if ( (string) $order->get_meta( '_mbp_clinic_sampled_at' ) !== '' ) return mbp_clinic_err( 'mbp_clinic_already', 'Provtagningen är redan registrerad.', 409 );

    $kit_id = trim( (string) $req->get_param( 'kitId' ) );
    $old    = (string) $order->get_meta( '_mbp_clinic_prekit' );
    if ( $kit_id === '' ) {   // tar bort förvalet
        if ( $old !== '' ) {
            $order->delete_meta_data( '_mbp_clinic_prekit' );
            $order->add_order_note( sprintf( 'Förvalt provkit %s borttaget av %s.', $old, mbp_clinic_user_label( $user ) ), false );
            $order->save();
            mbp_clinic_audit( $user, 'KIT_UNRESERVED', $order->get_id(), 'kit ' . $old );
        }
        return rest_ensure_response( mbp_clinic_format_order( $order, true ) );
    }
    if ( ! mbp_clinic_kit_id_valid( $kit_id ) ) return mbp_clinic_err( 'mbp_clinic_bad_kit', 'Ogiltigt provkit-ID.' );
    $kit = mbp_clinic_kit_get( $kit_id );
    if ( ! $kit || (int) $kit['clinic_id'] !== $clinic_id ) return mbp_clinic_err( 'mbp_clinic_bad_kit', 'Provkitet finns inte i er lista. Välj ett kit ur rullistan.', 404 );
    if ( $kit['status'] !== 'assigned' ) return mbp_clinic_err( 'mbp_clinic_kit_used', 'Provkitet är redan använt eller återtaget.', 409 );
    if ( mbp_clinic_kit_on_active_order( $kit_id, $order->get_id() ) ) return mbp_clinic_err( 'mbp_clinic_kit_used', 'Provkitet är redan registrerat på en annan order.', 409 );
    if ( mbp_clinic_kit_reserved_by( $kit_id, $clinic_id, $order->get_id() ) ) return mbp_clinic_err( 'mbp_clinic_kit_reserved', 'Provkitet är redan sparat för en annan patient. Välj ett annat.', 409 );

    if ( $old !== $kit_id ) {
        $order->update_meta_data( '_mbp_clinic_prekit', $kit_id );
        $order->add_order_note( sprintf( 'Provkit %s sparat i förväg av %s (provtagningen är inte registrerad än).', $kit_id, mbp_clinic_user_label( $user ) ), false );
        $order->save();
        mbp_clinic_audit( $user, 'KIT_RESERVED', $order->get_id(), 'kit ' . $kit_id . ( $old !== '' ? ' (bytte från ' . $old . ')' : '' ) );
    }
    return rest_ensure_response( mbp_clinic_format_order( $order, true ) );
}

/* ---------- Provtagningen registreras ---------- */

function mbp_clinic_route_sample( WP_REST_Request $req ) {
    global $wpdb;
    $user      = mbp_clinic_current_user();
    $clinic_id = (int) $user['clinic_id'];
    $order     = mbp_clinic_get_order( (int) $req['id'], $clinic_id );
    if ( ! $order ) return mbp_clinic_err( 'mbp_clinic_not_found', 'Patienten hittades inte.', 404 );

    if ( (string) $order->get_meta( '_mbp_clinic_sampled_at' ) !== '' ) return mbp_clinic_err( 'mbp_clinic_already', 'Provtagningen är redan registrerad.', 409 );
    if ( mbp_clinic_order_hd_status( $order ) !== 'submitted' ) return mbp_clinic_err( 'mbp_clinic_no_hd', 'Hälsodeklarationen är inte ifylld. Ta inget prov ännu.', 409 );
    if ( ! filter_var( $req->get_param( 'idChecked' ), FILTER_VALIDATE_BOOLEAN ) ) return mbp_clinic_err( 'mbp_clinic_no_idcheck', 'Bekräfta att du har kontrollerat legitimationen.' );

    $kit_id = trim( (string) $req->get_param( 'kitId' ) );
    if ( ! mbp_clinic_kit_id_valid( $kit_id ) ) return mbp_clinic_err( 'mbp_clinic_bad_kit', 'Ogiltigt provkit-ID.' );
    $kit = mbp_clinic_kit_get( $kit_id );
    if ( ! $kit || (int) $kit['clinic_id'] !== $clinic_id ) return mbp_clinic_err( 'mbp_clinic_bad_kit', 'Provkitet finns inte i er lista. Välj ett kit ur rullistan.', 404 );
    if ( $kit['status'] !== 'assigned' ) return mbp_clinic_err( 'mbp_clinic_kit_used', 'Provkitet är redan använt eller återtaget.', 409 );
    if ( mbp_clinic_kit_on_active_order( $kit_id, $order->get_id() ) ) return mbp_clinic_err( 'mbp_clinic_kit_used', 'Provkitet är redan registrerat på en annan order.', 409 );
    if ( mbp_clinic_kit_reserved_by( $kit_id, $clinic_id, $order->get_id() ) ) return mbp_clinic_err( 'mbp_clinic_kit_reserved', 'Provkitet är sparat i förväg för en annan patient. Välj ett annat.', 409 );

    // Tar kitet atomärt så att två samtidiga registreringar inte kan använda samma kit.
    $now  = current_time( 'mysql' );
    $took = $wpdb->query( $wpdb->prepare(
        "UPDATE {$wpdb->prefix}mbp_clinic_kits SET status = 'used', used_by = %d, used_at = %s, order_id = %d WHERE kit_id = %s AND clinic_id = %d AND status = 'assigned'",
        (int) $user['id'], $now, $order->get_id(), $kit_id, $clinic_id
    ) );
    if ( (int) $took !== 1 ) return mbp_clinic_err( 'mbp_clinic_kit_used', 'Provkitet hann tas av någon annan. Välj ett annat.', 409 );

    $clinic = mbp_clinic_get( $clinic_id );
    $cname  = $clinic ? $clinic['name'] : 'kliniken';
    // Samma fält som när patienten själv rapporterar provtagning, så att resten av flödet (portalen, bocken, Doctors-skriptet) fungerar oförändrat.
    $order->update_meta_data( '_mbp_kit_id', $kit_id );
    $order->update_meta_data( '_mbp_clinic_kit_id', $kit_id );
    $order->update_meta_data( '_mbp_sampling_date', wp_date( 'Y-m-d' ) );
    $order->update_meta_data( '_mbp_sampling_time', wp_date( 'H:i' ) );
    $order->update_meta_data( '_mbp_sampling_comment', 'Registrerad av ' . $cname );
    $order->update_meta_data( '_mbp_sampling_status', 'submitted' );
    $order->update_meta_data( '_mbp_sampling_submitted_at', $now );
    $order->update_meta_data( '_mbp_clinic_sampled_at', $now );
    $order->update_meta_data( '_mbp_clinic_sampled_by', (int) $user['id'] );
    $order->delete_meta_data( '_mbp_clinic_prekit' );   // förvalet är förbrukat
    $order->add_order_note( sprintf( 'Provtagning registrerad av %s (%s): provkit %s, %s %s.', $cname, mbp_clinic_user_label( $user ), $kit_id, wp_date( 'Y-m-d' ), wp_date( 'H:i' ) ), false );
    $order->save();

    mbp_portal_insert_order_event( $order->get_id(), 'sampling_submitted' );
    mbp_clinic_audit( $user, 'SAMPLED', $order->get_id(), 'kit ' . $kit_id );

    $admin = get_option( 'admin_email' );
    if ( $admin ) {
        $onum = $order->get_order_number();
        mbp_portal_send_patient_mail(
            $order, $admin, 'Provtagning registrerad av kliniken',
            '<p>' . esc_html( $cname ) . ' har registrerat provtagning för order #' . esc_html( $onum ) . '.</p><p>Logga in i operatörsportalen för detaljer.</p>',
            'Öppna ordern i portalen', home_url( '/portal/?order=' . $order->get_id() ), '',
            'Provtagning registrerad av kliniken – order #' . $onum,
            '[niptonline] Provtagning registrerad av kliniken – order #' . $onum
        );
    }
    return rest_ensure_response( mbp_clinic_format_order( $order, true ) );
}

function mbp_clinic_route_undo( WP_REST_Request $req ) {
    global $wpdb;
    $user  = mbp_clinic_current_user();
    $order = mbp_clinic_get_order( (int) $req['id'], (int) $user['clinic_id'] );
    if ( ! $order ) return mbp_clinic_err( 'mbp_clinic_not_found', 'Patienten hittades inte.', 404 );
    if ( ! mbp_clinic_can_undo( $order ) ) return mbp_clinic_err( 'mbp_clinic_undo_late', 'Registreringen går inte längre att ångra här. Kontakta Nipt Online.', 409 );

    $kit = (string) $order->get_meta( '_mbp_clinic_kit_id' );
    if ( $kit !== '' ) {
        $wpdb->query( $wpdb->prepare(
            "UPDATE {$wpdb->prefix}mbp_clinic_kits SET status = 'assigned', used_by = NULL, used_at = NULL, order_id = NULL WHERE kit_id = %s AND clinic_id = %d AND order_id = %d",
            $kit, (int) $user['clinic_id'], $order->get_id()
        ) );
        if ( (string) $order->get_meta( '_mbp_kit_id' ) === $kit ) $order->delete_meta_data( '_mbp_kit_id' );
    }
    foreach ( [ '_mbp_clinic_kit_id', '_mbp_clinic_sampled_at', '_mbp_clinic_sampled_by', '_mbp_sampling_date', '_mbp_sampling_time', '_mbp_sampling_comment', '_mbp_sampling_submitted_at', '_mbp_sampling_status' ] as $k ) {
        $order->delete_meta_data( $k );
    }
    $order->add_order_note( sprintf( 'Klinikens provtagningsregistrering ångrad av %s (kit %s frigjort).', mbp_clinic_user_label( $user ), $kit ), false );
    $order->save();
    mbp_clinic_audit( $user, 'UNDO', $order->get_id(), 'kit ' . $kit );
    return rest_ensure_response( mbp_clinic_format_order( $order, true ) );
}

function mbp_clinic_route_kits( WP_REST_Request $req ) {
    global $wpdb;
    $user = mbp_clinic_current_user();
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT kit_id, status, used_at, order_id FROM {$wpdb->prefix}mbp_clinic_kits WHERE clinic_id = %d AND status IN ('assigned','used') ORDER BY status ASC, kit_id ASC LIMIT 1000",
        (int) $user['clinic_id']
    ), ARRAY_A ) ?: [];
    // Kit som sparats i förväg för en patient (ej registrerat än): visas som reserverade och kan inte väljas för någon annan.
    $reserved = [];
    $res = wc_get_orders( [ 'type' => 'shop_order', 'status' => [ 'pending', 'processing', 'on-hold', 'completed' ], 'limit' => 500,
        'meta_query' => [ [ 'key' => '_mbp_clinic_prekit', 'compare' => 'EXISTS' ] ], 'return' => 'objects' ] );
    foreach ( (array) $res as $o ) {
        if ( (int) $o->get_meta( '_mbp_clinic_id' ) !== (int) $user['clinic_id'] || (string) $o->get_meta( '_mbp_clinic_sampled_at' ) !== '' ) continue;
        $k = (string) $o->get_meta( '_mbp_clinic_prekit' );
        if ( $k !== '' ) $reserved[ $k ] = [ 'orderId' => $o->get_id(), 'patient' => trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() ) ];
    }
    $out = []; $stock = 0;
    foreach ( $rows as $r ) {
        $who = null;
        if ( $r['status'] === 'used' && $r['order_id'] ) { $o = wc_get_order( (int) $r['order_id'] ); if ( $o ) $who = trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() ); }
        if ( $r['status'] === 'assigned' ) $stock++;
        $rv = $r['status'] === 'assigned' ? ( $reserved[ $r['kit_id'] ] ?? null ) : null;
        $out[] = [ 'kitId' => $r['kit_id'], 'status' => $r['status'], 'usedAt' => $r['used_at'], 'patient' => $who, 'reservedOrderId' => $rv ? $rv['orderId'] : null, 'reservedFor' => $rv ? $rv['patient'] : null ];
    }
    return rest_ensure_response( [ 'kits' => $out, 'inStock' => $stock ] );
}

/* =============================================================
   PERSONALEN: kliniker, provkit, användare, klinikval på ordern
   ============================================================= */

function mbp_clinic_staff_list( WP_REST_Request $req ) {
    global $wpdb;
    $p = $wpdb->prefix; $out = [];
    foreach ( mbp_clinic_all() as $c ) {
        $id = (int) $c['id'];
        $kits = $wpdb->get_results( $wpdb->prepare( "SELECT kit_id, status, used_at, order_id FROM {$p}mbp_clinic_kits WHERE clinic_id = %d AND status <> 'recalled' ORDER BY kit_id ASC LIMIT 1000", $id ), ARRAY_A ) ?: [];
        $users = $wpdb->get_results( $wpdb->prepare( "SELECT id, username, name, title, mobile, status, must_change, totp_enrolled_at, last_login_at, locked_until FROM {$p}mbp_clinic_users WHERE clinic_id = %d ORDER BY id ASC", $id ), ARRAY_A ) ?: [];
        $out[] = [
            'id' => $id, 'name' => $c['name'], 'country' => $c['country'], 'type' => $c['type'] ?? 'own', 'active' => (bool) (int) $c['active'],
            'address' => $c['address'] ?? '', 'phone' => $c['phone'] ?? '', 'email' => $c['email'] ?? '', 'notes' => $c['notes'] ?? '',
            'services' => mbp_clinic_services( $c ),
            'deletable' => mbp_clinic_deletable( $id ),
            'kits' => array_map( fn( $k ) => [ 'kitId' => $k['kit_id'], 'status' => $k['status'], 'usedAt' => $k['used_at'], 'orderId' => $k['order_id'] ? (int) $k['order_id'] : null ], $kits ),
            'users' => array_map( fn( $u ) => [
                'id' => (int) $u['id'], 'username' => $u['username'], 'name' => $u['name'], 'title' => (string) ( $u['title'] ?? '' ), 'mobile' => $u['mobile'], 'status' => $u['status'],
                'mustChange' => (bool) (int) $u['must_change'], 'totp' => ! empty( $u['totp_enrolled_at'] ), 'lastLoginAt' => $u['last_login_at'],
                'locked' => $u['locked_until'] && strtotime( $u['locked_until'] ) > current_time( 'timestamp' ),
                'deletable' => mbp_clinic_user_deletable( $u ),
            ], $users ),
        ];
    }
    return rest_ensure_response( [ 'clinics' => $out ] );
}

/** Tilldelar provkit till kliniken. Tar emot en lista eller text med ID:n åtskilda av blanksteg, komma eller radbrytning. */
function mbp_clinic_staff_kits_add( WP_REST_Request $req ) {
    global $wpdb;
    $clinic = mbp_clinic_get( (int) $req['id'] );
    if ( ! $clinic ) return mbp_clinic_err( 'mbp_clinic_not_found', 'Kliniken finns inte.', 404 );
    if ( ! (int) $clinic['active'] ) return mbp_clinic_err( 'mbp_clinic_inactive', 'Kliniken är avaktiverad. Aktivera den först.', 409 );
    $raw = $req->get_param( 'ids' );
    $ids = is_array( $raw ) ? $raw : preg_split( '/[\s,;]+/', (string) $raw, -1, PREG_SPLIT_NO_EMPTY );
    $ids = array_values( array_unique( array_map( 'trim', array_map( 'strval', $ids ) ) ) );
    if ( ! $ids ) return mbp_clinic_err( 'mbp_clinic_bad_request', 'Skanna eller skriv in minst ett provkit-ID.' );
    if ( count( $ids ) > 500 ) return mbp_clinic_err( 'mbp_clinic_bad_request', 'Högst 500 kit åt gången.' );

    $operator = mbp_portal_get_current_user();
    $added = []; $rejected = [];
    foreach ( $ids as $id ) {
        if ( ! mbp_clinic_kit_id_valid( $id ) ) { $rejected[] = [ 'id' => $id, 'reason' => 'ogiltigt ID' ]; continue; }
        $row = mbp_clinic_kit_get( $id );
        if ( $row && $row['status'] !== 'recalled' ) {
            $rejected[] = [ 'id' => $id, 'reason' => $row['status'] === 'used' ? 'redan använt' : ( (int) $row['clinic_id'] === (int) $clinic['id'] ? 'redan tilldelat kliniken' : 'redan tilldelat en annan klinik' ) ];
            continue;
        }
        if ( mbp_clinic_kit_on_active_order( $id ) ) { $rejected[] = [ 'id' => $id, 'reason' => 'finns redan på en order' ]; continue; }
        $data = [ 'clinic_id' => (int) $clinic['id'], 'status' => 'assigned', 'assigned_at' => current_time( 'mysql' ), 'assigned_by' => (int) $operator['id'], 'used_by' => null, 'used_at' => null, 'order_id' => null ];
        if ( $row ) $wpdb->update( "{$wpdb->prefix}mbp_clinic_kits", $data, [ 'kit_id' => $id ] );
        else        $wpdb->insert( "{$wpdb->prefix}mbp_clinic_kits", $data + [ 'kit_id' => $id ] );
        $added[] = $id;
    }
    if ( $added ) mbp_clinic_audit( null, 'KITS_ASSIGNED', null, count( $added ) . ' kit', (int) $clinic['id'], 'staff:' . $operator['name'] );
    return rest_ensure_response( [ 'added' => $added, 'rejected' => $rejected ] );
}

function mbp_clinic_staff_kit_recall( WP_REST_Request $req ) {
    global $wpdb;
    $kit_id = trim( (string) $req->get_param( 'kitId' ) );
    $kit    = mbp_clinic_kit_get( $kit_id );
    if ( ! $kit || (int) $kit['clinic_id'] !== (int) $req['id'] ) return mbp_clinic_err( 'mbp_clinic_not_found', 'Kitet finns inte hos kliniken.', 404 );
    if ( $kit['status'] !== 'assigned' ) return mbp_clinic_err( 'mbp_clinic_kit_used', 'Bara oanvända kit kan tas tillbaka.', 409 );
    $wpdb->update( "{$wpdb->prefix}mbp_clinic_kits", [ 'status' => 'recalled' ], [ 'kit_id' => $kit_id, 'status' => 'assigned' ] );
    $operator = mbp_portal_get_current_user();
    mbp_clinic_audit( null, 'KIT_RECALLED', null, $kit_id, (int) $req['id'], 'staff:' . $operator['name'] );
    return rest_ensure_response( [ 'ok' => true ] );
}

function mbp_clinic_staff_audit( WP_REST_Request $req ) {
    global $wpdb;
    $rows = $wpdb->get_results( $wpdb->prepare(
        "SELECT id, actor, action, order_id, detail, ip, created_at FROM {$wpdb->prefix}mbp_clinic_audit WHERE clinic_id = %d ORDER BY id DESC LIMIT 200", (int) $req['id']
    ), ARRAY_A ) ?: [];
    return rest_ensure_response( [ 'events' => $rows ] );
}

/**
 * Fakturaunderlag: genomförda provtagningar hos kliniken under en månad (?month=YYYY-MM).
 * Räknas från klinikens kit-tabell: ett kit är 'used' först när sjuksköterskan registrerat provtagning, och ångrad registrering
 * återställer kitet, så ångrade provtagningar ingår aldrig. Återbetalda ordrar räknas med (kliniken har utfört tjänsten).
 * Inga personuppgifter: bara ordernummer, tidpunkt, provkit-ID och land. Själva uträkningen finns i includes/clinic-report.php.
 */
function mbp_clinic_staff_report( WP_REST_Request $req ) {
    $clinic = mbp_clinic_get( (int) $req['id'] );
    if ( ! $clinic ) return mbp_clinic_err( 'mbp_clinic_not_found', 'Kliniken finns inte.', 404 );
    $data = mbp_clinic_report_data( $clinic, (string) $req->get_param( 'month' ) );
    if ( ! $data ) return mbp_clinic_err( 'mbp_clinic_bad_request', 'Ange månad som ÅÅÅÅ-MM.' );
    return rest_ensure_response( $data );
}

/** Klinikens egen månadsrapport (bara den egna kliniken, aldrig någon annans). Validering ger 422 så att inloggningen inte bryts. */
function mbp_clinic_route_report( WP_REST_Request $req ) {
    $user   = mbp_clinic_current_user();
    $clinic = mbp_clinic_get( (int) $user['clinic_id'] );
    if ( ! $clinic ) return mbp_clinic_err( 'mbp_clinic_not_found', 'Kliniken finns inte.', 404 );
    $data = mbp_clinic_report_data( $clinic, (string) $req->get_param( 'month' ) );
    if ( ! $data ) return mbp_clinic_err( 'mbp_clinic_bad_request', 'Ange månad som ÅÅÅÅ-MM.', 422 );
    return rest_ensure_response( $data );
}

/** Skapar en ny klinik (bara ägare). Kliniken får egna kit, användare och eget fakturaunderlag. */
function mbp_clinic_staff_create( WP_REST_Request $req ) {
    global $wpdb;
    $name    = trim( preg_replace( '/\s+/u', ' ', (string) $req->get_param( 'name' ) ) );
    $country = strtoupper( trim( (string) $req->get_param( 'country' ) ) ) ?: 'SE';
    $type    = (string) $req->get_param( 'type' ) ?: 'own';
    if ( $name === '' || mb_strlen( $name ) > 160 ) return mbp_clinic_err( 'mbp_clinic_bad_request', 'Ange klinikens namn (högst 160 tecken).' );
    if ( ! in_array( $country, [ 'SE', 'NO', 'DK' ], true ) ) return mbp_clinic_err( 'mbp_clinic_bad_request', 'Ogiltigt land.' );
    if ( ! in_array( $type, [ 'own', 'partner' ], true ) ) return mbp_clinic_err( 'mbp_clinic_bad_request', 'Ogiltig typ.' );
    foreach ( mbp_clinic_all() as $c ) {
        if ( mb_strtolower( $c['name'] ) === mb_strtolower( $name ) ) return mbp_clinic_err( 'mbp_clinic_taken', 'Det finns redan en klinik med det namnet.', 409 );
    }
    $det = mbp_clinic_details_from_request( $req );
    if ( is_wp_error( $det ) ) return $det;
    $services = mbp_portal_business_list( $req->get_param( 'services' ) ?? [] );
    $wpdb->insert( "{$wpdb->prefix}mbp_clinics", [
        'name' => $name, 'country' => $country, 'type' => $type, 'active' => 1, 'services' => implode( ',', $services ), 'created_at' => current_time( 'mysql' ),
    ] + $det );
    $id = (int) $wpdb->insert_id;
    if ( ! $id ) return mbp_clinic_err( 'mbp_clinic_failed', 'Kunde inte skapa kliniken.', 500 );
    $operator = mbp_portal_get_current_user();
    mbp_clinic_audit( null, 'CLINIC_CREATED', null, $name, $id, 'staff:' . $operator['name'] );
    return rest_ensure_response( [ 'id' => $id, 'name' => $name, 'country' => $country ] );
}

/** Adress, telefon, e-post och anteckning från anropet (valfria). */
function mbp_clinic_details_from_request( WP_REST_Request $req ) {
    $address = trim( preg_replace( '/\s+/u', ' ', (string) $req->get_param( 'address' ) ) );
    $phone   = trim( (string) $req->get_param( 'phone' ) );
    $email   = trim( (string) $req->get_param( 'email' ) );
    $notes   = trim( (string) $req->get_param( 'notes' ) );
    if ( mb_strlen( $address ) > 255 ) return mbp_clinic_err( 'mbp_clinic_bad_request', 'Adressen är för lång.' );
    if ( $phone !== '' && ! preg_match( '/^[+0-9 ()\-]{5,40}$/', $phone ) ) return mbp_clinic_err( 'mbp_clinic_bad_request', 'Telefonnumret får bara ha siffror, mellanslag, + - och parenteser.' );
    if ( $email !== '' && ( strlen( $email ) > 160 || ! is_email( $email ) ) ) return mbp_clinic_err( 'mbp_clinic_bad_request', 'Ogiltig e-postadress.' );
    if ( mb_strlen( $notes ) > 500 ) return mbp_clinic_err( 'mbp_clinic_bad_request', 'Anteckningen är för lång (högst 500 tecken).' );
    return [ 'address' => $address, 'phone' => $phone, 'email' => $email, 'notes' => $notes ];
}

/** Ändrar klinikens uppgifter (namn, land, typ, adress, telefon, e-post, anteckning). */
function mbp_clinic_staff_update( WP_REST_Request $req ) {
    global $wpdb;
    $clinic = mbp_clinic_get( (int) $req['id'] );
    if ( ! $clinic ) return mbp_clinic_err( 'mbp_clinic_not_found', 'Kliniken finns inte.', 404 );
    $name    = trim( preg_replace( '/\s+/u', ' ', (string) $req->get_param( 'name' ) ) );
    $country = strtoupper( trim( (string) $req->get_param( 'country' ) ) ) ?: $clinic['country'];
    $type    = (string) $req->get_param( 'type' ) ?: ( $clinic['type'] ?? 'own' );
    if ( $name === '' || mb_strlen( $name ) > 160 ) return mbp_clinic_err( 'mbp_clinic_bad_request', 'Ange klinikens namn (högst 160 tecken).' );
    if ( ! in_array( $country, [ 'SE', 'NO', 'DK' ], true ) ) return mbp_clinic_err( 'mbp_clinic_bad_request', 'Ogiltigt land.' );
    if ( ! in_array( $type, [ 'own', 'partner' ], true ) ) return mbp_clinic_err( 'mbp_clinic_bad_request', 'Ogiltig typ.' );
    foreach ( mbp_clinic_all() as $c ) {
        if ( (int) $c['id'] !== (int) $clinic['id'] && mb_strtolower( $c['name'] ) === mb_strtolower( $name ) ) return mbp_clinic_err( 'mbp_clinic_taken', 'Det finns redan en klinik med det namnet.', 409 );
    }
    $det = mbp_clinic_details_from_request( $req );
    if ( is_wp_error( $det ) ) return $det;
    // Verksamheter (behörighet för avvikelser): utelämnat i anropet = oförändrat.
    $svc_data = [];
    $svc_note = '';
    if ( $req->get_param( 'services' ) !== null ) {
        $services = mbp_portal_business_list( $req->get_param( 'services' ) );
        $svc_data = [ 'services' => implode( ',', $services ) ];
        if ( $svc_data['services'] !== implode( ',', mbp_clinic_services( $clinic ) ) ) $svc_note = ' [verksamheter: ' . ( $svc_data['services'] ?: 'inga' ) . ']';
    }
    $wpdb->update( "{$wpdb->prefix}mbp_clinics", [ 'name' => $name, 'country' => $country, 'type' => $type ] + $det + $svc_data, [ 'id' => (int) $clinic['id'] ] );
    $operator = mbp_portal_get_current_user();
    mbp_clinic_audit( null, 'CLINIC_UPDATED', null, $name . $svc_note, (int) $clinic['id'], 'staff:' . $operator['name'] );
    return rest_ensure_response( [ 'ok' => true ] );
}

/** Avaktiverar eller aktiverar en klinik. Avaktiverad: användarna kan inte logga in och ordrar kan inte kopplas till den. Historiken finns kvar. */
function mbp_clinic_staff_active( WP_REST_Request $req ) {
    global $wpdb;
    $clinic = mbp_clinic_get( (int) $req['id'] );
    if ( ! $clinic ) return mbp_clinic_err( 'mbp_clinic_not_found', 'Kliniken finns inte.', 404 );
    $active = (bool) $req->get_param( 'active' );
    $wpdb->update( "{$wpdb->prefix}mbp_clinics", [ 'active' => $active ? 1 : 0 ], [ 'id' => (int) $clinic['id'] ] );
    $operator = mbp_portal_get_current_user();
    mbp_clinic_audit( null, $active ? 'CLINIC_ENABLED' : 'CLINIC_DISABLED', null, $clinic['name'], (int) $clinic['id'], 'staff:' . $operator['name'] );
    return rest_ensure_response( [ 'ok' => true, 'active' => $active ] );
}

/** Raderar en klinik som aldrig använts (inga kit, inga ordrar, inga använda användare). Användarna raderas med den. */
function mbp_clinic_staff_delete( WP_REST_Request $req ) {
    global $wpdb;
    $clinic = mbp_clinic_get( (int) $req['id'] );
    if ( ! $clinic ) return mbp_clinic_err( 'mbp_clinic_not_found', 'Kliniken finns inte.', 404 );
    $id = (int) $clinic['id'];
    if ( ! mbp_clinic_deletable( $id ) ) return mbp_clinic_err( 'mbp_clinic_in_use', 'Kliniken har använts (provkit, ordrar eller inloggningar) och kan därför inte raderas. Avaktivera den i stället.', 409 );
    $wpdb->delete( "{$wpdb->prefix}mbp_clinic_users", [ 'clinic_id' => $id ] );
    $wpdb->delete( "{$wpdb->prefix}mbp_clinics", [ 'id' => $id ] );
    $operator = mbp_portal_get_current_user();
    mbp_clinic_audit( null, 'CLINIC_DELETED', null, $clinic['name'], $id, 'staff:' . $operator['name'] );
    return rest_ensure_response( [ 'ok' => true ] );
}

/** Raderar en användare som aldrig loggat in. Annars: stäng av. */
function mbp_clinic_staff_user_delete( WP_REST_Request $req ) {
    global $wpdb;
    $u = mbp_clinic_user_get( (int) $req['id'] );
    if ( ! $u ) return mbp_clinic_err( 'mbp_clinic_not_found', 'Användaren finns inte.', 404 );
    if ( ! mbp_clinic_user_deletable( $u ) ) return mbp_clinic_err( 'mbp_clinic_in_use', 'Användaren har använts (inloggning eller registrerade provtagningar) och kan därför inte raderas. Stäng av användaren i stället.', 409 );
    $wpdb->delete( "{$wpdb->prefix}mbp_clinic_users", [ 'id' => (int) $u['id'] ] );
    $operator = mbp_portal_get_current_user();
    mbp_clinic_audit( null, 'USER_DELETED', null, $u['username'], (int) $u['clinic_id'], 'staff:' . $operator['name'] );
    return rest_ensure_response( [ 'ok' => true ] );
}

/**
 * Tillfälligt lösenord vid skapande/återställning: personalen kan ange ett eget (minst 8 tecken, inte samma som användarnamnet) eller lämna tomt för ett slumpat.
 * Användaren måste ändå välja ett eget, starkare lösenord (minst 8 tecken) vid första inloggningen, och loggar in med SMS-kod eller authenticator.
 * Returnerar [ lösenord, genererat? ] eller WP_Error.
 */
function mbp_clinic_temp_password( $given, string $username ) {
    $given = (string) $given;
    if ( $given === '' ) return [ mbp_clinic_generate_password(), true ];
    if ( strlen( $given ) < 8 || strlen( $given ) > 100 ) return mbp_clinic_err( 'mbp_clinic_bad_request', 'Det tillfälliga lösenordet måste vara 8–100 tecken (eller lämna fältet tomt för ett slumpat).' );
    if ( strtolower( $given ) === strtolower( $username ) ) return mbp_clinic_err( 'mbp_clinic_bad_request', 'Det tillfälliga lösenordet får inte vara samma som användarnamnet.' );
    return [ $given, false ];
}

function mbp_clinic_staff_user_create( WP_REST_Request $req ) {
    global $wpdb;
    $clinic = mbp_clinic_get( (int) $req['id'] );
    if ( ! $clinic ) return mbp_clinic_err( 'mbp_clinic_not_found', 'Kliniken finns inte.', 404 );
    $username = strtolower( trim( (string) $req->get_param( 'username' ) ) );
    $name     = trim( (string) $req->get_param( 'name' ) );
    $title    = mbp_clinic_clean_title( $req->get_param( 'title' ) );
    $mobile_raw = trim( (string) $req->get_param( 'mobile' ) );
    if ( ! preg_match( '/^[a-z0-9._-]{3,40}$/', $username ) ) return mbp_clinic_err( 'mbp_clinic_bad_request', 'Användarnamnet får bara ha små bokstäver, siffror, punkt, understreck och bindestreck (3–40 tecken).' );
    if ( $name === '' ) return mbp_clinic_err( 'mbp_clinic_bad_request', 'Ange namn.' );
    if ( $title === '' ) return mbp_clinic_err( 'mbp_clinic_bad_request', 'Ange titel, till exempel Sjuksköterska.' );
    // Mobilnumret krävs: första inloggningen sker alltid med SMS-kod (authenticator kan aktiveras först efter inloggning).
    if ( $mobile_raw === '' ) return mbp_clinic_err( 'mbp_clinic_bad_request', 'Ange mobilnummer. Första inloggningen sker med SMS-kod.' );
    $mobile = mbp_tel_normalize( $mobile_raw, true );
    if ( ! $mobile ) return mbp_clinic_err( 'mbp_clinic_bad_request', 'Mobilnumret går inte att tolka. Skriv det med landskod, till exempel +46…' );
    if ( mbp_clinic_user_by_username( $username ) ) return mbp_clinic_err( 'mbp_clinic_taken', 'Användarnamnet är upptaget.', 409 );

    $pw = mbp_clinic_temp_password( $req->get_param( 'password' ), $username );
    if ( is_wp_error( $pw ) ) return $pw;
    [ $password, $generated ] = $pw;
    $wpdb->insert( "{$wpdb->prefix}mbp_clinic_users", [
        'clinic_id' => (int) $clinic['id'], 'username' => $username, 'name' => mb_substr( $name, 0, 160 ), 'title' => $title, 'mobile' => $mobile,
        'password_hash' => password_hash( $password, PASSWORD_DEFAULT ), 'must_change' => 1, 'status' => 'active', 'created_at' => current_time( 'mysql' ),
    ] );
    $new_id = (int) $wpdb->insert_id; // före revisionsloggen: den skriver också en rad och ändrar insert_id
    $operator = mbp_portal_get_current_user();
    mbp_clinic_audit( null, 'USER_CREATED', null, $username, (int) $clinic['id'], 'staff:' . $operator['name'] );
    return rest_ensure_response( [ 'id' => $new_id, 'username' => $username, 'password' => $generated ? $password : null ] );
}

function mbp_clinic_staff_user_reset( WP_REST_Request $req ) {
    $u = mbp_clinic_user_get( (int) $req['id'] );
    if ( ! $u ) return mbp_clinic_err( 'mbp_clinic_not_found', 'Användaren finns inte.', 404 );
    $pw = mbp_clinic_temp_password( $req->get_param( 'password' ), (string) $u['username'] );
    if ( is_wp_error( $pw ) ) return $pw;
    [ $password, $generated ] = $pw;
    mbp_clinic_user_update( (int) $u['id'], [ 'password_hash' => password_hash( $password, PASSWORD_DEFAULT ), 'must_change' => 1, 'failed_attempts' => 0, 'locked_until' => null ] );
    $operator = mbp_portal_get_current_user();
    mbp_clinic_audit( null, 'PASSWORD_RESET', null, $u['username'], (int) $u['clinic_id'], 'staff:' . $operator['name'] );
    return rest_ensure_response( [ 'username' => $u['username'], 'password' => $generated ? $password : null ] );
}

/** Byter mobilnummer på en klinikanvändare (SMS-koden går dit). */
function mbp_clinic_staff_user_mobile( WP_REST_Request $req ) {
    $u = mbp_clinic_user_get( (int) $req['id'] );
    if ( ! $u ) return mbp_clinic_err( 'mbp_clinic_not_found', 'Användaren finns inte.', 404 );
    $mobile = mbp_tel_normalize( trim( (string) $req->get_param( 'mobile' ) ), true );
    if ( ! $mobile ) return mbp_clinic_err( 'mbp_clinic_bad_request', 'Mobilnumret går inte att tolka. Skriv det med landskod, till exempel +46…' );
    mbp_clinic_user_update( (int) $u['id'], [ 'mobile' => $mobile, 'failed_attempts' => 0, 'locked_until' => null ] );
    $operator = mbp_portal_get_current_user();
    mbp_clinic_audit( null, 'MOBILE_CHANGED', null, $u['username'], (int) $u['clinic_id'], 'staff:' . $operator['name'] );
    return rest_ensure_response( [ 'ok' => true ] );
}

/** Sätter eller byter titel på en klinikanvändare (obligatorisk, fritext). */
function mbp_clinic_staff_user_title( WP_REST_Request $req ) {
    $u = mbp_clinic_user_get( (int) $req['id'] );
    if ( ! $u ) return mbp_clinic_err( 'mbp_clinic_not_found', 'Användaren finns inte.', 404 );
    $title = mbp_clinic_clean_title( $req->get_param( 'title' ) );
    if ( $title === '' ) return mbp_clinic_err( 'mbp_clinic_bad_request', 'Ange titel, till exempel Sjuksköterska.' );
    mbp_clinic_user_update( (int) $u['id'], [ 'title' => $title ] );
    $operator = mbp_portal_get_current_user();
    mbp_clinic_audit( null, 'TITLE_CHANGED', null, $u['username'] . ': ' . $title, (int) $u['clinic_id'], 'staff:' . $operator['name'] );
    return rest_ensure_response( [ 'ok' => true, 'title' => $title ] );
}

function mbp_clinic_staff_user_status( WP_REST_Request $req ) {
    $u = mbp_clinic_user_get( (int) $req['id'] );
    if ( ! $u ) return mbp_clinic_err( 'mbp_clinic_not_found', 'Användaren finns inte.', 404 );
    $status = (string) $req->get_param( 'status' );
    if ( ! in_array( $status, [ 'active', 'inactive' ], true ) ) return mbp_clinic_err( 'mbp_clinic_bad_request', 'Ogiltig status.' );
    mbp_clinic_user_update( (int) $u['id'], [ 'status' => $status, 'failed_attempts' => 0, 'locked_until' => null ] );
    $operator = mbp_portal_get_current_user();
    mbp_clinic_audit( null, $status === 'active' ? 'USER_ENABLED' : 'USER_DISABLED', null, $u['username'], (int) $u['clinic_id'], 'staff:' . $operator['name'] );
    return rest_ensure_response( [ 'ok' => true ] );
}

/** Sätter eller tar bort klinik på en order (patientens val i kassan sätter det senare automatiskt). */
function mbp_clinic_staff_order_clinic( WP_REST_Request $req ) {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) || $order->get_meta( '_mbp_brand' ) !== 'niptonline' ) return mbp_clinic_err( 'mbp_clinic_not_found', 'Ordern hittades inte.', 404 );
    $raw = $req->get_param( 'clinicId' );
    $new = ( $raw === null || $raw === '' || $raw === false ) ? 0 : (int) $raw;
    if ( $new > 0 ) {
        $c = mbp_clinic_get( $new );
        if ( ! $c || ! (int) $c['active'] ) return mbp_clinic_err( 'mbp_clinic_not_found', 'Kliniken finns inte.', 404 );
    }
    $old = (int) $order->get_meta( '_mbp_clinic_id' );
    if ( $old === $new ) return rest_ensure_response( [ 'clinicId' => $new ?: null ] );
    if ( (string) $order->get_meta( '_mbp_clinic_sampled_at' ) !== '' ) return mbp_clinic_err( 'mbp_clinic_sampled', 'Kliniken har redan registrerat provtagning på ordern. Ångra den först.', 409 );
    $new ? $order->update_meta_data( '_mbp_clinic_id', $new ) : $order->delete_meta_data( '_mbp_clinic_id' );
    $operator = mbp_portal_get_current_user();
    $names = [ 0 => 'ingen' ];
    foreach ( mbp_clinic_all() as $c ) $names[ (int) $c['id'] ] = $c['name'];
    $order->add_order_note( sprintf( 'Klinik ändrad av %s: %s → %s.', $operator['name'], $names[ $old ] ?? $old, $names[ $new ] ?? $new ), false );
    $order->save();
    mbp_portal_write_extended_log( 'KLINIK-ANDRAD', $order->get_id(), $operator );
    return rest_ensure_response( [ 'clinicId' => $new ?: null ] );
}


/**
 * Personalen sätter eller tar bort bokad tid på en norsk order hos en klinik. Tiden visas i klinikportalen (lista och patient).
 * Params: date (ÅÅÅÅ-MM-DD) + time (TT:MM), eller clear=true. Loggas på ordern och i klinikens logg.
 */
function mbp_clinic_staff_order_booking( WP_REST_Request $req ) {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || is_a( $order, 'WC_Order_Refund' ) || $order->get_meta( '_mbp_brand' ) !== 'niptonline' ) return mbp_clinic_err( 'mbp_clinic_not_found', 'Ordern hittades inte.', 404 );
    $cid = (int) $order->get_meta( '_mbp_clinic_id' );
    // Annan klinik (kit hem): ingen klinik i klinikportalen, men personalen kan ändå boka åt patienten (valet från kassan gäller).
    $other = $cid <= 0 && function_exists( 'mbp_no_is_other_track' ) && mbp_no_is_other_track( $order );
    if ( $cid <= 0 && ! $other ) return mbp_clinic_err( 'mbp_clinic_no_clinic', 'Ordern har ingen vald klinik. Välj klinik först.', 409 );
    if ( (string) $order->get_meta( '_mbp_clinic_sampled_at' ) !== '' ) return mbp_clinic_err( 'mbp_clinic_sampled', 'Kliniken har redan registrerat provtagning på ordern.', 409 );
    if ( in_array( $order->get_status(), [ 'cancelled', 'refunded', 'failed' ], true ) ) return mbp_clinic_err( 'mbp_clinic_closed', 'Ordern är avbruten eller återbetald.', 409 );
    $operator = mbp_portal_get_current_user();
    $old = mbp_clinic_booking_at( $order );

    if ( rest_sanitize_boolean( $req->get_param( 'clear' ) ) ) {
        if ( $old === null ) return rest_ensure_response( [ 'bookedAt' => null, 'bookedBy' => null ] );
        $order->delete_meta_data( '_mbp_clinic_booked_at' ); $order->delete_meta_data( '_mbp_clinic_booked_by' ); $order->delete_meta_data( '_mbp_clinic_booked_set_at' );
        $order->add_order_note( sprintf( 'Bokad tid hos kliniken borttagen av %s (var %s).', $operator['name'], $old ), false );
        $order->save();
        if ( $cid > 0 ) mbp_clinic_audit( null, 'BOOKING_CLEARED', $order->get_id(), 'Var ' . $old, $cid, 'staff:' . $operator['name'] );
        mbp_portal_write_extended_log( 'KLINIK-TID-BORTTAGEN', $order->get_id(), $operator );
        return rest_ensure_response( [ 'bookedAt' => null, 'bookedBy' => null ] );
    }

    $at = mbp_clinic_parse_booking( (string) $req->get_param( 'date' ), (string) $req->get_param( 'time' ), current_time( 'timestamp' ) );
    if ( is_wp_error( $at ) ) return $at;
    if ( $at === $old ) return rest_ensure_response( [ 'bookedAt' => $at, 'bookedBy' => (string) $order->get_meta( '_mbp_clinic_booked_by' ) ?: null ] );
    $order->update_meta_data( '_mbp_clinic_booked_at', $at );
    $order->update_meta_data( '_mbp_clinic_booked_by', (string) $operator['name'] );
    $order->update_meta_data( '_mbp_clinic_booked_set_at', current_time( 'mysql' ) );
    $order->add_order_note( sprintf( 'Bokad tid hos kliniken satt av %s: %s%s.', $operator['name'], $at, $old ? ' (var ' . $old . ')' : '' ), false );
    $order->save();
    if ( $cid > 0 ) mbp_clinic_audit( null, 'BOOKING_SET', $order->get_id(), $at . ( $old ? ' (var ' . $old . ')' : '' ), $cid, 'staff:' . $operator['name'] );
    mbp_portal_write_extended_log( 'KLINIK-TID-SATT', $order->get_id(), $operator );
    if ( function_exists( 'mbp_no_after_booking_set' ) ) mbp_no_after_booking_set( $order, $at, $old );   // norska ordrar: bokningsmejl + släck bokningshjälp
    return rest_ensure_response( [ 'bookedAt' => $at, 'bookedBy' => (string) $operator['name'] ] );
}

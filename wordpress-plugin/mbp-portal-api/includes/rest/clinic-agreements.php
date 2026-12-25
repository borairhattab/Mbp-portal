<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   AVTAL MED KLINIKER: REST-rutter (se includes/clinic-agreements.php)
   /agreements/*          personalen (bara ägare): mall, skicka (signerar för Galenius Health AB), påminn, återkalla
   /clinic/agreements/*   klinikens yta: läsa avtalet och signera med SMS-kod (bara den utsedda personen, aldrig personal)
   ============================================================= */

function mbp_portal_register_clinic_agreement_routes(): void {
    $ns = 'mbp/v1';
    $r = function ( string $route, string $method, string $cb, string $perm ) use ( $ns ) {
        register_rest_route( $ns, $route, [ 'methods' => $method, 'callback' => $cb, 'permission_callback' => $perm ] );
    };
    $r( '/agreements',                                  'GET',  'mbp_agr_staff_list',     'mbp_portal_agare_required' );
    $r( '/agreements/template',                         'POST', 'mbp_agr_staff_template', 'mbp_portal_agare_required' );
    $r( '/agreements/send',                             'POST', 'mbp_agr_staff_send',     'mbp_portal_agare_required' );
    $r( '/agreements/(?P<id>\d+)/withdraw',             'POST', 'mbp_agr_staff_withdraw', 'mbp_portal_agare_required' );
    $r( '/agreements/(?P<id>\d+)/remind',               'POST', 'mbp_agr_staff_remind',   'mbp_portal_agare_required' );
    $r( '/clinic/agreements',                           'GET',  'mbp_agr_clinic_list',    'mbp_clinic_auth_required' );
    $r( '/clinic/agreements/(?P<id>\d+)/code',          'POST', 'mbp_agr_clinic_code',    'mbp_clinic_auth_required' );
    $r( '/clinic/agreements/(?P<id>\d+)/sign',          'POST', 'mbp_agr_clinic_sign',    'mbp_clinic_auth_required' );
}

/* ---------------- Personalen ---------------- */

function mbp_agr_staff_list( WP_REST_Request $req ) {
    global $wpdb;
    $rows = $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}mbp_clinic_agreements ORDER BY id DESC LIMIT 200", ARRAY_A ) ?: [];
    $names = [];
    foreach ( mbp_clinic_all() as $c ) $names[ (int) $c['id'] ] = $c;
    return rest_ensure_response( [
        'company'    => MBP_AGR_COMPANY,
        'template'   => mbp_agr_template(),
        'draftBody'  => mbp_agr_draft_body(),
        'counterparties' => (object) mbp_agr_counterparties(),
        'agreements' => array_map( fn( $a ) => mbp_agr_format( $a, $names[ (int) $a['clinic_id'] ] ?? null ), $rows ),
    ] );
}

function mbp_agr_staff_template( WP_REST_Request $req ) {
    $operator = mbp_portal_get_current_user();
    $title = mb_substr( trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $req->get_param( 'title' ) ) ) ), 0, 200 );
    $body  = mbp_agr_clean_text( $req->get_param( 'body' ) );
    if ( mb_strlen( $body ) > MBP_AGR_MAX_BODY ) return mbp_clinic_err( 'mbp_agr_long', 'Avtalstexten är för lång.' );
    update_option( 'mbp_agr_template', wp_json_encode( [
        'title' => $title, 'body' => $body, 'updatedAt' => current_time( 'mysql' ), 'updatedBy' => (string) $operator['name'],
    ], JSON_UNESCAPED_UNICODE ), false );
    return rest_ensure_response( mbp_agr_template() );
}

/** Länk som öppnar klinikportalen direkt på Avtal-fliken (efter inloggning). Inget hemligt i länken: man måste logga in för att se avtalet. */
function mbp_agr_link( int $agreement_id ): string {
    return add_query_arg( 'avtal', $agreement_id, home_url( '/klinik/' ) );
}

/** SMS till signeraren när ett avtal väntar, med länk som öppnar avtalet efter inloggning. */
function mbp_agr_notify_sms( array $user, int $agreement_id ) {
    $mobile = (string) $user['mobile'];
    if ( $mobile === '' ) return new WP_Error( 'no_mobile', 'Saknar mobilnummer.' );
    return mbp_clinic_send_sms( $mobile, 'Du har ett avtal från ' . MBP_AGR_COMPANY . ' att signera. Öppna länken, logga in så öppnas avtalet: ' . mbp_agr_link( $agreement_id ), null, false );
}

/**
 * Mejl till klinikens mejladress (klinikanvändarna har ingen egen mejladress) med knapp som öppnar avtalet efter inloggning.
 * Själva avtalstexten finns inte i mejlet. Returnerar true om mejlet gick iväg, false om adress saknas eller utskicket misslyckades.
 */
function mbp_agr_notify_mail( array $a, array $user ): bool {
    $clinic = mbp_clinic_get( (int) $a['clinic_id'] );
    if ( ! $clinic || ! is_email( (string) $clinic['email'] ) || ! function_exists( 'WC' ) ) return false;
    $url  = mbp_agr_link( (int) $a['id'] );
    $name = (string) ( $a['signer_name'] ?: mbp_clinic_user_label( $user ) );
    $html  = '<p style="margin:0 0 14px">Hej!</p>';
    $html .= '<p style="margin:0 0 14px">' . esc_html( MBP_AGR_COMPANY ) . ' har skickat ett avtal till er klinik: <b>' . esc_html( (string) $a['title'] ) . '</b>. Avtalet ska signeras av <b>' . esc_html( $name ) . '</b>.</p>';
    $html .= '<p style="margin:0 0 18px">Klicka på knappen, logga in i klinikportalen med användarnamn, lösenord och SMS-kod, så öppnas avtalet. Signeringen sker med en SMS-kod som skickas till signerarens mobil.</p>';
    $html .= '<p style="margin:0 0 18px"><a href="' . esc_url( $url ) . '" style="display:inline-block;background:#0d6b6e;color:#fff;text-decoration:none;padding:12px 22px;border-radius:8px;font-weight:600">Öppna avtalet</a></p>';
    $html .= '<p style="margin:0;font-size:12.5px;color:#5b6b70">Fungerar inte knappen? Kopiera adressen: ' . esc_html( $url ) . '</p>';
    $mailer = WC()->mailer();
    return (bool) $mailer->send( (string) $clinic['email'], 'Avtal att signera från ' . MBP_AGR_COMPANY, $mailer->wrap_message( 'Avtal att signera', $html ), [ 'Content-Type: text/html; charset=UTF-8' ] );
}

/**
 * Skickar ett avtal till en klinik. Att ägaren klickar "Skicka avtal" (med ikryssad bekräftelse) ÄR ägarens elektroniska signatur
 * för Galenius Health AB. Texten fryses här: senare ändringar i mallen påverkar inte avtalet.
 */
function mbp_agr_staff_send( WP_REST_Request $req ) {
    global $wpdb;
    $operator = mbp_portal_get_current_user();
    if ( ! filter_var( $req->get_param( 'confirm' ), FILTER_VALIDATE_BOOLEAN ) ) {
        return mbp_clinic_err( 'mbp_agr_confirm', 'Bekräfta att du signerar avtalet för ' . MBP_AGR_COMPANY . ' och skickar det.' );
    }
    $clinic = mbp_clinic_get( (int) $req->get_param( 'clinicId' ) );
    if ( ! $clinic || ! (int) $clinic['active'] ) return mbp_clinic_err( 'mbp_clinic_not_found', 'Kliniken finns inte eller är avaktiverad.', 404 );
    $user = mbp_clinic_user_get( (int) $req->get_param( 'userId' ) );
    if ( ! $user || (int) $user['clinic_id'] !== (int) $clinic['id'] || $user['status'] !== 'active' ) {
        return mbp_clinic_err( 'mbp_agr_signer', 'Välj en aktiv användare på kliniken som ska signera.' );
    }
    if ( (string) $user['mobile'] === '' ) return mbp_clinic_err( 'mbp_agr_signer', 'Användaren saknar mobilnummer, och behöver det för SMS-koden.' );

    $cp = [
        'name'    => mb_substr( trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $req->get_param( 'counterpartyName' ) ) ) ), 0, 200 ),
        'org'     => mb_substr( trim( preg_replace( '/[^0-9\-]/', '', (string) $req->get_param( 'counterpartyOrg' ) ) ), 0, 32 ),
        'address' => mb_substr( trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $req->get_param( 'counterpartyAddress' ) ) ) ), 0, 255 ),
    ];
    if ( $cp['name'] === '' || $cp['org'] === '' || $cp['address'] === '' ) return mbp_clinic_err( 'mbp_agr_party', 'Fyll i klinikens bolagsnamn, organisationsnummer och adress.' );
    $cp['signer'] = mbp_clinic_user_label( $user );

    $t = mbp_agr_template();
    if ( $t['title'] === '' || mb_strlen( $t['body'] ) < 100 ) return mbp_clinic_err( 'mbp_agr_template', 'Skriv och spara avtalstexten först.' );
    $t['title'] = mbp_agr_fill( $t['title'], $cp );
    $t['body']  = mbp_agr_fill( $t['body'], $cp );
    if ( strpos( $t['title'] . $t['body'], '{{' ) !== false ) return mbp_clinic_err( 'mbp_agr_placeholder', 'Texten innehåller en okänd platshållare med dubbla klamrar. Rätta den och spara först.' );
    $ph = mbp_agr_placeholders( $t['body'] . ' ' . $t['title'] );
    if ( $ph ) return mbp_clinic_err( 'mbp_agr_placeholder', 'Texten innehåller platshållare som inte är ifyllda: ' . implode( ' ', array_slice( $ph, 0, 5 ) ) . '. Fyll i dem och spara först.' );

    $dupe = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}mbp_clinic_agreements WHERE clinic_id = %d AND signer_user_id = %d AND status = 'sent'", (int) $clinic['id'], (int) $user['id']
    ) );
    if ( $dupe > 0 ) return mbp_clinic_err( 'mbp_agr_dupe', 'Det finns redan ett skickat avtal till den personen som inte är signerat. Återkalla det först.', 409 );

    $now = current_time( 'mysql' );
    $ok = $wpdb->insert( "{$wpdb->prefix}mbp_clinic_agreements", [
        'clinic_id' => (int) $clinic['id'], 'signer_user_id' => (int) $user['id'], 'signer_name' => mbp_clinic_user_label( $user ),
        'counterparty_name' => $cp['name'], 'counterparty_org' => $cp['org'], 'counterparty_address' => $cp['address'],
        'title' => $t['title'], 'body' => $t['body'], 'body_hash' => mbp_agr_hash( $t['title'], $t['body'] ), 'status' => 'sent',
        'sent_at' => $now, 'sent_by_staff_id' => (int) $operator['id'], 'sent_by_name' => (string) $operator['name'],
        'sent_ip' => mbp_portal_get_client_ip(), 'sent_ua' => mbp_agr_user_agent(),
    ] );
    if ( ! $ok ) return mbp_clinic_err( 'mbp_agr_db', 'Kunde inte spara avtalet.', 500 );
    $id = (int) $wpdb->insert_id;
    mbp_agr_save_counterparty( (int) $clinic['id'], $cp );
    mbp_clinic_audit( null, 'AGREEMENT_SENT', null, '#' . $id . ' till ' . mbp_clinic_user_label( $user ) . ', signerat av ' . $operator['name'], (int) $clinic['id'], 'staff:' . $operator['name'] );

    $new = mbp_agr_get( $id );
    $sms = mbp_agr_notify_sms( $user, $id );
    $mail = mbp_agr_notify_mail( $new, $user );
    return rest_ensure_response( [ 'id' => $id, 'smsSent' => ! is_wp_error( $sms ), 'mailSent' => $mail, 'agreement' => mbp_agr_format( $new, $clinic ) ] );
}

function mbp_agr_staff_withdraw( WP_REST_Request $req ) {
    global $wpdb;
    $operator = mbp_portal_get_current_user();
    $a = mbp_agr_get( (int) $req['id'] );
    if ( ! $a ) return mbp_clinic_err( 'mbp_agr_not_found', 'Avtalet finns inte.', 404 );
    $n = $wpdb->query( $wpdb->prepare(
        "UPDATE {$wpdb->prefix}mbp_clinic_agreements SET status = 'withdrawn', withdrawn_at = %s, withdrawn_by = %s WHERE id = %d AND status = 'sent'",
        current_time( 'mysql' ), (string) $operator['name'], (int) $a['id']
    ) );
    if ( (int) $n !== 1 ) return mbp_clinic_err( 'mbp_agr_state', 'Bara ett avtal som väntar på signering kan återkallas.', 409 );
    mbp_clinic_audit( null, 'AGREEMENT_WITHDRAWN', null, '#' . (int) $a['id'], (int) $a['clinic_id'], 'staff:' . $operator['name'] );
    return rest_ensure_response( [ 'ok' => true ] );
}

function mbp_agr_staff_remind( WP_REST_Request $req ) {
    $a = mbp_agr_get( (int) $req['id'] );
    if ( ! $a || $a['status'] !== 'sent' ) return mbp_clinic_err( 'mbp_agr_state', 'Bara ett avtal som väntar på signering kan påminnas.', 409 );
    $user = mbp_clinic_user_get( (int) $a['signer_user_id'] );
    if ( ! $user || $user['status'] !== 'active' ) return mbp_clinic_err( 'mbp_agr_signer', 'Personen som ska signera är inte aktiv.' );
    $key = 'mbp_agr_remind_' . (int) $a['id'];
    if ( get_transient( $key ) ) return mbp_clinic_err( 'mbp_agr_rate', 'En påminnelse skickades nyss. Vänta en stund.', 429 );
    $sms = mbp_agr_notify_sms( $user, (int) $a['id'] );
    if ( is_wp_error( $sms ) ) return mbp_clinic_err( 'mbp_agr_sms', 'Kunde inte skicka SMS just nu.', 502 );
    $mail = mbp_agr_notify_mail( $a, $user );
    set_transient( $key, 1, 15 * MINUTE_IN_SECONDS );
    return rest_ensure_response( [ 'ok' => true, 'mailSent' => $mail ] );
}

/* ---------------- Kliniken ---------------- */

function mbp_agr_clinic_list( WP_REST_Request $req ) {
    global $wpdb;
    $user = mbp_clinic_current_user();
    $cid  = (int) $user['clinic_id'];
    $clinic = mbp_clinic_get( $cid );
    $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}mbp_clinic_agreements WHERE clinic_id = %d AND status <> 'withdrawn' ORDER BY id DESC LIMIT 50", $cid ), ARRAY_A ) ?: [];
    $out = [];
    foreach ( $rows as $a ) {
        $f = mbp_agr_format( $a, $clinic );
        $f['canSign'] = empty( $user['staff_id'] ) && $a['status'] === 'sent' && (int) $a['signer_user_id'] === (int) $user['id'];
        unset( $f['sentIp'], $f['signedIp'] );
        $out[] = $f;
    }
    return rest_ensure_response( [ 'agreements' => $out, 'pending' => count( array_filter( $out, fn( $f ) => $f['canSign'] ) ) ] );
}

/** Hämtar avtalet som den inloggade användaren faktiskt får signera, annars ett fel. Personal kan aldrig signera. */
function mbp_agr_signable( int $id, array $user ) {
    if ( ! empty( $user['staff_id'] ) ) return mbp_clinic_err( 'mbp_agr_staff', 'Personal kan inte signera för kliniken. Det görs av den utsedda personen på kliniken.', 403 );
    $a = mbp_agr_get( $id );
    if ( ! $a || (int) $a['clinic_id'] !== (int) $user['clinic_id'] ) return mbp_clinic_err( 'mbp_agr_not_found', 'Avtalet finns inte.', 404 );
    if ( (int) $a['signer_user_id'] !== (int) $user['id'] ) return mbp_clinic_err( 'mbp_agr_not_you', 'Avtalet ska signeras av ' . $a['signer_name'] . '.', 403 );
    if ( $a['status'] !== 'sent' ) return mbp_clinic_err( 'mbp_agr_state', $a['status'] === 'signed' ? 'Avtalet är redan signerat.' : 'Avtalet är återkallat.', 409 );
    return $a;
}

/** Skickar en engångskod med SMS till den utsedda personens mobil. Max 3 per timme. */
function mbp_agr_clinic_code( WP_REST_Request $req ) {
    $user = mbp_clinic_current_user();
    $a = mbp_agr_signable( (int) $req['id'], $user );
    if ( is_wp_error( $a ) ) return $a;
    $mobile = (string) $user['mobile'];
    if ( $mobile === '' ) return mbp_clinic_err( 'mbp_clinic_no_mobile', 'Ditt konto har inget mobilnummer. Kontakta Nipt Online.' );
    $rkey  = 'mbp_agr_codecount_' . (int) $user['id'];
    $count = (int) get_transient( $rkey );
    if ( $count >= 3 ) return mbp_clinic_err( 'mbp_agr_rate', 'För många SMS-koder den senaste timmen. Vänta en stund.', 429 );
    $code = str_pad( (string) random_int( 0, 999999 ), 6, '0', STR_PAD_LEFT );
    $sent = mbp_clinic_send_sms( $mobile, 'Din kod för att signera avtalet med ' . MBP_AGR_COMPANY . ': ' . $code . '. Gäller i 10 minuter. Dela den inte med någon.', null, false );
    if ( is_wp_error( $sent ) ) return mbp_clinic_err( 'mbp_clinic_sms_failed', 'Kunde inte skicka SMS just nu. Försök igen om en stund.', 502 );
    set_transient( $rkey, $count + 1, HOUR_IN_SECONDS );
    set_transient( 'mbp_agr_code_' . (int) $a['id'] . '_' . (int) $user['id'], [ 'hash' => mbp_agr_code_hash( $code, (int) $a['id'], (int) $user['id'] ), 'attempts' => 0 ], MBP_AGR_CODE_TTL );
    mbp_clinic_audit( $user, 'AGREEMENT_CODE_SENT', null, '#' . (int) $a['id'] );
    return rest_ensure_response( [ 'ok' => true, 'mobileMasked' => mbp_clinic_mask_mobile( $mobile ) ] );
}

function mbp_agr_clinic_sign( WP_REST_Request $req ) {
    global $wpdb;
    $user = mbp_clinic_current_user();
    $a = mbp_agr_signable( (int) $req['id'], $user );
    if ( is_wp_error( $a ) ) return $a;
    if ( ! filter_var( $req->get_param( 'accept' ), FILTER_VALIDATE_BOOLEAN ) ) {
        return mbp_clinic_err( 'mbp_agr_accept', 'Bekräfta att du har läst och godkänner avtalet.' );
    }
    $code = preg_replace( '/\D/', '', (string) $req->get_param( 'code' ) );
    $ckey = 'mbp_agr_code_' . (int) $a['id'] . '_' . (int) $user['id'];
    $st   = get_transient( $ckey );
    if ( ! is_array( $st ) ) return mbp_clinic_err( 'mbp_agr_nocode', 'Be om en ny SMS-kod. Koden har gått ut eller har inte skickats.', 422 );
    if ( (int) $st['attempts'] >= 5 ) {
        delete_transient( $ckey );
        return mbp_clinic_err( 'mbp_agr_nocode', 'För många felaktiga koder. Be om en ny kod.', 429 );
    }
    if ( strlen( $code ) !== 6 || ! hash_equals( (string) $st['hash'], mbp_agr_code_hash( $code, (int) $a['id'], (int) $user['id'] ) ) ) {
        $st['attempts'] = (int) $st['attempts'] + 1;
        set_transient( $ckey, $st, MBP_AGR_CODE_TTL );
        mbp_clinic_audit( $user, 'AGREEMENT_CODE_FAILED', null, '#' . (int) $a['id'] );
        return mbp_clinic_err( 'mbp_agr_bad_code', 'Felaktig kod. Försök igen.', 422 );
    }
    delete_transient( $ckey );

    // Atomärt: bara ett avtal som fortfarande väntar kan signeras, och bara en gång.
    $n = $wpdb->query( $wpdb->prepare(
        "UPDATE {$wpdb->prefix}mbp_clinic_agreements SET status = 'signed', signed_at = %s, signed_ip = %s, signed_ua = %s, signed_username = %s, signed_mobile_masked = %s WHERE id = %d AND status = 'sent' AND signer_user_id = %d",
        current_time( 'mysql' ), mbp_portal_get_client_ip(), mbp_agr_user_agent(), (string) $user['username'], mbp_clinic_mask_mobile( (string) $user['mobile'] ), (int) $a['id'], (int) $user['id']
    ) );
    if ( (int) $n !== 1 ) return mbp_clinic_err( 'mbp_agr_state', 'Avtalet gick inte att signera (det kan redan vara signerat eller återkallat).', 409 );

    $signed = mbp_agr_get( (int) $a['id'] );
    mbp_clinic_audit( $user, 'AGREEMENT_SIGNED', null, '#' . (int) $a['id'] . ' ' . mb_substr( (string) $a['body_hash'], 0, 12 ) );
    $mailed = mbp_agr_send_signed_copies( $signed );
    $f = mbp_agr_format( $signed, mbp_clinic_get( (int) $user['clinic_id'] ) );
    $f['canSign'] = false; unset( $f['sentIp'], $f['signedIp'] );
    return rest_ensure_response( [ 'agreement' => $f, 'mailedTo' => count( $mailed ) ] );
}

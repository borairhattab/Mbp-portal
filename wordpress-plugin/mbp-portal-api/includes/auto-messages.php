<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   AUTOMATISKA UTSKICK TILL PATIENTER (niptonline)
   Inställningar i portalen: Inställningar -> Automatiska utskick (bara ägare).

   Tre utskick, alla knutna till ögonblicket då patientens "Ditt provkit är på väg"-mejl skickas:
     1. Kit-SMS      – direkt, med portallänk (kortlänk). Byggt i niptonline-shortlink.php, text/på-av styrs härifrån.
     2. Läkarmeddelande – i chatten, N dagar efter kit-skick kl. HH:MM. Ger patienten vanlig notis (mejl).
     3. Påminnelse-SMS  – N dagar efter kit-skick kl. HH:MM. Text väljs efter om hälsodeklarationen är ifylld.

   Tid räknas från kit-skicket (inte köpet), i WP:s tidszon (Europe/Stockholm). Schemaläggs i WooCommerces
   Action Scheduler när kit-mejlet går ut; ändrade inställningar gäller alltså NYA kit-skick. Kill switch
   (master + per utskick) kontrolleras igen när jobbet körs. Alla utskick sker högst en gång per order.
   Beställningar där kitet redan skickats får aldrig något retroaktivt.

   Platshållare i texterna: {förnamn} och {länk} (länk bara i SMS).
   ============================================================= */

define( 'MBP_AM_OPTION', 'mbp_auto_messages' );
define( 'MBP_AM_GROUP', 'mbp-auto-messages' );

function mbp_am_defaults(): array {
    return [
        'enabled'      => true,   // huvudbrytare för ALLA automatiska utskick (inkl. kit-SMS)
        'kitSms'       => [
            'enabled' => true,
            'text'    => "Hej {förnamn}!\nDitt provkit är nu på väg. Du behöver fylla i en hälsodeklaration i patientportalen, följ länken:\n{länk}\nVänliga hälsningar\nNipt Online",
        ],
        'doctorMsg'    => [
            'enabled' => false,
            'day'     => 1,
            'time'    => '10:00',
            'text'    => "Hej {förnamn}!\nJag är din ansvariga läkare hos Nipt Online. Här är de tre viktigaste sakerna inför ditt test:\n1. Fyll i hälsodeklarationen här i portalen i god tid innan provtagningen. Det tar bara ett par minuter.\n2. Ta provet på en klinik och rapportera provtagningsdag här i portalen efteråt.\n3. Lämna kitet hos ett PostNord-ombud. Det går inte att posta det i en brevlåda.\nHör av dig här i chatten om du har några frågor.\nAnsvarig läkare, Nipt Online",
        ],
        'reminderSms'  => [
            'enabled'      => false,
            'day'          => 3,
            'time'         => '10:00',
            'textHd'       => "Hej {förnamn}! Glöm inte att fylla i din hälsodeklaration inför provtagningen. Det tar bara ett par minuter:\n{länk}\nVänliga hälsningar\nNipt Online",
            'textSampling' => "Hej {förnamn}! När du har lämnat ditt prov behöver du rapportera provtagningsdag här i portalen:\n{länk}\nVänliga hälsningar\nNipt Online",
        ],
    ];
}

function mbp_am_get(): array {
    $d = mbp_am_defaults();
    $s = get_option( MBP_AM_OPTION, [] );
    if ( ! is_array( $s ) ) $s = [];
    $out = $d;
    $out['enabled'] = array_key_exists( 'enabled', $s ) ? (bool) $s['enabled'] : $d['enabled'];
    foreach ( [ 'kitSms', 'doctorMsg', 'reminderSms' ] as $k ) {
        if ( isset( $s[ $k ] ) && is_array( $s[ $k ] ) ) $out[ $k ] = array_merge( $d[ $k ], $s[ $k ] );
    }
    return $out;
}

/** Validerar och rensar inkommande inställningar. Returnerar [rensade, fel|null]. */
function mbp_am_sanitize( array $in ): array {
    $d   = mbp_am_defaults();
    $out = $d;
    $out['enabled'] = array_key_exists( 'enabled', $in ) ? (bool) $in['enabled'] : true;

    $text = function ( $v, int $max ) {
        $v = str_replace( "\r", '', (string) $v );
        $v = trim( wp_strip_all_tags( $v ) );
        return mb_substr( $v, 0, $max );
    };
    $day  = function ( $v ) { $n = (int) $v; return max( 0, min( 90, $n ) ); };
    $time = function ( $v ) { return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', (string) $v ) ? (string) $v : '10:00'; };

    $kit = (array) ( $in['kitSms'] ?? [] );
    $out['kitSms'] = [ 'enabled' => ! empty( $kit['enabled'] ), 'text' => $text( $kit['text'] ?? $d['kitSms']['text'], 600 ) ];

    $doc = (array) ( $in['doctorMsg'] ?? [] );
    $out['doctorMsg'] = [
        'enabled' => ! empty( $doc['enabled'] ),
        'day'     => $day( $doc['day'] ?? $d['doctorMsg']['day'] ),
        'time'    => $time( $doc['time'] ?? $d['doctorMsg']['time'] ),
        'text'    => $text( $doc['text'] ?? $d['doctorMsg']['text'], 3000 ),
    ];

    $rem = (array) ( $in['reminderSms'] ?? [] );
    $out['reminderSms'] = [
        'enabled'      => ! empty( $rem['enabled'] ),
        'day'          => $day( $rem['day'] ?? $d['reminderSms']['day'] ),
        'time'         => $time( $rem['time'] ?? $d['reminderSms']['time'] ),
        'textHd'       => $text( $rem['textHd'] ?? $d['reminderSms']['textHd'], 600 ),
        'textSampling' => $text( $rem['textSampling'] ?? $d['reminderSms']['textSampling'], 600 ),
    ];

    // Ett påslaget utskick måste ha text, och SMS måste ha en länk (annars kan patienten inte göra något).
    if ( $out['kitSms']['enabled'] ) {
        if ( $out['kitSms']['text'] === '' ) return [ $out, 'Kit-SMS:et saknar text.' ];
        if ( strpos( $out['kitSms']['text'], '{länk}' ) === false ) return [ $out, 'Kit-SMS:et måste innehålla {länk}.' ];
    }
    if ( $out['doctorMsg']['enabled'] && $out['doctorMsg']['text'] === '' ) return [ $out, 'Läkarmeddelandet saknar text.' ];
    if ( $out['reminderSms']['enabled'] ) {
        foreach ( [ 'textHd' => 'påminnelsen om hälsodeklarationen', 'textSampling' => 'påminnelsen om provtagningen' ] as $k => $label ) {
            if ( $out['reminderSms'][ $k ] === '' ) return [ $out, 'Texten för ' . $label . ' saknas.' ];
            if ( strpos( $out['reminderSms'][ $k ], '{länk}' ) === false ) return [ $out, 'Texten för ' . $label . ' måste innehålla {länk}.' ];
        }
    }
    return [ $out, null ];
}

add_action( 'rest_api_init', function () {
    register_rest_route( 'mbp/v1', '/settings/auto-messages', [
        [ 'methods' => 'GET', 'callback' => 'mbp_am_route_get', 'permission_callback' => 'mbp_portal_agare_required' ],
        [ 'methods' => 'PUT', 'callback' => 'mbp_am_route_put', 'permission_callback' => 'mbp_portal_agare_required' ],
    ] );
} );

function mbp_am_route_get( WP_REST_Request $req ): WP_REST_Response {
    return rest_ensure_response( [ 'settings' => mbp_am_get(), 'defaults' => mbp_am_defaults() ] );
}

function mbp_am_route_put( WP_REST_Request $req ) {
    $in = $req->get_json_params();
    if ( ! is_array( $in ) ) return new WP_Error( 'mbp_bad_request', 'Ogiltig begäran.', [ 'status' => 400 ] );
    [ $clean, $err ] = mbp_am_sanitize( $in );
    if ( $err ) return new WP_Error( 'mbp_bad_request', $err, [ 'status' => 400 ] );
    update_option( MBP_AM_OPTION, $clean, false );
    $op = mbp_portal_get_current_user();
    if ( $op ) mbp_portal_write_extended_log( 'AUTOMATISKA-UTSKICK-ANDRADE', 0, $op );
    return rest_ensure_response( [ 'settings' => mbp_am_get() ] );
}

/* ---------- Test-SMS till ägarens egen mobil ---------- */

add_action( 'rest_api_init', function () {
    register_rest_route( 'mbp/v1', '/settings/auto-messages/test-sms', [
        'methods' => 'POST', 'callback' => 'mbp_am_route_test_sms', 'permission_callback' => 'mbp_portal_agare_required',
    ] );
} );

/**
 * Skickar texten (som den står i redigeraren, även osparad) som SMS till ett nummer ägaren anger, ifyllt med exempeldata
 * ({förnamn} = Anna, {länk} = en exempellänk som INTE är kopplad till någon order). Samma avsändare som riktiga SMS.
 * Begränsat till 10 test-SMS per timme och användare. Inget kopplas till någon order eller patient.
 */
function mbp_am_route_test_sms( WP_REST_Request $req ) {
    $in    = (array) $req->get_json_params();
    $text  = str_replace( "\r", '', trim( wp_strip_all_tags( (string) ( $in['text'] ?? '' ) ) ) );
    $phone = function_exists( 'mbp_tel_normalize' ) ? mbp_tel_normalize( (string) ( $in['phone'] ?? '' ), true ) : null;
    if ( ! $phone ) return new WP_Error( 'mbp_bad_request', 'Ange ett giltigt mobilnummer, till exempel 0701234567.', [ 'status' => 400 ] );
    if ( $text === '' || mb_strlen( $text ) > 600 ) return new WP_Error( 'mbp_bad_request', 'Texten saknas eller är för lång.', [ 'status' => 400 ] );
    if ( ! function_exists( 'mbp_tel_creds' ) || mbp_tel_creds() === null ) return new WP_Error( 'mbp_no_sms', '46elks är inte kopplat.', [ 'status' => 500 ] );

    $op  = mbp_portal_get_current_user();
    $key = 'mbp_am_testsms_' . (int) ( $op['id'] ?? 0 );
    $n   = (int) get_transient( $key );
    if ( $n >= 10 ) return new WP_Error( 'mbp_rate', 'Du har skickat 10 test-SMS den senaste timmen. Vänta en stund.', [ 'status' => 429 ] );
    set_transient( $key, $n + 1, HOUR_IN_SECONDS );

    // Exempellänk med samma längd som en riktig kortlänk (8 tecken). Leder till "ogiltig länk", inte till någon order.
    $link = rtrim( MBP_NIPTONLINE_ORIGIN, '/' ) . '/p/' . mbp_nipt_short_make_code();
    $msg  = str_replace( [ '{förnamn}', '{länk}' ], [ 'Anna', $link ], $text );

    $res = mbp_tel_elks( 'POST', '/sms', [ 'from' => mbp_tel_sms_sender(), 'to' => $phone, 'message' => $msg ] );
    if ( is_wp_error( $res ) ) return new WP_Error( 'mbp_sms_failed', $res->get_error_message(), [ 'status' => 502 ] );
    if ( $op ) mbp_portal_write_extended_log( 'AUTOMATISKA-UTSKICK-TEST-SMS', 0, $op );
    return rest_ensure_response( [ 'ok' => true, 'to' => $phone, 'length' => mb_strlen( $msg ) ] );
}

/* ---------- Text och tid ---------- */

/** Fyller i {förnamn} och {länk}. Saknas förnamnet tas även mellanslaget före bort ("Hej !" -> "Hej!"). */
function mbp_am_render( string $tpl, WC_Order $order, string $link = '' ): string {
    $name = function_exists( 'mbp_tel_sms_first_name' ) ? mbp_tel_sms_first_name( (string) $order->get_billing_first_name() ) : '';
    if ( $name === '' ) $tpl = str_replace( ' {förnamn}', '', $tpl );
    return str_replace( [ '{förnamn}', '{länk}' ], [ $name, $link ], $tpl );
}

/** Tidpunkt: $day dagar efter nu, kl. $time i WP:s tidszon. Redan passerad tid (dag 0) -> om 5 minuter. */
function mbp_am_timestamp( int $day, string $time ): int {
    $tz  = wp_timezone();
    $now = new DateTimeImmutable( 'now', $tz );
    [ $h, $m ] = array_map( 'intval', explode( ':', $time ) );
    $t = $now->modify( '+' . $day . ' days' )->setTime( $h, $m, 0 );
    return max( $t->getTimestamp(), time() + 300 );
}

/* ---------- Schemaläggning (anropas när kit-mejlet går ut) ---------- */

function mbp_am_schedule_for_order( WC_Order $order ): void {
    try {
        $cfg = mbp_am_get();
        if ( ! $cfg['enabled'] || $order->get_meta( '_mbp_brand' ) !== 'niptonline' ) return;
        $jobs = [
            [ 'doctorMsg',   'mbp_am_run_doctor_message', 'Läkarmeddelande' ],
            [ 'reminderSms', 'mbp_am_run_reminder_sms',   'Påminnelse-SMS' ],
        ];
        foreach ( $jobs as [ $key, $hook, $label ] ) {
            if ( empty( $cfg[ $key ]['enabled'] ) ) continue;
            if ( $key === 'doctorMsg' && $order->get_meta( '_mbp_am_doctor_msg_blocked_at' ) ) continue;   // manuell spärr per order
            $ts = mbp_am_timestamp( (int) $cfg[ $key ]['day'], (string) $cfg[ $key ]['time'] );
            if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( $hook, [ $order->get_id() ], MBP_AM_GROUP ) ) continue;
            if ( function_exists( 'as_schedule_single_action' ) ) {
                as_schedule_single_action( $ts, $hook, [ $order->get_id() ], MBP_AM_GROUP );
            } else {
                wp_schedule_single_event( $ts, $hook, [ $order->get_id() ] );
            }
            $order->add_order_note( sprintf( '%s schemalagt till %s.', $label, wp_date( 'Y-m-d H:i', $ts ) ), false );
        }
    } catch ( \Throwable $e ) {
        // Får aldrig stoppa kit-mejlet.
    }
}

add_action( 'mbp_am_run_doctor_message', 'mbp_am_run_doctor_message' );
add_action( 'mbp_am_run_reminder_sms',   'mbp_am_run_reminder_sms' );

/** Gemensamma spärrar vid körning. Returnerar ordern eller null. */
function mbp_am_order_if_ok( $order_id ): ?WC_Order {
    $o = wc_get_order( (int) $order_id );
    if ( ! $o || is_a( $o, 'WC_Order_Refund' ) ) return null;
    if ( $o->get_meta( '_mbp_brand' ) !== 'niptonline' ) return null;
    if ( in_array( $o->get_status(), [ 'cancelled', 'refunded', 'failed', 'trash' ], true ) ) return null;
    if ( $o->get_meta( '_mbp_nipt_closed_at' ) || $o->get_meta( '_mbp_pv_data_deleted_at' ) ) return null;
    return $o;
}

function mbp_am_sender_user_id(): ?int {
    global $wpdb;
    $id = $wpdb->get_var( "SELECT id FROM {$wpdb->prefix}mbp_portal_users WHERE role='agare' AND status='active' ORDER BY id ASC LIMIT 1" );
    return $id ? (int) $id : null;
}

function mbp_am_run_doctor_message( $order_id ): void {
    try {
        $cfg = mbp_am_get();
        if ( ! $cfg['enabled'] || empty( $cfg['doctorMsg']['enabled'] ) ) return;
        $o = mbp_am_order_if_ok( $order_id );
        if ( ! $o || $o->get_meta( '_mbp_am_doctor_msg_at' ) || $o->get_meta( '_mbp_am_doctor_msg_blocked_at' ) ) return;
        $no_tpl = function_exists( 'mbp_mt_sms_template' ) ? mbp_mt_sms_template( $o, 'doctorMsg' ) : null;
        $text = mbp_am_render( $no_tpl ?? (string) $cfg['doctorMsg']['text'], $o );
        if ( trim( $text ) === '' ) return;
        $enc = mbp_portal_encrypt_message( $text );
        if ( ! $enc ) { $o->add_order_note( 'Läkarmeddelandet skickades inte: krypteringsnyckeln saknas.', false ); return; }

        $o->update_meta_data( '_mbp_am_doctor_msg_at', current_time( 'mysql' ) );   // före sändning: aldrig dubbelt
        $o->update_meta_data( '_mbp_message_thread_status', 'open' );
        $o->save();
        mbp_portal_insert_message( $o->get_id(), 'staff', mbp_am_sender_user_id(), $enc );
        if ( function_exists( 'mbp_portal_notify_patient_new_message' ) ) mbp_portal_notify_patient_new_message( $o );
        $o->add_order_note( 'Automatiskt läkarmeddelande skickat i chatten (patienten fick vanlig mejlnotis).', false );
    } catch ( \Throwable $e ) {
        // vid fel: inget skickat, ingen markering behålls av misstag
    }
}

function mbp_am_run_reminder_sms( $order_id ): void {
    try {
        $cfg = mbp_am_get();
        if ( ! $cfg['enabled'] || empty( $cfg['reminderSms']['enabled'] ) ) return;
        $o = mbp_am_order_if_ok( $order_id );
        if ( ! $o || $o->get_meta( '_mbp_am_reminder_sms_at' ) ) return;
        if ( $o->get_meta( '_mbp_sampling_status' ) === 'submitted' ) return;          // provtagningen redan rapporterad
        if ( ! function_exists( 'mbp_tel_order_phone' ) || mbp_tel_creds() === null ) return;
        $to = mbp_tel_order_phone( $o, true );
        if ( ! $to ) { $o->add_order_note( 'Påminnelse-SMS skickades inte: ordern saknar ett giltigt mobilnummer.', false ); return; }
        $link = function_exists( 'mbp_nipt_short_link_for_order' ) ? mbp_nipt_short_link_for_order( $o ) : null;
        if ( ! $link ) { $o->add_order_note( 'Påminnelse-SMS skickades inte: ingen aktiv portallänk.', false ); return; }

        $hd_done = in_array( $o->get_meta( '_mbp_hd_status' ), [ 'submitted', 'deleted' ], true );
        $tpl  = (string) ( $hd_done ? $cfg['reminderSms']['textSampling'] : $cfg['reminderSms']['textHd'] );
        $no_tpl = function_exists( 'mbp_mt_sms_template' ) ? mbp_mt_sms_template( $o, $hd_done ? 'reminderSampling' : 'reminderHd' ) : null;
        if ( $no_tpl !== null ) $tpl = $no_tpl;
        $text = mbp_am_render( $tpl, $o, $link );
        if ( trim( $text ) === '' ) return;

        $o->update_meta_data( '_mbp_am_reminder_sms_at', current_time( 'mysql' ) );     // före sändning: aldrig dubbelt
        $o->save();
        $res = mbp_tel_elks( 'POST', '/sms', [
            'from' => mbp_tel_sms_sender(), 'to' => $to, 'message' => $text,
            'whendelivered' => mbp_tel_webhook_url( 'sms-dlr' ),
        ] );
        if ( is_wp_error( $res ) ) {
            $o->delete_meta_data( '_mbp_am_reminder_sms_at' );
            $o->add_order_note( 'Påminnelse-SMS kunde inte skickas: ' . $res->get_error_message(), false );
            $o->save();
            return;
        }
        mbp_tel_log_insert( [
            'kind' => 'sms', 'direction' => 'out', 'order_id' => $o->get_id(), 'user_id' => null,
            'peer' => $to, 'body_enc' => mbp_portal_encrypt_message( $text ),
            'elks_id' => isset( $res['id'] ) ? (string) $res['id'] : null, 'status' => 'sent',
        ] );
        $o->add_order_note( 'Påminnelse-SMS (' . ( $hd_done ? 'provtagning' : 'hälsodeklaration' ) . ') skickat automatiskt till patienten.', false );
    } catch ( \Throwable $e ) {
    }
}

/* ---------- Spärr av läkarmeddelandet per order ---------- */

/**
 * Läge för det automatiska läkarmeddelandet på en order:
 *   'sent'    – redan skickat (knappen i portalen blir grå)
 *   'blocked' – spärrat manuellt av personal
 *   'pending' – kan blockeras (påslaget, ordern aktiv, ej skickat)
 *   'off'     – inget att blockera (utskicket av, annat varumärke, avslutad/avbruten order)
 * Äldre manuell markering ("blockerad-manuellt …" i _mbp_am_doctor_msg_at) räknas som blockerad.
 */
function mbp_am_doctor_msg_state( WC_Order $o ): string {
    $sent = (string) $o->get_meta( '_mbp_am_doctor_msg_at' );
    if ( $sent !== '' && strpos( $sent, 'blockerad' ) !== 0 ) return 'sent';
    if ( $sent !== '' || $o->get_meta( '_mbp_am_doctor_msg_blocked_at' ) ) return 'blocked';
    $cfg = mbp_am_get();
    if ( ! $cfg['enabled'] || empty( $cfg['doctorMsg']['enabled'] ) ) return 'off';
    if ( ! mbp_am_order_if_ok( $o->get_id() ) ) return 'off';
    return 'pending';
}

/** Det som portalen visar: läge, planerad/skickad tid. */
function mbp_am_doctor_msg_info( WC_Order $o ): array {
    $state = mbp_am_doctor_msg_state( $o );
    $at = null;
    if ( $state === 'sent' ) {
        $at = (string) $o->get_meta( '_mbp_am_doctor_msg_at' );
    } elseif ( $state === 'pending' && function_exists( 'as_next_scheduled_action' ) ) {
        $ts = as_next_scheduled_action( 'mbp_am_run_doctor_message', [ $o->get_id() ], MBP_AM_GROUP );
        if ( is_int( $ts ) && $ts > 0 ) $at = wp_date( 'Y-m-d H:i', $ts );
    }
    return [ 'state' => $state, 'at' => $at ];
}

add_action( 'rest_api_init', function () {
    foreach ( [ 'block' => 'mbp_am_route_block_doctor_msg', 'unblock' => 'mbp_am_route_unblock_doctor_msg' ] as $act => $cb ) {
        register_rest_route( 'mbp/v1', '/orders/(?P<id>\d+)/auto-doctor-msg/' . $act, [
            'methods' => 'POST', 'callback' => $cb, 'permission_callback' => 'mbp_portal_auth_required',
        ] );
    }
} );

function mbp_am_route_block_doctor_msg( WP_REST_Request $req ) {
    $o = wc_get_order( (int) $req['id'] );
    if ( ! $o || is_a( $o, 'WC_Order_Refund' ) ) return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    $state = mbp_am_doctor_msg_state( $o );
    if ( $state === 'sent' )    return new WP_Error( 'mbp_conflict', 'Läkarmeddelandet har redan skickats.', [ 'status' => 409 ] );
    if ( $state === 'blocked' ) return rest_ensure_response( mbp_am_doctor_msg_info( $o ) );
    if ( $state === 'off' )     return new WP_Error( 'mbp_conflict', 'Inget automatiskt läkarmeddelande är aktivt för den här ordern.', [ 'status' => 409 ] );

    // Kom ihåg planerad tid så att "Ångra" kan lägga tillbaka jobbet.
    $ts = function_exists( 'as_next_scheduled_action' ) ? as_next_scheduled_action( 'mbp_am_run_doctor_message', [ $o->get_id() ], MBP_AM_GROUP ) : false;
    if ( function_exists( 'as_unschedule_all_actions' ) ) as_unschedule_all_actions( 'mbp_am_run_doctor_message', [ $o->get_id() ], MBP_AM_GROUP );
    $o->update_meta_data( '_mbp_am_doctor_msg_blocked_at', current_time( 'mysql' ) );
    $o->update_meta_data( '_mbp_am_doctor_msg_blocked_ts', is_int( $ts ) ? $ts : 0 );
    $op = mbp_portal_get_current_user();
    $o->add_order_note( sprintf( 'Automatiskt läkarmeddelande blockerat av %s.', $op['name'] ?? 'personal' ), false );
    $o->save();
    if ( $op ) mbp_portal_write_extended_log( 'LAKARMEDDELANDE-BLOCKERAT', $o->get_id(), $op );
    return rest_ensure_response( mbp_am_doctor_msg_info( $o ) );
}

function mbp_am_route_unblock_doctor_msg( WP_REST_Request $req ) {
    $o = wc_get_order( (int) $req['id'] );
    if ( ! $o || is_a( $o, 'WC_Order_Refund' ) ) return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    if ( mbp_am_doctor_msg_state( $o ) !== 'blocked' ) return rest_ensure_response( mbp_am_doctor_msg_info( $o ) );

    $legacy = (string) $o->get_meta( '_mbp_am_doctor_msg_at' );
    $ts     = (int) $o->get_meta( '_mbp_am_doctor_msg_blocked_ts' );
    $o->delete_meta_data( '_mbp_am_doctor_msg_blocked_at' );
    $o->delete_meta_data( '_mbp_am_doctor_msg_blocked_ts' );
    if ( $legacy !== '' && strpos( $legacy, 'blockerad' ) === 0 ) $o->delete_meta_data( '_mbp_am_doctor_msg_at' );
    $o->save();

    // Fanns ett jobb när spärren lades på: lägg tillbaka det (samma tid om den inte passerat, annars nästa dag kl. inställd tid).
    // Fanns inget (kitet ej skickat än) schemaläggs det som vanligt när kit-mejlet går ut.
    $note = 'Spärren för automatiskt läkarmeddelande borttagen';
    if ( $ts > 0 && function_exists( 'as_schedule_single_action' ) && mbp_am_order_if_ok( $o->get_id() ) ) {
        $cfg  = mbp_am_get();
        $when = $ts > time() + 300 ? $ts : mbp_am_timestamp( 1, (string) $cfg['doctorMsg']['time'] );
        if ( ! empty( $cfg['enabled'] ) && ! empty( $cfg['doctorMsg']['enabled'] ) ) {
            as_schedule_single_action( $when, 'mbp_am_run_doctor_message', [ $o->get_id() ], MBP_AM_GROUP );
            $note .= '; utskicket schemalagt till ' . wp_date( 'Y-m-d H:i', $when );
        }
    }
    $op = mbp_portal_get_current_user();
    $o->add_order_note( $note . sprintf( ' (%s).', $op['name'] ?? 'personal' ), false );
    $o->save();
    if ( $op ) mbp_portal_write_extended_log( 'LAKARMEDDELANDE-SPARR-BORTTAGEN', $o->get_id(), $op );
    return rest_ensure_response( mbp_am_doctor_msg_info( $o ) );
}


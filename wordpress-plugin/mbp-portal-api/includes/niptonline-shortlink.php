<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   KORTLÄNK TILL PATIENTPORTALEN (niptonline) + SMS "provkit på väg"

   Kortlänken https://niptonline.se/p/<kod> är bara en genväg till den
   vanliga processlänken (/nipt-process/?token=…). Den långa länken finns
   kvar och fungerar som förut (mejl m.m.). Koden:
     - 8 tecken ur ett alfabet utan förväxlingsbara tecken (0/O, 1/l/I),
     - sparas bara som sha256-hash för uppslagning (_mbp_nipt_short_hash)
       samt som krypterad kopia (_mbp_nipt_short_enc) så att samma kod kan
       återanvändas om ett nytt SMS skickas,
     - ger ingen åtkomst i sig: uppslaget lyckas bara så länge ordern har
       en aktiv (ej utgången) processtoken, och svaret är den token som
       niptonline.se sedan skickar patienten vidare med. Spärras/ersätts
       token följer kortlänken med (den pekar på ordern, inte på en viss
       token).

   SMS: skickas automatiskt samtidigt som mejlet "Ditt provkit är på väg"
   (se mbp_nipt_append_process_link_to_completed_email i
   rest/nipt-process.php), bara för niptonline-ordrar, en gång per order
   (_mbp_kit_sms_sent_at). Misslyckas SMS:et påverkas mejlet/statusbytet inte.
   ============================================================= */

/** 58 tecken: siffror/bokstäver utan 0, 1, O, I, l. */
function mbp_nipt_short_alphabet(): string {
    return '23456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
}

function mbp_nipt_short_code_valid( string $code ): bool {
    return (bool) preg_match( '/^[2-9A-HJ-NP-Za-km-z]{8}$/', $code );
}

function mbp_nipt_short_make_code(): string {
    $a = mbp_nipt_short_alphabet();
    $n = strlen( $a );
    $out = '';
    while ( strlen( $out ) < 8 ) {
        $b = ord( random_bytes( 1 ) );
        if ( $b >= 232 ) continue;              // 232 = 4*58, ger jämn fördelning
        $out .= $a[ $b % $n ];
    }
    return $out;
}

/**
 * Orderns kortlänk (skapar koden första gången, återanvänder den sedan).
 * Kräver att ordern har en aktiv processlänk med återställbar token-kopia –
 * annars null (då faller anroparen tillbaka på den långa länken).
 */
function mbp_nipt_short_link_for_order( WC_Order $order ): ?string {
    if ( ! function_exists( 'mbp_portal_nipt_get_current_link' ) || ! mbp_portal_nipt_get_current_link( $order ) ) return null;

    $code = null;
    $enc  = (string) $order->get_meta( '_mbp_nipt_short_enc' );
    if ( $enc !== '' ) {
        $dec = mbp_portal_decrypt_nipt_token( $enc );
        if ( $dec && mbp_nipt_short_code_valid( $dec ) && hash_equals( (string) $order->get_meta( '_mbp_nipt_short_hash' ), hash( 'sha256', $dec ) ) ) {
            $code = $dec;
        }
    }
    if ( $code === null ) {
        $encNew = null;
        for ( $i = 0; $i < 5 && ! $encNew; $i++ ) {
            $try  = mbp_nipt_short_make_code();
            $hash = hash( 'sha256', $try );
            $dupe = wc_get_orders( [ 'type' => 'shop_order', 'limit' => 1, 'return' => 'ids', 'meta_key' => '_mbp_nipt_short_hash', 'meta_value' => $hash ] );
            if ( $dupe ) continue;
            $encNew = mbp_portal_encrypt_nipt_token( $try );
            if ( $encNew ) { $code = $try; }
        }
        if ( $code === null || ! $encNew ) return null;
        $order->update_meta_data( '_mbp_nipt_short_hash', hash( 'sha256', $code ) );
        $order->update_meta_data( '_mbp_nipt_short_enc', $encNew );
        $order->save();
    }
    return rtrim( mbp_portal_get_patient_portal_base_url( $order ), '/' ) . '/p/' . $code;
}

/* ---------- Uppslag (anropas server-till-server från niptonline.se) ---------- */

add_action( 'rest_api_init', function () {
    register_rest_route( 'mbp/v1', '/niptonline/short-resolve', [
        'methods'             => 'POST',
        'callback'            => 'mbp_nipt_short_resolve',
        'permission_callback' => '__return_true',
    ] );
} );

function mbp_nipt_short_resolve( WP_REST_Request $req ): WP_REST_Response {
    $fail = function ( int $status = 404 ): WP_REST_Response {
        $r = new WP_REST_Response( [ 'ok' => false ], $status );
        $r->header( 'Cache-Control', 'no-store' );
        return $r;
    };

    // Grov global broms mot gissning (per-IP-broms sköts på niptonline.se där besökarens adress syns).
    $key = 'mbp_short_fail_' . gmdate( 'YmdHi' );
    if ( (int) get_transient( $key ) > 300 ) return $fail( 429 );

    $body = $req->get_json_params();
    $code = is_array( $body ) ? (string) ( $body['code'] ?? '' ) : '';
    if ( ! mbp_nipt_short_code_valid( $code ) ) return $fail();

    $orders = wc_get_orders( [ 'type' => 'shop_order', 'limit' => 1, 'meta_key' => '_mbp_nipt_short_hash', 'meta_value' => hash( 'sha256', $code ) ] );
    $order  = $orders[0] ?? null;
    $token  = null;
    if ( $order instanceof WC_Order ) {
        $expires = $order->get_meta( '_mbp_nipt_token_expires' );
        $enc     = (string) $order->get_meta( '_mbp_nipt_token_enc' );
        if ( $expires && strtotime( $expires ) >= time() && $enc !== '' ) {
            $token = mbp_portal_decrypt_nipt_token( $enc );
        }
    }
    if ( ! $token ) {
        set_transient( $key, (int) get_transient( $key ) + 1, 5 * MINUTE_IN_SECONDS );
        return $fail();
    }
    $r = new WP_REST_Response( [ 'ok' => true, 'token' => $token ], 200 );
    $r->header( 'Cache-Control', 'no-store' );
    return $r;
}

/* ---------- SMS "Ditt provkit är på väg" ---------- */

function mbp_nipt_kit_sms_text( WC_Order $order, string $link ): string {
    // Texten styrs från Inställningar -> Automatiska utskick (auto-messages.php); standardtexten ligger där.
    if ( function_exists( 'mbp_am_get' ) ) {
        $cfg = mbp_am_get();
        // Norska ordrar: fast norsk text (market-texts.php); de svenska inställningstexterna gäller bara svenska ordrar.
        $no_tpl = function_exists( 'mbp_mt_sms_template' ) ? mbp_mt_sms_template( $order, 'kitSms' ) : null;
        return mbp_am_render( $no_tpl ?? (string) $cfg['kitSms']['text'], $order, $link );
    }
    return "Hej!\nDitt provkit är nu på väg. Du behöver fylla i en hälsodeklaration i patientportalen, följ länken:\n" . $link . "\nVänliga hälsningar\nNipt Online";
}

/**
 * Skickar kit-SMS:et (en gång per order). Returnerar sent | skipped | failed | dry:<text>.
 * Får aldrig kasta undantag eller blockera anroparen.
 * Filtret 'mbp_nipt_kit_sms_dry_run' (true) bygger bara texten – används av tester.
 */
function mbp_nipt_send_kit_sms( WC_Order $order ): string {
    try {
        if ( $order->get_meta( '_mbp_brand' ) !== 'niptonline' ) return 'skipped';
        if ( function_exists( 'mbp_am_get' ) ) { $cfg = mbp_am_get(); if ( ! $cfg['enabled'] || empty( $cfg['kitSms']['enabled'] ) ) return 'skipped'; }
        if ( $order->get_meta( '_mbp_kit_sms_sent_at' ) ) return 'skipped';
        if ( $order->get_meta( '_mbp_pv_data_deleted_at' ) ) return 'skipped';
        if ( ! function_exists( 'mbp_tel_order_phone' ) || mbp_tel_creds() === null ) return 'skipped';

        $to = mbp_tel_order_phone( $order, true );
        if ( ! $to ) {
            $order->add_order_note( 'Kit-SMS skickades inte: ordern saknar ett giltigt mobilnummer.', false );
            return 'skipped';
        }
        $link = mbp_nipt_short_link_for_order( $order );
        if ( ! $link ) {
            $order->add_order_note( 'Kit-SMS skickades inte: kortlänk kunde inte skapas.', false );
            return 'failed';
        }
        $text = mbp_nipt_kit_sms_text( $order, $link );
        if ( apply_filters( 'mbp_nipt_kit_sms_dry_run', false ) ) return 'dry:' . $to . ':' . $text;

        // Markera före sändning: aldrig två SMS för samma order.
        $order->update_meta_data( '_mbp_kit_sms_sent_at', current_time( 'mysql' ) );
        $order->save();

        $res = mbp_tel_elks( 'POST', '/sms', [
            'from'          => mbp_tel_sms_sender(),
            'to'            => $to,
            'message'       => $text,
            'whendelivered' => mbp_tel_webhook_url( 'sms-dlr' ),
        ] );
        if ( is_wp_error( $res ) ) {
            $order->delete_meta_data( '_mbp_kit_sms_sent_at' );
            $order->add_order_note( 'Kit-SMS kunde inte skickas: ' . $res->get_error_message(), false );
            $order->save();
            return 'failed';
        }
        mbp_tel_log_insert( [
            'kind' => 'sms', 'direction' => 'out', 'order_id' => $order->get_id(), 'user_id' => null,
            'peer' => $to, 'body_enc' => mbp_portal_encrypt_message( $text ),
            'elks_id' => isset( $res['id'] ) ? (string) $res['id'] : null, 'status' => 'sent',
        ] );
        $order->add_order_note( 'SMS med länk till patientportalen skickat automatiskt till patienten.', false );
        return 'sent';
    } catch ( \Throwable $e ) {
        return 'failed';
    }
}

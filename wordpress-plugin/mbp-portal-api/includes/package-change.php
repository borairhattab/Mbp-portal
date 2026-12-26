<?php
/**
 * Paketbyte på lagd niptonline-order (uppgradera/nedgradera, t.ex. Basic <-> Standard).
 *
 * Principen: EN order. Orderraden byts till nya paketet och totalsumman är alltid det kunden netto har
 * betalat för paketet hen har nu. Varje byte loggas på ordern (`_mbp_package_changes`, `_mbp_extra_payments`).
 *  - Uppgradering: skillnaden i AKTUELLA listpriser betalas via en Stripe-betallänk märkt med ordernumret.
 *    Webhooken (payment_intent.succeeded, metadata kind=package_upgrade) byter raden när betalningen kommit.
 *    Eller "Redan betalat": en befintlig Stripe-betalning utan order kopplas till ordern.
 *  - Nedgradering: skillnaden återbetalas direkt via Stripe (inte som WooCommerce-återbetalning, annars
 *    räknas den två gånger i nettot) och raden byts i samma steg.
 * Spärr: personalen måste uttryckligen bekräfta att labbet godkänt bytet (lab_confirmed=true).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const MBP_PKG_GROUPS = [
    'single' => [ 'basic', 'standard', 'pro' ],
    'twins'  => [ 'twins-basic', 'twins-pro' ],
];
const MBP_PKG_LABELS = [
    'basic' => 'NIPT Basic', 'standard' => 'NIPT Standard', 'pro' => 'NIPT Pro',
    'twins-basic' => 'NIPT Twins Basic', 'twins-pro' => 'NIPT Twins Pro',
];

function mbp_pkg_label( string $slug ): string { return MBP_PKG_LABELS[ $slug ] ?? $slug; }

function mbp_pkg_group( string $slug ): ?string {
    foreach ( MBP_PKG_GROUPS as $g => $list ) if ( in_array( $slug, $list, true ) ) return $g;
    return null;
}

/** Aktuellt listpris (kr) för paketet, eller null. */
function mbp_pkg_price( string $slug ): ?float {
    $map = mbp_portal_niptonline_package_map();
    $vid = (int) ( $map[ $slug ] ?? 0 );
    $p   = $vid ? wc_get_product( $vid ) : null;
    if ( ! $p ) return null;
    $price = (float) $p->get_price();
    return $price > 0 ? $price : null;
}

/** Ordens nuvarande paket: slug om ordern har exakt en orderrad vars variant är ett känt paket, annars null. */
function mbp_pkg_current_slug( WC_Order $order ): ?string {
    $items = $order->get_items();
    if ( count( $items ) !== 1 ) return null;
    $it  = reset( $items );
    $vid = (int) $it->get_variation_id();
    $flip = array_flip( mbp_portal_niptonline_package_map() );
    return $vid && isset( $flip[ $vid ] ) ? (string) $flip[ $vid ] : null;
}

function mbp_pkg_json_list( WC_Order $order, string $meta ): array {
    $raw = (string) $order->get_meta( $meta );
    $l   = $raw !== '' ? json_decode( $raw, true ) : [];
    return is_array( $l ) ? array_values( $l ) : [];
}

/** Paketbyten på ordern (äldst först) i den form portalen visar. */
function mbp_pkg_changes_public( WC_Order $order ): array {
    $out = [];
    foreach ( mbp_pkg_json_list( $order, '_mbp_package_changes' ) as $c ) {
        $out[] = [
            'at' => (string) ( $c['at'] ?? '' ), 'from' => (string) ( $c['from'] ?? '' ), 'to' => (string) ( $c['to'] ?? '' ),
            'kind' => (string) ( $c['kind'] ?? 'upgrade' ), 'diff' => (float) ( $c['diff'] ?? 0 ),
            'by' => (string) ( $c['by'] ?? '' ), 'via' => (string) ( $c['via'] ?? '' ),
        ];
    }
    return $out;
}

/** Kan ordern byta paket nu? Returnerar [ok, orsak]. */
function mbp_pkg_eligibility( WC_Order $order ): array {
    if ( $order->get_meta( '_mbp_brand' ) !== 'niptonline' ) return [ false, 'Paketbyte finns bara för niptonline-ordrar.' ];
    if ( mbp_portal_order_market( $order ) === 'NO' ) return [ false, 'Paketbyte finns inte för norska ordrar än (det räknar bara i svenska kronor).' ];
    if ( ! in_array( $order->get_status(), [ 'processing', 'completed', 'on-hold' ], true ) ) return [ false, 'Ordern är inte betald eller är avbruten/återbetald.' ];
    if ( $order->get_meta( '_mbp_nipt_closed_at' ) ) return [ false, 'Ärendet är avslutat.' ];
    if ( $order->get_meta( '_mbp_nipt_result_delivered_at' ) ) return [ false, 'Provsvaret är levererat.' ];
    if ( (float) $order->get_total_refunded() > 0 ) return [ false, 'Ordern har redan en återbetalning. Paketbyte på sådana ordrar görs manuellt.' ];
    if ( mbp_pkg_current_slug( $order ) === null ) return [ false, 'Ordern har inte exakt ett känt NIPT-paket som orderrad.' ];
    return [ true, null ];
}

/** Valbara byten från ordens nuvarande paket, med belopp (kr, alltid positivt) och riktning. */
function mbp_pkg_options( WC_Order $order ): array {
    $cur = mbp_pkg_current_slug( $order );
    if ( $cur === null ) return [];
    $g = mbp_pkg_group( $cur );
    $from_price = mbp_pkg_price( $cur );
    if ( $g === null || $from_price === null ) return [];
    $out = [];
    foreach ( MBP_PKG_GROUPS[ $g ] as $slug ) {
        if ( $slug === $cur ) continue;
        $p = mbp_pkg_price( $slug );
        if ( $p === null || abs( $p - $from_price ) < 0.01 ) continue;
        $out[] = [
            'slug' => $slug, 'label' => mbp_pkg_label( $slug ), 'price' => $p,
            'direction' => $p > $from_price ? 'up' : 'down', 'amount' => round( abs( $p - $from_price ), 2 ),
        ];
    }
    return $out;
}

/** Sådant som personalen bör känna till innan bytet (labbet har redan fått något). */
function mbp_pkg_warnings( WC_Order $order ): array {
    $w = [];
    if ( $order->get_meta( '_mbp_remiss_giddir_at' ) || $order->get_meta( '_mbp_remiss_lp_at' ) || $order->get_meta( '_mbp_remisser_done_at' ) ) $w[] = 'Remissen är redan skickad med det gamla paketet.';
    if ( $order->get_meta( '_mbp_dr_portal_at' ) ) $w[] = 'Patienten är redan överförd till Dr.Portal med det gamla paketet.';
    if ( ( $order->get_meta( '_mbp_sampling_status' ) ?: 'none' ) === 'submitted' ) $w[] = 'Provtagningen är rapporterad som gjord.';
    return $w;
}

/* ---------------------------------------------------------------- bytet */

/**
 * Genomför bytet på ordern. $c: kind (upgrade|downgrade), amount (kr), ref (Stripe pi_/re_ id), via, by (namn),
 * reset (bool: nollställ remiss- och Dr.Portal-markeringar), operator (array för åtkomstloggen), force (bool: betalningen
 * är redan genomförd, hoppa över spärrarna), notify (bool: mejla patienten bekräftelse).
 * Returnerar array( 'status' => 'applied'|'already' ) eller WP_Error. Idempotent på ref.
 */
function mbp_pkg_apply( WC_Order $order, string $to, array $c ) {
    global $wpdb;
    $id   = $order->get_id();
    $lock = 'mbp_pkg_' . $id;
    if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock, 8 ) ) !== 1 ) {
        return new WP_Error( 'mbp_pkg_busy', 'Ett paketbyte pågår redan på ordern. Försök igen om en stund.', [ 'status' => 409 ] );
    }
    try {
        $order = wc_get_order( $id ); // färsk bakom låset
        $ref   = (string) ( $c['ref'] ?? '' );
        foreach ( mbp_pkg_json_list( $order, '_mbp_extra_payments' ) as $p ) {
            if ( $ref !== '' && ( $p['ref'] ?? '' ) === $ref ) return [ 'status' => 'already' ];
        }
        if ( empty( $c['force'] ) ) {
            [ $ok, $why ] = mbp_pkg_eligibility( $order );
            if ( ! $ok ) return new WP_Error( 'mbp_pkg_not_allowed', (string) $why, [ 'status' => 409 ] );
        }
        $from = mbp_pkg_current_slug( $order );
        if ( $from === null ) return new WP_Error( 'mbp_pkg_not_allowed', 'Ordern har inte exakt ett känt NIPT-paket som orderrad.', [ 'status' => 409 ] );
        if ( $from === $to || mbp_pkg_group( $from ) !== mbp_pkg_group( $to ) || mbp_pkg_group( $to ) === null ) {
            return new WP_Error( 'mbp_pkg_bad_target', 'Ogiltigt målpaket.', [ 'status' => 400 ] );
        }
        $up     = ( $c['kind'] ?? 'upgrade' ) === 'upgrade';
        $amount = round( (float) ( $c['amount'] ?? 0 ), 2 );
        if ( $amount <= 0 ) return new WP_Error( 'mbp_pkg_bad_amount', 'Beloppet måste vara större än 0.', [ 'status' => 400 ] );
        $vmap = mbp_portal_niptonline_package_map();
        $var  = wc_get_product( (int) ( $vmap[ $to ] ?? 0 ) );
        if ( ! $var ) return new WP_Error( 'mbp_pkg_bad_target', 'Målpaketet hittades inte.', [ 'status' => 400 ] );

        $items = $order->get_items();
        $it    = reset( $items );
        $old_total = (float) $it->get_total();
        $old_sub   = (float) $it->get_subtotal();
        $old_name  = (string) $it->get_name();
        $old_var   = (int) $it->get_variation_id();
        $new_total = $up ? $old_total + $amount : $old_total - $amount;
        if ( $new_total <= 0 ) return new WP_Error( 'mbp_pkg_bad_amount', 'Beloppet blir större än vad kunden betalat.', [ 'status' => 400 ] );
        $order_total_before = (float) $order->get_total();

        $set = static function ( $variation, string $name, float $sub, float $tot ) use ( $it ) {
            $it->set_variation_id( $variation instanceof WC_Product ? $variation->get_id() : (int) $variation );
            $it->set_name( $name );
            $it->set_subtotal( $sub );
            $it->set_total( $tot );
            if ( $variation instanceof WC_Product ) {
                foreach ( (array) $variation->get_attributes() as $k => $v ) {
                    if ( $it->get_meta( (string) $k ) !== '' ) $it->update_meta_data( (string) $k, (string) $v );
                }
            }
            $it->save();
        };
        $set( $var, $var->get_name(), (float) $var->get_price(), $new_total );
        $order->calculate_totals( false );
        $expected = $order_total_before - $old_total + $new_total;
        if ( abs( (float) $order->get_total() - $expected ) > 0.01 ) {
            // Något annat än raden påverkade summan: återställ och avbryt.
            $it->set_variation_id( $old_var ); $it->set_name( $old_name ); $it->set_subtotal( $old_sub ); $it->set_total( $old_total ); $it->save();
            $order->calculate_totals( false ); $order->save();
            return new WP_Error( 'mbp_pkg_total_mismatch', 'Totalsumman blev inte som väntat, bytet avbröts och ordern är oförändrad.', [ 'status' => 500 ] );
        }

        $now = current_time( 'mysql' );
        $log = mbp_pkg_json_list( $order, '_mbp_package_changes' );
        $log[] = [
            'at' => (string) ( $c['at'] ?? $now ), 'registered_at' => $now, 'from' => $from, 'to' => $to,
            'fromVariation' => $old_var, 'toVariation' => (int) $var->get_id(), 'kind' => $up ? 'upgrade' : 'downgrade',
            'diff' => $amount, 'ref' => $ref, 'via' => (string) ( $c['via'] ?? '' ), 'by' => (string) ( $c['by'] ?? '' ),
            'labConfirmedBy' => (string) ( $c['lab_by'] ?? '' ), 'totalBefore' => $order_total_before, 'totalAfter' => (float) $order->get_total(),
        ];
        $pay = mbp_pkg_json_list( $order, '_mbp_extra_payments' );
        $pay[] = [ 'ref' => $ref, 'amount' => $amount, 'at' => (string) ( $c['at'] ?? $now ), 'kind' => $up ? 'upgrade' : 'downgrade' ];
        $order->update_meta_data( '_mbp_package_changes', wp_json_encode( $log, JSON_UNESCAPED_UNICODE ) );
        $order->update_meta_data( '_mbp_extra_payments', wp_json_encode( $pay ) );
        $order->update_meta_data( '_mbp_package_slug', $to );
        $order->delete_meta_data( '_mbp_package_snapshot' ); // byggs om ur nya paketet vid nästa visning
        $order->delete_meta_data( '_mbp_pkg_pending' );
        if ( ! empty( $c['reset'] ) ) {
            foreach ( [ '_mbp_remiss_giddir_at', '_mbp_remiss_giddir_by', '_mbp_remiss_lp_at', '_mbp_remiss_lp_by',
                        '_mbp_remisser_done_at', '_mbp_remisser_done_by', '_mbp_dr_portal_at', '_mbp_dr_portal_by' ] as $k ) {
                $order->delete_meta_data( $k );
            }
        }
        $order->save();

        $kr = static fn( float $v ): string => number_format( $v, 0, ',', ' ' ) . ' kr';
        $order->add_order_note( sprintf(
            'Paketbyte %s → %s (%s%s, aktuellt listpris). %s%s Orderrad och totalsumma uppdaterade (%s → %s). Bekräftat av labbet enligt %s.%s',
            mbp_pkg_label( $from ), mbp_pkg_label( $to ), $up ? '+' : '−', $kr( $amount ),
            $up ? 'Mellanskillnaden betalades via ' : 'Skillnaden återbetalades via ',
            ( $c['via'] ?? 'Stripe' ) . ( $ref !== '' ? ' (' . $ref . ')' : '' ) . '.',
            $kr( $order_total_before ), $kr( (float) $order->get_total() ),
            ( $c['lab_by'] ?? '' ) !== '' ? $c['lab_by'] : 'personalen',
            ! empty( $c['reset'] ) ? ' Remiss- och Dr.Portal-markeringarna nollställdes (ny remiss/överföring behövs).' : ''
        ), false );
        if ( function_exists( 'mbp_portal_write_extended_log' ) && ! empty( $c['operator'] ) ) {
            mbp_portal_write_extended_log( 'PAKETBYTE', $id, $c['operator'] );
        }

        // Bekräftelse till patienten (misslyckat utskick blir en varning på ordern, aldrig ett fel i bytet).
        if ( ! empty( $c['notify'] ) && function_exists( 'mbp_portal_send_patient_mail' ) ) {
            $to_mail = (string) $order->get_billing_email();
            $intro = '<p>Ditt provpaket är nu ändrat från ' . esc_html( mbp_pkg_label( $from ) ) . ' till <strong>' . esc_html( mbp_pkg_label( $to ) ) . '</strong>.</p>'
                . '<p>' . ( $up ? 'Vi har tagit emot din betalning av mellanskillnaden (' . esc_html( $kr( $amount ) ) . ').'
                               : esc_html( $kr( $amount ) ) . ' återbetalas till det betalsätt du använde. Det kan ta några bankdagar innan pengarna syns.' ) . '</p>';
            $sent = $to_mail !== '' && mbp_portal_send_patient_mail( $order, $to_mail, 'Ditt paket har ändrats', $intro, '', '', '', 'Ditt paket har ändrats', 'Ditt paket har ändrats' );
            if ( ! $sent ) $order->add_order_note( 'VARNING: bekräftelsemejlet om paketbytet kunde inte skickas till patienten.', false );
        }
        return [ 'status' => 'applied', 'from' => $from, 'to' => $to ];
    } finally {
        $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
    }
}

/* ---------------------------------------------------------------- Stripe */

/** Anrop mot Stripe. $idem = Idempotency-Key (för bokande anrop). Returnerar [ http-kod, data ]. */
function mbp_pkg_stripe( string $method, string $path, array $body = [], string $idem = '' ): array {
    $sk = mbp_portal_niptonline_stripe_secret();
    if ( ! $sk ) return [ 500, [ 'error' => [ 'message' => 'Ingen Stripe-nyckel.' ] ] ];
    $headers = [ 'Authorization' => 'Bearer ' . $sk ];
    if ( $idem !== '' ) $headers['Idempotency-Key'] = $idem;
    $args = [ 'timeout' => 30, 'headers' => $headers, 'method' => $method ];
    $url  = 'https://api.stripe.com/v1/' . $path;
    if ( $method === 'GET' ) { if ( $body ) $url .= ( strpos( $url, '?' ) === false ? '?' : '&' ) . http_build_query( $body ); }
    else { $args['body'] = http_build_query( $body ); $headers['Content-Type'] = 'application/x-www-form-urlencoded'; $args['headers'] = $headers; }
    $r = wp_remote_request( $url, $args );
    if ( is_wp_error( $r ) ) return [ 500, [ 'error' => [ 'message' => $r->get_error_message() ] ] ];
    return [ (int) wp_remote_retrieve_response_code( $r ), json_decode( wp_remote_retrieve_body( $r ), true ) ?: [] ];
}

function mbp_pkg_stripe_error( array $r ): string {
    return (string) ( $r[1]['error']['message'] ?? ( 'HTTP ' . $r[0] ) );
}

/** Är Stripe-betalningen redan kopplad till en order (ursprunglig betalning eller tidigare paketbyte)? */
function mbp_pkg_pi_attached( string $pi ): bool {
    $ids = wc_get_orders( [ 'limit' => 1, 'return' => 'ids', 'meta_key' => '_stripe_intent_id', 'meta_value' => $pi ] );
    if ( $ids ) return true;
    $ids = wc_get_orders( [ 'limit' => 1, 'return' => 'ids', 'meta_query' => [ [ 'key' => '_mbp_extra_payments', 'value' => $pi, 'compare' => 'LIKE' ] ] ] );
    return ! empty( $ids );
}

function mbp_pkg_pending( WC_Order $order ): ?array {
    $raw = (string) $order->get_meta( '_mbp_pkg_pending' );
    $p   = $raw !== '' ? json_decode( $raw, true ) : null;
    return is_array( $p ) && ! empty( $p['url'] ) ? $p : null;
}

/** Verifierar en Stripe-betalning mot det väntade/valda bytet och genomför det. */
function mbp_pkg_settle( WC_Order $order, array $pi, string $to, int $expect_cents, array $c ) {
    if ( ( $pi['status'] ?? '' ) !== 'succeeded' ) return new WP_Error( 'mbp_pkg_unpaid', 'Betalningen är inte genomförd hos Stripe (status: ' . ( $pi['status'] ?? 'okänd' ) . ').', [ 'status' => 409 ] );
    if ( strtolower( (string) ( $pi['currency'] ?? '' ) ) !== 'sek' ) return new WP_Error( 'mbp_pkg_bad_payment', 'Betalningen är inte i SEK.', [ 'status' => 409 ] );
    if ( (int) ( $pi['amount'] ?? 0 ) !== $expect_cents ) {
        return new WP_Error( 'mbp_pkg_bad_payment', 'Betalningen är ' . number_format( ( (int) $pi['amount'] ) / 100, 0, ',', ' ' ) . ' kr men bytet kräver ' . number_format( $expect_cents / 100, 0, ',', ' ' ) . ' kr.', [ 'status' => 409 ] );
    }
    return mbp_pkg_apply( $order, $to, $c + [ 'kind' => 'upgrade', 'amount' => $expect_cents / 100, 'ref' => (string) $pi['id'] ] );
}

/** Webhook: payment_intent.succeeded för en betallänk från portalen (metadata kind=package_upgrade). */
function mbp_pkg_webhook_succeeded( array $pi ): void {
    $oid   = (int) ( $pi['metadata']['order_id'] ?? 0 );
    $to    = sanitize_key( (string) ( $pi['metadata']['to'] ?? '' ) );
    $order = $oid ? wc_get_order( $oid ) : null;
    if ( ! ( $order instanceof WC_Order ) || $order->get_meta( '_mbp_brand' ) !== 'niptonline' ) return;
    $pend = mbp_pkg_pending( $order );
    $cents = (int) ( $pi['amount'] ?? 0 );
    if ( ! $pend || ( $pend['to'] ?? '' ) !== $to || (int) round( (float) $pend['amount'] * 100 ) !== $cents ) {
        $already = false;
        foreach ( mbp_pkg_json_list( $order, '_mbp_extra_payments' ) as $p ) if ( ( $p['ref'] ?? '' ) === ( $pi['id'] ?? '' ) ) $already = true;
        if ( ! $already ) {
            $order->add_order_note( 'VARNING: Stripe-betalning ' . ( $pi['id'] ?? '' ) . ' på ' . number_format( $cents / 100, 0, ',', ' ' ) . ' kr för paketbyte mottagen, men den matchar inget väntande byte på ordern. Kontrollera och registrera via "Byt paket" → "Redan betalat".', false );
        }
        return;
    }
    $r = mbp_pkg_settle( $order, $pi, $to, $cents, [
        'via' => 'Stripe-betallänk', 'by' => 'automatiskt (betalning mottagen)', 'lab_by' => (string) ( $pend['labConfirmedBy'] ?? '' ),
        'reset' => ! empty( $pend['reset'] ), 'force' => true, 'notify' => true, 'at' => current_time( 'mysql' ),
        'operator' => [ 'id' => 0, 'name' => 'Stripe-betallänk', 'email' => '', 'role' => 'system' ],
    ] );
    if ( is_wp_error( $r ) ) {
        $order->add_order_note( 'VARNING: betalning ' . ( $pi['id'] ?? '' ) . ' mottagen men paketbytet kunde inte genomföras automatiskt: ' . $r->get_error_message(), false );
    }
}

/** Kollar om en väntande betallänk har betalats (reserv om webhooken uteblir). Högst en gång per minut. */
function mbp_pkg_check_pending( WC_Order $order, bool $force = false ) {
    $pend = mbp_pkg_pending( $order );
    if ( ! $pend || empty( $pend['link_id'] ) ) return null;
    if ( ! $force && time() - (int) ( $pend['checked_at'] ?? 0 ) < 60 ) return null;
    $pend['checked_at'] = time();
    $order->update_meta_data( '_mbp_pkg_pending', wp_json_encode( $pend, JSON_UNESCAPED_UNICODE ) );
    $order->save();
    $r = mbp_pkg_stripe( 'GET', 'checkout/sessions', [ 'payment_link' => $pend['link_id'], 'limit' => 5 ] );
    if ( $r[0] >= 400 ) return new WP_Error( 'mbp_pkg_stripe', 'Stripe: ' . mbp_pkg_stripe_error( $r ), [ 'status' => 502 ] );
    foreach ( (array) ( $r[1]['data'] ?? [] ) as $s ) {
        if ( ( $s['payment_status'] ?? '' ) !== 'paid' || empty( $s['payment_intent'] ) ) continue;
        $pr = mbp_pkg_stripe( 'GET', 'payment_intents/' . rawurlencode( (string) $s['payment_intent'] ) );
        if ( $pr[0] >= 400 ) return new WP_Error( 'mbp_pkg_stripe', 'Stripe: ' . mbp_pkg_stripe_error( $pr ), [ 'status' => 502 ] );
        return mbp_pkg_settle( $order, $pr[1], (string) $pend['to'], (int) round( (float) $pend['amount'] * 100 ), [
            'via' => 'Stripe-betallänk', 'by' => 'automatiskt (betalning hittad)', 'lab_by' => (string) ( $pend['labConfirmedBy'] ?? '' ),
            'reset' => ! empty( $pend['reset'] ), 'force' => true, 'notify' => true, 'at' => current_time( 'mysql' ),
            'operator' => [ 'id' => 0, 'name' => 'Stripe-betallänk', 'email' => '', 'role' => 'system' ],
        ] );
    }
    return null;
}

/* ---------------------------------------------------------------- rutter */

add_action( 'rest_api_init', 'mbp_pkg_register_routes' );
function mbp_pkg_register_routes(): void {
    $auth = 'mbp_portal_auth_required';
    $base = '/orders/(?P<id>\d+)/package-change';
    register_rest_route( 'mbp/v1', $base, [ 'methods' => 'GET', 'callback' => 'mbp_pkg_route_state', 'permission_callback' => $auth ] );
    foreach ( [ 'link' => 'mbp_pkg_route_link', 'send-link' => 'mbp_pkg_route_send_link', 'check' => 'mbp_pkg_route_check',
                'cancel' => 'mbp_pkg_route_cancel', 'attach' => 'mbp_pkg_route_attach', 'downgrade' => 'mbp_pkg_route_downgrade' ] as $path => $cb ) {
        register_rest_route( 'mbp/v1', $base . '/' . $path, [ 'methods' => 'POST', 'callback' => $cb, 'permission_callback' => $auth ] );
    }
}

function mbp_pkg_order( WP_REST_Request $req ) {
    $o = wc_get_order( (int) $req['id'] );
    if ( ! $o || is_a( $o, 'WC_Order_Refund' ) ) return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    if ( $o->get_meta( '_mbp_brand' ) !== 'niptonline' ) return new WP_Error( 'mbp_bad_request', 'Paketbyte finns bara för niptonline-ordrar.', [ 'status' => 400 ] );
    return $o;
}

/** Gemensam validering av ett begärt byte (mål, riktning, labbets bekräftelse). Returnerar [option] eller WP_Error. */
function mbp_pkg_request( WC_Order $order, WP_REST_Request $req, string $direction ) {
    if ( ! rest_sanitize_boolean( $req->get_param( 'lab_confirmed' ) ) ) {
        return new WP_Error( 'mbp_pkg_lab', 'Bekräfta först att labbet har godkänt bytet.', [ 'status' => 400 ] );
    }
    [ $ok, $why ] = mbp_pkg_eligibility( $order );
    if ( ! $ok ) return new WP_Error( 'mbp_pkg_not_allowed', (string) $why, [ 'status' => 409 ] );
    $to = sanitize_key( (string) $req->get_param( 'to' ) );
    foreach ( mbp_pkg_options( $order ) as $o ) {
        if ( $o['slug'] === $to ) {
            if ( $o['direction'] !== $direction ) return new WP_Error( 'mbp_pkg_bad_target', $direction === 'up' ? 'Det valda paketet är en nedgradering.' : 'Det valda paketet är en uppgradering.', [ 'status' => 400 ] );
            return $o;
        }
    }
    return new WP_Error( 'mbp_pkg_bad_target', 'Ogiltigt målpaket.', [ 'status' => 400 ] );
}

function mbp_pkg_state_payload( WC_Order $order, bool $candidates = false ): array {
    [ $ok, $why ] = mbp_pkg_eligibility( $order );
    $cur = mbp_pkg_current_slug( $order );
    $pend = mbp_pkg_pending( $order );
    $out = [
        'eligible' => $ok, 'reason' => $why,
        'current' => $cur ? [ 'slug' => $cur, 'label' => mbp_pkg_label( $cur ), 'price' => mbp_pkg_price( $cur ) ] : null,
        'options' => $ok ? mbp_pkg_options( $order ) : [], 'warnings' => mbp_pkg_warnings( $order ),
        'history' => mbp_pkg_changes_public( $order ),
        'pending' => $pend ? [
            'to' => $pend['to'], 'toLabel' => mbp_pkg_label( (string) $pend['to'] ), 'amount' => (float) $pend['amount'], 'url' => $pend['url'],
            'createdAt' => $pend['createdAt'] ?? null, 'createdBy' => $pend['createdBy'] ?? null, 'sent' => $pend['sent'] ?? [],
            'smsText' => mbp_pkg_sms_text( $order, $pend ),
        ] : null,
        'candidates' => [],
    ];
    if ( $candidates && $ok ) $out['candidates'] = mbp_pkg_candidates( $order );
    return $out;
}

function mbp_pkg_sms_text( WC_Order $order, array $pend ): string {
    $first = function_exists( 'mbp_tel_sms_first_name' ) ? mbp_tel_sms_first_name( (string) $order->get_billing_first_name() ) : '';
    return ( $first !== '' ? 'Hej ' . $first . '! ' : 'Hej! ' ) . 'Här är länken för att betala mellanskillnaden (' . number_format( (float) $pend['amount'], 0, ',', ' ' ) . ' kr) när du uppgraderar till '
        . mbp_pkg_label( (string) $pend['to'] ) . ': ' . $pend['url'];
}

/** Lyckade SEK-betalningar de senaste 30 dagarna som inte hör till någon order och som matchar det efterfrågade beloppet. */
function mbp_pkg_candidates( WC_Order $order ): array {
    $r = mbp_pkg_stripe( 'GET', 'payment_intents', [ 'limit' => 100, 'created' => [ 'gte' => time() - 30 * 86400 ], 'expand' => [ 'data.latest_charge' ] ] );
    if ( $r[0] >= 400 ) return [];
    $email = strtolower( (string) $order->get_billing_email() );
    $amounts = array_map( static fn( $o ) => (int) round( $o['amount'] * 100 ), array_filter( mbp_pkg_options( $order ), static fn( $o ) => $o['direction'] === 'up' ) );
    $out = [];
    foreach ( (array) ( $r[1]['data'] ?? [] ) as $pi ) {
        if ( ( $pi['status'] ?? '' ) !== 'succeeded' || strtolower( (string) ( $pi['currency'] ?? '' ) ) !== 'sek' ) continue;
        if ( ! empty( $pi['metadata']['order_id'] ) ) continue;
        if ( ! in_array( (int) $pi['amount'], $amounts, true ) ) continue;
        if ( mbp_pkg_pi_attached( (string) $pi['id'] ) ) continue;
        $ch = is_array( $pi['latest_charge'] ?? null ) ? $pi['latest_charge'] : [];
        $out[] = [
            'id' => (string) $pi['id'], 'amount' => $pi['amount'] / 100, 'createdAt' => wp_date( 'Y-m-d H:i', (int) $pi['created'] ),
            'emailMatch' => $email !== '' && strtolower( (string) ( $ch['billing_details']['email'] ?? '' ) ) === $email,
        ];
    }
    usort( $out, static fn( $a, $b ) => (int) $b['emailMatch'] <=> (int) $a['emailMatch'] ?: strcmp( $b['createdAt'], $a['createdAt'] ) );
    return array_slice( $out, 0, 10 );
}

function mbp_pkg_route_state( WP_REST_Request $req ) {
    $o = mbp_pkg_order( $req ); if ( is_wp_error( $o ) ) return $o;
    if ( mbp_pkg_pending( $o ) ) { $c = mbp_pkg_check_pending( $o ); if ( ! is_wp_error( $c ) && $c ) $o = wc_get_order( $o->get_id() ); }
    return rest_ensure_response( mbp_pkg_state_payload( $o, (bool) $req->get_param( 'candidates' ) ) );
}

function mbp_pkg_route_link( WP_REST_Request $req ) {
    $o = mbp_pkg_order( $req ); if ( is_wp_error( $o ) ) return $o;
    $opt = mbp_pkg_request( $o, $req, 'up' ); if ( is_wp_error( $opt ) ) return $opt;
    if ( mbp_pkg_pending( $o ) ) return new WP_Error( 'mbp_pkg_pending', 'Det finns redan en väntande betallänk på ordern. Avbryt den först.', [ 'status' => 409 ] );
    $who  = mbp_portal_get_current_user();
    $cents = (int) round( $opt['amount'] * 100 );
    $cur  = mbp_pkg_current_slug( $o );
    $name = 'Uppgradering ' . mbp_pkg_label( $cur ) . ' → ' . mbp_pkg_label( $opt['slug'] ) . ' (mellanskillnad, order ' . $o->get_order_number() . ')';
    $pr = mbp_pkg_stripe( 'POST', 'prices', [ 'currency' => 'sek', 'unit_amount' => $cents, 'product_data' => [ 'name' => $name ] ] );
    if ( $pr[0] >= 400 || empty( $pr[1]['id'] ) ) return new WP_Error( 'mbp_pkg_stripe', 'Stripe kunde inte skapa priset: ' . mbp_pkg_stripe_error( $pr ), [ 'status' => 502 ] );
    $md = [ 'order_id' => (string) $o->get_id(), 'kind' => 'package_upgrade', 'to' => $opt['slug'], 'from' => $cur ];
    $pl = mbp_pkg_stripe( 'POST', 'payment_links', [
        'line_items' => [ [ 'price' => $pr[1]['id'], 'quantity' => 1 ] ],
        'restrictions' => [ 'completed_sessions' => [ 'limit' => 1 ] ],
        'metadata' => $md,
        'payment_intent_data' => [ 'metadata' => $md, 'description' => $name ],
        'after_completion' => [ 'type' => 'hosted_confirmation', 'hosted_confirmation' => [ 'custom_message' => 'Tack! Din betalning är mottagen och ditt paket uppdateras.' ] ],
    ] );
    if ( $pl[0] >= 400 || empty( $pl[1]['url'] ) ) return new WP_Error( 'mbp_pkg_stripe', 'Stripe kunde inte skapa betallänken: ' . mbp_pkg_stripe_error( $pl ), [ 'status' => 502 ] );
    $pend = [
        'to' => $opt['slug'], 'from' => $cur, 'amount' => $opt['amount'], 'url' => (string) $pl[1]['url'], 'link_id' => (string) $pl[1]['id'], 'price_id' => (string) $pr[1]['id'],
        'createdAt' => current_time( 'mysql' ), 'createdBy' => (string) ( $who['name'] ?? '' ), 'labConfirmedBy' => (string) ( $who['name'] ?? '' ),
        'reset' => rest_sanitize_boolean( $req->get_param( 'reset_remiss' ) ), 'sent' => [],
    ];
    $o->update_meta_data( '_mbp_pkg_pending', wp_json_encode( $pend, JSON_UNESCAPED_UNICODE ) );
    $o->save();
    $o->add_order_note( sprintf( 'Betallänk för paketbyte %s → %s (%s kr) skapad av %s. Labbets bekräftelse bockad av %s.', mbp_pkg_label( $cur ), mbp_pkg_label( $opt['slug'] ), number_format( $opt['amount'], 0, ',', ' ' ), $who['name'] ?? '', $who['name'] ?? '' ), false );
    if ( $who && function_exists( 'mbp_portal_write_extended_log' ) ) mbp_portal_write_extended_log( 'PAKETBYTE-LANK', $o->get_id(), $who );
    return rest_ensure_response( mbp_pkg_state_payload( wc_get_order( $o->get_id() ) ) );
}

function mbp_pkg_route_send_link( WP_REST_Request $req ) {
    $o = mbp_pkg_order( $req ); if ( is_wp_error( $o ) ) return $o;
    $pend = mbp_pkg_pending( $o );
    if ( ! $pend ) return new WP_Error( 'mbp_pkg_no_pending', 'Det finns ingen väntande betallänk.', [ 'status' => 404 ] );
    $to_mail = (string) $o->get_billing_email();
    if ( $to_mail === '' ) return new WP_Error( 'mbp_bad_request', 'Ordern saknar e-postadress.', [ 'status' => 400 ] );
    $intro = '<p>Du ska uppgradera ditt provpaket till <strong>' . esc_html( mbp_pkg_label( (string) $pend['to'] ) ) . '</strong>. Mellanskillnaden är <strong>'
        . esc_html( number_format( (float) $pend['amount'], 0, ',', ' ' ) ) . ' kr</strong>.</p><p>Betala säkert med kort eller Klarna via knappen nedan. När betalningen är klar uppdateras din beställning automatiskt.</p>';
    $sent = mbp_portal_send_patient_mail( $o, $to_mail, 'Betala mellanskillnaden för din uppgradering', $intro, 'Betala ' . number_format( (float) $pend['amount'], 0, ',', ' ' ) . ' kr', (string) $pend['url'], '', 'Betala mellanskillnaden för din uppgradering', 'Betala mellanskillnaden för din uppgradering' );
    if ( ! $sent ) return new WP_Error( 'mbp_mail_failed', 'Mejlet kunde inte skickas. Kontrollera SMTP-inställningarna.', [ 'status' => 500 ] );
    $who = mbp_portal_get_current_user();
    $pend['sent'] = array_values( array_unique( array_merge( (array) ( $pend['sent'] ?? [] ), [ 'email' ] ) ) );
    $o->update_meta_data( '_mbp_pkg_pending', wp_json_encode( $pend, JSON_UNESCAPED_UNICODE ) );
    $o->save();
    $o->add_order_note( 'Betallänk för paketbyte mejlad till patienten av ' . ( $who['name'] ?? '' ) . '.', false );
    return rest_ensure_response( mbp_pkg_state_payload( wc_get_order( $o->get_id() ) ) );
}

function mbp_pkg_route_check( WP_REST_Request $req ) {
    $o = mbp_pkg_order( $req ); if ( is_wp_error( $o ) ) return $o;
    $r = mbp_pkg_check_pending( $o, true );
    if ( is_wp_error( $r ) ) return $r;
    return rest_ensure_response( mbp_pkg_state_payload( wc_get_order( $o->get_id() ) ) );
}

function mbp_pkg_route_cancel( WP_REST_Request $req ) {
    $o = mbp_pkg_order( $req ); if ( is_wp_error( $o ) ) return $o;
    $pend = mbp_pkg_pending( $o );
    if ( ! $pend ) return rest_ensure_response( mbp_pkg_state_payload( $o ) );
    // Är den redan betald avbryts inget: genomför bytet i stället.
    $c = mbp_pkg_check_pending( $o, true );
    if ( is_wp_error( $c ) ) return $c;
    $o = wc_get_order( $o->get_id() );
    if ( ! mbp_pkg_pending( $o ) ) return rest_ensure_response( mbp_pkg_state_payload( $o ) );
    $r = mbp_pkg_stripe( 'POST', 'payment_links/' . rawurlencode( (string) $pend['link_id'] ), [ 'active' => 'false' ] );
    if ( $r[0] >= 400 ) return new WP_Error( 'mbp_pkg_stripe', 'Stripe kunde inte stänga länken: ' . mbp_pkg_stripe_error( $r ), [ 'status' => 502 ] );
    $who = mbp_portal_get_current_user();
    $o->delete_meta_data( '_mbp_pkg_pending' );
    $o->save();
    $o->add_order_note( 'Betallänken för paketbyte avbröts av ' . ( $who['name'] ?? '' ) . ' (länken stängd i Stripe).', false );
    return rest_ensure_response( mbp_pkg_state_payload( wc_get_order( $o->get_id() ) ) );
}

function mbp_pkg_route_attach( WP_REST_Request $req ) {
    $o = mbp_pkg_order( $req ); if ( is_wp_error( $o ) ) return $o;
    $opt = mbp_pkg_request( $o, $req, 'up' ); if ( is_wp_error( $opt ) ) return $opt;
    $pi_id = sanitize_text_field( (string) $req->get_param( 'payment_intent' ) );
    if ( ! preg_match( '/^pi_[A-Za-z0-9]+$/', $pi_id ) ) return new WP_Error( 'mbp_bad_request', 'Ogiltigt betalnings-ID.', [ 'status' => 400 ] );
    if ( mbp_pkg_pi_attached( $pi_id ) ) return new WP_Error( 'mbp_pkg_attached', 'Betalningen är redan kopplad till en order.', [ 'status' => 409 ] );
    $pr = mbp_pkg_stripe( 'GET', 'payment_intents/' . rawurlencode( $pi_id ) );
    if ( $pr[0] >= 400 ) return new WP_Error( 'mbp_pkg_stripe', 'Stripe: ' . mbp_pkg_stripe_error( $pr ), [ 'status' => 502 ] );
    if ( ! empty( $pr[1]['metadata']['order_id'] ) ) return new WP_Error( 'mbp_pkg_attached', 'Betalningen hör redan till order ' . (int) $pr[1]['metadata']['order_id'] . '.', [ 'status' => 409 ] );
    $who = mbp_portal_get_current_user();
    $r = mbp_pkg_settle( $o, $pr[1], $opt['slug'], (int) round( $opt['amount'] * 100 ), [
        'via' => 'Stripe-betalning registrerad i efterhand', 'by' => (string) ( $who['name'] ?? '' ), 'lab_by' => (string) ( $who['name'] ?? '' ),
        'reset' => rest_sanitize_boolean( $req->get_param( 'reset_remiss' ) ), 'notify' => rest_sanitize_boolean( $req->get_param( 'notify' ) ),
        'at' => wp_date( 'Y-m-d H:i:s', (int) ( $pr[1]['created'] ?? time() ) ), 'operator' => $who,
    ] );
    if ( is_wp_error( $r ) ) return $r;
    return rest_ensure_response( mbp_portal_format_order( wc_get_order( $o->get_id() ) ) );
}

function mbp_pkg_route_downgrade( WP_REST_Request $req ) {
    $o = mbp_pkg_order( $req ); if ( is_wp_error( $o ) ) return $o;
    $opt = mbp_pkg_request( $o, $req, 'down' ); if ( is_wp_error( $opt ) ) return $opt;
    $pi_id = (string) $o->get_meta( '_stripe_intent_id' );
    if ( ! preg_match( '/^pi_[A-Za-z0-9]+$/', $pi_id ) ) return new WP_Error( 'mbp_pkg_no_pi', 'Ordern saknar Stripe-betalning att återbetala mot.', [ 'status' => 409 ] );
    $cents = (int) round( $opt['amount'] * 100 );
    // Kontrollera allt som kan kontrolleras INNAN pengar flyttas.
    $pr = mbp_pkg_stripe( 'GET', 'payment_intents/' . rawurlencode( $pi_id ), [ 'expand' => [ 'latest_charge' ] ] );
    if ( $pr[0] >= 400 ) return new WP_Error( 'mbp_pkg_stripe', 'Stripe: ' . mbp_pkg_stripe_error( $pr ), [ 'status' => 502 ] );
    $ch = is_array( $pr[1]['latest_charge'] ?? null ) ? $pr[1]['latest_charge'] : [];
    $left = (int) ( $ch['amount'] ?? 0 ) - (int) ( $ch['amount_refunded'] ?? 0 );
    if ( ( $pr[1]['status'] ?? '' ) !== 'succeeded' || $left < $cents ) return new WP_Error( 'mbp_pkg_refund_impossible', 'Stripe-betalningen går inte att återbetala med ' . number_format( $opt['amount'], 0, ',', ' ' ) . ' kr (kvar att återbetala: ' . number_format( $left / 100, 0, ',', ' ' ) . ' kr).', [ 'status' => 409 ] );
    $items = $o->get_items(); $it = reset( $items );
    if ( (float) $it->get_total() - $opt['amount'] <= 0 ) return new WP_Error( 'mbp_pkg_bad_amount', 'Beloppet blir större än vad kunden betalat.', [ 'status' => 400 ] );
    $who = mbp_portal_get_current_user();
    $idem = 'mbp_pkg_down_' . $o->get_id() . '_' . $pi_id . '_' . $opt['slug'] . '_' . count( mbp_pkg_json_list( $o, '_mbp_package_changes' ) );
    $rf = mbp_pkg_stripe( 'POST', 'refunds', [
        'payment_intent' => $pi_id, 'amount' => $cents, 'reason' => 'requested_by_customer',
        'metadata' => [ 'order_id' => (string) $o->get_id(), 'kind' => 'package_downgrade', 'to' => $opt['slug'] ],
    ], $idem );
    if ( $rf[0] >= 400 || empty( $rf[1]['id'] ) || ! in_array( $rf[1]['status'] ?? '', [ 'succeeded', 'pending' ], true ) ) {
        return new WP_Error( 'mbp_pkg_stripe', 'Återbetalningen misslyckades hos Stripe, ordern är oförändrad: ' . mbp_pkg_stripe_error( $rf ), [ 'status' => 502 ] );
    }
    $r = mbp_pkg_apply( $o, $opt['slug'], [
        'kind' => 'downgrade', 'amount' => $opt['amount'], 'ref' => (string) $rf[1]['id'], 'via' => 'Stripe-återbetalning', 'by' => (string) ( $who['name'] ?? '' ),
        'lab_by' => (string) ( $who['name'] ?? '' ), 'reset' => rest_sanitize_boolean( $req->get_param( 'reset_remiss' ) ), 'force' => true, 'notify' => true, 'operator' => $who,
    ] );
    if ( is_wp_error( $r ) ) {
        $o->add_order_note( 'VARNING: ' . number_format( $opt['amount'], 0, ',', ' ' ) . ' kr återbetalades i Stripe (' . $rf[1]['id'] . ') men paketbytet kunde inte registreras: ' . $r->get_error_message() . ' Registrera bytet manuellt.', false );
        return $r;
    }
    return rest_ensure_response( mbp_portal_format_order( wc_get_order( $o->get_id() ) ) );
}

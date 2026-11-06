<?php
/**
 * Provitalia – faktureringsunderlag (steg 5).
 *
 * Provitalia betalar inte vid beställning utan faktureras i efterhand per paket. Den här filen ger ägaren
 * ett underlag per månad: antal och belopp per paket, rad per order, och en markering "fakturerad"
 * så att inget faktureras två gånger eller glöms.
 *
 * Underlaget innehåller INGA personuppgifter (varken namn, e-post, telefon eller personnummer): bara
 * ordernummer, Provitalias order-id, paket, datum och belopp. Därför fungerar det även efter att
 * patientuppgifterna raderats. Avbrutna ordrar ingår inte. Markeringen påverkar inte orderns WooCommerce-status.
 *
 * Meta: _mbp_pv_invoiced_at (ISO 8601), _mbp_pv_invoiced_by, _mbp_pv_invoice_ref (fri referens, t.ex. fakturanummer).
 */

if ( ! defined( 'ABSPATH' ) ) exit;

const MBP_PV_INVOICE_MAX_IDS = 500;

/** 'ÅÅÅÅ-MM' -> [ start_ts, end_ts, 'ÅÅÅÅ-MM' ] i WP:s tidszon (svensk månad), eller null vid ogiltigt värde. */
function mbp_pv_invoice_month_range( $month ): ?array {
    if ( ! is_string( $month ) || ! preg_match( '/^(\d{4})-(0[1-9]|1[0-2])$/D', $month, $m ) ) return null;
    if ( (int) $m[1] < 2020 || (int) $m[1] > 2100 ) return null;
    $tz    = wp_timezone();
    $start = new DateTimeImmutable( $m[1] . '-' . $m[2] . '-01 00:00:00', $tz );
    $next  = $start->modify( '+1 month' );
    return [ $start->getTimestamp(), $next->getTimestamp() - 1, $month ];
}

/** Belopp i hela öre (undviker flyttalsfel när man summerar). */
function mbp_pv_cents( $amount ): int {
    return (int) round( (float) $amount * 100 );
}

function mbp_pv_invoice_package_name( WC_Order $order ): string {
    foreach ( $order->get_items() as $item ) return (string) $item->get_name();
    return '';
}

/** En rad i underlaget. Inga personuppgifter. */
function mbp_pv_invoice_row( WC_Order $order ): array {
    $created = $order->get_date_created();
    return [
        'orderId'        => $order->get_id(),
        'orderNumber'    => (string) $order->get_order_number(),
        'partnerOrderId' => (string) $order->get_meta( '_mbp_partner_order_id' ),
        'packageKey'     => (string) $order->get_meta( '_mbp_partner_package_key' ),
        'packageName'    => mbp_pv_invoice_package_name( $order ),
        'createdAt'      => mbp_portal_wc_datetime_to_iso( $created ),
        'totalCents'     => mbp_pv_cents( $order->get_total() ),
        'taxCents'       => mbp_pv_cents( $order->get_total_tax() ),
        'currency'       => (string) $order->get_currency(),
        'status'         => mbp_partner_order_status( $order ),
        'stage'          => mbp_pv_stage( $order ),
        'invoicedAt'     => (string) $order->get_meta( '_mbp_pv_invoiced_at' ) ?: null,
        'invoicedBy'     => (string) $order->get_meta( '_mbp_pv_invoiced_by' ) ?: null,
        'invoiceRef'     => (string) $order->get_meta( '_mbp_pv_invoice_ref' ) ?: null,
    ];
}

/** Lägger en rad till en summeringspost. */
function mbp_pv_invoice_add( array $t, array $r ): array {
    $t['count']++;
    $t['totalCents'] += $r['totalCents'];
    if ( $r['invoicedAt'] ) { $t['invoicedCount']++; $t['invoicedCents'] += $r['totalCents']; }
    else                    { $t['openCount']++;     $t['openCents']     += $r['totalCents']; }
    return $t;
}

/** Summerar rader per paket (och totalt). Ren funktion. */
function mbp_pv_invoice_summarize( array $rows ): array {
    $zero = [ 'count' => 0, 'totalCents' => 0, 'openCount' => 0, 'openCents' => 0, 'invoicedCount' => 0, 'invoicedCents' => 0 ];
    $by = []; $tot = $zero;
    foreach ( $rows as $r ) {
        $k = $r['packageKey'];
        if ( ! isset( $by[ $k ] ) ) $by[ $k ] = [ 'packageKey' => $k, 'packageName' => $r['packageName'] ] + $zero;
        $by[ $k ] = mbp_pv_invoice_add( $by[ $k ], $r );
        $tot      = mbp_pv_invoice_add( $tot, $r );
    }
    ksort( $by );
    return [ array_values( $by ), $tot ];
}

/** Provitalia-ordrar som ska faktureras (ej avbrutna) i ett tidsintervall. */
function mbp_pv_invoice_orders( int $from_ts, int $to_ts ): array {
    $ids = wc_get_orders( [
        'limit'        => -1,
        'return'       => 'ids',
        'orderby'      => 'date',
        'order'        => 'ASC',
        'date_created' => $from_ts . '...' . $to_ts,
        'meta_key'     => '_mbp_brand',
        'meta_value'   => 'provitalia',
    ] );
    $out = [];
    foreach ( $ids as $id ) {
        $o = wc_get_order( (int) $id );
        if ( ! $o || ! mbp_portal_is_provitalia_order( $o ) ) continue;
        $out[] = $o;
    }
    return $out;
}

function mbp_pv_rest_invoicing( WP_REST_Request $req ) {
    $month = $req->get_param( 'month' );
    if ( $month === null || $month === '' ) $month = ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m' );
    $range = mbp_pv_invoice_month_range( $month );
    if ( ! $range ) return new WP_Error( 'mbp_bad_request', 'Ogiltig månad. Använd formatet ÅÅÅÅ-MM.', [ 'status' => 400 ] );

    $rows = []; $cancelled = 0;
    foreach ( mbp_pv_invoice_orders( $range[0], $range[1] ) as $o ) {
        if ( mbp_partner_order_status( $o ) === 'cancelled' ) { $cancelled++; continue; }
        $rows[] = mbp_pv_invoice_row( $o );
    }
    [ $by_package, $totals ] = mbp_pv_invoice_summarize( $rows );

    // Ofakturerat från tidigare månader: så att inget glöms bort.
    $earlier = [ 'count' => 0, 'totalCents' => 0, 'oldestMonth' => null ];
    // Nedre gräns 2020-01-01 (inte 0: WooCommerce tolkar 0 som "ingen gräns angiven" och ger då tomt resultat).
    foreach ( mbp_pv_invoice_orders( 1577836800, $range[0] - 1 ) as $o ) {
        if ( $o->get_meta( '_mbp_pv_invoiced_at' ) || mbp_partner_order_status( $o ) === 'cancelled' ) continue;
        $earlier['count']++; $earlier['totalCents'] += mbp_pv_cents( $o->get_total() );
        $c = $o->get_date_created();
        $ym = $c ? ( new DateTimeImmutable( '@' . $c->getTimestamp() ) )->setTimezone( wp_timezone() )->format( 'Y-m' ) : null;
        if ( $ym && ( $earlier['oldestMonth'] === null || $ym < $earlier['oldestMonth'] ) ) $earlier['oldestMonth'] = $ym;
    }

    return rest_ensure_response( [
        'month'     => $range[2],
        'rows'      => $rows,
        'byPackage' => $by_package,
        'totals'    => $totals,
        'cancelled' => $cancelled,
        'earlierOpen' => $earlier,
    ] );
}

/** Markerar/avmarkerar fakturerad. Returnerar resultat per order. */
function mbp_pv_invoice_mark_many( array $ids, bool $invoiced, string $ref, array $operator ): array {
    $by  = (string) ( $operator['name'] ?? '' );
    $out = [];
    foreach ( array_slice( array_values( array_unique( array_map( 'intval', $ids ) ) ), 0, MBP_PV_INVOICE_MAX_IDS ) as $id ) {
        $o = wc_get_order( $id );
        if ( ! $o || ! mbp_portal_is_provitalia_order( $o ) ) { $out[] = [ 'id' => $id, 'ok' => false, 'error' => 'Hittades inte' ]; continue; }
        if ( mbp_partner_order_status( $o ) === 'cancelled' ) { $out[] = [ 'id' => $id, 'ok' => false, 'error' => 'Avbruten order faktureras inte' ]; continue; }
        $was = (bool) $o->get_meta( '_mbp_pv_invoiced_at' );
        if ( $invoiced && $was )  { $out[] = [ 'id' => $id, 'ok' => false, 'error' => 'Redan fakturerad' ]; continue; }
        if ( ! $invoiced && ! $was ) { $out[] = [ 'id' => $id, 'ok' => false, 'error' => 'Inte markerad som fakturerad' ]; continue; }
        if ( $invoiced ) {
            $o->update_meta_data( '_mbp_pv_invoiced_at', ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'c' ) );
            $o->update_meta_data( '_mbp_pv_invoiced_by', $by );
            if ( $ref !== '' ) $o->update_meta_data( '_mbp_pv_invoice_ref', $ref ); else $o->delete_meta_data( '_mbp_pv_invoice_ref' );
            $o->add_order_note( 'Markerad som fakturerad' . ( $ref !== '' ? ' (' . $ref . ')' : '' ) . ( $by !== '' ? ' av ' . $by : '' ) . '.', false );
        } else {
            $o->delete_meta_data( '_mbp_pv_invoiced_at' );
            $o->delete_meta_data( '_mbp_pv_invoiced_by' );
            $o->delete_meta_data( '_mbp_pv_invoice_ref' );
            $o->add_order_note( 'Faktureringsmarkeringen togs bort' . ( $by !== '' ? ' av ' . $by : '' ) . '.', false );
        }
        $o->save();
        mbp_portal_write_extended_log( $invoiced ? 'PROVITALIA-FAKTURERAD' : 'PROVITALIA-FAKTURERING-ANGRAD', $id, $operator );
        $out[] = [ 'id' => $id, 'ok' => true ];
    }
    return $out;
}

function mbp_pv_rest_invoicing_mark( WP_REST_Request $req ) {
    $ids = $req->get_param( 'order_ids' );
    if ( ! is_array( $ids ) || ! $ids ) return new WP_Error( 'mbp_bad_request', 'Välj minst en order.', [ 'status' => 400 ] );
    if ( count( $ids ) > MBP_PV_INVOICE_MAX_IDS ) return new WP_Error( 'mbp_bad_request', 'Högst ' . MBP_PV_INVOICE_MAX_IDS . ' ordrar åt gången.', [ 'status' => 400 ] );
    $ref = trim( sanitize_text_field( (string) $req->get_param( 'reference' ) ) );
    if ( mb_strlen( $ref ) > 60 ) return new WP_Error( 'mbp_bad_request', 'Referensen får vara högst 60 tecken.', [ 'status' => 400 ] );
    $res = mbp_pv_invoice_mark_many( $ids, (bool) $req->get_param( 'invoiced' ), $ref, (array) mbp_portal_get_current_user() );
    return rest_ensure_response( [
        'results' => $res,
        'changed' => count( array_filter( $res, fn( $r ) => $r['ok'] ) ),
        'skipped' => count( array_filter( $res, fn( $r ) => ! $r['ok'] ) ),
    ] );
}

function mbp_portal_register_partner_invoicing_routes(): void {
    $owner = 'mbp_portal_agare_required'; // pengar: bara ägaren
    register_rest_route( 'mbp/v1', '/provitalia/invoicing', [
        'methods' => 'GET', 'callback' => 'mbp_pv_rest_invoicing', 'permission_callback' => $owner,
    ] );
    register_rest_route( 'mbp/v1', '/provitalia/invoicing/mark', [
        'methods' => 'POST', 'callback' => 'mbp_pv_rest_invoicing_mark', 'permission_callback' => $owner,
    ] );
}

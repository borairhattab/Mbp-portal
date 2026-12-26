<?php
/**
 * Månadsrapport för kliniker: genomförda provtagningar per månad, land (norsk/svensk patient)
 * och ersättning enligt Bilaga A i klinikavtalet. Samma underlag visas för personalen
 * (Inställningar > Kliniker > Fakturaunderlag) och för kliniken själv (klinikportalens Rapport-flik).
 * Inga personuppgifter: bara ordernummer, tidpunkt, provkit-ID och land.
 *
 * Uteblivna och sent avbokade besök ingår inte; kliniken redovisar dem separat tills vidare.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/** Ersättning per genomförd provtagning i SEK exkl. moms, per patientens land. Kan ändras via option mbp_clinic_report_rates. */
function mbp_clinic_report_rates(): array {
    $rates = [ 'NO' => 500, 'SE' => 300 ];
    $saved = get_option( 'mbp_clinic_report_rates', [] );
    if ( is_array( $saved ) ) {
        foreach ( [ 'NO', 'SE' ] as $c ) {
            if ( isset( $saved[ $c ] ) && is_numeric( $saved[ $c ] ) && (float) $saved[ $c ] >= 0 ) $rates[ $c ] = (float) $saved[ $c ];
        }
    }
    return $rates;
}

/**
 * Lägger till belopp på varje rad och räknar summor per land och totalt. Ren funktion (testas utan WordPress).
 * Varje rad har minst 'country' ('NO' eller 'SE'); okänt land räknas som SE.
 */
function mbp_clinic_report_summarize( array $rows, array $rates ): array {
    $by = [ 'NO' => [ 'country' => 'NO', 'count' => 0, 'rate' => (float) $rates['NO'], 'amount' => 0.0 ], 'SE' => [ 'country' => 'SE', 'count' => 0, 'rate' => (float) $rates['SE'], 'amount' => 0.0 ] ];
    foreach ( $rows as $i => $r ) {
        $c = ( $r['country'] ?? 'SE' ) === 'NO' ? 'NO' : 'SE';
        $rows[ $i ]['country'] = $c;
        $rows[ $i ]['amount']  = $by[ $c ]['rate'];
        $by[ $c ]['count']++;
        $by[ $c ]['amount'] += $by[ $c ]['rate'];
    }
    return [
        'currency'  => 'SEK',
        'rows'      => $rows,
        'byCountry' => array_values( $by ),
        'count'     => $by['NO']['count'] + $by['SE']['count'],
        'total'     => $by['NO']['amount'] + $by['SE']['amount'],
    ];
}

/** Månadens första dag och första dagen i nästa månad, eller null om månaden är ogiltig. */
function mbp_clinic_report_range( string $month ): ?array {
    if ( ! preg_match( '/^(\d{4})-(0[1-9]|1[0-2])$/', $month, $m ) ) return null;
    return [ $month . '-01 00:00:00', gmdate( 'Y-m-d', gmmktime( 0, 0, 0, (int) $m[2] + 1, 1, (int) $m[1] ) ) . ' 00:00:00' ];
}

/** Hämtar rapporten för en klinik och månad. Ångrade registreringar ingår inte (status 'used' krävs). */
function mbp_clinic_report_data( array $clinic, string $month ): ?array {
    global $wpdb;
    $range = mbp_clinic_report_range( $month );
    if ( ! $range ) return null;
    $kits = $wpdb->get_results( $wpdb->prepare(
        "SELECT kit_id, order_id, used_at FROM {$wpdb->prefix}mbp_clinic_kits WHERE clinic_id = %d AND status = 'used' AND used_at >= %s AND used_at < %s ORDER BY used_at ASC, id ASC",
        (int) $clinic['id'], $range[0], $range[1]
    ), ARRAY_A ) ?: [];
    $rows = [];
    foreach ( $kits as $r ) {
        $order = $r['order_id'] ? wc_get_order( (int) $r['order_id'] ) : null;
        $rows[] = [
            'orderNumber' => $order ? mbp_portal_order_label( $order ) : '',
            'sampledAt'   => $r['used_at'],
            'kitId'       => $r['kit_id'],
            'country'     => $order ? mbp_portal_order_market( $order ) : 'SE',
        ];
    }
    return [ 'clinic' => $clinic['name'], 'month' => $month ] + mbp_clinic_report_summarize( $rows, mbp_clinic_report_rates() );
}

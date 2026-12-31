<?php
/**
 * Automatisk gallring av personuppgifter på niptonline-ordrar (integritetspolicyn, punkt 7).
 *
 * Beslut (ägaren, 2026-12-29):
 *  B1  SMS, samtalslogg och meddelanden raderas 12 månader efter "Avsluta ärende".
 *  B2  Hälsodeklaration och personnummer raderas 30 dagar efter att journalposten skickats OCH signerats i Vivi Care.
 *      Personnumret väntar dessutom tills ärendet är avslutat (provsvar och kön-PDF låses upp med personnumret),
 *      men aldrig längre än 12 månader efter journalföringen.
 *  B3  Orderns kunduppgifter anonymiseras när bokföringstiden gått ut: efter utgången av det sjunde året efter köpet.
 *
 * Läge (WordPress-option mbp_gallring_mode):
 *   off  gör ingenting
 *   dry  räknar och loggar vad som SKULLE raderas, ändrar inget (standard; en deploy raderar alltså aldrig något)
 *   on   raderar på riktigt
 * Resultatet av senaste körningen ligger i optionen mbp_gallring_last (bara antal, inga personuppgifter).
 *
 * Gäller bara ordrar med _mbp_brand = niptonline. Provitalia-ordrar och minablodprover.se rörs aldrig.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const MBP_GALLRING_HD_DAYS           = 30;
const MBP_GALLRING_PNR_BACKSTOP_DAYS = 365;
const MBP_GALLRING_MSG_MONTHS        = 12;
const MBP_GALLRING_ORDER_YEARS       = 7;
const MBP_GALLRING_MAX_ORDERS        = 5000;

/* ---------------- ren beslutslogik (testas utan WordPress) ---------------- */

/**
 * Journalstatus ur ordermetan.
 * ok = hälsodeklarationen är skickad till Vivi Care och alla poster är signerade. latest = tidpunkten för senaste posten.
 */
function mbp_gallring_journal_state( $records_json, string $hd_sent_at ): array {
    $out = [ 'ok' => false, 'latest' => 0 ];
    if ( $hd_sent_at === '' ) return $out;
    $records = is_string( $records_json ) ? json_decode( $records_json, true ) : $records_json;
    if ( ! is_array( $records ) || ! $records ) return $out;
    $latest = 0;
    foreach ( $records as $r ) {
        if ( ! is_array( $r ) || empty( $r['signed'] ) ) return $out;          // en osignerad post: radera ingenting
        $t = isset( $r['at'] ) ? (int) strtotime( (string) $r['at'] ) : 0;
        if ( $t <= 0 ) return $out;
        if ( $t > $latest ) $latest = $t;
    }
    return [ 'ok' => true, 'latest' => $latest ];
}

/** Hälsodeklarationen ska bort: 30 dagar efter senaste signerade journalpost. */
function mbp_gallring_hd_due( array $journal, int $now ): bool {
    return $journal['ok'] && $journal['latest'] > 0 && $now >= $journal['latest'] + MBP_GALLRING_HD_DAYS * 86400;
}

/** Personnumret ska bort: som hälsodeklarationen, men först när ärendet är avslutat (eller efter 12 månader). */
function mbp_gallring_pnr_due( array $journal, string $closed_at, int $now ): bool {
    if ( ! mbp_gallring_hd_due( $journal, $now ) ) return false;
    return $closed_at !== '' || $now >= $journal['latest'] + MBP_GALLRING_PNR_BACKSTOP_DAYS * 86400;
}

/** SMS, samtal och meddelanden ska bort: 12 månader efter "Avsluta ärende". */
function mbp_gallring_msgs_due( string $closed_at, int $now ): bool {
    if ( $closed_at === '' ) return false;
    $t = strtotime( $closed_at );
    return $t > 0 && $now >= strtotime( '+' . MBP_GALLRING_MSG_MONTHS . ' months', $t );
}

/** Orderns kunduppgifter ska bort: räkenskapsinformation sparas till utgången av det sjunde året efter köpåret. */
function mbp_gallring_order_due( int $created_ts, int $now ): bool {
    if ( $created_ts <= 0 ) return false;
    return (int) gmdate( 'Y', $created_ts ) < (int) gmdate( 'Y', $now ) - MBP_GALLRING_ORDER_YEARS;
}

/* ---------------- körning ---------------- */

function mbp_gallring_mode(): string {
    $m = get_option( 'mbp_gallring_mode', 'dry' );
    return in_array( $m, [ 'off', 'dry', 'on' ], true ) ? $m : 'dry';
}

function mbp_gallring_actor(): array {
    return [ 'id' => 0, 'name' => 'System (gallring)', 'email' => '-', 'role' => 'system' ];
}

/** Antal rader (dry) eller raderade rader (on) för en order i meddelandetabellerna. */
function mbp_gallring_messages( int $order_id, bool $apply ): int {
    global $wpdb;
    $n = 0;
    $wpdb->suppress_errors( true );
    foreach ( [ 'mbp_portal_messages', 'mbp_portal_telephony_log' ] as $t ) {
        $table = $wpdb->prefix . $t;
        if ( $apply ) {
            $r = $wpdb->delete( $table, [ 'order_id' => $order_id ], [ '%d' ] );
            $n += $r ? (int) $r : 0;
        } else {
            $n += (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE order_id = %d", $order_id ) );
        }
    }
    $wpdb->suppress_errors( false );
    return $n;
}

/**
 * Går igenom niptonline-ordrarna (äldsta först) och tillämpar B1–B3 enligt läget.
 * Returnerar bara antal.
 */
function mbp_gallring_run(): array {
    $mode = mbp_gallring_mode();
    $res  = [ 'mode' => $mode, 'at' => gmdate( 'c' ), 'checked' => 0, 'hd' => 0, 'pnr' => 0, 'msgOrders' => 0, 'msgRows' => 0, 'orders' => 0 ];
    if ( $mode === 'off' || ! function_exists( 'wc_get_orders' ) ) return $res;

    $apply = $mode === 'on';
    $now   = time();
    $actor = mbp_gallring_actor();
    $page  = 100;

    for ( $offset = 0; $offset < MBP_GALLRING_MAX_ORDERS; $offset += $page ) {
        $ids = wc_get_orders( [
            'type'       => 'shop_order',
            'limit'      => $page,
            'offset'     => $offset,
            'orderby'    => 'date',
            'order'      => 'ASC',
            'return'     => 'ids',
            'meta_key'   => '_mbp_brand',
            'meta_value' => 'niptonline',
        ] );
        if ( ! $ids ) break;

        foreach ( $ids as $id ) {
            $o = wc_get_order( $id );
            if ( ! $o ) continue;
            $res['checked']++;
            $closed  = (string) $o->get_meta( '_mbp_nipt_closed_at' );
            $journal = mbp_gallring_journal_state( $o->get_meta( '_mbp_vivi_records' ), (string) $o->get_meta( '_mbp_vivi_hd_sent_at' ) );
            $dirty   = false;

            // B2: hälsodeklaration (inte medan patienten har den öppnad för rättelse)
            if ( (string) $o->get_meta( '_mbp_hd_enc' ) !== '' && (string) $o->get_meta( '_mbp_hd_reopened_at' ) === ''
                 && mbp_gallring_hd_due( $journal, $now ) ) {
                $res['hd']++;
                if ( $apply ) {
                    mbp_portal_hd_remove_data( $o );
                    $o->add_order_note( 'Gallring: hälsodeklarationen raderades automatiskt 30 dagar efter signerad journalföring.', false );
                    $dirty = true;
                    mbp_portal_write_extended_log( 'GALLRING-HD', (int) $id, $actor );
                }
            }
            // B2: personnummer
            if ( (string) $o->get_meta( '_mbp_pnr_enc' ) !== '' && mbp_gallring_pnr_due( $journal, $closed, $now ) ) {
                $res['pnr']++;
                if ( $apply ) {
                    $o->delete_meta_data( '_mbp_pnr_enc' );
                    $o->delete_meta_data( '_mbp_pnr_masked' );
                    $o->update_meta_data( '_mbp_pnr_gallrat_at', current_time( 'mysql' ) );
                    $o->add_order_note( 'Gallring: personnumret raderades automatiskt efter signerad journalföring och avslutat ärende.', false );
                    $dirty = true;
                    mbp_portal_write_extended_log( 'GALLRING-PNR', (int) $id, $actor );
                }
            }
            // B1: SMS, samtal och meddelanden
            if ( (string) $o->get_meta( '_mbp_gallring_msgs_at' ) === '' && mbp_gallring_msgs_due( $closed, $now ) ) {
                $rows = mbp_gallring_messages( (int) $id, $apply );
                $res['msgOrders']++;
                $res['msgRows'] += $rows;
                if ( $apply ) {
                    $o->update_meta_data( '_mbp_gallring_msgs_at', current_time( 'mysql' ) );
                    $dirty = true;
                    mbp_portal_write_extended_log( 'GALLRING-MEDDELANDEN', (int) $id, $actor );
                }
            }
            // B3: orderns kunduppgifter när bokföringstiden gått ut
            $created = $o->get_date_created();
            if ( (string) $o->get_meta( '_anonymized' ) !== 'yes' && $created && mbp_gallring_order_due( (int) $created->getTimestamp(), $now ) ) {
                $res['orders']++;
                if ( $apply ) {
                    foreach ( [ '_mbp_pnr_enc', '_mbp_pnr_masked', '_mbp_hd_enc' ] as $k ) $o->delete_meta_data( $k );
                    $o->save();                                   // WooCommerces rensare läser sparad data
                    if ( class_exists( 'WC_Privacy_Erasers' ) ) WC_Privacy_Erasers::remove_order_personal_data( $o );
                    $o->update_meta_data( '_mbp_gallring_order_at', current_time( 'mysql' ) );
                    $dirty = true;
                    mbp_portal_write_extended_log( 'GALLRING-ORDER', (int) $id, $actor );
                }
            }
            if ( $dirty ) $o->save();
        }
        if ( count( $ids ) < $page ) break;
    }

    update_option( 'mbp_gallring_last', wp_json_encode( $res ), false );
    if ( function_exists( 'wc_get_logger' ) && ( $res['hd'] || $res['pnr'] || $res['msgOrders'] || $res['orders'] ) ) {
        wc_get_logger()->info(
            sprintf( 'gallring (%s): %d hälsodeklarationer, %d personnummer, %d ordrar med meddelanden (%d rader), %d ordrar anonymiserade',
                $mode, $res['hd'], $res['pnr'], $res['msgOrders'], $res['msgRows'], $res['orders'] ),
            [ 'source' => 'mbp-gallring' ]
        );
    }
    return $res;
}

add_action( 'mbp_gallring_daily', 'mbp_gallring_run' );
add_action( 'init', function () {
    if ( ! wp_next_scheduled( 'mbp_gallring_daily' ) ) {
        wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'daily', 'mbp_gallring_daily' );
    }
} );

<?php
/**
 * Partner-API (Provitalia), steg 4: provsvar (PDF) och radering.
 *
 * Flöde:
 *   1. Personal laddar upp provsvarets PDF på ordern i portalen  -> webhook result_ready
 *   2. Provitalia hämtar:  GET  /partner/orders/{id}/result       (flera gånger tillåtet)
 *   3. Provitalia kvitterar: POST /partner/orders/{id}/result/ack  (först efter minst en hämtning)
 *   4. Radering sker MANUELLT (en eller flera ordrar åt gången) när ordern är kvitterad:
 *        - patientuppgifter: namn, e-post, telefon, adress, personnummer, analystabellens kundrad
 *        - PDF: filen raderas från servern
 *      En valfri automatisk radering (av som standard) kan slås på av ägaren.
 *
 * PDF:en lagras krypterad (libsodium secretbox) i en mapp UTANFÖR webbroten, med slumpat filnamn.
 * Inget raderas innan Provitalia har kvitterat. Allt som raderas loggas i åtkomstloggen.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const MBP_PV_RESULT_MAX_BYTES  = 10 * 1024 * 1024; // 10 MB
const MBP_PV_PDF_KEEP_DAYS     = 10;               // automatisk PDF-radering tidigast så här många dagar efter kvittens
const MBP_PV_NOACK_WARN_DAYS   = 3;                // varning om ej kvitterat så här länge efter uppladdning
const MBP_PV_PATIENT_DAYS_DEF  = 30;               // automatisk radering av patientuppgifter (om påslagen): dagar efter kvittens

/* =============================================================
   LAGRING OCH KRYPTERING
   ============================================================= */

function mbp_pv_result_dir(): string {
    if ( defined( 'MBP_PV_RESULT_DIR' ) ) return rtrim( MBP_PV_RESULT_DIR, '/' );
    return dirname( rtrim( ABSPATH, '/' ) ) . '/mbp-private/provitalia-results';
}

/** Skapar mappen (0700) med spärrfiler om den saknas. Returnerar '' vid lyckat, annars felmeddelande. */
function mbp_pv_result_dir_ensure(): string {
    $d = mbp_pv_result_dir();
    if ( ! is_dir( $d ) && ! @mkdir( $d, 0700, true ) && ! is_dir( $d ) ) return 'Kunde inte skapa lagringsmappen.';
    if ( ! is_writable( $d ) ) return 'Lagringsmappen är inte skrivbar.';
    if ( ! file_exists( $d . '/.htaccess' ) ) @file_put_contents( $d . '/.htaccess', "Require all denied\nDeny from all\n" );
    if ( ! file_exists( $d . '/index.php' ) )  @file_put_contents( $d . '/index.php', "<?php // tyst\n" );
    return '';
}

function mbp_pv_result_key(): string {
    if ( ! defined( 'MBP_PNR_KEY_B64' ) ) return '';
    $raw = base64_decode( MBP_PNR_KEY_B64, true );
    if ( ! is_string( $raw ) || strlen( $raw ) !== 32 ) return '';
    return sodium_crypto_generichash( 'mbp-pv-result|' . $raw, '', 32 ); // egen nyckel härledd ur PNR-nyckeln
}

/** @return string|false */
function mbp_pv_result_encrypt( string $plain ) {
    $key = mbp_pv_result_key();
    if ( $key === '' ) return false;
    $nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
    return $nonce . sodium_crypto_secretbox( $plain, $nonce, $key );
}

/** @return string|false */
function mbp_pv_result_decrypt( string $blob ) {
    $key = mbp_pv_result_key();
    if ( $key === '' || strlen( $blob ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) return false;
    return sodium_crypto_secretbox_open( substr( $blob, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $blob, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $key );
}

/** Kontrollerar att innehållet är en PDF inom storleksgränsen. Returnerar '' om det duger, annars felmeddelande. */
function mbp_pv_result_validate_bytes( string $bytes ): string {
    $n = strlen( $bytes );
    if ( $n === 0 ) return 'Filen är tom.';
    if ( $n > MBP_PV_RESULT_MAX_BYTES ) return 'Filen är för stor (högst 10 MB).';
    if ( strncmp( $bytes, '%PDF-', 5 ) !== 0 ) return 'Filen är inte en PDF.';
    if ( function_exists( 'finfo_open' ) ) {
        $f = finfo_open( FILEINFO_MIME_TYPE );
        $m = $f ? finfo_buffer( $f, $bytes ) : false;
        if ( $m !== false && $m !== 'application/pdf' ) return 'Filen är inte en PDF.';
    }
    return '';
}

/* =============================================================
   ORDERDATA
   ============================================================= */

function mbp_pv_result_meta( WC_Order $order ): ?array {
    $raw = $order->get_meta( '_mbp_pv_result' );
    $m   = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
    return is_array( $m ) ? $m : null;
}

function mbp_pv_ts( $iso ): int { return $iso ? (int) strtotime( (string) $iso ) : 0; }

/** Kan patientuppgifterna raderas nu? (kvitterat och ännu inte raderat) */
function mbp_pv_can_delete_patient( WC_Order $o ): bool {
    return mbp_portal_is_provitalia_order( $o ) && ( (bool) $o->get_meta( '_mbp_pv_result_acked_at' ) || mbp_pv_is_cancelled( $o ) ) && ! $o->get_meta( '_mbp_pv_data_deleted_at' ) && ! mbp_pv_corr_open( $o );
}

/** Kan PDF:en raderas nu? (kvitterat, finns kvar) */
function mbp_pv_can_delete_pdf( WC_Order $o ): bool {
    $m = mbp_pv_result_meta( $o );
    return mbp_portal_is_provitalia_order( $o ) && $m && ! empty( $m['file'] ) && ( (bool) $o->get_meta( '_mbp_pv_result_acked_at' ) || mbp_pv_is_cancelled( $o ) ) && ! $o->get_meta( '_mbp_pv_result_purged_at' ) && ! mbp_pv_corr_open( $o );
}

/** Resultatdelen av portalens orderobjekt (null om inget svar uppladdats). */
function mbp_pv_result_view( WC_Order $o ): ?array {
    $m = mbp_pv_result_meta( $o );
    if ( ! $m ) return null;
    $acked = (string) $o->get_meta( '_mbp_pv_result_acked_at' );
    return [
        'uploadedAt'      => $m['uploaded_at'] ?? null,
        'uploadedBy'      => $m['uploaded_by'] ?? null,
        'size'            => (int) ( $m['size'] ?? 0 ),
        'sha256'          => $m['sha256'] ?? null,
        'version'         => max( 1, (int) ( $m['versions'] ?? 1 ) ),
        'history'         => array_map( static fn( $h ) => [
            'version' => (int) ( $h['version'] ?? 0 ), 'sha256' => $h['sha256'] ?? null, 'size' => (int) ( $h['size'] ?? 0 ),
            'uploadedAt' => $h['uploaded_at'] ?? null, 'uploadedBy' => $h['uploaded_by'] ?? null, 'ackedAt' => $h['acked_at'] ?? null, 'replacedAt' => $h['replaced_at'] ?? null,
        ], (array) ( $m['history'] ?? [] ) ),
        'fetchedAt'       => (string) $o->get_meta( '_mbp_pv_result_fetched_at' ) ?: null,
        'ackedAt'         => $acked ?: null,
        'purgedAt'        => (string) $o->get_meta( '_mbp_pv_result_purged_at' ) ?: null,
        'deleteAfter'     => $acked ? gmdate( 'c', mbp_pv_ts( $acked ) + MBP_PV_PDF_KEEP_DAYS * DAY_IN_SECONDS ) : null,
        'noAckWarning'    => ! $acked && mbp_pv_ts( $m['uploaded_at'] ?? '' ) && ( time() - mbp_pv_ts( $m['uploaded_at'] ) ) > MBP_PV_NOACK_WARN_DAYS * DAY_IN_SECONDS,
        'canDeletePatient' => mbp_pv_can_delete_patient( $o ),
        'canDeletePdf'     => mbp_pv_can_delete_pdf( $o ),
    ];
}

/** Steg i Provitalia-ärendet. */
function mbp_pv_stage( WC_Order $o ): string {
    if ( $o->get_meta( '_mbp_pv_data_deleted_at' ) ) return 'raderad';
    if ( $o->get_meta( '_mbp_pv_result_acked_at' ) ) return 'hamtat';
    if ( mbp_pv_result_meta( $o ) ) return 'svar_uppladdat';
    if ( $o->get_meta( '_mbp_remisser_done_at' ) ) return 'remiss_skickad'; // "Remisser skickade" (Giddir + LabPortalen)
    return 'ny';
}

/* =============================================================
   UPPLADDNING (personal)
   ============================================================= */

function mbp_pv_is_uploaded( string $path ): bool {
    return is_uploaded_file( $path ) || ( defined( 'MBP_PV_ALLOW_ANY_UPLOAD' ) && MBP_PV_ALLOW_ANY_UPLOAD );
}

/** Sparar en PDF på ordern (byter ut en tidigare). Returnerar den nya metan eller WP_Error. */
function mbp_pv_result_store( WC_Order $order, string $pdf, string $by ) {
    $err = mbp_pv_result_validate_bytes( $pdf );
    if ( $err !== '' ) return new WP_Error( 'mbp_bad_pdf', $err, [ 'status' => 422 ] );
    $err = mbp_pv_result_dir_ensure();
    if ( $err !== '' ) return new WP_Error( 'mbp_storage', $err, [ 'status' => 500 ] );
    $blob = mbp_pv_result_encrypt( $pdf );
    if ( $blob === false ) return new WP_Error( 'mbp_enc_failed', 'Kunde inte kryptera filen.', [ 'status' => 500 ] );

    $file = bin2hex( random_bytes( 16 ) ) . '.bin';
    $path = mbp_pv_result_dir() . '/' . $file;
    if ( file_put_contents( $path, $blob, LOCK_EX ) !== strlen( $blob ) ) {
        @unlink( $path );
        return new WP_Error( 'mbp_storage', 'Kunde inte spara filen.', [ 'status' => 500 ] );
    }
    @chmod( $path, 0600 );

    $old  = mbp_pv_result_meta( $order );
    // Historik: bara metadata om äldre versioner, aldrig själva filen (fel patients fil ska inte ligga kvar).
    $hist = (array) ( $old['history'] ?? [] );
    if ( $old ) {
        $hist[] = [
            'version'     => (int) ( $old['versions'] ?? 1 ),
            'sha256'      => $old['sha256'] ?? null,
            'size'        => (int) ( $old['size'] ?? 0 ),
            'uploaded_at' => $old['uploaded_at'] ?? null,
            'uploaded_by' => $old['uploaded_by'] ?? null,
            'acked_at'    => (string) $order->get_meta( '_mbp_pv_result_acked_at' ) ?: null,
            'replaced_at' => gmdate( 'c' ),
        ];
        $hist = array_slice( $hist, -50 );
    }
    $meta = [
        'file'        => $file,
        'size'        => strlen( $pdf ),
        'sha256'      => hash( 'sha256', $pdf ),
        'uploaded_at' => gmdate( 'c' ),
        'uploaded_by' => $by,
        'versions'    => (int) ( $old['versions'] ?? 0 ) + 1,
        'history'     => $hist,
    ];
    $order->update_meta_data( '_mbp_pv_result', wp_json_encode( $meta ) );
    $order->delete_meta_data( '_mbp_pv_result_fetched_at' );   // ny fil: räknas som ohämtad
    $order->delete_meta_data( '_mbp_pv_result_acked_at' );     // ny version måste kvitteras på nytt (radering räknas från senaste kvittensen)
    $order->delete_meta_data( '_mbp_pv_result_purged_at' );
    $order->save();
    mbp_pv_wc_mark_open( $order, 'ny version av provsvaret måste kvitteras av Provitalia.' );
    if ( $old && ! empty( $old['file'] ) ) @unlink( mbp_pv_result_dir() . '/' . basename( $old['file'] ) );
    return $meta;
}

/* =============================================================
   WOOCOMMERCE-STATUS: färdigbehandlad när Provitalia kvitterat
   Provitalia-ordrar ligger annars kvar som "behandlas" för alltid. Kvittens = provsvaret är levererat.
   En ny version/rättelse som måste kvitteras på nytt sätter tillbaka ordern till "behandlas".
   Kundmejl är redan spärrade för Provitalia-ordrar (provitalia.php), så statusbytet skickar inget.
   Avbrutna/återbetalda ordrar rörs aldrig.
   ============================================================= */

function mbp_pv_wc_mark_done( WC_Order $order ): void {
    if ( ! in_array( $order->get_status(), [ 'processing', 'on-hold', 'pending' ], true ) ) return;
    $order->update_status( 'completed', 'Färdigbehandlad: Provitalia har kvitterat provsvaret.' );
}

function mbp_pv_wc_mark_open( WC_Order $order, string $why ): void {
    if ( $order->get_status() !== 'completed' ) return;
    $order->update_status( 'processing', 'Åter till behandlas: ' . $why );
}

function mbp_pv_rest_upload_result( WP_REST_Request $req ) {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || ! mbp_portal_is_provitalia_order( $order ) ) return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    if ( mbp_pv_is_cancelled( $order ) ) return new WP_Error( 'mbp_cancelled', 'Ordern är avbruten. Ångra avbrytandet först om provsvaret ska laddas upp.', [ 'status' => 409 ] );
    if ( $order->get_meta( '_mbp_pv_data_deleted_at' ) && $order->get_meta( '_mbp_pv_result_acked_at' ) ) return new WP_Error( 'mbp_acked', 'Provitalia har redan kvitterat provsvaret. Filen kan inte bytas.', [ 'status' => 409 ] );
    if ( $order->get_meta( '_mbp_pv_data_deleted_at' ) ) return new WP_Error( 'mbp_deleted', 'Patientuppgifterna är raderade.', [ 'status' => 409 ] );
    // Efter kvittens: bara som rättelse, och bara om ägaren slagit på rättelser (annars som förut: filen kan inte bytas).
    $was_acked = (bool) $order->get_meta( '_mbp_pv_result_acked_at' );
    if ( $was_acked ) {
        if ( ! mbp_pv_corr_enabled() ) return new WP_Error( 'mbp_acked', 'Provitalia har redan kvitterat provsvaret. Filen kan inte bytas.', [ 'status' => 409 ] );
        if ( ! rest_sanitize_boolean( $req->get_param( 'correction' ) ) ) return new WP_Error( 'mbp_correction_confirm', 'Provitalia har redan kvitterat provsvaret. Bekräfta att det här är en rättelse för att ladda upp en ny fil.', [ 'status' => 409 ] );
    }

    $files = $req->get_file_params();
    $f     = $files['file'] ?? null;
    if ( ! is_array( $f ) || (int) ( $f['error'] ?? UPLOAD_ERR_NO_FILE ) !== UPLOAD_ERR_OK || ! mbp_pv_is_uploaded( (string) ( $f['tmp_name'] ?? '' ) ) ) {
        return new WP_Error( 'mbp_no_file', 'Ingen fil mottogs. Välj en PDF (högst 10 MB).', [ 'status' => 400 ] );
    }
    if ( (int) $f['size'] > MBP_PV_RESULT_MAX_BYTES ) return new WP_Error( 'mbp_bad_pdf', 'Filen är för stor (högst 10 MB).', [ 'status' => 422 ] );
    $bytes = (string) file_get_contents( $f['tmp_name'] );

    $op   = mbp_portal_get_current_user();
    $meta = mbp_pv_result_store( $order, $bytes, (string) ( $op['name'] ?? '' ) );
    if ( is_wp_error( $meta ) ) return $meta;

    if ( $was_acked ) {
        mbp_portal_write_extended_log( 'PROVITALIA-PDF-RATTELSE', $order->get_id(), $op );
        mbp_pv_corr_on_uploaded( $order, $meta, (string) ( $op['name'] ?? '' ) ); // result_corrected till Provitalia
    } else {
        $order->add_order_note( sprintf( 'Provsvar (PDF, %s) uppladdat av %s.', size_format( $meta['size'] ), $op['name'] ?? '?' ), false );
        mbp_portal_write_extended_log( 'PROVITALIA-PDF-UPPLADDAD', $order->get_id(), $op );
        mbp_pv_wh_enqueue( $order, 'result_ready' ); // notis till Provitalia
    }
    return rest_ensure_response( [ 'provitalia' => mbp_pv_order_view( $order ) ] );
}

/* =============================================================
   VISA/HÄMTA PDF
   ============================================================= */

/** Skickar PDF:en och avslutar. Ett eget anrop (utbytbart i tester) så att resten går att testa utan exit. */
if ( ! function_exists( 'mbp_pv_send_pdf' ) ) {
function mbp_pv_send_pdf( string $pdf, string $filename, array $extra = [], bool $inline = false ): void {
    if ( headers_sent() ) { status_header( 500 ); echo 'headers_sent'; exit; }
    nocache_headers();
    header( 'Content-Type: application/pdf' );
    header( 'Content-Length: ' . strlen( $pdf ) );
    header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . '; filename="' . $filename . '"' );
    header( 'X-Content-Type-Options: nosniff' );
    header( 'Cache-Control: no-store' );
    foreach ( $extra as $k => $v ) header( $k . ': ' . $v );
    echo $pdf;
    exit;
}
}

/** Läser och dekrypterar PDF:en. Returnerar [bytes, fel]. */
function mbp_pv_result_load( WC_Order $order ): array {
    $m = mbp_pv_result_meta( $order );
    if ( ! $m ) return [ '', 'none' ];
    if ( $order->get_meta( '_mbp_pv_result_purged_at' ) ) return [ '', 'purged' ]; // före "saknas fil": raderad ska ge 410, inte 404
    if ( empty( $m['file'] ) ) return [ '', 'none' ];
    $path = mbp_pv_result_dir() . '/' . basename( $m['file'] );
    $blob = is_readable( $path ) ? file_get_contents( $path ) : false;
    if ( $blob === false ) return [ '', 'missing' ];
    $plain = mbp_pv_result_decrypt( $blob );
    if ( $plain === false ) return [ '', 'decrypt' ];
    if ( ! hash_equals( (string) $m['sha256'], hash( 'sha256', $plain ) ) ) return [ '', 'integrity' ];
    return [ $plain, '' ];
}

/** Personalens visning av den uppladdade PDF:en (loggas). */
function mbp_pv_rest_view_result( WP_REST_Request $req ) {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! $order || ! mbp_portal_is_provitalia_order( $order ) ) return new WP_Error( 'mbp_not_found', 'Ordern hittades inte.', [ 'status' => 404 ] );
    [ $pdf, $err ] = mbp_pv_result_load( $order );
    if ( $err === 'none' )   return new WP_Error( 'mbp_not_found', 'Inget provsvar är uppladdat.', [ 'status' => 404 ] );
    if ( $err === 'purged' ) return new WP_Error( 'mbp_gone', 'PDF:en är raderad.', [ 'status' => 410 ] );
    if ( $err !== '' )       return new WP_Error( 'mbp_read_failed', 'Kunde inte läsa filen (' . $err . ').', [ 'status' => 500 ] );
    mbp_portal_write_extended_log( 'PROVITALIA-PDF-VISNING', $order->get_id(), mbp_portal_get_current_user() );
    mbp_pv_send_pdf( $pdf, 'provsvar-' . $order->get_order_number() . '.pdf', [], true );
    return null;
}

/* =============================================================
   PARTNER: HÄMTA OCH KVITTERA
   ============================================================= */

function mbp_pv_partner_get_result( WP_REST_Request $req ) {
    $pid   = (string) $req['partner_order_id'];
    $order = mbp_partner_valid_partner_order_id( $pid ) ? mbp_partner_find_order( $pid ) : null;
    if ( ! $order ) return new WP_Error( 'order_not_found', 'Ordern finns inte.', [ 'status' => 404 ] );
    [ $pdf, $err ] = mbp_pv_result_load( $order );
    if ( $err === 'none' || $err === 'missing' ) return new WP_Error( 'result_not_ready', 'Provsvaret är inte uppladdat än.', [ 'status' => 404 ] );
    if ( $err === 'purged' ) return new WP_Error( 'result_purged', 'Provsvaret är raderat från vår server.', [ 'status' => 410 ] );
    if ( $err !== '' )       return new WP_Error( 'result_unreadable', 'Provsvaret kunde inte läsas. Kontakta oss.', [ 'status' => 500 ] );

    $first = ! $order->get_meta( '_mbp_pv_result_fetched_at' );
    $order->update_meta_data( '_mbp_pv_result_fetched_at', gmdate( 'c' ) );
    $order->save();
    if ( $first ) $order->add_order_note( 'Provitalia hämtade provsvaret (PDF) för första gången.', false );
    $m = mbp_pv_result_meta( $order );
    mbp_pv_send_pdf( $pdf, 'provsvar-' . $pid . '.pdf', [ 'X-MBP-Result-Sha256' => (string) $m['sha256'], 'X-MBP-Result-Version' => (string) max( 1, (int) ( $m['versions'] ?? 1 ) ) ] );
    return null;
}

function mbp_pv_partner_ack_result( WP_REST_Request $req ) {
    $pid   = (string) $req['partner_order_id'];
    $order = mbp_partner_valid_partner_order_id( $pid ) ? mbp_partner_find_order( $pid ) : null;
    if ( ! $order ) return new WP_Error( 'order_not_found', 'Ordern finns inte.', [ 'status' => 404 ] );
    $m = mbp_pv_result_meta( $order );
    if ( ! $m ) return new WP_Error( 'result_not_ready', 'Provsvaret är inte uppladdat än.', [ 'status' => 404 ] );

    $body = $req->get_json_params();
    $sha  = is_array( $body ) && isset( $body['sha256'] ) && is_string( $body['sha256'] ) ? strtolower( $body['sha256'] ) : '';
    if ( $sha !== '' && ! hash_equals( (string) $m['sha256'], $sha ) ) {
        return new WP_Error( 'sha256_mismatch', 'Kontrollsumman stämmer inte med den fil som ligger hos oss. Hämta filen igen.', [ 'status' => 422 ] );
    }
    $acked = (string) $order->get_meta( '_mbp_pv_result_acked_at' );
    if ( $acked === '' ) {
        if ( ! $order->get_meta( '_mbp_pv_result_fetched_at' ) ) {
            return new WP_Error( 'not_fetched', 'Hämta provsvaret (GET) innan du kvitterar.', [ 'status' => 409 ] );
        }
        $acked = gmdate( 'c' );
        $order->update_meta_data( '_mbp_pv_result_acked_at', $acked );
        $order->save();
        $order->add_order_note( 'Provitalia har kvitterat att provsvaret är hämtat. Patientuppgifterna kan nu raderas (manuellt i portalen).', false );
        mbp_pv_wc_mark_done( $order );
    }
    return rest_ensure_response( [
        'partner_order_id' => $pid,
        'status'           => 'completed',
        'acked_at'         => $acked,
        'result_version'   => max( 1, (int) ( $m['versions'] ?? 1 ) ),
        'result_available_until' => gmdate( 'c', mbp_pv_ts( $acked ) + MBP_PV_PDF_KEEP_DAYS * DAY_IN_SECONDS ),
    ] );
}

/* =============================================================
   RADERING
   ============================================================= */

/** Tar bort PDF-filen. Returnerar true om något raderades. */
function mbp_pv_purge_pdf( WC_Order $order, string $by ): bool {
    if ( ! mbp_pv_can_delete_pdf( $order ) ) return false;
    $m = mbp_pv_result_meta( $order );
    @unlink( mbp_pv_result_dir() . '/' . basename( $m['file'] ) );
    $m['file'] = '';
    $order->update_meta_data( '_mbp_pv_result', wp_json_encode( $m ) );
    $order->update_meta_data( '_mbp_pv_result_purged_at', gmdate( 'c' ) );
    $order->save();
    $order->add_order_note( 'Provsvarets PDF raderades' . ( $by !== '' ? ' av ' . $by : '' ) . '.', false );
    return true;
}

/** Rensar patientens rad i WooCommerce Analytics (kundtabellen) när ingen annan order längre pekar på den. */
function mbp_pv_wipe_lookup( int $order_id ): void {
    global $wpdb;
    $stats  = $wpdb->prefix . 'wc_order_stats';
    $lookup = $wpdb->prefix . 'wc_customer_lookup';
    if ( ! $wpdb->get_var( "SHOW TABLES LIKE '{$lookup}'" ) ) return;
    $cid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT customer_id FROM {$stats} WHERE order_id = %d", $order_id ) );
    if ( $cid > 0 ) {
        $wpdb->update( $stats, [ 'customer_id' => 0 ], [ 'order_id' => $order_id ], [ '%d' ], [ '%d' ] ); // koppla loss ordern
        $left = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$stats} WHERE customer_id = %d", $cid ) );
        if ( $left === 0 ) $wpdb->query( $wpdb->prepare( "DELETE FROM {$lookup} WHERE customer_id = %d AND user_id IS NULL", $cid ) );
    }
}

/** Raderar patientens personuppgifter på ordern. Ordernummer, paket, pris och datum finns kvar (faktureringsunderlag). */
function mbp_pv_wipe_patient_data( WC_Order $order, string $by ): bool {
    if ( ! mbp_pv_can_delete_patient( $order ) ) return false;
    foreach ( [ 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'postcode', 'state', 'email', 'phone' ] as $f ) {
        $order->{ 'set_billing_' . $f }( '' );
    }
    foreach ( [ 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'postcode', 'state', 'phone' ] as $f ) {
        $order->{ 'set_shipping_' . $f }( '' );
    }
    $order->set_customer_note( '' );
    $order->set_customer_ip_address( '' );
    $order->set_customer_user_agent( '' );
    $order->delete_meta_data( '_mbp_pnr_enc' );
    $order->delete_meta_data( '_mbp_pnr_masked' );
    $order->delete_meta_data( '_mbp_pv_body_enc' );
    $order->update_meta_data( '_mbp_pv_data_deleted_at', gmdate( 'c' ) );
    $order->update_meta_data( '_mbp_pv_data_deleted_by', $by );
    $order->save();
    mbp_pv_wipe_lookup( $order->get_id() );
    $order->add_order_note( 'Patientuppgifter raderade' . ( $by !== '' ? ' av ' . $by : '' ) . ' (namn, e-post, telefon, adress, personnummer, längd och vikt).', false );
    return true;
}

/** En eller flera ordrar. $what: 'patient' | 'pdf'. Returnerar resultat per order. */
function mbp_pv_delete_many( array $ids, string $what, array $operator ): array {
    $by  = (string) ( $operator['name'] ?? '' );
    $out = [];
    foreach ( array_slice( array_values( array_unique( array_map( 'intval', $ids ) ) ), 0, 100 ) as $id ) {
        $o = wc_get_order( $id );
        if ( ! $o || ! mbp_portal_is_provitalia_order( $o ) ) { $out[] = [ 'id' => $id, 'ok' => false, 'error' => 'Hittades inte' ]; continue; }
        if ( $what === 'patient' ) {
            $ok = mbp_pv_wipe_patient_data( $o, $by );
            if ( $ok ) mbp_portal_write_extended_log( 'PROVITALIA-RADERING', $id, $operator );
            $out[] = $ok ? [ 'id' => $id, 'ok' => true ] : [ 'id' => $id, 'ok' => false, 'error' => $o->get_meta( '_mbp_pv_data_deleted_at' ) ? 'Redan raderad' : ( mbp_pv_corr_open( $o ) ? 'Rättelse begärd, väntar på ny fil' : 'Inte kvitterad av Provitalia och inte avbruten' ) ];
        } else {
            $ok = mbp_pv_purge_pdf( $o, $by );
            if ( $ok ) mbp_portal_write_extended_log( 'PROVITALIA-PDF-RADERING', $id, $operator );
            $out[] = $ok ? [ 'id' => $id, 'ok' => true ] : [ 'id' => $id, 'ok' => false, 'error' => mbp_pv_result_meta( $o ) ? ( $o->get_meta( '_mbp_pv_result_purged_at' ) ? 'Redan raderad' : ( mbp_pv_corr_open( $o ) ? 'Rättelse begärd, väntar på ny fil' : 'Inte kvitterad av Provitalia och inte avbruten' ) ) : 'Ingen PDF' ];
        }
    }
    return $out;
}

function mbp_pv_rest_delete_one( WP_REST_Request $req ) {
    $what = $req->get_param( 'what' ) === 'pdf' ? 'pdf' : 'patient';
    $res  = mbp_pv_delete_many( [ (int) $req['id'] ], $what, (array) mbp_portal_get_current_user() );
    $r    = $res[0] ?? [ 'ok' => false, 'error' => 'Hittades inte' ];
    if ( ! $r['ok'] ) return new WP_Error( 'mbp_not_allowed', $r['error'], [ 'status' => 409 ] );
    $o = wc_get_order( (int) $req['id'] );
    return rest_ensure_response( [ 'ok' => true, 'provitalia' => mbp_pv_order_view( $o ) ] );
}

function mbp_pv_rest_delete_bulk( WP_REST_Request $req ) {
    $ids = $req->get_param( 'order_ids' );
    if ( ! is_array( $ids ) || ! $ids ) return new WP_Error( 'mbp_bad_request', 'Välj minst en order.', [ 'status' => 400 ] );
    $what = $req->get_param( 'what' ) === 'pdf' ? 'pdf' : 'patient';
    $res  = mbp_pv_delete_many( $ids, $what, (array) mbp_portal_get_current_user() );
    return rest_ensure_response( [
        'results'  => $res,
        'deleted'  => count( array_filter( $res, fn( $r ) => $r['ok'] ) ),
        'skipped'  => count( array_filter( $res, fn( $r ) => ! $r['ok'] ) ),
    ] );
}

/* =============================================================
   AUTOMATISK RADERING (valfri, AV som standard)
   ============================================================= */

function mbp_pv_autodelete_settings(): array {
    $o = get_option( 'mbp_pv_autodelete' );
    $o = is_array( $o ) ? $o : [];
    return [ 'enabled' => ! empty( $o['enabled'] ), 'patient_days' => max( 1, (int) ( $o['patient_days'] ?? MBP_PV_PATIENT_DAYS_DEF ) ) ];
}

add_action( 'init', static function () {
    if ( ! wp_next_scheduled( 'mbp_pv_cleanup_cron' ) ) wp_schedule_event( time() + 300, 'daily', 'mbp_pv_cleanup_cron' );
} );
add_action( 'mbp_pv_cleanup_cron', 'mbp_pv_run_cleanup' );

/** Raderar kvitterade ordrar enligt inställningarna. Gör ingenting om automatisk radering är avstängd. Returnerar antal åtgärder. */
function mbp_pv_run_cleanup(): int {
    $s = mbp_pv_autodelete_settings();
    if ( ! $s['enabled'] ) return 0;
    $n = 0;
    $orders = wc_get_orders( [ 'limit' => -1, 'meta_key' => '_mbp_pv_result_acked_at', 'meta_compare' => 'EXISTS' ] );
    foreach ( $orders as $o ) {
        $acked = mbp_pv_ts( $o->get_meta( '_mbp_pv_result_acked_at' ) );
        if ( ! $acked ) continue;
        if ( time() - $acked >= MBP_PV_PDF_KEEP_DAYS * DAY_IN_SECONDS && mbp_pv_purge_pdf( $o, 'automatisk radering' ) ) $n++;
        if ( time() - $acked >= $s['patient_days'] * DAY_IN_SECONDS && mbp_pv_wipe_patient_data( $o, 'automatisk radering' ) ) $n++;
    }
    return $n;
}

function mbp_pv_rest_autodelete_get( WP_REST_Request $req ) { return rest_ensure_response( mbp_pv_autodelete_settings() ); }

function mbp_pv_rest_autodelete_put( WP_REST_Request $req ) {
    $days = (int) $req->get_param( 'patient_days' );
    if ( $days < 1 || $days > 3650 ) return new WP_Error( 'mbp_bad_request', 'Antal dagar måste vara 1–3650.', [ 'status' => 400 ] );
    update_option( 'mbp_pv_autodelete', [ 'enabled' => (bool) rest_sanitize_boolean( $req->get_param( 'enabled' ) ), 'patient_days' => $days ], false );
    return rest_ensure_response( mbp_pv_autodelete_settings() );
}

/* =============================================================
   ROUTER
   ============================================================= */

function mbp_portal_register_partner_result_routes(): void {
    $ns    = 'mbp/v1';
    $auth  = 'mbp_portal_auth_required';
    $owner = 'mbp_portal_agare_required';

    register_rest_route( $ns, '/orders/(?P<id>\d+)/provitalia/result', [
        [ 'methods' => 'POST', 'callback' => 'mbp_pv_rest_upload_result', 'permission_callback' => $auth ],
        [ 'methods' => 'GET',  'callback' => 'mbp_pv_rest_view_result',   'permission_callback' => $auth ],
    ] );
    register_rest_route( $ns, '/orders/(?P<id>\d+)/provitalia/delete', [
        'methods' => 'POST', 'callback' => 'mbp_pv_rest_delete_one', 'permission_callback' => $auth,
    ] );
    register_rest_route( $ns, '/provitalia/delete-bulk', [
        'methods' => 'POST', 'callback' => 'mbp_pv_rest_delete_bulk', 'permission_callback' => $auth,
    ] );
    register_rest_route( $ns, '/partner-autodelete', [
        [ 'methods' => 'GET', 'callback' => 'mbp_pv_rest_autodelete_get', 'permission_callback' => $owner ],
        [ 'methods' => 'PUT', 'callback' => 'mbp_pv_rest_autodelete_put', 'permission_callback' => $owner ],
    ] );
    register_rest_route( $ns, '/partner/orders/(?P<partner_order_id>[A-Za-z0-9._:\-]{1,64})/result', [
        'methods' => 'GET', 'callback' => 'mbp_pv_partner_get_result', 'permission_callback' => 'mbp_partner_authenticate',
    ] );
    register_rest_route( $ns, '/partner/orders/(?P<partner_order_id>[A-Za-z0-9._:\-]{1,64})/result/ack', [
        'methods' => 'POST', 'callback' => 'mbp_pv_partner_ack_result', 'permission_callback' => 'mbp_partner_authenticate',
    ] );
}

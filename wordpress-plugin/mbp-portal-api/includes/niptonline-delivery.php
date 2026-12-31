<?php
/**
 * niptonline: särskild leverans till patienten – (1) en provsvars-PDF och
 * (2) "Det stora ögonblicket": fostrets kön som kön-PDF och/eller digitalt avslöjande (gender reveal).
 *
 * Bakgrund: Life Genomics kan inte ta fram en rapport utan könsuppgift. Personalen redigerar
 * rapporten själv och laddar upp den på ordern. Originalet ligger kvar hos Life Genomics och
 * lagras aldrig hos oss, därför är lagringstiden kort.
 *
 * SKYDD (patientens sida):
 *   - PDF:en nås via patientens processlänk (token) + personnumret (10 siffror).
 *   - Reveal-sidan har en egen token (kan skickas separat) + personnummer (kan stängas av per order).
 *   - 5 felaktiga personnummer låser leveransen tills personalen låser upp eller skapar ny länk.
 *   - Allt hämtas med POST, så mejlskannrar som öppnar länken inte kan förbruka eller hämta något.
 *   - Könet ligger krypterat på ordern och skickas först när patienten trycker "Visa".
 *   - PDF:en lagras krypterad (libsodium) utanför webbroten med slumpat filnamn.
 *
 * "Det stora ögonblicket": patientens länk (personal skickar den, kräver personnummer) leder till en sida med upp till
 * två val, beroende på vad personalen lagt in: (1) ladda ner kön-PDF:en (_mbp_dl_sex) och (2) det digitala
 * avslöjandet (kön som krypterad text). Där kan patienten öppna avslöjandet själv eller skapa en delbar länk till
 * anhöriga (_mbp_rv_share_*): den kräver inget personnummer, gäller 7 dagar från att den skapades och visar bara
 * avslöjandet. Patienten ser inte könet när hen delar länken.
 *
 * RADERING (cron, dagligen): PDF:er 7 dagar efter första nedladdning, senast 30 dagar efter uppladdning.
 * Könet / kön-PDF:en raderas 7 dagar efter patientens första öppning (aldrig före en delad länk gått ut + 1 dygn),
 * senast 60 dagar efter att det stora ögonblicket sattes.
 *
 * Meta på ordern:
 *   _mbp_dl_pdf              json: file,size,sha256,uploaded_at,uploaded_by,first_download_at,downloads,purged_at
 *   _mbp_dl_pdf_purge_at     ISO-tid då PDF:en raderas av cron
 *   _mbp_dl_sex / _mbp_dl_sex_purge_at           kön-PDF (samma form som _mbp_dl_pdf)
 *   _mbp_dl_remiss / _mbp_dl_remiss_purge_at     allmänremiss (samma form som _mbp_dl_pdf, eget lås och eget mejl)
 *   _mbp_dl_remiss_notified_at / _mbp_dl_fails_remiss / _mbp_dl_locked_remiss
 *   _mbp_rv_share_hash/_enc/_created_at/_expires_at/_first_at/_opens   delbar länk till anhöriga
 *   _mbp_dl_fails_pdf / _mbp_dl_locked_pdf        räknare / låsning för PDF-nedladdningen
 *   _mbp_rv_enc              krypterat kön ('girl'|'boy')
 *   _mbp_rv_token_hash       sha256 av reveal-länkens token
 *   _mbp_rv_unlock_at        ISO-tid då knappen "Visa" öppnas (valfri)
 *   _mbp_rv_require_pnr      '1' | '0'
 *   _mbp_rv_first_at, _mbp_rv_expires_at, _mbp_rv_purge_at, _mbp_rv_set_at, _mbp_rv_set_by
 *   _mbp_rv_fails / _mbp_rv_locked_at
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const MBP_DL_MAX_BYTES          = 10 * 1024 * 1024;
const MBP_DL_MAX_FAILS          = 5;
const MBP_DL_PDF_AFTER_DL_DAYS  = 7;
const MBP_DL_PDF_MAX_DAYS       = 30;
const MBP_DL_RV_REPLAY_DAYS     = 7;
const MBP_DL_RV_MAX_DAYS        = 60;

/* =============================================================
   KRYPTERING OCH LAGRING
   ============================================================= */

function mbp_dl_key( string $ctx ): string {
    if ( ! defined( 'MBP_PNR_KEY_B64' ) ) return '';
    $raw = base64_decode( MBP_PNR_KEY_B64, true );
    if ( ! is_string( $raw ) || strlen( $raw ) !== 32 ) return '';
    return sodium_crypto_generichash( 'mbp-dl-' . $ctx . '|' . $raw, '', 32 );
}

/** @return string|false rå blob (nonce + chiffer) */
function mbp_dl_encrypt( string $ctx, string $plain ) {
    $key = mbp_dl_key( $ctx );
    if ( $key === '' ) return false;
    $nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
    return $nonce . sodium_crypto_secretbox( $plain, $nonce, $key );
}

/** @return string|false */
function mbp_dl_decrypt( string $ctx, string $blob ) {
    $key = mbp_dl_key( $ctx );
    if ( $key === '' || strlen( $blob ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) return false;
    return sodium_crypto_secretbox_open( substr( $blob, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $blob, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $key );
}

/**
 * Tre lagringsfack för PDF: 'pdf' (provsvar), 'sex' (bara könsuppgiften, nås via reveal-länken) och
 * 'remiss' (allmänremiss som patienten hämtar på sin sida). 'scope' = vilket lås (fel personnummer) som gäller.
 */
function mbp_dl_slot( $slot ): array {
    if ( $slot === 'sex' ) {
        return [ 'meta' => '_mbp_dl_sex', 'purge' => '_mbp_dl_sex_purge_at', 'ctx' => 'sexpdf', 'name' => 'PDF med könsuppgift', 'log' => 'KONPDF', 'scope' => 'rv', 'notified' => '', 'file' => 'konsuppgift-' ];
    }
    if ( $slot === 'remiss' ) {
        return [ 'meta' => '_mbp_dl_remiss', 'purge' => '_mbp_dl_remiss_purge_at', 'ctx' => 'remisspdf', 'name' => 'Allmänremiss', 'log' => 'REMISS', 'scope' => 'remiss', 'notified' => '_mbp_dl_remiss_notified_at', 'file' => 'remiss-' ];
    }
    return [ 'meta' => '_mbp_dl_pdf', 'purge' => '_mbp_dl_pdf_purge_at', 'ctx' => 'pdf', 'name' => 'Provsvars-PDF', 'log' => 'PDF', 'scope' => 'pdf', 'notified' => '_mbp_dl_pdf_notified_at', 'file' => 'provsvar-' ];
}

function mbp_dl_dir(): string {
    if ( defined( 'MBP_DL_DIR' ) ) return rtrim( MBP_DL_DIR, '/' );
    // realpath(): WP-CLI med --path=. ger en ABSPATH som slutar på "/." och dirname() skulle då landa INNE i webbroten.
    $root = realpath( ABSPATH ) ?: rtrim( ABSPATH, '/' );
    return dirname( rtrim( $root, '/' ) ) . '/mbp-private/niptonline-delivery';
}

/** Skapar mappen (0700) med spärrfiler. Returnerar '' vid lyckat, annars felmeddelande. */
function mbp_dl_dir_ensure(): string {
    $d = mbp_dl_dir();
    if ( ! is_dir( $d ) && ! @mkdir( $d, 0700, true ) && ! is_dir( $d ) ) return 'Kunde inte skapa lagringsmappen.';
    if ( ! is_writable( $d ) ) return 'Lagringsmappen är inte skrivbar.';
    if ( ! file_exists( $d . '/.htaccess' ) ) @file_put_contents( $d . '/.htaccess', "Require all denied\nDeny from all\n" );
    if ( ! file_exists( $d . '/index.php' ) )  @file_put_contents( $d . '/index.php', "<?php // tyst\n" );
    return '';
}

function mbp_dl_validate_pdf( string $bytes ): string {
    $n = strlen( $bytes );
    if ( $n === 0 ) return 'Filen är tom.';
    if ( $n > MBP_DL_MAX_BYTES ) return 'Filen är för stor (högst 10 MB).';
    if ( strncmp( $bytes, '%PDF-', 5 ) !== 0 ) return 'Filen är inte en PDF.';
    if ( function_exists( 'finfo_open' ) ) {
        $f = finfo_open( FILEINFO_MIME_TYPE );
        $m = $f ? finfo_buffer( $f, $bytes ) : false;
        if ( $m !== false && $m !== 'application/pdf' ) return 'Filen är inte en PDF.';
    }
    return '';
}

/* =============================================================
   HJÄLPARE
   ============================================================= */

function mbp_dl_is_niptonline( $order ): bool {
    return $order instanceof WC_Order && $order->get_meta( '_mbp_brand' ) === 'niptonline';
}

/** "Operatör" för händelser som patienten själv utlöser (loggfunktionen kräver alla fält; id 0 visas som Okänd i åtkomstloggen). */
function mbp_dl_patient_actor(): array { return [ 'id' => 0, 'name' => 'patient', 'email' => '-', 'role' => 'patient' ]; }

function mbp_dl_now(): string { return gmdate( 'c' ); }
function mbp_dl_ts( $iso ): int { return $iso ? (int) strtotime( (string) $iso ) : 0; }
function mbp_dl_json( $raw ): ?array {
    $m = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
    return is_array( $m ) ? $m : null;
}

/**
 * Stämmer det inskrivna personnumret med det som är sparat på ordern?
 * Tar 10 siffror (ÅÅMMDDNNNN) eller 12 siffror, med eller utan bindestreck/blanksteg.
 * Jämför i konstant tid. Skriver aldrig personnumret någonstans.
 */
function mbp_dl_pnr_matches( WC_Order $order, string $input ): bool {
    $enc = (string) $order->get_meta( '_mbp_pnr_enc' );
    if ( $enc === '' ) return false;
    $plain = mbp_portal_decrypt_pnr( $enc );
    $plain = is_string( $plain ) ? preg_replace( '/\D/', '', $plain ) : '';
    $in = preg_replace( '/\D/', '', $input );
    if ( strlen( $plain ) === 11 ) return strlen( $in ) === 11 && hash_equals( $plain, $in ); // norskt fødselsnummer
    if ( strlen( $plain ) !== 12 ) return false;
    if ( strlen( $in ) === 10 )      $expected = substr( $plain, 2 );
    elseif ( strlen( $in ) === 12 )  $expected = $plain;
    else return false;
    return hash_equals( $expected, $in );
}

/* =============================================================
   LÅSNING VID FEL PERSONNUMMER (per order och område: 'pdf' | 'rv' | 'remiss')
   ============================================================= */

function mbp_dl_lock_keys( string $scope ): array {
    if ( $scope === 'rv' )     return [ '_mbp_rv_fails', '_mbp_rv_locked_at' ];
    if ( $scope === 'remiss' ) return [ '_mbp_dl_fails_remiss', '_mbp_dl_locked_remiss' ];
    return [ '_mbp_dl_fails_pdf', '_mbp_dl_locked_pdf' ];
}

function mbp_dl_is_locked( WC_Order $order, string $scope ): bool {
    return (bool) $order->get_meta( mbp_dl_lock_keys( $scope )[1] );
}

/** Räknar ett felaktigt personnummer. Returnerar true om leveransen nu är låst. */
function mbp_dl_record_fail( WC_Order $order, string $scope ): bool {
    [ $kf, $kl ] = mbp_dl_lock_keys( $scope );
    $n = (int) $order->get_meta( $kf ) + 1;
    $order->update_meta_data( $kf, $n );
    $locked = $n >= MBP_DL_MAX_FAILS;
    if ( $locked ) {
        $order->update_meta_data( $kl, mbp_dl_now() );
        $order->add_order_note( sprintf( '%s låst efter %d felaktiga personnummer. Lås upp eller skapa ny länk i portalen.', $scope === 'rv' ? 'Reveal-sidan' : ( $scope === 'remiss' ? 'Nedladdning av allmänremiss' : 'Nedladdning av provsvars-PDF' ), $n ), false );
        mbp_portal_insert_order_event( $order->get_id(), 'delivery_locked' );
    }
    $order->save();
    return $locked;
}

function mbp_dl_reset_fails( WC_Order $order, string $scope ): void {
    [ $kf, $kl ] = mbp_dl_lock_keys( $scope );
    $order->delete_meta_data( $kf );
    $order->delete_meta_data( $kl );
}

/* =============================================================
   PERSONALENS VY AV ORDERN (inga hemligheter)
   ============================================================= */

function mbp_dl_order_view( WC_Order $order ): ?array {
    if ( ! mbp_dl_is_niptonline( $order ) ) return null;
    $file_view = static function ( string $slot ) use ( $order ): ?array {
        $k   = mbp_dl_slot( $slot );
        $pdf = mbp_dl_json( $order->get_meta( $k['meta'] ) );
        if ( ! $pdf ) return null;
        return [
            'uploadedAt'      => $pdf['uploaded_at'] ?? null,
            'uploadedBy'      => $pdf['uploaded_by'] ?? null,
            'size'            => (int) ( $pdf['size'] ?? 0 ),
            'firstDownloadAt' => $pdf['first_download_at'] ?? null,
            'downloads'       => (int) ( $pdf['downloads'] ?? 0 ),
            'purgedAt'        => $pdf['purged_at'] ?? null,
            'purgeAt'         => (string) $order->get_meta( $k['purge'] ) ?: null,
            'locked'          => mbp_dl_is_locked( $order, $k['scope'] ),
            'notifiedAt'      => $k['notified'] !== '' ? ( (string) $order->get_meta( $k['notified'] ) ?: null ) : null,
        ];
    };
    $pdf_view = $file_view( 'pdf' );
    $sex_view = $file_view( 'sex' );
    $remiss_view = $file_view( 'remiss' );
    $has_rv = mbp_dl_reveal_content_ready( $order );
    $rv_view = null;
    if ( $has_rv || $order->get_meta( '_mbp_rv_deleted_at' ) || (string) $order->get_meta( '_mbp_rv_token_hash' ) !== '' ) {
        $share_exists = (string) $order->get_meta( '_mbp_rv_share_hash' ) !== '';
        $rv_view = [
            'isSet'       => $has_rv,
            'mode'        => mbp_dl_rv_mode( $order ),
            'hasText'     => mbp_dl_has_text( $order ),
            'hasPdf'      => mbp_dl_has_pdf( $order ),
            'setAt'       => (string) $order->get_meta( '_mbp_rv_set_at' ) ?: null,
            'setBy'       => (string) $order->get_meta( '_mbp_rv_set_by' ) ?: null,
            'unlockAt'    => (string) $order->get_meta( '_mbp_rv_unlock_at' ) ?: null,
            'requirePnr'  => $order->get_meta( '_mbp_rv_require_pnr' ) !== '0',
            'hasLink'     => (string) $order->get_meta( '_mbp_rv_token_hash' ) !== '',
            'linkSentAt'  => (string) $order->get_meta( '_mbp_rv_link_sent_at' ) ?: null,
            'firstOpenAt' => (string) $order->get_meta( '_mbp_rv_first_at' ) ?: null,
            'expiresAt'   => (string) $order->get_meta( '_mbp_rv_expires_at' ) ?: null,
            'purgeAt'     => (string) $order->get_meta( '_mbp_rv_purge_at' ) ?: null,
            'deletedAt'   => (string) $order->get_meta( '_mbp_rv_deleted_at' ) ?: null,
            'locked'      => mbp_dl_is_locked( $order, 'rv' ),
            'share'       => $share_exists ? [
                'createdAt'   => (string) $order->get_meta( '_mbp_rv_share_created_at' ) ?: null,
                'expiresAt'   => (string) $order->get_meta( '_mbp_rv_share_expires_at' ) ?: null,
                'expired'     => ! mbp_dl_share_active( $order ),
                'firstOpenAt' => (string) $order->get_meta( '_mbp_rv_share_first_at' ) ?: null,
                'opens'       => (int) $order->get_meta( '_mbp_rv_share_opens' ),
            ] : null,
        ];
    }
    return [ 'hasPnr' => (string) $order->get_meta( '_mbp_pnr_enc' ) !== '', 'pdf' => $pdf_view, 'sexPdf' => $sex_view, 'remiss' => $remiss_view, 'reveal' => $rv_view ];
}

/** Till patientens processstatus: finns det en PDF (provsvar) och/eller en remiss att hämta? Inga detaljer utöver det. */
function mbp_dl_patient_status( WC_Order $order ): array {
    $out = [];
    foreach ( [ 'pdf', 'remiss' ] as $slot ) {
        $k   = mbp_dl_slot( $slot );
        $pdf = mbp_dl_json( $order->get_meta( $k['meta'] ) );
        $avail = $pdf && ! empty( $pdf['file'] ) && empty( $pdf['purged_at'] );
        $out[ $slot ] = [
            'available'  => (bool) $avail,
            'uploadedAt' => $avail ? ( $pdf['uploaded_at'] ?? null ) : null,
            'locked'     => $avail && mbp_dl_is_locked( $order, $k['scope'] ),
        ];
    }
    return $out;
}

/* =============================================================
   PERSONAL: PDF (uppladdning, visning, radering, upplåsning)
   ============================================================= */

function mbp_dl_staff_order( WP_REST_Request $req ) {
    $order = wc_get_order( (int) $req['id'] );
    if ( ! mbp_dl_is_niptonline( $order ) ) return new WP_Error( 'mbp_not_found', 'Ordern hittades inte (gäller bara niptonline-ordrar).', [ 'status' => 404 ] );
    return $order;
}

function mbp_dl_pdf_remove_file( WC_Order $order, string $slot = 'pdf' ): void {
    $m = mbp_dl_json( $order->get_meta( mbp_dl_slot( $slot )['meta'] ) );
    if ( $m && ! empty( $m['file'] ) ) @unlink( mbp_dl_dir() . '/' . basename( (string) $m['file'] ) );
}

function mbp_dl_pdf_store( WC_Order $order, string $pdf, string $by, string $slot = 'pdf' ) {
    $k   = mbp_dl_slot( $slot );
    $err = mbp_dl_validate_pdf( $pdf );
    if ( $err !== '' ) return new WP_Error( 'mbp_bad_pdf', $err, [ 'status' => 422 ] );
    $err = mbp_dl_dir_ensure();
    if ( $err !== '' ) return new WP_Error( 'mbp_storage', $err, [ 'status' => 500 ] );
    $blob = mbp_dl_encrypt( $k['ctx'], $pdf );
    if ( $blob === false ) return new WP_Error( 'mbp_enc_failed', 'Kunde inte kryptera filen.', [ 'status' => 500 ] );

    $file = bin2hex( random_bytes( 16 ) ) . '.bin';
    $path = mbp_dl_dir() . '/' . $file;
    if ( file_put_contents( $path, $blob, LOCK_EX ) !== strlen( $blob ) ) {
        @unlink( $path );
        return new WP_Error( 'mbp_storage', 'Kunde inte spara filen.', [ 'status' => 500 ] );
    }
    @chmod( $path, 0600 );

    mbp_dl_pdf_remove_file( $order, $slot ); // en tidigare fil ersätts
    $meta = [
        'file' => $file, 'size' => strlen( $pdf ), 'sha256' => hash( 'sha256', $pdf ),
        'uploaded_at' => mbp_dl_now(), 'uploaded_by' => $by, 'first_download_at' => null, 'downloads' => 0, 'purged_at' => null,
    ];
    $order->update_meta_data( $k['meta'], wp_json_encode( $meta ) );
    $order->update_meta_data( $k['purge'], gmdate( 'c', time() + MBP_DL_PDF_MAX_DAYS * DAY_IN_SECONDS ) );
    if ( $slot !== 'sex' ) { mbp_dl_reset_fails( $order, $k['scope'] ); $order->delete_meta_data( $k['notified'] ); }
    $order->save();
    return $meta;
}

function mbp_dl_rest_pdf_upload( WP_REST_Request $req, string $slot = 'pdf' ) {
    $k     = mbp_dl_slot( $slot );
    $order = mbp_dl_staff_order( $req );
    if ( is_wp_error( $order ) ) return $order;

    $files = $req->get_file_params();
    $f     = $files['file'] ?? null;
    $ok    = is_array( $f ) && (int) ( $f['error'] ?? UPLOAD_ERR_NO_FILE ) === UPLOAD_ERR_OK
          && ( is_uploaded_file( (string) ( $f['tmp_name'] ?? '' ) ) || ( defined( 'MBP_DL_ALLOW_ANY_UPLOAD' ) && MBP_DL_ALLOW_ANY_UPLOAD ) );
    if ( ! $ok ) return new WP_Error( 'mbp_no_file', 'Ingen fil mottogs. Välj en PDF (högst 10 MB).', [ 'status' => 400 ] );
    if ( (int) $f['size'] > MBP_DL_MAX_BYTES ) return new WP_Error( 'mbp_bad_pdf', 'Filen är för stor (högst 10 MB).', [ 'status' => 422 ] );

    $op   = mbp_portal_get_current_user();
    $meta = mbp_dl_pdf_store( $order, (string) file_get_contents( $f['tmp_name'] ), (string) ( $op['name'] ?? '' ), $slot );
    if ( is_wp_error( $meta ) ) return $meta;

    $order->add_order_note( sprintf( '%s (%s, sha256 %s) uppladdad av %s. Raderas automatiskt.', $k['name'], size_format( $meta['size'] ), substr( $meta['sha256'], 0, 12 ), $op['name'] ?? '?' ), false );
    mbp_portal_write_extended_log( 'NIPT-LEVERANS-' . $k['log'] . '-UPPLADDAD', $order->get_id(), $op );
    return rest_ensure_response( [ 'delivery' => mbp_dl_order_view( $order ) ] );
}

/** Personalens förhandsvisning av den uppladdade filen (loggas). */
function mbp_dl_rest_pdf_view( WP_REST_Request $req, string $slot = 'pdf' ) {
    $k     = mbp_dl_slot( $slot );
    $order = mbp_dl_staff_order( $req );
    if ( is_wp_error( $order ) ) return $order;
    [ $pdf, $err ] = mbp_dl_pdf_load( $order, $slot );
    if ( $err === 'none' )   return new WP_Error( 'mbp_not_found', 'Ingen PDF är uppladdad.', [ 'status' => 404 ] );
    if ( $err === 'purged' ) return new WP_Error( 'mbp_gone', 'PDF:en är raderad.', [ 'status' => 410 ] );
    if ( $err !== '' )       return new WP_Error( 'mbp_read_failed', 'Kunde inte läsa filen (' . $err . ').', [ 'status' => 500 ] );
    mbp_portal_write_extended_log( 'NIPT-LEVERANS-' . $k['log'] . '-VISNING', $order->get_id(), mbp_portal_get_current_user() );
    mbp_dl_send_pdf( $pdf, $k['file'] . $order->get_order_number() . '.pdf', true );
    return null;
}

function mbp_dl_pdf_purge( WC_Order $order, string $by, string $slot = 'pdf' ): bool {
    $k = mbp_dl_slot( $slot );
    $m = mbp_dl_json( $order->get_meta( $k['meta'] ) );
    if ( ! $m || ! empty( $m['purged_at'] ) ) return false;
    mbp_dl_pdf_remove_file( $order, $slot );
    $m['file'] = '';
    $m['purged_at'] = mbp_dl_now();
    $order->update_meta_data( $k['meta'], wp_json_encode( $m ) );
    $order->delete_meta_data( $k['purge'] );
    $order->save();
    $order->add_order_note( $k['name'] . ' raderades (' . ( $by !== '' ? $by : 'automatiskt' ) . ').', false );
    return true;
}

function mbp_dl_rest_pdf_delete( WP_REST_Request $req, string $slot = 'pdf' ) {
    $order = mbp_dl_staff_order( $req );
    if ( is_wp_error( $order ) ) return $order;
    $op = mbp_portal_get_current_user();
    if ( ! mbp_dl_pdf_purge( $order, (string) ( $op['name'] ?? '' ), $slot ) ) return new WP_Error( 'mbp_nothing', 'Det finns ingen PDF att radera.', [ 'status' => 409 ] );
    mbp_portal_write_extended_log( 'NIPT-LEVERANS-' . mbp_dl_slot( $slot )['log'] . '-RADERAD', $order->get_id(), $op );
    return rest_ensure_response( [ 'delivery' => mbp_dl_order_view( $order ) ] );
}

/**
 * Mejlar patienten att provsvaret finns. Mejlet har patientens vanliga processlänk (samma som tidigare, om den
 * går att återskapa, annars skapas en ny) och nämner varken kön eller något om innehållet.
 */
function mbp_dl_rest_notify( WP_REST_Request $req, string $slot = 'pdf' ) {
    $k     = mbp_dl_slot( $slot );
    $order = mbp_dl_staff_order( $req );
    if ( is_wp_error( $order ) ) return $order;
    if ( ! mbp_dl_patient_status( $order )[ $slot ]['available'] ) {
        return new WP_Error( 'mbp_no_pdf', $slot === 'remiss' ? 'Ladda upp remissen först.' : 'Ladda upp provsvars-PDF:en först.', [ 'status' => 409 ] );
    }
    if ( mbp_portal_nipt_is_closed( $order ) ) {
        return new WP_Error( 'mbp_closed', 'Ärendet är avslutat, patientens sida är stängd.', [ 'status' => 409 ] );
    }
    $to = $order->get_billing_email();
    if ( ! $to ) return new WP_Error( 'mbp_no_email', 'Ordern saknar e-postadress.', [ 'status' => 400 ] );

    $link = mbp_portal_nipt_get_current_link( $order );
    $new  = false;
    if ( ! $link ) {
        $link = mbp_portal_get_patient_portal_base_url( $order ) . '/nipt-process/?token=' . mbp_portal_nipt_mint_token( $order );
        $new  = true;
    }
    $first = $order->get_billing_first_name() ?: 'där';
    if ( $slot === 'remiss' ) {
        $sent = mbp_portal_send_patient_mail(
            $order, $to, 'Din remiss finns nu',
            '<p>Hej ' . esc_html( $first ) . ',</p><p>Din remiss finns nu att ladda ner på din personliga sida.</p>',
            'Till min remiss', $link,
            '<p>Du behöver ditt personnummer (10 siffror, utan bindestreck) för att ladda ner filen. Hör av dig till oss om du har frågor.</p>',
            'Din remiss finns nu – Mina Blodprover',
            'Din remiss finns nu – niptonline.se',
            'referral_ready'
        );
    } else {
        $sent = mbp_portal_send_patient_mail(
            $order, $to, 'Ditt provsvar finns nu',
            '<p>Hej ' . esc_html( $first ) . ',</p><p>Ditt provsvar finns nu att ladda ner på din personliga sida.</p>',
            'Till mitt provsvar', $link,
            '<p>Du behöver ditt personnummer (10 siffror, utan bindestreck) för att ladda ner filen. Hör av dig till oss om du har frågor.</p>',
            'Ditt provsvar finns nu – Mina Blodprover',
            'Ditt provsvar finns nu – niptonline.se',
            'result_ready'
        );
    }
    if ( ! $sent ) return new WP_Error( 'mbp_mail_failed', 'Mejlet kunde inte skickas. Kontrollera SMTP-inställningarna.', [ 'status' => 500 ] );

    $op = mbp_portal_get_current_user();
    $order->update_meta_data( $k['notified'], mbp_dl_now() );
    $order->save();
    $order->add_order_note( sprintf( 'Patienten mejlades att %s finns (%s) av %s.', $slot === 'remiss' ? 'remissen' : 'provsvaret', $new ? 'ny processlänk skapades' : 'befintlig processlänk', $op['name'] ?? '?' ), false );
    mbp_portal_write_extended_log( $slot === 'remiss' ? 'NIPT-LEVERANS-REMISS-AVISERING' : 'NIPT-LEVERANS-AVISERING', $order->get_id(), $op );
    return rest_ensure_response( [ 'delivery' => mbp_dl_order_view( $order ), 'newLink' => $new ] );
}

function mbp_dl_rest_unlock( WP_REST_Request $req ) {
    $order = mbp_dl_staff_order( $req );
    if ( is_wp_error( $order ) ) return $order;
    $p     = $req->get_param( 'scope' );
    $scope = in_array( $p, [ 'rv', 'remiss' ], true ) ? $p : 'pdf';
    mbp_dl_reset_fails( $order, $scope );
    $order->save();
    $op = mbp_portal_get_current_user();
    $order->add_order_note( sprintf( '%s upplåst av %s.', $scope === 'rv' ? 'Reveal-sidan' : ( $scope === 'remiss' ? 'Remiss-nedladdningen' : 'PDF-nedladdningen' ), $op['name'] ?? '?' ), false );
    mbp_portal_write_extended_log( 'NIPT-LEVERANS-UPPLAST', $order->get_id(), $op );
    return rest_ensure_response( [ 'delivery' => mbp_dl_order_view( $order ) ] );
}

function mbp_dl_rest_sex_upload( WP_REST_Request $req ) { return mbp_dl_rest_pdf_upload( $req, 'sex' ); }
function mbp_dl_rest_sex_view( WP_REST_Request $req )   { return mbp_dl_rest_pdf_view( $req, 'sex' ); }
function mbp_dl_rest_sex_delete( WP_REST_Request $req ) { return mbp_dl_rest_pdf_delete( $req, 'sex' ); }

function mbp_dl_rest_remiss_upload( WP_REST_Request $req ) { return mbp_dl_rest_pdf_upload( $req, 'remiss' ); }
function mbp_dl_rest_remiss_view( WP_REST_Request $req )   { return mbp_dl_rest_pdf_view( $req, 'remiss' ); }
function mbp_dl_rest_remiss_delete( WP_REST_Request $req ) { return mbp_dl_rest_pdf_delete( $req, 'remiss' ); }
function mbp_dl_rest_remiss_notify( WP_REST_Request $req ) { return mbp_dl_rest_notify( $req, 'remiss' ); }

/** Skickar PDF:en och avslutar. Eget anrop så att testerna kan fånga det. */
if ( ! function_exists( 'mbp_dl_send_pdf' ) ) {
function mbp_dl_send_pdf( string $pdf, string $filename, bool $inline = false ): void {
    if ( headers_sent() ) { status_header( 500 ); echo 'headers_sent'; exit; }
    nocache_headers();
    header( 'Content-Type: application/pdf' );
    header( 'Content-Length: ' . strlen( $pdf ) );
    header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . '; filename="' . $filename . '"' );
    header( 'X-Content-Type-Options: nosniff' );
    header( 'Cache-Control: no-store' );
    echo $pdf;
    exit;
}
}

/** Läser och dekrypterar PDF:en. Returnerar [bytes, fel]. */
function mbp_dl_pdf_load( WC_Order $order, string $slot = 'pdf' ): array {
    $k = mbp_dl_slot( $slot );
    $m = mbp_dl_json( $order->get_meta( $k['meta'] ) );
    if ( ! $m ) return [ '', 'none' ];
    if ( ! empty( $m['purged_at'] ) ) return [ '', 'purged' ];
    if ( empty( $m['file'] ) ) return [ '', 'none' ];
    $path = mbp_dl_dir() . '/' . basename( (string) $m['file'] );
    $blob = is_readable( $path ) ? file_get_contents( $path ) : false;
    if ( $blob === false ) return [ '', 'missing' ];
    $plain = mbp_dl_decrypt( $k['ctx'], $blob );
    if ( $plain === false ) return [ '', 'decrypt' ];
    if ( ! hash_equals( (string) $m['sha256'], hash( 'sha256', $plain ) ) ) return [ '', 'integrity' ];
    return [ $plain, '' ];
}

/* =============================================================
   PATIENT: HÄMTA PDF (token + personnummer, POST)
   ============================================================= */

function mbp_dl_rest_patient_remiss( WP_REST_Request $req ) { return mbp_dl_rest_patient_pdf( $req, 'remiss' ); }

function mbp_dl_rest_patient_pdf( WP_REST_Request $req, string $slot = 'pdf' ) {
    $k  = mbp_dl_slot( $slot );
    $what = $slot === 'remiss' ? 'remiss' : 'provsvar';
    $ip = mbp_portal_get_client_ip();
    if ( ! mbp_nipt_check_rate_limit( $ip ) ) return new WP_Error( 'mbp_rate_limited', 'För många förfrågningar. Försök igen senare.', [ 'status' => 429 ] );

    $body  = $req->get_json_params();
    $body  = is_array( $body ) ? $body : [];
    $token = sanitize_text_field( (string) ( $body['token'] ?? '' ) );
    $order = $token ? mbp_portal_nipt_resolve_process_token_from_raw( $token ) : null;
    if ( ! $order || ! mbp_dl_is_niptonline( $order ) || mbp_portal_nipt_is_closed( $order ) ) {
        mbp_nipt_record_attempt( $ip );
        return new WP_Error( 'mbp_nipt_invalid_link', 'Länken är ogiltig eller har gått ut. Kontakta oss för en ny länk.', [ 'status' => 404 ] );
    }

    [ $pdf, $err ] = mbp_dl_pdf_load( $order, $slot );
    if ( $err === 'none' || $err === 'missing' ) return new WP_Error( 'mbp_dl_none', $slot === 'remiss' ? 'Det finns ingen remiss att hämta här just nu.' : 'Det finns inget provsvar att hämta här just nu.', [ 'status' => 404 ] );
    if ( $err === 'purged' ) return new WP_Error( 'mbp_dl_gone', 'Filen finns inte kvar. Kontakta oss om du behöver den igen.', [ 'status' => 410 ] );
    if ( $err !== '' )       return new WP_Error( 'mbp_dl_unreadable', 'Filen kunde inte läsas. Kontakta oss.', [ 'status' => 500 ] );

    if ( mbp_dl_is_locked( $order, $k['scope'] ) ) {
        return new WP_Error( 'mbp_dl_locked', 'Nedladdningen är spärrad efter flera felaktiga försök. Kontakta oss så hjälper vi dig.', [ 'status' => 423 ] );
    }
    if ( ! mbp_dl_pnr_matches( $order, (string) ( $body['pnr'] ?? '' ) ) ) {
        $locked = mbp_dl_record_fail( $order, $k['scope'] );
        mbp_portal_write_extended_log( 'NIPT-LEVERANS-' . $k['log'] . '-FEL-PNR', $order->get_id(), mbp_dl_patient_actor() );
        return new WP_Error( $locked ? 'mbp_dl_locked' : 'mbp_dl_wrong_pnr',
            $locked ? 'Nedladdningen är spärrad efter flera felaktiga försök. Kontakta oss så hjälper vi dig.' : ( function_exists( 'mbp_no_wrong_pnr_text' ) ? mbp_no_wrong_pnr_text( $order ) : 'Personnumret stämmer inte. Ange 10 siffror utan bindestreck.' ),
            [ 'status' => $locked ? 423 : 403 ] );
    }

    // Lyckad hämtning
    mbp_dl_reset_fails( $order, $k['scope'] );
    $m = mbp_dl_json( $order->get_meta( $k['meta'] ) );
    $first = empty( $m['first_download_at'] );
    $m['downloads'] = (int) ( $m['downloads'] ?? 0 ) + 1;
    if ( $first ) {
        $m['first_download_at'] = mbp_dl_now();
        // Kortare livstid efter första nedladdningen, men aldrig längre än maxgränsen.
        $purge = min( mbp_dl_ts( $order->get_meta( $k['purge'] ) ) ?: PHP_INT_MAX, time() + MBP_DL_PDF_AFTER_DL_DAYS * DAY_IN_SECONDS );
        $order->update_meta_data( $k['purge'], gmdate( 'c', $purge ) );
        $order->add_order_note( sprintf( $slot === 'remiss' ? 'Patienten hämtade remissen för första gången. Raderas senast %s.' : 'Patienten hämtade provsvars-PDF:en för första gången. Raderas senast %s.', gmdate( 'Y-m-d', $purge ) ), false );
    }
    $order->update_meta_data( $k['meta'], wp_json_encode( $m ) );
    $order->save();
    mbp_portal_write_extended_log( 'NIPT-LEVERANS-' . $k['log'] . '-NEDLADDAD', $order->get_id(), mbp_dl_patient_actor() );
    mbp_dl_send_pdf( $pdf, $what . '-' . $order->get_order_number() . '.pdf', false );
    return null;
}

/* =============================================================
   PERSONAL: DET STORA ÖGONBLICKET (kön som text och/eller kön-PDF, länk)
   ============================================================= */

function mbp_dl_sex_label( string $sex ): string { return $sex === 'girl' ? 'Flicka' : 'Pojke'; }

/** Finns kön som text (för det digitala ögonblicket)? */
function mbp_dl_has_text( WC_Order $order ): bool { return mbp_dl_reveal_read( $order ) !== ''; }

/** Finns en kön-PDF (uppladdad och inte raderad)? */
function mbp_dl_has_pdf( WC_Order $order ): bool {
    $m = mbp_dl_json( $order->get_meta( '_mbp_dl_sex' ) );
    return (bool) ( $m && ! empty( $m['file'] ) && empty( $m['purged_at'] ) );
}

/** Finns något att visa? */
function mbp_dl_reveal_content_ready( WC_Order $order ): bool { return mbp_dl_has_text( $order ) || mbp_dl_has_pdf( $order ); }

/** Härlett läge: 'choice' (båda), 'animation' (bara det digitala ögonblicket) eller 'pdf' (bara filen). */
function mbp_dl_rv_mode( WC_Order $order ): string {
    $t = mbp_dl_has_text( $order ); $p = mbp_dl_has_pdf( $order );
    return $t && $p ? 'choice' : ( $p ? 'pdf' : 'animation' );
}

/** Delbar länk till anhöriga: finns den och gäller den fortfarande? */
function mbp_dl_share_active( WC_Order $order ): bool {
    $exp = mbp_dl_ts( $order->get_meta( '_mbp_rv_share_expires_at' ) );
    return (string) $order->get_meta( '_mbp_rv_share_hash' ) !== '' && $exp > time();
}

function mbp_dl_share_clear( WC_Order $order ): void {
    foreach ( [ '_mbp_rv_share_hash', '_mbp_rv_share_enc', '_mbp_rv_share_created_at', '_mbp_rv_share_expires_at', '_mbp_rv_share_first_at', '_mbp_rv_share_opens' ] as $k ) $order->delete_meta_data( $k );
}

/**
 * Ställer in det stora ögonblicket. sex (valfritt): 'girl' | 'boy', kräver confirmed. Utelämnas sex behålls ett redan
 * inlagt kön. Minst ett av kön (text) och kön-PDF måste finnas. unlockAt: ISO-tid eller null (bara personalens länk).
 * Ändras könet slutar en redan skapad länk till anhöriga fungera. En befintlig personal-länk fortsätter gälla.
 */
function mbp_dl_rest_reveal_set( WP_REST_Request $req ) {
    $order = mbp_dl_staff_order( $req );
    if ( is_wp_error( $order ) ) return $order;

    $sex = (string) $req->get_param( 'sex' );
    if ( $sex !== '' ) {
        if ( ! in_array( $sex, [ 'girl', 'boy' ], true ) ) return new WP_Error( 'mbp_bad_request', 'Välj flicka eller pojke.', [ 'status' => 400 ] );
        if ( ! rest_sanitize_boolean( $req->get_param( 'confirmed' ) ) ) {
            return new WP_Error( 'mbp_not_confirmed', 'Bekräfta att uppgiften stämmer med originalrapporten.', [ 'status' => 400 ] );
        }
    }
    if ( $sex === '' && ! mbp_dl_has_text( $order ) && ! mbp_dl_has_pdf( $order ) ) {
        return new WP_Error( 'mbp_no_content', 'Ladda upp kön-PDF:en eller ange kön först.', [ 'status' => 409 ] );
    }
    $unlock = $req->get_param( 'unlockAt' );
    $unlock_iso = '';
    if ( is_string( $unlock ) && $unlock !== '' ) {
        $t = strtotime( $unlock );
        if ( ! $t ) return new WP_Error( 'mbp_bad_request', 'Ogiltigt datum.', [ 'status' => 400 ] );
        $unlock_iso = gmdate( 'c', $t );
    }
    $require_pnr = $req->get_param( 'requirePnr' ) === null ? true : (bool) rest_sanitize_boolean( $req->get_param( 'requirePnr' ) );
    if ( $require_pnr && (string) $order->get_meta( '_mbp_pnr_enc' ) === '' ) {
        return new WP_Error( 'mbp_no_pnr', 'Ordern saknar personnummer. Stäng av personnummerkontrollen eller lägg in personnumret först.', [ 'status' => 409 ] );
    }

    if ( $sex !== '' ) {
        $blob = mbp_dl_encrypt( 'reveal', $sex );
        if ( $blob === false ) return new WP_Error( 'mbp_enc_failed', 'Kunde inte kryptera.', [ 'status' => 500 ] );
        $order->update_meta_data( '_mbp_rv_enc', base64_encode( $blob ) );
        mbp_dl_share_clear( $order ); // nytt kön: en tidigare delad länk ska inte visa något annat än det som nu gäller
    }

    $op = mbp_portal_get_current_user();
    $order->update_meta_data( '_mbp_rv_set_at', mbp_dl_now() );
    $order->update_meta_data( '_mbp_rv_set_by', (string) ( $op['name'] ?? '' ) );
    $order->update_meta_data( '_mbp_rv_unlock_at', $unlock_iso );
    $order->update_meta_data( '_mbp_rv_require_pnr', $require_pnr ? '1' : '0' );
    $order->update_meta_data( '_mbp_rv_purge_at', gmdate( 'c', time() + MBP_DL_RV_MAX_DAYS * DAY_IN_SECONDS ) );
    $order->delete_meta_data( '_mbp_rv_first_at' );
    $order->delete_meta_data( '_mbp_rv_expires_at' );
    $order->delete_meta_data( '_mbp_rv_deleted_at' );
    mbp_dl_reset_fails( $order, 'rv' );
    $order->save();
    // Anteckningen innehåller medvetet INTE könet.
    $order->add_order_note( sprintf( 'Det stora ögonblicket inställt (%s) av %s.%s',
        implode( ' + ', array_filter( [ mbp_dl_has_text( $order ) ? 'digitalt avslöjande' : '', mbp_dl_has_pdf( $order ) ? 'PDF' : '' ] ) ),
        $op['name'] ?? '?', $unlock_iso ? ' Öppnas ' . wp_date( 'Y-m-d H:i', strtotime( $unlock_iso ) ) . '.' : '' ), false );
    mbp_portal_write_extended_log( 'NIPT-REVEAL-SATT', $order->get_id(), $op );
    return rest_ensure_response( [ 'delivery' => mbp_dl_order_view( $order ) ] );
}

/** Personalens kontroll av vad som är inställt (loggas). Visas först när personalen klickar. */
function mbp_dl_rest_reveal_value( WP_REST_Request $req ) {
    $order = mbp_dl_staff_order( $req );
    if ( is_wp_error( $order ) ) return $order;
    $sex = mbp_dl_reveal_read( $order );
    if ( $sex === '' ) return new WP_Error( 'mbp_not_found', 'Inget kön är inlagt som text.', [ 'status' => 404 ] );
    mbp_portal_write_extended_log( 'NIPT-REVEAL-KONTROLL', $order->get_id(), mbp_portal_get_current_user() );
    return rest_ensure_response( [ 'sex' => $sex, 'label' => mbp_dl_sex_label( $sex ) ] );
}

function mbp_dl_reveal_read( WC_Order $order ): string {
    $raw = (string) $order->get_meta( '_mbp_rv_enc' );
    if ( $raw === '' ) return '';
    $blob = base64_decode( $raw, true );
    $sex  = is_string( $blob ) ? mbp_dl_decrypt( 'reveal', $blob ) : false;
    return in_array( $sex, [ 'girl', 'boy' ], true ) ? $sex : '';
}

function mbp_dl_reveal_purge( WC_Order $order, string $by ): bool {
    if ( (string) $order->get_meta( '_mbp_rv_enc' ) === '' && (string) $order->get_meta( '_mbp_rv_token_hash' ) === ''
         && (string) $order->get_meta( '_mbp_rv_share_hash' ) === '' && ! mbp_dl_has_pdf( $order ) ) return false;
    if ( mbp_dl_has_pdf( $order ) ) mbp_dl_pdf_purge( $order, $by, 'sex' ); // kön-PDF:en hör till ögonblicket
    foreach ( [ '_mbp_rv_enc', '_mbp_rv_token_hash', '_mbp_rv_unlock_at', '_mbp_rv_purge_at', '_mbp_rv_expires_at', '_mbp_rv_link_sent_at', '_mbp_rv_mode' ] as $k ) $order->delete_meta_data( $k );
    mbp_dl_share_clear( $order );
    mbp_dl_reset_fails( $order, 'rv' );
    $order->update_meta_data( '_mbp_rv_deleted_at', mbp_dl_now() );
    $order->save();
    $order->add_order_note( 'Det stora ögonblicket (kön, kön-PDF och länkar) raderades (' . ( $by !== '' ? $by : 'automatiskt' ) . ').', false );
    return true;
}

function mbp_dl_rest_reveal_delete( WP_REST_Request $req ) {
    $order = mbp_dl_staff_order( $req );
    if ( is_wp_error( $order ) ) return $order;
    $op = mbp_portal_get_current_user();
    if ( ! mbp_dl_reveal_purge( $order, (string) ( $op['name'] ?? '' ) ) ) return new WP_Error( 'mbp_nothing', 'Det finns inget att radera.', [ 'status' => 409 ] );
    mbp_portal_write_extended_log( 'NIPT-REVEAL-RADERAD', $order->get_id(), $op );
    return rest_ensure_response( [ 'delivery' => mbp_dl_order_view( $order ) ] );
}

/** Skapar en ny länk till patienten (den gamla slutar fungera). Valfritt: mejla den. */
function mbp_dl_rest_reveal_link( WP_REST_Request $req ) {
    $order = mbp_dl_staff_order( $req );
    if ( is_wp_error( $order ) ) return $order;
    if ( ! mbp_dl_reveal_content_ready( $order ) ) return new WP_Error( 'mbp_no_reveal', 'Ladda upp kön-PDF:en eller ange kön först.', [ 'status' => 409 ] );

    $token = bin2hex( random_bytes( 32 ) );
    $order->update_meta_data( '_mbp_rv_token_hash', hash( 'sha256', $token ) );
    mbp_dl_reset_fails( $order, 'rv' ); // ny länk upphäver en låsning
    $link = mbp_portal_get_patient_portal_base_url( $order ) . '/avslojande/?token=' . $token;
    $op   = mbp_portal_get_current_user();

    $mailed = false;
    if ( rest_sanitize_boolean( $req->get_param( 'sendMail' ) ) ) {
        $to = $order->get_billing_email();
        if ( ! $to ) { $order->save(); return new WP_Error( 'mbp_no_email', 'Ordern saknar e-postadress.', [ 'status' => 400 ] ); }
        $first = $order->get_billing_first_name() ?: 'där';
        $needs_pnr = $order->get_meta( '_mbp_rv_require_pnr' ) !== '0';
        $mailed = mbp_portal_send_patient_mail(
            $order, $to, 'Ditt stora ögonblick väntar',
            '<p>Hej ' . esc_html( $first ) . ',</p><p>Här är din personliga länk. Där väljer du själv när och hur du vill öppna det.</p>',
            'Öppna ditt stora ögonblick', $link,
            '<p>Länken är personlig och gäller i en vecka efter att du först öppnat den.' . ( $needs_pnr ? ' Du behöver ditt personnummer (10 siffror, utan bindestreck) för att öppna den.' : '' ) . '</p>',
            'Ditt stora ögonblick väntar – Mina Blodprover',
            'Ditt stora ögonblick väntar – niptonline.se',
            $needs_pnr ? 'big_moment_pnr' : 'big_moment'
        );
        if ( ! $mailed ) { $order->save(); return new WP_Error( 'mbp_mail_failed', 'Mejlet kunde inte skickas. Länken är skapad men inte skickad.', [ 'status' => 500 ] ); }
        $order->update_meta_data( '_mbp_rv_link_sent_at', mbp_dl_now() );
    }
    $order->save();
    $order->add_order_note( sprintf( 'Ny länk till det stora ögonblicket skapad av %s%s.', $op['name'] ?? '?', $mailed ? ' och mejlad till patienten' : '' ), false );
    mbp_portal_write_extended_log( 'NIPT-REVEAL-LANK', $order->get_id(), $op );
    return rest_ensure_response( [ 'url' => $link, 'mailed' => $mailed, 'delivery' => mbp_dl_order_view( $order ) ] );
}

/* =============================================================
   PATIENT: DET STORA ÖGONBLICKET (token [+ personnummer], POST)
   ============================================================= */

/** Slår upp en länk. Returnerar [order, 'main'|'share'] eller null. Personal-länken har företräde. */
function mbp_dl_resolve_reveal( string $raw ): ?array {
    if ( strlen( $raw ) < 32 ) return null;
    $h = hash( 'sha256', $raw );
    $o = ( wc_get_orders( [ 'type' => 'shop_order', 'limit' => 1, 'meta_key' => '_mbp_rv_token_hash', 'meta_value' => $h ] )[0] ?? null );
    if ( $o instanceof WC_Order && mbp_dl_is_niptonline( $o ) && mbp_dl_reveal_content_ready( $o ) ) return [ $o, 'main' ];
    $o = ( wc_get_orders( [ 'type' => 'shop_order', 'limit' => 1, 'meta_key' => '_mbp_rv_share_hash', 'meta_value' => $h ] )[0] ?? null );
    if ( $o instanceof WC_Order && mbp_dl_is_niptonline( $o ) && mbp_dl_has_text( $o ) ) return [ $o, 'share' ];
    return null;
}

function mbp_dl_reveal_expired( WC_Order $o, string $kind = 'main' ): bool {
    $exp = mbp_dl_ts( $o->get_meta( $kind === 'share' ? '_mbp_rv_share_expires_at' : '_mbp_rv_expires_at' ) );
    return $exp > 0 && $exp < time();
}

/** Neutral status – innehåller aldrig könet. */
function mbp_dl_rest_reveal_status( WP_REST_Request $req ) {
    $ip = mbp_portal_get_client_ip();
    if ( ! mbp_nipt_check_rate_limit( $ip ) ) return new WP_Error( 'mbp_rate_limited', 'För många förfrågningar. Försök igen senare.', [ 'status' => 429 ] );
    $r = mbp_dl_resolve_reveal( sanitize_text_field( (string) $req->get_param( 'token' ) ) );
    if ( ! $r ) {
        mbp_nipt_record_attempt( $ip );
        return new WP_Error( 'mbp_rv_invalid', 'Länken är ogiltig eller har gått ut.', [ 'status' => 404 ] );
    }
    [ $o, $kind ] = $r;
    if ( $kind === 'share' ) {
        // Anhörigas länk: inget namn, inget personnummer, ingen låsning.
        return rest_ensure_response( [
            'valid' => true, 'kind' => 'share', 'mode' => 'animation', 'options' => [ 'pdf' => false, 'moment' => true ],
            'firstName' => '', 'requirePnr' => false, 'unlockAt' => null, 'isLocked' => false, 'blocked' => false,
            'expired' => mbp_dl_reveal_expired( $o, 'share' ), 'expiresAt' => (string) $o->get_meta( '_mbp_rv_share_expires_at' ) ?: null,
        ] );
    }
    $unlock = mbp_dl_ts( $o->get_meta( '_mbp_rv_unlock_at' ) );
    return rest_ensure_response( [
        'valid'      => true,
        'kind'       => 'main',
        'mode'       => mbp_dl_rv_mode( $o ),
        'options'    => [ 'pdf' => mbp_dl_has_pdf( $o ), 'moment' => mbp_dl_has_text( $o ) ],
        'firstName'  => $o->get_billing_first_name(),
        'requirePnr' => $o->get_meta( '_mbp_rv_require_pnr' ) !== '0',
        'unlockAt'   => $unlock ? gmdate( 'c', $unlock ) : null,
        'isLocked'   => $unlock > time(),
        'expired'    => mbp_dl_reveal_expired( $o, 'main' ),
        'blocked'    => mbp_dl_is_locked( $o, 'rv' ),
    ] );
}

/**
 * Gemensam grind för patientens åtgärder. $action: 'open' (visa avslöjandet), 'pdf' (hämta kön-PDF) eller 'share'
 * (skapa länk till anhöriga). Personal-länken kräver: giltig, ej utgången, ej låst, ev. datumlås och personnummer.
 * Anhörigas länk får bara 'open' och kräver varken personnummer eller datum. Returnerar [order, kind] eller WP_Error.
 */
function mbp_dl_rv_gate( WP_REST_Request $req, string $action ) {
    $ip = mbp_portal_get_client_ip();
    if ( ! mbp_nipt_check_rate_limit( $ip ) ) return new WP_Error( 'mbp_rate_limited', 'För många förfrågningar. Försök igen senare.', [ 'status' => 429 ] );
    $body = $req->get_json_params();
    $body = is_array( $body ) ? $body : [];
    $r    = mbp_dl_resolve_reveal( sanitize_text_field( (string) ( $body['token'] ?? '' ) ) );
    $bad  = new WP_Error( 'mbp_rv_invalid', 'Länken är ogiltig eller har gått ut.', [ 'status' => 404 ] );
    if ( ! $r ) { mbp_nipt_record_attempt( $ip ); return $bad; }
    [ $o, $kind ] = $r;

    if ( $kind === 'share' ) {
        if ( $action !== 'open' ) return $bad;
        if ( mbp_dl_reveal_expired( $o, 'share' ) ) return new WP_Error( 'mbp_rv_expired', 'Länken har gått ut.', [ 'status' => 410 ] );
        return [ $o, 'share' ];
    }

    if ( $action === 'pdf' ? ! mbp_dl_has_pdf( $o ) : ! mbp_dl_has_text( $o ) ) return $bad;
    if ( mbp_dl_reveal_expired( $o, 'main' ) ) return new WP_Error( 'mbp_rv_expired', 'Länken har gått ut.', [ 'status' => 410 ] );
    if ( mbp_dl_is_locked( $o, 'rv' ) ) return new WP_Error( 'mbp_rv_locked', 'Sidan är spärrad efter flera felaktiga försök. Kontakta oss så hjälper vi dig.', [ 'status' => 423 ] );

    $unlock = mbp_dl_ts( $o->get_meta( '_mbp_rv_unlock_at' ) );
    if ( $unlock > time() ) return new WP_Error( 'mbp_rv_early', 'Det är inte dags än.', [ 'status' => 403, 'unlockAt' => gmdate( 'c', $unlock ) ] );

    if ( $o->get_meta( '_mbp_rv_require_pnr' ) !== '0' && ! mbp_dl_pnr_matches( $o, (string) ( $body['pnr'] ?? '' ) ) ) {
        $locked = mbp_dl_record_fail( $o, 'rv' );
        mbp_portal_write_extended_log( 'NIPT-REVEAL-FEL-PNR', $o->get_id(), mbp_dl_patient_actor() );
        return new WP_Error( $locked ? 'mbp_rv_locked' : 'mbp_rv_wrong_pnr',
            $locked ? 'Sidan är spärrad efter flera felaktiga försök. Kontakta oss så hjälper vi dig.' : ( function_exists( 'mbp_no_wrong_pnr_text' ) ? mbp_no_wrong_pnr_text( $o ) : 'Personnumret stämmer inte. Ange 10 siffror utan bindestreck.' ),
            [ 'status' => $locked ? 423 : 403 ] );
    }
    return [ $o, 'main' ];
}

/**
 * Patientens länk öppnad (lyckat): länken gäller 7 dagar från första öppningen. Innehållet raderas då, men aldrig
 * före en eventuell delad länk till anhöriga har gått ut (+1 dygn).
 */
function mbp_dl_rv_mark_opened( WC_Order $o ): void {
    mbp_dl_reset_fails( $o, 'rv' );
    if ( ! $o->get_meta( '_mbp_rv_first_at' ) ) {
        $now   = time();
        $until = $now + MBP_DL_RV_REPLAY_DAYS * DAY_IN_SECONDS;
        $o->update_meta_data( '_mbp_rv_first_at', gmdate( 'c', $now ) );
        $o->update_meta_data( '_mbp_rv_expires_at', gmdate( 'c', $until ) );
        $purge = max( $until, mbp_dl_ts( $o->get_meta( '_mbp_rv_share_expires_at' ) ) + DAY_IN_SECONDS );
        $o->update_meta_data( '_mbp_rv_purge_at', gmdate( 'c', $purge ) );
        $o->add_order_note( sprintf( 'Patienten öppnade länken till det stora ögonblicket för första gången. Länken gäller till %s.', gmdate( 'Y-m-d', $until ) ), false );
    }
    $o->save();
}

/** Visar avslöjandet (kön som text) – för patienten själv (personal-länken) eller för anhöriga (delad länk). */
function mbp_dl_rest_reveal_open( WP_REST_Request $req ) {
    $g = mbp_dl_rv_gate( $req, 'open' );
    if ( is_wp_error( $g ) ) return $g;
    [ $o, $kind ] = $g;
    $sex = mbp_dl_reveal_read( $o );
    if ( $sex === '' ) return new WP_Error( 'mbp_rv_invalid', 'Länken är ogiltig eller har gått ut.', [ 'status' => 404 ] );

    if ( $kind === 'share' ) {
        if ( ! $o->get_meta( '_mbp_rv_share_first_at' ) ) {
            $o->update_meta_data( '_mbp_rv_share_first_at', mbp_dl_now() );
            $o->add_order_note( 'Någon öppnade den delade länken till det stora ögonblicket för första gången.', false );
        }
        $o->update_meta_data( '_mbp_rv_share_opens', (int) $o->get_meta( '_mbp_rv_share_opens' ) + 1 );
        $o->save();
        mbp_portal_write_extended_log( 'NIPT-REVEAL-DELAD-OPPNAD', $o->get_id(), mbp_dl_patient_actor() );
    } else {
        mbp_dl_rv_mark_opened( $o );
        mbp_portal_write_extended_log( 'NIPT-REVEAL-OPPNAD', $o->get_id(), mbp_dl_patient_actor() );
    }
    $res = rest_ensure_response( [ 'sex' => $sex ] );
    $res->header( 'Cache-Control', 'no-store' );
    return $res;
}

/** Skickar kön-PDF:en som en bilaga. */
function mbp_dl_rest_reveal_pdf( WP_REST_Request $req ) {
    $g = mbp_dl_rv_gate( $req, 'pdf' );
    if ( is_wp_error( $g ) ) return $g;
    [ $o ] = $g;
    [ $pdf, $err ] = mbp_dl_pdf_load( $o, 'sex' );
    if ( $err === 'purged' ) return new WP_Error( 'mbp_rv_expired', 'Filen finns inte kvar. Kontakta oss.', [ 'status' => 410 ] );
    if ( $err !== '' )       return new WP_Error( 'mbp_rv_invalid', 'Länken är ogiltig eller har gått ut.', [ 'status' => 404 ] );

    $m = mbp_dl_json( $o->get_meta( '_mbp_dl_sex' ) );
    $m['downloads'] = (int) ( $m['downloads'] ?? 0 ) + 1;
    if ( empty( $m['first_download_at'] ) ) $m['first_download_at'] = mbp_dl_now();
    $o->update_meta_data( '_mbp_dl_sex', wp_json_encode( $m ) );
    mbp_dl_rv_mark_opened( $o );
    mbp_portal_write_extended_log( 'NIPT-REVEAL-PDF-NEDLADDAD', $o->get_id(), mbp_dl_patient_actor() );
    mbp_dl_send_pdf( $pdf, 'information-' . $o->get_order_number() . '.pdf', false );
    return null;
}

/**
 * Patienten skapar (eller hämtar igen) länken till anhöriga. Går bara via personal-länken (med personnummer).
 * Länken kräver varken personnummer eller datum och gäller 7 dagar från att den skapades. regenerate=true byter
 * till en ny länk (den gamla slutar fungera). Patienten ser aldrig könet här.
 */
function mbp_dl_rest_reveal_share( WP_REST_Request $req ) {
    $g = mbp_dl_rv_gate( $req, 'share' );
    if ( is_wp_error( $g ) ) return $g;
    [ $o ] = $g;
    $body  = $req->get_json_params();
    $regen = is_array( $body ) && ! empty( $body['regenerate'] );

    mbp_dl_rv_mark_opened( $o ); // startar personal-länkens 7 dagar om den inte redan gjort det

    $token = '';
    if ( ! $regen && mbp_dl_share_active( $o ) ) {
        $blob = base64_decode( (string) $o->get_meta( '_mbp_rv_share_enc' ), true );
        $t    = is_string( $blob ) ? mbp_dl_decrypt( 'share', $blob ) : false;
        if ( is_string( $t ) && strlen( $t ) === 64 ) $token = $t;
    }
    if ( $token === '' ) {
        $token = bin2hex( random_bytes( 32 ) );
        $enc   = mbp_dl_encrypt( 'share', $token );
        if ( $enc === false ) return new WP_Error( 'mbp_enc_failed', 'Kunde inte skapa länken.', [ 'status' => 500 ] );
        $exp = time() + MBP_DL_RV_REPLAY_DAYS * DAY_IN_SECONDS;
        $o->update_meta_data( '_mbp_rv_share_hash', hash( 'sha256', $token ) );
        $o->update_meta_data( '_mbp_rv_share_enc', base64_encode( $enc ) );
        $o->update_meta_data( '_mbp_rv_share_created_at', mbp_dl_now() );
        $o->update_meta_data( '_mbp_rv_share_expires_at', gmdate( 'c', $exp ) );
        $o->delete_meta_data( '_mbp_rv_share_first_at' );
        $o->delete_meta_data( '_mbp_rv_share_opens' );
        // Innehållet får inte raderas före den delade länken gått ut.
        $o->update_meta_data( '_mbp_rv_purge_at', gmdate( 'c', max( mbp_dl_ts( $o->get_meta( '_mbp_rv_purge_at' ) ), $exp + DAY_IN_SECONDS ) ) );
        $o->add_order_note( $regen ? 'Patienten skapade en ny delbar länk till det stora ögonblicket (den gamla slutade gälla).' : 'Patienten skapade en delbar länk till det stora ögonblicket.', false );
    }
    $o->save();
    mbp_portal_write_extended_log( 'NIPT-REVEAL-DELNING', $o->get_id(), mbp_dl_patient_actor() );
    $res = rest_ensure_response( [
        'url'       => mbp_portal_get_patient_portal_base_url( $o ) . '/avslojande/?token=' . $token,
        'expiresAt' => (string) $o->get_meta( '_mbp_rv_share_expires_at' ),
    ] );
    $res->header( 'Cache-Control', 'no-store' );
    return $res;
}

/* =============================================================
   AUTOMATISK RADERING (dagligen)
   ============================================================= */

add_action( 'init', static function () {
    if ( ! wp_next_scheduled( 'mbp_dl_cleanup_cron' ) ) wp_schedule_event( time() + 600, 'daily', 'mbp_dl_cleanup_cron' );
} );
add_action( 'mbp_dl_cleanup_cron', 'mbp_dl_run_cleanup' );

/** Raderar PDF:er och reveal-uppgifter vars tid gått ut. Returnerar antal åtgärder. */
function mbp_dl_run_cleanup(): int {
    $n = 0;
    foreach ( [ 'pdf', 'sex', 'remiss' ] as $slot ) {
        $k = mbp_dl_slot( $slot );
        foreach ( wc_get_orders( [ 'limit' => -1, 'meta_key' => $k['purge'], 'meta_compare' => 'EXISTS' ] ) as $o ) {
            $t = mbp_dl_ts( $o->get_meta( $k['purge'] ) );
            if ( $t && $t <= time() && mbp_dl_pdf_purge( $o, 'automatisk radering', $slot ) ) $n++;
        }
    }
    foreach ( wc_get_orders( [ 'limit' => -1, 'meta_key' => '_mbp_rv_purge_at', 'meta_compare' => 'EXISTS' ] ) as $o ) {
        $t = mbp_dl_ts( $o->get_meta( '_mbp_rv_purge_at' ) );
        if ( $t && $t <= time() && mbp_dl_reveal_purge( $o, 'automatisk radering' ) ) $n++;
    }
    return $n;
}

/* =============================================================
   ROUTER
   ============================================================= */

function mbp_portal_register_nipt_delivery_routes(): void {
    $ns   = 'mbp/v1';
    $auth = 'mbp_portal_auth_required';
    $id   = '/orders/(?P<id>\d+)/nipt-delivery';

    register_rest_route( $ns, $id . '/pdf', [
        [ 'methods' => 'POST', 'callback' => 'mbp_dl_rest_pdf_upload', 'permission_callback' => $auth ],
        [ 'methods' => 'GET',  'callback' => 'mbp_dl_rest_pdf_view',   'permission_callback' => $auth ],
    ] );
    register_rest_route( $ns, $id . '/sexpdf', [
        [ 'methods' => 'POST', 'callback' => 'mbp_dl_rest_sex_upload', 'permission_callback' => $auth ],
        [ 'methods' => 'GET',  'callback' => 'mbp_dl_rest_sex_view',   'permission_callback' => $auth ],
    ] );
    register_rest_route( $ns, $id . '/remiss', [
        [ 'methods' => 'POST', 'callback' => 'mbp_dl_rest_remiss_upload', 'permission_callback' => $auth ],
        [ 'methods' => 'GET',  'callback' => 'mbp_dl_rest_remiss_view',   'permission_callback' => $auth ],
    ] );
    register_rest_route( $ns, $id . '/remiss/delete', [ 'methods' => 'POST', 'callback' => 'mbp_dl_rest_remiss_delete', 'permission_callback' => $auth ] );
    register_rest_route( $ns, $id . '/remiss/notify', [ 'methods' => 'POST', 'callback' => 'mbp_dl_rest_remiss_notify', 'permission_callback' => $auth ] );
    register_rest_route( $ns, $id . '/sexpdf/delete', [ 'methods' => 'POST', 'callback' => 'mbp_dl_rest_sex_delete', 'permission_callback' => $auth ] );
    register_rest_route( $ns, $id . '/pdf/delete',    [ 'methods' => 'POST', 'callback' => 'mbp_dl_rest_pdf_delete',    'permission_callback' => $auth ] );
    register_rest_route( $ns, $id . '/notify',        [ 'methods' => 'POST', 'callback' => 'mbp_dl_rest_notify',        'permission_callback' => $auth ] );
    register_rest_route( $ns, $id . '/unlock',        [ 'methods' => 'POST', 'callback' => 'mbp_dl_rest_unlock',        'permission_callback' => $auth ] );
    register_rest_route( $ns, $id . '/reveal',        [ 'methods' => 'POST', 'callback' => 'mbp_dl_rest_reveal_set',    'permission_callback' => $auth ] );
    register_rest_route( $ns, $id . '/reveal/value',  [ 'methods' => 'GET',  'callback' => 'mbp_dl_rest_reveal_value',  'permission_callback' => $auth ] );
    register_rest_route( $ns, $id . '/reveal/link',   [ 'methods' => 'POST', 'callback' => 'mbp_dl_rest_reveal_link',   'permission_callback' => $auth ] );
    register_rest_route( $ns, $id . '/reveal/delete', [ 'methods' => 'POST', 'callback' => 'mbp_dl_rest_reveal_delete', 'permission_callback' => $auth ] );

    // Patient (token-skyddat i handlern)
    register_rest_route( $ns, '/nipt-delivery/remiss', [ 'methods' => 'POST', 'callback' => 'mbp_dl_rest_patient_remiss', 'permission_callback' => '__return_true' ] );
    register_rest_route( $ns, '/nipt-delivery/pdf',   [ 'methods' => 'POST', 'callback' => 'mbp_dl_rest_patient_pdf',   'permission_callback' => '__return_true' ] );
    register_rest_route( $ns, '/nipt-reveal/status',  [ 'methods' => 'GET',  'callback' => 'mbp_dl_rest_reveal_status', 'permission_callback' => '__return_true' ] );
    register_rest_route( $ns, '/nipt-reveal/open',    [ 'methods' => 'POST', 'callback' => 'mbp_dl_rest_reveal_open',   'permission_callback' => '__return_true' ] );
    register_rest_route( $ns, '/nipt-reveal/share',   [ 'methods' => 'POST', 'callback' => 'mbp_dl_rest_reveal_share',  'permission_callback' => '__return_true' ] );
    register_rest_route( $ns, '/nipt-reveal/pdf',     [ 'methods' => 'POST', 'callback' => 'mbp_dl_rest_reveal_pdf',    'permission_callback' => '__return_true' ] );
}

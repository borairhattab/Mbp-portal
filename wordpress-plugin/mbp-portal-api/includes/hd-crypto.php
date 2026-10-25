<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   HÄLSODEKLARATION – KRYPTERING
   Speglar mbp_portal_decrypt_pnr()/mbp_decrypt_pnr() (rest/pnr.php,
   mbp-pnr-report.php) men med en egen nyckel (MBP_HD_KEY_B64) så att
   en läckt personnummer-nyckel inte samtidigt exponerar hälsodata.
   ============================================================= */

function mbp_portal_hd_key_bin(): ?string {
    if ( ! defined( 'MBP_HD_KEY_B64' ) ) return null;
    $raw = base64_decode( MBP_HD_KEY_B64, true );
    return ( $raw && strlen( $raw ) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES ) ? $raw : null;
}

function mbp_portal_encrypt_hd( string $plaintext ): ?string {
    $key = mbp_portal_hd_key_bin();
    if ( ! $key ) return null;

    $nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
    $cipher = sodium_crypto_secretbox( $plaintext, $nonce, $key );

    return base64_encode( $nonce . $cipher );
}

function mbp_portal_decrypt_hd( string $payload ): ?string {
    $key = mbp_portal_hd_key_bin();
    if ( ! $key ) return null;

    $raw = base64_decode( $payload, true );
    if ( $raw === false || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) return null;

    $nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
    $cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

    $plain = sodium_crypto_secretbox_open( $cipher, $nonce, $key );
    return $plain !== false ? $plain : null;
}

<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   AVVIKELSERAPPORTER – KRYPTERING
   Speglar message-crypto.php/hd-crypto.php exakt (samma libsodium
   secretbox-mönster), men med en egen nyckel (MBP_AVVIKELSE_KEY_B64)
   så att en läckt meddelande- eller hälsodeklarationsnyckel inte
   samtidigt exponerar avvikelserapporter.
   ============================================================= */

function mbp_portal_deviation_key_bin(): ?string {
    if ( ! defined( 'MBP_AVVIKELSE_KEY_B64' ) ) return null;
    $raw = base64_decode( MBP_AVVIKELSE_KEY_B64, true );
    return ( $raw && strlen( $raw ) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES ) ? $raw : null;
}

function mbp_portal_encrypt_deviation( string $plaintext ): ?string {
    $key = mbp_portal_deviation_key_bin();
    if ( ! $key ) return null;

    $nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
    $cipher = sodium_crypto_secretbox( $plaintext, $nonce, $key );

    return base64_encode( $nonce . $cipher );
}

function mbp_portal_decrypt_deviation( string $payload ): ?string {
    $key = mbp_portal_deviation_key_bin();
    if ( ! $key ) return null;

    $raw = base64_decode( $payload, true );
    if ( $raw === false || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) return null;

    $nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
    $cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

    $plain = sodium_crypto_secretbox_open( $cipher, $nonce, $key );
    return $plain !== false ? $plain : null;
}

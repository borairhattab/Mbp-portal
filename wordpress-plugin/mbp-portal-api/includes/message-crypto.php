<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   MEDDELANDEN – KRYPTERING
   Speglar hd-crypto.php exakt (samma libsodium secretbox-mönster),
   men med en egen nyckel (MBP_MESSAGE_KEY_B64) så att en läckt
   hälsodeklarations- eller personnummer-nyckel inte samtidigt
   exponerar meddelanden mellan patient och läkare.
   ============================================================= */

function mbp_portal_message_key_bin(): ?string {
    if ( ! defined( 'MBP_MESSAGE_KEY_B64' ) ) return null;
    $raw = base64_decode( MBP_MESSAGE_KEY_B64, true );
    return ( $raw && strlen( $raw ) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES ) ? $raw : null;
}

function mbp_portal_encrypt_message( string $plaintext ): ?string {
    $key = mbp_portal_message_key_bin();
    if ( ! $key ) return null;

    $nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
    $cipher = sodium_crypto_secretbox( $plaintext, $nonce, $key );

    return base64_encode( $nonce . $cipher );
}

function mbp_portal_decrypt_message( string $payload ): ?string {
    $key = mbp_portal_message_key_bin();
    if ( ! $key ) return null;

    $raw = base64_decode( $payload, true );
    if ( $raw === false || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) return null;

    $nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
    $cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

    $plain = sodium_crypto_secretbox_open( $cipher, $nonce, $key );
    return $plain !== false ? $plain : null;
}

<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   NIPT-PROCESSLÄNK – KRYPTERING AV EN ÅTERSTÄLLBAR KOPIA
   Speglar hd-crypto.php/message-crypto.php (samma libsodium
   secretbox-mönster), men med en egen nyckel (MBP_NIPT_TOKEN_KEY_B64).

   Token används för uppslagning fortfarande bara via en sha256-hash
   (se mbp_portal_nipt_mint_token() i rest/nipt-process.php) – den går
   inte att återskapa från hashen. Den här filen krypterar därutöver
   en återställbar kopia, så att systemet vid behov (t.ex. ett
   "du har fått svar"-mejl) kan bifoga patientens redan aktiva länk
   istället för att tvinga fram en ny. Dekrypteras bara i det ögonblicket
   ett sådant mejl byggs – aldrig i något API-svar.
   ============================================================= */

function mbp_portal_nipt_token_key_bin(): ?string {
    if ( ! defined( 'MBP_NIPT_TOKEN_KEY_B64' ) ) return null;
    $raw = base64_decode( MBP_NIPT_TOKEN_KEY_B64, true );
    return ( $raw && strlen( $raw ) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES ) ? $raw : null;
}

function mbp_portal_encrypt_nipt_token( string $plaintext ): ?string {
    $key = mbp_portal_nipt_token_key_bin();
    if ( ! $key ) return null;

    $nonce  = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
    $cipher = sodium_crypto_secretbox( $plaintext, $nonce, $key );

    return base64_encode( $nonce . $cipher );
}

function mbp_portal_decrypt_nipt_token( string $payload ): ?string {
    $key = mbp_portal_nipt_token_key_bin();
    if ( ! $key ) return null;

    $raw = base64_decode( $payload, true );
    if ( $raw === false || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) return null;

    $nonce  = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
    $cipher = substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );

    $plain = sodium_crypto_secretbox_open( $cipher, $nonce, $key );
    return $plain !== false ? $plain : null;
}

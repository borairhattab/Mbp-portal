<?php
/**
 * Personnummer: kontroll, normalisering, maskering och kryptering. Enda stället för reglerna på serversidan.
 * assets/checkout.js har samma regler för snabb återkoppling, men det är den här klassen som avgör.
 *
 * Krypteringsformatet och nyckeln (MBP_PNR_KEY_B64) är desamma som tidigare, så portalen läser som förut.
 */

defined( 'ABSPATH' ) || exit;

final class MBP_PNR {

	const META_CIPHER = '_mbp_pnr_enc';
	const META_MASKED = '_mbp_pnr_masked';

	/**
	 * @param string      $input ÅÅÅÅMMDD-XXXX, med eller utan bindestreck och mellanslag.
	 * @param string|null $today Dagens datum som ÅÅÅÅMMDD (för tester).
	 * @return string|null Tolv siffror, eller null om numret inte är giltigt.
	 */
	public static function normalize( string $input, ?string $today = null ): ?string {
		$digits = preg_replace( '/[\s\-]+/', '', $input );
		if ( ! preg_match( '/^(19|20)\d{10}$/D', $digits ) ) return null;

		$year  = (int) substr( $digits, 0, 4 );
		$month = (int) substr( $digits, 4, 2 );
		$day   = (int) substr( $digits, 6, 2 );
		if ( $day > 60 ) $day -= 60; // samordningsnummer

		if ( ! checkdate( $month, $day, $year ) ) return null;

		$today = $today ?? ( function_exists( 'wp_date' ) ? wp_date( 'Ymd' ) : gmdate( 'Ymd' ) );
		if ( sprintf( '%04d%02d%02d', $year, $month, $day ) > $today ) return null;

		return self::has_valid_check_digit( substr( $digits, 2 ) ) ? $digits : null;
	}

	/** Luhn på de tio sista siffrorna (ÅÅMMDDNNNK). */
	private static function has_valid_check_digit( string $ten ): bool {
		$sum = 0;
		for ( $i = 0; $i < 10; $i++ ) {
			$n = (int) $ten[ $i ] * ( $i % 2 === 0 ? 2 : 1 );
			$sum += $n > 9 ? $n - 9 : $n;
		}
		return $sum % 10 === 0;
	}

	public static function mask( string $pnr12 ): string {
		return substr( $pnr12, 0, 8 ) . '-****';
	}

	public static function key(): ?string {
		if ( ! defined( 'MBP_PNR_KEY_B64' ) ) return null;
		$raw = base64_decode( MBP_PNR_KEY_B64, true );
		return ( $raw && strlen( $raw ) === 32 ) ? $raw : null;
	}

	/** @throws RuntimeException om nyckel eller krypteringsstöd saknas. Personnumret får aldrig sparas okrypterat. */
	public static function encrypt( string $pnr12 ): string {
		$key = self::key();
		if ( $key && function_exists( 'sodium_crypto_secretbox' ) ) {
			$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			return base64_encode( $nonce . sodium_crypto_secretbox( $pnr12, $nonce, $key ) );
		}
		if ( $key && function_exists( 'openssl_encrypt' ) ) {
			$iv     = random_bytes( 12 );
			$tag    = '';
			$cipher = openssl_encrypt( $pnr12, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag );
			if ( $cipher !== false ) return 'gcm:' . base64_encode( $iv . $tag . $cipher );
		}
		throw new RuntimeException( 'Personnumret kunde inte krypteras.' );
	}
}

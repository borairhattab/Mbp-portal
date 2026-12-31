<?php
/**
 * Cookie-sidan (Complianz): rättar engelska rester i pluginets svenska mall (ägaren godkände 2026-12-31).
 *
 * Filtret ändrar bara den renderade texten, aldrig pluginet eller databasen. Varje ersättning är en exakt
 * sträng eller ett smalt mönster: om Complianz rättar felet själv i en uppdatering händer ingenting.
 * Hela texten är fortfarande Complianz egen mall; vi rör bara det som är fel. Motsvarar
 * wordpress-theme/niptonline-no/cmplz-fixes.php.
 */
if ( ! function_exists( 'niptonline_se_cmplz_fixes' ) ) {
	function niptonline_se_cmplz_fixes( $html ) {
		if ( ! is_string( $html ) || '' === $html ) {
			return $html;
		}
		// "12 oktober 2026" i stället för den engelska ordningen "oktober 12, 2026".
		$html = preg_replace(
			'/\b(januari|februari|mars|april|maj|juni|juli|augusti|september|oktober|november|december) (\d{1,2}), (\d{4})/u',
			'$2 $1 $3',
			$html
		);
		$exact = array(
			'Consent to service '                     => 'Samtycke till tjänsten ',
			'Vi använder Google Maps för maps display.' => 'Vi använder Google Maps för att visa kartor.',
		);
		return str_replace( array_keys( $exact ), array_values( $exact ), $html );
	}
	add_filter( 'cmplz_document_html', 'niptonline_se_cmplz_fixes', 20 );
}

<?php
/**
 * Cookie-sidan (Complianz): rättar tydliga språkfel i pluginets norska mall (ägaren godkände 2026-12-30).
 *
 * Filtret ändrar bara den renderade texten, aldrig pluginet eller databasen. Varje ersättning är en exakt
 * sträng eller ett smalt mönster: om Complianz rättar felet själv i en uppdatering händer ingenting.
 * Hela texten är fortfarande Complianz egen mall; vi rör bara det som är fel.
 */
if ( ! function_exists( 'niptonline_no_cmplz_fixes' ) ) {
	function niptonline_no_cmplz_fixes( $html ) {
		if ( ! is_string( $html ) || '' === $html ) {
			return $html;
		}
		// "30. desember 2026" i stället för den engelska ordningen "desember 30, 2026".
		$html = preg_replace(
			'/\b(januar|februar|mars|april|mai|juni|juli|august|september|oktober|november|desember) (\d{1,2}), (\d{4})/u',
			'$2. $1 $3',
			$html
		);
		// Sammansatt ord på norsk.
		$html = preg_replace( '/tredjeparts[- ]aktør/u', 'tredjepartsaktør', $html );
		$exact = array(
			'Consent to service '                        => 'Samtykke til tjenesten ',
			'Vi bruker Google maps for maps display.'    => 'Vi bruker Google Maps til å vise kart.',
			'Vi bruker Stripe for gjennomføre betalinger.' => 'Vi bruker Stripe til å gjennomføre betalinger.',
			'Vi bruker WordPress for nettsideutvikling.' => 'Vi bruker WordPress til å utvikle nettstedet.',
			'Vi bruker Complianz for forvaltning av cookie samtykker.' => 'Vi bruker Complianz til å håndtere samtykke til informasjonskapsler.',
			'Cookies er også plassert av tredjepartsaktører vi har engasjert.' => 'Enkelte informasjonskapsler settes av tredjepartsaktører vi samarbeider med.',
			'hver gang en cookies plasseres'             => 'hver gang en informasjonskapsel settes',
			'berettige grunner'                          => 'berettigede grunner',
			'ønske det..'                                => 'ønske det.',
			'Du har lastet infokapsel-erklæringen uten støtte for javascript.' => 'Informasjonskapselerklæringen er lastet inn uten JavaScript-støtte.',
			'Dine rettigheter med hensyn til dine personlige data' => 'Dine rettigheter når vi behandler personopplysningene dine',
			'Kontaktdetaljer'                            => 'Kontaktinformasjon',
			'Rett til å overføre dine data'              => 'Rett til dataportabilitet',
			'Rett til å nekte'                           => 'Rett til å protestere',
			'Du kan nekte at dine data blir behandlet.'  => 'Du kan protestere mot at dataene dine blir behandlet.',
			'Plasserte cookies'                          => 'Informasjonskapsler som brukes',
		);
		return str_replace( array_keys( $exact ), array_values( $exact ), $html );
	}
	add_filter( 'cmplz_document_html', 'niptonline_no_cmplz_fixes', 20 );
}

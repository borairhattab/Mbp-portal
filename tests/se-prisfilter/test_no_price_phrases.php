<?php
/* PHP-test: prisfiltret för norska besökare på svenska sajten ska ge hela meningar, inte "kostar från se norske priser".
 *   php tests/se-prisfilter/test_no_price_phrases.php [sökväg till geo-no.php]
 * WordPress-funktionerna som filen använder är fejkade nedan. */
define( 'ABSPATH', '/fake/' );
function add_action( ...$a ) {} function esc_url( $u ) { return $u; } function home_url( $p = '' ) { return 'https://x.test' . $p; }
function niptonline_packages( $l ) { return [ [ 'price' => 4290 ], [ 'price' => 4790 ], [ 'price' => 6490 ] ]; }
function is_admin() { return false; }
require $argv[1] ?? __DIR__ . '/../../wordpress-theme/niptonline/geo-no.php';

$n = 0; $fel = 0;
function t( string $name, $got, $want ): void {
	global $n, $fel; $n++;
	if ( $got === $want ) { echo "  ok    $name\n"; return; }
	$fel++; echo "  FEL   $name\n        fick: $got\n        väntade: $want\n";
}
$U = 'https://x.test/no/';
$A = static function ( $l ) use ( $U ) { return '<a class="nipt-no-pris" href="' . $U . '">' . $l . '</a>'; };
function run( string $body, string $head = '<title>T</title>' ): string {
	return niptonline_no_price_filter( '<html><head>' . $head . '</head><body><div>' . $body . '</div></body></html>' );
}
function inner( string $h ): string { // bara brödtexten utan den smala rutan överst
	return preg_replace( '#^.*<div>(.*)</div></body></html>$#s', '$1', $h );
}

t( 'prissidans ingress', inner( run( '<p>NIPT kostar från 4 290 kr hos oss. Priset du ser är hela kostnaden — provtagning ingår.</p>' ) ),
	'<p>Priset i NOK ser du på ' . $A( 'vår norska sida' ) . '. Det är hela kostnaden — provtagning ingår.</p>' );
t( 'FAQ-svaret', inner( run( '<p>Hos oss kostar NIPT från 4 290 kr: Basic 4 290 kr, Standard 4 790 kr och Pro 6 490 kr. Tvillingpaketen kostar 4 790 kr (Twins Basic) och 6 490 kr (Twins Pro). I priset ingår provkit.</p>' ) ),
	'<p>Priserna i NOK finns på ' . $A( 'vår norska sida' ) . '. I priset ingår provkit.</p>' );
t( 'mening som börjar med Från', inner( run( '<p>Vad kostar NIPT? Från 4 290 kr. I priset ingår provkit.</p>' ) ),
	'<p>Vad kostar NIPT? Priset i NOK finns på ' . $A( 'vår norska sida' ) . '. I priset ingår provkit.</p>' );
t( 'Från + komma (stadssidorna)', inner( run( '<p>Vad kostar NIPT i Borås? Från 4 290 kr, samma pris som i hela landet.</p>' ) ),
	'<p>Vad kostar NIPT i Borås? Priset i NOK finns på ' . $A( 'vår norska sida' ) . ', samma pris som i hela landet.</p>' );
t( 'engelska sidan', inner( run( '<p>What does NIPT cost? From SEK 4,290. The price includes the kit.</p>' ) ),
	'<p>What does NIPT cost? The price in NOK is on ' . $A( 'our Norwegian site' ) . '. The price includes the kit.</p>' );
t( 'Från som ensam rad (fakta-rutan)', inner( run( '<span>Från 4 290 kr</span>' ) ), '<span>' . $A( 'Se norske priser' ) . '</span>' );
t( 'mening som slutar med ", från ..."', inner( run( '<p>Utan remiss, från 4 290 kr.</p>' ) ), '<p>Utan remiss.</p>' );
t( 'kortets pris blir en länk', inner( run( '<div class="tier-price"><bdi>4 290</bdi> <span class="unit">kr</span></div>' ) ), '<div class="tier-price">' . $A( 'se norske priser' ) . '</div>' );
t( 'inne i en annan länk: vanlig text utan "från"', inner( run( '<a href="/privat-nipt/"><p>Utan remiss, från 4 290 kr.</p></a>' ) ), '<a href="/privat-nipt/"><p>Utan remiss.</p></a>' );
t( 'titeln', preg_match( '#<title>(.*?)</title>#', run( '', '<title>Vad kostar NIPT? Priser från 4 290 kr | NiptOnline</title>' ), $m ) ? $m[1] : '', 'Vad kostar NIPT? Priser | NiptOnline' );
t( 'titel med tankstreck', preg_match( '#<title>(.*?)</title>#', run( '', '<title>Privat NIPT – utan remiss, från 4 290 kr | NiptOnline</title>' ), $m ) ? $m[1] : '', 'Privat NIPT – utan remiss | NiptOnline' );
t( 'metabeskrivning', preg_match( '#content="(.*?)"#', run( '', '<meta name="description" content="Gör NIPT i Borås från 4 290 kr. Provkit skickas inom 24 timmar.">' ), $m ) ? $m[1] : '', 'Gör NIPT i Borås. Provkit skickas inom 24 timmar.' );
t( 'sida utan priser rörs inte', inner( run( '<p>Hej, ingen siffra här.</p>' ) ), '<p>Hej, ingen siffra här.</p>' );

echo "\n$n kontroller, $fel fel\n";
exit( $fel ? 1 : 0 );

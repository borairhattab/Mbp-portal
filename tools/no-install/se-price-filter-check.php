<?php
/**
 * Körs med: wp eval-file se-price-filter-check.php <html-fil>   (på niptonline.se, bara läsning)
 * Kör svenska temats prisfilter på en färsk sida som om besökaren var norsk och skriver "borta <antal länkar>" eller "kvar <antal>".
 */
$file = $args[0] ?? '';
if ( ! $file || ! is_readable( $file ) || ! function_exists( 'niptonline_no_price_filter' ) ) { echo "fel"; return; }
$html = (string) file_get_contents( $file );
$out  = niptonline_no_price_filter( $html );
$left = preg_match_all( '/(4[ \x{00a0}.,]?290|4[ \x{00a0}.,]?790|6[ \x{00a0}.,]?490)\s*(kr|SEK)|<bdi>\s*(4[ \x{00a0}.,]?290|4[ \x{00a0}.,]?790|6[ \x{00a0}.,]?490)\s*<\/bdi>/u', $out );
echo ( $left ? 'kvar ' : 'borta ' ) . substr_count( $out, 'nipt-no-pris' );

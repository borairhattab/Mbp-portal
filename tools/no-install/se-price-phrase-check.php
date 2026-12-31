<?php
/**
 * Körs med: wp eval-file se-price-phrase-check.php <html-fil>   (på niptonline.se, bara läsning)
 * Kör svenska temats prisfilter på en färsk sida som om besökaren var norsk och kontrollerar att inga halva meningar är kvar
 * ("från se norske priser", "kostar se norske priser" ...). Skriver "ok <antal länkar>" eller "fel <utdrag>".
 */
$file = $args[0] ?? '';
if ( ! $file || ! is_readable( $file ) || ! function_exists( 'niptonline_no_price_filter' ) ) { echo "fel saknar filter eller fil"; return; }
$out = niptonline_no_price_filter( (string) file_get_contents( $file ) );
$txt = preg_replace( '/\s+/', ' ', wp_strip_all_tags( preg_replace( '#<script.*?</script>|<style.*?</style>#is', '', $out ) ) );
$bad = '/(?:[Ff]rån|[Ff]rom|kostar|costs?)\s+se norske priser/u';
if ( preg_match( $bad, $txt, $m, PREG_OFFSET_CAPTURE ) ) { echo 'fel ' . mb_substr( $txt, max( 0, $m[0][1] - 30 ), 90 ); return; }
if ( preg_match( '#<title>[^<]*se norske priser#u', $out ) ) { echo 'fel title'; return; }
echo 'ok ' . substr_count( $out, 'nipt-no-pris' );

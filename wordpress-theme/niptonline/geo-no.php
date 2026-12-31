<?php
/**
 * Norska besökare på svenska sajten: dölj de svenska SEK-priserna.
 *
 * Bakgrund (beslut 2026-12-25): norska patienter ska handla på norska sajten (/no/, NOK-priser), inte via de lägre svenska priserna.
 * Den riktiga prisspärren är att svenska kassan kräver svenskt personnummer. Det här är ett extra skal så att norska besökare inte ser SEK-priserna.
 * Ingen sajtspärr och ingen omdirigering: allt innehåll går att läsa, men prissiffrorna byts mot en länk till norska sajten.
 *
 * - Land bestäms av IP Location Block (lokal databas, inget externt anrop). Saknas pluginet händer ingenting.
 * - Gäller bara publika sidor för utloggade besökare. Kassa, tack, patientsidor, REST, admin och cron berörs aldrig.
 * - Bara våra egna paketpriser (från niptonline_packages) byts ut. Konkurrenters priser på jämförelsesidan lämnas.
 * - Test lokalt (WP_ENVIRONMENT_TYPE=local): sätt headern X-Test-Country: NO. På live finns ingen sådan ingång.
 */

/** Besökarens land (ISO-2, versaler) eller ''. */
function niptonline_visitor_country(): string {
	static $country = null;
	if ( null !== $country ) {
		return $country;
	}
	$country = '';
	if ( defined( 'NIPTONLINE_FORCE_COUNTRY' ) ) {
		$country = strtoupper( substr( (string) NIPTONLINE_FORCE_COUNTRY, 0, 2 ) );
	} elseif ( function_exists( 'wp_get_environment_type' ) && 'local' === wp_get_environment_type() && ! empty( $_SERVER['HTTP_X_TEST_COUNTRY'] ) ) {
		$country = strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', (string) $_SERVER['HTTP_X_TEST_COUNTRY'] ), 0, 2 ) );
	} elseif ( class_exists( 'IP_Location_Block' ) && method_exists( 'IP_Location_Block', 'get_geolocation' ) && ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
		try {
			$geo = IP_Location_Block::get_geolocation( (string) $_SERVER['REMOTE_ADDR'] );
			if ( is_array( $geo ) && ! empty( $geo['code'] ) ) {
				$country = strtoupper( substr( (string) $geo['code'], 0, 2 ) );
			}
		} catch ( \Throwable $e ) {
			$country = '';
		}
	}
	return $country;
}

/** Sidor där priserna alltid ska synas (kassa m.fl.) eller som inte har några. */
function niptonline_no_price_exempt_page(): bool {
	return is_page( [ 'kassa', 'tack', 'nipt-process', 'avslojande', 'patientportalen' ] );
}

function niptonline_no_price_active(): bool {
	if ( is_admin() || is_user_logged_in() || is_feed() || is_robots() || is_trackback() ) {
		return false;
	}
	if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
		return false;
	}
	if ( niptonline_no_price_exempt_page() ) {
		return false;
	}
	return 'NO' === niptonline_visitor_country();
}

/** Länk till norska sajten. Under bygget ligger den på /no-ny/, efter lanseringen på /no/ (konstanten sätts bara om något annat behövs). */
function niptonline_no_site_url(): string {
	return defined( 'NIPTONLINE_NO_SITE_URL' ) ? (string) NIPTONLINE_NO_SITE_URL : home_url( '/no/' );
}

add_action( 'template_redirect', function () {
	if ( niptonline_no_price_active() ) {
		// Svaret är anpassat efter besökarens land och får aldrig sparas i en sidcache (W3TC-sidcachen är av, men säkra ändå).
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		ob_start( 'niptonline_no_price_filter' );
	}
}, 0 );

/** Prissiffrorna (4290 osv) som regex, i alla skrivsätt: "4 290", "4 290" (hårt mellanrum), "4,290", "4.290", "4290". */
function niptonline_no_price_regexes(): array {
	$amounts = [];
	foreach ( (array) niptonline_packages( 'sv' ) as $p ) {
		if ( ! empty( $p['price'] ) ) {
			$amounts[ (int) $p['price'] ] = true;
		}
	}
	$parts = [];
	foreach ( array_keys( $amounts ) as $a ) {
		$s = (string) $a;
		if ( strlen( $s ) > 3 ) {
			$parts[] = preg_quote( substr( $s, 0, -3 ), '/' ) . '[ \x{00a0}\x{202f}.,]?' . preg_quote( substr( $s, -3 ), '/' );
		} else {
			$parts[] = preg_quote( $s, '/' );
		}
	}
	if ( ! $parts ) {
		return [];
	}
	$num  = '(?<![\d.,])(?:' . implode( '|', $parts ) . ')(?![\d])';
	$unit = '(?:kr|SEK|kronor)(?![\p{L}])';
	return [
		// <bdi>4 290</bdi> <span class="unit">kr</span> (prisblock i kort och tabeller)
		'bdi'   => '/<bdi>\s*' . $num . '\s*<\/bdi>\s*(?:<span[^>]*class="unit"[^>]*>[^<]*<\/span>)?/iu',
		// "4 290 kr", "4,290 SEK", "SEK 4,290", "kr 4290"
		'token' => '/' . $num . '(?:\s|&nbsp;|&#160;|\x{00a0}|\x{202f})*' . $unit . '|(?:SEK|kr)(?:\s|&nbsp;|\x{00a0})*' . $num . '/iu',
	];
}

/**
 * Meningar där priset stod mitt i texten blir konstiga när siffran byts mot "se norske priser"
 * ("NIPT kostar från se norske priser hos oss"). Här skrivs de om så de blir hela meningar.
 * $html är hela sidan efter prisbytet; mönstren innehåller länkmarkeringen och träffar därför bara brödtext.
 */
function niptonline_no_price_phrases( string $html, string $url ): string {
	$e     = static function ( string $label ) use ( $url ): string {
		return '<a class="nipt-no-pris" href="' . $url . '">' . $label . '</a>';
	};
	$L     = preg_quote( $e( 'se norske priser' ), '/' );
	$sv    = $e( 'vår norska sida' );
	$en    = $e( 'our Norwegian site' );
	$cap   = $e( 'Se norske priser' );
	$stand = '(>\s*|[.!?]\s+)';

	// Hela meningar på prissidan och i FAQ:n
	$html = preg_replace_callback( '/Hos oss kostar NIPT från ' . $L . ':.*?\(Twins Pro\)\./us', static function () use ( $sv ) {
		return 'Priserna i NOK finns på ' . $sv . '.';
	}, $html );
	$html = preg_replace_callback( '/NIPT kostar från ' . $L . ' hos oss\. Priset du ser är hela kostnaden/u', static function () use ( $sv ) {
		return 'Priset i NOK ser du på ' . $sv . '. Det är hela kostnaden';
	}, $html );
	// "Från <pris>." / "Från <pris>," i början av en mening
	$html = preg_replace_callback( '/' . $stand . 'Från ' . $L . '(?=\s*[.,])/u', static function ( $m ) use ( $sv ) {
		return $m[1] . 'Priset i NOK finns på ' . $sv;
	}, $html );
	$html = preg_replace_callback( '/' . $stand . 'From ' . $L . '(?=\s*[.,])/u', static function ( $m ) use ( $en ) {
		return $m[1] . 'The price in NOK is on ' . $en;
	}, $html );
	// "Från <pris>" som ensam rad (t.ex. i fakta-rutan på startsidan)
	$html = preg_replace_callback( '/' . $stand . '(?:Från|From) ' . $L . '/u', static function ( $m ) use ( $cap ) {
		return $m[1] . $cap;
	}, $html );
	// Mening som slutar med ", från <pris>." ("Utan remiss, från ...")
	$html = preg_replace( '/,?\s*\b(?:från|from)\s+' . $L . '(?=\s*\.)/iu', '', $html );
	return $html;
}

/** Samma sak för title och meta-taggar där priset blivit vanlig text: ta bort "från se norske priser". */
function niptonline_no_price_plain_phrases( string $tag ): string {
	return preg_replace( '/,?\s*\b(?:från|from)\s+se norske priser(?:\s*[—–]\s*)?/iu', '', $tag );
}

/** Buffertfilter: byt ut priserna mot en länk (i brödtext) eller vanlig text (i taggar, title, script). */
function niptonline_no_price_filter( $html ) {
	if ( ! is_string( $html ) || false === stripos( $html, '<html' ) ) {
		return $html;
	}
	$re = niptonline_no_price_regexes();
	if ( ! $re ) {
		return $html;
	}
	$url   = esc_url( niptonline_no_site_url() );
	$label = 'se norske priser';
	$link  = '<a class="nipt-no-pris" href="' . $url . '">' . $label . '</a>';

	// 1) Prisblock med <bdi> (alltid i brödtext)
	$html = preg_replace( $re['bdi'], $link, $html );

	// 2) Resten, med hänsyn till var i HTML:en det står
	$pieces = preg_split( '#(<script\b.*?</script>|<style\b.*?</style>|<title\b.*?</title>|<!--.*?-->|<[^>]+>)#is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
	if ( false === $pieces ) {
		return $html;
	}
	$in_a = 0;
	foreach ( $pieces as $i => $piece ) {
		if ( '' === $piece ) {
			continue;
		}
		if ( '<' === $piece[0] ) {
			if ( preg_match( '/^<a\b/i', $piece ) ) {
				$in_a++;
			} elseif ( preg_match( '/^<\/a\s*>/i', $piece ) ) {
				$in_a = max( 0, $in_a - 1 );
			}
			// taggar (attribut), title, script, style: vanlig text
			$piece = preg_replace( $re['token'], $label, $piece );
			if ( ! preg_match( '/^<(?:script|style)\b/i', $piece ) ) {
				$piece = niptonline_no_price_plain_phrases( $piece );
			}
			$pieces[ $i ] = $piece;
		} else {
			if ( $in_a > 0 ) {
				// Inne i en annan länk (t.ex. ett kort): vanlig text, och "från ..." tas bort helt.
				$pieces[ $i ] = niptonline_no_price_plain_phrases( preg_replace( $re['token'], $label, $piece ) );
			} else {
				$pieces[ $i ] = preg_replace( $re['token'], $link, $piece );
			}
		}
	}
	$html = implode( '', $pieces );
	$html = niptonline_no_price_phrases( $html, $url );

	// 3) Smal ruta överst: länk till norska sajten
	$bar = '<div class="nipt-no-bar" style="background:#21243b;color:#fff;text-align:center;padding:9px 14px;font-size:14px;line-height:1.4;"><a href="' . $url . '" style="color:#fff;text-decoration:underline;font-weight:600;">Bor du i Norge? Se vår norske side med priser i NOK →</a></div>';
	$html = preg_replace( '/(<body\b[^>]*>)/i', '$1' . $bar, $html, 1 );
	return $html;
}

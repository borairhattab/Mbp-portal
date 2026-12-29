<?php
/*
 * VARUMÄRKESMEDVETNA WOOCOMMERCE-MEJL FÖR NIPTONLINE.SE-ORDRAR
 *
 * minablodprover.se och niptonline.se delar samma WooCommerce. Ordrar som
 * lagts via niptonline.se:s headless kassa är märkta _mbp_brand = "niptonline"
 * (se brand.php / rest/niptonline-shop.php). Det här filtrerar de vanliga
 * WooCommerce-mejlen så att en niptonline-order får:
 *   - niptonline-loggan i mejlhuvudet
 *   - niptonline i sidfoten
 *   - "niptonline.se" istället för "Mina Blodprover" i ämne/rubrik ({site_title})
 *   - avsändare info@niptonline.se via niptonline.se:s egen SMTP-brevlåda
 *     (så SPF/DKIM stämmer – annars fastnar mejlet i skräpposten)
 *
 * Innehållsbrandingen (logga/sidfot/site_title) är alltid aktiv för
 * niptonline-ordrar. Avsändarbytet (SMTP) aktiveras först när dessa
 * konstanter är satta i wp-config.php:
 *
 *   define( 'MBP_NIPTONLINE_SMTP_HOST', 'websmtp.simply.com' );
 *   define( 'MBP_NIPTONLINE_SMTP_PORT', 587 );
 *   define( 'MBP_NIPTONLINE_SMTP_ENCRYPTION', 'tls' );      // 'tls' | 'ssl' | ''
 *   define( 'MBP_NIPTONLINE_SMTP_USER', 'info@niptonline.se' );
 *   define( 'MBP_NIPTONLINE_SMTP_PASS', '...' );
 *   // valfritt:
 *   define( 'MBP_NIPTONLINE_EMAIL_FROM', 'info@niptonline.se' );
 *   define( 'MBP_NIPTONLINE_EMAIL_FROM_NAME', 'niptonline.se' );
 *   define( 'MBP_NIPTONLINE_EMAIL_LOGO', 'https://niptonline.se/.../niptonline-logo.png' );
 *
 * Tills dess skickas niptonline-mejlen fortfarande från
 * info@minablodprover.se (easy-wp-smtp tvingar den), men ser i övrigt ut
 * som niptonline.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/* ------------------------------------------------------------------ *
 *  Hjälpare
 * ------------------------------------------------------------------ */

/** Loggan som ska visas i mejlhuvudet för niptonline-mejl. */
function mbp_niptonline_email_logo(): string {
	if ( defined( 'MBP_NIPTONLINE_EMAIL_LOGO' ) && MBP_NIPTONLINE_EMAIL_LOGO ) {
		return (string) MBP_NIPTONLINE_EMAIL_LOGO;
	}
	return 'https://niptonline.se/wp-content/themes/niptonline/assets/images/niptonline-logo.png';
}

function mbp_niptonline_email_from_address(): string {
	if ( defined( 'MBP_NIPTONLINE_EMAIL_FROM' ) && MBP_NIPTONLINE_EMAIL_FROM ) {
		return (string) MBP_NIPTONLINE_EMAIL_FROM;
	}
	if ( defined( 'MBP_NIPTONLINE_SMTP_USER' ) && MBP_NIPTONLINE_SMTP_USER ) {
		return (string) MBP_NIPTONLINE_SMTP_USER;
	}
	return 'info@niptonline.se';
}

function mbp_niptonline_email_from_name(): string {
	if ( defined( 'MBP_NIPTONLINE_EMAIL_FROM_NAME' ) && MBP_NIPTONLINE_EMAIL_FROM_NAME ) {
		return (string) MBP_NIPTONLINE_EMAIL_FROM_NAME;
	}
	return 'Niptonline.se';
}

/** True om niptonline.se:s egen SMTP-brevlåda är konfigurerad i wp-config.php. */
function mbp_niptonline_smtp_configured(): bool {
	return defined( 'MBP_NIPTONLINE_SMTP_HOST' ) && MBP_NIPTONLINE_SMTP_HOST
		&& defined( 'MBP_NIPTONLINE_SMTP_USER' ) && MBP_NIPTONLINE_SMTP_USER
		&& defined( 'MBP_NIPTONLINE_SMTP_PASS' ) && MBP_NIPTONLINE_SMTP_PASS;
}

/** Plockar fram WC_Order ur ett WC_Email-objekt, om det finns. */
function mbp_niptonline_order_from_email( $email ) {
	if ( is_object( $email ) && isset( $email->object ) && $email->object instanceof WC_Order ) {
		return $email->object;
	}
	return null;
}

/**
 * True om mejlet som just renderas gäller en niptonline-märkt order.
 *
 * Föredrar orderobjektet ur $email. Vissa WC-mallar (t.ex. email-footer.php)
 * renderas helt utan $email – då lutar vi oss mot flaggan som sattes i
 * woocommerce_email_header (prio 1) och gäller hela renderingen.
 */
function mbp_niptonline_email_is_branded( $email = null ): bool {
	$order = mbp_niptonline_order_from_email( $email );
	if ( $order instanceof WC_Order ) {
		return $order->get_meta( '_mbp_brand' ) === 'niptonline';
	}
	return class_exists( 'MBP_Niptonline_Email_State' ) && MBP_Niptonline_Email_State::$header_brand === true;
}

/*
 * Delat tillstånd inom en och samma wp_mail()-körning:
 *  - $header_brand: satt av woocommerce_email_header (prio 1) precis innan
 *    mejlmallen renderas, läses av pre_option_woocommerce_email_header_image.
 *  - $sending_brand: satt av woocommerce_email_from_address, läses av
 *    phpmailer_init för att byta SMTP-brevlåda.
 */
final class MBP_Niptonline_Email_State {
	public static $header_brand  = false;
	public static $sending_brand = false;
}

/* ------------------------------------------------------------------ *
 *  Egen premium-mall (design "Mjukt kort") för niptonline-ordermejl
 * ------------------------------------------------------------------ */

// Ersätt WC:s standardmall med templates/emails/niptonline-order-email.php
// när ordern är niptonline-märkt. wc_get_template_html() (som WC_Email::
// get_content_html() använder) kör det här filtret på den lokaliserade
// sökvägen – returnerar vi en annan fil inkluderas den istället, med
// samma $args ($order, $email, $additional_content ...).
add_filter( 'wc_get_template', 'mbp_niptonline_email_template', 10, 3 );
function mbp_niptonline_email_template( $template, $template_name, $args ) {
	static $covered = array(
		'emails/customer-processing-order.php' => true,
		'emails/customer-completed-order.php'  => true,
		'emails/customer-on-hold-order.php'    => true,
		'emails/customer-invoice.php'          => true,
		'emails/admin-new-order.php'           => true,
		'emails/admin-cancelled-order.php'     => true,
		'emails/admin-failed-order.php'        => true,
		'emails/customer-failed-order.php'     => true,
		'emails/customer-cancelled-order.php'  => true,
		'emails/customer-refunded-order.php'   => true,
	);
	if ( empty( $covered[ $template_name ] ) || ! is_array( $args ) ) {
		return $template;
	}

	$order = null;
	if ( isset( $args['email'] ) && is_object( $args['email'] ) && isset( $args['email']->object ) && $args['email']->object instanceof WC_Order ) {
		$order = $args['email']->object;
	} elseif ( isset( $args['order'] ) && $args['order'] instanceof WC_Order ) {
		$order = $args['order'];
	}
	if ( ! ( $order instanceof WC_Order ) || $order->get_meta( '_mbp_brand' ) !== 'niptonline' ) {
		return $template;
	}

	$custom = MBP_PORTAL_DIR . 'templates/emails/niptonline-order-email.php';
	return file_exists( $custom ) ? $custom : $template;
}

/* ------------------------------------------------------------------ *
 *  Innehållsbranding – reserv för mejltyper den egna mallen inte täcker
 *  (och för ämnesrad/avsändare, som ligger utanför mall-lagret)
 * ------------------------------------------------------------------ */

// Markera "nu renderas ett niptonline-mejl" innan WC:s email_header (prio 10) kör.
add_action( 'woocommerce_email_header', 'mbp_niptonline_email_mark_header', 1, 2 );
function mbp_niptonline_email_mark_header( $email_heading, $email = null ) {
	MBP_Niptonline_Email_State::$header_brand = mbp_niptonline_email_is_branded( $email );
}

// Städa flaggan när sidfoten renderats.
add_action( 'woocommerce_email_footer', 'mbp_niptonline_email_clear_header', 99 );
function mbp_niptonline_email_clear_header( $email = null ) {
	MBP_Niptonline_Email_State::$header_brand = false;
}

// Byt mejlhuvudets logga för niptonline-mejl. WC 11 läser optionen direkt
// (ingen egen filterkrok), så vi kortsluter get_option() istället.
add_filter( 'pre_option_woocommerce_email_header_image', 'mbp_niptonline_email_header_image' );
function mbp_niptonline_email_header_image( $pre ) {
	return MBP_Niptonline_Email_State::$header_brand ? mbp_niptonline_email_logo() : $pre;
}

// Sidfot. Körs på prio 99 – efter Blocksy-child-temats egen footer-filter
// (prio 10) som annars ritar ut Mina Blodprover-loggan. email-footer.php
// skickar inte med $email, så is_branded() faller tillbaka på flaggan.
add_filter( 'woocommerce_email_footer_text', 'mbp_niptonline_email_footer_text', 99, 2 );
function mbp_niptonline_email_footer_text( $text, $email = null ) {
	if ( ! mbp_niptonline_email_is_branded( $email ) ) {
		return $text;
	}
	$logo = esc_url( mbp_niptonline_email_logo() );
	return '<p style="text-align:center;margin:0 0 8px 0;">'
		. '<img src="' . $logo . '" alt="niptonline.se" width="120" style="width:120px;max-width:120px;height:auto;display:block;margin:0 auto;" />'
		. '</p>'
		. '<p style="text-align:center;font-size:12px;color:#888;margin:0;">&copy; '
		. esc_html( gmdate( 'Y' ) ) . ' niptonline.se</p>';
}

// Placeholders + literala Mina Blodprover-omnämnanden i ämne, rubrik och
// tilläggstext. {store_email} fryses i WC_Email::__construct() (innan ordern
// finns) till info@minablodprover.se, så str-bytet nedan behövs.
add_filter( 'woocommerce_email_format_string', 'mbp_niptonline_email_format_string', 20, 2 );
function mbp_niptonline_email_format_string( $string, $email = null ) {
	if ( ! mbp_niptonline_email_is_branded( $email ) ) {
		return $string;
	}
	$string = str_replace(
		array( '{site_title}', '{site_address}', '{site_url}' ),
		array( 'niptonline.se', 'niptonline.se', 'niptonline.se' ),
		(string) $string
	);
	// Hela bloggnamnet ("Blodprov och privata hälsokontroller | Minablodprover")
	// kan redan ha ersatt {site_title} innan det här filtret – fånga det också.
	$blogname = get_bloginfo( 'name' );
	if ( $blogname ) {
		$string = str_ireplace( $blogname, 'niptonline.se', $string );
	}
	return str_ireplace(
		array(
			'info@minablodprover.se',
			'https://minablodprover.se',
			'http://minablodprover.se',
			'www.minablodprover.se',
			'minablodprover.se',
			'Mina Blodprover',
			'Mina blodprover',
			'Minablodprover',
		),
		array(
			'info@niptonline.se',
			'https://niptonline.se',
			'https://niptonline.se',
			'niptonline.se',
			'niptonline.se',
			'niptonline.se',
			'niptonline.se',
			'niptonline.se',
		),
		$string
	);
}

// Rena, varumärkta ämnesrader per mejltyp (oberoende av vad som sparats i
// WooCommerce e-postinställningar). $order kommer som 2:a argument.
add_filter( 'woocommerce_email_subject_customer_processing_order', 'mbp_niptonline_email_subject', 20, 2 );
add_filter( 'woocommerce_email_subject_customer_invoice',          'mbp_niptonline_email_subject', 20, 2 );
add_filter( 'woocommerce_email_subject_customer_completed_order',   'mbp_niptonline_email_subject', 20, 2 );
add_filter( 'woocommerce_email_subject_customer_on_hold_order',     'mbp_niptonline_email_subject', 20, 2 );
add_filter( 'woocommerce_email_subject_new_order',                  'mbp_niptonline_email_subject', 20, 2 );
add_filter( 'woocommerce_email_subject_cancelled_order',            'mbp_niptonline_email_subject', 20, 2 );
add_filter( 'woocommerce_email_subject_failed_order',               'mbp_niptonline_email_subject', 20, 2 );
add_filter( 'woocommerce_email_subject_customer_failed_order',      'mbp_niptonline_email_subject', 20, 2 );
add_filter( 'woocommerce_email_subject_customer_cancelled_order',   'mbp_niptonline_email_subject', 20, 2 );
// WooCommerce kör ALLTID filtret ..._customer_refunded_order (även för delvis återbetalning),
// så delvis/hel avgörs via $email->partial_refund (3:e argumentet).
add_filter( 'woocommerce_email_subject_customer_refunded_order',           'mbp_niptonline_email_subject', 20, 3 );
add_filter( 'woocommerce_email_subject_customer_partially_refunded_order', 'mbp_niptonline_email_subject', 20, 3 );
function mbp_niptonline_email_subject( $subject, $order = null, $email = null ) {
	if ( ! ( $order instanceof WC_Order ) || $order->get_meta( '_mbp_brand' ) !== 'niptonline' ) {
		return $subject;
	}
	$n  = $order->get_order_number();
	$id = current_filter();
	// Norska ordrar: norsk ämnesrad till kunden (mejl till personalen är kvar på svenska).
	if ( function_exists( 'mbp_mt_order_subject' ) ) {
		$no_subject = mbp_mt_order_subject( $order, $id, (string) $n, is_object( $email ) && ! empty( $email->partial_refund ) );
		if ( $no_subject !== null ) {
			return $no_subject;
		}
	}
	if ( strpos( $id, 'customer_failed_order' ) !== false ) {
		return sprintf( 'Betalningen gick inte igenom – order #%s', $n );
	}
	if ( strpos( $id, 'customer_cancelled_order' ) !== false ) {
		return sprintf( 'Din beställning avbröts – order #%s', $n );
	}
	if ( strpos( $id, 'new_order' ) !== false ) {
		return sprintf( '[niptonline.se] Ny order #%s', $n );
	}
	if ( strpos( $id, 'cancelled_order' ) !== false ) {
		return sprintf( '[niptonline.se] Order #%s avbruten', $n );
	}
	if ( strpos( $id, 'failed_order' ) !== false ) {
		return sprintf( '[niptonline.se] Order #%s – betalning misslyckades', $n );
	}
	// partially_refunded_order först – 'refunded_order' är en delsträng av båda.
	$np_partial = strpos( $id, 'partially_refunded_order' ) !== false
		|| ( is_object( $email ) && ! empty( $email->partial_refund ) );
	if ( $np_partial && strpos( $id, 'refunded_order' ) !== false ) {
		return sprintf( 'Delvis återbetalning – order #%s', $n );
	}
	if ( strpos( $id, 'refunded_order' ) !== false ) {
		return sprintf( 'Din återbetalning – order #%s', $n );
	}
	if ( strpos( $id, 'completed_order' ) !== false ) {
		return sprintf( 'Ditt provkit är på väg – order #%s', $n );
	}
	if ( strpos( $id, 'on_hold_order' ) !== false ) {
		return sprintf( 'Vi har tagit emot din beställning – order #%s', $n );
	}
	return sprintf( 'Din beställning hos niptonline.se (order #%s)', $n );
}

// Dold kopia (Bcc) av patientens återbetalningsmejl till info@niptonline.se, så att
// personalen ser exakt vad patienten fick. Bara niptonline-ordrar. Byt mottagare med
// define( 'MBP_NIPTONLINE_REFUND_BCC', 'adress' ); stäng av med define( …, '' ); i wp-config.php.
add_filter( 'woocommerce_email_headers', 'mbp_niptonline_refund_mail_bcc', 20, 4 );
function mbp_niptonline_refund_mail_bcc( $headers, $email_id = '', $order = null, $email = null ) {
	if ( ! in_array( $email_id, array( 'customer_refunded_order', 'customer_partially_refunded_order' ), true ) ) {
		return $headers;
	}
	if ( ! ( $order instanceof WC_Order ) || $order->get_meta( '_mbp_brand' ) !== 'niptonline' ) {
		return $headers;
	}
	$bcc = defined( 'MBP_NIPTONLINE_REFUND_BCC' ) ? (string) MBP_NIPTONLINE_REFUND_BCC : 'info@niptonline.se';
	if ( $bcc === '' || ! is_email( $bcc ) || stripos( (string) $headers, 'bcc:' ) !== false ) {
		return $headers;
	}
	return rtrim( (string) $headers, "\r\n" ) . "\r\nBcc: " . $bcc . "\r\n";
}

// Länken som loggan i huvudet pekar på.
add_filter( 'woocommerce_email_header_image_url', 'mbp_niptonline_email_header_image_url' );
function mbp_niptonline_email_header_image_url( $url ) {
	return MBP_Niptonline_Email_State::$header_brand ? 'https://niptonline.se' : $url;
}

/* ------------------------------------------------------------------ *
 *  Avsändare + SMTP-brevlåda (endast när wp-config-konstanterna finns)
 * ------------------------------------------------------------------ */

// Sätt From för niptonline-mejl. easy-wp-smtp tvingar visserligen om detta
// i sitt wp_mail_from-filter, men vi rättar det slutgiltigt i phpmailer_init.
add_filter( 'woocommerce_email_from_address', 'mbp_niptonline_email_from_address_filter', 5, 2 );
function mbp_niptonline_email_from_address_filter( $from, $email = null ) {
	if ( mbp_niptonline_email_is_branded( $email ) ) {
		MBP_Niptonline_Email_State::$sending_brand = true;
		if ( mbp_niptonline_smtp_configured() ) {
			return mbp_niptonline_email_from_address();
		}
	}
	return $from;
}

add_filter( 'woocommerce_email_from_name', 'mbp_niptonline_email_from_name_filter', 5, 2 );
function mbp_niptonline_email_from_name_filter( $name, $email = null ) {
	if ( mbp_niptonline_email_is_branded( $email ) && mbp_niptonline_smtp_configured() ) {
		return mbp_niptonline_email_from_name();
	}
	return $name;
}

// Sista ordet: kör efter easy-wp-smtp (prio 10) och peka om PHPMailer till
// niptonline.se:s egen brevlåda + rätt From/envelope för det här mejlet.
add_action( 'phpmailer_init', 'mbp_niptonline_phpmailer_init', 99 );
function mbp_niptonline_phpmailer_init( $phpmailer ) {
	if ( ! MBP_Niptonline_Email_State::$sending_brand ) {
		return;
	}
	// Engångsflagga – nollställ direkt så nästa mejl i samma request inte påverkas.
	MBP_Niptonline_Email_State::$sending_brand = false;

	if ( ! mbp_niptonline_smtp_configured() ) {
		return;
	}

	$from      = mbp_niptonline_email_from_address();
	$from_name = mbp_niptonline_email_from_name();
	$enc       = defined( 'MBP_NIPTONLINE_SMTP_ENCRYPTION' ) ? (string) MBP_NIPTONLINE_SMTP_ENCRYPTION : 'tls';

	$phpmailer->isSMTP();
	$phpmailer->Host       = (string) MBP_NIPTONLINE_SMTP_HOST;
	$phpmailer->Port       = defined( 'MBP_NIPTONLINE_SMTP_PORT' ) ? (int) MBP_NIPTONLINE_SMTP_PORT : 587;
	$phpmailer->SMTPAuth   = true;
	$phpmailer->Username   = (string) MBP_NIPTONLINE_SMTP_USER;
	$phpmailer->Password   = (string) MBP_NIPTONLINE_SMTP_PASS;
	$phpmailer->SMTPSecure = ( $enc === 'none' ) ? '' : $enc;
	$phpmailer->SMTPAutoTLS = ( $enc !== '' && $enc !== 'none' );

	// From + envelope-sender (Return-Path) så SPF/DKIM aligner mot niptonline.se.
	$phpmailer->From     = $from;
	$phpmailer->FromName = $from_name;
	$phpmailer->Sender   = $from;
}

// Skyddsnät: om ett niptonline-mejl av någon anledning aldrig nådde
// phpmailer_init, låt inte flaggan ligga kvar till nästa mejl.
add_action( 'woocommerce_email_sent', 'mbp_niptonline_email_reset_sending', 99 );
function mbp_niptonline_email_reset_sending( $return = null ) {
	MBP_Niptonline_Email_State::$sending_brand = false;
}

/* ------------------------------------------------------------------ *
 *  Portalens egenbyggda mejl utanför WC_Email-lagret:
 *  patientmejl (hälsodeklaration, processlänk, provtagningstid,
 *  "du har fått ett svar") OCH interna personal-aviseringar
 *  ("hälsodeklaration inkommen", "nytt patientmeddelande").
 * ------------------------------------------------------------------ */

/*
 * De här mejlen skickas med WC()->mailer()->send() direkt (inte via en
 * WC_Email-klass), så varken wc_get_template-, from_address- eller
 * subject-filtren ovan träffar dem, och wrap_message() ger alltid
 * butikens standardskal (Mina Blodprovers layout/färger – bara loggan
 * går att byta via option-filtret). För en niptonline-order bygger vi
 * därför ett helt eget skal (samma formspråk som
 * templates/emails/niptonline-order-email.php, design B) och sätter
 * $sending_brand så att phpmailer_init byter till info@niptonline.se:s
 * SMTP-brevlåda. För alla andra ordrar: exakt oförändrat beteende.
 */

/** En pill-knapp för portalens patientmejl. */
function mbp_portal_email_button_html( string $label, string $url, string $bg ): string {
	if ( $label === '' || $url === '' ) {
		return '';
	}
	$sans = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";
	return '<table role="presentation" border="0" cellpadding="0" cellspacing="0" style="margin:26px 0 6px;"><tr>'
		. '<td align="center" style="background:' . esc_attr( $bg ) . ';border-radius:999px;">'
		. '<a href="' . esc_url( $url ) . '" style="display:inline-block;padding:15px 32px;font-family:' . $sans . ';font-size:15px;font-weight:bold;color:#ffffff;text-decoration:none;">'
		. esc_html( $label ) . '</a></td></tr></table>';
}

/**
 * Självständigt, niptonline-brandat HTML-mejl för portalens korta
 * patientnotiser. $body_html är redan escapead <p>…</p>-block (+ ev. en
 * knapp från mbp_portal_email_button_html()).
 */
function mbp_niptonline_notice_email_html( string $heading, string $body_html, bool $no = false, ?string $footer_line = null ): string {
	// $footer_line: egen rad i sidfoten (t.ex. för avtalsmejl till kliniker). Utan den visas labbraden som förut.
	$lab_line = $footer_line !== null ? $footer_line : ( $no ? 'Analysert ved akkreditert laboratorium i Göteborg' : 'Analyserat i ackrediterat laboratorium i Göteborg' );
	$q_label  = $no ? 'Spørsmål?' : 'Frågor?';
	$contact  = $no && function_exists( 'mbp_mt_contact_email' ) ? mbp_mt_contact_email() : 'info@niptonline.se';
	$domain   = $no ? 'Niptonline.no' : 'Niptonline.se';
	$logo  = esc_url( mbp_niptonline_email_logo() );
	$serif = "Georgia, 'Times New Roman', serif";
	$sans  = "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif";
	$page  = '#f7e7e4';
	$card  = '#ffffff';
	$ink   = '#21243b';
	$muted = '#9c948b';

	ob_start();
	?>
<!DOCTYPE html>
<html lang="<?php echo $no ? 'nb' : 'sv'; ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="color-scheme" content="light"><title><?php echo esc_html( $heading ); ?></title></head>
<body style="margin:0;padding:0;background:<?php echo $page; ?>;">
<table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" style="background:<?php echo $page; ?>;"><tr>
<td align="center" style="padding:32px 12px;">
  <table role="presentation" width="600" border="0" cellpadding="0" cellspacing="0" style="width:600px;max-width:600px;">
    <tr><td style="padding:2px 6px 20px;">
      <img src="<?php echo $logo; ?>" alt="<?php echo esc_attr( $domain ); ?>" width="200" style="width:200px;max-width:200px;height:auto;display:block;border:0;outline:none;text-decoration:none;">
    </td></tr>
    <tr><td style="background:<?php echo $card; ?>;border-radius:22px;">
      <table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0">
        <tr><td style="padding:36px 34px 30px;">
          <p style="margin:0 0 16px;font-family:<?php echo $serif; ?>;font-weight:bold;font-size:24px;line-height:1.25;color:<?php echo $ink; ?>;"><?php echo esc_html( $heading ); ?></p>
          <div style="font-family:<?php echo $sans; ?>;font-size:15px;line-height:1.72;color:#5f584f;">
            <?php echo $body_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- anroparen escapear ?>
          </div>
        </td></tr>
        <tr><td style="padding:0 34px 32px;">
          <table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" style="border-top:1px solid #f0e4e1;"><tr>
            <td align="center" style="padding:22px 0 0;">
              <img src="<?php echo $logo; ?>" alt="<?php echo esc_attr( $domain ); ?>" width="150" style="width:150px;max-width:150px;height:auto;display:block;margin:0 auto 14px;border:0;outline:none;text-decoration:none;">
              <div style="font-family:<?php echo $sans; ?>;font-size:12px;line-height:1.75;color:<?php echo $muted; ?>;">
                <?php echo esc_html( $lab_line ); ?><br>
                <?php echo esc_html( $q_label ); ?> <a href="mailto:<?php echo esc_attr( $contact ); ?>" style="color:<?php echo $muted; ?>;text-decoration:underline;"><?php echo esc_html( $contact ); ?></a> &nbsp;&middot;&nbsp; &copy; <?php echo esc_html( gmdate( 'Y' ) ); ?> <?php echo esc_html( $domain ); ?>

              </div>
            </td>
          </tr></table>
        </td></tr>
      </table>
    </td></tr>
    <tr><td style="height:28px;line-height:28px;">&nbsp;</td></tr>
  </table>
</td></tr></table>
</body></html>
	<?php
	return (string) ob_get_clean();
}

/**
 * Skickar ett av portalens patientmejl med rätt varumärke.
 *
 * @param string $intro_html   Escapead <p>…</p>-ingress (visas före knappen).
 * @param string $btn_label    Knapptext (tom => ingen knapp).
 * @param string $btn_url      Knapp-URL.
 * @param string $outro_html   Escapead <p>…</p> efter knappen (valfritt).
 */
function mbp_portal_send_patient_mail(
	WC_Order $order,
	string $to_email,
	string $heading,
	string $intro_html,
	string $btn_label,
	string $btn_url,
	string $outro_html,
	string $subject_mbp,
	string $subject_nipt = '',
	string $key = '',
	array $tpl_vars = array()
): bool {
	// Ingen portalfunktion får mejla en Provitalia-patient – all kontakt går via Provitalia.
	if ( mbp_portal_is_provitalia_order( $order ) ) {
		return false;
	}

	// Norska ordrar: texten byts mot den norska mallen för $key (market-texts.php). Svenska ordrar och mejl utan nyckel är oförändrade.
	$is_no = false;
	if ( $key !== '' && function_exists( 'mbp_mt_mail' ) ) {
		$no_tpl = mbp_mt_mail( $order, $key, array_merge( $tpl_vars, array( 'first' => (string) $order->get_billing_first_name(), 'onum' => (string) $order->get_order_number(), 'link' => $btn_url ) ) );
		if ( $no_tpl ) {
			$is_no        = true;
			$heading      = $no_tpl['heading'];
			$intro_html   = $no_tpl['intro'];
			$btn_label    = $btn_url !== '' ? $no_tpl['btn'] : '';
			$outro_html   = $no_tpl['outro'];
			$subject_mbp  = $no_tpl['subject'];
			$subject_nipt = $no_tpl['subject'];
		}
	}

	$mailer  = WC()->mailer();
	$is_nipt = $order->get_meta( '_mbp_brand' ) === 'niptonline';

	$button = mbp_portal_email_button_html( $btn_label, $btn_url, $is_nipt ? '#b5677a' : '#1D8A98' );
	$body   = $intro_html . $button . $outro_html;

	if ( ! $is_nipt ) {
		$wrapped = $mailer->wrap_message( $heading, $body );
		return (bool) $mailer->send( $to_email, $subject_mbp, $wrapped, [ 'Content-Type: text/html; charset=UTF-8' ] );
	}

	MBP_Niptonline_Email_State::$header_brand  = true;
	MBP_Niptonline_Email_State::$sending_brand = true;
	try {
		$html    = mbp_niptonline_notice_email_html( $heading, $body, $is_no );
		$subject = $subject_nipt !== '' ? $subject_nipt : $subject_mbp;
		return (bool) $mailer->send( $to_email, $subject, $html, [ 'Content-Type: text/html; charset=UTF-8' ] );
	} finally {
		MBP_Niptonline_Email_State::$header_brand  = false;
		MBP_Niptonline_Email_State::$sending_brand = false;
	}
}

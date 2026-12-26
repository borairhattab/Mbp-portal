<?php
/**
 * niptonline.se – premium order-mejl ("Mjukt kort", design B).
 *
 * Ersätter WooCommerces standardmall för customer_processing_order,
 * customer_completed_order, customer_on_hold_order och customer_invoice
 * NÄR ordern är _mbp_brand = niptonline. Kopplas in via wc_get_template-
 * filtret i includes/niptonline-emails.php. Renderar hela mejlet självt –
 * ingen WC-header/-footer, ingen style_inline (allt är redan inline).
 *
 * Tillgängliga variabler (från wc_get_template): $order, $email,
 * $email_heading, $sent_to_admin, $plain_text, $additional_content.
 *
 * @var WC_Order  $order
 * @var WC_Email  $email
 */

defined( 'ABSPATH' ) || exit;

$id    = is_object( $email ) ? $email->id : 'customer_processing_order';
$first = $order->get_billing_first_name();
$onum  = $order->get_order_number();

// Norska ordrar (marknad NO): texterna kommer från market-texts.php. Svenska ordrar är oförändrade.
$is_no = function_exists( 'mbp_mt_is_no' ) && mbp_mt_is_no( $order );
$L     = function_exists( 'mbp_mt_order_labels' ) ? mbp_mt_order_labels( $is_no ) : array(
	'lang' => 'sv', 'payment' => 'Betalning', 'order_total' => 'Ordersumma', 'refunded' => 'Återbetalat', 'net_paid' => 'Betalt efter återbetalning',
	'total' => 'Totalt', 'order_number' => 'Ordernummer', 'important' => 'Viktigt:', 'see_clinics' => 'Eller se våra anslutna kliniker:',
	'lab' => 'Analyserat i ackrediterat laboratorium i Göteborg', 'questions' => 'Frågor?', 'domain' => 'niptonline.se',
	'map_label' => 'niptonline.se/har-finns-vi', 'contact' => 'info@niptonline.se',
);

$base    = function_exists( 'mbp_portal_get_patient_portal_base_url' )
	? mbp_portal_get_patient_portal_base_url( $order )
	: 'https://niptonline.se';
$map_url = untrailingslashit( $base ) . '/har-finns-vi/';

$logo_url = function_exists( 'mbp_niptonline_email_logo' )
	? mbp_niptonline_email_logo()
	: 'https://niptonline.se/wp-content/themes/niptonline/assets/images/niptonline-logo.png';

/* --- Färger (design B) --- */
$C = array(
	'page'   => '#f7e7e4',
	'card'   => '#ffffff',
	'ink'    => '#21243b',
	'body'   => '#5f584f',
	'muted'  => '#9c948b',
	'rose'   => '#b5677a',
	'roseDp' => '#9c5a6c',
	'rosePl' => '#f7dfe2',
	'panel'  => '#faf1ef',
	'line'   => '#ecdcd8',
);
$serif = "Georgia, 'Times New Roman', serif";
$sans  = "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif";

/* --- Byggstenar per mejltyp --- */
$STEP = array(
	'kit'   => array( 'Provkitet skickas hem', 'Skickas inom 24 timmar.' ),
	'link'  => array( 'Du får din processlänk', 'I ett separat mejl så snart kitet är på väg.' ),
	'hd'    => array( 'Fyll i hälsodeklarationen', 'Ett kort formulär på din personliga sida – tar några minuter.' ),
	'leave' => array( 'Lämna provet', 'På valfri klinik ur vår karta – drop-in eller tidsbokning.' ),
	'res'   => array( 'Svaret kommer digitalt', 'I din patientportal, oftast inom 6–10 arbetsdagar.' ),
);

$process_link = null;
// Norska ordrar får sin personliga länk redan vid orderbekräftelsen (planen 2026-12-20), svenska när kitet skickas.
$link_ids = $is_no ? array( 'customer_completed_order', 'customer_processing_order', 'customer_invoice' ) : array( 'customer_completed_order' );
if ( in_array( $id, $link_ids, true ) ) {
	if ( function_exists( 'mbp_portal_nipt_get_current_link' ) ) {
		$process_link = mbp_portal_nipt_get_current_link( $order );
	}
	if ( ! $process_link
		&& function_exists( 'mbp_portal_nipt_mint_token' )
		&& ! $order->get_meta( '_mbp_nipt_token_sent_at' ) ) {
		$tok          = mbp_portal_nipt_mint_token( $order );
		$process_link = untrailingslashit( $base ) . '/nipt-process/?token=' . $tok;
		// SMS med kortlänk samtidigt som mejlet (en gång per order; blockerar aldrig mejlet).
		if ( function_exists( 'mbp_nipt_send_kit_sms' ) ) {
			mbp_nipt_send_kit_sms( $order );
		}
		// Schemalägger läkarmeddelande + påminnelse-SMS (om påslagna i Inställningar -> Automatiska utskick).
		if ( function_exists( 'mbp_am_schedule_for_order' ) ) {
			mbp_am_schedule_for_order( $order );
		}
	}
}

// Återförsök-länk vid misslyckad/avbruten betalning: kassan för samma paket.
$retry_url = untrailingslashit( $base ) . '/kassa/';
if ( function_exists( 'mbp_portal_niptonline_package_map' ) ) {
	$vid_to_slug = array_flip( mbp_portal_niptonline_package_map() );
	foreach ( $order->get_items() as $it ) {
		$vid = method_exists( $it, 'get_variation_id' ) ? (int) $it->get_variation_id() : 0;
		if ( $vid && isset( $vid_to_slug[ $vid ] ) ) {
			$retry_url = untrailingslashit( $base ) . '/kassa/?paket=' . $vid_to_slug[ $vid ];
			break;
		}
	}
}

$cta_label = 'Se våra kliniker';
$cta_url   = $map_url;
$steps     = array( $STEP['kit'], $STEP['link'], $STEP['leave'], $STEP['res'] );
$show_sum  = true;
$notice    = '';
$is_refund = false; // sätts i switch för customer_(partially_)refunded_order

$is_admin = ( isset( $sent_to_admin ) && $sent_to_admin )
	|| in_array( $id, array( 'new_order', 'cancelled_order', 'failed_order' ), true );

if ( $is_admin ) {
	$admin_badge = array(
		'cancelled_order' => 'Order avbruten',
		'failed_order'    => 'Betalning misslyckades',
	);
	$badge = $admin_badge[ $id ] ?? 'Ny order';
	$h1    = 'Order #' . $onum;
	// Integritet: adminmejl innehåller bara ordernummer – inga kunduppgifter,
	// paket eller belopp. Allt annat öppnas i portalen via knappen.
	$intro     = 'NIPT-order via niptonline.se. Öppna ordern i portalen för detaljer.';
	$show_sum  = false;
	$steps     = array();
	$cta_label = 'Öppna ordern i portalen';
	$cta_url   = home_url( '/portal/?order=' . $order->get_id() );
} else {

switch ( $id ) {
	case 'customer_completed_order':
		$badge = 'Ditt provkit är på väg';
		$h1    = trim( 'Vi har skickat ditt provkit' . ( $first ? ', ' . $first : '' ) );
		$intro = 'Din remiss är utfärdad och provkitet är på väg hem till dig. '
			. ( $process_link
				? 'Här är din personliga sida – spara länken, du använder den genom hela undersökningen.'
				: 'Vi mejlar din personliga länk till undersökningen separat.' );
		$steps  = array( $STEP['hd'], $STEP['leave'], $STEP['res'] );
		$notice = 'Utan ifylld hälsodeklaration kan blodprovet inte analyseras. Fyll i den så snart du kan – det tar bara några minuter.';
		if ( $process_link ) {
			$cta_label = 'Till min NIPT-undersökning';
			$cta_url   = $process_link;
		}
		break;

	case 'customer_on_hold_order':
		$badge    = 'Beställning mottagen';
		$h1       = trim( 'Tack' . ( $first ? ', ' . $first : '' ) ) . '!';
		$intro    = 'Din betalning behandlas just nu. Så snart den är godkänd bekräftar vi din '
			. 'order och börjar förbereda ditt provkit – du behöver inte göra något mer just nu.';
		$steps    = array();
		$cta_label = '';
		break;

	case 'customer_failed_order':
	case 'customer_cancelled_order':
		$avbrot    = ( $id === 'customer_cancelled_order' );
		$badge     = $avbrot ? 'Beställningen avbröts' : 'Betalningen gick inte igenom';
		$h1        = trim( 'Hej' . ( $first ? ', ' . $first : '' ) ) . '!';
		$intro     = 'Din beställning på niptonline.se kunde inte slutföras – betalningen '
			. ( $avbrot ? 'avbröts' : 'gick inte igenom' )
			. '. Inga pengar har dragits. Du kan enkelt försöka igen med knappen nedan.';
		$steps     = array();
		$cta_label = 'Försök igen';
		$cta_url   = $retry_url;
		break;

	case 'customer_partially_refunded_order':
	case 'customer_refunded_order':
		// Återbetalning (hel eller delvis). Beloppet för DENNA återbetalning tas ur
		// $email->refund när WooCommerce skickar med den, annars summan återbetalt.
		// Återbetalningens anledning visas medvetet inte: den innehåller operatörens
		// namn (se mbp_portal_refund_order) och är intern.
		$is_refund   = true;
		$full_refund = ( 'customer_refunded_order' === $id );
		$this_refund = ( is_object( $email ) && isset( $email->refund ) && $email->refund instanceof WC_Order_Refund )
			? abs( (float) $email->refund->get_amount() )
			: (float) $order->get_total_refunded();
		$amt_txt = html_entity_decode(
			wp_strip_all_tags( wc_price( $this_refund, array( 'currency' => $order->get_currency() ) ) ),
			ENT_QUOTES,
			'UTF-8'
		);
		$badge = $full_refund ? 'Återbetalning' : 'Delvis återbetalning';
		$h1    = trim( 'Hej' . ( $first ? ', ' . $first : '' ) ) . '!';
		// Sista återbetalningen efter tidigare delbetalningar: säg "återstående", inte "hela".
		$order_total_txt = html_entity_decode(
			wp_strip_all_tags( wc_price( (float) $order->get_total(), array( 'currency' => $order->get_currency() ) ) ),
			ENT_QUOTES,
			'UTF-8'
		);
		if ( $full_refund && $this_refund < (float) $order->get_total() - 0.005 ) {
			$intro_head = 'Vi har återbetalat de återstående ' . $amt_txt . '. Hela din beställning (' . $order_total_txt . ') är nu återbetald. ';
		} elseif ( $full_refund ) {
			$intro_head = 'Vi har återbetalat hela din beställning, ' . $amt_txt . '. ';
		} else {
			$intro_head = 'Vi har återbetalat ' . $amt_txt . ' av din beställning. ';
		}
		$intro = $intro_head
			. 'Beloppet går tillbaka till det kort eller betalsätt du betalade med och syns vanligtvis '
			. 'på ditt konto inom 5–10 bankdagar. Har du frågor är du välkommen att kontakta oss på info@niptonline.se.';
		$steps     = array();
		$cta_label = '';
		break;

	default: // customer_processing_order, customer_invoice
		$badge = 'Orderbekräftelse';
		$h1    = trim( 'Tack' . ( $first ? ', ' . $first : '' ) ) . '!';
		$intro = 'Vi har tagit emot din beställning och förbereder ditt provkit. Så snart det '
			. 'skickats hem till dig får du ett nytt mejl med en länk där du följer hela '
			. 'undersökningen steg för steg.';
		break;
}

} // /is_admin else

// Norska ordrar: byt texterna mot de norska (kunde-mejl; mejl till personalen är kvar på svenska).
if ( $is_no && ! $is_admin && function_exists( 'mbp_mt_order_email' ) ) {
	$no_txt = mbp_mt_order_email( $id, array(
		'first'           => $first,
		'process_link'    => $process_link,
		'clinic'          => (int) $order->get_meta( '_mbp_clinic_id' ) > 0,
		'chosen'          => function_exists( 'mbp_no_chosen_clinic_text' ) ? mbp_no_chosen_clinic_text( $order ) : '',
		'booking_help'    => $order->get_meta( '_mbp_booking_help' ) === '1',
		'amt_txt'         => isset( $amt_txt ) ? $amt_txt : '',
		'order_total_txt' => isset( $order_total_txt ) ? $order_total_txt : '',
		'full_refund'     => ! empty( $full_refund ),
		'partial_rest'    => ! empty( $full_refund ) && isset( $this_refund ) && $this_refund < (float) $order->get_total() - 0.005,
	) );
	if ( is_array( $no_txt ) ) {
		$badge     = $no_txt['badge'];
		$h1        = $no_txt['h1'];
		$intro     = $no_txt['intro'];
		$steps     = $no_txt['steps'];
		$notice    = $no_txt['notice'];
		$cta_label = $no_txt['cta_label'];
		if ( $process_link && in_array( $id, array( 'customer_completed_order', 'customer_processing_order', 'customer_invoice' ), true ) ) {
			$cta_url = $process_link;
		}
	}
}

?><!DOCTYPE html>
<html lang="<?php echo esc_attr( $L['lang'] ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title><?php echo esc_html( $h1 ); ?></title>
<style>
  @media only screen and (max-width:600px){
    .np-pad{ padding:30px 22px 26px !important; }
    .np-footpad{ padding:0 22px 28px !important; }
    .np-h1{ font-size:24px !important; }
    .np-p{ font-size:16px !important; line-height:1.75 !important; }
    .np-sumcell{ font-size:15px !important; }
    .np-sumtot{ font-size:16px !important; }
    .np-steptitle{ font-size:15.5px !important; }
    .np-stepdesc{ font-size:14.5px !important; }
    .np-cta a{ font-size:16px !important; padding:15px 32px !important; }
    .np-foot{ font-size:12.5px !important; }
    .np-logo-top{ width:200px !important; }
  }
</style>
</head>
<body style="margin:0;padding:0;background:<?php echo $C['page']; ?>;">
<table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" style="background:<?php echo $C['page']; ?>;">
<tr>
<td align="center" style="padding:32px 12px;">

  <table role="presentation" width="600" border="0" cellpadding="0" cellspacing="0" style="width:600px;max-width:600px;">

    <!-- logga -->
    <tr><td style="padding:2px 6px 20px;">
      <img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( ucfirst( $L['domain'] ) ); ?>" width="220" class="np-logo-top" style="width:220px;max-width:220px;height:auto;display:block;border:0;outline:none;text-decoration:none;">
    </td></tr>

    <!-- kort -->
    <tr><td style="background:<?php echo $C['card']; ?>;border-radius:22px;">
      <table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0">
        <tr><td class="np-pad" style="padding:38px 34px 32px;">

          <!-- badge -->
          <table role="presentation" border="0" cellpadding="0" cellspacing="0"><tr>
            <td style="background:<?php echo $C['rosePl']; ?>;border-radius:999px;padding:6px 14px;font-family:<?php echo $sans; ?>;font-size:11px;font-weight:bold;letter-spacing:.09em;text-transform:uppercase;color:<?php echo $C['roseDp']; ?>;">
              <?php echo esc_html( $badge ); ?>
            </td>
          </tr></table>

          <!-- rubrik -->
          <p class="np-h1" style="margin:18px 0 14px;font-family:<?php echo $serif; ?>;font-weight:bold;font-size:25px;line-height:1.25;color:<?php echo $C['ink']; ?>;">
            <?php echo esc_html( $h1 ); ?>
          </p>

          <!-- ingress -->
          <p class="np-p" style="margin:0 0 20px;font-family:<?php echo $sans; ?>;font-size:15px;line-height:1.72;color:<?php echo $C['body']; ?>;">
            <?php echo esc_html( $intro ); ?>
          </p>

          <?php if ( $notice ) : ?>
          <table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" style="margin:0 0 22px;"><tr>
            <td style="background:<?php echo $C['rosePl']; ?>;border-left:4px solid <?php echo $C['rose']; ?>;border-radius:8px;padding:14px 16px;font-family:<?php echo $sans; ?>;font-size:13.5px;line-height:1.6;color:<?php echo $C['roseDp']; ?>;">
              <strong><?php echo esc_html( $L['important'] ); ?></strong> <?php echo esc_html( $notice ); ?>
            </td>
          </tr></table>
          <?php endif; ?>

          <?php if ( $show_sum ) : ?>
          <!-- ordersammanfattning -->
          <table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" style="background:<?php echo $C['panel']; ?>;border-radius:16px;margin:0 0 22px;">
            <tr><td style="padding:18px 22px;">
              <?php foreach ( $order->get_items() as $item ) : ?>
                <table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0"><tr>
                  <td class="np-sumcell" style="padding:6px 0;font-family:<?php echo $sans; ?>;font-size:14px;color:<?php echo $C['body']; ?>;">
                    <?php echo esc_html( $item->get_name() ); ?> &times;<?php echo (int) $item->get_quantity(); ?>
                  </td>
                  <td class="np-sumcell" align="right" style="padding:6px 0;font-family:<?php echo $sans; ?>;font-size:14px;color:<?php echo $C['ink']; ?>;white-space:nowrap;">
                    <?php echo wp_kses_post( $order->get_formatted_line_subtotal( $item ) ); ?>
                  </td>
                </tr></table>
              <?php endforeach; ?>
              <table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0"><tr>
                <td class="np-sumcell" style="padding:6px 0;font-family:<?php echo $sans; ?>;font-size:14px;color:<?php echo $C['body']; ?>;"><?php echo esc_html( $L['payment'] ); ?></td>
                <td class="np-sumcell" align="right" style="padding:6px 0;font-family:<?php echo $sans; ?>;font-size:14px;color:<?php echo $C['ink']; ?>;">
                  <?php
                  echo esc_html( $order->get_payment_method_title() );
                  $np_card = $order->get_payment_card_info();
                  if ( ! empty( $np_card['last4'] ) ) {
                      echo ' &ndash; ' . esc_html( $np_card['last4'] );
                  }
                  ?>
                </td>
              </tr></table>
              <?php if ( $is_refund ) :
                $np_cur       = array( 'currency' => $order->get_currency() );
                $np_refunded  = (float) $order->get_total_refunded();
                $np_net       = max( 0, (float) $order->get_total() - $np_refunded );
              ?>
              <table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" style="border-top:1px solid <?php echo $C['line']; ?>;margin-top:6px;"><tr>
                <td class="np-sumcell" style="padding:10px 0 2px;font-family:<?php echo $sans; ?>;font-size:14px;color:<?php echo $C['body']; ?>;"><?php echo esc_html( $L['order_total'] ); ?></td>
                <td class="np-sumcell" align="right" style="padding:10px 0 2px;font-family:<?php echo $sans; ?>;font-size:14px;color:<?php echo $C['ink']; ?>;white-space:nowrap;">
                  <?php // get_formatted_order_total() visar redan överstruket belopp när det finns återbetalningar – använd råsumman. ?>
                  <?php echo wp_kses_post( wc_price( (float) $order->get_total(), $np_cur ) ); ?>
                </td>
              </tr></table>
              <table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0"><tr>
                <td class="np-sumcell" style="padding:6px 0;font-family:<?php echo $sans; ?>;font-size:14px;color:<?php echo $C['roseDp']; ?>;"><?php echo esc_html( $L['refunded'] ); ?></td>
                <td class="np-sumcell" align="right" style="padding:6px 0;font-family:<?php echo $sans; ?>;font-size:14px;color:<?php echo $C['roseDp']; ?>;white-space:nowrap;">
                  &minus;<?php echo wp_kses_post( wc_price( $np_refunded, $np_cur ) ); ?>
                </td>
              </tr></table>
              <table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" style="border-top:1px solid <?php echo $C['line']; ?>;margin-top:6px;"><tr>
                <td class="np-sumtot" style="padding:12px 0 2px;font-family:<?php echo $sans; ?>;font-size:16px;font-weight:bold;color:<?php echo $C['ink']; ?>;"><?php echo esc_html( $L['net_paid'] ); ?></td>
                <td class="np-sumtot" align="right" style="padding:12px 0 2px;font-family:<?php echo $sans; ?>;font-size:16px;font-weight:bold;color:<?php echo $C['ink']; ?>;white-space:nowrap;">
                  <?php echo wp_kses_post( wc_price( $np_net, $np_cur ) ); ?>
                </td>
              </tr></table>
              <?php else : ?>
              <table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" style="border-top:1px solid <?php echo $C['line']; ?>;margin-top:6px;"><tr>
                <td class="np-sumtot" style="padding:12px 0 2px;font-family:<?php echo $sans; ?>;font-size:16px;font-weight:bold;color:<?php echo $C['ink']; ?>;"><?php echo esc_html( $L['total'] ); ?></td>
                <td class="np-sumtot" align="right" style="padding:12px 0 2px;font-family:<?php echo $sans; ?>;font-size:16px;font-weight:bold;color:<?php echo $C['ink']; ?>;white-space:nowrap;">
                  <?php echo wp_kses_post( $order->get_formatted_order_total() ); ?>
                </td>
              </tr></table>
              <?php endif; ?>
              <table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0"><tr>
                <td style="padding:6px 0 0;font-family:<?php echo $sans; ?>;font-size:12px;color:<?php echo $C['muted']; ?>;">
                  <?php echo esc_html( $L['order_number'] ); ?> <?php echo esc_html( $onum ); ?>
                </td>
              </tr></table>
            </td></tr>
          </table>
          <?php endif; ?>

          <?php if ( ! empty( $steps ) ) : ?>
          <!-- steg -->
          <?php foreach ( $steps as $i => $s ) : ?>
            <table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" style="margin:<?php echo $i === 0 ? '4px' : '14px'; ?> 0 0;"><tr>
              <td valign="top" width="40" style="width:40px;">
                <table role="presentation" border="0" cellpadding="0" cellspacing="0"><tr>
                  <td align="center" valign="middle" width="28" height="28" style="width:28px;height:28px;background:<?php echo $C['rose']; ?>;border-radius:999px;font-family:<?php echo $sans; ?>;font-size:13px;font-weight:bold;color:#ffffff;line-height:28px;">
                    <?php echo (int) $i + 1; ?>
                  </td>
                </tr></table>
              </td>
              <td valign="top" style="padding-left:6px;">
                <div class="np-steptitle" style="font-family:<?php echo $sans; ?>;font-size:14.5px;font-weight:bold;color:<?php echo $C['ink']; ?>;"><?php echo esc_html( $s[0] ); ?></div>
                <div class="np-stepdesc" style="font-family:<?php echo $sans; ?>;font-size:13.5px;line-height:1.55;color:#736c66;margin-top:3px;"><?php echo esc_html( $s[1] ); ?></div>
              </td>
            </tr></table>
          <?php endforeach; ?>
          <?php endif; ?>

          <?php if ( $cta_label ) : ?>
          <!-- knapp -->
          <table class="np-cta" role="presentation" border="0" cellpadding="0" cellspacing="0" style="margin:26px 0 4px;"><tr>
            <td align="center" style="background:<?php echo $C['rose']; ?>;border-radius:999px;">
              <a href="<?php echo esc_url( $cta_url ); ?>" style="display:inline-block;padding:15px 32px;font-family:<?php echo $sans; ?>;font-size:15px;font-weight:bold;color:#ffffff;text-decoration:none;">
                <?php echo esc_html( $cta_label ); ?>
              </a>
            </td>
          </tr></table>
          <?php if ( 'customer_completed_order' === $id && $process_link ) : ?>
          <p style="margin:14px 0 0;font-family:<?php echo $sans; ?>;font-size:13px;color:<?php echo $C['muted']; ?>;">
            <?php echo esc_html( $L['see_clinics'] ); ?> <a href="<?php echo esc_url( $map_url ); ?>" style="color:<?php echo $C['roseDp']; ?>;text-decoration:underline;"><?php echo esc_html( $L['map_label'] ); ?></a>
          </p>
          <?php endif; ?>
          <?php endif; ?>

        </td></tr>

        <!-- kortets sidfot -->
        <tr><td class="np-footpad" style="padding:0 34px 32px;">
          <table role="presentation" width="100%" border="0" cellpadding="0" cellspacing="0" style="border-top:1px solid #f0e4e1;"><tr>
            <td align="center" style="padding:22px 0 0;">
              <img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( ucfirst( $L['domain'] ) ); ?>" width="170" style="width:170px;max-width:170px;height:auto;display:block;margin:0 auto 14px;border:0;outline:none;text-decoration:none;">
              <div class="np-foot" style="font-family:<?php echo $sans; ?>;font-size:12px;line-height:1.75;color:<?php echo $C['muted']; ?>;">
                <?php echo esc_html( $L['lab'] ); ?><br>
                <?php echo esc_html( $L['questions'] ); ?> <a href="mailto:<?php echo esc_attr( $L['contact'] ); ?>" style="color:<?php echo $C['muted']; ?>;text-decoration:underline;"><?php echo esc_html( $L['contact'] ); ?></a> &nbsp;&middot;&nbsp; &copy; <?php echo esc_html( gmdate( 'Y' ) ); ?> <?php echo esc_html( ucfirst( $L['domain'] ) ); ?>

              </div>
            </td>
          </tr></table>
        </td></tr>

      </table>
    </td></tr>

    <tr><td style="height:28px;line-height:28px;">&nbsp;</td></tr>
  </table>

</td>
</tr>
</table>
</body>
</html>

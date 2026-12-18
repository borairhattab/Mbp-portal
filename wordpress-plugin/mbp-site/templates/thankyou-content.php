<?php
/**
 * Texten är ordagrant den som stått på /tack/.
 *
 * @var WC_Order|null $order
 */

defined( 'ABSPATH' ) || exit;

$email = $order ? $order->get_billing_email() : '';
?>
<div class="mbp-thanks">
	<span class="mbp-thanks__mark" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span>
	<h1>Tack för din beställning!</h1>
	<p class="mbp-lead">Din beställning är mottagen.</p>

	<section class="mbp-activate" aria-labelledby="mbp-activate-h">
		<h2 id="mbp-activate-h">Sista steget: verifiera din e-post</h2>
		<p><b>Viktigt:</b></p>
		<p><b>För att vi ska kunna skicka notiser när dina provsvar är klara behöver du logga in med BankID i Mina sidor och verifiera din e-postadress. Detta måste göras för att aktivera din remiss.</b></p>
	</section>

	<?php if ( $email ) : ?>
		<p><b>Vi har skickat orderbekräftelse till din angivna e-postadress:</b> <?php echo esc_html( $email ); ?></p>
	<?php endif; ?>

	<a class="mbp-btn mbp-btn--primary mbp-btn--block mbp-btn--lg" href="<?php echo esc_url( MBP_SITE_GIDDIR_URL ); ?>">Klicka här för att verifiera dig och aktivera ditt konto</a>

	<p class="mbp-small">Tips: Om du inte hittar verifieringsmailet, kontrollera skräppost och “Övrigt”.</p>
</div>

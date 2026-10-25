<?php
/**
 * Plugin Name: MBP – Tack-sida + vidare till Giddir
 * Description: Skickar kunden till en egen tack-sida efter genomförd order (även om checkout visar tack som notis). Tack-sidan visar info + knapp till Giddir.
 * Version: 1.0.0
 * Author: Minablodprover.se
 */

if (!defined('ABSPATH')) exit;

class MBP_Tack_Giddir {
  const THANK_PAGE_SLUG = 'tack';
  const GIDDIR_URL = 'https://minablodprover.giddir.com/';

  public function __construct() {
    // Om Woo försöker skicka till order-received, byt den till vår /tack/
    add_filter('woocommerce_get_checkout_order_received_url', [$this, 'override_order_received_url'], 10, 2);

    // Om betalflödet stannar kvar på checkout (notis/inline), tvinga till /tack/ när ordern är klar
    add_action('woocommerce_thankyou', [$this, 'force_redirect_to_thank_page'], 20, 1);

    // Shortcode för själva tack-sidan
    add_shortcode('mbp_thankyou_giddir', [$this, 'shortcode_thankyou']);
  }

  private function thank_url($order_id = 0, $order_key = '') {
    $url = home_url('/' . self::THANK_PAGE_SLUG . '/');

    // Skicka med order_id + key så vi kan visa e-post (utan att exponera känsligt)
    if ($order_id && $order_key) {
      $url = add_query_arg([
        'order_id' => absint($order_id),
        'key'      => sanitize_text_field($order_key),
      ], $url);
    }
    return $url;
  }

  public function override_order_received_url($url, $order) {
    if (!$order || !is_a($order, 'WC_Order')) return $url;

    // WooCommerce tömmer bara varukorgen automatiskt när kunden landar på
    // dess EGEN inbyggda "order-received"-sida (wc_maybe_empty_cart() känner
    // bara av just den). Eftersom vi byter ut redirect-URL:en helt mot vår
    // egen /tack/-sida hoppar kunden aldrig via den sidan, så varukorgen
    // tömdes aldrig. Töm den explicit här istället, i samma ögonblick som vi
    // vet att ordern är klar och bygger redirect-URL:en.
    if (function_exists('WC') && WC()->cart) {
      WC()->cart->empty_cart();
    }

    return $this->thank_url($order->get_id(), $order->get_order_key());
  }

  public function force_redirect_to_thank_page($order_id) {
    if (!$order_id) return;

    if (!function_exists('wc_get_order')) return;
    $order = wc_get_order($order_id);
    if (!$order) return;

    // Undvik loop om man refreshar
    if (get_transient('mbp_thank_redirect_' . $order_id)) return;
    set_transient('mbp_thank_redirect_' . $order_id, 1, 60 * 10); // 10 min

    $target = esc_url($this->thank_url($order_id, $order->get_order_key()));

    add_action('wp_footer', function() use ($target) {
      $slug = self::THANK_PAGE_SLUG;

      echo "<script>
        (function(){
          // Om vi redan är på /tack/ så gör inget
          if (window.location.pathname.indexOf('/{$slug}/') !== -1) return;
          // Liten delay så Woo hinner visa klart, sedan vidare
          setTimeout(function(){ window.location.href = '{$target}'; }, 300);
        })();
      </script>";
    }, 9999);
  }

  public function shortcode_thankyou() {
    $order_id = isset($_GET['order_id']) ? absint($_GET['order_id']) : 0;
    $key      = isset($_GET['key']) ? sanitize_text_field(wp_unslash($_GET['key'])) : '';

    $email = '';
    $order_total = '';
    $currency = 'SEK';
    $valid_order = false;

    if ($order_id && $key && function_exists('wc_get_order')) {
      $order = wc_get_order($order_id);
      if ($order && $order->get_order_key() === $key) {
        $valid_order = true;
        $email = $order->get_billing_email();
        $order_total = (float) $order->get_total();
        $currency = $order->get_currency() ? $order->get_currency() : 'SEK';
      }
    }

    $giddir = esc_url(self::GIDDIR_URL);

    ob_start(); ?>

      <?php if ($valid_order): ?>
        <script>
          window.dataLayer = window.dataLayer || [];
          window.dataLayer.push({
            event: "purchase",
            ecommerce: {
              transaction_id: "<?php echo esc_js((string) $order_id); ?>",
              value: <?php echo json_encode($order_total, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>,
              currency: "<?php echo esc_js($currency); ?>"
            }
          });
        </script>
      <?php endif; ?>

      <div style="max-width: 820px; margin: 0 auto; line-height: 1.7;">
        <h2 style="color:#1D8A98; margin-bottom: 10px;">Tack för din beställning!</h2>

        <p>Din beställning är mottagen.</p>

        <div style="padding:14px 16px; border-radius:16px; background:#F9F1EE; border:1px solid rgba(29,138,152,.20); margin: 18px 0;">
          <h3 style="color:#1D8A98; margin:0 0 8px 0; font-size:1.05em;">Sista steget: verifiera din e-post</h3>

          <p style="margin:0 0 8px 0; font-weight:600; color:#000;">
            Viktigt:
          </p>

          <p style="margin:0;">
            <strong>För att vi ska kunna skicka notiser när dina provsvar är klara behöver du logga in med BankID i Mina sidor
            och verifiera din e-postadress. Detta måste göras för att aktivera din remiss.</strong>
          </p>
        </div>

        <?php if (!empty($email)): ?>
          <p><strong>Vi har skickat orderbekräftelse till din angivna e-postadress:</strong> <?php echo esc_html($email); ?></p>
        <?php endif; ?>

        <p style="margin-top: 18px;">
          <a href="<?php echo $giddir; ?>"
             style="display:block;
       width:100%;
       text-align:center;
       padding:14px 20px;
       border-radius:9999px;
       background:#1D8A98;
       color:#fff;
       text-decoration:none;
       font-weight:600;">
            Klicka här för att verifiera dig och aktivera ditt konto
          </a>
        </p>

        <p style="font-size: 14px; opacity: .85; margin-top: 14px;">
          Tips: Om du inte hittar verifieringsmailet, kontrollera skräppost och “Övrigt”.
        </p>
      </div>
    <?php
    return ob_get_clean();
  }
}

new MBP_Tack_Giddir();
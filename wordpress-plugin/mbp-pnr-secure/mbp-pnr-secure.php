<?php
/**
 * Plugin Name: MBP – Krypterat personnummer (WooCommerce)
 * Description: Krypterar och maskar personnummer i kassan. Robust validering, fältnamns-fallback och alltid synliga Woo-notiser.
 * Version: 1.2.0
 * Author: Minablodprover.se
 */

if (!defined('ABSPATH')) exit;

class MBP_PNR_Secure_Fixed {
    const META_CIPHER = '_mbp_pnr_enc';
    const META_MASKED = '_mbp_pnr_masked';
    /** Kassafälten. WooCommerce sparar alla billing_-fält automatiskt, i klartext. */
    const PLAINTEXT_FIELDS = ['billing_personnummer', 'billing_personnummer_repeat'];

    public function __construct() {
        // Visa alltid Woo-notiser (om tema/Elementor gömmer dem)
        add_action('woocommerce_before_checkout_form', function () {
            if (function_exists('wc_print_notices')) wc_print_notices();
        }, 1);

        // Validering & sparande
        add_action('woocommerce_checkout_process', [$this, 'validate']);
        add_action('woocommerce_checkout_create_order', [$this, 'save_encrypted'], 10, 2);

        // Klartext får aldrig sparas, varken på ordern eller på kundprofilen.
        // Båda krokarna körs efter att WooCommerce lagt in fälten men före save().
        add_action('woocommerce_checkout_create_order', [$this, 'purge_order_plaintext'], 100);
        add_action('woocommerce_checkout_update_customer', [$this, 'purge_customer_plaintext'], 100);

        // Admin & e-post
        add_action('woocommerce_admin_order_data_after_billing_address', [$this, 'show_masked_in_admin']);
        add_filter('woocommerce_email_order_meta_fields', [$this, 'strip_from_emails'], 9999, 3);

        // Adminvarning om nyckel saknas
        add_action('admin_notices', [$this, 'admin_notice_key']);
    }

    /* ===================== Verktyg ===================== */

    private function get_key() {
        if (defined('MBP_PNR_KEY_B64')) {
            $raw = base64_decode(MBP_PNR_KEY_B64, true);
            if ($raw && strlen($raw) === 32) return $raw; // sodium key size
        }
        return null;
    }

    private function encrypt($plaintext) {
        $key = $this->get_key();
        if (!$key) return false;
        if (function_exists('sodium_crypto_secretbox')) {
            $nonce  = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $cipher = sodium_crypto_secretbox($plaintext, $nonce, $key);
            return base64_encode($nonce.$cipher);
        }
        // Fallback AES-256-GCM om sodium saknas
        if (function_exists('openssl_encrypt')) {
            $iv = random_bytes(12);
            $tag = '';
            $cipher = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
            if ($cipher === false) return false;
            return 'gcm:'.base64_encode($iv.$tag.$cipher);
        }
        return false;
    }

    private function decrypt($payload) {
        $key = $this->get_key();
        if (!$key || !is_string($payload)) return false;

        if (strpos($payload, 'gcm:') === 0) {
            $raw = base64_decode(substr($payload, 4), true);
            if ($raw === false || strlen($raw) < 29) return false;
            $iv  = substr($raw, 0, 12);
            $tag = substr($raw, 12, 16);
            $ct  = substr($raw, 28);
            return openssl_decrypt($ct, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        }

        if (function_exists('sodium_crypto_secretbox_open')) {
            $raw = base64_decode($payload, true);
            if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) return false;
            $nonce  = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $cipher = substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $plain  = sodium_crypto_secretbox_open($cipher, $nonce, $key);
            return $plain !== false ? $plain : false;
        }
        return false;
    }

    private function normalize12($pnr) {
        $digits = preg_replace('/\D+/', '', (string)$pnr);
        if (strlen($digits) === 10) {
            $yy = (int)substr($digits, 0, 2);
            $century = ($yy > (int)date('y')) ? '19' : '20';
            $digits = $century.$digits;
        }
        return $digits;
    }

    private function luhn_valid_10($yyMMddNNNN) {
        // Luhn på 10-siffriga delen (YYMMDDNNNN)
        if (!preg_match('/^\d{10}$/', $yyMMddNNNN)) return false;
        $sum = 0;
        for ($i=0; $i<10; $i++) {
            $d = (int)$yyMMddNNNN[$i];
            if ($i % 2 === 0) { $d *= 2; if ($d > 9) $d -= 9; }
            $sum += $d;
        }
        return $sum % 10 === 0;
    }

    private function mask($pnr12) {
        return substr($pnr12, 0, 8).'-****';
    }

    /**
     * Hämta PNR från POST med fallback till olika fältnamn.
     * Returnerar [pnr, pnr_repeat, foundAny]
     */
    private function get_posted_pnr_pair() {
        $candidatesA = ['billing_personnummer', 'personnummer', 'mbp_personnummer'];
        $candidatesB = ['billing_personnummer_repeat', 'personnummer_repeat', 'mbp_personnummer_repeat'];

        $a = ''; $b = ''; $found = false;

        foreach ($candidatesA as $name) {
            if (isset($_POST[$name])) { $a = (string)$_POST[$name]; $found = true; break; }
        }
        foreach ($candidatesB as $name) {
            if (isset($_POST[$name])) { $b = (string)$_POST[$name]; $found = true; break; }
        }

        // Rensa till siffror
        $a = preg_replace('/\D+/', '', $a);
        $b = preg_replace('/\D+/', '', $b);

        return [$a, $b, $found];
    }

    /* ===================== Woo: validering & sparande ===================== */

    public function validate() {
        list($pnrRaw, $pnr2Raw, $found) = $this->get_posted_pnr_pair();

        // Om fälten inte finns i formuläret: blockera inte checkout
        if (!$found) {
            error_log('[MBP_PNR] Inga PNR-fält i POST – validering hoppad (troligen annan kassa/namn).');
            return;
        }

        if ($pnrRaw === '' || $pnr2Raw === '') {
            wc_add_notice('Du måste fylla i personnummer i båda fälten.', 'error');
            return;
        }

        if ($pnrRaw !== $pnr2Raw) {
            wc_add_notice('Personnumren matchar inte.', 'error');
            return;
        }

        // Normalisera till 12 och kontrollera Luhn på 10-siffriga delen
        $pnr12 = $this->normalize12($pnrRaw);
        if (!preg_match('/^\d{12}$/', $pnr12) || !$this->luhn_valid_10(substr($pnr12, 2))) {
            wc_add_notice('Ogiltigt personnummer. Kontrollera formatet (ÅÅÅÅMMDDNNNN).', 'error');
            return;
        }

        // Lägg tillbaka normaliserat i POST (så save_encrypted använder korrekt värde)
        $_POST['mbp_personnummer_normalized'] = $pnr12;
    }

    public function save_encrypted($order, $data) {
        // Hämta normaliserat om det finns, annars försök igen från POST
        $pnr12 = $_POST['mbp_personnummer_normalized'] ?? null;
        if (!$pnr12) {
            list($a, , $found) = $this->get_posted_pnr_pair();
            if (!$found || $a === '') return; // inget att spara
            $pnr12 = $this->normalize12($a);
            if (!preg_match('/^\d{12}$/', $pnr12)) return;
        }

        $cipher = $this->encrypt($pnr12);
        if ($cipher === false) {
            wc_add_notice('Tekniskt fel vid säker lagring av personnummer. Kontakta support.', 'error');
            throw new Exception('MBP_PNR encryption failed');
        }

        $order->update_meta_data(self::META_CIPHER, $cipher);
        $order->update_meta_data(self::META_MASKED, $this->mask($pnr12));
        // Viktigt: inga klartext-PNR lämnas kvar i orderobjektet
    }

    /* ===================== Ingen klartext ===================== */

    public function purge_order_plaintext($order) {
        foreach (self::PLAINTEXT_FIELDS as $field) {
            $order->delete_meta_data('_' . $field);
        }
    }

    public function purge_customer_plaintext($customer) {
        foreach (self::PLAINTEXT_FIELDS as $field) {
            $customer->delete_meta_data($field);
            $customer->delete_meta_data('_' . $field);
        }
    }

    /* ===================== Admin & e-post ===================== */

    public function show_masked_in_admin($order) {
        $masked = $order->get_meta(self::META_MASKED);
        if ($masked) {
            echo '<p><strong>'.esc_html__('Personnummer', 'mbp-pnr').':</strong> '.esc_html($masked).'</p>';
            echo '<p><em>'.esc_html__('Fullständigt personnummer lagras krypterat och visas inte här.', 'mbp-pnr').'</em></p>';
        }
    }

    public function strip_from_emails($fields, $sent_to_admin, $order) {
        // Säkerställ att inga PN-fält skickas via e-post
        unset($fields['billing_personnummer']);
        unset($fields['billing_personnummer_repeat']);
        unset($fields['personnummer']);
        unset($fields['personnummer_repeat']);
        unset($fields['mbp_personnummer']);
        unset($fields['mbp_personnummer_repeat']);
        return $fields;
    }

    /* ===================== Adminnotis ===================== */

    public function admin_notice_key() {
        if (!current_user_can('manage_options')) return;
        if (!$this->get_key()) {
            echo '<div class="notice notice-error"><p><strong>MBP – Krypterat personnummer:</strong> Ingen giltig krypteringsnyckel hittades. Lägg till <code>define(\'MBP_PNR_KEY_B64\', \'...base64...\');</code> i <code>wp-config.php</code>.</p></div>';
        }
    }
}

add_action('plugins_loaded', function () {
    if (class_exists('WooCommerce')) new MBP_PNR_Secure_Fixed();
});

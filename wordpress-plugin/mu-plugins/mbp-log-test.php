<?php
/**
 * MBP – Checkout debug och kryptering (MU-plugin)
 * Körs alltid, även vid wc-ajax.
 */

// Minimal log vid varje sidladdning (hjälper oss se om MU laddas)
add_action('plugins_loaded', function(){
    error_log('MBP MU: plugins_loaded. AJAX? ' . (defined('DOING_AJAX') && DOING_AJAX ? 'ja' : 'nej') . ' | URI: ' . ($_SERVER['REQUEST_URI'] ?? 'n/a'));
}, 20);

// Logga när klassiska checkouten validerar (innan order skapas)
add_action('woocommerce_checkout_process', function(){
    error_log('MBP MU: woocommerce_checkout_process. Har POST? ' . (!empty($_POST) ? 'ja' : 'nej') . ' | billing_personnummer finns? ' . (isset($_POST['billing_personnummer']) ? 'ja' : 'nej'));
}, 1);

// Logga när ordern skapas (klassisk & kompatibel väg)
add_action('woocommerce_checkout_create_order', function($order, $data){
    error_log('MBP MU: create_order för order ' . $order->get_id() . '. billing_personnummer i POST? ' . (isset($_POST['billing_personnummer']) ? 'ja' : 'nej'));
}, 10, 2);

// Alternativa hooks (ibland olika beteende beroende på versioner/plugins)
add_action('woocommerce_checkout_order_created', function($order){
    error_log('MBP MU: checkout_order_created för order ' . $order->get_id());
}, 10, 1);

add_action('woocommerce_new_order', function($order_id){
    error_log('MBP MU: woocommerce_new_order order_id=' . $order_id);
}, 10, 1);
// === MBP: Kryptera & spara personnummer NÄR ordern är skapad (har ID) ===
add_action('woocommerce_checkout_order_created', function($order){
    // Hämta PNR ur POST (klassisk checkout) – finns enligt din logg
    $pnr_raw = isset($_POST['billing_personnummer']) ? sanitize_text_field($_POST['billing_personnummer']) : '';
    if ($pnr_raw === '') {
        error_log('MBP MU: inget PNR i POST vid checkout_order_created för order '.$order->get_id());
        return;
    }

    // Nyckel / libsodium
    if (!defined('MBP_PNR_KEY_B64') || !function_exists('sodium_crypto_secretbox')) {
        error_log('MBP MU: saknar nyckel/libsodium vid order '.$order->get_id());
        return;
    }
    $key = base64_decode(MBP_PNR_KEY_B64, true);
    if (!is_string($key) || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
        error_log('MBP MU: ogiltig nyckellängd vid order '.$order->get_id());
        return;
    }

    // Kryptera
    $nonce  = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $cipher = sodium_crypto_secretbox($pnr_raw, $nonce, $key);
    $packed = base64_encode($nonce . $cipher);

    // Spara till order-meta (HPOS-kompatibelt via orderobjektet)
    $order->update_meta_data('_mbp_pnr_enc', $packed);
    $order->delete_meta_data('_billing_personnummer'); // rensa ev. klartext
    $order->save(); // se till att meta skrivs till DB nu när ID finns

    error_log('MBP MU: _mbp_pnr_enc SPARAT vid checkout_order_created för order '.$order->get_id());
}, 20);

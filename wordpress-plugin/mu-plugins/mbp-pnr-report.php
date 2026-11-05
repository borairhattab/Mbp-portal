<?php
/*
Plugin Name: MBP Personnummer Rapporter
Description: Rapportsida som visar maskerade personnummer från WooCommerce-order + "Visa" (dekrypterar via AJAX med loggning) + "Radera personnummer".
Author: Minablodprover.se
*/

if (!defined('ABSPATH')) exit;

// Kör bara i admin och admin-ajax (inte på publik frontend)
if ( ! is_admin() && ! ( defined('DOING_AJAX') && DOING_AJAX ) ) {
    return;
}

/**
 * =========================================================
 * 0) Hjälpare: undvik "Cannot redeclare" om dubbla kopior råkar laddas
 * =========================================================
 */

if (!function_exists('mbp_pnr_key_bin')) {
    function mbp_pnr_key_bin() {
        if (!defined('MBP_PNR_KEY_B64')) return null;
        $key = base64_decode(MBP_PNR_KEY_B64, true);
        return (is_string($key)
            && function_exists('sodium_crypto_secretbox_open')
            && strlen($key) === SODIUM_CRYPTO_SECRETBOX_KEYBYTES) ? $key : null;
    }
}

if (!function_exists('mbp_current_actor_label')) {
    function mbp_current_actor_label() {
        $user = wp_get_current_user();
        $user_name = ($user && $user->exists()) ? $user->user_login : 'okänd';
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'okänd';
        return [$user_name, $ip];
    }
}

if (!function_exists('mbp_wc_log')) {
    function mbp_wc_log($message, $context = []) {
        if (function_exists('wc_get_logger')) {
            $logger = wc_get_logger();
            $logger->info($message, array_merge(['source' => 'mbp-access'], $context));
        }
        error_log('MBP: ' . $message);
    }
}

if (!function_exists('mbp_log_decrypt_access')) {
    function mbp_log_decrypt_access($order_id) {
        [$user_name, $ip] = mbp_current_actor_label();
        mbp_wc_log(sprintf('Dekryptering (VISNING) av "%s" (IP: %s) för order %d', $user_name, $ip, (int)$order_id));
    }
}

if (!function_exists('mbp_log_delete_access')) {
    function mbp_log_delete_access($order_id) {
        [$user_name, $ip] = mbp_current_actor_label();
        mbp_wc_log(sprintf('RADERING av PNR av "%s" (IP: %s) för order %d', $user_name, $ip, (int)$order_id));
    }
}

if (!function_exists('mbp_decrypt_pnr')) {
    function mbp_decrypt_pnr($packed, $order_id = 0, $log_access = false) {
        $key = mbp_pnr_key_bin();
        if (!$key) return '';

        $bin = base64_decode($packed, true);
        if (!$bin || strlen($bin) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) return '';

        $nonce  = substr($bin, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cipher = substr($bin, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        $plain = sodium_crypto_secretbox_open($cipher, $nonce, $key);
        if ($plain === false) return '';

        if ($log_access && $order_id) {
            mbp_log_decrypt_access($order_id);
        }

        return $plain;
    }
}

if (!function_exists('mbp_mask_pnr')) {
    function mbp_mask_pnr($plain) {
        if (!$plain) return '';
        return preg_replace('/^(\d{8})(-?)(\d{4})$/', '$1$2****', $plain);
    }
}

if (!function_exists('mbp_safe_customer_name')) {
    function mbp_safe_customer_name($order) {
        if (!is_object($order)) return '';
        if (method_exists($order, 'get_formatted_billing_full_name')) {
            return (string) $order->get_formatted_billing_full_name();
        }
        $fn = method_exists($order, 'get_billing_first_name') ? (string) $order->get_billing_first_name() : '';
        $ln = method_exists($order, 'get_billing_last_name') ? (string) $order->get_billing_last_name() : '';
        return trim($fn . ' ' . $ln);
    }
}

/**
 * =========================================================
 * 1) CSV-export – måste ske tidigt (innan någon HTML)
 * =========================================================
 */
add_action('admin_init', function () {
    if ( ! is_admin() ) return;

    $is_export = isset($_GET['page'], $_GET['mbp_export'])
        && $_GET['page'] === 'mbp-reports'
        && $_GET['mbp_export'] === 'csv';

    if ( ! $is_export ) return;
    if ( ! current_user_can('manage_woocommerce') ) wp_die('forbidden');

    if ( ! isset($_GET['_wpnonce']) || ! wp_verify_nonce($_GET['_wpnonce'], 'mbp_report') ) {
        wp_die('Ogiltig förfrågan');
    }

    $from    = isset($_GET['from'])    ? sanitize_text_field($_GET['from'])    : date('Y-m-d', strtotime('-30 days'));
    $to      = isset($_GET['to'])      ? sanitize_text_field($_GET['to'])      : date('Y-m-d');
    $q       = isset($_GET['q'])       ? sanitize_text_field($_GET['q'])       : '';
    $statusf = isset($_GET['statusf']) ? sanitize_text_field($_GET['statusf']) : 'all';

    if ( function_exists('ob_get_level') ) {
        while (ob_get_level() > 0) { @ob_end_clean(); }
    }
    @ini_set('zlib.output_compression', 'Off');

    nocache_headers();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=mbp-orders-'.$from.'_'.$to.'.csv');
    header('Pragma: no-cache');
    header('Expires: 0');

    mbp_reports_export_csv($from, $to, $q, $statusf);
    exit;
});

/**
 * Rapporterna gäller bara MBP. Niptonline-ordrar (_mbp_brand = niptonline)
 * delar WooCommerce men ska varken visas eller exporteras här: de är
 * graviditetsrelaterade och har egen integritetsprincip (adminmejlet
 * innehåller bara ordernummer). Samma gäller Provitalia-ordrar
 * (_mbp_brand = provitalia): partnerns patienter hanteras i portalens
 * egen flik. MBP-ordrar saknar _mbp_brand helt, därför "NOT EXISTS OR
 * NOT IN" – ett enkelt "!=" ger 0 träffar med HPOS.
 */
if (!function_exists('mbp_reports_exclude_niptonline_meta')) {
    function mbp_reports_exclude_niptonline_meta() {
        return [
            'relation' => 'OR',
            ['key' => '_mbp_brand', 'compare' => 'NOT EXISTS'],
            ['key' => '_mbp_brand', 'value' => ['niptonline', 'provitalia'], 'compare' => 'NOT IN'],
        ];
    }
}

/**
 * =========================================================
 * 2) Admin-meny
 * =========================================================
 */
add_action('admin_menu', function () {
    add_submenu_page(
        'woocommerce',
        'MBP Rapporter',
        'MBP Rapporter',
        'manage_woocommerce',
        'mbp-reports',
        'mbp_reports_render_page'
    );
});

/**
 * =========================================================
 * 3) AJAX: "Visa" (dekryptera på begäran + logga åtkomst)
 * =========================================================
 */
add_action('wp_ajax_mbp_get_pnr', function () {
    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error(['message' => 'forbidden'], 403);
    }

    $nonce = isset($_POST['_wpnonce']) ? sanitize_text_field($_POST['_wpnonce']) : '';
    if (!wp_verify_nonce($nonce, 'mbp_show_pnr')) {
        wp_send_json_error(['message' => 'bad_nonce'], 400);
    }

    $order_id = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
    if (!$order_id) {
        wp_send_json_error(['message' => 'bad_order'], 400);
    }

    $order = wc_get_order($order_id);
    if (!$order || is_a($order, 'WC_Order_Refund')) {
        wp_send_json_error(['message' => 'not_found'], 404);
    }

    $packed = $order->get_meta('_mbp_pnr_enc');
    if (!$packed) {
        wp_send_json_error(['message' => 'no_pnr'], 404);
    }

    $plain = mbp_decrypt_pnr($packed, $order_id, true);
    if (!$plain) {
        wp_send_json_error(['message' => 'decrypt_failed'], 500);
    }

    wp_send_json_success([
        'order_id' => $order_id,
        'pnr'      => $plain,
    ]);
});

/**
 * =========================================================
 * 4) AJAX: "Radera personnummer"
 * =========================================================
 */
add_action('wp_ajax_mbp_delete_pnr', function () {
    if (!current_user_can('manage_woocommerce')) {
        wp_send_json_error(['message' => 'forbidden'], 403);
    }

    $nonce = isset($_POST['_wpnonce']) ? sanitize_text_field($_POST['_wpnonce']) : '';
    if (!wp_verify_nonce($nonce, 'mbp_delete_pnr')) {
        wp_send_json_error(['message' => 'bad_nonce'], 400);
    }

    $order_id = isset($_POST['order_id']) ? absint($_POST['order_id']) : 0;
    if (!$order_id) {
        wp_send_json_error(['message' => 'bad_order'], 400);
    }

    $order = wc_get_order($order_id);
    if (!$order || is_a($order, 'WC_Order_Refund')) {
        wp_send_json_error(['message' => 'not_found'], 404);
    }

    $packed = $order->get_meta('_mbp_pnr_enc');
    if (!$packed) {
        wp_send_json_success(['order_id' => $order_id, 'deleted' => true, 'already' => true]);
    }

    $order->delete_meta_data('_mbp_pnr_enc');
    $order->save();

    mbp_log_delete_access($order_id);

    [$user_name, $ip] = mbp_current_actor_label();
    if (method_exists($order, 'add_order_note')) {
        $order->add_order_note(sprintf('MBP: Personnummer raderat av %s (IP: %s).', $user_name, $ip));
    }

    wp_send_json_success(['order_id' => $order_id, 'deleted' => true]);
});

/**
 * =========================================================
 * 5) Rapportsidan
 * =========================================================
 */
function mbp_reports_render_page() {
    if (!current_user_can('manage_woocommerce')) return;

    $from     = isset($_GET['from'])    ? sanitize_text_field($_GET['from'])    : date('Y-m-d', strtotime('-30 days'));
    $to       = isset($_GET['to'])      ? sanitize_text_field($_GET['to'])      : date('Y-m-d');
    $q        = isset($_GET['q'])       ? sanitize_text_field($_GET['q'])       : '';
    $statusf  = isset($_GET['statusf']) ? sanitize_text_field($_GET['statusf']) : 'all';
    $page     = isset($_GET['paged'])   ? max(1, intval($_GET['paged'])) : 1;
    $per_page = 20;

    $csv_url = wp_nonce_url(add_query_arg(['mbp_export'=>'csv']), 'mbp_report');

    echo '<div class="wrap"><h1>MBP Rapporter</h1>';

    echo '<form method="get" style="margin-bottom:15px;">';
    echo '<input type="hidden" name="page" value="mbp-reports">';
    echo 'Från: <input type="date" name="from" value="'.esc_attr($from).'"> ';
    echo 'Till: <input type="date" name="to" value="'.esc_attr($to).'"> ';
    echo 'Status: <select name="statusf">';
    echo '<option value="all" '.selected($statusf,'all',false).'>Alla</option>';
    foreach (wc_get_order_statuses() as $key=>$label) {
        echo '<option value="'.esc_attr($key).'" '.selected($statusf,$key,false).'>'.esc_html($label).'</option>';
    }
    echo '</select> ';
    echo 'Sök: <input type="text" name="q" value="'.esc_attr($q).'" placeholder="Namn, ordernummer..."> ';
    submit_button('Filtrera', 'secondary', '', false);
    echo ' ';
    echo '<a href="'.esc_url($csv_url).'" class="button button-primary">Exportera CSV (maskat)</a>';
    echo '</form>';

    $args = [
        'type'         => 'shop_order',
        'limit'        => $per_page,
        'paged'        => $page,
        'date_created' => $from.'...'.$to,
        'orderby'      => 'date',
        'order'        => 'DESC',
        'meta_query'   => mbp_reports_exclude_niptonline_meta(),
        'paginate'     => true,
    ];
    if ($statusf !== 'all') $args['status'] = $statusf;
    if ($q) $args['search'] = $q;

    $result = wc_get_orders($args);
    $orders = (is_object($result) && isset($result->orders)) ? $result->orders : (array)$result;
    $total_pages = (is_object($result) && isset($result->max_num_pages)) ? (int)$result->max_num_pages : 1;

    $ajax_nonce_show   = wp_create_nonce('mbp_show_pnr');
    $ajax_nonce_delete = wp_create_nonce('mbp_delete_pnr');

    echo '<style>
        .mbp-pnr-reveal { margin-top:8px; padding:10px; border-left:4px solid #46b450; background:#f6ffed; display:none; }
        .mbp-pnr-inline { font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace; }
        .mbp-btn { margin-right:6px; }
        .mbp-copy-msg { color:#2c7a2c; margin-left:8px; display:none; }
        .mbp-danger { border-color:#d63638 !important; color:#d63638 !important; }
        .mbp-danger:hover { background:#fff5f5 !important; }
        .mbp-giddir-tag { display:inline-block; padding:4px 8px; border-radius:999px; background:#eef7f7; color:#1D8A98; font-weight:600; }
    </style>';

    echo '<div id="mbp-pnr-reveal" class="mbp-pnr-reveal"></div>';

    echo '<table class="widefat fixed striped">';
    echo '<thead><tr>
            <th>Order</th>
            <th>Datum</th>
            <th>Kund</th>
            <th>E-post</th>
            <th>Telefon</th>
            <th>Produkter</th>
            <th>Personnummer</th>
            <th>Status</th>
          </tr></thead><tbody>';

    foreach ($orders as $order) {
        if (is_a($order, 'WC_Order_Refund')) continue;
        if (!is_object($order) || !method_exists($order, 'get_id')) continue;

        $order_id = (int)$order->get_id();

        $items = [];
        foreach ($order->get_items() as $item) {
            $items[] = $item->get_name() . ' × ' . $item->get_quantity();
        }

        $pnr_enc = $order->get_meta('_mbp_pnr_enc');

        $pnr_masked = '';
        if ($pnr_enc) {
            $plain_for_mask = mbp_decrypt_pnr($pnr_enc, $order_id, false);
            $pnr_masked = $plain_for_mask ? mbp_mask_pnr($plain_for_mask) : '';
        }

        $edit_url = method_exists($order, 'get_edit_order_url')
            ? $order->get_edit_order_url()
            : admin_url('post.php?post='.$order_id.'&action=edit');

        $date = ($order->get_date_created()) ? $order->get_date_created()->date_i18n('Y-m-d H:i') : '';

        echo '<tr id="mbp-row-'.$order_id.'">';
        echo '<td><a href="'.esc_url($edit_url).'">#'.$order_id.'</a></td>';
        echo '<td>'.esc_html($date).'</td>';
        echo '<td>'.esc_html(mbp_safe_customer_name($order)).'</td>';
        echo '<td>'.esc_html($order->get_billing_email()).'</td>';
        echo '<td>'.esc_html($order->get_billing_phone()).'</td>';
        echo '<td>'.esc_html(implode(', ', $items)).'</td>';

        echo '<td id="mbp-pnr-cell-'.$order_id.'">';
        if ($pnr_masked) {
            echo '<div><span class="mbp-pnr-inline" id="mbp-masked-'.$order_id.'">'.esc_html($pnr_masked).'</span></div>';
            echo '<div style="margin-top:6px;">';
            echo '<button type="button" class="button mbp-btn mbp-show-pnr" data-order-id="'.esc_attr($order_id).'">Visa</button>';
            echo '<button type="button" class="button mbp-btn mbp-copy-pnr" data-order-id="'.esc_attr($order_id).'" style="display:none;">Kopiera</button>';
            echo '<button type="button" class="button mbp-btn mbp-delete-pnr mbp-danger" data-order-id="'.esc_attr($order_id).'">Radera personnummer</button>';
            echo '<span class="mbp-copy-msg" id="mbp-copy-msg-'.$order_id.'">Kopierat</span>';
            echo '</div>';
        } else {
            // Om PNR redan är raderat (eller aldrig fanns): visa en neutral status
            echo '<span class="mbp-giddir-tag">Överförd till Giddir</span>';
        }
        echo '</td>';

        echo '<td>'.esc_html(wc_get_order_status_name($order->get_status())).'</td>';
        echo '</tr>';
    }

    echo '</tbody></table>';

    if ($total_pages > 1) {
        echo '<div class="tablenav"><div class="tablenav-pages">';
        echo paginate_links([
            'base' => add_query_arg('paged', '%#%'),
            'format' => '',
            'prev_text' => '&laquo;',
            'next_text' => '&raquo;',
            'total' => $total_pages,
            'current' => $page
        ]);
        echo '</div></div>';
    }

    ?>
    <script>
    (function(){
        const ajaxUrl = "<?php echo esc_js(admin_url('admin-ajax.php')); ?>";
        const nonceShow = "<?php echo esc_js($ajax_nonce_show); ?>";
        const nonceDelete = "<?php echo esc_js($ajax_nonce_delete); ?>";
        const revealBox = document.getElementById('mbp-pnr-reveal');

        const pnrCache = {};

        function showGreen(msg){
            revealBox.style.display = 'block';
            revealBox.innerHTML = msg;
        }

        async function postAjax(action, payload){
            const formData = new FormData();
            Object.keys(payload).forEach(k => formData.append(k, payload[k]));
            formData.append('action', action);

            const res = await fetch(ajaxUrl, { method:'POST', credentials:'same-origin', body: formData });
            return res.json();
        }

        async function copyToClipboard(text){
            try{
                await navigator.clipboard.writeText(text);
                return true;
            }catch(e){
                const ta = document.createElement('textarea');
                ta.value = text;
                document.body.appendChild(ta);
                ta.select();
                try { document.execCommand('copy'); } catch(e2){}
                document.body.removeChild(ta);
                return true;
            }
        }

        document.addEventListener('click', async function(e){
            const btnShow = e.target.closest('.mbp-show-pnr');
            const btnCopy = e.target.closest('.mbp-copy-pnr');
            const btnDelete = e.target.closest('.mbp-delete-pnr');

            // VISA
            if (btnShow) {
                e.preventDefault();
                const orderId = btnShow.getAttribute('data-order-id');

                if (pnrCache[orderId]) {
                    showGreen('<strong>Order #' + orderId + '</strong><br><span class="mbp-pnr-inline">' + pnrCache[orderId] + '</span>');
                    const copyBtn = document.querySelector('.mbp-copy-pnr[data-order-id="'+orderId+'"]');
                    if (copyBtn) copyBtn.style.display = 'inline-block';
                    return;
                }

                btnShow.disabled = true;
                btnShow.textContent = 'Hämtar...';

                try{
                    const json = await postAjax('mbp_get_pnr', {
                        '_wpnonce': nonceShow,
                        'order_id': orderId
                    });

                    if (!json || !json.success) {
                        const msg = (json && json.data && json.data.message) ? json.data.message : 'okänt fel';
                        alert('Kunde inte hämta personnummer: ' + msg);
                        return;
                    }

                    const pnr = json.data.pnr;
                    pnrCache[orderId] = pnr;

                    showGreen('<strong>Order #' + orderId + '</strong><br><span class="mbp-pnr-inline">' + pnr + '</span>');

                    const copyBtn = document.querySelector('.mbp-copy-pnr[data-order-id="'+orderId+'"]');
                    if (copyBtn) copyBtn.style.display = 'inline-block';

                } finally {
                    btnShow.disabled = false;
                    btnShow.textContent = 'Visa';
                }
            }

            // KOPIERA
            if (btnCopy) {
                e.preventDefault();
                const orderId = btnCopy.getAttribute('data-order-id');
                const pnr = pnrCache[orderId];
                if (!pnr) return;

                await copyToClipboard(pnr);
                const msgEl = document.getElementById('mbp-copy-msg-' + orderId);
                if (msgEl) {
                    msgEl.style.display = 'inline';
                    setTimeout(()=>{ msgEl.style.display='none'; }, 1200);
                }
            }

            // RADERA PNR
            if (btnDelete) {
                e.preventDefault();
                const orderId = btnDelete.getAttribute('data-order-id');

                const ok = confirm(
                    'Radera personnummer för order #' + orderId + '?\n\n' +
                    'Detta tar bort den krypterade personnummer-datan från WooCommerce.\n' +
                    'Åtgärden går inte att ångra.'
                );
                if (!ok) return;

                btnDelete.disabled = true;
                const oldText = btnDelete.textContent;
                btnDelete.textContent = 'Raderar...';

                try {
                    const json = await postAjax('mbp_delete_pnr', {
                        '_wpnonce': nonceDelete,
                        'order_id': orderId
                    });

                    if (!json || !json.success) {
                        const msg = (json && json.data && json.data.message) ? json.data.message : 'okänt fel';
                        alert('Kunde inte radera personnummer: ' + msg);
                        return;
                    }

                    delete pnrCache[orderId];

                    const cell = document.getElementById('mbp-pnr-cell-' + orderId);
                    if (cell) {
                        // ✅ NYTT: ersätt med text istället för tomt streck
                        cell.innerHTML = '<span class="mbp-giddir-tag">Överförd till Giddir (PNR raderat)</span>';
                    }

                    showGreen('<strong>Order #' + orderId + '</strong><br>Personnummer är raderat från WooCommerce.');

                } finally {
                    btnDelete.disabled = false;
                    btnDelete.textContent = oldText;
                }
            }
        });
    })();
    </script>
    <?php

    echo '</div>';
}

/**
 * =========================================================
 * 6) CSV export (maskat)
 * =========================================================
 */
function mbp_reports_export_csv($from, $to, $q = '', $statusf = 'all') {

    $args = [
        'type'         => 'shop_order',
        'limit'        => -1,
        'date_created' => $from.'...'.$to,
        'orderby'      => 'date',
        'order'        => 'DESC',
        'meta_query'   => mbp_reports_exclude_niptonline_meta(),
    ];
    if ($statusf !== 'all') $args['status'] = $statusf;
    if ($q) $args['search'] = $q;

    $orders = wc_get_orders($args);

    $out = fopen('php://output', 'w');

    fputcsv($out, [
        'OrderID',
        'Datum',
        'Kund',
        'E-post',
        'Telefon',
        'Produkter',
        'Personnummer (maskat)',
        'Status'
    ]);

    foreach ($orders as $order) {
        if (is_a($order, 'WC_Order_Refund')) continue;
        if (!is_object($order) || !method_exists($order, 'get_id')) continue;

        $items = [];
        foreach ($order->get_items() as $item) {
            $items[] = $item->get_name().' × '.$item->get_quantity();
        }

        $pnr_enc = $order->get_meta('_mbp_pnr_enc');
        $plain = $pnr_enc ? mbp_decrypt_pnr($pnr_enc, (int)$order->get_id(), false) : '';
        $masked = $plain ? mbp_mask_pnr($plain) : '';

        $date = $order->get_date_created() ? $order->get_date_created()->date_i18n('Y-m-d H:i') : '';

        fputcsv($out, [
            $order->get_id(),
            $date,
            mbp_safe_customer_name($order),
            $order->get_billing_email(),
            $order->get_billing_phone(),
            implode(', ', $items),
            $masked,
            wc_get_order_status_name($order->get_status())
        ]);
    }

    fclose($out);
}

/**
 * =========================================================
 * 7) Logg-arkivering (månatlig)
 * =========================================================
 */
add_action('mbp_monthly_log_archive', 'mbp_archive_old_access_logs');

if (!function_exists('mbp_archive_old_access_logs')) {
    function mbp_archive_old_access_logs() {
        $upload_dir = wp_upload_dir();
        $wc_log_dir = trailingslashit($upload_dir['basedir']) . 'wc-logs/';
        $archive_base = WP_CONTENT_DIR . '/mbp-logs-archive/';

        if (!file_exists($archive_base)) {
            wp_mkdir_p($archive_base);
        }

        $log_files = glob($wc_log_dir . 'mbp-access-*.log');
        if (!$log_files) return;

        foreach ($log_files as $file) {
            $basename = basename($file);

            if (preg_match('/mbp-access-(\d{4})-(\d{2})/', $basename, $m)) {
                $year  = $m[1];
                $month = $m[2];

                $target_dir = $archive_base . "{$year}/{$month}/";
                if (!file_exists($target_dir)) {
                    wp_mkdir_p($target_dir);
                }

                $target_path = $target_dir . $basename;

                if (@rename($file, $target_path)) {
                    @chmod($target_path, 0440);
                    error_log("MBP LOG: Arkiverade {$basename} till {$target_path}");
                }
            }
        }
    }
}

add_action('init', function () {
    if (!wp_next_scheduled('mbp_monthly_log_archive')) {
        wp_schedule_event(time(), 'monthly', 'mbp_monthly_log_archive');
    }
});

add_filter('cron_schedules', function ($schedules) {
    if (!isset($schedules['monthly'])) {
        $schedules['monthly'] = [
            'interval' => 30 * DAY_IN_SECONDS,
            'display'  => __('Once Monthly (MBP)')
        ];
    }
    return $schedules;
});

/**
 * =========================================================
 * 8) Adminsida för loggar
 * =========================================================
 */
add_action('admin_menu', function () {
    add_menu_page(
        'MBP Loggar',
        'MBP Loggar',
        'manage_woocommerce',
        'mbp-loggar',
        'mbp_render_log_admin_page',
        'dashicons-shield-alt',
        58
    );
});

if (!function_exists('mbp_render_log_admin_page')) {
    function mbp_render_log_admin_page() {
        if (!current_user_can('manage_woocommerce')) {
            wp_die(__('Du har inte behörighet att visa detta.', 'mbp'));
        }

        $upload_dir   = wp_upload_dir();
        $wc_log_dir   = trailingslashit($upload_dir['basedir']) . 'wc-logs/';
        $archive_dir  = WP_CONTENT_DIR . '/mbp-logs-archive/';
        $all_logs     = [];

        foreach (glob($wc_log_dir . 'mbp-access-*.log') ?: [] as $f) $all_logs[] = $f;
        foreach (glob($archive_dir . '*/*/mbp-access-*.log') ?: [] as $f) $all_logs[] = $f;

        echo '<div class="wrap"><h1>MBP Loggar</h1>';
        echo '<p>Endast administratörer har tillgång. Loggarna visar vem som klickat “Visa” och vem som raderat personnummer.</p>';

        if (empty($all_logs)) {
            echo '<p><em>Inga loggar hittades ännu.</em></p></div>';
            return;
        }

        echo '<table class="widefat striped" style="margin-top:1em;">';
        echo '<thead><tr>
                <th>Filnamn</th>
                <th>Datum</th>
                <th>Storlek</th>
                <th>Plats</th>
                <th>Antal VISNING</th>
                <th>Antal RADERING</th>
                <th>Åtgärder</th>
              </tr></thead><tbody>';

        foreach ($all_logs as $path) {
            $filename = basename($path);
            $mtime    = date('Y-m-d H:i', filemtime($path));
            $size     = size_format(filesize($path), 2);
            $relative = str_replace(ABSPATH, '', $path);

            $download_url = admin_url('admin-ajax.php?action=mbp_download_log&file=' . urlencode(base64_encode($relative)));

            $count_view = 0;
            $count_del  = 0;

            $handle = @fopen($path, 'r');
            if ($handle) {
                while (($line = fgets($handle)) !== false) {
                    if (stripos($line, 'Dekryptering (VISNING)') !== false) $count_view++;
                    if (stripos($line, 'RADERING av PNR') !== false) $count_del++;
                }
                fclose($handle);
            }

            echo '<tr>
                    <td><code>' . esc_html($filename) . '</code></td>
                    <td>' . esc_html($mtime) . '</td>
                    <td>' . esc_html($size) . '</td>
                    <td>' . esc_html(dirname($relative)) . '</td>
                    <td style="text-align:center;">' . intval($count_view) . '</td>
                    <td style="text-align:center;">' . intval($count_del) . '</td>
                    <td><a class="button" href="' . esc_url($download_url) . '">Ladda ner</a></td>
                  </tr>';
        }

        echo '</tbody></table></div>';
    }
}

add_action('wp_ajax_mbp_download_log', function () {
    if (!current_user_can('manage_woocommerce')) {
        wp_die(__('Otillåten åtkomst.', 'mbp'));
    }

    $rel = isset($_GET['file']) ? base64_decode($_GET['file']) : '';
    if (!$rel) wp_die('Ogiltig parameter');

    $path = ABSPATH . $rel;
    if (!file_exists($path) || !is_readable($path)) wp_die('Filen hittades inte.');

    if (strpos($path, 'mbp-access-') === false) {
        wp_die('Endast MBP-loggar får laddas ned.');
    }

    header('Content-Type: text/plain');
    header('Content-Disposition: attachment; filename="' . basename($path) . '"');
    readfile($path);
    exit;
});

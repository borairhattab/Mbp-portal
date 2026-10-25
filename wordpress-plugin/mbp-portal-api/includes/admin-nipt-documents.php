<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   NIPT-DOKUMENT – adminsida för att ladda upp generella PDF:er
   (provtagningsinstruktioner, info-broschyr osv) som visas för
   ALLA NIPT-patienter under "Dokument" på deras processida.

   Byggd med WordPress egna mediabibliotek (wp.media) – inget nytt
   uppladdningssystem. Dokumenten är inte order-specifika eller
   känsliga, så de sparas som en enkel lista i en wp_option och visas
   via publika URL:er, samma som vilken fil som helst i mediabiblioteket.
   ============================================================= */

define( 'MBP_NIPT_DOCUMENTS_OPTION', 'mbp_nipt_patient_documents' );

add_action( 'admin_menu', 'mbp_nipt_documents_register_menu' );
function mbp_nipt_documents_register_menu(): void {
    add_options_page(
        'NIPT-dokument',
        'NIPT-dokument',
        'manage_options',
        'mbp-nipt-documents',
        'mbp_nipt_documents_render_page'
    );
}

add_action( 'admin_enqueue_scripts', 'mbp_nipt_documents_enqueue_assets' );
function mbp_nipt_documents_enqueue_assets( string $hook ): void {
    if ( $hook !== 'settings_page_mbp-nipt-documents' ) return;
    wp_enqueue_media();
}

/**
 * Hämtar den sparade dokumentlistan i renat format: [{ id, label, url, filename }].
 * Poster vars fil har tagits bort ur mediabiblioteket filtreras bort tyst.
 */
function mbp_nipt_get_documents(): array {
    $raw = get_option( MBP_NIPT_DOCUMENTS_OPTION, [] );
    if ( ! is_array( $raw ) ) return [];

    $out = [];
    foreach ( $raw as $doc ) {
        $id  = (int) ( $doc['id'] ?? 0 );
        $url = $id ? wp_get_attachment_url( $id ) : false;
        if ( ! $id || ! $url ) continue;

        $out[] = [
            'id'       => $id,
            'label'    => (string) ( $doc['label'] ?? '' ) ?: basename( $url ),
            'url'      => $url,
            'filename' => basename( $url ),
        ];
    }
    return $out;
}

function mbp_nipt_documents_render_page(): void {
    if ( ! current_user_can( 'manage_options' ) ) return;

    if ( isset( $_POST['mbp_nipt_documents_nonce'] ) && wp_verify_nonce( $_POST['mbp_nipt_documents_nonce'], 'mbp_nipt_documents_save' ) ) {
        $labels = $_POST['doc_label'] ?? [];
        $ids    = $_POST['doc_id'] ?? [];
        $saved  = [];

        foreach ( $ids as $i => $id ) {
            $id = (int) $id;
            if ( ! $id ) continue;
            $label = sanitize_text_field( $labels[ $i ] ?? '' );
            $saved[] = [ 'id' => $id, 'label' => $label ];
        }

        update_option( MBP_NIPT_DOCUMENTS_OPTION, $saved );
        echo '<div class="notice notice-success is-dismissible"><p>Dokumenten är sparade.</p></div>';
    }

    $docs = mbp_nipt_get_documents();
    ?>
    <div class="wrap">
        <h1>NIPT-dokument</h1>
        <p>Dessa dokument visas för alla NIPT-patienter under rubriken "Dokument" på deras personliga processida. De är inte kopplade till en specifik order – ladda bara upp de PDF:er som är gemensamma för alla, t.ex. provtagningsinstruktioner eller en info-broschyr.</p>

        <form method="post">
            <?php wp_nonce_field( 'mbp_nipt_documents_save', 'mbp_nipt_documents_nonce' ); ?>

            <table class="widefat striped" style="max-width:820px;margin:16px 0;">
                <thead>
                    <tr>
                        <th style="width:40%;">Namn (visas för patienten)</th>
                        <th>Fil</th>
                        <th style="width:60px;"></th>
                    </tr>
                </thead>
                <tbody id="mbp-nipt-doc-rows">
                    <?php foreach ( $docs as $doc ) : ?>
                        <?php mbp_nipt_documents_render_row( $doc['id'], $doc['label'], $doc['filename'] ); ?>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <p><button type="button" class="button" id="mbp-nipt-doc-add">+ Lägg till dokument</button></p>
            <?php submit_button( 'Spara' ); ?>
        </form>
    </div>

    <template id="mbp-nipt-doc-row-template">
        <?php mbp_nipt_documents_render_row( 0, '', '' ); ?>
    </template>

    <script>
    (function () {
        function bindRow(row) {
            var pickBtn   = row.querySelector('.mbp-doc-pick');
            var removeBtn = row.querySelector('.mbp-doc-remove');
            var idInput   = row.querySelector('.mbp-doc-id');
            var nameSpan  = row.querySelector('.mbp-doc-filename');

            pickBtn.addEventListener('click', function () {
                var frame = wp.media({
                    title: 'Välj eller ladda upp en PDF',
                    library: { type: 'application/pdf' },
                    multiple: false,
                    button: { text: 'Använd den här filen' },
                });
                frame.on('select', function () {
                    var attachment = frame.state().get('selection').first().toJSON();
                    idInput.value = attachment.id;
                    nameSpan.textContent = attachment.filename || attachment.url;
                });
                frame.open();
            });

            removeBtn.addEventListener('click', function () {
                row.remove();
            });
        }

        document.querySelectorAll('#mbp-nipt-doc-rows tr').forEach(bindRow);

        document.getElementById('mbp-nipt-doc-add').addEventListener('click', function () {
            var template = document.getElementById('mbp-nipt-doc-row-template');
            var clone = template.content.cloneNode(true);
            var row = clone.querySelector('tr');
            document.getElementById('mbp-nipt-doc-rows').appendChild(clone);
            bindRow(row);
        });
    })();
    </script>
    <?php
}

function mbp_nipt_documents_render_row( int $id, string $label, string $filename ): void {
    ?>
    <tr>
        <td><input type="text" name="doc_label[]" value="<?php echo esc_attr( $label ); ?>" class="regular-text" placeholder="T.ex. Provtagningsinstruktioner"></td>
        <td>
            <input type="hidden" name="doc_id[]" class="mbp-doc-id" value="<?php echo esc_attr( $id ?: '' ); ?>">
            <span class="mbp-doc-filename"><?php echo $filename ? esc_html( $filename ) : '(ingen fil vald)'; ?></span>
            <button type="button" class="button mbp-doc-pick">Välj PDF</button>
        </td>
        <td><button type="button" class="button-link-delete mbp-doc-remove">Ta bort</button></td>
    </tr>
    <?php
}

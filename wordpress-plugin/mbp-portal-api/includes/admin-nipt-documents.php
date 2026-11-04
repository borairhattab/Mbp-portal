<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   NIPT-DOKUMENT – adminsida för generella PDF:er (provtagnings-
   instruktioner, info-broschyr osv) som visas för ALLA NIPT-patienter
   under "Viktiga dokument" på deras processida.

   REGEL: patienten får bara se niptonlines varumärke. En PDF som öppnas
   i webbläsaren visar domänen i adressfältet och domänens favicon i
   fliken, så filen MÅSTE ligga på niptonline.se. Dokumenten lagras därför
   som { label, url } (inte som bilage-ID i MBP:s mediabibliotek), och
   koden släpper bara igenom https-URL:er på niptonline.se – både vid
   sparande och vid visning. En URL på annan domän (t.ex. minablodprover.se)
   döljs för patienten och loggas i stället för att visas.

   Dokumenten är inte order-specifika eller känsliga, så de sparas som en
   enkel lista i en wp_option och visas via publika URL:er.
   ============================================================= */

define( 'MBP_NIPT_DOCUMENTS_OPTION', 'mbp_nipt_patient_documents' );
define( 'MBP_NIPT_DOCUMENT_HOSTS', [ 'niptonline.se', 'www.niptonline.se' ] );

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

/**
 * Sant om URL:en är en ren https-adress på niptonline.se (inga inloggnings-
 * uppgifter, ingen port). Enda kontrollen som avgör vad patienten får se.
 */
function mbp_nipt_document_url_is_allowed( string $url ): bool {
    $parts = wp_parse_url( $url );
    if ( ! is_array( $parts ) ) return false;
    if ( ( $parts['scheme'] ?? '' ) !== 'https' ) return false;
    if ( isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['port'] ) ) return false;
    return in_array( strtolower( $parts['host'] ?? '' ), MBP_NIPT_DOCUMENT_HOSTS, true );
}

/**
 * Kontrollerar att filen går att hämta och är en PDF. Returnerar felmeddelande
 * eller null om allt är OK.
 */
function mbp_nipt_document_check_reachable( string $url ): ?string {
    $res = wp_remote_head( $url, [ 'timeout' => 10, 'redirection' => 0 ] );
    if ( is_wp_error( $res ) ) return 'Kunde inte nå filen: ' . $res->get_error_message();
    $code = (int) wp_remote_retrieve_response_code( $res );
    if ( $code !== 200 ) return 'Filen svarade HTTP ' . $code . '.';
    $type = strtolower( (string) wp_remote_retrieve_header( $res, 'content-type' ) );
    if ( strpos( $type, 'application/pdf' ) === false ) return 'Filen är inte en PDF (' . ( $type ?: 'okänd typ' ) . ').';
    return null;
}

/**
 * Den sparade listan som den ligger i databasen: [{ label, url }]. Poster från
 * den gamla bilage-ID-designen (utan url) ingår inte.
 */
function mbp_nipt_get_documents_raw(): array {
    $raw = get_option( MBP_NIPT_DOCUMENTS_OPTION, [] );
    if ( ! is_array( $raw ) ) return [];

    $out = [];
    foreach ( $raw as $doc ) {
        if ( ! is_array( $doc ) ) continue;
        $out[] = [
            'label' => (string) ( $doc['label'] ?? '' ),
            'url'   => (string) ( $doc['url'] ?? '' ),
        ];
    }
    return $out;
}

/**
 * Dokumentlistan för patienten: [{ label, url, filename }]. Poster utan url eller
 * med URL utanför niptonline.se döljs och loggas (patienten ska aldrig se en
 * annan domän).
 */
function mbp_nipt_get_documents(): array {
    $out = [];
    foreach ( mbp_nipt_get_documents_raw() as $doc ) {
        if ( ! mbp_nipt_document_url_is_allowed( $doc['url'] ) ) {
            error_log( '[MBP] NIPT-dokument dolt för patient (URL måste vara https på niptonline.se): "' . $doc['label'] . '" ' . $doc['url'] );
            continue;
        }
        $filename = basename( (string) wp_parse_url( $doc['url'], PHP_URL_PATH ) );
        $out[] = [
            'label'    => $doc['label'] !== '' ? $doc['label'] : $filename,
            'url'      => $doc['url'],
            'filename' => $filename,
        ];
    }
    return $out;
}

function mbp_nipt_documents_render_page(): void {
    if ( ! current_user_can( 'manage_options' ) ) return;

    $rows   = mbp_nipt_get_documents_raw();
    $errors = [];

    if ( isset( $_POST['mbp_nipt_documents_nonce'] ) && wp_verify_nonce( $_POST['mbp_nipt_documents_nonce'], 'mbp_nipt_documents_save' ) ) {
        $labels = (array) ( $_POST['doc_label'] ?? [] );
        $urls   = (array) ( $_POST['doc_url'] ?? [] );
        $rows   = [];

        foreach ( $urls as $i => $url ) {
            $url   = trim( esc_url_raw( wp_unslash( (string) $url ) ) );
            $label = sanitize_text_field( wp_unslash( (string) ( $labels[ $i ] ?? '' ) ) );
            if ( $url === '' && $label === '' ) continue;
            $rows[] = [ 'label' => $label, 'url' => $url ];

            $name = $label !== '' ? '"' . $label . '"' : 'Rad ' . ( count( $rows ) );
            if ( $url === '' ) {
                $errors[] = $name . ': ange en URL.';
            } elseif ( ! mbp_nipt_document_url_is_allowed( $url ) ) {
                $errors[] = $name . ': filen måste ligga på niptonline.se (https). Patienten ska aldrig se en annan domän i adressfältet.';
            } elseif ( ( $problem = mbp_nipt_document_check_reachable( $url ) ) !== null ) {
                $errors[] = $name . ': ' . $problem;
            }
        }

        if ( $errors ) {
            echo '<div class="notice notice-error"><p><strong>Inget sparades.</strong></p><ul style="list-style:disc;margin-left:20px;">';
            foreach ( $errors as $e ) echo '<li>' . esc_html( $e ) . '</li>';
            echo '</ul></div>';
        } else {
            update_option( MBP_NIPT_DOCUMENTS_OPTION, $rows );
            echo '<div class="notice notice-success is-dismissible"><p>Dokumenten är sparade.</p></div>';
        }
    }
    ?>
    <div class="wrap">
        <h1>NIPT-dokument</h1>
        <p>Dessa dokument visas för alla NIPT-patienter under rubriken "Viktiga dokument och information" på deras personliga processida. De är inte kopplade till en specifik order – lägg bara in de PDF:er som är gemensamma för alla, t.ex. provtagningsinstruktioner eller en info-broschyr.</p>
        <p><strong>Filen måste ligga på niptonline.se</strong> (ladda upp den i niptonline.se:s mediabibliotek och klistra in adressen här). Länkar till andra domäner, t.ex. minablodprover.se, sparas inte och visas aldrig för patienten.</p>

        <form method="post">
            <?php wp_nonce_field( 'mbp_nipt_documents_save', 'mbp_nipt_documents_nonce' ); ?>

            <table class="widefat striped" style="max-width:980px;margin:16px 0;">
                <thead>
                    <tr>
                        <th style="width:30%;">Namn (visas för patienten)</th>
                        <th>URL till PDF (https://niptonline.se/…)</th>
                        <th style="width:60px;"></th>
                    </tr>
                </thead>
                <tbody id="mbp-nipt-doc-rows">
                    <?php foreach ( $rows as $row ) : ?>
                        <?php mbp_nipt_documents_render_row( $row['label'], $row['url'] ); ?>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <p><button type="button" class="button" id="mbp-nipt-doc-add">+ Lägg till dokument</button></p>
            <?php submit_button( 'Spara' ); ?>
        </form>
    </div>

    <template id="mbp-nipt-doc-row-template">
        <?php mbp_nipt_documents_render_row( '', '' ); ?>
    </template>

    <script>
    (function () {
        function bindRow(row) {
            row.querySelector('.mbp-doc-remove').addEventListener('click', function () {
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

function mbp_nipt_documents_render_row( string $label, string $url ): void {
    $blocked = $url !== '' && ! mbp_nipt_document_url_is_allowed( $url );
    ?>
    <tr>
        <td><input type="text" name="doc_label[]" value="<?php echo esc_attr( $label ); ?>" class="regular-text" placeholder="T.ex. Provtagningsinstruktioner"></td>
        <td>
            <input type="url" name="doc_url[]" value="<?php echo esc_attr( $url ); ?>" class="large-text" placeholder="https://niptonline.se/wp-content/uploads/…pdf">
            <?php if ( $blocked ) : ?>
                <p style="color:#b32d2e;margin:4px 0 0;">Visas inte för patienten – filen måste ligga på niptonline.se.</p>
            <?php endif; ?>
        </td>
        <td><button type="button" class="button-link-delete mbp-doc-remove">Ta bort</button></td>
    </tr>
    <?php
}

<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   PUBLIK PROVTAGNINGSTID – [mbp_provtagningstid]
   Läggs på en vanlig WordPress-sida (t.ex. /provtagningstid/).
   Token skickas som ?token=... av personal via
   POST /orders/{id}/sampling-time/send (se rest/sampling-time.php).
   Till skillnad från hälsodeklarationen är token INTE engångs –
   patienten kan öppna länken igen och ändra sitt svar tills den
   går ut. Samma fristående sidrendering (utan tema-header/footer)
   som shortcode-health-declaration.php.
   ============================================================= */

add_shortcode( 'mbp_provtagningstid', 'mbp_sampling_render_shortcode' );

function mbp_sampling_page_has_shortcode(): bool {
    global $post;
    return $post && has_shortcode( $post->post_content, 'mbp_provtagningstid' );
}

add_action( 'template_redirect', function () {
    global $post;
    if ( ! mbp_sampling_page_has_shortcode() ) return;

    nocache_headers();

    $content  = apply_filters( 'the_content', $post->post_content );
    $logo_url = plugins_url( 'assets/logo.png', MBP_PORTAL_DIR . 'mbp-portal-api.php' );
    ?><!DOCTYPE html>
    <html <?php language_attributes(); ?>>
    <head>
        <meta charset="<?php bloginfo( 'charset' ); ?>">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <title><?php echo esc_html( get_the_title( $post ) ); ?></title>
        <style>
            body { margin: 0; padding: 40px 16px 64px; background: #f7f9f9; }
            .mbp-hd-logo { display: block; margin: 0 auto 32px; max-width: 220px; width: 100%; height: auto; }
        </style>
    </head>
    <body>
        <img class="mbp-hd-logo" src="<?php echo esc_url( $logo_url ); ?>" alt="Mina Blodprover">
        <?php echo $content; ?>
    </body>
    </html>
    <?php
    exit;
} );

function mbp_sampling_render_shortcode( $atts ): string {
    static $assets_loaded = false;

    ob_start();
    ?>
    <div id="mbp-sampling-root" class="mbp-hd">
        <p class="mbp-hd-loading">Laddar…</p>
    </div>
    <?php

    if ( ! $assets_loaded ) {
        $assets_loaded = true;
        mbp_sampling_render_assets();
    }

    return ob_get_clean();
}

function mbp_sampling_render_assets(): void {
    $api_base = esc_js( home_url( '/wp-json/mbp/v1' ) );
    ?>
    <style>
        .mbp-hd { max-width: 480px; margin: 0 auto; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #1a2b32; }
        .mbp-hd h2 { font-size: 19px; font-weight: 700; margin: 0 0 10px; color: #113a41; text-align: center; }
        .mbp-hd p.lead { font-size: 13.5px; color: #445459; text-align: center; margin: 0 0 24px; line-height: 1.5; }
        .mbp-hd-loading, .mbp-hd-error, .mbp-hd-success { padding: 24px; text-align: center; font-size: 15px; }
        .mbp-hd-error { color: #a8322d; background: #fdecea; border-radius: 10px; }
        .mbp-hd-success { color: #1e6b45; background: #eaf7ef; border-radius: 10px; padding: 24px; }
        .mbp-hd-success button { margin-top: 14px; }
        .mbp-hd-field { margin-bottom: 16px; }
        .mbp-hd-field label { display: block; font-size: 13px; font-weight: 600; color: #3a4a50; margin-bottom: 6px; }
        .mbp-hd-field input { width: 100%; box-sizing: border-box; padding: 10px 12px; border-radius: 9px; border: 1.5px solid #d5e0e2; font-size: 14.5px; }
        .mbp-hd-submit { display: block; width: 100%; padding: 14px; border-radius: 10px; border: none; background: #1D8A98; color: #fff; font-size: 15.5px; font-weight: 700; cursor: pointer; margin-top: 8px; }
        .mbp-hd-submit:disabled { opacity: .6; cursor: default; }
        .mbp-hd-form-error { color: #a8322d; font-size: 13.5px; margin: 10px 0; }
        .mbp-hd-edit-btn { background: none; border: none; color: #1D8A98; font-weight: 700; font-size: 14px; cursor: pointer; text-decoration: underline; }
    </style>
    <script>
    (function () {
        const API = <?php echo wp_json_encode( $api_base ); ?>;

        function qs( name ) {
            return new URLSearchParams( window.location.search ).get( name );
        }

        function el( tag, attrs, children ) {
            const node = document.createElement( tag );
            Object.entries( attrs || {} ).forEach( ( [ k, v ] ) => {
                if ( k === 'class' ) node.className = v;
                else if ( k === 'text' ) node.textContent = v;
                else node.setAttribute( k, v );
            } );
            ( children || [] ).forEach( c => node.appendChild( c ) );
            return node;
        }

        function renderForm( root, token, prefill ) {
            const form = el( 'form', {} );
            form.appendChild( el( 'h2', { text: 'Ange tid för provtagning' } ) );
            form.appendChild( el( 'p', { class: 'lead', text: 'Fyll i datum och klockslag för när blodprovet togs.' } ) );

            const dateWrap = el( 'div', { class: 'mbp-hd-field' } );
            dateWrap.appendChild( el( 'label', { text: 'Datum' } ) );
            const dateInput = el( 'input', { type: 'date', required: 'required' } );
            if ( prefill && prefill.date ) dateInput.value = prefill.date;
            dateWrap.appendChild( dateInput );

            const timeWrap = el( 'div', { class: 'mbp-hd-field' } );
            timeWrap.appendChild( el( 'label', { text: 'Tid' } ) );
            const timeInput = el( 'input', { type: 'time', required: 'required' } );
            if ( prefill && prefill.time ) timeInput.value = prefill.time;
            timeWrap.appendChild( timeInput );

            form.appendChild( dateWrap );
            form.appendChild( timeWrap );

            const errorBox = el( 'div', { class: 'mbp-hd-form-error', style: 'display:none' } );
            form.appendChild( errorBox );

            const submitBtn = el( 'button', { type: 'submit', class: 'mbp-hd-submit', text: 'Skicka in' } );
            form.appendChild( submitBtn );

            form.addEventListener( 'submit', async ( e ) => {
                e.preventDefault();
                errorBox.style.display = 'none';
                submitBtn.disabled = true;
                submitBtn.textContent = 'Skickar…';

                try {
                    const res = await fetch( API + '/sampling-time/submit', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify( { token: token, date: dateInput.value, time: timeInput.value } ),
                    } );
                    const data = await res.json().catch( () => ( {} ) );

                    if ( ! res.ok ) {
                        errorBox.textContent = data.message || 'Något gick fel. Försök igen.';
                        errorBox.style.display = 'block';
                        submitBtn.disabled = false;
                        submitBtn.textContent = 'Skicka in';
                        return;
                    }

                    renderSuccess( root, token, { date: data.date, time: data.time } );
                } catch ( err ) {
                    errorBox.textContent = 'Kunde inte skicka in. Kontrollera din internetanslutning och försök igen.';
                    errorBox.style.display = 'block';
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Skicka in';
                }
            } );

            root.innerHTML = '';
            root.appendChild( form );
        }

        function renderSuccess( root, token, values ) {
            const box = el( 'div', { class: 'mbp-hd-success' } );
            box.appendChild( el( 'div', { text: 'Tack! Vi har registrerat provtagningstiden: ' + values.date + ' kl ' + values.time + '.' } ) );
            const editBtn = el( 'button', { type: 'button', class: 'mbp-hd-edit-btn', text: 'Ändra svaret' } );
            editBtn.addEventListener( 'click', () => renderForm( root, token, values ) );
            box.appendChild( editBtn );
            root.innerHTML = '';
            root.appendChild( box );
        }

        async function init() {
            const root = document.getElementById( 'mbp-sampling-root' );
            const token = qs( 'token' );

            if ( ! token ) {
                root.innerHTML = '';
                root.appendChild( el( 'div', { class: 'mbp-hd-error', text: 'Länken saknar en giltig kod. Kontakta oss för en ny länk.' } ) );
                return;
            }

            try {
                const res = await fetch( API + '/sampling-time/form?token=' + encodeURIComponent( token ) );
                const data = await res.json().catch( () => ( {} ) );

                if ( ! res.ok || ! data.valid ) {
                    root.innerHTML = '';
                    root.appendChild( el( 'div', { class: 'mbp-hd-error', text: data.message || 'Länken är ogiltig eller har gått ut. Kontakta oss för en ny länk.' } ) );
                    return;
                }

                renderForm( root, token, { date: data.date, time: data.time } );
            } catch ( err ) {
                root.innerHTML = '';
                root.appendChild( el( 'div', { class: 'mbp-hd-error', text: 'Kunde inte ladda sidan. Kontrollera din internetanslutning och försök igen.' } ) );
            }
        }

        if ( document.readyState === 'loading' ) {
            document.addEventListener( 'DOMContentLoaded', init );
        } else {
            init();
        }
    })();
    </script>
    <?php
}

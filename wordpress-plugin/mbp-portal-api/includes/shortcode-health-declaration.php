<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   PUBLIK HÄLSODEKLARATION – [mbp_halsodeklaration]
   Läggs på en vanlig WordPress-sida (t.ex. /halsodeklaration/).
   Token skickas som ?token=... av personal via
   POST /orders/{id}/health-declaration/send (se rest/health-declaration.php).
   Ren PHP/JS, inget byggsteg – samma konvention som
   design_handoff_orderportal/shortcode/mbp_analyser_shortcode.php.
   ============================================================= */

add_shortcode( 'mbp_halsodeklaration', 'mbp_hd_render_shortcode' );

function mbp_hd_page_has_shortcode(): bool {
    global $post;
    return $post && has_shortcode( $post->post_content, 'mbp_halsodeklaration' );
}

// Sidan renderas helt fristående (utan temats header/footer/meny) – bara
// logga + formulär. Ingen cache, ingen sökmotorindexering av en sida som
// läser känsliga URL-tokens.
add_action( 'template_redirect', function () {
    global $post;
    if ( ! mbp_hd_page_has_shortcode() ) return;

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

function mbp_hd_render_shortcode( $atts ): string {
    static $assets_loaded = false;

    ob_start();
    ?>
    <div id="mbp-hd-root" class="mbp-hd">
        <p class="mbp-hd-loading">Laddar formulär…</p>
    </div>
    <?php

    if ( ! $assets_loaded ) {
        $assets_loaded = true;
        mbp_hd_render_assets();
    }

    return ob_get_clean();
}

function mbp_hd_render_assets(): void {
    $api_base = esc_js( home_url( '/wp-json/mbp/v1' ) );
    ?>
    <style>
        .mbp-hd { max-width: 640px; margin: 0 auto; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #1a2b32; }
        .mbp-hd h2 { font-size: 19px; font-weight: 700; margin: 32px 0 16px; color: #113a41; border-bottom: 2px solid #e3eef0; padding-bottom: 8px; }
        .mbp-hd h2:first-of-type { margin-top: 8px; }
        .mbp-hd-loading, .mbp-hd-error, .mbp-hd-success { padding: 24px; text-align: center; font-size: 15px; }
        .mbp-hd-error { color: #a8322d; background: #fdecea; border-radius: 10px; }
        .mbp-hd-success { color: #1e6b45; background: #eaf7ef; border-radius: 10px; }
        .mbp-hd-notice { display: flex; gap: 10px; padding: 14px 16px; border-radius: 10px; background: #eef6f8; border: 1px solid #cfe6ea; font-size: 13.5px; line-height: 1.5; margin-bottom: 20px; }
        .mbp-hd-field { margin-bottom: 16px; }
        .mbp-hd-field label { display: block; font-size: 13px; font-weight: 600; color: #3a4a50; margin-bottom: 6px; }
        .mbp-hd-field input[type=text], .mbp-hd-field input[type=tel], .mbp-hd-field input[type=email],
        .mbp-hd-field input[type=date], .mbp-hd-field input[type=number], .mbp-hd-field select {
            width: 100%; box-sizing: border-box; padding: 10px 12px; border-radius: 9px; border: 1.5px solid #d5e0e2; font-size: 14.5px;
        }
        .mbp-hd-field input:disabled { background: #f3f6f6; color: #7a8a90; }
        .mbp-hd-row { display: flex; gap: 14px; flex-wrap: wrap; }
        .mbp-hd-row .mbp-hd-field { flex: 1; min-width: 160px; }
        .mbp-hd-choice-group { display: flex; gap: 8px; flex-wrap: wrap; }
        .mbp-hd-choice { padding: 9px 16px; border-radius: 9px; border: 1.5px solid #d5e0e2; background: #fff; cursor: pointer; font-size: 14px; font-weight: 600; color: #445459; }
        .mbp-hd-choice.selected { border-color: #1D8A98; background: #e6f3f4; color: #10606a; }
        .mbp-hd-warning { margin-top: 10px; padding: 10px 12px; border-radius: 9px; background: #fff4e5; border: 1px solid #f0d9a8; color: #8a5a00; font-size: 13px; line-height: 1.5; }
        .mbp-hd-followup { margin-top: 10px; }
        .mbp-hd-followup-label { font-size: 12.5px; font-weight: 600; color: #3a4a50; margin-bottom: 6px; }
        .mbp-hd-info { margin-top: 8px; }
        .mbp-hd-info textarea { width: 100%; box-sizing: border-box; padding: 10px 12px; border-radius: 9px; border: 1.5px solid #d5e0e2; font-size: 14px; font-family: inherit; resize: vertical; }
        .mbp-hd-consent { display: flex; gap: 10px; align-items: flex-start; padding: 16px; border-radius: 10px; background: #f7f9f9; margin: 28px 0 20px; font-size: 13.5px; line-height: 1.5; }
        .mbp-hd-consent input { margin-top: 3px; }
        .mbp-hd-submit { display: block; width: 100%; padding: 14px; border-radius: 10px; border: none; background: #1D8A98; color: #fff; font-size: 15.5px; font-weight: 700; cursor: pointer; }
        .mbp-hd-submit:disabled { opacity: .6; cursor: default; }
        .mbp-hd-form-error { color: #a8322d; font-size: 13.5px; margin: 10px 0; }
    </style>
    <script>
    (function () {
        const API = <?php echo wp_json_encode( $api_base ); ?>;
        const YESNO = [ [ 'ja', 'Ja' ], [ 'nej', 'Nej' ], [ 'vet_ej', 'Vet ej' ] ];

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

        function renderChoiceGroup( container, options, currentValueHolder, onPick ) {
            const group = el( 'div', { class: 'mbp-hd-choice-group' } );
            options.forEach( ( opt ) => {
                const value = Array.isArray( opt ) ? opt[ 0 ] : opt;
                const label = Array.isArray( opt ) ? opt[ 1 ] : opt;
                const btn = el( 'button', { type: 'button', class: 'mbp-hd-choice', text: label } );
                btn.addEventListener( 'click', () => {
                    currentValueHolder.value = value;
                    group.querySelectorAll( '.mbp-hd-choice' ).forEach( b => b.classList.remove( 'selected' ) );
                    btn.classList.add( 'selected' );
                    if ( onPick ) onPick( value );
                } );
                group.appendChild( btn );
            } );
            container.appendChild( group );
            return group;
        }

        /* Graviditetslängd idag utifrån beräknat förlossningsdatum (ÅÅÅÅ-MM-DD).
           Ren datumaritmetik i UTC (inga sommartidsfel): ga = 280 - (datum - idag) dagar. "Idag" enligt svensk tid, som servern.
           MÅSTE hållas lika servern (mbp_hd_ga_from_edd i hd-schema.php) och de andra två formulären. */
        function hdGaFromEdd( edd ) {
            const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec( edd || '' );
            if ( ! m ) return null;
            const eddUtc = Date.UTC( +m[ 1 ], +m[ 2 ] - 1, +m[ 3 ] );
            const chk = new Date( eddUtc );
            if ( chk.getUTCFullYear() !== +m[ 1 ] || chk.getUTCMonth() !== +m[ 2 ] - 1 || chk.getUTCDate() !== +m[ 3 ] ) return null; // t.ex. 31 februari
            const t = new Intl.DateTimeFormat( 'en-CA', { timeZone: 'Europe/Stockholm', year: 'numeric', month: '2-digit', day: '2-digit' } ).format( new Date() ).split( '-' );
            const todayUtc = Date.UTC( +t[ 0 ], +t[ 1 ] - 1, +t[ 2 ] );
            const ga = 280 - Math.round( ( eddUtc - todayUtc ) / 86400000 );
            const weeks = Math.floor( ga / 7 );
            return { days: ga, weeks: weeks, d: ga - weeks * 7, utc: eddUtc };
        }

        /* Varning när patienten bekräftar en vecka före 10+0 (dag 70). Tidigaste provdag = förlossningsdatum minus 210 dagar (= 10+0).
           Inga beroenden av sidans CSS. "Jag har förstått" släpper igenom bekräftelsen, "Avbryt" tar bort valet. */
        function hdEarlyWarning( ga, onOk, onCancel ) {
            const d = new Date( ga.utc - 210 * 86400000 );
            const p2 = ( n ) => String( n ).padStart( 2, '0' );
            const earliest = p2( d.getUTCDate() ) + '-' + p2( d.getUTCMonth() + 1 ) + '-' + p2( d.getUTCFullYear() % 100 );
            const prevFocus = document.activeElement;
            const overlay = el( 'div', { role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'hd-early-title', style: 'position:fixed;inset:0;z-index:99999;background:rgba(20,30,35,.5);display:flex;align-items:center;justify-content:center;padding:16px' } );
            const dlg = el( 'div', { style: 'background:#fff;color:#1a2b32;border-radius:14px;max-width:420px;width:100%;padding:22px 22px 18px;box-shadow:0 20px 60px rgba(0,0,0,.3);font-size:15px;line-height:1.55' } );
            dlg.appendChild( el( 'div', { id: 'hd-early-title', style: 'font-size:17px;font-weight:700;margin-bottom:8px', text: 'Du är inte i vecka 10+0 än' } ) );
            dlg.appendChild( el( 'div', { text: 'Du kan inte ta ditt prov innan du är i vecka 10+0. Det blir tidigast ' + earliest + '.' } ) );
            const row = el( 'div', { style: 'display:flex;gap:10px;flex-wrap:wrap;margin-top:18px' } );
            const ok = el( 'button', { type: 'button', text: 'Jag har förstått', style: 'flex:1 1 auto;min-height:46px;padding:10px 18px;border:0;border-radius:10px;background:var(--nipt-primary,#1D8A98);color:#fff;font-size:15px;font-weight:700;cursor:pointer' } );
            const cancel = el( 'button', { type: 'button', text: 'Avbryt', style: 'flex:1 1 auto;min-height:46px;padding:10px 18px;border:1.5px solid #cfd9dc;border-radius:10px;background:#fff;color:#445459;font-size:15px;font-weight:600;cursor:pointer' } );
            row.appendChild( ok ); row.appendChild( cancel ); dlg.appendChild( row ); overlay.appendChild( dlg );
            function close( accepted ) {
                document.removeEventListener( 'keydown', onKey, true );
                overlay.remove();
                if ( prevFocus && prevFocus.focus ) { try { prevFocus.focus(); } catch ( e ) {} }
                if ( accepted ) onOk(); else onCancel();
            }
            function onKey( e ) { if ( e.key === 'Escape' ) { e.preventDefault(); close( false ); } }
            ok.addEventListener( 'click', () => close( true ) );
            cancel.addEventListener( 'click', () => close( false ) );
            overlay.addEventListener( 'click', ( e ) => { if ( e.target === overlay ) close( false ); } );
            document.addEventListener( 'keydown', onKey, true );
            document.body.appendChild( overlay );
            ok.focus();
        }

        /* Under datumfältet: visar veckan som datumet ger och ber patienten bekräfta den. Datum som ger vecka utanför 4–42 blockeras.
           Bekräftelsen skickas som <fältnyckel>_confirmed = 'ja' och kontrolleras även av servern. */
        function attachGaCheck( field, input, wrap, values, warnCls ) {
            const confirmHolder = { value: '' };
            const box = el( 'div', { style: 'display:none;margin-top:12px;padding:12px 14px;border-radius:10px;background:#eef6f8;border:1px solid #cfe6ea;font-size:14px;line-height:1.5;color:#1a2b32' } );
            wrap.appendChild( box );

            confirmHolder.problem = function () {
                if ( ! hdGaFromEdd( input.value ) ) return 'Fyll i ett giltigt beräknat förlossningsdatum.';
                if ( confirmHolder.value !== 'ja' ) return 'Bekräfta att den beräknade graviditetsveckan stämmer innan du skickar in.';
                return '';
            };

            function refresh() {
                confirmHolder.value = '';
                box.innerHTML = '';
                const ga = hdGaFromEdd( input.value );
                if ( ! ga ) { box.style.display = 'none'; return; }
                box.style.display = 'block';

                if ( ga.days < 28 || ga.days > 300 ) {
                    box.style.background = 'transparent'; box.style.border = '0'; box.style.padding = '0';
                    const why = ga.days < 0
                        ? 'Det datumet ligger för långt fram i tiden.'
                        : ( ga.weeks > 60
                            ? 'Det datumet ligger för långt bak i tiden.'
                            : 'Det datumet ger graviditetsvecka ' + ga.weeks + '+' + ga.d + ' idag.' );
                    box.appendChild( el( 'div', { class: warnCls, text: '⚠ ' + why + ' Graviditetsveckan måste vara mellan 4 och 42. Kontrollera datumet, särskilt årtalet.' } ) );
                    return;
                }

                const pretty = new Intl.DateTimeFormat( 'sv-SE', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' } ).format( new Date( ga.utc ) );
                const q = el( 'div', {} );
                q.appendChild( document.createTextNode( 'Med beräknat förlossningsdatum ' + pretty + ' är du i ' ) );
                q.appendChild( el( 'strong', { text: 'graviditetsvecka ' + ga.weeks + '+' + ga.d } ) );
                q.appendChild( document.createTextNode( ' idag. Stämmer det?' ) );
                box.appendChild( q );

                const hint = el( 'div', { style: 'display:none;margin-top:8px;font-size:13px;color:#64748b', text: 'Ändra datumet i fältet ovan, så räknas veckan om.' } );
                const pick = { value: '' };
                const grp = el( 'div', { style: 'margin-top:10px' } );
                renderChoiceGroup( grp, [ [ 'ja', 'Ja, det stämmer' ], [ 'nej', 'Nej, jag ändrar datumet' ] ], pick, ( v ) => {
                    confirmHolder.value = v === 'ja' ? 'ja' : '';
                    hint.style.display = v === 'ja' ? 'none' : 'block';
                    if ( v !== 'ja' ) input.focus();
                    // Före vecka 10+0 går provet inte att ta: varna och låt patienten förstå eller avbryta.
                    if ( v === 'ja' && ga.days < 70 ) {
                        confirmHolder.value = '';
                        hdEarlyWarning( ga, () => { confirmHolder.value = 'ja'; }, () => {
                            confirmHolder.value = ''; pick.value = '';
                            grp.querySelectorAll( 'button' ).forEach( b => b.classList.remove( 'selected' ) );
                        } );
                    }
                } );
                box.appendChild( grp );
                box.appendChild( hint );
            }

            input.addEventListener( 'input', refresh );
            input.addEventListener( 'change', refresh );
            values.__holders[ field.key + '_confirmed' ] = confirmHolder;
        }

        function renderField( field, values ) {
            const wrap = el( 'div', { class: 'mbp-hd-field' } );
            wrap.appendChild( el( 'label', { text: field.label + ( field.required ? ' *' : '' ) } ) );
            if ( field.hint ) wrap.appendChild( el( 'div', { style: 'font-size:12.5px;color:#64748b;margin:-2px 0 6px;', text: field.hint } ) );

            const holder = { value: field.default !== undefined ? String( field.default ) : '' };

            if ( field.type === 'yesno' ) {
                const infoHolder = { value: '' };
                const infoWrap = el( 'div', { class: 'mbp-hd-info', style: 'display:none' } );
                const infoInput = el( 'textarea', { rows: '2', placeholder: 'Mer info' } );
                infoInput.addEventListener( 'input', () => { infoHolder.value = infoInput.value; } );
                infoWrap.appendChild( infoInput );

                let followupWrap = null, followupHolder = null, followupWarningWrap = null;
                if ( field.yes_followup ) {
                    followupHolder = { value: '' };
                    followupWrap = el( 'div', { class: 'mbp-hd-followup', style: 'display:none' } );
                    followupWrap.appendChild( el( 'div', { class: 'mbp-hd-followup-label', text: field.yes_followup.label } ) );

                    if ( field.yes_followup.warnings ) {
                        followupWarningWrap = el( 'div', { class: 'mbp-hd-warning', style: 'display:none' } );
                    }

                    renderChoiceGroup( followupWrap, field.yes_followup.options, followupHolder, ( fuValue ) => {
                        if ( !followupWarningWrap ) return;
                        const msg = field.yes_followup.warnings[ fuValue ];
                        if ( msg ) {
                            followupWarningWrap.textContent = '⚠ ' + msg;
                            followupWarningWrap.style.display = 'block';
                        } else {
                            followupWarningWrap.style.display = 'none';
                        }
                    } );

                    if ( followupWarningWrap ) followupWrap.appendChild( followupWarningWrap );
                    values.__holders[ field.yes_followup.key ] = followupHolder;
                }

                let warningWrap = null;
                if ( field.yes_warning ) {
                    warningWrap = el( 'div', { class: 'mbp-hd-warning', style: 'display:none', text: '⚠ ' + field.yes_warning } );
                }

                renderChoiceGroup( wrap, YESNO, holder, ( value ) => {
                    infoWrap.style.display = value === 'ja' ? 'block' : 'none';
                    if ( value !== 'ja' ) { infoInput.value = ''; infoHolder.value = ''; }
                    if ( followupWrap ) {
                        followupWrap.style.display = value === 'ja' ? 'block' : 'none';
                        if ( value !== 'ja' ) {
                            followupHolder.value = '';
                            followupWrap.querySelectorAll( '.mbp-hd-choice' ).forEach( b => b.classList.remove( 'selected' ) );
                            if ( followupWarningWrap ) followupWarningWrap.style.display = 'none';
                        }
                    }
                    if ( warningWrap ) warningWrap.style.display = value === 'ja' ? 'block' : 'none';
                } );

                if ( warningWrap ) wrap.appendChild( warningWrap );
                if ( followupWrap ) wrap.appendChild( followupWrap );
                wrap.appendChild( infoWrap );
                values.__holders[ field.key + '_info' ] = infoHolder;
            } else if ( field.type === 'radio' ) {
                // Följdfråga som bara visas för ett visst val (t.ex. 2 foster → "Vet du om fostren har varsin moderkaka?").
                let vfWrap = null, vfHolder = null;
                if ( field.value_followup ) {
                    vfHolder = { value: '' };
                    vfWrap = el( 'div', { style: 'display:none;margin-top:12px' } );
                    vfWrap.appendChild( el( 'div', { style: 'font-size:13px;font-weight:600;margin-bottom:6px', text: field.value_followup.label + ' *' } ) );
                    renderChoiceGroup( vfWrap, field.value_followup.options, vfHolder );
                    values.__holders[ field.value_followup.key ] = vfHolder;
                }
                renderChoiceGroup( wrap, field.options, holder, ( v ) => {
                    if ( ! vfWrap ) return;
                    const show = v === field.value_followup.when;
                    vfWrap.style.display = show ? 'block' : 'none';
                    if ( ! show ) { vfHolder.value = ''; vfWrap.querySelectorAll( 'button' ).forEach( b => b.classList.remove( 'selected' ) ); }
                } );
                if ( vfWrap ) wrap.appendChild( vfWrap );
            } else if ( field.type === 'select' ) {
                const select = el( 'select', {} );
                field.options.forEach( o => select.appendChild( el( 'option', { value: o, text: o } ) ) );
                select.value = field.options[ 0 ];
                select.addEventListener( 'change', () => { holder.value = select.value; } );
                holder.value = field.options[ 0 ];
                wrap.appendChild( select );
            } else {
                const inputType = [ 'text', 'tel', 'email', 'date', 'number' ].includes( field.type ) ? field.type : 'text';
                const input = el( 'input', { type: inputType } );
                if ( field.min !== undefined && field.min !== null ) input.setAttribute( 'min', String( field.min ) );
                if ( field.max !== undefined && field.max !== null ) input.setAttribute( 'max', String( field.max ) );
                if ( inputType === 'number' ) {
                    input.setAttribute( 'inputmode', field.integer ? 'numeric' : 'decimal' );
                    input.setAttribute( 'step', field.integer ? '1' : 'any' );
                    if ( field.max !== undefined && field.max !== null ) {
                        // Stoppar överskjutande siffror (t.ex. 93 i dagar-fältet) innan de ens hamnar i svaret.
                        const maxLen = String( field.max ).length;
                        input.addEventListener( 'input', () => {
                            if ( /^[0-9]+$/.test( input.value ) && input.value.length > maxLen ) input.value = input.value.slice( 0, maxLen );
                        } );
                    }
                }
                if ( holder.value ) input.value = holder.value;
                if ( field.locked && values && values[ field.key ] ) {
                    input.value = values[ field.key ];
                    input.setAttribute( 'disabled', 'disabled' );
                    holder.value = values[ field.key ];
                }
                input.addEventListener( 'input', () => { holder.value = input.value; } );
                wrap.appendChild( input );
                if ( field.ga_check && inputType === 'date' ) attachGaCheck( field, input, wrap, values, 'mbp-hd-warning' );
            }

            values.__holders[ field.key ] = holder;
            return wrap;
        }

        function renderSchema( root, schema, prefill ) {
            const form = el( 'form', { id: 'mbp-hd-form' } );
            const values = { __holders: {} };

            Object.values( schema ).forEach( section => {
                form.appendChild( el( 'h2', { text: section.title } ) );
                if ( section.notice ) {
                    form.appendChild( el( 'div', { class: 'mbp-hd-notice', text: '⚠ ' + section.notice } ) );
                }
                section.fields.forEach( field => {
                    form.appendChild( renderField( field, Object.assign( { __holders: values.__holders }, prefill ) ) );
                } );
            } );

            const consentWrap = el( 'div', { class: 'mbp-hd-consent' } );
            const consentInput = el( 'input', { type: 'checkbox', id: 'mbp-hd-consent' } );
            consentWrap.appendChild( consentInput );
            consentWrap.appendChild( el( 'label', {
                for: 'mbp-hd-consent',
                text: 'Jag intygar att uppgifterna är korrekta och samtycker till att de behandlas för att bedöma mitt provsvar i samband med denna beställning. Uppgifterna krypteras, granskas av ansvarig läkare/personal och raderas därefter permanent.'
            } ) );
            form.appendChild( consentWrap );

            const errorBox = el( 'div', { class: 'mbp-hd-form-error', style: 'display:none' } );
            form.appendChild( errorBox );

            const submitBtn = el( 'button', { type: 'submit', class: 'mbp-hd-submit', text: 'Skicka in hälsodeklaration' } );
            form.appendChild( submitBtn );

            form.addEventListener( 'submit', async ( e ) => {
                e.preventDefault();
                errorBox.style.display = 'none';

                const gaProblem = Object.values( values.__holders ).map( h => ( h && h.problem ) ? h.problem() : '' ).find( Boolean );
                if ( gaProblem ) {
                    errorBox.textContent = gaProblem;
                    errorBox.style.display = 'block';
                    return;
                }

                if ( ! consentInput.checked ) {
                    errorBox.textContent = 'Du måste bekräfta samtycket innan du kan skicka in formuläret.';
                    errorBox.style.display = 'block';
                    return;
                }

                const answers = {};
                Object.entries( values.__holders ).forEach( ( [ key, holder ] ) => { answers[ key ] = holder.value; } );

                submitBtn.disabled = true;
                submitBtn.textContent = 'Skickar…';

                try {
                    const res = await fetch( API + '/hd/submit', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify( { token: qs( 'token' ), answers, consent: true } ),
                    } );
                    const data = await res.json().catch( () => ( {} ) );

                    if ( ! res.ok ) {
                        errorBox.textContent = data.message || 'Något gick fel. Försök igen.';
                        errorBox.style.display = 'block';
                        submitBtn.disabled = false;
                        submitBtn.textContent = 'Skicka in hälsodeklaration';
                        return;
                    }

                    root.innerHTML = '';
                    root.appendChild( el( 'div', { class: 'mbp-hd-success', text: 'Tack! Din hälsodeklaration är mottagen och krypterad.' } ) );
                } catch ( err ) {
                    errorBox.textContent = 'Kunde inte skicka in formuläret. Kontrollera din internetanslutning och försök igen.';
                    errorBox.style.display = 'block';
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Skicka in hälsodeklaration';
                }
            } );

            root.innerHTML = '';
            root.appendChild( form );
        }

        async function init() {
            const root = document.getElementById( 'mbp-hd-root' );
            const token = qs( 'token' );

            if ( ! token ) {
                root.innerHTML = '';
                root.appendChild( el( 'div', { class: 'mbp-hd-error', text: 'Länken saknar en giltig kod. Kontakta oss för en ny länk.' } ) );
                return;
            }

            try {
                const res = await fetch( API + '/hd/form?token=' + encodeURIComponent( token ) );
                const data = await res.json().catch( () => ( {} ) );

                if ( ! res.ok || ! data.valid ) {
                    root.innerHTML = '';
                    root.appendChild( el( 'div', { class: 'mbp-hd-error', text: data.message || 'Länken är ogiltig eller har gått ut. Kontakta oss för en ny länk.' } ) );
                    return;
                }

                renderSchema( root, data.schema, { email: data.email } );
            } catch ( err ) {
                root.innerHTML = '';
                root.appendChild( el( 'div', { class: 'mbp-hd-error', text: 'Kunde inte ladda formuläret. Kontrollera din internetanslutning och försök igen.' } ) );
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

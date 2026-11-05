<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   PUBLIK NIPT-PATIENTPROCESS – [mbp_nipt_process]
   Läggs på en vanlig WordPress-sida (t.ex. /nipt-process/).
   EN länk används genom hela resan – token skickas som ?token=...
   av personal via POST /orders/{id}/nipt-process/send
   (se rest/nipt-process.php). Länken fungerar även för att fylla i
   hälsodeklarationen och rapportera provtagningen: samma token
   accepteras av rest/health-declaration.php och rest/sampling-time.php
   som ett alternativ till deras egna engångs-/steglänkar.

   Ren PHP/JS, inget byggsteg – samma konvention som
   shortcode-health-declaration.php och shortcode-sampling-time.php.
   ============================================================= */

add_shortcode( 'mbp_nipt_process', 'mbp_nipt_render_shortcode' );

function mbp_nipt_page_has_shortcode(): bool {
    global $post;
    return $post && has_shortcode( $post->post_content, 'mbp_nipt_process' );
}

// Fristående sida (utan temats header/footer/meny), ingen cache/indexering
// – patientens process- och hälsouppgifter ska aldrig fastna i en cache
// eller sökmotor.
add_action( 'template_redirect', function () {
    global $post;
    if ( ! mbp_nipt_page_has_shortcode() ) return;

    nocache_headers();

    $content = apply_filters( 'the_content', $post->post_content );
    ?><!DOCTYPE html>
    <html <?php language_attributes(); ?>>
    <head>
        <meta charset="<?php bloginfo( 'charset' ); ?>">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <title><?php echo esc_html( get_the_title( $post ) ); ?></title>
        <link href="<?php echo esc_url( content_url( 'themes/niptonline/assets/fonts/fonts.css' ) ); ?>" rel="stylesheet">
    </head>
    <body>
        <?php echo $content; ?>
    </body>
    </html>
    <?php
    exit;
} );

function mbp_nipt_render_shortcode( $atts ): string {
    static $assets_loaded = false;

    $logo_url = home_url( '/wp-content/themes/niptonline/assets/images/niptonline-logo.png' );

    ob_start();
    ?>
    <div id="mbp-nipt-page" class="mbp-nipt">
        <header class="mbp-nipt-header">
            <div class="mbp-nipt-header-inner">
                <img class="mbp-nipt-logo" src="<?php echo esc_url( $logo_url ); ?>" alt="niptonline.se">
                <span class="mbp-nipt-portal-name">Din NIPT-undersökning</span>
                <a class="mbp-nipt-help-link" href="#mbp-nipt-help">Behöver du hjälp?</a>
            </div>
        </header>
        <main class="mbp-nipt-container">
            <div id="mbp-nipt-root">
                <div class="mbp-nipt-loading" role="status" aria-live="polite">
                    <div class="mbp-nipt-helix" aria-hidden="true">
                        <?php for ( $i = 0; $i < 12; $i++ ) : ?>
                            <div class="mbp-nipt-helix-col" style="--i:<?php echo (int) $i; ?>"><s></s><i></i><u></u></div>
                        <?php endfor; ?>
                    </div>
                    <p class="mbp-nipt-loading-text">Ett ögonblick, vi hämtar dina uppgifter</p>
                </div>
            </div>
        </main>
    </div>
    <?php

    if ( ! $assets_loaded ) {
        $assets_loaded = true;
        mbp_nipt_render_assets();
    }

    return ob_get_clean();
}

function mbp_nipt_render_assets(): void {
    $api_base = esc_js( home_url( '/wp-json/niptco/v1/nipt' ) );
    ?>
    <style>
        .mbp-nipt {
            --nipt-bg: #f6efe6;
            --nipt-surface: #ffffff;
            --nipt-text: #21243b;
            --nipt-text-muted: #8a8078;
            --nipt-heading: #21243b;
            --nipt-primary: #b5677a;
            --nipt-primary-dark: #9c5a6c;
            --nipt-primary-soft: #faf1ef;
            --nipt-success: #4f7a5f;
            --nipt-success-soft: #edf3ee;
            --nipt-warning: #b98a2e;
            --nipt-warning-soft: #fbf3e3;
            --nipt-error: #b23b4e;
            --nipt-error-soft: #fbeef0;
            --nipt-border: #e9ddd3;
            --nipt-border-strong: #d9ccbd;
            --nipt-shadow: 0 10px 28px rgba(33, 36, 59, .07);
            display: block;
            min-height: 100vh;
            background: var(--nipt-bg);
            color: var(--nipt-text);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            font-size: 16px;
            line-height: 1.5;
        }
        .mbp-nipt *, .mbp-nipt *::before, .mbp-nipt *::after { box-sizing: border-box; }
        .mbp-nipt button, .mbp-nipt input, .mbp-nipt select, .mbp-nipt textarea { font: inherit; }
        .mbp-nipt h1, .mbp-nipt h2, .mbp-nipt h3 { font-family: 'Fraunces', Georgia, 'Times New Roman', serif; }
        .mbp-nipt-heading h1 { letter-spacing: -0.01em; }

        .mbp-nipt-header {
            background: var(--nipt-surface);
            border-bottom: 1px solid var(--nipt-border);
            padding: 14px 24px;
            position: sticky;
            top: 0;
            z-index: 50;
        }
        .mbp-nipt-header-inner {
            width: min(1180px, calc(100% - 48px));
            margin: 0 auto;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .mbp-nipt-logo { display: block; height: 40px; width: auto; }
        @media (max-width: 700px) {
            .mbp-nipt-logo { height: 32px; }
        }
        .mbp-nipt-portal-name { color: var(--nipt-text-muted); font-size: 13.5px; padding-left: 12px; border-left: 1px solid var(--nipt-border); }
        .mbp-nipt-help-link { margin-left: auto; color: var(--nipt-primary); font-weight: 700; font-size: 13.5px; text-decoration: none; }
        .mbp-nipt-help-link:hover { text-decoration: underline; }
        @media (max-width: 480px) {
            .mbp-nipt-portal-name { display: none; }
        }

        .mbp-nipt-container {
            width: min(1180px, calc(100% - 48px));
            margin: 0 auto;
            padding-bottom: 64px;
        }

        .mbp-nipt-loading, .mbp-nipt-fatal {
            padding: 60px 20px;
            text-align: center;
            color: var(--nipt-text-muted);
            font-size: 15.5px;
        }

        /* Laddningsanimation: DNA-spiral. Ligger i den serverrenderade HTML:en,
           så den syns direkt – innan JS hunnit hämta något. */
        .mbp-nipt-loading { padding-top: 90px; }
        .mbp-nipt-loading-text { margin: 22px 0 0; color: var(--nipt-text); font-weight: 500; font-size: 15.5px; }
        .mbp-nipt-helix { display: flex; justify-content: center; gap: 7px; height: 64px; }
        .mbp-nipt-helix-col { position: relative; width: 9px; height: 64px; }
        .mbp-nipt-helix-col i, .mbp-nipt-helix-col u {
            position: absolute; left: 0; top: 27px; width: 9px; height: 9px; border-radius: 50%;
            animation: mbp-nipt-sway 1.5s ease-in-out infinite alternate;
            animation-delay: calc(var(--i) * -.11s);
        }
        .mbp-nipt-helix-col i { background: var(--nipt-primary); }
        .mbp-nipt-helix-col u { background: var(--nipt-text); animation-direction: alternate-reverse; }
        .mbp-nipt-helix-col s {
            position: absolute; left: 4px; top: 4px; bottom: 4px; width: 1px; background: var(--nipt-border-strong);
            transform-origin: center; animation: mbp-nipt-rung 1.5s ease-in-out infinite;
            animation-delay: calc(var(--i) * -.11s);
        }
        @keyframes mbp-nipt-sway { from { transform: translateY(-22px) scale(.8); } to { transform: translateY(22px) scale(1.15); } }
        @keyframes mbp-nipt-rung { 0%, 100% { transform: scaleY(1); } 50% { transform: scaleY(0); } }
        @media (prefers-reduced-motion: reduce) {
            .mbp-nipt-helix-col i, .mbp-nipt-helix-col u, .mbp-nipt-helix-col s { animation: none; }
            .mbp-nipt-helix-col i { transform: translateY(-10px); }
            .mbp-nipt-helix-col u { transform: translateY(10px); }
        }
        .mbp-nipt-fatal h1 { color: var(--nipt-heading); font-size: 22px; margin: 0 0 10px; }
        .mbp-nipt-fatal p { max-width: 480px; margin: 0 auto 20px; line-height: 1.6; }

        .mbp-nipt-heading { text-align: center; margin: 36px 0 24px; }
        .mbp-nipt-heading h1 { margin: 0; color: var(--nipt-heading); font-size: clamp(26px, 4vw, 40px); line-height: 1.15; font-weight: 700; }
        .mbp-nipt-heading p { margin-top: 8px; color: var(--nipt-text-muted); font-size: 16px; }

        /* Flikar */
        .mbp-nipt-tabbar {
            display: flex; gap: 22px; border-bottom: 1px solid var(--nipt-border);
            margin: 4px 0 24px;
        }
        .mbp-nipt-tab-btn {
            appearance: none; background: none; border: none; cursor: pointer; font: inherit;
            padding: 12px 2px 11px; font-size: 15px; font-weight: 700; color: var(--nipt-text-muted);
            border-bottom: 3px solid transparent; display: flex; align-items: center; gap: 8px;
            min-height: 44px;
        }
        .mbp-nipt-tab-btn.active { color: var(--nipt-primary-dark); border-bottom-color: var(--nipt-primary); }
        .mbp-nipt-tab-btn:focus-visible { outline: 3px solid rgba(181,103,122,.3); outline-offset: 2px; }
        .mbp-nipt-tab-badge {
            display: none; min-width: 19px; height: 19px; padding: 0 5px; border-radius: 999px;
            background: var(--nipt-error); color: #fff; font-size: 11px; font-weight: 700;
            align-items: center; justify-content: center;
        }
        .mbp-nipt-panel { display: none; }
        .mbp-nipt-panel.active { display: block; }
        @media (max-width: 700px) {
            .mbp-nipt-tabbar { gap: 0; }
            .mbp-nipt-tab-btn { flex: 1; justify-content: center; }
        }

        /* Stegindikator */
        .mbp-nipt-steps {
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            align-items: start;
            margin: 28px 0 36px;
            list-style: none;
            padding: 0;
        }
        .mbp-nipt-step { position: relative; text-align: center; padding: 0 6px; }
        .mbp-nipt-step:not(:last-child)::after {
            content: "";
            position: absolute;
            top: 21px;
            left: calc(50% + 26px);
            right: calc(-50% + 26px);
            height: 3px;
            background: #dbe2e8;
            z-index: 0;
        }
        .mbp-nipt-step.completed:not(:last-child)::after { background: var(--nipt-success); }
        .mbp-nipt-step-circle {
            position: relative; z-index: 1;
            width: 44px; height: 44px; margin: 0 auto 10px;
            border-radius: 50%; display: flex; align-items: center; justify-content: center;
            font-weight: 700; border: 2px solid #cbd5e1; background: #fff; color: #64748b;
        }
        .mbp-nipt-step.completed .mbp-nipt-step-circle { background: var(--nipt-success); border-color: var(--nipt-success); color: #fff; }
        .mbp-nipt-step.active .mbp-nipt-step-circle { border-color: var(--nipt-primary); color: var(--nipt-primary); box-shadow: 0 0 0 6px rgba(181,103,122, .1); }
        .mbp-nipt-step.locked .mbp-nipt-step-circle { background: #f1f5f7; color: #a3b0b4; border-color: #dfe6e8; }
        .mbp-nipt-step-label { color: #64748b; font-size: 13.5px; font-weight: 600; display: block; }
        .mbp-nipt-step.completed .mbp-nipt-step-label { color: #176d48; }
        .mbp-nipt-step.active .mbp-nipt-step-label { color: var(--nipt-primary-dark); }
        .mbp-nipt-step-sub { display: block; font-size: 11.5px; color: #94a3b8; margin-top: 2px; }

        @media (max-width: 700px) {
            .mbp-nipt-steps { display: flex; flex-direction: column; gap: 0; }
            .mbp-nipt-step {
                display: grid; grid-template-columns: 44px 1fr; column-gap: 14px;
                text-align: left; min-height: 72px; padding: 0;
            }
            .mbp-nipt-step-circle { margin: 0; }
            .mbp-nipt-step:not(:last-child)::after {
                top: 44px; bottom: 0; left: 21px; right: auto; width: 3px; height: auto;
            }
        }

        /* Nästa åtgärd */
        .mbp-nipt-next-action {
            display: grid; grid-template-columns: 96px 1fr; gap: 22px; align-items: center;
            background: linear-gradient(135deg, #f2fbfc 0%, #eef7fa 100%);
            border: 1px solid #cee6ea; border-radius: 18px; padding: 28px;
            box-shadow: var(--nipt-shadow);
        }
        .mbp-nipt-next-action.is-info { background: var(--nipt-primary-soft); }
        .mbp-nipt-next-icon {
            width: 84px; height: 84px; border-radius: 50%; background: #fff; border: 1px solid #cfe4e8;
            display: flex; align-items: center; justify-content: center; color: var(--nipt-primary); flex-shrink: 0;
        }
        .mbp-nipt-next-action h2 { margin: 0 0 8px; color: var(--nipt-heading); font-size: 24px; }
        .mbp-nipt-next-action p { margin: 0 0 16px; color: #425466; font-size: 15.5px; line-height: 1.6; }
        @media (max-width: 700px) {
            .mbp-nipt-next-action { grid-template-columns: 1fr; gap: 14px; padding: 20px 18px; text-align: left; }
            .mbp-nipt-next-icon { width: 60px; height: 60px; }
        }

        /* Knappar */
        .mbp-nipt-btn-primary {
            display: inline-flex; align-items: center; justify-content: center; gap: 8px;
            min-height: 48px; padding: 12px 22px; border: 0; border-radius: 10px;
            background: var(--nipt-primary); color: #fff; font-size: 15.5px; font-weight: 700;
            cursor: pointer; transition: background-color .15s, transform .15s;
        }
        .mbp-nipt-btn-primary:hover { background: var(--nipt-primary-dark); }
        .mbp-nipt-btn-primary:disabled { background: #a8bcc2; cursor: not-allowed; }
        .mbp-nipt-btn-secondary {
            display: inline-flex; align-items: center; justify-content: center; gap: 8px;
            min-height: 46px; padding: 11px 20px; border: 1px solid #b8cbd1; border-radius: 10px;
            background: #fff; color: #315364; font-size: 15px; font-weight: 600; cursor: pointer;
        }
        @media (max-width: 700px) { .mbp-nipt-btn-primary, .mbp-nipt-btn-secondary { width: 100%; } }

        /* Infokort-grid */
        .mbp-nipt-info-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 18px; margin-top: 22px; }
        @media (max-width: 900px) { .mbp-nipt-info-grid { grid-template-columns: 1fr; } }
        .mbp-nipt-card { background: var(--nipt-surface); border: 1px solid var(--nipt-border); border-radius: 16px; padding: 22px; box-shadow: var(--nipt-shadow); }
        .mbp-nipt-card h3 { margin: 0 0 16px; color: var(--nipt-heading); font-size: 17px; }

        .mbp-nipt-detail-row { display: grid; grid-template-columns: 1fr auto; gap: 14px; padding: 11px 0; border-bottom: 1px solid #edf2f7; }
        .mbp-nipt-detail-row:last-child { border-bottom: 0; }
        .mbp-nipt-detail-row dt { color: #64748b; font-size: 13.5px; }
        .mbp-nipt-detail-row dd { margin: 0; color: #1e293b; font-weight: 600; text-align: right; font-size: 13.5px; }

        .mbp-nipt-timeline { list-style: none; padding: 0; margin: 0; }
        .mbp-nipt-timeline-item { position: relative; display: grid; grid-template-columns: 22px 1fr; gap: 10px; padding-bottom: 16px; font-size: 13.5px; }
        .mbp-nipt-timeline-item:not(:last-child)::after {
            content: ""; position: absolute; left: 10px; top: 22px; bottom: 0; width: 2px; background: #dbe4e8;
        }
        .mbp-nipt-timeline-marker {
            position: relative; z-index: 1; width: 22px; height: 22px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center; background: #dbe4e8; color: #fff; font-size: 12px;
        }
        .mbp-nipt-timeline-item.completed .mbp-nipt-timeline-marker { background: var(--nipt-success); }
        .mbp-nipt-timeline-item.current .mbp-nipt-timeline-marker { background: var(--nipt-primary); box-shadow: 0 0 0 4px rgba(181,103,122,.12); }
        .mbp-nipt-timeline-date { color: #94a3b8; font-size: 12px; }

        .mbp-nipt-upcoming-list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 10px; }
        .mbp-nipt-upcoming-list li { display: flex; align-items: flex-start; gap: 8px; font-size: 13.5px; color: #64748b; }

        /* Dokument */
        .mbp-nipt-doc-list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 8px; }
        .mbp-nipt-doc-link {
            display: flex; align-items: center; justify-content: space-between; gap: 12px;
            padding: 12px 14px; border: 1px solid #e2e8f0; border-radius: 10px;
            text-decoration: none; color: inherit; min-height: 44px; box-sizing: border-box;
        }
        .mbp-nipt-doc-link:hover { border-color: var(--nipt-primary); background: var(--nipt-primary-soft); }
        .mbp-nipt-doc-label { font-size: 14.5px; font-weight: 600; color: #1e293b; }
        .mbp-nipt-doc-action { font-size: 13px; font-weight: 600; color: var(--nipt-primary); flex-shrink: 0; white-space: nowrap; }
        /* Mobil: långa dokumentnamn ska inte tränga ut "Ladda ner" – texten bryts och knappen får egen rad vid behov */
        @media (max-width: 480px) {
            .mbp-nipt-doc-link { flex-wrap: wrap; row-gap: 4px; }
            .mbp-nipt-doc-label { flex: 1 1 auto; min-width: 0; font-size: 15px; overflow-wrap: anywhere; }
        }

        /* Meddelanden */
        .mbp-nipt-msg-thread { display: flex; flex-direction: column; gap: 12px; max-height: 380px; overflow-y: auto; margin-bottom: 10px; }
        .mbp-nipt-msg { display: flex; flex-direction: column; max-width: 82%; }
        .mbp-nipt-msg.mine { align-self: flex-end; align-items: flex-end; }
        .mbp-nipt-msg.theirs { align-self: flex-start; align-items: flex-start; }
        .mbp-nipt-msg-bubble { padding: 10px 13px; border-radius: 13px; font-size: 14.5px; line-height: 1.5; white-space: pre-wrap; overflow-wrap: anywhere; }
        .mbp-nipt-msg.mine .mbp-nipt-msg-bubble { background: var(--nipt-primary); color: #fff; border-bottom-right-radius: 4px; }
        .mbp-nipt-msg.theirs .mbp-nipt-msg-bubble { background: #f1f5f7; color: #1e293b; border-bottom-left-radius: 4px; }
        .mbp-nipt-msg-meta { font-size: 11px; color: #94a3b8; margin-top: 3px; padding: 0 4px; }

        /* Formulär */
        .mbp-nipt-form-section { margin-top: 22px; padding: 26px; background: var(--nipt-surface); border: 1px solid var(--nipt-border); border-radius: 16px; }
        .mbp-nipt-form-section h2 { margin: 0 0 6px; color: var(--nipt-heading); font-size: 20px; }
        .mbp-nipt-form-section > p.mbp-nipt-lead { margin: 0 0 20px; color: #64748b; font-size: 14.5px; line-height: 1.55; }
        .mbp-nipt-form-grid { display: grid; grid-template-columns: repeat(2, minmax(0,1fr)); gap: 18px; }
        .mbp-nipt-field { display: flex; flex-direction: column; gap: 7px; margin-bottom: 16px; }
        .mbp-nipt-field.full { grid-column: 1 / -1; }
        .mbp-nipt-field label { color: #253b4a; font-size: 14px; font-weight: 650; }
        .mbp-nipt-field input, .mbp-nipt-field select, .mbp-nipt-field textarea {
            width: 100%; min-height: 46px; box-sizing: border-box; border: 1px solid #cbd5e1; border-radius: 9px;
            padding: 10px 12px; background: #fff; color: #172033; font-size: 15px;
        }
        .mbp-nipt-field textarea { min-height: 80px; resize: vertical; }
        .mbp-nipt-field input:focus, .mbp-nipt-field select:focus, .mbp-nipt-field textarea:focus {
            border-color: var(--nipt-primary); outline: 3px solid rgba(181,103,122,.12);
        }
        .mbp-nipt-field input:disabled { background: #f3f6f6; color: #7a8a90; }
        .mbp-nipt-choice-group { display: flex; gap: 8px; flex-wrap: wrap; }
        .mbp-nipt-choice { padding: 9px 16px; border-radius: 9px; border: 1.5px solid #d5e0e2; background: #fff; cursor: pointer; font-size: 14px; font-weight: 600; color: #445459; min-height: 44px; }
        .mbp-nipt-choice.selected { border-color: var(--nipt-primary); background: var(--nipt-primary-soft); color: var(--nipt-primary-dark); }
        .mbp-nipt-scale .mbp-nipt-choice { min-width: 44px; padding: 9px 0; text-align: center; }
        .mbp-nipt-scale-hint { font-size: 12.5px; color: var(--nipt-text-muted); margin-top: 2px; }
        .mbp-nipt-survey-h { font-size: 16px; margin: 26px 0 12px; color: #21243b; }
        .mbp-nipt-warning { margin-top: 8px; padding: 10px 12px; border-radius: 9px; background: var(--nipt-warning-soft); border: 1px solid #f0d9a8; color: #8a5a00; font-size: 13px; line-height: 1.5; }
        .mbp-nipt-consent {
            display: flex; gap: 10px; align-items: flex-start; padding: 15px 16px; border-radius: 10px;
            background: #f7f9f9; margin: 20px 0; font-size: 13.5px; line-height: 1.5;
        }
        .mbp-nipt-consent input { margin-top: 3px; width: 18px; height: 18px; flex-shrink: 0; }
        .mbp-nipt-form-error { color: var(--nipt-error); font-size: 13.5px; margin: 10px 0; }
        .mbp-nipt-readonly-row { display: flex; justify-content: space-between; gap: 12px; padding: 8px 0; border-bottom: 1px solid #edf2f7; font-size: 14px; }
        .mbp-nipt-readonly-row:last-child { border-bottom: 0; }
        @media (max-width: 700px) {
            .mbp-nipt-form-grid { grid-template-columns: 1fr; }
            .mbp-nipt-form-section { padding: 20px 16px; }
        }

        /* Statusrutor */
        .mbp-nipt-alert { display: flex; gap: 10px; padding: 14px 16px; border-radius: 12px; font-size: 13.5px; line-height: 1.5; margin-top: 16px; }
        .mbp-nipt-alert-success { border: 1px solid #a9dfc1; background: var(--nipt-success-soft); color: #176b42; }
        .mbp-nipt-alert-info { border: 1px solid #b9dde5; background: #f1fafc; color: #155f70; }
        .mbp-nipt-alert-warning { border: 1px solid #f0d18a; background: var(--nipt-warning-soft); color: #805d16; }
        .mbp-nipt-alert-error { border: 1px solid #f0b4ae; background: var(--nipt-error-soft); color: #9f2d24; }

        /* Hjälp & footer */
        .mbp-nipt-help { margin-top: 32px; padding: 24px; background: var(--nipt-surface); border: 1px solid var(--nipt-border); border-radius: 16px; }
        .mbp-nipt-help h2 { margin: 0 0 8px; color: var(--nipt-heading); font-size: 18px; }
        .mbp-nipt-help p { margin: 0 0 14px; color: #64748b; font-size: 14px; line-height: 1.6; }
        .mbp-nipt-help-grid { display: flex; flex-wrap: wrap; gap: 20px; font-size: 14px; }
        .mbp-nipt-help-grid strong { display: block; color: var(--nipt-heading); font-size: 12.5px; text-transform: uppercase; letter-spacing: .03em; margin-bottom: 4px; }

        .mbp-nipt-visually-hidden {
            position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden;
            clip: rect(0,0,0,0); white-space: nowrap; border: 0;
        }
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
                else if ( k === 'html' ) node.innerHTML = v;
                else node.setAttribute( k, v );
            } );
            ( children || [] ).forEach( c => { if ( c ) node.appendChild( c ); } );
            return node;
        }

        function fmtDate( iso ) {
            if ( ! iso ) return '';
            const d = new Date( iso );
            if ( isNaN( d.getTime() ) ) return iso;
            return d.toLocaleDateString( 'sv-SE', { day: 'numeric', month: 'long', year: 'numeric' } );
        }

        function fmtDateTime( iso ) {
            if ( ! iso ) return '';
            const d = new Date( iso );
            if ( isNaN( d.getTime() ) ) return iso;
            return d.toLocaleDateString( 'sv-SE', { day: 'numeric', month: 'long', year: 'numeric' } )
                + ' kl. ' + d.toLocaleTimeString( 'sv-SE', { hour: '2-digit', minute: '2-digit' } );
        }

        /* =========================================================
           STATUSMASKIN – enda platsen där order-status tolkas till
           steg, rubriker och nästa åtgärd. Undvik att sprida logiken.
           ========================================================= */
        const STEP_DEFS = [
            { id: 'kit',      label: 'Test-kit' },
            { id: 'hd',       label: 'Hälsodeklaration' },
            { id: 'sampling', label: 'Provtagning' },
            { id: 'result',   label: 'Provsvar' },
            { id: 'survey',   label: 'Din åsikt' },
        ];

        // Sätts när enkäten precis skickats in, så tacket överlever omladdningen av sidan.
        let surveyThanks = false;
        // Länken i enkätmejlet har ?survey=1 och öppnar enkäten direkt (en gång per sidladdning).
        let surveyAutoOpen = qs( 'survey' ) === '1';

        function actionLabel( formId ) {
            if ( formId === 'hd' ) return 'Fyll i hälsodeklarationen';
            if ( formId === 'survey' ) return 'Svara på enkäten';
            return 'Rapportera provtagning';
        }

        function computeProcess( data ) {
            const hdDone = data.hd.status === 'submitted' || data.hd.status === 'deleted';
            const samplingDone = data.sampling.status === 'submitted';
            const resultDone = !! data.result.deliveredAt;

            const steps = {};

            steps.kit = {
                state: data.paid ? 'completed' : 'active',
                sub: ! data.paid ? 'Väntar på betalning' : ( data.kitShipped ? 'Test-kit skickat' : 'Förbereds för leverans' ),
            };
            steps.hd = {
                state: hdDone ? 'completed' : ( data.paid ? 'active' : 'locked' ),
                sub: hdDone ? 'Inskickad' : 'Väntar på dig',
            };
            steps.sampling = {
                state: samplingDone ? 'completed' : ( hdDone ? 'active' : 'locked' ),
                sub: samplingDone ? 'Registrerad' : ( hdDone ? 'Väntar på dig' : 'Kräver hälsodeklaration' ),
            };
            steps.result = {
                state: resultDone ? 'completed' : ( samplingDone ? 'active' : 'locked' ),
                sub: resultDone ? 'Klart' : ( samplingDone ? 'Analyseras' : 'Ej tillgängligt än' ),
            };
            const surveyDone = !! ( data.survey && data.survey.done );
            steps.survey = {
                state: surveyDone ? 'completed' : ( resultDone ? 'active' : 'locked' ),
                sub: surveyDone ? 'Tack!' : ( resultDone ? 'Valfritt' : 'Ej tillgängligt än' ),
            };
            const surveyInvite = ( resultDone && ! surveyDone ) ? {
                kind: 'action', icon: 'survey', formId: 'survey',
                title: 'Din åsikt gör oss bättre',
                text: 'Kvaliteten på vår tjänst är helt beroende av våra patienters upplevelser och vi strävar ständigt efter att bli bättre. Därför skulle vi uppskatta om du kunde svara på ett par snabba frågor. Alla frågor är valfria och dina svar är anonyma.',
                buttonLabel: 'Svara på enkäten',
            } : null;

            let nextAction;
            if ( resultDone ) {
                nextAction = {
                    kind: 'info', icon: 'result',
                    title: 'Ditt provsvar är klart',
                    text: 'Ditt provsvar har levererats till dig. Svaret ligger i det lösenordsskyddade mailet från Life Genomics. Kontakta oss om du har frågor eller inte har tagit emot det.',
                    textBold: 'Lösenordet är ditt personnummer, 10 siffror utan bindestreck.',
                };
            } else if ( samplingDone ) {
                nextAction = {
                    kind: 'info', icon: 'result',
                    title: 'Vi inväntar nu laboratoriets analys av ditt prov.',
                    text: 'Du kommer få ett separat mail från Life Genomics om att ge ditt samtycke till att labbet ska få analysera ditt prov, utan detta kan de ej köra analysen. Kolla gärna din skräppost om du inte har fått mailet inom 24 timmar från att du rapporterat din provtagningstid. När provsvaren har kommit får du ett lösenordsskyddat mail från Life Genomics.',
                    textBold: 'Ditt lösenord är ditt personnummer, 10 siffror utan bindestreck.',
                };
            } else if ( hdDone ) {
                nextAction = {
                    kind: 'action', icon: 'sampling', formId: 'sampling',
                    title: 'Rapportera din provtagning',
                    text: 'När blodprovet är taget behöver du registrera datum och tid för provtagningen. Informationen används för att koppla provet till din beställning.',
                    buttonLabel: 'Rapportera provtagning',
                };
            } else if ( data.paid ) {
                nextAction = {
                    kind: 'action', icon: 'hd', formId: 'hd',
                    title: 'Fyll i din hälsodeklaration',
                    text: 'Ett kort formulär som granskas av ansvarig läkare/personal innan provet analyseras.',
                    warning: 'Utan ifylld hälsodeklaration kan blodprovet inte analyseras.',
                    buttonLabel: 'Fyll i hälsodeklarationen',
                };
            } else {
                nextAction = {
                    kind: 'info', icon: 'kit',
                    title: 'Vi bekräftar din betalning',
                    text: 'Så snart betalningen är bekräftad kan du fylla i din hälsodeklaration.',
                };
            }

            const timeline = [];
            timeline.push( { done: true, current: false, label: 'Beställning mottagen', date: data.orderCreated } );
            if ( data.paid ) timeline.push( { done: true, current: false, label: 'Betalning genomförd', date: data.paidAt } );
            if ( data.kitShipped ) timeline.push( { done: true, current: false, label: 'Test-kit skickat', date: null } );
            if ( data.hd.sentAt && ! hdDone ) timeline.push( { done: false, current: true, label: 'Hälsodeklaration skickad till dig', date: data.hd.sentAt } );
            if ( hdDone ) timeline.push( { done: true, current: false, label: 'Hälsodeklaration inskickad', date: data.hd.submittedAt } );
            if ( samplingDone ) timeline.push( { done: true, current: false, label: 'Provtagning registrerad', date: data.sampling.submittedAt } );
            if ( resultDone ) timeline.push( { done: true, current: false, label: 'Provsvar levererat', date: data.result.deliveredAt } );

            if ( ! timeline.some( t => t.current ) && ! resultDone ) {
                timeline.push( { done: false, current: true, label: 'Nästa steg – ' + nextAction.title, date: null } );
            }

            const upcoming = [];
            if ( ! hdDone ) upcoming.push( 'Fyll i hälsodeklarationen' );
            if ( ! samplingDone ) upcoming.push( 'Rapportera din provtagning' );
            if ( ! resultDone ) upcoming.push( 'Få ditt provsvar' );
            if ( ! surveyDone ) upcoming.push( 'Din åsikt gör oss bättre (valfritt)' );

            return { steps, nextAction, surveyInvite, timeline, upcoming };
        }

        /* =========================================================
           RENDERING
           ========================================================= */

        function renderSteps( process ) {
            const list = el( 'ol', { class: 'mbp-nipt-steps', id: 'mbp-nipt-steps', 'aria-label': 'Din NIPT-undersökning' } );
            STEP_DEFS.forEach( ( def, i ) => {
                const s = process.steps[ def.id ];
                const li = el( 'li', { class: 'mbp-nipt-step ' + s.state } );
                if ( s.state === 'active' ) li.setAttribute( 'aria-current', 'step' );
                const circle = el( 'div', { class: 'mbp-nipt-step-circle' } );
                circle.textContent = s.state === 'completed' ? '✓' : String( i + 1 );
                li.appendChild( circle );
                const labelWrap = el( 'span', { class: 'mbp-nipt-step-label', text: def.label } );
                labelWrap.appendChild( el( 'span', { class: 'mbp-nipt-step-sub', text: s.sub } ) );
                li.appendChild( labelWrap );
                list.appendChild( li );
            } );
            return list;
        }

        function nextActionIcon( name ) {
            const paths = {
                kit:      '<path d="M21 8l-9-5-9 5 9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8"/>',
                hd:       '<path d="M14 3v4a1 1 0 001 1h4"/><path d="M17 21H7a2 2 0 01-2-2V5a2 2 0 012-2h7l5 5v11a2 2 0 01-2 2z"/><path d="M9 13h6M9 17h6"/>',
                sampling: '<path d="M12 2v6M8 8h8l1.5 12a2 2 0 01-2 2h-7a2 2 0 01-2-2L8 8z"/>',
                result:   '<path d="M20 6L9 17l-5-5"/>',
                survey:   '<path d="M21 15a2 2 0 01-2 2H8l-5 4V5a2 2 0 012-2h14a2 2 0 012 2z"/><path d="M8 9h8M8 13h5"/>',
            };
            const svg = document.createElementNS( 'http://www.w3.org/2000/svg', 'svg' );
            svg.setAttribute( 'width', '38' ); svg.setAttribute( 'height', '38' );
            svg.setAttribute( 'viewBox', '0 0 24 24' ); svg.setAttribute( 'fill', 'none' );
            svg.setAttribute( 'stroke', 'currentColor' ); svg.setAttribute( 'stroke-width', '1.8' );
            svg.setAttribute( 'stroke-linecap', 'round' ); svg.setAttribute( 'stroke-linejoin', 'round' );
            svg.innerHTML = paths[ name ] || paths.result;
            return svg;
        }

        function renderNextAction( process, onAction ) {
            const na = process.nextAction;
            const card = el( 'section', {
                class: 'mbp-nipt-next-action' + ( na.kind === 'info' ? ' is-info' : '' ),
                'aria-live': 'polite',
            } );
            card.appendChild( el( 'div', { class: 'mbp-nipt-next-icon' }, [ nextActionIcon( na.icon ) ] ) );
            const body = el( 'div', {} );
            body.appendChild( el( 'h2', { text: na.title } ) );
            const naText = el( 'p', { text: na.text } );
            if ( na.textBold ) {
                naText.appendChild( document.createTextNode( ' ' ) );
                naText.appendChild( el( 'strong', { text: na.textBold } ) );
            }
            body.appendChild( naText );
            if ( na.kind === 'action' ) {
                const btn = el( 'button', { type: 'button', class: 'mbp-nipt-btn-primary', text: na.buttonLabel } );
                btn.addEventListener( 'click', () => onAction( na.formId, btn ) );
                body.appendChild( btn );
            }
            if ( na.warning ) {
                body.appendChild( el( 'div', { class: 'mbp-nipt-alert mbp-nipt-alert-warning', text: '⚠ ' + na.warning } ) );
            }
            card.appendChild( body );
            return card;
        }

        function renderOrderInfo( data ) {
            const card = el( 'article', { class: 'mbp-nipt-card' } );
            card.appendChild( el( 'h3', { text: 'Orderinformation' } ) );
            const dl = el( 'dl', { class: 'mbp-nipt-order-details' } );
            const rows = [
                [ 'Ordernummer', '#' + data.orderNumber ],
                [ 'Beställningsdatum', fmtDate( data.orderCreated ) ],
                [ 'Betalning', data.paid ? 'Genomförd' : 'Väntar' ],
                [ 'Leveransstatus', data.kitShipped ? 'Skickad' : 'Förbereds' ],
            ];
            rows.forEach( ( [ label, value ] ) => {
                const row = el( 'div', { class: 'mbp-nipt-detail-row' } );
                row.appendChild( el( 'dt', { text: label } ) );
                row.appendChild( el( 'dd', { text: value } ) );
                dl.appendChild( row );
            } );
            card.appendChild( dl );
            return card;
        }

        function renderTimeline( process ) {
            const card = el( 'article', { class: 'mbp-nipt-card' } );
            card.appendChild( el( 'h3', { text: 'Tidslinje' } ) );
            const list = el( 'ul', { class: 'mbp-nipt-timeline' } );
            process.timeline.forEach( item => {
                const li = el( 'li', { class: 'mbp-nipt-timeline-item ' + ( item.done ? 'completed' : ( item.current ? 'current' : '' ) ) } );
                const marker = el( 'span', { class: 'mbp-nipt-timeline-marker' } );
                marker.textContent = item.done ? '✓' : '';
                li.appendChild( marker );
                const textWrap = el( 'div', {} );
                textWrap.appendChild( el( 'div', { text: item.label } ) );
                if ( item.date ) textWrap.appendChild( el( 'div', { class: 'mbp-nipt-timeline-date', text: fmtDate( item.date ) } ) );
                li.appendChild( textWrap );
                list.appendChild( li );
            } );
            card.appendChild( list );
            return card;
        }

        function renderUpcoming( process ) {
            const card = el( 'article', { class: 'mbp-nipt-card' } );
            card.appendChild( el( 'h3', { text: 'Kommande steg' } ) );
            if ( ! process.upcoming.length ) {
                card.appendChild( el( 'p', { style: 'color:#64748b;font-size:13.5px;margin:0;', text: 'Inga fler steg återstår just nu.' } ) );
                return card;
            }
            const list = el( 'ul', { class: 'mbp-nipt-upcoming-list' } );
            process.upcoming.forEach( label => {
                const li = el( 'li', {} );
                li.appendChild( el( 'span', { text: '•' } ) );
                li.appendChild( el( 'span', { text: label } ) );
                list.appendChild( li );
            } );
            card.appendChild( list );
            return card;
        }

        function renderDocuments( documents ) {
            const section = el( 'section', { class: 'mbp-nipt-card mbp-nipt-documents', style: 'margin-top:22px;' } );
            section.appendChild( el( 'h3', { text: 'Viktiga dokument och information' } ) );
            const list = el( 'ul', { class: 'mbp-nipt-doc-list' } );
            documents.forEach( doc => {
                const li = el( 'li', { class: 'mbp-nipt-doc-item' } );
                const link = el( 'a', { class: 'mbp-nipt-doc-link', href: doc.url, target: '_blank', rel: 'noopener' } );
                link.appendChild( el( 'span', { class: 'mbp-nipt-doc-label', text: doc.label } ) );
                link.appendChild( el( 'span', { class: 'mbp-nipt-doc-action', text: 'Ladda ner ↓' } ) );
                li.appendChild( link );
                list.appendChild( li );
            } );
            section.appendChild( list );
            return section;
        }

        /* =========================================================
           MEDDELANDE TILL LÄKARE – synligt oavsett vilket steg
           patienten befinner sig i, egen endpoint (inte del av
           /nipt-process/status eftersom innehållet är krypterat och
           kräver en egen dekrypteringsomgång).
           ========================================================= */

        /**
         * Bygger meddelande-panelens innehåll och hämtar tråden. Anropar
         * onUnreadCount( antal ) så den anropande koden (loadAndRender) kan
         * visa rätt siffra på flikens badge redan innan patienten klickat
         * sig in på fliken.
         */
        function buildMessagesPanel( panel, token, onUnreadCount ) {
            const section = el( 'section', { class: 'mbp-nipt-card' } );
            section.appendChild( el( 'h3', { text: 'Meddelande till din läkare' } ) );
            section.appendChild( el( 'p', { style: 'font-size:14px;color:var(--nipt-text-muted);margin:4px 0 16px;line-height:1.55;', text: 'Har du en fråga om din beställning, provtagningen eller ditt provsvar? Skriv till oss här så svarar en av våra läkare.' } ) );
            const body = el( 'div', {} );
            body.appendChild( el( 'p', { style: 'color:var(--nipt-text-muted);font-size:13.5px;', text: 'Laddar…' } ) );
            section.appendChild( body );
            panel.appendChild( section );

            fetch( API + '/nipt-process/messages?token=' + encodeURIComponent( token ), { cache: 'no-store' } )
                .then( r => r.json().then( d => ( { ok: r.ok, d } ) ) )
                .then( ( { ok, d } ) => {
                    if ( ! ok || ! d.valid ) {
                        body.innerHTML = '';
                        body.appendChild( el( 'div', { class: 'mbp-nipt-alert mbp-nipt-alert-error', text: 'Kunde inte ladda meddelanden. Försök igen senare.' } ) );
                        return;
                    }
                    onUnreadCount( d.unreadCount || 0 );
                    renderMessageThread( body, token, d.status, d.messages );
                } )
                .catch( () => {
                    body.innerHTML = '';
                    body.appendChild( el( 'div', { class: 'mbp-nipt-alert mbp-nipt-alert-error', text: 'Kunde inte ladda meddelanden. Kontrollera din internetanslutning.' } ) );
                } );
        }

        /**
         * Tråden visas äldst först i en scrollbar ruta – scrolla till nyaste
         * meddelandet. Meddelandefliken är dold (display:none) tills den
         * öppnas och en dold ruta har ingen scrollhöjd, så scrollningen sker
         * först när tråden blir synlig.
         */
        function scrollThreadToLatest( thread ) {
            const toEnd = () => { thread.scrollTop = thread.scrollHeight; };
            if ( 'IntersectionObserver' in window ) {
                const io = new IntersectionObserver( ( entries ) => {
                    if ( entries.some( e => e.isIntersecting ) ) { toEnd(); io.disconnect(); }
                } );
                io.observe( thread );
            } else {
                toEnd();
            }
        }

        function renderMessageThread( body, token, status, messages ) {
            body.innerHTML = '';

            if ( messages.length ) {
                const thread = el( 'div', { class: 'mbp-nipt-msg-thread' } );
                messages.forEach( m => {
                    const row = el( 'div', { class: 'mbp-nipt-msg ' + ( m.sender === 'patient' ? 'mine' : 'theirs' ) } );
                    row.appendChild( el( 'div', { class: 'mbp-nipt-msg-bubble', text: m.text } ) );
                    row.appendChild( el( 'div', { class: 'mbp-nipt-msg-meta', text: ( m.sender === 'patient' ? 'Du' : 'Din läkare' ) + ' · ' + fmtDateTime( m.createdAt ) } ) );
                    thread.appendChild( row );
                } );
                body.appendChild( thread );
                scrollThreadToLatest( thread );
            } else {
                body.appendChild( el( 'p', { style: 'color:var(--nipt-text-muted);font-size:13.5px;text-align:center;padding:6px 0 14px;', text: 'Inga meddelanden än.' } ) );
            }

            if ( status === 'closed' ) {
                body.appendChild( el( 'div', { class: 'mbp-nipt-alert mbp-nipt-alert-warning', text: '🔒 Det här ärendet är avslutat. Kontakta kundtjänst på info@niptonline.se om du behöver hjälp.' } ) );
                return;
            }

            const form = el( 'form', { style: 'margin-top:14px;' } );
            const textarea = el( 'textarea', { rows: '3', placeholder: 'Skriv ditt meddelande här…' } );
            textarea.style.width = '100%';
            textarea.style.boxSizing = 'border-box';
            textarea.style.border = '1px solid #cbd5e1';
            textarea.style.borderRadius = '9px';
            textarea.style.padding = '10px 12px';
            textarea.style.fontSize = '15px';
            textarea.style.fontFamily = 'inherit';
            textarea.style.resize = 'vertical';
            form.appendChild( textarea );

            const errorBox = el( 'div', { class: 'mbp-nipt-form-error', style: 'display:none', role: 'alert' } );
            form.appendChild( errorBox );

            const submitBtn = el( 'button', { type: 'submit', class: 'mbp-nipt-btn-primary', style: 'margin-top:10px;', text: 'Skicka meddelande' } );
            form.appendChild( submitBtn );

            form.addEventListener( 'submit', async ( e ) => {
                e.preventDefault();
                errorBox.style.display = 'none';
                const text = textarea.value.trim();
                if ( ! text ) return;

                submitBtn.disabled = true;
                submitBtn.textContent = 'Skickar…';

                try {
                    const res = await fetch( API + '/nipt-process/messages/send', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify( { token: token, text: text } ),
                    } );
                    const data = await res.json().catch( () => ( {} ) );

                    if ( ! res.ok ) {
                        errorBox.textContent = data.message || 'Något gick fel. Försök igen.';
                        errorBox.style.display = 'block';
                        submitBtn.disabled = false;
                        submitBtn.textContent = 'Skicka meddelande';
                        return;
                    }

                    renderMessageThread( body, token, data.status, data.messages );
                } catch ( err ) {
                    errorBox.textContent = 'Kunde inte skicka. Kontrollera din internetanslutning och försök igen.';
                    errorBox.style.display = 'block';
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Skicka meddelande';
                }
            } );

            body.appendChild( form );
        }

        function renderHelp() {
            const section = el( 'section', { class: 'mbp-nipt-help', id: 'mbp-nipt-help' } );
            section.appendChild( el( 'h2', { text: 'Behöver du hjälp?' } ) );
            section.appendChild( el( 'p', { text: 'Kontakta oss om du har frågor om test-kitet, provtagningen eller din beställning.' } ) );
            section.appendChild( el( 'p', { text: 'Enklast når du din läkare genom att skriva ett meddelande under fliken "Meddelanden" högst upp på den här sidan.' } ) );
            const grid = el( 'div', { class: 'mbp-nipt-help-grid' } );
            const mail = el( 'div', {} );
            mail.appendChild( el( 'strong', { text: 'E-post' } ) );
            mail.appendChild( el( 'span', { text: 'info@niptonline.se' } ) );
            grid.appendChild( mail );
            section.appendChild( grid );
            return section;
        }

        /* =========================================================
           HÄLSODEKLARATION – inbäddat formulär (schema via /hd/form)
           ========================================================= */

        const YESNO = [ [ 'ja', 'Ja' ], [ 'nej', 'Nej' ], [ 'vet_ej', 'Vet ej' ] ];

        function renderChoiceGroup( container, options, currentValueHolder, onPick ) {
            const group = el( 'div', { class: 'mbp-nipt-choice-group' } );
            options.forEach( ( opt ) => {
                const value = Array.isArray( opt ) ? opt[ 0 ] : opt;
                const label = Array.isArray( opt ) ? opt[ 1 ] : opt;
                const btn = el( 'button', { type: 'button', class: 'mbp-nipt-choice', text: label } );
                btn.addEventListener( 'click', () => {
                    currentValueHolder.value = value;
                    group.querySelectorAll( '.mbp-nipt-choice' ).forEach( b => b.classList.remove( 'selected' ) );
                    btn.classList.add( 'selected' );
                    if ( onPick ) onPick( value );
                } );
                group.appendChild( btn );
            } );
            container.appendChild( group );
            return group;
        }

        function renderHdField( field, values, prefill ) {
            const wrap = el( 'div', { class: 'mbp-nipt-field' } );
            wrap.appendChild( el( 'label', { text: field.label + ( field.required ? ' *' : '' ) } ) );
            if ( field.hint ) wrap.appendChild( el( 'div', { style: 'font-size:12.5px;color:var(--nipt-text-muted);margin:-2px 0 6px;', text: field.hint } ) );
            const holder = { value: field.default !== undefined ? String( field.default ) : '' };

            if ( field.type === 'yesno' ) {
                const infoHolder = { value: '' };
                const infoWrap = el( 'div', { style: 'display:none;margin-top:8px' } );
                const infoInput = el( 'textarea', { rows: '2', placeholder: 'Mer info' } );
                infoInput.addEventListener( 'input', () => { infoHolder.value = infoInput.value; } );
                infoWrap.appendChild( infoInput );

                let followupWrap = null, followupHolder = null, followupWarningWrap = null;
                if ( field.yes_followup ) {
                    followupHolder = { value: '' };
                    followupWrap = el( 'div', { style: 'display:none;margin-top:10px' } );
                    followupWrap.appendChild( el( 'div', { style: 'font-size:12.5px;font-weight:600;color:#3a4a50;margin-bottom:6px', text: field.yes_followup.label } ) );
                    if ( field.yes_followup.warnings ) followupWarningWrap = el( 'div', { class: 'mbp-nipt-warning', style: 'display:none' } );
                    renderChoiceGroup( followupWrap, field.yes_followup.options, followupHolder, ( fuValue ) => {
                        if ( ! followupWarningWrap ) return;
                        const msg = field.yes_followup.warnings[ fuValue ];
                        if ( msg ) { followupWarningWrap.textContent = '⚠ ' + msg; followupWarningWrap.style.display = 'block'; }
                        else followupWarningWrap.style.display = 'none';
                    } );
                    if ( followupWarningWrap ) followupWrap.appendChild( followupWarningWrap );
                    values.__holders[ field.yes_followup.key ] = followupHolder;
                }

                let warningWrap = null;
                if ( field.yes_warning ) warningWrap = el( 'div', { class: 'mbp-nipt-warning', style: 'display:none', text: '⚠ ' + field.yes_warning } );

                renderChoiceGroup( wrap, YESNO, holder, ( value ) => {
                    infoWrap.style.display = value === 'ja' ? 'block' : 'none';
                    if ( value !== 'ja' ) { infoInput.value = ''; infoHolder.value = ''; }
                    if ( followupWrap ) {
                        followupWrap.style.display = value === 'ja' ? 'block' : 'none';
                        if ( value !== 'ja' ) {
                            followupHolder.value = '';
                            followupWrap.querySelectorAll( '.mbp-nipt-choice' ).forEach( b => b.classList.remove( 'selected' ) );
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
                renderChoiceGroup( wrap, field.options, holder );
            } else if ( field.type === 'select' ) {
                const select = el( 'select', {} );
                field.options.forEach( o => select.appendChild( el( 'option', { value: o, text: o } ) ) );
                select.value = field.options[ 0 ];
                select.addEventListener( 'change', () => { holder.value = select.value; } );
                holder.value = field.options[ 0 ];
                wrap.appendChild( select );
            } else {
                const inputType = [ 'text', 'tel', 'email', 'date', 'number' ].includes( field.type ) ? field.type : 'text';
                const input = el( 'input', { type: inputType, id: 'mbp-nipt-hd-' + field.key } );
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
                if ( field.locked && prefill && prefill[ field.key ] ) {
                    input.value = prefill[ field.key ];
                    input.setAttribute( 'disabled', 'disabled' );
                    holder.value = prefill[ field.key ];
                }
                input.addEventListener( 'input', () => { holder.value = input.value; } );
                wrap.appendChild( input );
            }

            values.__holders[ field.key ] = holder;
            return wrap;
        }

        function renderHdForm( container, token, prefill, schema, onDone ) {
            container.innerHTML = '';
            const section = el( 'section', { class: 'mbp-nipt-form-section', id: 'mbp-nipt-hd-form', tabindex: '-1' } );
            section.appendChild( el( 'h2', { text: 'Hälsodeklaration' } ) );
            section.appendChild( el( 'p', { class: 'mbp-nipt-lead', text: 'Fyll i uppgifterna nedan så noggrant du kan – de granskas av ansvarig läkare/personal.' } ) );
            section.appendChild( el( 'div', { class: 'mbp-nipt-alert mbp-nipt-alert-warning', text: '⚠ Utan ifylld hälsodeklaration kan blodprovet inte analyseras.' } ) );

            const form = el( 'form', {} );
            const values = { __holders: {} };

            Object.values( schema ).forEach( sectionDef => {
                form.appendChild( el( 'h3', { style: 'font-size:16px;margin:22px 0 12px;color:#21243b;', text: sectionDef.title } ) );
                if ( sectionDef.notice ) form.appendChild( el( 'div', { class: 'mbp-nipt-alert mbp-nipt-alert-warning', style: 'margin-top:0', text: '⚠ ' + sectionDef.notice } ) );
                sectionDef.fields.forEach( field => {
                    form.appendChild( renderHdField( field, values, prefill ) );
                } );
            } );

            const consentWrap = el( 'div', { class: 'mbp-nipt-consent' } );
            const consentInput = el( 'input', { type: 'checkbox', id: 'mbp-nipt-hd-consent' } );
            consentWrap.appendChild( consentInput );
            consentWrap.appendChild( el( 'label', {
                for: 'mbp-nipt-hd-consent',
                text: 'Jag intygar att uppgifterna är korrekta och samtycker till att de behandlas för att bedöma mitt provsvar i samband med denna beställning. Uppgifterna krypteras, granskas av ansvarig läkare/personal och raderas därefter permanent.',
            } ) );
            form.appendChild( consentWrap );

            const errorBox = el( 'div', { class: 'mbp-nipt-form-error', style: 'display:none', role: 'alert' } );
            form.appendChild( errorBox );

            const submitBtn = el( 'button', { type: 'submit', class: 'mbp-nipt-btn-primary', text: 'Skicka in hälsodeklaration' } );
            form.appendChild( submitBtn );

            form.addEventListener( 'submit', async ( e ) => {
                e.preventDefault();
                errorBox.style.display = 'none';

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
                        body: JSON.stringify( { token: token, answers, consent: true } ),
                    } );
                    const data = await res.json().catch( () => ( {} ) );

                    if ( ! res.ok ) {
                        errorBox.textContent = data.message || 'Något gick fel. Försök igen.';
                        errorBox.style.display = 'block';
                        submitBtn.disabled = false;
                        submitBtn.textContent = 'Skicka in hälsodeklaration';
                        return;
                    }

                    const successBox = el( 'div', { class: 'mbp-nipt-alert mbp-nipt-alert-success', role: 'status', tabindex: '-1' } );
                    successBox.textContent = 'Tack! Din hälsodeklaration är mottagen och krypterad. Skickades in ' + fmtDateTime( new Date().toISOString() ) + '.';
                    container.innerHTML = '';
                    container.appendChild( successBox );
                    successBox.focus();
                    onDone();
                } catch ( err ) {
                    errorBox.textContent = 'Kunde inte skicka in formuläret. Kontrollera din internetanslutning och försök igen.';
                    errorBox.style.display = 'block';
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Skicka in hälsodeklaration';
                }
            } );

            section.appendChild( form );
            container.appendChild( section );
            section.focus();
        }

        /* =========================================================
           ENKÄT – inbäddat formulär (frågorna kommer från servern)
           ========================================================= */

        function renderSurveyForm( container, token, schema, onDone ) {
            container.innerHTML = '';
            const section = el( 'section', { class: 'mbp-nipt-form-section', id: 'mbp-nipt-survey-form', tabindex: '-1' } );
            section.appendChild( el( 'h2', { text: 'Din åsikt gör oss bättre' } ) );
            const form = el( 'form', {} );
            const get = {};              // key -> () => värde (eller undefined)
            let lastSection = '';
            let consentBox = null, ageWrap = null;

            schema.forEach( ( q ) => {
                if ( q.section !== lastSection ) {
                    form.appendChild( el( 'h3', { class: 'mbp-nipt-survey-h', text: q.section } ) );
                    lastSection = q.section;
                }

                if ( q.type === 'consent' ) {
                    form.appendChild( el( 'p', {
                        class: 'mbp-nipt-scale-hint',
                        style: 'margin:18px 0 10px',
                        text: 'Skriv inga namn eller hälsouppgifter i fritextsvaren.',
                    } ) );
                    const wrap = el( 'div', { class: 'mbp-nipt-consent' } );
                    consentBox = el( 'input', { type: 'checkbox', id: 'mbp-nipt-survey-publish' } );
                    wrap.appendChild( consentBox );
                    wrap.appendChild( el( 'label', { for: 'mbp-nipt-survey-publish', text: q.label } ) );
                    form.appendChild( wrap );
                    if ( q.note ) {
                        form.appendChild( el( 'p', {
                            class: 'mbp-nipt-scale-hint',
                            style: 'font-style:italic;margin:6px 0 16px 30px',
                            text: q.note,
                        } ) );
                    }
                    get[ q.key ] = () => consentBox.checked;
                    consentBox.addEventListener( 'change', () => { if ( ageWrap ) ageWrap.style.display = consentBox.checked ? 'flex' : 'none'; } );
                    return;
                }

                const wrap = el( 'div', { class: 'mbp-nipt-field' } );
                wrap.appendChild( el( 'label', { text: q.label } ) );

                if ( q.type === 'rating' || q.type === 'nps' ) {
                    const holder = { value: '' };
                    const from = q.type === 'nps' ? 0 : 1;
                    const to   = q.type === 'nps' ? 10 : 5;
                    const opts = [];
                    for ( let i = from; i <= to; i++ ) opts.push( [ i, String( i ) ] );
                    // Betyg 1–2 på en betygsfråga öppnar ett fritextfält (se moreWrap nedan).
                    let moreWrap = null, moreInput = null;
                    const onPick = q.type === 'rating' ? ( v ) => {
                        const low = Number( v ) <= 2;
                        moreWrap.style.display = low ? 'flex' : 'none';
                        if ( ! low ) moreInput.value = '';
                    } : null;
                    const group = renderChoiceGroup( wrap, opts, holder, onPick );
                    group.classList.add( 'mbp-nipt-scale' );
                    wrap.appendChild( el( 'div', {
                        class: 'mbp-nipt-scale-hint',
                        text: q.type === 'nps'
                            ? '0 = inte alls troligt · 10 = mycket troligt'
                            : '1 = ' + ( q.low || 'mycket missnöjd' ) + ' · 5 = ' + ( q.high || 'mycket nöjd' ),
                    } ) );
                    if ( q.type === 'rating' ) {
                        moreWrap = el( 'div', { class: 'mbp-nipt-field', style: 'display:none;margin:12px 0 0' } );
                        moreWrap.appendChild( el( 'label', { text: 'Berätta gärna mer – vad kunde vi gjort bättre?' } ) );
                        moreInput = el( 'textarea', { rows: '3', maxlength: '1500' } );
                        moreWrap.appendChild( moreInput );
                        wrap.appendChild( moreWrap );
                        get[ q.key + '_more' ] = () => ( moreInput.value.trim() ? moreInput.value.trim() : undefined );
                    }
                    get[ q.key ] = () => ( holder.value === '' ? undefined : holder.value );
                } else if ( q.type === 'radio' ) {
                    const holder = { value: '' };
                    renderChoiceGroup( wrap, q.options, holder );
                    get[ q.key ] = () => ( holder.value === '' ? undefined : holder.value );
                } else if ( q.type === 'multi' ) {
                    const picked = new Set();
                    const buttons = {};
                    // "Annat" öppnar ett fritextfält (se moreWrap nedan); stängs och rensas när valet tas bort.
                    let moreWrap = null, moreInput = null;
                    const syncOther = () => {
                        if ( ! q.other || ! moreWrap ) return;
                        const on = picked.has( q.other );
                        moreWrap.style.display = on ? 'flex' : 'none';
                        if ( ! on ) moreInput.value = '';
                    };
                    const group = el( 'div', { class: 'mbp-nipt-choice-group' } );
                    q.options.forEach( ( opt ) => {
                        const btn = el( 'button', { type: 'button', class: 'mbp-nipt-choice', text: opt } );
                        buttons[ opt ] = btn;
                        btn.addEventListener( 'click', () => {
                            if ( picked.has( opt ) ) {
                                picked.delete( opt );
                                btn.classList.remove( 'selected' );
                                syncOther();
                                return;
                            }
                            if ( q.exclusive === opt ) {
                                picked.forEach( ( p ) => buttons[ p ].classList.remove( 'selected' ) );
                                picked.clear();
                            } else if ( q.exclusive && picked.has( q.exclusive ) ) {
                                picked.delete( q.exclusive );
                                buttons[ q.exclusive ].classList.remove( 'selected' );
                            }
                            picked.add( opt );
                            btn.classList.add( 'selected' );
                            syncOther();
                        } );
                        group.appendChild( btn );
                    } );
                    wrap.appendChild( group );
                    if ( q.other ) {
                        moreWrap = el( 'div', { class: 'mbp-nipt-field', style: 'display:none;margin:12px 0 0' } );
                        moreWrap.appendChild( el( 'label', { text: 'Berätta gärna vad som var otydligt' } ) );
                        moreInput = el( 'textarea', { rows: '3', maxlength: '1500' } );
                        moreWrap.appendChild( moreInput );
                        wrap.appendChild( moreWrap );
                        get[ q.key + '_more' ] = () => ( moreInput.value.trim() ? moreInput.value.trim() : undefined );
                    }
                    get[ q.key ] = () => ( picked.size ? Array.from( picked ) : undefined );
                } else if ( q.type === 'text' ) {
                    const ta = el( 'textarea', { rows: '3', maxlength: '1500' } );
                    wrap.appendChild( ta );
                    get[ q.key ] = () => ( ta.value.trim() ? ta.value.trim() : undefined );
                } else if ( q.type === 'age' ) {
                    const input = el( 'input', { type: 'number', min: String( q.min ), max: String( q.max ), inputmode: 'numeric', style: 'max-width:120px' } );
                    wrap.appendChild( input );
                    wrap.style.display = 'none';
                    ageWrap = wrap;
                    get[ q.key ] = () => ( input.value ? input.value : undefined );
                }

                form.appendChild( wrap );
            } );

            const errorBox = el( 'div', { class: 'mbp-nipt-form-error', style: 'display:none', role: 'alert' } );
            form.appendChild( errorBox );
            const submitBtn = el( 'button', { type: 'submit', class: 'mbp-nipt-btn-primary', text: 'Skicka in' } );
            form.appendChild( submitBtn );

            form.addEventListener( 'submit', async ( e ) => {
                e.preventDefault();
                errorBox.style.display = 'none';

                const answers = {};
                Object.keys( get ).forEach( ( key ) => {
                    const v = get[ key ]();
                    if ( v !== undefined && v !== false ) answers[ key ] = v;
                } );

                const fail = ( msg ) => { errorBox.textContent = msg; errorBox.style.display = 'block'; };

                if ( answers.publish && ( ! answers.age || ! answers.best ) ) {
                    fail( 'Om vi får visa ditt omdöme behöver du fylla i din ålder och svara på "Vad var bäst?".' );
                    return;
                }
                const hasAnswer = Object.keys( answers ).some( ( k ) => k !== 'publish' && k !== 'age' );
                if ( ! hasAnswer ) {
                    fail( 'Svara på minst en fråga innan du skickar in.' );
                    return;
                }

                submitBtn.disabled = true;
                submitBtn.textContent = 'Skickar…';
                try {
                    const res = await fetch( API + '/nipt-process/survey/submit', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify( { token: token, answers } ),
                    } );
                    const data = await res.json().catch( () => ( {} ) );
                    if ( ! res.ok ) {
                        // 409 = redan besvarad: ladda om så att steget visas som klart.
                        if ( res.status === 409 ) { onDone(); return; }
                        fail( data.message || 'Något gick fel. Försök igen.' );
                        submitBtn.disabled = false;
                        submitBtn.textContent = 'Skicka in';
                        return;
                    }
                    surveyThanks = true;
                    onDone();
                } catch ( err ) {
                    fail( 'Kunde inte skicka in enkäten. Kontrollera din internetanslutning och försök igen.' );
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Skicka in';
                }
            } );

            section.appendChild( form );
            container.appendChild( section );
            section.focus();
        }

        /* =========================================================
           PROVTAGNING – inbäddat formulär
           ========================================================= */

        function renderSamplingForm( container, token, prefill, onDone ) {
            container.innerHTML = '';
            const section = el( 'section', { class: 'mbp-nipt-form-section', id: 'mbp-nipt-sampling-form', tabindex: '-1' } );
            section.appendChild( el( 'h2', { text: 'Rapportera din provtagning' } ) );
            section.appendChild( el( 'p', { class: 'mbp-nipt-lead', text: 'När blodprovet är taget behöver du registrera datum och tid för provtagningen. Informationen används för att koppla provet till din beställning.' } ) );

            const form = el( 'form', {} );
            const grid = el( 'div', { class: 'mbp-nipt-form-grid' } );

            const dateWrap = el( 'div', { class: 'mbp-nipt-field' } );
            dateWrap.appendChild( el( 'label', { for: 'mbp-nipt-date', text: 'Datum för provtagning *' } ) );
            const dateInput = el( 'input', { type: 'date', id: 'mbp-nipt-date', required: 'required' } );
            if ( prefill && prefill.date ) dateInput.value = prefill.date;
            dateWrap.appendChild( dateInput );

            const timeWrap = el( 'div', { class: 'mbp-nipt-field' } );
            timeWrap.appendChild( el( 'label', { for: 'mbp-nipt-time', text: 'Klockslag *' } ) );
            const timeInput = el( 'input', { type: 'time', id: 'mbp-nipt-time', required: 'required' } );
            if ( prefill && prefill.time ) timeInput.value = prefill.time;
            timeWrap.appendChild( timeInput );

            const commentWrap = el( 'div', { class: 'mbp-nipt-field full' } );
            commentWrap.appendChild( el( 'label', { for: 'mbp-nipt-comment', text: 'Kommentar (valfritt)' } ) );
            const commentInput = el( 'textarea', { id: 'mbp-nipt-comment', rows: '3' } );
            if ( prefill && prefill.comment ) commentInput.value = prefill.comment;
            commentWrap.appendChild( commentInput );

            grid.appendChild( dateWrap );
            grid.appendChild( timeWrap );
            grid.appendChild( commentWrap );
            form.appendChild( grid );

            const consentWrap = el( 'div', { class: 'mbp-nipt-consent' } );
            const consentInput = el( 'input', { type: 'checkbox', id: 'mbp-nipt-sampling-consent' } );
            consentWrap.appendChild( consentInput );
            consentWrap.appendChild( el( 'label', {
                for: 'mbp-nipt-sampling-consent',
                text: 'Jag bekräftar att blodprovet har tagits på angivet datum och klockslag.',
            } ) );
            form.appendChild( consentWrap );

            const errorBox = el( 'div', { class: 'mbp-nipt-form-error', style: 'display:none', role: 'alert' } );
            form.appendChild( errorBox );

            const submitBtn = el( 'button', { type: 'submit', class: 'mbp-nipt-btn-primary', text: 'Bekräfta provtagningen' } );
            form.appendChild( submitBtn );

            form.addEventListener( 'submit', async ( e ) => {
                e.preventDefault();
                errorBox.style.display = 'none';

                if ( ! consentInput.checked ) {
                    errorBox.textContent = 'Du måste bekräfta att provet är taget innan du kan skicka in uppgifterna.';
                    errorBox.style.display = 'block';
                    return;
                }

                submitBtn.disabled = true;
                submitBtn.textContent = 'Skickar…';

                try {
                    const res = await fetch( API + '/sampling-time/submit', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify( {
                            token: token,
                            date: dateInput.value,
                            time: timeInput.value,
                            comment: commentInput.value,
                        } ),
                    } );
                    const data = await res.json().catch( () => ( {} ) );

                    if ( ! res.ok ) {
                        errorBox.textContent = data.message || 'Något gick fel. Försök igen.';
                        errorBox.style.display = 'block';
                        submitBtn.disabled = false;
                        submitBtn.textContent = 'Bekräfta provtagningen';
                        return;
                    }

                    const box = el( 'div', {} );
                    const success = el( 'div', { class: 'mbp-nipt-alert mbp-nipt-alert-success', role: 'status', tabindex: '-1' } );
                    success.textContent = 'Din provtagning är registrerad: ' + data.date + ' kl. ' + data.time + '.';
                    box.appendChild( success );
                    box.appendChild( el( 'div', { class: 'mbp-nipt-alert mbp-nipt-alert-info', text: 'Vi inväntar nu laboratoriets analys.' } ) );
                    container.innerHTML = '';
                    container.appendChild( box );
                    success.focus();
                    onDone();
                } catch ( err ) {
                    errorBox.textContent = 'Kunde inte skicka in. Kontrollera din internetanslutning och försök igen.';
                    errorBox.style.display = 'block';
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Bekräfta provtagningen';
                }
            } );

            section.appendChild( form );
            container.appendChild( section );
            section.focus();
        }

        /* =========================================================
           FELVYER
           ========================================================= */

        function renderFatal( root, title, text, retry ) {
            root.innerHTML = '';
            const box = el( 'div', { class: 'mbp-nipt-fatal' } );
            box.appendChild( el( 'h1', { text: title } ) );
            box.appendChild( el( 'p', { text: text } ) );
            if ( retry ) {
                const btn = el( 'button', { type: 'button', class: 'mbp-nipt-btn-primary', text: 'Försök igen' } );
                btn.addEventListener( 'click', retry );
                box.appendChild( btn );
            }
            root.appendChild( box );
        }

        /* =========================================================
           INIT
           ========================================================= */

        let unreadPollTimer = null;
        let unreadVisibilityHandler = null;

        // Efter att patienten skickat in ett formulär (mobil: långt ner på sidan)
        // – rulla upp till stegindikatorn så det uppdaterade läget syns.
        function scrollToProgress() {
            const t = document.getElementById( 'mbp-nipt-steps' )
                || document.getElementById( 'mbp-nipt-page' );
            if ( t && t.scrollIntoView ) {
                t.scrollIntoView( { behavior: 'smooth', block: 'start' } );
            }
        }

        async function loadAndRender( root, token ) {
            let res, data;
            try {
                res = await fetch( API + '/nipt-process/status?token=' + encodeURIComponent( token ), { cache: 'no-store' } );
                data = await res.json().catch( () => ( {} ) );
            } catch ( err ) {
                renderFatal( root, 'Något gick fel', 'Det gick inte att hämta dina uppgifter just nu. Försök igen om en stund.', () => loadAndRender( root, token ) );
                return;
            }

            if ( ! res.ok || ! data.valid ) {
                renderFatal( root, 'Länken är ogiltig eller har gått ut', data.message || 'Kontakta oss för en ny säker länk.', null );
                return;
            }

            if ( data.closed ) {
                renderFatal( root, 'Ärendet är avslutat', 'Kontakta kundtjänst på info@niptonline.se om du behöver hjälp.', null );
                return;
            }

            if ( data.cancelled ) {
                renderFatal( root, 'Beställningen har avbrutits', 'Kontakta supporten om du behöver hjälp.', null );
                return;
            }

            const process = computeProcess( data );

            root.innerHTML = '';

            const headingSection = el( 'section', { class: 'mbp-nipt-heading' } );
            headingSection.appendChild( el( 'h1', { text: 'Din NIPT-undersökning' } ) );
            headingSection.appendChild( el( 'p', { text: 'Följ ditt test steg för steg, ' + ( data.firstName || '' ) + '.' } ) );
            root.appendChild( headingSection );

            /* ---------- Flikar: Process / Meddelanden ---------- */
            const tabBar = el( 'nav', { class: 'mbp-nipt-tabbar', role: 'tablist', 'aria-label': 'Din NIPT-undersökning' } );
            const tabProcessBtn  = el( 'button', { type: 'button', class: 'mbp-nipt-tab-btn active', role: 'tab', 'aria-selected': 'true', text: 'Process' } );
            const tabMessagesBtn = el( 'button', { type: 'button', class: 'mbp-nipt-tab-btn', role: 'tab', 'aria-selected': 'false' } );
            tabMessagesBtn.appendChild( document.createTextNode( 'Meddelanden' ) );
            const tabBadge = el( 'span', { class: 'mbp-nipt-tab-badge' } );
            tabMessagesBtn.appendChild( tabBadge );
            tabBar.appendChild( tabProcessBtn );
            tabBar.appendChild( tabMessagesBtn );
            root.appendChild( tabBar );

            const panelProcess  = el( 'div', { class: 'mbp-nipt-panel active' } );
            const panelMessages = el( 'div', { class: 'mbp-nipt-panel' } );

            function selectTab( which ) {
                const toProcess = which === 'process';
                tabProcessBtn.classList.toggle( 'active', toProcess );
                tabMessagesBtn.classList.toggle( 'active', ! toProcess );
                tabProcessBtn.setAttribute( 'aria-selected', toProcess ? 'true' : 'false' );
                tabMessagesBtn.setAttribute( 'aria-selected', toProcess ? 'false' : 'true' );
                panelProcess.classList.toggle( 'active', toProcess );
                panelMessages.classList.toggle( 'active', ! toProcess );

                if ( ! toProcess ) {
                    tabBadge.style.display = 'none';
                    fetch( API + '/nipt-process/messages/mark-read', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify( { token: token } ),
                    } ).catch( () => {} );
                }
            }
            tabProcessBtn.addEventListener( 'click', () => selectTab( 'process' ) );
            tabMessagesBtn.addEventListener( 'click', () => selectTab( 'messages' ) );

            /* ---------- Process-panel ---------- */
            panelProcess.appendChild( renderSteps( process ) );

            const formHost = el( 'div', { id: 'mbp-nipt-form-host' } );

            const onAction = ( formId, triggerBtn ) => {
                triggerBtn.disabled = true;
                triggerBtn.textContent = 'Laddar…';
                const endpoint = formId === 'hd' ? '/hd/form' : ( formId === 'survey' ? '/nipt-process/survey' : '/sampling-time/form' );
                fetch( API + endpoint + '?token=' + encodeURIComponent( token ), { cache: 'no-store' } )
                    .then( r => r.json().then( d => ( { ok: r.ok, d } ) ) )
                    .then( ( { ok, d } ) => {
                        if ( ! ok || ! d.valid ) {
                            triggerBtn.disabled = false;
                            triggerBtn.textContent = actionLabel( formId );
                            formHost.innerHTML = '';
                            formHost.appendChild( el( 'div', { class: 'mbp-nipt-alert mbp-nipt-alert-error', text: d.message || 'Kunde inte ladda formuläret. Försök igen.' } ) );
                            return;
                        }
                        triggerBtn.textContent = 'Formuläret visas nedan ↓';
                        if ( formId === 'survey' ) {
                            if ( ! d.available ) { loadAndRender( root, token ); return; }
                            renderSurveyForm( formHost, token, d.schema, () => loadAndRender( root, token ).then( scrollToProgress ) );
                        } else if ( formId === 'hd' ) {
                            renderHdForm( formHost, token, { email: d.email }, d.schema, () => loadAndRender( root, token ).then( scrollToProgress ) );
                        } else {
                            renderSamplingForm( formHost, token, { date: d.date, time: d.time, comment: d.comment }, () => loadAndRender( root, token ).then( scrollToProgress ) );
                        }
                    } )
                    .catch( () => {
                        triggerBtn.disabled = false;
                        triggerBtn.textContent = actionLabel( formId );
                        formHost.innerHTML = '';
                        formHost.appendChild( el( 'div', { class: 'mbp-nipt-alert mbp-nipt-alert-error', text: 'Kunde inte ladda formuläret. Kontrollera din internetanslutning och försök igen.' } ) );
                    } );
            };

            if ( surveyThanks ) {
                surveyThanks = false;
                panelProcess.appendChild( el( 'div', { class: 'mbp-nipt-alert mbp-nipt-alert-success', role: 'status', text: 'Tack för dina svar! De hjälper oss att förbättra tjänsten.' } ) );
            }
            panelProcess.appendChild( renderNextAction( process, onAction ) );
            if ( process.surveyInvite ) {
                const inviteCard = renderNextAction( { nextAction: process.surveyInvite }, onAction );
                panelProcess.appendChild( inviteCard );
                if ( surveyAutoOpen ) {
                    surveyAutoOpen = false;
                    const inviteBtn = inviteCard.querySelector( 'button' );
                    if ( inviteBtn ) setTimeout( () => inviteBtn.click(), 0 );
                }
            }
            panelProcess.appendChild( formHost );

            const infoGrid = el( 'section', { class: 'mbp-nipt-info-grid' } );
            infoGrid.appendChild( renderOrderInfo( data ) );
            infoGrid.appendChild( renderTimeline( process ) );
            infoGrid.appendChild( renderUpcoming( process ) );
            panelProcess.appendChild( infoGrid );

            if ( data.documents && data.documents.length ) {
                panelProcess.appendChild( renderDocuments( data.documents ) );
            }

            root.appendChild( panelProcess );

            /* ---------- Meddelanden-panel ---------- */
            function applyUnread( n ) {
                if ( n > 0 && ! panelMessages.classList.contains( 'active' ) ) {
                    tabBadge.textContent = n > 9 ? '9+' : String( n );
                    tabBadge.style.display = 'inline-flex';
                } else {
                    tabBadge.style.display = 'none';
                }
            }
            function pollUnread() {
                if ( document.visibilityState === 'hidden' ) return;
                if ( panelMessages.classList.contains( 'active' ) ) return; // står redan på fliken
                fetch( API + '/nipt-process/messages?token=' + encodeURIComponent( token ), { cache: 'no-store' } )
                    .then( r => ( r.ok ? r.json() : null ) )
                    .then( d => { if ( d && d.valid ) applyUnread( d.unreadCount || 0 ); } )
                    .catch( () => {} );
            }

            buildMessagesPanel( panelMessages, token, applyUnread );
            root.appendChild( panelMessages );

            // Håll badgen färsk – personalen kan svara medan sidan står öppen.
            if ( unreadPollTimer ) { clearInterval( unreadPollTimer ); }
            if ( unreadVisibilityHandler ) { document.removeEventListener( 'visibilitychange', unreadVisibilityHandler ); }
            unreadVisibilityHandler = pollUnread;
            unreadPollTimer = setInterval( pollUnread, 30000 );
            document.addEventListener( 'visibilitychange', unreadVisibilityHandler );

            root.appendChild( renderHelp() );
        }

        async function init() {
            const root = document.getElementById( 'mbp-nipt-root' );
            const token = qs( 'token' );

            if ( ! token ) {
                renderFatal( root, 'Länken är ogiltig eller har gått ut', 'Länken saknar en giltig kod. Kontakta oss för en ny säker länk.', null );
                return;
            }

            await loadAndRender( root, token );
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

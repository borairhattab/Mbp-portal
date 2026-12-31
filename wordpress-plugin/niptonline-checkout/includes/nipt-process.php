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
    $near_api = esc_js( home_url( '/wp-json/niptco/v1/clinics-near' ) );
    // Norsk text (bokmål) laddas bara för norska ordrar eller på niptonline.no; svenska besökare hämtar den aldrig.
    $nb_file = dirname( __DIR__ ) . '/assets/nipt-nb.js';
    $nb_src  = NIPTCO_URL . 'assets/nipt-nb.js?v=' . NIPTCO_VER . '.' . (int) @filemtime( $nb_file );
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

        /* Flikar: två kort med text (Process / Meddelanden) */
        .mbp-nipt-tabbar {
            display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px;
            max-width: 680px; margin: 4px auto 26px;
        }
        .mbp-nipt-tab-btn {
            appearance: none; cursor: pointer; font: inherit; text-align: left; position: relative;
            background: var(--nipt-surface); border: 1.5px solid var(--nipt-border); border-radius: 16px;
            padding: 13px 14px; color: var(--nipt-text); box-shadow: var(--nipt-shadow);
            display: grid; gap: 3px; min-height: 44px; min-width: 0;
        }
        .mbp-nipt-tab-btn.active { border-color: var(--nipt-primary); background: var(--nipt-primary-soft); }
        .mbp-nipt-tab-btn:focus-visible { outline: 3px solid rgba(181,103,122,.3); outline-offset: 2px; }
        .mbp-nipt-tab-title { display: flex; align-items: center; gap: 8px; font-size: 15px; font-weight: 700; }
        .mbp-nipt-tab-title svg { width: 20px; height: 20px; flex: 0 0 auto; fill: none; stroke: var(--nipt-primary); stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
        .mbp-nipt-tab-sub { font-size: 12.5px; line-height: 1.3; color: var(--nipt-text-muted); overflow-wrap: anywhere; }
        .mbp-nipt-tab-btn.has-unread .mbp-nipt-tab-sub { color: var(--nipt-primary-dark); font-weight: 600; }
        .mbp-nipt-tab-badge {
            display: none; position: absolute; top: -8px; right: -5px;
            min-width: 20px; height: 20px; padding: 0 6px; border-radius: 999px;
            background: var(--nipt-primary); color: #fff; font-size: 11.5px; font-weight: 700;
            align-items: center; justify-content: center; box-shadow: 0 2px 6px rgba(33,36,59,.2);
        }
        .mbp-nipt-panel { display: none; }
        .mbp-nipt-panel.active { display: block; }
        @media (max-width: 700px) {
            .mbp-nipt-tabbar { gap: 10px; }
            .mbp-nipt-tab-btn { padding: 12px; }
            .mbp-nipt-tab-title { font-size: 14.5px; }
            .mbp-nipt-tab-sub { font-size: 12px; }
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
                .mbp-nipt-next-action.form-open .mbp-nipt-alert-warning { display: none; }
        #mbp-nipt-form-host { scroll-margin-top: 64px; }
        .mbp-nipt-form-close {
            display: block; margin: 0 0 10px auto; padding: 6px 4px; background: none; border: 0; cursor: pointer;
            color: var(--nipt-primary-dark); font-family: inherit; font-size: 13.5px; font-weight: 600; line-height: 1.2; text-decoration: underline; text-underline-offset: 2px;
        }
        .mbp-nipt-form-close:focus-visible { outline: 2px solid var(--nipt-primary); outline-offset: 2px; border-radius: 4px; }
        .mbp-nipt-step.active.final .mbp-nipt-step-circle { background: var(--nipt-success); border-color: var(--nipt-success); color: #fff; box-shadow: 0 0 0 6px rgba(79,122,95, .14); }
        .mbp-nipt-step.active.final .mbp-nipt-step-label { color: #176d48; }
        .mbp-nipt-thanks {
            margin: 0 0 18px; padding: 18px 20px; border-radius: 16px;
            background: var(--nipt-primary-soft); border: 1px solid var(--nipt-border);
            color: var(--nipt-heading); font-size: 16px; line-height: 1.6;
        }
        .mbp-nipt-next-badge {
            display: inline-block; margin: 0 0 10px; padding: 3px 11px; border-radius: 999px;
            background: #fff1d6; color: #8a4b00; border: 1px solid #f0c987;
            font-size: 12px; font-weight: 800; letter-spacing: .02em; line-height: 1.4;
        }

        /* Mobil: vågrät rad där aktuellt steg är inzoomat, klara steg är en liten bock och
           kommande steg är små grå cirklar med namn. Hela raden ryms utan scroll. */
        @media (max-width: 700px) {
            .mbp-nipt-steps { display: flex; align-items: flex-start; margin: 6px 0 24px; }
            .mbp-nipt-step { display: flex; flex-direction: column; align-items: center; min-width: 0; padding: 0; text-align: center; }
            .mbp-nipt-step.completed { flex: 0 0 34px; margin-top: 14px; }
            .mbp-nipt-step.locked { flex: 1 1 0; margin-top: 14px; }
            .mbp-nipt-step.active { flex: 0 0 106px; }

            .mbp-nipt-step::before,
            .mbp-nipt-step:not(:last-child)::after {
                content: ""; position: absolute; top: 13px; bottom: auto; height: 2px; width: auto; background: #ebe5de; z-index: 0;
            }
            .mbp-nipt-step::before { left: 0; right: calc(50% + 14px); }
            .mbp-nipt-step:not(:last-child)::after { left: calc(50% + 14px); right: 0; }
            .mbp-nipt-step:first-child::before { display: none; }
            .mbp-nipt-step.active::before,
            .mbp-nipt-step.active:not(:last-child)::after { top: 27px; }
            .mbp-nipt-step.active::before { right: calc(50% + 28px); }
            .mbp-nipt-step.active:not(:last-child)::after { left: calc(50% + 28px); }
            .mbp-nipt-step.completed::before,
            .mbp-nipt-step.completed:not(:last-child)::after,
            .mbp-nipt-step.active::before { background: #cfd9d1; }

            .mbp-nipt-step.completed .mbp-nipt-step-circle,
            .mbp-nipt-step.locked .mbp-nipt-step-circle {
                width: 28px; height: 28px; margin: 0; border: 0; font-size: 12px;
                background: #ebe5de; color: #9d9489; box-shadow: none;
            }
            .mbp-nipt-step.completed .mbp-nipt-step-circle { color: #8c9a90; }
            .mbp-nipt-step.active .mbp-nipt-step-circle {
                width: 56px; height: 56px; margin: 0 auto 8px; font-size: 20px; border-width: 2px;
            }

            .mbp-nipt-step.completed .mbp-nipt-step-label {
                position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0,0,0,0); white-space: nowrap; border: 0;
            }
            .mbp-nipt-step.locked .mbp-nipt-step-label {
                margin-top: 6px; font-size: clamp(9px, 2.7vw, 10.5px); line-height: 1.2; font-weight: 500; color: #766d63; max-width: 100%;
                hyphens: manual;
            }
            .mbp-nipt-step.locked .mbp-nipt-step-sub { display: none; }
            .mbp-nipt-step.active .mbp-nipt-step-label {
                font-family: 'Fraunces', Georgia, serif; font-size: 14.5px; line-height: 1.2; font-weight: 600; hyphens: manual;
            }
            .mbp-nipt-step.active .mbp-nipt-step-sub { font-size: 11.5px; }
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
        .mbp-nipt-info-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; margin-top: 22px; }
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
        .mbp-nipt-msg-thread { max-height: 520px; }
        .mbp-nipt-msg-input {
            width: 100%; box-sizing: border-box; border: 1px solid #cbd5e1; border-radius: 12px; padding: 12px 14px;
            font: inherit; font-size: 15px; line-height: 1.5; color: #172033; background: #fff;
            min-height: 100px; max-height: 60vh; resize: vertical;
        }
        .mbp-nipt-msg-input:focus { border-color: var(--nipt-primary); outline: 3px solid rgba(181,103,122,.14); }
        /* Mobil: meddelandeytan går ut till skärmkanterna så att långa meddelanden får plats att läsas och skrivas */
        @media (max-width: 700px) {
            .mbp-nipt-msg-card { margin-left: -24px; margin-right: -24px; border-radius: 0; border-left: 0; border-right: 0; padding: 18px 16px; box-shadow: none; }
            .mbp-nipt-msg-thread { max-height: 70vh; gap: 14px; }
            .mbp-nipt-msg { max-width: 94%; }
            .mbp-nipt-msg-bubble { padding: 12px 14px; }
            .mbp-nipt-msg-input { min-height: 110px; }
            .mbp-nipt-msg-send { width: 100%; padding: 14px 16px; }
        }

        /* Min bokade tid (klinikbokning) */
        .mbp-nipt-book { margin-top: 18px; }
        .mbp-nipt-book h3 { margin: 0 0 12px; }
        .mbp-nipt-book-when { font-size: 20px; font-weight: 700; line-height: 1.3; margin: 0 0 2px; }
        .mbp-nipt-book-time { font-size: 15px; font-weight: 600; color: var(--nipt-primary-dark); margin: 0 0 14px; font-variant-numeric: tabular-nums; }
        .mbp-nipt-book-row { padding: 12px 0; border-top: 1px solid var(--nipt-border); }
        .mbp-nipt-book-lbl { display: block; font-size: 12px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: var(--nipt-text-muted); margin-bottom: 2px; }
        .mbp-nipt-book-name { font-weight: 600; font-size: 15px; overflow-wrap: anywhere; }
        .mbp-nipt-book-sub { color: var(--nipt-text-muted); font-size: 14px; overflow-wrap: anywhere; }
        .mbp-nipt-book-route { display: flex; align-items: center; justify-content: center; gap: 6px; min-height: 48px; margin-top: 6px; border: 1.5px solid var(--nipt-primary); border-radius: 12px; color: var(--nipt-primary-dark); font-weight: 600; font-size: 15px; text-decoration: none; }
        .mbp-nipt-book-route:focus-visible { outline: 2px solid var(--nipt-primary); outline-offset: 2px; }

        /* Provtagningsställen nära dig */
        .mbp-nipt-near { margin-top: 18px; }
        .mbp-nipt-near h3 { margin: 0 0 6px; }
        .mbp-nipt-near-start { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 0 0 12px; color: var(--nipt-text-muted); font-size: 13px; }
        .mbp-nipt-near-start strong { color: var(--nipt-text); }
        .mbp-nipt-near-pos {
            appearance: none; cursor: pointer; font: inherit; font-size: 13px; font-weight: 600;
            color: var(--nipt-primary-dark); background: var(--nipt-primary-soft); border: 1px solid var(--nipt-border);
            border-radius: 999px; padding: 6px 12px; min-height: 34px;
        }
        .mbp-nipt-near-pos:disabled { opacity: .6; cursor: default; }
        .mbp-nipt-near-item { padding: 13px 0; border-top: 1px solid var(--nipt-border); }
        .mbp-nipt-near-item:first-of-type { border-top: 0; padding-top: 2px; }
        .mbp-nipt-near-top { display: flex; justify-content: space-between; align-items: baseline; gap: 10px; }
        .mbp-nipt-near-name { font-weight: 600; font-size: 14.5px; min-width: 0; overflow-wrap: anywhere; }
        .mbp-nipt-near-dist { font-weight: 600; font-size: 13px; color: var(--nipt-primary-dark); white-space: nowrap; font-variant-numeric: tabular-nums; }
        .mbp-nipt-near-addr { color: var(--nipt-text-muted); font-size: 13.5px; margin: 1px 0 7px; }
        .mbp-nipt-near-chips { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 7px; }
        .mbp-nipt-near-chip { font-size: 12px; font-weight: 600; border-radius: 999px; padding: 2px 10px; background: var(--nipt-success-soft); color: var(--nipt-success); }
        .mbp-nipt-near-chip.tid { background: var(--nipt-warning-soft); color: #8a6416; }
        .mbp-nipt-near-chip.mob { background: #eaeef6; color: #41507a; }
        .mbp-nipt-near-hours { font-size: 13px; margin-bottom: 8px; }
        .mbp-nipt-near-hours span { color: var(--nipt-text-muted); }
        .mbp-nipt-near-links { display: flex; gap: 16px; flex-wrap: wrap; font-size: 13.5px; }
        .mbp-nipt-near-links a { color: var(--nipt-primary-dark); font-weight: 600; text-decoration: underline; text-underline-offset: 2px; }
        .mbp-nipt-near-more { width: 100%; margin-top: 8px; }
        .mbp-nipt-near-fine { font-size: 12px; color: var(--nipt-text-muted); margin: 12px 0 0; line-height: 1.5; }
        .mbp-nipt-near-fine a { color: inherit; }

        /* Paketkort (PostNord): kit på väg / provet på väg till labbet. En kolumn, ingen karta. */
        .mbp-nipt-pk { margin-top: 18px; }
        .mbp-nipt-pk h3 { margin: 0 0 4px; font-size: 18px; line-height: 1.25; }
        .mbp-nipt-pk-sub { margin: 0 0 16px; font-size: 14px; color: var(--nipt-text-muted); }
        .mbp-nipt-pk-lead { margin: 12px 0 0; font-size: 15px; line-height: 1.5; }
        .mbp-nipt-pk-trk { list-style: none; margin: 14px 0 16px; padding: 0; display: grid; grid-template-columns: repeat(3, 1fr); }
        .mbp-nipt-pk-trk li { position: relative; text-align: center; font-size: 12.5px; font-weight: 600; color: #9d9489; }
        .mbp-nipt-pk-trk li::before { content: ""; position: absolute; top: 13px; left: -50%; width: 100%; height: 3px; background: #ebe5de; z-index: 0; }
        .mbp-nipt-pk-trk li:first-child::before { display: none; }
        .mbp-nipt-pk-trk li.done::before, .mbp-nipt-pk-trk li.now::before { background: var(--nipt-success); }
        .mbp-nipt-pk-trk.warn li.now::before { background: var(--nipt-warning); }
        .mbp-nipt-pk-dot { position: relative; z-index: 1; width: 28px; height: 28px; border-radius: 50%; margin: 0 auto 7px; display: flex; align-items: center; justify-content: center; background: #ebe5de; color: #9d9489; font-size: 13px; font-weight: 700; }
        .mbp-nipt-pk-trk li.done { color: #176d48; }
        .mbp-nipt-pk-trk li.done .mbp-nipt-pk-dot { background: var(--nipt-success); color: #fff; }
        .mbp-nipt-pk-trk li.now { color: var(--nipt-primary-dark); }
        .mbp-nipt-pk-trk li.now .mbp-nipt-pk-dot { width: 34px; height: 34px; margin: -3px auto 4px; background: #fff; border: 3px solid var(--nipt-primary); color: var(--nipt-primary); box-shadow: 0 0 0 6px rgba(181, 103, 122, .12); }
        .mbp-nipt-pk-trk li.now.ok { color: #176d48; }
        .mbp-nipt-pk-trk li.now.ok .mbp-nipt-pk-dot { background: var(--nipt-success); border-color: var(--nipt-success); color: #fff; box-shadow: 0 0 0 6px rgba(79, 122, 95, .15); }
        .mbp-nipt-pk-trk.warn li.now { color: #7a5a14; }
        .mbp-nipt-pk-trk.warn li.now .mbp-nipt-pk-dot { border-color: var(--nipt-warning); color: var(--nipt-warning); box-shadow: 0 0 0 6px rgba(185, 138, 46, .14); }
        .mbp-nipt-pk-stat { border-radius: 12px; padding: 14px; background: var(--nipt-primary-soft); border: 1px solid var(--nipt-border); }
        .mbp-nipt-pk-stat.ok { background: var(--nipt-success-soft); border-color: #d3e3d8; }
        .mbp-nipt-pk-stat.warn { background: var(--nipt-warning-soft); border-color: #efdcb0; }
        .mbp-nipt-pk-stat strong { display: block; font-size: 17px; line-height: 1.3; }
        .mbp-nipt-pk-stat p { margin: 5px 0 0; font-size: 15px; line-height: 1.5; }
        .mbp-nipt-pk-when { display: block; margin-top: 6px; font-size: 13.5px; color: var(--nipt-text-muted); }
        .mbp-nipt-pk-more { margin-top: 12px; border-top: 1px solid var(--nipt-border); padding-top: 2px; }
        .mbp-nipt-pk-toggle { display: flex; align-items: center; justify-content: space-between; width: 100%; min-height: 44px; padding: 0; background: none; border: 0; font-size: 14px; font-weight: 600; color: var(--nipt-primary-dark); cursor: pointer; text-align: left; }
        .mbp-nipt-pk-toggle:focus-visible { outline: 2px solid var(--nipt-primary); outline-offset: 2px; border-radius: 6px; }
        .mbp-nipt-pk-toggle i { font-style: normal; transition: transform .15s; }
        .mbp-nipt-pk-toggle[aria-expanded="true"] i { transform: rotate(180deg); }
        .mbp-nipt-pk-ev { list-style: none; margin: 0; padding: 0 0 4px; }
        .mbp-nipt-pk-ev li { display: grid; grid-template-columns: 96px 1fr; gap: 10px; padding: 7px 0; font-size: 13.5px; border-top: 1px solid var(--nipt-border); }
        .mbp-nipt-pk-ev li:first-child { border-top: 0; }
        .mbp-nipt-pk-ev time { color: var(--nipt-text-muted); font-variant-numeric: tabular-nums; }
        .mbp-nipt-pk-ev span { min-width: 0; overflow-wrap: anywhere; }
        .mbp-nipt-pk-track { display: flex; align-items: center; justify-content: center; gap: 6px; min-height: 48px; margin-top: 14px; border: 1.5px solid var(--nipt-primary); border-radius: 12px; color: var(--nipt-primary-dark); font-weight: 600; font-size: 15px; text-decoration: none; }
        .mbp-nipt-pk-track:focus-visible { outline: 2px solid var(--nipt-primary); outline-offset: 2px; }
        @media (prefers-reduced-motion: reduce) { .mbp-nipt-pk-toggle i { transition: none; } }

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
        /* Rött kort högst upp på processidan när personalen skrivit och patienten inte öppnat Meddelanden. */
        .mbp-nipt-unread-card { display: none; margin: 0 0 18px; padding: 16px 18px; border: 1px solid #e6a3ac; border-left: 6px solid var(--nipt-error); border-radius: 14px; background: var(--nipt-error-soft); box-shadow: var(--nipt-shadow); }
        .mbp-nipt-unread-card.show { display: block; }
        .mbp-nipt-unread-card h2 { margin: 0 0 12px; color: var(--nipt-error); font-size: 18px; line-height: 1.3; font-weight: 700; }
        .mbp-nipt-unread-card button { appearance: none; border: 0; border-radius: 10px; background: var(--nipt-error); color: #fff; font: inherit; font-weight: 700; font-size: 15px; padding: 11px 20px; cursor: pointer; }
        .mbp-nipt-unread-card button:hover, .mbp-nipt-unread-card button:focus-visible { background: #962f40; }
        @media (max-width: 560px) { .mbp-nipt-unread-card button { width: 100%; } }

        /* Hjälp & footer */
        .mbp-nipt-footnote { margin: 22px 0 0; text-align: center; font-size: 11px; line-height: 1.4; color: var(--nipt-text-muted); opacity: .8; }
        .mbp-nipt-footnote a { color: inherit; }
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
        const NEAR_API = <?php echo wp_json_encode( $near_api ); ?>;
        const NB_SRC = <?php echo wp_json_encode( $nb_src ); ?>;
        const NB_HOST = /(^|\.)niptonline\.no$/i.test( window.location.hostname );
        let NB = null;          // norsk översättare (assets/nipt-nb.js), bara för norska ordrar
        let LOC = 'sv-SE';      // språk för datumformat

        function loadNb() {
            if ( NB ) return Promise.resolve();
            return new Promise( resolve => {
                const s = document.createElement( 'script' );
                s.src = NB_SRC;
                s.async = true;
                s.onload = () => {
                    if ( window.MBP_NB ) {
                        NB = window.MBP_NB;
                        LOC = NB.locale;
                        PK_DAYS.splice( 0, PK_DAYS.length, ...NB.days );
                        PK_MONTHS.splice( 0, PK_MONTHS.length, ...NB.months );
                        NB.start( document.body );
                    }
                    resolve();
                };
                s.onerror = () => resolve(); // faller tillbaka på svenska i stället för att stoppa sidan
                document.head.appendChild( s );
            } );
        }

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
            return d.toLocaleDateString( LOC, { day: 'numeric', month: 'long', year: 'numeric' } );
        }

        function fmtDateTime( iso ) {
            if ( ! iso ) return '';
            const d = new Date( iso );
            if ( isNaN( d.getTime() ) ) return iso;
            return d.toLocaleDateString( LOC, { day: 'numeric', month: 'long', year: 'numeric' } )
                + ' kl. ' + d.toLocaleTimeString( LOC, { hour: '2-digit', minute: '2-digit' } );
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
            { id: 'survey',   label: 'Feedback' },
        ];

        // Sätts när enkäten precis skickats in, så tacket överlever omladdningen av sidan.
        let surveyThanks = false;
        // Länken i enkätmejlet har ?survey=1 och öppnar enkäten direkt (en gång per sidladdning).
        let surveyAutoOpen = qs( 'survey' ) === '1';
        // ?go=1 (kortlänken i SMS): öppna nästa åtgärds formulär direkt, en gång per sidladdning.
        let goAutoOpen = qs( 'go' ) === '1';

        // Sätts av computeProcess: personalen har öppnat den inskickade hälsodeklarationen för rättelse.
        let hdCorrection = false;

        function actionLabel( formId ) {
            if ( formId === 'hd' ) return hdCorrection ? 'Rätta hälsodeklarationen' : 'Fyll i hälsodeklarationen';
            if ( formId === 'survey' ) return 'Svara på enkäten';
            return 'Rapportera provtagning';
        }

        function computeProcess( data ) {
            const hdDone = data.hd.status === 'submitted' || data.hd.status === 'deleted';
            const hdReopened = !! ( data.hd.reopened && data.hd.status === 'submitted' );
            hdCorrection = hdReopened;
            const samplingDone = data.sampling.status === 'submitted';
            const resultDone = !! data.result.deliveredAt;

            const steps = {};

            steps.kit = {
                state: data.paid ? 'completed' : 'active',
                sub: ! data.paid ? 'Väntar på betalning' : ( data.clinicTrack ? ( samplingDone ? 'Provtaget på kliniken' : 'Provtas på kliniken' ) : ( data.kitShipped ? 'Test-kit skickat' : 'Förbereds för leverans' ) ),
            };
            steps.hd = {
                state: hdDone ? 'completed' : ( data.paid ? 'active' : 'locked' ),
                sub: hdReopened ? 'Öppen för rättelse' : ( hdDone ? 'Inskickad' : 'Väntar på dig' ),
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
            // Enkäten (steg 5 + kortet) visas först när personalen skickat den, eller när den är besvarad.
            const surveyShown = surveyDone || !! ( data.survey && data.survey.sent );
            steps.survey = {
                state: surveyDone ? 'completed' : ( resultDone && surveyShown ? 'active' : 'locked' ),
                sub: surveyDone ? 'Tack!' : ( resultDone && surveyShown ? '' : 'Ej tillgängligt än' ),
            };
            // Utan steg 5 är Provsvar sista steget: aktivt (stor cirkel med bock) tills enkäten skickas.
            if ( resultDone && ! surveyShown ) { steps.result.state = 'active'; steps.result.final = true; }
            const surveyInvite = ( resultDone && ! surveyDone && surveyShown ) ? {
                kind: 'action', icon: 'survey', formId: 'survey',
                title: 'Din åsikt gör oss bättre',
                text: 'Kvaliteten på vår tjänst är helt beroende av våra patienters upplevelser och vi strävar ständigt efter att bli bättre. Därför skulle vi uppskatta om du kunde svara på ett par snabba frågor. Alla frågor är valfria och dina svar är anonyma.',
                buttonLabel: 'Svara på enkäten',
            } : null;

            // Provsvars-PDF uppladdad av personalen: hämtas på den här sidan (se renderDeliveryCard).
            const pdfAvail = !! ( data.delivery && data.delivery.pdf && data.delivery.pdf.available );

            let nextAction;
            if ( hdReopened ) {
                nextAction = {
                    kind: 'action', icon: 'hd', formId: 'hd', badge: 'Viktigt!',
                    title: 'Rätta din hälsodeklaration',
                    text: 'Vi har öppnat din hälsodeklaration så att du kan se och rätta dina svar. Dina tidigare svar är redan ifyllda. Kontrollera dem och skicka in igen, så ersätter det nya svaret det gamla.',
                    buttonLabel: 'Rätta hälsodeklarationen',
                };
            } else if ( pdfAvail ) {
                nextAction = {
                    kind: 'info', icon: 'result',
                    title: 'Ditt provsvar är klart',
                    text: 'Ditt provsvar finns att ladda ner här på sidan, se rutan nedan.',
                    textBold: 'Du behöver ditt personnummer, 10 siffror utan bindestreck.',
                };
            } else if ( resultDone ) {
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
                    kind: 'action', icon: 'sampling', formId: 'sampling', badge: 'Viktigt!',
                    title: 'Rapportera din provtagning',
                    text: 'Det är mycket viktigt att du rapporterar provtagningsdag här i portalen. Informationen används för att koppla provet till din beställning.',
                    buttonLabel: 'Rapportera provtagning',
                };
            } else if ( data.paid ) {
                nextAction = {
                    kind: 'action', icon: 'hd', formId: 'hd', badge: 'Viktigt!',
                    title: 'Fyll i din hälsodeklaration',
                    text: 'Det är viktigt att du fyller i din hälsodeklaration i god tid innan du går till provtagning. Det tar bara ett par minuter.',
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
            if ( data.kitShipped && ! data.clinicTrack ) timeline.push( { done: true, current: false, label: 'Test-kit skickat', date: null } );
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
            if ( ! surveyDone && surveyShown ) upcoming.push( 'Din åsikt gör oss bättre (valfritt)' );

            return { steps, nextAction, surveyInvite, timeline, upcoming, surveyShown };
        }

        /* =========================================================
           RENDERING
           ========================================================= */

        // Steg 5 (Feedback) visas först när enkäten skickats eller besvarats.
        function visibleStepDefs( process ) {
            return STEP_DEFS.filter( d => d.id !== 'survey' || process.surveyShown );
        }

        function renderSteps( process ) {
            const list = el( 'ol', { class: 'mbp-nipt-steps', id: 'mbp-nipt-steps', 'aria-label': 'Din NIPT-undersökning' } );
            const defs = visibleStepDefs( process );
            list.style.gridTemplateColumns = 'repeat(' + defs.length + ', 1fr)';
            defs.forEach( ( def, i ) => {
                const s = process.steps[ def.id ];
                const li = el( 'li', { class: 'mbp-nipt-step ' + s.state + ( s.final ? ' final' : '' ) } );
                if ( s.state === 'active' ) li.setAttribute( 'aria-current', 'step' );
                if ( s.state === 'completed' ) li.setAttribute( 'title', def.label + ', klart' );
                const circle = el( 'div', { class: 'mbp-nipt-step-circle' } );
                circle.textContent = ( s.state === 'completed' || s.final ) ? '✓' : String( i + 1 );
                li.appendChild( circle );
                const labelWrap = el( 'span', { class: 'mbp-nipt-step-label', text: def.label.replace( 'Hälsodeklaration', 'Hälso\u00ADdeklaration' ).replace( 'Provtagning', 'Prov\u00ADtagning' ).replace( 'Provsvar', 'Prov\u00ADsvar' ) } );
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

        /* =========================================================
           PROVTAGNINGSSTÄLLEN NÄRA DIG
           Startpunkt: patientens postnummer (slås upp lokalt på niptonline.se, ingen extern geokodare)
           eller webbläsarens position om patienten själv trycker på knappen. Posten visas bara om
           servern kan svara; vid fel visas ingenting alls (kortet är extra, inte nödvändigt).
           ========================================================= */
        function renderNearestClinics( postcode ) {
            const card = el( 'section', { class: 'mbp-nipt-card mbp-nipt-near', 'aria-label': 'Provtagningsställen nära dig' } );
            card.style.display = 'none';
            let mode = 'postcode';
            let showAll = false;
            let last = null;

            function fmtKm( km ) {
                const v = km < 10 ? km.toFixed( 1 ) : String( Math.round( km ) );
                return v.replace( '.', ',' ) + ' km';
            }

            function ask( body ) {
                return fetch( NEAR_API, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify( body ),
                    cache: 'no-store',
                } ).then( r => r.json().catch( () => ( {} ) ) );
            }

            function draw( note ) {
                card.innerHTML = '';
                card.appendChild( el( 'h3', { text: 'Provtagningsställen nära dig' } ) );

                const start = el( 'p', { class: 'mbp-nipt-near-start' } );
                const startText = el( 'span' );
                if ( last.mode === 'position' ) {
                    startText.appendChild( document.createTextNode( 'Utgår från din position' ) );
                } else {
                    startText.appendChild( document.createTextNode( 'Utgår från ditt postnummer: ' ) );
                    startText.appendChild( el( 'strong', { text: last.label } ) );
                }
                start.appendChild( startText );
                if ( last.mode === 'position' ) {
                    const back = el( 'button', { type: 'button', class: 'mbp-nipt-near-pos', text: 'Använd mitt postnummer' } );
                    back.addEventListener( 'click', () => { load( 'postcode' ); } );
                    start.appendChild( back );
                } else if ( navigator.geolocation ) {
                    const pos = el( 'button', { type: 'button', class: 'mbp-nipt-near-pos', text: 'Använd min position' } );
                    pos.addEventListener( 'click', () => {
                        pos.disabled = true;
                        pos.textContent = 'Hämtar position…';
                        navigator.geolocation.getCurrentPosition(
                            ( p ) => { load( 'position', p.coords.latitude, p.coords.longitude ); },
                            () => { draw( 'Kunde inte hämta din position. Kontrollera att webbplatsen får använda platsen i webbläsaren.' ); },
                            { enableHighAccuracy: false, timeout: 10000, maximumAge: 60000 }
                        );
                    } );
                    start.appendChild( pos );
                }
                card.appendChild( start );
                if ( note ) card.appendChild( el( 'p', { class: 'mbp-nipt-near-fine', role: 'status', text: note } ) );

                const list = el( 'div' );
                const shown = last.clinics.slice( 0, showAll ? 8 : 3 );
                shown.forEach( c => {
                    const item = el( 'div', { class: 'mbp-nipt-near-item' } );
                    const top = el( 'div', { class: 'mbp-nipt-near-top' } );
                    top.appendChild( el( 'span', { class: 'mbp-nipt-near-name', text: c.name } ) );
                    top.appendChild( el( 'span', { class: 'mbp-nipt-near-dist', text: fmtKm( c.distanceKm ) } ) );
                    item.appendChild( top );
                    item.appendChild( el( 'div', { class: 'mbp-nipt-near-addr', text: [ c.addr, [ c.zip, c.ort ].filter( Boolean ).join( ' ' ) ].filter( Boolean ).join( ', ' ) } ) );

                    const chips = el( 'div', { class: 'mbp-nipt-near-chips' } );
                    ( c.booking || [] ).forEach( b => chips.appendChild( el( 'span', { class: 'mbp-nipt-near-chip' + ( b === 'Tidsbokning' ? ' tid' : '' ), text: b } ) ) );
                    if ( c.mobile ) chips.appendChild( el( 'span', { class: 'mbp-nipt-near-chip mob', text: 'Mobil enhet' } ) );
                    if ( chips.childNodes.length ) item.appendChild( chips );

                    const hours = el( 'div', { class: 'mbp-nipt-near-hours' } );
                    if ( c.hours ) {
                        hours.appendChild( el( 'span', { text: 'Öppet: ' } ) );
                        hours.appendChild( document.createTextNode( c.hours ) );
                    } else {
                        hours.appendChild( el( 'span', { text: 'Kontakta mottagningen för öppettider' } ) );
                    }
                    item.appendChild( hours );

                    const links = el( 'div', { class: 'mbp-nipt-near-links' } );
                    if ( c.mapUrl ) links.appendChild( el( 'a', { href: c.mapUrl, target: '_blank', rel: 'noopener', text: 'Visa på kartan' } ) );
                    if ( c.bookUrl ) links.appendChild( el( 'a', { href: c.bookUrl, target: '_blank', rel: 'noopener noreferrer', text: 'Boka tid' } ) );
                    if ( c.phone ) links.appendChild( el( 'a', { href: 'tel:' + ( c.tel || c.phone ).replace( /[^+\d]/g, '' ), text: c.phone } ) );
                    if ( links.childNodes.length ) item.appendChild( links );
                    list.appendChild( item );
                } );
                card.appendChild( list );

                if ( last.clinics.length > 3 ) {
                    const more = el( 'button', { type: 'button', class: 'mbp-nipt-near-pos mbp-nipt-near-more', text: showAll ? 'Visa färre' : 'Visa fler' } );
                    more.addEventListener( 'click', () => { showAll = ! showAll; draw(); } );
                    card.appendChild( more );
                }

                card.appendChild( el( 'p', { class: 'mbp-nipt-near-fine', text: 'Avstånden är fågelvägen' + ( last.mode === 'postcode' ? ' från mitten av ditt postnummerområde' : '' ) + '. Kontrollera öppettider och bokningskrav hos mottagningen innan du åker.' } ) );
                card.style.display = '';
            }

            function load( how, lat, lng ) {
                mode = how;
                const body = how === 'position' ? { lat: lat, lng: lng } : { postcode: postcode };
                return ask( body ).then( d => {
                    if ( ! d || ! d.ok || ! d.clinics || ! d.clinics.length ) {
                        // Position gick inte att använda: stanna kvar på postnummerläget om vi redan har en lista.
                        if ( last ) { draw( 'Kunde inte hämta provtagningsställen just nu.' ); }
                        return;
                    }
                    last = d;
                    draw();
                } ).catch( () => { if ( last ) draw( 'Kunde inte hämta provtagningsställen just nu.' ); } );
            }

            if ( /^\d{5}$/.test( postcode || '' ) ) load( 'postcode' );
            return card;
        }

        /* =========================================================
           Min bokade tid: tid hos kliniken (satt av personalen eller kliniken), kliniknamn, adress, vårdgivare och vägbeskrivning.
           Vägbeskrivningen är en vanlig Google Maps-länk med bara klinikens adress: patientens adress skickas inte.
           ========================================================= */
        function renderBookingCard( b ) {
            const m = /^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})/.exec( b.at || '' );
            if ( ! m ) return null;
            const card = el( 'section', { class: 'mbp-nipt-card mbp-nipt-book', 'aria-label': 'Min bokade tid' } );
            card.appendChild( el( 'h3', { text: 'Min bokade tid' } ) );
            const day = new Date( Date.UTC( +m[1], +m[2] - 1, +m[3] ) );
            let when = day.toLocaleDateString( LOC, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' } );
            when = when.charAt( 0 ).toUpperCase() + when.slice( 1 );
            card.appendChild( el( 'p', { class: 'mbp-nipt-book-when', text: when } ) );
            card.appendChild( el( 'p', { class: 'mbp-nipt-book-time', text: 'kl. ' + m[4] + '.' + m[5] } ) );

            const place = el( 'div', { class: 'mbp-nipt-book-row' } );
            place.appendChild( el( 'span', { class: 'mbp-nipt-book-lbl', text: 'Klinik' } ) );
            place.appendChild( el( 'div', { class: 'mbp-nipt-book-name', text: b.clinic } ) );
            if ( b.address ) place.appendChild( el( 'div', { class: 'mbp-nipt-book-sub', text: b.address } ) );
            card.appendChild( place );

            if ( b.providers && b.providers.length ) {
                const prov = el( 'div', { class: 'mbp-nipt-book-row' } );
                prov.appendChild( el( 'span', { class: 'mbp-nipt-book-lbl', text: 'Vårdgivare' } ) );
                b.providers.forEach( p => {
                    const line = el( 'div', { class: 'mbp-nipt-book-name' } );
                    line.appendChild( document.createTextNode( p.name + ' ' ) );
                    line.appendChild( el( 'span', { class: 'mbp-nipt-book-sub', text: p.title } ) );
                    prov.appendChild( line );
                } );
                card.appendChild( prov );
            }

            const dest = b.address ? b.address + ', ' + ( b.country === 'NO' ? 'Norge' : 'Sverige' ) : b.clinic;
            const a = el( 'a', { class: 'mbp-nipt-book-route', href: 'https://www.google.com/maps/dir/?api=1&travelmode=driving&destination=' + encodeURIComponent( dest ), target: '_blank', rel: 'noopener noreferrer' } );
            a.appendChild( document.createTextNode( 'Vägbeskrivning ' ) );
            a.appendChild( el( 'span', { text: '↗', 'aria-hidden': 'true' } ) );
            card.appendChild( a );
            card.appendChild( el( 'p', { class: 'mbp-nipt-near-fine', text: 'Vägbeskrivningen öppnas i Google Maps i en ny flik.' } ) );
            return card;
        }

        /* =========================================================
           Paketkort (PostNord). Servern (mbp_pnp_build) har redan översatt status till
           steg, rubrik och text; här ritas bara kortet. Kit och retur visas aldrig samtidigt.
           ========================================================= */
        const PK_DAYS = [ 'sön', 'mån', 'tis', 'ons', 'tors', 'fre', 'lör' ];
        const PK_MONTHS = [ 'jan', 'feb', 'mars', 'apr', 'maj', 'juni', 'juli', 'aug', 'sep', 'okt', 'nov', 'dec' ];

        // "2026-12-02T08:59:37" (svensk lokal tid från PostNord) -> "tis 2 dec 08:59". Tolkas för hand så att tidszon inte flyttar tiden.
        function fmtPkTime( iso ) {
            const m = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec( iso || '' );
            if ( ! m ) return '';
            const wd = new Date( Date.UTC( +m[1], +m[2] - 1, +m[3] ) ).getUTCDay();
            return PK_DAYS[ wd ] + ' ' + ( +m[3] ) + ' ' + PK_MONTHS[ +m[2] - 1 ] + ' ' + m[4] + ':' + m[5];
        }

        function renderPackageCard( pkg ) {
            const isKit = pkg.phase === 'kit';
            const card = el( 'section', { class: 'mbp-nipt-card mbp-nipt-pk', 'aria-label': isKit ? 'Ditt test-kit' : 'Följ ditt blodprovs väg till labbet' } );
            card.appendChild( el( 'h3', { text: isKit ? 'Ditt test-kit' : 'Följ ditt blodprovs väg till labbet' } ) );
            if ( isKit ) card.appendChild( el( 'p', { class: 'mbp-nipt-pk-sub', text: 'Skickas med PostNord Home Small Prio' } ) );

            if ( pkg.wait ) {
                card.appendChild( el( 'p', { class: 'mbp-nipt-pk-lead', text: 'Här följer du provet när du lämnat in det. Du behöver inte göra något förrän du har tagit provet.' } ) );
                return card;
            }

            const trk = el( 'ol', { class: 'mbp-nipt-pk-trk' + ( pkg.warn ? ' warn' : '' ), 'aria-label': 'Var paketet är' } );
            ( pkg.steps || [] ).forEach( ( label, i ) => {
                const cls = i < pkg.now ? 'done' : ( i === pkg.now ? 'now' + ( pkg.ok ? ' ok' : '' ) : '' );
                const mark = ( cls === 'done' || cls.indexOf( 'ok' ) > -1 ) ? '✓' : String( i + 1 );
                const li = el( 'li', { class: cls }, [ el( 'div', { class: 'mbp-nipt-pk-dot', text: mark } ), document.createTextNode( label ) ] );
                if ( i === pkg.now ) li.setAttribute( 'aria-current', 'step' );
                trk.appendChild( li );
            } );
            card.appendChild( trk );

            const stat = el( 'div', { class: 'mbp-nipt-pk-stat' + ( pkg.ok ? ' ok' : '' ) + ( pkg.warn ? ' warn' : '' ), role: 'status' } );
            stat.appendChild( el( 'strong', { text: pkg.head } ) );
            if ( pkg.body ) stat.appendChild( el( 'p', { text: pkg.body } ) );
            const when = pkg.whenAt ? fmtPkTime( pkg.whenAt ) : '';
            if ( when ) stat.appendChild( el( 'span', { class: 'mbp-nipt-pk-when', text: pkg.whenPrefix + ': ' + when } ) );
            card.appendChild( stat );

            if ( pkg.events && pkg.events.length > 1 ) {
                const more = el( 'div', { class: 'mbp-nipt-pk-more' } );
                const btn = el( 'button', { type: 'button', class: 'mbp-nipt-pk-toggle', 'aria-expanded': 'false' }, [ el( 'span', { text: 'Visa alla händelser' } ), el( 'i', { text: '▾', 'aria-hidden': 'true' } ) ] );
                const list = el( 'ul', { class: 'mbp-nipt-pk-ev' } );
                list.hidden = true;
                pkg.events.forEach( e => {
                    list.appendChild( el( 'li', {}, [ el( 'time', { text: fmtPkTime( e.at ) } ), el( 'span', { text: e.text } ) ] ) );
                } );
                btn.addEventListener( 'click', () => {
                    const open = btn.getAttribute( 'aria-expanded' ) !== 'true';
                    btn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
                    list.hidden = ! open;
                } );
                more.appendChild( btn );
                more.appendChild( list );
                card.appendChild( more );
            }

            if ( pkg.trackUrl ) {
                const a = el( 'a', { class: 'mbp-nipt-pk-track', href: pkg.trackUrl, target: '_blank', rel: 'noopener noreferrer' } );
                a.appendChild( document.createTextNode( 'Spåra ditt paket hos PostNord ' ) );
                a.appendChild( el( 'span', { text: '↗', 'aria-hidden': 'true' } ) );
                card.appendChild( a );
            }
            card.appendChild( el( 'p', { class: 'mbp-nipt-near-fine', text: 'Statusen kommer från PostNord och kan ligga några minuter efter.' } ) );
            return card;
        }

        function renderNextAction( process, onAction ) {
            const na = process.nextAction;
            const card = el( 'section', {
                class: 'mbp-nipt-next-action' + ( na.kind === 'info' ? ' is-info' : '' ),
                'aria-live': 'polite',
            } );
            card.appendChild( el( 'div', { class: 'mbp-nipt-next-icon' }, [ nextActionIcon( na.icon ) ] ) );
            const body = el( 'div', {} );
            if ( na.badge ) body.appendChild( el( 'span', { class: 'mbp-nipt-next-badge', text: na.badge } ) );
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

        /* Provsvars-PDF: hämtas med personnumret. Filen kommer från niptonline.se (proxy), aldrig från en annan domän. */
        /* Läsläge: patienten kan granska sina inskickade hälsodeklarationssvar (personnumret maskat av servern).
           Rättelse görs av personalen som öppnar deklarationen (se hdCorrection). */
        function renderHdReviewCard( token, submittedAt, canEdit, onEdit ) {
            const card = el( 'section', { class: 'mbp-nipt-next-action is-info', 'aria-live': 'polite' } );
            card.appendChild( el( 'div', { class: 'mbp-nipt-next-icon' }, [ nextActionIcon( 'hd' ) ] ) );
            const body = el( 'div', {} );
            body.appendChild( el( 'h2', { text: 'Din hälsodeklaration' } ) );
            body.appendChild( el( 'p', { text: 'Du har skickat in din hälsodeklaration' + ( submittedAt ? ' ' + fmtDateTime( submittedAt ) : '' ) + '. Här kan du läsa igenom dina svar.' } ) );
            const btn = el( 'button', { type: 'button', class: 'mbp-nipt-btn-primary', text: 'Granska mina svar' } );
            const out = el( 'div', { style: 'margin-top:14px' } );
            body.appendChild( btn );
            if ( canEdit ) {
                // Personalen har tillåtit att patienten rättar själv: öppnar samma formulär som rättelsen (svaren ifyllda).
                const editBtn = el( 'button', { type: 'button', class: 'mbp-nipt-btn-primary', style: 'margin-left:10px;', text: 'Rätta mina svar', 'data-label': 'Rätta mina svar' } );
                editBtn.addEventListener( 'click', () => onEdit( editBtn ) );
                body.appendChild( editBtn );
            }
            body.appendChild( out );
            let open = false;
            btn.addEventListener( 'click', () => {
                if ( open ) { out.innerHTML = ''; open = false; btn.textContent = 'Granska mina svar'; return; }
                btn.disabled = true;
                btn.textContent = 'Laddar…';
                fetch( API + '/hd/answers?token=' + encodeURIComponent( token ), { cache: 'no-store' } )
                    .then( r => r.json().then( d => ( { ok: r.ok, d } ) ) )
                    .then( ( { ok, d } ) => {
                        btn.disabled = false;
                        out.innerHTML = '';
                        if ( ! ok || ! d.valid ) {
                            btn.textContent = 'Granska mina svar';
                            out.appendChild( el( 'div', { class: 'mbp-nipt-alert mbp-nipt-alert-error', text: d.message || 'Kunde inte hämta dina svar. Försök igen.' } ) );
                            return;
                        }
                        open = true;
                        btn.textContent = 'Dölj mina svar';
                        ( d.sections || [] ).forEach( ( sec ) => {
                            out.appendChild( el( 'h3', { style: 'font-size:15px;margin:16px 0 6px;color:#21243b;', text: sec.title } ) );
                            const dl = el( 'dl', { style: 'margin:0' } );
                            ( sec.rows || [] ).forEach( ( row ) => {
                                const item = el( 'div', { style: 'padding:8px 0;border-top:1px solid #e6edf0;' } );
                                item.appendChild( el( 'dt', { style: 'font-size:13px;color:var(--nipt-text-muted);margin:0 0 2px;', text: row.label } ) );
                                item.appendChild( el( 'dd', { style: 'margin:0;font-size:15px;font-weight:600;color:#21243b;word-break:break-word;', text: row.value } ) );
                                dl.appendChild( item );
                            } );
                            out.appendChild( dl );
                        } );
                        out.appendChild( el( 'p', { style: 'margin-top:16px;font-size:14px;', text: canEdit
                            ? 'Hittar du något som är fel? Tryck på Rätta mina svar ovan.'
                            : 'Hittar du något som är fel? Skriv till oss under fliken Meddelanden, så öppnar vi hälsodeklarationen så att du kan rätta den.' } ) );
                    } )
                    .catch( () => {
                        btn.disabled = false;
                        btn.textContent = 'Granska mina svar';
                        out.innerHTML = '';
                        out.appendChild( el( 'div', { class: 'mbp-nipt-alert mbp-nipt-alert-error', text: 'Kunde inte hämta dina svar. Kontrollera din internetanslutning och försök igen.' } ) );
                    } );
            } );
            card.appendChild( body );
            return card;
        }

        function renderDeliveryCard( token, delivery, kind ) {
            // kind: 'remiss' = allmänremiss (egen väg och eget spärrfack), annars provsvars-PDF:en.
            const isRemiss = kind === 'remiss';
            const cfg = isRemiss
                ? { title: 'Din remiss', intro: 'Skriv in ditt personnummer och tryck på knappen för att ladda ner din remiss.', btn: 'Tryck här för att ladda ner din remiss',
                    endpoint: <?php echo wp_json_encode( home_url( '/wp-json/niptco/v1/nipt-remiss' ) ); ?>, file: 'remiss.pdf', done: 'Din remiss har laddats ner. Hittar du den inte, kolla mappen Hämtade filer.', id: 'mbp-nipt-dl-pnr-remiss' }
                : { title: 'Hämta ditt provsvar', intro: 'Ditt provsvar finns här som en PDF-fil. Skriv in ditt personnummer, 10 siffror utan bindestreck, för att ladda ner den.', btn: 'Ladda ner provsvar',
                    endpoint: <?php echo wp_json_encode( home_url( '/wp-json/niptco/v1/nipt-pdf' ) ); ?>, file: 'provsvar.pdf', done: 'Ditt provsvar har laddats ner. Hittar du det inte, kolla mappen Hämtade filer.', id: 'mbp-nipt-dl-pnr' };
            const card = el( 'section', { class: 'mbp-nipt-next-action', 'aria-live': 'polite' } );
            card.appendChild( el( 'div', { class: 'mbp-nipt-next-icon' }, [ nextActionIcon( 'hd' ) ] ) );
            const body = el( 'div', {} );
            body.appendChild( el( 'h2', { text: cfg.title } ) );

            if ( delivery.locked ) {
                body.appendChild( el( 'p', { text: 'Nedladdningen är spärrad efter flera felaktiga försök. Kontakta oss så hjälper vi dig.' } ) );
                body.appendChild( el( 'div', { class: 'mbp-nipt-alert mbp-nipt-alert-warning', text: '⚠ Skriv till oss under fliken Meddelanden, så låser vi upp den.' } ) );
                card.appendChild( body );
                return card;
            }

            body.appendChild( el( 'p', { text: cfg.intro } ) );
            const field = el( 'div', { class: 'mbp-nipt-field', style: 'max-width:320px;margin-bottom:12px;' } );
            field.appendChild( el( 'label', { for: cfg.id, text: 'Personnummer (10 siffror, utan bindestreck)' } ) );
            const input = el( 'input', { id: cfg.id, type: 'text', inputmode: 'numeric', autocomplete: 'off', maxlength: '13', placeholder: 'ÅÅMMDDNNNN' } );
            field.appendChild( input );
            body.appendChild( field );
            const btn = el( 'button', { type: 'button', class: 'mbp-nipt-btn-primary', text: cfg.btn } );
            const msg = el( 'div', { role: 'alert' } );
            body.appendChild( btn );
            body.appendChild( msg );

            function showMsg( kind, text ) {
                msg.className = 'mbp-nipt-alert mbp-nipt-alert-' + kind;
                msg.textContent = text;
            }
            function reset() { btn.disabled = false; btn.textContent = cfg.btn; }

            function download() {
                msg.className = ''; msg.textContent = '';
                const pnr = input.value.replace( /[\s-]/g, '' );
                if ( ! ( NB ? NB.pnrRe : /^(\d{10}|\d{12})$/ ).test( pnr ) ) { showMsg( 'error', 'Ange ditt personnummer med 10 siffror, utan bindestreck.' ); input.focus(); return; }
                btn.disabled = true; btn.textContent = 'Hämtar…';
                fetch( cfg.endpoint, {
                    method: 'POST', headers: { 'Content-Type': 'application/json' }, cache: 'no-store',
                    body: JSON.stringify( { token: token, pnr: pnr } ),
                } ).then( async r => {
                    const ct = r.headers.get( 'content-type' ) || '';
                    if ( r.ok && ct.indexOf( 'application/pdf' ) === 0 ) {
                        const blob = await r.blob();
                        const url = URL.createObjectURL( blob );
                        const a = document.createElement( 'a' );
                        // Remissen heter som servern säger (remiss-<ordernummer>.pdf).
                        const named = isRemiss && /filename="([^"]+)"/.exec( r.headers.get( 'content-disposition' ) || '' );
                        a.href = url; a.download = named ? named[1] : cfg.file;
                        document.body.appendChild( a ); a.click(); a.remove();
                        setTimeout( () => URL.revokeObjectURL( url ), 60000 );
                        input.value = '';
                        showMsg( 'success', cfg.done );
                        reset();
                        return;
                    }
                    const d = await r.json().catch( () => ( {} ) );
                    if ( r.status === 423 ) { loadAndRender( document.getElementById( 'mbp-nipt-root' ), token ); return; }
                    showMsg( r.status === 403 ? 'error' : 'warning', d.message || 'Något gick fel. Försök igen.' );
                    reset();
                } ).catch( () => { showMsg( 'error', 'Det gick inte att hämta filen. Kontrollera din internetanslutning och försök igen.' ); reset(); } );
            }
            btn.addEventListener( 'click', download );
            input.addEventListener( 'keydown', e => { if ( e.key === 'Enter' ) download(); } );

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
                data.clinicTrack ? [ 'Provtagning', 'På kliniken' ] : [ 'Leveransstatus', data.kitShipped ? 'Skickad' : 'Förbereds' ],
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
            const section = el( 'section', { class: 'mbp-nipt-card mbp-nipt-msg-card' } );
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
            const textarea = el( 'textarea', { rows: '4', class: 'mbp-nipt-msg-input', placeholder: 'Skriv ditt meddelande här…', 'aria-label': 'Meddelande till din läkare' } );
            // Växer medan man skriver (upp till 60 % av skärmhöjden, sedan scroll i rutan). Går också att dra större på dator.
            textarea.addEventListener( 'input', () => {
                textarea.style.height = 'auto';
                textarea.style.height = Math.min( textarea.scrollHeight + 2, window.innerHeight * 0.6 ) + 'px';
            } );
            form.appendChild( textarea );

            const errorBox = el( 'div', { class: 'mbp-nipt-form-error', style: 'display:none', role: 'alert' } );
            form.appendChild( errorBox );

            const submitBtn = el( 'button', { type: 'submit', class: 'mbp-nipt-btn-primary mbp-nipt-msg-send', style: 'margin-top:10px;', text: 'Skicka meddelande' } );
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
                btn.dataset.value = String( value );
                btn.addEventListener( 'click', () => {
                    currentValueHolder.value = value;
                    group.querySelectorAll( '.mbp-nipt-choice' ).forEach( b => b.classList.remove( 'selected' ) );
                    btn.classList.add( 'selected' );
                    if ( onPick ) onPick( value );
                } );
                group.appendChild( btn );
            } );
            // Väljer ett värde som om patienten klickat (används när tidigare svar fylls i vid rättelse).
            group.pick = ( v ) => {
                const b = Array.prototype.find.call( group.querySelectorAll( '.mbp-nipt-choice' ), x => x.dataset.value === String( v ) );
                if ( b ) b.click();
            };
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
            const earliest = p2( d.getUTCDate() ) + '-' + p2( d.getUTCMonth() + 1 ) + '-' + String( d.getUTCFullYear() );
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

                const pretty = new Intl.DateTimeFormat( LOC, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' } ).format( new Date( ga.utc ) );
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

                let followupWrap = null, followupHolder = null, followupWarningWrap = null, followupGroup = null;
                if ( field.yes_followup ) {
                    followupHolder = { value: '' };
                    followupWrap = el( 'div', { style: 'display:none;margin-top:10px' } );
                    followupWrap.appendChild( el( 'div', { style: 'font-size:12.5px;font-weight:600;color:#3a4a50;margin-bottom:6px', text: field.yes_followup.label } ) );
                    if ( field.yes_followup.warnings ) followupWarningWrap = el( 'div', { class: 'mbp-nipt-warning', style: 'display:none' } );
                    followupGroup = renderChoiceGroup( followupWrap, field.yes_followup.options, followupHolder, ( fuValue ) => {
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

                const mainGroup = renderChoiceGroup( wrap, YESNO, holder, ( value ) => {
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
                values.__apply.push( ( a ) => {
                    if ( ! a[ field.key ] ) return;
                    mainGroup.pick( a[ field.key ] );
                    if ( a[ field.key ] !== 'ja' ) return;
                    if ( followupGroup && a[ field.yes_followup.key ] ) followupGroup.pick( a[ field.yes_followup.key ] );
                    const info = a[ field.key + '_info' ];
                    if ( info ) { infoInput.value = info; infoHolder.value = info; }
                } );
            } else if ( field.type === 'radio' ) {
                // Följdfråga som bara visas för ett visst val (t.ex. 2 foster → "Vet du om fostren har varsin moderkaka?").
                let vfWrap = null, vfHolder = null, vfGroup = null;
                if ( field.value_followup ) {
                    vfHolder = { value: '' };
                    vfWrap = el( 'div', { style: 'display:none;margin-top:12px' } );
                    vfWrap.appendChild( el( 'div', { style: 'font-size:13px;font-weight:600;margin-bottom:6px', text: field.value_followup.label + ' *' } ) );
                    vfGroup = renderChoiceGroup( vfWrap, field.value_followup.options, vfHolder );
                    values.__holders[ field.value_followup.key ] = vfHolder;
                }
                const radioGroup = renderChoiceGroup( wrap, field.options, holder, ( v ) => {
                    if ( ! vfWrap ) return;
                    const show = v === field.value_followup.when;
                    vfWrap.style.display = show ? 'block' : 'none';
                    if ( ! show ) { vfHolder.value = ''; vfWrap.querySelectorAll( 'button' ).forEach( b => b.classList.remove( 'selected' ) ); }
                } );
                if ( vfWrap ) wrap.appendChild( vfWrap );
                values.__apply.push( ( a ) => {
                    if ( a[ field.key ] === undefined || a[ field.key ] === '' ) return;
                    radioGroup.pick( a[ field.key ] );
                    if ( vfGroup && a[ field.value_followup.key ] ) vfGroup.pick( a[ field.value_followup.key ] );
                } );
            } else if ( field.type === 'select' ) {
                const select = el( 'select', {} );
                field.options.forEach( o => select.appendChild( el( 'option', { value: o, text: o } ) ) );
                select.value = field.options[ 0 ];
                select.addEventListener( 'change', () => { holder.value = select.value; } );
                holder.value = field.options[ 0 ];
                wrap.appendChild( select );
                values.__apply.push( ( a ) => {
                    if ( a[ field.key ] && field.options.indexOf( a[ field.key ] ) !== -1 ) { select.value = a[ field.key ]; holder.value = select.value; }
                } );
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
                if ( field.ga_check && inputType === 'date' ) attachGaCheck( field, input, wrap, values, 'mbp-nipt-warning' );
                values.__apply.push( ( a ) => {
                    if ( input.disabled || a[ field.key ] === undefined || a[ field.key ] === '' ) return;
                    input.value = a[ field.key ];
                    holder.value = input.value;
                    // Datumfält med veckokontroll: räknar om veckan, och patienten får bekräfta den på nytt.
                    input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
                } );
            }

            values.__holders[ field.key ] = holder;
            return wrap;
        }

        function renderHdForm( container, token, prefill, schema, onDone ) {
            container.innerHTML = '';
            const section = el( 'section', { class: 'mbp-nipt-form-section', id: 'mbp-nipt-hd-form', tabindex: '-1' } );
            const prevAnswers = ( prefill && prefill.answers && typeof prefill.answers === 'object' ) ? prefill.answers : null;
            section.appendChild( el( 'h2', { text: prevAnswers ? 'Rätta din hälsodeklaration' : 'Hälsodeklaration' } ) );
            if ( prevAnswers ) {
                section.appendChild( el( 'p', { class: 'mbp-nipt-lead', text: 'Dina tidigare svar är ifyllda. Gå igenom dem, ändra det som är fel och skicka in igen. Det nya svaret ersätter det gamla. Du behöver intyga svaren på nytt längst ned, och bekräfta graviditetsveckan igen.' } ) );
            } else {
                section.appendChild( el( 'p', { class: 'mbp-nipt-lead', text: 'Fyll i uppgifterna nedan så noggrant du kan – de granskas av ansvarig läkare/personal.' } ) );
                section.appendChild( el( 'div', { class: 'mbp-nipt-alert mbp-nipt-alert-warning', text: '⚠ Utan ifylld hälsodeklaration kan blodprovet inte analyseras.' } ) );
            }

            const form = el( 'form', {} );
            const values = { __holders: {}, __apply: [] };

            Object.values( schema ).forEach( sectionDef => {
                form.appendChild( el( 'h3', { style: 'font-size:16px;margin:22px 0 12px;color:#21243b;', text: sectionDef.title } ) );
                if ( sectionDef.notice ) form.appendChild( el( 'div', { class: 'mbp-nipt-alert mbp-nipt-alert-warning', style: 'margin-top:0', text: '⚠ ' + sectionDef.notice } ) );
                sectionDef.fields.forEach( field => {
                    form.appendChild( renderHdField( field, values, prefill ) );
                } );
            } );

            if ( prevAnswers ) values.__apply.forEach( fn => fn( prevAnswers ) );

            const consentWrap = el( 'div', { class: 'mbp-nipt-consent' } );
            const consentInput = el( 'input', { type: 'checkbox', id: 'mbp-nipt-hd-consent' } );
            consentWrap.appendChild( consentInput );
            consentWrap.appendChild( el( 'label', {
                for: 'mbp-nipt-hd-consent',
                text: 'Jag intygar att uppgifterna är korrekta och medger att en läkare bedömer dem i samband med mitt provsvar.',
            } ) );
            form.appendChild( consentWrap );
            form.appendChild( el( 'p', { class: 'mbp-nipt-consent-note', style: 'font-size:13px;line-height:1.5;color:#555;margin:6px 0 16px;', text: 'Uppgifterna krypteras och granskas av ansvarig läkare eller personal. De förs in i din journal, som sparas enligt patientdatalagen. Se integritetspolicyn för mer information.' } ) );

            const errorBox = el( 'div', { class: 'mbp-nipt-form-error', style: 'display:none', role: 'alert' } );
            form.appendChild( errorBox );

            const submitLabel = prevAnswers ? 'Skicka in rättad hälsodeklaration' : 'Skicka in hälsodeklaration';
            const submitBtn = el( 'button', { type: 'submit', class: 'mbp-nipt-btn-primary', text: submitLabel } );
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
                    errorBox.textContent = 'Du måste kryssa i rutan innan du kan skicka in formuläret.';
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
                        submitBtn.textContent = submitLabel;
                        return;
                    }

                    const successBox = el( 'div', { class: 'mbp-nipt-alert mbp-nipt-alert-success', role: 'status', tabindex: '-1' } );
                    successBox.textContent = ( prevAnswers ? 'Tack! Din rättade hälsodeklaration är mottagen och krypterad. Skickades in ' : 'Tack! Din hälsodeklaration är mottagen och krypterad. Skickades in ' ) + fmtDateTime( new Date().toISOString() ) + '.';
                    container.innerHTML = '';
                    container.appendChild( successBox );
                    successBox.focus();
                    onDone();
                } catch ( err ) {
                    errorBox.textContent = 'Kunde inte skicka in formuläret. Kontrollera din internetanslutning och försök igen.';
                    errorBox.style.display = 'block';
                    submitBtn.disabled = false;
                    submitBtn.textContent = submitLabel;
                }
            } );

            section.appendChild( form );
            container.appendChild( section );
            section.focus( { preventScroll: true } );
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
            section.focus( { preventScroll: true } );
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
            section.focus( { preventScroll: true } );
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
            if ( NB_HOST ) await loadNb();
            try {
                res = await fetch( API + '/nipt-process/status?token=' + encodeURIComponent( token ), { cache: 'no-store' } );
                data = await res.json().catch( () => ( {} ) );
                if ( data && data.market === 'NO' ) await loadNb();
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

            // Avbruten/återbetald order: patienten ska ändå nå sin sida (meddelanden, remiss, filer) tills personalen
            // avslutat ärendet. Det är där den krypterade kontakten med läkaren sker. Bara förloppet döljs.
            const cancelled = !! data.cancelled;

            const process = computeProcess( data );

            root.innerHTML = '';

            const headingSection = el( 'section', { class: 'mbp-nipt-heading' } );
            headingSection.appendChild( el( 'h1', { text: 'Din NIPT-undersökning' } ) );
            headingSection.appendChild( el( 'p', { text: cancelled ? 'Hej ' + ( data.firstName || '' ) + '.' : 'Följ ditt test steg för steg, ' + ( data.firstName || '' ) + '.' } ) );
            root.appendChild( headingSection );

            /* ---------- Flikar: Process / Meddelanden ---------- */
            const tabBar = el( 'nav', { class: 'mbp-nipt-tabbar', role: 'tablist', 'aria-label': 'Din NIPT-undersökning' } );
            const ICON_PROCESS  = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1.2"/><circle cx="4.5" cy="12" r="1.2"/><circle cx="4.5" cy="18" r="1.2"/></svg>';
            const ICON_MESSAGES = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/></svg>';
            function tabTitle( icon, text ) {
                const t = el( 'span', { class: 'mbp-nipt-tab-title' } );
                t.innerHTML = icon; // konstanta SVG-strängar ovan, ingen användardata
                t.appendChild( document.createTextNode( text ) );
                return t;
            }
            const visDefs = visibleStepDefs( process );
            const activeIdx = visDefs.findIndex( d => process.steps[ d.id ].state === 'active' );
            const processSubText = cancelled ? 'Beställningen är avbruten' : activeIdx >= 0
                ? 'Steg ' + ( activeIdx + 1 ) + ' av ' + visDefs.length + ' · ' + visDefs[ activeIdx ].label
                : 'Alla steg är klara';
            const tabProcessBtn  = el( 'button', { type: 'button', class: 'mbp-nipt-tab-btn active', role: 'tab', 'aria-selected': 'true' } );
            tabProcessBtn.appendChild( tabTitle( ICON_PROCESS, 'Process' ) );
            tabProcessBtn.appendChild( el( 'span', { class: 'mbp-nipt-tab-sub', text: processSubText } ) );
            const tabMessagesBtn = el( 'button', { type: 'button', class: 'mbp-nipt-tab-btn', role: 'tab', 'aria-selected': 'false' } );
            tabMessagesBtn.appendChild( tabTitle( ICON_MESSAGES, 'Meddelanden' ) );
            const tabMsgSub = el( 'span', { class: 'mbp-nipt-tab-sub', text: 'Skriv till din läkare' } );
            tabMessagesBtn.appendChild( tabMsgSub );
            const tabBadge = el( 'span', { class: 'mbp-nipt-tab-badge' } );
            tabMessagesBtn.appendChild( tabBadge );
            tabBar.appendChild( tabProcessBtn );
            tabBar.appendChild( tabMessagesBtn );
            root.appendChild( tabBar );

            const panelProcess  = el( 'div', { class: 'mbp-nipt-panel active' } );
            const panelMessages = el( 'div', { class: 'mbp-nipt-panel' } );

            // Rött varningskort överst på processidan när det finns oläst meddelande från läkaren.
            // Visas/döljs av applyUnread() längre ner (samma räknare som den röda siffran på fliken).
            const unreadTitle = el( 'h2', { text: '' } );
            const unreadOpen  = el( 'button', { type: 'button', text: 'Öppna meddelandet' } );
            const unreadCard  = el( 'section', { class: 'mbp-nipt-unread-card', role: 'status', 'aria-live': 'polite' }, [
                unreadTitle,
                unreadOpen,
            ] );
            panelProcess.appendChild( unreadCard );
            unreadOpen.addEventListener( 'click', () => {
                selectTab( 'messages' );
                tabBar.scrollIntoView( { behavior: 'smooth', block: 'start' } );
            } );

            function selectTab( which ) {
                const toProcess = which === 'process';
                tabProcessBtn.classList.toggle( 'active', toProcess );
                tabMessagesBtn.classList.toggle( 'active', ! toProcess );
                tabProcessBtn.setAttribute( 'aria-selected', toProcess ? 'true' : 'false' );
                tabMessagesBtn.setAttribute( 'aria-selected', toProcess ? 'false' : 'true' );
                panelProcess.classList.toggle( 'active', toProcess );
                panelMessages.classList.toggle( 'active', ! toProcess );

                if ( ! toProcess ) {
                    unreadCard.classList.remove( 'show' );
                    tabBadge.style.display = 'none';
                    tabMessagesBtn.classList.remove( 'has-unread' );
                    tabMsgSub.textContent = 'Skriv till din läkare';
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
            if ( cancelled ) {
                // Remiss och filer som personalen lagt upp (samma personnummerkontroll), sedan beskedet om beställningen.
                if ( data.delivery && data.delivery.remiss && data.delivery.remiss.available ) {
                    panelProcess.appendChild( renderDeliveryCard( token, data.delivery.remiss, 'remiss' ) );
                }
                if ( data.delivery && data.delivery.pdf && data.delivery.pdf.available ) {
                    panelProcess.appendChild( renderDeliveryCard( token, data.delivery.pdf ) );
                }
                const cancelBox = el( 'section', { class: 'mbp-nipt-fatal', style: 'margin-top:16px;' } );
                cancelBox.appendChild( el( 'h1', { text: 'Beställningen har avbrutits' } ) );
                cancelBox.appendChild( el( 'p', { text: 'Du kan fortfarande läsa och skriva meddelanden till din läkare under fliken "Meddelanden" här ovanför. Kontakta oss om du har frågor.' } ) );
                panelProcess.appendChild( cancelBox );
            } else {
            panelProcess.appendChild( renderSteps( process ) );
            // Remissen kommer sist i processen: syns först när den finns, och då allra överst under förloppet.
            if ( data.delivery && data.delivery.remiss && data.delivery.remiss.available ) {
                panelProcess.appendChild( renderDeliveryCard( token, data.delivery.remiss, 'remiss' ) );
            }

            const formHost = el( 'div', { id: 'mbp-nipt-form-host' } );

            const onAction = ( formId, triggerBtn ) => {
                const anchorCard = triggerBtn.closest( '.mbp-nipt-next-action' );
                const btnLabel = triggerBtn.getAttribute( 'data-label' ) || actionLabel( formId );
                if ( anchorCard && anchorCard.nextElementSibling !== formHost ) anchorCard.after( formHost );
                triggerBtn.disabled = true;
                triggerBtn.textContent = 'Laddar…';
                const endpoint = formId === 'hd' ? '/hd/form' : ( formId === 'survey' ? '/nipt-process/survey' : '/sampling-time/form' );
                fetch( API + endpoint + '?token=' + encodeURIComponent( token ), { cache: 'no-store' } )
                    .then( r => r.json().then( d => ( { ok: r.ok, d } ) ) )
                    .then( ( { ok, d } ) => {
                        if ( ! ok || ! d.valid ) {
                            triggerBtn.disabled = false;
                            triggerBtn.textContent = btnLabel;
                            formHost.innerHTML = '';
                            formHost.appendChild( el( 'div', { class: 'mbp-nipt-alert mbp-nipt-alert-error', text: d.message || 'Kunde inte ladda formuläret. Försök igen.' } ) );
                            return;
                        }
                        triggerBtn.textContent = 'Formuläret visas nedan ↓';
                        if ( formId === 'survey' ) {
                            if ( ! d.available ) { loadAndRender( root, token ); return; }
                            renderSurveyForm( formHost, token, d.schema, () => loadAndRender( root, token ).then( scrollToProgress ) );
                        } else if ( formId === 'hd' ) {
                            renderHdForm( formHost, token, { email: d.email, answers: d.prefill || null }, d.schema, () => loadAndRender( root, token ).then( scrollToProgress ) );
                        } else {
                            renderSamplingForm( formHost, token, { date: d.date, time: d.time, comment: d.comment }, () => loadAndRender( root, token ).then( scrollToProgress ) );
                        }
                        // Formuläret är öppet: dölj kortets varning (formuläret har egen) och erbjud att stänga det.
                        // Stängs det syns varningen i kortet igen.
                        const actionCard = triggerBtn.closest( '.mbp-nipt-next-action' );
                        if ( actionCard ) actionCard.classList.add( 'form-open' );
                        const closeBtn = el( 'button', { type: 'button', class: 'mbp-nipt-form-close', text: '✕ Stäng formuläret' } );
                        closeBtn.addEventListener( 'click', () => {
                            formHost.innerHTML = '';
                            triggerBtn.disabled = false;
                            triggerBtn.textContent = btnLabel;
                            if ( actionCard ) {
                                actionCard.classList.remove( 'form-open' );
                                if ( actionCard.scrollIntoView ) actionCard.scrollIntoView( { behavior: 'smooth', block: 'center' } );
                            }
                        } );
                        formHost.insertBefore( closeBtn, formHost.firstChild );
                        // Rulla till formulärets början (annars lämnar webbläsaren fokus-scrollen längst ned i ett långt formulär).
                        if ( formHost.scrollIntoView ) formHost.scrollIntoView( { behavior: 'smooth', block: 'start' } );
                    } )
                    .catch( () => {
                        triggerBtn.disabled = false;
                        triggerBtn.textContent = btnLabel;
                        formHost.innerHTML = '';
                        formHost.appendChild( el( 'div', { class: 'mbp-nipt-alert mbp-nipt-alert-error', text: 'Kunde inte ladda formuläret. Kontrollera din internetanslutning och försök igen.' } ) );
                    } );
            };

            if ( surveyThanks ) {
                surveyThanks = false;
                panelProcess.appendChild( el( 'div', { class: 'mbp-nipt-alert mbp-nipt-alert-success', role: 'status', text: 'Tack för dina svar! De hjälper oss att förbättra tjänsten.' } ) );
            }
            if ( data.survey && data.survey.done && data.result && data.result.deliveredAt ) {
                panelProcess.appendChild( el( 'section', { class: 'mbp-nipt-thanks', text: 'Tack för att du valde Nipt Online! Vi önskar dig lycka till i ditt framtida föräldraskap. Tveka inte att höra av dig om du har några funderingar!' } ) );
            }
            if ( process.surveyInvite ) {
                // Enkäten är skickad: patienten kom hit för den, så den ligger överst (provsvarskortet följer under).
                const inviteCard = renderNextAction( { nextAction: process.surveyInvite }, onAction );
                panelProcess.appendChild( inviteCard );
                if ( surveyAutoOpen ) {
                    surveyAutoOpen = false;
                    const inviteBtn = inviteCard.querySelector( 'button' );
                    if ( inviteBtn ) setTimeout( () => inviteBtn.click(), 0 );
                }
            }
            const nextActionCard = renderNextAction( process, onAction );
            panelProcess.appendChild( nextActionCard );
            if ( goAutoOpen && ! surveyAutoOpen && process.nextAction.kind === 'action' && ! process.surveyInvite ) {
                goAutoOpen = false;
                const goBtn = nextActionCard.querySelector( 'button' );
                if ( goBtn ) setTimeout( () => goBtn.click(), 0 );
            }
            // Formuläret öppnas direkt under kortet det hör till (hälsodeklaration/provtagning), före kortet med provtagningsställen.
            panelProcess.appendChild( formHost );
            // Bokad tid hos kliniken (bara när en tid är satt och provet inte är taget).
            if ( data.booking ) {
                const bookCard = renderBookingCard( data.booking );
                if ( bookCard ) panelProcess.appendChild( bookCard );
            }
            // Inskickad hälsodeklaration: läsläge (inte när den är öppnad för rättelse, då är formuläret nästa åtgärd).
            // Personalen väljer per order om patienten ser svaren (data.hd.access: none/view/edit). Standard: ingenting.
            if ( data.hd.status === 'submitted' && ! data.hd.reopened && ( data.hd.access === 'view' || data.hd.access === 'edit' ) ) {
                panelProcess.appendChild( renderHdReviewCard( token, data.hd.submittedAt, data.hd.access === 'edit', ( b ) => onAction( 'hd', b ) ) );
            }
            // Paketkort (PostNord). Kit-kortet ligger före klinikkortet, retur-kortet efter det. Aldrig båda.
            const pkgCard = data.package && /^(kit|return)$/.test( data.package.phase ) ? renderPackageCard( data.package ) : null;
            if ( pkgCard && data.package.phase === 'kit' ) panelProcess.appendChild( pkgCard );
            // Kliniker nära dig: från att kitet är på väg tills provtagningen är rapporterad.
            if ( data.paid && data.sampling.status !== 'submitted' && /^\d{5}$/.test( data.postcode || '' ) ) {
                panelProcess.appendChild( renderNearestClinics( data.postcode ) );
            }
            if ( pkgCard && data.package.phase === 'return' ) panelProcess.appendChild( pkgCard );
            if ( data.delivery && data.delivery.pdf && data.delivery.pdf.available ) {
                panelProcess.appendChild( renderDeliveryCard( token, data.delivery.pdf ) );
            }

            if ( data.documents && data.documents.length ) {
                panelProcess.appendChild( renderDocuments( data.documents ) );
            }
            const upcomingCard = renderUpcoming( process );
            upcomingCard.style.marginTop = '22px';
            panelProcess.appendChild( upcomingCard );

            const infoGrid = el( 'section', { class: 'mbp-nipt-info-grid' } );
            infoGrid.appendChild( renderOrderInfo( data ) );
            infoGrid.appendChild( renderTimeline( process ) );
            panelProcess.appendChild( infoGrid );

            }
            root.appendChild( panelProcess );

            /* ---------- Meddelanden-panel ---------- */
            function applyUnread( n ) {
                if ( n > 0 && ! panelMessages.classList.contains( 'active' ) ) {
                    unreadTitle.textContent = n === 1 ? 'Du har 1 nytt meddelande från din läkare' : 'Du har ' + n + ' nya meddelanden från din läkare';
                    unreadOpen.textContent = n === 1 ? 'Öppna meddelandet' : 'Öppna meddelandena';
                    unreadCard.classList.add( 'show' );
                    tabBadge.textContent = n > 9 ? '9+' : String( n );
                    tabBadge.style.display = 'inline-flex';
                    tabMessagesBtn.classList.add( 'has-unread' );
                    tabMsgSub.textContent = n === 1 ? '1 nytt från din läkare' : n + ' nya från din läkare';
                } else {
                    unreadCard.classList.remove( 'show' );
                    tabBadge.style.display = 'none';
                    tabMessagesBtn.classList.remove( 'has-unread' );
                    tabMsgSub.textContent = 'Skriv till din läkare';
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

            // Källhänvisning för postnummerdatan bakom kortet med provtagningsställen (OpenStreetMap, ODbL 1.0; GeoNames, CC BY 4.0).
            if ( data.paid && data.sampling.status !== 'submitted' && /^\d{5}$/.test( data.postcode || '' ) ) {
                const foot = el( 'p', { class: 'mbp-nipt-footnote' } );
                foot.appendChild( document.createTextNode( 'Postnummerdata: © ' ) );
                foot.appendChild( el( 'a', { href: 'https://www.openstreetmap.org/copyright', target: '_blank', rel: 'noopener', text: 'OpenStreetMap-bidragsgivare' } ) );
                foot.appendChild( document.createTextNode( ' (ODbL) och ' ) );
                foot.appendChild( el( 'a', { href: 'https://www.geonames.org/', target: '_blank', rel: 'noopener', text: 'GeoNames' } ) );
                foot.appendChild( document.createTextNode( ' (CC BY 4.0).' ) );
                root.appendChild( foot );
            }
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

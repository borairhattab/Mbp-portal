<?php
if ( ! defined( 'ABSPATH' ) ) exit;

define( 'NIPT_THEME_URL', get_template_directory_uri() );
define( 'NIPT_THEME_VERSION', '1.38.9' );

require get_template_directory() . '/faktakollen-data.php';
require get_template_directory() . '/niptonline-clinics.php';
require get_template_directory() . '/niptonline-provio-sync.php';
require get_template_directory() . '/landing-components.php';
require get_template_directory() . '/faktakollen-template.php';
require get_template_directory() . '/geo-no.php';
require get_template_directory() . '/cmplz-fixes.php';

add_action( 'wp_enqueue_scripts', 'niptonline_assets' );
function niptonline_assets() {
    wp_enqueue_style(
        'niptonline-fonts',
        NIPT_THEME_URL . '/assets/fonts/fonts.css',
        [], NIPT_THEME_VERSION
    );
    wp_enqueue_style( 'niptonline-style', get_stylesheet_uri(), [], NIPT_THEME_VERSION );
    wp_enqueue_script( 'niptonline-site', NIPT_THEME_URL . '/assets/js/site.js', [], NIPT_THEME_VERSION, true );
    wp_enqueue_script( 'niptonline-faktakollen', NIPT_THEME_URL . '/assets/js/faktakollen.js', [], NIPT_THEME_VERSION, true );

    // Arabiskt typsnitt, bara på /ar/ — Fraunces/Inter saknar arabiska glyfer.
    if ( is_page( 'ar' ) ) {
        wp_enqueue_style(
            'niptonline-arabic-font',
            'https://fonts.googleapis.com/css2?family=Noto+Sans+Arabic:wght@400;500;600;700&display=swap',
            [], null
        );
    }
}

/**
 * Umami (cookielös, icke-identifierande sidanalys) — ersätter GA4.
 * Laddas på alla sidor utom /tack/: inget ska spåras efter kassan.
 */
add_action( 'wp_head', 'niptonline_umami_script' );
function niptonline_umami_script() {
    if ( is_page( 'tack' ) ) return;
    // before-send rensar ?paket= ur url/referrer så paketval aldrig når Umami
    // (paketstatistiken räknas på egen server, se niptonline-checkout/pkg-stats.php).
    echo '<script>window.niptUmamiClean=function(t,p){try{if(p){["url","referrer"].forEach(function(k){if(p[k]&&p[k].indexOf("paket=")>-1){var u=new URL(p[k],location.href);u.searchParams.delete("paket");p[k]=/^https?:/.test(p[k])?u.toString():u.pathname+u.search+u.hash;}});}}catch(e){}return p;};</script>' . "\n";
    echo '<script defer src="https://cloud.umami.is/script.js" data-website-id="e8058c0a-b7b2-4688-8029-f53c2d4ed3c1" data-domains="niptonline.se" data-before-send="niptUmamiClean"></script>' . "\n";
}

/**
 * Förhämta kassan när besökaren trycker/håller över en länk dit. WordPress egen
 * förhämtning (speculation rules) utesluter ALLA länkar med "?" — och alla
 * beställningsknappar går till /kassa/?paket=… — så de förhämtades aldrig.
 * Endast HTML hämtas (prefetch, inte prerender) → inga skript körs och inga
 * statistikhändelser startar i förväg. Webbläsare utan stöd (Safari) ignorerar det.
 */
add_action( 'wp_footer', function () {
    if ( is_page( [ 'kassa', 'tack' ] ) ) return;
    echo '<script type="speculationrules">{"prefetch":[{"source":"document","where":{"selector_matches":"a[href*=\"/kassa/\"]"},"eagerness":"moderate"}]}</script>' . "\n";
}, 20 );

/**
 * <html lang/dir> — engelska/arabiska sidorna skriver egna attribut,
 * alla andra sidor beter sig precis som innan (language_attributes()).
 */
function niptonline_html_lang_dir() {
    if ( is_page( 'en' ) ) {
        echo 'lang="en"';
    } elseif ( is_page( 'ar' ) ) {
        echo 'lang="ar" dir="rtl"';
    } else {
        language_attributes();
    }
}

/**
 * Flaggor (SVG) för språkväxlaren: svenska, norska (leder till norska sajten) och engelska.
 * Arabiska sidan visas inte längre i växlaren (beslut 2026-12-25).
 */
function niptonline_flag_svg( $code ) {
    $a = 'width="22" height="22" viewBox="%s" preserveAspectRatio="xMidYMid slice" aria-hidden="true" focusable="false"';
    switch ( $code ) {
        case 'sv':
            return '<svg ' . sprintf( $a, '0 0 16 10' ) . '><rect width="16" height="10" fill="#006AA7"/><rect x="5" width="2" height="10" fill="#FECC00"/><rect y="4" width="16" height="2" fill="#FECC00"/></svg>';
        case 'no':
            return '<svg ' . sprintf( $a, '0 0 22 16' ) . '><rect width="22" height="16" fill="#BA0C2F"/><rect x="6" width="4" height="16" fill="#fff"/><rect y="6" width="22" height="4" fill="#fff"/><rect x="7" width="2" height="16" fill="#00205B"/><rect y="7" width="22" height="2" fill="#00205B"/></svg>';
        default: // en
            return '<svg ' . sprintf( $a, '0 0 60 30' ) . '><rect width="60" height="30" fill="#012169"/><path d="M0 0L60 30M60 0L0 30" stroke="#fff" stroke-width="6"/><path d="M0 0L60 30M60 0L0 30" stroke="#C8102E" stroke-width="2"/><path d="M30 0V30M0 15H60" stroke="#fff" stroke-width="10"/><path d="M30 0V30M0 15H60" stroke="#C8102E" stroke-width="6"/></svg>';
    }
}

/**
 * Minimal segmenterad språkbadge i headern, under mina sidor-ikonen/
 * kassaikonen (design B av tre förslag, godkänd av ägaren 2026-10-05).
 * Från 2026-12 med flaggor i stället för SV/EN/AR: svenska, norska och engelska.
 * Klick på en flagga loggas i Umami som händelsen sprakbyte (fran, till, sida), utan persondata.
 */
function niptonline_lang_badge() {
    $current = is_page( 'en' ) ? 'en' : 'sv';
    $langs   = [
        'sv' => [ home_url( '/' ), 'Svenska', 'sv' ],
        'no' => [ niptonline_no_site_url(), 'Norsk – til den norske siden', 'nb' ],
        'en' => [ home_url( '/en/' ), 'English', 'en' ],
    ];
    echo '<div class="nipt-lang-badge">';
    foreach ( $langs as $code => $l ) {
        if ( $code === $current ) {
            echo '<span class="nipt-lang-seg nipt-lang-flag active" title="' . esc_attr( $l[1] ) . '" aria-label="' . esc_attr( $l[1] ) . '" aria-current="true">' . niptonline_flag_svg( $code ) . '</span>';
        } else {
            echo '<a class="nipt-lang-seg nipt-lang-flag" href="' . esc_url( $l[0] ) . '" hreflang="' . esc_attr( $l[2] ) . '" title="' . esc_attr( $l[1] ) . '" aria-label="' . esc_attr( $l[1] ) . '"' . niptonline_umami_attrs( 'sprakbyte', [ 'fran' => $current, 'till' => $code ] ) . '>' . niptonline_flag_svg( $code ) . '</a>';
        }
    }
    echo '</div>';
}

add_theme_support( 'title-tag' );
add_theme_support( 'post-thumbnails' );

/**
 * niptonline.se has no WooCommerce/checkout of its own – the checkout is
 * headless against minablodprover.se:s Store API (see docs/niptonline-plan.md,
 * Fas 3). This theme is presentation-only until that plugin exists.
 */


/**
 * Complianz (2026-09-16): registrera Provio-kartan (/har-finns-vi/) mot
 * den BEFINTLIGA "Google Maps"-tjänsten i Complianz (samma slug som
 * integrations/services/google-maps.php använder), inte som en egen ny
 * tjänst — kartan visar faktiskt Google Maps, Provio är bara mellanhanden.
 * Complianz egen url-lista för google-maps matchar inte provio.nu, så utan
 * det här matchar aldrig cookie-blockerarens replace_tags() vår <iframe
 * src="https://provio.nu/...">, och kartan skulle laddas okategoriserat
 * och obehindrat innan besökaren tagit ställning.
 */
add_filter( 'cmplz_known_script_tags', function ( $tags ) {
    $tags[] = array(
        'name'        => 'google-maps',
        'placeholder' => 'google-maps',
        'category'    => 'marketing',
        'urls'        => array( 'provio.nu' ),
    );
    return $tags;
} );

/* =====================================================================
 * SEO: titlar, meta descriptions, Open Graph och strukturerad data
 * Tillagt 2026-09-29 (Fas 17). Sajten saknade tidigare allt detta —
 * inget SEO-plugin finns, och add_theme_support('title-tag') gav bara
 * "Sidtitel – Nipt Online", med startsidan som enbart "Nipt Online".
 * ===================================================================== */

/**
 * Paketpriser på ett enda ställe, för strukturerad data.
 *
 * Priskorten (startsidan, /nipt-pris/, /har-finns-vi/, stadssidorna) renderas alla
 * av niptonline_tier_cards() ur den här listan (2026-10-25). Jämförelsetabellen i
 * front-page.php och page-jamfor-provpaket.php är fortfarande hårdkodad, och det
 * DEBITERADE priset hämtas live från minablodprover.se. Vid prisändring: uppdatera
 * den här listan, jämförelsetabellen (båda filerna) och WooCommerce-varianterna.
 *
 * 'compact' = den ena raden som beskriver paketet i den kompakta mobilvarianten.
 */
function niptonline_packages( $lang = 'sv' ) {
    if ( 'en' === $lang ) {
        return [
            'basic' => [
                'name' => 'NIPT Basic', 'label' => 'Basic', 'price' => 4290, 'featured' => false, 'badge' => '',
                'desc'  => 'Trisomy 21, 18 and 13, plus optional sex determination.',
                'tagline' => 'The most common trisomies',
                'items' => [ 'Down syndrome (trisomy 21)', 'Edwards syndrome (trisomy 18)', 'Patau syndrome (trisomy 13)', 'Sex determination – if you wish' ],
            ],
            'standard' => [
                'name' => 'NIPT Standard', 'label' => 'Standard', 'price' => 4790, 'featured' => false, 'badge' => '',
                'desc'  => 'Trisomy 21, 18 and 13, sex chromosome variations, plus optional sex determination.',
                'tagline' => 'With sex chromosome variations',
                'items' => [ 'Everything in Basic, plus:', 'Turner syndrome (monosomy X)', 'Klinefelter syndrome (XXY)', 'Triple X syndrome (XXX)', 'Jacobs syndrome (XYY)', 'Sex determination – if you wish' ],
            ],
            'pro' => [
                'name' => 'NIPT Pro', 'label' => 'Pro', 'price' => 6490, 'featured' => true, 'badge' => 'Most comprehensive',
                'desc'  => 'Trisomy 21, 18 and 13, sex chromosome variations, trisomy 9, 16 and 22, and 92 microdeletion syndromes.',
                'tagline' => 'The most comprehensive analysis',
                'items' => [ 'Everything in Basic and Standard, plus:', 'Trisomy 9, 16 and 22', '92 other syndromes, incl. DiGeorge', 'Sex determination – if you wish', '<strong>Total of 102 markers</strong>' ],
            ],
            'twins-basic' => [
                'name' => 'NIPT Twins Basic', 'label' => 'Twins Basic', 'price' => 4290, 'featured' => false, 'badge' => 'Twins',
                'desc'  => 'Trisomy 21, 18 and 13 for twin pregnancies, with Y-chromosome detection on request.',
                'tagline' => 'The most common trisomies',
                'items' => [ 'Down syndrome (trisomy 21)', 'Edwards syndrome (trisomy 18)', 'Patau syndrome (trisomy 13)', 'Adapted for twin pregnancy', 'Y-chromosome detection – if you wish' ],
            ],
            'twins-pro' => [
                'name' => 'NIPT Twins Pro', 'label' => 'Twins Pro', 'price' => 6490, 'featured' => true, 'badge' => 'Twins',
                'desc'  => 'Trisomy 21, 18 and 13, trisomy 9, 16 and 22, and 92 microdeletion syndromes for twin pregnancies.',
                'tagline' => 'The most comprehensive analysis',
                'items' => [ 'Everything in Twins Basic, plus:', 'Trisomy 9, 16 and 22', '92 syndromes, incl. DiGeorge', 'Adapted for twin pregnancy', 'Y-chromosome detection – if you wish' ],
            ],
        ];
    }
    if ( 'ar' === $lang ) {
        return [
            'basic' => [
                'name' => 'NIPT Basic', 'label' => 'Basic', 'price' => 4290, 'featured' => false, 'badge' => '',
                'desc'  => 'التثلث الصبغي 21 و18 و13، بالإضافة إلى تحديد الجنس اختيارياً.',
                'tagline' => 'أكثر حالات التثلث الصبغي شيوعاً',
                'items' => [ 'متلازمة داون (التثلث الصبغي 21)', 'متلازمة إدواردز (التثلث الصبغي 18)', 'متلازمة باتو (التثلث الصبغي 13)', 'تحديد الجنس – إذا رغبت' ],
            ],
            'standard' => [
                'name' => 'NIPT Standard', 'label' => 'Standard', 'price' => 4790, 'featured' => false, 'badge' => '',
                'desc'  => 'التثلث الصبغي 21 و18 و13، اضطرابات الكروموسومات الجنسية، بالإضافة إلى تحديد الجنس اختيارياً.',
                'tagline' => 'مع اضطرابات الكروموسومات الجنسية',
                'items' => [ 'كل ما يشمله Basic، بالإضافة إلى:', 'متلازمة تيرنر (أحادية الصبغي X)', 'متلازمة كلاينفلتر (XXY)', 'متلازمة ثلاثي X (XXX)', 'متلازمة جاكوبس (XYY)', 'تحديد الجنس – إذا رغبت' ],
            ],
            'pro' => [
                'name' => 'NIPT Pro', 'label' => 'Pro', 'price' => 6490, 'featured' => true, 'badge' => 'الأكثر شمولاً',
                'desc'  => 'التثلث الصبغي 21 و18 و13، اضطرابات الكروموسومات الجنسية، التثلث الصبغي 9 و16 و22 و92 متلازمة حذف دقيق.',
                'tagline' => 'التحليل الأكثر شمولاً',
                'items' => [ 'كل ما يشمله Basic وStandard، بالإضافة إلى:', 'التثلث الصبغي 9 و16 و22', '92 متلازمة أخرى، بما فيها ديجورج', 'تحديد الجنس – إذا رغبت', '<strong>المجموع 102 علامة</strong>' ],
            ],
            'twins-basic' => [
                'name' => 'NIPT Twins Basic', 'label' => 'Twins Basic', 'price' => 4290, 'featured' => false, 'badge' => 'توأم',
                'desc'  => 'التثلث الصبغي 21 و18 و13 لحالات حمل التوائم، مع كشف الكروموسوم Y عند الطلب.',
                'tagline' => 'أكثر حالات التثلث الصبغي شيوعاً',
                'items' => [ 'متلازمة داون (التثلث الصبغي 21)', 'متلازمة إدواردز (التثلث الصبغي 18)', 'متلازمة باتو (التثلث الصبغي 13)', 'مخصص لحمل التوائم', 'كشف الكروموسوم Y – إذا رغبت' ],
            ],
            'twins-pro' => [
                'name' => 'NIPT Twins Pro', 'label' => 'Twins Pro', 'price' => 6490, 'featured' => true, 'badge' => 'توأم',
                'desc'  => 'التثلث الصبغي 21 و18 و13، التثلث الصبغي 9 و16 و22 و92 متلازمة حذف دقيق لحالات حمل التوائم.',
                'tagline' => 'التحليل الأكثر شمولاً',
                'items' => [ 'كل ما يشمله Twins Basic، بالإضافة إلى:', 'التثلث الصبغي 9 و16 و22', '92 متلازمة، بما فيها ديجورج', 'مخصص لحمل التوائم', 'كشف الكروموسوم Y – إذا رغبت' ],
            ],
        ];
    }
    return [
        'basic' => [
            'name' => 'NIPT Basic', 'label' => 'Basic', 'price' => 4290, 'featured' => false, 'badge' => '',
            'desc'  => 'Trisomi 21, 18 och 13 samt valfri könsbestämning.',
            'compact' => 'Trisomi 21, 18, 13 + valfri könsbestämning',
            'tagline' => 'De vanligaste trisomierna',
            'items' => [ 'Downs syndrom (trisomi 21)', 'Edwards syndrom (trisomi 18)', 'Pataus syndrom (trisomi 13)', 'Könsbestämning – om du vill' ],
        ],
        'standard' => [
            'name' => 'NIPT Standard', 'label' => 'Standard', 'price' => 4790, 'featured' => false, 'badge' => 'Mest köpt',
            'desc'  => 'Trisomi 21, 18 och 13, könskromosomavvikelser samt valfri könsbestämning.',
            'compact' => 'Basic + könskromosomavvikelser (Turner, Klinefelter, Triple X, Jacobs)',
            'tagline' => 'Med könskromosomavvikelser',
            'items' => [ 'Allt som ingår i Basic samt:', 'Turners syndrom (monosomi X)', 'Klinefelters syndrom (XXY)', 'Triple X-syndrom (XXX)', 'Jacobs syndrom (XYY)', 'Könsbestämning – om du vill' ],
        ],
        'pro' => [
            'name' => 'NIPT Pro', 'label' => 'Pro', 'price' => 6490, 'featured' => true, 'badge' => 'Mest omfattande',
            'desc'  => 'Trisomi 21, 18 och 13, könskromosomavvikelser, trisomi 9, 16 och 22 samt 92 mikrodeletionssyndrom.',
            'compact' => 'Standard + 92 syndrom, bl.a. DiGeorge',
            'tagline' => 'Den mest omfattande analysen',
            'items' => [ 'Allt som ingår i Basic och Standard samt:', 'Trisomi 9, 16 och 22', '92 andra syndrom, inkl. DiGeorge', 'Könsbestämning – om du vill', '<strong>Totalt 102 markörer</strong>' ],
        ],
        'twins-basic' => [
            'name' => 'NIPT Twins Basic', 'label' => 'Twins Basic', 'price' => 4290, 'featured' => false, 'badge' => 'Tvillingar',
            'desc'  => 'Trisomi 21, 18 och 13 vid tvillinggraviditet, med Y-kromosomdetektion på begäran.',
            'compact' => 'Trisomi 21, 18, 13 + anpassad för tvillinggraviditet',
            'tagline' => 'De vanligaste trisomierna',
            'items' => [ 'Downs syndrom (trisomi 21)', 'Edwards syndrom (trisomi 18)', 'Pataus syndrom (trisomi 13)', 'Anpassad för tvillinggraviditet', 'Y-kromosomdetektion – om du vill' ],
        ],
        'twins-pro' => [
            'name' => 'NIPT Twins Pro', 'label' => 'Twins Pro', 'price' => 6490, 'featured' => true, 'badge' => 'Tvillingar',
            'desc'  => 'Trisomi 21, 18 och 13, trisomi 9, 16 och 22 samt 92 mikrodeletionssyndrom vid tvillinggraviditet.',
            'compact' => 'Trisomi 21, 18, 13 + 92 syndrom, bl.a. DiGeorge',
            'tagline' => 'Den mest omfattande analysen',
            'items' => [ 'Allt som ingår i Twins Basic samt:', 'Trisomi 9, 16 och 22', '92 syndrom, inkl. DiGeorge', 'Anpassad för tvillinggraviditet', 'Y-kromosomdetektion – om du vill' ],
        ],
    ];
}

/**
 * Title + meta description per sida.
 *
 * Nycklarna är sidornas slugs. '_front' = startsidan. Sidor som saknas här
 * faller tillbaka på sidtiteln + " | Niptonline.se" och ingen description.
 */
function niptonline_seo_meta() {
    return [
        '_front' => [
            'title' => 'NiptOnline – NIPT i hela Sverige | Swedac-ackrediterad analys',
            'desc'  => 'Provkit skickas inom 24 timmar. Provtagning på över ' . niptonline_n_total() . ' ställen i landet, analys i Göteborg. Svar 6–10 arbetsdagar. Från 4 290 kr — provtagning och frakt ingår.',
        ],
        'nipt-pris' => [
            'title' => 'Vad kostar NIPT? Priser från 4 290 kr',
            'desc'  => 'NIPT kostar från 4 290 kr hos niptonline.se. Provtagning, frakt, analys och läkarsvar ingår — inga avgifter tillkommer. Jämför Basic, Standard och Pro.',
        ],
        'var-analyseras-ditt-prov' => [
            'title' => 'Var analyseras ditt NIPT-prov? Swedac-ackrediterat labb',
            'desc'  => 'Ditt prov analyseras i Göteborg på ett laboratorium ackrediterat av Swedac enligt ISO 15189. Så går analysen till, och så länge sparas provet.',
        ],
        'prismatchning' => [
            'title' => 'Prismatchning – vi matchar priset på likvärdigt NIPT',
            'desc'  => 'Hittar du samma NIPT till ett lägre totalpris matchar vi det. Se våra sex kriterier för vad som räknas som likvärdigt test.',
        ],
        'jamforelse' => [
            'title' => 'Vi tål att jämföras – NIPT jämfört med andra aktörer',
            'desc'  => 'Analysomfattning, labbackreditering, vårdgivare och pris — en saklig jämförelse mellan niptonline.se och andra NIPT-leverantörer i Sverige.',
        ],
        'nipt-goteborg' => [
            'title' => 'NIPT Göteborg – provtagning på ' . niptonline_clinic_count( [ 'goteborg' ] ) . ' ställen i staden',
            'desc'  => 'Gör NIPT i Göteborg från 4 290 kr. Provkit skickas inom 24 timmar, provtagning på ' . niptonline_clinic_count( [ 'goteborg' ] ) . ' ställen i staden och ' . niptonline_clinic_count( [ 'goteborg', 'goteborg_region' ] ) . ' i regionen. Analys på Swedac-ackrediterat laboratorium.',
        ],
        'nipt-stockholm' => [
            'title' => 'NIPT Stockholm – provtagning på ' . niptonline_clinic_count( [ 'stockholm_inner', 'stockholm_south', 'stockholm_west' ] ) . ' ställen i staden',
            'desc'  => 'Gör NIPT i Stockholm från 4 290 kr. Provkit skickas inom 24 timmar, provtagning på ' . niptonline_clinic_count( [ 'stockholm_inner', 'stockholm_south', 'stockholm_west' ] ) . ' ställen i staden och ' . niptonline_clinic_count( [ 'stockholm_inner', 'stockholm_south', 'stockholm_west', 'stockholm_county' ] ) . ' i länet. Analys på Swedac-ackrediterat laboratorium.',
        ],
        'nipt-malmo' => [
            'title' => 'NIPT Malmö – provtagning i Malmö och sydvästra Skåne',
            'desc'  => 'Gör NIPT i Malmö från 4 290 kr. Provkit skickas inom 24 timmar och provtagning på ' . niptonline_clinic_count( [ 'malmo', 'malmo_region' ] ) . ' ställen i Malmö, Lund, Trelleborg, Lomma, Eslöv och övriga sydvästra Skåne.',
        ],
        'nipt-helsingborg' => [
            'title' => 'NIPT Helsingborg – provtagning i nordvästra Skåne',
            'desc'  => 'Gör NIPT i Helsingborg från 4 290 kr. Provkit skickas inom 24 timmar och provtagning på ' . niptonline_clinic_count( [ 'helsingborg', 'helsingborg_region' ] ) . ' ställen i Helsingborg, Landskrona, Ängelholm, Höganäs och Båstad.',
        ],
        'nipt-jonkoping' => [
            'title' => 'NIPT Jönköping – provtagning i Jönköpings län',
            'desc'  => 'Gör NIPT i Jönköping från 4 290 kr. Provkit skickas inom 24 timmar och provtagning på ' . niptonline_count_word_of( [ 'jonkoping', 'jonkoping_region' ] ) . ' ställen i Jönköping, Nässjö, Vaggeryd, Värnamo och Gislaved.',
        ],
        'nipt-boras' => [
            'title' => 'NIPT Borås – provtagning i Borås och Sjuhärad',
            'desc'  => 'Gör NIPT i Borås från 4 290 kr. Provkit skickas inom 24 timmar och provtagning i Borås, Skene och Ulricehamn. Analys på Swedac-ackrediterat laboratorium.',
        ],
        'nipt-eskilstuna' => [
            'title' => 'NIPT Eskilstuna – provtagning i Sörmland',
            'desc'  => 'Gör NIPT i Eskilstuna från 4 290 kr. Provkit skickas inom 24 timmar och provtagning i Eskilstuna, Katrineholm och Nyköping. Svar inom 6–10 arbetsdagar.',
        ],
        'nipt-uppsala' => [
            'title' => 'NIPT Uppsala – provtagning hos SYNLAB på Kungsgatan',
            'desc'  => 'Gör NIPT i Uppsala från 4 290 kr. Provtagning hos SYNLAB på Kungsgatan 43 — närmaste ställe även för Knivsta, Bålsta, Enköping, Tierp och Östhammar.',
        ],
        'nipt-orebro' => [
            'title' => 'NIPT Örebro – provtagning hos MACC på Slottsgatan',
            'desc'  => 'Gör NIPT i Örebro från 4 290 kr. Provtagning hos MACC på Slottsgatan 17A — närmaste ställe även för Kumla, Hallsberg, Lindesberg, Karlskoga och Askersund.',
        ],
        'nipt-linkoping' => [
            'title' => 'NIPT Linköping – provtagning hos SYNLAB på två mottagningar',
            'desc'  => 'Gör NIPT i Linköping från 4 290 kr. Provtagning hos SYNLAB på Brigadgatan 26 (drop-in) eller Torkelbergsgatan 14b — nära även för Mjölby, Motala och Åtvidaberg.',
        ],
        'nipt-norrkoping' => [
            'title' => 'NIPT Norrköping – provtagning hos SYNLAB på Södra Promenaden',
            'desc'  => 'Gör NIPT i Norrköping från 4 290 kr. Provtagning hos SYNLAB på Södra Promenaden 32, drop-in — närmaste ställe även för Söderköping, Finspång och Valdemarsvik.',
        ],
        'nipt-kiruna' => [
            'title' => 'NIPT Kiruna – provtagning hos Kirunahälsan',
            'desc'  => 'Gör NIPT i Kiruna från 4 290 kr. Provtagning hos Kirunahälsan på Kaserngatan 6 (tidsbokning) — närmaste ställe även för Gällivare, Abisko och Jukkasjärvi.',
        ],
        'nipt-vasteras' => [
            'title' => 'NIPT Västerås – tre mottagningar i Västmanland',
            'desc'  => 'Gör NIPT i Västerås från 4 290 kr. Provtagning hos Kopparhälsan, Mottagning Bergmästaren eller SYNLAB hos Din Hälsa — nära även för Köping, Arboga och Sala.',
        ],
        'nipt-gavle' => [
            'title' => 'NIPT Gävle – provtagning i Gästrikland',
            'desc'  => 'Gör NIPT i Gävle från 4 290 kr. Provtagning hos Gävle Läkarmottagning vid Holmparken — närmaste ställe även för Sandviken, Hofors och Älvkarleby.',
        ],
        'nipt-umea' => [
            'title' => 'NIPT Umeå – två mottagningar i Västerbotten',
            'desc'  => 'Gör NIPT i Umeå från 4 290 kr. Provtagning hos Norrlands Hälsa eller SYNLAB — närmaste ställen även för Vännäs, Nordmaling, Lycksele och Örnsköldsvik.',
        ],
        'nipt-sodertalje' => [
            'title' => 'NIPT Södertälje – två mottagningar hos Unilabs',
            'desc'  => 'Gör NIPT i Södertälje från 4 290 kr. Provtagning hos Unilabs på Köpmangatan eller Tallhöjden — närmaste ställen även för Nykvarn, Järna, Gnesta och Trosa.',
        ],
        'nipt-kalmar' => [
            'title' => 'NIPT Kalmar – provtagning för Kalmar län och Öland',
            'desc'  => 'Gör NIPT i Kalmar från 4 290 kr. Provtagning hos MACC i Kalmar eller Boxen i Västervik — närmaste ställe även för Öland, Borgholm, Mörbylånga och Nybro.',
        ],
        'nipt-karlstad' => [
            'title' => 'NIPT Karlstad – provtagning för hela Värmland',
            'desc'  => 'Gör NIPT i Karlstad från 4 290 kr. Enda anslutna provtagningsstället i Värmland — även för Kristinehamn, Arvika, Säffle, Sunne, Torsby och Filipstad.',
        ],
        'nipt-lulea' => [
            'title' => 'NIPT Luleå och Piteå – provtagning i Norrbotten',
            'desc'  => 'Gör NIPT i Luleå eller Piteå från 4 290 kr. Provtagning i Norrbotten — även för Boden, Kalix, Haparanda och Gällivare.',
        ],
        'nipt-ostersund' => [
            'title' => 'NIPT Östersund – provtagning för hela Jämtland',
            'desc'  => 'Gör NIPT i Östersund eller Strömsund från 4 290 kr. Närmaste ställen även för Krokom, Åre, Sveg, Bräcke och Härjedalen.',
        ],
        'nipt-sundsvall' => [
            'title' => 'NIPT Sundsvall – provtagning i Västernorrland',
            'desc'  => 'Gör NIPT i Sundsvall eller Sollefteå från 4 290 kr. Närmaste ställen även för Timrå, Ånge, Härnösand, Kramfors och Hudiksvall.',
        ],
        'nipt-skelleftea' => [
            'title' => 'NIPT Skellefteå – tre mottagningar i Västerbotten',
            'desc'  => 'Gör NIPT i Skellefteå från 4 290 kr. Provtagning hos byKrona, Specialistvård i Norr eller SYNLAB hos Care of Nord — även för Norsjö, Malå, Burträsk och Arvidsjaur.',
        ],
        'nipt-falun' => [
            'title' => 'NIPT Falun och Borlänge – provtagning i Dalarna',
            'desc'  => 'Gör NIPT i Falun eller Borlänge från 4 290 kr. Enda anslutna ställena i Dalarna — även för Ludvika, Avesta, Hedemora, Leksand, Rättvik och Mora.',
        ],
        'nipt-vaxjo' => [
            'title' => 'NIPT Växjö – provtagning för hela Kronoberg',
            'desc'  => 'Gör NIPT i Växjö från 4 290 kr. Enda anslutna orten i Kronoberg — även för Alvesta, Ljungby, Älmhult, Tingsryd och Markaryd.',
        ],
        'nipt-karlskrona' => [
            'title' => 'NIPT Karlskrona – provtagning för hela Blekinge',
            'desc'  => 'Gör NIPT i Karlskrona från 4 290 kr. Enda anslutna provtagningsstället i Blekinge — även för Ronneby, Karlshamn, Sölvesborg och Olofström.',
        ],
        'nipt-halmstad' => [
            'title' => 'NIPT Halmstad – provtagning i södra Halland',
            'desc'  => 'Gör NIPT i Halmstad från 4 290 kr. Provtagning hos MACC på Karlsbergsvägen — närmaste ställe även för Laholm, Hylte, Falkenberg och Oskarström.',
        ],
        'nipt-kristianstad' => [
            'title' => 'NIPT Kristianstad – ' . niptonline_clinic_count( [ 'kristianstad' ] ) . ' ställen i östra Skåne',
            'desc'  => 'Gör NIPT i östra Skåne från 4 290 kr. Provtagning i Kristianstad, Hässleholm, Osby, Ystad, Simrishamn och Tomelilla — även för Åhus och Bromölla.',
        ],
        'nipt-skovde' => [
            'title' => 'NIPT Skövde – ' . niptonline_count_word_of( [ 'skovde' ] ) . ' ställen i Skaraborg',
            'desc'  => 'Gör NIPT i Skaraborg från 4 290 kr. Provtagning i Skövde, Lidköping, Falköping och Hjo — även för Skara, Mariestad, Tidaholm, Tibro och Vara.',
        ],
        'nipt-uddevalla' => [
            'title' => 'NIPT Uddevalla och Trollhättan – ' . niptonline_count_word_of( [ 'uddevalla' ] ) . ' ställen i Fyrbodal',
            'desc'  => 'Gör NIPT i Fyrbodal från 4 290 kr. ' . niptonline_count_word_of( [ 'uddevalla' ], true ) . ' provtagningsställen från Trollhättan till Tanumshede — även för Strömstad, Mellerud, Bengtsfors och Dals Ed.',
        ],
        'kontakt' => [
            'title' => 'Kontakt – mejl, patientportal och organisationsuppgifter',
            'desc'  => 'Kontakta oss på info@niptonline.se — vi svarar inom 24 timmar, alla dagar året runt. Har du beställt NIPT skriver du direkt till din ansvariga läkare i patientportalen.',
        ],
        'nipt-eller-kub' => [
            'title' => 'NIPT eller KUB? Skillnaden i träffsäkerhet och tidpunkt',
            'desc'  => 'NIPT hittar cirka 99 % av trisomi 21 mot KUB:s 85–86 %, och ger cirka 70 gånger färre falska larm. Jämför metod, tidpunkt, ultraljud och hur du får testet.',
        ],
        'privat-nipt' => [
            'title' => 'Privat NIPT – utan remiss, från 4 290 kr',
            'desc'  => 'Tillgången till NIPT i offentlig vård varierar mellan regioner och beror ofta på ålder. Privat NIPT beställer du själv utan remiss. Svar inom 6–10 arbetsdagar.',
        ],
        'nipt-tvillingar' => [
            'title' => 'NIPT vid tvillingar – Twins Basic och Twins Pro',
            'desc'  => 'NIPT går att göra vid tvillinggraviditet från vecka 10+0. Twins Basic 4 290 kr, Twins Pro 6 490 kr. Så skiljer sig analysen: kön per foster och könskromosomavvikelser.',
        ],
        'nipt-begransningar' => [
            'title' => 'NIPT:s begränsningar – vad testet inte kan upptäcka',
            'desc'  => 'NIPT är ett screeningtest, inte en diagnos. Låg fetal fraktion, mosaicism, tvillingar och vad som ligger utanför testets räckvidd — förklarat innan du beställer.',
        ],
        'nipt-vecka-10' => [
            'title' => 'Från vilken vecka kan man ta NIPT? Vecka 10+0',
            'desc'  => 'NIPT kan göras från graviditetsvecka 10 fullbordad (10+0) och resten av graviditeten. Så hänger fetal fraktion, KUB och ultraljud ihop tidsmässigt.',
        ],
        'nipt-tillforlitlighet' => [
            'title' => 'Hur tillförlitligt är NIPT? Träffsäkerhet förklarad',
            'desc'  => 'NIPT identifierar cirka 99 % av Downs syndrom med långt färre falska larm än KUB. Så fungerar träffsäkerheten, och varför ett avvikande svar alltid bekräftas.',
        ],
        'nipt-barnets-kon' => [
            'title' => 'Kan NIPT visa barnets kön? Så fungerar det',
            'desc'  => 'NIPT kan avgöra barnets kön från vecka 10+0 genom att analysera Y-kromosom-material. Kostnadsfritt tillval i alla paket — så funkar det vid tvillingar.',
        ],
        'om-nipt' => [
            'title' => 'Vad är NIPT? Blodprov för kromosomavvikelser och kön',
            'desc'  => 'NIPT är ett blodprov från graviditetsvecka 10+0 som bedömer sannolikheten för kromosomavvikelser. Så fungerar det, vad det visar och hur det skiljer sig från KUB.',
        ],
        'sa-gar-det-till' => [
            'title' => 'Så går det till – från beställning till NIPT-svar',
            'desc'  => 'Fyra steg: beställ så skickas provkitet inom 24 timmar, lämna blodprov på en klinik nära dig, lämna in kitet hos ett PostNord-ombud och få svar i patientportalen inom 6–10 arbetsdagar.',
        ],
        'har-finns-vi' => [
            'title' => 'NIPT-provtagning nära dig – över ' . niptonline_n_total() . ' ställen i Sverige',
            'desc'  => 'Hitta provtagning för NIPT på över ' . niptonline_n_total() . ' ställen i över ' . niptonline_n_orter() . ' orter. Finns ingen nära dig kan din vårdcentral hjälpa till — allt som behövs finns i provkitet.',
        ],
        'jamfor-provpaket' => [
            'title' => 'Jämför NIPT-paket – Basic, Standard och Pro',
            'desc'  => 'Se exakt vad som ingår i varje provpaket: trisomier, könskromosomavvikelser, 92 mikrodeletionssyndrom och tvillingalternativ. Priser från 4 290 kr.',
        ],
        'vanliga-fragor' => [
            'title' => 'Vanliga frågor om NIPT',
            'desc'  => 'Svar på de vanligaste frågorna om NIPT: träffsäkerhet, fetal fraktion, tvillingar, pris, KUB-jämförelse och vad som händer vid förhöjd sannolikhet.',
        ],
        'om-oss' => [
            'title' => 'Om NiptOnline – digital fosterdiagnostik',
            'desc'  => 'Vi gör NIPT tillgängligt i hela Sverige genom en helt digital modell — utan väntelista och utan resa till en storstadsklinik.',
        ],
        'faktakollen' => [
            'title' => 'Faktakollen – kromosomavvikelser som NIPT screenar för',
            'desc'  => 'Saklig fakta i vanligt språk om syndromen och kromosomavvikelserna NIPT kan upptäcka — från Downs syndrom till sällsynta mikrodeletioner.',
        ],
        'patientportalen' => [
            'title' => 'Patientportalen – följ din NIPT-undersökning',
            'desc'  => 'Logga in för att följa din undersökning, läsa ditt provsvar och skriva till din ansvariga läkare. Här kan du också få din processlänk skickad på nytt.',
        ],
        'kopvillkor'       => [ 'title' => 'Köpvillkor',        'desc' => 'Villkor för köp av NIPT hos niptonline.se: beställning, priser, leverans, ångerrätt och återbetalning.' ],
        'integritetspolicy'=> [ 'title' => 'Integritetspolicy',  'desc' => 'Så behandlar niptonline.se dina personuppgifter och dina hälsouppgifter.' ],
        'cookie-policy'    => [ 'title' => 'Cookie Policy',      'desc' => 'Så använder niptonline.se cookies.' ],
        'en' => [
            'title' => 'NIPT in Sweden – Swedac-accredited analysis',
            'desc'  => 'Test kit shipped within 24 hours. Testing at over ' . niptonline_n_total() . ' locations across Sweden, analysis in Gothenburg. Results in 6–10 working days. From 4,290 SEK — testing and shipping included.',
        ],
        'ar' => [
            'title' => 'تحليل NIPT في السويد – معتمد من Swedac',
            'desc'  => 'يُشحن طقم الفحص خلال 24 ساعة. سحب العينة في أكثر من ' . niptonline_n_total() . ' موقعاً في السويد، والتحليل في يوتوبوري. النتيجة خلال 6–10 أيام عمل. ابتداءً من 4,290 كرونة سويدية — شاملاً سحب العينة والشحن.',
        ],
    ];
}

/** Aktuell sidas SEO-post, eller null. */
function niptonline_current_seo() {
    $map = niptonline_seo_meta();
    if ( is_front_page() ) return $map['_front'];
    if ( ! is_page() ) return null;
    $slug = get_post_field( 'post_name', get_queried_object_id() );
    return isset( $map[ $slug ] ) ? $map[ $slug ] : null;
}

/** Sidor som aldrig ska indexeras. */
function niptonline_is_noindex() {
    // 'ar' noindexas tills vidare: arabisk text måste granskas av en
    // arabisktalande innan sidan är redo att indexeras (se niptonline-todo).
    // 'jamforelse' noindexas tills juristen sett den jämförande texten om
    // namngivna konkurrenter (se niptonline-todo).
    return is_page( [ 'kassa', 'tack', 'nipt-process', 'avslojande', 'ar', 'jamforelse' ] );
}

/* ---------- Title ---------- */
add_filter( 'pre_get_document_title', 'niptonline_document_title', 20 );
function niptonline_document_title( $title ) {
    if ( $seo = niptonline_current_seo() ) {
        return $seo['title'] . ( is_front_page() ? '' : ' | NiptOnline' );
    }
    // Faktakollens syndromsidor: beskrivande suffix i stället för bara sidnamnet.
    if ( is_page() && get_post_parent( get_queried_object_id() ) ) {
        $parent = get_post_parent( get_queried_object_id() );
        if ( $parent && $parent->post_name === 'faktakollen' ) {
            return get_the_title() . ': symtom, orsak och vad NIPT visar | NiptOnline';
        }
    }
    if ( is_page() ) return get_the_title() . ' | NiptOnline';
    return $title;
}

/* ---------- Meta description, robots, Open Graph, Twitter ---------- */
add_action( 'wp_head', 'niptonline_head_meta', 1 );
function niptonline_head_meta() {
    $seo  = niptonline_current_seo();
    $desc = $seo ? $seo['desc'] : '';

    if ( ! $desc && is_page() && get_post_parent( get_queried_object_id() ) ) {
        $parent = get_post_parent( get_queried_object_id() );
        if ( $parent && $parent->post_name === 'faktakollen' ) {
            $desc = get_the_title() . ' — vad tillståndet innebär, hur vanligt det är och vad ett NIPT-resultat betyder. Saklig fakta i vanligt språk.';
        }
    }

    if ( niptonline_is_noindex() ) {
        echo '<meta name="robots" content="noindex, follow">' . "\n";
    }

    if ( $desc ) {
        echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
    }

    $title = wp_get_document_title();
    $url   = is_front_page() ? home_url( '/' ) : get_permalink();
    // TODO: byt till en egen 1200x630-bild när en sådan finns. om-oss-hero.jpg
    // (1800x771) är den befintliga bild som ligger närmast OG:s format.
    $img   = NIPT_THEME_URL . '/assets/images/om-oss-hero.jpg';

    $og_locale = is_page( 'en' ) ? 'en_US' : ( is_page( 'ar' ) ? 'ar_AR' : 'sv_SE' );

    echo '<meta property="og:type" content="website">' . "\n";
    echo '<meta property="og:site_name" content="NiptOnline">' . "\n";
    echo '<meta property="og:locale" content="' . esc_attr( $og_locale ) . '">' . "\n";
    echo '<meta property="og:title" content="' . esc_attr( $title ) . '">' . "\n";
    if ( $desc ) echo '<meta property="og:description" content="' . esc_attr( $desc ) . '">' . "\n";
    echo '<meta property="og:url" content="' . esc_url( $url ) . '">' . "\n";
    echo '<meta property="og:image" content="' . esc_url( $img ) . '">' . "\n";
    echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
    echo '<meta name="twitter:title" content="' . esc_attr( $title ) . '">' . "\n";
    if ( $desc ) echo '<meta name="twitter:description" content="' . esc_attr( $desc ) . '">' . "\n";
    echo '<meta name="twitter:image" content="' . esc_url( $img ) . '">' . "\n";
}

/**
 * hreflang-alternates mellan startsidan och dess engelska/norska
 * motsvarigheter. Skrivs bara ut på startsidan och /en/ (arabiska sidan är borttagen ur växlare och hreflang).
 */
add_action( 'wp_head', 'niptonline_hreflang', 1 );
function niptonline_hreflang() {
    if ( ! is_front_page() && ! is_page( 'en' ) ) return;
    echo '<link rel="alternate" hreflang="sv" href="' . esc_url( home_url( '/' ) ) . '">' . "\n";
    echo '<link rel="alternate" hreflang="en" href="' . esc_url( home_url( '/en/' ) ) . '">' . "\n";
    echo '<link rel="alternate" hreflang="nb-NO" href="' . esc_url( niptonline_no_site_url() ) . '">' . "\n";
    echo '<link rel="alternate" hreflang="x-default" href="' . esc_url( home_url( '/' ) ) . '">' . "\n";
}

/* ---------- Favicon / webbplatsikon ----------
 * WP:s egna site_icon-taggar märker 150 px- och 300 px-filerna som 32x32 resp. 192x192.
 * Google kräver kvadratiska ikoner i multiplar av 48 px, så vi skriver ut explicita taggar
 * (filer i uploads/2026/09/, skapade ur nip-v2.png). Filter ersätter WP:s taggar → inga dubbletter. */
add_filter( 'site_icon_meta_tags', 'niptonline_site_icon_tags' );
function niptonline_site_icon_tags( $tags ) {
    $b = home_url( '/wp-content/uploads/2026/09/nip-v2' );
    return [
        '<link rel="icon" href="' . $b . '-48x48.png" sizes="48x48" type="image/png" />',
        '<link rel="icon" href="' . $b . '-96x96.png" sizes="96x96" type="image/png" />',
        '<link rel="icon" href="' . $b . '-192x192.png" sizes="192x192" type="image/png" />',
        '<link rel="apple-touch-icon" href="' . $b . '-180x180.png" />',
        '<meta name="msapplication-TileImage" content="' . $b . '-270x270.png" />',
    ];
}

/* ---------- Strukturerad data ---------- */
add_action( 'wp_head', 'niptonline_schema', 2 );
function niptonline_schema() {
    if ( niptonline_is_noindex() ) return;

    $org = [
        '@type'       => 'Organization',
        '@id'         => home_url( '/#organization' ),
        'name'        => 'NiptOnline',
        'legalName'   => 'Galenius Health AB',
        'url'         => home_url( '/' ),
        'logo'        => NIPT_THEME_URL . '/assets/images/niptonline-logo.png',
        'email'       => 'info@niptonline.se',
        'description' => 'Digital vårdgivare som erbjuder NIPT i hela Sverige. Registrerad vårdgivare hos Inspektionen för vård och omsorg (IVO).',
        'areaServed'  => [ '@type' => 'Country', 'name' => 'Sverige' ],
    ];

    // WebSite-noden hör bara hemma på startsidan (Googles krav för webbplatsnamn).
    $graph = [ $org ];
    if ( is_front_page() ) {
        $graph[] = [
            '@type'         => 'WebSite',
            '@id'           => home_url( '/#website' ),
            'url'           => home_url( '/' ),
            // Webbplatsnamn i Google: "NiptOnline". Domänen i gemener ("niptonline.se")
            // får INTE ligga i alternateName – då väljer Google den stavningen.
            'name'          => 'NiptOnline',
            'alternateName' => [ 'NIPT Online' ],
            'publisher'     => [ '@id' => home_url( '/#organization' ) ],
            'inLanguage'    => 'sv-SE',
        ];
    }

    // Produktdata på de sidor där paketen faktiskt presenteras.
    if ( is_front_page() || is_page( [ 'nipt-pris', 'jamfor-provpaket' ] ) ) {
        // Rullande 1 år framåt varje sideladdning — ingen manuell underhållsdatum att glömma.
        $price_valid_until = gmdate( 'Y-m-d', strtotime( '+1 year' ) );
        foreach ( niptonline_packages() as $slug => $p ) {
            $graph[] = [
                '@type'       => 'Product',
                'name'        => $p['name'],
                'description' => $p['desc'],
                'image'       => NIPT_THEME_URL . '/assets/images/nipt-icon-round.png',
                'brand'       => [ '@type' => 'Brand', 'name' => 'NiptOnline' ],
                'category'    => 'Fosterdiagnostik',
                'offers'      => [
                    '@type'               => 'Offer',
                    'price'               => (string) $p['price'],
                    'priceCurrency'       => 'SEK',
                    'priceValidUntil'     => $price_valid_until,
                    'availability'        => 'https://schema.org/InStock',
                    'url'                 => home_url( '/kassa/?paket=' . $slug ),
                    'seller'              => [ '@id' => home_url( '/#organization' ) ],
                    // Frakt ingår i priset (köpvillkor §4): kitet skickas inom 24h, fritt inom Sverige.
                    // Ingen transitTid anges — ägaren vill inte utlova en leveranstid, bara avsändningstiden.
                    'shippingDetails'     => [
                        '@type'              => 'OfferShippingDetails',
                        'shippingRate'       => [ '@type' => 'MonetaryAmount', 'value' => '0', 'currency' => 'SEK' ],
                        'shippingDestination'=> [ '@type' => 'DefinedRegion', 'addressCountry' => 'SE' ],
                        'deliveryTime'       => [
                            '@type'        => 'ShippingDeliveryTime',
                            'handlingTime' => [ '@type' => 'QuantitativeValue', 'minValue' => 0, 'maxValue' => 1, 'unitCode' => 'DAY' ],
                        ],
                    ],
                    // 14 dagars ångerrätt enligt köpvillkor §6 (gäller tills förseglingen bryts/provet skickats in).
                    'hasMerchantReturnPolicy' => [
                        '@type'                => 'MerchantReturnPolicy',
                        'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
                        'merchantReturnDays'   => 14,
                        'returnFees'           => 'https://schema.org/FreeReturn',
                        'applicableCountry'    => 'SE',
                    ],
                ],
            ];
        }
    }

    // Brödsmulor för Faktakollens syndromsidor.
    if ( is_page() && get_post_parent( get_queried_object_id() ) ) {
        $parent = get_post_parent( get_queried_object_id() );
        if ( $parent && $parent->post_name === 'faktakollen' ) {
            $graph[] = [
                '@type'           => 'BreadcrumbList',
                'itemListElement' => [
                    [ '@type' => 'ListItem', 'position' => 1, 'name' => 'Start',       'item' => home_url( '/' ) ],
                    [ '@type' => 'ListItem', 'position' => 2, 'name' => 'Faktakollen', 'item' => home_url( '/faktakollen/' ) ],
                    [ '@type' => 'ListItem', 'position' => 3, 'name' => get_the_title() ],
                ],
            ];
        }
    }

    echo '<script type="application/ld+json">'
       . wp_json_encode( [ '@context' => 'https://schema.org', '@graph' => $graph ],
                         JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE )
       . '</script>' . "\n";
}

/**
 * FAQPage-schema. Anropas från de mallar som har en FAQ, med en array
 * [ fråga => svar ]. Hålls medvetet kurerad i stället för att skrapas ur
 * HTML:en, så att den inte tyst går sönder när markeringen ändras.
 */
function niptonline_faq_schema( array $qa ) {
    $items = [];
    foreach ( $qa as $q => $a ) {
        $items[] = [
            '@type'          => 'Question',
            'name'           => $q,
            'acceptedAnswer' => [ '@type' => 'Answer', 'text' => $a ],
        ];
    }
    echo '<script type="application/ld+json">'
       . wp_json_encode( [ '@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $items ],
                         JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE )
       . '</script>' . "\n";
}

/* ---------- Håll transaktionssidor utanför sitemap ---------- */
add_filter( 'wp_sitemaps_posts_query_args', function ( $args, $post_type ) {
    if ( 'page' !== $post_type ) return $args;
    $exclude = [];
    foreach ( [ 'kassa', 'tack', 'nipt-process', 'avslojande' ] as $slug ) {
        if ( $p = get_page_by_path( $slug ) ) $exclude[] = $p->ID;
    }
    if ( $exclude ) $args['post__not_in'] = array_merge( $args['post__not_in'] ?? [], $exclude );
    return $args;
}, 10, 2 );


/* =====================================================================
 * Fas 17 (2026-09-29) – delade trust-komponenter.
 * Definieras EN gång här och anropas från mallarna, i stället för att
 * dupliceras. (Jämför provpaket-tabellen, som ligger hårdkodad i både
 * front-page.php och page-jamfor-provpaket.php – gör inte om det.)
 * ===================================================================== */

/** Liten bock-ikon. */
function niptonline_check_svg( $size = 16 ) {
    return '<svg width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24" fill="none" aria-hidden="true">'
         . '<path d="M5 12.5l4.5 4.5L19 7.5" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
}

/**
 * Återkommande trust-rad.
 *
 * Ordningen är medveten: täckningen står FÖRE orten, så att "Göteborg"
 * läses som ett faktum om laboratoriet och inte som att verksamheten
 * bara finns där.
 */
function niptonline_trust_row() {
    $shield = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l7.5 3.2v5.1c0 4.7-3.2 8.4-7.5 10.4-4.3-2-7.5-5.7-7.5-10.4V6.2L12 3Z"/><path d="M8.6 12.2l2.4 2.4 4.6-4.8"/></svg>';
    $pin    = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21.5s7-6 7-11.5a7 7 0 1 0-14 0c0 5.5 7 11.5 7 11.5Z"/><circle cx="12" cy="10" r="2.6"/></svg>';
    $clock  = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/></svg>';
    ?>
    <div class="nipt-trust-row">
      <span><?php echo $pin; ?>Över <?php echo (int) niptonline_n_total(); ?> provtagningsställen</span>
      <i aria-hidden="true"></i>
      <span><?php echo $shield; ?>Swedac-ackrediterad analys i Göteborg</span>
      <i aria-hidden="true"></i>
      <span><?php echo $clock; ?>Svar 6–10 arbetsdagar</span>
    </div>
    <?php
}

/**
 * "Inga lediga tider hos din klinik?" – saknar önskad klinik lediga tider kan kundtjänst
 * oftast ordna det. Texten ägs av ägaren (2026-10-20) – "hjälper vi dig", inte "garanterar",
 * eftersom det inte alltid går. Sedan 2026-10-25 ligger rutan direkt under listan med
 * provtagningsställen och e-postlänken är en knapp ("Mejla oss"). Samma svar finns också som
 * FAQ-fråga (landing-components.php).
 *
 * $ort tomt = generell variant (kartsidan). Mailtolänken får ämnesrad med ort.
 * $inline = true skriver bara rutan (för placering inuti en annan sektion).
 */
function niptonline_no_slots_notice( $ort = '', $inline = false ) {
    $subject = $ort !== '' ? 'Hjälp med provtagningstid – ' . $ort : 'Hjälp med provtagningstid';
    $href    = 'mailto:info@niptonline.se?subject=' . rawurlencode( $subject );
    $lead    = $ort !== ''
        ? 'Har din önskade provtagningsklinik inga tillgängliga tider hjälper vi dig.'
        : 'Hittar du ingen klinik med tillgängliga tider hjälper vi dig.';
    if ( ! $inline ) : ?>
  <section style="padding:0 0 46px;">
    <div class="wrap" style="max-width:760px;">
    <?php endif; ?>
      <div class="nipt-notice" id="inga-lediga-tider">
        <h2>Inga lediga tider hos din klinik?</h2>
        <p><?php echo esc_html( $lead ); ?> Mejla oss så ordnar vi det åt dig.</p>
        <p class="nipt-notice-cta"><a href="<?php echo esc_attr( $href ); ?>" class="pill-btn nipt-btn nipt-btn--primary nipt-btn--sm"<?php echo niptonline_umami_attrs( 'mejla_oss', [ 'plats' => 'ruta' ] ); ?>>Mejla oss</a> <span class="nipt-notice-addr">info@niptonline.se</span></p>
      </div>
    <?php if ( ! $inline ) : ?>
    </div>
  </section>
    <?php endif;
}

/**
 * "Allt ingår" – varje rad är belagd i köpvillkoren eller av ägaren
 * (provtagningsavgiften bekräftad 2026-09-29). Ändra inte utan att
 * kontrollera att posten fortfarande stämmer.
 */
function niptonline_included_block( $lang = 'sv' ) {
    if ( 'en' === $lang ) {
        $items = [
            'Test kit shipped within 24 hours',
            'Free shipping',
            'Blood draw at a testing clinic',
            'Prepaid return shipping',
            'Analysis at a Swedac-accredited laboratory',
            'You are assigned your own responsible doctor',
            'Follow-up if increased probability is found',
            'No further fees',
        ];
        ?>
        <div class="nipt-incl">
          <h3>Everything you need for your NIPT is included</h3>
          <p>You pay nothing at the testing location, and no further fees are added later in your order.</p>
          <ul>
            <?php foreach ( $items as $i ) : ?>
              <li><?php echo niptonline_check_svg( 17 ); ?><span><?php echo esc_html( $i ); ?></span></li>
            <?php endforeach; ?>
          </ul>
          <p class="nipt-incl-note"><strong>Ultrasound is not included</strong> — that is a separate examination carried out as part of your regular prenatal care, with your midwife. An early ultrasound is recommended before NIPT to confirm gestational age and the number of fetuses, but it is not a requirement, and you do not need to book a private scan. The choice is yours.</p>
        </div>
        <?php
        return;
    }
    if ( 'ar' === $lang ) {
        $items = [
            'يُشحن طقم الفحص خلال 24 ساعة',
            'شحن مجاني',
            'سحب الدم في عيادة سحب العينات',
            'شحن إرجاع مدفوع مسبقاً',
            'تحليل في مختبر معتمد من Swedac',
            'يُخصَّص لك طبيب مسؤول خاص بك',
            'متابعة في حال وجود احتمالية مرتفعة',
            'لا رسوم إضافية',
        ];
        ?>
        <div class="nipt-incl">
          <h3>كل ما تحتاجينه لتحليل NIPT مُدرج في السعر</h3>
          <p>لا تدفعين شيئاً في موقع سحب العينة، ولا تُضاف أي رسوم لاحقاً في طلبك.</p>
          <ul>
            <?php foreach ( $items as $i ) : ?>
              <li><?php echo niptonline_check_svg( 17 ); ?><span><?php echo esc_html( $i ); ?></span></li>
            <?php endforeach; ?>
          </ul>
          <p class="nipt-incl-note"><strong>الموجات فوق الصوتية غير مشمولة</strong> — فهي فحص منفصل يُجرى ضمن متابعة الحمل الاعتيادية لدى القابلة. يُنصح بإجراء موجات فوق صوتية مبكرة قبل تحليل NIPT لتحديد عمر الحمل وعدد الأجنة، لكنها ليست شرطاً، ولست بحاجة لحجز فحص خاص. القرار يعود إليك.</p>
        </div>
        <?php
        return;
    }
    $items = [
        'Provkitet skickas inom 24 timmar',
        'Fri frakt hem',
        'Provtagning på provtagningsklinik',
        'Förbetald returfrakt',
        'Analys på Swedac-ackrediterat laboratorium',
        'Du tilldelas egen ansvarig läkare',
        'Uppföljning vid förhöjd sannolikhet',
        'Inga avgifter tillkommer',
    ];
    ?>
    <div class="nipt-incl">
      <h3>Allt som behövs för ditt NIPT ingår</h3>
      <p>Du betalar ingenting till provtagningsstället, och inga avgifter tillkommer senare i beställningen.</p>
      <ul>
        <?php foreach ( $items as $i ) : ?>
          <li><?php echo niptonline_check_svg( 17 ); ?><span><?php echo esc_html( $i ); ?></span></li>
        <?php endforeach; ?>
      </ul>
      <p class="nipt-incl-note"><strong>Ultraljud ingår inte</strong> — det är en separat undersökning som görs inom mödravården, hos din barnmorska. Ett tidigt ultraljud rekommenderas före NIPT för att fastställa graviditetsvecka och antal foster, men det är inte ett krav, och du behöver inte beställa någon privat undersökning. Valet är ditt.</p>
    </div>
    <?php
}

/**
 * Prismatchning. $full = true visar de sex kriterierna (villkorssidan),
 * annars en kort ruta med länk vidare.
 */
function niptonline_pricematch_box( $full = false ) {
    $criteria = [
        'samma analysomfattning — samma kromosomavvikelser och samma panelbredd',
        'analys på ett svenskt laboratorium ackrediterat enligt ISO 15189',
        'provtagning på provtagningsklinik',
        'provsvar genom läkare, med uppföljning vid förhöjd sannolikhet',
        'svensk vårdgivare registrerad hos IVO',
        'allt ingår i det annonserade priset — provtagning, frakt och returfrakt. Tillkommer avgifter senare i beställningen räknas de in i jämförelsen',
    ];
    ?>
    <div class="nipt-pm">
      <h3>Prismatchning</h3>
      <p>Hittar du samma NIPT till ett lägre <strong>totalpris</strong> matchar vi det.</p>
      <?php if ( $full ) : ?>
        <p>För att ett test ska räknas som likvärdigt ska det uppfylla samma krav som vårt:</p>
        <ol>
          <?php foreach ( $criteria as $c ) : ?><li><?php echo esc_html( $c ); ?></li><?php endforeach; ?>
        </ol>
        <p>Anspråk görs inom 30 dagar från beställning till <a href="mailto:info@niptonline.se" style="color:var(--rose-deep);font-weight:600;">info@niptonline.se</a>. Mellanskillnaden återbetalas till samma betalmetod som användes vid köpet, så snart ärendet verifierats.</p>
        <p style="padding-top:14px;border-top:1px solid var(--mist);"><strong>Vi jämför mot ordinarie pris.</strong> Prismatchningen gäller inte mot tidsbegränsade kampanjer, rabattkoder, personliga erbjudanden eller medlemspriser, och inte mot paketpriser där NIPT säljs tillsammans med andra tjänster. Den kan inte heller kombineras med rabattkod på din egen beställning.</p>
      <?php else : ?>
        <p><a href="<?php echo esc_url( home_url( '/prismatchning/' ) ); ?>" class="text-link">Så fungerar prismatchningen <svg width="13" height="13" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></a></p>
      <?php endif; ?>
    </div>
    <?php
}

/**
 * Faktatabell för /jamforelse/ ("Vi tål att jämföras").
 *
 * Varje uppgift om Niftytest/Babyscreen är hämtad från deras egna
 * webbplatser och daterad. Källorna (URL + citat) ligger INTE här utan i
 * den interna, opublicerade filen jamforelsesida-underlag.md — sidan
 * länkar medvetet inte ut till konkurrenterna (ägarbeslut 2026-10-07).
 * Kontrollera uppgifterna på nytt mot konkurrenternas live-sidor innan
 * noindex tas bort, priser/ackreditering kan ha ändrats sedan dess.
 */
function niptonline_comparison_table() {
    $checked = '7 oktober 2026';
    $rows = [
        [
            'label' => 'Analysomfattning',
            'us'    => 'Upp till 92 mikrodeletionssyndrom och samtliga 22 autosompar, utöver trisomi 13/18/21 och könskromosomavvikelser (Pro-paketet).',
            'a'     => 'Upp till 92+ mikrodeletioner (NIFTY Pro), utöver trisomi 13/18/21 och könskromosomavvikelser — enda konkurrenten med en analysomfattning i samma klass.',
            'b'     => 'Trisomi 13, 18 och 21 samt foster-kön. Ingen uppgift om könskromosomavvikelser eller mikrodeletioner på deras webbplats.',
        ],
        [
            'label' => 'Laboratorieackreditering',
            'us'    => 'ISO 15189, ackrediterat av Swedac (Sverige).',
            'a'     => 'Uppger själva "ISO 15189-ackrediterat", men anger inget ackrediteringsorgan. Analysen görs av BGI, som inte är svenskt — Swedac ackrediterar inte utländska laboratorier.',
            'b'     => 'Inte ackrediterat. Enligt babyscreen.se arbetar nuvarande laboratoriet (iLab) aktivt mot att uppnå egen ackreditering.',
        ],
        [
            'label' => 'Var provet analyseras',
            'us'    => 'Göteborg, Sverige (Life Genomics).',
            'a'     => 'Anges inte på deras webbplats.',
            'b'     => 'Göteborg, Sverige (iLab).',
        ],
        [
            'label' => 'Svensk vårdgivare registrerad hos IVO',
            'us'    => 'Ja.',
            'a'     => 'Anges inte på deras webbplats.',
            'b'     => 'Anges inte på deras webbplats.',
        ],
        [
            'label' => 'Provsvar genom läkare, med uppföljning',
            'us'    => 'Ja.',
            'a'     => 'Anges inte — svar levereras i en patientportal, ingen läkare nämns i samband med svaret.',
            'b'     => 'Namngiven medicinskt ansvarig läkare (specialist i obstetrik/gynekologi).',
        ],
        [
            'label' => 'Totalpris',
            'us'    => 'Från 4 290 kr. Provtagning, frakt, returfrakt, analys och läkarsvar ingår — inga tillkommande avgifter.',
            'a'     => 'NIFTY Basic 4 490 kr, NIFTY Pro 6 990 kr. Hembesök i Stockholm/Göteborg ingår enligt deras webbplats.',
            'b'     => 'Deras synliga paket säljs tillsammans med ultraljud (från 5 490 kr) — inget renodlat NIPT-pris anges, vilket gör en direkt prisjämförelse missvisande.',
        ],
    ];
    ?>
    <div class="nipt-cf" role="table">
      <div class="nipt-cf-row nipt-cf-head" role="row">
        <div class="nipt-cf-cell nipt-cf-label" role="columnheader"></div>
        <div class="nipt-cf-cell nipt-cf-us" role="columnheader">niptonline.se</div>
        <div class="nipt-cf-cell" role="columnheader">Niftytest</div>
        <div class="nipt-cf-cell" role="columnheader">Babyscreen</div>
      </div>
      <?php foreach ( $rows as $r ) : ?>
      <div class="nipt-cf-row" role="row">
        <div class="nipt-cf-cell nipt-cf-label" role="rowheader"><?php echo esc_html( $r['label'] ); ?></div>
        <div class="nipt-cf-cell nipt-cf-us" data-col="niptonline.se" role="cell"><?php echo esc_html( $r['us'] ); ?></div>
        <div class="nipt-cf-cell" data-col="Niftytest" role="cell"><?php echo esc_html( $r['a'] ); ?></div>
        <div class="nipt-cf-cell" data-col="Babyscreen" role="cell"><?php echo esc_html( $r['b'] ); ?></div>
      </div>
      <?php endforeach; ?>
    </div>
    <p class="nipt-cf-note">Senast kontrollerat: <?php echo esc_html( $checked ); ?>. Priser och ackrediteringsstatus hos andra aktörer kan ändras — hittar du en avvikelse, hör gärna av dig till <a href="mailto:info@niptonline.se">info@niptonline.se</a>.</p>
    <?php
}

/**
 * Kort "Var analyseras ditt prov"-block med länk till den fulla sidan.
 * $link=false på själva sidan, annars länkar "Läs mer" till sig själv.
 */
function niptonline_lab_block( $link = true ) {
    ?>
    <div class="nipt-lab">
      <div>
        <div class="eyebrow" style="margin-bottom:14px;">Var analyseras ditt prov?</div>
        <h2 class="heading-lg" style="font-size:30px;line-height:1.22;margin-bottom:16px;">Analysen sker i Sverige, på ett ackrediterat laboratorium</h2>
        <p style="font-size:15px;line-height:1.7;margin-bottom:14px;">Ditt prov analyseras i Göteborg hos vår samarbetspartner Life Genomics — ett laboratorium ackrediterat av Swedac enligt ISO 15189. Ackrediteringen innebär att verksamheten granskas löpande av en oberoende myndighet, att varje analys är spårbar och att kvalitetskraven är definierade och kontrollerade.</p>
        <p style="font-size:15px;line-height:1.7;margin-bottom:18px;">Det finns aktörer på den svenska marknaden som skickar prover utomlands för analys. Din NIPT-analys görs i Göteborg.</p>
        <?php if ( $link ) : ?><a href="<?php echo esc_url( home_url( '/var-analyseras-ditt-prov/' ) ); ?>" class="text-link">Läs mer om analysen <svg width="13" height="13" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></a><?php endif; ?>
      </div>
      <div class="nipt-lab-facts">
        <dl>
          <dt>Analysort</dt><dd>Göteborg, Sverige</dd>
          <dt>Ackreditering</dt><dd>Swedac, enligt ISO 15189</dd>
          <dt>Laboratorium</dt><dd>Life Genomics, verksamt sedan 2014</dd>
          <dt>Svarstid</dt><dd>6–10 arbetsdagar</dd>
        </dl>
      </div>
    </div>
    <?php
}


/**
 * Renderar provpaketskorten från niptonline_packages().
 *
 * Används av startsidan, /nipt-pris/, /har-finns-vi/ och stadssidorna. Priser, namn och
 * köplänkar (/kassa/?paket=<slug>) kommer bara härifrån. Jämförelsetabellen i
 * page-jamfor-provpaket.php är fortfarande hårdkodad och bör på sikt läsa från samma källa.
 *
 * $args['compact'] = true lägger till elementen för den kompakta mobilvarianten (en rad om
 * paketet + "Visa mer"). De är dolda på skrivbord och visas bara under .tier-grid--compact
 * på smala skärmar (style.css). Utan compact är markeringen identisk med tidigare.
 */
function niptonline_tier_cards( $lang = 'sv', array $args = [] ) {
    $compact       = ! empty( $args['compact'] );
    $watermark = '<svg class="tier-watermark" viewBox="0 0 200 200" width="180" height="180" fill="none" stroke="#ffffff" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"><path d="M92 20c-24 9-40 33-40 60 0 18 7 33 19 43-12 3-21 14-21 26 0 16 13 27 28 27h15c18 0 34-15 34-33v-10c16-5 28-20 28-38 0-22-18-40-40-40-5 0-11 1-15 4" /><circle cx="97" cy="52" r="10" fill="#ffffff" stroke="none" /></svg>';
    $cta_word      = 'sv' === $lang ? 'Beställ' : ( 'en' === $lang ? 'Order' : 'اطلب' );
    $unit          = 'sv' === $lang ? 'kr' : ( 'en' === $lang ? 'SEK' : 'كرونة سويدية' );
    $thousands_sep = 'sv' === $lang ? ' ' : ',';
    $eyebrow_txt   = 'sv' === $lang ? 'NIPT-paket' : ( 'en' === $lang ? 'NIPT package' : 'باقة NIPT' );
    $inclusive_txt = 'sv' === $lang ? 'Allt ingår i priset' : ( 'en' === $lang ? 'Everything included in the price' : 'كل شيء مشمول في السعر' );
    foreach ( niptonline_packages( $lang ) as $slug => $p ) :
        $cls   = 'tier-card' . ( $p['featured'] ? ' featured' : '' );
        $group = ( 0 === strpos( $slug, 'twins-' ) ) ? 'twins' : 'single';
        ?>
        <div class="<?php echo esc_attr( $cls ); ?>" data-group="<?php echo esc_attr( $group ); ?>">
          <div class="tier-surface"><?php if ( $p['featured'] ) echo $watermark; ?><div class="tier-sheen" aria-hidden="true"></div></div>
          <?php if ( 'twins-pro' === $slug ) : ?>
            <span class="tier-badge badge-left"><?php echo esc_html( niptonline_packages( $lang )['twins-basic']['badge'] ); ?></span>
            <span class="tier-badge"><?php echo esc_html( niptonline_packages( $lang )['pro']['badge'] ); ?></span>
          <?php elseif ( $p['badge'] ) : ?>
            <span class="tier-badge"><?php echo esc_html( $p['badge'] ); ?></span>
          <?php endif; ?>
          <div class="tier-content">
            <div class="tier-head">
              <div class="tier-eyebrow"><?php echo esc_html( $eyebrow_txt ); ?></div>
              <div class="tier-name"><?php echo esc_html( $p['label'] ); ?></div>
              <?php if ( ! empty( $p['tagline'] ) ) : ?><div class="tier-tagline"><?php echo esc_html( $p['tagline'] ); ?></div><?php endif; ?>
            </div>
            <div class="tier-price"><bdi><?php echo esc_html( number_format( $p['price'], 0, '', $thousands_sep ) ); ?></bdi> <span class="unit"><?php echo esc_html( $unit ); ?></span></div>
            <div class="tier-inclusive"><?php echo esc_html( $inclusive_txt ); ?></div>
            <?php if ( $compact ) : ?>
            <div class="tier-oneliner"><?php echo esc_html( $p['compact'] ?? $p['desc'] ); ?></div>
            <button type="button" class="tier-more" aria-expanded="false" aria-controls="tier-list-<?php echo esc_attr( $slug ); ?>">Visa mer</button>
            <?php endif; ?>
            <div class="tier-rule"></div>
            <ul class="tier-checklist"<?php echo $compact ? ' id="tier-list-' . esc_attr( $slug ) . '"' : ''; ?>>
              <?php foreach ( $p['items'] as $i ) : ?>
                <li><span class="tier-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="4 12 9 17 20 6" /></svg></span><?php echo wp_kses_post( $i ); ?></li>
              <?php endforeach; ?>
            </ul>
            <?php $kassa_qs = 'sv' === $lang ? "?paket=$slug" : "?paket=$slug&lang=$lang"; ?>
            <a href="<?php echo esc_url( home_url( '/kassa/' . $kassa_qs ) ); ?>" class="tier-cta"<?php echo 'sv' === $lang ? niptonline_umami_attrs( 'bestall_klick' ) : ''; ?>><?php echo esc_html( $cta_word . ' ' . $p['label'] ); ?><span class="tier-cta-arrow" aria-hidden="true">&rarr;</span></a>
          </div>
        </div>
        <?php
    endforeach;
}

/**
 * Växlingsknapp Enkelgraviditet/Tvillinggraviditet ovanför .tier-grid.
 *
 * Renderas direkt före anropet till niptonline_tier_cards() — JS i
 * site.js letar upp griden som nästa element och togglar dess
 * [data-active]-attribut, som i sin tur styr vilka .tier-card[data-group]
 * som visas (se style.css). Ren UI-växling, ändrar inget i
 * niptonline_packages()-datan.
 */
function niptonline_tier_switch( $lang = 'sv' ) {
    $single_txt = 'sv' === $lang ? 'Enkelgraviditet' : ( 'en' === $lang ? 'Single pregnancy' : 'حمل مفرد' );
    $twins_txt  = 'sv' === $lang ? 'Tvillinggraviditet' : ( 'en' === $lang ? 'Twin pregnancy' : 'حمل توأم' );
    ?>
    <div class="nipt-pt-switch" role="group">
      <button type="button" class="is-active" data-set="single" aria-pressed="true"><?php echo esc_html( $single_txt ); ?></button>
      <button type="button" data-set="twins" aria-pressed="false"><?php echo esc_html( $twins_txt ); ?></button>
    </div>
    <?php
}


/**
 * Renderar en lista provtagningsställen. Används av de lokala sidorna.
 *
 * Mobila vårdenheter märks ut — de besöker orten enligt schema och är inte
 * mottagningar med fasta öppettider. En besökare som kommer hit från Google
 * har inte sett kartan och behöver veta skillnaden.
 */
function niptonline_clinic_list( $key, $heading = '' ) {
    $items = niptonline_clinics( $key );
    if ( ! $items ) return;
    if ( $heading ) {
        echo '<h3 class="nipt-cl-h">' . esc_html( $heading ) . ' <span>' . count( $items ) . ' st</span></h3>';
    }
    niptonline_clinic_data_note( $items );
    echo '<ul class="nipt-cl">';
    foreach ( $items as $c ) {
        niptonline_clinic_li( $c );
    }
    echo '</ul>';
}

/**
 * ItemList med Place för provtagningsställena.
 *
 * Medvetet INTE LocalBusiness: klinikerna är fristående vårdgivare, inte
 * niptonline.se:s egna mottagningar. Place beskriver en plats utan att göra
 * anspråk på verksamheten.
 */
function niptonline_places_schema( array $keys, $city ) {
    $list = [];
    $i = 1;
    foreach ( $keys as $k ) {
        foreach ( niptonline_clinics( $k ) as $c ) {
            $list[] = [
                '@type'    => 'ListItem',
                'position' => $i++,
                'item'     => [
                    '@type'   => 'Place',
                    'name'    => $c['name'],
                    'address' => [
                        '@type'           => 'PostalAddress',
                        'streetAddress'   => $c['addr'],
                        'postalCode'      => $c['zip'],
                        'addressLocality' => $c['ort'],
                        'addressCountry'  => 'SE',
                    ],
                ] + ( ! empty( $c['tel'] ) ? [ 'telephone' => $c['tel'] ] : [] )
                  + ( isset( $c['lat'], $c['lng'] ) && $c['lat'] !== null && $c['lng'] !== null
                        ? [ 'geo' => [ '@type' => 'GeoCoordinates', 'latitude' => $c['lat'], 'longitude' => $c['lng'] ] ] : [] ),
            ];
        }
    }
    if ( ! $list ) return;
    echo '<script type="application/ld+json">'
       . wp_json_encode( [
           '@context'        => 'https://schema.org',
           '@type'           => 'ItemList',
           'name'            => 'Provtagningsställen för NIPT i ' . $city,
           'numberOfItems'   => count( $list ),
           'itemListElement' => $list,
         ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE )
       . '</script>' . "\n";
}


/**
 * Som niptonline_clinic_list(), men med egen rubrik per ort.
 *
 * Skälet är sökbarheten: någon som söker "NIPT Mölndal" ska möta ortnamnet i
 * en rubrik på regionsidan, inte bara inbakat i en adressrad. Rubriken får ett
 * id så att den går att djuplänka till.
 */
function niptonline_clinic_list_by_ort( $key ) {
    $items = niptonline_clinics( $key );
    if ( ! $items ) return;
    niptonline_clinic_data_note( $items );
    $by = [];
    foreach ( $items as $c ) { $by[ $c['ort'] ][] = $c; }
    foreach ( $by as $ort => $list ) {
        $id = 'ort-' . sanitize_title( $ort );
        echo '<h4 class="nipt-cl-ort" id="' . esc_attr( $id ) . '">' . esc_html( $ort )
           . ' <span>' . count( $list ) . ' st</span></h4>';
        echo '<ul class="nipt-cl">';
        foreach ( $list as $c ) {
            niptonline_clinic_li( $c );
        }
        echo '</ul>';
    }
}

/** Kommaseparerad ortlista ur ett set — används i brödtext och FAQ. */
function niptonline_ort_names( $key ) {
    $o = [];
    foreach ( niptonline_clinics( $key ) as $c ) { $o[ $c['ort'] ] = true; }
    return array_keys( $o );
}


/**
 * Länkmål för ett provtagningsställe.
 *
 * Kartan (Provio) kan djuplänka till en enskild plats med parametern
 * `selectedId` — då öppnas platsens kort med öppettider och bokning. Det
 * kräver Provios interna plats-id, som vi ännu inte har. Så snart de finns
 * fylls fältet 'id' i niptonline-clinics.php i, och länkarna pekar då
 * automatiskt in i kartan i stället.
 *
 * Tills dess länkar vi till Google Maps på namn + adress, där besökaren ser
 * läge, vägbeskrivning och i de flesta fall öppettider och telefonnummer.
 */
function niptonline_clinic_link( $c ) {
    if ( ! empty( $c['id'] ) ) {
        return [
            'url'      => esc_url( home_url( '/har-finns-vi/?klinik=' . rawurlencode( $c['id'] ) . '#provio-map' ) ),
            'external' => false,
            'label'    => 'Visa på kartan — öppettider och bokning',
        ];
    }
    $q = $c['name'] . ', ' . $c['addr'] . ', ' . $c['zip'] . ' ' . $c['ort'];
    return [
        'url'      => 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $q ),
        'external' => true,
        'label'    => 'Hitta hit — karta och öppettider',
    ];
}

/**
 * Liten notis ovanför kliniklistorna (en gång per sida): öppettider/bokningssätt är hämtade från
 * kartan och kan ändras, kontrollera före besöket.
 */
function niptonline_clinic_data_note( array $items ) {
    static $done = false;
    if ( $done ) return;
    foreach ( $items as $c ) {
        if ( ! empty( $c['booking'] ) || ! empty( $c['hours'] ) ) {
            $done = true;
            echo '<p class="nipt-cl-note">Öppettider och bokningssätt laddas dagligen från vår karta och kan ändras. Kontrollera alltid i kartan innan du åker.</p>';
            return;
        }
    }
}

/**
 * Renderar ett <li> för ett provtagningsställe. Delas av båda listrenderarna.
 *
 * Med live-data från Provio visas också bokningssätt (Drop-in/Tidsbokning), öppettider,
 * telefonnummer och bokningslänk. Reservdatan saknar de fälten, då visas bara namn och adress.
 */
function niptonline_clinic_li( $c ) {
    $link   = niptonline_clinic_link( $c );
    $mobile = ! empty( $c['mobile'] ) || ( false !== stripos( $c['name'], 'mobil vårdenhet' ) );
    $rel    = $link['external'] ? ' target="_blank" rel="noopener"' : '';
    // Umami: klick på klinik = ort + kliniknamn (offentliga platser, inget om besökaren).
    $um     = ' data-umami-event-ort="' . esc_attr( $c['ort'] ) . '" data-umami-event-klinik="' . esc_attr( $c['name'] ) . '"';
    $rel   .= ' data-umami-event="clinic_click"' . $um;
    echo '<li>';
    echo '<a class="nipt-cl-n" href="' . $link['url'] . '"' . $rel . '>' . esc_html( $c['name'] ) . '</a>';
    echo '<span class="nipt-cl-a">' . esc_html( $c['addr'] . ', ' . $c['zip'] . ' ' . $c['ort'] ) . '</span>';
    if ( ! empty( $c['booking'] ) ) {
        echo '<span class="nipt-cl-b">';
        foreach ( (array) $c['booking'] as $b ) echo '<span class="nipt-cl-chip">' . esc_html( $b ) . '</span>';
        echo '</span>';
    }
    if ( ! $mobile && ! empty( $c['hours'] ) ) {
        echo '<span class="nipt-cl-t">Öppet: ' . esc_html( $c['hours'] ) . '</span>';
    }
    if ( $mobile ) {
        echo '<span class="nipt-cl-m">Mobil vårdenhet — dagar och tider varierar, aktuella tider finns i kartan</span>';
    }
    $contact = [];
    if ( ! empty( $c['tel'] ) && ! empty( $c['phone'] ) ) {
        $contact[] = '<a href="tel:' . esc_attr( $c['tel'] ) . '" data-umami-event="clinic_ring"' . $um . '>' . esc_html( $c['phone'] ) . '</a>';
    }
    if ( ! empty( $c['book_url'] ) ) {
        // "Boka tid" bara där tidsbokning finns; för rena drop-in-kliniker är länken kliniken/nätverkets egen informationssida.
        $book_label = in_array( 'Tidsbokning', (array) ( $c['booking'] ?? [] ), true ) ? 'Boka tid' : 'Mer information';
        $contact[] = '<a href="' . esc_url( $c['book_url'] ) . '" target="_blank" rel="noopener" data-umami-event="clinic_boka"' . $um . '>' . esc_html( $book_label ) . '</a>';
    }
    if ( $contact ) {
        echo '<span class="nipt-cl-k">' . implode( '<span aria-hidden="true"> · </span>', $contact ) . '</span>';
    }
    echo '<a class="nipt-cl-l" href="' . $link['url'] . '"' . $rel . '>' . esc_html( $link['label'] )
       . ' <svg viewBox="0 0 24 24" fill="none" width="11" height="11" aria-hidden="true"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg></a>';
    echo '</li>';
}

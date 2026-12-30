<?php
if ( ! defined( 'ABSPATH' ) ) exit;

define( 'NIPT_THEME_URL', get_template_directory_uri() );
define( 'NIPT_THEME_VERSION', '1.38.7' );

require get_template_directory() . '/faktakollen-data.php';
require get_template_directory() . '/niptonline-clinics.php';
require get_template_directory() . '/niptonline-provio-sync.php';
require get_template_directory() . '/landing-components.php';
require get_template_directory() . '/faktakollen-template.php';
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

    // Arabiskt typsnitt, bara på /ar/ – Fraunces/Inter saknar arabiska glyfer.
    if ( is_page( 'ar' ) ) {
        wp_enqueue_style(
            'niptonline-arabic-font',
            'https://fonts.googleapis.com/css2?family=Noto+Sans+Arabic:wght@400;500;600;700&display=swap',
            [], null
        );
    }
}

/**
 * Umami (cookielös, icke-identifierande sidanalys) – ersätter GA4.
 * Laddas på alla sidor utom /tack/: inget ska spåras efter kassan.
 */
// NO: eget Umami-konto/webbplats för Norge (id sätts 2026-12-27). Samma upplägg som SE: cookielöst, ingen samtyckesfråga.
add_action( 'wp_head', 'niptonline_umami_script' );
function niptonline_umami_script() {
    if ( is_page( 'tack' ) ) return;
    // before-send rensar ?paket= ur url/referrer så paketval aldrig når Umami
    // (paketstatistiken räknas på egen server, se niptonline-checkout/pkg-stats.php).
    echo '<script>window.niptUmamiClean=function(t,p){try{if(p){["url","referrer"].forEach(function(k){if(p[k]&&p[k].indexOf("paket=")>-1){var u=new URL(p[k],location.href);u.searchParams.delete("paket");p[k]=/^https?:/.test(p[k])?u.toString():u.pathname+u.search+u.hash;}});}}catch(e){}return p;};</script>' . "\n";
    echo '<script defer src="https://cloud.umami.is/script.js" data-website-id="9d46afb3-199b-4ac3-8f34-399975f88a62" data-domains="niptonline.se" data-before-send="niptUmamiClean"></script>' . "\n";
}

/**
 * Förhämta kassan när besökaren trycker/håller över en länk dit. WordPress egen
 * förhämtning (speculation rules) utesluter ALLA länkar med "?" – och alla
 * beställningsknappar går till /kassa/?paket=… – så de förhämtades aldrig.
 * Endast HTML hämtas (prefetch, inte prerender) → inga skript körs och inga
 * statistikhändelser startar i förväg. Webbläsare utan stöd (Safari) ignorerar det.
 */
add_action( 'wp_footer', function () {
    if ( is_page( [ 'kassa', 'tack' ] ) ) return;
    echo '<script type="speculationrules">{"prefetch":[{"source":"document","where":{"selector_matches":"a[href*=\"/kassa/\"]"},"eagerness":"moderate"}]}</script>' . "\n";
}, 20 );

/**
 * <html lang/dir> – engelska/arabiska sidorna skriver egna attribut,
 * alla andra sidor beter sig precis som innan (language_attributes()).
 */
function niptonline_html_lang_dir() {
    echo 'lang="nb-NO"';
}

/**
 * Minimal segmenterad språkbadge i headern, under mina sidor-ikonen/
 * kassaikonen (design B av tre förslag, godkänd av ägaren 2026-10-05).
 * Alla tre språk alltid synliga, aktuellt språk markerat.
 */
function niptonline_lang_badge() {
    $current = is_page( 'en' ) ? 'en' : ( is_page( 'ar' ) ? 'ar' : 'sv' );
    $langs   = [ 'sv' => [ '/', 'SV' ], 'en' => [ '/en/', 'EN' ], 'ar' => [ '/ar/', 'AR' ] ];
    echo '<div class="nipt-lang-badge">';
    foreach ( $langs as $code => $l ) {
        if ( $code === $current ) {
            echo '<span class="nipt-lang-seg active">' . esc_html( $l[1] ) . '</span>';
        } else {
            echo '<a class="nipt-lang-seg" href="' . esc_url( home_url( $l[0] ) ) . '">' . esc_html( $l[1] ) . '</a>';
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
 * Complianz (2026-09-16): registrera Provio-kartan (/her-finner-du-oss/) mot
 * den BEFINTLIGA "Google Maps"-tjänsten i Complianz (samma slug som
 * integrations/services/google-maps.php använder), inte som en egen ny
 * tjänst – kartan visar faktiskt Google Maps, Provio är bara mellanhanden.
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

/**
 * Cookie-sidan (Complianz): tillsynsmyndighet.
 * Complianz norska mall hänvisar till Datatilsynet. Vi är ett svenskt bolag, så
 * tillsynsmyndigheten är IMY (ägaren 2026-12-30). Rätten att klaga i hemlandet (GDPR art. 77) gör att Datatilsynet
 * också nämns, samma formulering som i personvernerklæringen och kjøpsvilkårene (ägaren 2026-12-30).
 */
add_filter( 'cmplz_document_html', function ( $html ) {
    return is_string( $html )
        ? str_replace( '(Datatilsynet)', '(Integritetsskyddsmyndigheten, IMY, i Sverige, eller Datatilsynet i Norge hvis du bor der)', $html )
        : $html;
} );

/* =====================================================================
 * SEO: titlar, meta descriptions, Open Graph och strukturerad data
 * Tillagt 2026-09-29 (Fas 17). Sajten saknade tidigare allt detta –
 * inget SEO-plugin finns, och add_theme_support('title-tag') gav bara
 * "Sidtitel – Nipt Online", med startsidan som enbart "Nipt Online".
 * ===================================================================== */

/**
 * Paketpriser på ett enda ställe, för strukturerad data.
 *
 * Priskorten (startsidan, /nipt-pris/, /her-finner-du-oss/, stadssidorna) renderas alla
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
            'name' => 'NIPT Basic', 'label' => 'Basic', 'price' => 5290, 'featured' => false, 'badge' => '',
            'desc'  => 'Trisomi 21, 18 og 13 samt valgfri kjønnsbestemmelse.',
            'compact' => 'Trisomi 21, 18, 13 + valgfri kjønnsbestemmelse',
            'tagline' => 'De vanligste trisomiene',
            'items' => [ 'Downs syndrom (trisomi 21)', 'Edwards syndrom (trisomi 18)', 'Pataus syndrom (trisomi 13)', 'Kjønnsbestemmelse – om du vil' ],
        ],
        'standard' => [
            'name' => 'NIPT Standard', 'label' => 'Standard', 'price' => 5990, 'featured' => false, 'badge' => 'Mest kjøpt',
            'desc'  => 'Trisomi 21, 18 og 13, kjønnskromosomavvik samt valgfri kjønnsbestemmelse.',
            'compact' => 'Basic + kjønnskromosomavvik (Turner, Klinefelter, trippel X, Jacobs)',
            'tagline' => 'Med kjønnskromosomavvik',
            'items' => [ 'Alt i Basic samt:', 'Turners syndrom (monosomi X)', 'Klinefelters syndrom (XXY)', 'Trippel X-syndrom (XXX)', 'Jacobs syndrom (XYY)', 'Kjønnsbestemmelse – om du vil' ],
        ],
        'pro' => [
            'name' => 'NIPT Pro', 'label' => 'Pro', 'price' => 7490, 'featured' => true, 'badge' => 'Mest omfattende',
            'desc'  => 'Trisomi 21, 18 og 13, kjønnskromosomavvik, trisomi 9, 16 og 22 samt 92 mikrodelesjonssyndromer.',
            'compact' => 'Standard + 92 syndrom, bl.a. DiGeorge',
            'tagline' => 'Den mest omfattende analysen',
            'items' => [ 'Alt i Basic og Standard samt:', 'Trisomi 9, 16 og 22', '92 andre syndromer, inkl. DiGeorge', 'Kjønnsbestemmelse – om du vil', '<strong>Totalt 102 markører</strong>' ],
        ],
        'twins-basic' => [
            'name' => 'NIPT Twins Basic', 'label' => 'Twins Basic', 'price' => 5290, 'featured' => false, 'badge' => 'Tvillinger',
            'desc'  => 'Trisomi 21, 18 og 13 ved tvillingsvangerskap, med påvisning av Y-kromosom på forespørsel.',
            'compact' => 'Trisomi 21, 18, 13 + tilpasset tvillingsvangerskap',
            'tagline' => 'De vanligste trisomiene',
            'items' => [ 'Downs syndrom (trisomi 21)', 'Edwards syndrom (trisomi 18)', 'Pataus syndrom (trisomi 13)', 'Tilpasset tvillingsvangerskap', 'Påvisning av Y-kromosom – om du vil' ],
        ],
        'twins-pro' => [
            'name' => 'NIPT Twins Pro', 'label' => 'Twins Pro', 'price' => 7490, 'featured' => true, 'badge' => 'Tvillinger',
            'desc'  => 'Trisomi 21, 18 og 13, trisomi 9, 16 og 22 samt 92 mikrodelesjonssyndromer ved tvillingsvangerskap.',
            'compact' => 'Trisomi 21, 18, 13 + 92 syndrom, bl.a. DiGeorge',
            'tagline' => 'Den mest omfattende analysen',
            'items' => [ 'Alt i Twins Basic samt:', 'Trisomi 9, 16 og 22', '92 syndromer, inkl. DiGeorge', 'Tilpasset tvillingsvangerskap', 'Påvisning av Y-kromosom – om du vil' ],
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
            'title' => 'Nipt Online – NIPT for gravide i Norge | Akkreditert analyse i Sverige',
            'desc'  => 'Prøvesettet sendes innen 24 timer. Prøvetaking på over ' . niptonline_n_total() . ' steder i Sverige, analyse i Gøteborg. Svar 6–10 virkedager. Fra 5 290 NOK – prøvetaking er inkludert.',
        ],
        'nipt-pris' => [
            'title' => 'Hva koster NIPT? Priser fra 5 290 NOK',
            'desc'  => 'NIPT koster fra 5 290 NOK hos Nipt Online. Blodprøvetaking i Sverige, analyse og prøvesvar fra lege er inkludert. Se hva som er med i hver pakke.',
        ],
        'var-analyseras-ditt-prov' => [
            'title' => 'Hvor analyseres NIPT-prøven? Akkreditert laboratorium',
            'desc'  => 'Prøven din analyseres i Gøteborg på et laboratorium akkreditert av Swedac etter ISO 15189. Slik foregår analysen, og så lenge oppbevares prøven.',
        ],
        'prismatchning' => [
            'title' => 'Prismatchning – vi matchar priset på likvärdigt NIPT',
            'desc'  => 'Hittar du samma NIPT till ett lägre totalpris matchar vi det. Se våra sex kriterier för vad som räknas som likvärdigt test.',
        ],
        'jamforelse' => [
            'title' => 'Vi tål att jämföras – NIPT jämfört med andra aktörer',
            'desc'  => 'Analysomfattning, labbackreditering, vårdgivare och pris – en saklig jämförelse mellan niptonline.se och andra NIPT-leverantörer i Sverige.',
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
            'desc'  => 'Gör NIPT i Uppsala från 4 290 kr. Provtagning hos SYNLAB på Kungsgatan 43 – närmaste ställe även för Knivsta, Bålsta, Enköping, Tierp och Östhammar.',
        ],
        'nipt-orebro' => [
            'title' => 'NIPT Örebro – provtagning hos MACC på Slottsgatan',
            'desc'  => 'Gör NIPT i Örebro från 4 290 kr. Provtagning hos MACC på Slottsgatan 17A – närmaste ställe även för Kumla, Hallsberg, Lindesberg, Karlskoga och Askersund.',
        ],
        'nipt-linkoping' => [
            'title' => 'NIPT Linköping – provtagning hos SYNLAB på två mottagningar',
            'desc'  => 'Gör NIPT i Linköping från 4 290 kr. Provtagning hos SYNLAB på Brigadgatan 26 (drop-in) eller Torkelbergsgatan 14b – nära även för Mjölby, Motala och Åtvidaberg.',
        ],
        'nipt-norrkoping' => [
            'title' => 'NIPT Norrköping – provtagning hos SYNLAB på Södra Promenaden',
            'desc'  => 'Gör NIPT i Norrköping från 4 290 kr. Provtagning hos SYNLAB på Södra Promenaden 32, drop-in – närmaste ställe även för Söderköping, Finspång och Valdemarsvik.',
        ],
        'nipt-kiruna' => [
            'title' => 'NIPT Kiruna – provtagning hos Kirunahälsan',
            'desc'  => 'Gör NIPT i Kiruna från 4 290 kr. Provtagning hos Kirunahälsan på Kaserngatan 6 (tidsbokning) – närmaste ställe även för Gällivare, Abisko och Jukkasjärvi.',
        ],
        'nipt-vasteras' => [
            'title' => 'NIPT Västerås – tre mottagningar i Västmanland',
            'desc'  => 'Gör NIPT i Västerås från 4 290 kr. Provtagning hos Kopparhälsan, Mottagning Bergmästaren eller SYNLAB hos Din Hälsa – nära även för Köping, Arboga och Sala.',
        ],
        'nipt-gavle' => [
            'title' => 'NIPT Gävle – provtagning i Gästrikland',
            'desc'  => 'Gör NIPT i Gävle från 4 290 kr. Provtagning hos Gävle Läkarmottagning vid Holmparken – närmaste ställe även för Sandviken, Hofors och Älvkarleby.',
        ],
        'nipt-umea' => [
            'title' => 'NIPT Umeå – två mottagningar i Västerbotten',
            'desc'  => 'Gör NIPT i Umeå från 4 290 kr. Provtagning hos Norrlands Hälsa eller SYNLAB – närmaste ställen även för Vännäs, Nordmaling, Lycksele och Örnsköldsvik.',
        ],
        'nipt-sodertalje' => [
            'title' => 'NIPT Södertälje – två mottagningar hos Unilabs',
            'desc'  => 'Gör NIPT i Södertälje från 4 290 kr. Provtagning hos Unilabs på Köpmangatan eller Tallhöjden – närmaste ställen även för Nykvarn, Järna, Gnesta och Trosa.',
        ],
        'nipt-kalmar' => [
            'title' => 'NIPT Kalmar – provtagning för Kalmar län och Öland',
            'desc'  => 'Gör NIPT i Kalmar från 4 290 kr. Provtagning hos MACC i Kalmar eller Boxen i Västervik – närmaste ställe även för Öland, Borgholm, Mörbylånga och Nybro.',
        ],
        'nipt-karlstad' => [
            'title' => 'NIPT Karlstad – provtagning för hela Värmland',
            'desc'  => 'Gör NIPT i Karlstad från 4 290 kr. Enda anslutna provtagningsstället i Värmland – även för Kristinehamn, Arvika, Säffle, Sunne, Torsby och Filipstad.',
        ],
        'nipt-lulea' => [
            'title' => 'NIPT Luleå och Piteå – provtagning i Norrbotten',
            'desc'  => 'Gör NIPT i Luleå eller Piteå från 4 290 kr. Provtagning i Norrbotten – även för Boden, Kalix, Haparanda och Gällivare.',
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
            'desc'  => 'Gör NIPT i Skellefteå från 4 290 kr. Provtagning hos byKrona, Specialistvård i Norr eller SYNLAB hos Care of Nord – även för Norsjö, Malå, Burträsk och Arvidsjaur.',
        ],
        'nipt-falun' => [
            'title' => 'NIPT Falun och Borlänge – provtagning i Dalarna',
            'desc'  => 'Gör NIPT i Falun eller Borlänge från 4 290 kr. Enda anslutna ställena i Dalarna – även för Ludvika, Avesta, Hedemora, Leksand, Rättvik och Mora.',
        ],
        'nipt-vaxjo' => [
            'title' => 'NIPT Växjö – provtagning för hela Kronoberg',
            'desc'  => 'Gör NIPT i Växjö från 4 290 kr. Enda anslutna orten i Kronoberg – även för Alvesta, Ljungby, Älmhult, Tingsryd och Markaryd.',
        ],
        'nipt-karlskrona' => [
            'title' => 'NIPT Karlskrona – provtagning för hela Blekinge',
            'desc'  => 'Gör NIPT i Karlskrona från 4 290 kr. Enda anslutna provtagningsstället i Blekinge – även för Ronneby, Karlshamn, Sölvesborg och Olofström.',
        ],
        'nipt-halmstad' => [
            'title' => 'NIPT Halmstad – provtagning i södra Halland',
            'desc'  => 'Gör NIPT i Halmstad från 4 290 kr. Provtagning hos MACC på Karlsbergsvägen – närmaste ställe även för Laholm, Hylte, Falkenberg och Oskarström.',
        ],
        'nipt-kristianstad' => [
            'title' => 'NIPT Kristianstad – ' . niptonline_clinic_count( [ 'kristianstad' ] ) . ' ställen i östra Skåne',
            'desc'  => 'Gör NIPT i östra Skåne från 4 290 kr. Provtagning i Kristianstad, Hässleholm, Osby, Ystad, Simrishamn och Tomelilla – även för Åhus och Bromölla.',
        ],
        'nipt-skovde' => [
            'title' => 'NIPT Skövde – ' . niptonline_count_word_of( [ 'skovde' ] ) . ' ställen i Skaraborg',
            'desc'  => 'Gör NIPT i Skaraborg från 4 290 kr. Provtagning i Skövde, Lidköping, Falköping och Hjo – även för Skara, Mariestad, Tidaholm, Tibro och Vara.',
        ],
        'nipt-uddevalla' => [
            'title' => 'NIPT Uddevalla och Trollhättan – ' . niptonline_count_word_of( [ 'uddevalla' ] ) . ' ställen i Fyrbodal',
            'desc'  => 'Gör NIPT i Fyrbodal från 4 290 kr. ' . niptonline_count_word_of( [ 'uddevalla' ], true ) . ' provtagningsställen från Trollhättan till Tanumshede – även för Strömstad, Mellerud, Bengtsfors och Dals Ed.',
        ],
        'kontakt' => [
            'title' => 'Kontakt – e-post, pasientportal og opplysninger om virksomheten',
            'desc'  => 'Kontakt oss på info@niptonline.se – vi svarer innen 24 timer, alle dager. Har du bestilt NIPT, skriver du direkte til legen din i pasientportalen.',
        ],
        'privat-nipt' => [
            'title' => 'NIPT i Norge eller i Sverige? Slik er forskjellen',
            'desc'  => 'NIPT i Norge undersøker trisomi 13, 18 og 21. I Sverige kan du få utvidet analyse med kjønnskromosomer, kjønn og mikrodelesjoner. Fra 5 290 NOK.',
        ],
        'nipt-tvillinger' => [
            'title' => 'NIPT ved tvillinger – Twins Basic og Twins Pro',
            'desc'  => 'NIPT kan tas ved tvillingsvangerskap fra uke 10+0. Twins Basic 5 290 NOK, Twins Pro 7 490 NOK. Slik skiller analysen seg: kjønn per foster og kjønnskromosomavvik.',
        ],
        'nipt-begrensninger' => [
            'title' => 'Begrensninger ved NIPT – hva testen ikke kan oppdage',
            'desc'  => 'NIPT er en screeningtest, ikke en diagnose. Lav føtal fraksjon, mosaikk, tvillinger og hva som ligger utenfor testens rekkevidde – forklart før du bestiller.',
        ],
        'nipt-vecka-10' => [
            'title' => 'Fra hvilken uke kan man ta NIPT? Uke 10+0',
            'desc'  => 'NIPT kan tas fra fullført svangerskapsuke 10 (10+0) og resten av svangerskapet. Slik henger føtal fraksjon og ultralyd sammen i tid.',
        ],
        'nipt-treffsikkerhet' => [
            'title' => 'Hvor pålitelig er NIPT? Treffsikkerhet forklart',
            'desc'  => 'NIPT oppdager omtrent 99 % av Downs syndrom med svært få falske alarmer. Slik fungerer treffsikkerheten, og hvorfor et avvikende svar alltid bekreftes.',
        ],
        'nipt-barnets-kjonn' => [
            'title' => 'Kan NIPT vise barnets kjønn? Slik fungerer det',
            'desc'  => 'NIPT kan vise barnets kjønn fra uke 10+0 ved å analysere Y-kromosommateriale. Gratis tilvalg i alle pakkene, med blodprøve i Sverige. Slik er det ved tvillinger.',
        ],
        'om-nipt' => [
            'title' => 'Hva er NIPT? Blodprøve for kromosomavvik og kjønn',
            'desc'  => 'NIPT er en blodprøve fra svangerskapsuke 10+0 som vurderer sannsynligheten for kromosomavvik. Slik fungerer den, hva den viser og hva et svar betyr.',
        ],
        'slik-fungerer-det' => [
            'title' => 'Slik går det til – fra bestilling til NIPT-svar',
            'desc'  => 'Fire steg: bestill og betal, velg klinikk i Sverige, ta blodprøven og få svaret i pasientportalen innen 6–10 virkedager.',
        ],
        'her-finner-du-oss' => [
            'title' => 'NIPT-prøvetaking i Sverige – Strömstad og over ' . niptonline_n_total() . ' andre steder',
            'desc'  => 'Velg klinikk for NIPT i Sverige. I Strömstad (mandager) trenger du ikke prøvesett hjem; velger du en annen klinikk, sender vi det til deg.',
        ],
        'sammenlign-pakker' => [
            'title' => 'Sammenlign NIPT-pakker – Basic, Standard og Pro',
            'desc'  => 'Se nøyaktig hva som er med i hver prøvepakke: trisomier, kjønnskromosomavvik, 92 mikrodelesjonssyndromer og tvillingalternativer. Priser fra 5 290 NOK.',
        ],
        'vanlige-sporsmal' => [
            'title' => 'Vanlige spørsmål om NIPT for gravide i Norge',
            'desc'  => 'Svar om NIPT i Sverige for norske kvinner: regler, klinikk, prøvesett, pris, svar og oppfølging hjemme.',
        ],
        'om-oss' => [
            'title' => 'Om Nipt Online – digital fosterdiagnostikk',
            'desc'  => 'NIPT for gravide i Norge: digital bestilling og svar, blodprøve i Sverige og analyse på akkreditert laboratorium i Gøteborg.',
        ],
        'faktakollen' => [
            'title' => 'Faktasjekken – syndromer og kromosomavvik forklart',
            'desc'  => 'Saklige fakta på vanlig norsk om syndromene og kromosomavvikene NIPT kan oppdage – fra Downs syndrom til sjeldne mikrodelesjoner.',
        ],
        'pasientportalen' => [
            'title' => 'Pasientportalen – følg NIPT-undersøkelsen din',
            'desc'  => 'Følg undersøkelsen din, les prøvesvaret og skriv til legen din. Her kan du også få lenken din sendt på nytt.',
        ],
        'kjopsvilkar'       => [ 'title' => 'Kjøpsvilkår',       'desc' => 'Vilkår for kjøp av NIPT hos Nipt Online: bestilling, priser, levering, angrerett og tilbakebetaling.' ],
        'personvern'=> [ 'title' => 'Personvern',         'desc' => 'Slik behandler Nipt Online personopplysningene og helseopplysningene dine.' ],
        'cookie-policy'    => [ 'title' => 'Informasjonskapsler', 'desc' => 'Slik bruker Nipt Online informasjonskapsler.' ],
        'en' => [
            'title' => 'NIPT in Sweden – Swedac-accredited analysis',
            'desc'  => 'Test kit shipped within 24 hours. Testing at over ' . niptonline_n_total() . ' locations across Sweden, analysis in Gothenburg. Results in 6–10 working days. From 4,290 SEK – testing and shipping included.',
        ],
        'ar' => [
            'title' => 'تحليل NIPT في السويد – معتمد من Swedac',
            'desc'  => 'يُشحن طقم الفحص خلال 24 ساعة. سحب العينة في أكثر من ' . niptonline_n_total() . ' موقعاً في السويد، والتحليل في يوتوبوري. النتيجة خلال 6–10 أيام عمل. ابتداءً من 4,290 كرونة سويدية – شاملاً سحب العينة والشحن.',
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
        return $seo['title'] . ( is_front_page() ? '' : ' | Nipt Online' );
    }
    // Faktakollens syndromsidor: beskrivande suffix i stället för bara sidnamnet.
    if ( is_page() && get_post_parent( get_queried_object_id() ) ) {
        $parent = get_post_parent( get_queried_object_id() );
        if ( $parent && $parent->post_name === 'faktakollen' ) {
            return get_the_title() . ': symptomer, årsak og hva NIPT viser | Nipt Online';
        }
    }
    if ( is_page() ) return get_the_title() . ' | Nipt Online';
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
            $desc = get_the_title() . ' – hva tilstanden innebærer, hvor vanlig den er og hva et NIPT-resultat betyr. Saklige fakta på vanlig norsk.';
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

    $og_locale = 'nb_NO'; // NO: bara norska (bokmål)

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
 * hreflang-alternates mellan startsidan och dess engelska/arabiska
 * motsvarigheter. Skrivs bara ut på dessa tre sidor.
 */
// NO: inga en/ar-varianter, hreflang mellan domänerna bestäms senare.
// add_action( 'wp_head', 'niptonline_hreflang', 1 );
function niptonline_hreflang() {
    if ( ! is_front_page() && ! is_page( 'en' ) && ! is_page( 'ar' ) ) return;
    echo '<link rel="alternate" hreflang="sv" href="' . esc_url( home_url( '/' ) ) . '">' . "\n";
    echo '<link rel="alternate" hreflang="en" href="' . esc_url( home_url( '/en/' ) ) . '">' . "\n";
    echo '<link rel="alternate" hreflang="ar" href="' . esc_url( home_url( '/ar/' ) ) . '">' . "\n";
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
        'description' => 'Digital helsetjenesteyter som tilbyr NIPT. Registrert hos Inspektionen för vård och omsorg (IVO) i Sverige.',
        'areaServed'  => [ '@type' => 'Country', 'name' => 'Norge' ],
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
            'inLanguage'    => 'nb-NO',
        ];
    }

    // Produktdata på de sidor där paketen faktiskt presenteras.
    // NO-SJEKK: produktdata (SEK, svensk frakt) avstängd tills NOK-priser och norska villkor finns.
    if ( false ) {
        // Rullande 1 år framåt varje sideladdning – ingen manuell underhållsdatum att glömma.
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
                    // Ingen transitTid anges – ägaren vill inte utlova en leveranstid, bara avsändningstiden.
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
                    [ '@type' => 'ListItem', 'position' => 1, 'name' => 'Hjem',        'item' => home_url( '/' ) ],
                    [ '@type' => 'ListItem', 'position' => 2, 'name' => 'Faktasjekken', 'item' => home_url( '/faktakollen/' ) ],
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
/**
 * Varning: provet måste tas i Sverige för utökad NIPT (ägaren 2026-12-26).
 * Visas på forsiden, prissidan och i kassan (kassans variant ligger i pluginets kassa-no.php).
 */
function niptonline_no_sample_warning( $extra_class = '' ) {
  ?>
  <div class="nor-warning <?php echo esc_attr( $extra_class ); ?>" role="note">
    <div class="nor-warning-ico" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3.2 2.6 19.5a1 1 0 0 0 .87 1.5h17.06a1 1 0 0 0 .87-1.5L12 3.2Z"/><path d="M12 9.5v4.6M12 17.2v.1"/></svg></div>
    <div>
      <strong>Viktig: Prøven må tas i Sverige</strong>
      <p>For å få utvidet NIPT må blodprøven tas hos en klinikk i Sverige. Vi samarbeider dessverre ikke med noen klinikk i Norge. Bruker du prøvesettet vårt til å ta prøven i Norge, kan vi etter gjeldende regelverk ikke tilby analyse utover trisomi 21, 18 og 13.</p>
    </div>
  </div>
  <?php
}

/**
 * Lätt läge (NIPTONLINE_LITE i wp-config): den avskalade norska sajten på niptonline.se/no/ har bara ett urval sidor.
 * Länkar till sidor utanför urvalet döljs. Utan konstanten (t.ex. på niptonline.no med hela sajten) är allt som vanligt.
 */
function niptonline_lite_pages() {
  return [
    'nipt-pris', 'slik-fungerer-det', 'her-finner-du-oss', 'kassa', 'tack', 'kontakt', 'kjopsvilkar', 'personvern',
    'cookie-policy', 'vanlige-sporsmal', 'om-oss', 'om-nipt', 'nipt-treffsikkerhet', 'nipt-begrensninger',
    'nipt-barnets-kjonn', 'nipt-tvillinger', 'privat-nipt', 'sammenlign-pakker', 'pasientportalen', 'nipt-process', 'avslojande',
  ];
}
function niptonline_has_page( $slug ) {
  if ( ! defined( 'NIPTONLINE_LITE' ) || ! NIPTONLINE_LITE ) return true;
  return in_array( $slug, niptonline_lite_pages(), true );
}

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
      <span><?php echo $pin; ?>Over <?php echo (int) niptonline_n_total(); ?> prøvetakingssteder i Sverige</span>
      <i aria-hidden="true"></i>
      <span><?php echo $shield; ?>Swedac-akkreditert analyse i Gøteborg</span>
      <i aria-hidden="true"></i>
      <span><?php echo $clock; ?>Svar 6–10 virkedager</span>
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
    $subject = $ort !== '' ? 'Hjelp med time til prøvetaking – ' . $ort : 'Hjelp med time til prøvetaking';
    $href    = 'mailto:info@niptonline.se?subject=' . rawurlencode( $subject );
    $lead    = $ort !== ''
        ? 'Har klinikken du ønsker ingen ledige timer, hjelper vi deg.'
        : 'Finner du ingen klinikk med ledige timer, hjelper vi deg.';
    if ( ! $inline ) : ?>
  <section style="padding:0 0 46px;">
    <div class="wrap" style="max-width:760px;">
    <?php endif; ?>
      <div class="nipt-notice" id="inga-lediga-tider">
        <h2>Ingen ledige timer hos klinikken din?</h2>
        <p><?php echo esc_html( $lead ); ?> Send oss en e-post, så ordner vi det for deg.</p>
        <p class="nipt-notice-cta"><a href="<?php echo esc_attr( $href ); ?>" class="pill-btn nipt-btn nipt-btn--primary nipt-btn--sm"<?php echo niptonline_umami_attrs( 'mejla_oss', [ 'plats' => 'ruta' ] ); ?>>Send e-post</a> <span class="nipt-notice-addr">info@niptonline.se</span></p>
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
          <p class="nipt-incl-note"><strong>Ultrasound is not included</strong> – that is a separate examination carried out as part of your regular prenatal care, with your midwife. An early ultrasound is recommended before NIPT to confirm gestational age and the number of fetuses, but it is not a requirement, and you do not need to book a separate scan. The choice is yours.</p>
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
          <p class="nipt-incl-note"><strong>الموجات فوق الصوتية غير مشمولة</strong> – فهي فحص منفصل يُجرى ضمن متابعة الحمل الاعتيادية لدى القابلة. يُنصح بإجراء موجات فوق صوتية مبكرة قبل تحليل NIPT لتحديد عمر الحمل وعدد الأجنة، لكنها ليست شرطاً، ولست بحاجة لحجز فحص خاص. القرار يعود إليك.</p>
        </div>
        <?php
        return;
    }
    $items = [
        'Prøvesettet sendes innen 24 timer',
        'Prøvetaking på prøvetakingsklinikk',
        'Forhåndsbetalt returfrakt',
        'Analyse på Swedac-akkreditert laboratorium',
        'Du får en lege hos oss som følger deg',
        'Oppfølging ved forhøyet risiko',
    ];
    ?>
    <div class="nipt-incl">
      <h3>Alt som trengs til din NIPT er inkludert</h3>
      <p>Du betaler ingenting på prøvetakingsstedet. Velger du en annen klinikk enn Strömstad, sender vi prøvesettet gratis hjem til deg i Norge. Husk å ta det med til klinikken i Sverige.</p>
      <ul>
        <?php foreach ( $items as $i ) : ?>
          <li><?php echo niptonline_check_svg( 17 ); ?><span><?php echo esc_html( $i ); ?></span></li>
        <?php endforeach; ?>
      </ul>
      <p class="nipt-incl-note"><strong>Ultralyd er ikke inkludert</strong> – det er en egen undersøkelse som gjøres i svangerskapsomsorgen. En tidlig ultralyd anbefales før NIPT for å fastslå svangerskapsuke og antall fostre, men det er ikke et krav, og du trenger ikke bestille noen egen undersøkelse. Valget er ditt.</p>
    </div>
    <?php
}

/**
 * Prismatchning. $full = true visar de sex kriterierna (villkorssidan),
 * annars en kort ruta med länk vidare.
 */
function niptonline_pricematch_box( $full = false ) {
    return; // NO: ingen prismatchning i Norge (matchar svenska aktörer).
    $criteria = [
        'samma analysomfattning – samma kromosomavvikelser och samma panelbredd',
        'analys på ett svenskt laboratorium ackrediterat enligt ISO 15189',
        'provtagning på provtagningsklinik',
        'provsvar genom läkare, med uppföljning vid förhöjd sannolikhet',
        'svensk vårdgivare registrerad hos IVO',
        'allt ingår i det annonserade priset – provtagning, frakt och returfrakt. Tillkommer avgifter senare i beställningen räknas de in i jämförelsen',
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
 * den interna, opublicerade filen jamforelsesida-underlag.md – sidan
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
            'a'     => 'Upp till 92+ mikrodeletioner (NIFTY Pro), utöver trisomi 13/18/21 och könskromosomavvikelser – enda konkurrenten med en analysomfattning i samma klass.',
            'b'     => 'Trisomi 13, 18 och 21 samt foster-kön. Ingen uppgift om könskromosomavvikelser eller mikrodeletioner på deras webbplats.',
        ],
        [
            'label' => 'Laboratorieackreditering',
            'us'    => 'ISO 15189, ackrediterat av Swedac (Sverige).',
            'a'     => 'Uppger själva "ISO 15189-ackrediterat", men anger inget ackrediteringsorgan. Analysen görs av BGI, som inte är svenskt – Swedac ackrediterar inte utländska laboratorier.',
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
            'a'     => 'Anges inte – svar levereras i en patientportal, ingen läkare nämns i samband med svaret.',
            'b'     => 'Namngiven medicinskt ansvarig läkare (specialist i obstetrik/gynekologi).',
        ],
        [
            'label' => 'Totalpris',
            'us'    => 'Från 4 290 kr. Provtagning, frakt, returfrakt, analys och läkarsvar ingår – inga tillkommande avgifter.',
            'a'     => 'NIFTY Basic 4 490 kr, NIFTY Pro 6 990 kr. Hembesök i Stockholm/Göteborg ingår enligt deras webbplats.',
            'b'     => 'Deras synliga paket säljs tillsammans med ultraljud (från 5 490 kr) – inget renodlat NIPT-pris anges, vilket gör en direkt prisjämförelse missvisande.',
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
    <p class="nipt-cf-note">Senast kontrollerat: <?php echo esc_html( $checked ); ?>. Priser och ackrediteringsstatus hos andra aktörer kan ändras – hittar du en avvikelse, hör gärna av dig till <a href="mailto:info@niptonline.se">info@niptonline.se</a>.</p>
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
        <div class="eyebrow" style="margin-bottom:14px;">Hvor analyseres prøven din?</div>
        <h2 class="heading-lg" style="font-size:30px;line-height:1.22;margin-bottom:16px;">Analysen skjer i Sverige, på et akkreditert laboratorium</h2>
        <p style="font-size:15px;line-height:1.7;margin-bottom:14px;">Prøven din analyseres i Gøteborg hos vår samarbeidspartner Life Genomics – et laboratorium akkreditert av Swedac etter ISO 15189. Akkrediteringen betyr at virksomheten kontrolleres løpende av en uavhengig myndighet, at hver analyse kan spores og at kvalitetskravene er definert og kontrollert.</p>
        <p style="font-size:15px;line-height:1.7;margin-bottom:18px;">Din NIPT-analyse gjøres i Gøteborg.</p>
        <?php if ( $link && niptonline_has_page( 'var-analyseras-ditt-prov' ) ) : ?><a href="<?php echo esc_url( home_url( '/var-analyseras-ditt-prov/' ) ); ?>" class="text-link">Les mer om analysen <svg width="13" height="13" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></a><?php endif; ?>
      </div>
      <div class="nipt-lab-facts">
        <dl>
          <dt>Analysested</dt><dd>Gøteborg, Sverige</dd>
          <dt>Akkreditering</dt><dd>Swedac, etter ISO 15189</dd>
          <dt>Laboratorium</dt><dd>Life Genomics, i drift siden 2014</dd>
          <dt>Svartid</dt><dd>6–10 virkedager</dd>
        </dl>
      </div>
    </div>
    <?php
}


/**
 * Renderar provpaketskorten från niptonline_packages().
 *
 * Används av startsidan, /nipt-pris/, /her-finner-du-oss/ och stadssidorna. Priser, namn och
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
    $cta_word      = 'sv' === $lang ? 'Bestill' : ( 'en' === $lang ? 'Order' : 'اطلب' );
    $unit          = 'sv' === $lang ? 'NOK' : ( 'en' === $lang ? 'SEK' : 'كرونة سويدية' );
    $thousands_sep = 'sv' === $lang ? ' ' : ',';
    $eyebrow_txt   = 'sv' === $lang ? 'NIPT-pakke' : ( 'en' === $lang ? 'NIPT package' : 'باقة NIPT' );
    $inclusive_txt = 'sv' === $lang ? 'Prøvetaking, analyse og prøvesvar fra lege er inkludert' : ( 'en' === $lang ? 'Everything included in the price' : 'كل شيء مشمول في السعر' );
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
            <button type="button" class="tier-more" aria-expanded="false" aria-controls="tier-list-<?php echo esc_attr( $slug ); ?>">Vis mer</button>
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
 * Renderas direkt före anropet till niptonline_tier_cards() – JS i
 * site.js letar upp griden som nästa element och togglar dess
 * [data-active]-attribut, som i sin tur styr vilka .tier-card[data-group]
 * som visas (se style.css). Ren UI-växling, ändrar inget i
 * niptonline_packages()-datan.
 */
function niptonline_tier_switch( $lang = 'sv' ) {
    $single_txt = 'sv' === $lang ? 'Ett foster' : ( 'en' === $lang ? 'Single pregnancy' : 'حمل مفرد' );
    $twins_txt  = 'sv' === $lang ? 'Tvillinger' : ( 'en' === $lang ? 'Twin pregnancy' : 'حمل توأم' );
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
 * Mobila vårdenheter märks ut – de besöker orten enligt schema och är inte
 * mottagningar med fasta öppettider. En besökare som kommer hit från Google
 * har inte sett kartan och behöver veta skillnaden.
 */
function niptonline_clinic_list( $key, $heading = '' ) {
    $items = niptonline_clinics( $key );
    if ( ! $items ) return;
    if ( $heading ) {
        echo '<h3 class="nipt-cl-h">' . esc_html( $heading ) . ' <span>' . count( $items ) . ' stk.</span></h3>';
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
           'name'            => 'Prøvetakingssteder for NIPT i ' . $city,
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
           . ' <span>' . count( $list ) . ' stk.</span></h4>';
        echo '<ul class="nipt-cl">';
        foreach ( $list as $c ) {
            niptonline_clinic_li( $c );
        }
        echo '</ul>';
    }
}

/** Kommaseparerad ortlista ur ett set – används i brödtext och FAQ. */
function niptonline_ort_names( $key ) {
    $o = [];
    foreach ( niptonline_clinics( $key ) as $c ) { $o[ $c['ort'] ] = true; }
    return array_keys( $o );
}


/**
 * Länkmål för ett provtagningsställe.
 *
 * Kartan (Provio) kan djuplänka till en enskild plats med parametern
 * `selectedId` – då öppnas platsens kort med öppettider och bokning. Det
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
            'url'      => esc_url( home_url( '/her-finner-du-oss/?klinik=' . rawurlencode( $c['id'] ) . '#provio-map' ) ),
            'external' => false,
            'label'    => 'Vis på kartet – åpningstider og bestilling',
        ];
    }
    $q = $c['name'] . ', ' . $c['addr'] . ', ' . $c['zip'] . ' ' . $c['ort'];
    return [
        'url'      => 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $q ),
        'external' => true,
        'label'    => 'Finn veien – kart og åpningstider',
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
            echo '<p class="nipt-cl-note">Åpningstider og bestillingsmåte hentes daglig fra kartet vårt og kan endres. Sjekk alltid i kartet før du drar.</p>';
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
        foreach ( (array) $c['booking'] as $b ) echo '<span class="nipt-cl-chip">' . esc_html( 'Tidsbokning' === $b ? 'Timebestilling' : $b ) . '</span>';
        echo '</span>';
    }
    if ( ! $mobile && ! empty( $c['hours'] ) ) {
        echo '<span class="nipt-cl-t">Åpent: ' . esc_html( $c['hours'] ) . '</span>';
    }
    if ( $mobile ) {
        echo '<span class="nipt-cl-m">Mobil helseenhet – dager og tider varierer, oppdaterte tider finner du i kartet</span>';
    }
    $contact = [];
    if ( ! empty( $c['tel'] ) && ! empty( $c['phone'] ) ) {
        $contact[] = '<a href="tel:' . esc_attr( $c['tel'] ) . '" data-umami-event="clinic_ring"' . $um . '>' . esc_html( $c['phone'] ) . '</a>';
    }
    if ( ! empty( $c['book_url'] ) ) {
        // "Boka tid" bara där tidsbokning finns; för rena drop-in-kliniker är länken kliniken/nätverkets egen informationssida.
        $book_label = in_array( 'Tidsbokning', (array) ( $c['booking'] ?? [] ), true ) ? 'Bestill time' : 'Mer informasjon';
        $contact[] = '<a href="' . esc_url( $c['book_url'] ) . '" target="_blank" rel="noopener" data-umami-event="clinic_boka"' . $um . '>' . esc_html( $book_label ) . '</a>';
    }
    if ( $contact ) {
        echo '<span class="nipt-cl-k">' . implode( '<span aria-hidden="true"> · </span>', $contact ) . '</span>';
    }
    echo '<a class="nipt-cl-l" href="' . $link['url'] . '"' . $rel . '>' . esc_html( $link['label'] )
       . ' <svg viewBox="0 0 24 24" fill="none" width="11" height="11" aria-hidden="true"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg></a>';
    echo '</li>';
}


/* =====================================================================
 * SEO: titlar, meta descriptions, Open Graph och strukturerad data
 * Tillagt 2026-09-29 (Fas 17). Sajten saknade tidigare allt detta —
 * inget SEO-plugin finns, och add_theme_support('title-tag') gav bara
 * "Sidtitel – Nipt Online", med startsidan som enbart "Nipt Online".
 * ===================================================================== */

/**
 * Paketpriser på ett enda ställe, för strukturerad data.
 *
 * OBS: marknadsföringspriserna som VISAS är fortfarande hårdkodade i
 * front-page.php och page-jamfor-provpaket.php, och det DEBITERADE priset
 * hämtas live från minablodprover.se. Vid prisändring: uppdatera alla tre.
 */
function niptonline_packages() {
    return [
        'basic'       => [ 'name' => 'NIPT Basic',       'price' => 4290, 'desc' => 'Trisomi 21, 18 och 13 samt valfri könsbestämning.' ],
        'standard'    => [ 'name' => 'NIPT Standard',    'price' => 4790, 'desc' => 'Trisomi 21, 18 och 13, könskromosomavvikelser samt valfri könsbestämning.' ],
        'pro'         => [ 'name' => 'NIPT Pro',         'price' => 6490, 'desc' => 'Trisomi 21, 18 och 13, könskromosomavvikelser, 92 mikrodeletionssyndrom och alla 23 kromosompar.' ],
        'twins-basic' => [ 'name' => 'NIPT Twins Basic', 'price' => 4290, 'desc' => 'Trisomi 21, 18 och 13 vid tvillinggraviditet, med Y-kromosomdetektion på begäran.' ],
        'twins-pro'   => [ 'name' => 'NIPT Twins Pro',   'price' => 6490, 'desc' => 'Trisomi 21, 18 och 13, alla autosomer och 92 mikrodeletionssyndrom vid tvillinggraviditet.' ],
    ];
}

/**
 * Title + meta description per sida.
 *
 * Nycklarna är sidornas slugs. '_front' = startsidan. Sidor som saknas här
 * faller tillbaka på sidtiteln + " | niptonline.se" och ingen description.
 */
function niptonline_seo_meta() {
    return [
        '_front' => [
            'title' => 'NIPT i hela Sverige – Swedac-ackrediterad analys',
            'desc'  => 'Provkit skickas inom 24 timmar. Provtagning på över 150 ställen i landet, analys i Göteborg. Svar 6–10 arbetsdagar. Från 4 290 kr — provtagning och frakt ingår.',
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
        'om-nipt' => [
            'title' => 'Vad är NIPT? Blodprov för kromosomavvikelser och kön',
            'desc'  => 'NIPT är ett blodprov från graviditetsvecka 10+0 som bedömer sannolikheten för kromosomavvikelser. Så fungerar det, vad det visar och hur det skiljer sig från KUB.',
        ],
        'sa-gar-det-till' => [
            'title' => 'Så går det till – från beställning till NIPT-svar',
            'desc'  => 'Fyra steg: beställ så skickas provkitet inom 24 timmar, lämna blodprov på en klinik nära dig, lämna in kitet hos ett PostNord-ombud och få svar i patientportalen inom 6–10 arbetsdagar.',
        ],
        'har-finns-vi' => [
            'title' => 'NIPT-provtagning nära dig – över 150 ställen i Sverige',
            'desc'  => 'Hitta provtagning för NIPT på över 150 ställen i över 100 orter. Finns ingen nära dig kan din vårdcentral hjälpa till — allt som behövs finns i provkitet.',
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
            'title' => 'Om niptonline.se – digital fosterdiagnostik',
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
    return is_page( [ 'kassa', 'tack', 'nipt-process', 'avslojande' ] );
}

/* ---------- Title ---------- */
add_filter( 'pre_get_document_title', 'niptonline_document_title', 20 );
function niptonline_document_title( $title ) {
    if ( $seo = niptonline_current_seo() ) {
        return $seo['title'] . ( is_front_page() ? '' : ' | niptonline.se' );
    }
    // Faktakollens syndromsidor: beskrivande suffix i stället för bara sidnamnet.
    if ( is_page() && get_post_parent( get_queried_object_id() ) ) {
        $parent = get_post_parent( get_queried_object_id() );
        if ( $parent && $parent->post_name === 'faktakollen' ) {
            return get_the_title() . ' – symtom, orsak och vad NIPT visar | niptonline.se';
        }
    }
    if ( is_page() ) return get_the_title() . ' | niptonline.se';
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

    echo '<meta property="og:type" content="website">' . "\n";
    echo '<meta property="og:site_name" content="niptonline.se">' . "\n";
    echo '<meta property="og:locale" content="sv_SE">' . "\n";
    echo '<meta property="og:title" content="' . esc_attr( $title ) . '">' . "\n";
    if ( $desc ) echo '<meta property="og:description" content="' . esc_attr( $desc ) . '">' . "\n";
    echo '<meta property="og:url" content="' . esc_url( $url ) . '">' . "\n";
    echo '<meta property="og:image" content="' . esc_url( $img ) . '">' . "\n";
    echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
    echo '<meta name="twitter:title" content="' . esc_attr( $title ) . '">' . "\n";
    if ( $desc ) echo '<meta name="twitter:description" content="' . esc_attr( $desc ) . '">' . "\n";
    echo '<meta name="twitter:image" content="' . esc_url( $img ) . '">' . "\n";
}

/* ---------- Strukturerad data ---------- */
add_action( 'wp_head', 'niptonline_schema', 2 );
function niptonline_schema() {
    if ( niptonline_is_noindex() ) return;

    $org = [
        '@type'       => 'Organization',
        '@id'         => home_url( '/#organization' ),
        'name'        => 'niptonline.se',
        'legalName'   => 'Galenius Health AB',
        'url'         => home_url( '/' ),
        'logo'        => NIPT_THEME_URL . '/assets/images/niptonline-logo.png',
        'email'       => 'info@niptonline.se',
        'description' => 'Digital vårdgivare som erbjuder NIPT i hela Sverige. Registrerad vårdgivare hos Inspektionen för vård och omsorg (IVO).',
        'areaServed'  => [ '@type' => 'Country', 'name' => 'Sverige' ],
    ];

    $graph = [ $org, [
        '@type'     => 'WebSite',
        '@id'       => home_url( '/#website' ),
        'url'       => home_url( '/' ),
        'name'      => 'niptonline.se',
        'publisher' => [ '@id' => home_url( '/#organization' ) ],
        'inLanguage'=> 'sv-SE',
    ] ];

    // Produktdata på de sidor där paketen faktiskt presenteras.
    if ( is_front_page() || is_page( [ 'nipt-pris', 'jamfor-provpaket' ] ) ) {
        foreach ( niptonline_packages() as $slug => $p ) {
            $graph[] = [
                '@type'       => 'Product',
                'name'        => $p['name'],
                'description' => $p['desc'],
                'brand'       => [ '@type' => 'Brand', 'name' => 'niptonline.se' ],
                'category'    => 'Fosterdiagnostik',
                'offers'      => [
                    '@type'         => 'Offer',
                    'price'         => (string) $p['price'],
                    'priceCurrency' => 'SEK',
                    'availability'  => 'https://schema.org/InStock',
                    'url'           => home_url( '/kassa/?paket=' . $slug ),
                    'seller'        => [ '@id' => home_url( '/#organization' ) ],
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

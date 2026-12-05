<?php
/**
 * Delade komponenter för landningssidorna (/har-finns-vi/, stadssidorna) och startsidan.
 * Tillagt 2026-10-25 (branch feature/landningssidor).
 *
 * Allt som tidigare låg kopierat i startsidan och 27 stadsmallar definieras EN gång här:
 * hero med två knappar, priskort (via niptonline_tier_cards(), som läser priser från
 * niptonline_packages()), tre-stegssektionen, "Osäker på vilket paket?"-rutan, FAQ med
 * synliga svar och avslutande köpknapp.
 *
 * Priser, köplänkar (/kassa/?paket=<slug>) och paketnamn kommer ENBART från
 * niptonline_packages() i functions.php.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Svarstiden på ett ställe. Nya komponenter använder den här. Äldre mallar har texten
 * hårdkodad (ca 130 ställen) och kan på sikt byta till funktionen utan att texten ändras.
 */
function niptonline_svarstid() {
    return '6–10 arbetsdagar';
}

/** Sidor som har priskorten på sidan (#priser): kartsidan och stadssidorna. */
function niptonline_is_landing_page() {
    static $slugs = null;
    if ( null === $slugs ) {
        $slugs = array_merge( [ 'har-finns-vi' ], array_map( function ( $c ) { return 'nipt-' . $c; }, explode( ' ',
            'stockholm goteborg malmo uppsala vasteras orebro linkoping norrkoping kiruna helsingborg jonkoping umea gavle boras sodertalje eskilstuna kalmar karlstad lulea ostersund sundsvall skelleftea falun vaxjo karlskrona halmstad kristianstad skovde uddevalla' ) ) );
    }
    return is_page() && in_array( niptonline_page_name(), $slugs, true );
}

/**
 * Svaret på "Vad händer om testet visar förhöjd sannolikhet / avvikande svar?" – EN källa för
 * startsidans FAQ, landningssidornas FAQ och /vanliga-fragor/, så att svaren alltid stämmer
 * överens (ägarkrav 2026-10-25). Texten är den som redan var publicerad på /vanliga-fragor/.
 */
function niptonline_text_avvikande_svar() {
    return 'Din ansvariga läkare kontaktar dig via patientportalen och bokar in ett digitalt videomöte för att gå igenom resultatet i lugn och ro. Läkaren guidar dig vidare till nästa steg — vanligtvis invasiv provtagning (moderkaksprov eller fostervattenprov) och genetisk vägledning — för att bekräfta eller avfärda fyndet. Du bestämmer själv om och när du vill gå vidare. För de flesta avvikande NIPT-resultat visar sig det bekräftande provet vara normalt, särskilt vid mikrodeletioner.';
}

/** Sidnamn (slug) för spårning; 'startsida' för startsidan. */
function niptonline_page_name() {
    if ( is_front_page() ) return 'startsida';
    $id = get_queried_object_id();
    return $id ? (string) get_post_field( 'post_name', $id ) : '';
}

/**
 * Umami-attribut (cookielöst, ingen persondata). Snake_case enligt befintlig
 * konvention (clinic_click, coupon_applied). Paketnamn skickas MEDVETET inte
 * (se niptUmamiClean i functions.php: paketval ska aldrig nå Umami).
 */
function niptonline_umami_attrs( $event, array $props = [] ) {
    $props = [ 'sida' => niptonline_page_name() ] + $props;
    $out   = ' data-umami-event="' . esc_attr( $event ) . '"';
    foreach ( $props as $k => $v ) {
        $out .= ' data-umami-event-' . esc_attr( $k ) . '="' . esc_attr( $v ) . '"';
    }
    return $out;
}

/** Kartnålsikon (samma som i niptonline_trust_row). */
function niptonline_pin_svg( $size = 17 ) {
    return '<svg width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21.5s7-6 7-11.5a7 7 0 1 0-14 0c0 5.5 7 11.5 7 11.5Z"/><circle cx="12" cy="10" r="2.6"/></svg>';
}

/**
 * Hero för landningssidor.
 *   eyebrow, h1, lead         – HTML (temats egna texter)
 *   center                    – centrerad (kartsidan) eller vänsterställd (stadssidor)
 *   h1_size                   – font-size på rubriken
 *   secondary_label/href/event – sekundärknappen ("Till kartan" / "Till provtagningsställen")
 * Primärknappen "Se paket och priser" går alltid till #priser på samma sida.
 */
function niptonline_landing_hero( array $a ) {
    $a = $a + [
        'eyebrow' => '', 'h1' => '', 'lead' => '', 'center' => false, 'h1_size' => '40px',
        'secondary_label' => '', 'secondary_href' => '', 'secondary_event' => '',
    ];
    $center = (bool) $a['center'];
    ?>
  <!-- HERO -->
  <section style="padding:40px 0 34px;<?php echo $center ? 'text-align:center;' : ''; ?>">
    <div class="wrap" style="max-width:<?php echo $center ? '700px;margin:0 auto' : '760px'; ?>;">
      <div class="eyebrow hero-anim-1" style="margin-bottom:18px;<?php echo $center ? 'justify-content:center;display:flex;' : ''; ?>"><?php echo $a['eyebrow']; ?></div>
      <h1 class="display-h hero-anim-2" style="font-size:<?php echo esc_attr( $a['h1_size'] ); ?>;line-height:1.16;letter-spacing:-0.01em;"><?php echo $a['h1']; ?></h1>
      <p class="hero-anim-3" style="margin-top:18px;font-size:17px;line-height:1.6;"><?php echo $a['lead']; ?></p>
      <div class="nipt-hero-cta hero-anim-3<?php echo $center ? ' nipt-hero-cta--center' : ''; ?>">
        <a href="#priser" class="pill-btn nipt-btn nipt-btn--primary"<?php echo niptonline_umami_attrs( 'se_paket_och_priser', [ 'plats' => 'hero' ] ); ?>>Se paket och priser</a>
        <?php if ( $a['secondary_label'] ) : ?>
        <a href="<?php echo esc_attr( $a['secondary_href'] ); ?>" class="pill-btn nipt-btn nipt-btn--outline"<?php echo niptonline_umami_attrs( $a['secondary_event'] ); ?>><?php echo niptonline_pin_svg(); ?><?php echo esc_html( $a['secondary_label'] ); ?></a>
        <?php endif; ?>
      </div>
    </div>
  </section>
    <?php
}

/**
 * Priskort för landningssidor: växlare + "allt ingår"-rad (bara mobil) + kort (kompakt variant
 * på mobil) + fotnoter + prismatchningsrad. Samma kort som startsidan och /nipt-pris/.
 */
function niptonline_landing_prices() {
    ?>
  <!-- PRISKORT -->
  <section id="priser" aria-labelledby="priser-h" style="padding:6px 0 44px;">
    <div class="wrap" style="max-width:1100px;">
      <h2 id="priser-h" class="nipt-sr-only">Provpaket och priser</h2>
      <?php niptonline_price_block( [ 'compact' => true, 'matchline' => true ] ); ?>
      <div style="margin-top:30px;"><?php niptonline_trust_row(); ?></div>
    </div>
  </section>
    <?php
}

/**
 * Växlare + kort + fotnoter. Används av startsidan (compact=false) och landningssidorna
 * (compact=true). Själva korten renderas av niptonline_tier_cards().
 */
function niptonline_price_block( array $a = [] ) {
    $a = $a + [ 'compact' => false, 'matchline' => false ];
    niptonline_tier_switch();
    if ( $a['compact'] ) {
        echo '<p class="tier-includes-note nipt-compact-only">Allt ingår i priset: provkit, frakt, analys och läkarsvar</p>';
    }
    ?>
      <div class="tier-grid<?php echo $a['compact'] ? ' tier-grid--compact' : ''; ?>" data-active="single">
        <?php niptonline_tier_cards( 'sv', [ 'compact' => $a['compact'] ] ); ?>
      </div>
      <noscript><style>.tier-grid--compact .tier-checklist{display:flex !important}.tier-more{display:none !important}</style></noscript>

      <p class="reveal" style="max-width:720px;margin-top:24px;font-size:12px;line-height:1.5;color:var(--body-text);">
        * Y-kromosomdetektion anger ”minst en pojke” eller ”endast flickor”. Vid tvillinggraviditet kan könet inte bestämmas för varje foster, och könskromosomavvikelser ingår inte.
      </p>
    <?php if ( $a['matchline'] ) : ?>
      <p class="tier-foot">Ultraljud ingår inte — det är en separat undersökning inom mödravården.</p>
      <p class="tier-foot tier-foot--match">Hittar du lägre pris? <a href="<?php echo esc_url( home_url( '/prismatchning/' ) ); ?>">Vi matchar det.</a></p>
    <?php endif;
}

/** Tre-stegssektionen (startsidan och landningssidorna). */
function niptonline_steps_section( $id = 'hur-funkar', $pad = '90px' ) {
    $img  = NIPT_THEME_URL . '/assets/images/';
    $arrow = '<div class="step-arrow" style="padding-top:60px;flex-shrink:0;"><svg width="20" height="20" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="var(--mist)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></div>';
    $steps = [
        [ 'ai-provkit.jpg',    'Provkit',                  'Beställ ditt provkit',                         'Skickas inom 24 timmar' ],
        [ 'ai-provtagning.jpg', 'Provtagning på klinik',   'Gå till valfri klinik som vi samarbetar med',  'Över ' . niptonline_n_total() . ' ställen i landet' ],
        [ 'ai-svar.jpg',       'Svar i patientportalen',   'Svaret skickas i din patientportal',           'Egen ansvarig läkare genom hela processen' ],
    ];
    ?>
  <!-- SÅ FUNGERAR DET -->
  <section id="<?php echo esc_attr( $id ); ?>" style="background:var(--blush);padding:<?php echo esc_attr( $pad ); ?> 0;">
    <div class="wrap" style="text-align:center;">
      <div class="eyebrow reveal" style="justify-content:center;display:flex;margin-bottom:18px;">Så fungerar det</div>
      <h2 class="heading-lg reveal" style="font-size:36px;line-height:1.2;margin-bottom:20px;">Enkelt från start till svar</h2>
      <p class="reveal" style="max-width:520px;margin:0 auto 56px;font-size:15px;line-height:1.6;">Tre viktiga ögonblick i din resa, från beställning till svar.</p>

      <div class="steps-photo-row reveal" style="display:flex;align-items:flex-start;justify-content:center;gap:20px;max-width:820px;margin:0 auto 64px;">
        <?php foreach ( $steps as $i => $s ) : ?>
          <?php if ( $i > 0 ) echo $arrow; ?>
        <div style="flex:1;min-width:0;">
          <div style="position:relative;border-radius:var(--r-card-sm);overflow:hidden;aspect-ratio:1/1;">
            <img src="<?php echo esc_url( $img . $s[0] ); ?>" alt="<?php echo esc_attr( $s[1] ); ?>" style="width:100%;height:100%;object-fit:cover;display:block;">
            <span style="position:absolute;top:12px;left:12px;width:28px;height:28px;border-radius:50%;background:var(--rose);color:var(--white);font-weight:700;font-size:13px;display:flex;align-items:center;justify-content:center;"><?php echo (int) ( $i + 1 ); ?></span>
          </div>
          <h3 class="h-benefit" style="font-size:16px;margin-top:16px;text-align:center;"><?php echo esc_html( $s[2] ); ?></h3>
          <p class="step-sub"><?php echo esc_html( $s[3] ); ?></p>
        </div>
        <?php endforeach; ?>
      </div>

      <div class="reveal" style="display:flex;align-items:center;justify-content:center;gap:26px;margin-top:12px;flex-wrap:wrap;">
        <a href="#priser" class="pill-btn nipt-btn nipt-btn--primary"<?php echo niptonline_umami_attrs( 'se_paket_och_priser', [ 'plats' => 'steg' ] ); ?>>Beställ ditt test</a>
        <a href="<?php echo esc_url( home_url( '/sa-gar-det-till/' ) ); ?>" class="text-link">Se hela tidslinjen <svg width="13" height="13" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
      </div>
    </div>
  </section>
    <?php
}

/** "Osäker på vilket paket du ska välja?" – rutan som tidigare låg hårdkodad på startsidan. */
function niptonline_guide_box() {
    ?>
      <div class="reveal nipt-guide">
        <h3>Osäker på vilket paket du ska välja?</h3>
        <p>Alla paket analyserar samma blodprov på samma laboratorium. Skillnaden är hur många kromosomavvikelser analysen omfattar.</p>
        <ul>
          <li><strong>Basic</strong> — du vill veta om de tre vanligaste trisomierna: Downs, Edwards och Pataus syndrom.</li>
          <li><strong>Standard</strong> — du vill dessutom veta om könskromosomavvikelser, som Turners och Klinefelters syndrom.</li>
          <li><strong>Pro</strong> — du vill ha den mest omfattande analysen, med trisomi 9, 16 och 22 samt 92 mikrodeletionssyndrom.</li>
          <li><strong>Twins Basic eller Twins Pro</strong> — du väntar tvillingar. Analysen fungerar annorlunda då, och könskromosomavvikelser kan inte bedömas.</li>
        </ul>
        <p class="nipt-guide-f">Du kan byta paket ända fram till betalningen i kassan.</p>
      </div>
    <?php
}

/** Guide-rutan i egen sektion (landningssidor, under stegen). */
function niptonline_guide_section() {
    ?>
  <section style="padding:56px 0 8px;">
    <div class="wrap" style="max-width:820px;"><?php niptonline_guide_box(); ?></div>
  </section>
    <?php
}

/* ---------------------------------------------------------------------
 * FAQ med synliga svar
 * ------------------------------------------------------------------ */

/** Utkast (medicinsk text som väntar på granskning) visas aldrig för besökare. */
function niptonline_faq_show_drafts() {
    if ( defined( 'NIPT_FAQ_SHOW_DRAFTS' ) && NIPT_FAQ_SHOW_DRAFTS ) return true;
    return isset( $_GET['visa_utkast'] ) && current_user_can( 'manage_options' ); // förhandsgranskning för inloggad admin
}

/**
 * Bygger listan [ ['q'=>, 'a'=>, 'html'=>bool, 'draft'=>bool], … ] i den ordning landningssidorna ska ha.
 *
 * $local = sidans egna fråga=>svar (stadsspecifika texter som redan finns på sajten). De sex
 * obligatoriska frågorna hämtas därifrån när de finns (matchning på frågans början, så stadens
 * böjning spelar ingen roll); övriga lokala frågor läggs efter. $city = stadsnamn, tomt för
 * kartsidan. Svaren är sajtens EGNA texter, inget nyskrivet medicinskt innehåll.
 *
 * "Vad händer vid avvikande svar" återanvänder ordagrant svaret som redan är publicerat på
 * /vanliga-fragor/ (ägarbeslut 2026-10-25). Poster med 'draft' => true visas inte för besökare
 * (mekanismen finns kvar för framtida utkast, förhandsgranskning med ?visa_utkast=1 som admin).
 * "Är NIPT gratis" är avsiktligt struken (ägarbeslut 2026-10-25: villkoren skiljer sig mellan
 * regioner och är för mycket att hålla aktuella).
 */
function niptonline_faq_items( array $local, $city = '' ) {
    $in = $city !== '' ? ' i ' . $city : '';
    $take = function ( $prefix ) use ( &$local ) {
        foreach ( $local as $q => $a ) {
            if ( 0 === strpos( $q, $prefix ) ) { unset( $local[ $q ] ); return $a; }
        }
        return null;
    };
    $price = $take( 'Vad kostar NIPT' );
    $speed = $take( 'Hur snabbt får jag svar' );
    $remiss = $take( 'Behöver jag remiss' );

    $price  = $price  ?? 'Från 4 290 kr. I priset ingår provkitet hemskickat, frakten, provtagningen, analysen och provsvaret via läkare – inga avgifter tillkommer.';
    $speed  = $speed  ?? 'Testresultatet levereras normalt inom ' . niptonline_svarstid() . ' via din krypterade patientportal.';
    $remiss = $remiss ?? 'Nej. Privat NIPT beställer du direkt själv – ingen remiss behövs från läkare, barnmorska eller vårdcentral. Det är fortfarande bra att gå på dina ordinarie besök hos barnmorskan som vanligt; NIPT ersätter inte den löpande mödravården, utan är ett tillägg du väljer själv.';

    $mail = 'mailto:info@niptonline.se?subject=' . rawurlencode( 'Hjälp med provtagningstid' . ( $city !== '' ? ' – ' . $city : '' ) );
    $slots_html = 'Har din önskade provtagningsklinik inga tillgängliga tider hjälper vi dig. Mejla oss så ordnar vi det åt dig.'
        . '</p><p><a href="' . esc_url( $mail ) . '" class="pill-btn nipt-btn nipt-btn--primary nipt-btn--sm"' . niptonline_umami_attrs( 'mejla_oss', [ 'plats' => 'faq' ] ) . '>Mejla oss</a>';

    $items = [
        [ 'q' => 'Vad kostar NIPT' . $in . '?',               'a' => $price ],
        [ 'q' => 'Hur fort får jag svar?',                    'a' => $speed ],
        [ 'q' => 'Behöver jag remiss?',                       'a' => $remiss ],
        [ 'q' => 'Vad händer vid avvikande svar?',            'a' => niptonline_text_avvikande_svar() ],
        [ 'q' => 'Vad gör jag om min klinik inte har lediga tider?', 'a' => $slots_html, 'html' => true ],
    ];
    foreach ( $local as $q => $a ) {
        $items[] = [ 'q' => $q, 'a' => $a ];
    }
    return $items;
}

/**
 * FAQ-sektion med riktiga <details>/<summary> (tangentbord, fungerar utan JavaScript, svaren
 * finns i HTML:en). FAQPage-schemat byggs ur samma lista – utan utkasten.
 */
function niptonline_faq_section( array $local, array $a = [] ) {
    $a     = $a + [ 'city' => '', 'heading' => '' ];
    $city  = $a['city'];
    if ( $city === '' ) {
        foreach ( $local as $q => $ans ) {
            if ( preg_match( '/^Vad kostar NIPT i (.+)\?$/u', $q, $m ) ) { $city = $m[1]; break; }
        }
    }
    $heading = $a['heading'] !== '' ? $a['heading'] : ( $city !== '' ? 'NIPT i ' . $city : 'NIPT och provtagning' );
    $items   = niptonline_faq_items( $local, $city );
    $drafts  = niptonline_faq_show_drafts();
    $shown   = [];
    $schema  = [];
    foreach ( $items as $it ) {
        $is_draft = ! empty( $it['draft'] );
        if ( $is_draft && ! $drafts ) continue;
        $shown[] = $it;
        if ( ! $is_draft ) {
            $schema[ $it['q'] ] = wp_strip_all_tags( preg_replace( '#</p>\s*<p>.*$#s', '', $it['a'] ) );
        }
    }
    ?>
  <!-- FAQ -->
  <section id="vanliga-fragor" style="padding:0 0 70px;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Vanliga frågor</div>
      <h2 class="heading-lg reveal" style="font-size:28px;margin-bottom:12px;"><?php echo esc_html( $heading ); ?></h2>
      <div class="nipt-faq reveal">
        <?php foreach ( $shown as $it ) : ?>
        <details class="nipt-faq-item" data-q="<?php echo esc_attr( $it['q'] ); ?>">
          <summary>
            <h3><?php echo esc_html( $it['q'] ); ?></h3>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 9L12 15L18 9" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
          </summary>
          <div class="nipt-faq-a">
            <?php if ( ! empty( $it['draft'] ) ) : ?><p class="nipt-faq-draft">UTKAST – ej medicinskt granskad, visas inte för besökare</p><?php endif; ?>
            <p><?php echo ! empty( $it['html'] ) ? wp_kses_post( $it['a'] ) : esc_html( $it['a'] ); ?></p>
          </div>
        </details>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
    <?php
    niptonline_faq_schema( $schema );
}

/** Avslutande köpknapp. */
function niptonline_landing_cta( array $a = [] ) {
    $a = $a + [
        'heading' => 'Beställ NIPT idag',
        'lead'    => 'Vi skickar provkitet inom 24 timmar. Svar i din patientportal inom ' . niptonline_svarstid() . '.',
    ];
    ?>
  <!-- CTA -->
  <section style="background:var(--rose-deep);padding:84px 0;">
    <div class="wrap" style="text-align:center;max-width:600px;margin:0 auto;">
      <div class="eyebrow" style="color:var(--rose-pale);margin-bottom:18px;justify-content:center;display:flex;">Redo?</div>
      <h2 class="heading-lg" style="font-size:31px;line-height:1.2;color:var(--white);"><?php echo esc_html( $a['heading'] ); ?></h2>
      <p style="margin-top:18px;font-size:16px;line-height:1.6;color:rgba(255,255,255,0.9);"><?php echo esc_html( $a['lead'] ); ?></p>
      <a href="#priser" class="pill-btn pill-white nipt-btn" style="margin-top:28px;"<?php echo niptonline_umami_attrs( 'se_paket_och_priser', [ 'plats' => 'slut' ] ); ?>>Se paket och priser</a>
    </div>
  </section>
    <?php
}

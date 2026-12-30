<!doctype html>
<html <?php niptonline_html_lang_dir(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<script>
/* Har kunden redan valt ett provpaket? Sätt då en klass på <html> INNAN sidan
   målas, så att CSS visar varukorgsikonen i stället för "Beställ"-knappen –
   utan någon synlig växling. Kassan (checkout.js) sparar valet, /tack rensar det. */
(function(){try{var p=JSON.parse(localStorage.getItem("niptco_pkg")||"null");if(p&&p.slug){document.documentElement.classList.add("has-nipt-pkg");}}catch(e){}})();
</script>
<style>
/* Kärntoggeln inline så den gäller redan vid första paint, oberoende av när
   det externa stilarket hunnit läsas in – ingen skiftning kan hinna synas. */
.nipt-cart-link,.js-nipt-resume{display:none}
html.has-nipt-pkg .js-nipt-cta{display:none!important}
html.has-nipt-pkg .nipt-cart-link{display:inline-flex}
</style>
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<div style="background:var(--cream);">

  <!-- HEADER -->
  <?php
    $nipt_nav = [
      'om-oss'          => 'Om oss',
      'om-nipt'         => 'Om NIPT',
      'slik-fungerer-det' => 'Slik fungerer det',
      'her-finner-du-oss'    => 'Her finner du oss',
      'nipt-pris'       => 'Priser',
      'sammenlign-pakker' => 'Sammenlign pakker',
      'faktakollen'     => 'Faktasjekken',
      'vanlige-sporsmal'  => 'Vanlige spørsmål',
    ];
    function niptonline_nav_links( $nav ) {
      foreach ( $nav as $slug => $label ) :
        if ( $slug !== '_priser_anchor' && ! niptonline_has_page( $slug ) ) continue;
        $is_anchor = ( $slug === '_priser_anchor' );
        $is_active = ! $is_anchor && is_page( $slug );
        $href = $is_anchor
          ? esc_url( home_url( '/#priser' ) )
          : ( $is_active ? '#' : esc_url( home_url( '/' . $slug . '/' ) ) );
        $style = $is_active ? ' style="opacity:1;font-weight:700;"' : '';
    ?>
      <a class="nav-link" href="<?php echo $href; ?>"<?php echo $style; ?>><?php echo esc_html( $label ); ?></a>
    <?php endforeach;
    }

    /**
     * "Beställ"-knapp + varukorgsikon som samma DOM-par. En klass på <html>
     * (satt i header.php innan sidan målas) avgör vilken som visas – ingen
     * synlig växling. $btn_class styr knappens utseende per placering.
     */
    function niptonline_cta_group( $btn_class = 'pill-sm', $btn_label = 'Bestill testen' ) {
      $kassa   = esc_url( home_url( '/kassa/' ) );
      // På landningssidorna går knappen till priskorten på samma sida (landing-components.php).
      $anchor  = niptonline_is_landing_page() ? '#priser' : esc_url( home_url( '/nipt-pris/' ) );
      ?>
      <a href="<?php echo $anchor; ?>" class="pill-btn pill-rose <?php echo esc_attr( $btn_class ); ?> js-nipt-cta"><?php echo esc_html( $btn_label ); ?></a>
      <a href="<?php echo $kassa; ?>" class="nipt-cart-link" aria-label="Til kassen – 1 pakke valgt">
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6.4 8h11.2l-1 11.4a1 1 0 0 1-1 .9H8.4a1 1 0 0 1-1-.9L6.4 8Z" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"/><path d="M9 8V6.2a3 3 0 0 1 6 0V8" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
        <span class="nipt-cart-badge" aria-hidden="true">1</span>
      </a>
      <?php
    }
  ?>
  <header dir="ltr" style="border-bottom:1px solid var(--mist);">
    <div class="wrap" style="display:flex;align-items:center;justify-content:space-between;height:92px;">
      <a href="<?php echo esc_url( home_url( '/' ) ); ?>"><img src="<?php echo NIPT_THEME_URL; ?>/assets/images/niptonline-logo.png" alt="NiptOnline" style="height:62px;width:auto;display:block;"></a>
      <div class="nipt-mobile-actions">
        <div class="nipt-actions-stack">
          <div class="nipt-actions-row">
            <a href="<?php echo esc_url( home_url( '/pasientportalen/' ) ); ?>" class="nipt-account-link" aria-label="Mine sider – pasientportalen" title="Mine sider"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="8.2" r="3.6" stroke="currentColor" stroke-width="1.7"/><path d="M4.9 20.2c.7-3.5 3.6-5.6 7.1-5.6s6.4 2.1 7.1 5.6" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg></a>
            <?php niptonline_cta_group( 'pill-sm' ); ?>
          </div>
        </div>
        <button type="button" class="mobile-menu-toggle" id="mobile-menu-toggle" aria-label="Meny" aria-expanded="false" aria-controls="mobile-nav-panel">
          <span></span><span></span><span></span>
        </button>
      </div>
    </div>
    <div class="mobile-nav-panel" id="mobile-nav-panel">
      <div class="nipt-nav-col">
        <?php niptonline_nav_links( $nipt_nav ); ?>
      </div>
      <aside class="nipt-nav-aside">
        <p class="eyebrow">Veiledning</p>
        <p class="nipt-nav-aside-h">Usikker på hvilken pakke som passer?</p>
        <a class="nipt-nav-aside-link" href="<?php echo esc_url( home_url( '/sammenlign-pakker/' ) ); ?>">Sammenlign pakker &rarr;</a>
        <span class="nipt-nav-aside-mark" aria-hidden="true"></span>
      </aside>
    </div>
  </header>

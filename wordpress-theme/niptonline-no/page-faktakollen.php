<?php get_header(); ?>

<div class="fkl-body" id="fkl-body">
<?php echo niptonline_faktakollen_glossary_sidebar_html(); ?>

<!-- HERO -->
  <section style="padding:40px 0 46px;text-align:center;">
    <div class="wrap" style="max-width:680px;margin:0 auto;">
      <div class="eyebrow hero-anim-1" style="justify-content:center;display:flex;margin-bottom:20px;">Faktasjekken</div>
      <h1 class="display-h hero-anim-2" style="font-size:44px;line-height:1.15;letter-spacing:-0.01em;">
        Les om NIPT og tilstandene testen screener for
      </h1>
      <p class="hero-anim-3" style="margin-top:20px;font-size:17px;line-height:1.6;">
        Saklige, rolige fakta på vanlig norsk — om syndromene NIPT Pro screener for, og om NIPT som metode. Ingenting her erstatter en samtale med jordmor, lege eller genetisk veileder.
      </p>
    </div>
  </section>

  <!-- SYNDROM-GRID -->
  <section style="padding:0 0 80px;">
    <div class="wrap">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Syndromer og kromosomavvik</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.25;margin-bottom:36px;max-width:600px;">Tilstandene NIPT Pro screener for</h2>

      <?php
      $fkl_groups = array(
        'Vanlige trisomier'                    => array(
          array( 'downs-syndrom-trisomi-21', 'Downs syndrom', 'Trisomi 21 — det vanligste kromosomavviket.' ),
          array( 'edwards-syndrom-trisomi-18', 'Edwards syndrom', 'Trisomi 18 — fakta og støtte.' ),
          array( 'pataus-syndrom-trisomi-13', 'Pataus syndrom', 'Trisomi 13 — hva det er og hva et resultat betyr.' ),
        ),
        'Kjønnskromosomavvik'               => array(
          array( 'turners-syndrom', 'Turners syndrom', '45,X — ofte med god prognose.' ),
          array( 'klinefelters-syndrom', 'Klinefelters syndrom', '47,XXY — ofte milde symptomer.' ),
          array( 'trippel-x-47-xxx', 'Trippel X', '47,XXX — ofte ingen tydelige tegn.' ),
          array( 'xyy-47-xyy', 'XYY', '47,XYY — ofte udiagnostisert.' ),
        ),
        'Sjeldne trisomier og monosomier'   => array(
          array( 'trisomi-16', 'Trisomi 16', 'Vanlig ved tidlige spontanaborter.' ),
          array( 'trisomi-22', 'Trisomi 22', 'Ofte begrenset placentamosaikk.' ),
          array( 'trisomi-9', 'Trisomi 9', 'Ofte begrenset placentamosaikk.' ),
          array( 'ovriga-sallsynta-trisomier', 'Øvrige sjeldne', 'Når NIPT gir utslag på noe uvanlig.' ),
        ),
        'Mikrodelesjoner og mikroduplikasjoner' => array(
          array( '22q11-deletionssyndrom-digeorge', '22q11.2 (DiGeorge)', 'Den vanligste mikrodelesjonen.' ),
          array( '1p36-deletionssyndrom', '1p36-delesjonssyndrom', '' ),
          array( 'wolf-hirschhorns-syndrom', 'Wolf-Hirschhorns syndrom', '' ),
          array( 'cri-du-chat-syndrom', 'Cri du chat-syndrom', '' ),
          array( 'prader-willis-syndrom', 'Prader-Willis syndrom', '' ),
          array( 'angelmans-syndrom', 'Angelmans syndrom', '' ),
          array( 'jacobsens-syndrom', 'Jacobsens syndrom', '' ),
          array( 'ovriga-mikrodeletioner', 'Øvrige mikrodelesjoner', 'Inkl. mikroduplikationer.' ),
        ),
      );
      $fkl_img_base = NIPT_THEME_URL . '/assets/images/faktakollen/';
      foreach ( $fkl_groups as $fkl_group_name => $fkl_cards ) :
      ?>
        <div class="fkl-subgroup reveal">
          <p class="fkl-subgroup-h"><?php echo esc_html( $fkl_group_name ); ?></p>
          <div class="fkl-grid">
            <?php foreach ( $fkl_cards as $fkl_c ) :
              list( $fkl_slug, $fkl_title, $fkl_lede ) = $fkl_c;
            ?>
              <a class="fkl-card" href="<?php echo esc_url( home_url( '/faktakollen/' . $fkl_slug . '/' ) ); ?>">
                <span class="fkl-card-img"><img src="<?php echo esc_url( $fkl_img_base . $fkl_slug . '.jpg' ); ?>" alt="" loading="lazy" width="300" height="300"></span>
                <span class="fkl-card-t"><?php echo esc_html( $fkl_title ); ?></span>
                <?php if ( $fkl_lede ) : ?><span class="fkl-card-b"><?php echo esc_html( $fkl_lede ); ?></span><?php endif; ?>
              </a>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

</div><!-- .fkl-body -->

<?php get_footer(); ?>

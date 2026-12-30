<?php
/**
 * Faktakollen – delad renderare för de 20 syndrom-sidorna.
 * Anropas från varje tunn page-<slug>.php: niptonline_render_faktakollen_syndrom_page('<slug>');
 */

function niptonline_render_faktakollen_syndrom_page( $slug ) {
	$all = niptonline_faktakollen_syndrom_data();
	if ( ! isset( $all[ $slug ] ) ) {
		get_header();
		echo '<section class="wrap" style="padding:80px 0;"><p>Siden ble ikke funnet.</p></section>';
		get_footer();
		return;
	}
	$d = $all[ $slug ];
	$fkl_keys = array_keys( $all );
	$fkl_idx  = array_search( $slug, $fkl_keys, true );
	$fkl_next_slug  = $fkl_keys[ ( $fkl_idx + 1 ) % count( $fkl_keys ) ];
	$fkl_next_title = $all[ $fkl_next_slug ]['title'];
	get_header();
	?>
	<div class="fkl-body" id="fkl-body">
	<?php echo niptonline_faktakollen_glossary_sidebar_html(); ?>
	<section style="padding:28px 0 6px;">
		<div class="wrap" style="max-width:720px;">
			<a href="<?php echo esc_url( home_url( '/faktakollen/' ) ); ?>" class="fkl-back reveal">&larr; Faktasjekken</a>
			<div class="fkl-hero-wrap reveal">
				<?php if ( ! empty( $d['image'] ) ) : ?>
				<span class="fkl-hero-watermark" aria-hidden="true"><img src="<?php echo esc_url( NIPT_THEME_URL . '/assets/images/faktakollen/' . $d['image'] ); ?>" alt="" loading="eager"></span>
				<?php endif; ?>
				<div class="fkl-hero-content">
					<div class="eyebrow" style="margin:20px 0 14px;"><?php echo esc_html( $d['group'] ); ?></div>
					<h1 class="display-h" style="font-size:36px;line-height:1.18;letter-spacing:-0.01em;"><?php echo esc_html( $d['title'] ); ?></h1>
				</div>
			</div>
		</div>
	</section>

	<?php if ( ! empty( $d['group_intro'] ) ) : ?>
	<section style="padding:6px 0 0;">
		<div class="wrap" style="max-width:720px;">
			<p class="fkl-group-intro reveal"><?php echo wp_kses_post( $d['group_intro'] ); ?></p>
		</div>
	</section>
	<?php endif; ?>

	<section style="padding:18px 0 64px;">
		<div class="wrap" style="max-width:720px;">
			<?php if ( ! empty( $d['sections'] ) ) : ?>
				<?php foreach ( $d['sections'] as $heading => $body ) : ?>
					<div class="fkl-section reveal">
						<h2 class="fkl-section-h"><?php echo esc_html( $heading ); ?></h2>
						<p><?php echo wp_kses_post( $body ); ?></p>
					</div>
				<?php endforeach; ?>
			<?php elseif ( ! empty( $d['body'] ) ) : ?>
				<div class="fkl-section reveal">
					<p><?php echo wp_kses_post( $d['body'] ); ?></p>
				</div>
			<?php endif; ?>

			<?php echo niptonline_faktakollen_disclaimer_html(); ?>

			<div class="reveal fkl-cta">
				<p class="fkl-cta-h">Vurderer du å ta NIPT?</p>
				<p class="fkl-cta-b">NIPT kan screene for denne tilstanden. Hvilke avvik som er med, avhenger av hvilken prøvepakke du velger. Vi sender prøvesettet innen 24 timer, og det finnes over 150 prøvetakingssteder i Sverige.</p>
				<div class="fkl-cta-links">
					<a href="<?php echo esc_url( home_url( '/nipt-pris/' ) ); ?>" class="pill-btn pill-rose pill-sm">Se prøvepakker &amp; priser</a>
					<a href="<?php echo esc_url( home_url( '/sammenlign-pakker/' ) ); ?>" class="text-link">Sammenlign hva som er med <svg width="13" height="13" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
				</div>
			</div>

			<div class="reveal fkl-pagenav">
				<a href="<?php echo esc_url( home_url( '/faktakollen/' ) ); ?>" class="text-link">&larr; Tilbake til Faktasjekken</a>
				<a href="<?php echo esc_url( home_url( '/faktakollen/' . $fkl_next_slug . '/' ) ); ?>" class="text-link">Neste: <?php echo esc_html( $fkl_next_title ); ?> &rarr;</a>
			</div>
		</div>
	</section>

	</div><!-- .fkl-body -->
	<?php
	get_footer();
}

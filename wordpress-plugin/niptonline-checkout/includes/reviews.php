<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/* =============================================================
   PATIENTOMDÖMEN – [niptonline_omdomen]
   Visar de omdömen som patienten godkänt att visa (samtycke i
   enkäten) OCH som ägaren godkänt i orderportalen (fliken Enkät).
   Hämtas server-till-server från minablodprover.se
   (GET /mbp/v1/survey/reviews) och cachas en timme. Visar bara text,
   ålder och månad – aldrig något namn.

   Inget Review-/AggregateRating-schema (JSON-LD) läggs medvetet till:
   Google tillåter inte omdömen som företaget själv samlar in och
   publicerar på sin egen sajt som rich results.

   Attribut: antal (standard 3), titel (standard "Vad patienter säger").
   Inga godkända omdömen => shortcoden skriver ingenting alls.
   ============================================================= */

add_shortcode( 'niptonline_omdomen', 'niptco_reviews_shortcode' );

function niptco_reviews_fetch(): array {
	$cached = get_transient( 'niptco_reviews' );
	if ( is_array( $cached ) ) return $cached;

	$r = wp_remote_get( niptco_backend_base() . '/wp-json/mbp/v1/survey/reviews', [
		'timeout' => 8,
		'headers' => [ 'Origin' => untrailingslashit( home_url() ) ],
	] );

	$list = [];
	if ( ! is_wp_error( $r ) && (int) wp_remote_retrieve_response_code( $r ) === 200 ) {
		$data = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( is_array( $data ) ) {
			foreach ( $data as $row ) {
				if ( empty( $row['text'] ) || empty( $row['age'] ) ) continue;
				$list[] = [
					'text' => (string) $row['text'],
					'age'  => (int) $row['age'],
					'date' => (string) ( $row['date'] ?? '' ),
				];
			}
		}
		set_transient( 'niptco_reviews', $list, HOUR_IN_SECONDS );
	} else {
		// Backend nere: visa inget och försök igen snart (cacha tomt kort).
		set_transient( 'niptco_reviews', [], 5 * MINUTE_IN_SECONDS );
	}
	return $list;
}

function niptco_reviews_shortcode( $atts ): string {
	$atts  = shortcode_atts( [ 'antal' => 3, 'titel' => 'Vad patienter säger' ], $atts, 'niptonline_omdomen' );
	$items = array_slice( niptco_reviews_fetch(), 0, max( 1, (int) $atts['antal'] ) );
	if ( ! $items ) return '';

	ob_start();
	?>
	<section class="niptco-reviews" aria-label="<?php echo esc_attr( $atts['titel'] ); ?>">
		<h2 class="niptco-reviews-title"><?php echo esc_html( $atts['titel'] ); ?></h2>
		<div class="niptco-reviews-grid">
			<?php foreach ( $items as $it ) : ?>
				<figure class="niptco-review">
					<blockquote>”<?php echo esc_html( $it['text'] ); ?>”</blockquote>
					<figcaption>Kvinna, <?php echo (int) $it['age']; ?> år<?php
						if ( $it['date'] ) echo ' · ' . esc_html( wp_date( 'F Y', strtotime( $it['date'] ) ) );
					?></figcaption>
				</figure>
			<?php endforeach; ?>
		</div>
	</section>
	<style>
		.niptco-reviews { margin: 0 auto; max-width: 1180px; padding: 0 24px; }
		.niptco-reviews-title { font-family: var(--font-serif, Georgia, serif); color: var(--ink, #21243b); font-size: var(--fs-h2, 2rem); margin: 0 0 24px; text-align: center; }
		.niptco-reviews-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 20px; }
		.niptco-review { margin: 0; background: var(--white, #fff); border: 1px solid var(--mist, #e9ddd3); border-radius: var(--r-card-sm, 16px); padding: 24px; }
		.niptco-review blockquote { margin: 0 0 14px; color: var(--ink, #21243b); font-size: 1.0625rem; line-height: 1.55; }
		.niptco-review figcaption { color: var(--body-text, #736c66); font-size: .9rem; font-weight: 600; }
	</style>
	<?php
	return ob_get_clean();
}

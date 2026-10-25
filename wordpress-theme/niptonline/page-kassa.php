<?php
/* Sidmall för /kassa/ – shortcoden [niptonline_kassa] renderar allt,
   ingen WP-sidtitel, ingen extra toppmarginal. */
get_header(); ?>
<div class="wrap" style="padding:40px 0 0;">
  <?php while ( have_posts() ) : the_post(); the_content(); endwhile; ?>
</div>
<?php get_footer();

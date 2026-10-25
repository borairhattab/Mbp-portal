<?php get_header(); ?>

<div class="wrap" style="padding:80px 0;">
  <?php if ( have_posts() ) : while ( have_posts() ) : the_post(); ?>
    <h1><?php the_title(); ?></h1>
    <div><?php the_content(); ?></div>
  <?php endwhile; else : ?>
    <p>Inget innehåll hittades.</p>
  <?php endif; ?>
</div>

<?php get_footer(); ?>

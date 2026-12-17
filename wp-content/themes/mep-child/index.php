<?php
defined( 'ABSPATH' ) || exit;
get_header();
?>
<main id="main-content" class="site-main content-wrap wrap">
	<?php if ( have_posts() ) : ?>
		<?php if ( ! is_singular() ) : ?><h1><?php echo esc_html( is_home() ? __( 'Publicaciones', 'mep-child' ) : get_the_archive_title() ); ?></h1><?php endif; ?>
		<?php while ( have_posts() ) : the_post(); ?>
			<article id="post-<?php the_ID(); ?>" <?php post_class( 'entry-content' ); ?>>
				<?php if ( is_singular() ) : ?><h1><?php echo esc_html( get_the_title() ); ?></h1><?php else : ?><h2><a href="<?php echo esc_url( get_permalink() ); ?>"><?php echo esc_html( get_the_title() ); ?></a></h2><?php endif; ?>
				<?php if ( is_singular() ) { the_content(); wp_link_pages(); } else { the_excerpt(); } ?>
			</article>
		<?php endwhile; ?>
		<?php the_posts_pagination(); ?>
	<?php else : ?>
		<h1><?php esc_html_e( 'Contenido pendiente', 'mep-child' ); ?></h1>
		<p><?php esc_html_e( 'Todavía no hay contenido publicado para esta página.', 'mep-child' ); ?></p>
	<?php endif; ?>
</main>
<?php get_footer(); ?>

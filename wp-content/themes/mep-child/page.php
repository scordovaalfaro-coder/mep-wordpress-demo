<?php
defined( 'ABSPATH' ) || exit;
get_header();
?>
<main id="main-content" class="site-main">
	<?php while ( have_posts() ) : the_post(); ?>
		<?php
		// Elementor documents lay out their own containers; plain pages (privacy, mep-core seed placeholders) need the theme margins.
		$mep_is_elementor = did_action( 'elementor/loaded' ) && 'builder' === get_post_meta( get_the_ID(), '_elementor_edit_mode', true );
		?>
		<article id="post-<?php the_ID(); ?>" <?php post_class( $mep_is_elementor ? 'page-content' : 'page-content page-content--plain wrap' ); ?>>
			<?php if ( ! $mep_is_elementor ) : // Elementor pages carry their own h1 in the hero heading widget. ?>
				<h1><?php echo esc_html( get_the_title() ); ?></h1>
			<?php endif; ?>
			<?php the_content(); // Elementor renders native editable document content through this filter. ?>
			<?php wp_link_pages(); ?>
		</article>
	<?php endwhile; ?>
</main>
<?php get_footer(); ?>

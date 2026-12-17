<?php
/**
 * [mep_projects] view. mep-core (CONTRACTS.md §4.1) extracts $projects, $disciplines, $active_filter and $is_empty.
 * Each project: id, title, excerpt, description (HTML), discipline_slug, discipline_name, location, year,
 * image_id, image_url, image_alt, order, is_demo. No queries here.
 */
defined( 'ABSPATH' ) || exit;
$projects = isset( $projects ) && is_array( $projects ) ? $projects : array();
?>
<div class="mep-projects work-grid">
	<?php if ( ! $projects ) : ?>
		<p class="empty-state"><?php esc_html_e( 'Todavía no hay proyectos publicados.', 'mep-child' ); ?></p>
	<?php endif; ?>
	<?php foreach ( $projects as $project ) : ?>
		<?php
		if ( ! is_array( $project ) ) { continue; }
		$title       = isset( $project['title'] ) && is_scalar( $project['title'] ) ? (string) $project['title'] : '';
		$excerpt     = isset( $project['excerpt'] ) && is_scalar( $project['excerpt'] ) ? wp_strip_all_tags( (string) $project['excerpt'] ) : '';
		$description = isset( $project['description'] ) && is_scalar( $project['description'] ) ? trim( wp_strip_all_tags( (string) $project['description'] ) ) : '';
		$summary     = '' !== $excerpt ? $excerpt : wp_trim_words( $description, 28 );
		$image_id    = absint( isset( $project['image_id'] ) ? $project['image_id'] : 0 );
		$image       = isset( $project['image_url'] ) && is_string( $project['image_url'] ) ? esc_url_raw( $project['image_url'], array( 'https', 'http' ) ) : '';
		$image       = $image_id ? ( wp_get_attachment_image_url( $image_id, 'large' ) ?: $image ) : $image;
		$alt         = isset( $project['image_alt'] ) && is_scalar( $project['image_alt'] ) && '' !== trim( (string) $project['image_alt'] ) ? (string) $project['image_alt'] : $title;
		$discipline  = isset( $project['discipline_slug'] ) && is_string( $project['discipline_slug'] ) ? $project['discipline_slug'] : '';
		$place       = array_filter( array(
			isset( $project['location'] ) && is_scalar( $project['location'] ) ? trim( (string) $project['location'] ) : '',
			isset( $project['year'] ) && is_scalar( $project['year'] ) ? trim( (string) $project['year'] ) : '',
		) );
		$is_demo     = ! isset( $project['is_demo'] ) || (bool) $project['is_demo'];
		$payload     = wp_json_encode( array( 'title' => $title, 'description' => '' !== $description ? $description : $summary, 'image' => $image ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
		?>
		<article class="project-card reveal" data-discipline="<?php echo esc_attr( $discipline ); ?>">
			<div class="project-card__image">
				<?php if ( $image_id ) : ?>
					<?php echo wp_get_attachment_image( $image_id, 'large', false, array( 'loading' => 'lazy', 'alt' => $alt ) ); ?>
				<?php elseif ( $image ) : ?>
					<img src="<?php echo esc_url( $image ); ?>" alt="<?php echo esc_attr( $alt ); ?>" loading="lazy" decoding="async">
				<?php else : ?>
					<div class="project-card__placeholder" aria-hidden="true"><span>M/</span></div>
				<?php endif; ?>
			</div>
			<div class="project-card__body">
				<div class="project-card__meta"><span><?php echo esc_html( mep_child_discipline_label( $discipline ) ); ?></span><?php if ( $is_demo ) : ?><span><?php esc_html_e( 'Caso demo', 'mep-child' ); ?></span><?php endif; ?></div>
				<h3><?php echo esc_html( $title ); ?></h3>
				<p><?php echo esc_html( $summary ); ?></p>
				<?php if ( $place ) : ?><p class="project-card__place"><?php echo esc_html( implode( ' · ', $place ) ); ?></p><?php endif; ?>
				<button type="button" data-project-open="<?php echo esc_attr( $payload ); ?>" aria-haspopup="dialog" aria-label="<?php echo esc_attr( sprintf( __( 'Explorar caso: %s', 'mep-child' ), $title ) ); ?>"><?php esc_html_e( 'Explorar caso', 'mep-child' ); ?></button>
			</div>
		</article>
	<?php endforeach; ?>
</div>

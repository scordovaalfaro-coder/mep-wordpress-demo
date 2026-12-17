<?php
/**
 * [mep_utilities] view. mep-core (CONTRACTS.md §4.2) extracts $utilities, $disciplines, $active_discipline,
 * $search_query, $has_any_published and $has_results. The GET form works without JavaScript (the plugin
 * filters by `q` and `discipline`); app.js filters the same cards live when available.
 */
defined( 'ABSPATH' ) || exit;
$utilities         = isset( $utilities ) && is_array( $utilities ) ? $utilities : array();
$disciplines       = isset( $disciplines ) && is_array( $disciplines ) ? $disciplines : array();
$active_discipline = isset( $active_discipline ) && is_string( $active_discipline ) && isset( $disciplines[ $active_discipline ] ) ? $active_discipline : '';
$search_query      = isset( $search_query ) && is_string( $search_query ) ? $search_query : '';
$has_any_published = isset( $has_any_published ) ? (bool) $has_any_published : (bool) $utilities;
$search_id         = wp_unique_id( 'mep-utility-search-' );
$filter_id         = wp_unique_id( 'mep-utility-filter-' );
$reset_url         = remove_query_arg( array( 'q', 'discipline' ) );
?>
<div class="mep-utilities" data-utility-catalog>
	<?php if ( ! $has_any_published ) : ?>
		<div class="empty-state"><h3><?php esc_html_e( 'Todavía no hay utilitarios publicados', 'mep-child' ); ?></h3><p><?php esc_html_e( 'Los recursos aparecerán aquí en cuanto se publiquen desde el escritorio de WordPress.', 'mep-child' ); ?></p></div>
	<?php else : ?>
	<form class="catalog-search" method="get" action="<?php echo esc_url( $reset_url ); ?>" role="search">
		<div><label for="<?php echo esc_attr( $search_id ); ?>"><?php esc_html_e( 'Buscar por nombre o descripción', 'mep-child' ); ?></label><input id="<?php echo esc_attr( $search_id ); ?>" name="q" type="search" value="<?php echo esc_attr( $search_query ); ?>" data-utility-search placeholder="<?php esc_attr_e( 'Prueba: cargas, ductos, capas…', 'mep-child' ); ?>" maxlength="150" enterkeyhint="search"></div>
		<div><label for="<?php echo esc_attr( $filter_id ); ?>"><?php esc_html_e( 'Disciplina', 'mep-child' ); ?></label><select id="<?php echo esc_attr( $filter_id ); ?>" name="discipline" data-utility-filter><option value=""><?php esc_html_e( 'Todas las disciplinas', 'mep-child' ); ?></option><?php foreach ( array_keys( $disciplines ) as $slug ) : ?><option value="<?php echo esc_attr( $slug ); ?>"<?php selected( $active_discipline, $slug ); ?>><?php echo esc_html( mep_child_discipline_label( $slug ) ); ?></option><?php endforeach; ?></select></div>
		<noscript><button class="button button--quiet" type="submit"><?php esc_html_e( 'Filtrar', 'mep-child' ); ?></button></noscript>
	</form>
	<div class="catalog-summary"><span data-utility-count role="status" aria-live="polite"></span><span><?php esc_html_e( 'Descarga directa · Sin registro', 'mep-child' ); ?></span></div>
	<div class="utility-list">
		<?php foreach ( $utilities as $utility ) : ?>
			<?php
			if ( ! is_array( $utility ) ) { continue; }
			$title         = isset( $utility['title'] ) && is_scalar( $utility['title'] ) ? (string) $utility['title'] : '';
			$description   = isset( $utility['description'] ) && is_scalar( $utility['description'] ) ? wp_strip_all_tags( (string) $utility['description'] ) : '';
			$discipline    = isset( $utility['discipline_slug'] ) && is_string( $utility['discipline_slug'] ) ? $utility['discipline_slug'] : '';
			$version       = isset( $utility['version'] ) && is_scalar( $utility['version'] ) ? trim( (string) $utility['version'] ) : '';
			$version       = '' === $version ? __( 'Versión pendiente', 'mep-child' ) : ( preg_match( '/^v/i', $version ) ? $version : 'v' . $version );
			$compatibility = isset( $utility['compatibility'] ) && is_scalar( $utility['compatibility'] ) && '' !== trim( (string) $utility['compatibility'] ) ? (string) $utility['compatibility'] : __( 'Compatibilidad por confirmar', 'mep-child' );
			$youtube       = isset( $utility['youtube_id'] ) && is_string( $utility['youtube_id'] ) ? $utility['youtube_id'] : '';
			$video_pending = isset( $utility['video_status_msg'] ) && is_scalar( $utility['video_status_msg'] ) && '' !== (string) $utility['video_status_msg'] ? (string) $utility['video_status_msg'] : __( 'Demostración pendiente', 'mep-child' );
			$is_demo       = ! isset( $utility['is_demo'] ) || (bool) $utility['is_demo'];
			$download      = ! empty( $utility['has_valid_file'] ) && isset( $utility['download_url'] ) && is_string( $utility['download_url'] ) ? $utility['download_url'] : '';
			$extension     = isset( $utility['file_extension'] ) && is_string( $utility['file_extension'] ) ? strtoupper( $utility['file_extension'] ) : '';
			$size          = isset( $utility['file_size_bytes'] ) ? absint( $utility['file_size_bytes'] ) : 0;
			$file_label    = trim( $extension . ( $size ? ' · ' . size_format( $size ) : '' ) );
			?>
			<article class="utility-card" data-utility-card data-title="<?php echo esc_attr( $title ); ?>" data-description="<?php echo esc_attr( $description ); ?>" data-compatibility="<?php echo esc_attr( $compatibility ); ?>" data-discipline="<?php echo esc_attr( $discipline ); ?>">
				<div>
				<p class="utility-card__meta"><?php echo esc_html( mep_child_discipline_label( $discipline ) ); ?><?php if ( $is_demo ) : ?> <span class="demo-label">· <?php esc_html_e( 'DEMO', 'mep-child' ); ?></span><?php endif; ?></p>
				<h3><?php echo esc_html( $title ); ?></h3>
				<p><?php echo esc_html( ( $is_demo ? __( 'Paquete de muestra', 'mep-child' ) : __( 'Utilitario', 'mep-child' ) ) . ' · ' . $version ); ?></p>
				</div>
				<div>
				<p class="utility-description"><?php echo esc_html( $description ); ?></p>
				<p class="demo-note"><?php echo esc_html( $compatibility ); ?></p>
				<?php if ( $is_demo ) : ?><p class="demo-note"><?php esc_html_e( 'Archivo de muestra. No se declara probado en AutoCAD ni apto para cálculos.', 'mep-child' ); ?></p><?php endif; ?>
				</div>
				<div class="utility-actions">
				<?php if ( $download ) : ?><a class="button button--quiet" href="<?php echo esc_url( $download ); ?>" download><?php esc_html_e( 'Descargar', 'mep-child' ); ?><?php if ( $file_label ) : ?> <span class="file-label"><?php echo esc_html( $file_label ); ?></span><?php endif; ?></a><?php else : ?><button class="button button--quiet" type="button" disabled><?php esc_html_e( 'Archivo pendiente', 'mep-child' ); ?></button><?php endif; ?>
				<?php if ( preg_match( '/^[a-zA-Z0-9_-]{11}$/', $youtube ) ) : ?>
					<details class="utility-video"><summary><?php esc_html_e( 'Ver demostración', 'mep-child' ); ?></summary><iframe loading="lazy" src="<?php echo esc_url( 'https://www.youtube-nocookie.com/embed/' . $youtube ); ?>" title="<?php echo esc_attr( sprintf( __( 'Demostración de %s', 'mep-child' ), $title ) ); ?>" referrerpolicy="strict-origin-when-cross-origin" allow="encrypted-media; picture-in-picture" allowfullscreen></iframe></details>
				<?php else : ?><span class="video-pending"><?php echo esc_html( $video_pending ); ?></span><?php endif; ?>
				</div>
			</article>
		<?php endforeach; ?>
	</div>
	<div class="empty-state" data-utility-empty<?php echo $utilities ? ' hidden' : ''; ?>><h3><?php esc_html_e( 'No encontramos recursos', 'mep-child' ); ?></h3><p><?php esc_html_e( 'Prueba otra búsqueda o selecciona todas las disciplinas.', 'mep-child' ); ?></p><a class="button button--quiet" href="<?php echo esc_url( $reset_url ); ?>" data-filter-reset><?php esc_html_e( 'Limpiar filtros', 'mep-child' ); ?></a></div>
	<?php endif; ?>
</div>

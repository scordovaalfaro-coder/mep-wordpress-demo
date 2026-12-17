<?php
/**
 * Fallback semántico de diagnóstico para [mep_utilities].
 * La presentación visual definitiva se sirve desde wp-content/themes/mep-child/mep/utilities.php.
 *
 * @var array  $utilities
 * @var array  $disciplines
 * @var string $active_discipline
 * @var string $search_query
 * @var bool   $has_any_published
 * @var bool   $has_results
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<section class="mep-utilities" data-mep-component="utilities">
    <form class="mep-utilities__filter" method="get" role="search">
        <label for="mep-utility-search"><?php esc_html_e( 'Buscar rutina o especialidad:', 'mep-core' ); ?></label>
        <input type="search" id="mep-utility-search" name="q" value="<?php echo esc_attr( $search_query ); ?>" placeholder="<?php esc_attr_e( 'Ej. cargas, isométrico, HVAC...', 'mep-core' ); ?>" />
        <label for="mep-utility-discipline"><?php esc_html_e( 'Disciplina:', 'mep-core' ); ?></label>
        <select id="mep-utility-discipline" name="discipline">
            <option value=""><?php esc_html_e( 'Todas las disciplinas', 'mep-core' ); ?></option>
            <?php foreach ( $disciplines as $slug => $label ) : ?>
                <option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $active_discipline, $slug ); ?>><?php echo esc_html( $label ); ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit"><?php esc_html_e( 'Filtrar', 'mep-core' ); ?></button>
    </form>

    <?php if ( ! $has_any_published ) : ?>
        <p class="mep-utilities__empty"><?php esc_html_e( 'El catálogo de utilitarios aún no tiene publicaciones activas.', 'mep-core' ); ?></p>
    <?php elseif ( ! $has_results ) : ?>
        <p class="mep-utilities__no-results"><?php esc_html_e( 'No se encontraron utilitarios que coincidan con tu búsqueda o filtro.', 'mep-core' ); ?></p>
    <?php else : ?>
        <div class="mep-utilities__list">
            <?php foreach ( $utilities as $item ) : ?>
                <article class="mep-utility-card" data-utility-id="<?php echo esc_attr( (string) $item['id'] ); ?>" data-discipline="<?php echo esc_attr( $item['discipline_slug'] ); ?>">
                    <header>
                        <span class="mep-utility-card__discipline"><?php echo esc_html( $item['discipline_name'] ); ?></span>
                        <span class="mep-utility-card__version"><?php echo esc_html( $item['version'] ); ?></span>
                        <?php if ( ! empty( $item['is_demo'] ) ) : ?>
                            <span class="mep-badge-demo"><?php esc_html_e( 'Paquete Demo Inofensivo', 'mep-core' ); ?></span>
                        <?php endif; ?>
                        <h3 class="mep-utility-card__title"><?php echo esc_html( $item['title'] ); ?></h3>
                    </header>
                    <p class="mep-utility-card__description"><?php echo esc_html( $item['description'] ); ?></p>
                    <p class="mep-utility-card__compatibility"><strong><?php esc_html_e( 'Compatibilidad declarada:', 'mep-core' ); ?></strong> <?php echo esc_html( $item['compatibility'] ); ?></p>

                    <div class="mep-utility-card__video" data-video-status="<?php echo esc_attr( $item['video_status'] ); ?>">
                        <?php if ( ! empty( $item['youtube_embed'] ) ) : ?>
                            <iframe src="<?php echo esc_url( $item['youtube_embed'] ); ?>" title="<?php echo esc_attr( $item['title'] ); ?>" loading="lazy" allowfullscreen></iframe>
                        <?php else : ?>
                            <p class="mep-utility-card__video-pending"><?php echo esc_html( $item['video_status_msg'] ); ?></p>
                        <?php endif; ?>
                    </div>

                    <footer class="mep-utility-card__actions">
                        <?php if ( ! empty( $item['has_valid_file'] ) ) : ?>
                            <a class="mep-utility-card__download" href="<?php echo esc_url( $item['download_url'] ); ?>" download>
                                <?php esc_html_e( 'Descargar paquete demo', 'mep-core' ); ?> (<?php echo esc_html( strtoupper( (string) $item['file_extension'] ) ); ?>)
                            </a>
                        <?php else : ?>
                            <span class="mep-utility-card__file-missing" aria-disabled="true"><?php esc_html_e( 'Archivo no disponible temporalmente', 'mep-core' ); ?></span>
                        <?php endif; ?>
                    </footer>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

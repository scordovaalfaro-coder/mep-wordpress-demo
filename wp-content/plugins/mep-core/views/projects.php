<?php
/**
 * Fallback semántico de diagnóstico para [mep_projects].
 * La presentación visual definitiva se sirve desde wp-content/themes/mep-child/mep/projects.php.
 *
 * @var array  $projects
 * @var array  $disciplines
 * @var string $active_filter
 * @var bool   $is_empty
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<section class="mep-projects" data-mep-component="projects">
    <?php if ( $is_empty ) : ?>
        <p class="mep-projects__empty"><?php esc_html_e( 'No hay proyectos publicados en este momento.', 'mep-core' ); ?></p>
    <?php else : ?>
        <div class="mep-projects__grid">
            <?php foreach ( $projects as $project ) : ?>
                <article class="mep-project-card" data-project-id="<?php echo esc_attr( (string) $project['id'] ); ?>" data-discipline="<?php echo esc_attr( $project['discipline_slug'] ); ?>">
                    <?php if ( ! empty( $project['is_demo'] ) ) : ?>
                        <span class="mep-badge-demo"><?php esc_html_e( 'Proyecto Demo', 'mep-core' ); ?></span>
                    <?php endif; ?>
                    <?php if ( ! empty( $project['image_url'] ) ) : ?>
                        <img src="<?php echo esc_url( $project['image_url'] ); ?>" alt="<?php echo esc_attr( $project['image_alt'] ); ?>" loading="lazy" />
                    <?php endif; ?>
                    <header>
                        <span class="mep-project-card__discipline"><?php echo esc_html( $project['discipline_name'] ); ?></span>
                        <h3 class="mep-project-card__title"><?php echo esc_html( $project['title'] ); ?></h3>
                    </header>
                    <p class="mep-project-card__excerpt"><?php echo esc_html( $project['excerpt'] ); ?></p>
                    <?php if ( ! empty( $project['location'] ) || ! empty( $project['year'] ) ) : ?>
                        <footer class="mep-project-card__meta">
                            <?php if ( ! empty( $project['location'] ) ) : ?>
                                <span><?php echo esc_html( $project['location'] ); ?></span>
                            <?php endif; ?>
                            <?php if ( ! empty( $project['year'] ) ) : ?>
                                <span><?php echo esc_html( $project['year'] ); ?></span>
                            <?php endif; ?>
                        </footer>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

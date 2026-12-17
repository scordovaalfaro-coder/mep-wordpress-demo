<?php
/**
 * Registro de tipos de contenido (mep_project, mep_utility), taxonomía (mep_discipline)
 * y metaboxes administrativos nativos para edición 100% mediante clics sin código.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class MEP_Content {

    /**
     * Slugs estables definidos en MEP-01 Requisitos y contratos compartidos.
     */
    public const DISCIPLINES = array(
        'iiee'        => 'Instalaciones Eléctricas (IIEE)',
        'iiss'        => 'Instalaciones Sanitarias (IISS)',
        'iimm'        => 'Instalaciones Mecánicas (IIMM)',
        'estructuras' => 'Estructuras',
    );

    public static function init(): void {
        add_action( 'init', array( __CLASS__, 'register_all' ) );
        add_action( 'add_meta_boxes', array( __CLASS__, 'register_meta_boxes' ) );
        add_action( 'save_post_mep_project', array( __CLASS__, 'save_project_meta' ), 10, 2 );
        add_action( 'save_post_mep_utility', array( __CLASS__, 'save_utility_meta' ), 10, 2 );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_media' ) );
        add_filter( 'upload_mimes', array( __CLASS__, 'restrict_allowed_upload_mimes' ) );
        add_filter( 'wp_check_filetype_and_ext', array( __CLASS__, 'verify_lsp_filetype' ), 10, 4 );
    }

    public static function register_all(): void {
        register_taxonomy(
            'mep_discipline',
            array( 'mep_project', 'mep_utility' ),
            array(
                'labels'            => array(
                    'name'          => __( 'Disciplinas MEP', 'mep-core' ),
                    'singular_name' => __( 'Disciplina MEP', 'mep-core' ),
                    'menu_name'     => __( 'Disciplinas', 'mep-core' ),
                ),
                'public'            => false,
                'show_ui'           => true,
                'show_admin_column' => true,
                'hierarchical'      => true,
                'show_in_rest'      => false,
                'rewrite'           => false,
            )
        );

        register_post_type(
            'mep_project',
            array(
                'labels'              => array(
                    'name'               => __( 'Proyectos MEP', 'mep-core' ),
                    'singular_name'      => __( 'Proyecto MEP', 'mep-core' ),
                    'add_new'            => __( 'Añadir Proyecto', 'mep-core' ),
                    'add_new_item'       => __( 'Añadir Nuevo Proyecto MEP', 'mep-core' ),
                    'edit_item'          => __( 'Editar Proyecto MEP', 'mep-core' ),
                    'not_found'          => __( 'No hay proyectos registrados.', 'mep-core' ),
                ),
                'public'              => false,
                'show_ui'             => true,
                'show_in_menu'        => true,
                'menu_icon'           => 'dashicons-building',
                'supports'            => array( 'title', 'editor', 'excerpt', 'thumbnail', 'page-attributes' ),
                'taxonomies'          => array( 'mep_discipline' ),
                'capability_type'     => 'post',
                'map_meta_cap'        => true,
                'exclude_from_search' => true,
                'publicly_queryable'  => false,
                'show_in_rest'        => false,
            )
        );

        register_post_type(
            'mep_utility',
            array(
                'labels'              => array(
                    'name'               => __( 'Utilitarios AutoLISP', 'mep-core' ),
                    'singular_name'      => __( 'Utilitario AutoLISP', 'mep-core' ),
                    'add_new'            => __( 'Añadir Utilitario', 'mep-core' ),
                    'add_new_item'       => __( 'Añadir Nuevo Utilitario', 'mep-core' ),
                    'edit_item'          => __( 'Editar Utilitario', 'mep-core' ),
                    'not_found'          => __( 'No hay utilitarios registrados.', 'mep-core' ),
                ),
                'public'              => false,
                'show_ui'             => true,
                'show_in_menu'        => true,
                'menu_icon'           => 'dashicons-download',
                'supports'            => array( 'title', 'editor', 'excerpt', 'page-attributes' ),
                'taxonomies'          => array( 'mep_discipline' ),
                'capability_type'     => 'post',
                'map_meta_cap'        => true,
                'exclude_from_search' => true,
                'publicly_queryable'  => false,
                'show_in_rest'        => false,
            )
        );

        self::ensure_default_disciplines();
    }

    public static function ensure_default_disciplines(): void {
        foreach ( self::DISCIPLINES as $slug => $label ) {
            if ( ! term_exists( $slug, 'mep_discipline' ) ) {
                wp_insert_term( $label, 'mep_discipline', array( 'slug' => $slug ) );
            }
        }
    }

    public static function enqueue_admin_media( string $hook ): void {
        if ( in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
            wp_enqueue_media();
        }
    }

    public static function register_meta_boxes(): void {
        add_meta_box(
            'mep_project_details',
            __( 'Datos Técnicos del Proyecto MEP', 'mep-core' ),
            array( __CLASS__, 'render_project_meta_box' ),
            'mep_project',
            'normal',
            'high'
        );

        add_meta_box(
            'mep_utility_details',
            __( 'Ficha Técnica y Archivo del Utilitario', 'mep-core' ),
            array( __CLASS__, 'render_utility_meta_box' ),
            'mep_utility',
            'normal',
            'high'
        );
    }

    public static function render_project_meta_box( WP_Post $post ): void {
        wp_nonce_field( 'mep_save_project_meta', 'mep_project_nonce' );
        $location = (string) get_post_meta( $post->ID, '_mep_location', true );
        $year     = (string) get_post_meta( $post->ID, '_mep_year', true );
        $is_demo  = get_post_meta( $post->ID, '_mep_is_demo', true );
        if ( '' === $is_demo ) {
            $is_demo = '1';
        }
        ?>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="mep_location"><?php esc_html_e( 'Ubicación (opcional)', 'mep-core' ); ?></label></th>
                <td>
                    <input type="text" id="mep_location" name="mep_location" value="<?php echo esc_attr( $location ); ?>" class="regular-text" placeholder="Ej. Lima, Perú (Demo)" />
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="mep_year"><?php esc_html_e( 'Año de referencia (opcional)', 'mep-core' ); ?></label></th>
                <td>
                    <input type="text" id="mep_year" name="mep_year" value="<?php echo esc_attr( $year ); ?>" class="small-text" maxlength="12" placeholder="2025" />
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e( 'Marca de demostración', 'mep-core' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox" name="mep_is_demo" value="1" <?php checked( '1', (string) $is_demo ); ?> />
                        <?php esc_html_e( 'Identificar este registro como contenido de demostración (is_demo). Desmarcar únicamente cuando sea un proyecto real del cliente.', 'mep-core' ); ?>
                    </label>
                </td>
            </tr>
        </table>
        <?php
    }

    public static function save_project_meta( int $post_id, WP_Post $post ): void {
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }
        if ( ! isset( $_POST['mep_project_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mep_project_nonce'] ) ), 'mep_save_project_meta' ) ) {
            return;
        }
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        $location = isset( $_POST['mep_location'] ) ? sanitize_text_field( wp_unslash( $_POST['mep_location'] ) ) : '';
        $year     = isset( $_POST['mep_year'] ) ? sanitize_text_field( wp_unslash( $_POST['mep_year'] ) ) : '';
        $is_demo  = isset( $_POST['mep_is_demo'] ) ? '1' : '0';

        update_post_meta( $post_id, '_mep_location', mb_substr( $location, 0, 120 ) );
        update_post_meta( $post_id, '_mep_year', mb_substr( $year, 0, 12 ) );
        update_post_meta( $post_id, '_mep_is_demo', $is_demo );
    }

    public static function render_utility_meta_box( WP_Post $post ): void {
        wp_nonce_field( 'mep_save_utility_meta', 'mep_utility_nonce' );
        $version       = (string) get_post_meta( $post->ID, '_mep_version', true );
        $compatibility = (string) get_post_meta( $post->ID, '_mep_compatibility', true );
        $attachment_id = (int) get_post_meta( $post->ID, '_mep_attachment_id', true );
        $youtube_id    = (string) get_post_meta( $post->ID, '_mep_youtube_id', true );
        $is_demo       = get_post_meta( $post->ID, '_mep_is_demo', true );
        if ( '' === $is_demo ) {
            $is_demo = '1';
        }
        $attached_file = $attachment_id > 0 ? basename( (string) get_attached_file( $attachment_id ) ) : '';
        ?>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="mep_version"><?php esc_html_e( 'Versión del paquete', 'mep-core' ); ?></label></th>
                <td>
                    <input type="text" id="mep_version" name="mep_version" value="<?php echo esc_attr( $version ); ?>" class="regular-text" placeholder="Ej. v1.0-demo" />
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="mep_compatibility"><?php esc_html_e( 'Compatibilidad declarada', 'mep-core' ); ?></label></th>
                <td>
                    <input type="text" id="mep_compatibility" name="mep_compatibility" value="<?php echo esc_attr( $compatibility ); ?>" class="regular-text" placeholder="Ej. AutoCAD 2021-2026 (Paquete Demo Inofensivo)" />
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="mep_attachment_id"><?php esc_html_e( 'Archivo descargable (Biblioteca de Medios)', 'mep-core' ); ?></label></th>
                <td>
                    <input type="number" id="mep_attachment_id" name="mep_attachment_id" value="<?php echo esc_attr( (string) $attachment_id ); ?>" class="small-text" min="0" />
                    <button type="button" class="button" id="mep_select_attachment_btn"><?php esc_html_e( 'Elegir archivo en Medios', 'mep-core' ); ?></button>
                    <span id="mep_attachment_label" style="margin-left:8px;font-weight:600;">
                        <?php echo $attached_file ? esc_html( $attached_file ) : esc_html__( 'Ningún archivo seleccionado', 'mep-core' ); ?>
                    </span>
                    <p class="description"><?php esc_html_e( 'Formatos permitidos: .zip, .txt (y .lsp solo para administradores). La descarga pública se sirve por ID numérico vía GET /wp-json/mep/v1/download/{id}.', 'mep-core' ); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="mep_youtube_id"><?php esc_html_e( 'ID de video de YouTube (opcional)', 'mep-core' ); ?></label></th>
                <td>
                    <input type="text" id="mep_youtube_id" name="mep_youtube_id" value="<?php echo esc_attr( $youtube_id ); ?>" class="regular-text" maxlength="20" placeholder="Dejar vacío si aún no hay video (mostrará Demostración pendiente)" />
                    <p class="description"><?php esc_html_e( 'Solo el identificador de 11 caracteres (ej. dQw4w9WgXcQ). Si se deja vacío o no es válido, se mostrará el estado «Demostración pendiente».', 'mep-core' ); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e( 'Marca de demostración', 'mep-core' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox" name="mep_is_demo" value="1" <?php checked( '1', (string) $is_demo ); ?> />
                        <?php esc_html_e( 'Identificar como paquete de demostración inofensivo (is_demo).', 'mep-core' ); ?>
                    </label>
                </td>
            </tr>
        </table>
        <script>
        jQuery(function($){
            var frame;
            $('#mep_select_attachment_btn').on('click', function(e){
                e.preventDefault();
                if (frame) { frame.open(); return; }
                frame = wp.media({
                    title: 'Seleccionar paquete para el utilitario',
                    button: { text: 'Usar este archivo' },
                    multiple: false
                });
                frame.on('select', function(){
                    var attachment = frame.state().get('selection').first().toJSON();
                    $('#mep_attachment_id').val(attachment.id);
                    $('#mep_attachment_label').text(attachment.filename || ('ID #' + attachment.id));
                });
                frame.open();
            });
        });
        </script>
        <?php
    }

    public static function save_utility_meta( int $post_id, WP_Post $post ): void {
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }
        if ( ! isset( $_POST['mep_utility_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mep_utility_nonce'] ) ), 'mep_save_utility_meta' ) ) {
            return;
        }
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        $version       = isset( $_POST['mep_version'] ) ? sanitize_text_field( wp_unslash( $_POST['mep_version'] ) ) : '';
        $compatibility = isset( $_POST['mep_compatibility'] ) ? sanitize_text_field( wp_unslash( $_POST['mep_compatibility'] ) ) : '';
        $attachment_id = isset( $_POST['mep_attachment_id'] ) ? absint( $_POST['mep_attachment_id'] ) : 0;
        $raw_yt        = isset( $_POST['mep_youtube_id'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['mep_youtube_id'] ) ) ) : '';
        $youtube_id    = self::sanitize_youtube_id( $raw_yt );
        $is_demo       = isset( $_POST['mep_is_demo'] ) ? '1' : '0';

        update_post_meta( $post_id, '_mep_version', mb_substr( $version, 0, 40 ) );
        update_post_meta( $post_id, '_mep_compatibility', mb_substr( $compatibility, 0, 160 ) );
        update_post_meta( $post_id, '_mep_attachment_id', $attachment_id );
        update_post_meta( $post_id, '_mep_youtube_id', $youtube_id );
        update_post_meta( $post_id, '_mep_is_demo', $is_demo );
    }

    /**
     * Valida que el ID de YouTube tenga exactamente 11 caracteres alfanuméricos válidos.
     * Si se pasa una URL de YouTube, extrae el ID si es válido; de lo contrario devuelve cadena vacía.
     */
    public static function sanitize_youtube_id( string $input ): string {
        $input = trim( $input );
        if ( '' === $input ) {
            return '';
        }
        if ( preg_match( '/^[A-Za-z0-9_-]{11}$/', $input ) ) {
            return $input;
        }
        if ( preg_match( '/(?:v=|youtu\.be\/|embed\/)([A-Za-z0-9_-]{11})/', $input, $matches ) ) {
            return $matches[1];
        }
        return '';
    }

    /**
     * Permite archivos .lsp únicamente a administradores con manage_options; nunca abre subidas sin filtro.
     */
    public static function restrict_allowed_upload_mimes( array $mimes ): array {
        if ( current_user_can( 'manage_options' ) ) {
            $mimes['zip'] = 'application/zip';
            $mimes['txt'] = 'text/plain';
            $mimes['lsp'] = 'text/plain';
        }
        return $mimes;
    }

    public static function verify_lsp_filetype( array $data, string $file, string $filename, ?array $mimes ): array {
        if ( ! current_user_can( 'manage_options' ) ) {
            return $data;
        }
        $ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
        if ( 'lsp' === $ext && is_readable( $file ) ) {
            $sample = (string) file_get_contents( $file, false, null, 0, 512 );
            if ( ! str_contains( $sample, '<?php' ) && ! str_contains( $sample, " " ) ) {
                $data['ext']  = 'lsp';
                $data['type'] = 'text/plain';
            }
        }
        return $data;
    }

    /**
     * Devuelve la disciplina principal asignada a un post (slug y nombre).
     */
    public static function get_post_discipline( int $post_id ): array {
        $terms = get_the_terms( $post_id, 'mep_discipline' );
        if ( is_array( $terms ) && ! empty( $terms ) ) {
            $term = reset( $terms );
            return array(
                'slug' => (string) $term->slug,
                'name' => (string) $term->name,
            );
        }
        return array(
            'slug' => 'general',
            'name' => __( 'General MEP', 'mep-core' ),
        );
    }

    /**
     * Obtiene los proyectos publicados y ordenados para el shortcode [mep_projects].
     */
    public static function get_published_projects( string $discipline = '', int $limit = 12 ): array {
        $args = array(
            'post_type'      => 'mep_project',
            'post_status'    => 'publish',
            'posts_per_page' => max( 1, min( 50, $limit ) ),
            'orderby'        => array(
                'menu_order' => 'ASC',
                'date'       => 'DESC',
            ),
        );

        if ( '' !== $discipline && array_key_exists( $discipline, self::DISCIPLINES ) ) {
            $args['tax_query'] = array(
                array(
                    'taxonomy' => 'mep_discipline',
                    'field'    => 'slug',
                    'terms'    => $discipline,
                ),
            );
        }

        $query = new WP_Query( $args );
        $items = array();

        foreach ( $query->posts as $post ) {
            $disc     = self::get_post_discipline( $post->ID );
            $thumb_id = (int) get_post_thumbnail_id( $post->ID );
            $img_url  = $thumb_id > 0 ? (string) wp_get_attachment_image_url( $thumb_id, 'large' ) : '';
            $img_alt  = $thumb_id > 0 ? (string) get_post_meta( $thumb_id, '_wp_attachment_image_alt', true ) : '';

            $items[] = array(
                'id'              => (int) $post->ID,
                'title'           => (string) get_the_title( $post ),
                'excerpt'         => (string) ( has_excerpt( $post ) ? get_the_excerpt( $post ) : wp_trim_words( wp_strip_all_tags( $post->post_content ), 28 ) ),
                'description'     => (string) apply_filters( 'the_content', $post->post_content ),
                'discipline_slug' => $disc['slug'],
                'discipline_name' => $disc['name'],
                'location'        => (string) get_post_meta( $post->ID, '_mep_location', true ),
                'year'            => (string) get_post_meta( $post->ID, '_mep_year', true ),
                'image_id'        => $thumb_id,
                'image_url'       => $img_url,
                'image_alt'       => '' !== $img_alt ? $img_alt : (string) get_the_title( $post ),
                'order'           => (int) $post->menu_order,
                'is_demo'         => '1' === (string) get_post_meta( $post->ID, '_mep_is_demo', true ),
            );
        }

        return $items;
    }

    /**
     * Obtiene los utilitarios publicados con filtro de texto y disciplina para [mep_utilities].
     */
    public static function get_published_utilities( string $search = '', string $discipline = '', int $limit = 20 ): array {
        $args = array(
            'post_type'      => 'mep_utility',
            'post_status'    => 'publish',
            'posts_per_page' => max( 1, min( 50, $limit ) ),
            'orderby'        => array(
                'menu_order' => 'ASC',
                'date'       => 'DESC',
            ),
        );

        if ( '' !== $discipline && array_key_exists( $discipline, self::DISCIPLINES ) ) {
            $args['tax_query'] = array(
                array(
                    'taxonomy' => 'mep_discipline',
                    'field'    => 'slug',
                    'terms'    => $discipline,
                ),
            );
        }

        $query  = new WP_Query( $args );
        $items  = array();
        $needle = mb_strtolower( trim( $search ) );

        foreach ( $query->posts as $post ) {
            $title         = (string) get_the_title( $post );
            $description   = (string) ( has_excerpt( $post ) ? get_the_excerpt( $post ) : wp_strip_all_tags( $post->post_content ) );
            $disc          = self::get_post_discipline( $post->ID );
            $version       = (string) get_post_meta( $post->ID, '_mep_version', true );
            $compatibility = (string) get_post_meta( $post->ID, '_mep_compatibility', true );

            if ( '' !== $needle ) {
                $haystack = mb_strtolower( $title . ' ' . $description . ' ' . $disc['name'] . ' ' . $compatibility );
                if ( ! str_contains( $haystack, $needle ) ) {
                    continue;
                }
            }

            $attachment_id = (int) get_post_meta( $post->ID, '_mep_attachment_id', true );
            $file_Check    = self::resolve_utility_download_file( $post->ID );
            $raw_yt        = (string) get_post_meta( $post->ID, '_mep_youtube_id', true );
            $youtube_id    = self::sanitize_youtube_id( $raw_yt );

            $items[] = array(
                'id'               => (int) $post->ID,
                'title'            => $title,
                'description'      => $description,
                'discipline_slug'  => $disc['slug'],
                'discipline_name'  => $disc['name'],
                'version'          => '' !== $version ? $version : 'v1.0-demo',
                'compatibility'    => '' !== $compatibility ? $compatibility : 'AutoCAD (Paquete Demo)',
                'attachment_id'    => $attachment_id,
                'has_valid_file'   => $file_Check['ok'],
                'file_extension'   => $file_Check['extension'] ?? '',
                'file_size_bytes'  => $file_Check['size'] ?? 0,
                'download_url'     => rest_url( 'mep/v1/download/' . (int) $post->ID ),
                'youtube_id'       => '' !== $youtube_id ? $youtube_id : null,
                'youtube_embed'    => '' !== $youtube_id ? 'https://www.youtube-nocookie.com/embed/' . rawurlencode( $youtube_id ) : null,
                'video_status'     => '' !== $youtube_id ? 'available' : 'pending',
                'video_status_msg' => '' !== $youtube_id ? '' : __( 'Demostración pendiente', 'mep-core' ),
                'order'            => (int) $post->menu_order,
                'is_demo'          => '1' === (string) get_post_meta( $post->ID, '_mep_is_demo', true ),
            );
        }

        return $items;
    }

    /**
     * Valida de forma segura el archivo físico asociado a un utilitario publicado.
     * Solo acepta archivos reales dentro de wp-content/uploads o assets/demo-packages del plugin,
     * con extensión autorizada (zip, txt, lsp) y tamaño <= 10 MB.
     */
    public static function resolve_utility_download_file( int $utility_id ): array {
        if ( $utility_id <= 0 ) {
            return array( 'ok' => false, 'code' => 'invalid_id', 'status' => 400 );
        }

        $post = get_post( $utility_id );
        if ( ! $post || 'mep_utility' !== $post->post_type || 'publish' !== $post->post_status ) {
            return array( 'ok' => false, 'code' => 'utility_not_found', 'status' => 404 );
        }

        $attachment_id = (int) get_post_meta( $utility_id, '_mep_attachment_id', true );
        $candidate     = '';

        if ( $attachment_id > 0 ) {
            $att_post = get_post( $attachment_id );
            if ( $att_post && 'attachment' === $att_post->post_type ) {
                $candidate = (string) get_attached_file( $attachment_id );
            }
        }

        // Respaldo controlado para paquetes demo preempaquetados si el attachment usa ruta demo
        if ( '' === $candidate ) {
            $demo_file = (string) get_post_meta( $utility_id, '_mep_demo_package_file', true );
            if ( '' !== $demo_file && preg_match( '/^[a-zA-Z0-9._-]+\.(zip|txt)$/', $demo_file ) ) {
                $candidate = MEP_CORE_PATH . 'assets/demo-packages/' . $demo_file;
            }
        }

        if ( '' === $candidate || ! is_file( $candidate ) || ! is_readable( $candidate ) ) {
            return array( 'ok' => false, 'code' => 'file_unavailable', 'status' => 404 );
        }

        $real_file   = realpath( $candidate );
        $uploads_dir = wp_upload_dir();
        $real_upload = ! empty( $uploads_dir['basedir'] ) ? realpath( $uploads_dir['basedir'] ) : false;
        $real_demo   = realpath( MEP_CORE_PATH . 'assets/demo-packages' );

        if ( false === $real_file ) {
            return array( 'ok' => false, 'code' => 'file_unavailable', 'status' => 404 );
        }

        $in_uploads = $real_upload && str_starts_with( $real_file, $real_upload . DIRECTORY_SEPARATOR );
        $in_demo    = $real_demo && str_starts_with( $real_file, $real_demo . DIRECTORY_SEPARATOR );

        if ( ! $in_uploads && ! $in_demo ) {
            return array( 'ok' => false, 'code' => 'forbidden_path', 'status' => 403 );
        }

        $ext = strtolower( pathinfo( $real_file, PATHINFO_EXTENSION ) );
        if ( ! in_array( $ext, array( 'zip', 'txt', 'lsp' ), true ) ) {
            return array( 'ok' => false, 'code' => 'invalid_file_type', 'status' => 403 );
        }

        $size = (int) filesize( $real_file );
        if ( $size <= 0 || $size > 10 * 1024 * 1024 ) {
            return array( 'ok' => false, 'code' => 'invalid_file_size', 'status' => 403 );
        }

        return array(
            'ok'        => true,
            'path'      => $real_file,
            'filename'  => sanitize_file_name( basename( $real_file ) ),
            'extension' => $ext,
            'size'      => $size,
        );
    }
}

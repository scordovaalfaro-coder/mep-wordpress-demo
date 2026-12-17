<?php
/**
 * Sembrado (seed) idempotente de disciplinas, 6 proyectos demo, 5 utilitarios demo
 * con archivos inofensivos en la biblioteca de medios y páginas base (Inicio / Utilitarios).
 * Nunca borra ni sobrescribe ediciones realizadas por el usuario.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class MEP_Seed {

    public static function run(): array {
        MEP_DB::install();
        MEP_Settings::ensure_defaults();
        MEP_Content::register_all();

        $summary = array(
            'disciplines_ensured' => count( MEP_Content::DISCIPLINES ),
            'projects_created'    => 0,
            'projects_skipped'    => 0,
            'utilities_created'   => 0,
            'utilities_skipped'   => 0,
            'pages_created'       => 0,
            'pages_skipped'       => 0,
        );

        foreach ( self::demo_projects_data() as $index => $proj ) {
            $existing = self::find_post_by_demo_slug( 'mep_project', $proj['slug'] );
            if ( $existing > 0 ) {
                $summary['projects_skipped']++;
                continue;
            }

            $post_id = wp_insert_post(
                array(
                    'post_type'    => 'mep_project',
                    'post_status'  => 'publish',
                    'post_title'   => $proj['title'],
                    'post_excerpt' => $proj['excerpt'],
                    'post_content' => $proj['content'],
                    'menu_order'   => $index + 1,
                )
            );

            if ( $post_id && ! is_wp_error( $post_id ) ) {
                wp_set_object_terms( $post_id, array( $proj['discipline'] ), 'mep_discipline', false );
                update_post_meta( $post_id, '_mep_demo_slug', $proj['slug'] );
                update_post_meta( $post_id, '_mep_location', $proj['location'] );
                update_post_meta( $post_id, '_mep_year', $proj['year'] );
                update_post_meta( $post_id, '_mep_is_demo', '1' );
                $summary['projects_created']++;
            }
        }

        foreach ( self::demo_utilities_data() as $index => $util ) {
            $existing = self::find_post_by_demo_slug( 'mep_utility', $util['slug'] );
            if ( $existing > 0 ) {
                $summary['utilities_skipped']++;
                continue;
            }

            $attachment_id = self::ensure_demo_package_attachment( $util['package_file'], $util['title'] );

            $post_id = wp_insert_post(
                array(
                    'post_type'    => 'mep_utility',
                    'post_status'  => 'publish',
                    'post_title'   => $util['title'],
                    'post_excerpt' => $util['description'],
                    'post_content' => $util['description'],
                    'menu_order'   => $index + 1,
                )
            );

            if ( $post_id && ! is_wp_error( $post_id ) ) {
                wp_set_object_terms( $post_id, array( $util['discipline'] ), 'mep_discipline', false );
                update_post_meta( $post_id, '_mep_demo_slug', $util['slug'] );
                update_post_meta( $post_id, '_mep_version', $util['version'] );
                update_post_meta( $post_id, '_mep_compatibility', $util['compatibility'] );
                update_post_meta( $post_id, '_mep_attachment_id', $attachment_id );
                update_post_meta( $post_id, '_mep_demo_package_file', $util['package_file'] );
                update_post_meta( $post_id, '_mep_youtube_id', $util['youtube_id'] );
                update_post_meta( $post_id, '_mep_is_demo', '1' );
                $summary['utilities_created']++;
            }
        }

        // Páginas base Inicio (One-Page) y Utilitarios (/utilitarios)
        $pages = array(
            array(
                'slug'    => 'inicio',
                'title'   => 'Inicio · Consultora MEP (Demo)',
                'content' => '[mep_projects][mep_contact_form][mep_newsletter_form][mep_contact_links]',
                'is_home' => true,
            ),
            array(
                'slug'    => 'utilitarios',
                'title'   => 'Catálogo de Utilitarios AutoLISP (Demo)',
                'content' => '[mep_utilities]',
                'is_home' => false,
            ),
        );

        foreach ( $pages as $p ) {
            $existing_page = get_page_by_path( $p['slug'], OBJECT, 'page' );
            if ( $existing_page ) {
                $summary['pages_skipped']++;
                continue;
            }
            $page_id = wp_insert_post(
                array(
                    'post_type'    => 'page',
                    'post_status'  => 'publish',
                    'post_name'    => $p['slug'],
                    'post_title'   => $p['title'],
                    'post_content' => $p['content'],
                )
            );
            if ( $page_id && ! is_wp_error( $page_id ) ) {
                $summary['pages_created']++;
                if ( $p['is_home'] && 'page' !== get_option( 'show_on_front' ) ) {
                    update_option( 'show_on_front', 'page' );
                    update_option( 'page_on_front', (int) $page_id );
                }
            }
        }

        return $summary;
    }

    private static function find_post_by_demo_slug( string $post_type, string $demo_slug ): int {
        $q = new WP_Query(
            array(
                'post_type'      => $post_type,
                'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
                'posts_per_page' => 1,
                'fields'         => 'ids',
                'meta_query'     => array(
                    array(
                        'key'   => '_mep_demo_slug',
                        'value' => $demo_slug,
                    ),
                ),
            )
        );
        return ! empty( $q->posts ) ? (int) $q->posts[0] : 0;
    }

    /**
     * Copia el paquete demo inofensivo a wp-content/uploads y lo registra como attachment si no existe.
     */
    private static function ensure_demo_package_attachment( string $filename, string $title ): int {
        $existing = self::find_post_by_demo_slug( 'attachment', 'pkg_' . $filename );
        if ( $existing > 0 ) {
            return $existing;
        }

        $source = MEP_CORE_PATH . 'assets/demo-packages/' . $filename;
        if ( ! is_file( $source ) ) {
            return 0;
        }

        $uploads = wp_upload_dir();
        if ( ! empty( $uploads['error'] ) || empty( $uploads['path'] ) ) {
            return 0;
        }

        $dest = trailingslashit( $uploads['path'] ) . $filename;
        if ( ! is_file( $dest ) ) {
            copy( $source, $dest );
        }

        $ext  = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
        $mime = 'zip' === $ext ? 'application/zip' : 'text/plain';

        $att_id = wp_insert_attachment(
            array(
                'guid'           => trailingslashit( $uploads['url'] ) . $filename,
                'post_mime_type' => $mime,
                'post_title'     => $title . ' (Archivo Demo Inofensivo)',
                'post_content'   => '',
                'post_status'    => 'inherit',
            ),
            $dest
        );

        if ( $att_id && ! is_wp_error( $att_id ) ) {
            update_post_meta( (int) $att_id, '_mep_demo_slug', 'pkg_' . $filename );
            return (int) $att_id;
        }
        return 0;
    }

    public static function demo_projects_data(): array {
        return array(
            array(
                'slug'       => 'demo-proj-iiee-1',
                'title'      => 'Subestación y Distribución en Media/Baja Tensión · Planta Industrial (Demo)',
                'discipline' => 'iiee',
                'location'   => 'Lima, Perú (Referencia Demo)',
                'year'       => '2025',
                'excerpt'    => 'Registro de demostración para expediente técnico de tableros generales, mallas de tierra y respaldo de emergencia.',
                'content'    => 'Proyecto ficticio de demostración para validar la galería filtrable de Instalaciones Eléctricas (IIEE). Reemplazar desde el panel de WordPress por planos y memorias reales.',
            ),
            array(
                'slug'       => 'demo-proj-iiss-1',
                'title'      => 'Red de Agua Contra Incendios y Bombeo Presurizado · Centro Logístico (Demo)',
                'discipline' => 'iiss',
                'location'   => 'Callao, Perú (Referencia Demo)',
                'year'       => '2025',
                'excerpt'    => 'Registro de demostración para modelado de cisternas, cuarto de bombas y redes de rociadores bajo normativa técnica.',
                'content'    => 'Proyecto ficticio de demostración para Instalaciones Sanitarias (IISS). Editable mediante clics en WordPress.',
            ),
            array(
                'slug'       => 'demo-proj-iimm-1',
                'title'      => 'Climatización de Precisión HVAC y Extracción Mecánica · Edificio Corporativo (Demo)',
                'discipline' => 'iimm',
                'location'   => 'San Isidro, Lima (Referencia Demo)',
                'year'       => '2026',
                'excerpt'    => 'Registro de demostración sobre coordinación de manejadoras de aire, ductería y presurización de escaleras.',
                'content'    => 'Proyecto ficticio de demostración para Instalaciones Mecánicas (IIMM). Editable desde el panel de WordPress.',
            ),
            array(
                'slug'       => 'demo-proj-est-1',
                'title'      => 'Diseño Sísmico y Cimentación Profunda · Torre de Usos Mixtos (Demo)',
                'discipline' => 'estructuras',
                'location'   => 'Miraflores, Lima (Referencia Demo)',
                'year'       => '2025',
                'excerpt'    => 'Registro de demostración para análisis estructural E.030/E.060, placas de concreto armado y compatibilización de pases MEP.',
                'content'    => 'Proyecto ficticio de demostración para Ingeniería Estructural (Estructuras). Editable en WordPress.',
            ),
            array(
                'slug'       => 'demo-proj-iiee-2',
                'title'      => 'Corrientes Débiles, Detección de Incendios y BMS · Clínica Especializada (Demo)',
                'discipline' => 'iiee',
                'location'   => 'Arequipa, Perú (Referencia Demo)',
                'year'       => '2026',
                'excerpt'    => 'Registro de demostración sobre integración de cableado estructurado, detección centralizada y monitoreo de tableros.',
                'content'    => 'Proyecto ficticio de demostración para Instalaciones Eléctricas y Comunicaciones (IIEE).',
            ),
            array(
                'slug'       => 'demo-proj-iiss-2',
                'title'      => 'Planta de Tratamiento y Drenaje Pluvial · Complejo Educativo (Demo)',
                'discipline' => 'iiss',
                'location'   => 'Trujillo, Perú (Referencia Demo)',
                'year'       => '2026',
                'excerpt'    => 'Registro de demostración para redes de agua potable, reutilización de aguas grises y evacuación pluvial.',
                'content'    => 'Proyecto ficticio de demostración para Instalaciones Sanitarias (IISS).',
            ),
        );
    }

    public static function demo_utilities_data(): array {
        return array(
            array(
                'slug'          => 'demo-util-iiee-cargas',
                'title'         => 'Generador de Tabla de Cargas Eléctricas (Paquete Demo)',
                'discipline'    => 'iiee',
                'version'       => 'v1.2.0-demo',
                'compatibility' => 'AutoCAD 2021–2026 (Archivo de demostración inofensivo)',
                'package_file'  => 'mep-demo-iiee-cuadro-cargas.zip',
                'youtube_id'    => '',
                'description'   => 'Paquete de prueba inofensivo para verificar la descarga directa en la especialidad de Instalaciones Eléctricas (IIEE). No realiza cálculos reales.',
            ),
            array(
                'slug'          => 'demo-util-iiss-isometrico',
                'title'         => 'Asistente de Cotas para Isométricos Sanitarios (Paquete Demo)',
                'discipline'    => 'iiss',
                'version'       => 'v1.0.4-demo',
                'compatibility' => 'AutoCAD 2022–2026 (Archivo de demostración inofensivo)',
                'package_file'  => 'mep-demo-iiss-isometrico-agua.zip',
                'youtube_id'    => '',
                'description'   => 'Paquete de prueba inofensivo para la especialidad de Instalaciones Sanitarias (IISS). Incluye estado de video «Demostración pendiente».',
            ),
            array(
                'slug'          => 'demo-util-iimm-ductos',
                'title'         => 'Etiquetador de Dimensiones de Ductos HVAC (Paquete Demo)',
                'discipline'    => 'iimm',
                'version'       => 'v2.1.0-demo',
                'compatibility' => 'AutoCAD 2021–2026 (Archivo de demostración inofensivo)',
                'package_file'  => 'mep-demo-iimm-ductos-hvac.zip',
                'youtube_id'    => '',
                'description'   => 'Paquete de prueba inofensivo para Instalaciones Mecánicas (IIMM) destinado a probar el filtro por disciplina y la descarga por ID.',
            ),
            array(
                'slug'          => 'demo-util-est-acero',
                'title'         => 'Plantilla de Cuantificación de Barras de Acero (Paquete Demo)',
                'discipline'    => 'estructuras',
                'version'       => 'v1.1.0-demo',
                'compatibility' => 'AutoCAD 2021–2026 (Archivo de demostración inofensivo)',
                'package_file'  => 'mep-demo-est-metrado-acero.zip',
                'youtube_id'    => '',
                'description'   => 'Paquete de prueba inofensivo para la especialidad de Estructuras. Reemplazar por la rutina AutoLISP real del cliente desde WordPress.',
            ),
            array(
                'slug'          => 'demo-util-capas-cad',
                'title'         => 'Guía de Estandarización de Capas MEP en Texto (Paquete Demo)',
                'discipline'    => 'iiee',
                'version'       => 'v1.0.0-demo',
                'compatibility' => 'Documento TXT de referencia (Archivo de demostración inofensivo)',
                'package_file'  => 'mep-demo-general-limpieza-capas.txt',
                'youtube_id'    => '',
                'description'   => 'Archivo de texto plano (.txt) inofensivo para verificar la descarga directa con cabeceras seguras (attachment + nosniff).',
            ),
        );
    }
}

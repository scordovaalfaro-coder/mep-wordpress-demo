<?php
/**
 * Exporta Inicio y Utilitarios en el formato de plantilla de Elementor. Con verify, además comprueba que la estructura,
 * las clases, los textos, las imágenes y el ajuste de página hide_title sobreviven a la reimportación.
 *
 * Uso: desde la raíz del repositorio, con WP-CLI conectado a un WordPress con Elementor activo y después de
 * content/elementor/build-pages.php:
 *   wp eval-file content/elementor/export-pages.php              (escribe content/elementor/export/inicio.json y utilitarios.json)
 *   wp eval-file content/elementor/export-pages.php verify       (además reimporta cada JSON como plantilla nueva y compara)
 *   wp eval-file content/elementor/export-pages.php verify keep  (igual, pero conserva las plantillas importadas para revisarlas)
 *
 * Con Docker (compose.yaml), el servicio wpcli no monta content/, así que el comando de arriba no encuentra el archivo.
 * Hay que copiar content/ al contenedor, dar permiso de escritura al usuario de WP-CLI (www-data), ejecutar el script
 * allí y traer de vuelta la carpeta export/. Estos pasos todavía no se han ejecutado en el entorno Docker:
 *   docker compose cp content wordpress:/var/www/html/
 *   docker compose exec wordpress chown -R www-data:www-data /var/www/html/content
 *   docker compose run --rm wpcli wp eval-file /var/www/html/content/elementor/export-pages.php verify
 *   docker compose cp wordpress:/var/www/html/content/elementor/export content/elementor/
 * El primer comando copia a /var/www/html/ y no a /var/www/html/content porque, si esa carpeta ya existe, docker cp
 * crea /var/www/html/content/content y se ejecutarían los scripts viejos.
 * Riesgo sin comprobar: al reimportar, Elementor descarga las imágenes desde http://127.0.0.1:8085, que dentro del
 * contenedor wpcli no es el sitio; si verify falla solo por las imágenes, la causa probable es esa.
 *
 * Termina con error (código distinto de 0) si Elementor no está activo, si falta una página, si no tiene datos de
 * Elementor o si una imagen de la página original ya está vacía, sin URL o con el marcador de posición de Elementor.
 * En ese último caso los JSON quedan escritos, pero no sirven para entregar.
 *
 * Los JSON tienen la misma forma que «Exportar plantilla» de Elementor (content, page_settings, version, title, type).
 * La reimportación con el importador de Elementor está comprobada (ver Estado). La importación por clics, desde
 * Plantillas, Plantillas guardadas y el botón «Importar plantillas», no se ha probado. Las imágenes se descargan desde
 * las URL que trae el JSON, así que en otro sitio solo se copian si esa dirección es accesible desde allí.
 *
 * Con verify, cada JSON se importa como una plantilla NUEVA de la biblioteca de Elementor. El ID que devuelve el
 * importador tiene que ser una plantilla creada en esa misma importación; si no lo es, cuenta como falla y el script
 * no lo compara, no lo renombra y no lo borra. Después se compara el árbol de la página original con el de la plantilla:
 * anidación, tipo de elemento y widget, clases CSS, ancla (_element_id), textos (title, header_size, editor, text,
 * shortcode, ending_number), URL de enlaces y el ajuste de página hide_title. Que una imagen cambie de id o de URL al
 * importar es normal; que quede vacía o con el marcador de posición de Elementor cuenta como falla. Cualquier diferencia
 * termina con error. Al final se borran las plantillas importadas y las copias de imágenes que Elementor descargó
 * durante esa importación, y si la limpieza queda incompleta también termina con error. Con keep se conservan.
 *
 * Si Elementor está activo pero falta su API (get_export_data o import_template), el script usa una ruta alternativa:
 * exporta desde los metadatos de la página o crea la plantilla directamente. Sin verify solo avisa. Con verify termina
 * con error a propósito, porque en ese caso solo se comprobó una copia del JSON y no la reimportación real.
 *
 * El script no modifica ni borra las páginas originales, los ajustes ni los medios que ya existían.
 *
 * Estado (21/10/2026): verify se ejecutó con Elementor 3.27.6 real en un entorno de pruebas sin Docker (WordPress 6.5.5
 * recortado, PHP 8.3, MariaDB 10.11). inicio.json (61 elementos) y utilitarios.json (11) se importaron con
 * templates_manager->import_template con 0 diferencias en estructura, clases, textos, imágenes y hide_title; las páginas
 * originales no cambiaron y las plantillas de prueba se borraron. Con Docker no se ha ejecutado. Las rutas
 * alternativas sin la API solo se probaron antes con un sustituto mínimo de Elementor que no está en el repositorio.
 */
defined( 'ABSPATH' ) || exit;

$mep_args    = isset( $args ) ? array_map( 'strval', (array) $args ) : array();
$mep_unknown = array_diff( $mep_args, array( 'verify', 'keep' ) );
if ( $mep_unknown ) {
	WP_CLI::error( 'Argumento no reconocido: ' . implode( ', ', $mep_unknown ) . '. Uso: wp eval-file content/elementor/export-pages.php [verify] [keep]' );
}
$mep_verify = in_array( 'verify', $mep_args, true );
$mep_keep   = in_array( 'keep', $mep_args, true );

if ( ! did_action( 'elementor/loaded' ) ) {
	WP_CLI::error( 'Elementor no está activo. Actívalo y construye las páginas con content/elementor/build-pages.php antes de exportar.' );
}

/* ---------- helpers ---------- */
function mep_export_elementor() {
	return class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance ) ? \Elementor\Plugin::$instance : null;
}

/** Element list stored in _elementor_data (a JSON string; very old data may be an array). */
function mep_export_meta_tree( $post_id ) {
	$raw  = get_post_meta( $post_id, '_elementor_data', true );
	$tree = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : $raw;
	return is_array( $tree ) ? array_values( $tree ) : array();
}

function mep_export_count( array $elements ) {
	$total = 0;
	foreach ( $elements as $element ) {
		if ( is_array( $element ) ) {
			$total += 1 + ( isset( $element['elements'] ) && is_array( $element['elements'] ) ? mep_export_count( $element['elements'] ) : 0 );
		}
	}
	return $total;
}

/** Hash of everything this script must never change on an original page. */
function mep_export_fingerprint( $post_id ) {
	wp_cache_delete( $post_id, 'posts' );
	wp_cache_delete( $post_id, 'post_meta' );
	$post = get_post( $post_id );
	return md5(
		(string) wp_json_encode(
			array(
				$post ? $post->post_modified_gmt : '',
				$post ? $post->post_content : '',
				get_post_meta( $post_id, '_elementor_data', true ),
				get_post_meta( $post_id, '_elementor_page_settings', true ),
			)
		)
	);
}

function mep_export_max_post_id() {
	global $wpdb;
	return (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" );
}

/** True only for a template of the Elementor library created after $before that is not one of $original_ids. */
function mep_export_is_new_template( $id, $before, array $original_ids ) {
	$id   = (int) $id;
	$post = $id > 0 ? get_post( $id ) : null;
	return $post && 'elementor_library' === $post->post_type && $id > (int) $before && ! in_array( $id, array_map( 'intval', $original_ids ), true );
}

/** Page templates of the Elementor library created after $before. */
function mep_export_new_templates( $before ) {
	global $wpdb;
	$sql = "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_elementor_template_type' AND m.meta_value = 'page' WHERE p.post_type = 'elementor_library' AND p.ID > %d ORDER BY p.ID";
	return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( $sql, $before ) ) );
}

/** Image copies that Elementor's importer downloaded after $before (it tags them with _elementor_source_image_hash). */
function mep_export_new_imported_media( $before ) {
	global $wpdb;
	$sql = "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_elementor_source_image_hash' WHERE p.post_type = 'attachment' AND p.ID > %d ORDER BY p.ID";
	return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( $sql, $before ) ) );
}

/** Returns '' when $data has the shape of an Elementor template export, or the problem found. */
function mep_export_check_file( $data ) {
	if ( ! is_array( $data ) ) {
		return 'no es un JSON válido';
	}
	foreach ( array( 'content', 'page_settings', 'version', 'title', 'type' ) as $key ) {
		if ( ! array_key_exists( $key, $data ) ) {
			return "falta la clave «{$key}»";
		}
	}
	if ( ! is_array( $data['content'] ) || ! $data['content'] ) {
		return '«content» está vacío';
	}
	if ( ! is_array( $data['page_settings'] ) ) {
		return '«page_settings» no es un objeto';
	}
	if ( 'page' !== $data['type'] ) {
		return '«type» debe ser «page»';
	}
	return '';
}

/* ---------- exportación ---------- */

/**
 * Same array that Elementor's "Exportar plantilla" writes (Source_Local::prepare_template_export, which is private).
 * get_export_data() runs each element's and control's on_export step; without it, the raw meta is used.
 */
function mep_export_page_data( WP_Post $page ) {
	$content = null;
	$result  = array( 'source' => 'API de documentos de Elementor (get_export_data)', 'warning' => '', 'fallback' => false );
	$plugin  = mep_export_elementor();
	if ( $plugin && isset( $plugin->documents ) && is_object( $plugin->documents ) && method_exists( $plugin->documents, 'get' ) ) {
		$document = $plugin->documents->get( $page->ID, false );
		if ( is_object( $document ) && method_exists( $document, 'get_export_data' ) ) {
			$export = $document->get_export_data();
			if ( is_array( $export ) && isset( $export['content'] ) && is_array( $export['content'] ) && $export['content'] ) {
				$content  = $export['content'];
				$settings = isset( $export['settings'] ) && is_array( $export['settings'] ) ? $export['settings'] : array();
			} else {
				$result['warning'] = 'Elementor devolvió una exportación vacía; se exportó desde los metadatos de la página.';
			}
		}
	}
	if ( null === $content ) {
		$result['fallback'] = true;
		if ( '' === $result['warning'] ) {
			$result['warning'] = 'se exportó desde los metadatos, sin la API de Elementor.';
		}
		$result['source'] = 'metadatos _elementor_data y _elementor_page_settings (sin la API de Elementor)';
		$content          = mep_export_meta_tree( $page->ID );
		$settings         = get_post_meta( $page->ID, '_elementor_page_settings', true );
		$settings         = is_array( $settings ) ? $settings : array();
	}
	$result['data'] = array(
		'content'       => array_values( $content ),
		'page_settings' => $settings,
		'version'       => class_exists( '\Elementor\DB' ) && defined( 'Elementor\DB::DB_VERSION' ) ? \Elementor\DB::DB_VERSION : '0.4',
		'title'         => $page->post_title,
		'type'          => 'page',
	);
	return $result;
}

/* ---------- reimportación ---------- */
function mep_export_template_id( $imported ) {
	if ( is_array( $imported ) && isset( $imported['template_id'] ) ) {
		return (int) $imported['template_id'];
	}
	$first = is_array( $imported ) ? reset( $imported ) : null;
	return is_array( $first ) && isset( $first['template_id'] ) ? (int) $first['template_id'] : 0;
}

/**
 * Imports $file as a NEW library template. Uses Elementor's own importer (the code behind "Importar plantillas")
 * and only writes the template directly when that API does not exist ('fallback' => true). Never touches the
 * original pages: an ID that is not a template created by this import is rejected and left alone.
 */
function mep_export_import( $file ) {
	$raw    = (string) file_get_contents( $file );
	$data   = json_decode( $raw, true );
	$result = array( 'id' => 0, 'via' => '', 'error' => '', 'unclaimed' => array(), 'fallback' => false );
	$before = mep_export_max_post_id();
	$plugin = mep_export_elementor();
	$new    = array();

	if ( $plugin && isset( $plugin->templates_manager ) && is_object( $plugin->templates_manager ) && method_exists( $plugin->templates_manager, 'import_template' ) ) {
		$result['via'] = 'importador de Elementor (templates_manager->import_template)';
		$imported      = $plugin->templates_manager->import_template(
			array(
				'fileName' => basename( $file ),
				'fileData' => base64_encode( $raw ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Elementor expects base64.
			)
		);
		$new = mep_export_new_templates( $before );
		if ( is_wp_error( $imported ) ) {
			$result['error']     = 'Elementor rechazó la importación: ' . $imported->get_error_message();
			$result['unclaimed'] = $new;
			return $result;
		}
		$result['id'] = mep_export_template_id( $imported );
		if ( ! $result['id'] && 1 === count( $new ) ) {
			$result['id'] = $new[0];
		}
		if ( ! $result['id'] ) {
			$result['error']     = 'Elementor no devolvió el ID de la plantilla importada.';
			$result['unclaimed'] = $new;
			return $result;
		}
	} else {
		$result['fallback'] = true;
		$result['via']      = 'creación directa de la plantilla (no está la API de importación de Elementor)';
		$id            = wp_insert_post( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'post_title' => (string) $data['title'] ), true );
		if ( is_wp_error( $id ) || ! $id ) {
			$result['error'] = 'No se pudo crear la plantilla: ' . ( is_wp_error( $id ) ? $id->get_error_message() : 'sin ID' );
			return $result;
		}
		$result['id'] = (int) $id;
		update_post_meta( $id, '_elementor_edit_mode', 'builder' );
		update_post_meta( $id, '_elementor_template_type', 'page' );
		update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( $data['content'] ) ) );
		if ( $data['page_settings'] ) {
			update_post_meta( $id, '_elementor_page_settings', wp_slash( $data['page_settings'] ) );
		}
		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			update_post_meta( $id, '_elementor_version', ELEMENTOR_VERSION );
		}
		if ( taxonomy_exists( 'elementor_library_type' ) ) {
			wp_set_object_terms( $id, 'page', 'elementor_library_type' );
		}
	}

	// The comparison, the keep rename and the cleanup all act on this ID, so it must be a template made just now.
	if ( ! mep_export_is_new_template( $result['id'], $before, array() ) ) {
		$result['error']     = 'El importador devolvió el ID ' . $result['id'] . ', que no es una plantilla nueva de la biblioteca de Elementor. El script no la compara ni la modifica.';
		$result['id']        = 0;
		$result['unclaimed'] = $new;
	}
	return $result;
}

/* ---------- comparación (PHP puro, sin WordPress: se puede probar aparte) ---------- */

/** Settings whose text must survive export and import unchanged. 'link.url' reads a nested key. */
function mep_export_text_keys() {
	return array( '_element_id', 'css_classes', '_css_classes', 'title', 'header_size', 'editor', 'text', 'shortcode', 'ending_number', 'link.url' );
}

function mep_export_value( array $settings, $key ) {
	$value = $settings;
	foreach ( explode( '.', $key ) as $part ) {
		if ( ! is_array( $value ) || ! array_key_exists( $part, $value ) ) {
			return '';
		}
		$value = $value[ $part ];
	}
	if ( is_array( $value ) ) {
		return (string) json_encode( $value );
	}
	return null === $value || false === $value ? '' : trim( str_replace( "\r\n", "\n", (string) $value ) );
}

function mep_export_settings( array $element ) {
	return isset( $element['settings'] ) && is_array( $element['settings'] ) ? $element['settings'] : array();
}

function mep_export_children( array $element ) {
	return isset( $element['elements'] ) && is_array( $element['elements'] ) ? $element['elements'] : array();
}

function mep_export_kind( array $element ) {
	$type = isset( $element['elType'] ) ? (string) $element['elType'] : '?';
	return 'widget' === $type ? 'widget ' . ( isset( $element['widgetType'] ) ? (string) $element['widgetType'] : '?' ) : $type;
}

function mep_export_label( $path, array $element ) {
	$settings = mep_export_settings( $element );
	$classes  = trim( mep_export_value( $settings, 'css_classes' ) . ' ' . mep_export_value( $settings, '_css_classes' ) );
	return $path . ' ' . mep_export_kind( $element ) . ( '' !== $classes ? " «{$classes}»" : '' );
}

function mep_export_short( $text ) {
	$text = preg_replace( '/\s+/u', ' ', (string) $text );
	$cut  = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 80 ) : substr( $text, 0, 80 );
	return $cut === $text ? $text : $cut . '…';
}

/** Media control values (image, background image…) have both 'id' and 'url'; links have no 'id'. */
function mep_export_media( $value ) {
	if ( ! is_array( $value ) || ! array_key_exists( 'url', $value ) || ! array_key_exists( 'id', $value ) ) {
		return null;
	}
	$id = is_scalar( $value['id'] ) ? trim( (string) $value['id'] ) : '';
	return array(
		'id'  => '0' === $id ? '' : $id,
		'url' => is_scalar( $value['url'] ) ? trim( (string) $value['url'] ) : '',
	);
}

function mep_export_is_placeholder( $url, $placeholder ) {
	return '' !== $url && ( ( '' !== $placeholder && $url === $placeholder ) || false !== strpos( $url, '/elementor/assets/images/placeholder' ) );
}

/**
 * Image widgets of $tree whose image is already missing, without URL or Elementor's placeholder.
 * build-pages.php writes {id: 0, url: false} when an image could not be added to the media library.
 */
function mep_export_image_problems( array $tree, $placeholder = '', $path = '' ) {
	$problems = array();
	foreach ( array_values( $tree ) as $i => $element ) {
		if ( ! is_array( $element ) ) {
			continue;
		}
		$here = ( '' === $path ? '' : $path . '.' ) . ( $i + 1 );
		if ( 'widget image' === mep_export_kind( $element ) ) {
			$settings = mep_export_settings( $element );
			$url      = isset( $settings['image'] ) && is_array( $settings['image'] ) && isset( $settings['image']['url'] ) && is_scalar( $settings['image']['url'] ) ? trim( (string) $settings['image']['url'] ) : '';
			if ( '' === $url || mep_export_is_placeholder( $url, $placeholder ) ) {
				$problems[] = sprintf( '%s: la imagen «image» ya está vacía, sin URL o con el marcador de posición en la página original.', mep_export_label( $here, $element ) );
			}
		}
		$problems = array_merge( $problems, mep_export_image_problems( mep_export_children( $element ), $placeholder, $here ) );
	}
	return $problems;
}

/** Page settings that must survive the import. hide_title=yes keeps Hello Elementor from printing the page title. */
function mep_export_page_setting_keys() {
	return array( 'hide_title' );
}

function mep_export_compare_page_settings( $original, $imported ) {
	$differences = array();
	foreach ( mep_export_page_setting_keys() as $key ) {
		$a = is_array( $original ) ? mep_export_value( $original, $key ) : '';
		$b = is_array( $imported ) ? mep_export_value( $imported, $key ) : '';
		if ( $a !== $b ) {
			$differences[] = sprintf( 'Ajustes de página: «%s» era «%s» y quedó «%s».', $key, $a, $b );
		}
	}
	return $differences;
}

/**
 * Compares two Elementor element trees position by position.
 * Returns compared (pairs of elements), differences (failures) and images (id/url changes, expected on import).
 */
function mep_export_compare_trees( array $original, array $imported, $placeholder = '', $path = '' ) {
	$report   = array( 'compared' => 0, 'differences' => array(), 'images' => array() );
	$original = array_values( $original );
	$imported = array_values( $imported );
	if ( count( $original ) !== count( $imported ) ) {
		$report['differences'][] = sprintf( '%s: %d elementos en el original y %d en la importada.', '' === $path ? 'Nivel superior' : "Dentro de $path", count( $original ), count( $imported ) );
	}

	$pairs = min( count( $original ), count( $imported ) );
	for ( $i = 0; $i < $pairs; $i++ ) {
		$a     = is_array( $original[ $i ] ) ? $original[ $i ] : array();
		$b     = is_array( $imported[ $i ] ) ? $imported[ $i ] : array();
		$here  = ( '' === $path ? '' : $path . '.' ) . ( $i + 1 );
		$label = mep_export_label( $here, $a );
		++$report['compared'];

		if ( mep_export_kind( $a ) !== mep_export_kind( $b ) ) {
			$report['differences'][] = sprintf( '%s: en la importada es «%s».', $label, mep_export_kind( $b ) );
			continue;
		}

		$sa = mep_export_settings( $a );
		$sb = mep_export_settings( $b );
		foreach ( mep_export_text_keys() as $key ) {
			$va = mep_export_value( $sa, $key );
			$vb = mep_export_value( $sb, $key );
			if ( $va !== $vb ) {
				$report['differences'][] = sprintf( '%s: «%s» era «%s» y quedó «%s».', $label, $key, mep_export_short( $va ), mep_export_short( $vb ) );
			}
		}

		foreach ( array_unique( array_merge( array_keys( $sa ), array_keys( $sb ) ) ) as $key ) {
			$ma = mep_export_media( isset( $sa[ $key ] ) ? $sa[ $key ] : null );
			$mb = mep_export_media( isset( $sb[ $key ] ) ? $sb[ $key ] : null );
			if ( ! $ma && ! $mb ) {
				continue;
			}
			$ma  = $ma ? $ma : array( 'id' => '', 'url' => '' );
			$mb  = $mb ? $mb : array( 'id' => '', 'url' => '' );
			$had = '' !== $ma['id'] || '' !== $ma['url'];
			$has = '' !== $mb['id'] || '' !== $mb['url'];
			if ( $had && ! $has ) {
				$report['differences'][] = sprintf( '%s: la imagen «%s» quedó vacía.', $label, $key );
			} elseif ( $had && mep_export_is_placeholder( $mb['url'], $placeholder ) && ! mep_export_is_placeholder( $ma['url'], $placeholder ) ) {
				$report['differences'][] = sprintf( '%s: la imagen «%s» quedó con el marcador de posición de Elementor (no se pudo copiar).', $label, $key );
			} elseif ( ! $had && $has && ! mep_export_is_placeholder( $mb['url'], $placeholder ) ) {
				$report['differences'][] = sprintf( '%s: apareció la imagen «%s», que el original no tenía.', $label, $key );
			} elseif ( $ma !== $mb ) {
				$report['images'][] = sprintf( '%s: «%s» id %s → %s, %s → %s', $label, $key, '' === $ma['id'] ? '-' : $ma['id'], '' === $mb['id'] ? '-' : $mb['id'], $ma['url'], $mb['url'] );
			}
		}

		$children              = mep_export_compare_trees( mep_export_children( $a ), mep_export_children( $b ), $placeholder, $here );
		$report['compared']   += $children['compared'];
		$report['differences'] = array_merge( $report['differences'], $children['differences'] );
		$report['images']      = array_merge( $report['images'], $children['images'] );
	}
	return $report;
}

/* ---------- ejecutar ---------- */
$mep_pages = array( 'inicio' => 'Inicio', 'utilitarios' => 'Utilitarios' );
$mep_found = array();
$mep_print = array();
foreach ( $mep_pages as $mep_slug => $mep_title ) {
	$mep_page = get_page_by_path( $mep_slug, OBJECT, 'page' );
	if ( ! $mep_page ) {
		WP_CLI::error( "No existe la página «{$mep_title}» (slug {$mep_slug}). Constrúyela antes con: wp eval-file content/elementor/build-pages.php" );
	}
	if ( ! mep_export_meta_tree( $mep_page->ID ) ) {
		WP_CLI::error( "«{$mep_title}» (ID {$mep_page->ID}) no tiene datos de Elementor. Constrúyela antes con: wp eval-file content/elementor/build-pages.php" );
	}
	$mep_found[ $mep_slug ] = $mep_page;
	$mep_print[ $mep_slug ] = mep_export_fingerprint( $mep_page->ID );
}
$mep_original_ids = array_map( 'intval', wp_list_pluck( $mep_found, 'ID' ) );
$mep_changed_msg  = 'cambiaron mientras corría el script. El script no escribe en páginas: revisa si alguien la editó o si el importador de Elementor la tocó.';

$mep_dir = __DIR__ . '/export';
if ( ! wp_mkdir_p( $mep_dir ) ) {
	WP_CLI::error( "No se pudo crear la carpeta $mep_dir." );
}

$mep_placeholder     = class_exists( '\Elementor\Utils' ) && method_exists( '\Elementor\Utils', 'get_placeholder_image_src' ) ? (string) \Elementor\Utils::get_placeholder_image_src() : '';
$mep_files           = array();
$mep_export_fallback = array();
$mep_image_issues    = array();
foreach ( $mep_found as $mep_slug => $mep_page ) {
	$mep_export = mep_export_page_data( $mep_page );
	if ( $mep_export['warning'] ) {
		WP_CLI::warning( "«{$mep_page->post_title}»: " . $mep_export['warning'] );
	}
	$mep_file = "$mep_dir/$mep_slug.json";
	$mep_json = wp_json_encode( $mep_export['data'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	if ( false === $mep_json || false === file_put_contents( $mep_file, $mep_json . "\n" ) ) {
		WP_CLI::error( "No se pudo escribir $mep_file." );
	}
	$mep_problem = mep_export_check_file( json_decode( (string) file_get_contents( $mep_file ), true ) );
	if ( $mep_problem ) {
		WP_CLI::error( "$mep_file no tiene el formato de plantilla de Elementor: $mep_problem." );
	}
	WP_CLI::log( sprintf( '«%s» exportada en %s: %d elementos. Fuente: %s.', $mep_page->post_title, $mep_file, mep_export_count( $mep_export['data']['content'] ), $mep_export['source'] ) );
	$mep_problems = mep_export_image_problems( $mep_export['data']['content'], $mep_placeholder );
	foreach ( $mep_problems as $mep_line ) {
		WP_CLI::log( '  FALLA ' . $mep_line );
	}
	$mep_files[ $mep_slug ]           = $mep_file;
	$mep_export_fallback[ $mep_slug ] = $mep_export['fallback'];
	$mep_image_issues[ $mep_slug ]    = count( $mep_problems );
}

if ( ! $mep_verify ) {
	foreach ( $mep_found as $mep_slug => $mep_page ) {
		if ( mep_export_fingerprint( $mep_page->ID ) !== $mep_print[ $mep_slug ] ) {
			WP_CLI::error( "Los datos de «{$mep_page->post_title}» $mep_changed_msg" );
		}
	}
	if ( $mep_keep ) {
		WP_CLI::warning( 'keep solo tiene efecto junto con verify.' );
	}
	if ( array_sum( $mep_image_issues ) ) {
		WP_CLI::error( sprintf( 'Los JSON quedaron escritos, pero %d imágenes de las páginas originales están vacías, sin URL o con el marcador de posición (líneas FALLA de arriba). Corrígelas en Elementor y vuelve a exportar.', array_sum( $mep_image_issues ) ) );
	}
	if ( in_array( true, $mep_export_fallback, true ) ) {
		WP_CLI::success( 'Exportación escrita desde los metadatos, sin la API de Elementor (ver avisos). Ese JSON no está comprobado con Elementor.' );
	} else {
		WP_CLI::success( 'Exportación escrita. Para comprobar la reimportación: wp eval-file content/elementor/export-pages.php verify' );
	}
	return;
}

// Same rule as build-pages.php: Elementor refuses to save for a user who cannot edit.
if ( ! current_user_can( 'edit_pages' ) ) {
	$mep_admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'orderby' => 'ID' ) );
	if ( ! $mep_admins ) {
		WP_CLI::error( 'No hay un administrador. Ejecuta con --user=<administrador>.' );
	}
	wp_set_current_user( $mep_admins[0]->ID );
	WP_CLI::log( 'Importando como el administrador «' . $mep_admins[0]->user_login . '» (usa --user para elegir otro).' );
}

$mep_before   = mep_export_max_post_id();
$mep_created  = array();
$mep_failures = 0;
foreach ( $mep_files as $mep_slug => $mep_file ) {
	$mep_page   = $mep_found[ $mep_slug ];
	$mep_import = mep_export_import( $mep_file );
	if ( $mep_import['id'] ) {
		$mep_created[] = $mep_import['id'];
	}
	if ( $mep_import['unclaimed'] ) {
		WP_CLI::warning( 'Hay plantillas nuevas que el script no puede atribuirse con certeza (IDs ' . implode( ', ', $mep_import['unclaimed'] ) . '); no se borran. Revísalas en Plantillas → Plantillas guardadas.' );
	}
	if ( $mep_import['error'] ) {
		WP_CLI::log( "«{$mep_page->post_title}»: FALLA. " . $mep_import['error'] );
		++$mep_failures;
		continue;
	}

	$mep_report = mep_export_compare_trees( mep_export_meta_tree( $mep_page->ID ), mep_export_meta_tree( $mep_import['id'] ), $mep_placeholder );
	$mep_report['differences'] = array_merge(
		$mep_report['differences'],
		mep_export_compare_page_settings( get_post_meta( $mep_page->ID, '_elementor_page_settings', true ), get_post_meta( $mep_import['id'], '_elementor_page_settings', true ) )
	);
	WP_CLI::log( sprintf( '«%s» → plantilla %d, vía %s: %d elementos comparados, %d diferencias.', $mep_page->post_title, $mep_import['id'], $mep_import['via'], $mep_report['compared'], count( $mep_report['differences'] ) ) );
	foreach ( $mep_report['differences'] as $mep_line ) {
		WP_CLI::log( '  FALLA ' . $mep_line );
	}
	if ( $mep_report['images'] ) {
		WP_CLI::log( sprintf( '  %d imágenes con id o URL nuevos al importar (es lo esperado; Elementor copia las imágenes):', count( $mep_report['images'] ) ) );
		foreach ( $mep_report['images'] as $mep_line ) {
			WP_CLI::log( '    ' . $mep_line );
		}
	}
	$mep_failed = ! $mep_report['compared'] || $mep_report['differences'];
	if ( $mep_image_issues[ $mep_slug ] ) {
		WP_CLI::log( sprintf( '  FALLA la página original ya tiene %d imágenes vacías, sin URL o con el marcador (detalle al exportar, arriba).', $mep_image_issues[ $mep_slug ] ) );
		$mep_failed = true;
	}
	if ( $mep_export_fallback[ $mep_slug ] ) {
		WP_CLI::log( '  FALLA la exportación no salió de la API de Elementor sino de los metadatos: la exportación real sigue pendiente.' );
		$mep_failed = true;
	}
	if ( $mep_import['fallback'] ) {
		WP_CLI::log( '  FALLA no se usó el importador de Elementor: la reimportación real sigue pendiente.' );
		$mep_failed = true;
	}
	if ( $mep_failed ) {
		++$mep_failures;
	}
}

$mep_cleanup_ok = true;
if ( $mep_keep ) {
	// Renamed only after the comparison, so a kept copy is not mistaken for a real "Inicio" template.
	$mep_kept = array();
	foreach ( $mep_created as $mep_id ) {
		if ( ! mep_export_is_new_template( $mep_id, $mep_before, $mep_original_ids ) ) {
			continue;
		}
		wp_update_post( array( 'ID' => $mep_id, 'post_title' => get_post_field( 'post_title', $mep_id, 'raw' ) . ' · reimportación de prueba' ) );
		update_post_meta( $mep_id, '_mep_export_verify', 1 );
		$mep_kept[] = $mep_id;
	}
	WP_CLI::log( 'Se conservan las plantillas importadas (keep): IDs ' . ( $mep_kept ? implode( ', ', $mep_kept ) : 'ninguna' ) . '. Bórralas en Plantillas → Plantillas guardadas cuando termines; se llaman «… · reimportación de prueba».' );
} else {
	$mep_deleted = 0;
	foreach ( $mep_created as $mep_id ) {
		// Only the templates this run created: never an original page.
		if ( mep_export_is_new_template( $mep_id, $mep_before, $mep_original_ids ) && wp_delete_post( $mep_id, true ) ) {
			++$mep_deleted;
		}
	}
	$mep_media         = mep_export_new_imported_media( $mep_before );
	$mep_media_deleted = 0;
	foreach ( $mep_media as $mep_id ) {
		if ( wp_delete_attachment( $mep_id, true ) ) {
			++$mep_media_deleted;
		}
	}
	WP_CLI::log( sprintf( 'Limpieza: %d de %d plantillas importadas y %d de %d copias de imágenes descargadas por la importación borradas.', $mep_deleted, count( $mep_created ), $mep_media_deleted, count( $mep_media ) ) );
	$mep_cleanup_ok = count( $mep_created ) === $mep_deleted && count( $mep_media ) === $mep_media_deleted;
}

foreach ( $mep_found as $mep_slug => $mep_page ) {
	if ( mep_export_fingerprint( $mep_page->ID ) !== $mep_print[ $mep_slug ] ) {
		WP_CLI::error( "Los datos de «{$mep_page->post_title}» $mep_changed_msg" );
	}
}
WP_CLI::log( 'Las páginas originales no cambiaron.' );

$mep_errors = array();
if ( $mep_failures ) {
	$mep_errors[] = "La reimportación no quedó comprobada en $mep_failures de " . count( $mep_files ) . ' páginas; revisa las líneas FALLA de arriba.';
}
if ( ! $mep_cleanup_ok ) {
	$mep_errors[] = 'La limpieza quedó incompleta; revisa Plantillas → Plantillas guardadas y Medios.';
}
if ( $mep_errors ) {
	WP_CLI::error( implode( ' ', $mep_errors ) );
}
WP_CLI::success( 'Reimportación comprobada: las plantillas importadas tienen la misma estructura, clases, textos, imágenes y ajuste hide_title que las páginas.' );

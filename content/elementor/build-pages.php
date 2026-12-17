<?php
/**
 * Construye Inicio y Utilitarios como documentos NATIVOS de Elementor gratuito
 * (contenedores + widgets Heading, Text Editor, Image, Button, Counter y Shortcode).
 *
 * Uso (una sola vez, en un WordPress con Elementor y el tema mep-child activos):
 *   wp eval-file content/elementor/build-pages.php
 *   wp eval-file content/elementor/build-pages.php force   (reconstruye y SOBRESCRIBE ediciones)
 * Sin --user guarda como el primer administrador. Termina con error (código distinto de 0) si Elementor no guarda.
 *
 * Sin "force" no toca una página que ya tenga contenido Elementor: respeta lo editado por el usuario.
 * Las imágenes se buscan en la biblioteca de medios por título ("Referencia arquitectónica 1081"…);
 * si no existen se importan desde el tema. Todo el texto es contenido demo editable.
 */
defined( 'ABSPATH' ) || exit;

if ( ! did_action( 'elementor/loaded' ) ) {
	WP_CLI::error( 'Elementor no está activo.' );
}

// WP-CLI runs without a user unless --user is given, and Elementor refuses to save for a user who cannot edit pages.
if ( ! current_user_can( 'edit_pages' ) ) {
	$mep_admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'orderby' => 'ID' ) );
	if ( ! $mep_admins ) {
		WP_CLI::error( 'No hay un administrador. Ejecuta con --user=<administrador>.' );
	}
	wp_set_current_user( $mep_admins[0]->ID );
	WP_CLI::log( 'Guardando como el administrador «' . $mep_admins[0]->user_login . '» (usa --user para elegir otro).' );
}

require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once __DIR__ . '/../media/photo-alts.php';

$mep_force = in_array( 'force', isset( $args ) ? (array) $args : array(), true );

/* ---------- helpers ---------- */
function mep_el_id( $seed ) {
	return substr( md5( 'mep-' . $seed ), 0, 7 );
}

function mep_media( $photo ) {
	$title = 'Referencia arquitectónica ' . $photo;
	$found = get_posts( array( 'post_type' => 'attachment', 'title' => $title, 'numberposts' => 1, 'post_status' => 'inherit' ) );
	if ( $found ) {
		mep_photo_refresh_alt( $found[0]->ID, $photo );
		return $found[0]->ID;
	}
	$source = get_stylesheet_directory() . "/assets/images/architecture-$photo.jpg";
	$tmp    = wp_tempnam( basename( $source ) );
	copy( $source, $tmp );
	$id = media_handle_sideload( array( 'name' => basename( $source ), 'tmp_name' => $tmp ), 0, $title );
	if ( is_wp_error( $id ) ) {
		return 0;
	}
	mep_photo_refresh_alt( $id, $photo );
	return $id;
}

// Name shown in Elementor's Structure panel (Navigator), so editors can find a container and see its design classes.
function mep_container_title( $seed, $classes ) {
	$names = array(
		'hero'                => 'Portada',
		'hero-intro'          => 'Portada · texto y botón',
		'nosotros'            => 'Nosotros',
		'nosotros-copy'       => 'Nosotros · texto',
		'stats'               => 'Nosotros · cifras',
		'coordinacion'        => 'Plano de capas',
		'coordinacion-layout' => 'Plano de capas · columnas',
		'coordinacion-copy'   => 'Plano de capas · texto y botones',
		'servicios'           => 'Disciplinas',
		'servicios-head'      => 'Disciplinas · título',
		'servicios-grid'      => 'Disciplinas · tarjetas',
		'proyectos'           => 'Proyectos',
		'proyectos-head'      => 'Proyectos · título',
		'recursos'            => 'Banda de utilitarios',
		'recursos-copy'       => 'Banda de utilitarios · texto',
		'contacto'            => 'Contacto',
		'contacto-copy'       => 'Contacto · texto y foto',
		'u-hero'              => 'Cabecera del catálogo',
		'u-hero-copy'         => 'Cabecera del catálogo · texto',
		'u-catalog'           => 'Catálogo',
		'u-head'              => 'Catálogo · título',
	);
	$name = isset( $names[ $seed ] ) ? $names[ $seed ] : $seed;
	return $name . ' (' . trim( str_replace( 'reveal', '', $classes ) ) . ')';
}

function mep_container( $seed, $classes, array $children, array $extra = array() ) {
	// Containers nested in another one are inner containers, as when they are added in the editor.
	foreach ( $children as $i => $child ) {
		if ( 'container' === $child['elType'] ) {
			$children[ $i ]['isInner'] = true;
		}
	}
	return array(
		'id'       => mep_el_id( $seed ),
		'elType'   => 'container',
		'isInner'  => false,
		'settings' => array_merge( array( 'content_width' => 'full', 'css_classes' => $classes, '_title' => mep_container_title( $seed, $classes ) ), $extra ),
		'elements' => $children,
	);
}

function mep_widget( $seed, $type, array $settings, $classes = '' ) {
	if ( $classes ) {
		$settings['_css_classes'] = $classes;
	}
	return array( 'id' => mep_el_id( $seed ), 'elType' => 'widget', 'widgetType' => $type, 'settings' => $settings, 'elements' => array() );
}

function mep_heading( $seed, $text, $tag = 'h2', $classes = 'reveal' ) {
	return mep_widget( $seed, 'heading', array( 'title' => $text, 'header_size' => $tag ), $classes );
}

function mep_text( $seed, $html, $classes = 'reveal' ) {
	return mep_widget( $seed, 'text-editor', array( 'editor' => $html ), $classes );
}

function mep_image( $seed, $photo, $classes, $size = 'large' ) {
	$id = mep_media( $photo );
	return mep_widget( $seed, 'image', array( 'image' => array( 'id' => $id, 'url' => wp_get_attachment_url( $id ) ), 'image_size' => $size ), $classes );
}

function mep_button( $seed, $text, $url, $classes = 'mep-button' ) {
	return mep_widget( $seed, 'button', array( 'text' => $text, 'link' => array( 'url' => $url, 'is_external' => '', 'nofollow' => '' ) ), $classes );
}

// Starts at the final number: correct without JavaScript, in screenshots and with reduced motion. Set «Número inicial» to 0 in the editor to animate.
function mep_counter( $seed, $number, $title ) {
	return mep_widget( $seed, 'counter', array( 'starting_number' => $number, 'ending_number' => $number, 'title' => $title, 'duration' => 900, 'thousand_separator' => '' ), 'mep-counter' );
}

function mep_shortcode( $seed, $code, $classes = '' ) {
	return mep_widget( $seed, 'shortcode', array( 'shortcode' => $code ), $classes );
}

function mep_service( $n, $title, $copy, array $items ) {
	return mep_container( "service-$n", 'service reveal', array(
		mep_heading( "service-$n-h", $title, 'h3', '' ),
		mep_text( "service-$n-t", '<p>' . $copy . '</p><ul><li>' . implode( '</li><li>', $items ) . '</li></ul>', '' ),
	), array( '_title' => "Disciplina: $title (service)" ) );
}

/* ---------- Inicio ---------- */
function mep_home_elements() {
	return array(
		mep_container( 'hero', 'hero wrap', array(
			mep_heading( 'hero-h1', '<span>Ingeniería</span> <span>que encaja</span>', 'h1', 'hero-title' ),
			// Main photo first: WordPress gives fetchpriority="high" to the first large image. The grid places both.
			mep_image( 'hero-main', 1081, 'hero-main', 'full' ),
			mep_image( 'hero-detail', 618, 'hero-detail' ),
			mep_container( 'hero-intro', 'hero-intro', array(
				mep_text( 'hero-intro-t', '<p>Instalaciones eléctricas, sanitarias, mecánicas y estructuras coordinadas desde una misma visión del proyecto.</p>', '' ),
				mep_button( 'hero-cta', 'Consultar proyecto <span class="arrow" aria-hidden="true">↗</span>', '#contacto' ),
			) ),
			mep_text( 'hero-note', '<p>Sitio de práctica<br>Contenido de demostración</p><p><a href="#coordinacion">Explorar las capas</a></p>', 'hero-note' ),
		), array( '_element_id' => 'inicio' ) ),

		mep_container( 'nosotros', 'section wrap intro-grid', array(
			mep_heading( 'nosotros-h', 'Una disciplina<br>nunca trabaja sola' ),
			mep_container( 'nosotros-copy', 'intro-copy', array(
				mep_text( 'nosotros-lead', '<p>Una canalización comparte espacio con una viga. Un equipo necesita alimentación y acceso para su mantenimiento.</p>', 'lead reveal' ),
				mep_text( 'nosotros-t', '<p>La coordinación reúne estas decisiones para que la edificación se entienda como un conjunto, desde las primeras ideas hasta la documentación de cada especialidad.</p>' ),
				mep_container( 'stats', 'stats reveal', array(
					mep_counter( 'stat-1', 4, 'Disciplinas conectadas' ),
					mep_counter( 'stat-2', 6, 'Casos conceptuales' ),
					mep_counter( 'stat-3', 5, 'Fichas de muestra' ),
				) ),
				mep_text( 'stats-note', '<p>Cifras de demostración: describen el contenido de este sitio de práctica, no resultados de una empresa.</p>', 'stats-note' ),
			) ),
		), array( '_element_id' => 'nosotros' ) ),

		mep_container( 'coordinacion', 'coordination', array(
			mep_container( 'coordinacion-layout', 'wrap coordination-layout', array(
				mep_container( 'coordinacion-copy', 'coordination-copy', array(
					mep_heading( 'coordinacion-h', 'Un plano.<br>Cuatro miradas.' ),
					mep_text( 'coordinacion-t', '<p>Activa las disciplinas para explorar cómo comparten un mismo espacio.</p>' ),
					mep_shortcode( 'coordinacion-capas', '[mep_layer_plan part="controls"]', 'plan-controls' ),
				) ),
				mep_shortcode( 'coordinacion-plan', '[mep_layer_plan part="plan"]', 'plan-widget reveal' ),
			) ),
		), array( '_element_id' => 'coordinacion' ) ),

		mep_container( 'servicios', 'section wrap', array(
			mep_container( 'servicios-head', 'section-heading', array(
				mep_heading( 'servicios-h', 'Decisiones conectadas' ),
				mep_text( 'servicios-t', '<p>Cada especialidad tiene su alcance. El proyecto necesita que todas puedan conversar.</p>' ),
			) ),
			mep_container( 'servicios-grid', 'services', array(
				mep_service( 'iiee', 'Instalaciones eléctricas', 'Organización de circuitos, tableros y canalizaciones en relación con los ambientes y las demás instalaciones.', array( 'Distribución de energía', 'Recorridos y espacios técnicos', 'Documentación de la especialidad' ) ),
				mep_service( 'iiss', 'Instalaciones sanitarias', 'Coordinación de redes de agua y desagüe, montantes y recorridos dentro de la edificación.', array( 'Redes y puntos de conexión', 'Compatibilización de recorridos', 'Organización de planos' ) ),
				mep_service( 'iimm', 'Instalaciones mecánicas', 'Integración de ventilación, extracción y equipos con sus recorridos y espacios de acceso.', array( 'Equipos y distribución', 'Ventilación y extracción', 'Espacios de mantenimiento' ) ),
				mep_service( 'estructuras', 'Estructuras', 'Coordinación de elementos estructurales con los pasos y espacios que necesitan las instalaciones.', array( 'Relación entre especialidades', 'Pasos y reservas de espacio', 'Lectura conjunta del proyecto' ) ),
			) ),
		), array( '_element_id' => 'servicios' ) ),

		mep_container( 'proyectos', 'section wrap', array(
			mep_container( 'proyectos-head', 'section-heading', array(
				mep_heading( 'proyectos-h', 'Distintos espacios.<br>Un mismo conjunto.', 'h2', 'work-heading reveal' ),
				mep_text( 'proyectos-t', '<p>Seis casos conceptuales para explorar la coordinación. Las fotografías son referencias arquitectónicas.</p>' ),
			) ),
			mep_shortcode( 'proyectos-grid', '[mep_projects]' ),
		), array( '_element_id' => 'proyectos' ) ),

		mep_container( 'recursos', 'resources-band', array(
			mep_image( 'recursos-img', 954, 'resources-photo' ),
			mep_container( 'recursos-copy', 'resources-copy', array(
				mep_heading( 'recursos-h', 'Orden desde<br>el primer plano' ),
				mep_text( 'recursos-t', '<p>Capas, bloques y documentación: explora fichas de utilitarios para tareas repetitivas del dibujo técnico.</p>' ),
				mep_button( 'recursos-cta', 'Explorar utilitarios', '/utilitarios/', 'mep-button reveal' ),
				mep_text( 'recursos-note', '<p>Fichas de muestra. No incluyen rutinas AutoLISP ejecutables.</p>', 'demo-note' ),
			) ),
		), array( '_element_id' => 'recursos' ) ),

		mep_container( 'contacto', 'section wrap contact-grid', array(
			mep_container( 'contacto-copy', 'contact-copy', array(
				mep_heading( 'contacto-h', 'Hablemos de<br>tu proyecto' ),
				mep_text( 'contacto-t', '<p>Cuéntanos qué necesitas coordinar y qué disciplinas participan. Ese es el punto de partida.</p>' ),
				mep_text( 'contacto-note', '<p>Sitio de práctica: las consultas se guardan en este WordPress local y no llegan a una empresa real.</p>', 'demo-note' ),
				mep_image( 'contacto-img', 942, 'contact-photo' ),
			) ),
			mep_shortcode( 'contacto-form', '[mep_contact_form]', 'reveal' ),
		), array( '_element_id' => 'contacto' ) ),
	);
}

/* ---------- Utilitarios ---------- */
function mep_utilities_elements() {
	return array(
		mep_container( 'u-hero', 'catalog-hero wrap', array(
			mep_container( 'u-hero-copy', 'catalog-hero__copy', array(
				mep_heading( 'u-h1', 'Orden para<br>tus planos', 'h1', '' ),
				mep_text( 'u-t', '<p>Fichas de utilitarios para organizar la documentación y definir tareas repetitivas antes de automatizarlas.</p>', '' ),
				mep_text( 'u-note', '<p>Catálogo de demostración. No incluye rutinas AutoLISP ejecutables.</p>', 'demo-note' ),
			) ),
			mep_image( 'u-img', 618, 'catalog-hero__image' ),
		) ),
		mep_container( 'u-catalog', 'section wrap', array(
			mep_container( 'u-head', 'section-heading', array(
				mep_heading( 'u-h2', 'Encuentra un recurso', 'h2', '' ),
				mep_text( 'u-head-t', '<p>Fichas de muestra organizadas por disciplina. Descarga directa, sin registro.</p>', '' ),
			) ),
			mep_shortcode( 'u-list', '[mep_utilities]' ),
		), array( '_element_id' => 'catalogo' ) ),
	);
}

/* ---------- guardar ---------- */
function mep_save_page( $slug, $title, $excerpt, array $elements, $force ) {
	$page = get_page_by_path( $slug );
	$id   = $page ? $page->ID : wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => $title, 'post_name' => $slug, 'post_excerpt' => $excerpt ), true );
	if ( is_wp_error( $id ) || ! $id ) {
		WP_CLI::error( "No se pudo crear la página «{$title}»." );
	}
	if ( $page && ! $force && get_post_meta( $id, '_elementor_data', true ) ) {
		WP_CLI::log( "«{$title}» ya tiene contenido Elementor; no se toca (usa force para reconstruir)." );
		return $id;
	}
	// A page without Elementor data is the mep-core seed placeholder: its long seed title would stay in admin and <title>.
	wp_update_post( array( 'ID' => $id, 'post_title' => $title, 'post_excerpt' => $excerpt ) );
	update_post_meta( $id, '_wp_page_template', 'default' );
	update_post_meta( $id, '_elementor_edit_mode', 'builder' );
	$document = \Elementor\Plugin::instance()->documents->get( $id, false );
	if ( ! $document || false === $document->save( array( 'elements' => $elements, 'settings' => array( 'hide_title' => 'yes' ) ) ) ) {
		WP_CLI::error( "Elementor no guardó «{$title}» (ID $id). Revisa que el usuario pueda editar páginas." );
	}
	if ( ! get_post_meta( $id, '_elementor_data', true ) ) {
		WP_CLI::error( "«{$title}» quedó sin datos Elementor (ID $id)." );
	}
	WP_CLI::success( "«{$title}» guardada con Elementor (ID $id)." );
	return $id;
}

// The theme owns typography and colour: Elementor's default fonts/colours stay off.
update_option( 'elementor_disable_color_schemes', 'yes' );
update_option( 'elementor_disable_typography_schemes', 'yes' );
update_option( 'elementor_cpt_support', array( 'page', 'post' ) );

$home = mep_save_page( 'inicio', 'Inicio', 'Coordinación de instalaciones eléctricas, sanitarias, mecánicas y estructuras. Sitio de demostración de una consultora MEP en Perú.', mep_home_elements(), $mep_force );
mep_save_page( 'utilitarios', 'Utilitarios', 'Fichas de utilitarios para planos, filtrables por disciplina y con descarga directa. Material de demostración.', mep_utilities_elements(), $mep_force );

update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', $home );
\Elementor\Plugin::instance()->files_manager->clear_cache();

<?php
/**
 * Asigna fotografías de referencia a los proyectos DEMO de mep-core que aún no tienen imagen destacada.
 * No necesita Elementor. Es idempotente: no cambia proyectos que ya tienen imagen ni duplica medios.
 *
 * Uso: wp eval-file content/media/project-photos.php
 *
 * Las fotos (Unsplash vía Picsum, ver docs/PHOTO-CREDITS.md) son referencias arquitectónicas, no obras de la
 * consultora; el texto alternativo (content/media/photo-alts.php) describe la foto y lo dice. Se reemplazan desde Proyectos MEP → Imagen destacada.
 */
defined( 'ABSPATH' ) || exit;

require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once __DIR__ . '/photo-alts.php';

/** Same title as content/elementor/build-pages.php, so both scripts reuse one attachment per photo. */
function mep_photo_attachment( $photo ) {
	$title = 'Referencia arquitectónica ' . $photo;
	$found = get_posts( array( 'post_type' => 'attachment', 'title' => $title, 'numberposts' => 1, 'post_status' => 'inherit', 'fields' => 'ids' ) );
	if ( $found ) {
		mep_photo_refresh_alt( (int) $found[0], $photo );
		return (int) $found[0];
	}
	$source = get_stylesheet_directory() . "/assets/images/architecture-$photo.jpg";
	if ( ! is_readable( $source ) ) {
		return 0;
	}
	$tmp = wp_tempnam( basename( $source ) );
	copy( $source, $tmp );
	$id = media_handle_sideload( array( 'name' => basename( $source ), 'tmp_name' => $tmp ), 0, $title );
	if ( is_wp_error( $id ) ) {
		return 0;
	}
	mep_photo_refresh_alt( $id, $photo );
	return (int) $id;
}

$photos   = array( '1081', '942', '887', '618', '954', '620' );
$projects = get_posts(
	array(
		'post_type'   => 'mep_project',
		'post_status' => 'publish',
		'numberposts' => -1,
		'orderby'     => array( 'menu_order' => 'ASC', 'ID' => 'ASC' ),
		'meta_key'    => '_mep_is_demo',
		'meta_value'  => '1',
	)
);

$assigned = 0;
foreach ( $projects as $index => $project ) {
	if ( has_post_thumbnail( $project ) ) {
		// A photo imported by this script keeps its image; only its generic alt is upgraded.
		$thumb = (int) get_post_thumbnail_id( $project );
		if ( preg_match( '/^Referencia arquitectónica (\d+)$/u', get_the_title( $thumb ), $match ) ) {
			mep_photo_refresh_alt( $thumb, $match[1] );
		}
		continue;
	}
	$attachment = mep_photo_attachment( $photos[ $index % count( $photos ) ] );
	if ( $attachment && set_post_thumbnail( $project, $attachment ) ) {
		$assigned++;
	}
}

WP_CLI::success( sprintf( '%d proyectos demo con foto de referencia asignada (%d revisados).', $assigned, count( $projects ) ) );

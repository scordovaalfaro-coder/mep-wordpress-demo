<?php
/**
 * Texto alternativo de las fotografías de referencia (assets/images/architecture-*.jpg).
 * Lo comparten content/elementor/build-pages.php y content/media/project-photos.php.
 *
 * Describe la foto y aclara que es una referencia arquitectónica, no una obra de la consultora.
 * Un texto escrito a mano en Medios no se toca: solo se reemplaza el vacío o el genérico anterior.
 */
defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'mep_photo_alt' ) ) {
	function mep_photo_alt( $photo ) {
		$alts = array(
			'618'  => 'Cubierta de vidrio y estructura metálica, referencia arquitectónica',
			'620'  => 'Puente en arco sobre el agua con un ciclista, referencia arquitectónica',
			'887'  => 'Fachada blanca de viviendas con balcones repetidos, referencia arquitectónica',
			'942'  => 'Volúmenes de un edificio de hormigón, referencia arquitectónica',
			'954'  => 'Detalle de un acceso y una escalera en arquitectura blanca, referencia arquitectónica',
			'1081' => 'Encuentro de planos y volúmenes en una fachada blanca, referencia arquitectónica',
		);
		return isset( $alts[ (string) $photo ] ) ? $alts[ (string) $photo ] : 'Fotografía de referencia arquitectónica';
	}

	/** Sets the descriptive alt unless an editor already wrote one. */
	function mep_photo_refresh_alt( $attachment_id, $photo ) {
		$current = trim( (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) );
		$generic = 'Fotografía de referencia arquitectónica; no corresponde a una obra de la consultora.';
		if ( '' === $current || $generic === $current ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', mep_photo_alt( $photo ) );
		}
	}
}

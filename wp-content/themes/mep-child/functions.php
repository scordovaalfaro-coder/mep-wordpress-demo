<?php
/** Public presentation only. Persistence, permissions and REST routes belong to mep-core. */
defined( 'ABSPATH' ) || exit;

function mep_child_setup() {
	load_child_theme_textdomain( 'mep-child', get_stylesheet_directory() . '/languages' );
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'custom-logo', array( 'height' => 80, 'width' => 240, 'flex-height' => true, 'flex-width' => true ) );
	add_theme_support( 'html5', array( 'search-form', 'comment-form', 'comment-list', 'gallery', 'caption', 'style', 'script' ) );
	register_nav_menus( array( 'mep_primary' => __( 'Navegación principal MEP', 'mep-child' ) ) );
}
add_action( 'after_setup_theme', 'mep_child_setup', 20 );

/** Native Customizer fields keep footer copy editable without Elementor Pro. */
function mep_child_copy_defaults() {
	return array(
		'mep_footer_title'       => __( "Un proyecto.\nUna visión compartida.", 'mep-child' ),
		'mep_footer_copy'        => __( 'Coordinación de instalaciones y estructuras para entender la edificación como un conjunto.', 'mep-child' ),
		'mep_footer_note'        => __( 'Consultora MEP · Demo. Proyecto de práctica con casos conceptuales.', 'mep-child' ),
		'mep_newsletter_heading' => __( 'Recursos para tus planos', 'mep-child' ),
		'mep_newsletter_copy'    => __( 'Novedades sobre documentación y utilitarios. Sin suscripción automática al enviar una consulta.', 'mep-child' ),
	);
}

function mep_child_copy( $key ) {
	$defaults = mep_child_copy_defaults();
	if ( ! array_key_exists( $key, $defaults ) ) {
		return '';
	}
	$value = get_theme_mod( $key, $defaults[ $key ] );
	return is_string( $value ) ? sanitize_textarea_field( $value ) : $defaults[ $key ];
}

function mep_child_customize( $customizer ) {
	$customizer->add_section( 'mep_footer', array( 'title' => __( 'MEP · Pie de página', 'mep-child' ), 'priority' => 160 ) );
	$labels = array(
		'mep_footer_title'       => __( 'Título del pie (admite saltos de línea)', 'mep-child' ),
		'mep_footer_copy'        => __( 'Descripción del pie', 'mep-child' ),
		'mep_footer_note'        => __( 'Nota de demostración o contexto', 'mep-child' ),
		'mep_newsletter_heading' => __( 'Título de la suscripción', 'mep-child' ),
		'mep_newsletter_copy'    => __( 'Descripción de la suscripción', 'mep-child' ),
	);
	foreach ( mep_child_copy_defaults() as $key => $default ) {
		$customizer->add_setting( $key, array( 'type' => 'theme_mod', 'default' => $default, 'capability' => 'edit_theme_options', 'transport' => 'refresh', 'sanitize_callback' => 'sanitize_textarea_field' ) );
		$customizer->add_control( $key, array( 'label' => $labels[ $key ], 'section' => 'mep_footer', 'type' => 'mep_newsletter_heading' === $key ? 'text' : 'textarea' ) );
	}
}
add_action( 'customize_register', 'mep_child_customize' );

/** Match core.mjs: validate the whole input before removing formatting; never infer a country. */
function mep_child_international_digits( $value ) {
	if ( ! is_string( $value ) ) {
		return '';
	}
	$text = trim( $value );
	if ( ! preg_match( '/^\+?[0-9\s().-]+$/u', $text ) ) {
		return '';
	}
	$digits = preg_replace( '/[\s().-]/u', '', $text );
	$digits = 0 === strpos( $digits, '+' ) ? substr( $digits, 1 ) : $digits;
	return preg_match( '/^[1-9][0-9]{7,14}$/', $digits ) ? $digits : '';
}

/** Public contact options come only from mep-core (MEP_Settings, CONTRACTS.md §2.3); the filter allows an override. */
function mep_child_contact() {
	$defaults = array( 'whatsapp' => '', 'phone' => '', 'message' => '' );
	if ( class_exists( 'MEP_Settings' ) ) {
		$public   = MEP_Settings::get_public_contact_data();
		$defaults = array(
			'whatsapp' => ! empty( $public['has_whatsapp'] ) ? (string) $public['whatsapp_number'] : '',
			'phone'    => ! empty( $public['has_phone'] ) ? (string) $public['phone_tel'] : '',
			'message'  => (string) $public['whatsapp_message'],
		);
	}
	$contact = apply_filters( 'mep_frontend_contact', $defaults );
	$contact = is_array( $contact ) ? wp_parse_args( $contact, $defaults ) : $defaults;
	$wa      = mep_child_international_digits( $contact['whatsapp'] );
	$phone   = mep_child_international_digits( $contact['phone'] );
	return array(
		'whatsapp' => $wa,
		'phone'    => $phone ? '+' . $phone : '',
		'message'  => is_scalar( $contact['message'] ) ? sanitize_textarea_field( (string) $contact['message'] ) : '',
	);
}

/** The delivery mode is mep-core's `mail_mode` setting; the theme never upgrades it to an external provider. */
function mep_child_mode() {
	$mode = 'local';
	if ( class_exists( 'MEP_Settings' ) ) {
		$settings = MEP_Settings::get_all();
		$mode     = isset( $settings['mail_mode'] ) ? $settings['mail_mode'] : 'local';
	}
	return in_array( $mode, array( 'local', 'brevo' ), true ) ? $mode : 'local';
}

function mep_child_assets() {
	$directory = get_stylesheet_directory();
	$uri       = get_stylesheet_directory_uri();
	$version   = wp_get_theme()->get( 'Version' );
	wp_enqueue_style( 'mep-child', get_stylesheet_uri(), array(), $version );
	$css_version = file_exists( $directory . '/assets/site.css' ) ? (string) filemtime( $directory . '/assets/site.css' ) : $version;
	$js_version  = file_exists( $directory . '/assets/app.js' ) ? (string) filemtime( $directory . '/assets/app.js' ) : $version;
	$site_deps   = array( 'mep-child' );
	// Between Elementor's CSS and site.css: neutralises container/widget defaults so the theme rules apply as in the static design.
	if ( did_action( 'elementor/loaded' ) && file_exists( $directory . '/assets/elementor.css' ) ) {
		wp_enqueue_style( 'mep-elementor', $uri . '/assets/elementor.css', array( 'mep-child' ), (string) filemtime( $directory . '/assets/elementor.css' ) );
		$site_deps[] = 'mep-elementor';
	}
	wp_enqueue_style( 'mep-site', $uri . '/assets/site.css', $site_deps, $css_version );
	wp_enqueue_script( 'mep-app', $uri . '/assets/app.js', array(), $js_version, true );
	$contact = mep_child_contact();
	$config  = array_merge(
		array( 'mode' => mep_child_mode(), 'apiBase' => esc_url_raw( rest_url( 'mep/v1/' ) ) ),
		$contact
	);
	wp_add_inline_script( 'mep-app', 'window.MEP_CONFIG = ' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
}
add_action( 'wp_enqueue_scripts', 'mep_child_assets', 30 );

/** The design lives in site.css: Hello's reset, boxed header/footer and description tag, and Elementor's Google Fonts, would compete with it. */
add_filter( 'hello_elementor_enqueue_style', '__return_false' );
add_filter( 'hello_elementor_enqueue_theme_style', '__return_false' );
add_filter( 'hello_elementor_header_footer', '__return_false' );
add_filter( 'hello_elementor_description_meta_tag', '__return_false' );
add_filter( 'elementor/frontend/print_google_fonts', '__return_false' );

/**
 * Elementor's element cache keeps the rendered Image widgets (alt included) for up to 24 h and only clears it
 * when a page is saved. Clear it when an alt text changes in Media, so the published pages show the new text.
 */
function mep_child_flush_element_cache( $meta_id, $object_id, $meta_key ) {
	if ( '_wp_attachment_image_alt' === $meta_key && did_action( 'elementor/loaded' ) ) {
		delete_post_meta_by_key( '_elementor_element_cache' );
	}
}
add_action( 'added_post_meta', 'mep_child_flush_element_cache', 10, 3 );
add_action( 'updated_post_meta', 'mep_child_flush_element_cache', 10, 3 );
add_action( 'deleted_post_meta', 'mep_child_flush_element_cache', 10, 3 );

/** The public copy is Spanish whatever the admin locale is; without the es_* language pack WordPress would print lang="en-US". */
add_filter( 'language_attributes', function ( $output ) {
	if ( is_admin() || 0 === strpos( determine_locale(), 'es' ) ) {
		return $output;
	}
	return preg_replace( '/\blang="[^"]*"/', 'lang="es"', $output );
} );

/** Mark only our external script as a module; leave the preceding config script classic. */
function mep_child_module_script( $tag, $handle ) {
	if ( 'mep-app' !== $handle ) {
		return $tag;
	}
	return preg_replace_callback(
		'/<script\b[^>]*\bsrc\s*=[^>]*>/i',
		function ( $matches ) {
			$opening = preg_replace( '/\s+type\s*=\s*([\"\'])[^\"\']*\1/i', '', $matches[0] );
			return preg_replace( '/^<script\b/i', '<script type="module"', $opening, 1 );
		},
		$tag
	);
}
add_filter( 'script_loader_tag', 'mep_child_module_script', 10, 2 );

function mep_child_discipline_label( $slug ) {
	$labels = array(
		'iiee'        => __( 'Eléctricas', 'mep-child' ),
		'iiss'        => __( 'Sanitarias', 'mep-child' ),
		'iimm'        => __( 'Mecánicas', 'mep-child' ),
		'estructuras' => __( 'Estructuras', 'mep-child' ),
	);
	return isset( $labels[ $slug ] ) ? $labels[ $slug ] : __( 'Multidisciplinar', 'mep-child' );
}

function mep_child_menu_fallback() {
	$links = array(
		'servicios' => __( 'Disciplinas', 'mep-child' ),
		'proyectos' => __( 'Proyectos', 'mep-child' ),
	);
	foreach ( $links as $anchor => $label ) {
		echo '<li><a href="' . esc_url( home_url( '/#' . $anchor ) ) . '">' . esc_html( $label ) . '</a></li>';
	}
	echo '<li><a href="' . esc_url( home_url( '/utilitarios/' ) ) . '">' . esc_html__( 'Utilitarios', 'mep-child' ) . '</a></li>';
}

/** Presentational shortcode for the conceptual plan, placed in Elementor with a Shortcode widget: part="controls" or part="plan". */
add_shortcode( 'mep_layer_plan', function ( $atts ) {
	$atts = shortcode_atts( array( 'part' => 'all' ), $atts, 'mep_layer_plan' );
	ob_start();
	get_template_part( 'mep/layer-plan', null, array( 'part' => sanitize_key( $atts['part'] ) ) );
	return ob_get_clean();
} );

/** Pages get an excerpt box: it is the editable meta description (skipped if an SEO plugin is active). */
add_action( 'init', function () {
	add_post_type_support( 'page', 'excerpt' );
} );

add_action( 'wp_head', function () {
	if ( defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' ) ) {
		return;
	}
	$description = is_singular() && has_excerpt() ? get_the_excerpt() : get_bloginfo( 'description' );
	$description = trim( wp_strip_all_tags( (string) $description ) );
	if ( '' !== $description ) {
		echo '<meta name="description" content="' . esc_attr( wp_html_excerpt( $description, 160, '' ) ) . "\">\n";
	}
}, 2 );

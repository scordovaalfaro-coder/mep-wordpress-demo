<?php
/**
 * Plugin Name: Consultora MEP Core (Contratos, Datos y Endpoints)
 * Description: Lógica de negocio, tipos de contenido (mep_project, mep_utility), shortcodes con resolvedor de vistas, formularios REST (local/Brevo) y descargas seguras para Consultora MEP · Demo.
 * Version: 1.0.0
 * Author: Bryan Córdova
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * License: GPL-2.0-or-later
 * Text Domain: mep-core
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'MEP_CORE_VERSION', '1.0.0' );
define( 'MEP_CORE_PATH', plugin_dir_path( __FILE__ ) );
define( 'MEP_CORE_URL', plugin_dir_url( __FILE__ ) );

require_once MEP_CORE_PATH . 'includes/class-mep-db.php';
require_once MEP_CORE_PATH . 'includes/class-mep-content.php';
require_once MEP_CORE_PATH . 'includes/class-mep-settings.php';
require_once MEP_CORE_PATH . 'includes/class-mep-mailer.php';
require_once MEP_CORE_PATH . 'includes/class-mep-rest.php';
require_once MEP_CORE_PATH . 'includes/class-mep-shortcodes.php';
require_once MEP_CORE_PATH . 'includes/class-mep-seed.php';

/**
 * Activación del plugin: crea tablas privadas, registra CPTs/taxonomías y opciones por defecto.
 */
function mep_core_activate(): void {
    MEP_DB::install();
    MEP_Settings::ensure_defaults();
    MEP_Content::register_all();
    flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'mep_core_activate' );

/**
 * Inicialización de módulos del plugin.
 */
function mep_core_init(): void {
    MEP_DB::maybe_upgrade();
    MEP_Settings::ensure_defaults();
    MEP_Content::init();
    MEP_Settings::init();
    MEP_Mailer::init();
    MEP_REST::init();
    MEP_Shortcodes::init();
}
add_action( 'plugins_loaded', 'mep_core_init' );

/**
 * Garantiza noindex en el entorno local para evitar indexación accidental.
 */
add_filter(
    'wp_robots',
    function ( array $robots ): array {
        $env = getenv( 'MEP_ENV' ) ?: 'local';
        $host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
        if ( 'local' === $env || str_contains( $host, '127.0.0.1' ) || str_contains( $host, 'localhost' ) ) {
            $robots['noindex']  = true;
            $robots['nofollow'] = true;
        }
        return $robots;
    },
    99
);

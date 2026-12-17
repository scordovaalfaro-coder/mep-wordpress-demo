<?php
/**
 * Registro de los 5 shortcodes del contrato v1 y resolvedor seguro de vistas hacia mep-child/mep/*.php:
 * - [mep_projects]
 * - [mep_utilities]
 * - [mep_contact_form]
 * - [mep_newsletter_form]
 * - [mep_contact_links]
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class MEP_Shortcodes {

    /**
     * Lista blanca estricta de vistas permitidas (nunca acepta rutas arbitrarias).
     */
    public const ALLOWED_VIEWS = array(
        'projects',
        'utilities',
        'contact-form',
        'newsletter-form',
        'contact-links',
    );

    public static function init(): void {
        add_shortcode( 'mep_projects', array( __CLASS__, 'shortcode_projects' ) );
        add_shortcode( 'mep_utilities', array( __CLASS__, 'shortcode_utilities' ) );
        add_shortcode( 'mep_contact_form', array( __CLASS__, 'shortcode_contact_form' ) );
        add_shortcode( 'mep_newsletter_form', array( __CLASS__, 'shortcode_newsletter_form' ) );
        add_shortcode( 'mep_contact_links', array( __CLASS__, 'shortcode_contact_links' ) );
    }

    /**
     * Resuelve de forma segura una vista en wp-content/themes/mep-child/mep/{view}.php
     * o usa el fallback semántico de diagnóstico del plugin si el tema hijo aún no la provee.
     */
    public static function render_view( string $view_name, array $context = array() ): string {
        if ( ! in_array( $view_name, self::ALLOWED_VIEWS, true ) ) {
            return '';
        }

        $theme_candidate = trailingslashit( get_stylesheet_directory() ) . 'mep/' . $view_name . '.php';
        $plugin_fallback = MEP_CORE_PATH . 'views/' . $view_name . '.php';

        $target_file = '';
        if ( is_file( $theme_candidate ) && is_readable( $theme_candidate ) ) {
            $real_theme_dir  = realpath( get_stylesheet_directory() );
            $real_theme_file = realpath( $theme_candidate );
            if ( $real_theme_dir && $real_theme_file && str_starts_with( $real_theme_file, $real_theme_dir . DIRECTORY_SEPARATOR ) ) {
                $target_file = $real_theme_file;
            }
        }

        if ( '' === $target_file && is_file( $plugin_fallback ) && is_readable( $plugin_fallback ) ) {
            $target_file = $plugin_fallback;
        }

        if ( '' === $target_file ) {
            return '';
        }

        ob_start();
        extract( $context, EXTR_SKIP );
        include $target_file;
        return (string) ob_get_clean();
    }

    public static function shortcode_projects( $atts = array() ): string {
        $atts = shortcode_atts(
            array(
                'discipline' => '',
                'limit'      => 6,
            ),
            (array) $atts,
            'mep_projects'
        );

        $discipline = sanitize_key( (string) $atts['discipline'] );
        $limit      = max( 1, min( 24, (int) $atts['limit'] ) );
        $projects   = MEP_Content::get_published_projects( $discipline, $limit );

        return self::render_view(
            'projects',
            array(
                'projects'        => $projects,
                'disciplines'     => MEP_Content::DISCIPLINES,
                'active_filter'   => $discipline,
                'is_empty'        => empty( $projects ),
                'shortcode_atts'  => $atts,
            )
        );
    }

    public static function shortcode_utilities( $atts = array() ): string {
        $atts = shortcode_atts(
            array(
                'discipline' => '',
                'limit'      => 12,
            ),
            (array) $atts,
            'mep_utilities'
        );

        $req_disc   = isset( $_GET['discipline'] ) ? sanitize_key( wp_unslash( $_GET['discipline'] ) ) : sanitize_key( (string) $atts['discipline'] );
        $req_search = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
        $limit      = max( 1, min( 50, (int) $atts['limit'] ) );

        $all_published = MEP_Content::get_published_utilities( '', '', 1 );
        $utilities     = MEP_Content::get_published_utilities( $req_search, $req_disc, $limit );

        return self::render_view(
            'utilities',
            array(
                'utilities'         => $utilities,
                'disciplines'       => MEP_Content::DISCIPLINES,
                'active_discipline' => $req_disc,
                'search_query'      => $req_search,
                'has_any_published' => ! empty( $all_published ),
                'has_results'       => ! empty( $utilities ),
                'shortcode_atts'    => $atts,
            )
        );
    }

    public static function shortcode_contact_form( $atts = array() ): string {
        $settings = MEP_Settings::get_all();
        return self::render_view(
            'contact-form',
            array(
                'form_config' => array(
                    'endpoint'         => rest_url( 'mep/v1/contact' ),
                    'form_token'       => MEP_REST::generate_form_token( 'contact' ),
                    'disciplines'      => MEP_Content::DISCIPLINES,
                    'privacy_text'     => (string) $settings['privacy_policy_text'],
                    'marketing_text'   => (string) $settings['marketing_consent_text'],
                    'consent_version'  => (string) $settings['consent_version'],
                    'mail_mode'        => (string) $settings['mail_mode'],
                    'is_demo'          => ! empty( $settings['is_demo'] ),
                ),
            )
        );
    }

    public static function shortcode_newsletter_form( $atts = array() ): string {
        $settings = MEP_Settings::get_all();
        return self::render_view(
            'newsletter-form',
            array(
                'form_config' => array(
                    'endpoint'        => rest_url( 'mep/v1/newsletter' ),
                    'form_token'      => MEP_REST::generate_form_token( 'newsletter' ),
                    'marketing_text'  => (string) $settings['marketing_consent_text'],
                    'consent_version' => (string) $settings['consent_version'],
                    'mail_mode'       => (string) $settings['mail_mode'],
                    'is_demo'         => ! empty( $settings['is_demo'] ),
                ),
            )
        );
    }

    public static function shortcode_contact_links( $atts = array() ): string {
        $atts = shortcode_atts(
            array(
                'variant' => 'floating', // 'floating' o 'inline'
            ),
            (array) $atts,
            'mep_contact_links'
        );

        return self::render_view(
            'contact-links',
            array(
                'contact' => MEP_Settings::get_public_contact_data(),
                'variant' => sanitize_key( (string) $atts['variant'] ),
            )
        );
    }
}

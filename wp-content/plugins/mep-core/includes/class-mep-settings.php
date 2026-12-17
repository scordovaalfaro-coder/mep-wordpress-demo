<?php
/**
 * Configuración única de contacto, modo de correo (local/brevo), versión de consentimiento
 * y visor administrativo privado de consultas/suscripciones con reintento controlado.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class MEP_Settings {

    public const OPTION_KEY = 'mep_settings';

    public static function defaults(): array {
        $env_mode = getenv( 'MEP_MAIL_MODE' );
        $mode     = in_array( $env_mode, array( 'local', 'brevo' ), true ) ? $env_mode : 'local';

        return array(
            'brand_name'             => 'Consultora MEP · Demo',
            'logo_attachment_id'     => 0,
            'phone_display'          => '+51 (01) 500-0000 (Demo)',
            'phone_tel'              => '+5115000000',
            'whatsapp_number'        => '51999000000',
            'whatsapp_message'       => 'Hola, deseo realizar una consulta sobre ingeniería y coordinación MEP (Demo).',
            'public_email'           => 'contacto@consultora-mep.demo.local',
            'address'                => 'Av. Ingeniería 240, San Isidro, Lima - Perú (Ubicación Demo)',
            'utilities_page_url'     => '/utilitarios',
            'fallback_contact_url'   => '#contacto',
            'mail_mode'              => $mode,
            'notify_admin_email'     => 'admin@consultora-mep.demo.local',
            'consent_version'        => 'v1.0-2026-10',
            'privacy_policy_text'    => 'Acepto el tratamiento de mis datos personales para atender esta consulta técnica (Demo v1.0).',
            'marketing_consent_text' => 'Deseo recibir novedades técnicas y avisos de utilitarios MEP (Opcional, Demo v1.0).',
            'rate_limit_max'         => 5,
            'rate_limit_window'      => 300,
            'header_template_id'     => 0,
            'footer_template_id'     => 0,
            'is_demo'                => 1,
        );
    }

    public static function ensure_defaults(): void {
        $current = get_option( self::OPTION_KEY, null );
        if ( ! is_array( $current ) ) {
            update_option( self::OPTION_KEY, self::defaults(), false );
        } else {
            $merged = array_merge( self::defaults(), $current );
            if ( $merged !== $current ) {
                update_option( self::OPTION_KEY, $merged, false );
            }
        }
    }

    public static function get_all(): array {
        $saved = get_option( self::OPTION_KEY, array() );
        if ( ! is_array( $saved ) ) {
            $saved = array();
        }
        return array_merge( self::defaults(), $saved );
    }

    /**
     * Devuelve los enlaces de contacto normalizados desde la única fuente de configuración.
     * Si faltan números configurados, deshabilita tel:/wa.me y ofrece alternativa de contacto.
     */
    public static function get_public_contact_data(): array {
        $s            = self::get_all();
        $phone_digits = preg_replace( '/[^0-9+]/', '', (string) $s['phone_tel'] );
        $wa_digits    = preg_replace( '/[^0-9]/', '', (string) $s['whatsapp_number'] );
        $wa_msg       = trim( (string) $s['whatsapp_message'] );

        $has_phone    = strlen( preg_replace( '/[^0-9]/', '', $phone_digits ) ) >= 6;
        $has_whatsapp = strlen( $wa_digits ) >= 8;

        $wa_href = '';
        if ( $has_whatsapp ) {
            $wa_href = 'https://wa.me/' . rawurlencode( $wa_digits );
            if ( '' !== $wa_msg ) {
                $wa_href .= '?text=' . rawurlencode( $wa_msg );
            }
        }

        $logo_id  = (int) $s['logo_attachment_id'];
        $logo_url = $logo_id > 0 ? (string) wp_get_attachment_image_url( $logo_id, 'medium' ) : '';

        return array(
            'brand_name'           => (string) $s['brand_name'],
            'logo_attachment_id'   => $logo_id,
            'logo_url'             => $logo_url,
            'phone_display'        => $has_phone ? (string) $s['phone_display'] : '',
            'phone_tel'            => $has_phone ? $phone_digits : '',
            'tel_href'             => $has_phone ? 'tel:' . $phone_digits : '',
            'has_phone'            => $has_phone,
            'whatsapp_number'      => $has_whatsapp ? $wa_digits : '',
            'whatsapp_message'     => $wa_msg,
            'whatsapp_href'        => $wa_href,
            'has_whatsapp'         => $has_whatsapp,
            'public_email'         => sanitize_email( (string) $s['public_email'] ),
            'address'              => (string) $s['address'],
            'utilities_url'        => (string) $s['utilities_page_url'],
            'fallback_contact_url' => (string) $s['fallback_contact_url'],
            'header_template_id'   => (int) $s['header_template_id'],
            'footer_template_id'   => (int) $s['footer_template_id'],
            'is_demo'              => ! empty( $s['is_demo'] ),
        );
    }

    public static function init(): void {
        add_action( 'admin_menu', array( __CLASS__, 'register_admin_menus' ) );
        add_action( 'admin_post_mep_save_settings', array( __CLASS__, 'handle_save_settings' ) );
        add_action( 'admin_post_mep_retry_submission', array( __CLASS__, 'handle_retry_submission' ) );
        add_action( 'admin_post_mep_run_seed', array( __CLASS__, 'handle_run_seed' ) );
    }

    public static function register_admin_menus(): void {
        add_menu_page(
            __( 'Consultora MEP · Ajustes', 'mep-core' ),
            __( 'Consultora MEP', 'mep-core' ),
            'manage_options',
            'mep-settings',
            array( __CLASS__, 'render_settings_page' ),
            'dashicons-admin-generic',
            26
        );

        add_submenu_page(
            'mep-settings',
            __( 'Configuración de Contacto y Correo', 'mep-core' ),
            __( 'Configuración', 'mep-core' ),
            'manage_options',
            'mep-settings',
            array( __CLASS__, 'render_settings_page' )
        );

        add_submenu_page(
            'mep-settings',
            __( 'Consultas y Suscripciones Recibidas', 'mep-core' ),
            __( 'Registros y Reintentos', 'mep-core' ),
            'manage_options',
            'mep-submissions',
            array( __CLASS__, 'render_submissions_page' )
        );
    }

    public static function handle_save_settings(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'No tienes permisos para modificar esta configuración.', 'mep-core' ), 403 );
        }
        check_admin_referer( 'mep_save_settings_action', 'mep_settings_nonce' );

        $current = self::get_all();
        $mode    = isset( $_POST['mail_mode'] ) ? sanitize_text_field( wp_unslash( $_POST['mail_mode'] ) ) : 'local';
        if ( ! in_array( $mode, array( 'local', 'brevo' ), true ) ) {
            $mode = 'local';
        }

        $updated = array(
            'brand_name'             => isset( $_POST['brand_name'] ) ? sanitize_text_field( wp_unslash( $_POST['brand_name'] ) ) : $current['brand_name'],
            'logo_attachment_id'     => isset( $_POST['logo_attachment_id'] ) ? absint( $_POST['logo_attachment_id'] ) : 0,
            'phone_display'          => isset( $_POST['phone_display'] ) ? sanitize_text_field( wp_unslash( $_POST['phone_display'] ) ) : '',
            'phone_tel'              => isset( $_POST['phone_tel'] ) ? preg_replace( '/[^0-9+]/', '', sanitize_text_field( wp_unslash( $_POST['phone_tel'] ) ) ) : '',
            'whatsapp_number'        => isset( $_POST['whatsapp_number'] ) ? preg_replace( '/[^0-9]/', '', sanitize_text_field( wp_unslash( $_POST['whatsapp_number'] ) ) ) : '',
            'whatsapp_message'       => isset( $_POST['whatsapp_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['whatsapp_message'] ) ) : '',
            'public_email'           => isset( $_POST['public_email'] ) ? sanitize_email( wp_unslash( $_POST['public_email'] ) ) : '',
            'address'                => isset( $_POST['address'] ) ? sanitize_text_field( wp_unslash( $_POST['address'] ) ) : '',
            'utilities_page_url'     => isset( $_POST['utilities_page_url'] ) ? sanitize_text_field( wp_unslash( $_POST['utilities_page_url'] ) ) : '/utilitarios',
            'fallback_contact_url'   => isset( $_POST['fallback_contact_url'] ) ? sanitize_text_field( wp_unslash( $_POST['fallback_contact_url'] ) ) : '#contacto',
            'mail_mode'              => $mode,
            'notify_admin_email'     => isset( $_POST['notify_admin_email'] ) ? sanitize_email( wp_unslash( $_POST['notify_admin_email'] ) ) : $current['notify_admin_email'],
            'consent_version'        => isset( $_POST['consent_version'] ) ? sanitize_text_field( wp_unslash( $_POST['consent_version'] ) ) : $current['consent_version'],
            'privacy_policy_text'    => isset( $_POST['privacy_policy_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['privacy_policy_text'] ) ) : $current['privacy_policy_text'],
            'marketing_consent_text' => isset( $_POST['marketing_consent_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['marketing_consent_text'] ) ) : $current['marketing_consent_text'],
            'rate_limit_max'         => isset( $_POST['rate_limit_max'] ) ? max( 1, min( 100, absint( $_POST['rate_limit_max'] ) ) ) : 5,
            'rate_limit_window'      => isset( $_POST['rate_limit_window'] ) ? max( 30, min( 3600, absint( $_POST['rate_limit_window'] ) ) ) : 300,
            'header_template_id'     => isset( $_POST['header_template_id'] ) ? absint( $_POST['header_template_id'] ) : 0,
            'footer_template_id'     => isset( $_POST['footer_template_id'] ) ? absint( $_POST['footer_template_id'] ) : 0,
            'is_demo'                => isset( $_POST['is_demo'] ) ? 1 : 0,
        );

        update_option( self::OPTION_KEY, $updated, false );
        wp_safe_redirect( add_query_arg( array( 'page' => 'mep-settings', 'updated' => '1' ), admin_url( 'admin.php' ) ) );
        exit;
    }

    public static function handle_retry_submission(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'No tienes permisos para reintentar envíos.', 'mep-core' ), 403 );
        }
        $id = isset( $_POST['submission_id'] ) ? absint( $_POST['submission_id'] ) : 0;
        check_admin_referer( 'mep_retry_submission_' . $id, 'mep_retry_nonce' );

        $force_uncertain = ! empty( $_POST['force_uncertain'] );
        $result          = MEP_Mailer::retry_submission_by_admin( $id, $force_uncertain );

        wp_safe_redirect(
            add_query_arg(
                array(
                    'page'         => 'mep-submissions',
                    'retry_status' => rawurlencode( (string) ( $result['delivery_status'] ?? 'error' ) ),
                ),
                admin_url( 'admin.php' )
            )
        );
        exit;
    }

    public static function handle_run_seed(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'No tienes permisos para ejecutar el seed.', 'mep-core' ), 403 );
        }
        check_admin_referer( 'mep_run_seed_action', 'mep_seed_nonce' );
        MEP_Seed::run();
        wp_safe_redirect( add_query_arg( array( 'page' => 'mep-settings', 'seeded' => '1' ), admin_url( 'admin.php' ) ) );
        exit;
    }

    public static function render_settings_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $s = self::get_all();
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Consultora MEP · Configuración Única de Contacto y Correo', 'mep-core' ); ?></h1>
            <?php if ( isset( $_GET['updated'] ) ) : ?>
                <div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Configuración guardada correctamente.', 'mep-core' ); ?></p></div>
            <?php endif; ?>
            <?php if ( isset( $_GET['seeded'] ) ) : ?>
                <div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Datos de demostración verificados/sembrados de forma idempotente (sin sobrescribir ediciones).', 'mep-core' ); ?></p></div>
            <?php endif; ?>

            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="mep_save_settings" />
                <?php wp_nonce_field( 'mep_save_settings_action', 'mep_settings_nonce' ); ?>

                <h2><?php esc_html_e( '1. Identidad y Canales de Contacto (Fuente Única para Footer y Botón Flotante)', 'mep-core' ); ?></h2>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="brand_name"><?php esc_html_e( 'Nombre de marca visible', 'mep-core' ); ?></label></th>
                        <td><input type="text" id="brand_name" name="brand_name" value="<?php echo esc_attr( $s['brand_name'] ); ?>" class="regular-text" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="phone_display"><?php esc_html_e( 'Teléfono visible', 'mep-core' ); ?></label></th>
                        <td><input type="text" id="phone_display" name="phone_display" value="<?php echo esc_attr( $s['phone_display'] ); ?>" class="regular-text" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="phone_tel"><?php esc_html_e( 'Teléfono para llamada directa (tel:)', 'mep-core' ); ?></label></th>
                        <td><input type="text" id="phone_tel" name="phone_tel" value="<?php echo esc_attr( $s['phone_tel'] ); ?>" class="regular-text" placeholder="+5115000000" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="whatsapp_number"><?php esc_html_e( 'Número de WhatsApp (solo dígitos con código de país)', 'mep-core' ); ?></label></th>
                        <td><input type="text" id="whatsapp_number" name="whatsapp_number" value="<?php echo esc_attr( $s['whatsapp_number'] ); ?>" class="regular-text" placeholder="51999000000" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="whatsapp_message"><?php esc_html_e( 'Mensaje predeterminado de WhatsApp', 'mep-core' ); ?></label></th>
                        <td><textarea id="whatsapp_message" name="whatsapp_message" rows="2" class="large-text"><?php echo esc_textarea( $s['whatsapp_message'] ); ?></textarea></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="public_email"><?php esc_html_e( 'Correo público en el sitio', 'mep-core' ); ?></label></th>
                        <td><input type="email" id="public_email" name="public_email" value="<?php echo esc_attr( $s['public_email'] ); ?>" class="regular-text" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="address"><?php esc_html_e( 'Dirección física / Ubicación', 'mep-core' ); ?></label></th>
                        <td><input type="text" id="address" name="address" value="<?php echo esc_attr( $s['address'] ); ?>" class="large-text" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="utilities_page_url"><?php esc_html_e( 'Ruta a la subpágina de Utilitarios', 'mep-core' ); ?></label></th>
                        <td><input type="text" id="utilities_page_url" name="utilities_page_url" value="<?php echo esc_attr( $s['utilities_page_url'] ); ?>" class="regular-text" /></td>
                    </tr>
                </table>

                <h2><?php esc_html_e( '2. Modo de Correo, Consentimiento y Protección Antispam', 'mep-core' ); ?></h2>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="mail_mode"><?php esc_html_e( 'Modo de entrega de correo', 'mep-core' ); ?></label></th>
                        <td>
                            <select id="mail_mode" name="mail_mode">
                                <option value="local" <?php selected( 'local', $s['mail_mode'] ); ?>><?php esc_html_e( 'local (Por defecto: guarda en BD y captura en Mailpit local sin salir a internet)', 'mep-core' ); ?></option>
                                <option value="brevo" <?php selected( 'brevo', $s['mail_mode'] ); ?>><?php esc_html_e( 'brevo (Usa API v3 de Brevo configurada en variables de entorno; falla explícito si falta API Key)', 'mep-core' ); ?></option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="notify_admin_email"><?php esc_html_e( 'Correo interno para notificaciones de consultas', 'mep-core' ); ?></label></th>
                        <td><input type="email" id="notify_admin_email" name="notify_admin_email" value="<?php echo esc_attr( $s['notify_admin_email'] ); ?>" class="regular-text" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="consent_version"><?php esc_html_e( 'Versión vigente del texto de consentimiento', 'mep-core' ); ?></label></th>
                        <td><input type="text" id="consent_version" name="consent_version" value="<?php echo esc_attr( $s['consent_version'] ); ?>" class="regular-text" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="privacy_policy_text"><?php esc_html_e( 'Texto de consentimiento de privacidad (Contacto)', 'mep-core' ); ?></label></th>
                        <td><textarea id="privacy_policy_text" name="privacy_policy_text" rows="2" class="large-text"><?php echo esc_textarea( $s['privacy_policy_text'] ); ?></textarea></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="marketing_consent_text"><?php esc_html_e( 'Texto de consentimiento de marketing (Newsletter / Opcional)', 'mep-core' ); ?></label></th>
                        <td><textarea id="marketing_consent_text" name="marketing_consent_text" rows="2" class="large-text"><?php echo esc_textarea( $s['marketing_consent_text'] ); ?></textarea></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="rate_limit_max"><?php esc_html_e( 'Límite de envíos por ventana (Antispam)', 'mep-core' ); ?></label></th>
                        <td>
                            <input type="number" id="rate_limit_max" name="rate_limit_max" value="<?php echo esc_attr( (string) $s['rate_limit_max'] ); ?>" class="small-text" min="1" max="100" />
                            <span><?php esc_html_e( 'solicitudes cada', 'mep-core' ); ?></span>
                            <input type="number" id="rate_limit_window" name="rate_limit_window" value="<?php echo esc_attr( (string) $s['rate_limit_window'] ); ?>" class="small-text" min="30" max="3600" />
                            <span><?php esc_html_e( 'segundos por IP.', 'mep-core' ); ?></span>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Modo demostración global', 'mep-core' ); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="is_demo" value="1" <?php checked( 1, (int) $s['is_demo'] ); ?> />
                                <?php esc_html_e( 'Sitio en modo demostración (Consultora MEP · Demo).', 'mep-core' ); ?>
                            </label>
                        </td>
                    </tr>
                </table>

                <?php submit_button( __( 'Guardar Configuración', 'mep-core' ) ); ?>
            </form>

            <hr />
            <h2><?php esc_html_e( 'Sembrado Idempotente de Contenido Demo', 'mep-core' ); ?></h2>
            <p><?php esc_html_e( 'Crea o verifica las 4 disciplinas, los 6 proyectos demo y los 5 utilitarios demo sin borrar ni sobrescribir cambios existentes.', 'mep-core' ); ?></p>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="mep_run_seed" />
                <?php wp_nonce_field( 'mep_run_seed_action', 'mep_seed_nonce' ); ?>
                <?php submit_button( __( 'Ejecutar Seed Idempotente', 'mep-core' ), 'secondary' ); ?>
            </form>
        </div>
        <?php
    }

    public static function render_submissions_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $type   = isset( $_GET['filter_type'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_type'] ) ) : '';
        $status = isset( $_GET['filter_status'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_status'] ) ) : '';
        $rows   = MEP_DB::list_submissions( $type, $status, 100 );
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Registros de Consultas y Suscripciones (Estado de Persistencia vs Entrega)', 'mep-core' ); ?></h1>
            <p><?php esc_html_e( 'El estado de persistencia en BD (saved) se reporta por separado del estado de notificación/proveedor (notification_pending, local_captured, provider_accepted, uncertain_timeout).', 'mep-core' ); ?></p>

            <table class="widefat fixed striped">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Tipo</th>
                        <th>Email / Nombre</th>
                        <th>Servicio</th>
                        <th>Consentimientos</th>
                        <th>Persistencia BD</th>
                        <th>Modo / Estado de Entrega</th>
                        <th>Intentos / Último Aviso</th>
                        <th>Acción Administrativa</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ( empty( $rows ) ) : ?>
                        <tr><td colspan="9"><?php esc_html_e( 'Aún no hay registros almacenados.', 'mep-core' ); ?></td></tr>
                    <?php else : ?>
                        <?php foreach ( $rows as $row ) : ?>
                            <tr>
                                <td>#<?php echo esc_html( (string) $row['id'] ); ?><br /><small><code><?php echo esc_html( substr( (string) $row['request_id'], 0, 8 ) ); ?>…</code></small></td>
                                <td><strong><?php echo esc_html( (string) $row['submission_type'] ); ?></strong></td>
                                <td>
                                    <?php echo esc_html( (string) $row['email'] ); ?>
                                    <?php if ( ! empty( $row['name'] ) ) : ?>
                                        <br /><small><?php echo esc_html( (string) $row['name'] ); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo esc_html( (string) ( $row['service_slug'] ?: '—' ) ); ?></td>
                                <td>
                                    Privacidad: <?php echo (int) $row['privacy_consent'] ? 'Sí' : 'No'; ?><br />
                                    Marketing: <?php echo (int) $row['marketing_consent'] ? 'Sí' : 'No'; ?><br />
                                    <small><?php echo esc_html( (string) $row['consent_version'] ); ?></small>
                                </td>
                                <td><code><?php echo esc_html( (string) $row['persistence_status'] ); ?></code></td>
                                <td>
                                    Modo: <strong><?php echo esc_html( (string) $row['delivery_mode'] ); ?></strong><br />
                                    Estado: <code><?php echo esc_html( (string) $row['delivery_status'] ); ?></code>
                                </td>
                                <td>
                                    Intentos: <?php echo esc_html( (string) $row['delivery_attempts'] ); ?>
                                    <?php if ( ! empty( $row['last_error'] ) ) : ?>
                                        <br /><small style="color:#b32d2e;"><?php echo esc_html( (string) $row['last_error'] ); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ( ! in_array( $row['delivery_status'], array( 'local_captured', 'provider_accepted' ), true ) ) : ?>
                                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                                            <input type="hidden" name="action" value="mep_retry_submission" />
                                            <input type="hidden" name="submission_id" value="<?php echo esc_attr( (string) $row['id'] ); ?>" />
                                            <?php wp_nonce_field( 'mep_retry_submission_' . (int) $row['id'], 'mep_retry_nonce' ); ?>
                                            <?php if ( 'uncertain_timeout' === $row['delivery_status'] ) : ?>
                                                <label style="display:block;margin-bottom:4px;">
                                                    <input type="checkbox" name="force_uncertain" value="1" required />
                                                    <small><?php esc_html_e( 'Confirmar reenvío tras timeout incierto', 'mep-core' ); ?></small>
                                                </label>
                                            <?php endif; ?>
                                            <button type="submit" class="button button-small"><?php esc_html_e( 'Reintentar envío', 'mep-core' ); ?></button>
                                        </form>
                                    <?php else : ?>
                                        <span><?php esc_html_e( 'Completado', 'mep-core' ); ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }
}

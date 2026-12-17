<?php
/**
 * Endpoints REST públicos bajo el namespace mep/v1:
 * - POST /wp-json/mep/v1/contact
 * - POST /wp-json/mep/v1/newsletter
 * - GET  /wp-json/mep/v1/download/{id}
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class MEP_REST {

    public const NAMESPACE = 'mep/v1';
    public const MAX_BODY_BYTES = 16384; // 16 KB máx.

    public static function init(): void {
        add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
    }

    public static function register_routes(): void {
        register_rest_route(
            self::NAMESPACE,
            '/contact',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( __CLASS__, 'handle_contact' ),
                'permission_callback' => '__return_true',
            )
        );

        register_rest_route(
            self::NAMESPACE,
            '/newsletter',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( __CLASS__, 'handle_newsletter' ),
                'permission_callback' => '__return_true',
            )
        );

        register_rest_route(
            self::NAMESPACE,
            '/download/(?P<id>\d+)',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( __CLASS__, 'handle_download' ),
                'permission_callback' => '__return_true',
                'args'                => array(
                    'id' => array(
                        'required'          => true,
                        'validate_callback' => function ( $param ): bool {
                            return is_numeric( $param ) && (int) $param > 0;
                        },
                    ),
                ),
            )
        );
    }

    /**
     * Genera un token HMAC temporal por ventana de 12 horas para el formulario.
     * Como indica MEP-01, no sustituye el control antispam ni la autorización en servidor.
     */
    public static function generate_form_token( string $form_type ): string {
        $window = (int) floor( time() / ( 12 * 3600 ) );
        return hash_hmac( 'sha256', $form_type . ':' . $window, wp_salt( 'auth' ) );
    }

    public static function verify_form_token( string $form_type, string $token ): bool {
        if ( '' === $token ) {
            return false;
        }
        $current_window = (int) floor( time() / ( 12 * 3600 ) );
        $expected_curr  = hash_hmac( 'sha256', $form_type . ':' . $current_window, wp_salt( 'auth' ) );
        $expected_prev  = hash_hmac( 'sha256', $form_type . ':' . ( $current_window - 1 ), wp_salt( 'auth' ) );

        return hash_equals( $expected_curr, $token ) || hash_equals( $expected_prev, $token );
    }

    private static function get_client_ip(): string {
        $ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '127.0.0.1';
        return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '127.0.0.1';
    }

    private static function is_valid_uuid( string $uuid ): bool {
        return (bool) preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $uuid );
    }

    private static function normalize_email( string $raw ): string {
        $trimmed = strtolower( trim( $raw ) );
        if ( preg_match( '/[\r\n]/', $trimmed ) ) {
            return '';
        }
        return $trimmed;
    }

    private static function sanitize_plain_field( string $raw ): string {
        $stripped = wp_strip_all_tags( $raw );
        $stripped = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string) $stripped );
        return trim( (string) $stripped );
    }

    private static function error_response( int $status, string $code, string $message, array $field_errors = array() ): WP_REST_Response {
        $payload = array(
            'ok'      => false,
            'code'    => $code,
            'message' => $message,
        );
        if ( ! empty( $field_errors ) ) {
            $payload['field_errors'] = $field_errors;
        }
        return new WP_REST_Response( $payload, $status );
    }

    /**
     * Construye el mensaje honesto separando persistencia (saved) y estado de notificación/proveedor.
     */
    private static function build_honest_message( string $type, string $mode, string $delivery_status, bool $replay ): string {
        if ( $replay ) {
            return __( 'Solicitud ya registrada previamente (respuesta idempotente sin duplicación).', 'mep-core' );
        }
        if ( 'contact' === $type ) {
            if ( 'local' === $mode && 'local_captured' === $delivery_status ) {
                return __( 'Consulta guardada en la base de datos local y notificación capturada en el buzón de pruebas (Mailpit).', 'mep-core' );
            }
            if ( 'brevo' === $mode && 'provider_accepted' === $delivery_status ) {
                return __( 'Consulta guardada en la base de datos y solicitud de notificación aceptada por el proveedor (Brevo).', 'mep-core' );
            }
            return __( 'Consulta recibida y guardada en la base de datos. La notificación por correo quedó pendiente de envío y podrá reintentarse desde administración.', 'mep-core' );
        }

        // Newsletter
        if ( 'local' === $mode && 'local_captured' === $delivery_status ) {
            return __( 'Suscripción de prueba registrada localmente y confirmación capturada en Mailpit (sin alta en lista externa).', 'mep-core' );
        }
        if ( 'brevo' === $mode && 'provider_accepted' === $delivery_status ) {
            return __( 'Consentimiento registrado y solicitud de suscripción aceptada por el proveedor (Brevo).', 'mep-core' );
        }
        return __( 'Suscripción y consentimiento guardados localmente. La sincronización de correo quedó pendiente de envío.', 'mep-core' );
    }

    /**
     * POST /wp-json/mep/v1/contact
     */
    public static function handle_contact( WP_REST_Request $request ): WP_REST_Response {
        $raw_body = (string) $request->get_body();
        if ( strlen( $raw_body ) > self::MAX_BODY_BYTES ) {
            return self::error_response( 400, 'payload_too_large', __( 'El cuerpo de la solicitud supera el límite permitido.', 'mep-core' ) );
        }

        $params   = $request->get_json_params();
        if ( ! is_array( $params ) ) {
            $params = $request->get_body_params();
        }
        if ( ! is_array( $params ) ) {
            return self::error_response( 400, 'invalid_json', __( 'Formato de solicitud inválido.', 'mep-core' ) );
        }

        // 1. Honeypot antispam: rechazo sin guardar ni notificar
        $honeypot = isset( $params['website'] ) ? trim( (string) $params['website'] ) : '';
        if ( '' !== $honeypot ) {
            return self::error_response( 400, 'spam_detected', __( 'Solicitud rechazada por el filtro antispam.', 'mep-core' ) );
        }

        // 2. Token de formulario
        $form_token = isset( $params['form_token'] ) ? trim( (string) $params['form_token'] ) : '';
        if ( ! self::verify_form_token( 'contact', $form_token ) ) {
            return self::error_response( 403, 'invalid_form_token', __( 'El token del formulario expiró o no es válido. Recarga la página e inténtalo de nuevo.', 'mep-core' ) );
        }

        // 3. Validación de campos antes de tocar BD
        $field_errors      = array();
        $request_id        = isset( $params['request_id'] ) ? strtolower( trim( (string) $params['request_id'] ) ) : '';
        $name              = isset( $params['name'] ) ? self::sanitize_plain_field( (string) $params['name'] ) : '';
        $email             = isset( $params['email'] ) ? self::normalize_email( (string) $params['email'] ) : '';
        $phone             = isset( $params['phone'] ) ? self::sanitize_plain_field( (string) $params['phone'] ) : '';
        $service           = isset( $params['service'] ) ? strtolower( trim( (string) $params['service'] ) ) : '';
        $message           = isset( $params['message'] ) ? self::sanitize_plain_field( (string) $params['message'] ) : '';
        $privacy_consent   = ! empty( $params['privacy_consent'] ) && true === filter_var( $params['privacy_consent'], FILTER_VALIDATE_BOOLEAN );
        $marketing_consent = ! empty( $params['marketing_consent'] ) && true === filter_var( $params['marketing_consent'], FILTER_VALIDATE_BOOLEAN );

        if ( ! self::is_valid_uuid( $request_id ) ) {
            $field_errors['request_id'] = __( 'Identificador de solicitud (UUID) inválido.', 'mep-core' );
        }
        $name_len = mb_strlen( $name );
        if ( $name_len < 2 || $name_len > 100 ) {
            $field_errors['name'] = __( 'El nombre debe tener entre 2 y 100 caracteres.', 'mep-core' );
        }
        if ( '' === $email || strlen( $email ) > 254 || ! is_email( $email ) ) {
            $field_errors['email'] = __( 'Ingresa un correo electrónico válido (máx. 254 caracteres).', 'mep-core' );
        }
        if ( '' !== $phone && ( mb_strlen( $phone ) > 30 || ! preg_match( '/^[0-9+()\-\s.]{6,30}$/', $phone ) ) ) {
            $field_errors['phone'] = __( 'El teléfono contiene caracteres inválidos o supera los 30 caracteres.', 'mep-core' );
        }
        if ( '' !== $service && ! array_key_exists( $service, MEP_Content::DISCIPLINES ) ) {
            $field_errors['service'] = __( 'La especialidad seleccionada no es válida.', 'mep-core' );
        }
        $msg_len = mb_strlen( $message );
        if ( $msg_len < 10 || $msg_len > 3000 ) {
            $field_errors['message'] = __( 'El mensaje debe tener entre 10 y 3000 caracteres.', 'mep-core' );
        }
        if ( ! $privacy_consent ) {
            $field_errors['privacy_consent'] = __( 'Debes aceptar la política de privacidad para enviar la consulta.', 'mep-core' );
        }

        if ( ! empty( $field_errors ) ) {
            return self::error_response( 422, 'validation_error', __( 'Revisa los campos marcados antes de continuar.', 'mep-core' ), $field_errors );
        }

        // 4. Comprobar idempotencia por request_id ANTES de consumir cuota de rate limit
        $payload_hash = hash(
            'sha256',
            wp_json_encode(
                array(
                    'type'      => 'contact',
                    'name'      => $name,
                    'email'     => $email,
                    'phone'     => $phone,
                    'service'   => $service,
                    'message'   => $message,
                    'privacy'   => $privacy_consent,
                    'marketing' => $marketing_consent,
                )
            )
        );

        $existing = MEP_DB::get_by_request_id( $request_id );
        if ( is_array( $existing ) ) {
            if ( ! hash_equals( (string) $existing['payload_hash'], $payload_hash ) ) {
                return self::error_response(
                    409,
                    'request_id_conflict',
                    __( 'El identificador request_id ya fue utilizado con datos distintos.', 'mep-core' )
                );
            }
            return new WP_REST_Response(
                array(
                    'ok'      => true,
                    'data'    => array(
                        'id'                 => (int) $existing['id'],
                        'request_id'         => (string) $existing['request_id'],
                        'persistence_status' => (string) $existing['persistence_status'],
                        'delivery_mode'      => (string) $existing['delivery_mode'],
                        'delivery_status'    => (string) $existing['delivery_status'],
                        'marketing_opt_in'   => (bool) $existing['marketing_consent'],
                        'idempotent_replay'  => true,
                    ),
                    'message' => self::build_honest_message( 'contact', (string) $existing['delivery_mode'], (string) $existing['delivery_status'], true ),
                ),
                200
            );
        }

        // 5. Rate Limit por IP
        $settings = MEP_Settings::get_all();
        $ip       = self::get_client_ip();
        if ( ! MEP_DB::consume_rate_limit( 'contact:' . $ip, (int) $settings['rate_limit_max'], (int) $settings['rate_limit_window'] ) ) {
            return self::error_response( 429, 'rate_limit_exceeded', __( 'Has superado el límite de envíos permitidos. Espera unos minutos antes de reintentar.', 'mep-core' ) );
        }

        // 6. Persistir en BD y despachar correo por separado
        $mode          = (string) $settings['mail_mode'];
        $submission_id = MEP_DB::insert_submission(
            array(
                'request_id'        => $request_id,
                'submission_type'   => 'contact',
                'payload_hash'      => $payload_hash,
                'name'              => $name,
                'email'             => $email,
                'phone'             => $phone ?: null,
                'service_slug'      => $service ?: null,
                'message'           => $message,
                'privacy_consent'   => $privacy_consent,
                'marketing_consent' => $marketing_consent,
                'consent_version'   => (string) $settings['consent_version'],
                'consent_source'    => 'contact_form',
                'delivery_mode'     => $mode,
            )
        );

        if ( $submission_id <= 0 ) {
            return self::error_response( 500, 'persistence_failed', __( 'No se pudo guardar la consulta en la base de datos local.', 'mep-core' ) );
        }

        // Si el usuario marcó explícitamente marketing_consent en contacto, registramos también su alta de newsletter
        if ( $marketing_consent && ! MEP_DB::get_newsletter_by_email( $email ) ) {
            MEP_DB::insert_submission(
                array(
                    'request_id'        => wp_generate_uuid4(),
                    'submission_type'   => 'newsletter',
                    'payload_hash'      => hash( 'sha256', 'newsletter:' . $email ),
                    'email'             => $email,
                    'privacy_consent'   => true,
                    'marketing_consent' => true,
                    'consent_version'   => (string) $settings['consent_version'],
                    'consent_source'    => 'contact_form_opt_in',
                    'delivery_mode'     => $mode,
                )
            );
        }

        $dispatch        = MEP_Mailer::dispatch_submission( $submission_id );
        $delivery_status = (string) $dispatch['delivery_status'];

        // Si está en modo Brevo y falta configuración, reportar fallo explícito sin ocultar que se guardó en BD
        if ( 'failed_config' === $delivery_status ) {
            return new WP_REST_Response(
                array(
                    'ok'      => false,
                    'code'    => 'brevo_not_configured',
                    'data'    => array(
                        'id'                 => $submission_id,
                        'request_id'         => $request_id,
                        'persistence_status' => 'saved',
                        'delivery_mode'      => $mode,
                        'delivery_status'    => 'failed_config',
                    ),
                    'message' => __( 'La consulta quedó guardada en la base de datos local, pero el proveedor externo Brevo no está configurado.', 'mep-core' ),
                ),
                503
            );
        }

        return new WP_REST_Response(
            array(
                'ok'      => true,
                'data'    => array(
                    'id'                 => $submission_id,
                    'request_id'         => $request_id,
                    'persistence_status' => 'saved',
                    'delivery_mode'      => $mode,
                    'delivery_status'    => $delivery_status,
                    'marketing_opt_in'   => $marketing_consent,
                    'idempotent_replay'  => false,
                ),
                'message' => self::build_honest_message( 'contact', $mode, $delivery_status, false ),
            ),
            201
        );
    }

    /**
     * POST /wp-json/mep/v1/newsletter
     */
    public static function handle_newsletter( WP_REST_Request $request ): WP_REST_Response {
        $raw_body = (string) $request->get_body();
        if ( strlen( $raw_body ) > self::MAX_BODY_BYTES ) {
            return self::error_response( 400, 'payload_too_large', __( 'El cuerpo de la solicitud supera el límite permitido.', 'mep-core' ) );
        }

        $params = $request->get_json_params();
        if ( ! is_array( $params ) ) {
            $params = $request->get_body_params();
        }
        if ( ! is_array( $params ) ) {
            return self::error_response( 400, 'invalid_json', __( 'Formato de solicitud inválido.', 'mep-core' ) );
        }

        // 1. Honeypot
        $honeypot = isset( $params['website'] ) ? trim( (string) $params['website'] ) : '';
        if ( '' !== $honeypot ) {
            return self::error_response( 400, 'spam_detected', __( 'Solicitud rechazada por el filtro antispam.', 'mep-core' ) );
        }

        // 2. Token del formulario
        $form_token = isset( $params['form_token'] ) ? trim( (string) $params['form_token'] ) : '';
        if ( ! self::verify_form_token( 'newsletter', $form_token ) ) {
            return self::error_response( 403, 'invalid_form_token', __( 'El token del formulario expiró o no es válido.', 'mep-core' ) );
        }

        // 3. Validación de campos
        $field_errors      = array();
        $request_id        = isset( $params['request_id'] ) ? strtolower( trim( (string) $params['request_id'] ) ) : '';
        $email             = isset( $params['email'] ) ? self::normalize_email( (string) $params['email'] ) : '';
        $marketing_consent = ! empty( $params['marketing_consent'] ) && true === filter_var( $params['marketing_consent'], FILTER_VALIDATE_BOOLEAN );

        if ( ! self::is_valid_uuid( $request_id ) ) {
            $field_errors['request_id'] = __( 'Identificador de solicitud (UUID) inválido.', 'mep-core' );
        }
        if ( '' === $email || strlen( $email ) > 254 || ! is_email( $email ) ) {
            $field_errors['email'] = __( 'Ingresa un correo electrónico válido.', 'mep-core' );
        }
        if ( ! $marketing_consent ) {
            $field_errors['marketing_consent'] = __( 'Debes marcar el consentimiento explícito para suscribirte al boletín.', 'mep-core' );
        }

        if ( ! empty( $field_errors ) ) {
            return self::error_response( 422, 'validation_error', __( 'Revisa los datos de suscripción.', 'mep-core' ), $field_errors );
        }

        $payload_hash = hash(
            'sha256',
            wp_json_encode(
                array(
                    'type'      => 'newsletter',
                    'email'     => $email,
                    'marketing' => true,
                )
            )
        );

        // 4. Idempotencia por request_id
        $existing_by_req = MEP_DB::get_by_request_id( $request_id );
        if ( is_array( $existing_by_req ) ) {
            if ( ! hash_equals( (string) $existing_by_req['payload_hash'], $payload_hash ) ) {
                return self::error_response(
                    409,
                    'request_id_conflict',
                    __( 'El identificador request_id ya fue utilizado con otro correo o parámetros.', 'mep-core' )
                );
            }
            return new WP_REST_Response(
                array(
                    'ok'      => true,
                    'data'    => array(
                        'id'                 => (int) $existing_by_req['id'],
                        'request_id'         => (string) $existing_by_req['request_id'],
                        'persistence_status' => (string) $existing_by_req['persistence_status'],
                        'delivery_mode'      => (string) $existing_by_req['delivery_mode'],
                        'delivery_status'    => (string) $existing_by_req['delivery_status'],
                        'idempotent_replay'  => true,
                    ),
                    'message' => self::build_honest_message( 'newsletter', (string) $existing_by_req['delivery_mode'], (string) $existing_by_req['delivery_status'], true ),
                ),
                200
            );
        }

        // 5. Deduplicación por email normalizado (sin multiplicar registros)
        $existing_by_email = MEP_DB::get_newsletter_by_email( $email );
        if ( is_array( $existing_by_email ) ) {
            return new WP_REST_Response(
                array(
                    'ok'      => true,
                    'data'    => array(
                        'id'                 => (int) $existing_by_email['id'],
                        'request_id'         => $request_id,
                        'persistence_status' => (string) $existing_by_email['persistence_status'],
                        'delivery_mode'      => (string) $existing_by_email['delivery_mode'],
                        'delivery_status'    => (string) $existing_by_email['delivery_status'],
                        'idempotent_replay'  => true,
                        'already_subscribed' => true,
                    ),
                    'message' => __( 'Este correo ya se encuentra registrado en el boletín (sin duplicar suscripción).', 'mep-core' ),
                ),
                200
            );
        }

        // 6. Rate limit por IP
        $settings = MEP_Settings::get_all();
        $ip       = self::get_client_ip();
        if ( ! MEP_DB::consume_rate_limit( 'newsletter:' . $ip, (int) $settings['rate_limit_max'], (int) $settings['rate_limit_window'] ) ) {
            return self::error_response( 429, 'rate_limit_exceeded', __( 'Demasiados intentos de suscripción. Espera unos minutos.', 'mep-core' ) );
        }

        $mode          = (string) $settings['mail_mode'];
        $submission_id = MEP_DB::insert_submission(
            array(
                'request_id'        => $request_id,
                'submission_type'   => 'newsletter',
                'payload_hash'      => $payload_hash,
                'email'             => $email,
                'privacy_consent'   => true,
                'marketing_consent' => true,
                'consent_version'   => (string) $settings['consent_version'],
                'consent_source'    => 'newsletter_form',
                'delivery_mode'     => $mode,
            )
        );

        if ( $submission_id <= 0 ) {
            return self::error_response( 500, 'persistence_failed', __( 'No se pudo guardar la suscripción en la base de datos local.', 'mep-core' ) );
        }

        $dispatch        = MEP_Mailer::dispatch_submission( $submission_id );
        $delivery_status = (string) $dispatch['delivery_status'];

        if ( 'failed_config' === $delivery_status ) {
            return new WP_REST_Response(
                array(
                    'ok'      => false,
                    'code'    => 'brevo_not_configured',
                    'data'    => array(
                        'id'                 => $submission_id,
                        'request_id'         => $request_id,
                        'persistence_status' => 'saved',
                        'delivery_mode'      => $mode,
                        'delivery_status'    => 'failed_config',
                    ),
                    'message' => __( 'Suscripción guardada en la base de datos local, pero el proveedor Brevo no está configurado.', 'mep-core' ),
                ),
                503
            );
        }

        return new WP_REST_Response(
            array(
                'ok'      => true,
                'data'    => array(
                    'id'                 => $submission_id,
                    'request_id'         => $request_id,
                    'persistence_status' => 'saved',
                    'delivery_mode'      => $mode,
                    'delivery_status'    => $delivery_status,
                    'idempotent_replay'  => false,
                ),
                'message' => self::build_honest_message( 'newsletter', $mode, $delivery_status, false ),
            ),
            201
        );
    }

    /**
     * GET /wp-json/mep/v1/download/{id}
     * Valida y sirve como adjunto seguro el paquete del utilitario publicado.
     */
    public static function handle_download( WP_REST_Request $request ) {
        // Rechazar cualquier intento de enviar rutas o parámetros sospechosos en la query
        foreach ( array( 'path', 'file', 'url', 'src' ) as $forbidden_param ) {
            if ( null !== $request->get_param( $forbidden_param ) ) {
                return self::error_response( 400, 'forbidden_parameter', __( 'Solo se permite descargar por identificador numérico del utilitario.', 'mep-core' ) );
            }
        }

        $utility_id = (int) $request->get_param( 'id' );
        $resolved   = MEP_Content::resolve_utility_download_file( $utility_id );

        if ( empty( $resolved['ok'] ) ) {
            $status = (int) ( $resolved['status'] ?? 404 );
            $code   = (string) ( $resolved['code'] ?? 'file_unavailable' );
            return self::error_response(
                $status,
                $code,
                __( 'El archivo solicitado no está disponible o el utilitario no existe.', 'mep-core' )
            );
        }

        // En modo de pruebas funcionales (sin cortar el proceso PHP con exit), permite inspeccionar las cabeceras/metadatos
        if ( defined( 'MEP_TESTING_NO_STREAM_EXIT' ) && MEP_TESTING_NO_STREAM_EXIT ) {
            return new WP_REST_Response(
                array(
                    'ok'      => true,
                    'data'    => array(
                        'utility_id' => $utility_id,
                        'filename'   => $resolved['filename'],
                        'extension'  => $resolved['extension'],
                        'size_bytes' => $resolved['size'],
                    ),
                    'headers' => array(
                        'Content-Type'              => 'application/octet-stream',
                        'Content-Disposition'       => 'attachment; filename="' . $resolved['filename'] . '"',
                        'X-Content-Type-Options'    => 'nosniff',
                        'Content-Security-Policy'   => "default-src 'none'",
                    ),
                ),
                200
            );
        }

        nocache_headers();
        header( 'Content-Type: application/octet-stream' );
        header( 'Content-Disposition: attachment; filename="' . $resolved['filename'] . '"' );
        header( 'Content-Length: ' . (string) $resolved['size'] );
        header( 'X-Content-Type-Options: nosniff' );
        header( "Content-Security-Policy: default-src 'none'" );

        readfile( $resolved['path'] );
        exit;
    }
}

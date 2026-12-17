<?php
/**
 * Adaptador de notificaciones y marketing con dos modos explícitos:
 * - "local": captura notificaciones en Mailpit local sin conexiones externas.
 * - "brevo": usa la API oficial v3 de Brevo (/v3/smtp/email y /v3/contacts) del lado del servidor.
 *
 * Separa estrictamente "saved" (persistencia en BD) de "notification_pending", "local_captured",
 * "provider_accepted", "uncertain_timeout" y "failed_config". Nunca afirma "delivered".
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class MEP_Mailer {

    /**
     * Cliente HTTP inyectable para pruebas funcionales con dobles de HTTP.
     * Firma: fn(string $url, array $args): array|WP_Error
     *
     * @var callable|null
     */
    private static $http_client = null;

    /**
     * Permite simular fallo del servidor SMTP local (Mailpit caído) durante las pruebas funcionales.
     */
    private static bool $simulate_local_smtp_failure = false;

    public static function init(): void {
        add_action( 'phpmailer_init', array( __CLASS__, 'configure_local_smtp' ) );
    }

    public static function set_http_client( ?callable $client ): void {
        self::$http_client = $client;
    }

    public static function set_simulate_local_smtp_failure( bool $fail ): void {
        self::$simulate_local_smtp_failure = $fail;
    }

    /**
     * En modo local, enruta wp_mail hacia el contenedor/servicio Mailpit local sin salida exterior.
     */
    public static function configure_local_smtp( $phpmailer ): void {
        $settings = MEP_Settings::get_all();
        if ( 'local' !== $settings['mail_mode'] ) {
            return;
        }
        $host = getenv( 'MEP_SMTP_HOST' ) ?: 'mailpit';
        $port = (int) ( getenv( 'MEP_SMTP_PORT' ) ?: 1025 );

        $phpmailer->isSMTP();
        $phpmailer->Host       = $host;
        $phpmailer->Port       = $port;
        $phpmailer->SMTPAuth   = false;
        $phpmailer->SMTPSecure = '';
        $phpmailer->Timeout    = 5;
    }

    /**
     * Procesa la entrega de un registro ya persistido en la base de datos.
     */
    public static function dispatch_submission( int $submission_id, bool $is_manual_retry = false, bool $force_uncertain = false ): array {
        $row = MEP_DB::get_by_id( $submission_id );
        if ( ! $row ) {
            return array(
                'delivery_status'    => 'notification_pending',
                'provider_reference' => null,
                'error'              => 'submission_not_found',
            );
        }

        // Si un intento previo quedó en timeout incierto, NO se repite ciegamente salvo confirmación explícita del admin.
        if ( 'uncertain_timeout' === $row['delivery_status'] && ( ! $is_manual_retry || ! $force_uncertain ) ) {
            return array(
                'delivery_status'    => 'uncertain_timeout',
                'provider_reference' => $row['provider_reference'],
                'error'              => 'Envío previo con timeout incierto; requiere verificación administrativa antes de reenviar.',
            );
        }

        $settings = MEP_Settings::get_all();
        $mode     = (string) ( $row['delivery_mode'] ?: $settings['mail_mode'] );
        $attempts = (int) $row['delivery_attempts'] + 1;

        if ( 'brevo' === $mode ) {
            $result = self::dispatch_via_brevo( $row, $settings );
        } else {
            $result = self::dispatch_via_local( $row, $settings );
        }

        $total_attempts = $attempts + (int) ( $result['extra_attempts'] ?? 0 );
        MEP_DB::update_delivery_result(
            $submission_id,
            $result['delivery_status'],
            $total_attempts,
            $result['provider_reference'] ?? null,
            $result['error'] ?? null
        );

        return $result;
    }

    public static function retry_submission_by_admin( int $submission_id, bool $force_uncertain = false ): array {
        return self::dispatch_submission( $submission_id, true, $force_uncertain );
    }

    /**
     * Modo local: envía la notificación al buzón local Mailpit sin llamadas al proveedor externo.
     */
    private static function dispatch_via_local( array $row, array $settings ): array {
        if ( self::$simulate_local_smtp_failure ) {
            return array(
                'delivery_status'    => 'notification_pending',
                'provider_reference' => null,
                'error'              => 'Fallo de conexión con el buzón SMTP local (Mailpit no disponible).',
                'extra_attempts'     => 0,
            );
        }

        $admin_email = sanitize_email( (string) $settings['notify_admin_email'] ) ?: 'admin@consultora-mep.demo.local';
        $type        = (string) $row['submission_type'];

        if ( 'contact' === $type ) {
            $subject = sprintf( '[Consultora MEP · Demo] Nueva consulta técnica #%d (%s)', (int) $row['id'], (string) ( $row['service_slug'] ?: 'general' ) );
            $body    = sprintf(
                "Consulta registrada localmente (ID #%d - Request %s)
Nombre: %s
Email: %s
Teléfono: %s
Disciplina: %s
Consentimiento marketing: %s

Mensaje:
%s
",
                (int) $row['id'],
                (string) $row['request_id'],
                (string) $row['name'],
                (string) $row['email'],
                (string) ( $row['phone'] ?: 'No indicado' ),
                (string) ( $row['service_slug'] ?: 'No indicado' ),
                (int) $row['marketing_consent'] ? 'Sí (autorizado)' : 'No (solo responder consulta)',
                (string) $row['message']
            );
        } else {
            $subject = sprintf( '[Consultora MEP · Demo] Suscripción local a boletín #%d', (int) $row['id'] );
            $body    = sprintf(
                "Suscripción registrada en modo de prueba local (ID #%d - Request %s)
Email: %s
Versión de consentimiento: %s
",
                (int) $row['id'],
                (string) $row['request_id'],
                (string) $row['email'],
                (string) $row['consent_version']
            );
        }

        $sent = wp_mail( $admin_email, $subject, $body );
        if ( ! $sent ) {
            return array(
                'delivery_status'    => 'notification_pending',
                'provider_reference' => null,
                'error'              => 'wp_mail no pudo entregar el mensaje al buzón SMTP local.',
                'extra_attempts'     => 0,
            );
        }

        return array(
            'delivery_status'    => 'local_captured',
            'provider_reference' => 'mailpit-local-' . (int) $row['id'],
            'error'              => null,
            'extra_attempts'     => 0,
        );
    }

    /**
     * Modo Brevo:
     * - En "contact": envía correo transaccional vía POST https://api.brevo.com/v3/smtp/email.
     *   Solo si marketing_consent = 1 llama además a POST https://api.brevo.com/v3/contacts.
     * - En "newsletter": requiere marketing_consent = 1 y llama a POST https://api.brevo.com/v3/contacts.
     * - Sin configuración externa válida, falla explícitamente con failed_config (nunca simula éxito local).
     */
    private static function dispatch_via_brevo( array $row, array $settings ): array {
        $api_key      = trim( (string) ( getenv( 'MEP_BREVO_API_KEY' ) ?: '' ) );
        $sender_email = sanitize_email( (string) ( getenv( 'MEP_BREVO_SENDER_EMAIL' ) ?: $settings['public_email'] ) );
        $sender_name  = (string) ( getenv( 'MEP_BREVO_SENDER_NAME' ) ?: $settings['brand_name'] );
        $notify_email = sanitize_email( (string) ( getenv( 'MEP_BREVO_NOTIFY_EMAIL' ) ?: $settings['notify_admin_email'] ) );
        $list_id      = (int) ( getenv( 'MEP_BREVO_LIST_ID' ) ?: 0 );

        if ( '' === $api_key || '' === $sender_email ) {
            return array(
                'delivery_status'    => 'failed_config',
                'provider_reference' => null,
                'error'              => 'Modo Brevo activo pero falta configurar MEP_BREVO_API_KEY o MEP_BREVO_SENDER_EMAIL.',
                'extra_attempts'     => 0,
            );
        }

        $type = (string) $row['submission_type'];

        if ( 'contact' === $type ) {
            $tx_payload = array(
                'sender'      => array(
                    'name'  => $sender_name,
                    'email' => $sender_email,
                ),
                'to'          => array(
                    array( 'email' => $notify_email ),
                ),
                'replyTo'     => array(
                    'email' => (string) $row['email'],
                    'name'  => (string) $row['name'],
                ),
                'subject'     => sprintf( '[Consulta MEP #%d] %s', (int) $row['id'], (string) $row['name'] ),
                'textContent' => sprintf(
                    "Consulta técnica #%d
Nombre: %s
Email: %s
Teléfono: %s
Servicio: %s
Mensaje:
%s",
                    (int) $row['id'],
                    (string) $row['name'],
                    (string) $row['email'],
                    (string) ( $row['phone'] ?: '—' ),
                    (string) ( $row['service_slug'] ?: '—' ),
                    (string) $row['message']
                ),
            );

            $tx_res = self::call_brevo_endpoint( 'https://api.brevo.com/v3/smtp/email', $api_key, $tx_payload );
            if ( 'provider_accepted' !== $tx_res['delivery_status'] ) {
                return $tx_res;
            }

            // Una consulta NO suscribe a marketing a menos que marketing_consent sea verdadero
            if ( 1 === (int) $row['marketing_consent'] && $list_id > 0 ) {
                $contact_payload = array(
                    'email'         => (string) $row['email'],
                    'updateEnabled' => true,
                    'listIds'       => array( $list_id ),
                    'attributes'    => array(
                        'NOMBRE'          => (string) $row['name'],
                        'CONSENT_VERSION' => (string) $row['consent_version'],
                        'CONSENT_SOURCE'  => 'contact_opt_in',
                    ),
                );
                self::call_brevo_endpoint( 'https://api.brevo.com/v3/contacts', $api_key, $contact_payload );
            }

            return $tx_res;
        }

        // Flujo newsletter: alta en contactos de Brevo
        if ( 1 !== (int) $row['marketing_consent'] ) {
            return array(
                'delivery_status'    => 'notification_pending',
                'provider_reference' => null,
                'error'              => 'No se puede dar de alta en marketing sin marketing_consent explícito.',
                'extra_attempts'     => 0,
            );
        }

        $contact_payload = array(
            'email'         => (string) $row['email'],
            'updateEnabled' => true,
            'attributes'    => array(
                'CONSENT_VERSION' => (string) $row['consent_version'],
                'CONSENT_SOURCE'  => 'newsletter_form',
            ),
        );
        if ( $list_id > 0 ) {
            $contact_payload['listIds'] = array( $list_id );
        }

        return self::call_brevo_endpoint( 'https://api.brevo.com/v3/contacts', $api_key, $contact_payload );
    }

    /**
     * Realiza la llamada HTTP hacia Brevo con máx. 1 reintento acotado para 429 o 5xx,
     * pero SIN reintentar ciegamente si ocurre un timeout de lectura tras enviar la solicitud.
     */
    private static function call_brevo_endpoint( string $url, string $api_key, array $payload ): array {
        $args = array(
            'method'  => 'POST',
            'timeout' => 8,
            'headers' => array(
                'accept'       => 'application/json',
                'content-type' => 'application/json',
                'api-key'      => $api_key,
            ),
            'body'    => wp_json_encode( $payload ),
        );

        $extra_attempts = 0;
        $max_retries    = 1;

        for ( $attempt = 0; $attempt <= $max_retries; $attempt++ ) {
            if ( $attempt > 0 ) {
                $extra_attempts++;
            }

            $response = null !== self::$http_client
                ? call_user_func( self::$http_client, $url, $args )
                : wp_remote_post( $url, $args );

            if ( is_wp_error( $response ) ) {
                $err_msg = $response->get_error_message();
                // Si es timeout, el proveedor pudo haber procesado el envío: no repetir ciegamente
                if ( stripos( $err_msg, 'timed out' ) !== false || stripos( $err_msg, 'timeout' ) !== false ) {
                    return array(
                        'delivery_status'    => 'uncertain_timeout',
                        'provider_reference' => null,
                        'error'              => 'Timeout esperando respuesta de Brevo; no se reintenta automáticamente para evitar duplicados.',
                        'extra_attempts'     => $extra_attempts,
                    );
                }

                if ( $attempt < $max_retries ) {
                    continue;
                }

                return array(
                    'delivery_status'    => 'notification_pending',
                    'provider_reference' => null,
                    'error'              => 'Error de red al conectar con Brevo: ' . $err_msg,
                    'extra_attempts'     => $extra_attempts,
                );
            }

            $status_code = (int) wp_remote_retrieve_response_code( $response );
            $raw_body    = (string) wp_remote_retrieve_body( $response );
            $decoded     = json_decode( $raw_body, true );

            if ( $status_code >= 200 && $status_code < 300 ) {
                $ref = 'brevo-accepted';
                if ( is_array( $decoded ) ) {
                    if ( ! empty( $decoded['messageId'] ) ) {
                        $ref = (string) $decoded['messageId'];
                    } elseif ( ! empty( $decoded['id'] ) ) {
                        $ref = 'contact-' . (string) $decoded['id'];
                    }
                }
                return array(
                    'delivery_status'    => 'provider_accepted',
                    'provider_reference' => $ref,
                    'error'              => null,
                    'extra_attempts'     => $extra_attempts,
                );
            }

            // 429 o 5xx permiten 1 reintento acotado
            if ( ( 429 === $status_code || $status_code >= 500 ) && $attempt < $max_retries ) {
                continue;
            }

            if ( 401 === $status_code || 403 === $status_code ) {
                return array(
                    'delivery_status'    => 'failed_config',
                    'provider_reference' => null,
                    'error'              => sprintf( 'Brevo rechazó las credenciales (HTTP %d).', $status_code ),
                    'extra_attempts'     => $extra_attempts,
                );
            }

            return array(
                'delivery_status'    => 'notification_pending',
                'provider_reference' => null,
                'error'              => sprintf( 'Brevo devolvió HTTP %d.', $status_code ),
                'extra_attempts'     => $extra_attempts,
            );
        }

        return array(
            'delivery_status'    => 'notification_pending',
            'provider_reference' => null,
            'error'              => 'No se pudo completar el envío a Brevo tras los reintentos acotados.',
            'extra_attempts'     => $extra_attempts,
        );
    }
}

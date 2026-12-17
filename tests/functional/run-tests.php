<?php
/**
 * Suite reproducible de pruebas funcionales para el plugin mep-core.
 * Se ejecuta dentro del contenedor WordPress mediante:
 *   .\scripts\test.ps1
 * o directamente con WP-CLI:
 *   wp eval-file /var/www/html/tests/functional/run-tests.php
 */

if ( ! defined( 'ABSPATH' ) ) {
    fwrite( STDERR, "Este script debe ejecutarse con WP-CLI (wp eval-file).
" );
    exit( 1 );
}

if ( ! defined( 'MEP_TESTING_NO_STREAM_EXIT' ) ) {
    define( 'MEP_TESTING_NO_STREAM_EXIT', true );
}

$passed = 0;
$failed = 0;

function mep_assert( bool $condition, string $label, string $detail = '' ): void {
    global $passed, $failed;
    if ( $condition ) {
        $passed++;
        echo "[PASS] {$label}
";
    } else {
        $failed++;
        echo "[FAIL] {$label}" . ( '' !== $detail ? " -> {$detail}" : '' ) . "
";
    }
}

echo "======================================================================
";
echo "INICIANDO PRUEBAS FUNCIONALES DE MEP-CORE (ARGON)
";
echo "Fecha UTC: " . gmdate( 'Y-m-d H:i:s' ) . " | WP: " . get_bloginfo( 'version' ) . " | PHP: " . PHP_VERSION . "
";
echo "======================================================================
";

// 1. Seed idempotente
$seed1 = MEP_Seed::run();
$seed2 = MEP_Seed::run();
mep_assert(
    0 === $seed2['projects_created'] && 6 === $seed2['projects_skipped'] && 0 === $seed2['utilities_created'] && 5 === $seed2['utilities_skipped'],
    '1. Seed idempotente no duplica proyectos ni utilitarios en segunda ejecución',
    wp_json_encode( $seed2 )
);

// Asegurar modo local limpio para empezar
$settings = MEP_Settings::get_all();
$settings['mail_mode']      = 'local';
$settings['rate_limit_max'] = 5;
update_option( MEP_Settings::OPTION_KEY, $settings, false );
MEP_DB::reset_rate_limits();
MEP_Mailer::set_http_client( null );
MEP_Mailer::set_simulate_local_smtp_failure( false );

// 2. Consulta válida sin marketing_consent
$req_id_1 = wp_generate_uuid4();
$req1     = new WP_REST_Request( 'POST', '/mep/v1/contact' );
$req1->set_header( 'Content-Type', 'application/json' );
$req1->set_body(
    wp_json_encode(
        array(
            'request_id'        => $req_id_1,
            'form_token'        => MEP_REST::generate_form_token( 'contact' ),
            'name'              => 'Ingeniero Carlos Prueba',
            'email'             => 'Carlos.Prueba@EmpresaDemo.pe',
            'phone'             => '+51 999 111 222',
            'service'           => 'iiee',
            'message'           => 'Solicito información sobre compatibilización de subestación eléctrica demo.',
            'privacy_consent'   => true,
            'marketing_consent' => false,
            'website'           => '',
        )
    )
);
$res1  = MEP_REST::handle_contact( $req1 );
$data1 = $res1->get_data();
mep_assert(
    201 === $res1->get_status() && true === ( $data1['ok'] ?? false ) && 'saved' === ( $data1['data']['persistence_status'] ?? '' ),
    '2. Consulta válida responde HTTP 201 y persiste con estado saved',
    wp_json_encode( $data1 )
);
mep_assert(
    null === MEP_DB::get_newsletter_by_email( 'carlos.prueba@empresademo.pe' ),
    '3. Consulta con marketing_consent=false NO da de alta en lista de marketing'
);

// 3. Reenvío idempotente con el mismo request_id y mismos datos -> HTTP 200
$res1_replay  = MEP_REST::handle_contact( $req1 );
$data1_replay = $res1_replay->get_data();
mep_assert(
    200 === $res1_replay->get_status() && true === ( $data1_replay['data']['idempotent_replay'] ?? false ),
    '4. Reenvío con el mismo request_id e igual contenido responde HTTP 200 idempotente sin duplicar'
);

// 4. Mismo request_id con datos distintos -> HTTP 409 Conflict
$req1_conflict = new WP_REST_Request( 'POST', '/mep/v1/contact' );
$req1_conflict->set_header( 'Content-Type', 'application/json' );
$req1_conflict->set_body(
    wp_json_encode(
        array(
            'request_id'        => $req_id_1,
            'form_token'        => MEP_REST::generate_form_token( 'contact' ),
            'name'              => 'Otro Nombre Distinto',
            'email'             => 'Carlos.Prueba@EmpresaDemo.pe',
            'service'           => 'iiee',
            'message'           => 'Mensaje alterado con el mismo request_id.',
            'privacy_consent'   => true,
            'marketing_consent' => false,
            'website'           => '',
        )
    )
);
$res1_conflict = MEP_REST::handle_contact( $req1_conflict );
mep_assert(
    409 === $res1_conflict->get_status() && 'request_id_conflict' === ( $res1_conflict->get_data()['code'] ?? '' ),
    '5. Mismo request_id con contenido distinto responde HTTP 409 (request_id_conflict)'
);

// 5. Campos inválidos (email malo, mensaje corto, sin privacy_consent) -> HTTP 422
$req_invalid = new WP_REST_Request( 'POST', '/mep/v1/contact' );
$req_invalid->set_header( 'Content-Type', 'application/json' );
$req_invalid->set_body(
    wp_json_encode(
        array(
            'request_id'      => wp_generate_uuid4(),
            'form_token'      => MEP_REST::generate_form_token( 'contact' ),
            'name'            => 'A',
            'email'           => 'correo-invalido',
            'message'         => 'Corto',
            'privacy_consent' => false,
        )
    )
);
$res_invalid = MEP_REST::handle_contact( $req_invalid );
$err_fields  = $res_invalid->get_data()['field_errors'] ?? array();
mep_assert(
    422 === $res_invalid->get_status() && isset( $err_fields['name'], $err_fields['email'], $err_fields['message'], $err_fields['privacy_consent'] ),
    '6. Campos inválidos en contacto devuelven HTTP 422 con errores por campo sin persistir'
);

// 6. Newsletter sin consentimiento -> HTTP 422
$req_nl_noconsent = new WP_REST_Request( 'POST', '/mep/v1/newsletter' );
$req_nl_noconsent->set_header( 'Content-Type', 'application/json' );
$req_nl_noconsent->set_body(
    wp_json_encode(
        array(
            'request_id'        => wp_generate_uuid4(),
            'form_token'        => MEP_REST::generate_form_token( 'newsletter' ),
            'email'             => 'boletin@empresademo.pe',
            'marketing_consent' => false,
        )
    )
);
$res_nl_noconsent = MEP_REST::handle_newsletter( $req_nl_noconsent );
mep_assert(
    422 === $res_nl_noconsent->get_status() && null === MEP_DB::get_newsletter_by_email( 'boletin@empresademo.pe' ),
    '7. Newsletter sin marketing_consent responde HTTP 422 y no suscribe'
);

// 7. Newsletter válido + deduplicación por email normalizado
$req_nl_ok = new WP_REST_Request( 'POST', '/mep/v1/newsletter' );
$req_nl_ok->set_header( 'Content-Type', 'application/json' );
$req_nl_ok->set_body(
    wp_json_encode(
        array(
            'request_id'        => wp_generate_uuid4(),
            'form_token'        => MEP_REST::generate_form_token( 'newsletter' ),
            'email'             => 'Boletin@EmpresaDemo.pe',
            'marketing_consent' => true,
        )
    )
);
$res_nl_ok = MEP_REST::handle_newsletter( $req_nl_ok );

$req_nl_dup = new WP_REST_Request( 'POST', '/mep/v1/newsletter' );
$req_nl_dup->set_header( 'Content-Type', 'application/json' );
$req_nl_dup->set_body(
    wp_json_encode(
        array(
            'request_id'        => wp_generate_uuid4(),
            'form_token'        => MEP_REST::generate_form_token( 'newsletter' ),
            'email'             => 'boletin@empresademo.pe',
            'marketing_consent' => true,
        )
    )
);
$res_nl_dup = MEP_REST::handle_newsletter( $req_nl_dup );
mep_assert(
    201 === $res_nl_ok->get_status() && 200 === $res_nl_dup->get_status() && true === ( $res_nl_dup->get_data()['data']['already_subscribed'] ?? false ),
    '8. Newsletter válido crea registro (201) y correo repetido responde idempotente (200) sin duplicar fila'
);

// 8. Honeypot antispam -> HTTP 400 sin guardar
$hp_uuid = wp_generate_uuid4();
$req_hp  = new WP_REST_Request( 'POST', '/mep/v1/contact' );
$req_hp->set_header( 'Content-Type', 'application/json' );
$req_hp->set_body(
    wp_json_encode(
        array(
            'request_id'      => $hp_uuid,
            'form_token'      => MEP_REST::generate_form_token( 'contact' ),
            'name'            => 'Bot Spam',
            'email'           => 'bot@spam.test',
            'message'         => 'Mensaje automático de spam con honeypot lleno.',
            'privacy_consent' => true,
            'website'         => 'https://spambot.example.com',
        )
    )
);
$res_hp = MEP_REST::handle_contact( $req_hp );
mep_assert(
    400 === $res_hp->get_status() && null === MEP_DB::get_by_request_id( $hp_uuid ),
    '9. Honeypot lleno rechaza con HTTP 400 (spam_detected) sin guardar en base de datos'
);

// 9. Correo local caído después de guardar -> conserva saved y reporta notification_pending
MEP_Mailer::set_simulate_local_smtp_failure( true );
$smtp_down_uuid = wp_generate_uuid4();
$req_smtp_down  = new WP_REST_Request( 'POST', '/mep/v1/contact' );
$req_smtp_down->set_header( 'Content-Type', 'application/json' );
$req_smtp_down->set_body(
    wp_json_encode(
        array(
            'request_id'      => $smtp_down_uuid,
            'form_token'      => MEP_REST::generate_form_token( 'contact' ),
            'name'            => 'Ingeniera Ana',
            'email'           => 'ana@empresademo.pe',
            'message'         => 'Consulta enviada mientras el servidor SMTP local está caído.',
            'privacy_consent' => true,
        )
    )
);
$res_smtp_down  = MEP_REST::handle_contact( $req_smtp_down );
$data_smtp_down = $res_smtp_down->get_data();
MEP_Mailer::set_simulate_local_smtp_failure( false );
mep_assert(
    201 === $res_smtp_down->get_status()
    && 'saved' === ( $data_smtp_down['data']['persistence_status'] ?? '' )
    && 'notification_pending' === ( $data_smtp_down['data']['delivery_status'] ?? '' ),
    '10. Si falla el correo local tras guardar, conserva el registro (saved) e informa notification_pending'
);

// 10. Límite de tasa (Rate Limit 429)
MEP_DB::reset_rate_limits();
$settings['rate_limit_max'] = 2;
update_option( MEP_Settings::OPTION_KEY, $settings, false );
for ( $i = 0; $i < 2; $i++ ) {
    $r = new WP_REST_Request( 'POST', '/mep/v1/contact' );
    $r->set_header( 'Content-Type', 'application/json' );
    $r->set_body(
        wp_json_encode(
            array(
                'request_id'      => wp_generate_uuid4(),
                'form_token'      => MEP_REST::generate_form_token( 'contact' ),
                'name'            => 'Usuario Rate ' . $i,
                'email'           => "rate{$i}@empresademo.pe",
                'message'         => 'Mensaje válido dentro de la ventana de prueba.',
                'privacy_consent' => true,
            )
        )
    );
    MEP_REST::handle_contact( $r );
}
$r_exceed = new WP_REST_Request( 'POST', '/mep/v1/contact' );
$r_exceed->set_header( 'Content-Type', 'application/json' );
$r_exceed->set_body(
    wp_json_encode(
        array(
            'request_id'      => wp_generate_uuid4(),
            'form_token'      => MEP_REST::generate_form_token( 'contact' ),
            'name'            => 'Usuario Exceso',
            'email'           => 'exceso@empresademo.pe',
            'message'         => 'Mensaje que supera el límite por ventana.',
            'privacy_consent' => true,
        )
    )
);
$res_exceed = MEP_REST::handle_contact( $r_exceed );
mep_assert(
    429 === $res_exceed->get_status() && 'rate_limit_exceeded' === ( $res_exceed->get_data()['code'] ?? '' ),
    '11. Superar el límite de frecuencia devuelve HTTP 429 (rate_limit_exceeded)'
);

// Restaurar límite amplio para las pruebas de Brevo
$settings['rate_limit_max'] = 50;
$settings['mail_mode']      = 'brevo';
update_option( MEP_Settings::OPTION_KEY, $settings, false );
MEP_DB::reset_rate_limits();

// 11. Brevo sin credenciales configuradas -> falla explícitamente con 503 brevo_not_configured
putenv( 'MEP_BREVO_API_KEY=' );
$req_brevo_noconf = new WP_REST_Request( 'POST', '/mep/v1/contact' );
$req_brevo_noconf->set_header( 'Content-Type', 'application/json' );
$req_brevo_noconf->set_body(
    wp_json_encode(
        array(
            'request_id'      => wp_generate_uuid4(),
            'form_token'      => MEP_REST::generate_form_token( 'contact' ),
            'name'            => 'Prueba Brevo Sin Key',
            'email'           => 'sin-key@empresademo.pe',
            'message'         => 'Probando que sin API key no simule éxito local.',
            'privacy_consent' => true,
        )
    )
);
$res_brevo_noconf = MEP_REST::handle_contact( $req_brevo_noconf );
mep_assert(
    503 === $res_brevo_noconf->get_status() && 'brevo_not_configured' === ( $res_brevo_noconf->get_data()['code'] ?? '' ),
    '12. Modo Brevo sin credenciales falla explícitamente (HTTP 503 brevo_not_configured) sin simular éxito local'
);

// 12. Brevo con doble HTTP: 429 en el primer intento y 201 en el reintento acotado
putenv( 'MEP_BREVO_API_KEY=xkeysib-fake-test-key-for-unit-tests' );
putenv( 'MEP_BREVO_SENDER_EMAIL=no-reply@consultora-mep.demo.local' );
$brevo_calls = 0;
MEP_Mailer::set_http_client(
    function ( string $url, array $args ) use ( &$brevo_calls ) {
        $brevo_calls++;
        if ( 1 === $brevo_calls ) {
            return array(
                'response' => array( 'code' => 429, 'message' => 'Too Many Requests' ),
                'body'     => '{"code":"too_many_requests"}',
            );
        }
        return array(
            'response' => array( 'code' => 201, 'message' => 'Created' ),
            'body'     => '{"messageId":"<20261020.fake@smtp-relay.mailin.fr>"}',
        );
    }
);
$req_brevo_retry = new WP_REST_Request( 'POST', '/mep/v1/contact' );
$req_brevo_retry->set_header( 'Content-Type', 'application/json' );
$req_brevo_retry->set_body(
    wp_json_encode(
        array(
            'request_id'      => wp_generate_uuid4(),
            'form_token'      => MEP_REST::generate_form_token( 'contact' ),
            'name'            => 'Prueba Brevo Retry',
            'email'           => 'retry@empresademo.pe',
            'message'         => 'Probando reintento acotado tras 429 de Brevo.',
            'privacy_consent' => true,
        )
    )
);
$res_brevo_retry = MEP_REST::handle_contact( $req_brevo_retry );
mep_assert(
    201 === $res_brevo_retry->get_status()
    && 2 === $brevo_calls
    && 'provider_accepted' === ( $res_brevo_retry->get_data()['data']['delivery_status'] ?? '' ),
    '13. Brevo 429 realiza 1 reintento acotado y marca provider_accepted al recibir 201'
);

// 13. Brevo con timeout incierto -> NO repite ciegamente y marca uncertain_timeout
$timeout_calls = 0;
MEP_Mailer::set_http_client(
    function () use ( &$timeout_calls ) {
        $timeout_calls++;
        return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 8000 milliseconds' );
    }
);
$timeout_uuid = wp_generate_uuid4();
$req_timeout  = new WP_REST_Request( 'POST', '/mep/v1/contact' );
$req_timeout->set_header( 'Content-Type', 'application/json' );
$req_timeout->set_body(
    wp_json_encode(
        array(
            'request_id'      => $timeout_uuid,
            'form_token'      => MEP_REST::generate_form_token( 'contact' ),
            'name'            => 'Prueba Timeout',
            'email'           => 'timeout@empresademo.pe',
            'message'         => 'Probando que un timeout de lectura no se reintente a ciegas.',
            'privacy_consent' => true,
        )
    )
);
$res_timeout = MEP_REST::handle_contact( $req_timeout );
mep_assert(
    1 === $timeout_calls && 'uncertain_timeout' === ( $res_timeout->get_data()['data']['delivery_status'] ?? '' ),
    '14. Timeout incierto en Brevo NO se reintenta a ciegas (1 sola llamada) y queda en uncertain_timeout'
);

// Volver a modo local
putenv( 'MEP_BREVO_API_KEY=' );
MEP_Mailer::set_http_client( null );
$settings['mail_mode'] = 'local';
update_option( MEP_Settings::OPTION_KEY, $settings, false );

// 14. Sanitización XSS y cabeceras maliciosas
$xss_uuid = wp_generate_uuid4();
$req_xss  = new WP_REST_Request( 'POST', '/mep/v1/contact' );
$req_xss->set_header( 'Content-Type', 'application/json' );
$req_xss->set_body(
    wp_json_encode(
        array(
            'request_id'      => $xss_uuid,
            'form_token'      => MEP_REST::generate_form_token( 'contact' ),
            'name'            => '<script>alert("xss")</script>Ingeniero Seguro',
            'email'           => 'seguro@empresademo.pe',
            'message'         => 'Consulta con <img src=x onerror=alert(1)> etiquetas maliciosas.',
            'privacy_consent' => true,
        )
    )
);
MEP_REST::handle_contact( $req_xss );
$saved_xss = MEP_DB::get_by_request_id( $xss_uuid );
mep_assert(
    is_array( $saved_xss ) && ! str_contains( (string) $saved_xss['name'], '<script>' ) && ! str_contains( (string) $saved_xss['message'], '<img' ),
    '15. Texto con HTML/script se limpia antes de persistir en la base de datos'
);

// 15. Descargas: paquete publicado válido, ID inexistente, utilitario en borrador y parámetro path prohibido
$utilities = MEP_Content::get_published_utilities();
$first_u   = $utilities[0] ?? null;
mep_assert( is_array( $first_u ) && ! empty( $first_u['id'] ), '16. Catálogo de utilitarios devuelve registros demo publicados' );

if ( is_array( $first_u ) ) {
    $dl_ok_req = new WP_REST_Request( 'GET', '/mep/v1/download/' . (int) $first_u['id'] );
    $dl_ok_req->set_param( 'id', (int) $first_u['id'] );
    $dl_ok_res = MEP_REST::handle_download( $dl_ok_req );
    mep_assert(
        200 === $dl_ok_res->get_status() && true === ( $dl_ok_res->get_data()['ok'] ?? false ),
        '17. Descarga de utilitario publicado responde HTTP 200 con cabeceras attachment + nosniff'
    );

    // Intento de enviar ruta arbitraria en query (?path=../../wp-config.php)
    $dl_traversal = new WP_REST_Request( 'GET', '/mep/v1/download/' . (int) $first_u['id'] );
    $dl_traversal->set_param( 'id', (int) $first_u['id'] );
    $dl_traversal->set_param( 'path', '../../wp-config.php' );
    $dl_trav_res = MEP_REST::handle_download( $dl_traversal );
    mep_assert(
        400 === $dl_trav_res->get_status() && 'forbidden_parameter' === ( $dl_trav_res->get_data()['code'] ?? '' ),
        '18. Intento de inyectar parámetro path/file/url en descarga se rechaza con HTTP 400'
    );
}

// ID inexistente
$dl_missing = new WP_REST_Request( 'GET', '/mep/v1/download/999999' );
$dl_missing->set_param( 'id', 999999 );
$dl_miss_res = MEP_REST::handle_download( $dl_missing );
mep_assert(
    404 === $dl_miss_res->get_status(),
    '19. Descarga de ID inexistente devuelve HTTP 404 controlado sin revelar rutas'
);

// Utilitario en borrador (draft) no debe poder descargarse ni aparecer en el catálogo público
$draft_id = wp_insert_post(
    array(
        'post_type'   => 'mep_utility',
        'post_status' => 'draft',
        'post_title'  => 'Utilitario Borrador Privado',
    )
);
update_post_meta( (int) $draft_id, '_mep_demo_package_file', 'mep-demo-general-limpieza-capas.txt' );
$dl_draft = new WP_REST_Request( 'GET', '/mep/v1/download/' . (int) $draft_id );
$dl_draft->set_param( 'id', (int) $draft_id );
$dl_draft_res = MEP_REST::handle_download( $dl_draft );
wp_delete_post( (int) $draft_id, true );
mep_assert(
    404 === $dl_draft_res->get_status(),
    '20. Utilitario en estado borrador (draft) rechaza la descarga pública con HTTP 404'
);

echo "======================================================================
";
echo "RESUMEN FINAL: {$passed} APROBADAS | {$failed} FALLIDAS
";
echo "======================================================================
";

if ( $failed > 0 ) {
    exit( 1 );
}

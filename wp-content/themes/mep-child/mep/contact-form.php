<?php
/**
 * [mep_contact_form] view. mep-core (CONTRACTS.md §4.3) extracts $form_config: endpoint, form_token, disciplines,
 * privacy_text, marketing_text, consent_version, mail_mode, is_demo.
 * POST fields: request_id, form_token, name, email, phone, service, message, privacy_consent, marketing_consent, website.
 */
defined( 'ABSPATH' ) || exit;
$form_config = isset( $form_config ) && is_array( $form_config ) ? $form_config : array();
$prefix      = wp_unique_id( 'mep-contact-' );
$token       = isset( $form_config['form_token'] ) && is_string( $form_config['form_token'] ) ? $form_config['form_token'] : '';
$endpoint    = isset( $form_config['endpoint'] ) && is_string( $form_config['endpoint'] ) ? $form_config['endpoint'] : '';
$mode        = isset( $form_config['mail_mode'] ) && in_array( $form_config['mail_mode'], array( 'local', 'brevo' ), true ) ? $form_config['mail_mode'] : '';
$disciplines = isset( $form_config['disciplines'] ) && is_array( $form_config['disciplines'] ) ? $form_config['disciplines'] : array();
$privacy     = isset( $form_config['privacy_text'] ) && is_string( $form_config['privacy_text'] ) && '' !== trim( $form_config['privacy_text'] ) ? $form_config['privacy_text'] : __( 'Acepto que se utilicen estos datos para responder a mi consulta.', 'mep-child' );
$marketing   = isset( $form_config['marketing_text'] ) && is_string( $form_config['marketing_text'] ) && '' !== trim( $form_config['marketing_text'] ) ? $form_config['marketing_text'] : __( 'También quiero recibir novedades por correo (opcional).', 'mep-child' );
$ready       = '' !== $token && '' !== $endpoint && '' !== $mode;
?>
<form class="mep-contact-form" data-mep-form="contact" data-mode="<?php echo esc_attr( $mode ); ?>" method="post" action="<?php echo esc_url( $endpoint ); ?>" novalidate>
	<input type="hidden" name="request_id" value="">
	<input type="hidden" name="form_token" value="<?php echo esc_attr( $token ); ?>">
	<div class="form-row">
		<div class="field"><label for="<?php echo esc_attr( $prefix . 'name' ); ?>"><?php esc_html_e( 'Nombre', 'mep-child' ); ?> <span aria-hidden="true">*</span></label><input id="<?php echo esc_attr( $prefix . 'name' ); ?>" name="name" autocomplete="name" required minlength="2" maxlength="100" aria-describedby="<?php echo esc_attr( $prefix . 'name-error' ); ?>"><small id="<?php echo esc_attr( $prefix . 'name-error' ); ?>" class="field-error" data-error-for="name"></small></div>
		<div class="field"><label for="<?php echo esc_attr( $prefix . 'email' ); ?>"><?php esc_html_e( 'Correo electrónico', 'mep-child' ); ?> <span aria-hidden="true">*</span></label><input id="<?php echo esc_attr( $prefix . 'email' ); ?>" name="email" type="email" autocomplete="email" required maxlength="254" aria-describedby="<?php echo esc_attr( $prefix . 'email-error' ); ?>"><small id="<?php echo esc_attr( $prefix . 'email-error' ); ?>" class="field-error" data-error-for="email"></small></div>
	</div>
	<div class="form-row">
		<div class="field"><label for="<?php echo esc_attr( $prefix . 'phone' ); ?>"><?php esc_html_e( 'Teléfono (opcional)', 'mep-child' ); ?></label><input id="<?php echo esc_attr( $prefix . 'phone' ); ?>" name="phone" type="tel" autocomplete="tel" maxlength="30" aria-describedby="<?php echo esc_attr( $prefix . 'phone-error' ); ?>"><small id="<?php echo esc_attr( $prefix . 'phone-error' ); ?>" class="field-error" data-error-for="phone"></small></div>
		<div class="field"><label for="<?php echo esc_attr( $prefix . 'service' ); ?>"><?php esc_html_e( 'Disciplina (opcional)', 'mep-child' ); ?></label><select id="<?php echo esc_attr( $prefix . 'service' ); ?>" name="service" aria-describedby="<?php echo esc_attr( $prefix . 'service-error' ); ?>"><option value=""><?php esc_html_e( 'Quiero orientación', 'mep-child' ); ?></option><?php foreach ( $disciplines as $slug => $label ) : ?><option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( is_scalar( $label ) ? (string) $label : mep_child_discipline_label( $slug ) ); ?></option><?php endforeach; ?></select><small id="<?php echo esc_attr( $prefix . 'service-error' ); ?>" class="field-error" data-error-for="service"></small></div>
	</div>
	<div class="field"><label for="<?php echo esc_attr( $prefix . 'message' ); ?>"><?php esc_html_e( 'Cuéntanos sobre el proyecto', 'mep-child' ); ?> <span aria-hidden="true">*</span></label><textarea id="<?php echo esc_attr( $prefix . 'message' ); ?>" name="message" required minlength="10" maxlength="3000" rows="5" aria-describedby="<?php echo esc_attr( $prefix . 'message-error' ); ?>"></textarea><small id="<?php echo esc_attr( $prefix . 'message-error' ); ?>" class="field-error" data-error-for="message"></small></div>
	<p class="form-help"><?php echo esc_html( 'brevo' === $mode ? __( 'Usaremos estos datos para atender tu consulta. Consultar no te suscribe a novedades.', 'mep-child' ) : __( 'Modo local de demostración: la consulta se guarda en la base de datos de este equipo y el aviso queda en un buzón de pruebas; no sale a internet. Consultar no te suscribe a novedades.', 'mep-child' ) ); ?></p>
	<div class="form-consent"><label><input name="privacy_consent" type="checkbox" value="1" required aria-describedby="<?php echo esc_attr( $prefix . 'privacy-error' ); ?>"><span><?php echo esc_html( $privacy ); ?><?php if ( get_privacy_policy_url() ) : ?> <a href="<?php echo esc_url( get_privacy_policy_url() ); ?>"><?php esc_html_e( 'Leer privacidad', 'mep-child' ); ?></a><?php endif; ?></span></label><small id="<?php echo esc_attr( $prefix . 'privacy-error' ); ?>" class="field-error" data-error-for="privacy_consent"></small></div>
	<div class="form-consent"><label><input name="marketing_consent" type="checkbox" value="1"><span><?php echo esc_html( $marketing ); ?></span></label><small class="field-error" data-error-for="marketing_consent"></small></div>
	<div class="form-trap" hidden aria-hidden="true"><label for="<?php echo esc_attr( $prefix . 'website' ); ?>"><?php esc_html_e( 'Deja este campo vacío', 'mep-child' ); ?></label><input id="<?php echo esc_attr( $prefix . 'website' ); ?>" name="website" tabindex="-1" autocomplete="off"></div>
	<button class="button form-submit" type="submit" data-submit<?php disabled( ! $ready ); ?>><?php esc_html_e( 'Enviar consulta', 'mep-child' ); ?> <span aria-hidden="true">↗</span></button>
	<p class="form-status" data-form-status role="status" aria-live="polite"><?php if ( ! $ready ) { esc_html_e( 'El formulario todavía no está disponible en esta demostración.', 'mep-child' ); } ?></p>
	<noscript><p><?php esc_html_e( 'Activa JavaScript para utilizar este formulario.', 'mep-child' ); ?></p></noscript>
</form>

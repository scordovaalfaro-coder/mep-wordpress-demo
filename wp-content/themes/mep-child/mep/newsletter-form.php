<?php
/**
 * [mep_newsletter_form] view. mep-core (CONTRACTS.md §4.4) extracts $form_config: endpoint, form_token,
 * marketing_text, consent_version, mail_mode, is_demo.
 * POST fields: request_id, form_token, email, marketing_consent (required, never prechecked), website.
 */
defined( 'ABSPATH' ) || exit;
$form_config = isset( $form_config ) && is_array( $form_config ) ? $form_config : array();
$prefix      = wp_unique_id( 'mep-newsletter-' );
$token       = isset( $form_config['form_token'] ) && is_string( $form_config['form_token'] ) ? $form_config['form_token'] : '';
$endpoint    = isset( $form_config['endpoint'] ) && is_string( $form_config['endpoint'] ) ? $form_config['endpoint'] : '';
$mode        = isset( $form_config['mail_mode'] ) && in_array( $form_config['mail_mode'], array( 'local', 'brevo' ), true ) ? $form_config['mail_mode'] : '';
$marketing   = isset( $form_config['marketing_text'] ) && is_string( $form_config['marketing_text'] ) && '' !== trim( $form_config['marketing_text'] ) ? $form_config['marketing_text'] : __( 'Quiero recibir novedades sobre recursos y documentación MEP.', 'mep-child' );
$ready       = '' !== $token && '' !== $endpoint && '' !== $mode;
?>
<form class="mep-newsletter-form" data-mep-form="newsletter" data-mode="<?php echo esc_attr( $mode ); ?>" method="post" action="<?php echo esc_url( $endpoint ); ?>" novalidate>
	<input type="hidden" name="request_id" value="">
	<input type="hidden" name="form_token" value="<?php echo esc_attr( $token ); ?>">
	<div class="newsletter-row">
		<div class="field"><label for="<?php echo esc_attr( $prefix . 'email' ); ?>"><?php esc_html_e( 'Tu correo electrónico', 'mep-child' ); ?></label><input class="newsletter-input" id="<?php echo esc_attr( $prefix . 'email' ); ?>" name="email" type="email" autocomplete="email" required maxlength="254" aria-describedby="<?php echo esc_attr( $prefix . 'email-error' ); ?>"><small id="<?php echo esc_attr( $prefix . 'email-error' ); ?>" class="field-error" data-error-for="email"></small></div>
		<button class="form-submit" type="submit" data-submit<?php disabled( ! $ready ); ?>><?php esc_html_e( 'Suscribirme', 'mep-child' ); ?></button>
	</div>
	<div class="form-consent"><input id="<?php echo esc_attr( $prefix . 'marketing' ); ?>" name="marketing_consent" type="checkbox" value="1" required aria-describedby="<?php echo esc_attr( $prefix . 'marketing-error' ); ?>"><label for="<?php echo esc_attr( $prefix . 'marketing' ); ?>"><?php echo esc_html( $marketing ); ?></label></div>
	<small id="<?php echo esc_attr( $prefix . 'marketing-error' ); ?>" class="field-error" data-error-for="marketing_consent"></small>
	<p class="form-help"><?php echo esc_html( 'brevo' === $mode ? __( 'Tu autorización se registrará antes de procesar la suscripción.', 'mep-child' ) : __( 'Modo local: se registra una suscripción de prueba en este equipo, sin alta en listas externas.', 'mep-child' ) ); ?></p>
	<div class="trap" hidden aria-hidden="true"><label for="<?php echo esc_attr( $prefix . 'website' ); ?>"><?php esc_html_e( 'Deja este campo vacío', 'mep-child' ); ?></label><input id="<?php echo esc_attr( $prefix . 'website' ); ?>" name="website" tabindex="-1" autocomplete="off"></div>
	<p class="form-status" data-form-status role="status" aria-live="polite"><?php if ( ! $ready ) { esc_html_e( 'La suscripción todavía no está disponible en esta demostración.', 'mep-child' ); } ?></p>
	<noscript><p><?php esc_html_e( 'Activa JavaScript para utilizar este formulario.', 'mep-child' ); ?></p></noscript>
</form>

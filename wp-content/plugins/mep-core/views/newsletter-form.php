<?php
/**
 * Fallback semántico de diagnóstico para [mep_newsletter_form].
 * La presentación visual y el controlador JS viven en wp-content/themes/mep-child/mep/newsletter-form.php.
 *
 * @var array $form_config
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<form class="mep-newsletter-form" data-mep-form="newsletter" action="<?php echo esc_url( $form_config['endpoint'] ); ?>" method="post" novalidate>
    <input type="hidden" name="request_id" value="<?php echo esc_attr( wp_generate_uuid4() ); ?>" />
    <input type="hidden" name="form_token" value="<?php echo esc_attr( $form_config['form_token'] ); ?>" />

    <div aria-hidden="true" style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden;">
        <label for="mep-newsletter-website">Website</label>
        <input type="text" id="mep-newsletter-website" name="website" value="" tabindex="-1" autocomplete="off" />
    </div>

    <div class="mep-form-field">
        <label for="mep-newsletter-email"><?php esc_html_e( 'Correo electrónico *', 'mep-core' ); ?></label>
        <input type="email" id="mep-newsletter-email" name="email" required maxlength="254" placeholder="<?php esc_attr_e( 'ingenieria@empresa.pe', 'mep-core' ); ?>" />
    </div>

    <div class="mep-form-field">
        <label>
            <input type="checkbox" name="marketing_consent" value="1" required />
            <span><?php echo esc_html( $form_config['marketing_text'] ); ?> *</span>
        </label>
    </div>

    <div class="mep-form-status" role="status" aria-live="polite"></div>

    <button type="submit" class="mep-newsletter-form__submit"><?php esc_html_e( 'Suscribirme', 'mep-core' ); ?></button>
</form>

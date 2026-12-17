<?php
/**
 * Fallback semántico de diagnóstico para [mep_contact_form].
 * La presentación visual y el controlador JS viven en wp-content/themes/mep-child/mep/contact-form.php.
 *
 * @var array $form_config
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<form class="mep-contact-form" data-mep-form="contact" action="<?php echo esc_url( $form_config['endpoint'] ); ?>" method="post" novalidate>
    <input type="hidden" name="request_id" value="<?php echo esc_attr( wp_generate_uuid4() ); ?>" />
    <input type="hidden" name="form_token" value="<?php echo esc_attr( $form_config['form_token'] ); ?>" />

    <div aria-hidden="true" style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden;">
        <label for="mep-contact-website">Website</label>
        <input type="text" id="mep-contact-website" name="website" value="" tabindex="-1" autocomplete="off" />
    </div>

    <div class="mep-form-field">
        <label for="mep-contact-name"><?php esc_html_e( 'Nombre completo *', 'mep-core' ); ?></label>
        <input type="text" id="mep-contact-name" name="name" required minlength="2" maxlength="100" />
    </div>

    <div class="mep-form-field">
        <label for="mep-contact-email"><?php esc_html_e( 'Correo electrónico corporativo *', 'mep-core' ); ?></label>
        <input type="email" id="mep-contact-email" name="email" required maxlength="254" />
    </div>

    <div class="mep-form-field">
        <label for="mep-contact-phone"><?php esc_html_e( 'Teléfono (opcional)', 'mep-core' ); ?></label>
        <input type="tel" id="mep-contact-phone" name="phone" maxlength="30" />
    </div>

    <div class="mep-form-field">
        <label for="mep-contact-service"><?php esc_html_e( 'Especialidad MEP (opcional)', 'mep-core' ); ?></label>
        <select id="mep-contact-service" name="service">
            <option value=""><?php esc_html_e( 'Seleccionar especialidad...', 'mep-core' ); ?></option>
            <?php foreach ( $form_config['disciplines'] as $slug => $label ) : ?>
                <option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $label ); ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="mep-form-field">
        <label for="mep-contact-message"><?php esc_html_e( 'Detalle del proyecto o consulta *', 'mep-core' ); ?></label>
        <textarea id="mep-contact-message" name="message" rows="4" required minlength="10" maxlength="3000"></textarea>
    </div>

    <div class="mep-form-field">
        <label>
            <input type="checkbox" name="privacy_consent" value="1" required />
            <span><?php echo esc_html( $form_config['privacy_text'] ); ?> *</span>
        </label>
    </div>

    <div class="mep-form-field">
        <label>
            <input type="checkbox" name="marketing_consent" value="1" />
            <span><?php echo esc_html( $form_config['marketing_text'] ); ?></span>
        </label>
    </div>

    <div class="mep-form-status" role="status" aria-live="polite"></div>

    <button type="submit" class="mep-contact-form__submit"><?php esc_html_e( 'Enviar consulta técnica', 'mep-core' ); ?></button>
</form>

<?php
/**
 * Fallback semántico de diagnóstico para [mep_contact_links].
 * La presentación visual y el botón flotante viven en wp-content/themes/mep-child/mep/contact-links.php.
 *
 * @var array  $contact
 * @var string $variant
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<div class="mep-contact-links" data-mep-component="contact-links" data-variant="<?php echo esc_attr( $variant ); ?>">
    <?php if ( $contact['has_whatsapp'] || $contact['has_phone'] ) : ?>
        <button type="button" class="mep-contact-links__toggle" aria-expanded="false" aria-controls="mep-contact-links-panel">
            <?php esc_html_e( 'Canales de Contacto Directo', 'mep-core' ); ?>
        </button>
        <div id="mep-contact-links-panel" class="mep-contact-links__panel">
            <?php if ( $contact['has_whatsapp'] ) : ?>
                <a class="mep-contact-links__whatsapp" href="<?php echo esc_url( $contact['whatsapp_href'] ); ?>" target="_blank" rel="noopener noreferrer">
                    <?php esc_html_e( 'Consultar por WhatsApp', 'mep-core' ); ?>
                </a>
            <?php endif; ?>
            <?php if ( $contact['has_phone'] ) : ?>
                <a class="mep-contact-links__phone" href="<?php echo esc_url( $contact['tel_href'] ); ?>">
                    <?php esc_html_e( 'Llamada directa:', 'mep-core' ); ?> <?php echo esc_html( $contact['phone_display'] ); ?>
                </a>
            <?php endif; ?>
        </div>
    <?php else : ?>
        <a class="mep-contact-links__fallback" href="<?php echo esc_url( $contact['fallback_contact_url'] ); ?>">
            <?php esc_html_e( 'Ir al formulario de contacto', 'mep-core' ); ?>
        </a>
    <?php endif; ?>
</div>

<?php
/**
 * [mep_contact_links] view. mep-core (CONTRACTS.md §4.5) extracts $contact (MEP_Settings::get_public_contact_data(),
 * the single source for WhatsApp/phone) and $variant ('floating' | 'inline'). Only configured channels are shown.
 */
defined( 'ABSPATH' ) || exit;
$contact      = isset( $contact ) && is_array( $contact ) ? $contact : array();
$variant      = isset( $variant ) && 'inline' === $variant ? 'inline' : 'floating';
$wa_url       = ! empty( $contact['has_whatsapp'] ) && isset( $contact['whatsapp_href'] ) && is_string( $contact['whatsapp_href'] ) && 0 === strpos( $contact['whatsapp_href'], 'https://wa.me/' ) ? $contact['whatsapp_href'] : '';
$tel_url      = ! empty( $contact['has_phone'] ) && isset( $contact['tel_href'] ) && is_string( $contact['tel_href'] ) && preg_match( '/^tel:\+?[0-9]{6,16}$/', $contact['tel_href'] ) ? $contact['tel_href'] : '';
$phone_label  = isset( $contact['phone_display'] ) && is_scalar( $contact['phone_display'] ) ? (string) $contact['phone_display'] : '';
$form_url     = home_url( '/#contacto' );

if ( 'inline' === $variant ) : ?>
<ul class="mep-contact-links contact-inline">
	<?php if ( $wa_url ) : ?><li><a href="<?php echo esc_url( $wa_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'WhatsApp', 'mep-child' ); ?> <span aria-hidden="true">↗</span></a></li><?php endif; ?>
	<?php if ( $tel_url ) : ?><li><a href="<?php echo esc_url( $tel_url ); ?>"><?php echo esc_html( $phone_label ? $phone_label : __( 'Llamar', 'mep-child' ) ); ?></a></li><?php endif; ?>
	<?php if ( ! $wa_url && ! $tel_url ) : ?><li><a href="<?php echo esc_url( $form_url ); ?>"><?php esc_html_e( 'Escríbenos por el formulario', 'mep-child' ); ?></a></li><?php endif; ?>
</ul>
<?php
	return;
endif;

// The footer renders the launcher on every page; a second [mep_contact_links] in page content must not duplicate it.
if ( ! empty( $GLOBALS['mep_child_launcher_rendered'] ) ) {
	return;
}
$GLOBALS['mep_child_launcher_rendered'] = true;
$panel = wp_unique_id( 'contact-options-' );
?>
<div class="mep-contact-links contact-launcher">
	<button class="contact-toggle" type="button" data-contact-toggle aria-label="<?php esc_attr_e( 'Abrir opciones de contacto', 'mep-child' ); ?>" aria-expanded="false" aria-controls="<?php echo esc_attr( $panel ); ?>"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M20 11.5a8 8 0 0 1-8 8c-1.5 0-2.9-.4-4.1-1.1L3 20l1.6-4.9A8 8 0 1 1 20 11.5Z"/><path d="M8 11h8M8 7.5h5"/></svg></button>
	<div id="<?php echo esc_attr( $panel ); ?>" class="contact-options" data-contact-panel hidden>
		<strong><?php esc_html_e( 'Hablemos de tu proyecto', 'mep-child' ); ?></strong>
		<?php if ( $wa_url ) : ?><a href="<?php echo esc_url( $wa_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Abrir WhatsApp', 'mep-child' ); ?> <span aria-hidden="true">↗</span></a><?php endif; ?>
		<?php if ( $tel_url ) : ?><a href="<?php echo esc_url( $tel_url ); ?>"><?php esc_html_e( 'Llamar', 'mep-child' ); ?></a><?php endif; ?>
		<a href="<?php echo esc_url( $form_url ); ?>"><?php esc_html_e( 'Ir al formulario', 'mep-child' ); ?> <span aria-hidden="true">↗</span></a>
		<?php if ( ! $wa_url && ! $tel_url ) : ?><p><?php esc_html_e( 'Los canales de WhatsApp y teléfono se habilitan al configurar los datos de la consultora.', 'mep-child' ); ?></p><?php endif; ?>
	</div>
</div>

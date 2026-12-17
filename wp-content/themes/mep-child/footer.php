<?php defined( 'ABSPATH' ) || exit; ?>
<footer class="site-footer">
	<div class="wrap">
	<div class="footer-grid">
		<div class="footer-intro">
			<p class="footer-title"><?php echo nl2br( esc_html( mep_child_copy( 'mep_footer_title' ) ) ); ?></p>
			<p><?php echo esc_html( mep_child_copy( 'mep_footer_copy' ) ); ?></p>
			<p class="demo-note"><?php echo esc_html( mep_child_copy( 'mep_footer_note' ) ); ?></p>
			<?php $mep_public = class_exists( 'MEP_Settings' ) ? MEP_Settings::get_public_contact_data() : array(); // Single contact source: mep-core settings. ?>
			<?php if ( ! empty( $mep_public['public_email'] ) || ! empty( $mep_public['has_phone'] ) || ! empty( $mep_public['address'] ) ) : ?>
				<address class="footer-contact">
					<?php if ( ! empty( $mep_public['public_email'] ) ) : ?><a href="<?php echo esc_url( 'mailto:' . $mep_public['public_email'] ); ?>"><?php echo esc_html( $mep_public['public_email'] ); ?></a><?php endif; ?>
					<?php if ( ! empty( $mep_public['has_phone'] ) ) : ?><a href="<?php echo esc_url( $mep_public['tel_href'] ); ?>"><?php echo esc_html( $mep_public['phone_display'] ); ?></a><?php endif; ?>
					<?php if ( ! empty( $mep_public['address'] ) ) : ?><span><?php echo esc_html( $mep_public['address'] ); ?></span><?php endif; ?>
				</address>
			<?php endif; ?>
		</div>
		<div class="footer-newsletter">
			<h2><?php echo esc_html( mep_child_copy( 'mep_newsletter_heading' ) ); ?></h2>
			<p><?php echo esc_html( mep_child_copy( 'mep_newsletter_copy' ) ); ?></p>
			<?php if ( shortcode_exists( 'mep_newsletter_form' ) ) : ?>
				<?php echo do_shortcode( '[mep_newsletter_form]' ); // Trusted registered shortcode; its view escapes fields. ?>
			<?php else : ?>
				<p><?php esc_html_e( 'La suscripción todavía no está disponible en esta demostración.', 'mep-child' ); ?></p>
			<?php endif; ?>
			<a class="text-link" href="<?php echo esc_url( home_url( '/utilitarios/' ) ); ?>"><?php esc_html_e( 'Explorar utilitarios', 'mep-child' ); ?></a>
		</div>
	</div>
	<div class="footer-meta">
		<span><?php echo esc_html( ( get_bloginfo( 'name' ) ?: __( 'Consultora MEP · Demo', 'mep-child' ) ) . ' · ' . wp_date( 'Y' ) ); ?></span>
		<details class="photo-credits"><summary><?php esc_html_e( 'Fotografías y licencias', 'mep-child' ); ?></summary><p><?php esc_html_e( 'Las fotografías de muestra son referencias arquitectónicas y no acreditan obras propias. Fotografías de Unsplash distribuidas por Picsum.', 'mep-child' ); ?> <a href="https://unsplash.com/license" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Licencia Unsplash', 'mep-child' ); ?></a>. <?php esc_html_e( 'Tipografía Archivo: SIL Open Font License.', 'mep-child' ); ?></p></details>
		<?php if ( get_privacy_policy_url() ) : ?><a href="<?php echo esc_url( get_privacy_policy_url() ); ?>"><?php esc_html_e( 'Privacidad', 'mep-child' ); ?></a><?php endif; ?>
	</div>
	</div>
</footer>
<?php if ( shortcode_exists( 'mep_contact_links' ) ) { echo do_shortcode( '[mep_contact_links]' ); } ?>
<dialog class="project-dialog" data-project-dialog aria-labelledby="mep-project-dialog-title">
	<button class="dialog-close" type="button" data-dialog-close aria-label="<?php esc_attr_e( 'Cerrar detalle', 'mep-child' ); ?>">×</button>
	<div class="dialog-content">
		<h2 id="mep-project-dialog-title" data-dialog-title></h2>
		<img data-dialog-image alt="<?php esc_attr_e( 'Referencia arquitectónica', 'mep-child' ); ?>" width="1400" height="1050" hidden>
		<p data-dialog-description></p>
		<p class="demo-note"><?php esc_html_e( 'Caso conceptual de demostración. La fotografía es una referencia arquitectónica.', 'mep-child' ); ?></p>
		<p><?php esc_html_e( 'Disciplinas para coordinar: instalaciones eléctricas, sanitarias, mecánicas y estructuras. El alcance técnico se define con los responsables del proyecto.', 'mep-child' ); ?></p>
	</div>
</dialog>
<?php wp_footer(); ?>
</body>
</html>

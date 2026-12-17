<?php defined( 'ABSPATH' ) || exit; ?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class( 'mep-site' ); ?>>
<?php wp_body_open(); ?>
<a class="skip-link" href="#main-content"><?php esc_html_e( 'Saltar al contenido', 'mep-child' ); ?></a>
<header class="site-header wrap">
	<a class="site-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home" aria-label="<?php echo esc_attr( sprintf( __( '%s · Inicio', 'mep-child' ), get_bloginfo( 'name' ) ?: __( 'Consultora MEP', 'mep-child' ) ) ); ?>">
		<?php if ( has_custom_logo() ) : ?>
			<?php echo wp_get_attachment_image( absint( get_theme_mod( 'custom_logo' ) ), array( 128, 48 ), false, array( 'class' => 'custom-logo', 'alt' => get_bloginfo( 'name' ) ) ); ?>
		<?php else : ?><span class="brand-mark">MEP</span><?php endif; ?>
		<span class="brand-description"><?php echo esc_html( get_bloginfo( 'description' ) ?: __( 'Ingeniería coordinada', 'mep-child' ) ); ?></span>
	</a>
	<button class="menu-toggle" type="button" data-menu-toggle aria-controls="site-navigation" aria-expanded="false"><?php esc_html_e( 'Menú', 'mep-child' ); ?></button>
	<nav id="site-navigation" class="site-navigation" data-navigation aria-label="<?php esc_attr_e( 'Navegación principal', 'mep-child' ); ?>">
		<ul class="nav-list">
			<?php wp_nav_menu( array( 'theme_location' => 'mep_primary', 'container' => false, 'items_wrap' => '%3$s', 'fallback_cb' => 'mep_child_menu_fallback', 'depth' => 1 ) ); ?>
			<li><a class="nav-cta" href="<?php echo esc_url( home_url( '/#contacto' ) ); ?>"><?php esc_html_e( 'Consultar proyecto', 'mep-child' ); ?></a></li>
		</ul>
	</nav>
</header>

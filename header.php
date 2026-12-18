<?php
/**
 * Ada Theme - Header Template
 *
 * @package AdaTheme
 * @author Billy Wilcosky
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<link rel="profile" href="https://gmpg.org/xfn/11">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<div id="page" class="site">
<a class="skip-link screen-reader-text" href="#main-content"><?php esc_html_e( 'Skip to content', 'ada-theme' ); ?></a>

<?php
// Check if we're on an ATS page
$ats_page = get_query_var( 'ada_ats_page' );
$is_ats_page = ! empty( $ats_page );

// On ATS pages, don't load the standard header (ATS pages have their own headers)
// This applies to both logged-in and logged-out users on ATS pages
if ( ! $is_ats_page ) {
	// Standard WordPress header with retro styling
	?>
	<header id="site-header" class="site-header">
		<div class="site-header-inner">
			<div class="site-branding">
				<?php
				$logo = get_option( 'ada_logo', '' );
				if ( ! empty( $logo ) ) {
					?>
					<a href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home" class="ada-custom-logo-link">
						<img src="<?php echo esc_url( $logo ); ?>" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" class="ada-custom-logo" style="max-width: 45px; height: auto; display: block;">
					</a>
					<?php
				} elseif ( has_custom_logo() ) {
					the_custom_logo();
				} else {
					?>
					<h1 class="site-title">
						<a href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home">
							<?php bloginfo( 'name' ); ?>
						</a>
					</h1>
					<?php
				}
				?>
			</div>
			<nav id="site-navigation" class="main-navigation" role="navigation" aria-label="<?php esc_attr_e( 'Main Navigation', 'ada-theme' ); ?>">
				<?php
				if ( has_nav_menu( 'primary' ) ) {
					wp_nav_menu(
						array(
							'theme_location' => 'primary',
							'menu_id'        => 'primary-menu',
							'container'      => false,
							'fallback_cb'    => false,
						)
					);
				} else {
					// Fallback menu if no menu is assigned
					?>
					<ul id="primary-menu" class="menu">
						<?php if ( ! is_user_logged_in() ) : ?>
							<li><a href="<?php echo esc_url( home_url( '/ats/jobs' ) ); ?>"><?php esc_html_e( 'Home', 'ada-theme' ); ?></a></li>
							<li><a href="<?php echo esc_url( home_url( '/ats/login' ) ); ?>"><?php esc_html_e( 'Login', 'ada-theme' ); ?></a></li>
						<?php else : ?>
							<li><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Home', 'ada-theme' ); ?></a></li>
							<li><a href="<?php echo esc_url( admin_url() ); ?>"><?php esc_html_e( 'Admin', 'ada-theme' ); ?></a></li>
						<?php endif; ?>
					</ul>
					<?php
				}
				?>
			</nav>
		</div>
	</header>
	<?php
}
?>


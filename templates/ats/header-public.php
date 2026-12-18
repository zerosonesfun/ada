<?php
/**
 * Ada Theme - Public ATS Header (No Login Required)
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
<header class="ada-ats-header" role="banner">
	<div class="ada-ats-header-inner">
		<?php
		$logo = get_option( 'ada_logo', '' );
		if ( ! empty( $logo ) ) {
			?>
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>" rel="home" class="ada-custom-logo-link">
				<img src="<?php echo esc_url( $logo ); ?>" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" class="ada-custom-logo" style="max-width: 45px; height: auto; display: block;">
			</a>
			<?php
		} else {
			?>
		<h1 class="ada-ats-site-title">
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></a>
		</h1>
			<?php
		}
		?>
		<nav class="ada-ats-top-nav" aria-label="<?php esc_attr_e( 'Top Navigation', 'ada-theme' ); ?>">
			<ul>
				<?php if ( is_user_logged_in() ) : ?>
					<li><span class="ada-ats-user-name"><?php echo esc_html( wp_get_current_user()->display_name ); ?></span></li>
					<li><a href="<?php echo esc_url( home_url( '/ats/jobs' ) ); ?>"><?php esc_html_e( 'View Jobs', 'ada-theme' ); ?></a></li>
					<li><a href="<?php echo esc_url( wp_logout_url( home_url( '/ats/jobs' ) ) ); ?>" class="ada-ats-logout"><?php esc_html_e( 'Logout', 'ada-theme' ); ?></a></li>
				<?php else : ?>
					<li><a href="<?php echo esc_url( home_url( '/ats/jobs' ) ); ?>"><?php esc_html_e( 'View Jobs', 'ada-theme' ); ?></a></li>
					<li><a href="<?php echo esc_url( home_url( '/ats/login' ) ); ?>"><?php esc_html_e( 'Login', 'ada-theme' ); ?></a></li>
				<?php endif; ?>
			</ul>
		</nav>
	</div>
</header>


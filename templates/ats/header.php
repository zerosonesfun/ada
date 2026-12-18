<?php
/**
 * Ada Theme - ATS Header Template
 *
 * @package AdaTheme
 * @author Billy Wilcosky
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$current_user = wp_get_current_user();
$user_points  = \AdaTheme\Gamification\Gamification::get_user_points( $current_user->ID );
?>
<header id="ada-ats-header" class="ada-ats-header" role="banner">
	<div class="ada-ats-header-inner">
		<div class="ada-ats-logo">
			<?php
			$logo = get_option( 'ada_logo', '' );
			if ( ! empty( $logo ) ) {
				?>
				<a href="<?php echo esc_url( home_url( '/ats/dashboard' ) ); ?>" rel="home" class="ada-custom-logo-link">
					<img src="<?php echo esc_url( $logo ); ?>" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" class="ada-custom-logo" style="max-width: 45px; height: auto; display: block;">
				</a>
				<?php
			} else {
				?>
			<h1 class="ada-ats-site-title">
				<a href="<?php echo esc_url( home_url( '/ats/dashboard' ) ); ?>" rel="home">
					<?php echo esc_html( get_bloginfo( 'name' ) ); ?>
				</a>
			</h1>
				<?php
			}
			?>
		</div>
		
		
		<div class="ada-ats-user-menu">
			<span class="ada-ats-user-name"><?php echo esc_html( $current_user->display_name ); ?></span>
			<?php
			// Game Mode button: Retro theme only, Recruiters and Admins
			$is_recruiter = in_array( 'ada_recruiter', $current_user->roles, true );
			$is_admin = current_user_can( 'manage_options' );
			if ( \AdaTheme\Core\Appearance::is_game_mode_available() && ( $is_recruiter || $is_admin ) ) :
			?>
				<button type="button" id="ada-game-mode-btn" class="ada-ats-logout ada-game-mode-button" aria-haspopup="dialog" aria-expanded="false"><?php esc_html_e( 'Game Mode', 'ada-theme' ); ?></button>
			<?php endif; ?>
			<a href="<?php echo esc_url( wp_logout_url( home_url() ) ); ?>" class="ada-ats-logout"><?php esc_html_e( 'Logout', 'ada-theme' ); ?></a>
		</div>
	</div>
</header>


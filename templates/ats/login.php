<?php
/**
 * Ada Theme - Login Page Template
 *
 * @package AdaTheme
 * @author Billy Wilcosky
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// If already logged in, redirect to dashboard
if ( is_user_logged_in() ) {
	wp_safe_redirect( home_url( '/ats/dashboard' ) );
	exit;
}

get_header();
?>

<div id="ada-ats-container" class="ada-ats-container">
	<?php get_template_part( 'templates/ats/header-public' ); ?>
	
	<div class="ada-ats-main">
		<main id="ada-ats-content" class="ada-ats-content" role="main" style="width: 100%; max-width: 500px; margin: 2rem auto;">
			<div class="ada-ats-login-form">
				<h1 class="ada-ats-page-title"><?php esc_html_e( 'Login', 'ada-theme' ); ?></h1>
				
				<?php
				// Display login errors if any
				if ( isset( $_GET['login'] ) && 'failed' === $_GET['login'] ) {
					?>
					<div class="ada-ats-error-message">
						<p><?php esc_html_e( 'Invalid username or password. Please try again.', 'ada-theme' ); ?></p>
					</div>
					<?php
				}
				
				if ( isset( $_GET['loggedout'] ) && 'true' === $_GET['loggedout'] ) {
					?>
					<div class="ada-ats-success-message">
						<p><?php esc_html_e( 'You have been logged out successfully.', 'ada-theme' ); ?></p>
					</div>
					<?php
				}
				?>
				
				<form name="loginform" id="loginform" action="<?php echo esc_url( site_url( 'wp-login.php', 'login_post' ) ); ?>" method="post">
					<div class="ada-form-field">
						<label for="user_login"><?php esc_html_e( 'Username or Email', 'ada-theme' ); ?></label>
						<input type="text" name="log" id="user_login" class="ada-form-input" value="" size="20" required autofocus>
					</div>
					
					<div class="ada-form-field">
						<label for="user_pass"><?php esc_html_e( 'Password', 'ada-theme' ); ?></label>
						<input type="password" name="pwd" id="user_pass" class="ada-form-input" value="" size="20" required>
					</div>
					
					<div class="ada-form-field">
						<label>
							<input name="rememberme" type="checkbox" id="rememberme" value="forever">
							<?php esc_html_e( 'Remember Me', 'ada-theme' ); ?>
						</label>
					</div>
					
					<input type="hidden" name="redirect_to" value="<?php echo esc_url( home_url( '/ats/dashboard' ) ); ?>">
					
					<div class="ada-form-field">
						<button type="submit" name="wp-submit" id="wp-submit" class="ada-ats-button ada-ats-button-primary">
							<?php esc_html_e( 'Log In', 'ada-theme' ); ?>
						</button>
					</div>
				</form>
				
				<div class="ada-ats-login-links">
					<?php if ( get_option( 'users_can_register' ) ) : ?>
						<p>
							<a href="<?php echo esc_url( wp_registration_url() ); ?>">
								<?php esc_html_e( 'Register', 'ada-theme' ); ?>
							</a>
						</p>
					<?php endif; ?>
					<p>
						<a href="<?php echo esc_url( wp_lostpassword_url( home_url( '/ats/login' ) ) ); ?>">
							<?php esc_html_e( 'Lost your password?', 'ada-theme' ); ?>
						</a>
					</p>
					<p>
						<a href="<?php echo esc_url( home_url( '/ats/jobs' ) ); ?>">
							<?php esc_html_e( '← Back to Jobs', 'ada-theme' ); ?>
						</a>
					</p>
				</div>
			</div>
		</main>
	</div>
</div>

<?php get_footer(); ?>


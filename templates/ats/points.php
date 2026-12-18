<?php
/**
 * Ada Theme - ATS Points Template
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
<div class="ada-ats-points">
	<h1 class="ada-ats-page-title"><?php esc_html_e( 'My Points', 'ada-theme' ); ?></h1>
	
	<div class="ada-ats-points-display">
		<div class="ada-ats-points-total">
			<h2><?php esc_html_e( 'Total Points', 'ada-theme' ); ?></h2>
			<p class="ada-ats-points-value" id="ada-points-total"><?php echo esc_html( $user_points ); ?></p>
		</div>
	</div>
	
	<div class="ada-ats-spend-points">
		<h2><?php esc_html_e( 'Spend Points', 'ada-theme' ); ?></h2>
		<form id="ada-spend-points-form" class="ada-ats-form">
			<label for="ada-spend-points-amount">
				<?php esc_html_e( 'Points to Spend:', 'ada-theme' ); ?>
				<input type="number" id="ada-spend-points-amount" name="points" min="1" max="<?php echo esc_attr( $user_points ); ?>" required>
			</label>
			
			<label for="ada-spend-points-message">
				<?php esc_html_e( 'Message:', 'ada-theme' ); ?>
				<textarea id="ada-spend-points-message" name="message" class="ada-quill-editor" rows="5" required></textarea>
			</label>
			
			<button type="submit" class="ada-ats-button"><?php esc_html_e( 'Spend Points', 'ada-theme' ); ?></button>
		</form>
	</div>
	
	<div class="ada-ats-points-history">
		<h2><?php esc_html_e( 'Points History', 'ada-theme' ); ?></h2>
		<div id="ada-points-history-list" class="ada-ats-history-list">
			<p><?php esc_html_e( 'Loading history...', 'ada-theme' ); ?></p>
		</div>
	</div>
</div>


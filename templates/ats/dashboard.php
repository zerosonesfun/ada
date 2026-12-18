<?php
/**
 * Ada Theme - ATS Dashboard Template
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
$is_recruiter = in_array( 'ada_recruiter', $current_user->roles, true );
$is_approver = in_array( 'ada_approver', $current_user->roles, true );
$is_admin = current_user_can( 'manage_options' );
$show_points = $is_recruiter || $is_admin;
?>
<div class="ada-ats-dashboard">
	<h1 class="ada-ats-page-title"><?php esc_html_e( 'Dashboard', 'ada-theme' ); ?></h1>
	
	<?php if ( $is_approver && ! $is_admin ) : ?>
		<!-- Approver-only dashboard: Simple message -->
		<div class="ada-ats-approver-message">
			<p><?php esc_html_e( 'Go to Requisitions to view, approve, or deny.', 'ada-theme' ); ?></p>
			<a href="<?php echo esc_url( home_url( '/ats/requisitions' ) ); ?>" class="ada-ats-button"><?php esc_html_e( 'View Requisitions', 'ada-theme' ); ?></a>
		</div>
	<?php else : ?>
		<!-- Regular dashboard: Stats and metrics -->
		<div class="ada-ats-stats-grid">
			<?php if ( $show_points ) : ?>
				<div class="ada-ats-stat-card ada-ats-points-card">
					<h2><?php esc_html_e( 'My Points', 'ada-theme' ); ?></h2>
					<p class="ada-ats-stat-value" id="ada-dashboard-points"><?php echo esc_html( $user_points ); ?></p>
					<a href="<?php echo esc_url( home_url( '/ats/points' ) ); ?>" class="ada-ats-button"><?php esc_html_e( 'Spend Points', 'ada-theme' ); ?></a>
				</div>
			<?php endif; ?>
			
			<div class="ada-ats-stat-card">
				<h2><?php esc_html_e( 'Active Candidates', 'ada-theme' ); ?></h2>
				<p class="ada-ats-stat-value" id="ada-stat-candidates">-</p>
			</div>
			
			<div class="ada-ats-stat-card">
				<h2><?php esc_html_e( 'Open Requisitions', 'ada-theme' ); ?></h2>
				<p class="ada-ats-stat-value" id="ada-stat-requisitions">-</p>
			</div>
			
			<div class="ada-ats-stat-card">
				<h2><?php esc_html_e( 'Hires This Month', 'ada-theme' ); ?></h2>
				<p class="ada-ats-stat-value" id="ada-stat-hires-month">-</p>
			</div>
			
		</div>
		
		<div class="ada-ats-pipeline-metrics">
			<h2><?php esc_html_e( 'Pipeline Metrics', 'ada-theme' ); ?></h2>
			<div id="ada-pipeline-status-counts" class="ada-status-counts-grid"></div>
		</div>
		
		<div class="ada-ats-time-metrics">
			<h2><?php esc_html_e( 'Average Time to Status (from Approval)', 'ada-theme' ); ?></h2>
			<div id="ada-time-to-status-grid" class="ada-status-counts-grid"></div>
		</div>
		
		<div class="ada-ats-recent-activity">
			<h2><?php esc_html_e( 'Recent Activity', 'ada-theme' ); ?></h2>
			<div id="ada-recent-activity-list" class="ada-ats-activity-list">
				<p><?php esc_html_e( 'Loading...', 'ada-theme' ); ?></p>
			</div>
		</div>
	<?php endif; ?>
</div>


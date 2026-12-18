<?php
/**
 * Ada Theme - ATS Sidebar Template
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
<aside id="ada-ats-sidebar" class="ada-ats-sidebar" role="complementary">
	<nav class="ada-ats-sidebar-nav" aria-label="<?php esc_attr_e( 'Sidebar Navigation', 'ada-theme' ); ?>">
		<ul class="ada-ats-sidebar-list">
			<li>
				<a href="<?php echo esc_url( home_url( '/ats/dashboard' ) ); ?>" class="ada-ats-nav-item">
					<span class="ada-ats-nav-label"><?php esc_html_e( 'Dashboard', 'ada-theme' ); ?></span>
				</a>
			</li>
			<?php
			// Hide Candidates menu item for approvers (unless they're also admin)
			$current_user = wp_get_current_user();
			$is_approver = in_array( 'ada_approver', $current_user->roles, true );
			$is_admin = current_user_can( 'manage_options' );
			if ( ! $is_approver || $is_admin ) :
			?>
			<li>
				<a href="<?php echo esc_url( home_url( '/ats/candidates' ) ); ?>" class="ada-ats-nav-item">
					<span class="ada-ats-nav-label"><?php esc_html_e( 'Candidates', 'ada-theme' ); ?></span>
				</a>
			</li>
			<?php endif; ?>
			<li>
				<a href="<?php echo esc_url( home_url( '/ats/requisitions' ) ); ?>" class="ada-ats-nav-item">
					<span class="ada-ats-nav-label"><?php esc_html_e( 'Requisitions', 'ada-theme' ); ?></span>
				</a>
			</li>
			<?php if ( current_user_can( 'submit_requisition' ) ) : ?>
				<li>
					<a href="<?php echo esc_url( home_url( '/ats/submit-requisition' ) ); ?>" class="ada-ats-nav-item">
						<span class="ada-ats-nav-label"><?php esc_html_e( 'New Requisition', 'ada-theme' ); ?></span>
					</a>
				</li>
			<?php endif; ?>
			<?php if ( in_array( 'ada_recruiter', wp_get_current_user()->roles, true ) ) : ?>
				<li>
					<a href="<?php echo esc_url( home_url( '/ats/points' ) ); ?>" class="ada-ats-nav-item">
						<span class="ada-ats-nav-label"><?php esc_html_e( 'My Points', 'ada-theme' ); ?></span>
					</a>
				</li>
			<?php endif; ?>
		</ul>
	</nav>
</aside>


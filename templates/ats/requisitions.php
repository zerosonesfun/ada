<?php
/**
 * Ada Theme - ATS Requisitions List Template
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
<div class="ada-ats-requisitions">
	<h1 class="ada-ats-page-title"><?php esc_html_e( 'Requisitions', 'ada-theme' ); ?></h1>
	
	<div class="ada-ats-filters">
		<label for="ada-filter-requisition-id">
			<?php esc_html_e( 'Requisition Number:', 'ada-theme' ); ?>
			<input type="number" id="ada-filter-requisition-id" name="requisition_id" placeholder="<?php esc_attr_e( 'Enter requisition ID', 'ada-theme' ); ?>">
		</label>
		
		<label for="ada-filter-requisition-status">
			<?php esc_html_e( 'Status:', 'ada-theme' ); ?>
			<select id="ada-filter-requisition-status" name="status">
				<option value=""><?php esc_html_e( 'All', 'ada-theme' ); ?></option>
				<option value="pending"><?php esc_html_e( 'Pending', 'ada-theme' ); ?></option>
				<option value="approved"><?php esc_html_e( 'Approved', 'ada-theme' ); ?></option>
				<option value="approved_unposted"><?php esc_html_e( 'Approved - Unposted', 'ada-theme' ); ?></option>
				<option value="denied"><?php esc_html_e( 'Denied', 'ada-theme' ); ?></option>
				<option value="closed"><?php esc_html_e( 'Closed', 'ada-theme' ); ?></option>
			</select>
		</label>
		
		<label for="ada-filter-hiring-manager">
			<?php esc_html_e( 'Hiring Manager:', 'ada-theme' ); ?>
			<select id="ada-filter-hiring-manager" name="hiring_manager_id">
				<option value=""><?php esc_html_e( 'All', 'ada-theme' ); ?></option>
				<?php
				// Get all users with hiring manager role
				$hiring_managers = get_users( array(
					'role' => 'ada_hiring_manager',
					'orderby' => 'display_name',
				) );
				foreach ( $hiring_managers as $manager ) {
					echo '<option value="' . esc_attr( $manager->ID ) . '">' . esc_html( $manager->display_name ) . '</option>';
				}
				?>
			</select>
		</label>
		
		<button type="button" id="ada-filter-requisitions-apply" class="ada-ats-button"><?php esc_html_e( 'Apply Filters', 'ada-theme' ); ?></button>
		<button type="button" id="ada-filter-requisitions-clear" class="ada-ats-button"><?php esc_html_e( 'Clear', 'ada-theme' ); ?></button>
	</div>
	
	<div class="ada-ats-requisitions-list" id="ada-requisitions-list">
		<p><?php esc_html_e( 'Loading requisitions...', 'ada-theme' ); ?></p>
	</div>
	
	<div id="ada-requisitions-load-more" style="display: none; text-align: center; margin-top: 2rem;">
		<button type="button" id="ada-load-more-requisitions" class="ada-ats-button"><?php esc_html_e( 'Load More', 'ada-theme' ); ?></button>
	</div>
</div>


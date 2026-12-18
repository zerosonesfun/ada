<?php
/**
 * Ada Theme - Public Job Listings Template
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
<div class="ada-ats-jobs-public">
	<h1 class="ada-ats-page-title"><?php esc_html_e( 'Open Positions', 'ada-theme' ); ?></h1>
	
	<div class="ada-ats-filters">
		<label for="ada-job-search">
			<?php esc_html_e( 'Search:', 'ada-theme' ); ?>
			<input type="text" id="ada-job-search" class="ada-ats-input" placeholder="<?php esc_attr_e( 'Search jobs...', 'ada-theme' ); ?>">
		</label>
		
		<?php
		// Get filter options from REST API
		$requisition_fields = get_option( 'ada_requisition_fields', array() );
		foreach ( $requisition_fields as $field ) {
			$field_name = $field['name'] ?? '';
			// Skip job_title and job_description
			if ( empty( $field_name ) || in_array( $field_name, array( 'job_title', 'job_description' ), true ) ) {
				continue;
			}
			?>
			<label for="ada-filter-<?php echo esc_attr( $field_name ); ?>">
				<?php echo esc_html( $field['label'] ?? $field_name ); ?>:
				<input type="text" id="ada-filter-<?php echo esc_attr( $field_name ); ?>" class="ada-ats-input" placeholder="<?php esc_attr_e( 'Filter by', 'ada-theme' ); ?> <?php echo esc_attr( $field['label'] ?? $field_name ); ?>">
			</label>
			<?php
		}
		?>
		
		<button type="button" id="ada-filter-jobs-apply" class="ada-ats-button"><?php esc_html_e( 'Apply Filters', 'ada-theme' ); ?></button>
		<button type="button" id="ada-filter-jobs-clear" class="ada-ats-button"><?php esc_html_e( 'Clear', 'ada-theme' ); ?></button>
	</div>
	
	<div class="ada-ats-jobs-list" id="ada-jobs-list">
		<p><?php esc_html_e( 'Loading jobs...', 'ada-theme' ); ?></p>
	</div>
	
	<div id="ada-jobs-load-more" style="display: none; text-align: center; margin-top: 2rem;">
		<button type="button" id="ada-load-more-jobs" class="ada-ats-button"><?php esc_html_e( 'Load More', 'ada-theme' ); ?></button>
	</div>
</div>


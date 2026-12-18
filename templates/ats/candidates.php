<?php
/**
 * Ada Theme - ATS Candidates List Template
 *
 * @package AdaTheme
 * @author Billy Wilcosky
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Get all statuses for dropdown
$all_statuses = \AdaTheme\ATS\Models\Candidate::get_all_statuses();
$all_tags     = \AdaTheme\ATS\Models\Candidate::get_all_unique_tags();
?>
<script type="application/json" id="ada-candidate-tags-data"><?php echo wp_json_encode( array_values( $all_tags ) ); ?></script>
<div class="ada-ats-candidates">
	<h1 class="ada-ats-page-title"><?php esc_html_e( 'Candidates', 'ada-theme' ); ?></h1>
	
	<?php if ( current_user_can( 'edit_ada_candidates' ) || current_user_can( 'manage_options' ) ) : ?>
		<div class="ada-bulk-actions" id="ada-bulk-actions" style="display: none;">
			<strong><?php esc_html_e( 'Bulk Actions:', 'ada-theme' ); ?></strong>
			<select id="ada-bulk-action-select" class="ada-ats-select">
				<option value=""><?php esc_html_e( '-- Select Action --', 'ada-theme' ); ?></option>
				<option value="update_status"><?php esc_html_e( 'Update Status', 'ada-theme' ); ?></option>
				<option value="assign_recruiter"><?php esc_html_e( 'Assign Recruiter', 'ada-theme' ); ?></option>
				<option value="assign_requisition"><?php esc_html_e( 'Assign Requisition', 'ada-theme' ); ?></option>
				<?php if ( current_user_can( 'delete_ada_candidates' ) || current_user_can( 'manage_options' ) ) : ?>
					<option value="delete"><?php esc_html_e( 'Delete', 'ada-theme' ); ?></option>
				<?php endif; ?>
			</select>
			<div id="ada-bulk-action-options" style="display: none; margin-top: 0.5rem;">
				<div id="ada-bulk-status-option" style="display: none;">
					<select id="ada-bulk-status" class="ada-ats-select">
						<?php foreach ( $all_statuses as $status ) : ?>
							<?php
							$status_name = $status['name'] ?? '';
							$status_slug = $status['slug'] ?? '';
							$steps = $status['steps'] ?? array();
							?>
							<?php if ( $status_slug ) : ?>
								<option value="<?php echo esc_attr( $status_slug ); ?>"><?php echo esc_html( $status_name ); ?></option>
								<?php if ( ! empty( $steps ) && is_array( $steps ) ) : ?>
									<?php foreach ( $steps as $step ) : ?>
										<?php
										$step_name = $step['name'] ?? '';
										$step_slug = $step['slug'] ?? '';
										?>
										<?php if ( $step_slug ) : ?>
											<option value="<?php echo esc_attr( $step_slug ); ?>">— <?php echo esc_html( $status_name ); ?>: <?php echo esc_html( $step_name ); ?></option>
										<?php endif; ?>
									<?php endforeach; ?>
								<?php endif; ?>
							<?php endif; ?>
						<?php endforeach; ?>
					</select>
				</div>
				<div id="ada-bulk-recruiter-option" style="display: none;">
					<select id="ada-bulk-recruiter" class="ada-ats-select">
						<option value=""><?php esc_html_e( '-- Select Recruiter --', 'ada-theme' ); ?></option>
						<?php
						$recruiters = get_users( array( 'role' => 'ada_recruiter' ) );
						foreach ( $recruiters as $recruiter ) :
						?>
							<option value="<?php echo esc_attr( $recruiter->ID ); ?>"><?php echo esc_html( $recruiter->display_name ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div id="ada-bulk-requisition-option" style="display: none;">
					<input type="number" id="ada-bulk-requisition" class="ada-ats-input" placeholder="<?php esc_attr_e( 'Requisition ID', 'ada-theme' ); ?>">
				</div>
			</div>
			<button type="button" id="ada-apply-bulk-action" class="ada-ats-button"><?php esc_html_e( 'Apply', 'ada-theme' ); ?></button>
			<button type="button" id="ada-cancel-bulk-action" class="ada-ats-button"><?php esc_html_e( 'Cancel', 'ada-theme' ); ?></button>
		</div>
	<?php endif; ?>
	
	<div class="ada-ats-filters">
		<div class="ada-filter-search-label">
			<div class="ada-filter-search-heading">
				<label for="ada-filter-search"><?php esc_html_e( 'Search:', 'ada-theme' ); ?></label>
				<button type="button" id="ada-search-help-toggle" class="ada-search-help-toggle" aria-expanded="false" aria-controls="ada-search-help-popover" title="<?php esc_attr_e( 'Boolean search help', 'ada-theme' ); ?>">?</button>
			</div>
			<input type="text" id="ada-filter-search" name="search" placeholder="<?php esc_attr_e( 'Name, email, tags, resume keywords…', 'ada-theme' ); ?>" autocomplete="off">
			<div id="ada-search-help-popover" class="ada-search-help-popover" hidden>
				<p class="ada-search-help-title"><?php esc_html_e( 'Boolean operators', 'ada-theme' ); ?></p>
				<ul>
					<li><code>python django</code> — <?php esc_html_e( 'AND (default)', 'ada-theme' ); ?></li>
					<li><code>python OR java</code> — <?php esc_html_e( 'match either term', 'ada-theme' ); ?></li>
					<li><code>python NOT junior</code> <?php esc_html_e( 'or', 'ada-theme' ); ?> <code>-junior</code> — <?php esc_html_e( 'exclude', 'ada-theme' ); ?></li>
					<li><code>+sql</code> — <?php esc_html_e( 'must include', 'ada-theme' ); ?></li>
					<li><code>"machine learning"</code> — <?php esc_html_e( 'exact phrase', 'ada-theme' ); ?></li>
				</ul>
			</div>
		</div>

		<label for="ada-filter-tag" class="ada-filter-tag-label">
			<?php esc_html_e( 'Tag:', 'ada-theme' ); ?>
			<span class="ada-tag-autocomplete">
				<input type="text" id="ada-filter-tag" name="tag" placeholder="<?php esc_attr_e( 'Exact tag filter', 'ada-theme' ); ?>" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="ada-tag-suggestions">
				<ul id="ada-tag-suggestions" class="ada-tag-suggestions" role="listbox" hidden></ul>
			</span>
		</label>
		
		<label for="ada-filter-requisition-id">
			<?php esc_html_e( 'Requisition Number:', 'ada-theme' ); ?>
			<input type="number" id="ada-filter-requisition-id" name="requisition_id" placeholder="<?php esc_attr_e( 'Enter requisition ID', 'ada-theme' ); ?>">
		</label>
		
		<!-- Status filter removed - status is now per-requisition, not global -->
		
		<?php if ( current_user_can( 'edit_ada_candidates' ) || current_user_can( 'manage_options' ) ) : ?>
			<label for="ada-filter-recruiter">
				<?php esc_html_e( 'Recruiter:', 'ada-theme' ); ?>
				<select id="ada-filter-recruiter" name="recruiter_id">
					<option value=""><?php esc_html_e( 'All', 'ada-theme' ); ?></option>
					<?php
					$recruiters = get_users( array( 'role' => 'ada_recruiter' ) );
					foreach ( $recruiters as $recruiter ) :
					?>
						<option value="<?php echo esc_attr( $recruiter->ID ); ?>"><?php echo esc_html( $recruiter->display_name ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
		<?php endif; ?>
		
		<button type="button" id="ada-filter-candidates-apply" class="ada-ats-button"><?php esc_html_e( 'Apply Filters', 'ada-theme' ); ?></button>
		<button type="button" id="ada-filter-candidates-clear" class="ada-ats-button"><?php esc_html_e( 'Clear', 'ada-theme' ); ?></button>
		<?php if ( current_user_can( 'read_ada_candidates' ) || current_user_can( 'manage_options' ) ) : ?>
			<button type="button" id="ada-export-candidates" class="ada-ats-button"><?php esc_html_e( 'Export CSV', 'ada-theme' ); ?></button>
		<?php endif; ?>
	</div>
	
	<div class="ada-ats-candidates-list" id="ada-candidates-list">
		<p><?php esc_html_e( 'Loading candidates...', 'ada-theme' ); ?></p>
	</div>
	
	<div id="ada-candidates-load-more" style="display: none; text-align: center; margin-top: 2rem;">
		<button type="button" id="ada-load-more-candidates" class="ada-ats-button"><?php esc_html_e( 'Load More', 'ada-theme' ); ?></button>
	</div>
</div>


<?php
/**
 * Ada Theme - ATS Candidate Detail Template
 *
 * @package AdaTheme
 * @author Billy Wilcosky
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Get candidate ID from query var or GET parameter
$candidate_id = get_query_var( 'ada_ats_id' );
if ( ! $candidate_id && isset( $_GET['id'] ) ) {
	$candidate_id = absint( $_GET['id'] );
}

// If no candidate ID, show error
if ( ! $candidate_id ) {
	?>
	<div class="ada-ats-error">
		<p><?php esc_html_e( 'Invalid candidate ID', 'ada-theme' ); ?></p>
		<p><a href="<?php echo esc_url( home_url( '/ats/candidates' ) ); ?>"><?php esc_html_e( 'Back to Candidates', 'ada-theme' ); ?></a></p>
	</div>
	<?php
	return;
}

// Check if user can edit
$can_edit = current_user_can( 'edit_ada_candidates' ) || current_user_can( 'manage_options' );
// Check if user can contact candidate (recruiters, admins, editors, approvers)
$can_contact = current_user_can( 'read_ada_candidates' ) || current_user_can( 'manage_options' );
$application_fields = get_option( 'ada_application_fields', array() );

// Get all statuses for dropdown
$all_statuses = \AdaTheme\ATS\Models\Candidate::get_all_statuses();
?>
<div class="ada-ats-candidate-detail" data-candidate-id="<?php echo esc_attr( $candidate_id ); ?>">
	<div id="ada-candidate-loading" class="ada-ats-loading">
		<p><?php esc_html_e( 'Loading candidate...', 'ada-theme' ); ?></p>
	</div>
	
	<div id="ada-candidate-content" class="ada-ats-candidate-content" style="display: none;">
		<div class="ada-ats-candidate-header">
			<h1 id="ada-candidate-name" class="ada-ats-page-title"></h1>
			<div class="ada-star-rating ada-star-rating-large" id="ada-candidate-rating-header">
				<?php for ( $i = 1; $i <= 5; $i++ ) : ?>
					<span class="ada-star" data-rating="<?php echo esc_attr( $i ); ?>" title="<?php echo esc_attr( $i ); ?> star<?php echo $i > 1 ? 's' : ''; ?>">★</span>
				<?php endfor; ?>
			</div>
			<div class="ada-ats-status-update">
				<label for="ada-candidate-status-select">
					<?php esc_html_e( 'Status:', 'ada-theme' ); ?>
					<select id="ada-candidate-status-select" name="status">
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
				</label>
				<button type="button" id="ada-update-status" class="ada-ats-button"><?php esc_html_e( 'Update Status', 'ada-theme' ); ?></button>
			</div>
		</div>
		
		<div class="ada-ats-candidate-info">
			<div class="ada-ats-candidate-section">
				<div class="ada-section-header">
					<h2><?php esc_html_e( 'Contact Information', 'ada-theme' ); ?></h2>
					<div style="display: flex; gap: 0.5rem;">
						<?php if ( $can_contact ) : ?>
							<button type="button" id="ada-contact-candidate-btn" class="ada-ats-button"><?php esc_html_e( 'Contact', 'ada-theme' ); ?></button>
						<?php endif; ?>
						<?php if ( $can_edit ) : ?>
							<button type="button" class="ada-ats-button ada-edit-toggle" data-section="contact"><?php esc_html_e( 'Edit', 'ada-theme' ); ?></button>
						<?php endif; ?>
					</div>
				</div>
				<div id="ada-candidate-contact-view" class="ada-view-mode">
					<p><strong><?php esc_html_e( 'Email:', 'ada-theme' ); ?></strong> <span id="ada-candidate-email"></span></p>
					<p><strong><?php esc_html_e( 'Phone:', 'ada-theme' ); ?></strong> <span id="ada-candidate-phone"></span></p>
				</div>
				<?php if ( $can_edit ) : ?>
					<div id="ada-candidate-contact-edit" class="ada-edit-mode" style="display: none;">
						<form id="ada-edit-contact-form" class="ada-ats-form">
							<label for="ada-edit-email">
								<?php esc_html_e( 'Email:', 'ada-theme' ); ?>
								<input type="email" id="ada-edit-email" name="email" required>
							</label>
							<label for="ada-edit-phone">
								<?php esc_html_e( 'Phone:', 'ada-theme' ); ?>
								<input type="text" id="ada-edit-phone" name="phone">
							</label>
							<div class="ada-form-actions">
								<button type="submit" class="ada-ats-button"><?php esc_html_e( 'Save', 'ada-theme' ); ?></button>
								<button type="button" class="ada-ats-button ada-cancel-edit" data-section="contact"><?php esc_html_e( 'Cancel', 'ada-theme' ); ?></button>
							</div>
						</form>
					</div>
				<?php endif; ?>
			</div>
			
			<div class="ada-ats-candidate-section">
				<div class="ada-section-header">
					<h2><?php esc_html_e( 'Requisitions', 'ada-theme' ); ?></h2>
				</div>
				<div id="ada-candidate-requisitions">
					<p><?php esc_html_e( 'Loading requisitions...', 'ada-theme' ); ?></p>
				</div>
			</div>
			
			<div class="ada-ats-candidate-section">
				<div class="ada-section-header">
					<h2><?php esc_html_e( 'Application Details', 'ada-theme' ); ?></h2>
					<?php if ( $can_edit ) : ?>
						<button type="button" class="ada-ats-button ada-edit-toggle" data-section="application"><?php esc_html_e( 'Edit', 'ada-theme' ); ?></button>
					<?php endif; ?>
				</div>
				<div id="ada-candidate-application-view" class="ada-view-mode">
					<div id="ada-candidate-application"></div>
				</div>
				<?php if ( $can_edit ) : ?>
					<div id="ada-candidate-application-edit" class="ada-edit-mode" style="display: none;">
						<form id="ada-edit-application-form" class="ada-ats-form">
							<div id="ada-application-fields-edit"></div>
							<div class="ada-form-actions">
								<button type="submit" class="ada-ats-button"><?php esc_html_e( 'Save', 'ada-theme' ); ?></button>
								<button type="button" class="ada-ats-button ada-cancel-edit" data-section="application"><?php esc_html_e( 'Cancel', 'ada-theme' ); ?></button>
							</div>
						</form>
					</div>
				<?php endif; ?>
			</div>
			
			<div class="ada-ats-candidate-section">
				<div class="ada-section-header">
					<h2><?php esc_html_e( 'Resume', 'ada-theme' ); ?></h2>
					<?php if ( $can_edit ) : ?>
						<button type="button" class="ada-ats-button" id="ada-upload-resume-btn"><?php esc_html_e( 'Upload Resume', 'ada-theme' ); ?></button>
					<?php endif; ?>
				</div>
				<div id="ada-candidate-resume"></div>
				<?php if ( $can_edit ) : ?>
					<input type="file" id="ada-resume-upload" accept=".pdf,.doc,.docx" style="display: none;">
				<?php endif; ?>
			</div>
			
			<?php if ( $can_edit ) : ?>
				<div class="ada-ats-candidate-section">
					<div class="ada-section-header">
						<h2><?php esc_html_e( 'Internal Notes', 'ada-theme' ); ?></h2>
					</div>
					<div id="ada-candidate-notes-list" class="ada-ats-notes-list"></div>
					<form id="ada-add-note-form" class="ada-ats-form">
						<textarea id="ada-note-content" class="ada-quill-editor" rows="4" placeholder="<?php esc_attr_e( 'Add an internal note...', 'ada-theme' ); ?>"></textarea>
						<button type="submit" class="ada-ats-button"><?php esc_html_e( 'Add Note', 'ada-theme' ); ?></button>
					</form>
				</div>
			<?php endif; ?>

			<?php if ( $can_edit ) : ?>
				<div class="ada-ats-candidate-section">
					<div class="ada-section-header">
						<h2><?php esc_html_e( 'Tags', 'ada-theme' ); ?></h2>
					</div>
					<div id="ada-candidate-tags-display" class="ada-candidate-tags-display"></div>
					<div class="ada-tags-section">
						<label for="ada-candidate-tags"><?php esc_html_e( 'Tags (comma-separated):', 'ada-theme' ); ?></label>
						<input type="text" id="ada-candidate-tags" class="ada-ats-input" placeholder="<?php esc_attr_e( 'e.g., Technical, Remote, Senior', 'ada-theme' ); ?>">
						<button type="button" id="ada-save-tags" class="ada-ats-button"><?php esc_html_e( 'Save Tags', 'ada-theme' ); ?></button>
					</div>
					<div class="ada-recruiter-assignment">
						<label for="ada-assign-recruiter"><?php esc_html_e( 'Assign Recruiter:', 'ada-theme' ); ?></label>
						<select id="ada-assign-recruiter" class="ada-ats-select">
							<option value=""><?php esc_html_e( '-- Unassigned --', 'ada-theme' ); ?></option>
							<?php
							$recruiters = get_users( array( 'role' => 'ada_recruiter' ) );
							foreach ( $recruiters as $recruiter ) :
							?>
								<option value="<?php echo esc_attr( $recruiter->ID ); ?>"><?php echo esc_html( $recruiter->display_name ); ?></option>
							<?php endforeach; ?>
						</select>
						<button type="button" id="ada-save-recruiter" class="ada-ats-button"><?php esc_html_e( 'Assign', 'ada-theme' ); ?></button>
					</div>
				</div>
			<?php endif; ?>

			<div class="ada-ats-candidate-section">
				<h2><?php esc_html_e( 'Timeline', 'ada-theme' ); ?></h2>
				<div id="ada-candidate-timeline" class="ada-ats-timeline"></div>
			</div>
		</div>
	</div>
</div>

<!-- Email Candidate Modal -->
<?php if ( $can_contact ) : ?>
<div id="ada-email-candidate-modal-overlay" class="ada-email-modal-overlay" style="display: none;" role="dialog" aria-modal="true" aria-labelledby="ada-email-modal-title" aria-describedby="ada-email-modal-description">
	<div class="ada-email-modal-container">
		<div class="ada-email-modal-header">
			<h3 id="ada-email-modal-title" class="ada-email-modal-title"><?php esc_html_e( 'Email Candidate', 'ada-theme' ); ?></h3>
			<button type="button" class="ada-email-modal-close" aria-label="<?php esc_attr_e( 'Close', 'ada-theme' ); ?>">&times;</button>
		</div>
		<div class="ada-email-modal-body" id="ada-email-modal-description">
			<form id="ada-email-candidate-form" class="ada-ats-form">
				<input type="hidden" id="ada-email-candidate-id" name="candidate_id" value="">
				
				<label for="ada-email-candidate-email">
					<?php esc_html_e( 'To:', 'ada-theme' ); ?>
					<input type="text" id="ada-email-candidate-email" name="email" readonly class="ada-ats-input" style="background-color: var(--ada-surface-secondary);" aria-readonly="true">
				</label>
				
				<label for="ada-email-candidate-subject">
					<?php esc_html_e( 'Subject:', 'ada-theme' ); ?>
					<input type="text" id="ada-email-candidate-subject" name="subject" required class="ada-ats-input" placeholder="<?php esc_attr_e( 'Enter email subject', 'ada-theme' ); ?>">
				</label>
				
				<label for="ada-email-candidate-message">
					<?php esc_html_e( 'Message:', 'ada-theme' ); ?>
					<textarea id="ada-email-candidate-message" name="message" required rows="10" class="ada-ats-input ada-quill-editor" placeholder="<?php esc_attr_e( 'Enter your message', 'ada-theme' ); ?>"></textarea>
				</label>
				
				<div class="ada-email-modal-buttons">
					<button type="submit" class="ada-ats-button"><?php esc_html_e( 'Send Email', 'ada-theme' ); ?></button>
					<button type="button" class="ada-ats-button ada-email-modal-cancel"><?php esc_html_e( 'Cancel', 'ada-theme' ); ?></button>
				</div>
			</form>
		</div>
	</div>
</div>
<?php endif; ?>


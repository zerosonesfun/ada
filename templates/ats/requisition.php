<?php
/**
 * Ada Theme - ATS Requisition Detail Template
 *
 * @package AdaTheme
 * @author Billy Wilcosky
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Get requisition ID from query var or GET parameter
$requisition_id = get_query_var( 'ada_ats_id' );
if ( ! $requisition_id && isset( $_GET['id'] ) ) {
	$requisition_id = absint( $_GET['id'] );
}

if ( ! $requisition_id ) {
	?>
	<div class="ada-ats-error">
		<p><?php esc_html_e( 'Invalid requisition ID', 'ada-theme' ); ?></p>
		<p><a href="<?php echo esc_url( home_url( '/ats/requisitions' ) ); ?>"><?php esc_html_e( 'Back to Requisitions', 'ada-theme' ); ?></a></p>
	</div>
	<?php
	return;
}

$requisition = get_post( $requisition_id );
if ( ! $requisition || 'ada_requisition' !== $requisition->post_type ) {
	?>
	<div class="ada-ats-error">
		<p><?php esc_html_e( 'Requisition not found', 'ada-theme' ); ?></p>
		<p><a href="<?php echo esc_url( home_url( '/ats/requisitions' ) ); ?>"><?php esc_html_e( 'Back to Requisitions', 'ada-theme' ); ?></a></p>
	</div>
	<?php
	return;
}

// Check permissions
if ( ! current_user_can( 'read_ada_requisitions' ) && ! current_user_can( 'manage_options' ) ) {
	?>
	<div class="ada-ats-error">
		<p><?php esc_html_e( 'You do not have permission to view this requisition', 'ada-theme' ); ?></p>
	</div>
	<?php
	return;
}

// Clear any caches to ensure fresh data (but only if not in admin/ajax context to avoid performance issues)
if ( ! defined( 'DOING_AJAX' ) || ! DOING_AJAX ) {
	clean_post_cache( $requisition_id );
	wp_cache_delete( $requisition_id, 'post_meta' );
}

$location = get_post_meta( $requisition_id, 'ada_location', true );
$department = get_post_meta( $requisition_id, 'ada_department', true );
$salary_range = get_post_meta( $requisition_id, 'ada_salary_range', true );
$job_description = get_post_meta( $requisition_id, 'ada_job_description', true );

// Get status - use no_cache parameter to bypass cache
$status = get_post_meta( $requisition_id, 'ada_requisition_status', true );
// If status is empty or false, try getting it fresh without cache
if ( empty( $status ) || false === $status ) {
	// Clear cache and try again
	wp_cache_delete( $requisition_id, 'post_meta' );
	$status = get_post_meta( $requisition_id, 'ada_requisition_status', true );
}
// Normalize status - ensure it's a string and handle empty values
if ( empty( $status ) ) {
	$status = 'pending';
} else {
	$status = sanitize_text_field( $status );
}
$knockout_questions = get_post_meta( $requisition_id, 'ada_knockout_questions', true );
if ( ! is_array( $knockout_questions ) ) {
	$knockout_questions = array();
}

$can_edit = current_user_can( 'edit_ada_requisitions' ) || current_user_can( 'manage_options' );
$can_approve = current_user_can( 'approve_requisitions' ) || current_user_can( 'manage_options' );
$can_change_status = $can_approve || in_array( 'ada_recruiter', (array) wp_get_current_user()->roles, true );
$current_user = wp_get_current_user();
$can_manage_knockouts = $can_edit || in_array( 'ada_approver', $current_user->roles, true ) || in_array( 'ada_recruiter', $current_user->roles, true ) || in_array( 'editor', $current_user->roles, true );
$assigned_recruiter = get_post_meta( $requisition_id, 'ada_assigned_recruiter', true );
// Ensure it's an integer for proper comparison
if ( $assigned_recruiter ) {
	$assigned_recruiter = absint( $assigned_recruiter );
} else {
	$assigned_recruiter = 0;
}

// Get list of recruiters for assignment
$recruiters = array();
if ( $can_approve ) {
	$recruiter_users = get_users( array( 'role' => 'ada_recruiter' ) );
	foreach ( $recruiter_users as $user ) {
		$recruiters[] = array(
			'id'   => $user->ID,
			'name' => $user->display_name,
		);
	}
}
?>
<div class="ada-ats-requisition-detail">
	<div class="ada-ats-requisition-header" style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 1rem;">
		<div>
			<h1 class="ada-ats-page-title"><?php echo esc_html( $requisition->post_title ); ?></h1>
			<p><a href="<?php echo esc_url( home_url( '/ats/requisitions' ) ); ?>"><?php esc_html_e( '← Back to Requisitions', 'ada-theme' ); ?></a></p>
		</div>
		<?php if ( in_array( $status, array( 'approved', 'approved_unposted' ), true ) ) : ?>
			<div style="text-align: right;">
				<a href="<?php echo esc_url( home_url( '/ats/job/' . $requisition_id ) ); ?>" target="_blank" class="ada-ats-button" style="display: inline-block;">
					<?php esc_html_e( 'View Public Job Page', 'ada-theme' ); ?>
					<span style="font-size: 0.8em; margin-left: 0.25rem;">↗</span>
				</a>
			</div>
		<?php endif; ?>
	</div>
	
	<?php if ( $can_approve && 'pending' === $status ) : ?>
		<div class="ada-ats-info-section ada-ats-approval-section">
			<h2><?php esc_html_e( 'Approve Requisition', 'ada-theme' ); ?></h2>
			<form id="ada-approve-requisition-form" class="ada-ats-form">
				<input type="hidden" name="requisition_id" value="<?php echo esc_attr( $requisition_id ); ?>">
				<?php wp_nonce_field( 'ada-ajax', 'nonce' ); ?>
				
				<label for="ada-approve-recruiter">
					<?php esc_html_e( 'Assign Recruiter:', 'ada-theme' ); ?>
					<select id="ada-approve-recruiter" name="recruiter_id" required>
						<option value=""><?php esc_html_e( '-- Select Recruiter --', 'ada-theme' ); ?></option>
						<?php foreach ( $recruiters as $recruiter ) : ?>
							<option value="<?php echo esc_attr( $recruiter['id'] ); ?>" <?php selected( $assigned_recruiter, $recruiter['id'] ); ?>>
								<?php echo esc_html( $recruiter['name'] ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</label>
				
				<label for="ada-approve-post-status">
					<?php esc_html_e( 'Posting Status:', 'ada-theme' ); ?>
					<select id="ada-approve-post-status" name="post_status">
						<option value="approved"><?php esc_html_e( 'Approved (Post to job listings)', 'ada-theme' ); ?></option>
						<option value="approved_unposted"><?php esc_html_e( 'Approved - Unposted (Do not post to job listings)', 'ada-theme' ); ?></option>
					</select>
					<small><?php esc_html_e( 'Choose whether this requisition should appear in public job listings', 'ada-theme' ); ?></small>
				</label>
				
				<div class="ada-approval-buttons">
					<button type="button" id="ada-approve-btn" class="ada-ats-button"><?php esc_html_e( 'Approve', 'ada-theme' ); ?></button>
					<button type="button" id="ada-deny-btn" class="ada-ats-button"><?php esc_html_e( 'Deny', 'ada-theme' ); ?></button>
				</div>
			</form>
		</div>
	<?php endif; ?>
	
	<div class="ada-ats-requisition-info">
		<div class="ada-ats-info-section">
			<h2><?php esc_html_e( 'Details', 'ada-theme' ); ?></h2>
			<?php
			// Get hiring manager
			$hiring_manager = get_userdata( $requisition->post_author );
			if ( $hiring_manager ) :
			?>
				<p><strong><?php esc_html_e( 'Hiring Manager:', 'ada-theme' ); ?></strong> <?php echo esc_html( $hiring_manager->display_name ); ?></p>
			<?php endif; ?>
			<?php if ( $assigned_recruiter && $assigned_recruiter > 0 ) : 
				$recruiter_user = get_userdata( $assigned_recruiter );
				if ( $recruiter_user ) :
			?>
				<p><strong><?php esc_html_e( 'Assigned Recruiter:', 'ada-theme' ); ?></strong> <?php echo esc_html( $recruiter_user->display_name ); ?></p>
			<?php endif; endif; ?>
			<?php if ( $location ) : ?>
				<p><strong><?php esc_html_e( 'Location:', 'ada-theme' ); ?></strong> <?php echo esc_html( $location ); ?></p>
			<?php endif; ?>
			<?php if ( $department ) : ?>
				<p><strong><?php esc_html_e( 'Department:', 'ada-theme' ); ?></strong> <?php echo esc_html( $department ); ?></p>
			<?php endif; ?>
			<?php if ( $salary_range ) : ?>
				<p><strong><?php esc_html_e( 'Salary Range:', 'ada-theme' ); ?></strong> <?php echo esc_html( $salary_range ); ?></p>
			<?php endif; ?>
			
			<?php if ( $can_change_status ) : ?>
				<div class="ada-ats-status-update">
					<label for="ada-requisition-status-select" style="display: flex; flex-direction: column; gap: 0.5rem;">
						<strong><?php esc_html_e( 'Status:', 'ada-theme' ); ?></strong>
						<select id="ada-requisition-status-select" name="status" style="background: var(--ada-surface); color: var(--ada-text); border: 1px solid var(--ada-border); padding: 0.75rem; font-family: inherit; font-size: 1rem; max-width: 300px; box-sizing: border-box;">
							<option value="pending" <?php selected( $status, 'pending' ); ?>><?php esc_html_e( 'Pending', 'ada-theme' ); ?></option>
							<option value="approved" <?php selected( $status, 'approved' ); ?>><?php esc_html_e( 'Approved', 'ada-theme' ); ?></option>
							<option value="approved_unposted" <?php selected( $status, 'approved_unposted' ); ?>><?php esc_html_e( 'Approved - Unposted', 'ada-theme' ); ?></option>
							<option value="denied" <?php selected( $status, 'denied' ); ?>><?php esc_html_e( 'Denied', 'ada-theme' ); ?></option>
							<option value="closed" <?php selected( $status, 'closed' ); ?>><?php esc_html_e( 'Closed', 'ada-theme' ); ?></option>
						</select>
					</label>
					<button type="button" id="ada-update-requisition-status" class="ada-ats-button" style="margin-top: 0.5rem;"><?php esc_html_e( 'Update Status', 'ada-theme' ); ?></button>
				</div>
			<?php else : ?>
				<p><strong><?php esc_html_e( 'Status:', 'ada-theme' ); ?></strong> <?php 
					$status_labels = array(
						'pending' => __( 'Pending', 'ada-theme' ),
						'approved' => __( 'Approved', 'ada-theme' ),
						'approved_unposted' => __( 'Approved - Unposted', 'ada-theme' ),
						'denied' => __( 'Denied', 'ada-theme' ),
						'closed' => __( 'Closed', 'ada-theme' ),
					);
					echo esc_html( $status_labels[ $status ] ?? ucfirst( $status ) ); 
				?></p>
			<?php endif; ?>
			
			<?php if ( $can_manage_knockouts ) : ?>
				<div class="ada-knockout-buttons" style="margin-top: 1.5rem; display: flex; gap: 1rem; flex-wrap: wrap;">
					<button type="button" id="ada-add-knockout-btn" class="ada-ats-button"><?php esc_html_e( 'Add Knock Out(s)', 'ada-theme' ); ?></button>
					<button type="button" id="ada-view-knockout-btn" class="ada-ats-button"><?php esc_html_e( 'View Knock Out(s)', 'ada-theme' ); ?></button>
				</div>
			<?php endif; ?>
		</div>
		
		<?php if ( $job_description ) : ?>
			<div class="ada-ats-info-section">
				<h2><?php esc_html_e( 'Job Description', 'ada-theme' ); ?></h2>
				<div class="ada-ats-description">
					<?php echo wp_kses_post( wpautop( $job_description ) ); ?>
				</div>
			</div>
		<?php endif; ?>
		
		
		<div class="ada-ats-requisition-section">
			<h2><?php esc_html_e( 'Candidates', 'ada-theme' ); ?></h2>
			<div id="ada-requisition-candidates-container">
				<div class="ada-admin-filters" style="margin-bottom: 1rem;">
					<div style="display: flex; gap: 1rem; flex-wrap: wrap; align-items: flex-end;">
						<div>
							<label for="ada-candidates-search" style="display: block; margin-bottom: 0.25rem;">
								<?php esc_html_e( 'Search:', 'ada-theme' ); ?>
							</label>
							<input type="text" id="ada-candidates-search" class="ada-ats-input" placeholder="<?php esc_attr_e( 'Search candidates...', 'ada-theme' ); ?>" style="min-width: 200px;">
						</div>
						<div>
							<label for="ada-candidates-status-filter" style="display: block; margin-bottom: 0.25rem;">
								<?php esc_html_e( 'Status:', 'ada-theme' ); ?>
							</label>
							<select id="ada-candidates-status-filter" class="ada-ats-input">
								<option value=""><?php esc_html_e( 'All Statuses', 'ada-theme' ); ?></option>
								<?php
								$all_statuses = \AdaTheme\ATS\Models\Candidate::get_all_statuses();
								foreach ( $all_statuses as $status ) :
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
						<div>
							<button type="button" id="ada-candidates-search-btn" class="ada-ats-button"><?php esc_html_e( 'Search', 'ada-theme' ); ?></button>
							<button type="button" id="ada-candidates-clear-btn" class="ada-ats-button" style="margin-left: 0.5rem;"><?php esc_html_e( 'Clear', 'ada-theme' ); ?></button>
						</div>
					</div>
				</div>
				<div id="ada-requisition-candidates-loading" class="ada-ats-loading" style="display: none;">
					<p><?php esc_html_e( 'Loading candidates...', 'ada-theme' ); ?></p>
				</div>
				<div id="ada-requisition-candidates-table-wrapper" style="overflow-x: auto;">
					<table id="ada-requisition-candidates-table" class="ada-ats-table" style="width: 100%; border-collapse: collapse;">
						<thead>
							<tr>
								<th style="cursor: pointer;" data-sort="name"><?php esc_html_e( 'Name', 'ada-theme' ); ?> ↕</th>
								<th style="cursor: pointer;" data-sort="status"><?php esc_html_e( 'Status', 'ada-theme' ); ?> ↕</th>
								<th style="cursor: pointer;" data-sort="date"><?php esc_html_e( 'Date Applied', 'ada-theme' ); ?> ↕</th>
								<th><?php esc_html_e( 'Email', 'ada-theme' ); ?></th>
								<th><?php esc_html_e( 'Phone', 'ada-theme' ); ?></th>
								<th><?php esc_html_e( 'Resume', 'ada-theme' ); ?></th>
							</tr>
						</thead>
						<tbody id="ada-requisition-candidates-tbody">
							<tr>
								<td colspan="6"><?php esc_html_e( 'Loading candidates...', 'ada-theme' ); ?></td>
							</tr>
						</tbody>
					</table>
				</div>
				<div id="ada-requisition-candidates-pagination" style="margin-top: 1rem; text-align: center;">
					<button type="button" id="ada-candidates-load-more" class="ada-ats-button" style="display: none;">
						<?php esc_html_e( 'Load More', 'ada-theme' ); ?>
					</button>
				</div>
			</div>
		</div>
	</div>
</div>

<!-- Knockout Questions Modals -->
<?php if ( $can_manage_knockouts ) : ?>
<div id="ada-knockout-modal-overlay" class="ada-knockout-modal-overlay" style="display: none;">
	<div class="ada-knockout-modal-container">
		<div class="ada-knockout-modal-header">
			<h3 class="ada-knockout-modal-title"></h3>
			<button type="button" class="ada-knockout-modal-close" aria-label="Close">&times;</button>
		</div>
		<div class="ada-knockout-modal-body">
			<!-- Add Form Content -->
			<div id="ada-knockout-add-content" style="display: none;">
				<form id="ada-add-knockout-question-form" class="ada-knockout-question-form">
					<input type="hidden" name="requisition_id" value="<?php echo esc_attr( $requisition_id ); ?>">
					<?php wp_nonce_field( 'ada_knockout_questions', 'nonce' ); ?>
					
					<label>
						<?php esc_html_e( 'Question:', 'ada-theme' ); ?>
						<input type="text" name="question" required placeholder="<?php esc_attr_e( 'e.g., Do you have 5 years of experience?', 'ada-theme' ); ?>">
					</label>
					
					<label>
						<?php esc_html_e( 'Answer Options (one per line):', 'ada-theme' ); ?>
						<textarea name="options_text" rows="4" required placeholder="<?php esc_attr_e( 'Yes&#10;No&#10;Maybe', 'ada-theme' ); ?>"></textarea>
						<small><?php esc_html_e( 'Enter each answer option on a new line', 'ada-theme' ); ?></small>
					</label>
					
					<label>
						<?php esc_html_e( 'Correct Answer:', 'ada-theme' ); ?>
						<input type="text" name="correct_answer" required placeholder="<?php esc_attr_e( 'e.g., Yes', 'ada-theme' ); ?>">
						<small><?php esc_html_e( 'Must match one of the answer options exactly', 'ada-theme' ); ?></small>
					</label>
					
					<div class="ada-knockout-modal-buttons">
						<button type="submit" class="ada-ats-button"><?php esc_html_e( 'Add Question', 'ada-theme' ); ?></button>
						<button type="button" class="ada-ats-button ada-knockout-modal-cancel"><?php esc_html_e( 'Cancel', 'ada-theme' ); ?></button>
					</div>
				</form>
			</div>
			
			<!-- View Content -->
			<div id="ada-knockout-view-content" style="display: none;">
				<div id="ada-knockout-questions-list" class="ada-knockout-questions-list">
					<p class="ada-knockout-loading"><?php esc_html_e( 'Loading questions...', 'ada-theme' ); ?></p>
				</div>
			</div>
		</div>
	</div>
</div>
<?php endif; ?>

<script type="text/javascript">
jQuery(document).ready(function($) {
	const requisitionId = <?php echo esc_js( $requisition_id ); ?>;
	const knockoutNonce = '<?php echo esc_js( wp_create_nonce( 'ada_knockout_questions' ) ); ?>';
	
	// Modal functions
	function openKnockoutModal(mode) {
		$('#ada-knockout-modal-overlay').show();
		if (mode === 'add') {
			$('.ada-knockout-modal-title').text('<?php echo esc_js( __( 'Add Knock Out Question', 'ada-theme' ) ); ?>');
			$('#ada-knockout-add-content').show();
			$('#ada-knockout-view-content').hide();
		} else if (mode === 'view') {
			$('.ada-knockout-modal-title').text('<?php echo esc_js( __( 'View Knock Out Questions', 'ada-theme' ) ); ?>');
			$('#ada-knockout-add-content').hide();
			$('#ada-knockout-view-content').show();
			loadKnockoutQuestions();
		}
	}
	
	function closeKnockoutModal() {
		$('#ada-knockout-modal-overlay').hide();
		$('#ada-add-knockout-question-form')[0].reset();
	}
	
	// Open add modal
	$('#ada-add-knockout-btn').on('click', function() {
		openKnockoutModal('add');
	});
	
	// Open view modal
	$('#ada-view-knockout-btn').on('click', function() {
		openKnockoutModal('view');
	});
	
	// Close modal
	$('.ada-knockout-modal-close, .ada-knockout-modal-cancel, .ada-knockout-modal-overlay').on('click', function(e) {
		if (e.target === this || $(e.target).hasClass('ada-knockout-modal-close') || $(e.target).hasClass('ada-knockout-modal-cancel')) {
			closeKnockoutModal();
		}
	});
	
	// Prevent modal from closing when clicking inside
	$('.ada-knockout-modal-container').on('click', function(e) {
		e.stopPropagation();
	});
	
	// Load knockout questions for view
	function loadKnockoutQuestions() {
		$('#ada-knockout-questions-list').html('<p class="ada-knockout-loading"><?php echo esc_js( __( 'Loading questions...', 'ada-theme' ) ); ?></p>');
		
		$.ajax({
			url: adaATS.ajaxUrl,
			type: 'POST',
			data: {
				action: 'ada_get_knockout_questions',
				nonce: knockoutNonce,
				requisition_id: requisitionId,
			},
			success: function(response) {
				if (response.success && response.data && response.data.length > 0) {
					let html = '';
					response.data.forEach(function(question, index) {
						html += '<div class="ada-knockout-question-item" data-question-index="' + index + '">';
						html += '<div class="ada-question-header">';
						html += '<strong>' + $('<div>').text(question.question || '').html() + '</strong>';
						html += '<button type="button" class="ada-remove-question-btn ada-ats-button" data-question-index="' + index + '"><?php echo esc_js( __( 'Delete', 'ada-theme' ) ); ?></button>';
						html += '</div>';
						html += '<div class="ada-question-details">';
						html += '<p><strong><?php echo esc_js( __( 'Options:', 'ada-theme' ) ); ?></strong></p>';
						html += '<ul>';
						if (question.options && question.options.length > 0) {
							question.options.forEach(function(option) {
								html += '<li>';
								html += $('<div>').text(option).html();
								if (option === (question.correct_answer || '')) {
									html += ' <strong>(<?php echo esc_js( __( 'Correct Answer', 'ada-theme' ) ); ?>)</strong>';
								}
								html += '</li>';
							});
						}
						html += '</ul>';
						html += '</div>';
						html += '</div>';
					});
					$('#ada-knockout-questions-list').html(html);
				} else {
					$('#ada-knockout-questions-list').html('<p class="ada-no-questions"><?php echo esc_js( __( 'No knockout questions have been added yet.', 'ada-theme' ) ); ?></p>');
				}
			},
			error: function() {
				$('#ada-knockout-questions-list').html('<p class="ada-knockout-error"><?php echo esc_js( __( 'Error loading questions', 'ada-theme' ) ); ?></p>');
			}
		});
	}
	
	// Add knock-out question
	$('#ada-add-knockout-question-form').on('submit', function(e) {
		e.preventDefault();
		
		const form = $(this);
		const optionsText = form.find('textarea[name="options_text"]').val();
		const options = optionsText.split('\n').map(function(opt) {
			return opt.trim();
		}).filter(function(opt) {
			return opt.length > 0;
		});
		
		const data = {
			action: 'ada_add_knockout_question',
			nonce: form.find('input[name="nonce"]').val(),
			requisition_id: form.find('input[name="requisition_id"]').val(),
			question: form.find('input[name="question"]').val(),
			options: options,
			correct_answer: form.find('input[name="correct_answer"]').val(),
		};
		
		$.ajax({
			url: adaATS.ajaxUrl,
			type: 'POST',
			data: data,
			success: function(response) {
				if (response.success) {
					if (typeof AdaDialogs !== 'undefined') {
						AdaDialogs.alert('<?php echo esc_js( __( 'Question added successfully', 'ada-theme' ) ); ?>').then(function() {
							closeKnockoutModal();
						});
					} else {
						alert('<?php echo esc_js( __( 'Question added successfully', 'ada-theme' ) ); ?>');
						closeKnockoutModal();
					}
				} else {
					if (typeof AdaDialogs !== 'undefined') {
						AdaDialogs.alert('Error: ' + (response.data.message || 'Unknown error'));
					} else {
						alert('Error: ' + (response.data.message || 'Unknown error'));
					}
				}
			},
			error: function() {
				if (typeof AdaDialogs !== 'undefined') {
					AdaDialogs.alert('<?php echo esc_js( __( 'Error adding question', 'ada-theme' ) ); ?>');
				} else {
					alert('<?php echo esc_js( __( 'Error adding question', 'ada-theme' ) ); ?>');
				}
			}
		});
	});
	
	// Remove knock-out question
	$(document).on('click', '.ada-remove-question-btn', function() {
		const self = this;
		const questionIndex = $(self).data('question-index');
		
		if (typeof AdaDialogs !== 'undefined') {
			AdaDialogs.confirm('<?php echo esc_js( __( 'Are you sure you want to delete this question?', 'ada-theme' ) ); ?>', '<?php echo esc_js( __( 'Confirm Delete', 'ada-theme' ) ); ?>').then(function(confirmed) {
				if (!confirmed) {
					return;
				}
				removeQuestion(questionIndex);
			});
		} else {
			if (!confirm('<?php echo esc_js( __( 'Are you sure you want to delete this question?', 'ada-theme' ) ); ?>')) {
				return;
			}
			removeQuestion(questionIndex);
		}
		
		function removeQuestion(index) {
			const data = {
				action: 'ada_remove_knockout_question',
				nonce: knockoutNonce,
				requisition_id: requisitionId,
				question_index: index,
			};
			
			$.ajax({
				url: adaATS.ajaxUrl,
				type: 'POST',
				data: data,
				success: function(response) {
					if (response.success) {
						loadKnockoutQuestions(); // Reload the list
						if (typeof AdaDialogs !== 'undefined') {
							AdaDialogs.alert('<?php echo esc_js( __( 'Question deleted successfully', 'ada-theme' ) ); ?>');
						} else {
							alert('<?php echo esc_js( __( 'Question deleted successfully', 'ada-theme' ) ); ?>');
						}
					} else {
						if (typeof AdaDialogs !== 'undefined') {
							AdaDialogs.alert('Error: ' + (response.data.message || 'Unknown error'));
						} else {
							alert('Error: ' + (response.data.message || 'Unknown error'));
						}
					}
				},
				error: function() {
					if (typeof AdaDialogs !== 'undefined') {
						AdaDialogs.alert('<?php echo esc_js( __( 'Error removing question', 'ada-theme' ) ); ?>');
					} else {
						alert('<?php echo esc_js( __( 'Error removing question', 'ada-theme' ) ); ?>');
					}
				}
			});
		}
	});
	
	// Update requisition status
	$('#ada-update-requisition-status').on('click', function() {
		const requisitionId = <?php echo esc_js( $requisition_id ); ?>;
		const newStatus = $('#ada-requisition-status-select').val();
		
		if (!newStatus) {
			if (typeof AdaDialogs !== 'undefined') {
				AdaDialogs.alert('<?php echo esc_js( __( 'Please select a status', 'ada-theme' ) ); ?>');
			} else {
				alert('<?php echo esc_js( __( 'Please select a status', 'ada-theme' ) ); ?>');
			}
			return;
		}
		
		$.ajax({
			url: adaATS.ajaxUrl,
			type: 'POST',
			data: {
				action: 'ada_update_requisition_status',
				nonce: adaATS.ajaxNonce,
				requisition_id: requisitionId,
				status: newStatus,
			},
			success: function(response) {
				if (response.success) {
					if (typeof AdaDialogs !== 'undefined') {
						AdaDialogs.alert('<?php echo esc_js( __( 'Status updated successfully', 'ada-theme' ) ); ?>').then(function() {
							location.reload();
						});
					} else {
						alert('<?php echo esc_js( __( 'Status updated successfully', 'ada-theme' ) ); ?>');
						location.reload();
					}
				} else {
					if (typeof AdaDialogs !== 'undefined') {
						AdaDialogs.alert('Error: ' + (response.data.message || '<?php echo esc_js( __( 'Unknown error', 'ada-theme' ) ); ?>'));
					} else {
						alert('Error: ' + (response.data.message || '<?php echo esc_js( __( 'Unknown error', 'ada-theme' ) ); ?>'));
					}
				}
			},
			error: function() {
				if (typeof AdaDialogs !== 'undefined') {
					AdaDialogs.alert('<?php echo esc_js( __( 'Error updating status', 'ada-theme' ) ); ?>');
				} else {
					alert('<?php echo esc_js( __( 'Error updating status', 'ada-theme' ) ); ?>');
					}
				}
		});
	});
});
</script>


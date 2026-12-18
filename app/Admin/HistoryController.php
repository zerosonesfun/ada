<?php
/**
 * Ada Theme - Admin History Controller
 *
 * @package AdaTheme\Admin
 * @author Billy Wilcosky
 * @since 1.0.0
 */

namespace AdaTheme\Admin;

use AdaTheme\ATS\Models\Candidate;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin history controller
 */
class HistoryController {

	/**
	 * Initialize controller
	 */
	public static function init() {
		$instance = new self();
		$instance->setup_hooks();
	}

	/**
	 * Setup hooks
	 */
	private function setup_hooks() {
		add_action( 'admin_menu', array( $this, 'add_admin_pages' ) );
		add_action( 'wp_ajax_ada_get_all_activity', array( $this, 'ajax_get_all_activity' ) );
		add_action( 'wp_ajax_ada_get_all_timelines', array( $this, 'ajax_get_all_timelines' ) );
		add_action( 'wp_ajax_ada_delete_timeline_event', array( $this, 'ajax_delete_timeline_event' ) );
		add_action( 'wp_ajax_ada_delete_activity_event', array( $this, 'ajax_delete_activity_event' ) );
	}

	/**
	 * Add admin pages
	 */
	public function add_admin_pages() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Add main menu page
		add_menu_page(
			__( 'Ada History', 'ada-theme' ),
			__( 'Ada History', 'ada-theme' ),
			'manage_options',
			'ada-activity-history',
			array( $this, 'render_activity_history_page' ),
			'dashicons-list-view',
			30
		);

		// Add submenu pages
		add_submenu_page(
			'ada-activity-history',
			__( 'Activity History', 'ada-theme' ),
			__( 'Activity History', 'ada-theme' ),
			'manage_options',
			'ada-activity-history',
			array( $this, 'render_activity_history_page' )
		);

		add_submenu_page(
			'ada-activity-history',
			__( 'Timeline History', 'ada-theme' ),
			__( 'Timeline History', 'ada-theme' ),
			'manage_options',
			'ada-timeline-history',
			array( $this, 'render_timeline_history_page' )
		);
	}

	/**
	 * Render activity history page
	 */
	public function render_activity_history_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'ada-theme' ) );
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Activity History', 'ada-theme' ); ?></h1>
			
			<div class="ada-admin-history-page">
				<div class="ada-admin-filters">
					<input type="text" id="ada-activity-search" class="regular-text" placeholder="<?php esc_attr_e( 'Search activities...', 'ada-theme' ); ?>" style="width: 300px;">
					<button type="button" id="ada-activity-search-btn" class="button button-primary"><?php esc_html_e( 'Search', 'ada-theme' ); ?></button>
					<button type="button" id="ada-activity-clear-btn" class="button"><?php esc_html_e( 'Clear', 'ada-theme' ); ?></button>
				</div>
				
				<div id="ada-activity-loading" style="display: none;">
					<p><?php esc_html_e( 'Loading...', 'ada-theme' ); ?></p>
				</div>
				
				<div id="ada-activity-results"></div>
			</div>
		</div>
		
		<script type="text/javascript">
		jQuery(document).ready(function($) {
			const ajaxUrl = '<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>';
			const nonce = '<?php echo esc_js( wp_create_nonce( 'ada-ajax' ) ); ?>';
			
			function loadActivity(search = '') {
				$('#ada-activity-loading').show();
				$('#ada-activity-results').html('');
				
				$.ajax({
					url: ajaxUrl,
					type: 'POST',
					data: {
						action: 'ada_get_all_activity',
						nonce: nonce,
						search: search,
					},
					success: function(response) {
						$('#ada-activity-loading').hide();
						if (response.success && response.data && response.data.length > 0) {
							let html = '<table class="wp-list-table widefat fixed striped">';
							html += '<thead><tr>';
							html += '<th><?php echo esc_js( __( 'Type', 'ada-theme' ) ); ?></th>';
							html += '<th><?php echo esc_js( __( 'Title', 'ada-theme' ) ); ?></th>';
							html += '<th><?php echo esc_js( __( 'Description', 'ada-theme' ) ); ?></th>';
							html += '<th><?php echo esc_js( __( 'Date', 'ada-theme' ) ); ?></th>';
							html += '<th><?php echo esc_js( __( 'Actions', 'ada-theme' ) ); ?></th>';
							html += '</tr></thead><tbody>';
							
							response.data.forEach(function(activity) {
								html += '<tr>';
								html += '<td>' + (activity.type || '') + '</td>';
								html += '<td>' + (activity.title || '') + '</td>';
								html += '<td>' + (activity.description || '') + '</td>';
								html += '<td>' + (activity.time || '') + '</td>';
								html += '<td>';
								html += '<button type="button" class="button button-small ada-delete-activity" data-activity-id="' + (activity.id || '') + '" data-activity-type="' + (activity.type || '') + '"><?php echo esc_js( __( 'Delete', 'ada-theme' ) ); ?></button>';
								html += '</td>';
								html += '</tr>';
							});
							
							html += '</tbody></table>';
							$('#ada-activity-results').html(html);
						} else {
							$('#ada-activity-results').html('<p><?php echo esc_js( __( 'No activity found', 'ada-theme' ) ); ?></p>');
						}
					},
					error: function() {
						$('#ada-activity-loading').hide();
						$('#ada-activity-results').html('<p><?php echo esc_js( __( 'Error loading activity', 'ada-theme' ) ); ?></p>');
					}
				});
			}
			
			$('#ada-activity-search-btn').on('click', function() {
				const search = $('#ada-activity-search').val();
				loadActivity(search);
			});
			
			$('#ada-activity-clear-btn').on('click', function() {
				$('#ada-activity-search').val('');
				loadActivity('');
			});
			
			$('#ada-activity-search').on('keypress', function(e) {
				if (e.which === 13) {
					e.preventDefault();
					$('#ada-activity-search-btn').click();
				}
			});
			
			$(document).on('click', '.ada-delete-activity', function() {
				if (!confirm('<?php echo esc_js( __( 'Are you sure you want to delete this activity?', 'ada-theme' ) ); ?>')) {
					return;
				}
				
				const activityId = $(this).data('activity-id');
				const activityType = $(this).data('activity-type');
				const row = $(this).closest('tr');
				
				$.ajax({
					url: ajaxUrl,
					type: 'POST',
					data: {
						action: 'ada_delete_activity_event',
						nonce: nonce,
						activity_id: activityId,
						activity_type: activityType,
					},
					success: function(response) {
						if (response.success) {
							row.fadeOut(function() {
								$(this).remove();
								if ($('#ada-activity-results tbody tr').length === 0) {
									$('#ada-activity-results').html('<p><?php echo esc_js( __( 'No activity found', 'ada-theme' ) ); ?></p>');
								}
							});
						} else {
							alert('<?php echo esc_js( __( 'Error deleting activity', 'ada-theme' ) ); ?>');
						}
					},
					error: function() {
						alert('<?php echo esc_js( __( 'Error deleting activity', 'ada-theme' ) ); ?>');
					}
				});
			});
			
			// Load initial data
			loadActivity('');
		});
		</script>
		<?php
	}

	/**
	 * Render timeline history page
	 */
	public function render_timeline_history_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'ada-theme' ) );
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Timeline History', 'ada-theme' ); ?></h1>
			
			<div class="ada-admin-history-page">
				<div class="ada-admin-filters">
					<input type="text" id="ada-timeline-search" class="regular-text" placeholder="<?php esc_attr_e( 'Search timelines by candidate name, email, or event...', 'ada-theme' ); ?>" style="width: 300px;">
					<button type="button" id="ada-timeline-search-btn" class="button button-primary"><?php esc_html_e( 'Search', 'ada-theme' ); ?></button>
					<button type="button" id="ada-timeline-clear-btn" class="button"><?php esc_html_e( 'Clear', 'ada-theme' ); ?></button>
				</div>
				
				<div id="ada-timeline-loading" style="display: none;">
					<p><?php esc_html_e( 'Loading...', 'ada-theme' ); ?></p>
				</div>
				
				<div id="ada-timeline-results"></div>
			</div>
		</div>
		
		<script type="text/javascript">
		jQuery(document).ready(function($) {
			const ajaxUrl = '<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>';
			const nonce = '<?php echo esc_js( wp_create_nonce( 'ada-ajax' ) ); ?>';
			
			function loadTimelines(search = '') {
				$('#ada-timeline-loading').show();
				$('#ada-timeline-results').html('');
				
				$.ajax({
					url: ajaxUrl,
					type: 'POST',
					data: {
						action: 'ada_get_all_timelines',
						nonce: nonce,
						search: search,
					},
					success: function(response) {
						$('#ada-timeline-loading').hide();
						if (response.success && response.data && response.data.length > 0) {
							let html = '<table class="wp-list-table widefat fixed striped">';
							html += '<thead><tr>';
							html += '<th><?php echo esc_js( __( 'Candidate', 'ada-theme' ) ); ?></th>';
							html += '<th><?php echo esc_js( __( 'Action', 'ada-theme' ) ); ?></th>';
							html += '<th><?php echo esc_js( __( 'Notes', 'ada-theme' ) ); ?></th>';
							html += '<th><?php echo esc_js( __( 'User', 'ada-theme' ) ); ?></th>';
							html += '<th><?php echo esc_js( __( 'Date', 'ada-theme' ) ); ?></th>';
							html += '<th><?php echo esc_js( __( 'Actions', 'ada-theme' ) ); ?></th>';
							html += '</tr></thead><tbody>';
							
							response.data.forEach(function(event) {
								html += '<tr>';
								html += '<td><a href="<?php echo esc_js( home_url( '/ats/candidate/' ) ); ?>' + (event.candidate_id || '') + '">' + (event.candidate_name || '') + '</a></td>';
								html += '<td>' + (event.action || '') + '</td>';
								html += '<td>' + (event.notes || '') + '</td>';
								html += '<td>' + (event.user_name || '') + '</td>';
								html += '<td>' + (event.time || '') + '</td>';
								html += '<td>';
								html += '<button type="button" class="button button-small ada-delete-timeline" data-candidate-id="' + (event.candidate_id || '') + '" data-event-index="' + (event.event_index || '') + '"><?php echo esc_js( __( 'Delete', 'ada-theme' ) ); ?></button>';
								html += '</td>';
								html += '</tr>';
							});
							
							html += '</tbody></table>';
							$('#ada-timeline-results').html(html);
						} else {
							$('#ada-timeline-results').html('<p><?php echo esc_js( __( 'No timeline events found', 'ada-theme' ) ); ?></p>');
						}
					},
					error: function() {
						$('#ada-timeline-loading').hide();
						$('#ada-timeline-results').html('<p><?php echo esc_js( __( 'Error loading timelines', 'ada-theme' ) ); ?></p>');
					}
				});
			}
			
			$('#ada-timeline-search-btn').on('click', function() {
				const search = $('#ada-timeline-search').val();
				loadTimelines(search);
			});
			
			$('#ada-timeline-clear-btn').on('click', function() {
				$('#ada-timeline-search').val('');
				loadTimelines('');
			});
			
			$('#ada-timeline-search').on('keypress', function(e) {
				if (e.which === 13) {
					e.preventDefault();
					$('#ada-timeline-search-btn').click();
				}
			});
			
			$(document).on('click', '.ada-delete-timeline', function() {
				if (!confirm('<?php echo esc_js( __( 'Are you sure you want to delete this timeline event?', 'ada-theme' ) ); ?>')) {
					return;
				}
				
				const candidateId = $(this).data('candidate-id');
				const eventIndex = $(this).data('event-index');
				const row = $(this).closest('tr');
				
				$.ajax({
					url: ajaxUrl,
					type: 'POST',
					data: {
						action: 'ada_delete_timeline_event',
						nonce: nonce,
						candidate_id: candidateId,
						event_index: eventIndex,
					},
					success: function(response) {
						if (response.success) {
							row.fadeOut(function() {
								$(this).remove();
								if ($('#ada-timeline-results tbody tr').length === 0) {
									$('#ada-timeline-results').html('<p><?php echo esc_js( __( 'No timeline events found', 'ada-theme' ) ); ?></p>');
								}
							});
						} else {
							alert('<?php echo esc_js( __( 'Error deleting timeline event', 'ada-theme' ) ); ?>');
						}
					},
					error: function() {
						alert('<?php echo esc_js( __( 'Error deleting timeline event', 'ada-theme' ) ); ?>');
					}
				});
			});
			
			// Load initial data
			loadTimelines('');
		});
		</script>
		<?php
	}

	/**
	 * AJAX: Get all activity history
	 */
	public function ajax_get_all_activity() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		$search = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';

		// Get all candidates
		$candidates = get_posts( array(
			'post_type'      => 'ada_candidate',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
		) );

		// Get all requisitions
		$requisitions = get_posts( array(
			'post_type'      => 'ada_requisition',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
		) );

		$activities = array();

		// Process candidates
		foreach ( $candidates as $candidate ) {
			$candidate_title = html_entity_decode( get_the_title( $candidate->ID ), ENT_QUOTES, 'UTF-8' );
			$candidate_email = get_post_meta( $candidate->ID, 'ada_email', true );
			$status = Candidate::get_status( $candidate->ID );
			$date = get_post_time( 'U', false, $candidate->ID );

			// Apply search filter
			if ( $search ) {
				$search_lower = strtolower( $search );
				if ( strpos( strtolower( $candidate_title ), $search_lower ) === false &&
				     strpos( strtolower( $candidate_email ), $search_lower ) === false &&
				     strpos( strtolower( $status ), $search_lower ) === false ) {
					continue;
				}
			}

			$activities[] = array(
				'id'          => $candidate->ID,
				'type'       => 'candidate',
				'title'      => sprintf( __( 'New Candidate: %s', 'ada-theme' ), $candidate_title ),
				'description' => sprintf( __( 'Status: %s', 'ada-theme' ), esc_html( ucfirst( $status ) ) ),
				'time'       => date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $date ),
				'timestamp'  => $date,
			);
		}

		// Process requisitions
		foreach ( $requisitions as $requisition ) {
			$requisition_title = html_entity_decode( get_the_title( $requisition->ID ), ENT_QUOTES, 'UTF-8' );
			$status = get_post_meta( $requisition->ID, 'ada_requisition_status', true );
			$date = get_post_time( 'U', false, $requisition->ID );

			// Apply search filter
			if ( $search ) {
				$search_lower = strtolower( $search );
				if ( strpos( strtolower( $requisition_title ), $search_lower ) === false &&
				     strpos( strtolower( $status ), $search_lower ) === false ) {
					continue;
				}
			}

			$activities[] = array(
				'id'          => $requisition->ID,
				'type'       => 'requisition',
				'title'      => sprintf( __( 'New Requisition: %s', 'ada-theme' ), $requisition_title ),
				'description' => sprintf( __( 'Status: %s', 'ada-theme' ), esc_html( ucfirst( $status ) ) ),
				'time'       => date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $date ),
				'timestamp'  => $date,
			);
		}

		// Sort by timestamp (newest first)
		usort( $activities, function( $a, $b ) {
			return ( $b['timestamp'] ?? 0 ) - ( $a['timestamp'] ?? 0 );
		} );

		wp_send_json_success( $activities );
	}

	/**
	 * AJAX: Get all timeline history
	 */
	public function ajax_get_all_timelines() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		$search = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';

		// Get all candidates
		$candidates = get_posts( array(
			'post_type'      => 'ada_candidate',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
		) );

		$timeline_events = array();

		foreach ( $candidates as $candidate ) {
			$candidate_id = $candidate->ID;
			$candidate_name = get_the_title( $candidate_id );
			$candidate_email = get_post_meta( $candidate_id, 'ada_email', true );
			$timeline = Candidate::get_timeline( $candidate_id );

			if ( ! is_array( $timeline ) || empty( $timeline ) ) {
				continue;
			}

			// Sort timeline chronologically (oldest first) to maintain index
			usort( $timeline, function( $a, $b ) {
				$time_a = isset( $a['time'] ) ? strtotime( $a['time'] ) : 0;
				$time_b = isset( $b['time'] ) ? strtotime( $b['time'] ) : 0;
				return $time_a - $time_b;
			} );

			foreach ( $timeline as $index => $event ) {
				// Apply search filter
				if ( $search ) {
					$search_lower = strtolower( $search );
					$event_text = strtolower( $candidate_name . ' ' . $candidate_email . ' ' . ( $event['action'] ?? '' ) . ' ' . ( $event['notes'] ?? '' ) . ' ' . ( $event['user_name'] ?? '' ) );
					if ( strpos( $event_text, $search_lower ) === false ) {
						continue;
					}
				}

				$timeline_events[] = array(
					'candidate_id'   => $candidate_id,
					'candidate_name' => $candidate_name,
					'event_index'    => $index,
					'action'         => $event['action'] ?? '',
					'notes'          => $event['notes'] ?? '',
					'user_name'      => $event['user_name'] ?? '',
					'time'           => isset( $event['time'] ) ? date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $event['time'] ) ) : '',
					'timestamp'      => isset( $event['time'] ) ? strtotime( $event['time'] ) : 0,
				);
			}
		}

		// Sort by timestamp (newest first)
		usort( $timeline_events, function( $a, $b ) {
			return ( $b['timestamp'] ?? 0 ) - ( $a['timestamp'] ?? 0 );
		} );

		wp_send_json_success( $timeline_events );
	}

	/**
	 * AJAX: Delete timeline event
	 */
	public function ajax_delete_timeline_event() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		$candidate_id = absint( $_POST['candidate_id'] ?? 0 );
		$event_index = absint( $_POST['event_index'] ?? -1 );

		if ( ! $candidate_id || $event_index < 0 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid data', 'ada-theme' ) ) );
		}

		$timeline = Candidate::get_timeline( $candidate_id );
		
		// Sort chronologically to match index
		usort( $timeline, function( $a, $b ) {
			$time_a = isset( $a['time'] ) ? strtotime( $a['time'] ) : 0;
			$time_b = isset( $b['time'] ) ? strtotime( $b['time'] ) : 0;
			return $time_a - $time_b;
		} );

		if ( isset( $timeline[ $event_index ] ) ) {
			unset( $timeline[ $event_index ] );
			$timeline = array_values( $timeline ); // Re-index array
			update_post_meta( $candidate_id, 'ada_timeline', $timeline );
			wp_send_json_success( array( 'message' => __( 'Timeline event deleted', 'ada-theme' ) ) );
		}

		wp_send_json_error( array( 'message' => __( 'Event not found', 'ada-theme' ) ) );
	}

	/**
	 * AJAX: Delete activity event
	 */
	public function ajax_delete_activity_event() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		$activity_id = absint( $_POST['activity_id'] ?? 0 );
		$activity_type = sanitize_text_field( $_POST['activity_type'] ?? '' );

		if ( ! $activity_id || ! $activity_type ) {
			wp_send_json_error( array( 'message' => __( 'Invalid data', 'ada-theme' ) ) );
		}

		// For activity history, we're just hiding from view by moving to trash
		// This is safer than permanently deleting posts
		if ( 'candidate' === $activity_type ) {
			wp_trash_post( $activity_id );
		} elseif ( 'requisition' === $activity_type ) {
			wp_trash_post( $activity_id );
		} else {
			wp_send_json_error( array( 'message' => __( 'Invalid activity type', 'ada-theme' ) ) );
		}

		wp_send_json_success( array( 'message' => __( 'Activity deleted', 'ada-theme' ) ) );
	}
}


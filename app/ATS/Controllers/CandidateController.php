<?php
/**
 * Ada Theme - Candidate Controller
 *
 * @package AdaTheme\ATS\Controllers
 * @author Billy Wilcosky
 * @since 1.0.0
 */

namespace AdaTheme\ATS\Controllers;

use AdaTheme\ATS\Models\Candidate;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Candidate controller
 */
class CandidateController {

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
		add_action( 'wp_ajax_ada_get_candidate', array( $this, 'ajax_get_candidate' ) );
		add_action( 'wp_ajax_ada_update_candidate_status', array( $this, 'ajax_update_status' ) );
		add_action( 'wp_ajax_ada_get_candidates', array( $this, 'ajax_get_candidates' ) );
		add_action( 'wp_ajax_ada_get_dashboard_stats', array( $this, 'ajax_get_dashboard_stats' ) );
		add_action( 'wp_ajax_ada_get_recent_activity', array( $this, 'ajax_get_recent_activity' ) );
		add_action( 'wp_ajax_ada_update_candidate_field', array( $this, 'ajax_update_candidate_field' ) );
		add_action( 'wp_ajax_ada_upload_candidate_resume', array( $this, 'ajax_upload_resume' ) );
		add_action( 'wp_ajax_ada_delete_candidate_resume', array( $this, 'ajax_delete_resume' ) );
		add_action( 'wp_ajax_ada_add_candidate_note', array( $this, 'ajax_add_note' ) );
		add_action( 'wp_ajax_ada_set_candidate_rating', array( $this, 'ajax_set_rating' ) );
		add_action( 'wp_ajax_ada_set_candidate_tags', array( $this, 'ajax_set_tags' ) );
		add_action( 'wp_ajax_ada_delete_candidate_tag', array( $this, 'ajax_delete_tag' ) );
		add_action( 'wp_ajax_ada_assign_candidate_recruiter', array( $this, 'ajax_assign_recruiter' ) );
		add_action( 'wp_ajax_ada_bulk_update_candidates', array( $this, 'ajax_bulk_update' ) );
		add_action( 'wp_ajax_ada_export_candidates', array( $this, 'ajax_export_candidates' ) );
		add_action( 'wp_ajax_ada_get_candidate_timeline', array( $this, 'ajax_get_candidate_timeline' ) );
		add_action( 'wp_ajax_ada_get_candidate_requisitions', array( $this, 'ajax_get_candidate_requisitions' ) );
		add_action( 'wp_ajax_ada_get_requisition_candidates', array( $this, 'ajax_get_requisition_candidates' ) );
		add_action( 'wp_ajax_ada_update_candidate_status_inline', array( $this, 'ajax_update_candidate_status_inline' ) );
		add_action( 'wp_ajax_ada_alert_incomplete_candidate', array( $this, 'ajax_alert_incomplete_candidate' ) );
		add_action( 'wp_ajax_ada_send_email_to_candidate', array( $this, 'ajax_send_email_to_candidate' ) );
	}

	/**
	 * AJAX: Get candidate
	 */
	public function ajax_get_candidate() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		if ( ! current_user_can( 'read_ada_candidates' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		$candidate_id = absint( $_POST['candidate_id'] ?? 0 );
		$requisition_id = absint( $_POST['requisition_id'] ?? 0 );
		
		if ( ! $candidate_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid candidate ID', 'ada-theme' ) ) );
		}

		$candidate = Candidate::get( $candidate_id );
		
		if ( ! $candidate ) {
			wp_send_json_error( array( 'message' => __( 'Candidate not found', 'ada-theme' ) ) );
		}

		// If requisition_id provided, add per-requisition data
		if ( $requisition_id ) {
			$candidate['requisition_status'] = Candidate::get_status( $candidate_id, $requisition_id );
			$candidate['requisition_timeline'] = Candidate::get_timeline( $candidate_id, $requisition_id );
			$candidate['current_requisition_id'] = $requisition_id;
		}

		wp_send_json_success( $candidate );
	}

	/**
	 * AJAX: Update candidate status
	 */
	public function ajax_update_status() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		if ( ! current_user_can( 'update_candidate_status' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		$candidate_id = absint( $_POST['candidate_id'] ?? 0 );
		$status       = sanitize_text_field( $_POST['status'] ?? '' );
		$requisition_id = absint( $_POST['requisition_id'] ?? 0 );

		if ( ! $candidate_id || ! $status ) {
			wp_send_json_error( array( 'message' => __( 'Invalid data', 'ada-theme' ) ) );
		}

		// Requisition ID is required for per-requisition status
		if ( ! $requisition_id ) {
			wp_send_json_error( array( 'message' => __( 'Requisition ID is required', 'ada-theme' ) ) );
		}

		// Validate status - allow any configured status or substep
		$allowed_statuses = Candidate::get_all_status_slugs();
		if ( ! in_array( $status, $allowed_statuses, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid status', 'ada-theme' ) ) );
		}

		$old_status = Candidate::get_status( $candidate_id, $requisition_id );
		
		// Set per-requisition status
		Candidate::set_status( $candidate_id, $status, $requisition_id );

		// Add timeline event with proper sanitization
		$message = sprintf( 
			__( 'Status changed from %s to %s', 'ada-theme' ), 
			esc_html( $old_status ), 
			esc_html( $status ) 
		);
		Candidate::add_timeline_event( $candidate_id, 'status_changed', get_current_user_id(), $message, $requisition_id );

		// Award points for status progression
		// Use helper function to get sequential positions (includes substeps)
		$old_index = Candidate::get_status_position( $old_status );
		$new_index = Candidate::get_status_position( $status );

		// Award status progression points if moving forward
		if ( false !== $old_index && false !== $new_index && $new_index > $old_index ) {
			\AdaTheme\Gamification\Gamification::award_points( get_current_user_id(), 'status_progression' );
		}

		// Award status-specific points (if configured)
		if ( false !== $new_index ) {
			\AdaTheme\Gamification\Gamification::award_points( get_current_user_id(), $status );
		}

		wp_send_json_success( array( 
			'message' => __( 'Status updated', 'ada-theme' ),
			'status' => $status,
			'requisition_id' => $requisition_id,
			'requisition_id' => $requisition_id,
		) );
	}

	/**
	 * AJAX: Get candidates
	 */
	public function ajax_get_candidates() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		if ( ! current_user_can( 'read_ada_candidates' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		$requisition_id = isset( $_POST['requisition_id'] ) ? absint( $_POST['requisition_id'] ) : 0;
		$status         = isset( $_POST['status'] ) ? sanitize_text_field( $_POST['status'] ) : '';
		$search         = isset( $_POST['search'] ) ? sanitize_text_field( $_POST['search'] ) : '';
		$tag            = isset( $_POST['tag'] ) ? sanitize_text_field( $_POST['tag'] ) : '';
		$recruiter_id   = isset( $_POST['recruiter_id'] ) ? absint( $_POST['recruiter_id'] ) : 0;
		$page           = isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1;
		$per_page       = 25;
		$offset         = ( $page - 1 ) * $per_page;

		$args = array(
			'post_type'      => 'ada_candidate',
			'posts_per_page' => $per_page,
			'offset'         => $offset,
			'post_status'    => 'publish',
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		$meta_query = array();
		$meta_query_items = array();

		// Build base meta_query items (requisition, recruiter, tag filter)
		if ( $requisition_id ) {
			$meta_query_items[] = array(
				'key'   => 'ada_requisition_id',
				'value' => $requisition_id,
			);
		}

		if ( $recruiter_id ) {
			$meta_query_items[] = array(
				'key'   => 'ada_assigned_recruiter',
				'value' => $recruiter_id,
			);
		}

		if ( $tag ) {
			$meta_query_items[] = array(
				'key'     => 'ada_tags',
				'value'   => $tag,
				'compare' => 'LIKE',
			);
		}

		if ( $status ) {
			$args['tax_query'] = array(
				array(
					'taxonomy' => 'ada_candidate_status',
					'field'    => 'slug',
					'terms'    => $status,
				),
			);
		}

		// Handle search - this searches tags and parsed resume text
		if ( $search ) {
			// Store search term and parse boolean operators
			$this->current_search_term = $search;
			$this->current_search_parsed = self::parse_boolean_search_terms( $search );
			
			// Parse boolean operators and build advanced search for tags and parsed resume text
			$search_meta_query = self::parse_boolean_search( $search );
			if ( ! empty( $search_meta_query ) ) {
				// Boolean search found - add it to meta_query_items
				$meta_query_items[] = $search_meta_query;
			} else {
				// No boolean operators - simple search in tags and parsed resume text
				$simple_search_query = array(
					'relation' => 'OR',
					array(
						'key'     => 'ada_tags',
						'value'   => $search,
						'compare' => 'LIKE',
					),
					array(
						'key'     => 'ada_parsed_resume_text',
						'value'   => $search,
						'compare' => 'LIKE',
					),
				);
				$meta_query_items[] = $simple_search_query;
			}
			
			// Use posts_where filter to extend search to include title, content, email, phone, and meta fields
			// This respects boolean operators when present
			add_filter( 'posts_where', array( $this, 'extend_candidate_search_where' ), 10, 2 );
		}

		// Build final meta_query
		if ( ! empty( $meta_query_items ) ) {
			if ( count( $meta_query_items ) === 1 ) {
				$args['meta_query'] = $meta_query_items[0];
			} else {
				$args['meta_query'] = array(
					'relation' => 'AND',
				);
				$args['meta_query'] = array_merge( $args['meta_query'], $meta_query_items );
			}
		}

		$query = new \WP_Query( $args );
		
		// Remove the filter after query and clear search term
		if ( $search ) {
			remove_filter( 'posts_where', array( $this, 'extend_candidate_search_where' ), 10 );
			$this->current_search_term = null;
			$this->current_search_parsed = null;
		}
		
		$candidates = array();

		foreach ( $query->posts as $post ) {
			$candidates[] = Candidate::get( $post->ID );
		}

		$has_more = $query->found_posts > ( $offset + count( $candidates ) );

		wp_send_json_success( array(
			'candidates' => $candidates,
			'has_more'    => $has_more,
			'total'       => $query->found_posts,
			'page'        => $page,
		) );
	}

	/**
	 * AJAX: Get dashboard stats
	 */
	public function ajax_get_dashboard_stats() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		if ( ! current_user_can( 'read_ada_candidates' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		// Get active candidates count (excluding rejected status)
		// Use dynamic rejected status instead of hardcoded
		$rejected_status = Candidate::get_rejected_status();
		$tax_query = array();
		if ( $rejected_status ) {
			$tax_query[] = array(
				'taxonomy' => 'ada_candidate_status',
				'field'    => 'slug',
				'terms'    => array( $rejected_status ),
				'operator' => 'NOT IN',
			);
		}
		
		$candidates_count = get_posts( array(
			'post_type'      => 'ada_candidate',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
			'tax_query'      => $tax_query,
			'fields'         => 'ids',
		) );
		$candidates_count = count( $candidates_count );

		// Get open requisitions count (approved)
		$requisitions_count = get_posts( array(
			'post_type'      => 'ada_requisition',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
			'meta_query'     => array(
				array(
					'key'   => 'ada_requisition_status',
					'value' => 'approved',
				),
			),
			'fields'         => 'ids',
		) );
		$requisitions_count = count( $requisitions_count );

		// Get hires this month (using dynamic hired status)
		$hired_status = Candidate::get_hired_status();
		$hired_this_month = array();
		if ( $hired_status ) {
			$month_start = date( 'Y-m-01 00:00:00' );
			$hired_this_month = get_posts( array(
				'post_type'      => 'ada_candidate',
				'posts_per_page' => -1,
				'post_status'    => 'publish',
				'date_query'     => array(
					array(
						'after'  => $month_start,
						'column' => 'post_date',
					),
				),
				'tax_query'      => array(
					array(
						'taxonomy' => 'ada_candidate_status',
						'field'    => 'slug',
						'terms'    => $hired_status,
					),
				),
				'fields'         => 'ids',
			) );
		}
		$hires_this_month = count( $hired_this_month );

		// Get pipeline metrics
		$status_counts = array();
		$statuses = get_terms( array(
			'taxonomy'   => 'ada_candidate_status',
			'hide_empty' => false,
		) );

		foreach ( $statuses as $status_term ) {
			$status_counts[ $status_term->slug ] = $status_term->count;
		}

		// Calculate average time to each status (from requisition approval)
		$avg_time_to_status = array();
		
		// Get all candidate statuses - use configured statuses first, then fallback to taxonomy terms
		$configured_statuses = get_option( 'ada_candidate_statuses', array() );
		$all_statuses = array();
		
		if ( ! empty( $configured_statuses ) ) {
			// Use configured statuses
			foreach ( $configured_statuses as $status_config ) {
				$status_slug = $status_config['slug'] ?? '';
				if ( $status_slug ) {
					$all_statuses[] = (object) array(
						'slug' => $status_slug,
						'name' => $status_config['name'] ?? $status_slug,
					);
					// Also add substeps
					if ( ! empty( $status_config['steps'] ) && is_array( $status_config['steps'] ) ) {
						foreach ( $status_config['steps'] as $step ) {
							$step_slug = $step['slug'] ?? '';
							if ( $step_slug ) {
								$all_statuses[] = (object) array(
									'slug' => $step_slug,
									'name' => $step['name'] ?? $step_slug,
								);
							}
						}
					}
				}
			}
		}
		
		// Fallback to taxonomy terms if no configured statuses
		if ( empty( $all_statuses ) ) {
			$taxonomy_terms = get_terms( array(
				'taxonomy'   => 'ada_candidate_status',
				'hide_empty' => false,
			) );
			if ( ! is_wp_error( $taxonomy_terms ) ) {
				$all_statuses = $taxonomy_terms;
			}
		}

		// For each status, calculate average time from requisition approval
		foreach ( $all_statuses as $status_term ) {
			$status_slug = $status_term->slug;
			
			// Get all candidates that have reached this status
			$candidates_with_status = get_posts( array(
			'post_type'      => 'ada_candidate',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
			'tax_query'      => array(
				array(
					'taxonomy' => 'ada_candidate_status',
					'field'    => 'slug',
						'terms'    => $status_slug,
				),
			),
		) );

		$total_days = 0;
			$status_count = 0;

			foreach ( $candidates_with_status as $candidate ) {
				// Get requisition ID
				$requisition_id = get_post_meta( $candidate->ID, 'ada_requisition_id', true );
				if ( ! $requisition_id ) {
					continue;
				}

				// Get requisition approval date
				$approval_date_str = get_post_meta( $requisition_id, 'ada_approved_date', true );
				
				// Fallback: if no approval date stored, use requisition creation date
				// (for legacy data or requisitions approved before this feature)
				if ( ! $approval_date_str ) {
					$requisition = get_post( $requisition_id );
					if ( $requisition ) {
						$approval_date_str = $requisition->post_date;
					} else {
						continue;
					}
				}

				$approval_date = strtotime( $approval_date_str );
				if ( ! $approval_date ) {
					continue;
				}

				// Find when candidate first reached this status from timeline
			$timeline = Candidate::get_timeline( $candidate->ID );
				$status_date = null;
				
				// Sort timeline chronologically (oldest first) to find first occurrence
				$sorted_timeline = $timeline;
				usort( $sorted_timeline, function( $a, $b ) {
					$time_a = isset( $a['time'] ) ? strtotime( $a['time'] ) : 0;
					$time_b = isset( $b['time'] ) ? strtotime( $b['time'] ) : 0;
					return $time_a - $time_b; // Ascending order (oldest first)
				} );

				// Find when candidate first reached this status
				foreach ( $sorted_timeline as $event ) {
					if ( 'status_changed' === $event['action'] && isset( $event['notes'] ) ) {
						// Check if this event changed status TO the target status
						// Notes format: "Status changed from X to Y"
						$notes_lower = strtolower( $event['notes'] );
						$status_lower = strtolower( $status_slug );
						
						// Check if it says "to {status}" in the notes
						// Handle various formats: underscores, spaces, etc.
						$status_pattern = preg_quote( $status_lower, '/' );
						$status_pattern_alt = preg_quote( str_replace( '_', ' ', $status_lower ), '/' );
						$status_pattern_alt2 = preg_quote( str_replace( '_', '-', $status_lower ), '/' );
						
						// More flexible matching - check if status appears after "to"
						if ( preg_match( '/\bto\s+(' . $status_pattern . '|' . $status_pattern_alt . '|' . $status_pattern_alt2 . ')\b/i', $notes_lower ) ) {
							$status_date = strtotime( $event['time'] );
					break;
				}
						
						// Also check if notes end with the status (in case format is different)
						if ( preg_match( '/\b' . $status_pattern . '\s*$/i', $notes_lower ) || 
						     preg_match( '/\b' . $status_pattern_alt . '\s*$/i', $notes_lower ) ) {
							$status_date = strtotime( $event['time'] );
							break;
						}
					}
				}

				// If not found in timeline but candidate is currently in this status,
				// use candidate creation date as fallback (they were likely set to this status at creation)
				if ( ! $status_date ) {
					$candidate_post = get_post( $candidate->ID );
					if ( $candidate_post ) {
						$status_date = strtotime( $candidate_post->post_date );
					}
				}

				// Skip if still no date or if status date is before approval date
				if ( ! $status_date || $status_date < $approval_date ) {
					continue;
				}

				// Calculate days from approval to status
				$days = ( $status_date - $approval_date ) / DAY_IN_SECONDS;
				if ( $days >= 0 ) {
				$total_days += $days;
					$status_count++;
			}
		}

			$avg_days = $status_count > 0 ? round( $total_days / $status_count, 1 ) : 0;
			$avg_time_to_status[ $status_slug ] = array(
				'avg_days' => $avg_days,
				'sample_size' => $status_count,
			);
		}

		wp_send_json_success( array(
			'candidates_count'   => $candidates_count,
			'requisitions_count'  => $requisitions_count,
			'hires_this_month'    => $hires_this_month,
			'status_counts'       => $status_counts,
			'avg_time_to_status'  => $avg_time_to_status,
		) );
	}

	/**
	 * AJAX: Get recent activity
	 */
	public function ajax_get_recent_activity() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		if ( ! current_user_can( 'read_ada_candidates' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		// Get recent candidates (last 10)
		$recent_candidates = get_posts( array(
			'post_type'      => 'ada_candidate',
			'posts_per_page' => 10,
			'post_status'    => 'publish',
			'orderby'        => 'date',
			'order'          => 'DESC',
		) );

		$activities = array();
		foreach ( $recent_candidates as $candidate ) {
			$status = Candidate::get_status( $candidate->ID );
			$date = get_post_time( 'U', false, $candidate->ID );
			$candidate_title = html_entity_decode( get_the_title( $candidate->ID ), ENT_QUOTES, 'UTF-8' );
			$activities[] = array(
				'title'       => sprintf( __( 'New Candidate: %s', 'ada-theme' ), $candidate_title ),
				'description' => sprintf( __( 'Status: %s', 'ada-theme' ), esc_html( ucfirst( $status ) ) ),
				'time'        => date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $date ),
				'timestamp'   => $date,
			);
		}

		// Get recent requisitions (last 5)
		$recent_requisitions = get_posts( array(
			'post_type'      => 'ada_requisition',
			'posts_per_page' => 5,
			'post_status'    => 'publish',
			'orderby'        => 'date',
			'order'          => 'DESC',
		) );

		foreach ( $recent_requisitions as $requisition ) {
			$status = get_post_meta( $requisition->ID, 'ada_requisition_status', true );
			$date = get_post_time( 'U', false, $requisition->ID );
			$requisition_title = html_entity_decode( get_the_title( $requisition->ID ), ENT_QUOTES, 'UTF-8' );
			$activities[] = array(
				'title'       => sprintf( __( 'New Requisition: %s', 'ada-theme' ), $requisition_title ),
				'description' => sprintf( __( 'Status: %s', 'ada-theme' ), esc_html( ucfirst( $status ) ) ),
				'time'        => date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $date ),
				'timestamp'   => $date,
			);
		}

		// Sort by timestamp (most recent first)
		usort( $activities, function( $a, $b ) {
			return ( $b['timestamp'] ?? 0 ) - ( $a['timestamp'] ?? 0 );
		} );

		// Limit to 10 most recent
		$activities = array_slice( $activities, 0, 10 );

		wp_send_json_success( $activities );
	}

	/**
	 * AJAX: Update candidate field
	 */
	public function ajax_update_candidate_field() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		if ( ! current_user_can( 'edit_ada_candidates' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		$candidate_id = absint( $_POST['candidate_id'] ?? 0 );
		$field_name   = sanitize_key( $_POST['field_name'] ?? '' );
		$field_value  = isset( $_POST['field_value'] ) ? $_POST['field_value'] : '';
		
		// Sanitize HTML content (from Quill) - allow safe HTML tags
		if ( $field_value && ( strpos( $field_value, '<' ) !== false || strpos( $field_value, '&lt;' ) !== false ) ) {
			// Allow safe HTML tags for formatted text
			$field_value = wp_kses_post( $field_value );
		} else {
			$field_value = sanitize_textarea_field( $field_value );
		}

		if ( ! $candidate_id || ! $field_name ) {
			wp_send_json_error( array( 'message' => __( 'Invalid data', 'ada-theme' ) ) );
		}

		// Verify candidate exists
		$candidate = Candidate::get( $candidate_id );
		if ( ! $candidate ) {
			wp_send_json_error( array( 'message' => __( 'Candidate not found', 'ada-theme' ) ) );
		}

		$old_value = '';
		$meta_key = 'ada_' . $field_name;

		// Handle special fields
		if ( 'name' === $field_name ) {
			$old_value = get_the_title( $candidate_id );
			wp_update_post( array(
				'ID'         => $candidate_id,
				'post_title' => sanitize_text_field( $field_value ),
			) );
		} elseif ( 'email' === $field_name ) {
			$old_value = get_post_meta( $candidate_id, $meta_key, true );
			if ( ! is_email( $field_value ) ) {
				wp_send_json_error( array( 'message' => __( 'Invalid email address', 'ada-theme' ) ) );
			}
			update_post_meta( $candidate_id, $meta_key, sanitize_email( $field_value ) );
		} else {
			$old_value = get_post_meta( $candidate_id, $meta_key, true );
			// Sanitize based on field type - use textarea for longer content
			if ( strlen( $field_value ) > 255 ) {
				$field_value = sanitize_textarea_field( $field_value );
			} else {
				$field_value = sanitize_text_field( $field_value );
			}
			update_post_meta( $candidate_id, $meta_key, $field_value );
		}

		// Add timeline event
		$user = wp_get_current_user();
		$field_label = ucfirst( str_replace( '_', ' ', $field_name ) );
		$notes = sprintf(
			__( '%s changed from "%s" to "%s"', 'ada-theme' ),
			$field_label,
			esc_html( $old_value ),
			esc_html( $field_value )
		);
		Candidate::add_timeline_event( $candidate_id, 'field_updated', $user->ID, $notes );

		wp_send_json_success( array(
			'message' => __( 'Field updated', 'ada-theme' ),
			'value'   => $field_value,
		) );
	}

	/**
	 * AJAX: Upload resume
	 */
	public function ajax_upload_resume() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		if ( ! current_user_can( 'edit_ada_candidates' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		$candidate_id = absint( $_POST['candidate_id'] ?? 0 );

		if ( ! $candidate_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid candidate ID', 'ada-theme' ) ) );
		}

		// Verify candidate exists
		$candidate = Candidate::get( $candidate_id );
		if ( ! $candidate ) {
			wp_send_json_error( array( 'message' => __( 'Candidate not found', 'ada-theme' ) ) );
		}

		if ( ! isset( $_FILES['resume'] ) || $_FILES['resume']['error'] !== UPLOAD_ERR_OK ) {
			wp_send_json_error( array( 'message' => __( 'File upload error', 'ada-theme' ) ) );
		}

		// Validate file type (MIME type)
		$allowed_types = array( 'application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' );
		$file_type = $_FILES['resume']['type'];
		if ( ! in_array( $file_type, $allowed_types, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid file type. Only PDF and Word documents are allowed.', 'ada-theme' ) ) );
		}

		// Validate file extension (additional security - MIME types can be spoofed)
		$file_name = $_FILES['resume']['name'];
		$file_ext = strtolower( pathinfo( $file_name, PATHINFO_EXTENSION ) );
		$allowed_extensions = array( 'pdf', 'doc', 'docx' );
		if ( ! in_array( $file_ext, $allowed_extensions, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid file extension. Only PDF and Word documents are allowed.', 'ada-theme' ) ) );
		}

		// Validate file size (max 5MB)
		if ( $_FILES['resume']['size'] > 5 * 1024 * 1024 ) {
			wp_send_json_error( array( 'message' => __( 'File too large. Maximum size is 5MB.', 'ada-theme' ) ) );
		}

		// Upload into private storage first, then replace prior file/meta
		$upload = \AdaTheme\ATS\ResumeStorage::handle_upload( $_FILES['resume'] );

		if ( is_wp_error( $upload ) ) {
			wp_send_json_error( array( 'message' => $upload->get_error_message() ) );
		}

		\AdaTheme\ATS\ResumeStorage::delete_for_candidate( $candidate_id );
		\AdaTheme\ATS\ResumeStorage::set_path_meta( $candidate_id, $upload['relative_path'] );

		// Parse resume (PDF or Word)
		$parsed_data = array();
		$contact_info = array();
		$skills = array();

		// Try to parse the resume
		$parsed_data = \AdaTheme\ATS\ResumeParser::parse_resume( $upload['file'], $file_type );
			
			if ( $parsed_data['success'] ) {
				$contact_info = $parsed_data['contact_info'];
				$skills = $parsed_data['skills'];
				
				// Store parsed resume data
			if ( ! empty( $parsed_data['cleaned_text'] ) ) {
				update_post_meta( $candidate_id, 'ada_parsed_resume_text', wp_kses_post( $parsed_data['cleaned_text'] ) );
			} elseif ( ! empty( $parsed_data['raw_text'] ) ) {
				update_post_meta( $candidate_id, 'ada_parsed_resume_text', wp_kses_post( $parsed_data['raw_text'] ) );
			}
				update_post_meta( $candidate_id, 'ada_resume_parsed', true );
				
				// Auto-update contact information if extracted and fields are empty
				if ( ! empty( $contact_info['email'] ) ) {
					$existing_email = get_post_meta( $candidate_id, 'ada_email', true );
					if ( empty( $existing_email ) ) {
						update_post_meta( $candidate_id, 'ada_email', sanitize_email( $contact_info['email'] ) );
					}
				}
				if ( ! empty( $contact_info['phone'] ) ) {
					$existing_phone = get_post_meta( $candidate_id, 'ada_phone', true );
					if ( empty( $existing_phone ) ) {
						update_post_meta( $candidate_id, 'ada_phone', sanitize_text_field( $contact_info['phone'] ) );
					}
				}
				if ( ! empty( $contact_info['name'] ) ) {
					$existing_name = get_the_title( $candidate_id );
					if ( empty( $existing_name ) || __( 'Incomplete Application', 'ada-theme' ) === $existing_name ) {
						wp_update_post( array(
							'ID' => $candidate_id,
							'post_title' => sanitize_text_field( $contact_info['name'] ),
						) );
					}
				}
				
				// Add skills as tags
				if ( ! empty( $skills ) ) {
					$existing_tags = Candidate::get_tags( $candidate_id );
					$all_tags = array_unique( array_merge( $existing_tags, $skills ) );
					Candidate::set_tags( $candidate_id, $all_tags );
			}
		}

		// Add timeline event
		$user = wp_get_current_user();
		$notes = __( 'Resume uploaded', 'ada-theme' );
		if ( ! empty( $parsed_data['success'] ) ) {
			$notes .= ' ' . __( '(parsed and data extracted)', 'ada-theme' );
		}
		Candidate::add_timeline_event( $candidate_id, 'resume_uploaded', $user->ID, $notes );

		$response_data = array(
			'message'    => __( 'Resume uploaded successfully', 'ada-theme' ),
			'resume_url' => \AdaTheme\ATS\ResumeStorage::get_download_url( $candidate_id ),
		);
		
		if ( $parsed_data['success'] ) {
			$response_data['parsed'] = true;
			$response_data['contact_info'] = $contact_info;
			$response_data['skills'] = $skills;
			$response_data['message'] = __( 'Resume uploaded and parsed successfully', 'ada-theme' );
		}

		wp_send_json_success( $response_data );
	}

	/**
	 * AJAX: Delete resume
	 */
	public function ajax_delete_resume() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		if ( ! current_user_can( 'edit_ada_candidates' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		$candidate_id = absint( $_POST['candidate_id'] ?? 0 );

		if ( ! $candidate_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid candidate ID', 'ada-theme' ) ) );
		}

		// Verify candidate exists
		$candidate = Candidate::get( $candidate_id );
		if ( ! $candidate ) {
			wp_send_json_error( array( 'message' => __( 'Candidate not found', 'ada-theme' ) ) );
		}

		if ( ! \AdaTheme\ATS\ResumeStorage::has_resume( $candidate_id ) ) {
			wp_send_json_error( array( 'message' => __( 'No resume found', 'ada-theme' ) ) );
		}

		\AdaTheme\ATS\ResumeStorage::delete_for_candidate( $candidate_id );

		$user  = wp_get_current_user();
		$notes = __( 'Resume deleted', 'ada-theme' );
		Candidate::add_timeline_event( $candidate_id, 'resume_deleted', $user->ID, $notes );

		wp_send_json_success( array( 'message' => __( 'Resume deleted', 'ada-theme' ) ) );
	}

	/**
	 * AJAX: Add candidate note
	 */
	public function ajax_add_note() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		if ( ! current_user_can( 'edit_ada_candidates' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		$candidate_id = absint( $_POST['candidate_id'] ?? 0 );
		$note_content = isset( $_POST['note_content'] ) ? wp_kses_post( wp_unslash( $_POST['note_content'] ) ) : '';

		if ( ! $candidate_id || ! $note_content ) {
			wp_send_json_error( array( 'message' => __( 'Invalid data', 'ada-theme' ) ) );
		}

		$success = Candidate::add_note( $candidate_id, $note_content, get_current_user_id() );

		if ( $success ) {
			wp_send_json_success( array(
				'message' => __( 'Note added', 'ada-theme' ),
				'notes'   => Candidate::get_notes( $candidate_id ),
			) );
		}

		wp_send_json_error( array( 'message' => __( 'Failed to add note', 'ada-theme' ) ) );
	}

	/**
	 * AJAX: Set candidate rating
	 */
	public function ajax_set_rating() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		if ( ! current_user_can( 'edit_ada_candidates' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		$candidate_id = absint( $_POST['candidate_id'] ?? 0 );
		$rating       = absint( $_POST['rating'] ?? 0 );

		if ( ! $candidate_id || $rating < 0 || $rating > 5 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid data', 'ada-theme' ) ) );
		}

		$user = wp_get_current_user();
		$user_id = $user->ID;

		$success = Candidate::set_rating( $candidate_id, $user_id, $rating );

		if ( $success ) {
			// Get the new average rating
			$average_rating = Candidate::get_rating( $candidate_id );
			
			$notes = sprintf( __( 'Rating set to %d stars by %s', 'ada-theme' ), $rating, $user->display_name );
			Candidate::add_timeline_event( $candidate_id, 'rating_set', $user_id, $notes );

			wp_send_json_success( array(
				'message' => __( 'Rating updated', 'ada-theme' ),
				'rating'  => $average_rating, // Return average rating
				'user_rating' => $rating, // Also return user's individual rating
			) );
		}

		wp_send_json_error( array( 'message' => __( 'Failed to update rating', 'ada-theme' ) ) );
	}

	/**
	 * AJAX: Set candidate tags
	 */
	public function ajax_set_tags() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		if ( ! current_user_can( 'edit_ada_candidates' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		$candidate_id = absint( $_POST['candidate_id'] ?? 0 );
		$tags         = isset( $_POST['tags'] ) ? (array) $_POST['tags'] : array();

		if ( ! $candidate_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid candidate ID', 'ada-theme' ) ) );
		}

		$success = Candidate::set_tags( $candidate_id, $tags );

		if ( $success ) {
			$user = wp_get_current_user();
			$notes = sprintf( __( 'Tags updated: %s', 'ada-theme' ), implode( ', ', $tags ) );
			Candidate::add_timeline_event( $candidate_id, 'tags_updated', $user->ID, $notes );

			wp_send_json_success( array(
				'message' => __( 'Tags updated', 'ada-theme' ),
				'tags'    => Candidate::get_tags( $candidate_id ),
			) );
		}

		wp_send_json_error( array( 'message' => __( 'Failed to update tags', 'ada-theme' ) ) );
	}

	/**
	 * AJAX: Delete a single candidate tag
	 */
	public function ajax_delete_tag() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		if ( ! current_user_can( 'edit_ada_candidates' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		$candidate_id = absint( $_POST['candidate_id'] ?? 0 );
		$tag_to_delete = isset( $_POST['tag'] ) ? sanitize_text_field( wp_unslash( $_POST['tag'] ) ) : '';

		if ( ! $candidate_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid candidate ID', 'ada-theme' ) ) );
		}

		if ( empty( $tag_to_delete ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid tag', 'ada-theme' ) ) );
		}

		// Get current tags
		$current_tags = Candidate::get_tags( $candidate_id );

		// Remove the tag to delete
		$updated_tags = array_filter( $current_tags, function( $tag ) use ( $tag_to_delete ) {
			return $tag !== $tag_to_delete;
		} );

		// Update tags
		$success = Candidate::set_tags( $candidate_id, array_values( $updated_tags ) );

		if ( $success ) {
			$user = wp_get_current_user();
			$notes = sprintf( __( 'Tag deleted: %s', 'ada-theme' ), $tag_to_delete );
			Candidate::add_timeline_event( $candidate_id, 'tag_deleted', $user->ID, $notes );

			wp_send_json_success( array(
				'message' => __( 'Tag deleted', 'ada-theme' ),
				'tags'    => Candidate::get_tags( $candidate_id ),
			) );
		}

		wp_send_json_error( array( 'message' => __( 'Failed to delete tag', 'ada-theme' ) ) );
	}

	/**
	 * AJAX: Assign recruiter to candidate
	 */
	public function ajax_assign_recruiter() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		if ( ! current_user_can( 'edit_ada_candidates' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		$candidate_id = absint( $_POST['candidate_id'] ?? 0 );
		$recruiter_id = absint( $_POST['recruiter_id'] ?? 0 );

		if ( ! $candidate_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid candidate ID', 'ada-theme' ) ) );
		}

		$success = Candidate::set_assigned_recruiter( $candidate_id, $recruiter_id );

		if ( $success ) {
			$user = wp_get_current_user();
			$recruiter = $recruiter_id ? get_userdata( $recruiter_id ) : null;
			$recruiter_name = $recruiter ? $recruiter->display_name : __( 'Unassigned', 'ada-theme' );
			$notes = sprintf( __( 'Recruiter assigned: %s', 'ada-theme' ), $recruiter_name );
			Candidate::add_timeline_event( $candidate_id, 'recruiter_assigned', $user->ID, $notes );

			wp_send_json_success( array(
				'message'        => __( 'Recruiter assigned', 'ada-theme' ),
				'recruiter_id'   => $recruiter_id,
				'recruiter_name' => $recruiter_name,
			) );
		}

		wp_send_json_error( array( 'message' => __( 'Failed to assign recruiter', 'ada-theme' ) ) );
	}

	/**
	 * AJAX: Bulk update candidates
	 */
	public function ajax_bulk_update() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		if ( ! current_user_can( 'edit_ada_candidates' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		$candidate_ids = isset( $_POST['candidate_ids'] ) ? array_map( 'absint', (array) $_POST['candidate_ids'] ) : array();
		$action        = sanitize_text_field( $_POST['bulk_action'] ?? '' );

		if ( empty( $candidate_ids ) || ! $action ) {
			wp_send_json_error( array( 'message' => __( 'Invalid data', 'ada-theme' ) ) );
		}

		$updated = 0;
		$user_id = get_current_user_id();

		foreach ( $candidate_ids as $candidate_id ) {
			switch ( $action ) {
				case 'update_status':
					$status = sanitize_text_field( $_POST['status'] ?? '' );
					if ( $status ) {
						wp_set_object_terms( $candidate_id, $status, 'ada_candidate_status' );
						update_post_meta( $candidate_id, 'ada_status', $status );
						Candidate::add_timeline_event( $candidate_id, 'bulk_status_update', $user_id, sprintf( __( 'Status changed to %s (bulk action)', 'ada-theme' ), $status ) );
						$updated++;
					}
					break;

				case 'assign_recruiter':
					$recruiter_id = absint( $_POST['recruiter_id'] ?? 0 );
					if ( $recruiter_id && Candidate::set_assigned_recruiter( $candidate_id, $recruiter_id ) ) {
						$recruiter = get_userdata( $recruiter_id );
						Candidate::add_timeline_event( $candidate_id, 'bulk_recruiter_assigned', $user_id, sprintf( __( 'Assigned to %s (bulk action)', 'ada-theme' ), $recruiter->display_name ) );
						$updated++;
					}
					break;

				case 'assign_requisition':
					$requisition_id = absint( $_POST['requisition_id'] ?? 0 );
					if ( $requisition_id ) {
						Candidate::add_requisition( $candidate_id, $requisition_id );
						Candidate::add_timeline_event( $candidate_id, 'bulk_requisition_assigned', $user_id, sprintf( __( 'Assigned to requisition #%d (bulk action)', 'ada-theme' ), $requisition_id ) );
						$updated++;
					}
					break;

				case 'delete':
					if ( current_user_can( 'delete_ada_candidates' ) || current_user_can( 'manage_options' ) ) {
						wp_delete_post( $candidate_id, true );
						$updated++;
					}
					break;
			}
		}

		wp_send_json_success( array(
			'message' => sprintf( __( '%d candidate(s) updated', 'ada-theme' ), $updated ),
			'updated' => $updated,
		) );
	}

	/**
	 * AJAX: Export candidates to CSV
	 */
	public function ajax_export_candidates() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		if ( ! current_user_can( 'read_ada_candidates' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		$requisition_id = isset( $_POST['requisition_id'] ) ? absint( $_POST['requisition_id'] ) : 0;
		$status         = isset( $_POST['status'] ) ? sanitize_text_field( $_POST['status'] ) : '';

		$args = array(
			'post_type'      => 'ada_candidate',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
		);

		if ( $requisition_id ) {
			$args['meta_query'] = array(
				array(
					'key'   => 'ada_requisition_id',
					'value' => $requisition_id,
				),
			);
		}

		if ( $status ) {
			$args['tax_query'] = array(
				array(
					'taxonomy' => 'ada_candidate_status',
					'field'    => 'slug',
					'terms'    => $status,
				),
			);
		}

		$query = new \WP_Query( $args );
		$application_fields = get_option( 'ada_application_fields', array() );

		// Generate CSV
		$filename = 'candidates-export-' . date( 'Y-m-d' ) . '.csv';
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . $filename );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		$output = fopen( 'php://output', 'w' );

		// BOM for UTF-8
		fprintf( $output, chr( 0xEF ) . chr( 0xBB ) . chr( 0xBF ) );

		// Headers
		$headers = array( 'ID', 'Name', 'Email', 'Phone', 'Status', 'Requisition ID', 'Rating', 'Tags', 'Created Date' );
		foreach ( $application_fields as $field ) {
			if ( ! in_array( $field['name'], array( 'name', 'email', 'phone' ), true ) ) {
				$headers[] = $field['label'] ?? $field['name'];
			}
		}
		fputcsv( $output, $headers );

		// Data rows
		foreach ( $query->posts as $post ) {
			$candidate = Candidate::get( $post->ID );
			$row = array(
				$candidate['id'],
				$candidate['name'],
				$candidate['email'],
				$candidate['phone'],
				$candidate['status'],
				$candidate['requisition_id'],
				$candidate['rating'],
				implode( '; ', $candidate['tags'] ),
				$candidate['created'],
			);

			foreach ( $application_fields as $field ) {
				if ( ! in_array( $field['name'], array( 'name', 'email', 'phone' ), true ) ) {
					$value = $candidate[ $field['name'] ] ?? '';
					$row[] = wp_strip_all_tags( $value );
				}
			}

			fputcsv( $output, $row );
		}

		fclose( $output );
		exit;
	}

	/**
	 * AJAX: Get candidate timeline (paginated)
	 */
	public function ajax_get_candidate_timeline() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		if ( ! current_user_can( 'read_ada_candidates' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		$candidate_id = absint( $_POST['candidate_id'] ?? 0 );
		$page = absint( $_POST['page'] ?? 1 );
		$per_page = 25;

		if ( ! $candidate_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid candidate ID', 'ada-theme' ) ) );
		}

		$timeline = Candidate::get_timeline( $candidate_id );
		
		// Sort by newest first for display
		usort( $timeline, function( $a, $b ) {
			$time_a = isset( $a['time'] ) ? strtotime( $a['time'] ) : 0;
			$time_b = isset( $b['time'] ) ? strtotime( $b['time'] ) : 0;
			return $time_b - $time_a; // Descending order (newest first)
		} );

		$total = count( $timeline );
		$offset = ( $page - 1 ) * $per_page;
		$paginated_timeline = array_slice( $timeline, $offset, $per_page );
		$has_more = ( $offset + count( $paginated_timeline ) ) < $total;

		wp_send_json_success( array(
			'timeline' => $paginated_timeline,
			'has_more' => $has_more,
			'total'    => $total,
			'page'     => $page,
		) );
	}

	/**
	 * AJAX: Get requisitions for a candidate
	 */
	public function ajax_get_candidate_requisitions() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		if ( ! current_user_can( 'read_ada_candidates' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		$candidate_id = absint( $_POST['candidate_id'] ?? 0 );
		
		if ( ! $candidate_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid candidate ID', 'ada-theme' ) ) );
		}

		$requisitions = Candidate::get_requisitions( $candidate_id );

		wp_send_json_success( array( 'requisitions' => $requisitions ) );
	}

	/**
	 * AJAX: Get candidates for a requisition (with pagination, filtering, sorting)
	 */
	public function ajax_get_requisition_candidates() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		if ( ! current_user_can( 'read_ada_candidates' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		$requisition_id = absint( $_POST['requisition_id'] ?? 0 );
		$page = absint( $_POST['page'] ?? 1 );
		$per_page = absint( $_POST['per_page'] ?? 25 );
		$search = sanitize_text_field( $_POST['search'] ?? '' );
		$status_filter = sanitize_text_field( $_POST['status'] ?? '' );
		$orderby = sanitize_text_field( $_POST['orderby'] ?? 'date' );
		$order = sanitize_text_field( $_POST['order'] ?? 'DESC' );

		if ( ! $requisition_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid requisition ID', 'ada-theme' ) ) );
		}

		// Build query args
		$meta_query = array(
			'relation' => 'OR',
			array(
				'key'   => 'ada_requisition_id',
				'value' => $requisition_id,
			),
			array(
				'key'     => 'ada_requisition_ids',
				'value'   => serialize( $requisition_id ),
				'compare' => 'LIKE',
			),
		);

		$query_args = array(
			'post_type'      => 'ada_candidate',
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'meta_query'     => $meta_query,
			'orderby'        => $orderby === 'name' ? 'title' : 'date',
			'order'          => $order,
		);

		// Add search
		if ( ! empty( $search ) ) {
			$query_args['s'] = $search;
		}

		// Add status filter
		if ( ! empty( $status_filter ) ) {
			$query_args['tax_query'] = array(
				array(
					'taxonomy' => 'ada_candidate_status',
					'field'    => 'slug',
					'terms'    => $status_filter,
				),
			);
		}

		$query = new \WP_Query( $query_args );
		$candidates = array();

		foreach ( $query->posts as $post ) {
			$candidate = Candidate::get( $post->ID );
			if ( $candidate ) {
				// Format name (split first/last if available)
				$name_parts = explode( ' ', $candidate['name'], 2 );
				$candidate['first_name'] = $name_parts[0] ?? '';
				$candidate['last_name'] = $name_parts[1] ?? '';
				
				// Format date applied
				$candidate['date_applied'] = $candidate['created'] ? date_i18n( get_option( 'date_format' ), strtotime( $candidate['created'] ) ) : '';
				
				// Add per-requisition status for this specific requisition
				$candidate['status'] = Candidate::get_status( $post->ID, $requisition_id );
				
				$candidates[] = $candidate;
			}
		}

		wp_send_json_success( array(
			'candidates' => $candidates,
			'total'      => $query->found_posts,
			'pages'      => $query->max_num_pages,
			'page'       => $page,
			'has_more'   => $page < $query->max_num_pages,
		) );
	}

	/**
	 * AJAX: Update candidate status inline (from requisition page)
	 */
	public function ajax_update_candidate_status_inline() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		if ( ! current_user_can( 'update_candidate_status' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		$candidate_id = absint( $_POST['candidate_id'] ?? 0 );
		$status       = sanitize_text_field( $_POST['status'] ?? '' );
		$requisition_id = absint( $_POST['requisition_id'] ?? 0 );

		if ( ! $candidate_id || ! $status ) {
			wp_send_json_error( array( 'message' => __( 'Invalid data', 'ada-theme' ) ) );
		}

		// Requisition ID is required for per-requisition status
		if ( ! $requisition_id ) {
			wp_send_json_error( array( 'message' => __( 'Requisition ID is required', 'ada-theme' ) ) );
		}

		// Validate status - allow any configured status or substep
		$allowed_statuses = Candidate::get_all_status_slugs();
		if ( ! in_array( $status, $allowed_statuses, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid status', 'ada-theme' ) ) );
		}

		$old_status = Candidate::get_status( $candidate_id, $requisition_id );
		
		// Set per-requisition status
		Candidate::set_status( $candidate_id, $status, $requisition_id );

		// Add timeline event with proper sanitization
		$message = sprintf( 
			__( 'Status changed from %s to %s', 'ada-theme' ), 
			esc_html( $old_status ), 
			esc_html( $status ) 
		);
		Candidate::add_timeline_event( $candidate_id, 'status_changed', get_current_user_id(), $message, $requisition_id );

		// Award points for status progression
		// Use helper function to get sequential positions (includes substeps)
		$old_index = Candidate::get_status_position( $old_status );
		$new_index = Candidate::get_status_position( $status );

		// Award status progression points if moving forward
		if ( false !== $old_index && false !== $new_index && $new_index > $old_index ) {
			\AdaTheme\Gamification\Gamification::award_points( get_current_user_id(), 'status_progression' );
		}

		// Award status-specific points (if configured)
		if ( false !== $new_index ) {
			\AdaTheme\Gamification\Gamification::award_points( get_current_user_id(), $status );
		}

		wp_send_json_success( array( 
			'message' => __( 'Status updated', 'ada-theme' ),
			'status'  => $status,
		) );
	}

	/**
	 * AJAX: Alert incomplete candidate
	 */
	public function ajax_alert_incomplete_candidate() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		if ( ! current_user_can( 'edit_ada_candidates' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		$candidate_id = absint( $_POST['candidate_id'] ?? 0 );

		if ( ! $candidate_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid candidate ID', 'ada-theme' ) ) );
		}

		// Verify candidate exists and is incomplete
		$candidate = Candidate::get( $candidate_id );
		if ( ! $candidate ) {
			wp_send_json_error( array( 'message' => __( 'Candidate not found', 'ada-theme' ) ) );
		}

		$is_incomplete = get_post_meta( $candidate_id, 'ada_application_incomplete', true );
		if ( ! $is_incomplete ) {
			wp_send_json_error( array( 'message' => __( 'This candidate has already completed their application', 'ada-theme' ) ) );
		}

		// Get candidate email
		$email = get_post_meta( $candidate_id, 'ada_email', true );
		if ( empty( $email ) || ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Candidate email not found or invalid', 'ada-theme' ) ) );
		}

		// Get the first requisition for the application link
		$requisitions = Candidate::get_requisitions( $candidate_id );
		$requisition_id = 0;
		if ( ! empty( $requisitions ) && isset( $requisitions[0]['id'] ) ) {
			$requisition_id = $requisitions[0]['id'];
		} else {
			// Fallback to primary requisition
			$requisition_id = get_post_meta( $candidate_id, 'ada_requisition_id', true );
		}

		// Build application URL
		$application_url = home_url( '/ats/job/' . $requisition_id );
		if ( ! $requisition_id ) {
			// If no requisition, use general jobs page
			$application_url = home_url( '/ats/jobs' );
		}

		// Get site domain for email
		$site_url = home_url();
		$site_parsed = wp_parse_url( $site_url );
		$site_domain = $site_parsed['host'] ?? $site_url;

		// Get email template
		$template = \AdaTheme\Utils\EmailTemplates::get_template( 'incomplete_application' );
		$subject = \AdaTheme\Utils\EmailTemplates::replace_placeholders( $template['subject'], array() );
		$body = \AdaTheme\Utils\EmailTemplates::replace_placeholders( $template['body'], array(
			'site_domain' => esc_html( $site_domain ),
			'application_url' => esc_url( $application_url ),
		) );

		$headers = array();
		if ( 'html' === $template['type'] ) {
			$headers[] = 'Content-Type: text/html; charset=UTF-8';
		} else {
			$headers[] = 'Content-Type: text/plain; charset=UTF-8';
		}

		// Send email
		$sent = wp_mail( $email, $subject, $body, $headers );

		if ( $sent ) {
			// Add timeline event
			$user = wp_get_current_user();
			$notes = sprintf( __( 'Alert email sent to candidate about incomplete application', 'ada-theme' ) );
			Candidate::add_timeline_event( $candidate_id, 'candidate_alerted', $user->ID, $notes );

			wp_send_json_success( array( 'message' => __( 'Alert email sent successfully', 'ada-theme' ) ) );
		} else {
			wp_send_json_error( array( 'message' => __( 'Failed to send email', 'ada-theme' ) ) );
		}
	}

	/**
	 * AJAX: Send email to candidate
	 */
	public function ajax_send_email_to_candidate() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		// Check permissions - recruiters, admins, editors, and approvers can send emails
		if ( ! current_user_can( 'read_ada_candidates' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		$candidate_id = absint( $_POST['candidate_id'] ?? 0 );
		$subject = isset( $_POST['subject'] ) ? sanitize_text_field( $_POST['subject'] ) : '';
		// Message may contain HTML from Quill editor - sanitize but allow HTML
		$message = isset( $_POST['message'] ) ? wp_kses_post( $_POST['message'] ) : '';

		if ( ! $candidate_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid candidate ID', 'ada-theme' ) ) );
		}

		if ( empty( $subject ) ) {
			wp_send_json_error( array( 'message' => __( 'Email subject is required', 'ada-theme' ) ) );
		}

		if ( empty( $message ) ) {
			wp_send_json_error( array( 'message' => __( 'Email message is required', 'ada-theme' ) ) );
		}

		// Get candidate data
		$candidate = Candidate::get( $candidate_id );
		if ( ! $candidate ) {
			wp_send_json_error( array( 'message' => __( 'Candidate not found', 'ada-theme' ) ) );
		}

		$candidate_email = $candidate['email'] ?? '';
		if ( empty( $candidate_email ) || ! is_email( $candidate_email ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid candidate email address', 'ada-theme' ) ) );
		}

		// Get current user (sender) information
		$current_user = wp_get_current_user();
		if ( ! $current_user || ! $current_user->ID ) {
			wp_send_json_error( array( 'message' => __( 'Unable to identify sender', 'ada-theme' ) ) );
		}

		$sender_email = $current_user->user_email;
		$sender_name = $current_user->display_name ? $current_user->display_name : $current_user->user_login;

		if ( empty( $sender_email ) || ! is_email( $sender_email ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid sender email address', 'ada-theme' ) ) );
		}

		// Prepare email headers
		// Sanitize sender name for email header (remove newlines and extra spaces)
		$sender_name_sanitized = sanitize_text_field( $sender_name );
		$sender_name_sanitized = preg_replace( '/\s+/', ' ', $sender_name_sanitized );
		$sender_name_sanitized = trim( $sender_name_sanitized );
		
		// WordPress wp_mail will automatically encode special characters in headers
		// Check if message contains HTML (from Quill editor)
		$is_html = ( $message !== wp_strip_all_tags( $message ) );
		
		$headers = array();
		if ( $is_html ) {
			$headers[] = 'Content-Type: text/html; charset=UTF-8';
		} else {
			$headers[] = 'Content-Type: text/plain; charset=UTF-8';
		}
		$headers[] = 'From: ' . $sender_name_sanitized . ' <' . $sender_email . '>';
		$headers[] = 'Reply-To: ' . $sender_email;

		// Send email using wp_mail
		$sent = wp_mail( $candidate_email, $subject, $message, $headers );

		if ( $sent ) {
			// Add timeline event
			$notes = sprintf( __( 'Email sent to candidate: %s', 'ada-theme' ), esc_html( $subject ) );
			Candidate::add_timeline_event( $candidate_id, 'email_sent', $current_user->ID, $notes );

			wp_send_json_success( array( 
				'message' => __( 'Email sent successfully', 'ada-theme' ),
			) );
		} else {
			wp_send_json_error( array( 'message' => __( 'Failed to send email. Please check your email configuration.', 'ada-theme' ) ) );
		}
	}

	/**
	 * Parse boolean search query and build meta_query for tags and parsed resume text
	 *
	 * Supports: AND, OR, NOT, +term, -term, (term) (term)
	 *
	 * @param string $search Search query string
	 * @return array Meta query array or empty array
	 */
	private static function parse_boolean_search( $search ) {
		if ( empty( $search ) ) {
			return array();
		}

		// Normalize whitespace
		$search = trim( $search );
		$search = preg_replace( '/\s+/', ' ', $search );

		// Parse boolean operators
		$must_include = array(); // +term or AND terms
		$must_exclude = array(); // -term or NOT terms
		$should_include = array(); // OR terms or plain terms
		$or_groups = array(); // Groups of OR terms

		// Simple parser for boolean operators
		$tokens = preg_split( '/\s+/', $search );
		$current_group = array();
		$last_operator = null;

		foreach ( $tokens as $token ) {
			$token = trim( $token );
			if ( empty( $token ) ) {
				continue;
			}

			// Check for operators
			$upper_token = strtoupper( $token );
			
			if ( $upper_token === 'AND' ) {
				$last_operator = 'AND';
				continue;
			} elseif ( $upper_token === 'OR' ) {
				$last_operator = 'OR';
				// If we have terms in current group, add them as OR group
				if ( ! empty( $current_group ) ) {
					$or_groups[] = $current_group;
					$current_group = array();
				}
				continue;
			} elseif ( $upper_token === 'NOT' ) {
				$last_operator = 'NOT';
				continue;
			}

			// Check for +term or -term syntax
			if ( strpos( $token, '+' ) === 0 ) {
				$term = substr( $token, 1 );
				if ( ! empty( $term ) ) {
					$must_include[] = $term;
				}
				$last_operator = null;
				continue;
			} elseif ( strpos( $token, '-' ) === 0 ) {
				$term = substr( $token, 1 );
				if ( ! empty( $term ) ) {
					$must_exclude[] = $term;
				}
				$last_operator = null;
				continue;
			}

			// Handle parentheses
			if ( strpos( $token, '(' ) !== false || strpos( $token, ')' ) !== false ) {
				// Simple handling: treat (term term) as OR group
				$token = trim( $token, '()' );
				if ( ! empty( $token ) ) {
					$current_group[] = $token;
				}
				continue;
			}

			// Regular term
			if ( $last_operator === 'AND' || $last_operator === null ) {
				// Default to AND or add to current group
				$current_group[] = $token;
			} elseif ( $last_operator === 'OR' ) {
				$current_group[] = $token;
			} elseif ( $last_operator === 'NOT' ) {
				$must_exclude[] = $token;
			} else {
				$current_group[] = $token;
			}
			$last_operator = null;
		}

		// Add remaining current group
		if ( ! empty( $current_group ) ) {
			if ( count( $current_group ) > 1 ) {
				$or_groups[] = $current_group;
			} else {
				$should_include = array_merge( $should_include, $current_group );
			}
		}

		// If no boolean operators detected, treat all terms as should_include
		if ( empty( $must_include ) && empty( $must_exclude ) && empty( $or_groups ) ) {
			$should_include = array_merge( $should_include, $tokens );
			$should_include = array_filter( $should_include, function( $t ) {
				return ! empty( trim( $t ) ) && ! in_array( strtoupper( $t ), array( 'AND', 'OR', 'NOT' ), true );
			} );
		}

		// Build meta_query
		$meta_query_parts = array();

		// Must include terms (AND logic) - search in tags OR parsed resume text
		if ( ! empty( $must_include ) ) {
			foreach ( $must_include as $term ) {
				$term = trim( $term );
				if ( ! empty( $term ) ) {
					$meta_query_parts[] = array(
						'relation' => 'OR',
						array(
							'key'     => 'ada_tags',
							'value'   => $term,
							'compare' => 'LIKE',
						),
						array(
							'key'     => 'ada_parsed_resume_text',
							'value'   => $term,
							'compare' => 'LIKE',
						),
					);
				}
			}
		}

		// Should include terms (OR logic - any match)
		if ( ! empty( $should_include ) ) {
			$should_parts = array();
			foreach ( $should_include as $term ) {
				$term = trim( $term );
				if ( ! empty( $term ) ) {
					$should_parts[] = array(
						'key'     => 'ada_tags',
						'value'   => $term,
						'compare' => 'LIKE',
					);
					$should_parts[] = array(
						'key'     => 'ada_parsed_resume_text',
						'value'   => $term,
						'compare' => 'LIKE',
					);
				}
			}
			if ( ! empty( $should_parts ) ) {
				$should_parts['relation'] = 'OR';
				$meta_query_parts[] = $should_parts;
			}
		}

		// OR groups
		if ( ! empty( $or_groups ) ) {
			foreach ( $or_groups as $group ) {
				$group_parts = array();
				foreach ( $group as $term ) {
					$term = trim( $term );
					if ( ! empty( $term ) ) {
						$group_parts[] = array(
							'key'     => 'ada_tags',
							'value'   => $term,
							'compare' => 'LIKE',
						);
						$group_parts[] = array(
							'key'     => 'ada_parsed_resume_text',
							'value'   => $term,
							'compare' => 'LIKE',
						);
					}
				}
				if ( ! empty( $group_parts ) ) {
					$group_parts['relation'] = 'OR';
					$meta_query_parts[] = $group_parts;
				}
			}
		}

		// Must exclude terms (NOT logic)
		if ( ! empty( $must_exclude ) ) {
			foreach ( $must_exclude as $term ) {
				$term = trim( $term );
				if ( ! empty( $term ) ) {
					$meta_query_parts[] = array(
						'relation' => 'AND',
						array(
							'key'     => 'ada_tags',
							'value'   => $term,
							'compare' => 'NOT LIKE',
						),
						array(
							'key'     => 'ada_parsed_resume_text',
							'value'   => $term,
							'compare' => 'NOT LIKE',
						),
					);
				}
			}
		}

		// Combine all parts
		if ( ! empty( $meta_query_parts ) ) {
			if ( count( $meta_query_parts ) === 1 ) {
				return $meta_query_parts[0];
			} else {
				$meta_query = array(
					'relation' => 'AND',
				);
				return array_merge( $meta_query, $meta_query_parts );
			}
		}

		return array();
	}

	/**
	 * Current search term for the filter
	 *
	 * @var string|null
	 */
	private $current_search_term = null;

	/**
	 * Parsed boolean search terms
	 *
	 * @var array|null
	 */
	private $current_search_parsed = null;

	/**
	 * Parse boolean search terms into structured array
	 *
	 * @param string $search Search query string
	 * @return array Parsed terms with operators
	 */
	private static function parse_boolean_search_terms( $search ) {
		if ( empty( $search ) ) {
			return array();
		}

		// Normalize whitespace
		$search = trim( $search );
		$search = preg_replace( '/\s+/', ' ', $search );

		$must_include = array(); // +term or AND terms
		$must_exclude = array(); // -term or NOT terms
		$should_include = array(); // OR terms or plain terms
		$or_groups = array(); // Groups of OR terms

		// Simple parser for boolean operators
		$tokens = preg_split( '/\s+/', $search );
		$current_group = array();
		$last_operator = null;

		foreach ( $tokens as $token ) {
			$token = trim( $token );
			if ( empty( $token ) ) {
				continue;
			}

			// Check for operators
			$upper_token = strtoupper( $token );
			
			if ( $upper_token === 'AND' ) {
				$last_operator = 'AND';
				continue;
			} elseif ( $upper_token === 'OR' ) {
				$last_operator = 'OR';
				if ( ! empty( $current_group ) ) {
					$or_groups[] = $current_group;
					$current_group = array();
				}
				continue;
			} elseif ( $upper_token === 'NOT' ) {
				$last_operator = 'NOT';
				continue;
			}

			// Check for +term or -term syntax
			if ( strpos( $token, '+' ) === 0 ) {
				$term = substr( $token, 1 );
				if ( ! empty( $term ) ) {
					$must_include[] = $term;
				}
				$last_operator = null;
				continue;
			} elseif ( strpos( $token, '-' ) === 0 ) {
				$term = substr( $token, 1 );
				if ( ! empty( $term ) ) {
					$must_exclude[] = $term;
				}
				$last_operator = null;
				continue;
			}

			// Handle parentheses
			if ( strpos( $token, '(' ) !== false || strpos( $token, ')' ) !== false ) {
				$token = trim( $token, '()' );
				if ( ! empty( $token ) ) {
					$current_group[] = $token;
				}
				continue;
			}

			// Regular term
			if ( $last_operator === 'AND' || $last_operator === null ) {
				$current_group[] = $token;
			} elseif ( $last_operator === 'OR' ) {
				$current_group[] = $token;
			} elseif ( $last_operator === 'NOT' ) {
				$must_exclude[] = $token;
			} else {
				$current_group[] = $token;
			}
			$last_operator = null;
		}

		// Add remaining current group
		if ( ! empty( $current_group ) ) {
			if ( count( $current_group ) > 1 ) {
				$or_groups[] = $current_group;
			} else {
				$should_include = array_merge( $should_include, $current_group );
			}
		}

		// If no boolean operators detected, treat all terms as should_include
		if ( empty( $must_include ) && empty( $must_exclude ) && empty( $or_groups ) ) {
			$should_include = array_filter( $tokens, function( $t ) {
				return ! empty( trim( $t ) ) && ! in_array( strtoupper( $t ), array( 'AND', 'OR', 'NOT' ), true );
			} );
		}

		return array(
			'must_include' => $must_include,
			'must_exclude' => $must_exclude,
			'should_include' => $should_include,
			'or_groups' => $or_groups,
		);
	}

	/**
	 * Extend WordPress search to include title, content, email, phone, tags, and parsed resume text
	 * Respects boolean operators when present
	 *
	 * @param string $where WHERE clause
	 * @param WP_Query $query Query object
	 * @return string Modified WHERE clause
	 */
	public function extend_candidate_search_where( $where, $query ) {
		global $wpdb;
		
		// Check if this is a candidate query
		$post_type = $query->get( 'post_type' );
		if ( 'ada_candidate' !== $post_type && ( ! is_array( $post_type ) || ! in_array( 'ada_candidate', $post_type, true ) ) ) {
			return $where;
		}

		// Get parsed search terms
		$parsed = $this->current_search_parsed;
		if ( empty( $parsed ) ) {
			// Fallback to simple search
			$search_term = $this->current_search_term;
			if ( empty( $search_term ) ) {
				return $where;
			}
			$escaped_search = $wpdb->esc_like( $search_term );
			$search_pattern = '%' . $escaped_search . '%';
			
			$where .= $wpdb->prepare( 
				" OR (
					{$wpdb->posts}.post_title LIKE %s 
					OR {$wpdb->posts}.post_content LIKE %s
					OR EXISTS (
						SELECT 1 FROM {$wpdb->postmeta} 
						WHERE {$wpdb->postmeta}.post_id = {$wpdb->posts}.ID 
						AND (
							({$wpdb->postmeta}.meta_key = 'ada_email' AND {$wpdb->postmeta}.meta_value LIKE %s)
							OR ({$wpdb->postmeta}.meta_key = 'ada_phone' AND {$wpdb->postmeta}.meta_value LIKE %s)
						)
					)
				)",
				$search_pattern,
				$search_pattern,
				$search_pattern,
				$search_pattern
			);
			return $where;
		}

		// Build boolean search conditions for title, content, email, phone
		$conditions = array();

		// Must include terms (AND logic)
		if ( ! empty( $parsed['must_include'] ) ) {
			foreach ( $parsed['must_include'] as $term ) {
				$term = trim( $term );
				if ( ! empty( $term ) ) {
					$escaped = $wpdb->esc_like( $term );
					$pattern = '%' . $escaped . '%';
					$conditions[] = $wpdb->prepare(
						"({$wpdb->posts}.post_title LIKE %s OR {$wpdb->posts}.post_content LIKE %s OR EXISTS (SELECT 1 FROM {$wpdb->postmeta} WHERE {$wpdb->postmeta}.post_id = {$wpdb->posts}.ID AND (({$wpdb->postmeta}.meta_key = 'ada_email' AND {$wpdb->postmeta}.meta_value LIKE %s) OR ({$wpdb->postmeta}.meta_key = 'ada_phone' AND {$wpdb->postmeta}.meta_value LIKE %s))))",
						$pattern, $pattern, $pattern, $pattern
					);
				}
			}
		}

		// Should include terms (OR logic)
		if ( ! empty( $parsed['should_include'] ) ) {
			$should_conditions = array();
			foreach ( $parsed['should_include'] as $term ) {
				$term = trim( $term );
				if ( ! empty( $term ) ) {
					$escaped = $wpdb->esc_like( $term );
					$pattern = '%' . $escaped . '%';
					$should_conditions[] = $wpdb->prepare(
						"({$wpdb->posts}.post_title LIKE %s OR {$wpdb->posts}.post_content LIKE %s OR EXISTS (SELECT 1 FROM {$wpdb->postmeta} WHERE {$wpdb->postmeta}.post_id = {$wpdb->posts}.ID AND (({$wpdb->postmeta}.meta_key = 'ada_email' AND {$wpdb->postmeta}.meta_value LIKE %s) OR ({$wpdb->postmeta}.meta_key = 'ada_phone' AND {$wpdb->postmeta}.meta_value LIKE %s))))",
						$pattern, $pattern, $pattern, $pattern
					);
				}
			}
			if ( ! empty( $should_conditions ) ) {
				$conditions[] = '(' . implode( ' OR ', $should_conditions ) . ')';
			}
		}

		// OR groups
		if ( ! empty( $parsed['or_groups'] ) ) {
			foreach ( $parsed['or_groups'] as $group ) {
				$group_conditions = array();
				foreach ( $group as $term ) {
					$term = trim( $term );
					if ( ! empty( $term ) ) {
						$escaped = $wpdb->esc_like( $term );
						$pattern = '%' . $escaped . '%';
						$group_conditions[] = $wpdb->prepare(
							"({$wpdb->posts}.post_title LIKE %s OR {$wpdb->posts}.post_content LIKE %s OR EXISTS (SELECT 1 FROM {$wpdb->postmeta} WHERE {$wpdb->postmeta}.post_id = {$wpdb->posts}.ID AND (({$wpdb->postmeta}.meta_key = 'ada_email' AND {$wpdb->postmeta}.meta_value LIKE %s) OR ({$wpdb->postmeta}.meta_key = 'ada_phone' AND {$wpdb->postmeta}.meta_value LIKE %s))))",
							$pattern, $pattern, $pattern, $pattern
						);
					}
				}
				if ( ! empty( $group_conditions ) ) {
					$conditions[] = '(' . implode( ' OR ', $group_conditions ) . ')';
				}
			}
		}

		// Must exclude terms (NOT logic)
		if ( ! empty( $parsed['must_exclude'] ) ) {
			foreach ( $parsed['must_exclude'] as $term ) {
				$term = trim( $term );
				if ( ! empty( $term ) ) {
					$escaped = $wpdb->esc_like( $term );
					$pattern = '%' . $escaped . '%';
					$conditions[] = $wpdb->prepare(
						"NOT ({$wpdb->posts}.post_title LIKE %s OR {$wpdb->posts}.post_content LIKE %s OR EXISTS (SELECT 1 FROM {$wpdb->postmeta} WHERE {$wpdb->postmeta}.post_id = {$wpdb->posts}.ID AND (({$wpdb->postmeta}.meta_key = 'ada_email' AND {$wpdb->postmeta}.meta_value LIKE %s) OR ({$wpdb->postmeta}.meta_key = 'ada_phone' AND {$wpdb->postmeta}.meta_value LIKE %s))))",
						$pattern, $pattern, $pattern, $pattern
					);
				}
			}
		}

		// Combine all conditions with AND
		if ( ! empty( $conditions ) ) {
			$where .= ' OR (' . implode( ' AND ', $conditions ) . ')';
		}

		return $where;
	}
}


<?php
/**
 * Ada Theme - Requisition Controller
 *
 * @package AdaTheme\Requisitions\Controllers
 * @author Billy Wilcosky
 * @since 1.0.0
 */

namespace AdaTheme\Requisitions\Controllers;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Requisition controller
 */
class RequisitionController {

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
		add_action( 'wp_ajax_ada_get_requisitions', array( $this, 'ajax_get_requisitions' ) );
		add_action( 'wp_ajax_ada_get_requisition', array( $this, 'ajax_get_requisition' ) );
		add_action( 'wp_ajax_ada_approve_requisition', array( $this, 'ajax_approve_requisition' ) );
		add_action( 'wp_ajax_ada_update_requisition_status', array( $this, 'ajax_update_requisition_status' ) );
	}

	/**
	 * AJAX: Get requisitions
	 */
	public function ajax_get_requisitions() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		if ( ! current_user_can( 'read_ada_requisitions' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		$requisition_id = isset( $_POST['requisition_id'] ) ? absint( $_POST['requisition_id'] ) : 0;
		$status = isset( $_POST['status'] ) ? sanitize_text_field( $_POST['status'] ) : '';
		$hiring_manager_id = isset( $_POST['hiring_manager_id'] ) ? absint( $_POST['hiring_manager_id'] ) : 0;
		$page = isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1;
		$per_page = 25;
		$offset = ( $page - 1 ) * $per_page;

		$args = array(
			'post_type'      => 'ada_requisition',
			'posts_per_page' => $per_page,
			'offset'         => $offset,
			'post_status'    => 'publish',
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		// If searching for specific requisition ID
		if ( $requisition_id ) {
			$args['p'] = $requisition_id;
			$args['posts_per_page'] = 1;
			$args['offset'] = 0;
		}

		// Filter by status if provided
		$meta_query = array();
		if ( $status ) {
			$meta_query[] = array(
				'key'   => 'ada_requisition_status',
				'value' => $status,
			);
		}

		// Filter by hiring manager if provided
		if ( $hiring_manager_id ) {
			$args['author'] = $hiring_manager_id;
		}

		if ( ! empty( $meta_query ) ) {
			$args['meta_query'] = $meta_query;
		}

		$query = new \WP_Query( $args );
		$requisitions = array();

		foreach ( $query->posts as $post ) {
			// Get hiring manager info
			$hiring_manager = get_userdata( $post->post_author );
			$hiring_manager_name = $hiring_manager ? $hiring_manager->display_name : __( 'Unknown', 'ada-theme' );

			// Get assigned recruiter info
			$assigned_recruiter_id = get_post_meta( $post->ID, 'ada_assigned_recruiter', true );
			$assigned_recruiter_name = '';
			if ( $assigned_recruiter_id ) {
				$recruiter = get_userdata( $assigned_recruiter_id );
				$assigned_recruiter_name = $recruiter ? $recruiter->display_name : __( 'Unknown', 'ada-theme' );
			}

			$requisitions[] = array(
				'id'          => $post->ID,
				'title'       => $post->post_title,
				'description' => get_post_meta( $post->ID, 'ada_job_description', true ),
				'location'    => get_post_meta( $post->ID, 'ada_location', true ),
				'department'  => get_post_meta( $post->ID, 'ada_department', true ),
				'salary_range' => get_post_meta( $post->ID, 'ada_salary_range', true ),
				'status'      => get_post_meta( $post->ID, 'ada_requisition_status', true ),
				'created'     => $post->post_date,
				'hiring_manager_id' => $post->post_author,
				'hiring_manager_name' => $hiring_manager_name,
				'assigned_recruiter_id' => $assigned_recruiter_id ? absint( $assigned_recruiter_id ) : null,
				'assigned_recruiter_name' => $assigned_recruiter_name,
			);
		}

		$has_more = $query->found_posts > ( $offset + count( $requisitions ) );

		wp_send_json_success( array(
			'requisitions' => $requisitions,
			'has_more'     => $has_more,
			'total'        => $query->found_posts,
			'page'         => $page,
		) );
	}

	/**
	 * AJAX: Get requisition
	 */
	public function ajax_get_requisition() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		if ( ! current_user_can( 'read_ada_requisitions' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		$requisition_id = absint( $_POST['requisition_id'] ?? 0 );
		
		if ( ! $requisition_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid requisition ID', 'ada-theme' ) ) );
		}

		$post = get_post( $requisition_id );
		
		if ( ! $post || 'ada_requisition' !== $post->post_type ) {
			wp_send_json_error( array( 'message' => __( 'Requisition not found', 'ada-theme' ) ) );
		}

		// Get assigned recruiter info
		$assigned_recruiter_id = get_post_meta( $post->ID, 'ada_assigned_recruiter', true );
		$assigned_recruiter_name = '';
		if ( $assigned_recruiter_id ) {
			$recruiter = get_userdata( $assigned_recruiter_id );
			$assigned_recruiter_name = $recruiter ? $recruiter->display_name : __( 'Unknown', 'ada-theme' );
		}

		$requisition = array(
			'id'           => $post->ID,
			'title'        => $post->post_title,
			'description'  => get_post_meta( $post->ID, 'ada_job_description', true ),
			'location'     => get_post_meta( $post->ID, 'ada_location', true ),
			'department'   => get_post_meta( $post->ID, 'ada_department', true ),
			'salary_range' => get_post_meta( $post->ID, 'ada_salary_range', true ),
			'status'       => get_post_meta( $post->ID, 'ada_requisition_status', true ),
			'created'      => $post->post_date,
			'knockout_questions' => get_post_meta( $post->ID, 'ada_knockout_questions', true ),
			'assigned_recruiter_id' => $assigned_recruiter_id ? absint( $assigned_recruiter_id ) : null,
			'assigned_recruiter_name' => $assigned_recruiter_name,
		);

		wp_send_json_success( $requisition );
	}

	/**
	 * AJAX: Approve requisition
	 */
	public function ajax_approve_requisition() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		if ( ! current_user_can( 'approve_requisitions' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		$requisition_id = absint( $_POST['requisition_id'] ?? 0 );
		$recruiter_id   = absint( $_POST['recruiter_id'] ?? 0 );
		$approved       = isset( $_POST['approved'] ) ? (bool) $_POST['approved'] : false;

		if ( ! $requisition_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid requisition ID', 'ada-theme' ) ) );
		}

		if ( $approved ) {
			if ( ! $recruiter_id ) {
				wp_send_json_error( array( 'message' => __( 'Recruiter must be assigned', 'ada-theme' ) ) );
			}

			// Default to 'approved' but could be changed to 'approved_unposted' if needed
			$approve_status = isset( $_POST['post_status'] ) ? sanitize_text_field( $_POST['post_status'] ) : 'approved';
			if ( ! in_array( $approve_status, array( 'approved', 'approved_unposted' ), true ) ) {
				$approve_status = 'approved';
			}

			// Store approval timestamp (only if this is the first time being approved)
			$current_status = get_post_meta( $requisition_id, 'ada_requisition_status', true );
			if ( 'approved' !== $current_status && 'approved_unposted' !== $current_status ) {
				update_post_meta( $requisition_id, 'ada_approved_date', current_time( 'mysql' ) );
			}

			// Update status and recruiter assignment
			$status_updated = update_post_meta( $requisition_id, 'ada_requisition_status', $approve_status );
			$recruiter_updated = update_post_meta( $requisition_id, 'ada_assigned_recruiter', absint( $recruiter_id ) );
			wp_set_object_terms( $requisition_id, $approve_status, 'ada_requisition_status' );
			
			// Clear all caches aggressively to ensure fresh data on next page load
			clean_post_cache( $requisition_id );
			// Clear post meta cache specifically
			wp_cache_delete( $requisition_id, 'post_meta' );
			// Force refresh of the post object
			wp_cache_delete( $requisition_id, 'posts' );
			
			// Verify the update worked
			$verify_status = get_post_meta( $requisition_id, 'ada_requisition_status', true );
			$verify_recruiter = get_post_meta( $requisition_id, 'ada_assigned_recruiter', true );
		} else {
			update_post_meta( $requisition_id, 'ada_requisition_status', 'denied' );
			wp_set_object_terms( $requisition_id, 'denied', 'ada_requisition_status' );
		}

		wp_send_json_success( array( 'message' => __( 'Requisition updated', 'ada-theme' ) ) );
	}

	/**
	 * AJAX: Update requisition status
	 */
	public function ajax_update_requisition_status() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		// Allow admins or recruiters to update status
		if ( ! current_user_can( 'approve_requisitions' ) && ! current_user_can( 'manage_options' ) && ! current_user_can( 'ada_recruiter' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied', 'ada-theme' ) ) );
		}

		$requisition_id = absint( $_POST['requisition_id'] ?? 0 );
		$status = sanitize_text_field( $_POST['status'] ?? '' );

		if ( ! $requisition_id || ! $status ) {
			wp_send_json_error( array( 'message' => __( 'Invalid data', 'ada-theme' ) ) );
		}

		// Validate status
		$allowed_statuses = array( 'pending', 'approved', 'approved_unposted', 'denied', 'closed' );
		if ( ! in_array( $status, $allowed_statuses, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid status', 'ada-theme' ) ) );
		}

		// Verify requisition exists
		$post = get_post( $requisition_id );
		if ( ! $post || 'ada_requisition' !== $post->post_type ) {
			wp_send_json_error( array( 'message' => __( 'Requisition not found', 'ada-theme' ) ) );
		}

		// Store approval timestamp if changing to approved status for first time
		$current_status = get_post_meta( $requisition_id, 'ada_requisition_status', true );
		if ( ( 'approved' === $status || 'approved_unposted' === $status ) && 
		     'approved' !== $current_status && 'approved_unposted' !== $current_status ) {
			update_post_meta( $requisition_id, 'ada_approved_date', current_time( 'mysql' ) );
		}

		update_post_meta( $requisition_id, 'ada_requisition_status', $status );
		wp_set_object_terms( $requisition_id, $status, 'ada_requisition_status' );

		wp_send_json_success( array( 
			'message' => __( 'Status updated', 'ada-theme' ),
			'status'  => $status,
		) );
	}
}


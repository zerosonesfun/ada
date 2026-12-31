<?php
/**
 * Ada Theme - REST API
 *
 * @package AdaTheme\Core
 * @author Billy Wilcosky
 * @since 1.0.0
 */

namespace AdaTheme\Core;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST API endpoints
 */
class REST {

	/**
	 * Salary range filter values (for posts_where filter)
	 */
	private $salary_range_min = 0;
	private $salary_range_max = PHP_INT_MAX;

	/**
	 * Initialize REST API
	 */
	public static function init() {
		$instance = new self();
		$instance->setup_hooks();
	}

	/**
	 * Setup hooks
	 */
	private function setup_hooks() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		// Allow ?_wpnonce= for staff resume download links (cookie auth normally needs X-WP-Nonce).
		add_filter( 'rest_authentication_errors', array( $this, 'resume_download_query_nonce_auth' ), 101 );
	}

	/**
	 * Register REST routes
	 */
	public function register_routes() {
		$namespace = 'ada/v1';

		// Jobs endpoint (public) - supports pagination and search
		register_rest_route( $namespace, '/jobs', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'get_jobs' ),
			'permission_callback' => '__return_true',
			'args'                => array(
				'page'       => array(
					'default'           => 1,
					'sanitize_callback' => 'absint',
				),
				'per_page'   => array(
					'default'           => 25,
					'sanitize_callback' => 'absint',
				),
				'search'     => array(
					'default'           => '',
					'sanitize_callback' => 'sanitize_text_field',
				),
				'job_id'     => array(
					'default'           => 0,
					'sanitize_callback' => 'absint',
				),
				'location'   => array(
					'default'           => '',
					'sanitize_callback' => 'sanitize_text_field',
				),
				'department' => array(
					'default'           => '',
					'sanitize_callback' => 'sanitize_text_field',
				),
				'salary_range' => array(
					'default'           => '',
					'sanitize_callback' => 'sanitize_text_field',
				),
			),
		) );

		// Resume upload endpoint (public) - creates candidate immediately
		register_rest_route( $namespace, '/upload-resume', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'upload_resume' ),
			'permission_callback' => array( $this, 'can_submit_application' ),
		) );

		// Apply endpoint (public with validation)
		register_rest_route( $namespace, '/apply', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'submit_application' ),
			'permission_callback' => array( $this, 'can_submit_application' ),
		) );

		// Requisition endpoints
		register_rest_route( $namespace, '/requisition/submit', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'submit_requisition' ),
			'permission_callback' => array( $this, 'can_submit_requisition' ),
		) );

		register_rest_route( $namespace, '/requisition/approve', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'approve_requisition' ),
			'permission_callback' => array( $this, 'can_approve_requisition' ),
		) );

		// Candidate endpoints
		register_rest_route( $namespace, '/candidate/update-status', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'update_candidate_status' ),
			'permission_callback' => array( $this, 'can_update_candidate' ),
		) );

		// Authenticated resume download (staff only)
		register_rest_route( $namespace, '/candidates/(?P<id>\d+)/resume', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'download_candidate_resume' ),
			'permission_callback' => array( $this, 'can_download_resume' ),
			'args'                => array(
				'id' => array(
					'required'          => true,
					'sanitize_callback' => 'absint',
				),
			),
		) );

		// Gamification endpoints
		register_rest_route( $namespace, '/gamification/update', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'update_gamification' ),
			'permission_callback' => array( $this, 'can_manage_gamification' ),
		) );

		register_rest_route( $namespace, '/user/points', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'get_user_points' ),
			'permission_callback' => 'is_user_logged_in',
		) );

		// Job filters endpoint (public) - get available filter values
		register_rest_route( $namespace, '/jobs/filters', array(
			'methods'             => 'GET',
			'callback'            => array( $this, 'get_job_filters' ),
			'permission_callback' => '__return_true',
		) );
	}

	/**
	 * Get jobs for embedding
	 *
	 * @param WP_REST_Request $request Request object
	 * @return WP_REST_Response
	 */
	public function get_jobs( $request ) {
		$job_id      = $request->get_param( 'job_id' );
		$page        = $request->get_param( 'page' );
		$per_page    = $request->get_param( 'per_page' );
		$search       = $request->get_param( 'search' );
		$salary_range = $request->get_param( 'salary_range' );
		$query_params = $request->get_query_params();

		$application_fields  = get_option( 'ada_application_fields', array() );
		$requisition_fields  = get_option( 'ada_requisition_fields', array() );

		// If job_id is provided, return single job
		if ( $job_id > 0 ) {
			$requisition = get_post( $job_id );
			if ( ! $requisition || 'ada_requisition' !== $requisition->post_type ) {
				return new \WP_Error( 'job_not_found', __( 'Job not found', 'ada-theme' ), array( 'status' => 404 ) );
			}

			$requisition_status = get_post_meta( $job_id, 'ada_requisition_status', true );
			// Only 'approved' status should be visible in public listings (not 'approved_unposted' or 'closed')
			if ( 'approved' !== $requisition_status ) {
				return new \WP_Error( 'job_not_available', __( 'This job is no longer available. Please take a look at our other opportunities.', 'ada-theme' ), array( 'status' => 404 ) );
			}

			// Get all requisition fields
			$requisition_fields = get_option( 'ada_requisition_fields', array() );
			$job_data = array(
				'id'                => $requisition->ID,
				'title'             => get_the_title( $requisition->ID ),
				'description'       => wp_kses_post( get_post_meta( $requisition->ID, 'ada_job_description', true ) ),
				'location'          => get_post_meta( $requisition->ID, 'ada_location', true ),
				'knockout_questions' => get_post_meta( $requisition->ID, 'ada_knockout_questions', true ),
				'application_fields' => $application_fields,
				'date'              => $requisition->post_date,
			);

			// Add all requisition fields
			foreach ( $requisition_fields as $field ) {
				$field_name = $field['name'] ?? '';
				if ( $field_name && 'job_title' !== $field_name && 'job_description' !== $field_name ) {
					$job_data[ $field_name ] = get_post_meta( $requisition->ID, 'ada_' . $field_name, true );
				}
			}

			$job = $job_data;

			return rest_ensure_response( $job );
		}

		// Build query args for paginated list
		$meta_query = array(
			array(
				'key'   => 'ada_requisition_status',
				'value' => 'approved',
			),
		);

		// Dynamic filters from requisition form fields (and legacy location/department/salary_range).
		if ( empty( $salary_range ) && ! empty( $query_params['salary_range'] ) ) {
			$salary_range = sanitize_text_field( wp_unslash( $query_params['salary_range'] ) );
		}

		foreach ( $requisition_fields as $field ) {
			$field_name = isset( $field['name'] ) ? sanitize_key( $field['name'] ) : '';
			if ( '' === $field_name || in_array( $field_name, array( 'job_title', 'job_description', 'salary_range' ), true ) ) {
				continue;
			}

			$filter_value = $request->get_param( $field_name );
			if ( ( null === $filter_value || '' === $filter_value ) && isset( $query_params[ $field_name ] ) ) {
				$filter_value = sanitize_text_field( wp_unslash( $query_params[ $field_name ] ) );
			}
			$filter_value = is_string( $filter_value ) ? sanitize_text_field( $filter_value ) : '';
			if ( '' === $filter_value ) {
				continue;
			}

			$meta_query[] = array(
				'key'     => 'ada_' . $field_name,
				'value'   => $filter_value,
				'compare' => 'LIKE',
			);
		}

		if ( ! empty( $salary_range ) ) {
			// Parse salary range filter (format: "min-max" or "min+")
			if ( strpos( $salary_range, '+' ) !== false ) {
				$min = intval( str_replace( '+', '', $salary_range ) );
				$max = PHP_INT_MAX;
			} else {
				$parts = explode( '-', $salary_range );
				$min   = isset( $parts[0] ) ? intval( $parts[0] ) : 0;
				$max   = isset( $parts[1] ) ? intval( $parts[1] ) : PHP_INT_MAX;
			}

			add_filter( 'posts_where', array( $this, 'filter_salary_range_where' ), 10, 2 );
			$this->salary_range_min = $min;
			$this->salary_range_max = $max;
		}

		// If salary range filter is active, we need to get all posts first, filter, then paginate
		// Otherwise, use normal pagination
		$use_salary_filter = ! empty( $salary_range );
		
		$query_args = array(
			'post_type'      => 'ada_requisition',
			'post_status'    => 'publish',
			'posts_per_page' => $use_salary_filter ? -1 : $per_page, // Get all if salary filtering
			'paged'          => $use_salary_filter ? 1 : $page,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'meta_query'     => $meta_query,
		);

		// Add search if provided
		if ( ! empty( $search ) ) {
			$query_args['s'] = $search;
		}

		$query = new \WP_Query( $query_args );
		
		// If salary range filtering, manually paginate after filtering
		if ( $use_salary_filter && ! empty( $query->posts ) ) {
			// Filter will be applied in posts_results filter
			// After filtering, manually paginate
			$all_filtered_posts = $query->posts; // Will be filtered by posts_results
			$total_filtered = count( $all_filtered_posts );
			$offset = ( $page - 1 ) * $per_page;
			$query->posts = array_slice( $all_filtered_posts, $offset, $per_page );
			$query->found_posts = $total_filtered;
			$query->post_count = count( $query->posts );
			$query->max_num_pages = ceil( $total_filtered / $per_page );
		}

		$jobs = array();
		foreach ( $query->posts as $requisition ) {
			$description = wp_kses_post( get_post_meta( $requisition->ID, 'ada_job_description', true ) );
			// Strip HTML and limit description length for list view
			$description_excerpt = wp_strip_all_tags( $description );
			if ( strlen( $description_excerpt ) > 200 ) {
				$description_excerpt = substr( $description_excerpt, 0, 200 ) . '...';
			}

			$job_data = array(
				'id'                => $requisition->ID,
				'title'             => get_the_title( $requisition->ID ),
				'description'       => $description,
				'description_excerpt' => $description_excerpt,
				'location'          => get_post_meta( $requisition->ID, 'ada_location', true ),
				'date'              => $requisition->post_date,
			);

			// Add all requisition fields (except job_title and job_description)
			foreach ( $requisition_fields as $field ) {
				$field_name = $field['name'] ?? '';
				if ( $field_name && 'job_title' !== $field_name && 'job_description' !== $field_name ) {
					$job_data[ $field_name ] = get_post_meta( $requisition->ID, 'ada_' . $field_name, true );
				}
			}

			$jobs[] = $job_data;
		}

		$response = rest_ensure_response( $jobs );
		$response->header( 'X-WP-Total', $query->found_posts );
		$response->header( 'X-WP-TotalPages', $query->max_num_pages );

		return $response;
	}

	/**
	 * Get available filter values for jobs
	 *
	 * @param WP_REST_Request $request Request object
	 * @return WP_REST_Response
	 */
	public function get_job_filters( $request ) {
		$requisitions = get_posts( array(
			'post_type'      => 'ada_requisition',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'meta_query'     => array(
				array(
					'key'   => 'ada_requisition_status',
					'value' => 'approved',
				),
			),
		) );

		$requisition_fields = get_option( 'ada_requisition_fields', array() );
		$filters = array();

		// Get unique values for each filterable field
		foreach ( $requisition_fields as $field ) {
			$field_name = $field['name'] ?? '';
			// Skip job_title, job_description, and status fields
			if ( empty( $field_name ) || in_array( $field_name, array( 'job_title', 'job_description' ), true ) ) {
				continue;
			}

			// Special handling for salary_range - use predefined ranges
			if ( 'salary_range' === $field_name ) {
				$filters[ $field_name ] = array(
					'label' => $field['label'] ?? 'Salary Range',
					'values' => array(
						'0-30000' => '0 - 30,000',
						'30001-40000' => '30,001 - 40,000',
						'40001-50000' => '40,001 - 50,000',
						'50001-60000' => '50,001 - 60,000',
						'60001-70000' => '60,001 - 70,000',
						'70001-80000' => '70,001 - 80,000',
						'80001-90000' => '80,001 - 90,000',
						'90001-100000' => '90,001 - 100,000',
						'100001-120000' => '100,001 - 120,000',
						'120001-150000' => '120,001 - 150,000',
						'150001-200000' => '150,001 - 200,000',
						'200001-250000' => '200,001 - 250,000',
						'250001-300000' => '250,001 - 300,000',
						'300001-400000' => '300,001 - 400,000',
						'400001-500000' => '400,001 - 500,000',
						'500001+' => '500,000+',
					),
				);
				continue;
			}

			$values = array();
			foreach ( $requisitions as $requisition ) {
				$value = get_post_meta( $requisition->ID, 'ada_' . $field_name, true );
				if ( ! empty( $value ) && ! in_array( $value, $values, true ) ) {
					$values[] = $value;
				}
			}

			sort( $values );
			$filters[ $field_name ] = array(
				'label' => $field['label'] ?? $field_name,
				'values' => $values,
			);
		}

		return rest_ensure_response( $filters );
	}

	/**
	 * Verify Cloudflare Turnstile token
	 *
	 * @param string $token Turnstile response token
	 * @return bool|WP_Error True if valid, WP_Error if invalid
	 */
	private function verify_turnstile( $token ) {
		$secret_key = get_option( 'ada_turnstile_secret_key', '' );
		
		// If Turnstile is not configured, skip verification
		if ( empty( $secret_key ) ) {
			return true;
		}

		// If token is empty but Turnstile is configured, require it
		if ( empty( $token ) ) {
			return new \WP_Error( 'turnstile_missing', __( 'Security verification required', 'ada-theme' ), array( 'status' => 400 ) );
		}

		// Verify with Cloudflare
		$response = wp_remote_post( 'https://challenges.cloudflare.com/turnstile/v0/siteverify', array(
			'body' => array(
				'secret'   => $secret_key,
				'response' => $token,
			),
		) );

		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'turnstile_error', __( 'Error verifying security token', 'ada-theme' ), array( 'status' => 500 ) );
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( isset( $body['success'] ) && true === $body['success'] ) {
			return true;
		}

		return new \WP_Error( 'turnstile_invalid', __( 'Security verification failed. Please try again.', 'ada-theme' ), array( 'status' => 400 ) );
	}

	/**
	 * Upload resume and create candidate immediately (incomplete application)
	 *
	 * @param WP_REST_Request $request Request object
	 * @return WP_REST_Response
	 */
	public function upload_resume( $request ) {
		// Check if request has files
		$content_type = $request->get_header( 'content-type' );
		if ( strpos( $content_type, 'multipart/form-data' ) === false && empty( $_FILES ) ) {
			return new \WP_Error( 'no_file', __( 'No resume file provided', 'ada-theme' ), array( 'status' => 400 ) );
		}

		// Get data from POST or request body
		$data = array();
		if ( ! empty( $_POST ) ) {
		$data = array_map( 'wp_unslash', $_POST );
		} else {
			// Try to get from request body for multipart/form-data
			$body_params = $request->get_body_params();
			if ( ! empty( $body_params ) ) {
				$data = $body_params;
			}
		}

		// Validate nonce - for public endpoints, also check X-WP-Nonce header
		$nonce = '';
		if ( isset( $data['nonce'] ) ) {
			$nonce = $data['nonce'];
		} elseif ( $request->get_header( 'X-WP-Nonce' ) ) {
			$nonce = $request->get_header( 'X-WP-Nonce' );
		}

		// For logged-in users, require nonce; for public users, nonce is completely optional
		if ( is_user_logged_in() ) {
			if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new \WP_Error( 'invalid_nonce', __( 'Invalid security token', 'ada-theme' ), array( 'status' => 403 ) );
			}
		} else {
			// For public users, nonce is optional - if provided and valid, use it; otherwise skip validation
			// This allows public job application forms to work without requiring nonce
			// Security is handled by same-site checks in permission callback and Turnstile (if configured)
		}

		// Verify Turnstile (only if configured)
		$turnstile_token = isset( $data['cf-turnstile-response'] ) ? sanitize_text_field( $data['cf-turnstile-response'] ) : '';
		$turnstile_verify = $this->verify_turnstile( $turnstile_token );
		if ( is_wp_error( $turnstile_verify ) ) {
			return $turnstile_verify;
		}

		// Get requisition ID (optional if candidate_id is provided)
		$requisition_id = isset( $data['requisition_id'] ) ? absint( $data['requisition_id'] ) : 0;
		$candidate_id   = isset( $data['candidate_id'] ) ? absint( $data['candidate_id'] ) : 0;
		$form_session_key = isset( $data['form_session_key'] ) ? sanitize_text_field( $data['form_session_key'] ) : '';
		if ( empty( $form_session_key ) && ! empty( $_POST['form_session_key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$form_session_key = sanitize_text_field( wp_unslash( $_POST['form_session_key'] ) );
		}

		$can_edit_staff = current_user_can( 'edit_ada_candidates' ) || current_user_can( 'manage_options' );

		// Public callers may only target a candidate they started (session key) or create a new incomplete one.
		if ( $candidate_id && ! $can_edit_staff ) {
			$candidate_post = get_post( $candidate_id );
			if ( ! $candidate_post || 'ada_candidate' !== $candidate_post->post_type ) {
				return new \WP_Error( 'invalid_candidate', __( 'Invalid candidate ID', 'ada-theme' ), array( 'status' => 400 ) );
			}

			$stored_session = get_post_meta( $candidate_id, 'ada_form_session_key', true );
			$is_incomplete  = (bool) get_post_meta( $candidate_id, 'ada_application_incomplete', true );

			if ( ! $is_incomplete || empty( $form_session_key ) || ! hash_equals( (string) $stored_session, (string) $form_session_key ) ) {
				return new \WP_Error( 'forbidden_candidate', __( 'You cannot update this candidate.', 'ada-theme' ), array( 'status' => 403 ) );
			}
		}

		// If candidate_id is provided, get all their requisitions
		$requisition_ids = array();
		if ( $candidate_id ) {
			$requisitions = \AdaTheme\ATS\Models\Candidate::get_requisitions( $candidate_id );
			$requisition_ids = array_column( $requisitions, 'id' );

			if ( ! empty( $requisition_ids ) && ! $requisition_id ) {
				// Use the first requisition for validation
				$requisition_id = $requisition_ids[0];
			}
		}
		
		// Validate requisition if provided
		if ( $requisition_id ) {
			$requisition = get_post( $requisition_id );
			if ( ! $requisition || 'ada_requisition' !== $requisition->post_type ) {
				return new \WP_Error( 'invalid_requisition', __( 'Invalid requisition', 'ada-theme' ), array( 'status' => 400 ) );
			}

			$requisition_status = get_post_meta( $requisition_id, 'ada_requisition_status', true );
			if ( 'approved' !== $requisition_status && 'approved_unposted' !== $requisition_status ) {
				return new \WP_Error( 'requisition_not_approved', __( 'This position is not currently accepting applications', 'ada-theme' ), array( 'status' => 400 ) );
			}
		} elseif ( ! $candidate_id ) {
			// Require either requisition_id or candidate_id
			return new \WP_Error( 'missing_requisition', __( 'Requisition ID or Candidate ID is required', 'ada-theme' ), array( 'status' => 400 ) );
		}

		// Handle file upload
		if ( empty( $_FILES['resume'] ) || $_FILES['resume']['error'] !== UPLOAD_ERR_OK ) {
			return new \WP_Error( 'upload_error', __( 'Error uploading resume file', 'ada-theme' ), array( 'status' => 400 ) );
		}

		// Validate file type (MIME type)
		$allowed_types = array( 'application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' );
		$file_type = $_FILES['resume']['type'];
		if ( ! in_array( $file_type, $allowed_types, true ) ) {
			return new \WP_Error( 'invalid_file_type', __( 'Invalid file type. Please upload a PDF or Word document.', 'ada-theme' ), array( 'status' => 400 ) );
		}

		// Validate file extension (additional security - MIME types can be spoofed)
		$file_name = $_FILES['resume']['name'];
		$file_ext = strtolower( pathinfo( $file_name, PATHINFO_EXTENSION ) );
		$allowed_extensions = array( 'pdf', 'doc', 'docx' );
		if ( ! in_array( $file_ext, $allowed_extensions, true ) ) {
			return new \WP_Error( 'invalid_file_extension', __( 'Invalid file extension. Only PDF and Word documents are allowed.', 'ada-theme' ), array( 'status' => 400 ) );
		}

		// Validate file size (max 5MB)
		if ( $_FILES['resume']['size'] > 5 * 1024 * 1024 ) {
			return new \WP_Error( 'file_too_large', __( 'File size exceeds 5MB limit', 'ada-theme' ), array( 'status' => 400 ) );
		}

		// Upload into private resume storage
		$upload = \AdaTheme\ATS\ResumeStorage::handle_upload( $_FILES['resume'] );
		if ( is_wp_error( $upload ) ) {
			return $upload;
		}

		$resume_path    = $upload['file'];
		$resume_relative = $upload['relative_path'];

		// Parse resume (PDF or Word)
		$parsed_data  = array();
		$contact_info = array();
		$skills       = array();

		$parsed_data = \AdaTheme\ATS\ResumeParser::parse_resume( $resume_path, $file_type );
		if ( ! empty( $parsed_data['success'] ) ) {
			$contact_info = $parsed_data['contact_info'];
			$skills       = $parsed_data['skills'];
		}

		// Check if candidate_id was provided (from candidate details page)
		$is_new = false;
		
		// Get form session key from upload
		$form_session_key = isset( $data['form_session_key'] ) ? sanitize_text_field( $data['form_session_key'] ) : '';
		
		if ( ! $candidate_id ) {
			// FIRST: Check for session key match (highest priority)
			if ( ! empty( $form_session_key ) && $requisition_id ) {
				$session_key_match = \AdaTheme\ATS\Models\Candidate::find_by_session_key( $form_session_key, $requisition_id );
				if ( $session_key_match ) {
					$is_incomplete = get_post_meta( $session_key_match, 'ada_application_incomplete', true );
					if ( $is_incomplete ) {
						$candidate_id = $session_key_match;
					}
				}
			}

			// Email-based incomplete matching is staff-only. Anonymous callers must use session key
			// so a guessed email cannot take over another applicant's incomplete record.
			if ( $can_edit_staff ) {
				// SECOND: Incomplete candidate with same email for this requisition
				if ( ! $candidate_id && $requisition_id && ! empty( $contact_info['email'] ) ) {
					$duplicate = \AdaTheme\ATS\Models\Candidate::find_duplicate_for_requisition(
						$contact_info['email'],
						! empty( $contact_info['name'] ) ? $contact_info['name'] : '',
						$requisition_id
					);
					if ( $duplicate && get_post_meta( $duplicate, 'ada_application_incomplete', true ) ) {
						$candidate_id = $duplicate;
					}
				}

				// THIRD: Global incomplete email match
				if ( ! $candidate_id && ! empty( $contact_info['email'] ) ) {
					$duplicate = \AdaTheme\ATS\Models\Candidate::find_duplicate( $contact_info['email'] );
					if ( $duplicate && get_post_meta( $duplicate, 'ada_application_incomplete', true ) ) {
						$candidate_id = $duplicate;
					}
				}
			}

		} else {
			// Verify candidate exists
			$candidate = get_post( $candidate_id );
			if ( ! $candidate || 'ada_candidate' !== $candidate->post_type ) {
				if ( ! empty( $resume_path ) && file_exists( $resume_path ) ) {
					wp_delete_file( $resume_path );
				}
				return new \WP_Error( 'invalid_candidate', __( 'Invalid candidate ID', 'ada-theme' ), array( 'status' => 400 ) );
			}
		}

		// Enforce limits before creating a candidate or storing the resume.
		// Continuing an incomplete draft is allowed here; the cap is checked again on submit.
		$continuing_incomplete = $candidate_id && get_post_meta( $candidate_id, 'ada_application_incomplete', true );
		if ( ! $continuing_incomplete ) {
			$limit_email = '';
			if ( ! empty( $data['email'] ) ) {
				$limit_email = $data['email'];
			} elseif ( ! empty( $contact_info['email'] ) ) {
				$limit_email = $contact_info['email'];
			} elseif ( $candidate_id ) {
				$limit_email = get_post_meta( $candidate_id, 'ada_email', true );
			}

			$limit_requisition_id = $requisition_id;
			if ( ! $limit_requisition_id && $candidate_id ) {
				$linked_requisitions  = \AdaTheme\ATS\Models\Candidate::get_linked_requisition_ids( $candidate_id );
				$limit_requisition_id = ! empty( $linked_requisitions ) ? $linked_requisitions[0] : 0;
			}

			$limit_block = $this->guard_public_application_limits( $limit_email, $limit_requisition_id );
			if ( is_wp_error( $limit_block ) ) {
				if ( ! empty( $resume_path ) && file_exists( $resume_path ) ) {
					wp_delete_file( $resume_path );
				}
				return $limit_block;
			}
		}

		// Create new candidate if not found
		if ( ! $candidate_id ) {
			$candidate_name = ! empty( $contact_info['name'] ) ? $contact_info['name'] : __( 'Incomplete Application', 'ada-theme' );

			$candidate_id = wp_insert_post( array(
				'post_type'   => 'ada_candidate',
				'post_status' => 'publish',
				'post_title'  => sanitize_text_field( $candidate_name ),
			) );

			if ( is_wp_error( $candidate_id ) ) {
				if ( ! empty( $resume_path ) && file_exists( $resume_path ) ) {
					wp_delete_file( $resume_path );
				}
				return $candidate_id;
			}

			$is_new = true;
		}

		// Replace prior resume (if any), then store private path (never a public URL)
		if ( ! $is_new ) {
			\AdaTheme\ATS\ResumeStorage::delete_for_candidate( $candidate_id );
		}
		\AdaTheme\ATS\ResumeStorage::set_path_meta( $candidate_id, $resume_relative );

		// Store parsed resume data (always store if we have text, even if extraction failed)
		if ( $parsed_data['success'] && ! empty( $parsed_data['cleaned_text'] ) ) {
			update_post_meta( $candidate_id, 'ada_parsed_resume_text', wp_kses_post( $parsed_data['cleaned_text'] ) );
			update_post_meta( $candidate_id, 'ada_resume_parsed', true );
		} elseif ( ! empty( $parsed_data['raw_text'] ) ) {
			// If we have raw text but extraction failed, store raw text
			update_post_meta( $candidate_id, 'ada_parsed_resume_text', wp_kses_post( $parsed_data['raw_text'] ) );
			update_post_meta( $candidate_id, 'ada_resume_parsed', true );
		}

		// Auto-fill contact information if extracted
		if ( ! empty( $contact_info['email'] ) ) {
			update_post_meta( $candidate_id, 'ada_email', \AdaTheme\ATS\Models\Candidate::normalize_application_email( $contact_info['email'] ) );
		}
		if ( ! empty( $contact_info['phone'] ) ) {
			update_post_meta( $candidate_id, 'ada_phone', sanitize_text_field( $contact_info['phone'] ) );
		}
		if ( ! empty( $contact_info['name'] ) && $is_new ) {
			wp_update_post( array(
				'ID' => $candidate_id,
				'post_title' => sanitize_text_field( $contact_info['name'] ),
			) );
		}

		// Add skills as tags
		if ( ! empty( $skills ) ) {
			$existing_tags = \AdaTheme\ATS\Models\Candidate::get_tags( $candidate_id );
			$all_tags = array_unique( array_merge( $existing_tags, $skills ) );
			\AdaTheme\ATS\Models\Candidate::set_tags( $candidate_id, $all_tags );
		}

		// Link to requisition(s) if provided
		if ( $requisition_id ) {
			// If candidate already exists and has requisitions, add this one if not already linked
			if ( ! $is_new ) {
				\AdaTheme\ATS\Models\Candidate::add_requisition( $candidate_id, $requisition_id );
			} else {
				// For new candidates, set as primary requisition
				update_post_meta( $candidate_id, 'ada_requisition_id', $requisition_id );
			}
		} elseif ( ! empty( $requisition_ids ) ) {
			// Link to all candidate's requisitions
			foreach ( $requisition_ids as $req_id ) {
				\AdaTheme\ATS\Models\Candidate::add_requisition( $candidate_id, $req_id );
			}
		}

		// Mark as incomplete application (public resume-first flow only).
		// Staff uploads on an existing candidate should not force the record incomplete.
		if ( ! $can_edit_staff || $is_new || get_post_meta( $candidate_id, 'ada_application_incomplete', true ) ) {
			update_post_meta( $candidate_id, 'ada_application_complete', false );
			update_post_meta( $candidate_id, 'ada_application_incomplete', true );
		}

		// Store form session key if provided (for matching incomplete with complete application)
		if ( ! empty( $form_session_key ) ) {
			update_post_meta( $candidate_id, 'ada_form_session_key', $form_session_key );
		}

		// Set initial status only for new candidates (not when updating existing candidate)
		// Use first available status (step 1) instead of hardcoded 'review'
		if ( $is_new ) {
			$first_status = \AdaTheme\ATS\Models\Candidate::get_first_status();
			if ( $first_status ) {
				wp_set_object_terms( $candidate_id, $first_status, 'ada_candidate_status' );
				update_post_meta( $candidate_id, 'ada_status', $first_status );
			}
		}

		// Resume upload event (incomplete is a live status badge, not permanent timeline wording).
		// Stored on the global timeline; get_timeline() merges it when viewing a requisition.
		\AdaTheme\ATS\Models\Candidate::add_timeline_event(
			$candidate_id,
			'resume_uploaded',
			0,
			__( 'Resume uploaded', 'ada-theme' )
		);

		// Get application fields for response
		$application_fields = get_option( 'ada_application_fields', array() );
		$detected_fields = array();
		foreach ( $application_fields as $field ) {
			$detected_fields[] = array(
				'name'  => $field['name'] ?? '',
				'label' => $field['label'] ?? $field['name'] ?? '',
			);
		}

		return rest_ensure_response( array(
			'success'            => true,
			'candidate_id'       => $candidate_id,
			'contact_info'       => $contact_info,
			'skills'             => $skills,
			'parsed'             => $parsed_data['success'] ?? false,
			'parse_error'        => isset( $parsed_data['error'] ) ? $parsed_data['error'] : null,
			'detected_fields'    => $detected_fields,
			'extraction_details' => array(
				'has_name'  => ! empty( $contact_info['name'] ),
				'has_email' => ! empty( $contact_info['email'] ),
				'has_phone' => ! empty( $contact_info['phone'] ),
				'skills_count' => count( $skills ),
				'has_text'     => ! empty( $parsed_data['cleaned_text'] ) || ! empty( $parsed_data['raw_text'] ),
			),
		) );
	}

	/**
	 * Submit complete application
	 *
	 * @param WP_REST_Request $request Request object
	 * @return WP_REST_Response
	 */
	public function submit_application( $request ) {
		// Parse body first; resume files are uploaded only after validation succeeds.
		$content_type = $request->get_header( 'content-type' );
		$parsed_data  = array();
		$contact_info = array();
		$skills       = array();
		$uploaded_relative = '';

		if ( ( is_string( $content_type ) && false !== strpos( $content_type, 'multipart/form-data' ) ) || ! empty( $_FILES ) ) {
			$data = $request->get_body_params();
			if ( empty( $data ) ) {
				$data = array_map( 'wp_unslash', $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			}
			if ( isset( $data['knockout_answers'] ) && is_string( $data['knockout_answers'] ) ) {
				$data['knockout_answers'] = json_decode( $data['knockout_answers'], true );
			}
		} else {
			$data = $request->get_json_params();
		}

		if ( ! is_array( $data ) ) {
			$data = array();
		}

		// Validate nonce - for public endpoints, also check X-WP-Nonce header and $_POST
		$nonce = '';
		if ( isset( $data['nonce'] ) ) {
			$nonce = $data['nonce'];
		} elseif ( ! empty( $_POST['nonce'] ) ) {
			// For multipart/form-data, check $_POST directly
			$nonce = sanitize_text_field( wp_unslash( $_POST['nonce'] ) );
		} elseif ( $request->get_header( 'X-WP-Nonce' ) ) {
			$nonce = $request->get_header( 'X-WP-Nonce' );
		}

		// For logged-in users, require nonce; for public users, nonce is optional but recommended
		if ( is_user_logged_in() ) {
			if ( empty( $nonce ) || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
				error_log( 'Ada REST API: Invalid nonce for logged-in user. Nonce provided: ' . ( ! empty( $nonce ) ? 'Yes' : 'No' ) );
			return new \WP_Error( 'invalid_nonce', __( 'Invalid security token', 'ada-theme' ), array( 'status' => 403 ) );
			}
		} else {
			// For public users, if nonce is provided, verify it; otherwise allow (for development/testing)
			if ( ! empty( $nonce ) ) {
				$nonce_valid = wp_verify_nonce( $nonce, 'wp_rest' );
				if ( ! $nonce_valid ) {
					error_log( 'Ada REST API: Invalid nonce for public user. Nonce: ' . substr( $nonce, 0, 10 ) . '...' );
					error_log( 'Ada REST API: Request data keys: ' . implode( ', ', array_keys( $data ) ) );
					error_log( 'Ada REST API: $_POST keys: ' . implode( ', ', array_keys( $_POST ) ) );
					return new \WP_Error( 'invalid_nonce', __( 'Invalid security token', 'ada-theme' ), array( 'status' => 403 ) );
				}
			} else {
				error_log( 'Ada REST API: No nonce provided for public user (allowed for same-site requests)' );
			}
		}

		// Verify Turnstile
		$turnstile_token = isset( $data['cf-turnstile-response'] ) ? sanitize_text_field( $data['cf-turnstile-response'] ) : '';
		$turnstile_verify = $this->verify_turnstile( $turnstile_token );
		if ( is_wp_error( $turnstile_verify ) ) {
			return $turnstile_verify;
		}

		// Validate required fields
		if ( empty( $data['name'] ) || empty( $data['email'] ) ) {
			return new \WP_Error( 'missing_fields', __( 'Name and email are required', 'ada-theme' ), array( 'status' => 400 ) );
		}

		// Validate email format
		if ( ! is_email( $data['email'] ) ) {
			return new \WP_Error( 'invalid_email', __( 'Invalid email address', 'ada-theme' ), array( 'status' => 400 ) );
		}

		// Validate requisition exists and is approved (need this before duplicate check)
		$requisition_id = isset( $data['requisition_id'] ) ? absint( $data['requisition_id'] ) : 0;
		if ( $requisition_id ) {
			$requisition = get_post( $requisition_id );
			if ( ! $requisition || 'ada_requisition' !== $requisition->post_type ) {
				return new \WP_Error( 'invalid_requisition', __( 'Invalid requisition', 'ada-theme' ), array( 'status' => 400 ) );
			}

			$requisition_status = get_post_meta( $requisition_id, 'ada_requisition_status', true );
			// Only 'approved' status can accept applications (not 'approved_unposted', 'closed', etc.)
			if ( 'approved' !== $requisition_status ) {
				if ( 'closed' === $requisition_status ) {
					return new \WP_Error( 'requisition_closed', __( 'This position is closed and no longer accepting applications', 'ada-theme' ), array( 'status' => 400 ) );
				} elseif ( 'approved_unposted' === $requisition_status ) {
					return new \WP_Error( 'requisition_not_posted', __( 'This position is not currently accepting applications', 'ada-theme' ), array( 'status' => 400 ) );
				} else {
				return new \WP_Error( 'requisition_not_approved', __( 'This position is not currently accepting applications', 'ada-theme' ), array( 'status' => 400 ) );
				}
			}

			// Check knock-out questions (but don't block submission - handle rejection after submission)
			$knockout_answers = isset( $data['knockout_answers'] ) ? $data['knockout_answers'] : array();
			$failed_questions = \AdaTheme\Requisitions\Controllers\KnockOutQuestions::check_questions( $requisition_id, $knockout_answers );
		} else {
			$failed_questions = false;
		}

		$form_session_key = '';
		if ( ! empty( $data['form_session_key'] ) ) {
			$form_session_key = sanitize_text_field( $data['form_session_key'] );
		} elseif ( ! empty( $_POST['form_session_key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$form_session_key = sanitize_text_field( wp_unslash( $_POST['form_session_key'] ) );
		}

		$candidate_id  = isset( $data['candidate_id'] ) ? absint( $data['candidate_id'] ) : 0;
		$is_incomplete = false;

		// Resume incomplete applications via session key, then incomplete email+req match.
		if ( ! $candidate_id && $requisition_id && ! empty( $form_session_key ) ) {
			$session_match = \AdaTheme\ATS\Models\Candidate::find_by_session_key( $form_session_key, $requisition_id );
			if ( $session_match && get_post_meta( $session_match, 'ada_application_incomplete', true ) ) {
				$candidate_id  = (int) $session_match;
				$is_incomplete = true;
			}
		}

		if ( ! $candidate_id && $requisition_id && ! empty( $data['email'] ) ) {
			$duplicate = \AdaTheme\ATS\Models\Candidate::find_duplicate_for_requisition(
				$data['email'],
				isset( $data['name'] ) ? $data['name'] : '',
				$requisition_id
			);
			if ( $duplicate && get_post_meta( $duplicate, 'ada_application_incomplete', true ) ) {
				$candidate_id  = (int) $duplicate;
				$is_incomplete = true;
			}
		}

		// If a candidate_id was supplied, only continue with incomplete apps (or staff editors).
		if ( $candidate_id ) {
			$candidate_post = get_post( $candidate_id );
			if ( ! $candidate_post || 'ada_candidate' !== $candidate_post->post_type ) {
				return new \WP_Error( 'invalid_candidate', __( 'Invalid candidate ID', 'ada-theme' ), array( 'status' => 400 ) );
			}

			$is_incomplete = (bool) get_post_meta( $candidate_id, 'ada_application_incomplete', true );
			$can_edit_staff = current_user_can( 'edit_ada_candidates' ) || current_user_can( 'manage_options' );

			if ( ! $is_incomplete && ! $can_edit_staff ) {
				// Do not let the public overwrite a completed application via guessed IDs.
				$candidate_id  = 0;
				$is_incomplete = false;
			} elseif ( $is_incomplete && ! $can_edit_staff ) {
				$stored_session = get_post_meta( $candidate_id, 'ada_form_session_key', true );
				if ( empty( $form_session_key ) || ! hash_equals( (string) $stored_session, (string) $form_session_key ) ) {
					$candidate_id  = 0;
					$is_incomplete = false;
				}
			}
		}

		// Enforce one application per job and the optional active-application cap
		// before storing a resume or creating a candidate.
		if ( $requisition_id && ! empty( $data['email'] ) ) {
			$limit_block = $this->guard_public_application_limits( $data['email'], $requisition_id );
			if ( is_wp_error( $limit_block ) ) {
				return $limit_block;
			}
		}

		// Upload resume only after all request validation (avoids orphan files).
		if ( ! empty( $_FILES['resume'] ) && UPLOAD_ERR_OK === $_FILES['resume']['error'] ) {
			$allowed_types = array( 'application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' );
			$file_type     = $_FILES['resume']['type'];
			$file_ext      = strtolower( pathinfo( $_FILES['resume']['name'], PATHINFO_EXTENSION ) );
			$allowed_ext   = array( 'pdf', 'doc', 'docx' );

			if ( in_array( $file_type, $allowed_types, true )
				&& in_array( $file_ext, $allowed_ext, true )
				&& $_FILES['resume']['size'] <= 5 * 1024 * 1024 ) {
				$upload = \AdaTheme\ATS\ResumeStorage::handle_upload( $_FILES['resume'] );
				if ( ! is_wp_error( $upload ) ) {
					$uploaded_relative = $upload['relative_path'];
					$parsed_data       = \AdaTheme\ATS\ResumeParser::parse_resume( $upload['file'], $file_type );
					if ( ! empty( $parsed_data['success'] ) ) {
						$contact_info = isset( $parsed_data['contact_info'] ) ? $parsed_data['contact_info'] : array();
						$skills       = isset( $parsed_data['skills'] ) ? $parsed_data['skills'] : array();
					}
				}
			}
		}

		if ( ! $candidate_id ) {
			$candidate_id = wp_insert_post( array(
				'post_type'   => 'ada_candidate',
				'post_status' => 'publish',
				'post_title'  => sanitize_text_field( $data['name'] ),
			) );

			if ( is_wp_error( $candidate_id ) ) {
				if ( ! empty( $uploaded_relative ) ) {
					$orphan = \AdaTheme\ATS\ResumeStorage::relative_to_absolute( $uploaded_relative );
					if ( $orphan ) {
						wp_delete_file( $orphan );
					}
				}
				return $candidate_id;
			}
		} else {
			// Update existing incomplete candidate
			wp_update_post( array(
				'ID'         => $candidate_id,
				'post_title' => sanitize_text_field( $data['name'] ),
			) );
		}

		// Store application data with proper sanitization
		$field_mapping = array(
			'email'        => 'sanitize_email',
			'phone'        => 'sanitize_text_field',
			'cover_letter' => 'wp_kses_post', // Allow HTML for formatted text
		);

		// Internal meta keys must never be client-writable (path injection / status overwrite).
		$reserved_keys = array(
			'nonce',
			'requisition_id',
			'requisition_ids',
			'candidate_id',
			'name',
			'knockout_answers',
			'cf-turnstile-response',
			'form_session_key',
			'resume_url',
			'resume_path',
			'resume_relative_path',
			'resume_parsed',
			'parsed_resume_text',
			'parsed_resume_sections',
			'application_incomplete',
			'application_complete',
			'status',
			'tags',
			'timeline',
			'notes',
			'rating',
			'assigned_recruiter',
		);

		foreach ( $data as $key => $value ) {
			$key = (string) $key;
			if ( in_array( $key, $reserved_keys, true ) ) {
				continue;
			}

			// Check if value contains HTML (from Quill editor)
			$is_html = ( is_string( $value ) && ( strpos( $value, '<' ) !== false || strpos( $value, '&lt;' ) !== false ) );

			if ( $is_html ) {
				$sanitized_value = wp_kses_post( $value );
			} else {
				$sanitize_func   = $field_mapping[ $key ] ?? 'sanitize_text_field';
				$sanitized_value = call_user_func( $sanitize_func, $value );
			}

			update_post_meta( $candidate_id, 'ada_' . sanitize_key( $key ), $sanitized_value );
		}

		if ( ! empty( $data['email'] ) ) {
			update_post_meta( $candidate_id, 'ada_email', \AdaTheme\ATS\Models\Candidate::normalize_application_email( $data['email'] ) );
		}

		// Link to requisition (use add_requisition to handle multiple requisitions)
		if ( $requisition_id ) {
			\AdaTheme\ATS\Models\Candidate::add_requisition( $candidate_id, $requisition_id );
		}

		// Store private resume path from the server-side upload only (never from client input).
		if ( ! empty( $uploaded_relative ) ) {
			\AdaTheme\ATS\ResumeStorage::delete_for_candidate( $candidate_id );
			\AdaTheme\ATS\ResumeStorage::set_path_meta( $candidate_id, $uploaded_relative );
		}

		// Store parsed resume data if it was parsed earlier
		if ( ! empty( $parsed_data['success'] ) ) {
			// Store parsed resume text
			if ( ! empty( $parsed_data['cleaned_text'] ) ) {
				update_post_meta( $candidate_id, 'ada_parsed_resume_text', wp_kses_post( $parsed_data['cleaned_text'] ) );
			} elseif ( ! empty( $parsed_data['raw_text'] ) ) {
				update_post_meta( $candidate_id, 'ada_parsed_resume_text', wp_kses_post( $parsed_data['raw_text'] ) );
			}
			update_post_meta( $candidate_id, 'ada_resume_parsed', true );
			
			// Auto-fill contact information if extracted and fields are empty
			if ( ! empty( $contact_info['email'] ) ) {
				$existing_email = get_post_meta( $candidate_id, 'ada_email', true );
				if ( empty( $existing_email ) ) {
					update_post_meta( $candidate_id, 'ada_email', \AdaTheme\ATS\Models\Candidate::normalize_application_email( $contact_info['email'] ) );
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
				$existing_tags = \AdaTheme\ATS\Models\Candidate::get_tags( $candidate_id );
				$all_tags = array_unique( array_merge( $existing_tags, $skills ) );
				\AdaTheme\ATS\Models\Candidate::set_tags( $candidate_id, $all_tags );
			}
		}

		// Mark as complete application
		update_post_meta( $candidate_id, 'ada_application_complete', true );
		update_post_meta( $candidate_id, 'ada_application_incomplete', false );

		// Soften prior "incomplete application" resume notes now that the form was finished.
		\AdaTheme\ATS\Models\Candidate::clear_incomplete_resume_notes( $candidate_id, $requisition_id );
		
		// Store form session key if provided (for tracking)
		if ( ! empty( $form_session_key ) ) {
			update_post_meta( $candidate_id, 'ada_form_session_key', $form_session_key );
		}

		// Handle knockout questions - set status to rejected if they failed
		if ( false !== $failed_questions && ! empty( $failed_questions ) && $requisition_id ) {
			// Set status to rejected for this requisition (find rejected status by name or use last status)
			$rejected_status = \AdaTheme\ATS\Models\Candidate::get_rejected_status();
			if ( $rejected_status ) {
				\AdaTheme\ATS\Models\Candidate::set_status( $candidate_id, $rejected_status, $requisition_id );
			}
			
			// Build detailed timeline message for each failed question
			$timeline_messages = array();
			foreach ( $failed_questions as $failed ) {
				$question_text = isset( $failed['question'] ) ? $failed['question'] : __( 'Unknown question', 'ada-theme' );
				$applicant_answer = isset( $failed['applicant_answer'] ) ? $failed['applicant_answer'] : __( 'No answer', 'ada-theme' );
				$timeline_messages[] = sprintf(
					__( 'Rejected due to answering "%s" to the knockout question "%s"', 'ada-theme' ),
					esc_html( $applicant_answer ),
					esc_html( $question_text )
				);
			}
			
			$timeline_message = implode( '. ', $timeline_messages );
			\AdaTheme\ATS\Models\Candidate::add_timeline_event( 
				$candidate_id, 
				'knockout_failed', 
				0, 
				$timeline_message,
				$requisition_id
			);
		} else {
			// Persist per-requisition status when missing. Do not use get_status() here —
			// it falls back to the first slug even when meta was never written.
			if ( $requisition_id ) {
				$stored_status = get_post_meta( $candidate_id, 'ada_status_requisition_' . $requisition_id, true );
				if ( '' === (string) $stored_status ) {
					$first_status = \AdaTheme\ATS\Models\Candidate::get_first_status();
					if ( $first_status ) {
						\AdaTheme\ATS\Models\Candidate::set_status( $candidate_id, $first_status, $requisition_id );
					}
				}
			}
		}

		// Add timeline event
		if ( $is_incomplete ) {
			// Check if candidate was created on the same day
			$candidate_post = get_post( $candidate_id );
			$created_same_day = false;
			
			if ( $candidate_post && isset( $candidate_post->post_date ) ) {
				$created_date = date( 'Y-m-d', strtotime( $candidate_post->post_date ) );
				$current_date = date( 'Y-m-d', current_time( 'timestamp' ) );
				$created_same_day = ( $created_date === $current_date );
			}
			
			// If created same day, just say "Application completed", otherwise mention it was incomplete
			$timeline_message = $created_same_day 
				? __( 'Application completed', 'ada-theme' )
				: __( 'Application completed (was incomplete)', 'ada-theme' );
			
			\AdaTheme\ATS\Models\Candidate::add_timeline_event( 
				$candidate_id, 
				'application_completed', 
				0, 
				$timeline_message,
				$requisition_id
			);
		} else {
			\AdaTheme\ATS\Models\Candidate::add_timeline_event( 
				$candidate_id, 
				'application_submitted', 
				0, 
				__( 'Application submitted via embed form', 'ada-theme' ),
				$requisition_id
			);
		}

		return rest_ensure_response( array(
			'success' => true,
			'id'      => $candidate_id,
		) );
	}

	/**
	 * Submit requisition
	 *
	 * @param WP_REST_Request $request Request object
	 * @return WP_REST_Response
	 */
	public function submit_requisition( $request ) {
		// Get data from JSON body or form data
		$data = $request->get_json_params();
		if ( empty( $data ) ) {
			$data = $request->get_body_params();
		}

		// Validate required fields
		if ( empty( $data['job_title'] ) ) {
			return new \WP_Error( 'missing_field', __( 'Job title is required', 'ada-theme' ), array( 'status' => 400 ) );
		}

		$requisition_id = wp_insert_post( array(
			'post_type'   => 'ada_requisition',
			'post_status' => 'publish',
			'post_title'  => sanitize_text_field( $data['job_title'] ),
		) );

		if ( is_wp_error( $requisition_id ) ) {
			return $requisition_id;
		}

		// Store requisition data with proper sanitization
		$field_mapping = array(
			'job_description' => 'wp_kses_post', // Allow HTML for formatted text
			'location'        => 'sanitize_text_field',
			'department'      => 'sanitize_text_field',
			'salary_range'    => 'sanitize_text_field',
		);

		foreach ( $data as $key => $value ) {
			if ( 'job_title' === $key || 'requisition_id' === $key ) {
				continue; // Already handled
			}

			// Check if value contains HTML (from Quill editor)
			$is_html = ( strpos( $value, '<' ) !== false || strpos( $value, '&lt;' ) !== false );
			
			if ( $is_html ) {
				// Sanitize HTML content - allow safe tags
				$sanitized_value = wp_kses_post( $value );
			} else {
				$sanitize_func = $field_mapping[ $key ] ?? 'sanitize_text_field';
				$sanitized_value = call_user_func( $sanitize_func, $value );
			}
			
			update_post_meta( $requisition_id, 'ada_' . sanitize_key( $key ), $sanitized_value );
		}

		// Set status to pending
		update_post_meta( $requisition_id, 'ada_requisition_status', 'pending' );
		wp_set_object_terms( $requisition_id, 'pending', 'ada_requisition_status' );

		// Send notification to approvers
		$this->notify_requisition_submitted( $requisition_id );

		return rest_ensure_response( array(
			'success' => true,
			'id'      => $requisition_id,
		) );
	}

	/**
	 * Approve requisition
	 *
	 * @param WP_REST_Request $request Request object
	 * @return WP_REST_Response
	 */
	public function approve_requisition( $request ) {
		$data = $request->get_json_params();
		$requisition_id = absint( $data['requisition_id'] ?? 0 );
		$recruiter_id   = absint( $data['recruiter_id'] ?? 0 );

		if ( ! $requisition_id ) {
			return new \WP_Error( 'invalid_id', __( 'Invalid requisition ID', 'ada-theme' ), array( 'status' => 400 ) );
		}

		// Verify requisition exists
		$requisition = get_post( $requisition_id );
		if ( ! $requisition || 'ada_requisition' !== $requisition->post_type ) {
			return new \WP_Error( 'requisition_not_found', __( 'Requisition not found', 'ada-theme' ), array( 'status' => 404 ) );
		}

		// Validate recruiter if provided
		if ( $recruiter_id ) {
			$recruiter = get_userdata( $recruiter_id );
			if ( ! $recruiter || ! in_array( 'ada_recruiter', $recruiter->roles, true ) ) {
				return new \WP_Error( 'invalid_recruiter', __( 'Invalid recruiter', 'ada-theme' ), array( 'status' => 400 ) );
			}
		}

		update_post_meta( $requisition_id, 'ada_requisition_status', 'approved' );
		if ( $recruiter_id ) {
			update_post_meta( $requisition_id, 'ada_assigned_recruiter', $recruiter_id );
			
		// Notify recruiter
		$recruiter = get_userdata( $recruiter_id );
		if ( $recruiter ) {
			$template = \AdaTheme\Utils\EmailTemplates::get_template( 'requisition_assigned' );
			$subject = \AdaTheme\Utils\EmailTemplates::replace_placeholders( $template['subject'], array(
				'requisition_title' => get_the_title( $requisition_id ),
			) );
			$body = \AdaTheme\Utils\EmailTemplates::replace_placeholders( $template['body'], array(
				'requisition_title' => get_the_title( $requisition_id ),
			) );
			
			$headers = array();
			if ( 'html' === $template['type'] ) {
				$headers[] = 'Content-Type: text/html; charset=UTF-8';
			} else {
				$headers[] = 'Content-Type: text/plain; charset=UTF-8';
			}
			
			wp_mail( $recruiter->user_email, $subject, $body, $headers );
		}
		}
		wp_set_object_terms( $requisition_id, 'approved', 'ada_requisition_status' );

		return rest_ensure_response( array( 'success' => true ) );
	}

	/**
	 * Update candidate status
	 *
	 * @param WP_REST_Request $request Request object
	 * @return WP_REST_Response
	 */
	public function update_candidate_status( $request ) {
		$data = $request->get_json_params();
		$candidate_id = absint( $data['candidate_id'] ?? 0 );
		$status       = sanitize_text_field( $data['status'] ?? '' );

		if ( ! $candidate_id || ! $status ) {
			return new \WP_Error( 'invalid_data', __( 'Invalid data', 'ada-theme' ), array( 'status' => 400 ) );
		}

		// Validate status against allowed values (use configured statuses, not hardcoded)
		$allowed_statuses = \AdaTheme\ATS\Models\Candidate::get_all_status_slugs();
		if ( ! in_array( $status, $allowed_statuses, true ) ) {
			return new \WP_Error( 'invalid_status', __( 'Invalid status', 'ada-theme' ), array( 'status' => 400 ) );
		}

		// Verify candidate exists
		$candidate = get_post( $candidate_id );
		if ( ! $candidate || 'ada_candidate' !== $candidate->post_type ) {
			return new \WP_Error( 'candidate_not_found', __( 'Candidate not found', 'ada-theme' ), array( 'status' => 404 ) );
		}

		$old_status = \AdaTheme\ATS\Models\Candidate::get_status( $candidate_id );
		
		wp_set_object_terms( $candidate_id, $status, 'ada_candidate_status' );
		update_post_meta( $candidate_id, 'ada_status', $status );

		// Add timeline event
		\AdaTheme\ATS\Models\Candidate::add_timeline_event( 
			$candidate_id, 
			'status_changed', 
			get_current_user_id(), 
			sprintf( __( 'Status changed from %s to %s', 'ada-theme' ), esc_html( $old_status ), esc_html( $status ) )
		);

		// Award points for status progression
		$this->award_status_points( get_current_user_id(), $old_status, $status );

		return rest_ensure_response( array( 'success' => true ) );
	}

	/**
	 * Award points for status progression
	 *
	 * @param int    $user_id    User ID
	 * @param string $old_status Old status
	 * @param string $new_status New status
	 */
	private function award_status_points( $user_id, $old_status, $new_status ) {
		// Use configured statuses instead of hardcoded array
		$configured_statuses = get_option( 'ada_candidate_statuses', array() );
		$status_slugs = array();
		foreach ( $configured_statuses as $status_config ) {
			$status_slugs[] = $status_config['slug'] ?? '';
		}
		
		$old_index = array_search( $old_status, $status_slugs, true );
		$new_index = array_search( $new_status, $status_slugs, true );

		// Only award points for forward progression
		if ( false !== $old_index && false !== $new_index && $new_index > $old_index ) {
			// Award points based on status slug (if configured in points map)
			if ( $new_status ) {
				\AdaTheme\Gamification\Gamification::award_points( $user_id, $new_status, 1 );
			}
			// Also award general status progression points
			\AdaTheme\Gamification\Gamification::award_points( $user_id, 'status_progression', 1 );
		}
	}

	/**
	 * Notify approvers of new requisition
	 *
	 * @param int $requisition_id Requisition ID
	 */
	private function notify_requisition_submitted( $requisition_id ) {
		$approvers = get_users( array(
			'role' => 'ada_approver',
		) );

		if ( empty( $approvers ) ) {
			return;
		}

		$requisition = get_post( $requisition_id );
		$title = get_the_title( $requisition_id );

		foreach ( $approvers as $approver ) {
			$template = \AdaTheme\Utils\EmailTemplates::get_template( 'requisition_submitted' );
			$subject = \AdaTheme\Utils\EmailTemplates::replace_placeholders( $template['subject'], array(
				'requisition_title' => $title,
			) );
			$body = \AdaTheme\Utils\EmailTemplates::replace_placeholders( $template['body'], array(
				'requisition_title' => $title,
			) );
			
			$headers = array();
			if ( 'html' === $template['type'] ) {
				$headers[] = 'Content-Type: text/html; charset=UTF-8';
			} else {
				$headers[] = 'Content-Type: text/plain; charset=UTF-8';
			}
			
			wp_mail( $approver->user_email, $subject, $body, $headers );
		}
	}

	/**
	 * Update gamification
	 *
	 * @param WP_REST_Request $request Request object
	 * @return WP_REST_Response
	 */
	public function update_gamification( $request ) {
		$data = $request->get_json_params();
		$user_id = absint( $data['user_id'] ?? 0 );
		$points  = intval( $data['points'] ?? 0 );
		$current_user_id = get_current_user_id();

		if ( ! $user_id ) {
			return new \WP_Error( 'invalid_user', __( 'Invalid user ID', 'ada-theme' ), array( 'status' => 400 ) );
		}

		// Only self-service, unless the caller can manage options.
		if ( $user_id !== $current_user_id && ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'forbidden', __( 'You cannot modify another user\'s points.', 'ada-theme' ), array( 'status' => 403 ) );
		}

		// Bound deltas to limit abuse if this endpoint is called directly.
		if ( abs( $points ) > 1000 ) {
			return new \WP_Error( 'invalid_points', __( 'Point change is too large.', 'ada-theme' ), array( 'status' => 400 ) );
		}

		$current_points = intval( get_user_meta( $user_id, 'ada_points', true ) );
		$new_points     = max( 0, $current_points + $points );
		update_user_meta( $user_id, 'ada_points', $new_points );

		return rest_ensure_response( array(
			'success' => true,
			'points'  => $new_points,
		) );
	}

	/**
	 * Get user points
	 *
	 * @param WP_REST_Request $request Request object
	 * @return WP_REST_Response
	 */
	public function get_user_points( $request ) {
		$user_id = get_current_user_id();
		$points  = intval( get_user_meta( $user_id, 'ada_points', true ) );

		return rest_ensure_response( array( 'points' => $points ) );
	}

	/**
	 * Lock and evaluate public application limits for one email and job.
	 *
	 * @param string $email          Email address.
	 * @param int    $requisition_id Requisition ID.
	 * @return true|\WP_Error True when the application may continue.
	 */
	private function guard_public_application_limits( $email, $requisition_id ) {
		if ( ! \AdaTheme\ATS\Models\Candidate::acquire_public_application_lock( $email ) ) {
			return new \WP_Error(
				'application_limit_busy',
				__( 'Please wait a moment and try again.', 'ada-theme' ),
				array( 'status' => 429 )
			);
		}

		if ( ! \AdaTheme\ATS\Models\Candidate::current_user_can_bypass_application_limits() ) {
			$normalized = \AdaTheme\ATS\Models\Candidate::normalize_application_email( $email );
			if ( '' !== $normalized ) {
				register_shutdown_function(
					array( \AdaTheme\ATS\Models\Candidate::class, 'release_public_application_lock' ),
					$normalized
				);
			}
		}

		return \AdaTheme\ATS\Models\Candidate::get_public_application_block( $email, $requisition_id );
	}

	/**
	 * Check if user can submit application (public endpoint)
	 * Allows requests from:
	 * 1. Same domain (for public ATS pages)
	 * 2. Whitelisted domains (for embeds)
	 * 3. Requests with valid nonce (same-site requests)
	 *
	 * @param WP_REST_Request $request Request object
	 * @return bool
	 */
	public function can_submit_application( $request ) {
		// Check if request has a valid nonce (indicates same-site request)
		// For multipart/form-data, check $_POST directly as body_params may not be parsed yet
		$nonce = '';
		$data = $request->get_body_params();
		
		// Check body params first
		if ( ! empty( $data['nonce'] ) ) {
			$nonce = $data['nonce'];
		}
		// Check $_POST for multipart/form-data requests
		elseif ( ! empty( $_POST['nonce'] ) ) {
			$nonce = sanitize_text_field( wp_unslash( $_POST['nonce'] ) );
		}
		// Check X-WP-Nonce header
		elseif ( $request->get_header( 'X-WP-Nonce' ) ) {
			$nonce = $request->get_header( 'X-WP-Nonce' );
		}
		
		// Verify nonce if provided
		if ( ! empty( $nonce ) && wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return true;
		}

		$origin = $request->get_header( 'origin' );
		$referer = $request->get_header( 'referer' );

		// Get current site domain
		$site_url = home_url();
		$site_parsed = wp_parse_url( $site_url );
		$site_domain = $site_parsed['host'] ?? '';

		// Normalize domain (remove port, convert to lowercase)
		$site_domain = strtolower( $site_domain );
		if ( strpos( $site_domain, ':' ) !== false ) {
			$site_domain = substr( $site_domain, 0, strpos( $site_domain, ':' ) );
		}

		// Check if request is from same domain (for public ATS pages)
		$request_domain = '';
		if ( $origin ) {
			$parsed = wp_parse_url( $origin );
			$request_domain = $parsed['host'] ?? '';
		} elseif ( $referer ) {
			$parsed = wp_parse_url( $referer );
			$request_domain = $parsed['host'] ?? '';
		}

		// Normalize request domain
		if ( ! empty( $request_domain ) ) {
			$request_domain = strtolower( $request_domain );
			if ( strpos( $request_domain, ':' ) !== false ) {
				$request_domain = substr( $request_domain, 0, strpos( $request_domain, ':' ) );
			}

			// Allow same domain (even without valid nonce for public forms)
			if ( $request_domain === $site_domain ) {
				return true;
			}

			// Check whitelist for embeds (allow external embeds from whitelisted domains)
			$whitelist = get_option( 'ada_embed_whitelist', array() );
			if ( ! empty( $whitelist ) && in_array( $request_domain, $whitelist, true ) ) {
				return true;
			}
		}

		// Do not allow anonymous apply/upload based only on HTTP_HOST with no Origin/Referer/nonce.
		// That path is trivial to forge. Require a browser Origin/Referer match (above) or a valid nonce.
		return false;
	}

	/**
	 * Filter posts by salary range (used in posts_where filter)
	 *
	 * @param string   $where WHERE clause
	 * @param WP_Query $query Query object
	 * @return string Modified WHERE clause
	 */
	public function filter_salary_range_where( $where, $query ) {
		global $wpdb;

		// Only apply to our job queries
		if ( 'ada_requisition' !== $query->get( 'post_type' ) ) {
			remove_filter( 'posts_where', array( $this, 'filter_salary_range_where' ), 10 );
			return $where;
		}

		// Remove the filter after use to avoid affecting other queries
		remove_filter( 'posts_where', array( $this, 'filter_salary_range_where' ), 10 );

		$min = $this->salary_range_min;
		$max = $this->salary_range_max;

		// Get all requisitions and filter in PHP (more reliable than complex SQL)
		// We'll add a filter to exclude posts that don't match
		add_filter( 'posts_results', array( $this, 'filter_salary_range_results' ), 10, 2 );
		$this->salary_range_min = $min;
		$this->salary_range_max = $max;

		return $where;
	}

	/**
	 * Filter posts by salary range (used in posts_results filter)
	 *
	 * @param array    $posts Posts array
	 * @param WP_Query $query Query object
	 * @return array Filtered posts
	 */
	public function filter_salary_range_results( $posts, $query ) {
		// Remove the filter after use
		remove_filter( 'posts_results', array( $this, 'filter_salary_range_results' ), 10 );

		$min = $this->salary_range_min;
		$max = $this->salary_range_max;

		// Filter posts by checking if their salary range overlaps with the selected range
		$filtered_posts = array();
		foreach ( $posts as $post ) {
			$salary_range = get_post_meta( $post->ID, 'ada_salary_range', true );
			if ( empty( $salary_range ) ) {
				continue; // Skip posts without salary range
			}

			// Extract numbers from salary range string
			// Handle formats like "$50,000 - $60,000", "50k-60k", "50000-60000", etc.
			// First, handle "k" notation (e.g., "50k" = 50000)
			$salary_range_normalized = preg_replace_callback( '/(\d+)\s*k/i', function( $matches ) {
				return ( intval( $matches[1] ) * 1000 ) . '';
			}, $salary_range );
			
			// Extract all numbers (with commas)
			preg_match_all( '/[\d,]+/', $salary_range_normalized, $matches );
			if ( empty( $matches[0] ) ) {
				continue;
			}

			// Convert matched numbers to integers (remove commas and other formatting)
			$numbers = array();
			foreach ( $matches[0] as $match ) {
				$num = intval( str_replace( ',', '', $match ) );
				if ( $num > 0 ) {
					$numbers[] = $num;
				}
			}

			if ( empty( $numbers ) ) {
				continue;
			}

			// Determine min and max from the stored salary range
			$stored_min = min( $numbers );
			$stored_max = max( $numbers );

			// Check if ranges overlap
			// Ranges overlap if: stored_min <= filter_max AND stored_max >= filter_min
			if ( $stored_min <= $max && $stored_max >= $min ) {
				$filtered_posts[] = $post;
			}
		}

		// Return filtered posts (pagination will be handled in get_jobs)
		return $filtered_posts;
	}

	/**
	 * Validate embed request
	 *
	 * @param WP_REST_Request $request Request object
	 * @return bool
	 */
	public function validate_embed_request( $request ) {
		$origin = $request->get_header( 'origin' );
		$referer = $request->get_header( 'referer' );

		$whitelist = get_option( 'ada_embed_whitelist', array() );
		
		if ( empty( $whitelist ) ) {
			return false;
		}

		$domain = '';
		if ( $origin ) {
			$parsed = wp_parse_url( $origin );
			$domain = $parsed['host'] ?? '';
		} elseif ( $referer ) {
			$parsed = wp_parse_url( $referer );
			$domain = $parsed['host'] ?? '';
		}

		return in_array( $domain, $whitelist, true );
	}

	/**
	 * Check if user can submit requisition
	 *
	 * @param WP_REST_Request $request Request object
	 * @return bool|WP_Error
	 */
	public function can_submit_requisition( $request ) {
		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'rest_forbidden', __( 'You must be logged in to submit requisitions.', 'ada-theme' ), array( 'status' => 401 ) );
		}
		
		if ( ! current_user_can( 'submit_requisition' ) && ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'You do not have permission to submit requisitions.', 'ada-theme' ), array( 'status' => 403 ) );
		}
		
		return true;
	}

	/**
	 * Check if user can approve requisition
	 *
	 * @return bool
	 */
	public function can_approve_requisition() {
		return current_user_can( 'approve_requisitions' );
	}

	/**
	 * Check if user can update candidate
	 *
	 * @return bool
	 */
	public function can_update_candidate() {
		return current_user_can( 'update_candidate_status' );
	}

	/**
	 * Permission: download candidate resume
	 *
	 * @return bool
	 */
	public function can_download_resume() {
		return is_user_logged_in() && current_user_can( 'read_ada_candidates' );
	}

	/**
	 * Re-auth cookie user for resume downloads when nonce is passed as ?_wpnonce=
	 *
	 * @param mixed $result Auth result
	 * @return mixed
	 */
	public function resume_download_query_nonce_auth( $result ) {
		if ( is_wp_error( $result ) || get_current_user_id() ) {
			return $result;
		}

		$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		if ( ! preg_match( '#/wp-json/ada/v1/candidates/\d+/resume(?:\?|$)#', $uri )
			&& ! preg_match( '#/index\.php\?rest_route=/ada/v1/candidates/\d+/resume#', $uri ) ) {
			return $result;
		}

		$nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return $result;
		}

		$user_id = wp_validate_auth_cookie( '', 'logged_in' );
		if ( $user_id ) {
			wp_set_current_user( $user_id );
		}

		return $result;
	}

	/**
	 * Stream a candidate resume to authorized staff
	 *
	 * @param \WP_REST_Request $request Request
	 * @return \WP_Error|\WP_REST_Response
	 */
	public function download_candidate_resume( $request ) {
		$candidate_id = absint( $request['id'] );
		$post         = get_post( $candidate_id );

		if ( ! $post || 'ada_candidate' !== $post->post_type ) {
			return new \WP_Error( 'not_found', __( 'Resume not found.', 'ada-theme' ), array( 'status' => 404 ) );
		}

		$path = \AdaTheme\ATS\ResumeStorage::get_absolute_path( $candidate_id );
		if ( ! $path || ! is_readable( $path ) ) {
			return new \WP_Error( 'not_found', __( 'Resume not found.', 'ada-theme' ), array( 'status' => 404 ) );
		}

		$filetype = wp_check_filetype( $path );
		$mime     = ! empty( $filetype['type'] ) ? $filetype['type'] : 'application/octet-stream';
		$ext      = ! empty( $filetype['ext'] ) ? $filetype['ext'] : 'pdf';
		$filename = 'resume.' . $ext;

		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'Content-Disposition: inline; filename="' . $filename . '"' );
		header( 'Content-Length: ' . (string) filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		readfile( $path );
		exit;
	}

	/**
	 * Check if user can manage gamification
	 *
	 * @return bool
	 */
	public function can_manage_gamification() {
		return current_user_can( 'manage_gamification' );
	}

	/**
	 * Send rejection email for knock-out question failures
	 *
	 * @param string $email       Applicant email
	 * @param string $name        Applicant name
	 * @param object $requisition Requisition post object
	 */
	private static function send_rejection_email( $email, $name, $requisition ) {
		$template = \AdaTheme\Utils\EmailTemplates::get_template( 'rejection_email' );
		$subject = \AdaTheme\Utils\EmailTemplates::replace_placeholders( $template['subject'], array(
			'requisition_title' => $requisition->post_title,
		) );
		$body = \AdaTheme\Utils\EmailTemplates::replace_placeholders( $template['body'], array(
			'candidate_name' => $name,
			'requisition_title' => $requisition->post_title,
		) );
		
		$headers = array();
		if ( 'html' === $template['type'] ) {
			$headers[] = 'Content-Type: text/html; charset=UTF-8';
		} else {
			$headers[] = 'Content-Type: text/plain; charset=UTF-8';
		}
		
		wp_mail( $email, $subject, $body, $headers );
	}
}


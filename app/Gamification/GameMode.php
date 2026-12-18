<?php
/**
 * Ada Theme - Game Mode
 *
 * @package AdaTheme\Gamification
 * @author Billy Wilcosky
 * @since 1.0.0
 */

namespace AdaTheme\Gamification;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use AdaTheme\ATS\Models\Candidate;

/**
 * Game Mode controller
 */
class GameMode {

	/**
	 * Initialize Game Mode
	 */
	public static function init() {
		$instance = new self();
		$instance->setup_hooks();
	}

	/**
	 * Setup hooks
	 */
	private function setup_hooks() {
		// REST API endpoints
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
	}

	/**
	 * Register REST API routes for Game Mode
	 */
	public function register_rest_routes() {
		register_rest_route( 'ada/v1', '/game-mode/requisitions', array(
			'methods'  => 'GET',
			'callback' => array( $this, 'rest_get_requisitions' ),
			'permission_callback' => array( $this, 'check_game_mode_permission' ),
		) );

		register_rest_route( 'ada/v1', '/game-mode/candidates', array(
			'methods'  => 'GET',
			'callback' => array( $this, 'rest_get_candidates' ),
			'permission_callback' => array( $this, 'check_game_mode_permission' ),
		) );

		register_rest_route( 'ada/v1', '/game-mode/candidate/(?P<id>\d+)', array(
			'methods'  => 'GET',
			'callback' => array( $this, 'rest_get_candidate' ),
			'permission_callback' => array( $this, 'check_game_mode_permission' ),
			'args'     => array(
				'id' => array(
					'validate_callback' => function( $param ) {
						return is_numeric( $param );
					},
				),
			),
		) );

		register_rest_route( 'ada/v1', '/game-mode/conversations', array(
			'methods'  => 'GET',
			'callback' => array( $this, 'rest_get_conversations' ),
			'permission_callback' => array( $this, 'check_game_mode_permission' ),
		) );

		register_rest_route( 'ada/v1', '/game-mode/send-message', array(
			'methods'  => 'POST',
			'callback' => array( $this, 'rest_send_message' ),
			'permission_callback' => array( $this, 'check_game_mode_permission' ),
		) );

		register_rest_route( 'ada/v1', '/game-mode/hire', array(
			'methods'  => 'POST',
			'callback' => array( $this, 'rest_hire_candidate' ),
			'permission_callback' => array( $this, 'check_game_mode_permission' ),
		) );

		register_rest_route( 'ada/v1', '/game-mode/conversation-history', array(
			'methods'  => 'GET',
			'callback' => array( $this, 'rest_get_conversation_history' ),
			'permission_callback' => array( $this, 'check_game_mode_permission' ),
		) );

		register_rest_route( 'ada/v1', '/game-mode/points', array(
			'methods'  => 'GET',
			'callback' => array( $this, 'rest_get_points' ),
			'permission_callback' => array( $this, 'check_game_mode_permission' ),
		) );

		register_rest_route( 'ada/v1', '/game-mode/award-hourly-points', array(
			'methods'  => 'POST',
			'callback' => array( $this, 'rest_award_hourly_points' ),
			'permission_callback' => array( $this, 'check_game_mode_permission' ),
		) );

		register_rest_route( 'ada/v1', '/game-mode/check-consecutive-day', array(
			'methods'  => 'POST',
			'callback' => array( $this, 'rest_check_consecutive_day' ),
			'permission_callback' => array( $this, 'check_game_mode_permission' ),
		) );

		register_rest_route( 'ada/v1', '/game-mode/award-message-bonus', array(
			'methods'  => 'POST',
			'callback' => array( $this, 'rest_award_message_bonus' ),
			'permission_callback' => array( $this, 'check_game_mode_permission' ),
		) );
	}

	/**
	 * Check if user has permission for Game Mode
	 *
	 * @return bool
	 */
	public function check_game_mode_permission() {
		if ( ! \AdaTheme\Core\Appearance::is_game_mode_available() ) {
			return false;
		}

		$current_user = wp_get_current_user();
		$is_recruiter = in_array( 'ada_recruiter', $current_user->roles, true );
		$is_admin = current_user_can( 'manage_options' );
		return $is_recruiter || $is_admin;
	}

	/**
	 * REST: Get available requisitions for Game Mode
	 *
	 * @param WP_REST_Request $request Request object
	 * @return WP_REST_Response
	 */
	public function rest_get_requisitions( $request ) {
		$user_id = get_current_user_id();
		$is_admin = current_user_can( 'manage_options' );
		
		$requisition_ids = $this->get_user_requisitions( $user_id, $is_admin );
		
		if ( empty( $requisition_ids ) ) {
			return rest_ensure_response( array(
				'requisitions' => array(),
			) );
		}
		
		$requisitions = array();
		foreach ( $requisition_ids as $req_id ) {
			$post = get_post( $req_id );
			if ( $post && 'ada_requisition' === $post->post_type ) {
				$requisitions[] = array(
					'id'    => $req_id,
					'title' => get_the_title( $req_id ),
				);
			}
		}
		
		// Sort by title for easier selection
		usort( $requisitions, function( $a, $b ) {
			return strcmp( $a['title'], $b['title'] );
		} );
		
		return rest_ensure_response( array(
			'requisitions' => $requisitions,
		) );
	}

	public function rest_get_candidates( $request ) {
		$page = absint( $request->get_param( 'page' ) ) ?: 1;
		$per_page = absint( $request->get_param( 'per_page' ) ) ?: 20;
		$requisition_id = absint( $request->get_param( 'requisition_id' ) ) ?: 0;
		
		$user_id = get_current_user_id();
		$is_admin = current_user_can( 'manage_options' );
		
		// Get all requisitions assigned to this recruiter (or all if admin)
		$all_requisition_ids = $this->get_user_requisitions( $user_id, $is_admin );
		
		if ( empty( $all_requisition_ids ) ) {
			return rest_ensure_response( array(
				'candidates' => array(),
				'total'      => 0,
				'page'       => $page,
				'has_more'   => false,
			) );
		}
		
		// If a specific requisition is selected, filter to only that one
		// But verify the user has access to it
		$requisition_ids = $all_requisition_ids;
		if ( $requisition_id > 0 ) {
			if ( in_array( $requisition_id, $all_requisition_ids, true ) ) {
				$requisition_ids = array( $requisition_id );
			} else {
				// User doesn't have access to this requisition
				return rest_ensure_response( array(
					'candidates' => array(),
					'total'      => 0,
					'page'       => $page,
					'has_more'   => false,
				) );
			}
		}

		// Get all candidates for these requisitions
		$candidates = $this->get_candidates_for_requisitions( $requisition_ids, $page, $per_page );
		
		$total = $this->count_candidates_for_requisitions( $requisition_ids );
		$has_more = ( $page * $per_page ) < $total;

		return rest_ensure_response( array(
			'candidates' => $candidates,
			'total'      => $total,
			'page'       => $page,
			'has_more'   => $has_more,
		) );
	}

	/**
	 * REST: Get single candidate for Game Mode
	 *
	 * @param WP_REST_Request $request Request object
	 * @return WP_REST_Response
	 */
	public function rest_get_candidate( $request ) {
		$candidate_id = absint( $request->get_param( 'id' ) );
		
		$candidate = Candidate::get( $candidate_id );
		
		if ( ! $candidate ) {
			return new \WP_Error( 'not_found', __( 'Candidate not found', 'ada-theme' ), array( 'status' => 404 ) );
		}

		if ( ! $this->user_can_access_candidate( $candidate_id ) ) {
			return new \WP_Error( 'forbidden', __( 'You do not have access to this candidate.', 'ada-theme' ), array( 'status' => 403 ) );
		}

		// Get requisitions for this candidate with status for each (only those the user can access)
		$requisitions = Candidate::get_requisitions( $candidate_id );
		$requisitions_with_status = array();
		
		foreach ( $requisitions as $req ) {
			if ( ! $this->user_can_access_requisition( (int) $req['id'] ) ) {
				continue;
			}
			$status = Candidate::get_status( $candidate_id, $req['id'] );
			$requisitions_with_status[] = array(
				'id'     => $req['id'],
				'title'  => $req['title'],
				'status' => $status,
			);
		}
		
		// Count requisitions
		$req_count = count( $requisitions_with_status );
		
		// Get conversation history for each requisition (will be loaded per-requisition when selected)
		$requisitions_with_history = array();
		foreach ( $requisitions_with_status as $req ) {
			$history = $this->get_conversation_history( $candidate_id, $req['id'] );
			$req['conversation_history'] = $history;
			$requisitions_with_history[] = $req;
		}
		
		return rest_ensure_response( array(
			'id'            => $candidate['id'],
			'name'          => $candidate['name'],
			'email'         => $candidate['email'],
			'requisitions'  => $requisitions_with_history,
			'req_count'     => $req_count,
			'status'        => $candidate['status'], // Legacy/fallback status
			'candidate_url' => home_url( '/ats/candidate/' . $candidate_id ),
		) );
	}

	/**
	 * REST: Get conversation history for a candidate/requisition
	 *
	 * @param WP_REST_Request $request Request object
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_get_conversation_history( $request ) {
		$candidate_id = absint( $request->get_param( 'candidate_id' ) );
		$requisition_id = absint( $request->get_param( 'requisition_id' ) );
		
		if ( ! $candidate_id || ! $requisition_id ) {
			return new \WP_Error( 'invalid_params', __( 'Invalid parameters', 'ada-theme' ), array( 'status' => 400 ) );
		}

		if ( ! $this->user_can_access_requisition( $requisition_id ) ) {
			return new \WP_Error( 'forbidden', __( 'You do not have access to this requisition.', 'ada-theme' ), array( 'status' => 403 ) );
		}

		$history = $this->get_conversation_history( $candidate_id, $requisition_id );
		
		return rest_ensure_response( array(
			'history' => $history,
		) );
	}

	/**
	 * REST: Get conversation templates
	 *
	 * @param WP_REST_Request $request Request object
	 * @return WP_REST_Response
	 */
	public function rest_get_conversations( $request ) {
		$conversations = get_option( 'ada_game_mode_conversations', array() );
		$end_game_status = get_option( 'ada_game_mode_end_game_status', '' );
		
		// Get all statuses for frontend matching (supports parent status lookup for substeps)
		$all_statuses = Candidate::get_all_statuses();
		
		// Only return conversations from settings - no defaults
		// If empty, return empty array (frontend should handle this gracefully)
		if ( empty( $conversations ) ) {
			return rest_ensure_response( array(
				'conversations' => array(),
				'end_game_status' => $end_game_status,
				'all_statuses' => $all_statuses, // Include status structure for frontend matching
			) );
		}
		
		return rest_ensure_response( array(
			'conversations' => $conversations,
			'end_game_status' => $end_game_status,
			'all_statuses' => $all_statuses, // Include status structure for frontend matching
		) );
	}

	/**
	 * REST: Send message (update candidate status)
	 *
	 * @param WP_REST_Request $request Request object
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_send_message( $request ) {
		$candidate_id = absint( $request->get_param( 'candidate_id' ) );
		$requisition_id = absint( $request->get_param( 'requisition_id' ) );
		$message_key = sanitize_text_field( $request->get_param( 'message_key' ) );
		
		if ( ! $candidate_id || ! $requisition_id || ! $message_key ) {
			return new \WP_Error( 'invalid_params', __( 'Invalid parameters', 'ada-theme' ), array( 'status' => 400 ) );
		}

		if ( ! $this->user_can_access_requisition( $requisition_id ) ) {
			return new \WP_Error( 'forbidden', __( 'You do not have access to this requisition.', 'ada-theme' ), array( 'status' => 403 ) );
		}

		if ( ! $this->candidate_belongs_to_requisition( $candidate_id, $requisition_id ) ) {
			return new \WP_Error( 'forbidden', __( 'Candidate is not linked to this requisition.', 'ada-theme' ), array( 'status' => 403 ) );
		}

		// Get conversation templates - ONLY from settings, no defaults
		$conversations = get_option( 'ada_game_mode_conversations', array() );
		if ( empty( $conversations ) ) {
			return new \WP_Error( 'no_conversations_configured', __( 'No conversation templates configured. Please configure Game Mode conversations in Settings > Gamification.', 'ada-theme' ), array( 'status' => 400 ) );
		}

		// Find the message template
		$message_template = null;
		$is_rejection = false;
		
		foreach ( $conversations as $conv ) {
			foreach ( $conv['choices'] as $choice ) {
				if ( $choice['key'] === $message_key ) {
					$message_template = $choice;
					$is_rejection = ! empty( $choice['is_rejection'] );
					break 2;
				}
			}
		}

		if ( ! $message_template ) {
			return new \WP_Error( 'message_not_found', __( 'Message template not found', 'ada-theme' ), array( 'status' => 404 ) );
		}

		// Ensure template has required fields
		if ( empty( $message_template['text'] ) ) {
			return new \WP_Error( 'invalid_template', __( 'Message template is missing required text. Please configure templates in Settings > Gamification.', 'ada-theme' ), array( 'status' => 400 ) );
		}

		// Get all status slugs (including substeps) in order
		$all_status_slugs = Candidate::get_all_status_slugs();
		
		if ( empty( $all_status_slugs ) ) {
			return new \WP_Error( 'no_statuses_configured', __( 'No candidate statuses configured. Please configure statuses in Settings.', 'ada-theme' ), array( 'status' => 400 ) );
		}
		
		// Get current status for this requisition
		$current_status = Candidate::get_status( $candidate_id, $requisition_id );
		
		// Find current status position using helper function (handles substeps correctly)
		$current_index = Candidate::get_status_position( $current_status );
		if ( false === $current_index || empty( $current_status ) ) {
			$current_index = -1; // Not found or empty, start from beginning (step 1)
		}
		
		// Update candidate status
		$new_status = null;
		
		if ( $is_rejection ) {
			// Move to rejected status - find status with "rejected" in name/slug (case-insensitive),
			// or use last status if not found
			$new_status = Candidate::get_rejected_status();
		} else {
			// Progressive step advancement: move to next step (includes substeps)
			$next_index = $current_index + 1;
			if ( $next_index < count( $all_status_slugs ) ) {
				$new_status = $all_status_slugs[ $next_index ];
			} else {
				// Already at or past last status, stay at current
				$new_status = ! empty( $current_status ) ? $current_status : $all_status_slugs[0];
			}
		}

		// Update status (this saves per-requisition status)
		Candidate::set_status( $candidate_id, $new_status, $requisition_id );
		
		// Add timeline event
		$message = sprintf( 
			__( 'Status changed to %s via Game Mode', 'ada-theme' ), 
			esc_html( $new_status ) 
		);
		Candidate::add_timeline_event( $candidate_id, 'status_changed', get_current_user_id(), $message, $requisition_id );

		// Get candidate response - must come from template
		$responses = $message_template['responses'] ?? array();
		if ( empty( $responses ) ) {
			return new \WP_Error( 'no_response_template', __( 'No candidate response template found for this message. Please configure responses in Game Mode settings.', 'ada-theme' ), array( 'status' => 400 ) );
		}
		$response = $responses[ array_rand( $responses ) ];

		// Save conversation history (both recruiter and candidate messages)
		$candidate = Candidate::get( $candidate_id );
		$candidate_name = $candidate['name'] ?? __( 'Candidate', 'ada-theme' );
		$site_title = get_bloginfo( 'name' );
		
		$recruiter_message = $message_template['text'] ?? '';
		$recruiter_message = str_replace( array( '{candidate_name}', '{Site Title}' ), array( $candidate_name, $site_title ), $recruiter_message );
		
		// Save recruiter message
		$this->save_conversation_history( $candidate_id, $requisition_id, array(
			'type' => 'recruiter',
			'message' => $recruiter_message,
			'time' => current_time( 'mysql' ),
		) );
		
		// Save candidate response
		$this->save_conversation_history( $candidate_id, $requisition_id, array(
			'type' => 'candidate',
			'message' => $response,
			'time' => current_time( 'mysql' ),
		) );

		$message_bonus = $this->track_and_maybe_award_message_bonus( get_current_user_id(), $candidate_id );

		return rest_ensure_response( array(
			'success'       => true,
			'response'      => $response,
			'new_status'    => $new_status,
			'is_rejection'  => $is_rejection,
			'message_bonus' => $message_bonus,
		) );
	}

	/**
	 * REST: Hire candidate
	 *
	 * @param WP_REST_Request $request Request object
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_hire_candidate( $request ) {
		$candidate_id = absint( $request->get_param( 'candidate_id' ) );
		$requisition_id = absint( $request->get_param( 'requisition_id' ) );
		
		if ( ! $candidate_id || ! $requisition_id ) {
			return new \WP_Error( 'invalid_params', __( 'Invalid parameters', 'ada-theme' ), array( 'status' => 400 ) );
		}

		if ( ! $this->user_can_access_requisition( $requisition_id ) ) {
			return new \WP_Error( 'forbidden', __( 'You do not have access to this requisition.', 'ada-theme' ), array( 'status' => 403 ) );
		}

		if ( ! $this->candidate_belongs_to_requisition( $candidate_id, $requisition_id ) ) {
			return new \WP_Error( 'forbidden', __( 'Candidate is not linked to this requisition.', 'ada-theme' ), array( 'status' => 403 ) );
		}

		// Get hired status using helper function (finds status with "hire" or "hired" in name/slug)
		$hire_status = Candidate::get_hired_status();

		// Update status if found
		if ( $hire_status ) {
			$current_status = Candidate::get_status( $candidate_id, $requisition_id );
			if ( strtolower( $current_status ) !== strtolower( $hire_status ) ) {
				Candidate::set_status( $candidate_id, $hire_status, $requisition_id );
				
				// Add timeline event
				$message = __( 'Candidate hired via Game Mode', 'ada-theme' );
				Candidate::add_timeline_event( $candidate_id, 'hired', get_current_user_id(), $message, $requisition_id );
			}
		}

		return rest_ensure_response( array(
			'success'     => true,
			'hire_status' => $hire_status,
		) );
	}

	/**
	 * Get requisitions assigned to user
	 *
	 * @param int  $user_id User ID
	 * @param bool $is_admin Whether user is admin
	 * @return array Requisition IDs
	 */
	private function get_user_requisitions( $user_id, $is_admin ) {
		if ( $is_admin ) {
			// Admins see all requisitions
			$requisitions = get_posts( array(
				'post_type'      => 'ada_requisition',
				'posts_per_page' => -1,
				'post_status'    => 'publish',
				'fields'         => 'ids',
			) );
			return $requisitions;
		}

		// Get requisitions assigned to this recruiter
		$requisitions = get_posts( array(
			'post_type'      => 'ada_requisition',
			'posts_per_page' => -1,
			'post_status'    => 'publish',
			'meta_query'     => array(
				array(
					'key'   => 'ada_assigned_recruiter',
					'value' => $user_id,
				),
			),
			'fields'         => 'ids',
		) );

		return $requisitions;
	}

	/**
	 * Get candidates for requisitions with pagination
	 *
	 * @param array $requisition_ids Requisition IDs
	 * @param int   $page Page number
	 * @param int   $per_page Per page count
	 * @return array Candidates
	 */
	private function get_candidates_for_requisitions( $requisition_ids, $page = 1, $per_page = 20 ) {
		// Get all statuses for status index calculation
		$all_statuses = Candidate::get_all_statuses();
		
		// Get all unique candidates across all requisitions
		// For better performance with large datasets, we'll collect candidates more efficiently
		$all_candidates = array();
		$candidate_ids_seen = array();
		
		foreach ( $requisition_ids as $req_id ) {
			$candidates = Candidate::get_by_requisition( $req_id );
			foreach ( $candidates as $candidate ) {
				$candidate_id = $candidate['id'];
				// Only add if we haven't seen this candidate ID yet
				if ( ! in_array( $candidate_id, $candidate_ids_seen, true ) ) {
					$all_candidates[] = $candidate;
					$candidate_ids_seen[] = $candidate_id;
				}
			}
		}
		
		// Filter out finished candidates BEFORE shuffling (better performance)
		// Get rejected and hired statuses using helper functions
		$rejected_status = Candidate::get_rejected_status();
		$hired_status = Candidate::get_hired_status();
		
		// Filter out candidates who are finished in ALL requisitions
		$playable_candidates = array();
		foreach ( $all_candidates as $candidate ) {
			$all_candidate_reqs = Candidate::get_requisitions( $candidate['id'] );
			
			// Check if finished in ALL requisitions
			$all_finished = true;
			if ( ! empty( $all_candidate_reqs ) ) {
				foreach ( $all_candidate_reqs as $req ) {
					$status = Candidate::get_status( $candidate['id'], $req['id'] );
					$status_lower = strtolower( $status );
					
					$is_rejected = ( ! empty( $rejected_status ) && $status === $rejected_status );
					$is_hired = ( $hired_status && $status === $hired_status );
					
					if ( ! $is_rejected && ! $is_hired ) {
						$all_finished = false;
						break;
					}
				}
			} else {
				$all_finished = false;
			}
			
			if ( ! $all_finished ) {
				$playable_candidates[] = $candidate;
			}
		}
		
		// Sort randomly (shuffle playable candidates only)
		shuffle( $playable_candidates );
		
		// Paginate
		$offset = ( $page - 1 ) * $per_page;
		$paginated = array_slice( $playable_candidates, $offset, $per_page );
		
		// Format for game mode - add step/status information
		$formatted = array();
		foreach ( $paginated as $candidate ) {
			// Get ALL requisitions this candidate is associated with (not just recruiter's)
			$all_candidate_reqs = Candidate::get_requisitions( $candidate['id'] );
			
			// Get only requisitions that belong to the recruiter/admin (for counting display)
			$relevant_requisitions = array_filter( $all_candidate_reqs, function( $req ) use ( $requisition_ids ) {
				return in_array( $req['id'], $requisition_ids, true );
			} );
			
			// If no relevant requisitions, skip (shouldn't happen after filtering, but safety check)
			if ( empty( $relevant_requisitions ) ) {
				continue;
			}
			
			// Get the highest step/status for this candidate across all requisitions
			// Use the most advanced status as their position indicator (includes substeps)
			$highest_step = 0;
			$highest_status_slug = '';
			
			foreach ( $all_candidate_reqs as $req ) {
				$status = Candidate::get_status( $candidate['id'], $req['id'] );
				if ( $status ) {
					// Use get_status_position() to get proper step index (includes substeps)
					$status_index = Candidate::get_status_position( $status );
					
					// Track highest step (higher index = more advanced)
					if ( false !== $status_index && $status_index > $highest_step ) {
						$highest_step = $status_index;
						$highest_status_slug = $status;
					}
				}
			}
			
			$formatted[] = array(
				'id'        => $candidate['id'],
				'name'      => $candidate['name'],
				'req_count' => count( $relevant_requisitions ),
				'step'      => $highest_step, // Step index (0-based, includes substeps)
				'status'    => $highest_status_slug, // Status slug (can be substep)
			);
		}
		
		return $formatted;
	}

	/**
	 * Count candidates for requisitions (excluding those rejected/hired in all requisitions)
	 *
	 * @param array $requisition_ids Requisition IDs
	 * @return int Count
	 */
	private function count_candidates_for_requisitions( $requisition_ids ) {
		if ( empty( $requisition_ids ) ) {
			return 0;
		}
		
		// Get all unique candidates across all requisitions
		$all_candidates = array();
		foreach ( $requisition_ids as $req_id ) {
			$candidates = Candidate::get_by_requisition( $req_id );
			foreach ( $candidates as $candidate ) {
				if ( ! isset( $all_candidates[ $candidate['id'] ] ) ) {
					$all_candidates[ $candidate['id'] ] = $candidate;
				}
			}
		}
		
		// Get rejected and hired statuses using helper functions
		$rejected_status = Candidate::get_rejected_status();
		$hired_status = Candidate::get_hired_status();
		
		// Filter out candidates rejected/hired in ALL requisitions
		$active_count = 0;
		foreach ( $all_candidates as $candidate ) {
			// Get ALL requisitions this candidate is associated with (not just recruiter's)
			$all_candidate_reqs = Candidate::get_requisitions( $candidate['id'] );
			
			// Get only requisitions that belong to the recruiter/admin (for filtering visibility)
			$relevant_requisitions = array_filter( $all_candidate_reqs, function( $req ) use ( $requisition_ids ) {
				return in_array( $req['id'], $requisition_ids, true );
			} );
			
			// If no relevant requisitions, skip
			if ( empty( $relevant_requisitions ) ) {
				continue;
			}
			
			// Check if candidate is rejected/hired in ALL requisitions (all reqs they're associated with)
			$all_finished = true;
			if ( ! empty( $all_candidate_reqs ) ) {
				foreach ( $all_candidate_reqs as $req ) {
					$status = Candidate::get_status( $candidate['id'], $req['id'] );
					$status_lower = strtolower( $status );
					
					// Check if rejected (last status) or hired
					$is_rejected = ( ! empty( $rejected_status ) && $status === $rejected_status );
					$is_hired = ( $hired_status && $status === $hired_status );
					
					if ( ! $is_rejected && ! $is_hired ) {
						$all_finished = false;
						break;
					}
				}
			} else {
				// No requisitions, consider them active
				$all_finished = false;
			}
			
			// Only count if NOT finished in all requisitions
			if ( ! $all_finished ) {
				$active_count++;
			}
		}
		
		return $active_count;
	}

	/**
	 * Get default conversation templates
	 *
	 * @return array Conversations
	 */
	private function get_default_conversations() {
		$all_statuses = Candidate::get_all_statuses();
		$site_title = get_bloginfo( 'name' );
		
		$conversations = array();
		
		foreach ( $all_statuses as $index => $status ) {
			$status_slug = $status['slug'] ?? '';
			$status_name = $status['name'] ?? '';
			
			// Get next status
			$next_status = null;
			if ( isset( $all_statuses[ $index + 1 ] ) ) {
				$next_status = $all_statuses[ $index + 1 ]['slug'];
			}
			
			// Get rejected status using helper function (finds by name or uses last status)
			$rejected_status = Candidate::get_rejected_status();
			
			$conversations[] = array(
				'status'  => $status_slug,
				'name'    => $status_name,
				'choices' => array(
					array(
						'key'         => 'positive_' . $status_slug,
						'text'        => sprintf( __( 'Hello, {candidate_name}! Welcome to %s. We\'ll be reviewing your information soon!', 'ada-theme' ), $site_title ),
						'next_status' => $next_status ?? $status_slug,
						'is_rejection' => false,
						'responses'   => array(
							__( 'Thank you so much! I can\'t wait to learn more about your company.', 'ada-theme' ),
						),
					),
					array(
						'key'         => 'reject_' . $status_slug,
						'text'        => sprintf( __( 'Hello, {candidate_name}. I\'m sorry, but you aren\'t what we\'re looking for right now. But, we\'ll keep you in mind.', 'ada-theme' ) ),
						'next_status' => $rejected_status,
						'is_rejection' => true,
						'responses'   => array(
							__( 'Thank you for letting me know.', 'ada-theme' ),
							__( 'I understand. Thank you for your time.', 'ada-theme' ),
							__( 'That\'s disappointing, but I appreciate the update.', 'ada-theme' ),
							__( 'Thank you for the opportunity.', 'ada-theme' ),
							__( 'I appreciate the feedback.', 'ada-theme' ),
							__( 'That\'s too bad, but thanks anyway.', 'ada-theme' ),
							__( 'I was really hoping for this position, but I understand.', 'ada-theme' ),
							__( 'This is upsetting, but thank you for your honesty.', 'ada-theme' ),
							__( 'I can\'t believe this. I thought I was perfect for this role.', 'ada-theme' ),
							__( 'Well, that\'s disappointing. I wish you had given me a chance.', 'ada-theme' ),
						),
					),
				),
			);
		}
		
		return $conversations;
	}

	/**
	 * Get conversation history for a candidate/requisition
	 *
	 * @param int $candidate_id Candidate ID
	 * @param int $requisition_id Requisition ID
	 * @return array Conversation history
	 */
	private function get_conversation_history( $candidate_id, $requisition_id ) {
		$history_key = 'ada_game_mode_history_' . $candidate_id . '_' . $requisition_id;
		$history = get_post_meta( $candidate_id, $history_key, true );
		
		if ( ! is_array( $history ) ) {
			return array();
		}
		
		return $history;
	}

	/**
	 * Save conversation history for a candidate/requisition
	 *
	 * @param int   $candidate_id Candidate ID
	 * @param int   $requisition_id Requisition ID
	 * @param array $message Message data (type, message, time)
	 * @return bool Success
	 */
	private function save_conversation_history( $candidate_id, $requisition_id, $message ) {
		$history_key = 'ada_game_mode_history_' . $candidate_id . '_' . $requisition_id;
		$history = $this->get_conversation_history( $candidate_id, $requisition_id );
		
		$history[] = array(
			'type'    => sanitize_text_field( $message['type'] ?? 'system' ),
			'message' => sanitize_textarea_field( $message['message'] ?? '' ),
			'time'    => sanitize_text_field( $message['time'] ?? current_time( 'mysql' ) ),
		);
		
		update_post_meta( $candidate_id, $history_key, $history );
		return true;
	}

	/**
	 * REST: Get user points
	 *
	 * @param WP_REST_Request $request Request object
	 * @return WP_REST_Response
	 */
	public function rest_get_points( $request ) {
		$user_id = get_current_user_id();
		$points = \AdaTheme\Gamification\Gamification::get_user_points( $user_id );
		
		return rest_ensure_response( array(
			'points' => $points,
		) );
	}

	/**
	 * REST: Award hourly points for game mode
	 *
	 * @param WP_REST_Request $request Request object
	 * @return WP_REST_Response
	 */
	public function rest_award_hourly_points( $request ) {
		$user_id = get_current_user_id();
		
		// Get points value from settings
		$points_map = get_option( 'ada_points_map', array() );
		$hourly_points = isset( $points_map['game_mode_hourly'] ) ? floatval( $points_map['game_mode_hourly'] ) : 1;
		
		// Check last hourly award time
		$last_hourly_award = get_user_meta( $user_id, 'ada_game_mode_last_hourly', true );
		$now = time();
		
		// Only award if at least 1 hour has passed since last award
		if ( $last_hourly_award && ( $now - intval( $last_hourly_award ) ) < 3600 ) {
			return rest_ensure_response( array(
				'awarded' => false,
				'points'  => 0,
			) );
		}
		
		// Award points using the action name that matches the points map
		// We'll manually award since the action might not be in the map yet
		$current_points = intval( get_user_meta( $user_id, 'ada_points', true ) );
		$new_points = $current_points + $hourly_points;
		update_user_meta( $user_id, 'ada_points', $new_points );
		
		// Log transaction
		$transactions = get_user_meta( $user_id, 'ada_points_transactions', true );
		if ( ! is_array( $transactions ) ) {
			$transactions = array();
		}
		$transactions[] = array(
			'action'  => 'game_mode_hourly',
			'points'  => $hourly_points,
			'total'   => $new_points,
			'time'    => current_time( 'mysql' ),
		);
		update_user_meta( $user_id, 'ada_points_transactions', $transactions );
		
		update_user_meta( $user_id, 'ada_game_mode_last_hourly', $now );
		
		return rest_ensure_response( array(
			'awarded' => true,
			'points'  => $hourly_points,
		) );
	}

	/**
	 * REST: Check and award consecutive day bonus
	 *
	 * @param WP_REST_Request $request Request object
	 * @return WP_REST_Response
	 */
	public function rest_check_consecutive_day( $request ) {
		$user_id = get_current_user_id();
		
		// Get points value from settings
		$points_map = get_option( 'ada_points_map', array() );
		$consecutive_day_points = isset( $points_map['game_mode_consecutive_day'] ) ? floatval( $points_map['game_mode_consecutive_day'] ) : 3;
		
		$last_game_mode_date = get_user_meta( $user_id, 'ada_game_mode_last_date', true );
		$today = date( 'Y-m-d' );
		
		// Check if last game mode was yesterday (consecutive day)
		$yesterday = date( 'Y-m-d', strtotime( '-1 day' ) );
		$is_consecutive = ( $last_game_mode_date === $yesterday );
		
		// If not consecutive, reset streak
		if ( $last_game_mode_date !== $today && $last_game_mode_date !== $yesterday ) {
			update_user_meta( $user_id, 'ada_game_mode_last_date', $today );
			return rest_ensure_response( array(
				'awarded' => false,
				'points'  => 0,
			) );
		}
		
		// Award points if consecutive day
		if ( $is_consecutive ) {
			$current_points = intval( get_user_meta( $user_id, 'ada_points', true ) );
			$new_points = $current_points + $consecutive_day_points;
			update_user_meta( $user_id, 'ada_points', $new_points );
			
			// Log transaction
			$transactions = get_user_meta( $user_id, 'ada_points_transactions', true );
			if ( ! is_array( $transactions ) ) {
				$transactions = array();
			}
			$transactions[] = array(
				'action'  => 'game_mode_consecutive_day',
				'points'  => $consecutive_day_points,
				'total'   => $new_points,
				'time'    => current_time( 'mysql' ),
			);
			update_user_meta( $user_id, 'ada_points_transactions', $transactions );
		}
		
		// Update last game mode date
		update_user_meta( $user_id, 'ada_game_mode_last_date', $today );
		
		return rest_ensure_response( array(
			'awarded' => $is_consecutive,
			'points'  => $is_consecutive ? $consecutive_day_points : 0,
		) );
	}

	/**
	 * REST: Award message bonus (5 different candidates in 1 hour)
	 * Client count is ignored; awards are computed from server-tracked messages.
	 *
	 * @param WP_REST_Request $request Request object
	 * @return WP_REST_Response
	 */
	public function rest_award_message_bonus( $request ) {
		$user_id = get_current_user_id();
		$result  = $this->maybe_award_message_bonus( $user_id );

		return rest_ensure_response( $result );
	}

	/**
	 * Whether the current user can access a requisition in Game Mode
	 *
	 * @param int $requisition_id Requisition ID
	 * @return bool
	 */
	private function user_can_access_requisition( $requisition_id ) {
		$requisition_id = absint( $requisition_id );
		if ( ! $requisition_id ) {
			return false;
		}

		$user_id  = get_current_user_id();
		$is_admin = current_user_can( 'manage_options' );
		$allowed  = $this->get_user_requisitions( $user_id, $is_admin );

		return in_array( $requisition_id, $allowed, true );
	}

	/**
	 * Whether the current user can access any requisition for a candidate
	 *
	 * @param int $candidate_id Candidate ID
	 * @return bool
	 */
	private function user_can_access_candidate( $candidate_id ) {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}

		$requisitions = Candidate::get_requisitions( $candidate_id );
		foreach ( $requisitions as $req ) {
			if ( ! empty( $req['id'] ) && $this->user_can_access_requisition( (int) $req['id'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a candidate is linked to a requisition
	 *
	 * @param int $candidate_id Candidate ID
	 * @param int $requisition_id Requisition ID
	 * @return bool
	 */
	private function candidate_belongs_to_requisition( $candidate_id, $requisition_id ) {
		$requisitions = Candidate::get_requisitions( $candidate_id );
		foreach ( $requisitions as $req ) {
			if ( (int) $req['id'] === (int) $requisition_id ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Track a Game Mode message and award bonus when threshold is met
	 *
	 * @param int $user_id User ID
	 * @param int $candidate_id Candidate ID
	 * @return array{awarded:bool,points:float|int}
	 */
	private function track_and_maybe_award_message_bonus( $user_id, $candidate_id ) {
		$user_id      = absint( $user_id );
		$candidate_id = absint( $candidate_id );
		if ( ! $user_id || ! $candidate_id ) {
			return array( 'awarded' => false, 'points' => 0 );
		}

		$now   = time();
		$window = 3600;
		$log   = get_user_meta( $user_id, 'ada_game_mode_message_log', true );
		if ( ! is_array( $log ) ) {
			$log = array();
		}

		$log[] = array(
			'candidate_id' => $candidate_id,
			'time'         => $now,
		);

		// Keep only the last hour.
		$log = array_values( array_filter( $log, function( $row ) use ( $now, $window ) {
			return isset( $row['time'], $row['candidate_id'] ) && ( $now - (int) $row['time'] ) < $window;
		} ) );

		update_user_meta( $user_id, 'ada_game_mode_message_log', $log );

		return $this->maybe_award_message_bonus( $user_id );
	}

	/**
	 * Award message bonus from server-tracked log when 5 unique candidates were messaged in 1 hour
	 *
	 * @param int $user_id User ID
	 * @return array{awarded:bool,points:float|int}
	 */
	private function maybe_award_message_bonus( $user_id ) {
		$user_id = absint( $user_id );
		$log     = get_user_meta( $user_id, 'ada_game_mode_message_log', true );
		if ( ! is_array( $log ) ) {
			return array( 'awarded' => false, 'points' => 0 );
		}

		$now = time();
		$unique = array();
		foreach ( $log as $row ) {
			if ( empty( $row['candidate_id'] ) || empty( $row['time'] ) ) {
				continue;
			}
			if ( ( $now - (int) $row['time'] ) >= 3600 ) {
				continue;
			}
			$unique[ (int) $row['candidate_id'] ] = true;
		}

		if ( count( $unique ) < 5 ) {
			return array( 'awarded' => false, 'points' => 0 );
		}

		$last_bonus = (int) get_user_meta( $user_id, 'ada_game_mode_last_message_bonus', true );
		if ( $last_bonus && ( $now - $last_bonus ) < 3600 ) {
			return array( 'awarded' => false, 'points' => 0 );
		}

		$points_map = get_option( 'ada_points_map', array() );
		$message_bonus_points = isset( $points_map['game_mode_message_bonus'] ) ? floatval( $points_map['game_mode_message_bonus'] ) : 5;

		$current_points = intval( get_user_meta( $user_id, 'ada_points', true ) );
		$new_points = $current_points + $message_bonus_points;
		update_user_meta( $user_id, 'ada_points', $new_points );

		$transactions = get_user_meta( $user_id, 'ada_points_transactions', true );
		if ( ! is_array( $transactions ) ) {
			$transactions = array();
		}
		$transactions[] = array(
			'action' => 'game_mode_message_bonus',
			'points' => $message_bonus_points,
			'total'  => $new_points,
			'time'   => current_time( 'mysql' ),
		);
		update_user_meta( $user_id, 'ada_points_transactions', $transactions );
		update_user_meta( $user_id, 'ada_game_mode_last_message_bonus', $now );
		// Reset the rolling window after an award so the same messages cannot be reused.
		update_user_meta( $user_id, 'ada_game_mode_message_log', array() );

		return array(
			'awarded' => true,
			'points'  => $message_bonus_points,
		);
	}
}


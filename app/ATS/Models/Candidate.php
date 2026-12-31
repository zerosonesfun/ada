<?php
/**
 * Ada Theme - Candidate Model
 *
 * @package AdaTheme\ATS\Models
 * @author Billy Wilcosky
 * @since 1.0.0
 */

namespace AdaTheme\ATS\Models;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Candidate model
 */
class Candidate {

	/**
	 * Get candidate by ID
	 *
	 * @param int $candidate_id Candidate post ID
	 * @return array|null Candidate data or null
	 */
	public static function get( $candidate_id ) {
		$post = get_post( $candidate_id );
		
		if ( ! $post || 'ada_candidate' !== $post->post_type ) {
			return null;
		}

		$meta = get_post_meta( $candidate_id );

		$data = array(
			'id'            => $candidate_id,
			'name'          => $post->post_title,
			'description'   => $post->post_content,
			'status'        => self::get_status( $candidate_id ),
			'requisition_id' => get_post_meta( $candidate_id, 'ada_requisition_id', true ),
			'requisitions'  => self::get_requisitions( $candidate_id ),
			'email'         => get_post_meta( $candidate_id, 'ada_email', true ),
			'phone'         => get_post_meta( $candidate_id, 'ada_phone', true ),
			'resume_url'    => \AdaTheme\ATS\ResumeStorage::get_download_url( $candidate_id ),
			'parsed_resume_text' => get_post_meta( $candidate_id, 'ada_parsed_resume_text', true ),
			'resume_parsed' => (bool) get_post_meta( $candidate_id, 'ada_resume_parsed', true ),
			'application_incomplete' => (bool) get_post_meta( $candidate_id, 'ada_application_incomplete', true ),
			'application_complete' => (bool) get_post_meta( $candidate_id, 'ada_application_complete', true ),
			'created'       => $post->post_date,
			'timeline'      => self::get_timeline( $candidate_id ), // Legacy: global timeline (for backward compatibility)
			'notes'         => self::get_notes( $candidate_id ),
			'rating'        => self::get_rating( $candidate_id ),
			'user_rating'   => is_user_logged_in() ? self::get_user_rating( $candidate_id, get_current_user_id() ) : 0,
			'tags'          => self::get_tags( $candidate_id ),
			'assigned_recruiter' => self::get_assigned_recruiter( $candidate_id ),
		);

		// Get all custom fields (exclude resume_* / tags — handled separately; never leak private path)
		foreach ( $meta as $key => $value ) {
			if ( strpos( $key, 'ada_' ) === 0 ) {
				$field_name = str_replace( 'ada_', '', $key );
				if ( ! in_array( $field_name, array( 'resume_url', 'resume_path', 'tags' ), true ) ) {
					$data[ $field_name ] = is_array( $value ) ? $value[0] : $value;
				}
			}
		}

		return $data;
	}

	/**
	 * Get candidate status for a specific requisition
	 *
	 * @param int $candidate_id Candidate post ID
	 * @param int $requisition_id Requisition ID (optional, for per-requisition status)
	 * @return string Status
	 */
	public static function get_status( $candidate_id, $requisition_id = null ) {
		// If requisition_id provided, get per-requisition status
		if ( $requisition_id ) {
			$status = get_post_meta( $candidate_id, 'ada_status_requisition_' . $requisition_id, true );
			if ( $status ) {
				return $status;
			}
			// Fallback to first available status if no status set for this requisition
			$all_statuses = self::get_all_statuses();
			if ( ! empty( $all_statuses ) && isset( $all_statuses[0] ) ) {
				return $all_statuses[0]['slug'] ?? '';
			}
			return '';
		}

		// Legacy: Get global status (for backward compatibility)
		$terms = wp_get_object_terms( $candidate_id, 'ada_candidate_status' );
		
		if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
			return $terms[0]->slug;
		}

		$meta_status = get_post_meta( $candidate_id, 'ada_status', true );
		if ( $meta_status ) {
			return $meta_status;
		}

		// Fallback to first available status if no status set
		$all_statuses = self::get_all_statuses();
		if ( ! empty( $all_statuses ) && isset( $all_statuses[0] ) ) {
			return $all_statuses[0]['slug'] ?? '';
		}

		return '';
	}

	/**
	 * Set candidate status for a specific requisition
	 *
	 * @param int $candidate_id Candidate post ID
	 * @param string $status Status slug
	 * @param int $requisition_id Requisition ID (optional, for per-requisition status)
	 * @return bool Success
	 */
	public static function set_status( $candidate_id, $status, $requisition_id = null ) {
		if ( $requisition_id ) {
			// Store per-requisition status
			update_post_meta( $candidate_id, 'ada_status_requisition_' . $requisition_id, $status );
			return true;
		}

		// Legacy: Set global status (for backward compatibility)
		wp_set_object_terms( $candidate_id, $status, 'ada_candidate_status' );
		update_post_meta( $candidate_id, 'ada_status', $status );
		return true;
	}

	/**
	 * Get candidate timeline for a specific requisition
	 *
	 * @param int $candidate_id Candidate post ID
	 * @param int $requisition_id Requisition ID (optional, for per-requisition timeline)
	 * @return array Timeline events
	 */
	public static function get_timeline( $candidate_id, $requisition_id = null ) {
		$global = get_post_meta( $candidate_id, 'ada_timeline', true );
		if ( ! is_array( $global ) ) {
			$global = array();
		}

		if ( $requisition_id ) {
			$per_req = get_post_meta( $candidate_id, 'ada_timeline_requisition_' . $requisition_id, true );
			if ( ! is_array( $per_req ) ) {
				$per_req = array();
			}
			// Merge global + per-requisition so resume-first uploads still show with apply events.
			$timeline = array_merge( $global, $per_req );
			$timeline = self::dedupe_timeline_events( $timeline );
		} else {
			$timeline = $global;
		}

		// Sort timeline by time (newest first)
		usort( $timeline, function( $a, $b ) {
			$time_a = isset( $a['time'] ) ? strtotime( $a['time'] ) : 0;
			$time_b = isset( $b['time'] ) ? strtotime( $b['time'] ) : 0;
			return $time_b - $time_a; // Descending order (newest first)
		} );

		return $timeline;
	}

	/**
	 * Remove duplicate timeline rows (same action/time/notes).
	 *
	 * @param array $timeline Timeline events.
	 * @return array
	 */
	private static function dedupe_timeline_events( $timeline ) {
		$seen   = array();
		$result = array();
		foreach ( $timeline as $event ) {
			if ( ! is_array( $event ) ) {
				continue;
			}
			$key = md5(
				( $event['action'] ?? '' ) . '|' .
				( $event['time'] ?? '' ) . '|' .
				( $event['notes'] ?? '' ) . '|' .
				(string) ( $event['user_id'] ?? '' )
			);
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$result[]     = $event;
		}
		return $result;
	}

	/**
	 * Soften historical "incomplete application" resume notes after completion.
	 *
	 * @param int $candidate_id    Candidate ID.
	 * @param int $requisition_id  Optional requisition ID.
	 */
	public static function clear_incomplete_resume_notes( $candidate_id, $requisition_id = 0 ) {
		$keys = array( 'ada_timeline' );
		if ( $requisition_id ) {
			$keys[] = 'ada_timeline_requisition_' . absint( $requisition_id );
		}

		// Also heal any other per-requisition timelines on this candidate.
		$all_meta = get_post_meta( $candidate_id );
		if ( is_array( $all_meta ) ) {
			foreach ( array_keys( $all_meta ) as $meta_key ) {
				if ( 0 === strpos( $meta_key, 'ada_timeline_requisition_' ) && ! in_array( $meta_key, $keys, true ) ) {
					$keys[] = $meta_key;
				}
			}
		}

		foreach ( $keys as $meta_key ) {
			$timeline = get_post_meta( $candidate_id, $meta_key, true );
			if ( ! is_array( $timeline ) || empty( $timeline ) ) {
				continue;
			}

			$changed = false;
			foreach ( $timeline as $index => $event ) {
				if ( empty( $event['action'] ) || 'resume_uploaded' !== $event['action'] ) {
					continue;
				}
				$notes = isset( $event['notes'] ) ? (string) $event['notes'] : '';
				if ( '' === $notes || false === stripos( $notes, 'incomplete' ) ) {
					continue;
				}
				$timeline[ $index ]['notes'] = __( 'Resume uploaded', 'ada-theme' );
				$changed                     = true;
			}

			if ( $changed ) {
				update_post_meta( $candidate_id, $meta_key, $timeline );
			}
		}
	}

	/**
	 * Add timeline event for a specific requisition
	 *
	 * @param int    $candidate_id Candidate post ID
	 * @param string $action       Action performed
	 * @param int    $user_id      User ID who performed action
	 * @param string $notes        Optional notes
	 * @param int    $requisition_id Requisition ID (optional, for per-requisition timeline)
	 */
	public static function add_timeline_event( $candidate_id, $action, $user_id, $notes = '', $requisition_id = null ) {
		// Read the raw store for this bucket only (do not use get_timeline merge).
		if ( $requisition_id ) {
			$timeline = get_post_meta( $candidate_id, 'ada_timeline_requisition_' . $requisition_id, true );
		} else {
			$timeline = get_post_meta( $candidate_id, 'ada_timeline', true );
		}
		if ( ! is_array( $timeline ) ) {
			$timeline = array();
		}

		$user      = get_userdata( $user_id );
		$user_name = $user ? $user->display_name : __( 'System', 'ada-theme' );

		$timeline[] = array(
			'action'    => sanitize_text_field( $action ),
			'user_id'   => absint( $user_id ),
			'user_name' => $user_name,
			'time'      => current_time( 'mysql' ),
			'notes'     => sanitize_textarea_field( $notes ),
		);

		if ( $requisition_id ) {
			update_post_meta( $candidate_id, 'ada_timeline_requisition_' . $requisition_id, $timeline );
		} else {
			update_post_meta( $candidate_id, 'ada_timeline', $timeline );
		}
	}

	/**
	 * Get candidates by requisition
	 *
	 * @param int $requisition_id Requisition ID
	 * @return array Candidates
	 */
	public static function get_by_requisition( $requisition_id ) {
		$candidates = get_posts( array(
			'post_type'      => 'ada_candidate',
			'posts_per_page' => -1,
			'meta_query'     => array(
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
			),
		) );

		$results = array();
		foreach ( $candidates as $candidate ) {
			$results[] = self::get( $candidate->ID );
		}

		return $results;
	}

	/**
	 * Get all requisitions for a candidate
	 *
	 * @param int $candidate_id Candidate post ID
	 * @return array Requisitions (with ID, title, status)
	 */
	public static function get_requisitions( $candidate_id ) {
		$requisitions = array();
		
		// Get primary requisition ID
		$primary_req_id = get_post_meta( $candidate_id, 'ada_requisition_id', true );
		if ( $primary_req_id ) {
			$requisitions[] = absint( $primary_req_id );
		}
		
		// Get additional requisition IDs (stored as array)
		$additional_req_ids = get_post_meta( $candidate_id, 'ada_requisition_ids', true );
		if ( is_array( $additional_req_ids ) ) {
			$requisitions = array_merge( $requisitions, array_map( 'absint', $additional_req_ids ) );
		} elseif ( is_string( $additional_req_ids ) && preg_match( '/^a:\d+:/', $additional_req_ids ) ) {
			// Handle serialized array
			$unserialized = maybe_unserialize( $additional_req_ids );
			if ( is_array( $unserialized ) ) {
				$requisitions = array_merge( $requisitions, array_map( 'absint', $unserialized ) );
			}
		}
		
		// Remove duplicates and empty values
		$requisitions = array_unique( array_filter( $requisitions ) );
		
		// Get requisition details
		$requisition_data = array();
		foreach ( $requisitions as $req_id ) {
			$req = get_post( $req_id );
			if ( $req && 'ada_requisition' === $req->post_type ) {
				// Get assigned recruiter info
				$assigned_recruiter_id = get_post_meta( $req_id, 'ada_assigned_recruiter', true );
				$assigned_recruiter_name = '';
				if ( $assigned_recruiter_id ) {
					$recruiter = get_userdata( $assigned_recruiter_id );
					$assigned_recruiter_name = $recruiter ? $recruiter->display_name : __( 'Unknown', 'ada-theme' );
				}

				$requisition_data[] = array(
					'id'     => $req_id,
					'title'  => get_the_title( $req_id ),
					'status' => get_post_meta( $req_id, 'ada_requisition_status', true ),
					'assigned_recruiter_id' => $assigned_recruiter_id ? absint( $assigned_recruiter_id ) : null,
					'assigned_recruiter_name' => $assigned_recruiter_name,
					'post_date' => $req->post_date, // Include post date for sorting
				);
			}
		}
		
		return $requisition_data;
	}

	/**
	 * Add requisition to candidate
	 *
	 * @param int $candidate_id Candidate post ID
	 * @param int $requisition_id Requisition ID
	 * @return bool Success
	 */
	public static function add_requisition( $candidate_id, $requisition_id ) {
		$requisition_id = absint( $requisition_id );
		if ( ! $requisition_id ) {
			return false;
		}
		
		// Get existing requisitions
		$existing = self::get_requisitions( $candidate_id );
		$existing_ids = array_column( $existing, 'id' );
		
		// If already linked, return true
		if ( in_array( $requisition_id, $existing_ids, true ) ) {
			return true;
		}
		
		// If no primary requisition, set this as primary
		$primary_req_id = get_post_meta( $candidate_id, 'ada_requisition_id', true );
		if ( ! $primary_req_id ) {
			update_post_meta( $candidate_id, 'ada_requisition_id', $requisition_id );
			return true;
		}
		
		// Add to additional requisitions
		$additional = get_post_meta( $candidate_id, 'ada_requisition_ids', true );
		if ( ! is_array( $additional ) ) {
			$additional = array();
		}
		$additional[] = $requisition_id;
		$additional = array_unique( array_filter( $additional ) );
		update_post_meta( $candidate_id, 'ada_requisition_ids', $additional );
		
		return true;
	}

	/**
	 * Check for duplicate candidate by email
	 *
	 * @param string $email Email address
	 * @return int|false Candidate ID or false
	 */
	public static function find_duplicate( $email ) {
		$candidates = get_posts( array(
			'post_type'      => 'ada_candidate',
			'posts_per_page' => 1,
			'meta_query'     => array(
				array(
					'key'   => 'ada_email',
					'value' => sanitize_email( $email ),
				),
			),
		) );

		if ( ! empty( $candidates ) ) {
			return $candidates[0]->ID;
		}

		return false;
	}

	/**
	 * Check for duplicate candidate by email, name, and requisition
	 *
	 * @param string $email         Email address
	 * @param string $name          Candidate name
	 * @param int    $requisition_id Requisition ID
	 * @return int|false Candidate ID or false
	 */
	public static function find_duplicate_for_requisition( $email, $name, $requisition_id ) {
		$requisition_id = absint( $requisition_id );
		if ( ! $requisition_id ) {
			return false;
		}

		// Normalize email for comparison
		$normalized_email = strtolower( trim( sanitize_email( $email ) ) );
		if ( empty( $normalized_email ) ) {
			return false;
		}

		// Get all candidates with matching email
		$candidates = get_posts( array(
			'post_type'      => 'ada_candidate',
			'posts_per_page' => -1,
			'meta_query'     => array(
				array(
					'key'   => 'ada_email',
					'value' => $normalized_email,
					'compare' => '=',
				),
			),
		) );

		if ( empty( $candidates ) ) {
			return false;
		}

		// Normalize input name for comparison (remove extra spaces, lowercase)
		$normalized_input_name = preg_replace( '/\s+/', ' ', strtolower( trim( $name ) ) );

		// Check each candidate for matching requisition
		foreach ( $candidates as $candidate ) {
			// Check if candidate is linked to this requisition
			$primary_req = get_post_meta( $candidate->ID, 'ada_requisition_id', true );
			$is_linked_to_requisition = false;
			
			if ( $primary_req == $requisition_id ) {
				$is_linked_to_requisition = true;
			} else {
				// Check additional requisitions
				$additional_reqs = get_post_meta( $candidate->ID, 'ada_requisition_ids', true );
				if ( is_array( $additional_reqs ) && in_array( $requisition_id, $additional_reqs, true ) ) {
					$is_linked_to_requisition = true;
				} else {
					// Also check via get_requisitions method
					$all_requisitions = self::get_requisitions( $candidate->ID );
					foreach ( $all_requisitions as $req ) {
						if ( $req['id'] == $requisition_id ) {
							$is_linked_to_requisition = true;
							break;
						}
					}
				}
			}
			
			if ( ! $is_linked_to_requisition ) {
				continue;
			}
			
			// If linked to requisition, check if it's an incomplete application
			// If incomplete, match by email + requisition (name can vary)
			$is_incomplete = get_post_meta( $candidate->ID, 'ada_application_incomplete', true );
			if ( $is_incomplete ) {
				return $candidate->ID;
			}
			
			// For complete applications, also check name match (more flexible)
			$candidate_name = get_the_title( $candidate->ID );
			$normalized_candidate_name = preg_replace( '/\s+/', ' ', strtolower( trim( $candidate_name ) ) );
			
			// Check if names match (case-insensitive, normalized spaces)
			if ( $normalized_candidate_name === $normalized_input_name ) {
				return $candidate->ID;
			}
			
			// Also try matching by removing all spaces (handles "John Doe" vs "JohnDoe")
			$candidate_name_no_spaces = str_replace( ' ', '', $normalized_candidate_name );
			$input_name_no_spaces = str_replace( ' ', '', $normalized_input_name );
			if ( ! empty( $candidate_name_no_spaces ) && $candidate_name_no_spaces === $input_name_no_spaces ) {
				return $candidate->ID;
			}
		}

		return false;
	}

	/**
	 * Normalize an applicant email for identity checks.
	 *
	 * @param string $email Email address.
	 * @return string
	 */
	public static function normalize_application_email( $email ) {
		return strtolower( trim( sanitize_email( (string) $email ) ) );
	}

	/**
	 * Default applicant-facing message when the active-application cap is reached.
	 *
	 * @return string
	 */
	public static function get_default_active_application_limit_message() {
		return __( 'You are being considered for {limit} jobs. In order to ensure we have time to properly review all applicants, we do not allow more than {limit} active applications at a time. If you receive a notice that you are no longer being considered for a job, then you can come back and apply.', 'ada-theme' );
	}

	/**
	 * Applicant-facing message for the active-application cap.
	 *
	 * @param int $limit Saved cap.
	 * @return string
	 */
	public static function get_active_application_limit_message( $limit ) {
		$message = (string) get_option( 'ada_max_active_applications_message', '' );
		if ( '' === trim( $message ) ) {
			$message = self::get_default_active_application_limit_message();
		}

		$message = wp_strip_all_tags( $message );

		return str_replace( '{limit}', (string) absint( $limit ), $message );
	}

	/**
	 * Whether the current user is exempt from public application limits.
	 *
	 * @return bool
	 */
	public static function current_user_can_bypass_application_limits() {
		return current_user_can( 'edit_ada_candidates' ) || current_user_can( 'manage_options' );
	}

	/**
	 * Find candidate IDs stored with an email address.
	 *
	 * One lookup by email. Does not load every candidate on the site.
	 *
	 * @param string $email Email address.
	 * @return int[]
	 */
	public static function get_candidate_ids_by_email( $email ) {
		$normalized = self::normalize_application_email( $email );
		if ( '' === $normalized ) {
			return array();
		}

		global $wpdb;

		// LOWER() matches emails saved with different capitalization.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT pm.post_id
				FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key = 'ada_email'
					AND LOWER(TRIM(pm.meta_value)) = %s
					AND p.post_type = 'ada_candidate'
					AND p.post_status = 'publish'",
				$normalized
			)
		);

		$ids = array_values( array_unique( array_map( 'absint', (array) $ids ) ) );
		if ( ! empty( $ids ) ) {
			update_meta_cache( 'post', $ids );
		}

		return $ids;
	}

	/**
	 * Option name for the per-email public application lock.
	 *
	 * @param string $email Normalized email.
	 * @return string
	 */
	private static function get_application_lock_key( $email ) {
		return 'ada_apply_lock_' . md5( $email );
	}

	/**
	 * Serialize public apply and resume-upload checks for one email.
	 *
	 * @param string $email Email address.
	 * @return bool True when this request holds the lock or no lock is needed.
	 */
	public static function acquire_public_application_lock( $email ) {
		if ( self::current_user_can_bypass_application_limits() ) {
			return true;
		}

		$email = self::normalize_application_email( $email );
		if ( '' === $email ) {
			return true;
		}

		$key = self::get_application_lock_key( $email );
		$raw = self::get_application_lock_raw_value( $key );
		if ( null !== $raw && self::application_lock_is_stale( $raw ) ) {
			self::delete_application_lock_if_raw_value( $key, $raw );
		}

		$token = wp_generate_password( 20, false, false );
		$value = time() . '|' . $token;
		if ( ! add_option( $key, $value, '', 'no' ) ) {
			return false;
		}

		self::application_lock_tokens( $email, $token );

		return true;
	}

	/**
	 * Release the per-email public application lock held by this request.
	 *
	 * @param string $email Email address.
	 */
	public static function release_public_application_lock( $email ) {
		$email = self::normalize_application_email( $email );
		$token = self::application_lock_tokens( $email );
		if ( '' === $email || '' === $token ) {
			return;
		}

		$key = self::get_application_lock_key( $email );
		$raw = self::get_application_lock_raw_value( $key );
		if ( null === $raw || ! self::application_lock_token_matches( $raw, $token ) ) {
			return;
		}

		self::delete_application_lock_if_raw_value( $key, $raw );
		self::application_lock_tokens( $email, '' );
	}

	/**
	 * Remember or read the lock token for this request.
	 *
	 * @param string      $email Normalized email.
	 * @param string|null $token Token to store, empty string to clear, or null to read.
	 * @return string
	 */
	private static function application_lock_tokens( $email, $token = null ) {
		static $tokens = array();

		if ( null === $token ) {
			return isset( $tokens[ $email ] ) ? $tokens[ $email ] : '';
		}

		if ( '' === $token ) {
			unset( $tokens[ $email ] );
			return '';
		}

		$tokens[ $email ] = $token;

		return $token;
	}

	/**
	 * Read the stored lock value without unserializing surprises.
	 *
	 * @param string $key Option name.
	 * @return string|null
	 */
	private static function get_application_lock_raw_value( $key ) {
		global $wpdb;

		$raw = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
				$key
			)
		);

		return null === $raw ? null : (string) $raw;
	}

	/**
	 * Whether a stored lock value is older than the lock timeout.
	 *
	 * @param string $raw Stored option value.
	 * @return bool
	 */
	private static function application_lock_is_stale( $raw ) {
		$parts = explode( '|', $raw, 2 );
		$time  = isset( $parts[0] ) ? absint( $parts[0] ) : 0;

		return $time < 1 || ( time() - $time ) > 20;
	}

	/**
	 * Whether a stored lock value belongs to this request.
	 *
	 * @param string $raw   Stored option value.
	 * @param string $token Request token.
	 * @return bool
	 */
	private static function application_lock_token_matches( $raw, $token ) {
		$parts = explode( '|', $raw, 2 );

		return isset( $parts[1] ) && hash_equals( $parts[1], $token );
	}

	/**
	 * Delete a lock only when it still has the value this request observed.
	 *
	 * @param string $key Option name.
	 * @param string $raw Expected option value.
	 */
	private static function delete_application_lock_if_raw_value( $key, $raw ) {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
				$key,
				$raw
			)
		);
		wp_cache_delete( $key, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
	}

	/**
	 * Whether an application has been submitted.
	 *
	 * Incomplete drafts are excluded. Staff-created records without the
	 * incomplete flag count as completed applications.
	 *
	 * @param int $candidate_id Candidate post ID.
	 * @return bool
	 */
	public static function is_completed_application( $candidate_id ) {
		return ! (bool) get_post_meta( $candidate_id, 'ada_application_incomplete', true );
	}

	/**
	 * Requisition IDs linked to a candidate.
	 *
	 * @param int $candidate_id Candidate post ID.
	 * @return int[]
	 */
	public static function get_linked_requisition_ids( $candidate_id ) {
		$requisitions = array();

		$primary_req_id = get_post_meta( $candidate_id, 'ada_requisition_id', true );
		if ( $primary_req_id ) {
			$requisitions[] = absint( $primary_req_id );
		}

		$additional_req_ids = get_post_meta( $candidate_id, 'ada_requisition_ids', true );
		if ( is_array( $additional_req_ids ) ) {
			$requisitions = array_merge( $requisitions, array_map( 'absint', $additional_req_ids ) );
		} elseif ( is_string( $additional_req_ids ) && preg_match( '/^a:\d+:/', $additional_req_ids ) ) {
			$unserialized = maybe_unserialize( $additional_req_ids );
			if ( is_array( $unserialized ) ) {
				$requisitions = array_merge( $requisitions, array_map( 'absint', $unserialized ) );
			}
		}

		return array_values( array_unique( array_filter( $requisitions ) ) );
	}

	/**
	 * Whether a per-job status means the applicant is no longer being considered as active.
	 *
	 * Rejected and hired applications are not active.
	 *
	 * @param string $status_slug Status or substep slug.
	 * @return bool
	 */
	public static function is_inactive_application_status( $status_slug ) {
		$parent   = self::get_parent_status( $status_slug );
		$parent   = $parent ? $parent : $status_slug;
		$rejected = self::get_rejected_status();
		$hired    = self::get_hired_status();

		if ( $rejected && $parent === $rejected ) {
			return true;
		}

		if ( $hired && $parent === $hired ) {
			return true;
		}

		return false;
	}

	/**
	 * Completed applications for an email, keyed by requisition.
	 *
	 * @param string $email Email address.
	 * @return array<int, array<int, string>> Map of requisition ID to list of status slugs.
	 */
	public static function get_completed_applications_by_email( $email ) {
		static $cache = array();

		$normalized = self::normalize_application_email( $email );
		if ( isset( $cache[ $normalized ] ) ) {
			return $cache[ $normalized ];
		}

		$applications = array();

		foreach ( self::get_candidate_ids_by_email( $email ) as $candidate_id ) {
			if ( ! self::is_completed_application( $candidate_id ) ) {
				continue;
			}

			foreach ( self::get_linked_requisition_ids( $candidate_id ) as $requisition_id ) {
				$requisition = get_post( $requisition_id );
				if ( ! $requisition || 'ada_requisition' !== $requisition->post_type ) {
					continue;
				}

				if ( ! isset( $applications[ $requisition_id ] ) ) {
					$applications[ $requisition_id ] = array();
				}
				$applications[ $requisition_id ][] = self::get_status( $candidate_id, $requisition_id );
			}
		}

		$cache[ $normalized ] = $applications;

		return $applications;
	}

	/**
	 * Whether this email already has a completed application for the job that is not rejected.
	 *
	 * @param string $email          Email address.
	 * @param int    $requisition_id Requisition ID.
	 * @return bool
	 */
	public static function has_blocking_application_for_job( $email, $requisition_id ) {
		$requisition_id = absint( $requisition_id );
		$rejected       = self::get_rejected_status();
		$applications   = self::get_completed_applications_by_email( $email );

		if ( ! $requisition_id || empty( $applications[ $requisition_id ] ) ) {
			return false;
		}

		foreach ( $applications[ $requisition_id ] as $status ) {
			$parent = self::get_parent_status( $status );
			$parent = $parent ? $parent : $status;
			if ( ! $rejected || $parent !== $rejected ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Requisition IDs this email is currently being considered for.
	 *
	 * @param string $email Email address.
	 * @return int[]
	 */
	public static function get_active_application_requisition_ids( $email ) {
		$active = array();

		foreach ( self::get_completed_applications_by_email( $email ) as $requisition_id => $statuses ) {
			foreach ( $statuses as $status ) {
				if ( ! self::is_inactive_application_status( $status ) ) {
					$active[] = (int) $requisition_id;
					break;
				}
			}
		}

		return array_values( array_unique( $active ) );
	}

	/**
	 * Block a public apply or resume upload when application limits are exceeded.
	 *
	 * @param string $email          Email address.
	 * @param int    $requisition_id Requisition ID.
	 * @return true|\WP_Error True when allowed.
	 */
	public static function get_public_application_block( $email, $requisition_id ) {
		if ( self::current_user_can_bypass_application_limits() ) {
			return true;
		}

		$email          = self::normalize_application_email( $email );
		$requisition_id = absint( $requisition_id );

		if ( '' === $email || ! $requisition_id ) {
			return true;
		}

		if ( self::has_blocking_application_for_job( $email, $requisition_id ) ) {
			return new \WP_Error(
				'already_applied',
				__( 'You have already applied to this job.', 'ada-theme' ),
				array( 'status' => 400 )
			);
		}

		$limit = absint( get_option( 'ada_max_active_applications', 0 ) );
		if ( $limit < 1 ) {
			return true;
		}

		$active_ids = self::get_active_application_requisition_ids( $email );
		if ( count( $active_ids ) >= $limit ) {
			return new \WP_Error(
				'application_limit_reached',
				self::get_active_application_limit_message( $limit ),
				array( 'status' => 400 )
			);
		}

		return true;
	}

	/**
	 * Find candidate by form session key and requisition
	 *
	 * @param string $session_key    Form session key
	 * @param int    $requisition_id Requisition ID
	 * @return int|false Candidate ID or false
	 */
	public static function find_by_session_key( $session_key, $requisition_id ) {
		$requisition_id = absint( $requisition_id );
		if ( ! $requisition_id || empty( $session_key ) ) {
			return false;
		}

		// Get all candidates with matching session key
		$candidates = get_posts( array(
			'post_type'      => 'ada_candidate',
			'posts_per_page' => -1,
			'meta_query'     => array(
				array(
					'key'   => 'ada_form_session_key',
					'value' => sanitize_text_field( $session_key ),
				),
			),
		) );

		if ( empty( $candidates ) ) {
			return false;
		}

		// Check each candidate for matching requisition
		foreach ( $candidates as $candidate ) {
			// Check if candidate is linked to this requisition
			$primary_req = get_post_meta( $candidate->ID, 'ada_requisition_id', true );
			if ( $primary_req == $requisition_id ) {
				return $candidate->ID;
			}
			
			// Check additional requisitions
			$additional_reqs = get_post_meta( $candidate->ID, 'ada_requisition_ids', true );
			if ( is_array( $additional_reqs ) && in_array( $requisition_id, $additional_reqs, true ) ) {
				return $candidate->ID;
			}
			
			// Also check via get_requisitions method
			$all_requisitions = self::get_requisitions( $candidate->ID );
			foreach ( $all_requisitions as $req ) {
				if ( $req['id'] == $requisition_id ) {
					return $candidate->ID;
				}
			}
		}

		return false;
	}

	/**
	 * Get candidate notes (internal notes separate from timeline)
	 *
	 * @param int $candidate_id Candidate post ID
	 * @return array Notes
	 */
	public static function get_notes( $candidate_id ) {
		$notes = get_post_meta( $candidate_id, 'ada_notes', true );
		if ( ! is_array( $notes ) ) {
			return array();
		}
		
		// Sort by time (newest first)
		usort( $notes, function( $a, $b ) {
			$time_a = isset( $a['time'] ) ? strtotime( $a['time'] ) : 0;
			$time_b = isset( $b['time'] ) ? strtotime( $b['time'] ) : 0;
			return $time_b - $time_a;
		} );
		
		return $notes;
	}

	/**
	 * Add candidate note
	 *
	 * @param int    $candidate_id Candidate post ID
	 * @param string $note_content Note content
	 * @param int    $user_id      User ID who added note
	 * @return bool Success
	 */
	public static function add_note( $candidate_id, $note_content, $user_id ) {
		$notes = self::get_notes( $candidate_id );
		
		$user = get_userdata( $user_id );
		$user_name = $user ? $user->display_name : __( 'System', 'ada-theme' );
		
		$notes[] = array(
			'content'   => wp_kses_post( $note_content ),
			'user_id'   => absint( $user_id ),
			'user_name' => $user_name,
			'time'      => current_time( 'mysql' ),
		);

		update_post_meta( $candidate_id, 'ada_notes', $notes );
		
		// Also add to timeline
		self::add_timeline_event( $candidate_id, 'note_added', $user_id, wp_strip_all_tags( $note_content ) );
		
		return true;
	}

	/**
	 * Get candidate rating (average of all recruiter ratings)
	 *
	 * @param int $candidate_id Candidate post ID
	 * @return float Average rating (0-5), rounded to 1 decimal place
	 */
	public static function get_rating( $candidate_id ) {
		$ratings = get_post_meta( $candidate_id, 'ada_ratings', true );
		
		// Backward compatibility: if old single rating exists, migrate it
		if ( ! is_array( $ratings ) ) {
			$old_rating = absint( get_post_meta( $candidate_id, 'ada_rating', true ) );
			if ( $old_rating > 0 ) {
				// Migrate old rating to new format (assign to user 0 as legacy)
				$ratings = array( 0 => $old_rating );
				update_post_meta( $candidate_id, 'ada_ratings', $ratings );
				// Keep old meta for backward compatibility but use new system
			} else {
				$ratings = array();
			}
		}
		
		if ( empty( $ratings ) || ! is_array( $ratings ) ) {
			return 0;
		}
		
		// Calculate average
		$sum = array_sum( $ratings );
		$count = count( $ratings );
		
		if ( $count === 0 ) {
			return 0;
		}
		
		$average = $sum / $count;
		return round( $average, 1 );
	}

	/**
	 * Get individual rating by user
	 *
	 * @param int $candidate_id Candidate post ID
	 * @param int $user_id      User ID
	 * @return int Rating (0-5) or 0 if not rated
	 */
	public static function get_user_rating( $candidate_id, $user_id ) {
		$ratings = get_post_meta( $candidate_id, 'ada_ratings', true );
		
		if ( ! is_array( $ratings ) ) {
			return 0;
		}
		
		return isset( $ratings[ $user_id ] ) ? absint( $ratings[ $user_id ] ) : 0;
	}

	/**
	 * Set candidate rating for a specific user
	 *
	 * @param int $candidate_id Candidate post ID
	 * @param int $user_id      User ID who is rating
	 * @param int $rating       Rating (0-5)
	 * @return bool Success
	 */
	public static function set_rating( $candidate_id, $user_id, $rating ) {
		$rating = absint( $rating );
		if ( $rating < 0 || $rating > 5 ) {
			return false;
		}
		
		$user_id = absint( $user_id );
		if ( ! $user_id ) {
			return false;
		}
		
		// Get existing ratings
		$ratings = get_post_meta( $candidate_id, 'ada_ratings', true );
		if ( ! is_array( $ratings ) ) {
			$ratings = array();
		}
		
		// Update or add this user's rating
		$ratings[ $user_id ] = $rating;
		
		// Save all ratings
		update_post_meta( $candidate_id, 'ada_ratings', $ratings );
		
		// Also update the average for backward compatibility
		$average = self::get_rating( $candidate_id );
		update_post_meta( $candidate_id, 'ada_rating', round( $average ) );
		
		return true;
	}

	/**
	 * Get candidate tags
	 *
	 * @param int $candidate_id Candidate post ID
	 * @return array Tags
	 */
	public static function get_tags( $candidate_id ) {
		$tags = get_post_meta( $candidate_id, 'ada_tags', true );
		
		// If empty, return empty array
		if ( empty( $tags ) ) {
			return array();
		}
		
		// Always try to unserialize first, regardless of type
		// WordPress may have auto-serialized it, or it might be stored as a serialized string
		$unserialized = maybe_unserialize( $tags );
		
		// If unserialization produced an array, use it
		if ( is_array( $unserialized ) ) {
			$tags = $unserialized;
		} elseif ( is_string( $tags ) ) {
			// If it's still a string, check if it looks like serialized data
			if ( preg_match( '/^a:\d+:/', $tags ) ) {
				// Try direct unserialize (bypass maybe_unserialize which might not catch all cases)
				$direct_unserialized = @unserialize( $tags );
				if ( is_array( $direct_unserialized ) ) {
					$tags = $direct_unserialized;
						// Fix the stored value to prevent future issues
						update_post_meta( $candidate_id, 'ada_tags', $tags );
					} else {
					// If it's a plain string (not serialized), convert to array
					$tags = array( $tags );
				}
			} else {
				// If it's a plain string (not serialized), convert to array
				$tags = array( $tags );
			}
		}
		
		// Ensure we return an array
		if ( ! is_array( $tags ) ) {
			$tags = array();
		}
		
		// Clean up any empty values and ensure all values are strings
		// Also handle cases where array elements might be serialized strings
		$cleaned_tags = array();
		foreach ( $tags as $tag ) {
			if ( ! is_string( $tag ) ) {
				continue;
			}
			
			// Check if this tag is a serialized string
			if ( preg_match( '/^a:\d+:/', $tag ) ) {
				// Try to unserialize it
				$unserialized = @unserialize( $tag );
				if ( is_array( $unserialized ) && ! empty( $unserialized ) ) {
					// If it's an array, extract the string values
					foreach ( $unserialized as $item ) {
						if ( is_string( $item ) && ! empty( trim( $item ) ) && ! preg_match( '/^a:\d+:/', $item ) ) {
							$cleaned_tags[] = trim( $item );
						}
					}
				}
				// Skip the serialized string itself
				continue;
			}
			
			// Regular string tag
			$trimmed = trim( $tag );
			if ( ! empty( $trimmed ) ) {
				$cleaned_tags[] = $trimmed;
			}
		}
		
		// Remove duplicates and re-index
		$cleaned_tags = array_unique( $cleaned_tags );
		
		return array_values( $cleaned_tags ); // Re-index array
	}

	/**
	 * Collect unique tags across all candidates (for filter autocomplete).
	 *
	 * @return array Sorted unique tag strings.
	 */
	public static function get_all_unique_tags() {
		global $wpdb;

		$rows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT pm.meta_value
				FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key = %s
				AND p.post_type = %s
				AND p.post_status = %s",
				'ada_tags',
				'ada_candidate',
				'publish'
			)
		);

		$tags = array();
		if ( ! is_array( $rows ) ) {
			return $tags;
		}

		foreach ( $rows as $row ) {
			$parsed = maybe_unserialize( $row );
			if ( is_array( $parsed ) ) {
				foreach ( $parsed as $tag ) {
					if ( ! is_string( $tag ) ) {
						continue;
					}
					$tag = trim( $tag );
					if ( '' === $tag || preg_match( '/^a:\d+:/', $tag ) ) {
						continue;
					}
					$tags[ strtolower( $tag ) ] = $tag;
				}
			} elseif ( is_string( $row ) ) {
				$tag = trim( $row );
				if ( '' === $tag || preg_match( '/^a:\d+:/', $tag ) ) {
					continue;
				}
				$tags[ strtolower( $tag ) ] = $tag;
			}
		}

		$tags = array_values( $tags );
		natcasesort( $tags );
		return array_values( $tags );
	}

	/**
	 * Set candidate tags
	 *
	 * @param int   $candidate_id Candidate post ID
	 * @param array $tags         Array of tag strings
	 * @return bool Success
	 */
	public static function set_tags( $candidate_id, $tags ) {
		if ( ! is_array( $tags ) ) {
			return false;
		}
		
		// Sanitize tags
		$tags = array_map( 'sanitize_text_field', $tags );
		$tags = array_filter( $tags );
		$tags = array_unique( $tags );
		
		update_post_meta( $candidate_id, 'ada_tags', $tags );
		return true;
	}

	/**
	 * Get assigned recruiter for candidate
	 *
	 * @param int $candidate_id Candidate post ID
	 * @return int|false Recruiter user ID or false
	 */
	public static function get_assigned_recruiter( $candidate_id ) {
		$recruiter_id = get_post_meta( $candidate_id, 'ada_assigned_recruiter', true );
		return $recruiter_id ? absint( $recruiter_id ) : false;
	}

	/**
	 * Set assigned recruiter for candidate
	 *
	 * @param int $candidate_id Candidate post ID
	 * @param int $recruiter_id Recruiter user ID
	 * @return bool Success
	 */
	public static function set_assigned_recruiter( $candidate_id, $recruiter_id ) {
		$recruiter_id = absint( $recruiter_id );
		if ( ! $recruiter_id ) {
			delete_post_meta( $candidate_id, 'ada_assigned_recruiter' );
			return true;
		}
		
		$user = get_userdata( $recruiter_id );
		if ( ! $user || ! in_array( 'ada_recruiter', $user->roles, true ) ) {
			return false;
		}
		
		update_post_meta( $candidate_id, 'ada_assigned_recruiter', $recruiter_id );
		return true;
	}

	/**
	 * Get all available statuses and substeps
	 *
	 * @return array Array of statuses with their substeps
	 */
	public static function get_all_statuses() {
		$statuses = get_option( 'ada_candidate_statuses', array() );
		
		// If no custom statuses, return default ones
		if ( empty( $statuses ) ) {
			return array(
				array( 'name' => __( 'Review', 'ada-theme' ), 'slug' => 'review', 'steps' => array() ),
				array( 'name' => __( 'Screened', 'ada-theme' ), 'slug' => 'screened', 'steps' => array() ),
				array( 'name' => __( 'Interview', 'ada-theme' ), 'slug' => 'interview', 'steps' => array() ),
				array( 'name' => __( 'Offer', 'ada-theme' ), 'slug' => 'offer', 'steps' => array() ),
				array( 'name' => __( 'Hired', 'ada-theme' ), 'slug' => 'hired', 'steps' => array() ),
				array( 'name' => __( 'Rejected', 'ada-theme' ), 'slug' => 'rejected', 'steps' => array() ),
			);
		}
		
		return $statuses;
	}

	/**
	 * Get all status slugs including substeps
	 *
	 * @return array Array of all valid status/substep slugs
	 */
	public static function get_all_status_slugs() {
		$statuses = self::get_all_statuses();
		$slugs = array();

		foreach ( $statuses as $status ) {
			$slug = $status['slug'] ?? '';
			if ( $slug ) {
				$slugs[] = $slug;
			}
			
			// Add substeps
			if ( ! empty( $status['steps'] ) && is_array( $status['steps'] ) ) {
				foreach ( $status['steps'] as $step ) {
					$step_slug = $step['slug'] ?? '';
					if ( $step_slug ) {
						$slugs[] = $step_slug;
					}
				}
			}
		}

		return $slugs;
	}

	/**
	 * Get the first available status (step 1)
	 *
	 * @return string First status slug, or empty string if none
	 */
	public static function get_first_status() {
		$all_statuses = self::get_all_statuses();
		if ( ! empty( $all_statuses ) && isset( $all_statuses[0] ) ) {
			return $all_statuses[0]['slug'] ?? '';
		}
		return '';
	}

	/**
	 * Get the rejected status - looks for status with "rejected" in name/slug (case-insensitive),
	 * or falls back to the last status if not found
	 *
	 * @return string Rejected status slug, or empty string if none
	 */
	public static function get_rejected_status() {
		$all_statuses = self::get_all_statuses();
		
		if ( empty( $all_statuses ) ) {
			return '';
		}

		// First, try to find a status with "rejected" in the name or slug (case-insensitive)
		foreach ( $all_statuses as $status ) {
			$slug = $status['slug'] ?? '';
			$name = $status['name'] ?? '';
			
			if ( $slug ) {
				$slug_lower = strtolower( $slug );
				$name_lower = strtolower( $name );
				
				// Check if "rejected" appears in slug or name
				if ( false !== strpos( $slug_lower, 'rejected' ) || false !== strpos( $name_lower, 'rejected' ) ) {
					return $slug;
				}
			}
		}

		// If no "rejected" status found, use the last status
		$last_status = end( $all_statuses );
		return $last_status['slug'] ?? '';
	}

	/**
	 * Get the hired status - looks for status with "hire" or "hired" in name/slug (case-insensitive)
	 *
	 * @return string Hired status slug, or empty string if none
	 */
	public static function get_hired_status() {
		$all_statuses = self::get_all_statuses();
		
		if ( empty( $all_statuses ) ) {
			return '';
		}

		// Look for a status with "hire" or "hired" in the name or slug (case-insensitive)
		foreach ( $all_statuses as $status ) {
			$slug = $status['slug'] ?? '';
			$name = $status['name'] ?? '';
			
			if ( $slug ) {
				$slug_lower = strtolower( $slug );
				$name_lower = strtolower( $name );
				
				// Check if "hire" or "hired" appears in slug or name
				if ( false !== strpos( $slug_lower, 'hire' ) || false !== strpos( $name_lower, 'hire' ) ) {
					return $slug;
				}
			}
		}

		return '';
	}

	/**
	 * Get the sequential position/index of a status or substep
	 * This returns the position in the ordered list including all statuses and substeps
	 *
	 * @param string $status_slug Status or substep slug to find
	 * @return int|false Sequential position (0-based), or false if not found
	 */
	public static function get_status_position( $status_slug ) {
		if ( empty( $status_slug ) ) {
			return false;
		}

		$all_slugs = self::get_all_status_slugs();
		return array_search( $status_slug, $all_slugs, true );
	}

	/**
	 * Get the parent status slug for a substep
	 * If the slug is already a main status, returns itself
	 *
	 * @param string $status_or_substep_slug Status or substep slug
	 * @return string Parent status slug, or empty string if not found
	 */
	public static function get_parent_status( $status_or_substep_slug ) {
		if ( empty( $status_or_substep_slug ) ) {
			return '';
		}

		$all_statuses = self::get_all_statuses();
		
		foreach ( $all_statuses as $status ) {
			$slug = $status['slug'] ?? '';
			
			// Check if it's the main status itself
			if ( $slug === $status_or_substep_slug ) {
				return $slug;
			}
			
			// Check if it's a substep of this status
			if ( ! empty( $status['steps'] ) && is_array( $status['steps'] ) ) {
				foreach ( $status['steps'] as $step ) {
					$step_slug = $step['slug'] ?? '';
					if ( $step_slug === $status_or_substep_slug ) {
						return $slug; // Return parent status
					}
				}
			}
		}
		
		return '';
	}
}


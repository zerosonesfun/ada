<?php
/**
 * Ada Theme - Gamification System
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

/**
 * Gamification system
 */
class Gamification {

	/**
	 * Initialize gamification
	 */
	public static function init() {
		$instance = new self();
		$instance->setup_hooks();
	}

	/**
	 * Setup hooks
	 */
	private function setup_hooks() {
		// Track hourly login time
		add_action( 'wp_login', array( $this, 'track_login' ), 10, 2 );
		add_action( 'wp_logout', array( $this, 'track_logout' ) );
		
		// Hourly cron for active time tracking
		add_action( 'ada_hourly_points', array( $this, 'award_hourly_points' ) );
		
		if ( ! wp_next_scheduled( 'ada_hourly_points' ) ) {
			wp_schedule_event( time(), 'hourly', 'ada_hourly_points' );
		}

		// AJAX handlers
		add_action( 'wp_ajax_ada_spend_points', array( $this, 'ajax_spend_points' ) );
		add_action( 'wp_ajax_ada_get_points', array( $this, 'ajax_get_points' ) );
		add_action( 'wp_ajax_ada_get_points_history', array( $this, 'ajax_get_points_history' ) );
	}

	/**
	 * Track user login
	 *
	 * @param string  $user_login Username
	 * @param WP_User $user       User object
	 */
	public function track_login( $user_login, $user ) {
		update_user_meta( $user->ID, 'ada_last_login', current_time( 'mysql' ) );
		update_user_meta( $user->ID, 'ada_session_start', time() );
	}

	/**
	 * Track user logout
	 */
	public function track_logout() {
		$user_id = get_current_user_id();
		if ( $user_id ) {
			$session_start = get_user_meta( $user_id, 'ada_session_start', true );
			if ( $session_start ) {
				$duration = time() - intval( $session_start );
				$hours    = floor( $duration / 3600 );
				
				if ( $hours > 0 ) {
					$this->award_points( $user_id, 'hourly', $hours );
				}
				
				delete_user_meta( $user_id, 'ada_session_start' );
			}
		}
	}

	/**
	 * Award hourly points via cron
	 */
	public function award_hourly_points() {
		$users = get_users( array(
			'meta_key'     => 'ada_session_start',
			'meta_compare' => 'EXISTS',
		) );

		foreach ( $users as $user ) {
			$session_start = get_user_meta( $user->ID, 'ada_session_start', true );
			if ( $session_start ) {
				$duration = time() - intval( $session_start );
				$hours    = floor( $duration / 3600 );
				
				if ( $hours >= 1 ) {
					$this->award_points( $user->ID, 'hourly', 1 );
					update_user_meta( $user->ID, 'ada_session_start', time() );
				}
			}
		}
	}

	/**
	 * Award points to user (static wrapper)
	 *
	 * @param int    $user_id User ID
	 * @param string $action  Action type
	 * @param int    $multiplier Multiplier (default 1)
	 */
	public static function award_points( $user_id, $action, $multiplier = 1 ) {
		$instance = new self();
		$points_map = $instance->get_points_map();
		
		if ( ! isset( $points_map[ $action ] ) ) {
			return;
		}

		$points = $points_map[ $action ] * $multiplier;
		$current_points = intval( get_user_meta( $user_id, 'ada_points', true ) );
		$new_points = $current_points + $points;

		update_user_meta( $user_id, 'ada_points', $new_points );

		// Log points transaction
		$transactions = get_user_meta( $user_id, 'ada_points_transactions', true );
		if ( ! is_array( $transactions ) ) {
			$transactions = array();
		}

		$transactions[] = array(
			'action'  => sanitize_text_field( $action ),
			'points'  => $points,
			'total'   => $new_points,
			'time'    => current_time( 'mysql' ),
		);

		update_user_meta( $user_id, 'ada_points_transactions', $transactions );
	}

	/**
	 * Get points map
	 *
	 * @return array Points per action
	 */
	private function get_points_map() {
		$default_map = array(
			'hourly'                      => 1,
			'candidate_reviewed'        => 0.5,
			'status_progression'        => 0.5,
			'game_mode_hourly'          => 1,
			'game_mode_consecutive_day' => 3,
			'game_mode_message_bonus'   => 5,
		);
		
		// Get configured statuses and add them to points map (default 0 if not set)
		$statuses = get_option( 'ada_candidate_statuses', array() );
		foreach ( $statuses as $status ) {
			$slug = $status['slug'] ?? '';
			if ( $slug ) {
				$default_map[ $slug ] = 0; // Default to 0, admin can configure
			}
		}
		
		// Merge with saved options (allows admin-configured status points)
		$saved_map = get_option( 'ada_points_map', array() );
		return array_merge( $default_map, $saved_map );
	}

	/**
	 * Get user points
	 *
	 * @param int $user_id User ID
	 * @return int Points
	 */
	public static function get_user_points( $user_id ) {
		return intval( get_user_meta( $user_id, 'ada_points', true ) );
	}

	/**
	 * Spend points
	 *
	 * @param int    $user_id User ID
	 * @param int    $points  Points to spend
	 * @param string $message Message
	 * @return bool Success
	 */
	public function spend_points( $user_id, $points, $message ) {
		$current_points = self::get_user_points( $user_id );
		
		if ( $points > $current_points ) {
			return false;
		}

		$new_points = max( 0, $current_points - $points );
		update_user_meta( $user_id, 'ada_points', $new_points );

		// Log spending transaction
		$transactions = get_user_meta( $user_id, 'ada_points_transactions', true );
		if ( ! is_array( $transactions ) ) {
			$transactions = array();
		}

		$transactions[] = array(
			'action'  => 'spent',
			'points'  => -$points, // Negative for spending
			'total'   => $new_points,
			'time'    => current_time( 'mysql' ),
			'message' => sanitize_textarea_field( $message ),
		);

		update_user_meta( $user_id, 'ada_points_transactions', $transactions );

		// Send email to admin
		$admin_email = get_option( 'ada_spend_points_email', get_option( 'admin_email' ) );
		$user        = get_userdata( $user_id );
		
		$template = \AdaTheme\Utils\EmailTemplates::get_template( 'points_spending' );
		$subject = \AdaTheme\Utils\EmailTemplates::replace_placeholders( $template['subject'], array(
			'user_name' => $user->display_name,
		) );
		$body = \AdaTheme\Utils\EmailTemplates::replace_placeholders( $template['body'], array(
			'user_name' => $user->display_name,
			'points_spent' => $points,
			'remaining_points' => $new_points,
			'message' => $message,
		) );
		
		$headers = array();
		if ( 'html' === $template['type'] ) {
			$headers[] = 'Content-Type: text/html; charset=UTF-8';
		} else {
			$headers[] = 'Content-Type: text/plain; charset=UTF-8';
		}
		
		wp_mail( $admin_email, $subject, $body, $headers );

		return true;
	}

	/**
	 * AJAX: Spend points
	 */
	public function ajax_spend_points() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		$user_id = get_current_user_id();
		$points  = intval( $_POST['points'] ?? 0 );
		$message_raw = $_POST['message'] ?? '';
		
		// Check if message contains HTML (from Quill editor)
		$is_html = ( strpos( $message_raw, '<' ) !== false || strpos( $message_raw, '&lt;' ) !== false );
		$message = $is_html ? wp_kses_post( $message_raw ) : sanitize_textarea_field( $message_raw );

		if ( ! $points || ! $message ) {
			wp_send_json_error( array( 'message' => __( 'Invalid data', 'ada-theme' ) ) );
		}

		$success = $this->spend_points( $user_id, $points, $message );

		if ( $success ) {
			wp_send_json_success( array(
				'message' => __( 'Points spent successfully', 'ada-theme' ),
				'points'  => self::get_user_points( $user_id ),
			) );
		} else {
			wp_send_json_error( array( 'message' => __( 'Insufficient points', 'ada-theme' ) ) );
		}
	}

	/**
	 * AJAX: Get points
	 */
	public function ajax_get_points() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		$user_id = get_current_user_id();
		$points  = self::get_user_points( $user_id );

		wp_send_json_success( array( 'points' => $points ) );
	}

	/**
	 * AJAX: Get points history
	 */
	public function ajax_get_points_history() {
		check_ajax_referer( 'ada-ajax', 'nonce' );

		$user_id = get_current_user_id();
		$transactions = get_user_meta( $user_id, 'ada_points_transactions', true );
		
		if ( ! is_array( $transactions ) ) {
			$transactions = array();
		}

		// Sort by time, most recent first
		usort( $transactions, function( $a, $b ) {
			return strtotime( $b['time'] ) - strtotime( $a['time'] );
		} );

		// Format transactions for display
		$formatted = array();
		foreach ( $transactions as $transaction ) {
			$action_label = $this->get_action_label( $transaction['action'] );
			$formatted[] = array(
				'action' => $action_label,
				'points' => $transaction['points'],
				'total'   => $transaction['total'],
				'time'    => $this->format_time( $transaction['time'] ),
			);
		}

		wp_send_json_success( array( 'history' => $formatted ) );
	}

	/**
	 * Get action label
	 *
	 * @param string $action Action key
	 * @return string Human-readable label
	 */
	private function get_action_label( $action ) {
		$labels = array(
			'hourly'              => __( 'Hourly Activity', 'ada-theme' ),
			'candidate_reviewed'  => __( 'Candidate Reviewed', 'ada-theme' ),
			'status_progression'  => __( 'Status Progression', 'ada-theme' ),
			'screened'            => __( 'Candidate Screened', 'ada-theme' ),
			'moved_to_interview'  => __( 'Moved to Interview', 'ada-theme' ),
			'moved_to_offer'      => __( 'Moved to Offer', 'ada-theme' ),
			'hired'               => __( 'Candidate Hired', 'ada-theme' ),
			'spent'               => __( 'Points Spent', 'ada-theme' ),
		);

		return $labels[ $action ] ?? ucfirst( str_replace( '_', ' ', $action ) );
	}

	/**
	 * Format time for display
	 *
	 * @param string $time MySQL datetime
	 * @return string Formatted time
	 */
	private function format_time( $time ) {
		$timestamp = strtotime( $time );
		$now = current_time( 'timestamp' );
		$diff = $now - $timestamp;

		if ( $diff < 60 ) {
			return __( 'Just now', 'ada-theme' );
		} elseif ( $diff < 3600 ) {
			$minutes = floor( $diff / 60 );
			return sprintf( _n( '%d minute ago', '%d minutes ago', $minutes, 'ada-theme' ), $minutes );
		} elseif ( $diff < 86400 ) {
			$hours = floor( $diff / 3600 );
			return sprintf( _n( '%d hour ago', '%d hours ago', $hours, 'ada-theme' ), $hours );
		} elseif ( $diff < 604800 ) {
			$days = floor( $diff / 86400 );
			return sprintf( _n( '%d day ago', '%d days ago', $days, 'ada-theme' ), $days );
		} else {
			return date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
		}
	}
}


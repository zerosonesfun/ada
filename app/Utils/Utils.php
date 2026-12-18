<?php
/**
 * Ada Theme - Utility Functions
 *
 * @package AdaTheme\Utils
 * @author Billy Wilcosky
 * @since 1.0.0
 */

namespace AdaTheme\Utils;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Utility functions
 */
class Utils {

	/**
	 * Format date in 12-hour format
	 *
	 * @param string $date Date string
	 * @return string Formatted date
	 */
	public static function format_date( $date ) {
		return date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $date ) );
	}

	/**
	 * Get user display name
	 *
	 * @param int $user_id User ID
	 * @return string Display name
	 */
	public static function get_user_display_name( $user_id ) {
		$user = get_userdata( $user_id );
		return $user ? $user->display_name : __( 'Unknown', 'ada-theme' );
	}

	/**
	 * Sanitize text field
	 *
	 * @param string $text Text to sanitize
	 * @return string Sanitized text
	 */
	public static function sanitize_text( $text ) {
		return sanitize_text_field( $text );
	}

	/**
	 * Generate unique hash for email
	 *
	 * @param string $email Email address
	 * @return string Hash
	 */
	public static function hash_email( $email ) {
		return md5( strtolower( trim( $email ) ) );
	}
}


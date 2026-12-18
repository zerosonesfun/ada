<?php
/**
 * Ada Theme - Email Templates Helper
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
 * Email Templates helper class
 */
class EmailTemplates {

	/**
	 * Get default email templates
	 *
	 * @return array Default templates
	 */
	public static function get_default_templates() {
		return array(
			'requisition_assigned' => array(
				'subject' => __( 'New Requisition Assigned: {requisition_title}', 'ada-theme' ),
				'body'    => __( "You have been assigned a new requisition:\n\n{requisition_title}\n\nPlease begin recruiting for this position.", 'ada-theme' ),
				'type'    => 'text',
			),
			'requisition_submitted' => array(
				'subject' => __( 'New Requisition Request: {requisition_title}', 'ada-theme' ),
				'body'    => __( "A new requisition has been submitted:\n\nTitle: {requisition_title}\n\nPlease review and approve or deny this requisition.", 'ada-theme' ),
				'type'    => 'text',
			),
			'incomplete_application' => array(
				'subject' => __( 'Incomplete Application', 'ada-theme' ),
				'body'    => __( "Hey there,<br><br>You have an incomplete application at {site_domain}. If you are interested, please <a href=\"{application_url}\">click here</a> to apply.<br><br>Warm regards,<br>Ada", 'ada-theme' ),
				'type'    => 'html',
			),
			'rejection_email' => array(
				'subject' => __( 'Thank you for your interest in {requisition_title}', 'ada-theme' ),
				'body'    => __( 'Dear {candidate_name},<br><br>Thank you for taking the time to apply for the {requisition_title} position. We appreciate your interest in joining our team.<br><br>After careful review of your application, we have determined that you did not meet the specific requirements for this role at this time. We want to be transparent with you about this decision.<br><br>We encourage you to keep an eye on our future openings, as we are always looking for talented individuals to join our team.<br><br>We wish you the best in your job search and future endeavors.<br><br>Best regards,<br>The Hiring Team', 'ada-theme' ),
				'type'    => 'html',
			),
			'points_spending' => array(
				'subject' => __( 'Points Spending Request from {user_name}', 'ada-theme' ),
				'body'    => __( "User: {user_name}\nPoints Spent: {points_spent}\nRemaining Points: {remaining_points}\nMessage:\n{message}", 'ada-theme' ),
				'type'    => 'text',
			),
		);
	}

	/**
	 * Get email template
	 *
	 * @param string $template_key Template key
	 * @return array Template with subject and body
	 */
	public static function get_template( $template_key ) {
		$templates = get_option( 'ada_email_templates', array() );
		$defaults = self::get_default_templates();

		if ( isset( $templates[ $template_key ] ) ) {
			$template = $templates[ $template_key ];
			// Ensure subject and body exist, fallback to defaults
			return array(
				'subject' => $template['subject'] ?? $defaults[ $template_key ]['subject'] ?? '',
				'body'    => $template['body'] ?? $defaults[ $template_key ]['body'] ?? '',
				'type'    => $template['type'] ?? $defaults[ $template_key ]['type'] ?? 'text',
			);
		}

		return $defaults[ $template_key ] ?? array(
			'subject' => '',
			'body'    => '',
			'type'    => 'text',
		);
	}

	/**
	 * Replace placeholders in template
	 *
	 * @param string $template Template string
	 * @param array  $replacements Array of placeholder => value
	 * @return string Replaced template
	 */
	public static function replace_placeholders( $template, $replacements ) {
		$result = $template;
		foreach ( $replacements as $placeholder => $value ) {
			$result = str_replace( '{' . $placeholder . '}', $value, $result );
		}
		return $result;
	}
}


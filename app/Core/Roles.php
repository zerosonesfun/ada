<?php
/**
 * Ada Theme - User Roles Management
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
 * Manage custom user roles
 */
class Roles {

	/**
	 * Initialize roles
	 */
	public static function init() {
		$instance = new self();
		$instance->register_roles();
	}

	/**
	 * Register custom roles
	 */
	private function register_roles() {
		// Recruiter role
		add_role(
			'ada_recruiter',
			__( 'Recruiter', 'ada-theme' ),
			array(
				'read' => true,
			)
		);

		// Hiring Manager role
		add_role(
			'ada_hiring_manager',
			__( 'Hiring Manager', 'ada-theme' ),
			array(
				'read' => true,
			)
		);

		// ATS Approver role
		add_role(
			'ada_approver',
			__( 'ATS Approver', 'ada-theme' ),
			array(
				'read' => true,
			)
		);
	}
}


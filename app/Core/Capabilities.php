<?php
/**
 * Ada Theme - Capabilities Management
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
 * Manage custom capabilities
 */
class Capabilities {

	/**
	 * Initialize capabilities
	 */
	public static function init() {
		$instance = new self();
		$instance->setup_hooks();
	}

	/**
	 * Setup hooks
	 */
	private function setup_hooks() {
		add_filter( 'user_has_cap', array( $this, 'grant_capabilities' ), 10, 4 );
	}

	/**
	 * Grant capabilities based on role
	 *
	 * @param array   $allcaps All capabilities
	 * @param array   $caps    Requested capabilities
	 * @param array   $args    Additional arguments
	 * @param WP_User $user    User object
	 * @return array Modified capabilities
	 */
	public function grant_capabilities( $allcaps, $caps, $args, $user ) {
		// Recruiter capabilities
		if ( in_array( 'ada_recruiter', $user->roles, true ) ) {
			$allcaps['edit_ada_candidates']        = true;
			$allcaps['edit_others_ada_candidates']  = true;
			$allcaps['read_ada_candidates']         = true;
			$allcaps['delete_ada_candidates']       = false;
			$allcaps['edit_ada_requisitions']       = true;
			$allcaps['read_ada_requisitions']       = true;
			$allcaps['submit_requisition']          = true;
			$allcaps['approve_requisitions']        = true;
			$allcaps['assign_recruiter']            = true;
			$allcaps['update_candidate_status']     = true;
			$allcaps['screen_candidates']           = true;
			$allcaps['move_to_interview']           = true;
			$allcaps['move_to_offer']               = true;
			$allcaps['hire_candidates']             = true;
		}

		// Hiring Manager capabilities
		if ( in_array( 'ada_hiring_manager', $user->roles, true ) ) {
			$allcaps['read_ada_candidates']         = true;
			$allcaps['read_ada_requisitions']       = true;
			$allcaps['edit_ada_requisitions']       = true;
			$allcaps['submit_requisition']         = true;
		}

		// ATS Approver capabilities
		if ( in_array( 'ada_approver', $user->roles, true ) ) {
			$allcaps['read_ada_candidates']         = true;
			$allcaps['read_ada_requisitions']       = true;
			$allcaps['edit_ada_requisitions']       = true;
			$allcaps['submit_requisition']          = true;
			$allcaps['approve_requisitions']        = true;
			$allcaps['assign_recruiter']            = true;
		}

		// Admin/Editor capabilities - give them ALL ATS capabilities
		if ( in_array( 'administrator', $user->roles, true ) || in_array( 'editor', $user->roles, true ) ) {
			$allcaps['manage_ada_settings']         = true;
			$allcaps['edit_ada_candidates']         = true;
			$allcaps['edit_others_ada_candidates']  = true;
			$allcaps['read_ada_candidates']         = true;
			$allcaps['delete_ada_candidates']       = true;
			$allcaps['edit_ada_requisitions']       = true;
			$allcaps['read_ada_requisitions']       = true;
			$allcaps['delete_ada_requisitions']     = true;
			$allcaps['submit_requisition']          = true;
			$allcaps['approve_requisitions']         = true;
			$allcaps['assign_recruiter']            = true;
			$allcaps['update_candidate_status']     = true;
			$allcaps['screen_candidates']           = true;
			$allcaps['move_to_interview']           = true;
			$allcaps['move_to_offer']               = true;
			$allcaps['hire_candidates']             = true;
			$allcaps['manage_gamification']         = true;
		}

		return $allcaps;
	}
}


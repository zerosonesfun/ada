<?php
/**
 * Ada Theme - Routing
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
 * Handle custom routing for ATS interface
 */
class Router {

	/**
	 * Initialize router
	 */
	public static function init() {
		$instance = new self();
		$instance->setup_hooks();
	}

	/**
	 * Setup hooks
	 */
	private function setup_hooks() {
		// Add rewrite rules
		add_action( 'init', array( $this, 'add_rewrite_rules' ) );
		
		// Add query vars
		add_filter( 'query_vars', array( $this, 'add_query_vars' ) );
		
		// Handle template loading
		add_action( 'template_redirect', array( $this, 'handle_ats_routes' ) );
		add_filter( 'template_include', array( $this, 'load_ats_templates' ) );
	}
	
	/**
	 * Add rewrite rules for ATS pages
	 */
	public function add_rewrite_rules() {
		// Dashboard
		add_rewrite_rule( '^ats/dashboard/?$', 'index.php?ada_ats_page=dashboard', 'top' );
		
		// Candidates
		add_rewrite_rule( '^ats/candidates/?$', 'index.php?ada_ats_page=candidates', 'top' );
		// Candidate detail with ID in path
		add_rewrite_rule( '^ats/candidate/([0-9]+)/?$', 'index.php?ada_ats_page=candidate&ada_ats_id=$matches[1]', 'top' );
		// Candidate detail with ID in query string (fallback)
		add_rewrite_rule( '^ats/candidate/?$', 'index.php?ada_ats_page=candidate', 'top' );
		
		// Requisitions
		add_rewrite_rule( '^ats/requisitions/?$', 'index.php?ada_ats_page=requisitions', 'top' );
		// Requisition detail with ID in path
		add_rewrite_rule( '^ats/requisition/([0-9]+)/?$', 'index.php?ada_ats_page=requisition&ada_ats_id=$matches[1]', 'top' );
		// Requisition detail with ID in query string (fallback)
		add_rewrite_rule( '^ats/requisition/?$', 'index.php?ada_ats_page=requisition', 'top' );
		
		// Points
		add_rewrite_rule( '^ats/points/?$', 'index.php?ada_ats_page=points', 'top' );
		
		// Submit Requisition
		add_rewrite_rule( '^ats/submit-requisition/?$', 'index.php?ada_ats_page=submit-requisition', 'top' );
		
		// Public Job Listings (no login required)
		add_rewrite_rule( '^ats/jobs/?$', 'index.php?ada_ats_page=jobs', 'top' );
		add_rewrite_rule( '^ats/job/([0-9]+)/?$', 'index.php?ada_ats_page=job&ada_ats_id=$matches[1]', 'top' );
		
		// Login page (public)
		add_rewrite_rule( '^ats/login/?$', 'index.php?ada_ats_page=login', 'top' );
	}
	
	/**
	 * Add query vars
	 *
	 * @param array $vars Query vars
	 * @return array
	 */
	public function add_query_vars( $vars ) {
		$vars[] = 'ada_ats_page';
		$vars[] = 'ada_ats_id';
		return $vars;
	}

	/**
	 * Handle ATS routes
	 */
	public function handle_ats_routes() {
		// Check if this is an ATS page
		$ats_page = get_query_var( 'ada_ats_page' );
		
		if ( ! $ats_page ) {
			return;
		}

		// Public pages (no login required)
		$public_pages = array( 'jobs', 'job', 'login' );
		if ( in_array( $ats_page, $public_pages, true ) ) {
			// Allow public access - don't check login
			return;
		}

		// Only for logged-in users (all other ATS pages)
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'You must be logged in to access this page.', 'ada-theme' ) );
			return;
		}

		// ATS Approvers can now view candidates, so no redirect needed

		// Don't exit here - let WordPress load the template normally via template_include filter
		// This ensures wp_head() and wp_footer() are called properly
	}

	/**
	 * Load ATS page template
	 * Note: This method is no longer used - templates are loaded via template_include filter
	 *
	 * @param string $template Template name
	 */
	private function load_ats_page( $template ) {
		// This method is kept for backwards compatibility but not used
		// Templates are now loaded via the template_include filter
	}

	/**
	 * Load ATS templates
	 *
	 * @param string $template Default template
	 * @return string Template path
	 */
	public function load_ats_templates( $template ) {
		// Check if this is an ATS page
		$ats_page = get_query_var( 'ada_ats_page' );
		
		if ( ! $ats_page ) {
			return $template;
		}

		// Public pages (no login required)
		$public_pages = array( 'jobs', 'job' );
		if ( in_array( $ats_page, $public_pages, true ) ) {
			// Load public ATS template (with retro theme but no sidebar/login requirement)
			$public_template = ADA_THEME_PATH . '/templates/ats/public-jobs.php';
			if ( file_exists( $public_template ) ) {
				return $public_template;
			}
		}
		
		// Login page
		if ( 'login' === $ats_page ) {
			$login_template = ADA_THEME_PATH . '/templates/ats/login.php';
			if ( file_exists( $login_template ) ) {
				return $login_template;
			}
		}

		// Only for logged-in users (all other ATS pages)
		if ( ! is_user_logged_in() ) {
			return $template;
		}

		// Load the ATS base template
		$ats_template = ADA_THEME_PATH . '/templates/ats/base.php';
		if ( file_exists( $ats_template ) ) {
			return $ats_template;
		}

		return $template;
	}
}


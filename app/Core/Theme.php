<?php
/**
 * Ada Theme - Main Theme Class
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

use AdaTheme\Blocks\AdaNavBlock as AdaNavBlock;
use AdaTheme\Requisitions\Controllers\KnockOutQuestions;

/**
 * Main theme initialization class
 */
class Theme {

	/**
	 * Initialize theme
	 */
	public static function init() {
		$instance = new self();
		$instance->setup_hooks();
	}

	/**
	 * Setup WordPress hooks
	 */
	private function setup_hooks() {
		// Theme setup
		add_action( 'after_setup_theme', array( $this, 'theme_setup' ) );
		
		// Initialize components
		add_action( 'init', array( $this, 'init_components' ) );

		// Appearance (Retro / Basic) body classes and helpers
		Appearance::init();
		
		// Enqueue assets
		Enqueue::init();
		
		// Setup custom post types and taxonomies
		add_action( 'init', array( $this, 'register_post_types' ) );
		add_action( 'init', array( $this, 'register_taxonomies' ) );
		
		// Setup roles and capabilities
		Roles::init();
		Capabilities::init();
		
		// Setup REST API
		REST::init();
		
		// Setup router
		Router::init();
		
		// Register blocks
		AdaNavBlock::init();
		
		// Initialize knock-out questions
		KnockOutQuestions::init();
		
		// Theme activation
		add_action( 'after_switch_theme', array( $this, 'theme_activation' ) );
		
		// Redirect logged-in users to ATS dashboard
		add_action( 'template_redirect', array( $this, 'redirect_to_dashboard' ) );
		
		// Redirect after login to ATS dashboard
		add_filter( 'login_redirect', array( $this, 'login_redirect' ), 10, 3 );
		
		// Handle login errors and redirect to custom login page
		add_action( 'wp_login_failed', array( $this, 'handle_login_failed' ) );
		
		// Add login link to navigation menus for logged-out users
		add_filter( 'wp_nav_menu_items', array( $this, 'add_login_link_to_menu' ), 10, 2 );
		
		// Add favicon to head (front-end and admin)
		add_action( 'wp_head', array( $this, 'add_favicon' ), 1 );
		add_action( 'admin_head', array( $this, 'add_favicon' ), 1 );

		// Hide WordPress branding in admin and frontend
		add_action( 'admin_head', array( $this, 'hide_wp_branding' ) );
		add_action( 'wp_head', array( $this, 'hide_wp_branding' ) );
		
		// Hide WordPress logo on login/register/password reset pages
		add_action( 'login_head', array( $this, 'hide_login_logo' ) );
		
		// Add REST API nonce meta tag for public pages
		add_action( 'wp_head', array( $this, 'add_rest_nonce_meta' ), 1 );
		
		// Redirect dashboard to theme settings
		add_action( 'admin_init', array( $this, 'redirect_dashboard' ) );
		
		// Resume cleanup hooks
		add_action( 'before_delete_post', array( $this, 'delete_candidate_resume' ) );
		add_action( 'ada_cleanup_orphaned_resumes', array( $this, 'cleanup_orphaned_resumes' ) );
		
		// Schedule cleanup task if not already scheduled
		if ( ! wp_next_scheduled( 'ada_cleanup_orphaned_resumes' ) ) {
			wp_schedule_event( time(), 'daily', 'ada_cleanup_orphaned_resumes' );
		}
		
		// Check for rewrite rule flush flag set during theme activation
		add_action( 'init', array( $this, 'maybe_flush_rewrite_rules' ), 99 );
	}

	/**
	 * Theme setup
	 */
	public function theme_setup() {
		// Load text domain
		load_theme_textdomain( 'ada-theme', ADA_THEME_PATH . '/languages' );

		// Add theme support
		add_theme_support( 'title-tag' );
		add_theme_support( 'post-thumbnails' );
		add_theme_support( 'custom-logo' );
		add_theme_support( 'html5', array(
			'search-form',
			'comment-form',
			'comment-list',
			'gallery',
			'caption',
		) );
		
		// Enable block widgets (required for blocks to appear in widget areas)
		add_theme_support( 'widgets-block-editor' );

		// Register navigation menus
		register_nav_menus( array(
			'primary' => __( 'Primary Menu', 'ada-theme' ),
		) );

		// Register widget areas
		register_sidebar( array(
			'name'          => __( 'Sidebar', 'ada-theme' ),
			'id'            => 'sidebar-1',
			'description'   => __( 'Add widgets here to appear in the left sidebar.', 'ada-theme' ),
			'before_widget' => '<section id="%1$s" class="widget %2$s">',
			'after_widget'  => '</section>',
			'before_title'  => '<h2 class="widget-title">',
			'after_title'   => '</h2>',
		) );
	}

	/**
	 * Handle theme activation
	 */
	public function theme_activation() {
		// Only run initial setup if not already activated
		if ( ! get_option( 'ada_theme_activated' ) ) {
			Activator::activate();
			update_option( 'ada_theme_activated', true );
		}
		
		// Set a flag to flush rewrite rules on next page load
		// This is safer than manually calling do_action('init') which can cause infinite loops
		// The rewrite rules will be registered via the init hook on the next page load,
		// then we'll flush them to ensure they're properly saved
		set_transient( 'ada_flush_rewrite_rules', true, 60 );
	}

	/**
	 * Flush rewrite rules if flag is set (called after init hook fires naturally)
	 */
	public function maybe_flush_rewrite_rules() {
		if ( get_transient( 'ada_flush_rewrite_rules' ) ) {
			delete_transient( 'ada_flush_rewrite_rules' );
		flush_rewrite_rules( false );
		}
	}

	/**
	 * Redirect logged-in users to ATS dashboard when visiting home page
	 */
	public function redirect_to_dashboard() {
		// Only redirect on the home page (front page)
		if ( ! is_front_page() ) {
			return;
		}

		// Only redirect logged-in users
		if ( ! is_user_logged_in() ) {
			return;
		}

		// Don't redirect if already on an ATS page
		$ats_page = get_query_var( 'ada_ats_page' );
		if ( ! empty( $ats_page ) ) {
			return;
		}

		// Redirect to dashboard
		wp_safe_redirect( home_url( '/ats/dashboard' ) );
		exit;
	}

	/**
	 * Redirect users to ATS dashboard after login
	 *
	 * @param string  $redirect_to           The redirect destination URL
	 * @param string  $requested_redirect_to The requested redirect destination URL
	 * @param WP_User $user                  WP_User object if login was successful
	 * @return string Redirect URL
	 */
	public function login_redirect( $redirect_to, $requested_redirect_to, $user ) {
		// If there's a specific redirect requested, use it
		if ( ! empty( $requested_redirect_to ) ) {
			return $requested_redirect_to;
		}

		// If login failed, return the original redirect
		if ( is_wp_error( $user ) ) {
			return $redirect_to;
		}

		// Redirect to ATS dashboard
		return home_url( '/ats/dashboard' );
	}

	/**
	 * Handle failed login attempts
	 * Redirect to custom login page with error message
	 *
	 * @param string $username Username that failed to login
	 */
	public function handle_login_failed( $username ) {
		$referrer = wp_get_referer();
		
		// Only redirect if coming from our custom login page
		if ( $referrer && strpos( $referrer, '/ats/login' ) !== false ) {
			wp_safe_redirect( home_url( '/ats/login?login=failed' ) );
			exit;
		}
	}

	/**
	 * Add login link to navigation menus for logged-out users
	 * Also modify Home link to point to /ats/jobs when logged out
	 *
	 * @param string $items HTML list items for the menu
	 * @param object $args  Menu arguments
	 * @return string Modified menu items
	 */
	public function add_login_link_to_menu( $items, $args ) {
		// Only modify primary menu location
		if ( 'primary' === $args->theme_location && ! is_user_logged_in() ) {
			// Change Home link to point to /ats/jobs
			$home_url = esc_url( home_url( '/' ) );
			$jobs_url = esc_url( home_url( '/ats/jobs' ) );
			$items = str_replace( 'href="' . $home_url . '"', 'href="' . $jobs_url . '"', $items );
			$items = str_replace( "href='" . $home_url . "'", "href='" . $jobs_url . "'", $items );
			
			// Add login link
			$login_link = '<li class="menu-item menu-item-type-custom menu-item-object-custom ada-login-menu-item"><a href="' . esc_url( home_url( '/ats/login' ) ) . '">' . esc_html__( 'Login', 'ada-theme' ) . '</a></li>';
			$items .= $login_link;
		}
		return $items;
	}

	/**
	 * Initialize theme components
	 */
	public function init_components() {
		// Initialize ATS components
		if ( class_exists( '\AdaTheme\ATS\Controllers\CandidateController' ) ) {
			\AdaTheme\ATS\Controllers\CandidateController::init();
		}
		
		if ( class_exists( '\AdaTheme\Requisitions\Controllers\RequisitionController' ) ) {
			\AdaTheme\Requisitions\Controllers\RequisitionController::init();
		}
		
		// Initialize gamification
		if ( class_exists( '\AdaTheme\Gamification\Gamification' ) ) {
			\AdaTheme\Gamification\Gamification::init();
		}
		
		// Initialize Game Mode
		if ( class_exists( '\AdaTheme\Gamification\GameMode' ) ) {
			\AdaTheme\Gamification\GameMode::init();
		}
		
		// Initialize settings
		if ( class_exists( '\AdaTheme\Settings\Settings' ) ) {
			\AdaTheme\Settings\Settings::init();
		}
		
		// Initialize embed system
		if ( class_exists( '\AdaTheme\Embeds\Embed' ) ) {
			\AdaTheme\Embeds\Embed::init();
		}
		
		// Initialize admin history controller
		if ( class_exists( '\AdaTheme\Admin\HistoryController' ) ) {
			\AdaTheme\Admin\HistoryController::init();
		}
	}

	/**
	 * Register custom post types
	 */
	public function register_post_types() {
		// Candidate post type
		register_post_type( 'ada_candidate', array(
			'labels'              => array(
				'name'               => __( 'Candidates', 'ada-theme' ),
				'singular_name'      => __( 'Candidate', 'ada-theme' ),
				'add_new'            => __( 'Add New', 'ada-theme' ),
				'add_new_item'       => __( 'Add New Candidate', 'ada-theme' ),
				'edit_item'          => __( 'Edit Candidate', 'ada-theme' ),
				'new_item'           => __( 'New Candidate', 'ada-theme' ),
				'view_item'          => __( 'View Candidate', 'ada-theme' ),
				'search_items'       => __( 'Search Candidates', 'ada-theme' ),
				'not_found'          => __( 'No candidates found', 'ada-theme' ),
				'not_found_in_trash' => __( 'No candidates found in trash', 'ada-theme' ),
			),
			'public'              => false,
			'show_ui'             => false,
			'show_in_menu'        => false,
			'show_in_rest'        => true,
			'supports'            => array( 'title', 'editor', 'custom-fields' ),
			'has_archive'         => false,
			'rewrite'             => false,
			'capability_type'     => 'ada_candidate',
			'map_meta_cap'        => true,
		) );

		// Requisition post type
		register_post_type( 'ada_requisition', array(
			'labels'              => array(
				'name'               => __( 'Requisitions', 'ada-theme' ),
				'singular_name'      => __( 'Requisition', 'ada-theme' ),
				'add_new'            => __( 'Add New', 'ada-theme' ),
				'add_new_item'       => __( 'Add New Requisition', 'ada-theme' ),
				'edit_item'          => __( 'Edit Requisition', 'ada-theme' ),
				'new_item'           => __( 'New Requisition', 'ada-theme' ),
				'view_item'          => __( 'View Requisition', 'ada-theme' ),
				'search_items'       => __( 'Search Requisitions', 'ada-theme' ),
				'not_found'          => __( 'No requisitions found', 'ada-theme' ),
				'not_found_in_trash' => __( 'No requisitions found in trash', 'ada-theme' ),
			),
			'public'              => false,
			'show_ui'             => false,
			'show_in_menu'        => false,
			'show_in_rest'        => true,
			'supports'            => array( 'title', 'editor', 'custom-fields' ),
			'has_archive'         => false,
			'rewrite'             => false,
			'capability_type'     => 'ada_requisition',
			'map_meta_cap'        => true,
		) );
	}

	/**
	 * Register taxonomies
	 */
	public function register_taxonomies() {
		// Candidate status taxonomy
		register_taxonomy( 'ada_candidate_status', 'ada_candidate', array(
			'labels'            => array(
				'name'          => __( 'Candidate Statuses', 'ada-theme' ),
				'singular_name' => __( 'Candidate Status', 'ada-theme' ),
			),
			'public'            => false,
			'show_ui'           => false,
			'show_in_rest'      => true,
			'hierarchical'      => false,
			'rewrite'           => false,
		) );

		// Requisition status taxonomy
		register_taxonomy( 'ada_requisition_status', 'ada_requisition', array(
			'labels'            => array(
				'name'          => __( 'Requisition Statuses', 'ada-theme' ),
				'singular_name' => __( 'Requisition Status', 'ada-theme' ),
			),
			'public'            => false,
			'show_ui'           => false,
			'show_in_rest'      => true,
			'hierarchical'      => false,
			'rewrite'           => false,
		) );
	}

	/**
	 * Add favicon to head section
	 */
	public function add_favicon() {
		$favicon = get_option( 'ada_favicon', '' );
		if ( ! empty( $favicon ) ) {
			echo '<link rel="icon" type="image/x-icon" href="' . esc_url( $favicon ) . '">' . "\n";
			echo '<link rel="shortcut icon" type="image/x-icon" href="' . esc_url( $favicon ) . '">' . "\n";
		}
	}

	/**
	 * Hide WordPress branding in admin area
	 */
	public function hide_wp_branding() {
		?>
		<style type="text/css">
			#footer-thankyou,
			#wp-admin-bar-wp-logo {
				display: none !important;
			}
		</style>
		<?php
	}

	/**
	 * Hide WordPress logo on login/register/password reset pages
	 */
	public function hide_login_logo() {
		?>
		<style type="text/css">
			.login h1 a,
			#login h1 a {
				display: none !important;
			}
		</style>
		<?php
	}

	/**
	 * Add REST API nonce meta tag for public pages
	 */
	public function add_rest_nonce_meta() {
		// Add nonce meta tag for REST API (needed for embed.js and public forms)
		$nonce = wp_create_nonce( 'wp_rest' );
		echo '<meta name="wp-rest-nonce" content="' . esc_attr( $nonce ) . '">' . "\n";
	}

	/**
	 * Redirect dashboard to theme settings
	 */
	public function redirect_dashboard() {
		global $pagenow;
		
		// Only redirect on the main dashboard page (index.php)
		if ( 'index.php' === $pagenow ) {
			// Check if user can access theme settings
			if ( current_user_can( 'manage_options' ) ) {
				// Only redirect if no query parameters (main dashboard)
				// Allow other dashboard pages to work normally
				if ( empty( $_GET ) ) {
					wp_safe_redirect( admin_url( 'themes.php?page=ada-theme-settings' ) );
					exit;
				}
			}
		}
	}

	/**
	 * Delete resume file when candidate is deleted
	 *
	 * @param int $post_id Post ID being deleted
	 */
	public function delete_candidate_resume( $post_id ) {
		$post = get_post( $post_id );

		if ( ! $post || 'ada_candidate' !== $post->post_type ) {
			return;
		}

		\AdaTheme\ATS\ResumeStorage::delete_for_candidate( $post_id );
	}

	/**
	 * Cleanup orphaned resume files (scheduled task)
	 * Scans private ada-resumes/ for files not referenced by ada_resume_path.
	 */
	public function cleanup_orphaned_resumes() {
		$deleted_count = \AdaTheme\ATS\ResumeStorage::cleanup_orphaned_files();

		if ( $deleted_count > 0 ) {
			error_log( sprintf( 'Ada Theme: Cleaned up %d orphaned resume file(s)', $deleted_count ) );
		}
	}
}


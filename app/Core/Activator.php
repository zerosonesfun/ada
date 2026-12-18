<?php
/**
 * Ada Theme - Activation Handler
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
 * Handle theme activation
 */
class Activator {

	/**
	 * Run activation tasks
	 */
	public static function activate() {
		// Setup default widgets
		self::setup_default_widgets();
		
		// Set default settings
		self::set_default_settings();

		// Ensure private resume storage exists with deny rules
		\AdaTheme\ATS\ResumeStorage::ensure_protected_dir();
		
		// Note: Rewrite rules flush is handled in Theme::theme_activation()
		// after the init hook has fired naturally, to avoid infinite loops
	}

	/**
	 * Setup default widgets/blocks
	 */
	private static function setup_default_widgets() {
		// Get current sidebar widgets
		$sidebars_widgets = get_option( 'sidebars_widgets', array() );
		
		// Only setup if sidebar is empty
		if ( ! empty( $sidebars_widgets['sidebar-1'] ) ) {
			return;
		}
		
		$sidebars_widgets['sidebar-1'] = array();
		
		// Add Search widget
		$search_widgets = get_option( 'widget_search', array() );
		if ( empty( $search_widgets ) ) {
			$search_widgets = array( '_multiwidget' => 1 );
		}
		$search_widgets[1] = array( 'title' => '' );
		update_option( 'widget_search', $search_widgets );
		$sidebars_widgets['sidebar-1'][] = 'search-1';
		
		// Note: Blocks are added via the block inserter in Appearance > Widgets
		// Users can add the "Ada Nav" block manually to the sidebar
		// We'll just ensure the sidebar is ready for blocks
		
		update_option( 'sidebars_widgets', $sidebars_widgets );
	}

	/**
	 * Set default settings
	 */
	private static function set_default_settings() {
		if ( false === get_option( 'ada_ui_theme', false ) ) {
			update_option( 'ada_ui_theme', 'basic' );
		}

		if ( false === get_option( 'ada_basic_primary', false ) ) {
			update_option( 'ada_basic_primary', '#000000' );
		}

		// Set default application fields if not already set
		$application_fields = get_option( 'ada_application_fields', array() );
		if ( empty( $application_fields ) ) {
			$application_fields = array(
				array( 'type' => 'text', 'label' => __( 'Name', 'ada-theme' ), 'name' => 'name', 'required' => true ),
				array( 'type' => 'email', 'label' => __( 'Email', 'ada-theme' ), 'name' => 'email', 'required' => true ),
				array( 'type' => 'text', 'label' => __( 'Phone', 'ada-theme' ), 'name' => 'phone', 'required' => false ),
				array( 'type' => 'textarea', 'label' => __( 'Cover Letter', 'ada-theme' ), 'name' => 'cover_letter', 'required' => false ),
				array( 'type' => 'file', 'label' => __( 'Resume', 'ada-theme' ), 'name' => 'resume', 'required' => false ),
			);
			update_option( 'ada_application_fields', $application_fields );
		}

		// Set default requisition fields if not already set
		$requisition_fields = get_option( 'ada_requisition_fields', array() );
		if ( empty( $requisition_fields ) ) {
			$requisition_fields = array(
				array(
					'type'     => 'text',
					'label'    => __( 'Job Title', 'ada-theme' ),
					'name'     => 'job_title',
					'required' => true,
				),
				array(
					'type'     => 'text',
					'label'    => __( 'Location', 'ada-theme' ),
					'name'     => 'location',
					'required' => true,
				),
				array(
					'type'     => 'textarea',
					'label'    => __( 'Job Description', 'ada-theme' ),
					'name'     => 'job_description',
					'required' => true,
				),
				array(
					'type'     => 'text',
					'label'    => __( 'Department', 'ada-theme' ),
					'name'     => 'department',
					'required' => false,
				),
				array(
					'type'     => 'text',
					'label'    => __( 'Salary Range', 'ada-theme' ),
					'name'     => 'salary_range',
					'required' => false,
				),
			);
			update_option( 'ada_requisition_fields', $requisition_fields );
		}

		// Set default logo if not already set
		$logo = get_option( 'ada_logo', '' );
		if ( empty( $logo ) ) {
			// Try to find logo in media library first
			$logo_attachment = get_posts( array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'image',
				'post_status'    => 'inherit',
				'posts_per_page' => 1,
				'meta_query'     => array(
					array(
						'key'   => '_wp_attachment_image_alt',
						'value' => 'logo',
						'compare' => 'LIKE',
					),
				),
			) );
			
			if ( ! empty( $logo_attachment ) ) {
				$logo_url = wp_get_attachment_image_url( $logo_attachment[0]->ID, 'full' );
				if ( $logo_url ) {
					update_option( 'ada_logo', $logo_url );
				}
			} else {
				// Set default logo path (user should upload the image to this location)
				$default_logo_url = ADA_THEME_URL . '/public/images/logo.png';
				update_option( 'ada_logo', $default_logo_url );
			}
		}
	}
}


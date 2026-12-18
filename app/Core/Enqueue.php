<?php
/**
 * Ada Theme - Asset Enqueuing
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
 * Handle asset enqueuing with cache busting
 */
class Enqueue {

	/**
	 * Initialize enqueuing
	 */
	public static function init() {
		$instance = new self();
		$instance->setup_hooks();
	}

	/**
	 * Setup hooks
	 */
	private function setup_hooks() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_styles' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_styles' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_block_editor_assets' ) );
	}

	/**
	 * Check if current request is for an ATS page
	 */
	private function is_ats_page() {
		// Try query var first (available after parse_request)
		$ats_page = get_query_var( 'ada_ats_page' );
		if ( ! empty( $ats_page ) ) {
			return true;
		}
		
		// Fallback: check REQUEST_URI (available during wp_enqueue_scripts)
		if ( isset( $_SERVER['REQUEST_URI'] ) ) {
			$request_uri = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
			// Match /ats/ or /ats followed by / or end of string
			if ( preg_match( '#/ats(/|$)#', $request_uri ) ) {
				return true;
			}
		}
		
		return false;
	}

	/**
	 * Check if current request is for a public jobs page
	 */
	private function is_public_jobs_page() {
		$ats_page = get_query_var( 'ada_ats_page' );
		$public_pages = array( 'jobs', 'job', 'login' );
		return in_array( $ats_page, $public_pages, true );
	}

	/**
	 * Enqueue front-end scripts
	 */
	public function enqueue_scripts() {
		$js_path = ADA_THEME_URL . '/public/js/';
		$js_dir  = ADA_THEME_PATH . '/public/js/';

		// Main theme script - always load
		$theme_js = $js_dir . 'theme.js';
		$version = file_exists( $theme_js ) ? filemtime( $theme_js ) : ADA_THEME_VERSION;
		
		wp_enqueue_script(
			'ada-theme',
			$js_path . 'theme.js',
			array( 'jquery' ),
			$version,
			true
		);

		// Check if we're on an ATS page
		$is_ats_page = $this->is_ats_page();
		$is_public_jobs = $this->is_public_jobs_page();
		
		// Quill JS (for rich text editing) - also for public jobs pages
		if ( $is_public_jobs || ( is_user_logged_in() && ( $is_ats_page || current_user_can( 'read_ada_candidates' ) || current_user_can( 'manage_options' ) ) ) ) {
			wp_enqueue_script(
				'quill',
				'https://cdn.quilljs.com/1.3.6/quill.js',
				array(),
				'1.3.6',
				true
			);
			wp_enqueue_style(
				'quill',
				'https://cdn.quilljs.com/1.3.6/quill.snow.css',
				array(),
				'1.3.6'
			);
		}

		// Custom dialogs - also for public jobs pages
		if ( $is_public_jobs || ( is_user_logged_in() && ( $is_ats_page || current_user_can( 'read_ada_candidates' ) || current_user_can( 'manage_options' ) ) ) ) {
			$dialogs_js = $js_dir . 'ada-dialogs.js';
			if ( file_exists( $dialogs_js ) ) {
				wp_enqueue_script(
					'ada-dialogs',
					$js_path . 'ada-dialogs.js',
					array( 'jquery' ),
					file_exists( $dialogs_js ) ? filemtime( $dialogs_js ) : ADA_THEME_VERSION,
					true
				);
			}
		}

		// Quill integration - also for public jobs pages
		if ( $is_public_jobs || ( is_user_logged_in() && ( $is_ats_page || current_user_can( 'read_ada_candidates' ) || current_user_can( 'manage_options' ) ) ) ) {
			$quill_js = $js_dir . 'ada-quill.js';
			if ( file_exists( $quill_js ) ) {
				wp_enqueue_script(
					'ada-quill',
					$js_path . 'ada-quill.js',
					array( 'jquery', 'quill' ),
					file_exists( $quill_js ) ? filemtime( $quill_js ) : ADA_THEME_VERSION,
					true
				);
			}
		}

		// Cloudflare Turnstile - for public jobs pages only
		if ( $is_public_jobs ) {
			$turnstile_site_key = get_option( 'ada_turnstile_site_key', '' );
			if ( ! empty( $turnstile_site_key ) ) {
				wp_enqueue_script(
					'cloudflare-turnstile',
					'https://challenges.cloudflare.com/turnstile/v0/api.js',
					array(),
					null,
					true
				);
			}
		}

		// Game Mode script - Retro theme only, recruiters/admins on ATS pages
		if ( Appearance::is_game_mode_available() && is_user_logged_in() && $is_ats_page && ! $is_public_jobs ) {
			$current_user = wp_get_current_user();
			$is_recruiter = in_array( 'ada_recruiter', $current_user->roles, true );
			$is_admin = current_user_can( 'manage_options' );
			if ( $is_recruiter || $is_admin ) {
				$game_mode_js = $js_dir . 'ada-game-mode.js';
				if ( file_exists( $game_mode_js ) ) {
					wp_enqueue_script(
						'ada-game-mode',
						$js_path . 'ada-game-mode.js',
						array( 'jquery', 'ada-theme' ),
						filemtime( $game_mode_js ),
						true
					);
					wp_localize_script( 'ada-game-mode', 'adaGameMode', array(
						'apiUrl' => rest_url( 'ada/v1/game-mode/' ),
						'nonce'  => wp_create_nonce( 'wp_rest' ),
						'siteTitle' => get_bloginfo( 'name' ),
						'imagesUrl' => ADA_THEME_URL . '/public/images/',
						'audioUrl' => ADA_THEME_URL . '/public/audio/foggy-day.mp3',
					) );
				}
			}
		}

		// ATS script - also for public jobs pages
		if ( $is_public_jobs || ( is_user_logged_in() && ( $is_ats_page || current_user_can( 'read_ada_candidates' ) || current_user_can( 'manage_options' ) ) ) ) {
			$ats_js = $js_dir . 'ats.js';
			if ( file_exists( $ats_js ) ) {
				wp_enqueue_script(
					'ada-ats',
					$js_path . 'ats.js',
					array( 'jquery', 'ada-theme', 'ada-dialogs', 'ada-quill' ),
					filemtime( $ats_js ),
					true
				);

				// Localize script
				$application_fields = get_option( 'ada_application_fields', array() );
				$can_edit = $is_public_jobs ? false : ( current_user_can( 'edit_ada_candidates' ) || current_user_can( 'manage_options' ) );
				$all_statuses = \AdaTheme\ATS\Models\Candidate::get_all_statuses();
				$turnstile_site_key = get_option( 'ada_turnstile_site_key', '' );
				
				wp_localize_script( 'ada-ats', 'adaATS', array(
					'apiUrl'           => rest_url( 'ada/v1/' ),
					'nonce'            => wp_create_nonce( 'wp_rest' ),
					'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
					'ajaxNonce'        => $is_public_jobs ? '' : wp_create_nonce( 'ada-ajax' ),
					'applicationFields' => $application_fields,
					'canEdit'          => $can_edit,
					'statuses'         => $all_statuses,
					'turnstileSiteKey' => $turnstile_site_key,
					'i18n'             => array(
						'candidateIdRequired' => __( 'Candidate ID is required.', 'ada-theme' ),
						'subjectRequired'     => __( 'Please enter an email subject.', 'ada-theme' ),
						'messageRequired'     => __( 'Please enter an email message.', 'ada-theme' ),
						'emailSentSuccess'    => __( 'Email sent successfully!', 'ada-theme' ),
						'emailSendFailed'     => __( 'Failed to send email.', 'ada-theme' ),
						'emailError'          => __( 'An error occurred while sending the email.', 'ada-theme' ),
						'candidateEmailNotAvailable' => __( 'Candidate email address not available.', 'ada-theme' ),
					),
				) );
			} else {
				wp_enqueue_script(
					'ada-ats',
					$js_path . 'ats.js',
					array( 'jquery', 'ada-theme' ),
					ADA_THEME_VERSION,
					true
				);
				$application_fields = get_option( 'ada_application_fields', array() );
				$can_edit = $is_public_jobs ? false : ( current_user_can( 'edit_ada_candidates' ) || current_user_can( 'manage_options' ) );
				$all_statuses = \AdaTheme\ATS\Models\Candidate::get_all_statuses();
				$turnstile_site_key = get_option( 'ada_turnstile_site_key', '' );
				
				wp_localize_script( 'ada-ats', 'adaATS', array(
					'apiUrl'           => rest_url( 'ada/v1/' ),
					'nonce'            => wp_create_nonce( 'wp_rest' ),
					'ajaxUrl'          => admin_url( 'admin-ajax.php' ),
					'ajaxNonce'        => $is_public_jobs ? '' : wp_create_nonce( 'ada-ajax' ),
					'applicationFields' => $application_fields,
					'canEdit'          => $can_edit,
					'statuses'         => $all_statuses,
					'turnstileSiteKey' => $turnstile_site_key,
					'i18n'             => array(
						'candidateIdRequired' => __( 'Candidate ID is required.', 'ada-theme' ),
						'subjectRequired'     => __( 'Please enter an email subject.', 'ada-theme' ),
						'messageRequired'     => __( 'Please enter an email message.', 'ada-theme' ),
						'emailSentSuccess'    => __( 'Email sent successfully!', 'ada-theme' ),
						'emailSendFailed'     => __( 'Failed to send email.', 'ada-theme' ),
						'emailError'          => __( 'An error occurred while sending the email.', 'ada-theme' ),
						'candidateEmailNotAvailable' => __( 'Candidate email address not available.', 'ada-theme' ),
					),
				) );
			}
		}

		// Embed script (for embed pages)
		$embed_js = $js_dir . 'embed.js';
		if ( file_exists( $embed_js ) ) {
			wp_enqueue_script(
				'ada-embed',
				$js_path . 'embed.js',
				array( 'jquery' ),
				filemtime( $embed_js ),
				true
			);

			wp_localize_script( 'ada-embed', 'adaEmbed', array(
				'apiUrl' => rest_url( 'ada/v1/' ),
				'nonce'  => wp_create_nonce( 'wp_rest' ),
			) );
		}
	}

	/**
	 * Enqueue front-end styles
	 */
	public function enqueue_styles() {
		$css_path = ADA_THEME_URL . '/public/css/';
		$css_dir  = ADA_THEME_PATH . '/public/css/';
		$is_basic = Appearance::is_basic();

		// Site theme stylesheet (Retro or Basic)
		$theme_file = $is_basic ? 'theme-basic.css' : 'theme.css';
		$theme_css  = $css_dir . $theme_file;
		$version    = file_exists( $theme_css ) ? filemtime( $theme_css ) : ADA_THEME_VERSION;

		wp_enqueue_style(
			'ada-theme',
			$css_path . $theme_file,
			array(),
			$version
		);

		if ( $is_basic ) {
			wp_add_inline_style( 'ada-theme', Appearance::get_basic_inline_css() );
		}

		// Check if we're on an ATS page
		$is_ats_page = $this->is_ats_page();
		$is_public_jobs = $this->is_public_jobs_page();

		// ATS stylesheet - also for public jobs pages
		if ( $is_public_jobs || ( is_user_logged_in() && ( $is_ats_page || current_user_can( 'read_ada_candidates' ) || current_user_can( 'manage_options' ) ) ) ) {
			$ats_file = $is_basic ? 'ats-basic.css' : 'ats-retro.css';
			$ats_css  = $css_dir . $ats_file;
			$ats_handle = $is_basic ? 'ada-ats-basic' : 'ada-ats-retro';

			wp_enqueue_style(
				$ats_handle,
				$css_path . $ats_file,
				array( 'ada-theme' ),
				file_exists( $ats_css ) ? filemtime( $ats_css ) : ADA_THEME_VERSION
			);

		}

		// Game Mode CSS - Retro theme only
		if ( Appearance::is_game_mode_available() && is_user_logged_in() && $is_ats_page && ! $is_public_jobs ) {
			$current_user = wp_get_current_user();
			$is_recruiter = in_array( 'ada_recruiter', $current_user->roles, true );
			$is_admin = current_user_can( 'manage_options' );
			if ( $is_recruiter || $is_admin ) {
				$game_mode_css = $css_dir . 'ada-game-mode.css';
				if ( file_exists( $game_mode_css ) ) {
					wp_enqueue_style(
						'ada-game-mode',
						$css_path . 'ada-game-mode.css',
						array( 'ada-ats-retro' ),
						filemtime( $game_mode_css )
					);
				}
			}
		}

		// Embed style (for embed pages)
		$embed_css = $css_dir . 'embed.css';
		if ( file_exists( $embed_css ) ) {
			wp_enqueue_style(
				'ada-embed',
				$css_path . 'embed.css',
				array(),
				filemtime( $embed_css )
			);
		}
	}

	/**
	 * Enqueue admin scripts
	 */
	public function enqueue_admin_scripts( $hook ) {
		// Only on theme settings page
		if ( 'appearance_page_ada-theme-settings' !== $hook ) {
			return;
		}

		$js_path = ADA_THEME_URL . '/public/js/';
		$js_dir  = ADA_THEME_PATH . '/public/js/';

		if ( file_exists( $js_dir . 'admin.js' ) ) {
			wp_enqueue_script(
				'ada-admin',
				$js_path . 'admin.js',
				array( 'jquery', 'jquery-ui-sortable' ),
				filemtime( $js_dir . 'admin.js' ),
				true
			);

			wp_localize_script( 'ada-admin', 'adaAdmin', array(
				'nonce' => wp_create_nonce( 'ada-admin' ),
			) );
		}
	}

	/**
	 * Enqueue admin styles
	 */
	public function enqueue_admin_styles( $hook ) {
		// Only on theme settings page
		if ( 'appearance_page_ada-theme-settings' !== $hook ) {
			return;
		}

		$css_path = ADA_THEME_URL . '/public/css/';
		$css_dir  = ADA_THEME_PATH . '/public/css/';

		if ( file_exists( $css_dir . 'admin.css' ) ) {
			wp_enqueue_style(
				'ada-admin',
				$css_path . 'admin.css',
				array(),
				filemtime( $css_dir . 'admin.css' )
			);
		}
	}

	/**
	 * Enqueue block editor assets
	 */
	public function enqueue_block_editor_assets() {
		// WordPress will automatically handle editor scripts from block.json
		// when using register_block_type_from_metadata()
		// This method is kept for potential future block editor assets
	}
}


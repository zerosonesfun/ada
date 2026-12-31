<?php
/**
 * Ada Theme - Settings
 *
 * @package AdaTheme\Settings
 * @author Billy Wilcosky
 * @since 1.0.0
 */

namespace AdaTheme\Settings;

use AdaTheme\Core\Appearance;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Theme settings
 */
class Settings {

	/**
	 * Initialize settings
	 */
	public static function init() {
		$instance = new self();
		$instance->setup_hooks();
	}

	/**
	 * Setup hooks
	 */
	private function setup_hooks() {
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_filter( 'option_page_capability_ada_application', array( $this, 'application_settings_capability' ) );
		add_action( 'admin_init', array( $this, 'maybe_migrate_resumes' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_media_uploader' ) );
	}

	/**
	 * Batch-migrate legacy public resumes when visiting Ada Settings
	 */
	public function maybe_migrate_resumes() {
		if ( ! current_user_can( 'manage_ada_settings' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin screen gate
		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'ada-theme-settings' !== $page ) {
			return;
		}

		\AdaTheme\ATS\ResumeStorage::ensure_protected_dir();
		\AdaTheme\ATS\ResumeStorage::migrate_batch( 25 );
	}

	/**
	 * Add settings page
	 */
	public function add_settings_page() {
		add_theme_page(
			__( 'Ada Settings', 'ada-theme' ),
			__( 'Ada Settings', 'ada-theme' ),
			'manage_ada_settings',
			'ada-theme-settings',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Enqueue media uploader scripts
	 *
	 * @param string $hook Current admin page hook
	 */
	public function enqueue_media_uploader( $hook ) {
		if ( 'appearance_page_ada-theme-settings' !== $hook ) {
			return;
		}
		
		wp_enqueue_media();
	}

	/**
	 * Register settings
	 */
	public function register_settings() {
		// Gamification settings
		register_setting( 'ada_gamification', 'ada_points_map', array( 'sanitize_callback' => array( $this, 'sanitize_points_map' ) ) );
		register_setting( 'ada_gamification', 'ada_spend_points_email', array( 'sanitize_callback' => 'sanitize_email' ) );
		register_setting( 'ada_gamification', 'ada_game_mode_enabled', array( 'sanitize_callback' => array( $this, 'sanitize_game_mode_enabled' ) ) );
		register_setting( 'ada_gamification', 'ada_game_mode_conversations', array( 'sanitize_callback' => array( $this, 'sanitize_game_mode_conversations' ) ) );
		register_setting( 'ada_gamification', 'ada_game_mode_end_game_status', array( 'sanitize_callback' => array( $this, 'sanitize_game_mode_end_status' ) ) );

		// Requisition form builder
		register_setting( 'ada_requisition', 'ada_requisition_fields', array( 'sanitize_callback' => array( $this, 'sanitize_json' ) ) );

		// Application form fields
		register_setting(
			'ada_application',
			'ada_application_fields',
			array(
				'sanitize_callback' => array( $this, 'sanitize_json' ),
				'capability'        => 'manage_ada_settings',
			)
		);
		register_setting(
			'ada_application',
			'ada_max_active_applications',
			array(
				'sanitize_callback' => array( $this, 'sanitize_max_active_applications' ),
				'capability'        => 'manage_ada_settings',
				'default'           => 0,
			)
		);
		register_setting(
			'ada_application',
			'ada_max_active_applications_message',
			array(
				'sanitize_callback' => 'sanitize_textarea_field',
				'capability'        => 'manage_ada_settings',
				'default'           => '',
			)
		);
		
		// Candidate statuses
		register_setting( 'ada_statuses', 'ada_candidate_statuses', array( 'sanitize_callback' => array( $this, 'sanitize_json' ) ) );

		// Embed settings
		register_setting( 'ada_embed', 'ada_embed_whitelist', array( 'sanitize_callback' => array( $this, 'sanitize_whitelist' ) ) );
		register_setting( 'ada_embed', 'ada_api_key', array( 'sanitize_callback' => 'sanitize_text_field' ) );

		// Appearance settings (Retro / Basic)
		// Note: do not register unused options (e.g. ada_retro_colors) on this group;
		// options.php passes null for missing POST keys and would wipe stored values.
		register_setting( 'ada_appearance', 'ada_ui_theme', array( 'sanitize_callback' => array( Appearance::class, 'sanitize_ui_theme' ) ) );
		register_setting( 'ada_appearance', 'ada_basic_primary', array( 'sanitize_callback' => array( $this, 'sanitize_basic_primary' ) ) );
		register_setting( 'ada_appearance', 'ada_retro_font', array( 'sanitize_callback' => array( $this, 'sanitize_retro_font' ) ) );
		register_setting( 'ada_appearance', 'ada_retro_scanlines', array( 'sanitize_callback' => array( $this, 'sanitize_retro_scanlines' ) ) );
		register_setting( 'ada_appearance', 'ada_favicon', array( 'sanitize_callback' => 'esc_url_raw' ) );

		// General ATS settings
		register_setting( 'ada_general', 'ada_timezone', array( 'sanitize_callback' => 'sanitize_text_field' ) );
		register_setting( 'ada_general', 'ada_logo', array( 'sanitize_callback' => 'esc_url_raw' ) );
		register_setting( 'ada_general', 'ada_turnstile_site_key', array( 'sanitize_callback' => 'sanitize_text_field' ) );
		register_setting( 'ada_general', 'ada_turnstile_secret_key', array( 'sanitize_callback' => 'sanitize_text_field' ) );

		// Email templates
		register_setting( 'ada_email_templates', 'ada_email_templates', array( 'sanitize_callback' => array( $this, 'sanitize_email_templates' ) ) );
	}

	/**
	 * Sanitize points map
	 *
	 * @param array $value Points map
	 * @return array Sanitized points map
	 */
	public function sanitize_points_map( $value ) {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$sanitized = array();
		foreach ( $value as $key => $points ) {
			$sanitized[ sanitize_key( $key ) ] = floatval( $points );
		}

		// When Basic hides Game Mode fields, keep existing game-mode point values.
		if ( Appearance::is_basic() ) {
			$existing = get_option( 'ada_points_map', array() );
			foreach ( array( 'game_mode_hourly', 'game_mode_consecutive_day', 'game_mode_message_bonus' ) as $game_key ) {
				if ( ! isset( $sanitized[ $game_key ] ) && isset( $existing[ $game_key ] ) ) {
					$sanitized[ $game_key ] = floatval( $existing[ $game_key ] );
				}
			}
		}

		return $sanitized;
	}

	/**
	 * Sanitize whitelist
	 *
	 * @param string|array $value Whitelist
	 * @return array Sanitized whitelist
	 */
	public function sanitize_whitelist( $value ) {
		if ( is_array( $value ) ) {
			return array_map( 'sanitize_text_field', $value );
		}

		if ( is_string( $value ) ) {
			$domains = explode( "\n", $value );
			$domains = array_map( 'trim', $domains );
			$domains = array_filter( $domains );
			return array_map( 'sanitize_text_field', $domains );
		}

		return array();
	}

	/**
	 * Sanitize JSON data
	 *
	 * @param mixed $value Value to sanitize
	 * @return array|string Sanitized value
	 */
	public function sanitize_json( $value ) {
		if ( is_string( $value ) ) {
			$decoded = json_decode( $value, true );
			if ( json_last_error() === JSON_ERROR_NONE ) {
				return $decoded;
			}
			return $value;
		}

		if ( is_array( $value ) ) {
			return $value;
		}

		return array();
	}

	/**
	 * Sanitize checkbox value
	 *
	 * @param mixed $value Value to sanitize
	 * @return string '1' if checked, '' if unchecked
	 */
	public function sanitize_checkbox( $value ) {
		return $value ? '1' : '';
	}

	/**
	 * Sanitize the maximum active applications setting.
	 *
	 * Empty or 0 means no cap.
	 *
	 * @param mixed $value Raw value.
	 * @return int
	 */
	public function sanitize_max_active_applications( $value ) {
		if ( '' === $value || null === $value || ! is_numeric( $value ) ) {
			return 0;
		}

		$value = (int) $value;

		return $value > 0 ? $value : 0;
	}

	/**
	 * Capability required to save Application Form settings.
	 *
	 * @return string
	 */
	public function application_settings_capability() {
		return 'manage_ada_settings';
	}

	/**
	 * Sanitize Game Mode enabled flag (preserve under Basic)
	 *
	 * @param mixed $value Raw value
	 * @return string
	 */
	public function sanitize_game_mode_enabled( $value ) {
		if ( Appearance::is_basic() ) {
			return get_option( 'ada_game_mode_enabled', '1' );
		}

		return $value ? '1' : '';
	}

	/**
	 * Sanitize Game Mode end status (preserve under Basic)
	 *
	 * @param mixed $value Raw value
	 * @return string
	 */
	public function sanitize_game_mode_end_status( $value ) {
		if ( ! isset( $_POST['ada_game_mode_end_game_status'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return sanitize_text_field( (string) get_option( 'ada_game_mode_end_game_status', '' ) );
		}

		return sanitize_text_field( (string) $value );
	}

	/**
	 * Theme slug being saved on the Appearance form (falls back to stored)
	 *
	 * @return string
	 */
	private function get_submitted_ui_theme() {
		if ( isset( $_POST['ada_ui_theme'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Settings API verifies nonce.
			return Appearance::sanitize_ui_theme( wp_unslash( $_POST['ada_ui_theme'] ) );
		}

		return Appearance::get_ui_theme();
	}

	/**
	 * Sanitize Retro font choice
	 *
	 * @param mixed $value Raw value
	 * @return string
	 */
	public function sanitize_retro_font( $value ) {
		// Preserve when Basic is selected (Retro fields are disabled and omitted from POST).
		if ( Appearance::THEME_BASIC === $this->get_submitted_ui_theme() ) {
			$existing = get_option( 'ada_retro_font', 'pixel' );
			return $this->sanitize_retro_font_value( $existing );
		}

		return $this->sanitize_retro_font_value( $value );
	}

	/**
	 * Allowlisted Retro font value
	 *
	 * @param mixed $value Raw value
	 * @return string
	 */
	private function sanitize_retro_font_value( $value ) {
		$value = is_string( $value ) ? sanitize_key( $value ) : 'pixel';
		return in_array( $value, array( 'pixel', 'mono' ), true ) ? $value : 'pixel';
	}

	/**
	 * Sanitize Retro scanlines checkbox
	 *
	 * @param mixed $value Raw value
	 * @return bool
	 */
	public function sanitize_retro_scanlines( $value ) {
		if ( Appearance::THEME_BASIC === $this->get_submitted_ui_theme() ) {
			return Appearance::scanlines_enabled();
		}

		return (bool) $value;
	}

	/**
	 * Sanitize Basic primary; preserve when Retro is selected
	 *
	 * @param mixed $value Raw color
	 * @return string
	 */
	public function sanitize_basic_primary( $value ) {
		if ( Appearance::THEME_RETRO === $this->get_submitted_ui_theme() ) {
			return Appearance::get_primary_color();
		}

		$sanitized = Appearance::sanitize_hex_color( $value );
		return $sanitized ? $sanitized : Appearance::DEFAULT_PRIMARY;
	}

	/**
	 * Sanitize Game Mode conversations
	 *
	 * @param mixed $value Value to sanitize
	 * @return array Sanitized conversations
	 */
	public function sanitize_game_mode_conversations( $value ) {
		// Preserve when the conversations UI is not posted (Basic theme or Game Mode disabled).
		if ( ! isset( $_POST['ada_game_mode_conversations'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$existing = get_option( 'ada_game_mode_conversations', array() );
			return is_array( $existing ) ? $existing : array();
		}

		if ( ! is_array( $value ) ) {
			return array();
		}

		$sanitized = array();

		foreach ( $value as $conv ) {
			if ( ! isset( $conv['status'] ) || ! isset( $conv['choices'] ) || ! is_array( $conv['choices'] ) ) {
				continue;
			}

			$status = sanitize_text_field( $conv['status'] );
			$sanitized_choices = array();

			foreach ( $conv['choices'] as $choice ) {
				$text = isset( $choice['text'] ) ? sanitize_textarea_field( $choice['text'] ) : '';
				$key = isset( $choice['key'] ) ? sanitize_text_field( $choice['key'] ) : '';
				$is_rejection = ! empty( $choice['is_rejection'] );
				
				// Handle responses - can be string (newline separated) or array
				$responses = array();
				if ( isset( $choice['responses'] ) ) {
					if ( is_string( $choice['responses'] ) ) {
						// Split by newlines and trim
						$response_lines = explode( "\n", $choice['responses'] );
						foreach ( $response_lines as $line ) {
							$line = trim( $line );
							if ( ! empty( $line ) ) {
								$responses[] = sanitize_textarea_field( $line );
							}
						}
					} elseif ( is_array( $choice['responses'] ) ) {
						foreach ( $choice['responses'] as $response ) {
							$responses[] = sanitize_textarea_field( $response );
						}
					}
				}

				$sanitized_choices[] = array(
					'key'         => $key,
					'text'        => $text,
					'responses'   => $responses,
					'is_rejection' => $is_rejection,
					'type'        => $is_rejection ? 'reject' : 'progress',
				);
			}

			$sanitized[] = array(
				'status'  => $status,
				'choices' => $sanitized_choices,
			);
		}

		return $sanitized;
	}

	/**
	 * Render settings page
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_ada_settings' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'ada-theme' ) );
		}

		$active_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'gamification';
		// Soft-fallback from legacy Retro tab slug
		if ( 'retro' === $active_tab ) {
			$active_tab = 'appearance';
		}
		
		// Show settings errors/success messages
		settings_errors();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Ada Settings', 'ada-theme' ); ?></h1>
			
			<nav class="nav-tab-wrapper">
				<a href="?page=ada-theme-settings&tab=gamification" class="nav-tab <?php echo 'gamification' === $active_tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Gamification', 'ada-theme' ); ?>
				</a>
				<a href="?page=ada-theme-settings&tab=requisition" class="nav-tab <?php echo 'requisition' === $active_tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Requisition Form', 'ada-theme' ); ?>
				</a>
				<a href="?page=ada-theme-settings&tab=application" class="nav-tab <?php echo 'application' === $active_tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Application Form', 'ada-theme' ); ?>
				</a>
				<a href="?page=ada-theme-settings&tab=statuses" class="nav-tab <?php echo 'statuses' === $active_tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Candidate Statuses', 'ada-theme' ); ?>
				</a>
				<a href="?page=ada-theme-settings&tab=embed" class="nav-tab <?php echo 'embed' === $active_tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Embed Settings', 'ada-theme' ); ?>
				</a>
				<a href="?page=ada-theme-settings&tab=appearance" class="nav-tab <?php echo 'appearance' === $active_tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Appearance', 'ada-theme' ); ?>
				</a>
				<a href="?page=ada-theme-settings&tab=general" class="nav-tab <?php echo 'general' === $active_tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'General', 'ada-theme' ); ?>
				</a>
				<a href="?page=ada-theme-settings&tab=email-templates" class="nav-tab <?php echo 'email-templates' === $active_tab ? 'nav-tab-active' : ''; ?>">
					<?php esc_html_e( 'Email Templates', 'ada-theme' ); ?>
				</a>
			</nav>

			<form method="post" action="options.php">
				<?php
				switch ( $active_tab ) {
					case 'gamification':
						settings_fields( 'ada_gamification' );
						$this->render_gamification_settings();
						break;
					case 'requisition':
						settings_fields( 'ada_requisition' );
						$this->render_requisition_settings();
						break;
					case 'application':
						settings_fields( 'ada_application' );
						$this->render_application_settings();
						break;
					case 'statuses':
						settings_fields( 'ada_statuses' );
						$this->render_statuses_settings();
						break;
					case 'embed':
						settings_fields( 'ada_embed' );
						$this->render_embed_settings();
						break;
					case 'appearance':
						settings_fields( 'ada_appearance' );
						$this->render_appearance_settings();
						break;
					case 'general':
						settings_fields( 'ada_general' );
						$this->render_general_settings();
						break;
					case 'email-templates':
						settings_fields( 'ada_email_templates' );
						$this->render_email_templates_settings();
						break;
				}
				submit_button();
				?>
			</form>
		</div>
		
		<script type="text/javascript">
		jQuery(document).ready(function($) {
			// Logo uploader
			var logoFrame;
			$('#ada-upload-logo').on('click', function(e) {
				e.preventDefault();
				
				if (logoFrame) {
					logoFrame.open();
					return;
				}
				
				logoFrame = wp.media({
					title: '<?php echo esc_js( __( 'Select Logo', 'ada-theme' ) ); ?>',
					button: {
						text: '<?php echo esc_js( __( 'Use this logo', 'ada-theme' ) ); ?>'
					},
					library: {
						type: ['image']
					}
				});
				
				logoFrame.on('select', function() {
					var attachment = logoFrame.state().get('selection').first().toJSON();
					$('#ada_logo').val(attachment.url);
					$('#ada-logo-preview').show().find('img').attr('src', attachment.url);
				});
				
				logoFrame.open();
			});
			
			// Favicon uploader
			var faviconFrame;
			$('#ada-upload-favicon').on('click', function(e) {
				e.preventDefault();
				
				if (faviconFrame) {
					faviconFrame.open();
					return;
				}
				
				faviconFrame = wp.media({
					title: '<?php echo esc_js( __( 'Select Favicon', 'ada-theme' ) ); ?>',
					button: {
						text: '<?php echo esc_js( __( 'Use this favicon', 'ada-theme' ) ); ?>'
					},
					library: {
						type: ['image']
					}
				});
				
				faviconFrame.on('select', function() {
					var attachment = faviconFrame.state().get('selection').first().toJSON();
					$('#ada_favicon').val(attachment.url);
					$('#ada-favicon-preview').show().find('img').attr('src', attachment.url);
				});
				
				faviconFrame.open();
			});
			
			// Remove media buttons
			$(document).on('click', '.ada-remove-media', function(e) {
				e.preventDefault();
				var target = $(this).data('target');
				$('#' + target).val('');
				if (target === 'ada_logo') {
					$('#ada-logo-preview').hide();
				} else if (target === 'ada_favicon') {
					$('#ada-favicon-preview').hide();
				}
			});
		});
		</script>
		<?php
	}

	/**
	 * Render gamification settings
	 */
	private function render_gamification_settings() {
		$points_map = get_option( 'ada_points_map', array() );
		$email      = get_option( 'ada_spend_points_email', get_option( 'admin_email' ) );
		$statuses   = get_option( 'ada_candidate_statuses', array() );
		$game_mode_enabled = get_option( 'ada_game_mode_enabled', '1' ); // Default to enabled
		$show_game_mode = Appearance::is_retro();
		?>
		<div class="ada-settings-section">
			<?php if ( $show_game_mode ) : ?>
			<h2><?php esc_html_e( 'Game Mode', 'ada-theme' ); ?></h2>
			<div class="ada-points-settings-card">
				<table class="form-table">
					<tr>
						<th scope="row">
							<label for="ada_game_mode_enabled"><?php esc_html_e( 'Enable Game Mode', 'ada-theme' ); ?></label>
						</th>
						<td>
							<input type="checkbox" id="ada_game_mode_enabled" name="ada_game_mode_enabled" value="1" <?php checked( $game_mode_enabled, '1' ); ?>>
							<p class="description"><?php esc_html_e( 'Enable or disable Game Mode for all users. When disabled, the Game Mode button will be hidden and Game Mode features will be unavailable.', 'ada-theme' ); ?></p>
						</td>
					</tr>
				</table>
			</div>
			<?php endif; ?>
			
			<h2><?php esc_html_e( 'Points System', 'ada-theme' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Configure how many points users earn for different actions.', 'ada-theme' ); ?></p>
			
			<div class="ada-points-settings-card">
				<h3><?php esc_html_e( 'Base Actions', 'ada-theme' ); ?></h3>
				<table class="form-table ada-points-table">
					<tr>
						<th scope="row">
							<label for="ada_points_map_hourly"><?php esc_html_e( 'Hourly Login', 'ada-theme' ); ?></label>
						</th>
						<td>
							<input type="number" id="ada_points_map_hourly" name="ada_points_map[hourly]" value="<?php echo esc_attr( $points_map['hourly'] ?? 1 ); ?>" min="0" step="0.5" class="regular-text">
							<p class="description"><?php esc_html_e( 'Points awarded for each hour logged in', 'ada-theme' ); ?></p>
				</td>
			</tr>
					<tr>
						<th scope="row">
							<label for="ada_points_map_candidate_reviewed"><?php esc_html_e( 'Candidate Reviewed', 'ada-theme' ); ?></label>
						</th>
						<td>
							<input type="number" id="ada_points_map_candidate_reviewed" name="ada_points_map[candidate_reviewed]" value="<?php echo esc_attr( $points_map['candidate_reviewed'] ?? 0.5 ); ?>" min="0" step="0.5" class="regular-text">
							<p class="description"><?php esc_html_e( 'Points awarded once per candidate when reviewed', 'ada-theme' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="ada_points_map_status_progression"><?php esc_html_e( 'Status Progression', 'ada-theme' ); ?></label>
						</th>
						<td>
							<input type="number" id="ada_points_map_status_progression" name="ada_points_map[status_progression]" value="<?php echo esc_attr( $points_map['status_progression'] ?? 0.5 ); ?>" min="0" step="0.5" class="regular-text">
							<p class="description"><?php esc_html_e( 'Points awarded each time a candidate moves forward in the pipeline', 'ada-theme' ); ?></p>
						</td>
					</tr>
				</table>
			</div>
			
			<?php if ( $show_game_mode ) : ?>
			<div class="ada-points-settings-card">
				<h3><?php esc_html_e( 'Game Mode Points', 'ada-theme' ); ?></h3>
				<table class="form-table ada-points-table">
					<tr>
						<th scope="row">
							<label for="ada_points_map_game_mode_hourly"><?php esc_html_e( 'Game Mode Hourly', 'ada-theme' ); ?></label>
						</th>
						<td>
							<input type="number" id="ada_points_map_game_mode_hourly" name="ada_points_map[game_mode_hourly]" value="<?php echo esc_attr( $points_map['game_mode_hourly'] ?? 1 ); ?>" min="0" step="0.5" class="regular-text">
							<p class="description"><?php esc_html_e( 'Points awarded for each hour spent in Game Mode', 'ada-theme' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="ada_points_map_game_mode_consecutive_day"><?php esc_html_e( 'Consecutive Day Bonus', 'ada-theme' ); ?></label>
						</th>
						<td>
							<input type="number" id="ada_points_map_game_mode_consecutive_day" name="ada_points_map[game_mode_consecutive_day]" value="<?php echo esc_attr( $points_map['game_mode_consecutive_day'] ?? 3 ); ?>" min="0" step="0.5" class="regular-text">
							<p class="description"><?php esc_html_e( 'Points awarded when opening Game Mode on consecutive days', 'ada-theme' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="ada_points_map_game_mode_message_bonus"><?php esc_html_e( 'Message Bonus (5 Candidates)', 'ada-theme' ); ?></label>
						</th>
						<td>
							<input type="number" id="ada_points_map_game_mode_message_bonus" name="ada_points_map[game_mode_message_bonus]" value="<?php echo esc_attr( $points_map['game_mode_message_bonus'] ?? 5 ); ?>" min="0" step="0.5" class="regular-text">
							<p class="description"><?php esc_html_e( 'Points awarded when messaging 5 different candidates within 1 hour', 'ada-theme' ); ?></p>
						</td>
					</tr>
				</table>
			</div>
			<?php endif; ?>
			
			<?php if ( ! empty( $statuses ) ) : ?>
				<div class="ada-points-settings-card">
					<h3><?php esc_html_e( 'Status-Specific Points', 'ada-theme' ); ?></h3>
					<p class="description"><?php esc_html_e( 'Points awarded when a candidate reaches each status. Set to 0 to disable points for that status.', 'ada-theme' ); ?></p>
					<table class="form-table ada-points-table">
						<?php foreach ( $statuses as $status_index => $status ) : ?>
							<?php
							$status_slug = $status['slug'] ?? '';
							$status_name = $status['name'] ?? '';
							$status_points = $points_map[ $status_slug ] ?? 0;
							?>
							<tr>
								<th scope="row">
									<label for="ada_points_map_<?php echo esc_attr( $status_slug ); ?>"><?php echo esc_html( $status_name ); ?></label>
								</th>
								<td>
									<input type="number" id="ada_points_map_<?php echo esc_attr( $status_slug ); ?>" name="ada_points_map[<?php echo esc_attr( $status_slug ); ?>]" value="<?php echo esc_attr( $status_points ); ?>" min="0" step="0.5" class="regular-text">
									<p class="description"><?php echo esc_html( sprintf( __( 'Points awarded when candidate reaches %s status', 'ada-theme' ), $status_name ) ); ?></p>
								</td>
							</tr>
						<?php endforeach; ?>
					</table>
				</div>
			<?php else : ?>
				<div class="notice notice-info">
					<p><?php esc_html_e( 'No candidate statuses configured yet. Configure statuses in the Candidate Statuses tab to set status-specific points.', 'ada-theme' ); ?></p>
				</div>
			<?php endif; ?>
			
			<div class="ada-points-settings-card">
				<h3><?php esc_html_e( 'Email Settings', 'ada-theme' ); ?></h3>
				<table class="form-table">
			<tr>
				<th scope="row">
					<label for="ada_spend_points_email"><?php esc_html_e( 'Spend Points Email', 'ada-theme' ); ?></label>
				</th>
				<td>
					<input type="email" id="ada_spend_points_email" name="ada_spend_points_email" value="<?php echo esc_attr( $email ); ?>" class="regular-text">
							<p class="description"><?php esc_html_e( 'Email address to receive notifications when users spend points', 'ada-theme' ); ?></p>
				</td>
			</tr>
		</table>
			</div>

			<?php
			// Game Mode Conversations (Retro theme only, and only if Game Mode is enabled)
			if ( $show_game_mode && $game_mode_enabled === '1' ) :
				$conversations = get_option( 'ada_game_mode_conversations', array() );
				$end_game_status = get_option( 'ada_game_mode_end_game_status', '' );
				$site_title = get_bloginfo( 'name' );
			?>
			<div class="ada-points-settings-card">
				<h3><?php esc_html_e( 'Game Mode Conversations', 'ada-theme' ); ?></h3>
				<p class="description"><?php esc_html_e( 'Configure conversation templates for Game Mode. Each status can have custom messages. Positive messages advance candidates to the next step, rejection messages move them to rejected status.', 'ada-theme' ); ?></p>
				<p class="description"><?php esc_html_e( 'Use "End Game Here" to stop conversations at a specific status. Once a candidate reaches that status, no further conversation choices will be offered.', 'ada-theme' ); ?></p>
				
				<!-- Hidden input to store end game status -->
				<input type="hidden" id="ada_game_mode_end_game_status" name="ada_game_mode_end_game_status" value="<?php echo esc_attr( $end_game_status ); ?>">
				
				<?php if ( ! empty( $statuses ) ) : 
					// Build flattened list of all statuses and substeps
					$all_status_items = array();
					$conversation_index = 0;
					foreach ( $statuses as $status_index => $status ) {
						$status_slug = $status['slug'] ?? '';
						$status_name = $status['name'] ?? '';
						$steps = $status['steps'] ?? array();
						
						// Add main status
						if ( $status_slug ) {
							$all_status_items[] = array(
								'type' => 'main',
								'slug' => $status_slug,
								'name' => $status_name,
								'parent' => null,
								'index' => $conversation_index++,
							);
						}
						
						// Add substeps
						if ( ! empty( $steps ) && is_array( $steps ) ) {
							foreach ( $steps as $step ) {
								$step_slug = $step['slug'] ?? '';
								$step_name = $step['name'] ?? '';
								if ( $step_slug ) {
									$all_status_items[] = array(
										'type' => 'substep',
										'slug' => $step_slug,
										'name' => $step_name,
										'parent' => $status_slug,
										'parent_name' => $status_name,
										'index' => $conversation_index++,
									);
								}
							}
						}
					}
					
					// Get all status slugs to determine first/last
					$all_slugs = \AdaTheme\ATS\Models\Candidate::get_all_status_slugs();
					$total_items = count( $all_status_items );
				?>
					<div id="ada-game-mode-conversations-list">
						<?php foreach ( $all_status_items as $item_index => $item ) : ?>
							<?php
							$status_slug = $item['slug'];
							$status_name = $item['name'];
							$is_substep = ( $item['type'] === 'substep' );
							$parent_name = $item['parent_name'] ?? '';
							
							// Check if this is first or last item
							$is_first = ( $item_index === 0 );
							$is_last = ( $item_index === ( $total_items - 1 ) );
							$can_have_end_game = ! $is_first && ! $is_last;
							
							// Check if this status is the end game status
							$is_end_game_status = ( $end_game_status === $status_slug );
							
							// Get conversation for this status
							$conv = null;
							foreach ( $conversations as $c ) {
								if ( isset( $c['status'] ) && $c['status'] === $status_slug ) {
									$conv = $c;
									break;
								}
							}
							
							// Default values
							$positive_text = $conv['choices'][0]['text'] ?? sprintf( __( 'Hello, {candidate_name}! Welcome to %s. We\'ll be reviewing your information soon!', 'ada-theme' ), $site_title );
							$rejection_text = $conv['choices'][1]['text'] ?? __( 'Hello, {candidate_name}. I\'m sorry, but you aren\'t what we\'re looking for right now. But, we\'ll keep you in mind.', 'ada-theme' );
							$positive_responses = $conv['choices'][0]['responses'] ?? array( __( 'Thank you so much! I can\'t wait to learn more about your company.', 'ada-theme' ) );
							$rejection_responses = $conv['choices'][1]['responses'] ?? array(
								__( 'Thank you for letting me know.', 'ada-theme' ),
								__( 'I understand. Thank you for your time.', 'ada-theme' ),
								__( 'That\'s disappointing, but I appreciate the update.', 'ada-theme' ),
								__( 'Thank you for the opportunity.', 'ada-theme' ),
								__( 'I appreciate the feedback.', 'ada-theme' ),
								__( 'That\'s too bad, but thanks anyway.', 'ada-theme' ),
								__( 'I was really hoping for this position, but I understand.', 'ada-theme' ),
								__( 'This is upsetting, but thank you for your honesty.', 'ada-theme' ),
								__( 'I can\'t believe this. I thought I was perfect for this role.', 'ada-theme' ),
								__( 'Well, that\'s disappointing. I wish you had given me a chance.', 'ada-theme' ),
							);
							
							$display_name = $is_substep ? $parent_name . ': ' . $status_name : $status_name;
							$conversation_index = $item['index'];
							?>
							<div class="ada-conversation-status-card <?php echo $is_substep ? 'ada-conversation-substep' : ''; ?>" data-status-slug="<?php echo esc_attr( $status_slug ); ?>">
								<div class="ada-conversation-status-header">
									<h4>
										<?php if ( $is_substep ) : ?>
											<span style="margin-left: 20px; opacity: 0.8;">└─ </span>
										<?php endif; ?>
										<?php echo esc_html( $display_name ); ?> (<?php echo esc_html( $status_slug ); ?>)
										<?php if ( $is_substep ) : ?>
											<span style="font-size: 0.85em; color: #666;">— <?php esc_html_e( 'Substep', 'ada-theme' ); ?></span>
										<?php endif; ?>
									</h4>
									<div class="ada-conversation-status-header-buttons">
										<?php if ( $can_have_end_game ) : ?>
											<button type="button" class="button ada-end-game-btn <?php echo $is_end_game_status ? 'ada-end-game-active' : ''; ?>" data-status-slug="<?php echo esc_attr( $status_slug ); ?>">
												<?php echo $is_end_game_status ? esc_html__( '✓ End Game Here', 'ada-theme' ) : esc_html__( 'End Game Here', 'ada-theme' ); ?>
											</button>
										<?php endif; ?>
										<button type="button" class="button ada-toggle-conversation"><?php esc_html_e( 'Edit', 'ada-theme' ); ?></button>
									</div>
								</div>
								<div class="ada-conversation-status-settings" style="display:none;">
									<input type="hidden" name="ada_game_mode_conversations[<?php echo esc_attr( $conversation_index ); ?>][status]" value="<?php echo esc_attr( $status_slug ); ?>">
									
									<div class="ada-conversation-choice">
										<h5><?php esc_html_e( 'Positive Message (advances to next step)', 'ada-theme' ); ?></h5>
										<label>
											<?php esc_html_e( 'Recruiter Message:', 'ada-theme' ); ?>
											<textarea name="ada_game_mode_conversations[<?php echo esc_attr( $conversation_index ); ?>][choices][0][text]" rows="2" class="large-text"><?php echo esc_textarea( $positive_text ); ?></textarea>
											<p class="description"><?php esc_html_e( 'Use {candidate_name} and {Site Title} as placeholders.', 'ada-theme' ); ?></p>
										</label>
										<label>
											<?php esc_html_e( 'Candidate Response:', 'ada-theme' ); ?>
											<textarea name="ada_game_mode_conversations[<?php echo esc_attr( $conversation_index ); ?>][choices][0][responses]" rows="3" class="large-text" placeholder="<?php esc_attr_e( 'One response per line. One will be randomly selected.', 'ada-theme' ); ?>"><?php echo esc_textarea( is_array( $positive_responses ) ? implode( "\n", $positive_responses ) : $positive_responses ); ?></textarea>
										</label>
										<input type="hidden" name="ada_game_mode_conversations[<?php echo esc_attr( $conversation_index ); ?>][choices][0][key]" value="positive_<?php echo esc_attr( $status_slug ); ?>">
										<input type="hidden" name="ada_game_mode_conversations[<?php echo esc_attr( $conversation_index ); ?>][choices][0][is_rejection]" value="0">
									</div>
									
									<div class="ada-conversation-choice">
										<h5><?php esc_html_e( 'Rejection Message (moves to rejected status)', 'ada-theme' ); ?></h5>
										<label>
											<?php esc_html_e( 'Recruiter Message:', 'ada-theme' ); ?>
											<textarea name="ada_game_mode_conversations[<?php echo esc_attr( $conversation_index ); ?>][choices][1][text]" rows="2" class="large-text"><?php echo esc_textarea( $rejection_text ); ?></textarea>
										</label>
										<label>
											<?php esc_html_e( 'Candidate Responses (one per line, one will be randomly selected):', 'ada-theme' ); ?>
											<textarea name="ada_game_mode_conversations[<?php echo esc_attr( $conversation_index ); ?>][choices][1][responses]" rows="5" class="large-text"><?php echo esc_textarea( is_array( $rejection_responses ) ? implode( "\n", $rejection_responses ) : ( is_string( $rejection_responses ) ? $rejection_responses : '' ) ); ?></textarea>
										</label>
										<input type="hidden" name="ada_game_mode_conversations[<?php echo esc_attr( $conversation_index ); ?>][choices][1][key]" value="reject_<?php echo esc_attr( $status_slug ); ?>">
										<input type="hidden" name="ada_game_mode_conversations[<?php echo esc_attr( $conversation_index ); ?>][choices][1][is_rejection]" value="1">
									</div>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				<?php else : ?>
					<div class="notice notice-info">
						<p><?php esc_html_e( 'No candidate statuses configured yet. Configure statuses in the Candidate Statuses tab first.', 'ada-theme' ); ?></p>
					</div>
				<?php endif; ?>
			</div>
			<?php endif; // End Game Mode enabled check ?>
		</div>
		
		<?php if ( $show_game_mode && $game_mode_enabled === '1' ) : ?>
		<script type="text/javascript">
		jQuery(document).ready(function($) {
			// Toggle conversation settings
			$(document).on('click', '.ada-toggle-conversation', function() {
				$(this).closest('.ada-conversation-status-card').find('.ada-conversation-status-settings').toggle();
				$(this).text($(this).text() === '<?php echo esc_js( __( 'Edit', 'ada-theme' ) ); ?>' ? '<?php echo esc_js( __( 'Hide', 'ada-theme' ) ); ?>' : '<?php echo esc_js( __( 'Edit', 'ada-theme' ) ); ?>');
			});
			
			// Handle End Game Here button toggle
			$(document).on('click', '.ada-end-game-btn', function(e) {
				e.preventDefault();
				var $btn = $(this);
				var statusSlug = $btn.data('status-slug');
				var $hiddenInput = $('#ada_game_mode_end_game_status');
				var currentEndGameStatus = $hiddenInput.val();
				
				// Toggle: if this status is already end game, unset it; otherwise, set it
				if (currentEndGameStatus === statusSlug) {
					// Unset - remove end game status
					$hiddenInput.val('');
					$btn.removeClass('ada-end-game-active');
					$btn.text('<?php echo esc_js( __( 'End Game Here', 'ada-theme' ) ); ?>');
				} else {
					// Set - make this the end game status
					// First, remove active class from all buttons
					$('.ada-end-game-btn').removeClass('ada-end-game-active');
					$('.ada-end-game-btn').text('<?php echo esc_js( __( 'End Game Here', 'ada-theme' ) ); ?>');
					
					// Then activate this one
					$hiddenInput.val(statusSlug);
					$btn.addClass('ada-end-game-active');
					$btn.text('<?php echo esc_js( __( '✓ End Game Here', 'ada-theme' ) ); ?>');
				}
			});
		});
		</script>
		<?php endif; ?>
		<?php
	}

	/**
	 * Render requisition settings
	 */
	private function render_requisition_settings() {
		$fields = get_option( 'ada_requisition_fields', array() );
		
		// Default fields if none exist
		if ( empty( $fields ) ) {
			$fields = array(
				array( 'type' => 'text', 'label' => 'Job Title', 'name' => 'job_title', 'required' => true ),
				array( 'type' => 'text', 'label' => 'Location', 'name' => 'location', 'required' => true ),
				array( 'type' => 'textarea', 'label' => 'Job Description', 'name' => 'job_description', 'required' => true ),
				array( 'type' => 'text', 'label' => 'Department', 'name' => 'department', 'required' => false ),
				array( 'type' => 'text', 'label' => 'Salary Range', 'name' => 'salary_range', 'required' => false ),
			);
		}
		
		$field_types = array(
			'text'     => __( 'Text Input', 'ada-theme' ),
			'textarea' => __( 'Textarea', 'ada-theme' ),
			'email'    => __( 'Email', 'ada-theme' ),
			'select'   => __( 'Select Dropdown', 'ada-theme' ),
			'number'   => __( 'Number', 'ada-theme' ),
			'date'     => __( 'Date', 'ada-theme' ),
			'url'      => __( 'URL', 'ada-theme' ),
		);
		?>
		<h2><?php esc_html_e( 'Requisition Form Builder', 'ada-theme' ); ?></h2>
		<p><?php esc_html_e( 'Configure the fields for the requisition request form. Drag fields to reorder.', 'ada-theme' ); ?></p>
		
		<div id="ada-requisition-builder" class="ada-form-builder">
			<div id="ada-requisition-fields-list" class="ada-fields-list">
				<?php foreach ( $fields as $index => $field ) : ?>
					<div class="ada-form-field" data-index="<?php echo esc_attr( $index ); ?>">
						<div class="ada-field-header">
							<span class="ada-field-handle">☰</span>
							<strong><?php echo esc_html( $field['label'] ?? '' ); ?></strong>
							<span class="ada-field-type"><?php echo esc_html( $field_types[ $field['type'] ?? 'text' ] ?? '' ); ?></span>
							<button type="button" class="button ada-remove-field" data-index="<?php echo esc_attr( $index ); ?>"><?php esc_html_e( 'Remove', 'ada-theme' ); ?></button>
						</div>
						<div class="ada-field-settings" style="display:none;">
							<input type="hidden" name="ada_requisition_fields[<?php echo esc_attr( $index ); ?>][type]" value="<?php echo esc_attr( $field['type'] ?? 'text' ); ?>" class="ada-field-type-input">
							<label>
								<?php esc_html_e( 'Label:', 'ada-theme' ); ?>
								<input type="text" name="ada_requisition_fields[<?php echo esc_attr( $index ); ?>][label]" value="<?php echo esc_attr( $field['label'] ?? '' ); ?>" class="ada-field-label-input" required>
							</label>
							<label>
								<?php esc_html_e( 'Field Name (slug):', 'ada-theme' ); ?>
								<input type="text" name="ada_requisition_fields[<?php echo esc_attr( $index ); ?>][name]" value="<?php echo esc_attr( $field['name'] ?? '' ); ?>" class="ada-field-name-input" required>
							</label>
							<label>
								<input type="checkbox" name="ada_requisition_fields[<?php echo esc_attr( $index ); ?>][required]" value="1" <?php checked( ! empty( $field['required'] ) ); ?>>
								<?php esc_html_e( 'Required', 'ada-theme' ); ?>
							</label>
							<?php if ( 'select' === ( $field['type'] ?? '' ) ) : ?>
								<label>
									<?php esc_html_e( 'Options (one per line):', 'ada-theme' ); ?>
									<textarea name="ada_requisition_fields[<?php echo esc_attr( $index ); ?>][options]" rows="3"><?php echo esc_textarea( isset( $field['options'] ) ? ( is_array( $field['options'] ) ? implode( "\n", $field['options'] ) : $field['options'] ) : '' ); ?></textarea>
								</label>
							<?php endif; ?>
						</div>
						<button type="button" class="button ada-toggle-field"><?php esc_html_e( 'Edit', 'ada-theme' ); ?></button>
					</div>
				<?php endforeach; ?>
			</div>
			
			<div class="ada-add-field-section">
				<h3><?php esc_html_e( 'Add New Field', 'ada-theme' ); ?></h3>
				<select id="ada-new-field-type" class="ada-new-field-type">
					<?php foreach ( $field_types as $type => $label ) : ?>
						<option value="<?php echo esc_attr( $type ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="button" id="ada-add-requisition-field" class="button button-primary"><?php esc_html_e( 'Add Field', 'ada-theme' ); ?></button>
			</div>
		</div>
		
		<script type="text/javascript">
		jQuery(document).ready(function($) {
			var fieldIndex = <?php echo count( $fields ); ?>;
			
			// Make fields sortable
			$('#ada-requisition-fields-list').sortable({
				handle: '.ada-field-handle',
				axis: 'y',
				update: function() {
					// Reindex fields
					$('#ada-requisition-fields-list .ada-form-field').each(function(index) {
						$(this).attr('data-index', index);
						$(this).find('input, select, textarea').each(function() {
							var name = $(this).attr('name');
							if (name) {
								var newName = name.replace(/\[\d+\]/, '[' + index + ']');
								$(this).attr('name', newName);
							}
						});
					});
				}
			});
			
			// Toggle field settings
			$(document).on('click', '.ada-toggle-field', function() {
				$(this).closest('.ada-form-field').find('.ada-field-settings').toggle();
				$(this).text($(this).text() === '<?php echo esc_js( __( 'Edit', 'ada-theme' ) ); ?>' ? '<?php echo esc_js( __( 'Hide', 'ada-theme' ) ); ?>' : '<?php echo esc_js( __( 'Edit', 'ada-theme' ) ); ?>');
			});
			
			// Remove field
			$(document).on('click', '.ada-remove-field', function() {
				if (confirm('<?php echo esc_js( __( 'Are you sure you want to remove this field?', 'ada-theme' ) ); ?>')) {
					$(this).closest('.ada-form-field').remove();
				}
			});
			
			// Add new field
			$('#ada-add-requisition-field').on('click', function() {
				var type = $('#ada-new-field-type').val();
				var typeLabel = $('#ada-new-field-type option:selected').text();
				var fieldHtml = '<div class="ada-form-field" data-index="' + fieldIndex + '">' +
					'<div class="ada-field-header">' +
					'<span class="ada-field-handle">☰</span>' +
					'<strong class="ada-field-label-display">New Field</strong>' +
					'<span class="ada-field-type">' + typeLabel + '</span>' +
					'<button type="button" class="button ada-remove-field"><?php echo esc_js( __( 'Remove', 'ada-theme' ) ); ?></button>' +
					'</div>' +
					'<div class="ada-field-settings">' +
					'<input type="hidden" name="ada_requisition_fields[' + fieldIndex + '][type]" value="' + type + '" class="ada-field-type-input">' +
					'<label><?php echo esc_js( __( 'Label:', 'ada-theme' ) ); ?> <input type="text" name="ada_requisition_fields[' + fieldIndex + '][label]" value="New Field" class="ada-field-label-input" required></label>' +
					'<label><?php echo esc_js( __( 'Field Name (slug):', 'ada-theme' ) ); ?> <input type="text" name="ada_requisition_fields[' + fieldIndex + '][name]" value="new_field_' + fieldIndex + '" class="ada-field-name-input" required></label>' +
					'<label><input type="checkbox" name="ada_requisition_fields[' + fieldIndex + '][required]" value="1"> <?php echo esc_js( __( 'Required', 'ada-theme' ) ); ?></label>' +
					(type === 'select' ? '<label><?php echo esc_js( __( 'Options (one per line):', 'ada-theme' ) ); ?> <textarea name="ada_requisition_fields[' + fieldIndex + '][options]" rows="3"></textarea></label>' : '') +
					'</div>' +
					'<button type="button" class="button ada-toggle-field"><?php echo esc_js( __( 'Edit', 'ada-theme' ) ); ?></button>' +
					'</div>';
				
				$('#ada-requisition-fields-list').append(fieldHtml);
				fieldIndex++;
			});
			
			// Update label display when changed
			$(document).on('input', '.ada-field-label-input', function() {
				$(this).closest('.ada-form-field').find('.ada-field-label-display').text($(this).val() || 'New Field');
			});
		});
		</script>
		<?php
	}

	/**
	 * Render application settings - Simple field builder (no steps)
	 */
	private function render_application_settings() {
		$fields = get_option( 'ada_application_fields', array() );
		
		// Default fields if none exist
		if ( empty( $fields ) ) {
			$fields = array(
				array( 'type' => 'text', 'label' => __( 'Name', 'ada-theme' ), 'name' => 'name', 'required' => true ),
				array( 'type' => 'email', 'label' => __( 'Email', 'ada-theme' ), 'name' => 'email', 'required' => true ),
				array( 'type' => 'text', 'label' => __( 'Phone', 'ada-theme' ), 'name' => 'phone', 'required' => false ),
				array( 'type' => 'textarea', 'label' => __( 'Cover Letter', 'ada-theme' ), 'name' => 'cover_letter', 'required' => false ),
				array( 'type' => 'file', 'label' => __( 'Resume', 'ada-theme' ), 'name' => 'resume', 'required' => false ),
			);
		}
		
		$field_types = array(
			'text'     => __( 'Text Input', 'ada-theme' ),
			'textarea' => __( 'Textarea', 'ada-theme' ),
			'email'    => __( 'Email', 'ada-theme' ),
			'select'   => __( 'Select Dropdown', 'ada-theme' ),
			'number'   => __( 'Number', 'ada-theme' ),
			'date'     => __( 'Date', 'ada-theme' ),
			'url'      => __( 'URL', 'ada-theme' ),
			'file'     => __( 'File Upload', 'ada-theme' ),
			'checkbox' => __( 'Checkbox', 'ada-theme' ),
			'radio'    => __( 'Radio', 'ada-theme' ),
		);

		$max_active_applications = absint( get_option( 'ada_max_active_applications', 0 ) );
		$max_active_message      = (string) get_option( 'ada_max_active_applications_message', '' );
		if ( '' === trim( $max_active_message ) ) {
			$max_active_message = \AdaTheme\ATS\Models\Candidate::get_default_active_application_limit_message();
		}
		?>
		<h2><?php esc_html_e( 'Application Limits', 'ada-theme' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row">
					<label for="ada_max_active_applications"><?php esc_html_e( 'Maximum active applications per email', 'ada-theme' ); ?></label>
				</th>
				<td>
					<input
						type="number"
						id="ada_max_active_applications"
						name="ada_max_active_applications"
						value="<?php echo esc_attr( $max_active_applications ); ?>"
						min="0"
						step="1"
						class="small-text"
					>
					<p class="description"><?php esc_html_e( 'How many jobs one email address can be considered for at the same time. Enter 0 for unlimited. Rejected and hired applications do not count.', 'ada-theme' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="ada_max_active_applications_message"><?php esc_html_e( 'Active application limit message', 'ada-theme' ); ?></label>
				</th>
				<td>
					<textarea
						id="ada_max_active_applications_message"
						name="ada_max_active_applications_message"
						rows="5"
						class="large-text"
					><?php echo esc_textarea( $max_active_message ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Shown to an applicant who tries to apply after reaching the limit. Use {limit} where the saved number should appear.', 'ada-theme' ); ?></p>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Application Form Fields', 'ada-theme' ); ?></h2>
		<p><?php esc_html_e( 'Configure the fields that applicants will fill out when applying to any requisition. Drag fields to reorder.', 'ada-theme' ); ?></p>
		
		<div id="ada-application-builder" class="ada-form-builder">
			<div id="ada-application-fields-list" class="ada-fields-list">
				<?php foreach ( $fields as $index => $field ) : ?>
					<?php $is_resume_field = ( $field['name'] ?? '' ) === 'resume' || ( $field['name'] ?? '' ) === 'resume_url'; ?>
					<div class="ada-form-field" data-index="<?php echo esc_attr( $index ); ?>" <?php echo $is_resume_field ? 'data-resume-field="true"' : ''; ?>>
						<div class="ada-field-header">
							<span class="ada-field-handle">☰</span>
							<strong class="ada-field-label-display"><?php echo esc_html( $field['label'] ?? '' ); ?></strong>
							<span class="ada-field-type"><?php echo esc_html( $field_types[ $field['type'] ?? 'text' ] ?? '' ); ?></span>
							<?php if ( ! $is_resume_field ) : ?>
								<button type="button" class="button ada-remove-field" data-index="<?php echo esc_attr( $index ); ?>"><?php esc_html_e( 'Remove', 'ada-theme' ); ?></button>
							<?php else : ?>
								<span class="description" style="color: #666; font-style: italic;"><?php esc_html_e( 'Required - Cannot be removed', 'ada-theme' ); ?></span>
							<?php endif; ?>
						</div>
						<div class="ada-field-settings" style="display:none;">
							<input type="hidden" name="ada_application_fields[<?php echo esc_attr( $index ); ?>][type]" value="<?php echo esc_attr( $field['type'] ?? 'text' ); ?>" class="ada-field-type-input">
							<label>
								<?php esc_html_e( 'Label:', 'ada-theme' ); ?>
								<input type="text" name="ada_application_fields[<?php echo esc_attr( $index ); ?>][label]" value="<?php echo esc_attr( $field['label'] ?? '' ); ?>" class="ada-field-label-input" required>
							</label>
							<label>
								<?php esc_html_e( 'Field Name (slug):', 'ada-theme' ); ?>
								<input type="text" name="ada_application_fields[<?php echo esc_attr( $index ); ?>][name]" value="<?php echo esc_attr( $field['name'] ?? '' ); ?>" class="ada-field-name-input" required>
							</label>
							<label>
								<input type="checkbox" name="ada_application_fields[<?php echo esc_attr( $index ); ?>][required]" value="1" <?php checked( ! empty( $field['required'] ) ); ?>>
								<?php esc_html_e( 'Required', 'ada-theme' ); ?>
							</label>
							<?php if ( 'select' === ( $field['type'] ?? '' ) || 'radio' === ( $field['type'] ?? '' ) ) : ?>
								<label>
									<?php esc_html_e( 'Options (one per line):', 'ada-theme' ); ?>
									<textarea name="ada_application_fields[<?php echo esc_attr( $index ); ?>][options]" rows="3"><?php echo esc_textarea( isset( $field['options'] ) ? ( is_array( $field['options'] ) ? implode( "\n", $field['options'] ) : $field['options'] ) : '' ); ?></textarea>
								</label>
							<?php endif; ?>
						</div>
						<button type="button" class="button ada-toggle-field"><?php esc_html_e( 'Edit', 'ada-theme' ); ?></button>
					</div>
				<?php endforeach; ?>
			</div>
			
			<div class="ada-add-field-section">
				<h3><?php esc_html_e( 'Add New Field', 'ada-theme' ); ?></h3>
				<select id="ada-new-application-field-type" class="ada-new-field-type">
					<?php foreach ( $field_types as $type => $label ) : ?>
						<option value="<?php echo esc_attr( $type ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="button" id="ada-add-application-field" class="button button-primary"><?php esc_html_e( 'Add Field', 'ada-theme' ); ?></button>
			</div>
		</div>
		
		<script type="text/javascript">
		jQuery(document).ready(function($) {
			var fieldIndex = <?php echo count( $fields ); ?>;
			
			// Make fields sortable
			$('#ada-application-fields-list').sortable({
				handle: '.ada-field-handle',
				axis: 'y',
				update: function() {
					// Reindex fields
					$('#ada-application-fields-list .ada-form-field').each(function(index) {
						$(this).attr('data-index', index);
						$(this).find('input, select, textarea').each(function() {
							var name = $(this).attr('name');
							if (name) {
								var newName = name.replace(/\[\d+\]/, '[' + index + ']');
								$(this).attr('name', newName);
							}
						});
					});
				}
			});
			
			// Toggle field settings
			$(document).on('click', '.ada-toggle-field', function() {
				$(this).closest('.ada-form-field').find('.ada-field-settings').toggle();
				$(this).text($(this).text() === '<?php echo esc_js( __( 'Edit', 'ada-theme' ) ); ?>' ? '<?php echo esc_js( __( 'Hide', 'ada-theme' ) ); ?>' : '<?php echo esc_js( __( 'Edit', 'ada-theme' ) ); ?>');
			});
			
			// Remove field
			$(document).on('click', '.ada-remove-field', function() {
				var $field = $(this).closest('.ada-form-field');
				// Prevent removal of resume field
				if ($field.data('resume-field')) {
					alert('<?php echo esc_js( __( 'The resume field cannot be removed as it is required for PDF parsing.', 'ada-theme' ) ); ?>');
					return;
				}
				if (confirm('<?php echo esc_js( __( 'Are you sure you want to remove this field?', 'ada-theme' ) ); ?>')) {
					$field.remove();
				}
			});
			
			// Add new field
			$('#ada-add-application-field').on('click', function() {
				var type = $('#ada-new-application-field-type').val();
				var typeLabel = $('#ada-new-application-field-type option:selected').text();
				var fieldHtml = '<div class="ada-form-field" data-index="' + fieldIndex + '">' +
					'<div class="ada-field-header">' +
					'<span class="ada-field-handle">☰</span>' +
					'<strong class="ada-field-label-display">New Field</strong>' +
					'<span class="ada-field-type">' + typeLabel + '</span>' +
					'<button type="button" class="button ada-remove-field"><?php echo esc_js( __( 'Remove', 'ada-theme' ) ); ?></button>' +
					'</div>' +
					'<div class="ada-field-settings" style="display:none;">' +
					'<input type="hidden" name="ada_application_fields[' + fieldIndex + '][type]" value="' + type + '" class="ada-field-type-input">' +
					'<label><?php echo esc_js( __( 'Label:', 'ada-theme' ) ); ?> <input type="text" name="ada_application_fields[' + fieldIndex + '][label]" value="New Field" class="ada-field-label-input" required></label>' +
					'<label><?php echo esc_js( __( 'Field Name (slug):', 'ada-theme' ) ); ?> <input type="text" name="ada_application_fields[' + fieldIndex + '][name]" value="new_field_' + fieldIndex + '" class="ada-field-name-input" required></label>' +
					'<label><input type="checkbox" name="ada_application_fields[' + fieldIndex + '][required]" value="1"> <?php echo esc_js( __( 'Required', 'ada-theme' ) ); ?></label>' +
					((type === 'select' || type === 'radio') ? '<label><?php echo esc_js( __( 'Options (one per line):', 'ada-theme' ) ); ?> <textarea name="ada_application_fields[' + fieldIndex + '][options]" rows="3"></textarea></label>' : '') +
					'</div>' +
					'<button type="button" class="button ada-toggle-field"><?php echo esc_js( __( 'Edit', 'ada-theme' ) ); ?></button>' +
					'</div>';
				
				$('#ada-application-fields-list').append(fieldHtml);
				fieldIndex++;
			});
			
			// Update label display when changed
			$(document).on('input', '.ada-field-label-input', function() {
				$(this).closest('.ada-form-field').find('.ada-field-label-display').text($(this).val() || 'New Field');
			});
		});
		</script>
		<?php
	}

	/**
	 * Render statuses settings
	 */
	private function render_statuses_settings() {
		$statuses = get_option( 'ada_candidate_statuses', array() );
		
		// Default statuses if none exist
		if ( empty( $statuses ) ) {
			$statuses = array(
				array(
					'name'   => __( 'New', 'ada-theme' ),
					'slug'   => 'new',
					'steps'  => array(),
				),
				array(
					'name'   => __( 'Screen', 'ada-theme' ),
					'slug'   => 'screened',
					'steps'  => array(),
				),
				array(
					'name'   => __( 'Interview', 'ada-theme' ),
					'slug'   => 'interview',
					'steps'  => array(
						array( 'name' => __( 'Interview 1', 'ada-theme' ), 'slug' => 'interview_1' ),
						array( 'name' => __( 'Interview 2', 'ada-theme' ), 'slug' => 'interview_2' ),
						array( 'name' => __( 'Interview 3', 'ada-theme' ), 'slug' => 'interview_3' ),
					),
				),
				array(
					'name'   => __( 'Offer', 'ada-theme' ),
					'slug'   => 'offer',
					'steps'  => array(),
				),
				array(
					'name'   => __( 'Hired', 'ada-theme' ),
					'slug'   => 'hired',
					'steps'  => array(),
				),
				array(
					'name'   => __( 'Rejected', 'ada-theme' ),
					'slug'   => 'rejected',
					'steps'  => array(),
				),
			);
		}
		?>
		<h2><?php esc_html_e( 'Candidate Statuses', 'ada-theme' ); ?></h2>
		<p><?php esc_html_e( 'Configure the statuses and sub-steps that candidates move through in the hiring process. Drag to reorder.', 'ada-theme' ); ?></p>
		
		<div id="ada-statuses-builder" class="ada-statuses-builder">
			<div id="ada-statuses-list" class="ada-statuses-list">
				<?php foreach ( $statuses as $status_index => $status ) : ?>
					<div class="ada-status-item ada-status-card" data-status-index="<?php echo esc_attr( $status_index ); ?>">
						<div class="ada-status-header">
							<span class="ada-status-handle" title="<?php esc_attr_e( 'Drag to reorder', 'ada-theme' ); ?>">☰</span>
							<strong class="ada-status-name-display"><?php echo esc_html( $status['name'] ?? '' ); ?></strong>
							<span class="ada-status-slug-display">(<?php echo esc_html( $status['slug'] ?? '' ); ?>)</span>
							<button type="button" class="button ada-toggle-status"><?php esc_html_e( 'Edit', 'ada-theme' ); ?></button>
							<button type="button" class="button ada-remove-status" data-status-index="<?php echo esc_attr( $status_index ); ?>"><?php esc_html_e( 'Remove', 'ada-theme' ); ?></button>
						</div>
						<div class="ada-status-settings" style="display:none;">
							<label>
								<?php esc_html_e( 'Status Name:', 'ada-theme' ); ?>
								<input type="text" name="ada_candidate_statuses[<?php echo esc_attr( $status_index ); ?>][name]" value="<?php echo esc_attr( $status['name'] ?? '' ); ?>" class="ada-status-name-input" required>
							</label>
							<label>
								<?php esc_html_e( 'Status Slug:', 'ada-theme' ); ?>
								<input type="text" name="ada_candidate_statuses[<?php echo esc_attr( $status_index ); ?>][slug]" value="<?php echo esc_attr( $status['slug'] ?? '' ); ?>" class="ada-status-slug-input" required>
							</label>
							
							<div class="ada-status-steps">
								<h4><?php esc_html_e( 'Sub-steps (optional):', 'ada-theme' ); ?></h4>
								<div class="ada-status-steps-list">
									<?php if ( ! empty( $status['steps'] ) ) : ?>
										<?php foreach ( $status['steps'] as $step_index => $step ) : ?>
											<div class="ada-status-step-item" data-step-index="<?php echo esc_attr( $step_index ); ?>">
												<span class="ada-step-handle">☰</span>
												<input type="text" name="ada_candidate_statuses[<?php echo esc_attr( $status_index ); ?>][steps][<?php echo esc_attr( $step_index ); ?>][name]" value="<?php echo esc_attr( $step['name'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Step Name', 'ada-theme' ); ?>" required>
												<input type="text" name="ada_candidate_statuses[<?php echo esc_attr( $status_index ); ?>][steps][<?php echo esc_attr( $step_index ); ?>][slug]" value="<?php echo esc_attr( $step['slug'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Step Slug', 'ada-theme' ); ?>" required>
												<button type="button" class="button ada-remove-step"><?php esc_html_e( 'Remove', 'ada-theme' ); ?></button>
											</div>
										<?php endforeach; ?>
									<?php endif; ?>
								</div>
								<button type="button" class="button ada-add-step-btn" data-status-index="<?php echo esc_attr( $status_index ); ?>"><?php esc_html_e( 'Add Sub-step', 'ada-theme' ); ?></button>
							</div>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
			
			<div class="ada-add-status-section">
				<h3><?php esc_html_e( 'Add New Status', 'ada-theme' ); ?></h3>
				<input type="text" id="ada-new-status-name" placeholder="<?php esc_attr_e( 'Status Name', 'ada-theme' ); ?>" class="regular-text">
				<input type="text" id="ada-new-status-slug" placeholder="<?php esc_attr_e( 'Status Slug', 'ada-theme' ); ?>" class="regular-text">
				<button type="button" id="ada-add-status" class="button button-primary"><?php esc_html_e( 'Add Status', 'ada-theme' ); ?></button>
			</div>
		</div>
		
		<script type="text/javascript">
		jQuery(document).ready(function($) {
			var statusIndex = <?php echo count( $statuses ); ?>;
			var stepIndexes = {};
			
			// Initialize step indexes for each status
			$('.ada-status-item').each(function() {
				var statusIdx = $(this).data('status-index');
				stepIndexes[statusIdx] = $(this).find('.ada-status-step-item').length;
			});
			
			// Make statuses sortable
			$('#ada-statuses-list').sortable({
				handle: '.ada-status-handle',
				axis: 'y',
				update: function() {
					$('#ada-statuses-list .ada-status-item').each(function(index) {
						$(this).attr('data-status-index', index);
						$(this).find('input, select, textarea').each(function() {
							var name = $(this).attr('name');
							if (name) {
								var newName = name.replace(/\[(\d+)\]/, '[' + index + ']');
								$(this).attr('name', newName);
							}
						});
					});
				}
			});
			
			// Make steps within statuses sortable
			$('.ada-status-steps-list').sortable({
				handle: '.ada-step-handle',
				axis: 'y',
			});
			
			// Toggle status settings
			$(document).on('click', '.ada-toggle-status', function() {
				$(this).closest('.ada-status-item').find('.ada-status-settings').toggle();
				$(this).text($(this).text() === '<?php echo esc_js( __( 'Edit', 'ada-theme' ) ); ?>' ? '<?php echo esc_js( __( 'Hide', 'ada-theme' ) ); ?>' : '<?php echo esc_js( __( 'Edit', 'ada-theme' ) ); ?>');
			});
			
			// Remove status
			$(document).on('click', '.ada-remove-status', function() {
				if (confirm('<?php echo esc_js( __( 'Are you sure you want to remove this status?', 'ada-theme' ) ); ?>')) {
					$(this).closest('.ada-status-item').remove();
				}
			});
			
			// Update label display when changed
			$(document).on('input', '.ada-status-name-input', function() {
				$(this).closest('.ada-status-item').find('.ada-status-name-display').text($(this).val() || 'New Status');
			});
			
			// Update slug display when changed
			$(document).on('input', '.ada-status-slug-input', function() {
				$(this).closest('.ada-status-item').find('.ada-status-slug-display').text('(' + ($(this).val() || '') + ')');
			});
			
			// Remove step
			$(document).on('click', '.ada-remove-step', function() {
				$(this).closest('.ada-status-step-item').remove();
			});
			
			// Add step to status
			$(document).on('click', '.ada-add-step-btn', function() {
				var statusIdx = $(this).data('status-index');
				if (!stepIndexes[statusIdx]) {
					stepIndexes[statusIdx] = 0;
				}
				var stepIdx = stepIndexes[statusIdx]++;
				var stepHtml = '<div class="ada-status-step-item" data-step-index="' + stepIdx + '">' +
					'<span class="ada-step-handle">☰</span>' +
					'<input type="text" name="ada_candidate_statuses[' + statusIdx + '][steps][' + stepIdx + '][name]" value="" placeholder="<?php echo esc_js( __( 'Step Name', 'ada-theme' ) ); ?>" required>' +
					'<input type="text" name="ada_candidate_statuses[' + statusIdx + '][steps][' + stepIdx + '][slug]" value="" placeholder="<?php echo esc_js( __( 'Step Slug', 'ada-theme' ) ); ?>" required>' +
					'<button type="button" class="button ada-remove-step"><?php echo esc_js( __( 'Remove', 'ada-theme' ) ); ?></button>' +
					'</div>';
				$(this).closest('.ada-status-item').find('.ada-status-steps-list').append(stepHtml);
			});
			
			// Add new status
			$('#ada-add-status').on('click', function() {
				var statusName = $('#ada-new-status-name').val();
				var statusSlug = $('#ada-new-status-slug').val() || statusName.toLowerCase().replace(/\s+/g, '_');
				
				if (!statusName) {
					alert('<?php echo esc_js( __( 'Please enter a status name', 'ada-theme' ) ); ?>');
					return;
				}
				
				var statusHtml = '<div class="ada-status-item ada-status-card" data-status-index="' + statusIndex + '">' +
					'<div class="ada-status-header">' +
					'<span class="ada-status-handle" title="<?php echo esc_js( __( 'Drag to reorder', 'ada-theme' ) ); ?>">☰</span>' +
					'<strong class="ada-status-name-display">' + statusName + '</strong>' +
					'<span class="ada-status-slug-display">(' + statusSlug + ')</span>' +
					'<button type="button" class="button ada-toggle-status"><?php echo esc_js( __( 'Edit', 'ada-theme' ) ); ?></button>' +
					'<button type="button" class="button ada-remove-status" data-status-index="' + statusIndex + '"><?php echo esc_js( __( 'Remove', 'ada-theme' ) ); ?></button>' +
					'</div>' +
					'<div class="ada-status-settings" style="display:none;">' +
					'<label><?php echo esc_js( __( 'Status Name:', 'ada-theme' ) ); ?> <input type="text" name="ada_candidate_statuses[' + statusIndex + '][name]" value="' + statusName + '" class="ada-status-name-input" required></label>' +
					'<label><?php echo esc_js( __( 'Status Slug:', 'ada-theme' ) ); ?> <input type="text" name="ada_candidate_statuses[' + statusIndex + '][slug]" value="' + statusSlug + '" class="ada-status-slug-input" required></label>' +
					'<div class="ada-status-steps">' +
					'<h4><?php echo esc_js( __( 'Sub-steps (optional):', 'ada-theme' ) ); ?></h4>' +
					'<div class="ada-status-steps-list"></div>' +
					'<button type="button" class="button ada-add-step-btn" data-status-index="' + statusIndex + '"><?php echo esc_js( __( 'Add Sub-step', 'ada-theme' ) ); ?></button>' +
					'</div>' +
					'</div>' +
					'</div>';
				
				$('#ada-statuses-list').append(statusHtml);
				stepIndexes[statusIndex] = 0;
				statusIndex++;
				$('#ada-new-status-name, #ada-new-status-slug').val('');
			});
			
			// Update status name display when changed
			$(document).on('input', '.ada-status-name-input', function() {
				$(this).closest('.ada-status-item').find('.ada-status-name-display').text($(this).val() || 'New Status');
			});
		});
		</script>
		<?php
	}

	/**
	 * Render embed settings
	 */
	private function render_embed_settings() {
		$whitelist = get_option( 'ada_embed_whitelist', array() );
		$api_key   = get_option( 'ada_api_key', '' );
		$embed_snippet = \AdaTheme\Embeds\Embed::get_embed_snippet();
		?>
		<h2><?php esc_html_e( 'Embed Settings', 'ada-theme' ); ?></h2>
		<table class="form-table">
			<tr>
				<th scope="row">
					<label for="ada_embed_whitelist"><?php esc_html_e( 'Domain Whitelist', 'ada-theme' ); ?></label>
				</th>
				<td>
					<textarea id="ada_embed_whitelist" name="ada_embed_whitelist" rows="5" class="large-text"><?php echo esc_textarea( implode( "\n", $whitelist ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'One domain per line (e.g., example.com)', 'ada-theme' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="ada_api_key"><?php esc_html_e( 'API Key', 'ada-theme' ); ?></label>
				</th>
				<td>
					<input type="text" id="ada_api_key" name="ada_api_key" value="<?php echo esc_attr( $api_key ); ?>" class="regular-text">
					<button type="button" class="button" id="ada-generate-api-key"><?php esc_html_e( 'Generate', 'ada-theme' ); ?></button>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Embed Snippet', 'ada-theme' ); ?></h2>
		<p><?php esc_html_e( 'Copy and paste this code into your website to embed job postings.', 'ada-theme' ); ?></p>
		<textarea readonly rows="10" class="large-text code" style="font-family: monospace;"><?php echo esc_textarea( $embed_snippet ); ?></textarea>

		<h3><?php esc_html_e( 'Usage Options', 'ada-theme' ); ?></h3>
		<div style="margin: 1rem 0;">
			<h4><?php esc_html_e( 'Option 1: Single Job Posting', 'ada-theme' ); ?></h4>
			<p><?php esc_html_e( 'Display a specific job posting by adding this HTML where you want it to appear:', 'ada-theme' ); ?></p>
			<pre style="background: #f5f5f5; padding: 1rem; border-radius: 4px; overflow-x: auto;"><code>&lt;div class="ada-job-embed" data-job-id="123"&gt;&lt;/div&gt;</code></pre>
			<p class="description"><?php esc_html_e( 'Replace "123" with the actual requisition ID.', 'ada-theme' ); ?></p>
		</div>

		<div style="margin: 1rem 0;">
			<h4><?php esc_html_e( 'Option 2: Job List with Search', 'ada-theme' ); ?></h4>
			<p><?php esc_html_e( 'Display a searchable, paginated list of all available jobs by adding this HTML:', 'ada-theme' ); ?></p>
			<pre style="background: #f5f5f5; padding: 1rem; border-radius: 4px; overflow-x: auto;"><code>&lt;div class="ada-job-embed"&gt;&lt;/div&gt;</code></pre>
			<p class="description"><?php esc_html_e( 'No data-job-id attribute needed. This will show a search interface and paginated list of all approved jobs.', 'ada-theme' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Render appearance settings (Retro / Basic)
	 */
	private function render_appearance_settings() {
		$ui_theme  = Appearance::get_ui_theme();
		$primary   = Appearance::get_primary_color();
		$font      = get_option( 'ada_retro_font', 'pixel' );
		$scanlines = get_option( 'ada_retro_scanlines', true );
		$favicon   = get_option( 'ada_favicon', '' );
		?>
		<h2><?php esc_html_e( 'Appearance', 'ada-theme' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Choose the look of Ada across the whole site, including the ATS.', 'ada-theme' ); ?></p>
		<table class="form-table">
			<tr>
				<th scope="row">
					<label for="ada_ui_theme"><?php esc_html_e( 'Theme', 'ada-theme' ); ?></label>
				</th>
				<td>
					<select id="ada_ui_theme" name="ada_ui_theme">
						<option value="basic" <?php selected( $ui_theme, 'basic' ); ?>><?php esc_html_e( 'Basic', 'ada-theme' ); ?></option>
						<option value="retro" <?php selected( $ui_theme, 'retro' ); ?>><?php esc_html_e( 'Retro', 'ada-theme' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'Retro includes Game Mode. Basic is a clean black and white look for professional use.', 'ada-theme' ); ?></p>
				</td>
			</tr>
		</table>

		<div id="ada-appearance-retro-fields" <?php echo 'basic' === $ui_theme ? 'hidden' : ''; ?>>
			<h2><?php esc_html_e( 'Retro Options', 'ada-theme' ); ?></h2>
			<table class="form-table">
				<tr>
					<th scope="row">
						<label for="ada_retro_font"><?php esc_html_e( 'Retro Font', 'ada-theme' ); ?></label>
					</th>
					<td>
						<select id="ada_retro_font" name="ada_retro_font">
							<option value="pixel" <?php selected( $font, 'pixel' ); ?>><?php esc_html_e( 'Pixel', 'ada-theme' ); ?></option>
							<option value="mono" <?php selected( $font, 'mono' ); ?>><?php esc_html_e( 'Monospace', 'ada-theme' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="ada_retro_scanlines"><?php esc_html_e( 'Enable Scanlines', 'ada-theme' ); ?></label>
					</th>
					<td>
						<input type="checkbox" id="ada_retro_scanlines" name="ada_retro_scanlines" value="1" <?php checked( (bool) $scanlines ); ?>>
					</td>
				</tr>
			</table>
		</div>

		<div id="ada-appearance-basic-fields" <?php echo 'retro' === $ui_theme ? 'hidden' : ''; ?>>
			<h2><?php esc_html_e( 'Basic Options', 'ada-theme' ); ?></h2>
			<table class="form-table">
				<tr>
					<th scope="row">
						<label for="ada_basic_primary"><?php esc_html_e( 'Primary Color', 'ada-theme' ); ?></label>
					</th>
					<td>
						<input type="color" id="ada_basic_primary_picker" value="<?php echo esc_attr( $primary ); ?>" aria-label="<?php esc_attr_e( 'Primary color picker', 'ada-theme' ); ?>">
						<input type="text" id="ada_basic_primary" name="ada_basic_primary" value="<?php echo esc_attr( $primary ); ?>" class="regular-text" pattern="^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$" maxlength="7" autocomplete="off">
						<p class="description"><?php esc_html_e( 'Brand color used for text, borders, and buttons. Background stays white.', 'ada-theme' ); ?></p>
					</td>
				</tr>
			</table>
		</div>

		<h2><?php esc_html_e( 'Favicon', 'ada-theme' ); ?></h2>
		<table class="form-table">
			<tr>
				<th scope="row">
					<label for="ada_favicon"><?php esc_html_e( 'Favicon', 'ada-theme' ); ?></label>
				</th>
				<td>
					<div class="ada-media-upload-wrapper">
						<input type="hidden" id="ada_favicon" name="ada_favicon" value="<?php echo esc_url( $favicon ); ?>" class="regular-text">
						<div id="ada-favicon-preview" class="ada-media-preview" style="<?php echo $favicon ? '' : 'display: none;'; ?>">
							<img src="<?php echo esc_url( $favicon ); ?>" alt="<?php esc_attr_e( 'Favicon preview', 'ada-theme' ); ?>" style="max-width: 32px; max-height: 32px; display: block; margin-bottom: 10px;">
							<button type="button" class="button ada-remove-media" data-target="ada_favicon"><?php esc_html_e( 'Remove', 'ada-theme' ); ?></button>
						</div>
						<button type="button" class="button" id="ada-upload-favicon"><?php esc_html_e( 'Select Favicon', 'ada-theme' ); ?></button>
						<p class="description"><?php esc_html_e( 'Allowed file types: ICO, PNG (recommended: 32x32 pixels or 16x16 pixels)', 'ada-theme' ); ?></p>
					</div>
				</td>
			</tr>
		</table>
		<script type="text/javascript">
		jQuery(document).ready(function($) {
			var $theme = $('#ada_ui_theme');
			var $retro = $('#ada-appearance-retro-fields');
			var $basic = $('#ada-appearance-basic-fields');
			var $picker = $('#ada_basic_primary_picker');
			var $hex = $('#ada_basic_primary');

			function syncAppearanceFields() {
				var isBasic = $theme.val() === 'basic';
				$retro.prop('hidden', isBasic);
				$basic.prop('hidden', !isBasic);
				// Disable fields in the hidden section so options.php does not receive them.
				$retro.find('input, select, textarea').prop('disabled', isBasic);
				$basic.find('input, select, textarea').prop('disabled', !isBasic);
			}

			$theme.on('change', syncAppearanceFields);
			syncAppearanceFields();

			$picker.on('input change', function() {
				$hex.val($(this).val());
			});
			$hex.on('input change', function() {
				var val = $(this).val();
				if (/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/.test(val)) {
					$picker.val(val.length === 4
						? '#' + val[1] + val[1] + val[2] + val[2] + val[3] + val[3]
						: val);
				}
			});
		});
		</script>
		<?php
	}

	/**
	 * Render general settings
	 */
	private function render_general_settings() {
		$timezone = get_option( 'ada_timezone', get_option( 'timezone_string' ) );
		$logo     = get_option( 'ada_logo', '' );
		
		// Get timezone choices
		$timezones = timezone_identifiers_list();
		?>
		<h2><?php esc_html_e( 'General ATS Settings', 'ada-theme' ); ?></h2>
		<table class="form-table">
			<tr>
				<th scope="row">
					<label for="ada_timezone"><?php esc_html_e( 'Timezone', 'ada-theme' ); ?></label>
				</th>
				<td>
					<select id="ada_timezone" name="ada_timezone" class="regular-text">
						<?php
						// Group timezones by continent
						$grouped = array();
						foreach ( $timezones as $tz ) {
							if ( strpos( $tz, '/' ) !== false ) {
								list( $continent, $city ) = explode( '/', $tz, 2 );
								if ( ! isset( $grouped[ $continent ] ) ) {
									$grouped[ $continent ] = array();
								}
								$grouped[ $continent ][] = $tz;
							} else {
								if ( ! isset( $grouped['Other'] ) ) {
									$grouped['Other'] = array();
								}
								$grouped['Other'][] = $tz;
							}
						}
						
						// Sort continents
						ksort( $grouped );
						
						// Output grouped options
						foreach ( $grouped as $continent => $cities ) {
							sort( $cities );
							?>
							<optgroup label="<?php echo esc_attr( $continent ); ?>">
								<?php foreach ( $cities as $tz ) : ?>
									<option value="<?php echo esc_attr( $tz ); ?>" <?php selected( $timezone, $tz ); ?>>
										<?php echo esc_html( str_replace( '_', ' ', $tz ) ); ?>
									</option>
								<?php endforeach; ?>
							</optgroup>
							<?php
						}
						?>
					</select>
					<p class="description"><?php esc_html_e( 'Select the timezone for ATS operations and timestamps.', 'ada-theme' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="ada_logo"><?php esc_html_e( 'Logo', 'ada-theme' ); ?></label>
				</th>
				<td>
					<div class="ada-media-upload-wrapper">
						<input type="hidden" id="ada_logo" name="ada_logo" value="<?php echo esc_url( $logo ); ?>" class="regular-text">
						<div id="ada-logo-preview" class="ada-media-preview" style="<?php echo $logo ? '' : 'display: none;'; ?>">
							<img src="<?php echo esc_url( $logo ); ?>" alt="<?php esc_attr_e( 'Logo preview', 'ada-theme' ); ?>" style="max-width: 200px; max-height: 100px; display: block; margin-bottom: 10px;">
							<button type="button" class="button ada-remove-media" data-target="ada_logo"><?php esc_html_e( 'Remove', 'ada-theme' ); ?></button>
						</div>
						<button type="button" class="button" id="ada-upload-logo"><?php esc_html_e( 'Select Logo', 'ada-theme' ); ?></button>
						<p class="description"><?php esc_html_e( 'Allowed file types: PNG, JPG, JPEG, SVG, GIF (recommended: PNG or SVG for best quality)', 'ada-theme' ); ?></p>
					</div>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Cloudflare Turnstile Settings', 'ada-theme' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Configure Cloudflare Turnstile to protect the public application form from spam and bots.', 'ada-theme' ); ?></p>
		<table class="form-table">
			<tr>
				<th scope="row">
					<label for="ada_turnstile_site_key"><?php esc_html_e( 'Site Key', 'ada-theme' ); ?></label>
				</th>
				<td>
					<input type="text" id="ada_turnstile_site_key" name="ada_turnstile_site_key" value="<?php echo esc_attr( get_option( 'ada_turnstile_site_key', '' ) ); ?>" class="regular-text">
					<p class="description"><?php esc_html_e( 'Your Cloudflare Turnstile site key. Get it from your Cloudflare dashboard.', 'ada-theme' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row">
					<label for="ada_turnstile_secret_key"><?php esc_html_e( 'Secret Key', 'ada-theme' ); ?></label>
				</th>
				<td>
					<input type="text" id="ada_turnstile_secret_key" name="ada_turnstile_secret_key" value="<?php echo esc_attr( get_option( 'ada_turnstile_secret_key', '' ) ); ?>" class="regular-text">
					<p class="description"><?php esc_html_e( 'Your Cloudflare Turnstile secret key. Keep this secure and never share it publicly.', 'ada-theme' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Sanitize email templates
	 *
	 * @param array $templates Email templates
	 * @return array Sanitized templates
	 */
	public function sanitize_email_templates( $templates ) {
		if ( ! is_array( $templates ) ) {
			return array();
		}

		$sanitized = array();
		$defaults = \AdaTheme\Utils\EmailTemplates::get_default_templates();

		foreach ( $templates as $key => $template ) {
			if ( ! isset( $defaults[ $key ] ) ) {
				continue; // Skip unknown template keys
			}

			$type = in_array( $template['type'] ?? 'text', array( 'text', 'html' ), true ) ? $template['type'] : $defaults[ $key ]['type'];
			
			// Sanitize body based on type
			$body = $template['body'] ?? $defaults[ $key ]['body'] ?? '';
			if ( 'html' === $type ) {
				$body = wp_kses_post( $body );
			} else {
				// For text emails, preserve newlines but strip HTML
				$body = sanitize_textarea_field( wp_strip_all_tags( $body ) );
			}

			$sanitized[ $key ] = array(
				'subject' => sanitize_text_field( $template['subject'] ?? $defaults[ $key ]['subject'] ?? '' ),
				'body'    => $body,
				'type'    => $type,
			);
		}

		return $sanitized;
	}

	/**
	 * Render email templates settings
	 */
	private function render_email_templates_settings() {
		$templates = get_option( 'ada_email_templates', array() );
		$defaults = \AdaTheme\Utils\EmailTemplates::get_default_templates();

		// Merge with defaults to show all templates
		$all_templates = array();
		foreach ( $defaults as $key => $default ) {
			$all_templates[ $key ] = array(
				'subject' => $templates[ $key ]['subject'] ?? $default['subject'],
				'body'    => $templates[ $key ]['body'] ?? $default['body'],
				'type'    => $templates[ $key ]['type'] ?? $default['type'],
			);
		}

		// Template descriptions
		$descriptions = array(
			'requisition_assigned' => __( 'Sent to recruiters when a requisition is assigned to them.', 'ada-theme' ),
			'requisition_submitted' => __( 'Sent to approvers when a new requisition is submitted for approval.', 'ada-theme' ),
			'incomplete_application' => __( 'Sent to candidates when they have an incomplete application.', 'ada-theme' ),
			'rejection_email' => __( 'Sent to candidates when they are rejected due to knockout questions.', 'ada-theme' ),
			'points_spending' => __( 'Sent to administrators when a recruiter spends points.', 'ada-theme' ),
		);

		// Available placeholders for each template
		$placeholders = array(
			'requisition_assigned' => array( 'requisition_title' ),
			'requisition_submitted' => array( 'requisition_title' ),
			'incomplete_application' => array( 'site_domain', 'application_url' ),
			'rejection_email' => array( 'candidate_name', 'requisition_title' ),
			'points_spending' => array( 'user_name', 'points_spent', 'remaining_points', 'message' ),
		);

		$template_labels = array(
			'requisition_assigned' => __( 'Requisition Assigned to Recruiter', 'ada-theme' ),
			'requisition_submitted' => __( 'New Requisition Submitted', 'ada-theme' ),
			'incomplete_application' => __( 'Incomplete Application Alert', 'ada-theme' ),
			'rejection_email' => __( 'Rejection Email', 'ada-theme' ),
			'points_spending' => __( 'Points Spending Request', 'ada-theme' ),
		);
		?>
		<h2><?php esc_html_e( 'Email Templates', 'ada-theme' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Customize the email templates used by the ATS. Use placeholders like {requisition_title}, {candidate_name}, etc. to insert dynamic content.', 'ada-theme' ); ?></p>

		<?php foreach ( $all_templates as $key => $template ) : ?>
			<div class="ada-email-template-section" style="margin-bottom: 2rem; padding: 1.5rem; background: #f9f9f9; border: 1px solid #ddd;">
				<h3><?php echo esc_html( $template_labels[ $key ] ?? $key ); ?></h3>
				<p class="description"><?php echo esc_html( $descriptions[ $key ] ?? '' ); ?></p>

				<?php if ( ! empty( $placeholders[ $key ] ) ) : ?>
					<p><strong><?php esc_html_e( 'Available placeholders:', 'ada-theme' ); ?></strong> 
						<?php
						$placeholder_list = array();
						foreach ( $placeholders[ $key ] as $placeholder ) {
							$placeholder_list[] = '<code>{' . esc_html( $placeholder ) . '}</code>';
						}
						echo implode( ', ', $placeholder_list ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						?>
					</p>
				<?php endif; ?>

				<table class="form-table">
					<tr>
						<th scope="row">
							<label for="ada_email_templates_<?php echo esc_attr( $key ); ?>_subject">
								<?php esc_html_e( 'Subject', 'ada-theme' ); ?>
							</label>
						</th>
						<td>
							<input 
								type="text" 
								id="ada_email_templates_<?php echo esc_attr( $key ); ?>_subject" 
								name="ada_email_templates[<?php echo esc_attr( $key ); ?>][subject]" 
								value="<?php echo esc_attr( $template['subject'] ); ?>" 
								class="regular-text"
							>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="ada_email_templates_<?php echo esc_attr( $key ); ?>_type">
								<?php esc_html_e( 'Email Type', 'ada-theme' ); ?>
							</label>
						</th>
						<td>
							<select 
								id="ada_email_templates_<?php echo esc_attr( $key ); ?>_type" 
								name="ada_email_templates[<?php echo esc_attr( $key ); ?>][type]"
							>
								<option value="text" <?php selected( $template['type'], 'text' ); ?>><?php esc_html_e( 'Plain Text', 'ada-theme' ); ?></option>
								<option value="html" <?php selected( $template['type'], 'html' ); ?>><?php esc_html_e( 'HTML', 'ada-theme' ); ?></option>
							</select>
							<p class="description"><?php esc_html_e( 'Select whether this email should be sent as plain text or HTML. Note: Changing this will require saving and reloading the page.', 'ada-theme' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="ada_email_templates_<?php echo esc_attr( $key ); ?>_body">
								<?php esc_html_e( 'Body', 'ada-theme' ); ?>
							</label>
						</th>
						<td>
							<?php if ( 'html' === $template['type'] ) : ?>
								<?php
								wp_editor(
									$template['body'],
									'ada_email_templates_' . $key . '_body',
									array(
										'textarea_name' => 'ada_email_templates[' . esc_attr( $key ) . '][body]',
										'textarea_rows' => 10,
										'media_buttons' => false,
										'tinymce'       => array(
											'toolbar1' => 'bold,italic,underline,link,bullist,numlist',
											'toolbar2' => '',
										),
									)
								);
								?>
							<?php else : ?>
								<textarea 
									id="ada_email_templates_<?php echo esc_attr( $key ); ?>_body" 
									name="ada_email_templates[<?php echo esc_attr( $key ); ?>][body]" 
									rows="10" 
									class="large-text"
								><?php echo esc_textarea( $template['body'] ); ?></textarea>
							<?php endif; ?>
						</td>
					</tr>
				</table>
			</div>
		<?php endforeach; ?>

		<?php
	}
}


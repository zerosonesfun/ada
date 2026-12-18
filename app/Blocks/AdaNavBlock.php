<?php
/**
 * Ada Theme - Ada Nav Block
 *
 * @package AdaTheme\Blocks
 * @author Billy Wilcosky
 * @since 1.0.0
 */

namespace AdaTheme\Blocks;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ada Nav Gutenberg Block
 */
class AdaNavBlock {

	/**
	 * Initialize block
	 */
	public static function init() {
		// Register editor script first (priority 10)
		add_action( 'init', array( __CLASS__, 'register_editor_script' ), 10 );
		
		// Register block on init hook (priority 20, after script registration)
		add_action( 'init', array( __CLASS__, 'register_block' ), 20 );
	}
	
	/**
	 * Register editor script
	 */
	public static function register_editor_script() {
		$editor_script = ADA_THEME_PATH . '/app/Blocks/editor.js';
		if ( file_exists( $editor_script ) ) {
			wp_register_script(
				'ada-theme-ada-nav-editor',
				ADA_THEME_URL . '/app/Blocks/editor.js',
				array( 'wp-blocks', 'wp-element', 'wp-editor', 'wp-components' ),
				filemtime( $editor_script ),
				true
			);
		}
	}

	/**
	 * Register the block
	 */
	public static function register_block() {
		// Check if register_block_type exists
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		$block_json_path = ADA_THEME_PATH . '/app/Blocks/block.json';
		$block_dir = dirname( $block_json_path );
		
		// Try to register from block.json first (WordPress 5.8+)
		if ( file_exists( $block_json_path ) && function_exists( 'register_block_type_from_metadata' ) ) {
			$result = register_block_type_from_metadata(
				$block_dir,
				array(
					'render_callback' => array( __CLASS__, 'render_block' ),
					'editor_script'   => 'ada-theme-ada-nav-editor',
				)
			);
			
			// Debug: Log registration
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'Ada Nav Block registered: ' . ( $result ? 'Success' : 'Failed' ) );
			}
		} else {
			// Fallback to manual registration with all required properties
			$result = register_block_type(
				'ada-theme/ada-nav',
				array(
					'api_version'     => 2,
					'title'           => __( 'Ada Nav', 'ada-theme' ),
					'category'        => 'widgets',
					'icon'            => 'menu',
					'description'     => __( 'Display ATS navigation menu with links to Dashboard, Candidates, Requisitions, and other ATS pages.', 'ada-theme' ),
					'keywords'        => array( 'navigation', 'menu', 'ats', 'ada' ),
					'textdomain'      => 'ada-theme',
					'render_callback' => array( __CLASS__, 'render_block' ),
					'attributes'      => array(
						'title' => array(
							'type'    => 'string',
							'default' => __( 'ATS Navigation', 'ada-theme' ),
						),
					),
					'supports'        => array(
						'html'     => false,
						'align'    => false,
						'inserter' => true,
					),
					'editor_script'   => null,
					'editor_style'    => false,
					'style'           => false,
				)
			);
		}
	}

	/**
	 * Render the block
	 *
	 * @param array $attributes Block attributes
	 * @return string Block HTML
	 */
	public static function render_block( $attributes ) {
		$title = ! empty( $attributes['title'] ) ? $attributes['title'] : __( 'ATS Navigation', 'ada-theme' );

		ob_start();
		?>
		<div class="ada-nav-block">
			<?php if ( $title ) : ?>
				<h2 class="ada-nav-block-title"><?php echo esc_html( $title ); ?></h2>
			<?php endif; ?>
			<ul class="ada-nav-block-list">
				<?php if ( is_user_logged_in() ) : ?>
					<!-- Main ATS Pages - Available to all logged-in users with ATS access -->
					<?php if ( current_user_can( 'read_ada_candidates' ) || current_user_can( 'manage_options' ) ) : ?>
						<li><a href="<?php echo esc_url( home_url( '/ats/dashboard' ) ); ?>"><?php esc_html_e( 'Dashboard', 'ada-theme' ); ?></a></li>
						<li><a href="<?php echo esc_url( home_url( '/ats/candidates' ) ); ?>"><?php esc_html_e( 'Candidates', 'ada-theme' ); ?></a></li>
						<li><a href="<?php echo esc_url( home_url( '/ats/requisitions' ) ); ?>"><?php esc_html_e( 'Requisitions', 'ada-theme' ); ?></a></li>
					<?php endif; ?>
					
					<?php
					// Show recruiter's requisitions if they are a recruiter or admin
					$user = wp_get_current_user();
					$is_recruiter = in_array( 'ada_recruiter', $user->roles, true );
					$is_admin = current_user_can( 'manage_options' );
					
					if ( $is_recruiter || $is_admin ) {
						$recruiter_id = get_current_user_id();
						$requisitions = get_posts( array(
							'post_type'      => 'ada_requisition',
							'posts_per_page' => 10,
							'post_status'    => 'publish',
							'meta_query'     => array(
								array(
									'key'   => 'ada_assigned_recruiter',
									'value' => $recruiter_id,
								),
								array(
									'key'   => 'ada_requisition_status',
									'value' => 'approved',
								),
							),
						) );

						if ( ! empty( $requisitions ) ) {
							?>
							<li class="ada-nav-submenu">
								<strong><?php esc_html_e( 'My Requisitions', 'ada-theme' ); ?></strong>
								<ul>
									<?php foreach ( $requisitions as $requisition ) : ?>
										<li><a href="<?php echo esc_url( home_url( '/ats/requisition?id=' . $requisition->ID ) ); ?>"><?php echo esc_html( $requisition->post_title ); ?></a></li>
									<?php endforeach; ?>
								</ul>
							</li>
							<?php
						}
					}
					?>
					
					<!-- Action Items -->
					<?php if ( current_user_can( 'submit_requisition' ) || current_user_can( 'manage_options' ) ) : ?>
						<li><a href="<?php echo esc_url( home_url( '/ats/submit-requisition' ) ); ?>"><?php esc_html_e( 'Submit Requisition', 'ada-theme' ); ?></a></li>
					<?php endif; ?>
					
					<!-- Gamification - Show for recruiters and admins -->
					<?php if ( $is_recruiter || $is_admin ) : ?>
						<li><a href="<?php echo esc_url( home_url( '/ats/points' ) ); ?>"><?php esc_html_e( 'My Points', 'ada-theme' ); ?></a></li>
					<?php endif; ?>
					
					<!-- Admin Links -->
					<?php if ( current_user_can( 'manage_options' ) ) : ?>
						<li><a href="<?php echo esc_url( admin_url( 'themes.php?page=ada-theme-settings' ) ); ?>"><?php esc_html_e( 'Theme Settings', 'ada-theme' ); ?></a></li>
						<li><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=ada_candidate' ) ); ?>"><?php esc_html_e( 'Candidates (Admin)', 'ada-theme' ); ?></a></li>
						<li><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=ada_requisition' ) ); ?>"><?php esc_html_e( 'Requisitions (Admin)', 'ada-theme' ); ?></a></li>
					<?php endif; ?>
				<?php else : ?>
					<li><a href="<?php echo esc_url( wp_login_url() ); ?>"><?php esc_html_e( 'Login', 'ada-theme' ); ?></a></li>
				<?php endif; ?>
			</ul>
		</div>
		<?php
		return ob_get_clean();
	}
}


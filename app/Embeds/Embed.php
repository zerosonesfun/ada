<?php
/**
 * Ada Theme - Embed System
 *
 * @package AdaTheme\Embeds
 * @author Billy Wilcosky
 * @since 1.0.0
 */

namespace AdaTheme\Embeds;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Embed system for job postings
 */
class Embed {

	/**
	 * Initialize embed system
	 */
	public static function init() {
		$instance = new self();
		$instance->setup_hooks();
	}

	/**
	 * Setup hooks
	 */
	private function setup_hooks() {
		add_action( 'wp_footer', array( $this, 'output_embed_script' ) );
	}

	/**
	 * Output embed script snippet
	 */
	public function output_embed_script() {
		// Only output on settings page for admin to copy
		if ( ! is_admin() || ! current_user_can( 'manage_ada_settings' ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( 'appearance_page_ada-theme-settings' !== $screen->id ) {
			return;
		}

		$api_url = rest_url( 'ada/v1/' );
		$api_key = get_option( 'ada_api_key', '' );
		
		// Ensure absolute URL with protocol
		$embed_js_url = ADA_THEME_URL . '/public/js/embed.js';
		if ( empty( $embed_js_url ) ) {
			$embed_js_url = get_template_directory_uri() . '/public/js/embed.js';
		}
		$embed_js_url = esc_url( $embed_js_url );
		// If esc_url removed the protocol (protocol-relative URL), add it back
		if ( strpos( $embed_js_url, '//' ) === 0 ) {
			$embed_js_url = ( is_ssl() ? 'https:' : 'http:' ) . $embed_js_url;
		}
		// Ensure URL starts with http:// or https://
		if ( ! preg_match( '/^https?:\/\//', $embed_js_url ) ) {
			$protocol = is_ssl() ? 'https://' : 'http://';
			$embed_js_url = $protocol . ltrim( $embed_js_url, '/' );
		}
		
		?>
		<script type="text/javascript">
		(function() {
			var adaEmbed = document.createElement('script');
			adaEmbed.type = 'text/javascript';
			adaEmbed.async = true;
			adaEmbed.src = '<?php echo $embed_js_url; ?>';
			adaEmbed.setAttribute('data-api-url', '<?php echo esc_url( $api_url ); ?>');
			adaEmbed.setAttribute('data-api-key', '<?php echo esc_attr( $api_key ); ?>');
			var s = document.getElementsByTagName('script')[0];
			s.parentNode.insertBefore(adaEmbed, s);
		})();
		</script>
		<?php
	}

	/**
	 * Generate embed snippet
	 *
	 * @return string Embed snippet HTML
	 */
	public static function get_embed_snippet() {
		$api_url = rest_url( 'ada/v1/' );
		$api_key = get_option( 'ada_api_key', '' );
		
		// Ensure absolute URL with protocol
		$embed_js_url = ADA_THEME_URL . '/public/js/embed.js';
		if ( empty( $embed_js_url ) ) {
			$embed_js_url = get_template_directory_uri() . '/public/js/embed.js';
		}
		$embed_js_url = esc_url( $embed_js_url );
		// If esc_url removed the protocol (protocol-relative URL), add it back
		if ( strpos( $embed_js_url, '//' ) === 0 ) {
			$embed_js_url = ( is_ssl() ? 'https:' : 'http:' ) . $embed_js_url;
		}
		// Ensure URL starts with http:// or https://
		if ( ! preg_match( '/^https?:\/\//', $embed_js_url ) ) {
			$protocol = is_ssl() ? 'https://' : 'http://';
			$embed_js_url = $protocol . ltrim( $embed_js_url, '/' );
		}
		
		ob_start();
		?>
		<script type="text/javascript">
		(function() {
			var adaEmbed = document.createElement('script');
			adaEmbed.type = 'text/javascript';
			adaEmbed.async = true;
			adaEmbed.src = '<?php echo $embed_js_url; ?>';
			adaEmbed.setAttribute('data-api-url', '<?php echo esc_url( $api_url ); ?>');
			adaEmbed.setAttribute('data-api-key', '<?php echo esc_attr( $api_key ); ?>');
			var s = document.getElementsByTagName('script')[0];
			s.parentNode.insertBefore(adaEmbed, s);
		})();
		</script>
		<?php
		return ob_get_clean();
	}
}


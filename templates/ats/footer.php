<?php
/**
 * Ada Theme - ATS Footer Template
 *
 * @package AdaTheme
 * @author Billy Wilcosky
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<footer id="ada-ats-footer" class="ada-ats-footer" role="contentinfo">
	<p>&copy; <?php echo esc_html( date( 'Y' ) ); ?> <?php echo esc_html( get_bloginfo( 'name' ) ); ?>. <?php esc_html_e( 'All rights reserved.', 'ada-theme' ); ?></p>
</footer>


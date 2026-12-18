<?php
/**
 * Ada Theme - Footer Template
 *
 * @package AdaTheme
 * @author Billy Wilcosky
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Check if we're on an ATS page
$ats_page = get_query_var( 'ada_ats_page' );
$is_ats_page = ! empty( $ats_page );

// Load ATS footer for ATS pages (both logged in and public)
if ( $is_ats_page ) {
	get_template_part( 'templates/ats/footer' );
} else {
	// Standard WordPress footer - use same format as ATS footer
	?>
	<footer id="site-footer" class="site-footer">
		<div class="site-info">
			<p>&copy; <?php echo esc_html( date( 'Y' ) ); ?> <?php echo esc_html( get_bloginfo( 'name' ) ); ?>. <?php esc_html_e( 'All rights reserved.', 'ada-theme' ); ?></p>
		</div>
	</footer>
	<?php
}
?>

</div><!-- #page -->
<?php wp_footer(); ?>
</body>
</html>


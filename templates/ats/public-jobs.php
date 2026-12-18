<?php
/**
 * Ada Theme - Public Jobs Base Template (No Login Required)
 *
 * @package AdaTheme
 * @author Billy Wilcosky
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>

<div id="ada-ats-container" class="ada-ats-container">
	<?php get_template_part( 'templates/ats/header-public' ); ?>
	
	<div class="ada-ats-main">
		<main id="ada-ats-content" class="ada-ats-content" role="main" style="width: 100%;">
			<?php
			$ats_page = get_query_var( 'ada_ats_page' );
			$ats_id   = get_query_var( 'ada_ats_id' );
			
			// If ID is in query var but not in $_GET, add it for template compatibility
			if ( $ats_id && ! isset( $_GET['id'] ) ) {
				$_GET['id'] = $ats_id;
			}
			
			switch ( $ats_page ) {
				case 'jobs':
					get_template_part( 'templates/ats/jobs' );
					break;
				case 'job':
					get_template_part( 'templates/ats/job' );
					break;
				default:
					get_template_part( 'templates/ats/jobs' );
					break;
			}
			?>
		</main>
	</div>
</div>

<?php get_footer(); ?>


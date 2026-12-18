<?php
/**
 * Ada Theme - ATS Base Template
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
	<?php get_template_part( 'templates/ats/header' ); ?>
	
	<div class="ada-ats-main">
		<?php get_template_part( 'templates/ats/sidebar' ); ?>
		
		<main id="ada-ats-content" class="ada-ats-content" role="main">
			<?php
			$ats_page = get_query_var( 'ada_ats_page' );
			$ats_id   = get_query_var( 'ada_ats_id' );
			
			// If ID is in query var but not in $_GET, add it for template compatibility
			if ( $ats_id && ! isset( $_GET['id'] ) ) {
				$_GET['id'] = $ats_id;
			}
			
			switch ( $ats_page ) {
				case 'dashboard':
					get_template_part( 'templates/ats/dashboard' );
					break;
				case 'candidates':
					get_template_part( 'templates/ats/candidates' );
					break;
				case 'candidate':
					get_template_part( 'templates/ats/candidate' );
					break;
				case 'requisitions':
					get_template_part( 'templates/ats/requisitions' );
					break;
				case 'requisition':
					get_template_part( 'templates/ats/requisition' );
					break;
				case 'points':
					get_template_part( 'templates/ats/points' );
					break;
				case 'submit-requisition':
					get_template_part( 'templates/ats/submit-requisition' );
					break;
				case 'jobs':
					get_template_part( 'templates/ats/jobs' );
					break;
				case 'job':
					get_template_part( 'templates/ats/job' );
					break;
				default:
					get_template_part( 'templates/ats/dashboard' );
					break;
			}
			?>
		</main>
	</div>
</div>

<?php get_footer(); ?>


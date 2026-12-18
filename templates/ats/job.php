<?php
/**
 * Ada Theme - Public Job Detail Template
 *
 * @package AdaTheme
 * @author Billy Wilcosky
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Get job ID from query var or GET parameter
$job_id = get_query_var( 'ada_ats_id' );
if ( ! $job_id && isset( $_GET['id'] ) ) {
	$job_id = absint( $_GET['id'] );
}

if ( ! $job_id ) {
	?>
	<div class="ada-ats-error">
		<p><?php esc_html_e( 'Invalid job ID', 'ada-theme' ); ?></p>
		<p><a href="<?php echo esc_url( home_url( '/ats/jobs' ) ); ?>"><?php esc_html_e( '← Back to Jobs', 'ada-theme' ); ?></a></p>
	</div>
	<?php
	return;
}
?>
<div class="ada-ats-job-detail-public" data-job-id="<?php echo esc_attr( $job_id ); ?>">
	<div class="ada-ats-job-header">
		<h1 class="ada-ats-page-title" id="ada-job-title"><?php esc_html_e( 'Loading...', 'ada-theme' ); ?></h1>
		<p><a href="<?php echo esc_url( home_url( '/ats/jobs' ) ); ?>"><?php esc_html_e( '← Back to Jobs', 'ada-theme' ); ?></a></p>
	</div>
	
	<div class="ada-ats-job-content" id="ada-job-content">
		<p><?php esc_html_e( 'Loading job details...', 'ada-theme' ); ?></p>
	</div>
	
	<div class="ada-ats-job-apply" id="ada-job-apply-section" style="display: none;">
		<h2><?php esc_html_e( 'Apply for this Position', 'ada-theme' ); ?></h2>
		<form id="ada-job-apply-form" class="ada-ats-form">
			<div id="ada-application-fields"></div>
			<button type="submit" class="ada-ats-button"><?php esc_html_e( 'Submit Application', 'ada-theme' ); ?></button>
		</form>
	</div>
</div>


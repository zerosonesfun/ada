<?php
/**
 * Ada Theme - ATS Menu Widget
 *
 * @package AdaTheme\Widgets
 * @author Billy Wilcosky
 * @since 1.0.0
 */

namespace AdaTheme\Widgets;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ATS Navigation Menu Widget
 */
class ATSMenuWidget extends \WP_Widget {

	/**
	 * Constructor
	 */
	public function __construct() {
		parent::__construct(
			'ada_ats_menu',
			__( 'ATS Navigation', 'ada-theme' ),
			array(
				'description' => __( 'Displays navigation links to ATS sections', 'ada-theme' ),
			)
		);
	}

	/**
	 * Output widget
	 *
	 * @param array $args     Widget arguments
	 * @param array $instance Widget instance
	 */
	public function widget( $args, $instance ) {
		$title = ! empty( $instance['title'] ) ? $instance['title'] : __( 'ATS Navigation', 'ada-theme' );

		echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		if ( $title ) {
			echo $args['before_title'] . esc_html( $title ) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		?>
		<ul class="ada-ats-menu-widget">
			<?php if ( is_user_logged_in() ) : ?>
				<?php if ( ! current_user_can( 'manage_options' ) ) : ?>
					<li><a href="<?php echo esc_url( home_url( '/ats/dashboard' ) ); ?>"><?php esc_html_e( 'Dashboard', 'ada-theme' ); ?></a></li>
					<li><a href="<?php echo esc_url( home_url( '/ats/candidates' ) ); ?>"><?php esc_html_e( 'Candidates', 'ada-theme' ); ?></a></li>
					<li><a href="<?php echo esc_url( home_url( '/ats/requisitions' ) ); ?>"><?php esc_html_e( 'Requisitions', 'ada-theme' ); ?></a></li>
					<?php if ( current_user_can( 'submit_requisition' ) ) : ?>
						<li><a href="<?php echo esc_url( home_url( '/ats/submit-requisition' ) ); ?>"><?php esc_html_e( 'Submit Requisition', 'ada-theme' ); ?></a></li>
					<?php endif; ?>
					<?php if ( in_array( 'ada_recruiter', wp_get_current_user()->roles, true ) ) : ?>
						<li><a href="<?php echo esc_url( home_url( '/ats/points' ) ); ?>"><?php esc_html_e( 'My Points', 'ada-theme' ); ?></a></li>
					<?php endif; ?>
				<?php else : ?>
					<li><a href="<?php echo esc_url( admin_url( 'themes.php?page=ada-theme-settings' ) ); ?>"><?php esc_html_e( 'Theme Settings', 'ada-theme' ); ?></a></li>
					<li><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=ada_candidate' ) ); ?>"><?php esc_html_e( 'Candidates', 'ada-theme' ); ?></a></li>
					<li><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=ada_requisition' ) ); ?>"><?php esc_html_e( 'Requisitions', 'ada-theme' ); ?></a></li>
				<?php endif; ?>
			<?php else : ?>
				<li><a href="<?php echo esc_url( wp_login_url() ); ?>"><?php esc_html_e( 'Login', 'ada-theme' ); ?></a></li>
			<?php endif; ?>
		</ul>
		<?php

		echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Output widget form
	 *
	 * @param array $instance Widget instance
	 */
	public function form( $instance ) {
		$title = ! empty( $instance['title'] ) ? $instance['title'] : __( 'ATS Navigation', 'ada-theme' );
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'ada-theme' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>">
		</p>
		<?php
	}

	/**
	 * Update widget
	 *
	 * @param array $new_instance New instance
	 * @param array $old_instance Old instance
	 * @return array Updated instance
	 */
	public function update( $new_instance, $old_instance ) {
		$instance = array();
		$instance['title'] = ! empty( $new_instance['title'] ) ? sanitize_text_field( $new_instance['title'] ) : '';

		return $instance;
	}
}


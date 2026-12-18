<?php
/**
 * Ada Theme - ATS Submit Requisition Template
 *
 * @package AdaTheme
 * @author Billy Wilcosky
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Get requisition fields from settings
$requisition_fields = get_option( 'ada_requisition_fields', array() );

// If no custom fields configured, use defaults
if ( empty( $requisition_fields ) ) {
	$requisition_fields = array(
		array(
			'type'     => 'text',
			'label'    => __( 'Job Title', 'ada-theme' ),
			'name'     => 'job_title',
			'required' => true,
		),
		array(
			'type'     => 'text',
			'label'    => __( 'Location', 'ada-theme' ),
			'name'     => 'location',
			'required' => true,
		),
		array(
			'type'     => 'text',
			'label'    => __( 'Department', 'ada-theme' ),
			'name'     => 'department',
			'required' => false,
		),
		array(
			'type'     => 'text',
			'label'    => __( 'Salary Range', 'ada-theme' ),
			'name'     => 'salary_range',
			'required' => false,
		),
		array(
			'type'     => 'textarea',
			'label'    => __( 'Job Description', 'ada-theme' ),
			'name'     => 'job_description',
			'required' => true,
		),
	);
}
?>
<div class="ada-ats-submit-requisition">
	<h1 class="ada-ats-page-title"><?php esc_html_e( 'Submit Requisition', 'ada-theme' ); ?></h1>
	
	<form id="ada-requisition-form" class="ada-ats-form">
		<?php foreach ( $requisition_fields as $field ) : 
			$field_name = $field['name'] ?? '';
			$field_label = $field['label'] ?? $field_name;
			$field_type = $field['type'] ?? 'text';
			$field_required = ! empty( $field['required'] );
			$field_id = 'ada-requisition-' . sanitize_html_class( $field_name );
			
			// Skip fields that are handled specially
			if ( empty( $field_name ) || in_array( $field_name, array( 'requisition_id' ), true ) ) {
				continue;
			}
			
			// Determine if this is job_description (should use Quill editor)
			$is_job_description = ( 'job_description' === $field_name );
		?>
			<label for="<?php echo esc_attr( $field_id ); ?>">
				<?php echo esc_html( $field_label ); ?>:
				<?php if ( $is_job_description ) : ?>
					<textarea 
						id="<?php echo esc_attr( $field_id ); ?>" 
						name="<?php echo esc_attr( $field_name ); ?>" 
						class="ada-quill-editor" 
						rows="10" 
						<?php echo $field_required ? 'required' : ''; ?>
					></textarea>
				<?php elseif ( 'textarea' === $field_type ) : ?>
					<textarea 
						id="<?php echo esc_attr( $field_id ); ?>" 
						name="<?php echo esc_attr( $field_name ); ?>" 
						rows="5" 
						<?php echo $field_required ? 'required' : ''; ?>
					></textarea>
				<?php elseif ( 'select' === $field_type ) : 
					$options = array();
					if ( ! empty( $field['options'] ) ) {
						if ( is_array( $field['options'] ) ) {
							$options = $field['options'];
						} else {
							$options = array_filter( array_map( 'trim', explode( "\n", $field['options'] ) ) );
						}
					}
				?>
					<select 
						id="<?php echo esc_attr( $field_id ); ?>" 
						name="<?php echo esc_attr( $field_name ); ?>" 
						<?php echo $field_required ? 'required' : ''; ?>
					>
						<option value=""><?php esc_html_e( '-- Select --', 'ada-theme' ); ?></option>
						<?php foreach ( $options as $option ) : 
							$option_value = is_array( $option ) ? ( $option['value'] ?? '' ) : trim( $option );
							$option_label = is_array( $option ) ? ( $option['label'] ?? $option_value ) : $option_value;
						?>
							<option value="<?php echo esc_attr( $option_value ); ?>">
								<?php echo esc_html( $option_label ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				<?php elseif ( 'checkbox' === $field_type ) : ?>
					<input 
						type="checkbox" 
						id="<?php echo esc_attr( $field_id ); ?>" 
						name="<?php echo esc_attr( $field_name ); ?>" 
						value="1"
						<?php echo $field_required ? 'required' : ''; ?>
					>
				<?php elseif ( 'file' === $field_type ) : ?>
					<input 
						type="file" 
						id="<?php echo esc_attr( $field_id ); ?>" 
						name="<?php echo esc_attr( $field_name ); ?>" 
						<?php echo $field_required ? 'required' : ''; ?>
					>
				<?php else : 
					// Default to text input, but check for specific types
					$input_type = 'text';
					if ( 'email' === $field_type ) {
						$input_type = 'email';
					} elseif ( 'number' === $field_type ) {
						$input_type = 'number';
					} elseif ( 'tel' === $field_type ) {
						$input_type = 'tel';
					} elseif ( 'url' === $field_type ) {
						$input_type = 'url';
					} elseif ( 'date' === $field_type ) {
						$input_type = 'date';
					}
				?>
					<input 
						type="<?php echo esc_attr( $input_type ); ?>" 
						id="<?php echo esc_attr( $field_id ); ?>" 
						name="<?php echo esc_attr( $field_name ); ?>" 
						<?php echo $field_required ? 'required' : ''; ?>
					>
				<?php endif; ?>
			</label>
		<?php endforeach; ?>
		
		<button type="submit" class="ada-ats-button"><?php esc_html_e( 'Submit Requisition', 'ada-theme' ); ?></button>
	</form>
</div>

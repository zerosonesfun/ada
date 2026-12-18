<?php
/**
 * Ada Theme - Knock-Out Questions Controller
 *
 * @package AdaTheme\Requisitions\Controllers
 * @author Billy Wilcosky
 * @since 1.0.0
 */

namespace AdaTheme\Requisitions\Controllers;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handle knock-out questions for requisitions
 */
class KnockOutQuestions {

	/**
	 * Initialize
	 */
	public static function init() {
		add_action( 'wp_ajax_ada_add_knockout_question', array( __CLASS__, 'ajax_add_question' ) );
		add_action( 'wp_ajax_ada_remove_knockout_question', array( __CLASS__, 'ajax_remove_question' ) );
		add_action( 'wp_ajax_ada_update_knockout_question', array( __CLASS__, 'ajax_update_question' ) );
		add_action( 'wp_ajax_ada_get_knockout_questions', array( __CLASS__, 'ajax_get_questions' ) );
	}

	/**
	 * Check if user can manage knockout questions
	 */
	private static function can_manage_knockouts() {
		$user = wp_get_current_user();
		return current_user_can( 'edit_ada_requisitions' ) || 
		       current_user_can( 'manage_options' ) ||
		       in_array( 'ada_approver', $user->roles, true ) ||
		       in_array( 'ada_recruiter', $user->roles, true ) ||
		       in_array( 'editor', $user->roles, true );
	}

	/**
	 * Get knock-out questions
	 */
	public static function ajax_get_questions() {
		check_ajax_referer( 'ada_knockout_questions', 'nonce' );

		if ( ! self::can_manage_knockouts() ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'ada-theme' ) ) );
		}

		$requisition_id = isset( $_POST['requisition_id'] ) ? absint( $_POST['requisition_id'] ) : 0;

		if ( ! $requisition_id ) {
			wp_send_json_error( array( 'message' => __( 'Missing requisition ID', 'ada-theme' ) ) );
		}

		// Verify requisition exists
		$requisition = get_post( $requisition_id );
		if ( ! $requisition || 'ada_requisition' !== $requisition->post_type ) {
			wp_send_json_error( array( 'message' => __( 'Invalid requisition', 'ada-theme' ) ) );
		}

		// Get questions
		$questions = get_post_meta( $requisition_id, 'ada_knockout_questions', true );
		if ( ! is_array( $questions ) ) {
			$questions = array();
		}

		wp_send_json_success( $questions );
	}

	/**
	 * Add knock-out question
	 */
	public static function ajax_add_question() {
		check_ajax_referer( 'ada_knockout_questions', 'nonce' );

		if ( ! self::can_manage_knockouts() ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'ada-theme' ) ) );
		}

		$requisition_id = isset( $_POST['requisition_id'] ) ? absint( $_POST['requisition_id'] ) : 0;
		$question = isset( $_POST['question'] ) ? sanitize_text_field( $_POST['question'] ) : '';
		$options = isset( $_POST['options'] ) ? array_map( 'sanitize_text_field', $_POST['options'] ) : array();
		$correct_answer = isset( $_POST['correct_answer'] ) ? sanitize_text_field( $_POST['correct_answer'] ) : '';

		if ( ! $requisition_id || ! $question || empty( $options ) || ! $correct_answer ) {
			wp_send_json_error( array( 'message' => __( 'Missing required fields', 'ada-theme' ) ) );
		}

		// Verify requisition exists
		$requisition = get_post( $requisition_id );
		if ( ! $requisition || 'ada_requisition' !== $requisition->post_type ) {
			wp_send_json_error( array( 'message' => __( 'Invalid requisition', 'ada-theme' ) ) );
		}

		// Get existing questions
		$questions = get_post_meta( $requisition_id, 'ada_knockout_questions', true );
		if ( ! is_array( $questions ) ) {
			$questions = array();
		}

		// Add new question
		$new_question = array(
			'question'      => $question,
			'options'       => $options,
			'correct_answer' => $correct_answer,
		);

		$questions[] = $new_question;
		update_post_meta( $requisition_id, 'ada_knockout_questions', $questions );

		wp_send_json_success( array(
			'message' => __( 'Question added successfully', 'ada-theme' ),
			'questions' => $questions,
		) );
	}

	/**
	 * Remove knock-out question
	 */
	public static function ajax_remove_question() {
		check_ajax_referer( 'ada_knockout_questions', 'nonce' );

		if ( ! self::can_manage_knockouts() ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'ada-theme' ) ) );
		}

		$requisition_id = isset( $_POST['requisition_id'] ) ? absint( $_POST['requisition_id'] ) : 0;
		$question_index = isset( $_POST['question_index'] ) ? absint( $_POST['question_index'] ) : -1;

		if ( ! $requisition_id || $question_index < 0 ) {
			wp_send_json_error( array( 'message' => __( 'Missing required fields', 'ada-theme' ) ) );
		}

		// Get existing questions
		$questions = get_post_meta( $requisition_id, 'ada_knockout_questions', true );
		if ( ! is_array( $questions ) || ! isset( $questions[ $question_index ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Question not found', 'ada-theme' ) ) );
		}

		// Remove question
		unset( $questions[ $question_index ] );
		$questions = array_values( $questions ); // Reindex
		update_post_meta( $requisition_id, 'ada_knockout_questions', $questions );

		wp_send_json_success( array(
			'message' => __( 'Question removed successfully', 'ada-theme' ),
			'questions' => $questions,
		) );
	}

	/**
	 * Update knock-out question
	 */
	public static function ajax_update_question() {
		check_ajax_referer( 'ada_knockout_questions', 'nonce' );

		if ( ! self::can_manage_knockouts() ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'ada-theme' ) ) );
		}

		$requisition_id = isset( $_POST['requisition_id'] ) ? absint( $_POST['requisition_id'] ) : 0;
		$question_index = isset( $_POST['question_index'] ) ? absint( $_POST['question_index'] ) : -1;
		$question = isset( $_POST['question'] ) ? sanitize_text_field( $_POST['question'] ) : '';
		$options = isset( $_POST['options'] ) ? array_map( 'sanitize_text_field', $_POST['options'] ) : array();
		$correct_answer = isset( $_POST['correct_answer'] ) ? sanitize_text_field( $_POST['correct_answer'] ) : '';

		if ( ! $requisition_id || $question_index < 0 || ! $question || empty( $options ) || ! $correct_answer ) {
			wp_send_json_error( array( 'message' => __( 'Missing required fields', 'ada-theme' ) ) );
		}

		// Get existing questions
		$questions = get_post_meta( $requisition_id, 'ada_knockout_questions', true );
		if ( ! is_array( $questions ) || ! isset( $questions[ $question_index ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Question not found', 'ada-theme' ) ) );
		}

		// Update question
		$questions[ $question_index ] = array(
			'question'      => $question,
			'options'       => $options,
			'correct_answer' => $correct_answer,
		);
		update_post_meta( $requisition_id, 'ada_knockout_questions', $questions );

		wp_send_json_success( array(
			'message' => __( 'Question updated successfully', 'ada-theme' ),
			'questions' => $questions,
		) );
	}

	/**
	 * Check knock-out questions for an application
	 *
	 * @param int   $requisition_id Requisition ID
	 * @param array $answers        Answers from applicant (question_index => answer)
	 * @return array|false Returns false if passed, or array with failed questions
	 */
	public static function check_questions( $requisition_id, $answers ) {
		$questions = get_post_meta( $requisition_id, 'ada_knockout_questions', true );
		
		if ( ! is_array( $questions ) || empty( $questions ) ) {
			return false; // No questions, so passed
		}

		$failed = array();

		foreach ( $questions as $index => $question ) {
			$applicant_answer = isset( $answers[ $index ] ) ? sanitize_text_field( $answers[ $index ] ) : '';
			$correct_answer = $question['correct_answer'] ?? '';

			if ( $applicant_answer !== $correct_answer ) {
				$failed[] = array(
					'question' => $question['question'] ?? '',
					'correct_answer' => $correct_answer,
					'applicant_answer' => $applicant_answer,
				);
			}
		}

		return empty( $failed ) ? false : $failed;
	}
}


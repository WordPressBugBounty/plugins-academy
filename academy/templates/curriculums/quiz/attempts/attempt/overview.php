<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Same stat cards + final grade as the React attempt details
// (QuizContent/component/attempt-modal/attempt-table.js).
$attempt_info    = json_decode( $quiz_attempt->attempt_info );
$total_questions = (int) $quiz_attempt->total_questions;
$total_answered  = (int) $quiz_attempt->total_answered_questions;
$total_correct   = $attempt_info && isset( $attempt_info->total_correct_answers ) ? (int) $attempt_info->total_correct_answers : 0;
// Clamped: older attempts can carry a stale answered count.
$total_incorrect = max( $total_answered - $total_correct, 0 );
$total_marks     = (float) $quiz_attempt->total_marks;
$earned_marks    = (float) $quiz_attempt->earned_marks;
$percentage      = $total_marks > 0 ? round( ( $earned_marks / $total_marks ) * 100 ) : 0;
$attempt_status  = $quiz_attempt->attempt_status;

$status_labels = array(
	'pending'      => __( 'Pending', 'academy' ),
	'passed'       => __( 'Passed', 'academy' ),
	'failed'       => __( 'Failed', 'academy' ),
	'time expired' => __( 'Time Expired', 'academy' ),
);
$status_label  = isset( $status_labels[ $attempt_status ] ) ? $status_labels[ $attempt_status ] : $attempt_status;

// The grade is the student's current one, so — like the React view — show it
// on their latest attempt only.
$latest_attempt       = \AcademyQuizzes\Classes\Query::get_quiz_attempt_details_by_quiz_id( array(
	'course_id' => $quiz_attempt->course_id,
	'quiz_id'   => $quiz_attempt->quiz_id,
	'user_id'   => $quiz_attempt->user_id,
	'per_page'  => 1,
) );
$is_latest_attempt    = ! empty( $latest_attempt ) && (int) current( $latest_attempt )->attempt_id === (int) $quiz_attempt->attempt_id;
$latest_attempt_grade = $is_latest_attempt ? apply_filters( 'academy_quizzes/grade_book/latest_attempt_grade', false, $quiz_attempt->quiz_id, $quiz_attempt->course_id ) : false;

$stat_items = array(
	array(
		array( 'total-questions', __( 'Total Questions', 'academy' ), $total_questions ),
		array( 'answered', __( 'Answered', 'academy' ), $total_answered ),
		array( 'correct', __( 'Correct Answers', 'academy' ), $total_correct ),
		array( 'incorrect', __( 'Incorrect Answers', 'academy' ), $total_incorrect ),
	),
	array(
		array( 'total-marks', __( 'Total Marks', 'academy' ), $quiz_attempt->total_marks ),
		array( 'earned-marks', __( 'Earned Marks', 'academy' ), $quiz_attempt->earned_marks ),
		array( 'percentage', __( 'Percentage', 'academy' ), $percentage . '%' ),
	),
);

?>
<div class='academy-quiz-attempt-details'>
	<h3 class='academy-quiz-attempt-entry-title'>
		<?php echo esc_html__( 'Attempt Details', 'academy' ); ?>
	</h3>
	<div class="academy-attempt-stat">
		<div class="academy-attempt-stat__card">
			<div class="academy-attempt-stat__card-content">
				<?php foreach ( $stat_items as $row_index => $row ) : ?>
					<div class="academy-attempt-stat__row">
						<?php foreach ( $row as $item ) : ?>
							<div class="academy-attempt-stat__item academy-attempt-stat__item--<?php echo esc_attr( $item[0] ); ?>">
								<div class="academy-attempt-stat__item-label"><?php echo esc_html( $item[1] ); ?></div>
								<div class="academy-attempt-stat__item-value"><?php echo esc_html( $item[2] ); ?></div>
							</div>
						<?php endforeach; ?>
						<?php if ( 1 === $row_index ) : ?>
							<div class="academy-attempt-stat__item academy-attempt-stat__item--result">
								<div class="academy-attempt-stat__item-label"><?php esc_html_e( 'Result', 'academy' ); ?></div>
								<div class="academy-attempt-stat__item-value academy-attempt-stat__item-value--<?php echo esc_attr( $attempt_status ); ?>">
									<?php echo esc_html( $status_label ); ?>
								</div>
							</div>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
	</div>
	<?php if ( ! empty( $latest_attempt_grade ) ) : ?>
		<div class="academy-attempt-final-grade-wrap">
			<div class="academy-attempt-final-grade">
				<span class="academy-attempt-final-grade__label"><?php esc_html_e( 'Final Grade', 'academy' ); ?></span>
				<span
					class="academy-attempt-final-grade__color"
					style="background: <?php echo esc_attr( $latest_attempt_grade->grade_config['grade_color'] ?? '' ); ?>"
					aria-hidden="true"
				></span>
				<?php if ( ! empty( $latest_attempt_grade->grade_name ) ) : ?>
					<span class="academy-attempt-final-grade__name"><?php echo esc_html( $latest_attempt_grade->grade_name ); ?></span>
				<?php endif; ?>
				<span class="academy-attempt-final-grade__point">(<?php echo esc_html( $latest_attempt_grade->user_grade_point ); ?>)</span>
			</div>
		</div>
	<?php endif; ?>
</div>

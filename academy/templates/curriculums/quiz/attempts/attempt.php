<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only link from the learner's own results page; access is scoped by ownership check below.
$academy_attempt_id   = isset( $_GET['attempt_id'] ) ? (int) sanitize_text_field( wp_unslash( $_GET['attempt_id'] ) ) : 0;
$academy_quiz_attempt = $academy_attempt_id ? \AcademyQuizzes\Classes\Query::get_quiz_attempt( $academy_attempt_id ) : null;

if ( ! $academy_quiz_attempt ) {
	\Academy\Helper::get_template( 'curriculums/not-found.php' );
	return;
}

// Only the learner who took the attempt, the course instructor, or an admin
// may see the answers and feedback. Any other user — including other
// enrolled students — is denied even if they guess the attempt_id.
$academy_current_user_id = get_current_user_id();
$academy_is_owner        = $academy_current_user_id && (int) $academy_quiz_attempt->user_id === (int) $academy_current_user_id;
$academy_is_privileged   = current_user_can( 'manage_options' ) || (
	current_user_can( 'manage_academy_instructor' ) &&
	\Academy\Helper::is_instructor_of_this_course( $academy_current_user_id, (int) $academy_quiz_attempt->course_id )
);

if ( ! $academy_is_owner && ! $academy_is_privileged ) {
	\Academy\Helper::get_template( 'curriculums/not-found.php' );
	return;
}

$academy_attempt_answer_details = \AcademyQuizzes\Helper::get_quiz_attempt_answer_details_by_attempt_id( $academy_attempt_id );
$academy_feedback               = json_decode( $academy_quiz_attempt->attempt_info, true );
$academy_instructor_feedback    = isset( $academy_feedback['instructor_feedback'] ) ? $academy_feedback['instructor_feedback'] : '';

$academy_back_topic = array(
	'type' => 'quiz',
	'slug' => get_query_var( 'name' ),
);

?>
<div class="academy-quiz-attempt-content__wrapper">
	<div class="academy-quiz-attempt-back academy-quiz-attempt-back--top">
		<a class="academy-quiz-attempt-back__link" href="<?php echo esc_url( \Academy\Helper::get_topic_play_link( $academy_back_topic ) ); ?>">
			<span class="academy-icon academy-icon--arrow-left"></span>
			<?php esc_html_e( 'Back', 'academy' ); ?>
		</a>
	</div>
	<div class="academy-quiz-attempt-content__inner-wrapper">
		<?php
			\Academy\Helper::get_template( 'curriculums/quiz/attempts/attempt/overview.php', array( 'quiz_attempt' => $academy_quiz_attempt ) );

			\Academy\Helper::get_template( 'curriculums/quiz/attempts/attempt/answer-details.php', array(
				'attempt_answer_details' => $academy_attempt_answer_details,
				'instructor_feedback' => $academy_instructor_feedback
			) );

			?>
	</div>
</div>

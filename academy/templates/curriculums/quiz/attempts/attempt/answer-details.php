<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A piece of answer content, cut short behind "Read More" unless the quiz is
 * set to show full answer content, as the React player does.
 *
 * @param string $html      Rich-text content.
 * @param bool   $show_full Whether the quiz shows full answer content.
 * @return string Escaped HTML.
 */
$academy_answer_text = static function ( $html, $show_full ) {
	$html  = (string) $html;
	$plain = trim( wp_strip_all_tags( $html ) );
	if ( $show_full || mb_strlen( $plain ) <= 30 ) {
		return wp_kses_post( $html );
	}

	return '<details class="academy-read-more"><summary>'
		. '<span class="academy-read-more__short">' . esc_html( mb_substr( $plain, 0, 30 ) ) . '</span>'
		. '<span class="academy-read-more__more">' . esc_html__( 'Read More', 'academy' ) . '</span>'
		. '<span class="academy-read-more__less">' . esc_html__( 'Read Less', 'academy' ) . '</span>'
		. '</summary>' . wp_kses_post( $html ) . '</details>';
};
?>
<div class="academy-quiz-attempt-answer-details">
	<h3 class="academy-quiz-attempt-entry-title-details">
		<?php echo esc_html__( 'Attempt Answer Details', 'academy' ); ?>
	</h3>
	<div class="academy-list-wrap academy-dashboard__content">
		<div class="academy-quiz-table-wrapper">
			<div class="academy-list-wrap academy-dashboard__content">
				<div class="academy-table academy-table--quiz-result-answer-details ">
					<div class="academy-table__container">
						<div class="academy-table__table academy-table--has-slider">
							<div class="academy-table__head">
								<div class="academy-table__head-row">
									<div class="academy-table__row-cell academy-table__header-row-cell">
									<?php echo esc_html__( 'No', 'academy' ); ?>
									</div>
									<div class="academy-table__row-cell academy-table__header-row-cell">
										<?php echo esc_html__( 'Type', 'academy' ); ?>
									</div>
									<div class="academy-table__row-cell academy-table__header-row-cell">
										<?php echo esc_html__( 'Question', 'academy' ); ?>
									</div>
									<div class="academy-table__row-cell academy-table__header-row-cell">
										<?php echo esc_html__( 'Correct Answer', 'academy' ); ?>
									</div>
									<div class="academy-table__row-cell academy-table__header-row-cell">
										<?php echo esc_html__( 'Given Answer', 'academy' ); ?>
									</div>
									<div class="academy-table__row-cell academy-table__header-row-cell">
										<?php echo esc_html__( 'Answer', 'academy' ); ?>
									</div>
								</div>
							</div>
							<div class="academy-table__body">
								<?php
								$academy_count = 0;
								foreach ( $attempt_answer_details as $academy_attempt_answer_detail ) :
									++$academy_count;
									$academy_question_type = $academy_attempt_answer_detail->question_type;
									$academy_show_full     = ! empty( $academy_attempt_answer_detail->academy_quiz_show_full_answer_content );
									?>
									<div class="academy-table__body-row">
										<div class="academy-table__row-cell">
											<?php echo esc_html( $academy_count ); ?>
										</div>
										<div class="academy-table__row-cell">
											<?php
											echo esc_html( \Academy\Helper::convert_camel_case_to_words( $academy_question_type ) );
											?>
										</div>
										<div class="academy-table__row-cell">
											<div class="academy-quiz-attempt-question">
												<div><?php echo wp_kses_post( $academy_answer_text( $academy_attempt_answer_detail->question_title, $academy_show_full ) ); ?></div>
												<?php if ( ! empty( $academy_attempt_answer_detail->academy_quiz_explanation_enabled ) && '' !== trim( wp_strip_all_tags( (string) $academy_attempt_answer_detail->question_explanation ) ) ) : ?>
													<div class="academy-quiz-attempt-explanation">
														<strong><?php esc_html_e( 'Explanation', 'academy' ); ?>:</strong>
														<?php echo wp_kses_post( $academy_answer_text( $academy_attempt_answer_detail->question_explanation, $academy_show_full ) ); ?>
													</div>
												<?php endif; ?>
											</div>
										</div>
										<div class="academy-table__row-cell">
											<div class="academy-items-column">
												<?php
												foreach ( $academy_attempt_answer_detail->correct_answer as $academy_correct ) : ?>
													<div class="academy-quiz-table-answer-entry">
														<?php
														// Answer titles are rich-text HTML (bold/italic/sub/sup/etc, same
														// as question_title above) — esc_html() here previously escaped
														// that markup to literal "&lt;p&gt;..." text instead of
														// rendering it.
														echo wp_kses_post( $academy_answer_text( is_array( $academy_correct ) ? $academy_correct['answer_title'] : ( $academy_correct->answer_title ?? $academy_correct ), $academy_show_full ) );
														if ( isset( $academy_correct->image_url ) ) : ?>
															<div class="academy-quiz-table-answers-item">

																<?php

																// phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
																echo '<img src="' . esc_url( $academy_correct->image_url ) . '" width="50" class="academy-quiz-table-answers-item" alt="' . esc_attr( $academy_correct->answer_title ) . '">'; ?>


															</div>
														<?php elseif ( is_array( $academy_correct ) && ! empty( $academy_correct['image_url'] ) ) : ?>
															<div class="academy-quiz-table-answers-item">
																<?php

																// phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
																echo '<img src="' . esc_url( $academy_correct['image_url'] ) . '" width="50" class="academy-quiz-table-answers-item" alt="' . esc_attr( $academy_correct['answer_title'] ) . '">'; ?>
															</div>
														<?php endif; ?>
													</div>
												<?php endforeach; ?>
											</div>
										</div>
										<div class="academy-table__row-cell">
											<div class="academy-items-column">
												<?php
												foreach ( $academy_attempt_answer_detail->given_answer as $academy_given ) : ?>
													<div class="academy-quiz-table-answer-entry">
														<?php if ( isset( $academy_given->image_url ) ) : ?>
															<div class="academy-quiz-table-answers-item">
																<?php
																// phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
																echo '<img src="' . esc_url( $academy_given->image_url ) . '" width="50" class="academy-quiz-table-answers-item" alt="' . esc_attr( $academy_given->answer_title ) . '">'; ?>
															</div>

														<?php elseif ( is_array( $academy_given ) && ! empty( $academy_given['image_url'] ) ) : ?>
															<div class="academy-quiz-table-answers-item">
																<?php
																// phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
																echo '<img src="' . esc_url( $academy_given['image_url'] ) . '" width="50" class="academy-quiz-table-answers-item" alt="' . esc_attr( $academy_given['answer_title'] ) . '">'; ?>
															</div>

														<?php endif;

														// Same rich-text HTML rendering fix as the Correct Answer column above.
														echo wp_kses_post( $academy_answer_text( is_array( $academy_given ) ? $academy_given['answer_title'] : $academy_given->answer_title, $academy_show_full ) );
														?>
													</div>
												<?php endforeach; ?>
											</div>
										</div>
										<div class="academy-table__row-cell">
											<?php if ( $academy_attempt_answer_detail->is_correct ) : ?>
												<span class="academy-passed">
													<?php echo esc_html__( 'Correct', 'academy' ); ?>
												</span>
											<?php elseif ( $academy_attempt_answer_detail->is_skipped_question ) : ?>
												<span class="academy-skipped">
													<?php echo esc_html__( 'Skipped', 'academy' ); ?>
												</span>
											<?php else : ?>
												<span class="academy-failed">
													<?php echo esc_html__( 'Incorrect', 'academy' ); ?>
												</span>
											<?php endif; ?>
										</div>
									</div>
								<?php endforeach; ?>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>
	<div class="academy-quiz-attempt-feedback">
		<h3 class="academy-quiz-attempt-entry-title">
			<?php esc_html_e( 'Instructor Feedback', 'academy' ); ?>
		</h3>
		<?php if ( '' !== trim( wp_strip_all_tags( (string) $instructor_feedback ) ) ) : ?>
			<div class="academy-quiz-attempt-feedback__message">
				<?php echo wp_kses_post( $instructor_feedback ); ?>
			</div>
		<?php else : ?>
			<p class="academy-quiz-attempt-feedback__empty">
				<?php esc_html_e( 'No feedback given yet.', 'academy' ); ?>
			</p>
		<?php endif; ?>
	</div>
</div>

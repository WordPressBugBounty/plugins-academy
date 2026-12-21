<?php
/**
 * Course FAQ accordion.
 *
 * This template can be overridden by copying it to yourtheme/academy/single-course/faq.php.
 *
 * @version 1.0.0
 *
 * @var int   $course_id Course ID.
 * @var array $faq_items Questions, each with question and answer.
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template variables
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

if ( empty( $faq_items ) ) {
	return;
}
?>
<div class="academy-single-course__content-item academy-single-course__content-item--faq academy-course-faq">
	<h3 class="academy-course-faq__heading"><?php esc_html_e( 'Frequently Asked Questions', 'academy' ); ?></h3>
	<div class="academy-course-faq__items">
		<?php foreach ( $faq_items as $faq_item ) : ?>
			<details class="academy-course-faq__item">
				<summary class="academy-course-faq__question">
					<span><?php echo esc_html( $faq_item['question'] ); ?></span>
				</summary>
				<div class="academy-course-faq__answer">
					<?php echo wp_kses_post( wpautop( $faq_item['answer'] ) ); ?>
				</div>
			</details>
		<?php endforeach; ?>
	</div>
</div>

<?php
/**
 * Course FAQ block.
 *
 * @var array    $attributes Block attributes.
 * @var WP_Block $block      Block instance.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$academy_course_id = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : (int) get_the_ID();
if ( ! $academy_course_id || 'academy_courses' !== get_post_type( $academy_course_id ) ) {
	return;
}

$academy_html = \Academy\Classes\Faq::get_html( $academy_course_id );
if ( '' === trim( $academy_html ) ) {
	return;
}

\Academy\Blocks::use_course_assets();

$academy_wrapper = get_block_wrapper_attributes(
	[ 'style' => \Academy\Blocks::academy_colors_style( $attributes ) ]
);

printf(
	'<div %1$s>%2$s</div>',
	wp_kses_data( $academy_wrapper ),
	$academy_html // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the template escapes.
);

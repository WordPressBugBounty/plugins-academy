<?php
/**
 * Course Related block: other courses from the same category.
 *
 * @var array    $attributes Block attributes.
 * @var WP_Block $block      Block instance.
 */

use Academy\Blocks\CourseData;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$academy_course_id = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : (int) get_the_ID();
if ( ! $academy_course_id || 'academy_courses' !== get_post_type( $academy_course_id ) ) {
	return;
}

$academy_max = isset( $attributes['max'] ) ? max( 1, min( 12, (int) $attributes['max'] ) ) : 3;
$academy_ids = [];

// Same category first, then the newest courses to fill the row.
$academy_terms = wp_get_post_terms( $academy_course_id, 'academy_courses_category', [ 'fields' => 'ids' ] );
if ( ! empty( $academy_terms ) && ! is_wp_error( $academy_terms ) ) {
	$academy_ids = get_posts(
		[
			'post_type'           => 'academy_courses',
			'post_status'         => 'publish',
			'posts_per_page'      => $academy_max,
			'post__not_in'        => [ $academy_course_id ],
			'fields'              => 'ids',
			'no_found_rows'       => true,
			'ignore_sticky_posts' => true,
			'tax_query'           => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- bounded by the category.
				[
					'taxonomy' => 'academy_courses_category',
					'terms'    => $academy_terms,
				],
			],
		]
	);
}
if ( count( $academy_ids ) < $academy_max ) {
	$academy_ids = array_merge(
		$academy_ids,
		get_posts(
			[
				'post_type'           => 'academy_courses',
				'post_status'         => 'publish',
				'posts_per_page'      => $academy_max - count( $academy_ids ),
				'post__not_in'        => array_merge( [ $academy_course_id ], $academy_ids ),
				'fields'              => 'ids',
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
			]
		)
	);
}
if ( ! $academy_ids ) {
	return;
}

$academy_heading = isset( $attributes['heading'] ) && '' !== trim( $attributes['heading'] ) ? $attributes['heading'] : __( 'Related courses', 'academy' );
$academy_style   = \Academy\Blocks::academy_colors_style( $attributes );
?>
<section <?php echo wp_kses_data( get_block_wrapper_attributes( [ 'style' => $academy_style ] ) ); ?>>
	<h3 class="academy-course-related__title"><?php echo esc_html( $academy_heading ); ?></h3>
	<ul class="academy-course-related__list">
		<?php foreach ( $academy_ids as $academy_id ) : ?>
			<?php $academy_card = CourseData::get( (int) $academy_id ); ?>
			<li class="academy-course-related__item">
				<a class="academy-course-related__image" href="<?php echo esc_url( get_permalink( $academy_id ) ); ?>" tabindex="-1" aria-hidden="true">
					<?php $academy_thumb = get_the_post_thumbnail( $academy_id, 'medium', [ 'alt' => '' ] ); ?>
					<?php if ( $academy_thumb ) : ?>
						<?php echo $academy_thumb; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core markup. ?>
					<?php else : ?>
						<img class="academy-course-image-placeholder" src="<?php echo esc_url( ACADEMY_ASSETS_URI . 'images/thumbnail-placeholder.png' ); ?>" alt="" loading="lazy" decoding="async" />
					<?php endif; ?>
				</a>
				<h4 class="academy-course-related__name">
					<a href="<?php echo esc_url( get_permalink( $academy_id ) ); ?>"><?php echo esc_html( get_the_title( $academy_id ) ); ?></a>
				</h4>
				<?php if ( $academy_card ) : ?>
					<div class="academy-course-related__meta">
						<?php if ( ! empty( $academy_card['instructors'] ) ) : ?>
							<span class="academy-course-related__instructor"><?php echo esc_html( implode( ', ', wp_list_pluck( $academy_card['instructors'], 'name' ) ) ); ?></span>
						<?php endif; ?>
						<span class="academy-course-related__price"><?php echo wp_kses_post( $academy_card['price'] ); ?></span>
					</div>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
</section>

<?php
/**
 * Course FAQ.
 *
 * A course's FAQ is the merge of:
 *   1. its own questions                 (course meta academy_course_faqs)
 *   2. published FAQ groups whose rules match it: every course, the course
 *      itself, one of its categories (or a parent of one) or one of its tags.
 *
 * @package Academy
 */

namespace Academy\Classes;

use Academy\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Faq {

	const POST_TYPE = 'academy_faqs';

	const COURSE_META = 'academy_course_faqs';

	const STYLE_HANDLE = 'academy-course-faq-style';

	/**
	 * Courses whose FAQ was rendered on this request.
	 *
	 * @var array<int,bool>
	 */
	private static $rendered = [];

	/**
	 * Whether course FAQs are switched on.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return (bool) Helper::get_settings( 'is_enabled_course_faq', true );
	}

	/**
	 * Whether the FAQ group library is in use. In "course_only" mode each
	 * course has its own questions and groups never show.
	 *
	 * @return bool
	 */
	public static function uses_groups() {
		return 'course_only' !== Helper::get_settings( 'course_faq_mode', 'global' );
	}

	/**
	 * A course's FAQ, its own questions first and then the matching groups.
	 *
	 * @param int $course_id Course ID.
	 * @return array<int,array{id:int,title:string,items:array}>
	 */
	public static function get_course_faqs( $course_id ) {
		$course_id = (int) $course_id;
		if ( ! $course_id || 'academy_courses' !== get_post_type( $course_id ) ) {
			return [];
		}

		$groups = [];

		$own = self::clean_items( get_post_meta( $course_id, self::COURSE_META, true ) );
		if ( $own ) {
			$groups[] = [
				'id'    => 0,
				'title' => '',
				'items' => $own,
			];
		}

		if ( self::uses_groups() ) {
			$groups = array_merge( $groups, self::get_matching_groups( $course_id ) );
		}

		/**
		 * Filters a course's FAQ groups.
		 *
		 * @param array $groups    Groups, each with id, title and items.
		 * @param int   $course_id Course ID.
		 */
		return (array) apply_filters( 'academy/course_faq_groups', $groups, $course_id );
	}

	/**
	 * Published groups whose rules match a course.
	 *
	 * @param int $course_id Course ID.
	 * @return array
	 */
	private static function get_matching_groups( $course_id ) {
		$posts = get_posts(
			[
				'post_type'        => self::POST_TYPE,
				'post_status'      => 'publish',
				'posts_per_page'   => 500,
				'orderby'          => [
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				],
				'suppress_filters' => false,
			]
		);
		if ( ! $posts ) {
			return [];
		}

		$category_ids = self::term_ids( $course_id, 'academy_courses_category' );
		foreach ( $category_ids as $category_id ) {
			// A rule on a parent category covers the courses of its children.
			$category_ids = array_merge( $category_ids, get_ancestors( $category_id, 'academy_courses_category', 'taxonomy' ) );
		}
		$tag_ids = self::term_ids( $course_id, 'academy_courses_tag' );

		$groups = [];
		foreach ( $posts as $post ) {
			$matches = get_post_meta( $post->ID, '_academy_faq_apply_all', true )
				|| in_array( $course_id, self::id_list( get_post_meta( $post->ID, '_academy_faq_course_ids', true ) ), true )
				|| array_intersect( $category_ids, self::id_list( get_post_meta( $post->ID, '_academy_faq_category_ids', true ) ) )
				|| array_intersect( $tag_ids, self::id_list( get_post_meta( $post->ID, '_academy_faq_tag_ids', true ) ) );
			if ( ! $matches ) {
				continue;
			}

			$items = self::clean_items( get_post_meta( $post->ID, '_academy_faq_items', true ) );
			if ( $items ) {
				$groups[] = [
					'id'    => (int) $post->ID,
					'title' => $post->post_title,
					'items' => $items,
				];
			}
		}

		return $groups;
	}

	/**
	 * The FAQ section of a course page.
	 *
	 * @param int $course_id Course ID.
	 * @return string Markup, or '' when there is nothing to show.
	 */
	public static function get_html( $course_id ) {
		$course_id = (int) $course_id;
		if ( ! self::is_enabled() || post_password_required( $course_id ) ) {
			return '';
		}

		$items = self::flatten( self::get_course_faqs( $course_id ) );
		if ( ! $items ) {
			return '';
		}

		wp_enqueue_style( self::STYLE_HANDLE );
		self::$rendered[ $course_id ] = true;

		ob_start();
		Helper::get_template(
			'single-course/faq.php',
			[
				'course_id' => $course_id,
				'faq_items' => $items,
			]
		);

		return (string) ob_get_clean();
	}

	/**
	 * Print FAQPage structured data for the course being viewed, once. It goes
	 * in the footer because shortcode output is stripped of scripts.
	 *
	 * @return void
	 */
	public static function print_schema() {
		if ( ! is_singular( 'academy_courses' ) ) {
			return;
		}
		$course_id = (int) get_queried_object_id();
		if ( empty( self::$rendered[ $course_id ] ) || ! apply_filters( 'academy/course_faq_schema_enabled', true, $course_id ) ) {
			return;
		}

		$entities = [];
		foreach ( self::flatten( self::get_course_faqs( $course_id ) ) as $item ) {
			$question = trim( wp_strip_all_tags( $item['question'] ) );
			$answer   = trim( wp_strip_all_tags( $item['answer'] ) );
			if ( '' === $question || '' === $answer ) {
				continue;
			}
			$entities[] = [
				'@type'          => 'Question',
				'name'           => $question,
				'acceptedAnswer' => [
					'@type' => 'Answer',
					'text'  => $answer,
				],
			];
		}
		if ( ! $entities ) {
			return;
		}

		$schema = [
			'@context'   => 'https://schema.org',
			'@type'      => 'FAQPage',
			'mainEntity' => $entities,
		];

		echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with < > & hex encoded.
	}

	/**
	 * Clean question and answer pairs, dropping empty rows.
	 *
	 * @param mixed $items Raw value.
	 * @return array<int,array{question:string,answer:string}>
	 */
	public static function sanitize_items( $items ) {
		return array_map(
			function ( $item ) {
				return [
					'question' => sanitize_text_field( $item['question'] ),
					'answer'   => wp_kses_post( $item['answer'] ),
				];
			},
			self::clean_items( $items )
		);
	}

	/**
	 * A list of positive IDs.
	 *
	 * @param mixed $ids Raw value.
	 * @return int[]
	 */
	public static function id_list( $ids ) {
		return is_array( $ids ) ? array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ) : [];
	}

	/**
	 * Keep the rows that have something in them.
	 *
	 * @param mixed $items Raw value.
	 * @return array<int,array{question:string,answer:string}>
	 */
	private static function clean_items( $items ) {
		$clean = [];
		foreach ( is_array( $items ) ? $items : [] as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$question = isset( $item['question'] ) && is_scalar( $item['question'] ) ? trim( (string) $item['question'] ) : '';
			$answer   = isset( $item['answer'] ) && is_scalar( $item['answer'] ) ? (string) $item['answer'] : '';
			if ( '' === $question && '' === trim( $answer ) ) {
				continue;
			}
			$clean[] = [
				'question' => $question,
				'answer'   => $answer,
			];
		}

		return $clean;
	}

	/**
	 * Every group's questions as one list. Group names are for admins only.
	 *
	 * @param array $groups Groups.
	 * @return array
	 */
	private static function flatten( array $groups ) {
		$items = [];
		foreach ( $groups as $group ) {
			foreach ( $group['items'] as $item ) {
				$items[] = $item;
			}
		}

		return $items;
	}

	/**
	 * IDs of a course's terms.
	 *
	 * @param int    $course_id Course ID.
	 * @param string $taxonomy  Taxonomy.
	 * @return int[]
	 */
	private static function term_ids( $course_id, $taxonomy ) {
		$ids = wp_get_post_terms( $course_id, $taxonomy, [ 'fields' => 'ids' ] );

		return is_wp_error( $ids ) ? [] : array_map( 'absint', $ids );
	}
}

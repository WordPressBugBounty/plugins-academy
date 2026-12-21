<?php
namespace Academy\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Course reviews are managed on Academy → Courses → Reviews, so keep them out
 * of the WordPress Comments screen and its counts.
 */
class CourseReviews {

	const TYPE = 'academy_courses';

	/**
	 * Query var marking a comment query that must leave reviews out.
	 */
	const QUERY_FLAG = 'academy_exclude_reviews';

	/**
	 * Counts for this request. Not kept in the object cache: reviews are also
	 * written on the frontend, where this class is not loaded to clear it.
	 *
	 * @var object|null
	 */
	private $counts = null;

	public static function init() {
		$self = new self();
		add_filter( 'comments_list_table_query_args', [ $self, 'exclude_from_comments_screen' ] );
		add_action( 'pre_get_comments', [ $self, 'apply_exclusion' ], 99 );
		add_filter( 'wp_count_comments', [ $self, 'count_comments_without_reviews' ], 10, 2 );
		// Comment actions on the Comments screen change the counts mid-request.
		foreach ( [ 'wp_insert_comment', 'wp_set_comment_status', 'edit_comment', 'deleted_comment' ] as $hook ) {
			add_action( $hook, [ $self, 'flush_count_cache' ] );
		}
	}

	/**
	 * Leave reviews out of the Comments list unless a comment type was picked
	 * on purpose.
	 *
	 * @param array $args WP_Comment_Query args of the list table.
	 *
	 * @return array
	 */
	public function exclude_from_comments_screen( $args ) {
		if ( empty( $args['type'] ) ) {
			$args[ self::QUERY_FLAG ] = true;
		}

		return $args;
	}

	/**
	 * Add reviews to `type__not_in` of a flagged query, late: other plugins
	 * replace `type__not_in` on pre_get_comments instead of adding to it.
	 *
	 * @param \WP_Comment_Query $query Comment query.
	 */
	public function apply_exclusion( $query ) {
		if ( empty( $query->query_vars[ self::QUERY_FLAG ] ) ) {
			return;
		}

		$excluded = $query->query_vars['type__not_in'];
		$excluded = is_array( $excluded ) ? $excluded : array_filter( (array) $excluded );

		$query->query_vars['type__not_in'] = array_values( array_unique( array_merge( $excluded, [ self::TYPE ] ) ) );
	}

	/**
	 * Site-wide comment counts in wp-admin (status links on the Comments
	 * screen, the pending bubble in the menu, the admin bar) without reviews,
	 * so they match the list.
	 *
	 * @param array|object $stats   Counts from an earlier filter, or empty.
	 * @param int          $post_id Post id; 0 for the whole site.
	 *
	 * @return array|object
	 */
	public function count_comments_without_reviews( $stats, $post_id ) {
		if ( ! empty( $stats ) || $post_id || ! is_admin() ) {
			return $stats;
		}

		if ( null !== $this->counts ) {
			return $this->counts;
		}

		// Same counting as core's get_comment_count(), minus reviews.
		$mapping = [
			'approved'            => 'approve',
			'awaiting_moderation' => 'hold',
			'spam'                => 'spam',
			'trash'               => 'trash',
			'post-trashed'        => 'post-trashed',
		];
		$counts  = [];
		foreach ( $mapping as $key => $status ) {
			$counts[ $key ] = (int) get_comments(
				[
					'count'          => true,
					'status'         => $status,
					self::QUERY_FLAG => true,
				]
			);
		}

		$counts['all']            = $counts['approved'] + $counts['awaiting_moderation'];
		$counts['total_comments'] = $counts['all'] + $counts['spam'];

		$stats              = $counts;
		$stats['moderated'] = $counts['awaiting_moderation'];
		unset( $stats['awaiting_moderation'] );
		$stats = (object) $stats;

		$this->counts = $stats;

		return $stats;
	}

	public function flush_count_cache() {
		$this->counts = null;
	}
}

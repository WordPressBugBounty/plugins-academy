<?php
namespace Academy\API;

use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Status tab counts for the admin and dashboard list tables.
 *
 * One request returns every count of a list ({ all, publish, draft, ... }), so
 * a table does not send one request per tab. A count follows the same scoping
 * as the list it belongs to: users who can only manage their own content (an
 * instructor) are counted over their own rows only.
 *
 * Other plugins add lists with the `academy/status_counts/types` filter.
 */
class StatusCounts {

	public static function init() {
		$self = new self();
		add_action( 'rest_api_init', array( $self, 'register_routes' ) );
	}

	public function register_routes() {
		register_rest_route(
			ACADEMY_PLUGIN_SLUG . '/v1',
			'/status-counts/(?P<type>[a-z_]+)',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_counts' ),
				'permission_callback' => array( $this, 'permission_check' ),
				'args'                => array(
					'type' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);
	}

	/**
	 * Lists that can be counted.
	 *
	 * Each entry: `post_type`, and `scope`:
	 * - `owner`  (default) rows of other authors are hidden from users who cannot
	 *            edit others' content;
	 * - `course` like `owner`, plus the courses the user is assigned to;
	 * - `none`   every row is visible to anyone who can open the list;
	 * - `lesson` lessons, which live in a table or in posts depending on the site.
	 *
	 * @return array<string,array{post_type?:string,scope?:string}>
	 */
	public static function types() {
		return apply_filters(
			'academy/status_counts/types',
			array(
				'courses'       => array(
					'post_type' => 'academy_courses',
					'scope'     => 'course',
				),
				'quizzes'       => array( 'post_type' => 'academy_quiz' ),
				'announcements' => array( 'post_type' => 'academy_announcement' ),
				'certificates'  => array(
					'post_type' => 'academy_certificate',
					'scope'     => 'none',
				),
				'webhooks'      => array( 'post_type' => 'academy_webhook' ),
				'lessons'       => array( 'scope' => 'lesson' ),
				// Lists that are not posts count themselves: `counter` returns every
				// tab ({ all, ... }) and `capability` says who may see the numbers.
				// `admin_only`: site-wide numbers of an administrator screen.
				// `staff_permission` lets staff who have that screen see them.
				'instructors'   => array(
					'counter'          => array( __CLASS__, 'instructor_counts' ),
					'admin_only'       => true,
					'staff_permission' => 'academy.instructors',
				),
				'qa'            => array(
					'counter'    => array( __CLASS__, 'qa_counts' ),
					'capability' => 'manage_academy_instructor',
				),
				'withdraws'     => array(
					'counter'    => array( __CLASS__, 'withdraw_counts' ),
					'admin_only' => true,
				),
			)
		);
	}

	private function definition( $type ) {
		$types = self::types();
		return isset( $types[ $type ] ) ? $types[ $type ] : null;
	}

	public function permission_check( WP_REST_Request $request ) {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'unauthorized', __( 'Unauthorized.', 'academy' ), array( 'status' => 401 ) );
		}
		$definition = $this->definition( $request['type'] );
		if ( ! $definition ) {
			return new WP_Error( 'invalid_type', __( 'Unknown list.', 'academy' ), array( 'status' => 404 ) );
		}
		// Academy Pro grants manage_options to staff on this request, so
		// administrator-only counts have to rule staff out first.
		if ( ! empty( $definition['admin_only'] ) ) {
			if ( class_exists( '\AcademyProRolePermission\Permissions' ) && \AcademyProRolePermission\Permissions::is_staff_user() ) {
				$allowed = ! empty( $definition['staff_permission'] ) && current_user_can( $definition['staff_permission'] );
			} else {
				$allowed = current_user_can( 'manage_options' );
			}
			return $allowed ? true : new WP_Error( 'forbidden', __( 'You are not allowed to see these counts.', 'academy' ), array( 'status' => 403 ) );
		}
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}
		if ( ! empty( $definition['capability'] ) ) {
			return current_user_can( $definition['capability'] ) ? true : new WP_Error( 'forbidden', __( 'You are not allowed to see these counts.', 'academy' ), array( 'status' => 403 ) );
		}
		// Same access as the list itself.
		if ( 'lesson' === ( $definition['scope'] ?? '' ) ) {
			$allowed = current_user_can( 'manage_academy_instructor' );
		} else {
			$post_type_object = get_post_type_object( $definition['post_type'] );
			$allowed          = $post_type_object && current_user_can( $post_type_object->cap->edit_posts );
		}
		return $allowed ? true : new WP_Error( 'forbidden', __( 'You are not allowed to see these counts.', 'academy' ), array( 'status' => 403 ) );
	}

	public function get_counts( WP_REST_Request $request ) {
		$definition = $this->definition( $request['type'] );
		$scope      = $definition['scope'] ?? 'owner';

		if ( ! empty( $definition['counter'] ) && is_callable( $definition['counter'] ) ) {
			return new WP_REST_Response( call_user_func( $definition['counter'] ) );
		}

		// The front-end dashboard lists only the user's own rows, administrators
		// included, and asks for the same here.
		$own = (bool) $request->get_param( 'own' );

		$counts = 'lesson' === $scope
			? $this->lesson_counts( $own )
			: $this->post_counts( $definition['post_type'], $scope, $own );

		return new WP_REST_Response( $this->shape( $counts ) );
	}

	/**
	 * Whether the user may see rows of other authors. Only managers can: the
	 * list requests of everyone else are limited to their own rows, even when
	 * the role could edit others' posts, so the counts must be too.
	 */
	private function sees_all_rows() {
		return current_user_can( 'manage_options' ) || current_user_can( 'manage_academy_manager' );
	}

	/**
	 * Rows per post status for a post type, scoped like its list.
	 *
	 * @return array<string,int>
	 */
	private function post_counts( $post_type, $scope, $own = false ) {
		global $wpdb;

		$where  = array( 'post_type = %s', "post_status NOT IN ( 'auto-draft', 'inherit' )" );
		$values = array( $post_type );

		if ( 'none' !== $scope && ( $own || ! $this->sees_all_rows() ) ) {
			$user_id = get_current_user_id();
			if ( 'course' === $scope ) {
				// An instructor assigned to a course by an admin sees it like its author.
				$assigned = array_map( 'intval', (array) \Academy\Helper::get_assigned_courses_ids_by_instructor_id( $user_id ) );
				$where[]  = '( post_author = %d' . ( $assigned ? ' OR ID IN ( ' . implode( ',', $assigned ) . ' )' : '' ) . ' )';
			} else {
				$where[] = 'post_author = %d';
			}
			$values[] = $user_id;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- grouped tally; $where holds literal fragments and integer ids only.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_status, COUNT(*) AS total FROM {$wpdb->posts} WHERE " . implode( ' AND ', $where ) . ' GROUP BY post_status',
				$values
			),
			ARRAY_A
		);
		// phpcs:enable

		$counts = array();
		foreach ( (array) $rows as $row ) {
			$counts[ (string) $row['post_status'] ] = (int) $row['total'];
		}
		return $counts;
	}

	/**
	 * Lessons per status. They may live in a table or in posts, so the lesson
	 * API counts them, with the same author scoping as the lesson list.
	 *
	 * @return array<string,int>
	 */
	private function lesson_counts( $own = false ) {
		$author = ! $own && $this->sees_all_rows() ? null : get_current_user_id();
		$counts = array();
		foreach ( array( 'publish', 'draft', 'pending', 'private', 'trash' ) as $status ) {
			$counts[ $status ] = count( \Academy\Lesson\LessonApi\Lesson::get( 1, 1, $author, '', $status, true ) );
		}
		return $counts;
	}

	/**
	 * The tab counts the list tables expect: every status, and "all" (which
	 * leaves out the trash, like the "All" tab does).
	 *
	 * @param array<string,int> $counts Rows per post status.
	 * @return array<string,int>
	 */
	private function shape( $counts ) {
		$out = array();
		$all = 0;
		foreach ( array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ) as $status ) {
			$out[ $status ] = (int) ( $counts[ $status ] ?? 0 );
			if ( 'trash' !== $status ) {
				$all += $out[ $status ];
			}
		}
		$out['all'] = $all;
		return $out;
	}

	/**
	 * Instructors per approval status.
	 *
	 * @return array<string,int>
	 */
	public static function instructor_counts() {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- grouped tally over usermeta.
		$all  = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(DISTINCT user_id) FROM {$wpdb->usermeta} WHERE meta_key = %s", 'is_academy_instructor' )
		);
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT meta_value, COUNT(*) AS total FROM {$wpdb->usermeta} WHERE meta_key = %s GROUP BY meta_value", 'academy_instructor_status' ),
			ARRAY_A
		);
		// phpcs:enable
		$out = array(
			'all'      => $all,
			'approved' => 0,
			'pending'  => 0,
		);
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row['meta_value'] ] = (int) $row['total'];
		}
		return $out;
	}

	/**
	 * Payout (withdraw) requests per status.
	 *
	 * @return array<string,int>
	 */
	public static function withdraw_counts() {
		global $wpdb;
		$table = $wpdb->prefix . 'academy_withdraws';
		$out   = array(
			'all'      => 0,
			'approved' => 0,
			'pending'  => 0,
			'rejected' => 0,
		);
		$wpdb->suppress_errors( true );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- grouped tally; the table name is built from the prefix.
		$rows = $wpdb->get_results( "SELECT status, COUNT(*) AS total FROM {$table} GROUP BY status", ARRAY_A );
		// phpcs:enable
		$wpdb->suppress_errors( false );
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row['status'] ]  = (int) $row['total'];
			$out['all']                     += (int) $row['total'];
		}
		return $out;
	}

	/**
	 * Questions (not answers) per status, over the courses the user teaches.
	 *
	 * @return array<string,int>
	 */
	public static function qa_counts() {
		$args = array(
			'type'   => 'academy_qa',
			'parent' => 0,
			'count'  => true,
		);
		if ( ! current_user_can( 'manage_options' ) ) {
			$course_ids = (array) \Academy\Helper::get_assigned_courses_ids_by_instructor_id( get_current_user_id() );
			if ( empty( $course_ids ) ) {
				return array(
					'all'                => 0,
					'answered'           => 0,
					'waiting_for_answer' => 0,
				);
			}
			$args['post__in'] = $course_ids;
		}
		$out = array( 'all' => 0 );
		foreach ( array( 'answered', 'waiting_for_answer' ) as $status ) {
			$out[ $status ] = (int) get_comments( array_merge( $args, array( 'status' => $status ) ) );
			$out['all']    += $out[ $status ];
		}
		return $out;
	}
}

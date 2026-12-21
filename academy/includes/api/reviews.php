<?php
namespace Academy\API;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Comment;
use WP_Comment_Query;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Course reviews for the admin Courses → Reviews screen.
 *
 * A review is a comment of type `academy_courses` on a course, with its star
 * rating in the `academy_rating` comment meta.
 */
class Reviews extends WP_REST_Controller {

	const TYPE        = 'academy_courses';
	const RATING_META = 'academy_rating';

	public static function init() {
		$self            = new self();
		$self->namespace = ACADEMY_PLUGIN_SLUG . '/v1';
		$self->rest_base = 'reviews';
		add_action( 'rest_api_init', [ $self, 'register_routes' ] );
	}

	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_items' ],
					'permission_callback' => [ $this, 'permissions_check' ],
					'args'                => $this->get_collection_params(),
				],
			]
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/counts',
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_counts' ],
					'permission_callback' => [ $this, 'permissions_check' ],
				],
			]
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/bulk',
			[
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'bulk' ],
					'permission_callback' => [ $this, 'permissions_check' ],
					'args'                => [
						'ids'    => [
							'type'     => 'array',
							'items'    => [ 'type' => 'integer' ],
							'required' => true,
						],
						'action' => [
							'type'     => 'string',
							'enum'     => [ 'approve', 'hold', 'spam', 'trash', 'restore', 'delete' ],
							'required' => true,
						],
					],
				],
			]
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)',
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_item' ],
					'permission_callback' => [ $this, 'permissions_check' ],
				],
				[
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => [ $this, 'update_item' ],
					'permission_callback' => [ $this, 'permissions_check' ],
					'args'                => [
						'content' => [ 'type' => 'string' ],
						'rating'  => [
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 5,
						],
						'status'  => [
							'type' => 'string',
							'enum' => [ 'approve', 'hold', 'spam', 'trash', 'restore' ],
						],
					],
				],
				[
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => [ $this, 'delete_item' ],
					'permission_callback' => [ $this, 'permissions_check' ],
				],
			]
		);
	}

	/**
	 * Same capability as the Courses menu the screen lives under.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return true|WP_Error
	 */
	public function permissions_check( $request ) {
		if ( self::can_manage() ) {
			return true;
		}

		return new WP_Error(
			'rest_forbidden',
			esc_html__( 'Sorry, you are not allowed to manage course reviews.', 'academy' ),
			[ 'status' => rest_authorization_required_code() ]
		);
	}

	/**
	 * Whether the current user may manage course reviews: site administrators
	 * only. Academy Pro grants `manage_options` to staff for the length of an
	 * academy/v1 request, so that capability alone is not enough.
	 *
	 * @return bool
	 */
	public static function can_manage(): bool {
		if ( class_exists( '\AcademyProRolePermission\Permissions' ) && \AcademyProRolePermission\Permissions::is_staff_user() ) {
			return false;
		}

		return current_user_can( 'manage_options' );
	}

	public function get_collection_params() {
		return [
			'page'     => [
				'type'    => 'integer',
				'default' => 1,
				'minimum' => 1,
			],
			'per_page' => [
				'type'    => 'integer',
				'default' => 10,
				'minimum' => 1,
				'maximum' => 100,
			],
			'search'   => [ 'type' => 'string' ],
			'status'   => [
				'type'    => 'string',
				'default' => 'all',
				'enum'    => [ 'all', 'approve', 'hold', 'spam', 'trash' ],
			],
			'course'   => [
				'type'    => 'integer',
				'default' => 0,
			],
			'rating'   => [
				'type'    => 'integer',
				'default' => 0,
				'minimum' => 0,
				'maximum' => 5,
			],
		];
	}

	public function get_items( $request ) {
		$per_page = (int) $request->get_param( 'per_page' );
		$page     = (int) $request->get_param( 'page' );

		$args = [
			'type'    => self::TYPE,
			'status'  => $request->get_param( 'status' ),
			'number'  => $per_page,
			'offset'  => ( $page - 1 ) * $per_page,
			'orderby' => 'comment_date_gmt',
			'order'   => 'DESC',
		];

		$search = trim( (string) $request->get_param( 'search' ) );
		if ( '' !== $search ) {
			$args['search'] = $search;
		}

		$course = (int) $request->get_param( 'course' );
		if ( $course ) {
			$args['post_id'] = $course;
		}

		$rating = (int) $request->get_param( 'rating' );
		if ( $rating ) {
			$args['meta_query'] = [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin list filter.
				[
					'key'   => self::RATING_META,
					'value' => $rating,
				],
			];
		}

		$comments = ( new WP_Comment_Query() )->query( $args );

		$count_args          = $args;
		$count_args['count'] = true;
		unset( $count_args['number'], $count_args['offset'] );
		$total = (int) ( new WP_Comment_Query() )->query( $count_args );

		$response = new WP_REST_Response( array_map( [ $this, 'prepare_review' ], $comments ) );
		$response->header( 'X-WP-Total', $total );
		$response->header( 'X-WP-TotalPages', (int) ceil( $total / $per_page ) );

		return $response;
	}

	/**
	 * Number of reviews in each status tab.
	 *
	 * @param \WP_REST_Request $request Request.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_counts( $request ) {
		$counts = [];
		foreach ( [ 'all', 'approve', 'hold', 'spam', 'trash' ] as $status ) {
			$counts[ $status ] = (int) get_comments(
				[
					'type'   => self::TYPE,
					'status' => $status,
					'count'  => true,
				]
			);
		}

		return rest_ensure_response( $counts );
	}

	public function get_item( $request ) {
		$review = $this->find_review( (int) $request['id'] );
		if ( is_wp_error( $review ) ) {
			return $review;
		}

		return rest_ensure_response( $this->prepare_review( $review ) );
	}

	public function update_item( $request ) {
		$review = $this->find_review( (int) $request['id'] );
		if ( is_wp_error( $review ) ) {
			return $review;
		}

		$id = (int) $review->comment_ID;

		if ( null !== $request->get_param( 'content' ) ) {
			$content = trim( wp_kses_post( (string) $request->get_param( 'content' ) ) );
			if ( '' === $content ) {
				return new WP_Error( 'academy_review_empty', __( 'The review cannot be empty.', 'academy' ), [ 'status' => 400 ] );
			}
			$updated = wp_update_comment(
				[
					'comment_ID'      => $id,
					// wp_update_comment() unslashes what it is given.
					'comment_content' => wp_slash( $content ),
				],
				true
			);
			if ( is_wp_error( $updated ) ) {
				return $updated;
			}
		}

		if ( null !== $request->get_param( 'rating' ) ) {
			update_comment_meta( $id, self::RATING_META, (int) $request->get_param( 'rating' ) );
		}

		if ( null !== $request->get_param( 'status' ) ) {
			$this->apply_status( $review, (string) $request->get_param( 'status' ) );
		}

		return rest_ensure_response( $this->prepare_review( get_comment( $id ) ) );
	}

	public function delete_item( $request ) {
		$review = $this->find_review( (int) $request['id'] );
		if ( is_wp_error( $review ) ) {
			return $review;
		}

		$previous = $this->prepare_review( $review );

		if ( ! wp_delete_comment( (int) $review->comment_ID, true ) ) {
			return new WP_Error( 'academy_review_delete_failed', __( 'Could not delete the review.', 'academy' ), [ 'status' => 500 ] );
		}

		return rest_ensure_response(
			[
				'deleted'  => true,
				'previous' => $previous,
			]
		);
	}

	public function bulk( $request ) {
		$ids    = array_slice( array_unique( array_filter( array_map( 'absint', (array) $request->get_param( 'ids' ) ) ) ), 0, 500 );
		$action = (string) $request->get_param( 'action' );
		$done   = 0;

		foreach ( $ids as $id ) {
			$review = $this->find_review( $id );
			if ( is_wp_error( $review ) ) {
				continue;
			}

			if ( 'delete' === $action ) {
				$ok = (bool) wp_delete_comment( $id, true );
			} else {
				$ok = $this->apply_status( $review, $action );
			}

			if ( $ok ) {
				++$done;
			}
		}

		return rest_ensure_response(
			[
				'done'    => $done,
				'skipped' => count( $ids ) - $done,
			]
		);
	}

	/**
	 * Move a review to a status. Restore takes it out of trash or spam back to
	 * the status it had before.
	 *
	 * @param WP_Comment $review Review.
	 * @param string     $status approve | hold | spam | trash | restore.
	 *
	 * @return bool Whether it worked.
	 */
	protected function apply_status( WP_Comment $review, string $status ): bool {
		$id = (int) $review->comment_ID;

		switch ( $status ) {
			case 'trash':
				return (bool) wp_trash_comment( $id );
			case 'spam':
				return (bool) wp_spam_comment( $id );
			case 'restore':
				if ( 'trash' === $review->comment_approved ) {
					return (bool) wp_untrash_comment( $id );
				}
				if ( 'spam' === $review->comment_approved ) {
					return (bool) wp_unspam_comment( $id );
				}
				return true;
			case 'approve':
			case 'hold':
				return ! is_wp_error( wp_set_comment_status( $id, $status, true ) );
		}

		return false;
	}

	/**
	 * A course review by id.
	 *
	 * @param int $id Comment id.
	 *
	 * @return WP_Comment|WP_Error
	 */
	protected function find_review( int $id ) {
		$review = $id ? get_comment( $id ) : null;

		if ( ! $review instanceof WP_Comment || self::TYPE !== $review->comment_type ) {
			return new WP_Error( 'academy_review_not_found', __( 'Review not found.', 'academy' ), [ 'status' => 404 ] );
		}

		return $review;
	}

	protected function prepare_review( WP_Comment $comment ): array {
		$course = get_post( (int) $comment->comment_post_ID );

		switch ( (string) $comment->comment_approved ) {
			case '1':
				$status = 'approve';
				break;
			case 'spam':
				$status = 'spam';
				break;
			case 'trash':
				$status = 'trash';
				break;
			default:
				$status = 'hold';
		}

		return [
			'id'           => (int) $comment->comment_ID,
			'course_id'    => (int) $comment->comment_post_ID,
			'course_title' => $course ? \Academy\Helper::decode_title_text( get_the_title( $course ), ENT_QUOTES, 'UTF-8' ) : '',
			'course_link'  => $course ? get_permalink( $course ) : '',
			'user_id'      => (int) $comment->user_id,
			'author'       => $comment->comment_author,
			'email'        => $comment->comment_author_email,
			'avatar'       => get_avatar_url( $comment, [ 'size' => 64 ] ),
			'content'      => $comment->comment_content,
			'rating'       => (int) get_comment_meta( (int) $comment->comment_ID, self::RATING_META, true ),
			'status'       => $status,
			'date'         => mysql_to_rfc3339( $comment->comment_date ),
		];
	}
}

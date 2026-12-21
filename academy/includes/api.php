<?php
namespace Academy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class API {

	public static function init() {
		$self = new self();
		API\Course::init();
		API\Settings::init();
		API\SettingsLog::init();
		API\CourseDesign::init();
		API\GettingStarted::init();
		API\Lessons::init();
		API\QuestionAnswer::init();
		API\CourseFilterHandler::init();
		API\Auth::init();
		API\AttachmentDownloads::init();
		API\Reviews::init();
		API\StatusCounts::init();
		add_action( 'rest_after_insert_academy_courses', array( $self, 'course_instructor_meta_data_save' ), 10, 2 );
		add_action( 'rest_prepare_academy_courses', [ $self, 'add_custom_meta_in_courses' ], 11, 2 );
		// Course bundles share the same multi-instructor assignment.
		add_action( 'rest_api_init', array( $self, 'register_course_instructor_ids_field' ) );
		add_action( 'rest_after_insert_alms_course_bundle', array( $self, 'course_instructor_meta_data_save' ), 10, 2 );
	}
	/**
	 * Every instructor of a course (author and co-instructors), for the bulk
	 * edit grid. Only sent with context=edit.
	 */
	public function register_course_instructor_ids_field() {
		register_rest_field(
			'academy_courses',
			'academy_instructor_ids',
			array(
				'get_callback' => function ( $course ) {
					return array_map(
						'intval',
						get_users(
							array(
								'meta_key'   => 'academy_instructor_course_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
								'meta_value' => $course['id'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
								'fields'     => 'ID',
							)
						)
					);
				},
				'schema'       => array(
					'type'     => 'array',
					'items'    => array( 'type' => 'integer' ),
					'context'  => array( 'edit' ),
					'readonly' => true,
				),
			)
		);
	}

	public function course_instructor_meta_data_save( $post, $request ) {
		$params = $request->get_params();
		// make author as instructor
		$author = absint( $params['author'] ?? 0 );
		if ( $author && ! \Academy\Helper::has_user_meta_exists( $author, 'academy_instructor_course_id', $post->ID ) ) {
			add_user_meta( $author, 'academy_instructor_course_id', $post->ID );
		}
		// mark as sub instructor
		if ( isset( $params['instructors'] ) && is_array( $params['instructors'] ) ) {
			foreach ( $params['instructors'] as $author_id ) {

				if ( $author === (int) $author_id ) {
					continue;
				}

				if ( ! \Academy\Helper::has_user_meta_exists( (int) $author_id, 'academy_instructor_course_id', $post->ID ) ) {
					add_user_meta( (int) $author_id, 'academy_instructor_course_id', $post->ID );
				}
			}
		}
	}

	public function add_custom_meta_in_courses( $response, $post ) {
		$is_enrolled = false;
		if ( \Academy\Helper::is_enrolled( $post->ID, get_current_user_id() ) ) {
			$is_enrolled = true;
		}
		$response->data['meta']['is_academy_course_enrolled'] = $is_enrolled;
		return $response;
	}
}

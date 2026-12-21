<?php
namespace Academy\Ajax;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Academy\Classes\Sanitizer;
use Academy\Classes\AbstractAjaxHandler;

class Student extends AbstractAjaxHandler {
	public function __construct() {
		$this->actions = array(
			'get_enrolled_students' => array(
				'callback' => array( $this, 'get_enrolled_students' ),
				'capability' => 'manage_academy_instructor'
			),
			'get_all_students' => array(
				'callback' => array( $this, 'get_all_students' ),
				'payload'  => array(
					'page' => 'integer',
					'per_page' => 'integer',
					'search' => 'string',
					'course_id' => 'integer',
					'date_from' => 'string',
					'date_to' => 'string',
				),
			),
			'remove_student' => array(
				'callback' => array( $this, 'remove_student' ),
				'payload'  => array(
					'student_id' => 'integer',
				),
			),
			'frontend/get_students' => array(
				'callback' => array( $this, 'get_students' ),
				'payload'  => array(
					'page' => 'integer',
					'per_page' => 'integer',
					'search' => 'string',
					'course_id' => 'integer',
					'date_from' => 'string',
					'date_to' => 'string',
				),
				'capability' => 'manage_academy_instructor'
			),
			'update_enrollment_status' => array(
				'callback' => array( $this, 'update_enrollment_status' ),
				'payload'  => array(
					'course_id' => 'integer',
					'enrolled_id' => 'integer',
					'student_id' => 'integer',
					'status' => 'string',
				),
				'capability' => 'manage_academy_instructor',
			)
		);
	}

	public function get_enrolled_students() {
		$total_enrolled_students = \Academy\Helper::get_total_number_of_students();
		wp_send_json_success( array( 'total_enrolled_students' => $total_enrolled_students ) );
	}

	public function get_all_students( $payload_data ) {
		$payload = Sanitizer::sanitize_payload([
			'page' => 'integer',
			'per_page' => 'integer',
			'search' => 'string',
			'course_id' => 'integer',
			'date_from' => 'string',
			'date_to' => 'string',
		], $payload_data );

		$page      = ( isset( $payload['page'] ) ? $payload['page'] : 1 );
		$per_page  = ( isset( $payload['per_page'] ) ? $payload['per_page'] : 10 );
		$search    = ( isset( $payload['search'] ) ? $payload['search'] : '' );
		$course_id = ( isset( $payload['course_id'] ) ? $payload['course_id'] : 0 );
		$offset    = ( $page - 1 ) * $per_page;

		// A search keyword or a course filter narrows the set, so the total the
		// list paginates against has to reflect that filter, not the site-wide
		// student count.
		$date_from = isset( $payload['date_from'] ) ? sanitize_text_field( str_replace( 'T', ' ', $payload['date_from'] ) ) : '';
		$date_to   = isset( $payload['date_to'] ) ? sanitize_text_field( str_replace( 'T', ' ', $payload['date_to'] ) ) : '';

		if ( $course_id || '' !== $search || $date_from || $date_to ) {
			$total_students = \Academy\Helper::get_all_students_count( $search, $course_id, $date_from, $date_to );
		} else {
			$Analytics      = new \Academy\Classes\Analytics();
			$total_students = $Analytics->get_total_number_of_students();
		}

		// Set the x-wp-total header
		header( 'x-wp-total: ' . $total_students );

		$students = \Academy\Helper::get_all_students( $offset, $per_page, $search, $course_id, $date_from, $date_to );
		$students = \Academy\Helper::prepare_get_all_students_response( $students );
		wp_send_json_success( $students );
		wp_die();
	}

	public function remove_student( $payload_data ) {
		$payload = Sanitizer::sanitize_payload([
			'student_id' => 'integer',
		], $payload_data );

		$student_id       = ( isset( $payload['student_id'] ) ? $payload['student_id'] : 0 );
		$enrolled_courses = \Academy\Helper::get_enrolled_courses_ids_by_user( $student_id );

		if ( get_current_user_id() === $student_id ) {
			wp_send_json_error( __( 'Sorry, You can\'t remove yourself.', 'academy' ) );
		} elseif ( count( $enrolled_courses ) ) {
			wp_send_json_error( __( 'Sorry, You need to cancel all enrollment before remove student', 'academy' ) );
		}

		$has_removed = \Academy\Helper::remove_student( $student_id );
		if ( $has_removed ) {
			wp_send_json_success( $student_id );
		}
		wp_send_json_error( __( 'Something Wrong! Try again', 'academy' ) );
	}

	/**
	 * Narrow an instructor's students by a course they are enrolled in and a
	 * registered date range (the frontend list's filter).
	 *
	 * @param int[]  $student_ids Student ids of the instructor.
	 * @param array  $payload     Request payload.
	 * @return int[]
	 */
	private function filter_student_ids( $student_ids, $payload ) {
		global $wpdb;
		$student_ids = array_values( array_unique( array_map( 'intval', $student_ids ) ) );
		$course_id   = isset( $payload['course_id'] ) ? (int) $payload['course_id'] : 0;
		$date_from   = isset( $payload['date_from'] ) ? sanitize_text_field( str_replace( 'T', ' ', $payload['date_from'] ) ) : '';
		$date_to     = isset( $payload['date_to'] ) ? sanitize_text_field( str_replace( 'T', ' ', $payload['date_to'] ) ) : '';
		if ( ! $student_ids || ( ! $course_id && ! $date_from && ! $date_to ) ) {
			return $student_ids;
		}

		$in = implode( ',', $student_ids ); // Integers only.

		if ( $course_id ) {
			// Enrollment in someone else's course is not this instructor's to see.
			// The student list counts the course author too, so the filter has to.
			if ( ! current_user_can( 'manage_options' )
				&& ! \Academy\Helper::is_instructor_of_this_course( get_current_user_id(), $course_id )
				&& get_current_user_id() !== (int) get_post_field( 'post_author', $course_id ) ) {
				return array();
			}
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in holds integer ids only.
			$enrolled = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT post_author FROM {$wpdb->posts} WHERE post_type = %s AND post_parent = %d AND post_author IN ( {$in} )",
					'academy_enrolled',
					$course_id
				)
			);
			// phpcs:enable
			$student_ids = array_values( array_intersect( $student_ids, array_map( 'intval', $enrolled ) ) );
			if ( ! $student_ids ) {
				return array();
			}
			$in = implode( ',', $student_ids );
		}

		if ( $date_from || $date_to ) {
			$where  = array();
			$values = array();
			if ( $date_from ) {
				$where[]  = 'user_registered >= %s';
				$values[] = $date_from;
			}
			if ( $date_to ) {
				$where[]  = 'user_registered <= %s';
				$values[] = $date_to;
			}
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- $in holds integer ids only; the date conditions are literals with placeholders.
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->users} WHERE ID IN ( {$in} ) AND " . implode( ' AND ', $where ),
					$values
				)
			);
			// phpcs:enable
			$student_ids = array_values( array_intersect( $student_ids, array_map( 'intval', $ids ) ) );
		}

		return $student_ids;
	}

	public function get_students( $payload_data ) {
		$payload = Sanitizer::sanitize_payload([
			'page' => 'integer',
			'per_page' => 'integer',
			'search' => 'string',
			'course_id' => 'integer',
			'date_from' => 'string',
			'date_to' => 'string',
		], $payload_data );

		$page     = ( isset( $payload['page'] ) ? $payload['page'] : 1 );
		$per_page = ( isset( $payload['per_page'] ) ? $payload['per_page'] : 10 );
		$search   = ( isset( $payload['search'] ) ? $payload['search'] : '' );
		$offset   = ( $page - 1 ) * $per_page;

		$student_ids = \Academy\Helper::get_total_students_by_instructor( get_current_user_id(), $offset, $per_page, $search );
		$student_ids = $this->filter_student_ids( (array) $student_ids, $payload );
		$student_data = \Academy\Helper::prepare_get_all_students_response( $student_ids, get_current_user_id() );
		// Set the x-wp-total header
		header( 'x-wp-total: ' . count( $student_ids ) );

		if ( $search ) {
			$results = array_filter( $student_data, function ( $student ) use ( $search ) {
				return stripos( $student->display_name, $search ) !== false;
			});
			// Always an array: a search that matches nobody must return an empty list.
			$data = array_values( $results );
			wp_send_json_success( array_slice( $data, $offset, $per_page ) );
		}
		wp_send_json_success( array_slice( $student_data, $offset, $per_page ) );
	}

	public static function update_enrollment_status( $payload_data ) {
		$payload = Sanitizer::sanitize_payload([
			'course_id' => 'integer',
			'enrolled_id' => 'integer',
			'student_id' => 'integer',
			'status' => 'string',
		], $payload_data );

		$course_id = $payload['course_id'] ?? 0;
		$enrolled_id = $payload['enrolled_id'] ?? 0;
		$student_id = $payload['student_id'] ?? 0;
		$status = $payload['status'] ?? '';
		$updated_status = 'approved' === $status ? 'completed' : $status;
		if ( ! $course_id || ! $student_id || ! $enrolled_id ) {
			wp_send_json_error( __( 'Course ID, Enrolled ID and Student ID is Required', 'academy' ) );
		}

		// Only a real enrollment status: it becomes the status of the enrollment post.
		if ( ! in_array( $updated_status, \Academy\Helper::enrollment_statuses(), true ) ) {
			wp_send_json_error( __( 'Invalid enrollment status.', 'academy' ) );
		}

		// The 'manage_academy_instructor' capability alone doesn't scope this to
		// the caller's own courses — without an ownership check, any instructor
		// could change enrollment status for any other instructor's students.
		if ( ! current_user_can( 'manage_options' ) && ! \Academy\Helper::is_instructor_of_this_course( get_current_user_id(), $course_id ) ) {
			wp_send_json_error( __( 'Sorry, you are not allowed to manage enrollments for this course.', 'academy' ) );
		}

		$is_updated = \Academy\Helper::update_enrollment_status( $course_id, $enrolled_id, $student_id, $updated_status );
		if ( $is_updated ) {
			wp_send_json_success( __( 'Successfully change Enrollment status!', 'academy' ) );
		}
		wp_send_json_error( __( 'Failed: Enrollment status was not changed.', 'academy' ) );
	}
}

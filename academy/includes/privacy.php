<?php
namespace Academy;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Integrates Academy with the WordPress privacy tools (GDPR Art. 15 / Art. 17):
 * Tools > Export Personal Data, Tools > Erase Personal Data, the privacy policy
 * guide, and cleanup when a user account is deleted.
 *
 * Addons (and Academy Pro) extend it with:
 *  - filter `academy/privacy/export_groups`  ( array $groups, int $user_id, string $email )
 *  - filter `academy/privacy/erase_tables`   ( array $tables ) table name without prefix => user column(s)
 *  - action `academy/privacy/erase_user_data` ( int $user_id )
 *  - filter `academy/privacy/erased_items`   ( int $count, int $user_id ) add the number of items an addon removed
 *  - filter `academy/privacy/retained_notes` ( array $notes, int $user_id ) messages about data kept on erase
 *  - filter `academy/privacy/policy_content` ( string $html )
 */
class Privacy {

	const COMMENT_TYPES = array(
		'academy_qa'       => 'Course questions',
		'academy_courses'  => 'Course reviews',
		'course_completed' => 'Course completions',
	);

	/**
	 * Profile and preference user meta removed on erase (not progress).
	 */
	const ERASE_USER_META = array(
		'academy_phone_number',
		'academy_profile_bio',
		'academy_profile_designation',
		'academy_profile_photo',
		'academy_cover_photo',
		'academy_youtube_api_key',
		'academy_course_wishlist',
		// Saved payout details of an instructor.
		'academy_instructor_withdraw_bank_acocunt_name',
		'academy_instructor_withdraw_bank_acocunt_number',
		'academy_instructor_withdraw_bank_iban',
		'academy_instructor_withdraw_bank_name',
		'academy_instructor_withdraw_bank_swiftcode',
		'academy_instructor_withdraw_echeck_address',
		'academy_instructor_withdraw_paypal_email',
	);

	/**
	 * Substrings of user meta keys that hold credentials. They are erased but never
	 * exported: the export is a downloadable file sent by link, so it must not carry secrets.
	 */
	const SECRET_META_MARKERS = array( 'api_key', 'token', 'secret', 'password', 'nonce', 'hash', 'session' );

	/**
	 * Tables whose rows are exported but kept on erase (financial records).
	 */
	const RETAINED_TABLES = array(
		'academy_earnings'  => 'user_id',
		'academy_withdraws' => 'user_id',
	);

	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'add_policy_content' ) );
		add_action( 'delete_user', array( __CLASS__, 'erase_user_data' ) );
		add_filter( 'academy/templates/frontend-dashboard/settings-content-menu', array( __CLASS__, 'add_dashboard_tab' ) );
	}

	/**
	 * Student dashboard: a Privacy tab next to Profile and Reset Password.
	 *
	 * @param array $menu Tabs, slug => label.
	 * @return array
	 */
	public static function add_dashboard_tab( $menu ) {
		$menu['privacy'] = __( 'Privacy', 'academy' );
		return $menu;
	}

	/**
	 * What a student can ask for on the dashboard, and the WordPress request type behind it.
	 */
	public static function request_types() {
		return array(
			'export' => 'export_personal_data',
			'erase'  => 'remove_personal_data',
		);
	}

	/**
	 * The user's open (not yet completed) request of a type, if any.
	 *
	 * @param \WP_User $user  User.
	 * @param string  $action WordPress request type.
	 * @return int|false Request ID.
	 */
	public static function open_request( $user, $action ) {
		$requests = get_posts(
			array(
				'post_type'      => 'user_request',
				'post_status'    => array( 'request-pending', 'request-confirmed' ),
				'name'           => $action,
				'title'          => $user->user_email,
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		return $requests ? (int) $requests[0] : false;
	}

	/**
	 * Whether a request is still waiting for the student's email confirmation
	 * but its link has expired (core invalidates it after a day), so it can
	 * only be fixed by sending a new email.
	 *
	 * @param int $request_id Request ID.
	 * @return bool
	 */
	public static function confirmation_expired( $request_id ) {
		if ( 'request-pending' !== get_post_status( $request_id ) ) {
			return false;
		}
		/** This filter is documented in wp-includes/user.php */
		$expiration = (int) apply_filters( 'user_request_key_expiration', DAY_IN_SECONDS );
		$sent       = (int) strtotime( get_post_field( 'post_modified_gmt', $request_id ) . ' UTC' );
		return $sent > 0 && ( time() - $sent ) > $expiration;
	}

	/**
	 * The user's latest finished data export whose file can still be downloaded.
	 *
	 * An administrator completes an export by sending the link by email, which
	 * moves the request to "completed". The file is deleted after
	 * `wp_privacy_export_expiration`, so the student can be told the export is
	 * ready until then. The link itself is only in the email.
	 *
	 * @param \WP_User $user User.
	 * @return array|false array( 'expires' => timestamp ) or false.
	 */
	public static function ready_export( $user ) {
		$requests = get_posts(
			array(
				'post_type'      => 'user_request',
				'post_status'    => 'request-completed',
				'name'           => 'export_personal_data',
				'title'          => $user->user_email,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		if ( ! $requests ) {
			return false;
		}
		$file = get_post_meta( $requests[0], '_export_file_name', true );
		if ( ! $file ) {
			return false;
		}
		$path = trailingslashit( wp_privacy_exports_dir() ) . basename( $file );
		if ( ! file_exists( $path ) ) {
			return false;
		}
		/** This filter is documented in wp-includes/functions.php */
		$expiration = (int) apply_filters( 'wp_privacy_export_expiration', 3 * DAY_IN_SECONDS );
		$expires    = (int) filemtime( $path ) + $expiration;
		return $expires > time() ? array( 'expires' => $expires ) : false;
	}

	/**
	 * Dashboard form: the student asks to download or erase their data.
	 *
	 * This uses WordPress's own privacy requests. WordPress emails the student
	 * a link to confirm it, then it appears in Tools > Export/Erase Personal
	 * Data for an administrator to carry out.
	 *
	 * @param array $payload Request fields.
	 */
	public static function handle_request( $payload ) {
		$user   = wp_get_current_user();
		$type   = isset( $payload['privacy_action'] ) ? $payload['privacy_action'] : '';
		$types  = self::request_types();
		$result = 'error';

		if ( $user->exists() && isset( $types[ $type ] ) ) {
			$action = $types[ $type ];
			if ( 'erase' === $type && user_can( $user, 'manage_options' ) ) {
				// Never offer to erase an administrator from the front end.
				$result = 'forbidden';
			} elseif ( self::open_request( $user, $action ) ) {
				$open = self::open_request( $user, $action );
				if ( self::confirmation_expired( $open ) && true === wp_send_user_request( $open ) ) {
					// The old link expired: send a new confirmation email for the same request.
					$result = 'sent';
				} else {
					$result = 'exists';
				}
			} else {
				$request_id = wp_create_user_request( $user->user_email, $action );
				if ( ! is_wp_error( $request_id ) ) {
					if ( true === wp_send_user_request( $request_id ) ) {
						$result = 'sent';
					} else {
						// The email did not go out: drop the request so the student can try again.
						wp_delete_post( $request_id, true );
					}
				}
			}
		}

		$url = add_query_arg( 'academy_privacy', $result, \Academy\Helper::get_frontend_dashboard_endpoint_url( 'privacy' ) );
		wp_safe_redirect( $url );
		exit;
	}

	public static function register_exporter( $exporters ) {
		$exporters['academy-lms'] = array(
			'exporter_friendly_name' => __( 'Academy LMS', 'academy' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	public static function register_eraser( $erasers ) {
		$erasers['academy-lms'] = array(
			'eraser_friendly_name' => __( 'Academy LMS', 'academy' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Tables (no prefix) and the user column(s) holding personal data.
	 * Tables of inactive addons are skipped automatically.
	 */
	public static function erase_tables() {
		return apply_filters(
			'academy/privacy/erase_tables',
			array(
				'academy_notes'                => array( 'user_id' ),
				'academy_quiz_attempt_answers' => array( 'user_id' ),
				'academy_quiz_attempts'        => array( 'user_id' ),
				'academy_attachment_downloads' => array( 'user_id' ),
				'academy_guardian_map'         => array( 'student_id', 'guardian_id' ),
			)
		);
	}

	private static function table_exists( $table ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table;
	}

	/**
	 * All rows of $table where any of $columns equals the user.
	 *
	 * @param string   $table   Table name without prefix.
	 * @param string[] $columns User columns.
	 * @param int      $user_id User ID.
	 * @return array
	 */
	public static function user_rows( $table, $columns, $user_id ) {
		global $wpdb;
		$table = $wpdb->prefix . $table;
		if ( ! self::table_exists( $table ) ) {
			return array();
		}
		$where = array();
		foreach ( (array) $columns as $column ) {
			$where[] = '`' . esc_sql( $column ) . '` = %d';
		}
		$sql = "SELECT * FROM `{$table}` WHERE " . implode( ' OR ', $where ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		return (array) $wpdb->get_results( $wpdb->prepare( $sql, array_fill( 0, count( $where ), (int) $user_id ) ), ARRAY_A );
	}

	/**
	 * A readable label for a table column, e.g. attempt_started_at => Attempt started at.
	 *
	 * @param string $column Column name.
	 * @return string
	 */
	public static function column_label( $column ) {
		$label = trim( str_replace( '_', ' ', preg_replace( '/_id$/', '', (string) $column ) ) );
		if ( '' === $label ) {
			$label = (string) $column;
		}
		return apply_filters( 'academy/privacy/column_label', ucfirst( strtolower( $label ) ), $column );
	}

	/**
	 * Build one export group from rows. $skip columns are dropped.
	 *
	 * @param string   $group_id  Export group ID.
	 * @param string   $label     Group label.
	 * @param array    $rows      Table rows.
	 * @param string   $id_column Row ID column.
	 * @param string[] $skip      Columns to omit.
	 * @return array
	 */
	public static function group_from_rows( $group_id, $label, $rows, $id_column, $skip = array() ) {
		$items = array();
		foreach ( $rows as $i => $row ) {
			$data = array();
			foreach ( $row as $key => $value ) {
				if ( in_array( $key, $skip, true ) || null === $value || '' === $value ) {
					continue;
				}
				$data[] = array(
					'name'  => self::column_label( $key ),
					'value' => is_scalar( $value ) ? (string) $value : wp_json_encode( $value ),
				);
			}
			$items[] = array(
				'group_id'    => $group_id,
				'group_label' => $label,
				'item_id'     => $group_id . '-' . ( $row[ $id_column ] ?? $i ),
				'data'        => $data,
			);
		}
		return $items;
	}

	/**
	 * Whether a user meta key holds a credential or device token that must stay out of the export.
	 *
	 * @param string $key Meta key.
	 * @return bool
	 */
	public static function is_secret_meta_key( $key ) {
		$markers = (array) apply_filters( 'academy/privacy/secret_meta_markers', self::SECRET_META_MARKERS );
		foreach ( $markers as $marker ) {
			if ( '' !== $marker && false !== stripos( $key, $marker ) ) {
				return true;
			}
		}
		return false;
	}

	public static function export( $email ) {
		$user  = get_user_by( 'email', $email );
		$items = array();
		if ( ! $user ) {
			return array(
				'data' => array(),
				'done' => true
			);
		}
		$uid = (int) $user->ID;

		// Enrolments.
		$enrolled = get_posts(
			array(
				'post_type'      => 'academy_enrolled',
				'post_status'    => 'any',
				'author'         => $uid,
				'posts_per_page' => -1,
				'no_found_rows'  => true,
			)
		);
		foreach ( $enrolled as $post ) {
			$items[] = array(
				'group_id'    => 'academy-enrolments',
				'group_label' => __( 'Academy enrolments', 'academy' ),
				'item_id'     => 'academy-enrolment-' . $post->ID,
				'data'        => array(
					array(
						'name' => __( 'Course', 'academy' ),
						'value' => get_the_title( $post->post_parent )
					),
					array(
						'name' => __( 'Status', 'academy' ),
						'value' => $post->post_status
					),
					array(
						'name' => __( 'Date', 'academy' ),
						'value' => $post->post_date
					),
				),
			);
		}//end foreach

		$tables = array(
			'academy-quiz-attempts' => array( __( 'Academy quiz attempts', 'academy' ), 'academy_quiz_attempts', array( 'user_id' ), 'attempt_id' ),
			'academy-quiz-answers'  => array( __( 'Academy quiz answers', 'academy' ), 'academy_quiz_attempt_answers', array( 'user_id' ), 'attempt_answer_id' ),
			'academy-notes'         => array( __( 'Academy notes', 'academy' ), 'academy_notes', array( 'user_id' ), 'id' ),
			'academy-downloads'     => array( __( 'Academy downloads', 'academy' ), 'academy_attachment_downloads', array( 'user_id' ), 'id' ),
			'academy-guardians'     => array( __( 'Academy parent/guardian links', 'academy' ), 'academy_guardian_map', array( 'student_id', 'guardian_id' ), 'id' ),
			// Instructor earnings and payout requests: exported only, never erased (financial records).
			'academy-earnings'      => array( __( 'Academy instructor earnings', 'academy' ), 'academy_earnings', array( 'user_id' ), 'ID' ),
			'academy-withdraws'     => array( __( 'Academy instructor payouts', 'academy' ), 'academy_withdraws', array( 'user_id' ), 'ID' ),
		);
		foreach ( $tables as $group_id => $t ) {
			$items = array_merge( $items, self::group_from_rows( $group_id, $t[0], self::user_rows( $t[1], $t[2], $uid ), $t[3] ) );
		}

		// Questions, reviews, completions.
		foreach ( self::COMMENT_TYPES as $type => $label ) {
			$comments = get_comments( array(
				'user_id' => $uid,
				'type' => $type,
				'status' => 'all'
			) );
			foreach ( $comments as $comment ) {
				// WordPress core already exports comments matched by the author email.
				if ( 0 === strcasecmp( (string) $comment->comment_author_email, $email ) ) {
					continue;
				}
				$items[] = array(
					'group_id'    => 'academy-' . $type,
					'group_label' => $label,
					'item_id'     => 'academy-comment-' . $comment->comment_ID,
					'data'        => array(
						array(
							'name' => __( 'Course', 'academy' ),
							'value' => get_the_title( $comment->comment_post_ID )
						),
						array(
							'name' => __( 'Content', 'academy' ),
							'value' => $comment->comment_content
						),
						array(
							'name' => __( 'Date', 'academy' ),
							'value' => $comment->comment_date
						),
					),
				);
			}//end foreach
		}//end foreach

		// Star ratings live in comment meta, which core's comment exporter does not include.
		$reviews = get_comments(
			array(
				'user_id' => $uid,
				'type'    => 'academy_courses',
				'status'  => 'all',
			)
		);
		foreach ( $reviews as $review ) {
			$rating = get_comment_meta( $review->comment_ID, 'academy_rating', true );
			if ( '' === $rating ) {
				continue;
			}
			$items[] = array(
				'group_id'    => 'academy-review-ratings',
				'group_label' => __( 'Academy review ratings', 'academy' ),
				'item_id'     => 'academy-review-rating-' . $review->comment_ID,
				'data'        => array(
					array(
						'name'  => __( 'Course', 'academy' ),
						'value' => get_the_title( $review->comment_post_ID ),
					),
					array(
						'name'  => __( 'Rating', 'academy' ),
						'value' => (string) $rating,
					),
				),
			);
		}

		// Other Academy user meta (progress etc.); device session keys carry a device token, so Pro exports them by value only.
		$meta_data = array();
		foreach ( get_user_meta( $uid ) as $key => $values ) {
			if ( 0 !== strpos( $key, 'academy_' ) || self::is_secret_meta_key( $key ) ) {
				continue;
			}
			if ( 'academy_course_wishlist' === $key ) {
				// One user meta row per saved course: list the course titles in one entry.
				$titles = array();
				foreach ( $values as $course_id ) {
					$title    = wp_specialchars_decode( get_the_title( (int) $course_id ), ENT_QUOTES );
					$titles[] = '' !== $title ? $title : '#' . (int) $course_id;
				}
				$meta_data[] = array(
					'name'  => __( 'Wishlist', 'academy' ),
					'value' => implode( ', ', $titles ),
				);
				continue;
			}
			foreach ( $values as $value ) {
				// get_user_meta() without a key returns serialized values as raw strings.
				$value       = maybe_unserialize( $value );
				$meta_data[] = array(
					'name'  => $key,
					'value' => is_scalar( $value ) ? (string) $value : wp_json_encode( $value ),
				);
			}
		}
		if ( $meta_data ) {
			$items[] = array(
				'group_id'    => 'academy-user-meta',
				'group_label' => __( 'Academy profile and progress', 'academy' ),
				'item_id'     => 'academy-user-meta-' . $uid,
				'data'        => $meta_data,
			);
		}

		// Courses and lessons the user wrote: titles only. The content is the site's and stays.
		$authored = get_posts(
			array(
				'post_type'      => 'academy_courses',
				'post_status'    => 'any',
				'author'         => $uid,
				'posts_per_page' => -1,
				'no_found_rows'  => true,
			)
		);
		foreach ( $authored as $post ) {
			$items[] = array(
				'group_id'    => 'academy-authored-courses',
				'group_label' => __( 'Academy courses you authored', 'academy' ),
				'item_id'     => 'academy-authored-course-' . $post->ID,
				'data'        => array(
					array(
						'name'  => __( 'Title', 'academy' ),
						'value' => wp_specialchars_decode( $post->post_title, ENT_QUOTES ),
					),
					array(
						'name'  => __( 'Status', 'academy' ),
						'value' => $post->post_status,
					),
					array(
						'name'  => __( 'Date', 'academy' ),
						'value' => $post->post_date,
					),
				),
			);
		}
		foreach ( self::user_rows( 'academy_lessons', array( 'lesson_author' ), $uid ) as $lesson ) {
			$items[] = array(
				'group_id'    => 'academy-authored-lessons',
				'group_label' => __( 'Academy lessons you authored', 'academy' ),
				'item_id'     => 'academy-authored-lesson-' . $lesson['ID'],
				'data'        => array(
					array(
						'name'  => __( 'Title', 'academy' ),
						'value' => wp_specialchars_decode( $lesson['lesson_title'], ENT_QUOTES ),
					),
					array(
						'name'  => __( 'Status', 'academy' ),
						'value' => $lesson['lesson_status'],
					),
					array(
						'name'  => __( 'Date', 'academy' ),
						'value' => (string) $lesson['lesson_date'],
					),
				),
			);
		}

		$items = apply_filters( 'academy/privacy/export_groups', $items, $uid, $email );
		return array(
			'data' => $items,
			'done' => true
		);
	}

	public static function erase( $email ) {
		$user = get_user_by( 'email', $email );
		if ( ! $user ) {
			return array(
				'items_removed' => false,
				'items_retained' => false,
				'messages' => array(),
				'done' => true
			);
		}
		// Notes about data kept on purpose, gathered before erasing.
		$messages = self::retained_notes( $user->ID );
		$removed  = self::erase_user_data( $user->ID );
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => ! empty( $messages ),
			'messages'       => $messages,
			'done'           => true,
		);
	}

	/**
	 * Messages for personal data that erase keeps, so the admin screen does not claim everything was removed.
	 *
	 * @param int $user_id User ID.
	 * @return string[]
	 */
	public static function retained_notes( $user_id ) {
		global $wpdb;
		$notes = array();
		foreach ( self::RETAINED_TABLES as $table => $column ) {
			$full = $wpdb->prefix . $table;
			if ( ! self::table_exists( $full ) ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$full}` WHERE `{$column}` = %d", $user_id ) ) > 0 ) {
				$notes[ $table ] = sprintf(
					/* translators: %s: table name */
					__( 'Instructor financial records (%s) were kept for accounting and tax purposes. Bank and payout account details were removed from them.', 'academy' ),
					$table
				);
			}
		}
		return array_values( (array) apply_filters( 'academy/privacy/retained_notes', $notes, $user_id ) );
	}

	/**
	 * Delete the user's rows and enrolments. Used by the eraser and on delete_user.
	 *
	 * @param int $user_id User ID.
	 * @return int Number of removed items.
	 */
	public static function erase_user_data( $user_id ) {
		global $wpdb;
		$user_id = (int) $user_id;
		$count   = 0;
		if ( $user_id <= 0 ) {
			return 0;
		}

		foreach ( self::erase_tables() as $table => $columns ) {
			$full = $wpdb->prefix . $table;
			if ( ! self::table_exists( $full ) ) {
				continue;
			}
			foreach ( (array) $columns as $column ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM `{$full}` WHERE `" . esc_sql( $column ) . '` = %d', $user_id ) );
				$count  += (int) $deleted;
			}
		}

		// Payout requests are kept (financial record), but the bank or PayPal details in them are not.
		$withdraws = $wpdb->prefix . 'academy_withdraws';
		if ( self::table_exists( $withdraws ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$count += (int) $wpdb->query( $wpdb->prepare( "UPDATE `{$withdraws}` SET method_data = '' WHERE user_id = %d AND method_data IS NOT NULL AND method_data <> ''", $user_id ) );
		}

		$enrolled = get_posts(
			array(
				'post_type'      => 'academy_enrolled',
				'post_status'    => 'any',
				'author'         => $user_id,
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		foreach ( $enrolled as $post_id ) {
			if ( wp_delete_post( $post_id, true ) ) {
				++$count;
			}
		}

		// Profile data and wishlist (one user meta row per saved course).
		foreach ( self::ERASE_USER_META as $meta_key ) {
			if ( metadata_exists( 'user', $user_id, $meta_key ) ) {
				delete_user_meta( $user_id, $meta_key );
				++$count;
			}
		}

		$count += self::anonymize_comments( $user_id );

		do_action( 'academy/privacy/erase_user_data', $user_id );
		// Addons add what they removed, so the eraser can report it.
		return (int) apply_filters( 'academy/privacy/erased_items', $count, $user_id );
	}

	/**
	 * Anonymise the user's questions, reviews and completions. The text stays (it is
	 * course content) but the name, email, IP, URL and user link are removed, the same
	 * way WordPress core does for an erase request. Needed on account deletion, where
	 * core leaves the comments untouched.
	 *
	 * @param int $user_id User ID.
	 * @return int Number of anonymised comments.
	 */
	public static function anonymize_comments( $user_id ) {
		$types = (array) apply_filters( 'academy/privacy/anonymize_comment_types', array_keys( self::COMMENT_TYPES ), $user_id );
		$count = 0;
		foreach ( $types as $type ) {
			$comments = get_comments(
				array(
					'user_id' => (int) $user_id,
					'type'    => $type,
					'status'  => 'all',
				)
			);
			foreach ( $comments as $comment ) {
				$fields = array(
					'comment_agent'        => '',
					'comment_author'       => wp_privacy_anonymize_data( 'text', $comment->comment_author ),
					'comment_author_email' => '',
					'comment_author_IP'    => wp_privacy_anonymize_data( 'ip', $comment->comment_author_IP ),
					'comment_author_url'   => '',
					'user_id'              => 0,
				);
				/** This filter is documented in wp-admin/includes/file.php */
				if ( true !== apply_filters( 'wp_anonymize_comment', true, $comment, $fields ) ) {
					// Another plugin vetoed it, as core's eraser lets it do.
					continue;
				}
				if ( wp_update_comment( array_merge( array( 'comment_ID' => (int) $comment->comment_ID ), $fields ) ) ) {
					++$count;
				}
			}
		}
		return $count;
	}

	public static function add_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$content  = '<h2>' . esc_html__( 'Academy LMS', 'academy' ) . '</h2>';
		$content .= '<p class="privacy-policy-tutorial">' . esc_html__( 'Suggested text. Review it and adjust the retention periods to your site.', 'academy' ) . '</p>';
		$content .= '<p>' . esc_html__( 'When you register as a student or enrol in a course, we store your enrolments, your course progress and completions, quiz attempts and answers, lesson notes, downloads of course files, notifications, and questions and reviews you post. Where the parent/guardian feature is used, we store the link between a guardian and a student.', 'academy' ) . '</p>';
		$content .= '<p>' . esc_html__( 'If the device limit is enabled, we store for each active login the device type, browser, approximate location and time of login.', 'academy' ) . '</p>';
		$content .= '<p>' . esc_html__( 'This data is kept while your account exists. When your account is deleted, or you request erasure, it is removed, except records we must keep, such as instructor earnings and payouts for accounting and tax purposes, and certificate verification records. [Adjust: add any longer retention required.]', 'academy' ) . '</p>';
		$content .= '<p>' . esc_html__( 'A data export file contains your data as of the day it was created. If you later ask for erasure, a copy you already downloaded is not changed, and the file on our server stays available until its link expires.', 'academy' ) . '</p>';
		wp_add_privacy_policy_content( 'Academy LMS', wp_kses_post( apply_filters( 'academy/privacy/policy_content', $content ) ) );
	}
}

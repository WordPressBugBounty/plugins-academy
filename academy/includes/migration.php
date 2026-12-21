<?php
namespace Academy;

use Academy\Admin\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Migration {

	/**
	 * Where the quiz attempt info repair keeps its position and counters. A
	 * separate option, as it is written after every window and the shared
	 * migrations option holds every other flag.
	 */
	const QUIZ_ATTEMPT_INFO_REPAIR_OPTION = 'academy_quiz_attempt_info_repair';

	public static function init() {
		$self = new self();
		add_action( 'admin_init', [ $self, 'run_migration' ] );
		add_action( 'academy_flatten_quiz_attempt_info', [ $self, 'run_nested_quiz_attempt_info_batch' ] );
	}

	public function run_migration() {
		$academy_version = get_option( 'academy_version' );

		// Migration for addon WooCommerce
		if ( version_compare( $academy_version, '2.0.7', '<=' ) && Helper::is_active_woocommerce() ) {
			$saved_addons = (array) json_decode( get_option( ACADEMY_ADDONS_SETTINGS_NAME ), true );
			$saved_addons['woocommerce'] = true;
			update_option( ACADEMY_ADDONS_SETTINGS_NAME, wp_json_encode( $saved_addons ) );
		}

		// Version-specific migrations
		$this->migrate_1_3_5( $academy_version );
		$this->migrate_1_4_0( $academy_version );
		$this->migrate_1_8_2( $academy_version );
		$this->migrate_1_9_0( $academy_version );
		$this->migrate_1_9_14( $academy_version );
		$this->migrate_2_3_1( $academy_version );

		// Quiz max question allowed
		if ( ! get_option( 'academy_quiz_question_max_allowed' ) ) {
			$this->migrate_3_3_2();
		}

		// Resume Mode quizzes can no longer use Random question order (no way
		// to keep a resumed attempt on the same sequence it started with) —
		// force any quiz already saved with that combination to Ascending.
		if ( ! Options::get( Options::MIGRATIONS, 'quiz_resume_random_order' ) ) {
			$this->migrate_lock_resume_random_order();
			Options::set( Options::MIGRATIONS, 'quiz_resume_random_order', true );
		}

		// Browser Lock moved from a site-wide setting to a per-quiz one: carry
		// the old value over to every existing quiz, once.
		if ( ! Options::get( Options::MIGRATIONS, 'quiz_browser_lock_per_quiz' ) ) {
			$this->migrate_quiz_browser_lock_per_quiz();
			Options::set( Options::MIGRATIONS, 'quiz_browser_lock_per_quiz', true );
		}

		// Until the global Browser Lock default was removed, every settings
		// save put `quiz_proctoring_browser_lock` back after the migration
		// above had dropped it. Nothing reads that key any more (quizzes use
		// their own `academy_quiz_browser_lock`), so just drop it, once.
		if ( ! Options::get( Options::MIGRATIONS, 'quiz_browser_lock_global_key_cleanup' ) ) {
			$this->remove_stale_quiz_browser_lock_setting();
			Options::set( Options::MIGRATIONS, 'quiz_browser_lock_global_key_cleanup', true );
		}

		// Gumlet's old DRM and watermark settings lost their fields but stayed
		// in the saved settings, where they still changed the video URL.
		if ( ! Options::get( Options::MIGRATIONS, 'gumlet_legacy_settings_cleanup' ) ) {
			$this->remove_legacy_gumlet_settings();
			Options::set( Options::MIGRATIONS, 'gumlet_legacy_settings_cleanup', true );
		}

		// Quiz Focus Mode default, decided once per site: on for a fresh
		// install (the Installer sets it, or here if this runs first), off
		// for a site upgrading from an earlier version so its quizzes keep
		// the classic view. add_option() never overwrites an existing value.
		add_option( 'academy_quiz_focus_mode_default', empty( $academy_version ) ? 1 : 0 );

		// Woo settings migration
		$this->migrate_woo_settings_3_3_6();

		// Move ChatGPT settings off models OpenAI has shut down.
		$this->migrate_retired_chatgpt_models();

		// Add-ons that start switched on.
		$this->enable_default_addons();

		// Add-ons are now switched off when a plugin they need is
		// deactivated; this catches the ones left on from before that, once.
		if ( ! Options::get( Options::MIGRATIONS, 'addons_missing_plugins_off' ) ) {
			\Academy\Addons::switch_off_addons_missing_plugins();
			Options::set( Options::MIGRATIONS, 'addons_missing_plugins_off', true );
		}

		// Save version number, flash role, and permalinks
		if ( ACADEMY_VERSION !== $academy_version ) {
			Settings::save_settings();

			// A fresh install has nothing "new" to show: record the About release
			// it starts at so Admin\Menu::maybe_redirect_about() skips it. Updates
			// are handled per user there (user meta), not by a shared flag.
			if ( empty( $academy_version ) ) {
				add_option( 'academy_about_baseline', \Academy\Admin\Menu::ABOUT_VERSION );
			}

			update_option( 'academy_version', ACADEMY_VERSION );
			update_option( 'academy_flash_role_management', true );
			\Academy\Helper::flush_rewrite_rules();
			$this->loco_translate_sync();
		}

		// Flash Role
		if ( get_option( 'academy_flash_role_management' ) ) {
			$installer = new \Academy\Installer();
			$installer->add_role();
			delete_option( 'academy_flash_role_management' );
		}

		// Lesson Gutenberg editor support for instructor
		if ( version_compare( $academy_version, '3.2.2', '>' ) ) {
			$role = get_role( 'manage_academy_instructor' );
			if ( $role ) {
				$role->add_cap( 'edit_academy_lessons' );
				$role->add_cap( 'edit_others_academy_lessons' );
			}
		}
		// Quiz table columns/keys (negative score, image, explanation, title
		// type, audio, AI feedback, attempt/question key) are kept in sync by
		// the Quizzes addon itself — see \AcademyQuizzes\Database::sync_schema().

		// create attachment downloads table
		if ( version_compare( $academy_version, '4.0.0', '<' ) ) {
			$this->migrate_create_attachment_downloads_table();
		}

		if ( version_compare( $academy_version, '3.9.0', '<=' ) && ! Options::get( Options::MIGRATIONS, 'admin_caps_390' ) ) {
			$this->grant_admin_academy_caps();
			Options::set( Options::MIGRATIONS, 'admin_caps_390', 'yes' );
		}

		// Students no longer get `edit_posts` (it let them create posts through the
		// REST API). The role is stored in the database, so existing sites keep
		// the old capability until it is removed here, once.
		if ( ! Options::get( Options::MIGRATIONS, 'student_no_edit_posts' ) ) {
			$student_role = get_role( 'academy_student' );
			if ( $student_role ) {
				$student_role->remove_cap( 'edit_posts' );
				Options::set( Options::MIGRATIONS, 'student_no_edit_posts', true );
			}
		}

		// Sites that switched "Instructor can publish course" on (or off) after
		// installing never had the role updated; bring it in line with the setting once.
		if ( ! Options::get( Options::MIGRATIONS, 'instructor_publish_cap_sync' ) ) {
			if ( get_role( 'academy_instructor' ) ) {
				\Academy\Classes\Role::sync_instructor_publish_cap();
				Options::set( Options::MIGRATIONS, 'instructor_publish_cap_sync', true );
			}
		}

		// Instructors no longer edit other people's certificates. The capability is
		// stored on the role, so existing sites lose it here, once.
		if ( ! Options::get( Options::MIGRATIONS, 'instructor_no_edit_others_certificates' ) ) {
			$instructor_role = get_role( 'academy_instructor' );
			if ( $instructor_role ) {
				$instructor_role->remove_cap( 'edit_others_academy_certificates' );
				$administrator_role = get_role( 'administrator' );
				if ( $administrator_role ) {
					$administrator_role->add_cap( 'edit_others_academy_certificates' );
				}
				Options::set( Options::MIGRATIONS, 'instructor_no_edit_others_certificates', true );
			}
		}

		// Give existing sites' untouched bundled default certificates the new
		// builder's tree, matching what a fresh install already ships with.
		if ( \Academy\Helper::get_addon_active_status( 'certificates' ) && ! Options::get( Options::MIGRATIONS, 'certificate_defaults_v2' ) ) {
			$this->migrate_certificate_default_designs();
			Options::set( Options::MIGRATIONS, 'certificate_defaults_v2', true );
		}

		// Saving instructor feedback used to bury an attempt's correct-answer
		// count and time. The repair walks the whole attempts table, so it runs
		// in the background in short, resumable batches instead of on this request.
		if ( current_user_can( 'manage_options' ) && \Academy\Helper::get_addon_active_status( 'quizzes' ) && ! Options::get( Options::MIGRATIONS, 'quiz_attempt_info_flattened' ) ) {
			if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
				// Nothing would run the scheduled event, so do a short batch here,
				// on a normal admin page only (not on AJAX or REST requests).
				if ( ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
					$this->run_nested_quiz_attempt_info_batch( 3 );
				}
			} elseif ( ! wp_next_scheduled( 'academy_flatten_quiz_attempt_info' ) ) {
				wp_schedule_single_event( time() + 5, 'academy_flatten_quiz_attempt_info' );
			}
		}
	}

	public function grant_admin_academy_caps() {
		$admin      = get_role( 'administrator' );
		$instructor = get_role( 'academy_instructor' );

		if ( ! $admin || ! $instructor ) {
			return;
		}

		// Add instructor capabilities to administrator if missing.
		foreach ( $instructor->capabilities as $cap => $granted ) {
			if ( ! $admin->has_cap( $cap ) ) {
				$admin->add_cap( $cap, $granted );
			}
		}

		// Remove academy_instructor role from administrators.
		$users = get_users(
			[
				'role'   => 'administrator',
				'fields' => [ 'ID' ],
			]
		);

		foreach ( $users as $user ) {
			$user = new \WP_User( $user->ID );

			if ( in_array( 'academy_instructor', $user->roles, true ) ) {
				$user->remove_role( 'academy_instructor' );
			}
		}
	}

	public function loco_translate_sync(): void {
		if ( ! is_plugin_active( 'loco-translate/loco.php' ) ) {
			return;
		}

		if ( ! wp_next_scheduled( 'academy_loco_translate_sync' ) ) {
			wp_schedule_single_event(
				time() + 5,
				'academy_loco_translate_sync'
			);
		}
	}

	public function migrate_1_3_5( $academy_version ) {
		if ( version_compare( $academy_version, '1.2.15', '>=' ) && version_compare( $academy_version, '1.3.5', '<' ) ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->prefix}academy_lessons SET lesson_status=%s WHERE lesson_status=%s",
					'publish',
					'draft'
				)
			);
		}
	}

	public function migrate_1_4_0() {
		$user_id = get_current_user_id();
		if ( get_user_meta( $user_id, 'academy_is_user_migrate_completed_topics', true ) ) {
			return;
		}

		global $wpdb;

		$enrolled_course_ids = \Academy\Helper::get_enrolled_courses_ids_by_user( $user_id );
		if ( empty( $enrolled_course_ids ) ) {
			update_user_meta( $user_id, 'academy_is_user_migrate_completed_topics', true );
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$topic_lists = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT meta_key, meta_value FROM $wpdb->usermeta WHERE meta_key LIKE %s AND user_id = %d",
				'academy_completed_topic_id_%',
				$user_id
			)
		);

		$quiz   = [];
		$lesson = [];

		foreach ( $topic_lists as $topic_item ) {
			$topic_id = (int) str_replace( 'academy_completed_topic_id_', '', $topic_item->meta_key );
			if ( 'academy_quiz' === get_post_type( $topic_id ) ) {
				$quiz[ $topic_id ] = $topic_item->meta_value;
			} else {
				$lesson[ $topic_id ] = $topic_item->meta_value;
			}
		}

		if ( ! count( $quiz ) && ! count( $lesson ) ) {
			update_user_meta( $user_id, 'academy_is_user_migrate_completed_topics', true );
			return;
		}

		foreach ( $enrolled_course_ids as $enrolled_course_id ) {
			$curriculums = wp_list_pluck(
				get_post_meta( $enrolled_course_id, 'academy_course_curriculum', true ),
				'topics'
			);
			$curriculums = call_user_func_array( 'array_merge', $curriculums );
			$option_name = 'academy_course_' . $enrolled_course_id . '_completed_topics';
			$saved_topics_lists = (array) json_decode( get_user_meta( $user_id, $option_name, true ), true );

			foreach ( $curriculums as $curriculum ) {
				if ( isset( $lesson[ $curriculum['id'] ] ) && 'lesson' === $curriculum['type'] ) {
					if ( ! isset( $saved_topics_lists['lesson'][ $curriculum['id'] ] ) ) {
						$saved_topics_lists['lesson'][ $curriculum['id'] ] = $lesson[ $curriculum['id'] ];
					}
				} elseif ( isset( $quiz[ $curriculum['id'] ] ) && 'quiz' === $curriculum['type'] ) {
					if ( ! isset( $saved_topics_lists['quiz'][ $curriculum['id'] ] ) ) {
						$saved_topics_lists['quiz'][ $curriculum['id'] ] = $quiz[ $curriculum['id'] ];
					}
				}
			}

			update_user_meta( $user_id, $option_name, wp_json_encode( $saved_topics_lists ) );
		}//end foreach

		update_user_meta( $user_id, 'academy_is_user_migrate_completed_topics', true );
	}

	public function migrate_1_9_14() {
		if ( ! get_option( 'academy_form_builder_settings' ) ) {
			$form_settings = array(
				'student' => [
					[
						'fields' => [
							[
								'is_required' => true,
								'label' => __( 'Email', 'academy' ),
								'name' => 'email',
								'placeholder' => __( 'Enter Email Address', 'academy' ),
								'type' => 'text'
							],
						],
					],
					[
						'fields' => [
							[
								'is_required' => true,
								'label' => __( 'Password', 'academy' ),
								'name' => 'password',
								'placeholder' => __( 'Enter Password', 'academy' ),
								'type' => 'password'
							],
							[
								'is_required' => true,
								'label' => __( 'Confirm Password', 'academy' ),
								'name' => 'confirm-password',
								'placeholder' => __( 'Enter Confirm Password', 'academy' ),
								'type' => 'password'
							]
						]
					],
					[
						'fields' => [
							[
								'is_required' => true,
								'label' => __( 'Register as Student', 'academy' ),
								'name' => 'button',
								'type' => 'button'
							],
						],
					],
				],
				'instructor' => [
					[
						'fields' => [
							[
								'is_required' => true,
								'label' => __( 'Email', 'academy' ),
								'name' => 'email',
								'placeholder' => __( 'Enter Email Address', 'academy' ),
								'type' => 'text'
							],
						],
					],
					[
						'fields' => [
							[
								'is_required' => true,
								'label' => __( 'Password', 'academy' ),
								'name' => 'password',
								'placeholder' => __( 'Enter Password', 'academy' ),
								'type' => 'password'
							],
							[
								'is_required' => true,
								'label' => __( 'Confirm Password', 'academy' ),
								'name' => 'confirm-password',
								'placeholder' => __( 'Enter Confirm Password', 'academy' ),
								'type' => 'password'
							]
						]
					],
					[
						'fields' => [
							[
								'is_required' => true,
								'label' => __( 'Register as Instructor', 'academy' ),
								'name' => 'button',
								'type' => 'button'
							],
						],
					],
				],
			);
			add_option( 'academy_form_builder_settings', wp_json_encode( $form_settings ) );
		}//end if
	}

	public function migrate_1_8_2( $academy_version ) {
		if ( version_compare( $academy_version, '1.8.2', '<' ) ) {
			global $wpdb;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$course_announcements = $wpdb->get_results($wpdb->prepare(
				"SELECT post_id, meta_value 
				FROM {$wpdb->prefix}postmeta 
				WHERE meta_key = %s",
				'academy_course_announcements'
			));

			if ( is_array( $course_announcements ) ) {
				foreach ( $course_announcements as $course_announcement ) {
					$post_id = (int) $course_announcement->post_id;
					$post_title = get_the_title( $post_id );
					$announcements = maybe_unserialize( $course_announcement->meta_value );
					if ( is_array( $announcements ) && count( $announcements ) ) {
						foreach ( $announcements as $announcement ) {
							if ( empty( $announcement['title'] ) || \Academy\Helper::get_page_by_title( $announcement['title'], 'academy_announcement' ) ) {
								continue;
							}

							$inserted_announcement_id = wp_insert_post(
								array(
									'post_title' => $announcement['title'],
									'post_type' => 'academy_announcement',
									'post_status' => 'publish',
									'post_content' => '<!-- wp:paragraph --><p>' . $announcement['content'] . '</p><!-- /wp:paragraph -->'
								)
							);
							$announcements_course_ids = array(
								array(
									'label' => $post_title,
									'value' => $post_id
								)
							);
							update_post_meta( $inserted_announcement_id, 'academy_announcements_course_ids', $announcements_course_ids );
						}//end foreach
					}//end if
				}//end foreach
			}//end if
		}//end if
	}

	public function migrate_1_9_0( $academy_version ) {
		if ( version_compare( $academy_version, '1.9.0', '<' ) ) {
			$course_archive_filters = \Academy\Helper::get_customizer_settings(
				'archive_course_filters',
				array(
					'items' =>
						array(
							'search'   => 1,
							'category' => 1,
							'tags'     => 1,
							'levels'   => 1,
							'type'     => 1,
						),
				)
			);

			$course_archive_filters = $course_archive_filters['items'];
			$course_archive_filters = array_reduce(array_keys( $course_archive_filters ), function ( $carry, $key ) use ( $course_archive_filters ) {
				$carry[] = [ $key => $course_archive_filters[ $key ] ];
				return $carry;
			}, []);

			$is_enabled_course_wishlist = false;
			if ( (bool) \Academy\Helper::get_customizer_settings( 'course_wishlists_status' ) || \Academy\Helper::get_customizer_settings( 'single_course_wishlists_status' ) ) {
				$is_enabled_course_wishlist = true;
			}

			$is_enabled_course_review = false;
			if (
				(bool) \Academy\Helper::get_customizer_settings( 'course_reviews_status' ) ||
				(bool) \Academy\Helper::get_customizer_settings( 'single_course_student_reviews_status' )
			) {
				$is_enabled_course_review = true;
			}

			$is_enabled_course_share = false;
			if ( (bool) \Academy\Helper::get_customizer_settings( 'single_course_share_status' ) || \Academy\Helper::get_customizer_settings( 'single_course_share_status' ) ) {
				$is_enabled_course_share = true;
			}

			\Academy\Admin\Settings::save_settings( array(
				'course_archive_sidebar_position' => \Academy\Helper::get_customizer_settings( 'archive_course_sidebar' ),
				'archive_course_filters' => $course_archive_filters,
				'course_archive_courses_per_row' => \Academy\Helper::get_customizer_settings( 'course_per_row' ),
				'course_archive_courses_per_page' => \Academy\Helper::get_customizer_settings( 'course_per_page' ),
				'is_enabled_course_share' => $is_enabled_course_share,
				'is_enabled_course_wishlist' => $is_enabled_course_wishlist,
				'is_enabled_course_review' => $is_enabled_course_review,
				'is_enabled_instructor_review' => \Academy\Helper::get_customizer_settings( 'single_course_instructor_reviews_status' ),
				'is_enabled_course_single_enroll_count' => \Academy\Helper::get_customizer_settings( 'single_course_enroll_count_status' ),
				'is_opened_course_single_first_topic' => \Academy\Helper::get_customizer_settings( 'single_course_topics_first_item_open_status' ),
			) );
		}//end if
	}

	public function migrate_2_0_0() {
		global $wpdb;
		if ( ! get_option( 'academy_is_migrate_lessons_slug' ) ) {
			// Lesson name issue solved
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$existing_lessons = $wpdb->get_results( "SELECT ID, lesson_title FROM {$wpdb->prefix}academy_lessons WHERE lesson_name IS NULL OR lesson_name = ''" );
			if ( count( $existing_lessons ) ) {
				foreach ( $existing_lessons as $lesson ) {
					$slug = Helper::generate_unique_lesson_slug( sanitize_title( $lesson->lesson_title ) );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$wpdb->update( "{$wpdb->prefix}academy_lessons", array( 'lesson_name' => $slug ), array( 'ID' => $lesson->ID ) );
				}
			}
			add_option( 'academy_is_migrate_lessons_slug', true );
			return;
		}
	}

	/**
	 * Switches on the add-ons that are on by default (Notes), once per site:
	 * on a fresh install, and on an existing site that never set them either
	 * way. One someone already turned off stays off, and turning it off later
	 * sticks, since this never runs again.
	 */
	public function enable_default_addons() {
		if ( Options::get( Options::MIGRATIONS, 'default_addons' ) ) {
			return;
		}

		$default_on   = array( 'notes' );
		$saved_addons = (array) json_decode( get_option( ACADEMY_ADDONS_SETTINGS_NAME, '{}' ), true );
		$enabled      = array();

		foreach ( $default_on as $addon_slug ) {
			if ( ! array_key_exists( $addon_slug, $saved_addons ) ) {
				$saved_addons[ $addon_slug ] = true;
				$enabled[]                   = $addon_slug;
			}
		}

		if ( $enabled ) {
			update_option( ACADEMY_ADDONS_SETTINGS_NAME, wp_json_encode( $saved_addons ) );
			// Later code in this request reads the add-ons from here.
			$GLOBALS['academy_addons'] = json_decode( wp_json_encode( $saved_addons ) );
			// Same as switching it on from the Add-ons screen: Notes creates
			// its table and moves legacy notes over on this hook.
			foreach ( $enabled as $addon_slug ) {
				do_action( "academy/addons/activated_{$addon_slug}", true );
			}
		}

		Options::set( Options::MIGRATIONS, 'default_addons', true );
	}

	public function migrate_2_3_1( $academy_version ) {
		if ( version_compare( $academy_version, '2.3.0', '<' ) ) {
			// Enable WooCommerce Addon
			$saved_addons = (array) json_decode( get_option( ACADEMY_ADDONS_SETTINGS_NAME ), true );
			$saved_addons['course-preview'] = true;
			update_option( ACADEMY_ADDONS_SETTINGS_NAME, wp_json_encode( $saved_addons ) );
		}
	}

	public function migrate_woo_settings_3_3_6() {
		// check WooCommerce engine
		if ( ! get_option( 'academy_store_dashboard_inside_link_migrate' ) && 'woocommerce' === \Academy\Helper::get_settings( 'monetization_engine' ) ) {
			$woo_label = \Academy\Helper::get_settings( 'woo_dashboard_fd_link_label' );
			$woo_label_status = \Academy\Helper::get_settings( 'is_enabled_fd_link_inside_woo_dashboard' );
			$GLOBALS['academy_settings']->store_link_label_inside_frontend_dashboard = $woo_label;
			$GLOBALS['academy_settings']->store_link_inside_frontend_dashboard = $woo_label_status;
			update_option( ACADEMY_SETTINGS_NAME, wp_json_encode( $GLOBALS['academy_settings'] ) );
			add_option( 'academy_store_dashboard_inside_link_migrate', true );
		}
	}

	/**
	 * Runs on every admin load rather than once, so a model added to
	 * ModelRegistry's retired lists later is migrated without a new flag.
	 * It only writes when a saved model is actually retired.
	 */
	public function migrate_retired_chatgpt_models() {
		if ( ! class_exists( '\AcademyChatgpt\Classes\ModelRegistry' ) || ! isset( $GLOBALS['academy_settings'] ) ) {
			return;
		}

		$settings = $GLOBALS['academy_settings'];
		$changed  = false;

		$text_model = $settings->chatgpt_model ?? '';
		if ( in_array( $text_model, \AcademyChatgpt\Classes\ModelRegistry::RETIRED_TEXT_MODELS, true ) ) {
			$settings->chatgpt_model = \AcademyChatgpt\Classes\ModelRegistry::DEFAULT_TEXT_MODEL;
			$changed                 = true;
		}

		$img_model = $settings->chatgpt_img_model ?? '';
		if ( in_array( $img_model, \AcademyChatgpt\Classes\ModelRegistry::RETIRED_IMAGE_MODELS, true ) ) {
			$settings->chatgpt_img_model = \AcademyChatgpt\Classes\ModelRegistry::DEFAULT_IMAGE_MODEL;
			$changed                     = true;
		}

		if ( $changed ) {
			update_option( ACADEMY_SETTINGS_NAME, wp_json_encode( $settings ) );
		}
	}

	public function migrate_3_3_2() {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time migration
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				SET pm.meta_value = %d
				WHERE p.post_type = %s
				AND pm.meta_key = %s
				AND CAST(pm.meta_value AS UNSIGNED) > %d",
				0,
				'academy_quiz',
				'academy_quiz_max_attempts_allowed',
				0
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		add_option( 'academy_quiz_question_max_allowed', true );
	}

	/**
	 * Copy the old global `quiz_proctoring_browser_lock` setting onto each
	 * quiz's `academy_quiz_browser_lock` meta, then drop the global key.
	 * Sites that had it off need no per-quiz rows: missing meta reads as off.
	 */
	public function migrate_quiz_browser_lock_per_quiz() {
		$settings = json_decode( (string) get_option( ACADEMY_SETTINGS_NAME, '{}' ), true );
		if ( ! is_array( $settings ) || ! array_key_exists( 'quiz_proctoring_browser_lock', $settings ) ) {
			return;
		}

		if ( rest_sanitize_boolean( $settings['quiz_proctoring_browser_lock'] ) ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time migration
			$quiz_ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status <> %s",
					'academy_quiz',
					'auto-draft'
				)
			);
			foreach ( $quiz_ids as $quiz_id ) {
				update_post_meta( (int) $quiz_id, 'academy_quiz_browser_lock', true );
			}
		}

		unset( $settings['quiz_proctoring_browser_lock'] );
		update_option( ACADEMY_SETTINGS_NAME, wp_json_encode( $settings ) );
	}

	/**
	 * Drop the leftover global `quiz_proctoring_browser_lock` key that
	 * settings saves re-added after migrate_quiz_browser_lock_per_quiz() ran.
	 * Its value is not copied: by then each quiz already carried its own
	 * setting and the global one was no longer read.
	 */
	public function remove_stale_quiz_browser_lock_setting() {
		$settings = json_decode( (string) get_option( ACADEMY_SETTINGS_NAME, '{}' ), true );
		if ( ! is_array( $settings ) || ! array_key_exists( 'quiz_proctoring_browser_lock', $settings ) ) {
			return;
		}

		unset( $settings['quiz_proctoring_browser_lock'] );
		update_option( ACADEMY_SETTINGS_NAME, wp_json_encode( $settings ) );
	}

	/**
	 * Drop the Gumlet settings nothing reads any more, after carrying over what
	 * the old watermark did:
	 * - enabled with no custom text (it showed the email): becomes the "email" type.
	 * - enabled with a custom text: cannot be mapped to a type, so the watermark
	 *   stays off until the site chooses one again (or uses the
	 *   academy/gumlet/watermark_text filter).
	 * A gumlet_watermark_type that is already set is never overwritten.
	 */
	public function remove_legacy_gumlet_settings() {
		$settings = json_decode( (string) get_option( ACADEMY_SETTINGS_NAME, '{}' ), true );
		if ( ! is_array( $settings ) ) {
			return;
		}

		$was_enabled = ! empty( $settings['gumlet_watermark_enabled'] ) && 'false' !== $settings['gumlet_watermark_enabled'];
		$old_text    = isset( $settings['gumlet_watermark_text'] ) && is_scalar( $settings['gumlet_watermark_text'] ) ? trim( (string) $settings['gumlet_watermark_text'] ) : '';
		$has_type    = ! empty( $settings['gumlet_watermark_type'] ) && 'disabled' !== $settings['gumlet_watermark_type'];

		$cleaned = array_diff_key( $settings, array_flip( [ 'gumlet_drm_enabled', 'gumlet_watermark_enabled', 'gumlet_watermark_text' ] ) );

		if ( $was_enabled && ! $has_type ) {
			if ( '' === $old_text ) {
				$cleaned['gumlet_watermark_type'] = 'email';
			}
		}

		if ( $cleaned !== $settings ) {
			update_option( ACADEMY_SETTINGS_NAME, wp_json_encode( $cleaned ) );
		}
	}

	public function migrate_lock_resume_random_order() {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time migration
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				INNER JOIN {$wpdb->postmeta} pm2 ON pm2.post_id = pm.post_id
					AND pm2.meta_key = %s
					AND pm2.meta_value = %s
				SET pm.meta_value = %s
				WHERE p.post_type = %s
				AND pm.meta_key = %s
				AND pm.meta_value = %s",
				'academy_quiz_feedback_mode',
				'resume',
				'ASC',
				'academy_quiz',
				'academy_quiz_questions_order',
				'rand'
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Give existing sites' bundled default certificates ("Certificate 1"–"Certificate 7")
	 * the new tree-builder's polished design, matching what
	 * `AcademyCertificates\Installer::insert_default_certificate()` already gives a
	 * fresh install. Only touches a default that is both untouched (its
	 * post_content still matches the shipped template) and not already on the new
	 * builder (no `_academy_certificate_tree` meta yet) — anything customized, or
	 * already re-seeded/edited, is left alone and keeps using the existing
	 * on-demand `AcademyCertificates\LegacyMigrator` fallback. Never touches
	 * post_content or `_academy_certificate_html`, so it has no effect on
	 * already-issued PDFs; it only changes what the builder shows on next open.
	 */
	public function migrate_certificate_default_designs() {
		if ( ! class_exists( '\AcademyCertificates\Helper' ) ) {
			return;
		}

		$certificates = \AcademyCertificates\Helper::necessary_certificates();

		foreach ( $certificates as $index => $certificate ) {
			$title = $certificate['title'] ?? '';
			if ( '' === $title ) {
				continue;
			}

			$post = \Academy\Helper::get_page_by_slug( sanitize_title( $title ), 'academy_certificate' );
			if ( ! $post instanceof \WP_Post ) {
				$post = \Academy\Helper::get_page_by_title( $title, 'academy_certificate' );
			}
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}

			// Already on the new builder (fresh install, already reset, or already
			// edited) — leave it alone.
			if ( get_post_meta( $post->ID, '_academy_certificate_tree', true ) ) {
				continue;
			}

			// Customized via the old editor — leave it for the generic lazy
			// migrator rather than overwriting a real design with the shipped one.
			$pristine = \AcademyCertificates\Helper::get_default_certificate_content( $certificate['file'] ?? '' );
			if ( trim( (string) $post->post_content ) !== trim( (string) $pristine ) ) {
				continue;
			}

			update_post_meta(
				$post->ID,
				'_academy_certificate_tree',
				wp_slash( wp_json_encode( \AcademyCertificates\Helper::default_certificate_tree( \AcademyCertificates\Helper::default_certificate_image( $index + 1 ) ) ) )
			);
		}//end foreach
	}

	/**
	 * Cron handler: one time-boxed round of the quiz attempt info repair. Runs
	 * again shortly until the whole table has been covered.
	 *
	 * @param int $time_limit Seconds to work before stopping.
	 */
	public function run_nested_quiz_attempt_info_batch( $time_limit = 8 ) {
		if ( ! \Academy\Helper::get_addon_active_status( 'quizzes' ) || Options::get( Options::MIGRATIONS, 'quiz_attempt_info_flattened' ) ) {
			return;
		}
		// Keep two overlapping cron runs from working on the same rows.
		if ( get_transient( 'academy_flatten_quiz_attempt_info_lock' ) ) {
			return;
		}
		set_transient( 'academy_flatten_quiz_attempt_info_lock', 1, 2 * MINUTE_IN_SECONDS );

		$done = $this->migrate_nested_quiz_attempt_info( $time_limit );

		delete_transient( 'academy_flatten_quiz_attempt_info_lock' );
		if ( $done ) {
			Options::set( Options::MIGRATIONS, 'quiz_attempt_info_flattened', true );
		} elseif ( ! wp_next_scheduled( 'academy_flatten_quiz_attempt_info' ) ) {
			wp_schedule_single_event( time() + 30, 'academy_flatten_quiz_attempt_info' );
		}
	}

	/**
	 * Position and counters of the quiz attempt info repair.
	 *
	 * The keys are: cursor (last attempt id checked), passes (full passes made
	 * so far), failed and unfixable (rows of the current pass that could not be
	 * updated, or whose content could not be read) and unrepaired (rows left
	 * when the repair finished).
	 *
	 * @return array
	 */
	private function get_quiz_attempt_info_repair_state() {
		return wp_parse_args(
			(array) get_option( self::QUIZ_ATTEMPT_INFO_REPAIR_OPTION, array() ),
			array(
				'cursor'     => 0,
				'passes'     => 0,
				'failed'     => 0,
				'unfixable'  => 0,
				'unrepaired' => 0,
			)
		);
	}

	/**
	 * Repair quiz attempts whose info was pushed down under a `0` key each time
	 * instructor feedback was saved. Only those rows are read and rewritten.
	 *
	 * The table is walked in id windows, and the position is saved after each
	 * one, so a stopped run carries on where it left off instead of rescanning.
	 * A row that could not be updated (a database error, or a save that changed
	 * it in the meantime) is tried again, and if it still fails the table gets
	 * another pass later, up to three in all. A row whose content cannot be read
	 * is left as it is. Whatever is left is counted in `unrepaired` in the repair
	 * option when the repair finishes.
	 *
	 * @param int $time_limit Seconds to work before stopping; 0 for no limit.
	 * @return bool True when every attempt has been checked.
	 */
	public function migrate_nested_quiz_attempt_info( $time_limit = 0 ) {
		global $wpdb;
		$table  = $wpdb->prefix . 'academy_quiz_attempts';
		$window = 2000;
		$start  = microtime( true );
		$state  = $this->get_quiz_attempt_info_repair_state();
		$tries  = 0;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- one-time migration; only the $wpdb-prefixed table name is interpolated
		$max_id = (int) $wpdb->get_var( "SELECT MAX(attempt_id) FROM {$table}" );
		while ( (int) $state['cursor'] < $max_id ) {
			$cursor = (int) $state['cursor'];
			if ( $time_limit > 0 && ( microtime( true ) - $start ) >= $time_limit ) {
				return false;
			}
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT attempt_id, attempt_info FROM {$table} WHERE attempt_id > %d AND attempt_id <= %d AND ( attempt_info LIKE %s OR attempt_info LIKE %s )",
					$cursor,
					$cursor + $window,
					$wpdb->esc_like( '{"0":' ) . '%',
					// The same, JSON-encoded a second time.
					$wpdb->esc_like( '"{\\"0\\":' ) . '%'
				)
			);
			$failed    = 0;
			$unfixable = 0;
			foreach ( $rows as $row ) {
				// Checked per row, as a window can hold up to 2000 of them. The
				// window is looked at again next time; fixed rows no longer match.
				if ( $time_limit > 0 && ( microtime( true ) - $start ) >= $time_limit ) {
					return false;
				}
				$flat = \AcademyQuizzes\Helper::parse_attempt_info( $row->attempt_info );
				if ( empty( $flat ) ) {
					// Nothing readable in it: leave the row as it is.
					++$unfixable;
					continue;
				}
				// Matching the old value too skips a row changed in the meantime.
				$updated = $wpdb->update(
					$table,
					array( 'attempt_info' => wp_json_encode( $flat ) ),
					array(
						'attempt_id'   => $row->attempt_id,
						'attempt_info' => $row->attempt_info,
					),
					array( '%s' ),
					array( '%d', '%s' )
				);
				if ( ! $updated ) {
					++$failed;
				}
			}//end foreach
			// Rows fixed by a concurrent save no longer match, so a second look
			// at the same window only finds the ones that really failed.
			if ( $failed && ++$tries < 3 ) {
				continue;
			}
			$tries              = 0;
			$state['failed']    += $failed;
			$state['unfixable'] += $unfixable;
			$state['cursor']     = $cursor + $window;
			update_option( self::QUIZ_ATTEMPT_INFO_REPAIR_OPTION, $state, false );
		}//end while
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$passes = (int) $state['passes'] + 1;
		if ( $state['failed'] > 0 && $passes < 3 ) {
			// Another full pass for the rows that could not be updated.
			update_option(
				self::QUIZ_ATTEMPT_INFO_REPAIR_OPTION,
				array_merge(
					$this->get_quiz_attempt_info_repair_state(),
					array(
						'cursor'    => 0,
						'passes'    => $passes,
						'failed'    => 0,
						'unfixable' => 0,
					)
				),
				false
			);
			return false;
		}
		update_option(
			self::QUIZ_ATTEMPT_INFO_REPAIR_OPTION,
			array(
				'cursor'     => 0,
				'passes'     => 0,
				'failed'     => 0,
				'unfixable'  => 0,
				'unrepaired' => (int) $state['failed'] + (int) $state['unfixable'],
			),
			false
		);
		return true;
	}

	public function migrate_create_attachment_downloads_table() {
		global $wpdb;
		\Academy\Database\CreateAttachmentDownloadsTable::up( $wpdb->prefix, $wpdb->get_charset_collate() );
	}
}

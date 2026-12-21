<?php
namespace Academy;

use Academy\LearnPage\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The block learn page: the page a student takes a course on, built from
 * Academy blocks and made interactive with the Interactivity API.
 *
 * Every topic is its own server-rendered URL (/course/{course}/{type}/{topic}),
 * and moving between topics swaps only the content, so it feels as quick as a
 * single-page app while third-party shortcodes and blocks inside lessons keep
 * working.
 */
class LearnPage {

	/**
	 * Script module shared by the learn page blocks.
	 */
	const SCRIPT_MODULE = '@academy/learn-page';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'body_class', [ __CLASS__, 'body_class' ] );
		add_filter( 'pre_handle_404', [ __CLASS__, 'not_a_404' ], 10, 2 );
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'enqueue_styles' ] );
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'dequeue_theme_scripts' ], 100 );
	}

	/**
	 * Whether the block learn page is switched on.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return 'blocks' === Settings::get()['engine'];
	}

	/**
	 * Whether this request is a topic on the block learn page.
	 *
	 * @return bool
	 */
	public static function is_request() {
		return self::is_enabled() && '' !== (string) get_query_var( 'curriculum_type' ) && '' !== (string) get_query_var( 'name' );
	}

	/**
	 * The blocks the page is built from.
	 *
	 * @return string Block markup.
	 */
	public static function template() {
		/**
		 * Filters the block markup of the learn page.
		 *
		 * @param string $markup Block markup.
		 */
		return (string) apply_filters( 'academy/learn_page/template', LearnPage\Layout::markup() );
	}

	/**
	 * Academy's own arrangement of the learn page blocks.
	 *
	 * @return string Block markup.
	 */
	public static function default_template() {
		return '<!-- wp:academy/learn-page -->'
			. '<!-- wp:academy/learn-topbar /-->'
			. '<!-- wp:academy/learn-curriculum /-->'
			. '<!-- wp:academy/learn-content /-->'
			. '<!-- wp:academy/learn-footer /-->'
			. '<!-- /wp:academy/learn-page -->';
	}

	/**
	 * A topic's page is not a post WordPress can find by its slug (lessons live
	 * in their own table), so WordPress would answer 404. A topic that exists
	 * is a real page: answer 200, which client-side navigation also relies on.
	 *
	 * @param bool      $preempt  Whether to skip WordPress's own 404 handling.
	 * @param \WP_Query $wp_query Main query.
	 * @return bool
	 */
	public static function not_a_404( $preempt, $wp_query ) {
		$type = (string) get_query_var( 'curriculum_type' );
		$slug = (string) get_query_var( 'name' );
		if ( $preempt || '' === $type || '' === $slug ) {
			return $preempt;
		}

		// Every learn page engine serves topics at these URLs — the PHP and
		// React render paths too, not only the block page. The block page has
		// its data built already; the others only need to know the topic is
		// real, so look it up directly instead of building the whole page.
		if ( self::is_request() ) {
			$data      = LearnPage\Data::current();
			$course_id = (int) $data['courseId'];
			$topic_id  = (int) $data['topicId'];
		} else {
			$course_id = (int) \Academy\Helper::get_the_current_course_id();
			$topic_id  = $course_id ? (int) \Academy\Helper::get_topic_id_by_topic_name_and_topic_type( $slug, sanitize_key( $type ) ) : 0;
		}
		if ( ! $course_id || ! $topic_id ) {
			return $preempt;
		}
		status_header( 200 );
		$wp_query->is_404 = false;

		// The topic's slug arrives as the `name` query var, so WordPress treats
		// the request as a single post and then finds none. Anything that asks
		// for the queried post (body_class() in core, themes, SEO and community
		// plugins) reads a property of null and prints PHP warnings into the
		// page. The page belongs to the course, so make that the queried post.
		$course = get_post( $course_id );
		if ( $course instanceof \WP_Post ) {
			$wp_query->queried_object    = $course;
			$wp_query->queried_object_id = (int) $course->ID;
		}

		return true;
	}

	/**
	 * Mark the page for styling.
	 *
	 * @param string[] $classes Body classes.
	 * @return string[]
	 */
	public static function body_class( $classes ) {
		if ( self::is_request() ) {
			$classes[] = 'academy-learn-body';
			if ( LearnPage\Settings::get()['themeChrome'] ) {
				$classes[] = 'academy-learn-body--theme';
			}
		}

		return $classes;
	}

	/**
	 * Load the page's stylesheet and script in the head, before the blocks
	 * render, so the layout does not jump.
	 *
	 * @return void
	 */
	public static function enqueue_styles() {
		if ( self::is_request() ) {
			wp_enqueue_style( 'academy-learn-page-style' );
			// In the head, not in the block's markup: the learn page template
			// filters that and drops style tags from it.
			$colors_css = self::colors_css();
			if ( '' !== $colors_css ) {
				wp_add_inline_style( 'academy-learn-page-style', $colors_css );
			}
			// Before the head prints the import map, so the page can load the
			// router when a student moves to another topic.
			wp_enqueue_script_module( 'academy-learn-page-view-script-module' );
			self::enqueue_restore_script();
		}
	}

	/**
	 * Load the script that puts a learner's saved colour mode and content width
	 * back before the page is painted. A file, because the learn page template
	 * drops inline scripts.
	 *
	 * @return void
	 */
	public static function enqueue_restore_script() {
		wp_enqueue_script(
			'academy-learn-page-restore',
			ACADEMY_ASSETS_URI . 'js/learn-page-restore.js',
			[],
			filemtime( ACADEMY_ASSETS_DIR_PATH . 'js/learn-page-restore.js' ),
			false
		);
	}

	/**
	 * The colours set on Customize → Learn Page, for light and dark mode, as the
	 * CSS variables the learn page blocks read.
	 *
	 * @return string CSS; empty when no colour is set.
	 */
	public static function colors_css() {
		$selectors = [
			'light' => '.academy-learn',
			'dark'  => '.academy-learn[data-academy-user-theme="dark"]',
		];
		$colors    = LearnPage\Settings::get()['colors'];
		$css       = '';
		foreach ( $selectors as $mode => $selector ) {
			$vars = '';
			foreach ( $colors[ $mode ] as $key => $value ) {
				if ( '' !== $value ) {
					$vars .= sprintf( '--academy-learn-%s-color:%s;', $key, $value );
				}
			}
			if ( '' !== $vars ) {
				// Only hex colours reach here (Settings::colors()); esc_css() is
				// a guard if another variable type is added.
				$css .= $selector . '{' . Helper::esc_css( $vars ) . '}';
			}
		}

		return $css;
	}

	/**
	 * The page draws its own full-screen layout; floating widgets pinned to the
	 * window by other plugins sit on top of the lesson otherwise.
	 *
	 * @return void
	 */
	public static function dequeue_theme_scripts() {
		if ( ! self::is_request() ) {
			return;
		}
		wp_dequeue_style( 'storeengine-floating-cart' );
	}
}

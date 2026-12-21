<?php
/**
 * Page templates for courses (and other Academy post types that register
 * through `academy/layouts/types`), and quick block layouts to start one from.
 *
 * A post's template is WordPress's own (`_wp_page_template`, the REST
 * `template` field). A generated layout is an ordinary `wp_template`, edited in
 * the Site Editor from then on.
 *
 * @package Academy\Classes
 */

namespace Academy\Classes;

use WP_Error;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CourseLayouts {

	const POST_TYPE   = 'academy_courses';
	const SLUG_PREFIX = 'academy-course-';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', [ __CLASS__, 'register_routes' ] );
		add_filter( 'get_block_templates', [ __CLASS__, 'scope_layouts' ], 10, 3 );
		add_filter( 'theme_templates', [ __CLASS__, 'scope_theme_templates' ], 99, 4 );
	}

	/**
	 * Post types that offer quick layouts, keyed by post type.
	 *
	 * Each entry: `prefix` (template slug prefix, unique to the type),
	 * `sections` (key => label), `presets` (see presets()), `markup` (callable
	 * receiving the preset key and the options, returning block markup) and
	 * `labels` (`side`, `sticky`, `created`, `description`).
	 *
	 * @return array<string,array>
	 */
	public static function types(): array {
		$types = [
			self::POST_TYPE => [
				'prefix'   => self::SLUG_PREFIX,
				'sections' => self::sections(),
				'presets'  => self::presets(),
				'markup'   => [ __CLASS__, 'markup' ],
				'labels'   => [
					'side'        => __( 'Enroll card on the left', 'academy' ),
					'sticky'      => __( 'Sticky enroll card', 'academy' ),
					/* translators: %s: layout name. */
					'created'     => __( '“%s” is created and set for this course.', 'academy' ),
					'description' => __( 'Course layout created by Academy LMS.', 'academy' ),
				],
			],
		];

		/**
		 * Post types that offer quick layouts. Add-ons register their own here.
		 *
		 * @param array<string,array> $types Types, see types().
		 */
		$types = (array) apply_filters( 'academy/layouts/types', $types );

		return array_filter(
			$types,
			function ( $type ) {
				return is_array( $type ) && ! empty( $type['prefix'] ) && ! empty( $type['presets'] ) && is_callable( $type['markup'] ?? null );
			}
		);
	}

	/**
	 * A registered type.
	 *
	 * @param string $post_type Post type.
	 * @return array|null
	 */
	private static function type( string $post_type ) {
		$types = self::types();

		return $types[ $post_type ] ?? null;
	}

	/**
	 * Keep each plugin's generated layouts to its own post type. A layout is a
	 * plain template to WordPress, so without this every page, post and product
	 * would offer the course layouts in its Template list, and the other way round.
	 *
	 * @param \WP_Block_Template[] $templates     Templates found.
	 * @param array                $query         Query args.
	 * @param string               $template_type wp_template or wp_template_part.
	 * @return \WP_Block_Template[]
	 */
	public static function scope_layouts( $templates, $query, $template_type ) {
		if ( 'wp_template' !== $template_type || empty( $query['post_type'] ) ) {
			return $templates;
		}

		$post_type = $query['post_type'];

		return array_values(
			array_filter(
				(array) $templates,
				function ( $template ) use ( $post_type ) {
					return self::layout_fits( isset( $template->slug ) ? (string) $template->slug : '', $post_type );
				}
			)
		);
	}

	/**
	 * The same rule for the Template list WordPress builds for a post type
	 * (the editor's Template picker and the REST `template` field).
	 *
	 * @param string[] $templates Template titles by slug.
	 * @param \WP_Theme $theme     Theme.
	 * @param \WP_Post|null $post  Post being edited.
	 * @param string   $post_type Post type.
	 * @return string[]
	 */
	public static function scope_theme_templates( $templates, $theme, $post, $post_type ) {
		return array_filter(
			(array) $templates,
			function ( $slug ) use ( $post_type ) {
				return self::layout_fits( (string) $slug, (string) $post_type );
			},
			ARRAY_FILTER_USE_KEY
		);
	}

	/**
	 * Whether a template may be offered for a post type.
	 *
	 * @param string $slug      Template slug.
	 * @param string $post_type Post type.
	 * @return bool
	 */
	private static function layout_fits( string $slug, string $post_type ): bool {
		$types = self::types();
		foreach ( $types as $type => $config ) {
			if ( 0 === strpos( $slug, $config['prefix'] ) ) {
				return $type === $post_type;
			}
		}
		if ( ! isset( $types[ $post_type ] ) ) {
			return true;
		}
		/**
		 * Slug prefixes of layouts that other plugins generate for their own post types.
		 *
		 * @param string[] $prefixes Prefixes.
		 */
		foreach ( (array) apply_filters( 'academy/course_layouts/foreign_prefixes', [ 'se-product-', 'academy-bundle-', 'academy-booking-' ] ) as $prefix ) {
			if ( '' !== $prefix && 0 === strpos( $slug, $prefix ) ) {
				return false;
			}
		}

		return true;
	}

	public static function register_routes() {
		register_rest_route(
			ACADEMY_PLUGIN_SLUG . '/v1',
			'/layouts/(?P<post_id>\d+)',
			[
				[
					'methods'             => 'GET',
					'callback'            => [ __CLASS__, 'get_items' ],
					'permission_callback' => [ __CLASS__, 'can_choose' ],
				],
				[
					'methods'             => 'POST',
					'callback'            => [ __CLASS__, 'create_item' ],
					'permission_callback' => [ __CLASS__, 'can_create' ],
					'args'                => [
						'preset'   => [
							'type'     => 'string',
							'required' => true,
						],
						'name'     => [
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						],
						'side'     => [
							'type'    => 'string',
							'enum'    => [ 'left', 'right' ],
							'default' => 'right',
						],
						'sticky'   => [
							'type'    => 'boolean',
							'default' => true,
						],
						'header'   => [
							'type'    => 'boolean',
							'default' => true,
						],
						'sections' => [
							'type'  => 'array',
							'items' => [ 'type' => 'string' ],
						],
					],
				],
			]
		);

		register_rest_route(
			ACADEMY_PLUGIN_SLUG . '/v1',
			'/layouts/(?P<post_id>\d+)/(?P<slug>[A-Za-z0-9_-]+)',
			[
				'methods'             => 'DELETE',
				'callback'            => [ __CLASS__, 'delete_item' ],
				'permission_callback' => [ __CLASS__, 'can_create' ],
			]
		);
	}

	/**
	 * Choosing a template is for site admins, not instructors.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public static function can_choose( WP_REST_Request $request ): bool {
		return current_user_can( 'manage_options' ) && current_user_can( 'edit_post', (int) $request['post_id'] );
	}

	/**
	 * Templates are theme files to WordPress, so creating one needs its cap.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public static function can_create( WP_REST_Request $request ): bool {
		return current_user_can( 'edit_theme_options' ) && self::can_choose( $request );
	}

	/**
	 * Sections a layout can include.
	 *
	 * @return array<string,string> Key => label.
	 */
	public static function sections(): array {
		return [
			'rating'      => __( 'Rating', 'academy' ),
			'description' => __( 'Description', 'academy' ),
			'info'        => __( 'Additional info', 'academy' ),
			'curriculum'  => __( 'Curriculum', 'academy' ),
			'instructors' => __( 'Instructors', 'academy' ),
			'attachments' => __( 'Attachments', 'academy' ),
			'reviews'     => __( 'Reviews', 'academy' ),
			'related'     => __( 'Related courses', 'academy' ),
		];
	}

	/**
	 * Starting layouts, with the sections each one begins with.
	 *
	 * `sided` layouts have an enroll card beside the details. `canStick` false
	 * hides the sticky option, `hasSections` false the section picker.
	 *
	 * @return array<string,array>
	 */
	public static function presets(): array {
		return [
			'classic' => [
				'title'       => __( 'Classic', 'academy' ),
				'description' => __( 'Details on one side, enroll card on the other.', 'academy' ),
				'sections'    => [ 'rating', 'description', 'info', 'curriculum', 'attachments', 'reviews' ],
				'header'      => true,
				'sided'       => true,
				'sticky'      => true,
				'side'        => 'right',
			],
			'wide'    => [
				'title'       => __( 'Wide media', 'academy' ),
				'description' => __( 'Large intro video or image on top, details below.', 'academy' ),
				'sections'    => [ 'rating', 'description', 'info', 'curriculum', 'attachments', 'reviews' ],
				'header'      => true,
				'sided'       => true,
				'sticky'      => true,
				'side'        => 'right',
			],
			'sales'   => [
				'title'       => __( 'Sales page', 'academy' ),
				'description' => __( 'One long page with the price and enroll button at the top.', 'academy' ),
				'sections'    => [ 'rating', 'description', 'info', 'curriculum', 'reviews' ],
				'header'      => false,
				'sided'       => false,
				'sticky'      => false,
				'side'        => 'right',
			],
			'learn'   => [
				'title'       => __( 'Curriculum first', 'academy' ),
				'description' => __( 'The curriculum up front, with the enroll card beside it.', 'academy' ),
				'sections'    => [ 'rating', 'curriculum', 'description', 'info', 'reviews' ],
				'header'      => true,
				'sided'       => true,
				'sticky'      => true,
				'side'        => 'right',
			],
			'minimal' => [
				'title'       => __( 'Minimal', 'academy' ),
				'description' => __( 'Image, name, price and enroll button.', 'academy' ),
				'sections'    => [],
				'header'      => true,
				'sided'       => true,
				'sticky'      => false,
				'side'        => 'right',
				'canStick'    => false,
				'hasSections' => false,
			],
		];
	}

	/**
	 * The templates a post can choose, and what the current user may create.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public static function get_items( WP_REST_Request $request ) {
		$post = get_post( (int) $request['post_id'] );
		$type = $post ? self::type( $post->post_type ) : null;
		if ( ! $type ) {
			return new WP_Error( 'academy_no_layout_type', __( 'Layouts are not available for this item.', 'academy' ), [ 'status' => 404 ] );
		}

		$can_create = wp_is_block_theme() && current_user_can( 'edit_theme_options' );
		$templates  = [];
		foreach ( wp_get_theme()->get_page_templates( $post, $post->post_type ) as $slug => $title ) {
			$templates[] = [
				'slug'      => (string) $slug,
				'title'     => $title,
				'editUrl'   => $can_create ? self::edit_url( (string) $slug ) : '',
				'deletable' => $can_create && null !== self::generated_template( (string) $slug, $type ),
			];
		}

		return rest_ensure_response(
			[
				'templates' => $templates,
				'canCreate' => $can_create,
				'presets'   => $can_create ? $type['presets'] : (object) [],
				'sections'  => (object) $type['sections'],
				'labels'    => $type['labels'],
				'viewUrl'   => get_permalink( $post ),
			]
		);
	}

	/**
	 * Create a layout from a preset and set it for the post.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public static function create_item( WP_REST_Request $request ) {
		$post_id = (int) $request['post_id'];
		if ( ! wp_is_block_theme() ) {
			return new WP_Error( 'academy_classic_theme', __( 'Layouts need a block theme.', 'academy' ), [ 'status' => 400 ] );
		}
		$type = self::type( (string) get_post_type( $post_id ) );
		if ( ! $type ) {
			return new WP_Error( 'academy_no_layout_type', __( 'Layouts are not available for this item.', 'academy' ), [ 'status' => 404 ] );
		}

		$key = (string) $request['preset'];
		if ( ! isset( $type['presets'][ $key ] ) ) {
			return new WP_Error( 'rest_invalid_param', __( 'Unknown layout.', 'academy' ), [ 'status' => 400 ] );
		}
		$preset = $type['presets'][ $key ];
		$name   = $request['name'] ? (string) $request['name'] : $preset['title'];
		$theme  = get_stylesheet();

		$base = $type['prefix'] . ( sanitize_title( $name ) ? sanitize_title( $name ) : $key );
		$slug = $base;
		for ( $i = 2; get_block_template( $theme . '//' . $slug ); $i++ ) {
			$slug = $base . '-' . $i;
		}

		$sections = $request->has_param( 'sections' ) ? (array) $request['sections'] : $preset['sections'];
		$content  = call_user_func(
			$type['markup'],
			$key,
			[
				'side'     => (string) $request['side'],
				'sticky'   => (bool) $request['sticky'],
				'header'   => (bool) $request['header'],
				'sections' => array_values( array_intersect( $sections, array_keys( $type['sections'] ) ) ),
			]
		);

		$post_id_new = wp_insert_post(
			[
				'post_type'    => 'wp_template',
				'post_status'  => 'publish',
				'post_name'    => $slug,
				'post_title'   => $name,
				'post_excerpt' => $type['labels']['description'] ?? '',
				'post_content' => wp_slash( $content ),
				'tax_input'    => [ 'wp_theme' => [ $theme ] ],
			],
			true
		);
		if ( is_wp_error( $post_id_new ) ) {
			return $post_id_new;
		}
		// `tax_input` is dropped for users without the taxonomy's cap.
		wp_set_object_terms( $post_id_new, $theme, 'wp_theme' );
		update_post_meta( $post_id, '_wp_page_template', $slug );

		return rest_ensure_response(
			[
				'slug'    => $slug,
				'title'   => $name,
				'editUrl' => self::edit_url( $slug ),
			]
		);
	}

	/**
	 * The user-created template behind a layout slug, when the slug belongs to
	 * this type's generated layouts. Theme files are never returned, so they
	 * cannot be deleted.
	 *
	 * @param string $slug Template slug.
	 * @param array  $type Registered type.
	 * @return \WP_Block_Template|null
	 */
	private static function generated_template( string $slug, array $type ) {
		if ( 0 !== strpos( $slug, $type['prefix'] ) ) {
			return null;
		}
		$template = get_block_template( get_stylesheet() . '//' . $slug );

		return ( $template && 'custom' === $template->source && ! empty( $template->wp_id ) ) ? $template : null;
	}

	/**
	 * Delete a generated layout. Posts that used it go back to the default template.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public static function delete_item( WP_REST_Request $request ) {
		$type = self::type( (string) get_post_type( (int) $request['post_id'] ) );
		if ( ! $type ) {
			return new WP_Error( 'academy_no_layout_type', __( 'Layouts are not available for this item.', 'academy' ), [ 'status' => 404 ] );
		}

		$slug     = (string) $request['slug'];
		$template = self::generated_template( $slug, $type );
		if ( ! $template ) {
			return new WP_Error( 'academy_layout_not_found', __( 'This layout cannot be deleted.', 'academy' ), [ 'status' => 404 ] );
		}
		if ( ! wp_delete_post( (int) $template->wp_id, true ) ) {
			return new WP_Error( 'academy_layout_delete_failed', __( 'The layout could not be deleted.', 'academy' ), [ 'status' => 500 ] );
		}

		$users = get_posts(
			[
				'post_type'      => 'any',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_wp_page_template', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $slug, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			]
		);
		foreach ( $users as $user_id ) {
			update_post_meta( $user_id, '_wp_page_template', 'default' );
		}

		return rest_ensure_response( [ 'slug' => $slug, 'deleted' => true ] );
	}

	/**
	 * Site Editor link for a template.
	 *
	 * @param string $slug Template slug.
	 * @return string
	 */
	private static function edit_url( string $slug ): string {
		return add_query_arg(
			[
				'postType' => 'wp_template',
				'postId'   => rawurlencode( get_stylesheet() . '//' . $slug ),
				'canvas'   => 'edit',
			],
			admin_url( 'site-editor.php' )
		);
	}

	/**
	 * Block markup of a layout.
	 *
	 * @param string $preset  Preset key.
	 * @param array  $options side, sticky, header, sections.
	 * @return string
	 */
	public static function markup( string $preset, array $options ): string {
		$has   = function ( string $section ) use ( $options ): bool {
			return in_array( $section, $options['sections'], true );
		};
		$block = function ( string $name, array $attrs = [] ): string {
			return '<!-- wp:academy/' . $name . ( $attrs ? ' ' . wp_json_encode( $attrs ) : '' ) . ' /-->';
		};

		$media       = $block( 'course-media' );
		$title       = self::title_block();
		$terms       = '<!-- wp:post-terms {"term":"academy_courses_category"} /-->';
		$price       = $block( 'course-price' );
		$button      = $block( 'course-enroll-button', [ 'action' => 'enroll', 'width' => 'full' ] );
		$card        = $block( 'course-enroll-card' );
		$rating      = $has( 'rating' ) ? $block( 'course-rating', [ 'hideWhenEmpty' => true ] ) : '';
		$instructors = $block( 'course-instructors', [ 'avatarSize' => 32 ] );

		$facts = self::group(
			array_filter( [ $instructors, $rating, $block( 'course-meta', [ 'showEnrolled' => true ] ) ] ),
			'{"style":{"spacing":{"blockGap":"12px 28px"}},"layout":{"type":"flex","flexWrap":"wrap"}}'
		);
		$head  = [ $media, $terms, $title, $facts ];

		// Sections in the order the preset reads best.
		$order   = 'learn' === $preset
			? [ 'curriculum', 'description', 'info', 'instructors', 'attachments', 'rating', 'reviews' ]
			: [ 'description', 'info', 'curriculum', 'attachments', 'instructors', 'rating', 'reviews' ];
		$details = [];
		foreach ( $order as $section ) {
			if ( ! $has( $section ) ) {
				continue;
			}
			switch ( $section ) {
				case 'description':
					$details[] = $block( 'course-description' );
					break;
				case 'info':
					$details[] = $block( 'course-additional-info' );
					break;
				case 'curriculum':
					$details[] = $block( 'course-curriculum' );
					break;
				case 'attachments':
					$details[] = $block( 'course-attachments' );
					break;
				case 'instructors':
					$details[] = $block( 'course-instructor-profiles' );
					break;
				case 'rating':
					$details[] = $block( 'course-rating-summary' );
					break;
				case 'reviews':
					$details[] = $block( 'course-review-form' );
					$details[] = $block( 'course-reviews' );
					break;
			}
		}
		$after = $has( 'related' ) ? [ $block( 'course-related' ) ] : [];

		$left   = 'left' === $options['side'];
		$sticky = ! empty( $options['sticky'] );
		$width  = '1200px';
		$body   = [];

		switch ( $preset ) {
			case 'wide':
				$body[] = $media;
				$body[] = $terms;
				$body[] = $title;
				$body[] = $facts;
				$body[] = self::sided(
					[ '66.66%', $details, false ],
					[ '33.33%', [ $card ], $sticky ],
					$left
				);
				break;

			case 'sales':
				$width = '780px';
				$body  = array_merge( [ $terms, $title, $facts, $media, $price, $button ], $details );
				break;

			case 'learn':
				$body[] = self::sided(
					[ '62%', array_merge( [ $terms, $title, $facts ], $details ), false ],
					[ '38%', [ $media, $card ], $sticky ],
					$left
				);
				break;

			case 'minimal':
				$body[] = self::sided(
					[ '50%', [ $media ], false ],
					[ '50%', [ self::minimal_details( $block ) ], false ],
					$left,
					true
				);
				break;

			default: // classic.
				$body[] = self::sided(
					[ '66.66%', array_merge( $head, $details ), false ],
					[ '33.33%', [ $card ], $sticky ],
					$left
				);
				break;
		}

		return self::page( array_merge( $body, $after ), $width, ! empty( $options['header'] ) );
	}

	/**
	 * The page around a layout's blocks: a constrained main group, with the
	 * site header and footer when asked.
	 *
	 * @param string[] $blocks    Block markup.
	 * @param string   $width     Content width.
	 * @param bool     $header    Add the site header and footer.
	 * @param string   $classname Extra class on the main group.
	 * @return string
	 */
	public static function page( array $blocks, string $width, bool $header, string $classname = '' ): string {
		$attrs = [
			'tagName' => 'main',
			'style'   => [ 'spacing' => [ 'padding' => [ 'top' => '48px', 'bottom' => '64px', 'left' => '16px', 'right' => '16px' ] ] ],
			'layout'  => [ 'type' => 'constrained', 'contentSize' => $width ],
		];
		if ( $classname ) {
			$attrs = [ 'className' => $classname ] + $attrs;
		}
		$main = '<!-- wp:group ' . wp_json_encode( $attrs ) . ' -->' . "\n"
			. '<main id="content" class="wp-block-group' . ( $classname ? ' ' . esc_attr( $classname ) : '' ) . '" style="padding-top:48px;padding-right:16px;padding-bottom:64px;padding-left:16px">' . implode( "\n\n", array_filter( $blocks ) ) . '</main>' . "\n"
			. '<!-- /wp:group -->';

		if ( ! $header ) {
			return $main;
		}

		return '<!-- wp:template-part {"slug":"header"} /-->' . "\n\n" . $main . "\n\n" . '<!-- wp:template-part {"slug":"footer"} /-->';
	}

	/**
	 * The page title every layout shares, so the size is the same everywhere.
	 * Booking and bundle headers print their own h1; global-css.php gives it
	 * the same size.
	 *
	 * @param bool $center Centre the text.
	 * @return string
	 */
	public static function title_block( bool $center = false ): string {
		$attrs = [ 'level' => 1 ];
		if ( $center ) {
			$attrs['textAlign'] = 'center';
		}
		$attrs['style'] = [
			'typography' => [
				'fontSize'   => '2rem',
				'fontWeight' => '700',
				'lineHeight' => '1.25',
			],
			'spacing'    => [ 'margin' => [ 'top' => '0', 'bottom' => '0' ] ],
		];

		return '<!-- wp:post-title ' . wp_json_encode( $attrs ) . ' /-->';
	}

	/**
	 * Text side of the Minimal layout: category, title, price and button in one
	 * evenly spaced stack with its own type sizes.
	 *
	 * @param callable $block Block markup builder.
	 * @return string
	 */
	private static function minimal_details( callable $block ): string {
		$terms  = '<!-- wp:post-terms {"term":"academy_courses_category","textAlign":"center","className":"is-style-academy-with-images","style":{"typography":{"fontSize":"0.875rem","fontWeight":"500"}}} /-->';
		$title  = self::title_block( true );
		$people = $block( 'course-instructors', [ 'avatarSize' => 28, 'style' => [ 'typography' => [ 'textAlign' => 'center' ] ] ] );
		$price  = $block( 'course-price', [ 'style' => [ 'typography' => [ 'fontSize' => '1.25rem', 'fontWeight' => '600', 'textAlign' => 'center' ] ] ] );
		$button = $block( 'course-enroll-button', [ 'action' => 'enroll', 'width' => 'full', 'style' => [ 'spacing' => [ 'margin' => [ 'top' => '0', 'right' => '0', 'bottom' => '0', 'left' => '0' ] ] ] ] );

		return self::group(
			[ $terms, $title, $people, $price, $button ],
			'{"style":{"spacing":{"blockGap":"16px"}},"layout":{"type":"flex","orientation":"vertical","justifyContent":"stretch"}}'
		);
	}

	/**
	 * Two columns: the main one and a side one, side first when $flip is set.
	 *
	 * @param array $main Width, blocks, sticky.
	 * @param array $side Width, blocks, sticky.
	 * @param bool  $flip Put the side column first.
	 * @return string
	 */
	public static function sided( array $main, array $side, bool $flip, bool $center = false ): string {
		return self::columns( $flip ? [ $side, $main ] : [ $main, $side ], $center );
	}

	/**
	 * A group block.
	 *
	 * @param string[] $blocks Block markup.
	 * @param string   $attrs  Group attributes as JSON.
	 * @return string
	 */
	public static function group( array $blocks, string $attrs ): string {
		return '<!-- wp:group ' . $attrs . ' -->' . "\n"
			. '<div class="wp-block-group">' . implode( "\n\n", $blocks ) . '</div>' . "\n"
			. '<!-- /wp:group -->';
	}

	/**
	 * A columns block.
	 *
	 * @param array[] $columns Each: width, blocks, sticky.
	 * @return string
	 */
	public static function columns( array $columns, bool $center = false ): string {
		$html = '';
		foreach ( $columns as $column ) {
			list( $width, $blocks, $sticky ) = $column;

			$class = $sticky ? 'is-style-academylmssticky' : '';
			$attrs = [ 'width' => $width ];
			if ( $center ) {
				$attrs['verticalAlignment'] = 'center';
			}
			if ( $class ) {
				$attrs['className'] = $class;
			} else {
				$attrs['style'] = [ 'spacing' => [ 'blockGap' => '24px' ] ];
			}
			$html .= '<!-- wp:column ' . wp_json_encode( $attrs ) . ' -->' . "\n"
				. '<div class="wp-block-column' . ( $center ? ' is-vertically-aligned-center' : '' ) . ( $class ? ' ' . $class : '' ) . '" style="flex-basis:' . $width . '">'
				. implode( "\n\n", array_filter( $blocks ) )
				. '</div>' . "\n" . '<!-- /wp:column -->';
		}

		$va = $center ? '"verticalAlignment":"center",' : '';
		$vc = $center ? ' are-vertically-aligned-center' : '';

		return '<!-- wp:columns {' . $va . '"className":"is-style-academylms","style":{"spacing":{"blockGap":{"left":"48px"}}}} -->' . "\n"
			. '<div class="wp-block-columns is-style-academylms' . $vc . '">' . $html . '</div>' . "\n"
			. '<!-- /wp:columns -->';
	}
}

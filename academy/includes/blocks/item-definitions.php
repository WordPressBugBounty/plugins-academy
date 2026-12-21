<?php
/**
 * The single items inside each block that can be shown or hidden, resized and
 * recoloured. Academy\Blocks\ItemStyles builds the editor panels and the CSS
 * from this, so a new item only has to be added here.
 *
 * An item has a 'label' and the CSS selectors for what it offers: 'hide',
 * 'color', 'background', 'accent' and 'size'. Selectors are looked for inside
 * the block.
 *
 * @package Academy
 */

namespace Academy\Blocks;

use Academy\LearnPage\Parts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ItemDefinitions {

	/**
	 * Block name => item key => item.
	 *
	 * @return array
	 */
	public static function all() {
		static $all = null;
		if ( null === $all ) {
			$all = Parts::all() + self::course_lists() + self::course_sections() + self::catalog() + self::dashboard() + self::forms();
		}

		return $all;
	}

	/**
	 * A piece of text: show or hide, size, colour.
	 *
	 * @param string $label    Item name.
	 * @param string $selector CSS selectors.
	 * @param bool   $can_hide Whether hiding it makes sense.
	 * @return array
	 */
	private static function text( $label, $selector, $can_hide = true ) {
		return [
			'label' => $label,
			'hide'  => $can_hide ? $selector : '',
			'color' => $selector,
			'size'  => $selector,
		];
	}

	/**
	 * An icon-font glyph.
	 *
	 * @param string $label    Item name.
	 * @param string $selector Selectors of the icon elements.
	 * @return array
	 */
	private static function icon( $label, $selector ) {
		$glyph = implode(
			', ',
			array_map(
				static function ( $one ) {
					return trim( $one ) . '::before';
				},
				explode( ',', $selector )
			)
		);

		return [
			'label' => $label,
			'hide'  => $selector,
			'color' => $glyph,
			'size'  => $glyph,
		];
	}

	/**
	 * A button or a field: text, background, border.
	 *
	 * @param string $label    Item name.
	 * @param string $selector CSS selectors.
	 * @param bool   $can_hide Whether hiding it makes sense.
	 * @return array
	 */
	private static function control( $label, $selector, $can_hide = false ) {
		return [
			'label'       => $label,
			'hide'        => $can_hide ? $selector : '',
			'color'       => $selector,
			'background'  => $selector,
			'size'        => $selector,
			'accent'      => $selector,
			'accentProp'  => [ 'border-color' ],
			'accentLabel' => __( 'Border colour', 'academy' ),
		];
	}

	/**
	 * A box around something: background and border colour.
	 *
	 * @param string $label    Item name.
	 * @param string $selector CSS selectors.
	 * @param string $padding  Added with a background, for boxes that have none.
	 * @return array
	 */
	private static function card( $label, $selector, $padding = '' ) {
		return [
			'label'           => $label,
			'background'      => $selector,
			'backgroundExtra' => $padding ? [
				'padding'       => $padding,
				'border-radius' => '10px',
			] : [],
			'accent'          => $selector,
			'accentProp'      => [ 'border-color' ],
			'accentExtra'     => [
				'border-style' => 'solid',
				'border-width' => '1px',
			],
			'accentLabel'     => __( 'Border colour', 'academy' ),
		];
	}

	/**
	 * A picture: show or hide, and how big.
	 *
	 * @param string $label Item name.
	 * @param string $box   Selectors to hide.
	 * @param string $image Selectors to resize; empty when the layout sizes it.
	 * @return array
	 */
	private static function image( $label, $box, $image = '' ) {
		return [
			'label'   => $label,
			'hide'    => $box,
			'size'    => $image,
			'sizeBox' => true,
			'minBox'  => true,
		];
	}

	/**
	 * A progress bar: its fill and its track.
	 *
	 * @param string $label Item name.
	 * @param string $fill  Selectors of the filled part.
	 * @param string $track Selectors of the track.
	 * @return array
	 */
	private static function bar( $label, $fill, $track ) {
		return [
			'label'       => $label,
			'hide'        => $track,
			'accent'      => $fill,
			'accentLabel' => __( 'Bar colour', 'academy' ),
			'background'  => $track,
		];
	}

	/**
	 * The course page blocks that list several things.
	 *
	 * @return array
	 */
	private static function course_lists() {
		return [
			'academy/course-reviews'             => [
				'card'        => self::card( __( 'Review card', 'academy' ), '.academy-review_container', '16px' ),
				'avatar'      => self::image( __( 'Avatar', 'academy' ), '.academy-review_container__thumbnail', '.academy-review_container__thumbnail img' ),
				'author'      => self::text( __( 'Reviewer name', 'academy' ), '.academy-review_container__author' ),
				'date'        => self::text( __( 'Date', 'academy' ), '.academy-review_container__published-date' ),
				'ratingLabel' => self::text( __( '“Rating” label', 'academy' ), '.academy-review_container__rating-label' ),
				'stars'       => [
					'label'      => __( 'Rating stars', 'academy' ),
					'hide'       => '.academy-review_container__rating-star',
					'color'      => '.academy-review_container__rating-star, .academy-review_container__rating-star i, .academy-review_container__rating-star i::before',
					'background' => '.academy-review_container__rating-star',
					'size'       => '.academy-review_container__rating-star, .academy-review_container__rating-star i::before',
				],
				'text'        => self::text( __( 'Review text', 'academy' ), '.academy-review-description, .academy-review-description p', false ),
				'edit'        => [
					'label'       => __( 'Edit review button', 'academy' ),
					'hide'        => '.academy-review_container__edit-btn',
					'accent'      => '.academy-review_container__edit-btn path',
					'accentProp'  => [ 'stroke' ],
					'accentLabel' => __( 'Icon colour', 'academy' ),
				],
				'pagination'  => self::text( __( 'Page numbers', 'academy' ), '.comments-pagination .page-numbers' ),
			],
			'academy/course-review-form'         => [
				'card'      => self::card( __( 'Form box', 'academy' ), '.comment-respond' ),
				'addButton' => [
					'label'      => __( '“Add Review” button', 'academy' ),
					'color'      => '.academy-btn-add-review',
					'background' => '.academy-btn-add-review',
					'size'       => '.academy-btn-add-review',
				],
				'stars'     => [
					'label' => __( 'Rating stars', 'academy' ),
					'color' => '.academy-review-form-rating p.stars a',
					'size'  => '.academy-review-form-rating p.stars a',
				],
				'textarea'  => self::control( __( 'Feedback field', 'academy' ), '.academy-review-form-review textarea' ),
				'submit'    => self::control( __( 'Submit button', 'academy' ), '.form-submit [type="submit"]' ),
			],
			'academy/course-instructor-profiles' => [
				'card'        => self::card( __( 'Instructor card', 'academy' ), '.course-single-instructor', '16px' ),
				'avatar'      => self::image( __( 'Photo', 'academy' ), '.instructor-info__thumbnail', '.instructor-info__thumbnail img' ),
				'label'       => self::text( __( '“Instructor” label', 'academy' ), '.instructor-title' ),
				'name'        => self::text( __( 'Name', 'academy' ), '.instructor-name, .instructor-name a', false ),
				'reviews'     => [
					'label' => __( 'Reviews row', 'academy' ),
					'hide'  => '.instructor-review',
				],
				'reviewTitle' => self::text( __( '“Reviews” label', 'academy' ), '.instructor-review__title' ),
				'stars'       => self::icon( __( 'Rating stars', 'academy' ), '.instructor-review__rating .academy-group-star i' ),
				'reviewCount' => self::text( __( 'Rating number', 'academy' ), '.instructor-review__rating-number, .instructor-review__rating-number span' ),
			],
			'academy/course-attachments'         => [
				'title'        => self::text( __( 'Heading', 'academy' ), '.academy-single-course__attachments-title' ),
				'card'         => self::card( __( 'File row', 'academy' ), '.academy-single-course__attachment-download' ),
				'fileIcon'     => [
					'label'   => __( 'File icon', 'academy' ),
					'hide'    => '.academy-attachments-preview-icon, .academy-single-course__attachment-download .academy-flex-2 > img',
					'size'    => '.academy-attachments-preview-icon, .academy-single-course__attachment-download .academy-flex-2 > img',
					'sizeBox' => true,
				],
				'fileName'     => self::text( __( 'File name', 'academy' ), '.academy-single-course__attachment-name', false ),
				'fileSize'     => self::text( __( 'File size', 'academy' ), '.academy-single-course__attachment-size' ),
				'downloadIcon' => [
					'label'   => __( 'Download icon', 'academy' ),
					'hide'    => '.academy-single-course__attachment-download > div:not(.academy-flex-2)',
					'size'    => '.academy-single-course__attachment-download > div:not(.academy-flex-2) img',
					'sizeBox' => true,
				],
			],
			'academy/course-related'             => [
				'heading'    => self::text( __( 'Heading', 'academy' ), '.academy-course-related__title' ),
				'card'       => self::card( __( 'Course card', 'academy' ), '.academy-course-related__item', '12px' ),
				'image'      => self::image( __( 'Image', 'academy' ), '.academy-course-related__image' ),
				'name'       => self::text( __( 'Course title', 'academy' ), '.academy-course-related__name, .academy-course-related__name a', false ),
				'instructor' => self::text( __( 'Instructor name', 'academy' ), '.academy-course-related__instructor' ),
				'price'      => self::text( __( 'Price', 'academy' ), '.academy-course-related__price, .academy-course-related__price *' ),
			],
			'academy/course-announcements'       => [
				'card'    => self::card( __( 'Announcement box', 'academy' ), '.academy-course-announcements__item' ),
				'title'   => self::text( __( 'Title', 'academy' ), '.academy-course-announcements__title', false ),
				'date'    => self::text( __( 'Date', 'academy' ), '.academy-course-announcements__date' ),
				'content' => self::text( __( 'Text', 'academy' ), '.academy-course-announcements__content, .academy-course-announcements__content p' ),
			],
		];
	}

	/**
	 * Single sections of the course page, and the blocks that sit on cards.
	 *
	 * @return array
	 */
	private static function course_sections() {
		$lists   = '.academy-widget-enroll__content-lists';
		$buttons = [
			'enrollButton'   => self::control( __( 'Enroll / buy button', 'academy' ), '.academy-widget-enroll__enroll-form .academy-btn, .academy-widget-enroll__add-to-cart .academy-btn, .academy-enroll-form-shortcode__button', true ),
			'startButton'    => self::control( __( 'Start / continue button', 'academy' ), '.academy-widget-enroll__continue .academy-btn', true ),
			'completeButton' => self::control( __( 'Complete course button', 'academy' ), '.academy-widget-enroll__complete-form .academy-btn', true ),
			'enrolledInfo'   => self::text( __( 'Enrollment date', 'academy' ), '.academy-widget-enroll__enrolled-info, .academy-widget-enroll__enrolled-info span' ),
			'progress'       => self::bar( __( 'Progress bar', 'academy' ), '.academy-widget-enroll__progress .academy-progress-bar', '.academy-widget-enroll__progress .academy-progress' ),
			'progressText'   => self::text( __( 'Progress text', 'academy' ), '.academy-widget-enroll__progress-head, .academy-widget-enroll__progress-meta span' ),
		];

		return [
			'academy/course-description'     => [
				'text' => self::text( __( 'Description text', 'academy' ), '.academy-single-course__content-item--description p, .academy-single-course__content-item--description li', false ),
			],
			'academy/course-curriculum'      => [
				'section'     => self::control( __( 'Section row', 'academy' ), '.academy-accordion__title' ),
				'lesson'      => self::card( __( 'Topic row', 'academy' ), '.academy-lesson-list__item' ),
				'lessonIcon'  => self::icon( __( 'Topic icon', 'academy' ), '.academy-entry-content > i' ),
				'lessonTitle' => self::text( __( 'Topic title', 'academy' ), '.academy-entry-title, .academy-entry-title a', false ),
				'duration'    => self::text( __( 'Lesson length', 'academy' ), '.academy-entry-time' ),
				'preview'     => self::icon( __( 'Preview icon', 'academy' ), '.academy-entry-control .academy-icon--eye' ),
				'lock'        => self::icon( __( 'Lock icon', 'academy' ), '.academy-entry-control .academy-icon--lock' ),
			],
			'academy/course-additional-info' => [
				'box'       => self::card( __( '“What You’ll Learn” box', 'academy' ), '.academy-single-course__content-item--benefits' ),
				'heading'   => self::text( __( '“What You’ll Learn” heading', 'academy' ), '.benefits-title' ),
				'item'      => self::text( __( 'List items', 'academy' ), '.academy-info__list li, .benefits-information-list li, .academy-lists li, .academy-lists li span', false ),
				'itemIcon'  => self::icon( __( 'List icon', 'academy' ), '.academy-info__list .academy-icon, .benefits-information-list .academy-icon, .academy-lists .academy-icon' ),
				'tabs'      => self::control( __( 'Tabs', 'academy' ), '.academy-info__tab, .academy-tabs-nav li a' ),
				'activeTab' => self::control( __( 'Open tab', 'academy' ), '.academy-info__tab[aria-selected="true"], .academy-tabs-nav li.active a' ),
				'count'     => self::text( __( 'Item count', 'academy' ), '.academy-info__count' ),
				'summary'   => self::control( __( 'Accordion heading', 'academy' ), '.academy-info__summary' ),
				'chevron'   => self::image( __( 'Accordion arrow', 'academy' ), '.academy-info__chevron' ),
			],
			'academy/course-rating-summary'  => [
				'average'  => self::text( __( 'Average number', 'academy' ), '.academy-avg-rating' ),
				'stars'    => self::icon( __( 'Average stars', 'academy' ), '.academy-avg-rating-html .academy-icon' ),
				'total'    => self::text( __( 'Total ratings', 'academy' ), '.academy-avg-rating-total, .academy-avg-rating-total span' ),
				'barStars' => self::text( __( 'Bar numbers', 'academy' ), '.academy-ratings-list-item-col' ),
				'bar'      => self::bar( __( 'Rating bars', 'academy' ), '.academy-ratings-list-item-fill-bar', '.academy-ratings-list-item-fill' ),
				'barCount' => self::text( __( 'Bar counts', 'academy' ), '.academy-ratings-list-item-label, .academy-ratings-list-item-label span' ),
			],
			'academy/course-enroll-card'     => [
				'type'      => self::text( __( 'Course type', 'academy' ), '.academy-course-type' ),
				'listIcon'  => self::icon( __( 'Detail icons', 'academy' ), "$lists .academy-icon" ),
				'listLabel' => self::text( __( 'Detail names', 'academy' ), "$lists .label" ),
				'listValue' => self::text( __( 'Detail values', 'academy' ), "$lists .data" ),
			] + $buttons + [
				'wishlist' => self::control( __( 'Wishlist button', 'academy' ), '.academy-add-wishlist-btn', true ),
				'share'    => self::control( __( 'Share button', 'academy' ), '.academy-share-button', true ),
			],
			'academy/enroll-form'            => [
				'type'  => self::text( __( 'Course type', 'academy' ), '.academy-course-type' ),
				'price' => self::text( __( 'Price', 'academy' ), '.academy-course-price, .academy-course-price *, .academy-enroll-form-shortcode__price, .academy-enroll-form-shortcode__price *' ),
			] + $buttons,
			'academy/course-price'           => [
				'oldPrice' => self::text( __( 'Old price', 'academy' ), 'del, del *' ),
				'price'    => self::text( __( 'Sale price', 'academy' ), 'ins, ins *', false ),
			],
			'academy/course-meta'            => [
				'icon' => [
					'label'   => __( 'Icons', 'academy' ),
					'color'   => '.academy-course-meta__icon',
					'size'    => '.academy-course-meta__icon',
					'sizeBox' => true,
				],
				'text' => self::text( __( 'Text', 'academy' ), '.academy-course-meta__item span', false ),
			],
			'academy/course-rating'          => [
				'average' => self::text( __( 'Average number', 'academy' ), '.academy-course-rating__average', false ),
				'count'   => self::text( __( 'Review count', 'academy' ), '.academy-course-rating__count', false ),
			],
			'academy/course-instructors'     => [
				'avatar' => self::image( __( 'Photos', 'academy' ), '.academy-course-instructors__avatars', '.academy-course-instructors__avatars img' ),
				'prefix' => self::text( __( 'Text before the names', 'academy' ), '.academy-course-instructors__prefix' ),
				'names'  => self::text( __( 'Names', 'academy' ), '.academy-course-instructors__names, .academy-course-instructors__names a', false ),
			],
			'academy/course-wishlist'        => [
				'icon' => [
					'label' => __( 'Heart icon', 'academy' ),
					'color' => '.academy-icon::before',
					'size'  => '.academy-icon::before',
				],
			],
		];
	}

	/**
	 * The course list blocks.
	 *
	 * @return array
	 */
	private static function catalog() {
		$progress = '.academy-enrolled-progress';

		return [
			'academy/enrolled-courses'  => [
				'card'    => self::card( __( 'Course card', 'academy' ), "{$progress}__card" ),
				'image'   => self::image( __( 'Image', 'academy' ), "{$progress}__media" ),
				'status'  => self::control( __( 'Status label', 'academy' ), "{$progress}__status", true ),
				'title'   => self::text( __( 'Course title', 'academy' ), "{$progress}__title, {$progress}__title a", false ),
				'numbers' => self::text( __( 'Progress numbers', 'academy' ), "{$progress}__numbers, {$progress}__numbers *" ),
				'bar'     => self::bar( __( 'Progress bar', 'academy' ), "{$progress}__bar > *", "{$progress}__bar" ),
				'facts'   => self::text( __( 'Course facts', 'academy' ), "{$progress}__facts, {$progress}__facts *" ),
				'button'  => self::control( __( 'Button', 'academy' ), "{$progress}__button", true ),
				'pages'   => self::control( __( 'Page numbers', 'academy' ), "{$progress}__pagination .page-numbers" ),
			],
			'academy/course-categories' => [
				'card'        => self::card( __( 'Category card', 'academy' ), '.academy-course-categories__link' ),
				'name'        => self::text( __( 'Name', 'academy' ), '.academy-course-categories__name', false ),
				'description' => self::text( __( 'Description', 'academy' ), '.academy-course-categories__description' ),
				'count'       => self::text( __( 'Course count', 'academy' ), '.academy-course-categories__count' ),
				'arrow'       => self::text( __( 'Arrow', 'academy' ), '.academy-course-categories__arrow' ),
			],
			'academy/course-search'     => [
				'input'  => self::control( __( 'Search field', 'academy' ), '.academy-course-search__input' ),
				'button' => self::control( __( 'Search button', 'academy' ), '.academy-course-search__button' ),
			],
			'academy/course-sort'       => [
				'count'  => self::text( __( 'Course count', 'academy' ), '.academy-course-sort__count' ),
				'label'  => self::text( __( '“Sort by” label', 'academy' ), '.academy-course-sort__label' ),
				'select' => self::control( __( 'Dropdown', 'academy' ), '.academy-course-sort__select' ),
			],
			'academy/course-filters'    => [
				'groupTitle' => self::text( __( 'Group titles', 'academy' ), '.academy-course-filters__title' ),
				'options'    => self::text( __( 'Options', 'academy' ), '.academy-course-filters__option, .academy-course-filters__option span', false ),
				'search'     => self::control( __( 'Search field', 'academy' ), '.academy-course-filters__search' ),
				'dropdown'   => self::control( __( 'Dropdown', 'academy' ), '.academy-course-filters__dropdown-control' ),
				'submit'     => self::control( __( 'Apply button', 'academy' ), '.academy-course-filters__submit' ),
				'clear'      => self::text( __( 'Clear link', 'academy' ), '.academy-course-filters__clear' ),
			],
		];
	}

	/**
	 * The dashboard blocks.
	 *
	 * @return array
	 */
	private static function dashboard() {
		$menu     = '.academy-dash-menu';
		$continue = '.academy-dashboard-continue';

		return [
			'academy/dashboard-sidebar'          => [
				'avatar'     => self::image( __( 'Your photo', 'academy' ), '.academy-dash-user__avatar', '.academy-dash-user__avatar, .academy-dash-user__avatar img' ),
				'userName'   => self::text( __( 'Your name', 'academy' ), '.academy-dash-user__text, .academy-dash-user__text *' ),
				'collapse'   => self::control( __( 'Collapse button', 'academy' ), '.academy-dash-sidebar__collapse', true ),
				'viewTabs'   => self::control( __( 'View tabs', 'academy' ), '.academy-dashboard-view-tabs__tab', true ),
				'menuLink'   => self::control( __( 'Menu links', 'academy' ), "$menu a" ),
				'menuIcon'   => self::icon( __( 'Menu icons', 'academy' ), "$menu a .academy-icon" ),
				'menuActive' => self::control( __( 'Current menu link', 'academy' ), "$menu .academy-dashboard-menu__item-current > a" ),
			],
			'academy/dashboard-topbar'           => [
				'menuButton' => self::control( __( 'Menu button', 'academy' ), '.academy-dash-topbar__menu', true ),
				'title'      => self::text( __( 'Page title', 'academy' ), '.academy-dash-topbar__title' ),
			],
			'academy/dashboard-welcome'          => [
				'avatar'  => self::image( __( 'Photo', 'academy' ), '.academy-dash-welcome__avatar', '.academy-dash-welcome__avatar, .academy-dash-welcome__avatar img' ),
				'heading' => self::text( __( 'Greeting', 'academy' ), '.academy-dashboard-welcome__title', false ),
				'date'    => self::text( __( 'Date', 'academy' ), '.academy-dash-welcome__date' ),
			],
			'academy/dashboard-stats'            => [
				'card'  => self::card( __( 'Number card', 'academy' ), '.academy-dash-stats__card' ),
				'icon'  => self::control( __( 'Icon', 'academy' ), '.academy-analytics-card--icon', true ),
				'value' => self::text( __( 'Number', 'academy' ), '.academy-analytics-card--value', false ),
				'label' => self::text( __( 'Name', 'academy' ), '.academy-analytics-card--label' ),
			],
			'academy/dashboard-continue'         => [
				'title'   => self::text( __( 'Heading', 'academy' ), "{$continue}__title" ),
				'card'    => self::card( __( 'Course card', 'academy' ), "{$continue}__course" ),
				'image'   => self::image( __( 'Image', 'academy' ), "{$continue}__thumb" ),
				'name'    => self::text( __( 'Course title', 'academy' ), "{$continue}__name", false ),
				'bar'     => self::bar( __( 'Progress bar', 'academy' ), "{$continue}__bar > span", "{$continue}__bar" ),
				'percent' => self::text( __( 'Percent complete', 'academy' ), "{$continue}__meta" ),
				'cta'     => self::text( __( '“Continue” text', 'academy' ), "{$continue}__cta" ),
			],
			'academy/dashboard-teaching-courses' => [
				'title' => self::text( __( 'Heading', 'academy' ), '.academy-dash-teaching__title' ),
				'head'  => self::control( __( 'Table heading row', 'academy' ), '.academy-table__head-row, .academy-table__header-row-cell' ),
				'cells' => self::text( __( 'Table rows', 'academy' ), '.academy-table__body .academy-table__row-cell, .academy-table__body .academy-table__row-cell a', false ),
			],
			'academy/student-dashboard'          => [
				'sidebar'  => self::card( __( 'Sidebar', 'academy' ), '.academy-frontend-dashboard__sidebar, .academy-dash-sidebar' ),
				'menuLink' => self::control( __( 'Menu links', 'academy' ), ".academy-dashboard-menu a, $menu a" ),
				'menuIcon' => self::icon( __( 'Menu icons', 'academy' ), ".academy-dashboard-menu a .academy-icon, $menu a .academy-icon" ),
				'title'    => self::text( __( 'Page title', 'academy' ), '.academy-topbar-heading, .academy-dash-topbar__title' ),
				'greeting' => self::text( __( 'Greeting', 'academy' ), '.academy-dashboard-welcome__title' ),
				'card'     => self::card( __( 'Number card', 'academy' ), '.academy-analytics-cards--card, .academy-dash-stats__card' ),
				'value'    => self::text( __( 'Numbers', 'academy' ), '.academy-analytics-card--value' ),
				'label'    => self::text( __( 'Number names', 'academy' ), '.academy-analytics-card--label' ),
			],
		];
	}

	/**
	 * Log in, registration and certificate forms.
	 *
	 * @return array
	 */
	private static function forms() {
		$login    = [
			'label'  => self::text( __( 'Field labels', 'academy' ), '.academy-form-group > label' ),
			'input'  => self::control( __( 'Fields', 'academy' ), '.academy-form-control' ),
			'button' => self::control( __( 'Button', 'academy' ), '.academy-form-group .academy-btn' ),
		];
		$register = [
			'label'  => self::text( __( 'Field labels', 'academy' ), '.academy-form-group > label' ),
			'input'  => self::control( __( 'Fields', 'academy' ), '.academy-form-control' ),
			'choice' => self::text( __( 'Checkbox text', 'academy' ), '.academy-form-check-label' ),
			'button' => self::control( __( 'Button', 'academy' ), '.academy-reg-form .academy-btn' ),
		];
		$field    = [
			'label'    => self::text( __( 'Label', 'academy' ), '.academy-reg-form__label' ),
			'required' => self::text( __( 'Required mark', 'academy' ), '.academy-reg-form__required' ),
			'input'    => self::control( __( 'Field', 'academy' ), '.academy-form-control' ),
			'choice'   => self::text( __( 'Choice text', 'academy' ), '.academy-reg-form__choice' ),
			'help'     => self::text( __( 'Help text', 'academy' ), '.academy-reg-form__help' ),
		];

		return [
			'academy/login-form'                   => [
				'heading'  => self::text( __( 'Heading', 'academy' ), '.academy-login-form-heading' ),
				'remember' => self::text( __( '“Remember me”', 'academy' ), '.academy-form-group__forgetmenot label' ),
				'forgot'   => self::text( __( '“Forgot password” link', 'academy' ), '.academy-form-text-link' ),
				'info'     => self::text( __( 'Sign-up text', 'academy' ), '.academy-login-form-info, .academy-login-form-info a' ),
			] + $login,
			'academy/password-reset-form'          => [
				'heading' => self::text( __( 'Heading', 'academy' ), '.academy-password-reset-form-heading' ),
				'info'    => self::text( __( 'Text under the form', 'academy' ), '.academy-password-reset-form-info, .academy-password-reset-form-info a' ),
			] + $login,
			'academy/student-registration-form'    => $register,
			'academy/instructor-registration-form' => $register,
			'academy/registration-form'            => $field + [
				'button' => self::control( __( 'Button', 'academy' ), '.academy-reg-form__submit' ),
				'login'  => self::text( __( 'Log in text', 'academy' ), '.academy-reg-form__login, .academy-reg-form__login a' ),
			],
			'academy/form-field'                   => $field,
			'academy/certificate-verification'     => [
				'heading'  => self::text( __( 'Heading', 'academy' ), '.academy-certificate-verify__title' ),
				'subtitle' => self::text( __( 'Sub-heading', 'academy' ), '.academy-certificate-verify__subtitle' ),
				'label'    => self::text( __( 'Field label', 'academy' ), '.academy-certificate-verify__form-input-title' ),
				'input'    => self::control( __( 'Field', 'academy' ), '.academy-certificate-verify__form-input input' ),
				'button'   => self::control( __( 'Button', 'academy' ), '.academy-certificate-verify__form-submit' ),
			],
			'academy/social-login'                 => [
				// Google draws this button itself, so it can only be shown or hidden.
				'google'   => [
					'label' => __( 'Google button', 'academy' ),
					'hide'  => '.academy-social-login__google',
				],
				'facebook' => self::control( __( 'Facebook button', 'academy' ), '.academy-social-login__facebook', true ),
				'divider'  => self::text( __( 'Divider', 'academy' ), '.academy-social-login__divider' ),
			],
		];
	}
}

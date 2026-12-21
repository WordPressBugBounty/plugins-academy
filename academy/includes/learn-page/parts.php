<?php
/**
 * The single items of the learn page blocks, and the controls each one has:
 * show or hide, font size and colours. Part of Academy\Blocks\ItemDefinitions.
 *
 * @package Academy
 */

namespace Academy\LearnPage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Parts {

	/**
	 * Block name => item key => what can be changed on it.
	 *
	 * 'hide', 'color', 'background', 'accent' and 'size' are CSS selectors.
	 * An item without one of them has no control for it.
	 *
	 * @return array
	 */
	public static function all() {
		$icon_button = static function ( $label, $selector ) {
			return [
				'label'      => $label,
				'hide'       => $selector,
				'color'      => "$selector, $selector .academy-icon::before",
				'background' => $selector,
				'size'       => "$selector .academy-icon::before",
			];
		};
		$svg_button  = static function ( $label, $selector ) {
			return [
				'label'      => $label,
				'hide'       => $selector,
				'color'      => $selector,
				'background' => $selector,
				'size'       => "$selector svg",
				'sizeBox'    => true,
			];
		};
		$menu_item   = static function ( $label, $selector ) {
			return [
				'label'      => $label,
				'hide'       => $selector,
				'color'      => "$selector, $selector *, $selector .academy-icon::before",
				'background' => $selector,
				'size'       => "$selector, $selector *",
			];
		};
		$text        = static function ( $label, $selector, $can_hide = true ) {
			return [
				'label' => $label,
				'hide'  => $can_hide ? $selector : '',
				'color' => $selector,
				'size'  => $selector,
			];
		};
		$footer_nav  = static function ( $label, $selector ) {
			return [
				'label'      => $label,
				'hide'       => $selector,
				// Keeps its place, so the other two footer items do not move.
				'keepSpace'  => true,
				'color'      => "$selector small, $selector b, $selector .academy-icon::before",
				'background' => $selector,
				'size'       => "$selector b",
			];
		};

		return [
			'academy/learn-topbar'     => [
				'toggle'        => [
					'label'      => __( 'Curriculum button', 'academy' ),
					'hide'       => '.academy-learn-topbar__toggle, .academy-learn-topbar__divider',
					'color'      => '.academy-learn-topbar__toggle',
					'background' => '.academy-learn-topbar__toggle',
					'size'       => '.academy-learn-topbar__toggle-icon',
					'sizeBox'    => true,
				],
				'backIcon'      => [
					'label'   => __( 'Back arrow', 'academy' ),
					'hide'    => '.academy-learn-topbar__back-icon',
					'color'   => '.academy-learn-topbar__back-icon',
					'size'    => '.academy-learn-topbar__back-icon',
					'sizeBox' => true,
				],
				'title'         => $text( __( 'Course title', 'academy' ), '.academy-learn-topbar__title' ),
				'progress'      => [
					'label'       => __( 'Progress', 'academy' ),
					'hide'        => '.academy-learn-progress',
					'color'       => '.academy-learn-progress__text b, .academy-learn-progress__text small',
					'size'        => '.academy-learn-progress__text b',
					'accent'      => '.academy-learn-progress__fill',
					'accentProp'  => [ 'stroke' ],
					'accentLabel' => __( 'Ring colour', 'academy' ),
				],
				'review'        => $icon_button( __( 'Review button', 'academy' ), '.academy-learn-topbar__review' ),
				'notes'         => $icon_button( __( 'Notes button', 'academy' ), '.academy-learn-topbar__notes' ),
				'announcements' => $icon_button( __( 'Announcements button', 'academy' ), '.academy-learn-topbar__announcements' ),
				'qa'            => $icon_button( __( 'Questions button', 'academy' ), '.academy-learn-topbar__qa' ),
				'width'         => $svg_button( __( 'Content width button', 'academy' ), '.academy-learn-topbar__width' ),
				'theme'         => $svg_button( __( 'Dark mode button', 'academy' ), '.academy-learn-topbar__theme' ),
				'menu'          => $icon_button( __( 'More options button', 'academy' ), '.academy-learn-menu > .academy-learn-icon-button' ),
				'favorite'      => $menu_item( __( 'Menu: Favorites', 'academy' ), '.academy-learn-menu__item--favorite' ),
				'share'         => $menu_item( __( 'Menu: Share', 'academy' ), '.academy-learn-menu__item--share' ),
				'exit'          => $menu_item( __( 'Menu: Close course', 'academy' ), '.academy-learn-menu__item--exit' ),
			],
			'academy/learn-curriculum' => [
				'heading'      => $text( __( 'Heading', 'academy' ), '.academy-learn-curriculum__head b' ),
				'progressBar'  => [
					'label'       => __( 'Progress bar', 'academy' ),
					'accent'      => '.academy-learn-bar__fill',
					'accentLabel' => __( 'Bar colour', 'academy' ),
					'background'  => '.academy-learn-bar',
				],
				'progressText' => [
					'label' => __( 'Progress text', 'academy' ),
					'color' => '.academy-learn-curriculum__count, .academy-learn-curriculum__count b',
					'size'  => '.academy-learn-curriculum__count, .academy-learn-curriculum__count b',
				],
				'sectionTitle' => [
					'label'      => __( 'Section title', 'academy' ),
					'color'      => '.academy-learn-section__title',
					'size'       => '.academy-learn-section__title',
					'background' => '.academy-learn-section__toggle',
				],
				'sectionCount' => $text( __( 'Section count', 'academy' ), '.academy-learn-section__count' ),
				'sectionArrow' => [
					'label' => __( 'Section arrow', 'academy' ),
					'hide'  => '.academy-learn-section__caret',
					'color' => '.academy-learn-section__caret::before',
					'size'  => '.academy-learn-section__caret::before',
				],
				'groupTitle'   => $text( __( 'Sub-section title', 'academy' ), '.academy-learn-group__title' ),
				'checkbox'     => [
					'label'       => __( 'Checkbox / lock', 'academy' ),
					'hide'        => '.academy-learn-topic__check',
					'color'       => '.academy-learn-topic__check, .academy-learn-topic__check .academy-icon::before',
					'accent'      => '.academy-learn-topic.is-completed .academy-learn-topic__check',
					'accentProp'  => [ 'background-color', 'border-color' ],
					'accentLabel' => __( 'Completed colour', 'academy' ),
				],
				'topicIcon'    => [
					'label' => __( 'Topic icon', 'academy' ),
					'hide'  => '.academy-learn-topic__icon',
					'color' => '.academy-learn-topic__icon::before',
					'size'  => '.academy-learn-topic__icon::before',
				],
				'topicTitle'   => $text( __( 'Topic title', 'academy' ), '.academy-learn-topic__title', false ),
				'duration'     => [
					'label' => __( 'Lesson length', 'academy' ),
					'color' => '.academy-learn-topic__meta',
					'size'  => '.academy-learn-topic__meta',
				],
				'currentTopic' => [
					'label'       => __( 'Current topic', 'academy' ),
					'background'  => '.academy-learn-topic.is-current',
					'accent'      => '.academy-learn-topic.is-current::before',
					'accentProp'  => [ 'background-color' ],
					'accentLabel' => __( 'Marker colour', 'academy' ),
				],
			],
			'academy/learn-content'    => [
				'eyebrow'  => [
					'label' => __( 'Topic type and number', 'academy' ),
					'hide'  => '.academy-learn-content__eyebrow',
					'color' => '.academy-learn-content__eyebrow, .academy-learn-content__eyebrow .academy-icon::before',
					'size'  => '.academy-learn-content__eyebrow, .academy-learn-content__eyebrow .academy-icon::before',
				],
				'title'    => $text( __( 'Topic title', 'academy' ), '.academy-learn-content__title' ),
				'body'     => [
					'label' => __( 'Topic content', 'academy' ),
					'color' => '.academy-learn-content__body, .academy-learn-content__body p, .academy-learn-content__body li',
					'size'  => '.academy-learn-content__body, .academy-learn-content__body p, .academy-learn-content__body li',
				],
				'comments' => [
					'label' => __( 'Discussion', 'academy' ),
					'hide'  => '.academy-learn-comments',
					'color' => '.academy-learn-comments__title',
					'size'  => '.academy-learn-comments__title',
				],
			],
			'academy/learn-footer'     => [
				'previous' => $footer_nav( __( 'Previous link', 'academy' ), '.academy-learn-footer__nav--previous' ),
				'complete' => [
					'label'      => __( 'Mark as complete button', 'academy' ),
					'hide'       => '.academy-learn-footer__complete',
					'keepSpace'  => true,
					'color'      => '.academy-learn-footer__complete',
					'background' => '.academy-learn-footer__complete',
					'size'       => '.academy-learn-footer__complete',
				],
				'next'     => $footer_nav( __( 'Next link', 'academy' ), '.academy-learn-footer__nav--next' ),
			],
		];
	}
}

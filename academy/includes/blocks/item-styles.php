<?php
/**
 * Show or hide, size and colours for the single items inside a block, as listed
 * in ItemDefinitions.
 *
 * @package Academy
 */

namespace Academy\Blocks;

use Academy\Blocks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ItemStyles {

	/**
	 * Add the attribute to every block that has items, and apply what was chosen
	 * whenever one of them renders.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'register_block_type_args', [ __CLASS__, 'add_attribute' ], 10, 2 );
		add_filter( 'render_block', [ __CLASS__, 'apply' ], 10, 2 );
	}

	/**
	 * The `parts` attribute holds the choices.
	 *
	 * @param array  $args Block type settings.
	 * @param string $name Block name.
	 * @return array
	 */
	public static function add_attribute( $args, $name ) {
		// Checked first: the lists hold translated text, and other plugins
		// register their blocks before translations are ready.
		if ( 0 !== strpos( (string) $name, 'academy/' ) || ! isset( ItemDefinitions::all()[ $name ] ) ) {
			return $args;
		}
		$args['attributes']          = isset( $args['attributes'] ) ? $args['attributes'] : [];
		$args['attributes']['parts'] = [
			'type'    => 'object',
			'default' => [],
		];

		return $args;
	}

	/**
	 * What the block editor needs: it draws the panels, and writes the same CSS
	 * for its preview.
	 *
	 * @return array
	 */
	public static function editor_config() {
		$config = [];
		foreach ( ItemDefinitions::all() as $block => $items ) {
			foreach ( $items as $key => $item ) {
				$config[ $block ][] = [ 'key' => $key ] + $item;
			}
		}

		return $config;
	}

	/**
	 * Mark a rendered block and add its CSS to the page.
	 *
	 * The CSS goes through the style queue, not the block's markup: Academy's
	 * templates filter block output and drop style tags from it.
	 *
	 * @param string $content Block markup.
	 * @param array  $block   Parsed block.
	 * @return string
	 */
	public static function apply( $content, $block ) {
		if ( empty( $block['attrs']['parts'] ) || '' === trim( $content ) || ! class_exists( '\WP_HTML_Tag_Processor' ) ) {
			return $content;
		}
		$name  = (string) $block['blockName'];
		$class = 'academy-items-' . substr( md5( $name . wp_json_encode( $block['attrs']['parts'] ) ), 0, 8 );
		$css   = self::css( $name, $block['attrs'], '.' . $class );
		if ( '' === $css ) {
			return $content;
		}

		$tags = new \WP_HTML_Tag_Processor( $content );
		while ( $tags->next_tag() ) {
			if ( ! in_array( $tags->get_tag(), [ 'STYLE', 'SCRIPT' ], true ) ) {
				$tags->add_class( $class );
				break;
			}
		}

		if ( ! wp_style_is( $class, 'registered' ) ) {
			wp_register_style( $class, false, [], ACADEMY_VERSION );
			wp_enqueue_style( $class );
			wp_add_inline_style( $class, \Academy\Helper::esc_css( $css ) );
		}

		return $tags->get_updated_html();
	}

	/**
	 * The CSS for what was changed on one block. The block editor writes the same
	 * rules in shared/item-styles.js.
	 *
	 * @param string $block      Block name.
	 * @param array  $attributes Block attributes.
	 * @param string $scope      Selector every rule starts with.
	 * @return string
	 */
	public static function css( $block, array $attributes, $scope ) {
		$chosen = isset( $attributes['parts'] ) ? (array) $attributes['parts'] : [];
		$items  = ItemDefinitions::all()[ $block ] ?? [];
		$css    = '';

		foreach ( $items as $key => $item ) {
			if ( empty( $chosen[ $key ] ) ) {
				continue;
			}
			$values = (array) $chosen[ $key ];

			if ( ! empty( $item['hide'] ) && isset( $values['hidden'] ) && wp_validate_boolean( $values['hidden'] ) ) {
				$css .= self::rule( $scope, $item['hide'], empty( $item['keepSpace'] ) ? [ 'display' => 'none' ] : [ 'visibility' => 'hidden' ] );
				continue;
			}

			if ( ! empty( $item['size'] ) && ! empty( $values['size'] ) ) {
				$size = max( 8, min( 96, (int) $values['size'] ) ) . 'px';
				if ( empty( $item['sizeBox'] ) ) {
					$declarations = [ 'font-size' => $size ];
				} else {
					$declarations = [
						'width'  => $size,
						'height' => $size,
					];
					if ( ! empty( $item['minBox'] ) ) {
						$declarations['min-width']  = $size;
						$declarations['min-height'] = $size;
					}
				}
				$css .= self::rule( $scope, $item['size'], $declarations );
			}

			$colors = [
				'color'      => [ 'color' ],
				'background' => [ 'background-color' ],
				'accent'     => $item['accentProp'] ?? [ 'background' ],
			];
			foreach ( $colors as $name => $properties ) {
				if ( empty( $item[ $name ] ) || empty( $values[ $name ] ) || ! Blocks::is_color( $values[ $name ] ) ) {
					continue;
				}
				$declarations = array_fill_keys( $properties, $values[ $name ] ) + ( $item[ $name . 'Extra' ] ?? [] );
				$css         .= self::rule( $scope, $item[ $name ], $declarations );
			}
		}//end foreach

		return $css;
	}

	/**
	 * One rule. These are choices made on this very block, so they win over the
	 * stylesheet and the theme.
	 *
	 * @param string $scope        Selector the rule starts with.
	 * @param string $selectors    Comma separated selectors.
	 * @param array  $declarations Property => value.
	 * @return string
	 */
	private static function rule( $scope, $selectors, array $declarations ) {
		$scoped = array_map(
			static function ( $selector ) use ( $scope ) {
				return $scope . ' ' . trim( $selector );
			},
			explode( ',', $selectors )
		);
		$body = '';
		foreach ( $declarations as $property => $value ) {
			$body .= $property . ':' . $value . '!important;';
		}

		return implode( ',', $scoped ) . '{' . $body . '}';
	}
}

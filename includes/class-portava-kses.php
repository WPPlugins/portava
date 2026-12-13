<?php
/**
 * Escaping for rendered Portava markup, applied where it is echoed.
 *
 * Every card, tab row and directory listing the plugin prints goes through
 * wp_kses() with allowed_html() at the point of output. The list is WordPress's
 * own 'post' list plus exactly the tags and attributes Portava's templates
 * produce that 'post' does not allow: the category tab row (buttons, the
 * "More" select, its chevron SVG and the ARIA state on each), the card
 * wrappers' data attributes, and link/image attributes such as tabindex.
 * Starting from 'post' keeps a theme's copy of a card partial working when it
 * adds ordinary markup (a <time>, a <strong>); the portava_allowed_html filter
 * extends the list further.
 *
 * JSON-LD is not HTML and is never put through kses: print_json_ld() prints
 * it with wp_print_inline_script_tag().
 *
 * @package Portava
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Portava_Kses' ) ) {

	class Portava_Kses {

		/**
		 * The tags and attributes Portava's own templates and tab row emit.
		 * Each is listed in full (not left to 'post' or its global attributes)
		 * so the list reads as a record of what the plugin prints.
		 *
		 * @return array<string, array<string, bool>>
		 */
		public static function portava_tags() {
			return array(
				'div'     => array(
					'class'                  => true,
					'style'                  => true,
					'hidden'                 => true,
					'role'                   => true,
					'aria-label'             => true,
					'data-portava-tabs'      => true,
					'data-portava-limit'     => true,
					'data-portava-status'    => true,
					'data-portava-tab-item'  => true,
					'data-portava-category'  => true,
				),
				'article' => array(
					'class' => true,
				),
				'h3'      => array(
					'class' => true,
				),
				'p'       => array(
					'class'                   => true,
					'role'                    => true,
					'aria-live'               => true,
					'data-portava-tab-status' => true,
				),
				'span'    => array(
					'class'       => true,
					'aria-hidden' => true,
				),
				'a'       => array(
					'href'        => true,
					'class'       => true,
					'target'      => true,
					'rel'         => true,
					'tabindex'    => true,
					'aria-hidden' => true,
				),
				'img'     => array(
					'src'     => true,
					'alt'     => true,
					'loading' => true,
					'class'   => true,
					'width'   => true,
					'height'  => true,
				),
				'button'  => array(
					'type'             => true,
					'class'            => true,
					'aria-pressed'     => true,
					'aria-haspopup'    => true,
					'data-portava-tab' => true,
				),
				'select'  => array(
					'class'                   => true,
					'aria-label'              => true,
					'data-portava-tab-select' => true,
				),
				'option'  => array(
					'value'    => true,
					'selected' => true,
				),
				'svg'     => array(
					'class'           => true,
					'viewbox'         => true,
					'width'           => true,
					'height'          => true,
					'fill'            => true,
					'stroke'          => true,
					'stroke-width'    => true,
					'stroke-linecap'  => true,
					'stroke-linejoin' => true,
					'aria-hidden'     => true,
					'focusable'       => true,
					'xmlns'           => true,
				),
				'path'    => array(
					'd' => true,
				),
			);
		}

		/**
		 * The allowed-HTML list for wp_kses() on rendered Portava markup.
		 *
		 * @return array<string, array<string, mixed>>
		 */
		public static function allowed_html() {
			$allowed = wp_kses_allowed_html( 'post' );

			foreach ( self::portava_tags() as $tag => $attributes ) {
				$allowed[ $tag ] = isset( $allowed[ $tag ] ) && is_array( $allowed[ $tag ] )
					? array_merge( $allowed[ $tag ], $attributes )
					: $attributes;
			}

			/**
			 * Filters the tags and attributes allowed in rendered Portava markup.
			 *
			 * For a theme whose copy of a Portava template prints markup this
			 * list does not already allow.
			 *
			 * @param array $allowed wp_kses() allowed-HTML array.
			 */
			return apply_filters( 'portava_allowed_html', $allowed );
		}

		/**
		 * The JSON-LD script element as a string, for render paths that
		 * return markup to WordPress (shortcodes, blocks) rather than echo it.
		 * HEX_TAG and HEX_AMP keep every < > & out of the payload, so nothing
		 * in the data can close the element or start markup.
		 *
		 * @param array $nodes schema.org nodes.
		 * @return string The script element, or '' when there are no nodes.
		 */
		public static function json_ld_tag( array $nodes ) {
			if ( ! $nodes ) {
				return '';
			}
			return '<script type="application/ld+json">' . wp_json_encode( $nodes, JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>';
		}

		/**
		 * Print the JSON-LD script element, for render paths that echo.
		 *
		 * @param array $nodes schema.org nodes.
		 */
		public static function print_json_ld( array $nodes ) {
			if ( ! $nodes ) {
				return;
			}
			wp_print_inline_script_tag(
				(string) wp_json_encode( $nodes, JSON_HEX_TAG | JSON_HEX_AMP ),
				array( 'type' => 'application/ld+json' )
			);
		}
	}
}

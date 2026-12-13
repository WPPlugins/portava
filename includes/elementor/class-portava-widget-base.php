<?php
/**
 * Shared base for Portava's Elementor widgets.
 *
 * Only ever required from the elementor/widgets/register hook, so
 * \Elementor\Widget_Base exists by the time this file parses the class.
 *
 * @package Portava
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
	// Second line of defence: without Elementor there is nothing to extend.
	return;
}

if ( ! class_exists( 'Portava_Widget_Base' ) ) {

	abstract class Portava_Widget_Base extends \Elementor\Widget_Base {

		/**
		 * @return string[]
		 */
		public function get_categories() {
			return array( Portava_Elementor::CATEGORY );
		}

		/**
		 * The shared stylesheet loads with the widget — including inside the
		 * editor preview iframe.
		 *
		 * @return string[]
		 */
		public function get_style_depends() {
			return array( Portava_Plugin::STYLE_HANDLE );
		}

		/**
		 * The category-tabs script, declared rather than enqueued at render so
		 * Elementor loads it in the editor preview too. Tiny, and inert on a
		 * page without tabs.
		 *
		 * @return string[]
		 */
		public function get_script_depends() {
			return array( Portava_Tabs::SCRIPT_HANDLE );
		}

		/**
		 * Elementor switchers store 'yes' or ''.
		 *
		 * @param array  $settings Widget settings.
		 * @param string $key      Setting key.
		 * @param bool   $fallback Value when the setting is absent.
		 * @return bool
		 */
		protected function portava_bool( array $settings, $key, $fallback = true ) {
			if ( ! isset( $settings[ $key ] ) ) {
				return $fallback;
			}
			return 'yes' === $settings[ $key ];
		}
	}
}

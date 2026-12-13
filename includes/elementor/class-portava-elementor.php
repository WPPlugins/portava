<?php
/**
 * Elementor bridge. Safe to load unconditionally: nothing here references an
 * Elementor symbol until Elementor itself has fired its hooks.
 *
 * @package Portava
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Portava_Elementor' ) ) {

	class Portava_Elementor {

		const CATEGORY = 'portava';

		/**
		 * Runs on plugins_loaded, after every plugin file is included — so
		 * did_action() is decisive and the whole bridge is a no-op without
		 * Elementor.
		 */
		public static function register() {
			if ( ! did_action( 'elementor/loaded' ) ) {
				return;
			}

			add_action( 'elementor/widgets/register', array( __CLASS__, 'register_widgets' ) );
			add_action( 'elementor/elements/categories_registered', array( __CLASS__, 'register_category' ) );
		}

		/**
		 * The widget files extend \Elementor\Widget_Base, so they are required
		 * here — inside the register hook — and nowhere earlier.
		 *
		 * @param \Elementor\Widgets_Manager $widgets_manager Elementor's widgets manager.
		 */
		public static function register_widgets( $widgets_manager ) {
			require_once PORTAVA_PLUGIN_DIR . 'includes/elementor/class-portava-widget-base.php';
			require_once PORTAVA_PLUGIN_DIR . 'includes/elementor/class-portava-events-widget.php';
			require_once PORTAVA_PLUGIN_DIR . 'includes/elementor/class-portava-news-widget.php';
			require_once PORTAVA_PLUGIN_DIR . 'includes/elementor/class-portava-directory-widget.php';

			if ( class_exists( 'Portava_Events_Widget' ) ) {
				$widgets_manager->register( new Portava_Events_Widget() );
			}

			if ( class_exists( 'Portava_News_Widget' ) ) {
				$widgets_manager->register( new Portava_News_Widget() );
			}

			if ( class_exists( 'Portava_Directory_Widget' ) ) {
				$widgets_manager->register( new Portava_Directory_Widget() );
			}
		}

		/**
		 * @param \Elementor\Elements_Manager $elements_manager Elementor's elements manager.
		 */
		public static function register_category( $elements_manager ) {
			$elements_manager->add_category(
				self::CATEGORY,
				array(
					'title' => __( 'Portava', 'portava' ),
					'icon'  => 'eicon-calendar',
				)
			);
		}
	}
}

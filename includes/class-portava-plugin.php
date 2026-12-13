<?php
/**
 * Plugin singleton: wires files, hooks and surfaces together.
 *
 * @package Portava
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Portava_Plugin' ) ) {

	final class Portava_Plugin {

		/**
		 * Shared stylesheet handle, enqueued only when something Portava renders.
		 */
		const STYLE_HANDLE = 'portava';

		/**
		 * @var Portava_Plugin|null
		 */
		private static $instance = null;

		/**
		 * @var Portava_Settings
		 */
		public $settings;

		/**
		 * @var Portava_Updater|null Null in WordPress.org builds, which ship
		 *                           without the updater file at all.
		 */
		public $updater = null;

		/**
		 * @return Portava_Plugin
		 */
		public static function instance() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		private function __construct() {
			$this->require_files();

			$this->settings = new Portava_Settings();
			$this->settings->register();

			// The require lives HERE, not in require_files(): Plugin Check
			// flags updater CODE in the zip, not merely updater behaviour, so
			// a WordPress.org build defines the kill-switch AND deletes the
			// file — this guard is what lets the same bootstrap serve both.
			if ( ! ( defined( 'PORTAVA_DISABLE_UPDATER' ) && PORTAVA_DISABLE_UPDATER ) ) {
				require_once PORTAVA_PLUGIN_DIR . 'includes/class-portava-updater.php';
				$this->updater = new Portava_Updater();
				$this->updater->register();
			}

			Portava_Key_Bridge::register();

			Portava_Events::register();
			Portava_News::register();
			Portava_Directory::register();
			Portava_Join::register();

			// The content sync: post types always registered (existing synced
			// posts must never orphan on a settings flip), the engine's cron
			// only runs when the setting says so.
			Portava_Sync_Post_Types::register();
			Portava_Sync_Engine::register();

			// Translations are not loaded by hand: WordPress loads the 'portava'
			// text domain itself (since 4.6, just in time, from the language
			// packs translate.wordpress.org builds for the plugin's slug).
			add_action( 'init', array( $this, 'register_assets' ) );
			// After register_assets: block.json names the 'portava-blocks'
			// script by handle, so the handle must exist first.
			add_action( 'init', array( $this, 'register_blocks' ), 20 );
			add_filter( 'block_categories_all', array( __CLASS__, 'add_block_category' ) );

			// Elementor fires elementor/loaded while its own plugin file is included,
			// so by plugins_loaded the did_action() check inside the bridge is decisive.
			add_action( 'plugins_loaded', array( 'Portava_Elementor', 'register' ) );
		}

		private function require_files() {
			require_once PORTAVA_PLUGIN_DIR . 'includes/class-portava-api-client.php';
			require_once PORTAVA_PLUGIN_DIR . 'includes/class-portava-cache.php';
			require_once PORTAVA_PLUGIN_DIR . 'includes/class-portava-settings.php';
			require_once PORTAVA_PLUGIN_DIR . 'includes/class-portava-key-bridge.php';
			require_once PORTAVA_PLUGIN_DIR . 'includes/class-portava-portal-theme.php';
			require_once PORTAVA_PLUGIN_DIR . 'includes/class-portava-renderer.php';
			require_once PORTAVA_PLUGIN_DIR . 'includes/class-portava-kses.php';
			require_once PORTAVA_PLUGIN_DIR . 'includes/class-portava-tabs.php';
			require_once PORTAVA_PLUGIN_DIR . 'includes/modules/class-portava-events.php';
			require_once PORTAVA_PLUGIN_DIR . 'includes/modules/class-portava-news.php';
			require_once PORTAVA_PLUGIN_DIR . 'includes/modules/class-portava-directory.php';
			require_once PORTAVA_PLUGIN_DIR . 'includes/modules/class-portava-join.php';
			require_once PORTAVA_PLUGIN_DIR . 'includes/sync/class-portava-sync-post-types.php';
			require_once PORTAVA_PLUGIN_DIR . 'includes/sync/class-portava-sync-mapper.php';
			require_once PORTAVA_PLUGIN_DIR . 'includes/sync/class-portava-sync-media.php';
			require_once PORTAVA_PLUGIN_DIR . 'includes/sync/class-portava-sync-engine.php';
			require_once PORTAVA_PLUGIN_DIR . 'includes/elementor/class-portava-elementor.php';
			// The Elementor widget classes extend \Elementor\Widget_Base, so their
			// files are required from the register hook only, once Elementor exists.
		}

		public function register_assets() {
			wp_register_style(
				self::STYLE_HANDLE,
				plugins_url( 'assets/css/portava.css', PORTAVA_PLUGIN_FILE ),
				array(),
				PORTAVA_VERSION
			);

			// Category tabs: enqueued by a listing only when it renders them.
			Portava_Tabs::register_script();

			// Build-free by design: the file is the source, the wp.* globals
			// are the dependencies, and there is no asset-manifest step to
			// forget.
			wp_register_script(
				'portava-blocks',
				plugins_url( 'assets/js/portava-blocks.js', PORTAVA_PLUGIN_FILE ),
				array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
				PORTAVA_VERSION,
				true
			);
		}

		/**
		 * The Gutenberg blocks — the third thin surface over the same
		 * module renderers the shortcodes and Elementor widgets call, so the
		 * editor preview (ServerSideRender) is the real front-end markup.
		 *
		 * Rendering is wired here as a callback rather than block.json
		 * `render` files, keeping one registration point and one renderer
		 * call per module instead of three more PHP files saying the same.
		 */
		public function register_blocks() {
			$modules = array(
				'events'    => 'Portava_Events',
				'news'      => 'Portava_News',
				'directory' => 'Portava_Directory',
				'join'      => 'Portava_Join',
			);

			foreach ( $modules as $dir => $module ) {
				register_block_type(
					PORTAVA_PLUGIN_DIR . 'includes/blocks/' . $dir,
					array(
						'render_callback' => function ( $attributes ) use ( $module ) {
							$attributes = is_array( $attributes ) ? $attributes : array();
							// The wrapper carries what the block editor owns —
							// alignwide/alignfull — around markup the module owns.
							$wrapper = function_exists( 'get_block_wrapper_attributes' ) ? get_block_wrapper_attributes() : '';
							return '<div ' . $wrapper . '>' . call_user_func( array( $module, 'render' ), $attributes ) . '</div>';
						},
					)
				);
			}
		}

		/**
		 * @param mixed $categories Registered block categories.
		 * @return mixed Categories with Portava's own group first.
		 */
		public static function add_block_category( $categories ) {
			if ( ! is_array( $categories ) ) {
				return $categories;
			}

			array_unshift(
				$categories,
				array(
					'slug'  => 'portava',
					'title' => __( 'Portava', 'portava' ),
					'icon'  => null,
				)
			);

			return $categories;
		}

		/**
		 * What every module calls before rendering: the stylesheet, plus the
		 * portal's theme accent riding it as an inline custom property.
		 */
		public static function enqueue_front_assets() {
			wp_enqueue_style( self::STYLE_HANDLE );
			Portava_Portal_Theme::add_inline_defaults();
		}
	}
}

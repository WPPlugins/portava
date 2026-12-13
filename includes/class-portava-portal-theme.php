<?php
/**
 * The portal's own theme, applied as the cards' default accent.
 *
 * @package Portava
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Portava_Portal_Theme' ) ) {

	/**
	 * The API's meta endpoint carries the portal's resolved theme as one hex
	 * accent (`portal.theme.accentColor` — the portal's `primary` token, the
	 * colour every button and link over there already wears). Injecting it as
	 * `--portava-portal-accent` on `:root` makes unstyled listings match the
	 * portal out of the box — where the portal uses it: on the selected
	 * category tab. Card titles stay in the text colour, as the portal's own
	 * card titles do (see portava.css).
	 *
	 * Deliberately the LOWEST rung of the accent ladder: the tabs read
	 * `var(--portava-accent, var(--portava-portal-accent, currentColor))`, so
	 * an accent picked in an Elementor widget's Style tab or a shortcode
	 * `accent=""` attribute — both of which set `--portava-accent` — always
	 * beats it. The portal theme fills silence; it never overrules a choice.
	 */
	class Portava_Portal_Theme {

		/**
		 * @var bool Inline CSS attaches once per request, however many grids render.
		 */
		private static $printed = false;

		/**
		 * Attach the portal-accent custom property to the plugin stylesheet.
		 * Call after enqueueing the stylesheet; safe to call repeatedly.
		 */
		public static function add_inline_defaults() {
			if ( self::$printed ) {
				return;
			}
			self::$printed = true;

			$accent = self::accent();
			if ( '' === $accent ) {
				return;
			}

			wp_add_inline_style(
				Portava_Plugin::STYLE_HANDLE,
				':root{--portava-portal-accent:' . $accent . '}'
			);
		}

		/**
		 * The portal's meta document, through the content cache — shared by
		 * the accent below and the settings screen's status card, so one
		 * request a cache-window serves both.
		 *
		 * @return array|WP_Error Decoded meta, or the client's typed error.
		 */
		public static function meta() {
			$client = new Portava_Api_Client();

			$cache_key = '/api/embed/v1/meta|{}|' . md5( Portava_Settings::get_api_key() );

			return Portava_Cache::remember(
				$cache_key,
				Portava_Settings::get_cache_ttl(),
				function () use ( $client ) {
					return $client->get( '/api/embed/v1/meta' );
				}
			);
		}

		/**
		 * The portal's accent, or '' when unknown.
		 *
		 * Fetched through the same cache as content, so a portal theme change
		 * shows up on the cache's clock and an unreachable API costs nothing
		 * beyond the first attempt. The strict hex gate is the security line:
		 * only `#rrggbb` ever reaches a style element, whatever the API — or a
		 * cache poisoned by anything — hands back.
		 *
		 * @return string `#rrggbb` or ''.
		 */
		public static function accent() {
			$meta = self::meta();

			if ( is_wp_error( $meta ) ) {
				return '';
			}

			$accent = isset( $meta['portal']['theme']['accentColor'] ) ? $meta['portal']['theme']['accentColor'] : '';
			if ( ! is_string( $accent ) || ! preg_match( '/^#[0-9a-fA-F]{6}$/', $accent ) ) {
				return '';
			}

			return strtolower( $accent );
		}
	}
}

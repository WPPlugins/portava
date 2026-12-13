<?php
/**
 * Authenticates other plugins' requests to the Portava Embed API.
 *
 * @package Portava
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Portava_Key_Bridge' ) ) {

	/**
	 * Page builders that can loop over a REST endpoint — JetEngine's Listing
	 * Grid is the one this was built for — let a designer compose their own
	 * cards from the Embed API's JSON instead of this plugin's templates. The
	 * awkward part is authentication: without help, the key gets pasted a
	 * second time into the other plugin's endpoint settings, and rotating it
	 * now has two homes to forget.
	 *
	 * So: one filter on core's `http_request_args`, which fires for every
	 * `wp_remote_*` call, adds `X-Portava-Key` to any request aimed at the
	 * configured API base's embed paths that does not already carry a
	 * credential. JetEngine — or anything else fetching server-side — is
	 * configured with no authorization at all and just works.
	 *
	 * Deliberately not an escalation: plugins on a site share one trust
	 * domain (any of them can read the key from the options table already),
	 * the key only reads what the portal chose to publish, and the header is
	 * never added for any other host or path.
	 */
	class Portava_Key_Bridge {

		public static function register() {
			add_filter( 'http_request_args', array( __CLASS__, 'add_key_header' ), 10, 2 );
		}

		/**
		 * @param mixed  $args Request arguments as WordPress assembled them.
		 * @param string $url  Destination URL.
		 * @return mixed Arguments, with the key header added when this is an
		 *               unauthenticated request to the Embed API.
		 */
		public static function add_key_header( $args, $url ) {
			if ( ! is_array( $args ) || ! is_string( $url ) || ! self::is_embed_api_url( $url ) ) {
				return $args;
			}

			$api_key = Portava_Settings::get_api_key();
			if ( '' === $api_key ) {
				return $args;
			}

			if ( ! isset( $args['headers'] ) ) {
				$args['headers'] = array();
			} elseif ( ! is_array( $args['headers'] ) ) {
				// Headers may legally arrive as a raw "Name: value" string;
				// leave those requests alone rather than guess at splicing.
				return $args;
			}

			foreach ( array_keys( $args['headers'] ) as $name ) {
				if ( is_string( $name )
					&& ( 0 === strcasecmp( 'X-Portava-Key', $name ) || 0 === strcasecmp( 'Authorization', $name ) )
				) {
					// The caller brought its own credential — respect it. This
					// is also what keeps this plugin's own API client, which
					// always sets the key itself, out of the bridge's way.
					return $args;
				}
			}

			$args['headers']['X-Portava-Key'] = $api_key;

			return $args;
		}

		/**
		 * True only for the configured base followed by an embed API path.
		 *
		 * Case-insensitive because scheme and host are; a mixed-case path
		 * would merely send the key to the Portava host on a URL that 404s,
		 * never to a different host.
		 *
		 * @param string $url Destination URL.
		 * @return bool
		 */
		private static function is_embed_api_url( $url ) {
			$prefix = Portava_Settings::get_api_base() . '/api/embed/';
			return 0 === strncasecmp( $url, $prefix, strlen( $prefix ) );
		}
	}
}

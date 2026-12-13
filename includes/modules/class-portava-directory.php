<?php
/**
 * Directory module: the one renderer behind the shortcode and the Elementor
 * widget, so the surfaces cannot drift.
 *
 * @package Portava
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Portava_Directory' ) ) {

	class Portava_Directory {

		const ENDPOINT = '/api/embed/v1/directory';

		public static function register() {
			add_shortcode( 'portava_directory', array( __CLASS__, 'shortcode' ) );
		}

		/**
		 * @return array Default render arguments.
		 */
		public static function defaults() {
			return array(
				'limit'         => 12,
				'layout'        => 'grid',
				'columns'       => 3,
				'industry'      => '',
				'show_logo'     => true,
				'show_industry' => true,
				'show_tagline'  => true,
				'empty_message' => __( 'No businesses listed yet.', 'portava' ),
				'accent'        => '',
				// Industry tabs above the list (Portava_Tabs). Ignored when a
				// fixed industry is set — there is nothing left to choose.
				'tabs'          => false,
			);
		}

		/**
		 * [portava_directory] — attributes map 1:1 to render() args; booleans
		 * accept "yes"/"no".
		 *
		 * @param mixed $atts Raw shortcode attributes.
		 * @return string
		 */
		public static function shortcode( $atts ) {
			$atts = is_array( $atts ) ? $atts : array();
			$args = shortcode_atts( self::defaults(), $atts, 'portava_directory' );
			return self::render( $args );
		}

		/**
		 * The rendered listing as one string, for the shortcode and the block,
		 * which return their markup to WordPress rather than echo it.
		 *
		 * @param array $args See defaults().
		 * @return string Markup.
		 */
		public static function render( array $args = array() ) {
			$parts = self::render_parts( $args );
			return $parts['html'];
		}

		/**
		 * Fetch (through the cache) and render the business directory, in the
		 * same { html, schema } shape as the other modules so every echoing
		 * caller escapes the same way. The schema is always empty here: see
		 * the note above the final return.
		 *
		 * @param array $args See defaults().
		 * @return array { html: string, schema: array } Never a fatal: errors
		 *               degrade to the stale copy (in the cache layer) or to
		 *               the empty state.
		 */
		public static function render_parts( array $args = array() ) {
			$args = self::normalize_args( $args );

			// Even the empty state carries plugin classes.
			Portava_Plugin::enqueue_front_assets();

			$tabbed = $args['tabs'] && '' === $args['industry'];

			if ( $tabbed ) {
				$result = Portava_Tabs::fetch_pool( self::ENDPOINT );
			} else {
				$query = array( 'perPage' => $args['limit'] );
				if ( '' !== $args['industry'] ) {
					$query['industry'] = $args['industry'];
				}

				$client = new Portava_Api_Client();

				// The key hash keys the cache too, so rotating the API key never
				// serves content fetched under the old one.
				$cache_key = self::ENDPOINT . '|' . wp_json_encode( $query ) . '|' . md5( Portava_Settings::get_api_key() );

				$result = Portava_Cache::remember(
					$cache_key,
					Portava_Settings::get_cache_ttl(),
					function () use ( $client, $query ) {
						return $client->get( self::ENDPOINT, $query );
					}
				);
			}

			if ( is_wp_error( $result ) ) {
				return array(
					'html'   => self::error_output( $result, $args ),
					'schema' => array(),
				);
			}

			$items = ( isset( $result['items'] ) && is_array( $result['items'] ) ) ? $result['items'] : array();
			if ( ! $items ) {
				return array(
					'html'   => self::empty_output( $args ),
					'schema' => array(),
				);
			}

			$style_vars = array();
			if ( 'grid' === $args['layout'] ) {
				$style_vars['--portava-columns'] = (string) $args['columns'];
			}
			if ( '' !== $args['accent'] ) {
				$style_vars['--portava-accent'] = $args['accent'];
			}

			$template = ( 'list' === $args['layout'] ) ? 'directory-list' : 'directory-grid';

			if ( $tabbed ) {
				$html = Portava_Tabs::render(
					$items,
					$args,
					array(
						'field'      => 'industry',
						'template'   => $template,
						'style_vars' => $style_vars,
						'label_all'  => __( 'All businesses', 'portava' ),
						'label_more' => __( 'More industries', 'portava' ),
						'label_list' => __( 'Filter businesses by industry', 'portava' ),
					)
				);

				if ( null !== $html ) {
					return array(
						'html'   => $html,
						'schema' => array(),
					);
				}

				$items = array_slice( $items, 0, $args['limit'] );
			}

			// No JSON-LD here, unlike the other modules, and deliberately so:
			// a listing has no canonical page of its own, and Organization
			// structured data pointing at a third party's website would assert
			// a relationship this site cannot claim.
			return array(
				'html'   => Portava_Renderer::render(
					$template,
					array(
						'items'      => $items,
						'args'       => $args,
						'style_vars' => $style_vars,
					)
				),
				'schema' => array(),
			);
		}

		/**
		 * @param array $args Raw render args.
		 * @return array Clamped, typed args.
		 */
		private static function normalize_args( array $args ) {
			$args = wp_parse_args( $args, self::defaults() );

			// perPage caps at 50 on the API side.
			$args['limit']   = min( 50, max( 1, absint( $args['limit'] ) ) );
			$args['columns'] = min( 4, max( 1, absint( $args['columns'] ) ) );
			$args['layout']  = ( 'list' === $args['layout'] ) ? 'list' : 'grid';

			$args['industry'] = sanitize_text_field( (string) $args['industry'] );
			$args['accent']   = sanitize_text_field( (string) $args['accent'] );

			$args['empty_message'] = trim( (string) $args['empty_message'] );
			if ( '' === $args['empty_message'] ) {
				$args['empty_message'] = __( 'No businesses listed yet.', 'portava' );
			}

			foreach ( array( 'show_logo', 'show_industry', 'show_tagline', 'tabs' ) as $flag ) {
				$args[ $flag ] = self::to_bool( $args[ $flag ] );
			}

			return $args;
		}

		/**
		 * @param mixed $value Shortcode-style boolean.
		 * @return bool
		 */
		private static function to_bool( $value ) {
			if ( is_bool( $value ) ) {
				return $value;
			}
			$value = strtolower( trim( (string) $value ) );
			return in_array( $value, array( 'yes', 'true', 'on', '1' ), true );
		}

		/**
		 * @param array $args Normalised render args.
		 * @return string The visitor-facing empty state.
		 */
		private static function empty_output( array $args ) {
			return '<div class="portava-empty">' . esc_html( $args['empty_message'] ) . '</div>';
		}

		/**
		 * Visitors only ever see the empty state; configuration problems are
		 * additionally surfaced to administrators — in the page and, for
		 * everyone else's benefit, only as an HTML comment.
		 *
		 * @param WP_Error $error The fetch failure (stale fallback already exhausted).
		 * @param array    $args  Normalised render args.
		 * @return string
		 */
		private static function error_output( $error, array $args ) {
			$output = '';
			$code   = (string) $error->get_error_code();

			$config_codes = array( 'portava_not_configured', 'portava_auth', 'portava_module_off' );
			if ( in_array( $code, $config_codes, true ) ) {
				$output .= '<!-- Portava: ' . esc_html( $code ) . ' -->';

				if ( current_user_can( 'manage_options' ) ) {
					$output .= '<p class="portava-admin-note">'
						. esc_html(
							sprintf(
								/* translators: %s: error detail. */
								__( 'Portava (visible to admins only): %s', 'portava' ),
								$error->get_error_message()
							)
						)
						. '</p>';
				}
			}

			return $output . self::empty_output( $args );
		}
	}
}

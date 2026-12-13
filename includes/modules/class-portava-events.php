<?php
/**
 * Events module: the one renderer behind the shortcode and the Elementor
 * widget, so the surfaces cannot drift.
 *
 * @package Portava
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Portava_Events' ) ) {

	class Portava_Events {

		const ENDPOINT = '/api/embed/v1/events';

		public static function register() {
			add_shortcode( 'portava_events', array( __CLASS__, 'shortcode' ) );
		}

		/**
		 * @return array Default render arguments.
		 */
		public static function defaults() {
			return array(
				'limit'         => 6,
				'layout'        => 'grid',
				'columns'       => 3,
				'category'      => '',
				'show_image'    => true,
				'show_date'     => true,
				'show_venue'    => true,
				'show_summary'  => true,
				'empty_message' => __( 'No upcoming events.', 'portava' ),
				'accent'        => '',
				// Category tabs above the list (Portava_Tabs). Ignored when a
				// fixed category is set — there is nothing left to choose.
				'tabs'          => false,
			);
		}

		/**
		 * [portava_events] — attributes map 1:1 to render() args; booleans
		 * accept "yes"/"no".
		 *
		 * @param mixed $atts Raw shortcode attributes.
		 * @return string
		 */
		public static function shortcode( $atts ) {
			$atts = is_array( $atts ) ? $atts : array();
			$args = shortcode_atts( self::defaults(), $atts, 'portava_events' );
			return self::render( $args );
		}

		/**
		 * The rendered listing as one string, for the shortcode and the block,
		 * which return their markup to WordPress rather than echo it.
		 *
		 * @param array $args See defaults().
		 * @return string Markup plus any JSON-LD script element.
		 */
		public static function render( array $args = array() ) {
			$parts = self::render_parts( $args );
			return $parts['html'] . Portava_Kses::json_ld_tag( $parts['schema'] );
		}

		/**
		 * Fetch (through the cache) and render the events list, keeping the
		 * HTML and the structured data apart: a caller that echoes escapes
		 * the HTML with wp_kses() and prints the JSON-LD on its own
		 * (Portava_Kses).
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

			$tabbed = $args['tabs'] && '' === $args['category'];

			if ( $tabbed ) {
				$result = Portava_Tabs::fetch_pool( self::ENDPOINT );
			} else {
				$query = array( 'perPage' => $args['limit'] );
				if ( '' !== $args['category'] ) {
					$query['category'] = $args['category'];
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

			$template = ( 'list' === $args['layout'] ) ? 'events-list' : 'events-grid';

			if ( $tabbed ) {
				$html = Portava_Tabs::render(
					$items,
					$args,
					array(
						'field'      => 'category',
						'template'   => $template,
						'style_vars' => $style_vars,
						'label_all'  => __( 'All events', 'portava' ),
						'label_more' => __( 'More categories', 'portava' ),
						'label_list' => __( 'Filter events by category', 'portava' ),
					)
				);

				// Structured data describes what the page opens on: the "All" view.
				$items = array_slice( $items, 0, $args['limit'] );

				if ( null !== $html ) {
					return array(
						'html'   => $html,
						'schema' => self::schema( $items ),
					);
				}
			}

			$html = Portava_Renderer::render(
				$template,
				array(
					'items'      => $items,
					'args'       => $args,
					'style_vars' => $style_vars,
				)
			);

			return array(
				'html'   => $html,
				'schema' => self::schema( $items ),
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

			$args['category'] = sanitize_text_field( (string) $args['category'] );
			$args['accent']   = sanitize_text_field( (string) $args['accent'] );

			$args['empty_message'] = trim( (string) $args['empty_message'] );
			if ( '' === $args['empty_message'] ) {
				$args['empty_message'] = __( 'No upcoming events.', 'portava' );
			}

			foreach ( array( 'show_image', 'show_date', 'show_venue', 'show_summary', 'tabs' ) as $flag ) {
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

		/**
		 * One schema.org Event array for the whole list. No offers by design:
		 * pricing, registration and checkout live on the canonical Portava
		 * pages the url field points at.
		 *
		 * @param array $items API event items.
		 * @return array schema.org nodes; empty when nothing qualifies.
		 */
		private static function schema( array $items ) {
			$modes = array(
				'virtual'  => 'https://schema.org/OnlineEventAttendanceMode',
				'hybrid'   => 'https://schema.org/MixedEventAttendanceMode',
				'physical' => 'https://schema.org/OfflineEventAttendanceMode',
			);

			$nodes = array();

			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}

				$name   = isset( $item['title'] ) ? (string) $item['title'] : '';
				$starts = isset( $item['startsAt'] ) ? (string) $item['startsAt'] : '';
				$url    = isset( $item['url'] ) ? (string) $item['url'] : '';

				if ( '' === $name || '' === $starts || '' === $url ) {
					continue;
				}

				$kind = isset( $item['location']['kind'] ) && is_string( $item['location']['kind'] )
					? $item['location']['kind']
					: 'physical';

				$node = array(
					'@context'  => 'https://schema.org',
					'@type'     => 'Event',
					'name'      => $name,
					// The API sends ISO datetimes with their offset; pass them through untouched.
					'startDate' => $starts,
				);

				if ( ! empty( $item['endsAt'] ) && is_string( $item['endsAt'] ) ) {
					$node['endDate'] = $item['endsAt'];
				}

				$node['eventAttendanceMode'] = isset( $modes[ $kind ] ) ? $modes[ $kind ] : $modes['physical'];

				if ( 'virtual' === $kind ) {
					$node['location'] = array(
						'@type' => 'VirtualLocation',
						'url'   => $url,
					);
				} else {
					$place = array( '@type' => 'Place' );
					$venue = isset( $item['location']['venue'] ) ? (string) $item['location']['venue'] : '';
					$city  = isset( $item['location']['city'] ) ? (string) $item['location']['city'] : '';
					if ( '' !== $venue ) {
						$place['name'] = $venue;
					}
					if ( '' !== $city ) {
						$place['address'] = $city;
					}
					$node['location'] = $place;
				}

				if ( ! empty( $item['imageUrl'] ) && is_string( $item['imageUrl'] ) ) {
					$node['image'] = $item['imageUrl'];
				}

				$node['url'] = $url;

				$nodes[] = $node;
			}

			return $nodes;
		}
	}
}

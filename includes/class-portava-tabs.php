<?php
/**
 * Category tabs above a listing: `tabs="yes"` on the shortcode, the
 * "Show category tabs" switch on the block and the Elementor widget.
 *
 * The page loads showing everything ("All"), and a visitor narrows it to one
 * category by clicking a tab — instantly, with no request, because every card
 * a tab can reveal is already in the server-rendered HTML:
 *
 * - The module fetches a POOL rather than `limit` items (the next 100 events,
 *   the latest 100 articles, the first 100 businesses A–Z), and the tabs are
 *   built from the categories present in it, most-used first.
 * - Each card is wrapped in a `.portava-item` marker carrying its category.
 *   On load the first `limit` cards are shown and the rest carry `hidden`; a
 *   tab shows the first `limit` cards of its category. So `limit` means the
 *   same thing on every tab, and without JavaScript the page still reads as
 *   the ordinary "All" listing.
 * - The wrapper is `display: contents`, so the grid and list layouts — and a
 *   theme's copy of a card partial — are untouched.
 *
 * A theme's copy of a LIST template (events-grid.php …) made before tabs
 * existed renders no markers. That is detected from the markup and the
 * listing falls back to the untabbed render, so an old override can never
 * show the whole pool at once.
 *
 * @package Portava
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Portava_Tabs' ) ) {

	class Portava_Tabs {

		const SCRIPT_HANDLE = 'portava-tabs';

		/**
		 * The item key a module stamps onto pooled items; the list templates
		 * hand it to wrap(). Underscored so it can never collide with an API field.
		 */
		const ITEM_KEY = '_portava_tab';

		/**
		 * Present in the markup only when the list template wrapped its cards.
		 */
		const MARKER = 'data-portava-tab-item';

		/**
		 * How many categories get a tab of their own before the rest move into
		 * the "More …" menu.
		 */
		const VISIBLE_TABS = 5;

		/**
		 * @return int How many items a tabbed listing fetches (1–200, default 100).
		 */
		public static function pool_size() {
			$size = (int) apply_filters( 'portava_tabs_pool_size', 100 );
			return min( 200, max( 1, $size ) );
		}

		public static function register_script() {
			wp_register_script(
				self::SCRIPT_HANDLE,
				plugins_url( 'assets/js/portava-tabs.js', PORTAVA_PLUGIN_FILE ),
				array(),
				PORTAVA_VERSION,
				true
			);
		}

		/**
		 * Fetch a feed's pool: pages of 50 (the API's cap) until the pool is
		 * full or the feed runs out. Each page goes through the content cache
		 * on its own key, exactly like an ordinary listing request.
		 *
		 * @param string $endpoint Feed path, e.g. '/api/embed/v1/events'.
		 * @return array|WP_Error { items: array } or the first page's error. A
		 *                        later page that fails only shortens the pool.
		 */
		public static function fetch_pool( $endpoint ) {
			$client   = new Portava_Api_Client();
			$want     = self::pool_size();
			$per_page = min( 50, $want );
			$items    = array();
			$pages    = (int) ceil( $want / $per_page );

			for ( $page = 1; $page <= $pages; $page++ ) {
				$query     = array(
					'perPage' => $per_page,
					'page'    => $page,
				);
				$cache_key = $endpoint . '|' . wp_json_encode( $query ) . '|' . md5( Portava_Settings::get_api_key() );

				$result = Portava_Cache::remember(
					$cache_key,
					Portava_Settings::get_cache_ttl(),
					function () use ( $client, $endpoint, $query ) {
						return $client->get( $endpoint, $query );
					}
				);

				if ( is_wp_error( $result ) ) {
					if ( 1 === $page ) {
						return $result;
					}
					break;
				}

				$batch = ( isset( $result['items'] ) && is_array( $result['items'] ) ) ? $result['items'] : array();
				$items = array_merge( $items, $batch );
				$total = isset( $result['total'] ) ? (int) $result['total'] : 0;

				if ( count( $batch ) < $per_page || count( $items ) >= $total ) {
					break;
				}
			}

			return array( 'items' => array_slice( $items, 0, $want ) );
		}

		/**
		 * Wrap one rendered card in its tab marker. A no-op for items that were
		 * not stamped, which is every item when tabs are off — the untabbed
		 * markup is unchanged.
		 *
		 * @param string $card_html The rendered card partial.
		 * @param mixed  $item      The item the card was rendered from.
		 * @return string
		 */
		public static function wrap( $card_html, $item ) {
			if ( ! is_array( $item ) || ! isset( $item[ self::ITEM_KEY ] ) || ! is_array( $item[ self::ITEM_KEY ] ) ) {
				return (string) $card_html;
			}

			$tab = $item[ self::ITEM_KEY ];

			return '<div class="portava-item" ' . self::MARKER . ' data-portava-category="' . esc_attr( (string) $tab['category'] ) . '"'
				. ( ! empty( $tab['hidden'] ) ? ' hidden' : '' ) . '>'
				. $card_html
				. '</div>';
		}

		/**
		 * The categories in a pool, most-used first, then A–Z.
		 *
		 * @param array  $items Pool items.
		 * @param string $field Item field holding the category ('category' or 'industry').
		 * @return array<string,int> Category name => item count.
		 */
		public static function categories( array $items, $field ) {
			$counts = array();

			foreach ( $items as $item ) {
				$name = self::category_of( $item, $field );
				if ( '' !== $name ) {
					$counts[ $name ] = isset( $counts[ $name ] ) ? $counts[ $name ] + 1 : 1;
				}
			}

			uksort(
				$counts,
				function ( $a, $b ) use ( $counts ) {
					if ( $counts[ $a ] !== $counts[ $b ] ) {
						return $counts[ $b ] - $counts[ $a ];
					}
					return strnatcasecmp( $a, $b );
				}
			);

			return $counts;
		}

		/**
		 * Render a tabbed listing, or say it does not apply.
		 *
		 * @param array $pool   Every item the tabs may reveal, in display order.
		 * @param array $args   Normalised module args (limit, layout, accent …).
		 * @param array $config {
		 *     @type string $field      Item field holding the category.
		 *     @type string $template   List template to render, e.g. 'events-grid'.
		 *     @type array  $style_vars Custom properties for the list wrapper.
		 *     @type string $label_all  The first tab, e.g. "All events".
		 *     @type string $label_more The overflow menu, e.g. "More categories".
		 *     @type string $label_list What the tab row filters, for screen readers.
		 * }
		 * @return string|null The markup, or null when the pool has fewer than
		 *                     two categories (one tab is no choice) or the list
		 *                     template could not carry the tabs — the caller
		 *                     then renders the ordinary listing.
		 */
		public static function render( array $pool, array $args, array $config ) {
			$categories = self::categories( $pool, $config['field'] );
			if ( count( $categories ) < 2 ) {
				return null;
			}

			$limit = (int) $args['limit'];

			$stamped = array();
			foreach ( array_values( $pool ) as $index => $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$item[ self::ITEM_KEY ] = array(
					'category' => self::category_of( $item, $config['field'] ),
					'hidden'   => $index >= $limit,
				);
				$stamped[] = $item;
			}

			$list = Portava_Renderer::render(
				$config['template'],
				array(
					'items'      => $stamped,
					'args'       => $args,
					'style_vars' => $config['style_vars'],
				)
			);

			// A theme's older copy of the list template: no markers, so no tabs.
			if ( false === strpos( $list, self::MARKER ) ) {
				return null;
			}

			wp_enqueue_script( self::SCRIPT_HANDLE );

			$wrapper_vars = array();
			if ( '' !== (string) $args['accent'] ) {
				$wrapper_vars['--portava-accent'] = $args['accent'];
			}

			$names    = array_keys( $categories );
			$as_tabs  = array_slice( $names, 0, self::VISIBLE_TABS );
			$in_menu  = array_slice( $names, self::VISIBLE_TABS );
			$chevron  = '<svg class="portava-tab-chevron" viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m6 9 6 6 6-6" /></svg>';

			$html  = '<div class="portava-tabbed" data-portava-tabs data-portava-limit="' . esc_attr( (string) $limit ) . '"'
				/* translators: %1$s: the selected category, e.g. "Networking". %2$s: how many items are shown. */
				. ' data-portava-status="' . esc_attr( __( '%1$s: %2$s shown', 'portava' ) ) . '"'
				. Portava_Renderer::style_attr( $wrapper_vars ) . '>';
			$html .= '<div class="portava-tabs" role="group" aria-label="' . esc_attr( $config['label_list'] ) . '">';
			$html .= self::tab_button( '', $config['label_all'], true );

			foreach ( $as_tabs as $name ) {
				$html .= self::tab_button( $name, $name, false );
			}

			if ( $in_menu ) {
				$html .= '<span class="portava-tab-more">';
				$html .= '<select class="portava-tab portava-tab-select" data-portava-tab-select aria-label="' . esc_attr( $config['label_more'] ) . '">';
				$html .= '<option value="">' . esc_html( $config['label_more'] ) . '</option>';
				foreach ( $in_menu as $name ) {
					$html .= '<option value="' . esc_attr( $name ) . '">' . esc_html( $name ) . '</option>';
				}
				$html .= '</select>' . $chevron . '</span>';
			}

			$html .= '</div>';
			$html .= '<p class="portava-sr-only" role="status" aria-live="polite" data-portava-tab-status></p>';
			$html .= $list;
			$html .= '</div>';

			return $html;
		}

		/**
		 * @param string $value  Category name, '' for "All".
		 * @param string $label  Visible text.
		 * @param bool   $active Whether it starts selected.
		 * @return string
		 */
		private static function tab_button( $value, $label, $active ) {
			return '<button type="button" class="portava-tab' . ( $active ? ' is-active' : '' ) . '"'
				. ' data-portava-tab="' . esc_attr( $value ) . '"'
				. ' aria-pressed="' . ( $active ? 'true' : 'false' ) . '">'
				. esc_html( $label )
				. '</button>';
		}

		/**
		 * @param mixed  $item  One item.
		 * @param string $field Category field.
		 * @return string Trimmed category, '' when absent.
		 */
		private static function category_of( $item, $field ) {
			if ( ! is_array( $item ) || ! isset( $item[ $field ] ) || ! is_string( $item[ $field ] ) ) {
				return '';
			}
			return trim( $item[ $field ] );
		}
	}
}

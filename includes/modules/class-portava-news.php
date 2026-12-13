<?php
/**
 * News module: the one renderer behind the shortcode, the block and the
 * Elementor widget, so the surfaces cannot drift.
 *
 * Unlike events and the directory, news does NOT render from the feed. News
 * is members-only on the portal — a signed-out visitor there meets a sign-in
 * prompt — so this site is where the public reads it: the content sync
 * stores every published article in full as a "Portava News" post with a
 * page of its own, and the cards here are built from THOSE posts and link to
 * THOSE pages. One source for the list and the read, no link back to the
 * portal anywhere. That is also why news needs content sync switched on;
 * with it off the module says so (to administrators) and shows the empty
 * state (to everyone else).
 *
 * @package Portava
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Portava_News' ) ) {

	class Portava_News {

		/** The feed the SYNC reads. Nothing here fetches it directly. */
		const ENDPOINT = '/api/embed/v1/news';

		public static function register() {
			add_shortcode( 'portava_news', array( __CLASS__, 'shortcode' ) );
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
				'show_excerpt'  => true,
				'empty_message' => __( 'No news yet.', 'portava' ),
				'accent'        => '',
				// Category tabs above the list (Portava_Tabs). Ignored when a
				// fixed category is set — there is nothing left to choose.
				'tabs'          => false,
			);
		}

		/**
		 * [portava_news] — attributes map 1:1 to render() args; booleans
		 * accept "yes"/"no".
		 *
		 * @param mixed $atts Raw shortcode attributes.
		 * @return string
		 */
		public static function shortcode( $atts ) {
			$atts = is_array( $atts ) ? $atts : array();
			$args = shortcode_atts( self::defaults(), $atts, 'portava_news' );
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
		 * Query the synced news posts and render the list, keeping the HTML
		 * and the structured data apart: a caller that echoes escapes the
		 * HTML with wp_kses() and prints the JSON-LD on its own (Portava_Kses).
		 *
		 * @param array $args See defaults().
		 * @return array { html: string, schema: array } Never a fatal:
		 *               nothing here leaves the site.
		 */
		public static function render_parts( array $args = array() ) {
			$args = self::normalize_args( $args );

			// Even the empty state carries plugin classes.
			Portava_Plugin::enqueue_front_assets();

			if ( ! Portava_Settings::is_sync_enabled() ) {
				return array(
					'html'   => self::sync_off_output( $args ),
					'schema' => array(),
				);
			}

			$tabbed = $args['tabs'] && '' === $args['category'];

			// Tabs need every article a tab can reveal; a local query, so the
			// larger pool costs no request to Portava.
			$items = self::items( $args, $tabbed ? Portava_Tabs::pool_size() : $args['limit'] );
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

			$template = ( 'list' === $args['layout'] ) ? 'news-list' : 'news-grid';

			if ( $tabbed ) {
				$html = Portava_Tabs::render(
					$items,
					$args,
					array(
						'field'      => 'category',
						'template'   => $template,
						'style_vars' => $style_vars,
						'label_all'  => __( 'All news', 'portava' ),
						'label_more' => __( 'More categories', 'portava' ),
						'label_list' => __( 'Filter news by category', 'portava' ),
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
		 * The newest synced articles, shaped exactly as the card partial has
		 * always been fed (title, url, excerpt, imageUrl, publishedAt,
		 * category) — so a theme's copy of `partials/card-news.php` keeps
		 * working — with `url` now the post's own permalink.
		 *
		 * @param array $args  Normalised render args.
		 * @param int   $count How many articles to return.
		 * @return array[] Card items, newest first.
		 */
		private static function items( array $args, $count ) {
			$query_args = array(
				'post_type'           => Portava_Sync_Post_Types::NEWS,
				'post_status'         => 'publish',
				'posts_per_page'      => (int) $count,
				// The sync mirrors the publish date into post_date.
				'orderby'             => 'date',
				'order'               => 'DESC',
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
			);

			if ( '' !== $args['category'] ) {
				// The category is a real term (the sync writes it). Its posts
				// are looked up through the term relationship directly — one
				// indexed read, no tax_query JOIN (and no slow-query sniff) —
				// and the taxonomy's query var is no use here anyway: it is
				// not publicly queryable, so core drops that var on the front
				// end. A category nobody has published under yields the empty
				// state rather than every article.
				$term = self::category_term( $args['category'] );
				if ( ! $term ) {
					return array();
				}
				$in_term = get_objects_in_term( $term->term_id, Portava_Sync_Post_Types::TAX_NEWS_CATEGORY );
				if ( is_wp_error( $in_term ) || ! $in_term ) {
					return array();
				}
				$query_args['post__in'] = array_map( 'intval', $in_term );
			}

			$query = new WP_Query( $query_args );
			$items = array();

			foreach ( $query->posts as $post ) {
				if ( $post instanceof WP_Post ) {
					$items[] = self::item_from_post( $post );
				}
			}

			return $items;
		}

		/**
		 * @param string $category As typed into the shortcode/widget — the
		 *                         name the portal shows, or the term's slug.
		 * @return WP_Term|null
		 */
		private static function category_term( $category ) {
			$taxonomy = Portava_Sync_Post_Types::TAX_NEWS_CATEGORY;
			$term     = get_term_by( 'name', $category, $taxonomy );
			if ( ! $term ) {
				$term = get_term_by( 'slug', sanitize_title( $category ), $taxonomy );
			}
			return ( $term instanceof WP_Term ) ? $term : null;
		}

		/**
		 * @param WP_Post $post A synced news post.
		 * @return array One card item.
		 */
		private static function item_from_post( WP_Post $post ) {
			// The featured image once it has downloaded; the remote URL the
			// sync keeps as a fallback while it is still owed.
			$image = get_the_post_thumbnail_url( $post, 'large' );
			if ( ! $image ) {
				$image = (string) get_post_meta( $post->ID, 'portava_image_url', true );
			}

			$published = (string) get_post_meta( $post->ID, 'portava_published_at', true );
			if ( '' === $published ) {
				$published = (string) get_post_time( 'c', true, $post );
			}

			$category = (string) get_post_meta( $post->ID, 'portava_category', true );

			// Raw columns, not get_the_title(): the sync stored them already
			// sanitised, and the card escapes on output — filtered copies
			// would arrive with entities the escape then doubles.
			return array(
				'id'          => (string) get_post_meta( $post->ID, Portava_Sync_Engine::ID_META, true ),
				'title'       => (string) $post->post_title,
				'url'         => (string) get_permalink( $post ),
				'excerpt'     => (string) $post->post_excerpt,
				'imageUrl'    => ( '' !== (string) $image ) ? (string) $image : null,
				'publishedAt' => $published,
				'category'    => ( '' !== $category ) ? $category : null,
			);
		}

		/**
		 * @param array $args Raw render args.
		 * @return array Clamped, typed args.
		 */
		private static function normalize_args( array $args ) {
			$args = wp_parse_args( $args, self::defaults() );

			$args['limit']   = min( 50, max( 1, absint( $args['limit'] ) ) );
			$args['columns'] = min( 4, max( 1, absint( $args['columns'] ) ) );
			$args['layout']  = ( 'list' === $args['layout'] ) ? 'list' : 'grid';

			$args['category'] = sanitize_text_field( (string) $args['category'] );
			$args['accent']   = sanitize_text_field( (string) $args['accent'] );

			$args['empty_message'] = trim( (string) $args['empty_message'] );
			if ( '' === $args['empty_message'] ) {
				$args['empty_message'] = __( 'No news yet.', 'portava' );
			}

			foreach ( array( 'show_image', 'show_date', 'show_excerpt', 'tabs' ) as $flag ) {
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
		 * Visitors only ever see the empty state; the reason — content sync
		 * is off, and news lives on this site only through it — is surfaced
		 * to administrators in the page and, for everyone else's benefit,
		 * only as an HTML comment. Same shape as the events module's
		 * configuration notes.
		 *
		 * @param array $args Normalised render args.
		 * @return string
		 */
		private static function sync_off_output( array $args ) {
			$output = '<!-- Portava: portava_sync_off -->';

			if ( current_user_can( 'manage_options' ) ) {
				$output .= '<p class="portava-admin-note">'
					. esc_html(
						sprintf(
							/* translators: %s: error detail. */
							__( 'Portava (visible to admins only): %s', 'portava' ),
							__( 'News is published on this site through content sync. Switch on "Sync content into WordPress" under Settings → Portava to show it here.', 'portava' )
						)
					)
					. '</p>';
			}

			return $output . self::empty_output( $args );
		}

		/**
		 * One schema.org NewsArticle array for the whole list, each pointing
		 * at the article's page on THIS site — the canonical home. No author
		 * objects by design: the feed carries no authors, and crediting the
		 * portal or the site instead would misattribute the piece.
		 *
		 * @param array $items Card items.
		 * @return array schema.org nodes; empty when nothing qualifies.
		 */
		private static function schema( array $items ) {
			$nodes = array();

			foreach ( $items as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}

				$headline  = isset( $item['title'] ) ? (string) $item['title'] : '';
				$published = isset( $item['publishedAt'] ) ? (string) $item['publishedAt'] : '';
				$url       = isset( $item['url'] ) ? (string) $item['url'] : '';

				if ( '' === $headline || '' === $published || '' === $url ) {
					continue;
				}

				$node = array(
					'@context'      => 'https://schema.org',
					'@type'         => 'NewsArticle',
					'headline'      => $headline,
					// ISO instants, passed through untouched.
					'datePublished' => $published,
				);

				if ( ! empty( $item['imageUrl'] ) && is_string( $item['imageUrl'] ) ) {
					$node['image'] = $item['imageUrl'];
				}

				if ( ! empty( $item['category'] ) && is_string( $item['category'] ) ) {
					$node['articleSection'] = $item['category'];
				}

				$node['url'] = $url;

				$nodes[] = $node;
			}

			return $nodes;
		}
	}
}

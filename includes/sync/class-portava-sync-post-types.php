<?php
/**
 * The synced content's shape inside WordPress: post types, taxonomies, meta —
 * and every guard that keeps the copies from competing with the canonical
 * pages.
 *
 * Why local post types exist at all: Elementor Pro's Loop Grid and JetEngine's
 * Listing Grid design over WP_Query, so "loop over portal content" means the
 * content must BE posts. The sync engine (class-portava-sync-engine.php)
 * writes them; this class defines them and polices how the copies behave.
 *
 * Two SEO postures, because the three types are not the same kind of copy:
 *
 * - **Events and businesses are teasers.** The canonical page is elsewhere
 *   (the portal's event page, the business's own website), so a synced
 *   single never renders — template_redirect sends it there — robots get
 *   noindex as the belt, and the types stay out of core sitemaps and site
 *   search. A crawler meets teasers inside pages the site owner designed, or
 *   a redirect to the canonical page.
 *
 * - **News is the article.** News is members-only on the portal — a
 *   signed-out visitor there is shown a title and a sign-in prompt — so the
 *   organisation's own website is where the public reads it. The feed carries
 *   the full body, the synced post stores it, and its single IS the canonical
 *   page: it renders through the theme's ordinary single template, is
 *   indexable, sits in the sitemap, and appears in site search. Nothing on
 *   it links back to the portal.
 *
 * @package Portava
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Portava_Sync_Post_Types' ) ) {

	class Portava_Sync_Post_Types {

		const EVENT    = 'portava_event';
		const NEWS     = 'portava_news';
		const BUSINESS = 'portava_business';

		const TAX_EVENT_CATEGORY = 'portava_event_category';
		const TAX_EVENT_TYPE     = 'portava_event_type';
		const TAX_NEWS_CATEGORY  = 'portava_news_category';
		const TAX_NEWS_TAG       = 'portava_news_tag';
		const TAX_INDUSTRY       = 'portava_industry';

		/** The plugin version whose rewrite rules this site last built. */
		const VERSION_OPTION = 'portava_version';

		public static function register() {
			add_action( 'init', array( __CLASS__, 'register_types' ) );
			add_filter( 'cron_schedules', array( __CLASS__, 'add_cron_intervals' ) );

			// Priority 999: after register_types (10), so a flush writes rules
			// that KNOW the post types. An UPDATE never fires the activation
			// hook, so activation-time flushing alone leaves every updated
			// site routing /portava-news/… with pre-sync rules — permalinks
			// generate, nothing matches them, the theme 404s, and the
			// canonical redirect (which needs a RESOLVED single) never runs.
			// This ran a whole install base into 404s once; the version gate
			// is what makes updates heal themselves on their first request.
			add_action( 'init', array( __CLASS__, 'flush_rewrites_on_version_change' ), 999 );

			// Priority 1: before any theme or SEO plugin builds a page that
			// should never be seen. News is exempt — its single is the page.
			add_action( 'template_redirect', array( __CLASS__, 'redirect_singles' ), 1 );
			add_filter( 'wp_robots', array( __CLASS__, 'noindex_singles' ) );
			add_filter( 'wp_sitemaps_post_types', array( __CLASS__, 'exclude_from_sitemaps' ) );

			// Core flips a future-dated publish to 'future' and schedules it.
			// A September event synced in August must be a live post NOW —
			// its date is the event's, not an embargo.
			add_filter( 'wp_insert_post_data', array( __CLASS__, 'keep_future_dated_published' ), 10, 2 );

			// Core untrashes to 'draft' since 5.6. A reconciled item that
			// reappears upstream must come back as the live post it was.
			add_filter( 'wp_untrash_post_status', array( __CLASS__, 'untrash_to_publish' ), 10, 2 );

			// Elementor builds its Source dropdown from get_post_types() keyed
			// on show_in_nav_menus (its get_public_post_types()) — which the
			// registration below sets. These filters are the belt for a future
			// Elementor narrowing the query: idempotent, two lines, and free
			// when Elementor is absent (the filters simply never fire).
			add_filter( 'elementor/utils/get_public_post_types', array( __CLASS__, 'add_to_elementor_sources' ) );
			add_filter( 'elementor_pro/utils/get_public_post_types', array( __CLASS__, 'add_to_elementor_sources' ) );

			// A ready-made Query ID: a Loop Grid with "Query ID:
			// portava_events_by_start" orders soonest-first by the numeric
			// start meta, no PHP snippet on the customer site. (The built-in
			// "Order By: Date" already works too — the sync mirrors the start
			// into post_date — this hook is for grids that mix filters.)
			add_action( 'elementor/query/portava_events_by_start', array( __CLASS__, 'order_events_by_start' ) );

			add_action( 'admin_notices', array( __CLASS__, 'managed_content_notice' ) );
		}

		/**
		 * @return string[] The three synced post types.
		 */
		public static function post_types() {
			return array( self::EVENT, self::NEWS, self::BUSINESS );
		}

		/**
		 * The types whose singles are TEASERS — never rendered, redirected to
		 * the canonical page, kept out of search engines. News is not among
		 * them: its single is the article's home on this site.
		 *
		 * @return string[]
		 */
		public static function teaser_types() {
			return array( self::EVENT, self::BUSINESS );
		}

		/**
		 * @return string[] The five synced taxonomies.
		 */
		public static function taxonomies() {
			return array(
				self::TAX_EVENT_CATEGORY,
				self::TAX_EVENT_TYPE,
				self::TAX_NEWS_CATEGORY,
				self::TAX_NEWS_TAG,
				self::TAX_INDUSTRY,
			);
		}

		/**
		 * @param string $post_type A post type name.
		 * @return bool Whether it is one of the synced types.
		 */
		public static function is_synced_type( $post_type ) {
			return in_array( (string) $post_type, self::post_types(), true );
		}

		public static function register_types() {
			$common = array(
				'public'              => true,
				// The single resolves — and immediately redirects (below).
				// Loop Grid cards linking "the post" therefore land on the
				// canonical portal page with zero configuration.
				'publicly_queryable'  => true,
				// THE Elementor key: its Source dropdown is get_post_types(
				// array( 'show_in_nav_menus' => true ) ). Explicit, never
				// inherited, so a later tweak to `public` cannot silently
				// empty the dropdown.
				'show_in_nav_menus'   => true,
				'exclude_from_search' => true,
				'has_archive'         => false,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_rest'        => true,
				'menu_position'       => 26,
				'supports'            => array( 'title', 'editor', 'excerpt', 'thumbnail', 'custom-fields' ),
				// Synced, not authored: the "Add New" button disappears, and
				// everything else (edit to inspect, trash) stays. Edits are
				// overwritten by the next sync — the notice below says so.
				'capabilities'        => array( 'create_posts' => 'do_not_allow' ),
				'map_meta_cap'        => true,
			);

			register_post_type(
				self::EVENT,
				array_merge(
					$common,
					array(
						'labels'    => array(
							'name'          => __( 'Portava Events', 'portava' ),
							'singular_name' => __( 'Portava Event', 'portava' ),
						),
						'menu_icon' => 'dashicons-calendar-alt',
						'rewrite'   => array(
							'slug'       => 'portava-events',
							'with_front' => false,
						),
					)
				)
			);

			register_post_type(
				self::NEWS,
				array_merge(
					$common,
					array(
						'labels'              => array(
							'name'          => __( 'Portava News', 'portava' ),
							'singular_name' => __( 'Portava News Item', 'portava' ),
						),
						'menu_icon'           => 'dashicons-megaphone',
						// The article lives HERE, so it belongs in the site's
						// own search — the one synced type that does.
						'exclude_from_search' => false,
						'rewrite'             => array(
							/**
							 * Filters the URL base of synced news articles.
							 * Default 'portava-news' — an article reads as
							 * /portava-news/{slug}/. Return 'news' to shorten
							 * it, if nothing else on the site owns that path;
							 * rewrite rules rebuild on the next plugin update
							 * or a permalinks save.
							 *
							 * @param string $slug Default 'portava-news'.
							 */
							'slug'       => sanitize_title( (string) apply_filters( 'portava_news_rewrite_slug', 'portava-news' ) ),
							'with_front' => false,
						),
					)
				)
			);

			register_post_type(
				self::BUSINESS,
				array_merge(
					$common,
					array(
						'labels'    => array(
							'name'          => __( 'Portava Directory', 'portava' ),
							'singular_name' => __( 'Portava Business', 'portava' ),
						),
						'menu_icon' => 'dashicons-store',
						'rewrite'   => array(
							'slug'       => 'portava-directory',
							'with_front' => false,
						),
					)
				)
			);

			self::register_taxonomies();
			self::register_meta();
		}

		private static function register_taxonomies() {
			// publicly_queryable false: no front-end term archives to police —
			// terms exist for admin columns, Loop Grid include-by-term and
			// JetSmartFilters, all of which query, none of which need a URL.
			$common = array(
				'public'             => true,
				'publicly_queryable' => false,
				'show_ui'            => true,
				'show_admin_column'  => true,
				'show_in_rest'       => true,
				'hierarchical'       => true,
			);

			register_taxonomy(
				self::TAX_EVENT_CATEGORY,
				self::EVENT,
				array_merge( $common, array( 'labels' => array( 'name' => __( 'Event Categories', 'portava' ) ) ) )
			);
			register_taxonomy(
				self::TAX_EVENT_TYPE,
				self::EVENT,
				array_merge( $common, array( 'labels' => array( 'name' => __( 'Event Types', 'portava' ) ) ) )
			);
			register_taxonomy(
				self::TAX_NEWS_CATEGORY,
				self::NEWS,
				array_merge( $common, array( 'labels' => array( 'name' => __( 'News Categories', 'portava' ) ) ) )
			);
			register_taxonomy(
				self::TAX_NEWS_TAG,
				self::NEWS,
				array_merge(
					$common,
					array(
						'labels'       => array( 'name' => __( 'News Tags', 'portava' ) ),
						'hierarchical' => false,
					)
				)
			);
			register_taxonomy(
				self::TAX_INDUSTRY,
				self::BUSINESS,
				array_merge( $common, array( 'labels' => array( 'name' => __( 'Industries', 'portava' ) ) ) )
			);
		}

		/**
		 * The user-facing meta contract — the keys a customer types into an
		 * Elementor "Custom Field" dynamic tag or a JetEngine meta control.
		 *
		 * Deliberately NOT underscore-prefixed: protected meta is hidden from
		 * exactly those dropdowns. The sync's own bookkeeping (`_portava_id`,
		 * `_portava_hash`, …) is underscore-prefixed for the same reason in
		 * reverse. Documented for customers in docs/wordpress-content-sync.md;
		 * renaming a key here is a breaking change to their page designs.
		 *
		 * @return array post type => meta key => 'string'|'integer'.
		 */
		public static function meta_keys() {
			return array(
				self::EVENT    => array(
					'portava_url'               => 'string',
					'portava_starts_at'         => 'string',
					'portava_ends_at'           => 'string',
					'portava_starts_ts'         => 'integer',
					'portava_timezone'          => 'string',
					'portava_date_day'          => 'string',
					'portava_date_month'        => 'string',
					'portava_date_year'         => 'string',
					'portava_date_display'      => 'string',
					'portava_time_display'      => 'string',
					'portava_venue'             => 'string',
					'portava_city'              => 'string',
					'portava_location_kind'     => 'string',
					'portava_location_display'  => 'string',
					'portava_category'          => 'string',
					'portava_type'              => 'string',
					'portava_featured'          => 'string',
					'portava_registration_open' => 'string',
					'portava_price_from'        => 'integer',
					'portava_currency'          => 'string',
					'portava_price_display'     => 'string',
					'portava_capacity'          => 'integer',
					'portava_attendees'         => 'integer',
					'portava_attendees_display' => 'string',
					'portava_spaces_left'       => 'integer',
					'portava_image_url'         => 'string',
				),
				// No portava_url on news: the article's page is the post's own
				// permalink (Post URL), and nothing links back to the portal.
				self::NEWS     => array(
					'portava_published_at' => 'string',
					'portava_date_display' => 'string',
					'portava_category'     => 'string',
					'portava_tags'         => 'string',
					'portava_image_url'    => 'string',
					'portava_video_url'    => 'string',
				),
				self::BUSINESS => array(
					'portava_name'         => 'string',
					'portava_trading_name' => 'string',
					'portava_tagline'      => 'string',
					'portava_industry'     => 'string',
					'portava_city'         => 'string',
					'portava_website'      => 'string',
					'portava_logo_url'     => 'string',
				),
			);
		}

		private static function register_meta() {
			foreach ( self::meta_keys() as $post_type => $keys ) {
				foreach ( $keys as $key => $type ) {
					register_post_meta(
						$post_type,
						$key,
						array(
							'type'              => $type,
							'single'            => true,
							'show_in_rest'      => true,
							'sanitize_callback' => ( 'integer' === $type ) ? 'absint' : 'sanitize_text_field',
							// Readable everywhere, writable by nobody over
							// REST: the sync engine is the only writer.
							'auth_callback'     => '__return_false',
						)
					);
				}
			}
		}

		/**
		 * Rebuild rewrite rules exactly once per plugin version — the once
		 * that activation cannot cover, because updates never fire it.
		 * A no-op on every normal request (one autoloaded-free option read).
		 */
		public static function flush_rewrites_on_version_change() {
			if ( PORTAVA_VERSION === (string) get_option( self::VERSION_OPTION, '' ) ) {
				return;
			}
			flush_rewrite_rules();
			update_option( self::VERSION_OPTION, PORTAVA_VERSION, false );
		}

		/**
		 * @param array $schedules Registered cron intervals.
		 * @return array With the sync's two additions.
		 */
		public static function add_cron_intervals( $schedules ) {
			if ( ! is_array( $schedules ) ) {
				return $schedules;
			}
			// 15 minutes is Plugin Check's floor (WordPress.WP.CronInterval);
			// nothing shorter is ever offered, by construction.
			$schedules['portava_15min'] = array(
				'interval' => 15 * MINUTE_IN_SECONDS,
				'display'  => __( 'Every 15 minutes', 'portava' ),
			);
			$schedules['portava_30min'] = array(
				'interval' => 30 * MINUTE_IN_SECONDS,
				'display'  => __( 'Every 30 minutes', 'portava' ),
			);
			return $schedules;
		}

		/**
		 * Teaser singles never render: the canonical page is elsewhere, and a
		 * teaser stub competing with it in search is the reason shadow copies
		 * were once ruled out. An event 301s to the portal's event page (the
		 * canonical home is permanent); a business 302s to its own website
		 * (no public portal profile exists yet), falling back to the portal,
		 * then home. A news single is the article's canonical page on this
		 * site and renders normally.
		 */
		public static function redirect_singles() {
			if ( ! is_singular( self::teaser_types() ) ) {
				return;
			}

			$post = get_queried_object();
			if ( ! $post instanceof WP_Post ) {
				return;
			}

			if ( self::BUSINESS === $post->post_type ) {
				$target = (string) get_post_meta( $post->ID, 'portava_website', true );
				if ( '' === $target ) {
					$meta   = Portava_Portal_Theme::meta();
					$target = ( is_array( $meta ) && isset( $meta['portal']['baseUrl'] ) && is_string( $meta['portal']['baseUrl'] ) )
						? $meta['portal']['baseUrl']
						: '';
				}
				if ( '' === $target ) {
					$target = home_url( '/' );
				}
				self::redirect_to( $target, 302 );
			}

			$target = (string) get_post_meta( $post->ID, 'portava_url', true );
			if ( '' === $target ) {
				wp_safe_redirect( home_url( '/' ), 302 );
				exit;
			}
			self::redirect_to( $target, 301 );
		}

		/**
		 * Redirect to a synced item's canonical page and stop.
		 *
		 * @param string $url    Target URL from the synced post.
		 * @param int    $status 301 or 302.
		 */
		private static function redirect_to( $url, $status ) {
			$url = self::allow_redirect_host( $url );
			if ( '' === $url ) {
				wp_safe_redirect( home_url( '/' ), 302 );
				exit;
			}
			wp_safe_redirect( $url, $status );
			exit;
		}

		/**
		 * Let wp_safe_redirect() reach one synced item's canonical page.
		 *
		 * Those pages are external by design (the business's own website, the
		 * portal on its own or a custom domain), so exactly that one host is
		 * added to allowed_redirect_hosts, for this request only. Only an
		 * http(s) URL with a host qualifies.
		 *
		 * @param string $url Target URL from the synced post.
		 * @return string The sanitized URL, its host now allowed; '' when it
		 *                does not qualify.
		 */
		public static function allow_redirect_host( $url ) {
			$url  = esc_url_raw( (string) $url, array( 'http', 'https' ) );
			$host = ( '' !== $url ) ? wp_parse_url( $url, PHP_URL_HOST ) : null;

			if ( ! is_string( $host ) || '' === $host ) {
				return '';
			}

			add_filter(
				'allowed_redirect_hosts',
				function ( $hosts ) use ( $host ) {
					$hosts = is_array( $hosts ) ? $hosts : array();
					// wp_validate_redirect() compares the host exactly as the URL
					// spells it, so allow that spelling (and its lowercase).
					$hosts[] = $host;
					$hosts[] = strtolower( $host );
					return $hosts;
				}
			);

			return $url;
		}

		/**
		 * The belt for any render path the redirect misses (a filtered-out
		 * redirect, an SEO plugin's rendered preview): teaser URLs are never
		 * index-worthy. News is left to the theme and the SEO plugin, as any
		 * other indexable post.
		 *
		 * @param array $robots Directives.
		 * @return array
		 */
		public static function noindex_singles( $robots ) {
			if ( is_singular( self::teaser_types() ) && is_array( $robots ) ) {
				$robots['noindex'] = true;
				$robots['follow']  = true;
			}
			return $robots;
		}

		/**
		 * @param array $post_types Sitemap-listed post type objects.
		 * @return array Without the teaser types; news stays listed.
		 */
		public static function exclude_from_sitemaps( $post_types ) {
			if ( ! is_array( $post_types ) ) {
				return $post_types;
			}
			foreach ( self::teaser_types() as $type ) {
				unset( $post_types[ $type ] );
			}
			return $post_types;
		}

		/**
		 * @param array $data    Slashed, filtered post data about to be saved.
		 * @param array $postarr Raw postarr.
		 * @return array Data with 'future' pinned back to 'publish' for synced types.
		 */
		public static function keep_future_dated_published( $data, $postarr ) {
			if (
				is_array( $data )
				&& isset( $data['post_type'], $data['post_status'] )
				&& 'future' === $data['post_status']
				&& self::is_synced_type( $data['post_type'] )
			) {
				$data['post_status'] = 'publish';
			}
			return $data;
		}

		/**
		 * @param string $new_status  Status core intends after untrash.
		 * @param int    $post_id     The post.
		 * @return string 'publish' for synced types — a restored item is live again.
		 */
		public static function untrash_to_publish( $new_status, $post_id ) {
			if ( self::is_synced_type( get_post_type( $post_id ) ) ) {
				return 'publish';
			}
			return $new_status;
		}

		/**
		 * @param array $post_types Elementor's source map (name => label).
		 * @return array With the synced types present.
		 */
		public static function add_to_elementor_sources( $post_types ) {
			if ( ! is_array( $post_types ) ) {
				return $post_types;
			}
			foreach ( self::post_types() as $type ) {
				if ( isset( $post_types[ $type ] ) ) {
					continue;
				}
				$object = get_post_type_object( $type );
				if ( $object ) {
					$post_types[ $type ] = $object->labels->name;
				}
			}
			return $post_types;
		}

		/**
		 * @param WP_Query $query The Loop Grid's query, when its Query ID is
		 *                        portava_events_by_start.
		 */
		public static function order_events_by_start( $query ) {
			if ( ! ( $query instanceof WP_Query ) ) {
				return;
			}
			$query->set( 'meta_key', 'portava_starts_ts' );
			$query->set( 'orderby', 'meta_value_num' );
			$query->set( 'order', 'ASC' );
		}

		/**
		 * One line of honesty on the edit screen: an edit here lasts until the
		 * next sync run, and the real fix belongs in the portal.
		 */
		public static function managed_content_notice() {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( ! $screen || ! self::is_synced_type( $screen->post_type ) ) {
				return;
			}
			echo '<div class="notice notice-info"><p>'
				. esc_html__( 'This content is synced from your Portava portal. Any edits made here will be overwritten by the next sync. Make your changes in the portal instead.', 'portava' )
				. '</p></div>';
		}
	}
}

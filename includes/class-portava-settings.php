<?php
/**
 * Settings screen and typed access to stored options.
 *
 * @package Portava
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Portava_Settings' ) ) {

	class Portava_Settings {

		const PAGE_SLUG            = 'portava';
		const OPTION_API_KEY       = 'portava_api_key';
		const OPTION_API_BASE      = 'portava_api_base';
		const OPTION_CACHE_MINUTES = 'portava_cache_minutes';
		const OPTION_SYNC_ENABLED  = 'portava_sync_enabled';
		const OPTION_SYNC_INTERVAL = 'portava_sync_interval';

		const DEFAULT_CACHE_MINUTES = 10;
		const DEFAULT_SYNC_INTERVAL = 'portava_15min';

		/**
		 * Key shape: pge_{8-char key id}_{40-60 char secret}, base64url alphabet.
		 * Anything else is refused before it can reach the database.
		 */
		const KEY_PATTERN = '/^pge_[A-Za-z0-9_-]{8}_[A-Za-z0-9_-]{40,60}$/';

		public function register() {
			add_action( 'admin_menu', array( $this, 'add_page' ) );
			add_action( 'admin_init', array( $this, 'register_settings' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
			add_action( 'admin_post_portava_test_connection', array( $this, 'handle_test_connection' ) );
			add_action( 'admin_post_portava_flush_cache', array( $this, 'handle_flush_cache' ) );
			add_filter( 'plugin_action_links_' . plugin_basename( PORTAVA_PLUGIN_FILE ), array( $this, 'add_action_link' ) );
		}

		/**
		 * The settings screen's own stylesheet — on that screen only, so the
		 * plugin adds nothing to the rest of wp-admin.
		 *
		 * @param string $hook Current admin page hook.
		 */
		public function enqueue_admin_assets( $hook ) {
			if ( 'settings_page_' . self::PAGE_SLUG !== $hook ) {
				return;
			}

			wp_enqueue_style(
				'portava-admin',
				plugins_url( 'assets/css/portava-admin.css', PORTAVA_PLUGIN_FILE ),
				array(),
				PORTAVA_VERSION
			);
		}

		/*
		 * Typed getters — the client, cache and updater read settings through
		 * these, never through get_option() directly.
		 */

		/**
		 * @return string The stored embed API key, or '' when unconfigured.
		 */
		public static function get_api_key() {
			$key = get_option( self::OPTION_API_KEY, '' );
			return is_string( $key ) ? trim( $key ) : '';
		}

		/**
		 * @return string API base URL without a trailing slash.
		 */
		public static function get_api_base() {
			$base = get_option( self::OPTION_API_BASE, '' );
			$base = is_string( $base ) ? trim( $base ) : '';
			if ( '' === $base ) {
				$base = PORTAVA_DEFAULT_API_BASE;
			}
			return untrailingslashit( $base );
		}

		/**
		 * @return int Content cache TTL in seconds (default 600, never below 60).
		 */
		public static function get_cache_ttl() {
			$minutes = absint( get_option( self::OPTION_CACHE_MINUTES, self::DEFAULT_CACHE_MINUTES ) );
			if ( $minutes < 1 ) {
				$minutes = self::DEFAULT_CACHE_MINUTES;
			}
			return max( MINUTE_IN_SECONDS, $minutes * MINUTE_IN_SECONDS );
		}

		/**
		 * @return bool Whether content sync (the page-builder post types) is on.
		 */
		public static function is_sync_enabled() {
			return '1' === (string) get_option( self::OPTION_SYNC_ENABLED, '' );
		}

		/**
		 * @return string A cron schedule name the sync registered or core ships.
		 */
		public static function get_sync_interval() {
			$interval = get_option( self::OPTION_SYNC_INTERVAL, self::DEFAULT_SYNC_INTERVAL );
			$allowed  = array( 'portava_15min', 'portava_30min', 'hourly', 'twicedaily', 'daily' );
			return in_array( $interval, $allowed, true ) ? $interval : self::DEFAULT_SYNC_INTERVAL;
		}

		/**
		 * The saved key for display: the public key id stays readable for
		 * support conversations, the secret never round-trips to the browser.
		 *
		 * @return string e.g. "pge_ab12cd34_····", or '' when no key is saved.
		 */
		public static function masked_key() {
			$key = self::get_api_key();
			if ( '' === $key ) {
				return '';
			}
			return substr( $key, 0, 12 ) . '_····';
		}

		/* Admin screen. */

		public function add_page() {
			add_options_page(
				__( 'Portava', 'portava' ),
				__( 'Portava', 'portava' ),
				'manage_options',
				self::PAGE_SLUG,
				array( $this, 'render_page' )
			);
		}

		public function register_settings() {
			register_setting(
				'portava',
				self::OPTION_API_KEY,
				array(
					'type'              => 'string',
					'sanitize_callback' => array( $this, 'sanitize_api_key' ),
					'default'           => '',
				)
			);
			register_setting(
				'portava',
				self::OPTION_API_BASE,
				array(
					'type'              => 'string',
					'sanitize_callback' => array( $this, 'sanitize_api_base' ),
					'default'           => '',
				)
			);
			register_setting(
				'portava',
				self::OPTION_CACHE_MINUTES,
				array(
					'type'              => 'integer',
					'sanitize_callback' => array( $this, 'sanitize_cache_minutes' ),
					'default'           => self::DEFAULT_CACHE_MINUTES,
				)
			);

			register_setting(
				'portava',
				self::OPTION_SYNC_ENABLED,
				array(
					'type'              => 'string',
					'sanitize_callback' => array( $this, 'sanitize_sync_enabled' ),
					'default'           => '',
				)
			);
			register_setting(
				'portava',
				self::OPTION_SYNC_INTERVAL,
				array(
					'type'              => 'string',
					'sanitize_callback' => array( $this, 'sanitize_sync_interval' ),
					'default'           => self::DEFAULT_SYNC_INTERVAL,
				)
			);

			add_settings_section( 'portava_main', '', '__return_false', 'portava' );
			add_settings_section( 'portava_sync', '', '__return_false', 'portava' );
			add_settings_section( 'portava_advanced', '', '__return_false', 'portava' );

			add_settings_field(
				self::OPTION_API_KEY,
				__( 'API key', 'portava' ),
				array( $this, 'render_field_api_key' ),
				'portava',
				'portava_main'
			);
			add_settings_field(
				self::OPTION_SYNC_ENABLED,
				__( 'Sync content into WordPress', 'portava' ),
				array( $this, 'render_field_sync_enabled' ),
				'portava',
				'portava_sync'
			);
			add_settings_field(
				self::OPTION_SYNC_INTERVAL,
				__( 'Sync interval', 'portava' ),
				array( $this, 'render_field_sync_interval' ),
				'portava',
				'portava_sync'
			);
			add_settings_field(
				self::OPTION_API_BASE,
				__( 'API base URL', 'portava' ),
				array( $this, 'render_field_api_base' ),
				'portava',
				'portava_advanced'
			);
			add_settings_field(
				self::OPTION_CACHE_MINUTES,
				__( 'Cache lifetime (minutes)', 'portava' ),
				array( $this, 'render_field_cache_minutes' ),
				'portava',
				'portava_advanced'
			);
		}

		/**
		 * @param mixed $value Raw submitted key.
		 * @return string The key to store.
		 */
		public function sanitize_api_key( $value ) {
			static $reported = false;

			$value = trim( sanitize_text_field( (string) $value ) );

			// A blank submit keeps the saved key — the field renders empty on
			// purpose so the secret never appears in the page source.
			if ( '' === $value ) {
				return self::get_api_key();
			}

			if ( ! preg_match( self::KEY_PATTERN, $value ) ) {
				// update_option() sanitizes twice when the option is first created; report once.
				if ( ! $reported ) {
					$reported = true;
					add_settings_error(
						self::OPTION_API_KEY,
						'portava_invalid_key',
						__( 'That does not look like a Portava embed key. Keys start with "pge_". Copy the full key from your portal under Admin → Settings → Integrations. Your saved key has been kept.', 'portava' )
					);
				}
				return self::get_api_key();
			}

			return $value;
		}

		/**
		 * @param mixed $value Raw submitted base URL.
		 * @return string Stored base URL ('' means "use the default").
		 */
		public function sanitize_api_base( $value ) {
			$value = trim( (string) $value );
			if ( '' === $value ) {
				return '';
			}
			return untrailingslashit( esc_url_raw( $value ) );
		}

		/**
		 * @param mixed $value Raw submitted minutes.
		 * @return int Stored minutes.
		 */
		public function sanitize_cache_minutes( $value ) {
			$minutes = absint( $value );
			return ( $minutes >= 1 ) ? $minutes : self::DEFAULT_CACHE_MINUTES;
		}

		/**
		 * @param mixed $value Raw checkbox value.
		 * @return string '1' or '' — and the schedule follows the answer
		 *                immediately rather than waiting for the next request's
		 *                self-heal.
		 */
		public function sanitize_sync_enabled( $value ) {
			$enabled = ( '1' === (string) $value ) ? '1' : '';

			if ( class_exists( 'Portava_Sync_Engine' ) ) {
				// ensure_schedule() reads the option, which is not saved yet —
				// hand scheduling to shutdown, after options.php has written it.
				add_action( 'shutdown', array( 'Portava_Sync_Engine', 'ensure_schedule' ) );
			}

			return $enabled;
		}

		/**
		 * @param mixed $value Raw submitted interval.
		 * @return string A known schedule name.
		 */
		public function sanitize_sync_interval( $value ) {
			$allowed = array( 'portava_15min', 'portava_30min', 'hourly', 'twicedaily', 'daily' );
			$value   = (string) $value;
			return in_array( $value, $allowed, true ) ? $value : self::DEFAULT_SYNC_INTERVAL;
		}

		public function render_field_api_key() {
			$masked = self::masked_key();
			?>
			<input
				type="password"
				id="portava_api_key"
				name="<?php echo esc_attr( self::OPTION_API_KEY ); ?>"
				value=""
				class="regular-text code"
				autocomplete="new-password"
				placeholder="<?php echo esc_attr( ( '' !== $masked ) ? $masked : 'pge_…' ); ?>"
			/>
			<?php if ( '' !== $masked ) : ?>
				<p class="description">
					<?php
					printf(
						/* translators: %s: masked API key. */
						esc_html__( 'A key is saved (%s). Leave the field empty to keep it, or paste a new key to replace it.', 'portava' ),
						'<code>' . esc_html( $masked ) . '</code>'
					);
					?>
				</p>
			<?php else : ?>
				<p class="description">
					<?php esc_html_e( 'Generate a key in your Portava portal under Admin → Settings → Integrations, then paste it here.', 'portava' ); ?>
				</p>
			<?php endif; ?>
			<?php
		}

		public function render_field_sync_enabled() {
			?>
			<label for="portava_sync_enabled">
				<input
					type="checkbox"
					id="portava_sync_enabled"
					name="<?php echo esc_attr( self::OPTION_SYNC_ENABLED ); ?>"
					value="1"
					<?php checked( self::is_sync_enabled() ); ?>
				/>
				<?php esc_html_e( 'Keep local copies of events, news and directory listings as WordPress posts', 'portava' ); ?>
			</label>
			<p class="description">
				<?php esc_html_e( 'Publishes your portal\'s news on this site. Every published article is stored in full as a "Portava News" post with its own page here. The news shortcode, block and widget read from these posts, so news needs sync on. Elementor Pro\'s Loop Grid and JetEngine\'s Listing Grid can also design over "Portava Events", "Portava News" and "Portava Directory" like any other post type. Event and directory copies are teasers that link to your portal and stay out of search engines. All three follow the portal, so items unpublished or hidden there are removed on the next sync.', 'portava' ); ?>
			</p>
			<?php $this->render_sync_status_line(); ?>
			<?php
		}

		public function render_field_sync_interval() {
			$value   = self::get_sync_interval();
			$choices = array(
				'portava_15min' => __( 'Every 15 minutes', 'portava' ),
				'portava_30min' => __( 'Every 30 minutes', 'portava' ),
				'hourly'        => __( 'Hourly', 'portava' ),
				'twicedaily'    => __( 'Twice daily', 'portava' ),
				'daily'         => __( 'Daily', 'portava' ),
			);
			?>
			<select id="portava_sync_interval" name="<?php echo esc_attr( self::OPTION_SYNC_INTERVAL ); ?>">
				<?php foreach ( $choices as $interval => $label ) : ?>
					<option value="<?php echo esc_attr( $interval ); ?>" <?php selected( $value, $interval ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<p class="description">
				<?php esc_html_e( 'Runs on WP-Cron, which only fires when your site has visitors. On a very quiet site, point a real cron job at wp-cron.php so the sync runs on time.', 'portava' ); ?>
			</p>
			<?php
		}

		/**
		 * One plain sentence about the last run, and a louder one when the
		 * last run is older than two intervals — the quiet-site failure mode
		 * an admin cannot otherwise see.
		 */
		private function render_sync_status_line() {
			if ( ! self::is_sync_enabled() || ! class_exists( 'Portava_Sync_Engine' ) ) {
				return;
			}

			$status   = Portava_Sync_Engine::status();
			$finished = isset( $status['last_finished'] ) ? (int) $status['last_finished'] : 0;

			if ( $finished <= 0 ) {
				echo '<p class="description"><em>' . esc_html__( 'No sync has completed yet. The first run starts within a minute or two, or you can use "Sync now" below.', 'portava' ) . '</em></p>';
				return;
			}

			$counts = array();
			foreach ( $status['modules'] as $module => $outcome ) {
				if ( ! is_array( $outcome ) ) {
					continue;
				}
				$created = isset( $outcome['created'] ) ? (int) $outcome['created'] : 0;
				$updated = isset( $outcome['updated'] ) ? (int) $outcome['updated'] : 0;
				$skipped = isset( $outcome['skipped'] ) ? (int) $outcome['skipped'] : 0;
				/* translators: 1: module name, 2: number of items in sync. */
				$counts[] = sprintf( __( '%1$s: %2$d in sync', 'portava' ), $module, $created + $updated + $skipped );
			}

			printf(
				'<p class="description"><em>%s</em></p>',
				esc_html(
					sprintf(
						/* translators: 1: human time diff, 2: per-module summary. */
						__( 'Last synced %1$s ago. %2$s', 'portava' ),
						human_time_diff( $finished ),
						implode( ' · ', $counts )
					)
				)
			);

			if ( class_exists( 'Portava_Sync_Media' ) ) {
				$pending = Portava_Sync_Media::pending_count();
				$failed  = Portava_Sync_Media::failed_count();
				if ( $pending > 0 ) {
					printf(
						'<p class="description"><em>%s</em></p>',
						esc_html(
							sprintf(
								/* translators: %d: number of images still queued. */
								_n(
									'%d image is still downloading. It will arrive automatically over the next few minutes.',
									'%d images are still downloading. They will arrive automatically over the next few minutes.',
									$pending,
									'portava'
								),
								$pending
							)
						)
					);
				}
				if ( $failed > 0 ) {
					printf(
						'<p class="description"><em>%s</em></p>',
						esc_html(
							sprintf(
								/* translators: %d: number of images that could not be downloaded. */
								_n(
									'%d image could not be downloaded. WordPress does not accept SVG files. Upload that logo or banner again as PNG or JPG in the portal and the next sync will pick it up.',
									'%d images could not be downloaded. WordPress does not accept SVG files. Upload those logos or banners again as PNG or JPG in the portal and the next sync will pick them up.',
									$failed,
									'portava'
								),
								$failed
							)
						)
					);
				}
			}

			$schedules = wp_get_schedules();
			$interval  = self::get_sync_interval();
			$seconds   = isset( $schedules[ $interval ]['interval'] ) ? (int) $schedules[ $interval ]['interval'] : 15 * MINUTE_IN_SECONDS;
			if ( ( time() - $finished ) > 2 * $seconds ) {
				printf(
					'<p class="description portava-sync-stale"><strong>%s</strong></p>',
					esc_html__( 'The last completed sync is older than two intervals. WP-Cron only runs when your site has visitors. On a quiet site, add a real cron job for wp-cron.php, or use "Sync now" below.', 'portava' )
				);
			}
		}

		public function render_field_api_base() {
			$value = get_option( self::OPTION_API_BASE, '' );
			?>
			<input
				type="url"
				id="portava_api_base"
				name="<?php echo esc_attr( self::OPTION_API_BASE ); ?>"
				value="<?php echo esc_attr( is_string( $value ) ? $value : '' ); ?>"
				class="regular-text code"
				placeholder="<?php echo esc_attr( PORTAVA_DEFAULT_API_BASE ); ?>"
			/>
			<p class="description">
				<?php
				printf(
					/* translators: %s: default API base URL. */
					esc_html__( 'Leave empty to use %s. Point it elsewhere only for staging or local development.', 'portava' ),
					'<code>' . esc_html( PORTAVA_DEFAULT_API_BASE ) . '</code>'
				);
				?>
			</p>
			<?php
		}

		public function render_field_cache_minutes() {
			$value = absint( get_option( self::OPTION_CACHE_MINUTES, self::DEFAULT_CACHE_MINUTES ) );
			if ( $value < 1 ) {
				$value = self::DEFAULT_CACHE_MINUTES;
			}
			?>
			<input
				type="number"
				id="portava_cache_minutes"
				name="<?php echo esc_attr( self::OPTION_CACHE_MINUTES ); ?>"
				value="<?php echo esc_attr( (string) $value ); ?>"
				class="small-text"
				min="1"
				max="1440"
				step="1"
			/>
			<p class="description">
				<?php esc_html_e( 'How long fetched content is reused before Portava is asked again. Together with Portava\'s own short cache, changes can take up to about 15 minutes to appear.', 'portava' ); ?>
			</p>
			<?php
		}

		public function render_page() {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			// Advanced stays collapsed until something in it differs from the
			// defaults, so an active override is never hidden from the admin.
			$advanced_open = ( '' !== (string) get_option( self::OPTION_API_BASE, '' ) )
				|| ( self::DEFAULT_CACHE_MINUTES !== absint( get_option( self::OPTION_CACHE_MINUTES, self::DEFAULT_CACHE_MINUTES ) ) );

			// Status comes through the same cached meta the front end uses, so
			// opening this screen costs one API call per cache window at most.
			$meta       = ( '' !== self::get_api_key() ) ? Portava_Portal_Theme::meta() : null;
			$connected  = is_array( $meta );
			$portal_url = '';
			if ( $connected && isset( $meta['portal']['baseUrl'] ) && is_string( $meta['portal']['baseUrl'] ) ) {
				$portal_url = $meta['portal']['baseUrl'];
			}

			$logo = plugins_url( 'assets/img/logo-full-blue.svg', PORTAVA_PLUGIN_FILE );
			$mark = plugins_url( 'assets/img/logo-mark-blue.svg', PORTAVA_PLUGIN_FILE );
			?>
			<div class="wrap portava-settings">
				<div class="portava-admin-header">
					<img src="<?php echo esc_url( $logo ); ?>" alt="<?php esc_attr_e( 'Portava', 'portava' ); ?>" />
					<span class="portava-admin-version">v<?php echo esc_html( PORTAVA_VERSION ); ?></span>
					<span class="portava-admin-header-links">
						<?php if ( '' !== $portal_url ) : ?>
							<a href="<?php echo esc_url( $portal_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open your portal ↗', 'portava' ); ?></a>
						<?php else : ?>
							<a href="https://portava.ai" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'portava.ai ↗', 'portava' ); ?></a>
						<?php endif; ?>
					</span>
				</div>

				<?php /* Notices anchor after the first heading; here that is between the header band and the cards. */ ?>
				<h1 class="screen-reader-text"><?php esc_html_e( 'Portava', 'portava' ); ?></h1>

				<div class="portava-admin-grid">
					<div class="portava-admin-main">
						<?php $this->render_status_card( $meta ); ?>

						<div class="portava-card">
							<h2><?php esc_html_e( 'Connection', 'portava' ); ?></h2>
							<p class="portava-card-lede">
								<?php esc_html_e( 'Generate an API key in your portal under Admin → Settings → Integrations and paste it here.', 'portava' ); ?>
							</p>
							<form action="options.php" method="post">
								<?php settings_fields( 'portava' ); ?>
								<table class="form-table" role="presentation">
									<?php do_settings_fields( 'portava', 'portava_main' ); ?>
								</table>
								<h3><?php esc_html_e( 'Content sync', 'portava' ); ?></h3>
								<table class="form-table" role="presentation">
									<?php do_settings_fields( 'portava', 'portava_sync' ); ?>
								</table>
								<details<?php echo $advanced_open ? ' open' : ''; ?>>
									<summary><?php esc_html_e( 'Advanced', 'portava' ); ?></summary>
									<table class="form-table" role="presentation">
										<?php do_settings_fields( 'portava', 'portava_advanced' ); ?>
									</table>
								</details>
								<?php submit_button(); ?>
							</form>
						</div>

						<div class="portava-card">
							<h2><?php esc_html_e( 'Tools', 'portava' ); ?></h2>
							<div class="portava-tools">
								<div class="portava-tool">
									<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
										<input type="hidden" name="action" value="portava_test_connection" />
										<?php wp_nonce_field( 'portava_test_connection' ); ?>
										<?php submit_button( __( 'Test connection', 'portava' ), 'secondary', 'portava-test', false ); ?>
									</form>
									<p class="description"><?php esc_html_e( 'Checks the key against your portal and lists the enabled modules.', 'portava' ); ?></p>
								</div>
								<div class="portava-tool">
									<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
										<input type="hidden" name="action" value="portava_flush_cache" />
										<?php wp_nonce_field( 'portava_flush_cache' ); ?>
										<?php submit_button( __( 'Flush cached content', 'portava' ), 'secondary', 'portava-flush', false ); ?>
									</form>
									<p class="description"><?php esc_html_e( 'Fetches fresh content on the next page view.', 'portava' ); ?></p>
								</div>
								<?php if ( self::is_sync_enabled() ) : ?>
									<div class="portava-tool">
										<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
											<input type="hidden" name="action" value="portava_sync_now" />
											<?php wp_nonce_field( 'portava_sync_now' ); ?>
											<?php submit_button( __( 'Sync now', 'portava' ), 'secondary', 'portava-sync-now', false ); ?>
										</form>
										<p class="description"><?php esc_html_e( 'Runs a full content sync immediately instead of waiting for the schedule.', 'portava' ); ?></p>
									</div>
									<div class="portava-tool">
										<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
											<input type="hidden" name="action" value="portava_sync_purge" />
											<?php wp_nonce_field( 'portava_sync_purge' ); ?>
											<?php submit_button( __( 'Remove synced content', 'portava' ), 'secondary', 'portava-sync-purge', false ); ?>
										</form>
										<p class="description"><?php esc_html_e( 'Deletes every synced post, image and category from this site. The portal is untouched; the next sync rebuilds them if sync stays enabled.', 'portava' ); ?></p>
									</div>
								<?php endif; ?>
							</div>
						</div>

						<?php $this->render_reference_card(); ?>
					</div>

					<div class="portava-admin-side">
						<div class="portava-card portava-promo">
							<img src="<?php echo esc_url( $mark ); ?>" alt="" />
							<h2><?php esc_html_e( 'New to Portava?', 'portava' ); ?></h2>
							<p><?php esc_html_e( 'Portava runs your organisation\'s members portal. It covers events with registration and payment, news, a business directory and more. This plugin brings that content onto your website.', 'portava' ); ?></p>
							<a class="button button-primary" href="https://portava.ai" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Create your portal', 'portava' ); ?></a>
						</div>

						<div class="portava-card">
							<h2><?php esc_html_e( 'Add content to a page', 'portava' ); ?></h2>
							<ul class="portava-shortcodes">
								<li><code>[portava_events]</code> · <?php esc_html_e( 'upcoming events', 'portava' ); ?></li>
								<li><code>[portava_news]</code> · <?php esc_html_e( 'latest news', 'portava' ); ?></li>
								<li><code>[portava_directory]</code> · <?php esc_html_e( 'business directory', 'portava' ); ?></li>
								<li><code>[portava_join]</code> · <?php esc_html_e( 'join form, where your plan includes one', 'portava' ); ?></li>
							</ul>
							<p class="description"><?php esc_html_e( 'If you use Elementor, the first three are available as widgets in the "Portava" category. Use the shortcode for the join form.', 'portava' ); ?></p>
						</div>
					</div>
				</div>
			</div>
			<?php
		}

		/**
		 * The page-builder field reference, ON the screen the person building
		 * cards already has open — not in a doc they have to find. Rendered
		 * only while content sync is on, and driven by the same
		 * `meta_keys()` map the sync REGISTERS from, so a key added there
		 * appears here automatically and the reference cannot drift.
		 */
		private function render_reference_card() {
			if ( ! self::is_sync_enabled() || ! class_exists( 'Portava_Sync_Post_Types' ) ) {
				return;
			}

			$sections = array(
				Portava_Sync_Post_Types::EVENT    => array(
					'title'    => __( 'Portava Events', 'portava' ),
					'builtins' => __( 'Built-in tags: title → Post Title · summary → Post Excerpt · image → Featured Image · link → Post URL (lands on the event page, booking included). Chronological upcoming = Order By: Date, ASC, or Query ID portava_events_by_start.', 'portava' ),
				),
				Portava_Sync_Post_Types::NEWS     => array(
					'title'    => __( 'Portava News', 'portava' ),
					'builtins' => __( 'Built-in tags: headline → Post Title · teaser → Post Excerpt · article → Post Content · image → Featured Image · link → Post URL (the article\'s own page on this site). Newest first = Order By: Date, DESC. The single page renders through your theme, or a Theme Builder template for this post type.', 'portava' ),
				),
				Portava_Sync_Post_Types::BUSINESS => array(
					'title'    => __( 'Portava Directory', 'portava' ),
					'builtins' => __( 'Built-in tags: name → Post Title · tagline → Post Excerpt · logo → Featured Image · link → Post URL (lands on the business\'s own website). A–Z = Order By: Title, ASC.', 'portava' ),
				),
			);

			// Examples and notes live HERE, keyed by the registered names; the
			// key list itself always comes from the registration map, so an
			// unmapped future key still shows up (with blank example) rather
			// than silently missing from the reference.
			$display = array(
				'portava_url'               => array( 'https://…/events/agm-2026', __( 'Canonical page on your portal (events only). For news, the article\'s page is its Post URL.', 'portava' ) ),
				'portava_starts_at'         => array( '2026-09-18T18:00:00.000Z', __( 'Raw ISO start', 'portava' ) ),
				'portava_ends_at'           => array( '2026-09-18T21:00:00.000Z', __( 'Raw ISO end (may be empty)', 'portava' ) ),
				'portava_starts_ts'         => array( '1789671600', __( 'Unix epoch, for numeric ordering (JetEngine)', 'portava' ) ),
				'portava_timezone'          => array( 'Europe/Dublin', '' ),
				'portava_date_day'          => array( '18', __( 'In the event\'s own timezone', 'portava' ) ),
				'portava_date_month'        => array( 'Sep', '' ),
				'portava_date_year'         => array( '2026', '' ),
				'portava_date_display'      => array( 'Thu 18 Sep 2026', '' ),
				'portava_time_display'      => array( '7:00 pm – 9:00 pm', '' ),
				'portava_venue'             => array( 'The Guildhall', '' ),
				'portava_city'              => array( 'Derry', '' ),
				'portava_location_kind'     => array( 'in_person', '' ),
				'portava_location_display'  => array( 'The Guildhall, Derry', __( '"Online" for virtual events', 'portava' ) ),
				'portava_category'          => array( 'Networking', __( 'Also a real taxonomy, for filters', 'portava' ) ),
				'portava_type'              => array( 'networking', __( 'Also a real taxonomy', 'portava' ) ),
				'portava_featured'          => array( '1', __( '1 or 0, for conditional visibility', 'portava' ) ),
				'portava_registration_open' => array( '1', __( '1 or 0', 'portava' ) ),
				'portava_price_from'        => array( '2500', __( 'Minor units (pence/cents)', 'portava' ) ),
				'portava_currency'          => array( 'USD', '' ),
				'portava_price_display'     => array( 'USD 25.00', __( 'Formatted by the platform in the organisation\'s own currency, or "Free". Empty when there is nothing to quote. Hide the price when it is empty, as empty does not mean free.', 'portava' ) ),
				'portava_capacity'          => array( '300', __( 'Empty when uncapped', 'portava' ) ),
				'portava_attendees'         => array( '214', __( 'Empty when tickets are sold elsewhere', 'portava' ) ),
				'portava_attendees_display' => array( '214/300', __( 'Only "214" when there is no cap; empty when unknown', 'portava' ) ),
				'portava_spaces_left'       => array( '86', '' ),
				'portava_image_url'         => array( 'https://…/banner.png', __( 'Remote fallback while the featured image downloads', 'portava' ) ),
				'portava_published_at'      => array( '2026-08-01T09:00:00.000Z', __( 'Raw ISO publish date', 'portava' ) ),
				'portava_video_url'         => array( 'https://www.youtube.com/watch?v=…', __( 'The article\'s video link, if any; it also leads Post Content, where WordPress embeds the player', 'portava' ) ),
				'portava_tags'              => array( 'growth, exports', __( 'Comma-joined; also the news-tag taxonomy', 'portava' ) ),
				'portava_name'              => array( 'Bakery Ltd', __( 'Registered name', 'portava' ) ),
				'portava_trading_name'      => array( 'The Bakery', __( 'Empty if none. The post title already uses the trading name when there is one.', 'portava' ) ),
				'portava_tagline'           => array( 'Fresh daily.', '' ),
				'portava_industry'          => array( 'Food & Drink', __( 'Also a real taxonomy, for filters', 'portava' ) ),
				'portava_website'           => array( 'https://bakery.example', __( 'May be empty. Hide the link when it is.', 'portava' ) ),
				'portava_logo_url'          => array( 'https://…/logo.png', __( 'Remote fallback while the featured image downloads', 'portava' ) ),
			);

			$meta_keys = Portava_Sync_Post_Types::meta_keys();
			?>
			<div class="portava-card">
				<h2><?php esc_html_e( 'Build cards with these fields', 'portava' ); ?></h2>
				<p class="portava-card-lede">
					<?php esc_html_e( 'Every synced post carries these as plain custom fields, for Elementor Pro\'s Loop Grid and JetEngine\'s Listing Grid. In Elementor, use the Post Custom Field dynamic tag and type the key into its Custom Key box. The dropdown only lists keys after a sync has run.', 'portava' ); ?>
				</p>
				<?php foreach ( $sections as $post_type => $section ) : ?>
					<?php
					if ( empty( $meta_keys[ $post_type ] ) ) {
						continue;
					}
					?>
					<details class="portava-reference">
						<summary><?php echo esc_html( $section['title'] ); ?> <code><?php echo esc_html( $post_type ); ?></code></summary>
						<p class="description"><?php echo esc_html( $section['builtins'] ); ?></p>
						<table class="widefat striped">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Field key', 'portava' ); ?></th>
									<th><?php esc_html_e( 'Example', 'portava' ); ?></th>
									<th><?php esc_html_e( 'Notes', 'portava' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( array_keys( $meta_keys[ $post_type ] ) as $key ) : ?>
									<?php
									$example = isset( $display[ $key ][0] ) ? $display[ $key ][0] : '';
									$note    = isset( $display[ $key ][1] ) ? $display[ $key ][1] : '';
									?>
									<tr>
										<td><code><?php echo esc_html( $key ); ?></code></td>
										<td><?php echo esc_html( $example ); ?></td>
										<td><?php echo esc_html( $note ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</details>
				<?php endforeach; ?>
			</div>
			<?php
		}

		/**
		 * The screen's opening card: what state the connection is in, said
		 * plainly. Three states — connected (with the portal named and the
		 * modules as pills), a saved key that fails, and no key yet, which is
		 * where a visitor without an account learns what Portava is.
		 *
		 * @param array|WP_Error|null $meta Cached meta, its error, or null when no key is saved.
		 */
		private function render_status_card( $meta ) {
			$labels = array(
				'events'    => __( 'Events', 'portava' ),
				'news'      => __( 'News', 'portava' ),
				'directory' => __( 'Business directory', 'portava' ),
			);
			?>
			<div class="portava-card portava-status-card">
				<?php if ( is_array( $meta ) ) : ?>
					<p class="portava-status">
						<span class="portava-status-dot"></span>
						<?php
						$portal_name = ( isset( $meta['portal']['name'] ) && is_string( $meta['portal']['name'] ) && '' !== $meta['portal']['name'] )
							? $meta['portal']['name']
							: __( 'your portal', 'portava' );
						printf(
							/* translators: %s: portal name. */
							esc_html__( 'Connected to %s', 'portava' ),
							esc_html( $portal_name )
						);
						?>
					</p>
					<ul class="portava-modules">
						<?php foreach ( $labels as $module => $label ) : ?>
							<?php $on = ! empty( $meta['modules'][ $module ] ); ?>
							<li class="portava-module-pill<?php echo $on ? '' : ' portava-module-pill--off'; ?>">
								<?php echo esc_html( $label ); ?><?php echo $on ? '' : esc_html( ' · ' . __( 'off', 'portava' ) ); ?>
							</li>
						<?php endforeach; ?>
					</ul>
					<p class="description"><?php esc_html_e( 'Modules are switched on and off in your portal under Admin → Settings → Integrations.', 'portava' ); ?></p>
				<?php elseif ( is_wp_error( $meta ) ) : ?>
					<p class="portava-status">
						<span class="portava-status-dot portava-status-dot--off"></span>
						<?php esc_html_e( 'Connection problem', 'portava' ); ?>
					</p>
					<p class="description"><?php echo esc_html( $meta->get_error_message() ); ?></p>
				<?php else : ?>
					<p class="portava-status">
						<span class="portava-status-dot portava-status-dot--off"></span>
						<?php esc_html_e( 'Not connected yet', 'portava' ); ?>
					</p>
					<ol class="portava-steps">
						<li><?php esc_html_e( 'In your Portava portal, open Admin → Settings → Integrations and enable the modules you want on this site.', 'portava' ); ?></li>
						<li><?php esc_html_e( 'Generate an API key there and copy it.', 'portava' ); ?></li>
						<li><?php esc_html_e( 'Paste it into the Connection card below, save, then Test connection.', 'portava' ); ?></li>
					</ol>
					<p class="description">
						<?php
						printf(
							/* translators: %s: link to portava.ai. */
							esc_html__( 'If you do not have a Portava portal yet, you can learn more and create one at %s.', 'portava' ),
							'<a href="https://portava.ai" target="_blank" rel="noopener noreferrer">portava.ai</a>'
						);
						?>
					</p>
				<?php endif; ?>
			</div>
			<?php
		}

		public function handle_test_connection() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'portava' ) );
			}
			check_admin_referer( 'portava_test_connection' );

			// Straight to the client — a connection test through the cache would test nothing.
			$client = new Portava_Api_Client();
			$meta   = $client->get( '/api/embed/v1/meta' );

			if ( is_wp_error( $meta ) ) {
				add_settings_error(
					'portava',
					'portava_test_failed',
					sprintf(
						/* translators: %s: error detail. */
						__( 'Connection failed: %s', 'portava' ),
						$meta->get_error_message()
					),
					'error'
				);
			} else {
				$portal_name = ( isset( $meta['portal']['name'] ) && is_string( $meta['portal']['name'] ) && '' !== $meta['portal']['name'] )
					? $meta['portal']['name']
					: __( 'your portal', 'portava' );

				$labels  = array(
					'events'    => __( 'Events', 'portava' ),
					'news'      => __( 'News', 'portava' ),
					'directory' => __( 'Business directory', 'portava' ),
				);
				$enabled = array();
				foreach ( $labels as $module => $label ) {
					if ( ! empty( $meta['modules'][ $module ] ) ) {
						$enabled[] = $label;
					}
				}

				$modules_line = $enabled
					? sprintf(
						/* translators: %s: comma-separated list of enabled module names. */
						__( 'Enabled modules: %s.', 'portava' ),
						implode( ', ', $enabled )
					)
					: __( 'No modules are enabled yet. Switch them on in your portal under Admin → Settings → Integrations.', 'portava' );

				add_settings_error(
					'portava',
					'portava_test_ok',
					sprintf(
						/* translators: 1: portal name, 2: sentence listing enabled modules. */
						__( 'Connected to %1$s. %2$s', 'portava' ),
						$portal_name,
						$modules_line
					),
					'success'
				);
			}

			$this->redirect_to_settings();
		}

		public function handle_flush_cache() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'portava' ) );
			}
			check_admin_referer( 'portava_flush_cache' );

			Portava_Cache::flush();

			add_settings_error(
				'portava',
				'portava_cache_flushed',
				__( 'Cached Portava content has been cleared. Fresh content will be fetched on the next page view.', 'portava' ),
				'success'
			);

			$this->redirect_to_settings();
		}

		private function redirect_to_settings() {
			// The core options.php handoff: stash the notices, and options-head.php
			// prints them on the settings page after the redirect.
			set_transient( 'settings_errors', get_settings_errors(), 30 );

			wp_safe_redirect( add_query_arg( 'settings-updated', 'true', admin_url( 'options-general.php?page=' . self::PAGE_SLUG ) ) );
			exit;
		}

		/**
		 * @param mixed $links Existing plugin row action links.
		 * @return array Links with Settings prepended.
		 */
		public function add_action_link( $links ) {
			$links = is_array( $links ) ? $links : array();
			array_unshift(
				$links,
				'<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGE_SLUG ) ) . '">' . esc_html__( 'Settings', 'portava' ) . '</a>'
			);
			return $links;
		}
	}
}

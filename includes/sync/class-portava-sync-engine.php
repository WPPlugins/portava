<?php
/**
 * The sync engine: keep the local shadow posts equal to what the portal's
 * feed serves, and never wrong in the dangerous direction.
 *
 * Every run is a FULL crawl of each enabled module followed by a reconcile:
 * an item the completed crawl did not see was unpublished, hidden, deleted or
 * opted out upstream, and its local copy is trashed (reversible — a
 * reappearing item is untrashed straight back to publish). The invariant the
 * whole file is built around: **reconcile only after a complete walk**. A
 * crawl cut short by a rate limit, a timeout or a bad key must never trash
 * anything, because "the API hiccuped" and "the portal emptied its events"
 * look identical to a partial reader.
 *
 * Cron does the routine work (interval setting, 15-minute default), a Sync
 * now button does the impatient work, and an `init` self-heal reschedules
 * after anything that eats a cron event (site clone, disabled cron flips,
 * missed activation). One run at a time, enforced with an add_option lock —
 * an INSERT, so two overlapping ticks cannot both think they won, and safe
 * under external object caches where a transient lock would not be.
 *
 * @package Portava
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Portava_Sync_Engine' ) ) {

	class Portava_Sync_Engine {

		const CRON_HOOK     = 'portava_sync_cron';
		const CONTINUE_HOOK = 'portava_sync_continue';
		const RETRY_HOOK    = 'portava_sync_retry';
		const IMAGES_HOOK   = 'portava_sync_images';

		const LOCK_OPTION   = 'portava_sync_lock';
		const STATUS_OPTION = 'portava_sync_status';
		const STRIKE_OPTION = 'portava_sync_zero_strike';

		const ID_META     = '_portava_id';
		const HASH_META   = '_portava_hash';
		const SYNCED_META = '_portava_synced_at';

		/** Seconds after which a crashed run's lock is considered abandoned. */
		const LOCK_TIMEOUT = 10 * MINUTE_IN_SECONDS;

		public static function register() {
			add_action( self::CRON_HOOK, array( __CLASS__, 'run_scheduled' ) );
			add_action( self::CONTINUE_HOOK, array( __CLASS__, 'run_continuation' ) );
			add_action( self::RETRY_HOOK, array( __CLASS__, 'run_continuation' ) );
			add_action( self::IMAGES_HOOK, array( __CLASS__, 'run_image_drain' ) );

			// After register_types (default 10): the self-heal reads settings
			// only, but keeping it later mirrors the dependency.
			add_action( 'init', array( __CLASS__, 'ensure_schedule' ), 20 );

			add_action( 'admin_post_portava_sync_now', array( __CLASS__, 'handle_sync_now' ) );
			add_action( 'admin_post_portava_sync_purge', array( __CLASS__, 'handle_purge' ) );
		}

		/**
		 * @return array module => endpoint + post type, in crawl order
		 *               (smallest feed first, so a time budget cuts the least).
		 */
		public static function modules() {
			return array(
				'events'    => array(
					'endpoint'  => Portava_Events::ENDPOINT,
					'post_type' => Portava_Sync_Post_Types::EVENT,
				),
				'news'      => array(
					'endpoint'  => Portava_News::ENDPOINT,
					'post_type' => Portava_Sync_Post_Types::NEWS,
				),
				'directory' => array(
					'endpoint'  => Portava_Directory::ENDPOINT,
					'post_type' => Portava_Sync_Post_Types::BUSINESS,
				),
			);
		}

		/**
		 * Activation is the one moment WordPress lets a plugin flush rewrite
		 * rules affordably. `init` has already fired by the time an activation
		 * request loads this file, so the types are registered by hand first —
		 * otherwise the flush would write rules that do not know them.
		 */
		public static function activate() {
			Portava_Sync_Post_Types::register_types();
			flush_rewrite_rules();
			// Stamp the version so the init-time flush guard knows these
			// rules are current and stays a no-op until the next update.
			update_option( Portava_Sync_Post_Types::VERSION_OPTION, PORTAVA_VERSION, false );
			self::ensure_schedule();
		}

		public static function deactivate() {
			wp_clear_scheduled_hook( self::CRON_HOOK );
			wp_clear_scheduled_hook( self::CONTINUE_HOOK );
			wp_clear_scheduled_hook( self::RETRY_HOOK );
			wp_clear_scheduled_hook( self::IMAGES_HOOK );
			delete_option( self::LOCK_OPTION );
			flush_rewrite_rules();
		}

		/**
		 * Self-healing scheduling: whatever state cron is in, one pass of this
		 * makes it match the settings. Runs on init, so a cloned site or a
		 * flipped DISABLE_WP_CRON recovers on its first request rather than
		 * never.
		 */
		public static function ensure_schedule() {
			$enabled  = Portava_Settings::is_sync_enabled();
			$interval = Portava_Settings::get_sync_interval();
			$event    = function_exists( 'wp_get_scheduled_event' ) ? wp_get_scheduled_event( self::CRON_HOOK ) : false;

			if ( ! $enabled ) {
				if ( $event ) {
					wp_clear_scheduled_hook( self::CRON_HOOK );
				}
				return;
			}

			if ( $event && isset( $event->schedule ) && $event->schedule === $interval ) {
				return;
			}

			wp_clear_scheduled_hook( self::CRON_HOOK );
			wp_schedule_event( time() + MINUTE_IN_SECONDS, $interval, self::CRON_HOOK );
		}

		public static function run_scheduled() {
			self::run( array_keys( self::modules() ) );
		}

		/**
		 * @param array $module_names Continuation/retry payload: which modules
		 *                            are still owed a crawl.
		 */
		public static function run_continuation( $module_names = array() ) {
			$module_names = is_array( $module_names ) ? $module_names : array();
			if ( ! $module_names ) {
				$module_names = array_keys( self::modules() );
			}
			self::run( $module_names );
		}

		public static function handle_sync_now() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'portava' ) );
			}
			check_admin_referer( 'portava_sync_now' );

			self::run( array_keys( self::modules() ) );

			// The person who clicked is watching: spend one drain slice
			// before redirecting so the first images land NOW, and leave the
			// chain (scheduled by run()) to finish the rest unattended.
			if ( Portava_Sync_Media::pending_count() > 0 ) {
				self::run_image_drain();
			}

			$status = self::status();
			$result = isset( $status['last_result'] ) ? (string) $status['last_result'] : '';
			if ( 'error' === $result ) {
				$message = isset( $status['message'] ) ? (string) $status['message'] : '';
				add_settings_error(
					'portava',
					'portava_sync_failed',
					sprintf(
						/* translators: %s: error detail. */
						__( 'Sync failed: %s', 'portava' ),
						$message
					),
					'error'
				);
			} else {
				add_settings_error(
					'portava',
					'portava_sync_ran',
					__( 'Sync finished. The status line under "Content sync" shows the counts.', 'portava' ),
					'success'
				);
			}

			self::flash_and_redirect();
		}

		public static function handle_purge() {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'portava' ) );
			}
			check_admin_referer( 'portava_sync_purge' );

			self::purge();

			add_settings_error(
				'portava',
				'portava_sync_purged',
				__( 'All synced content has been removed from this site. The portal is untouched.', 'portava' ),
				'success'
			);

			self::flash_and_redirect();
		}

		/**
		 * The same options.php handoff the settings screen's own tools use:
		 * stash the notices, and options-head.php prints them after redirect.
		 */
		private static function flash_and_redirect() {
			set_transient( 'settings_errors', get_settings_errors(), 30 );
			wp_safe_redirect(
				add_query_arg( 'settings-updated', 'true', admin_url( 'options-general.php?page=' . Portava_Settings::PAGE_SLUG ) )
			);
			exit;
		}

		/**
		 * One sync run over the named modules.
		 *
		 * @param array $module_names Subset of modules() keys.
		 */
		public static function run( array $module_names ) {
			if ( ! Portava_Settings::is_sync_enabled() ) {
				return;
			}
			if ( ! self::acquire_lock() ) {
				return;
			}

			// Recount once at the end instead of after every term write.
			wp_defer_term_counting( true );

			$status                 = self::status();
			$status['last_started'] = time();

			try {
				$client = new Portava_Api_Client();

				// The modules map comes from the API DIRECTLY — never the
				// render cache. Trashing a module's whole local set on the
				// say-so of a stale cached "off" would be propagation of a
				// state the portal already left.
				$meta = $client->get( '/api/embed/v1/meta' );
				if ( is_wp_error( $meta ) ) {
					$status['last_result'] = 'error';
					$status['message']     = $meta->get_error_message();
					return;
				}
				$portal_modules = ( isset( $meta['modules'] ) && is_array( $meta['modules'] ) ) ? $meta['modules'] : array();

				/**
				 * Filters the per-tick time budget in seconds. Traffic-spawned
				 * wp-cron shares PHP's max_execution_time with nothing to
				 * spare on cheap hosts; the remainder continues on a
				 * single-shot event five seconds later.
				 *
				 * @param int $seconds Default 20.
				 */
				$time_budget     = (int) apply_filters( 'portava_sync_time_budget', 20 );
				$sideload_budget = (int) apply_filters( 'portava_sync_max_sideloads', 10 );
				$started_at      = microtime( true );

				$all       = self::modules();
				$requested = array_values( array_intersect( array_keys( $all ), $module_names ) );
				$result    = 'ok';

				foreach ( $requested as $position => $name ) {
					$module = $all[ $name ];

					if ( empty( $portal_modules[ $name ] ) ) {
						// The portal switched this module off — that IS the
						// deletion signal, authoritative and complete, so the
						// full-crawl rule is satisfied by definition.
						$trashed                    = self::trash_all( $module['post_type'] );
						$status['modules'][ $name ] = array(
							'status'  => 'module_off',
							'trashed' => $trashed,
						);
						continue;
					}

					$outcome                    = self::sync_module( $name, $module, $client, $sideload_budget );
					$status['modules'][ $name ] = $outcome;

					if ( 'rate_limited' === $outcome['status'] ) {
						$remaining = array_slice( $requested, $position );
						$delay     = max( 60, (int) $outcome['retry_after'] ) + wp_rand( 5, 30 );
						wp_schedule_single_event( time() + $delay, self::RETRY_HOOK, array( $remaining ) );
						$result = 'partial';
						break;
					}

					if ( 'auth_failed' === $outcome['status'] ) {
						// A rejected key fails every later module identically;
						// the settings status card is the surface that says so.
						$result            = 'error';
						$status['message'] = $outcome['message'];
						break;
					}

					if ( 'partial' === $outcome['status'] ) {
						$result = 'partial';
					}

					$is_last = ( $position === count( $requested ) - 1 );
					if ( ! $is_last && ( microtime( true ) - $started_at ) > $time_budget ) {
						$remaining = array_slice( $requested, $position + 1 );
						wp_schedule_single_event( time() + 5, self::CONTINUE_HOOK, array( $remaining ) );
						$result = ( 'ok' === $result ) ? 'continued' : $result;
						break;
					}
				}

				$status['last_result'] = $result;
			} finally {
				wp_defer_term_counting( false );
				$status['last_finished'] = time();
				update_option( self::STATUS_OPTION, $status, false );
				self::release_lock();
				// Whatever this run could not download inline drains itself
				// from here: a self-chaining single-shot, not a bigger run.
				self::maybe_schedule_image_drain();
			}
		}

		/**
		 * One time-sliced pass over the pending-image queue, re-chaining
		 * itself until the queue is empty. This is what turns "10 images per
		 * 15-minute tick" into "the whole backlog within minutes": each slice
		 * is short enough for shared hosting, and the next one is always
		 * already scheduled.
		 */
		public static function run_image_drain() {
			if ( ! Portava_Settings::is_sync_enabled() ) {
				return;
			}
			if ( ! self::acquire_lock() ) {
				// A full sync holds the lock; try again shortly rather than
				// downloading beside it.
				self::schedule_image_drain( 30 );
				return;
			}

			try {
				/**
				 * Filters the seconds one image-drain slice may spend
				 * downloading. Default 20 — short enough for a traffic-spawned
				 * wp-cron request on shared hosting.
				 *
				 * @param int $seconds Slice budget.
				 */
				$budget = (int) apply_filters( 'portava_sync_image_time_budget', 20 );
				$result = Portava_Sync_Media::drain( $budget );
			} finally {
				self::release_lock();
			}

			if ( $result['remaining'] > 0 ) {
				self::schedule_image_drain( 10 );
			}
		}

		private static function maybe_schedule_image_drain() {
			if ( Portava_Sync_Media::pending_count() > 0 ) {
				self::schedule_image_drain( 10 );
			}
		}

		/**
		 * @param int $delay Seconds until the next slice.
		 */
		private static function schedule_image_drain( $delay ) {
			if ( ! wp_next_scheduled( self::IMAGES_HOOK ) ) {
				wp_schedule_single_event( time() + $delay, self::IMAGES_HOOK );
			}
		}

		/**
		 * Crawl one module completely, upsert every item, reconcile at the end.
		 *
		 * @param string             $name            Module name.
		 * @param array              $module          endpoint + post_type.
		 * @param Portava_Api_Client $client          The API client.
		 * @param int                $sideload_budget Shared image budget (by reference).
		 * @return array status + counts for the status option.
		 */
		private static function sync_module( $name, array $module, Portava_Api_Client $client, &$sideload_budget ) {
			$post_type = $module['post_type'];
			$local     = self::local_map( $post_type );

			$seen     = array();
			$counts   = array(
				'status'         => 'ok',
				'created'        => 0,
				'updated'        => 0,
				'skipped'        => 0,
				'trashed'        => 0,
				'errors'         => 0,
				'images_pending' => 0,
			);
			$page     = 1;
			$total    = 0;
			$complete = false;

			/**
			 * Filters the page cap per module per run (50 items a page). The
			 * cap bounds one run's API budget; a feed larger than cap×50 syncs
			 * its head and reports partial rather than eating the whole
			 * 120/minute key budget.
			 *
			 * @param int $max_pages Default 30 (1,500 items).
			 */
			$max_pages = (int) apply_filters( 'portava_sync_max_pages', 30 );

			while ( true ) {
				$result = $client->get(
					$module['endpoint'],
					array(
						'page'    => $page,
						'perPage' => 50,
					)
				);

				if ( is_wp_error( $result ) ) {
					$code = (string) $result->get_error_code();

					if ( 'portava_module_off' === $code ) {
						// Authoritative even mid-walk: the portal turned the
						// module off between pages.
						$counts['status']  = 'module_off';
						$counts['trashed'] = self::trash_all( $post_type );
						return $counts;
					}
					if ( 'portava_rate_limited' === $code ) {
						$data                  = $result->get_error_data();
						$counts['status']      = 'rate_limited';
						$counts['retry_after'] = ( is_array( $data ) && isset( $data['retry_after'] ) ) ? (int) $data['retry_after'] : 60;
						return $counts;
					}
					if ( 'portava_auth' === $code || 'portava_not_configured' === $code ) {
						$counts['status']  = 'auth_failed';
						$counts['message'] = $result->get_error_message();
						return $counts;
					}

					// Transient transport/response trouble: one immediate
					// retry of the same page, then give the module up as
					// partial — which, crucially, reconciles nothing.
					$retry = $client->get(
						$module['endpoint'],
						array(
							'page'    => $page,
							'perPage' => 50,
						)
					);
					if ( is_wp_error( $retry ) ) {
						$counts['status']  = 'partial';
						$counts['message'] = $retry->get_error_message();
						return $counts;
					}
					$result = $retry;
				}

				$items = ( isset( $result['items'] ) && is_array( $result['items'] ) ) ? $result['items'] : array();
				$total = isset( $result['total'] ) ? (int) $result['total'] : 0;

				foreach ( $items as $item ) {
					if ( ! is_array( $item ) ) {
						$counts['errors']++;
						continue;
					}
					$bundle = Portava_Sync_Mapper::map( $name, $item );
					if ( null === $bundle ) {
						$counts['errors']++;
						continue;
					}

					$seen[ $bundle['remote_id'] ] = true;
					$outcome                      = self::upsert( $post_type, $bundle, $local, $sideload_budget );
					if ( isset( $counts[ $outcome['outcome'] ] ) ) {
						$counts[ $outcome['outcome'] ]++;
					}
					if ( $outcome['image_pending'] ) {
						// A separate axis, never a substitute outcome: an item
						// whose image is still owed was still created/updated.
						$counts['images_pending']++;
					}
				}

				if ( $page * 50 >= $total || ! $items ) {
					$complete = true;
					break;
				}

				$page++;
				if ( $page > $max_pages ) {
					$counts['status']  = 'partial';
					$counts['message'] = sprintf( 'Feed larger than the %d-page cap; head synced, nothing reconciled.', $max_pages );
					return $counts;
				}

				// Pace the walk: worst case (3 modules × 30 pages) stays
				// comfortably inside the key's 120/minute budget even beside
				// front-end cache-fill traffic.
				usleep( 350000 );
			}

			if ( $complete ) {
				$counts['trashed'] = self::reconcile( $post_type, $local, $seen, $total );
			}

			return $counts;
		}

		/**
		 * @param string $post_type       The synced type.
		 * @param array  $bundle          Mapper output.
		 * @param array  $local           remote_id => post_id/hash/status/image_pending.
		 * @param int    $sideload_budget Shared image budget (by reference).
		 * @return array 'outcome' => 'created'|'updated'|'skipped'|'errors',
		 *               'image_pending' => bool.
		 */
		private static function upsert( $post_type, array $bundle, array $local, &$sideload_budget ) {
			$remote_id = $bundle['remote_id'];
			$existing  = isset( $local[ $remote_id ] ) ? $local[ $remote_id ] : null;

			if (
				$existing
				&& 'publish' === $existing['status']
				&& $existing['hash'] === $bundle['hash']
			) {
				if ( ! $existing['image_pending'] ) {
					// The common case on every run after the first: zero writes.
					return array(
						'outcome'       => 'skipped',
						'image_pending' => false,
					);
				}
				// Only the image is owed: retry it alone rather than
				// rewriting a post whose content has not changed — a feed of
				// permanently dead images must not mean a full rewrite of
				// every affected post on every run.
				$image = Portava_Sync_Media::ensure( $existing['post_id'], $bundle['image_url'], $sideload_budget );
				return array(
					'outcome'       => 'skipped',
					'image_pending' => ( 'pending' === $image ),
				);
			}

			if ( $existing ) {
				$post_id = $existing['post_id'];
				if ( 'trash' === $existing['status'] ) {
					// Reappeared upstream; the untrash filter pins publish.
					wp_untrash_post( $post_id );
				}
				$update = array_merge(
					$bundle['postarr'],
					array(
						'ID'          => $post_id,
						'post_status' => 'publish',
					)
				);
				$saved  = wp_update_post( wp_slash( $update ), true );
			} else {
				$insert = array_merge(
					$bundle['postarr'],
					array(
						'post_type'   => $post_type,
						'post_status' => 'publish',
					)
				);
				$saved  = wp_insert_post( wp_slash( $insert ), true );
				$post_id = is_wp_error( $saved ) ? 0 : (int) $saved;
			}

			if ( is_wp_error( $saved ) || $post_id <= 0 ) {
				return array(
					'outcome'       => 'errors',
					'image_pending' => false,
				);
			}

			foreach ( $bundle['meta'] as $key => $value ) {
				if ( null === $value ) {
					delete_post_meta( $post_id, $key );
				} else {
					update_post_meta( $post_id, $key, $value );
				}
			}

			update_post_meta( $post_id, self::ID_META, $remote_id );
			update_post_meta( $post_id, self::HASH_META, $bundle['hash'] );
			update_post_meta( $post_id, self::SYNCED_META, time() );

			foreach ( $bundle['terms'] as $taxonomy => $terms ) {
				// An empty array CLEARS — a category removed upstream must
				// not linger locally.
				wp_set_object_terms( $post_id, $terms, $taxonomy, false );
			}

			$image = Portava_Sync_Media::ensure( $post_id, $bundle['image_url'], $sideload_budget );

			return array(
				'outcome'       => $existing ? 'updated' : 'created',
				'image_pending' => ( 'pending' === $image ),
			);
		}

		/**
		 * Trash what a COMPLETE crawl did not see — with a two-strike guard
		 * on the one shape that could also be an upstream bug: a suddenly
		 * empty feed against a well-populated local set. One empty crawl
		 * records a strike and trashes nothing; a second consecutive one is
		 * believed.
		 *
		 * @param string $post_type The synced type.
		 * @param array  $local     remote_id => post data, from before the walk.
		 * @param array  $seen      remote_id => true for every crawled item.
		 * @param int    $total     The feed's own total.
		 * @return int Posts trashed.
		 */
		private static function reconcile( $post_type, array $local, array $seen, $total ) {
			$live = 0;
			foreach ( $local as $row ) {
				if ( 'trash' !== $row['status'] ) {
					$live++;
				}
			}

			$strikes = get_option( self::STRIKE_OPTION, array() );
			$strikes = is_array( $strikes ) ? $strikes : array();

			if ( 0 === (int) $total && $live > 20 ) {
				if ( empty( $strikes[ $post_type ] ) ) {
					$strikes[ $post_type ] = time();
					update_option( self::STRIKE_OPTION, $strikes, false );
					return 0;
				}
			}
			if ( isset( $strikes[ $post_type ] ) ) {
				unset( $strikes[ $post_type ] );
				update_option( self::STRIKE_OPTION, $strikes, false );
			}

			$trashed = 0;
			foreach ( $local as $remote_id => $row ) {
				if ( isset( $seen[ $remote_id ] ) || 'trash' === $row['status'] ) {
					continue;
				}
				wp_trash_post( $row['post_id'] );
				$trashed++;
			}
			return $trashed;
		}

		/**
		 * Everything local, keyed by remote id — one batched walk, meta served
		 * from a primed cache, and no meta_query anywhere (a JOIN per lookup
		 * at directory scale, and a Plugin Check sniff besides).
		 *
		 * @param string $post_type The synced type.
		 * @return array remote_id => { post_id, hash, status, image_pending }.
		 */
		private static function local_map( $post_type ) {
			$map   = array();
			$paged = 1;

			while ( true ) {
				$query = new WP_Query(
					array(
						'post_type'              => $post_type,
						'post_status'            => array( 'publish', 'draft', 'pending', 'future', 'private', 'trash' ),
						'posts_per_page'         => 100,
						'paged'                  => $paged,
						'fields'                 => 'ids',
						'orderby'                => 'ID',
						'order'                  => 'ASC',
						'no_found_rows'          => true,
						'update_post_term_cache' => false,
					)
				);

				if ( ! $query->posts ) {
					break;
				}

				update_meta_cache( 'post', $query->posts );

				foreach ( $query->posts as $post_id ) {
					$remote_id = (string) get_post_meta( $post_id, self::ID_META, true );
					if ( '' === $remote_id ) {
						continue;
					}
					$map[ $remote_id ] = array(
						'post_id'       => (int) $post_id,
						'hash'          => (string) get_post_meta( $post_id, self::HASH_META, true ),
						'status'        => (string) get_post_status( $post_id ),
						'image_pending' => '1' === (string) get_post_meta( $post_id, Portava_Sync_Media::PENDING_META, true ),
					);
				}

				if ( count( $query->posts ) < 100 ) {
					break;
				}
				$paged++;
			}

			return $map;
		}

		/**
		 * @param string $post_type The synced type.
		 * @return int Posts trashed.
		 */
		private static function trash_all( $post_type ) {
			$trashed = 0;

			while ( true ) {
				$query = new WP_Query(
					array(
						'post_type'              => $post_type,
						'post_status'            => array( 'publish', 'draft', 'pending', 'future', 'private' ),
						'posts_per_page'         => 100,
						'fields'                 => 'ids',
						'no_found_rows'          => true,
						'update_post_term_cache' => false,
						'update_post_meta_cache' => false,
					)
				);

				if ( ! $query->posts ) {
					break;
				}
				foreach ( $query->posts as $post_id ) {
					wp_trash_post( $post_id );
					$trashed++;
				}
			}

			return $trashed;
		}

		/**
		 * The support escape hatch and the uninstall rehearsal: force-delete
		 * every synced post, our attachments, every synced term, and the
		 * engine's own state.
		 */
		public static function purge() {
			foreach ( self::modules() as $module ) {
				while ( true ) {
					$query = new WP_Query(
						array(
							'post_type'              => $module['post_type'],
							'post_status'            => 'any',
							'posts_per_page'         => 100,
							'fields'                 => 'ids',
							'no_found_rows'          => true,
							'update_post_term_cache' => false,
							'update_post_meta_cache' => false,
						)
					);

					if ( ! $query->posts ) {
						break;
					}
					foreach ( $query->posts as $post_id ) {
						$thumbnail_id = (int) get_post_thumbnail_id( $post_id );
						if ( $thumbnail_id > 0 && '1' === (string) get_post_meta( $thumbnail_id, Portava_Sync_Media::ATTACHMENT_FLAG, true ) ) {
							wp_delete_attachment( $thumbnail_id, true );
						}
						wp_delete_post( $post_id, true );
					}
				}
			}

			foreach ( Portava_Sync_Post_Types::taxonomies() as $taxonomy ) {
				$terms = get_terms(
					array(
						'taxonomy'   => $taxonomy,
						'hide_empty' => false,
						'fields'     => 'ids',
					)
				);
				if ( is_array( $terms ) ) {
					foreach ( $terms as $term_id ) {
						wp_delete_term( (int) $term_id, $taxonomy );
					}
				}
			}

			delete_option( self::STATUS_OPTION );
			delete_option( self::STRIKE_OPTION );
			Portava_Sync_Media::reset_queues();
			wp_clear_scheduled_hook( self::IMAGES_HOOK );
		}

		/**
		 * @return array The status option, shaped.
		 */
		public static function status() {
			$status = get_option( self::STATUS_OPTION, array() );
			$status = is_array( $status ) ? $status : array();
			if ( ! isset( $status['modules'] ) || ! is_array( $status['modules'] ) ) {
				$status['modules'] = array();
			}
			return $status;
		}

		/**
		 * @return bool Whether this process now holds the run lock.
		 */
		private static function acquire_lock() {
			// add_option is an INSERT — it FAILS when the row exists, which is
			// the atomicity a get-then-set would fake. autoload=false so the
			// lock row never rides every page load.
			if ( add_option( self::LOCK_OPTION, (string) time(), '', false ) ) {
				return true;
			}

			$held = (int) get_option( self::LOCK_OPTION );
			if ( $held > 0 && ( time() - $held ) > self::LOCK_TIMEOUT ) {
				// A crashed run left its lock behind; steal it.
				update_option( self::LOCK_OPTION, (string) time(), false );
				return true;
			}

			return false;
		}

		private static function release_lock() {
			delete_option( self::LOCK_OPTION );
		}
	}
}

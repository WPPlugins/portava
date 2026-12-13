<?php
/**
 * Featured images for synced posts, without letting images own the sync.
 *
 * Loop Grid and Listing Grid cards lead with the featured image, so synced
 * posts need real attachments — but a portal with two hundred banners must
 * not turn one cron tick into two hundred downloads, and a fresh site must
 * not wait hours for its directory logos either. The shape that serves both:
 * every owed image goes into a FIFO QUEUE (an option, not a meta scan), the
 * crawl itself downloads a first small batch inline, and a self-chaining
 * drain tick (scheduled by the engine) works the rest off in bounded
 * time-slices until the queue is empty. Convergence is minutes of background
 * ticks, not hours of 15-minute budgets.
 *
 * Failure is bounded too: a download that keeps failing stops the chain
 * consuming ticks after MAX_ATTEMPTS and the post is marked failed — until
 * the upstream URL changes, which resets it. SVGs fail immediately:
 * WordPress refuses the type by policy, and attempting five times is noise.
 * The `portava_image_url` / `portava_logo_url` meta always carries the
 * remote URL, so a card can fall back to it while a download is owed.
 *
 * @package Portava
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Portava_Sync_Media' ) ) {

	class Portava_Sync_Media {

		/**
		 * Marks attachments this sync created, so purge and uninstall delete
		 * exactly ours and never a file the site owner uploaded.
		 */
		const ATTACHMENT_FLAG = '_portava_attachment';

		/** The remote URL the current featured image was downloaded from. */
		const SOURCE_META = '_portava_image_src';

		/** Set while a download is still owed (queued or mid-retry). */
		const PENDING_META = '_portava_image_pending';

		/** Failed downloads so far for the CURRENT source URL. */
		const ATTEMPTS_META = '_portava_image_attempts';

		/** The source URL that failed permanently (or was refused, e.g. SVG). */
		const FAILED_META = '_portava_image_failed';

		/** FIFO of post IDs owed a download. autoload=false, capped. */
		const QUEUE_OPTION = 'portava_sync_pending_images';

		/** Post IDs whose current source URL failed permanently. */
		const FAILED_OPTION = 'portava_sync_failed_images';

		/** Downloads tried per source URL before giving up on it. */
		const MAX_ATTEMPTS = 5;

		/** The queue never grows past this — beyond it, images wait for churn. */
		const QUEUE_CAP = 5000;

		/**
		 * Make the post's featured image match $image_url, within budget.
		 *
		 * @param int    $post_id   The synced post.
		 * @param string $image_url Remote image URL, '' for none.
		 * @param int    $budget    Downloads this caller still allows —
		 *                          decremented by reference per ATTEMPT.
		 * @return string 'done' (in sync), 'pending' (queued for the drain),
		 *                'failed' (given up on this URL), or 'removed'
		 *                (image gone upstream, cleaned up).
		 */
		public static function ensure( $post_id, $image_url, &$budget ) {
			$post_id   = (int) $post_id;
			$image_url = (string) $image_url;
			$current   = (string) get_post_meta( $post_id, self::SOURCE_META, true );

			if ( '' === $image_url ) {
				// Gone upstream: remove ours (and only ours), so the card
				// does not keep showing a banner the portal deleted.
				if ( '' !== $current ) {
					self::delete_own_thumbnail( $post_id );
					delete_post_meta( $post_id, self::SOURCE_META );
				}
				self::clear_tracking( $post_id );
				return 'removed';
			}

			if ( $current === $image_url && has_post_thumbnail( $post_id ) ) {
				self::clear_tracking( $post_id );
				return 'done';
			}

			// A URL that already failed permanently stays failed until the
			// portal serves a DIFFERENT one — retrying the same dead URL on
			// every crawl is exactly the tick-eating this ceiling exists for.
			$failed_url = (string) get_post_meta( $post_id, self::FAILED_META, true );
			if ( '' !== $failed_url ) {
				if ( $failed_url === $image_url ) {
					return 'failed';
				}
				// Upstream changed the image: clean slate for the new URL.
				delete_post_meta( $post_id, self::FAILED_META );
				delete_post_meta( $post_id, self::ATTEMPTS_META );
				self::remove_from( self::FAILED_OPTION, $post_id );
			}

			// WordPress refuses SVG uploads by policy (script-capable
			// markup); five identical refusals teach nothing. The settings
			// screen points at the fix: re-upload as PNG/JPG in the portal.
			if ( self::is_svg_url( $image_url ) ) {
				return self::mark_failed( $post_id, $image_url );
			}

			if ( $budget <= 0 ) {
				update_post_meta( $post_id, self::PENDING_META, '1' );
				self::add_to_queue( $post_id );
				return 'pending';
			}

			// The ATTEMPT spends the budget, not the success — a failing
			// image must not get unlimited tries per slice while counting
			// as free.
			$budget--;

			$attachment_id = self::sideload( $image_url, $post_id );
			if ( is_wp_error( $attachment_id ) ) {
				$attempts = (int) get_post_meta( $post_id, self::ATTEMPTS_META, true ) + 1;
				if ( $attempts >= self::MAX_ATTEMPTS ) {
					return self::mark_failed( $post_id, $image_url );
				}
				update_post_meta( $post_id, self::ATTEMPTS_META, (string) $attempts );
				update_post_meta( $post_id, self::PENDING_META, '1' );
				self::add_to_queue( $post_id );
				return 'pending';
			}

			// Replace, never accumulate: the old download has no other owner.
			self::delete_own_thumbnail( $post_id );

			update_post_meta( $attachment_id, self::ATTACHMENT_FLAG, '1' );
			set_post_thumbnail( $post_id, $attachment_id );
			update_post_meta( $post_id, self::SOURCE_META, $image_url );
			self::clear_tracking( $post_id );

			return 'done';
		}

		/**
		 * Work the queue for up to $seconds, oldest first.
		 *
		 * Re-reads each post's OWN url meta rather than trusting what was
		 * queued: the drain may run many crawls after the enqueue, and the
		 * current URL is the only one worth downloading.
		 *
		 * @param int $seconds Time budget for this slice.
		 * @return array { processed: attempts made, remaining: queue length after }.
		 */
		public static function drain( $seconds ) {
			$started   = microtime( true );
			$processed = 0;
			$queue     = self::get_ids( self::QUEUE_OPTION );

			foreach ( $queue as $post_id ) {
				if ( ( microtime( true ) - $started ) > $seconds ) {
					break;
				}

				$post_id = (int) $post_id;
				$status  = get_post_status( $post_id );

				// Deleted or trashed since it was queued: nothing to do —
				// if it comes back, the crawl's pending branch re-enqueues.
				if ( false === $status || 'trash' === $status ) {
					self::remove_from( self::QUEUE_OPTION, $post_id );
					delete_post_meta( $post_id, self::PENDING_META );
					continue;
				}

				$one = 1;
				self::ensure( $post_id, self::current_url( $post_id ), $one );
				$processed++;
			}

			return array(
				'processed' => $processed,
				'remaining' => count( self::get_ids( self::QUEUE_OPTION ) ),
			);
		}

		/**
		 * @return int Posts still owed a download.
		 */
		public static function pending_count() {
			return count( self::get_ids( self::QUEUE_OPTION ) );
		}

		/**
		 * @return int Posts whose current image URL failed permanently.
		 */
		public static function failed_count() {
			return count( self::get_ids( self::FAILED_OPTION ) );
		}

		/** Forget all queue/failed state (purge, deactivation). */
		public static function reset_queues() {
			delete_option( self::QUEUE_OPTION );
			delete_option( self::FAILED_OPTION );
		}

		/**
		 * The remote image URL a synced post currently advertises.
		 *
		 * @param int $post_id The synced post.
		 * @return string
		 */
		private static function current_url( $post_id ) {
			$url = (string) get_post_meta( $post_id, 'portava_image_url', true );
			if ( '' === $url ) {
				// Businesses carry their image as a logo.
				$url = (string) get_post_meta( $post_id, 'portava_logo_url', true );
			}
			return $url;
		}

		/**
		 * @param int    $post_id   The synced post.
		 * @param string $image_url The URL being given up on.
		 * @return string Always 'failed'.
		 */
		private static function mark_failed( $post_id, $image_url ) {
			update_post_meta( $post_id, self::FAILED_META, $image_url );
			delete_post_meta( $post_id, self::PENDING_META );
			delete_post_meta( $post_id, self::ATTEMPTS_META );
			self::remove_from( self::QUEUE_OPTION, $post_id );
			self::add_to( self::FAILED_OPTION, $post_id );
			return 'failed';
		}

		/**
		 * @param int $post_id Post whose image bookkeeping is settled.
		 */
		private static function clear_tracking( $post_id ) {
			delete_post_meta( $post_id, self::PENDING_META );
			delete_post_meta( $post_id, self::ATTEMPTS_META );
			delete_post_meta( $post_id, self::FAILED_META );
			self::remove_from( self::QUEUE_OPTION, $post_id );
			self::remove_from( self::FAILED_OPTION, $post_id );
		}

		/**
		 * @param string $url Candidate image URL.
		 * @return bool Whether its path names an .svg file.
		 */
		private static function is_svg_url( $url ) {
			$path = (string) wp_parse_url( $url, PHP_URL_PATH );
			return (bool) preg_match( '/\.svg$/i', $path );
		}

		private static function add_to_queue( $post_id ) {
			$ids = self::get_ids( self::QUEUE_OPTION );
			if ( count( $ids ) >= self::QUEUE_CAP ) {
				return;
			}
			self::add_to( self::QUEUE_OPTION, $post_id );
		}

		/**
		 * @param string $option One of the id-list options.
		 * @return int[]
		 */
		private static function get_ids( $option ) {
			$ids = get_option( $option, array() );
			return is_array( $ids ) ? array_values( array_map( 'intval', $ids ) ) : array();
		}

		private static function add_to( $option, $post_id ) {
			$ids     = self::get_ids( $option );
			$post_id = (int) $post_id;
			if ( in_array( $post_id, $ids, true ) ) {
				return;
			}
			$ids[] = $post_id;
			update_option( $option, $ids, false );
		}

		private static function remove_from( $option, $post_id ) {
			$ids     = self::get_ids( $option );
			$post_id = (int) $post_id;
			$index   = array_search( $post_id, $ids, true );
			if ( false === $index ) {
				return;
			}
			unset( $ids[ $index ] );
			update_option( $option, array_values( $ids ), false );
		}

		/**
		 * @param string $url     Remote image URL.
		 * @param int    $post_id Parent post.
		 * @return int|WP_Error Attachment id.
		 */
		private static function sideload( $url, $post_id ) {
			self::load_admin_includes();

			$attachment_id = media_sideload_image( $url, $post_id, null, 'id' );

			if ( ! is_wp_error( $attachment_id ) && ! is_int( $attachment_id ) ) {
				// Belt for odd returns across WP versions.
				$attachment_id = (int) $attachment_id;
				if ( $attachment_id <= 0 ) {
					return new WP_Error( 'portava_sideload', 'Unexpected sideload return.' );
				}
			}

			return $attachment_id;
		}

		/**
		 * Delete the post's featured image IF the sync created it.
		 *
		 * @param int $post_id The synced post.
		 */
		private static function delete_own_thumbnail( $post_id ) {
			$thumbnail_id = (int) get_post_thumbnail_id( $post_id );
			if ( $thumbnail_id <= 0 ) {
				return;
			}
			delete_post_thumbnail( $post_id );
			if ( '1' === (string) get_post_meta( $thumbnail_id, self::ATTACHMENT_FLAG, true ) ) {
				wp_delete_attachment( $thumbnail_id, true );
			}
		}

		/**
		 * media_sideload_image() lives in admin-land; a cron request has not
		 * loaded it. Idempotent by require_once.
		 */
		private static function load_admin_includes() {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
	}
}

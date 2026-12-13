<?php
/**
 * Transient-backed cache with stale-copy degradation.
 *
 * @package Portava
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Portava_Cache' ) ) {

	class Portava_Cache {

		const PREFIX       = 'portava_';
		const STALE_PREFIX = 'portava_stale_';
		const INDEX_OPTION = 'portava_cache_index';

		/**
		 * Return the cached value for $key, or fetch, cache and return it.
		 *
		 * Only arrays enter the cache: a WP_Error must never stick — a passing
		 * 401 during key rotation would otherwise poison the page for a full
		 * TTL. Every fresh value also lands in a 24h stale copy; when a fetch
		 * fails, that copy keeps yesterday's content on the page instead of an
		 * empty state.
		 *
		 * @param string   $key   Cache identity (endpoint + args + key hash).
		 * @param int      $ttl   Fresh lifetime in seconds (min 60).
		 * @param callable $fetch Returns an array on success, WP_Error on failure.
		 * @return array|WP_Error|mixed The cached/fetched array, the stale copy,
		 *                              or whatever $fetch returned.
		 */
		public static function remember( $key, $ttl, $fetch ) {
			$hash  = md5( (string) $key );
			$fresh = self::PREFIX . $hash;
			$stale = self::STALE_PREFIX . $hash;

			$cached = get_transient( $fresh );
			if ( is_array( $cached ) ) {
				return $cached;
			}

			$value = call_user_func( $fetch );

			if ( is_array( $value ) ) {
				set_transient( $fresh, $value, max( MINUTE_IN_SECONDS, (int) $ttl ) );
				set_transient( $stale, $value, DAY_IN_SECONDS );
				self::remember_names( array( $fresh, $stale ) );
				return $value;
			}

			$fallback = get_transient( $stale );
			if ( is_array( $fallback ) ) {
				return $fallback;
			}

			return $value;
		}

		/**
		 * Delete every transient this cache has created.
		 *
		 * @return int Number of transients deleted.
		 */
		public static function flush() {
			$index   = get_option( self::INDEX_OPTION, array() );
			$deleted = 0;

			if ( is_array( $index ) ) {
				foreach ( $index as $name ) {
					if ( is_string( $name ) && delete_transient( $name ) ) {
						$deleted++;
					}
				}
			}

			delete_option( self::INDEX_OPTION );

			return $deleted;
		}

		/**
		 * Track created transient names in an option: external object caches
		 * cannot be wildcard-deleted, so flush() and uninstall walk this list.
		 *
		 * @param string[] $names Transient names to index.
		 */
		private static function remember_names( array $names ) {
			$index = get_option( self::INDEX_OPTION, array() );
			if ( ! is_array( $index ) ) {
				$index = array();
			}

			$merged = array_values( array_unique( array_merge( $index, $names ) ) );
			if ( count( $merged ) !== count( $index ) ) {
				update_option( self::INDEX_OPTION, $merged, false );
			}
		}
	}
}

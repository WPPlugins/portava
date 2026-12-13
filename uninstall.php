<?php
/**
 * Uninstall cleanup: options and every transient the plugin created.
 *
 * The plugin file is not loaded during uninstall, so option and transient
 * names are spelled out here rather than referenced from class constants.
 *
 * @package Portava
 */

// WordPress defines this constant only while running a real uninstall.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// External object caches cannot be wildcard-deleted, which is why the cache
// keeps this index of every transient name it has created.
$portava_cache_index = get_option( 'portava_cache_index', array() );
if ( is_array( $portava_cache_index ) ) {
	foreach ( $portava_cache_index as $portava_transient_name ) {
		if ( is_string( $portava_transient_name ) ) {
			delete_transient( $portava_transient_name );
		}
	}
}

// The updater's manifest transient lives outside the content-cache index.
delete_transient( 'portava_update_manifest' );

// ── Synced content ───────────────────────────────────────────────────────────
//
// The shadow posts the content sync created (0.2.0+): every post of the three
// synced types, the featured images the sync itself downloaded (flagged
// `_portava_attachment` — never a file the site owner uploaded), and the
// synced taxonomy terms. Registration stubs first: the plugin is not loaded
// during uninstall, and deleting posts of an unregistered type routes their
// taxonomy cleanup wrong.

$portava_sync_types = array( 'portava_event', 'portava_news', 'portava_business' );
$portava_taxonomies = array(
	'portava_event_category',
	'portava_event_type',
	'portava_news_category',
	'portava_news_tag',
	'portava_industry',
);

foreach ( $portava_sync_types as $portava_sync_type ) {
	register_post_type( $portava_sync_type, array( 'public' => false ) );
}
foreach ( $portava_taxonomies as $portava_taxonomy ) {
	register_taxonomy( $portava_taxonomy, $portava_sync_types, array( 'public' => false ) );
}

foreach ( $portava_sync_types as $portava_sync_type ) {
	// Batched: a large directory must not build one giant id array.
	while ( true ) {
		$portava_post_ids = get_posts(
			array(
				'post_type'              => $portava_sync_type,
				'post_status'            => 'any',
				'posts_per_page'         => 100,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		if ( ! $portava_post_ids ) {
			break;
		}
		foreach ( $portava_post_ids as $portava_post_id ) {
			$portava_thumbnail_id = (int) get_post_thumbnail_id( $portava_post_id );
			if ( $portava_thumbnail_id > 0 && '1' === (string) get_post_meta( $portava_thumbnail_id, '_portava_attachment', true ) ) {
				wp_delete_attachment( $portava_thumbnail_id, true );
			}
			wp_delete_post( $portava_post_id, true );
		}
	}
}

foreach ( $portava_taxonomies as $portava_taxonomy ) {
	$portava_term_ids = get_terms(
		array(
			'taxonomy'   => $portava_taxonomy,
			'hide_empty' => false,
			'fields'     => 'ids',
		)
	);
	if ( is_array( $portava_term_ids ) ) {
		foreach ( $portava_term_ids as $portava_term_id ) {
			wp_delete_term( (int) $portava_term_id, $portava_taxonomy );
		}
	}
}

$portava_options = array(
	'portava_api_key',
	'portava_api_base',
	'portava_cache_minutes',
	'portava_cache_index',
	'portava_sync_enabled',
	'portava_sync_interval',
	'portava_sync_status',
	'portava_sync_lock',
	'portava_sync_zero_strike',
	'portava_sync_pending_images',
	'portava_sync_failed_images',
	'portava_version',
);

foreach ( $portava_options as $portava_option_name ) {
	delete_option( $portava_option_name );
}

// The sync's scheduled work dies with its data.
wp_clear_scheduled_hook( 'portava_sync_cron' );
wp_clear_scheduled_hook( 'portava_sync_continue' );
wp_clear_scheduled_hook( 'portava_sync_retry' );
wp_clear_scheduled_hook( 'portava_sync_images' );

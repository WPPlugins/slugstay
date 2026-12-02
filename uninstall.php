<?php
/**
 * Remove plugin records and options. Media Library files are left in place.
 *
 * @package Slugstay
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Delete this plugin's options and static file records for the current site.
 *
 * Option and post type names match Slugstay_Plugin. Uninstall does not load the plugin.
 */
function slugstay_uninstall_site() {
	delete_option( 'slugstay_allowed_mimes' );
	delete_option( 'slugstay_rewrite_rules' );

	$ids = get_posts(
		array(
			'post_type'              => 'slugstay_file',
			'post_status'            => 'any',
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
		)
	);

	foreach ( $ids as $id ) {
		wp_delete_post( (int) $id, true );
	}
}

/**
 * Delete records and options on this site, or on every site in a network.
 */
function slugstay_uninstall() {
	if ( ! is_multisite() ) {
		slugstay_uninstall_site();
		return;
	}

	$site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $site_ids as $site_id ) {
		switch_to_blog( (int) $site_id );
		slugstay_uninstall_site();
		restore_current_blog();
	}
}

slugstay_uninstall();

<?php
/**
 * Remove Playful Sparkle Hide Login settings on explicit uninstall.
 *
 * The plugin does not add rewrite rules or create custom database tables.
 *
 * @package PlayfulSparkle\HideLogin
 * @license GPL-2.0-or-later
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_site_transient( 'playful_sparkle_hide_login_disable_notice_warning_comments' );

if ( is_multisite() ) {
	delete_site_option( 'playful_sparkle_hide_login_login_slug' );
	delete_site_option( 'playful_sparkle_hide_login_enabled' );
	delete_site_option( 'playful_sparkle_hide_login_redirect_slug' );
	delete_site_option( 'playful_sparkle_hide_login_redirect_destination' );

	$playful_sparkle_hide_login_offset = 0;
	do {
		if ( function_exists( 'get_sites' ) ) {
			$playful_sparkle_hide_login_blog_ids = get_sites(
				array(
					'number'  => 100,
					'offset'  => $playful_sparkle_hide_login_offset,
					'fields'  => 'ids',
					'orderby' => 'id',
					'order'   => 'ASC',
				)
			);
		} else {
			global $wpdb;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WordPress 4.1-4.5 do not provide get_sites(); this read-only, prepared, bounded query is the compatibility fallback for uninstall cleanup, where caching would add no value.
			$playful_sparkle_hide_login_blog_ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT blog_id FROM {$wpdb->blogs} ORDER BY blog_id ASC LIMIT %d OFFSET %d",
					100,
					$playful_sparkle_hide_login_offset
				)
			);
		}

		if ( ! is_array( $playful_sparkle_hide_login_blog_ids ) || empty( $playful_sparkle_hide_login_blog_ids ) ) {
			break;
		}

		foreach ( $playful_sparkle_hide_login_blog_ids as $playful_sparkle_hide_login_blog_id ) {
			$playful_sparkle_hide_login_blog_id = (int) $playful_sparkle_hide_login_blog_id;
			if ( $playful_sparkle_hide_login_blog_id < 1 ) {
				continue;
			}

			switch_to_blog( $playful_sparkle_hide_login_blog_id );
			delete_option( 'playful_sparkle_hide_login_login_slug' );
			delete_option( 'playful_sparkle_hide_login_enabled' );
			delete_option( 'playful_sparkle_hide_login_redirect_slug' );
			delete_option( 'playful_sparkle_hide_login_redirect_destination' );
			restore_current_blog();
		}

		$playful_sparkle_hide_login_offset += count( $playful_sparkle_hide_login_blog_ids );
	} while ( count( $playful_sparkle_hide_login_blog_ids ) === 100 );
} else {
	delete_option( 'playful_sparkle_hide_login_login_slug' );
	delete_option( 'playful_sparkle_hide_login_enabled' );
	delete_option( 'playful_sparkle_hide_login_redirect_slug' );
	delete_option( 'playful_sparkle_hide_login_redirect_destination' );
}

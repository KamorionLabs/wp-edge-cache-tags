<?php
/**
 * Uninstall: removes options and the cron event.
 *
 * @package KamorionLabs\EdgeCacheTags
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'edge_cache_tags_log' );
delete_option( 'edge_cache_tags_pending' );
delete_transient( 'edge_cache_tags_aws_credentials' );
wp_clear_scheduled_hook( 'edge_cache_tags_process_pending' );

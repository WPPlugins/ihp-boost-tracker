<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package IHP_Boost_Tracker
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'ihp_boost_tracker_opts' );
delete_transient( 'ihpb_live_stats' );
delete_transient( 'ihpb_flash_msg' );
delete_transient( 'ihpb_flash_err' );

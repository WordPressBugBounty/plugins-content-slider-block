<?php
/**
 * Uninstall handler for Content Slider Block.
 *
 * Cleans up plugin data when the plugin is deleted from the admin.
 * Only runs if the user has opted in via the "Delete data on uninstall" setting.
 *
 * @package content-slider-block
 */

// Exit if not called by WordPress.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Freemius Lite: remove the opt-in data it stored for this plugin (whatever the setting below). Nothing is sent anywhere.
if ( file_exists( __DIR__ . '/vendor/freemius-lite/inc/Uninstall.php' ) ) {
	require_once __DIR__ . '/vendor/freemius-lite/inc/Uninstall.php';
	fs_lite_uninstall( 'content-slider-block' );
}

// Everything the plugin stores is in csbOptions. Earlier versions kept the uninstall choice in csb_options.
$csb_options = get_option( 'csbOptions', false );
if ( is_array( $csb_options ) ) {
	$csb_delete_data = ! empty( $csb_options['deleteDataOnUninstall'] );
} else {
	$csb_legacy = get_option( 'csb_options', [] );
	$csb_delete_data = is_array( $csb_legacy ) && ! empty( $csb_legacy['delete_data_on_uninstall'] );
}

if ( ! $csb_delete_data ) {
	return;
}

// The other edition of Content Slider Block uses the same options: keep the data while it is installed.
// Both editions share the text domain.
if ( ! function_exists( 'get_plugins' ) ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
}
$csb_this_plugin = plugin_basename( __DIR__ . '/plugin.php' );
foreach ( get_plugins() as $csb_plugin_file => $csb_plugin_data ) {
	if ( $csb_plugin_file !== $csb_this_plugin && 'content-slider-block' === ( $csb_plugin_data['TextDomain'] ?? '' ) ) {
		return;
	}
}

// Saved sliders (the 'csb' post type and its shortcode) belong to Content Slider Block Pro; the free plugin has neither,
// so it leaves them alone. Pro's own uninstall deletes them.

// Delete the plugin's options: csbOptions (settings) and those of earlier versions.
// The plugin keeps no transients.
foreach ( [ 'csbOptions', 'csb_options', 'csb_user_type' ] as $csb_option ) {
	delete_option( $csb_option );
}

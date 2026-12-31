<?php
/**
 * Freemius Lite — removes a plugin's opt-in data when the plugin is deleted.
 *
 * A plugin without its own uninstall.php gets this from the SDK (see BPluginsFSLite). A plugin with an
 * uninstall.php calls it there, because WordPress then runs only that file:
 *
 *     require_once __DIR__ . '/vendor/freemius-lite/inc/Uninstall.php';
 *     fs_lite_uninstall( 'your-freemius-slug' );
 *
 * Nothing is sent anywhere: it only deletes what this SDK stored on the site for that plugin.
 *
 * @package BPlugins\FreemiusLite
 * @since   2.3.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'fs_lite_uninstall' ) ) {
	/**
	 * Deletes the opt-in data the SDK stored for one plugin.
	 *
	 * The plugin's entries in `fs_lite_accounts` (its opt-in state, its install keys and its pending
	 * notice), the Freemius user it opted in with when no other plugin uses that user, and its
	 * `{slug}-redirect` option and `{slug}-activation-redirect` transient. When no plugin's data is
	 * left, `fs_lite_accounts` and `fs_lite_unique_id` go too.
	 *
	 * @param string $slug The plugin's Freemius slug (the `slug` passed to fs_lite_dynamic_init()).
	 */
	function fs_lite_uninstall( string $slug ): void {
		if ( '' === $slug ) {
			return;
		}

		delete_option( $slug . '-redirect' );
		delete_transient( $slug . '-activation-redirect' );

		$accounts = get_option( 'fs_lite_accounts' );
		if ( ! is_array( $accounts ) ) {
			delete_option( 'fs_lite_accounts' );
			delete_option( 'fs_lite_unique_id' );
			return;
		}

		$site    = (array) ( $accounts['sites'][ $slug ] ?? [] );
		$user_id = (string) ( $site['user_id'] ?? '' );

		foreach ( [ 'plugin_data', 'sites', 'admin_notices' ] as $key ) {
			if ( isset( $accounts[ $key ] ) && is_array( $accounts[ $key ] ) ) {
				unset( $accounts[ $key ][ $slug ] );
			}
		}

		// The Freemius user stays while another plugin's install belongs to it.
		if ( '' !== $user_id && isset( $accounts['users'] ) && is_array( $accounts['users'] ) ) {
			$in_use = false;
			foreach ( (array) ( $accounts['sites'] ?? [] ) as $other ) {
				if ( (string) ( ( (array) $other )['user_id'] ?? '' ) === $user_id ) {
					$in_use = true;
					break;
				}
			}
			if ( ! $in_use ) {
				unset( $accounts['users'][ $user_id ] );
			}
		}

		// Installs saved before 2.3.4 do not name their user: those users go with the last install.
		if ( empty( $accounts['sites'] ) ) {
			unset( $accounts['users'] );
		}

		if ( empty( $accounts['plugin_data'] ) && empty( $accounts['sites'] ) && empty( $accounts['admin_notices'] ) ) {
			delete_option( 'fs_lite_accounts' );
			delete_option( 'fs_lite_unique_id' );
			return;
		}

		update_option( 'fs_lite_accounts', $accounts, false );
	}
}

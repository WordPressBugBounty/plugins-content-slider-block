<?php
/**
 * Freemius Lite SDK — Entry point.
 *
 * Consumer plugins call fs_lite_dynamic_init() to bootstrap.
 *
 * @package BPlugins\FreemiusLite
 * @since   2.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Outside the class check: an older copy of the SDK loaded by another plugin may already have defined the class.
require_once __DIR__ . '/inc/Uninstall.php';

if ( ! class_exists( 'BPluginsFSLite' ) ) {
	require_once __DIR__ . '/inc/FreemiusAdmin.php';

	class BPluginsFSLite {

		/** SDK release. Also names the script handles, so different copies never share one. */
		const VERSION = '2.3.5';

		protected object  $config;
		public    string  $prefix = '';
		protected string  $plugin_file;
		private   ?object $lc = null;

		public function __construct( array $config = [] ) {
			foreach ( [ '__FILE__', 'slug', 'id' ] as $key ) {
				if ( empty( $config[ $key ] ) ) {
					throw new \InvalidArgumentException( 'Freemius Lite: \'' . esc_html( $key ) . '\' is required in config.' );
				}
			}
			$this->plugin_file = $config['__FILE__'];
			$this->config      = (object) $config;
			$this->prefix      = $config['prefix'] ?? $config['slug'] ?? '';

			if ( is_admin() ) {
				new FreemiusLiteAdmin( $this->config, $this->plugin_file );
			}

			// If the plugin was deactivated while the full Freemius SDK was loaded (for example by its Pro
			// plugin), Freemius registered its own uninstall callback for it. Deleting the plugin later with
			// only this SDK loaded would then end in a fatal error, so drop that callback first.
			add_action( 'uninstall_' . plugin_basename( $this->plugin_file ), [ $this, 'drop_full_sdk_uninstall_hook' ], 9 );

			// Deleting the plugin removes what the SDK stored for it. WordPress fires this action only for a
			// plugin with a registered uninstall callback (FreemiusLiteAdmin registers one) and no uninstall.php;
			// a plugin with an uninstall.php calls fs_lite_uninstall() there.
			add_action( 'uninstall_' . plugin_basename( $this->plugin_file ), [ $this, 'on_uninstall' ] );
		}

		/**
		 * Removes the plugin's opt-in data when the plugin is deleted.
		 */
		public function on_uninstall(): void {
			if ( function_exists( 'fs_lite_uninstall' ) ) {
				fs_lite_uninstall( (string) $this->config->slug );
			}
		}

		/**
		 * Removes the full Freemius SDK's uninstall callback when that SDK is not loaded.
		 */
		public function drop_full_sdk_uninstall_hook(): void {
			if ( ! class_exists( 'Freemius' ) ) {
				remove_action( current_action(), [ 'Freemius', '_uninstall_plugin_hook' ] );
			}
		}

		public function is_premium(): bool {
			return (bool) ( $this->lc->isPipe ?? false );
		}

		public function can_use_premium_feature(): bool  { return $this->is_premium(); }
		public function can_use_premium_code(): bool      { return $this->is_premium(); }
		public function can_use_premium_code__premium_only(): bool { return $this->is_premium(); }
		public function is__premium_only(): bool          { return $this->is_premium(); }

		/**
		 * Kept for API compatibility. It does nothing: the SDK never deactivates plugins. (It used to
		 * deactivate the plugin that first defined the shared `{prefix}_fs()` function.)
		 */
		public function uninstall_plugin(): void {}

		/**
		 * Kept for API compatibility with the full Freemius SDK. It does nothing: the SDK never
		 * deactivates plugins. A free plugin should stay idle while its Pro version is active.
		 *
		 * @param bool   $is_premium Unused.
		 * @param string $file       Unused.
		 */
		public function set_basename( bool $is_premium, string $file ): void {} // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter

	}
}

if ( ! function_exists( 'fs_lite_dynamic_init' ) ) {
	function fs_lite_dynamic_init( array $module ) {
		if ( function_exists( 'fs_dynamic_init' ) ) {
			return fs_dynamic_init( $module );
		}
		if ( empty( $module['__FILE__'] ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace
			$c = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 1 );
			$module['__FILE__'] = $c[0]['file'] ?? null;
			if ( empty( $module['__FILE__'] ) ) {
				throw new \Error( 'Freemius Lite: __FILE__ required.' );
			}
		}
		return new BPluginsFSLite( $module );
	}
}

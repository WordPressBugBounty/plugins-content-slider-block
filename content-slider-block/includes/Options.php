<?php
namespace CSB;

if ( !defined( 'ABSPATH' ) ) { exit; }

// The same file ships in Content Slider Block and Content Slider Block Pro. Whichever loads first declares the class.
if ( !class_exists( __NAMESPACE__ . '\Options' ) ) {
	/**
	 * Options class
	 * Everything the plugin stores lives in one option, csbOptions, and is read and written here.
	 *
	 * @package CSB
	 */
	class Options {
		/**
		 * The option that holds all the plugin's settings.
		 */
		const OPTION = 'csbOptions';

		/**
		 * Options of earlier versions. csb_options held delete_data_on_uninstall (Pro since 3.2.1) and the dismissals
		 * of a dashboard banner that is gone (free 3.2.3); csb_user_type was a licence flag of Pro 3.1.x that nothing
		 * reads any more. The uninstall choice moves into csbOptions once, then they are deleted.
		 */
		const LEGACY_OPTIONS = [ 'csb_options', 'csb_user_type' ];

		/**
		 * Constructor.
		 * Registers options-related hooks.
		 */
		public function __construct() {
			add_action( 'wp_ajax_csbSaveUninstallOption', [ $this, 'saveUninstallOption' ] );
			add_action( 'wp_ajax_csbSaveGoogleFonts', [ $this, 'saveGoogleFonts' ] );
		}

		/**
		 * Default values.
		 *
		 * @return array
		 */
		public static function defaults() {
			return [
				'deleteDataOnUninstall'	=> false,
				// Whether a font chosen in a slider's Typography settings loads from Google Fonts. Off until an administrator turns it on.
				'googleFonts'			=> false,
			];
		}

		/**
		 * Retrieves all plugin options, merged with defaults.
		 *
		 * @return array The plugin options.
		 */
		public static function getOptions() {
			$options = get_option( self::OPTION, false );

			if ( false === $options ) {
				$options = self::migrate();
			}

			return wp_parse_args( is_array( $options ) ? $options : [], self::defaults() );
		}

		/**
		 * Updates plugin options.
		 *
		 * @param array $new_options The options to update.
		 * @return bool True on success, false on failure.
		 */
		public static function updateOptions( $new_options ) {
			$options = self::getOptions();
			$updated_options = array_merge( $options, $new_options );
			return update_option( self::OPTION, $updated_options );
		}

		/**
		 * Moves the options of earlier versions into csbOptions and deletes them. It runs once: it always saves
		 * csbOptions, also when there was nothing to move.
		 *
		 * @return array The saved options.
		 */
		private static function migrate() {
			$options	= self::defaults();
			$old		= get_option( 'csb_options', [] );
			$old		= is_array( $old ) ? $old : [];

			if ( isset( $old['delete_data_on_uninstall'] ) ) {
				$options['deleteDataOnUninstall'] = (bool) $old['delete_data_on_uninstall'];
			}

			update_option( self::OPTION, $options );

			foreach ( self::LEGACY_OPTIONS as $name ) {
				delete_option( $name );
			}

			return $options;
		}

		/**
		 * Saves the "delete data on uninstall" option via AJAX.
		 *
		 * @return void
		 */
		public function saveUninstallOption() {
			check_ajax_referer( 'csbSaveUninstallOption', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( __( 'Permission denied.', 'content-slider-block' ) );
			}

			$enabled = isset( $_POST['enabled'] ) && 'true' === sanitize_text_field( wp_unslash( $_POST['enabled'] ) );

			self::updateOptions( [ 'deleteDataOnUninstall' => $enabled ] );

			wp_send_json_success( [
				'enabled' => $enabled,
				'message' => $enabled
					? __( 'All plugin data will be deleted when uninstalled.', 'content-slider-block' )
					: __( 'Plugin data will be preserved when uninstalled.', 'content-slider-block' )
			] );
		}

		/**
		 * Saves the "Load Google Fonts" option via AJAX.
		 *
		 * @return void
		 */
		public function saveGoogleFonts() {
			check_ajax_referer( 'csbSaveGoogleFonts', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( __( 'Permission denied.', 'content-slider-block' ) );
			}

			$enabled = isset( $_POST['enabled'] ) && 'true' === sanitize_text_field( wp_unslash( $_POST['enabled'] ) );

			self::updateOptions( [ 'googleFonts' => $enabled ] );

			wp_send_json_success( [
				'enabled' => $enabled,
				'message' => $enabled
					? __( 'Google Fonts are on. Fonts chosen in the sliders now load from Google.', 'content-slider-block' )
					: __( 'Google Fonts are off. Nothing is loaded from Google.', 'content-slider-block' )
			] );
		}

		/**
		 * Whether data is deleted when the plugin is uninstalled ("Delete data on uninstall" on the Settings page).
		 *
		 * @return bool
		 */
		public static function deleteDataOnUninstall() {
			return (bool) self::getOptions()['deleteDataOnUninstall'];
		}

		/**
		 * Whether an administrator allowed fonts to load from Google Fonts ("Load Google Fonts" on the Settings page).
		 *
		 * @return bool
		 */
		public static function googleFonts() {
			return (bool) self::getOptions()['googleFonts'];
		}
	}
	new Options();
}

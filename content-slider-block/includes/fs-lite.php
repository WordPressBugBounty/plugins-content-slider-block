<?php
if ( !defined( 'ABSPATH' ) ) { exit; }

if ( ! function_exists( 'csb_fs' ) ) {
	/**
	 * Initializes or returns the Freemius Lite integration instance for the plugin.
	 *
	 * @since 1.0.0
	 * @return Freemius The Freemius instance.
	 */
	function csb_fs() {
		global $csb_fs;

		if ( !isset( $csb_fs ) ) {
			require_once CSB_DIR_PATH . '/vendor/freemius-lite/start.php';

			$csb_fs = fs_lite_dynamic_init( [
				'id'					=> '14795',
				'slug'					=> 'content-slider-block',
				'__FILE__'				=> CSB_DIR_PATH . 'plugin.php',
				'premium_slug'			=> 'content-slider-block-pro',
				'type'					=> 'plugin',
				'public_key'			=> 'pk_9c4ec15b2a1340392c3932bd66c9e',
				'is_premium'			=> false,
				'menu'					=> [
					'slug'			=> 'content-slider-block',
					'first-path'	=> 'tools.php?page=content-slider-block',
					'parent'		=> [
						'slug'	=> 'tools.php'
					]
				]
			] );

			// When another plugin has loaded the full Freemius SDK, Freemius Lite hands over to it, and
			// the full SDK would deactivate this plugin when Content Slider Block Pro is activated. Both stay active.
			if ( method_exists( $csb_fs, 'add_filter' ) ) {
				$csb_fs->add_filter( 'deactivate_on_activation', '__return_false' );
			}
		}

		return $csb_fs;
	}

	csb_fs();
	do_action( 'csb_fs_loaded' );
}

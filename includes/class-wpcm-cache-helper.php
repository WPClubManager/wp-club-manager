<?php
/**
 * WPCM_Cache_Helper class.
 *
 * @author      ClubPress
 * @category    Admin
 * @package     WPClubManager/Classes
 * @version     2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * WPCM_Cache_Helper
 */
class WPCM_Cache_Helper {

	/**
	 * Hook in methods.
	 */
	public static function init() {
		add_action( 'create_plugin_transient_name', array( __CLASS__, 'create_plugin_transient_name' ) );
		add_action( 'update_plugin_transient_keys', array( __CLASS__, 'update_plugin_transient_keys' ) );
		add_action( 'delete_plugin_transients', array( __CLASS__, 'delete_plugin_transients' ) );
		add_action( 'wp_ajax_wpcm_clear_transients', array( __CLASS__, 'wpcm_clear_transients' ) );
	}

	/**
	 * @param array  $atts
	 * @param string $type
	 *
	 * @return string
	 */
	public static function create_plugin_transient_name( $atts, $type = 'players' ) {

		// Hash keys as well as values so [x limit="5"] and [x comp="5"] get
		// separate entries. Before WordPress 6.5 a shortcode without
		// attributes passes '' rather than an array.
		$names          = wp_json_encode( (array) $atts );
		$transient_name = 'wpcm_' . $type . '_' . md5( (string) $names );

		return $transient_name;
	}

	/**
	 * @param string $key
	 */
	public static function update_plugin_transient_keys( $key ) {

		$transient_keys = get_option( 'wpcm_transient_keys' );
		if ( ! is_array( $transient_keys ) ) {
			$transient_keys = array();
		}

		if ( in_array( $key, $transient_keys, true ) ) {
			return;
		}

		$transient_keys[] = $key;

		update_option( 'wpcm_transient_keys', $transient_keys );
	}

	/**
	 * @return void
	 */
	public static function delete_plugin_transients() {

		$transient_keys = get_option( 'wpcm_transient_keys' );

		if ( ! empty( $transient_keys ) ) {
			foreach ( (array) $transient_keys as $t ) {
				delete_transient( $t );
			}
			update_option( 'wpcm_transient_keys', array() );
		}
	}

	/**
	 * Clear transients ajax
	 */
	public static function wpcm_clear_transients() {
		$nonce = isset( $_POST['wpcm_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['wpcm_nonce'] ) ) : '';
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wpcm-nonce' ) || ! current_user_can( 'manage_wpclubmanager' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown
			wp_die( 'Permissions check failed' );
		}

		do_action( 'delete_plugin_transients' );

		wp_die();
	}
}

WPCM_Cache_Helper::init();

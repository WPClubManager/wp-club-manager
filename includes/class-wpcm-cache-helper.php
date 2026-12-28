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
	 * WPCM post types whose saves/trashes/deletes invalidate the cache.
	 *
	 * @var string[]
	 */
	private static $post_types = array(
		'wpcm_match',
		'wpcm_player',
		'wpcm_staff',
		'wpcm_club',
		'wpcm_table',
		'wpcm_roster',
	);

	/**
	 * WPCM taxonomy slugs whose term changes invalidate the cache.
	 *
	 * @var string[]
	 */
	private static $taxonomies = array(
		'wpcm_comp',
		'wpcm_season',
		'wpcm_position',
		'wpcm_team',
		'wpcm_venue',
		'wpcm_jobs',
	);

	/**
	 * Hook in methods.
	 */
	public static function init() {
		// AJAX clear button.
		add_action( 'wp_ajax_wpcm_clear_transients', array( __CLASS__, 'wpcm_clear_transients' ) );

		// Keep delete_plugin_transients action: bumps version (used by AJAX, meta-boxes,
		// and any extension that fires the action directly).
		add_action( 'delete_plugin_transients', array( __CLASS__, 'delete_plugin_transients' ) );

		// update_plugin_transient_keys is now a no-op — versioning replaces key tracking.
		// Keep the hook so code that fires it does not throw PHP warnings.
		add_action( 'update_plugin_transient_keys', array( __CLASS__, 'update_plugin_transient_keys' ) );

		// Bump on save for every WPCM post type.
		foreach ( self::$post_types as $post_type ) {
			add_action( "save_post_{$post_type}", array( __CLASS__, 'bump_cache_version' ) );
		}

		// Bump on trash / untrash / force-delete.
		// Use deleted_post (fires after removal) so the cache is not regenerated
		// with the about-to-be-deleted post still visible to concurrent requests.
		add_action( 'trashed_post', array( __CLASS__, 'maybe_bump_on_post_change' ) );
		add_action( 'untrashed_post', array( __CLASS__, 'maybe_bump_on_post_change' ) );
		add_action( 'deleted_post', array( __CLASS__, 'maybe_bump_on_post_deleted' ), 10, 2 );

		// Bump when WPCM taxonomy terms are created, edited, or deleted.
		foreach ( self::$taxonomies as $taxonomy ) {
			add_action( "created_{$taxonomy}", array( __CLASS__, 'bump_cache_version' ) );
			add_action( "edited_{$taxonomy}", array( __CLASS__, 'bump_cache_version' ) );
			add_action( "delete_{$taxonomy}", array( __CLASS__, 'bump_cache_version' ) );
		}

		// Bump when WPCM settings are saved.
		add_action( 'wpclubmanager_settings_saved', array( __CLASS__, 'bump_cache_version' ) );

		// Bump when the plugin is updated or reactivated, as what cached output counts may have changed.
		add_action( 'wpclubmanager_installed', array( __CLASS__, 'bump_cache_version' ) );

		// Bump when any importer finishes.
		add_action( 'import_end', array( __CLASS__, 'bump_cache_version' ) );

		// Bump when drag-and-drop taxonomy ordering changes position labels.
		add_action( 'wpcm_taxonomy_order_updated', array( __CLASS__, 'bump_cache_version' ) );

		// Version widget cache keys so term/settings saves also invalidate widgets.
		add_filter( 'wpclubmanager_cached_widget_id', array( __CLASS__, 'version_widget_cache_key' ) );
	}

	/**
	 * Returns the current cache version number.
	 *
	 * @return int
	 */
	public static function get_cache_version() {
		return (int) get_option( 'wpcm_cache_version', 1 );
	}

	/**
	 * Increments the cache version, invalidating all existing transient keys.
	 *
	 * The object cache is cleared before reading so that two concurrent bumps
	 * do not silently read the same cached value and write the same successor.
	 *
	 * @return void
	 */
	public static function bump_cache_version() {
		// Bust the per-request object cache to reduce the race window.
		wp_cache_delete( 'wpcm_cache_version', 'options' );
		update_option( 'wpcm_cache_version', self::get_cache_version() + 1 );
	}

	/**
	 * Bumps the cache version if the trashed / untrashed post belongs to a
	 * WPCM post type. The post still exists at this point, so get_post_type()
	 * is reliable.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function maybe_bump_on_post_change( $post_id ) {
		if ( in_array( get_post_type( $post_id ), self::$post_types, true ) ) {
			self::bump_cache_version();
		}
	}

	/**
	 * Bumps the cache version after a post is fully deleted, using the
	 * WP_Post object passed by deleted_post (WP 5.5+) so the type can be
	 * checked even though the row is already gone from the database.
	 *
	 * Before WP 5.5 the hook passes only the ID, and the post is already gone,
	 * so the cache is bumped for any deletion: a cheap, safe over-invalidation.
	 *
	 * @param int          $post_id Post ID.
	 * @param WP_Post|null $post    Post object (passed from WP 5.5).
	 */
	public static function maybe_bump_on_post_deleted( $post_id, $post = null ) {
		if ( ! $post instanceof WP_Post || in_array( $post->post_type, self::$post_types, true ) ) {
			self::bump_cache_version();
		}
	}

	/**
	 * Appends the current cache version to a widget cache key so that any
	 * version bump — including term edits and settings saves — also
	 * invalidates widget output stored in the persistent object cache.
	 *
	 * @param string $widget_id Base widget ID.
	 * @return string Versioned widget cache key.
	 */
	public static function version_widget_cache_key( $widget_id ) {
		return $widget_id . '_v' . self::get_cache_version();
	}

	/**
	 * Builds a transient name that embeds the current cache version so that
	 * bumping the version automatically orphans all previous entries.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @param string       $type Cache namespace (e.g. 'match_list').
	 *
	 * @return string
	 */
	public static function create_plugin_transient_name( $atts, $type = 'players' ) {

		// Hash keys as well as values so [x limit="5"] and [x comp="5"] get
		// separate entries. Before WordPress 6.5 a shortcode without
		// attributes passes '' rather than an array.
		$names          = wp_json_encode( (array) $atts );
		$version        = self::get_cache_version();
		$transient_name = 'wpcm_' . $type . '_' . $version . '_' . md5( (string) $names );

		return $transient_name;
	}

	/**
	 * No-op — retained for backwards compatibility with any code that fires
	 * do_action( 'update_plugin_transient_keys', $key ).
	 * Cache versioning makes per-key tracking unnecessary.
	 *
	 * @deprecated Use cache versioning instead.
	 * @param string $key Unused.
	 */
	public static function update_plugin_transient_keys( $key ) {
		// Intentional no-op.
	}

	/**
	 * Invalidates all shortcode and widget caches by bumping the version.
	 *
	 * Retained as a named method so it can be called directly and so the
	 * delete_plugin_transients action hook remains meaningful.
	 *
	 * @return void
	 */
	public static function delete_plugin_transients() {
		self::bump_cache_version();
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

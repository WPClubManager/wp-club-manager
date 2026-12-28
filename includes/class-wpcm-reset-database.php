<?php
/**
 * Reset database to start again, use with caution
 *
 * @class       WPCM_Reset_Database
 * @version     2.2.12
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * WPCM_Reset_Database
 */
class WPCM_Reset_Database {

	/**
	 * Reset the database for WP Club Manager data
	 *
	 * @param bool $keep_staff_caps_flag Whether to keep the record that the Staff role was cleaned up,
	 *                                   for callers that keep the roles. It is never deleted, rather
	 *                                   than restored at the end, so an interrupted reset keeps it too.
	 *
	 * @return void
	 */
	public function reset( $keep_staff_caps_flag = false ) {
		global $wpdb;

		// No option has an empty name, so an empty string keeps nothing.
		$keep_option = $keep_staff_caps_flag ? 'wpcm_staff_caps_narrowed' : '';

		$post_types = "'wpcm_player', 'wpcm_staff', 'wpcm_club', 'wpcm_match', 'wpcm_sponsor', 'wpcm_roster', 'wpcm_table'";

		// Delete options. Escape "_" so it is matched literally, not as a LIKE wildcard.
		$option_names = array();
		foreach ( array( 'wpcm_', 'wpclubmanager_', '_wpcm_' ) as $prefix ) {
			$like         = $wpdb->esc_like( $prefix ) . '%';
			$option_names = array_merge( $option_names, (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s AND option_name <> %s", $like, $keep_option ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->options WHERE option_name LIKE %s AND option_name <> %s", $like, $keep_option ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		}

		$this->delete_terms( 'wpcm_comp' );
		$this->delete_terms( 'wpcm_jobs' );
		$this->delete_terms( 'wpcm_position' );
		$this->delete_terms( 'wpcm_season' );
		$this->delete_terms( 'wpcm_team' );
		$this->delete_terms( 'wpcm_venue' );

		$post_ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ( $post_types );" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$wpdb->query( "DELETE meta FROM {$wpdb->postmeta} meta INNER JOIN {$wpdb->posts} posts ON posts.ID = meta.post_id WHERE posts.post_type IN ( 'wpcm_player', 'wpcm_staff', 'wpcm_club', 'wpcm_match', 'wpcm_sponsor', 'wpcm_roster', 'wpcm_table' );" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( "DELETE rel FROM {$wpdb->term_relationships} rel INNER JOIN {$wpdb->posts} posts ON posts.ID = rel.object_id WHERE posts.post_type IN ( 'wpcm_player', 'wpcm_staff', 'wpcm_club', 'wpcm_match', 'wpcm_sponsor', 'wpcm_roster', 'wpcm_table' );" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_type IN ( 'wpcm_player', 'wpcm_staff', 'wpcm_club', 'wpcm_match', 'wpcm_sponsor', 'wpcm_roster', 'wpcm_table' );" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		delete_option( 'wpclubmanager_installed' );

		// The rows above were removed behind the object cache's back, so clear what it holds.
		foreach ( $option_names as $option_name ) {
			wp_cache_delete( $option_name, 'options' );
		}
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		foreach ( (array) $post_ids as $post_id ) {
			clean_post_cache( (int) $post_id );
		}
	}

	/**
	 * Delete every term in a taxonomy, with its term meta and legacy "taxonomy_term_{id}" option.
	 *
	 * During uninstall the plugin is not loaded, so its taxonomies are not registered and
	 * get_terms() would return WP_Error. Register a bare taxonomy for the duration so the
	 * terms can still be found and deleted through the API.
	 *
	 * @param string $taxonomy
	 *
	 * @return void
	 */
	protected function delete_terms( $taxonomy ) {
		$registered_here = false;
		if ( ! taxonomy_exists( $taxonomy ) ) {
			register_taxonomy( $taxonomy, array() );
			$registered_here = true;
		}

		$terms = get_terms( array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
		) );

		if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				if ( $term && $term->term_id ) {
					delete_option( 'taxonomy_term_' . $term->term_id );
					wp_delete_term( $term->term_id, $taxonomy );
				}
			}
		}

		if ( $registered_here ) {
			unregister_taxonomy( $taxonomy );
		}
	}
}

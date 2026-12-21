<?php
/**
 * Club Details
 *
 * Displays the club details box.
 *
 * @author      ClubPress
 * @category    Admin
 * @package     WPClubManager/Admin/Meta Boxes
 * @version     2.1.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * WPCM_Meta_Box_Club_Details
 */
class WPCM_Meta_Box_Club_Details {

	/**
	 * Output the metabox
	 *
	 * @param WP_Post $post
	 */
	public static function output( $post ) {

		wp_nonce_field( 'wpclubmanager_save_data', 'wpclubmanager_meta_nonce' );

		$defaults = get_club_details( $post );

		wpclubmanager_wp_text_input( array(
			'id'          => '_wpcm_club_abbr',
			'label'       => __( 'Abbreviation', 'wp-club-manager' ),
			'class'       => 'measure-text',
			'maxlength'   => '4',
			'placeholder' => get_club_abbreviation( $post->ID ),
		) );

		wpclubmanager_wp_text_input( array(
			'id'          => '_wpcm_club_formed',
			'label'       => __( 'Formed', 'wp-club-manager' ),
			'class'       => 'measure-text',
			'maxlength'   => '4',
			'placeholder' => $defaults['formed'],
		) );

		wpclubmanager_wp_color_input( array(
			'id'          => '_wpcm_club_primary_color',
			'label'       => __( 'Primary Color', 'wp-club-manager' ),
			'placeholder' => $defaults['primary_color'],
		) );

		wpclubmanager_wp_color_input( array(
			'id'          => '_wpcm_club_secondary_color',
			'label'       => __( 'Secondary Color', 'wp-club-manager' ),
			'placeholder' => $defaults['secondary_color'],
		) );

		wpclubmanager_wp_text_input( array(
			'id'          => '_wpcm_club_website',
			'label'       => __( 'Website', 'wp-club-manager' ),
			'class'       => 'regular-text',
			'type'        => 'url',
			'placeholder' => $defaults['website'],
		) );

		wpclubmanager_wp_textarea_input( array(
			'id'          => '_wpcm_club_honours',
			'label'       => __( 'Honours', 'wp-club-manager' ),
			'class'       => 'regular-text',
			'placeholder' => $defaults['honours'],
		) );

		do_action( 'wpclubmanager_admin_club_details', $post->ID );
	}

	/**
	 * Save meta box data
	 *
	 * @param int     $post_id
	 * @param WP_Post $post
	 */
	public static function save( $post_id, $post ) {
		if ( ! check_admin_referer( 'wpclubmanager_save_data', 'wpclubmanager_meta_nonce' ) ) {
			return;
		}
		$fields = array(
			'_wpcm_club_abbr',
			'_wpcm_club_formed',
			'_wpcm_club_primary_color',
			'_wpcm_club_secondary_color',
			'_wpcm_club_website',
		);

		// Save every field on the form, including emptied ones.
		foreach ( $fields as $key ) {
			if ( isset( $_POST[ $key ] ) ) {
				update_post_meta( $post_id, $key, sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) );
			}
		}

		// Honours is a textarea shown with nl2br(), so keep its line breaks.
		if ( isset( $_POST['_wpcm_club_honours'] ) ) {
			update_post_meta( $post_id, '_wpcm_club_honours', sanitize_textarea_field( wp_unslash( $_POST['_wpcm_club_honours'] ) ) );
		}

		do_action( 'delete_plugin_transients' );
	}
}

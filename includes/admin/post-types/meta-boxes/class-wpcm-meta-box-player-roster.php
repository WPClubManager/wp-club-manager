<?php
/**
 * Add Player to Roster
 *
 * Displays the add player to roster box.
 *
 * @author      ClubPress
 * @category    Admin
 * @package     WPClubManager/Admin/Meta Boxes
 * @version     2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * WPCM_Meta_Box_Player_Roster
 */
class WPCM_Meta_Box_Player_Roster {

	/**
	 * Output the metabox
	 *
	 * @param WP_Post $post
	 */
	public static function output( $post ) {

		wp_nonce_field( 'wpclubmanager_save_data', 'wpclubmanager_meta_nonce' ); ?>

		<p>
			<?php
			wpcm_dropdown_posts(array(
				'name'             => 'add_to_roster',
				'id'               => 'add_to_roster',
				'post_type'        => 'wpcm_roster',
				'limit'            => -1,
				'show_option_none' => __( 'None', 'wp-club-manager' ),
				'class'            => 'chosen_select',
				'order'            => 'DESC',
				'orderby'          => 'date',
				'echo'             => false,
			));
			?>
		</p>

		<?php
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

		$player_id = isset( $_POST['add_to_roster'] ) ? absint( wp_unslash( $_POST['add_to_roster'] ) ) : 0;
		if ( $player_id ) {

			// Stored IDs may be strings, and an empty roster unserializes to array( '' ).
			$players = array_filter( (array) maybe_unserialize( get_post_meta( $player_id, '_wpcm_roster_players', true ) ) );

			if ( ! in_array( (int) $post_id, array_map( 'intval', $players ), true ) ) {
				array_push( $players, intval( $post_id ) );
				update_post_meta( $player_id, '_wpcm_roster_players', maybe_serialize( array_values( $players ) ) );

				$seasons = wp_get_post_terms( $player_id, 'wpcm_season', array( 'fields' => 'ids' ) );
				if ( ! empty( $seasons ) && is_array( $seasons ) ) {
					wp_set_post_terms( $post_id, array( $seasons[0] ), 'wpcm_season', true );
				}

				$teams = wp_get_post_terms( $player_id, 'wpcm_team', array( 'fields' => 'ids' ) );
				if ( ! empty( $teams ) && is_array( $teams ) ) {
					wp_set_post_terms( $post_id, array( $teams[0] ), 'wpcm_team', true );
				}
			}
		}
	}
}

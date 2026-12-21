<?php
/**
 * Roster Details
 *
 * Displays the league table details box.
 *
 * @author      ClubPress
 * @category    Admin
 * @package     WPClubManager/Admin/Meta Boxes
 * @version     2.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * WPCM_Meta_Box_Roster_Details
 */
class WPCM_Meta_Box_Roster_Details {

	/**
	 * Output the metabox
	 *
	 * @param WP_Post $post
	 */
	public static function output( $post ) {

		wp_nonce_field( 'wpclubmanager_save_data', 'wpclubmanager_meta_nonce' );

		$seasons = get_the_terms( $post->ID, 'wpcm_season' );
		if ( is_array( $seasons ) ) {
			$season = $seasons[0]->term_id;
		} else {
			$season = -1;
		}

		$teams = get_the_terms( $post->ID, 'wpcm_team' );
		if ( is_array( $teams ) ) {
			$team = $teams[0]->term_id;
		} else {
			$team = -1;
		}?>

		<p>
			<label><?php esc_html_e( 'Season', 'wp-club-manager' ); ?></label>
			<?php
			wp_dropdown_categories(array(
				'taxonomy'     => 'wpcm_season',
				'hide_empty'   => false,
				'meta_key'     => 'tax_position',
				'meta_compare' => 'NUMERIC',
				'orderby'      => 'meta_value_num',
				'selected'     => $season,
				'name'         => 'wpcm_roster_season',
				'class'        => 'chosen_select',
			));
			?>
		</p>
		<p>
			<label><?php esc_html_e( 'Team', 'wp-club-manager' ); ?></label>
			<?php
			wp_dropdown_categories(array(
				'taxonomy'     => 'wpcm_team',
				'hide_empty'   => false,
				'meta_key'     => 'tax_position',
				'meta_compare' => 'NUMERIC',
				'orderby'      => 'meta_value_num',
				'selected'     => $team,
				'name'         => 'wpcm_roster_team',
				'class'        => 'chosen_select',
			));
			?>
		</p>
		<p>
			<label><?php esc_html_e( 'Import Players', 'wp-club-manager' ); ?></label>
			<?php
			wpcm_dropdown_posts(array(
				'name'             => 'roster_players_import',
				'id'               => 'roster_players_import',
				'post_type'        => 'wpcm_roster',
				'limit'            => -1,
				'show_option_none' => __( 'None', 'wp-club-manager' ),
				'class'            => 'chosen_select',
				'echo'             => false,
			));
			?>
		</p>
		<p>
			<label><?php esc_html_e( 'Import Staff', 'wp-club-manager' ); ?></label>
			<?php
			wpcm_dropdown_posts(array(
				'name'             => 'roster_staff_import',
				'id'               => 'roster_staff_import',
				'post_type'        => 'wpcm_roster',
				'limit'            => -1,
				'show_option_none' => __( 'None', 'wp-club-manager' ),
				'class'            => 'chosen_select',
				'echo'             => false,
			));
			?>
		</p>

		<?php
		do_action( 'wpclubmanager_admin_roster_details', $post->ID );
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

		$season_id = isset( $_POST['wpcm_roster_season'] ) ? absint( wp_unslash( $_POST['wpcm_roster_season'] ) ) : 0;
		if ( $season_id > 0 ) {
			wp_set_post_terms( $post_id, array( $season_id ), 'wpcm_season' );
		}

		$team_id = isset( $_POST['wpcm_roster_team'] ) ? absint( wp_unslash( $_POST['wpcm_roster_team'] ) ) : 0;
		if ( $team_id > 0 ) {
			wp_set_post_terms( $post_id, array( $team_id ), 'wpcm_team' );
		}

		// The import dropdowns are always posted, empty for "None".
		$player_team_import_id = isset( $_POST['roster_players_import'] ) ? absint( wp_unslash( $_POST['roster_players_import'] ) ) : 0;
		if ( $player_team_import_id ) {
			self::import( $post_id, $player_team_import_id, '_wpcm_roster_players' );
		}

		$staff_team_import_id = isset( $_POST['roster_staff_import'] ) ? absint( wp_unslash( $_POST['roster_staff_import'] ) ) : 0;
		if ( $staff_team_import_id ) {
			self::import( $post_id, $staff_team_import_id, '_wpcm_roster_staff' );
		}

		do_action( 'delete_plugin_transients' );
	}

	/**
	 * Copy the players or staff of another roster into this one, and give them
	 * this roster's season and team.
	 *
	 * @param int    $post_id   Roster being saved.
	 * @param int    $source_id Roster to copy from.
	 * @param string $meta_key  '_wpcm_roster_players' or '_wpcm_roster_staff'.
	 */
	protected static function import( $post_id, $source_id, $meta_key ) {
		$ids = array_values( array_filter( (array) maybe_unserialize( get_post_meta( $source_id, $meta_key, true ) ) ) );

		update_post_meta( $post_id, $meta_key, maybe_serialize( $ids ) );

		$seasons = wp_get_post_terms( $post_id, 'wpcm_season', array( 'fields' => 'ids' ) );
		$teams   = wp_get_post_terms( $post_id, 'wpcm_team', array( 'fields' => 'ids' ) );
		foreach ( $ids as $id ) {
			if ( ! empty( $seasons ) && is_array( $seasons ) ) {
				wp_set_post_terms( $id, array( $seasons[0] ), 'wpcm_season', true );
			}
			if ( ! empty( $teams ) && is_array( $teams ) ) {
				wp_set_post_terms( $id, array( $teams[0] ), 'wpcm_team', true );
			}
		}
	}
}

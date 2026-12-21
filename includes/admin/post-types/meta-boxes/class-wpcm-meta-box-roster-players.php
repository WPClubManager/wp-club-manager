<?php
/**
 * Roster Create
 *
 * Add players to roster.
 *
 * @author      ClubPress
 * @category    Admin
 * @package     WPClubManager/Admin/Meta Boxes
 * @version     2.1.5
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * WPCM_Meta_Box_Roster_Players
 */
class WPCM_Meta_Box_Roster_Players {

	/**
	 * Output the metabox
	 *
	 * @param WP_Post $post
	 */
	public static function output( $post ) {

		wp_nonce_field( 'wpclubmanager_save_data', 'wpclubmanager_meta_nonce' );

		$seasons = get_the_terms( $post->ID, 'wpcm_season' );
		$season  = ( is_array( $seasons ) && $seasons ) ? $seasons[0]->term_id : 0;
		$teams   = get_the_terms( $post->ID, 'wpcm_team' );
		$team    = ( is_array( $teams ) && $teams ) ? $teams[0]->term_id : 0;
		$players     = maybe_unserialize( get_post_meta( $post->ID, '_wpcm_roster_players', true ) );
		$meta_exists = metadata_exists( 'post', $post->ID, '_wpcm_roster_players' );

		if ( ! $meta_exists ) {
			// Roster was never saved: pre-populate from the team/season as a convenience.
			$args = array(
				'post_type'      => 'wpcm_player',
				'posts_per_page' => -1,
				'tax_query'      => array(),
			);
			if ( $season ) {
				$args['tax_query'][] = array(
					'taxonomy' => 'wpcm_season',
					'field'    => 'term_id',
					'terms'    => $season,
				);
			}

			if ( $team ) {
				$args['tax_query'][] = array(
					'taxonomy' => 'wpcm_team',
					'field'    => 'term_id',
					'terms'    => $team,
				);
			}

			$players = get_posts( $args );

		} elseif ( ! empty( $players ) ) {
			// Roster has been saved with players: load their post objects.
			$args    = array(
				'post_type'      => 'wpcm_player',
				'posts_per_page' => -1,
				'post__in'       => $players,
			);
			$players = get_posts( $args );
		} else {
			// Roster was explicitly cleared: show nothing, do not repopulate.
			$players = array();
		}
		?>

		<input type="hidden" name="wpcm_roster_players_submitted" value="1" />

		<div id="wpcm-player-roster-stats">
			<table>
				<?php
				if ( null !== $players ) {
					?>
					<thead>
						<tr>
							<th></th>
							<th><?php esc_html_e( 'Name', 'wp-club-manager' ); ?></th>
							<th></th>
						</tr>
					</thead>
					<?php
				}
				?>
				<tbody>

				<?php
				foreach ( $players as $player ) {
					?>

					<tr data-club="<?php echo esc_attr( $player->ID ); ?>">

						<td>
							<input type="checkbox" name="record">
						</td>
						<td class="club">
							<input type="hidden" name="wpcm_roster_players[]" value="<?php echo esc_html( $player->ID ); ?>" />
							<?php echo esc_html( $player->post_title ); ?>
						</td>
						<td class="roster-actions">
							<a class="" href="<?php echo esc_url( get_edit_post_link( $player->ID ) ); ?>"><?php esc_html_e( 'Edit', 'wp-club-manager' ); ?></a>
						</td>

					</tr>
				<?php } ?>

				</tbody>
			</table>
		</div>

		<div class="wpcm-table-stats-footer clearfix">

			<div class="add-club">
				<?php
				wpcm_dropdown_posts(array(
					'class'            => 'player-id',
					'name'             => 'roster_players',
					'post_type'        => 'wpcm_player',
					'limit'            => -1,
					'show_option_none' => __( 'Choose players', 'wp-club-manager' ),
					'multiple'         => true,
				));
				?>

				<input type="button" class="button-secondary wpcm-player-roster-add-row" value="<?php esc_html_e( 'Add player', 'wp-club-manager' ); ?>">
			</div>

			<a class="wpcm-player-roster-delete-row <?php echo ( ! empty( $players ) ? '' : 'hidden-button' ); ?>"><?php esc_html_e( 'Remove selected', 'wp-club-manager' ); ?></a>

		</div>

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

		// The players box is only on published rosters. Without it, keep the saved list.
		if ( ! isset( $_POST['wpcm_roster_players_submitted'] ) ) {
			return;
		}

		// Removing every player posts no list at all, which means an empty roster.
		$players = isset( $_POST['wpcm_roster_players'] ) && is_array( $_POST['wpcm_roster_players'] ) ? array_map( 'absint', wp_unslash( $_POST['wpcm_roster_players'] ) ) : array();

		// Players imported from another roster in the details box are added to the list on screen.
		$import_id = isset( $_POST['roster_players_import'] ) ? absint( wp_unslash( $_POST['roster_players_import'] ) ) : 0;
		if ( $import_id ) {
			$players = array_merge( $players, array_map( 'absint', (array) maybe_unserialize( get_post_meta( $import_id, '_wpcm_roster_players', true ) ) ) );
		}

		$players = array_map( 'strval', array_values( array_unique( array_filter( $players ) ) ) );

		$teams   = wp_get_post_terms( $post_id, 'wpcm_team', array( 'fields' => 'ids' ) );
		$seasons = wp_get_post_terms( $post_id, 'wpcm_season', array( 'fields' => 'ids' ) );
		foreach ( $players as $player ) {
			if ( ! empty( $teams ) && is_array( $teams ) ) {
				wp_set_post_terms( $player, array( $teams[0] ), 'wpcm_team', true );
			}
			if ( ! empty( $seasons ) && is_array( $seasons ) ) {
				wp_set_post_terms( $player, array( $seasons[0] ), 'wpcm_season', true );
			}
		}

		update_post_meta( $post_id, '_wpcm_roster_players', maybe_serialize( $players ) );

		do_action( 'delete_plugin_transients' );
	}
}

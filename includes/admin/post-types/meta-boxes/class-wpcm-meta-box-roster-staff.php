<?php
/**
 * Staff Roster
 *
 * Add staff to roster.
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
 * WPCM_Meta_Box_Roster_Staff
 */
class WPCM_Meta_Box_Roster_Staff {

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
		$staff       = maybe_unserialize( get_post_meta( $post->ID, '_wpcm_roster_staff', true ) );
		$meta_exists = metadata_exists( 'post', $post->ID, '_wpcm_roster_staff' );

		if ( ! $meta_exists ) {
			// Roster was never saved: pre-populate from the team/season as a convenience.
			$args = array(
				'post_type'      => 'wpcm_staff',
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

			$staff = get_posts( $args );

		} elseif ( ! empty( $staff ) ) {
			// Roster has been saved with staff: load their post objects.
			$args = array(
				'post_type'      => 'wpcm_staff',
				'numberposts'    => -1,
				'posts_per_page' => -1,
				'post__in'       => $staff,
			);

			$staff = get_posts( $args );
		} else {
			// Roster was explicitly cleared: show nothing, do not repopulate.
			$staff = array();
		} ?>

		<input type="hidden" name="wpcm_roster_staff_submitted" value="1" />

		<div id="wpcm-staff-roster-stats">
			<table>
				<?php
				if ( null !== $staff ) {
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
				foreach ( $staff as $employee ) {
					?>

					<tr data-club="<?php echo esc_attr( $employee->ID ); ?>">

						<td>
							<input type="checkbox" name="record">
						</td>
						<td class="club">
							<input type="hidden" name="wpcm_roster_staff[]" value="<?php echo esc_attr( $employee->ID ); ?>" />
							<?php echo esc_html( $employee->post_title ); ?>
						</td>
						<td class="roster-actions">
							<a class="" href="<?php echo esc_url( get_edit_post_link( $employee->ID ) ); ?>"><?php esc_html_e( 'Edit', 'wp-club-manager' ); ?></a>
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
					'class'            => 'staff-id',
					'name'             => 'roster_staff',
					'post_type'        => 'wpcm_staff',
					'limit'            => -1,
					'show_option_none' => __( 'Choose staff', 'wp-club-manager' ),
					'multiple'         => true,
				));
				?>

				<input type="button" class="button-secondary wpcm-staff-roster-add-row" value="<?php esc_html_e( 'Add staff', 'wp-club-manager' ); ?>">
			</div>
			<a class="wpcm-staff-roster-delete-row <?php echo ( ! empty( $staff ) ? '' : 'hidden-button' ); ?>"><?php esc_html_e( 'Remove selected', 'wp-club-manager' ); ?></a>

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

		// The staff box is only on published rosters. Without it, keep the saved list.
		if ( ! isset( $_POST['wpcm_roster_staff_submitted'] ) ) {
			return;
		}

		// Removing every member posts no list at all, which means an empty roster.
		$staff = isset( $_POST['wpcm_roster_staff'] ) && is_array( $_POST['wpcm_roster_staff'] ) ? array_map( 'absint', wp_unslash( $_POST['wpcm_roster_staff'] ) ) : array();

		// Staff imported from another roster in the details box are added to the list on screen.
		$import_id = isset( $_POST['roster_staff_import'] ) ? absint( wp_unslash( $_POST['roster_staff_import'] ) ) : 0;
		if ( $import_id ) {
			$staff = array_merge( $staff, array_map( 'absint', (array) maybe_unserialize( get_post_meta( $import_id, '_wpcm_roster_staff', true ) ) ) );
		}

		$staff = array_values( array_unique( array_filter( $staff ) ) );

		$teams   = wp_get_post_terms( $post_id, 'wpcm_team', array( 'fields' => 'ids' ) );
		$seasons = wp_get_post_terms( $post_id, 'wpcm_season', array( 'fields' => 'ids' ) );
		foreach ( $staff as $employee ) {
			if ( ! empty( $teams ) && is_array( $teams ) ) {
				wp_set_post_terms( $employee, array( $teams[0] ), 'wpcm_team', true );
			}
			if ( ! empty( $seasons ) && is_array( $seasons ) ) {
				wp_set_post_terms( $employee, array( $seasons[0] ), 'wpcm_season', true );
			}
		}

		update_post_meta( $post_id, '_wpcm_roster_staff', maybe_serialize( $staff ) );

		do_action( 'delete_plugin_transients' );
	}
}

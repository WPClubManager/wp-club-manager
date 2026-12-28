<?php
/**
 * Sponsor Url
 *
 * Displays the sponsor url box.
 *
 * @author      ClubPress
 * @category    Admin
 * @package     WPClubManager/Admin/Meta Boxes
 * @version     1.4.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * WPCM_Meta_Box_Sponsor_Url
 */
class WPCM_Meta_Box_Sponsor_Url {

	/**
	 * Output the metabox
	 *
	 * @param WP_Post $post
	 */
	public static function output( $post ) {

		wp_nonce_field( 'wpclubmanager_save_data', 'wpclubmanager_meta_nonce' );

		$link_new_window = get_post_meta( $post->ID, 'wpcm_link_nw', true );

		do_action( 'wpclubmanager_before_admin_sponsors_meta', $post->ID );

		wpclubmanager_wp_text_input( array(
			'id'    => 'wpcm_link_url',
			'label' => __( 'Link URL', 'wp-club-manager' ),
			'class' => 'regular-text',
		) ); ?>

		<p class="wpcm_link_nw_field">
			<label for="wpcm_link_nw"><?php esc_html_e( 'Open link in new window?', 'wp-club-manager' ); ?></label>
			<input type="checkbox" name="wpcm_link_nw" id="wpcm_link_nw" value="1" <?php checked( true, $link_new_window ); ?> />
		</p>

		<?php
		do_action( 'wpclubmanager_after_admin_sponsors_meta' );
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

		if ( isset( $_POST['wpcm_link_url'] ) ) {
			update_post_meta( $post_id, 'wpcm_link_url', sanitize_text_field( wp_unslash( $_POST['wpcm_link_url'] ) ) );

			// An unticked checkbox is not posted, so when the box was on the form a missing value means off.
			$link_nw = isset( $_POST['wpcm_link_nw'] ) ? sanitize_text_field( wp_unslash( $_POST['wpcm_link_nw'] ) ) : '';
			update_post_meta( $post_id, 'wpcm_link_nw', $link_nw );
		}

		do_action( 'wpclubmanager_after_admin_sponsors_save', $post_id );
	}
}

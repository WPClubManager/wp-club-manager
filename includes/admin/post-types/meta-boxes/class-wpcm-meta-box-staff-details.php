<?php
/**
 * Staff Details
 *
 * Displays the staff details box.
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
 * WPCM_Meta_Box_Staff_Details
 */
class WPCM_Meta_Box_Staff_Details {

	/**
	 * Output the metabox
	 *
	 * @param WP_Post $post
	 */
	public static function output( $post ) {

		wp_nonce_field( 'wpclubmanager_save_data', 'wpclubmanager_meta_nonce' );

		$jobs    = get_the_terms( $post->ID, 'wpcm_jobs' );
		$job_ids = array();
		if ( $jobs ) :
			foreach ( $jobs as $job ) :
				$job_ids[] = $job->term_id;
			endforeach;
		endif;

		$club = get_post_meta( $post->ID, '_wpcm_staff_club', true );
		$dob  = ( get_post_meta( $post->ID, 'wpcm_dob', true ) ) ? get_post_meta( $post->ID, 'wpcm_dob', true ) : '1990-01-01';

		wpclubmanager_wp_text_input( array(
			'id'    => '_wpcm_firstname',
			'label' => __( 'First Name', 'wp-club-manager' ),
			'class' => 'regular-text',
		) );

		wpclubmanager_wp_text_input( array(
			'id'    => '_wpcm_lastname',
			'label' => __( 'Last Name', 'wp-club-manager' ),
			'class' => 'regular-text',
		) ); ?>

		<?php
		if ( is_league_mode() ) {
			?>
			<p>
				<label><?php esc_html_e( 'Current Club', 'wp-club-manager' ); ?></label>
				<?php
				wpcm_dropdown_posts( array(
					'id'               => '_wpcm_staff_club',
					'name'             => '_wpcm_staff_club',
					'post_type'        => 'wpcm_club',
					'limit'            => -1,
					'show_option_none' => __( 'Choose club', 'wp-club-manager' ),
					'class'            => 'chosen_select',
					'selected'         => $club,
				));
				?>
			</p>
			<?php
		}

		?>
					<p>
				<label><?php esc_html_e( 'Job Title', 'wp-club-manager' ); ?></label>
				<?php
				// Hidden marker: lets save() detect when the form was submitted
				// with no jobs selected so it can clear the taxonomy.
				?>
				<input type="hidden" name="_wpcm_jobs_submitted" value="1">
				<?php
					$args = array(
						'taxonomy'    => 'wpcm_jobs',
						'name'        => 'tax_input[wpcm_jobs][]',
						'selected'    => $job_ids,
						'values'      => 'term_id',
						'placeholder' => __( 'Choose jobs', 'wp-club-manager' ),
						'class'       => '',
						'attribute'   => 'multiple',
						'chosen'      => true,
					);
					wpcm_dropdown_taxonomies( $args );
					?>
			</p>
		<?php

		wpclubmanager_wp_text_input( array(
			'id'    => '_wpcm_staff_email',
			'label' => __( 'Email Address', 'wp-club-manager' ),
			'class' => 'regular-text',
		) );

		wpclubmanager_wp_text_input( array(
			'id'    => '_wpcm_staff_phone',
			'label' => __( 'Contact Number', 'wp-club-manager' ),
			'class' => 'regular-text',
		) );

		wpclubmanager_wp_text_input( array(
			'id'                => 'wpcm_dob',
			'label'             => __( 'Date of Birth', 'wp-club-manager' ),
			'placeholder'       => _x( 'YYYY-MM-DD', 'placeholder', 'wp-club-manager' ),
			'description'       => '',
			'value'             => $dob,
			'class'             => 'birth-date-picker',
			'custom_attributes' => array( 'pattern' => '[0-9]{4}-(0[1-9]|1[012])-(0[1-9]|1[0-9]|2[0-9]|3[01])' ),
		) );

		wpclubmanager_wp_text_input( array(
			'id'    => '_wpcm_staff_hometown',
			'label' => __( 'Birthplace', 'wp-club-manager' ),
			'class' => 'regular-text',
		) );

		wpclubmanager_wp_country_select( array(
			'id'    => 'wpcm_natl',
			'label' => __( 'Nationality', 'wp-club-manager' ),
		) );

		do_action( 'wpclubmanager_admin_staff_details', $post->ID );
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
			'_wpcm_staff_club',
			'wpcm_dob',
			'_wpcm_firstname',
			'_wpcm_lastname',
			'_wpcm_staff_email',
			'_wpcm_staff_phone',
			'_wpcm_staff_hometown',
			'wpcm_natl',
		);

		// Save every field on the form, including emptied ones. Fields not on the
		// form (the club outside league mode) keep their value.
		foreach ( $fields as $key ) {
			if ( isset( $_POST[ $key ] ) ) {
				update_post_meta( $post_id, $key, sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) );
			}
		}

		// When the jobs form was submitted but nothing was selected, WordPress's
		// tax_input mechanism never receives the key (browser omits unselected
		// multiple-select values), so terms are left unchanged.  Detect that
		// case here and clear them explicitly.
		if ( isset( $_POST['_wpcm_jobs_submitted'] ) && ! isset( $_POST['tax_input']['wpcm_jobs'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified above.
			&& current_user_can( 'assign_wpcm_staff_terms' ) ) {
			wp_set_post_terms( $post_id, array(), 'wpcm_jobs' );
		}

		do_action( 'wpclubmanager_after_admin_staff_save', $post_id );

		do_action( 'delete_plugin_transients' );
	}
}

<?php
/**
 * Admin View: Quick Edit Match
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

?>

<fieldset class="inline-edit-col-left">

	<legend class="inline-edit-legend"><?php esc_html_e( 'Quick Edit', 'wp-club-manager' ); ?></legend>

	<div id="wpclubmanager-fields" class="inline-edit-col">

		<?php do_action( 'wpclubmanager_match_quick_edit_left_start' ); ?>

		<div class="match_fields">

			<?php if ( is_club_mode() ) : ?>
				<label class="alignleft">
					<span class="title"><?php esc_html_e( 'Team', 'wp-club-manager' ); ?></span>
					<span class="input-text-wrap">
						<select class="team" name="wpcm_team" id="post_team">
							<?php
							echo '<option value="">' . esc_html__( '— No Change —', 'wp-club-manager' ) . '</option>';
							foreach ( $teams as $key => $value ) {
								echo '<option value="' . esc_attr( $value->slug ) . '">' . esc_html( $value->name ) . '</option>';
							}
							?>
						</select>
					</span>
				</label>
				<br class="clear" />
			<?php endif; ?>

			<label class="alignleft">
				<span class="title"><?php esc_html_e( 'Competition', 'wp-club-manager' ); ?></span>
				<span class="input-text-wrap">
					<select class="team" name="wpcm_comp" id="post_comp">
						<?php
						echo '<option value="">' . esc_html__( '— No Change —', 'wp-club-manager' ) . '</option>';
						foreach ( $comps as $key => $value ) {
							echo '<option value="' . esc_attr( $value->slug ) . '">' . esc_html( $value->name ) . '</option>';
						}
						?>
					</select>
				</span>
			</label>

			<label class="alignleft friendly">
				<input type="checkbox" name="wpcm_friendly" value="1">
				<span class="checkbox-title"><?php esc_html_e( 'Friendly?', 'wp-club-manager' ); ?></span>
			</label>
			<br class="clear" />

			<label class="alignleft">
				<span class="title"><?php esc_html_e( 'Season', 'wp-club-manager' ); ?></span>
				<span class="input-text-wrap">
					<select class="team" name="wpcm_season" id="post_season">
						<?php
						echo '<option value="">' . esc_html__( '— No Change —', 'wp-club-manager' ) . '</option>';
						foreach ( $seasons as $key => $value ) {
							echo '<option value="' . esc_attr( $value->slug ) . '">' . esc_html( $value->name ) . '</option>';
						}
						?>
					</select>
				</span>
			</label>
			<br class="clear" />

			<label class="alignleft">
				<span class="title"><?php esc_html_e( 'Venue', 'wp-club-manager' ); ?></span>
				<span class="input-text-wrap">
					<select class="venue" name="wpcm_venue" id="post_venue">
						<?php
						echo '<option value="">' . esc_html__( '— No Change —', 'wp-club-manager' ) . '</option>';
						foreach ( $venues as $key => $value ) {
							echo '<option value="' . esc_attr( $value->slug ) . '">' . esc_html( $value->name ) . '</option>';
						}
						?>
					</select>
				</span>
			</label>
			<br class="clear" />

			<label class="alignleft">
				<span class="title"><?php esc_html_e( 'Referee', 'wp-club-manager' ); ?></span>
				<span class="input-text-wrap">
					<input type="text" name="wpcm_referee" class="text referee" value="">
				</span>
			</label>
			<br class="clear" />

			<label class="alignleft">
				<span class="title"><?php esc_html_e( 'Attendance', 'wp-club-manager' ); ?></span>
				<span class="input-text-wrap">
					<input type="text" name="wpcm_attendance" class="text attendance" value="">
				</span>
			</label>
			<br class="clear" />

		</div>

		<?php do_action( 'wpclubmanager_match_quick_edit_left_end' ); ?>

		<input type="hidden" name="wpclubmanager_quick_edit" value="1" />
		<input type="hidden" name="wpclubmanager_quick_edit_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wpclubmanager_quick_edit_nonce' ) ); ?>" />
	</div>
</fieldset>

<fieldset class="inline-edit-col-right">

	<div id="wpclubmanager-fields" class="inline-edit-col">

		<?php do_action( 'wpclubmanager_match_quick_edit_right_start' ); ?>

		<div class="result">

			<label class="alignleft played">
				<input type="checkbox" name="wpcm_played" value="1">
				<span class="checkbox-title"><?php esc_html_e( 'Played?', 'wp-club-manager' ); ?></span>
			</label>
			<br class="clear" />

			<table>
				<thead>
					<tr>
						<td>&nbsp;</td>
						<th><?php echo esc_html_x( 'Home', 'team', 'wp-club-manager' ); ?></th>
						<th><?php echo esc_html_x( 'Away', 'team', 'wp-club-manager' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<tr>
						<th><?php 'cricket' === get_option( 'wpcm_sport' ) ? esc_html_e( 'Runs (excluding extras)', 'wp-club-manager' ) : esc_html_e( 'Score', 'wp-club-manager' ); ?></th>
						<td><input type="text" name="wpcm_goals[total][home]" value="" size="3" /></td>
						<td><input type="text" name="wpcm_goals[total][away]" value="" size="3" /></td>
					</tr>
				</tbody>
			</table>

			<?php if ( 'cricket' === get_option( 'wpcm_sport' ) ) : ?>
				<?php // The score the form was filled with, so that saving can tell whether it was changed. ?>
				<input type="hidden" name="wpcm_filled_goals[home]" value="" />
				<input type="hidden" name="wpcm_filled_goals[away]" value="" />
				<?php // Set by the script, to tell a blank score from fields it didn't fill. ?>
				<input type="hidden" name="wpcm_filled_goals[filled]" value="" />
				<p class="description"><?php esc_html_e( 'Changing the runs clears the match outcome text.', 'wp-club-manager' ); ?></p>
			<?php endif; ?>

		</div>

		<?php do_action( 'wpclubmanager_match_quick_edit_right_end' ); ?>

		<input type="hidden" name="wpclubmanager_quick_edit" value="1" />
		<input type="hidden" name="wpclubmanager_quick_edit_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wpclubmanager_quick_edit_nonce' ) ); ?>" />
	</div>
</fieldset>

<?php
/**
 * Match Result
 *
 * Displays the match result box.
 *
 * @author        ClubPress
 * @category      Admin
 * @package       WPClubManager/Admin/Meta Boxes
 * @version       2.1.9
 */

// phpcs:disable Generic.WhiteSpace.ScopeIndent.Incorrect
// phpcs:disable PEAR.Functions.FunctionCallSignature.Indent
// phpcs:disable NormalizedArrays.Arrays.CommaAfterLast.MissingMultiLine
// phpcs:disable Squiz.PHP.EmbeddedPhp.ContentBeforeEnd
// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
// phpcs:disable WordPress.Arrays.ArrayIndentation.ItemNotAligned
// phpcs:disable WordPress.Arrays.ArrayIndentation.MultiLineArrayItemNotAligned
// phpcs:disable Squiz.PHP.EmbeddedPhp.ContentAfterOpen
// phpcs:disable WordPress.Arrays.ArrayIndentation.CloseBraceNotAligned
// phpcs:disable WordPress.WhiteSpace.ControlStructureSpacing.NoSpaceBeforeCloseParenthesis

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} // Exit if accessed directly

/**
 * WPCM_Meta_Box_Match_Result
 */
class WPCM_Meta_Box_Match_Result {

	/**
	 * Output the metabox
	 *
	 * @param WP_Post $post
	 */
	public static function output( $post ) {

		wp_nonce_field( 'wpclubmanager_save_data', 'wpclubmanager_meta_nonce' );

		$sport = get_option( 'wpcm_sport', '' );

		$played    = get_post_meta( $post->ID, 'wpcm_played', true );
		$postponed = get_post_meta( $post->ID, '_wpcm_postponed', true );
		$walkover  = get_post_meta( $post->ID, '_wpcm_walkover', true );

		if ( 'cricket' === $sport ) {
			$stored_runs = maybe_unserialize( get_post_meta( $post->ID, '_wpcm_match_runs', true ) );
			if ( ! is_array( $stored_runs ) ) {
				// Older imports only stored goals. Show those, or updating the match would save 0-0 runs.
				$stored_goals = (array) maybe_unserialize( get_post_meta( $post->ID, 'wpcm_goals', true ) );
				$stored_runs  = (array) wpcm_array_value( $stored_goals, 'total', array() );
			}
			$wpcm_match_runs      = array_merge( array(
				'home' => '0',
				'away' => '0'
			), $stored_runs );
			$wpcm_match_extras    = array_merge( array(
				'home' => '0',
				'away' => '0'
			), (array) maybe_unserialize( get_post_meta( $post->ID, '_wpcm_match_extras', true ) ) );
			$wpcm_match_wickets   = array_merge( array(
				'home' => '0',
				'away' => '0'
			), (array) maybe_unserialize( get_post_meta( $post->ID, '_wpcm_match_wickets', true ) ) );
			$wpcm_match_overs     = array_merge( array(
				'home' => '0',
				'away' => '0'
			), (array) maybe_unserialize( get_post_meta( $post->ID, '_wpcm_match_overs', true ) ) );
			$wpcm_cricket_outcome = get_post_meta( $post->ID, '_wpcm_cricket_outcome', true );
			if ( ! is_array( $wpcm_cricket_outcome ) ) {
				$wpcm_cricket_outcome = array( 0 => '', 1 => '', 2 => '' );
			}
		} else {
			$goals = array_merge( array(
				'total' => array(
					'home' => '0',
					'away' => '0'
				)
			), (array) maybe_unserialize( get_post_meta( $post->ID, 'wpcm_goals', true ) ) );
		}

		if ( ! in_array( $sport, array( 'volleyball', 'baseball' ), true ) ) {
			$overtime = get_post_meta( $post->ID, 'wpcm_overtime', true );
		}
		if ( in_array( $sport, array( 'hockey', 'handball' ), true ) ) {
			$shootout = get_post_meta( $post->ID, 'wpcm_shootout', true );
		}

		if ( 'soccer' === $sport ) {
			$shootout       = get_post_meta( $post->ID, 'wpcm_shootout', true );
			$shootout_score = array_merge( array(
				'home' => '0',
				'away' => '0'
			), (array) maybe_unserialize( get_post_meta( $post->ID, '_wpcm_shootout_score', true ) ) );
		}

		if ( 'rugby' === $sport ) {
			$bonus = array_merge( array(
				'home' => '0',
				'away' => '0'
			), (array) maybe_unserialize( get_post_meta( $post->ID, 'wpcm_bonus', true ) ) );
		}

		if ( 'gaelic' === $sport) {
			$gaa_goals  = array_merge( array(
				'home' => '0',
				'away' => '0'
			), (array) maybe_unserialize( get_post_meta( $post->ID, 'wpcm_gaa_goals', true ) ) );
			$gaa_points = array_merge( array(
				'home' => '0',
				'away' => '0'
			), (array) maybe_unserialize( get_post_meta( $post->ID, 'wpcm_gaa_points', true ) ) );
		} ?>

		<p>
			<label class="selectit">
				<input type="checkbox" name="wpcm_played" id="wpcm_played"
						value="1" <?php checked( true, $played ); ?> />
				<?php esc_html_e( 'Result', 'wp-club-manager' ); ?>
			</label>
		</p>
		<p>
			<label class="selectit">
				<input type="checkbox" name="_wpcm_postponed" id="_wpcm_postponed"
						value="1" <?php checked( true, $postponed ); ?> />
				<?php esc_html_e( 'Postponed', 'wp-club-manager' ); ?>
			</label>
		</p>

		<?php wpclubmanager_wp_select( array(
			'id'            => '_wpcm_walkover',
			'value'         => $walkover,
			'class'         => 'chosen_select',
			'label'         => '',
			'wrapper_class' => 'wpcm-postponed-result',
			'options'       => array(
				''         => __( 'To be rescheduled', 'wp-club-manager' ),
				'home_win' => __( 'Home win', 'wp-club-manager' ),
				'away_win' => __( 'Away win', 'wp-club-manager' )
			)
		) ); ?>

		<div id="results-table">

			<?php
			if ( get_option( 'wpcm_match_box_scores' ) === 'yes' ) { ?>

				<table class="box-scores-table">
					<thead>
					<tr>
						<td>&nbsp;</td>
						<th><?php echo esc_html_x( 'Home', 'team', 'wp-club-manager' ); ?></th>
						<th><?php echo esc_html_x( 'Away', 'team', 'wp-club-manager' ); ?></th>
					</tr>
					</thead>
					<tbody>

					<?php
					if ( 'volleyball' === $sport ) :

						$box_goals = array_merge( array(
							'q1' => array(
								'home' => '0',
								'away' => '0'
							)
						), array( 'q2' => array( 'home' => '0', 'away' => '0' ) ), array(
							'q3' => array(
								'home' => '0',
								'away' => '0'
							)
						), array( 'q4' => array( 'home' => '0', 'away' => '0' ) ), array(
							'q5' => array(
								'home' => '0',
								'away' => '0'
							)
						), (array) maybe_unserialize( get_post_meta( $post->ID, 'wpcm_goals', true ) ) ); ?>

						<tr>
							<th align="right"><?php esc_html_e( '1st Set', 'wp-club-manager' ); ?></th>
							<td><input type="text" name="wpcm_goals[q1][home]" id="wpcm_goals_q1_home"
										value="<?php echo (int) $box_goals['q1']['home']; ?>" size="3"/></td>
							<td><input type="text" name="wpcm_goals[q1][away]" id="wpcm_goals_q1_away"
										value="<?php echo (int) $box_goals['q1']['away']; ?>" size="3"/></td>
						</tr>
						<tr>
							<th align="right"><?php esc_html_e( '2nd Set', 'wp-club-manager' ); ?></th>
							<td><input type="text" name="wpcm_goals[q2][home]" id="wpcm_goals_q2_home"
										value="<?php echo (int) $box_goals['q2']['home']; ?>" size="3"/></td>
							<td><input type="text" name="wpcm_goals[q2][away]" id="wpcm_goals_q2_away"
										value="<?php echo (int) $box_goals['q2']['away']; ?>" size="3"/></td>
						</tr>
						<tr>
							<th align="right"><?php esc_html_e( '3rd Set', 'wp-club-manager' ); ?></th>
							<td><input type="text" name="wpcm_goals[q3][home]" id="wpcm_goals_q3_home"
										value="<?php echo (int) $box_goals['q3']['home']; ?>" size="3"/></td>
							<td><input type="text" name="wpcm_goals[q3][away]" id="wpcm_goals_q3_away"
										value="<?php echo (int) $box_goals['q3']['away']; ?>" size="3"/></td>
						</tr>
						<tr>
							<th align="right"><?php esc_html_e( '4th Set', 'wp-club-manager' ); ?></th>
							<td><input type="text" name="wpcm_goals[q4][home]" id="wpcm_goals_q4_home"
										value="<?php echo (int) $box_goals['q4']['home']; ?>" size="3"/></td>
							<td><input type="text" name="wpcm_goals[q4][away]" id="wpcm_goals_q4_away"
										value="<?php echo (int) $box_goals['q4']['away']; ?>" size="3"/></td>
						</tr>
						<tr class="wpcm-ss-admin-tr-last">
							<th align="right"><?php esc_html_e( '5th Set', 'wp-club-manager' ); ?></th>
							<td><input type="text" name="wpcm_goals[q5][home]" id="wpcm_goals_q5_home"
										value="<?php echo (int) $box_goals['q5']['home']; ?>" size="3"/></td>
							<td><input type="text" name="wpcm_goals[q5][away]" id="wpcm_goals_q5_away"
										value="<?php echo (int) $box_goals['q5']['away']; ?>" size="3"/></td>
						</tr>

					<?php
					elseif ( in_array( $sport, array( 'basketball', 'football', 'footy' ), true ) ) :

						$box_goals = array_merge( array(
							'q1' => array(
								'home' => '0',
								'away' => '0'
							)
						), array( 'q2' => array( 'home' => '0', 'away' => '0' ) ), array(
							'q3' => array(
								'home' => '0',
								'away' => '0'
							)
						), array(
							'q4' => array(
								'home' => '0',
								'away' => '0'
							)
						), (array) maybe_unserialize( get_post_meta( $post->ID, 'wpcm_goals', true ) ) ); ?>

						<tr>
							<th align="right"><?php esc_html_e( '1st Quarter', 'wp-club-manager' ); ?></th>
							<td><input type="text" name="wpcm_goals[q1][home]" id="wpcm_goals_q1_home"
										value="<?php echo (int) $box_goals['q1']['home']; ?>" size="3"/></td>
							<td><input type="text" name="wpcm_goals[q1][away]" id="wpcm_goals_q1_away"
										value="<?php echo (int) $box_goals['q1']['away']; ?>" size="3"/></td>
						</tr>
						<tr>
							<th align="right"><?php esc_html_e( '2nd Quarter', 'wp-club-manager' ); ?></th>
							<td><input type="text" name="wpcm_goals[q2][home]" id="wpcm_goals_q2_home"
										value="<?php echo (int) $box_goals['q2']['home']; ?>" size="3"/></td>
							<td><input type="text" name="wpcm_goals[q2][away]" id="wpcm_goals_q2_away"
										value="<?php echo (int) $box_goals['q2']['away']; ?>" size="3"/></td>
						</tr>
						<tr>
							<th align="right"><?php esc_html_e( '3rd Quarter', 'wp-club-manager' ); ?></th>
							<td><input type="text" name="wpcm_goals[q3][home]" id="wpcm_goals_q3_home"
										value="<?php echo (int) $box_goals['q3']['home']; ?>" size="3"/></td>
							<td><input type="text" name="wpcm_goals[q3][away]" id="wpcm_goals_q3_away"
										value="<?php echo (int) $box_goals['q3']['away']; ?>" size="3"/></td>
						</tr>
						<tr class="wpcm-ss-admin-tr-last">
							<th align="right"><?php esc_html_e( '4th Quarter', 'wp-club-manager' ); ?></th>
							<td><input type="text" name="wpcm_goals[q4][home]" id="wpcm_goals_q4_home"
										value="<?php echo (int) $box_goals['q4']['home']; ?>" size="3"/></td>
							<td><input type="text" name="wpcm_goals[q4][away]" id="wpcm_goals_q4_away"
										value="<?php echo (int) $box_goals['q4']['away']; ?>" size="3"/></td>
						</tr>

					<?php
					elseif ( in_array( $sport, array( 'hockey', 'floorball' ), true ) ) :

						$box_goals = array_merge( array(
							'q1' => array(
								'home' => '0',
								'away' => '0'
							),
						), array(
							'q2' => array(
								'home' => '0',
								'away' => '0',
							),
						), array(
							'q3' => array(
								'home' => '0',
								'away' => '0',
							),
						), (array) maybe_unserialize( get_post_meta( $post->ID, 'wpcm_goals', true ) ) );
						?>

						<tr>
							<th align="right"><?php esc_html_e( '1st Period', 'wp-club-manager' ); ?></th>
							<td><input type="text" name="wpcm_goals[q1][home]" id="wpcm_goals_q1_home"
										value="<?php echo (int) $box_goals['q1']['home']; ?>" size="3"/></td>
							<td><input type="text" name="wpcm_goals[q1][away]" id="wpcm_goals_q1_away"
										value="<?php echo (int) $box_goals['q1']['away']; ?>" size="3"/></td>
						</tr>
						<tr>
							<th align="right"><?php esc_html_e( '2nd Period', 'wp-club-manager' ); ?></th>
							<td><input type="text" name="wpcm_goals[q2][home]" id="wpcm_goals_q2_home"
										value="<?php echo (int) $box_goals['q2']['home']; ?>" size="3"/></td>
							<td><input type="text" name="wpcm_goals[q2][away]" id="wpcm_goals_q2_away"
										value="<?php echo (int) $box_goals['q2']['away']; ?>" size="3"/></td>
						</tr>
						<tr class="wpcm-ss-admin-tr-last">
							<th align="right"><?php esc_html_e( '3rd Period', 'wp-club-manager' ); ?></th>
							<td><input type="text" name="wpcm_goals[q3][home]" id="wpcm_goals_q3_home"
										value="<?php echo (int) $box_goals['q3']['home']; ?>" size="3"/></td>
							<td><input type="text" name="wpcm_goals[q3][away]" id="wpcm_goals_q3_away"
										value="<?php echo (int) $box_goals['q3']['away']; ?>" size="3"/></td>
						</tr>
					<?php
					else :
						$box_goals = array_merge( array(
							'q1' => array(
								'home' => '0',
								'away' => '0',
							),
						), (array) maybe_unserialize( get_post_meta( $post->ID, 'wpcm_goals', true ) ) );
						?>

						<tr class="wpcm-ss-admin-tr-last">
							<th align="right"><?php esc_html_e( 'Half Time', 'wp-club-manager' ); ?></th>
							<td><input type="text" name="wpcm_goals[q1][home]" id="wpcm_goals_q1_home"
										value="<?php echo (int) $box_goals['q1']['home']; ?>" size="3"/></td>
							<td><input type="text" name="wpcm_goals[q1][away]" id="wpcm_goals_q1_away"
										value="<?php echo (int) $box_goals['q1']['away']; ?>" size="3"/></td>
						</tr>

					<?php endif; ?>

					</tbody>
				</table>

				<?php
			}
			?>
			<table class="final-score-table">
				<?php
				if ( get_option( 'wpcm_match_box_scores' ) !== 'yes' ) {
					?>
					<thead>
					<tr>
						<td>&nbsp;</td>
						<th><?php echo esc_html_x( 'Home', 'team', 'wp-club-manager' ); ?></th>
						<th><?php echo esc_html_x( 'Away', 'team', 'wp-club-manager' ); ?></th>
					</tr>
					</thead>
					<?php
				}
				if ( 'cricket' === $sport ) {
					?>

					<tbody>
					<tr>
						<th align="right"><?php esc_html_e( 'Runs', 'wp-club-manager' ); ?></th>
						<?php // The hidden fields hold the runs the form was filled with, so that saving can tell a 0 it was filled with from one that was typed. ?>
						<td><input type="text" name="wpcm_match_runs[home]" id="wpcm_match_runs_home"
									value="<?php echo (int) $wpcm_match_runs['home']; ?>" size="3"/>
							<input type="hidden" name="wpcm_filled_runs[home]" value="<?php echo (int) $wpcm_match_runs['home']; ?>"/></td>
						<td><input type="text" name="wpcm_match_runs[away]" id="wpcm_match_runs_away"
									value="<?php echo (int) $wpcm_match_runs['away']; ?>" size="3"/>
							<input type="hidden" name="wpcm_filled_runs[away]" value="<?php echo (int) $wpcm_match_runs['away']; ?>"/></td>
					</tr>
					<tr>
						<th align="right"><?php esc_html_e( 'Extras', 'wp-club-manager' ); ?></th>
						<td><input type="text" name="wpcm_match_extras[home]" id="wpcm_match_extras_home"
									value="<?php echo (int) $wpcm_match_extras['home']; ?>" size="3"/></td>
						<td><input type="text" name="wpcm_match_extras[away]" id="wpcm_match_extras_away"
									value="<?php echo (int) $wpcm_match_extras['away']; ?>" size="3"/></td>
					</tr>
					<tr>
						<th align="right"><?php esc_html_e( 'Wickets', 'wp-club-manager' ); ?></th>
						<td><input type="text" name="wpcm_match_wickets[home]" id="wpcm_match_wickets_home"
									value="<?php echo (int) $wpcm_match_wickets['home']; ?>" size="3"/></td>
						<td><input type="text" name="wpcm_match_wickets[away]" id="wpcm_match_wickets_away"
									value="<?php echo (int) $wpcm_match_wickets['away']; ?>" size="3"/></td>
					</tr>
					<tr>
						<th align="right"><?php esc_html_e( 'Overs', 'wp-club-manager' ); ?></th>
						<td><input type="text" name="wpcm_match_overs[home]" id="wpcm_match_overs_home"
									value="<?php echo (float) $wpcm_match_overs['home']; ?>" size="3"/></td>
						<td><input type="text" name="wpcm_match_overs[away]" id="wpcm_match_overs_away"
									value="<?php echo (float) $wpcm_match_overs['away']; ?>" size="3"/></td>
					</tr>
					</tbody>

					<?php
				} else {
					?>

					<tbody>

					<?php do_action( 'wpclubmanager_admin_results_table', $post->ID ); ?>
					<tr>
						<th align="right"><?php esc_html_e( 'Final Score', 'wp-club-manager' ); ?></th>
						<td><input type="text" name="wpcm_goals[total][home]" id="wpcm_goals_total_home"
									value="<?php echo (int) $goals['total']['home']; ?>" size="3"/></td>
						<td><input type="text" name="wpcm_goals[total][away]" id="wpcm_goals_total_away"
									value="<?php echo (int) $goals['total']['away']; ?>" size="3"/></td>
					</tr>
					</tbody>

				<?php } ?>

			</table>

			<?php if ( 'cricket' === $sport ) { ?>

				<p class="wpcm-results-outcome-title">
					<?php esc_html_e( 'Match Outcome', 'wp-club-manager' ); ?>
				</p>

				<div class="wpcm-results-outcome">

					<?php
					wpclubmanager_wp_select( array(
						'id'            => 'cricket_outcome_0',
						'value'         => $wpcm_cricket_outcome[0],
						'class'         => 'chosen_select_outcome',
						'label'         => '',
						'wrapper_class' => 'wpcm_cricket_outcome',
						'options'       => array(
							''        => '',
							'won_by'  => __( 'Won by', 'wp-club-manager' ),
							'lost_by' => __( 'Lost by', 'wp-club-manager' ),
							'drawn'   => __( 'Draw', 'wp-club-manager' ),
						),
					) );
					?>

					<input type="number" class="wpcm_cricket_outcome" name="cricket_outcome_1" min="0" max="999"
							value="<?php echo esc_html( $wpcm_cricket_outcome[1] ); ?>"/>

					<?php
					wpclubmanager_wp_select( array(
						'id'            => 'cricket_outcome_2',
						'value'         => $wpcm_cricket_outcome[2],
						'class'         => 'chosen_select_outcome',
						'label'         => '',
						'wrapper_class' => 'wpcm_cricket_outcome',
						'options'       => array(
							''        => '',
							'runs'    => __( 'runs', 'wp-club-manager' ),
							'wickets' => __( 'wickets', 'wp-club-manager' ),
							'innings' => __( 'innings', 'wp-club-manager' ),
						),
					) );
					?>

				</div>

			<?php } ?>

			<?php if ( 'rugby' === $sport ) { ?>

				<table class="wpcm-results-bonus">
					<tbody>
					<tr>
						<th align="right"><?php esc_html_e( 'Bonus Points', 'wp-club-manager' ); ?></th>
						<td><input type="text" name="wpcm_bonus[home]" id="wpcm_bonus_home"
									value="<?php echo (int) $bonus['home']; ?>" size="3"/></td>
						<td><input type="text" name="wpcm_bonus[away]" id="wpcm_bonus_away"
									value="<?php echo (int) $bonus['away']; ?>" size="3"/></td>
					</tr>
					</tbody>
				</table>

			<?php } ?>

			<?php if ( 'gaelic' === $sport ) { ?>

				<table class="wpcm-results-gaelic">
					<tbody>
					<tr>
						<th align="right"><?php esc_html_e( 'Goals', 'wp-club-manager' ); ?></th>
						<td><input type="text" name="wpcm_gaa_goals[home]" id="wpcm_gaa_goals_home"
									value="<?php echo (int) $gaa_goals['home']; ?>" size="3"/></td>
						<td><input type="text" name="wpcm_gaa_goals[away]" id="wpcm_gaa_goals_away"
									value="<?php echo (int) $gaa_goals['away']; ?>" size="3"/></td>
					</tr>
					<tr>
						<th align="right"><?php esc_html_e( 'Points', 'wp-club-manager' ); ?></th>
						<td><input type="text" name="wpcm_gaa_points[home]" id="wpcm_gaa_points_home"
									value="<?php echo (int) $gaa_points['home']; ?>" size="3"/></td>
						<td><input type="text" name="wpcm_gaa_points[away]" id="wpcm_gaa_points_away"
									value="<?php echo (int) $gaa_points['away']; ?>" size="3"/></td>
					</tr>
					</tbody>
				</table>

			<?php } ?>

			<?php if ( ! in_array( $sport, array( 'cricket', 'soccer', 'volleyball', 'baseball' ), true ) ) { ?>

				<p>
					<label class="selectit">
						<input type="checkbox" name="wpcm_overtime" id="wpcm_overtime"
								value="1" <?php checked( true, $overtime ); ?> />
						<?php esc_html_e( 'Overtime', 'wp-club-manager' ); ?>
					</label>
				</p>

			<?php } ?>

			<?php if ( in_array( $sport, array( 'hockey', 'handball' ), true ) ) { ?>

				<p>
					<label class="selectit">
						<input type="checkbox" name="wpcm_shootout" id="wpcm_shootout"
								value="1" <?php checked( true, $shootout ); ?> />
						<?php esc_html_e( 'Shootout', 'wp-club-manager' ); ?>
					</label>
				</p>

			<?php } ?>

			<?php if ( 'soccer' === $sport ) { ?>

				<p>
					<label class="selectit">
						<input type="checkbox" name="wpcm_overtime" id="wpcm_overtime"
								value="1" <?php checked( true, $overtime ); ?> />
						<?php esc_html_e( 'Extra Time', 'wp-club-manager' ); ?>
					</label>
				</p>

				<p>
					<label class="selectit">
						<input type="checkbox" name="wpcm_shootout" id="wpcm_shootout"
								value="1" <?php checked( true, $shootout ); ?> />
						<?php esc_html_e( 'Penalties', 'wp-club-manager' ); ?>
					</label>
				</p>

				<table class="wpcm-results-shootout">
					<tbody>
					<tr>
						<th align="right"><?php esc_html_e( 'Score', 'wp-club-manager' ); ?></th>
						<td><input type="text" name="wpcm_shootout_score[home]" id="wpcm_shootout_home"
									value="<?php echo (int) $shootout_score['home']; ?>" size="3"/></td>
						<td><input type="text" name="wpcm_shootout_score[away]" id="wpcm_shootout_away"
									value="<?php echo (int) $shootout_score['away']; ?>" size="3"/></td>
					</tr>
					</tbody>
				</table>

			<?php } ?>

		</div>

		<?php
		do_action( 'wpclubmanager_admin_after_results_table', $post->ID );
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

		$sport = get_option( 'wpcm_sport', '' );

		$played = wpcm_match_post_input( 'wpcm_played', FILTER_UNSAFE_RAW );
		if ( $played ) {
			update_post_meta( $post_id, 'wpcm_played', sanitize_text_field( $played ) );
		} else {
			update_post_meta( $post_id, 'wpcm_played', '' );
		}

		$postponed = wpcm_match_post_input( '_wpcm_postponed', FILTER_UNSAFE_RAW );
		if ( $postponed ) {
			update_post_meta( $post_id, '_wpcm_postponed', sanitize_text_field( $postponed ) );
		} else {
			update_post_meta( $post_id, '_wpcm_postponed', '' );
		}

		// "To be rescheduled" submits an empty value, which must clear a previous walkover. So must unticking
		// Postponed, which only hides the select. Null means it wasn't submitted, which must keep the walkover.
		$walkover = wpcm_match_post_input( '_wpcm_walkover', FILTER_UNSAFE_RAW );
		if ( is_string( $walkover ) ) {
			$walkover = $postponed && in_array( $walkover, array( 'home_win', 'away_win' ), true ) ? $walkover : '';
			update_post_meta( $post_id, '_wpcm_walkover', $walkover );
		}

		if ( 'cricket' === $sport ) {

			$wpcm_match_runs = self::sanitize_scores( wpcm_match_post_input( 'wpcm_match_runs', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY ) );
			if ( $wpcm_match_runs ) {
				$wpcm_match_runs = self::keep_filled_in_runs( $post_id, $wpcm_match_runs );
				update_post_meta( $post_id, '_wpcm_match_runs', maybe_serialize( $wpcm_match_runs ) );
			}
			$wpcm_match_extras = self::sanitize_scores( wpcm_match_post_input( 'wpcm_match_extras', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY ) );
			if ( isset( $_POST['wpcm_match_extras'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				update_post_meta( $post_id, '_wpcm_match_extras', maybe_serialize( $wpcm_match_extras ) );
			}
			$wpcm_match_wickets = self::sanitize_scores( wpcm_match_post_input( 'wpcm_match_wickets', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY ) );
			if ( isset( $_POST['wpcm_match_wickets'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				update_post_meta( $post_id, '_wpcm_match_wickets', maybe_serialize( $wpcm_match_wickets ) );
			}
			$wpcm_match_overs = self::sanitize_scores( wpcm_match_post_input( 'wpcm_match_overs', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY ) );
			if ( isset( $_POST['wpcm_match_overs'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				update_post_meta( $post_id, '_wpcm_match_overs', maybe_serialize( $wpcm_match_overs ) );
			}

			$cricket_outcome = wpcm_match_post_input( 'cricket_outcome_0', FILTER_UNSAFE_RAW );
			if ( $cricket_outcome && '' !== $cricket_outcome ) {
				$outcome_0         = sanitize_text_field( $cricket_outcome );
				$cricket_outcome_1 = wpcm_match_post_input( 'cricket_outcome_1', FILTER_UNSAFE_RAW );
				$cricket_outcome_2 = wpcm_match_post_input( 'cricket_outcome_2', FILTER_UNSAFE_RAW );
				$outcome_1         = sanitize_text_field( $cricket_outcome_1 );
				$outcome_2         = sanitize_text_field( $cricket_outcome_2 );
				$cricket_outcome   = array( $outcome_0, $outcome_1, $outcome_2 );
				update_post_meta( $post_id, '_wpcm_cricket_outcome', $cricket_outcome );
			} elseif ( '' === $cricket_outcome ) {
				// The blank option was chosen. Null means the field wasn't submitted, which must keep the outcome.
				delete_post_meta( $post_id, '_wpcm_cricket_outcome' );
			}
		} else {
			$goals = self::sanitize_scores( wpcm_match_post_input( 'wpcm_goals', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY ) );
			if ( $goals ) {
				update_post_meta( $post_id, 'wpcm_goals', maybe_serialize( $goals ) );
				if ( isset( $goals['total'] ) && is_array( $goals['total'] ) ) {
					update_post_meta( $post_id, 'wpcm_home_goals', wpcm_array_value( $goals['total'], 'home', '' ) );
					update_post_meta( $post_id, 'wpcm_away_goals', wpcm_array_value( $goals['total'], 'away', '' ) );
				}
			}
		}

		$bonus = self::sanitize_scores( wpcm_match_post_input( 'wpcm_bonus', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY ) );
		if ( 'rugby' === $sport && $bonus ) {
			update_post_meta( $post_id, 'wpcm_bonus', maybe_serialize( $bonus ) );
			update_post_meta( $post_id, 'wpcm_home_bonus', wpcm_array_value( $bonus, 'home', '' ) );
			update_post_meta( $post_id, 'wpcm_away_bonus', wpcm_array_value( $bonus, 'away', '' ) );
		}

		$overtime = wpcm_match_post_input( 'wpcm_overtime', FILTER_UNSAFE_RAW );
		if ( $overtime && ! in_array( $sport, array( 'volleyball', 'baseball' ), true ) ) {
			update_post_meta( $post_id, 'wpcm_overtime', sanitize_text_field( $overtime ) );
		}

		if ( ! $overtime && ! in_array( $sport, array( 'volleyball', 'baseball' ), true ) ) {
			delete_post_meta( $post_id, 'wpcm_overtime' );
		}

		$shootout = wpcm_match_post_input( 'wpcm_shootout', FILTER_UNSAFE_RAW );
		if ( $shootout && in_array( $sport, array( 'hockey', 'handball' ), true ) ) {
			update_post_meta( $post_id, 'wpcm_shootout', sanitize_text_field( $shootout ) );
		}

		if ( 'soccer' === $sport && $shootout ) {
			update_post_meta( $post_id, 'wpcm_shootout', sanitize_text_field( $shootout ) );
			$shootout_score = self::sanitize_scores( wpcm_match_post_input( 'wpcm_shootout_score', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY ) );
			if ( $shootout_score ) {
				update_post_meta( $post_id, '_wpcm_shootout_score', maybe_serialize( $shootout_score ) );
				update_post_meta( $post_id, '_wpcm_home_shootout_goals', wpcm_array_value( $shootout_score, 'home', '' ) );
				update_post_meta( $post_id, '_wpcm_away_shootout_goals', wpcm_array_value( $shootout_score, 'away', '' ) );
			}
		}

		if ( ! $shootout && in_array( $sport, array( 'soccer', 'hockey', 'handball' ), true ) ) {
			delete_post_meta( $post_id, 'wpcm_shootout' );
		}

		if ( 'soccer' === $sport && ! $shootout ) {
			delete_post_meta( $post_id, '_wpcm_shootout_score' );
			delete_post_meta( $post_id, '_wpcm_home_shootout_goals' );
			delete_post_meta( $post_id, '_wpcm_away_shootout_goals' );
		}

		if ( 'gaelic' === $sport ) {
			$gaa_goals = self::sanitize_scores( wpcm_match_post_input( 'wpcm_gaa_goals', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY ) );
			if ( $gaa_goals ) {
				update_post_meta( $post_id, 'wpcm_gaa_goals', maybe_serialize( $gaa_goals ) );
				update_post_meta( $post_id, 'wpcm_home_gaa_goals', wpcm_array_value( $gaa_goals, 'home', '' ) );
				update_post_meta( $post_id, 'wpcm_away_gaa_goals', wpcm_array_value( $gaa_goals, 'away', '' ) );
			}
			$gaa_points = self::sanitize_scores( wpcm_match_post_input( 'wpcm_gaa_points', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY ) );
			if ( $gaa_points ) {
				update_post_meta( $post_id, 'wpcm_gaa_points', maybe_serialize( $gaa_points ) );
				update_post_meta( $post_id, 'wpcm_home_gaa_points', wpcm_array_value( $gaa_points, 'home', '' ) );
				update_post_meta( $post_id, 'wpcm_away_gaa_points', wpcm_array_value( $gaa_points, 'away', '' ) );
			}
		}

		do_action( 'delete_plugin_transients' );
	}

	/**
	 * Keep real runs that would be replaced by a 0 nobody typed.
	 *
	 * The one-off cricket runs update may have filled in the runs since the form was opened with 0. Any
	 * other value is saved as submitted.
	 *
	 * @param int   $post_id Match ID.
	 * @param array $runs    Submitted runs, keyed by side.
	 *
	 * @return array
	 */
	private static function keep_filled_in_runs( $post_id, $runs ) {
		$stored = maybe_unserialize( get_post_meta( $post_id, '_wpcm_match_runs', true ) );
		// League tables only compare the runs, so a match recorded as a draw must not get them back.
		if ( ! is_array( $stored ) || 'drawn' === wpcm_match_post_input( 'cricket_outcome_0', FILTER_UNSAFE_RAW ) ) {
			return $runs;
		}

		$stored_extras = maybe_unserialize( get_post_meta( $post_id, '_wpcm_match_extras', true ) );
		$extras        = self::sanitize_scores( wpcm_match_post_input( 'wpcm_match_extras', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY ) );
		$extras        = is_array( $extras ) ? $extras : $stored_extras;

		$filled = self::sanitize_scores( wpcm_match_post_input( 'wpcm_filled_runs', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY ) );

		foreach ( $runs as $side => $value ) {
			$stored_runs = (float) wpcm_array_value( $stored, $side, 0 );
			if ( is_array( $filled ) ) {
				$untouched = '0' === wpcm_array_value( $filled, $side );
			} else {
				// The form was opened before the plugin was updated, or other code sent it. Then only runs that
				// the one-off update would have stored are kept: the goals minus the extras.
				$goals     = (float) get_post_meta( $post_id, 'wpcm_' . $side . '_goals', true );
				$untouched = $goals - (float) wpcm_array_value( (array) $stored_extras, $side, 0 ) === $stored_runs;
			}

			if ( '0' === $value && $untouched && $stored_runs ) {
				// Every total adds the extras to the runs, so extras typed on this form must not raise the total.
				$added         = (float) wpcm_array_value( (array) $extras, $side, 0 ) - (float) wpcm_array_value( (array) $stored_extras, $side, 0 );
				$runs[ $side ] = $added ? (string) max( 0, $stored_runs - $added ) : $stored[ $side ];
			}
		}

		return $runs;
	}

	/**
	 * Sanitize a submitted score array (any depth) as plain text.
	 *
	 * @param mixed $scores Submitted value: an array, or null/false when missing or invalid.
	 *
	 * @return mixed Sanitized array, or the original non-array value.
	 */
	private static function sanitize_scores( $scores ) {
		if ( ! is_array( $scores ) ) {
			return $scores;
		}

		return map_deep( $scores, 'sanitize_text_field' );
	}
}

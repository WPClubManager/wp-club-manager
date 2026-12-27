<?php
/**
 * Plugin Dashboard Page
 *
 * @author      Clubpress
 * @category    Admin
 * @package     WPClubManager/Admin
 * @version     2.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * WPCM_Admin_Dashboard Class
 */
class WPCM_Admin_Dashboard {

	/**
	 * Home and away goal totals for a match, 0 when no score is stored.
	 *
	 * Cricket totals are runs plus extras, because the edit screen doesn't save goals for cricket.
	 *
	 * @param int $match_id Match ID.
	 * @return array{home:int,away:int}
	 */
	public static function match_goal_totals( $match_id ) {
		if ( 'cricket' === get_option( 'wpcm_sport' ) ) {
			$total = wpcm_get_head_to_head_score( $match_id );
		} else {
			$goals = maybe_unserialize( get_post_meta( $match_id, 'wpcm_goals', true ) );
			$total = is_array( $goals ) && isset( $goals['total'] ) && is_array( $goals['total'] ) ? $goals['total'] : array();
		}

		return array(
			'home' => isset( $total['home'] ) ? (int) $total['home'] : 0,
			'away' => isset( $total['away'] ) ? (int) $total['away'] : 0,
		);
	}

	/**
	 * Handles output of the dashboard page in admin.
	 */
	public static function output() {
		?>

		<div class="ui grid wpcm-dashboard">
			<div class="sixteen wide column">


				<?php
				if ( is_club_mode() ) {
					$default_club = get_default_club();
					$team         = filter_input( INPUT_POST, 'team_select', FILTER_UNSAFE_RAW );
					if ( $team ) {
						$term = get_term( $team, 'wpcm_team' );
						if ( $term && ! is_wp_error( $term ) ) {
							$team_name = $term->name;
							$team_slug = $term->slug;
						} else {
							$team      = null;
							$team_name = null;
							$team_slug = null;
						}
					} else {
						$teams = get_terms( array(
							'taxonomy'   => 'wpcm_team',
							'meta_key'   => 'tax_position',
							'orderby'    => 'tax_position',
							'hide_empty' => false,
						) );
						if ( $teams ) {
							$team      = $teams[0]->term_id;
							$team_name = $teams[0]->name;
							$team_slug = $teams[0]->slug;
						} else {
							$team      = null;
							$team_name = null;
							$team_slug = null;
						}
					}
					// Setup
					$seasons = get_terms( array(
						'taxonomy'   => 'wpcm_season',
						'meta_key'   => 'tax_position',
						'orderby'    => 'tax_position',
						'hide_empty' => false,
					) );
					if ( is_wp_error( $seasons ) || ! is_array( $seasons ) || empty( $seasons ) ) {
						?>
						<div class="ui warning message">
							<div class="header"><?php esc_html_e( 'No seasons found.', 'wp-club-manager' ); ?></div>
						</div>
						</div>
						</div>
						<?php
						return;
					}

					$season      = $seasons[0];
					$season_slug = $season->slug;

					// Statistics
					$args = array(
						'tax_query'      => array(),
						'post_type'      => 'wpcm_match',
						'posts_per_page' => -1,

					);
					$args['meta_query'] = array(
						'relation' => 'AND',
						array(
							'relation' => 'OR',
							array(
								'key'   => 'wpcm_home_club',
								'value' => $default_club,
							),
							array(
								'key'   => 'wpcm_away_club',
								'value' => $default_club,
							),
						),
						array(
							'key'   => 'wpcm_played',
							'value' => 1,
						),
					);
					$args['tax_query'][] = array(
						'taxonomy' => 'wpcm_season',
						'terms'    => $season->term_id,
						'field'    => 'term_id',
					);
					if ( isset( $team ) ) {
						$args['tax_query'][] = array(
							'taxonomy' => 'wpcm_team',
							'terms'    => $team,
							'field'    => 'term_id',
						);
					}
					$matches = get_posts( $args );

					if ( $matches ) {
						$statistics     = wpcm_head_to_head_count( $matches );
						// Postponed matches and walkovers aren't counted, so the total can be 0.
						$win_percent    = $statistics['total'] ? round( $statistics['wins'] / $statistics['total'] * 100, 1 ) . '%' : '';
						$goals_scored   = 0;
						$goals_conceded = 0;
						$biggest_score  = '';
						$goal_diff      = array();
						$sep            = get_option( 'wpcm_match_goals_delimiter' );
						foreach ( $matches as $match ) {
							// Win Percentage leaves these out too. A match postponed after it was played keeps its score.
							if ( '1' === get_post_meta( $match->ID, '_wpcm_postponed', true ) ) {
								continue;
							}
							$home_club  = get_post_meta( $match->ID, 'wpcm_home_club', true );
							// A played match without a stored score used to fatal here on PHP 8.
							$totals     = self::match_goal_totals( $match->ID );
							if ( (string) $default_club === (string) $home_club ) {
								$goals_for     = $totals['home'];
								$goals_against = $totals['away'];
							} else {
								$goals_for     = $totals['away'];
								$goals_against = $totals['home'];
							}
							$goals_scored   += $goals_for;
							$goals_conceded += $goals_against;
							$goal_diff[ $match->ID ]['id'] = $match->ID;
							$goal_diff[ $match->ID ]['gd'] = $goals_for - $goals_against;
							$goal_diff[ $match->ID ]['f']  = $goals_for;
						}
						usort( $goal_diff, 'sort_biggest_score' );
						$goal_diff = array_reverse( $goal_diff );
						// The top match is only a win if the club scored more. There may be no matches left, or no wins.
						if ( $goal_diff && $goal_diff[0]['gd'] > 0 ) {
							$totals        = self::match_goal_totals( $goal_diff[0]['id'] );
							$biggest_score = $totals['home'] . ' ' . $sep . '  ' . $totals['away'];
						}
					} else {
						$win_percent    = '';
						$biggest_score  = '';
						$goals_scored   = '';
						$goals_conceded = '';
					}

					$labels  = wpcm_get_preset_labels( 'standings', 'name' );
					$f_label = wpcm_array_value( $labels, 'f' );
					$a_label = wpcm_array_value( $labels, 'a' );

					// Matches
					$args               = array(
						'tax_query'      => array(),
						'order'          => 'DESC',
						'orderby'        => 'post_date',
						'post_type'      => 'wpcm_match',
						'posts_per_page' => 4,
					);
					$args['meta_query'] = array(
						'relation' => 'OR',
						array(
							'key'   => 'wpcm_home_club',
							'value' => $default_club,
						),
						array(
							'key'   => 'wpcm_away_club',
							'value' => $default_club,
						),
					);
					$args['tax_query'][] = array(
						'taxonomy' => 'wpcm_season',
						'terms'    => $season->term_id,
						'field'    => 'term_id',
					);
					if ( isset( $team ) ) {
						$args['tax_query'][] = array(
							'taxonomy' => 'wpcm_team',
							'terms'    => $team,
							'field'    => 'term_id',
						);
					}
					// A malformed 'meta_query' here used to replace the default club filter above,
					// so recent results listed matches between any two clubs.
					$publish        = array(
						'post_status' => 'publish',
					);
					// The arguments above list the latest match first. Fixtures need the nearest first.
					$future         = array(
						'post_status' => 'future',
						'order'       => 'ASC',
					);
					$played_matches = get_posts( array_merge( $args, $publish ) );
					$future_matches = get_posts( array_merge( $args, $future ) );

					$admin_url = admin_url( 'edit.php?s' );
					$new_query = esc_url( add_query_arg(
						array(
							'post_status'               => 'all',
							'post_type'                 => 'wpcm_match',
							'action'                    => -1,
							'm'                         => 0,
							'tax_input[wpcm_comp][0]'   => 0,
							'tax_input[wpcm_season][0]' => 0,
							'tax_input[wpcm_team][0]'   => 0,
							'wpcm_comp'                 => 0,
							'wpcm_team'                 => rawurlencode( $team_slug ),
							'wpcm_season'               => rawurlencode( $season_slug ),
							'filter_action'             => 'Filter',
							'paged'                     => 1,
							'action2'                   => -1,
						),
						$admin_url
					) );

					// Roster
					$args = array(
						'post_type' => 'wpcm_roster',
					);

					$args['tax_query'] = array(
						'relation' => 'AND',
						array(
							'taxonomy' => 'wpcm_team',
							'field'    => 'term_id',
							'terms'    => $team,
						),
						array(
							'taxonomy' => 'wpcm_season',
							'field'    => 'term_id',
							'terms'    => $season->term_id,
						),
					);

					$roster = get_posts( $args );

					if ( $roster ) {

						$roster_id = $roster[0]->ID;

						$selected_players = wpcm_get_roster_post_ids( $roster_id, '_wpcm_roster_players' );

						$args = array(
							'post_type'        => 'wpcm_player',
							'orderby'          => 'title',
							// 'meta_key' => 'wpcm_number',
							'order'            => 'ASC',
							'posts_per_page'   => -1,
							'suppress_filters' => false,
							'post__in'         => $selected_players,
						);

						$players = get_posts( $args );

						$selected_staff = wpcm_get_roster_post_ids( $roster_id, '_wpcm_roster_staff' );

						$args = array(
							'post_type'        => 'wpcm_staff',
							'order'            => 'ASC',
							'posts_per_page'   => -1,
							'suppress_filters' => false,
							'post__in'         => $selected_staff,
						);

						$employees = get_posts( $args );

					} else {

						$players   = false;
						$employees = false;
					}

					// League Tables
					$args = array(
						'post_type' => 'wpcm_table',
					);

					$args['tax_query'] = array(
						'relation' => 'AND',
						array(
							'taxonomy' => 'wpcm_team',
							'field'    => 'term_id',
							'terms'    => $team,
						),
						array(
							'taxonomy' => 'wpcm_season',
							'field'    => 'term_id',
							'terms'    => $season->term_id,
						),
					);

					$table = get_posts( $args );
					if ( $table ) {
						$table_id = $table[0]->ID;

						$stats          = get_option( 'wpcm_standings_columns_display' );
						$team_label     = wpcm_get_team_name( $default_club, $team );
						$comps          = get_the_terms( $table_id, 'wpcm_comp' );
						$comp           = is_array( $comps ) ? $comps[0]->term_id : null;
						$manual_stats   = (array) maybe_unserialize( get_post_meta( $table_id, '_wpcm_table_stats', true ) );
						$selected_clubs = (array) maybe_unserialize( get_post_meta( $table_id, '_wpcm_table_clubs', true ) );
						$stats = explode( ',', $stats );
						$order = get_option( 'wpcm_standings_order' );
						$notes = get_post_meta( $table_id, '_wpcm_table_notes', true );

						$args  = array(
							'post_type'      => 'wpcm_club',
							'tax_query'      => array(),
							'numberposts'    => -1,
							'posts_per_page' => -1,
							'post__in'       => $selected_clubs,
						);
						$clubs = get_posts( $args );

						$size      = count( $clubs );
						$season_id = $season->term_id;

						foreach ( $clubs as $club ) {

							$auto_stats       = get_wpcm_club_auto_stats( $club->ID, $comp, $season_id );
							$club->wpcm_stats = $auto_stats;
							if ( array_key_exists( $club->ID, $manual_stats ) ) {
								$club->wpcm_manual_stats = $manual_stats[ $club->ID ];
								$club->wpcm_auto_stats   = $auto_stats;
								$total_stats             = get_wpcm_table_total_stats( $club->ID, $comp, $season_id, $manual_stats[ $club->ID ] );
								$club->wpcm_stats        = $total_stats;
							}
						}

						wpcm_set_h2h_context( $comp, $season_id );
						usort( $clubs, 'wpcm_sort_table_clubs' );
						wpcm_clear_h2h_context();

						if ( 'ASC' === $order ) {
							$clubs = array_reverse( $clubs );
						}
						foreach ( $clubs as $key => $value ) {
							$value->place = $key + 1;
						}

						$stats_labels = wpcm_get_preset_labels( 'standings', 'label' );
					} else {
						$clubs = false;
					}

					// Output
					include 'views/html-admin-page-dashboard.php';

				} else {
					// Setup
					$seasons = get_terms( array(
						'taxonomy'   => 'wpcm_season',
						'meta_key'   => 'tax_position',
						'orderby'    => 'tax_position',
						'hide_empty' => false,
					) );
					if ( is_wp_error( $seasons ) || ! is_array( $seasons ) || empty( $seasons ) ) {
						?>
						<div class="ui warning message">
							<div class="header"><?php esc_html_e( 'No seasons found.', 'wp-club-manager' ); ?></div>
						</div>
						</div>
						</div>
						<?php
						return;
					}

					$season      = $seasons[0];
					$season_slug = $season->slug;

					// Statistics
					$args = array(
						'tax_query'      => array(),
						'post_type'      => 'wpcm_match',
						'posts_per_page' => -1,

					);

					$args['meta_query'] = array(
						array(
							'key'   => 'wpcm_played',
							'value' => 1,
						),
					);
					$args['tax_query'][] = array(
						'taxonomy' => 'wpcm_season',
						'terms'    => $season->term_id,
						'field'    => 'term_id',
					);

					// Matches
					$args = array(
						'tax_query'      => array(),
						'order'          => 'DESC',
						'orderby'        => 'post_date',
						'post_type'      => 'wpcm_match',
						'posts_per_page' => 4,
					);

					$args['tax_query'][] = array(
						'taxonomy' => 'wpcm_season',
						'terms'    => $season->term_id,
						'field'    => 'term_id',
					);

					$publish        = array(
						'post_status' => 'publish',
						'meta_query'  => array(
							'key'   => 'wpcm_played',
							'value' => false,
						),
					);
					// The arguments above list the latest match first. Fixtures need the nearest first.
					$future         = array(
						'post_status' => 'future',
						'order'       => 'ASC',
					);
					$played_matches = get_posts( array_merge( $args, $publish ) );
					$future_matches = get_posts( array_merge( $args, $future ) );

					$admin_url = admin_url( 'edit.php?s' );
					$new_query = esc_url( add_query_arg(
						array(
							'post_status'               => 'all',
							'post_type'                 => 'wpcm_match',
							'action'                    => -1,
							'm'                         => 0,
							'tax_input[wpcm_comp][0]'   => 0,
							'tax_input[wpcm_season][0]' => 0,
							'tax_input[wpcm_team][0]'   => 0,
							'wpcm_comp'                 => 0,
							'wpcm_season'               => rawurlencode( $season_slug ),
							'filter_action'             => 'Filter',
							'paged'                     => 1,
							'action2'                   => -1,
						),
						$admin_url
					) );

					// League Tables
					$args = array(
						'post_type' => 'wpcm_table',
					);

					$args['tax_query'] = array(
						'relation' => 'AND',
						array(
							'taxonomy' => 'wpcm_season',
							'field'    => 'term_id',
							'terms'    => $season->term_id,
						),
					);

					$table = get_posts( $args );
					if ( $table ) {
						$table_id = $table[0]->ID;

						$stats          = get_option( 'wpcm_standings_columns_display' );
						$comps          = get_the_terms( $table_id, 'wpcm_comp' );
						$comp           = is_array( $comps ) ? $comps[0]->term_id : null;
						$manual_stats   = (array) maybe_unserialize( get_post_meta( $table_id, '_wpcm_table_stats', true ) );
						$selected_clubs = (array) maybe_unserialize( get_post_meta( $table_id, '_wpcm_table_clubs', true ) );
						$stats = explode( ',', $stats );
						$order = get_option( 'wpcm_standings_order' );
						$notes = get_post_meta( $table_id, '_wpcm_table_notes', true );

						$args  = array(
							'post_type'      => 'wpcm_club',
							'tax_query'      => array(),
							'numberposts'    => -1,
							'posts_per_page' => -1,
							'post__in'       => $selected_clubs,
						);
						$clubs = get_posts( $args );

						$size      = count( $clubs );
						$season_id = $season->term_id;

						foreach ( $clubs as $club ) {

							$auto_stats       = get_wpcm_club_auto_stats( $club->ID, $comp, $season_id );
							$club->wpcm_stats = $auto_stats;
							if ( array_key_exists( $club->ID, $manual_stats ) ) {
								$club->wpcm_manual_stats = $manual_stats[ $club->ID ];
								$club->wpcm_auto_stats   = $auto_stats;
								$total_stats             = get_wpcm_table_total_stats( $club->ID, $comp, $season_id, $manual_stats[ $club->ID ] );
								$club->wpcm_stats        = $total_stats;
							}
						}

						wpcm_set_h2h_context( $comp, $season_id );
						usort( $clubs, 'wpcm_sort_table_clubs' );
						wpcm_clear_h2h_context();

						if ( 'ASC' === $order ) {
							$clubs = array_reverse( $clubs );
						}
						foreach ( $clubs as $key => $value ) {
							$value->place = $key + 1;
						}

						$stats_labels = wpcm_get_preset_labels( 'standings', 'label' );
					} else {
						$clubs = false;
					}

					include_once 'views/html-admin-page-league-dashboard.php';
				}
				?>

			</div>
		</div>
		<?php
	}
}

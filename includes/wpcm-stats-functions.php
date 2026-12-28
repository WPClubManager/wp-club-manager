<?php
/**
 * WPClubManager Player Stats Functions.
 *
 * Functions for player stats.
 *
 * @author      ClubPress
 * @category    Core
 * @package     WPClubManager/Functions
 * @version     2.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * Get preset stats and standings.
 *
 * @param string $type
 * @param string $format
 * @return array
 */
function wpcm_get_preset_labels( $type = 'players', $format = 'label' ) {

	$sport = get_option( 'wpcm_sport' );
	$data  = wpcm_get_sport_presets();

	$stats = array();
	if ( $sport && isset( $data[ $sport ] ) ) {
		if ( 'standings' === $type && isset( $data[ $sport ]['standings_columns'] ) ) {
			$stats = $data[ $sport ]['standings_columns'];
		} elseif ( 'players' === $type && isset( $data[ $sport ]['stats_labels'] ) ) {
			$stats = $data[ $sport ]['stats_labels'];
		}
	}

	$output = array();
	foreach ( $stats as $key => $value ) {
		if ( isset( $value[ $format ] ) ) {
			$output[ $key ] = $value[ $format ];
		}
	}

	return $output;
}

/**
 * Get the current sport's player statistics that are switched on for match pages, cards included.
 *
 * Options left over from another sport stay stored, so only the current sport's keys count.
 *
 * @return array Labels keyed by statistic.
 */
function wpcm_get_match_shown_labels() {
	$labels = array();
	foreach ( wpcm_get_preset_labels() as $key => $label ) {
		if ( 'yes' === get_option( 'wpcm_show_stats_' . $key ) && 'yes' === get_option( 'wpcm_match_show_stats_' . $key, 'yes' ) ) {
			$labels[ $key ] = $label;
		}
	}

	return $labels;
}

/**
 * Get the labels of the statistics columns in match lineups, without the cards.
 *
 * @return array Labels keyed by statistic.
 */
function wpcm_get_match_stats_labels() {
	return array_diff_key( wpcm_get_match_shown_labels(), array_flip( wpcm_exclude_keys() ) );
}

/**
 * Get the cards shown in match lineups.
 *
 * @return string[] Card keys, empty when the sport has no cards or they are all switched off.
 */
function wpcm_get_match_cards() {
	return array_values( array_intersect( array( 'greencards', 'yellowcards', 'blackcards', 'redcards' ), array_keys( wpcm_get_match_shown_labels() ) ) );
}

/**
 * Get preset stats and standings.
 *
 * @param string $section
 *
 * @return array
 */
function wpcm_get_section_stats( $section = 'batting' ) {

	$sport = get_option( 'wpcm_sport' );
	$data  = wpcm_get_sport_presets();
	$stats = isset( $data[ $sport ]['stats_labels'] ) ? $data[ $sport ]['stats_labels'] : array();

	$output = array();
	foreach ( $stats as $key => $value ) {
		if ( isset( $value['section'] ) && $section === $value['section'] ) {

			$output[ $key ] = $value['label'];
		}
	}

	return $output;
}

if ( ! function_exists( 'wpcm_stat_number' ) ) {
	/**
	 * Convert a stored stat value to a number.
	 *
	 * Stats are saved as typed in admin forms, so they can be blank or
	 * non-numeric. Adding those to a number is a TypeError in PHP 8.
	 *
	 * @param mixed $value Stored value.
	 *
	 * @return int|float
	 */
	function wpcm_stat_number( $value ) {
		if ( is_int( $value ) || is_float( $value ) ) {
			return $value;
		}
		if ( is_numeric( $value ) ) {
			return $value + 0;
		}
		return 0;
	}
}

if ( ! function_exists( 'wpcm_combined_stat' ) ) {
	/**
	 * Sum of an auto stat and its manual adjustment, missing keys count as zero.
	 *
	 * @param array  $autostats   Stats calculated from match results.
	 * @param array  $manualstats Manual adjustments.
	 * @param string $key         Stat key.
	 *
	 * @return int|float
	 */
	function wpcm_combined_stat( $autostats, $manualstats, $key ) {
		return wpcm_stat_number( wpcm_array_value( $autostats, $key, 0 ) ) + wpcm_stat_number( wpcm_array_value( $manualstats, $key, 0 ) );
	}
}

if ( ! function_exists( 'get_wpcm_player_stats_empty_row' ) ) {
	/**
	 * Get empty player stats row.
	 *
	 * @access public
	 * @return mixed $output
	 */
	function get_wpcm_player_stats_empty_row() {

		$player_stats_labels = wpcm_get_preset_labels();

		$output = array( 'appearances' => 0 );

		foreach ( $player_stats_labels as $key => $val ) {
			$output[ $key ] = 0;
		}

		return $output;
	}
}

if ( ! function_exists( 'get_wpcm_club_stats_empty_row' ) ) {
	/**
	 * Get empty club stats row.
	 *
	 * @access public
	 * @return array
	 */
	function get_wpcm_club_stats_empty_row() {

		$standings_stats_labels = wpcm_get_preset_labels( 'standings', 'label' );

		$output = array();

		foreach ( $standings_stats_labels as $key => $val ) {
			$output[ $key ] = 0;
		}

		return $output;
	}
}

if ( ! function_exists( 'get_wpcm_player_total_stats' ) ) {
	/**
	 * Get total player stats.
	 *
	 * @access public
	 *
	 * @param string $post_id
	 * @param string $team
	 * @param string $season
	 *
	 * @return mixed $output
	 */
	function get_wpcm_player_total_stats( $post_id = null, $team = null, $season = null ) {

		$output      = get_wpcm_player_stats_empty_row();
		$autostats   = get_wpcm_player_auto_stats( $post_id, $team, $season );
		$manualstats = get_wpcm_player_manual_stats( $post_id, $team, $season );

		foreach ( $output as $key => $val ) {
			$output[ $key ] = wpcm_combined_stat( $autostats, is_array( $manualstats ) ? $manualstats : array(), $key );
		}

		return $output;
	}
}

if ( ! function_exists( 'get_wpcm_club_total_stats' ) ) {
	/**
	 * Get total club stats.
	 *
	 * @access public
	 *
	 * @param int|string|null $post_id Club ID.
	 * @param int|string|null $comp    Competition term ID.
	 * @param int|string|null $season  Season term ID.
	 *
	 * @return mixed $output
	 */
	function get_wpcm_club_total_stats( $post_id = null, $comp = null, $season = null ) {

		$output      = get_wpcm_club_stats_empty_row();
		$autostats   = get_wpcm_club_auto_stats( $post_id, $comp, $season );
		$manualstats = get_wpcm_club_manual_stats( $post_id, $comp, $season );
		if ( ! is_array( $manualstats ) ) {
			$manualstats = array();
		}

		foreach ( $output as $key => $val ) {

			if ( 'pct' === $key ) {

				$combined_win    = wpcm_combined_stat( $autostats, $manualstats, 'w' );
				$combined_played = wpcm_combined_stat( $autostats, $manualstats, 'p' );
				$wpct            = $combined_played > 0 ? $combined_win / $combined_played : 0;

				$output[ $key ] = round( $wpct, 3 );

			} else {

				$output[ $key ] = wpcm_combined_stat( $autostats, $manualstats, $key );
			}
		}

		return $output;
	}
}

if ( ! function_exists( 'get_wpcm_player_manual_stats' ) ) {
	/**
	 * Get manual player stats.
	 *
	 * @access public
	 *
	 * @param string $post_id
	 * @param string $team
	 * @param string $season
	 *
	 * @return mixed $output
	 */
	function get_wpcm_player_manual_stats( $post_id = null, $team = null, $season = null ) {

		$output = get_wpcm_player_stats_empty_row();

		if ( empty( $team ) ) {
			$team = 0;
		}
		if ( empty( $season ) ) {
			$season = 0;
		}

		$stats = maybe_unserialize( get_post_meta( $post_id, 'wpcm_stats', true ) );

		if ( is_array( $stats ) && array_key_exists( $team, $stats ) ) {

			if ( is_array( $stats[ $team ] ) && array_key_exists( $season, $stats[ $team ] ) ) {

				$output = $stats[ $team ][ $season ];
			}
		}

		return $output;
	}
}

if ( ! function_exists( 'get_wpcm_club_manual_stats' ) ) {
	/**
	 * Get manual club stats.
	 *
	 * @access public
	 *
	 * @param int|string|null $post_id Club ID.
	 * @param int|string|null $comp    Competition term ID.
	 * @param int|string|null $season  Season term ID.
	 *
	 * @return mixed $output
	 */
	function get_wpcm_club_manual_stats( $post_id = null, $comp = null, $season = null ) {

		$output = get_wpcm_club_stats_empty_row();

		if ( empty( $comp ) ) {
			$comp = 0;
		}
		if ( empty( $season ) ) {
			$season = 0;
		}

		$stats = maybe_unserialize( get_post_meta( $post_id, 'wpcm_stats', true ) );

		if ( is_array( $stats ) && array_key_exists( $comp, $stats ) ) {

			if ( is_array( $stats[ $comp ] ) && array_key_exists( $season, $stats[ $comp ] ) ) {

				$output = $stats[ $comp ][ $season ];
			}
		}

		return $output;
	}
}

if ( ! function_exists( 'get_wpcm_player_auto_stats' ) ) {
	/**
	 * Get auto player stats.
	 *
	 * @access public
	 *
	 * @param string $post_id
	 * @param string $team
	 * @param string $season_id
	 *
	 * @return mixed $output
	 */
	function get_wpcm_player_auto_stats( $post_id = null, $team = null, $season_id = null ) {

		$stats_labels = wpcm_get_preset_labels();

		$output = get_wpcm_player_stats_empty_row();

		$args = array(
			'post_type'  => 'wpcm_match',
			'tax_query'  => array(),
			'showposts'  => -1,
			'meta_query' => array_merge(
				array( 'relation' => 'AND' ),
				wpcm_played_competitive_match_meta_query()
			),
		);

		if ( isset( $team ) ) {
			$args['tax_query'][] = array(
				'taxonomy' => 'wpcm_team',
				'terms'    => $team,
				'field'    => 'term_id',
			);
		}

		if ( isset( $season_id ) ) {
			$args['tax_query'][] = array(
				'taxonomy' => 'wpcm_season',
				'terms'    => $season_id,
			);
		}

		$matches = get_posts( $args );

		foreach ( $matches as $match ) {

			$all_players = maybe_unserialize( get_post_meta( $match->ID, 'wpcm_players', true ) );

			if ( is_array( $all_players ) ) {

				unset( $all_players['subs_not_used'] );

				foreach ( $all_players as $players ) {

					if ( is_array( $players ) && array_key_exists( $post_id, $players ) ) {

						$stats = $players[ $post_id ];
						++$output['appearances'];

						foreach ( $stats as $key => $value ) {
							if ( array_key_exists( $key, $stats_labels ) ) {
								// Cleared inputs save '', a TypeError in PHP 8 arithmetic.
								$output[ $key ] += wpcm_stat_number( $value );
							}
						}
					}
				}
			}
		}

		return $output;
	}
}

/**
 * Get auto club stats.
 *
 * @access public
 * @param string $post_id
 * @param string $comp
 * @param string $season
 * @return mixed $output
 */
if ( ! function_exists( 'get_wpcm_club_auto_stats' ) ) {
	/**
	 * @param int $post_id
	 * @param int $comp
	 * @param int $season
	 * @param int $team
	 *
	 * @return array
	 */
	function get_wpcm_club_auto_stats( $post_id = null, $comp = null, $season = null, $team = null ) {

		if ( ! $post_id ) {
			global $post_id;
		}

		$output = get_wpcm_club_stats_empty_row();

		// Home matches first, then away matches (meta_key is switched below).
		$args = array(
			'post_type'  => 'wpcm_match',
			'meta_key'   => 'wpcm_home_club',
			'meta_value' => $post_id,
			'tax_query'  => array(),
			'showposts'  => -1,
		);

		if ( isset( $comp ) ) {
			$args['tax_query'][] = array(
				'taxonomy' => 'wpcm_comp',
				'terms'    => $comp,
				'field'    => 'term_id',
			);
		}

		if ( isset( $season ) ) {
			$args['tax_query'][] = array(
				'taxonomy' => 'wpcm_season',
				'terms'    => $season,
				'field'    => 'term_id',
			);
		}

		if ( isset( $team ) ) {
			$args['tax_query'][] = array(
				'taxonomy' => 'wpcm_team',
				'terms'    => $team,
				'field'    => 'term_id',
			);
		}

		$sport     = get_option( 'wpcm_sport' );
		$win_pts   = (int) get_option( 'wpcm_standings_win_points', 3 );
		$draw_pts  = (int) get_option( 'wpcm_standings_draw_points', 1 );
		$loss_pts  = (int) get_option( 'wpcm_standings_loss_points', 0 );
		$otw_pts   = (int) get_option( 'wpcm_standings_otw_points', 0 );
		$otl_pts   = (int) get_option( 'wpcm_standings_otl_points', 1 );
		$sides     = array(
			'home' => 'away',
			'away' => 'home',
		);
		$has_draws = array_key_exists( 'd', $output );
		$has_otw   = array_key_exists( 'otw', $output );
		$has_otl   = array_key_exists( 'otl', $output );
		$has_bonus = array_key_exists( 'b', $output );
		$has_gd    = array_key_exists( 'gd', $output );

		foreach ( $sides as $side => $opponent ) {

			$args['meta_key'] = 'wpcm_' . $side . '_club'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key

			$matches = get_posts( $args );

			foreach ( $matches as $match ) {

				$played    = (int) get_post_meta( $match->ID, 'wpcm_played', true );
				$friendly  = wpcm_is_friendly( $match->ID );
				$postponed = (int) get_post_meta( $match->ID, '_wpcm_postponed', true );
				$overtime  = (int) get_post_meta( $match->ID, 'wpcm_overtime', true );
				$walkover  = get_post_meta( $match->ID, '_wpcm_walkover', true );

				// Friendlies never count in a league table, walkover or not.
				if ( $friendly ) {
					continue;
				}

				if ( $played && ! $postponed ) {

					// Meta values are stored as typed in the result form, so cast
					// them: blank values are a TypeError in PHP 8 arithmetic.
					if ( 'cricket' === $sport ) {
						$runs   = maybe_unserialize( get_post_meta( $match->ID, '_wpcm_match_runs', true ) );
						$extras = maybe_unserialize( get_post_meta( $match->ID, '_wpcm_match_extras', true ) );
						$runs   = is_array( $runs ) ? $runs : array();
						$extras = is_array( $extras ) ? $extras : array();
						$f      = (int) wpcm_array_value( $runs, $side, 0 ) + (int) wpcm_array_value( $extras, $side, 0 );
						$a      = (int) wpcm_array_value( $runs, $opponent, 0 ) + (int) wpcm_array_value( $extras, $opponent, 0 );
					} else {
						$f = (int) get_post_meta( $match->ID, 'wpcm_' . $side . '_goals', true );
						$a = (int) get_post_meta( $match->ID, 'wpcm_' . $opponent . '_goals', true );
					}

					++$output['p'];

					if ( $f > $a ) {
						// Overtime results only go in OT columns when the sport has them.
						if ( $overtime && $has_otw ) {
							++$output['otw'];
							$output['pts'] += $otw_pts;
						} else {
							++$output['w'];
							$output['pts'] += $win_pts;
						}
					} elseif ( $f < $a ) {
						if ( $overtime && $has_otl ) {
							++$output['otl'];
							$output['pts'] += $otl_pts;
						} else {
							++$output['l'];
							$output['pts'] += $loss_pts;
						}
					} elseif ( $has_draws ) {
						++$output['d'];
						$output['pts'] += $draw_pts;
					}

					$output['f'] += $f;
					$output['a'] += $a;
					if ( $has_gd ) {
						$output['gd'] += $f - $a;
					}
					if ( $has_bonus ) {
						$bonus          = (int) get_post_meta( $match->ID, 'wpcm_' . $side . '_bonus', true );
						$output['b']   += $bonus;
						$output['pts'] += $bonus;
					}
				}

				if ( $postponed && $side . '_win' === $walkover ) {
					++$output['p'];
					++$output['w'];
					$output['pts'] += $win_pts;
				} elseif ( $postponed && $opponent . '_win' === $walkover ) {
					++$output['p'];
					++$output['l'];
					$output['pts'] += $loss_pts;
				}
			}
		}

		return $output;
	}
}

if ( ! function_exists( 'get_wpcm_player_stats' ) ) {

	/**
	 * Get total player stats.
	 *
	 * @param WP_Post|int|null $post Player post object or ID.
	 *
	 * @return array
	 */
	function get_wpcm_player_stats( $post = null ) {

		if ( ! $post ) {
			global $post;
		}

		$post_id = ( $post instanceof WP_Post ) ? $post->ID : $post;

		$output  = array();
		$teams   = wp_get_object_terms( $post_id, 'wpcm_team', array( 'orderby' => 'tax_position' ) );
		$seasons = wp_get_object_terms( $post_id, 'wpcm_season', array( 'orderby' => 'tax_position' ) );

		// isolated team stats
		if ( is_array( $teams ) ) {

			foreach ( $teams as $team ) {

				// combined season stats per team
				$stats                       = get_wpcm_player_auto_stats( $post_id, $team->term_id, null );
				$output[ $team->term_id ][0] = array(
					'auto'  => $stats,
					'total' => $stats,
				);

				// isolated season stats per team
				if ( is_array( $seasons ) ) {

					foreach ( $seasons as $season ) {

						$stats                                        = get_wpcm_player_auto_stats( $post_id, $team->term_id, $season->term_id );
						$output[ $team->term_id ][ $season->term_id ] = array(
							'auto'  => $stats,
							'total' => $stats,
						);
					}
				}
			}
		}

		// combined season stats for combined team
		$stats        = get_wpcm_player_auto_stats( $post_id );
		$manual_stats = get_wpcm_player_manual_stats( $post_id );
		$output[0][0] = array(
			'auto'   => $stats,
			'total'  => $stats,
			'manual' => $manual_stats,
		);

		// isolated season stats for combined team
		if ( is_array( $seasons ) ) {

			foreach ( $seasons as $season ) {

				$stats                         = get_wpcm_player_auto_stats( $post_id, null, $season->term_id );
				$output[0][ $season->term_id ] = array(
					'auto'  => $stats,
					'total' => $stats,
				);
			}
		}

		// manual stats
		$manual_stats = (array) maybe_unserialize( get_post_meta( $post_id, 'wpcm_stats', true ) );

		if ( is_array( $manual_stats ) ) {

			foreach ( $manual_stats as $team_key => $team_val ) {

				if ( is_array( $team_val ) && array_key_exists( $team_key, $output ) ) {

					foreach ( $team_val as $season_key => $season_val ) {

						if ( is_array( $season_val ) && array_key_exists( $season_key, $output[ $team_key ] ) ) {

							$output[ $team_key ][ $season_key ]['manual'] = $season_val;

							foreach ( $output[ $team_key ][ $season_key ]['total'] as $index_key => &$index_val ) {

								if ( array_key_exists( $index_key, $season_val ) ) {

									$index_val += wpcm_stat_number( $season_val[ $index_key ] );
								}
							}
						}
					}
				}
			}
		}

		return $output;
	}

}

if ( ! function_exists( 'get_wpcm_club_stats' ) ) {
	/**
	 * Get club stats.
	 *
	 * @param WP_Post $post
	 *
	 * @return array
	 */
	function get_wpcm_club_stats( $post = null ) {

		if ( ! $post ) {
			global $post;
		}

		$output  = array();
		$comps   = wp_get_object_terms( $post->ID, 'wpcm_comp' );
		$seasons = wp_get_object_terms( $post->ID, 'wpcm_season' );

		// isolated competition stats
		if ( is_array( $comps ) ) {

			foreach ( $comps as $comp ) {

				// combined season stats per competition
				$stats                       = get_wpcm_club_auto_stats( $post->ID, $comp->term_id, null );
				$output[ $comp->term_id ][0] = array(
					'auto'  => $stats,
					'total' => $stats,
				);

				// isolated season stats per competition
				if ( is_array( $seasons ) ) {

					foreach ( $seasons as $season ) {

						$stats                                        = get_wpcm_club_auto_stats( $post->ID, $comp->term_id, $season->term_id );
						$output[ $comp->term_id ][ $season->term_id ] = array(
							'auto'  => $stats,
							'total' => $stats,
						);
					}
				}
			}
		}

		// combined season stats for combined competitions
		$stats        = get_wpcm_club_auto_stats( $post->ID );
		$output[0][0] = array(
			'auto'  => $stats,
			'total' => $stats,
		);

		// isolated season stats for combined competitions
		if ( is_array( $seasons ) ) {

			foreach ( $seasons as $season ) {

				$stats                         = get_wpcm_club_auto_stats( $post->ID, null, $season->term_id );
				$output[0][ $season->term_id ] = array(
					'auto'  => $stats,
					'total' => $stats,
				);
			}
		}

		// manual stats
		$stats = (array) maybe_unserialize( get_post_meta( $post->ID, 'wpcm_stats', true ) );

		if ( is_array( $stats ) ) {

			foreach ( $stats as $comp_key => $comp_val ) {

				if ( is_array( $comp_val ) && array_key_exists( $comp_key, $output ) ) {

					foreach ( $comp_val as $season_key => $season_val ) {

						if ( is_array( $season_val ) && array_key_exists( $season_key, $output[ $comp_key ] ) ) {

							$output[ $comp_key ][ $season_key ]['manual'] = $season_val;

							foreach ( $output[ $comp_key ][ $season_key ]['total'] as $index_key => &$index_val ) {

								if ( array_key_exists( $index_key, $season_val ) ) {

									$index_val += wpcm_stat_number( $season_val[ $index_key ] );
								}
							}
						}
					}
				}
			}
		}

		return $output;
	}
}

/**
 * Get player subtitute appearances.
 *
 * @access public
 *
 * @param int $id
 * @param int $season
 * @param int $team
 *
 * @return int $total_subs
 */
function get_player_subs_total( $id = null, $season = null, $team = null ) {

	// convert atts to something more useful
	if ( $season <= 0 ) {
		$season = null;
	}
	if ( $team <= 0 ) {
		$team = null;
	}

	$default_club = get_option( 'wpcm_default_club' );

	// get results
	$query_args               = array(
		'tax_query'      => array(),
		'numberposts'    => -1,
		'order'          => 'ASC',
		'orderby'        => 'post_date',
		'post_type'      => 'wpcm_match',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
	);
	// Count the same matches as appearances: played, competitive, not postponed.
	$query_args['meta_query'] = array_merge(
		array(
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
		),
		wpcm_played_competitive_match_meta_query()
	);
	if ( isset( $season ) ) {
		$query_args['tax_query'][] = array(
			'taxonomy' => 'wpcm_season',
			'terms'    => $season,
			'field'    => 'term_id',
		);
	}
	if ( isset( $team ) ) {
		$query_args['tax_query'][] = array(
			'taxonomy' => 'wpcm_team',
			'terms'    => $team,
			'field'    => 'term_id',
		);
	}

	$matches = get_posts( $query_args );

	$size = count( $matches );

	$total_subs = 0;

	if ( $size > 0 ) {

		foreach ( $matches as $match ) {

			$player = maybe_unserialize( get_post_meta( $match->ID, 'wpcm_players', true ) );

			if ( is_array( $player ) && array_key_exists( 'subs', $player ) && is_array( $player['subs'] ) && array_key_exists( $id, $player['subs'] ) && ! empty( $player['subs'][ $id ]['checked'] ) ) {

				++$total_subs;

			}
		}
	}

	return $total_subs;
}

if ( ! function_exists( 'get_wpcm_stats_value' ) ) {
	/**
	 * Match player subs dropdown.
	 *
	 * @param array  $stats
	 * @param string $type
	 * @param string $index
	 *
	 * @return float|int
	 */
	function get_wpcm_stats_value( $stats = array(), $type = 'manual', $index = 'goals' ) {

		if ( is_array( $stats ) ) {

			if ( array_key_exists( $type, $stats ) && is_array( $stats[ $type ] ) ) {

				if ( array_key_exists( $index, $stats[ $type ] ) ) {

					return (float) $stats[ $type ][ $index ];
				}
			}
		}

		return 0;
	}
}

if ( ! function_exists( 'wpcm_stats_value' ) ) {
	/**
	 * Get the value of the stats.
	 *
	 * @param array  $stats
	 * @param string $type
	 * @param string $index
	 *
	 * @return void
	 */
	function wpcm_stats_value( $stats, $type, $index ) {

		echo esc_html( get_wpcm_stats_value( $stats, $type, $index ) );
	}
}

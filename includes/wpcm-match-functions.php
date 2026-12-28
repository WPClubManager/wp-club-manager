<?php
/**
 * WPClubManager Match Functions.
 *
 * Functions for matches.
 *
 * @author      ClubPress
 * @category    Core
 * @package     WPClubManager/Functions
 * @version     2.0.8
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}


/**
 * Generate title
 *
 * @param string $title
 * @param int    $id
 *
 * @return mixed|string
 */
function match_title( $title, $id = null ) {
	if ( get_post_type( $id ) === 'wpcm_match' ) {

		$default_club = get_default_club();
		$title_format = get_match_title_format();
		$separator    = get_option( 'wpcm_match_clubs_separator' );
		$home_id      = (int) get_post_meta( $id, 'wpcm_home_club', true );
		$away_id      = (int) get_post_meta( $id, 'wpcm_away_club', true );
		$home_club    = get_post( $home_id );

		if ( ! $away_id ) {
			$title = $home_club ? $home_club->post_title : $title;
			return $title;
		}

		$away_club = get_post( $away_id );
		if ( ! $home_club || ! $away_club ) {
			// A club has been deleted: keep whichever name is still available.
			if ( $home_club ) {
				return $home_club->post_title;
			}
			return $away_club ? $away_club->post_title : $title;
		}

		if ( '%home% vs %away%' === $title_format ) {
			$side1 = $home_club->post_title;
			$side2 = $away_club->post_title;
		} else {
			$side1 = $away_club->post_title;
			$side2 = $home_club->post_title;
		}

		$title = $side1 . ' ' . $separator . ' ' . $side2;
	}
	return $title;
}
add_filter( 'the_title', 'match_title', 10, 2 );

/**
 * Generate match title
 *
 * @param string $title
 *
 * @return mixed|string
 */
function match_wp_title( $title ) {
	if ( get_post_type() === 'wpcm_match' ) {

		$id    = get_the_ID();
		$title = match_title( $title, $id ) . ' | ' . get_the_date() . ' | ';
	}
	return $title;
}
add_filter( 'wp_title', 'match_wp_title', 10, 2 );

if ( ! function_exists( 'wpcm_match_post_input' ) ) {
	/**
	 * Read and filter a submitted match form field.
	 *
	 * Behaves like filter_input( INPUT_POST, ... ) but reads from $_POST, so the
	 * match meta box save handlers can be exercised by tests and by code that
	 * builds the request programmatically. Callers must verify the nonce first.
	 *
	 * @since 2.4.1
	 *
	 * @param string    $key     Field name.
	 * @param int       $filter  Filter ID, as for filter_var().
	 * @param array|int $options Filter flags or options, as for filter_var().
	 *
	 * @return mixed Null when the field is missing, false when the filter fails, the filtered value otherwise.
	 */
	function wpcm_match_post_input( $key, $filter = FILTER_DEFAULT, $options = 0 ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! isset( $_POST[ $key ] ) ) {
			return null;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return filter_var( wp_unslash( $_POST[ $key ] ), $filter, $options );
	}
}

/**
 * Whether a stored wpcm_friendly value marks a friendly.
 *
 * The match edit screen saves "yes" and quick edit saves "1", so any value
 * other than empty or "0" counts as a friendly.
 *
 * @param mixed $value Stored wpcm_friendly meta value.
 * @return bool
 */
function wpcm_is_friendly_value( $value ) {
	return '' !== (string) $value && '0' !== (string) $value;
}

/**
 * Whether a match is a friendly.
 *
 * @param int $match_id Match post ID.
 * @return bool
 */
function wpcm_is_friendly( $match_id ) {
	return wpcm_is_friendly_value( get_post_meta( $match_id, 'wpcm_friendly', true ) );
}

/**
 * Meta query clauses that select competitive matches that were played:
 * result entered, not a friendly, not postponed.
 *
 * Player appearances and substitute appearances both use these, so the two
 * totals always count the same matches.
 *
 * @return array List of meta_query clauses, to be combined with relation AND.
 */
function wpcm_played_competitive_match_meta_query() {
	return array(
		// Only played matches.
		array(
			'key'   => 'wpcm_played',
			'value' => '1',
		),
		// Not a friendly. Matches without the meta (e.g. CSV imports) count as competitive.
		array(
			'relation' => 'OR',
			array(
				'key'     => 'wpcm_friendly',
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => 'wpcm_friendly',
				'value'   => array( '', '0' ),
				'compare' => 'IN',
			),
		),
		// Not postponed.
		array(
			'relation' => 'OR',
			array(
				'key'     => '_wpcm_postponed',
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => '_wpcm_postponed',
				'value'   => '1',
				'compare' => '!=',
			),
		),
	);
}

/**
 * Save ajax menu_order sortable
 *
 * @access public
 * @since 1.1.9
 */
function wpcm_match_players_item_order() {
	$nonce = wpcm_match_post_input( 'wpcm_nonce', FILTER_UNSAFE_RAW );
	if ( ! isset( $nonce ) || ! wp_verify_nonce( sanitize_text_field( $nonce ), 'wpclubmanager_save_data' ) ) {
		wp_die( 'Permissions check failed' );
	}

	if ( ! current_user_can( 'edit_wpcm_matchs' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown
		wp_die( 'Permissions check failed' );
	}

	global $wpdb;

	$ids = wpcm_match_post_input( 'order', FILTER_UNSAFE_RAW );
	$ids = sanitize_text_field( (string) $ids );

	$order   = array_map( 'intval', explode( ',', $ids ) );
	$counter = 0;
	foreach ( $order as $item_id ) {
		// Only players are sorted from the match screen; leave every other post alone.
		if ( $item_id <= 0 || 'wpcm_player' !== get_post_type( $item_id ) ) {
			continue;
		}
		$wpdb->update( $wpdb->posts, array( 'menu_order' => $counter ), array( 'ID' => $item_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		clean_post_cache( $item_id );
		++$counter;
	}
	wp_die( '1' );
}
add_action( 'wp_ajax_item_sort', 'wpcm_match_players_item_order' );

/**
 * Get a cricket match's score: each side's runs plus extras.
 *
 * The goals keys can't be used for cricket. The edit screen doesn't save them, and the importer
 * and quick edit save them without extras.
 *
 * @param int $post Match ID.
 * @return float[] Home and away totals. A missing or blank value counts as 0.
 */
function wpcm_get_cricket_score( $post ) {

	$runs   = (array) maybe_unserialize( get_post_meta( $post, '_wpcm_match_runs', true ) );
	$extras = (array) maybe_unserialize( get_post_meta( $post, '_wpcm_match_extras', true ) );

	return array(
		'home' => (float) wpcm_array_value( $runs, 'home', 0 ) + (float) wpcm_array_value( $extras, 'home', 0 ),
		'away' => (float) wpcm_array_value( $runs, 'away', 0 ) + (float) wpcm_array_value( $extras, 'away', 0 ),
	);
}

/**
 * Get the score that decides a match in head-to-head records.
 *
 * Cricket uses runs plus extras. Matches imported before runs were stored only have goals, and
 * updating one on the edit screen used to store 0-0 runs and extras, so those use the goals.
 *
 * @param int $post Match ID.
 * @return array Home and away scores.
 */
function wpcm_get_head_to_head_score( $post ) {

	$goals = array(
		'home' => get_post_meta( $post, 'wpcm_home_goals', true ),
		'away' => get_post_meta( $post, 'wpcm_away_goals', true ),
	);

	if ( 'cricket' !== get_option( 'wpcm_sport' ) || ! is_array( maybe_unserialize( get_post_meta( $post, '_wpcm_match_runs', true ) ) ) ) {
		return $goals;
	}

	$score     = wpcm_get_cricket_score( $post );
	$no_score  = ! $score['home'] && ! $score['away'];
	$has_goals = (float) $goals['home'] || (float) $goals['away'];

	return $no_score && $has_goals ? $goals : $score;
}

/**
 * Get match outcome - win, loss or draw.
 *
 * @access public
 * @param int $post
 * @return string $outcome
 * @since 1.4.0
 */
function wpcm_get_match_outcome( $post ) {

	$club      = (int) get_default_club();
	$home_club = (int) get_post_meta( $post, 'wpcm_home_club', true );
	$away_id   = (int) get_post_meta( $post, 'wpcm_away_club', true );
	$walkover  = get_post_meta( $post, '_wpcm_walkover', true );
	$postponed = get_post_meta( $post, '_wpcm_postponed', true );

	if ( ! $away_id ) {
		if ( $postponed ) {
			if ( '' !== $walkover ) {
				if ( $club === $home_club ) {
					return ( 'home_win' === $walkover ) ? 'win' : 'loss';
				}
				return ( 'away_win' === $walkover ) ? 'win' : 'loss';
			}
			return 'postponed';
		}
		if ( ! wpcm_is_team_sport() ) {
			$played = get_post_meta( $post, 'wpcm_played', true );
			return $played ? 'win' : '';
		}
		return '';
	}

	if ( get_option( 'wpcm_sport' ) !== 'cricket' ) {
		$home_goals = get_post_meta( $post, 'wpcm_home_goals', true );
		$away_goals = get_post_meta( $post, 'wpcm_away_goals', true );
		if ( get_post_meta( $post, 'wpcm_shootout', true ) ) {
			// Only soccer records a separate shootout score. Hockey and handball
			// include the shootout in the final score, so fall back to it.
			$home_shootout = get_post_meta( $post, '_wpcm_home_shootout_goals', true );
			$away_shootout = get_post_meta( $post, '_wpcm_away_shootout_goals', true );
			if ( '' !== $home_shootout && '' !== $away_shootout ) {
				$home_goals = $home_shootout;
				$away_goals = $away_shootout;
			}
		}
	} else {
		$score      = wpcm_get_cricket_score( $post );
		$home_goals = $score['home'];
		$away_goals = $score['away'];
	}
	$outcome = 'postponed';
	if ( $postponed ) {
		if ( '' !== $walkover ) {
			if ( $club === $home_club ) {
				if ( 'home_win' === $walkover ) {
					$outcome = 'win';
				} elseif ( 'away_win' === $walkover ) {
					$outcome = 'loss';
				}
			} elseif ( 'home_win' === $walkover ) {
					$outcome = 'loss';
			} elseif ( 'away_win' === $walkover ) {
				$outcome = 'win';
			}
		} else {
			$outcome = 'postponed';
		}
	} else {
		if ( $home_goals === $away_goals ) {
			$outcome = 'draw';
		}
		if ( $club === $home_club ) {
			if ( $home_goals > $away_goals ) {
				$outcome = 'win';
			}
			if ( $home_goals < $away_goals ) {
				$outcome = 'loss';
			}
		} else {
			if ( $home_goals > $away_goals ) {
				$outcome = 'loss';
			}
			if ( $home_goals < $away_goals ) {
				$outcome = 'win';
			}
		}
	}

	return $outcome;
}

if ( ! function_exists( 'wpcm_get_match_result' ) ) {
	/**
	 * Get match result.
	 *
	 * @access public
	 *
	 * @param int $post
	 *
	 * @return array $result
	 * @since  1.4.6
	 */
	function wpcm_get_match_result( $post ) {

		$sport      = get_option( 'wpcm_sport' );
		$format     = get_match_title_format();
		$hide       = get_option( 'wpcm_hide_scores' );
		$delimiter  = get_option( 'wpcm_match_goals_delimiter' );
		$played     = get_post_meta( $post, 'wpcm_played', true );
		$postponed  = get_post_meta( $post, '_wpcm_postponed', true );
		$walkover   = get_post_meta( $post, '_wpcm_walkover', true );
		$home_goals = get_post_meta( $post, 'wpcm_home_goals', true );
		$away_goals = get_post_meta( $post, 'wpcm_away_goals', true );
		$away_id    = (int) get_post_meta( $post, 'wpcm_away_club', true );

		if ( ! $away_id ) {
			if ( $postponed ) {
				if ( 'home_win' === $walkover ) {
					$side1 = _x( 'H', 'HW - home walkover', 'wp-club-manager' );
					$side2 = _x( 'W', 'HW - home walkover', 'wp-club-manager' );
				} elseif ( 'away_win' === $walkover ) {
					$side1 = _x( 'A', 'AW - away walkover', 'wp-club-manager' );
					$side2 = _x( 'W', 'AW - away walkover', 'wp-club-manager' );
				} else {
					$side1 = _x( 'P', 'Postponed', 'wp-club-manager' );
					$side2 = '';
				}
				$result = $side1;
			} elseif ( 'yes' === $hide && ! is_user_logged_in() ) {
				$result = ( $played ? __( 'x', 'wp-club-manager' ) : '' );
				$side1  = __( 'x', 'wp-club-manager' );
				$side2  = '';
			} else {
				$result = ( $played ? $home_goals : '' );
				$side1  = ( $played ? $home_goals : '' );
				$side2  = '';
			}

			return array( $result, $side1, $side2, $delimiter );
		}

		if ( 'gaelic' === $sport ) {
			$home_gaa_goals  = get_post_meta( $post, 'wpcm_home_gaa_goals', true );
			$home_gaa_points = get_post_meta( $post, 'wpcm_home_gaa_points', true );
			$away_gaa_goals  = get_post_meta( $post, 'wpcm_away_gaa_goals', true );
			$away_gaa_points = get_post_meta( $post, 'wpcm_away_gaa_points', true );
		}
		if ( 'cricket' === $sport ) {
			$defaults        = array(
				'home' => 0,
				'away' => 0,
			);
			$runs            = array_merge( $defaults, (array) maybe_unserialize( get_post_meta( $post, '_wpcm_match_runs', true ) ) );
			$extras          = array_merge( $defaults, (array) maybe_unserialize( get_post_meta( $post, '_wpcm_match_extras', true ) ) );
			$wickets         = (array) maybe_unserialize( get_post_meta( $post, '_wpcm_match_wickets', true ) );
			// Show no wicket count when none was recorded (imported matches) or the side was all out.
			$home_wickets    = (string) wpcm_array_value( $wickets, 'home', '' );
			$home_wickets    = in_array( $home_wickets, array( '', '10' ), true ) ? '' : '/' . $home_wickets;
			$away_wickets    = (string) wpcm_array_value( $wickets, 'away', '' );
			$away_wickets    = in_array( $away_wickets, array( '', '10' ), true ) ? '' : '/' . $away_wickets;
			$cricket_outcome = get_post_meta( $post, '_wpcm_cricket_outcome', true );
			$outcome1        = '';
			$outcome2        = '';
			if ( is_array( $cricket_outcome ) ) {
				$cricket_outcome = array_pad( $cricket_outcome, 3, '' );
				if ( 'won_by' === $cricket_outcome[0] ) {
					$outcome1 = __( 'Won by', 'wp-club-manager' );
				} elseif ( 'lost_by' === $cricket_outcome[0] ) {
					$outcome1 = __( 'Lost by', 'wp-club-manager' );
				} elseif ( 'drawn' === $cricket_outcome[0] ) {
					$outcome1 = __( 'Match Drawn', 'wp-club-manager' );
				}
				if ( 'runs' === $cricket_outcome[2] ) {
					$outcome2 = __( 'runs', 'wp-club-manager' );
				} elseif ( 'wickets' === $cricket_outcome[2] ) {
					$outcome2 = __( 'wickets', 'wp-club-manager' );
				} elseif ( 'innings' === $cricket_outcome[2] ) {
					$outcome2 = __( 'innings', 'wp-club-manager' );
				}
				$outcome = trim( $outcome1 . ' ' . $cricket_outcome[1] . ' ' . $outcome2 );
			} else {
				$outcome = '';
			}
		}

		if ( $postponed ) {
			if ( 'home_win' === $walkover ) {
				$result = _x( 'H', 'HW - home walkover', 'wp-club-manager' ) . ' ' . $delimiter . ' ' . _x( 'W', 'HW - home walkover', 'wp-club-manager' );
				$side1  = _x( 'H', 'HW - home walkover', 'wp-club-manager' );
				$side2  = _x( 'W', 'HW - home walkover', 'wp-club-manager' );
			} elseif ( 'away_win' === $walkover ) {
				$result = _x( 'A', 'AW - away walkover', 'wp-club-manager' ) . ' ' . $delimiter . ' ' . _x( 'W', 'AW - away walkover', 'wp-club-manager' );
				$side1  = _x( 'A', 'AW - away walkover', 'wp-club-manager' );
				$side2  = _x( 'W', 'AW - away walkover', 'wp-club-manager' );
			} else {
				$result = _x( 'P', 'Postponed', 'wp-club-manager' ) . ' ' . $delimiter . ' ' . _x( 'P', 'Postponed', 'wp-club-manager' );
				$side1  = _x( 'P', 'Postponed', 'wp-club-manager' );
				$side2  = _x( 'P', 'Postponed', 'wp-club-manager' );
			}
		} elseif ( 'yes' === $hide && ! is_user_logged_in() ) {
			$result = ( $played ? __( 'x', 'wp-club-manager' ) . ' ' . $delimiter . ' ' . __( 'x', 'wp-club-manager' ) : '' );
			$side1  = __( 'x', 'wp-club-manager' );
			$side2  = __( 'x', 'wp-club-manager' );
		} elseif ( '%home% vs %away%' === $format ) {
			if ( 'gaelic' === $sport ) {
				$result = ( $played ? $home_gaa_goals . '-' . $home_gaa_points . ' ' . $delimiter . ' ' . $away_gaa_goals . '-' . $away_gaa_points : '' );
				$side1  = ( $played ? $home_gaa_goals . '-' . $home_gaa_points : '-' );
				$side2  = ( $played ? $away_gaa_goals . '-' . $away_gaa_points : '-' );

			} elseif ( 'cricket' === $sport ) {

				$home_score = (int) $runs['home'] + (int) $extras['home'];
				$away_score = (int) $runs['away'] + (int) $extras['away'];

				$result = ( $played ? $outcome : '' );
				$side1  = ( $played ? $home_score . $home_wickets : '-' );
				$side2  = ( $played ? $away_score . $away_wickets : '-' );

			} else {

				$result = ( $played ? $home_goals . ' ' . $delimiter . ' ' . $away_goals : '' );
				$side1  = ( $played ? $home_goals : '' );
				$side2  = ( $played ? $away_goals : '' );

			}
		} elseif ( 'gaelic' === $sport ) {

				$result = ( $played ? $away_gaa_goals . '-' . $away_gaa_points . ' ' . $delimiter . ' ' . $home_gaa_goals . '-' . $home_gaa_points : '' );
				$side1  = ( $played ? $away_gaa_goals . '-' . $away_gaa_points : '-' );
				$side2  = ( $played ? $home_gaa_goals . '-' . $home_gaa_points : '-' );

		} elseif ( 'cricket' === $sport ) {

			$home_score = (int) $runs['home'] + (int) $extras['home'];
			$away_score = (int) $runs['away'] + (int) $extras['away'];

			$result = ( $played ? $outcome : '' );
			$side1  = ( $played ? $away_score . $away_wickets : '-' );
			$side2  = ( $played ? $home_score . $home_wickets : '-' );

		} else {

			$result = ( $played ? $away_goals . ' ' . $delimiter . ' ' . $home_goals : '' );
			$side1  = ( $played ? $away_goals : '' );
			$side2  = ( $played ? $home_goals : '' );
		}

		return array( $result, $side1, $side2, $delimiter );
	}
}

/**
 * Get match competition.
 *
 * @access public
 * @param int $post
 * @return array
 * @since 1.4.0
 */
function wpcm_get_match_comp( $post ) {

	$competitions = get_the_terms( $post, 'wpcm_comp' );
	$status       = get_post_meta( $post, 'wpcm_comp_status', true );
	$comp         = '';
	$label        = '';

	if ( is_array( $competitions ) ) {
		// Use the first competition for both the name and the label.
		$competition      = reset( $competitions );
		$comp             = $competition->name;
		$t_id             = $competition->term_id;
		$competition_meta = get_option( "taxonomy_term_$t_id" );
		if ( is_array( $competition_meta ) && ! empty( $competition_meta['wpcm_comp_label'] ) ) {
			$label = $competition_meta['wpcm_comp_label'];
		} else {
			$label = $comp;
		}
	}

	return array( $comp, $label, $status );
}

/**
 * Get match team.
 *
 * @access public
 *
 * @param int $post
 *
 * @return array
 * @since  1.4.0
 */
function wpcm_get_match_team( $post ) {

	$teams = get_the_terms( $post, 'wpcm_team' );

	if ( is_array( $teams ) ) {
		foreach ( $teams as $team ) {
			$name      = $team->name;
			$team      = reset( $teams );
			$t_id      = $team->term_id;
			$team_meta = get_option( "taxonomy_term_$t_id" );
			if ( is_array( $team_meta ) && ! empty( $team_meta['wpcm_team_label'] ) ) {
				$label = $team_meta['wpcm_team_label'];
			} else {
				$label = $name;
			}
		}
	} else {
		$name  = '';
		$label = '';
	}

	return array( $name, $label );
}

/**
 * Get match team names.
 *
 * @access public
 *
 * @param int  $post
 * @param bool $abbr
 *
 * @return array $side1 $side2
 * @since  2.1.0
 */
function wpcm_get_match_clubs( $post, $abbr = false ) {

	$format    = get_match_title_format();
	$home_club = get_post_meta( $post, 'wpcm_home_club', true );
	$away_club = get_post_meta( $post, 'wpcm_away_club', true );

	if ( ! $away_club ) {
		if ( false === $abbr ) {
			$side1 = wpcm_get_team_name( $home_club, $post );
		} else {
			$side1 = get_club_abbreviation( $home_club );
		}
		return array( $side1, '' );
	}

	if ( false === $abbr ) {
		if ( '%home% vs %away%' === $format ) {
			$side1 = wpcm_get_team_name( $home_club, $post );
			$side2 = wpcm_get_team_name( $away_club, $post );
		} else {
			$side1 = wpcm_get_team_name( $away_club, $post );
			$side2 = wpcm_get_team_name( $home_club, $post );
		}
	} elseif ( '%home% vs %away%' === $format ) {
			$side1 = get_club_abbreviation( $home_club );
			$side2 = get_club_abbreviation( $away_club );
	} else {
		$side1 = get_club_abbreviation( $away_club );
		$side2 = get_club_abbreviation( $home_club );
	}

	return array( $side1, $side2 );
}

/**
 * Get match opponents.
 *
 * @access public
 *
 * @param int  $post
 * @param bool $abbr
 *
 * @return string $opponent
 * @since  2.1.0
 */
function wpcm_get_match_opponents( $post, $abbr = false ) {

	$club      = get_default_club();
	$home_club = get_post_meta( $post, 'wpcm_home_club', true );
	$away_club = get_post_meta( $post, 'wpcm_away_club', true );
	$opponent  = '';

	if ( ! $away_club ) {
		return $opponent;
	}

	// The option may hold an integer (setup wizard) or a string (settings page).
	$club    = (int) $club;
	$is_home = $club && (int) $home_club === $club;
	$is_away = $club && (int) $away_club === $club;

	if ( false === $abbr ) {
		if ( $is_home ) {
			$opponent = get_the_title( $away_club, true );
		} elseif ( $is_away ) {
			$opponent = get_the_title( $home_club, true );
		}
	} elseif ( $is_home ) {
			$opponent = get_club_abbreviation( $away_club );
	} elseif ( $is_away ) {
		$opponent = get_club_abbreviation( $home_club );
	}

	return $opponent;
}

/**
 * Get match club badges.
 *
 * @access public
 *
 * @param int         $post
 * @param null|string $size
 * @param null|array  $args
 *
 * @return array $home_badge $away_badge
 * @since  1.4.0
 */
function wpcm_get_match_badges( $post, $size = null, $args = null ) {

	$format    = get_match_title_format();
	$home_club = get_post_meta( $post, 'wpcm_home_club', true );
	$away_club = get_post_meta( $post, 'wpcm_away_club', true );

	if ( ! $away_club ) {
		if ( has_post_thumbnail( $home_club ) ) {
			$badge1 = get_the_post_thumbnail( $home_club, $size, $args );
		} else {
			$badge1 = wpcm_crest_placeholder_img( $size );
		}
		return array( $badge1, '' );
	}

	if ( '%home% vs %away%' === $format ) {
		if ( has_post_thumbnail( $home_club ) ) {
			$badge1 = get_the_post_thumbnail( $home_club, $size, $args );
		} else {
			$badge1 = wpcm_crest_placeholder_img( $size );
		}
		if ( has_post_thumbnail( $away_club ) ) {
			$badge2 = get_the_post_thumbnail( $away_club, $size, $args );
		} else {
			$badge2 = wpcm_crest_placeholder_img( $size );
		}
	} else {
		if ( has_post_thumbnail( $away_club ) ) {
			$badge1 = get_the_post_thumbnail( $away_club, $size, $args );
		} else {
			$badge1 = wpcm_crest_placeholder_img( $size );
		}
		if ( has_post_thumbnail( $home_club ) ) {
			$badge2 = get_the_post_thumbnail( $home_club, $size, $args );
		} else {
			$badge2 = wpcm_crest_placeholder_img( $size );
		}
	}

	return array( $badge1, $badge2 );
}

/**
 * Get match venue.
 *
 * @access public
 * @param int $post
 * @return array{name: string|null, id: int|null, description: string|null, address: string|null, capacity: string|null, status: string} $venue
 * @since 1.4.6
 */
function wpcm_get_match_venue( $post ) {

	$club      = get_default_club();
	$venues    = get_the_terms( $post, 'wpcm_venue' );
	$neutral   = get_post_meta( $post, 'wpcm_neutral', true );
	$home_club = get_post_meta( $post, 'wpcm_home_club', true );

	$venue_info = array(
		'name'        => null,
		'id'          => null,
		'description' => null,
		'address'     => null,
		'capacity'    => null,
	);

	if ( is_array( $venues ) ) {
		$venue                     = reset( $venues );
		$venue_info['name']        = $venue->name;
		$venue_info['id']          = $venue->term_id;
		$venue_info['description'] = $venue->description;
		$venue_meta                = get_option( 'taxonomy_term_' . $venue_info['id'] . '' );
		if ( is_array( $venue_meta ) ) {
			$venue_info['address']  = isset( $venue_meta['wpcm_address'] ) ? $venue_meta['wpcm_address'] : null;
			$venue_info['capacity'] = isset( $venue_meta['wpcm_capacity'] ) ? $venue_meta['wpcm_capacity'] : null;
		}
	}

	if ( $neutral ) {
		$venue_info['status'] = _x( 'N', 'Neutral ground', 'wp-club-manager' );
	} elseif ( $club && (int) $club === (int) $home_club ) {
			$venue_info['status'] = _x( 'H', 'Home ground', 'wp-club-manager' );
	} else {
		$venue_info['status'] = _x( 'A', 'Away ground', 'wp-club-manager' );
	}

	return $venue_info;
}

/**
 * Get match player stats.
 *
 * @access public
 * @param string $post_id
 * @return mixed $players
 */
if ( ! function_exists( 'get_wpcm_match_player_stats' ) ) {
	/**
	 * @param int|null $post_id
	 *
	 * @return mixed
	 */
	function get_wpcm_match_player_stats( $post_id = null ) {

		if ( ! $post_id ) {
			global $post_id;
		}

		$players = maybe_unserialize( get_post_meta( $post_id, 'wpcm_players', true ) );
		$output  = array();

		if ( is_array( $players ) ) :

			foreach ( $players as $id => $stats ) :

				if ( ! empty( $stats['checked'] ) ) {

					$output[ $id ] = $stats;
				}
			endforeach;
		endif;

		return $players;
	}
}

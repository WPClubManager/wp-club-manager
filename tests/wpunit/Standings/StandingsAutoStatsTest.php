<?php
/**
 * League table computation from match results: get_wpcm_club_auto_stats().
 */

require_once __DIR__ . '/StandingsTestCase.php';

class StandingsAutoStatsTest extends StandingsTestCase {

	/** @var int */
	private $home;

	/** @var int */
	private $away;

	public function _setUp() {
		parent::_setUp();
		$this->home = $this->make_club( 'Auto Home' );
		$this->away = $this->make_club( 'Auto Away' );
	}

	/**
	 * @param int $club Club ID.
	 * @return array
	 */
	private function stats( $club ) {
		return get_wpcm_club_auto_stats( $club, $this->comp_id, $this->season_id );
	}

	// -------------------------------------------------------------------
	// Core W/D/L/F/A/GD/Pts
	// -------------------------------------------------------------------

	public function test_empty_row_when_club_has_no_matches() {
		$this->assertSame(
			array( 'p' => 0, 'w' => 0, 'd' => 0, 'l' => 0, 'f' => 0, 'a' => 0, 'gd' => 0, 'pts' => 0 ),
			$this->stats( $this->home )
		);
	}

	public function test_full_row_for_home_and_away_side_of_a_win() {
		$this->make_match( $this->home, $this->away, '3', '1' );

		$home = $this->stats( $this->home );
		$away = $this->stats( $this->away );

		$this->assertEquals( array( 'p' => 1, 'w' => 1, 'd' => 0, 'l' => 0, 'f' => 3, 'a' => 1, 'gd' => 2, 'pts' => 3 ), $home );
		$this->assertEquals( array( 'p' => 1, 'w' => 0, 'd' => 0, 'l' => 1, 'f' => 1, 'a' => 3, 'gd' => -2, 'pts' => 0 ), $away );
	}

	public function test_away_win_credits_away_club() {
		$this->make_match( $this->home, $this->away, '0', '2' );

		$this->assertEquals( 1, $this->stats( $this->away )['w'] );
		$this->assertEquals( 3, $this->stats( $this->away )['pts'] );
		$this->assertEquals( 1, $this->stats( $this->home )['l'] );
	}

	public function test_draw_both_sides() {
		$this->make_match( $this->home, $this->away, '2', '2' );

		foreach ( array( $this->home, $this->away ) as $club ) {
			$row = $this->stats( $club );
			$this->assertEquals( 1, $row['d'] );
			$this->assertEquals( 1, $row['pts'] );
			$this->assertEquals( 0, $row['gd'] );
		}
	}

	public function test_multi_digit_scores_compare_numerically() {
		// '10' > '9' must be a home win, not a string comparison.
		$this->make_match( $this->home, $this->away, '10', '9' );

		$this->assertEquals( 1, $this->stats( $this->home )['w'] );
		$this->assertEquals( 1, $this->stats( $this->away )['l'] );
	}

	public function test_custom_points_settings_are_used() {
		update_option( 'wpcm_standings_win_points', 2 );
		update_option( 'wpcm_standings_draw_points', 1 );
		update_option( 'wpcm_standings_loss_points', 1 );

		$this->make_match( $this->home, $this->away, '1', '0' );
		$this->make_match( $this->away, $this->home, '1', '1' );

		$this->assertEquals( 3, $this->stats( $this->home )['pts'] );
		$this->assertEquals( 2, $this->stats( $this->away )['pts'] );
	}

	public function test_season_accumulates_home_and_away_matches() {
		$third = $this->make_club( 'Auto Third' );
		$this->make_match( $this->home, $this->away, '2', '0' );
		$this->make_match( $this->away, $this->home, '1', '1' );
		$this->make_match( $third, $this->home, '3', '1' );

		$this->assertEquals(
			array( 'p' => 3, 'w' => 1, 'd' => 1, 'l' => 1, 'f' => 4, 'a' => 4, 'gd' => 0, 'pts' => 4 ),
			$this->stats( $this->home )
		);
	}

	// -------------------------------------------------------------------
	// Matches that must not count
	// -------------------------------------------------------------------

	public function test_unplayed_match_is_ignored() {
		$this->make_match( $this->home, $this->away, '', '', array( 'played' => '' ) );

		$this->assertEquals( 0, $this->stats( $this->home )['p'] );
		$this->assertEquals( 0, $this->stats( $this->away )['p'] );
	}

	public function test_friendly_is_ignored() {
		$this->make_match( $this->home, $this->away, '5', '0', array( 'friendly' => '1' ) );

		$this->assertEquals( 0, $this->stats( $this->home )['p'] );
		$this->assertEquals( 0, $this->stats( $this->away )['p'] );
	}

	public function test_postponed_without_walkover_is_ignored() {
		$this->make_match( $this->home, $this->away, '1', '0', array( 'postponed' => '1' ) );

		$this->assertEquals( 0, $this->stats( $this->home )['p'] );
	}

	public function test_draft_and_scheduled_matches_are_ignored() {
		$this->make_match( $this->home, $this->away, '1', '0', array( 'status' => 'draft' ) );
		$this->make_match( $this->home, $this->away, '1', '0', array(
			'status' => 'future',
			'date'   => gmdate( 'Y-m-d H:i:s', time() + WEEK_IN_SECONDS ),
		) );

		$this->assertEquals( 0, $this->stats( $this->home )['p'] );
	}

	public function test_match_in_other_competition_or_season_is_ignored() {
		$other_comp   = $this->make_term( 'Other Cup', 'wpcm_comp' );
		$other_season = $this->make_term( 'Other Season', 'wpcm_season' );
		$this->make_match( $this->home, $this->away, '1', '0', array( 'comp' => $other_comp ) );
		$this->make_match( $this->home, $this->away, '1', '0', array( 'season' => $other_season ) );

		$this->assertEquals( 0, $this->stats( $this->home )['p'] );
		// Without filters both count.
		$this->assertEquals( 2, get_wpcm_club_auto_stats( $this->home )['p'] );
	}

	public function test_team_filter_restricts_matches() {
		$first  = $this->make_term( 'First XI', 'wpcm_team' );
		$second = $this->make_term( 'Second XI', 'wpcm_team' );
		$this->make_match( $this->home, $this->away, '1', '0', array( 'team' => $first ) );
		$this->make_match( $this->home, $this->away, '0', '1', array( 'team' => $second ) );

		$row = get_wpcm_club_auto_stats( $this->home, $this->comp_id, $this->season_id, $first );
		$this->assertEquals( 1, $row['p'] );
		$this->assertEquals( 1, $row['w'] );
	}

	// -------------------------------------------------------------------
	// Walkovers
	// -------------------------------------------------------------------

	public function test_home_walkover_awards_win_and_loss() {
		$this->make_match( $this->home, $this->away, '', '', array(
			'played'    => '',
			'postponed' => '1',
			'walkover'  => 'home_win',
		) );

		$home = $this->stats( $this->home );
		$away = $this->stats( $this->away );
		$this->assertEquals( array( 1, 1, 0, 3 ), array( $home['p'], $home['w'], $home['l'], $home['pts'] ) );
		$this->assertEquals( array( 1, 0, 1, 0 ), array( $away['p'], $away['w'], $away['l'], $away['pts'] ) );
		$this->assertEquals( 0, $home['f'], 'A walkover adds no goals.' );
	}

	public function test_away_walkover_awards_win_and_loss() {
		$this->make_match( $this->home, $this->away, '', '', array(
			'postponed' => '1',
			'walkover'  => 'away_win',
		) );

		$this->assertEquals( 1, $this->stats( $this->away )['w'] );
		$this->assertEquals( 1, $this->stats( $this->home )['l'] );
	}

	public function test_postponed_walkover_ignores_scores_even_if_played_ticked() {
		$this->make_match( $this->home, $this->away, '0', '4', array(
			'postponed' => '1',
			'walkover'  => 'home_win',
		) );

		$home = $this->stats( $this->home );
		$this->assertEquals( 1, $home['p'] );
		$this->assertEquals( 1, $home['w'] );
		$this->assertEquals( 0, $home['a'] );
	}

	/**
	 * A friendly never counts in a league table, walkover or not.
	 */
	public function test_friendly_walkover_is_ignored() {
		$this->make_match( $this->home, $this->away, '', '', array(
			'friendly'  => '1',
			'postponed' => '1',
			'walkover'  => 'home_win',
		) );

		$this->assertEquals( 0, $this->stats( $this->home )['p'], 'Friendly walkover must not count for the home club.' );
		$this->assertEquals( 0, $this->stats( $this->away )['p'], 'Friendly walkover must not count for the away club.' );
	}

	// -------------------------------------------------------------------
	// Empty / non-numeric stored values (PHP 8 TypeErrors)
	// -------------------------------------------------------------------

	/**
	 * The result form stores scores as typed. A played match with blank
	 * scores must not fatal (int + '' is a TypeError on PHP 8).
	 */
	public function test_played_match_with_blank_scores_does_not_fatal() {
		$this->make_match( $this->home, $this->away, '', '' );

		$home = $this->stats( $this->home );
		$away = $this->stats( $this->away );

		$this->assertEquals( 1, $home['p'] );
		$this->assertEquals( 0, $home['f'] );
		$this->assertEquals( $home['d'], $away['d'], 'Home and away sides must agree on the outcome.' );
	}

	/**
	 * Rugby matches created by the CSV importer, or before the sport was
	 * switched to rugby, have no wpcm_home_bonus meta.
	 */
	public function test_rugby_home_match_without_bonus_meta_does_not_fatal() {
		$this->set_sport( 'rugby' );
		$this->make_match( $this->home, $this->away, '20', '10' );

		$home = $this->stats( $this->home );
		$this->assertEquals( 0, $home['b'] );
		$this->assertEquals( 3, $home['pts'] );
	}

	public function test_rugby_bonus_points_added_for_both_sides() {
		$this->set_sport( 'rugby' );
		$this->make_match( $this->home, $this->away, '30', '25', array(
			'home_bonus' => '1',
			'away_bonus' => '1',
		) );

		$home = $this->stats( $this->home );
		$away = $this->stats( $this->away );
		$this->assertEquals( 1, $home['b'] );
		$this->assertEquals( 4, $home['pts'] );
		$this->assertEquals( 1, $away['b'] );
		$this->assertEquals( 1, $away['pts'] );
	}

	public function test_bonus_ignored_for_sports_without_bonus_column() {
		$this->make_match( $this->home, $this->away, '1', '0', array( 'home_bonus' => '5' ) );

		$this->assertEquals( 3, $this->stats( $this->home )['pts'] );
	}

	// -------------------------------------------------------------------
	// Overtime
	// -------------------------------------------------------------------

	public function test_hockey_overtime_win_and_loss_use_ot_columns() {
		$this->set_sport( 'hockey' );
		$this->make_match( $this->home, $this->away, '3', '2', array( 'overtime' => '1' ) );

		$home = $this->stats( $this->home );
		$away = $this->stats( $this->away );

		$this->assertEquals( array( 1, 0, 1, 0, 2 ), array( $home['p'], $home['w'], $home['otw'], $home['l'], $home['pts'] ) );
		$this->assertEquals( array( 1, 0, 1, 0, 1 ), array( $away['p'], $away['l'], $away['otl'], $away['w'], $away['pts'] ) );
	}

	public function test_hockey_regulation_win_does_not_touch_ot_columns() {
		$this->set_sport( 'hockey' );
		$this->make_match( $this->home, $this->away, '3', '2' );

		$home = $this->stats( $this->home );
		$this->assertEquals( 1, $home['w'] );
		$this->assertEquals( 0, $home['otw'] );
		$this->assertEquals( 3, $home['pts'] );
	}

	public function test_basketball_away_overtime_win() {
		$this->set_sport( 'basketball' );
		$this->make_match( $this->home, $this->away, '99', '101', array( 'overtime' => '1' ) );

		$this->assertEquals( 1, $this->stats( $this->away )['otw'] );
		$this->assertEquals( 1, $this->stats( $this->home )['otl'] );
	}

	/**
	 * Soccer shows an "Extra Time" checkbox that saves wpcm_overtime, but the
	 * soccer table has no OTW/OTL columns. The match must still count as a
	 * win and a loss, otherwise P no longer equals W + D + L.
	 */
	public function test_soccer_extra_time_win_counts_as_win() {
		$this->make_match( $this->home, $this->away, '2', '1', array( 'overtime' => '1' ) );

		$home = $this->stats( $this->home );
		$away = $this->stats( $this->away );

		$this->assertEquals( 1, $home['w'], 'Extra time winner must get a W.' );
		$this->assertEquals( 3, $home['pts'] );
		$this->assertEquals( 1, $away['l'], 'Extra time loser must get an L.' );
		$this->assertEquals( $home['p'], $home['w'] + $home['d'] + $home['l'] );
		$this->assertEquals( $away['p'], $away['w'] + $away['d'] + $away['l'] );
	}

	/**
	 * Every sport except cricket, soccer, volleyball and baseball shows an
	 * "Overtime" checkbox; only hockey and basketball have OT columns.
	 */
	public function test_overtime_in_sport_without_ot_columns_counts_as_win_and_loss() {
		$this->set_sport( 'rugby' );
		$this->make_match( $this->away, $this->home, '13', '10', array( 'overtime' => '1' ) );

		$this->assertEquals( 1, $this->stats( $this->away )['w'] );
		$this->assertEquals( 1, $this->stats( $this->home )['l'] );
	}

	// -------------------------------------------------------------------
	// Cricket
	// -------------------------------------------------------------------

	public function test_cricket_uses_runs_plus_extras() {
		$this->set_sport( 'cricket' );
		$this->make_match( $this->home, $this->away, null, null, array(
			'runs'   => array( 'home' => '200', 'away' => '180' ),
			'extras' => array( 'home' => '10', 'away' => '5' ),
		) );

		$home = $this->stats( $this->home );
		$away = $this->stats( $this->away );
		$this->assertEquals( 210, $home['f'] );
		$this->assertEquals( 185, $home['a'] );
		$this->assertEquals( 1, $home['w'] );
		$this->assertEquals( 1, $away['l'] );
		$this->assertEquals( 185, $away['f'] );
	}

	public function test_cricket_blank_extras_do_not_fatal() {
		$this->set_sport( 'cricket' );
		$this->make_match( $this->home, $this->away, null, null, array(
			'runs'   => array( 'home' => '150', 'away' => '150' ),
			'extras' => array( 'home' => '', 'away' => '' ),
		) );

		$this->assertEquals( 150, $this->stats( $this->home )['f'] );
		$this->assertEquals( 1, $this->stats( $this->home )['d'] );
		$this->assertEquals( 1, $this->stats( $this->away )['d'] );
	}

	public function test_cricket_match_without_runs_meta_counts_as_zero() {
		$this->set_sport( 'cricket' );
		$this->make_match( $this->home, $this->away, null, null );

		$home = $this->stats( $this->home );
		$this->assertEquals( 1, $home['p'] );
		$this->assertEquals( 0, $home['f'] );
	}
}

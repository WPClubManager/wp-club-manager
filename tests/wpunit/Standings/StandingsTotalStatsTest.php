<?php
/**
 * Manual adjustments and totals: get_wpcm_table_total_stats(),
 * get_wpcm_club_total_stats(), get_wpcm_club_manual_stats(),
 * get_wpcm_club_stats() and the empty row helpers.
 */

require_once __DIR__ . '/StandingsTestCase.php';

class StandingsTotalStatsTest extends StandingsTestCase {

	/** @var int */
	private $club;

	/** @var int */
	private $rival;

	public function _setUp() {
		parent::_setUp();
		$this->club  = $this->make_club( 'Total Club' );
		$this->rival = $this->make_club( 'Total Rival' );
	}

	// -------------------------------------------------------------------
	// get_wpcm_table_total_stats()
	// -------------------------------------------------------------------

	public function test_table_total_adds_manual_adjustments_to_auto_stats() {
		$this->make_match( $this->club, $this->rival, '2', '0' );

		$total = get_wpcm_table_total_stats( $this->club, $this->comp_id, $this->season_id, array(
			'p'   => 1,
			'w'   => 1,
			'pts' => -3,
		) );

		$this->assertEquals( 2, $total['p'] );
		$this->assertEquals( 2, $total['w'] );
		$this->assertEquals( 0, $total['pts'], 'A points deduction is stored as a negative manual value.' );
	}

	/**
	 * Manual stats are only saved for the displayed columns. The default
	 * display is p,w,d,l,f,a,pts, so GD is never stored. The GD total (used as
	 * the second sort priority by default) must still reflect manual F and A.
	 */
	public function test_table_total_goal_difference_follows_manual_goals_when_gd_is_hidden() {
		$this->make_match( $this->club, $this->rival, '1', '0' );

		$total = get_wpcm_table_total_stats( $this->club, $this->comp_id, $this->season_id, array(
			'f' => 4,
			'a' => 1,
		) );

		$this->assertEquals( 5, $total['f'] );
		$this->assertEquals( 1, $total['a'] );
		$this->assertEquals( 4, $total['gd'], 'GD must equal F - A.' );
	}

	public function test_table_total_goal_difference_with_stored_manual_gd() {
		// What the admin JS stores when GD is displayed: manual gd = manual f - manual a.
		$this->make_match( $this->club, $this->rival, '1', '0' );

		$total = get_wpcm_table_total_stats( $this->club, $this->comp_id, $this->season_id, array(
			'f'  => 4,
			'a'  => 1,
			'gd' => 3,
		) );

		$this->assertEquals( 4, $total['gd'] );
	}

	public function test_table_total_accepts_null_manual_stats() {
		$this->make_match( $this->club, $this->rival, '1', '0' );

		$total = get_wpcm_table_total_stats( $this->club, $this->comp_id, $this->season_id );

		$this->assertEquals( 1, $total['w'] );
		$this->assertEquals( 3, $total['pts'] );
	}

	public function test_table_total_win_percentage_for_basketball() {
		$this->set_sport( 'basketball' );
		$this->make_match( $this->club, $this->rival, '80', '70' );
		$this->make_match( $this->club, $this->rival, '60', '70' );
		$this->make_match( $this->rival, $this->club, '60', '90' );

		$total = get_wpcm_table_total_stats( $this->club, $this->comp_id, $this->season_id, array() );

		$this->assertSame( 0.667, $total['pct'] );
	}

	public function test_table_total_win_percentage_includes_manual_stats() {
		$this->set_sport( 'baseball' );
		$this->make_match( $this->club, $this->rival, '5', '1' );

		$total = get_wpcm_table_total_stats( $this->club, $this->comp_id, $this->season_id, array(
			'p' => 3,
			'w' => 0,
		) );

		$this->assertSame( 0.25, $total['pct'] );
	}

	public function test_table_total_win_percentage_is_zero_without_games() {
		$this->set_sport( 'hockey' );

		$total = get_wpcm_table_total_stats( $this->club, $this->comp_id, $this->season_id, array() );

		$this->assertEquals( 0, $total['pct'] );
	}

	/**
	 * Manual wins without manual played (a typo in the admin table) used to
	 * divide by zero, a fatal DivisionByZeroError on PHP 8.
	 */
	public function test_table_total_win_percentage_with_wins_but_no_games_does_not_fatal() {
		$this->set_sport( 'hockey' );

		$total = get_wpcm_table_total_stats( $this->club, $this->comp_id, $this->season_id, array( 'w' => 2 ) );

		$this->assertEquals( 0, $total['pct'] );
	}

	public function test_table_total_afl_percentage() {
		$this->set_sport( 'footy' );
		$this->make_match( $this->club, $this->rival, '90', '60' );

		$total = get_wpcm_table_total_stats( $this->club, $this->comp_id, $this->season_id, array() );

		$this->assertSame( 150.0, $total['gd'], 'AFL percentage is points for / points against * 100.' );
	}

	public function test_table_total_afl_percentage_with_nothing_conceded_does_not_fatal() {
		$this->set_sport( 'footy' );

		$total = get_wpcm_table_total_stats( $this->club, $this->comp_id, $this->season_id, array( 'f' => 50 ) );

		$this->assertEquals( 50, $total['f'] );
		$this->assertEquals( 0, $total['gd'] );
	}

	public function test_table_total_with_partial_manual_row_for_percentage_sport_has_no_warnings() {
		// Only the displayed columns are stored; here P and W are hidden.
		$this->set_sport( 'baseball' );
		$this->make_match( $this->club, $this->rival, '5', '1' );

		$total = get_wpcm_table_total_stats( $this->club, $this->comp_id, $this->season_id, array( 'pts' => 1 ) );

		$this->assertSame( 1.0, (float) $total['pct'] );
		$this->assertEquals( 4, $total['pts'] );
	}

	public function test_table_total_ignores_manual_keys_that_are_not_columns() {
		$total = get_wpcm_table_total_stats( $this->club, $this->comp_id, $this->season_id, array( 'bogus' => 5 ) );

		$this->assertArrayNotHasKey( 'bogus', $total );
	}

	// -------------------------------------------------------------------
	// get_wpcm_club_total_stats() and club manual stats (legacy shortcode)
	// -------------------------------------------------------------------

	public function test_club_manual_stats_read_from_club_meta_per_comp_and_season() {
		update_post_meta( $this->club, 'wpcm_stats', array(
			$this->comp_id => array(
				$this->season_id => array( 'p' => 2, 'w' => 2, 'pts' => 6 ),
			),
		) );

		$manual = get_wpcm_club_manual_stats( $this->club, $this->comp_id, $this->season_id );
		$this->assertEquals( 6, $manual['pts'] );

		$total = get_wpcm_club_total_stats( $this->club, $this->comp_id, $this->season_id );
		$this->assertEquals( 2, $total['w'] );
		$this->assertEquals( 6, $total['pts'] );
	}

	public function test_club_manual_stats_default_to_empty_row() {
		$this->assertSame( get_wpcm_club_stats_empty_row(), get_wpcm_club_manual_stats( $this->club, $this->comp_id, $this->season_id ) );
		$this->assertSame( get_wpcm_club_stats_empty_row(), get_wpcm_club_manual_stats( $this->club ) );
	}

	public function test_club_total_win_percentage_with_wins_but_no_games_does_not_fatal() {
		$this->set_sport( 'basketball' );
		update_post_meta( $this->club, 'wpcm_stats', array(
			$this->comp_id => array(
				$this->season_id => array( 'w' => 1 ),
			),
		) );

		$total = get_wpcm_club_total_stats( $this->club, $this->comp_id, $this->season_id );

		$this->assertEquals( 0, $total['pct'] );
	}

	public function test_club_total_win_percentage() {
		$this->set_sport( 'basketball' );
		$this->make_match( $this->club, $this->rival, '80', '70' );
		$this->make_match( $this->club, $this->rival, '60', '70' );

		$this->assertSame( 0.5, get_wpcm_club_total_stats( $this->club, $this->comp_id, $this->season_id )['pct'] );
	}

	// -------------------------------------------------------------------
	// get_wpcm_club_stats()
	// -------------------------------------------------------------------

	public function test_club_stats_breaks_down_by_comp_and_season_and_merges_manual() {
		$cup = $this->make_term( 'Total Cup', 'wpcm_comp' );
		wp_set_object_terms( $this->club, array( $this->comp_id, $cup ), 'wpcm_comp' );

		$this->make_match( $this->club, $this->rival, '2', '0' );
		$this->make_match( $this->club, $this->rival, '0', '1', array( 'comp' => $cup ) );

		update_post_meta( $this->club, 'wpcm_stats', array(
			$cup => array(
				$this->season_id => array( 'pts' => 10 ),
			),
		) );

		$stats = get_wpcm_club_stats( get_post( $this->club ) );

		$this->assertEquals( 2, $stats[0][0]['total']['p'], 'All competitions, all seasons.' );
		$this->assertEquals( 1, $stats[ $this->comp_id ][ $this->season_id ]['total']['w'] );
		$this->assertEquals( 1, $stats[ $cup ][ $this->season_id ]['auto']['l'] );
		$this->assertEquals( 10, $stats[ $cup ][ $this->season_id ]['total']['pts'] );
		$this->assertEquals( array( 'pts' => 10 ), $stats[ $cup ][ $this->season_id ]['manual'] );
		$this->assertEquals( 1, $stats[0][ $this->season_id ]['total']['w'] );
	}

	// -------------------------------------------------------------------
	// Empty rows and labels
	// -------------------------------------------------------------------

	public function test_club_empty_row_has_one_zero_per_standings_column() {
		$this->set_sport( 'hockey' );

		$this->assertSame(
			array( 'p' => 0, 'w' => 0, 'l' => 0, 'otw' => 0, 'otl' => 0, 'pct' => 0, 'f' => 0, 'a' => 0, 'gd' => 0, 'pts' => 0 ),
			get_wpcm_club_stats_empty_row()
		);
	}

	public function test_preset_labels_are_empty_for_unknown_sport() {
		update_option( 'wpcm_sport', 'quidditch' );

		$this->assertSame( array(), wpcm_get_preset_labels() );
		$this->assertSame( array(), wpcm_get_preset_labels( 'standings' ) );
		$this->assertSame( array(), get_wpcm_club_stats_empty_row() );
		$this->assertSame( array( 'appearances' => 0 ), get_wpcm_player_stats_empty_row() );
	}

	public function test_preset_labels_formats() {
		$this->assertSame( 'Pts', wpcm_get_preset_labels( 'standings', 'label' )['pts'] );
		$this->assertSame( 'Points', wpcm_get_preset_labels( 'standings', 'name' )['pts'] );
		$this->assertSame( 'Goals', wpcm_get_preset_labels( 'players', 'name' )['goals'] );
		$this->assertSame( array(), wpcm_get_preset_labels( 'standings', 'nonexistent' ) );
		$this->assertSame( array(), wpcm_get_preset_labels( 'nonsense' ) );
	}
}

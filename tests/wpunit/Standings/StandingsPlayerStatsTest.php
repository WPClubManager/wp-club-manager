<?php
/**
 * Player stats: get_wpcm_player_auto_stats(), get_wpcm_player_total_stats(),
 * get_wpcm_player_manual_stats(), get_wpcm_player_stats(),
 * get_player_subs_total(), get_wpcm_stats_value() and wpcm_stats_value().
 */

require_once __DIR__ . '/StandingsTestCase.php';

class StandingsPlayerStatsTest extends StandingsTestCase {

	/** @var int */
	private $club;

	/** @var int */
	private $opponent;

	/** @var int */
	private $player;

	/** @var int */
	private $team;

	public function _setUp() {
		parent::_setUp();
		$this->club     = $this->make_club( 'Player Club' );
		$this->opponent = $this->make_club( 'Player Opponent' );
		update_option( 'wpcm_default_club', (string) $this->club );
		$this->team   = $this->make_term( 'First Team', 'wpcm_team' );
		$this->player = wp_insert_post( array(
			'post_type'   => 'wpcm_player',
			'post_title'  => 'Test Player',
			'post_status' => 'publish',
		) );
		wp_set_object_terms( $this->player, $this->team, 'wpcm_team' );
		wp_set_object_terms( $this->player, $this->season_id, 'wpcm_season' );
	}

	/**
	 * A match where the player appears with the given stats.
	 *
	 * @param array  $stats Player stats row.
	 * @param string $group lineup|subs|subs_not_used.
	 * @param array  $opts  make_match options.
	 * @return int
	 */
	private function appearance( $stats, $group = 'lineup', $opts = array() ) {
		$players = array(
			$group => array(
				$this->player => array_merge( array( 'checked' => '1' ), $stats ),
			),
		);
		return $this->make_match( $this->club, $this->opponent, '1', '0', array_merge( array(
			'team'    => $this->team,
			'players' => $players,
		), $opts ) );
	}

	// -------------------------------------------------------------------
	// Auto stats
	// -------------------------------------------------------------------

	public function test_auto_stats_sum_matches_and_count_appearances() {
		$this->appearance( array( 'goals' => '2', 'assists' => '1', 'rating' => '7' ) );
		$this->appearance( array( 'goals' => '1', 'yellowcards' => '1', 'rating' => '8' ) );

		$stats = get_wpcm_player_auto_stats( $this->player );

		$this->assertEquals( 2, $stats['appearances'] );
		$this->assertEquals( 3, $stats['goals'] );
		$this->assertEquals( 1, $stats['assists'] );
		$this->assertEquals( 1, $stats['yellowcards'] );
		$this->assertEquals( 15, $stats['rating'] );
	}

	public function test_sub_appearance_counts_but_unused_sub_does_not() {
		$this->appearance( array( 'goals' => '1' ), 'subs' );
		$this->appearance( array( 'goals' => '5' ), 'subs_not_used' );

		$stats = get_wpcm_player_auto_stats( $this->player );

		$this->assertEquals( 1, $stats['appearances'] );
		$this->assertEquals( 1, $stats['goals'] );
	}

	public function test_auto_stats_ignore_keys_that_are_not_stats() {
		$this->appearance( array( 'goals' => '1', 'sub' => '99', 'subtime' => '60' ) );

		$stats = get_wpcm_player_auto_stats( $this->player );

		$this->assertArrayNotHasKey( 'sub', $stats );
		$this->assertArrayNotHasKey( 'checked', $stats );
	}

	public function test_auto_stats_filter_by_team_and_season() {
		$reserves   = $this->make_term( 'Reserves', 'wpcm_team' );
		$old_season = $this->make_term( 'Old Season', 'wpcm_season' );
		$this->appearance( array( 'goals' => '1' ) );
		$this->appearance( array( 'goals' => '10' ), 'lineup', array( 'team' => $reserves ) );
		$this->appearance( array( 'goals' => '100' ), 'lineup', array( 'season' => $old_season ) );

		$this->assertEquals( 111, get_wpcm_player_auto_stats( $this->player )['goals'] );
		$this->assertEquals( 101, get_wpcm_player_auto_stats( $this->player, $this->team )['goals'] );
		$this->assertEquals( 11, get_wpcm_player_auto_stats( $this->player, null, $this->season_id )['goals'] );
		$this->assertEquals( 1, get_wpcm_player_auto_stats( $this->player, $this->team, $this->season_id )['goals'] );
	}

	public function test_other_players_are_not_counted() {
		$other = wp_insert_post( array(
			'post_type'   => 'wpcm_player',
			'post_title'  => 'Other Player',
			'post_status' => 'publish',
		) );
		$this->appearance( array( 'goals' => '3' ) );

		$this->assertEquals( 0, get_wpcm_player_auto_stats( $other )['appearances'] );
	}

	/**
	 * Number inputs on the match screen can be cleared, which saves ''.
	 * Adding '' to a number is a TypeError on PHP 8.
	 */
	public function test_blank_stat_values_do_not_fatal() {
		$this->appearance( array( 'goals' => '', 'assists' => '1' ) );
		$this->appearance( array( 'goals' => '2', 'assists' => 'n/a' ) );

		$stats = get_wpcm_player_auto_stats( $this->player );

		$this->assertEquals( 2, $stats['goals'] );
		$this->assertEquals( 1, $stats['assists'] );
	}

	public function test_decimal_stats_keep_fractions() {
		$this->set_sport( 'cricket' );
		$this->appearance( array( 'overs' => '3.5' ) );
		$this->appearance( array( 'overs' => '4' ) );

		$this->assertEquals( 7.5, get_wpcm_player_auto_stats( $this->player )['overs'] );
	}

	public function test_friendlies_are_excluded_from_player_stats() {
		$this->appearance( array( 'goals' => '5' ), 'lineup', array( 'friendly' => '1' ) );
		$this->appearance( array( 'goals' => '1' ) ); // competitive

		$stats = get_wpcm_player_auto_stats( $this->player );

		$this->assertEquals( 1, $stats['appearances'] );
		$this->assertEquals( 1, $stats['goals'] );
	}

	/**
	 * The match edit screen saves "yes" for a friendly, quick edit saves "1".
	 */
	public function test_friendlies_saved_from_the_edit_screen_are_excluded() {
		$this->appearance( array( 'goals' => '5' ), 'lineup', array( 'friendly' => 'yes' ) );
		$this->appearance( array( 'goals' => '1' ) ); // competitive

		$stats = get_wpcm_player_auto_stats( $this->player );

		$this->assertEquals( 1, $stats['appearances'] );
		$this->assertEquals( 1, $stats['goals'] );
	}

	public function test_league_mode_excludes_edit_screen_friendlies() {
		delete_option( 'wpcm_default_club' );
		$this->appearance( array( 'goals' => '5' ), 'lineup', array( 'friendly' => 'yes' ) );
		$this->appearance( array( 'goals' => '1' ) );

		$stats = get_wpcm_player_auto_stats( $this->player );

		$this->assertEquals( 1, $stats['appearances'] );
	}

	/**
	 * Matches created by the CSV importer have no wpcm_friendly meta at all.
	 * They must be treated as competitive in both club mode and league mode.
	 */
	public function test_league_mode_counts_imported_matches_without_friendly_meta() {
		delete_option( 'wpcm_default_club' );
		$match_id = $this->appearance( array( 'goals' => '2' ) );
		delete_post_meta( $match_id, 'wpcm_friendly' );

		$stats = get_wpcm_player_auto_stats( $this->player );

		$this->assertEquals( 1, $stats['appearances'] );
		$this->assertEquals( 2, $stats['goals'] );
	}

	public function test_unplayed_matches_do_not_add_appearances() {
		$this->appearance( array( 'goals' => '5' ), 'lineup', array( 'played' => '0' ) );
		$this->appearance( array( 'goals' => '1' ) ); // played

		$stats = get_wpcm_player_auto_stats( $this->player );

		$this->assertEquals( 1, $stats['appearances'] );
		$this->assertEquals( 1, $stats['goals'] );
	}

	public function test_postponed_matches_do_not_add_appearances() {
		// A match can be postponed with wpcm_played still set to '1'.
		$this->appearance( array( 'goals' => '5' ), 'lineup', array( 'played' => '1', 'postponed' => '1' ) );
		$this->appearance( array( 'goals' => '1' ) ); // played, not postponed

		$stats = get_wpcm_player_auto_stats( $this->player );

		$this->assertEquals( 1, $stats['appearances'] );
		$this->assertEquals( 1, $stats['goals'] );
	}

	public function test_club_mode_and_league_mode_give_same_totals() {
		// A single competitive played match in club mode (default club set).
		$this->appearance( array( 'goals' => '1' ) );

		$club_mode_stats = get_wpcm_player_auto_stats( $this->player );

		// Switch to league mode (no default club).
		delete_option( 'wpcm_default_club' );
		$league_mode_stats = get_wpcm_player_auto_stats( $this->player );

		$this->assertEquals( $club_mode_stats['goals'], $league_mode_stats['goals'] );
		$this->assertEquals( $club_mode_stats['appearances'], $league_mode_stats['appearances'] );
	}

	// -------------------------------------------------------------------
	// Manual and total stats
	// -------------------------------------------------------------------

	public function test_manual_stats_by_team_and_season() {
		update_post_meta( $this->player, 'wpcm_stats', array(
			0           => array( 0 => array( 'goals' => 4 ) ),
			$this->team => array( $this->season_id => array( 'goals' => 2 ) ),
		) );

		$this->assertEquals( 4, get_wpcm_player_manual_stats( $this->player )['goals'] );
		$this->assertEquals( 2, get_wpcm_player_manual_stats( $this->player, $this->team, $this->season_id )['goals'] );
		$this->assertEquals( get_wpcm_player_stats_empty_row(), get_wpcm_player_manual_stats( $this->player, 999, 999 ) );
	}

	public function test_total_stats_add_manual_to_auto() {
		$this->appearance( array( 'goals' => '2' ) );
		$manual                = get_wpcm_player_stats_empty_row();
		$manual['goals']       = 3;
		$manual['appearances'] = 1;
		update_post_meta( $this->player, 'wpcm_stats', array( 0 => array( 0 => $manual ) ) );

		$total = get_wpcm_player_total_stats( $this->player );

		$this->assertEquals( 5, $total['goals'] );
		$this->assertEquals( 2, $total['appearances'] );
	}

	/**
	 * Manual stats saved before a stat existed (or with the stat column
	 * hidden) lack that key.
	 */
	public function test_total_stats_with_partial_manual_row_has_no_warnings() {
		$this->appearance( array( 'goals' => '2' ) );
		update_post_meta( $this->player, 'wpcm_stats', array( 0 => array( 0 => array( 'goals' => 1 ) ) ) );

		$total = get_wpcm_player_total_stats( $this->player );

		$this->assertEquals( 3, $total['goals'] );
		$this->assertEquals( 1, $total['appearances'] );
	}

	public function test_player_stats_structure_and_manual_merge() {
		$this->appearance( array( 'goals' => '2' ) );
		update_post_meta( $this->player, 'wpcm_stats', array(
			0           => array( 0 => array( 'goals' => 10 ) ),
			$this->team => array( $this->season_id => array( 'goals' => 1 ) ),
			555         => array( 0 => array( 'goals' => 99 ) ),
		) );

		$stats = get_wpcm_player_stats( $this->player );

		$this->assertEquals( 12, $stats[0][0]['total']['goals'], 'All teams, all seasons.' );
		$this->assertEquals( 2, $stats[0][0]['auto']['goals'] );
		$this->assertEquals( 10, $stats[0][0]['manual']['goals'] );
		$this->assertEquals( 2, $stats[ $this->team ][0]['total']['goals'] );
		$this->assertEquals( 3, $stats[ $this->team ][ $this->season_id ]['total']['goals'] );
		$this->assertEquals( 2, $stats[0][ $this->season_id ]['total']['goals'] );
		$this->assertArrayNotHasKey( 555, $stats, 'Manual stats for a team the player is not in are ignored.' );
	}

	public function test_player_stats_accepts_post_object_and_global() {
		$this->appearance( array( 'goals' => '1' ) );

		$this->assertEquals( 1, get_wpcm_player_stats( get_post( $this->player ) )[0][0]['total']['goals'] );

		$GLOBALS['post'] = get_post( $this->player );
		$this->assertEquals( 1, get_wpcm_player_stats()[0][0]['total']['goals'] );
	}

	public function test_player_stats_with_blank_manual_values_do_not_fatal() {
		$this->appearance( array( 'goals' => '1' ) );
		update_post_meta( $this->player, 'wpcm_stats', array( 0 => array( 0 => array( 'goals' => '' ) ) ) );

		$this->assertEquals( 1, get_wpcm_player_stats( $this->player )[0][0]['total']['goals'] );
	}

	// -------------------------------------------------------------------
	// Sub appearances and value helpers
	// -------------------------------------------------------------------

	public function test_sub_total_counts_checked_subs_with_filters() {
		$this->appearance( array(), 'subs' );
		$this->appearance( array(), 'subs' );
		$this->appearance( array(), 'lineup' );
		$old_season = $this->make_term( 'Older Season', 'wpcm_season' );
		$this->appearance( array(), 'subs', array( 'season' => $old_season ) );

		$this->assertSame( 3, get_player_subs_total( $this->player ) );
		$this->assertSame( 2, get_player_subs_total( $this->player, $this->season_id ) );
		$this->assertSame( 3, get_player_subs_total( $this->player, 0, $this->team ) );
		$this->assertSame( 3, get_player_subs_total( $this->player, -1, -1 ) );
	}

	/**
	 * Subs are shown beside appearances ("apps (subs)"), so both must count the
	 * same matches: played, competitive, not postponed.
	 */
	public function test_sub_total_skips_unplayed_friendly_and_postponed_matches() {
		$this->appearance( array(), 'subs' );
		$this->appearance( array(), 'subs', array( 'played' => '0' ) );
		$this->appearance( array(), 'subs', array( 'friendly' => 'yes' ) );
		$this->appearance( array(), 'subs', array( 'friendly' => '1' ) );
		$this->appearance( array(), 'subs', array( 'played' => '1', 'postponed' => '1' ) );

		$this->assertSame( 1, get_player_subs_total( $this->player ) );
		$this->assertEquals( 1, get_wpcm_player_auto_stats( $this->player )['appearances'] );
	}

	public function test_stats_value_helpers() {
		$stats = array(
			'total' => array(
				'goals'  => '3',
				'rating' => '7.5',
			),
		);

		$this->assertSame( 3.0, get_wpcm_stats_value( $stats, 'total', 'goals' ) );
		$this->assertSame( 7.5, get_wpcm_stats_value( $stats, 'total', 'rating' ) );
		$this->assertSame( 0, get_wpcm_stats_value( $stats, 'total', 'assists' ) );
		$this->assertSame( 0, get_wpcm_stats_value( $stats, 'manual', 'goals' ) );
		$this->assertSame( 0, get_wpcm_stats_value( null, 'total', 'goals' ) );

		ob_start();
		wpcm_stats_value( $stats, 'total', 'goals' );
		$this->assertSame( '3', ob_get_clean() );
	}

	/**
	 * The match screen calls get_wpcm_stats_value( $players['subs'], $id, 'sub' )
	 * where the player's entry can be a scalar.
	 */
	public function test_stats_value_with_scalar_entry_does_not_fatal() {
		$this->assertSame( 0, get_wpcm_stats_value( array( 12 => '' ), 12, 'sub' ) );
	}
}

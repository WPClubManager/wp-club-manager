<?php
/**
 * Tests for includes/wpcm-match-functions.php.
 */

require_once __DIR__ . '/MatchesTestCase.php';

class MatchesFunctionsTest extends MatchesTestCase {

	/** @var int */
	private $home;

	/** @var int */
	private $away;

	public function _setUp() {
		parent::_setUp();

		$this->home = $this->create_club( 'Home Town', array( '_wpcm_club_abbr' => 'HTN' ) );
		$this->away = $this->create_club( 'Away Rovers' );

		// Stored as a string, which is what get_option() returns from the database.
		update_option( 'wpcm_default_club', (string) $this->home );
	}

	// -----------------------------------------------------------------------
	// match_title() / match_wp_title()
	// -----------------------------------------------------------------------

	public function test_match_title_uses_home_vs_away_format() {
		$match = $this->create_match( $this->home, $this->away );

		$this->assertSame( 'Home Town v Away Rovers', match_title( 'Ignored', $match ) );
	}

	public function test_match_title_uses_away_vs_home_format() {
		update_option( 'wpcm_match_title_format', '%away% vs %home%' );
		update_option( 'wpcm_match_clubs_separator', '@' );
		$match = $this->create_match( $this->home, $this->away );

		$this->assertSame( 'Away Rovers @ Home Town', match_title( 'Ignored', $match ) );
	}

	public function test_match_title_is_filtered_through_the_title() {
		$match = $this->create_match( $this->home, $this->away );

		$this->assertSame( 'Home Town v Away Rovers', get_the_title( $match ) );
	}

	public function test_match_title_without_away_club_uses_home_club_name() {
		$match = $this->create_match( $this->home );

		$this->assertSame( 'Home Town', match_title( 'Ignored', $match ) );
	}

	public function test_match_title_leaves_other_post_types_alone() {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );

		$this->assertSame( 'Original', match_title( 'Original', $page ) );
	}

	public function test_match_title_survives_a_deleted_club() {
		$match = $this->create_match( $this->home, $this->away );
		wp_delete_post( $this->away, true );

		$title = match_title( 'Stored title', $match );

		$this->assertIsString( $title );
		$this->assertStringContainsString( 'Home Town', $title );
	}

	public function test_match_title_without_home_club_falls_back_to_stored_title() {
		$match = $this->create_match( null, null, array( 'post_title' => 'Stored title' ) );

		$this->assertSame( 'Stored title', match_title( 'Stored title', $match ) );
	}

	public function test_match_wp_title_appends_date_for_matches() {
		$match = $this->create_match( $this->home, $this->away );
		$this->go_to( get_permalink( $match ) );
		setup_postdata( get_post( $match ) );

		$title = match_wp_title( 'x' );

		$this->assertStringStartsWith( 'Home Town v Away Rovers | ', $title );
		wp_reset_postdata();
	}

	// -----------------------------------------------------------------------
	// wpcm_get_match_outcome()
	// -----------------------------------------------------------------------

	public function outcome_provider() {
		return array(
			'home win, we are home'  => array( true, 3, 1, 'win' ),
			'home win, we are away'  => array( false, 3, 1, 'loss' ),
			'away win, we are home'  => array( true, 0, 2, 'loss' ),
			'away win, we are away'  => array( false, 0, 2, 'win' ),
			'draw, we are home'      => array( true, 2, 2, 'draw' ),
			'draw, we are away'      => array( false, 1, 1, 'draw' ),
			'double digit vs single' => array( true, 10, 9, 'win' ),
			'nil nil'                => array( true, 0, 0, 'draw' ),
		);
	}

	/**
	 * @dataProvider outcome_provider
	 */
	public function test_match_outcome( $we_are_home, $home_goals, $away_goals, $expected ) {
		$match = $we_are_home
			? $this->create_result( $this->home, $this->away, $home_goals, $away_goals )
			: $this->create_result( $this->away, $this->home, $home_goals, $away_goals );

		$this->assertSame( $expected, wpcm_get_match_outcome( $match ) );
	}

	public function test_outcome_works_when_default_club_option_is_an_integer() {
		$this->set_default_club_as_integer( $this->home );
		$match = $this->create_result( $this->home, $this->away, 2, 0 );

		$this->assertSame( 'win', wpcm_get_match_outcome( $match ) );
	}

	public function test_outcome_postponed() {
		$match = $this->create_match( $this->home, $this->away, array( 'meta' => array( '_wpcm_postponed' => '1' ) ) );

		$this->assertSame( 'postponed', wpcm_get_match_outcome( $match ) );
	}

	public function walkover_provider() {
		return array(
			'home walkover, we are home' => array( true, 'home_win', 'win' ),
			'home walkover, we are away' => array( false, 'home_win', 'loss' ),
			'away walkover, we are home' => array( true, 'away_win', 'loss' ),
			'away walkover, we are away' => array( false, 'away_win', 'win' ),
		);
	}

	/**
	 * @dataProvider walkover_provider
	 */
	public function test_outcome_walkover( $we_are_home, $walkover, $expected ) {
		$args  = array(
			'meta' => array(
				'_wpcm_postponed' => '1',
				'_wpcm_walkover'  => $walkover,
			),
		);
		$match = $we_are_home
			? $this->create_match( $this->home, $this->away, $args )
			: $this->create_match( $this->away, $this->home, $args );

		$this->assertSame( $expected, wpcm_get_match_outcome( $match ) );
	}

	public function test_outcome_postponed_with_unknown_walkover_value_does_not_error() {
		$match = $this->create_match( $this->home, $this->away, array(
			'meta' => array(
				'_wpcm_postponed' => '1',
				'_wpcm_walkover'  => 'abandoned',
			),
		) );

		$this->assertSame( 'postponed', wpcm_get_match_outcome( $match ) );
	}

	public function test_outcome_soccer_penalty_shootout_decides_result() {
		$match = $this->create_result( $this->home, $this->away, 1, 1, array(
			'meta' => array(
				'wpcm_shootout'             => '1',
				'_wpcm_home_shootout_goals' => '3',
				'_wpcm_away_shootout_goals' => '4',
			),
		) );

		$this->assertSame( 'loss', wpcm_get_match_outcome( $match ) );
	}

	public function test_outcome_hockey_shootout_without_shootout_score_uses_final_score() {
		// Hockey and handball save the shootout flag but no shootout score
		// (only soccer has the penalties score fields).
		update_option( 'wpcm_sport', 'hockey' );
		$match = $this->create_result( $this->home, $this->away, 4, 3, array(
			'meta' => array( 'wpcm_shootout' => '1' ),
		) );

		$this->assertSame( 'win', wpcm_get_match_outcome( $match ) );
	}

	public function test_outcome_cricket_uses_runs_plus_extras() {
		update_option( 'wpcm_sport', 'cricket' );
		$match = $this->create_match( $this->home, $this->away, array(
			'meta' => array(
				'wpcm_played'        => '1',
				'_wpcm_match_runs'   => array(
					'home' => '150',
					'away' => '148',
				),
				'_wpcm_match_extras' => array(
					'home' => '2',
					'away' => '10',
				),
			),
		) );

		$this->assertSame( 'loss', wpcm_get_match_outcome( $match ) );
	}

	public function test_outcome_cricket_without_scores_does_not_error() {
		update_option( 'wpcm_sport', 'cricket' );
		$match = $this->create_match( $this->home, $this->away );

		$this->assertSame( 'draw', wpcm_get_match_outcome( $match ) );
	}

	public function test_outcome_individual_sport_played_is_win() {
		$this->register_individual_sport();
		$played   = $this->create_match( $this->home, null, array( 'meta' => array( 'wpcm_played' => '1' ) ) );
		$unplayed = $this->create_match( $this->home );

		$this->assertSame( 'win', wpcm_get_match_outcome( $played ) );
		$this->assertSame( '', wpcm_get_match_outcome( $unplayed ) );
	}

	public function test_outcome_individual_sport_walkover() {
		$match = $this->create_match( $this->home, null, array(
			'meta' => array(
				'_wpcm_postponed' => '1',
				'_wpcm_walkover'  => 'home_win',
			),
		) );

		$this->assertSame( 'win', wpcm_get_match_outcome( $match ) );
	}

	// -----------------------------------------------------------------------
	// wpcm_get_match_result()
	// -----------------------------------------------------------------------

	public function test_result_played_home_vs_away() {
		$match = $this->create_result( $this->home, $this->away, 3, 1 );

		$this->assertSame( array( '3 - 1', '3', '1', '-' ), wpcm_get_match_result( $match ) );
	}

	public function test_result_unplayed_is_empty() {
		$match = $this->create_match( $this->home, $this->away );

		$this->assertSame( array( '', '', '', '-' ), wpcm_get_match_result( $match ) );
	}

	public function test_result_away_vs_home_format_reverses_score() {
		update_option( 'wpcm_match_title_format', '%away% vs %home%' );
		$match = $this->create_result( $this->home, $this->away, 3, 1 );

		$this->assertSame( array( '1 - 3', '1', '3', '-' ), wpcm_get_match_result( $match ) );
	}

	public function test_result_hidden_scores_for_logged_out_visitors() {
		update_option( 'wpcm_hide_scores', 'yes' );
		$match = $this->create_result( $this->home, $this->away, 3, 1 );

		$this->assertSame( 'x - x', wpcm_get_match_result( $match )[0] );

		wp_set_current_user( self::factory()->user->create() );
		$this->assertSame( '3 - 1', wpcm_get_match_result( $match )[0] );
	}

	public function test_result_postponed() {
		$match = $this->create_match( $this->home, $this->away, array( 'meta' => array( '_wpcm_postponed' => '1' ) ) );

		$this->assertSame( array( 'P - P', 'P', 'P', '-' ), wpcm_get_match_result( $match ) );
	}

	public function test_result_walkovers() {
		$home_wo = $this->create_match( $this->home, $this->away, array(
			'meta' => array(
				'_wpcm_postponed' => '1',
				'_wpcm_walkover'  => 'home_win',
			),
		) );
		$away_wo = $this->create_match( $this->home, $this->away, array(
			'meta' => array(
				'_wpcm_postponed' => '1',
				'_wpcm_walkover'  => 'away_win',
			),
		) );

		$this->assertSame( 'H - W', wpcm_get_match_result( $home_wo )[0] );
		$this->assertSame( 'A - W', wpcm_get_match_result( $away_wo )[0] );
	}

	public function test_result_gaelic_shows_goals_and_points() {
		update_option( 'wpcm_sport', 'gaelic' );
		$match = $this->create_result( $this->home, $this->away, 0, 0, array(
			'meta' => array(
				'wpcm_home_gaa_goals'  => '2',
				'wpcm_home_gaa_points' => '10',
				'wpcm_away_gaa_goals'  => '1',
				'wpcm_away_gaa_points' => '12',
			),
		) );

		$this->assertSame( array( '2-10 - 1-12', '2-10', '1-12', '-' ), wpcm_get_match_result( $match ) );

		update_option( 'wpcm_match_title_format', '%away% vs %home%' );
		$this->assertSame( array( '1-12 - 2-10', '1-12', '2-10', '-' ), wpcm_get_match_result( $match ) );
	}

	public function test_result_cricket_shows_runs_wickets_and_outcome() {
		update_option( 'wpcm_sport', 'cricket' );
		$match = $this->create_match( $this->home, $this->away, array(
			'meta' => array(
				'wpcm_played'           => '1',
				'_wpcm_match_runs'      => array(
					'home' => '200',
					'away' => '150',
				),
				'_wpcm_match_extras'    => array(
					'home' => '5',
					'away' => '3',
				),
				'_wpcm_match_wickets'   => array(
					'home' => '6',
					'away' => '10',
				),
				'_wpcm_cricket_outcome' => array( 'won_by', '52', 'runs' ),
			),
		) );

		$result = wpcm_get_match_result( $match );

		$this->assertSame( 'Won by 52 runs', $result[0] );
		$this->assertSame( '205/6', $result[1] );
		$this->assertSame( '153', $result[2], 'All out (10 wickets) shows no wicket count.' );
	}

	public function test_result_cricket_draw_and_missing_scores_do_not_error() {
		update_option( 'wpcm_sport', 'cricket' );
		$match = $this->create_match( $this->home, $this->away, array(
			'meta' => array(
				'wpcm_played'           => '1',
				'_wpcm_cricket_outcome' => array( 'drawn', '', '' ),
			),
		) );

		$result = wpcm_get_match_result( $match );

		$this->assertSame( 'Match Drawn', $result[0] );
		$this->assertSame( '0', $result[1] );

		update_option( 'wpcm_match_title_format', '%away% vs %home%' );
		$this->assertSame( '0', wpcm_get_match_result( $match )[2] );
	}

	/**
	 * Stored wickets, and the scores that should show for 200 home and 150 away runs.
	 *
	 * @return array[]
	 */
	public function cricket_wickets() {
		return array(
			'never stored, as imported'   => array( null, '200', '150' ),
			'zeros typed on edit screen'  => array( array( 'home' => '0', 'away' => '0' ), '200/0', '150/0' ),
			'blanks typed on edit screen' => array( array( 'home' => '', 'away' => '' ), '200', '150' ),
			'only one side stored'        => array( array( 'away' => '4' ), '200', '150/4' ),
			'all out and zero'            => array( array( 'home' => '10', 'away' => '0' ), '200', '150/0' ),
		);
	}

	/**
	 * @dataProvider cricket_wickets
	 */
	public function test_result_cricket_shows_wickets_only_when_recorded( $wickets, $home, $away ) {
		update_option( 'wpcm_sport', 'cricket' );
		$meta = array(
			'wpcm_played'      => '1',
			'_wpcm_match_runs' => serialize( // phpcs:ignore
				array(
					'home' => '200',
					'away' => '150',
				)
			),
		);
		if ( null !== $wickets ) {
			$meta['_wpcm_match_wickets'] = serialize( $wickets ); // phpcs:ignore
		}
		$match = $this->create_match( $this->home, $this->away, array( 'meta' => $meta ) );

		$this->assertSame( array( $home, $away ), array_slice( wpcm_get_match_result( $match ), 1, 2 ) );

		update_option( 'wpcm_match_title_format', '%away% vs %home%' );
		$this->assertSame( array( $away, $home ), array_slice( wpcm_get_match_result( $match ), 1, 2 ) );
	}

	/**
	 * Quick edit and the edit screen store '' when "Played?" is unticked. A match never saved with
	 * it has no value.
	 */
	public function test_result_cricket_outcome_is_blank_until_the_match_is_played() {
		update_option( 'wpcm_sport', 'cricket' );
		$match = $this->create_match( $this->home, $this->away, array(
			'meta' => array(
				'_wpcm_match_runs'      => serialize( // phpcs:ignore
					array(
						'home' => '200',
						'away' => '150',
					)
				),
				'_wpcm_cricket_outcome' => array( 'won_by', '50', 'runs' ),
			),
		) );

		foreach ( array( '%home% vs %away%', '%away% vs %home%' ) as $format ) {
			update_option( 'wpcm_match_title_format', $format );

			delete_post_meta( $match, 'wpcm_played' );
			$this->assertSame( array( '', '-', '-', '-' ), wpcm_get_match_result( $match ), $format );

			update_post_meta( $match, 'wpcm_played', '' );
			$this->assertSame( array( '', '-', '-', '-' ), wpcm_get_match_result( $match ), $format );

			update_post_meta( $match, 'wpcm_played', '1' );
			$this->assertSame( 'Won by 50 runs', wpcm_get_match_result( $match )[0], $format );
		}
	}

	public function test_result_individual_sport() {
		$played = $this->create_match( $this->home, null, array(
			'meta' => array(
				'wpcm_played'     => '1',
				'wpcm_home_goals' => '12.5',
			),
		) );

		$this->assertSame( array( '12.5', '12.5', '', '-' ), wpcm_get_match_result( $played ) );
	}

	// -----------------------------------------------------------------------
	// wpcm_get_match_comp() / wpcm_get_match_team()
	// -----------------------------------------------------------------------

	public function test_match_comp_returns_name_label_and_round() {
		$comp = $this->create_term( 'Premier League', 'wpcm_comp' );
		update_option( "taxonomy_term_$comp", array( 'wpcm_comp_label' => 'EPL' ) );
		$match = $this->create_match( $this->home, $this->away, array(
			'terms' => array( 'wpcm_comp' => array( $comp ) ),
			'meta'  => array( 'wpcm_comp_status' => 'Round 3' ),
		) );

		$this->assertSame( array( 'Premier League', 'EPL', 'Round 3' ), wpcm_get_match_comp( $match ) );
	}

	public function test_match_comp_label_falls_back_to_name() {
		$comp  = $this->create_term( 'FA Cup', 'wpcm_comp' );
		$match = $this->create_match( $this->home, $this->away, array( 'terms' => array( 'wpcm_comp' => array( $comp ) ) ) );

		$this->assertSame( array( 'FA Cup', 'FA Cup', '' ), wpcm_get_match_comp( $match ) );
	}

	public function test_match_comp_without_comp_is_empty() {
		$match = $this->create_match( $this->home, $this->away );

		$this->assertSame( array( '', '', '' ), wpcm_get_match_comp( $match ) );
	}

	public function test_match_comp_name_and_label_come_from_the_same_term() {
		$cup    = $this->create_term( 'Cup', 'wpcm_comp' );
		$league = $this->create_term( 'League', 'wpcm_comp' );
		update_option( "taxonomy_term_$league", array( 'wpcm_comp_label' => 'LGE' ) );
		$match = $this->create_match( $this->home, $this->away, array( 'terms' => array( 'wpcm_comp' => array( $cup, $league ) ) ) );

		$comp  = wpcm_get_match_comp( $match );
		$names = array(
			'Cup'    => 'Cup',
			'League' => 'LGE',
		);

		$this->assertSame( $names[ $comp[0] ], $comp[1], 'The label must belong to the competition whose name is returned.' );
	}

	public function test_match_team_returns_name_and_label() {
		$team = $this->create_term( 'First Team', 'wpcm_team' );
		update_option( "taxonomy_term_$team", array( 'wpcm_team_label' => '1st XI' ) );
		$match = $this->create_match( $this->home, $this->away, array( 'terms' => array( 'wpcm_team' => array( $team ) ) ) );

		$this->assertSame( array( 'First Team', '1st XI' ), wpcm_get_match_team( $match ) );
		$this->assertSame( array( '', '' ), wpcm_get_match_team( $this->create_match( $this->home, $this->away ) ) );
	}

	// -----------------------------------------------------------------------
	// wpcm_get_match_clubs() / wpcm_get_match_opponents()
	// -----------------------------------------------------------------------

	public function test_match_clubs_names_and_abbreviations() {
		$match = $this->create_match( $this->home, $this->away );

		$this->assertSame( array( 'Home Town', 'Away Rovers' ), wpcm_get_match_clubs( $match ) );
		$this->assertSame( array( 'HTN', 'AWA' ), wpcm_get_match_clubs( $match, true ) );

		update_option( 'wpcm_match_title_format', '%away% vs %home%' );
		$this->assertSame( array( 'Away Rovers', 'Home Town' ), wpcm_get_match_clubs( $match ) );
		$this->assertSame( array( 'AWA', 'HTN' ), wpcm_get_match_clubs( $match, true ) );
	}

	public function test_match_clubs_uses_team_label_for_default_club() {
		$team = $this->create_term( 'Reserves', 'wpcm_team' );
		update_option( "taxonomy_term_$team", array( 'wpcm_team_label' => 'Home Town Reserves' ) );
		$match = $this->create_match( $this->home, $this->away, array( 'terms' => array( 'wpcm_team' => array( $team ) ) ) );

		$this->assertSame( array( 'Home Town Reserves', 'Away Rovers' ), wpcm_get_match_clubs( $match ) );
	}

	public function test_match_clubs_individual_sport() {
		$match = $this->create_match( $this->home );

		$this->assertSame( array( 'Home Town', '' ), wpcm_get_match_clubs( $match ) );
		$this->assertSame( array( 'HTN', '' ), wpcm_get_match_clubs( $match, true ) );
	}

	public function test_match_opponents_from_both_sides() {
		$home_game = $this->create_match( $this->home, $this->away );
		$away_game = $this->create_match( $this->away, $this->home );

		$this->assertSame( 'Away Rovers', wpcm_get_match_opponents( $home_game ) );
		$this->assertSame( 'Away Rovers', wpcm_get_match_opponents( $away_game ) );
		$this->assertSame( 'AWA', wpcm_get_match_opponents( $home_game, true ) );
		$this->assertSame( 'AWA', wpcm_get_match_opponents( $away_game, true ) );
	}

	public function test_match_opponents_works_when_default_club_option_is_an_integer() {
		// The setup wizard stores the club ID as an integer, and a persistent
		// object cache hands that integer back from get_option().
		$this->set_default_club_as_integer( $this->home );
		$match = $this->create_match( $this->home, $this->away );

		$this->assertSame( 'Away Rovers', wpcm_get_match_opponents( $match ) );
	}

	public function test_match_opponents_empty_when_default_club_not_involved() {
		$other = $this->create_club( 'Other' );
		$match = $this->create_match( $other, $this->away );

		$this->assertSame( '', wpcm_get_match_opponents( $match ) );
		$this->assertSame( '', wpcm_get_match_opponents( $this->create_match( $this->home ) ) );
	}

	// -----------------------------------------------------------------------
	// wpcm_get_match_badges()
	// -----------------------------------------------------------------------

	public function test_match_badges_use_placeholder_without_thumbnail() {
		$match  = $this->create_match( $this->home, $this->away );
		$badges = wpcm_get_match_badges( $match, 'crest-small' );

		$this->assertCount( 2, $badges );
		$this->assertStringContainsString( '<img', $badges[0] );
		$this->assertStringContainsString( '<img', $badges[1] );
	}

	public function test_match_badges_use_club_thumbnail_and_respect_format() {
		$attachment = $this->create_image_attachment( 'canola' );
		set_post_thumbnail( $this->away, $attachment );
		$match = $this->create_match( $this->home, $this->away );

		$badges = wpcm_get_match_badges( $match, 'crest-small' );
		$this->assertStringContainsString( 'canola', $badges[1] );
		$this->assertStringNotContainsString( 'canola', $badges[0] );

		update_option( 'wpcm_match_title_format', '%away% vs %home%' );
		$badges = wpcm_get_match_badges( $match, 'crest-small' );
		$this->assertStringContainsString( 'canola', $badges[0] );

		$single = wpcm_get_match_badges( $this->create_match( $this->away ), 'crest-small' );
		$this->assertStringContainsString( 'canola', $single[0] );
		$this->assertSame( '', $single[1] );
	}

	// -----------------------------------------------------------------------
	// wpcm_get_match_venue()
	// -----------------------------------------------------------------------

	public function test_match_venue_with_address_and_capacity() {
		$venue = wp_insert_term( 'The Ground', 'wpcm_venue', array( 'description' => 'Lovely' ) );
		update_option( 'taxonomy_term_' . $venue['term_id'], array(
			'wpcm_address'  => '1 High Street',
			'wpcm_capacity' => '5000',
		) );
		$match = $this->create_match( $this->home, $this->away, array( 'terms' => array( 'wpcm_venue' => array( $venue['term_id'] ) ) ) );

		$info = wpcm_get_match_venue( $match );

		$this->assertSame( 'The Ground', $info['name'] );
		$this->assertSame( (int) $venue['term_id'], (int) $info['id'] );
		$this->assertSame( 'Lovely', $info['description'] );
		$this->assertSame( '1 High Street', $info['address'] );
		$this->assertSame( '5000', $info['capacity'] );
		$this->assertSame( 'H', $info['status'] );
	}

	public function test_match_venue_without_term_meta_has_all_keys() {
		$venue = $this->create_term( 'No Meta Park', 'wpcm_venue' );
		$match = $this->create_match( $this->home, $this->away, array( 'terms' => array( 'wpcm_venue' => array( $venue ) ) ) );

		$info = wpcm_get_match_venue( $match );

		$this->assertArrayHasKey( 'address', $info );
		$this->assertArrayHasKey( 'capacity', $info );
		$this->assertNull( $info['address'] );
	}

	public function test_match_venue_with_partial_term_meta_does_not_error() {
		$venue = $this->create_term( 'Partial Park', 'wpcm_venue' );
		update_option( "taxonomy_term_$venue", array( 'wpcm_capacity' => '100' ) );
		$match = $this->create_match( $this->home, $this->away, array( 'terms' => array( 'wpcm_venue' => array( $venue ) ) ) );

		$info = wpcm_get_match_venue( $match );

		$this->assertNull( $info['address'] );
		$this->assertSame( '100', $info['capacity'] );
	}

	public function test_match_venue_status_home_away_neutral() {
		$this->assertSame( 'H', wpcm_get_match_venue( $this->create_match( $this->home, $this->away ) )['status'] );
		$this->assertSame( 'A', wpcm_get_match_venue( $this->create_match( $this->away, $this->home ) )['status'] );
		$neutral = $this->create_match( $this->home, $this->away, array( 'meta' => array( 'wpcm_neutral' => '1' ) ) );
		$this->assertSame( 'N', wpcm_get_match_venue( $neutral )['status'] );

		$info = wpcm_get_match_venue( $this->create_match( $this->home, $this->away ) );
		$this->assertNull( $info['name'] );
	}

	public function test_match_venue_status_when_default_club_option_is_an_integer() {
		$this->set_default_club_as_integer( $this->home );

		$this->assertSame( 'H', wpcm_get_match_venue( $this->create_match( $this->home, $this->away ) )['status'] );
	}

	// -----------------------------------------------------------------------
	// get_wpcm_match_player_stats() / wpcm_match_post_input()
	// -----------------------------------------------------------------------

	public function test_get_match_player_stats_returns_stored_players() {
		$players = array(
			'lineup' => array(
				11 => array(
					'checked' => '1',
					'goals'   => '2',
				),
			),
		);
		$match   = $this->create_match( $this->home, $this->away, array( 'meta' => array( 'wpcm_players' => $players ) ) );

		$this->assertSame( $players, get_wpcm_match_player_stats( $match ) );
	}

	public function test_post_input_mirrors_filter_input_contract() {
		$_POST = wp_slash( array(
			'text'  => "O'Neil",
			'num'   => '12',
			'bad'   => 'abc',
			'arr'   => array( 'home' => '1' ),
			'empty' => '',
		) );

		$this->assertNull( wpcm_match_post_input( 'missing' ) );
		$this->assertSame( "O'Neil", wpcm_match_post_input( 'text', FILTER_UNSAFE_RAW ), 'Values are unslashed.' );
		$this->assertSame( 12, wpcm_match_post_input( 'num', FILTER_VALIDATE_INT ) );
		$this->assertFalse( wpcm_match_post_input( 'bad', FILTER_VALIDATE_INT ) );
		$this->assertFalse( wpcm_match_post_input( 'empty', FILTER_VALIDATE_INT ) );
		$this->assertSame( array( 'home' => '1' ), wpcm_match_post_input( 'arr', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY ) );
		$this->assertFalse( wpcm_match_post_input( 'arr', FILTER_UNSAFE_RAW ), 'Arrays fail scalar filters.' );
		$this->assertFalse( wpcm_match_post_input( 'text', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY ), 'Scalars fail array filters.' );
	}

	/**
	 * Run the player sort AJAX handler, turning wp_die() into an exception.
	 *
	 * @param string $order Comma separated IDs.
	 *
	 * @return string The wp_die() message.
	 */
	private function run_item_order( $order ) {
		$this->set_meta_box_request( array( 'order' => $order ) );
		$_POST['wpcm_nonce'] = $_POST['wpclubmanager_meta_nonce'];

		$handler = function () {
			return function ( $message ) {
				throw new RuntimeException( (string) $message );
			};
		};
		add_filter( 'wp_die_handler', $handler );
		try {
			wpcm_match_players_item_order();
			$message = 'no wp_die';
		} catch ( RuntimeException $e ) {
			$message = $e->getMessage();
		}
		remove_filter( 'wp_die_handler', $handler );

		return $message;
	}

	public function test_player_sort_sets_menu_order_of_players() {
		$first  = self::factory()->post->create( array( 'post_type' => 'wpcm_player' ) );
		$second = self::factory()->post->create( array( 'post_type' => 'wpcm_player' ) );

		$this->assertSame( '1', $this->run_item_order( $second . ',' . $first ) );

		$this->assertSame( 0, get_post( $second )->menu_order );
		$this->assertSame( 1, get_post( $first )->menu_order );
	}

	public function test_player_sort_leaves_other_post_types_alone() {
		$page   = self::factory()->post->create( array(
			'post_type'  => 'page',
			'menu_order' => 7,
		) );
		$player = self::factory()->post->create( array( 'post_type' => 'wpcm_player' ) );

		$this->run_item_order( $page . ',' . $player );

		$this->assertSame( 7, get_post( $page )->menu_order, 'A match editor could reorder any post.' );
		$this->assertSame( 0, get_post( $player )->menu_order );
	}

	public function test_player_sort_requires_nonce() {
		$player = self::factory()->post->create( array(
			'post_type'  => 'wpcm_player',
			'menu_order' => 3,
		) );
		$this->set_meta_box_request( array( 'order' => (string) $player ) );
		$_POST['wpcm_nonce'] = 'bad';

		$handler = function () {
			return function ( $message ) {
				throw new RuntimeException( (string) $message );
			};
		};
		add_filter( 'wp_die_handler', $handler );
		try {
			wpcm_match_players_item_order();
			$this->fail( 'wp_die() was not called.' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'Permissions check failed', $e->getMessage() );
		}
		remove_filter( 'wp_die_handler', $handler );

		$this->assertSame( 3, get_post( $player )->menu_order );
	}
}

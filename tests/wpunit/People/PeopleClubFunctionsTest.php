<?php
/**
 * Tests for includes/wpcm-club-functions.php.
 */
class PeopleClubFunctionsTest extends WPCMTestCase {

	/** @var int */
	private $home;

	/** @var int */
	private $rival;

	public function _setUp() {
		parent::_setUp();
		$this->home  = $this->club( 'Home Town FC' );
		$this->rival = $this->club( 'Rival United' );
		update_option( 'wpcm_default_club', $this->home );
	}

	public function _tearDown() {
		delete_option( 'wpcm_default_club' );
		parent::_tearDown();
	}

	private function club( $title, $args = array() ) {
		return self::factory()->post->create( array_merge( array(
			'post_type'   => 'wpcm_club',
			'post_title'  => $title,
			'post_status' => 'publish',
		), $args ) );
	}

	/**
	 * Create a match between two clubs.
	 *
	 * @param int        $home_club  Home club.
	 * @param int        $away_club  Away club.
	 * @param int|string $home_goals Home goals.
	 * @param int|string $away_goals Away goals.
	 * @param array      $meta       Extra meta.
	 * @param array      $args       Post args.
	 * @return int
	 */
	private function match( $home_club, $away_club, $home_goals, $away_goals, $meta = array(), $args = array() ) {
		$id = self::factory()->post->create( array_merge( array(
			'post_type'   => 'wpcm_match',
			'post_status' => 'publish',
		), $args ) );
		update_post_meta( $id, 'wpcm_home_club', $home_club );
		update_post_meta( $id, 'wpcm_away_club', $away_club );
		update_post_meta( $id, 'wpcm_home_goals', $home_goals );
		update_post_meta( $id, 'wpcm_away_goals', $away_goals );
		update_post_meta( $id, 'wpcm_played', '1' );
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}
		return $id;
	}

	// -----------------------------------------------------------------------
	// Head to head.
	// -----------------------------------------------------------------------

	public function test_head_to_heads_only_returns_matches_between_the_two_clubs() {
		$other = $this->club( 'Other City' );
		$a     = $this->match( $this->home, $this->rival, 2, 1 );
		$b     = $this->match( $this->rival, $this->home, 0, 0 );
		$this->match( $this->home, $other, 3, 0 );
		$this->match( $other, $this->rival, 1, 1 );

		$ids = wp_list_pluck( wpcm_head_to_heads( $this->rival ), 'ID' );
		sort( $ids );
		$this->assertSame( array( $a, $b ), $ids );
	}

	public function test_head_to_head_count_wins_draws_losses_from_default_club_view() {
		$matches = array(
			get_post( $this->match( $this->home, $this->rival, 2, 1 ) ), // home win.
			get_post( $this->match( $this->rival, $this->home, 0, 3 ) ), // away win.
			get_post( $this->match( $this->rival, $this->home, 2, 0 ) ), // away loss.
			get_post( $this->match( $this->home, $this->rival, 1, 1 ) ), // draw.
			get_post( $this->match( $this->home, $this->rival, 10, 9 ) ), // home win, string compare trap.
		);

		$outcome = wpcm_head_to_head_count( $matches );
		$this->assertSame( array( 'total' => 5, 'wins' => 3, 'draws' => 1, 'losses' => 1 ), $outcome );
	}

	public function test_head_to_head_count_skips_postponed_and_walkovers() {
		$matches = array(
			get_post( $this->match( $this->home, $this->rival, '', '', array( '_wpcm_postponed' => '1', '_wpcm_walkover' => '' ) ) ),
			get_post( $this->match( $this->home, $this->rival, 3, 0, array( '_wpcm_postponed' => '1', '_wpcm_walkover' => 'home_win' ) ) ),
			get_post( $this->match( $this->home, $this->rival, 0, 3, array( '_wpcm_postponed' => '1', '_wpcm_walkover' => 'away_win' ) ) ),
			get_post( $this->match( $this->home, $this->rival, 1, 0 ) ),
		);

		$outcome = wpcm_head_to_head_count( $matches );
		$this->assertSame( array( 'total' => 1, 'wins' => 1, 'draws' => 0, 'losses' => 0 ), $outcome );
	}

	/**
	 * The edit screen used to keep the walkover when Postponed was unticked, so a match
	 * that was later played can still have one stored.
	 */
	public function test_head_to_head_count_includes_played_matches_with_an_old_walkover() {
		$matches = array(
			get_post( $this->match( $this->home, $this->rival, '2', '1', array( '_wpcm_postponed' => '', '_wpcm_walkover' => 'away_win' ) ) ),
			get_post( $this->match( $this->rival, $this->home, '2', '1', array( '_wpcm_postponed' => '', '_wpcm_walkover' => 'away_win' ) ) ),
			get_post( $this->match( $this->home, $this->rival, '1', '1', array( '_wpcm_postponed' => '', '_wpcm_walkover' => 'home_win' ) ) ),
			// Not played yet, so still left out.
			get_post( $this->match( $this->home, $this->rival, '0', '0', array( 'wpcm_played' => '', '_wpcm_postponed' => '', '_wpcm_walkover' => 'home_win' ) ) ),
		);

		$outcome = wpcm_head_to_head_count( $matches );
		$this->assertSame( array( 'total' => 3, 'wins' => 1, 'draws' => 1, 'losses' => 1 ), $outcome );
	}

	/**
	 * A published match with no result yet (wpcm_played empty) was counted as a draw.
	 */
	public function test_head_to_head_count_ignores_unplayed_matches() {
		$matches = array(
			get_post( $this->match( $this->home, $this->rival, '', '', array( 'wpcm_played' => '' ) ) ),
			get_post( $this->match( $this->home, $this->rival, 2, 0 ) ),
		);

		$outcome = wpcm_head_to_head_count( $matches );
		$this->assertSame( 1, $outcome['total'] );
		$this->assertSame( 0, $outcome['draws'] );
		$this->assertSame( 1, $outcome['wins'] );
	}

	/**
	 * A played cricket match, stored the way each save path stores it.
	 *
	 * @param int        $home_club Home club.
	 * @param int        $away_club Away club.
	 * @param array      $runs      Home and away runs.
	 * @param array|null $extras    Home and away extras. The edit screen saves them, the importer doesn't.
	 * @param array|null $goals     Home and away goals. The importer and quick edit save them, the edit screen doesn't.
	 * @return WP_Post
	 */
	private function cricket_match( $home_club, $away_club, $runs, $extras = null, $goals = null ) {
		$id = $this->match( $home_club, $away_club, '', '' );
		delete_post_meta( $id, 'wpcm_home_goals' );
		delete_post_meta( $id, 'wpcm_away_goals' );
		$sides = array( 'home', 'away' );
		if ( $runs ) {
			update_post_meta( $id, '_wpcm_match_runs', maybe_serialize( array_combine( $sides, $runs ) ) );
		}
		if ( $extras ) {
			update_post_meta( $id, '_wpcm_match_extras', maybe_serialize( array_combine( $sides, $extras ) ) );
		}
		if ( $goals ) {
			update_post_meta( $id, 'wpcm_goals', maybe_serialize( array( 'total' => array_combine( $sides, $goals ) ) ) );
			update_post_meta( $id, 'wpcm_home_goals', $goals[0] );
			update_post_meta( $id, 'wpcm_away_goals', $goals[1] );
		}
		return get_post( $id );
	}

	public function test_head_to_head_count_uses_cricket_runs_and_extras() {
		update_option( 'wpcm_sport', 'cricket' );
		$h = $this->home;
		$r = $this->rival;

		$cases = array(
			'edit screen, home win'            => array( 'wins', $this->cricket_match( $h, $r, array( '200', '150' ), array( '0', '0' ) ) ),
			'edit screen, away win'            => array( 'wins', $this->cricket_match( $r, $h, array( '90', '100' ), array( '5', '5' ) ) ),
			'edit screen, extras win it'       => array( 'wins', $this->cricket_match( $h, $r, array( '150', '160' ), array( '20', '0' ) ) ),
			'edit screen, extras level it'     => array( 'draws', $this->cricket_match( $h, $r, array( '150', '160' ), array( '10', '' ) ) ),
			'quick edited, extras win it'      => array( 'wins', $this->cricket_match( $h, $r, array( '150', '160' ), array( '20', '0' ), array( '150', '160' ) ) ),
			'quick edited, extras lose it'     => array( 'losses', $this->cricket_match( $r, $h, array( '150', '160' ), array( '20', '0' ), array( '150', '160' ) ) ),
			'imported, no extras'              => array( 'losses', $this->cricket_match( $h, $r, array( '99', '100' ), null, array( '99', '100' ) ) ),
			'imported before runs were stored' => array( 'wins', $this->cricket_match( $h, $r, null, null, array( '200', '150' ) ) ),
			// The edit screen shows missing runs and extras as 0 and saves them, but leaves the goals alone.
			'imported, then updated'           => array( 'wins', $this->cricket_match( $h, $r, array( '0', '0' ), array( '0', '0' ), array( '200', '150' ) ) ),
			'edit screen, 0-0'                 => array( 'draws', $this->cricket_match( $h, $r, array( '0', '0' ), array( '0', '0' ) ) ),
		);

		foreach ( $cases as $name => $case ) {
			list( $expected, $match ) = $case;

			$outcome = wpcm_head_to_head_count( array( $match ) );
			$this->assertSame( 1, $outcome['total'], $name );
			$this->assertSame( 1, $outcome[ $expected ], $name );
			$this->assertSame( 1, $outcome['wins'] + $outcome['draws'] + $outcome['losses'], $name );

			if ( in_array( $name, array( 'imported before runs were stored', 'imported, then updated' ), true ) ) {
				// The match outcome doesn't fall back to the goals.
				continue;
			}

			$names = array(
				'win'  => 'wins',
				'draw' => 'draws',
				'loss' => 'losses',
			);
			$this->assertSame( $expected, $names[ wpcm_get_match_outcome( $match->ID ) ], $name . ': agrees with the match outcome.' );
		}
	}

	public function test_head_to_head_count_ignores_leftover_runs_for_other_sports() {
		update_option( 'wpcm_sport', 'soccer' );

		$outcome = wpcm_head_to_head_count( array( $this->cricket_match( $this->home, $this->rival, array( '1', '9' ), null, array( '2', '1' ) ) ) );

		$this->assertSame( 1, $outcome['wins'] );
	}

	public function test_head_to_head_count_is_filterable() {
		$filter = function ( $outcome ) {
			$outcome['extra'] = true;
			return $outcome;
		};
		add_filter( 'wpcm_head_to_head_count', $filter );
		$outcome = wpcm_head_to_head_count( array() );
		remove_filter( 'wpcm_head_to_head_count', $filter );

		$this->assertSame( 0, $outcome['total'] );
		$this->assertTrue( $outcome['extra'] );
	}

	// -----------------------------------------------------------------------
	// Venue and details.
	// -----------------------------------------------------------------------

	public function test_get_club_venue_reads_term_and_term_option() {
		$term = wp_insert_term( 'Main Stadium', 'wpcm_venue', array( 'description' => 'Big ground' ) );
		update_option( 'taxonomy_term_' . $term['term_id'], array(
			'wpcm_address'  => '1 High Street',
			'wpcm_capacity' => '20000',
		) );
		wp_set_object_terms( $this->home, (int) $term['term_id'], 'wpcm_venue' );

		$venue = get_club_venue( $this->home );
		$this->assertSame( 'Main Stadium', $venue['name'] );
		$this->assertSame( (int) $term['term_id'], $venue['id'] );
		$this->assertSame( 'Big ground', $venue['description'] );
		$this->assertSame( '1 High Street', $venue['address'] );
		$this->assertSame( '20000', $venue['capacity'] );
	}

	public function test_get_club_venue_without_term_meta_and_without_venue() {
		$term = wp_insert_term( 'Bare Ground', 'wpcm_venue' );
		wp_set_object_terms( $this->home, (int) $term['term_id'], 'wpcm_venue' );
		$venue = get_club_venue( $this->home );
		$this->assertFalse( $venue['address'] );
		$this->assertFalse( $venue['capacity'] );

		$this->assertFalse( get_club_venue( $this->rival ) );
	}

	public function test_get_club_details_reads_meta() {
		update_post_meta( $this->home, '_wpcm_club_abbr', 'HTF' );
		update_post_meta( $this->home, '_wpcm_club_formed', '1888' );
		update_post_meta( $this->home, '_wpcm_club_primary_color', '#ff0000' );
		update_post_meta( $this->home, '_wpcm_club_secondary_color', '#ffffff' );
		update_post_meta( $this->home, '_wpcm_club_website', 'https://example.com' );
		update_post_meta( $this->home, '_wpcm_club_honours', 'League 1999' );

		$details = get_club_details( get_post( $this->home ) );
		$this->assertSame( 'HTF', $details['abbr'] );
		$this->assertSame( '1888', $details['formed'] );
		$this->assertSame( '#ff0000', $details['primary_color'] );
		$this->assertSame( '#ffffff', $details['secondary_color'] );
		$this->assertSame( 'https://example.com', $details['website'] );
		$this->assertSame( 'League 1999', $details['honours'] );
		$this->assertFalse( $details['venue'] );
		$this->assertSame( '', $details['badge'] );
	}

	public function test_child_club_inherits_missing_details_from_parent() {
		update_post_meta( $this->home, '_wpcm_club_abbr', 'HTF' );
		update_post_meta( $this->home, '_wpcm_club_formed', '1888' );
		update_post_meta( $this->home, '_wpcm_club_primary_color', '#ff0000' );
		update_post_meta( $this->home, '_wpcm_club_secondary_color', '#00ff00' );
		update_post_meta( $this->home, '_wpcm_club_website', 'https://example.com' );
		update_post_meta( $this->home, '_wpcm_club_honours', 'Cup 2001' );
		$term = wp_insert_term( 'Parent Ground', 'wpcm_venue' );
		wp_set_object_terms( $this->home, (int) $term['term_id'], 'wpcm_venue' );

		$child = $this->club( 'Home Town FC Reserves', array( 'post_parent' => $this->home ) );
		update_post_meta( $child, '_wpcm_club_formed', '1950' );

		$details = get_club_details( get_post( $child ) );
		$this->assertSame( 'HTF', $details['abbr'] );
		$this->assertSame( '1950', $details['formed'], 'Own value wins over the parent.' );
		$this->assertSame( '#ff0000', $details['primary_color'] );
		$this->assertSame( '#00ff00', $details['secondary_color'] );
		$this->assertSame( 'https://example.com', $details['website'] );
		$this->assertSame( 'Cup 2001', $details['honours'] );
		$this->assertSame( 'Parent Ground', $details['venue']['name'] );
	}

	// -----------------------------------------------------------------------
	// Abbreviation.
	// -----------------------------------------------------------------------

	public function test_abbreviation_uses_meta_uppercased() {
		update_post_meta( $this->home, '_wpcm_club_abbr', 'htf' );
		$this->assertSame( 'HTF', get_club_abbreviation( $this->home ) );
	}

	public function test_abbreviation_falls_back_to_first_three_letters_without_spaces() {
		$this->assertSame( 'HOM', get_club_abbreviation( $this->home ) );
		$this->assertSame( 'ACM', get_club_abbreviation( $this->club( 'AC Milan' ) ) );
	}

	/**
	 * substr() on bytes cut "Brøndby" mid character and strtoupper() left
	 * accented letters lower case.
	 */
	public function test_abbreviation_handles_multibyte_names() {
		$abbr = get_club_abbreviation( $this->club( 'Brøndby IF' ) );
		$this->assertTrue( mb_check_encoding( $abbr, 'UTF-8' ), 'Abbreviation must be valid UTF-8.' );
		$this->assertSame( 'BRØ', $abbr );
		$this->assertSame( 'ÉVI', get_club_abbreviation( $this->club( 'évian' ) ) );
	}

	/**
	 * get_the_title() returns "&#038;" for "&", which was cut into a broken entity.
	 */
	public function test_abbreviation_does_not_cut_html_entities() {
		$this->assertSame( 'A&B', get_club_abbreviation( $this->club( 'A & B Rovers' ) ) );
	}

	// -----------------------------------------------------------------------
	// club_matches_list().
	// -----------------------------------------------------------------------

	public function test_club_matches_list_returns_current_season_matches_for_club() {
		$old    = wp_insert_term( 'Old ' . uniqid(), 'wpcm_season' );
		$season = wp_insert_term( 'Current ' . uniqid(), 'wpcm_season' );
		update_term_meta( $season['term_id'], 'tax_position', 1 );
		update_term_meta( $old['term_id'], 'tax_position', 2 );

		$in_season   = $this->match( $this->home, $this->rival, 1, 0 );
		$future      = $this->match( $this->rival, $this->home, '', '', array( 'wpcm_played' => '' ), array(
			'post_status' => 'future',
			'post_date'   => gmdate( 'Y-m-d H:i:s', time() + WEEK_IN_SECONDS ),
		) );
		$old_season  = $this->match( $this->home, $this->rival, 1, 0 );
		$other_clubs = $this->match( $this->club( 'X' ), $this->club( 'Y' ), 1, 0 );
		wp_set_object_terms( $in_season, (int) $season['term_id'], 'wpcm_season' );
		wp_set_object_terms( $future, (int) $season['term_id'], 'wpcm_season' );
		wp_set_object_terms( $old_season, (int) $old['term_id'], 'wpcm_season' );
		wp_set_object_terms( $other_clubs, (int) $season['term_id'], 'wpcm_season' );

		$current = get_current_season();
		$ids     = wp_list_pluck( club_matches_list( $this->rival ), 'ID' );
		sort( $ids );
		$this->assertSame( (int) $season['term_id'], $current['id'], 'Season in position 1 is current.' );
		$this->assertSame( array( $in_season, $future ), $ids );
	}
}

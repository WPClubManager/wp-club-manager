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
			get_post( $this->match( $this->home, $this->rival, '', '', array( '_wpcm_postponed' => '1' ) ) ),
			get_post( $this->match( $this->home, $this->rival, 3, 0, array( '_wpcm_walkover' => 'home_win' ) ) ),
			get_post( $this->match( $this->home, $this->rival, 1, 0 ) ),
		);

		$outcome = wpcm_head_to_head_count( $matches );
		$this->assertSame( 1, $outcome['total'] );
		$this->assertSame( 1, $outcome['wins'] );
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

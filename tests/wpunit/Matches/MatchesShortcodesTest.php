<?php
/**
 * Tests for the match shortcodes: match_list, match_calendar, match_opponents, wpcm_matches.
 */

require_once __DIR__ . '/MatchesTestCase.php';

class MatchesShortcodesTest extends MatchesTestCase {

	/** @var int */
	private $home;

	/** @var int */
	private $away;

	public function _setUp() {
		parent::_setUp();

		$this->home = $this->create_club( 'Home Town', array( '_wpcm_club_abbr' => 'HTN' ) );
		$this->away = $this->create_club( 'Away Rovers' );
		update_option( 'wpcm_default_club', (string) $this->home );
		update_option( 'time_format', 'H:i' );
	}

	/**
	 * Run a shortcode class output() directly with an attributes array.
	 *
	 * @param string       $class Shortcode class.
	 * @param array|string $atts  Attributes.
	 *
	 * @return string
	 */
	private function sc( $class, $atts = array() ) {
		return $this->capture( array( $class, 'output' ), array( $atts ) );
	}

	/**
	 * Escaped match link, as printed by the templates.
	 *
	 * @param int $id Match ID.
	 *
	 * @return string
	 */
	private function link( $id ) {
		return esc_url( get_post_permalink( $id, false, true ) );
	}

	// -----------------------------------------------------------------------
	// [match_list]
	// -----------------------------------------------------------------------

	public function test_match_list_without_attributes_with_cache_enabled() {
		update_option( 'wpcm_disable_cache', 'no' );
		$this->create_result( $this->home, $this->away, 1, 0 );

		$html = do_shortcode( '[match_list]' );

		$this->assertStringContainsString( 'wpcm-matches-list', $html );
	}

	public function test_match_list_renders_matches_in_date_order() {
		$later   = $this->create_result( $this->home, $this->away, 2, 1, array( 'post_date' => '2024-03-09 15:00:00' ) );
		$earlier = $this->create_result( $this->away, $this->home, 0, 3, array( 'post_date' => '2024-03-02 15:00:00' ) );

		$html = $this->sc( 'WPCM_Shortcode_Match_List', array( 'title' => 'Our <Results>' ) );

		$this->assertStringContainsString( '<h3>Our &lt;Results&gt;</h3>', $html );
		$this->assertStringContainsString( '2 - 1', $html );
		$this->assertStringContainsString( 'Sat 02 Mar', $html );
		$this->assertLessThan( strpos( $html, $this->link( $later ) ), strpos( $html, $this->link( $earlier ) ) );

		$desc = $this->sc( 'WPCM_Shortcode_Match_List', array( 'order' => 'DESC' ) );
		$this->assertLessThan( strpos( $desc, $this->link( $earlier ) ), strpos( $desc, $this->link( $later ) ) );
	}

	public function test_match_list_shows_kickoff_time_for_fixtures() {
		$this->create_match( $this->home, $this->away, array(
			'post_date'   => gmdate( 'Y', strtotime( '+1 year' ) ) . '-01-10 19:45:00',
			'post_status' => 'future',
		) );

		$this->assertStringContainsString( '19:45', $this->sc( 'WPCM_Shortcode_Match_List' ) );
	}

	public function test_match_list_limit() {
		$this->create_result( $this->home, $this->away, 1, 0, array( 'post_date' => '2024-03-02 15:00:00' ) );
		$this->create_result( $this->home, $this->away, 2, 0, array( 'post_date' => '2024-03-09 15:00:00' ) );

		$html = $this->sc( 'WPCM_Shortcode_Match_List', array( 'limit' => '1' ) );

		$this->assertSame( 1, substr_count( $html, 'wpcm-matches-list-item' ) );
	}

	public function test_match_list_empty_state_outputs_nothing() {
		$this->assertSame( '', trim( $this->sc( 'WPCM_Shortcode_Match_List' ) ) );
	}

	public function test_match_list_results_format_excludes_unplayed_matches() {
		$played   = $this->create_result( $this->home, $this->away, 1, 0 );
		$unplayed = $this->create_match( $this->home, $this->away, array( 'post_date' => '2024-03-03 15:00:00' ) );

		$html = $this->sc( 'WPCM_Shortcode_Match_List', array( 'format' => 'results' ) );

		$this->assertStringContainsString( $this->link( $played ), $html );
		$this->assertStringNotContainsString( $this->link( $unplayed ), $html );
	}

	public function test_match_list_fixtures_format_only_future() {
		$past   = $this->create_result( $this->home, $this->away, 1, 0 );
		$future = $this->create_match( $this->home, $this->away, array(
			'post_date'   => gmdate( 'Y', strtotime( '+1 year' ) ) . '-01-10 15:00:00',
			'post_status' => 'future',
		) );

		$html = $this->sc( 'WPCM_Shortcode_Match_List', array( 'format' => 'fixtures' ) );

		$this->assertStringContainsString( $this->link( $future ), $html );
		$this->assertStringNotContainsString( $this->link( $past ), $html );
	}

	public function test_match_list_unknown_format_does_not_error() {
		$this->create_result( $this->home, $this->away, 1, 0 );

		$this->assertStringContainsString( 'wpcm-matches-list-item', $this->sc( 'WPCM_Shortcode_Match_List', array( 'format' => 'all' ) ) );
	}

	public function test_match_list_home_and_away_venue_filter() {
		$home_game = $this->create_result( $this->home, $this->away, 1, 0 );
		$away_game = $this->create_result( $this->away, $this->home, 1, 0 );

		$home_html = $this->sc( 'WPCM_Shortcode_Match_List', array( 'venue' => 'home' ) );
		$away_html = $this->sc( 'WPCM_Shortcode_Match_List', array( 'venue' => 'away' ) );

		$this->assertStringContainsString( $this->link( $home_game ), $home_html );
		$this->assertStringNotContainsString( $this->link( $away_game ), $home_html );
		$this->assertStringContainsString( $this->link( $away_game ), $away_html );
		$this->assertStringNotContainsString( $this->link( $home_game ), $away_html );
	}

	public function test_match_list_club_mode_hides_other_clubs_matches() {
		$other = $this->create_club( 'Other' );
		$match = $this->create_result( $other, $this->away, 1, 0 );

		$this->assertStringNotContainsString( $this->link( $match ), $this->sc( 'WPCM_Shortcode_Match_List' ) );

		update_option( 'wpcm_mode', 'league' );
		$this->assertStringContainsString( $this->link( $match ), $this->sc( 'WPCM_Shortcode_Match_List' ) );
	}

	public function test_match_list_taxonomy_filters() {
		$comp   = $this->create_term( 'Cup', 'wpcm_comp' );
		$season = $this->create_term( '2024', 'wpcm_season' );
		$team   = $this->create_term( 'Firsts', 'wpcm_team' );
		$tagged = $this->create_result( $this->home, $this->away, 1, 0, array(
			'terms' => array(
				'wpcm_comp'   => array( $comp ),
				'wpcm_season' => array( $season ),
				'wpcm_team'   => array( $team ),
			),
		) );
		$plain  = $this->create_result( $this->home, $this->away, 2, 0 );

		foreach ( array( 'comp' => $comp, 'season' => $season, 'team' => $team ) as $key => $id ) {
			$html = $this->sc( 'WPCM_Shortcode_Match_List', array( $key => (string) $id ) );
			$this->assertStringContainsString( $this->link( $tagged ), $html, $key );
			$this->assertStringNotContainsString( $this->link( $plain ), $html, $key );
		}
	}

	public function test_match_list_month_date_range() {
		$march = $this->create_result( $this->home, $this->away, 1, 0, array( 'post_date' => '2024-03-02 15:00:00' ) );
		$april = $this->create_result( $this->home, $this->away, 1, 0, array( 'post_date' => '2024-04-06 15:00:00' ) );

		$html = $this->sc( 'WPCM_Shortcode_Match_List', array( 'date_range' => '4' ) );

		$this->assertStringContainsString( $this->link( $april ), $html );
		$this->assertStringNotContainsString( $this->link( $march ), $html );
	}

	public function test_match_list_competition_shown_by_default_and_when_set_to_1() {
		$comp = $this->create_term( 'Premier League', 'wpcm_comp' );
		$this->create_result( $this->home, $this->away, 1, 0, array( 'terms' => array( 'wpcm_comp' => array( $comp ) ) ) );

		$this->assertStringContainsString( 'Premier League', $this->sc( 'WPCM_Shortcode_Match_List' ) );
		$this->assertStringContainsString( 'Premier League', do_shortcode( '[match_list show_comp="1"]' ) );
		$this->assertStringNotContainsString( 'Premier League', do_shortcode( '[match_list show_comp="0"]' ) );
	}

	public function test_match_list_abbreviations_thumbnails_and_link() {
		$this->create_result( $this->home, $this->away, 1, 0 );
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );

		$html = do_shortcode( '[match_list show_abbr="1" show_thumb="1" linkpage="' . $page . '" linktext="All <matches>"]' );

		$this->assertStringContainsString( 'HTN', $html );
		$this->assertStringContainsString( 'club-thumb', $html );
		$this->assertStringContainsString( 'href="' . get_page_link( $page ) . '" class="wpcm-view-link"', $html );
		$this->assertStringContainsString( 'All &lt;matches&gt;', $html );
	}

	public function test_match_list_caches_output_when_enabled() {
		update_option( 'wpcm_disable_cache', 'no' );
		$this->create_result( $this->home, $this->away, 1, 0 );
		$atts = array( 'limit' => '5' );

		$first = $this->sc( 'WPCM_Shortcode_Match_List', $atts );

		// Second render with no intervening invalidating save — must come from the transient.
		$this->assertSame( $first, $this->sc( 'WPCM_Shortcode_Match_List', $atts ) );
		$this->assertNotFalse( get_transient( WPCM_Cache_Helper::create_plugin_transient_name( $atts, 'match_list' ) ) );
	}

	public function test_match_list_does_not_cache_when_cache_disabled() {
		$atts = array( 'date_range' => 'next_week' );
		$this->create_match( $this->home, $this->away, array(
			'post_date'   => wp_date( 'Y-m-d H:i:s', strtotime( '+3 days' ) ),
			'post_status' => 'future',
		) );

		$this->sc( 'WPCM_Shortcode_Match_List', $atts );

		$this->assertFalse( get_transient( WPCM_Cache_Helper::create_plugin_transient_name( $atts, 'match_list' ) ) );
	}

	public function test_match_list_relative_date_ranges_are_not_cached_for_weeks() {
		update_option( 'wpcm_disable_cache', 'no' );
		$atts = array( 'date_range' => 'last_week' );
		$this->create_result( $this->home, $this->away, 1, 0, array( 'post_date' => wp_date( 'Y-m-d H:i:s', strtotime( '-3 days' ) ) ) );

		$this->sc( 'WPCM_Shortcode_Match_List', $atts );

		$name    = WPCM_Cache_Helper::create_plugin_transient_name( $atts, 'match_list' );
		$timeout = (int) get_option( '_transient_timeout_' . $name );
		$this->assertGreaterThan( 0, $timeout );
		$this->assertLessThanOrEqual( time() + DAY_IN_SECONDS, $timeout );
	}

	public function test_match_list_last_and_next_week() {
		$recent = $this->create_result( $this->home, $this->away, 1, 0, array( 'post_date' => wp_date( 'Y-m-d H:i:s', strtotime( '-3 days' ) ) ) );
		$soon   = $this->create_match( $this->home, $this->away, array(
			'post_date'   => wp_date( 'Y-m-d H:i:s', strtotime( '+3 days' ) ),
			'post_status' => 'future',
		) );
		$old    = $this->create_result( $this->home, $this->away, 1, 0, array( 'post_date' => wp_date( 'Y-m-d H:i:s', strtotime( '-20 days' ) ) ) );

		$last = $this->sc( 'WPCM_Shortcode_Match_List', array( 'date_range' => 'last_week' ) );
		$next = $this->sc( 'WPCM_Shortcode_Match_List', array( 'date_range' => 'next_week' ) );

		$this->assertStringContainsString( $this->link( $recent ), $last );
		$this->assertStringNotContainsString( $this->link( $old ), $last );
		$this->assertStringContainsString( $this->link( $soon ), $next );
		$this->assertStringNotContainsString( $this->link( $recent ), $next );
	}

	public function test_match_list_individual_sport_has_no_second_side() {
		$this->create_result( $this->home, null, 0, 0 );

		$html = $this->sc( 'WPCM_Shortcode_Match_List' );

		$this->assertStringContainsString( 'Home Town', $html );
		$this->assertStringNotContainsString( 'wpcm-matches-list-club2', $html );
	}

	// -----------------------------------------------------------------------
	// [match_calendar]
	// -----------------------------------------------------------------------

	public function test_calendar_places_match_on_its_local_day_in_positive_utc_offset() {
		update_option( 'timezone_string', 'Asia/Tokyo' );
		$match = $this->create_match( $this->home, $this->away, array( 'post_date' => '2024-03-05 20:00:00' ) );

		$html = $this->sc( 'WPCM_Shortcode_Match_Calendar', array(
			'month' => '3',
			'year'  => '2024',
		) );

		$this->assertMatchesRegularExpression( '/wpcm-calendar-day-number">5<\/span>\s*<a href="' . preg_quote( $this->link( $match ), '/' ) . '"/', $html );
	}

	public function test_calendar_places_match_on_its_local_day_in_negative_utc_offset() {
		update_option( 'timezone_string', 'America/New_York' );
		$match = $this->create_match( $this->home, $this->away, array( 'post_date' => '2024-03-05 01:00:00' ) );

		$html = $this->sc( 'WPCM_Shortcode_Match_Calendar', array(
			'month' => '3',
			'year'  => '2024',
		) );

		$this->assertMatchesRegularExpression( '/wpcm-calendar-day-number">5<\/span>\s*<a href="' . preg_quote( $this->link( $match ), '/' ) . '"/', $html );
	}

	public function test_calendar_query_string_navigation_and_clamping() {
		$_GET['wpcm_cal_month'] = '7';
		$_GET['wpcm_cal_year']  = '2023';
		$html                   = $this->sc( 'WPCM_Shortcode_Match_Calendar', array( 'month' => '3' ) );
		$this->assertStringContainsString( 'July 2023', $html );
		$this->assertStringContainsString( 'wpcm_cal_month=6', $html );
		$this->assertStringContainsString( 'wpcm_cal_month=8', $html );

		$_GET = array();
		$html = $this->sc( 'WPCM_Shortcode_Match_Calendar', array(
			'month' => '13',
			'year'  => '1800',
		) );
		$this->assertStringContainsString( wp_date( 'F' ) . ' ' . wp_date( 'Y' ), $html );
	}

	public function test_calendar_december_and_january_navigation_wraps_year() {
		$dec = $this->sc( 'WPCM_Shortcode_Match_Calendar', array(
			'month' => '12',
			'year'  => '2024',
		) );
		$jan = $this->sc( 'WPCM_Shortcode_Match_Calendar', array(
			'month' => '1',
			'year'  => '2024',
		) );

		$this->assertStringContainsString( 'wpcm_cal_month=1&#038;wpcm_cal_year=2025', $dec );
		$this->assertStringContainsString( 'wpcm_cal_month=12&#038;wpcm_cal_year=2023', $jan );
	}

	public function test_calendar_shows_result_or_kickoff() {
		$this->create_result( $this->home, $this->away, 4, 2, array( 'post_date' => '2024-03-02 15:00:00' ) );
		$this->create_match( $this->home, $this->away, array( 'post_date' => '2024-03-16 17:30:00' ) );

		$html = $this->sc( 'WPCM_Shortcode_Match_Calendar', array(
			'month' => '3',
			'year'  => '2024',
		) );

		$this->assertStringContainsString( '4 - 2', $html );
		$this->assertStringContainsString( '17:30', $html );
		$this->assertStringContainsString( 'HTN v AWA', $html );
	}

	public function test_calendar_individual_sport_has_no_dangling_v() {
		$this->create_match( $this->home, null, array( 'post_date' => '2024-03-02 15:00:00' ) );

		$html = $this->sc( 'WPCM_Shortcode_Match_Calendar', array(
			'month' => '3',
			'year'  => '2024',
		) );

		$this->assertMatchesRegularExpression( '/wpcm-calendar-match-teams">\s*HTN\s*</', $html );
	}

	// -----------------------------------------------------------------------
	// [match_opponents]
	// -----------------------------------------------------------------------

	public function test_opponents_lists_opponent_venue_and_outcome() {
		$this->create_result( $this->away, $this->home, 0, 2 );

		$html = $this->sc( 'WPCM_Shortcode_Match_Opponents' );

		$this->assertStringContainsString( '<td class="opponent">Away Rovers</td>', $html );
		$this->assertStringContainsString( '<td class="venue">A</td>', $html );
		$this->assertStringContainsString( 'class="result win"', $html );
	}

	public function test_opponents_competition_shown_by_default() {
		$comp = $this->create_term( 'Premier League', 'wpcm_comp' );
		$this->create_result( $this->home, $this->away, 1, 0, array( 'terms' => array( 'wpcm_comp' => array( $comp ) ) ) );

		$this->assertStringContainsString( 'Premier League', $this->sc( 'WPCM_Shortcode_Match_Opponents' ) );
		$this->assertStringNotContainsString( 'Premier League', do_shortcode( '[match_opponents show_comp="0"]' ) );
	}

	public function test_opponents_results_format_excludes_unplayed_matches() {
		$played   = $this->create_result( $this->home, $this->away, 1, 0 );
		$unplayed = $this->create_match( $this->home, $this->away, array( 'post_date' => '2024-03-03 15:00:00' ) );

		$html = $this->sc( 'WPCM_Shortcode_Match_Opponents', array( 'format' => 'results' ) );

		$this->assertStringContainsString( $this->link( $played ), $html );
		$this->assertStringNotContainsString( $this->link( $unplayed ), $html );
	}

	public function test_opponents_thumbnail_is_the_opponents_badge() {
		$this->create_result( $this->home, $this->away, 1, 0 );
		$attachment = $this->create_image_attachment( 'rovers-badge' );
		set_post_thumbnail( $this->away, $attachment );

		$html = do_shortcode( '[match_opponents show_thumb="1" show_team="1" show_abbr="1"]' );

		$this->assertStringContainsString( 'rovers-badge', $html );
		$this->assertStringContainsString( '<td class="opponent">AWA</td>', $html );
		$this->assertStringContainsString( '<td class="team">', $html );
	}

	public function test_opponents_venue_filter() {
		$home_game = $this->create_result( $this->home, $this->away, 1, 0 );
		$away_game = $this->create_result( $this->away, $this->home, 1, 0 );

		$html = $this->sc( 'WPCM_Shortcode_Match_Opponents', array( 'venue' => 'away' ) );

		$this->assertStringContainsString( $this->link( $away_game ), $html );
		$this->assertStringNotContainsString( $this->link( $home_game ), $html );
	}

	// -----------------------------------------------------------------------
	// [wpcm_matches] (legacy)
	// -----------------------------------------------------------------------

	public function test_legacy_matches_default_layout() {
		$this->create_result( $this->home, $this->away, 3, 0 );

		$html = $this->sc( 'WPCM_Shortcode_Matches' );

		$this->assertStringContainsString( '<h3>Fixtures &amp; Results</h3>', $html );
		$this->assertStringContainsString( '<td class="opponent">Away Rovers</td>', $html );
		$this->assertStringContainsString( '3 - 0', $html );
	}

	public function test_legacy_matches_type_2_layout() {
		$this->create_result( $this->home, $this->away, 3, 0 );

		$html = $this->sc( 'WPCM_Shortcode_Matches', array( 'type' => '2' ) );

		$this->assertStringContainsString( 'wpcm-matches-list-item', $html );
		$this->assertStringContainsString( 'Away Rovers', $html );
	}

	public function test_cricket_outcome_is_not_listed_for_an_unplayed_match() {
		update_option( 'wpcm_sport', 'cricket' );
		$match = $this->create_match( $this->home, $this->away, array(
			'meta' => array(
				'wpcm_played'           => '',
				'_wpcm_cricket_outcome' => array( 'won_by', '50', 'runs' ),
			),
		) );

		foreach ( array( '[wpcm_matches]', '[match_opponents]' ) as $shortcode ) {
			$html = do_shortcode( $shortcode );
			$this->assertStringContainsString( $this->link( $match ), $html, $shortcode );
			$this->assertStringNotContainsString( 'Won by', $html, $shortcode );
		}
	}

	public function test_legacy_matches_empty_state() {
		$this->assertStringContainsString( 'No matches yet.', $this->sc( 'WPCM_Shortcode_Matches' ) );
	}

	public function test_legacy_matches_minus_one_means_all() {
		$this->create_result( $this->home, $this->away, 3, 0 );

		$html = do_shortcode( '[wpcm_matches comp="-1" season="-1" team="-1" month="-1"]' );

		$this->assertStringContainsString( 'Away Rovers', $html );
	}

	public function test_legacy_matches_thumbnail_renders_html_not_text() {
		$this->create_result( $this->home, $this->away, 3, 0 );

		$html = do_shortcode( '[wpcm_matches thumb="1"]' );

		$this->assertStringContainsString( '<td class="club-thumb">', $html );
		$this->assertStringNotContainsString( '&lt;td', $html );
	}

	public function test_legacy_matches_results_and_fixtures_formats() {
		$past   = $this->create_result( $this->home, $this->away, 1, 0 );
		$future = $this->create_match( $this->home, $this->away, array(
			'post_date'   => gmdate( 'Y', strtotime( '+1 year' ) ) . '-01-10 15:00:00',
			'post_status' => 'future',
		) );

		$fixtures = $this->sc( 'WPCM_Shortcode_Matches', array( 'format' => '2' ) );
		$results  = $this->sc( 'WPCM_Shortcode_Matches', array( 'format' => '3' ) );

		$this->assertStringContainsString( $this->link( $future ), $fixtures );
		$this->assertStringNotContainsString( $this->link( $past ), $fixtures );
		$this->assertStringContainsString( $this->link( $past ), $results );
		$this->assertStringNotContainsString( $this->link( $future ), $results );
	}

	public function test_legacy_matches_unknown_format_does_not_error() {
		$this->create_result( $this->home, $this->away, 1, 0 );

		$this->assertStringContainsString( 'Away Rovers', $this->sc( 'WPCM_Shortcode_Matches', array( 'format' => 'all' ) ) );
	}
}

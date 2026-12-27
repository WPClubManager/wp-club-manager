<?php
/**
 * Tests for WPCM_ICal_Feed.
 */

require_once __DIR__ . '/MatchesTestCase.php';

class MatchesIcalFeedTest extends MatchesTestCase {

	/** @var int */
	private $home;

	/** @var int */
	private $away;

	/** @var WPCM_ICal_Feed */
	private $feed;

	public function _setUp() {
		parent::_setUp();

		$this->home = $this->create_club( 'Home Town' );
		$this->away = $this->create_club( 'Away Rovers' );
		update_option( 'wpcm_default_club', (string) $this->home );
		$this->feed = new WPCM_ICal_Feed();
	}

	/**
	 * A post_date relative to now, in site time.
	 *
	 * @param string $modify strtotime() modifier.
	 *
	 * @return string
	 */
	private function site_date( $modify ) {
		return wp_date( 'Y-m-d H:i:s', strtotime( $modify ) );
	}

	/**
	 * Unfold folded lines.
	 *
	 * @param string $ics Feed output.
	 *
	 * @return string
	 */
	private function unfold( $ics ) {
		return str_replace( "\r\n ", '', $ics );
	}

	public function test_empty_feed_is_a_valid_calendar() {
		$ics = $this->feed->generate();

		$this->assertStringStartsWith( "BEGIN:VCALENDAR\r\nVERSION:2.0\r\n", $ics );
		$this->assertStringContainsString( 'PRODID:-//WP Club Manager//NONSGML v' . WPCM_VERSION . '//EN', $ics );
		$this->assertStringEndsWith( "END:VCALENDAR\r\n", $ics );
		$this->assertStringNotContainsString( 'BEGIN:VEVENT', $ics );
	}

	public function test_event_has_required_properties() {
		$match = $this->create_match( $this->home, $this->away, array( 'post_date' => $this->site_date( '+3 days' ) ) );

		$ics = $this->unfold( $this->feed->generate() );

		$this->assertStringContainsString( 'UID:wpcm-match-' . $match . '@', $ics );
		$this->assertMatchesRegularExpression( '/DTSTAMP:\d{8}T\d{6}Z/', $ics );
		$this->assertStringContainsString( 'SUMMARY:Home Town vs Away Rovers', $ics );
		$this->assertStringContainsString( 'URL:' . get_post_permalink( $match, false, true ), $ics );
		$this->assertStringContainsString( 'STATUS:CONFIRMED', $ics );
	}

	public function test_times_are_utc_and_two_hours_long() {
		update_option( 'timezone_string', 'Europe/London' );
		$this->create_match( $this->home, $this->away, array( 'post_date' => gmdate( 'Y', strtotime( '+1 month' ) ) . '-07-01 15:00:00' ) );

		$ics = $this->feed->generate( array() );

		// 15:00 BST is 14:00 UTC.
		$this->assertMatchesRegularExpression( '/DTSTART:\d{4}0701T140000Z/', $ics );
		$this->assertMatchesRegularExpression( '/DTEND:\d{4}0701T160000Z/', $ics );
	}

	public function test_played_match_has_result_and_competition_in_description() {
		$comp = $this->create_term( 'Premier League', 'wpcm_comp' );
		$this->create_result( $this->home, $this->away, 2, 1, array(
			'post_date' => $this->site_date( '-3 days' ),
			'terms'     => array( 'wpcm_comp' => array( $comp ) ),
		) );

		$ics = $this->unfold( $this->feed->generate() );

		$this->assertStringContainsString( 'DESCRIPTION:Premier League\nResult: 2 - 1', $ics );
	}

	/**
	 * Each case: match meta as the save paths store it, the title format, and the expected description.
	 *
	 * @return array[]
	 */
	public function cricket_results() {
		$sides = function ( $home, $away ) {
			return serialize( // phpcs:ignore
				array(
					'home' => $home,
					'away' => $away,
				)
			);
		};
		$home  = '%home% vs %away%';
		$away  = '%away% vs %home%';
		$goals = array(
			'wpcm_home_goals' => '200',
			'wpcm_away_goals' => '150',
			'wpcm_goals'      => serialize( // phpcs:ignore
				array(
					'total' => array(
						'home' => '200',
						'away' => '150',
					),
				)
			),
		);
		$runs  = array( '_wpcm_match_runs' => $sides( '200', '150' ) );
		$nil   = array(
			'_wpcm_match_runs'   => $sides( '0', '0' ),
			'_wpcm_match_extras' => $sides( '0', '0' ),
		);
		$full  = $runs + array(
			'_wpcm_match_extras'  => $sides( '5', '3' ),
			'_wpcm_match_wickets' => $sides( '6', '10' ),
		);
		$won   = array( '_wpcm_cricket_outcome' => array( 'won_by', '52', 'runs' ) );

		return array(
			'imported'                      => array( $goals + $runs, $home, 'Cup\nResult: 200 - 150' ),
			'imported, away side first'     => array( $goals + $runs, $away, 'Cup\nResult: 150 - 200' ),
			'edit screen, no outcome'       => array( $full, $home, 'Cup\nResult: 205/6 - 153' ),
			'edit screen, outcome'          => array( $full + $won, $home, 'Cup\nResult: Won by 52 runs' ),
			// The score would read 0 - 0 for these, so nothing is better.
			'older import, no runs'         => array( $goals, $home, 'Cup' ),
			'older import updated to 0-0'   => array( $goals + $nil, $home, 'Cup' ),
			'no score entered'              => array( array(), $home, 'Cup' ),
		);
	}

	/**
	 * @dataProvider cricket_results
	 */
	public function test_played_cricket_match_never_has_an_empty_result( $meta, $format, $description ) {
		update_option( 'wpcm_sport', 'cricket' );
		update_option( 'wpcm_match_title_format', $format );
		$this->create_match( $this->home, $this->away, array(
			'post_date' => $this->site_date( '-3 days' ),
			'terms'     => array( 'wpcm_comp' => array( $this->create_term( 'Cup', 'wpcm_comp' ) ) ),
			'meta'      => $meta + array( 'wpcm_played' => '1' ),
		) );

		$this->assertStringContainsString( "\r\nDESCRIPTION:$description\r\n", $this->unfold( $this->feed->generate() ) );
	}

	public function test_cricket_score_stays_hidden_from_logged_out_visitors() {
		update_option( 'wpcm_sport', 'cricket' );
		update_option( 'wpcm_hide_scores', 'yes' );
		$this->create_match( $this->home, $this->away, array(
			'post_date' => $this->site_date( '-3 days' ),
			'meta'      => array(
				'wpcm_played'      => '1',
				'_wpcm_match_runs' => 'a:2:{s:4:"home";s:3:"200";s:4:"away";s:3:"150";}',
			),
		) );

		$ics = $this->unfold( $this->feed->generate() );

		$this->assertStringContainsString( "DESCRIPTION:Result: x - x\r\n", $ics );
	}

	public function test_played_match_without_a_score_in_an_individual_sport_has_no_result() {
		$this->create_match( $this->home, null, array(
			'post_date' => $this->site_date( '-3 days' ),
			'meta'      => array( 'wpcm_played' => '1' ),
		) );

		$this->assertStringNotContainsString( 'DESCRIPTION', $this->feed->generate() );
	}

	public function test_location_includes_venue_address_escaped() {
		$venue = wp_insert_term( 'The Ground', 'wpcm_venue' );
		update_option( 'taxonomy_term_' . $venue['term_id'], array(
			'wpcm_address'  => '1 High St, Town; County',
			'wpcm_capacity' => '',
		) );
		$this->create_match( $this->home, $this->away, array(
			'post_date' => $this->site_date( '+1 day' ),
			'terms'     => array( 'wpcm_venue' => array( $venue['term_id'] ) ),
		) );

		$ics = $this->unfold( $this->feed->generate() );

		$this->assertStringContainsString( 'LOCATION:The Ground\, 1 High St\, Town\; County', $ics );
	}

	public function test_text_is_plain_not_html_entities() {
		$home = $this->create_club( 'Brighton & Hove' );
		$away = $this->create_club( "St Mary's" );
		$comp = $this->create_term( 'Cup & Shield', 'wpcm_comp' );
		update_option( 'blogname', 'Club & Co' );
		update_option( 'wpcm_mode', 'league' );
		$this->create_match( $home, $away, array(
			'post_date' => $this->site_date( '+1 day' ),
			'terms'     => array( 'wpcm_comp' => array( $comp ) ),
			'meta'      => array( 'wpcm_played' => '' ),
		) );

		$ics = $this->unfold( $this->feed->generate() );

		$this->assertStringContainsString( "SUMMARY:Brighton & Hove vs St Mary\u{2019}s", $ics );
		$this->assertStringContainsString( 'DESCRIPTION:Cup & Shield', $ics );
		$this->assertStringContainsString( 'X-WR-CALNAME:Club & Co Matches', $ics );
		$this->assertStringNotContainsString( '&#', $ics );
		$this->assertStringNotContainsString( '&amp;', $ics );
	}

	public function test_individual_sport_summary_has_no_dangling_vs() {
		$this->create_match( $this->home, null, array( 'post_date' => $this->site_date( '+1 day' ) ) );

		$ics = $this->unfold( $this->feed->generate() );

		$this->assertStringContainsString( "SUMMARY:Home Town\r\n", $ics );
	}

	public function test_date_window_is_six_months_back_and_twelve_forward() {
		$old    = $this->create_match( $this->home, $this->away, array( 'post_date' => $this->site_date( '-7 months' ) ) );
		$recent = $this->create_match( $this->home, $this->away, array( 'post_date' => $this->site_date( '-5 months' ) ) );
		$soon   = $this->create_match( $this->home, $this->away, array( 'post_date' => $this->site_date( '+11 months' ) ) );
		$far    = $this->create_match( $this->home, $this->away, array( 'post_date' => $this->site_date( '+13 months' ) ) );

		$ics = $this->feed->generate();

		$this->assertStringNotContainsString( 'wpcm-match-' . $old . '@', $ics );
		$this->assertStringContainsString( 'wpcm-match-' . $recent . '@', $ics );
		$this->assertStringContainsString( 'wpcm-match-' . $soon . '@', $ics );
		$this->assertStringNotContainsString( 'wpcm-match-' . $far . '@', $ics );
	}

	public function test_events_are_in_date_order() {
		$later   = $this->create_match( $this->home, $this->away, array( 'post_date' => $this->site_date( '+10 days' ) ) );
		$earlier = $this->create_match( $this->home, $this->away, array( 'post_date' => $this->site_date( '+2 days' ) ) );

		$ics = $this->feed->generate();

		$this->assertLessThan( strpos( $ics, 'wpcm-match-' . $later . '@' ), strpos( $ics, 'wpcm-match-' . $earlier . '@' ) );
	}

	public function test_drafts_are_excluded() {
		$draft = $this->create_match( $this->home, $this->away, array(
			'post_date'   => $this->site_date( '+2 days' ),
			'post_status' => 'draft',
		) );

		$this->assertStringNotContainsString( 'wpcm-match-' . $draft . '@', $this->feed->generate() );
	}

	public function test_club_mode_only_lists_default_club_matches() {
		$other = $this->create_club( 'Other' );
		$mine  = $this->create_match( $this->away, $this->home, array( 'post_date' => $this->site_date( '+2 days' ) ) );
		$not   = $this->create_match( $other, $this->away, array( 'post_date' => $this->site_date( '+2 days' ) ) );

		$ics = $this->feed->generate();
		$this->assertStringContainsString( 'wpcm-match-' . $mine . '@', $ics );
		$this->assertStringNotContainsString( 'wpcm-match-' . $not . '@', $ics );

		update_option( 'wpcm_mode', 'league' );
		$this->assertStringContainsString( 'wpcm-match-' . $not . '@', $this->feed->generate() );
	}

	public function test_filters_by_comp_season_and_team() {
		$comp   = $this->create_term( 'League', 'wpcm_comp' );
		$season = $this->create_term( '2025', 'wpcm_season' );
		$team   = $this->create_term( 'Firsts', 'wpcm_team' );
		$all    = $this->create_match( $this->home, $this->away, array(
			'post_date' => $this->site_date( '+2 days' ),
			'terms'     => array(
				'wpcm_comp'   => array( $comp ),
				'wpcm_season' => array( $season ),
				'wpcm_team'   => array( $team ),
			),
		) );
		$none   = $this->create_match( $this->home, $this->away, array( 'post_date' => $this->site_date( '+3 days' ) ) );

		foreach ( array( 'comp' => $comp, 'season' => $season, 'team' => $team ) as $key => $term ) {
			$ics = $this->feed->generate( array( $key => $term ) );
			$this->assertStringContainsString( 'wpcm-match-' . $all . '@', $ics, $key );
			$this->assertStringNotContainsString( 'wpcm-match-' . $none . '@', $ics, $key );
		}
	}

	public function test_long_lines_are_folded_at_75_octets_without_splitting_utf8() {
		$home = $this->create_club( str_repeat( 'Ünïcödé ', 12 ) . 'FC' );
		$this->create_match( $home, $this->home, array( 'post_date' => $this->site_date( '+2 days' ) ) );

		$ics = $this->feed->generate();

		foreach ( explode( "\r\n", $ics ) as $line ) {
			$this->assertLessThanOrEqual( 75, strlen( $line ) );
			$this->assertTrue( mb_check_encoding( $line, 'UTF-8' ), 'Each physical line is valid UTF-8.' );
		}
		$this->assertStringContainsString( 'SUMMARY:' . str_repeat( 'Ünïcödé ', 12 ) . 'FC vs Home Town', $this->unfold( $ics ) );
	}

	public function test_feed_url() {
		$this->assertStringContainsString( 'wpcm_ical', $this->feed->get_feed_url() );

		$url = $this->feed->get_feed_url( array( 'comp' => 5 ) );
		$this->assertStringContainsString( 'comp=5', $url );
	}

	public function test_feed_is_registered_on_init() {
		global $wp_rewrite;

		WPCM_ICal_Feed::add_feed();

		$this->assertContains( 'wpcm_ical', $wp_rewrite->feeds );
		$this->assertNotFalse( has_action( 'do_feed_wpcm_ical' ) );
	}

	public function test_postponed_match_has_tentative_status_and_prefixed_summary() {
		$match = $this->create_match( $this->home, $this->away, array(
			'post_date' => $this->site_date( '+3 days' ),
			'meta'      => array( '_wpcm_postponed' => '1' ),
		) );

		$ics = $this->unfold( $this->feed->generate() );

		$this->assertStringContainsString( 'wpcm-match-' . $match . '@', $ics );
		$this->assertStringContainsString( 'STATUS:TENTATIVE', $ics );
		$this->assertStringNotContainsString( 'STATUS:CONFIRMED', $ics );
		$this->assertStringContainsString( 'SUMMARY:Postponed: Home Town vs Away Rovers', $ics );
	}

	public function test_walkover_match_has_confirmed_status_and_no_postponed_prefix() {
		$match = $this->create_match( $this->home, $this->away, array(
			'post_date' => $this->site_date( '+3 days' ),
			'meta'      => array(
				'_wpcm_postponed' => '1',
				'_wpcm_walkover'  => 'home_win',
			),
		) );

		$ics = $this->unfold( $this->feed->generate() );

		$this->assertStringContainsString( 'wpcm-match-' . $match . '@', $ics );
		$this->assertStringContainsString( 'STATUS:CONFIRMED', $ics );
		$this->assertStringNotContainsString( 'STATUS:TENTATIVE', $ics );
		$this->assertStringNotContainsString( 'SUMMARY:Postponed:', $ics );
	}

	public function test_normal_match_has_confirmed_status() {
		$match = $this->create_match( $this->home, $this->away, array(
			'post_date' => $this->site_date( '+3 days' ),
		) );

		$ics = $this->unfold( $this->feed->generate() );

		$this->assertStringContainsString( 'wpcm-match-' . $match . '@', $ics );
		$this->assertStringContainsString( 'STATUS:CONFIRMED', $ics );
		$this->assertStringNotContainsString( 'STATUS:TENTATIVE', $ics );
		$this->assertStringNotContainsString( 'SUMMARY:Postponed:', $ics );
	}
}

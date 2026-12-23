<?php
/**
 * Tests for [match_list] show_venue and show_team flags.
 *
 * Both flags are accepted by the shortcode class but the template never
 * rendered them. These tests verify the template outputs venue name and
 * team name when the respective flag is enabled.
 */

require_once __DIR__ . '/Matches/MatchesTestCase.php';

class MatchListShowVenueTeamTest extends MatchesTestCase {

	/** @var int */
	private $home;

	/** @var int */
	private $away;

	/** @var int */
	private $venue_term;

	/** @var int */
	private $team_term;

	public function _setUp() {
		parent::_setUp();

		$this->home = $this->create_club( 'Home FC' );
		$this->away = $this->create_club( 'Away United' );

		update_option( 'wpcm_default_club', $this->home );

		$this->venue_term = $this->create_term( 'Test Stadium', 'wpcm_venue' );
		$this->team_term  = $this->create_term( 'First Team', 'wpcm_team' );
	}

	private function create_match_with_venue_and_team() {
		return $this->create_match( $this->home, $this->away, array(
			'terms' => array(
				'wpcm_venue' => array( $this->venue_term ),
				'wpcm_team'  => array( $this->team_term ),
			),
		) );
	}

	public function test_match_list_shows_venue_name_when_show_venue_enabled() {
		$this->create_match_with_venue_and_team();

		$output = do_shortcode( '[match_list show_venue="1"]' );

		$this->assertStringContainsString( 'Test Stadium', $output );
	}

	public function test_match_list_shows_team_name_when_show_team_enabled() {
		$this->create_match_with_venue_and_team();

		$output = do_shortcode( '[match_list show_team="1"]' );

		$this->assertStringContainsString( 'First Team', $output );
	}

	public function test_match_list_does_not_show_venue_when_show_venue_disabled() {
		$this->create_match_with_venue_and_team();

		$output = do_shortcode( '[match_list]' );

		$this->assertStringNotContainsString( 'Test Stadium', $output );
	}

	public function test_match_list_does_not_show_team_when_show_team_disabled() {
		$this->create_match_with_venue_and_team();

		$output = do_shortcode( '[match_list]' );

		$this->assertStringNotContainsString( 'First Team', $output );
	}
}

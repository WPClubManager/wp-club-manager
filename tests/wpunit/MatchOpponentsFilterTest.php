<?php
/**
 * Tests for [match_opponents id=<club>] in club mode.
 *
 * In club mode the shortcode was using get_default_club() exclusively,
 * so the id= attribute had no effect and all matches for the default club
 * were returned regardless of the opponent. The fix ensures only matches
 * against the specified opponent are returned.
 */

require_once __DIR__ . '/Matches/MatchesTestCase.php';

class MatchOpponentsFilterTest extends MatchesTestCase {

	/** @var int */
	private $home;

	/** @var int */
	private $opponent1;

	/** @var int */
	private $opponent2;

	public function _setUp() {
		parent::_setUp();

		$this->home      = $this->create_club( 'Home FC' );
		$this->opponent1 = $this->create_club( 'Rival City' );
		$this->opponent2 = $this->create_club( 'Other Town' );

		update_option( 'wpcm_mode', 'club' );
		update_option( 'wpcm_default_club', $this->home );
	}

	public function test_match_opponents_in_club_mode_returns_only_matches_against_given_opponent() {
		// Match between default club and opponent1.
		$this->create_match( $this->home, $this->opponent1 );
		// Match between default club and opponent2 — should not appear.
		$this->create_match( $this->home, $this->opponent2 );

		$output = do_shortcode( '[match_opponents id="' . $this->opponent1 . '"]' );

		$this->assertStringContainsString( 'Rival City', $output );
		$this->assertStringNotContainsString( 'Other Town', $output );
	}

	public function test_match_opponents_in_club_mode_works_when_default_club_is_away() {
		// Home: opponent1, Away: default club — still a head-to-head match.
		$this->create_match( $this->opponent1, $this->home );
		// Home: opponent2, Away: default club — should not appear.
		$this->create_match( $this->opponent2, $this->home );

		$output = do_shortcode( '[match_opponents id="' . $this->opponent1 . '"]' );

		$this->assertStringContainsString( 'Rival City', $output );
		$this->assertStringNotContainsString( 'Other Town', $output );
	}

	public function test_match_opponents_without_id_in_club_mode_returns_all_default_club_matches() {
		$this->create_match( $this->home, $this->opponent1 );
		$this->create_match( $this->home, $this->opponent2 );

		// No id= attribute: should still show all matches for the default club.
		$output = do_shortcode( '[match_opponents]' );

		$this->assertStringContainsString( 'Rival City', $output );
		$this->assertStringContainsString( 'Other Town', $output );
	}

	/**
	 * The editor dialog has no club field in club mode, and wrote id="undefined"
	 * into every shortcode it inserted.
	 */
	public function test_match_opponents_ignores_the_undefined_id_saved_by_the_editor_dialog() {
		$played = array( 'meta' => array( 'wpcm_played' => '1' ) );
		$this->create_match( $this->home, $this->opponent1, $played );
		$this->create_match( $this->opponent2, $this->home, $played );

		foreach ( array( '', 'results' ) as $format ) {
			$output = do_shortcode( '[match_opponents title="" format="' . $format . '" id="undefined" limit="" comp="" season=""]' );

			$this->assertStringContainsString( 'Rival City', $output );
			$this->assertStringContainsString( 'Other Town', $output );
		}
	}

	public function test_match_opponents_with_the_default_club_id_returns_all_its_matches() {
		$this->create_match( $this->home, $this->opponent1 );
		$this->create_match( $this->opponent2, $this->home );

		$output = do_shortcode( '[match_opponents id="' . $this->home . '"]' );

		$this->assertStringContainsString( 'Rival City', $output );
		$this->assertStringContainsString( 'Other Town', $output );
	}
}

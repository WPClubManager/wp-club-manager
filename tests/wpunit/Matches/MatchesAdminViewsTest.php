<?php
/**
 * Tests for the match quick edit and bulk edit views.
 *
 * @package WPClubManager\Tests
 */

require_once __DIR__ . '/MatchesTestCase.php';

class MatchesAdminViewsTest extends MatchesTestCase {

	/**
	 * Render an admin view with the variables WPCM_Admin_Post_Types passes it.
	 *
	 * @param string $view View file name.
	 *
	 * @return string
	 */
	private function render_view( $view ) {
		$teams   = get_terms( array(
			'taxonomy'   => 'wpcm_team',
			'hide_empty' => false,
		) );
		$seasons = get_terms( array(
			'taxonomy'   => 'wpcm_season',
			'hide_empty' => false,
		) );
		$comps   = get_terms( array(
			'taxonomy'   => 'wpcm_comp',
			'hide_empty' => false,
		) );
		$venues  = get_terms( array(
			'taxonomy'   => 'wpcm_venue',
			'hide_empty' => false,
		) );

		ob_start();
		include WPCM()->plugin_path() . '/includes/admin/views/' . $view;

		return ob_get_clean();
	}

	/**
	 * The options of a select, in order.
	 *
	 * @param string $html HTML.
	 * @param string $name Select name.
	 *
	 * @return array Option values.
	 */
	private function option_values( $html, $name ) {
		$this->assertMatchesRegularExpression( '#<select[^>]*name="' . preg_quote( $name, '#' ) . '"#', $html );
		preg_match( '#<select[^>]*name="' . preg_quote( $name, '#' ) . '"[^>]*>(.*?)</select>#s', $html, $select );
		preg_match_all( '#<option value="([^"]*)"#', $select[1], $values );

		return $values[1];
	}

	public function test_quick_edit_lists_terms_by_slug() {
		$this->create_term( 'Cup', 'wpcm_comp' );
		$this->create_term( '2024', 'wpcm_season' );
		$this->create_term( 'First Team', 'wpcm_team' );
		$this->create_term( 'The Ground', 'wpcm_venue' );

		$html = $this->render_view( 'html-quick-edit-match.php' );

		$this->assertContains( 'cup', $this->option_values( $html, 'wpcm_comp' ) );
		$this->assertContains( '2024', $this->option_values( $html, 'wpcm_season' ) );
		$this->assertContains( 'first-team', $this->option_values( $html, 'wpcm_team' ) );
		$this->assertContains( 'the-ground', $this->option_values( $html, 'wpcm_venue' ) );
		$this->assertStringContainsString( 'name="wpclubmanager_quick_edit_nonce"', $html );
	}

	/**
	 * The quick edit script preselects each match's term by value. When nothing
	 * matches (no term set, or the comp inline data holds the name not the
	 * slug) the browser falls back to the first option, and saving quick edit
	 * then assigned the match to the first term. A blank first option keeps it.
	 */
	public function test_quick_edit_selects_start_with_a_no_change_option() {
		$this->create_term( 'Cup', 'wpcm_comp' );
		$this->create_term( 'League', 'wpcm_comp' );
		$this->create_term( '2024', 'wpcm_season' );
		$this->create_term( 'First Team', 'wpcm_team' );
		$this->create_term( 'The Ground', 'wpcm_venue' );

		$html = $this->render_view( 'html-quick-edit-match.php' );

		foreach ( array( 'wpcm_comp', 'wpcm_season', 'wpcm_team', 'wpcm_venue' ) as $name ) {
			$values = $this->option_values( $html, $name );
			$this->assertSame( '', $values[0], $name . ' has no blank first option.' );
		}
	}

	public function test_quick_edit_hides_team_outside_club_mode() {
		update_option( 'wpcm_mode', 'league' );

		$html = $this->render_view( 'html-quick-edit-match.php' );

		$this->assertStringNotContainsString( 'name="wpcm_team"', $html );
		$this->assertStringContainsString( 'name="wpcm_comp"', $html );
	}

	public function test_quick_edit_has_filled_score_fields_for_cricket_only() {
		foreach ( array( 'cricket' => 1, 'soccer' => 0 ) as $sport => $count ) {
			update_option( 'wpcm_sport', $sport );
			$html = $this->render_view( 'html-quick-edit-match.php' );

			$this->assertSame( $count, substr_count( $html, '<input type="hidden" name="wpcm_filled_goals[home]"' ), $sport );
			$this->assertSame( $count, substr_count( $html, '<input type="hidden" name="wpcm_filled_goals[away]"' ), $sport );
			$this->assertSame( $count, substr_count( $html, '<input type="hidden" name="wpcm_filled_goals[filled]" value=""' ), $sport . ': only the script may set the flag.' );
		}
	}

	public function test_quick_edit_says_changing_cricket_runs_clears_the_outcome() {
		foreach ( array( 'cricket' => 1, 'soccer' => 0 ) as $sport => $count ) {
			update_option( 'wpcm_sport', $sport );
			$html = $this->render_view( 'html-quick-edit-match.php' );

			$this->assertSame( $count, substr_count( $html, 'Changing the runs clears the match outcome text.' ), $sport );
		}
	}

	public function test_quick_edit_escapes_term_names() {
		$this->create_term( 'Cup <b>bold</b>', 'wpcm_comp' );

		$html = $this->render_view( 'html-quick-edit-match.php' );

		$this->assertStringNotContainsString( '<b>bold</b>', $html );
	}

	public function test_quick_edit_score_label_says_cricket_runs_exclude_extras() {
		update_option( 'wpcm_sport', 'cricket' );
		$html = $this->render_view( 'html-quick-edit-match.php' );
		$this->assertStringContainsString( '<th>Runs (excluding extras)</th>', $html );
		$this->assertStringNotContainsString( '<th>Score</th>', $html );

		update_option( 'wpcm_sport', 'soccer' );
		$html = $this->render_view( 'html-quick-edit-match.php' );
		$this->assertStringContainsString( '<th>Score</th>', $html );
		$this->assertStringNotContainsString( 'excluding extras', $html );
	}

	public function test_bulk_edit_view_renders() {
		$this->create_term( 'First Team', 'wpcm_team' );

		$html = $this->render_view( 'html-bulk-edit-match.php' );

		$this->assertStringContainsString( '<span class="title">Team</span>', $html );
		$this->assertSame( array( '', 'first-team' ), $this->option_values( $html, '_team' ) );
		$this->assertStringContainsString( 'name="wpclubmanager_bulk_edit_nonce"', $html );
	}
}

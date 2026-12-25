<?php
/**
 * Tests for the single match templates.
 *
 * @package WPClubManager\Tests
 */

require_once __DIR__ . '/MatchesTestCase.php';

class MatchesTemplatesTest extends MatchesTestCase {

	/**
	 * @var int
	 */
	private $home;

	/**
	 * @var int
	 */
	private $away;

	public function _setUp() {
		parent::_setUp();

		$this->home = $this->create_club( 'Home Town' );
		$this->away = $this->create_club( 'Away United' );
		update_option( 'wpcm_default_club', (string) $this->home );
		update_option( 'wpcm_results_show_map', 'no' );
		update_option( 'wpcm_lineup_show_shirt_numbers', 'no' );
		update_option( 'wpcm_player_profile_show_number', 'no' );
		update_option( 'wpcm_results_show_image', 'no' );
	}

	/**
	 * Create a player.
	 *
	 * @param string $name Player name.
	 *
	 * @return int
	 */
	private function create_player( $name ) {
		return self::factory()->post->create( array(
			'post_type'   => 'wpcm_player',
			'post_title'  => $name,
			'post_status' => 'publish',
		) );
	}

	/**
	 * Create a venue term with an address.
	 *
	 * @param string $name        Venue name.
	 * @param string $description Venue description.
	 * @param string $address     Venue address.
	 *
	 * @return int
	 */
	private function create_venue( $name, $description, $address ) {
		$term = wp_insert_term( $name, 'wpcm_venue', array( 'description' => $description ) );
		$this->assertNotWPError( $term );
		update_option( 'taxonomy_term_' . $term['term_id'], array( 'wpcm_address' => $address ) );

		return (int) $term['term_id'];
	}

	/**
	 * Every single match template.
	 *
	 * @return array
	 */
	public function templates_provider() {
		$templates = array();
		foreach ( glob( dirname( __DIR__, 3 ) . '/templates/single-match/*.php' ) as $file ) {
			$name               = basename( $file, '.php' );
			$templates[ $name ] = array( 'single-match/' . $name . '.php' );
		}
		unset( $templates['lineup-row'] );

		return $templates;
	}

	/**
	 * @dataProvider templates_provider
	 */
	public function test_template_renders_for_a_fixture_without_warnings( $template ) {
		$match = $this->create_match( $this->home, $this->away, array( 'post_date' => '2030-01-05 15:00:00' ) );

		$html = $this->render_template( $template, $match );

		$this->assertIsString( $html );
	}

	/**
	 * @dataProvider templates_provider
	 */
	public function test_template_renders_for_a_bare_result_without_warnings( $template ) {
		// A played match with no score breakdown, lineup or venue, as a walkover leaves it.
		$match = $this->create_match( $this->home, $this->away, array( 'meta' => array( 'wpcm_played' => '1' ) ) );

		$html = $this->render_template( $template, $match );

		$this->assertIsString( $html );
	}

	public function test_box_scores_without_score_breakdown_for_quarter_sports() {
		update_option( 'wpcm_sport', 'basketball' );
		$match = $this->create_match( $this->home, $this->away, array( 'meta' => array( 'wpcm_played' => '1' ) ) );

		$html = $this->render_template( 'single-match/box-scores.php', $match );

		$this->assertStringContainsString( 'wpcm-box-scores', $html );
	}

	public function test_box_scores_hide_the_total_when_scores_are_hidden() {
		update_option( 'wpcm_sport', 'basketball' );
		update_option( 'wpcm_hide_scores', 'yes' );
		$match = $this->create_result( $this->home, $this->away, 87, 79, array(
			'meta' => array(
				'wpcm_goals' => array(
					'q1'    => array( 'home' => '20', 'away' => '18' ),
					'total' => array( 'home' => '87', 'away' => '79' ),
				),
			),
		) );

		$html = $this->render_template( 'single-match/box-scores.php', $match );

		$this->assertStringNotContainsString( '>20<', $html );
		$this->assertStringNotContainsString( '>87<', $html, 'The total leaked the hidden score.' );
		$this->assertStringNotContainsString( '>79<', $html, 'The total leaked the hidden score.' );
	}

	public function test_box_scores_show_quarters_and_total() {
		update_option( 'wpcm_sport', 'basketball' );
		$match = $this->create_result( $this->home, $this->away, 87, 79, array(
			'meta' => array(
				'wpcm_goals' => array(
					'q1'    => array( 'home' => '20', 'away' => '18' ),
					'total' => array( 'home' => '87', 'away' => '79' ),
				),
			),
		) );

		$html = $this->render_template( 'single-match/box-scores.php', $match );

		$this->assertStringContainsString( '<td>20</td>', $html );
		$this->assertStringContainsString( '<td>87</td>', $html );
		$this->assertStringContainsString( '<td>79</td>', $html );
	}

	public function test_soccer_half_time_score() {
		$match = $this->create_result( $this->home, $this->away, 2, 1, array(
			'meta' => array(
				'wpcm_goals' => array(
					'q1'    => array( 'home' => '1', 'away' => '0' ),
					'total' => array( 'home' => '2', 'away' => '1' ),
				),
			),
		) );

		$html = $this->render_template( 'single-match/box-scores.php', $match );

		$this->assertMatchesRegularExpression( '/HT:\s*1\s*-\s*0/', $html );
	}

	public function test_venue_info_shows_address_with_line_breaks_and_description() {
		$venue = $this->create_venue( 'The Ground', "Built in 1901 & rebuilt\nin 2001", "1 High Street\nTown & City" );
		$match = $this->create_match( $this->home, $this->away, array( 'post_date' => '2030-01-05 15:00:00' ) );
		wp_set_object_terms( $match, $venue, 'wpcm_venue' );

		$html = $this->render_template( 'single-match/venue-info.php', $match );

		$this->assertStringContainsString( 'The Ground', $html );
		$this->assertStringNotContainsString( '&lt;br', $html, 'The address printed its line break tags as text.' );
		$this->assertMatchesRegularExpression( '#1 High Street<br\s*/?>\s*Town &amp; City#', $html );
		$this->assertStringContainsString( 'Built in 1901 &amp; rebuilt', $html, 'The venue description was never printed.' );
	}

	public function test_venue_info_escapes_address_markup() {
		$venue = $this->create_venue( 'The Ground', '<script>alert(1)</script>Nice', '<script>alert(2)</script>Road' );
		$match = $this->create_match( $this->home, $this->away, array( 'post_date' => '2030-01-05 15:00:00' ) );
		wp_set_object_terms( $match, $venue, 'wpcm_venue' );

		$html = $this->render_template( 'single-match/venue-info.php', $match );

		$this->assertStringNotContainsString( '<script>', $html );
	}

	public function test_venue_info_is_hidden_once_played() {
		$venue = $this->create_venue( 'The Ground', '', 'Road' );
		$match = $this->create_result( $this->home, $this->away, 1, 0 );
		wp_set_object_terms( $match, $venue, 'wpcm_venue' );

		$this->assertSame( '', trim( $this->render_template( 'single-match/venue-info.php', $match ) ) );
	}

	public function test_lineup_marks_the_captain() {
		$captain = $this->create_player( 'Captain' );
		$other   = $this->create_player( 'Otherplayer' );
		$match   = $this->create_result( $this->home, $this->away, 1, 0, array(
			'meta' => array(
				'wpcm_players'        => array(
					'lineup' => array(
						$captain => array( 'checked' => '1' ),
						$other   => array( 'checked' => '1' ),
					),
					'subs'   => array(),
				),
				// The players meta box saves the captain as an integer, read back as a string.
				'_wpcm_match_captain' => $captain,
			),
		) );

		$html = $this->render_template( 'single-match/lineup.php', $match );

		$this->assertStringContainsString( 'Captain', $html );
		$this->assertMatchesRegularExpression( '#Captain</a>\s*\(c\)#', $html );
		$this->assertDoesNotMatchRegularExpression( '#Otherplayer</a>\s*\(c\)#', $html );
	}

	public function test_lineup_with_only_unused_subs_does_not_error() {
		$sub   = $this->create_player( 'Benchwarmer' );
		$match = $this->create_result( $this->home, $this->away, 1, 0, array(
			'meta' => array(
				'wpcm_players'              => array(
					'lineup' => array( $this->create_player( 'Starter' ) => array( 'checked' => '1' ) ),
				),
				'_wpcm_match_subs_not_used' => array( $sub => array( 'checked' => '1' ) ),
			),
		) );

		$html = $this->render_template( 'single-match/lineup.php', $match );

		$this->assertStringContainsString( 'Starter', $html );
		$this->assertStringContainsString( 'Benchwarmer', $html );
	}

	public function test_lineup_with_only_subs_does_not_error() {
		$match = $this->create_result( $this->home, $this->away, 1, 0, array(
			'meta' => array(
				'wpcm_players' => array(
					'subs' => array( $this->create_player( 'Supersub' ) => array( 'checked' => '1' ) ),
				),
			),
		) );

		$html = $this->render_template( 'single-match/lineup.php', $match );

		$this->assertStringContainsString( 'Supersub', $html );
	}

	/**
	 * A played rugby match with a starter and a sub, stored as the players meta box saves them.
	 *
	 * @return int
	 */
	private function create_rugby_match() {
		update_option( 'wpcm_sport', 'rugby' );
		foreach ( array_keys( wpcm_get_preset_labels() ) as $key ) {
			update_option( 'wpcm_show_stats_' . $key, 'yes' );
			delete_option( 'wpcm_match_show_stats_' . $key );
		}

		$stats = array(
			'checked'     => '1',
			't'           => '3',
			'c'           => '0',
			'p'           => '0',
			'dg'          => '0',
			'yellowcards' => '1',
			'rating'      => '8',
		);

		return $this->create_result( $this->home, $this->away, 15, 0, array(
			'meta' => array(
				'wpcm_players' => maybe_serialize( array(
					'lineup' => array( $this->create_player( 'Starter' ) => $stats ),
					'subs'   => array( $this->create_player( 'Supersub' ) => $stats ),
				) ),
			),
		) );
	}

	public function test_lineup_shows_stats_when_match_options_were_never_saved() {
		$match = $this->create_rugby_match();

		$html = $this->render_template( 'single-match/lineup.php', $match );

		// One each for the lineup and the subs table.
		$this->assertSame( 2, substr_count( $html, '<th class="t">' ) );
		$this->assertSame( 2, substr_count( $html, '<td class="stats t">3</td>' ) );
		$this->assertSame( 2, substr_count( $html, '<th class="notes">' ) );
		$this->assertSame( 2, substr_count( $html, 'class="yellowcard"' ) );
	}

	public function test_lineup_hides_a_stat_switched_off_for_matches() {
		$match = $this->create_rugby_match();
		update_option( 'wpcm_match_show_stats_t', 'no' );

		$html = $this->render_template( 'single-match/lineup.php', $match );

		$this->assertStringNotContainsString( '<th class="t">', $html );
		$this->assertStringNotContainsString( 'class="stats t"', $html );
		$this->assertSame( 2, substr_count( $html, '<th class="rating">' ) );
		$this->assertSame( 2, substr_count( $html, 'class="stats rating"' ) );
	}

	public function test_lineup_hides_a_stat_switched_off_for_players() {
		$match = $this->create_rugby_match();
		update_option( 'wpcm_show_stats_t', 'no' );

		$html = $this->render_template( 'single-match/lineup.php', $match );

		$this->assertStringNotContainsString( '<th class="t">', $html );
		$this->assertStringNotContainsString( 'class="stats t"', $html );
	}

	public function test_lineup_hides_one_card_switched_off_for_matches() {
		$match = $this->create_rugby_match();
		update_option( 'wpcm_match_show_stats_yellowcards', 'no' );

		$html = $this->render_template( 'single-match/lineup.php', $match );

		// Red cards are still on, so the column stays without the yellow card.
		$this->assertSame( 2, substr_count( $html, '<th class="notes">' ) );
		$this->assertSame( 2, substr_count( $html, '<td class="notes">' ) );
		$this->assertStringNotContainsString( 'class="yellowcard"', $html );
	}

	public function test_lineup_hides_the_cards_column_when_every_card_is_switched_off() {
		$match = $this->create_rugby_match();
		update_option( 'wpcm_match_show_stats_yellowcards', 'no' );
		update_option( 'wpcm_match_show_stats_redcards', 'no' );

		$html = $this->render_template( 'single-match/lineup.php', $match );

		$this->assertStringNotContainsString( '<th class="notes">', $html );
		$this->assertStringNotContainsString( '<td class="notes">', $html, 'The rows had a cards cell with no heading.' );
	}

	/**
	 * The column classes of a rendered lineup, as headings and one list per row.
	 *
	 * @param string $html Rendered lineup template.
	 *
	 * @return array[] One array per table, with 'headings' and 'rows' keys.
	 */
	private function get_lineup_columns( $html ) {
		$dom = new DOMDocument();
		$dom->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NOERROR );
		$xpath = new DOMXPath( $dom );

		$tables = array();
		foreach ( $xpath->query( '//table' ) as $table ) {
			$rows = array();
			foreach ( $xpath->query( './/tr', $table ) as $row ) {
				$columns = array();
				foreach ( $xpath->query( './th|./td', $row ) as $cell ) {
					$columns[] = str_replace( 'stats ', '', $cell->getAttribute( 'class' ) );
				}
				$rows[] = $columns;
			}
			$tables[] = array(
				'headings' => array_shift( $rows ),
				'rows'     => $rows,
			);
		}

		return $tables;
	}

	/**
	 * Every shape of player statistics that can be stored for a rugby match.
	 *
	 * @return array
	 */
	public function stored_player_stats_provider() {
		return array(
			// The players meta box, with the red card left unticked.
			'edit screen'            => array(
				array( 'checked' => '1', 't' => '3', 'c' => '0', 'p' => '0', 'dg' => '0', 'yellowcards' => '1', 'rating' => '8', 'mvp' => '1' ),
				array( '3', '—', '—', '—', '8' ),
			),
			'cleared input'          => array(
				array( 'checked' => '1', 't' => '', 'c' => '2', 'p' => '0', 'dg' => '0', 'rating' => '8' ),
				array( '—', '2', '—', '—', '8' ),
			),
			// The importer stores only the values in the file.
			'import without values'  => array(
				array( 'checked' => '1' ),
				array( '—', '—', '—', '—', '—' ),
			),
			'import with two values' => array(
				array( 'checked' => '1', 't' => '3', 'c' => '2' ),
				array( '3', '2', '—', '—', '—' ),
			),
			'statistic added later'  => array(
				array( 'checked' => '1', 't' => '3', 'p' => '1', 'dg' => '0', 'rating' => '8' ),
				array( '3', '—', '1', '—', '8' ),
			),
			// Saved while the sport was soccer.
			'another sport'          => array(
				array( 'checked' => '1', 'goals' => '7', 'assists' => '6', 'yellowcards' => '1', 'rating' => '8' ),
				array( '—', '—', '—', '—', '8' ),
			),
		);
	}

	/**
	 * @dataProvider stored_player_stats_provider
	 *
	 * @param array    $stats    Stored statistics.
	 * @param string[] $expected Text of the statistics cells.
	 */
	public function test_lineup_statistics_line_up_with_their_headings( $stats, $expected ) {
		// The first install stores the soccer options, and changing sport keeps them.
		update_option( 'wpcm_show_stats_goals', 'yes' );
		update_option( 'wpcm_match_show_stats_goals', 'yes' );
		update_option( 'wpcm_show_stats_assists', 'yes' );
		update_option( 'wpcm_match_show_stats_assists', 'yes' );
		$match = $this->create_rugby_match();
		update_post_meta( $match, 'wpcm_players', maybe_serialize( array(
			'lineup' => array( $this->create_player( 'Starter' ) => $stats ),
			'subs'   => array( $this->create_player( 'Supersub' ) => $stats ),
		) ) );

		$html   = $this->render_template( 'single-match/lineup.php', $match );
		$tables = $this->get_lineup_columns( $html );

		$this->assertCount( 2, $tables );
		foreach ( $tables as $table ) {
			$this->assertSame( array( 'name', 't', 'c', 'p', 'dg', 'rating', 'notes' ), $table['headings'] );
			$this->assertSame( array( $table['headings'] ), $table['rows'] );
		}
		preg_match_all( '#<td class="stats [^"]*">([^<]*)</td>#', $html, $cells );
		$this->assertSame( array_merge( $expected, $expected ), array_map( 'html_entity_decode', $cells[1] ) );
	}

	public function test_lineup_unused_sub_has_a_cell_for_every_heading() {
		$match = $this->create_rugby_match();
		update_post_meta( $match, '_wpcm_match_subs_not_used', array( $this->create_player( 'Benchwarmer' ) => array( 'checked' => '1' ) ) );

		$tables = $this->get_lineup_columns( $this->render_template( 'single-match/lineup.php', $match ) );

		// The used sub, then the unused one.
		$this->assertSame( array( $tables[1]['headings'], $tables[1]['headings'] ), $tables[1]['rows'] );
	}

	public function test_lineup_has_no_cards_column_for_a_sport_without_cards() {
		// The first install stores the soccer card options, and choosing a sport keeps them.
		foreach ( array( 'yellowcards', 'redcards' ) as $card ) {
			update_option( 'wpcm_show_stats_' . $card, 'yes' );
			update_option( 'wpcm_match_show_stats_' . $card, 'yes' );
		}
		update_option( 'wpcm_sport', 'basketball' );
		WPCM_Admin_Settings::configure_sport( wpcm_get_sport_presets()['basketball'] );
		$match = $this->create_result( $this->home, $this->away, 80, 70, array(
			'meta' => array(
				'wpcm_players' => maybe_serialize( array(
					'lineup' => array( $this->create_player( 'Starter' ) => array( 'checked' => '1' ) ),
					// Saved while the sport was soccer.
					'subs'   => array( $this->create_player( 'Supersub' ) => array( 'checked' => '1', 'yellowcards' => '1' ) ),
				) ),
			),
		) );

		$html = $this->render_template( 'single-match/lineup.php', $match );

		$this->assertStringNotContainsString( 'class="notes"', $html );
		$this->assertStringNotContainsString( 'class="yellowcard"', $html );
		foreach ( $this->get_lineup_columns( $html ) as $table ) {
			$this->assertGreaterThan( 1, count( $table['headings'] ) );
			$this->assertSame( array( $table['headings'] ), $table['rows'] );
		}
	}

	public function test_lineup_hides_a_card_the_sport_does_not_have() {
		$match = $this->create_rugby_match();
		// Left over from Gaelic football.
		update_option( 'wpcm_show_stats_blackcards', 'yes' );
		update_option( 'wpcm_match_show_stats_blackcards', 'yes' );
		update_post_meta( $match, 'wpcm_players', maybe_serialize( array(
			'lineup' => array( $this->create_player( 'Starter' ) => array( 'checked' => '1', 'blackcards' => '1', 'redcards' => '1' ) ),
		) ) );

		$html = $this->render_template( 'single-match/lineup.php', $match );

		$this->assertStringContainsString( 'class="redcard"', $html );
		$this->assertStringNotContainsString( 'class="blackcard"', $html );
	}

	public function test_cleared_lineup_shows_no_empty_tables() {
		// What the players meta box stores once every player is unticked.
		$match = $this->create_result( $this->home, $this->away, 1, 0, array(
			'meta' => array(
				'wpcm_players'              => array(
					'lineup'        => array(),
					'subs'          => array(),
					'subs_not_used' => array(),
				),
				'_wpcm_match_subs_not_used' => array(),
			),
		) );

		$this->assertSame( '', trim( $this->render_template( 'single-match/lineup.php', $match ) ) );
	}

	public function test_lineup_hidden_for_fixtures() {
		$match = $this->create_match( $this->home, $this->away, array(
			'post_date' => '2030-01-05 15:00:00',
			'meta'      => array(
				'wpcm_players' => array( 'lineup' => array( $this->create_player( 'Starter' ) => array( 'checked' => '1' ) ) ),
			),
		) );

		$this->assertSame( '', trim( $this->render_template( 'single-match/lineup.php', $match ) ) );
	}

	public function test_score_shows_result_and_fixture_separator() {
		$result  = $this->create_result( $this->home, $this->away, 3, 2 );
		$fixture = $this->create_match( $this->home, $this->away, array( 'post_date' => '2030-01-05 15:00:00' ) );

		$this->assertMatchesRegularExpression( '#3\s*<span class="wpcm-match-score-delimiter">-</span>\s*2#', $this->render_template( 'single-match/score.php', $result ) );
		$this->assertStringNotContainsString( 'wpcm-match-score-delimiter', $this->render_template( 'single-match/score.php', $fixture ) );
	}

	public function test_status_shows_extra_time_and_penalties() {
		$match = $this->create_result( $this->home, $this->away, 1, 1, array(
			'meta' => array(
				'wpcm_overtime'             => '1',
				'wpcm_shootout'             => '1',
				'_wpcm_home_shootout_goals' => '4',
				'_wpcm_away_shootout_goals' => '3',
			),
		) );

		$html = $this->render_template( 'single-match/status.php', $match );

		$this->assertStringContainsString( 'AET', $html );
		$this->assertMatchesRegularExpression( '/Pens:\s*4\s*-\s*3/', $html );
	}

	public function test_referee_and_attendance_respect_settings() {
		$match = $this->create_result( $this->home, $this->away, 1, 0, array(
			'meta' => array(
				'wpcm_referee'    => 'A <b>Ref</b>',
				'wpcm_attendance' => '1234',
			),
		) );

		update_option( 'wpcm_results_show_referee', 'no' );
		update_option( 'wpcm_results_show_attendance', 'no' );
		$this->assertSame( '', trim( $this->render_template( 'single-match/referee.php', $match ) ) );
		$this->assertSame( '', trim( $this->render_template( 'single-match/attendance.php', $match ) ) );

		update_option( 'wpcm_results_show_referee', 'yes' );
		update_option( 'wpcm_results_show_attendance', 'yes' );
		$this->assertStringContainsString( 'A &lt;b&gt;Ref&lt;/b&gt;', $this->render_template( 'single-match/referee.php', $match ) );
		$this->assertStringContainsString( '1234', $this->render_template( 'single-match/attendance.php', $match ) );
	}

	public function test_club_names_and_comp() {
		$comp  = $this->create_term( 'Premier Cup', 'wpcm_comp' );
		$match = $this->create_match( $this->home, $this->away );
		wp_set_object_terms( $match, $comp, 'wpcm_comp' );

		$this->assertStringContainsString( 'Home Town', $this->render_template( 'single-match/home-club.php', $match ) );
		$this->assertStringContainsString( 'Away United', $this->render_template( 'single-match/away-club.php', $match ) );
		$this->assertStringContainsString( 'Premier Cup', $this->render_template( 'single-match/comp.php', $match ) );
	}

	public function test_report_and_preview() {
		$result  = $this->create_result( $this->home, $this->away, 1, 0, array( 'post_content' => 'What a game.' ) );
		$fixture = $this->create_match( $this->home, $this->away, array(
			'post_date'    => '2030-01-05 15:00:00',
			'post_excerpt' => 'Big one coming.',
		) );

		$this->assertStringContainsString( 'What a game.', $this->render_template( 'single-match/report.php', $result ) );
		$this->assertStringContainsString( 'Big one coming.', $this->render_template( 'single-match/report.php', $fixture ) );
	}
}

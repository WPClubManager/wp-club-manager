<?php
/**
 * Tests for the match CSV importer.
 */

require_once __DIR__ . '/MatchesTestCase.php';

class MatchesImporterTest extends MatchesTestCase {

	/** @var WPCM_Match_Importer */
	private $importer;

	/** @var string[] */
	private $columns;

	public function _setUp() {
		parent::_setUp();

		require_once ABSPATH . 'wp-admin/includes/class-wp-importer.php';
		require_once WPCM()->plugin_path() . '/includes/admin/importers/class-wpcm-importer.php';
		require_once WPCM()->plugin_path() . '/includes/admin/importers/class-wpcm-match-importer.php';

		$this->importer = new WPCM_Match_Importer();
		$this->columns  = array_keys( $this->importer->columns );
	}

	/**
	 * Run an import of one or more rows and return the output.
	 *
	 * @param array $rows Rows of 12 cells each.
	 *
	 * @return string
	 */
	private function import_rows( $rows ) {
		$data = array();
		foreach ( $rows as $row ) {
			$data = array_merge( $data, array_pad( $row, count( $this->columns ), '' ) );
		}

		ob_start();
		$this->importer->import( $data, $this->columns );

		return ob_get_clean();
	}

	/**
	 * @return WP_Post[]
	 */
	private function imported_matches() {
		return get_posts( array(
			'post_type'   => 'wpcm_match',
			'post_status' => 'any',
			'numberposts' => -1,
			'orderby'     => 'ID',
			'order'       => 'ASC',
		) );
	}

	/**
	 * Parse the sample CSV shipped with the plugin.
	 *
	 * @return array
	 */
	private function sample_rows() {
		$handle = fopen( WPCM()->plugin_path() . '/dummy-data/match-sample.csv', 'r' );
		$rows   = array();
		fgetcsv( $handle, 0, ',', '"', '\\' );
		while ( false !== ( $row = fgetcsv( $handle, 0, ',', '"', '\\' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
			$rows[] = $row;
		}
		fclose( $handle );

		return $rows;
	}

	public function test_columns_match_the_sample_csv_header() {
		$this->assertCount( 12, $this->columns );
		$this->assertSame( 'post_date', $this->columns[0] );
		$this->assertSame( 'wpcm_players', $this->columns[11] );
	}

	public function test_import_creates_match_with_clubs_result_and_terms() {
		$home = $this->create_club( 'Arsenal' );

		$output = $this->import_rows( array(
			array( '2024/01/15', '15:00:00', 'Arsenal', 'Chelsea', '2-1', 'Premier League', '2023-24', 'First Team', 'Emirates', '60000', 'Mike Dean', '' ),
		) );

		$matches = $this->imported_matches();
		$this->assertCount( 1, $matches );
		$match = $matches[0]->ID;

		$this->assertStringContainsString( 'imported <strong>1</strong>', $output );
		$this->assertSame( '2024-01-15 15:00:00', $matches[0]->post_date );
		$this->assertSame( 'Arsenal v Chelsea', $matches[0]->post_title );
		$this->assertSame( $match . '-arsenal-v-chelsea', $matches[0]->post_name );
		$this->assertSame( (string) $home, get_post_meta( $match, 'wpcm_home_club', true ), 'Existing club is reused.' );

		$away = (int) get_post_meta( $match, 'wpcm_away_club', true );
		$this->assertSame( 'Chelsea', get_the_title( $away ), 'Missing club is created.' );
		$this->assertSame( '1', get_post_meta( $away, '_wpcm_import', true ) );

		$this->assertSame( '2', get_post_meta( $match, 'wpcm_home_goals', true ) );
		$this->assertSame( '1', get_post_meta( $match, 'wpcm_away_goals', true ) );
		$this->assertSame( '1', get_post_meta( $match, 'wpcm_played', true ) );
		$this->assertSame( '60000', get_post_meta( $match, 'wpcm_attendance', true ) );
		$this->assertSame( 'Mike Dean', get_post_meta( $match, 'wpcm_referee', true ) );
		$this->assertSame( array( 'Premier League' ), wp_get_object_terms( $match, 'wpcm_comp', array( 'fields' => 'names' ) ) );
		$this->assertSame( array( 'Emirates' ), wp_get_object_terms( $match, 'wpcm_venue', array( 'fields' => 'names' ) ) );
	}

	public function test_import_future_fixture_without_result_is_scheduled() {
		$this->import_rows( array(
			array( gmdate( 'Y' ) + 1 . '/08/01', '15:00', 'Arsenal', 'Chelsea' ),
		) );

		$matches = $this->imported_matches();
		$this->assertSame( 'future', $matches[0]->post_status );
		$this->assertSame( '', get_post_meta( $matches[0]->ID, 'wpcm_played', true ) );
	}

	public function test_import_accepts_dashed_and_unpadded_dates() {
		$this->import_rows( array(
			array( '2024-3-5', '19:45', 'Arsenal', 'Chelsea' ),
		) );

		$this->assertSame( '2024-03-05 19:45:00', $this->imported_matches()[0]->post_date );
	}

	public function test_import_multiple_rows() {
		$output = $this->import_rows( array(
			array( '2024/01/15', '15:00', 'Arsenal', 'Chelsea', '0-0' ),
			array( '2024/01/22', '15:00', 'Chelsea', 'Arsenal', '3-3' ),
		) );

		$this->assertCount( 2, $this->imported_matches() );
		$this->assertStringContainsString( 'imported <strong>2</strong>', $output );
		$clubs = wp_list_pluck( get_posts( array(
			'post_type'   => 'wpcm_club',
			'numberposts' => -1,
		) ), 'post_title' );
		$this->assertCount( 1, array_keys( $clubs, 'Arsenal', true ), 'Clubs are not duplicated.' );
		$this->assertCount( 1, array_keys( $clubs, 'Chelsea', true ), 'Clubs are not duplicated.' );
	}

	public function test_import_skips_blank_rows() {
		$this->import_rows( array(
			array( '', '', '', '' ),
			array( '2024/01/15', '15:00', 'Arsenal', 'Chelsea' ),
		) );

		$this->assertCount( 1, $this->imported_matches() );
	}

	public function test_import_nil_nil_result_is_played() {
		$this->import_rows( array(
			array( '2024/01/15', '15:00', 'Arsenal', 'Chelsea', '0-0' ),
		) );

		$match = $this->imported_matches()[0]->ID;
		$this->assertSame( '1', get_post_meta( $match, 'wpcm_played', true ) );
		$this->assertSame( 'draw', wpcm_get_match_outcome( $match ) );
	}

	/**
	 * Cricket results are read from the runs, not the goals.
	 */
	public function test_import_cricket_result_is_stored_as_runs() {
		update_option( 'wpcm_sport', 'cricket' );
		$home = $this->create_club( 'Arsenal' );
		update_option( 'wpcm_default_club', (string) $home );

		$this->import_rows( array(
			array( '2024/01/15', '15:00', 'Arsenal', 'Chelsea', '200 - 150' ),
			array( '2024/01/22', '15:00', 'Chelsea', 'Arsenal', '180-90' ),
			array( '2024/01/29', '15:00', 'Chelsea', 'Arsenal' ),
		) );

		$matches = $this->imported_matches();
		$runs    = maybe_unserialize( get_post_meta( $matches[0]->ID, '_wpcm_match_runs', true ) );
		$this->assertSame(
			array(
				'home' => '200',
				'away' => '150',
			),
			$runs
		);
		$this->assertSame( '200', get_post_meta( $matches[0]->ID, 'wpcm_home_goals', true ), 'The dashboard still reads the goals.' );
		$this->assertSame( 'win', wpcm_get_match_outcome( $matches[0]->ID ) );
		$this->assertSame( 'loss', wpcm_get_match_outcome( $matches[1]->ID ) );
		$this->assertFalse( metadata_exists( 'post', $matches[2]->ID, '_wpcm_match_runs' ), 'A fixture has no runs.' );
	}

	public function test_import_other_sports_do_not_store_runs() {
		$this->import_rows( array(
			array( '2024/01/15', '15:00', 'Arsenal', 'Chelsea', '2-1' ),
		) );

		$this->assertFalse( metadata_exists( 'post', $this->imported_matches()[0]->ID, '_wpcm_match_runs' ) );
	}

	public function test_import_result_without_separator_does_not_error() {
		$this->import_rows( array(
			array( '2024/01/15', '15:00', 'Arsenal', 'Chelsea', '3' ),
		) );

		$match = $this->imported_matches()[0]->ID;
		$this->assertSame( '', get_post_meta( $match, 'wpcm_played', true ) );
	}

	public function test_import_non_numeric_result_is_not_stored() {
		$this->import_rows( array(
			array( '2024/01/15', '15:00', 'Arsenal', 'Chelsea', 'P-P' ),
		) );

		$match = $this->imported_matches()[0]->ID;
		$this->assertSame( '', get_post_meta( $match, 'wpcm_played', true ) );
		$this->assertSame( '', get_post_meta( $match, 'wpcm_home_goals', true ) );
	}

	public function test_import_without_away_club_does_not_pick_a_random_club() {
		$this->create_club( 'Existing Club' );

		$this->import_rows( array(
			array( '2024/01/15', '10:00', 'Arsenal', '', '' ),
		) );

		$match = $this->imported_matches()[0]->ID;
		$this->assertEmpty( get_post_meta( $match, 'wpcm_away_club', true ) );
	}

	public function test_import_row_without_home_club_or_valid_date_is_skipped() {
		$output = $this->import_rows( array(
			array( '2024/01/15', '15:00', '', 'Chelsea' ),
			array( 'not a date', '15:00', 'Arsenal', 'Chelsea' ),
			array( '2024/01/15', '15:00', 'Arsenal', 'Chelsea' ),
		) );

		$this->assertCount( 1, $this->imported_matches() );
		$this->assertStringContainsString( 'imported <strong>1</strong>', $output );
		$this->assertStringContainsString( 'skipped <strong>2</strong>', $output );
	}

	public function test_import_lineup_with_stats() {
		$this->set_stats( array( 'goals', 'assists', 'yellowcards' ) );

		$this->import_rows( array(
			array( '2024/01/15', '15:00', 'Arsenal', 'Chelsea', '1-0', '', '2023-24', 'First Team', '', '', '', 'Ian Wright-1 0 0|Tony Adams-0 1 1' ),
		) );

		$match   = $this->imported_matches()[0]->ID;
		$players = maybe_unserialize( get_post_meta( $match, 'wpcm_players', true ) );
		$this->assertCount( 2, $players['lineup'] );

		$wright = get_posts( array(
			'post_type' => 'wpcm_player',
			'title'     => 'Ian Wright',
		) )[0];
		$this->assertSame(
			array(
				'checked' => '1',
				'goals'   => '1',
				'assists' => '0',
			),
			$players['lineup'][ $wright->ID ],
			'A zero card is dropped.'
		);
		$this->assertSame( 'Ian', get_post_meta( $wright->ID, '_wpcm_firstname', true ) );
		$this->assertSame( 'Wright', get_post_meta( $wright->ID, '_wpcm_lastname', true ) );
		$this->assertSame( array( '2023-24' ), wp_get_object_terms( $wright->ID, 'wpcm_season', array( 'fields' => 'names' ) ) );
		$this->assertSame( array( 'First Team' ), wp_get_object_terms( $wright->ID, 'wpcm_team', array( 'fields' => 'names' ) ) );
	}

	public function test_import_lineup_keeps_hyphenated_names() {
		$this->set_stats( array( 'goals' ) );

		$this->import_rows( array(
			array( '2024/01/15', '15:00', 'Arsenal', 'Chelsea', '1-0', '', '', '', '', '', '', 'Jean-Pierre Papin-1' ),
		) );

		$this->assertCount( 1, get_posts( array(
			'post_type' => 'wpcm_player',
			'title'     => 'Jean-Pierre Papin',
		) ) );
	}

	public function test_import_lineup_with_stat_count_mismatch_does_not_fatal() {
		$this->set_stats( array( 'goals', 'assists', 'rating' ) );

		$this->import_rows( array(
			array( '2024/01/15', '15:00', 'Arsenal', 'Chelsea', '1-0', '', '', '', '', '', '', 'Ian Wright-1|Tony Adams|Lee Dixon-0 1 7 9' ),
		) );

		$players = maybe_unserialize( get_post_meta( $this->imported_matches()[0]->ID, 'wpcm_players', true ) );
		$this->assertCount( 3, $players['lineup'] );
		foreach ( $players['lineup'] as $stats ) {
			$this->assertSame( '1', $stats['checked'] );
		}
	}

	public function test_import_lineup_with_no_stats_enabled_does_not_fatal() {
		$this->set_stats( array() );

		$this->import_rows( array(
			array( '2024/01/15', '15:00', 'Arsenal', 'Chelsea', '1-0', '', '', '', '', '', '', 'Ian Wright-1 0' ),
		) );

		$players = maybe_unserialize( get_post_meta( $this->imported_matches()[0]->ID, 'wpcm_players', true ) );
		$this->assertCount( 1, $players['lineup'] );
	}

	public function test_import_sample_csv_with_default_stats() {
		$rows = $this->sample_rows();

		$output = $this->import_rows( $rows );

		$matches = $this->imported_matches();
		$this->assertCount( 1, $matches );
		$this->assertStringContainsString( 'imported <strong>1</strong>', $output );
		$this->assertSame( '31,423', get_post_meta( $matches[0]->ID, 'wpcm_attendance', true ) );

		$players = maybe_unserialize( get_post_meta( $matches[0]->ID, 'wpcm_players', true ) );
		$this->assertCount( 3, $players['lineup'], 'The trailing | in the sample does not create a blank player.' );
		$this->assertCount( 3, get_posts( array( 'post_type' => 'wpcm_player' ) ), 'No blank player is created.' );
	}

	public function test_import_does_not_remove_existing_player_seasons() {
		$this->set_stats( array( 'goals' ) );
		$old    = $this->create_term( '2022-23', 'wpcm_season' );
		$player = self::factory()->post->create( array(
			'post_type'   => 'wpcm_player',
			'post_title'  => 'Ian Wright',
			'post_status' => 'publish',
		) );
		wp_set_object_terms( $player, array( $old ), 'wpcm_season' );

		$this->import_rows( array(
			array( '2024/01/15', '15:00', 'Arsenal', 'Chelsea', '1-0', '', '2023-24', '', '', '', '', 'Ian Wright-1' ),
		) );

		$seasons = wp_get_object_terms( $player, 'wpcm_season', array( 'fields' => 'names' ) );
		sort( $seasons );
		$this->assertSame( array( '2022-23', '2023-24' ), $seasons );
	}

	public function test_import_page_text() {
		$this->assertStringContainsString( 'Import Matches', $this->capture( array( $this->importer, 'header' ) ) );
		$this->assertStringContainsString( 'match-sample.csv', $this->capture( array( $this->importer, 'greet' ) ) );
		$this->assertStringContainsString( 'edit.php?post_type=wpcm_match', $this->capture( array( $this->importer, 'import_end' ) ) );
	}

	/**
	 * Enable exactly these player stats.
	 *
	 * @param string[] $keys Stat keys.
	 */
	private function set_stats( $keys ) {
		foreach ( wpcm_get_preset_labels() as $key => $label ) {
			update_option( 'wpcm_show_stats_' . $key, in_array( $key, $keys, true ) ? 'yes' : 'no' );
		}
	}
}

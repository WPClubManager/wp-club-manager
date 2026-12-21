<?php
/**
 * Tests for the player, staff and club CSV importers and their base class.
 */
class PeopleImporterTest extends WPCMTestCase {

	/** @var string[] */
	private $files = array();

	public function _setUp() {
		parent::_setUp();

		if ( ! class_exists( 'WP_Importer' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-importer.php';
		}
		require_once ABSPATH . 'wp-admin/includes/post.php';
		$dir = WPCM()->plugin_path() . '/includes/admin/importers/';
		require_once $dir . 'class-wpcm-importer.php';
		require_once $dir . 'class-wpcm-player-importer.php';
		require_once $dir . 'class-wpcm-staff-importer.php';
		require_once $dir . 'class-wpcm-club-importer.php';
	}

	public function _tearDown() {
		foreach ( $this->files as $file ) {
			if ( file_exists( $file ) ) {
				unlink( $file );
			}
		}
		parent::_tearDown();
	}

	/**
	 * Run import() as step 2 of the importer does, with the default column order.
	 *
	 * @param WPCM_Importer $importer Importer.
	 * @param array         $rows     Rows.
	 * @param array|null    $columns  Column keys, defaults to the importer's.
	 * @return string Output.
	 */
	private function import( $importer, $rows, $columns = null ) {
		$columns = null === $columns ? array_keys( $importer->columns ) : $columns;
		ob_start();
		$importer->import( array_merge( ...$rows ), $columns );
		return ob_get_clean();
	}

	private function csv( $contents ) {
		$file          = wp_tempnam( 'wpcm-import' );
		$this->files[] = $file;
		file_put_contents( $file, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		return $file;
	}

	/**
	 * Render step 1 (the editable preview) for a CSV file.
	 *
	 * @param WPCM_Importer $importer Importer.
	 * @param string        $file     File path.
	 * @return string
	 */
	private function preview( $importer, $file ) {
		$importer->delimiter = ',';
		ob_start();
		$importer->import_table( $file );
		return ob_get_clean();
	}

	private function find( $type, $title ) {
		$posts = get_posts( array(
			'post_type'   => $type,
			'title'       => $title,
			'numberposts' => -1,
			'post_status' => 'any',
		) );
		return $posts;
	}

	// -----------------------------------------------------------------------
	// Player importer.
	// -----------------------------------------------------------------------

	public function test_player_import_matches_sample_csv() {
		$importer = new WPCM_Player_Importer();
		$handle   = fopen( WPCM()->plugin_path() . '/dummy-data/player-sample.csv', 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$header   = fgetcsv( $handle );
		$row      = fgetcsv( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		$this->assertCount( count( $importer->columns ), $header, 'Sample has one column per importer column.' );

		$output = $this->import( $importer, array( $row ) );

		$this->assertSame( 1, $importer->imported );
		$this->assertStringContainsString( 'imported <strong>1</strong> players', $output );
		$players = $this->find( 'wpcm_player', 'Enner Valencia' );
		$this->assertCount( 1, $players );
		$id = $players[0]->ID;
		$this->assertSame( 'publish', $players[0]->post_status );
		$this->assertSame( '31', get_post_meta( $id, 'wpcm_number', true ) );
		$this->assertSame( 'Enner', get_post_meta( $id, '_wpcm_firstname', true ) );
		$this->assertSame( 'Valencia', get_post_meta( $id, '_wpcm_lastname', true ) );
		$this->assertSame( '1989-11-04', get_post_meta( $id, 'wpcm_dob', true ) );
		$this->assertSame( '179cm', get_post_meta( $id, 'wpcm_height', true ) );
		$this->assertSame( '72kg', get_post_meta( $id, 'wpcm_weight', true ) );
		$this->assertSame( 'San Lorenzo', get_post_meta( $id, 'wpcm_hometown', true ) );
		$this->assertSame( 'ec', get_post_meta( $id, 'wpcm_natl', true ) );
		$this->assertSame( 'Emelec, Pachuca', get_post_meta( $id, 'wpcm_prevclubs', true ) );
		$this->assertSame( '1', get_post_meta( $id, '_wpcm_import', true ) );
		$this->assertSame( array( 'Forward' ), wp_get_object_terms( $id, 'wpcm_position', array( 'fields' => 'names' ) ) );
	}

	public function test_player_import_skips_rows_without_name_and_blank_rows() {
		$importer = new WPCM_Player_Importer();
		$this->import( $importer, array(
			array( '9', '', '', 'Forward', '', '', '', '', '', '' ),
			array( '', '', '', '', '', '', '', '', '', '' ),
			array( '10', 'Only', '', '', '', '', '', '', '', '' ),
		) );

		$this->assertSame( 1, $importer->imported );
		$this->assertSame( 1, $importer->skipped );
		$this->assertCount( 1, $this->find( 'wpcm_player', 'Only' ) );
	}

	/**
	 * array_filter() on the row dropped "0", so a squad number 0 was lost.
	 */
	public function test_player_import_keeps_squad_number_zero() {
		$importer = new WPCM_Player_Importer();
		$this->import( $importer, array(
			array( '0', 'Zero', 'Keeper', '', '', '', '', '', '', '' ),
		) );

		$players = $this->find( 'wpcm_player', 'Zero Keeper' );
		$this->assertSame( '0', get_post_meta( $players[0]->ID, 'wpcm_number', true ) );
	}

	public function test_player_import_multiple_positions_and_nationality_placeholder() {
		$importer = new WPCM_Player_Importer();
		$this->import( $importer, array(
			array( '4', 'Multi', 'Role', 'Defender|Midfielder', '', '', '', '', '*', '' ),
		) );

		$players   = $this->find( 'wpcm_player', 'Multi Role' );
		$positions = wp_get_object_terms( $players[0]->ID, 'wpcm_position', array( 'fields' => 'names' ) );
		sort( $positions );
		$this->assertSame( array( 'Defender', 'Midfielder' ), $positions );
		$this->assertSame( '', get_post_meta( $players[0]->ID, 'wpcm_natl', true ) );
	}

	/**
	 * "Defender | Midfielder" created a " Midfielder" term next to "Midfielder".
	 */
	public function test_player_import_trims_position_names() {
		wp_insert_term( 'Midfielder', 'wpcm_position' );
		$importer = new WPCM_Player_Importer();
		$this->import( $importer, array(
			array( '4', 'Spaced', 'Pipes', 'Defender | Midfielder', '', '', '', '', '', '' ),
		) );

		$players   = $this->find( 'wpcm_player', 'Spaced Pipes' );
		$positions = wp_get_object_terms( $players[0]->ID, 'wpcm_position', array( 'fields' => 'names' ) );
		sort( $positions );
		$this->assertSame( array( 'Defender', 'Midfielder' ), $positions );
	}

	public function test_player_import_duplicate_names_get_unique_slugs() {
		$importer = new WPCM_Player_Importer();
		$this->import( $importer, array(
			array( '1', 'Same', 'Name', '', '', '', '', '', '', '' ),
			array( '2', 'Same', 'Name', '', '', '', '', '', '', '' ),
		) );

		$players = $this->find( 'wpcm_player', 'Same Name' );
		$this->assertCount( 2, $players );
		$this->assertNotSame( $players[0]->post_name, $players[1]->post_name );
	}

	public function test_player_import_with_reordered_and_disabled_columns() {
		$importer = new WPCM_Player_Importer();
		$this->import(
			$importer,
			array( array( 'Last', 'First', 'ignored', '12' ) ),
			array( '_wpcm_lastname', '_wpcm_firstname', '0', 'wpcm_number' )
		);

		$players = $this->find( 'wpcm_player', 'First Last' );
		$this->assertCount( 1, $players );
		$this->assertSame( '12', get_post_meta( $players[0]->ID, 'wpcm_number', true ) );
	}

	public function test_player_import_strips_tags_from_names() {
		$importer = new WPCM_Player_Importer();
		$this->import( $importer, array(
			array( '1', '<script>x</script>Bad', 'Name', '', '', '', '', '', '', '' ),
		) );
		$this->assertCount( 1, $this->find( 'wpcm_player', 'Bad Name' ) );
	}

	// -----------------------------------------------------------------------
	// Staff importer (beyond StaffImportTest).
	// -----------------------------------------------------------------------

	public function test_staff_import_multiple_jobs_and_trimmed_names() {
		$importer = new WPCM_Staff_Importer();
		$this->import( $importer, array(
			array( 'Ana', 'Lopez', 'Coach | Physio', '1980-01-01', 'ES', 'ana@example.com', '0' ),
		) );

		$staff = $this->find( 'wpcm_staff', 'Ana Lopez' );
		$this->assertCount( 1, $staff );
		$jobs = wp_get_object_terms( $staff[0]->ID, 'wpcm_jobs', array( 'fields' => 'names' ) );
		sort( $jobs );
		$this->assertSame( array( 'Coach', 'Physio' ), $jobs );
		$this->assertSame( '0', get_post_meta( $staff[0]->ID, '_wpcm_staff_phone', true ) );
	}

	/**
	 * Email, phone and date of birth were stored without any sanitising.
	 */
	public function test_staff_import_sanitises_contact_fields() {
		$importer = new WPCM_Staff_Importer();
		$this->import( $importer, array(
			array( 'Eve', 'Hacker', '', '<b>1980-01-01</b>', '', '<script>x</script>eve@example.com', '<i>123</i>' ),
		) );

		$staff = $this->find( 'wpcm_staff', 'Eve Hacker' );
		$this->assertSame( '1980-01-01', get_post_meta( $staff[0]->ID, 'wpcm_dob', true ) );
		$this->assertSame( 'eve@example.com', get_post_meta( $staff[0]->ID, '_wpcm_staff_email', true ) );
		$this->assertSame( '123', get_post_meta( $staff[0]->ID, '_wpcm_staff_phone', true ) );
	}

	// -----------------------------------------------------------------------
	// Club importer.
	// -----------------------------------------------------------------------

	public function test_club_import_sample_and_duplicates() {
		$importer = new WPCM_Club_Importer();
		$output   = $this->import( $importer, array(
			array( 'Barcelona', 'Nou Camp' ),
			array( 'AC Milan', 'San Siro' ),
			array( 'Barcelona', 'Nou Camp' ),
			array( '', 'Nowhere' ),
		) );

		$this->assertSame( 2, $importer->imported );
		$this->assertSame( 2, $importer->skipped );
		$this->assertStringContainsString( 'imported <strong>2</strong> clubs', $output );

		$clubs = $this->find( 'wpcm_club', 'Barcelona' );
		$this->assertCount( 1, $clubs );
		$this->assertSame( array( 'Nou Camp' ), wp_get_object_terms( $clubs[0]->ID, 'wpcm_venue', array( 'fields' => 'names' ) ) );
	}

	public function test_club_import_skips_existing_club() {
		self::factory()->post->create( array(
			'post_type'   => 'wpcm_club',
			'post_title'  => 'Existing FC',
			'post_status' => 'publish',
		) );
		$importer = new WPCM_Club_Importer();
		$this->import( $importer, array( array( 'Existing FC', '' ) ) );

		$this->assertSame( 0, $importer->imported );
		$this->assertCount( 1, $this->find( 'wpcm_club', 'Existing FC' ) );
	}

	public function test_club_import_without_venue() {
		$importer = new WPCM_Club_Importer();
		$this->import( $importer, array( array( 'No Ground FC', '' ) ) );

		$clubs = $this->find( 'wpcm_club', 'No Ground FC' );
		$this->assertSame( array(), wp_get_object_terms( $clubs[0]->ID, 'wpcm_venue', array( 'fields' => 'names' ) ) );
	}

	// -----------------------------------------------------------------------
	// Base importer: preview table (step 1).
	// -----------------------------------------------------------------------

	public function test_preview_lists_rows_after_header() {
		$importer = new WPCM_Club_Importer();
		$html     = $this->preview( $importer, $this->csv( "Name,Venue\nBarcelona,Nou Camp\n\"Club, With Comma\",Ground\n" ) );

		$this->assertSame( 2, $importer->imported );
		$this->assertStringContainsString( 'value="Barcelona"', $html );
		$this->assertStringContainsString( 'value="Club, With Comma"', $html );
		$this->assertStringNotContainsString( 'value="Name"', $html, 'Header row is not imported.' );
		$this->assertStringContainsString( 'name="wpcm_columns[]"', $html );
		$this->assertStringContainsString( 'step=2', $html );
	}

	public function test_preview_with_short_rows_fills_blanks() {
		$importer = new WPCM_Player_Importer();
		$html     = $this->preview( $importer, $this->csv( "Number,First\n7,Kevin\n" ) );

		$this->assertSame( 1, $importer->imported );
		$this->assertStringContainsString( 'value="Kevin"', $html );
		$this->assertSame( 20, substr_count( $html, 'name="wpcm_import[]"' ), 'One row plus a blank row, ten columns each.' );
	}

	/**
	 * An empty file made fgetcsv() return false and count(false) fatal on PHP 8.
	 */
	public function test_preview_of_empty_file_shows_error() {
		$importer = new WPCM_Club_Importer();
		$html     = $this->preview( $importer, $this->csv( '' ) );

		$this->assertStringContainsString( 'The CSV is invalid.', $html );
	}

	/**
	 * Values were passed through esc_html(), which blanks invalid UTF-8, so
	 * a Latin-1 (Excel) CSV lost every accented name.
	 */
	public function test_preview_converts_latin1_files_to_utf8() {
		$importer = new WPCM_Player_Importer();
		$latin1   = mb_convert_encoding( "Number,First,Last\n9,José,Müller\n", 'ISO-8859-1', 'UTF-8' );
		$html     = $this->preview( $importer, $this->csv( $latin1 ) );

		$this->assertStringContainsString( 'value="José"', $html );
		$this->assertStringContainsString( 'value="Müller"', $html );
	}

	public function test_preview_strips_utf8_bom_and_keeps_utf8() {
		$importer = new WPCM_Club_Importer();
		$html     = $this->preview( $importer, $this->csv( "\xEF\xBB\xBFName,Venue\nBrøndby IF,Brøndby Stadion\n" ) );

		$this->assertStringContainsString( 'value="Brøndby IF"', $html );
	}

	public function test_preview_honours_semicolon_delimiter() {
		$importer            = new WPCM_Club_Importer();
		$importer->delimiter = ';';
		ob_start();
		$importer->import_table( $this->csv( "Name;Venue\nLyon;Groupama\n" ) );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'value="Lyon"', $html );
		$this->assertStringContainsString( 'value="Groupama"', $html );
	}

	public function test_format_data_from_csv() {
		$importer = new WPCM_Club_Importer();
		$this->assertSame( 'abc', $importer->format_data_from_csv( 'abc', 'UTF-8' ) );
		$this->assertSame( 'é', $importer->format_data_from_csv( "\xE9", 'ISO-8859-1' ) );
	}

	public function test_dropdown_selects_column_and_offers_disable() {
		$importer = new WPCM_Staff_Importer();
		ob_start();
		$importer->dropdown( 'wpcm_jobs' );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'data-index="2"', $html );
		$this->assertStringContainsString( '<option value="0">', $html );
		$this->assertMatchesRegularExpression( '/value="wpcm_jobs"\s+selected/', $html );
	}

	public function test_header_footer_and_greet() {
		$importer = new WPCM_Player_Importer();
		ob_start();
		$importer->header();
		$importer->greet();
		$importer->footer();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'Import Players', $html );
		$this->assertStringContainsString( 'dummy-data/player-sample.csv', $html );
		$this->assertStringContainsString( 'import=wpclubmanager_player_csv&#038;step=1', $html );
		$this->assertSame( 60, $importer->bump_request_timeout( 5 ) );
	}

	/**
	 * CR-only line endings (classic Mac format) must parse correctly without
	 * ini_set('auto_detect_line_endings'), which was deprecated in PHP 8.1.
	 */
	public function test_preview_parses_cr_only_line_endings() {
		$importer = new WPCM_Club_Importer();
		$html     = $this->preview( $importer, $this->csv( "Name,Venue\rBarcelona,Nou Camp\r" ) );

		$this->assertSame( 1, $importer->imported );
		$this->assertStringContainsString( 'value="Barcelona"', $html );
		$this->assertStringContainsString( 'value="Nou Camp"', $html );
	}

	/**
	 * CRLF line endings (Windows format) must parse correctly.
	 */
	public function test_preview_parses_crlf_line_endings() {
		$importer = new WPCM_Club_Importer();
		$html     = $this->preview( $importer, $this->csv( "Name,Venue\r\nBarcelona,Nou Camp\r\n" ) );

		$this->assertSame( 1, $importer->imported );
		$this->assertStringContainsString( 'value="Barcelona"', $html );
	}

	/**
	 * PHP 8.1 deprecated ini_set('auto_detect_line_endings'). The importer
	 * must not trigger that deprecation during import_table() (the preview step).
	 */
	public function test_preview_does_not_trigger_auto_detect_line_endings_deprecation() {
		$deprecations = array();
		set_error_handler(
			static function ( $errno, $errstr ) use ( &$deprecations ) {
				if ( E_DEPRECATED === $errno ) {
					$deprecations[] = $errstr;
				}
				return false; // Let default handler run too.
			},
			E_DEPRECATED
		);

		$importer = new WPCM_Club_Importer();
		$this->preview( $importer, $this->csv( "Name,Venue\nFC Test,Wembley\n" ) );

		restore_error_handler();

		foreach ( $deprecations as $msg ) {
			$this->assertStringNotContainsString( 'auto_detect_line_endings', $msg );
		}
	}
}

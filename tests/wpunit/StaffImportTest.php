<?php
/**
 * Tests for the staff CSV importer.
 *
 * @see https://github.com/WPClubManager/wp-club-manager/issues/134
 */
class StaffImportTest extends WPCMTestCase {

	/**
	 * @var WPCM_Staff_Importer|null
	 */
	private $importer;

	public function _setUp() {
		parent::_setUp();

		if ( ! class_exists( 'WP_Importer' ) ) {
			$wp_importer_file = ABSPATH . 'wp-admin/includes/class-wp-importer.php';
			if ( file_exists( $wp_importer_file ) ) {
				require_once $wp_importer_file;
			}
		}

		$importer_file = WPCM()->plugin_path() . '/includes/admin/importers/class-wpcm-importer.php';
		if ( file_exists( $importer_file ) ) {
			require_once $importer_file;
		}

		$staff_importer_file = WPCM()->plugin_path() . '/includes/admin/importers/class-wpcm-staff-importer.php';
		if ( file_exists( $staff_importer_file ) ) {
			require_once $staff_importer_file;
		}

		if ( class_exists( 'WPCM_Staff_Importer' ) ) {
			$this->importer = new WPCM_Staff_Importer();
		}
	}

	public function _tearDown() {
		$staff = get_posts( array(
			'post_type'   => 'wpcm_staff',
			'numberposts' => -1,
			'post_status' => 'any',
			'meta_key'    => '_wpcm_import',
			'fields'      => 'ids',
		) );
		foreach ( $staff as $staff_id ) {
			wp_delete_post( $staff_id, true );
		}
		parent::_tearDown();
	}

	/**
	 * Run the importer on rows laid out like dummy-data/staff-sample.csv.
	 *
	 * @param array $rows Rows of 7 values each.
	 */
	private function import_rows( $rows ) {
		$columns = array_keys( $this->importer->columns );
		$data    = array_merge( ...$rows );

		ob_start();
		$this->importer->import( $data, $columns );
		ob_end_clean();
	}

	/**
	 * Find an imported staff member by post title.
	 *
	 * @param string $title Post title.
	 * @return WP_Post|null
	 */
	private function find_staff( $title ) {
		$posts = get_posts( array(
			'post_type'   => 'wpcm_staff',
			'title'       => $title,
			'numberposts' => 1,
		) );
		return $posts ? $posts[0] : null;
	}

	/**
	 * A row in the sample format is imported, not skipped.
	 */
	public function test_import_creates_staff_from_first_and_last_name() {
		if ( ! $this->importer ) {
			$this->markTestSkipped( 'WP_Importer class not available.' );
		}

		$this->import_rows( array(
			array( 'John', 'Smith', 'Physiotherapist', '1973-10-14', 'US', 'name@example.com', '0123456789' ),
		) );

		$this->assertSame( 1, $this->importer->imported, 'One staff member should be imported.' );
		$this->assertSame( 0, $this->importer->skipped, 'No rows should be skipped.' );

		$staff = $this->find_staff( 'John Smith' );
		$this->assertNotNull( $staff, 'Staff post should be titled with first and last name.' );
		$this->assertSame( 'John', get_post_meta( $staff->ID, '_wpcm_firstname', true ) );
		$this->assertSame( 'Smith', get_post_meta( $staff->ID, '_wpcm_lastname', true ) );
		$this->assertSame( '1973-10-14', get_post_meta( $staff->ID, 'wpcm_dob', true ) );
		$this->assertSame( 'us', get_post_meta( $staff->ID, 'wpcm_natl', true ) );
		$this->assertSame( 'name@example.com', get_post_meta( $staff->ID, '_wpcm_staff_email', true ) );

		$jobs = wp_get_object_terms( $staff->ID, 'wpcm_jobs', array( 'fields' => 'names' ) );
		$this->assertSame( array( 'Physiotherapist' ), $jobs );
	}

	/**
	 * Multi-word first and last names are kept as given, not re-split on spaces.
	 */
	public function test_import_keeps_multi_word_names() {
		if ( ! $this->importer ) {
			$this->markTestSkipped( 'WP_Importer class not available.' );
		}

		$this->import_rows( array(
			array( 'Mary Jane', 'Van Dyke', 'Head Coach', '1980-01-01', 'US', '', '' ),
		) );

		$staff = $this->find_staff( 'Mary Jane Van Dyke' );
		$this->assertNotNull( $staff );
		$this->assertSame( 'Mary Jane', get_post_meta( $staff->ID, '_wpcm_firstname', true ) );
		$this->assertSame( 'Van Dyke', get_post_meta( $staff->ID, '_wpcm_lastname', true ) );
	}

	/**
	 * Several rows import, and a row with no name is skipped.
	 */
	public function test_import_counts_imported_and_skipped_rows() {
		if ( ! $this->importer ) {
			$this->markTestSkipped( 'WP_Importer class not available.' );
		}

		$this->import_rows( array(
			array( 'Olivia', 'Kolshinski', 'Head Coach', '1980-01-01', 'US', '', '' ),
			array( 'Derek', 'Hart', 'Assistant Coach', '1980-01-01', 'US', '', '' ),
			array( '', '', 'Assistant Coach', '1980-01-01', 'US', '', '' ),
		) );

		$this->assertSame( 2, $this->importer->imported );
		$this->assertSame( 1, $this->importer->skipped );
	}
}

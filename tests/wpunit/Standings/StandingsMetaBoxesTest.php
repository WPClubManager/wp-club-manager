<?php
/**
 * League table admin meta boxes: Table Stats, Table Details, Table Notes and
 * the club screen's "Add to League Table" box.
 */

require_once __DIR__ . '/StandingsTestCase.php';

class StandingsMetaBoxesTest extends StandingsTestCase {

	/** @var int */
	private $admin;

	/** @var int */
	private $club_a;

	/** @var int */
	private $club_b;

	public function _setUp() {
		parent::_setUp();
		require_once WPCM()->plugin_path() . '/includes/admin/wpcm-meta-box-functions.php';
		foreach ( array( 'table-stats', 'table-details', 'table-notes', 'club-table' ) as $box ) {
			require_once WPCM()->plugin_path() . '/includes/admin/post-types/meta-boxes/class-wpcm-meta-box-' . $box . '.php';
		}

		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin );

		update_option( 'wpcm_standings_columns_display', 'p,w,d,l,f,a,gd,pts' );
		$this->club_a = $this->make_club( 'Box Alpha' );
		$this->club_b = $this->make_club( 'Box Bravo' );
		$this->make_match( $this->club_a, $this->club_b, '2', '1' );
	}

	public function _tearDown() {
		$_POST    = array();
		$_REQUEST = array();
		parent::_tearDown();
	}

	/**
	 * @param string $class Meta box class.
	 * @param int    $post  Post ID.
	 * @return string
	 */
	private function output( $class, $post ) {
		// The admin screen sets the global post; field helpers read it.
		$GLOBALS['post'] = get_post( $post );
		ob_start();
		call_user_func( array( $class, 'output' ), get_post( $post ) );
		return ob_get_clean();
	}

	/**
	 * Simulate a valid meta box form submission.
	 *
	 * @param array $data POST fields.
	 */
	private function post( $data ) {
		$nonce    = wp_create_nonce( 'wpclubmanager_save_data' );
		$_POST    = wp_slash( array_merge( array( 'wpclubmanager_meta_nonce' => $nonce ), $data ) );
		$_REQUEST = $_POST;
	}

	/**
	 * Value of a named or data-index input in the rendered meta box.
	 *
	 * @param string $html  Rendered HTML.
	 * @param string $xpath XPath query.
	 * @return array
	 */
	private function values( $html, $xpath ) {
		$doc = new DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><html><body>' . $html . '</body></html>' );
		libxml_clear_errors();
		$out = array();
		foreach ( ( new DOMXPath( $doc ) )->query( $xpath ) as $node ) {
			$out[] = $node->getAttribute( 'value' );
		}
		return $out;
	}

	// -------------------------------------------------------------------
	// Table Stats
	// -------------------------------------------------------------------

	public function test_stats_box_shows_totals_auto_and_manual_values() {
		$table = $this->make_table( array( $this->club_a, $this->club_b ), array(
			$this->club_a => array( 'pts' => -1 ),
			$this->club_b => array( 'pts' => 0 ),
		) );

		$html = $this->output( 'WPCM_Meta_Box_Table_Stats', $table );

		$row = '//tr[@data-club="' . $this->club_a . '"]';
		$this->assertSame( array( '2' ), $this->values( $html, $row . '/td[contains(@class,"wpcm-table-stats-total")]/input[@data-index="pts"]' ) );
		$this->assertSame( array( '3' ), $this->values( $html, $row . '/td[contains(@class,"wpcm-table-stats-auto")]/input[@data-index="pts"]' ) );
		$this->assertSame( array( '-1' ), $this->values( $html, '//input[@name="wpcm_table_stats[' . $this->club_a . '][pts]"]' ) );
		$this->assertSame( array( (string) $this->club_a, (string) $this->club_b ), $this->values( $html, '//input[@name="wpcm_table_clubs[]"]' ) );
		$this->assertStringContainsString( 'wpclubmanager_meta_nonce', $html );
	}

	/**
	 * Clubs added from the club screen have no manual row; the box rendered
	 * them with every total and auto value as 0.
	 */
	public function test_stats_box_shows_auto_stats_for_club_without_manual_row() {
		$table = $this->make_table( array( $this->club_a, $this->club_b ), array() );

		$html = $this->output( 'WPCM_Meta_Box_Table_Stats', $table );

		$row = '//tr[@data-club="' . $this->club_a . '"]';
		$this->assertSame( array( '3' ), $this->values( $html, $row . '/td[contains(@class,"wpcm-table-stats-total")]/input[@data-index="pts"]' ) );
		$this->assertSame( array( '3' ), $this->values( $html, $row . '/td[contains(@class,"wpcm-table-stats-auto")]/input[@data-index="pts"]' ) );
		$this->assertSame( array( '0' ), $this->values( $html, '//input[@name="wpcm_table_stats[' . $this->club_a . '][pts]"]' ) );
	}

	public function test_stats_box_for_new_table_without_terms_has_no_warnings() {
		$table = wp_insert_post( array(
			'post_type'   => 'wpcm_table',
			'post_title'  => 'Brand New',
			'post_status' => 'auto-draft',
		) );

		$html = $this->output( 'WPCM_Meta_Box_Table_Stats', $table );

		$this->assertStringContainsString( 'wpcm-table-stats', $html );
		$this->assertSame( array(), $this->values( $html, '//input[@name="wpcm_table_clubs[]"]' ) );
	}

	public function test_stats_box_lists_competition_clubs_for_table_saved_empty() {
		$table = $this->make_table( array() );

		$html = $this->output( 'WPCM_Meta_Box_Table_Stats', $table );

		$this->assertEqualsCanonicalizing( array( (string) $this->club_a, (string) $this->club_b ), $this->values( $html, '//input[@name="wpcm_table_clubs[]"]' ) );
	}

	public function test_stats_box_skips_columns_the_sport_lacks() {
		update_option( 'wpcm_standings_columns_display', 'p,otw,pts' );
		$table = $this->make_table( array( $this->club_a ) );

		$html = $this->output( 'WPCM_Meta_Box_Table_Stats', $table );

		$this->assertStringNotContainsString( 'data-index="otw"', $html );
		$this->assertStringContainsString( 'data-index="pts"', $html );
	}

	public function test_stats_box_shows_team_label_for_default_club() {
		update_option( 'wpcm_default_club', (string) $this->club_a );
		$team = $this->make_term( 'Box Reserves', 'wpcm_team' );
		update_option( 'taxonomy_term_' . $team, array( 'wpcm_team_label' => 'Alpha Reserves' ) );
		$table = $this->make_table( array( $this->club_a ) );
		wp_set_object_terms( $table, $team, 'wpcm_team' );

		$html = $this->output( 'WPCM_Meta_Box_Table_Stats', $table );

		$this->assertStringContainsString( 'Alpha Reserves', $html );
	}

	public function test_stats_box_save_stores_clubs_and_integer_stats() {
		$table = $this->make_table( array() );
		$this->post( array(
			'wpcm_table_clubs' => array( (string) $this->club_a, (string) $this->club_b ),
			'wpcm_table_stats' => array(
				$this->club_a => array(
					'pts' => '-2',
					'w'   => '1abc',
				),
			),
		) );

		WPCM_Meta_Box_Table_Stats::save( $table, get_post( $table ) );

		$this->assertSame( array( $this->club_a, $this->club_b ), maybe_unserialize( get_post_meta( $table, '_wpcm_table_clubs', true ) ) );
		$this->assertSame( array( $this->club_a => array( 'pts' => -2, 'w' => 1 ) ), maybe_unserialize( get_post_meta( $table, '_wpcm_table_stats', true ) ) );
	}

	public function test_stats_box_save_without_clubs_stores_empty_arrays() {
		$table = $this->make_table( array( $this->club_a ) );
		$this->post( array() );

		WPCM_Meta_Box_Table_Stats::save( $table, get_post( $table ) );

		$this->assertSame( array(), maybe_unserialize( get_post_meta( $table, '_wpcm_table_clubs', true ) ) );
	}

	// -------------------------------------------------------------------
	// Table Details
	// -------------------------------------------------------------------

	public function test_details_box_preselects_terms() {
		$table = $this->make_table( array() );

		$html = $this->output( 'WPCM_Meta_Box_Table_Details', $table );

		$this->assertMatchesRegularExpression( '/value="' . $this->comp_id . '"\s+selected/', $html, $html );
		$this->assertMatchesRegularExpression( '/value="' . $this->season_id . '"\s+selected/', $html );
	}

	public function test_details_box_team_dropdown_only_with_default_club_and_teams() {
		$table = $this->make_table( array() );
		$this->assertStringNotContainsString( 'wpcm_table_team', $this->output( 'WPCM_Meta_Box_Table_Details', $table ) );

		// Teams alone are not enough: get_default_club() returns false, not null, when unset.
		$this->make_term( 'Details Team', 'wpcm_team' );
		$this->assertStringNotContainsString( 'wpcm_table_team', $this->output( 'WPCM_Meta_Box_Table_Details', $table ) );

		update_option( 'wpcm_default_club', (string) $this->club_a );
		$this->assertStringContainsString( 'wpcm_table_team', $this->output( 'WPCM_Meta_Box_Table_Details', $table ) );
	}

	public function test_details_box_save_sets_terms() {
		$table  = wp_insert_post( array(
			'post_type'   => 'wpcm_table',
			'post_title'  => 'Details',
			'post_status' => 'publish',
		) );
		$team   = $this->make_term( 'Saved Team', 'wpcm_team' );
		$this->post( array(
			'wpcm_table_comp'   => (string) $this->comp_id,
			'wpcm_table_season' => (string) $this->season_id,
			'wpcm_table_team'   => (string) $team,
		) );

		WPCM_Meta_Box_Table_Details::save( $table, get_post( $table ) );

		$this->assertSame( array( $this->comp_id ), wp_get_object_terms( $table, 'wpcm_comp', array( 'fields' => 'ids' ) ) );
		$this->assertSame( array( $this->season_id ), wp_get_object_terms( $table, 'wpcm_season', array( 'fields' => 'ids' ) ) );
		$this->assertSame( array( $team ), wp_get_object_terms( $table, 'wpcm_team', array( 'fields' => 'ids' ) ) );
	}

	// -------------------------------------------------------------------
	// Table Notes
	// -------------------------------------------------------------------

	public function test_notes_box_renders_textarea_with_saved_notes() {
		$table = $this->make_table( array() );
		update_post_meta( $table, '_wpcm_table_notes', 'Deducted 3 points' );

		$html = $this->output( 'WPCM_Meta_Box_Table_Notes', $table );

		$this->assertStringContainsString( '_wpcm_table_notes', $html );
		$this->assertStringContainsString( 'Deducted 3 points', $html );
	}

	/**
	 * Notes are edited in a textarea; sanitize_text_field() collapsed every
	 * line break the admin typed.
	 */
	public function test_notes_save_keeps_line_breaks_and_strips_tags() {
		$table = $this->make_table( array() );
		$this->post( array( '_wpcm_table_notes' => "Club A: -3 points\nClub B: expelled <script>x</script>" ) );

		WPCM_Meta_Box_Table_Notes::save( $table, get_post( $table ) );

		$this->assertSame( "Club A: -3 points\nClub B: expelled", get_post_meta( $table, '_wpcm_table_notes', true ) );
	}

	// -------------------------------------------------------------------
	// Club screen: Add to League Table
	// -------------------------------------------------------------------

	public function test_club_table_box_lists_tables() {
		$table = $this->make_table( array(), array(), array( 'post_title' => 'Premier Table' ) );

		$html = $this->output( 'WPCM_Meta_Box_Club_Table', $this->club_a );

		$this->assertStringContainsString( 'name="add_to_table"', $html );
		$this->assertStringContainsString( 'value="' . $table . '"', $html );
		$this->assertStringContainsString( 'Premier Table', $html );
	}

	public function test_club_table_save_adds_club_once() {
		$table = $this->make_table( array( $this->club_b ) );
		$this->post( array( 'add_to_table' => (string) $table ) );

		WPCM_Meta_Box_Club_Table::save( $this->club_a, get_post( $this->club_a ) );
		WPCM_Meta_Box_Club_Table::save( $this->club_a, get_post( $this->club_a ) );

		$this->assertSame( array( $this->club_b, $this->club_a ), maybe_unserialize( get_post_meta( $table, '_wpcm_table_clubs', true ) ) );
	}

	/**
	 * A table that never had clubs has no meta: (array) '' is array( '' ),
	 * so the club list became array( '', 123 ) and the club count was off by one.
	 */
	public function test_club_table_save_on_table_without_clubs_meta() {
		$table = wp_insert_post( array(
			'post_type'   => 'wpcm_table',
			'post_title'  => 'No meta',
			'post_status' => 'publish',
		) );
		$this->post( array( 'add_to_table' => (string) $table ) );

		WPCM_Meta_Box_Club_Table::save( $this->club_a, get_post( $this->club_a ) );

		$this->assertSame( array( $this->club_a ), maybe_unserialize( get_post_meta( $table, '_wpcm_table_clubs', true ) ) );
	}

	public function test_club_table_save_with_none_selected_changes_nothing() {
		$table = $this->make_table( array( $this->club_b ) );
		$this->post( array( 'add_to_table' => '' ) );

		WPCM_Meta_Box_Club_Table::save( $this->club_a, get_post( $this->club_a ) );

		$this->assertSame( array( $this->club_b ), maybe_unserialize( get_post_meta( $table, '_wpcm_table_clubs', true ) ) );
	}

	/**
	 * Saving a club wrote _wpcm_table_clubs on whatever post ID was posted,
	 * without checking it is a league table the user may edit.
	 */
	public function test_club_table_save_requires_a_table_the_user_can_edit() {
		$page = wp_insert_post( array(
			'post_type'   => 'page',
			'post_title'  => 'Not a table',
			'post_status' => 'publish',
		) );
		$this->post( array( 'add_to_table' => (string) $page ) );
		WPCM_Meta_Box_Club_Table::save( $this->club_a, get_post( $this->club_a ) );
		$this->assertSame( '', get_post_meta( $page, '_wpcm_table_clubs', true ), 'Only league tables can be written to.' );

		$table  = $this->make_table( array() );
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		get_user_by( 'id', $editor )->add_cap( 'edit_wpcm_clubs' );
		get_user_by( 'id', $editor )->add_cap( 'edit_others_wpcm_clubs' );
		get_user_by( 'id', $editor )->add_cap( 'edit_published_wpcm_clubs' );
		wp_set_current_user( $editor );
		$this->post( array( 'add_to_table' => (string) $table ) );

		WPCM_Meta_Box_Club_Table::save( $this->club_a, get_post( $this->club_a ) );

		$this->assertSame( array(), maybe_unserialize( get_post_meta( $table, '_wpcm_table_clubs', true ) ), 'A user who cannot edit tables must not change one.' );
	}
}

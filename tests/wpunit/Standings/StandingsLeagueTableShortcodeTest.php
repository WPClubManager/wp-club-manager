<?php
/**
 * [league_table] shortcode: WPCM_Shortcode_League_Table and
 * templates/shortcodes/league-table.php.
 */

require_once __DIR__ . '/StandingsTestCase.php';

class StandingsLeagueTableShortcodeTest extends StandingsTestCase {

	/** @var array Fixtures shared by every test in the class. */
	private static $fixture = array();

	/** @var int[] Clubs keyed by name. */
	private $clubs = array();

	/** @var int */
	private $table;

	/**
	 * Six clubs, final points: Alpha 9, Bravo 6, Charlie 4, Delta 3, Echo 1, Foxtrot 0.
	 * Built in each test (rolled back afterwards). Not wpSetUpBeforeClass():
	 * wp-browser 3 can run one class's wpSetUpBeforeClass() at the start of
	 * another class, leaking these fixtures into unrelated tests.
	 */
	private static function build_fixture() {
		$comp   = static::fixture_term( 'Shortcode League', 'wpcm_comp' );
		$season = static::fixture_term( 'Shortcode Season', 'wpcm_season' );
		$clubs  = array();
		foreach ( array( 'Alpha', 'Bravo', 'Charlie', 'Delta', 'Echo', 'Foxtrot' ) as $name ) {
			$clubs[ $name ] = static::fixture_club( $name, $comp, $season );
		}
		$results = array(
			array( 'Alpha', 'Foxtrot', '3', '0' ),
			array( 'Alpha', 'Echo', '2', '0' ),
			array( 'Alpha', 'Delta', '1', '0' ),
			array( 'Bravo', 'Foxtrot', '2', '0' ),
			array( 'Bravo', 'Echo', '1', '0' ),
			array( 'Charlie', 'Foxtrot', '1', '0' ),
			array( 'Charlie', 'Echo', '1', '1' ),
			array( 'Delta', 'Foxtrot', '4', '0' ),
		);
		foreach ( $results as $result ) {
			static::fixture_match( $clubs[ $result[0] ], $clubs[ $result[1] ], $result[2], $result[3], array(
				'comp'   => $comp,
				'season' => $season,
			) );
		}
		self::$fixture = array(
			'comp'   => $comp,
			'season' => $season,
			'clubs'  => $clubs,
			'table'  => static::fixture_table( array_values( $clubs ), $comp, $season ),
		);
	}

	public function _setUp() {
		parent::_setUp();
		self::build_fixture();
		update_option( 'wpcm_standings_columns_display', 'p,w,d,l,f,a,gd,pts' );

		$this->comp_id   = self::$fixture['comp'];
		$this->season_id = self::$fixture['season'];
		$this->clubs     = self::$fixture['clubs'];
		$this->table     = self::$fixture['table'];
	}

	public function test_renders_all_clubs_in_points_order_with_positions() {
		$rows = $this->parse_rows( $this->render_league_table( array( 'id' => $this->table ) ) );

		$this->assertSame( array( 'Alpha', 'Bravo', 'Charlie', 'Delta', 'Echo', 'Foxtrot' ), wp_list_pluck( $rows, 'name' ) );
		$this->assertSame( array( '1', '2', '3', '4', '5', '6' ), wp_list_pluck( $rows, 'pos' ) );
		$this->assertSame(
			array( 'p' => '3', 'w' => '3', 'd' => '0', 'l' => '0', 'f' => '6', 'a' => '0', 'gd' => '6', 'pts' => '9' ),
			$rows[0]['cells']
		);
		$this->assertSame( '4', $rows[2]['cells']['pts'] );
	}

	public function test_headers_use_sport_labels() {
		$headers = $this->parse_headers( $this->render_league_table( array( 'id' => $this->table ) ) );

		$this->assertSame( array( 'p' => 'P', 'w' => 'W', 'd' => 'D', 'l' => 'L', 'f' => 'F', 'a' => 'A', 'gd' => 'GD', 'pts' => 'Pts' ), $headers );
	}

	public function test_columns_attribute_selects_and_orders_columns() {
		$html = $this->render_league_table( array(
			'id'      => $this->table,
			'columns' => 'pts,p',
		) );

		$this->assertSame( array( 'pts', 'p' ), array_keys( $this->parse_headers( $html ) ) );
		$this->assertSame( array( 'pts' => '9', 'p' => '3' ), $this->parse_rows( $html )[0]['cells'] );
	}

	public function test_empty_columns_attribute_uses_setting() {
		update_option( 'wpcm_standings_columns_display', 'w,pts' );

		$html = $this->render_league_table( array(
			'id'      => $this->table,
			'columns' => '',
		) );

		$this->assertSame( array( 'w', 'pts' ), array_keys( $this->parse_headers( $html ) ) );
	}

	/**
	 * Shortcodes are hand typed, "p, w, pts" is common. Each padded key used
	 * to miss the label and stats arrays (two warnings per cell, blank column).
	 */
	public function test_columns_attribute_with_spaces() {
		$html = $this->render_league_table( array(
			'id'      => $this->table,
			'columns' => 'p, w, pts',
		) );

		$this->assertSame( array( 'p' => 'P', 'w' => 'W', 'pts' => 'Pts' ), $this->parse_headers( $html ) );
		$this->assertSame( '9', $this->parse_rows( $html )[0]['cells']['pts'] );
	}

	/**
	 * Switching sport does not reset the columns setting, so it can name
	 * columns the new sport does not have (e.g. 'd' after switching to hockey).
	 */
	public function test_unknown_columns_are_skipped() {
		$html = $this->render_league_table( array(
			'id'      => $this->table,
			'columns' => 'p,otw,pts,nonsense',
		) );

		$this->assertSame( array( 'p', 'pts' ), array_keys( $this->parse_headers( $html ) ) );
	}

	public function test_manual_adjustments_change_order() {
		update_post_meta( $this->table, '_wpcm_table_stats', array(
			$this->clubs['Foxtrot'] => array( 'pts' => 20 ),
		) );

		$rows = $this->parse_rows( $this->render_league_table( array( 'id' => $this->table ) ) );

		$this->assertSame( 'Foxtrot', $rows[0]['name'] );
		$this->assertSame( '20', $rows[0]['cells']['pts'] );
	}

	public function test_only_selected_published_clubs_are_listed() {
		$outsider = $this->make_club( 'Outsider' );
		$draft    = $this->make_club( 'Draft Club', array( 'post_status' => 'draft' ) );
		$table    = $this->make_table( array( $this->clubs['Alpha'], $draft ) );

		$this->assertSame( array( 'Alpha' ), $this->row_names( $this->render_league_table( array( 'id' => $table ) ) ) );
		$this->assertNotContains( 'Outsider', $this->row_names( $this->render_league_table( array( 'id' => $this->table ) ) ) );
		unset( $outsider );
	}

	/**
	 * Saving a table with every club removed stores an empty array. An empty
	 * post__in is ignored by WP_Query, so every club on the site was listed
	 * (other leagues included). The admin lists the competition and season's
	 * clubs in that case, so the front end must match.
	 */
	public function test_table_saved_without_clubs_lists_competition_clubs_not_every_club() {
		$other_league = $this->make_term( 'Other League', 'wpcm_comp' );
		$stranger     = wp_insert_post( array(
			'post_type'   => 'wpcm_club',
			'post_title'  => 'Stranger',
			'post_status' => 'publish',
		) );
		wp_set_object_terms( $stranger, $other_league, 'wpcm_comp' );

		$table = $this->make_table( array() );
		$names = $this->row_names( $this->render_league_table( array( 'id' => $table ) ) );

		$this->assertNotContains( 'Stranger', $names );
		$this->assertContains( 'Alpha', $names );
	}

	public function test_table_without_clubs_meta_renders_no_rows() {
		$table = wp_insert_post( array(
			'post_type'   => 'wpcm_table',
			'post_title'  => 'Fresh',
			'post_status' => 'publish',
		) );

		$this->assertSame( array(), $this->parse_rows( $this->render_league_table( array( 'id' => $table ) ) ) );
	}

	public function test_ascending_order_setting_reverses_table() {
		update_option( 'wpcm_standings_order', 'ASC' );

		$rows = $this->parse_rows( $this->render_league_table( array( 'id' => $this->table ) ) );

		$this->assertSame( 'Foxtrot', $rows[0]['name'] );
		$this->assertSame( '1', $rows[0]['pos'] );
	}

	public function test_h2h_priority_breaks_points_tie() {
		update_option( 'wpcm_standings_orderby_2', 'h2h' );
		$a = $this->make_club( 'Tie Aardvark' );
		$z = $this->make_club( 'Tie Zulu' );
		// Zulu beat Aardvark, both on 3 points with equal goals; slug order would put Aardvark first.
		$this->make_match( $z, $a, '1', '0' );
		$this->make_match( $a, $this->clubs['Foxtrot'], '1', '0' );
		$table = $this->make_table( array( $a, $z ) );

		$this->assertSame( array( 'Tie Zulu', 'Tie Aardvark' ), $this->row_names( $this->render_league_table( array( 'id' => $table ) ) ) );
	}

	// -------------------------------------------------------------------
	// limit and focus
	// -------------------------------------------------------------------

	public function test_limit_with_focus_top() {
		$html = $this->render_league_table( array(
			'id'    => $this->table,
			'limit' => '3',
			'focus' => 'top',
		) );

		$this->assertSame( array( 'Alpha', 'Bravo', 'Charlie' ), $this->row_names( $html ) );
	}

	public function test_limit_with_focus_bottom_keeps_real_positions() {
		$rows = $this->parse_rows( $this->render_league_table( array(
			'id'    => $this->table,
			'limit' => '2',
			'focus' => 'bottom',
		) ) );

		$this->assertSame( array( 'Echo', 'Foxtrot' ), wp_list_pluck( $rows, 'name' ) );
		$this->assertSame( array( '5', '6' ), wp_list_pluck( $rows, 'pos' ) );
	}

	public function test_limit_centres_on_default_club() {
		update_option( 'wpcm_default_club', (string) $this->clubs['Delta'] );

		$html = $this->render_league_table( array(
			'id'    => $this->table,
			'limit' => '3',
		) );

		$this->assertSame( array( 'Charlie', 'Delta', 'Echo' ), $this->row_names( $html ) );
	}

	public function test_limit_centred_on_last_club_shifts_window_up() {
		update_option( 'wpcm_default_club', (string) $this->clubs['Foxtrot'] );

		$html = $this->render_league_table( array(
			'id'    => $this->table,
			'limit' => '3',
		) );

		$this->assertSame( array( 'Delta', 'Echo', 'Foxtrot' ), $this->row_names( $html ) );
	}

	public function test_limit_larger_than_table_shows_everything() {
		$this->assertCount( 6, $this->parse_rows( $this->render_league_table( array(
			'id'    => $this->table,
			'limit' => '50',
		) ) ) );
	}

	public function test_limit_zero_shows_whole_table() {
		$this->assertCount( 6, $this->parse_rows( $this->render_league_table( array(
			'id'    => $this->table,
			'limit' => '0',
			'focus' => 'top',
		) ) ) );
	}

	// -------------------------------------------------------------------
	// Default club: highlight, abbreviation, team label
	// -------------------------------------------------------------------

	/**
	 * Options come back from the database as strings. The template compared
	 * '123' === 123, so the default club was never highlighted.
	 */
	public function test_default_club_row_is_highlighted() {
		update_option( 'wpcm_default_club', (string) $this->clubs['Charlie'] );

		$rows = $this->parse_rows( $this->render_league_table( array( 'id' => $this->table ) ) );

		$this->assertStringContainsString( 'highlighted', $rows[2]['class'] );
		$this->assertStringNotContainsString( 'highlighted', $rows[0]['class'] );
	}

	public function test_default_club_is_not_linked_but_others_are() {
		update_option( 'wpcm_default_club', (string) $this->clubs['Charlie'] );

		$html = $this->render_league_table( array( 'id' => $this->table ) );

		$this->assertStringContainsString( 'href="' . get_permalink( $this->clubs['Alpha'] ) . '"', $html );
		$this->assertStringNotContainsString( 'href="' . get_permalink( $this->clubs['Charlie'] ) . '"', $html );
	}

	public function test_link_club_zero_removes_links() {
		$html = $this->render_league_table( array(
			'id'        => $this->table,
			'link_club' => '0',
		) );

		$this->assertStringNotContainsString( '<a href', $html );
	}

	public function test_abbreviations() {
		update_post_meta( $this->clubs['Alpha'], '_wpcm_club_abbr', 'alf' );

		$rows = $this->parse_rows( $this->render_league_table( array(
			'id'   => $this->table,
			'abbr' => '1',
		) ) );

		$this->assertSame( 'ALF', $rows[0]['name'] );
		$this->assertSame( 'BRA', $rows[1]['name'], 'Without an abbreviation the first three letters are used.' );
	}

	public function test_default_club_uses_team_label_in_club_mode() {
		update_option( 'wpcm_default_club', (string) $this->clubs['Alpha'] );
		$team = $this->make_term( 'Reserves', 'wpcm_team' );
		update_option( 'taxonomy_term_' . $team, array( 'wpcm_team_label' => 'Alpha Reserves' ) );
		wp_set_object_terms( $this->table, $team, 'wpcm_team' );

		$rows = $this->parse_rows( $this->render_league_table( array( 'id' => $this->table ) ) );

		$this->assertSame( 'Alpha Reserves', $rows[0]['name'] );
	}

	public function test_league_mode_has_no_highlight_and_limit_starts_at_top() {
		update_option( 'wpcm_mode', 'league' );

		$rows = $this->parse_rows( $this->render_league_table( array(
			'id'    => $this->table,
			'limit' => '2',
		) ) );

		$this->assertSame( array( 'Alpha', 'Bravo' ), wp_list_pluck( $rows, 'name' ) );
		$this->assertStringNotContainsString( 'highlighted', implode( ' ', wp_list_pluck( $rows, 'class' ) ) );
	}

	// -------------------------------------------------------------------
	// Other attributes
	// -------------------------------------------------------------------

	public function test_title_shown_except_in_widget() {
		$this->assertStringContainsString( '<h3>My Table</h3>', $this->render_league_table( array(
			'id'    => $this->table,
			'title' => 'My Table',
		) ) );
		$this->assertStringNotContainsString( 'My Table', $this->render_league_table( array(
			'id'    => $this->table,
			'title' => 'My Table',
			'type'  => 'widget',
		) ) );
	}

	public function test_link_page_and_text() {
		$page = wp_insert_post( array(
			'post_type'   => 'page',
			'post_title'  => 'Full Table',
			'post_status' => 'publish',
		) );

		$html = $this->render_league_table( array(
			'id'       => $this->table,
			'linkpage' => (string) $page,
			'linktext' => 'See all',
		) );

		$this->assertStringContainsString( 'href="' . get_page_link( $page ) . '" class="wpcm-view-link"', $html );
		$this->assertStringContainsString( 'See all', $html );
		$this->assertStringNotContainsString( 'wpcm-view-link', $this->render_league_table( array(
			'id'       => $this->table,
			'linkpage' => '',
		) ) );
	}

	public function test_club_names_are_escaped() {
		wp_update_post( array(
			'ID'         => $this->clubs['Alpha'],
			'post_title' => 'Alpha <img src=x onerror=alert(1)>',
		) );

		$html = $this->render_league_table( array( 'id' => $this->table ) );

		$this->assertStringNotContainsString( '<img src=x', $html );
	}

	/**
	 * A club added from the club screen ("Add to League Table") has no manual
	 * row, so the shortcode used its raw auto stats: win percentage stayed 0.
	 */
	public function test_win_percentage_for_club_without_manual_row() {
		$this->set_sport( 'basketball' );
		update_option( 'wpcm_standings_columns_display', 'p,w,l,pct,pts' );

		$rows = $this->parse_rows( $this->render_league_table( array( 'id' => $this->table ) ) );

		$this->assertSame( 'Alpha', $rows[0]['name'] );
		$this->assertSame( '1', $rows[0]['cells']['pct'] );
		$this->assertSame( '0.5', $rows[2]['cells']['pct'], 'Charlie: one win, one draw.' );
	}

	public function test_afl_percentage_for_club_without_manual_row() {
		$this->set_sport( 'footy' );
		update_option( 'wpcm_standings_columns_display', 'f,a,gd' );
		$table = $this->make_table( array( $this->clubs['Charlie'] ) );

		$rows = $this->parse_rows( $this->render_league_table( array( 'id' => $table ) ) );

		$this->assertSame( '200', $rows[0]['cells']['gd'], 'Charlie: 2 for, 1 against, 200%.' );
	}

	// -------------------------------------------------------------------
	// Cache
	// -------------------------------------------------------------------

	public function test_output_is_cached_until_transients_are_cleared() {
		update_option( 'wpcm_disable_cache', 'no' );
		$atts = array( 'id' => (string) $this->table );

		$first = $this->render_league_table( $atts );

		// Second render with no intervening invalidating save — must come from the transient.
		$this->assertSame( $first, $this->render_league_table( $atts ), 'Second render comes from the transient.' );

		// Adding a match bumps the version automatically; output should update.
		$this->make_match( $this->clubs['Foxtrot'], $this->clubs['Alpha'], '9', '0' );

		$this->assertNotSame( $first, $this->render_league_table( $atts ) );
	}

	/**
	 * The transient name was built from attribute values only, so
	 * thumb="0" and link_club="0" on the same table shared one cache entry.
	 */
	public function test_cache_key_includes_attribute_names() {
		update_option( 'wpcm_disable_cache', 'no' );

		$no_thumb = $this->render_league_table( array(
			'id'    => (string) $this->table,
			'thumb' => '0',
		) );
		$no_links = $this->render_league_table( array(
			'id'        => (string) $this->table,
			'link_club' => '0',
		) );

		$this->assertStringContainsString( '<a href', $no_thumb );
		$this->assertStringNotContainsString( '<a href', $no_links );
	}

	public function test_widget_type_is_never_cached() {
		update_option( 'wpcm_disable_cache', 'no' );
		$atts = array(
			'id'   => (string) $this->table,
			'type' => 'widget',
		);

		$first = $this->render_league_table( $atts );
		$this->make_match( $this->clubs['Foxtrot'], $this->clubs['Alpha'], '9', '0' );

		$this->assertNotSame( $first, $this->render_league_table( $atts ) );
	}

	public function test_registered_shortcode_wraps_output() {
		$html = do_shortcode( '[league_table id="' . $this->table . '"]' );

		$this->assertStringContainsString( 'wpcm-standings-shortcode', $html );
		$this->assertStringContainsString( 'Alpha', $html );
	}

	public function test_single_table_template_renders_title_and_table() {
		$this->go_to( get_permalink( $this->table ) );
		$GLOBALS['post'] = get_post( $this->table );
		setup_postdata( $GLOBALS['post'] );

		ob_start();
		wpclubmanager_get_template_part( 'content', 'single-table' );
		$html = ob_get_clean();

		$this->assertStringContainsString( '<h1 class="entry-title">Test Table</h1>', $html );
		$this->assertStringContainsString( 'wpcm-table-details', $html );
		$this->assertSame( 'Alpha', $this->parse_rows( $html )[0]['name'] );
		wp_reset_postdata();
	}

	public function test_table_without_clubs_meta_but_with_terms_renders_no_rows() {
		// Matches the admin screen, which lists no clubs until the table is saved.
		$table = wp_insert_post( array(
			'post_type'   => 'wpcm_table',
			'post_title'  => 'Terms only',
			'post_status' => 'publish',
		) );
		wp_set_object_terms( $table, $this->comp_id, 'wpcm_comp' );

		$this->assertSame( array(), $this->parse_rows( $this->render_league_table( array( 'id' => $table ) ) ) );
	}

	// -------------------------------------------------------------------
	// Notes display
	// -------------------------------------------------------------------

	/** Notes stored in post meta appear below the table. */
	public function test_notes_are_shown_when_non_empty() {
		update_post_meta( $this->table, '_wpcm_table_notes', 'Points deduction applied to Foxtrot.' );

		$html = $this->render_league_table( array( 'id' => $this->table ) );

		$this->assertStringContainsString( 'wpcm-league-table-notes', $html );
		$this->assertStringContainsString( 'Points deduction applied to Foxtrot.', $html );
	}

	/** No notes block is rendered when the meta value is empty. */
	public function test_empty_notes_not_rendered() {
		update_post_meta( $this->table, '_wpcm_table_notes', '' );

		$html = $this->render_league_table( array( 'id' => $this->table ) );

		$this->assertStringNotContainsString( 'wpcm-league-table-notes', $html );
	}

	/** show_notes=0 suppresses the block even when notes are present. */
	public function test_show_notes_zero_suppresses_notes() {
		update_post_meta( $this->table, '_wpcm_table_notes', 'Some notes.' );

		$html = $this->render_league_table( array(
			'id'         => $this->table,
			'show_notes' => '0',
		) );

		$this->assertStringNotContainsString( 'wpcm-league-table-notes', $html );
		$this->assertStringNotContainsString( 'Some notes.', $html );
	}

	/** Line breaks in notes are converted to <p>/<br> by wpautop(). */
	public function test_line_breaks_preserved_in_notes() {
		update_post_meta( $this->table, '_wpcm_table_notes', "Line one.\n\nLine two." );

		$html = $this->render_league_table( array( 'id' => $this->table ) );

		$this->assertStringContainsString( 'Line one.', $html );
		$this->assertStringContainsString( 'Line two.', $html );
		// wpautop wraps in <p> tags — verify paragraph structure.
		$this->assertMatchesRegularExpression( '/<p[^>]*>Line one\.<\/p>/', $html );
	}

	/** Dangerous HTML in notes is stripped; plain text and allowed tags survive. */
	public function test_script_tags_stripped_from_notes() {
		update_post_meta( $this->table, '_wpcm_table_notes', 'Safe text <script>alert(1)</script> end.' );

		$html = $this->render_league_table( array( 'id' => $this->table ) );

		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringContainsString( 'Safe text', $html );
		$this->assertStringContainsString( 'end.', $html );
	}
}

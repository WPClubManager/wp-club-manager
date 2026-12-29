<?php
/**
 * The one-off update that gives older cricket matches their runs (#222).
 *
 * Up to 2.4.2, the match importer and quick edit stored a cricket score only as goals, and the edit
 * screen then saved 0-0 runs beside it. Matches here are stored the way those save paths did it.
 */

require_once __DIR__ . '/AdminTestHelpers.php';

class CricketRunsUpdateTest extends WPCMTestCase {

	use AdminTestHelpersTrait;

	const DONE    = 'wpcm_cricket_runs_updated';
	const LAST_ID = 'wpcm_cricket_runs_last_id';
	const TABLES  = 'wpcm_cricket_runs_tables';
	const LOCK    = 'wpcm_cricket_runs.lock';

	/** @var int */
	private $home;

	/** @var int */
	private $away;

	public function _setUp() {
		parent::_setUp();
		$this->admin_set_up();
		$this->load_admin_functions();
		update_option( 'wpcm_sport', 'cricket' );
		update_option( 'wpcm_mode', 'club' );
		update_option( 'wpcm_hide_scores', 'no' );
		update_option( 'wpcm_match_goals_delimiter', '-' );
		delete_option( self::DONE );
		delete_option( self::LAST_ID );
		delete_option( self::TABLES );
		delete_option( self::LOCK );

		$this->home = self::factory()->post->create( array( 'post_type' => 'wpcm_club' ) );
		$this->away = self::factory()->post->create( array( 'post_type' => 'wpcm_club' ) );
		update_option( 'wpcm_default_club', $this->home );
	}

	public function _tearDown() {
		$this->admin_tear_down();
		parent::_tearDown();
	}

	private function installer() {
		return new WPCM_Install();
	}

	/** A played match whose score is only stored as goals, as 2.4.2's quick edit left it. */
	private function quick_edit_match( $home = '200', $away = '150', $status = 'publish' ) {
		$id = self::factory()->post->create(
			array(
				'post_type'   => 'wpcm_match',
				'post_status' => $status,
			)
		);
		$goals = array(
			'total' => array(
				'home' => $home,
				'away' => $away,
			),
		);
		update_post_meta( $id, 'wpcm_home_club', $this->home );
		update_post_meta( $id, 'wpcm_away_club', $this->away );
		update_post_meta( $id, 'wpcm_goals', maybe_serialize( $goals ) );
		update_post_meta( $id, 'wpcm_home_goals', $home );
		update_post_meta( $id, 'wpcm_away_goals', $away );
		update_post_meta( $id, 'wpcm_played', '1' );

		return $id;
	}

	/** The same match from 2.4.2's importer. */
	private function imported_match( $home = '200', $away = '150' ) {
		$id = $this->quick_edit_match( $home, $away );
		update_post_meta( $id, '_wpcm_import', 1 );

		return $id;
	}

	/** Store a pair of values the way the edit screen does. */
	private function set_pair( $id, $key, $home, $away ) {
		update_post_meta( $id, $key, maybe_serialize( compact( 'home', 'away' ) ) );
	}

	/** Save the match on 2.4.2's edit screen, which filled missing values in with 0. */
	private function save_on_edit_screen( $id, $runs = array( '0', '0' ), $extras = array( '0', '0' ) ) {
		$this->set_pair( $id, '_wpcm_match_runs', $runs[0], $runs[1] );
		$this->set_pair( $id, '_wpcm_match_extras', $extras[0], $extras[1] );
		$this->set_pair( $id, '_wpcm_match_wickets', '0', '0' );
		$this->set_pair( $id, '_wpcm_match_overs', '0', '0' );
	}

	private function assert_runs( $home, $away, $id ) {
		// Themes unserialize the value again, so it must be stored as a serialized string.
		$this->assertSame( serialize( compact( 'home', 'away' ) ), get_post_meta( $id, '_wpcm_match_runs', true ) );
	}

	/** Run the update and check that it left every meta value of the match alone. */
	private function assert_unchanged( $id ) {
		$before = get_post_meta( $id );
		$this->installer()->update_cricket_runs();
		$this->assertSame( $before, get_post_meta( $id ) );
		$this->assertSame( 'yes', get_option( self::DONE ) );
	}

	// ---------------------------------------------------------------------
	// Matches that are updated
	// ---------------------------------------------------------------------

	public function test_imported_match_without_runs_gets_them_from_the_goals() {
		$id = $this->imported_match();
		$this->assertSame( 'draw', wpcm_get_match_outcome( $id ) );

		$this->installer()->update_cricket_runs();

		$this->assert_runs( '200', '150', $id );
		$this->assertSame( 'win', wpcm_get_match_outcome( $id ) );
		$result = wpcm_get_match_result( $id );
		$this->assertSame( array( '200', '150' ), array( (string) $result[1], (string) $result[2] ) );
		$stats = get_wpcm_club_auto_stats( $this->home );
		$this->assertSame( array( 1, 200, 150 ), array( $stats['w'], $stats['f'], $stats['a'] ) );
	}

	public function test_match_saved_with_zero_runs_on_the_edit_screen_is_updated() {
		$id = $this->imported_match();
		$this->save_on_edit_screen( $id );

		$this->installer()->update_cricket_runs();

		$this->assert_runs( '200', '150', $id );
	}

	public function test_match_with_blank_runs_is_updated() {
		$id = $this->imported_match();
		$this->set_pair( $id, '_wpcm_match_runs', '', '' );

		$this->installer()->update_cricket_runs();

		$this->assert_runs( '200', '150', $id );
	}

	public function test_quick_edit_match_without_the_import_flag_is_updated() {
		$id = $this->quick_edit_match( '0', '87' );

		$this->installer()->update_cricket_runs();

		$this->assert_runs( '0', '87', $id );
	}

	/** 2.4.2's quick edit didn't trim the score. */
	public function test_goals_with_spaces_are_used() {
		$id = $this->quick_edit_match( '200 ', ' 150' );

		$this->installer()->update_cricket_runs();

		$this->assert_runs( '200', '150', $id );
	}

	public function test_extras_are_not_counted_twice() {
		$id = $this->imported_match();
		$this->save_on_edit_screen( $id, array( '0', '0' ), array( '10', '5' ) );

		$this->installer()->update_cricket_runs();

		$this->assert_runs( '190', '145', $id );
		$this->assertSame( array( 'home' => 200.0, 'away' => 150.0 ), wpcm_get_cricket_score( $id ) );
	}

	public function test_only_the_runs_change() {
		$id = $this->imported_match();
		$this->save_on_edit_screen( $id, array( '0', '0' ), array( '10', '5' ) );
		update_post_meta( $id, '_wpcm_cricket_outcome', array( 'won_by', '50', 'runs' ) );
		$before = get_post_meta( $id );

		$this->installer()->update_cricket_runs();

		$after = get_post_meta( $id );
		$this->assertSame( array( '1' ), $after['_wpcm_runs_filled_in'] );
		unset( $before['_wpcm_match_runs'], $after['_wpcm_match_runs'], $after['_wpcm_runs_filled_in'] );
		$this->assertSame( $before, $after );
	}

	/** A match that is restored or published later must not be missed. */
	public function test_every_post_status_is_updated() {
		$ids = array();
		foreach ( array( 'draft', 'future', 'private', 'pending', 'trash' ) as $status ) {
			$ids[ $status ] = $this->quick_edit_match( '200', '150', $status );
		}

		$this->installer()->update_cricket_runs();

		foreach ( $ids as $id ) {
			$this->assert_runs( '200', '150', $id );
		}
	}

	// ---------------------------------------------------------------------
	// Matches that are left alone
	// ---------------------------------------------------------------------

	public function test_real_runs_are_kept() {
		$id = $this->imported_match();
		$this->save_on_edit_screen( $id, array( '210', '150' ) );
		$this->assert_unchanged( $id );
	}

	public function test_runs_on_one_side_are_kept() {
		$id = $this->imported_match();
		$this->save_on_edit_screen( $id, array( '0', '99' ) );
		$this->assert_unchanged( $id );
	}

	/** The edit screen accepts text, and "200/5" counts as 200 runs. */
	public function test_runs_typed_with_wickets_are_kept() {
		$id = $this->imported_match();
		$this->save_on_edit_screen( $id, array( '200/5', '150/8' ) );
		$this->assert_unchanged( $id );
	}

	/** Text isn't blank or 0, so someone entered it on purpose. */
	public function test_runs_typed_as_text_are_kept() {
		$id = $this->imported_match();
		$this->save_on_edit_screen( $id, array( '0', 'DNB' ) );
		$this->assert_unchanged( $id );
	}

	public function test_unplayed_match_is_unchanged() {
		$id = $this->quick_edit_match();
		update_post_meta( $id, 'wpcm_played', '' );
		$this->assert_unchanged( $id );
	}

	/** League tables only compare the runs, so with its runs this would count as a win. */
	public function test_match_recorded_as_a_draw_is_unchanged() {
		$id = $this->imported_match();
		$this->save_on_edit_screen( $id );
		update_post_meta( $id, '_wpcm_cricket_outcome', array( 'drawn', '', '' ) );
		$this->assert_unchanged( $id );
		$stats = get_wpcm_club_auto_stats( $this->home );
		$this->assertSame( array( 0, 1 ), array( $stats['w'], $stats['d'] ) );
	}

	public function test_real_nil_nil_is_unchanged() {
		$id = $this->imported_match( '0', '0' );
		$this->save_on_edit_screen( $id );
		$this->assert_unchanged( $id );
	}

	public function test_match_without_goals_is_unchanged() {
		$id = $this->quick_edit_match();
		foreach ( array( 'wpcm_goals', 'wpcm_home_goals', 'wpcm_away_goals' ) as $key ) {
			delete_post_meta( $id, $key );
		}
		$this->assert_unchanged( $id );
	}

	/** 2.4.2's importer compared scores as text, so it accepted these. */
	public function test_goals_that_are_not_numbers_are_unchanged() {
		foreach ( array( array( '200/5', '150/8' ), array( '200', '' ), array( '', '150' ), array( '200', 'abc' ) ) as $goals ) {
			delete_option( self::DONE );
			$this->assert_unchanged( $this->imported_match( $goals[0], $goals[1] ) );
		}
	}

	public function test_extras_higher_than_the_goals_are_unchanged() {
		$id = $this->imported_match( '200', '4' );
		$this->save_on_edit_screen( $id, array( '0', '0' ), array( '10', '5' ) );
		$this->assert_unchanged( $id );
	}

	// ---------------------------------------------------------------------
	// League tables that were corrected by hand
	// ---------------------------------------------------------------------

	private function make_term( $taxonomy, $parent = 0 ) {
		$term = wp_insert_term( $taxonomy . wp_generate_password( 6, false ), $taxonomy, array( 'parent' => $parent ) );

		return (int) $term['term_id'];
	}

	private function set_terms( $id, $comp, $season ) {
		wp_set_object_terms( $id, $comp, 'wpcm_comp' );
		wp_set_object_terms( $id, $season, 'wpcm_season' );
	}

	/** A league table stored the way its edit screen does it, with the differences from the automatic totals. */
	private function make_table( $comp, $season, $manual, $title = 'Table' ) {
		$id = self::factory()->post->create(
			array(
				'post_type'  => 'wpcm_table',
				'post_title' => $title,
			)
		);
		$this->set_terms( $id, $comp, $season );
		update_post_meta( $id, '_wpcm_table_clubs', maybe_serialize( array( $this->home, $this->away ) ) );
		update_post_meta( $id, '_wpcm_table_stats', maybe_serialize( $manual ) );

		return $id;
	}

	/** The differences stored when 1 win, 0 draws, 3 points and 200 runs are typed over a 0-0 draw. */
	private function correction( $club ) {
		$none = array_fill_keys( array( 'p', 'w', 'd', 'l', 'f', 'a', 'pts' ), 0 );

		return array(
			$this->home => $none,
			$this->away => $none,
			$club       => array_merge( $none, array( 'w' => 1, 'd' => -1, 'f' => 200, 'pts' => 2 ) ),
		);
	}

	public function test_corrected_tables_of_a_changed_match_are_listed_and_kept_as_they_are() {
		$comp   = $this->make_term( 'wpcm_comp' );
		$season = $this->make_term( 'wpcm_season' );
		$this->set_terms( $this->imported_match(), $comp, $season );
		$home   = $this->make_table( $comp, $season, $this->correction( $this->home ) );
		$away   = $this->make_table( $comp, $season, $this->correction( $this->away ) );
		$before = get_post_meta( $home );

		$this->installer()->update_cricket_runs();

		$this->assertSame( array( $home, $away ), get_option( self::TABLES ) );
		$this->assertSame( $before, get_post_meta( $home ) );
	}

	public function test_tables_the_changed_match_does_not_affect_are_not_listed() {
		$comp   = $this->make_term( 'wpcm_comp' );
		$season = $this->make_term( 'wpcm_season' );
		$this->set_terms( $this->imported_match(), $comp, $season );
		$other_club = self::factory()->post->create( array( 'post_type' => 'wpcm_club' ) );

		$this->make_table( $comp, $season, array() );
		$this->make_table( $comp, $season, array_fill_keys( array( $this->home, $this->away ), array( 'w' => 0, 'pts' => 0 ) ) );
		$this->make_table( $comp, $season, $this->correction( $other_club ) );
		$this->make_table( $this->make_term( 'wpcm_comp' ), $season, $this->correction( $this->home ) );
		$this->make_table( $comp, $this->make_term( 'wpcm_season' ), $this->correction( $this->home ) );

		$this->installer()->update_cricket_runs();

		$this->assertSame( 'yes', get_option( self::DONE ) );
		$this->assertFalse( get_option( self::TABLES ) );
	}

	public function test_tables_are_not_listed_for_matches_that_do_not_change_them() {
		$comp   = $this->make_term( 'wpcm_comp' );
		$season = $this->make_term( 'wpcm_season' );
		$this->make_table( $comp, $season, $this->correction( $this->home ) );

		$real_runs = $this->imported_match();
		$this->save_on_edit_screen( $real_runs, array( '210', '150' ) );
		$only_extras = $this->imported_match( '10', '5' );
		$this->save_on_edit_screen( $only_extras, array( '0', '0' ), array( '10', '5' ) );
		$friendly = $this->imported_match();
		update_post_meta( $friendly, 'wpcm_friendly', 'yes' );
		foreach ( array( $real_runs, $only_extras, $friendly ) as $id ) {
			$this->set_terms( $id, $comp, $season );
		}

		$this->installer()->update_cricket_runs();

		$this->assert_runs( '200', '150', $friendly );
		$this->assertFalse( get_option( self::TABLES ) );
	}

	/** A league table counts the matches of its competition's children too. */
	public function test_corrected_table_of_a_parent_competition_is_listed() {
		$parent = $this->make_term( 'wpcm_comp' );
		$season = $this->make_term( 'wpcm_season' );
		$this->set_terms( $this->imported_match(), $this->make_term( 'wpcm_comp', $parent ), $season );
		$table = $this->make_table( $parent, $season, $this->correction( $this->home ) );

		$this->installer()->update_cricket_runs();

		$this->assertSame( array( $table ), get_option( self::TABLES ) );
	}

	public function test_listed_tables_are_kept_across_batches() {
		$season = $this->make_term( 'wpcm_season' );
		$tables = array();
		for ( $i = 0; $i < 2; $i++ ) {
			$comp = $this->make_term( 'wpcm_comp' );
			$this->set_terms( $this->imported_match(), $comp, $season );
			$tables[] = $this->make_table( $comp, $season, $this->correction( $this->home ) );
		}

		$this->installer()->update_cricket_runs( 1 );
		$this->assertSame( array( $tables[0] ), get_option( self::TABLES ) );

		$this->installer()->update_cricket_runs( 1 );
		$this->installer()->update_cricket_runs( 1 );
		$this->assertSame( 'yes', get_option( self::DONE ) );
		$this->assertSame( $tables, get_option( self::TABLES ) );
	}

	/** It counts the match again if it is restored. */
	public function test_corrected_table_in_the_trash_is_listed() {
		$comp   = $this->make_term( 'wpcm_comp' );
		$season = $this->make_term( 'wpcm_season' );
		$this->set_terms( $this->imported_match(), $comp, $season );
		$table = $this->make_table( $comp, $season, $this->correction( $this->home ) );
		wp_trash_post( $table );

		$this->installer()->update_cricket_runs();

		$this->assertSame( array( $table ), get_option( self::TABLES ) );
	}

	/** A failed term query looks the same as the match not being in the table's competition. */
	public function test_failed_term_query_is_tried_again() {
		$comp   = $this->make_term( 'wpcm_comp' );
		$season = $this->make_term( 'wpcm_season' );
		$id     = $this->imported_match();
		$this->set_terms( $id, $comp, $season );
		$table = $this->make_table( $comp, $season, $this->correction( $this->home ) );

		foreach ( array( $table, $id ) as $object_id ) {
			clean_object_term_cache( $table, 'wpcm_table' );
			clean_object_term_cache( $id, 'wpcm_match' );
			$this->update_with_broken_query( 'object_id IN (' . $object_id . ')', 1 );
			$this->assertFalse( get_option( self::DONE ) );
			$this->assertFalse( get_option( self::TABLES ) );
			$this->assertSame( '', get_post_meta( $id, '_wpcm_match_runs', true ) );
		}

		$this->installer()->update_cricket_runs();
		$this->assert_runs( '200', '150', $id );
		$this->assertSame( array( $table ), get_option( self::TABLES ) );
	}

	/** Once the runs are saved the match is never looked at again, so its tables must be known first. */
	public function test_failed_table_query_is_tried_again() {
		$comp   = $this->make_term( 'wpcm_comp' );
		$season = $this->make_term( 'wpcm_season' );
		$id     = $this->imported_match();
		$this->set_terms( $id, $comp, $season );
		$table = $this->make_table( $comp, $season, $this->correction( $this->home ) );

		$this->update_with_broken_query( "'_wpcm_table_stats'", 1 );
		$this->assertFalse( get_option( self::DONE ) );
		$this->assertSame( '', get_post_meta( $id, '_wpcm_match_runs', true ) );

		$this->installer()->update_cricket_runs();
		$this->assertSame( array( $table ), get_option( self::TABLES ) );
	}

	/** Everything the notices class prints on an admin page for the current user. */
	private function render_notices() {
		require_once WPCM()->plugin_path() . '/includes/admin/class-wpcm-admin-notices.php';
		require_once ABSPATH . 'wp-admin/includes/template.php';
		$this->remove_instance_hooks( 'WPCM_Admin_Notices' );
		update_option( 'wpclubmanager_admin_notices', array() );
		set_current_screen( 'dashboard' );
		remove_all_actions( 'admin_notices' );
		( new WPCM_Admin_Notices() )->add_notices();

		ob_start();
		do_action( 'admin_notices' );
		return ob_get_clean();
	}

	public function test_notice_links_to_the_listed_tables_until_it_is_hidden() {
		$comp   = $this->make_term( 'wpcm_comp' );
		$season = $this->make_term( 'wpcm_season' );
		$table  = $this->make_table( $comp, $season, $this->correction( $this->home ), 'Premier <Division>' );
		$gone   = $this->make_table( $comp, $season, $this->correction( $this->home ), 'Old Table' );
		wp_trash_post( $gone );
		$this->login_as( 'administrator' );
		$this->assertSame( '', $this->render_notices() );

		update_option( self::TABLES, array( $table, $gone ) );
		$this->assertSame( '', $this->render_notices(), 'The automatic totals still change until the update has finished.' );

		update_option( self::DONE, 'yes' );
		$html = $this->render_notices();
		$this->assertStringContainsString( 'post.php?post=' . $table . '&#038;action=edit', $html );
		$this->assertStringNotContainsString( '<Division>', $html );
		$this->assertStringNotContainsString( 'Old Table', $html );
		$this->assertStringContainsString( 'wpcm-hide-notice=cricket_tables', $html );

		$this->login_as( 'subscriber' );
		$this->assertSame( '', $this->render_notices(), 'Only users who can edit the tables see it.' );

		$this->login_as( 'administrator' );
		$this->set_get(
			array(
				'wpcm-hide-notice'   => 'cricket_tables',
				'wpcm-tables'        => (string) $table,
				'_wpcm_notice_nonce' => wp_create_nonce( 'wpclubmanager_hide_notices_nonce' ),
			)
		);
		( new WPCM_Admin_Notices() )->hide_notices();
		$this->assertSame( '', $this->render_notices() );

		// Restoring it returns to the same URL, so the notice is hidden again.
		wp_untrash_post( $gone );
		( new WPCM_Admin_Notices() )->hide_notices();
		$html = $this->render_notices();
		$this->assertStringContainsString( 'Old Table', $html, 'A table restored later still has to be checked.' );
		$this->assertStringNotContainsString( 'post=' . $table . '&', $html );
		$this->assertStringContainsString( 'wpcm-tables=' . $gone . '&', $html );

		$_GET['wpcm-tables'] = (string) $gone;
		( new WPCM_Admin_Notices() )->hide_notices();
		$this->assertFalse( get_option( self::TABLES ) );
		$this->assertSame( '', $this->render_notices() );
	}

	// ---------------------------------------------------------------------
	// Running once
	// ---------------------------------------------------------------------

	public function test_other_sports_are_marked_done_and_unchanged() {
		update_option( 'wpcm_sport', 'soccer' );
		$id = $this->quick_edit_match( '2', '1' );
		$this->assert_unchanged( $id );

		// Switching to cricket later must not turn the old goals into runs.
		update_option( 'wpcm_sport', 'cricket' );
		$this->assert_unchanged( $id );
	}

	/** A sport saved by mistake must not end the update part way through. */
	public function test_changing_sport_part_way_through_does_not_mark_it_done() {
		$ids = array( $this->imported_match(), $this->imported_match() );
		$this->installer()->update_cricket_runs( 1 );

		update_option( 'wpcm_sport', 'soccer' );
		$this->installer()->update_cricket_runs( 1 );
		$this->assertFalse( get_option( self::DONE ) );
		$this->assertSame( '', get_post_meta( $ids[1], '_wpcm_match_runs', true ) );

		update_option( 'wpcm_sport', 'cricket' );
		$this->installer()->update_cricket_runs();
		$this->assert_runs( '200', '150', $ids[1] );
		$this->assertSame( 'yes', get_option( self::DONE ) );
	}

	/** Nothing has been checked yet, but some matches may have been changed. */
	public function test_changing_sport_after_a_failed_first_batch_does_not_mark_it_done() {
		$id = $this->imported_match();
		$this->update_with_broken_query( "'_wpcm_match_runs'", 1 );

		update_option( 'wpcm_sport', 'soccer' );
		$this->installer()->update_cricket_runs();
		$this->assertFalse( get_option( self::DONE ) );

		update_option( 'wpcm_sport', 'cricket' );
		$this->installer()->update_cricket_runs();
		$this->assert_runs( '200', '150', $id );
		$this->assertFalse( get_option( self::LAST_ID ) );
	}

	public function test_second_run_changes_nothing() {
		$id = $this->imported_match();
		$this->installer()->update_cricket_runs();

		$this->save_on_edit_screen( $id );
		$version = WPCM_Cache_Helper::get_cache_version();
		$this->assert_unchanged( $id );
		$this->assertSame( $version, WPCM_Cache_Helper::get_cache_version() );
	}

	public function test_batches_carry_on_until_every_match_is_checked() {
		$ids = array();
		for ( $i = 0; $i < 5; $i++ ) {
			$ids[] = $this->imported_match();
		}

		$this->installer()->update_cricket_runs( 2 );
		$this->assert_runs( '200', '150', $ids[1] );
		$this->assertSame( '', get_post_meta( $ids[2], '_wpcm_match_runs', true ) );
		$this->assertFalse( get_option( self::DONE ) );

		$this->installer()->update_cricket_runs( 2 );
		$this->assertFalse( get_option( self::DONE ) );

		$this->installer()->update_cricket_runs( 2 );
		$this->assertSame( 'yes', get_option( self::DONE ) );
		$this->assertFalse( get_option( self::LAST_ID ) );
		foreach ( $ids as $id ) {
			$this->assert_runs( '200', '150', $id );
		}
	}

	/** An interrupted batch is checked again, and still clears the cache for what it had changed. */
	public function test_interrupted_batch_is_repeated() {
		$ids       = array( $this->imported_match(), $this->imported_match() );
		$interrupt = function ( $check, $object_id ) use ( $ids ) {
			if ( $ids[1] === (int) $object_id ) {
				throw new \RuntimeException( 'interrupted' );
			}
			return $check;
		};
		add_filter( 'update_post_metadata', $interrupt, 10, 2 );
		$message = '';
		try {
			$this->installer()->update_cricket_runs();
		} catch ( \RuntimeException $e ) {
			$message = $e->getMessage();
		} finally {
			remove_filter( 'update_post_metadata', $interrupt, 10 );
		}
		$this->assertSame( 'interrupted', $message );
		$this->assertFalse( get_option( self::DONE ) );
		$this->assert_runs( '200', '150', $ids[0] );

		// The match it didn't reach is fixed by hand, so the repeat has nothing left to change.
		$this->save_on_edit_screen( $ids[1], array( '200', '150' ) );
		$version = WPCM_Cache_Helper::get_cache_version();
		$this->installer()->update_cricket_runs();

		$this->assertSame( 'yes', get_option( self::DONE ) );
		$this->assertGreaterThan( $version, WPCM_Cache_Helper::get_cache_version() );
	}

	/** Another request is running a batch. */
	public function test_nothing_runs_while_another_batch_has_the_lock() {
		$id = $this->imported_match();
		update_option( self::LOCK, time(), false );

		$this->installer()->update_cricket_runs();
		$this->assertSame( '', get_post_meta( $id, '_wpcm_match_runs', true ) );
		$this->assertFalse( get_option( self::DONE ) );

		// Left behind by a request that died.
		update_option( self::LOCK, time() - HOUR_IN_SECONDS, false );
		$this->installer()->update_cricket_runs();
		$this->assert_runs( '200', '150', $id );
		$this->assertSame( 'yes', get_option( self::DONE ) );
		$this->assertFalse( get_option( self::LOCK ) );
	}

	/** The options were loaded before another request's batch added a table to the list. */
	public function test_tables_listed_by_another_request_are_kept() {
		global $wpdb;
		$comp   = $this->make_term( 'wpcm_comp' );
		$season = $this->make_term( 'wpcm_season' );
		$this->set_terms( $this->imported_match(), $comp, $season );
		$table = $this->make_table( $comp, $season, $this->correction( $this->home ) );
		$other = $this->make_table( $comp, $season, array() );
		$this->assertFalse( get_option( self::TABLES ) );
		$wpdb->insert(
			$wpdb->options,
			array(
				'option_name'  => self::TABLES,
				'option_value' => serialize( array( $other ) ),
				'autoload'     => 'yes',
			)
		);

		$this->installer()->update_cricket_runs();

		$this->assertSame( array( $other, $table ), get_option( self::TABLES ) );
	}

	/** An editor saves the real score after the batch has read the match. */
	public function test_runs_saved_during_a_batch_are_kept() {
		global $wpdb;
		$id = $this->imported_match();
		$this->save_on_edit_screen( $id );
		$real = serialize( array( 'home' => '210', 'away' => '160' ) );
		$save = function ( $query ) use ( $wpdb, $id, $real, &$save ) {
			// The league table query runs after the batch has loaded its matches.
			if ( false !== strpos( $query, "'_wpcm_table_stats'" ) ) {
				remove_filter( 'query', $save );
				$wpdb->update( $wpdb->postmeta, array( 'meta_value' => serialize( $real ) ), array( 'post_id' => $id, 'meta_key' => '_wpcm_match_runs' ) );
			}
			return $query;
		};
		add_filter( 'query', $save );
		$this->installer()->update_cricket_runs();
		remove_filter( 'query', $save );

		$this->assert_runs( '210', '160', $id );
		$this->assertSame( 'yes', get_option( self::DONE ) );
	}

	public function test_failed_query_does_not_mark_the_update_done() {
		global $wpdb;
		$this->imported_match();
		$break = function ( $query ) {
			return false !== strpos( $query, "post_type = 'wpcm_match'" ) ? 'SELECT broken FROM' : $query;
		};
		add_filter( 'query', $break );
		$suppress = $wpdb->suppress_errors( true );
		$this->installer()->update_cricket_runs();
		$wpdb->suppress_errors( $suppress );
		remove_filter( 'query', $break );

		$this->assertFalse( get_option( self::DONE ) );
	}

	/** Run one full batch of the update with every query containing $text failing. */
	private function update_with_broken_query( $text, $batch_size ) {
		global $wpdb;
		$broken = 0;
		$break  = function ( $query ) use ( $text, &$broken ) {
			if ( false === strpos( $query, $text ) ) {
				return $query;
			}
			++$broken;
			return 'SELECT broken FROM';
		};
		add_filter( 'query', $break );
		$suppress = $wpdb->suppress_errors( true );
		$this->installer()->update_cricket_runs( $batch_size );
		$wpdb->suppress_errors( $suppress );
		remove_filter( 'query', $break );

		$this->assertGreaterThan( 0, $broken );
	}

	public function test_failed_meta_read_is_tried_again() {
		$id = $this->imported_match();
		wp_cache_delete( $id, 'post_meta' );

		$this->update_with_broken_query( 'SELECT post_id, meta_key, meta_value', 1 );
		$this->assertFalse( get_option( self::DONE ) );
		$this->assertEquals( 0, get_option( self::LAST_ID ) );

		// The cache isn't cleared here, as a persistent one would still hold what the failed read left.
		$this->installer()->update_cricket_runs();
		$this->assert_runs( '200', '150', $id );
		$this->assertSame( 'yes', get_option( self::DONE ) );
	}

	public function test_failed_write_is_tried_again() {
		$added   = $this->imported_match();
		$updated = $this->imported_match();
		$this->save_on_edit_screen( $updated );
		$version = WPCM_Cache_Helper::get_cache_version();

		$this->update_with_broken_query( "'_wpcm_match_runs'", 2 );
		$this->assertFalse( get_option( self::DONE ) );
		$this->assertEquals( 0, get_option( self::LAST_ID ) );
		$this->assertGreaterThan( $version, WPCM_Cache_Helper::get_cache_version() );

		$this->installer()->update_cricket_runs();
		$this->assert_runs( '200', '150', $added );
		$this->assert_runs( '200', '150', $updated );
		$this->assertSame( 'yes', get_option( self::DONE ) );
	}

	/** update_post_meta() also returns false when the value is the same, which isn't a failed write. */
	public function test_score_made_up_of_extras_does_not_stop_the_update() {
		$id = $this->imported_match( '10', '5' );
		$this->save_on_edit_screen( $id, array( '0', '0' ), array( '10', '5' ) );
		$this->assert_unchanged( $id );
	}

	public function test_each_batch_clears_cached_output() {
		$this->imported_match();
		$this->imported_match();
		$name = WPCM_Cache_Helper::create_plugin_transient_name( array( 'id' => '1' ), 'league_table' );

		$this->installer()->update_cricket_runs( 1 );

		$this->assertFalse( get_option( self::DONE ) );
		$this->assertNotSame( $name, WPCM_Cache_Helper::create_plugin_transient_name( array( 'id' => '1' ), 'league_table' ) );
	}

	/** Sites already on 2.4.2, or on a development copy of the current version, must get it. */
	public function test_runs_after_an_update_from_any_version() {
		foreach ( array( '2.4.2', WPCM()->version ) as $version ) {
			delete_option( self::DONE );
			update_option( 'wpclubmanager_version', $version );
			$id        = $this->imported_match();
			$installer = $this->installer();

			$installer->check_version();
			$this->assertFalse( get_option( self::DONE ), 'An existing site still has matches to check.' );
			$installer->update_cricket_runs();

			$this->assert_runs( '200', '150', $id );
		}
	}

	/** It has to follow check_version(), which marks it done on a new install. */
	public function test_hooked_after_the_version_check() {
		$installer = $this->installer();
		$installer->init();

		$this->assertSame( 5, has_action( 'admin_init', array( $installer, 'check_version' ) ) );
		$this->assertSame( 6, has_action( 'admin_init', array( $installer, 'update_cricket_runs' ) ) );
		// do_action() passes an empty string, which must not be taken as the batch size.
		foreach ( $GLOBALS['wp_filter']['admin_init']->callbacks[6] as $callback ) {
			if ( is_array( $callback['function'] ) && $installer === $callback['function'][0] ) {
				$this->assertSame( 0, $callback['accepted_args'] );
			}
		}
	}

	public function test_new_install_is_marked_done() {
		delete_option( 'wpclubmanager_version' );

		$this->installer()->install();

		$this->assertSame( 'yes', get_option( self::DONE ) );
	}
}

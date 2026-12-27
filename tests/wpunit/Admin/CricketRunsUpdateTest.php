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
		unset( $before['_wpcm_match_runs'], $after['_wpcm_match_runs'] );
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
		$this->assertFalse( get_option( self::LAST_ID ) );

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
		$this->assertFalse( get_option( self::LAST_ID ) );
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

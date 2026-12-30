<?php
/**
 * WPCM_Admin_Post_Types: list table columns, quick edit saving, auto titles and admin strings.
 */

require_once __DIR__ . '/AdminTestHelpers.php';

class AdminPostTypesTest extends WPCMTestCase {

	use AdminTestHelpersTrait;

	/** @var WPCM_Admin_Post_Types */
	private $types;

	public function _setUp() {
		parent::_setUp();
		$this->admin_set_up();
		$this->load_admin_functions();
		require_once WPCM()->plugin_path() . '/includes/admin/class-wpcm-admin-post-types.php';
		$this->remove_instance_hooks( 'WPCM_Admin_Post_Types' );
		$this->types = new WPCM_Admin_Post_Types();
	}

	public function _tearDown() {
		$GLOBALS['post'] = null;
		$GLOBALS['typenow'] = null;
		set_current_screen( 'front' );
		$this->admin_tear_down();
		parent::_tearDown();
	}

	private function club( $title = 'Admin Club', $args = array() ) {
		return self::factory()->post->create(
			array_merge(
				array(
					'post_type'  => 'wpcm_club',
					'post_title' => $title,
				),
				$args
			)
		);
	}

	private function quick_edit( $post_id, array $data ) {
		$this->set_post(
			array_merge(
				array(
					'wpclubmanager_quick_edit'       => '1',
					'wpclubmanager_quick_edit_nonce' => wp_create_nonce( 'wpclubmanager_quick_edit_nonce' ),
				),
				$data
			)
		);

		return $this->types->quick_edit_save_post( $post_id, get_post( $post_id ) );
	}

	private function render( $method, $post_id, $column ) {
		$GLOBALS['post'] = get_post( $post_id );
		setup_postdata( $GLOBALS['post'] );
		ob_start();
		$this->types->$method( $column );
		return ob_get_clean();
	}

	// ---------------------------------------------------------------------
	// Quick edit
	// ---------------------------------------------------------------------

	public function test_quick_edit_requires_nonce() {
		$this->login_as( 'administrator' );
		$player = self::factory()->post->create( array( 'post_type' => 'wpcm_player' ) );
		$this->set_post(
			array(
				'wpclubmanager_quick_edit' => '1',
				'_wpcm_firstname'          => 'Sneaky',
			)
		);

		// A missing nonce used to be treated as fine and the fields were saved.
		$this->types->quick_edit_save_post( $player, get_post( $player ) );

		$this->assertSame( '', get_post_meta( $player, '_wpcm_firstname', true ) );
	}

	public function test_quick_edit_rejects_bad_nonce_and_users_without_edit_rights() {
		$player = self::factory()->post->create( array( 'post_type' => 'wpcm_player' ) );

		$this->login_as( 'administrator' );
		$this->set_post(
			array(
				'wpclubmanager_quick_edit'       => '1',
				'wpclubmanager_quick_edit_nonce' => 'bad',
				'_wpcm_firstname'                => 'Bad',
			)
		);
		$this->types->quick_edit_save_post( $player, get_post( $player ) );
		$this->assertSame( '', get_post_meta( $player, '_wpcm_firstname', true ) );

		$this->login_as( 'subscriber' );
		$this->quick_edit( $player, array( '_wpcm_firstname' => 'Sub' ) );
		$this->assertSame( '', get_post_meta( $player, '_wpcm_firstname', true ) );
	}

	public function test_quick_edit_player_saves_names_and_club_id_from_slug() {
		$this->login_as( 'administrator' );
		$club   = $this->club( 'Admin Rovers' );
		$player = self::factory()->post->create( array( 'post_type' => 'wpcm_player' ) );

		// The quick edit dropdown posts the club slug; the meta box and readers use the ID.
		$this->quick_edit(
			$player,
			array(
				'_wpcm_firstname'   => 'Ada',
				'_wpcm_lastname'    => 'Lovelace',
				'_wpcm_player_club' => get_post( $club )->post_name,
			)
		);

		$this->assertSame( 'Ada', get_post_meta( $player, '_wpcm_firstname', true ) );
		$this->assertSame( 'Lovelace', get_post_meta( $player, '_wpcm_lastname', true ) );
		$this->assertEquals( $club, get_post_meta( $player, '_wpcm_player_club', true ) );
	}

	public function test_quick_edit_staff_is_saved() {
		$this->login_as( 'administrator' );
		$club  = $this->club( 'Admin United' );
		$staff = self::factory()->post->create( array( 'post_type' => 'wpcm_staff' ) );

		// Staff quick edits were silently ignored.
		$this->quick_edit(
			$staff,
			array(
				'_wpcm_firstname'  => 'Alex',
				'_wpcm_lastname'   => 'Ferguson',
				'_wpcm_staff_club' => (string) $club,
			)
		);

		$this->assertSame( 'Alex', get_post_meta( $staff, '_wpcm_firstname', true ) );
		$this->assertSame( 'Ferguson', get_post_meta( $staff, '_wpcm_lastname', true ) );
		$this->assertEquals( $club, get_post_meta( $staff, '_wpcm_staff_club', true ) );
	}

	public function test_quick_edit_unknown_club_leaves_value() {
		$this->login_as( 'administrator' );
		$player = self::factory()->post->create( array( 'post_type' => 'wpcm_player' ) );
		update_post_meta( $player, '_wpcm_player_club', 5 );

		$this->quick_edit( $player, array( '_wpcm_player_club' => 'no-such-club' ) );

		$this->assertEquals( 5, get_post_meta( $player, '_wpcm_player_club', true ) );
	}

	public function test_quick_edit_match_saves_fields_and_merges_goals() {
		$this->login_as( 'administrator' );
		$match  = self::factory()->post->create( array( 'post_type' => 'wpcm_match' ) );
		$season = self::factory()->term->create(
			array(
				'taxonomy' => 'wpcm_season',
				'name'     => 'Admin QE Season',
			)
		);
		update_post_meta(
			$match,
			'wpcm_goals',
			serialize( // phpcs:ignore
				array(
					'q1'    => array(
						'home' => 1,
						'away' => 0,
					),
					'total' => array(
						'home' => 1,
						'away' => 0,
					),
				)
			)
		);
		update_option( 'wpcm_referee_list', array( 'Old Ref' ) );

		$this->quick_edit(
			$match,
			array(
				'wpcm_season'     => get_term( $season )->slug,
				'wpcm_referee'    => 'New Ref',
				'wpcm_attendance' => '1000',
				'wpcm_played'     => '1',
				'wpcm_goals'      => array(
					'total' => array(
						'home' => '3',
						'away' => '<b>2</b>',
					),
				),
			)
		);

		$goals = maybe_unserialize( get_post_meta( $match, 'wpcm_goals', true ) );
		$this->assertSame( '3', $goals['total']['home'] );
		$this->assertSame( '2', $goals['total']['away'] );
		$this->assertArrayHasKey( 'q1', $goals, 'Other goal breakdowns are kept, not overwritten.' );
		$this->assertSame( '3', get_post_meta( $match, 'wpcm_home_goals', true ) );
		$this->assertSame( '1', get_post_meta( $match, 'wpcm_played', true ) );
		$this->assertSame( '1000', get_post_meta( $match, 'wpcm_attendance', true ) );
		$this->assertSame( 'New Ref', get_post_meta( $match, 'wpcm_referee', true ) );
		$this->assertSame( array( 'Old Ref', 'New Ref' ), get_option( 'wpcm_referee_list' ) );
		$this->assertSame( array( $season ), wp_get_object_terms( $match, 'wpcm_season', array( 'fields' => 'ids' ) ) );
		$this->assertSame( '', get_post_meta( $match, 'wpcm_friendly', true ) );
	}

	/**
	 * A played match with score meta stored the way the save paths store it.
	 *
	 * @param array $scores Meta key => value, arrays serialized before saving.
	 * @return int
	 */
	private function match_with_scores( array $scores ) {
		$match = self::factory()->post->create( array( 'post_type' => 'wpcm_match' ) );
		update_post_meta( $match, 'wpcm_home_club', $this->club( 'Admin Batters' ) );
		update_post_meta( $match, 'wpcm_away_club', $this->club( 'Admin Bowlers' ) );
		update_post_meta( $match, 'wpcm_played', '1' );
		foreach ( $scores as $key => $value ) {
			update_post_meta( $match, $key, maybe_serialize( $value ) );
		}
		return $match;
	}

	/**
	 * The score quick edit would fill in, read from the hidden data in the match list.
	 *
	 * @param int $match Match ID.
	 * @return array
	 */
	private function quick_edit_score( $match ) {
		$html = $this->render( 'render_match_columns', $match, 'name' );
		$this->assertSame( 1, preg_match( '#<div class="home-goals">(.*?)</div>#', $html, $home ) );
		$this->assertSame( 1, preg_match( '#<div class="away-goals">(.*?)</div>#', $html, $away ) );

		return array(
			'home' => $home[1],
			'away' => $away[1],
		);
	}

	public function test_quick_edit_cricket_score_updates_the_result() {
		update_option( 'wpcm_sport', 'cricket' );
		$this->login_as( 'administrator' );
		$match = $this->match_with_scores( array(
			'_wpcm_match_runs'    => array(
				'home' => '200',
				'away' => '150',
			),
			'_wpcm_match_extras'  => array(
				'home' => '5',
				'away' => '3',
			),
			'_wpcm_match_wickets' => array(
				'home' => '6',
				'away' => '0',
			),
		) );
		update_option( 'wpcm_default_club', get_post_meta( $match, 'wpcm_home_club', true ) );
		$this->assertSame( 'win', wpcm_get_match_outcome( $match ) );

		$this->quick_edit(
			$match,
			array(
				'wpcm_played' => '1',
				'wpcm_goals'  => array(
					'total' => array(
						'home' => '150',
						'away' => '<b>200</b>',
					),
				),
			)
		);

		$score = array(
			'home' => '150',
			'away' => '200',
		);
		$this->assertSame( $score, maybe_unserialize( get_post_meta( $match, '_wpcm_match_runs', true ) ) );
		$this->assertSame( $score, maybe_unserialize( get_post_meta( $match, 'wpcm_goals', true ) )['total'] );
		$this->assertSame( '200', get_post_meta( $match, 'wpcm_away_goals', true ) );
		$this->assertSame( array( '155/6', '203/0' ), array_slice( wpcm_get_match_result( $match ), 1, 2 ), 'Extras and wickets are kept.' );
		$this->assertSame( 'loss', wpcm_get_match_outcome( $match ) );
	}

	/**
	 * Stored cricket scores, and what quick edit should show for them.
	 *
	 * @return array[]
	 */
	public function cricket_scores() {
		$score  = array(
			'home' => '200',
			'away' => '150',
		);
		$zero   = array(
			'home' => '0',
			'away' => '0',
		);
		$blank  = array(
			'home' => '',
			'away' => '',
		);
		$extras = array(
			'home' => '5',
			'away' => '3',
		);

		return array(
			'edit screen: runs and extras, no goals' => array(
				array(
					'_wpcm_match_runs'   => $score,
					'_wpcm_match_extras' => $extras,
				),
				$score,
			),
			'earlier quick edit: goals differ'       => array(
				array(
					'_wpcm_match_runs' => $score,
					'wpcm_goals'       => array( 'total' => $zero ),
				),
				$score,
			),
			'import updated on the edit screen'      => array(
				array(
					'_wpcm_match_runs'   => $zero,
					'_wpcm_match_extras' => $zero,
					'wpcm_goals'         => array( 'total' => $score ),
				),
				$zero,
			),
			'import updated with blank runs'         => array(
				array(
					'_wpcm_match_runs'   => $blank,
					'_wpcm_match_extras' => $blank,
					'wpcm_goals'         => array( 'total' => $score ),
				),
				$blank,
			),
			'no runs, but extras entered'            => array(
				array(
					'_wpcm_match_runs'   => $zero,
					'_wpcm_match_extras' => $extras,
					'wpcm_goals'         => array( 'total' => $score ),
				),
				$zero,
			),
			'a real nil score'                       => array(
				array(
					'_wpcm_match_runs' => $zero,
					'wpcm_goals'       => array( 'total' => $score ),
				),
				$zero,
			),
			'nothing stored'                         => array( array(), $zero ),
		);
	}

	/**
	 * Saving quick edit without touching the score must not write any score, if there are runs or
	 * there is no score to store as runs.
	 *
	 * @dataProvider cricket_scores
	 */
	public function test_quick_edit_cricket_unchanged_score_writes_nothing( $stored, $expected ) {
		update_option( 'wpcm_sport', 'cricket' );
		$this->login_as( 'administrator' );
		$match = $this->match_with_scores( $stored );
		// Runs are only filled in when quick edit ticks Played.
		update_post_meta( $match, 'wpcm_played', '' );

		$stored_scores = function () use ( $match ) {
			$scores = array();
			foreach ( array( '_wpcm_match_runs', 'wpcm_goals', 'wpcm_home_goals', 'wpcm_away_goals' ) as $key ) {
				$scores[ $key ] = get_post_meta( $match, $key );
			}
			return $scores;
		};
		$before        = $stored_scores();

		$filled = $this->quick_edit_score( $match );
		$this->assertSame( $expected, $filled );

		$this->quick_edit(
			$match,
			array(
				'wpcm_played'     => '1',
				'wpcm_attendance' => '99',
				'wpcm_goals'      => array( 'total' => $filled ),
			)
		);

		$this->assertSame( '99', get_post_meta( $match, 'wpcm_attendance', true ) );
		$this->assertSame( $before, $stored_scores() );
	}

	/**
	 * An unplayed match with goals stored the way 2.4.2 stored a cricket score, without runs.
	 *
	 * @param string $home Home score.
	 * @param string $away Away score.
	 * @return array
	 */
	private function goals_without_runs( $home, $away ) {
		return array(
			'wpcm_goals'      => array(
				'total' => array(
					'home' => $home,
					'away' => $away,
				),
			),
			'wpcm_home_goals' => $home,
			'wpcm_away_goals' => $away,
			'wpcm_played'     => '',
		);
	}

	/**
	 * Quick edit a match without changing the score that quick edit fills in.
	 *
	 * @param int   $match     Match ID.
	 * @param array $data      Other submitted fields.
	 * @param bool  $is_filled Whether to send the hidden fields that hold the filled in score.
	 */
	private function quick_edit_unchanged_score( $match, array $data, $is_filled = true ) {
		$filled = $this->quick_edit_score( $match );
		$data  += array( 'wpcm_goals' => array( 'total' => $filled ) );
		if ( $is_filled ) {
			$data['wpcm_filled_goals'] = array_merge( $filled, array( 'filled' => '1' ) );
		}
		$this->quick_edit( $match, $data );
	}

	/**
	 * Older cricket matches with goals but no runs, not played yet.
	 *
	 * @return array[] The stored home goals, and whether the hidden fields are sent.
	 */
	public function older_cricket_matches() {
		return array(
			'2.4.2 quick edit'              => array( '200', true ),
			'2.4.2 quick edit, stray space' => array( '200 ', true ),
			'form without hidden fields'    => array( '200', false ),
		);
	}

	/**
	 * Results and league tables use the runs, so without them the match would count as a 0-0 draw.
	 *
	 * @dataProvider older_cricket_matches
	 */
	public function test_quick_edit_cricket_ticking_played_without_runs_stores_the_unchanged_score( $home, $is_filled ) {
		update_option( 'wpcm_sport', 'cricket' );
		$this->login_as( 'administrator' );
		$stored = $this->goals_without_runs( $home, '150' );
		$match  = $this->match_with_scores( $stored );
		$club   = (int) get_post_meta( $match, 'wpcm_home_club', true );
		update_option( 'wpcm_default_club', $club );

		$this->quick_edit_unchanged_score( $match, array( 'wpcm_played' => '1' ), $is_filled );

		$this->assertSame(
			array(
				'home' => '200',
				'away' => '150',
			),
			maybe_unserialize( get_post_meta( $match, '_wpcm_match_runs', true ) )
		);
		$this->assertSame( array( '200', '150' ), array_slice( wpcm_get_match_result( $match ), 1, 2 ) );
		$this->assertSame( 'win', wpcm_get_match_outcome( $match ) );

		$stats = get_wpcm_club_auto_stats( $club );
		$this->assertSame( array( 1, 1, 0 ), array( (int) $stats['p'], (int) $stats['w'], (int) $stats['d'] ) );
	}

	/**
	 * If a site switches to cricket, its old goals must not become runs. Cricket matches that were already
	 * played get their runs from the one-off update, which also lists the league tables to check.
	 */
	public function test_quick_edit_cricket_already_played_match_without_runs_is_not_given_any() {
		update_option( 'wpcm_sport', 'cricket' );
		$this->login_as( 'administrator' );

		foreach ( array( array( '3', '1' ), array( '200', '150' ) ) as $goals ) {
			$this->set_post( array() );
			$match = $this->match_with_scores( $this->goals_without_runs( $goals[0], $goals[1] ) );
			update_post_meta( $match, 'wpcm_played', '1' );

			$this->quick_edit_unchanged_score(
				$match,
				array(
					'wpcm_played'     => '1',
					'wpcm_attendance' => '99',
				)
			);

			$this->assertSame( '99', get_post_meta( $match, 'wpcm_attendance', true ) );
			$this->assertSame( '1', get_post_meta( $match, 'wpcm_played', true ) );
			$this->assertFalse( metadata_exists( 'post', $match, '_wpcm_match_runs' ) );
		}
	}

	/**
	 * Match lists show an outcome for any match with runs, played or not.
	 */
	public function test_quick_edit_cricket_unplayed_match_without_runs_is_not_given_any() {
		update_option( 'wpcm_sport', 'cricket' );
		$this->login_as( 'administrator' );

		foreach ( array( '', '1' ) as $played ) {
			$this->set_post( array() );
			$match = $this->match_with_scores( $this->goals_without_runs( '200', '150' ) );
			update_post_meta( $match, 'wpcm_played', $played );

			$this->quick_edit_unchanged_score( $match, array( 'wpcm_attendance' => '99' ) );

			$this->assertSame( '99', get_post_meta( $match, 'wpcm_attendance', true ) );
			$this->assertFalse( metadata_exists( 'post', $match, '_wpcm_match_runs' ) );
		}
	}

	/**
	 * @return array[] Goals that aren't a score to store as runs.
	 */
	public function cricket_goals_without_a_score() {
		return array(
			'nil-nil'          => array( '0', '0' ),
			'blank'            => array( '', '' ),
			'one side blank'   => array( '200', '' ),
			'includes wickets' => array( '200/5', '150/8' ),
			'one side is text' => array( '200', 'DNB' ),
		);
	}

	/**
	 * @dataProvider cricket_goals_without_a_score
	 */
	public function test_quick_edit_cricket_goals_that_are_not_a_score_are_not_stored_as_runs( $home, $away ) {
		update_option( 'wpcm_sport', 'cricket' );
		$this->login_as( 'administrator' );
		$match = $this->match_with_scores( $this->goals_without_runs( $home, $away ) );

		$this->quick_edit_unchanged_score( $match, array( 'wpcm_played' => '1' ) );

		$this->assertFalse( metadata_exists( 'post', $match, '_wpcm_match_runs' ) );
		$this->assertSame( $home, get_post_meta( $match, 'wpcm_home_goals', true ) );
	}

	/**
	 * League tables only compare the runs, so a recorded draw would start counting as a win.
	 */
	public function test_quick_edit_cricket_recorded_draw_without_runs_stays_a_draw() {
		update_option( 'wpcm_sport', 'cricket' );
		$this->login_as( 'administrator' );
		$match   = $this->match_with_scores( $this->goals_without_runs( '200', '150' ) );
		$outcome = array( 'drawn', '', '' );
		update_post_meta( $match, '_wpcm_cricket_outcome', $outcome );

		$this->quick_edit_unchanged_score( $match, array( 'wpcm_played' => '1' ) );

		$this->assertFalse( metadata_exists( 'post', $match, '_wpcm_match_runs' ) );
		$this->assertSame( $outcome, get_post_meta( $match, '_wpcm_cricket_outcome', true ) );
	}

	/**
	 * A match list loaded before the goals were corrected still shows the old score.
	 */
	public function test_quick_edit_cricket_match_without_runs_gets_the_stored_score_not_a_stale_one() {
		update_option( 'wpcm_sport', 'cricket' );
		$this->login_as( 'administrator' );
		$match = $this->match_with_scores( $this->goals_without_runs( '200', '150' ) );
		$stale = array(
			'home' => '190',
			'away' => '150',
		);

		$this->quick_edit(
			$match,
			array(
				'wpcm_played'       => '1',
				'wpcm_goals'        => array( 'total' => $stale ),
				'wpcm_filled_goals' => array_merge( $stale, array( 'filled' => '1' ) ),
			)
		);

		$this->assertSame( '200', maybe_unserialize( get_post_meta( $match, '_wpcm_match_runs', true ) )['home'] );
		$this->assertSame( '200', get_post_meta( $match, 'wpcm_home_goals', true ) );
	}

	public function test_quick_edit_cricket_new_score_on_an_older_import_is_saved_as_runs() {
		update_option( 'wpcm_sport', 'cricket' );
		$this->login_as( 'administrator' );
		$match = $this->match_with_scores( array(
			'wpcm_goals' => array(
				'total' => array(
					'home' => '200',
					'away' => '150',
				),
			),
		) );
		$score = array(
			'home' => '210',
			'away' => '150',
		);

		$this->quick_edit( $match, array( 'wpcm_goals' => array( 'total' => $score ) ) );

		$this->assertSame( $score, maybe_unserialize( get_post_meta( $match, '_wpcm_match_runs', true ) ) );
		$this->assertSame( $score, maybe_unserialize( get_post_meta( $match, 'wpcm_goals', true ) )['total'] );
	}

	public function test_quick_edit_cricket_cleared_score_is_saved_as_zero_runs() {
		update_option( 'wpcm_sport', 'cricket' );
		$this->login_as( 'administrator' );
		$runs = array(
			'home' => '200',
			'away' => '150',
		);

		foreach ( array( 'home', 'away' ) as $side ) {
			$match = $this->match_with_scores( array( '_wpcm_match_runs' => $runs ) );

			$this->quick_edit( $match, array( 'wpcm_goals' => array( 'total' => array_merge( $runs, array( $side => '' ) ) ) ) );

			$this->assertSame(
				array_merge( $runs, array( $side => '0' ) ),
				maybe_unserialize( get_post_meta( $match, '_wpcm_match_runs', true ) )
			);
		}
	}

	public function test_quick_edit_cricket_without_score_fields_keeps_the_runs() {
		update_option( 'wpcm_sport', 'cricket' );
		$this->login_as( 'administrator' );
		$runs  = array(
			'home' => '200',
			'away' => '150',
		);
		$match = $this->match_with_scores( array( '_wpcm_match_runs' => $runs ) );

		$this->quick_edit( $match, array( 'wpcm_attendance' => '99' ) );

		$this->assertSame( $runs, maybe_unserialize( get_post_meta( $match, '_wpcm_match_runs', true ) ) );
	}

	/**
	 * Quick edits submitted from an out-of-date match list, after the runs were changed to 210-170.
	 *
	 * Each case: the submitted score, the score the form was filled with (null if not sent), whether
	 * the script said it filled the form, and the runs that should be stored afterwards.
	 *
	 * @return array[]
	 */
	public function stale_cricket_quick_edits() {
		$score  = function ( $home, $away ) {
			return array(
				'home' => $home,
				'away' => $away,
			);
		};
		$old    = $score( '200', '150' );
		$stored = $score( '210', '170' );
		$blank  = $score( '', '' );

		return array(
			'score left alone'                        => array( $old, $old, true, $stored ),
			'only home changed'                       => array( $score( '205', '150' ), $old, true, $score( '205', '170' ) ),
			'only away changed'                       => array( $score( '200', '160' ), $old, true, $score( '210', '160' ) ),
			'both changed'                            => array( $score( '205', '160' ), $old, true, $score( '205', '160' ) ),
			'only home cleared'                       => array( $score( '', '150' ), $old, true, $score( '0', '170' ) ),
			'score cleared'                           => array( $blank, $old, true, $score( '0', '0' ) ),
			'changed to the stored score'             => array( $score( '210', '150' ), $old, true, $stored ),
			'blank when the list loaded, left alone'  => array( $blank, $blank, true, $stored ),
			'blank when the list loaded, home added'  => array( $score( '205', '' ), $blank, true, $score( '205', '170' ) ),
			'one side blank, left alone'              => array( $score( '200', '' ), $score( '200', '' ), true, $stored ),
			'one side blank, other side changed'      => array( $score( '205', '' ), $score( '200', '' ), true, $score( '205', '170' ) ),
			'script without the flag'                 => array( $score( '205', '150' ), $old, false, $score( '205', '170' ) ),
			'no filled score: compared with stored'   => array( $score( '205', '150' ), null, false, $score( '205', '150' ) ),
			'no filled score, stored score sent'      => array( $stored, null, false, $stored ),
			'filled score left empty by old script'   => array( $score( '205', '150' ), $blank, false, $score( '205', '150' ) ),
			'empty filled score, stored score sent'   => array( $stored, $blank, false, $stored ),
			'filled score is not a score'             => array( $score( '205', '150' ), 'junk', false, $score( '205', '150' ) ),
		);
	}

	/**
	 * @dataProvider stale_cricket_quick_edits
	 */
	public function test_quick_edit_cricket_from_a_stale_list( $submitted, $filled, $flag, $expected ) {
		update_option( 'wpcm_sport', 'cricket' );
		$this->login_as( 'administrator' );
		$stored = array(
			'home' => '210',
			'away' => '170',
		);
		$goals  = array(
			'wpcm_goals'      => array( 'total' => $stored ),
			'wpcm_home_goals' => '210',
			'wpcm_away_goals' => '170',
		);
		$data   = array(
			'wpcm_attendance' => '99',
			'wpcm_goals'      => array( 'total' => $submitted ),
		);
		if ( null !== $filled ) {
			// The form always has the flag field. It stays blank unless the script sets it.
			$data['wpcm_filled_goals'] = is_array( $filled ) ? array_merge( $filled, array( 'filled' => $flag ? '1' : '' ) ) : $filled;
		}
		$variants = array(
			'edit screen'                      => array( '_wpcm_match_runs' => $stored ),
			'importer or quick edit'           => array_merge( array( '_wpcm_match_runs' => $stored ), $goals ),
			'imported before runs were stored' => $goals,
		);

		// Create them all first: creating a match while $_POST holds a quick edit would save that to it.
		$matches = array_map( array( $this, 'match_with_scores' ), $variants );

		foreach ( $variants as $variant => $scores ) {
			$match = $matches[ $variant ];

			$this->quick_edit( $match, $data );

			$this->assertSame( '99', get_post_meta( $match, 'wpcm_attendance', true ), $variant );
			if ( $submitted === $filled || $submitted === $stored ) {
				foreach ( array( '_wpcm_match_runs', 'wpcm_goals', 'wpcm_home_goals', 'wpcm_away_goals' ) as $key ) {
					$this->assertSame( isset( $scores[ $key ] ), metadata_exists( 'post', $match, $key ), "$variant: $key is only written with a changed score." );
					if ( isset( $scores[ $key ] ) ) {
						$this->assertSame( $scores[ $key ], maybe_unserialize( get_post_meta( $match, $key, true ) ), "$variant: $key" );
					}
				}
				continue;
			}

			// A cleared side is blank in the goals and 0 in the runs.
			$total = maybe_unserialize( get_post_meta( $match, 'wpcm_goals', true ) )['total'];
			$this->assertSame( $expected, maybe_unserialize( get_post_meta( $match, '_wpcm_match_runs', true ) ), "$variant: runs" );
			$this->assertEquals( array_map( 'intval', $expected ), array_map( 'intval', $total ), "$variant: goals" );
			$this->assertSame( $total['home'], get_post_meta( $match, 'wpcm_home_goals', true ), "$variant: home goals" );
			$this->assertSame( $total['away'], get_post_meta( $match, 'wpcm_away_goals', true ), "$variant: away goals" );
		}
	}

	/**
	 * Updating an older import on the edit screen stores its goals as runs, with 0-0 extras.
	 */
	public function test_quick_edit_cricket_one_side_of_an_import_updated_on_the_edit_screen_keeps_the_other() {
		update_option( 'wpcm_sport', 'cricket' );
		$this->login_as( 'administrator' );
		$zero   = array(
			'home' => '0',
			'away' => '0',
		);
		$filled = array(
			'home' => '250',
			'away' => '200',
		);
		$score  = array(
			'home' => '255',
			'away' => '200',
		);
		$match  = $this->match_with_scores( array(
			'_wpcm_match_runs'   => $filled,
			'_wpcm_match_extras' => $zero,
			'wpcm_goals'         => array( 'total' => $filled ),
			'wpcm_home_goals'    => '250',
			'wpcm_away_goals'    => '200',
		) );

		$this->quick_edit(
			$match,
			array(
				'wpcm_goals'        => array( 'total' => $score ),
				'wpcm_filled_goals' => array_merge( $filled, array( 'filled' => '1' ) ),
			)
		);

		$this->assertSame( $score, maybe_unserialize( get_post_meta( $match, '_wpcm_match_runs', true ) ) );
		$this->assertSame( $score, maybe_unserialize( get_post_meta( $match, 'wpcm_goals', true ) )['total'] );
		$this->assertSame( '255', get_post_meta( $match, 'wpcm_home_goals', true ) );
		$this->assertSame( '200', get_post_meta( $match, 'wpcm_away_goals', true ) );
	}

	/**
	 * Matches with 0-0 runs next to the goals of an earlier score: corrected to 0-0 on the edit screen, or
	 * an older import that was updated there.
	 *
	 * @return array[] The stored goals, and the submitted score.
	 */
	public function cricket_nil_runs_quick_edits() {
		return array(
			'one side changed after a correction to 0-0' => array( array( '200', '150' ), array( '5', '0' ) ),
			'older import given its real score'          => array( array( '250', '200' ), array( '250', '200' ) ),
		);
	}

	/**
	 * @dataProvider cricket_nil_runs_quick_edits
	 */
	public function test_quick_edit_cricket_nil_runs_are_shown_and_can_be_changed( $goals, $submitted ) {
		update_option( 'wpcm_sport', 'cricket' );
		$this->login_as( 'administrator' );
		$sides = array( 'home', 'away' );
		$zero  = array_combine( $sides, array( '0', '0' ) );
		$score = array_combine( $sides, $submitted );
		$match = $this->match_with_scores( array(
			'_wpcm_match_runs'   => $zero,
			'_wpcm_match_extras' => $zero,
			'wpcm_goals'         => array( 'total' => array_combine( $sides, $goals ) ),
			'wpcm_home_goals'    => $goals[0],
			'wpcm_away_goals'    => $goals[1],
		) );

		$filled = $this->quick_edit_score( $match );
		$this->assertSame( $zero, $filled );

		$this->quick_edit(
			$match,
			array(
				'wpcm_goals'        => array( 'total' => $score ),
				'wpcm_filled_goals' => array_merge( $filled, array( 'filled' => '1' ) ),
			)
		);

		$this->assertSame( $score, maybe_unserialize( get_post_meta( $match, '_wpcm_match_runs', true ) ) );
		$this->assertSame( $score, maybe_unserialize( get_post_meta( $match, 'wpcm_goals', true ) )['total'] );
	}

	/**
	 * Quick edits of a match whose outcome was typed on the edit screen.
	 *
	 * Each case: the stored scores, the submitted score, the score the form was filled with (null if not
	 * sent), and whether the outcome is kept.
	 *
	 * @return array[]
	 */
	public function cricket_outcome_quick_edits() {
		$score = function ( $home, $away ) {
			return array(
				'home' => $home,
				'away' => $away,
			);
		};
		$runs  = array( '_wpcm_match_runs' => $score( '200', '150' ) );
		$goals = array(
			'wpcm_goals'      => array( 'total' => $score( '200', '150' ) ),
			'wpcm_home_goals' => '200',
			'wpcm_away_goals' => '150',
		);
		$blank = array( '_wpcm_match_runs' => $score( '', '150' ) );

		return array(
			'edit screen: winner reversed'       => array( $runs, $score( '150', '200' ), $score( '200', '150' ), false ),
			'edit screen: one side changed'      => array( $runs, $score( '201', '150' ), $score( '200', '150' ), false ),
			'edit screen: score unchanged'       => array( $runs, $score( '200', '150' ), $score( '200', '150' ), true ),
			'importer: changed'                  => array( $runs + $goals, $score( '150', '200' ), $score( '200', '150' ), false ),
			'importer: unchanged'                => array( $runs + $goals, $score( '200', '150' ), $score( '200', '150' ), true ),
			'older import, no runs: changed'     => array( $goals, $score( '150', '200' ), $score( '200', '150' ), false ),
			'older import, no runs: unchanged'   => array( $goals, $score( '200', '150' ), $score( '200', '150' ), true ),
			'no filled score: changed'           => array( $runs, $score( '150', '200' ), null, false ),
			'no filled score: unchanged'         => array( $runs, $score( '200', '150' ), null, true ),
			'stale list: score left alone'       => array( $runs, $score( '190', '150' ), $score( '190', '150' ), true ),
			'stale list: set to the stored runs' => array( $runs, $score( '200', '150' ), $score( '190', '150' ), true ),
			'blank side given 0'                 => array( $blank, $score( '0', '150' ), $score( '', '150' ), true ),
			'same runs, typed differently'       => array( $runs, $score( '0200', '150' ), $score( '200', '150' ), true ),
		);
	}

	/**
	 * The outcome text can't be worked out again, so it is cleared when the runs change.
	 *
	 * @dataProvider cricket_outcome_quick_edits
	 */
	public function test_quick_edit_cricket_clears_the_outcome_only_when_the_runs_change( $stored, $submitted, $filled, $kept ) {
		update_option( 'wpcm_sport', 'cricket' );
		$this->login_as( 'administrator' );
		$match   = $this->match_with_scores( $stored );
		$outcome = array( 'won_by', '50', 'runs' );
		update_post_meta( $match, '_wpcm_cricket_outcome', $outcome );
		$this->assertSame( 'Won by 50 runs', wpcm_get_match_result( $match )[0] );

		$data = array(
			'wpcm_played' => '1',
			'wpcm_goals'  => array( 'total' => $submitted ),
		);
		if ( null !== $filled ) {
			$data['wpcm_filled_goals'] = array_merge( $filled, array( 'filled' => '1' ) );
		}
		$this->quick_edit( $match, $data );

		$this->assertSame( $kept ? $outcome : '', get_post_meta( $match, '_wpcm_cricket_outcome', true ) );
		$this->assertSame( $kept ? 'Won by 50 runs' : '', wpcm_get_match_result( $match )[0] );
	}

	public function test_quick_edit_cricket_unticking_played_hides_the_outcome_and_ticking_it_brings_it_back() {
		update_option( 'wpcm_sport', 'cricket' );
		$this->login_as( 'administrator' );
		$score   = array(
			'home' => '200',
			'away' => '150',
		);
		$outcome = array( 'won_by', '50', 'runs' );
		$match   = $this->match_with_scores( array( '_wpcm_match_runs' => $score ) );
		update_post_meta( $match, '_wpcm_cricket_outcome', $outcome );
		$data = array(
			'wpcm_goals'        => array( 'total' => $score ),
			'wpcm_filled_goals' => array_merge( $score, array( 'filled' => '1' ) ),
		);

		$this->quick_edit( $match, $data );
		$this->assertSame( '', $this->render( 'render_match_columns', $match, 'score' ) );
		$this->assertSame( $outcome, get_post_meta( $match, '_wpcm_cricket_outcome', true ) );

		$this->quick_edit( $match, $data + array( 'wpcm_played' => '1' ) );
		$this->assertSame( 'Won by 50 runs', $this->render( 'render_match_columns', $match, 'score' ) );
	}

	public function test_quick_edit_without_a_cricket_score_keeps_the_outcome() {
		$this->login_as( 'administrator' );
		$outcome = array( 'won_by', '50', 'runs' );
		$score   = array(
			'home' => '3',
			'away' => '1',
		);
		$edits   = array(
			'cricket' => array( 'wpcm_attendance' => '99' ),
			'soccer'  => array( 'wpcm_goals' => array( 'total' => $score ) ),
		);

		foreach ( $edits as $sport => $data ) {
			// Creating a match while $_POST holds a quick edit would save that to it.
			$this->set_post( array() );
			update_option( 'wpcm_sport', $sport );
			$match = $this->match_with_scores( array() );
			update_post_meta( $match, '_wpcm_cricket_outcome', $outcome );

			$this->quick_edit( $match, $data );

			$this->assertSame( $outcome, get_post_meta( $match, '_wpcm_cricket_outcome', true ), $sport );
		}
	}

	public function test_quick_edit_other_sports_use_goals_and_store_no_runs() {
		update_option( 'wpcm_sport', 'soccer' );
		$this->login_as( 'administrator' );
		$score = array(
			'home' => '2',
			'away' => '1',
		);
		$match = $this->match_with_scores( array( 'wpcm_goals' => array( 'total' => $score ) ) );
		$this->assertSame( $score, $this->quick_edit_score( $match ) );

		$this->quick_edit( $match, array( 'wpcm_goals' => array( 'total' => $score ) ) );

		$this->assertFalse( metadata_exists( 'post', $match, '_wpcm_match_runs' ) );
	}

	public function test_quick_edit_can_untick_played() {
		$this->login_as( 'administrator' );
		$match = self::factory()->post->create( array( 'post_type' => 'wpcm_match' ) );
		update_post_meta( $match, 'wpcm_played', '1' );

		$this->quick_edit( $match, array() );

		$this->assertSame( '', get_post_meta( $match, 'wpcm_played', true ) );
	}

	public function test_quick_edit_ignores_other_post_types() {
		$this->login_as( 'administrator' );
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->quick_edit( $page, array( '_wpcm_firstname' => 'Nope' ) );
		$this->assertSame( '', get_post_meta( $page, '_wpcm_firstname', true ) );
	}

	public function test_resolve_club_id() {
		$club   = $this->club( 'Admin Resolve' );
		$parent = $this->club( 'Admin Parent' );
		$child  = $this->club( 'Admin Child', array( 'post_parent' => $parent ) );
		$player = self::factory()->post->create( array( 'post_type' => 'wpcm_player' ) );

		$this->assertSame( $club, WPCM_Admin_Post_Types::resolve_club_id( (string) $club ) );
		$this->assertSame( $club, WPCM_Admin_Post_Types::resolve_club_id( get_post( $club )->post_name ) );
		$this->assertSame( $child, WPCM_Admin_Post_Types::resolve_club_id( get_post( $child )->post_name ) );
		$this->assertSame( 0, WPCM_Admin_Post_Types::resolve_club_id( (string) $player ) );
		$this->assertSame( 0, WPCM_Admin_Post_Types::resolve_club_id( 'missing' ) );
	}

	// ---------------------------------------------------------------------
	// wp_insert_post_data
	// ---------------------------------------------------------------------

	public function test_player_title_built_from_names() {
		$this->set_post(
			array(
				'_wpcm_firstname' => 'Bobby',
				'_wpcm_lastname'  => 'Moore',
			)
		);
		$data = $this->types->wp_insert_post_data(
			array(
				'post_type'  => 'wpcm_player',
				'post_title' => 'x',
				'post_name'  => 'x',
			),
			array( 'ID' => 1 )
		);

		$this->assertSame( 'Bobby Moore', $data['post_title'] );
		$this->assertSame( 'bobby-moore', $data['post_name'] );
	}

	public function test_staff_title_untouched_without_names() {
		$data = $this->types->wp_insert_post_data(
			array(
				'post_type'  => 'wpcm_staff',
				'post_title' => 'Keep Me',
				'post_name'  => 'keep-me',
			),
			array( 'ID' => 1 )
		);
		$this->assertSame( 'Keep Me', $data['post_title'] );
	}

	public function test_league_mode_match_title_from_clubs() {
		update_option( 'wpcm_mode', 'league' );
		update_option( 'wpcm_match_clubs_separator', 'v' );
		$home = $this->club( 'Admin Home' );
		$away = $this->club( 'Admin Away' );
		$this->set_post(
			array(
				'wpcm_home_club' => (string) $home,
				'wpcm_away_club' => (string) $away,
			)
		);

		$data = $this->types->wp_insert_post_data(
			array(
				'post_type'  => 'wpcm_match',
				'post_title' => '',
				'post_name'  => '',
			),
			array( 'ID' => 77 )
		);

		$this->assertSame( 'Admin Home v Admin Away', $data['post_title'] );
		$this->assertSame( '77-admin-home-v-admin-away', $data['post_name'] );
	}

	/**
	 * Create a match the way the edit screen does: an auto-draft first, then a save with an
	 * empty title and the club IDs posted as strings.
	 *
	 * @param int $home Home club ID.
	 * @param int $away Away club ID.
	 * @return WP_Post
	 */
	private function publish_match_from_edit_screen( $home, $away ) {
		$match_id = wp_insert_post(
			array(
				'post_type'   => 'wpcm_match',
				'post_title'  => 'Auto Draft',
				'post_status' => 'auto-draft',
			)
		);
		$this->set_post(
			array(
				'wpcm_home_club'     => (string) $home,
				'wpcm_away_club'     => (string) $away,
				'wpcm_match_date'    => '2026-01-10',
				'wpcm_match_kickoff' => '15:00',
			)
		);
		wp_update_post(
			array(
				'ID'          => $match_id,
				'post_title'  => '',
				'post_status' => 'publish',
			)
		);

		return get_post( $match_id );
	}

	/**
	 * @dataProvider match_title_modes_and_formats
	 */
	public function test_new_match_title_uses_club_names_not_slugs( $mode, $format, $expected_title, $expected_slug ) {
		update_option( 'wpcm_mode', $mode );
		update_option( 'wpcm_match_title_format', $format );
		update_option( 'wpcm_match_clubs_separator', 'v' );
		$home = $this->club( "Lantern Park O'Neill", array( 'post_name' => 'lpo' ) );
		$away = $this->club( 'Tanner Street', array( 'post_name' => 'tanner-street-2' ) );

		$match = $this->publish_match_from_edit_screen( $home, $away );

		// The stored title, not get_the_title(), which rebuilds it from the clubs' meta.
		// The apostrophe is texturized in club mode only, where the name comes from get_the_title().
		$this->assertSame( $expected_title, str_replace( '&#8217;', "'", $match->post_title ) );
		$this->assertSame( $match->ID . '-' . $expected_slug, $match->post_name );
	}

	public function match_title_modes_and_formats() {
		$home_first = "Lantern Park O'Neill v Tanner Street";
		$away_first = "Tanner Street v Lantern Park O'Neill";

		return array(
			'league, home first' => array( 'league', '%home% vs %away%', $home_first, 'lantern-park-oneill-v-tanner-street' ),
			'league, away first' => array( 'league', '%away% vs %home%', $away_first, 'tanner-street-v-lantern-park-oneill' ),
			'club, home first'   => array( 'club', '%home% vs %away%', $home_first, 'lantern-park-oneill-v-tanner-street' ),
			'club, away first'   => array( 'club', '%away% vs %home%', $away_first, 'tanner-street-v-lantern-park-oneill' ),
		);
	}

	public function test_match_title_without_clubs_does_not_error() {
		update_option( 'wpcm_mode', 'league' );

		// Missing clubs used to read ->post_name on null.
		$data = $this->types->wp_insert_post_data(
			array(
				'post_type'  => 'wpcm_match',
				'post_title' => '',
				'post_name'  => '',
			),
			array( 'ID' => 78 )
		);

		$this->assertIsString( $data['post_title'] );
	}

	public function test_match_date_and_kickoff_set_post_date_and_future_status() {
		$this->set_post(
			array(
				'wpcm_match_date'    => gmdate( 'Y-m-d', strtotime( '+1 year' ) ),
				'wpcm_match_kickoff' => '15:00',
			)
		);

		$data = $this->types->wp_insert_post_data(
			array(
				'post_type'   => 'wpcm_match',
				'post_title'  => 'Set',
				'post_name'   => 'set',
				'post_status' => 'publish',
			),
			array( 'ID' => 79 )
		);

		$this->assertStringEndsWith( '15:00:00', $data['post_date'] );
		$this->assertSame( 'future', $data['post_status'] );
	}

	// ---------------------------------------------------------------------
	// Columns
	// ---------------------------------------------------------------------

	public function test_club_image_column_outputs_badge_markup() {
		$club = $this->club( 'Admin Badge Club' );
		add_filter(
			'post_thumbnail_html',
			function () {
				return '<img src="https://example.test/badge.png" class="attachment-thumbnail" alt="" />';
			}
		);

		$html = $this->render( 'render_club_columns', $club, 'image' );

		// esc_url() on the <img> markup used to print a broken URL instead of the badge.
		$this->assertStringContainsString( '<img ', $html );
		$this->assertStringContainsString( 'src="https://example.test/badge.png"', $html );
	}

	public function test_club_name_column_marks_default_club() {
		$club = $this->club( 'Admin Default Club' );
		update_option( 'wpcm_default_club', (string) $club );

		$html = $this->render( 'render_club_columns', $club, 'name' );

		// The option is a string and the ID an int, so the label never showed.
		$this->assertStringContainsString( 'list-table-club-default', $html );
		$this->assertStringContainsString( 'wpclubmanager_inline_' . $club, $html );
	}

	public function test_match_dates_column_shows_postponed_over_played() {
		$match = self::factory()->post->create(
			array(
				'post_type'   => 'wpcm_match',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $match, 'wpcm_played', '1' );
		update_post_meta( $match, '_wpcm_postponed', '1' );

		$html = $this->render( 'render_match_columns', $match, 'dates' );

		$this->assertStringContainsString( 'Postponed', $html );
		$this->assertStringNotContainsString( '>Played<', $html );
	}

	public function test_match_dates_column_awaiting_result() {
		$match = self::factory()->post->create(
			array(
				'post_type'   => 'wpcm_match',
				'post_status' => 'publish',
			)
		);
		$html  = $this->render( 'render_match_columns', $match, 'dates' );
		$this->assertStringContainsString( 'Awaiting result', $html );
	}

	public function test_match_name_column_has_inline_data() {
		$match = self::factory()->post->create(
			array(
				'post_type'  => 'wpcm_match',
				'post_title' => 'Admin <b>Match</b>',
			)
		);
		update_post_meta( $match, 'wpcm_referee', '<script>x</script>' );

		$html = $this->render( 'render_match_columns', $match, 'name' );

		$this->assertStringContainsString( 'wpclubmanager_inline_' . $match, $html );
		$this->assertStringNotContainsString( '<script>x', $html );
	}

	public function test_match_inline_data_uses_attendance_class_not_typo() {
		$match = self::factory()->post->create( array( 'post_type' => 'wpcm_match' ) );
		update_post_meta( $match, 'wpcm_attendance', '500' );

		$html = $this->render( 'render_match_columns', $match, 'name' );

		// The class was misspelled "attenance" so the JS never prefilled the field.
		$this->assertStringContainsString( 'class="attendance"', $html );
		$this->assertStringNotContainsString( 'class="attenance"', $html );
		$this->assertMatchesRegularExpression( '/class="attendance"[^>]*>\s*500\s*<\/div>/', $html );
	}

	public function test_match_inline_data_uses_comp_slug_not_name() {
		$match = self::factory()->post->create( array( 'post_type' => 'wpcm_match' ) );
		$comp  = self::factory()->term->create(
			array(
				'taxonomy' => 'wpcm_comp',
				'name'     => 'Premier League',
				'slug'     => 'premier-league',
			)
		);
		wp_set_object_terms( $match, array( $comp ), 'wpcm_comp' );

		$html = $this->render( 'render_match_columns', $match, 'name' );

		// The inline data used ->name instead of ->slug, so the select never matched.
		$this->assertMatchesRegularExpression( '/class="comp"[^>]*>\s*premier-league\s*<\/div>/', $html );
		$this->assertStringNotContainsString( 'Premier League', $html );
	}

	/**
	 * Quick edit without touching anything: the JS selects the option matching the inline data
	 * and the form posts that option back.
	 *
	 * @dataProvider match_taxonomies_and_term_names
	 */
	public function test_untouched_quick_edit_keeps_match_terms( $taxonomy, $class, $name ) {
		$this->login_as( 'administrator' );
		$match = self::factory()->post->create( array( 'post_type' => 'wpcm_match' ) );
		// Create the terms the way the Competitions, Seasons, Teams and Venues screens do,
		// leaving WordPress to make the slug. The match uses the second one.
		wp_insert_term( 'Admin First Term', $taxonomy );
		$term = wp_insert_term( $name, $taxonomy );
		wp_set_post_terms( $match, $term['term_id'], $taxonomy );
		$count = (int) wp_count_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false ) );

		$html = $this->render( 'render_match_columns', $match, 'name' );
		$this->assertSame( 1, preg_match( '/<div class="' . $class . '">([^<]+)<\/div>/', $html, $inline ) );

		ob_start();
		$this->types->quick_edit( 'name', 'wpcm_match' );
		$form = ob_get_clean();
		$this->assertSame( 1, preg_match( '/<select[^>]*name="' . $taxonomy . '".*?<\/select>/s', $form, $select ) );
		$this->assertStringContainsString( '<option value="' . $inline[1] . '">', $select[0] );

		$this->quick_edit( $match, array( $taxonomy => $inline[1] ) );

		$this->assertSame( array( $term['term_id'] ), wp_get_object_terms( $match, $taxonomy, array( 'fields' => 'ids' ) ) );
		$this->assertSame( $count, (int) wp_count_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false ) ), 'Saving does not create a term.' );
	}

	public function match_taxonomies_and_term_names() {
		$taxonomies = array(
			'wpcm_comp'   => 'comp',
			'wpcm_season' => 'season',
			'wpcm_team'   => 'team',
			'wpcm_venue'  => 'venue',
		);
		// WordPress stores non-Latin slugs percent-encoded, such as %d0%ba%d1%83.
		$names = array(
			'latin'               => 'Second Term',
			'number'              => '2025',
			'cyrillic'            => 'Кубок',
			'cyrillic and number' => 'Сезон 2025',
			'greek and latin'     => 'Κύπελλο Cup',
		);

		$cases = array();
		foreach ( $taxonomies as $taxonomy => $class ) {
			foreach ( $names as $label => $name ) {
				$cases[ $taxonomy . ', ' . $label ] = array( $taxonomy, $class, $name );
			}
		}
		return $cases;
	}

	public function test_quick_edit_changes_match_term_to_non_latin_term() {
		$this->login_as( 'administrator' );
		$match = self::factory()->post->create( array( 'post_type' => 'wpcm_match' ) );
		$old   = wp_insert_term( 'Admin League', 'wpcm_comp' );
		$new   = wp_insert_term( 'Кубок', 'wpcm_comp' );
		wp_set_post_terms( $match, $old['term_id'], 'wpcm_comp' );

		$this->quick_edit( $match, array( 'wpcm_comp' => get_term( $new['term_id'] )->slug ) );

		$this->assertSame( array( $new['term_id'] ), wp_get_object_terms( $match, 'wpcm_comp', array( 'fields' => 'ids' ) ) );
	}

	/**
	 * @dataProvider match_term_values_that_change_nothing
	 */
	public function test_quick_edit_leaves_match_terms_without_a_valid_choice( $data ) {
		$this->login_as( 'administrator' );
		$match = self::factory()->post->create( array( 'post_type' => 'wpcm_match' ) );
		$comp  = wp_insert_term( 'Admin League', 'wpcm_comp' );
		wp_set_post_terms( $match, $comp['term_id'], 'wpcm_comp' );

		$this->quick_edit( $match, $data );

		$this->assertSame( array( $comp['term_id'] ), wp_get_object_terms( $match, 'wpcm_comp', array( 'fields' => 'ids' ) ) );
		$this->assertFalse( get_term_by( 'slug', 'deleted-comp', 'wpcm_comp' ) );
	}

	public function match_term_values_that_change_nothing() {
		return array(
			'not in the request' => array( array() ),
			'No Change'          => array( array( 'wpcm_comp' => '' ) ),
			'deleted meanwhile'  => array( array( 'wpcm_comp' => 'deleted-comp' ) ),
		);
	}

	public function test_other_columns_render() {
		$club   = $this->club( 'Admin Cols' );
		$player = self::factory()->post->create( array( 'post_type' => 'wpcm_player' ) );
		$staff  = self::factory()->post->create( array( 'post_type' => 'wpcm_staff' ) );
		$roster = self::factory()->post->create( array( 'post_type' => 'wpcm_roster' ) );
		$table  = self::factory()->post->create( array( 'post_type' => 'wpcm_table' ) );
		$match  = self::factory()->post->create( array( 'post_type' => 'wpcm_match' ) );

		foreach ( array_keys( $this->types->club_columns( array() ) ) as $column ) {
			$this->render( 'render_club_columns', $club, $column );
		}
		foreach ( array_keys( $this->types->player_columns( array() ) ) as $column ) {
			$this->render( 'render_player_columns', $player, $column );
		}
		foreach ( array_keys( $this->types->staff_columns( array() ) ) as $column ) {
			$this->render( 'render_staff_columns', $staff, $column );
		}
		foreach ( array_keys( $this->types->roster_columns( array() ) ) as $column ) {
			$this->render( 'render_roster_columns', $roster, $column );
		}
		foreach ( array_keys( $this->types->table_columns( array() ) ) as $column ) {
			$this->render( 'render_table_columns', $table, $column );
		}
		foreach ( array_keys( $this->types->match_columns( array() ) ) as $column ) {
			$this->render( 'render_match_columns', $match, $column );
		}

		$this->assertTrue( true, 'Every column renders without a PHP notice.' );
	}

	public function test_column_and_list_table_filters() {
		$this->assertArrayHasKey( 'score', $this->types->match_columns( array() ) );
		$this->assertNotEmpty( $this->types->match_sortable_columns( array() ) );
		$this->assertSame( 'name', $this->types->list_table_primary_column( 'title', 'edit-wpcm_player' ) );
		$this->assertSame( 'title', $this->types->list_table_primary_column( 'title', 'edit-post' ) );

		$club    = get_post( $this->club( 'Admin Row' ) );
		$actions = $this->types->row_actions( array( 'edit' => 'Edit' ), $club );
		$this->assertSame( 'ID: ' . $club->ID, $actions['id'] );
		$page = get_post( self::factory()->post->create( array( 'post_type' => 'page' ) ) );
		$this->assertSame( array( 'edit' => 'Edit' ), $this->types->row_actions( array( 'edit' => 'Edit' ), $page ) );

		$modes = $this->types->disable_view_mode_options(
			array(
				'post'       => 'post',
				'wpcm_match' => 'wpcm_match',
			)
		);
		$this->assertSame( array( 'post' => 'post' ), $modes );
	}

	public function test_post_updated_messages_cover_plugin_types() {
		$GLOBALS['post'] = get_post( $this->club( 'Admin Msg' ) );
		$messages        = $this->types->post_updated_messages( array() );

		foreach ( array( 'wpcm_club', 'wpcm_player', 'wpcm_staff', 'wpcm_match' ) as $type ) {
			$this->assertArrayHasKey( $type, $messages );
		}
	}

	// ---------------------------------------------------------------------
	// Strings
	// ---------------------------------------------------------------------

	public function test_enter_title_here_for_tables_and_sponsors() {
		$table   = (object) array( 'post_type' => 'wpcm_table' );
		$sponsor = (object) array( 'post_type' => 'wpcm_sponsor' );
		$post    = (object) array( 'post_type' => 'post' );

		// The post type names were written with hyphens, so these never matched.
		$this->assertSame( 'Enter table name', $this->types->enter_title_here( 'Add title', $table ) );
		$this->assertSame( 'Enter sponsor name', $this->types->enter_title_here( 'Add title', $sponsor ) );
		$this->assertSame( 'Add title', $this->types->enter_title_here( 'Add title', $post ) );
	}

	public function test_thumbnail_box_strings_use_post_id() {
		$player = self::factory()->post->create( array( 'post_type' => 'wpcm_player' ) );
		$html   = '<a>Set featured image</a> <a>Remove featured image</a>';

		$this->assertSame( '<a>Set player image</a> <a>Remove player image</a>', $this->types->custom_admin_post_thumbnail_html( $html, $player ) );
		$this->assertSame( $html, $this->types->custom_admin_post_thumbnail_html( $html ) );
	}

	public function test_media_view_strings() {
		$strings = $this->types->media_view_strings( array(), get_post( $this->club( 'Admin Media' ) ) );
		$this->assertSame( 'Set club badge', $strings['setFeaturedImage'] );
		$this->assertSame( array(), $this->types->media_view_strings( array(), null ) );
	}

	public function test_publish_box_date_label_on_player_screen() {
		set_current_screen( 'edit-wpcm_player' );
		$GLOBALS['typenow'] = 'wpcm_player';

		// Modern WordPress uses "%s" placeholders, which were not matched.
		$this->assertSame( 'Joined on: %s', $this->types->text_replace( 'Published on: %s', 'Published on: %s', 'default' ) );
		$this->assertSame( 'Joins on: %s', $this->types->text_replace( 'Scheduled for: %s', 'Scheduled for: %s', 'default' ) );
		$this->assertSame( 'Other', $this->types->text_replace( 'Other', 'Other', 'default' ) );

		$GLOBALS['typenow'] = 'post';
		$this->assertSame( 'Published on: %s', $this->types->text_replace( 'Published on: %s', 'Published on: %s', 'default' ) );
	}

	public function test_quick_edit_form_renders_for_each_type() {
		ob_start();
		foreach ( array( 'wpcm_match', 'wpcm_club', 'wpcm_player', 'wpcm_staff' ) as $type ) {
			$this->types->quick_edit( 'name', $type );
		}
		$html = ob_get_clean();

		$this->assertGreaterThanOrEqual( 4, substr_count( $html, 'wpclubmanager_quick_edit_nonce' ) );
	}

	public function test_filter_dropdowns_on_match_list() {
		global $typenow, $wp_query;
		$season = self::factory()->term->create(
			array(
				'taxonomy' => 'wpcm_season',
				'name'     => 'Admin Filter Season',
			)
		);
		// The dropdown only lists terms that have a position.
		update_term_meta( $season, 'tax_position', 1 );
		$this->set_get( array( 'wpcm_season' => 'admin-filter-season' ) );
		$typenow  = 'wpcm_match';
		$wp_query = new WP_Query();

		ob_start();
		$this->types->request_filter_dropdowns();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'name="wpcm_season"', $html );
		$this->assertMatchesRegularExpression( '/value="admin-filter-season"[^>]*selected/', $html );
	}

	private function filter_dropdowns( $post_type ) {
		$GLOBALS['typenow'] = $post_type;

		ob_start();
		$this->types->request_filter_dropdowns();
		return ob_get_clean();
	}

	/**
	 * The slugs a browser would submit for one filter: the options marked as selected.
	 */
	private function selected_filter_options( $html, $taxonomy ) {
		$this->assertSame( 1, preg_match( '/<select[^>]*name="' . $taxonomy . '".*?<\/select>/s', $html, $select ), "The $taxonomy filter is shown once." );
		preg_match_all( '/<option value="([^"]*)"[^>]*selected/', $select[0], $options );
		return $options[1];
	}

	/**
	 * @dataProvider filter_lists_and_term_names
	 */
	public function test_filter_dropdowns_keep_the_chosen_terms( $post_type, $mode, $taxonomies, $name ) {
		update_option( 'wpcm_mode', $mode );
		$slugs = array();
		foreach ( $taxonomies as $taxonomy ) {
			// As the term screens do, leaving WordPress to make the slug.
			wp_insert_term( 'Admin First Term', $taxonomy );
			$term               = wp_insert_term( $name, $taxonomy );
			$slugs[ $taxonomy ] = get_term( $term['term_id'] )->slug;
		}

		// The filter form submits the option's value, which is the stored slug.
		$this->set_get( $slugs );
		$html = $this->filter_dropdowns( $post_type );
		foreach ( $slugs as $taxonomy => $slug ) {
			$this->assertSame( array( $slug ), $this->selected_filter_options( $html, $taxonomy ), "$taxonomy from the filter form" );
		}

		// A link with the stored slug in it reaches PHP already decoded.
		$this->set_get( array_map( 'urldecode', $slugs ) );
		$html = $this->filter_dropdowns( $post_type );
		foreach ( $slugs as $taxonomy => $slug ) {
			$this->assertSame( array( $slug ), $this->selected_filter_options( $html, $taxonomy ), "$taxonomy from a link" );
		}
	}

	public function filter_lists_and_term_names() {
		$lists = array(
			'matches, club mode'   => array( 'wpcm_match', 'club', array( 'wpcm_comp', 'wpcm_season', 'wpcm_team' ) ),
			'matches, league mode' => array( 'wpcm_match', 'league', array( 'wpcm_comp', 'wpcm_season' ) ),
			'clubs'                => array( 'wpcm_club', 'league', array( 'wpcm_comp', 'wpcm_season' ) ),
			'players, club mode'   => array( 'wpcm_player', 'club', array( 'wpcm_position', 'wpcm_team', 'wpcm_season' ) ),
			'players, league mode' => array( 'wpcm_player', 'league', array( 'wpcm_position', 'wpcm_season' ) ),
			'rosters'              => array( 'wpcm_roster', 'club', array( 'wpcm_season', 'wpcm_team' ) ),
			'tables, club mode'    => array( 'wpcm_table', 'club', array( 'wpcm_comp', 'wpcm_season', 'wpcm_team' ) ),
			'tables, league mode'  => array( 'wpcm_table', 'league', array( 'wpcm_comp', 'wpcm_season' ) ),
		);
		$names = array(
			'latin'               => 'Second Term',
			'number'              => '2025',
			'cyrillic'            => 'Кубок',
			'cyrillic and number' => 'Сезон 2025',
			'greek and latin'     => 'Κύπελλο Cup',
		);

		$cases = array();
		foreach ( $lists as $list => $args ) {
			foreach ( $names as $label => $name ) {
				$cases[ $list . ', ' . $label ] = array_merge( $args, array( $name ) );
			}
		}
		return $cases;
	}

	/**
	 * @dataProvider filter_values_that_select_nothing
	 */
	public function test_filter_dropdowns_show_all_without_a_valid_choice( $get ) {
		wp_insert_term( 'Кубок', 'wpcm_comp' );
		$this->set_get( $get );

		$this->assertSame( array(), $this->selected_filter_options( $this->filter_dropdowns( 'wpcm_match' ), 'wpcm_comp' ) );
	}

	public function filter_values_that_select_nothing() {
		return array(
			'not in the request' => array( array() ),
			'show all'           => array( array( 'wpcm_comp' => '0' ) ),
			'empty'              => array( array( 'wpcm_comp' => '' ) ),
			'array'              => array( array( 'wpcm_comp' => array( 'x' ) ) ),
			'unknown term'       => array( array( 'wpcm_comp' => 'Сезон' ) ),
		);
	}
}

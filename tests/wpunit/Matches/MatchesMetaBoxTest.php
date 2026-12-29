<?php
/**
 * Tests for the match edit screen meta boxes: output() and save().
 */

require_once __DIR__ . '/MatchesTestCase.php';

class MatchesMetaBoxTest extends MatchesTestCase {

	/** @var int */
	private $home;

	/** @var int */
	private $away;

	/** @var int */
	private $match;

	public function _setUp() {
		parent::_setUp();

		$GLOBALS['thepostid'] = null;
		require_once WPCM()->plugin_path() . '/includes/admin/wpcm-meta-box-functions.php';

		$this->home  = $this->create_club( 'Home Town' );
		$this->away  = $this->create_club( 'Away Rovers' );
		$this->match = $this->create_match( $this->home, $this->away );
		update_option( 'wpcm_default_club', (string) $this->home );
	}

	public function _tearDown() {
		$GLOBALS['thepostid'] = null;
		parent::_tearDown();
	}

	/**
	 * Render a meta box output() for the match.
	 *
	 * @param string $class Meta box class.
	 * @param int    $id    Post ID, defaults to the shared match.
	 *
	 * @return string
	 */
	private function render_box( $class, $id = null ) {
		global $post;
		$post = get_post( $id ? $id : $this->match ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $post );
		$GLOBALS['thepostid'] = null;

		$html = $this->capture( array( $class, 'output' ), array( $post ) );
		wp_reset_postdata();

		return $html;
	}

	/**
	 * Post fields and run a save handler.
	 *
	 * @param string $class  Meta box class.
	 * @param array  $fields Posted fields.
	 * @param int    $id     Post ID.
	 */
	private function save_box( $class, $fields, $id = null ) {
		$id = $id ? $id : $this->match;
		$this->set_meta_box_request( $fields );
		call_user_func( array( $class, 'save' ), $id, get_post( $id ) );
	}

	// -----------------------------------------------------------------------
	// Match Details
	// -----------------------------------------------------------------------

	public function test_details_output_renders_fields() {
		$comp   = $this->create_term( 'League', 'wpcm_comp' );
		$season = $this->create_term( '2024', 'wpcm_season' );
		// The dropdowns only list terms that have a tax_position (set by the admin term screens).
		update_term_meta( $comp, 'tax_position', 1 );
		update_term_meta( $season, 'tax_position', 1 );
		wp_set_object_terms( $this->match, array( $comp ), 'wpcm_comp' );
		wp_set_object_terms( $this->match, array( $season ), 'wpcm_season' );
		update_post_meta( $this->match, 'wpcm_comp_status', 'Round <3>' );
		update_post_meta( $this->match, 'wpcm_neutral', '1' );
		update_option( 'wpcm_results_show_attendance', 'yes' );
		update_option( 'wpcm_results_show_referee', 'yes' );

		$html = $this->render_box( 'WPCM_Meta_Box_Match_Details' );

		$this->assertStringContainsString( 'name="wpclubmanager_meta_nonce"', $html );
		$this->assertStringContainsString( 'value="2024-03-02"', $html );
		$this->assertStringContainsString( 'value="15:00"', $html );
		$this->assertMatchesRegularExpression( '/<option class="level-0" value="' . $comp . '" selected/', $html );
		$this->assertStringContainsString( 'value="Round &lt;3&gt;"', $html );
		$this->assertMatchesRegularExpression( '/id="wpcm_neutral" value="1"\s+checked/', $html );
		$this->assertStringContainsString( 'id="wpcm_attendance"', $html );
		$this->assertStringContainsString( 'id="wpcm_referee"', $html );
		$this->assertStringContainsString( 'id="wpcm_friendly"', $html );
	}

	public function test_details_output_uses_referee_list_as_select() {
		update_option( 'wpcm_results_show_referee', 'yes' );
		update_option( 'wpcm_referee_list', array( 'Mike Dean', 'Howard Webb' ) );
		update_post_meta( $this->match, 'wpcm_referee', 'Howard Webb' );

		$html = $this->render_box( 'WPCM_Meta_Box_Match_Details' );

		$this->assertStringContainsString( '<select name=\'wpcm_referee\'', $html );
		$this->assertStringContainsString( '<option value="Howard Webb" selected>', $html );
	}

	/**
	 * The importer saves referees without adding them to the list. The select
	 * must still show the saved name, or saving the match clears it.
	 */
	public function test_details_output_keeps_a_referee_missing_from_the_list() {
		update_option( 'wpcm_results_show_referee', 'yes' );
		update_option( 'wpcm_referee_list', array( 'Mike Dean', 'Howard Webb' ) );
		update_post_meta( $this->match, 'wpcm_referee', 'Bill Jones' );

		$html = $this->render_box( 'WPCM_Meta_Box_Match_Details' );

		$this->assertStringContainsString( '<option value="Bill Jones" selected>', $html );
		$this->assertStringNotContainsString( '<option value="" selected>', $html );
	}

	/**
	 * The edit screen saves a friendly as yes, quick edit as 1. Both must tick the box,
	 * or saving the match clears the flag.
	 *
	 * @dataProvider friendly_values
	 */
	public function test_details_output_ticks_friendly_for_every_stored_value( $stored, $ticked ) {
		update_post_meta( $this->match, 'wpcm_friendly', $stored );

		$html = $this->render_box( 'WPCM_Meta_Box_Match_Details' );

		$this->assertSame( 1, preg_match( '/<input type="checkbox"[^>]*name="wpcm_friendly"[^>]*>/', $html, $input ) );
		$this->assertStringContainsString( 'value="yes"', $input[0] );
		$this->assertSame( $ticked, (bool) preg_match( "/checked=['\"]checked['\"]/", $input[0] ) );
	}

	public static function friendly_values() {
		return array(
			'edit screen' => array( 'yes', true ),
			'quick edit'  => array( '1', true ),
			'competitive' => array( '', false ),
		);
	}

	public function test_details_output_new_match_uses_default_time_and_club_venue() {
		update_option( 'wpcm_match_time', '19:45' );
		$venue = $this->create_term( 'Home Ground', 'wpcm_venue' );
		wp_set_object_terms( $this->home, array( $venue ), 'wpcm_venue' );
		$draft = $this->create_match( null, null, array( 'post_status' => 'draft' ) );

		$html = $this->render_box( 'WPCM_Meta_Box_Match_Details', $draft );

		$this->assertStringContainsString( 'value="19:45"', $html );
		$this->assertMatchesRegularExpression( '/value="' . $venue . '" selected/', $html );
	}

	public function test_details_output_hides_team_outside_club_mode() {
		update_option( 'wpcm_mode', 'league' );

		$this->assertStringNotContainsString( 'name="wpcm_match_team"', $this->render_box( 'WPCM_Meta_Box_Match_Details' ) );
	}

	public function test_details_save_stores_everything() {
		$comp   = $this->create_term( 'League', 'wpcm_comp' );
		$season = $this->create_term( '2024', 'wpcm_season' );
		$team   = $this->create_term( 'First Team', 'wpcm_team' );
		$venue  = $this->create_term( 'The Ground', 'wpcm_venue' );

		$this->save_box( 'WPCM_Meta_Box_Match_Details', array(
			'wpcm_match_date'    => '2024-05-01',
			'wpcm_match_kickoff' => '19:45',
			'wpcm_comp'          => (string) $comp,
			'wpcm_season'        => (string) $season,
			'wpcm_match_team'    => (string) $team,
			'wpcm_venue'         => (string) $venue,
			'wpcm_comp_status'   => 'Final <b>',
			'wpcm_neutral'       => '1',
			'wpcm_referee'       => "Mike O'Dean",
			'wpcm_attendance'    => '31,423',
			'wpcm_friendly'      => '1',
		) );

		$this->assertSame( '2024-05-01 19:45:00', get_post_meta( $this->match, '_wpcm_match_datetime', true ) );
		$this->assertSame( array( $comp ), wp_get_object_terms( $this->match, 'wpcm_comp', array( 'fields' => 'ids' ) ) );
		$this->assertSame( array( $season ), wp_get_object_terms( $this->match, 'wpcm_season', array( 'fields' => 'ids' ) ) );
		$this->assertSame( array( $team ), wp_get_object_terms( $this->match, 'wpcm_team', array( 'fields' => 'ids' ) ) );
		$this->assertSame( array( $venue ), wp_get_object_terms( $this->match, 'wpcm_venue', array( 'fields' => 'ids' ) ) );
		$this->assertSame( 'Final', get_post_meta( $this->match, 'wpcm_comp_status', true ) );
		$this->assertSame( '1', get_post_meta( $this->match, 'wpcm_neutral', true ) );
		$this->assertSame( "Mike O'Dean", get_post_meta( $this->match, 'wpcm_referee', true ) );
		$this->assertContains( "Mike O'Dean", get_option( 'wpcm_referee_list' ) );
		$this->assertSame( '31,423', get_post_meta( $this->match, 'wpcm_attendance', true ) );
		$this->assertSame( '1', get_post_meta( $this->match, 'wpcm_friendly', true ) );
	}

	public function test_details_save_does_not_duplicate_referee_in_list() {
		update_option( 'wpcm_referee_list', array( 'Mike Dean' ) );

		$this->save_box( 'WPCM_Meta_Box_Match_Details', array( 'wpcm_referee' => 'Mike Dean' ) );

		$this->assertSame( array( 'Mike Dean' ), get_option( 'wpcm_referee_list' ) );
	}

	public function test_details_save_with_corrupt_referee_list_does_not_fatal() {
		update_option( 'wpcm_referee_list', '' );

		$this->save_box( 'WPCM_Meta_Box_Match_Details', array( 'wpcm_referee' => 'Mike Dean' ) );

		$this->assertSame( array( 'Mike Dean' ), get_option( 'wpcm_referee_list' ) );
	}

	public function test_details_save_venue_none_removes_venue() {
		$venue = $this->create_term( 'The Ground', 'wpcm_venue' );
		wp_set_object_terms( $this->match, array( $venue ), 'wpcm_venue' );

		$this->save_box( 'WPCM_Meta_Box_Match_Details', array( 'wpcm_venue' => '-1' ) );

		$this->assertSame( array(), wp_get_object_terms( $this->match, 'wpcm_venue', array( 'fields' => 'ids' ) ) );
	}

	public function test_details_save_unticking_friendly_clears_it() {
		update_post_meta( $this->match, 'wpcm_friendly', '1' );

		$this->save_box( 'WPCM_Meta_Box_Match_Details', array() );

		$this->assertSame( '', get_post_meta( $this->match, 'wpcm_friendly', true ) );
	}

	public function test_details_save_unticking_neutral_clears_it() {
		update_post_meta( $this->match, 'wpcm_neutral', '1' );

		// An unticked checkbox is not submitted.
		$this->save_box( 'WPCM_Meta_Box_Match_Details', array( 'wpcm_match_date' => '2024-03-02' ) );

		$this->assertEmpty( get_post_meta( $this->match, 'wpcm_neutral', true ) );
	}

	public function test_details_save_clearing_round_attendance_and_referee_clears_them() {
		update_post_meta( $this->match, 'wpcm_comp_status', 'Round 1' );
		update_post_meta( $this->match, 'wpcm_attendance', '500' );
		update_post_meta( $this->match, 'wpcm_referee', 'Mike Dean' );

		$this->save_box( 'WPCM_Meta_Box_Match_Details', array(
			'wpcm_comp_status' => '',
			'wpcm_attendance'  => '',
			'wpcm_referee'     => '',
		) );

		$this->assertSame( '', get_post_meta( $this->match, 'wpcm_comp_status', true ) );
		$this->assertSame( '', get_post_meta( $this->match, 'wpcm_attendance', true ) );
		$this->assertSame( '', get_post_meta( $this->match, 'wpcm_referee', true ) );
	}

	public function test_details_save_leaves_fields_alone_when_not_submitted() {
		// Fields hidden by settings (attendance, referee) are not posted at all.
		update_post_meta( $this->match, 'wpcm_attendance', '500' );
		update_post_meta( $this->match, 'wpcm_referee', 'Mike Dean' );

		$this->save_box( 'WPCM_Meta_Box_Match_Details', array( 'wpcm_comp_status' => 'Round 2' ) );

		$this->assertSame( '500', get_post_meta( $this->match, 'wpcm_attendance', true ) );
		$this->assertSame( 'Mike Dean', get_post_meta( $this->match, 'wpcm_referee', true ) );
	}

	public function test_details_save_fires_after_save_action() {
		$fired = 0;
		add_action( 'wpclubmanager_after_admin_match_save', function () use ( &$fired ) {
			++$fired;
		} );

		$this->save_box( 'WPCM_Meta_Box_Match_Details', array() );

		$this->assertSame( 1, $fired );
	}

	public function test_details_save_rejects_bad_nonce() {
		$this->set_meta_box_request( array( 'wpcm_comp_status' => 'Hacked' ) );
		$_REQUEST['wpclubmanager_meta_nonce'] = 'bad';

		$this->expectException( WPDieException::class );
		WPCM_Meta_Box_Match_Details::save( $this->match, get_post( $this->match ) );
	}

	// -----------------------------------------------------------------------
	// Match Fixture
	// -----------------------------------------------------------------------

	public function test_fixture_output_selects_clubs() {
		$html = $this->render_box( 'WPCM_Meta_Box_Match_Fixture' );

		$this->assertMatchesRegularExpression( '/<select[^>]*name="wpcm_home_club"/', $html );
		$this->assertMatchesRegularExpression( '/value="' . $this->home . '" selected/', $html );
		$this->assertMatchesRegularExpression( '/value="' . $this->away . '" selected/', $html );
	}

	public function test_fixture_output_hides_away_for_individual_sport() {
		$this->register_individual_sport();

		$html = $this->render_box( 'WPCM_Meta_Box_Match_Fixture' );

		$this->assertStringContainsString( 'name="wpcm_home_club"', $html );
		$this->assertStringNotContainsString( 'name="wpcm_away_club"', $html );
	}

	public function test_fixture_save_stores_clubs_and_tags_clubs_with_comp_and_season() {
		$comp   = $this->create_term( 'League', 'wpcm_comp' );
		$season = $this->create_term( '2024', 'wpcm_season' );
		$new    = $this->create_match( null, null );

		$this->save_box( 'WPCM_Meta_Box_Match_Fixture', array(
			'wpcm_home_club' => (string) $this->away,
			'wpcm_away_club' => (string) $this->home,
			'wpcm_comp'      => (string) $comp,
			'wpcm_season'    => (string) $season,
		), $new );

		$this->assertSame( (string) $this->away, get_post_meta( $new, 'wpcm_home_club', true ) );
		$this->assertSame( (string) $this->home, get_post_meta( $new, 'wpcm_away_club', true ) );
		$this->assertSame( array( $comp ), wp_get_object_terms( $this->home, 'wpcm_comp', array( 'fields' => 'ids' ) ) );
		$this->assertSame( array( $season ), wp_get_object_terms( $this->away, 'wpcm_season', array( 'fields' => 'ids' ) ) );
	}

	public function test_fixture_save_individual_sport_ignores_away() {
		$this->register_individual_sport();
		$new = $this->create_match( null, null );

		$this->save_box( 'WPCM_Meta_Box_Match_Fixture', array(
			'wpcm_home_club' => (string) $this->home,
			'wpcm_away_club' => (string) $this->away,
		), $new );

		$this->assertSame( '', get_post_meta( $new, 'wpcm_away_club', true ) );
	}

	public function test_fixture_save_choose_club_does_not_tag_object_zero() {
		global $wpdb;
		$comp = $this->create_term( 'League', 'wpcm_comp' );

		$this->save_box( 'WPCM_Meta_Box_Match_Fixture', array(
			'wpcm_home_club' => '',
			'wpcm_away_club' => (string) $this->away,
			'wpcm_comp'      => (string) $comp,
		) );

		$this->assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->term_relationships} WHERE object_id = 0" ) );
		$this->assertEmpty( get_post_meta( $this->match, 'wpcm_home_club', true ) );
	}

	// -----------------------------------------------------------------------
	// Match Result
	// -----------------------------------------------------------------------

	public function sports_provider() {
		return array(
			array( 'soccer' ),
			array( 'rugby' ),
			array( 'gaelic' ),
			array( 'cricket' ),
			array( 'hockey' ),
			array( 'handball' ),
			array( 'volleyball' ),
			array( 'baseball' ),
			array( 'basketball' ),
			array( 'football' ),
			array( 'floorball' ),
			array( 'netball' ),
		);
	}

	/**
	 * @dataProvider sports_provider
	 */
	public function test_result_output_renders_for_every_sport( $sport ) {
		update_option( 'wpcm_sport', $sport );

		update_option( 'wpcm_match_box_scores', 'yes' );
		$html = $this->render_box( 'WPCM_Meta_Box_Match_Result' );
		$this->assertStringContainsString( 'name="wpcm_played"', $html );

		update_option( 'wpcm_match_box_scores', 'no' );
		$html = $this->render_box( 'WPCM_Meta_Box_Match_Result' );
		$this->assertStringContainsString( '_wpcm_walkover', $html );
	}

	public function test_result_output_shows_saved_scores() {
		update_post_meta( $this->match, 'wpcm_played', '1' );
		update_post_meta( $this->match, 'wpcm_goals', array(
			'q1'    => array(
				'home' => '1',
				'away' => '0',
			),
			'total' => array(
				'home' => '3',
				'away' => '2',
			),
		) );
		update_post_meta( $this->match, 'wpcm_shootout', '1' );
		update_post_meta( $this->match, '_wpcm_shootout_score', array(
			'home' => '5',
			'away' => '4',
		) );
		update_option( 'wpcm_match_box_scores', 'yes' );

		$html = $this->render_box( 'WPCM_Meta_Box_Match_Result' );

		$this->assertMatchesRegularExpression( '/id="wpcm_played"\s+value="1"\s+checked/', $html );
		$this->assertMatchesRegularExpression( '/id="wpcm_goals_q1_home"\s+value="1"/', $html );
		$this->assertMatchesRegularExpression( '/id="wpcm_goals_total_home"\s+value="3"/', $html );
		$this->assertMatchesRegularExpression( '/id="wpcm_shootout_away"\s+value="4"/', $html );
	}

	public function test_result_save_soccer_score_with_extra_time_and_penalties() {
		$this->save_box( 'WPCM_Meta_Box_Match_Result', array(
			'wpcm_played'         => '1',
			'wpcm_goals'          => array(
				'q1'    => array(
					'home' => '0',
					'away' => '1',
				),
				'total' => array(
					'home' => '2',
					'away' => '2',
				),
			),
			'wpcm_overtime'       => '1',
			'wpcm_shootout'       => '1',
			'wpcm_shootout_score' => array(
				'home' => '4',
				'away' => '3',
			),
		) );

		$this->assertSame( '1', get_post_meta( $this->match, 'wpcm_played', true ) );
		$this->assertSame( '2', get_post_meta( $this->match, 'wpcm_home_goals', true ) );
		$this->assertSame( '2', get_post_meta( $this->match, 'wpcm_away_goals', true ) );
		$this->assertSame( '1', maybe_unserialize( get_post_meta( $this->match, 'wpcm_goals', true ) )['q1']['away'] );
		$this->assertSame( '1', get_post_meta( $this->match, 'wpcm_overtime', true ) );
		$this->assertSame( '1', get_post_meta( $this->match, 'wpcm_shootout', true ) );
		$this->assertSame( '4', get_post_meta( $this->match, '_wpcm_home_shootout_goals', true ) );
		$this->assertSame( '3', get_post_meta( $this->match, '_wpcm_away_shootout_goals', true ) );
		$this->assertSame( 'win', wpcm_get_match_outcome( $this->match ) );
	}

	public function test_result_save_unticking_clears_flags_and_shootout() {
		update_post_meta( $this->match, 'wpcm_played', '1' );
		update_post_meta( $this->match, '_wpcm_postponed', '1' );
		update_post_meta( $this->match, 'wpcm_overtime', '1' );
		update_post_meta( $this->match, 'wpcm_shootout', '1' );
		update_post_meta( $this->match, '_wpcm_home_shootout_goals', '4' );

		$this->save_box( 'WPCM_Meta_Box_Match_Result', array(
			'wpcm_goals' => array(
				'total' => array(
					'home' => '0',
					'away' => '0',
				),
			),
		) );

		$this->assertSame( '', get_post_meta( $this->match, 'wpcm_played', true ) );
		$this->assertSame( '', get_post_meta( $this->match, '_wpcm_postponed', true ) );
		$this->assertSame( '', get_post_meta( $this->match, 'wpcm_overtime', true ) );
		$this->assertSame( '', get_post_meta( $this->match, 'wpcm_shootout', true ) );
		$this->assertSame( '', get_post_meta( $this->match, '_wpcm_home_shootout_goals', true ) );
	}

	public function test_result_save_walkover() {
		$this->save_box( 'WPCM_Meta_Box_Match_Result', array(
			'_wpcm_postponed' => '1',
			'_wpcm_walkover'  => 'away_win',
		) );

		$this->assertSame( 'away_win', get_post_meta( $this->match, '_wpcm_walkover', true ) );
		$this->assertSame( 'loss', wpcm_get_match_outcome( $this->match ) );
	}

	public function test_result_save_walkover_can_be_reset_to_be_rescheduled() {
		update_post_meta( $this->match, '_wpcm_postponed', '1' );
		update_post_meta( $this->match, '_wpcm_walkover', 'home_win' );

		// "To be rescheduled" is the empty option.
		$this->save_box( 'WPCM_Meta_Box_Match_Result', array(
			'_wpcm_postponed' => '1',
			'_wpcm_walkover'  => '',
		) );

		$this->assertSame( '', get_post_meta( $this->match, '_wpcm_walkover', true ) );
		$this->assertSame( 'postponed', wpcm_get_match_outcome( $this->match ) );
	}

	/**
	 * Unticking Postponed only hides the walkover select, so the browser still submits it.
	 */
	public function test_result_save_unticking_postponed_clears_the_walkover() {
		$this->save_box( 'WPCM_Meta_Box_Match_Result', array(
			'_wpcm_postponed' => '1',
			'_wpcm_walkover'  => 'home_win',
		) );
		$this->assertSame( 'home_win', get_post_meta( $this->match, '_wpcm_walkover', true ) );

		$this->save_box( 'WPCM_Meta_Box_Match_Result', array(
			'wpcm_played'    => '1',
			'_wpcm_walkover' => 'home_win',
			'wpcm_goals'     => array(
				'total' => array(
					'home' => '1',
					'away' => '2',
				),
			),
		) );

		$this->assertSame( '', get_post_meta( $this->match, '_wpcm_postponed', true ) );
		$this->assertSame( '', get_post_meta( $this->match, '_wpcm_walkover', true ) );
		$this->assertSame( 'loss', wpcm_get_match_outcome( $this->match ) );
		$this->assertSame( 1, wpcm_head_to_head_count( array( get_post( $this->match ) ) )['losses'] );
	}

	/**
	 * A request without the walkover select must not clear it.
	 */
	public function test_result_save_keeps_the_walkover_when_it_was_not_submitted() {
		update_post_meta( $this->match, '_wpcm_postponed', '1' );
		update_post_meta( $this->match, '_wpcm_walkover', 'home_win' );

		$this->save_box( 'WPCM_Meta_Box_Match_Result', array( '_wpcm_postponed' => '1' ) );
		$this->assertSame( 'home_win', get_post_meta( $this->match, '_wpcm_walkover', true ) );

		$this->save_box( 'WPCM_Meta_Box_Match_Result', array() );
		$this->assertSame( 'home_win', get_post_meta( $this->match, '_wpcm_walkover', true ) );
	}

	public function test_result_save_walkover_rejects_unknown_values() {
		$this->save_box( 'WPCM_Meta_Box_Match_Result', array(
			'_wpcm_postponed' => '1',
			'_wpcm_walkover'  => '<script>alert(1)</script>',
		) );

		$this->assertSame( '', get_post_meta( $this->match, '_wpcm_walkover', true ) );
	}

	public function test_result_save_sanitises_scores() {
		$this->save_box( 'WPCM_Meta_Box_Match_Result', array(
			'wpcm_played' => '1',
			'wpcm_goals'  => array(
				'total' => array(
					'home' => '<b>2</b>',
					'away' => '1',
				),
			),
		) );

		$this->assertSame( '2', get_post_meta( $this->match, 'wpcm_home_goals', true ) );
		$this->assertSame( '2', maybe_unserialize( get_post_meta( $this->match, 'wpcm_goals', true ) )['total']['home'] );
	}

	public function test_result_save_rugby_bonus_points() {
		update_option( 'wpcm_sport', 'rugby' );

		$this->save_box( 'WPCM_Meta_Box_Match_Result', array(
			'wpcm_played' => '1',
			'wpcm_goals'  => array(
				'total' => array(
					'home' => '30',
					'away' => '10',
				),
			),
			'wpcm_bonus'  => array(
				'home' => '1',
				'away' => '0',
			),
		) );

		$this->assertSame( '1', get_post_meta( $this->match, 'wpcm_home_bonus', true ) );
		$this->assertSame( '0', get_post_meta( $this->match, 'wpcm_away_bonus', true ) );
	}

	public function test_result_save_gaelic_goals_and_points() {
		update_option( 'wpcm_sport', 'gaelic' );

		$this->save_box( 'WPCM_Meta_Box_Match_Result', array(
			'wpcm_played'     => '1',
			'wpcm_goals'      => array(
				'total' => array(
					'home' => '16',
					'away' => '15',
				),
			),
			'wpcm_gaa_goals'  => array(
				'home' => '2',
				'away' => '1',
			),
			'wpcm_gaa_points' => array(
				'home' => '10',
				'away' => '12',
			),
		) );

		$this->assertSame( '2', get_post_meta( $this->match, 'wpcm_home_gaa_goals', true ) );
		$this->assertSame( '12', get_post_meta( $this->match, 'wpcm_away_gaa_points', true ) );
		$this->assertSame( '2-10 - 1-12', wpcm_get_match_result( $this->match )[0] );
	}

	/**
	 * Matches imported before runs were stored only have goals. The boxes must show them, or updating the
	 * match would save 0-0 runs.
	 */
	public function test_result_output_cricket_fills_runs_from_goals_only_without_stored_runs() {
		update_option( 'wpcm_sport', 'cricket' );
		$goals = array(
			'total' => array(
				'home' => '250',
				'away' => '200',
			),
		);
		update_post_meta( $this->match, 'wpcm_goals', maybe_serialize( $goals ) );

		$html = $this->render_box( 'WPCM_Meta_Box_Match_Result' );
		$this->assertMatchesRegularExpression( '/id="wpcm_match_runs_home"\s+value="250"/', $html );
		$this->assertMatchesRegularExpression( '/id="wpcm_match_runs_away"\s+value="200"/', $html );

		$zero = array(
			'home' => '0',
			'away' => '0',
		);
		update_post_meta( $this->match, '_wpcm_match_runs', maybe_serialize( $zero ) );

		$html = $this->render_box( 'WPCM_Meta_Box_Match_Result' );
		$this->assertMatchesRegularExpression( '/id="wpcm_match_runs_home"\s+value="0"/', $html );
		$this->assertMatchesRegularExpression( '/id="wpcm_match_runs_away"\s+value="0"/', $html );
	}

	public function test_result_save_cricket() {
		update_option( 'wpcm_sport', 'cricket' );

		$this->save_box( 'WPCM_Meta_Box_Match_Result', array(
			'wpcm_played'        => '1',
			'wpcm_match_runs'    => array(
				'home' => '200',
				'away' => '150',
			),
			'wpcm_match_extras'  => array(
				'home' => '5',
				'away' => '3',
			),
			'wpcm_match_wickets' => array(
				'home' => '6',
				'away' => '10',
			),
			'wpcm_match_overs'   => array(
				'home' => '50',
				'away' => '48.2',
			),
			'cricket_outcome_0'  => 'won_by',
			'cricket_outcome_1'  => '52',
			'cricket_outcome_2'  => 'runs',
		) );

		$this->assertSame( '200', maybe_unserialize( get_post_meta( $this->match, '_wpcm_match_runs', true ) )['home'] );
		$this->assertSame( '48.2', maybe_unserialize( get_post_meta( $this->match, '_wpcm_match_overs', true ) )['away'] );
		$this->assertSame( array( 'won_by', '52', 'runs' ), get_post_meta( $this->match, '_wpcm_cricket_outcome', true ) );
		$this->assertSame( 'Won by 52 runs', wpcm_get_match_result( $this->match )[0] );
		$this->assertSame( 'win', wpcm_get_match_outcome( $this->match ) );
	}

	/** Submitted runs, the runs the form was filled with, and the runs expected when 200-150 is stored. */
	public static function runs_submitted_after_they_changed() {
		return array(
			'unchanged form'                 => array( array( '0', '0' ), array( '0', '0' ), array( '200', '150' ) ),
			'one side changed'               => array( array( '210', '0' ), array( '0', '0' ), array( '210', '150' ) ),
			'both sides changed'             => array( array( '210', '160' ), array( '0', '0' ), array( '210', '160' ) ),
			'cleared on purpose'             => array( array( '0', '0' ), array( '200', '150' ), array( '0', '0' ) ),
			'0-0 from before the update'     => array( array( '0', '0' ), null, array( '200', '150' ) ),
			'one side from before the update' => array( array( '205', '0' ), null, array( '205', '150' ) ),
			'typed back to the filled score' => array( array( '190', '150' ), array( '190', '150' ), array( '190', '150' ) ),
		);
	}

	/**
	 * The form may have been open while the one-off cricket runs update ran (#224).
	 *
	 * @dataProvider runs_submitted_after_they_changed
	 */
	public function test_result_save_cricket_keeps_runs_from_an_untouched_zero( $submitted, $filled, $expected ) {
		update_option( 'wpcm_sport', 'cricket' );
		$sides = array( 'home', 'away' );
		update_post_meta( $this->match, '_wpcm_match_runs', maybe_serialize( array_combine( $sides, array( '200', '150' ) ) ) );

		$fields = array(
			'wpcm_played'     => '1',
			'wpcm_match_runs' => array_combine( $sides, $submitted ),
		);
		if ( $filled ) {
			$fields['wpcm_filled_runs'] = array_combine( $sides, $filled );
		}
		update_post_meta( $this->match, '_wpcm_runs_filled_in', 1 );
		$this->save_box( 'WPCM_Meta_Box_Match_Result', $fields );

		$this->assertSame( serialize( array_combine( $sides, $expected ) ), get_post_meta( $this->match, '_wpcm_match_runs', true ) );
		$this->assertSame( '', get_post_meta( $this->match, '_wpcm_runs_filled_in', true ) );
	}

	/** The update stored 200-150 while the form was open with 0-0, and the other fields were then filled in. */
	public function test_result_save_cricket_untouched_zero_with_extras_or_a_draw() {
		update_option( 'wpcm_sport', 'cricket' );
		$zero   = array( 'home' => '0', 'away' => '0' );
		$stored = maybe_serialize( array( 'home' => '200', 'away' => '150' ) );
		$fields = array(
			'wpcm_played'      => '1',
			'wpcm_match_runs'  => $zero,
			'wpcm_filled_runs' => $zero,
		);

		update_post_meta( $this->match, '_wpcm_match_runs', $stored );
		update_post_meta( $this->match, '_wpcm_runs_filled_in', 1 );
		update_post_meta( $this->match, '_wpcm_match_extras', maybe_serialize( $zero ) );
		$this->save_box( 'WPCM_Meta_Box_Match_Result', $fields + array( 'wpcm_match_extras' => array( 'home' => '10', 'away' => '5' ) ) );
		$this->assertSame( serialize( array( 'home' => '190', 'away' => '145' ) ), get_post_meta( $this->match, '_wpcm_match_runs', true ) );
		$this->assertSame( array( 'home' => 200.0, 'away' => 150.0 ), wpcm_get_cricket_score( $this->match ) );

		update_post_meta( $this->match, '_wpcm_match_runs', $stored );
		update_post_meta( $this->match, '_wpcm_runs_filled_in', 1 );
		$this->save_box( 'WPCM_Meta_Box_Match_Result', $fields + array( 'cricket_outcome_0' => 'drawn' ) );
		$this->assertSame( serialize( $zero ), get_post_meta( $this->match, '_wpcm_match_runs', true ) );
	}

	/** Runs that didn't come from the one-off update are saved as submitted, with or without the filled runs. */
	public function test_result_save_cricket_leaves_other_matches_to_the_form() {
		update_option( 'wpcm_sport', 'cricket' );
		$zero = array( 'home' => '0', 'away' => '0' );
		// Imports and quick edit store the same score as goals and runs.
		update_post_meta( $this->match, 'wpcm_home_goals', '200' );
		update_post_meta( $this->match, 'wpcm_away_goals', '150' );

		foreach ( array( array(), array( 'wpcm_filled_runs' => $zero ) ) as $filled ) {
			update_post_meta( $this->match, '_wpcm_match_runs', maybe_serialize( array( 'home' => '200', 'away' => '150' ) ) );
			$this->save_box( 'WPCM_Meta_Box_Match_Result', array( 'wpcm_match_runs' => $zero ) + $filled );
			$this->assertSame( serialize( $zero ), get_post_meta( $this->match, '_wpcm_match_runs', true ) );
		}
	}

	/** Blank or text runs show as 0 on the form, so saving it must store the 0. */
	public function test_result_save_cricket_replaces_blank_and_text_runs() {
		update_option( 'wpcm_sport', 'cricket' );
		$zero = array( 'home' => '0', 'away' => '0' );
		update_post_meta( $this->match, '_wpcm_match_runs', maybe_serialize( array( 'home' => '', 'away' => 'DNB' ) ) );

		$this->save_box( 'WPCM_Meta_Box_Match_Result', array( 'wpcm_match_runs' => $zero, 'wpcm_filled_runs' => $zero ) );

		$this->assertSame( serialize( $zero ), get_post_meta( $this->match, '_wpcm_match_runs', true ) );
	}

	/** An unplayed match from an older import has no runs, so the ones on the form must be saved. */
	public function test_result_save_cricket_stores_unchanged_runs_when_there_are_none() {
		update_option( 'wpcm_sport', 'cricket' );
		$runs = array( 'home' => '200', 'away' => '150' );

		$this->save_box( 'WPCM_Meta_Box_Match_Result', array( 'wpcm_match_runs' => $runs, 'wpcm_filled_runs' => $runs ) );

		$this->assertSame( serialize( $runs ), get_post_meta( $this->match, '_wpcm_match_runs', true ) );
	}

	public function test_result_output_cricket_has_the_filled_runs() {
		update_option( 'wpcm_sport', 'cricket' );
		update_post_meta( $this->match, '_wpcm_match_runs', maybe_serialize( array( 'home' => '200', 'away' => '150' ) ) );

		$html = $this->render_box( 'WPCM_Meta_Box_Match_Result' );

		$this->assertStringContainsString( 'name="wpcm_filled_runs[home]" value="200"', $html );
		$this->assertStringContainsString( 'name="wpcm_filled_runs[away]" value="150"', $html );
	}

	public function test_result_save_cricket_blank_outcome_clears_it() {
		update_option( 'wpcm_sport', 'cricket' );
		update_post_meta( $this->match, '_wpcm_cricket_outcome', array( 'won_by', '52', 'runs' ) );

		// Only the first choice is blanked: the other two fields still hold the old values.
		$this->save_box( 'WPCM_Meta_Box_Match_Result', array(
			'wpcm_played'       => '1',
			'cricket_outcome_0' => '',
			'cricket_outcome_1' => '52',
			'cricket_outcome_2' => 'runs',
		) );

		$this->assertFalse( metadata_exists( 'post', $this->match, '_wpcm_cricket_outcome' ) );
		$this->assertSame( '', wpcm_get_match_result( $this->match )[0] );
	}

	public function test_result_save_cricket_without_outcome_fields_keeps_it() {
		update_option( 'wpcm_sport', 'cricket' );
		$outcome = array( 'won_by', '52', 'runs' );
		update_post_meta( $this->match, '_wpcm_cricket_outcome', $outcome );

		$this->save_box( 'WPCM_Meta_Box_Match_Result', array( 'wpcm_played' => '1' ) );

		$this->assertSame( $outcome, get_post_meta( $this->match, '_wpcm_cricket_outcome', true ) );
	}

	public function test_result_save_hockey_shootout_flag() {
		update_option( 'wpcm_sport', 'hockey' );

		$this->save_box( 'WPCM_Meta_Box_Match_Result', array(
			'wpcm_played'   => '1',
			'wpcm_goals'    => array(
				'total' => array(
					'home' => '3',
					'away' => '2',
				),
			),
			'wpcm_shootout' => '1',
		) );

		$this->assertSame( '1', get_post_meta( $this->match, 'wpcm_shootout', true ) );
		$this->assertSame( 'win', wpcm_get_match_outcome( $this->match ) );
	}

	public function test_result_save_soccer_shootout_without_score_does_not_error() {
		$this->save_box( 'WPCM_Meta_Box_Match_Result', array(
			'wpcm_played'   => '1',
			'wpcm_shootout' => '1',
		) );

		$this->assertSame( '1', get_post_meta( $this->match, 'wpcm_shootout', true ) );
	}

	public function test_result_save_clears_plugin_transients() {
		$fired = 0;
		add_action( 'delete_plugin_transients', function () use ( &$fired ) {
			++$fired;
		} );

		$this->save_box( 'WPCM_Meta_Box_Match_Result', array() );

		$this->assertSame( 1, $fired );
	}

	// -----------------------------------------------------------------------
	// Match Players
	// -----------------------------------------------------------------------

	/**
	 * @return int[]
	 */
	private function create_squad() {
		$season = $this->create_term( 'Squad Season', 'wpcm_season' );
		$team   = $this->create_term( 'Squad Team', 'wpcm_team' );
		$ids    = array();
		foreach ( array( 'Alan Keeper', 'Bob Back', 'Carl Mid' ) as $i => $name ) {
			$id = self::factory()->post->create( array(
				'post_type'   => 'wpcm_player',
				'post_title'  => $name,
				'post_status' => 'publish',
				'menu_order'  => $i,
			) );
			update_post_meta( $id, 'wpcm_number', (string) ( $i + 1 ) );
			wp_set_object_terms( $id, array( $season ), 'wpcm_season' );
			wp_set_object_terms( $id, array( $team ), 'wpcm_team' );
			$ids[] = $id;
		}
		wp_set_object_terms( $this->match, array( $season ), 'wpcm_season' );
		wp_set_object_terms( $this->match, array( $team ), 'wpcm_team' );

		return $ids;
	}

	public function test_players_output_without_players_shows_notice() {
		$html = $this->render_box( 'WPCM_Meta_Box_Match_Players' );

		$this->assertStringContainsString( 'No players found!', $html );
	}

	public function test_players_output_lists_squad_and_selection() {
		$squad = $this->create_squad();
		update_post_meta( $this->match, 'wpcm_players', array(
			'lineup' => array(
				$squad[0] => array(
					'checked' => '1',
					'goals'   => '2',
				),
			),
			'subs'   => array(
				$squad[2] => array(
					'checked' => '1',
					'sub'     => (string) $squad[0],
				),
			),
		) );
		update_post_meta( $this->match, '_wpcm_match_captain', $squad[0] );

		$html = $this->render_box( 'WPCM_Meta_Box_Match_Players' );

		$this->assertStringContainsString( 'Alan Keeper', $html );
		$this->assertMatchesRegularExpression( '/name="wpcm_players\[lineup\]\[' . $squad[0] . '\]\[checked\]" class="player-select" value="1"\s+checked/', $html );
		$this->assertMatchesRegularExpression( '/name="wpcm_players\[lineup\]\[' . $squad[0] . '\]\[goals\]" value="2"/', $html );
		$this->assertMatchesRegularExpression( '/name="wpcm_match_captain" value="' . $squad[0] . '"\s*checked/', $html );
		$this->assertMatchesRegularExpression( '/name="wpcm_players\[subs\]\[' . $squad[2] . '\]\[sub\]"/', $html );
		$this->assertMatchesRegularExpression( '/<option value="' . $squad[0] . '" selected>/', $html );
	}

	/**
	 * Players created by the match importer have no wpcm_number meta. They
	 * must still appear in the lineup list and show as checked when the saved
	 * wpcm_players data includes them.
	 */
	public function test_players_output_includes_unnumbered_imported_players_as_checked() {
		$season = $this->create_term( 'Import Season', 'wpcm_season' );
		$team   = $this->create_term( 'Import Team', 'wpcm_team' );

		// Create players the way the match importer does: no wpcm_number.
		$player_ids = array();
		foreach ( array( 'Ludek Miklosko', 'Julian Dicks', 'Alvin Martin' ) as $name ) {
			$id = wp_insert_post( array(
				'post_type'   => 'wpcm_player',
				'post_status' => 'publish',
				'post_title'  => $name,
			) );
			update_post_meta( $id, '_wpcm_import', 1 );
			wp_set_object_terms( $id, array( $season ), 'wpcm_season' );
			wp_set_object_terms( $id, array( $team ), 'wpcm_team' );
			$player_ids[] = $id;
		}

		wp_set_object_terms( $this->match, array( $season ), 'wpcm_season' );
		wp_set_object_terms( $this->match, array( $team ), 'wpcm_team' );

		$lineup = array();
		foreach ( $player_ids as $id ) {
			$lineup[ $id ] = array( 'checked' => '1' );
		}
		update_post_meta( $this->match, 'wpcm_players', array( 'lineup' => $lineup ) );

		$html = $this->render_box( 'WPCM_Meta_Box_Match_Players' );

		foreach ( $player_ids as $id ) {
			$this->assertMatchesRegularExpression(
				'/name="wpcm_players\[lineup\]\[' . $id . '\]\[checked\]" class="player-select" value="1"\s+checked/',
				$html,
				"Player $id is checked in the lineup."
			);
		}
	}

	public function test_players_output_uses_roster_when_one_exists() {
		$squad  = $this->create_squad();
		$roster = self::factory()->post->create( array(
			'post_type'   => 'wpcm_roster',
			'post_status' => 'publish',
		) );
		update_post_meta( $roster, '_wpcm_roster_players', array( $squad[1] ) );
		wp_set_object_terms( $roster, wp_get_object_terms( $this->match, 'wpcm_season', array( 'fields' => 'ids' ) ), 'wpcm_season' );
		wp_set_object_terms( $roster, wp_get_object_terms( $this->match, 'wpcm_team', array( 'fields' => 'ids' ) ), 'wpcm_team' );

		$html = $this->render_box( 'WPCM_Meta_Box_Match_Players' );

		$this->assertStringContainsString( 'Bob Back', $html );
		$this->assertStringNotContainsString( 'Alan Keeper', $html );
	}

	/**
	 * Drag-and-drop reordering stores menu_order on each player. Without a
	 * roster, players must appear in that order even when squad numbers suggest
	 * otherwise, so saved arrangements survive a page reload.
	 */
	public function test_players_output_respects_manual_drag_and_drop_order() {
		$season = $this->create_term( 'DnD Season', 'wpcm_season' );
		$team   = $this->create_term( 'DnD Team', 'wpcm_team' );

		// Player #1 dragged to last position (menu_order 2).
		$p1 = self::factory()->post->create( array(
			'post_type'   => 'wpcm_player',
			'post_title'  => 'Alpha Player',
			'post_status' => 'publish',
			'menu_order'  => 2,
		) );
		update_post_meta( $p1, 'wpcm_number', '1' );
		wp_set_object_terms( $p1, array( $season ), 'wpcm_season' );
		wp_set_object_terms( $p1, array( $team ), 'wpcm_team' );

		// Player #9 dragged to first position (menu_order 0).
		$p9 = self::factory()->post->create( array(
			'post_type'   => 'wpcm_player',
			'post_title'  => 'Beta Player',
			'post_status' => 'publish',
			'menu_order'  => 0,
		) );
		update_post_meta( $p9, 'wpcm_number', '9' );
		wp_set_object_terms( $p9, array( $season ), 'wpcm_season' );
		wp_set_object_terms( $p9, array( $team ), 'wpcm_team' );

		// Player #5 dragged to second position (menu_order 1).
		$p5 = self::factory()->post->create( array(
			'post_type'   => 'wpcm_player',
			'post_title'  => 'Gamma Player',
			'post_status' => 'publish',
			'menu_order'  => 1,
		) );
		update_post_meta( $p5, 'wpcm_number', '5' );
		wp_set_object_terms( $p5, array( $season ), 'wpcm_season' );
		wp_set_object_terms( $p5, array( $team ), 'wpcm_team' );

		wp_set_object_terms( $this->match, array( $season ), 'wpcm_season' );
		wp_set_object_terms( $this->match, array( $team ), 'wpcm_team' );

		$html = $this->render_box( 'WPCM_Meta_Box_Match_Players' );

		$pos_beta  = strpos( $html, 'Beta Player' );
		$pos_gamma = strpos( $html, 'Gamma Player' );
		$pos_alpha = strpos( $html, 'Alpha Player' );

		$this->assertNotFalse( $pos_beta );
		$this->assertNotFalse( $pos_gamma );
		$this->assertNotFalse( $pos_alpha );
		$this->assertLessThan( $pos_gamma, $pos_beta, 'Beta (#9, menu_order 0) appears before Gamma (#5, menu_order 1).' );
		$this->assertLessThan( $pos_alpha, $pos_gamma, 'Gamma (#5, menu_order 1) appears before Alpha (#1, menu_order 2).' );
	}

	public function test_players_subs_dropdown_without_seasons_does_not_error() {
		$this->create_squad();
		wp_set_object_terms( $this->match, array(), 'wpcm_season' );
		global $post;
		$post = get_post( $this->match ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$html = $this->capture( array( 'WPCM_Meta_Box_Match_Players', 'wpcm_player_subs_dropdown' ), array( array( 'subs' => array() ), 1, false ) );

		$this->assertStringContainsString( '<option value="-1">', $html );
	}

	public function test_players_subs_minutes_shows_saved_value() {
		$players = array(
			'lineup' => array(),
			'subs'   => array(
				7 => array( 'subtime' => '65' ),
			),
		);

		$html = $this->capture( array( 'WPCM_Meta_Box_Match_Players', 'wpcm_player_subs_minutes' ), array( $players, 7, false ) );

		$this->assertStringContainsString( 'value="65"', $html );
	}

	public function test_players_save_keeps_only_ticked_players() {
		$this->save_box( 'WPCM_Meta_Box_Match_Players', array(
			'wpcm_players'       => array(
				'lineup'        => array(
					'11' => array(
						'checked' => '1',
						'goals'   => '2',
					),
					'12' => array( 'goals' => '0' ),
				),
				'subs'          => array(
					'13' => array(
						'checked' => '1',
						'sub'     => '11',
					),
				),
				'subs_not_used' => array(
					'14' => array( 'checked' => '1' ),
					'15' => array(),
				),
			),
			'wpcm_match_captain' => '11',
		) );

		$players = maybe_unserialize( get_post_meta( $this->match, 'wpcm_players', true ) );

		$this->assertSame( array( 11 ), array_keys( $players['lineup'] ) );
		$this->assertSame( '2', $players['lineup'][11]['goals'] );
		$this->assertSame( array( 13 ), array_keys( $players['subs'] ) );
		$this->assertSame( array( 14 ), array_keys( get_post_meta( $this->match, '_wpcm_match_subs_not_used', true ) ) );
		$this->assertSame( '11', get_post_meta( $this->match, '_wpcm_match_captain', true ) );
	}

	public function test_players_save_without_unused_subs_does_not_error() {
		$this->save_box( 'WPCM_Meta_Box_Match_Players', array(
			'wpcm_players' => array(
				'lineup' => array(
					'11' => array( 'checked' => '1' ),
				),
			),
		) );

		$this->assertSame( array( 11 ), array_keys( maybe_unserialize( get_post_meta( $this->match, 'wpcm_players', true ) )['lineup'] ) );
		$this->assertSame( array(), get_post_meta( $this->match, '_wpcm_match_subs_not_used', true ) );
	}

	public function test_players_save_unticking_every_player_clears_the_lineup() {
		update_post_meta( $this->match, 'wpcm_players', array(
			'lineup' => array(
				11 => array( 'checked' => '1' ),
			),
		) );
		update_post_meta( $this->match, '_wpcm_match_captain', '11' );

		// With every player unticked the browser submits no wpcm_players field
		// (the stats inputs are disabled), only the marker the box outputs.
		$this->save_box( 'WPCM_Meta_Box_Match_Players', array( 'wpcm_players_submitted' => '1' ) );

		$players = maybe_unserialize( get_post_meta( $this->match, 'wpcm_players', true ) );
		$this->assertEmpty( $players['lineup'] );
		$this->assertEmpty( get_post_meta( $this->match, '_wpcm_match_captain', true ) );
	}

	public function test_players_save_without_box_on_screen_keeps_lineup() {
		$lineup = array(
			'lineup' => array(
				11 => array( 'checked' => '1' ),
			),
		);
		update_post_meta( $this->match, 'wpcm_players', $lineup );

		// The players box is not shown until a home club is set, so nothing is posted.
		$this->save_box( 'WPCM_Meta_Box_Match_Players', array() );

		$this->assertSame( $lineup, maybe_unserialize( get_post_meta( $this->match, 'wpcm_players', true ) ) );
	}

	public function test_players_output_includes_submitted_marker_once_when_players_listed() {
		$this->assertStringNotContainsString( 'name="wpcm_players_submitted"', $this->render_box( 'WPCM_Meta_Box_Match_Players' ) );

		$this->create_squad();
		$this->assertSame( 1, substr_count( $this->render_box( 'WPCM_Meta_Box_Match_Players' ), 'name="wpcm_players_submitted"' ) );
	}

	public function test_players_save_sanitises_stats() {
		$this->save_box( 'WPCM_Meta_Box_Match_Players', array(
			'wpcm_players' => array(
				'lineup' => array(
					'11' => array(
						'checked' => '1',
						'goals'   => '<script>x</script>2',
					),
				),
			),
		) );

		$players = maybe_unserialize( get_post_meta( $this->match, 'wpcm_players', true ) );
		$this->assertStringNotContainsString( '<script>', $players['lineup'][11]['goals'] );
	}

	// -----------------------------------------------------------------------
	// Match Video
	// -----------------------------------------------------------------------

	public function test_video_output_with_and_without_video() {
		$html = $this->render_box( 'WPCM_Meta_Box_Match_Video' );
		$this->assertStringContainsString( 'wpcm-add-video', $html );
		$this->assertStringNotContainsString( 'wpcm-video-embed', $html );

		update_post_meta( $this->match, '_wpcm_video', 'https://example.com/video.mp4' );
		$html = $this->render_box( 'WPCM_Meta_Box_Match_Video' );
		$this->assertStringContainsString( 'wpcm-video-embed', $html );
		$this->assertStringContainsString( 'value="https://example.com/video.mp4"', $html );
	}

	public function test_video_save_sanitises_url_and_clears() {
		$this->save_box( 'WPCM_Meta_Box_Match_Video', array( '_wpcm_video' => 'javascript:alert(1)' ) );
		$this->assertSame( '', get_post_meta( $this->match, '_wpcm_video', true ) );

		$this->save_box( 'WPCM_Meta_Box_Match_Video', array( '_wpcm_video' => 'https://youtu.be/abc?x=1&y=2' ) );
		$this->assertSame( 'https://youtu.be/abc?x=1&y=2', get_post_meta( $this->match, '_wpcm_video', true ) );

		$this->save_box( 'WPCM_Meta_Box_Match_Video', array( '_wpcm_video' => '' ) );
		$this->assertSame( '', get_post_meta( $this->match, '_wpcm_video', true ) );
	}
}

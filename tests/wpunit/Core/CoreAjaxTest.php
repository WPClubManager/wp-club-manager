<?php
/**
 * Tests for WPCM_AJAX: the classic editor shortcode dialogs and the admin
 * footer "rated" action.
 *
 * Handlers end the request with wp_die(); a wp_die handler that throws lets
 * them run in-process.
 */

class CoreAjaxTest extends WPCMTestCase {

	/**
	 * @var WPCM_AJAX
	 */
	private $ajax;

	public function _setUp() {
		parent::_setUp();

		// The class is only loaded on AJAX requests; it registers its own hooks.
		require_once WPCM()->plugin_path() . '/includes/class-wpcm-ajax.php';
		$this->ajax = new WPCM_AJAX();

		update_option( 'wpcm_mode', 'club' );
	}

	public function _tearDown() {
		remove_all_filters( 'wp_die_ajax_handler' );
		remove_all_filters( 'wp_die_handler' );
		delete_option( 'wpclubmanager_admin_footer_text_rated' );
		delete_option( 'wpcm_mode' );
		parent::_tearDown();
	}

	/**
	 * Run a handler and capture output.
	 *
	 * @param string $method Handler method on WPCM_AJAX.
	 * @return array{0:string,1:bool,2:string} Output, whether it died, die message.
	 */
	private function run_handler( $method ) {
		$handler = function () {
			return function ( $message ) {
				throw new WPDieException( is_scalar( $message ) ? (string) $message : '' );
			};
		};
		add_filter( 'wp_die_ajax_handler', $handler );
		add_filter( 'wp_die_handler', $handler );

		$died    = false;
		$message = '';
		ob_start();
		try {
			call_user_func( array( $this->ajax, $method ) );
		} catch ( WPDieException $e ) {
			$died    = true;
			$message = $e->getMessage();
		}
		$output = ob_get_clean();

		return array( $output, $died, $message );
	}

	private function login_as( $role ) {
		$user_id = self::factory()->user->create( array( 'role' => $role ) );
		wp_set_current_user( $user_id );
		return $user_id;
	}

	public function shortcode_dialogs() {
		return array(
			'match_list'      => array( 'match_list_shortcode', 'wpcm-thickbox-match_list', "insertWPClubManager('match_list')" ),
			'match_opponents' => array( 'match_opponents_shortcode', 'wpcm-thickbox-match_opponents', "insertWPClubManager('match_opponents')" ),
			'player_list'     => array( 'player_list_shortcode', 'wpcm-thickbox-player_list', "insertWPClubManager('player_list')" ),
			'player_gallery'  => array( 'player_gallery_shortcode', 'wpcm-thickbox-player_gallery', "insertWPClubManager('player_gallery')" ),
			'staff_list'      => array( 'staff_list_shortcode', 'wpcm-thickbox-staff_list', "insertWPClubManager('staff_list')" ),
			'staff_gallery'   => array( 'staff_gallery_shortcode', 'wpcm-thickbox-', "insertWPClubManager('staff_gallery')" ),
			'league_table'    => array( 'league_table_shortcode', 'wpcm-thickbox-standings_table', "insertWPClubManager('league_table')" ),
			'map_venue'       => array( 'map_venue_shortcode', 'wpcm-thickbox-map_map', "insertWPClubManager('map_venue')" ),
		);
	}

	// -----------------------------------------------------------------------
	// Registration
	// -----------------------------------------------------------------------

	/** @dataProvider shortcode_dialogs */
	public function test_dialog_action_is_registered_for_logged_in_users( $method ) {
		$this->assertNotFalse( has_action( 'wp_ajax_wpclubmanager_' . $method, array( $this->ajax, $method ) ) );
	}

	/** @dataProvider shortcode_dialogs */
	public function test_dialog_action_is_not_registered_for_logged_out_users( $method ) {
		$this->assertFalse( has_action( 'wp_ajax_nopriv_wpclubmanager_' . $method ) );
	}

	public function test_rated_action_is_registered_for_logged_in_users_only() {
		$this->assertNotFalse( has_action( 'wp_ajax_wpclubmanager_rated' ) );
		$this->assertFalse( has_action( 'wp_ajax_nopriv_wpclubmanager_rated' ) );
	}

	// -----------------------------------------------------------------------
	// Dialog output
	// -----------------------------------------------------------------------

	/** @dataProvider shortcode_dialogs */
	public function test_dialog_renders_form_for_editor( $method, $container, $insert_call ) {
		$this->login_as( 'editor' );

		list( $output, $died ) = $this->run_handler( $method );

		$this->assertTrue( $died, 'Dialog handlers must end the request with wp_die()' );
		$this->assertStringContainsString( $container, $output );
		$this->assertStringContainsString( $insert_call, $output );
		$this->assertStringContainsString( 'function insertWPClubManager( type )', $output );
	}

	/** @dataProvider shortcode_dialogs */
	public function test_dialog_renders_in_league_mode( $method, $container ) {
		update_option( 'wpcm_mode', 'league' );
		$this->login_as( 'editor' );

		list( $output ) = $this->run_handler( $method );

		$this->assertStringContainsString( $container, $output );
	}

	/** @dataProvider shortcode_dialogs */
	public function test_dialog_fires_form_extension_hook( $method ) {
		$this->login_as( 'editor' );
		$seen = array();
		add_action(
			'wpclubmanager_ajax_shortcode_form',
			function ( $type ) use ( &$seen ) {
				$seen[] = $type;
			}
		);

		$this->run_handler( $method );

		$this->assertCount( 1, $seen );
		$this->assertSame( str_replace( '_shortcode', '', $method ), $seen[0] );
	}

	/**
	 * Subscribers (and the plugin's "player" role) cannot edit posts, so they
	 * have no use for the editor dialogs.
	 *
	 * @dataProvider shortcode_dialogs
	 */
	public function test_dialog_refuses_users_who_cannot_edit_posts( $method, $container ) {
		$this->login_as( 'subscriber' );

		list( $output, $died ) = $this->run_handler( $method );

		$this->assertTrue( $died );
		$this->assertStringNotContainsString( $container, $output );
	}

	public function test_staff_gallery_dialog_has_no_undefined_variable() {
		// Used to loop over $player_stats_names, which is never defined in
		// this method: an "Undefined variable" warning plus a foreach warning.
		$this->login_as( 'editor' );

		list( $output ) = $this->run_handler( 'staff_gallery_shortcode' );

		$this->assertMatchesRegularExpression( '/name=[\'"]jobs[\'"]/', $output );
		$this->assertStringContainsString( 'value="menu_order"', $output );
	}

	public function test_league_table_dialog_without_display_columns_has_no_warning() {
		// $stats was only assigned inside the loop, so an empty column option
		// left it undefined for the foreach below.
		delete_option( 'wpcm_standings_columns_display' );
		$this->login_as( 'editor' );

		list( $output ) = $this->run_handler( 'league_table_shortcode' );

		$this->assertStringContainsString( 'wpcm-thickbox-standings_table', $output );
	}

	public function test_league_table_dialog_lists_display_columns() {
		update_option( 'wpcm_sport', 'soccer' );
		update_option( 'wpcm_standings_columns_display', 'p,w,pts' );
		$this->login_as( 'editor' );

		list( $output ) = $this->run_handler( 'league_table_shortcode' );

		$this->assertStringContainsString( 'id="columns-p"', $output );
		$this->assertStringContainsString( 'id="columns-pts"', $output );
		$this->assertStringNotContainsString( 'id="columns-d"', $output );
	}

	public function test_player_list_dialog_lists_rosters_in_club_mode() {
		$this->login_as( 'editor' );
		$roster = self::factory()->post->create(
			array(
				'post_type'  => 'wpcm_roster',
				'post_title' => 'First XI <b>2026</b>',
			)
		);

		list( $output ) = $this->run_handler( 'player_list_shortcode' );

		$this->assertStringContainsString( 'value="' . $roster . '"', $output );
		$this->assertStringContainsString( 'First XI &lt;b&gt;2026&lt;/b&gt;', $output );
	}

	public function test_player_list_dialog_lists_clubs_in_league_mode() {
		update_option( 'wpcm_mode', 'league' );
		$this->login_as( 'editor' );
		$club = self::factory()->post->create(
			array(
				'post_type'  => 'wpcm_club',
				'post_title' => 'Rovers',
			)
		);

		list( $output ) = $this->run_handler( 'player_list_shortcode' );

		$this->assertStringContainsString( 'value="' . $club . '"', $output );
		$this->assertStringContainsString( 'Rovers', $output );
	}

	public function test_player_list_dialog_hides_number_sort_when_numbers_hidden() {
		update_option( 'wpcm_player_profile_show_number', 'no' );
		$this->login_as( 'editor' );

		list( $output ) = $this->run_handler( 'player_list_shortcode' );

		$this->assertStringNotContainsString( '<option value="number">', $output );
	}

	public function test_match_list_dialog_shows_team_filter_only_in_club_mode() {
		$this->login_as( 'editor' );
		list( $club_output ) = $this->run_handler( 'match_list_shortcode' );

		update_option( 'wpcm_mode', 'league' );
		list( $league_output ) = $this->run_handler( 'match_list_shortcode' );

		$this->assertStringContainsString( 'name="show_team"', $club_output );
		$this->assertStringNotContainsString( 'name="show_team"', $league_output );
	}

	public function test_map_venue_dialog_lists_venues() {
		$this->login_as( 'editor' );
		$venue = self::factory()->term->create(
			array(
				'taxonomy' => 'wpcm_venue',
				'name'     => 'Main Stadium',
			)
		);

		list( $output ) = $this->run_handler( 'map_venue_shortcode' );

		$this->assertStringContainsString( 'value="' . $venue . '"', $output );
		$this->assertStringContainsString( 'Main Stadium', $output );
	}

	public function test_scripts_fire_before_shortcode_hook() {
		$fired = 0;
		add_action(
			'wpclubmanager_ajax_scripts_before_shortcode',
			function () use ( &$fired ) {
				++$fired;
			}
		);

		ob_start();
		$this->ajax->scripts();
		$output = ob_get_clean();

		$this->assertSame( 1, $fired );
		$this->assertStringContainsString( 'window.send_to_editor( shortcode )', $output );
	}

	// -----------------------------------------------------------------------
	// rated
	// -----------------------------------------------------------------------

	public function test_rated_refuses_user_without_capability() {
		$this->login_as( 'editor' );

		list( , $died, $message ) = $this->run_handler( 'rated' );

		$this->assertTrue( $died );
		$this->assertSame( '-1', $message );
		$this->assertFalse( get_option( 'wpclubmanager_admin_footer_text_rated' ) );
	}

	public function test_rated_sets_option_for_manager() {
		$user_id = $this->login_as( 'administrator' );
		get_userdata( $user_id )->add_cap( 'manage_wpclubmanager' );

		list( , $died ) = $this->run_handler( 'rated' );

		$this->assertTrue( $died );
		$this->assertEquals( 1, get_option( 'wpclubmanager_admin_footer_text_rated' ) );
	}

	public function test_rated_refuses_logged_out_visitor() {
		wp_set_current_user( 0 );

		list( , $died ) = $this->run_handler( 'rated' );

		$this->assertTrue( $died );
		$this->assertFalse( get_option( 'wpclubmanager_admin_footer_text_rated' ) );
	}
}

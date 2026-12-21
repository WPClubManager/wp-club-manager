<?php
/**
 * Saving players, staff, clubs, rosters and sponsors through the meta box save() handlers.
 *
 * The handlers read the submitted form from $_POST, so these tests post the
 * same fields the edit screens send.
 */
class PeopleMetaBoxSaveTest extends WPCMTestCase {

	public function _setUp() {
		parent::_setUp();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		update_option( 'wpcm_sport', 'soccer' );
	}

	public function _tearDown() {
		$_POST    = array();
		$_REQUEST = array();
		wp_set_current_user( 0 );
		update_option( 'wpcm_mode', 'club' );
		parent::_tearDown();
	}

	/**
	 * Fake a form submission with a valid meta box nonce.
	 *
	 * @param array $fields Unslashed form fields.
	 */
	private function submit( $fields ) {
		$fields['wpclubmanager_meta_nonce'] = wp_create_nonce( 'wpclubmanager_save_data' );
		$_POST                              = wp_slash( $fields );
		$_REQUEST                           = $_POST;
	}

	private function post( $type, $title = 'Test', $status = 'publish' ) {
		return self::factory()->post->create( array(
			'post_type'   => $type,
			'post_title'  => $title,
			'post_status' => $status,
		) );
	}

	private function term( $taxonomy, $name ) {
		$term = wp_insert_term( $name . ' ' . uniqid(), $taxonomy );
		return (int) $term['term_id'];
	}

	// -----------------------------------------------------------------------
	// Player details.
	// -----------------------------------------------------------------------

	public function test_player_details_saves_every_field() {
		$player = $this->post( 'wpcm_player', 'Dan O\'Brien' );
		$this->submit( array(
			'_wpcm_firstname'   => 'Dan',
			'_wpcm_lastname'    => 'O\'Brien',
			'wpcm_number'       => '7',
			'wpcm_dob'          => '1995-02-28',
			'wpcm_height'       => '180cm',
			'wpcm_weight'       => '75kg',
			'wpcm_hometown'     => 'Cork <b>City</b>',
			'wpcm_natl'         => 'ie',
			'wpcm_prevclubs'    => 'Cork City, Shamrock Rovers',
			'_wpcm_player_club' => '',
		) );

		WPCM_Meta_Box_Player_Details::save( $player, get_post( $player ) );

		$this->assertSame( 'Dan', get_post_meta( $player, '_wpcm_firstname', true ) );
		$this->assertSame( 'O\'Brien', get_post_meta( $player, '_wpcm_lastname', true ), 'Quotes are kept unslashed.' );
		$this->assertSame( '7', get_post_meta( $player, 'wpcm_number', true ) );
		$this->assertSame( '1995-02-28', get_post_meta( $player, 'wpcm_dob', true ) );
		$this->assertSame( '180cm', get_post_meta( $player, 'wpcm_height', true ) );
		$this->assertSame( '75kg', get_post_meta( $player, 'wpcm_weight', true ) );
		$this->assertSame( 'Cork City', get_post_meta( $player, 'wpcm_hometown', true ), 'Tags are stripped.' );
		$this->assertSame( 'ie', get_post_meta( $player, 'wpcm_natl', true ) );
		$this->assertSame( 'Cork City, Shamrock Rovers', get_post_meta( $player, 'wpcm_prevclubs', true ) );
	}

	public function test_player_details_clears_emptied_field() {
		$player = $this->post( 'wpcm_player' );
		update_post_meta( $player, 'wpcm_height', '180cm' );
		$this->submit( array( 'wpcm_height' => '' ) );

		WPCM_Meta_Box_Player_Details::save( $player, get_post( $player ) );

		$this->assertSame( '', get_post_meta( $player, 'wpcm_height', true ) );
	}

	/**
	 * The club field is only on the form in league mode, so saving a player in
	 * club mode wiped the club set while the site was in league mode.
	 */
	public function test_player_details_keeps_club_when_field_not_on_form() {
		$club   = $this->post( 'wpcm_club' );
		$player = $this->post( 'wpcm_player' );
		update_post_meta( $player, '_wpcm_player_club', (string) $club );
		$this->submit( array( '_wpcm_firstname' => 'Kept' ) );

		WPCM_Meta_Box_Player_Details::save( $player, get_post( $player ) );

		$this->assertSame( (string) $club, get_post_meta( $player, '_wpcm_player_club', true ) );
		$this->assertSame( 'Kept', get_post_meta( $player, '_wpcm_firstname', true ) );
	}

	public function test_player_details_fires_after_save_action() {
		$player = $this->post( 'wpcm_player' );
		$seen   = 0;
		$action = function ( $id ) use ( &$seen ) {
			$seen = $id;
		};
		add_action( 'wpclubmanager_after_admin_player_save', $action );
		$this->submit( array() );
		WPCM_Meta_Box_Player_Details::save( $player, get_post( $player ) );
		remove_action( 'wpclubmanager_after_admin_player_save', $action );

		$this->assertSame( $player, $seen );
	}

	public function test_player_details_rejects_bad_nonce() {
		$player = $this->post( 'wpcm_player' );
		$_POST  = array(
			'wpclubmanager_meta_nonce' => 'nope',
			'_wpcm_firstname'          => 'Hacker',
		);
		$_REQUEST = $_POST;

		add_filter( 'wp_die_handler', array( $this, 'die_handler' ) );
		try {
			WPCM_Meta_Box_Player_Details::save( $player, get_post( $player ) );
			$this->fail( 'Expected wp_die().' );
		} catch ( WPDieException $e ) {
			$this->assertSame( '', get_post_meta( $player, '_wpcm_firstname', true ) );
		} finally {
			remove_filter( 'wp_die_handler', array( $this, 'die_handler' ) );
		}
	}

	public function die_handler() {
		return function ( $message ) {
			throw new WPDieException( is_string( $message ) ? $message : 'died' );
		};
	}

	// -----------------------------------------------------------------------
	// Player stats display and stats.
	// -----------------------------------------------------------------------

	public function test_player_display_saves_checked_stats() {
		$player = $this->post( 'wpcm_player' );
		$this->submit( array(
			'_wpcm_custom_player_stats' => array(
				'goals'   => '',
				'assists' => '',
			),
		) );

		WPCM_Meta_Box_Player_Display::save( $player, get_post( $player ) );

		$this->assertSame( array( 'goals' => '', 'assists' => '' ), get_post_meta( $player, '_wpcm_custom_player_stats', true ) );
	}

	/**
	 * Unticking every stat sends no field at all, which hit foreach() on null.
	 */
	public function test_player_display_with_every_stat_unticked() {
		$player = $this->post( 'wpcm_player' );
		update_post_meta( $player, '_wpcm_custom_player_stats', array( 'goals' => '' ) );
		$this->submit( array() );

		WPCM_Meta_Box_Player_Display::save( $player, get_post( $player ) );

		$this->assertSame( array(), get_post_meta( $player, '_wpcm_custom_player_stats', true ) );
	}

	public function test_player_stats_saves_manual_stats_as_integers() {
		$player = $this->post( 'wpcm_player' );
		$season = $this->term( 'wpcm_season', 'S' );
		$this->submit( array(
			'wpcm_stats' => array(
				0 => array(
					0       => array( 'goals' => '5', 'assists' => '' ),
					$season => array( 'goals' => '5', 'assists' => 'x' ),
				),
			),
		) );

		WPCM_Meta_Box_Player_Stats::save( $player, get_post( $player ) );

		$stats = maybe_unserialize( get_post_meta( $player, 'wpcm_stats', true ) );
		$this->assertSame( 5, $stats[0][0]['goals'] );
		$this->assertSame( 0, $stats[0][0]['assists'] );
		$this->assertSame( 0, $stats[0][ $season ]['assists'] );
	}

	/**
	 * The stats box is only shown for published players. Saving a draft (or a
	 * player switched back to draft) posted no stats and wiped the manual stats.
	 */
	public function test_player_stats_kept_when_stats_box_not_submitted() {
		$player = $this->post( 'wpcm_player', 'Draft', 'draft' );
		$stats  = array( 0 => array( 0 => array( 'goals' => 12 ) ) );
		update_post_meta( $player, 'wpcm_stats', maybe_serialize( $stats ) );
		$this->submit( array( '_wpcm_firstname' => 'Draft' ) );

		WPCM_Meta_Box_Player_Stats::save( $player, get_post( $player ) );

		$this->assertSame( $stats, maybe_unserialize( get_post_meta( $player, 'wpcm_stats', true ) ) );
	}

	// -----------------------------------------------------------------------
	// Player users.
	// -----------------------------------------------------------------------

	public function test_player_users_links_existing_user_and_sets_player_role() {
		$player = $this->post( 'wpcm_player' );
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		$this->submit( array(
			'wpcm_link_users'      => (string) $editor,
			'wpcm_create_user'     => '',
			'wpcm_create_username' => '',
		) );

		WPCM_Meta_Box_Player_Users::save( $player, get_post( $player ) );

		$this->assertSame( (string) $editor, get_post_meta( $player, '_wpcm_link_users', true ) );
		$this->assertSame( array( $player ), wpcm_get_linked_players( $editor ) );
		$roles = get_userdata( $editor )->roles;
		sort( $roles );
		$this->assertSame( array( 'editor', 'player' ), $roles, 'Editor keeps editor role and gains player role.' );
	}

	public function test_player_users_new_user_gets_only_player_role() {
		$player = $this->post( 'wpcm_player' );
		$this->submit( array(
			'wpcm_link_users'      => '-1',
			'wpcm_create_user'     => 'newroletest@example.com',
			'wpcm_create_username' => 'newroletest',
		) );

		WPCM_Meta_Box_Player_Users::save( $player, get_post( $player ) );

		$user = get_user_by( 'email', 'newroletest@example.com' );
		$this->assertInstanceOf( WP_User::class, $user );
		$this->assertSame( array( 'player' ), $user->roles, 'Newly created users get only the player role.' );
	}

	public function test_player_users_never_changes_an_administrator_role() {
		$player = $this->post( 'wpcm_player' );
		$admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->submit( array( 'wpcm_link_users' => (string) $admin ) );

		WPCM_Meta_Box_Player_Users::save( $player, get_post( $player ) );

		$this->assertSame( array( 'administrator' ), get_userdata( $admin )->roles );
		$this->assertSame( array( $player ), wpcm_get_linked_players( $admin ) );
	}

	public function test_player_users_none_option_unlinks() {
		$player = $this->post( 'wpcm_player' );
		$user   = self::factory()->user->create();
		wpcm_link_player_to_user( $player, $user );
		$this->submit( array( 'wpcm_link_users' => '-1' ) );

		WPCM_Meta_Box_Player_Users::save( $player, get_post( $player ) );

		$this->assertSame( '', get_post_meta( $player, '_wpcm_link_users', true ) );
		$this->assertSame( array(), wpcm_get_linked_players( $user ) );
	}

	public function test_player_users_creates_and_links_a_new_user() {
		$player = $this->post( 'wpcm_player' );
		$this->submit( array(
			'wpcm_link_users'      => '-1',
			'wpcm_create_user'     => 'newplayer@example.com',
			'wpcm_create_username' => 'newplayer',
		) );

		WPCM_Meta_Box_Player_Users::save( $player, get_post( $player ) );

		$user = get_user_by( 'email', 'newplayer@example.com' );
		$this->assertInstanceOf( WP_User::class, $user );
		$this->assertSame( 'newplayer', $user->user_login );
		$this->assertSame( (string) $user->ID, get_post_meta( $player, '_wpcm_link_users', true ) );
	}

	/**
	 * The username field is optional. Without it $player was undefined.
	 */
	public function test_player_users_creates_user_without_username_field() {
		$player = $this->post( 'wpcm_player' );
		$this->submit( array( 'wpcm_create_user' => 'nouser@example.com' ) );

		WPCM_Meta_Box_Player_Users::save( $player, get_post( $player ) );

		$user = get_user_by( 'email', 'nouser@example.com' );
		$this->assertInstanceOf( WP_User::class, $user );
		$this->assertSame( 'nouser', $user->user_login );
	}

	public function test_player_users_ignores_invalid_email() {
		$player = $this->post( 'wpcm_player' );
		$this->submit( array( 'wpcm_create_user' => 'not an email' ) );

		WPCM_Meta_Box_Player_Users::save( $player, get_post( $player ) );

		$this->assertSame( '', get_post_meta( $player, '_wpcm_link_users', true ) );
	}

	public function test_has_administrator_role() {
		$this->assertTrue( WPCM_Meta_Box_Player_Users::has_administrator_role( self::factory()->user->create( array( 'role' => 'administrator' ) ) ) );
		$this->assertFalse( WPCM_Meta_Box_Player_Users::has_administrator_role( self::factory()->user->create( array( 'role' => 'editor' ) ) ) );
		$this->assertFalse( WPCM_Meta_Box_Player_Users::has_administrator_role( 0 ) );
		$this->assertFalse( WPCM_Meta_Box_Player_Users::has_administrator_role( 'abc' ) );
	}

	/**
	 * The LIKE '%administrator%' query matched any role containing the word.
	 */
	public function test_has_administrator_role_ignores_lookalike_roles() {
		add_role( 'club_administrator', 'Club Administrator', array( 'read' => true ) );
		$user = self::factory()->user->create( array( 'role' => 'club_administrator' ) );
		$this->assertFalse( WPCM_Meta_Box_Player_Users::has_administrator_role( $user ) );
		remove_role( 'club_administrator' );
	}

	// -----------------------------------------------------------------------
	// Add player or staff to roster from their own edit screen.
	// -----------------------------------------------------------------------

	public function test_player_roster_adds_player_and_roster_terms() {
		$season = $this->term( 'wpcm_season', 'S' );
		$team   = $this->term( 'wpcm_team', 'T' );
		$roster = $this->post( 'wpcm_roster' );
		wp_set_post_terms( $roster, array( $season ), 'wpcm_season' );
		wp_set_post_terms( $roster, array( $team ), 'wpcm_team' );
		$player = $this->post( 'wpcm_player' );
		$this->submit( array( 'add_to_roster' => (string) $roster ) );

		WPCM_Meta_Box_Player_Roster::save( $player, get_post( $player ) );

		$this->assertSame( array( $player ), wpcm_get_roster_post_ids( $roster, '_wpcm_roster_players' ) );
		$this->assertSame( array( $season ), wp_get_post_terms( $player, 'wpcm_season', array( 'fields' => 'ids' ) ) );
		$this->assertSame( array( $team ), wp_get_post_terms( $player, 'wpcm_team', array( 'fields' => 'ids' ) ) );
	}

	/**
	 * The roster box stores IDs as strings, so the strict in_array() never
	 * matched and the player was added again on every save.
	 */
	public function test_player_roster_does_not_duplicate_player_already_on_roster() {
		$roster = $this->post( 'wpcm_roster' );
		$player = $this->post( 'wpcm_player' );
		update_post_meta( $roster, '_wpcm_roster_players', maybe_serialize( array( (string) $player ) ) );
		$this->submit( array( 'add_to_roster' => (string) $roster ) );

		WPCM_Meta_Box_Player_Roster::save( $player, get_post( $player ) );

		$this->assertCount( 1, (array) maybe_unserialize( get_post_meta( $roster, '_wpcm_roster_players', true ) ) );
	}

	/**
	 * A roster with no season or team set raised warnings reading $seasons[0],
	 * and an empty roster stored an empty string entry next to the player.
	 */
	public function test_player_roster_with_roster_lacking_season_and_team() {
		$roster = $this->post( 'wpcm_roster' );
		$player = $this->post( 'wpcm_player' );
		$this->submit( array( 'add_to_roster' => (string) $roster ) );

		WPCM_Meta_Box_Player_Roster::save( $player, get_post( $player ) );

		$this->assertSame( array( $player ), array_map( 'intval', (array) maybe_unserialize( get_post_meta( $roster, '_wpcm_roster_players', true ) ) ) );
	}

	public function test_player_roster_none_selected_does_nothing() {
		$player = $this->post( 'wpcm_player' );
		$this->submit( array( 'add_to_roster' => '' ) );
		WPCM_Meta_Box_Player_Roster::save( $player, get_post( $player ) );
		$this->assertSame( array(), wp_get_post_terms( $player, 'wpcm_season', array( 'fields' => 'ids' ) ) );
	}

	public function test_staff_roster_adds_staff_once() {
		$season = $this->term( 'wpcm_season', 'S' );
		$team   = $this->term( 'wpcm_team', 'T' );
		$roster = $this->post( 'wpcm_roster' );
		wp_set_post_terms( $roster, array( $season ), 'wpcm_season' );
		wp_set_post_terms( $roster, array( $team ), 'wpcm_team' );
		$staff = $this->post( 'wpcm_staff' );
		update_post_meta( $roster, '_wpcm_roster_staff', maybe_serialize( array( (string) $staff ) ) );
		$this->submit( array( 'add_to_roster' => (string) $roster ) );

		WPCM_Meta_Box_Staff_Roster::save( $staff, get_post( $staff ) );

		$this->assertCount( 1, (array) maybe_unserialize( get_post_meta( $roster, '_wpcm_roster_staff', true ) ) );

		$other = $this->post( 'wpcm_staff' );
		WPCM_Meta_Box_Staff_Roster::save( $other, get_post( $other ) );
		$this->assertSame( array( $staff, $other ), wpcm_get_roster_post_ids( $roster, '_wpcm_roster_staff' ) );
		$this->assertSame( array( $season ), wp_get_post_terms( $other, 'wpcm_season', array( 'fields' => 'ids' ) ) );
		$this->assertSame( array( $team ), wp_get_post_terms( $other, 'wpcm_team', array( 'fields' => 'ids' ) ) );
	}

	// -----------------------------------------------------------------------
	// Player position clearing (#157).
	// -----------------------------------------------------------------------

	public function test_player_details_clears_positions_when_all_deselected() {
		$player   = $this->post( 'wpcm_player' );
		$position = $this->term( 'wpcm_position', 'Striker' );
		wp_set_post_terms( $player, array( $position ), 'wpcm_position' );
		// Marker present, no tax_input[wpcm_position] = all positions deselected.
		$this->submit( array( '_wpcm_position_submitted' => '1' ) );

		WPCM_Meta_Box_Player_Details::save( $player, get_post( $player ) );

		$this->assertSame( array(), wp_get_post_terms( $player, 'wpcm_position', array( 'fields' => 'ids' ) ) );
	}

	public function test_player_details_keeps_positions_when_marker_absent() {
		$player   = $this->post( 'wpcm_player' );
		$position = $this->term( 'wpcm_position', 'Winger' );
		wp_set_post_terms( $player, array( $position ), 'wpcm_position' );
		// No marker = dropdown was not on the submitted form.
		$this->submit( array( '_wpcm_firstname' => 'Test' ) );

		WPCM_Meta_Box_Player_Details::save( $player, get_post( $player ) );

		$this->assertSame( array( $position ), wp_get_post_terms( $player, 'wpcm_position', array( 'fields' => 'ids' ) ) );
	}

	public function test_player_details_keeps_positions_without_assign_permission() {
		$player   = $this->post( 'wpcm_player' );
		$position = $this->term( 'wpcm_position', 'Defender' );
		wp_set_post_terms( $player, array( $position ), 'wpcm_position' );
		// Use user_has_cap filter to deny assign_wpcm_player_terms (remove_cap
		// does not strip capabilities granted through the administrator role).
		$deny = function( $allcaps, $caps ) {
			if ( in_array( 'assign_wpcm_player_terms', (array) $caps, true ) ) {
				$allcaps['assign_wpcm_player_terms'] = false;
			}
			return $allcaps;
		};
		add_filter( 'user_has_cap', $deny, 10, 2 );
		$this->submit( array( '_wpcm_position_submitted' => '1' ) );

		WPCM_Meta_Box_Player_Details::save( $player, get_post( $player ) );

		remove_filter( 'user_has_cap', $deny, 10 );
		$this->assertSame( array( $position ), wp_get_post_terms( $player, 'wpcm_position', array( 'fields' => 'ids' ) ) );
	}

	// -----------------------------------------------------------------------
	// Staff details.
	// -----------------------------------------------------------------------

	public function test_staff_details_saves_fields() {
		$club  = $this->post( 'wpcm_club' );
		$staff = $this->post( 'wpcm_staff' );
		$this->submit( array(
			'_wpcm_firstname'      => 'Pep',
			'_wpcm_lastname'       => 'Guardiola',
			'_wpcm_staff_club'     => (string) $club,
			'_wpcm_staff_email'    => 'pep@example.com',
			'_wpcm_staff_phone'    => '0123',
			'wpcm_dob'             => '1971-01-18',
			'_wpcm_staff_hometown' => 'Santpedor',
			'wpcm_natl'            => 'es',
		) );

		WPCM_Meta_Box_Staff_Details::save( $staff, get_post( $staff ) );

		$this->assertSame( 'Pep', get_post_meta( $staff, '_wpcm_firstname', true ) );
		$this->assertSame( 'Guardiola', get_post_meta( $staff, '_wpcm_lastname', true ) );
		$this->assertSame( (string) $club, get_post_meta( $staff, '_wpcm_staff_club', true ) );
		$this->assertSame( 'pep@example.com', get_post_meta( $staff, '_wpcm_staff_email', true ) );
		$this->assertSame( '0123', get_post_meta( $staff, '_wpcm_staff_phone', true ) );
		$this->assertSame( '1971-01-18', get_post_meta( $staff, 'wpcm_dob', true ) );
		$this->assertSame( 'Santpedor', get_post_meta( $staff, '_wpcm_staff_hometown', true ) );
		$this->assertSame( 'es', get_post_meta( $staff, 'wpcm_natl', true ) );
	}

	/**
	 * Empty values were skipped, so a staff member's email, phone, birthplace
	 * or club could never be removed once set.
	 */
	public function test_staff_details_can_clear_fields() {
		$staff = $this->post( 'wpcm_staff' );
		update_post_meta( $staff, '_wpcm_staff_email', 'old@example.com' );
		update_post_meta( $staff, '_wpcm_staff_phone', '999' );
		update_post_meta( $staff, '_wpcm_staff_hometown', 'Old Town' );
		update_post_meta( $staff, '_wpcm_lastname', 'Old' );
		update_post_meta( $staff, '_wpcm_staff_club', '12' );
		$this->submit( array(
			'_wpcm_firstname'      => 'Kept',
			'_wpcm_lastname'       => '',
			'_wpcm_staff_club'     => '',
			'_wpcm_staff_email'    => '',
			'_wpcm_staff_phone'    => '',
			'_wpcm_staff_hometown' => '',
		) );

		WPCM_Meta_Box_Staff_Details::save( $staff, get_post( $staff ) );

		$this->assertSame( '', get_post_meta( $staff, '_wpcm_staff_email', true ) );
		$this->assertSame( '', get_post_meta( $staff, '_wpcm_staff_phone', true ) );
		$this->assertSame( '', get_post_meta( $staff, '_wpcm_staff_hometown', true ) );
		$this->assertSame( '', get_post_meta( $staff, '_wpcm_lastname', true ) );
		$this->assertSame( '', get_post_meta( $staff, '_wpcm_staff_club', true ) );
		$this->assertSame( 'Kept', get_post_meta( $staff, '_wpcm_firstname', true ) );
	}

	public function test_staff_details_keeps_fields_not_on_form() {
		$staff = $this->post( 'wpcm_staff' );
		update_post_meta( $staff, '_wpcm_staff_club', '12' );
		$this->submit( array( '_wpcm_firstname' => 'Club mode' ) );

		WPCM_Meta_Box_Staff_Details::save( $staff, get_post( $staff ) );

		$this->assertSame( '12', get_post_meta( $staff, '_wpcm_staff_club', true ) );
	}

	// -----------------------------------------------------------------------
	// Staff job clearing (#157).
	// -----------------------------------------------------------------------

	public function test_staff_details_clears_jobs_when_all_deselected() {
		$staff = $this->post( 'wpcm_staff' );
		$job   = $this->term( 'wpcm_jobs', 'Manager' );
		wp_set_post_terms( $staff, array( $job ), 'wpcm_jobs' );
		// Marker present, no tax_input[wpcm_jobs] = all jobs deselected.
		$this->submit( array( '_wpcm_jobs_submitted' => '1' ) );

		WPCM_Meta_Box_Staff_Details::save( $staff, get_post( $staff ) );

		$this->assertSame( array(), wp_get_post_terms( $staff, 'wpcm_jobs', array( 'fields' => 'ids' ) ) );
	}

	public function test_staff_details_keeps_jobs_when_marker_absent() {
		$staff = $this->post( 'wpcm_staff' );
		$job   = $this->term( 'wpcm_jobs', 'Coach' );
		wp_set_post_terms( $staff, array( $job ), 'wpcm_jobs' );
		// No marker = dropdown was not on the submitted form.
		$this->submit( array( '_wpcm_firstname' => 'Test' ) );

		WPCM_Meta_Box_Staff_Details::save( $staff, get_post( $staff ) );

		$this->assertSame( array( $job ), wp_get_post_terms( $staff, 'wpcm_jobs', array( 'fields' => 'ids' ) ) );
	}

	public function test_staff_details_keeps_jobs_without_assign_permission() {
		$staff = $this->post( 'wpcm_staff' );
		$job   = $this->term( 'wpcm_jobs', 'Physio' );
		wp_set_post_terms( $staff, array( $job ), 'wpcm_jobs' );
		// Use user_has_cap filter to deny assign_wpcm_staff_terms (remove_cap
		// does not strip capabilities granted through the administrator role).
		$deny = function( $allcaps, $caps ) {
			if ( in_array( 'assign_wpcm_staff_terms', (array) $caps, true ) ) {
				$allcaps['assign_wpcm_staff_terms'] = false;
			}
			return $allcaps;
		};
		add_filter( 'user_has_cap', $deny, 10, 2 );
		$this->submit( array( '_wpcm_jobs_submitted' => '1' ) );

		WPCM_Meta_Box_Staff_Details::save( $staff, get_post( $staff ) );

		remove_filter( 'user_has_cap', $deny, 10 );
		$this->assertSame( array( $job ), wp_get_post_terms( $staff, 'wpcm_jobs', array( 'fields' => 'ids' ) ) );
	}

	// -----------------------------------------------------------------------
	// Club details.
	// -----------------------------------------------------------------------

	public function test_club_details_saves_fields() {
		$club = $this->post( 'wpcm_club' );
		$this->submit( array(
			'_wpcm_club_abbr'            => 'ABC',
			'_wpcm_club_formed'          => '1878',
			'_wpcm_club_primary_color'   => '#ff0000',
			'_wpcm_club_secondary_color' => '#000000',
			'_wpcm_club_website'         => 'https://example.com',
			'_wpcm_club_honours'         => 'League 1990',
		) );

		WPCM_Meta_Box_Club_Details::save( $club, get_post( $club ) );

		$this->assertSame( 'ABC', get_post_meta( $club, '_wpcm_club_abbr', true ) );
		$this->assertSame( '1878', get_post_meta( $club, '_wpcm_club_formed', true ) );
		$this->assertSame( '#ff0000', get_post_meta( $club, '_wpcm_club_primary_color', true ) );
		$this->assertSame( '#000000', get_post_meta( $club, '_wpcm_club_secondary_color', true ) );
		$this->assertSame( 'https://example.com', get_post_meta( $club, '_wpcm_club_website', true ) );
		$this->assertSame( 'League 1990', get_post_meta( $club, '_wpcm_club_honours', true ) );
	}

	/**
	 * Empty values were skipped, so a club's abbreviation, colours, website or
	 * honours could never be removed once set.
	 */
	public function test_club_details_can_clear_fields() {
		$club = $this->post( 'wpcm_club' );
		foreach ( array( '_wpcm_club_abbr', '_wpcm_club_formed', '_wpcm_club_primary_color', '_wpcm_club_secondary_color', '_wpcm_club_website', '_wpcm_club_honours' ) as $key ) {
			update_post_meta( $club, $key, 'old' );
		}
		$this->submit( array(
			'_wpcm_club_abbr'            => '',
			'_wpcm_club_formed'          => '',
			'_wpcm_club_primary_color'   => '',
			'_wpcm_club_secondary_color' => '',
			'_wpcm_club_website'         => '',
			'_wpcm_club_honours'         => '',
		) );

		WPCM_Meta_Box_Club_Details::save( $club, get_post( $club ) );

		foreach ( array( '_wpcm_club_abbr', '_wpcm_club_formed', '_wpcm_club_primary_color', '_wpcm_club_secondary_color', '_wpcm_club_website', '_wpcm_club_honours' ) as $key ) {
			$this->assertSame( '', get_post_meta( $club, $key, true ), $key );
		}
	}

	/**
	 * Honours is a textarea shown with nl2br(), but sanitize_text_field()
	 * flattened it onto one line.
	 */
	public function test_club_details_keeps_honours_line_breaks() {
		$club = $this->post( 'wpcm_club' );
		$this->submit( array( '_wpcm_club_honours' => "League 1990\nCup 1992" ) );

		WPCM_Meta_Box_Club_Details::save( $club, get_post( $club ) );

		$this->assertSame( "League 1990\nCup 1992", get_post_meta( $club, '_wpcm_club_honours', true ) );
	}

	// -----------------------------------------------------------------------
	// Sponsor URL.
	// -----------------------------------------------------------------------

	public function test_sponsor_saves_link_and_new_window() {
		$sponsor = $this->post( 'wpcm_sponsor' );
		$this->submit( array(
			'wpcm_link_url' => 'https://sponsor.example.com',
			'wpcm_link_nw'  => '1',
		) );

		WPCM_Meta_Box_Sponsor_Url::save( $sponsor, get_post( $sponsor ) );

		$this->assertSame( 'https://sponsor.example.com', get_post_meta( $sponsor, 'wpcm_link_url', true ) );
		$this->assertSame( '1', get_post_meta( $sponsor, 'wpcm_link_nw', true ) );
	}

	/**
	 * An unticked checkbox is not posted, so "open in new window" could never be turned off.
	 */
	public function test_sponsor_new_window_can_be_turned_off() {
		$sponsor = $this->post( 'wpcm_sponsor' );
		update_post_meta( $sponsor, 'wpcm_link_nw', '1' );
		$this->submit( array( 'wpcm_link_url' => 'https://sponsor.example.com' ) );

		WPCM_Meta_Box_Sponsor_Url::save( $sponsor, get_post( $sponsor ) );

		$this->assertSame( '', get_post_meta( $sponsor, 'wpcm_link_nw', true ) );
	}

	// -----------------------------------------------------------------------
	// Rosters.
	// -----------------------------------------------------------------------

	private function roster_with_terms( &$season, &$team, $status = 'publish' ) {
		$season = $this->term( 'wpcm_season', 'S' );
		$team   = $this->term( 'wpcm_team', 'T' );
		$roster = $this->post( 'wpcm_roster', 'Roster', $status );
		wp_set_post_terms( $roster, array( $season ), 'wpcm_season' );
		wp_set_post_terms( $roster, array( $team ), 'wpcm_team' );
		return $roster;
	}

	public function test_roster_details_sets_season_and_team() {
		$season = $this->term( 'wpcm_season', 'S' );
		$team   = $this->term( 'wpcm_team', 'T' );
		$roster = $this->post( 'wpcm_roster' );
		$this->submit( array(
			'wpcm_roster_season'    => (string) $season,
			'wpcm_roster_team'      => (string) $team,
			'roster_players_import' => '',
			'roster_staff_import'   => '',
		) );

		WPCM_Meta_Box_Roster_Details::save( $roster, get_post( $roster ) );

		$this->assertSame( array( $season ), wp_get_post_terms( $roster, 'wpcm_season', array( 'fields' => 'ids' ) ) );
		$this->assertSame( array( $team ), wp_get_post_terms( $roster, 'wpcm_team', array( 'fields' => 'ids' ) ) );
	}

	/**
	 * The staff import dropdown is always posted (empty for "None"), and the
	 * isset() check treated that as an import, wiping the roster's staff.
	 */
	public function test_roster_details_without_import_keeps_roster_staff_and_players() {
		$roster = $this->roster_with_terms( $season, $team );
		$staff  = $this->post( 'wpcm_staff' );
		$player = $this->post( 'wpcm_player' );
		update_post_meta( $roster, '_wpcm_roster_staff', maybe_serialize( array( $staff ) ) );
		update_post_meta( $roster, '_wpcm_roster_players', maybe_serialize( array( (string) $player ) ) );
		$this->submit( array(
			'wpcm_roster_season'    => (string) $season,
			'wpcm_roster_team'      => (string) $team,
			'roster_players_import' => '',
			'roster_staff_import'   => '',
		) );

		WPCM_Meta_Box_Roster_Details::save( $roster, get_post( $roster ) );

		$this->assertSame( array( $staff ), wpcm_get_roster_post_ids( $roster, '_wpcm_roster_staff' ) );
		$this->assertSame( array( $player ), wpcm_get_roster_post_ids( $roster, '_wpcm_roster_players' ) );
	}

	public function test_roster_details_imports_players_and_staff_from_another_roster() {
		$source = $this->post( 'wpcm_roster', 'Last season' );
		$player = $this->post( 'wpcm_player' );
		$staff  = $this->post( 'wpcm_staff' );
		update_post_meta( $source, '_wpcm_roster_players', maybe_serialize( array( (string) $player ) ) );
		update_post_meta( $source, '_wpcm_roster_staff', maybe_serialize( array( $staff ) ) );

		$roster = $this->roster_with_terms( $season, $team, 'draft' );
		$this->submit( array(
			'wpcm_roster_season'    => (string) $season,
			'wpcm_roster_team'      => (string) $team,
			'roster_players_import' => (string) $source,
			'roster_staff_import'   => (string) $source,
		) );

		WPCM_Meta_Box_Roster_Details::save( $roster, get_post( $roster ) );

		$this->assertSame( array( $player ), wpcm_get_roster_post_ids( $roster, '_wpcm_roster_players' ) );
		$this->assertSame( array( $staff ), wpcm_get_roster_post_ids( $roster, '_wpcm_roster_staff' ) );
		$this->assertSame( array( $season ), wp_get_post_terms( $player, 'wpcm_season', array( 'fields' => 'ids' ) ) );
		$this->assertSame( array( $team ), wp_get_post_terms( $staff, 'wpcm_team', array( 'fields' => 'ids' ) ) );
	}

	/**
	 * Importing into a roster with no season or team set read $teams[0] on false.
	 */
	public function test_roster_details_import_into_roster_without_terms() {
		$source = $this->post( 'wpcm_roster', 'Source' );
		$player = $this->post( 'wpcm_player' );
		update_post_meta( $source, '_wpcm_roster_players', maybe_serialize( array( (string) $player ) ) );
		$roster = $this->post( 'wpcm_roster', 'No terms', 'draft' );
		$this->submit( array(
			'roster_players_import' => (string) $source,
			'roster_staff_import'   => '',
		) );

		WPCM_Meta_Box_Roster_Details::save( $roster, get_post( $roster ) );

		$this->assertSame( array( $player ), wpcm_get_roster_post_ids( $roster, '_wpcm_roster_players' ) );
	}

	public function test_roster_players_saves_list_and_assigns_terms() {
		$roster = $this->roster_with_terms( $season, $team );
		$a      = $this->post( 'wpcm_player' );
		$b      = $this->post( 'wpcm_player' );
		$this->submit( array(
			'wpcm_roster_players_submitted' => '1',
			'wpcm_roster_players'           => array( (string) $a, (string) $b ),
		) );

		WPCM_Meta_Box_Roster_Players::save( $roster, get_post( $roster ) );

		$this->assertSame( array( $a, $b ), wpcm_get_roster_post_ids( $roster, '_wpcm_roster_players' ) );
		$this->assertSame( array( $team ), wp_get_post_terms( $b, 'wpcm_team', array( 'fields' => 'ids' ) ) );
		$this->assertSame( array( $season ), wp_get_post_terms( $b, 'wpcm_season', array( 'fields' => 'ids' ) ) );
	}

	/**
	 * Removing every player from a roster posts no wpcm_roster_players field,
	 * and the old list was kept.
	 */
	public function test_roster_players_can_be_emptied() {
		$roster = $this->roster_with_terms( $season, $team );
		$player = $this->post( 'wpcm_player' );
		update_post_meta( $roster, '_wpcm_roster_players', maybe_serialize( array( (string) $player ) ) );
		$this->submit( array( 'wpcm_roster_players_submitted' => '1' ) );

		WPCM_Meta_Box_Roster_Players::save( $roster, get_post( $roster ) );

		$this->assertSame( array( 0 ), wpcm_get_roster_post_ids( $roster, '_wpcm_roster_players' ) );
	}

	public function test_roster_players_kept_when_box_not_on_form() {
		$roster = $this->roster_with_terms( $season, $team, 'draft' );
		$player = $this->post( 'wpcm_player' );
		update_post_meta( $roster, '_wpcm_roster_players', maybe_serialize( array( (string) $player ) ) );
		$this->submit( array() );

		WPCM_Meta_Box_Roster_Players::save( $roster, get_post( $roster ) );

		$this->assertSame( array( $player ), wpcm_get_roster_post_ids( $roster, '_wpcm_roster_players' ) );
	}

	/**
	 * On a published roster the details box imports first, then the players
	 * box saved the list on screen over the top, so the import was lost.
	 */
	public function test_roster_import_survives_the_players_box_save() {
		$source   = $this->post( 'wpcm_roster', 'Source' );
		$imported = $this->post( 'wpcm_player' );
		update_post_meta( $source, '_wpcm_roster_players', maybe_serialize( array( (string) $imported ) ) );

		$roster   = $this->roster_with_terms( $season, $team );
		$existing = $this->post( 'wpcm_player' );
		update_post_meta( $roster, '_wpcm_roster_players', maybe_serialize( array( (string) $existing ) ) );
		$this->submit( array(
			'wpcm_roster_season'            => (string) $season,
			'wpcm_roster_team'              => (string) $team,
			'roster_players_import'         => (string) $source,
			'roster_staff_import'           => '',
			'wpcm_roster_players_submitted' => '1',
			'wpcm_roster_players'           => array( (string) $existing ),
		) );

		WPCM_Meta_Box_Roster_Details::save( $roster, get_post( $roster ) );
		WPCM_Meta_Box_Roster_Players::save( $roster, get_post( $roster ) );

		$ids      = wpcm_get_roster_post_ids( $roster, '_wpcm_roster_players' );
		$expected = array( $existing, $imported );
		sort( $ids );
		sort( $expected );
		$this->assertSame( $expected, $ids );
	}

	public function test_roster_staff_saves_list_and_assigns_terms() {
		$roster = $this->roster_with_terms( $season, $team );
		$a      = $this->post( 'wpcm_staff' );
		$b      = $this->post( 'wpcm_staff' );
		$this->submit( array(
			'wpcm_roster_staff_submitted' => '1',
			'wpcm_roster_staff'           => array( (string) $a, (string) $b ),
		) );

		WPCM_Meta_Box_Roster_Staff::save( $roster, get_post( $roster ) );

		$this->assertSame( array( $a, $b ), wpcm_get_roster_post_ids( $roster, '_wpcm_roster_staff' ) );
		$this->assertSame( array( $team ), wp_get_post_terms( $b, 'wpcm_team', array( 'fields' => 'ids' ) ) );
		$this->assertSame( array( $season ), wp_get_post_terms( $b, 'wpcm_season', array( 'fields' => 'ids' ) ) );
	}

	public function test_roster_staff_saves_and_empties_list() {
		$roster = $this->roster_with_terms( $season, $team );
		$staff  = $this->post( 'wpcm_staff' );
		$this->submit( array(
			'wpcm_roster_staff_submitted' => '1',
			'wpcm_roster_staff'           => array( (string) $staff ),
		) );
		WPCM_Meta_Box_Roster_Staff::save( $roster, get_post( $roster ) );
		$this->assertSame( array( $staff ), wpcm_get_roster_post_ids( $roster, '_wpcm_roster_staff' ) );

		$this->submit( array( 'wpcm_roster_staff_submitted' => '1' ) );
		WPCM_Meta_Box_Roster_Staff::save( $roster, get_post( $roster ) );
		$this->assertSame( array( 0 ), wpcm_get_roster_post_ids( $roster, '_wpcm_roster_staff' ) );
	}

	/**
	 * The staff box is only on published rosters. Saving a draft posted no
	 * staff field and wiped the roster's staff.
	 */
	public function test_roster_staff_kept_when_box_not_on_form() {
		$roster = $this->roster_with_terms( $season, $team, 'draft' );
		$staff  = $this->post( 'wpcm_staff' );
		update_post_meta( $roster, '_wpcm_roster_staff', maybe_serialize( array( $staff ) ) );
		$this->submit( array() );

		WPCM_Meta_Box_Roster_Staff::save( $roster, get_post( $roster ) );

		$this->assertSame( array( $staff ), wpcm_get_roster_post_ids( $roster, '_wpcm_roster_staff' ) );
	}
}

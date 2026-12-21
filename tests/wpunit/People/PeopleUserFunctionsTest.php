<?php
/**
 * Tests for includes/wpcm-user-functions.php.
 */
class PeopleUserFunctionsTest extends WPCMTestCase {

	public function _tearDown() {
		wp_set_current_user( 0 );
		parent::_tearDown();
	}

	// -----------------------------------------------------------------------
	// Admin bar.
	// -----------------------------------------------------------------------

	public function test_admin_bar_hidden_for_players_and_subscribers() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'player' ) ) );
		$this->assertFalse( wpcm_disable_admin_bar( true ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertFalse( wpcm_disable_admin_bar( true ) );
	}

	public function test_admin_bar_kept_for_editors_and_admins() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertTrue( wpcm_disable_admin_bar( true ) );
		$this->assertFalse( wpcm_disable_admin_bar( false ), 'Never turns the bar on.' );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertTrue( wpcm_disable_admin_bar( true ) );
	}

	// -----------------------------------------------------------------------
	// wpcm_create_new_user().
	// -----------------------------------------------------------------------

	public function test_create_user_rejects_bad_or_existing_email() {
		$this->assertNull( wpcm_create_new_user( '' ) );
		$this->assertNull( wpcm_create_new_user( 'not-an-email' ) );

		self::factory()->user->create( array( 'user_email' => 'taken@example.com' ) );
		$this->assertNull( wpcm_create_new_user( 'taken@example.com' ) );
	}

	public function test_create_user_with_username_and_password() {
		$id = wpcm_create_new_user( 'keeper@example.com', 'Goal Keeper', 'secret-pass' );
		$this->assertIsInt( $id );

		$user = get_userdata( $id );
		$this->assertSame( 'Goal Keeper', $user->user_login );
		$this->assertSame( array( 'player' ), $user->roles );
		$this->assertTrue( wp_check_password( 'secret-pass', $user->user_pass, $id ) );
	}

	public function test_create_user_rejects_existing_or_invalid_username() {
		self::factory()->user->create( array( 'user_login' => 'striker' ) );
		$this->assertNull( wpcm_create_new_user( 'new1@example.com', 'striker' ) );
		$this->assertNull( wpcm_create_new_user( 'new2@example.com', '<>' ) );
	}

	/**
	 * When wp_insert_user() failed, its WP_Error was passed to
	 * wp_new_user_notification() and the created-user action.
	 */
	public function test_create_user_returns_error_when_insert_fails() {
		$fired  = false;
		$action = function () use ( &$fired ) {
			$fired = true;
		};
		add_action( 'wpclubmanager_created_user', $action );
		$result = wpcm_create_new_user( 'long@example.com', str_repeat( 'a', 61 ) );
		remove_action( 'wpclubmanager_created_user', $action );

		$this->assertWPError( $result );
		$this->assertFalse( $fired, 'No created-user action for a failed insert.' );
	}

	public function test_create_user_derives_unique_username_from_email() {
		self::factory()->user->create( array( 'user_login' => 'winger' ) );
		self::factory()->user->create( array( 'user_login' => 'winger1' ) );

		$id = wpcm_create_new_user( 'winger@example.com' );
		$this->assertSame( 'winger2', get_userdata( $id )->user_login );
	}

	public function test_create_user_fires_action_with_generated_password_flag() {
		$seen   = array();
		$action = function ( $user_id, $data, $generated ) use ( &$seen ) {
			$seen[] = array( $user_id, $data['role'], $generated );
		};
		add_action( 'wpclubmanager_created_user', $action, 10, 3 );
		$id = wpcm_create_new_user( 'midfield@example.com' );
		remove_action( 'wpclubmanager_created_user', $action, 10 );

		$this->assertSame( array( array( $id, 'player', true ) ), $seen );
	}

	public function test_create_user_data_is_filterable() {
		$filter = function ( $data ) {
			$data['role'] = 'subscriber';
			return $data;
		};
		add_filter( 'wpclubmanager_new_user_data', $filter );
		$id = wpcm_create_new_user( 'filtered@example.com' );
		remove_filter( 'wpclubmanager_new_user_data', $filter );

		$this->assertSame( array( 'subscriber' ), get_userdata( $id )->roles );
	}

	// -----------------------------------------------------------------------
	// Linking players.
	// -----------------------------------------------------------------------

	public function test_link_moves_player_between_users() {
		$player = self::factory()->post->create( array( 'post_type' => 'wpcm_player' ) );
		$first  = self::factory()->user->create();
		$second = self::factory()->user->create();

		wpcm_link_player_to_user( $player, $first );
		wpcm_link_player_to_user( $player, $first );
		$this->assertSame( array( $player ), wpcm_get_linked_players( $first ), 'Linking twice must not duplicate.' );

		wpcm_link_player_to_user( $player, (string) $second );
		$this->assertSame( array(), wpcm_get_linked_players( $first ) );
		$this->assertSame( array( $player ), wpcm_get_linked_players( $second ) );
		$this->assertSame( (string) $second, get_post_meta( $player, '_wpcm_link_users', true ) );

		wpcm_link_player_to_user( $player, 0 );
		$this->assertSame( array(), wpcm_get_linked_players( $second ) );
		$this->assertSame( '', get_post_meta( $player, '_wpcm_link_users', true ) );
	}

	public function test_link_with_minus_one_unlinks() {
		$player = self::factory()->post->create( array( 'post_type' => 'wpcm_player' ) );
		$user   = self::factory()->user->create();
		wpcm_link_player_to_user( $player, $user );
		wpcm_link_player_to_user( $player, -1 );

		$this->assertSame( array(), wpcm_get_linked_players( $user ) );
		$this->assertSame( '', get_post_meta( $player, '_wpcm_link_users', true ) );
	}

	public function test_get_linked_players_for_empty_user() {
		$this->assertSame( array(), wpcm_get_linked_players( 0 ) );
		$this->assertSame( array(), wpcm_get_linked_players( null ) );
	}

	// -----------------------------------------------------------------------
	// Role and capability guards.
	// -----------------------------------------------------------------------

	public function test_editable_roles_hide_administrator_from_non_admins() {
		$roles = array(
			'administrator' => array(),
			'player'        => array(),
		);

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( array( 'player' ), array_keys( wpcm_modify_editable_roles( $roles ) ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( array( 'administrator', 'player' ), array_keys( wpcm_modify_editable_roles( $roles ) ) );
	}

	public function test_map_meta_cap_blocks_non_admins_editing_admins() {
		$admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		$player = self::factory()->user->create( array( 'role' => 'player' ) );

		wp_set_current_user( $editor );
		foreach ( array( 'edit_user', 'remove_user', 'promote_user', 'delete_user' ) as $cap ) {
			$this->assertContains( 'do_not_allow', wpcm_modify_map_meta_cap( array( 'edit_users' ), $cap, $editor, array( $admin ) ), $cap );
		}
		$this->assertNotContains( 'do_not_allow', wpcm_modify_map_meta_cap( array( 'edit_users' ), 'edit_user', $editor, array( $player ) ) );
		$this->assertNotContains( 'do_not_allow', wpcm_modify_map_meta_cap( array( 'edit_users' ), 'edit_user', $editor, array( $editor ) ), 'Editing yourself is left alone.' );
		$this->assertNotContains( 'do_not_allow', wpcm_modify_map_meta_cap( array( 'edit_posts' ), 'edit_post', $editor, array( $admin ) ) );

		wp_set_current_user( $admin );
		$this->assertNotContains( 'do_not_allow', wpcm_modify_map_meta_cap( array( 'edit_users' ), 'edit_user', $admin, array( $admin ) ) );
		$other_admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->assertNotContains( 'do_not_allow', wpcm_modify_map_meta_cap( array( 'edit_users' ), 'edit_user', $admin, array( $other_admin ) ) );
	}

	public function test_player_author_archive_redirects_home() {
		$player = self::factory()->user->create( array( 'role' => 'player' ) );
		self::factory()->post->create( array( 'post_author' => $player ) );
		$this->go_to( get_author_posts_url( $player ) );
		$this->assertTrue( is_author() );

		$redirect = function ( $location ) {
			throw new RuntimeException( 'redirect:' . $location );
		};
		add_filter( 'wp_redirect', $redirect );
		try {
			wpcm_disable_author_archives_for_players();
			$this->fail( 'Expected a redirect.' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'redirect:' . home_url(), $e->getMessage() );
		} finally {
			remove_filter( 'wp_redirect', $redirect );
		}
	}

	public function test_non_player_author_archive_is_left_alone() {
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		self::factory()->post->create( array( 'post_author' => $author ) );
		$this->go_to( get_author_posts_url( $author ) );

		$redirect = function ( $location ) {
			throw new RuntimeException( 'redirect:' . $location );
		};
		add_filter( 'wp_redirect', $redirect );
		wpcm_disable_author_archives_for_players();
		remove_filter( 'wp_redirect', $redirect );
		$this->assertTrue( is_author() );
	}
}

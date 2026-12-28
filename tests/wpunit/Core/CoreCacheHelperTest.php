<?php
/**
 * Tests for WPCM_Cache_Helper: transient naming, key tracking, invalidation,
 * cache version system, and the "clear transients" AJAX action.
 */

class CoreCacheHelperTest extends WPCMTestCase {

	public function _setUp() {
		parent::_setUp();
		delete_option( 'wpcm_transient_keys' );
		delete_option( 'wpcm_cache_version' );
	}

	public function _tearDown() {
		unset( $_POST['wpcm_nonce'], $_REQUEST['wpcm_nonce'] );
		remove_all_filters( 'wp_die_ajax_handler' );
		remove_all_filters( 'wp_die_handler' );
		parent::_tearDown();
	}

	/**
	 * Run an AJAX callback with wp_die() turned into an exception.
	 *
	 * @param callable $callback Handler.
	 * @return array{0:string,1:bool} Output and whether wp_die() was called.
	 */
	private function run_ajax( $callback ) {
		$handler = function () {
			return function ( $message ) {
				throw new WPDieException( is_scalar( $message ) ? (string) $message : '' );
			};
		};
		add_filter( 'wp_die_ajax_handler', $handler );
		add_filter( 'wp_die_handler', $handler );

		$died = false;
		ob_start();
		try {
			call_user_func( $callback );
		} catch ( WPDieException $e ) {
			$died = true;
			echo esc_html( $e->getMessage() );
		}
		$output = ob_get_clean();

		return array( $output, $died );
	}

	// -----------------------------------------------------------------------
	// Hook registration
	// -----------------------------------------------------------------------

	public function test_actions_are_registered() {
		$this->assertNotFalse( has_action( 'delete_plugin_transients', array( 'WPCM_Cache_Helper', 'delete_plugin_transients' ) ) );
		$this->assertNotFalse( has_action( 'wp_ajax_wpcm_clear_transients' ) );
		// update_plugin_transient_keys is kept as a no-op for backwards compat.
		$this->assertNotFalse( has_action( 'update_plugin_transient_keys' ) );
	}

	public function test_clear_transients_is_not_available_to_logged_out_users() {
		$this->assertFalse( has_action( 'wp_ajax_nopriv_wpcm_clear_transients' ) );
	}

	// -----------------------------------------------------------------------
	// create_plugin_transient_name()
	// -----------------------------------------------------------------------

	public function test_transient_name_is_prefixed_with_type() {
		$name = WPCM_Cache_Helper::create_plugin_transient_name( array( 'limit' => '5' ), 'match_list' );
		$this->assertStringStartsWith( 'wpcm_match_list_', $name );
	}

	public function test_transient_name_defaults_to_players_type() {
		$name = WPCM_Cache_Helper::create_plugin_transient_name( array( 'limit' => '5' ) );
		$this->assertStringStartsWith( 'wpcm_players_', $name );
	}

	public function test_transient_name_fits_in_option_name_column() {
		// _transient_timeout_ prefix (19) + name must fit in 191 chars.
		$name = WPCM_Cache_Helper::create_plugin_transient_name( array_fill( 0, 50, str_repeat( 'x', 50 ) ), 'staff_gallery' );
		$this->assertLessThanOrEqual( 172, strlen( $name ) );
	}

	public function test_transient_name_is_stable_for_same_atts() {
		$atts = array(
			'limit' => '5',
			'comp'  => '3',
		);
		$this->assertSame(
			WPCM_Cache_Helper::create_plugin_transient_name( $atts, 'match_list' ),
			WPCM_Cache_Helper::create_plugin_transient_name( $atts, 'match_list' )
		);
	}

	public function test_transient_name_differs_for_different_values() {
		$this->assertNotSame(
			WPCM_Cache_Helper::create_plugin_transient_name( array( 'limit' => '5' ), 'match_list' ),
			WPCM_Cache_Helper::create_plugin_transient_name( array( 'limit' => '6' ), 'match_list' )
		);
	}

	/**
	 * [match_list limit="5"] and [match_list comp="5"] must not share a cache
	 * entry, otherwise one shortcode shows the other's output.
	 */
	public function test_transient_name_differs_when_same_value_is_in_different_attribute() {
		$this->assertNotSame(
			WPCM_Cache_Helper::create_plugin_transient_name( array( 'limit' => '5' ), 'match_list' ),
			WPCM_Cache_Helper::create_plugin_transient_name( array( 'comp' => '5' ), 'match_list' )
		);
	}

	public function test_transient_name_differs_for_different_types() {
		$atts = array( 'id' => '9' );
		$this->assertNotSame(
			WPCM_Cache_Helper::create_plugin_transient_name( $atts, 'player_list' ),
			WPCM_Cache_Helper::create_plugin_transient_name( $atts, 'staff_list' )
		);
	}

	/**
	 * Before WordPress 6.5 a shortcode used without attributes received '' as
	 * $atts, which made implode() throw a TypeError on PHP 8.
	 */
	public function test_transient_name_accepts_empty_string_atts() {
		$name = WPCM_Cache_Helper::create_plugin_transient_name( '', 'match_list' );
		$this->assertStringStartsWith( 'wpcm_match_list_', $name );
	}

	public function test_transient_name_accepts_nested_array_values() {
		$name = WPCM_Cache_Helper::create_plugin_transient_name( array( 'columns' => array( 'a', 'b' ) ), 'player_list' );
		$this->assertStringStartsWith( 'wpcm_player_list_', $name );
	}

	public function test_match_list_shortcode_with_cache_enabled_and_empty_atts_does_not_fatal() {
		update_option( 'wpcm_disable_cache', 'no' );
		ob_start();
		WPCM_Shortcode_Match_List::output( '' );
		$output = ob_get_clean();
		$this->assertIsString( $output );
	}

	// -----------------------------------------------------------------------
	// update_plugin_transient_keys() / delete_plugin_transients()
	// -----------------------------------------------------------------------

	/**
	 * update_plugin_transient_keys is a no-op — versioning replaces key tracking.
	 * Calling it must not write the wpcm_transient_keys option.
	 */
	public function test_update_keys_is_noop_does_not_write_option() {
		WPCM_Cache_Helper::update_plugin_transient_keys( 'wpcm_players_abc' );
		$this->assertFalse( get_option( 'wpcm_transient_keys' ) );
	}

	/**
	 * Before WP 5.5 deleted_post passes only the post ID. The handler must not
	 * require the post object, or deleting any post is a fatal error.
	 */
	public function test_post_deleted_handler_accepts_only_the_post_id() {
		$before = WPCM_Cache_Helper::get_cache_version();
		WPCM_Cache_Helper::maybe_bump_on_post_deleted( 123 );
		$this->assertGreaterThan( $before, WPCM_Cache_Helper::get_cache_version() );
	}

	public function test_post_deleted_handler_ignores_other_post_types() {
		$post   = self::factory()->post->create_and_get();
		$before = WPCM_Cache_Helper::get_cache_version();
		WPCM_Cache_Helper::maybe_bump_on_post_deleted( $post->ID, $post );
		$this->assertSame( $before, WPCM_Cache_Helper::get_cache_version() );
	}

	/**
	 * delete_plugin_transients now bumps the cache version rather than
	 * deleting individual transients. The shortcode will generate a new key
	 * on the next request, so stale data becomes unreachable.
	 */
	public function test_delete_transients_bumps_version() {
		$before = WPCM_Cache_Helper::get_cache_version();
		WPCM_Cache_Helper::delete_plugin_transients();
		$this->assertGreaterThan( $before, WPCM_Cache_Helper::get_cache_version() );
	}

	/**
	 * After delete_plugin_transients fires, a shortcode using the same
	 * attributes will get a different transient key, so the old cached
	 * output is unreachable (effectively invalidated).
	 */
	public function test_saving_a_player_shortcode_cache_is_invalidated_by_delete_action() {
		update_option( 'wpcm_disable_cache', 'no' );
		$atts        = array( 'id' => '1' );
		$name_before = WPCM_Cache_Helper::create_plugin_transient_name( $atts, 'players' );
		set_transient( $name_before, 'stale', HOUR_IN_SECONDS );

		do_action( 'delete_plugin_transients' );

		$name_after = WPCM_Cache_Helper::create_plugin_transient_name( $atts, 'players' );
		$this->assertNotSame( $name_before, $name_after, 'Key must change after delete action so old cache is unreachable' );
		// The old transient data is now orphaned (will expire naturally).
		$this->assertSame( 'stale', get_transient( $name_before ), 'Orphaned transient still exists under old key' );
		// The new key has no cached value yet.
		$this->assertFalse( get_transient( $name_after ), 'New key must not return stale data' );
	}

	// -----------------------------------------------------------------------
	// wpcm_clear_transients AJAX
	// -----------------------------------------------------------------------

	/**
	 * The handler is registered as array( __CLASS__, ... ) so it is called
	 * statically. As a non-static method that is a fatal error on PHP 8.
	 */
	public function test_clear_transients_ajax_callback_is_callable_as_registered() {
		$this->assertTrue( is_callable( array( 'WPCM_Cache_Helper', 'wpcm_clear_transients' ) ) );
		$method = new ReflectionMethod( 'WPCM_Cache_Helper', 'wpcm_clear_transients' );
		$this->assertTrue( $method->isStatic() );
	}

	public function test_clear_transients_rejects_missing_nonce() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_transient( 'wpcm_players_keep', 'cached', HOUR_IN_SECONDS );
		WPCM_Cache_Helper::update_plugin_transient_keys( 'wpcm_players_keep' );

		list( , $died ) = $this->run_ajax( array( 'WPCM_Cache_Helper', 'wpcm_clear_transients' ) );

		$this->assertTrue( $died );
		$this->assertSame( 'cached', get_transient( 'wpcm_players_keep' ) );
	}

	public function test_clear_transients_rejects_bad_nonce() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_POST['wpcm_nonce'] = 'not-a-nonce';
		$_REQUEST['wpcm_nonce'] = $_POST['wpcm_nonce'];
		set_transient( 'wpcm_players_keep', 'cached', HOUR_IN_SECONDS );
		WPCM_Cache_Helper::update_plugin_transient_keys( 'wpcm_players_keep' );

		list( , $died ) = $this->run_ajax( array( 'WPCM_Cache_Helper', 'wpcm_clear_transients' ) );

		$this->assertTrue( $died );
		$this->assertSame( 'cached', get_transient( 'wpcm_players_keep' ) );
	}

	public function test_clear_transients_rejects_user_without_capability() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$_POST['wpcm_nonce'] = wp_create_nonce( 'wpcm-nonce' );
		$_REQUEST['wpcm_nonce'] = $_POST['wpcm_nonce'];
		set_transient( 'wpcm_players_keep', 'cached', HOUR_IN_SECONDS );
		WPCM_Cache_Helper::update_plugin_transient_keys( 'wpcm_players_keep' );

		list( , $died ) = $this->run_ajax( array( 'WPCM_Cache_Helper', 'wpcm_clear_transients' ) );

		$this->assertTrue( $died );
		$this->assertSame( 'cached', get_transient( 'wpcm_players_keep' ) );
	}

	public function test_clear_transients_clears_for_admin_with_valid_nonce() {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		get_userdata( $admin )->add_cap( 'manage_wpclubmanager' );
		wp_set_current_user( $admin );
		$_POST['wpcm_nonce'] = wp_create_nonce( 'wpcm-nonce' );
		$_REQUEST['wpcm_nonce'] = $_POST['wpcm_nonce'];

		$before = WPCM_Cache_Helper::get_cache_version();

		list( , $died ) = $this->run_ajax( array( 'WPCM_Cache_Helper', 'wpcm_clear_transients' ) );

		$this->assertTrue( $died, 'Handler should end the request through wp_die()' );
		$this->assertGreaterThan( $before, WPCM_Cache_Helper::get_cache_version(), 'Cache version should be bumped after AJAX clear' );
	}

	// -----------------------------------------------------------------------
	// Cache version system (#146)
	// -----------------------------------------------------------------------

	public function test_cache_version_starts_at_one_on_fresh_install() {
		$this->assertSame( 1, WPCM_Cache_Helper::get_cache_version() );
	}

	public function test_bump_cache_version_increments_the_version() {
		$before = WPCM_Cache_Helper::get_cache_version();
		WPCM_Cache_Helper::bump_cache_version();
		$this->assertSame( $before + 1, WPCM_Cache_Helper::get_cache_version() );
	}

	public function test_transient_name_includes_cache_version() {
		$name = WPCM_Cache_Helper::create_plugin_transient_name( array( 'limit' => '5' ), 'match_list' );
		$version = WPCM_Cache_Helper::get_cache_version();
		$this->assertStringContainsString( (string) $version, $name );
	}

	public function test_transient_name_changes_after_bump() {
		$atts = array( 'comp' => '1' );
		$before = WPCM_Cache_Helper::create_plugin_transient_name( $atts, 'match_list' );
		WPCM_Cache_Helper::bump_cache_version();
		$after = WPCM_Cache_Helper::create_plugin_transient_name( $atts, 'match_list' );
		$this->assertNotSame( $before, $after );
	}

	// -----------------------------------------------------------------------
	// Invalidation triggers (#146)
	// -----------------------------------------------------------------------

	public function test_saving_a_match_bumps_cache_version() {
		$before  = WPCM_Cache_Helper::get_cache_version();
		$post_id = self::factory()->post->create( array( 'post_type' => 'wpcm_match', 'post_status' => 'publish' ) );
		$this->assertGreaterThan( $before, WPCM_Cache_Helper::get_cache_version() );
	}

	public function test_saving_a_player_bumps_cache_version() {
		$before  = WPCM_Cache_Helper::get_cache_version();
		self::factory()->post->create( array( 'post_type' => 'wpcm_player', 'post_status' => 'publish' ) );
		$this->assertGreaterThan( $before, WPCM_Cache_Helper::get_cache_version() );
	}

	public function test_saving_a_staff_bumps_cache_version() {
		$before = WPCM_Cache_Helper::get_cache_version();
		self::factory()->post->create( array( 'post_type' => 'wpcm_staff', 'post_status' => 'publish' ) );
		$this->assertGreaterThan( $before, WPCM_Cache_Helper::get_cache_version() );
	}

	public function test_saving_a_club_bumps_cache_version() {
		$before = WPCM_Cache_Helper::get_cache_version();
		self::factory()->post->create( array( 'post_type' => 'wpcm_club', 'post_status' => 'publish' ) );
		$this->assertGreaterThan( $before, WPCM_Cache_Helper::get_cache_version() );
	}

	public function test_trashing_a_match_bumps_cache_version() {
		$post_id = self::factory()->post->create( array( 'post_type' => 'wpcm_match', 'post_status' => 'publish' ) );
		// Reset version after the create above.
		delete_option( 'wpcm_cache_version' );
		$before = WPCM_Cache_Helper::get_cache_version();

		wp_trash_post( $post_id );

		$this->assertGreaterThan( $before, WPCM_Cache_Helper::get_cache_version() );
	}

	public function test_untrashing_a_match_bumps_cache_version() {
		$post_id = self::factory()->post->create( array( 'post_type' => 'wpcm_match', 'post_status' => 'publish' ) );
		wp_trash_post( $post_id );
		delete_option( 'wpcm_cache_version' );
		$before = WPCM_Cache_Helper::get_cache_version();

		wp_untrash_post( $post_id );

		$this->assertGreaterThan( $before, WPCM_Cache_Helper::get_cache_version() );
	}

	public function test_deleting_a_match_bumps_cache_version() {
		$post_id = self::factory()->post->create( array( 'post_type' => 'wpcm_match', 'post_status' => 'publish' ) );
		delete_option( 'wpcm_cache_version' );
		$before = WPCM_Cache_Helper::get_cache_version();

		wp_delete_post( $post_id, true );

		$this->assertGreaterThan( $before, WPCM_Cache_Helper::get_cache_version() );
	}

	public function test_saving_wpcm_settings_bumps_cache_version() {
		$before = WPCM_Cache_Helper::get_cache_version();
		do_action( 'wpclubmanager_settings_saved' );
		$this->assertGreaterThan( $before, WPCM_Cache_Helper::get_cache_version() );
	}

	public function test_import_end_bumps_cache_version() {
		$before = WPCM_Cache_Helper::get_cache_version();
		do_action( 'import_end' );
		$this->assertGreaterThan( $before, WPCM_Cache_Helper::get_cache_version() );
	}

	public function test_creating_a_wpcm_comp_term_bumps_cache_version() {
		$before = WPCM_Cache_Helper::get_cache_version();
		wp_insert_term( 'Test Competition', 'wpcm_comp' );
		$this->assertGreaterThan( $before, WPCM_Cache_Helper::get_cache_version() );
	}

	public function test_editing_a_wpcm_season_term_bumps_cache_version() {
		$term   = wp_insert_term( 'Test Season', 'wpcm_season' );
		delete_option( 'wpcm_cache_version' );
		$before = WPCM_Cache_Helper::get_cache_version();

		wp_update_term( $term['term_id'], 'wpcm_season', array( 'name' => 'Test Season Updated' ) );

		$this->assertGreaterThan( $before, WPCM_Cache_Helper::get_cache_version() );
	}

	public function test_deleting_a_wpcm_venue_term_bumps_cache_version() {
		$term   = wp_insert_term( 'Test Venue', 'wpcm_venue' );
		delete_option( 'wpcm_cache_version' );
		$before = WPCM_Cache_Helper::get_cache_version();

		wp_delete_term( $term['term_id'], 'wpcm_venue' );

		$this->assertGreaterThan( $before, WPCM_Cache_Helper::get_cache_version() );
	}

	/**
	 * "Done when: WPUnit tests show a cached [match_list] changes after a match is saved."
	 */
	public function test_match_list_cache_key_changes_after_match_save() {
		$atts   = array( 'limit' => '5' );
		$before = WPCM_Cache_Helper::create_plugin_transient_name( $atts, 'match_list' );

		delete_option( 'wpcm_cache_version' );
		self::factory()->post->create( array( 'post_type' => 'wpcm_match', 'post_status' => 'publish' ) );

		$after = WPCM_Cache_Helper::create_plugin_transient_name( $atts, 'match_list' );
		$this->assertNotSame( $before, $after, 'Cache key must differ after a match is saved' );
	}

	/**
	 * "Done when: WPUnit tests show a cached [match_list] changes after trashing a match."
	 */
	public function test_match_list_cache_key_changes_after_match_trash() {
		$post_id = self::factory()->post->create( array( 'post_type' => 'wpcm_match', 'post_status' => 'publish' ) );
		$atts    = array( 'limit' => '5' );

		delete_option( 'wpcm_cache_version' );
		$before = WPCM_Cache_Helper::create_plugin_transient_name( $atts, 'match_list' );

		wp_trash_post( $post_id );

		$after = WPCM_Cache_Helper::create_plugin_transient_name( $atts, 'match_list' );
		$this->assertNotSame( $before, $after, 'Cache key must differ after trashing a match' );
	}

	/**
	 * "Done when: WPUnit tests show a cached [match_list] changes after saving settings."
	 */
	public function test_match_list_cache_key_changes_after_settings_save() {
		$atts   = array( 'limit' => '5' );
		$before = WPCM_Cache_Helper::create_plugin_transient_name( $atts, 'match_list' );

		do_action( 'wpclubmanager_settings_saved' );

		$after = WPCM_Cache_Helper::create_plugin_transient_name( $atts, 'match_list' );
		$this->assertNotSame( $before, $after, 'Cache key must differ after settings are saved' );
	}

	/**
	 * "Done when: old keys are no longer written."
	 * update_plugin_transient_keys must be a no-op — it must NOT grow the tracked-keys list.
	 */
	public function test_update_plugin_transient_keys_is_a_noop() {
		delete_option( 'wpcm_transient_keys' );
		do_action( 'update_plugin_transient_keys', 'wpcm_some_key' );
		$this->assertFalse( get_option( 'wpcm_transient_keys' ), 'Transient key list must not be written — versioning replaces key tracking' );
	}

	/**
	 * delete_plugin_transients must bump the version instead of deleting individual transients.
	 */
	public function test_delete_plugin_transients_bumps_cache_version() {
		$before = WPCM_Cache_Helper::get_cache_version();
		do_action( 'delete_plugin_transients' );
		$this->assertGreaterThan( $before, WPCM_Cache_Helper::get_cache_version() );
	}

	/**
	 * Non-WPCM post types must NOT bump the version.
	 */
	public function test_saving_a_regular_post_does_not_bump_cache_version() {
		$before = WPCM_Cache_Helper::get_cache_version();
		self::factory()->post->create( array( 'post_type' => 'post', 'post_status' => 'publish' ) );
		$this->assertSame( $before, WPCM_Cache_Helper::get_cache_version() );
	}
}

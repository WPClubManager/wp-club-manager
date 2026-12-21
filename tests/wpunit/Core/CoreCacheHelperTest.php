<?php
/**
 * Tests for WPCM_Cache_Helper: transient naming, key tracking, invalidation
 * and the "clear transients" AJAX action.
 */

class CoreCacheHelperTest extends WPCMTestCase {

	public function _setUp() {
		parent::_setUp();
		delete_option( 'wpcm_transient_keys' );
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
		$this->assertNotFalse( has_action( 'create_plugin_transient_name', array( 'WPCM_Cache_Helper', 'create_plugin_transient_name' ) ) );
		$this->assertNotFalse( has_action( 'update_plugin_transient_keys', array( 'WPCM_Cache_Helper', 'update_plugin_transient_keys' ) ) );
		$this->assertNotFalse( has_action( 'delete_plugin_transients', array( 'WPCM_Cache_Helper', 'delete_plugin_transients' ) ) );
		$this->assertNotFalse( has_action( 'wp_ajax_wpcm_clear_transients' ) );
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

	public function test_update_keys_starts_list_when_option_missing() {
		WPCM_Cache_Helper::update_plugin_transient_keys( 'wpcm_players_abc' );
		$this->assertSame( array( 'wpcm_players_abc' ), get_option( 'wpcm_transient_keys' ) );
	}

	public function test_update_keys_appends() {
		WPCM_Cache_Helper::update_plugin_transient_keys( 'wpcm_a' );
		WPCM_Cache_Helper::update_plugin_transient_keys( 'wpcm_b' );
		$this->assertSame( array( 'wpcm_a', 'wpcm_b' ), get_option( 'wpcm_transient_keys' ) );
	}

	/**
	 * Every cache miss re-adds the same name; without de-duplication the
	 * option grows forever.
	 */
	public function test_update_keys_does_not_store_duplicates() {
		WPCM_Cache_Helper::update_plugin_transient_keys( 'wpcm_a' );
		WPCM_Cache_Helper::update_plugin_transient_keys( 'wpcm_a' );
		WPCM_Cache_Helper::update_plugin_transient_keys( 'wpcm_a' );
		$this->assertSame( array( 'wpcm_a' ), get_option( 'wpcm_transient_keys' ) );
	}

	public function test_update_keys_via_action() {
		do_action( 'update_plugin_transient_keys', 'wpcm_via_action' );
		$this->assertContains( 'wpcm_via_action', get_option( 'wpcm_transient_keys' ) );
	}

	public function test_delete_transients_removes_tracked_transients() {
		set_transient( 'wpcm_players_one', 'cached', HOUR_IN_SECONDS );
		set_transient( 'wpcm_players_two', 'cached', HOUR_IN_SECONDS );
		set_transient( 'not_tracked', 'kept', HOUR_IN_SECONDS );
		WPCM_Cache_Helper::update_plugin_transient_keys( 'wpcm_players_one' );
		WPCM_Cache_Helper::update_plugin_transient_keys( 'wpcm_players_two' );

		do_action( 'delete_plugin_transients' );

		$this->assertFalse( get_transient( 'wpcm_players_one' ) );
		$this->assertFalse( get_transient( 'wpcm_players_two' ) );
		$this->assertSame( 'kept', get_transient( 'not_tracked' ) );
		$this->assertSame( array(), get_option( 'wpcm_transient_keys' ) );
	}

	public function test_delete_transients_is_noop_when_nothing_tracked() {
		WPCM_Cache_Helper::delete_plugin_transients();
		$this->assertFalse( get_option( 'wpcm_transient_keys' ) );
	}

	public function test_delete_transients_tolerates_non_array_option() {
		update_option( 'wpcm_transient_keys', 'corrupt' );
		WPCM_Cache_Helper::delete_plugin_transients();
		$this->assertSame( array(), get_option( 'wpcm_transient_keys' ) );
	}

	public function test_saving_a_player_shortcode_cache_is_invalidated_by_delete_action() {
		update_option( 'wpcm_disable_cache', 'no' );
		$name = WPCM_Cache_Helper::create_plugin_transient_name( array( 'id' => '1' ), 'players' );
		set_transient( $name, 'stale', HOUR_IN_SECONDS );
		do_action( 'update_plugin_transient_keys', $name );

		do_action( 'delete_plugin_transients' );

		$this->assertFalse( get_transient( $name ) );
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
		set_transient( 'wpcm_players_gone', 'cached', HOUR_IN_SECONDS );
		WPCM_Cache_Helper::update_plugin_transient_keys( 'wpcm_players_gone' );

		list( , $died ) = $this->run_ajax( array( 'WPCM_Cache_Helper', 'wpcm_clear_transients' ) );

		$this->assertTrue( $died, 'Handler should end the request through wp_die()' );
		$this->assertFalse( get_transient( 'wpcm_players_gone' ) );
	}
}

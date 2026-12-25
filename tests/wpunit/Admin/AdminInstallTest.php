<?php
/**
 * WPCM_Install, update routines, WPCM_Reset_Database and uninstall.php.
 */

require_once __DIR__ . '/AdminTestHelpers.php';

class AdminInstallTest extends WPCMTestCase {

	use AdminTestHelpersTrait;

	/** @var mixed Saved roles option. */
	private $saved_roles;

	/** @var array Saved taxonomy objects. */
	private $saved_taxonomies = array();

	public function _setUp() {
		parent::_setUp();
		$this->admin_set_up();
		$this->load_admin_functions();
		global $wpdb;
		$this->saved_roles = get_option( $wpdb->prefix . 'user_roles' );
	}

	public function _tearDown() {
		global $wpdb;
		update_option( $wpdb->prefix . 'user_roles', $this->saved_roles );
		foreach ( $this->saved_taxonomies as $name => $object ) {
			$GLOBALS['wp_taxonomies'][ $name ] = $object;
		}
		$this->admin_tear_down();
		parent::_tearDown();
		// Reload roles from the rolled back database so later tests see the real roles.
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( $wpdb->prefix . 'user_roles', 'options' );
		wp_roles()->for_site();
	}

	private function installer() {
		return new WPCM_Install();
	}

	// ---------------------------------------------------------------------
	// Options and roles
	// ---------------------------------------------------------------------

	public function test_create_options_sets_defaults_on_first_install() {
		foreach ( array( 'wpclubmanager_installed', 'wpcm_mode', 'wpcm_sport', 'wpcm_default_country', 'wpcm_match_goals_delimiter' ) as $option ) {
			delete_option( $option );
		}

		$this->installer()->create_options();

		$this->assertSame( 'club', get_option( 'wpcm_mode' ) );
		$this->assertSame( 'soccer', get_option( 'wpcm_sport' ) );
		// The settings default ('us') is added first, so the later add_option( 'EN' ) never applies.
		$this->assertSame( 'us', get_option( 'wpcm_default_country' ) );
		$this->assertEquals( 1, get_option( 'wpclubmanager_installed' ) );
		$this->assertNotFalse( get_option( 'wpcm_match_goals_delimiter' ), 'Settings page defaults are added.' );
	}

	public function test_create_options_keeps_existing_values() {
		update_option( 'wpcm_mode', 'league' );
		update_option( 'wpcm_match_goals_delimiter', '~' );

		$this->installer()->create_options();

		$this->assertSame( 'league', get_option( 'wpcm_mode' ) );
		$this->assertSame( '~', get_option( 'wpcm_match_goals_delimiter' ) );
	}

	/** Runs on every plugin update, so sites set up before #200 get the options themes and addons read. */
	public function test_create_options_adds_missing_match_stats_and_keeps_saved_ones() {
		update_option( 'wpcm_sport', 'rugby' );
		foreach ( array( 't', 'c' ) as $key ) {
			update_option( 'wpcm_show_stats_' . $key, 'yes' );
		}
		delete_option( 'wpcm_match_show_stats_t' );
		update_option( 'wpcm_match_show_stats_c', 'no' );

		$this->installer()->create_options();

		$this->assertSame( 'yes', get_option( 'wpcm_match_show_stats_t' ) );
		$this->assertSame( 'no', get_option( 'wpcm_match_show_stats_c' ) );
	}

	public function test_create_roles_adds_player_staff_and_caps() {
		$installer = $this->installer();
		$installer->remove_roles();
		$this->assertNull( get_role( 'staff' ) );

		$installer->create_roles();

		// WP_Roles::add_cap() does not refresh role objects, so read the roles array.
		$roles = wp_roles()->roles;
		$this->assertSame( array( 'read' => true ), $roles['player']['capabilities'] );
		$this->assertArrayHasKey( 'manage_wpclubmanager', $roles['staff']['capabilities'] );
		$this->assertArrayHasKey( 'edit_wpcm_matchs', $roles['administrator']['capabilities'] );
		$this->assertArrayHasKey( 'assign_wpcm_club_terms', $roles['administrator']['capabilities'] );
	}

	public function test_remove_roles_strips_caps_from_administrator() {
		$this->installer()->remove_roles();

		$this->assertNull( get_role( 'player' ) );
		$this->assertArrayNotHasKey( 'manage_wpclubmanager', wp_roles()->roles['administrator']['capabilities'] );
	}

	public function test_core_capabilities_cover_every_post_type() {
		$caps = $this->installer()->get_core_capabilities();

		$this->assertSame( array( 'manage_wpclubmanager' ), $caps['core'] );
		foreach ( array( 'wpcm_club', 'wpcm_player', 'wpcm_staff', 'wpcm_match', 'wpcm_table', 'wpcm_sponsor', 'wpcm_roster' ) as $type ) {
			$this->assertContains( 'edit_' . $type . 's', $caps[ $type ] );
		}
	}

	/**
	 * Staff is content-only: they must not be able to edit or list users, and must not have
	 * unfiltered_html.
	 */
	public function test_staff_role_user_editing_scope() {
		$admin_id  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$staff_id  = self::factory()->user->create( array( 'role' => 'staff' ) );
		wp_set_current_user( $staff_id );

		$this->assertFalse( current_user_can( 'edit_user', $admin_id ), 'Staff cannot edit administrators.' );
		$this->assertFalse( current_user_can( 'edit_user', $editor_id ), 'Staff cannot edit other users.' );
		$this->assertFalse( current_user_can( 'list_users' ), 'Staff cannot list users.' );
		$this->assertFalse( current_user_can( 'unfiltered_html' ), 'Staff cannot use unfiltered HTML.' );
	}

	/** Custom caps added to staff or player survive a call to install(). */
	public function test_create_roles_is_additive_preserving_custom_caps() {
		$installer = $this->installer();
		$installer->remove_roles();
		$installer->create_roles();

		// Add a custom capability (simulating a role-editor plugin).
		$staff = get_role( 'staff' );
		$staff->add_cap( 'custom_site_capability' );
		$player = get_role( 'player' );
		$player->add_cap( 'read_premium_content' );

		// A second install() call must not wipe those custom caps.
		$installer->install();

		$roles = wp_roles()->roles;
		$this->assertArrayHasKey( 'custom_site_capability', $roles['staff']['capabilities'], 'Custom staff cap preserved.' );
		$this->assertArrayHasKey( 'read_premium_content', $roles['player']['capabilities'], 'Custom player cap preserved.' );
	}

	/** Give the staff role back the five over-broad caps older versions created. */
	private function seed_old_staff_caps() {
		$installer = $this->installer();
		$installer->remove_roles();
		$installer->create_roles();
		$staff = get_role( 'staff' );
		foreach ( array( 'edit_users', 'list_users', 'unfiltered_html', 'level_9', 'level_8' ) as $cap ) {
			$staff->add_cap( $cap );
		}
	}

	/**
	 * Sites already on 2.4.1 or 2.4.2 must get the cleanup too: it used to be gated on
	 * "upgrading from below 2.4.1", which those sites never are.
	 */
	public function test_install_narrows_staff_caps_on_sites_already_past_2_4_1() {
		foreach ( array( '2.4.1', '2.4.2' ) as $from ) {
			$this->seed_old_staff_caps();
			delete_option( 'wpcm_staff_caps_narrowed' );
			update_option( 'wpclubmanager_version', $from );

			$this->installer()->install();

			$caps = wp_roles()->roles['staff']['capabilities'];
			foreach ( array( 'edit_users', 'list_users', 'unfiltered_html', 'level_9', 'level_8' ) as $cap ) {
				$this->assertArrayNotHasKey( $cap, $caps, "Cleanup removed {$cap} upgrading from {$from}." );
			}
			$this->assertSame( 'yes', get_option( 'wpcm_staff_caps_narrowed' ) );
			$this->assertSame( WPCM()->version, get_option( 'wpclubmanager_version' ) );
		}
	}

	/** Once it has run, a capability the site deliberately gives back to staff is left alone. */
	public function test_staff_caps_cleanup_runs_only_once() {
		$this->seed_old_staff_caps();
		delete_option( 'wpcm_staff_caps_narrowed' );
		update_option( 'wpclubmanager_version', '2.4.2' );
		$this->installer()->install();

		get_role( 'staff' )->add_cap( 'list_users' );
		update_option( 'wpclubmanager_version', '2.4.3' );
		$this->installer()->install();

		$this->assertArrayHasKey( 'list_users', wp_roles()->roles['staff']['capabilities'] );
	}

	/** A reset deletes the version and flag but keeps the roles: the old role must still be cleaned. */
	public function test_install_narrows_existing_staff_role_without_stored_version() {
		$this->seed_old_staff_caps();
		delete_option( 'wpclubmanager_version' );
		delete_option( 'wpcm_staff_caps_narrowed' );

		$this->installer()->install();

		$caps = wp_roles()->roles['staff']['capabilities'];
		foreach ( array( 'edit_users', 'list_users', 'unfiltered_html', 'level_9', 'level_8' ) as $cap ) {
			$this->assertArrayNotHasKey( $cap, $caps );
		}
		$this->assertSame( 'yes', get_option( 'wpcm_staff_caps_narrowed' ) );
	}

	/** On a new install, a staff role that belongs to another plugin keeps its own capabilities. */
	public function test_fresh_install_leaves_another_plugins_staff_role_alone() {
		$this->installer()->remove_roles();
		add_role(
			'staff',
			'Staff',
			array(
				'read'       => true,
				'list_users' => true,
			)
		);
		delete_option( 'wpclubmanager_version' );
		delete_option( 'wpcm_staff_caps_narrowed' );

		$this->installer()->install();

		$this->assertArrayHasKey( 'list_users', wp_roles()->roles['staff']['capabilities'] );
		$this->assertSame( 'yes', get_option( 'wpcm_staff_caps_narrowed' ) );
	}

	/** Another plugin's staff role cloned from Administrator has all five broad caps, but is not ours. */
	public function test_fresh_install_leaves_another_plugins_admin_like_staff_role_alone() {
		$broad = array( 'edit_users', 'list_users', 'unfiltered_html', 'level_9', 'level_8' );
		$this->installer()->remove_roles();
		add_role( 'staff', 'Staff', array_fill_keys( array_merge( array( 'read' ), $broad ), true ) );
		delete_option( 'wpclubmanager_version' );
		delete_option( 'wpcm_staff_caps_narrowed' );

		$this->installer()->install();

		$caps = wp_roles()->roles['staff']['capabilities'];
		foreach ( $broad as $cap ) {
			$this->assertArrayHasKey( $cap, $caps );
		}
	}

	/** An old staff role is still cleaned when a role editor took some of its capabilities away. */
	public function test_install_narrows_edited_old_staff_role() {
		$this->seed_old_staff_caps();
		wp_roles()->remove_cap( 'staff', 'manage_wpclubmanager' );
		wp_roles()->remove_cap( 'staff', 'list_users' );
		delete_option( 'wpclubmanager_version' );
		delete_option( 'wpcm_staff_caps_narrowed' );

		$this->installer()->install();

		$caps = wp_roles()->roles['staff']['capabilities'];
		foreach ( array( 'edit_users', 'list_users', 'unfiltered_html', 'level_9', 'level_8' ) as $cap ) {
			$this->assertArrayNotHasKey( $cap, $caps );
		}
	}

	/** The CLI reset keeps the roles, so it must not make the cleanup run on them a second time. */
	public function test_cli_reset_does_not_repeat_staff_caps_cleanup() {
		$this->load_wp_cli();
		$this->installer()->remove_roles();
		add_role(
			'staff',
			'Staff',
			array(
				'read'       => true,
				'list_users' => true,
			)
		);
		delete_option( 'wpclubmanager_version' );
		delete_option( 'wpcm_staff_caps_narrowed' );
		$this->installer()->install();
		update_option( 'wpclubmanager_version', '2.4.3' );

		// The second reset runs with no stored version, as the first one deleted it.
		( new WPCM_CLI() )->reset();
		( new WPCM_CLI() )->reset();

		$this->assertFalse( get_option( 'wpclubmanager_version' ) );
		$this->assertSame( 'yes', get_option( 'wpcm_staff_caps_narrowed' ) );

		$this->installer()->install();

		$this->assertArrayHasKey( 'list_users', wp_roles()->roles['staff']['capabilities'] );
	}

	/** A CLI reset stopped part-way must not lose the flag, or the next install repeats the cleanup. */
	public function test_interrupted_cli_reset_keeps_staff_caps_flag() {
		$this->load_wp_cli();
		update_option( 'wpcm_staff_caps_narrowed', 'yes' );
		update_option( 'wpclubmanager_version', '2.4.3' );

		// The options are deleted first, then the terms: stop there.
		$interrupt = function () {
			throw new \RuntimeException( 'interrupted' );
		};
		add_filter( 'get_terms_args', $interrupt );
		$message = '';
		try {
			( new WPCM_CLI() )->reset();
		} catch ( \RuntimeException $e ) {
			$message = $e->getMessage();
		} finally {
			remove_filter( 'get_terms_args', $interrupt );
		}
		// The next request starts with an empty cache.
		wp_cache_flush();

		$this->assertSame( 'interrupted', $message );
		$this->assertFalse( get_option( 'wpclubmanager_version' ), 'The options had been deleted.' );
		$this->assertSame( 'yes', get_option( 'wpcm_staff_caps_narrowed' ) );
	}

	/** After a rollback the cleanup is due again, and a CLI reset before it runs must not cancel it. */
	public function test_cli_reset_after_a_rollback_still_cleans_staff_role() {
		$this->load_wp_cli();
		$this->seed_old_staff_caps();
		update_option( 'wpcm_staff_caps_narrowed', 'yes' );
		update_option( 'wpclubmanager_version', '2.4.2' );

		( new WPCM_CLI() )->reset();
		$this->installer()->install();

		$caps = wp_roles()->roles['staff']['capabilities'];
		$this->assertArrayNotHasKey( 'edit_users', $caps );
		$this->assertArrayNotHasKey( 'unfiltered_html', $caps );
	}

	/** Rolling back to 2.4.2 recreates the broad role while the flag survives. */
	public function test_staff_caps_cleanup_runs_again_after_a_rollback() {
		$this->seed_old_staff_caps();
		update_option( 'wpcm_staff_caps_narrowed', 'yes' );
		update_option( 'wpclubmanager_version', '2.4.2' );

		$this->installer()->install();

		$caps = wp_roles()->roles['staff']['capabilities'];
		$this->assertArrayNotHasKey( 'edit_users', $caps );
		$this->assertArrayNotHasKey( 'unfiltered_html', $caps );
	}

	/** Requesting an update file directly, without WordPress, exits quietly. */
	public function test_update_files_exit_quietly_when_accessed_directly() {
		$files = glob( WPCM()->plugin_path() . '/includes/updates/*.php' );
		$this->assertNotEmpty( $files );

		foreach ( $files as $file ) {
			$output = array();
			$status = null;
			exec( escapeshellarg( PHP_BINARY ) . ' -d display_errors=1 ' . escapeshellarg( $file ) . ' 2>&1', $output, $status );

			$this->assertSame( 0, $status, basename( $file ) );
			$this->assertSame( '', trim( implode( "\n", $output ) ), basename( $file ) );
		}
	}

	/** A fresh install marks the cleanup done, so a later update never strips caps an admin added. */
	public function test_fresh_install_marks_staff_caps_cleanup_done() {
		$this->installer()->remove_roles();
		delete_option( 'wpclubmanager_version' );
		delete_option( 'wpcm_staff_caps_narrowed' );

		$this->installer()->install();

		$this->assertSame( 'yes', get_option( 'wpcm_staff_caps_narrowed' ) );
	}

	// ---------------------------------------------------------------------
	// install() and updates()
	// ---------------------------------------------------------------------

	public function test_install_records_previous_version_and_bumps_version() {
		update_option( 'wpclubmanager_version', '2.3.0' );
		delete_option( 'wpcm_version_upgraded_from' );

		$fired = did_action( 'wpclubmanager_installed' );
		$this->installer()->install();

		$this->assertSame( '2.3.0', get_option( 'wpcm_version_upgraded_from' ) );
		$this->assertSame( WPCM()->version, get_option( 'wpclubmanager_version' ) );
		$this->assertSame( $fired + 1, did_action( 'wpclubmanager_installed' ) );
		$this->assertNotNull( get_role( 'staff' ), 'Roles are recreated.' );
	}

	public function test_install_adds_the_club_rewrite_rule_on_activation() {
		global $wp_rewrite;
		$structure = get_option( 'permalink_structure' );
		$this->set_permalink_structure( '/%postname%/' );
		$club_rule = 'club\\/(.*)';
		$extra_top = $wp_rewrite->extra_rules_top;
		// On activation, init (which adds the club rule) has already run without the plugin.
		unset( $wp_rewrite->extra_rules_top[ $club_rule ] );

		try {
			$this->installer()->install();
			$rules = get_option( 'rewrite_rules' );
		} finally {
			$wp_rewrite->extra_rules_top = $extra_top;
			$this->set_permalink_structure( $structure );
		}

		$this->assertArrayHasKey( $club_rule, $rules );
		$this->assertSame( 'index.php?post_type=wpcm_club&name=$matches[1]', $rules[ $club_rule ] );
	}

	public function test_install_on_fresh_site_queues_wizard() {
		delete_option( 'wpclubmanager_version' );
		delete_transient( '_wpcm_activation_redirect' );
		update_option( 'wpclubmanager_admin_notices', array() );

		$this->installer()->install();

		$this->assertEquals( 1, get_transient( '_wpcm_activation_redirect' ) );
		$this->assertContains( 'install', get_option( 'wpclubmanager_admin_notices' ) );
	}

	public function test_updates_without_version_does_nothing() {
		delete_option( 'wpcm_match_time' );
		$this->installer()->updates( null );
		$this->assertFalse( get_option( 'wpcm_match_time' ) );
	}

	public function test_updates_from_1_9_runs_2_0_routine() {
		delete_option( 'wpcm_match_time' );
		$this->installer()->updates( '1.9.0' );
		$this->assertSame( '15:00', get_option( 'wpcm_match_time' ) );
	}

	public function test_check_version_runs_install_when_behind() {
		update_option( 'wpclubmanager_version', '0.1.0' );
		$fired = did_action( 'wpclubmanager_updated' );

		$this->installer()->check_version();

		$this->assertSame( $fired + 1, did_action( 'wpclubmanager_updated' ) );
		$this->assertSame( WPCM()->version, get_option( 'wpclubmanager_version' ) );
	}

	/** Tables cached before an update may count matches the new version leaves out. */
	public function test_updating_the_plugin_invalidates_cached_output() {
		update_option( 'wpclubmanager_version', '0.1.0' );
		$before = WPCM_Cache_Helper::create_plugin_transient_name( array( 'id' => '1' ), 'league_table' );

		$this->installer()->check_version();

		$this->assertNotSame( $before, WPCM_Cache_Helper::create_plugin_transient_name( array( 'id' => '1' ), 'league_table' ) );
	}

	public function test_force_update_redirects_to_settings() {
		$this->catch_redirects();
		$this->set_get( array( 'force_update_wpclubmanager' => '1' ) );

		list( , $caught ) = $this->run_capturing( array( $this->installer(), 'install_actions' ) );

		$this->assertInstanceOf( AdminRedirectException::class, $caught );
		$this->assertStringContainsString( 'page=wpcm-settings', $caught->location );
	}

	// ---------------------------------------------------------------------
	// Update routines on old data
	// ---------------------------------------------------------------------

	public function test_update_2_0_0_builds_referee_list_without_blanks() {
		update_option( 'wpcm_referee_list', '' );
		$with_ref    = self::factory()->post->create( array( 'post_type' => 'wpcm_match' ) );
		$without_ref = self::factory()->post->create( array( 'post_type' => 'wpcm_match' ) );
		update_post_meta( $with_ref, 'wpcm_referee', 'Mike Dean' );
		unset( $without_ref );

		// A non-array stored list used to fatal in in_array(), and matches without a referee added ''.
		include WPCM()->plugin_path() . '/includes/updates/wpclubmanager-update-2-0-0.php';

		$this->assertSame( array( 'Mike Dean' ), array_values( array_filter( (array) get_option( 'wpcm_referee_list' ) ) ) );
		$this->assertNotContains( '', (array) get_option( 'wpcm_referee_list' ) );
	}

	public function test_update_2_0_0_splits_player_names() {
		$single = self::factory()->post->create(
			array(
				'post_type'  => 'wpcm_player',
				'post_title' => 'Pele',
			)
		);
		$double = self::factory()->post->create(
			array(
				'post_type'  => 'wpcm_staff',
				'post_title' => 'Jose Mourinho',
			)
		);
		$triple = self::factory()->post->create(
			array(
				'post_type'  => 'wpcm_player',
				'post_title' => 'Lionel Andres Messi',
			)
		);

		include WPCM()->plugin_path() . '/includes/updates/wpclubmanager-update-2-0-0.php';

		$this->assertSame( '', get_post_meta( $single, '_wpcm_firstname', true ) );
		$this->assertSame( 'Pele', get_post_meta( $single, '_wpcm_lastname', true ) );
		$this->assertSame( 'Jose', get_post_meta( $double, '_wpcm_firstname', true ) );
		$this->assertSame( 'Mourinho', get_post_meta( $double, '_wpcm_lastname', true ) );
		// Characterisation (proposed): middle names are dropped.
		$this->assertSame( 'Lionel', get_post_meta( $triple, '_wpcm_firstname', true ) );
		$this->assertSame( 'Messi', get_post_meta( $triple, '_wpcm_lastname', true ) );
	}

	public function test_update_1_5_5_uses_24_hour_install_date() {
		$club = self::factory()->post->create(
			array(
				'post_type' => 'wpcm_club',
				'post_date' => '2020-05-01 15:30:00',
			)
		);
		update_option( 'wpcm_default_club', $club );
		delete_option( 'wpcm_install_date' );

		include WPCM()->plugin_path() . '/includes/updates/wpclubmanager-update-1-5-5.php';

		// "h" stored 03:30:00 for an afternoon date.
		$this->assertSame( '2020-05-01 15:30:00', get_option( 'wpcm_install_date' ) );
		$this->assertSame( 'no', get_option( 'wpcm_rating' ) );
	}

	public function test_update_1_5_0_copies_visible_stats_to_players() {
		$player = self::factory()->post->create( array( 'post_type' => 'wpcm_player' ) );
		update_option( 'wpcm_show_stats_goals', 'yes' );

		include WPCM()->plugin_path() . '/includes/updates/wpclubmanager-update-1-5-0.php';

		$stats = get_post_meta( $player, '_wpcm_custom_player_stats', true );
		$this->assertIsArray( $stats );
		$this->assertSame( '', $stats['goals'] );
		$this->assertSame( 'yes', get_option( 'wpcm_match_show_stats_goals' ) );
	}

	public function test_update_1_1_0_removes_old_profile_options() {
		update_option( 'wpcm_player_profile_show_goals', 'yes' );
		include WPCM()->plugin_path() . '/includes/updates/wpclubmanager-update-1-1-0.php';
		$this->assertFalse( get_option( 'wpcm_player_profile_show_goals' ) );
	}

	// ---------------------------------------------------------------------
	// Plugin update message
	// ---------------------------------------------------------------------

	public function test_update_message_prints_changelog_once_escaped() {
		$readme = "== Changelog ==\n\n= 99.0.0 - 2030-01-01 =\n* Fix: A & B\n\n= " . WPCM_VERSION . " - 2020-01-01 =\n* Old\n";
		$this->stub_http( $this->http_json( $readme ) );

		ob_start();
		$this->installer()->in_plugin_update_message();
		$html = ob_get_clean();

		// The heading and opening div used to be dropped, leaving a stray </div>.
		$this->assertStringContainsString( "What's new:", html_entity_decode( $html, ENT_QUOTES ) );
		$this->assertSame( substr_count( $html, '<div' ), substr_count( $html, '</div>' ) );
		$this->assertStringContainsString( 'Fix: A &amp; B', $html );
		$this->assertStringNotContainsString( '&amp;amp;', $html );
	}

	public function test_update_message_silent_on_http_error() {
		$this->stub_http( new WP_Error( 'down', 'down' ) );
		ob_start();
		$this->installer()->in_plugin_update_message();
		$this->assertSame( '', ob_get_clean() );
	}

	// ---------------------------------------------------------------------
	// Reset database and uninstall
	// ---------------------------------------------------------------------

	private function seed_plugin_data() {
		$club  = self::factory()->post->create( array( 'post_type' => 'wpcm_club' ) );
		$match = self::factory()->post->create( array( 'post_type' => 'wpcm_match' ) );
		$page  = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_post_meta( $club, 'wpcm_admin_test_meta', 'x' );
		$season = self::factory()->term->create(
			array(
				'taxonomy' => 'wpcm_season',
				'name'     => 'Admin Test Season',
			)
		);
		$venue  = self::factory()->term->create(
			array(
				'taxonomy' => 'wpcm_venue',
				'name'     => 'Admin Test Venue',
			)
		);
		update_option( 'taxonomy_term_' . $venue, array( 'wpcm_address' => 'Somewhere' ) );
		wp_set_object_terms( $match, array( $season ), 'wpcm_season' );
		update_option( 'wpcm_admin_test_option', 'x' );
		update_option( 'wpcmadmintest', 'not ours' );
		get_option( 'wpcm_admin_test_option' ); // Prime the cache.

		return compact( 'club', 'match', 'page', 'season', 'venue' );
	}

	public function test_reset_removes_plugin_data_only() {
		global $wpdb;
		$ids = $this->seed_plugin_data();

		( new WPCM_Reset_Database() )->reset();

		$this->assertNull( get_post( $ids['club'] ) );
		$this->assertNull( get_post( $ids['match'] ) );
		$this->assertNotNull( get_post( $ids['page'] ), 'Pages are not plugin data.' );
		$this->assertSame( '', get_post_meta( $ids['club'], 'wpcm_admin_test_meta', true ) );
		$this->assertFalse( get_option( 'wpcm_admin_test_option' ), 'Options are gone, including from the cache.' );
		$this->assertSame( 'not ours', get_option( 'wpcmadmintest' ), '"_" in the LIKE pattern used to match any character.' );
		$this->assertNull( get_term( $ids['season'], 'wpcm_season' ) );
		$this->assertFalse( get_option( 'taxonomy_term_' . $ids['venue'] ), 'Legacy venue meta options are removed.' );

		$orphans = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_relationships} WHERE object_id = %d", $ids['match'] ) );
		$this->assertSame( 0, $orphans, 'Term relationships of deleted posts are removed.' );
	}

	public function test_reset_deletes_terms_when_taxonomy_not_registered() {
		$venue = self::factory()->term->create(
			array(
				'taxonomy' => 'wpcm_venue',
				'name'     => 'Unregistered Venue',
			)
		);
		// During uninstall the plugin is not loaded, so its taxonomies are not registered.
		$this->saved_taxonomies['wpcm_venue'] = $GLOBALS['wp_taxonomies']['wpcm_venue'];
		unregister_taxonomy( 'wpcm_venue' );

		( new WPCM_Reset_Database() )->reset();

		$this->assertFalse( taxonomy_exists( 'wpcm_venue' ), 'The temporary registration is undone.' );
		$GLOBALS['wp_taxonomies']['wpcm_venue'] = $this->saved_taxonomies['wpcm_venue'];
		$this->assertNull( get_term( $venue, 'wpcm_venue' ) );
	}

	public function test_uninstall_keeps_data_when_option_is_off() {
		$ids = $this->seed_plugin_data();
		update_option( 'wpcm_delete_data_on_uninstall', 'no' );
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'wp-club-manager/wpclubmanager.php' );
		}

		include WPCM()->plugin_path() . '/uninstall.php';

		$this->assertNotNull( get_role( 'staff' ), 'Roles are preserved when opt-in is off.' );
		$this->assertNotNull( get_role( 'player' ), 'Roles are preserved when opt-in is off.' );
		$this->assertNotNull( get_post( $ids['club'] ), 'Posts are preserved when opt-in is off.' );
		$this->assertNotFalse( get_option( 'wpclubmanager_installed' ), 'Options are preserved when opt-in is off.' );
	}

	public function test_uninstall_removes_roles_and_data_when_option_is_on() {
		$ids = $this->seed_plugin_data();
		update_option( 'wpcm_delete_data_on_uninstall', 'yes' );
		update_option( 'wpcm_staff_caps_narrowed', 'yes' );
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'wp-club-manager/wpclubmanager.php' );
		}

		include WPCM()->plugin_path() . '/uninstall.php';

		$this->assertNull( get_role( 'staff' ) );
		$this->assertNull( get_role( 'player' ) );
		$this->assertNull( get_post( $ids['club'] ) );
		$this->assertFalse( get_option( 'wpclubmanager_installed' ) );
		$this->assertFalse( get_option( 'wpcm_staff_caps_narrowed' ), 'Uninstall removes the flag with the roles.' );
	}
}

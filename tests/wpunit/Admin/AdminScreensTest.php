<?php
/**
 * Smaller admin screens: permalinks, footer/body class, assets, notices, meta boxes,
 * meta box field helpers and the plugin dashboard.
 */

require_once __DIR__ . '/AdminTestHelpers.php';

class AdminScreensTest extends WPCMTestCase {

	use AdminTestHelpersTrait;

	public function _setUp() {
		parent::_setUp();
		$this->admin_set_up();
		$this->load_admin_functions();
	}

	public function _tearDown() {
		set_current_screen( 'front' );
		$GLOBALS['post'] = null;
		$this->admin_tear_down();
		parent::_tearDown();
	}

	private function fresh( $class_name, $file ) {
		require_once WPCM()->plugin_path() . '/includes/admin/' . $file;
		$this->remove_instance_hooks( $class_name );

		return new $class_name();
	}

	// ---------------------------------------------------------------------
	// Permalink settings
	// ---------------------------------------------------------------------

	public function test_permalink_slug_sanitising() {
		require_once WPCM()->plugin_path() . '/includes/admin/class-wpcm-admin-permalink-settings.php';

		$this->assertSame( 'my-players', WPCM_Admin_Permalink_Settings::sanitize_slug( 'My Players' ) );
		$this->assertSame( 'club/players', WPCM_Admin_Permalink_Settings::sanitize_slug( '/club/Players/' ) );
		$this->assertSame( 'teams', WPCM_Admin_Permalink_Settings::sanitize_slug( '<b>Teams</b>' ) );
		$this->assertSame( '', WPCM_Admin_Permalink_Settings::sanitize_slug( '//' ) );
	}

	public function test_permalink_save_stores_clean_slugs() {
		$settings = $this->fresh( 'WPCM_Admin_Permalink_Settings', 'class-wpcm-admin-permalink-settings.php' );
		set_current_screen( 'options-permalink' );
		$this->login_as( 'administrator' );
		update_option( 'wpclubmanager_staff_slug', 'old' );
		$this->set_post(
			array(
				'_wpnonce'                  => wp_create_nonce( 'update-permalink' ),
				'wpclubmanager_club_slug'   => 'Our Clubs',
				'wpclubmanager_player_slug' => 'squad/players',
				'wpclubmanager_staff_slug'  => '',
			)
		);

		$settings->settings_save();

		// sanitize_text_field() kept spaces and capitals, which made broken URLs.
		$this->assertSame( 'our-clubs', get_option( 'wpclubmanager_club_slug' ) );
		$this->assertSame( 'squad/players', get_option( 'wpclubmanager_player_slug' ) );
		$this->assertFalse( get_option( 'wpclubmanager_staff_slug' ), 'An empty field removes the custom slug.' );
	}

	public function test_permalink_save_needs_manage_options() {
		$settings = $this->fresh( 'WPCM_Admin_Permalink_Settings', 'class-wpcm-admin-permalink-settings.php' );
		set_current_screen( 'options-permalink' );
		$this->login_as( 'editor' );
		$this->setExpectedIncorrectUsage( 'settings_save' );
		$this->set_post(
			array(
				'_wpnonce'                => wp_create_nonce( 'update-permalink' ),
				'wpclubmanager_club_slug' => 'hacked',
			)
		);

		$settings->settings_save();

		$this->assertFalse( get_option( 'wpclubmanager_club_slug' ) );
	}

	public function test_permalink_fields_render_each_slug_once() {
		$settings = $this->fresh( 'WPCM_Admin_Permalink_Settings', 'class-wpcm-admin-permalink-settings.php' );
		update_option( 'wpclubmanager_match_slug', 'fixtures"x' );

		ob_start();
		$settings->settings();
		foreach ( $settings->slugs as $slug ) {
			unset( $slug );
			$settings->slug_input();
		}
		$settings->slug_input(); // One call too many prints nothing.
		$html = ob_get_clean();

		// The intro used esc_html() on HTML, showing literal <p><strong> tags.
		$this->assertStringContainsString( '<strong>not using', $html );
		foreach ( array( 'club', 'player', 'staff', 'match', 'table' ) as $key ) {
			$this->assertSame( 1, substr_count( $html, 'name="wpclubmanager_' . $key . '_slug"' ) );
		}
		$this->assertStringContainsString( 'value="fixtures&quot;x"', $html );
		$this->assertCount( 5, $settings->slugs, 'Rendering no longer empties the slug list.' );
	}

	// ---------------------------------------------------------------------
	// WPCM_Admin footer text and body class
	// ---------------------------------------------------------------------

	public function test_footer_text_kept_for_users_without_access() {
		$admin = $this->fresh( 'WPCM_Admin', 'class-wpcm-admin.php' );
		$this->login_as( 'subscriber' );

		// It returned null, which blanked the WordPress footer for every non-manager.
		$this->assertSame( 'Thanks', $admin->wpclubmanager_admin_rate_us( 'Thanks' ) );
	}

	public function test_footer_text_on_plugin_screens() {
		$admin = $this->fresh( 'WPCM_Admin', 'class-wpcm-admin.php' );
		$this->login_as( 'administrator' );
		set_current_screen( 'edit-wpcm_player' );
		delete_option( 'wpclubmanager_admin_footer_text_rated' );

		$this->assertStringContainsString( 'wpcm-rating-link', $admin->wpclubmanager_admin_rate_us( 'Thanks' ) );

		update_option( 'wpclubmanager_admin_footer_text_rated', 1 );
		$this->assertStringContainsString( 'Thank you for managing', $admin->wpclubmanager_admin_rate_us( 'Thanks' ) );

		set_current_screen( 'edit-post' );
		$this->assertSame( 'Thanks', $admin->wpclubmanager_admin_rate_us( 'Thanks' ) );
	}

	public function test_body_class_is_sanitised() {
		$admin = $this->fresh( 'WPCM_Admin', 'class-wpcm-admin.php' );
		update_option( 'wpcm_sport', 'soccer" onload="x' );

		$this->assertSame( 'a socceronloadx', $admin->wpclubmanager_admin_body_class( 'a' ) );
	}

	public function test_queued_js_printed_once() {
		$admin = $this->fresh( 'WPCM_Admin', 'class-wpcm-admin.php' );
		$admin->wpclubmanager_enqueue_js( 'var adminTest = 1;' );

		ob_start();
		$admin->wpclubmanager_print_js();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'var adminTest = 1;', $html );
	}

	// ---------------------------------------------------------------------
	// Screen ids and assets
	// ---------------------------------------------------------------------

	public function test_screen_ids_include_plugin_pages() {
		$ids = wpcm_get_screen_ids();

		$this->assertContains( 'edit-wpcm_match', $ids );
		$this->assertContains( 'club-manager_page_wpcm-settings', $ids );
		// Characterisation (proposed): the top level page id is toplevel_page_wpcm-dashboard,
		// but the list holds toplevel_page_club-manager, so admin.css and the footer text never
		// apply on the plugin dashboard.
		$this->assertNotContains( 'toplevel_page_wpcm-dashboard', $ids );
	}

	public function test_sortable_scripts_load_on_jobs_screen() {
		$assets = $this->fresh( 'WPCM_Admin_Assets', 'class-wpcm-admin-assets.php' );
		set_current_screen( 'edit-wpcm_jobs' );
		wp_dequeue_script( 'jquery-ui-sortable' );

		$assets->admin_scripts( 'edit-tags.php' );

		// The screen id was written as edit-wpcm_job, so job ordering had no drag and drop.
		$this->assertTrue( wp_script_is( 'jquery-ui-sortable', 'enqueued' ) );
	}

	/**
	 * The patched vendor files need a URL that changes with the plugin version, or
	 * browsers and CDNs keep serving the unpatched copies after an update.
	 */
	public function test_patched_vendor_scripts_use_the_plugin_version() {
		$assets = $this->fresh( 'WPCM_Admin_Assets', 'class-wpcm-admin-assets.php' );
		set_current_screen( 'edit-wpcm_club' );
		wp_deregister_script( 'chosen' );
		wp_deregister_script( 'jquery-timepicker' );

		$assets->admin_scripts( 'edit.php' );

		$this->assertSame( WPCM_VERSION, wp_scripts()->registered['chosen']->ver );
		$this->assertSame( WPCM_VERSION, wp_scripts()->registered['jquery-timepicker']->ver );
	}

	public function test_admin_styles_without_screen() {
		$assets = $this->fresh( 'WPCM_Admin_Assets', 'class-wpcm-admin-assets.php' );
		$GLOBALS['current_screen'] = null;

		// $screen->id on null used to raise a warning.
		$assets->admin_styles();

		$this->assertTrue( wp_style_is( 'wpclubmanager_admin_menu_styles', 'enqueued' ) );
	}

	public function test_admin_styles_on_plugin_screen() {
		$assets = $this->fresh( 'WPCM_Admin_Assets', 'class-wpcm-admin-assets.php' );
		set_current_screen( 'edit-wpcm_club' );

		$assets->admin_styles();

		$this->assertTrue( wp_style_is( 'wpclubmanager_admin_styles', 'enqueued' ) );
	}

	// ---------------------------------------------------------------------
	// Notices
	// ---------------------------------------------------------------------

	public function test_fresh_install_does_not_get_2_0_upgrade_notice() {
		$notices = $this->fresh( 'WPCM_Admin_Notices', 'class-wpcm-admin-notices.php' );
		update_option( 'wpclubmanager_admin_notices', array() );
		delete_option( 'wpcm_version_upgraded_from' );

		$notices->reset_admin_notices();

		$this->assertFalse( WPCM_Admin_Notices::has_notice( 'version_update' ) );
	}

	public function test_upgrade_from_1x_gets_2_0_notice() {
		$notices = $this->fresh( 'WPCM_Admin_Notices', 'class-wpcm-admin-notices.php' );
		update_option( 'wpclubmanager_admin_notices', array() );
		update_option( 'wpcm_version_upgraded_from', '1.5.5' );

		$notices->reset_admin_notices();

		$this->assertTrue( WPCM_Admin_Notices::has_notice( 'version_update' ) );
		$this->assertTrue( WPCM_Admin_Notices::has_notice( 'template_files' ) );
	}

	public function test_notice_helpers_tolerate_bad_option() {
		require_once WPCM()->plugin_path() . '/includes/admin/class-wpcm-admin-notices.php';
		update_option( 'wpclubmanager_admin_notices', '' );

		WPCM_Admin_Notices::add_notice( 'install' );
		$this->assertTrue( WPCM_Admin_Notices::has_notice( 'install' ) );

		WPCM_Admin_Notices::remove_notice( 'install' );
		$this->assertFalse( WPCM_Admin_Notices::has_notice( 'install' ) );
	}

	public function test_only_managers_dismiss_notices_by_url() {
		$notices = $this->fresh( 'WPCM_Admin_Notices', 'class-wpcm-admin-notices.php' );
		update_option( 'wpclubmanager_admin_notices', array( 'install', 'theme_support' ) );
		set_current_screen( 'dashboard' );
		$this->set_get( array( 'hide_install_notice' => '1' ) );

		$this->login_as( 'subscriber' );
		$notices->add_notices();
		$this->assertTrue( WPCM_Admin_Notices::has_notice( 'install' ), 'A subscriber cannot dismiss a notice for everyone.' );

		$this->login_as( 'administrator' );
		$notices->add_notices();
		$this->assertFalse( WPCM_Admin_Notices::has_notice( 'install' ) );
	}

	public function test_hide_notice_link_needs_nonce_and_capability() {
		$notices = $this->fresh( 'WPCM_Admin_Notices', 'class-wpcm-admin-notices.php' );
		$this->catch_wp_die();
		update_option( 'wpclubmanager_admin_notices', array( 'theme_support' ) );

		$this->login_as( 'subscriber' );
		$this->set_get(
			array(
				'wpcm-hide-notice'   => 'theme_support',
				'_wpcm_notice_nonce' => wp_create_nonce( 'wpclubmanager_hide_notices_nonce' ),
			)
		);
		list( , $caught ) = $this->run_capturing( array( $notices, 'hide_notices' ) );
		$this->assertInstanceOf( AdminDieException::class, $caught );
		$this->assertTrue( WPCM_Admin_Notices::has_notice( 'theme_support' ) );

		$this->login_as( 'administrator' );
		$this->set_get(
			array(
				'wpcm-hide-notice'   => 'theme_support',
				'_wpcm_notice_nonce' => wp_create_nonce( 'wpclubmanager_hide_notices_nonce' ),
			)
		);
		$notices->hide_notices();
		$this->assertFalse( WPCM_Admin_Notices::has_notice( 'theme_support' ) );
	}

	public function test_notice_views_render_markup_not_escaped_tags() {
		$notices = $this->fresh( 'WPCM_Admin_Notices', 'class-wpcm-admin-notices.php' );
		update_option( 'wpclubmanager_version', '1.0.0' );

		ob_start();
		$notices->update_notice();
		$notices->template_file_check_notice();
		include WPCM()->plugin_path() . '/includes/admin/views/html-notice-club-check.php';
		$html = ob_get_clean();

		// esc_html_e() on translated strings containing HTML printed "&lt;strong&gt;".
		$this->assertStringNotContainsString( '&lt;strong&gt;', $html );
		$this->assertStringNotContainsString( '&lt;a href', $html );
		$this->assertStringContainsString( '<strong>WP Club Manager Data Update Required</strong>', $html );
	}

	// ---------------------------------------------------------------------
	// Meta boxes
	// ---------------------------------------------------------------------

	public function test_add_meta_boxes_without_post_is_quiet() {
		$boxes           = $this->fresh( 'WPCM_Admin_Meta_Boxes', 'class-wpcm-admin-meta-boxes.php' );
		$GLOBALS['post'] = null;

		// add_meta_boxes also runs on the comment screen, where there is no post.
		$boxes->add_meta_boxes();

		$this->assertTrue( true );
	}

	public function test_add_meta_boxes_for_club() {
		global $wp_meta_boxes;
		require_once ABSPATH . 'wp-admin/includes/template.php';
		$boxes           = $this->fresh( 'WPCM_Admin_Meta_Boxes', 'class-wpcm-admin-meta-boxes.php' );
		$GLOBALS['post'] = get_post( self::factory()->post->create( array( 'post_type' => 'wpcm_club' ) ) );

		$boxes->add_meta_boxes();

		$this->assertArrayHasKey( 'wpclubmanager-club-details', $wp_meta_boxes['wpcm_club']['normal']['high'] );
	}

	public function test_save_errors_only_written_when_present() {
		$boxes = $this->fresh( 'WPCM_Admin_Meta_Boxes', 'class-wpcm-admin-meta-boxes.php' );
		update_option( 'wpclubmanager_meta_box_errors', array( 'Waiting to be shown' ) );

		// A request with no errors (heartbeat, AJAX) used to wipe errors before they were shown.
		$boxes->save_errors();
		$this->assertSame( array( 'Waiting to be shown' ), get_option( 'wpclubmanager_meta_box_errors' ) );

		ob_start();
		$boxes->output_errors();
		$html = ob_get_clean();
		$this->assertStringContainsString( 'Waiting to be shown', $html );
		$this->assertFalse( get_option( 'wpclubmanager_meta_box_errors' ) );
	}

	public function test_save_meta_boxes_requires_nonce_and_capability() {
		$boxes = $this->fresh( 'WPCM_Admin_Meta_Boxes', 'class-wpcm-admin-meta-boxes.php' );
		$club  = self::factory()->post->create( array( 'post_type' => 'wpcm_club' ) );
		remove_all_actions( 'wpclubmanager_process_wpcm_club_meta' );
		$runs = 0;
		add_action(
			'wpclubmanager_process_wpcm_club_meta',
			function () use ( &$runs ) {
				++$runs;
			}
		);

		$this->login_as( 'administrator' );
		$this->set_post( array( 'post_ID' => (string) $club ) );
		$boxes->save_meta_boxes( $club, get_post( $club ) );
		$this->assertSame( 0, $runs, 'No nonce, no save.' );

		$this->set_post(
			array(
				'post_ID'                  => (string) $club,
				'wpclubmanager_meta_nonce' => wp_create_nonce( 'wpclubmanager_save_data' ),
			)
		);
		$boxes->save_meta_boxes( $club, get_post( $club ) );
		$this->assertSame( 1, $runs );

		$this->login_as( 'subscriber' );
		$this->set_post(
			array(
				'post_ID'                  => (string) $club,
				'wpclubmanager_meta_nonce' => wp_create_nonce( 'wpclubmanager_save_data' ),
			)
		);
		$boxes->save_meta_boxes( $club, get_post( $club ) );
		$this->assertSame( 1, $runs, 'No edit rights, no save.' );
	}

	// ---------------------------------------------------------------------
	// Meta box field helpers
	// ---------------------------------------------------------------------

	public function test_text_input_maxlength_attribute() {
		$GLOBALS['post'] = get_post( self::factory()->post->create( array( 'post_type' => 'wpcm_club' ) ) );

		ob_start();
		wpclubmanager_wp_text_input(
			array(
				'id'        => '_wpcm_club_abbr',
				'label'     => 'Abbr',
				'maxlength' => 4,
				'value'     => 'ABCD',
			)
		);
		$html = ob_get_clean();

		// It was escaped into maxlength=&quot;4&quot;, so the browser ignored it.
		$this->assertStringContainsString( ' maxlength="4"', $html );
		$this->assertStringNotContainsString( '&quot;4&quot;', $html );
	}

	// ---------------------------------------------------------------------
	// Plugin dashboard
	// ---------------------------------------------------------------------

	public function test_dashboard_recent_results_only_show_default_club_matches() {
		require_once WPCM()->plugin_path() . '/includes/admin/class-wpcm-admin-dashboard.php';
		$this->login_as( 'administrator' );
		update_option( 'wpcm_mode', 'club' );

		$season = self::factory()->term->create(
			array(
				'taxonomy' => 'wpcm_season',
				'name'     => 'Admin Dash Season',
			)
		);
		update_term_meta( $season, 'tax_position', 1 );
		$team = self::factory()->term->create(
			array(
				'taxonomy' => 'wpcm_team',
				'name'     => 'Admin Dash Team',
			)
		);
		update_term_meta( $team, 'tax_position', 1 );

		$ours   = self::factory()->post->create(
			array(
				'post_type'  => 'wpcm_club',
				'post_title' => 'Admin Ours',
			)
		);
		$other1 = self::factory()->post->create(
			array(
				'post_type'  => 'wpcm_club',
				'post_title' => 'Admin Other One',
			)
		);
		$other2 = self::factory()->post->create(
			array(
				'post_type'  => 'wpcm_club',
				'post_title' => 'Admin Other Two',
			)
		);
		update_option( 'wpcm_default_club', (string) $ours );

		$make_match = function ( $home, $away, $title ) use ( $season, $team ) {
			$id = self::factory()->post->create(
				array(
					'post_type'   => 'wpcm_match',
					'post_status' => 'publish',
					'post_title'  => $title,
				)
			);
			update_post_meta( $id, 'wpcm_home_club', (string) $home );
			update_post_meta( $id, 'wpcm_away_club', (string) $away );
			update_post_meta( $id, 'wpcm_played', '1' );
			wp_set_object_terms( $id, array( $season ), 'wpcm_season' );
			wp_set_object_terms( $id, array( $team ), 'wpcm_team' );
			return $id;
		};
		$mine    = $make_match( $ours, $other1, 'Admin Ours Match' );
		$foreign = $make_match( $other1, $other2, 'Admin Foreign Match' );

		ob_start();
		WPCM_Admin_Dashboard::output();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'post=' . $mine . '&', $html );
		$this->assertStringNotContainsString( 'post=' . $foreign . '&', $html, 'Matches between two other clubs are not "our" results.' );
	}

	/**
	 * Create a season the dashboard can pick up.
	 *
	 * @return int Season term ID.
	 */
	private function make_dashboard_season() {
		$season = self::factory()->term->create( array( 'taxonomy' => 'wpcm_season' ) );
		update_term_meta( $season, 'tax_position', 1 );

		return $season;
	}

	/**
	 * Create a club.
	 *
	 * @param string $name Club name.
	 * @return int
	 */
	private function make_dashboard_club( $name ) {
		return self::factory()->post->create(
			array(
				'post_type'  => 'wpcm_club',
				'post_title' => $name,
			)
		);
	}

	/**
	 * Create a match in a season.
	 *
	 * @param int    $home   Home club ID.
	 * @param int    $away   Away club ID.
	 * @param string $title  Stored match title.
	 * @param string $date   Match date.
	 * @param bool   $played Whether the match has been played.
	 * @param int    $season Season term ID.
	 * @return int
	 */
	private function make_dashboard_match( $home, $away, $title, $date, $played, $season ) {
		$id = self::factory()->post->create(
			array(
				'post_type'   => 'wpcm_match',
				'post_status' => $played ? 'publish' : 'future',
				'post_date'   => $date,
				'post_title'  => $title,
			)
		);
		update_post_meta( $id, 'wpcm_home_club', (string) $home );
		update_post_meta( $id, 'wpcm_away_club', (string) $away );
		// The edit screen stores an empty string for a match that hasn't been played.
		update_post_meta( $id, 'wpcm_played', $played ? '1' : '' );
		wp_set_object_terms( $id, array( $season ), 'wpcm_season' );

		return $id;
	}

	/**
	 * Run the dashboard and return the matches it queried for its two match cards.
	 *
	 * WPCM_Admin_Dashboard::output() loads the league view with include_once, so it can only render
	 * once per test run. Its queries run every time, so read the matches from those.
	 *
	 * @return array Posts for 'publish' (Latest Results) and 'future' (Next Fixtures).
	 */
	private function dashboard_matches() {
		require_once WPCM()->plugin_path() . '/includes/admin/class-wpcm-admin-dashboard.php';

		$queries = array();
		$capture = function ( $query ) use ( &$queries ) {
			$status = $query->get( 'post_status' );
			if ( 'wpcm_match' === $query->get( 'post_type' ) && in_array( $status, array( 'publish', 'future' ), true ) ) {
				$queries[ $status ] = $query;
			}
		};

		add_action( 'pre_get_posts', $capture );
		ob_start();
		try {
			WPCM_Admin_Dashboard::output();
		} finally {
			ob_end_clean();
			remove_action( 'pre_get_posts', $capture );
		}

		return array(
			'publish' => $queries['publish']->posts,
			'future'  => $queries['future']->posts,
		);
	}

	/**
	 * Render the league dashboard and return the title printed in each match link.
	 *
	 * @return array Titles keyed by match ID, in the order they are listed.
	 */
	private function league_dashboard_titles() {
		$matches        = $this->dashboard_matches();
		$played_matches = $matches['publish'];
		$future_matches = $matches['future'];
		$new_query      = admin_url( 'edit.php?post_type=wpcm_match' );
		$clubs          = false;

		ob_start();
		try {
			include WPCM()->plugin_path() . '/includes/admin/views/html-admin-page-league-dashboard.php';
		} finally {
			$html = ob_get_clean();
		}

		preg_match_all( '/<a class="header"\s+href="[^"]*[?;&]post=(\d+)[^"]*">([^<]*)<\/a>/', $html, $links );

		return array_map( 'trim', array_combine( $links[1], $links[2] ) );
	}

	/**
	 * Switch to league mode with the default match title settings.
	 */
	private function use_league_dashboard() {
		$this->login_as( 'administrator' );
		update_option( 'wpcm_mode', 'league' );
		update_option( 'wpcm_match_title_format', '%home% vs %away%' );
		update_option( 'wpcm_match_clubs_separator', 'v' );
	}

	public function test_league_dashboard_upcoming_matches_show_their_own_titles() {
		$this->use_league_dashboard();
		$season  = $this->make_dashboard_season();
		$lantern = $this->make_dashboard_club( 'Lantern Park' );
		$tanner  = $this->make_dashboard_club( 'Tanner Street' );
		$mill    = $this->make_dashboard_club( 'Mill Lane' );
		$harbour = $this->make_dashboard_club( 'Harbour Town' );
		$played  = $this->make_dashboard_match( $lantern, $tanner, 'Lantern Park v Tanner Street', '2020-01-04 15:00:00', true, $season );
		$next    = $this->make_dashboard_match( $mill, $harbour, 'Mill Lane v Harbour Town', '2090-01-07 15:00:00', false, $season );
		$later   = $this->make_dashboard_match( $tanner, $mill, 'Tanner Street v Mill Lane', '2090-01-14 15:00:00', false, $season );

		$this->assertSame(
			array(
				$played => 'Lantern Park v Tanner Street',
				$next   => 'Mill Lane v Harbour Town',
				$later  => 'Tanner Street v Mill Lane',
			),
			$this->league_dashboard_titles()
		);
	}

	public function test_league_dashboard_upcoming_match_has_a_title_before_any_results() {
		$this->use_league_dashboard();
		$season = $this->make_dashboard_season();
		$home   = $this->make_dashboard_club( 'Mill Lane' );
		$away   = $this->make_dashboard_club( 'Harbour Town' );
		$next   = $this->make_dashboard_match( $home, $away, 'Mill Lane v Harbour Town', '2090-01-07 15:00:00', false, $season );

		$this->assertSame(
			array( $next => 'Mill Lane v Harbour Town' ),
			$this->league_dashboard_titles()
		);
	}

	public function test_league_dashboard_shows_club_names_for_titles_stored_as_slugs() {
		$this->use_league_dashboard();
		$season = $this->make_dashboard_season();
		$home   = $this->make_dashboard_club( 'Mill Lane' );
		$away   = $this->make_dashboard_club( 'Harbour Town' );
		// 2.4.2 stored league mode titles like this.
		$played = $this->make_dashboard_match( $home, $away, 'mill-lane v harbour-town', '2020-01-04 15:00:00', true, $season );
		$next   = $this->make_dashboard_match( $away, $home, 'harbour-town v mill-lane', '2090-01-07 15:00:00', false, $season );

		$this->assertSame(
			array(
				$played => 'Mill Lane v Harbour Town',
				$next   => 'Harbour Town v Mill Lane',
			),
			$this->league_dashboard_titles()
		);
	}

	public function test_league_dashboard_shows_the_current_name_of_a_renamed_club() {
		$this->use_league_dashboard();
		$season = $this->make_dashboard_season();
		$home   = $this->make_dashboard_club( 'Mill Lane' );
		$away   = $this->make_dashboard_club( 'Harbour Town' );
		$played = $this->make_dashboard_match( $home, $away, 'Mill Lane v Harbour Town', '2020-01-04 15:00:00', true, $season );
		$next   = $this->make_dashboard_match( $away, $home, 'Harbour Town v Mill Lane', '2090-01-07 15:00:00', false, $season );
		wp_update_post(
			array(
				'ID'         => $home,
				'post_title' => 'Mill Lane & District',
			)
		);

		$this->assertSame(
			array(
				$played => 'Mill Lane &amp; District v Harbour Town',
				$next   => 'Harbour Town v Mill Lane &amp; District',
			),
			$this->league_dashboard_titles()
		);
	}

	/**
	 * @dataProvider dashboard_modes
	 *
	 * @param string $mode Plugin mode.
	 */
	public function test_dashboard_lists_nearest_fixtures_and_latest_results_first( $mode ) {
		$this->login_as( 'administrator' );
		update_option( 'wpcm_mode', $mode );
		$season = $this->make_dashboard_season();
		$home   = $this->make_dashboard_club( 'Mill Lane' );
		$away   = $this->make_dashboard_club( 'Harbour Town' );
		if ( 'club' === $mode ) {
			update_option( 'wpcm_default_club', (string) $home );
		}

		$played = array();
		$future = array();
		// Created out of date order, so match IDs don't follow the dates.
		foreach ( array( 4, 1, 6, 3, 5, 2 ) as $day ) {
			$played[ $day ] = $this->make_dashboard_match( $home, $away, 'Played', "2020-01-0{$day} 15:00:00", true, $season );
			$future[ $day ] = $this->make_dashboard_match( $home, $away, 'Future', "2090-01-0{$day} 15:00:00", false, $season );
		}

		$matches = $this->dashboard_matches();

		$this->assertSame(
			array( $future[1], $future[2], $future[3], $future[4] ),
			wp_list_pluck( $matches['future'], 'ID' ),
			'Next Fixtures lists the nearest matches, nearest first.'
		);
		$this->assertSame(
			array( $played[6], $played[5], $played[4], $played[3] ),
			wp_list_pluck( $matches['publish'], 'ID' ),
			'Latest Results lists the most recent matches, most recent first.'
		);
	}

	/**
	 * The head to head skips postponed matches, so it can count none of the season's matches.
	 */
	public function test_dashboard_loads_when_every_played_match_was_postponed() {
		$this->login_as( 'administrator' );
		update_option( 'wpcm_mode', 'club' );
		$season = $this->make_dashboard_season();
		$home   = $this->make_dashboard_club( 'Mill Lane' );
		$away   = $this->make_dashboard_club( 'Harbour Town' );
		update_option( 'wpcm_default_club', (string) $home );
		$match = $this->make_dashboard_match( $home, $away, 'Walkover', '2020-01-04 15:00:00', true, $season );
		update_post_meta( $match, '_wpcm_postponed', '1' );
		update_post_meta( $match, '_wpcm_walkover', 'home_win' );

		$matches = $this->dashboard_matches();

		$this->assertSame( array( $match ), wp_list_pluck( $matches['publish'], 'ID' ) );
	}

	/**
	 * Set up a club mode dashboard with a season and two clubs.
	 *
	 * @param string $sport Sport.
	 * @return int[] Default club, opponent and season IDs.
	 */
	private function use_club_dashboard( $sport = 'soccer' ) {
		$this->login_as( 'administrator' );
		update_option( 'wpcm_mode', 'club' );
		update_option( 'wpcm_sport', $sport );
		update_option( 'wpcm_match_goals_delimiter', '-' );
		$ours = $this->make_dashboard_club( 'Mill Lane' );
		update_option( 'wpcm_default_club', (string) $ours );

		return array( $ours, $this->make_dashboard_club( 'Harbour Town' ), $this->make_dashboard_season() );
	}

	/**
	 * Create a played match with a score, stored the way the save paths store it.
	 *
	 * @param int[]      $clubs  Home and away club IDs.
	 * @param int        $season Season term ID.
	 * @param array|null $goals  Home and away goals. For cricket, only the importer and quick edit save them.
	 * @param array|null $runs   Home and away cricket runs. Older imports don't have them.
	 * @param array|null $extras Home and away cricket extras. Only the edit screen saves them.
	 * @return int
	 */
	private function make_dashboard_result( $clubs, $season, $goals, $runs = null, $extras = null ) {
		$sides = array( 'home', 'away' );
		$id    = $this->make_dashboard_match( $clubs[0], $clubs[1], 'Result', '2020-01-04 15:00:00', true, $season );
		if ( $goals ) {
			update_post_meta( $id, 'wpcm_goals', maybe_serialize( array( 'total' => array_combine( $sides, $goals ) ) ) );
			update_post_meta( $id, 'wpcm_home_goals', $goals[0] );
			update_post_meta( $id, 'wpcm_away_goals', $goals[1] );
		}
		if ( $runs ) {
			update_post_meta( $id, '_wpcm_match_runs', maybe_serialize( array_combine( $sides, $runs ) ) );
		}
		if ( $extras ) {
			update_post_meta( $id, '_wpcm_match_extras', maybe_serialize( array_combine( $sides, $extras ) ) );
		}

		return $id;
	}

	/**
	 * Render the club dashboard and return its Performance Stats.
	 *
	 * @return string[] Win Percentage, Biggest Win, scored and conceded.
	 */
	private function dashboard_stats() {
		require_once WPCM()->plugin_path() . '/includes/admin/class-wpcm-admin-dashboard.php';

		ob_start();
		try {
			WPCM_Admin_Dashboard::output();
		} finally {
			$html = ob_get_clean();
		}

		preg_match_all( '/<div class="value">([^<]*)<\/div>/', $html, $values );
		$this->assertCount( 4, $values[1], 'The dashboard shows four stats.' );

		return array_map(
			function ( $value ) {
				return trim( preg_replace( '/\s+/', ' ', $value ) );
			},
			$values[1]
		);
	}

	public function test_dashboard_stats_leave_out_postponed_matches() {
		list( $ours, $other, $season ) = $this->use_club_dashboard();
		// Played 5-0, then Postponed was ticked with Result left ticked. The hidden score is still saved.
		$postponed = $this->make_dashboard_result( array( $ours, $other ), $season, array( '5', '0' ) );
		update_post_meta( $postponed, '_wpcm_postponed', '1' );
		update_post_meta( $postponed, '_wpcm_walkover', '' );
		// The edit screen stores an empty string when Postponed is unticked. Imported matches don't have the key.
		$played = $this->make_dashboard_result( array( $other, $ours ), $season, array( '1', '2' ) );
		update_post_meta( $played, '_wpcm_postponed', '' );
		$this->make_dashboard_result( array( $ours, $other ), $season, array( '0', '1' ) );

		$this->assertSame( array( '50%', '1 - 2', '2', '2' ), $this->dashboard_stats() );
	}

	public function test_dashboard_stats_when_every_played_match_was_postponed() {
		list( $ours, $other, $season ) = $this->use_club_dashboard();
		$postponed = $this->make_dashboard_result( array( $ours, $other ), $season, array( '5', '0' ) );
		update_post_meta( $postponed, '_wpcm_postponed', '1' );
		update_post_meta( $postponed, '_wpcm_walkover', 'home_win' );

		$this->assertSame( array( '', '', '0', '0' ), $this->dashboard_stats() );
	}

	/**
	 * @dataProvider dashboard_results_without_a_win
	 *
	 * @param array|null $goals   Home and away goals.
	 * @param string[]   $expected Dashboard stats.
	 */
	public function test_dashboard_has_no_biggest_win_without_a_win( $goals, $expected ) {
		list( $ours, $other, $season ) = $this->use_club_dashboard();
		$this->make_dashboard_result( array( $ours, $other ), $season, $goals );

		$this->assertSame( $expected, $this->dashboard_stats() );
	}

	public function dashboard_results_without_a_win() {
		return array(
			'defeat'          => array( array( '0', '3' ), array( '0%', '', '0', '3' ) ),
			'draw'            => array( array( '2', '2' ), array( '0%', '', '2', '2' ) ),
			'no score stored' => array( null, array( '0%', '', '0', '0' ) ),
		);
	}

	/**
	 * @dataProvider dashboard_cricket_scores
	 *
	 * @param array|null $goals    Home and away goals.
	 * @param array|null $runs     Home and away runs.
	 * @param array|null $extras   Home and away extras.
	 * @param string[]   $expected Dashboard stats.
	 */
	public function test_dashboard_stats_use_cricket_runs_and_extras( $goals, $runs, $extras, $expected ) {
		list( $ours, $other, $season ) = $this->use_club_dashboard( 'cricket' );
		$this->make_dashboard_result( array( $ours, $other ), $season, $goals, $runs, $extras );

		$this->assertSame( $expected, $this->dashboard_stats() );
	}

	public function dashboard_cricket_scores() {
		return array(
			'edit screen'                      => array( null, array( '200', '150' ), array( '0', '0' ), array( '100%', '200 - 150', '200', '150' ) ),
			'edit screen, with extras'         => array( null, array( '150', '155' ), array( '20', '' ), array( '100%', '170 - 155', '170', '155' ) ),
			'quick edit, then the edit screen' => array( array( '90', '100' ), array( '200', '150' ), array( '0', '0' ), array( '100%', '200 - 150', '200', '150' ) ),
			'import'                           => array( array( '200', '150' ), array( '200', '150' ), null, array( '100%', '200 - 150', '200', '150' ) ),
			'older import, goals only'         => array( array( '200', '150' ), null, null, array( '100%', '200 - 150', '200', '150' ) ),
			'older import, updated as 0-0'     => array( array( '200', '150' ), array( '0', '0' ), array( '0', '0' ), array( '100%', '200 - 150', '200', '150' ) ),
		);
	}

	public function dashboard_modes() {
		return array(
			'club mode'   => array( 'club' ),
			'league mode' => array( 'league' ),
		);
	}
}

<?php
/**
 * Admin menus, status page helpers, help tabs, editor button, importers and the extensions page.
 */

require_once __DIR__ . '/AdminTestHelpers.php';

class AdminMenusStatusTest extends WPCMTestCase {

	use AdminTestHelpersTrait;

	public function _setUp() {
		parent::_setUp();
		$this->admin_set_up();
		$this->load_admin_functions();
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	public function _tearDown() {
		set_current_screen( 'front' );
		$this->admin_tear_down();
		parent::_tearDown();
	}

	private function fresh( $class_name, $file ) {
		require_once WPCM()->plugin_path() . '/includes/admin/' . $file;
		$this->remove_instance_hooks( $class_name );

		return new $class_name();
	}

	public function test_menus_register_for_manager() {
		global $menu, $submenu, $_wp_submenu_nopriv, $_registered_pages;
		$menu               = array();
		$submenu            = array();
		$_wp_submenu_nopriv = array();
		$this->login_as( 'administrator' );
		set_current_screen( 'dashboard' );
		update_option( 'wpcm_mode', 'club' );

		$menus = $this->fresh( 'WPCM_Admin_Menus', 'class-wpcm-admin-menus.php' );
		$menus->admin_menu();
		$menus->dashboard_menu();
		$menus->taxonomy_menu();
		$menus->settings_menu();
		$menus->status_menu();

		$slugs = wp_list_pluck( $submenu['wpcm-dashboard'], 2 );
		$this->assertContains( 'wpcm-settings', $slugs );
		$this->assertContains( 'wpcm-status', $slugs );
		$this->assertContains( 'edit.php?post_type=wpcm_roster', $slugs, 'Rosters appear in club mode.' );
		$this->assertContains( 'wpcm-dashboard', wp_list_pluck( $menu, 2 ) );
	}

	public function test_league_mode_hides_teams_and_rosters() {
		global $submenu;
		$submenu = array();
		$this->login_as( 'administrator' );
		set_current_screen( 'dashboard' );
		update_option( 'wpcm_mode', 'league' );

		$menus = $this->fresh( 'WPCM_Admin_Menus', 'class-wpcm-admin-menus.php' );
		$menus->taxonomy_menu();

		$this->assertNotContains( 'edit.php?post_type=wpcm_roster', wp_list_pluck( $submenu['wpcm-dashboard'], 2 ) );
	}

	public function test_menu_highlight_for_taxonomy_screens() {
		global $parent_file, $submenu_file, $post_type;
		$menus        = $this->fresh( 'WPCM_Admin_Menus', 'class-wpcm-admin-menus.php' );
		$parent_file  = 'edit.php?post_type=wpcm_club';
		$submenu_file = 'edit-tags.php?taxonomy=wpcm_season&amp;post_type=wpcm_club';
		$post_type    = 'wpcm_club';

		$menus->menu_highlight();

		$this->assertSame( 'wpcm-dashboard', $parent_file );
	}

	public function test_status_file_version_and_template_scan() {
		require_once WPCM()->plugin_path() . '/includes/admin/class-wpcm-admin-status.php';

		$this->assertSame( '', WPCM_Admin_Status::get_file_version( '/no/such/file.php' ) );
		$files = WPCM_Admin_Status::scan_template_files( WPCM()->plugin_path() . '/templates' );
		$this->assertContains( 'content-single-player.php', $files );
		$this->assertNotEmpty( WPCM_Admin_Status::get_file_version( WPCM()->plugin_path() . '/templates/content-single-player.php' ) );
	}

	public function test_status_page_renders() {
		require_once WPCM()->plugin_path() . '/includes/admin/class-wpcm-admin-status.php';
		$this->login_as( 'administrator' );
		$this->stub_http( $this->http_json( array() ) );

		ob_start();
		WPCM_Admin_Status::output();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'WP Club Manager', $html );
	}

	public function test_status_page_shows_site_url_without_php_notice() {
		require_once WPCM()->plugin_path() . '/includes/admin/class-wpcm-admin-status.php';
		$this->login_as( 'administrator' );
		$this->stub_http( $this->http_json( array() ) );

		update_option( 'siteurl', 'http://example.org' );

		ob_start();
		WPCM_Admin_Status::output();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'http://example.org', $html, 'Site URL must be rendered in the status table.' );
	}

	public function test_help_tabs_on_plugin_screens_only() {
		$help = $this->fresh( 'WPCM_Admin_Help', 'class-wpcm-admin-help.php' );

		set_current_screen( 'edit-wpcm_club' );
		$help->add_tabs();
		$this->assertNotNull( get_current_screen()->get_help_tab( 'wpclubmanager_support_tab' ) );

		set_current_screen( 'edit-post' );
		$help->add_tabs();
		$this->assertNull( get_current_screen()->get_help_tab( 'wpclubmanager_support_tab' ) );
	}

	public function test_editor_button_registration() {
		$editor = $this->fresh( 'WPCM_Admin_Editor', 'class-wpcm-admin-editor.php' );

		$this->assertSame( array( 'bold', 'wpcm_shortcodes_button' ), $editor->register_shortcode_button( array( 'bold' ) ) );
		$this->assertStringEndsWith( '/assets/js/admin/editor.js', $editor->add_shortcode_tinymce_plugin( array() )['wpcm_shortcodes_button'] );
		$this->assertFileExists( $editor->add_tinymce_lang( array() )['wpcm_shortcodes_button'] );

		$this->login_as( 'subscriber' );
		$editor->add_shortcode_button();
		$this->assertFalse( has_filter( 'mce_buttons', array( $editor, 'register_shortcode_button' ) ) );

		$user = $this->login_as( 'editor' );
		update_user_option( $user, 'rich_editing', 'true' );
		$editor->add_shortcode_button();
		$this->assertNotFalse( has_filter( 'mce_buttons', array( $editor, 'register_shortcode_button' ) ) );
	}

	public function test_importers_registered() {
		global $wp_importers;
		require_once ABSPATH . 'wp-admin/includes/import.php';
		$importers = $this->fresh( 'WPCM_Admin_Importers', 'class-wpcm-admin-importers.php' );

		$importers->register_importers();

		foreach ( array( 'wpclubmanager_player_csv', 'wpclubmanager_staff_csv', 'wpclubmanager_club_csv', 'wpclubmanager_match_csv' ) as $id ) {
			$this->assertArrayHasKey( $id, $wp_importers );
		}
	}

	public function test_dashboard_renders_in_league_mode_and_with_no_data() {
		require_once WPCM()->plugin_path() . '/includes/admin/class-wpcm-admin-dashboard.php';
		$this->login_as( 'administrator' );

		foreach ( array( 'league', 'club' ) as $mode ) {
			update_option( 'wpcm_mode', $mode );
			ob_start();
			WPCM_Admin_Dashboard::output();
			$html = ob_get_clean();
			$this->assertStringContainsString( 'wpcm-dashboard', $html, "Dashboard renders in {$mode} mode." );
		}
	}

	/**
	 * Characterisation (proposed): the extensions page view is missing, and the
	 * extensions_menu() that would link to it is never hooked.
	 */
	public function test_extensions_view_is_missing_and_unhooked() {
		$this->assertFileDoesNotExist( WPCM()->plugin_path() . '/includes/admin/views/html-admin-page-extensions.php' );

		$menus = $this->fresh( 'WPCM_Admin_Menus', 'class-wpcm-admin-menus.php' );
		$this->assertFalse( has_action( 'admin_menu', array( $menus, 'extensions_menu' ) ) );
	}
}

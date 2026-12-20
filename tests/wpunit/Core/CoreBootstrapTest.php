<?php
/**
 * Tests for plugin bootstrap pieces: the main WP_Club_Manager class,
 * autoloader, widget registration, countries, deprecated functions and
 * the WP-CLI command.
 */

class CoreBootstrapTest extends WPCMTestCase {

	// ------------------------------------------------------------------
	// Main class
	// ------------------------------------------------------------------

	public function test_wpcm_returns_singleton_and_legacy_alias() {
		$this->assertSame( WPCM(), WPCM() );
		$this->assertInstanceOf( 'WP_Club_Manager', WPCM() );
		$this->assertTrue( class_exists( 'WPClubManager' ), 'Legacy class alias for addons.' );
		$this->assertSame( WPCM(), WP_Club_Manager::instance( WPCM_PLUGIN_FILE, '0.0.0' ) );
	}

	public function test_constants_defined() {
		foreach ( array( 'WPCM_PLUGIN_FILE', 'WPCM_VERSION', 'WPCM_TEMPLATE_PATH', 'WPCM_URL', 'WPCM_PATH', 'WPCM_PLUGIN_BASENAME', 'WPCM_BASENAME' ) as $const ) {
			$this->assertTrue( defined( $const ), $const );
		}
		$this->assertSame( WPCM_VERSION, WPCM()->version );
		$this->assertSame( 'wpclubmanager/', WPCM_TEMPLATE_PATH );
		$this->assertStringEndsWith( '/', WPCM_PATH );
	}

	public function test_helper_paths() {
		$this->assertSame( untrailingslashit( WPCM_URL ), WPCM()->plugin_url() );
		$this->assertSame( untrailingslashit( WPCM_PATH ), WPCM()->plugin_path() );
		$this->assertFileExists( WPCM()->plugin_path() . '/wpclubmanager.php' );
		$this->assertSame( '/wp-admin/admin-ajax.php', WPCM()->ajax_url() );
	}

	public function test_template_path_filter() {
		$cb = function () {
			return 'clubs/';
		};
		add_filter( 'wpcm_template_path', $cb );
		$path = WPCM()->template_path();
		remove_filter( 'wpcm_template_path', $cb );
		$this->assertSame( 'clubs/', $path );
		$this->assertSame( 'wpclubmanager/', WPCM()->template_path() );
	}

	public function test_plugin_action_links_prepended_and_filterable() {
		$cb = function () {
			return 'https://example.org/docs/';
		};
		add_filter( 'wpclubmanager_docs_url', $cb );
		$links = WPCM()->plugin_action_links( array( 'deactivate' => '<a>Deactivate</a>' ) );
		remove_filter( 'wpclubmanager_docs_url', $cb );

		$this->assertSame( array( 'settings', 'docs', 'support', 'deactivate' ), array_keys( $links ) );
		$this->assertStringContainsString( 'page=wpcm-settings', $links['settings'] );
		$this->assertStringContainsString( 'https://example.org/docs/', $links['docs'] );
		$this->assertNotFalse( has_filter( 'plugin_action_links_' . WPCM_PLUGIN_BASENAME, array( WPCM(), 'plugin_action_links' ) ) );
	}

	public function test_clone_and_wakeup_are_doing_it_wrong() {
		$this->setExpectedIncorrectUsage( '__clone' );
		$this->setExpectedIncorrectUsage( '__wakeup' );
		WPCM()->__clone();
		WPCM()->__wakeup();
	}

	public function test_init_loads_countries_and_sports() {
		$this->assertInstanceOf( 'WPCM_Countries', WPCM()->countries );
		$this->assertInstanceOf( 'WPCM_Sports', WPCM()->sports );
		$this->assertSame( 1, did_action( 'wpclubmanager_loaded' ) );
		$this->assertGreaterThan( 0, did_action( 'wpcm_init' ) );
	}

	public function test_compatibility_registers_image_sizes() {
		WPCM()->compatibility();
		$sizes = wp_get_additional_image_sizes();
		foreach ( array( 'crest-large', 'crest-medium', 'crest-small', 'player_thumbnail', 'player_single', 'staff_thumbnail', 'staff_single', 'club_thumbnail', 'club_single' ) as $size ) {
			$this->assertArrayHasKey( $size, $sizes, $size );
		}
		$this->assertSame( 25, $sizes['crest-small']['width'] );
		$this->assertTrue( current_theme_supports( 'post-thumbnails', 'wpcm_player' ) );
		$this->assertTrue( post_type_supports( 'post', 'thumbnail' ), 'Posts keep featured images.' );
	}

	public function test_template_debug_mode_constant_defined() {
		$this->assertTrue( defined( 'WPCM_TEMPLATE_DEBUG_MODE' ) );
		WPCM()->wpcm_template_debug_mode(); // Second call must not redefine.
		$this->assertIsBool( WPCM_TEMPLATE_DEBUG_MODE );
	}

	public function test_core_hooks_registered() {
		$this->assertNotFalse( has_action( 'init', array( WPCM(), 'init' ) ) );
		$this->assertNotFalse( has_action( 'init', array( 'WPCM_Shortcodes', 'init' ) ) );
		$this->assertNotFalse( has_action( 'after_setup_theme', array( WPCM(), 'include_template_functions' ) ) );
		$this->assertNotFalse( has_action( 'tgmpa_register', array( WPCM(), 'wp_club_manager_register_required_plugins' ) ) );
	}

	// ------------------------------------------------------------------
	// Autoloader
	// ------------------------------------------------------------------

	public function test_autoloader_loads_meta_box_class() {
		$this->assertTrue( class_exists( 'WPCM_Meta_Box_Club_Details' ) );
	}

	public function test_autoloader_loads_shortcode_and_plain_classes() {
		$this->assertTrue( class_exists( 'WPCM_Shortcode_Staff_Gallery' ) );
		$this->assertTrue( class_exists( 'WPCM_Reset_Database' ) );
	}

	public function test_autoloader_ignores_unknown_classes_quietly() {
		$this->assertFalse( class_exists( 'WPCM_Core_Does_Not_Exist' ) );
		$this->assertFalse( class_exists( 'WPCM_Shortcode_Core_Missing' ) );
		$this->assertFalse( class_exists( 'Core_Not_A_Plugin_Class' ) );
	}

	// ------------------------------------------------------------------
	// Widgets
	// ------------------------------------------------------------------

	public function test_widgets_registered() {
		global $wp_widget_factory;
		$this->assertNotFalse( has_action( 'widgets_init', 'wpcm_register_widgets' ) );
		foreach ( array( 'WPCM_Fixtures_Widget', 'WPCM_Players_Widget', 'WPCM_Results_Widget', 'WPCM_Sponsors_Widget', 'WPCM_Standings_Widget', 'WPCM_Birthdays_Widget' ) as $class ) {
			$this->assertArrayHasKey( $class, $wp_widget_factory->widgets, $class );
		}
	}

	// ------------------------------------------------------------------
	// Countries
	// ------------------------------------------------------------------

	public function test_countries_list() {
		$countries = ( new WPCM_Countries() )->countries;
		$this->assertGreaterThan( 240, count( $countries ) );
		$this->assertSame( 'England', $countries['en'] );
		$this->assertSame( 'Scotland', $countries['sf'] );
		$this->assertSame( 'United Kingdom (UK)', $countries['gb'] );
		foreach ( array_keys( $countries ) as $code ) {
			$this->assertFileExists( WPCM_PATH . 'assets/images/flags/' . $code . '.png', "Flag for $code" );
		}
	}

	public function test_countries_filter() {
		$cb = function ( $c ) {
			$c['xx'] = 'Core Land';
			return $c;
		};
		add_filter( 'wpclubmanager_countries', $cb );
		$countries = ( new WPCM_Countries() )->countries;
		remove_filter( 'wpclubmanager_countries', $cb );
		$this->assertSame( 'Core Land', $countries['xx'] );
	}

	public function test_country_dropdown_selects_and_sorts() {
		ob_start();
		( new WPCM_Countries() )->country_dropdown_options( 'fr' );
		$html = ob_get_clean();

		$this->assertStringContainsString( '<option selected="selected" value="fr">France</option>', $html );
		$this->assertSame( 1, substr_count( $html, 'selected=' ) );
		$this->assertLessThan( strpos( $html, 'value="fr"' ), strpos( $html, 'value="en"' ), 'Sorted by name.' );
	}

	public function test_country_dropdown_unsorted_when_filtered() {
		add_filter( 'wpclubmanager_sort_countries', '__return_false' );
		ob_start();
		( new WPCM_Countries() )->country_dropdown_options();
		$html = ob_get_clean();
		remove_filter( 'wpclubmanager_sort_countries', '__return_false' );
		$this->assertStringStartsWith( '<option value="af">', $html );
	}

	/**
	 * Country names come from translations and the wpclubmanager_countries
	 * filter, and were printed into the admin dropdown without escaping.
	 */
	public function test_country_dropdown_escapes_names() {
		$cb = function ( $c ) {
			$c['xx'] = 'Bad<script>alert(1)</script>';
			return $c;
		};
		add_filter( 'wpclubmanager_countries', $cb );
		ob_start();
		( new WPCM_Countries() )->country_dropdown_options();
		$html = ob_get_clean();
		remove_filter( 'wpclubmanager_countries', $cb );

		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringContainsString( '&#197;land Islands', $html, 'Existing entities are not double encoded.' );
	}

	public function test_country_dropdown_js_escape_mode() {
		$cb = function () {
			return array( 'ci' => "C\xC3\xB4te d'Ivoire" );
		};
		add_filter( 'wpclubmanager_countries', $cb );
		ob_start();
		( new WPCM_Countries() )->country_dropdown_options( 'ci', true );
		$html = ob_get_clean();
		remove_filter( 'wpclubmanager_countries', $cb );
		$this->assertStringContainsString( "d\\'Ivoire", $html );
	}

	// ------------------------------------------------------------------
	// Deprecated functions
	// ------------------------------------------------------------------

	/**
	 * @return array
	 */
	public function deprecated_noops() {
		return array(
			array( 'wpcm_enqueue_js', array( 'x' ) ),
			array( 'wpcm_print_js', array() ),
			array( 'check_jquery', array() ),
			array( 'is_sponsors', array() ),
		);
	}

	/**
	 * @dataProvider deprecated_noops
	 */
	public function test_deprecated_noops_warn( $fn, $args ) {
		$this->setExpectedDeprecated( $fn );
		$this->assertNull( call_user_func_array( $fn, $args ) );
	}

	public function test_get_wpcm_player_stats_from_post_proxies() {
		$this->setExpectedDeprecated( 'get_wpcm_player_stats_from_post' );
		$player = self::factory()->post->create( array( 'post_type' => 'wpcm_player' ) );
		$this->assertSame( get_wpcm_player_stats( $player ), get_wpcm_player_stats_from_post( $player ) );
	}

	public function test_wpcm_match_player_row_renders_lineup_row() {
		$this->setExpectedDeprecated( 'wpcm_match_player_row' );
		$player = self::factory()->post->create(
			array(
				'post_type'  => 'wpcm_player',
				'post_title' => 'Row Player',
			)
		);
		$GLOBALS['post'] = self::factory()->post->create_and_get( array( 'post_type' => 'wpcm_match' ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		ob_start();
		wpcm_match_player_row( $player, array(), 3 );
		$html = ob_get_clean();
		$this->assertStringContainsString( '<tr>', $html );
	}

	// ------------------------------------------------------------------
	// WP-CLI
	// ------------------------------------------------------------------

	/**
	 * `wp clubmanager reset` required the reset class with a path relative
	 * to the current directory, so it fatalled unless WP-CLI was run from
	 * inside the plugin folder.
	 */
	public function test_cli_reset_works_outside_plugin_directory() {
		if ( ! class_exists( 'WP_CLI_Command', false ) ) {
			eval( 'class WP_CLI_Command {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged
		}
		if ( ! class_exists( 'WP_CLI', false ) ) {
			eval( 'class WP_CLI { public static $log = array(); public static function confirm( $m ) { self::$log[] = "confirm"; } public static function success( $m ) { self::$log[] = "success"; } }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged
		}
		require_once WPCM_PATH . 'includes/class-wpcm-cli.php';

		// Do not let the reset touch the test database.
		$block = function ( $query ) {
			return 0 === stripos( ltrim( $query ), 'DELETE' ) ? '' : $query;
		};
		add_filter( 'query', $block );

		$cwd = getcwd();
		chdir( sys_get_temp_dir() );
		try {
			( new WPCM_CLI() )->reset();
		} finally {
			chdir( $cwd );
			remove_filter( 'query', $block );
		}

		if ( property_exists( 'WP_CLI', 'log' ) ) {
			$this->assertSame( array( 'confirm', 'success' ), WP_CLI::$log );
		}
		$this->assertTrue( class_exists( 'WPCM_Reset_Database', false ) );
	}
}

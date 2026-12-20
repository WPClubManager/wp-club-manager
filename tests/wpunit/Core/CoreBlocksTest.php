<?php
/**
 * Tests for WPCM_Blocks: category registration, attribute schemas (and
 * their parity with the editor script), render callbacks and output.
 */

class CoreBlocksTest extends WPCMTestCase {

	/**
	 * Blocks registered in every mode.
	 *
	 * @var string[]
	 */
	private $blocks = array(
		'wpcm/match-list',
		'wpcm/player-list',
		'wpcm/player-gallery',
		'wpcm/staff-list',
		'wpcm/staff-gallery',
		'wpcm/league-table',
		'wpcm/map-venue',
	);

	/**
	 * Mode before the test.
	 *
	 * @var mixed
	 */
	private $mode;

	public function _setUp() {
		parent::_setUp();
		$this->mode = get_option( 'wpcm_mode' );
		update_option( 'wpcm_disable_cache', 'yes' );
	}

	public function _tearDown() {
		update_option( 'wpcm_mode', $this->mode );
		parent::_tearDown();
	}

	/**
	 * Parse attribute defaults out of the editor script.
	 *
	 * @return array block name => attribute => default.
	 */
	private function js_attributes() {
		$js     = file_get_contents( WPCM_PATH . 'assets/js/blocks/wpcm-blocks-editor.js' ); // phpcs:ignore
		$parts  = preg_split( "/registerBlockType\(\s*'(wpcm\/[a-z-]+)'/", $js, -1, PREG_SPLIT_DELIM_CAPTURE );
		$result = array();
		for ( $i = 1; $i < count( $parts ); $i += 2 ) { // phpcs:ignore
			$body = $parts[ $i + 1 ];
			preg_match( '/attributes:\s*\{(.*?)\n\t*\},/s', $body, $m );
			preg_match_all( "/(\w+):\s*\{\s*type:\s*'(\w+)',\s*default:\s*'([^']*)'\s*\}/", $m[1], $attrs, PREG_SET_ORDER );
			foreach ( $attrs as $a ) {
				$result[ $parts[ $i ] ][ $a[1] ] = array( $a[2], $a[3] );
			}
		}
		return $result;
	}

	// ------------------------------------------------------------------
	// Registration
	// ------------------------------------------------------------------

	public function test_init_hooks_registration() {
		$this->assertNotFalse( has_action( 'init', array( 'WPCM_Blocks', 'register_blocks' ) ) );
		$this->assertNotFalse( has_filter( 'block_categories_all', array( 'WPCM_Blocks', 'register_category' ) ) );
	}

	public function test_all_blocks_registered_with_category_and_script() {
		$registry = WP_Block_Type_Registry::get_instance();
		foreach ( $this->blocks as $name ) {
			$type = $registry->get_registered( $name );
			$this->assertNotNull( $type, $name );
			$this->assertSame( 'wp-club-manager', $type->category, $name );
			$this->assertContains( 'wpcm-blocks-editor', $type->editor_script_handles, $name );
			$this->assertNotEmpty( $type->title, $name );
		}
	}

	public function test_register_blocks_is_idempotent() {
		WPCM_Blocks::register_blocks();
		$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( 'wpcm/match-list' ) );
	}

	public function test_editor_script_registered_with_dependencies_and_config() {
		$script = wp_scripts()->query( 'wpcm-blocks-editor', 'registered' );
		$this->assertNotFalse( $script );
		foreach ( array( 'wp-blocks', 'wp-element', 'wp-server-side-render', 'wp-i18n' ) as $dep ) {
			$this->assertContains( $dep, $script->deps );
		}
		$this->assertStringContainsString( 'assets/js/blocks/wpcm-blocks-editor.js', $script->src );
		$this->assertStringContainsString( 'wpcmBlocksConfig', (string) wp_scripts()->get_data( 'wpcm-blocks-editor', 'data' ) );
	}

	/**
	 * Unregister all WPCM blocks, switch mode and register again.
	 *
	 * @param string $mode club or league.
	 * @return bool Whether match-opponents got registered.
	 */
	private function reregister_in_mode( $mode ) {
		$registry = WP_Block_Type_Registry::get_instance();
		foreach ( array_merge( $this->blocks, array( 'wpcm/match-opponents' ) ) as $name ) {
			if ( $registry->is_registered( $name ) ) {
				$registry->unregister( $name );
			}
		}
		update_option( 'wpcm_mode', $mode );
		WPCM_Blocks::register_blocks();
		return $registry->is_registered( 'wpcm/match-opponents' );
	}

	public function test_match_opponents_registered_only_in_club_mode() {
		$had_opponents = WP_Block_Type_Registry::get_instance()->is_registered( 'wpcm/match-opponents' );

		$league = $this->reregister_in_mode( 'league' );
		$club   = $this->reregister_in_mode( 'club' );

		// Restore the registry as it was before the test.
		$this->reregister_in_mode( $had_opponents ? 'club' : 'league' );

		$this->assertFalse( $league );
		$this->assertTrue( $club );
	}

	public function test_attributes_are_strings_with_defaults() {
		$registry = WP_Block_Type_Registry::get_instance();
		foreach ( $this->blocks as $name ) {
			foreach ( $registry->get_registered( $name )->attributes as $attr => $schema ) {
				if ( in_array( $attr, array( 'lock', 'metadata', 'className', 'style' ), true ) ) {
					continue; // Core-added attributes.
				}
				$this->assertSame( 'string', $schema['type'], "$name.$attr" );
				$this->assertArrayHasKey( 'default', $schema, "$name.$attr" );
			}
		}
	}

	/**
	 * Every attribute the editor can set must exist server side with the
	 * same default, otherwise ServerSideRender requests fail validation
	 * (rest_invalid_param) or the preview differs from the front end.
	 */
	public function test_editor_attributes_match_server_schema() {
		$js       = $this->js_attributes();
		$registry = WP_Block_Type_Registry::get_instance();
		$this->assertNotEmpty( $js );

		foreach ( $js as $name => $attrs ) {
			if ( 'wpcm/match-opponents' === $name && ! $registry->is_registered( $name ) ) {
				continue; // Club mode only.
			}
			$php = $registry->get_registered( $name )->attributes;
			foreach ( $attrs as $attr => $def ) {
				$this->assertArrayHasKey( $attr, $php, "$name.$attr missing server side" );
				$this->assertSame( $def[0], $php[ $attr ]['type'], "$name.$attr type" );
				$this->assertSame( $def[1], $php[ $attr ]['default'], "$name.$attr default" );
			}
		}
	}

	// ------------------------------------------------------------------
	// Category
	// ------------------------------------------------------------------

	public function test_register_category_appends_category() {
		$cats = WPCM_Blocks::register_category( array( array( 'slug' => 'text' ) ) );
		$this->assertSame( array( 'text', 'wp-club-manager' ), wp_list_pluck( $cats, 'slug' ) );
		$this->assertSame( 'awards', $cats[1]['icon'] );
	}

	public function test_register_category_does_not_duplicate() {
		$cats = WPCM_Blocks::register_category( WPCM_Blocks::register_category( array() ) );
		$this->assertCount( 1, $cats );
	}

	/**
	 * On WP 5.8+ the category was added by both block_categories_all and
	 * the deprecated block_categories filter, so the post editor got the
	 * category twice and a deprecation notice fired on every editor load.
	 */
	public function test_post_editor_gets_category_once_without_deprecation() {
		$post  = self::factory()->post->create_and_get();
		$cats  = get_block_categories( $post );
		$slugs = wp_list_pluck( $cats, 'slug' );
		$this->assertSame( 1, count( array_keys( $slugs, 'wp-club-manager', true ) ) );
	}

	// ------------------------------------------------------------------
	// Rendering
	// ------------------------------------------------------------------

	/**
	 * @return string[]
	 */
	public function render_callbacks() {
		return array(
			array( 'render_match_list' ),
			array( 'render_player_list' ),
			array( 'render_player_gallery' ),
			array( 'render_staff_list' ),
			array( 'render_staff_gallery' ),
			array( 'render_league_table' ),
			array( 'render_map_venue' ),
			array( 'render_match_opponents' ),
		);
	}

	/**
	 * @dataProvider render_callbacks
	 */
	public function test_render_callbacks_return_string_with_block_defaults( $method ) {
		$name     = 'wpcm/' . str_replace( '_', '-', substr( $method, 7 ) );
		$type     = WP_Block_Type_Registry::get_instance()->get_registered( $name );
		$defaults = array();
		if ( $type ) {
			foreach ( $type->attributes as $attr => $schema ) {
				if ( isset( $schema['default'] ) ) {
					$defaults[ $attr ] = $schema['default'];
				}
			}
		}
		// Shortcode classes (outside this area) still warn on some empty
		// attributes, e.g. player lists without a roster in club mode. Only
		// tolerate warnings raised from includes/shortcodes/.
		$foreign = array();
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
			function ( $no, $str, $file ) use ( &$foreign ) {
				if ( false === strpos( $file, 'includes/shortcodes/' ) ) {
					$foreign[] = $str . ' in ' . $file;
				}
				return true;
			},
			E_WARNING | E_NOTICE
		);
		try {
			$out = call_user_func( array( 'WPCM_Blocks', $method ), $defaults, '', null );
		} finally {
			restore_error_handler();
		}
		$this->assertIsString( $out );
		$this->assertSame( array(), $foreign );
	}

	public function test_player_list_block_renders_players_and_escaped_title() {
		update_option( 'wpcm_mode', 'league' );
		$player = self::factory()->post->create(
			array(
				'post_type'   => 'wpcm_player',
				'post_title'  => 'Block Player',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $player, 'wpcm_number', 7 );

		$html = do_blocks( '<!-- wp:wpcm/player-list {"title":"Squad \u003cscript\u003ealert(1)\u003c/script\u003e"} /-->' );

		$this->assertStringContainsString( '<span class="last-name">Player</span>', $html );
		$this->assertStringContainsString( 'Squad', $html );
		$this->assertStringNotContainsString( '<script>', $html );
	}

	public function test_render_output_is_wrapped() {
		update_option( 'wpcm_mode', 'league' );
		$html = WPCM_Blocks::render_player_list( array( 'title' => 'X' ) );
		$this->assertStringContainsString( 'wpcm-shortcode-wrapper', $html );
	}

	public function test_map_venue_block_with_unknown_venue_renders_nothing() {
		$this->assertSame( '', trim( wp_strip_all_tags( WPCM_Blocks::render_map_venue( array( 'id' => '999999' ) ) ) ) );
	}
}

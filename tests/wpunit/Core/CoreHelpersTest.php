<?php
/**
 * Tests for includes/wpcm-core-functions.php: template resolution with theme
 * overrides, image sizes, placeholders, term helpers, club permalinks.
 */

class CoreHelpersTest extends WPCMTestCase {

	/**
	 * Temporary theme directory used for override tests.
	 *
	 * @var string
	 */
	private $theme_dir = '';

	/**
	 * Template path globals before the test changed them.
	 *
	 * @var array
	 */
	private $saved_paths = array( null, null );

	public function _tearDown() {
		if ( $this->theme_dir ) {
			$this->remove_dir( $this->theme_dir );
			$this->theme_dir = '';

			$GLOBALS['wp_stylesheet_path'] = $this->saved_paths[0];
			$GLOBALS['wp_template_path']   = $this->saved_paths[1];
		}
		delete_option( 'wpcm_default_club' );
		delete_option( 'wpclubmanager_club_slug' );
		delete_option( 'wpclubmanager_player_slug' );
		parent::_tearDown();
	}

	private function remove_dir( $dir ) {
		$items = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $items as $item ) {
			$item->isDir() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * Point the active theme at a temporary directory containing $files.
	 *
	 * @param array $files Relative path => contents.
	 * @return string Theme directory.
	 */
	private function fake_theme( $files ) {
		$this->theme_dir = trailingslashit( sys_get_temp_dir() ) . 'wpcm-theme-' . wp_generate_password( 8, false );
		foreach ( $files as $path => $contents ) {
			$full = $this->theme_dir . '/' . $path;
			wp_mkdir_p( dirname( $full ) );
			file_put_contents( $full, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		// locate_template() reads these globals, set once per request.
		$this->saved_paths = array( $GLOBALS['wp_stylesheet_path'] ?? null, $GLOBALS['wp_template_path'] ?? null );

		$GLOBALS['wp_stylesheet_path'] = $this->theme_dir;
		$GLOBALS['wp_template_path']   = $this->theme_dir;

		return $this->theme_dir;
	}

	// -----------------------------------------------------------------------
	// Template resolution
	// -----------------------------------------------------------------------

	public function test_locate_template_prefers_theme_wpclubmanager_folder() {
		$dir = $this->fake_theme(
			array(
				'wpclubmanager/single-player.php' => 'theme folder',
				'single-player.php'               => 'theme root',
			)
		);

		$this->assertSame( $dir . '/wpclubmanager/single-player.php', wpclubmanager_locate_template( 'single-player.php' ) );
	}

	public function test_locate_template_falls_back_to_theme_root() {
		$dir = $this->fake_theme( array( 'single-player.php' => 'theme root' ) );

		$this->assertSame( $dir . '/single-player.php', wpclubmanager_locate_template( 'single-player.php' ) );
	}

	public function test_locate_template_respects_custom_template_path() {
		$dir = $this->fake_theme( array( 'custom/layout/sidebar.php' => 'x' ) );

		$this->assertSame( $dir . '/custom/layout/sidebar.php', wpclubmanager_locate_template( 'layout/sidebar.php', 'custom' ) );
	}

	public function test_get_template_uses_theme_override_and_passes_args() {
		$this->fake_theme( array( 'wpclubmanager/layout/sidebar.php' => '<?php echo "override:" . esc_html( $greeting );' ) );

		$output = wpcm_get_template_html( 'layout/sidebar.php', array( 'greeting' => 'hi' ) );

		$this->assertSame( 'override:hi', $output );
	}

	public function test_get_template_fires_before_and_after_actions() {
		$this->fake_theme( array( 'wpclubmanager/layout/sidebar.php' => 'body' ) );
		$events = array();
		add_action(
			'wpclubmanager_before_template_part',
			function ( $name ) use ( &$events ) {
				$events[] = 'before:' . $name;
			}
		);
		add_action(
			'wpclubmanager_after_template_part',
			function ( $name ) use ( &$events ) {
				$events[] = 'after:' . $name;
			}
		);

		wpcm_get_template_html( 'layout/sidebar.php' );

		$this->assertSame( array( 'before:layout/sidebar.php', 'after:layout/sidebar.php' ), $events );
	}

	public function test_get_template_with_missing_file_flags_incorrect_usage() {
		$this->setExpectedIncorrectUsage( 'wpclubmanager_get_template' );

		$this->assertSame( '', wpcm_get_template_html( 'does-not-exist.php' ) );
	}

	public function test_get_template_filter_can_swap_file() {
		$dir = $this->fake_theme( array( 'alt.php' => 'swapped' ) );
		add_filter(
			'wpclubmanager_get_template',
			function () use ( $dir ) {
				return $dir . '/alt.php';
			}
		);

		$this->assertSame( 'swapped', wpcm_get_template_html( 'layout/sidebar.php' ) );
	}

	public function test_get_template_part_prefers_theme_slug_name() {
		$this->fake_theme(
			array(
				'wpclubmanager/content-single-player.php' => 'theme part',
			)
		);

		ob_start();
		wpclubmanager_get_template_part( 'content', 'single-player' );
		$this->assertSame( 'theme part', ob_get_clean() );
	}

	public function test_get_template_part_falls_back_to_plugin_template() {
		$located = '';
		add_filter(
			'wpclubmanager_get_template_part',
			function ( $template ) use ( &$located ) {
				$located = $template;
				return ''; // Do not actually render it.
			}
		);

		wpclubmanager_get_template_part( 'content', 'single-player' );

		$this->assertSame( WPCM()->plugin_path() . '/templates/content-single-player.php', $located );
	}

	public function test_get_template_part_without_any_file_renders_nothing() {
		ob_start();
		wpclubmanager_get_template_part( 'nothing', 'here' );
		$this->assertSame( '', ob_get_clean() );
	}

	// -----------------------------------------------------------------------
	// Image sizes and placeholders
	// -----------------------------------------------------------------------

	public function test_get_image_size_from_array() {
		$size = wpcm_get_image_size( array( 40, 50, 0 ) );
		$this->assertSame(
			array(
				'width'  => 40,
				'height' => 50,
				'crop'   => 0,
			),
			$size
		);
	}

	public function test_get_image_size_reads_option() {
		update_option(
			'player_single_image_size',
			array(
				'width'  => '420',
				'height' => '500',
				'crop'   => 0,
			)
		);

		$size = wpcm_get_image_size( 'player_single' );

		$this->assertSame( '420', $size['width'] );
		$this->assertSame( '500', $size['height'] );
		$this->assertSame( 0, $size['crop'] );
	}

	/**
	 * 'club_thumbnail' was listed twice and 'club_single' not at all, so the
	 * club_single size ignored its option and filter-free defaults.
	 */
	public function test_get_image_size_reads_club_single_option() {
		update_option(
			'club_single_image_size',
			array(
				'width'  => '600',
				'height' => '600',
				'crop'   => 1,
			)
		);

		$this->assertSame( '600', wpcm_get_image_size( 'club_single' )['width'] );
	}

	public function test_get_image_size_defaults_and_filter() {
		add_filter(
			'wpclubmanager_get_image_size_unknown_size',
			function ( $size ) {
				$size['width'] = '1';
				return $size;
			}
		);

		$size = wpcm_get_image_size( 'unknown_size' );

		$this->assertSame( '1', $size['width'] );
		$this->assertSame( '300', $size['height'] );
	}

	public function test_crest_image_sizes_are_registered() {
		$sizes = wpcm_get_image_sizes();
		$this->assertSame( 25, $sizes['crest-small']['width'] );
		$this->assertSame( 50, $sizes['crest-medium']['width'] );
		$this->assertSame( 100, $sizes['crest-large']['width'] );
		$this->assertFalse( wpcm_get_image_sizes( 'no-such-size' ) );
	}

	public function test_placeholder_img_uses_image_size() {
		$html = wpcm_placeholder_img( array( 10, 20 ) );
		$this->assertStringContainsString( 'width="10"', $html );
		$this->assertStringContainsString( 'height="20"', $html );
		$this->assertStringContainsString( 'placeholder.png', $html );
	}

	public function test_crest_placeholder_img_known_size() {
		$html = wpcm_crest_placeholder_img( 'crest-medium' );
		$this->assertStringContainsString( 'width="50"', $html );
		$this->assertStringContainsString( 'crest-placeholder.png', $html );
	}

	/**
	 * wpcm_get_match_badges() passes a null size by default, and themes can
	 * pass 'full'. Both used to read an offset on false or a missing key.
	 *
	 * @dataProvider unregistered_sizes
	 */
	public function test_crest_placeholder_img_unknown_size_has_no_warning( $size ) {
		$html = wpcm_crest_placeholder_img( $size );
		$this->assertStringContainsString( 'crest-placeholder.png', $html );
		$this->assertStringContainsString( 'width="25"', $html );
	}

	public function unregistered_sizes() {
		return array(
			'null' => array( null ),
			'full' => array( 'full' ),
			'typo' => array( 'crest-smal' ),
		);
	}

	public function test_match_badges_without_size_has_no_warning() {
		$home  = self::factory()->post->create( array( 'post_type' => 'wpcm_club' ) );
		$away  = self::factory()->post->create( array( 'post_type' => 'wpcm_club' ) );
		$match = self::factory()->post->create( array( 'post_type' => 'wpcm_match' ) );
		update_post_meta( $match, 'wpcm_home_club', $home );
		update_post_meta( $match, 'wpcm_away_club', $away );

		$badges = wpcm_get_match_badges( $match );

		$this->assertCount( 2, $badges );
		$this->assertStringContainsString( 'crest-placeholder.png', $badges[0] );
	}

	// -----------------------------------------------------------------------
	// Term helpers
	// -----------------------------------------------------------------------

	public function test_ordered_post_terms_orders_by_tax_position() {
		$player = self::factory()->post->create( array( 'post_type' => 'wpcm_player' ) );
		$late   = self::factory()->term->create(
			array(
				'taxonomy' => 'wpcm_season',
				'name'     => '2024',
			)
		);
		$early  = self::factory()->term->create(
			array(
				'taxonomy' => 'wpcm_season',
				'name'     => '2025',
			)
		);
		update_term_meta( $late, 'tax_position', 2 );
		update_term_meta( $early, 'tax_position', 1 );
		wp_set_object_terms( $player, array( $late, $early ), 'wpcm_season' );

		$terms = wpcm_get_ordered_post_terms( $player, 'wpcm_season' );

		$this->assertSame( array( $early, $late ), wp_list_pluck( $terms, 'term_id' ) );
	}

	public function test_ordered_post_terms_returns_null_without_terms() {
		$player = self::factory()->post->create( array( 'post_type' => 'wpcm_player' ) );
		$this->assertNull( wpcm_get_ordered_post_terms( $player, 'wpcm_season' ) );
	}

	/**
	 * Victory calls this for wpcm_team in league mode, where the taxonomy is
	 * not registered: the WP_Error was iterated like a term list.
	 */
	public function test_ordered_post_terms_with_unregistered_taxonomy_has_no_warning() {
		$player = self::factory()->post->create( array( 'post_type' => 'wpcm_player' ) );
		$this->assertNull( wpcm_get_ordered_post_terms( $player, 'wpcm_not_registered' ) );
	}

	public function test_get_team_name_uses_team_label_for_default_club() {
		update_option( 'wpcm_mode', 'club' );
		$club  = self::factory()->post->create(
			array(
				'post_type'  => 'wpcm_club',
				'post_title' => 'Home Club',
			)
		);
		$match = self::factory()->post->create( array( 'post_type' => 'wpcm_match' ) );
		$team  = self::factory()->term->create( array( 'taxonomy' => 'wpcm_team' ) );
		update_option( 'taxonomy_term_' . $team, array( 'wpcm_team_label' => 'Under 18s' ) );
		wp_set_object_terms( $match, array( $team ), 'wpcm_team' );
		update_option( 'wpcm_default_club', (string) $club );

		// String ID input.
		$this->assertSame( 'Under 18s', wpcm_get_team_name( (string) $club, $match ) );
		// WP_Post input — the form passed by class-wpcm-admin-post-types.
		$this->assertSame( 'Under 18s', wpcm_get_team_name( get_post( $club ), $match ) );
	}

	public function test_get_team_name_without_label_uses_club_title() {
		$club  = self::factory()->post->create(
			array(
				'post_type'  => 'wpcm_club',
				'post_title' => 'Home Club',
			)
		);
		$match = self::factory()->post->create( array( 'post_type' => 'wpcm_match' ) );
		update_option( 'wpcm_default_club', (string) $club );

		$this->assertSame( 'Home Club', wpcm_get_team_name( (string) $club, $match ) );
	}

	public function test_has_teams() {
		update_option( 'wpcm_mode', 'club' );
		$this->assertFalse( has_teams() );
		self::factory()->term->create( array( 'taxonomy' => 'wpcm_team' ) );
		$this->assertTrue( has_teams() );
	}

	public function test_get_roster_post_ids() {
		$roster = self::factory()->post->create( array( 'post_type' => 'wpcm_roster' ) );
		$this->assertSame( array( 0 ), wpcm_get_roster_post_ids( $roster, '_wpcm_roster_players' ) );

		update_post_meta( $roster, '_wpcm_roster_players', array( '5', 'x', 7, 0 ) );
		$this->assertSame( array( 5, 7 ), wpcm_get_roster_post_ids( $roster, '_wpcm_roster_players' ) );

		update_post_meta( $roster, '_wpcm_roster_staff', serialize( array( 9 ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
		$this->assertSame( array( 9 ), wpcm_get_roster_post_ids( $roster, '_wpcm_roster_staff' ) );
	}

	public function test_get_the_teams_and_seasons_without_terms() {
		$player = self::factory()->post->create( array( 'post_type' => 'wpcm_player' ) );
		$this->assertSame( array(), get_the_teams( $player ) );
		$this->assertSame( array(), get_the_seasons( $player ) );
	}

	public function test_sort_biggest_score() {
		$rows = array(
			array(
				'gd' => 2,
				'f'  => 3,
			),
			array(
				'gd' => 5,
				'f'  => 5,
			),
			array(
				'gd' => 2,
				'f'  => 4,
			),
		);
		usort( $rows, 'sort_biggest_score' );
		$this->assertSame( array( 3, 4, 5 ), wp_list_pluck( $rows, 'f' ) );
		$this->assertSame(
			0,
			sort_biggest_score(
				array(
					'gd' => 1,
					'f'  => 1,
				),
				array(
					'gd' => 1,
					'f'  => 1,
				)
			)
		);
	}

	public function test_get_default_club_and_match_title_format() {
		$this->assertFalse( get_default_club() );
		update_option( 'wpcm_default_club', '12' );
		$this->assertSame( '12', get_default_club() );

		update_option( 'wpcm_match_title_format', '%away% vs %home%' );
		$this->assertSame( '%away% vs %home%', get_match_title_format() );
	}

	// -----------------------------------------------------------------------
	// Club permalinks, rewrites, slugs
	// -----------------------------------------------------------------------

	public function test_club_permalink_uses_club_slug_option() {
		$club = self::factory()->post->create(
			array(
				'post_type' => 'wpcm_club',
				'post_name' => 'rovers',
			)
		);

		$this->assertSame( home_url( 'club/rovers' ), get_permalink( $club ) );

		update_option( 'wpclubmanager_club_slug', 'team' );
		$this->assertSame( home_url( 'team/rovers' ), get_permalink( $club ) );
	}

	public function test_club_permalink_filter_ignores_other_post_types() {
		$post = self::factory()->post->create_and_get();
		$this->assertSame( 'http://x', wpcm_club_permalinks( 'http://x', $post, false ) );
	}

	public function test_club_rewrite_rule_is_added() {
		global $wp_rewrite;
		update_option( 'wpclubmanager_club_slug', 'clubs' );
		wpcm_club_rewrites();
		$this->assertArrayHasKey( 'clubs\/(.*)', $wp_rewrite->extra_rules_top );
		$this->assertSame( 'index.php?post_type=wpcm_club&name=$matches[1]', $wp_rewrite->extra_rules_top['clubs\/(.*)'] );
	}

	public function test_club_slug_clash_with_page_gets_suffix() {
		self::factory()->post->create(
			array(
				'post_type' => 'page',
				'post_name' => 'united',
			)
		);
		$club = self::factory()->post->create(
			array(
				'post_type'  => 'wpcm_club',
				'post_title' => 'United',
			)
		);

		$this->assertSame( 'united-duplicate', get_post_field( 'post_name', $club ) );
	}

	public function test_page_slug_clash_with_club_gets_suffix() {
		self::factory()->post->create(
			array(
				'post_type'  => 'wpcm_club',
				'post_title' => 'City',
			)
		);
		$page = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'City',
			)
		);

		$this->assertSame( 'city-duplicate', get_post_field( 'post_name', $page ) );
	}

	public function test_slug_filter_ignores_other_post_types() {
		$this->assertSame( 'abc', wpcm_prevent_slug_duplicates( 'abc', 1, 'publish', 'wpcm_player', 0, 'abc' ) );
	}

	/**
	 * Re-registering post types after a slug change dropped every taxonomy
	 * link registered from the taxonomy side (positions, seasons, jobs,
	 * teams) for the rest of the request.
	 */
	public function test_flush_rewrite_rules_applies_new_slug_and_keeps_taxonomies() {
		$player_taxonomies = get_object_taxonomies( 'wpcm_player' );
		$staff_taxonomies  = get_object_taxonomies( 'wpcm_staff' );
		update_option( 'wpclubmanager_player_slug', 'squad' );

		wpcm_flush_rewrite_rules();

		$this->assertSame( 'squad', get_post_type_object( 'wpcm_player' )->rewrite['slug'] );
		$this->assertEqualsCanonicalizing( $player_taxonomies, get_object_taxonomies( 'wpcm_player' ) );
		$this->assertEqualsCanonicalizing( $staff_taxonomies, get_object_taxonomies( 'wpcm_staff' ) );

		delete_option( 'wpclubmanager_player_slug' );
		wpcm_flush_rewrite_rules();
		$this->assertSame( 'player', get_post_type_object( 'wpcm_player' )->rewrite['slug'] );
	}

	public function test_core_supported_themes_and_nonce_action() {
		$this->assertContains( 'twentytwenty', wpcm_get_core_supported_themes() );
		ob_start();
		wpcm_nonce();
		$html = ob_get_clean();
		preg_match( '/value="([^"]+)"/', $html, $m );
		$this->assertSame( 1, wp_verify_nonce( $m[1], 'wpclubmanager_save_data' ) );
	}
}

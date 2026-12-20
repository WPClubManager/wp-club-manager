<?php
/**
 * Tests for the front-end template layer: WPCM_Template_Loader, the
 * template hooks and functions, and the global layout wrapper templates.
 */

class CoreTemplateLayerTest extends WPCMTestCase {

	/**
	 * Temporary theme directory with an empty sidebar.php, so get_sidebar()
	 * does not raise "theme without sidebar.php" deprecations.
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

	public function _setUp() {
		parent::_setUp();
		update_option( 'wpcm_mode', 'club' );

		$this->theme_dir = trailingslashit( sys_get_temp_dir() ) . 'wpcm-layer-' . wp_generate_password( 8, false );
		wp_mkdir_p( $this->theme_dir );
		file_put_contents( $this->theme_dir . '/sidebar.php', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		file_put_contents( $this->theme_dir . '/sidebar-content.php', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		file_put_contents( $this->theme_dir . '/empty.php', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		$this->saved_paths             = array( $GLOBALS['wp_stylesheet_path'] ?? null, $GLOBALS['wp_template_path'] ?? null );
		$GLOBALS['wp_stylesheet_path'] = $this->theme_dir;
		$GLOBALS['wp_template_path']   = $this->theme_dir;
	}

	public function _tearDown() {
		delete_option( 'wpcm_mode' );
		update_option( 'template', 'twentytwentyfive' );

		$GLOBALS['wp_stylesheet_path'] = $this->saved_paths[0];
		$GLOBALS['wp_template_path']   = $this->saved_paths[1];
		foreach ( glob( $this->theme_dir . '/*' ) as $file ) {
			unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		rmdir( $this->theme_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		parent::_tearDown();
	}

	/**
	 * Permalink-independent URL for a single post.
	 *
	 * @param int $id Post ID.
	 * @return string
	 */
	private function single_url( $id ) {
		return add_query_arg(
			array(
				'post_type' => get_post_type( $id ),
				'p'         => $id,
			),
			home_url( '/' )
		);
	}

	private function loader() {
		return new WPCM_Template_Loader();
	}

	// -----------------------------------------------------------------------
	// WPCM_Template_Loader
	// -----------------------------------------------------------------------

	public function single_templates() {
		return array(
			'club'   => array( 'wpcm_club', 'single-club.php' ),
			'player' => array( 'wpcm_player', 'single-player.php' ),
			'staff'  => array( 'wpcm_staff', 'single-staff.php' ),
			'match'  => array( 'wpcm_match', 'single-match.php' ),
			'table'  => array( 'wpcm_table', 'single-table.php' ),
		);
	}

	/** @dataProvider single_templates */
	public function test_loader_uses_plugin_template_for_single( $post_type, $file ) {
		$id = self::factory()->post->create( array( 'post_type' => $post_type ) );
		$this->go_to( $this->single_url( $id ) );

		$template = $this->loader()->template_loader( '/theme/single.php' );

		$this->assertSame( WPCM()->plugin_path() . '/templates/' . $file, $template );
		$this->assertFileExists( $template );
	}

	/**
	 * The plugin ships no single-sponsor.php, so sponsor pages were sent to a
	 * template path that does not exist (PHP warning and a blank page) unless
	 * the theme had its own.
	 */
	public function test_loader_keeps_theme_template_for_sponsor_without_plugin_template() {
		$id = self::factory()->post->create( array( 'post_type' => 'wpcm_sponsor' ) );
		$this->go_to( $this->single_url( $id ) );

		$template = $this->loader()->template_loader( '/theme/single.php' );

		$this->assertSame( '/theme/single.php', $template );
	}

	public function test_loader_leaves_other_requests_alone() {
		$id = self::factory()->post->create();
		$this->go_to( $this->single_url( $id ) );

		$this->assertSame( '/theme/single.php', $this->loader()->template_loader( '/theme/single.php' ) );

		$this->go_to( home_url( '/' ) );
		$this->assertSame( '/theme/index.php', $this->loader()->template_loader( '/theme/index.php' ) );
	}

	public function test_loader_is_hooked_on_template_include() {
		$this->assertTrue( class_exists( 'WPCM_Template_Loader' ) );
		global $wp_filter;
		$found = false;
		foreach ( $wp_filter['template_include']->callbacks as $callbacks ) {
			foreach ( $callbacks as $cb ) {
				if ( is_array( $cb['function'] ) && $cb['function'][0] instanceof WPCM_Template_Loader ) {
					$found = true;
				}
			}
		}
		$this->assertTrue( $found );
	}

	// -----------------------------------------------------------------------
	// Body and post classes, generator tag
	// -----------------------------------------------------------------------

	public function test_body_class_on_single_player() {
		$id = self::factory()->post->create( array( 'post_type' => 'wpcm_player' ) );
		$this->go_to( $this->single_url( $id ) );

		$classes = wpcm_body_class( array( 'existing' ) );

		$this->assertContains( 'existing', $classes );
		$this->assertContains( 'wpclubmanager', $classes );
		$this->assertContains( 'player', $classes );
		$this->assertNotContains( 'match', $classes );
	}

	public function test_body_class_on_normal_page() {
		$id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->go_to( $this->single_url( $id ) );

		$this->assertSame( array( 'x' ), wpcm_body_class( array( 'x' ) ) );
	}

	/** @dataProvider post_class_cases */
	public function test_post_class_on_singles( $post_type, $class ) {
		$id = self::factory()->post->create( array( 'post_type' => $post_type ) );
		$this->go_to( $this->single_url( $id ) );

		$this->assertContains( $class, wpcm_post_class( array() ) );
	}

	public function post_class_cases() {
		return array(
			array( 'wpcm_club', 'wpcm-single-club' ),
			array( 'wpcm_player', 'wpcm-single-player' ),
			array( 'wpcm_staff', 'wpcm-single-staff' ),
			array( 'wpcm_match', 'wpcm-single-match' ),
			array( 'wpcm_sponsor', 'wpcm-single-sponsors' ),
		);
	}

	public function test_generator_tag() {
		ob_start();
		wpcm_generator_tag();
		$this->assertStringContainsString( '<meta name="generator" content="WP Club Manager ' . WPCM_VERSION . '" />', ob_get_clean() );
	}

	public function test_template_hooks_are_registered() {
		$this->assertSame( 10, has_action( 'wpclubmanager_before_main_content', 'wpclubmanager_output_content_wrapper' ) );
		$this->assertSame( 10, has_action( 'wpclubmanager_after_main_content', 'wpclubmanager_output_content_wrapper_end' ) );
		$this->assertSame( 5, has_action( 'wpclubmanager_single_player_info', 'wpclubmanager_template_single_player_title' ) );
		$this->assertSame( 5, has_action( 'wpclubmanager_after_single_player', 'wpclubmanager_template_single_player_dropdown' ) );
		$this->assertSame( 30, has_action( 'wpclubmanager_single_match_fixture', 'wpclubmanager_template_single_match_box_scores' ) );
		$this->assertSame( 10, has_action( 'wpclubmanager_single_match_report', 'wpclubmanager_template_single_match_video' ) );
		$this->assertNotFalse( has_filter( 'body_class', 'wpcm_body_class' ) );
		$this->assertNotFalse( has_action( 'wp_head', 'wpcm_generator_tag' ) );
	}

	// -----------------------------------------------------------------------
	// Layout wrappers
	// -----------------------------------------------------------------------

	public function wrapper_themes() {
		return array(
			array( 'twentyeleven' ),
			array( 'twentytwelve' ),
			array( 'twentythirteen' ),
			array( 'twentyfourteen' ),
			array( 'twentyfifteen' ),
			array( 'twentysixteen' ),
			array( 'twentyseventeen' ),
			array( 'twentynineteen' ),
			array( 'twentytwenty' ),
			array( 'some-other-theme' ),
		);
	}

	/**
	 * The wrapper end must close exactly what the wrapper start opened, in
	 * reverse order. twentynineteen printed "</main" (no ">") and both it
	 * and twentytwenty closed </section> before </main>.
	 *
	 * @dataProvider wrapper_themes
	 */
	public function test_content_wrappers_are_balanced( $theme ) {
		update_option( 'template', $theme );

		ob_start();
		wpclubmanager_output_content_wrapper();
		echo 'CONTENT';
		wpclubmanager_output_content_wrapper_end();
		$html = ob_get_clean();

		$this->assertStringNotContainsString( '</main<', $html . '<' );

		preg_match_all( '#<(/?)(div|main|section)\b[^>]*>#', $html, $m, PREG_SET_ORDER );
		$stack = array();
		foreach ( $m as $tag ) {
			if ( '' === $tag[1] ) {
				$stack[] = $tag[2];
			} else {
				$this->assertNotEmpty( $stack, "Unexpected </{$tag[2]}> for {$theme}" );
				$this->assertSame( array_pop( $stack ), $tag[2], "Misnested </{$tag[2]}> for {$theme}" );
			}
		}
		$this->assertSame( array(), $stack, "Unclosed tags for {$theme}" );
	}

	public function test_sidebar_template_calls_get_sidebar() {
		$called = 0;
		add_action(
			'get_sidebar',
			function () use ( &$called ) {
				++$called;
			}
		);
		ob_start();
		wpclubmanager_get_sidebar();
		ob_end_clean();
		$this->assertSame( 1, $called );
	}

	// -----------------------------------------------------------------------
	// wpclubmanager_content()
	// -----------------------------------------------------------------------

	public function test_content_renders_single_match_part() {
		$match = self::factory()->post->create( array( 'post_type' => 'wpcm_match' ) );
		$this->go_to( $this->single_url( $match ) );
		$parts = array();
		add_filter(
			'wpclubmanager_get_template_part',
			function ( $template, $slug, $name ) use ( &$parts ) {
				$parts[] = $slug . '-' . $name;
				return '';
			},
			10,
			3
		);

		ob_start();
		wpclubmanager_content();
		ob_end_clean();

		$this->assertSame( array( 'content-single-match' ), $parts );
	}

	public function test_content_falls_back_to_the_content_for_other_posts() {
		$id = self::factory()->post->create( array( 'post_content' => 'Plain body text' ) );
		$this->go_to( $this->single_url( $id ) );

		ob_start();
		wpclubmanager_content();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'Plain body text', $html );
	}

	// -----------------------------------------------------------------------
	// Single player / staff switcher dropdowns
	// -----------------------------------------------------------------------

	private function make_person( $post_type, $title, $number = null, $teams = array(), $seasons = array() ) {
		$id = self::factory()->post->create(
			array(
				'post_type'  => $post_type,
				'post_title' => $title,
			)
		);
		if ( null !== $number ) {
			update_post_meta( $id, 'wpcm_number', $number );
		}
		if ( $teams ) {
			wp_set_object_terms( $id, $teams, 'wpcm_team' );
		}
		if ( $seasons ) {
			wp_set_object_terms( $id, $seasons, 'wpcm_season' );
		}
		return $id;
	}

	private function render_dropdown( $function, $post_id ) {
		$this->go_to( $this->single_url( $post_id ) );
		$GLOBALS['post'] = get_post( $post_id );
		setup_postdata( $GLOBALS['post'] );
		ob_start();
		call_user_func( $function );
		return ob_get_clean();
	}

	public function test_player_dropdown_lists_team_mates_in_current_season() {
		$team   = self::factory()->term->create( array( 'taxonomy' => 'wpcm_team' ) );
		$other  = self::factory()->term->create( array( 'taxonomy' => 'wpcm_team' ) );
		$season = self::factory()->term->create( array( 'taxonomy' => 'wpcm_season' ) );
		update_term_meta( $season, 'tax_position', 1 );

		$me    = $this->make_person( 'wpcm_player', 'Me Player', '9', array( $team ), array( $season ) );
		$mate  = $this->make_person( 'wpcm_player', 'Mate Player', '4', array( $team ), array( $season ) );
		$stray = $this->make_person( 'wpcm_player', 'Stray Player', '1', array( $other ), array( $season ) );

		$html = $this->render_dropdown( 'wpclubmanager_template_single_player_dropdown', $me );

		$this->assertStringContainsString( 'name="switch-player-profile"', $html );
		$this->assertStringContainsString( '4. Mate Player', $html );
		$this->assertStringContainsString( '9. Me Player', $html );
		$this->assertStringNotContainsString( 'Stray Player', $html );
		$this->assertStringContainsString( '<option selected value="' . get_permalink( $me ) . '">', $html );
		$this->assertLessThan( strpos( $html, 'Me Player' ), strpos( $html, 'Mate Player' ), 'Ordered by shirt number' );
	}

	/**
	 * Without any seasons get_current_season() returns a null id, which was
	 * still added as a tax query and matched nothing: an empty switcher.
	 */
	public function test_player_dropdown_without_seasons_still_lists_team_mates() {
		$team = self::factory()->term->create( array( 'taxonomy' => 'wpcm_team' ) );
		$me   = $this->make_person( 'wpcm_player', 'Me Player', '9', array( $team ) );
		$this->make_person( 'wpcm_player', 'Mate Player', '4', array( $team ) );

		$html = $this->render_dropdown( 'wpclubmanager_template_single_player_dropdown', $me );

		$this->assertStringContainsString( 'Mate Player', $html );
	}

	/**
	 * A player without a squad number read $custom['wpcm_number'][0] on a
	 * missing key: two PHP warnings on the profile.
	 */
	public function test_player_dropdown_for_player_without_number_has_no_warning() {
		$team = self::factory()->term->create( array( 'taxonomy' => 'wpcm_team' ) );
		$me   = $this->make_person( 'wpcm_player', 'No Number', null, array( $team ) );
		$this->make_person( 'wpcm_player', 'Mate Player', '4', array( $team ) );

		$html = $this->render_dropdown( 'wpclubmanager_template_single_player_dropdown', $me );

		$this->assertStringContainsString( 'Mate Player', $html );
	}

	public function test_player_dropdown_in_league_mode_has_no_warning() {
		update_option( 'wpcm_mode', 'league' );
		$me = $this->make_person( 'wpcm_player', 'League Player', '7' );

		$html = $this->render_dropdown( 'wpclubmanager_template_single_player_dropdown', $me );

		$this->assertStringContainsString( 'switch-player-profile', $html );
	}

	/**
	 * The staff switcher queried wpcm_player and ordered by shirt number, so
	 * it listed players (not staff) and skipped anyone without a number.
	 */
	public function test_staff_dropdown_lists_staff_not_players() {
		$team  = self::factory()->term->create( array( 'taxonomy' => 'wpcm_team' ) );
		$coach = $this->make_person( 'wpcm_staff', 'Coach Carter', null, array( $team ) );
		$this->make_person( 'wpcm_staff', 'Assistant Smith', null, array( $team ) );
		$this->make_person( 'wpcm_player', 'Player Jones', '10', array( $team ) );

		$html = $this->render_dropdown( 'wpclubmanager_template_single_staff_dropdown', $coach );

		$this->assertStringContainsString( 'Coach Carter', $html );
		$this->assertStringContainsString( 'Assistant Smith', $html );
		$this->assertStringNotContainsString( 'Player Jones', $html );
		$this->assertLessThan( strpos( $html, 'Coach Carter' ), strpos( $html, 'Assistant Smith' ), 'Ordered by name' );
	}

	// -----------------------------------------------------------------------
	// Template part wrappers
	// -----------------------------------------------------------------------

	public function template_part_functions() {
		return array(
			array( 'wpclubmanager_template_single_player_images', 'single-player/player-image.php' ),
			array( 'wpclubmanager_template_single_player_title', 'single-player/title.php' ),
			array( 'wpclubmanager_template_single_player_meta', 'single-player/meta.php' ),
			array( 'wpclubmanager_template_single_player_stats', 'single-player/stats.php' ),
			array( 'wpclubmanager_template_single_player_bio', 'single-player/bio.php' ),
			array( 'wpclubmanager_template_single_match_home_club_badge', 'single-match/home-badge.php' ),
			array( 'wpclubmanager_template_single_match_date', 'single-match/date.php' ),
			array( 'wpclubmanager_template_single_match_comp', 'single-match/comp.php' ),
			array( 'wpclubmanager_template_single_match_away_club_badge', 'single-match/away-badge.php' ),
			array( 'wpclubmanager_template_single_match_venue', 'single-match/venue.php' ),
			array( 'wpclubmanager_template_single_match_home_club', 'single-match/home-club.php' ),
			array( 'wpclubmanager_template_single_match_score', 'single-match/score.php' ),
			array( 'wpclubmanager_template_single_match_away_club', 'single-match/away-club.php' ),
			array( 'wpclubmanager_template_single_match_box_scores', 'single-match/box-scores.php' ),
			array( 'wpclubmanager_template_single_match_referee', 'single-match/referee.php' ),
			array( 'wpclubmanager_template_single_match_attendance', 'single-match/attendance.php' ),
			array( 'wpclubmanager_template_single_match_team', 'single-match/team.php' ),
			array( 'wpclubmanager_template_single_match_lineup', 'single-match/lineup.php' ),
			array( 'wpclubmanager_template_single_match_venue_info', 'single-match/venue-info.php' ),
			array( 'wpclubmanager_template_single_match_report', 'single-match/report.php' ),
			array( 'wpclubmanager_template_single_match_video', 'single-match/video.php' ),
			array( 'wpclubmanager_output_content_wrapper', 'layout/wrapper-start.php' ),
			array( 'wpclubmanager_output_content_wrapper_end', 'layout/wrapper-end.php' ),
			array( 'wpclubmanager_get_sidebar', 'layout/sidebar.php' ),
		);
	}

	/** @dataProvider template_part_functions */
	public function test_template_function_loads_expected_template( $function, $template ) {
		$this->assertFileExists( WPCM()->plugin_path() . '/templates/' . $template );
		$seen = array();
		add_filter(
			'wpclubmanager_get_template',
			function ( $located, $name ) use ( &$seen ) {
				$seen[] = $name;
				return $this->theme_dir . '/empty.php';
			},
			10,
			2
		);

		ob_start();
		call_user_func( $function );
		ob_end_clean();

		$this->assertSame( array( $template ), $seen );
	}

	public function test_match_status_only_for_soccer() {
		$seen = array();
		add_filter(
			'wpclubmanager_get_template',
			function ( $located, $name ) use ( &$seen ) {
				$seen[] = $name;
				return $this->theme_dir . '/empty.php';
			},
			10,
			2
		);

		update_option( 'wpcm_sport', 'rugby' );
		ob_start();
		wpclubmanager_template_single_match_status();
		update_option( 'wpcm_sport', 'soccer' );
		wpclubmanager_template_single_match_status();
		ob_end_clean();

		$this->assertSame( array( 'single-match/status.php' ), $seen );
	}
}

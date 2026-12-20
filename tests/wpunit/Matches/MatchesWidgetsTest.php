<?php
/**
 * Tests for the fixtures and results widgets.
 */

require_once __DIR__ . '/MatchesTestCase.php';

class MatchesWidgetsTest extends MatchesTestCase {

	/** @var int */
	private $home;

	/** @var int */
	private $away;

	public function _setUp() {
		parent::_setUp();

		$this->home = $this->create_club( 'Home Town', array( '_wpcm_club_abbr' => 'HTN' ) );
		$this->away = $this->create_club( 'Away Rovers' );
		update_option( 'wpcm_default_club', (string) $this->home );
	}

	/**
	 * Render a widget.
	 *
	 * @param WP_Widget $widget   Widget.
	 * @param array     $instance Settings.
	 * @param string    $id       Widget ID.
	 *
	 * @return string
	 */
	private function render( $widget, $instance, $id = 'test-1' ) {
		wp_cache_flush();

		return $this->capture( array( $widget, 'widget' ), array(
			array(
				'widget_id'     => $id,
				'before_widget' => '<section>',
				'after_widget'  => '</section>',
				'before_title'  => '<h2>',
				'after_title'   => '</h2>',
			),
			$instance,
		) );
	}

	/**
	 * Default instance from the widget settings.
	 *
	 * @param WPCM_Widget $widget Widget.
	 * @param array       $over   Overrides.
	 *
	 * @return array
	 */
	private function instance( $widget, $over = array() ) {
		$instance = array();
		foreach ( $widget->settings as $key => $setting ) {
			$instance[ $key ] = $setting['std'];
		}

		return array_merge( $instance, $over );
	}

	/**
	 * A future fixture.
	 *
	 * @param int   $home Home club.
	 * @param int   $away Away club.
	 * @param array $args Extra args.
	 *
	 * @return int
	 */
	private function fixture( $home, $away, $args = array() ) {
		return $this->create_match( $home, $away, array_merge( array(
			'post_date'   => wp_date( 'Y-m-d H:i:s', strtotime( '+5 days' ) ),
			'post_status' => 'future',
		), $args ) );
	}

	// -----------------------------------------------------------------------
	// Fixtures widget
	// -----------------------------------------------------------------------

	public function test_fixtures_widget_lists_upcoming_matches() {
		$widget = new WPCM_Fixtures_Widget();
		$comp   = $this->create_term( 'League', 'wpcm_comp' );
		$this->fixture( $this->home, $this->away, array(
			'terms' => array( 'wpcm_comp' => array( $comp ) ),
			'meta'  => array( 'wpcm_comp_status' => 'Round 9' ),
		) );

		$html = $this->render( $widget, $this->instance( $widget, array( 'show_countdown' => '1' ) ) );

		$this->assertStringContainsString( '<h2>Fixtures</h2>', $html );
		$this->assertStringContainsString( 'Home Town', $html );
		$this->assertStringContainsString( 'Away Rovers', $html );
		$this->assertStringContainsString( 'League&nbsp;Round 9', $html );
		$this->assertStringContainsString( 'data-countdown=', $html );
	}

	public function test_fixtures_widget_empty_state() {
		$widget = new WPCM_Fixtures_Widget();

		$this->assertStringContainsString( 'No more matches scheduled.', $this->render( $widget, $this->instance( $widget ) ) );
	}

	public function test_fixtures_widget_limit_and_order() {
		$widget = new WPCM_Fixtures_Widget();
		$this->fixture( $this->home, $this->away, array( 'post_date' => wp_date( 'Y-m-d H:i:s', strtotime( '+9 days' ) ) ) );
		$soon = $this->fixture( $this->away, $this->home, array( 'post_date' => wp_date( 'Y-m-d H:i:s', strtotime( '+2 days' ) ) ) );

		$html = $this->render( $widget, $this->instance( $widget, array( 'limit' => 1 ) ) );

		$this->assertSame( 1, substr_count( $html, '<li class="fixture">' ) );
		$this->assertStringContainsString( 'p=' . $soon . '"', $html );
	}

	public function test_fixtures_widget_home_and_away_filter() {
		$widget    = new WPCM_Fixtures_Widget();
		$home_game = $this->fixture( $this->home, $this->away );
		$away_game = $this->fixture( $this->away, $this->home );

		$html = $this->render( $widget, $this->instance( $widget, array( 'venue' => 'away' ) ) );

		$this->assertStringContainsString( 'p=' . $away_game . '"', $html );
		$this->assertStringNotContainsString( 'p=' . $home_game . '"', $html );
	}

	public function test_fixtures_widget_taxonomy_filters() {
		$widget = new WPCM_Fixtures_Widget();
		$comp   = $this->create_term( 'Cup', 'wpcm_comp' );
		$cup    = $this->fixture( $this->home, $this->away, array( 'terms' => array( 'wpcm_comp' => array( $comp ) ) ) );
		$other  = $this->fixture( $this->home, $this->away );

		$html = $this->render( $widget, $this->instance( $widget, array( 'comp' => (string) $comp ) ) );

		$this->assertStringContainsString( 'p=' . $cup . '"', $html );
		$this->assertStringNotContainsString( 'p=' . $other . '"', $html );
	}

	public function test_fixtures_widget_works_in_league_mode_without_default_club() {
		update_option( 'wpcm_mode', 'league' );
		update_option( 'wpcm_default_club', '' );
		$widget = new WPCM_Fixtures_Widget();
		$this->fixture( $this->home, $this->away );

		$html = $this->render( $widget, $this->instance( $widget ) );

		$this->assertStringContainsString( 'Away Rovers', $html );
	}

	public function test_fixtures_widget_link_and_abbreviations() {
		$widget = new WPCM_Fixtures_Widget();
		$page   = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->fixture( $this->home, $this->away );

		$html = $this->render( $widget, $this->instance( $widget, array(
			'show_abbr' => '1',
			'linkpage'  => (string) $page,
			'linktext'  => 'All fixtures',
		) ) );

		$this->assertStringContainsString( 'HTN', $html );
		$this->assertMatchesRegularExpression( '/<a[^>]*class="wpcm-view-link"[^>]*>All fixtures<\/a>/', $html );
		$this->assertStringContainsString( 'href="' . get_page_link( $page ) . '"', $html );
	}

	public function test_fixtures_widget_with_empty_instance_does_not_error() {
		$widget = new WPCM_Fixtures_Widget();
		$this->fixture( $this->home, $this->away );

		$html = $this->render( $widget, array() );

		$this->assertStringContainsString( 'Away Rovers', $html );
	}

	public function test_fixtures_widget_output_is_cached_until_a_post_is_saved() {
		$widget = new WPCM_Fixtures_Widget();
		$match  = $this->fixture( $this->home, $this->away );
		$args   = array(
			'widget_id'     => 'cache-1',
			'before_widget' => '',
			'after_widget'  => '',
			'before_title'  => '',
			'after_title'   => '',
		);
		$inst   = $this->instance( $widget );

		$changed = $this->create_club( 'Changed FC' );

		$this->capture( array( $widget, 'widget' ), array( $args, $inst ) );
		update_post_meta( $match, 'wpcm_away_club', $changed );
		$cached = $this->capture( array( $widget, 'widget' ), array( $args, $inst ) );
		$this->assertStringContainsString( 'Away Rovers', $cached );
		$this->assertStringNotContainsString( 'Changed FC', $cached );

		wp_update_post( array( 'ID' => $match ) );
		$this->assertStringContainsString( 'Changed FC', $this->capture( array( $widget, 'widget' ), array( $args, $inst ) ) );
	}

	// -----------------------------------------------------------------------
	// Results widget
	// -----------------------------------------------------------------------

	public function test_results_widget_lists_played_matches_newest_first() {
		$widget = new WPCM_Results_Widget();
		$older  = $this->create_result( $this->home, $this->away, 1, 0, array( 'post_date' => '2024-03-02 15:00:00' ) );
		$newer  = $this->create_result( $this->away, $this->home, 2, 2, array( 'post_date' => '2024-03-09 15:00:00' ) );
		$this->create_match( $this->home, $this->away, array( 'post_date' => '2024-03-10 15:00:00' ) );

		$html = $this->render( $widget, $this->instance( $widget, array(
			'comp'     => '-1',
			'season'   => '-1',
			'team'     => '-1',
			'linkpage' => '-1',
		) ) );

		$this->assertSame( 2, substr_count( $html, '<li class="fixture">' ) );
		$this->assertLessThan(
			strpos( $html, esc_url( get_permalink( $older ) ) ),
			strpos( $html, esc_url( get_permalink( $newer ) ) )
		);
		$this->assertStringContainsString( '<div class="score">1</div>', $html );
	}

	public function test_results_widget_respects_home_and_away_filter() {
		$widget    = new WPCM_Results_Widget();
		$home_game = $this->create_result( $this->home, $this->away, 1, 0 );
		$away_game = $this->create_result( $this->away, $this->home, 1, 0, array( 'post_date' => '2024-03-03 15:00:00' ) );

		$html = $this->render( $widget, $this->instance( $widget, array( 'venue' => 'home' ) ) );

		$this->assertStringContainsString( esc_url( get_permalink( $home_game ) ), $html );
		$this->assertStringNotContainsString( esc_url( get_permalink( $away_game ) ), $html );
	}

	public function test_results_widget_in_club_mode_only_shows_default_club() {
		$widget = new WPCM_Results_Widget();
		$other  = $this->create_result( $this->create_club( 'Other' ), $this->away, 1, 0 );

		$html = $this->render( $widget, $this->instance( $widget ) );

		$this->assertStringNotContainsString( esc_url( get_permalink( $other ) ), $html );
	}

	public function test_results_widget_default_settings_show_results_without_a_bogus_link() {
		$widget = new WPCM_Results_Widget();
		$this->create_result( $this->home, $this->away, 1, 0 );

		// The std values are 'All' (terms) and 'None' (link page).
		$html = $this->render( $widget, $this->instance( $widget ) );

		$this->assertStringContainsString( 'Away Rovers', $html );
		$this->assertStringNotContainsString( 'wpcm-view-link', $html );
	}

	public function test_results_widget_hidden_scores_and_options() {
		$widget = new WPCM_Results_Widget();
		$this->create_result( $this->home, $this->away, 3, 1 );

		$html = $this->render( $widget, $this->instance( $widget, array(
			'show_score' => '',
			'show_date'  => '',
			'show_time'  => '',
			'show_comp'  => '',
		) ) );

		$this->assertStringContainsString( '<div class="score"></div>', $html );
		$this->assertStringNotContainsString( 'class="competition"', $html );
	}

	public function test_results_widget_with_empty_instance_does_not_error() {
		$widget = new WPCM_Results_Widget();
		$this->create_result( $this->home, $this->away, 1, 0 );

		$this->assertStringContainsString( 'Away Rovers', $this->render( $widget, array() ) );
	}

	// -----------------------------------------------------------------------
	// Form / update (shared WPCM_Widget behaviour, per widget settings)
	// -----------------------------------------------------------------------

	public function test_widget_forms_render_every_setting() {
		// wp_dropdown_pages() prints nothing without pages.
		self::factory()->post->create( array( 'post_type' => 'page' ) );
		foreach ( array( new WPCM_Fixtures_Widget(), new WPCM_Results_Widget() ) as $widget ) {
			$widget->_set( 2 );
			$html = $this->capture( array( $widget, 'form' ), array( array() ) );
			foreach ( $widget->settings as $key => $setting ) {
				if ( 'section_heading' === $setting['type'] ) {
					continue;
				}
				$this->assertStringContainsString( $widget->get_field_name( $key ), $html, get_class( $widget ) . ' ' . $key );
			}
		}
	}

	public function test_widget_update_sanitises_settings() {
		$widget = new WPCM_Fixtures_Widget();

		$instance = $widget->update( array(
			'title'     => '<b>Next</b> up',
			'limit'     => '0',
			'venue'     => 'home',
			'show_abbr' => '1',
		), array() );

		$this->assertSame( 'Next up', $instance['title'] );
		$this->assertSame( 1, $instance['limit'], 'Limit is clamped to its minimum.' );
		$this->assertSame( 'home', $instance['venue'] );
		$this->assertSame( '1', $instance['show_abbr'] );
		$this->assertSame( '', $instance['show_date'], 'Unticked checkboxes are saved empty.' );
	}
}

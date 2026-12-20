<?php
/**
 * Legacy [wpcm_standings] shortcode: WPCM_Shortcode_Standings and
 * templates/shortcodes/standings.php.
 */

require_once __DIR__ . '/StandingsTestCase.php';

class StandingsLegacyShortcodeTest extends StandingsTestCase {

	/** @var array Fixtures shared by every test in the class. */
	private static $fixture = array();

	/** @var int[] */
	private $clubs = array();

	/**
	 * Nine clubs in the competition. Results are stored as manual club stats
	 * (8 games each; Club One won 8, Club Eight won 1, Club Nine none) to keep
	 * the fixture fast; the auto stats path is covered by its own tests.
	 */
	private static function build_fixture() {
		$comp   = static::fixture_term( 'Legacy League', 'wpcm_comp' );
		$season = static::fixture_term( 'Legacy Season', 'wpcm_season' );
		$clubs  = array();
		$names  = array( 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine' );
		foreach ( $names as $index => $name ) {
			$clubs[ $name ] = static::fixture_club( 'Club ' . $name, $comp, $season );
			$wins           = 8 - $index;
			update_post_meta( $clubs[ $name ], 'wpcm_stats', array(
				$comp => array(
					$season => array(
						'p'   => 8,
						'w'   => $wins,
						'l'   => 8 - $wins,
						'f'   => $wins,
						'a'   => 8 - $wins,
						'gd'  => $wins - ( 8 - $wins ),
						'pts' => 3 * $wins,
					),
				),
			) );
		}
		self::$fixture = compact( 'comp', 'season', 'clubs' );
	}

	public function _setUp() {
		parent::_setUp();
		self::build_fixture();
		$this->comp_id   = self::$fixture['comp'];
		$this->season_id = self::$fixture['season'];
		$this->clubs     = self::$fixture['clubs'];
	}

	/**
	 * @param array $atts Extra attributes.
	 * @return string
	 */
	private function render( $atts = array() ) {
		return $this->render_standings( array_merge( array(
			'comp'   => (string) $this->comp_id,
			'season' => (string) $this->season_id,
		), $atts ) );
	}

	public function test_default_limit_is_seven_from_the_top() {
		$rows = $this->parse_rows( $this->render() );

		$this->assertCount( 7, $rows );
		$this->assertSame( 'Club One', $rows[0]['name'] );
		$this->assertSame( '24', $rows[0]['cells']['pts'] );
	}

	public function test_limit_minus_one_shows_all_clubs() {
		$this->assertCount( 9, $this->parse_rows( $this->render( array( 'limit' => '-1' ) ) ) );
	}

	public function test_limit_zero_shows_all_clubs() {
		$this->assertCount( 9, $this->parse_rows( $this->render( array( 'limit' => '0' ) ) ) );
	}

	public function test_centres_on_default_club() {
		update_option( 'wpcm_default_club', (string) $this->clubs['Six'] );

		$rows = $this->parse_rows( $this->render( array( 'limit' => '3' ) ) );

		$this->assertSame( array( 'Club Five', 'Club Six', 'Club Seven' ), wp_list_pluck( $rows, 'name' ) );
		$this->assertStringContainsString( 'highlighted', $rows[1]['class'] );
	}

	public function test_competition_and_season_filter_clubs() {
		$other = wp_insert_post( array(
			'post_type'   => 'wpcm_club',
			'post_title'  => 'Club Elsewhere',
			'post_status' => 'publish',
		) );

		$this->assertNotContains( 'Club Elsewhere', $this->row_names( $this->render( array( 'limit' => '-1' ) ) ) );
		unset( $other );
	}

	public function test_excludes() {
		$html = $this->render( array(
			'limit'    => '-1',
			'excludes' => $this->clubs['One'] . ',' . $this->clubs['Two'],
		) );

		$this->assertSame( 'Club Three', $this->parse_rows( $html )[0]['name'] );
		$this->assertCount( 7, $this->parse_rows( $html ) );
	}

	public function test_stats_attribute_and_labels() {
		$html = $this->render( array( 'stats' => 'w,pts' ) );

		$this->assertSame( array( 'w' => 'W', 'pts' => 'Pts' ), $this->parse_headers( $html ) );
	}

	/**
	 * The default stats list includes 'd', which hockey, baseball and
	 * volleyball do not have.
	 */
	public function test_default_stats_for_sport_without_draws_has_no_warnings() {
		$this->set_sport( 'hockey' );

		$headers = $this->parse_headers( $this->render() );

		$this->assertArrayNotHasKey( 'd', $headers );
		$this->assertArrayHasKey( 'pts', $headers );
	}

	public function test_stats_attribute_with_spaces() {
		$html = $this->render( array( 'stats' => 'w, pts' ) );

		$this->assertSame( array( 'w' => 'W', 'pts' => 'Pts' ), $this->parse_headers( $html ) );
	}

	public function test_ascending_order() {
		$rows = $this->parse_rows( $this->render( array(
			'limit' => '-1',
			'order' => 'ASC',
		) ) );

		$this->assertSame( 'Club Nine', $rows[0]['name'] );
	}

	public function test_orderby_pct_and_other_columns() {
		$this->set_sport( 'basketball' );

		$pct = $this->parse_rows( $this->render( array(
			'limit'   => '-1',
			'orderby' => 'pct',
			'stats'   => 'pct',
		) ) );
		$this->assertSame( 'Club One', $pct[0]['name'] );
		$this->assertSame( 'Club Nine', $pct[8]['name'] );

		$against = $this->parse_rows( $this->render( array(
			'limit'   => '-1',
			'orderby' => 'a',
			'stats'   => 'a',
		) ) );
		$this->assertSame( 'Club Nine', $against[0]['name'] );
	}

	public function test_unknown_orderby_column_does_not_warn() {
		$rows = $this->parse_rows( $this->render( array(
			'limit'   => '-1',
			'orderby' => 'points',
		) ) );

		$this->assertCount( 9, $rows );
	}

	public function test_match_results_are_added_to_manual_club_stats() {
		$this->make_match( $this->clubs['Nine'], $this->clubs['One'], '5', '0' );

		$rows = $this->parse_rows( $this->render( array( 'limit' => '-1' ) ) );
		$nine = $rows[ array_search( 'Club Nine', wp_list_pluck( $rows, 'name' ), true ) ];

		$this->assertSame( '3', $nine['cells']['pts'] );
		$this->assertSame( '9', $nine['cells']['p'] );
	}

	public function test_title_link_and_thumb_options() {
		$page = wp_insert_post( array(
			'post_type'   => 'page',
			'post_title'  => 'All',
			'post_status' => 'publish',
		) );

		$html = $this->render( array(
			'title'    => 'Standings Title',
			'linkclub' => '1',
			'linkpage' => (string) $page,
			'linktext' => 'Everything',
			'thumb'    => '0',
		) );

		$this->assertStringContainsString( '<h3>Standings Title</h3>', $html );
		$this->assertStringContainsString( 'href="' . get_permalink( $this->clubs['One'] ) . '"', $html );
		$this->assertStringContainsString( 'Everything', $html );
		$this->assertStringNotContainsString( 'crest', $html );
	}

	public function test_no_clubs_renders_nothing() {
		$empty = $this->make_term( 'Empty Comp', 'wpcm_comp' );

		$this->assertSame( '', $this->render( array( 'comp' => (string) $empty ) ) );
	}
}

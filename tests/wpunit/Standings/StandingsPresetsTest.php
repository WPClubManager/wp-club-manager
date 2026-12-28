<?php
/**
 * Sport presets (wpcm_get_sport_presets) and WPCM_Sports: every sport's
 * stats, standings columns and positions must be internally consistent,
 * because standings code reads p/w/l/f/a/pts unconditionally.
 */

require_once __DIR__ . '/StandingsTestCase.php';

class StandingsPresetsTest extends StandingsTestCase {

	/**
	 * @return array
	 */
	public function sport_provider() {
		$sports = array( 'baseball', 'basketball', 'cricket', 'floorball', 'football', 'footy', 'gaelic', 'handball', 'hockey_field', 'hockey', 'lacrosse', 'netball', 'rugby_league', 'rugby', 'soccer', 'volleyball' );
		$data   = array();
		foreach ( $sports as $sport ) {
			$data[ $sport ] = array( $sport );
		}
		return $data;
	}

	public function test_all_known_sports_are_present() {
		$this->assertSame(
			array_keys( $this->sport_provider() ),
			array_keys( wpcm_get_sport_presets() )
		);
	}

	/**
	 * @dataProvider sport_provider
	 */
	public function test_preset_structure( $sport ) {
		$preset = wpcm_get_sport_presets()[ $sport ];

		$this->assertNotEmpty( $preset['name'] );
		$this->assertTrue( $preset['has_teams'] );
		$this->assertNotEmpty( $preset['stats_labels'] );
		$this->assertNotEmpty( $preset['standings_columns'] );

		foreach ( array( 'stats_labels', 'standings_columns' ) as $group ) {
			foreach ( $preset[ $group ] as $key => $column ) {
				$this->assertMatchesRegularExpression( '/^[a-z0-9_]+$/', (string) $key, "$sport $group key" );
				$this->assertNotEmpty( $column['name'], "$sport $group $key name" );
				$this->assertNotEmpty( $column['label'], "$sport $group $key label" );
			}
		}
	}

	/**
	 * @dataProvider sport_provider
	 */
	public function test_standings_have_columns_the_calculation_writes( $sport ) {
		$columns = wpcm_get_sport_presets()[ $sport ]['standings_columns'];

		foreach ( array( 'p', 'w', 'l', 'f', 'a', 'pts' ) as $required ) {
			$this->assertArrayHasKey( $required, $columns, "$sport is missing $required" );
		}
		// OT columns come as a pair.
		$this->assertSame( isset( $columns['otw'] ), isset( $columns['otl'] ), "$sport otw/otl" );
	}

	/**
	 * @dataProvider sport_provider
	 */
	public function test_standings_labels_are_unique( $sport ) {
		$labels = wp_list_pluck( wpcm_get_sport_presets()[ $sport ]['standings_columns'], 'label' );

		$this->assertSame( count( $labels ), count( array_unique( $labels ) ), "$sport has duplicate standings labels" );
	}

	/**
	 * Player stat labels are column headers. Known duplicates are listed so a
	 * new one fails; the American football ones are proposed for renaming.
	 *
	 * @dataProvider sport_provider
	 */
	public function test_player_stat_labels_are_unique_within_a_section( $sport ) {
		$known = array(
			'football' => array( 'YDS', 'INT', 'REC' ),
		);
		$by_section = array();
		foreach ( wpcm_get_sport_presets()[ $sport ]['stats_labels'] as $key => $stat ) {
			$section                  = isset( $stat['section'] ) ? $stat['section'] : 'all';
			$by_section[ $section ][] = $stat['label'];
		}
		foreach ( $by_section as $labels ) {
			$dupes = array_values( array_unique( array_diff_assoc( $labels, array_unique( $labels ) ) ) );
			sort( $dupes );
			$expected = isset( $known[ $sport ] ) ? $known[ $sport ] : array();
			sort( $expected );
			$this->assertSame( $expected, $dupes, "$sport duplicate player stat labels" );
		}
	}

	/**
	 * @dataProvider sport_provider
	 */
	public function test_positions_have_name_and_slug( $sport ) {
		$positions = wpcm_get_sport_presets()[ $sport ]['terms']['wpcm_position'];

		foreach ( $positions as $position ) {
			$this->assertNotEmpty( $position['name'], "$sport has a position without a name" );
			$this->assertSame( sanitize_title( $position['slug'] ), $position['slug'], "$sport position slug" );
		}
	}

	/**
	 * @dataProvider sport_provider
	 */
	public function test_every_column_renders_and_empty_row_matches( $sport ) {
		$this->set_sport( $sport );

		$this->assertSame( array_keys( wpcm_get_sport_presets()[ $sport ]['standings_columns'] ), array_keys( get_wpcm_club_stats_empty_row() ) );
		$this->assertSame(
			array_merge( array( 'appearances' ), array_keys( wpcm_get_sport_presets()[ $sport ]['stats_labels'] ) ),
			array_keys( get_wpcm_player_stats_empty_row() )
		);

		$home  = $this->make_club( 'Preset Home' );
		$away  = $this->make_club( 'Preset Away' );
		$this->make_match( $home, $away, '3', '1', array(
			'runs'   => array( 'home' => '3', 'away' => '1' ),
			'extras' => array( 'home' => '0', 'away' => '0' ),
		) );
		$table = $this->make_table( array( $home, $away ) );

		$html = $this->render_league_table( array( 'id' => $table ) );
		$rows = $this->parse_rows( $html );

		$this->assertSame( array_keys( get_wpcm_club_stats_empty_row() ), array_keys( $this->parse_headers( $html ) ) );
		$this->assertSame( 'Preset Home', $rows[0]['name'] );
		$this->assertSame( '1', $rows[0]['cells']['p'] );
		$this->assertSame( '3', $rows[0]['cells']['f'] );
	}

	public function test_cricket_sections() {
		$this->set_sport( 'cricket' );
		$preset = wpcm_get_sport_presets()['cricket'];

		foreach ( $preset['stats_labels'] as $key => $stat ) {
			$this->assertTrue( 'none' === $stat['section'] || isset( $preset['stat_sections'][ $stat['section'] ] ), "cricket $key section" );
		}

		$this->assertSame( array( 'innings', 'runs', 'balls', 'fours', 'sixes', 'catches', 'stumpings' ), array_keys( wpcm_get_section_stats( 'batting' ) ) );
		$this->assertSame( array( 'overs', 'maidens', 'runs_against', 'wickets' ), array_keys( wpcm_get_section_stats( 'bowling' ) ) );
	}

	public function test_section_stats_for_unknown_sport_is_empty() {
		update_option( 'wpcm_sport', 'quidditch' );

		$this->assertSame( array(), wpcm_get_section_stats( 'batting' ) );
	}

	public function test_presets_are_filterable() {
		$filter = function ( $sports ) {
			$sports['curling'] = array(
				'has_teams'         => true,
				'name'              => 'Curling',
				'terms'             => array(),
				'stats_labels'      => array(),
				'standings_columns' => array(
					'p'   => array(
						'name'  => 'Played',
						'label' => 'P',
					),
				),
			);
			return $sports;
		};
		add_filter( 'wpcm_sports', $filter );

		$this->assertSame( 'Curling', wpcm_get_sport_options()['curling'] );
		update_option( 'wpcm_sport', 'curling' );
		$this->assertSame( array( 'p' => 'P' ), wpcm_get_preset_labels( 'standings' ) );

		remove_filter( 'wpcm_sports', $filter );
	}

	public function test_sport_options_map_key_to_name() {
		$options = wpcm_get_sport_options();

		$this->assertSame( 'Football (Soccer)', $options['soccer'] );
		$this->assertSame( 'Australian Rules Football', $options['footy'] );
		$this->assertCount( count( wpcm_get_sport_presets() ), $options );
	}

	public function test_sports_class_magic_accessors() {
		$sports = new WPCM_Sports();

		$this->assertSame( 'Rugby Union', $sports->rugby['name'] );
		$this->assertNull( $sports->quidditch );

		$sports->quidditch = array( 'name' => 'Quidditch' );
		$this->assertSame( 'Quidditch', $sports->quidditch['name'] );

		$this->assertInstanceOf( 'WPCM_Sports', WPCM()->sports );
	}
}

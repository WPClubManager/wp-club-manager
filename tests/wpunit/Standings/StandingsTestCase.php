<?php
/**
 * Shared fixtures for the standings and stats tests.
 *
 * Every test runs inside a DB transaction that WPTestCase rolls back, so the
 * posts, terms and options created here do not need manual cleanup.
 */

abstract class StandingsTestCase extends WPCMTestCase {

	/** @var int */
	protected $comp_id;

	/** @var int */
	protected $season_id;

	public function _setUp() {
		parent::_setUp();

		$this->set_sport( 'soccer' );
		update_option( 'wpcm_mode', 'club' );
		update_option( 'wpcm_disable_cache', 'yes' );
		update_option( 'wpcm_standings_win_points', 3 );
		update_option( 'wpcm_standings_draw_points', 1 );
		update_option( 'wpcm_standings_loss_points', 0 );
		update_option( 'wpcm_standings_otw_points', 2 );
		update_option( 'wpcm_standings_otl_points', 1 );
		update_option( 'wpcm_standings_orderby', 'pts' );
		update_option( 'wpcm_standings_priority_order', 'DESC' );
		update_option( 'wpcm_standings_orderby_2', 'gd' );
		update_option( 'wpcm_standings_priority_order_2', 'DESC' );
		update_option( 'wpcm_standings_orderby_3', 'f' );
		update_option( 'wpcm_standings_priority_order_3', 'DESC' );
		update_option( 'wpcm_standings_order', 'DESC' );
		delete_option( 'wpcm_default_club' );

		$this->comp_id   = $this->make_term( 'Standings League', 'wpcm_comp' );
		$this->season_id = $this->make_term( 'Standings Season', 'wpcm_season' );
	}

	public function _tearDown() {
		wpcm_clear_h2h_context();
		parent::_tearDown();
	}

	/**
	 * Switch sport and show every standings column for it.
	 *
	 * @param string $sport Sport key.
	 */
	protected function set_sport( $sport ) {
		update_option( 'wpcm_sport', $sport );
		update_option( 'wpcm_standings_columns_display', implode( ',', array_keys( wpcm_get_preset_labels( 'standings', 'label' ) ) ) );
	}

	/**
	 * @param string $name     Term name.
	 * @param string $taxonomy Taxonomy.
	 * @return int
	 */
	protected function make_term( $name, $taxonomy ) {
		return static::fixture_term( $name, $taxonomy );
	}

	/**
	 * Static version of make_term(), usable in wpSetUpBeforeClass().
	 *
	 * @param string $name     Term name.
	 * @param string $taxonomy Taxonomy.
	 * @return int
	 */
	protected static function fixture_term( $name, $taxonomy ) {
		$term = wp_insert_term( $name . ' ' . wp_generate_password( 6, false ), $taxonomy );
		// The admin sets tax_position on new terms; term dropdowns order (and filter) by it.
		update_term_meta( $term['term_id'], 'tax_position', 1 );
		return (int) $term['term_id'];
	}

	/**
	 * Create a club in the default competition and season.
	 *
	 * @param string $title Club name.
	 * @param array  $args  Extra post args.
	 * @return int
	 */
	protected function make_club( $title, $args = array() ) {
		return static::fixture_club( $title, $this->comp_id, $this->season_id, $args );
	}

	/**
	 * Static version of make_club().
	 *
	 * @param string $title  Club name.
	 * @param int    $comp   Competition term ID.
	 * @param int    $season Season term ID.
	 * @param array  $args   Extra post args.
	 * @return int
	 */
	protected static function fixture_club( $title, $comp, $season, $args = array() ) {
		$id = wp_insert_post( array_merge( array(
			'post_type'   => 'wpcm_club',
			'post_title'  => $title,
			'post_name'   => sanitize_title( $title ),
			'post_status' => 'publish',
		), $args ) );
		wp_set_object_terms( $id, $comp, 'wpcm_comp' );
		wp_set_object_terms( $id, $season, 'wpcm_season' );
		return $id;
	}

	/**
	 * Create a match. Raw meta values are stored exactly as given so tests can
	 * reproduce what the admin forms save (strings, empty strings).
	 *
	 * @param int        $home       Home club ID.
	 * @param int        $away       Away club ID.
	 * @param mixed      $home_goals Home score.
	 * @param mixed      $away_goals Away score.
	 * @param array      $opts       Options: comp, season, team, played, friendly,
	 *                               postponed, walkover, overtime, home_bonus,
	 *                               away_bonus, status, players.
	 * @return int
	 */
	protected function make_match( $home, $away, $home_goals, $away_goals, $opts = array() ) {
		return static::fixture_match( $home, $away, $home_goals, $away_goals, array_merge( array(
			'comp'   => $this->comp_id,
			'season' => $this->season_id,
		), $opts ) );
	}

	/**
	 * Static version of make_match(); pass comp and season in $opts.
	 *
	 * @param int   $home       Home club ID.
	 * @param int   $away       Away club ID.
	 * @param mixed $home_goals Home score.
	 * @param mixed $away_goals Away score.
	 * @param array $opts       See make_match().
	 * @return int
	 */
	protected static function fixture_match( $home, $away, $home_goals, $away_goals, $opts = array() ) {
		$opts = array_merge( array(
			'comp'     => null,
			'season'   => null,
			'team'     => null,
			'played'   => '1',
			'friendly' => '',
			'status'   => 'publish',
		), $opts );

		$id = wp_insert_post( array(
			'post_type'   => 'wpcm_match',
			'post_title'  => 'Match',
			'post_status' => $opts['status'],
			'post_date'   => isset( $opts['date'] ) ? $opts['date'] : current_time( 'mysql' ),
		) );

		update_post_meta( $id, 'wpcm_home_club', $home );
		update_post_meta( $id, 'wpcm_away_club', $away );
		if ( null !== $home_goals ) {
			update_post_meta( $id, 'wpcm_home_goals', $home_goals );
		}
		if ( null !== $away_goals ) {
			update_post_meta( $id, 'wpcm_away_goals', $away_goals );
		}
		update_post_meta( $id, 'wpcm_played', $opts['played'] );
		update_post_meta( $id, 'wpcm_friendly', $opts['friendly'] );

		$map = array(
			'postponed'  => '_wpcm_postponed',
			'walkover'   => '_wpcm_walkover',
			'overtime'   => 'wpcm_overtime',
			'home_bonus' => 'wpcm_home_bonus',
			'away_bonus' => 'wpcm_away_bonus',
			'players'    => 'wpcm_players',
			'runs'       => '_wpcm_match_runs',
			'extras'     => '_wpcm_match_extras',
		);
		foreach ( $map as $opt => $key ) {
			if ( isset( $opts[ $opt ] ) ) {
				update_post_meta( $id, $key, $opts[ $opt ] );
			}
		}

		if ( $opts['comp'] ) {
			wp_set_object_terms( $id, (int) $opts['comp'], 'wpcm_comp' );
		}
		if ( $opts['season'] ) {
			wp_set_object_terms( $id, (int) $opts['season'], 'wpcm_season' );
		}
		if ( $opts['team'] ) {
			wp_set_object_terms( $id, (int) $opts['team'], 'wpcm_team' );
		}

		return $id;
	}

	/**
	 * Create a league table post.
	 *
	 * @param array $clubs  Club IDs.
	 * @param array $manual Manual stats keyed by club ID.
	 * @param array $args   Extra post args.
	 * @return int
	 */
	protected function make_table( $clubs, $manual = array(), $args = array() ) {
		return static::fixture_table( $clubs, $this->comp_id, $this->season_id, $manual, $args );
	}

	/**
	 * Static version of make_table().
	 *
	 * @param array $clubs  Club IDs.
	 * @param int   $comp   Competition term ID.
	 * @param int   $season Season term ID.
	 * @param array $manual Manual stats keyed by club ID.
	 * @param array $args   Extra post args.
	 * @return int
	 */
	protected static function fixture_table( $clubs, $comp, $season, $manual = array(), $args = array() ) {
		$id = wp_insert_post( array_merge( array(
			'post_type'   => 'wpcm_table',
			'post_title'  => 'Test Table',
			'post_status' => 'publish',
		), $args ) );
		update_post_meta( $id, '_wpcm_table_clubs', maybe_serialize( $clubs ) );
		update_post_meta( $id, '_wpcm_table_stats', maybe_serialize( $manual ) );
		wp_set_object_terms( $id, $comp, 'wpcm_comp' );
		wp_set_object_terms( $id, $season, 'wpcm_season' );
		return $id;
	}

	/**
	 * Render the [league_table] shortcode class directly.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	protected function render_league_table( $atts ) {
		ob_start();
		WPCM_Shortcode_League_Table::output( $atts );
		return ob_get_clean();
	}

	/**
	 * Render the legacy [wpcm_standings] shortcode class directly.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	protected function render_standings( $atts ) {
		ob_start();
		WPCM_Shortcode_Standings::output( $atts );
		return ob_get_clean();
	}

	/**
	 * Parse rendered table rows into club name => cell values (by column class).
	 *
	 * @param string $html Rendered HTML.
	 * @return array List of rows: array( 'name' => ..., 'pos' => ..., 'class' => ..., 'cells' => array( col => value ) ).
	 */
	protected function parse_rows( $html ) {
		$doc = new DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><html><body>' . $html . '</body></html>' );
		libxml_clear_errors();
		$xpath = new DOMXPath( $doc );
		$rows  = array();
		foreach ( $xpath->query( '//tbody/tr' ) as $tr ) {
			$row = array(
				'class' => $tr->getAttribute( 'class' ),
				'cells' => array(),
			);
			foreach ( $tr->getElementsByTagName( 'td' ) as $td ) {
				$class = trim( $td->getAttribute( 'class' ) );
				$text  = trim( $td->textContent );
				if ( 'pos' === $class ) {
					$row['pos'] = $text;
				} elseif ( 'club' === $class ) {
					$row['name'] = $text;
				} else {
					$row['cells'][ $class ] = $text;
				}
			}
			$rows[] = $row;
		}
		return $rows;
	}

	/**
	 * Header cells of the rendered table: column class => label.
	 *
	 * @param string $html Rendered HTML.
	 * @return array
	 */
	protected function parse_headers( $html ) {
		$doc = new DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><html><body>' . $html . '</body></html>' );
		libxml_clear_errors();
		$xpath   = new DOMXPath( $doc );
		$headers = array();
		foreach ( $xpath->query( '//thead/tr/th' ) as $th ) {
			$class = $th->getAttribute( 'class' );
			if ( '' !== $class ) {
				$headers[ $class ] = trim( $th->textContent );
			}
		}
		return $headers;
	}

	/**
	 * Club names in display order.
	 *
	 * @param string $html Rendered HTML.
	 * @return array
	 */
	protected function row_names( $html ) {
		return array_map( function ( $row ) {
			return $row['name'];
		}, $this->parse_rows( $html ) );
	}
}

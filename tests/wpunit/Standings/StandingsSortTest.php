<?php
/**
 * Sort order and tie-breakers: wpcm_sort_table_clubs(), wpcm_table_priorities(),
 * the legacy sorters and head-to-head edge cases.
 */

require_once __DIR__ . '/StandingsTestCase.php';

class StandingsSortTest extends StandingsTestCase {

	/**
	 * @param string $slug  Post name used as the final tie-breaker.
	 * @param array  $stats Stats row.
	 * @param int    $id    Fake ID.
	 * @return stdClass
	 */
	private function row( $slug, $stats, $id = 0 ) {
		$row             = new stdClass();
		$row->ID         = $id;
		$row->post_name  = $slug;
		$row->post_title = ucfirst( $slug );
		$row->wpcm_stats = $stats;
		return $row;
	}

	/**
	 * @param array $rows Rows.
	 * @return array Slugs in order.
	 */
	private function sorted( $rows, $callback = 'wpcm_sort_table_clubs' ) {
		usort( $rows, $callback );
		return wp_list_pluck( $rows, 'post_name' );
	}

	public function test_priorities_read_from_options() {
		$this->assertSame(
			array(
				array( 'column' => 'pts', 'order' => 'DESC' ),
				array( 'column' => 'gd', 'order' => 'DESC' ),
				array( 'column' => 'f', 'order' => 'DESC' ),
			),
			wpcm_table_priorities()
		);
	}

	public function test_sorts_by_points_then_gd_then_goals_for() {
		$rows = array(
			$this->row( 'a', array( 'pts' => 10, 'gd' => 1, 'f' => 5 ) ),
			$this->row( 'b', array( 'pts' => 12, 'gd' => 0, 'f' => 1 ) ),
			$this->row( 'c', array( 'pts' => 10, 'gd' => 3, 'f' => 2 ) ),
			$this->row( 'd', array( 'pts' => 10, 'gd' => 3, 'f' => 4 ) ),
		);

		$this->assertSame( array( 'b', 'd', 'c', 'a' ), $this->sorted( $rows ) );
	}

	public function test_full_tie_falls_back_to_slug() {
		$rows = array(
			$this->row( 'zebra', array( 'pts' => 1, 'gd' => 0, 'f' => 0 ) ),
			$this->row( 'alpha', array( 'pts' => 1, 'gd' => 0, 'f' => 0 ) ),
		);

		$this->assertSame( array( 'alpha', 'zebra' ), $this->sorted( $rows ) );
	}

	public function test_ascending_priority() {
		// e.g. fewest goals against first.
		update_option( 'wpcm_standings_orderby', 'a' );
		update_option( 'wpcm_standings_priority_order', 'ASC' );

		$rows = array(
			$this->row( 'leaky', array( 'a' => 9 ) ),
			$this->row( 'tight', array( 'a' => 1 ) ),
		);

		$this->assertSame( array( 'tight', 'leaky' ), $this->sorted( $rows ) );
	}

	public function test_missing_column_counts_as_zero() {
		update_option( 'wpcm_standings_orderby', 'b' );

		$rows = array(
			$this->row( 'nobonus', array() ),
			$this->row( 'bonus', array( 'b' => 2 ) ),
		);

		$this->assertSame( array( 'bonus', 'nobonus' ), $this->sorted( $rows ) );
	}

	/**
	 * Win percentage is a float for clubs with a manual row and an int 0 for
	 * clubs without one. Equal values of different types must tie, not make
	 * the comparator return -1 both ways (which skips the next priority).
	 */
	public function test_equal_values_of_different_numeric_types_tie() {
		update_option( 'wpcm_standings_orderby', 'pct' );
		update_option( 'wpcm_standings_orderby_2', 'pts' );

		$low  = $this->row( 'low', array( 'pct' => 0, 'pts' => 1 ) );
		$high = $this->row( 'high', array( 'pct' => 0.0, 'pts' => 5 ) );

		$this->assertSame( 1, wpcm_sort_table_clubs( $low, $high ) );
		$this->assertSame( -1, wpcm_sort_table_clubs( $high, $low ) );
	}

	public function test_numeric_strings_compare_as_numbers() {
		$rows = array(
			$this->row( 'nine', array( 'pts' => '9' ) ),
			$this->row( 'ten', array( 'pts' => '10' ) ),
		);

		$this->assertSame( array( 'ten', 'nine' ), $this->sorted( $rows ) );
	}

	public function test_fractional_difference_is_not_lost() {
		update_option( 'wpcm_standings_orderby', 'pct' );

		$rows = array(
			$this->row( 'a', array( 'pct' => 0.5 ) ),
			$this->row( 'b', array( 'pct' => 0.75 ) ),
		);

		$this->assertSame( array( 'b', 'a' ), $this->sorted( $rows ) );
	}

	// -------------------------------------------------------------------
	// Head-to-head
	// -------------------------------------------------------------------

	public function test_h2h_without_context_is_neutral() {
		wpcm_clear_h2h_context();

		$this->assertSame( 0, wpcm_get_h2h_points( 1, 2 )['a_points'] );
	}

	public function test_h2h_ignores_friendly_walkover() {
		$a = $this->make_club( 'H2H Friendly A' );
		$b = $this->make_club( 'H2H Friendly B' );
		$this->make_match( $a, $b, '', '', array(
			'friendly'  => '1',
			'postponed' => '1',
			'walkover'  => 'home_win',
		) );

		wpcm_set_h2h_context( $this->comp_id, $this->season_id );
		$h2h = wpcm_get_h2h_points( $a, $b );

		$this->assertSame( 0, $h2h['a_points'] );
	}

	public function test_h2h_result_is_symmetric_and_cached() {
		$a = $this->make_club( 'H2H Cache A' );
		$b = $this->make_club( 'H2H Cache B' );
		$this->make_match( $a, $b, '3', '1' );

		wpcm_set_h2h_context( $this->comp_id, $this->season_id );
		$ab = wpcm_get_h2h_points( $a, $b );
		$ba = wpcm_get_h2h_points( $b, $a );

		$this->assertSame( 3, $ab['a_points'] );
		$this->assertSame( 3, $ba['b_points'] );
		$this->assertSame( -2, $ba['a_gd'] );
		$this->assertSame( 1, $ba['a_goals'] );
	}

	public function test_h2h_hockey_overtime_points() {
		$this->set_sport( 'hockey' );
		$a = $this->make_club( 'H2H OT A' );
		$b = $this->make_club( 'H2H OT B' );
		$this->make_match( $a, $b, '2', '3', array( 'overtime' => '1' ) );

		wpcm_set_h2h_context( $this->comp_id, $this->season_id );
		$h2h = wpcm_get_h2h_points( $a, $b );

		$this->assertSame( 1, $h2h['a_points'] );
		$this->assertSame( 2, $h2h['b_points'] );
	}

	public function test_h2h_priority_in_ascending_order_reverses() {
		update_option( 'wpcm_standings_orderby', 'h2h' );
		update_option( 'wpcm_standings_priority_order', 'ASC' );
		$a = $this->make_club( 'H2H Asc A' );
		$b = $this->make_club( 'H2H Asc B' );
		$this->make_match( $a, $b, '1', '0' );

		wpcm_set_h2h_context( $this->comp_id, $this->season_id );
		$rows = array( get_post( $a ), get_post( $b ) );
		foreach ( $rows as $row ) {
			$row->wpcm_stats = array();
		}

		$this->assertSame( 1, wpcm_sort_table_clubs( $rows[0], $rows[1] ) );
	}

	// -------------------------------------------------------------------
	// Legacy sorters used by [wpcm_standings]
	// -------------------------------------------------------------------

	public function test_legacy_sort_uses_priorities_descending_then_title() {
		$rows = array(
			$this->row( 'b', array( 'pts' => 3, 'gd' => 1, 'f' => 1 ) ),
			$this->row( 'a', array( 'pts' => 3, 'gd' => 1, 'f' => 1 ) ),
			$this->row( 'c', array( 'pts' => 6, 'gd' => 0, 'f' => 0 ) ),
		);

		$this->assertSame( array( 'c', 'a', 'b' ), $this->sorted( $rows, 'wpcm_club_standings_sort' ) );
	}

	public function test_legacy_sort_skips_h2h_priority() {
		update_option( 'wpcm_standings_orderby', 'h2h' );

		$rows = array(
			$this->row( 'a', array( 'pts' => 3, 'gd' => 0, 'f' => 0 ) ),
			$this->row( 'b', array( 'pts' => 3, 'gd' => 2, 'f' => 0 ) ),
		);

		$this->assertSame( array( 'b', 'a' ), $this->sorted( $rows, 'wpcm_club_standings_sort' ) );
	}

	public function test_legacy_pct_sort_uses_pct_then_wins_then_for() {
		$rows = array(
			$this->row( 'a', array( 'pct' => 0.5, 'w' => 1, 'f' => 10 ) ),
			$this->row( 'b', array( 'pct' => 0.5, 'w' => 2, 'f' => 1 ) ),
			$this->row( 'c', array( 'pct' => 0.9, 'w' => 0, 'f' => 0 ) ),
			$this->row( 'd', array( 'pct' => 0.5, 'w' => 1, 'f' => 20 ) ),
		);

		$this->assertSame( array( 'c', 'b', 'd', 'a' ), $this->sorted( $rows, 'wpcm_club_standings_pct_sort' ) );
	}

	public function test_legacy_pct_sort_for_sport_without_pct_column_has_no_warnings() {
		// [wpcm_standings orderby="pct"] on a soccer site.
		$rows = array(
			$this->row( 'b', array( 'w' => 1, 'f' => 1 ) ),
			$this->row( 'a', array( 'w' => 2, 'f' => 1 ) ),
		);

		$this->assertSame( array( 'a', 'b' ), $this->sorted( $rows, 'wpcm_club_standings_pct_sort' ) );
	}

	public function test_legacy_sort_by_column() {
		$rows = array(
			$this->row( 'a', array( 'f' => 2 ) ),
			$this->row( 'b', array( 'f' => 7 ) ),
		);

		$sorted = wpcm_club_standings_sort_by( 'f', $rows );

		$this->assertSame( array( 'b', 'a' ), wp_list_pluck( $sorted, 'post_name' ) );
		$this->assertSame( array(), wpcm_club_standings_sort_by( 'f', array() ) );
	}
}

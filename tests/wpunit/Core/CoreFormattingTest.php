<?php
/**
 * Tests for includes/wpcm-formatting-functions.php.
 */

class CoreFormattingTest extends WPCMTestCase {

	/**
	 * Deprecation messages caught by the error handler.
	 *
	 * @var string[]
	 */
	private $deprecations = array();

	/**
	 * Run a callback and record E_DEPRECATED messages (PHPUnit only reports
	 * warnings and notices as failures).
	 *
	 * @param callable $callback Callback.
	 * @return mixed
	 */
	private function capture_deprecations( $callback ) {
		$this->deprecations = array();
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
			function ( $errno, $errstr ) {
				$this->deprecations[] = $errstr;
				return true;
			},
			E_DEPRECATED
		);
		try {
			return call_user_func( $callback );
		} finally {
			restore_error_handler();
		}
	}

	// -----------------------------------------------------------------------
	// wpcm_clean / wpcm_array_value / wpcm_array_values_to_int / filter_checked
	// -----------------------------------------------------------------------

	public function test_wpcm_clean_strips_tags_and_whitespace() {
		$this->assertSame( 'Hello', wpcm_clean( "  <b>Hello</b>\n" ) );
	}

	public function test_wpcm_array_value_returns_value_or_default() {
		$arr = array(
			'a' => 1,
			'b' => null,
		);
		$this->assertSame( 1, wpcm_array_value( $arr, 'a' ) );
		$this->assertSame( 'x', wpcm_array_value( $arr, 'b', 'x' ) );
		$this->assertSame( 'x', wpcm_array_value( $arr, 'missing', 'x' ) );
		$this->assertNull( wpcm_array_value( array(), 0 ) );
	}

	public function test_wpcm_array_values_to_int_with_array_walk() {
		$values = array( '1', '2.7', 'abc' );
		array_walk( $values, 'wpcm_array_values_to_int' );
		$this->assertSame( array( 1, 2, 0 ), $values );
	}

	public function test_wpcm_array_filter_checked() {
		$rows = array(
			'goals'   => array( 'checked' => 1 ),
			'assists' => array(),
		);
		$this->assertSame( array( 'goals' ), array_keys( array_filter( $rows, 'wpcm_array_filter_checked' ) ) );
	}

	// -----------------------------------------------------------------------
	// subval_sort
	// -----------------------------------------------------------------------

	public function test_subval_sort_sorts_case_insensitively_by_subkey() {
		$rows   = array(
			10 => array( 'name' => 'charlie' ),
			11 => array( 'name' => 'Alpha' ),
			12 => array( 'name' => 'bravo' ),
		);
		$sorted = subval_sort( $rows, 'name' );
		$this->assertSame( array( 'Alpha', 'bravo', 'charlie' ), wp_list_pluck( $sorted, 'name' ) );
	}

	public function test_subval_sort_handles_missing_subkey_and_empty_input() {
		$this->assertSame( array(), subval_sort( array(), 'name' ) );
		$sorted = subval_sort(
			array(
				array( 'name' => 'b' ),
				array(),
			),
			'name'
		);
		$this->assertCount( 2, $sorted );
		$this->assertSame( array(), $sorted[0] );
	}

	// -----------------------------------------------------------------------
	// wpcm_let_to_num
	// -----------------------------------------------------------------------

	/**
	 * The switch had a break after every case, so 'M' and 'G' were only
	 * multiplied by 1024 once. The status page then reported a 256M memory
	 * limit as 256 KB and warned that it was too low.
	 *
	 * @dataProvider let_to_num_cases
	 */
	public function test_wpcm_let_to_num( $input, $expected ) {
		$this->assertEquals( $expected, wpcm_let_to_num( $input ) );
	}

	public function let_to_num_cases() {
		return array(
			'kilobytes' => array( '64K', 65536 ),
			'megabytes' => array( '128M', 134217728 ),
			'gigabytes' => array( '2G', 2147483648 ),
			'lowercase' => array( '32m', 33554432 ),
			'terabytes' => array( '1T', 1099511627776 ),
			'bytes'     => array( '1048576', 1048576 ),
			'unlimited' => array( '-1', -1 ),
		);
	}

	// -----------------------------------------------------------------------
	// wpcm_divide
	// -----------------------------------------------------------------------

	/**
	 * get_wpcm_stats_value() returns floats, so a player with 0.0 appearances
	 * and a rating hit DivisionByZeroError on the stats table.
	 *
	 * @dataProvider zero_like_divisors
	 */
	public function test_wpcm_divide_by_zero_like_value_returns_zero( $divisor ) {
		$this->assertSame( 0, wpcm_divide( 7, $divisor ) );
	}

	public function zero_like_divisors() {
		return array(
			'int'          => array( 0 ),
			'float'        => array( 0.0 ),
			'string'       => array( '0' ),
			'empty string' => array( '' ),
			'null'         => array( null ),
		);
	}

	public function test_wpcm_divide_accepts_numeric_strings() {
		$this->assertEquals( 2.5, wpcm_divide( '5', '2' ) );
	}

	public function test_player_average_rating_with_zero_float_appearances() {
		$this->assertSame( '0.00', wpcm_get_player_average_rating( 8.0, 0.0 ) );
	}

	// -----------------------------------------------------------------------
	// get_age / compare_dates
	// -----------------------------------------------------------------------

	public function test_get_age_before_and_after_birthday() {
		$today          = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
		$year           = (int) gmdate( 'Y', $today );
		$tomorrow       = $today + DAY_IN_SECONDS;
		$birthday_today = ( $year - 20 ) . gmdate( '-m-d', $today );
		$birthday_tmrw  = ( $year - 20 ) . gmdate( '-m-d', $tomorrow );

		$this->assertEquals( 20, get_age( $birthday_today ) );
		if ( gmdate( 'Y', $tomorrow ) === gmdate( 'Y', $today ) ) {
			$this->assertEquals( 19, get_age( $birthday_tmrw ) );
		}
	}

	/**
	 * A player or staff member without a date of birth made get_age() throw
	 * "Unsupported operand types: string - string" on PHP 8 (fatal on the
	 * profile, roster lists and the admin list table).
	 *
	 * @dataProvider empty_dates
	 */
	public function test_get_age_with_missing_date_returns_empty_string( $dob ) {
		$this->assertSame( '', get_age( $dob ) );
	}

	public function empty_dates() {
		return array(
			'empty'   => array( '' ),
			'null'    => array( null ),
			'false'   => array( false ),
			'garbage' => array( 'not a date' ),
		);
	}

	public function test_player_profile_age_row_with_no_dob_does_not_fatal() {
		update_option( 'wpcm_player_profile_show_age', 'yes' );
		$player = self::factory()->post->create( array( 'post_type' => 'wpcm_player' ) );
		$this->go_to( get_permalink( $player ) );
		$GLOBALS['post'] = get_post( $player );

		$output = wpcm_get_template_html( 'single-player/meta.php' );

		$this->assertStringContainsString( 'Age', $output );
	}

	public function test_compare_dates() {
		$this->assertSame( 0, compare_dates( '2020-01-01', '2020-01-01' ) );
		$this->assertSame( -1, compare_dates( '2019-01-01', '2020-01-01' ) );
		$this->assertSame( 1, compare_dates( '2021-01-01', '2020-01-01' ) );
	}

	// -----------------------------------------------------------------------
	// wpcm_form_dropdown
	// -----------------------------------------------------------------------

	public function test_wpcm_form_dropdown_marks_selected_and_escapes() {
		$html = wpcm_form_dropdown(
			'my-select',
			array(
				'a' => 'Alpha <b>',
				'1' => 'One',
			),
			1,
			array( 'onchange' => 'go("x")' )
		);

		$this->assertStringContainsString( '<select name="my-select" class="my-select" id="my-select" onchange="go(&quot;x&quot;)">', $html );
		$this->assertStringContainsString( '<option selected value="1">One</option>', $html );
		$this->assertStringContainsString( 'Alpha &lt;b&gt;', $html );
		$this->assertStringNotContainsString( '<option selected value="a">', $html );
	}

	// -----------------------------------------------------------------------
	// wpcm_dropdown_posts
	// -----------------------------------------------------------------------

	public function test_wpcm_dropdown_posts_lists_posts_and_selects() {
		$a = self::factory()->post->create(
			array(
				'post_type'  => 'wpcm_club',
				'post_title' => 'Alpha FC',
			)
		);
		$b = self::factory()->post->create(
			array(
				'post_type'  => 'wpcm_club',
				'post_title' => 'Beta <script>',
			)
		);

		ob_start();
		wpcm_dropdown_posts(
			array(
				'post_type'        => 'wpcm_club',
				'name'             => 'club',
				'selected'         => $b,
				'show_option_none' => 'None',
			)
		);
		$html = ob_get_clean();

		$this->assertStringContainsString( '<select name="club" id="club"', $html );
		$this->assertStringContainsString( '<option value="">None</option>', $html );
		$this->assertStringContainsString( 'value="' . $a . '">Alpha FC', $html );
		$this->assertStringContainsString( 'value="' . $b . '" selected>', $html );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertLessThan( strpos( $html, 'Beta' ), strpos( $html, 'Alpha' ), 'Sorted by title' );
	}

	public function test_wpcm_dropdown_posts_prefixes_match_dates() {
		self::factory()->post->create(
			array(
				'post_type'  => 'wpcm_match',
				'post_title' => 'Home v Away',
				'post_date'  => '2024-03-02 15:00:00',
			)
		);

		ob_start();
		wpcm_dropdown_posts(
			array(
				'post_type' => 'wpcm_match',
				'name'      => 'match',
			)
		);
		$html = ob_get_clean();

		$this->assertStringContainsString( date_i18n( get_option( 'date_format' ), strtotime( '2024-03-02' ) ) . ' - Home v Away', $html );
	}

	public function test_wpcm_dropdown_posts_multiple() {
		ob_start();
		wpcm_dropdown_posts(
			array(
				'post_type' => 'wpcm_club',
				'name'      => 'clubs[]',
				'id'        => 'clubs',
				'multiple'  => true,
			)
		);
		$html = ob_get_clean();

		$this->assertStringContainsString( 'id="clubs" class="postform  chosen_select" multiple>', $html );
	}

	// -----------------------------------------------------------------------
	// wpcm_dropdown_taxonomies
	// -----------------------------------------------------------------------

	public function test_wpcm_dropdown_taxonomies_requires_taxonomy() {
		$this->assertFalse( wpcm_dropdown_taxonomies( array() ) );
	}

	public function test_wpcm_dropdown_taxonomies_includes_terms_without_position() {
		self::factory()->term->create( array( 'taxonomy' => 'wpcm_jobs', 'name' => 'Coach' ) );
		ob_start();
		$result = wpcm_dropdown_taxonomies( array( 'taxonomy' => 'wpcm_jobs' ) );
		$html   = ob_get_clean();
		$this->assertTrue( $result, 'Terms created without tax_position meta must still appear' );
		$this->assertStringContainsString( 'Coach', $html );
	}

	public function test_wpcm_dropdown_taxonomies_returns_false_with_no_terms() {
		$this->assertFalse( wpcm_dropdown_taxonomies( array( 'taxonomy' => 'wpcm_jobs' ) ) );
	}

	public function test_wpcm_dropdown_taxonomies_single_select() {
		$t1 = self::factory()->term->create(
			array(
				'taxonomy' => 'wpcm_comp',
				'name'     => 'League',
				'slug'     => 'league',
			)
		);
		$t2 = self::factory()->term->create(
			array(
				'taxonomy' => 'wpcm_comp',
				'name'     => 'Cup',
				'slug'     => 'cup',
			)
		);
		update_term_meta( $t1, 'tax_position', 1 );
		update_term_meta( $t2, 'tax_position', 2 );

		ob_start();
		$result = $this->capture_deprecations(
			function () {
				return wpcm_dropdown_taxonomies(
					array(
						'taxonomy'         => 'wpcm_comp',
						'show_option_all'  => 'All comps',
						'show_option_none' => 'No comp',
						'selected'         => 'league',
					)
				);
			}
		);
		$html = ob_get_clean();

		$this->assertTrue( $result );
		$this->assertStringContainsString( '<select name="wpcm_comp"', $html );
		$this->assertStringContainsString( '<option value="0">All comps</option>', $html );
		$this->assertStringContainsString( '<option value="-1">No comp</option>', $html );
		$this->assertStringContainsString( "<option value=\"league\"  selected='selected'>League</option>", $html );
		$this->assertSame( array(), $this->deprecations, 'No PHP 8.1 deprecations: ' . implode( '; ', $this->deprecations ) );
	}

	public function test_wpcm_dropdown_taxonomies_multiple_selects_term_ids() {
		$t1 = self::factory()->term->create(
			array(
				'taxonomy' => 'wpcm_position',
				'name'     => 'Goalkeeper',
			)
		);
		$t2 = self::factory()->term->create(
			array(
				'taxonomy' => 'wpcm_position',
				'name'     => 'Defender',
			)
		);
		update_term_meta( $t1, 'tax_position', 1 );
		update_term_meta( $t2, 'tax_position', 2 );

		ob_start();
		wpcm_dropdown_taxonomies(
			array(
				'taxonomy'    => 'wpcm_position',
				'name'        => 'tax_input[wpcm_position][]',
				'selected'    => array( $t2 ),
				'values'      => 'term_id',
				'attribute'   => 'multiple',
				'placeholder' => 'Choose',
				'chosen'      => true,
			)
		);
		$html = ob_get_clean();

		$this->assertStringContainsString( 'data-placeholder="Choose"', $html );
		$this->assertStringContainsString( 'chosen_select', $html );
		$this->assertStringContainsString( 'value="' . $t2 . '" selected', $html );
		$this->assertStringNotContainsString( 'value="' . $t1 . '" selected', $html );
		$this->assertStringNotContainsString( 'value="-1"', $html );
		// Hidden input must come before the select so PHP gives array keys precedence.
		$this->assertStringContainsString( '<input type="hidden" name="tax_input[wpcm_position]" value="">', $html );
		$hidden_pos = strpos( $html, '<input type="hidden"' );
		$select_pos = strpos( $html, '<select' );
		$this->assertLessThan( $select_pos, $hidden_pos, 'Hidden input must precede the <select>' );
	}

	public function test_wpcm_dropdown_taxonomies_multiple_emits_hidden_empty_input() {
		$term = self::factory()->term->create(
			array(
				'taxonomy' => 'wpcm_position',
				'name'     => 'Striker',
			)
		);
		update_term_meta( $term, 'tax_position', 1 );

		ob_start();
		wpcm_dropdown_taxonomies(
			array(
				'taxonomy'  => 'wpcm_position',
				'name'      => 'tax_input[wpcm_position][]',
				'selected'  => array(),
				'values'    => 'term_id',
				'attribute' => 'multiple',
			)
		);
		$html = ob_get_clean();

		$this->assertStringContainsString( '<input type="hidden" name="tax_input[wpcm_position]" value="">', $html );
	}

	public function test_wpcm_dropdown_taxonomies_multiple_includes_terms_without_meta() {
		$with_meta    = self::factory()->term->create( array( 'taxonomy' => 'wpcm_position', 'name' => 'Keeper' ) );
		$without_meta = self::factory()->term->create( array( 'taxonomy' => 'wpcm_position', 'name' => 'Winger' ) );
		update_term_meta( $with_meta, 'tax_position', 1 );
		// $without_meta intentionally has no tax_position meta.

		ob_start();
		$result = wpcm_dropdown_taxonomies(
			array(
				'taxonomy'  => 'wpcm_position',
				'name'      => 'tax_input[wpcm_position][]',
				'values'    => 'term_id',
				'attribute' => 'multiple',
			)
		);
		$html = ob_get_clean();

		$this->assertTrue( $result );
		$this->assertStringContainsString( 'Keeper', $html, 'Term with tax_position must appear' );
		$this->assertStringContainsString( 'Winger', $html, 'Term without tax_position must also appear' );
	}

	public function test_wpcm_dropdown_taxonomies_multiple_without_selected_does_not_fatal() {
		$term = self::factory()->term->create( array( 'taxonomy' => 'wpcm_position' ) );
		update_term_meta( $term, 'tax_position', 1 );

		ob_start();
		$result = wpcm_dropdown_taxonomies(
			array(
				'taxonomy'  => 'wpcm_position',
				'attribute' => 'multiple',
			)
		);
		ob_end_clean();

		$this->assertTrue( $result );
	}
}

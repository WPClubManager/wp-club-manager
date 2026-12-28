<?php
/**
 * Tests for includes/wpcm-player-functions.php.
 */
class PeoplePlayerFunctionsTest extends WPCMTestCase {

	/**
	 * Create a published player.
	 *
	 * @param string $title Post title.
	 * @param array  $meta  Meta to add.
	 * @return int
	 */
	private function player( $title, $meta = array() ) {
		$id = self::factory()->post->create( array(
			'post_type'   => 'wpcm_player',
			'post_title'  => $title,
			'post_status' => 'publish',
		) );
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}
		return $id;
	}

	// -----------------------------------------------------------------------
	// get_player_title()
	// -----------------------------------------------------------------------

	public function test_title_single_word_is_returned_as_is() {
		$id = $this->player( 'Ronaldinho', array( '_wpcm_firstname' => 'Ronaldo', '_wpcm_lastname' => 'Gaucho' ) );
		$this->assertSame( 'Ronaldinho', get_player_title( $id, 'last' ) );
	}

	public function test_title_full_uses_name_meta_over_title() {
		$id = $this->player( 'Johnny Smith', array( '_wpcm_firstname' => 'John', '_wpcm_lastname' => 'Smith-Jones' ) );
		$this->assertSame(
			'<span class="first-name">John</span> <span class="last-name">Smith-Jones</span>',
			get_player_title( $id, 'full' )
		);
	}

	public function test_title_full_falls_back_to_first_and_last_word_of_title() {
		$id = $this->player( 'Mary Jane Watson' );
		$this->assertSame(
			'<span class="first-name">Mary</span> <span class="last-name">Watson</span>',
			get_player_title( $id, 'full' )
		);
	}

	public function test_title_first_and_last_formats() {
		$id = $this->player( 'John Smith' );
		$this->assertSame( '<span class="first-name">John</span>', get_player_title( $id, 'first' ) );
		$this->assertSame( '<span class="last-name">Smith</span>', get_player_title( $id, 'last' ) );
	}

	public function test_title_unknown_format_behaves_like_full() {
		$id = $this->player( 'John Smith' );
		$this->assertSame( get_player_title( $id, 'full' ), get_player_title( $id, 'bogus' ) );
	}

	public function test_title_initial_with_name_meta() {
		$id = $this->player( 'John Smith', array( '_wpcm_firstname' => 'John', '_wpcm_lastname' => 'Smith' ) );
		$this->assertSame( 'J. Smith', wp_strip_all_tags( get_player_title( $id, 'initial' ) ) );
	}

	/**
	 * Without name meta the initial and last name ran together ("J.Smith").
	 */
	public function test_title_initial_without_name_meta_has_a_space() {
		$id = $this->player( 'John Smith' );
		$this->assertSame( 'J. Smith', wp_strip_all_tags( get_player_title( $id, 'initial' ) ) );
	}

	/**
	 * substr() cut a multibyte first letter in half, giving invalid UTF-8.
	 */
	public function test_title_initial_keeps_multibyte_first_letter() {
		$id    = $this->player( 'Émile Zola', array( '_wpcm_firstname' => 'Émile', '_wpcm_lastname' => 'Zola' ) );
		$title = wp_strip_all_tags( get_player_title( $id, 'initial' ) );
		$this->assertSame( 'É. Zola', $title );

		$id2 = $this->player( 'Ødegaard Martin' );
		$this->assertTrue( mb_check_encoding( get_player_title( $id2, 'initial' ), 'UTF-8' ) );
		$this->assertSame( 'Ø. Martin', wp_strip_all_tags( get_player_title( $id2, 'initial' ) ) );
	}

	// -----------------------------------------------------------------------
	// Labels.
	// -----------------------------------------------------------------------

	public function test_player_labels_are_filterable() {
		$filter = function ( $labels ) {
			$labels['extra'] = 'Extra';
			return $labels;
		};
		add_filter( 'wpclubmanager_player_labels', $filter );
		$labels = wpcm_player_labels();
		remove_filter( 'wpclubmanager_player_labels', $filter );

		$this->assertSame( 'Extra', $labels['extra'] );
		$this->assertSame( 'Name', $labels['name'] );
		$this->assertArrayHasKey( 'subs', wpcm_player_header_labels() );
		$this->assertSame( '&nbsp;', wpcm_player_header_labels()['number'] );
	}

	public function test_stats_labels_include_only_enabled_stats() {
		update_option( 'wpcm_sport', 'soccer' );
		foreach ( array_keys( wpcm_get_preset_labels() ) as $key ) {
			update_option( 'wpcm_show_stats_' . $key, 'no' );
		}
		update_option( 'wpcm_show_stats_goals', 'yes' );

		$labels = wpcm_get_player_stats_labels();
		$this->assertSame( array( 'appearances', 'goals' ), array_keys( $labels ) );

		$labels = wpcm_get_player_stats_labels( true );
		$this->assertSame( array( 'appearances', 'subs', 'goals' ), array_keys( $labels ) );

		$names = wpcm_get_player_stats_names( true );
		$this->assertSame( 'Played', $names['appearances'] );
		$this->assertSame( 'Sub Appearances', $names['subs'] );
		$this->assertArrayHasKey( 'goals', $names );
	}

	public function test_stats_labels_without_enabled_stats_is_appearances_only() {
		update_option( 'wpcm_sport', 'soccer' );
		foreach ( array_keys( wpcm_get_preset_labels() ) as $key ) {
			update_option( 'wpcm_show_stats_' . $key, 'no' );
		}
		$this->assertSame( array( 'appearances' ), array_keys( wpcm_get_player_stats_labels() ) );
		$this->assertSame( array( 'appearances' ), array_keys( wpcm_get_player_stats_names() ) );
	}

	/**
	 * With every stat switched off, wpcm_get_player_all_labels() dropped the
	 * player columns (name, number...) while wpcm_get_player_all_names() kept them.
	 */
	public function test_all_labels_keep_player_columns_when_no_stats_enabled() {
		update_option( 'wpcm_sport', 'soccer' );
		foreach ( array_keys( wpcm_get_preset_labels() ) as $key ) {
			update_option( 'wpcm_show_stats_' . $key, 'no' );
		}

		$labels = wpcm_get_player_all_labels();
		$names  = wpcm_get_player_all_names();

		$this->assertArrayHasKey( 'name', $names );
		$this->assertArrayHasKey( 'name', $labels );
		$this->assertArrayHasKey( 'appearances', $labels );
		$this->assertSame( array_keys( $names ), array_keys( $labels ) );
	}

	public function test_all_labels_with_enabled_stats() {
		update_option( 'wpcm_sport', 'soccer' );
		update_option( 'wpcm_show_stats_goals', 'yes' );
		$labels = wpcm_get_player_all_labels();
		$this->assertArrayHasKey( 'name', $labels );
		$this->assertArrayHasKey( 'subs', $labels );
		$this->assertSame( 'GLS', $labels['goals'] );
	}

	public function test_exclude_keys_and_cards() {
		$this->assertContains( 'mvp', wpcm_exclude_keys() );
		$this->assertContains( 'checked', wpcm_exclude_keys() );
		$this->assertSame( array( 'greencards', 'yellowcards', 'blackcards', 'redcards' ), wpcm_stats_cards() );

		$filter = function () {
			return array( 'redcards' );
		};
		add_filter( 'wpclubmanager_stats_cards', $filter );
		$this->assertSame( array( 'redcards' ), wpcm_stats_cards() );
		remove_filter( 'wpclubmanager_stats_cards', $filter );
	}

	public function test_appearance_labels_are_filterable() {
		$this->assertSame( array( 'appearances' ), array_keys( wpcm_get_appearance_labels() ) );
		$this->assertSame( array( 'appearances', 'subs' ), array_keys( wpcm_get_appearance_and_subs_labels() ) );
		$this->assertSame( array( 'appearances', 'subs' ), array_keys( wpcm_get_appearance_and_subs_names() ) );
	}

	// -----------------------------------------------------------------------
	// Term getters.
	// -----------------------------------------------------------------------

	public function test_positions_teams_seasons_and_jobs_are_comma_lists() {
		$id = $this->player( 'Term Player' );
		wp_set_object_terms( $id, array( 'Goalkeeper', 'Defender' ), 'wpcm_position' );
		wp_set_object_terms( $id, array( 'First Team' ), 'wpcm_team' );
		wp_set_object_terms( $id, array( '2025' ), 'wpcm_season' );

		$positions = explode( ', ', wpcm_get_player_positions( $id ) );
		sort( $positions );
		$this->assertSame( array( 'Defender', 'Goalkeeper' ), $positions );
		$this->assertSame( 'First Team', wpcm_get_player_teams( $id ) );
		$this->assertSame( '2025', wpcm_get_player_seasons( $id ) );

		$staff = self::factory()->post->create( array( 'post_type' => 'wpcm_staff' ) );
		wp_set_object_terms( $staff, array( 'Coach' ), 'wpcm_jobs' );
		$this->assertSame( 'Coach', wpcm_get_staff_jobs( $staff ) );
	}

	public function test_term_getters_with_no_terms_return_empty_string() {
		$id = $this->player( 'No Terms' );
		$this->assertSame( '', wpcm_get_player_positions( $id ) );
		$this->assertSame( '', wpcm_get_player_teams( $id ) );
		$this->assertSame( '', wpcm_get_player_seasons( $id ) );
		$this->assertSame( '', wpcm_get_staff_jobs( $id ) );
	}

	public function test_term_getters_with_unregistered_taxonomy() {
		$id = $this->player( 'Error Terms' );
		global $wp_taxonomies;
		$saved = $wp_taxonomies['wpcm_team'];
		unset( $wp_taxonomies['wpcm_team'] );
		try {
			$teams = wpcm_get_player_teams( $id );
		} finally {
			$wp_taxonomies['wpcm_team'] = $saved;
		}
		$this->assertFalse( $teams );
	}

	// -----------------------------------------------------------------------
	// Stats helpers.
	// -----------------------------------------------------------------------

	public function test_average_rating() {
		$this->assertSame( '7.50', wpcm_get_player_average_rating( 15, 2 ) );
		$this->assertSame( '0', wpcm_get_player_average_rating( 0, 2 ) );
		$this->assertSame( '0.00', wpcm_get_player_average_rating( 15, 0 ) );
	}

	public function test_appearances_with_and_without_subs() {
		$this->assertSame( 10, wpcm_get_player_appearances( array( 'appearances' => 10 ) ) );
		$this->assertSame( 10, wpcm_get_player_appearances( array( 'appearances' => 10, 'subs' => 0 ) ) );
		$this->assertSame( '10 <span class="wpcm-sub-appearances">(3)</span>', wpcm_get_player_appearances( array( 'appearances' => 10, 'subs' => 3 ) ) );
	}

	public function test_get_player_stat() {
		$detail = array( 'appearances' => 4, 'rating' => 30, 'goals' => 2 );
		$this->assertSame( '7.50', wpcm_get_player_stat( $detail, 'rating' ) );
		$this->assertSame( 4, wpcm_get_player_stat( $detail, 'appearances' ) );
		$this->assertSame( 2, wpcm_get_player_stat( $detail, 'goals' ) );
		$this->assertNull( wpcm_get_player_stat( $detail, 'missing' ) );
	}

	/**
	 * A rating with no appearances in the row (eg [player_list columns="name,rating"])
	 * read an undefined index and divided by null.
	 */
	public function test_get_player_stat_rating_without_appearances() {
		$this->assertSame( '0.00', wpcm_get_player_stat( array( 'rating' => 30 ), 'rating' ) );
		$this->assertSame( '0', wpcm_get_player_stat( array(), 'rating' ) );
	}

	public function test_get_player_preset_stat() {
		$stats = array(
			0 => array(
				0 => array( 'total' => array( 'goals' => 9 ) ),
				7 => array( 'total' => array( 'goals' => 4 ) ),
			),
			3 => array(
				0 => array( 'total' => array( 'goals' => 6 ) ),
				7 => array( 'total' => array( 'goals' => 1 ) ),
			),
		);
		$this->assertSame( 9, wpcm_get_player_preset_stat( 1, 'goals', array(), $stats ) );
		$this->assertSame( 4, wpcm_get_player_preset_stat( 1, 'goals', array(), $stats, 0, 7 ) );
		$this->assertSame( 6, wpcm_get_player_preset_stat( 1, 'goals', array(), $stats, 3 ) );
		$this->assertSame( 1, wpcm_get_player_preset_stat( 1, 'goals', array(), $stats, 3, 7 ) );
	}

	public function test_staff_labels() {
		$this->assertSame( array( 'flag', 'name', 'thumb', 'job', 'email', 'phone', 'age', 'joined' ), array_keys( wpcm_staff_labels() ) );
	}

	public function test_player_thumbnail_falls_back_to_placeholder() {
		$id = $this->player( 'No Photo' );
		$this->assertStringContainsString( 'wpclubmanager-placeholder', wpcm_get_player_thumbnail( $id, 'player_thumbnail' ) );
	}
}

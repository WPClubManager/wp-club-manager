<?php
/**
 * Tests for the player and staff list and gallery shortcodes, and the legacy
 * [wpcm_players] and [wpcm_staff] shortcodes.
 */
class PeopleShortcodesTest extends WPCMTestCase {

	/** @var int */
	private $season;

	/** @var int */
	private $team;

	/** @var int */
	private $roster;

	public function _setUp() {
		parent::_setUp();
		update_option( 'wpcm_mode', 'club' );
		update_option( 'wpcm_sport', 'soccer' );
		update_option( 'wpcm_disable_cache', 'yes' );
		foreach ( array_keys( wpcm_get_preset_labels() ) as $key ) {
			update_option( 'wpcm_show_stats_' . $key, 'no' );
		}
		update_option( 'wpcm_show_stats_goals', 'yes' );
		update_option( 'wpcm_show_stats_rating', 'yes' );

		$this->season = (int) wp_insert_term( 'Season ' . uniqid(), 'wpcm_season' )['term_id'];
		$this->team   = (int) wp_insert_term( 'Team ' . uniqid(), 'wpcm_team' )['term_id'];
		$this->roster = $this->roster();
	}

	public function _tearDown() {
		update_option( 'wpcm_mode', 'club' );
		delete_option( 'wpcm_disable_cache' );
		parent::_tearDown();
	}

	private function roster( $players = array(), $staff = array(), $terms = true ) {
		$id = self::factory()->post->create( array(
			'post_type'   => 'wpcm_roster',
			'post_status' => 'publish',
		) );
		if ( $terms ) {
			wp_set_post_terms( $id, array( $this->season ), 'wpcm_season' );
			wp_set_post_terms( $id, array( $this->team ), 'wpcm_team' );
		}
		update_post_meta( $id, '_wpcm_roster_players', maybe_serialize( array_map( 'strval', $players ) ) );
		update_post_meta( $id, '_wpcm_roster_staff', maybe_serialize( $staff ) );
		return $id;
	}

	/**
	 * Create a player on the test roster.
	 *
	 * @param string $title Name.
	 * @param array  $meta  Meta.
	 * @param array  $stats Manual stats for the roster team and season.
	 * @return int
	 */
	private function player( $title, $meta = array(), $stats = array() ) {
		$id = self::factory()->post->create( array(
			'post_type'   => 'wpcm_player',
			'post_title'  => $title,
			'post_status' => 'publish',
		) );
		$meta = array_merge( array( 'wpcm_number' => '' ), $meta );
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}
		wp_set_post_terms( $id, array( $this->season ), 'wpcm_season' );
		wp_set_post_terms( $id, array( $this->team ), 'wpcm_team' );
		if ( $stats ) {
			update_post_meta( $id, 'wpcm_stats', maybe_serialize( array(
				$this->team => array( $this->season => $stats ),
				0           => array( 0 => $stats ),
			) ) );
		}
		$list   = array_filter( (array) maybe_unserialize( get_post_meta( $this->roster, '_wpcm_roster_players', true ) ) );
		$list[] = (string) $id;
		update_post_meta( $this->roster, '_wpcm_roster_players', maybe_serialize( array_values( $list ) ) );
		return $id;
	}

	private function staff( $title, $meta = array() ) {
		$id = self::factory()->post->create( array(
			'post_type'   => 'wpcm_staff',
			'post_title'  => $title,
			'post_status' => 'publish',
		) );
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}
		$list   = array_filter( (array) maybe_unserialize( get_post_meta( $this->roster, '_wpcm_roster_staff', true ) ) );
		$list[] = $id;
		update_post_meta( $this->roster, '_wpcm_roster_staff', maybe_serialize( array_values( $list ) ) );
		return $id;
	}

	private function render( $class, $atts ) {
		ob_start();
		$class::output( $atts );
		return ob_get_clean();
	}

	/**
	 * Visible text of the output, so split name spans read as "First Last".
	 *
	 * @param string $html Output.
	 * @return string
	 */
	private function text( $html ) {
		return preg_replace( '/\s+/', ' ', wp_strip_all_tags( $html ) );
	}

	/**
	 * Names in the order they appear in the output.
	 *
	 * @param string $html  Output.
	 * @param array  $names Names to look for.
	 * @return array
	 */
	private function order_of( $html, $names ) {
		$html      = $this->text( $html );
		$positions = array();
		foreach ( $names as $name ) {
			$pos = strpos( $html, $name );
			if ( false !== $pos ) {
				$positions[ $name ] = $pos;
			}
		}
		asort( $positions );
		return array_keys( $positions );
	}

	// -----------------------------------------------------------------------
	// [player_list] in club mode.
	// -----------------------------------------------------------------------

	public function test_player_list_orders_by_number_by_default() {
		$this->player( 'Ten Player', array( 'wpcm_number' => '10' ) );
		$this->player( 'Two Player', array( 'wpcm_number' => '2' ) );
		$this->player( 'Nine Player', array( 'wpcm_number' => '9' ) );

		$html = $this->render( 'WPCM_Shortcode_Player_List', array( 'id' => $this->roster ) );
		$this->assertSame( array( 'Two Player', 'Nine Player', 'Ten Player' ), $this->order_of( $html, array( 'Ten Player', 'Two Player', 'Nine Player' ) ) );
		$this->assertStringContainsString( '<h3>Players</h3>', $html );

		$html = $this->render( 'WPCM_Shortcode_Player_List', array( 'id' => $this->roster, 'order' => 'desc' ) );
		$this->assertSame( array( 'Ten Player', 'Nine Player', 'Two Player' ), $this->order_of( $html, array( 'Ten Player', 'Two Player', 'Nine Player' ) ) );
	}

	/**
	 * Players without a squad number were excluded because the query used
	 * meta_key => wpcm_number, which drops posts without that meta row.
	 * Expected: numbered players first (by number), then unnumbered (by name).
	 */
	public function test_player_list_unnumbered_players_shown_ordered_last() {
		$this->player( 'Num Ten', array( 'wpcm_number' => '10' ) );
		$this->player( 'Zed Player' );  // wpcm_number row left as empty string.
		$this->player( 'Num Two', array( 'wpcm_number' => '2' ) );
		$abe = $this->player( 'Abe Player' );  // wpcm_number meta row deleted entirely.
		delete_post_meta( $abe, 'wpcm_number' );

		$html = $this->render( 'WPCM_Shortcode_Player_List', array( 'id' => $this->roster, 'columns' => 'name' ) );

		// All four players must appear.
		$this->assertStringContainsString( 'Num Ten', $this->text( $html ) );
		$this->assertStringContainsString( 'Zed Player', $this->text( $html ) );
		$this->assertStringContainsString( 'Num Two', $this->text( $html ) );
		$this->assertStringContainsString( 'Abe Player', $this->text( $html ) );

		// Numbered first (2, 10), then unnumbered alphabetically.
		$this->assertSame(
			array( 'Num Two', 'Num Ten', 'Abe Player', 'Zed Player' ),
			$this->order_of( $html, array( 'Num Ten', 'Zed Player', 'Num Two', 'Abe Player' ) )
		);
	}

	public function test_player_list_orders_by_name_and_stat() {
		$this->player( 'Charlie Player', array( 'wpcm_number' => '1' ), array( 'goals' => 5 ) );
		$this->player( 'Alpha Player', array( 'wpcm_number' => '2' ), array( 'goals' => 12 ) );
		$this->player( 'Bravo Player', array( 'wpcm_number' => '3' ), array( 'goals' => 0 ) );
		$names = array( 'Charlie Player', 'Alpha Player', 'Bravo Player' );

		$html = $this->render( 'WPCM_Shortcode_Player_List', array( 'id' => $this->roster, 'orderby' => 'name' ) );
		$this->assertSame( array( 'Alpha Player', 'Bravo Player', 'Charlie Player' ), $this->order_of( $html, $names ) );

		$html = $this->render( 'WPCM_Shortcode_Player_List', array(
			'id'      => $this->roster,
			'orderby' => 'goals',
			'order'   => 'DESC',
			'columns' => 'name,goals',
		) );
		$this->assertSame( array( 'Alpha Player', 'Charlie Player', 'Bravo Player' ), $this->order_of( $html, $names ) );
		$this->assertStringContainsString( '<td class="goals">', $html );
	}

	public function test_player_list_limit_and_columns() {
		$this->player( 'One Player', array( 'wpcm_number' => '1', 'wpcm_height' => '180cm' ) );
		$this->player( 'Two Player', array( 'wpcm_number' => '2' ) );
		$this->player( 'Three Player', array( 'wpcm_number' => '3' ) );

		$html = $this->render( 'WPCM_Shortcode_Player_List', array(
			'id'      => $this->roster,
			'limit'   => '2',
			'columns' => 'number, NAME,height,bogus',
			'title'   => 'Squad',
		) );

		$this->assertStringContainsString( 'One Player', $this->text( $html ) );
		$this->assertStringContainsString( 'Two Player', $this->text( $html ) );
		$this->assertStringNotContainsString( 'Three Player', $this->text( $html ) );
		$this->assertStringContainsString( '<th class="height">', $html );
		$this->assertStringContainsString( '180cm', $this->text( $html ) );
		$this->assertStringNotContainsString( 'bogus', $this->text( $html ) );
		$this->assertStringContainsString( '<h3>Squad</h3>', $html );
	}

	/**
	 * limit="-1" (the usual "no limit" value) was passed to array_slice() and dropped the last player.
	 */
	public function test_player_list_limit_minus_one_shows_everyone() {
		$this->player( 'First Player', array( 'wpcm_number' => '1' ) );
		$this->player( 'Last Player', array( 'wpcm_number' => '2' ) );

		$html = $this->render( 'WPCM_Shortcode_Player_List', array( 'id' => $this->roster, 'limit' => '-1', 'columns' => 'name' ) );

		$this->assertStringContainsString( 'Last Player', $this->text( $html ) );
	}

	public function test_player_list_position_filter_and_name_format() {
		$keeper   = $this->player( 'Gordon Banks', array( 'wpcm_number' => '1' ) );
		$defender = $this->player( 'Bobby Moore', array( 'wpcm_number' => '6' ) );
		$gk       = (int) wp_insert_term( 'Goalkeeper', 'wpcm_position' )['term_id'];
		wp_set_post_terms( $keeper, array( $gk ), 'wpcm_position' );
		wp_set_post_terms( $defender, array( (int) wp_insert_term( 'Defender', 'wpcm_position' )['term_id'] ), 'wpcm_position' );

		$html = $this->render( 'WPCM_Shortcode_Player_List', array(
			'id'          => $this->roster,
			'position'    => (string) $gk,
			'name_format' => 'initial',
			'columns'     => 'name,position',
		) );

		$this->assertStringContainsString( 'G.</span> <span class="last-name">Banks', $html );
		$this->assertStringNotContainsString( 'Moore', $this->text( $html ) );
		$this->assertStringContainsString( 'Goalkeeper', $html );
	}

	public function test_player_list_link_page() {
		$this->player( 'Linked Player' );
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );

		$html = $this->render( 'WPCM_Shortcode_Player_List', array(
			'id'       => $this->roster,
			'linkpage' => (string) $page,
			'linktext' => 'All of them',
		) );

		$this->assertStringContainsString( esc_url( get_page_link( $page ) ), $html );
		$this->assertStringContainsString( 'All of them', $html );
	}

	public function test_player_list_for_empty_roster_shows_nothing() {
		$this->player( 'Not On Roster' );
		$empty = $this->roster();

		$this->assertSame( '', trim( $this->render( 'WPCM_Shortcode_Player_List', array( 'id' => $empty ) ) ) );
	}

	/**
	 * The hometown column read an undefined $natl.
	 */
	public function test_player_list_hometown_column_shows_flag() {
		$this->player( 'Home Player', array( 'wpcm_hometown' => 'Lisbon', 'wpcm_natl' => 'pt' ) );

		$html = $this->render( 'WPCM_Shortcode_Player_List', array( 'id' => $this->roster, 'columns' => 'name,hometown' ) );

		$this->assertStringContainsString( 'flags/pt.png', $html );
		$this->assertStringContainsString( 'Lisbon', $html );
	}

	/**
	 * A player with no date of birth (eg imported without one) broke the list:
	 * get_age('') is a TypeError on PHP 8 and the dob column showed today's date.
	 */
	public function test_player_list_player_without_date_of_birth() {
		$this->player( 'Ageless Player', array( 'wpcm_dob' => '' ) );

		$html = $this->render( 'WPCM_Shortcode_Player_List', array( 'id' => $this->roster, 'columns' => 'name,age,dob' ) );

		$this->assertStringContainsString( 'Ageless Player', $this->text( $html ) );
		$this->assertStringNotContainsString( date_i18n( get_option( 'date_format' ) ), $html );
	}

	public function test_player_list_age_and_dob_columns() {
		$dob = gmdate( 'Y-m-d', strtotime( '-20 years -10 days' ) );
		$this->player( 'Young Player', array( 'wpcm_dob' => $dob ) );

		$html = $this->render( 'WPCM_Shortcode_Player_List', array( 'id' => $this->roster, 'columns' => 'name,age,dob' ) );

		$this->assertMatchesRegularExpression( '#<td class="age">\s*20\s*</td>#', $html );
		$this->assertStringContainsString( date_i18n( get_option( 'date_format' ), strtotime( $dob ) ), $html );
	}

	/**
	 * Average rating needs appearances, which were not loaded unless the
	 * appearances column was also shown.
	 */
	public function test_player_list_rating_column_without_appearances_column() {
		$this->player( 'Rated Player', array(), array( 'rating' => 30, 'appearances' => 4 ) );

		$html = $this->render( 'WPCM_Shortcode_Player_List', array( 'id' => $this->roster, 'columns' => 'name,rating' ) );

		$this->assertMatchesRegularExpression( '#<td class="rating">\s*7.50\s*</td>#', $html );
	}

	public function test_player_list_other_columns() {
		$id = $this->player( 'Full Player', array(
			'wpcm_number' => '8',
			'wpcm_natl'   => 'gb',
			'wpcm_weight' => '70kg',
		) );
		$html = $this->render( 'WPCM_Shortcode_Player_List', array(
			'id'      => $this->roster,
			'columns' => 'thumb,flag,number,weight,team,season,joined,subs,appearances',
		) );

		$this->assertStringContainsString( 'flags/gb.png', $html );
		$this->assertStringContainsString( '70kg', $html );
		$this->assertStringContainsString( get_term( $this->team )->name, $html );
		$this->assertStringContainsString( get_term( $this->season )->name, $html );
		$this->assertStringContainsString( 'wpclubmanager-placeholder', $html );
		$this->assertStringContainsString( esc_url( get_permalink( $id ) ), $html );
	}

	/**
	 * A roster with no season or team set read $seasons[0] on false.
	 */
	public function test_player_list_roster_without_season_or_team() {
		$roster = $this->roster( array(), array(), false );
		$id     = $this->player( 'Loose Player' );
		update_post_meta( $roster, '_wpcm_roster_players', maybe_serialize( array( (string) $id ) ) );

		$html = $this->render( 'WPCM_Shortcode_Player_List', array( 'id' => $roster, 'columns' => 'name,goals' ) );

		$this->assertStringContainsString( 'Loose Player', $this->text( $html ) );
	}

	public function test_player_list_uses_cache_and_widget_type_skips_it() {
		update_option( 'wpcm_disable_cache', 'no' );
		$this->player( 'Cached Player' );
		$atts = array( 'id' => $this->roster, 'columns' => 'name' );

		$first = $this->render( 'WPCM_Shortcode_Player_List', $atts );
		$this->assertStringContainsString( 'Cached Player', $this->text( $first ) );
		$this->assertSame( $first, get_transient( WPCM_Cache_Helper::create_plugin_transient_name( $atts, 'player_list' ) ) );

		$widget = $this->render( 'WPCM_Shortcode_Player_List', array_merge( $atts, array( 'type' => 'widget' ) ) );
		$this->assertStringNotContainsString( '<h3>', $widget, 'Widget output has no title.' );
	}

	// -----------------------------------------------------------------------
	// [player_list] in league mode.
	// -----------------------------------------------------------------------

	private function league_players( $club, $count ) {
		update_option( 'wpcm_mode', 'league' );
		$ids = array();
		for ( $i = 1; $i <= $count; $i++ ) {
			$ids[] = $this->player( 'League Player ' . $i, array(
				'wpcm_number'       => (string) $i,
				'_wpcm_player_club' => (string) $club,
			) );
		}
		return $ids;
	}

	/**
	 * With no limit, get_posts() fell back to its default of 5 players.
	 * The player list block always sends limit="".
	 */
	public function test_league_player_list_without_limit_shows_every_player() {
		$club = self::factory()->post->create( array( 'post_type' => 'wpcm_club' ) );
		$this->league_players( $club, 7 );

		$html = $this->render( 'WPCM_Shortcode_Player_List', array( 'id' => (string) $club, 'limit' => '', 'columns' => 'name' ) );

		$this->assertSame( 7, substr_count( $html, '<td class="name">' ) );
	}

	public function test_league_player_list_only_lists_the_clubs_players() {
		$club  = self::factory()->post->create( array( 'post_type' => 'wpcm_club' ) );
		$other = self::factory()->post->create( array( 'post_type' => 'wpcm_club' ) );
		$this->league_players( $club, 2 );
		$this->player( 'Other Club Player', array( '_wpcm_player_club' => (string) $other ) );

		$html = $this->render( 'WPCM_Shortcode_Player_List', array( 'id' => (string) $club, 'columns' => 'name' ) );

		$this->assertStringContainsString( 'League 1', $this->text( $html ), 'Full name format shows first and last word.' );
		$this->assertStringNotContainsString( 'Other Club Player', $this->text( $html ) );
	}

	/**
	 * League mode looked stats up under [club ID][-1], which never exists, so
	 * every stat column showed 0.
	 */
	public function test_league_player_list_shows_stats() {
		$club = self::factory()->post->create( array( 'post_type' => 'wpcm_club' ) );
		update_option( 'wpcm_mode', 'league' );
		$this->player( 'Scorer', array( '_wpcm_player_club' => (string) $club ), array( 'goals' => 7 ) );

		$html = $this->render( 'WPCM_Shortcode_Player_List', array( 'id' => (string) $club, 'columns' => 'name,goals' ) );

		$this->assertMatchesRegularExpression( '#<td class="goals">\s*7\s*</td>#', $html );
	}

	/**
	 * With a limit, league mode cut the list before sorting by a stat, so
	 * "top 2 scorers" were just the first 2 players found.
	 */
	public function test_league_player_list_limit_applies_after_stat_sort() {
		$club = self::factory()->post->create( array( 'post_type' => 'wpcm_club' ) );
		update_option( 'wpcm_mode', 'league' );
		$this->player( 'Low Scorer', array( '_wpcm_player_club' => (string) $club, 'wpcm_number' => '1' ), array( 'goals' => 1 ) );
		$this->player( 'Mid Scorer', array( '_wpcm_player_club' => (string) $club, 'wpcm_number' => '2' ), array( 'goals' => 5 ) );
		$this->player( 'Top Scorer', array( '_wpcm_player_club' => (string) $club, 'wpcm_number' => '3' ), array( 'goals' => 9 ) );

		$html = $this->render( 'WPCM_Shortcode_Player_List', array(
			'id'      => (string) $club,
			'columns' => 'name,goals',
			'orderby' => 'goals',
			'order'   => 'DESC',
			'limit'   => '2',
		) );

		$this->assertStringContainsString( 'Top Scorer', $this->text( $html ) );
		$this->assertStringContainsString( 'Mid Scorer', $this->text( $html ) );
		$this->assertStringNotContainsString( 'Low Scorer', $this->text( $html ) );
	}

	// -----------------------------------------------------------------------
	// [player_gallery].
	// -----------------------------------------------------------------------

	public function test_player_gallery_lists_roster_players_with_limit() {
		$this->player( 'Gallery One', array( 'wpcm_number' => '1' ) );
		$this->player( 'Gallery Two', array( 'wpcm_number' => '2' ) );
		$this->player( 'Gallery Three', array( 'wpcm_number' => '3' ) );

		$html = $this->render( 'WPCM_Shortcode_Player_Gallery', array( 'id' => $this->roster, 'limit' => '2', 'columns' => '4' ) );

		$this->assertStringContainsString( 'medium-block-grid-4', $html );
		$this->assertStringContainsString( 'Gallery One', $this->text( $html ) );
		$this->assertStringContainsString( 'Gallery Two', $this->text( $html ) );
		$this->assertStringNotContainsString( 'Gallery Three', $this->text( $html ) );
		$this->assertStringContainsString( '<h3>Players Gallery</h3>', $html );
	}

	public function test_player_gallery_orders_by_stat_and_shows_it() {
		$this->player( 'Few Goals', array( 'wpcm_number' => '1' ), array( 'goals' => 1 ) );
		$this->player( 'Many Goals', array( 'wpcm_number' => '2' ), array( 'goals' => 8 ) );

		$html = $this->render( 'WPCM_Shortcode_Player_Gallery', array( 'id' => $this->roster, 'orderby' => 'goals', 'order' => 'DESC' ) );

		$this->assertSame( array( 'Many Goals', 'Few Goals' ), $this->order_of( $html, array( 'Few Goals', 'Many Goals' ) ) );
		$this->assertMatchesRegularExpression( '#victory-player-module-stat">\s*8\s*</span>#', $html );
	}

	/**
	 * orderby="name" was ignored: the gallery always sorted by squad number.
	 */
	public function test_player_gallery_orders_by_name() {
		$this->player( 'Zed Player', array( 'wpcm_number' => '1' ) );
		$this->player( 'Abe Player', array( 'wpcm_number' => '2' ) );

		$html = $this->render( 'WPCM_Shortcode_Player_Gallery', array( 'id' => $this->roster, 'orderby' => 'name' ) );

		$this->assertSame( array( 'Abe Player', 'Zed Player' ), $this->order_of( $html, array( 'Zed Player', 'Abe Player' ) ) );
	}

	public function test_player_gallery_without_image_links() {
		$id   = $this->player( 'Plain Player' );
		$html = $this->render( 'WPCM_Shortcode_Player_Gallery', array( 'id' => $this->roster, 'linkimage' => 'no' ) );

		$this->assertStringContainsString( 'Plain Player', $this->text( $html ) );
		$this->assertStringNotContainsString( esc_url( get_permalink( $id ) ), $html );
	}

	/**
	 * With caching on, type="widget" skipped creating the transient name but
	 * still saved the transient, reading an undefined variable.
	 */
	public function test_player_gallery_widget_type_with_cache_enabled() {
		update_option( 'wpcm_disable_cache', 'no' );
		$this->player( 'Widget Player' );

		$html = $this->render( 'WPCM_Shortcode_Player_Gallery', array( 'id' => $this->roster, 'type' => 'widget' ) );

		$this->assertStringContainsString( 'Widget Player', $this->text( $html ) );
		$this->assertStringNotContainsString( '<h3>', $html );
	}

	public function test_player_gallery_empty_roster() {
		$this->assertSame( '', trim( $this->render( 'WPCM_Shortcode_Player_Gallery', array( 'id' => $this->roster() ) ) ) );
	}

	/**
	 * Players without a squad number were excluded from the gallery because
	 * the query used meta_key => wpcm_number, which WP_Query treats as an
	 * INNER JOIN (posts without the meta are dropped).
	 * Expected: numbered players first (by number), then unnumbered (by name).
	 */
	public function test_player_gallery_unnumbered_players_shown_ordered_last() {
		$this->player( 'Num Ten', array( 'wpcm_number' => '10' ) );
		$this->player( 'Zed Player' );  // wpcm_number row left as empty string.
		$this->player( 'Num Two', array( 'wpcm_number' => '2' ) );
		$abe = $this->player( 'Abe Player' );  // wpcm_number meta row deleted entirely.
		delete_post_meta( $abe, 'wpcm_number' );

		$html = $this->render( 'WPCM_Shortcode_Player_Gallery', array( 'id' => $this->roster ) );

		// All four players must appear.
		$this->assertStringContainsString( 'Num Ten', $this->text( $html ) );
		$this->assertStringContainsString( 'Zed Player', $this->text( $html ) );
		$this->assertStringContainsString( 'Num Two', $this->text( $html ) );
		$this->assertStringContainsString( 'Abe Player', $this->text( $html ) );

		// Numbered players first (2, 10), then unnumbered alphabetically (Abe, Zed).
		$this->assertSame(
			array( 'Num Two', 'Num Ten', 'Abe Player', 'Zed Player' ),
			$this->order_of( $html, array( 'Num Ten', 'Zed Player', 'Num Two', 'Abe Player' ) )
		);
	}

	/**
	 * DESC order reverses the numbered section but unnumbered still sort by name.
	 */
	public function test_player_gallery_number_order_desc() {
		$this->player( 'Num One', array( 'wpcm_number' => '1' ) );
		$this->player( 'No Number', );
		$this->player( 'Num Three', array( 'wpcm_number' => '3' ) );

		$html = $this->render( 'WPCM_Shortcode_Player_Gallery', array( 'id' => $this->roster, 'order' => 'DESC' ) );

		$this->assertSame(
			array( 'Num Three', 'Num One', 'No Number' ),
			$this->order_of( $html, array( 'Num One', 'No Number', 'Num Three' ) )
		);
	}

	/**
	 * In league mode there are no rosters, so the gallery must fall back to
	 * querying players by their club meta.
	 */
	public function test_player_gallery_league_mode_shows_club_players() {
		update_option( 'wpcm_mode', 'league' );
		$club  = self::factory()->post->create( array( 'post_type' => 'wpcm_club' ) );
		$other = self::factory()->post->create( array( 'post_type' => 'wpcm_club' ) );

		$a = self::factory()->post->create( array( 'post_type' => 'wpcm_player', 'post_title' => 'League Alpha', 'post_status' => 'publish' ) );
		$b = self::factory()->post->create( array( 'post_type' => 'wpcm_player', 'post_title' => 'League Bravo', 'post_status' => 'publish' ) );
		$c = self::factory()->post->create( array( 'post_type' => 'wpcm_player', 'post_title' => 'Outside Player', 'post_status' => 'publish' ) );
		update_post_meta( $a, '_wpcm_player_club', (string) $club );
		update_post_meta( $a, 'wpcm_number', '1' );
		update_post_meta( $b, '_wpcm_player_club', (string) $club );
		update_post_meta( $c, '_wpcm_player_club', (string) $other );

		$html = $this->render( 'WPCM_Shortcode_Player_Gallery', array( 'id' => (string) $club ) );

		$this->assertStringContainsString( 'League Alpha', $this->text( $html ) );
		$this->assertStringContainsString( 'League Bravo', $this->text( $html ) );
		$this->assertStringNotContainsString( 'Outside Player', $this->text( $html ) );
	}

	// -----------------------------------------------------------------------
	// [staff_list] and [staff_gallery].
	// -----------------------------------------------------------------------

	public function test_staff_list_columns() {
		$this->staff( 'Alex Ferguson', array(
			'_wpcm_staff_email' => 'alex@example.com',
			'_wpcm_staff_phone' => '0161',
			'wpcm_natl'         => 'gb',
		) );

		$html = $this->render( 'WPCM_Shortcode_Staff_List', array(
			'id'      => $this->roster,
			'columns' => 'flag,name,job,email,phone,joined,thumb',
		) );

		$this->assertStringContainsString( 'Alex Ferguson', $this->text( $html ) );
		$this->assertStringContainsString( 'mailto:alex@example.com', $html );
		$this->assertStringContainsString( '0161', $html );
		$this->assertStringContainsString( 'flags/gb.png', $html );
		$this->assertStringContainsString( '<h3 class="wpcm-sc-title">Staff</h3>', $html );
	}

	/**
	 * The limit attribute was overwritten with -1 whenever any column was shown.
	 */
	public function test_staff_list_limit() {
		$this->staff( 'Coach A' );
		$this->staff( 'Coach B' );
		$this->staff( 'Coach C' );

		$html = $this->render( 'WPCM_Shortcode_Staff_List', array( 'id' => $this->roster, 'limit' => '2', 'columns' => 'name' ) );

		$this->assertSame( 2, substr_count( $html, '<td class="name">' ) );
	}

	public function test_staff_list_job_filter_and_order() {
		$coach  = (int) wp_insert_term( 'Coach', 'wpcm_jobs' )['term_id'];
		$physio = (int) wp_insert_term( 'Physio', 'wpcm_jobs' )['term_id'];
		$a      = $this->staff( 'Alpha Coach' );
		$b      = $this->staff( 'Bravo Coach' );
		$c      = $this->staff( 'Charlie Physio' );
		wp_set_post_terms( $a, array( $coach ), 'wpcm_jobs' );
		wp_set_post_terms( $b, array( $coach ), 'wpcm_jobs' );
		wp_set_post_terms( $c, array( $physio ), 'wpcm_jobs' );

		$html = $this->render( 'WPCM_Shortcode_Staff_List', array(
			'id'      => $this->roster,
			'job'     => (string) $coach,
			'orderby' => 'title',
			'order'   => 'DESC',
			'columns' => 'name,job',
		) );

		$this->assertStringNotContainsString( 'Charlie Physio', $this->text( $html ) );
		$this->assertSame( array( 'Bravo Coach', 'Alpha Coach' ), $this->order_of( $html, array( 'Alpha Coach', 'Bravo Coach' ) ) );
	}

	/**
	 * The block sends every attribute, including title. A leftover check sorted
	 * by array_key_exists( $orderby, $atts ), which then reversed DESC order
	 * when orderby was "title".
	 */
	public function test_staff_list_desc_order_with_title_attribute() {
		$this->staff( 'Alpha Coach' );
		$this->staff( 'Bravo Coach' );

		$html = $this->render( 'WPCM_Shortcode_Staff_List', array(
			'id'      => $this->roster,
			'title'   => 'Our staff',
			'orderby' => 'title',
			'order'   => 'DESC',
			'columns' => 'name',
		) );

		$this->assertSame( array( 'Bravo Coach', 'Alpha Coach' ), $this->order_of( $html, array( 'Alpha Coach', 'Bravo Coach' ) ) );
	}

	public function test_staff_list_member_without_date_of_birth() {
		$this->staff( 'No Birthday', array( 'wpcm_dob' => '' ) );

		$html = $this->render( 'WPCM_Shortcode_Staff_List', array( 'id' => $this->roster ) );

		$this->assertStringContainsString( 'No Birthday', $this->text( $html ) );
	}

	public function test_staff_list_empty_roster() {
		$this->staff( 'Not Listed' );
		$this->assertSame( '', trim( $this->render( 'WPCM_Shortcode_Staff_List', array( 'id' => $this->roster() ) ) ) );
	}

	/**
	 * $position was checked but never defined in the staff gallery.
	 */
	public function test_staff_gallery_lists_staff() {
		$this->staff( 'Gallery Coach' );
		$this->staff( 'Gallery Physio' );

		$html = $this->render( 'WPCM_Shortcode_Staff_Gallery', array( 'id' => $this->roster, 'limit' => '1' ) );

		$this->assertSame( 1, substr_count( $html, 'wpcm-staff-gallery-li' ) );
		$this->assertStringContainsString( '<h3>Staff Gallery</h3>', $html );
	}

	public function test_staff_gallery_widget_type_with_cache_enabled() {
		update_option( 'wpcm_disable_cache', 'no' );
		$this->staff( 'Widget Coach' );

		$html = $this->render( 'WPCM_Shortcode_Staff_Gallery', array( 'id' => $this->roster, 'type' => 'widget' ) );

		$this->assertStringContainsString( 'Widget Coach', $this->text( $html ) );
	}

	public function test_staff_gallery_job_filter() {
		$coach = (int) wp_insert_term( 'Head Coach', 'wpcm_jobs' )['term_id'];
		$a     = $this->staff( 'Filtered In' );
		$this->staff( 'Filtered Out' );
		wp_set_post_terms( $a, array( $coach ), 'wpcm_jobs' );

		$html = $this->render( 'WPCM_Shortcode_Staff_Gallery', array( 'id' => $this->roster, 'jobs' => (string) $coach ) );

		$this->assertStringContainsString( 'Filtered In', $this->text( $html ) );
		$this->assertStringNotContainsString( 'Filtered Out', $this->text( $html ) );
	}

	// -----------------------------------------------------------------------
	// Legacy [wpcm_players] and [wpcm_staff].
	// -----------------------------------------------------------------------

	public function test_legacy_players_by_team_and_season() {
		$this->player( 'Legacy One', array( 'wpcm_number' => '1', 'wpcm_hometown' => 'Porto', 'wpcm_natl' => 'pt' ), array( 'goals' => 2 ) );
		$other = self::factory()->post->create( array(
			'post_type'   => 'wpcm_player',
			'post_title'  => 'Other Team Player',
			'post_status' => 'publish',
		) );
		update_post_meta( $other, 'wpcm_number', '2' );

		$html = $this->render( 'WPCM_Shortcode_Players', array(
			'team'   => (string) $this->team,
			'season' => (string) $this->season,
			'stats'  => 'number,name,goals,hometown',
		) );

		$this->assertStringContainsString( 'Legacy One', $this->text( $html ) );
		$this->assertStringNotContainsString( 'Other Team Player', $this->text( $html ) );
		$this->assertMatchesRegularExpression( '#<td class="goals">\s*2\s*</td>#', $html );
		$this->assertStringContainsString( 'flags/pt.png', $html );
	}

	public function test_legacy_staff_list() {
		$id = $this->staff( 'Legacy Coach', array( 'wpcm_dob' => '1970-01-01' ) );
		wp_set_post_terms( $id, array( $this->team ), 'wpcm_team' );

		$html = $this->render( 'WPCM_Shortcode_Staff', array( 'team' => (string) $this->team, 'stats' => 'name,age' ) );

		$this->assertStringContainsString( 'Legacy Coach', $this->text( $html ) );
	}
}

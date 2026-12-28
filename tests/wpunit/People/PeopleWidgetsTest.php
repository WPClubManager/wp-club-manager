<?php
/**
 * Tests for the birthdays, players and sponsors widgets.
 */
class PeopleWidgetsTest extends WPCMTestCase {

	/** @var array */
	private $args = array(
		'before_widget' => '<div class="w">',
		'after_widget'  => '</div>',
		'before_title'  => '<h2>',
		'after_title'   => '</h2>',
		'widget_id'     => 'people-test-1',
	);

	/** @var int */
	private $roster;

	public function _setUp() {
		parent::_setUp();
		update_option( 'wpcm_mode', 'club' );
		update_option( 'wpcm_disable_cache', 'yes' );
		wp_cache_delete( 'wpcm_birthdays', 'widget' );
		$this->roster = self::factory()->post->create( array( 'post_type' => 'wpcm_roster' ) );
	}

	public function _tearDown() {
		delete_option( 'wpcm_disable_cache' );
		update_option( 'timezone_string', '' );
		update_option( 'gmt_offset', 0 );
		wp_cache_delete( 'wpcm_birthdays', 'widget' );
		parent::_tearDown();
	}

	/**
	 * Add a player or staff member with a date of birth to the test roster.
	 *
	 * @param string $dob   Date of birth.
	 * @param string $title Name.
	 * @param string $type  Post type.
	 * @return int
	 */
	private function person( $dob, $title = 'Birthday Person', $type = 'wpcm_player' ) {
		$id = self::factory()->post->create( array(
			'post_type'   => $type,
			'post_title'  => $title,
			'post_status' => 'publish',
		) );
		update_post_meta( $id, 'wpcm_dob', $dob );
		$key    = 'wpcm_player' === $type ? '_wpcm_roster_players' : '_wpcm_roster_staff';
		$list   = array_filter( (array) maybe_unserialize( get_post_meta( $this->roster, $key, true ) ) );
		$list[] = $id;
		update_post_meta( $this->roster, $key, maybe_serialize( array_values( $list ) ) );
		return $id;
	}

	/**
	 * Birthdays widget with a fixed "now".
	 *
	 * @param string $now Date and time, UTC.
	 * @return WPCM_Birthdays_Widget
	 */
	private function birthdays_widget( $now ) {
		$widget        = new class() extends WPCM_Birthdays_Widget {
			/** @var int */
			public $fixed_now = 0;

			protected function now() {
				return $this->fixed_now;
			}
		};
		$widget->fixed_now = strtotime( $now . ' UTC' );
		return $widget;
	}

	private function image( $parent ) {
		return self::factory()->attachment->create_object( array(
			'file'           => 'people-photo-' . $parent . '.jpg',
			'post_parent'    => $parent,
			'post_mime_type' => 'image/jpeg',
		) );
	}

	private function instance( $extra = array() ) {
		return array_merge( array(
			'id'            => $this->roster,
			'include_staff' => 1,
			'date'          => '+4 weeks',
		), $extra );
	}

	// -----------------------------------------------------------------------
	// Birthdays: date window.
	// -----------------------------------------------------------------------

	public function test_birthdays_inside_window_sorted_by_date() {
		$later = $this->person( '1990-07-20', 'Later' );
		$soon  = $this->person( '1985-07-05', 'Soon' );
		$this->person( '1990-09-01', 'Outside' );
		$this->person( '1990-06-30', 'Passed' );

		$posts = $this->birthdays_widget( '2026-07-01 12:00:00' )->get_birthdays( $this->args, $this->instance() );

		$this->assertSame( array( $soon => '07-05', $later => '07-20' ), $posts );
	}

	public function test_birthday_today_is_included() {
		$id    = $this->person( '2000-07-01' );
		$posts = $this->birthdays_widget( '2026-07-01 08:00:00' )->get_birthdays( $this->args, $this->instance( array( 'date' => 'today' ) ) );

		$this->assertSame( array( $id => '07-01' ), $posts );
	}

	/**
	 * Dates were compared as "m-d" strings, so a range crossing New Year
	 * ("12-20" to "01-17") matched nobody, emptying the widget every December.
	 */
	public function test_birthdays_window_crossing_new_year() {
		$december = $this->person( '1990-12-28', 'December' );
		$january  = $this->person( '1992-01-05', 'January' );
		$this->person( '1990-02-01', 'February' );

		$posts = $this->birthdays_widget( '2026-12-20 12:00:00' )->get_birthdays( $this->args, $this->instance() );

		$this->assertSame( array( $december => '12-28', $january => '01-05' ), $posts );
	}

	public function test_leap_day_birthday_in_leap_and_common_years() {
		$id = $this->person( '2000-02-29' );

		$posts = $this->birthdays_widget( '2028-02-25 12:00:00' )->get_birthdays( $this->args, $this->instance( array( 'date' => '+1 week' ) ) );
		$this->assertSame( array( $id => '02-29' ), $posts );

		$posts = $this->birthdays_widget( '2027-03-01 12:00:00' )->get_birthdays( $this->args, $this->instance( array( 'date' => 'today' ) ) );
		$this->assertSame( array( $id => '03-01' ), $posts, 'In a common year the birthday falls on 1 March.' );
	}

	/**
	 * "Today" was worked out in UTC, so in UTC+10 a birthday only appeared from 10am.
	 */
	public function test_birthdays_use_site_timezone() {
		update_option( 'timezone_string', 'Australia/Sydney' );
		$id = $this->person( '1995-07-02' );

		// 1 July 20:00 UTC is already 2 July in Sydney.
		$posts = $this->birthdays_widget( '2026-07-01 20:00:00' )->get_birthdays( $this->args, $this->instance( array( 'date' => 'today' ) ) );

		$this->assertSame( array( $id => '07-02' ), $posts );
	}

	public function test_birthdays_staff_included_or_excluded() {
		$player = $this->person( '1990-07-03', 'Player' );
		$staff  = $this->person( '1970-07-04', 'Coach', 'wpcm_staff' );
		$widget = $this->birthdays_widget( '2026-07-01 12:00:00' );

		$this->assertSame( array( $player => '07-03', $staff => '07-04' ), $widget->get_birthdays( $this->args, $this->instance() ) );
		$this->assertSame( array( $player => '07-03' ), $widget->get_birthdays( $this->args, $this->instance( array( 'include_staff' => '' ) ) ) );
	}

	public function test_birthdays_ignore_missing_or_malformed_dates() {
		$this->person( '' );
		$this->person( 'not a date' );
		$this->assertNull( $this->birthdays_widget( '2026-07-01 12:00:00' )->get_birthdays( $this->args, $this->instance() ) );
	}

	public function test_birthdays_only_for_roster_members() {
		$this->person( '1990-07-03' );
		$other = self::factory()->post->create( array( 'post_type' => 'wpcm_player' ) );
		update_post_meta( $other, 'wpcm_dob', '1990-07-03' );

		$posts = $this->birthdays_widget( '2026-07-01 12:00:00' )->get_birthdays( $this->args, $this->instance() );
		$this->assertArrayNotHasKey( $other, $posts );
		$this->assertCount( 1, $posts );
	}

	// -----------------------------------------------------------------------
	// Birthdays: output.
	// -----------------------------------------------------------------------

	public function test_birthdays_widget_output_for_today_and_upcoming() {
		$today_dob = ( (int) wp_date( 'Y' ) - 30 ) . wp_date( '-m-d' );
		$today     = $this->person( $today_dob, 'Today Person' );
		$thumb     = $this->image( $today );
		set_post_thumbnail( $today, $thumb );

		ob_start();
		( new WPCM_Birthdays_Widget() )->widget( $this->args, $this->instance( array( 'title' => 'Birthdays', 'date' => 'today' ) ) );
		$html = ob_get_clean();

		$this->assertStringContainsString( '<h2>Birthdays</h2>', $html );
		$this->assertStringContainsString( 'Happy Birthday!', $html );
		$this->assertStringContainsString( 'Today Person', $html );
		$this->assertMatchesRegularExpression( '#<span>30</span>#', $html );
		$this->assertStringContainsString( 'people-photo-' . $today . '.jpg', $html, "The person's own photo is shown." );
	}

	public function test_birthdays_widget_shows_upcoming_age_and_date() {
		$next = strtotime( '+3 days' );
		$dob  = ( (int) wp_date( 'Y', $next ) - 25 ) . wp_date( '-m-d', $next );
		$this->person( $dob, 'Upcoming Person' );

		ob_start();
		( new WPCM_Birthdays_Widget() )->widget( $this->args, $this->instance( array( 'date' => '+1 week' ) ) );
		$html = ob_get_clean();

		$this->assertStringNotContainsString( 'Happy Birthday!', $html );
		$this->assertStringContainsString( 'Upcoming Person', $html );
		$this->assertMatchesRegularExpression( '#<span>25</span>#', $html );
		$this->assertStringContainsString( date_i18n( 'F j', strtotime( $dob ) ), $html );
	}

	public function test_birthdays_widget_hides_age_and_renders_nothing_without_birthdays() {
		ob_start();
		( new WPCM_Birthdays_Widget() )->widget( $this->args, $this->instance() );
		$this->assertSame( '', ob_get_clean() );

		$this->person( ( (int) wp_date( 'Y' ) - 30 ) . wp_date( '-m-d' ), 'No Age' );
		ob_start();
		( new WPCM_Birthdays_Widget() )->widget( $this->args, $this->instance( array( 'date' => 'today', 'show_age' => '' ) ) );
		$html = ob_get_clean();
		$this->assertMatchesRegularExpression( '#No Age <span></span>#', $html );
	}

	/**
	 * The template passed an undefined $post to wpcm_get_player_thumbnail(),
	 * so every entry showed the current page's image or the placeholder.
	 */
	public function test_birthdays_template_uses_each_persons_photo() {
		$id    = $this->person( '1990-01-01', 'Photo Person' );
		$thumb = $this->image( $id );
		set_post_thumbnail( $id, $thumb );

		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$GLOBALS['post'] = get_post( $page );

		ob_start();
		wpclubmanager_get_template( 'content-widget-birthdays.php', array(
			'posts'    => array( $id => '01-01' ),
			'show_age' => 0,
		) );
		$html = ob_get_clean();
		unset( $GLOBALS['post'] );

		$this->assertStringNotContainsString( 'wpclubmanager-placeholder', $html );
		$this->assertStringContainsString( 'people-photo-' . $id . '.jpg', $html );
	}

	// -----------------------------------------------------------------------
	// Players widget.
	// -----------------------------------------------------------------------

	/**
	 * The default link text was copied from the standings widget.
	 */
	public function test_players_widget_default_link_text() {
		$widget = new WPCM_Players_Widget();
		$this->assertSame( 'View all players', $widget->settings['linktext']['std'] );
	}

	/**
	 * Settings were pasted into a shortcode string unescaped, so a title
	 * with a double quote cut the attribute list short.
	 */
	public function test_players_widget_title_with_quotes() {
		$season = (int) wp_insert_term( 'S ' . uniqid(), 'wpcm_season' )['term_id'];
		wp_set_post_terms( $this->roster, array( $season ), 'wpcm_season' );
		$player = self::factory()->post->create( array(
			'post_type'   => 'wpcm_player',
			'post_title'  => 'Quoted Player',
			'post_status' => 'publish',
		) );
		update_post_meta( $player, 'wpcm_number', '3' );
		update_post_meta( $this->roster, '_wpcm_roster_players', maybe_serialize( array( (string) $player ) ) );

		$captured = null;
		$filter   = function ( $output, $tag, $attr ) use ( &$captured ) {
			if ( 'player_list' === $tag ) {
				$captured = $attr;
			}
			return $output;
		};
		add_filter( 'pre_do_shortcode_tag', $filter, 10, 3 );

		ob_start();
		( new WPCM_Players_Widget() )->widget( $this->args, array(
			'title'    => 'The "A" Team',
			'id'       => $this->roster,
			'limit'    => 3,
			'columns'  => 'name',
			'linktext' => 'See [all]',
		) );
		$html = ob_get_clean();
		remove_filter( 'pre_do_shortcode_tag', $filter, 10 );

		$this->assertSame( 'name', $captured['columns'] );
		$this->assertSame( '3', $captured['limit'] );
		$this->assertSame( 'widget', $captured['type'] );
		$this->assertStringContainsString( 'Quoted', $html );
	}

	// -----------------------------------------------------------------------
	// Sponsors widget.
	// -----------------------------------------------------------------------

	/**
	 * esc_html() turned ' target="_blank"' into ' target=&quot;_blank&quot;'.
	 */
	public function test_sponsors_widget_new_window_link() {
		$sponsor = self::factory()->post->create( array( 'post_type' => 'wpcm_sponsor' ) );
		update_post_meta( $sponsor, 'wpcm_link_url', 'https://sponsor.example.com' );
		update_post_meta( $sponsor, 'wpcm_link_nw', '1' );

		ob_start();
		( new WPCM_Sponsors_Widget() )->widget( $this->args, array( 'title' => 'Sponsor', 'id' => $sponsor ) );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'href="https://sponsor.example.com"', $html );
		$this->assertStringContainsString( 'target="_blank"', $html );
		$this->assertStringNotContainsString( '&quot;', $html );
	}

	public function test_sponsors_widget_same_window_link() {
		$sponsor = self::factory()->post->create( array( 'post_type' => 'wpcm_sponsor' ) );
		update_post_meta( $sponsor, 'wpcm_link_url', 'https://sponsor.example.com' );

		ob_start();
		( new WPCM_Sponsors_Widget() )->widget( $this->args, array( 'title' => '', 'id' => $sponsor ) );
		$html = ob_get_clean();

		$this->assertStringNotContainsString( 'target=', $html );
	}

	/**
	 * A widget saved without choosing a sponsor read an undefined index.
	 */
	public function test_sponsors_widget_without_sponsor_outputs_nothing() {
		ob_start();
		( new WPCM_Sponsors_Widget() )->widget( $this->args, array( 'title' => 'Sponsor' ) );
		$this->assertSame( '', ob_get_clean() );
	}
}

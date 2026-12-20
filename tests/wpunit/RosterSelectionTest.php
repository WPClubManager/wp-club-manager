<?php
/**
 * A roster with nobody selected must not list every player or staff member.
 *
 * WP_Query ignores an empty post__in, so an empty roster used to show all
 * staff in [staff_list].
 *
 * @see https://github.com/WPClubManager/wp-club-manager/issues/138
 */
class RosterSelectionTest extends WPCMTestCase {

	/**
	 * @var int
	 */
	private $roster_id;

	/**
	 * @var int[]
	 */
	private $staff_ids = array();

	public function _setUp() {
		parent::_setUp();

		update_option( 'wpcm_disable_cache', 'yes' );

		$this->roster_id = self::factory()->post->create( array(
			'post_type'   => 'wpcm_roster',
			'post_title'  => 'Empty Roster',
			'post_status' => 'publish',
		) );

		foreach ( array( 'Alphacoach', 'Bravocoach' ) as $name ) {
			$this->staff_ids[] = self::factory()->post->create( array(
				'post_type'   => 'wpcm_staff',
				'post_title'  => $name,
				'post_status' => 'publish',
			) );
		}
	}

	public function _tearDown() {
		delete_option( 'wpcm_disable_cache' );
		parent::_tearDown();
	}

	public function test_empty_selection_matches_no_posts() {
		update_post_meta( $this->roster_id, '_wpcm_roster_staff', maybe_serialize( array() ) );

		$this->assertSame( array( 0 ), wpcm_get_roster_post_ids( $this->roster_id, '_wpcm_roster_staff' ) );
	}

	public function test_missing_meta_matches_no_posts() {
		$this->assertSame( array( 0 ), wpcm_get_roster_post_ids( $this->roster_id, '_wpcm_roster_players' ) );
	}

	public function test_selection_returns_integer_ids() {
		update_post_meta( $this->roster_id, '_wpcm_roster_staff', maybe_serialize( array( (string) $this->staff_ids[1] ) ) );

		$this->assertSame( array( $this->staff_ids[1] ), wpcm_get_roster_post_ids( $this->roster_id, '_wpcm_roster_staff' ) );
	}

	public function test_staff_list_for_empty_roster_shows_no_staff() {
		update_post_meta( $this->roster_id, '_wpcm_roster_staff', maybe_serialize( array() ) );

		$output = do_shortcode( '[staff_list id="' . $this->roster_id . '" columns="name"]' );

		$this->assertStringNotContainsString( 'Alphacoach', $output );
		$this->assertStringNotContainsString( 'Bravocoach', $output );
	}

	public function test_staff_list_shows_only_selected_staff() {
		update_post_meta( $this->roster_id, '_wpcm_roster_staff', maybe_serialize( array( $this->staff_ids[0] ) ) );

		$output = do_shortcode( '[staff_list id="' . $this->roster_id . '" columns="name"]' );

		$this->assertStringContainsString( 'Alphacoach', $output );
		$this->assertStringNotContainsString( 'Bravocoach', $output );
	}

	public function test_birthdays_widget_for_empty_roster_returns_nothing() {
		update_post_meta( $this->roster_id, '_wpcm_roster_players', maybe_serialize( array() ) );
		update_post_meta( $this->roster_id, '_wpcm_roster_staff', maybe_serialize( array() ) );
		update_post_meta( $this->staff_ids[0], 'wpcm_dob', gmdate( 'Y-m-d', strtotime( '-30 years' ) ) );

		$this->assertTrue( class_exists( 'WPCM_Birthdays_Widget' ) );

		$widget = new WPCM_Birthdays_Widget();

		$this->assertEmpty( $widget->get_birthdays( array(), array( 'id' => $this->roster_id ) ) );
	}
}

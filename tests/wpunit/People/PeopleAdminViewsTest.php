<?php
/**
 * Quick edit views, the user profile fields, the player, staff and club
 * meta box screens and the single player, staff and club templates.
 */
class PeopleAdminViewsTest extends WPCMTestCase {

	public function _setUp() {
		parent::_setUp();
		update_option( 'wpcm_sport', 'soccer' );
		if ( ! class_exists( 'WPCM_Admin_Profile' ) ) {
			require_once WPCM()->plugin_path() . '/includes/admin/class-wpcm-admin-profile.php';
		}
		require_once WPCM()->plugin_path() . '/includes/admin/wpcm-meta-box-functions.php';
		// No live geocoding or map requests.
		update_option( 'wpcm_club_settings_venue', 'no' );
		add_filter( 'pre_http_request', array( $this, 'block_http' ) );
	}

	public function block_http() {
		return new WP_Error( 'blocked', 'No HTTP in tests' );
	}

	public function _tearDown() {
		remove_filter( 'pre_http_request', array( $this, 'block_http' ) );
		$_POST = array();
		wp_set_current_user( 0 );
		update_option( 'wpcm_mode', 'club' );
		$GLOBALS['post']      = null;
		$GLOBALS['thepostid'] = null;
		wp_reset_postdata();
		parent::_tearDown();
	}

	private function post( $type, $title = 'Test', $args = array() ) {
		return self::factory()->post->create( array_merge( array(
			'post_type'   => $type,
			'post_title'  => $title,
			'post_status' => 'publish',
		), $args ) );
	}

	/**
	 * Render a template file with $post set up as on a single page.
	 *
	 * @param string $file Template path relative to templates/.
	 * @param int    $id   Post ID.
	 * @return string
	 */
	private function render_template( $file, $id ) {
		global $post;
		$post = get_post( $id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $post );
		ob_start();
		include WPCM()->plugin_path() . '/templates/' . $file;
		return ob_get_clean();
	}

	private function text( $html ) {
		return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $html ) ) );
	}

	// -----------------------------------------------------------------------
	// Quick edit club select.
	// -----------------------------------------------------------------------

	private function quick_edit( $type ) {
		update_option( 'wpcm_mode', 'league' );
		$positions = array();
		$jobs      = array();
		$clubs     = get_pages( array( 'post_type' => 'wpcm_club' ) );
		ob_start();
		include WPCM()->plugin_path() . '/includes/admin/views/html-quick-edit-' . $type . '.php';
		return ob_get_clean();
	}

	public function quick_edit_types() {
		return array(
			'player' => array( 'player', '_wpcm_player_club' ),
			'staff'  => array( 'staff', '_wpcm_staff_club' ),
		);
	}

	/**
	 * The list table's inline data holds the club ID and quick-edit.js
	 * selects the option with that value, so options must be IDs.
	 *
	 * @dataProvider quick_edit_types
	 */
	public function test_quick_edit_club_options_use_club_ids( $type, $field ) {
		$club = $this->post( 'wpcm_club', 'Rovers FC' );

		$html = $this->quick_edit( $type );

		$this->assertStringContainsString( 'name="' . $field . '"', $html );
		$this->assertStringContainsString( '<option value="' . $club . '">Rovers FC</option>', $html );
		$this->assertStringNotContainsString( 'value="rovers-fc"', $html, 'The slug is not what _wpcm_*_club stores.' );
	}

	/**
	 * Without an empty option the first club is preselected for anyone with
	 * no club, and quick edit saves it.
	 *
	 * @dataProvider quick_edit_types
	 */
	public function test_quick_edit_club_select_starts_with_none( $type, $field ) {
		$this->post( 'wpcm_club', 'Alpha FC' );

		$html = $this->quick_edit( $type );

		$this->assertMatchesRegularExpression( '/name="' . $field . '"[^>]*>\s*<option value="">None<\/option>/', $html );
	}

	public function test_quick_edit_has_no_club_select_in_club_mode() {
		$this->post( 'wpcm_club', 'Alpha FC' );
		$positions = array();
		$clubs     = get_pages( array( 'post_type' => 'wpcm_club' ) );
		ob_start();
		include WPCM()->plugin_path() . '/includes/admin/views/html-quick-edit-player.php';
		$html = ob_get_clean();

		$this->assertStringNotContainsString( '_wpcm_player_club', $html );
	}

	// -----------------------------------------------------------------------
	// User profile fields.
	// -----------------------------------------------------------------------

	public function test_profile_fields_saved_by_club_manager() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$user  = self::factory()->user->create( array( 'role' => 'player' ) );
		$_POST = wp_slash( array(
			'players_phone'    => '01234 567890',
			'twitter_username' => "o'neill<script>",
		) );

		( new WPCM_Admin_Profile() )->save_user_meta_fields( $user );

		$this->assertSame( '01234 567890', get_user_meta( $user, 'players_phone', true ) );
		$this->assertSame( "o'neill", get_user_meta( $user, 'twitter_username', true ), 'Unslashed and cleaned.' );
	}

	public function test_profile_fields_not_posted_are_left_alone() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$user = self::factory()->user->create( array( 'role' => 'player' ) );
		update_user_meta( $user, 'players_phone', '999' );
		$_POST = array( 'twitter_username' => 'wpcm' );

		( new WPCM_Admin_Profile() )->save_user_meta_fields( $user );

		$this->assertSame( '999', get_user_meta( $user, 'players_phone', true ) );
		$this->assertSame( 'wpcm', get_user_meta( $user, 'twitter_username', true ) );
	}

	/**
	 * The fields are hidden from users without manage_wpclubmanager, but the
	 * save handler wrote whatever was posted, so a player could set them on
	 * their own profile with a crafted request.
	 */
	public function test_profile_fields_not_saved_for_users_who_cannot_see_them() {
		$player = self::factory()->user->create( array( 'role' => 'player' ) );
		wp_set_current_user( $player );
		$_POST = array( 'players_phone' => 'spoofed' );

		( new WPCM_Admin_Profile() )->save_user_meta_fields( $player );

		$this->assertSame( '', get_user_meta( $player, 'players_phone', true ) );
	}

	public function test_profile_fields_only_rendered_for_club_managers() {
		$user = self::factory()->user->create_and_get( array( 'role' => 'player' ) );
		update_user_meta( $user->ID, 'players_phone', '0800 "quoted"' );
		$profile = new WPCM_Admin_Profile();

		wp_set_current_user( $user->ID );
		ob_start();
		$profile->add_user_meta_fields( $user );
		$this->assertSame( '', ob_get_clean() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		$profile->add_user_meta_fields( $user );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'name="players_phone"', $html );
		$this->assertStringContainsString( 'value="0800 &quot;quoted&quot;"', $html );
	}

	// -----------------------------------------------------------------------
	// Single staff template.
	// -----------------------------------------------------------------------

	/**
	 * The staff details meta box stores the birthplace as
	 * _wpcm_staff_hometown, but the template read wpcm_hometown.
	 */
	public function test_staff_profile_shows_birthplace_saved_by_meta_box() {
		update_option( 'wpcm_staff_profile_show_hometown', 'yes' );
		update_option( 'wpcm_staff_profile_show_nationality', 'no' );
		$staff = $this->post( 'wpcm_staff', 'Coach' );
		update_post_meta( $staff, '_wpcm_staff_hometown', 'Galway' );

		$html = $this->render_template( 'content-single-staff.php', $staff );

		$this->assertStringContainsString( 'Galway', $html );
	}

	public function test_staff_hometown_falls_back_to_old_key() {
		$staff = $this->post( 'wpcm_staff', 'Coach' );
		update_post_meta( $staff, 'wpcm_hometown', 'Sligo' );
		$this->assertSame( 'Sligo', wpcm_get_staff_hometown( $staff ) );

		update_post_meta( $staff, '_wpcm_staff_hometown', 'Galway' );
		$this->assertSame( 'Galway', wpcm_get_staff_hometown( $staff ) );

		$this->assertSame( '', wpcm_get_staff_hometown( $this->post( 'wpcm_staff' ) ) );
	}

	/**
	 * With no date of birth the birthday row showed today's date and the age
	 * row threw a TypeError in get_age() on PHP 8.
	 */
	public function test_staff_profile_without_dob_shows_no_date_or_age() {
		update_option( 'wpcm_staff_profile_show_dob', 'yes' );
		update_option( 'wpcm_staff_profile_show_age', 'yes' );
		$staff = $this->post( 'wpcm_staff', 'Coach' );

		$html = $this->render_template( 'content-single-staff.php', $staff );

		$this->assertMatchesRegularExpression( '/Birthday\s*<\/th>\s*<td>\s*<\/td>/', $html, 'Not today\'s date.' );
		$this->assertMatchesRegularExpression( '/Age\s*<\/th>\s*<td>\s*<\/td>/', $html );
	}

	public function test_staff_profile_with_dob_shows_date_and_age() {
		update_option( 'wpcm_staff_profile_show_dob', 'yes' );
		update_option( 'wpcm_staff_profile_show_age', 'yes' );
		$staff = $this->post( 'wpcm_staff', 'Coach' );
		update_post_meta( $staff, 'wpcm_dob', '1980-06-15' );

		$html = $this->render_template( 'content-single-staff.php', $staff );

		$this->assertStringContainsString( date_i18n( get_option( 'date_format' ), strtotime( '1980-06-15' ) ), $html );
		$this->assertStringContainsString( (string) get_age( '1980-06-15' ), $html );
	}

	// -----------------------------------------------------------------------
	// Single player meta template.
	// -----------------------------------------------------------------------

	public function test_player_meta_without_dob_shows_no_date_or_age() {
		update_option( 'wpcm_player_profile_show_dob', 'yes' );
		update_option( 'wpcm_player_profile_show_age', 'yes' );
		$player = $this->post( 'wpcm_player', 'No Birthday' );

		$html = $this->render_template( 'single-player/meta.php', $player );

		$this->assertMatchesRegularExpression( '/Date of Birth\s*<\/th>\s*<td>\s*<\/td>/', $html, 'Not today\'s date.' );
		$this->assertMatchesRegularExpression( '/Age\s*<\/th>\s*<td>\s*<\/td>/', $html );
	}

	public function test_player_meta_with_dob_shows_age() {
		update_option( 'wpcm_player_profile_show_age', 'yes' );
		$player = $this->post( 'wpcm_player', 'Has Birthday' );
		update_post_meta( $player, 'wpcm_dob', '2000-01-01' );

		$html = $this->render_template( 'single-player/meta.php', $player );

		$this->assertStringContainsString( (string) get_age( '2000-01-01' ), $html );
	}

	// -----------------------------------------------------------------------
	// Single club template.
	// -----------------------------------------------------------------------

	/**
	 * A club without a venue made the template read offsets on false, which
	 * PHP 8 reports as warnings on every club page.
	 */
	public function test_club_without_venue_renders_without_warnings() {
		$club = $this->post( 'wpcm_club', 'Homeless FC' );
		update_post_meta( $club, '_wpcm_club_formed', '1901' );

		$html = $this->render_template( 'content-single-club.php', $club );

		$this->assertStringContainsString( '1901', $html );
		$this->assertStringNotContainsString( 'Ground', $html );
	}

	/**
	 * nl2br() ran before esc_html(), so the page showed literal "<br />".
	 */
	public function test_club_honours_and_address_line_breaks_render() {
		$club  = $this->post( 'wpcm_club', 'Honours FC' );
		$venue = wp_insert_term( 'Park ' . uniqid(), 'wpcm_venue' );
		update_option( 'taxonomy_term_' . $venue['term_id'], array(
			'wpcm_address'  => "1 High St\nTown",
			'wpcm_capacity' => '5000',
		) );
		wp_set_object_terms( $club, array( (int) $venue['term_id'] ), 'wpcm_venue' );
		update_post_meta( $club, '_wpcm_club_honours', "League 1990\nCup <b>1995</b>" );

		$html = $this->render_template( 'content-single-club.php', $club );

		$this->assertStringNotContainsString( '&lt;br /&gt;', $html );
		$this->assertStringContainsString( "League 1990<br />\nCup &lt;b&gt;1995&lt;/b&gt;", $html, 'Line breaks kept, markup still escaped.' );
		$this->assertStringContainsString( "1 High St<br />\nTown", $html );
		$this->assertStringContainsString( '5000', $html );
	}

	// -----------------------------------------------------------------------
	// Meta box screens.
	// -----------------------------------------------------------------------

	private function meta_box( $class, $id ) {
		global $post, $thepostid;
		$post      = get_post( $id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$thepostid = $id; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		ob_start();
		$class::output( $post );
		return ob_get_clean();
	}

	public function test_player_details_box_shows_saved_values() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$player = $this->post( 'wpcm_player', 'Jo Bloggs' );
		update_post_meta( $player, '_wpcm_firstname', 'Jo' );
		update_post_meta( $player, 'wpcm_number', '9' );
		update_post_meta( $player, 'wpcm_dob', '1999-09-09' );

		$html = $this->meta_box( 'WPCM_Meta_Box_Player_Details', $player );

		$this->assertStringContainsString( 'wpclubmanager_meta_nonce', $html );
		$this->assertMatchesRegularExpression( '/name="_wpcm_firstname"[^>]*value="Jo"|value="Jo"[^>]*name="_wpcm_firstname"/', $html );
		$this->assertStringContainsString( '1999-09-09', $html );
	}

	public function test_staff_details_box_shows_saved_values() {
		$staff = $this->post( 'wpcm_staff', 'Coach' );
		update_post_meta( $staff, '_wpcm_staff_hometown', 'Galway' );
		update_post_meta( $staff, '_wpcm_staff_email', 'coach@example.com' );

		$html = $this->meta_box( 'WPCM_Meta_Box_Staff_Details', $staff );

		$this->assertStringContainsString( 'Galway', $html );
		$this->assertStringContainsString( 'coach@example.com', $html );
	}

	public function test_club_details_box_shows_saved_values() {
		$club = $this->post( 'wpcm_club', 'Club' );
		update_post_meta( $club, '_wpcm_club_formed', '1888' );
		update_post_meta( $club, '_wpcm_club_honours', 'Cup 1900' );

		$html = $this->meta_box( 'WPCM_Meta_Box_Club_Details', $club );

		$this->assertStringContainsString( '1888', $html );
		$this->assertStringContainsString( 'Cup 1900', $html );
	}

	public function test_sponsor_box_shows_url_and_new_window() {
		$sponsor = $this->post( 'wpcm_sponsor', 'Sponsor' );
		update_post_meta( $sponsor, 'wpcm_link_url', 'https://example.com/' );
		update_post_meta( $sponsor, 'wpcm_link_nw', '1' );

		$html = $this->meta_box( 'WPCM_Meta_Box_Sponsor_Url', $sponsor );

		$this->assertStringContainsString( 'https://example.com/', $html );
		$this->assertMatchesRegularExpression( '/name="wpcm_link_nw"[^>]*checked|checked[^>]*name="wpcm_link_nw"/', $html );
	}

	public function test_roster_boxes_render_submitted_markers() {
		$roster = $this->post( 'wpcm_roster', 'Roster' );

		$this->assertStringContainsString( 'wpcm_roster_players_submitted', $this->meta_box( 'WPCM_Meta_Box_Roster_Players', $roster ) );
		$this->assertStringContainsString( 'wpcm_roster_staff_submitted', $this->meta_box( 'WPCM_Meta_Box_Roster_Staff', $roster ) );
	}

	/**
	 * Every people meta box renders for a brand new post with no meta,
	 * which is what the Add New screen does.
	 */
	public function test_every_people_meta_box_renders_for_empty_post() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$boxes = array(
			'wpcm_player' => array( 'WPCM_Meta_Box_Player_Details', 'WPCM_Meta_Box_Player_Display', 'WPCM_Meta_Box_Player_Roster', 'WPCM_Meta_Box_Player_Stats', 'WPCM_Meta_Box_Player_Users' ),
			'wpcm_staff'  => array( 'WPCM_Meta_Box_Staff_Details', 'WPCM_Meta_Box_Staff_Roster' ),
			'wpcm_club'   => array( 'WPCM_Meta_Box_Club_Details', 'WPCM_Meta_Box_Club_Parent', 'WPCM_Meta_Box_Club_Players', 'WPCM_Meta_Box_Club_Staff' ),
			'wpcm_roster' => array( 'WPCM_Meta_Box_Roster_Details', 'WPCM_Meta_Box_Roster_Players', 'WPCM_Meta_Box_Roster_Staff' ),
			'wpcm_sponsor' => array( 'WPCM_Meta_Box_Sponsor_Url' ),
		);

		foreach ( $boxes as $type => $classes ) {
			$id = $this->post( $type, 'New', array( 'post_status' => 'auto-draft' ) );
			foreach ( $classes as $class ) {
				$html = $this->meta_box( $class, $id );
				$this->assertIsString( $html, $class );
			}
		}
	}
}

<?php
/**
 * WPCM_Admin_Setup_Wizard step handlers and views.
 *
 * setup_wizard() ends with exit after rendering, so views are rendered through their
 * own methods and handlers are driven through setup_wizard() up to their redirect.
 */

require_once __DIR__ . '/AdminTestHelpers.php';

class AdminSetupWizardTest extends WPCMTestCase {

	use AdminTestHelpersTrait;

	public function _setUp() {
		parent::_setUp();
		$this->admin_set_up();
		$this->load_admin_functions();
		$this->login_as( 'administrator' );
		require_once WPCM()->plugin_path() . '/includes/admin/class-wpcm-admin-setup-wizard.php';
		$this->remove_instance_hooks( 'WPCM_Admin_Setup_Wizard' );
		$this->catch_redirects();
	}

	public function _tearDown() {
		$this->admin_tear_down();
		parent::_tearDown();
	}

	/**
	 * Post a wizard step and return the redirect.
	 */
	private function submit_step( $step, array $data ) {
		$this->set_get(
			array(
				'page' => 'wpcm-setup',
				'step' => $step,
			)
		);
		$this->set_post(
			array_merge(
				array(
					'save_step' => 'Save',
					'_wpnonce'  => wp_create_nonce( 'wpcm-setup' ),
				),
				$data
			)
		);

		$wizard = new WPCM_Admin_Setup_Wizard();
		list( , $caught ) = $this->run_capturing( array( $wizard, 'setup_wizard' ) );

		$this->assertInstanceOf( AdminRedirectException::class, $caught, 'Each handler ends with a redirect.' );

		return $caught->location;
	}

	private function find_post( $type, $title ) {
		$posts = get_posts(
			array(
				'post_type'   => $type,
				'title'       => $title,
				'post_status' => 'any',
				'numberposts' => 1,
			)
		);

		return $posts ? $posts[0] : null;
	}

	public function test_wizard_does_nothing_on_other_pages() {
		$this->set_get( array( 'page' => 'something-else' ) );
		$wizard = new WPCM_Admin_Setup_Wizard();

		ob_start();
		$wizard->setup_wizard();
		$this->assertSame( '', ob_get_clean() );
	}

	public function test_general_step_saves_valid_sport_and_country() {
		update_option( 'wpcm_sport', 'soccer' );

		$location = $this->submit_step(
			'general',
			array(
				'club_location' => 'GB',
				'club_sport'    => 'rugby',
			)
		);

		$this->assertSame( 'rugby', get_option( 'wpcm_sport' ) );
		$this->assertSame( 'GB', get_option( 'wpcm_default_country' ) );
		$this->assertNotEmpty( get_option( 'wpcm_standings_columns_display' ) );
		$this->assertStringContainsString( 'step=club', $location );
	}

	public function test_general_step_switches_on_match_stats_for_the_sport() {
		update_option( 'wpcm_sport', 'soccer' );
		$keys = array_keys( WPCM()->sports->rugby['stats_labels'] );
		foreach ( $keys as $key ) {
			delete_option( 'wpcm_match_show_stats_' . $key );
		}

		$this->submit_step( 'general', array( 'club_sport' => 'rugby' ) );

		$this->assertContains( 't', $keys );
		foreach ( $keys as $key ) {
			$this->assertSame( 'yes', get_option( 'wpcm_match_show_stats_' . $key ), $key );
		}
	}

	public function test_general_step_ignores_unknown_sport() {
		update_option( 'wpcm_sport', 'soccer' );

		// Any posted string was stored and passed to configure_sport( null ).
		$this->submit_step( 'general', array( 'club_sport' => 'quidditch<script>' ) );

		$this->assertSame( 'soccer', get_option( 'wpcm_sport' ) );
	}

	public function test_general_step_needs_nonce() {
		$this->catch_wp_die();
		$this->set_get(
			array(
				'page' => 'wpcm-setup',
				'step' => 'general',
			)
		);
		$this->set_post(
			array(
				'save_step'  => 'Save',
				'_wpnonce'   => 'bad',
				'club_sport' => 'rugby',
			)
		);
		update_option( 'wpcm_sport', 'soccer' );

		$wizard = new WPCM_Admin_Setup_Wizard();
		list( , $caught ) = $this->run_capturing( array( $wizard, 'setup_wizard' ) );

		$this->assertInstanceOf( AdminDieException::class, $caught );
		$this->assertSame( 'soccer', get_option( 'wpcm_sport' ) );
	}

	public function test_club_step_creates_club_terms_table_and_roster() {
		$location = $this->submit_step(
			'club',
			array(
				'default_club'   => 'Admin Wizard FC',
				'setup_comp'     => 'Admin Wizard League',
				'setup_season'   => 'Admin 2030',
				'setup_opponent' => 'Admin Rivals',
			)
		);

		$club     = $this->find_post( 'wpcm_club', 'Admin Wizard FC' );
		$opponent = $this->find_post( 'wpcm_club', 'Admin Rivals' );
		$season   = get_term_by( 'name', 'Admin 2030', 'wpcm_season' );
		$comp     = get_term_by( 'name', 'Admin Wizard League', 'wpcm_comp' );
		$team     = get_term_by( 'name', 'First Team', 'wpcm_team' );

		$this->assertEquals( $club->ID, get_option( 'wpcm_default_club' ) );
		// update_term_meta() was passed the wp_insert_term() array, so positions never stuck.
		$this->assertEquals( 1, get_term_meta( $season->term_id, 'tax_position', true ) );
		$this->assertEquals( 1, get_term_meta( $comp->term_id, 'tax_position', true ) );

		$table = $this->find_post( 'wpcm_table', 'Admin Wizard League -- Admin 2030' );
		$this->assertNotNull( $table );
		$this->assertSame( array( $season->term_id ), wp_get_object_terms( $table->ID, 'wpcm_season', array( 'fields' => 'ids' ) ) );
		$this->assertSame( array( $comp->term_id ), wp_get_object_terms( $table->ID, 'wpcm_comp', array( 'fields' => 'ids' ) ) );
		$this->assertSame( array( $team->term_id ), wp_get_object_terms( $table->ID, 'wpcm_team', array( 'fields' => 'ids' ) ) );
		$clubs = maybe_unserialize( maybe_unserialize( get_post_meta( $table->ID, '_wpcm_table_clubs', true ) ) );
		$this->assertSame( array( $club->ID, $opponent->ID ), array_map( 'intval', $clubs ) );

		$roster = $this->find_post( 'wpcm_roster', 'First Team -- Admin 2030' );
		$this->assertNotNull( $roster );
		$this->assertStringContainsString( 'step=venue', $location );
	}

	public function test_club_step_without_season_makes_no_table() {
		// Empty season/competition fields used to raise "undefined variable" warnings and
		// create a table titled " -- " with null terms.
		$this->submit_step(
			'club',
			array(
				'default_club'   => 'Admin Lonely FC',
				'setup_comp'     => '',
				'setup_season'   => '',
				'setup_opponent' => '',
			)
		);

		$this->assertNotNull( $this->find_post( 'wpcm_club', 'Admin Lonely FC' ) );
		$this->assertNull( $this->find_post( 'wpcm_table', ' -- ' ) );
		$this->assertSame( array(), get_posts( array( 'post_type' => 'wpcm_table', 'post_status' => 'any' ) ) );
	}

	public function test_club_step_without_opponent_stores_only_default_club() {
		$this->submit_step(
			'club',
			array(
				'default_club' => 'Admin Solo FC',
				'setup_comp'   => 'Admin Solo League',
				'setup_season' => 'Admin 2031',
			)
		);

		$club  = $this->find_post( 'wpcm_club', 'Admin Solo FC' );
		$table = $this->find_post( 'wpcm_table', 'Admin Solo League -- Admin 2031' );
		$clubs = maybe_unserialize( maybe_unserialize( get_post_meta( $table->ID, '_wpcm_table_clubs', true ) ) );

		// A null opponent used to be stored in the table's club list.
		$this->assertSame( array( $club->ID ), array_map( 'intval', $clubs ) );
	}

	public function test_club_step_reuses_existing_season() {
		$existing = self::factory()->term->create(
			array(
				'taxonomy' => 'wpcm_season',
				'name'     => 'Admin 2032',
			)
		);

		$this->submit_step(
			'club',
			array(
				'default_club' => 'Admin Reuse FC',
				'setup_comp'   => 'Admin Reuse League',
				'setup_season' => 'Admin 2032',
			)
		);

		$table = $this->find_post( 'wpcm_table', 'Admin Reuse League -- Admin 2032' );
		$this->assertSame( array( $existing ), wp_get_object_terms( $table->ID, 'wpcm_season', array( 'fields' => 'ids' ) ) );
	}

	public function test_venue_step_saves_venue_meta_and_links_club() {
		$club = self::factory()->post->create( array( 'post_type' => 'wpcm_club' ) );
		update_option( 'wpcm_default_club', $club );

		$location = $this->submit_step(
			'venue',
			array(
				'setup_home' => 'Admin Park',
				'term_meta'  => array(
					'wpcm_address'   => '1 Park Road<script>',
					'wpcm_latitude'  => '51.1',
					'wpcm_longitude' => '-1.2',
				),
			)
		);

		$venue = get_term_by( 'name', 'Admin Park', 'wpcm_venue' );
		$meta  = get_option( 'taxonomy_term_' . $venue->term_id );
		$this->assertSame( '1 Park Road', $meta['wpcm_address'] );
		$this->assertSame( '51.1', $meta['wpcm_latitude'] );
		$this->assertSame( array( $venue->term_id ), wp_get_object_terms( $club, 'wpcm_venue', array( 'fields' => 'ids' ) ) );
		$this->assertStringContainsString( 'step=next_steps', $location );
	}

	public function test_venue_step_with_existing_venue_name() {
		$club     = self::factory()->post->create( array( 'post_type' => 'wpcm_club' ) );
		$existing = self::factory()->term->create(
			array(
				'taxonomy' => 'wpcm_venue',
				'name'     => 'Admin Existing Ground',
			)
		);
		update_option( 'wpcm_default_club', $club );

		// wp_insert_term() returned a WP_Error that was used as an array: a fatal error.
		$this->submit_step( 'venue', array( 'setup_home' => 'Admin Existing Ground' ) );

		$this->assertSame( array( $existing ), wp_get_object_terms( $club, 'wpcm_venue', array( 'fields' => 'ids' ) ) );
	}

	public function test_insert_term_helper() {
		$id = WPCM_Admin_Setup_Wizard::insert_term( 'Admin Helper Season', 'wpcm_season' );
		$this->assertGreaterThan( 0, $id );
		$this->assertEquals( 1, get_term_meta( $id, 'tax_position', true ) );

		$this->assertSame( $id, WPCM_Admin_Setup_Wizard::insert_term( 'Admin Helper Season', 'wpcm_season' ) );
		$this->assertSame( 0, WPCM_Admin_Setup_Wizard::insert_term( '', 'wpcm_season' ) );
	}

	public function test_step_views_render() {
		$wizard = new WPCM_Admin_Setup_Wizard();
		$steps  = new ReflectionProperty( 'WPCM_Admin_Setup_Wizard', 'steps' );
		$steps->setAccessible( true );
		$step = new ReflectionProperty( 'WPCM_Admin_Setup_Wizard', 'step' );
		$step->setAccessible( true );

		$all = array();
		foreach ( array( 'introduction', 'general', 'club', 'venue', 'next_steps' ) as $key ) {
			$all[ $key ] = array(
				'name'    => ucfirst( $key ),
				'view'    => '',
				'handler' => '',
			);
		}
		$steps->setValue( $wizard, $all );

		ob_start();
		$step->setValue( $wizard, 'introduction' );
		$wizard->wpcm_setup_introduction();
		$step->setValue( $wizard, 'general' );
		$wizard->wpcm_setup_general();
		$step->setValue( $wizard, 'club' );
		$wizard->wpcm_setup_club();
		$step->setValue( $wizard, 'venue' );
		$wizard->wpcm_setup_venue();
		$wizard->setup_wizard_steps();
		$step->setValue( $wizard, 'next_steps' );
		$wizard->wpcm_setup_ready();
		$wizard->setup_wizard_footer();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'name="club_sport"', $html );
		$this->assertStringContainsString( 'name="setup_season"', $html );
		$this->assertStringContainsString( 'name="setup_home"', $html );
		$this->assertStringContainsString( 'wpcm-return-to-dashboard', $html );
		$this->assertSame( 3, substr_count( $html, 'name="_wpnonce"' ) );
	}

	public function test_location_picker_script_path_exists() {
		$this->set_get(
			array(
				'page' => 'wpcm-setup',
				'step' => 'club',
			)
		);
		$this->set_post(
			array(
				'save_step'    => 'Save',
				'_wpnonce'     => wp_create_nonce( 'wpcm-setup' ),
				'default_club' => '',
			)
		);
		$wizard = new WPCM_Admin_Setup_Wizard();
		$this->run_capturing( array( $wizard, 'setup_wizard' ) );

		$src  = wp_scripts()->registered['jquery-locationpicker']->src;
		$path = WPCM()->plugin_path() . str_replace( WPCM()->plugin_url(), '', $src );

		// It pointed at assets/js/locationpicker.jquery.js, which does not exist.
		$this->assertFileExists( $path );
	}

	public function test_google_maps_loads_the_places_library_the_location_picker_needs() {
		$this->set_get(
			array(
				'page' => 'wpcm-setup',
				'step' => 'club',
			)
		);
		$this->set_post(
			array(
				'save_step'    => 'Save',
				'_wpnonce'     => wp_create_nonce( 'wpcm-setup' ),
				'default_club' => '',
			)
		);
		update_option( 'wpcm_google_map_api', 'test-key' );
		wp_deregister_script( 'google-maps' );
		$wizard = new WPCM_Admin_Setup_Wizard();
		$this->run_capturing( array( $wizard, 'setup_wizard' ) );

		// The picker calls google.maps.places.Autocomplete, which throws without libraries=places.
		$query = wp_parse_url( wp_scripts()->registered['google-maps']->src, PHP_URL_QUERY );
		parse_str( (string) $query, $args );
		$this->assertSame( 'places', $args['libraries'] ?? '' );
		$this->assertSame( 'test-key', $args['key'] ?? '' );
	}
}

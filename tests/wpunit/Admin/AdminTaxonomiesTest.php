<?php
/**
 * WPCM_Admin_Taxonomies (term fields, term meta, ordering on create) and
 * WPCM_Taxonomy_Order (sorting and the AJAX reorder handler).
 */

require_once __DIR__ . '/AdminTestHelpers.php';

class AdminTaxonomiesTest extends WPCMTestCase {

	use AdminTestHelpersTrait;

	/** @var WPCM_Admin_Taxonomies */
	private $tax;

	public function _setUp() {
		parent::_setUp();
		$this->admin_set_up();
		$this->load_admin_functions();
		require_once WPCM()->plugin_path() . '/includes/admin/class-wpcm-admin-taxonomies.php';
		$this->remove_instance_hooks( 'WPCM_Admin_Taxonomies' );
		$this->tax = new WPCM_Admin_Taxonomies();
	}

	public function _tearDown() {
		$this->admin_tear_down();
		parent::_tearDown();
	}

	private function term( $taxonomy, $name ) {
		return self::factory()->term->create(
			array(
				'taxonomy' => $taxonomy,
				'name'     => $name,
			)
		);
	}

	private function position( $term_id ) {
		return get_term_meta( $term_id, 'tax_position', true );
	}

	// ---------------------------------------------------------------------
	// New terms go to the top
	// ---------------------------------------------------------------------

	public function test_new_season_goes_to_top_and_others_move_down() {
		$old = $this->term( 'wpcm_season', 'Admin 2019' );
		update_term_meta( $old, 'tax_position', 1 );

		$new = $this->term( 'wpcm_season', 'Admin 2020' );

		$this->assertEquals( 1, $this->position( $new ) );
		$this->assertEquals( 2, $this->position( $old ) );
	}

	public function test_move_to_top_handles_terms_without_position() {
		$old = $this->term( 'wpcm_position', 'Admin Keeper' );
		delete_term_meta( $old, 'tax_position' );

		// '' + 1 used to throw "Unsupported operand types" on PHP 8.
		$new = $this->term( 'wpcm_position', 'Admin Striker' );

		$this->assertEquals( 1, $this->position( $new ) );
		$this->assertEquals( 1, $this->position( $old ) );
	}

	public function test_new_job_goes_to_top() {
		$this->term( 'wpcm_jobs', 'Admin Coach' );
		$new = $this->term( 'wpcm_jobs', 'Admin Physio' );
		$this->assertEquals( 1, $this->position( $new ) );
	}

	public function test_new_competition_reorders_competitions_not_seasons() {
		$season = $this->term( 'wpcm_season', 'Admin Season' );
		update_term_meta( $season, 'tax_position', 5 );
		$old_comp = $this->term( 'wpcm_comp', 'Admin Cup' );
		update_term_meta( $old_comp, 'tax_position', 1 );

		$new_comp = $this->term( 'wpcm_comp', 'Admin League' );

		// Creating a competition used to reorder the seasons (copy-paste bug).
		$this->assertEquals( 5, $this->position( $season ) );
		$this->assertEquals( 1, $this->position( $new_comp ) );
		$this->assertEquals( 2, $this->position( $old_comp ) );
	}

	public function test_editing_a_team_keeps_its_position() {
		$first  = $this->term( 'wpcm_team', 'Admin Firsts' );
		$second = $this->term( 'wpcm_team', 'Admin Seconds' );
		update_term_meta( $first, 'tax_position', 1 );
		update_term_meta( $second, 'tax_position', 2 );

		// Editing used to move the edited team to the top.
		wp_update_term( $second, 'wpcm_team', array( 'name' => 'Admin Reserves' ) );

		$this->assertEquals( 1, $this->position( $first ) );
		$this->assertEquals( 2, $this->position( $second ) );
	}

	// ---------------------------------------------------------------------
	// Term meta saving
	// ---------------------------------------------------------------------

	public function test_team_label_saved_sanitised_and_merged() {
		$team = $this->term( 'wpcm_team', 'Admin Team' );
		update_option( 'taxonomy_term_' . $team, array( 'other' => 'kept' ) );
		$this->set_post(
			array(
				'term_meta' => array(
					'wpcm_team_label' => '<b>U21</b>',
					'Bad Key!'        => 'x',
					'nested'          => array( 'no' ),
				),
			)
		);

		$this->tax->save_team_extra_fields( $team );

		$saved = get_option( 'taxonomy_term_' . $team );
		$this->assertSame( 'U21', $saved['wpcm_team_label'] );
		$this->assertSame( 'kept', $saved['other'] );
		$this->assertArrayHasKey( 'badkey', $saved );
		$this->assertArrayNotHasKey( 'nested', $saved );
	}

	public function test_comp_label_saved() {
		$comp = $this->term( 'wpcm_comp', 'Admin Comp' );
		$this->set_post( array( 'term_meta' => array( 'wpcm_comp_label' => 'AC' ) ) );

		$this->tax->save_comp_extra_fields( $comp );

		$saved = get_option( 'taxonomy_term_' . $comp );
		$this->assertSame( 'AC', $saved['wpcm_comp_label'] );
	}

	public function test_save_without_post_data_changes_nothing() {
		$comp = $this->term( 'wpcm_comp', 'Admin Comp 2' );
		update_option( 'taxonomy_term_' . $comp, array( 'wpcm_comp_label' => 'Keep' ) );

		$this->tax->save_comp_extra_fields( $comp );

		$this->assertSame( array( 'wpcm_comp_label' => 'Keep' ), get_option( 'taxonomy_term_' . $comp ) );
	}

	public function test_venue_fields_saved_with_google_maps() {
		update_option( 'wpcm_map_select', 'google' );
		update_option( 'wpcm_google_map_api', 'test-key' );
		$venue = $this->term( 'wpcm_venue', 'Admin Ground' );
		$this->set_post(
			array(
				'term_meta' => array(
					'wpcm_address'   => '1 High St',
					'wpcm_latitude'  => '51.5',
					'wpcm_longitude' => '-0.1',
					'wpcm_capacity'  => '5000',
				),
			)
		);

		$this->tax->save_venue_extra_fields( $venue );

		$saved = get_option( 'taxonomy_term_' . $venue );
		$this->assertSame( '1 High St', $saved['wpcm_address'] );
		$this->assertSame( '51.5', $saved['wpcm_latitude'] );
		$this->assertSame( '5000', $saved['wpcm_capacity'] );
	}

	// ---------------------------------------------------------------------
	// Form fields and columns
	// ---------------------------------------------------------------------

	public function test_venue_edit_screen_does_not_geocode_when_coordinates_stored() {
		update_option( 'wpcm_map_select', 'google' );
		$venue = $this->term( 'wpcm_venue', 'Admin Stored Venue' );
		update_option(
			'taxonomy_term_' . $venue,
			array(
				'wpcm_address'   => '1 High St',
				'wpcm_latitude'  => '51.5',
				'wpcm_longitude' => '-0.1',
			)
		);

		$requests = $this->stub_http( $this->http_json( array( 'status' => 'OK', 'results' => array() ) ) );

		ob_start();
		$this->tax->venue_edit_extra_fields( get_term( $venue ) );
		$html = ob_get_clean();

		$this->assertCount( 0, $requests, 'Edit screen must not geocode when coordinates are stored.' );
		$this->assertStringContainsString( 'value="51.5"', $html );
		$this->assertStringContainsString( 'value="1 High St"', $html );
	}

	public function test_venue_edit_screen_never_geocodes_even_without_coordinates() {
		update_option( 'wpcm_map_select', 'google' );
		$venue = $this->term( 'wpcm_venue', 'Admin No Coords Venue' );
		update_option(
			'taxonomy_term_' . $venue,
			array( 'wpcm_address' => '5 Test Road, Hull' )
		);

		$requests = $this->stub_http( $this->http_json( array( 'status' => 'OK', 'results' => array() ) ) );

		ob_start();
		$this->tax->venue_edit_extra_fields( get_term( $venue ) );
		ob_get_clean();

		$this->assertCount( 0, $requests, 'Edit screen must never geocode, even when no coordinates are stored.' );
	}

	// ---------------------------------------------------------------------
	// Geocode-on-save
	// ---------------------------------------------------------------------

	public function test_save_venue_with_google_geocodes_when_no_coordinates_submitted() {
		update_option( 'wpcm_map_select', 'google' );
		$venue    = $this->term( 'wpcm_venue', 'Admin Google Geocode Venue' );
		$requests = $this->stub_http(
			$this->http_json(
				array(
					'status'  => 'OK',
					'results' => array(
						array(
							'geometry' => array(
								'location' => array(
									'lat' => 53.74,
									'lng' => -0.33,
								),
							),
						),
					),
				)
			)
		);
		$this->set_post(
			array(
				'term_meta' => array(
					'wpcm_address'   => '1 Boothferry Road, Hull',
					'wpcm_latitude'  => '',
					'wpcm_longitude' => '',
					'wpcm_capacity'  => '25000',
				),
			)
		);

		$this->tax->save_venue_extra_fields( $venue );

		$saved = get_option( 'taxonomy_term_' . $venue );
		$this->assertCount( 1, $requests, 'Should geocode once when no coordinates are submitted.' );
		$this->assertEquals( 53.74, $saved['wpcm_latitude'] );
		$this->assertEquals( -0.33, $saved['wpcm_longitude'] );
	}

	public function test_save_venue_with_google_does_not_geocode_when_coordinates_submitted() {
		update_option( 'wpcm_map_select', 'google' );
		// With a key the location picker loads, so the submitted coordinates are the user's pin.
		update_option( 'wpcm_google_map_api', 'test-key' );
		$venue    = $this->term( 'wpcm_venue', 'Admin Google Picker Venue' );
		$requests = $this->stub_http( $this->http_json( array( 'status' => 'OK', 'results' => array() ) ) );
		$this->set_post(
			array(
				'term_meta' => array(
					'wpcm_address'   => '1 Boothferry Road, Hull',
					'wpcm_latitude'  => '53.74',
					'wpcm_longitude' => '-0.33',
					'wpcm_capacity'  => '25000',
				),
			)
		);

		$this->tax->save_venue_extra_fields( $venue );

		$saved = get_option( 'taxonomy_term_' . $venue );
		$this->assertCount( 0, $requests, 'Should not geocode when picker already supplied coordinates.' );
		$this->assertSame( '53.74', $saved['wpcm_latitude'] );
	}

	public function test_save_venue_with_google_geocodes_when_address_changed_and_coords_are_stale() {
		update_option( 'wpcm_map_select', 'google' );
		$venue = $this->term( 'wpcm_venue', 'Admin Google Stale Coords Venue' );
		update_option(
			'taxonomy_term_' . $venue,
			array(
				'wpcm_address'   => 'Old Road',
				'wpcm_latitude'  => '50.0',
				'wpcm_longitude' => '-1.0',
			)
		);
		$requests = $this->stub_http(
			$this->http_json(
				array(
					'status'  => 'OK',
					'results' => array(
						array(
							'geometry' => array(
								'location' => array(
									'lat' => 51.5,
									'lng' => -0.1,
								),
							),
						),
					),
				)
			)
		);
		$this->set_post(
			array(
				'term_meta' => array(
					'wpcm_address'   => 'New Road',
					'wpcm_latitude'  => '50.0',
					'wpcm_longitude' => '-1.0',
					'wpcm_capacity'  => '',
				),
			)
		);

		$this->tax->save_venue_extra_fields( $venue );

		$saved = get_option( 'taxonomy_term_' . $venue );
		$this->assertCount( 1, $requests, 'Should geocode when address changed but submitted coords match stored (picker was disabled).' );
		$this->assertEquals( 51.5, $saved['wpcm_latitude'] );
	}

	private function google_found( $lat, $lng ) {
		return $this->http_json(
			array(
				'status'  => 'OK',
				'results' => array(
					array(
						'geometry' => array(
							'location' => array(
								'lat' => $lat,
								'lng' => $lng,
							),
						),
					),
				),
			)
		);
	}

	/**
	 * Coordinates stored by the geocoder are floats, the submitted ones strings.
	 * A strict comparison never matched, so a second address change kept the old pin.
	 */
	public function test_save_venue_with_google_regeocodes_when_stored_coords_are_floats() {
		update_option( 'wpcm_map_select', 'google' );
		update_option( 'wpcm_google_map_api', 'test-key' );
		$venue = $this->term( 'wpcm_venue', 'Admin Google Float Coords Venue' );
		update_option(
			'taxonomy_term_' . $venue,
			array(
				'wpcm_address'   => 'Old Float Road',
				'wpcm_latitude'  => 50.25,
				'wpcm_longitude' => -1.5,
			)
		);
		$requests = $this->stub_http( $this->google_found( 51.5, -0.1 ) );

		$this->save_venue_form( $venue, 'New Float Road', '50.25', '-1.5', array( 'wpcm_address_typed' => '1' ) );

		$saved = get_option( 'taxonomy_term_' . $venue );
		$this->assertCount( 1, $requests );
		$this->assertEquals( 51.5, $saved['wpcm_latitude'] );
	}

	/**
	 * Without a key the picker doesn't load, and the add form is prefilled with
	 * another venue's coordinates. A new venue must not inherit them.
	 */
	public function test_new_venue_without_key_does_not_inherit_prefilled_coords() {
		update_option( 'wpcm_map_select', 'google' );
		delete_option( 'wpcm_google_map_api' );
		$venue    = $this->term( 'wpcm_venue', 'Admin Google No Key Venue' );
		$requests = $this->stub_http( $this->http_json( array( 'status' => 'REQUEST_DENIED' ) ) );
		$this->set_post(
			array(
				'term_meta' => array(
					'wpcm_address'   => '9 Nowhere Lane',
					'wpcm_latitude'  => '51.5386',
					'wpcm_longitude' => '-0.0166',
					'wpcm_capacity'  => '',
				),
			)
		);

		$this->tax->save_venue_extra_fields( $venue );

		$saved = get_option( 'taxonomy_term_' . $venue );
		$this->assertCount( 1, $requests );
		$this->assertSame( '9 Nowhere Lane', $saved['wpcm_address'] );
		$this->assertSame( '', $saved['wpcm_latitude'] );
		$this->assertSame( '', $saved['wpcm_longitude'] );
	}

	/**
	 * A failed lookup returns 0,0. That must never be stored.
	 */
	public function test_failed_geocode_never_stores_zero_coords() {
		update_option( 'wpcm_map_select', 'osm' );
		$venue = $this->term( 'wpcm_venue', 'Admin OSM Failed Venue' );
		update_option(
			'taxonomy_term_' . $venue,
			array(
				'wpcm_address'   => 'Old Lookup Road',
				'wpcm_latitude'  => '50.0',
				'wpcm_longitude' => '-1.0',
			)
		);
		$this->stub_http( $this->http_json( array() ) );
		$this->set_post(
			array(
				'term_meta' => array(
					'wpcm_address'   => 'Unfindable Road',
					'wpcm_latitude'  => '',
					'wpcm_longitude' => '',
					'wpcm_capacity'  => '',
				),
			)
		);

		$this->tax->save_venue_extra_fields( $venue );

		$saved = get_option( 'taxonomy_term_' . $venue );
		$this->assertSame( 'Unfindable Road', $saved['wpcm_address'] );
		$this->assertSame( '', $saved['wpcm_latitude'] );
		$this->assertSame( '', $saved['wpcm_longitude'] );
	}

	/**
	 * With a key, the picker rewrites the address field when the page loads, so saving an
	 * unrelated field can look like an address change. A failed lookup must keep the pin.
	 */
	public function test_failed_geocode_with_a_key_keeps_the_pin() {
		update_option( 'wpcm_map_select', 'google' );
		update_option( 'wpcm_google_map_api', 'test-key' );
		$venue = $this->term( 'wpcm_venue', 'Admin Google Kept Pin Venue' );
		update_option(
			'taxonomy_term_' . $venue,
			array(
				'wpcm_address'   => 'Boothferry Road, Hull',
				'wpcm_latitude'  => '53.74',
				'wpcm_longitude' => '-0.36',
			)
		);
		$this->stub_http( $this->http_json( array( 'status' => 'REQUEST_DENIED' ) ) );
		$this->set_post(
			array(
				'term_meta' => array(
					'wpcm_address'   => 'Boothferry Rd, Hull HU3 6HU, UK',
					'wpcm_latitude'  => '53.74',
					'wpcm_longitude' => '-0.36',
					'wpcm_capacity'  => '25000',
				),
			)
		);

		$this->tax->save_venue_extra_fields( $venue );

		$saved = get_option( 'taxonomy_term_' . $venue );
		$this->assertSame( '53.74', $saved['wpcm_latitude'] );
		$this->assertSame( '-0.36', $saved['wpcm_longitude'] );
	}

	/**
	 * The same rewritten address must not move the pin when the lookup would succeed.
	 */
	public function test_address_rewritten_by_the_picker_does_not_move_the_pin() {
		update_option( 'wpcm_map_select', 'google' );
		update_option( 'wpcm_google_map_api', 'test-key' );
		$venue = $this->term( 'wpcm_venue', 'Admin Google Rewritten Address Venue' );
		update_option(
			'taxonomy_term_' . $venue,
			array(
				'wpcm_address'   => 'Boothferry Road, Hull',
				'wpcm_latitude'  => 53.74,
				'wpcm_longitude' => -0.36,
			)
		);
		$requests = $this->stub_http( $this->google_found( 51.5, -0.1 ) );

		$this->save_venue_form( $venue, 'Boothferry Rd, Hull HU3 6HU, UK', '53.74', '-0.36', array( 'wpcm_address_typed' => '' ) );

		$saved = get_option( 'taxonomy_term_' . $venue );
		$this->assertCount( 0, $requests );
		$this->assertEquals( 53.74, $saved['wpcm_latitude'] );
		$this->assertEquals( -0.36, $saved['wpcm_longitude'] );
	}

	/**
	 * An address the user typed really is new. The picker doesn't move the pin for typed
	 * text, so a failed lookup must not store the old pin against it, and the next save retries.
	 */
	public function test_failed_geocode_with_a_key_clears_the_pin_for_a_typed_address() {
		update_option( 'wpcm_map_select', 'google' );
		update_option( 'wpcm_google_map_api', 'test-key' );
		$venue = $this->term( 'wpcm_venue', 'Admin Google Typed Venue' );
		update_option(
			'taxonomy_term_' . $venue,
			array(
				'wpcm_address'   => 'Old Road, Hull',
				'wpcm_latitude'  => '53.74',
				'wpcm_longitude' => '-0.36',
			)
		);
		$requests = $this->stub_http( $this->http_json( array( 'status' => 'REQUEST_DENIED' ) ) );

		$this->save_venue_form( $venue, 'New Road, Leeds', '53.74', '-0.36', array( 'wpcm_address_typed' => '1' ) );

		$saved = get_option( 'taxonomy_term_' . $venue );
		$this->assertCount( 1, $requests );
		$this->assertSame( 'New Road, Leeds', $saved['wpcm_address'] );
		$this->assertSame( '', $saved['wpcm_latitude'] );
		$this->assertSame( '', $saved['wpcm_longitude'] );
	}

	/**
	 * The same on the add form, where the unmoved pin belongs to the last added venue.
	 */
	public function test_new_venue_with_a_key_does_not_inherit_the_prefilled_pin() {
		update_option( 'wpcm_map_select', 'google' );
		update_option( 'wpcm_google_map_api', 'test-key' );
		$venue    = $this->term( 'wpcm_venue', 'Admin Google Typed New Venue' );
		$requests = $this->stub_http( $this->http_json( array( 'status' => 'REQUEST_DENIED' ) ) );

		$this->save_venue_form(
			$venue,
			'New Road, Leeds',
			'53.74',
			'-0.36',
			array(
				'wpcm_address_typed'      => '1',
				'wpcm_rendered_latitude'  => '53.74',
				'wpcm_rendered_longitude' => '-0.36',
			)
		);

		$saved = get_option( 'taxonomy_term_' . $venue );
		$this->assertCount( 1, $requests );
		$this->assertSame( '', $saved['wpcm_latitude'] );
		$this->assertSame( '', $saved['wpcm_longitude'] );
	}

	/**
	 * Google can serve a map without a key. A pin dragged on it is the user's own choice.
	 */
	public function test_new_venue_without_key_keeps_a_dragged_pin() {
		update_option( 'wpcm_map_select', 'google' );
		delete_option( 'wpcm_google_map_api' );
		$venue    = $this->term( 'wpcm_venue', 'Admin Google Dragged Venue' );
		$requests = $this->stub_http( $this->http_json( array( 'status' => 'REQUEST_DENIED' ) ) );

		$this->save_venue_form(
			$venue,
			'9 Nowhere Lane',
			'53.7461',
			'-0.3677',
			array(
				'wpcm_rendered_latitude'  => '51.5386',
				'wpcm_rendered_longitude' => '-0.0166',
			)
		);

		$saved = get_option( 'taxonomy_term_' . $venue );
		$this->assertCount( 0, $requests );
		$this->assertSame( '53.7461', $saved['wpcm_latitude'] );
		$this->assertSame( '-0.3677', $saved['wpcm_longitude'] );
	}

	/**
	 * The picker reformats the coordinates it submits, which is not a moved pin.
	 */
	public function test_new_venue_without_key_ignores_a_reformatted_prefilled_pin() {
		update_option( 'wpcm_map_select', 'google' );
		delete_option( 'wpcm_google_map_api' );
		$venue = $this->term( 'wpcm_venue', 'Admin Google Reformatted Venue' );
		$this->stub_http( $this->http_json( array( 'status' => 'REQUEST_DENIED' ) ) );

		$this->save_venue_form(
			$venue,
			'9 Nowhere Lane',
			'51.5',
			'-0.016526945751934',
			array(
				'wpcm_rendered_latitude'  => '51.500',
				'wpcm_rendered_longitude' => '-0.016526945751934363',
			)
		);

		$saved = get_option( 'taxonomy_term_' . $venue );
		$this->assertSame( '', $saved['wpcm_latitude'] );
		$this->assertSame( '', $saved['wpcm_longitude'] );
	}

	/**
	 * Both forms post the fields the save handler relies on.
	 */
	public function test_venue_forms_output_the_pin_tracking_fields() {
		update_option( 'wpcm_map_select', 'google' );
		$venue = $this->term( 'wpcm_venue', 'Admin Google Fields Venue' );
		update_option(
			'taxonomy_term_' . $venue,
			array(
				'wpcm_address'   => 'Boothferry Road, Hull',
				'wpcm_latitude'  => '53.74',
				'wpcm_longitude' => '-0.36',
			)
		);

		list( $add )  = $this->run_capturing(
			function () {
				$this->tax->venue_add_new_extra_fields( 'wpcm_venue' );
			}
		);
		list( $edit ) = $this->run_capturing(
			function () use ( $venue ) {
				$this->tax->venue_edit_extra_fields( get_term( $venue ) );
			}
		);

		$this->assertStringContainsString( 'name="wpcm_rendered_latitude" value="53.74"', $add );
		$this->assertStringContainsString( 'name="wpcm_rendered_longitude" value="-0.36"', $add );
		$this->assertStringContainsString( 'name="wpcm_address_typed" value=""', $add );
		$this->assertStringContainsString( 'name="wpcm_address_typed" value=""', $edit );
	}

	private function render_venue_add_form() {
		list( $html ) = $this->run_capturing(
			function () {
				$this->tax->venue_add_new_extra_fields( 'wpcm_venue' );
			}
		);

		return $html;
	}

	/**
	 * A venue whose lookup failed has no coordinates. Prefilling from it opened the map at 0,0.
	 */
	public function test_add_form_prefills_from_the_last_venue_with_coordinates() {
		update_option( 'wpcm_map_select', 'google' );
		$pinned = $this->term( 'wpcm_venue', 'Admin Prefill Pinned Venue' );
		update_option(
			'taxonomy_term_' . $pinned,
			array(
				'wpcm_address'   => 'Pinned Road, Hull',
				'wpcm_latitude'  => '53.74',
				'wpcm_longitude' => '-0.36',
			)
		);
		$empty = $this->term( 'wpcm_venue', 'Admin Prefill Empty Venue' );
		update_option(
			'taxonomy_term_' . $empty,
			array(
				'wpcm_address'   => 'Unfindable Road',
				'wpcm_latitude'  => '',
				'wpcm_longitude' => '',
			)
		);
		$zero = $this->term( 'wpcm_venue', 'Admin Prefill Zero Venue' );
		update_option(
			'taxonomy_term_' . $zero,
			array(
				'wpcm_address'   => 'Zero Road',
				'wpcm_latitude'  => 0,
				'wpcm_longitude' => 0,
			)
		);

		$html = $this->render_venue_add_form();

		$this->assertStringContainsString( 'value="Pinned Road, Hull"', $html );
		$this->assertStringContainsString( 'id="term_meta[wpcm_latitude]" value="53.74"', $html );
		$this->assertStringContainsString( 'id="term_meta[wpcm_longitude]" value="-0.36"', $html );
		$this->assertStringContainsString( 'name="wpcm_rendered_latitude" value="53.74"', $html );
	}

	public function test_add_form_uses_the_default_location_when_no_venue_has_coordinates() {
		update_option( 'wpcm_map_select', 'google' );
		foreach ( get_terms( array( 'taxonomy' => 'wpcm_venue', 'hide_empty' => false, 'fields' => 'ids' ) ) as $id ) {
			delete_option( 'taxonomy_term_' . $id );
		}
		$venue = $this->term( 'wpcm_venue', 'Admin Prefill Only Venue' );
		update_option(
			'taxonomy_term_' . $venue,
			array(
				'wpcm_address'   => 'Unfindable Road',
				'wpcm_latitude'  => '',
				'wpcm_longitude' => '',
			)
		);

		$html = $this->render_venue_add_form();

		$this->assertStringContainsString( 'value="London Stadium, London, E20 2ST UK"', $html );
		$this->assertStringContainsString( 'id="term_meta[wpcm_latitude]" value="51.5391098892326"', $html );
	}

	/**
	 * When the server can't look the address up, placing the pin by hand is the only way to set it.
	 */
	public function test_edit_form_shows_the_picker_for_a_venue_without_coordinates() {
		update_option( 'wpcm_map_select', 'google' );
		update_option( 'wpcm_google_map_api', 'test-key' );
		$venue = $this->term( 'wpcm_venue', 'Admin Google Unpinned Venue' );
		update_option(
			'taxonomy_term_' . $venue,
			array(
				'wpcm_address'   => 'Unfindable Road',
				'wpcm_latitude'  => '',
				'wpcm_longitude' => '',
			)
		);

		list( $html ) = $this->run_capturing(
			function () use ( $venue ) {
				$this->tax->venue_edit_extra_fields( get_term( $venue ) );
			}
		);

		$this->assertStringContainsString( 'class="wpcm-location-picker" data-default-latitude="51.5391098892326"', $html );
		// The default is only where the map starts. It isn't the venue's location.
		$this->assertStringContainsString( 'id="term_meta[wpcm_latitude]" value=""', $html );
		$this->assertStringContainsString( 'id="term_meta[wpcm_longitude]" value=""', $html );
	}

	/**
	 * Post the venue form and save it.
	 *
	 * @param int    $venue   Term ID.
	 * @param string $address Submitted address.
	 * @param string $lat     Submitted latitude.
	 * @param string $lng     Submitted longitude.
	 * @param array  $fields  Fields posted outside term_meta.
	 */
	private function save_venue_form( $venue, $address, $lat, $lng, array $fields ) {
		$this->set_post(
			array_merge(
				$fields,
				array(
					'term_meta' => array(
						'wpcm_address'   => $address,
						'wpcm_latitude'  => $lat,
						'wpcm_longitude' => $lng,
						'wpcm_capacity'  => '',
					),
				)
			)
		);

		$this->tax->save_venue_extra_fields( $venue );
	}

	/**
	 * The add form's picker starts at 0,0 when it has no coordinates, and submits that.
	 * If the lookup then fails, 0,0 must not be stored, even though a key is set.
	 */
	public function test_failed_geocode_with_a_key_does_not_store_submitted_zero_coords() {
		update_option( 'wpcm_map_select', 'google' );
		update_option( 'wpcm_google_map_api', 'test-key' );
		$venue    = $this->term( 'wpcm_venue', 'Admin Google Zero Picker Venue' );
		$requests = $this->stub_http( $this->http_json( array( 'status' => 'REQUEST_DENIED' ) ) );
		$this->set_post(
			array(
				'term_meta' => array(
					'wpcm_address'   => 'Restricted Key Road',
					'wpcm_latitude'  => '0',
					'wpcm_longitude' => '0',
					'wpcm_capacity'  => '',
				),
			)
		);

		$this->tax->save_venue_extra_fields( $venue );

		$saved = get_option( 'taxonomy_term_' . $venue );
		$this->assertCount( 1, $requests );
		$this->assertSame( 'Restricted Key Road', $saved['wpcm_address'] );
		$this->assertSame( '', $saved['wpcm_latitude'] );
		$this->assertSame( '', $saved['wpcm_longitude'] );
	}

	/**
	 * A venue already stored at 0,0 is cleared when the repeat lookup fails too.
	 */
	public function test_failed_geocode_clears_stored_zero_coords_when_address_unchanged() {
		update_option( 'wpcm_map_select', 'google' );
		update_option( 'wpcm_google_map_api', 'test-key' );
		$venue = $this->term( 'wpcm_venue', 'Admin Google Still Zero Venue' );
		update_option(
			'taxonomy_term_' . $venue,
			array(
				'wpcm_address'   => 'Still Zero Road',
				'wpcm_latitude'  => 0,
				'wpcm_longitude' => 0,
			)
		);
		$requests = $this->stub_http( $this->http_json( array( 'status' => 'REQUEST_DENIED' ) ) );
		$this->set_post(
			array(
				'term_meta' => array(
					'wpcm_address'   => 'Still Zero Road',
					'wpcm_latitude'  => '0',
					'wpcm_longitude' => '0',
					'wpcm_capacity'  => '',
				),
			)
		);

		$this->tax->save_venue_extra_fields( $venue );

		$saved = get_option( 'taxonomy_term_' . $venue );
		$this->assertCount( 1, $requests );
		$this->assertSame( '', $saved['wpcm_latitude'] );
		$this->assertSame( '', $saved['wpcm_longitude'] );
	}

	/**
	 * Earlier versions stored 0,0 when a lookup failed. Saving such a venue looks it up again.
	 */
	public function test_venue_stored_at_zero_zero_is_geocoded_again() {
		update_option( 'wpcm_map_select', 'google' );
		update_option( 'wpcm_google_map_api', 'test-key' );
		$venue = $this->term( 'wpcm_venue', 'Admin Google Zero Venue' );
		update_option(
			'taxonomy_term_' . $venue,
			array(
				'wpcm_address'   => 'Zero Road',
				'wpcm_latitude'  => 0,
				'wpcm_longitude' => 0,
			)
		);
		$requests = $this->stub_http( $this->google_found( 52.1, -1.2 ) );
		$this->set_post(
			array(
				'term_meta' => array(
					'wpcm_address'   => 'Zero Road',
					'wpcm_latitude'  => '0',
					'wpcm_longitude' => '0',
					'wpcm_capacity'  => '',
				),
			)
		);

		$this->tax->save_venue_extra_fields( $venue );

		$saved = get_option( 'taxonomy_term_' . $venue );
		$this->assertCount( 1, $requests );
		$this->assertEquals( 52.1, $saved['wpcm_latitude'] );
	}

	public function test_save_venue_with_osm_geocodes_when_address_changes() {
		update_option( 'wpcm_map_select', 'osm' );
		$venue = $this->term( 'wpcm_venue', 'Admin OSM Change Venue' );
		update_option(
			'taxonomy_term_' . $venue,
			array(
				'wpcm_address'   => 'Old Road',
				'wpcm_latitude'  => '50.0',
				'wpcm_longitude' => '-1.0',
			)
		);
		$requests = $this->stub_http(
			$this->http_json(
				array(
					array(
						'lat' => '53.4',
						'lon' => '-2.9',
					),
				)
			)
		);
		$this->set_post(
			array(
				'term_meta' => array(
					'wpcm_address'   => 'New Road',
					'wpcm_latitude'  => '',
					'wpcm_longitude' => '',
					'wpcm_capacity'  => '',
				),
			)
		);

		$this->tax->save_venue_extra_fields( $venue );

		$saved = get_option( 'taxonomy_term_' . $venue );
		$this->assertCount( 1, $requests, 'Should geocode once when address changed.' );
		$this->assertEquals( 53.4, $saved['wpcm_latitude'] );
	}

	public function test_save_venue_with_osm_skips_geocode_when_address_unchanged_and_coords_stored() {
		update_option( 'wpcm_map_select', 'osm' );
		$venue = $this->term( 'wpcm_venue', 'Admin OSM Unchanged Venue' );
		update_option(
			'taxonomy_term_' . $venue,
			array(
				'wpcm_address'   => 'Same Road',
				'wpcm_latitude'  => '50.0',
				'wpcm_longitude' => '-1.0',
			)
		);
		$requests = $this->stub_http( $this->http_json( array() ) );
		$this->set_post(
			array(
				'term_meta' => array(
					'wpcm_address'   => 'Same Road',
					'wpcm_latitude'  => '',
					'wpcm_longitude' => '',
					'wpcm_capacity'  => '',
				),
			)
		);

		$this->tax->save_venue_extra_fields( $venue );

		$saved = get_option( 'taxonomy_term_' . $venue );
		$this->assertCount( 0, $requests, 'Should not geocode when address unchanged and coordinates are stored.' );
		$this->assertSame( '50.0', $saved['wpcm_latitude'] );
	}

	public function test_edit_fields_escape_stored_values() {
		$team = $this->term( 'wpcm_team', 'Admin Escaped Team' );
		update_option( 'taxonomy_term_' . $team, array( 'wpcm_team_label' => '"><script>x</script>' ) );

		ob_start();
		$this->tax->team_edit_extra_fields( get_term( $team ) );
		$html = ob_get_clean();

		$this->assertStringNotContainsString( '<script>', $html );
	}

	public function test_add_forms_render() {
		ob_start();
		$this->tax->team_add_new_extra_fields( 'wpcm_team' );
		$this->tax->comp_add_new_extra_fields( 'wpcm_comp' );
		$this->tax->venue_add_new_extra_fields( 'wpcm_venue' );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'term_meta[wpcm_team_label]', $html );
		$this->assertStringContainsString( 'term_meta[wpcm_comp_label]', $html );
		$this->assertStringContainsString( 'term_meta[wpcm_address]', $html );
	}

	public function test_column_definitions() {
		$this->assertArrayHasKey( 'label', $this->tax->team_edit_columns( array() ) );
		$this->assertArrayHasKey( 'move', $this->tax->season_edit_columns( array() ) );
		$this->assertArrayHasKey( 'address', $this->tax->venue_edit_columns( array() ) );
		$this->assertArrayHasKey( 'posts', $this->tax->position_edit_columns( array() ) );
		$this->assertArrayHasKey( 'move', $this->tax->comp_edit_columns( array() ) );
	}

	public function test_custom_columns_print_escaped_meta() {
		$venue = $this->term( 'wpcm_venue', 'Admin Column Venue' );
		update_option(
			'taxonomy_term_' . $venue,
			array(
				'wpcm_address'  => 'A & B <i>',
				'wpcm_capacity' => '100',
			)
		);

		ob_start();
		$this->tax->venue_custom_columns( '', 'address', $venue );
		$this->tax->venue_custom_columns( '', 'capacity', $venue );
		$this->tax->team_custom_columns( '', 'move', $venue );
		$this->tax->season_custom_columns( '', 'move', $venue );
		$this->tax->comp_custom_columns( '', 'move', $venue );
		$this->tax->position_custom_columns( '', 'move', $venue );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'A &amp; B &lt;i&gt;', $html );
		$this->assertStringContainsString( '100', $html );
		$this->assertSame( 4, substr_count( $html, 'dashicons-move' ) );
	}

	public function test_custom_columns_without_meta_are_quiet() {
		$venue = $this->term( 'wpcm_venue', 'Admin Empty Venue' );
		ob_start();
		$this->tax->venue_custom_columns( '', 'address', $venue );
		$this->tax->team_custom_columns( '', 'label', $venue );
		$this->tax->comp_custom_columns( '', 'label', $venue );
		$this->assertSame( '', trim( ob_get_clean() ) );
	}

	// ---------------------------------------------------------------------
	// WPCM_Taxonomy_Order
	// ---------------------------------------------------------------------

	private function order() {
		return new WPCM_Taxonomy_Order();
	}

	private function reorder_request( array $data, $nonce = null ) {
		$this->as_ajax();
		$this->set_post(
			array_merge(
				array(
					'term_order_nonce' => null === $nonce ? wp_create_nonce( 'term_order_nonce' ) : $nonce,
				),
				$data
			)
		);

		ob_start();
		try {
			$this->order()->update_taxonomy_order();
		} catch ( AdminDieException $e ) {
			unset( $e );
		}

		return json_decode( ob_get_clean(), true );
	}

	public function test_ajax_reorder_updates_positions() {
		$this->login_as( 'administrator' );
		$a = $this->term( 'wpcm_season', 'Admin A' );
		$b = $this->term( 'wpcm_season', 'Admin B' );

		$result = $this->reorder_request(
			array(
				'taxonomy_ordering_data' => array(
					array(
						'term_id' => $a,
						'order'   => '2',
					),
					array(
						'term_id' => $b,
						'order'   => '1',
					),
				),
				'base_index'             => '0',
			)
		);

		$this->assertTrue( $result['success'] );
		$this->assertEquals( 2, $this->position( $a ) );
		$this->assertEquals( 1, $this->position( $b ) );
	}

	public function test_ajax_reorder_rejects_bad_nonce() {
		$this->login_as( 'administrator' );
		$a = $this->term( 'wpcm_season', 'Admin Nonce' );
		update_term_meta( $a, 'tax_position', 1 );

		$result = $this->reorder_request(
			array(
				'taxonomy_ordering_data' => array(
					array(
						'term_id' => $a,
						'order'   => '9',
					),
				),
			),
			'bad'
		);

		$this->assertFalse( $result['success'] );
		$this->assertEquals( 1, $this->position( $a ) );
	}

	public function test_ajax_reorder_needs_permission_and_wpcm_taxonomy() {
		$this->login_as( 'subscriber' );
		$season = $this->term( 'wpcm_season', 'Admin Locked' );
		update_term_meta( $season, 'tax_position', 1 );
		$category = $this->term( 'category', 'Admin Category' );

		$this->reorder_request(
			array(
				'taxonomy_ordering_data' => array(
					array(
						'term_id' => $season,
						'order'   => '9',
					),
				),
			)
		);
		// Any logged in user with a nonce could reorder any term.
		$this->assertEquals( 1, $this->position( $season ) );

		$this->login_as( 'administrator' );
		$this->reorder_request(
			array(
				'taxonomy_ordering_data' => array(
					array(
						'term_id' => $category,
						'order'   => '9',
					),
				),
			)
		);
		$this->assertSame( '', $this->position( $category ), 'Only WPCM sortable taxonomies are reordered.' );
	}

	public function test_ajax_reorder_without_data_succeeds_quietly() {
		$this->login_as( 'administrator' );
		// A missing taxonomy_ordering_data used to fatal in filter_var_array().
		$result = $this->reorder_request( array() );
		$this->assertTrue( $result['success'] );
	}

	public function test_ajax_reorder_respects_base_index() {
		$this->login_as( 'administrator' );
		$parent = $this->term( 'wpcm_season', 'Admin Parent' );
		$child  = $this->term( 'wpcm_season', 'Admin Child' );
		update_term_meta( $parent, 'tax_position', 1 );
		update_term_meta( $child, 'tax_position', 25 );

		$this->reorder_request(
			array(
				'taxonomy_ordering_data' => array(
					array(
						'term_id' => $parent,
						'order'   => '1',
					),
					array(
						'term_id' => $child,
						'order'   => '2',
					),
				),
				'base_index'             => '20',
			)
		);

		$this->assertEquals( 1, $this->position( $parent ), 'A term from an earlier page is not moved.' );
		$this->assertEquals( 22, $this->position( $child ) );
	}

	public function test_default_term_order_fills_missing_positions() {
		$a = $this->term( 'wpcm_jobs', 'Admin Job A' );
		$b = $this->term( 'wpcm_jobs', 'Admin Job B' );
		update_term_meta( $a, 'tax_position', 3 );
		delete_term_meta( $b, 'tax_position' );

		$this->order()->default_term_order( 'wpcm_jobs' );

		$this->assertEquals( 4, $this->position( $b ) );
	}

	public function test_set_tax_order_only_for_sortable_taxonomies() {
		$order  = $this->order();
		$pieces = array(
			'join'    => '',
			'orderby' => 'ORDER BY t.name',
		);

		$sorted = $order->set_tax_order( $pieces, array( 'wpcm_season' ), array() );
		$this->assertStringContainsString( 'tax_position', $sorted['join'] );
		$this->assertStringContainsString( 'CAST( term_meta.meta_value AS UNSIGNED )', $sorted['orderby'] );

		$again = $order->set_tax_order( $sorted, array( 'wpcm_season' ), array() );
		$this->assertSame( 1, substr_count( $again['join'], 'LEFT JOIN' ), 'The join is added once.' );

		$this->assertSame( $pieces, $order->set_tax_order( $pieces, array( 'category' ), array() ) );
	}

	public function test_terms_come_back_in_position_order() {
		$a = $this->term( 'wpcm_comp', 'Admin Zebra Cup' );
		$b = $this->term( 'wpcm_comp', 'Admin Alpha Cup' );
		update_term_meta( $a, 'tax_position', 1 );
		update_term_meta( $b, 'tax_position', 2 );

		$order = $this->order();
		add_filter( 'terms_clauses', array( $order, 'set_tax_order' ), 10, 3 );
		$terms = get_terms(
			array(
				'taxonomy'   => 'wpcm_comp',
				'hide_empty' => false,
				'include'    => array( $a, $b ),
				'fields'     => 'ids',
			)
		);

		$this->assertSame( array( $a, $b ), array_map( 'intval', $terms ) );
	}

	public function test_is_taxonomy_ordering_enabled() {
		$order = $this->order();
		$this->assertTrue( $order->is_taxonomy_ordering_enabled( 'wpcm_team' ) );
		$this->assertFalse( $order->is_taxonomy_ordering_enabled( 'wpcm_venue' ) );
	}
}

<?php
/**
 * Tests for the [map_venue] shortcode, its block, and the legacy [wpcm_map]
 * shortcode.
 */

class CoreMapShortcodesTest extends WPCMTestCase {

	/**
	 * URLs requested during the test.
	 *
	 * @var string[]
	 */
	private $requests = array();

	public function _setUp() {
		parent::_setUp();
		$this->requests = array();
		add_filter( 'pre_http_request', array( $this, 'fake_http' ), 10, 3 );
	}

	public function _tearDown() {
		remove_filter( 'pre_http_request', array( $this, 'fake_http' ), 10 );
		foreach ( array( 'wpcm_map_select', 'wpcm_google_map_api', 'wpcm_osm_layer', 'wpcm_mapbox_api', 'wpcm_map_zoom' ) as $option ) {
			delete_option( $option );
		}
		parent::_tearDown();
	}

	public function fake_http( $pre, $args, $url ) {
		$this->requests[] = $url;
		$body             = false !== strpos( $url, 'nominatim' )
			? wp_json_encode(
				array(
					array(
						'lat' => '50.1',
						'lon' => '-1.2',
					),
				)
			)
			: wp_json_encode(
				array(
					'status'  => 'OK',
					'results' => array(
						array(
							'geometry' => array(
								'location' => array(
									'lat' => 51.25,
									'lng' => -0.5,
								),
							),
						),
					),
				)
			);
		return array(
			'headers'  => array(),
			'body'     => $body,
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	private function make_venue( $meta ) {
		$term_id = self::factory()->term->create(
			array(
				'taxonomy' => 'wpcm_venue',
				'name'     => 'Test Ground',
			)
		);
		update_option( 'taxonomy_term_' . $term_id, $meta );
		return $term_id;
	}

	// -----------------------------------------------------------------------
	// [map_venue]
	// -----------------------------------------------------------------------

	/**
	 * With no venue the shortcode used to read an offset on false (warning)
	 * and then geocode an empty address over HTTP on every page view.
	 */
	public function test_map_venue_without_id_renders_nothing_and_makes_no_request() {
		$output = do_shortcode( '[map_venue]' );

		$this->assertSame( array(), $this->requests );
		$this->assertStringNotContainsString( '<iframe', $output );
		$this->assertStringNotContainsString( 'wpcm-osm-map', $output );
	}

	public function test_map_venue_with_unknown_id_renders_nothing() {
		$output = do_shortcode( '[map_venue id="999999"]' );

		$this->assertSame( array(), $this->requests );
		$this->assertStringNotContainsString( '<iframe', $output );
	}

	public function test_map_venue_uses_stored_coordinates_without_geocoding() {
		update_option( 'wpcm_map_select', 'google' );
		update_option( 'wpcm_google_map_api', 'KEY' );
		$venue = $this->make_venue(
			array(
				'wpcm_address'   => '1 High St, Town',
				'wpcm_latitude'  => '52.5',
				'wpcm_longitude' => '-1.75',
			)
		);

		$output = do_shortcode( '[map_venue id="' . $venue . '" title="Find us" width="400" height="200"]' );

		$this->assertSame( array(), $this->requests );
		$this->assertStringContainsString( '<h3>Find us</h3>', $output );
		$this->assertStringContainsString( 'width="400"', $output );
		$this->assertStringContainsString( 'height="200"', $output );
		$this->assertStringContainsString( 'center=52.5,-1.75', $output );
		$this->assertStringContainsString( 'key=KEY', $output );
	}

	public function test_map_venue_without_api_key_uses_basic_embed() {
		update_option( 'wpcm_map_select', 'google' );
		$venue = $this->make_venue(
			array(
				'wpcm_address'   => '1 High St, Town',
				'wpcm_latitude'  => '52.5',
				'wpcm_longitude' => '-1.75',
			)
		);

		$output = do_shortcode( '[map_venue id="' . $venue . '"]' );

		$this->assertStringContainsString( 'maps.google.com/maps', $output );
		$this->assertStringContainsString( 'output=embed', $output );
		$this->assertStringContainsString( 'width="100%"', $output );
		$this->assertStringContainsString( 'height="320"', $output );
	}

	public function test_map_venue_geocodes_address_when_coordinates_missing() {
		update_option( 'wpcm_map_select', 'google' );
		update_option( 'wpcm_google_map_api', 'KEY' );
		$venue = $this->make_venue( array( 'wpcm_address' => '2 Low Rd, City' ) );

		$output = do_shortcode( '[map_venue id="' . $venue . '"]' );

		$this->assertCount( 1, $this->requests );
		$this->assertStringContainsString( 'center=51.25,-0.5', $output );
	}

	public function test_map_venue_osm_renders_leaflet_map() {
		update_option( 'wpcm_map_select', 'osm' );
		update_option( 'wpcm_map_zoom', 12 );
		$venue = $this->make_venue(
			array(
				'wpcm_address'   => '3 Side St',
				'wpcm_latitude'  => '48.85',
				'wpcm_longitude' => '2.35',
			)
		);

		$output = do_shortcode( '[map_venue id="' . $venue . '"]' );

		$this->assertStringContainsString( 'id="wpcm-osm-map"', $output );
		$this->assertStringContainsString( 'center: [48.85, 2.35]', $output );
		$this->assertStringContainsString( 'zoom: 12', $output );
		$this->assertStringContainsString( 'tile.openstreetmap.org', $output );
	}

	public function test_map_venue_osm_mapbox_layer() {
		update_option( 'wpcm_map_select', 'osm' );
		update_option( 'wpcm_osm_layer', 'mapbox' );
		update_option( 'wpcm_mapbox_api', 'pk.token' );
		$venue = $this->make_venue(
			array(
				'wpcm_latitude'  => '1',
				'wpcm_longitude' => '2',
			)
		);

		$output = do_shortcode( '[map_venue id="' . $venue . '"]' );

		$this->assertStringContainsString( 'api.mapbox.com', $output );
		$this->assertStringContainsString( "accessToken: 'pk.token'", $output );
	}

	/**
	 * Stored coordinates are printed inside a <script> block; esc_html() does
	 * not stop JavaScript there, so they must be forced to numbers.
	 */
	public function test_map_venue_coordinates_cannot_inject_script() {
		update_option( 'wpcm_map_select', 'osm' );
		$venue = $this->make_venue(
			array(
				'wpcm_address'   => 'Somewhere',
				'wpcm_latitude'  => '1]});alert(document.cookie);//',
				'wpcm_longitude' => '2',
			)
		);

		$output = do_shortcode( '[map_venue id="' . $venue . '"]' );

		$this->assertStringNotContainsString( 'alert(', $output );
	}

	public function test_map_venue_block_render_with_defaults_makes_no_request() {
		$output = WPCM_Blocks::render_map_venue(
			array(
				'id'     => '',
				'title'  => '',
				'width'  => '',
				'height' => '',
			)
		);

		$this->assertSame( array(), $this->requests );
		$this->assertStringContainsString( 'wpcm-shortcode-wrapper', $output );
	}

	// -----------------------------------------------------------------------
	// Legacy [wpcm_map]
	// -----------------------------------------------------------------------

	/**
	 * [wpcm_map address="..."] called wpcm_decode_address(), which does not
	 * exist: a fatal error on any page using it.
	 */
	public function test_legacy_map_with_address_does_not_fatal() {
		update_option( 'wpcm_google_map_api', 'KEY' );

		$output = do_shortcode( '[wpcm_map address="10 Downing Street, London"]' );

		$this->assertStringContainsString( '<iframe', $output );
		$this->assertStringContainsString( 'center=51.25,-0.5', $output );
	}

	public function test_legacy_map_without_key_embeds_address_query() {
		$output = do_shortcode( '[wpcm_map address="Old Trafford"]' );

		$this->assertSame( array(), $this->requests, 'The basic embed needs no geocoding' );
		$this->assertStringContainsString( 'maps.google.com/maps', $output );
		$this->assertStringContainsString( 'Old%20Trafford', $output );
	}

	public function test_legacy_map_uses_lat_lng_attributes() {
		update_option( 'wpcm_google_map_api', 'KEY' );

		$output = do_shortcode( '[wpcm_map lat="10.5" lng="20.25"]' );

		$this->assertSame( array(), $this->requests );
		$this->assertStringContainsString( 'center=10.5,20.25', $output );
	}

	public function test_legacy_map_without_location_renders_nothing() {
		// Used to read undefined $latitude / $longitude variables.
		$output = do_shortcode( '[wpcm_map]' );

		$this->assertSame( '', trim( $output ) );
		$this->assertSame( array(), $this->requests );
	}
}

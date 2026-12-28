<?php
/**
 * Tests for WPCM_Geocoder.
 *
 * All HTTP is stubbed through pre_http_request; the geocoder used raw curl
 * before, which bypassed the filter and made the test suite call
 * maps.googleapis.com for real.
 */

class CoreGeocoderTest extends WPCMTestCase {

	/**
	 * URLs requested during the test.
	 *
	 * @var string[]
	 */
	private $requests = array();

	/**
	 * Response body to return, or a WP_Error.
	 *
	 * @var string|WP_Error
	 */
	private $response_body = '';

	public function _setUp() {
		parent::_setUp();
		$this->requests = array();
		add_filter( 'pre_http_request', array( $this, 'fake_http' ), 10, 3 );
	}

	public function _tearDown() {
		remove_filter( 'pre_http_request', array( $this, 'fake_http' ), 10 );
		delete_option( 'wpcm_map_select' );
		delete_option( 'wpcm_google_map_api' );
		parent::_tearDown();
	}

	/**
	 * Stub HTTP transport.
	 *
	 * @param false|array $pre  Short-circuit value.
	 * @param array       $args Request args.
	 * @param string      $url  Request URL.
	 * @return array|WP_Error
	 */
	public function fake_http( $pre, $args, $url ) {
		$this->requests[] = $url;
		if ( is_wp_error( $this->response_body ) ) {
			return $this->response_body;
		}
		return array(
			'headers'  => array(),
			'body'     => $this->response_body,
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	private function google_ok( $lat, $lng ) {
		return wp_json_encode(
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

	// -----------------------------------------------------------------------
	// Google
	// -----------------------------------------------------------------------

	public function test_google_lookup_goes_through_wp_http_api() {
		update_option( 'wpcm_map_select', 'google' );
		update_option( 'wpcm_google_map_api', 'KEY123' );
		$this->response_body = $this->google_ok( 51.5, -0.12 );

		$geo = new WPCM_Geocoder( 'Wembley Stadium, London' );

		$this->assertCount( 1, $this->requests );
		$this->assertStringStartsWith( 'https://maps.googleapis.com/maps/api/geocode/json', $this->requests[0] );
		$this->assertStringContainsString( 'address=Wembley%20Stadium%2C%20London', $this->requests[0] );
		$this->assertStringContainsString( 'key=KEY123', $this->requests[0] );
		$this->assertEquals( 51.5, $geo->lat );
		$this->assertEquals( -0.12, $geo->lng );
	}

	public function test_google_is_default_service() {
		delete_option( 'wpcm_map_select' );
		$this->response_body = $this->google_ok( 1.5, 2.5 );

		new WPCM_Geocoder( 'Somewhere' );

		$this->assertStringContainsString( 'maps.googleapis.com', $this->requests[0] );
	}

	/**
	 * A failed lookup used to assign an array to $location and then read
	 * $location->lat: a PHP warning and null coordinates.
	 */
	public function test_google_zero_results_gives_zero_coordinates_without_warning() {
		update_option( 'wpcm_map_select', 'google' );
		$this->response_body = wp_json_encode(
			array(
				'status'  => 'ZERO_RESULTS',
				'results' => array(),
			)
		);

		$geo = new WPCM_Geocoder( 'Nowhere at all' );

		$this->assertSame( 0, $geo->lat );
		$this->assertSame( 0, $geo->lng );
	}

	public function test_google_request_denied_gives_zero_coordinates() {
		$this->response_body = wp_json_encode(
			array(
				'status'        => 'REQUEST_DENIED',
				'error_message' => 'The provided API key is invalid.',
			)
		);

		$geo = new WPCM_Geocoder( 'Anywhere' );

		$this->assertSame( 0, $geo->lat );
		$this->assertSame( 0, $geo->lng );
	}

	public function test_invalid_json_gives_zero_coordinates() {
		$this->response_body = '<html>Bad gateway</html>';

		$geo = new WPCM_Geocoder( 'Anywhere' );

		$this->assertSame( 0, $geo->lat );
		$this->assertSame( 0, $geo->lng );
	}

	public function test_http_error_gives_zero_coordinates() {
		$this->response_body = new WP_Error( 'http_request_failed', 'cURL error 28: timed out' );

		$geo = new WPCM_Geocoder( 'Anywhere' );

		$this->assertSame( 0, $geo->lat );
		$this->assertSame( 0, $geo->lng );
	}

	// -----------------------------------------------------------------------
	// OpenStreetMap
	// -----------------------------------------------------------------------

	public function test_osm_lookup_returns_coordinates() {
		update_option( 'wpcm_map_select', 'osm' );
		$this->response_body = wp_json_encode(
			array(
				array(
					'lat' => '53.4308',
					'lon' => '-2.9608',
				),
			)
		);

		$geo = new WPCM_Geocoder( 'Anfield, Liverpool' );

		$this->assertStringStartsWith( 'https://nominatim.openstreetmap.org/', $this->requests[0] );
		$this->assertStringContainsString( 'q=Anfield%2C%20Liverpool', $this->requests[0] );
		$this->assertEquals( 53.4308, $geo->lat );
		$this->assertEquals( -2.9608, $geo->lng );
	}

	/**
	 * Nominatim returns [] when nothing matches; $json[0]->lat then raised
	 * "Undefined array key 0" and "property on null" warnings.
	 */
	public function test_osm_no_match_gives_zero_coordinates_without_warning() {
		update_option( 'wpcm_map_select', 'osm' );
		$this->response_body = '[]';

		$geo = new WPCM_Geocoder( 'Nowhere at all' );

		$this->assertSame( 0, $geo->lat );
		$this->assertSame( 0, $geo->lng );
	}

	// -----------------------------------------------------------------------
	// Guards and caching
	// -----------------------------------------------------------------------

	public function test_unknown_service_does_not_fatal() {
		// '<service>_geocode' was called blindly: an unknown value is a call
		// to an undefined method, an Error that catch ( Exception ) misses.
		update_option( 'wpcm_map_select', 'bing' );

		$geo = new WPCM_Geocoder( 'Anywhere' );

		$this->assertSame( 0, $geo->lat );
		$this->assertSame( array(), $this->requests );
	}

	public function test_empty_address_makes_no_request() {
		$geo = new WPCM_Geocoder( '' );

		$this->assertSame( array(), $this->requests );
		$this->assertSame( 0, $geo->lat );
	}

	public function test_null_address_makes_no_request() {
		$geo = new WPCM_Geocoder( null );

		$this->assertSame( array(), $this->requests );
		$this->assertSame( 0, $geo->lng );
	}

	/**
	 * The venue edit screen and the [map_venue] shortcode geocode on every
	 * load; results must be cached so each page view is not an API call.
	 */
	public function test_successful_lookup_is_cached() {
		$this->response_body = $this->google_ok( 10.0, 20.0 );

		new WPCM_Geocoder( 'Cached Road' );
		$second = new WPCM_Geocoder( 'Cached Road' );

		$this->assertCount( 1, $this->requests );
		$this->assertEquals( 10.0, $second->lat );
		$this->assertEquals( 20.0, $second->lng );
	}

	public function test_failed_lookup_is_cached_too() {
		$this->response_body = wp_json_encode( array( 'status' => 'ZERO_RESULTS' ) );

		new WPCM_Geocoder( 'Unknown Road' );
		new WPCM_Geocoder( 'Unknown Road' );

		$this->assertCount( 1, $this->requests );
	}

	public function test_cache_is_per_service() {
		$this->response_body = $this->google_ok( 10.0, 20.0 );
		new WPCM_Geocoder( 'Shared Road' );

		update_option( 'wpcm_map_select', 'osm' );
		$this->response_body = wp_json_encode(
			array(
				array(
					'lat' => '1',
					'lon' => '2',
				),
			)
		);
		$osm = new WPCM_Geocoder( 'Shared Road' );

		$this->assertCount( 2, $this->requests );
		$this->assertEquals( 1, $osm->lat );
	}

	public function test_different_addresses_are_cached_separately() {
		$this->response_body = $this->google_ok( 10.0, 20.0 );
		new WPCM_Geocoder( 'Road A' );
		$this->response_body = $this->google_ok( 30.0, 40.0 );
		$b = new WPCM_Geocoder( 'Road B' );

		$this->assertCount( 2, $this->requests );
		$this->assertEquals( 30.0, $b->lat );
	}
}

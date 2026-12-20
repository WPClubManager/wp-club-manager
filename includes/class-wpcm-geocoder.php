<?php
/**
 * WPCM Geocoder.
 * Code adapted from Leaflet Map plugin by bozdoz - https://wordpress.org/plugins/leaflet-map/
 *
 * @class       WPCM_Geocoder
 * @version     2.2.0
 * @package     WPClubManager/Classes
 * @category    Class
 * @author      Clubpress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * WPCM_Geocoder
 */
class WPCM_Geocoder {

	/**
	 * Geocoder should return this on error/not found
	 *
	 * @var array $not_found
	 */
	private $not_found = array(
		'lat' => 0,
		'lng' => 0,
	);
	/**
	 * Latitude
	 *
	 * @var float $lat
	 */
	public $lat = 0;
	/**
	 * Longitude
	 *
	 * @var float $lng
	 */
	public $lng = 0;

	/**
	 * New Geocoder from address
	 *
	 * Handles url encoding and caching
	 *
	 * @param string $address the requested address to look up
	 */
	public function __construct( $address ) {

		$address  = trim( (string) $address );
		$geocoder = (string) get_option( 'wpcm_map_select', 'google' );

		$geocoding_method = $geocoder . '_geocode';

		if ( '' === $address || ! in_array( $geocoder, array( 'google', 'osm' ), true ) ) {
			return;
		}

		// Cache lookups: the venue screen and the map shortcode geocode on
		// every load, which would otherwise be one API call per page view.
		$cache_key = 'wpcm_geocode_' . md5( $geocoder . '|' . $address );
		$cached    = get_transient( $cache_key );

		if ( is_array( $cached ) && isset( $cached['lat'], $cached['lng'] ) ) {
			$this->lat = $cached['lat'];
			$this->lng = $cached['lng'];
			return;
		}

		try {

			$location   = (object) $this->$geocoding_method( rawurlencode( $address ) );
			$expiration = MONTH_IN_SECONDS;

		} catch ( Exception $e ) {
			// failed
			$location   = (object) $this->not_found;
			$expiration = HOUR_IN_SECONDS;
		}

		$this->lat = $location->lat;
		$this->lng = $location->lng;

		set_transient(
			$cache_key,
			array(
				'lat' => $this->lat,
				'lng' => $this->lng,
			),
			$expiration
		);
	}

	/**
	 * Fetch a URL through the WordPress HTTP API.
	 *
	 * @param string $url
	 *
	 * @return string
	 * @throws Exception When the request fails.
	 */
	private function get_url( $url ) {
		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 10,
				'headers' => array(
					'Referer' => get_site_url(),
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			throw new Exception( esc_html( 'Could not get url: ' . $url ) );
		}

		return (string) wp_remote_retrieve_body( $response );
	}

	/**
	 * Google geocoder (https://developers.google.com/maps/documentation/geocoding/start)
	 *
	 * @param string $address
	 *
	 * @return object
	 * @throws Exception
	 */
	private function google_geocode( $address ) {

		$key = get_option( 'wpcm_google_map_api' );

		$geocode_url = 'https://maps.googleapis.com/maps/api/geocode/json?address=%s&key=%s';
		$geocode_url = sprintf( $geocode_url, $address, $key );

		$json = $this->get_url( $geocode_url );
		$json = json_decode( $json );

		/* found location */
		if ( is_object( $json ) && isset( $json->status ) && 'OK' === $json->status && isset( $json->results[0]->geometry->location ) ) {

			$location = $json->results[0]->geometry->location;

			return (object) array(
				'lat' => (float) $location->lat,
				'lng' => (float) $location->lng,
			);
		}

		throw new Exception( 'No Address Found' );
	}

	/**
	 * OpenStreetMap geocoder Nominatim (https://nominatim.openstreetmap.org/)
	 *
	 * @param string $address    the urlencoded address to look up
	 * @return object
	 * @throws Exception
	 */
	private function osm_geocode( $address ) {
		$geocode_url  = 'https://nominatim.openstreetmap.org/?format=json&limit=1&q=';
		$geocode_url .= $address;
		$json         = $this->get_url( $geocode_url );
		$json         = json_decode( $json );

		if ( ! is_array( $json ) || ! isset( $json[0]->lat, $json[0]->lon ) ) {
			throw new Exception( 'No Address Found' );
		}

		return (object) array(
			'lat' => (float) $json[0]->lat,
			'lng' => (float) $json[0]->lon,
		);
	}
}

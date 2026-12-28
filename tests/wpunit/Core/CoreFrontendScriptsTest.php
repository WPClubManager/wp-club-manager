<?php
/**
 * Tests for WPCM_Frontend_Scripts: assets and JSON-LD structured data.
 */

class CoreFrontendScriptsTest extends WPCMTestCase {

	public function _tearDown() {
		foreach ( array( 'wpcm_map_select', 'wpcm_mode', 'wpcm_default_club' ) as $option ) {
			delete_option( $option );
		}
		wp_dequeue_script( 'wpclubmanager' );
		wp_dequeue_script( 'leaflet-maps' );
		wp_deregister_script( 'google-maps-api' );
		parent::_tearDown();
	}

	private function scripts() {
		return new WPCM_Frontend_Scripts();
	}

	private function json_ld() {
		ob_start();
		$this->scripts()->load_json_ld();
		$html = ob_get_clean();
		preg_match_all( '#<script type="application/ld\+json">(.*?)</script>#s', $html, $m );
		return array_map(
			function ( $json ) {
				return json_decode( $json, true );
			},
			$m[1]
		);
	}

	public function test_hooks_are_registered() {
		$this->assertTrue( class_exists( 'WPCM_Frontend_Scripts' ) );
		global $wp_filter;
		$hooked = array();
		foreach ( array( 'wp_enqueue_scripts', 'wp_head' ) as $hook ) {
			foreach ( $wp_filter[ $hook ]->callbacks as $callbacks ) {
				foreach ( $callbacks as $cb ) {
					if ( is_array( $cb['function'] ) && $cb['function'][0] instanceof WPCM_Frontend_Scripts ) {
						$hooked[] = $cb['function'][1];
					}
				}
			}
		}
		$this->assertContains( 'load_scripts', $hooked );
		$this->assertContains( 'load_json_ld', $hooked );
	}

	public function test_styles_list_and_filter() {
		$styles = WPCM_Frontend_Scripts::get_styles();
		$this->assertArrayHasKey( 'wpclubmanager-general', $styles );
		$this->assertStringEndsWith( '/assets/css/wpclubmanager.css', $styles['wpclubmanager-general']['src'] );
		$this->assertStringStartsWith( '//', $styles['wpclubmanager-general']['src'] );

		add_filter( 'wpclubmanager_enqueue_styles', '__return_empty_array' );
		$this->assertSame( array(), WPCM_Frontend_Scripts::get_styles() );
	}

	public function test_load_scripts_enqueues_frontend_assets_for_google() {
		update_option( 'wpcm_map_select', 'google' );

		$this->scripts()->load_scripts();

		$this->assertTrue( wp_script_is( 'wpclubmanager', 'enqueued' ) );
		$this->assertTrue( wp_script_is( 'google-maps-api', 'registered' ) );
		$this->assertFalse( wp_script_is( 'leaflet-maps', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'wpclubmanager-general', 'enqueued' ) );
	}

	public function test_load_scripts_enqueues_leaflet_for_osm() {
		update_option( 'wpcm_map_select', 'osm' );

		$this->scripts()->load_scripts();

		$this->assertTrue( wp_script_is( 'leaflet-maps', 'enqueued' ) );
	}

	/**
	 * The countdown labels used the text domain 'wpclubmanager', so they
	 * could never be translated.
	 */
	public function test_countdown_labels_use_plugin_text_domain() {
		$domains = array();
		add_filter(
			'gettext',
			function ( $translation, $text, $domain ) use ( &$domains ) {
				if ( in_array( $text, array( 'day', 'hrs', 'min', 'sec' ), true ) ) {
					$domains[] = $domain;
				}
				return $translation;
			},
			10,
			3
		);

		$this->scripts()->load_scripts();

		$this->assertSame( array( 'wp-club-manager' ), array_values( array_unique( $domains ) ) );
		$data = wp_scripts()->get_data( 'wpclubmanager', 'data' );
		$this->assertStringContainsString( 'wpclubmanager_L10n', $data );
	}

	// -----------------------------------------------------------------------
	// JSON-LD
	// -----------------------------------------------------------------------

	public function test_front_page_outputs_sports_organization() {
		$this->go_to( home_url( '/' ) );

		$data = $this->json_ld();

		$this->assertCount( 1, $data );
		$this->assertSame( 'SportsOrganization', $data[0]['@type'] );
		$this->assertSame( get_bloginfo( 'name' ), $data[0]['name'] );
	}

	public function test_front_page_logo_is_default_club_badge_in_club_mode() {
		update_option( 'wpcm_mode', 'club' );
		$club = self::factory()->post->create( array( 'post_type' => 'wpcm_club' ) );
		$attachment = self::factory()->attachment->create_object(
			array(
				'file'           => 'badge.png',
				'post_parent'    => $club,
				'post_mime_type' => 'image/png',
			)
		);
		set_post_thumbnail( $club, $attachment );
		update_option( 'wpcm_default_club', $club );
		$this->go_to( home_url( '/' ) );

		$data = $this->json_ld();

		$this->assertSame( wp_get_attachment_url( $attachment ), $data[0]['logo'] );
	}

	public function test_match_outputs_sports_event_with_iso_start_date() {
		$match = self::factory()->post->create(
			array(
				'post_type'   => 'wpcm_match',
				'post_title'  => 'Rovers v United </script><script>alert(1)</script>',
				'post_date'   => '2030-08-01 15:00:00',
				'post_status' => 'future',
			)
		);
		$venue = self::factory()->term->create(
			array(
				'taxonomy' => 'wpcm_venue',
				'name'     => 'The Ground',
			)
		);
		update_option( 'taxonomy_term_' . $venue, array( 'wpcm_address' => '1 Road, Town' ) );
		wp_set_object_terms( $match, array( $venue ), 'wpcm_venue' );
		$this->go_to( add_query_arg( array( 'wpcm_match' => get_post_field( 'post_name', $match ) ), home_url( '/' ) ) );
		$GLOBALS['post'] = get_post( $match );

		ob_start();
		$this->scripts()->load_json_ld();
		$html = ob_get_clean();
		$data = $this->json_ld();

		$this->assertStringNotContainsString( '</script><script>alert', $html );
		$event = end( $data );
		$this->assertSame( 'SportsEvent', $event['@type'] );
		$this->assertSame( 'The Ground', $event['location']['name'] );
		$this->assertSame( '1 Road, Town', $event['location']['address']['name'] );
		// schema.org startDate is ISO 8601 with a time zone.
		$this->assertSame( get_post_time( 'c', false, $match ), $event['startDate'] );
		$this->assertMatchesRegularExpression( '/^2030-08-01T15:00:00[+-]\d\d:\d\d$/', $event['startDate'] );
	}

	public function test_match_with_venue_without_address_has_no_warning() {
		$match = self::factory()->post->create( array( 'post_type' => 'wpcm_match' ) );
		$venue = self::factory()->term->create( array( 'taxonomy' => 'wpcm_venue' ) );
		update_option( 'taxonomy_term_' . $venue, array( 'wpcm_capacity' => '500' ) );
		wp_set_object_terms( $match, array( $venue ), 'wpcm_venue' );
		$this->go_to( add_query_arg( array( 'wpcm_match' => get_post_field( 'post_name', $match ) ), home_url( '/' ) ) );
		$GLOBALS['post'] = get_post( $match );

		$data  = $this->json_ld();
		$event = end( $data );

		$this->assertSame( '', $event['location']['address']['name'] );
	}

	public function test_json_ld_filters() {
		add_filter(
			'wpclubmanager_schema_front_page',
			function ( $data ) {
				$data['sport'] = 'Hockey';
				return $data;
			}
		);
		$this->go_to( home_url( '/' ) );

		$data = $this->json_ld();

		$this->assertSame( 'Hockey', $data[0]['sport'] );
	}

	public function test_no_json_ld_on_ordinary_post() {
		$post = self::factory()->post->create();
		$this->go_to( get_permalink( $post ) );

		$this->assertSame( array(), $this->json_ld() );
	}
}

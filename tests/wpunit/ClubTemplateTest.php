<?php
/**
 * Tests for the content-single-club.php template.
 *
 * Covers: no-venue safety, placeholder badge echo, h2h label echo,
 * primary-colour attribute escaping, and honours line-break rendering.
 *
 * @package WPClubManager\Tests
 */

class ClubTemplateTest extends WPCMTestCase {

	/** @var int */
	private $club_id;

	public function _setUp() {
		parent::_setUp();

		update_option( 'wpcm_mode', 'league' );
		update_option( 'wpcm_club_settings_venue', 'no' );
		update_option( 'wpcm_disable_cache', 'yes' );

		add_image_size( 'crest-medium', 50, 50, false );

		$this->club_id = self::factory()->post->create( array(
			'post_type'   => 'wpcm_club',
			'post_title'  => 'Nomads FC',
			'post_status' => 'publish',
		) );
	}

	// -----------------------------------------------------------------------
	// Helpers
	// -----------------------------------------------------------------------

	/**
	 * Render content-single-club.php for a given club post ID.
	 *
	 * @param int $post_id
	 * @return string
	 */
	private function render_club( $post_id ) {
		global $post;
		$post = get_post( $post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $post );

		ob_start();
		include WPCM()->plugin_path() . '/templates/content-single-club.php';
		$html = ob_get_clean();

		wp_reset_postdata();

		return $html;
	}

	/**
	 * Create a venue term with optional meta.
	 *
	 * @param string $name
	 * @param string $address
	 * @param string $capacity
	 * @param string $description
	 * @return int Term ID.
	 */
	private function create_venue( $name, $address = '', $capacity = '', $description = '' ) {
		$term = wp_insert_term( $name, 'wpcm_venue', array( 'description' => $description ) );
		$this->assertNotWPError( $term );
		$meta = array();
		if ( $address ) {
			$meta['wpcm_address'] = $address;
		}
		if ( $capacity ) {
			$meta['wpcm_capacity'] = $capacity;
		}
		if ( $meta ) {
			update_option( 'taxonomy_term_' . $term['term_id'], $meta );
		}
		return (int) $term['term_id'];
	}

	// -----------------------------------------------------------------------
	// No-venue safety
	// -----------------------------------------------------------------------

	public function test_club_without_venue_renders_without_errors() {
		// Should not throw or raise any doing_it_wrong notices.
		$html = $this->render_club( $this->club_id );

		$this->assertIsString( $html );
		$this->assertStringContainsString( 'Nomads FC', $html );
	}

	public function test_club_without_venue_has_no_ground_row() {
		$html = $this->render_club( $this->club_id );

		$this->assertStringNotContainsString( 'Ground', $html );
	}

	// -----------------------------------------------------------------------
	// Venue details shown when present
	// -----------------------------------------------------------------------

	public function test_club_with_venue_shows_ground_name() {
		$venue = $this->create_venue( 'City Stadium' );
		wp_set_object_terms( $this->club_id, $venue, 'wpcm_venue' );

		$html = $this->render_club( $this->club_id );

		$this->assertStringContainsString( 'Ground', $html );
		$this->assertStringContainsString( 'City Stadium', $html );
	}

	public function test_club_with_venue_capacity_shows_capacity_row() {
		$venue = $this->create_venue( 'Big Ground', '1 Road', '30000' );
		wp_set_object_terms( $this->club_id, $venue, 'wpcm_venue' );

		$html = $this->render_club( $this->club_id );

		$this->assertStringContainsString( '30000', $html );
		$this->assertStringContainsString( 'capacity', $html );
	}

	public function test_club_with_venue_address_shows_address_row() {
		$venue = $this->create_venue( 'Away End', '10 High Street, Townville' );
		wp_set_object_terms( $this->club_id, $venue, 'wpcm_venue' );

		$html = $this->render_club( $this->club_id );

		$this->assertStringContainsString( '10 High Street', $html );
		$this->assertStringContainsString( 'address', $html );
	}

	// -----------------------------------------------------------------------
	// Placeholder badge echo
	// -----------------------------------------------------------------------

	public function test_placeholder_badge_is_rendered_when_no_thumbnail() {
		// No thumbnail set — the placeholder img path should appear in the output.
		$html = $this->render_club( $this->club_id );

		$this->assertStringContainsString( '<img', $html );
		$this->assertStringContainsString( 'Placeholder', $html );
	}

	// -----------------------------------------------------------------------
	// Honours line-break rendering
	// -----------------------------------------------------------------------

	public function test_honours_with_line_breaks_renders_br_not_literal_text() {
		update_post_meta( $this->club_id, '_wpcm_club_honours', "League 1999\nCup 2001" );

		$html = $this->render_club( $this->club_id );

		// A literal &lt;br would mean esc_html ran after nl2br.
		$this->assertStringNotContainsString( '&lt;br', $html );
		// The <br> tag should actually be in the HTML.
		$this->assertMatchesRegularExpression( '#League 1999<br\s*/?>#', $html );
	}

	// -----------------------------------------------------------------------
	// Primary-colour attribute escaping
	// -----------------------------------------------------------------------

	public function test_primary_colour_does_not_corrupt_attribute() {
		update_option( 'wpcm_mode', 'club' );
		update_option( 'wpcm_club_settings_h2h', 'yes' );
		update_post_meta( $this->club_id, '_wpcm_club_primary_color', '#aa0000' );

		$html = $this->render_club( $this->club_id );

		// esc_attr() on a full attribute string would produce &quot; — verify it doesn't.
		$this->assertStringNotContainsString( '&quot;', $html );
		// The raw style attribute should be present.
		$this->assertStringContainsString( 'style="background-color:', $html );
	}
}

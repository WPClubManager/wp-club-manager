<?php
/**
 * WPCM_Standings_Widget: builds a [league_table type="widget"] shortcode.
 */

require_once __DIR__ . '/StandingsTestCase.php';

class StandingsWidgetTest extends StandingsTestCase {

	/** @var array */
	private $args = array(
		'before_widget' => '<section class="widget">',
		'after_widget'  => '</section>',
		'before_title'  => '<h2>',
		'after_title'   => '</h2>',
		'widget_id'     => 'wpcm-standings-widget-1',
	);

	/** @var int */
	private $table;

	/** @var int[] */
	private $clubs = array();

	public function _setUp() {
		parent::_setUp();
		update_option( 'wpcm_standings_columns_display', 'p,w,d,l,f,a,gd,pts' );
		foreach ( array( 'Widget Alpha', 'Widget Bravo', 'Widget Charlie' ) as $name ) {
			$this->clubs[ $name ] = $this->make_club( $name );
		}
		$this->make_match( $this->clubs['Widget Alpha'], $this->clubs['Widget Bravo'], '2', '0' );
		$this->make_match( $this->clubs['Widget Bravo'], $this->clubs['Widget Charlie'], '1', '0' );
		$this->table = $this->make_table( array_values( $this->clubs ) );
	}

	/**
	 * @param array $instance Widget instance.
	 * @return string
	 */
	private function render( $instance ) {
		$widget = new WPCM_Standings_Widget();
		ob_start();
		$widget->widget( $this->args, $instance );
		return ob_get_clean();
	}

	/**
	 * A saved instance as WPCM_Widget::update() leaves it.
	 *
	 * @param array $overrides Values to change.
	 * @return array
	 */
	private function instance( $overrides = array() ) {
		return array_merge( array(
			'title'           => 'League',
			'id'              => (string) $this->table,
			'limit'           => 7,
			'focus'           => '',
			'abbr'            => '',
			'thumb'           => '',
			'notes'           => '',
			'linkclub'        => '',
			'display_columns' => '',
			'columns'         => 'p,w,pts',
			'link_options'    => '',
			'linktext'        => 'View all standings',
			'linkpage'        => '',
		), $overrides );
	}

	public function test_renders_widget_title_and_table() {
		$html = $this->render( $this->instance() );

		$this->assertStringContainsString( '<h2>League</h2>', $html );
		$this->assertSame( array( 'p', 'w', 'pts' ), array_keys( $this->parse_headers( $html ) ) );
		$this->assertSame( array( 'Widget Alpha', 'Widget Bravo', 'Widget Charlie' ), $this->row_names( $html ) );
		$this->assertStringNotContainsString( '<h3>', $html, 'The shortcode title is not repeated in a widget.' );
	}

	public function test_widget_defaults_hide_crest_and_links() {
		$html = $this->render( $this->instance() );

		$this->assertStringNotContainsString( 'crest', $html );
		$this->assertStringNotContainsString( '<a href', $html );
	}

	public function test_linkclub_checkbox_maps_to_link_club() {
		$html = $this->render( $this->instance( array( 'linkclub' => '1' ) ) );

		$this->assertStringContainsString( 'href="' . get_permalink( $this->clubs['Widget Bravo'] ) . '"', $html );
	}

	public function test_limit_and_focus_bottom() {
		$html = $this->render( $this->instance( array(
			'limit' => 2,
			'focus' => 'bottom',
		) ) );

		$this->assertSame( array( 'Widget Bravo', 'Widget Charlie' ), $this->row_names( $html ) );
	}

	public function test_link_page() {
		$page = wp_insert_post( array(
			'post_type'   => 'page',
			'post_title'  => 'Tables',
			'post_status' => 'publish',
		) );

		$html = $this->render( $this->instance( array( 'linkpage' => (string) $page ) ) );

		$this->assertStringContainsString( get_page_link( $page ), $html );
		$this->assertStringContainsString( 'View all standings', $html );
	}

	/**
	 * Instance values were pasted into the shortcode string unescaped, so a
	 * closing bracket in the link text ended the shortcode early: the table
	 * lost its type="widget" and the rest of the attributes leaked onto the
	 * page as text.
	 */
	public function test_link_text_with_bracket_does_not_break_shortcode() {
		$page = wp_insert_post( array(
			'post_type'   => 'page',
			'post_title'  => 'Tables',
			'post_status' => 'publish',
		) );

		$html = $this->render( $this->instance( array(
			'linkpage' => (string) $page,
			'linktext' => 'Full table [2026]',
		) ) );

		$this->assertStringNotContainsString( 'type="widget"', $html );
		$this->assertStringContainsString( 'Full table [2026]', html_entity_decode( $html ) );
		$this->assertCount( 3, $this->parse_rows( $html ) );
	}

	public function test_link_text_with_quotes_survives() {
		$page = wp_insert_post( array(
			'post_type'   => 'page',
			'post_title'  => 'Tables',
			'post_status' => 'publish',
		) );

		$html = $this->render( $this->instance( array(
			'linkpage' => (string) $page,
			'linktext' => 'The "full" table',
		) ) );

		$this->assertStringContainsString( 'The "full" table', html_entity_decode( $html ) );
		$this->assertSame( array( 'p', 'w', 'pts' ), array_keys( $this->parse_headers( $html ) ), 'Attributes after the quote must still be parsed.' );
	}

	public function test_widget_output_is_not_cached() {
		update_option( 'wpcm_disable_cache', 'no' );

		$first = $this->render( $this->instance() );
		$this->make_match( $this->clubs['Widget Charlie'], $this->clubs['Widget Alpha'], '5', '0' );

		$this->assertNotSame( $first, $this->render( $this->instance() ) );
	}

	public function test_settings_declare_expected_fields() {
		$widget = new WPCM_Standings_Widget();

		// The widget sets $widget_idbase, which WPCM_Widget never reads (it passes
		// $widget_id), so WP derives the id base from the class name. Saved widgets
		// live under that id, so it must not change.
		$this->assertSame( 'wpcm_standings_widget', $widget->id_base );
		$this->assertSame(
			array( 'title', 'id', 'limit', 'focus', 'abbr', 'thumb', 'notes', 'linkclub', 'display_columns', 'columns', 'link_options', 'linktext', 'linkpage' ),
			array_keys( $widget->settings )
		);
	}

	public function test_update_stores_columns_as_comma_list() {
		$widget   = new WPCM_Standings_Widget();
		$instance = $widget->update( array_merge( $this->instance(), array(
			'columns' => array( 'p', 'pts' ),
			'limit'   => '0',
		) ), array() );

		$this->assertSame( 'p,pts', $instance['columns'] );
		$this->assertSame( 1, $instance['limit'], 'The number field enforces its minimum of 1.' );
	}
}

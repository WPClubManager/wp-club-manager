<?php
/**
 * WPCM_Admin_Settings: request helper, field output and field saving.
 */

require_once __DIR__ . '/AdminTestHelpers.php';

class AdminSettingsFieldsTest extends WPCMTestCase {

	use AdminTestHelpersTrait;

	public function _setUp() {
		parent::_setUp();
		$this->admin_set_up();
		$this->load_admin_functions();
	}

	public function _tearDown() {
		$this->admin_tear_down();
		parent::_tearDown();
	}

	/**
	 * Save one field definition with the given posted value.
	 */
	private function save_field( array $field, $posted = null ) {
		$data = array( '_wpnonce' => 'x' );
		if ( null !== $posted ) {
			$data[ $field['id'] ] = $posted;
		}
		$this->set_post( $data );

		return WPCM_Admin_Settings::save_fields( array( $field ) );
	}

	/**
	 * Render fields and return the HTML.
	 */
	private function render( array $fields ) {
		ob_start();
		WPCM_Admin_Settings::output_fields( $fields );
		return ob_get_clean();
	}

	// ---------------------------------------------------------------------
	// get_request_var()
	// ---------------------------------------------------------------------

	public function test_get_request_var_returns_null_when_missing() {
		$this->assertNull( WPCM_Admin_Settings::get_request_var( 'nope' ) );
	}

	public function test_get_request_var_unslashes_post_value() {
		$this->set_post( array( 'name' => "O'Brien" ) );
		$this->assertSame( "O'Brien", WPCM_Admin_Settings::get_request_var( 'name' ) );
	}

	public function test_get_request_var_rejects_wrong_shape() {
		$this->set_post(
			array(
				'scalar' => 'a',
				'list'   => array( 'a', 'b' ),
			)
		);
		$this->assertFalse( WPCM_Admin_Settings::get_request_var( 'scalar', true ) );
		$this->assertFalse( WPCM_Admin_Settings::get_request_var( 'list' ) );
		$this->assertSame( array( 'a', 'b' ), WPCM_Admin_Settings::get_request_var( 'list', true ) );
	}

	public function test_get_request_var_reads_get() {
		$this->set_get( array( 'tab' => 'players' ) );
		$this->assertSame( 'players', WPCM_Admin_Settings::get_request_var( 'tab', false, 'get' ) );
		$this->assertNull( WPCM_Admin_Settings::get_request_var( 'tab' ) );
	}

	// ---------------------------------------------------------------------
	// save_fields()
	// ---------------------------------------------------------------------

	public function test_save_fields_does_nothing_without_nonce() {
		update_option( 'wpcm_admin_test_text', 'before' );
		$this->set_post( array( 'wpcm_admin_test_text' => 'after' ) );

		$result = WPCM_Admin_Settings::save_fields(
			array(
				array(
					'id'   => 'wpcm_admin_test_text',
					'type' => 'text',
				),
			)
		);

		$this->assertFalse( $result );
		$this->assertSame( 'before', get_option( 'wpcm_admin_test_text' ) );
	}

	public function test_text_field_is_sanitised() {
		$this->save_field(
			array(
				'id'   => 'wpcm_admin_test_text',
				'type' => 'text',
			),
			'<script>alert(1)</script>Hello '
		);
		$this->assertSame( 'Hello', get_option( 'wpcm_admin_test_text' ) );
	}

	public function test_text_field_keeps_zero() {
		// Points for a loss, or a zoom level, can legitimately be 0. It used to be saved as ''.
		$this->save_field(
			array(
				'id'   => 'wpcm_admin_test_number',
				'type' => 'number',
			),
			'0'
		);
		$this->assertSame( '0', get_option( 'wpcm_admin_test_number' ) );
	}

	public function test_missing_text_field_saves_blank() {
		update_option( 'wpcm_admin_test_text', 'old' );
		$this->save_field(
			array(
				'id'   => 'wpcm_admin_test_text',
				'type' => 'text',
			)
		);
		$this->assertSame( '', get_option( 'wpcm_admin_test_text' ) );
	}

	public function test_checkbox_saves_yes_and_no() {
		$field = array(
			'id'   => 'wpcm_admin_test_cb',
			'type' => 'checkbox',
		);
		$this->save_field( $field, '1' );
		$this->assertSame( 'yes', get_option( 'wpcm_admin_test_cb' ) );

		$this->save_field( $field );
		$this->assertSame( 'no', get_option( 'wpcm_admin_test_cb' ) );
	}

	public function test_textarea_keeps_safe_html_only() {
		$this->save_field(
			array(
				'id'   => 'wpcm_admin_test_textarea',
				'type' => 'textarea',
			),
			'<strong>Bold</strong><script>x</script>'
		);
		$this->assertStringStartsWith( '<strong>Bold</strong>', get_option( 'wpcm_admin_test_textarea' ) );
		$this->assertStringNotContainsString( '<script', get_option( 'wpcm_admin_test_textarea' ) );
	}

	public function test_select_rejects_value_not_in_options() {
		$field = array(
			'id'      => 'wpcm_admin_test_select',
			'type'    => 'select',
			'default' => 'a',
			'options' => array(
				'a' => 'A',
				'b' => 'B',
			),
		);

		$this->save_field( $field, 'b' );
		$this->assertSame( 'b', get_option( 'wpcm_admin_test_select' ) );

		$this->save_field( $field, 'evil' );
		$this->assertSame( 'a', get_option( 'wpcm_admin_test_select' ) );
	}

	public function test_radio_rejects_value_not_in_options() {
		$field = array(
			'id'      => 'wpcm_admin_test_radio',
			'type'    => 'radio',
			'default' => 'left',
			'options' => array(
				'left'  => 'Left',
				'right' => 'Right',
			),
		);
		$this->save_field( $field, 'middle' );
		$this->assertSame( 'left', get_option( 'wpcm_admin_test_radio' ) );
	}

	public function test_multiselect_saves_clean_array() {
		$this->save_field(
			array(
				'id'      => 'wpcm_admin_test_multi',
				'type'    => 'multiselect',
				'options' => array(
					'1' => 'One',
					'2' => 'Two',
				),
			),
			array( '1', '<b>2</b>' )
		);
		$this->assertSame( array( '1', '2' ), get_option( 'wpcm_admin_test_multi' ) );
	}

	public function test_multiselect_missing_saves_empty_array() {
		$this->save_field(
			array(
				'id'   => 'wpcm_admin_test_multi',
				'type' => 'multiselect',
			)
		);
		$this->assertSame( array(), get_option( 'wpcm_admin_test_multi' ) );
	}

	public function test_standings_columns_saved_as_string() {
		$this->save_field(
			array(
				'id'   => 'wpcm_admin_test_cols',
				'type' => 'standings_columns',
			),
			'p,w,d,l'
		);
		$this->assertSame( 'p,w,d,l', get_option( 'wpcm_admin_test_cols' ) );
	}

	public function test_image_width_saved_and_defaulted() {
		$field = array(
			'id'      => 'wpcm_admin_test_img',
			'type'    => 'image_width',
			'default' => array(
				'width'  => 100,
				'height' => 50,
				'crop'   => 1,
			),
		);

		$this->save_field(
			$field,
			array(
				'width'  => '300',
				'height' => '200',
			)
		);
		$this->assertSame(
			array(
				'width'  => '300',
				'height' => '200',
				'crop'   => 0,
			),
			get_option( 'wpcm_admin_test_img' )
		);

		// A scalar where an array is expected used to raise warnings; now the default is used.
		$this->save_field( $field, 'garbage' );
		$this->assertSame( $field['default'], get_option( 'wpcm_admin_test_img' ) );
	}

	public function test_array_style_option_id_is_merged() {
		update_option( 'wpcm_admin_test_group', array( 'keep' => 'me' ) );
		$this->set_post(
			array(
				'_wpnonce'               => 'x',
				'wpcm_admin_test_group'  => array( 'new' => 'value' ),
			)
		);
		WPCM_Admin_Settings::save_fields(
			array(
				array(
					'id'   => 'wpcm_admin_test_group[new]',
					'type' => 'text',
				),
			)
		);

		// get_request_var('wpcm_admin_test_group[new]') is not set, so value is blank but the key is kept.
		$saved = get_option( 'wpcm_admin_test_group' );
		$this->assertSame( 'me', $saved['keep'] );
		$this->assertArrayHasKey( 'new', $saved );
	}

	// ---------------------------------------------------------------------
	// output_fields()
	// ---------------------------------------------------------------------

	public function test_custom_attributes_are_not_double_escaped() {
		$html = $this->render(
			array(
				array(
					'id'                => 'wpcm_admin_test_num',
					'type'              => 'number',
					'title'             => 'Num',
					'custom_attributes' => array(
						'min'  => '0',
						'step' => '1',
					),
				),
			)
		);

		$this->assertStringContainsString( 'min="0"', $html );
		$this->assertStringNotContainsString( '&quot;', $html );
	}

	public function test_custom_attribute_values_are_escaped() {
		$html = $this->render(
			array(
				array(
					'id'                => 'wpcm_admin_test_num',
					'type'              => 'text',
					'title'             => 'Num',
					'custom_attributes' => array(
						'data-x' => '"><script>',
					),
				),
			)
		);

		$this->assertStringNotContainsString( '"><script>', $html );
	}

	public function test_multiselect_marks_saved_values_selected() {
		update_option( 'wpcm_admin_test_multi', array( '2' ) );
		$html = $this->render(
			array(
				array(
					'id'      => 'wpcm_admin_test_multi',
					'type'    => 'multiselect',
					'title'   => 'Multi',
					'options' => array(
						1 => 'One',
						2 => 'Two',
					),
				),
			)
		);

		$this->assertMatchesRegularExpression( '/value="2"[^>]*selected/', $html );
		$this->assertDoesNotMatchRegularExpression( '/value="1"[^>]*selected/', $html );
	}

	public function test_map_text_fields_render_as_text_inputs() {
		$html = $this->render(
			array(
				array(
					'id'    => 'wpcm_admin_test_osm',
					'type'  => 'osm_text',
					'title' => 'OSM',
				),
				array(
					'id'    => 'wpcm_admin_test_gmap',
					'type'  => 'gmap_text',
					'title' => 'Gmap',
				),
				array(
					'id'    => 'wpcm_admin_test_zoom',
					'type'  => 'map_zoom',
					'title' => 'Zoom',
				),
			)
		);

		$this->assertMatchesRegularExpression( '/name="wpcm_admin_test_osm"[^>]*type="text"|type="text"[^>]*name="wpcm_admin_test_osm"/', $html );
		$this->assertMatchesRegularExpression( '/name="wpcm_admin_test_gmap"[^>]*type="text"|type="text"[^>]*name="wpcm_admin_test_gmap"/', $html );
		$this->assertMatchesRegularExpression( '/name="wpcm_admin_test_zoom"[^>]*type="number"|type="number"[^>]*name="wpcm_admin_test_zoom"/', $html );
	}

	public function test_standings_columns_field_renders_without_fatal() {
		// implode( array, ',' ) used to throw a TypeError on PHP 8.
		delete_option( 'wpcm_admin_test_cols' );
		$html = $this->render(
			array(
				array(
					'id'    => 'wpcm_admin_test_cols',
					'type'  => 'standings_columns',
					'title' => 'Columns',
				),
			)
		);
		$this->assertStringContainsString( 'wpcm_admin_test_cols', $html );

		update_option( 'wpcm_admin_test_cols', 'p,w' );
		$html = $this->render(
			array(
				array(
					'id'    => 'wpcm_admin_test_cols',
					'type'  => 'standings_columns',
					'title' => 'Columns',
				),
			)
		);
		$this->assertStringContainsString( 'p,w', $html );
	}

	public function test_license_key_field_renders_deactivate_only_when_valid() {
		$field = array(
			'id'      => 'wpcm_admin_test_license_key',
			'type'    => 'license_key',
			'name'    => 'Test License',
			'options' => array( 'is_valid_license_option' => 'wpcm_admin_test_license_active' ),
		);

		$html = $this->render( array( $field ) );
		$this->assertStringNotContainsString( '_deactivate', $html );
		$this->assertStringContainsString( 'wpcm_admin_test_license_key-nonce', $html );

		update_option( 'wpcm_admin_test_license_active', 'valid' );
		$html = $this->render( array( $field ) );
		$this->assertStringContainsString( 'wpcm_admin_test_license_key_deactivate', $html );
	}

	// ---------------------------------------------------------------------
	// save() and output()
	// ---------------------------------------------------------------------

	public function test_save_dies_on_bad_nonce() {
		$this->login_as( 'administrator' );
		$this->catch_wp_die();
		$this->set_post( array( '_wpnonce' => 'bad' ) );

		list( , $caught ) = $this->run_capturing( array( 'WPCM_Admin_Settings', 'save' ) );
		$this->assertInstanceOf( AdminDieException::class, $caught );
	}

	public function test_save_dies_without_capability() {
		$this->login_as( 'subscriber' );
		$this->catch_wp_die();
		$this->set_post( array( '_wpnonce' => wp_create_nonce( 'wpclubmanager-settings' ) ) );

		$fired = did_action( 'wpclubmanager_update_options' );
		list( , $caught ) = $this->run_capturing( array( 'WPCM_Admin_Settings', 'save' ) );

		$this->assertInstanceOf( AdminDieException::class, $caught );
		$this->assertSame( $fired, did_action( 'wpclubmanager_update_options' ) );
	}

	public function test_save_runs_tab_actions_for_manager() {
		global $current_tab;
		$current_tab = 'admintest';
		$this->login_as( 'administrator' );
		$this->set_post( array( '_wpnonce' => wp_create_nonce( 'wpclubmanager-settings' ) ) );

		$fired = did_action( 'wpclubmanager_settings_save_admintest' );
		WPCM_Admin_Settings::save();

		$this->assertSame( $fired + 1, did_action( 'wpclubmanager_settings_save_admintest' ) );
	}

	public function test_output_shows_error_and_message_from_query() {
		$this->login_as( 'administrator' );
		$this->set_get(
			array(
				'tab'          => 'general',
				'wpcm_error'   => 'Broken thing',
				'wpcm_message' => 'Saved thing',
			)
		);

		ob_start();
		WPCM_Admin_Settings::output();
		$html = ob_get_clean();

		// The error used to be read from wpcm_message, so a real error never showed.
		$this->assertStringContainsString( 'Broken thing', $html );
	}

	public function test_configure_sport_handles_missing_stats_labels() {
		WPCM_Admin_Settings::configure_sport( array( 'terms' => array() ) );
		$this->assertSame( '0', (string) get_option( 'wpcm_primary_result' ) );
	}

	public function test_configure_sport_sets_stat_options() {
		WPCM_Admin_Settings::configure_sport(
			array(
				'terms'        => array(),
				'stats_labels' => array( 'admintest' => 'Admin test' ),
			)
		);
		$this->assertSame( 'yes', get_option( 'wpcm_show_stats_admintest' ) );
		$this->assertSame( 'yes', get_option( 'wpcm_match_show_stats_admintest' ), 'The match templates need this option too.' );
	}

	public function test_configure_sport_keeps_a_match_column_switched_off() {
		// What the Matches tab stores for an unticked box.
		update_option( 'wpcm_match_show_stats_admintest', 'no' );

		WPCM_Admin_Settings::configure_sport(
			array(
				'terms'        => array(),
				'stats_labels' => array( 'admintest' => 'Admin test' ),
			)
		);

		$this->assertSame( 'no', get_option( 'wpcm_match_show_stats_admintest' ) );
	}
}

<?php
/**
 * Settings export/import (WPCM_Settings_Tools).
 */

require_once __DIR__ . '/AdminTestHelpers.php';

class AdminSettingsToolsTest extends WPCMTestCase {

	use AdminTestHelpersTrait;

	public function _setUp() {
		parent::_setUp();
		$this->admin_set_up();
		$this->load_admin_functions();
		WPCM_Admin_Settings::get_settings_pages();
		$_FILES = array();
	}

	public function _tearDown() {
		$_FILES = array();
		$this->admin_tear_down();
		parent::_tearDown();
	}

	private function messages( $name ) {
		$prop = new ReflectionProperty( 'WPCM_Admin_Settings', $name );
		$prop->setAccessible( true );
		$value = $prop->getValue();
		$prop->setValue( null, array() );

		return $value;
	}

	public function test_export_leaves_out_licence_keys_and_status() {
		update_option( 'wpcm_sponsors_pro_license_key', 'SECRET-KEY' );
		update_option( 'wpcm_sponsors_pro_license_active', 'valid' );
		update_option( 'wpcm_install_date', '2020-01-01' );
		update_option( 'wpcm_admin_test_setting', 'kept' );

		$data = WPCM_Settings_Tools::get_export_data();

		$this->assertArrayNotHasKey( 'wpcm_sponsors_pro_license_key', $data, 'Licence keys are secrets and must not be in a shareable file.' );
		$this->assertArrayNotHasKey( 'wpcm_sponsors_pro_license_active', $data );
		$this->assertArrayNotHasKey( 'wpcm_install_date', $data );
		$this->assertSame( 'kept', $data['wpcm_admin_test_setting'] );
	}

	public function test_import_cannot_mark_a_licence_valid() {
		delete_option( 'wpcm_sponsors_pro_license_active' );

		$result = WPCM_Settings_Tools::import_settings(
			array(
				'wpcm_sponsors_pro_license_active' => 'valid',
				'wpcm_sponsors_pro_license_key'    => 'stolen',
				'wpcm_admin_test_setting'          => 'imported',
			)
		);

		$this->assertTrue( $result );
		$this->assertFalse( get_option( 'wpcm_sponsors_pro_license_active' ) );
		$this->assertFalse( get_option( 'wpcm_sponsors_pro_license_key' ) );
		$this->assertSame( 'imported', get_option( 'wpcm_admin_test_setting' ) );
	}

	public function test_import_ignores_foreign_and_numeric_keys() {
		$before = get_option( 'blogname' );

		$result = WPCM_Settings_Tools::import_settings(
			array(
				'blogname' => 'Hacked',
				0          => 'x',
			)
		);

		$this->assertFalse( $result );
		$this->assertSame( $before, get_option( 'blogname' ) );
	}

	public function test_import_cleans_nested_values() {
		WPCM_Settings_Tools::import_settings(
			array(
				'wpcm_admin_test_nested' => array( 'a' => '<script>x</script>ok' ),
			)
		);

		$saved = get_option( 'wpcm_admin_test_nested' );
		$this->assertStringNotContainsString( '<script>', $saved['a'] );
	}

	public function test_validate_import_json() {
		$this->assertWPError( WPCM_Settings_Tools::validate_import_json( '{bad' ) );
		$this->assertWPError( WPCM_Settings_Tools::validate_import_json( '"string"' ) );
		$this->assertSame( array( 'wpcm_a' => 1 ), WPCM_Settings_Tools::validate_import_json( '{"wpcm_a":1}' ) );
	}

	public function test_save_needs_nonce_and_capability() {
		$tools = new WPCM_Settings_Tools();

		$this->login_as( 'subscriber' );
		$this->set_post( array( '_wpnonce' => wp_create_nonce( 'wpclubmanager-settings' ) ) );
		$tools->save();
		$this->assertSame( array(), $this->messages( 'errors' ), 'Subscribers get no further than the capability check.' );

		$this->login_as( 'administrator' );
		$this->set_post( array( '_wpnonce' => 'bad' ) );
		$tools->save();
		$this->assertSame( array(), $this->messages( 'errors' ) );
	}

	public function test_save_without_file_reports_error() {
		$tools = new WPCM_Settings_Tools();
		$this->login_as( 'administrator' );
		$this->set_post( array( '_wpnonce' => wp_create_nonce( 'wpclubmanager-settings' ) ) );

		$tools->save();

		$this->assertSame( array( 'Please select a JSON file to import.' ), $this->messages( 'errors' ) );
	}

	public function test_save_rejects_file_that_was_not_uploaded() {
		$tools = new WPCM_Settings_Tools();
		$this->login_as( 'administrator' );
		$this->set_post( array( '_wpnonce' => wp_create_nonce( 'wpclubmanager-settings' ) ) );
		$_FILES['wpcm_import_file'] = array(
			'tmp_name' => ABSPATH . 'wp-config.php',
			'error'    => 0,
		);

		$tools->save();

		$this->assertSame( array( 'The uploaded file could not be read. Please try again.' ), $this->messages( 'errors' ) );
	}

	public function test_output_has_export_link_with_nonce() {
		$tools = new WPCM_Settings_Tools();
		ob_start();
		$tools->output();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'action=wpcm_export_settings', $html );
		$this->assertStringContainsString( '_wpnonce=', $html );
		$this->assertStringContainsString( 'name="wpcm_import_file"', $html );
	}
}

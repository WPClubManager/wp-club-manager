<?php
/**
 * WPCM_License and WPCM_Plugin_Updater, with all HTTP stubbed.
 */

require_once __DIR__ . '/AdminTestHelpers.php';

if ( ! class_exists( 'AdminTestWakeupProbe' ) ) {
	/**
	 * Records whether it was ever unserialized.
	 */
	class AdminTestWakeupProbe {
		/** @var bool */
		public static $woken = false;

		public function __wakeup() {
			self::$woken = true;
		}
	}
}

class AdminLicenseTest extends WPCMTestCase {

	use AdminTestHelpersTrait;

	const KEY_OPTION    = 'wpcm_admin_test_license_key';
	const ACTIVE_OPTION = 'wpcm_admin_test_license_active';

	public function _setUp() {
		parent::_setUp();
		$this->admin_set_up();
		$this->load_admin_functions();
		require_once WPCM()->plugin_path() . '/includes/class-wpcm-license.php';
		require_once WPCM()->plugin_path() . '/includes/WPCM_Plugin_Updater.php';
		delete_transient( 'wpclubmanager_license_error' );
	}

	public function _tearDown() {
		$this->admin_tear_down();
		parent::_tearDown();
	}

	private function make_license( $optname = null ) {
		return new WPCM_License( WPCM()->plugin_path() . '/wpcm-admin-test/wpcm-admin-test.php', 'Admin Test', '1.0', 'WPCM', $optname );
	}

	private function license_property( $license ) {
		$prop = new ReflectionProperty( 'WPCM_License', 'license' );
		$prop->setAccessible( true );

		return $prop->getValue( $license );
	}

	private function post_license_form( array $extra = array() ) {
		$this->set_post(
			array_merge(
				array(
					self::KEY_OPTION            => ' KEY-123 ',
					self::KEY_OPTION . '-nonce' => wp_create_nonce( self::KEY_OPTION . '-nonce' ),
				),
				$extra
			)
		);
	}

	// ---------------------------------------------------------------------
	// Constructor
	// ---------------------------------------------------------------------

	public function test_license_uses_saved_key_not_option_name() {
		update_option( self::KEY_OPTION, ' saved-key ' );
		$license = $this->make_license();

		// It used to be the literal string "wpcm_admin_test_license_key".
		$this->assertSame( 'saved-key', $this->license_property( $license ) );
	}

	public function test_legacy_option_name_is_used_when_no_key_saved() {
		delete_option( self::KEY_OPTION );
		update_option( 'wpcm_admin_test_old_key', 'legacy-key' );
		$license = $this->make_license( 'wpcm_admin_test_old_key' );

		$this->assertSame( 'legacy-key', $this->license_property( $license ) );
	}

	public function test_settings_adds_license_field() {
		$license  = $this->make_license();
		$settings = $license->settings( array() );

		$this->assertSame( self::KEY_OPTION, $settings[0]['id'] );
		$this->assertSame( 'license_key', $settings[0]['type'] );
		$this->assertSame( self::ACTIVE_OPTION, $settings[0]['options']['is_valid_license_option'] );
	}

	// ---------------------------------------------------------------------
	// Activation
	// ---------------------------------------------------------------------

	public function test_activation_stores_status_and_verifies_ssl() {
		$this->login_as( 'administrator' );
		$license = $this->make_license();
		$log     = $this->stub_http(
			$this->http_json(
				array(
					'success' => true,
					'license' => 'valid',
				)
			)
		);
		$this->post_license_form();

		$license->activate_license();

		$this->assertSame( 'valid', get_option( self::ACTIVE_OPTION ) );
		$this->assertCount( 1, $log );
		$this->assertSame( 'KEY-123', $log[0]['args']['body']['license'] );
		$this->assertSame( 'activate_license', $log[0]['args']['body']['edd_action'] );
		$this->assertNotFalse( $log[0]['args']['sslverify'], 'License calls must verify the SSL certificate.' );
	}

	public function test_activation_failure_sets_error_transient() {
		$this->login_as( 'administrator' );
		$license = $this->make_license();
		$this->stub_http(
			$this->http_json(
				array(
					'success' => false,
					'license' => 'invalid',
					'error'   => 'expired',
				)
			)
		);
		$this->post_license_form();

		$license->activate_license();

		$this->assertSame( 'invalid', get_option( self::ACTIVE_OPTION ) );
		$error = get_transient( 'wpclubmanager_license_error' );
		$this->assertSame( 'expired', $error->error );
	}

	public function test_activation_ignores_non_json_response() {
		$this->login_as( 'administrator' );
		$license = $this->make_license();
		$this->stub_http( $this->http_json( '<html>Maintenance</html>' ) );
		$this->post_license_form();

		// Used to raise "Attempt to read property on null" and store null.
		$license->activate_license();

		$this->assertFalse( get_option( self::ACTIVE_OPTION ) );
	}

	public function test_activation_needs_capability() {
		$this->login_as( 'subscriber' );
		$license = $this->make_license();
		$log     = $this->stub_http( $this->http_json( array( 'license' => 'valid' ) ) );
		$this->post_license_form();

		$license->activate_license();

		$this->assertCount( 0, $log );
		$this->assertFalse( get_option( self::ACTIVE_OPTION ) );
	}

	public function test_activation_dies_on_bad_nonce() {
		$this->login_as( 'administrator' );
		$this->catch_wp_die();
		$license = $this->make_license();
		$log     = $this->stub_http( $this->http_json( array( 'license' => 'valid' ) ) );
		$this->post_license_form( array( self::KEY_OPTION . '-nonce' => 'bad' ) );

		list( , $caught ) = $this->run_capturing( array( $license, 'activate_license' ) );

		$this->assertInstanceOf( AdminDieException::class, $caught );
		$this->assertCount( 0, $log );
	}

	public function test_activation_skipped_when_already_valid() {
		$this->login_as( 'administrator' );
		update_option( self::ACTIVE_OPTION, 'valid' );
		$license = $this->make_license();
		$log     = $this->stub_http( $this->http_json( array( 'license' => 'valid' ) ) );
		$this->post_license_form();

		$license->activate_license();

		$this->assertCount( 0, $log );
	}

	// ---------------------------------------------------------------------
	// Deactivation
	// ---------------------------------------------------------------------

	public function test_deactivation_sends_saved_key() {
		$this->login_as( 'administrator' );
		update_option( self::KEY_OPTION, 'saved-key' );
		update_option( self::ACTIVE_OPTION, 'valid' );
		$license = $this->make_license();
		$log     = $this->stub_http( $this->http_json( array( 'success' => true ) ) );
		$this->post_license_form( array( self::KEY_OPTION . '_deactivate' => 'Deactivate' ) );

		$license->deactivate_license();

		$this->assertCount( 1, $log );
		// It used to send the option name as the licence key, so the store never freed the activation.
		$this->assertSame( 'saved-key', $log[0]['args']['body']['license'] );
		$this->assertSame( 'deactivate_license', $log[0]['args']['body']['edd_action'] );
		$this->assertFalse( get_option( self::ACTIVE_OPTION ) );
	}

	public function test_deactivation_needs_capability() {
		$this->login_as( 'subscriber' );
		update_option( self::ACTIVE_OPTION, 'valid' );
		$license = $this->make_license();
		$log     = $this->stub_http( $this->http_json( array( 'success' => true ) ) );
		$this->post_license_form( array( self::KEY_OPTION . '_deactivate' => 'Deactivate' ) );

		$license->deactivate_license();

		$this->assertCount( 0, $log );
		$this->assertSame( 'valid', get_option( self::ACTIVE_OPTION ) );
	}

	// ---------------------------------------------------------------------
	// Notices
	// ---------------------------------------------------------------------

	public function test_notices_show_license_error_on_licenses_tab() {
		$license = $this->make_license();
		set_transient( 'wpclubmanager_license_error', (object) array( 'error' => 'no_activations_left' ), 100 );
		$this->set_get(
			array(
				'page' => 'wpcm-settings',
				'tab'  => 'licenses',
			)
		);

		ob_start();
		$license->notices();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'does not have any activations left', $html );
		$this->assertFalse( get_transient( 'wpclubmanager_license_error' ) );
	}

	public function test_notices_silent_elsewhere() {
		$license = $this->make_license();
		set_transient( 'wpclubmanager_license_error', (object) array( 'error' => 'expired' ), 100 );
		$this->set_get( array( 'page' => 'wpcm-dashboard' ) );

		ob_start();
		$license->notices();
		$this->assertSame( '', ob_get_clean() );
	}

	// ---------------------------------------------------------------------
	// Updater
	// ---------------------------------------------------------------------

	private function make_updater( $license = 'abc' ) {
		return new WPCM_Plugin_Updater(
			'https://store.example.test',
			WP_PLUGIN_DIR . '/wpcm-admin-test/wpcm-admin-test.php',
			array(
				'version'   => '1.0',
				'license'   => $license,
				'item_name' => 'Admin Test',
				'author'    => 'WPCM',
			)
		);
	}

	public function test_updater_reports_new_version() {
		$log     = $this->stub_http(
			$this->http_json(
				array(
					'new_version' => '2.0',
					'package'     => 'https://store.example.test/file.zip',
					'sections'    => serialize( array( 'changelog' => 'Fixed things' ) ), // phpcs:ignore
				)
			)
		);
		$updater = $this->make_updater();

		$result = $updater->check_update( new stdClass() );

		// api_request() always returned false, so add-ons never saw an update.
		$this->assertCount( 1, $log );
		$this->assertNotFalse( $log[0]['args']['sslverify'] );
		$this->assertSame( 'abc', $log[0]['args']['body']['license'] );
		$this->assertSame( '2.0', $result->response['wpcm-admin-test/wpcm-admin-test.php']->new_version );
		$this->assertSame( array( 'changelog' => 'Fixed things' ), $result->response['wpcm-admin-test/wpcm-admin-test.php']->sections );
	}

	public function test_updater_skips_same_version() {
		$this->stub_http(
			$this->http_json(
				array(
					'new_version' => '1.0',
					'sections'    => 'a:0:{}',
				)
			)
		);
		$result = $this->make_updater()->check_update( new stdClass() );

		$this->assertTrue( empty( $result->response ) );
		$this->assertSame( '1.0', $result->checked['wpcm-admin-test/wpcm-admin-test.php'] );
	}

	public function test_updater_without_license_makes_no_request() {
		$log = $this->stub_http( $this->http_json( array() ) );
		$this->make_updater( '' )->check_update( new stdClass() );

		$this->assertCount( 0, $log );
	}

	public function test_plugins_api_filter_returns_info_for_own_slug_only() {
		$this->stub_http(
			$this->http_json(
				array(
					'name'        => 'Admin Test',
					'new_version' => '2.0',
					'sections'    => serialize( array( 'description' => 'Desc' ) ), // phpcs:ignore
				)
			)
		);
		$updater = $this->make_updater();

		$other = $updater->plugins_api_filter( false, 'plugin_information', (object) array( 'slug' => 'something-else' ) );
		$this->assertFalse( $other );

		$info = $updater->plugins_api_filter( false, 'plugin_information', (object) array( 'slug' => 'wpcm-admin-test' ) );
		$this->assertSame( 'Admin Test', $info->name );
		$this->assertSame( array( 'description' => 'Desc' ), $info->sections );
	}

	public function test_updater_http_error_returns_transient_unchanged() {
		$this->stub_http( new WP_Error( 'http_request_failed', 'down' ) );
		$data = new stdClass();

		$result = $this->make_updater()->check_update( $data );

		$this->assertSame( $data, $result );
		$this->assertTrue( empty( $result->response ) );
	}

	public function test_unserialize_sections_never_builds_objects() {
		AdminTestWakeupProbe::$woken = false;
		$payload                     = serialize( array( 'x' => new AdminTestWakeupProbe() ) ); // phpcs:ignore

		$sections = WPCM_Plugin_Updater::unserialize_sections( $payload );

		$this->assertFalse( AdminTestWakeupProbe::$woken, 'A remote response must not be able to instantiate classes.' );
		$this->assertIsArray( $sections );
	}

	public function test_unserialize_sections_handles_json_objects_and_junk() {
		$this->assertSame( array( 'a' => 'b' ), WPCM_Plugin_Updater::unserialize_sections( (object) array( 'a' => 'b' ) ) );
		$this->assertSame( array(), WPCM_Plugin_Updater::unserialize_sections( 'not serialized' ) );
		$this->assertSame( array(), WPCM_Plugin_Updater::unserialize_sections( null ) );
	}
}

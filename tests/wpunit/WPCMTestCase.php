<?php
/**
 * Base test case for all WP Club Manager unit tests.
 */

class WPCMTestCase extends \Codeception\TestCase\WPTestCase {

	/**
	 * Start the WordPress test transaction before _setUp() runs.
	 *
	 * wp-browser 3 runs Codeception's _setUp() first and WordPress's set_up()
	 * (which starts the DB transaction and backs up hooks) second. Fixtures made
	 * in _setUp() were therefore committed and never rolled back, so posts and
	 * terms piled up across the whole suite and made tests depend on run order.
	 * Run WordPress's set_up() first, then _setUp(); on the way out run
	 * _tearDown() while the transaction is still open, then roll it back.
	 */
	protected function setUp(): void {
		$uploads = wp_upload_dir();
		if ( ! is_dir( $uploads['basedir'] ) ) {
			wp_mkdir_p( $uploads['basedir'] );
		}

		$this->set_up();
		$this->backupAdditionalGlobals();
		$this->call_wp_browser_private( 'recordAttachmentAddedDuringTest' );

		\Codeception\PHPUnit\TestCase::setUp();
	}

	/**
	 * Run _tearDown() inside the test transaction, then roll it back.
	 */
	protected function tearDown(): void {
		try {
			\Codeception\PHPUnit\TestCase::tearDown();

			$this->call_wp_browser_private( 'removeAttachmentsAddedDuringTest' );
			$this->restoreAdditionalGlobals();
		} finally {
			$this->tear_down();
		}
	}

	/**
	 * Call one of wp-browser's private WPTestCase helpers.
	 *
	 * @param string $method Method name.
	 */
	private function call_wp_browser_private( $method ) {
		$call = \Closure::bind(
			function () use ( $method ) {
				$this->$method();
			},
			$this,
			\lucatume\WPBrowser\TestCase\WPTestCase::class
		);
		$call();
	}

	/**
	 * Set up before each test.
	 */
	public function _setUp() {
		parent::_setUp();
	}

	/**
	 * Tear down after each test.
	 */
	public function _tearDown() {
		parent::_tearDown();
	}

	/**
	 * Load WPCM_CLI, with stand-ins for the WP-CLI classes it uses and an empty message log.
	 */
	protected function load_wp_cli() {
		if ( ! class_exists( 'WP_CLI_Command', false ) ) {
			eval( 'class WP_CLI_Command {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged
		}
		if ( ! class_exists( 'WP_CLI', false ) ) {
			eval( 'class WP_CLI { public static $log = array(); public static function confirm( $m ) { self::$log[] = "confirm"; } public static function success( $m ) { self::$log[] = "success"; } }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged
		}
		require_once WPCM_PATH . 'includes/class-wpcm-cli.php';

		if ( property_exists( 'WP_CLI', 'log' ) ) {
			WP_CLI::$log = array();
		}
	}

	/**
	 * Filter out known WordPress 6.7+ block bindings "incorrect usage" notice
	 * from twentytwentyfive theme. This fires unpredictably depending on
	 * whether block registration is triggered during the test.
	 */
	public function assertPostConditions(): void {
		// WordPress 6.7+ twentytwentyfive theme registers block bindings that
		// trigger a "doing_it_wrong" notice. Remove it before the parent checks.
		// Can't use unset() because Codeception's WPTestCase uses __get/__set.
		$caught = $this->caught_doing_it_wrong;
		unset( $caught['WP_Block_Bindings_Registry::register'] );
		$this->caught_doing_it_wrong = $caught;
		parent::assertPostConditions();
	}
}

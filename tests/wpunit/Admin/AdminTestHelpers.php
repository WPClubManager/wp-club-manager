<?php
/**
 * Shared helpers for the admin area tests.
 *
 * Not a test file (no "Test.php" suffix): each admin test requires it.
 */

if ( ! class_exists( 'AdminRedirectException' ) ) {
	/**
	 * Thrown instead of redirecting, so code after wp_redirect()/exit is never reached.
	 */
	class AdminRedirectException extends Exception {
		/** @var string */
		public $location;

		public function __construct( $location ) {
			$this->location = $location;
			parent::__construct( 'Redirect to ' . $location );
		}
	}
}

if ( ! class_exists( 'AdminDieException' ) ) {
	/**
	 * Thrown instead of wp_die().
	 */
	class AdminDieException extends Exception {
		/** @var mixed */
		public $die_message;

		public function __construct( $message ) {
			$this->die_message = $message;
			parent::__construct( is_scalar( $message ) ? (string) $message : 'wp_die' );
		}
	}
}

trait AdminTestHelpersTrait {

	/**
	 * Superglobals saved before the test.
	 *
	 * @var array
	 */
	private $admin_saved_globals = array();

	protected function admin_set_up() {
		$object_types = array();
		foreach ( $GLOBALS['wp_taxonomies'] as $name => $taxonomy ) {
			$object_types[ $name ] = $taxonomy->object_type;
		}
		$this->admin_saved_globals = array(
			'post'         => $_POST,
			'get'          => $_GET,
			'request'      => $_REQUEST,
			'object_types' => $object_types,
		);
		$this->reset_settings_notices();
		$_POST    = array();
		$_GET     = array();
		$_REQUEST = array();
	}

	protected function admin_tear_down() {
		$_POST    = $this->admin_saved_globals['post'];
		$_GET     = $this->admin_saved_globals['get'];
		$_REQUEST = $this->admin_saved_globals['request'];
		wp_set_current_user( 0 );
		$this->reset_settings_notices();

		// wpcm_flush_rewrite_rules() unregisters and re-registers the post types, which drops the
		// season/position/jobs/comp links to players, staff and matches (see findings). Put them back.
		foreach ( $this->admin_saved_globals['object_types'] as $name => $object_type ) {
			if ( isset( $GLOBALS['wp_taxonomies'][ $name ] ) ) {
				$GLOBALS['wp_taxonomies'][ $name ]->object_type = $object_type;
			}
		}
	}

	/**
	 * Clear WPCM_Admin_Settings' static error and message lists.
	 */
	protected function reset_settings_notices() {
		if ( ! class_exists( 'WPCM_Admin_Settings' ) ) {
			return;
		}
		foreach ( array( 'errors', 'messages' ) as $name ) {
			$prop = new ReflectionProperty( 'WPCM_Admin_Settings', $name );
			$prop->setAccessible( true );
			$prop->setValue( null, array() );
		}
	}

	/**
	 * Load the admin-only function files that is_admin() would load.
	 */
	protected function load_admin_functions() {
		require_once WPCM()->plugin_path() . '/includes/admin/wpcm-admin-functions.php';
		require_once WPCM()->plugin_path() . '/includes/admin/wpcm-meta-box-functions.php';
		require_once WPCM()->plugin_path() . '/includes/admin/class-wpcm-admin-settings.php';
	}

	/**
	 * Remove every hook callback that belongs to an instance of $class_name.
	 *
	 * Admin classes create themselves when their file loads, so a test that builds its own
	 * instance would otherwise run every callback more than once. Hooks are restored after
	 * each test by WPTestCase.
	 *
	 * @param string $class_name Class name.
	 */
	protected function remove_instance_hooks( $class_name ) {
		global $wp_filter;
		foreach ( $wp_filter as $hook_name => $hook ) {
			foreach ( $hook->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $callback ) {
					if ( is_array( $callback['function'] ) && is_object( $callback['function'][0] ) && $callback['function'][0] instanceof $class_name ) {
						remove_filter( $hook_name, $callback['function'], $priority );
					}
				}
			}
		}
	}

	/**
	 * Log in as a new user with the given role.
	 *
	 * @param string $role Role.
	 * @return int User ID.
	 */
	protected function login_as( $role = 'administrator' ) {
		$user_id = self::factory()->user->create( array( 'role' => $role ) );
		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * Set POST data the way WordPress sees it (slashed, mirrored into $_REQUEST).
	 *
	 * @param array $data Unslashed data.
	 */
	protected function set_post( array $data ) {
		$_POST    = wp_slash( $data );
		$_REQUEST = array_merge( $_GET, $_POST );
	}

	/**
	 * Set GET data (slashed, mirrored into $_REQUEST).
	 *
	 * @param array $data Unslashed data.
	 */
	protected function set_get( array $data ) {
		$_GET     = wp_slash( $data );
		$_REQUEST = array_merge( $_GET, $_POST );
	}

	/**
	 * Throw AdminRedirectException instead of redirecting.
	 */
	protected function catch_redirects() {
		add_filter(
			'wp_redirect',
			function ( $location ) {
				throw new AdminRedirectException( $location );
			},
			PHP_INT_MAX
		);
	}

	/**
	 * Throw AdminDieException instead of dying (normal and AJAX requests).
	 */
	protected function catch_wp_die() {
		$handler = function () {
			return function ( $message ) {
				throw new AdminDieException( $message );
			};
		};
		add_filter( 'wp_die_handler', $handler, PHP_INT_MAX );
		add_filter( 'wp_die_ajax_handler', $handler, PHP_INT_MAX );
		add_filter( 'wp_die_json_handler', $handler, PHP_INT_MAX );
	}

	/**
	 * Pretend to be an AJAX request so wp_send_json() goes through wp_die().
	 */
	protected function as_ajax() {
		add_filter( 'wp_doing_ajax', '__return_true' );
		$this->catch_wp_die();
	}

	/**
	 * Run a callable and return [ output, exception|null ].
	 *
	 * @param callable $callback Callback.
	 * @return array
	 */
	protected function run_capturing( $callback ) {
		$caught = null;
		ob_start();
		try {
			call_user_func( $callback );
		} catch ( AdminRedirectException $e ) {
			$caught = $e;
		} catch ( AdminDieException $e ) {
			$caught = $e;
		}
		$output = ob_get_clean();

		return array( $output, $caught );
	}

	/**
	 * Stub every outgoing HTTP request and record it.
	 *
	 * @param callable|array $response Response array, or callable( $args, $url ) returning one.
	 * @return ArrayObject Recorded requests (each [ 'url' => ..., 'args' => ... ]).
	 */
	protected function stub_http( $response ) {
		$log = new ArrayObject();
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $response, $log ) {
				$log[] = array(
					'url'  => $url,
					'args' => $args,
				);
				return is_callable( $response ) ? call_user_func( $response, $args, $url ) : $response;
			},
			10,
			3
		);

		return $log;
	}

	/**
	 * Build a JSON HTTP response.
	 *
	 * @param mixed $body Body to JSON encode, or a raw string.
	 * @return array
	 */
	protected function http_json( $body ) {
		return array(
			'headers'  => array(),
			'body'     => is_string( $body ) ? $body : wp_json_encode( $body ),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
		);
	}
}

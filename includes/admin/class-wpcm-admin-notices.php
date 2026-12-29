<?php
/**
 * Display notices in admin.
 *
 * @author      Clubpress
 * @category    Admin
 * @package     WPClubManager/Admin
 * @version     2.1.7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * WPCM_Admin_Notices Class
 */
class WPCM_Admin_Notices {

	/**
	 * Array of notices - name => callback
	 *
	 * @var array
	 */
	private $notices = array(
		'install'        => 'install_notice',
		'update'         => 'update_notice',
		'template_files' => 'template_file_check_notice',
		'theme_support'  => 'theme_check_notice',
		// 'club_check'        => 'club_check_notice',
		'cricket_addon'  => 'cricket_addon_notice',
		'version_update' => 'version_update_notice',
		'cricket_tables' => 'cricket_tables_notice',
	);

	/**
	 * Hook in tabs.
	 */
	public function __construct() {

		add_action( 'switch_theme', array( $this, 'reset_admin_notices' ) );
		add_action( 'wpclubmanager_installed', array( $this, 'reset_admin_notices' ) );
		add_action( 'wpclubmanager_updated', array( $this, 'reset_admin_notices' ) );
		add_action( 'wp_loaded', array( $this, 'hide_notices' ) );
		add_action( 'admin_print_styles', array( $this, 'add_notices' ) );
	}

	/**
	 * Reset notices for themes when switched or a new version of WPCM is installed
	 */
	public function reset_admin_notices() {

		if ( is_null( get_option( 'wpclubmanager_version', null ) ) ) {
			self::add_notice( 'install' );
		}

		if ( ! current_theme_supports( 'wpclubmanager' ) && ! in_array( get_option( 'template' ), wpcm_get_core_supported_themes(), true ) ) {
			self::add_notice( 'theme_support' );
		}

		self::add_notice( 'template_files' );

		if ( get_option( 'wpcm_sport' ) === 'cricket' && ! in_array( 'wpcm-cricket/wpcm-cricket.php', apply_filters( 'active_plugins', get_option( 'active_plugins' ) ), true ) ) {
			self::add_notice( 'cricket_addon' );
		}

		// Only sites upgraded from 1.x need the 2.0 notice; a fresh install has no "upgraded from" version.
		$upgraded_from = get_option( 'wpcm_version_upgraded_from' );
		if ( $upgraded_from && version_compare( $upgraded_from, '2.0.0', '<' ) ) {
			self::add_notice( 'version_update' );
		}
	}

	/**
	 * Add notices + styles if needed.
	 *
	 * @param string $name
	 */
	public static function add_notice( $name ) {

		$notices = array_unique( array_merge( (array) get_option( 'wpclubmanager_admin_notices', array() ), array( $name ) ) );
		update_option( 'wpclubmanager_admin_notices', $notices );
	}

	/**
	 * Remove a notice from being displayed
	 *
	 * @param  string $name
	 */
	public static function remove_notice( $name ) {

		$notices = array_diff( (array) get_option( 'wpclubmanager_admin_notices', array() ), array( $name ) );
		update_option( 'wpclubmanager_admin_notices', $notices );
	}

	/**
	 * See if a notice is being shown
	 *
	 * @param  string $name
	 * @return boolean
	 */
	public static function has_notice( $name ) {

		return in_array( $name, (array) get_option( 'wpclubmanager_admin_notices', array() ), true );
	}

	/**
	 * Hide a notice if the GET variable is set.
	 */
	public function hide_notices() {
		$hide_notice = WPCM_Admin_Settings::get_request_var( 'wpcm-hide-notice', false, 'get' );
		$nonce       = WPCM_Admin_Settings::get_request_var( '_wpcm_notice_nonce', false, 'get' );

		if ( isset( $hide_notice ) && isset( $nonce ) ) {
			if ( ! wp_verify_nonce( sanitize_text_field( $nonce ), 'wpclubmanager_hide_notices_nonce' ) ) {
				wp_die( esc_html__( 'Action failed. Please refresh the page and retry.', 'wp-club-manager' ) );
			}

			if ( ! current_user_can( 'manage_wpclubmanager' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown
				wp_die( esc_html__( 'Cheatin&#8217; huh?', 'wp-club-manager' ) );
			}

			$hide_notice = sanitize_text_field( $hide_notice );
			self::remove_notice( $hide_notice );
			if ( 'cricket_tables' === $hide_notice ) {
				// Only the tables the notice showed. One in the trash hasn't been seen, and still has to be
				// checked if it is restored.
				$shown  = isset( $_GET['wpcm-tables'] ) ? wp_parse_id_list( sanitize_text_field( wp_unslash( $_GET['wpcm-tables'] ) ) ) : array();
				$tables = array_values( array_diff( (array) get_option( 'wpcm_cricket_runs_tables', array() ), $shown ) );
				if ( $tables ) {
					update_option( 'wpcm_cricket_runs_tables', $tables );
				} else {
					delete_option( 'wpcm_cricket_runs_tables' );
				}
			}
			do_action( 'wpclubmanager_hide_' . $hide_notice . '_notice' );
		}
	}

	/**
	 * Add notices + styles if needed.
	 */
	public function add_notices() {

		$screen  = get_current_screen();
		$notices = (array) get_option( 'wpclubmanager_admin_notices', array() );

		// Dismissing a notice hides it for every user, so only managers may do it.
		$can_dismiss = current_user_can( 'manage_wpclubmanager' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown

		if ( $can_dismiss && ! empty( $_GET['hide_install_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$notices = array_diff( $notices, array( 'install' ) );
			update_option( 'wpclubmanager_admin_notices', $notices );
		}

		if ( $can_dismiss && ! empty( $_GET['hide_theme_support_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$notices = array_diff( $notices, array( 'theme_support' ) );
			update_option( 'wpclubmanager_admin_notices', $notices );
		}

		if ( $can_dismiss && ! empty( $_GET['hide_template_files_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$notices = array_diff( $notices, array( 'template_files' ) );
			update_option( 'wpclubmanager_admin_notices', $notices );
		}

		if ( $can_dismiss && ! empty( $_GET['hide_cricket_addon_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$notices = array_diff( $notices, array( 'cricket_addon' ) );
			update_option( 'wpclubmanager_admin_notices', $notices );
		}

		if ( $can_dismiss && ! empty( $_GET['hide_version_update_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$notices = array_diff( $notices, array( 'version_update' ) );
			update_option( 'wpclubmanager_admin_notices', $notices );
		}

		if ( in_array( 'install', $notices, true ) ) {
			wp_enqueue_style( 'wpclubmanager-activation', plugins_url( '/assets/css/activation.css', WPCM_PLUGIN_FILE ), array(), WPCM_VERSION );
			add_action( 'admin_notices', array( $this, 'install_notice' ) );
		}

		if ( in_array( 'theme_support', $notices, true ) && ! current_theme_supports( 'wpclubmanager' ) ) {
			$template    = get_option( 'template' );
			$core_themes = wpcm_get_core_supported_themes();
			if ( ! in_array( $template, $core_themes, true ) ) {
				wp_enqueue_style( 'wpclubmanager-activation', plugins_url( '/assets/css/activation.css', WPCM_PLUGIN_FILE ), array(), WPCM_VERSION );
				add_action( 'admin_notices', array( $this, 'theme_check_notice' ) );
			}
		}

		if ( in_array( 'template_files', $notices, true ) ) {
			wp_enqueue_style( 'wpclubmanager-activation', plugins_url( '/assets/css/activation.css', WPCM_PLUGIN_FILE ), array(), WPCM_VERSION );
			add_action( 'admin_notices', array( $this, 'template_file_check_notice' ) );
		}

		if ( in_array( 'cricket_addon', $notices, true ) ) {
			wp_enqueue_style( 'wpclubmanager-activation', plugins_url( '/assets/css/activation.css', WPCM_PLUGIN_FILE ), array(), WPCM_VERSION );
			add_action( 'admin_notices', array( $this, 'cricket_addon_notice' ) );
		}

		if ( in_array( 'version_update', $notices, true ) ) {
			wp_enqueue_style( 'wpclubmanager-activation', plugins_url( '/assets/css/activation.css', WPCM_PLUGIN_FILE ), array(), WPCM_VERSION );
			add_action( 'admin_notices', array( $this, 'version_update_notice' ) );
		}

		// Shown for as long as there are league tables listed, but not until the update has finished. Totals
		// are stored as differences from the automatic ones, which change until then.
		if ( get_option( 'wpcm_cricket_runs_updated' ) && get_option( 'wpcm_cricket_runs_tables' ) ) {
			wp_enqueue_style( 'wpclubmanager-activation', plugins_url( '/assets/css/activation.css', WPCM_PLUGIN_FILE ), array(), WPCM_VERSION );
			add_action( 'admin_notices', array( $this, 'cricket_tables_notice' ) );
		}
	}

	/**
	 * If we need to update, include a message with the update button
	 */
	public function install_notice() {

		if ( is_null( get_option( 'wpclubmanager_version', null ) ) ) {
			include 'views/html-notice-install.php';
		}
	}

	/**
	 * If we need to update, include a message with the update button
	 */
	public function update_notice() {

		include 'views/html-notice-update.php';
	}

	/**
	 * Show the Theme Check notice
	 */
	public function theme_check_notice() {

		if ( ! current_theme_supports( 'wpclubmanager' ) && ! in_array( get_option( 'template' ), wpcm_get_core_supported_themes(), true ) ) {
			include 'views/html-notice-theme-support.php';
		}
	}

	/**
	 * Show a notice highlighting bad template files
	 */
	public function template_file_check_notice() {

		$core_templates = WPCM_Admin_Status::scan_template_files( WPCM()->plugin_path() . '/templates' );
		$outdated       = false;

		foreach ( $core_templates as $file ) {
			$theme_file = false;
			if ( file_exists( get_stylesheet_directory() . '/' . $file ) ) {
				$theme_file = get_stylesheet_directory() . '/' . $file;
			} elseif ( file_exists( get_stylesheet_directory() . '/wpclubmanager/' . $file ) ) {
				$theme_file = get_stylesheet_directory() . '/wpclubmanager/' . $file;
			} elseif ( file_exists( get_template_directory() . '/' . $file ) ) {
				$theme_file = get_template_directory() . '/' . $file;
			} elseif ( file_exists( get_template_directory() . '/wpclubmanager/' . $file ) ) {
				$theme_file = get_template_directory() . '/wpclubmanager/' . $file;
			}

			if ( $theme_file ) {
				$core_version  = WPCM_Admin_Status::get_file_version( WPCM()->plugin_path() . '/templates/' . $file );
				$theme_version = WPCM_Admin_Status::get_file_version( $theme_file );

				if ( $core_version && $theme_version && version_compare( $theme_version, $core_version, '<' ) ) {
					$outdated = true;
					break;
				}
			}
		}

		if ( $outdated ) {
			include 'views/html-notice-template-check.php';
		} else {
			self::remove_notice( 'template_files' );
		}
	}

	/**
	 * @return void
	 */
	public function cricket_addon_notice() {

		if ( get_option( 'wpcm_sport' ) === 'cricket' && ! in_array( 'wpcm-cricket/wpcm-cricket.php', apply_filters( 'active_plugins', get_option( 'active_plugins' ) ), true ) ) {

			add_thickbox();

			include 'views/html-notice-cricket-addon.php';
		}
	}

	/**
	 * @return void
	 */
	public function version_update_notice() {

		if ( get_option( 'wpcm_version_upgraded_from' ) && version_compare( get_option( 'wpcm_version_upgraded_from' ), '2.0.0', '<' ) ) {

			include 'views/html-notice-version-update.php';
		}
	}

	/**
	 * Ask for league tables with totals typed in by hand to be checked after the cricket runs update.
	 *
	 * @return void
	 */
	public function cricket_tables_notice() {

		$links = array();
		foreach ( (array) get_option( 'wpcm_cricket_runs_tables', array() ) as $table_id ) {
			// Empty if the table was deleted or the user can't edit it.
			$link = get_edit_post_link( $table_id );
			if ( $link && 'trash' !== get_post_status( $table_id ) ) {
				$links[ $table_id ] = $link;
			}
		}

		if ( $links ) {
			include 'views/html-notice-cricket-tables.php';
		}
	}
}

new WPCM_Admin_Notices();

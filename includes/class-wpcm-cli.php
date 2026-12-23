<?php
/**
 * WP Club Manager CLI Commands
 *
 * @class       WPCM_CLI
 * @version     2.2.12
 */

/**
 * WPCM_CLI
 */
class WPCM_CLI extends \WP_CLI_Command {

	/**
	 * Reset WP Club Manager data in the database
	 *
	 * @throws \WP_CLI\ExitException
	 */
	public function reset() {
		WP_CLI::confirm( esc_html__( 'Are you sure you want to reset the WP Club Manager data?', 'wp-club-manager' ) );
		require_once __DIR__ . '/class-wpcm-reset-database.php';

		// The reset keeps the roles, so keep the record that the Staff role was already cleaned up.
		// Without it the next install would strip capabilities added to the role since. Versions up
		// to 2.4.2 recreate the broad role, so there the cleanup is still due and the flag must go.
		$version         = get_option( 'wpclubmanager_version' );
		$cleanup_pending = $version && version_compare( $version, '2.4.2', '<=' );
		$narrowed        = $cleanup_pending ? false : get_option( 'wpcm_staff_caps_narrowed' );

		( new WPCM_Reset_Database() )->reset();

		if ( $narrowed ) {
			update_option( 'wpcm_staff_caps_narrowed', $narrowed );
		}

		\WP_CLI::success( esc_html__( 'WP Club Manager data reset', 'wp-club-manager' ) );
	}
}

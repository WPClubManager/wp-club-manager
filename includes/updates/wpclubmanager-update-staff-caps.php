<?php
/**
 * One-off update routine: narrow the Staff role.
 *
 * Removes the over-broad capabilities that were bundled with the Staff role
 * since the plugin's initial release. Staff is now content-only.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

$wpcm_staff_role = get_role( 'staff' );
if ( $wpcm_staff_role instanceof WP_Role ) {
	foreach ( array( 'edit_users', 'list_users', 'unfiltered_html', 'level_9', 'level_8' ) as $wpcm_cap ) {
		$wpcm_staff_role->remove_cap( $wpcm_cap );
	}
}
unset( $wpcm_staff_role, $wpcm_cap );

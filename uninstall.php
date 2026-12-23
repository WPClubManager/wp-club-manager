<?php
/**
 * WPClubManager Uninstall
 *
 * Uninstalling WPClubManager deletes user roles and options.
 *
 * @author      ClubPress
 * @category    Core
 * @package     WPClubManager/Uninstaller
 * @version     1.1
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit();
}

if ( get_option( 'wpcm_delete_data_on_uninstall' ) !== 'yes' ) {
	return;
}

global $wpdb, $wp_roles;

// Roles + caps
require 'includes/class-wpcm-install.php';
$installer = new WPCM_Install();
$installer->remove_roles();

require_once 'includes/class-wpcm-reset-database.php';

( new WPCM_Reset_Database() )->reset();

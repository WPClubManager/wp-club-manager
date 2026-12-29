<?php
/**
 * Installation related functions and actions.
 *
 * @author      ClubPress
 * @category    Admin
 * @package     WPClubManager/Classes
 * @version     2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

if ( ! class_exists( 'WPCM_Install' ) ) :

	/**
	 * WPCM_Install
	 */
	class WPCM_Install {

		/**
		 * Hook in tabs.
		 */
		public function init() {

			register_activation_hook( WPCM_PLUGIN_FILE, array( $this, 'install' ) );

			add_action( 'admin_init', array( $this, 'install_actions' ) );
			add_action( 'admin_init', array( $this, 'check_version' ), 5 );
			// After check_version(), which marks it done on a new install. No arguments, as do_action()
			// would pass an empty string as the batch size.
			add_action( 'admin_init', array( $this, 'update_cricket_runs' ), 6, 0 );
			add_action( 'in_plugin_update_message-wp-club-manager/wpclubmanager.php', array( $this, 'in_plugin_update_message' ) );
		}

		/**
		 * check_version function.
		 *
		 * @access public
		 * @return void
		 */
		public function check_version() {

			if ( ! defined( 'IFRAME_REQUEST' ) && version_compare( get_option( 'wpclubmanager_version' ), WPCM()->version, '<' ) ) {

				$this->install();

				do_action( 'wpclubmanager_updated' );
			}
		}

		/**
		 * Install actions such as installing pages when a button is clicked.
		 */
		public function install_actions() {

			if ( ! empty( $_GET['do_update_wpclubmanager'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing

				$this->updates();

			}

			if ( ! empty( $_GET['force_update_wpclubmanager'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing

				wp_safe_redirect( admin_url( 'admin.php?page=wpcm-settings' ) );
				exit;
			}
		}

		/**
		 * @return bool
		 */
		private function is_new_install() {
			return is_null( get_option( 'wpclubmanager_version', null ) );
		}

		/**
		 * Install WPCM
		 */
		public function install() {

			if ( ! defined( 'WPCM_INSTALLING' ) ) {
				define( 'WPCM_INSTALLING', true );
			}

			// Ensure needed classes are loaded
			include_once 'admin/class-wpcm-admin-notices.php';

			// Checked before create_roles(), which adds our capabilities to any existing staff role.
			$had_wpcm_staff_role = $this->has_wpcm_staff_role();

			$this->create_roles();

			// Register post types
			include_once 'class-wpcm-post-types.php';
			WPCM_Post_Types::register_post_types();
			WPCM_Post_Types::register_taxonomies();

			$this->create_options();

			// Clubs have no post type rewrite of their own, and init has already run on activation.
			wpcm_club_rewrites();

			if ( apply_filters( 'wpclubmanager_enable_setup_wizard', self::is_new_install() ) ) {
				WPCM_Admin_Notices::add_notice( 'install' );
				set_transient( '_wpcm_activation_redirect', 1, 30 );
			}

			// Queue upgrades
			$current_version = get_option( 'wpclubmanager_version', null );
			if ( $current_version ) {
				update_option( 'wpcm_version_upgraded_from', $current_version );
			}

			$this->updates( $current_version );

			// A database reset deletes the stored version but keeps the roles, so updates() did
			// nothing and an old Staff role would be left as it was.
			if ( $had_wpcm_staff_role && ! get_option( 'wpcm_staff_caps_narrowed' ) ) {
				$this->narrow_staff_caps();
			}

			// New installs get the content-only Staff role from create_roles(), so the one-off
			// cleanup must never run on them later.
			add_option( 'wpcm_staff_caps_narrowed', 'yes' );

			// New installs have no matches from before cricket runs were stored.
			if ( ! $current_version ) {
				add_option( 'wpcm_cricket_runs_updated', 'yes' );
			}

			// Update version
			update_option( 'wpclubmanager_version', WPCM()->version );

			// Flush rules after install
			flush_rewrite_rules();

			// Trigger action
			do_action( 'wpclubmanager_installed' );
		}

		/**
		 * Handle updates
		 *
		 * @param string|null $version
		 */
		public function updates( $version = null ) {

			if ( empty( $version ) ) {
				return;
			}

			if ( version_compare( $version, '1.1.0', '<' ) ) {
				include 'updates/wpclubmanager-update-1-1-0.php';
			}

			if ( version_compare( $version, '1.5.0', '<' ) ) {
				include_once 'updates/wpclubmanager-update-1-5-0.php';
			}

			if ( version_compare( $version, '1.5.4', '<' ) ) {
				include_once 'updates/wpclubmanager-update-1-5-0.php';
			}

			if ( version_compare( $version, '1.5.5', '<' ) ) {
				include_once 'updates/wpclubmanager-update-1-5-5.php';
			}

			if ( version_compare( $version, '2.0.0', '<' ) ) {
				include_once 'updates/wpclubmanager-update-2-0-0.php';
			}

			// Activating 2.4.2 or older recreates the broad Staff role, so always clean up after those
			// versions, even if the flag survived a rollback. Otherwise it runs once per site.
			if ( version_compare( $version, '2.4.2', '<=' ) || ! get_option( 'wpcm_staff_caps_narrowed' ) ) {
				$this->narrow_staff_caps();
			}
		}

		/**
		 * Whether a Staff role set up by this plugin exists, rather than another plugin's role
		 * that happens to share the name.
		 *
		 * Ours has the plugin's own capabilities. Any one of them is enough, granted or denied, as a
		 * role editor may have changed the others. Only meaningful before create_roles(), which adds
		 * them to any staff role.
		 *
		 * @return bool
		 */
		private function has_wpcm_staff_role() {
			$roles = wp_roles()->roles;
			if ( empty( $roles['staff']['capabilities'] ) ) {
				return false;
			}

			$core_caps = array_merge( ...array_values( $this->get_core_capabilities() ) );

			return (bool) array_intersect( $core_caps, array_keys( $roles['staff']['capabilities'] ) );
		}

		/**
		 * Remove the over-broad capabilities that were bundled with the Staff role since the plugin's
		 * initial release, and record that it is done. Staff is now content-only.
		 *
		 * @return void
		 */
		private function narrow_staff_caps() {
			// Kept here rather than in a file under updates/, which could be missing after a
			// part-uploaded update.
			$staff_role = get_role( 'staff' );
			if ( $staff_role instanceof WP_Role ) {
				foreach ( array( 'edit_users', 'list_users', 'unfiltered_html', 'level_9', 'level_8' ) as $cap ) {
					$staff_role->remove_cap( $cap );
				}
			}

			update_option( 'wpcm_staff_caps_narrowed', 'yes' );
		}

		/**
		 * One-off update, once per site: give older cricket matches their runs.
		 *
		 * Up to 2.4.2, the match importer and quick edit stored a cricket score only as goals, and the
		 * edit screen then saved 0-0 runs beside it. Results and league tables use the runs, so those
		 * matches counted as 0-0 draws.
		 *
		 * Checks one batch of matches per admin request, until every match has been checked. It isn't
		 * part of updates(), which only gets one request to finish in.
		 *
		 * @param int $batch_size Number of matches to check.
		 * @return void
		 */
		public function update_cricket_runs( $batch_size = 200 ) {
			if ( get_option( 'wpcm_cricket_runs_updated' ) ) {
				return;
			}

			// Other sports are done straight away. If the site switches to cricket later, its old goals
			// must not become runs.
			// Unless it has already started: then the sport was changed part way through, so carry on if it
			// is changed back.
			if ( 'cricket' !== get_option( 'wpcm_sport' ) ) {
				if ( false === get_option( 'wpcm_cricket_runs_last_id' ) ) {
					update_option( 'wpcm_cricket_runs_updated', 'yes' );
				}
				return;
			}

			// One batch at a time: overlapping requests could lose a league table from the list. The lock
			// expires, so a request that dies can't stop the update for good.
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
			if ( ! WP_Upgrader::create_lock( 'wpcm_cricket_runs', 5 * MINUTE_IN_SECONDS ) ) {
				return;
			}

			try {
				// This request may have loaded the options before another one finished its batch.
				wp_cache_delete( 'alloptions', 'options' );
				wp_cache_delete( 'notoptions', 'options' );
				wp_cache_delete( 'wpcm_cricket_runs_last_id', 'options' );

				if ( $this->update_cricket_runs_batch( $batch_size ) ) {
					update_option( 'wpcm_cricket_runs_updated', 'yes' );
					delete_option( 'wpcm_cricket_runs_last_id' );
				}
			} finally {
				WP_Upgrader::release_lock( 'wpcm_cricket_runs' );
			}
		}

		/**
		 * Check the next batch of matches for missing cricket runs.
		 *
		 * @param int $batch_size Number of matches to check.
		 * @return bool True once every match has been checked.
		 */
		private function update_cricket_runs_batch( $batch_size ) {
			global $wpdb;

			// Another request finished the update while this one was waiting to start.
			if ( get_option( 'wpcm_cricket_runs_updated' ) ) {
				return true;
			}

			// Shows that it has started, even if the first batch is interrupted.
			add_option( 'wpcm_cricket_runs_last_id', 0, '', false );

			// Every status, including trash, so a match restored or published later isn't missed.
			$match_ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'wpcm_match' AND ID > %d ORDER BY ID ASC LIMIT %d", (int) get_option( 'wpcm_cricket_runs_last_id', 0 ), $batch_size ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

			$match_ids = array_map( 'intval', $match_ids );
			update_meta_cache( 'post', $match_ids );

			// If either query failed, try again on the next request. A failed meta query caches the
			// matches as having no meta, so clear that in case the object cache is persistent.
			if ( $this->last_query_failed() ) {
				foreach ( $match_ids as $match_id ) {
					wp_cache_delete( $match_id, 'post_meta' );
				}
				return false;
			}

			// Read before any match is changed, as a changed match isn't looked at again.
			$table_stats = $this->get_manual_table_stats();
			if ( null === $table_stats ) {
				return false;
			}

			$write_failed = false;
			foreach ( $match_ids as $match_id ) {
				if ( ! $this->update_match_cricket_runs( $match_id, $table_stats ) ) {
					$write_failed = true;
				}
			}

			// Even if nothing changed, as an interrupted batch may have changed matches without getting here.
			WPCM_Cache_Helper::bump_cache_version();

			// Check the same batch again on the next request.
			if ( $write_failed ) {
				return false;
			}

			if ( count( $match_ids ) >= $batch_size ) {
				update_option( 'wpcm_cricket_runs_last_id', end( $match_ids ), false );
				return false;
			}

			return true;
		}

		/**
		 * Whether the last database query failed.
		 *
		 * @phpstan-impure
		 * @return bool
		 */
		private function last_query_failed() {
			global $wpdb;

			return '' !== $wpdb->last_error;
		}

		/**
		 * Get the totals typed in by hand for every league table, including any in the trash.
		 *
		 * @return array|null Manual stats keyed by table ID, or null if the query failed.
		 */
		private function get_manual_table_stats() {
			global $wpdb;

			$tables = $wpdb->get_results( "SELECT p.ID, m.meta_value FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE p.post_type = 'wpcm_table' AND p.post_status <> 'auto-draft' AND m.meta_key = '_wpcm_table_stats' ORDER BY p.ID ASC" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( $this->last_query_failed() ) {
				return null;
			}

			$table_stats = array();
			foreach ( $tables as $table ) {
				// Serialized twice by the edit screen.
				$table_stats[ (int) $table->ID ] = maybe_unserialize( maybe_unserialize( $table->meta_value ) );
			}

			return $table_stats;
		}

		/**
		 * Save a cricket match's runs, worked out from its goals, if they are missing.
		 *
		 * @param int   $match_id    Match ID.
		 * @param array $table_stats Manual stats of every league table, keyed by table ID.
		 * @return bool False if the runs could not be saved.
		 */
		private function update_match_cricket_runs( $match_id, $table_stats ) {
			$runs = $this->get_missing_cricket_runs( $match_id );
			if ( null === $runs ) {
				return true;
			}

			// Saved before the runs, so an interrupted batch can't lose them. If the runs are all 0, the
			// score was made up of extras and no total changes.
			if ( array_filter( $runs ) && ! $this->list_corrected_tables( $match_id, $table_stats ) ) {
				return false;
			}

			// The match was read at the start of the batch. Read it again, in case someone has saved its
			// score since then.
			wp_cache_delete( $match_id, 'post_meta' );
			update_meta_cache( 'post', array( $match_id ) );
			if ( $this->last_query_failed() ) {
				wp_cache_delete( $match_id, 'post_meta' );
				return false;
			}
			$runs = $this->get_missing_cricket_runs( $match_id );
			if ( null === $runs ) {
				return true;
			}

			// Lets the edit screen tell these runs from ones that were typed in.
			if ( array_filter( $runs ) ) {
				update_post_meta( $match_id, '_wpcm_runs_filled_in', 1 );
			}

			// Serialized twice, like every other place that saves the runs. It also returns false when
			// the runs are already the same, so check for a database error too.
			return false !== update_post_meta( $match_id, '_wpcm_match_runs', maybe_serialize( $runs ) ) || ! $this->last_query_failed();
		}

		/**
		 * Work out a cricket match's runs from its goals, if it was played and has no runs.
		 *
		 * @param int $match_id Match ID.
		 * @return array|null Runs for home and away, or null if the match must be left alone.
		 */
		private function get_missing_cricket_runs( $match_id ) {
			if ( ! get_post_meta( $match_id, 'wpcm_played', true ) ) {
				return null;
			}

			// A match that ran out of time is a draw whatever the scores. League tables only compare the runs,
			// so with its runs it would count as a win.
			$outcome = get_post_meta( $match_id, '_wpcm_cricket_outcome', true );
			if ( is_array( $outcome ) && 'drawn' === wpcm_array_value( $outcome, 0 ) ) {
				return null;
			}

			$stored_runs = maybe_unserialize( get_post_meta( $match_id, '_wpcm_match_runs', true ) );
			$stored_runs = is_array( $stored_runs ) ? $stored_runs : array();
			$extras      = maybe_unserialize( get_post_meta( $match_id, '_wpcm_match_extras', true ) );
			$extras      = is_array( $extras ) ? $extras : array();
			$has_goals   = false;
			$runs        = array();

			foreach ( array( 'home', 'away' ) as $side ) {
				$goals = get_post_meta( $match_id, 'wpcm_' . $side . '_goals', true );
				$old   = wpcm_array_value( $stored_runs, $side, '' );
				// 2.4.2's quick edit didn't trim the score, and before PHP 8 "200 " isn't numeric.
				$goals = is_string( $goals ) ? trim( $goals ) : $goals;
				$old   = is_string( $old ) ? trim( $old ) : $old;
				// Only blank or 0 runs are replaced. Text, such as "200/5", was entered by someone.
				$no_runs = '' === $old || ( is_numeric( $old ) && ! (float) $old );
				if ( ! $no_runs || ! is_numeric( $goals ) ) {
					return null;
				}

				// The goals were entered as the final score, and every total adds the extras to the runs.
				$side_runs = (float) $goals - (float) wpcm_array_value( $extras, $side, 0 );
				if ( $side_runs < 0 ) {
					return null;
				}

				$has_goals     = $has_goals || (float) $goals;
				$runs[ $side ] = (string) $side_runs;
			}

			return $has_goals ? $runs : null;
		}

		/**
		 * List the league tables that count a match and have totals typed in by hand for either club.
		 *
		 * Those totals are stored as differences from the automatic ones, so a table that was corrected
		 * for the match's missing runs is wrong once it has them. A difference can also be unrelated,
		 * such as a points deduction, so an admin notice asks for the tables to be checked instead.
		 *
		 * @param int   $match_id    Match ID.
		 * @param array $table_stats Manual stats of every league table, keyed by table ID.
		 * @return bool False if the tables could not be worked out or the list could not be saved.
		 */
		private function list_corrected_tables( $match_id, $table_stats ) {
			// League tables don't use the score of these.
			if ( wpcm_is_friendly( $match_id ) || get_post_meta( $match_id, '_wpcm_postponed', true ) ) {
				return true;
			}

			$listed = (array) get_option( 'wpcm_cricket_runs_tables', array() );
			$tables = $listed;
			foreach ( $table_stats as $table_id => $stats ) {
				$corrected = false;
				foreach ( array( 'wpcm_home_club', 'wpcm_away_club' ) as $key ) {
					$club_stats = is_array( $stats ) ? wpcm_array_value( $stats, (int) get_post_meta( $match_id, $key, true ) ) : null;
					$corrected  = $corrected || ( is_array( $club_stats ) && array_filter( $club_stats ) );
				}

				if ( ! $corrected || in_array( $table_id, $tables, true ) ) {
					continue;
				}

				$counts_match = $this->table_counts_match( $table_id, $match_id );
				if ( null === $counts_match ) {
					return false;
				}
				if ( $counts_match ) {
					$tables[] = $table_id;
				}
			}

			return $tables === $listed || update_option( 'wpcm_cricket_runs_tables', $tables );
		}

		/**
		 * Whether a match is in a league table's competition and season, worked out as the table does it.
		 *
		 * @param int $table_id League table ID.
		 * @param int $match_id Match ID.
		 * @return bool|null Null if a query failed.
		 */
		private function table_counts_match( $table_id, $match_id ) {
			global $wpdb;

			// Terms that are already cached don't run a query, which would leave an older error in place.
			$wpdb->last_error = '';

			foreach ( array( 'wpcm_comp', 'wpcm_season' ) as $taxonomy ) {
				$table_terms = get_the_terms( $table_id, $taxonomy );
				$failed      = $this->last_query_failed();
				$counted     = true;

				if ( ! $failed && is_array( $table_terms ) ) {
					// A table also counts the matches of its term's children.
					$term_ids   = get_term_children( $table_terms[0]->term_id, $taxonomy );
					$term_ids[] = $table_terms[0]->term_id;
					$counted    = has_term( $term_ids, $taxonomy, $match_id );
					$failed     = $this->last_query_failed();
				}

				if ( $failed ) {
					// A failed query caches the post as having no terms.
					clean_object_term_cache( $table_id, 'wpcm_table' );
					clean_object_term_cache( $match_id, 'wpcm_match' );
					return null;
				}
				if ( ! $counted ) {
					return false;
				}
			}

			return true;
		}

		/**
		 * Default options
		 *
		 * Sets up the default options used on the settings page
		 *
		 * @access public
		 */
		public function create_options() {
			// Include settings so that we can run through defaults
			include_once 'admin/class-wpcm-admin-settings.php';

			$settings = WPCM_Admin_Settings::get_settings_pages();

			foreach ( $settings as $section ) {
				foreach ( $section->get_settings() as $value ) {
					if ( isset( $value['default'] ) && isset( $value['id'] ) ) {
						$autoload = isset( $value['autoload'] ) ? (bool) $value['autoload'] : true;
						add_option( $value['id'], $value['default'], '', ( $autoload ? 'yes' : 'no' ) );
					}
				}
			}

			if ( ! get_option( 'wpclubmanager_installed' ) ) {
				add_option( 'wpcm_mode', 'club' );
				// Configure default sport
				$post = 'soccer';
				if ( null !== WPCM()->sports ) {
					$sport = WPCM()->sports->$post;
					WPCM_Admin_Settings::configure_sport( $sport );
				}
				add_option( 'wpcm_sport', $post );
				add_option( 'wpcm_default_country', 'EN' );
				add_option( 'wpclubmanager_installed', 1 );
			}
		}

		/**
		 * Create roles and capabilities
		 */
		public function create_roles() {
			global $wp_roles;

			if ( ! class_exists( 'WP_Roles' ) ) {
				return;
			}

			if ( ! isset( $wp_roles ) ) {
				$wp_roles = new WP_Roles(); // phpcs:ignore
			}

			// Player role — only add if not already present (additive, preserves customisations).
			if ( ! get_role( 'player' ) ) {
				add_role( 'player', __( 'Player', 'wp-club-manager' ), array(
					'read' => true,
				) );
			}

			// Staff role — content-only: no edit_users, list_users, unfiltered_html, level_9 or level_8.
			if ( ! get_role( 'staff' ) ) {
				add_role( 'staff', __( 'Staff', 'wp-club-manager' ), array(
					'level_7'                => true,
					'level_6'                => true,
					'level_5'                => true,
					'level_4'                => true,
					'level_3'                => true,
					'level_2'                => true,
					'level_1'                => true,
					'level_0'                => true,
					'read'                   => true,
					'read_private_pages'     => true,
					'read_private_posts'     => true,
					'edit_posts'             => true,
					'edit_pages'             => true,
					'edit_published_posts'   => true,
					'edit_published_pages'   => true,
					'edit_private_pages'     => true,
					'edit_private_posts'     => true,
					'edit_others_posts'      => true,
					'edit_others_pages'      => true,
					'publish_posts'          => true,
					'publish_pages'          => true,
					'delete_posts'           => true,
					'delete_pages'           => true,
					'delete_private_pages'   => true,
					'delete_private_posts'   => true,
					'delete_published_pages' => true,
					'delete_published_posts' => true,
					'delete_others_posts'    => true,
					'delete_others_pages'    => true,
					'manage_categories'      => true,
					'manage_links'           => true,
					'moderate_comments'      => true,
					'upload_files'           => true,
					'export'                 => true,
					'import'                 => true,
				) );
			}

			// Add any WPCM core caps not yet present on these roles (additive only —
			// never overwrite a key already set to false by a role-editor plugin).
			// Use $wp_roles->roles (not cached WP_Role objects) because WP_Roles::remove_cap()
			// updates $wp_roles->roles but does NOT refresh role_objects; reading role_objects
			// after a remove_cap() call returns a stale view that still shows removed caps.
			$capabilities = $this->get_core_capabilities();

			if ( $wp_roles instanceof WP_Roles ) {
				foreach ( $capabilities as $cap_group ) {
					foreach ( $cap_group as $cap ) {
						if ( isset( $wp_roles->roles['staff'] ) && ! array_key_exists( $cap, $wp_roles->roles['staff']['capabilities'] ) ) {
							$wp_roles->add_cap( 'staff', $cap );
						}
						if ( isset( $wp_roles->roles['administrator'] ) && ! array_key_exists( $cap, $wp_roles->roles['administrator']['capabilities'] ) ) {
							$wp_roles->add_cap( 'administrator', $cap );
						}
					}
				}
			}
		}

		/**
		 * Get capabilities for WP Club Manager - these are assigned to admin/shop manager during installation or reset
		 *
		 * @access public
		 * @return array
		 */
		public function get_core_capabilities() {

			$capabilities = array();

			$capabilities['core'] = array( 'manage_wpclubmanager' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown

			$capability_types = array( 'wpcm_club', 'wpcm_player', 'wpcm_staff', 'wpcm_match', 'wpcm_table', 'wpcm_sponsor', 'wpcm_roster' );

			foreach ( $capability_types as $capability_type ) {

				$capabilities[ $capability_type ] = array(
					// Post type
					'edit_' . $capability_type,
					'read_' . $capability_type,
					'delete_' . $capability_type,
					'edit_' . $capability_type . 's',
					'edit_others_' . $capability_type . 's',
					'publish_' . $capability_type . 's',
					'read_private_' . $capability_type . 's',
					'delete_' . $capability_type . 's',
					'delete_private_' . $capability_type . 's',
					'delete_published_' . $capability_type . 's',
					'delete_others_' . $capability_type . 's',
					'edit_private_' . $capability_type . 's',
					'edit_published_' . $capability_type . 's',

					// Terms
					'manage_' . $capability_type . '_terms',
					'edit_' . $capability_type . '_terms',
					'delete_' . $capability_type . '_terms',
					'assign_' . $capability_type . '_terms',
				);
			}

			return $capabilities;
		}

		/**
		 * wpclubmanager_remove_roles function.
		 *
		 * @access public
		 * @return void
		 */
		public function remove_roles() {

			global $wp_roles;

			if ( class_exists( 'WP_Roles' ) ) {
				if ( ! isset( $wp_roles ) ) {
					$wp_roles = new WP_Roles(); // phpcs:ignore
				}
			}

			if ( is_object( $wp_roles ) ) {

				$capabilities = $this->get_core_capabilities();

				foreach ( $capabilities as $cap_group ) {
					foreach ( $cap_group as $cap ) {
						$wp_roles->remove_cap( 'staff', $cap );
						$wp_roles->remove_cap( 'administrator', $cap );
					}
				}

				remove_role( 'player' );
				remove_role( 'staff' );
			}
		}

		/**
		 * Active plugins pre update option filter
		 *
		 * @param string $new_value
		 * @return string
		 */
		public function pre_update_option_active_plugins( $new_value ) {
			$old_value = (array) get_option( 'active_plugins' );

			if ( $new_value !== $old_value && in_array( W3TC_FILE, (array) $new_value, true ) && in_array( W3TC_FILE, (array) $old_value, true ) ) {
				$this->_config->set( 'notes.plugins_updated', true );
				try {
					$this->_config->save();
				} catch ( Exception $ex ) {
					// not handled
					$test = 1;
				}
			}

			return $new_value;
		}

		/**
		 * Show plugin changes. Code adapted from W3 Total Cache.
		 *
		 * @return void
		 */
		public function in_plugin_update_message() {
			$response = wp_remote_get( 'https://plugins.svn.wordpress.org/wp-club-manager/trunk/readme.txt' );

			if ( ! is_wp_error( $response ) && ! empty( $response['body'] ) ) {

				// Output Upgrade Notice
				$matches = null;
				$regexp  = '~==\s*Upgrade Notice\s*==\s*=\s*(.*)\s*=(.*)(=\s*' . preg_quote( WPCM_VERSION, '~' ) . '\s*=|$)~Uis';

				if ( preg_match( $regexp, $response['body'], $matches ) ) {
					$version = trim( $matches[1] );
					$notices = (array) preg_split( '~[\r\n]+~', trim( $matches[2] ) );

					if ( version_compare( WPCM_VERSION, $version, '<' ) ) {

						echo '<div style="font-weight: normal; background: #cc99c2; color: #fff !important; border: 1px solid #b76ca9; padding: 9px; margin: 9px 0;">';

						foreach ( $notices as $index => $line ) {
							echo '<p style="margin: 0; font-size: 1.1em; color: #fff; text-shadow: 0 1px 1px #b574a8;">' . wp_kses_post( preg_replace( '~\[([^\]]*)\]\(([^\)]*)\)~', '<a href="${2}">${1}</a>', $line ) ) . '</p>';
						}

						echo '</div> ';
					}
				}

				// Output Changelog
				$matches = null;
				$regexp  = '~==\s*Changelog\s*==\s*=\s*[0-9.]+\s*-(.*)=(.*)(=\s*' . preg_quote( WPCM_VERSION, '~' ) . '\s*-(.*)=|$)~Uis';

				if ( preg_match( $regexp, $response['body'], $matches ) ) {
					$changelog = (array) preg_split( '~[\r\n]+~', trim( $matches[2] ) );

					echo esc_html__( 'What\'s new:', 'wp-club-manager' ) . '<div style="font-weight: normal;">';

					$ul = false;

					foreach ( $changelog as $index => $line ) {
						if ( preg_match( '~^\s*\*\s*~', $line ) ) {
							if ( ! $ul ) {
								echo '<ul style="list-style: disc inside; margin: 9px 0 9px 20px; overflow:hidden; zoom: 1;">';
								$ul = true;
							}

							$line = preg_replace( '~^\s*\*\s*~', '', $line );

							echo '<li style="width: 50%; margin: 0; float: left; ' . ( 0 === $index % 2 ? 'clear: left;' : '' ) . '">' . esc_html( $line ) . '</li>';
						} else {

							$version = trim( current( explode( '-', str_replace( '=', '', $line ) ) ) );

							if ( version_compare( WPCM_VERSION, $version, '>=' ) ) {
								break;
							}

							if ( $ul ) {
								echo '</ul>';
								$ul = false;
							}

							echo '<p style="margin: 9px 0;">' . esc_html( $line ) . '</p>';
						}
					}

					if ( $ul ) {
						echo '</ul>';
					}

					echo '</div>';
				}
			}
		}
	}

endif;

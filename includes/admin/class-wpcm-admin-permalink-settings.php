<?php
/**
 * Adds settings to the permalinks admin settings page.
 *
 * @author      WPClubManager
 * @category    Admin
 * @package     WPClubManager/Admin
 * @version     2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

if ( ! class_exists( 'WPCM_Admin_Permalink_Settings' ) ) :

	/**
	 * WPCM_Admin_Permalink_Settings Class
	 */
	class WPCM_Admin_Permalink_Settings {

		/**
		 * Slug settings: array of array( key, label ).
		 *
		 * @var array
		 */
		public $slugs = array();

		/**
		 * Index of the next slug field to render.
		 *
		 * @var int
		 */
		private $slug_index = 0;

		/**
		 * Hook in tabs.
		 */
		public function __construct() {
			$this->slugs = apply_filters( 'wpclubmanager_permalink_slugs', array(
				array( 'club', __( 'Clubs', 'wp-club-manager' ) ),
				array( 'player', __( 'Players', 'wp-club-manager' ) ),
				array( 'staff', __( 'Staff', 'wp-club-manager' ) ),
				array( 'match', __( 'Matches', 'wp-club-manager' ) ),
				array( 'table', __( 'League Tables', 'wp-club-manager' ) ),
			) );

			add_action( 'admin_init', array( $this, 'settings_init' ) );
			add_action( 'admin_init', array( $this, 'settings_save' ) );
		}

		/**
		 * Init our settings.
		 */
		public function settings_init() {
			// Add a section to the permalinks page
			add_settings_section( 'wpclubmanager-permalink', __( 'WP Club Manager Permalinks', 'wp-club-manager' ), array( $this, 'settings' ), 'permalink' );

			// Add our settings
			foreach ( $this->slugs as $slug ) :
				add_settings_field(
					$slug[0],                               // id
					$slug[1],                               // setting title
					array( $this, 'slug_input' ),           // display callback
					'permalink',                            // settings page
					'wpclubmanager-permalink'               // settings section
				);
			endforeach;
		}

		/**
		 * Show a slug input box.
		 */
		public function slug_input() {
			if ( ! isset( $this->slugs[ $this->slug_index ] ) ) {
				return;
			}
			$slug = $this->slugs[ $this->slug_index ];
			++$this->slug_index;
			$key  = $slug[0];
			$text = get_option( 'wpclubmanager_' . $key . '_slug', null );
			?><fieldset><input id="wpclubmanager_<?php echo esc_attr( $key ); ?>_slug" name="wpclubmanager_<?php echo esc_attr( $key ); ?>_slug" type="text" class="regular-text code" value="<?php echo esc_attr( $text ); ?>" placeholder="<?php echo esc_attr( $key ); ?>"></fieldset>
			<?php
		}

		/**
		 * Show the settings
		 */
		public function settings() {
			echo wp_kses_post( wpautop( __( 'These settings control the permalinks used for WP Club Manager. These settings only apply when <strong>not using "Plain" permalinks above</strong>.', 'wp-club-manager' ) ) );
		}

		/**
		 * Sanitize a permalink base, keeping "/" separators so nested bases still work.
		 *
		 * @param string $value Raw input.
		 * @return string
		 */
		public static function sanitize_slug( $value ) {
			$value = wp_strip_all_tags( (string) $value );
			$parts = array_filter(
				array_map( 'sanitize_title', explode( '/', trim( $value, " \t\n\r\0\x0B/" ) ) ),
				static function ( $part ) {
					return '' !== $part;
				}
			);

			return implode( '/', $parts );
		}

		/**
		 * Save the settings
		 */
		public function settings_save() {
			if ( ! is_admin() ) {
				return;
			}

			if ( ! isset( $_POST['wpclubmanager_club_slug'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				return;
			}

			if ( ! check_admin_referer( 'update-permalink' ) ) {
				return;
			}

			// Bail if no cap
			if ( ! current_user_can( 'manage_options' ) ) {
				_doing_it_wrong( __FUNCTION__, esc_html( _x( 'You have no rights to access this page', '_doing_it_wrong error message', 'wp-club-manager' ) ), '2.2.11' );
				return;
			}

			foreach ( $this->slugs as $slug ) {
				$key   = 'wpclubmanager_' . $slug[0] . '_slug';
				$value = isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? self::sanitize_slug( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				if ( empty( $value ) ) {
					delete_option( $key );
				} else {
					update_option( $key, $value );
				}
			}

			wpcm_flush_rewrite_rules();
		}
	}

endif;

return new WPCM_Admin_Permalink_Settings();

<?php
/**
 * Setup Wizard Class
 *
 * Takes new users through some basic steps to setup their club.
 *
 * @author      ClubPress
 * @category    Admin
 * @package     WPClubManager/Admin
 * @version     2.2.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WPCM_Admin_Setup_Wizard class.
 */
class WPCM_Admin_Setup_Wizard {

	/** @var string Current Step */
	private $step = '';

	/** @var array Steps for the setup wizard */
	private $steps = array();

	/**
	 * Hook in tabs.
	 */
	public function __construct() {
		if ( apply_filters( 'wpclubmanager_enable_setup_wizard', true ) && current_user_can( 'manage_wpclubmanager' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown
			add_action( 'admin_menu', array( $this, 'admin_menus' ) );
			add_action( 'admin_init', array( $this, 'setup_wizard' ) );
		}
	}

	/**
	 * Add admin menus/screens.
	 */
	public function admin_menus() {
		add_dashboard_page( '', '', 'manage_options', 'wpcm-setup', '' );
	}

	/**
	 * Show the setup wizard.
	 */
	public function setup_wizard() {
  // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( empty( $_GET['page'] ) || 'wpcm-setup' !== $_GET['page'] ) {
			return;
		}
		$this->steps = array(
			'introduction' => array(
				'name'    => __( 'Intro', 'wp-club-manager' ),
				'view'    => array( $this, 'wpcm_setup_introduction' ),
				'handler' => '',
			),
			'general'      => array(
				'name'    => __( 'General', 'wp-club-manager' ),
				'view'    => array( $this, 'wpcm_setup_general' ),
				'handler' => array( $this, 'wpcm_setup_general_save' ),
			),
			'club'         => array(
				'name'    => __( 'Club', 'wp-club-manager' ),
				'view'    => array( $this, 'wpcm_setup_club' ),
				'handler' => array( $this, 'wpcm_setup_club_save' ),
			),
			'venue'        => array(
				'name'    => __( 'Venue', 'wp-club-manager' ),
				'view'    => array( $this, 'wpcm_setup_venue' ),
				'handler' => array( $this, 'wpcm_setup_venue_save' ),
			),
			'next_steps'   => array(
				'name'    => __( 'Ready!', 'wp-club-manager' ),
				'view'    => array( $this, 'wpcm_setup_ready' ),
				'handler' => '',
			),
		);
  // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$this->step  = isset( $_GET['step'] ) ? sanitize_key( $_GET['step'] ) : current( array_keys( $this->steps ) );
		if ( ! isset( $this->steps[ $this->step ] ) ) {
			// An unknown ?step= used to fatal in setup_wizard_content().
			$this->step = current( array_keys( $this->steps ) );
		}

		// The location picker uses Places autocomplete on the address field.
		$google_maps_url = 'https://maps.googleapis.com/maps/api/js?libraries=places';
		$api_key         = get_option( 'wpcm_google_map_api' );
		if ( $api_key ) {
			$google_maps_url = add_query_arg( 'key', $api_key, $google_maps_url );
		}
		wp_register_script( 'google-maps', $google_maps_url, array(), null, false ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion

		wp_register_script( 'jquery-locationpicker', WPCM()->plugin_url() . '/assets/js/vendor/locationpicker.jquery.js', array( 'jquery', 'google-maps' ), '0.1.16', true );

		wp_enqueue_style( 'wpcm-setup-css', WPCM()->plugin_url() . '/assets/css/wpcm-setup.css', array(), WPCM_VERSION );

		wp_register_script( 'jquery-blockui', WPCM()->plugin_url() . '/assets/js/vendor/jquery-blockui/jquery.blockUI.min.js', array( 'jquery' ), WPCM_VERSION, false );

		wp_register_script( 'wpcm-setup-js', WPCM()->plugin_url() . '/assets/js/admin/wpcm-setup.min.js', array( 'jquery-locationpicker', 'jquery-blockui' ), WPCM_VERSION, false );

		$step = WPCM_Admin_Settings::get_request_var( 'save_step' );
		if ( $step && ! empty( $this->steps[ $this->step ]['handler'] ) ) {
			call_user_func( $this->steps[ $this->step ]['handler'] );
		}

		ob_start();
		$this->setup_wizard_header();
		$this->setup_wizard_steps();
		$this->setup_wizard_content();
		$this->setup_wizard_footer();
		exit;
	}

	/**
	 * @return string
	 */
	public function get_next_step_link() {
		$keys = array_keys( $this->steps );
		return add_query_arg( 'step', $keys[ array_search( $this->step, array_keys( $this->steps ) ) + 1 ] );
	}

	/**
	 * Setup Wizard Header.
	 */
	public function setup_wizard_header() {
		// WordPress 6.4+ keeps these hooked only for old admin pages and unhooks them on
		// admin_enqueue_scripts, which this standalone page never fires. They are deprecated.
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_action( 'admin_head', 'wp_admin_bar_header' );
		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta name="viewport" content="width=device-width" />
			<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
			<title><?php esc_html_e( 'WP Club Manager &rsaquo; Setup Wizard', 'wp-club-manager' ); ?></title>
			<?php do_action( 'admin_print_styles' ); ?>
			<?php wp_print_scripts( 'wpcm-setup-js' ); ?>
			<?php do_action( 'admin_head' ); ?>
		</head>
		<body>
			<div class="ui middle aligned center aligned grid">
				<div class="column">
					<h2 class="ui image header">
						<img class="image" src="<?php echo esc_url( WPCM()->plugin_url() ); ?>/assets/images/wpcm-badge.png" alt="WP Club Manager" />
						<div class="content"><?php esc_html_e( 'WP Club Manager', 'wp-club-manager' ); ?>
							<div class="sub header"><?php esc_html_e( 'Setup Wizard', 'wp-club-manager' ); ?></div>
						</div>
					</h2>
		<?php
	}

	/**
	 * Setup Wizard Footer.
	 */
	public function setup_wizard_footer() {
		?>
					<?php if ( 'next_steps' === $this->step ) : ?>
						<a class="wpcm-return-to-dashboard" href="<?php echo esc_url( admin_url() ); ?>"><?php esc_html_e( 'Return to the WordPress Dashboard', 'wp-club-manager' ); ?></a>
					<?php endif; ?>
					</div>
				</div>
			</body>
		</html>
		<?php
	}

	/**
	 * Output the steps.
	 */
	public function setup_wizard_steps() {
		$ouput_steps = $this->steps;
		?>
		<div class="ui five tiny steps">
			<?php foreach ( $ouput_steps as $step_key => $step ) : ?>
				<div class="
				<?php
				if ( $step_key === $this->step ) {
					echo 'active';
				} elseif ( array_search( $this->step, array_keys( $this->steps ) ) > array_search( $step_key, array_keys( $this->steps ) ) ) {
					echo 'completed';
				}
				?>
					step">
					<div class="content">
						<div class="title">
							<?php echo esc_html( $step['name'] ); ?>
						</div>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Output the content for the current step.
	 */
	public function setup_wizard_content() {
		echo '<div class="ui left aligned padded clearing segment wpcm-setup-content">';
		call_user_func( $this->steps[ $this->step ]['view'] );
		echo '</div>';
	}

	/**
	 * Introduction step.
	 */
	public function wpcm_setup_introduction() {
		?>
		<h2><?php esc_html_e( 'Welcome to WP Club Manager', 'wp-club-manager' ); ?></h2>
		<h4><?php esc_html_e( 'Thank you for choosing WP Club Manager to power your club website!', 'wp-club-manager' ); ?></h4>
		<p><?php esc_html_e( 'This quick setup wizard will help you configure the basic settings to get your club website up and running as quickly as possible. It’s completely optional and should only take a couple of minutes at most.', 'wp-club-manager' ); ?></p>
		<p><?php esc_html_e( 'No time right now? If you don’t want to go through the wizard now, you can skip and return to the WordPress dashboard. Come back anytime if you change your mind!', 'wp-club-manager' ); ?></p>

		<div class="ui hidden section divider"></div>

		<a href="<?php echo esc_url( $this->get_next_step_link() ); ?>" class="ui large right floated primary button button-next"><?php esc_html_e( 'Let\'s Go!', 'wp-club-manager' ); ?></a>
		<a href="<?php echo esc_url( admin_url() ); ?>" class="ui large right floated button"><?php esc_html_e( 'Not right now', 'wp-club-manager' ); ?></a>

		<?php
	}

	/**
	 * Page setup.
	 */
	public function wpcm_setup_general() {
		$mode          = get_option( 'wpcm_mode', 'club' );
		$country       = get_option( 'wpcm_default_country', 'us' );
		$sport         = get_option( 'wpcm_sport', 'soccer' );
		$sport_options = wpcm_get_sport_options();
		?>
		<h2><?php esc_html_e( 'General Setup', 'wp-club-manager' ); ?></h2>

		<p><?php esc_html_e( 'Your club site needs a few essential settings.', 'wp-club-manager' ); ?></p>

		<div class="ui hidden divider"></div>

		<form class="ui form" method="post">

			<div class="inline field">
				<label for="club_location"><?php esc_html_e( 'Choose your default country:', 'wp-club-manager' ); ?></label>
				<select id="club_location" name="club_location" class="ui search dropdown">
					<?php WPCM()->countries->country_dropdown_options( $country ); ?>
				</select>
			</div>

			<div class="inline field">
				<label for="club_sport"><?php esc_html_e( 'Choose your default sport:', 'wp-club-manager' ); ?></label>
				<select id="club_sport" name="club_sport" class="ui search dropdown">
					<?php
					foreach ( $sport_options as $key => $val ) {
						echo '<option value="' . esc_html( $key ) . '" ' . ( $sport === $key ? 'selected' : '' ) . '>' . esc_html( $val ) . '</option>';
					}
					?>
				</select>
			</div>

			<div class="ui hidden section divider"></div>

			<input type="submit" class="ui large right floated primary button button-next" value="<?php esc_attr_e( 'Save &amp; continue', 'wp-club-manager' ); ?>" name="save_step" />
			<a href="<?php echo esc_url( $this->get_next_step_link() ); ?>" class="ui large right floated button"><?php esc_html_e( 'Skip this step', 'wp-club-manager' ); ?></a>
			<?php wp_nonce_field( 'wpcm-setup' ); ?>

		</form>
		<?php
	}

	/**
	 * Save Page Settings.
	 */
	public function wpcm_setup_general_save() {
		check_admin_referer( 'wpcm-setup' );

		$location = WPCM_Admin_Settings::get_request_var( 'club_location' );
		if ( $location ) {
			$club_location = sanitize_text_field( $location );
			update_option( 'wpcm_default_country', $club_location );
		}

		$club_sport = WPCM_Admin_Settings::get_request_var( 'club_sport' );
		$club_sport = $club_sport ? sanitize_key( $club_sport ) : '';
		// Only accept one of the sports offered; anything else configured nothing and stored junk.
		$sport      = $club_sport && array_key_exists( $club_sport, wpcm_get_sport_options() ) ? WPCM()->sports->$club_sport : null;
		if ( is_array( $sport ) ) {
			WPCM_Admin_Settings::configure_sport( $sport );
			update_option( 'wpcm_sport', $club_sport );
			// Set table columns
			$cols    = wpcm_get_preset_labels( 'standings' );
			$columns = array();
			foreach ( $cols as $col => $val ) {
				$columns[] = $col;
			}
			$default_cols = implode( ',', $columns );
			update_option( 'wpcm_standings_columns_display', $default_cols );
		}

		wpcm_flush_rewrite_rules();

		wp_safe_redirect( esc_url_raw( $this->get_next_step_link() ) );
		exit;
	}

	/**
	 * Locale settings.
	 */
	public function wpcm_setup_club() {

		$current      = gmdate( 'Y' );
		$next         = gmdate( 'y' ) + 1;
		$season_input = _x( 'eg.', 'example', 'wp-club-manager' ) . ' ' . $current . '/' . $next;
		?>
		<h2><?php esc_html_e( 'Club Setup', 'wp-club-manager' ); ?></h2>

		<p><?php esc_html_e( 'Add your club, competition and season so get started.', 'wp-club-manager' ); ?></p>

		<div class="ui hidden divider"></div>

		<form class="ui form" method="post">

			<div class="inline field">
				<label for="default_club"><?php esc_html_e( 'Enter your club name:', 'wp-club-manager' ); ?></label>
				<input type="text" id="default_club" name="default_club" placeholder="<?php esc_attr_e( 'eg. West Ham United', 'wp-club-manager' ); ?>" />
			</div>

			<div class="inline field">
				<label for="setup_comp"><?php esc_html_e( 'Enter a competition:', 'wp-club-manager' ); ?></label>
				<input type="text" id="setup_comp" name="setup_comp" placeholder="<?php esc_attr_e( 'eg. Division One', 'wp-club-manager' ); ?>" />
			</div>

			<div class="inline field">
				<label for="setup_season"><?php esc_html_e( 'Enter a season:', 'wp-club-manager' ); ?></label>
				<input type="text" id="setup_season" name="setup_season" placeholder="<?php echo esc_html( $season_input ); ?>" />
			</div>

			<div class="inline field">
				<label for="setup_opponent"><?php esc_html_e( 'Add your next opponent:', 'wp-club-manager' ); ?></label>
				<input type="text" id="setup_opponent" name="setup_opponent" placeholder="<?php esc_attr_e( 'eg. Manchester United', 'wp-club-manager' ); ?>" />
			</div>

			<div class="ui hidden section divider"></div>

			<input type="submit" class="ui large right floated primary button button-next" value="<?php esc_attr_e( 'Save &amp; continue', 'wp-club-manager' ); ?>" name="save_step" />
			<a href="<?php echo esc_url( $this->get_next_step_link() ); ?>" class="ui large right floated button"><?php esc_html_e( 'Skip this step', 'wp-club-manager' ); ?></a>

			<?php wp_nonce_field( 'wpcm-setup' ); ?>

		</form>
		<?php
	}

	/**
	 * Save Locale Settings.
	 */
	public function wpcm_setup_club_save() {

		check_admin_referer( 'wpcm-setup' );

		$season    = '';
		$season_id = 0;
		$comp      = '';
		$comp_id   = 0;

		$setup_season = WPCM_Admin_Settings::get_request_var( 'setup_season' );
		$setup_season = $setup_season ? sanitize_text_field( $setup_season ) : '';
		if ( '' !== $setup_season ) {
			$season    = $setup_season;
			$season_id = self::insert_term( $season, 'wpcm_season' );
		}

		$setup_comp = WPCM_Admin_Settings::get_request_var( 'setup_comp' );
		$setup_comp = $setup_comp ? sanitize_text_field( $setup_comp ) : '';
		if ( '' !== $setup_comp ) {
			$comp    = $setup_comp;
			$comp_id = self::insert_term( $comp, 'wpcm_comp' );
		}

		$default_club = WPCM_Admin_Settings::get_request_var( 'default_club' );
		if ( $default_club && get_option( 'wpcm_default_club', null ) !== sanitize_text_field( $default_club ) ) {
			$title             = sanitize_text_field( $default_club );
			$post              = array(
				'post_title'  => $title,
				'post_type'   => 'wpcm_club',
				'post_status' => 'publish',
			);
			$wpcm_default_club = wp_insert_post( $post );
			update_option( 'wpcm_default_club', $wpcm_default_club );

			$team    = __( 'First Team', 'wp-club-manager' );
			$team_id = self::insert_term( $team, 'wpcm_team' );

			$opponent_id    = 0;
			$setup_opponent = WPCM_Admin_Settings::get_request_var( 'setup_opponent' );
			$setup_opponent = $setup_opponent ? sanitize_text_field( $setup_opponent ) : '';
			if ( '' !== $setup_opponent ) {
				$args        = array(
					'post_title'  => $setup_opponent,
					'post_type'   => 'wpcm_club',
					'post_status' => 'publish',
				);
				$opponent_id = (int) wp_insert_post( $args );
			}

			// Only build a table and roster when both a season and a competition were created.
			if ( $season_id && $comp_id ) {

				$title    = $comp . ' -- ' . $season;
				$table_id = wp_insert_post(
					array(
						'post_title'  => $title,
						'post_type'   => 'wpcm_table',
						'post_status' => 'publish',
					)
				);
				if ( $table_id ) {
					wp_set_object_terms( $table_id, array( $season_id ), 'wpcm_season' );
					wp_set_object_terms( $table_id, array( $comp_id ), 'wpcm_comp' );
					if ( $team_id ) {
						wp_set_object_terms( $table_id, array( $team_id ), 'wpcm_team' );
					}
					$clubs = array_values( array_filter( array( (int) $wpcm_default_club, $opponent_id ) ) );
					update_post_meta( $table_id, '_wpcm_table_clubs', maybe_serialize( $clubs ) );
				}

				$title     = $team . ' -- ' . $season;
				$roster_id = wp_insert_post(
					array(
						'post_title'  => $title,
						'post_type'   => 'wpcm_roster',
						'post_status' => 'publish',
					)
				);
				if ( $roster_id ) {
					wp_set_object_terms( $roster_id, array( $season_id ), 'wpcm_season' );
					if ( $team_id ) {
						wp_set_object_terms( $roster_id, array( $team_id ), 'wpcm_team' );
					}
				}
			}
		}

		wp_safe_redirect( esc_url_raw( $this->get_next_step_link() ) );

		exit;
	}

	/**
	 * Locale settings.
	 */
	public function wpcm_setup_venue() {
		?>
		<h2><?php esc_html_e( 'Venue Setup', 'wp-club-manager' ); ?></h2>

		<p><?php esc_html_e( 'Setup your clubs home venue.', 'wp-club-manager' ); ?></p>

		<div class="ui hidden divider"></div>

		<form class="ui form" method="post">

			<div class="inline field">
				<label><?php esc_html_e( 'Home venue name:', 'wp-club-manager' ); ?></label>
				<input type="text" id="setup_home" name="setup_home" placeholder="<?php esc_attr_e( 'eg. London Stadium', 'wp-club-manager' ); ?>" />
			</div>

			<div class="inline field">
				<label><?php esc_html_e( 'Home venue address:', 'wp-club-manager' ); ?></label>
				<input type="text" name="term_meta[wpcm_address]" class="wpcm-address" placeholder="<?php esc_attr_e( 'London Stadium, London E20 2ST', 'wp-club-manager' ); ?>" />
			</div>

			<input type="hidden" name="term_meta[wpcm_longitude]" class="wpcm-longitude" value="-0.016526945751934363" />
			<input type="hidden" name="term_meta[wpcm_latitude]" class="wpcm-latitude" value="51.5391098892326" />

			<div id="wpcm-location-picker"></div>

			<div class="ui hidden section divider"></div>

			<input type="submit" class="ui large right floated primary button button-next" value="<?php esc_attr_e( 'Save &amp; continue', 'wp-club-manager' ); ?>" name="save_step" />
			<a href="<?php echo esc_url( $this->get_next_step_link() ); ?>" class="ui large right floated button"><?php esc_html_e( 'Skip this step', 'wp-club-manager' ); ?></a>

			<?php wp_nonce_field( 'wpcm-setup' ); ?>

		</form>
		<?php
	}

	/**
	 * Save Locale Settings.
	 */
	public function wpcm_setup_venue_save() {

		check_admin_referer( 'wpcm-setup' );

		$setup_home = WPCM_Admin_Settings::get_request_var( 'setup_home' );
		$home       = $setup_home ? sanitize_text_field( $setup_home ) : '';
		// An existing venue name used to fatal ("Cannot use object of type WP_Error as array").
		$t_id = '' !== $home ? self::insert_term( $home, 'wpcm_venue', false ) : 0;
		if ( $t_id ) {
			$post_id = (int) get_option( 'wpcm_default_club' );
			if ( $post_id ) {
				wp_set_object_terms( $post_id, array( $t_id ), 'wpcm_venue' );
			}

			$term_meta_value = WPCM_Admin_Settings::get_request_var( 'term_meta', true );
			if ( $term_meta_value ) {
				$term_meta = get_option( "taxonomy_term_$t_id" );
				$term_meta = is_array( $term_meta ) ? $term_meta : array();
				foreach ( $term_meta_value as $key => $value ) {
					if ( is_scalar( $value ) ) {
						$term_meta[ sanitize_key( $key ) ] = sanitize_text_field( $value );
					}
				}
				update_option( "taxonomy_term_$t_id", $term_meta );
			}
		}

		wp_safe_redirect( esc_url_raw( $this->get_next_step_link() ) );
		exit;
	}

	/**
	 * Create a term, or reuse it when a term with that name already exists.
	 *
	 * @param string $name         Term name.
	 * @param string $taxonomy     Taxonomy.
	 * @param bool   $set_position Whether to store tax_position 1 on the term.
	 * @return int Term ID, or 0 on failure.
	 */
	public static function insert_term( $name, $taxonomy, $set_position = true ) {
		$result  = wp_insert_term( $name, $taxonomy );
		$term_id = 0;

		if ( is_wp_error( $result ) ) {
			if ( 'term_exists' === $result->get_error_code() ) {
				$term_id = (int) $result->get_error_data();
			}
		} else {
			$term_id = (int) $result['term_id'];
		}

		if ( $term_id && $set_position ) {
			update_term_meta( $term_id, 'tax_position', 1 );
		}

		return $term_id;
	}

	/**
	 * Final step.
	 */
	public function wpcm_setup_ready() {

		?>

		<h2><?php esc_html_e( 'Your website is almost ready to go!', 'wp-club-manager' ); ?></h2>

		<div class="ui hidden divider"></div>

		<div class="ui two column stackable left aligned grid">
			<div class="row">
				<div class="column">
					<h4 class="ui header"><?php esc_html_e( 'What Next?', 'wp-club-manager' ); ?></h4>
					<p>
						<?php esc_html_e( 'The Setup Wizard has created your first season and setup some basic settings but before you can start adding matches we suggest that you go to the plugin settings and configure them to your needs.', 'wp-club-manager' ); ?>
					</p>
					<p>
						<a class="ui button" href="<?php echo esc_url( admin_url( 'admin.php?page=wpcm-settings' ) ); ?>"><?php esc_html_e( 'Go to plugin settings', 'wp-club-manager' ); ?></a>
					</p>
				</div>
				<div class="column">
					<h4 class="ui header"><?php esc_html_e( 'Need help?', 'wp-club-manager' ); ?></h4>
					<p>
						<?php esc_html_e( 'Our documentation provides all the information you need to setup and run your club or league website.', 'wp-club-manager' ); ?>
					</p>
					<p>
						<?php esc_html_e( 'If you need further help or need to report an issue please visit our support forum.', 'wp-club-manager' ); ?>
					</p>
					<div class="ui bulleted list">
						<a class="item" href="https://wpclubmanager.com/documentation/" target="_blank"><?php esc_html_e( 'WP Club Manager documentation', 'wp-club-manager' ); ?></a>
						<a class="item" href="https://wpclubmanager.com/documentation/" target="_blank"><?php esc_html_e( 'Getting started checklist', 'wp-club-manager' ); ?></a>
						<a class="item" href="https://wordpress.org/support/plugin/wp-club-manager" target="_blank"><?php esc_html_e( 'Community support forum', 'wp-club-manager' ); ?></a>
					</div>
				</div>
			</div>
		</div>

		<div class="ui hidden section divider"></div>

		<?php
	}
}

new WPCM_Admin_Setup_Wizard();

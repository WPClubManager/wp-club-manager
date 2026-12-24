<?php
/**
 * Handles taxonomies in admin
 *
 * @class       WPCM_Admin_Taxonomies
 * @version     2.2.0
 * @package     WPClubManager/Admin
 * @category    Class
 * @author      ClubPress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * WPCM_Admin_Taxonomies
 */
class WPCM_Admin_Taxonomies {

	/**
	 * Where the venue map starts when there is no pin to show: the London Stadium.
	 */
	const DEFAULT_LATITUDE  = '51.5391098892326';
	const DEFAULT_LONGITUDE = '-0.016526945751934363';

	/**
	 * Constructor
	 */
	public function __construct() {

		add_action( 'create_wpcm_season', array( $this, 'save_season_tax_positions' ), 10, 2 );
		add_action( 'create_wpcm_position', array( $this, 'save_position_tax_positions' ), 10, 2 );
		add_action( 'create_wpcm_jobs', array( $this, 'save_jobs_tax_positions' ), 10, 2 );

		add_action( 'wpcm_team_add_form_fields', array( $this, 'team_add_new_extra_fields' ), 10, 2 );
		add_action( 'wpcm_team_edit_form_fields', array( $this, 'team_edit_extra_fields' ), 10, 2 );

		add_action( 'edited_wpcm_team', array( $this, 'save_team_extra_fields' ), 10, 2 );
		add_action( 'create_wpcm_team', array( $this, 'save_team_extra_fields' ), 10, 2 );

		add_action( 'wpcm_comp_add_form_fields', array( $this, 'comp_add_new_extra_fields' ), 10, 2 );
		add_action( 'wpcm_comp_edit_form_fields', array( $this, 'comp_edit_extra_fields' ), 10, 2 );

		add_action( 'edited_wpcm_comp', array( $this, 'save_comp_extra_fields' ), 10, 2 );
		add_action( 'create_wpcm_comp', array( $this, 'save_comp_extra_fields' ), 10, 2 );

		add_action( 'wpcm_venue_add_form_fields', array( $this, 'venue_add_new_extra_fields' ), 10, 2 );
		add_action( 'wpcm_venue_edit_form_fields', array( $this, 'venue_edit_extra_fields' ), 10, 2 );

		add_action( 'edited_wpcm_venue', array( $this, 'save_venue_extra_fields' ), 10, 2 );
		add_action( 'create_wpcm_venue', array( $this, 'save_venue_extra_fields' ), 10, 2 );

		add_action( 'manage_wpcm_comp_custom_column', array( $this, 'comp_custom_columns' ), 5, 3 );
		add_action( 'manage_wpcm_season_custom_column', array( $this, 'season_custom_columns' ), 5, 3 );
		add_action( 'manage_wpcm_team_custom_column', array( $this, 'team_custom_columns' ), 5, 3 );
		add_action( 'manage_wpcm_venue_custom_column', array( $this, 'venue_custom_columns' ), 5, 3 );
		add_action( 'manage_wpcm_position_custom_column', array( $this, 'position_custom_columns' ), 5, 3 );
		add_action( 'manage_wpcm_jobs_custom_column', array( $this, 'position_custom_columns' ), 5, 3 );

		add_filter( 'manage_edit-wpcm_comp_columns', array( $this, 'comp_edit_columns' ) );
		add_filter( 'manage_edit-wpcm_season_columns', array( $this, 'season_edit_columns' ) );
		add_filter( 'manage_edit-wpcm_team_columns', array( $this, 'team_edit_columns' ) );
		add_filter( 'manage_edit-wpcm_venue_columns', array( $this, 'venue_edit_columns' ) );
		add_filter( 'manage_edit-wpcm_position_columns', array( $this, 'position_edit_columns' ) );
		add_filter( 'manage_edit-wpcm_jobs_columns', array( $this, 'position_edit_columns' ) );
	}

	/**
	 * Give a newly created term position 1 and push every other term in the taxonomy down one.
	 *
	 * @param int    $term_id  New term.
	 * @param string $taxonomy Taxonomy.
	 *
	 * @return void
	 */
	public static function move_new_term_to_top( $term_id, $taxonomy ) {
		$terms = get_terms( array(
			'taxonomy'   => $taxonomy,
			'hide_empty' => false,
			'exclude'    => array( (int) $term_id ),
		) );

		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$pos = (int) get_term_meta( $term->term_id, 'tax_position', true );
				update_term_meta( $term->term_id, 'tax_position', $pos + 1 );
			}
		}
		update_term_meta( $term_id, 'tax_position', 1 );
	}

	/**
	 * Read the posted term_meta[] fields, sanitised.
	 *
	 * @return array
	 */
	private static function get_posted_term_meta() {
		$values = WPCM_Admin_Settings::get_request_var( 'term_meta', true );
		if ( ! is_array( $values ) ) {
			return array();
		}

		$clean = array();
		foreach ( $values as $key => $value ) {
			if ( is_scalar( $value ) ) {
				$clean[ sanitize_key( $key ) ] = sanitize_text_field( $value );
			}
		}

		return $clean;
	}

	/**
	 * Get the legacy "taxonomy_term_{id}" option as an array.
	 *
	 * @param int $term_id
	 *
	 * @return array
	 */
	private static function get_term_options( $term_id ) {
		$term_meta = get_option( 'taxonomy_term_' . $term_id );

		return is_array( $term_meta ) ? $term_meta : array();
	}

	/**
	 * Thumbnail column added to category admin.
	 *
	 * @access public
	 *
	 * @param int $term_id
	 *
	 * @return void
	 */
	public function save_season_tax_positions( $term_id ) {

		self::move_new_term_to_top( $term_id, 'wpcm_season' );
	}

	/**
	 * Thumbnail column added to category admin.
	 *
	 * @access public
	 *
	 * @param int $term_id
	 *
	 * @return void
	 */
	public function save_position_tax_positions( $term_id ) {

		self::move_new_term_to_top( $term_id, 'wpcm_position' );
	}

	/**
	 * Thumbnail column added to category admin.
	 *
	 * @access public
	 *
	 * @param int $term_id
	 *
	 * @return void
	 */
	public function save_jobs_tax_positions( $term_id ) {

		self::move_new_term_to_top( $term_id, 'wpcm_jobs' );
	}

	/**
	 * Thumbnail column added to category admin.
	 *
	 * @access public
	 *
	 * @param mixed $tag
	 *
	 * @return void
	 */
	public function team_add_new_extra_fields( $tag ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		?>

		<div class="form-field">
			<label for="term_meta[wpcm_team_label]"><?php esc_html_e( 'Display Name', 'wp-club-manager' ); ?></label>
			<input name="term_meta[wpcm_team_label]" id="term_meta[wpcm_team_label]" type="text" value="<?php echo ( isset( $term_meta['wpcm_team_label'] ) && ! empty( $term_meta['wpcm_team_label'] ) ) ? esc_html( $term_meta['wpcm_team_label'] ) : ''; ?>"/>
			<p><?php esc_html_e( 'The team label is used to display a shortened version of the team name.', 'wp-club-manager' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Thumbnail column added to category admin.
	 *
	 * @access public
	 *
	 * @param WP_Term $tag
	 *
	 * @return void
	 */
	public function team_edit_extra_fields( $tag ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter

		$term_meta = self::get_term_options( $tag->term_id );
		?>

		<tr class="form-field">
			<th scope="row" valign="top">
				<label for="term_meta[wpcm_team_label]"><?php esc_html_e( 'Display Name', 'wp-club-manager' ); ?></label>
			</th>
			<td>
				<input name="term_meta[wpcm_team_label]" id="term_meta[wpcm_team_label]" type="text" value="<?php echo ! empty( $term_meta['wpcm_team_label'] ) ? esc_attr( $term_meta['wpcm_team_label'] ) : ''; ?>"/>
				<p class="description"><?php esc_html_e( 'The team label is used to display a shortened version of the team name.', 'wp-club-manager' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Thumbnail column added to category admin.
	 *
	 * @access public
	 *
	 * @param int $term_id
	 *
	 * @return void
	 */
	public function save_team_extra_fields( $term_id ) {
		$term_meta_value = self::get_posted_term_meta();
		if ( $term_meta_value ) {
			update_option( 'taxonomy_term_' . $term_id, array_merge( self::get_term_options( $term_id ), $term_meta_value ) );
		}
		if ( doing_action( 'create_wpcm_team' ) ) {
			self::move_new_term_to_top( $term_id, 'wpcm_team' );
		}
	}

	/**
	 * Thumbnail column added to category admin.
	 *
	 * @access public
	 *
	 * @param mixed $columns
	 *
	 * @return array
	 */
	public function team_edit_columns( $columns ) {

		$columns = array(
			'cb'    => '<input type="checkbox" />',
			'move'  => '',
			'name'  => __( 'Name', 'wp-club-manager' ),
			'label' => __( 'Label', 'wp-club-manager' ),
		);

		return $columns;
	}

	/**
	 * Thumbnail column added to category admin.
	 *
	 * @access public
	 *
	 * @param mixed  $value
	 * @param string $column
	 * @param int    $t_id
	 *
	 * @return void
	 */
	public function team_custom_columns( $value, $column, $t_id ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter

		global $post;

		$term_meta = get_option( "taxonomy_term_$t_id" );

		switch ( $column ) {
			case 'move':
				echo '<i class="dashicons dashicons-move"></i>';
				break;
			case 'label':
				echo esc_html( isset( $term_meta['wpcm_team_label'] ) ? $term_meta['wpcm_team_label'] : '' );
				break;
		}
	}

	/**
	 * Thumbnail column added to category admin.
	 *
	 * @access public
	 *
	 * @param mixed $tag
	 *
	 * @return void
	 */
	public function comp_add_new_extra_fields( $tag ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		?>

		<div class="form-field">
			<label for="term_meta[wpcm_comp_label]"><?php esc_html_e( 'Competition Label', 'wp-club-manager' ); ?></label>
			<input name="term_meta[wpcm_comp_label]" id="term_meta[wpcm_comp_label]" type="text" value="<?php echo ( isset( $term_meta['wpcm_comp_label'] ) && ! empty( $term_meta['wpcm_comp_label'] ) ) ? esc_html( $term_meta['wpcm_comp_label'] ) : ''; ?>"/>
			<p><?php esc_html_e( 'The competition label is used to display a shortened version of the competition name.', 'wp-club-manager' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Thumbnail column added to category admin.
	 *
	 * @access public
	 *
	 * @param WP_Term $tag
	 *
	 * @return void
	 */
	public function comp_edit_extra_fields( $tag ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter

		$term_meta = self::get_term_options( $tag->term_id );
		?>

		<tr class="form-field">
			<th scope="row" valign="top">
				<label for="term_meta[wpcm_comp_label]"><?php esc_html_e( 'Competition Label', 'wp-club-manager' ); ?></label>
			</th>
			<td>
				<input name="term_meta[wpcm_comp_label]" id="term_meta[wpcm_comp_label]" type="text" value="<?php echo ! empty( $term_meta['wpcm_comp_label'] ) ? esc_attr( $term_meta['wpcm_comp_label'] ) : ''; ?>"/>
				<p class="description"><?php esc_html_e( 'The competition label is used to display a shortened version of the competition name.', 'wp-club-manager' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Thumbnail column added to category admin.
	 *
	 * @access public
	 *
	 * @param int $term_id
	 *
	 * @return void
	 */
	public function save_comp_extra_fields( $term_id ) {
		$term_meta_value = self::get_posted_term_meta();
		if ( $term_meta_value ) {
			update_option( 'taxonomy_term_' . $term_id, array_merge( self::get_term_options( $term_id ), $term_meta_value ) );
		}
		if ( doing_action( 'create_wpcm_comp' ) ) {
			self::move_new_term_to_top( $term_id, 'wpcm_comp' );
		}
	}

	/**
	 * Thumbnail column added to category admin.
	 *
	 * @access public
	 * @param mixed $columns
	 * @return array
	 */
	public function comp_edit_columns( $columns ) {

		$columns = array(
			'cb'    => '<input type="checkbox" />',
			'move'  => '',
			'name'  => __( 'Name', 'wp-club-manager' ),
			'label' => __( 'Label', 'wp-club-manager' ),
		);

		return $columns;
	}

	/**
	 * Thumbnail column added to category admin.
	 *
	 * @access public
	 *
	 * @param mixed  $value
	 * @param string $column
	 * @param int    $t_id
	 *
	 * @return void
	 */
	public function comp_custom_columns( $value, $column, $t_id ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter

		global $post;

		$term_meta = get_option( "taxonomy_term_$t_id" );

		switch ( $column ) {
			case 'move':
				echo '<i class="dashicons dashicons-move"></i>';
				break;
			case 'label':
				echo esc_html( isset( $term_meta['wpcm_comp_label'] ) ? $term_meta['wpcm_comp_label'] : '' );
				break;
		}
	}

	/**
	 * Thumbnail column added to category admin.
	 *
	 * @access public
	 * @param mixed $columns
	 * @return array
	 */
	public function season_edit_columns( $columns ) {

		$columns = array(
			'cb'   => '<input type="checkbox" />',
			'move' => '',
			'name' => __( 'Name', 'wp-club-manager' ),
		);

		return $columns;
	}

	/**
	 * Thumbnail column added to category admin.
	 *
	 * @access public
	 *
	 * @param mixed  $value
	 * @param string $column
	 * @param int    $t_id
	 *
	 * @return void
	 */
	public function season_custom_columns( $value, $column, $t_id ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter

		global $post;

		switch ( $column ) {
			case 'move':
				echo '<i class="dashicons dashicons-move"></i>';
				break;
		}
	}

	/**
	 * Thumbnail column added to category admin.
	 *
	 * @access public
	 *
	 * @param mixed $tag
	 *
	 * @return void
	 */
	public function venue_add_new_extra_fields( $tag ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter

		$args = array(
			'taxonomy'   => 'wpcm_venue',
			'orderby'    => 'id',
			'order'      => 'DESC',
			'hide_empty' => false,
		);

		$term_meta = array(
			'wpcm_address'   => 'London Stadium, London, E20 2ST UK',
			'wpcm_latitude'  => self::DEFAULT_LATITUDE,
			'wpcm_longitude' => self::DEFAULT_LONGITUDE,
		);

		// Prefill from the last added venue that has coordinates. One whose lookup failed
		// has none, and the map would open at 0,0 in the sea.
		$terms = get_terms( $args );
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$venue_meta = self::get_term_options( $term->term_id );
				if ( self::has_coords( $venue_meta ) ) {
					$term_meta = $venue_meta;
					break;
				}
			}
		}

		$address     = isset( $term_meta['wpcm_address'] ) ? $term_meta['wpcm_address'] : '';
		$latitude    = $term_meta['wpcm_latitude'];
		$longitude   = $term_meta['wpcm_longitude'];
		$map_service = get_option( 'wpcm_map_select', 'google' );
		?>

		<div class="form-field">
			<label for="term_meta[wpcm_address]"><?php esc_html_e( 'Venue Address', 'wp-club-manager' ); ?></label>
			<input type="text" class="wpcm-address" name="term_meta[wpcm_address]" id="term_meta[wpcm_address]" value="<?php echo esc_attr( $address ); ?>">
			<?php
			if ( 'google' === $map_service ) {
				?>
				<p><div class="wpcm-location-picker"></div></p>
				<p class="description">
					<?php esc_html_e( "Drag the marker to the venue's location.", 'wp-club-manager' ); ?>
				</p>
				<?php
			}
			?>
		</div>

		<input type="hidden" class="wpcm-latitude" name="term_meta[wpcm_latitude]" id="term_meta[wpcm_latitude]" value="<?php echo esc_attr( $latitude ); ?>">

		<input type="hidden" class="wpcm-longitude" name="term_meta[wpcm_longitude]" id="term_meta[wpcm_longitude]" value="<?php echo esc_attr( $longitude ); ?>">

		<?php // The prefilled coordinates belong to another venue: these show on save whether the pin was moved. ?>
		<input type="hidden" class="wpcm-rendered-latitude" name="wpcm_rendered_latitude" value="<?php echo esc_attr( $latitude ); ?>">

		<input type="hidden" class="wpcm-rendered-longitude" name="wpcm_rendered_longitude" value="<?php echo esc_attr( $longitude ); ?>">

		<input type="hidden" class="wpcm-address-typed" name="wpcm_address_typed" value="">

		<div class="form-field">
			<label for="term_meta[wpcm_capacity]"><?php esc_html_e( 'Venue Capacity', 'wp-club-manager' ); ?></label>
			<input name="term_meta[wpcm_capacity]" id="term_meta[wpcm_capacity]" type="text" value="<?php echo ( isset( $term_meta['wpcm_capacity'] ) && ! empty( $term_meta['wpcm_capacity'] ) ) ? esc_html( $term_meta['wpcm_capacity'] ) : ''; ?>" size="8">
		</div>
		<?php
	}

	/**
	 * Thumbnail column added to category admin.
	 *
	 * @access public
	 *
	 * @param mixed $tag
	 *
	 * @return void
	 */
	public function venue_edit_extra_fields( $tag ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter

		$term_meta = self::get_term_options( $tag->term_id );
		$latitude  = isset( $term_meta['wpcm_latitude'] ) ? $term_meta['wpcm_latitude'] : '';
		$longitude = isset( $term_meta['wpcm_longitude'] ) ? $term_meta['wpcm_longitude'] : '';

		$map_service = get_option( 'wpcm_map_select', 'google' );
		?>

		<tr class="form-field">
			<th scope="row" valign="top"><label for="term_meta[wpcm_address]"><?php esc_html_e( 'Address', 'wp-club-manager' ); ?></label></th>
			<td>
				<input type="text" class="wpcm-address" name="term_meta[wpcm_address]" id="term_meta[wpcm_address]" value="<?php echo ( isset( $term_meta['wpcm_address'] ) && ! empty( $term_meta['wpcm_address'] ) ) ? esc_html( $term_meta['wpcm_address'] ) : ''; ?>">
				<?php
				if ( 'google' === $map_service && get_option( 'wpcm_google_map_api' ) ) {
					// Without coordinates the map starts at the default ones, but they are
					// only saved once the user places the pin. See locationpicker.js.
					?>
					<p><div class="wpcm-location-picker" data-default-latitude="<?php echo esc_attr( self::DEFAULT_LATITUDE ); ?>" data-default-longitude="<?php echo esc_attr( self::DEFAULT_LONGITUDE ); ?>"></div></p>
					<p class="description">
						<?php esc_html_e( "Drag the marker to the venue's location.", 'wp-club-manager' ); ?>
					</p>
					<?php
				}
				?>
			</td>
		</tr>

		<input type="hidden" <?php echo 'google' === $map_service ? 'class="wpcm-latitude"' : ''; ?> name="term_meta[wpcm_latitude]" id="term_meta[wpcm_latitude]" value="<?php echo esc_html( $latitude ); ?>">

		<input type="hidden" <?php echo 'google' === $map_service ? 'class="wpcm-longitude"' : ''; ?> name="term_meta[wpcm_longitude]" id="term_meta[wpcm_longitude]" value="<?php echo esc_html( $longitude ); ?>">

		<input type="hidden" class="wpcm-address-typed" name="wpcm_address_typed" value="">

		<tr class="form-field">
			<th scope="row" valign="top">
				<label for="term_meta[wpcm_capacity]"><?php esc_html_e( 'Venue Capacity', 'wp-club-manager' ); ?></label>
			</th>
			<td>
				<input name="term_meta[wpcm_capacity]" id="term_meta[wpcm_capacity]" type="text" value="<?php echo ( isset( $term_meta['wpcm_capacity'] ) && ! empty( $term_meta['wpcm_capacity'] ) ) ? esc_html( $term_meta['wpcm_capacity'] ) : ''; ?>" size="8">
			</td>
		</tr>
		<?php
	}

	/**
	 * Thumbnail column added to category admin.
	 *
	 * @access public
	 *
	 * @param int $term_id
	 *
	 * @return void
	 */
	public function save_venue_extra_fields( $term_id ) {

		$map_service     = get_option( 'wpcm_map_select', 'google' );
		$term_meta_value = self::get_posted_term_meta();

		if ( ! $term_meta_value ) {
			return;
		}

		$term_meta = self::get_term_options( $term_id );
		$address   = isset( $term_meta_value['wpcm_address'] ) ? trim( $term_meta_value['wpcm_address'] ) : '';

		$stored_address  = isset( $term_meta['wpcm_address'] ) ? (string) $term_meta['wpcm_address'] : '';
		$address_changed = $address !== $stored_address;

		if ( 'osm' === $map_service ) {
			// Geocode when address is set AND (address changed or no coordinates stored).
			$has_coords = ! empty( $term_meta['wpcm_latitude'] ) && ! empty( $term_meta['wpcm_longitude'] );
			if ( $address && ( ! $has_coords || $address_changed ) ) {
				$this->apply_geocoded_coords( $term_meta_value, $address, $address_changed, false );
			} elseif ( $has_coords && ! $address_changed ) {
				// Address unchanged and coordinates stored: preserve existing coordinates.
				$term_meta_value['wpcm_latitude']  = $term_meta['wpcm_latitude'];
				$term_meta_value['wpcm_longitude'] = $term_meta['wpcm_longitude'];
			}
		} elseif ( 'google' === $map_service ) {
			$stored_lat    = isset( $term_meta['wpcm_latitude'] ) ? (string) $term_meta['wpcm_latitude'] : '';
			$stored_lng    = isset( $term_meta['wpcm_longitude'] ) ? (string) $term_meta['wpcm_longitude'] : '';
			$submitted_lat = isset( $term_meta_value['wpcm_latitude'] ) ? (string) $term_meta_value['wpcm_latitude'] : '';
			$submitted_lng = isset( $term_meta_value['wpcm_longitude'] ) ? (string) $term_meta_value['wpcm_longitude'] : '';

			// The add form is prefilled with another venue's coordinates, and posts them again
			// as "rendered" so a pin the user moved can be told apart from the prefilled one.
			$rendered_lat = WPCM_Admin_Settings::get_request_var( 'wpcm_rendered_latitude' );
			$rendered_lng = WPCM_Admin_Settings::get_request_var( 'wpcm_rendered_longitude' );
			$has_rendered = is_string( $rendered_lat ) && is_string( $rendered_lng );

			$pin_unmoved = $has_rendered
				? self::is_same_coord( $submitted_lat, $rendered_lat ) && self::is_same_coord( $submitted_lng, $rendered_lng )
				: self::is_same_coord( $submitted_lat, $stored_lat ) && self::is_same_coord( $submitted_lng, $stored_lng );
			$pin_moved   = $has_rendered && ! $pin_unmoved;

			// Set by locationpicker.js when the user typed the address and the picker has not
			// moved the pin since, so the submitted coordinates are for some other address.
			$address_typed = '1' === WPCM_Admin_Settings::get_request_var( 'wpcm_address_typed' );

			// Without an API key the location picker may not load, so the coordinates can only
			// be trusted for a new or changed address when the pin was moved.
			$picker_works = (bool) get_option( 'wpcm_google_map_api' );

			// 0,0 is what a failed lookup used to store, so it counts as no coordinates.
			$no_coords = ! (float) $submitted_lat && ! (float) $submitted_lng;

			// The picker rewrites the address field when the page loads, so with a working
			// picker only an address the user typed makes an unmoved pin out of date.
			$stale_coords = $address_changed && $pin_unmoved && ( ! $picker_works || $address_typed );
			$untrusted    = $address_changed && ! $picker_works && ! $pin_moved;

			if ( $address && ( $no_coords || $stale_coords || $untrusted ) ) {
				// If the lookup fails, the old pin is cleared for an address the user typed,
				// and the next save looks it up again.
				$this->apply_geocoded_coords( $term_meta_value, $address, $address_changed, $picker_works && ! $address_typed );
			}
		}

		update_option( 'taxonomy_term_' . $term_id, array_merge( $term_meta, $term_meta_value ) );
	}

	/**
	 * Whether a venue has coordinates. 0,0 is what a failed lookup used to store, so it doesn't count.
	 *
	 * @param array $term_meta Venue term meta.
	 * @return bool
	 */
	private static function has_coords( $term_meta ) {
		$latitude  = isset( $term_meta['wpcm_latitude'] ) ? $term_meta['wpcm_latitude'] : '';
		$longitude = isset( $term_meta['wpcm_longitude'] ) ? $term_meta['wpcm_longitude'] : '';

		return is_numeric( $latitude ) && is_numeric( $longitude ) && ( (float) $latitude || (float) $longitude );
	}

	/**
	 * Whether two coordinates are the same point.
	 *
	 * Compared as numbers, because stored values may be floats from the geocoder and the
	 * location picker reformats the ones it submits. An empty coordinate only matches another.
	 *
	 * @param string $a First coordinate.
	 * @param string $b Second coordinate.
	 * @return bool
	 */
	private static function is_same_coord( $a, $b ) {
		if ( '' === $a || '' === $b ) {
			return $a === $b;
		}

		// 0.000001 degrees is about 10cm.
		return abs( (float) $a - (float) $b ) < 0.000001;
	}

	/**
	 * Geocode a venue address into the term meta being saved.
	 *
	 * A failed lookup returns 0,0, which is never written, or the map would centre
	 * on the Gulf of Guinea. Instead the submitted coordinates are kept when they can
	 * be trusted, and cleared when they are empty, 0,0 or belong to a previous address.
	 *
	 * @param array  $term_meta_value Term meta being saved, updated in place.
	 * @param string $address         Address to geocode.
	 * @param bool   $address_changed Whether the address differs from the stored one.
	 * @param bool   $keep_submitted  Whether the submitted coordinates can be kept on failure.
	 * @return void
	 */
	private function apply_geocoded_coords( &$term_meta_value, $address, $address_changed, $keep_submitted ) {
		$location = new WPCM_Geocoder( $address );

		if ( (float) $location->lat || (float) $location->lng ) {
			$term_meta_value['wpcm_latitude']  = $location->lat;
			$term_meta_value['wpcm_longitude'] = $location->lng;
			return;
		}

		// The picker submits 0,0 when it starts without coordinates, so that is never a real pin.
		$no_coords = ! (float) ( $term_meta_value['wpcm_latitude'] ?? 0 ) && ! (float) ( $term_meta_value['wpcm_longitude'] ?? 0 );

		if ( $no_coords || ( $address_changed && ! $keep_submitted ) ) {
			$term_meta_value['wpcm_latitude']  = '';
			$term_meta_value['wpcm_longitude'] = '';
		}
	}

	/**
	 * Thumbnail column added to category admin.
	 *
	 * @access public
	 * @param mixed $columns
	 * @return array
	 */
	public function venue_edit_columns( $columns ) {

		$columns = array(
			'cb'       => '<input type="checkbox" />',
			'name'     => __( 'Name', 'wp-club-manager' ),
			'address'  => __( 'Address', 'wp-club-manager' ),
			'capacity' => __( 'Capacity', 'wp-club-manager' ),
		);

		return $columns;
	}

	/**
	 * Thumbnail column added to category admin.
	 *
	 * @access public
	 *
	 * @param mixed  $value
	 * @param string $column
	 * @param int    $t_id
	 *
	 * @return void
	 */
	public function venue_custom_columns( $value, $column, $t_id ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter

		global $post;

		$term_meta = get_option( "taxonomy_term_$t_id" );

		switch ( $column ) {
			case 'address':
				echo ( isset( $term_meta['wpcm_address'] ) && ! empty( $term_meta['wpcm_address'] ) ) ? esc_html( $term_meta['wpcm_address'] ) : '';
				break;
			case 'capacity':
				echo ( isset( $term_meta['wpcm_capacity'] ) && ! empty( $term_meta['wpcm_capacity'] ) ) ? esc_html( $term_meta['wpcm_capacity'] ) : '';
				break;
		}
	}

	/**
	 * Thumbnail column added to category admin.
	 *
	 * @access public
	 * @param mixed $columns
	 * @return array
	 */
	public function position_edit_columns( $columns ) {

		$columns = array(
			'cb'    => '<input type="checkbox" />',
			'move'  => '',
			'name'  => __( 'Name', 'wp-club-manager' ),
			'posts' => __( 'Count', 'wp-club-manager' ),
		);

		return $columns;
	}

	/**
	 * Thumbnail column added to category admin.
	 *
	 * @access public
	 *
	 * @param mixed  $value
	 * @param string $column
	 * @param string $t_id
	 *
	 * @return void
	 */
	public function position_custom_columns( $value, $column, $t_id ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter

		global $post;

		$term_meta = get_option( "taxonomy_term_$t_id" );

		switch ( $column ) {
			case 'move':
				echo '<i class="dashicons dashicons-move"></i>';
				break;
		}
	}
}

new WPCM_Admin_Taxonomies();

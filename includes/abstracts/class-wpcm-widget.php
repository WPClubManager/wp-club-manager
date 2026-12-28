<?php
/**
 * Abstract Widget Class
 *
 * @author      Clubpress
 * @category    Widgets
 * @package     WPClubManager/Abstracts
 * @version     2.2.0
 * @extends     WP_Widget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * Widget Abstract class
 */
abstract class WPCM_Widget extends WP_Widget {

	/**
	 * @var string
	 */
	public $widget_cssclass;

	/**
	 * @var string
	 */
	public $widget_description;

	/**
	 * @var string
	 */
	public $widget_id;

	/**
	 * @var string
	 */
	public $widget_name;
	/**
	 * @var array
	 */
	public $settings;

	/**
	 * Constructor
	 */
	public function __construct() {
		$widget_ops = array(
			'classname'   => $this->widget_cssclass,
			'description' => $this->widget_description,
		);

		parent::__construct( $this->widget_id, $this->widget_name, $widget_ops );

		add_action( 'save_post', array( $this, 'flush_widget_cache' ) );
		add_action( 'deleted_post', array( $this, 'flush_widget_cache' ) );
		add_action( 'switch_theme', array( $this, 'flush_widget_cache' ) );
	}

	/**
	 * @param array $args
	 *
	 * @return bool
	 */
	public function get_cached_widget( $args ) {
		// Widgets rendered with the_widget() have no instance id, so they cannot share a cache slot.
		if ( empty( $args['widget_id'] ) ) {
			return false;
		}

		$cache = wp_cache_get( apply_filters( 'wpclubmanager_cached_widget_id', $this->widget_id ), 'widget' );

		if ( ! is_array( $cache ) ) {
			$cache = array();
		}

		if ( isset( $cache[ $args['widget_id'] ] ) ) {
			echo $cache[ $args['widget_id'] ]; // phpcs:ignore

			return true;
		}

		return false;
	}

	/**
	 * Cache the widget
	 *
	 * @param array  $args
	 * @param string $content
	 *
	 * @return string
	 */
	public function cache_widget( $args, $content ) {
		if ( empty( $args['widget_id'] ) ) {
			return $content;
		}

		$cache_key = apply_filters( 'wpclubmanager_cached_widget_id', $this->widget_id );
		$cache     = wp_cache_get( $cache_key, 'widget' );

		if ( ! is_array( $cache ) ) {
			$cache = array();
		}

		// Keep other instances of this widget cached alongside this one.
		$cache[ $args['widget_id'] ] = $content;

		/**
		 * Filter how long widget output is cached, in seconds.
		 *
		 * Output depends on the current date (fixtures, results, birthdays), so it must expire.
		 */
		$expire = (int) apply_filters( 'wpclubmanager_widget_cache_expiration', HOUR_IN_SECONDS, $this->widget_id );

		wp_cache_set( $cache_key, $cache, 'widget', $expire );

		return $content;
	}

	/**
	 * Flush the cache
	 */
	public function flush_widget_cache() {
		if ( $this->widget_id ) {
			wp_cache_delete( apply_filters( 'wpclubmanager_cached_widget_id', $this->widget_id ), 'widget' );
		}
	}

	/**
	 * Output the html at the start of a widget
	 *
	 * @param array $args
	 * @param array $instance
	 */
	public function widget_start( $args, $instance ) {
		echo $args['before_widget']; // phpcs:ignore

		$title = apply_filters( 'widget_title', empty( $instance['title'] ) ? '' : $instance['title'], $instance, $this->id_base );

		if ( $title ) {
			echo $args['before_title'] . esc_html( $title ) . $args['after_title']; // phpcs:ignore
		}
	}

	/**
	 * Output the html at the end of a widget
	 *
	 * @param array $args
	 */
	public function widget_end( $args ) {
		echo $args['after_widget']; // phpcs:ignore
	}

	/**
	 * @param array $new_instance
	 * @param array $old_instance
	 *
	 * @return array
	 */
	public function update( $new_instance, $old_instance ) {
		$instance = $old_instance;

		if ( ! $this->settings ) {
			return $instance;
		}

		// Loop settings and get values to save.
		foreach ( $this->settings as $key => $setting ) {
			if ( ! isset( $setting['type'] ) ) {
				continue;
			}

			if ( ! isset( $new_instance[ $key ] ) ) {
				$instance[ $key ] = '';
				continue;
			}

			// Format the value based on settings type.
			switch ( $setting['type'] ) {
				case 'number':
					$instance[ $key ] = absint( $new_instance[ $key ] );

					if ( isset( $setting['min'] ) && '' !== $setting['min'] ) {
						$instance[ $key ] = max( $instance[ $key ], $setting['min'] );
					}

					if ( isset( $setting['max'] ) && '' !== $setting['max'] ) {
						$instance[ $key ] = min( $instance[ $key ], $setting['max'] );
					}
					break;
				case 'textarea':
					$instance[ $key ] = wp_kses( trim( wp_unslash( $new_instance[ $key ] ) ), wp_kses_allowed_html( 'post' ) );
					break;
				case 'checkbox':
					$instance[ $key ] = sanitize_text_field( $new_instance[ $key ] );
					break;
				case 'player_stats':
					if ( is_array( $new_instance[ $key ] ) ) {
						$new_instance[ $key ] = implode( ',', $new_instance[ $key ] );
					}
					$instance[ $key ] = wp_strip_all_tags( $new_instance[ $key ] );
					break;
				case 'standings_columns':
					if ( is_array( $new_instance[ $key ] ) ) {
						$new_instance[ $key ] = implode( ',', $new_instance[ $key ] );
					}
					$instance[ $key ] = wp_strip_all_tags( $new_instance[ $key ] );
					break;
				default:
					$instance[ $key ] = sanitize_text_field( $new_instance[ $key ] );
					break;
			}

			/**
			 * Sanitize the value of a setting.
			 */
			$instance[ $key ] = apply_filters( 'wpclubmanager_widget_settings_sanitize_option', $instance[ $key ], $new_instance, $key, $setting );
		}

		$this->flush_widget_cache();

		return $instance;
	}

	/**
	 * form function.
	 *
	 * @param array $instance
	 *
	 * @return void
	 * @see    WP_Widget->form
	 * @access public
	 */
	public function form( $instance ) {

		if ( ! $this->settings ) {
			return;
		}

		foreach ( $this->settings as $key => $setting ) {
			$value = isset( $instance[ $key ] ) ? $instance[ $key ] : $setting['std'];

			switch ( $setting['type'] ) {
				case 'text':
					?>
					<p class="wpcm-widget-admin">
						<label for="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"><?php echo esc_html( $setting['label'] ); ?></label>
						<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"
								name="<?php echo esc_attr( $this->get_field_name( $key ) ); ?>" type="text"
								value="<?php echo esc_attr( $value ); ?>"/>
					</p>
					<?php
					break;
				case 'number':
					$setting = wp_parse_args(
						$setting,
						array(
							'step' => 1,
							'min'  => '',
							'max'  => '',
						)
					);
					?>
					<p class="wpcm-widget-admin">
						<label for="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"><?php echo esc_html( $setting['label'] ); ?></label>
						<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( $key ) ); ?>" type="number" step="<?php echo esc_attr( $setting['step'] ); ?>" min="<?php echo esc_attr( $setting['min'] ); ?>" max="<?php echo esc_attr( $setting['max'] ); ?>" value="<?php echo esc_attr( $value ); ?>"/>
					</p>
					<?php
					break;
				case 'select':
					?>
					<div class="wpcm-widget-admin">
						<label for="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"><?php echo esc_html( $setting['label'] ); ?></label>
						<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"
								name="<?php echo esc_attr( $this->get_field_name( $key ) ); ?>">
							<?php foreach ( $setting['options'] as $option_key => $option_value ) : ?>
								<option
									value="<?php echo esc_attr( $option_key ); ?>" <?php selected( $option_key, $value ); ?>><?php echo esc_html( $option_value ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<?php
					break;

				case 'tax_select':
					?>
					<div class="wpcm-widget-admin"><label
							for="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"><?php echo esc_html( $setting['label'] ); ?></label>
						<?php
						$args = array(
							'show_option_none' => __( 'All', 'wp-club-manager' ),
							'taxonomy'         => $setting['taxonomy'],
							'hide_empty'       => false,
							'meta_key'         => 'tax_position',
							'meta_compare'     => 'NUMERIC',
							'orderby'          => 'meta_value_num',
							'selected'         => $value,
							'name'             => $this->get_field_name( $key ),
							'id'               => $this->get_field_id( $key ),
						);
						wp_dropdown_categories( $args );
						?>
					</div>
					<?php
					break;

				case 'pages_select':
					?>
					<div class="wpcm-widget-admin"><label
							for="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"><?php echo esc_html( $setting['label'] ); ?></label>
						<?php
						$args = array(
							'show_option_none' => __( 'None', 'wp-club-manager' ),
							'selected'         => $value,
							'name'             => esc_attr( $this->get_field_name( $key ) ),
							'id'               => esc_attr( $this->get_field_id( $key ) ),
						);
						wp_dropdown_pages( $args ); // phpcs:ignore
						?>
					</div>
					<?php
					break;

				case 'posts_select':
					?>
					<div class="wpcm-widget-admin"><label
							for="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"><?php echo esc_html( $setting['label'] ); ?></label>
						<?php
						$args = array(
							// 'show_option_none'    => __( 'None', 'wp-club-manager' ),
							'show_option_none' => $setting['show_option_none'],
							'selected'         => $value,
							'name'             => $this->get_field_name( $key ),
							'id'               => $this->get_field_id( $key ),
							'post_type'        => $setting['post_type'],
							'orderby'          => $setting['orderby'],
							'order'            => $setting['order'],
							'limit'            => $setting['limit'],
						);
						wpcm_dropdown_posts( $args );
						?>
					</div>
					<?php
					break;

				case 'checkbox':
					?>
					<p class="wpcm-widget-admin">
						<input id="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"
								name="<?php echo esc_attr( $this->get_field_name( $key ) ); ?>" type="checkbox"
								value="1" <?php checked( $value, '1' ); ?> />
						<label for="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"><?php echo esc_html( $setting['label'] ); ?></label>
					</p>
					<?php
					break;

				case 'orderby_players_stats':
					$player_stats_labels = wpcm_get_player_stats_names();
					?>
					<div class="wpcm-widget-admin">
						<label
							for="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"><?php esc_html_e( 'Order by', 'wp-club-manager' ); ?></label>
						<select id="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"
								name="<?php echo esc_attr( $this->get_field_name( $key ) ); ?>">
							<?php foreach ( $setting['options'] as $option_key => $option_value ) : ?>
								<option
									value="<?php echo esc_attr( $option_key ); ?>" <?php selected( $option_key, $value ); ?>><?php echo esc_html( $option_value ); ?></option>
							<?php endforeach; ?>
							<?php foreach ( $player_stats_labels as $option_key => $option_value ) : ?>

								<option id="<?php echo esc_attr( $key ); ?>"
										value="<?php echo esc_attr( esc_attr( $option_key ) ); ?>" <?php selected( $option_key, $value ); ?>><?php echo esc_html( wp_strip_all_tags( $option_value ) ); ?></option>

							<?php endforeach; ?>
						</select>
					</div>
					<?php
					break;

				case 'player_stats':
					$stats_labels = wpcm_get_player_all_names();
					$stats        = explode( ',', $value );
					?>
					<div class="wpcm-widget-admin">
						<table>
							<tr>
								<?php
								$count = 0;
								foreach ( $stats_labels as $option_key => $option_value ) {
									++$count;
									if ( $count > 2 ) {
										$count = 1;
										echo '</tr><tr>';
									}
									?>
									<td>
										<label class="selectit"
												for="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>-<?php echo esc_attr( $option_key ); ?>">
											<input type="checkbox"
													id="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>-<?php echo esc_attr( $option_key ); ?>"
													name="<?php echo esc_attr( $this->get_field_name( $key ) ); ?>[]"
													value="<?php echo esc_attr( $option_key ); ?>" <?php checked( in_array( $option_key, $stats, true ) ); ?> />
											<?php echo esc_html( wp_strip_all_tags( $option_value ) ); ?>
										</label>
									</td>
								<?php } ?>
							</tr>
						</table>
					</div>
					<?php
					break;

				case 'orderby_standings_columns':
					$standings_columns_labels = wpcm_get_preset_labels( 'standings', 'name' );
					?>
					<div class="wpcm-widget-admin">
						<label
							for="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"><?php esc_html_e( 'Order by', 'wp-club-manager' ); ?></label>
						<select id="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"
								name="<?php echo esc_attr( $this->get_field_name( $key ) ); ?>">
							<?php foreach ( $standings_columns_labels as $option_key => $option_value ) : ?>

								<option id="<?php echo esc_attr( $key ); ?>"
										value="<?php echo esc_attr( $option_key ); ?>" <?php selected( $option_key, $value ); ?>><?php echo esc_html( wp_strip_all_tags( $option_value ) ); ?></option>

							<?php endforeach; ?>
						</select>
					</div>
					<?php
					break;

				case 'standings_columns':
					$column_labels = wpcm_get_preset_labels( 'standings', 'label' );
					$columns       = explode( ',', $value );
					?>
					<div class="wpcm-widget-admin">
						<table>
							<tr>
								<?php
								$count = 0;
								foreach ( $column_labels as $option_key => $option_value ) {
									++$count;
									if ( $count > 4 ) {
										$count = 1;
										echo '</tr><tr>';
									}
									?>
									<td>
										<label class="selectit"
												for="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>-<?php echo esc_attr( $option_key ); ?>">
											<input type="checkbox" id="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>-<?php echo esc_attr( $option_key ); ?>" name="<?php echo esc_attr( $this->get_field_name( $key ) ); ?>[]" value="<?php echo esc_attr( $option_key ); ?>" <?php checked( in_array( $option_key, $columns, true ) ); ?> />
											<?php echo esc_html( wp_strip_all_tags( $option_value ) ); ?>
										</label>
									</td>
								<?php } ?>
							</tr>
						</table>
					</div>
					<?php
					break;

				case 'focus_select':
					if ( is_club_mode() ) {
						$focus_options = array(
							''       => __( 'Default Club', 'wp-club-manager' ),
							'top'    => __( 'Top', 'wp-club-manager' ),
							'bottom' => __( 'Bottom', 'wp-club-manager' ),
						);
					} else {
						$focus_options = array(
							'top'    => __( 'Top', 'wp-club-manager' ),
							'bottom' => __( 'Bottom', 'wp-club-manager' ),
						);
					}
					?>
					<div class="wpcm-widget-admin">
						<label for="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"><?php echo esc_html( $setting['label'] ); ?></label>
						<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( $key ) ); ?>"
								name="<?php echo esc_attr( $this->get_field_name( $key ) ); ?>">
							<?php foreach ( $focus_options as $option_key => $option_value ) : ?>
								<option
									value="<?php echo esc_attr( $option_key ); ?>" <?php selected( $option_key, $value ); ?>><?php echo esc_html( wp_strip_all_tags( $option_value ) ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<?php
					break;

				case 'section_heading':
					?>
					<h4><?php echo esc_html( $setting['label'] ); ?></h4>
					<?php
					break;

				default:
					do_action( 'wpclubmanager_widget_field_' . $setting['type'], $key, $value, $setting, $instance );
					break;
			}
		}
	}
}

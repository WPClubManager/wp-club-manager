<?php
/**
 * Fixtures Widget
 *
 * @author      ClubPress
 * @category    Widgets
 * @package     WPClubManager/Widgets
 * @version     2.1.12
 * @extends     WPCM_Widget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} // Exit if accessed directly

/**
 * WPCM_Fixtures_Widget
 */
class WPCM_Fixtures_Widget extends WPCM_Widget {


	/**
	 * constructor
	 *
	 * @access public
	 * @return void
	 */
	public function __construct() {

		/* Widget variable settings. */
		$this->widget_cssclass    = 'wpcm-widget widget-fixtures';
		$this->widget_description = __( 'Display upcoming fixtures.', 'wp-club-manager' );
		$this->widget_id          = 'wpcm_fixtures';
		$this->widget_name        = __( 'WPCM Fixtures', 'wp-club-manager' );
		$this->settings           = array(
			'title'           => array(
				'type'  => 'text',
				'std'   => __( 'Fixtures', 'wp-club-manager' ),
				'label' => __( 'Title', 'wp-club-manager' ),
			),
			'limit'           => array(
				'type'  => 'number',
				'step'  => 1,
				'min'   => 1,
				'max'   => '',
				'std'   => 3,
				'label' => __( 'Limit', 'wp-club-manager' ),
			),
			'comp'            => array(
				'type'     => 'tax_select',
				'taxonomy' => 'wpcm_comp',
				'std'      => '',
				'label'    => __( 'Competition', 'wp-club-manager' ),
			),
			'season'          => array(
				'type'     => 'tax_select',
				'taxonomy' => 'wpcm_season',
				'std'      => '',
				'label'    => __( 'Season', 'wp-club-manager' ),
			),
			'team'            => array(
				'type'     => 'tax_select',
				'taxonomy' => 'wpcm_team',
				'std'      => '',
				'label'    => __( 'Team', 'wp-club-manager' ),
			),
			'venue'           => array(
				'type'    => 'select',
				'std'     => 'all',
				'label'   => __( 'Venue', 'wp-club-manager' ),
				'options' => array(
					'all'  => __( 'All', 'wp-club-manager' ),
					'home' => __( 'Home', 'wp-club-manager' ),
					'away' => __( 'Away', 'wp-club-manager' ),
				),
			),
			'display_options' => array(
				'type'  => 'section_heading',
				'label' => __( 'Display Options', 'wp-club-manager' ),
				'std'   => '',
			),
			'show_abbr'       => array(
				'type'  => 'checkbox',
				'std'   => '',
				'label' => __( 'Abbreviations', 'wp-club-manager' ),
			),
			'show_date'       => array(
				'type'  => 'checkbox',
				'std'   => '1',
				'label' => __( 'Date', 'wp-club-manager' ),
			),
			'show_time'       => array(
				'type'  => 'checkbox',
				'std'   => '1',
				'label' => __( 'Kick Off', 'wp-club-manager' ),
			),
			'show_comp'       => array(
				'type'  => 'checkbox',
				'std'   => '1',
				'label' => __( 'Competition', 'wp-club-manager' ),
			),
			'show_team'       => array(
				'type'  => 'checkbox',
				'std'   => '',
				'label' => __( 'Team', 'wp-club-manager' ),
			),
			'show_countdown'  => array(
				'type'  => 'checkbox',
				'std'   => '',
				'label' => __( 'Countdown', 'wp-club-manager' ),
			),
			'link_options'    => array(
				'type'  => 'section_heading',
				'label' => __( 'Link Options', 'wp-club-manager' ),
				'std'   => '',
			),
			'linktext'        => array(
				'type'  => 'text',
				'std'   => __( 'View all standings', 'wp-club-manager' ),
				'label' => __( 'Link text', 'wp-club-manager' ),
			),
			'linkpage'        => array(
				'type'  => 'pages_select',
				'label' => __( 'Link page', 'wp-club-manager' ),
				'std'   => '',
			),

		);
		parent::__construct();
	}

	/**
	 * Query the fixtures and return them.
	 *
	 * @param array $args
	 * @param array $instance
	 *
	 * @return WP_Query
	 */
	public function get_fixtures( $args, $instance ) {
		$instance = $this->parse_instance( $instance );
		$limit    = absint( $instance['limit'] );
		// Term IDs; "All" is saved as -1, and the std value is the word 'All'.
		$comp   = (int) $instance['comp'];
		$season = (int) $instance['season'];
		$team   = (int) $instance['team'];
		$club   = get_option( 'wpcm_default_club' );
		$venue  = $instance['venue'];
		if ( 0 === $limit ) {
			$limit = -1;
		}
		if ( $comp <= 0 ) {
			$comp = null;
		}
		if ( $season <= 0 ) {
			$season = null;
		}
		if ( $team <= 0 ) {
			$team = null;
		}

		$query_args = array(
			'numberposts'    => $limit,
			'order'          => 'ASC',
			'orderby'        => 'post_date',
			'post_type'      => 'wpcm_match',
			'post_status'    => 'future',
			'posts_per_page' => $limit,
		);

		// Without a default club (league mode) list every club's fixtures.
		$club_query = self::club_meta_query( $club, $venue );
		if ( $club_query ) {
			$query_args['meta_query'] = array( $club_query ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}

		if ( isset( $comp ) ) {
			$query_args['tax_query'][] = array(
				'taxonomy' => 'wpcm_comp',
				'terms'    => $comp,
				'field'    => 'term_id',
			);
		}

		if ( isset( $season ) ) {
			$query_args['tax_query'][] = array(
				'taxonomy' => 'wpcm_season',
				'terms'    => $season,
				'field'    => 'term_id',
			);
		}

		if ( isset( $team ) ) {
			$query_args['tax_query'][] = array(
				'taxonomy' => 'wpcm_team',
				'terms'    => $team,
				'field'    => 'term_id',
			);
		}

		return new WP_Query( apply_filters( 'wpclubmanager_fixtures_widget_query_args', $query_args ) );
	}

	/**
	 * widget function.
	 *
	 * @param array $args
	 * @param array $instance
	 *
	 * @return void
	 * @see    WP_Widget
	 * @access public
	 */
	public function widget( $args, $instance ) {
		if ( $this->get_cached_widget( $args ) ) {
			return;
		}

		ob_start();

		$instance = $this->parse_instance( $instance );
		$this->widget_start( $args, $instance );
		$fixtures = $this->get_fixtures( $args, $instance );
		if ( $fixtures && $fixtures->have_posts() ) {
			echo wp_kses_post( apply_filters( 'wpclubmanager_before_widget_fixtures', '<ul class="wpcm-matches-widget">' ) );

			while ( $fixtures->have_posts() ) :
				$fixtures->the_post();

				$post      = get_the_ID();
				$badges    = wpcm_get_match_badges( $post, 'crest-medium' );
				$comp      = wpcm_get_match_comp( $post );
				$team      = wpcm_get_match_team( $post );
				$show_abbr = ! empty( $instance['show_abbr'] );
				$show_date = ! empty( $instance['show_date'] );
				$show_time = ! empty( $instance['show_time'] );
				$show_comp = ! empty( $instance['show_comp'] );
				$show_team = ! empty( $instance['show_team'] );
				if ( $show_abbr ) {
					$sides = wpcm_get_match_clubs( $post, true );
				} else {
					$sides = wpcm_get_match_clubs( $post );
				}
				$show_countdown = ! empty( $instance['show_countdown'] );
				if ( $show_countdown ) {
					wp_enqueue_script( 'jquery-countdown', WPCM()->plugin_url() . '/assets/js/vendor/jquery.countdown.min.js', array( 'jquery' ), '2.2.0', true );
				}

				wpclubmanager_get_template( 'content-widget-fixtures.php', array(
					'team'           => $team,
					'comp'           => $comp,
					'sides'          => $sides,
					'badges'         => $badges,
					'show_abbr'      => $show_abbr,
					'show_date'      => $show_date,
					'show_time'      => $show_time,
					'show_comp'      => $show_comp,
					'show_team'      => $show_team,
					'show_countdown' => $show_countdown,
				) );

			endwhile;

			echo wp_kses_post( apply_filters( 'wpclubmanager_after_widget_fixtures', '</ul>' ) );
		} else {
			echo '<p class="inner">' . esc_html__( 'No more matches scheduled.', 'wp-club-manager' ) . '</p>';
		}

		wp_reset_postdata();

		$instance = $this->parse_instance( $instance );
		$linktext = $instance['linktext'];
		$linkpage = (int) $instance['linkpage'];
		if ( $linkpage <= 0 ) {
			$linkpage = null;
		}

		if ( isset( $linkpage ) ) {
			echo '<a href="' . esc_url( get_page_link( $linkpage ) ) . '" class="wpcm-view-link">' . esc_html( $linktext ) . '</a>';
		}

		$this->widget_end( $args );

		echo wp_kses_post( $this->cache_widget( $args, ob_get_clean() ) );
	}

	/**
	 * Fill in missing settings with their defaults.
	 *
	 * @param array $instance Widget settings.
	 *
	 * @return array
	 */
	private function parse_instance( $instance ) {
		$defaults = array();
		foreach ( $this->settings as $key => $setting ) {
			$defaults[ $key ] = $setting['std'];
		}

		return wp_parse_args( (array) $instance, $defaults );
	}

	/**
	 * Meta query clause restricting matches to the default club.
	 *
	 * @param mixed  $club  Default club ID, empty when not set.
	 * @param string $venue all, home or away.
	 *
	 * @return array Empty when there is no default club.
	 */
	public static function club_meta_query( $club, $venue ) {
		if ( empty( $club ) ) {
			return array();
		}
		if ( 'home' === $venue ) {
			return array(
				'key'   => 'wpcm_home_club',
				'value' => $club,
			);
		}
		if ( 'away' === $venue ) {
			return array(
				'key'   => 'wpcm_away_club',
				'value' => $club,
			);
		}

		return array(
			'relation' => 'OR',
			array(
				'key'   => 'wpcm_home_club',
				'value' => $club,
			),
			array(
				'key'   => 'wpcm_away_club',
				'value' => $club,
			),
		);
	}
}

<?php
/**
 * Shared fixtures for the match area tests.
 */

abstract class MatchesTestCase extends WPCMTestCase {

	/**
	 * Original $_POST / $_REQUEST, restored after each test.
	 *
	 * @var array
	 */
	private $saved_post = array();

	/**
	 * @var array
	 */
	private $saved_request = array();

	/**
	 * @var array
	 */
	private $saved_get = array();

	public function _setUp() {
		parent::_setUp();

		$this->saved_post    = $_POST;
		$this->saved_request = $_REQUEST;
		$this->saved_get     = $_GET;

		update_option( 'wpcm_mode', 'club' );
		update_option( 'wpcm_sport', 'soccer' );
		update_option( 'wpcm_match_title_format', '%home% vs %away%' );
		update_option( 'wpcm_match_clubs_separator', 'v' );
		update_option( 'wpcm_match_goals_delimiter', '-' );
		update_option( 'wpcm_hide_scores', 'no' );
		update_option( 'wpcm_disable_cache', 'yes' );

		add_image_size( 'crest-small', 25, 25, false );
		add_image_size( 'crest-medium', 50, 50, false );
	}

	public function _tearDown() {
		$_POST    = $this->saved_post;
		$_REQUEST = $this->saved_request;
		$_GET     = $this->saved_get;

		wp_set_current_user( 0 );

		parent::_tearDown();
	}

	/**
	 * Create a published club.
	 *
	 * @param string $title Club name.
	 * @param array  $meta  Optional post meta.
	 *
	 * @return int
	 */
	protected function create_club( $title, $meta = array() ) {
		$id = self::factory()->post->create( array(
			'post_type'   => 'wpcm_club',
			'post_title'  => $title,
			'post_status' => 'publish',
		) );
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}

		return $id;
	}

	/**
	 * Create a match.
	 *
	 * @param int|null $home  Home club ID.
	 * @param int|null $away  Away club ID.
	 * @param array    $args  post_date, post_status, meta, terms (taxonomy => term IDs).
	 *
	 * @return int
	 */
	protected function create_match( $home, $away = null, $args = array() ) {
		$args = array_merge( array(
			'post_date'   => '2024-03-02 15:00:00',
			'post_status' => 'publish',
			'meta'        => array(),
			'terms'       => array(),
			// Unique, so one permalink is never a prefix of another.
			'post_title'  => 'Match ' . wp_generate_password( 8, false ),
		), $args );

		$id = self::factory()->post->create( array(
			'post_type'   => 'wpcm_match',
			'post_title'  => $args['post_title'],
			'post_status' => $args['post_status'],
			'post_date'   => $args['post_date'],
			'post_content' => isset( $args['post_content'] ) ? $args['post_content'] : '',
			'post_excerpt' => isset( $args['post_excerpt'] ) ? $args['post_excerpt'] : '',
		) );

		if ( $home ) {
			update_post_meta( $id, 'wpcm_home_club', $home );
		}
		if ( $away ) {
			update_post_meta( $id, 'wpcm_away_club', $away );
		}
		foreach ( $args['meta'] as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}
		foreach ( $args['terms'] as $taxonomy => $terms ) {
			wp_set_object_terms( $id, $terms, $taxonomy );
		}

		return $id;
	}

	/**
	 * Create a played match with a score.
	 *
	 * @param int   $home       Home club ID.
	 * @param int   $away       Away club ID.
	 * @param int   $home_goals Home score.
	 * @param int   $away_goals Away score.
	 * @param array $args       Extra args for create_match().
	 *
	 * @return int
	 */
	protected function create_result( $home, $away, $home_goals, $away_goals, $args = array() ) {
		$args         = array_merge( array( 'meta' => array() ), $args );
		$args['meta'] = array_merge( array(
			'wpcm_played'     => '1',
			'wpcm_home_goals' => (string) $home_goals,
			'wpcm_away_goals' => (string) $away_goals,
			'wpcm_goals'      => array(
				'total' => array(
					'home' => (string) $home_goals,
					'away' => (string) $away_goals,
				),
			),
		), $args['meta'] );

		return $this->create_match( $home, $away, $args );
	}

	/**
	 * Create a term and return its ID.
	 *
	 * @param string $name     Term name.
	 * @param string $taxonomy Taxonomy.
	 *
	 * @return int
	 */
	protected function create_term( $name, $taxonomy ) {
		$term = wp_insert_term( $name, $taxonomy );
		$this->assertNotWPError( $term );

		return (int) $term['term_id'];
	}

	/**
	 * Log in as an administrator and build a valid meta box request.
	 *
	 * @param array $fields Posted fields.
	 */
	protected function set_meta_box_request( $fields ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$nonce = wp_create_nonce( 'wpclubmanager_save_data' );

		// WordPress slashes request data, the handlers unslash it.
		$_POST                                = wp_slash( $fields );
		$_POST['wpclubmanager_meta_nonce']    = $nonce;
		$_REQUEST                             = $_POST;
		$_REQUEST['wpclubmanager_meta_nonce'] = $nonce;
	}

	/**
	 * Store the default club as an integer, as the setup wizard does. A
	 * persistent object cache hands the integer back from get_option().
	 *
	 * @param int $club_id Club ID.
	 */
	protected function set_default_club_as_integer( $club_id ) {
		delete_option( 'wpcm_default_club' );
		add_option( 'wpcm_default_club', (int) $club_id );
		$this->assertSame( (int) $club_id, get_option( 'wpcm_default_club' ) );
	}

	/**
	 * Switch to an individual (no away team) sport.
	 */
	protected function register_individual_sport() {
		update_option( 'wpcm_sport', 'athletics' );
		add_filter( 'wpcm_sports', function ( $sports ) {
			$sports['athletics'] = array(
				'name'              => 'Athletics',
				'has_teams'         => false,
				'terms'             => array(),
				'stats_labels'      => array(
					'mvp' => array(
						'name'  => 'Player of Match',
						'label' => 'POM',
					),
				),
				'standings_columns' => array(),
			);
			return $sports;
		} );
	}

	/**
	 * Create an image attachment from a generated PNG.
	 *
	 * @param string $name File name without extension.
	 *
	 * @return int
	 */
	protected function create_image_attachment( $name ) {
		$file = get_temp_dir() . $name . '.png';
		$img  = imagecreatetruecolor( 60, 60 );
		imagepng( $img, $file );
		imagedestroy( $img );

		return self::factory()->attachment->create_upload_object( $file );
	}

	/**
	 * Capture output of a callable.
	 *
	 * @param callable $callback Callback.
	 * @param array    $args     Arguments.
	 *
	 * @return string
	 */
	protected function capture( $callback, $args = array() ) {
		ob_start();
		call_user_func_array( $callback, $args );

		return ob_get_clean();
	}

	/**
	 * Render a plugin template with $post set up as the global post.
	 *
	 * @param string $template Template name relative to templates/.
	 * @param int    $post_id  Post to set up.
	 * @param array  $args     Template args.
	 *
	 * @return string
	 */
	protected function render_template( $template, $post_id, $args = array() ) {
		global $post;
		$post = get_post( $post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $post );

		ob_start();
		wpclubmanager_get_template( $template, $args );
		$html = ob_get_clean();

		wp_reset_postdata();

		return $html;
	}
}

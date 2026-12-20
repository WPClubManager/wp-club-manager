<?php
/**
 * Tests for WPCM_Post_Types (post type and taxonomy arguments, future match
 * visibility) and the conditional functions.
 */

class CoreRegistrationTest extends WPCMTestCase {

	public function _tearDown() {
		foreach ( array( 'wpclubmanager_player_slug', 'wpclubmanager_staff_slug', 'wpclubmanager_match_slug', 'wpclubmanager_table_slug', 'wpcm_mode', 'wpcm_sport' ) as $option ) {
			delete_option( $option );
		}
		unset( $_SERVER['HTTP_X_REQUESTED_WITH'] );
		parent::_tearDown();
	}

	// -----------------------------------------------------------------------
	// Post types
	// -----------------------------------------------------------------------

	public function post_types() {
		return array(
			array( 'wpcm_club' ),
			array( 'wpcm_player' ),
			array( 'wpcm_staff' ),
			array( 'wpcm_match' ),
			array( 'wpcm_table' ),
			array( 'wpcm_sponsor' ),
		);
	}

	/** @dataProvider post_types */
	public function test_post_type_uses_own_capabilities( $post_type ) {
		$object = get_post_type_object( $post_type );
		$this->assertTrue( $object->map_meta_cap );
		$this->assertSame( 'edit_' . $post_type . 's', $object->cap->edit_posts );
		$this->assertSame( 'publish_' . $post_type . 's', $object->cap->publish_posts );
		$this->assertTrue( $object->show_in_rest );
	}

	/** @dataProvider post_types */
	public function test_editor_without_plugin_caps_cannot_edit_wpcm_posts( $post_type ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertFalse( current_user_can( get_post_type_object( $post_type )->cap->edit_posts ) );
	}

	public function test_default_rewrite_slugs() {
		$this->assertSame( 'player', get_post_type_object( 'wpcm_player' )->rewrite['slug'] );
		$this->assertSame( 'staff', get_post_type_object( 'wpcm_staff' )->rewrite['slug'] );
		$this->assertSame( 'match', get_post_type_object( 'wpcm_match' )->rewrite['slug'] );
		$this->assertSame( 'table', get_post_type_object( 'wpcm_table' )->rewrite['slug'] );
		$this->assertSame( 'sponsors', get_post_type_object( 'wpcm_sponsor' )->rewrite['slug'] );
		$this->assertFalse( get_post_type_object( 'wpcm_club' )->rewrite );
	}

	public function test_rewrite_slugs_follow_permalink_options() {
		update_option( 'wpclubmanager_player_slug', 'squad/' );
		update_option( 'wpclubmanager_staff_slug', 'coaches' );
		update_option( 'wpclubmanager_match_slug', 'fixture' );
		update_option( 'wpclubmanager_table_slug', 'standings' );

		wpcm_flush_rewrite_rules();

		$this->assertSame( 'squad', get_post_type_object( 'wpcm_player' )->rewrite['slug'] );
		$this->assertSame( 'coaches', get_post_type_object( 'wpcm_staff' )->rewrite['slug'] );
		$this->assertSame( 'fixture', get_post_type_object( 'wpcm_match' )->rewrite['slug'] );
		$this->assertSame( 'standings', get_post_type_object( 'wpcm_table' )->rewrite['slug'] );

		delete_option( 'wpclubmanager_player_slug' );
		delete_option( 'wpclubmanager_staff_slug' );
		delete_option( 'wpclubmanager_match_slug' );
		delete_option( 'wpclubmanager_table_slug' );
		wpcm_flush_rewrite_rules();
	}

	public function test_register_post_types_filters_are_applied() {
		add_filter(
			'wpclubmanager_register_post_type_sponsor',
			function ( $args ) {
				$args['has_archive'] = 'our-sponsors';
				return $args;
			}
		);

		wpcm_flush_rewrite_rules();

		$this->assertSame( 'our-sponsors', get_post_type_object( 'wpcm_sponsor' )->has_archive );

		remove_all_filters( 'wpclubmanager_register_post_type_sponsor' );
		wpcm_flush_rewrite_rules();
	}

	public function test_roster_is_private_and_club_mode_only() {
		update_option( 'wpcm_mode', 'club' );
		wpcm_flush_rewrite_rules();
		$roster = get_post_type_object( 'wpcm_roster' );
		$this->assertNotNull( $roster );
		$this->assertFalse( $roster->public );
		$this->assertFalse( $roster->publicly_queryable );

		update_option( 'wpcm_mode', 'league' );
		wpcm_flush_rewrite_rules();
		$this->assertFalse( post_type_exists( 'wpcm_roster' ) );

		update_option( 'wpcm_mode', 'club' );
		wpcm_flush_rewrite_rules();
	}

	/**
	 * Several "not found in trash" labels had no text domain.
	 */
	public function test_all_post_type_labels_are_in_plugin_text_domain() {
		$untranslated = array();
		add_filter(
			'gettext',
			function ( $translation, $text, $domain ) use ( &$untranslated ) {
				if ( 'default' === $domain && 0 === strpos( $text, 'No ' ) && false !== strpos( $text, 'found in trash' ) ) {
					$untranslated[] = $text;
				}
				return $translation;
			},
			10,
			3
		);

		update_option( 'wpcm_mode', 'club' );
		wpcm_flush_rewrite_rules();

		$this->assertSame( array(), $untranslated );
	}

	public function test_rest_api_allowed_post_types_adds_player() {
		$this->assertSame( array( 'post', 'wpcm_player' ), WPCM_Post_Types::rest_api_allowed_post_types( array( 'post' ) ) );
	}

	// -----------------------------------------------------------------------
	// Taxonomies
	// -----------------------------------------------------------------------

	public function taxonomies() {
		return array(
			array( 'wpcm_comp', 'wpcm_club' ),
			array( 'wpcm_jobs', 'wpcm_staff' ),
			array( 'wpcm_position', 'wpcm_player' ),
			array( 'wpcm_season', 'wpcm_club' ),
			array( 'wpcm_venue', 'wpcm_club' ),
		);
	}

	/** @dataProvider taxonomies */
	public function test_taxonomy_args( $taxonomy, $cap_type ) {
		$object = get_taxonomy( $taxonomy );
		$this->assertTrue( $object->hierarchical );
		$this->assertTrue( $object->show_in_rest );
		$this->assertFalse( $object->publicly_queryable );
		$this->assertFalse( $object->show_in_nav_menus );
		$this->assertSame( 'manage_' . $cap_type . '_terms', $object->cap->manage_terms );
		$this->assertSame( 'assign_' . $cap_type . '_terms', $object->cap->assign_terms );
	}

	public function test_taxonomy_object_links() {
		$this->assertContains( 'wpcm_staff', get_taxonomy( 'wpcm_jobs' )->object_type );
		$this->assertContains( 'wpcm_player', get_taxonomy( 'wpcm_position' )->object_type );
		$this->assertEqualsCanonicalizing( array( 'wpcm_player', 'wpcm_staff', 'wpcm_match', 'wpcm_table', 'wpcm_roster' ), get_taxonomy( 'wpcm_season' )->object_type );
		$this->assertContains( 'wpcm_club', get_taxonomy( 'wpcm_venue' )->object_type );
		$this->assertContains( 'wpcm_table', get_taxonomy( 'wpcm_comp' )->object_type );
	}

	public function test_register_taxonomies_is_idempotent() {
		$before = get_taxonomy( 'wpcm_comp' );
		WPCM_Post_Types::register_taxonomies();
		$this->assertSame( $before, get_taxonomy( 'wpcm_comp' ) );
	}

	// -----------------------------------------------------------------------
	// Future matches
	// -----------------------------------------------------------------------

	public function test_future_match_is_viewable() {
		$match = self::factory()->post->create(
			array(
				'post_type'   => 'wpcm_match',
				'post_status' => 'future',
				'post_date'   => gmdate( 'Y-m-d H:i:s', time() + WEEK_IN_SECONDS ),
				'post_title'  => 'Next Week',
			)
		);

		$this->go_to( add_query_arg( 'wpcm_match', get_post_field( 'post_name', $match ), home_url( '/' ) ) );

		$this->assertTrue( is_singular( 'wpcm_match' ) );
		$this->assertFalse( is_404() );
		$this->assertSame( $match, get_queried_object_id() );
	}

	public function test_future_status_is_not_added_to_other_queries() {
		$query = new WP_Query();
		$query->set( 'post_type', 'post' );
		$GLOBALS['wp_the_query'] = $query;
		$query->is_singular      = true;

		WPCM_Post_Types::show_future_matches( $query );

		$this->assertSame( '', $query->get( 'post_status' ) );
	}

	public function test_future_status_is_appended_to_existing_status() {
		$query = new WP_Query();
		$query->set( 'post_type', 'wpcm_match' );
		$query->set( 'post_status', 'draft' );
		$GLOBALS['wp_the_query'] = $query;
		$query->is_singular      = true;

		WPCM_Post_Types::show_future_matches( $query );

		$this->assertSame( array( 'draft', 'future' ), $query->get( 'post_status' ) );
	}

	// -----------------------------------------------------------------------
	// Conditional functions
	// -----------------------------------------------------------------------

	public function conditional_cases() {
		return array(
			array( 'wpcm_club', 'is_club' ),
			array( 'wpcm_player', 'is_player' ),
			array( 'wpcm_staff', 'is_staff' ),
			array( 'wpcm_match', 'is_match' ),
			array( 'wpcm_sponsor', 'is_sponsor' ),
		);
	}

	/** @dataProvider conditional_cases */
	public function test_conditionals_on_single( $post_type, $function ) {
		$id = self::factory()->post->create( array( 'post_type' => $post_type ) );
		$this->go_to(
			add_query_arg(
				array(
					'post_type' => $post_type,
					'p'         => $id,
				),
				home_url( '/' )
			)
		);

		$this->assertTrue( call_user_func( $function ) );
		$this->assertTrue( is_wpclubmanager() );
		foreach ( wp_list_pluck( $this->conditional_cases(), 1 ) as $other ) {
			if ( $other !== $function ) {
				$this->assertFalse( call_user_func( $other ), "{$other}() on a {$post_type}" );
			}
		}
	}

	public function test_is_wpclubmanager_false_on_blog_and_filterable() {
		$this->go_to( home_url( '/' ) );
		$this->assertFalse( is_wpclubmanager() );

		add_filter( 'is_wpclubmanager', '__return_true' );
		$this->assertTrue( is_wpclubmanager() );
	}

	public function test_is_ajax() {
		$this->assertFalse( is_ajax() );

		$_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
		$this->assertTrue( is_ajax() );
		unset( $_SERVER['HTTP_X_REQUESTED_WITH'] );

		add_filter( 'wp_doing_ajax', '__return_true' );
		$this->assertTrue( is_ajax(), 'is_ajax() should agree with wp_doing_ajax()' );
	}

	public function test_is_plugins_page() {
		global $pagenow;
		$saved   = $pagenow;
		$pagenow = 'plugins.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$this->assertTrue( is_plugins_page() );
		$pagenow = 'index.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$this->assertFalse( is_plugins_page() );
		$pagenow = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	public function test_is_team_sport() {
		update_option( 'wpcm_sport', 'soccer' );
		$this->assertTrue( wpcm_is_team_sport() );

		update_option( 'wpcm_sport', 'unknown-sport' );
		$this->assertTrue( wpcm_is_team_sport(), 'Unknown sports default to team sports' );

		$individual = array_keys(
			array_filter(
				wpcm_get_sport_presets(),
				function ( $preset ) {
					return isset( $preset['has_teams'] ) && ! $preset['has_teams'];
				}
			)
		);
		if ( $individual ) {
			update_option( 'wpcm_sport', $individual[0] );
			$this->assertFalse( wpcm_is_team_sport() );
		}
	}
}

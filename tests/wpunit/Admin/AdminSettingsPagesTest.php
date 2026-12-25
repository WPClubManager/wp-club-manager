<?php
/**
 * Every settings tab: renders, and saving the defaults reads back the same values.
 */

require_once __DIR__ . '/AdminTestHelpers.php';

class AdminSettingsPagesTest extends WPCMTestCase {

	use AdminTestHelpersTrait;

	public function _setUp() {
		parent::_setUp();
		$this->admin_set_up();
		$this->load_admin_functions();
		$this->login_as( 'administrator' );
	}

	public function _tearDown() {
		$this->admin_tear_down();
		parent::_tearDown();
	}

	/**
	 * @return WPCM_Settings_Page[] keyed by tab id.
	 */
	private function pages() {
		$pages = array();
		foreach ( WPCM_Admin_Settings::get_settings_pages() as $page ) {
			$tabs = $page->add_settings_page( array() );
			$pages[ key( $tabs ) ] = $page;
		}

		return $pages;
	}

	public function data_tabs() {
		return array(
			array( 'general' ),
			array( 'clubs' ),
			array( 'players' ),
			array( 'staff' ),
			array( 'matches' ),
			array( 'standings' ),
		);
	}

	public function test_expected_tabs_exist() {
		$this->assertSame( array( 'general', 'clubs', 'players', 'staff', 'matches', 'standings', 'tools' ), array_keys( $this->pages() ) );
	}

	/**
	 * @dataProvider data_tabs
	 */
	public function test_tab_renders_every_field( $tab ) {
		$page = $this->pages()[ $tab ];

		ob_start();
		$page->output();
		$html = ob_get_clean();

		foreach ( $page->get_settings() as $field ) {
			if ( empty( $field['id'] ) || in_array( $field['type'], array( 'title', 'sectionend', 'image_width', 'cache_button' ), true ) ) {
				continue;
			}
			$this->assertStringContainsString( 'name="' . $field['id'], $html, "Field {$field['id']} on the {$tab} tab is rendered." );
		}
	}

	/**
	 * @dataProvider data_tabs
	 */
	public function test_setting_ids_are_unique_on_tab( $tab ) {
		$ids = array();
		foreach ( $this->pages()[ $tab ]->get_settings() as $field ) {
			if ( ! empty( $field['id'] ) && ! in_array( $field['type'], array( 'title', 'sectionend' ), true ) ) {
				$ids[] = $field['id'];
			}
		}

		$this->assertSame( array_unique( $ids ), $ids );
	}

	/**
	 * @dataProvider data_tabs
	 */
	public function test_saving_defaults_reads_back_defaults( $tab ) {
		$page     = $this->pages()[ $tab ];
		$post     = array( '_wpnonce' => wp_create_nonce( 'wpclubmanager-settings' ) );
		$expected = array();

		foreach ( $page->get_settings() as $field ) {
			if ( empty( $field['id'] ) || ! array_key_exists( 'default', $field ) || false !== strpos( $field['id'], '[' ) ) {
				continue;
			}
			$default = $field['default'];

			switch ( $field['type'] ) {
				case 'checkbox':
					if ( 'yes' === $default ) {
						$post[ $field['id'] ] = '1';
					}
					$expected[ $field['id'] ] = 'yes' === $default ? 'yes' : 'no';
					break;
				case 'multiselect':
					$post[ $field['id'] ]     = (array) $default;
					$expected[ $field['id'] ] = array_values( array_map( 'strval', (array) $default ) );
					break;
				case 'image_width':
					$post[ $field['id'] ] = $default;
					if ( empty( $default['crop'] ) ) {
						unset( $post[ $field['id'] ]['crop'] );
					}
					$expected[ $field['id'] ] = $default;
					break;
				case 'text':
				case 'number':
				case 'select':
				case 'radio':
				case 'textarea':
				case 'color':
				case 'osm_radio':
				case 'gmap_radio':
				case 'osm_text':
				case 'gmap_text':
				case 'map_zoom':
				case 'standings_columns':
					$post[ $field['id'] ]     = (string) $default;
					$expected[ $field['id'] ] = (string) $default;
					break;
			}
		}

		$this->set_post( $post );
		$page->save();

		$this->assertNotEmpty( $expected );
		foreach ( $expected as $id => $value ) {
			$saved = get_option( $id );
			if ( is_array( $value ) ) {
				$this->assertEquals( $value, $saved, "{$tab}: {$id}" );
			} else {
				$this->assertSame( $value, (string) $saved, "{$tab}: {$id}" );
			}
		}
	}

	public function test_general_tab_changes_sport_only_to_known_sport() {
		$general = $this->pages()['general'];
		update_option( 'wpcm_sport', 'soccer' );
		$this->set_post(
			array(
				'_wpnonce'   => wp_create_nonce( 'wpclubmanager-settings' ),
				'wpcm_sport' => 'not-a-sport',
			)
		);

		$general->save();

		$this->assertSame( 'soccer', get_option( 'wpcm_sport' ), 'An unknown sport is not stored.' );
	}

	public function test_general_tab_sport_change_switches_on_match_stats() {
		$general = $this->pages()['general'];
		update_option( 'wpcm_sport', 'soccer' );
		delete_option( 'wpcm_match_show_stats_t' );
		update_option( 'wpcm_match_show_stats_yellowcards', 'no' );
		$this->set_post(
			array(
				'_wpnonce'   => wp_create_nonce( 'wpclubmanager-settings' ),
				'wpcm_sport' => 'rugby',
			)
		);

		$general->save();

		$this->assertSame( 'rugby', get_option( 'wpcm_sport' ) );
		$this->assertSame( 'yes', get_option( 'wpcm_match_show_stats_t' ) );
		$this->assertSame( 'no', get_option( 'wpcm_match_show_stats_yellowcards' ), 'A column switched off stays off.' );
	}

	public function test_settings_page_output_wraps_tabs() {
		global $current_tab;
		$this->set_get( array( 'tab' => 'players' ) );
		// The page objects are cached statically, but their tab filters are reset between tests.
		foreach ( $this->pages() as $page ) {
			add_filter( 'wpclubmanager_settings_tabs_array', array( $page, 'add_settings_page' ) );
		}

		ob_start();
		WPCM_Admin_Settings::output();
		$html = ob_get_clean();

		$this->assertSame( 'players', $current_tab );
		$this->assertStringContainsString( 'nav-tab-active', $html );
		$this->assertStringContainsString( 'name="_wpnonce"', $html );
	}
}

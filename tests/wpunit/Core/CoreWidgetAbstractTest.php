<?php
/**
 * Tests for the WPCM_Widget abstract: settings sanitisation, admin form
 * rendering and the per-instance output cache.
 */

class CoreWidgetAbstractTest extends WPCMTestCase {

	/**
	 * Build a concrete widget with the given settings.
	 *
	 * @param array  $settings  Widget settings.
	 * @param string $widget_id Widget id base.
	 * @return WPCM_Widget
	 */
	private function make_widget( $settings = array(), $widget_id = 'wpcm_core_test_widget' ) {
		$widget = new class( $settings, $widget_id ) extends WPCM_Widget {
			public $renders = 0;

			public function __construct( $settings, $widget_id ) {
				$this->widget_cssclass    = 'wpcm-core-test';
				$this->widget_description = 'Core test widget';
				$this->widget_id          = $widget_id;
				$this->widget_name        = 'Core Test';
				$this->settings           = $settings;
				parent::__construct();
			}

			public function widget( $args, $instance ) {
				if ( $this->get_cached_widget( $args ) ) {
					return;
				}
				++$this->renders;
				ob_start();
				$this->widget_start( $args, $instance );
				echo '<p>' . esc_html( isset( $instance['body'] ) ? $instance['body'] : '' ) . '</p>';
				$this->widget_end( $args );
				echo $this->cache_widget( $args, ob_get_clean() ); // phpcs:ignore
			}
		};
		return $widget;
	}

	/**
	 * Widget wrapper args.
	 *
	 * @param string|null $widget_id Instance id, null to omit.
	 * @return array
	 */
	private function args( $widget_id = 'wpcm_core_test_widget-1' ) {
		$args = array(
			'before_widget' => '<div class="w">',
			'after_widget'  => '</div>',
			'before_title'  => '<h2>',
			'after_title'   => '</h2>',
		);
		if ( null !== $widget_id ) {
			$args['widget_id'] = $widget_id;
		}
		return $args;
	}

	/**
	 * Render a widget and return the output.
	 *
	 * @param WPCM_Widget $widget   Widget.
	 * @param array       $args     Args.
	 * @param array       $instance Instance.
	 * @return string
	 */
	private function render( $widget, $args, $instance ) {
		ob_start();
		$widget->widget( $args, $instance );
		return ob_get_clean();
	}

	public function _tearDown() {
		wp_cache_delete( 'wpcm_core_test_widget', 'widget' );
		wp_cache_delete( 'wpcm_core_other_widget', 'widget' );
		parent::_tearDown();
	}

	// ------------------------------------------------------------------
	// update()
	// ------------------------------------------------------------------

	public function test_update_without_settings_returns_old_instance() {
		$widget = $this->make_widget( array() );
		$this->assertSame( array( 'a' => 1 ), $widget->update( array( 'a' => 2 ), array( 'a' => 1 ) ) );
	}

	public function test_update_number_is_absint_and_clamped() {
		$widget = $this->make_widget(
			array(
				'limit' => array(
					'type' => 'number',
					'min'  => 1,
					'max'  => 10,
					'std'  => 3,
				),
				'free'  => array(
					'type' => 'number',
					'min'  => '',
					'max'  => '',
					'std'  => 0,
				),
			)
		);

		$this->assertSame( 1, $widget->update( array( 'limit' => '0', 'free' => '0' ), array() )['limit'] );
		$this->assertSame( 10, $widget->update( array( 'limit' => '50', 'free' => '0' ), array() )['limit'] );
		$this->assertSame( 4, $widget->update( array( 'limit' => '4abc', 'free' => '0' ), array() )['limit'] );
		$this->assertSame( 999, $widget->update( array( 'limit' => '4', 'free' => '999' ), array() )['free'] );
	}

	public function test_update_sanitises_text_textarea_checkbox_and_lists() {
		$widget = $this->make_widget(
			array(
				'title'   => array( 'type' => 'text', 'std' => '' ),
				'body'    => array( 'type' => 'textarea', 'std' => '' ),
				'flag'    => array( 'type' => 'checkbox', 'std' => 0 ),
				'stats'   => array( 'type' => 'player_stats', 'std' => '' ),
				'columns' => array( 'type' => 'standings_columns', 'std' => '' ),
				'nokey'   => array( 'label' => 'No type' ),
			)
		);

		$out = $widget->update(
			array(
				'title'   => '<b>Hi</b><script>x</script>',
				'body'    => '  <strong>ok</strong><script>bad()</script>  ',
				'flag'    => '1',
				'stats'   => array( 'goals', 'assists<b>' ),
				'columns' => 'p,w,<i>d</i>',
			),
			array( 'nokey' => 'kept' )
		);

		$this->assertSame( 'Hi', $out['title'] );
		$this->assertStringContainsString( '<strong>ok</strong>', $out['body'] );
		$this->assertStringNotContainsString( '<script>', $out['body'] );
		$this->assertSame( '1', $out['flag'] );
		$this->assertSame( 'goals,assists', $out['stats'] );
		$this->assertSame( 'p,w,d', $out['columns'] );
		$this->assertSame( 'kept', $out['nokey'], 'Settings without a type are left untouched.' );
	}

	public function test_update_missing_field_saves_empty_string() {
		$widget = $this->make_widget( array( 'flag' => array( 'type' => 'checkbox', 'std' => 1 ) ) );
		$this->assertSame( '', $widget->update( array(), array( 'flag' => '1' ) )['flag'] );
	}

	public function test_update_applies_sanitize_filter() {
		$widget = $this->make_widget( array( 'title' => array( 'type' => 'text', 'std' => '' ) ) );
		$filter = function ( $value, $new, $key ) {
			return 'title' === $key ? strtoupper( $value ) : $value;
		};
		add_filter( 'wpclubmanager_widget_settings_sanitize_option', $filter, 10, 3 );
		$out = $widget->update( array( 'title' => 'abc' ), array() );
		remove_filter( 'wpclubmanager_widget_settings_sanitize_option', $filter, 10 );
		$this->assertSame( 'ABC', $out['title'] );
	}

	// ------------------------------------------------------------------
	// form()
	// ------------------------------------------------------------------

	public function test_form_renders_each_field_type() {
		$page = self::factory()->post->create(
			array(
				'post_type'  => 'page',
				'post_title' => 'Results Page',
			)
		);
		$widget = $this->make_widget(
			array(
				'title'   => array(
					'type'  => 'text',
					'std'   => 'Default "title"',
					'label' => 'Title',
				),
				'limit'   => array(
					'type'  => 'number',
					'step'  => 1,
					'min'   => 1,
					'max'   => '',
					'std'   => 3,
					'label' => 'Limit',
				),
				'order'   => array(
					'type'    => 'select',
					'std'     => 'DESC',
					'label'   => 'Order',
					'options' => array(
						'ASC'  => 'Asc',
						'DESC' => 'Desc',
					),
				),
				'flag'    => array(
					'type'  => 'checkbox',
					'std'   => '1',
					'label' => 'Flag',
				),
				'page'    => array(
					'type'  => 'pages_select',
					'std'   => $page,
					'label' => 'Page',
				),
				'focus'   => array(
					'type'  => 'focus_select',
					'std'   => 'top',
					'label' => 'Focus',
				),
				'heading' => array(
					'type'  => 'section_heading',
					'std'   => '',
					'label' => 'Display <Options>',
				),
			)
		);

		ob_start();
		$widget->form( array() );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'value="Default &quot;title&quot;"', $html );
		$this->assertStringContainsString( 'type="number"', $html );
		$this->assertStringContainsString( 'value="3"', $html );
		$this->assertMatchesRegularExpression( '/value="DESC"\s+selected/', $html );
		$this->assertStringContainsString( "checked='checked'", $html );
		$this->assertStringContainsString( 'Results Page', $html );
		$this->assertMatchesRegularExpression( '/value="top"\s+selected/', $html );
		$this->assertStringContainsString( '<h4>Display &lt;Options&gt;</h4>', $html );
	}

	public function test_form_custom_field_type_fires_action() {
		$widget = $this->make_widget(
			array(
				'custom' => array(
					'type' => 'core_custom',
					'std'  => 'x',
				),
			)
		);
		$seen   = array();
		$cb     = function ( $key, $value ) use ( &$seen ) {
			$seen = array( $key, $value );
		};
		add_action( 'wpclubmanager_widget_field_core_custom', $cb, 10, 2 );
		ob_start();
		$widget->form( array( 'custom' => 'y' ) );
		ob_end_clean();
		remove_action( 'wpclubmanager_widget_field_core_custom', $cb, 10 );
		$this->assertSame( array( 'custom', 'y' ), $seen );
	}

	public function test_form_number_without_step_min_max_has_no_warnings() {
		$widget = $this->make_widget(
			array(
				'limit' => array(
					'type'  => 'number',
					'std'   => 5,
					'label' => 'Limit',
				),
			)
		);
		ob_start();
		$widget->form( array() );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'value="5"', $html );
	}

	public function test_form_without_settings_outputs_nothing() {
		$widget = $this->make_widget( array() );
		ob_start();
		$widget->form( array() );
		$this->assertSame( '', ob_get_clean() );
	}

	// ------------------------------------------------------------------
	// widget_start() / widget_end()
	// ------------------------------------------------------------------

	public function test_widget_start_escapes_title_and_skips_empty() {
		$widget = $this->make_widget();
		ob_start();
		$widget->widget_start( $this->args(), array( 'title' => '<em>Fixtures</em>' ) );
		$widget->widget_end( $this->args() );
		$html = ob_get_clean();
		$this->assertSame( '<div class="w"><h2>&lt;em&gt;Fixtures&lt;/em&gt;</h2></div>', $html );

		ob_start();
		$widget->widget_start( $this->args(), array() );
		$this->assertSame( '<div class="w">', ob_get_clean() );
	}

	// ------------------------------------------------------------------
	// Cache
	// ------------------------------------------------------------------

	public function test_cache_serves_second_render_from_cache() {
		$widget = $this->make_widget();
		$first  = $this->render( $widget, $this->args(), array( 'body' => 'one' ) );
		$second = $this->render( $widget, $this->args(), array( 'body' => 'changed' ) );
		$this->assertSame( $first, $second );
		$this->assertSame( 1, $widget->renders );
	}

	/**
	 * Two instances of the same widget on a page must each keep their own
	 * cache entry. Previously each write replaced the whole cache array, so
	 * two instances evicted each other on every page load.
	 */
	public function test_cache_keeps_entries_for_multiple_instances() {
		$widget = $this->make_widget();
		$this->render( $widget, $this->args( 'wpcm_core_test_widget-1' ), array( 'body' => 'one' ) );
		$this->render( $widget, $this->args( 'wpcm_core_test_widget-2' ), array( 'body' => 'two' ) );
		$this->assertSame( 2, $widget->renders );

		$one = $this->render( $widget, $this->args( 'wpcm_core_test_widget-1' ), array( 'body' => 'one' ) );
		$two = $this->render( $widget, $this->args( 'wpcm_core_test_widget-2' ), array( 'body' => 'two' ) );

		$this->assertSame( 2, $widget->renders, 'Both instances should be served from cache.' );
		$this->assertStringContainsString( 'one', $one );
		$this->assertStringContainsString( 'two', $two );
	}

	/**
	 * the_widget() and block-based legacy widget previews call widget()
	 * without a widget_id. Every such call previously shared one cache slot
	 * (with an undefined index warning), so a second the_widget() call with
	 * different settings printed the first call's output.
	 */
	public function test_widget_without_widget_id_is_not_cached() {
		$widget = $this->make_widget();
		$first  = $this->render( $widget, $this->args( null ), array( 'body' => 'alpha' ) );
		$second = $this->render( $widget, $this->args( null ), array( 'body' => 'beta' ) );
		$this->assertStringContainsString( 'alpha', $first );
		$this->assertStringContainsString( 'beta', $second );
		$this->assertSame( 2, $widget->renders );
	}

	public function test_cache_uses_filterable_expiration() {
		$seen = null;
		$cb   = function ( $expire, $widget_id ) use ( &$seen ) {
			$seen = array( $expire, $widget_id );
			return $expire;
		};
		add_filter( 'wpclubmanager_widget_cache_expiration', $cb, 10, 2 );
		$this->render( $this->make_widget(), $this->args(), array( 'body' => 'x' ) );
		remove_filter( 'wpclubmanager_widget_cache_expiration', $cb, 10 );

		$this->assertSame( array( HOUR_IN_SECONDS, 'wpcm_core_test_widget' ), $seen );
	}

	public function test_flush_on_save_post_clears_cache() {
		$widget = $this->make_widget();
		$this->render( $widget, $this->args(), array( 'body' => 'one' ) );
		self::factory()->post->create();
		$this->render( $widget, $this->args(), array( 'body' => 'two' ) );
		$this->assertSame( 2, $widget->renders );
	}

	public function test_update_flushes_cache() {
		$widget = $this->make_widget( array( 'body' => array( 'type' => 'text', 'std' => '' ) ) );
		$this->render( $widget, $this->args(), array( 'body' => 'one' ) );
		$widget->update( array( 'body' => 'two' ), array() );
		$html = $this->render( $widget, $this->args(), array( 'body' => 'two' ) );
		$this->assertStringContainsString( 'two', $html );
	}

	public function test_cached_widget_id_filter_changes_cache_key() {
		$widget = $this->make_widget();
		$cb     = function () {
			return 'wpcm_core_other_widget';
		};
		add_filter( 'wpclubmanager_cached_widget_id', $cb );
		$this->render( $widget, $this->args(), array( 'body' => 'one' ) );
		$stored = wp_cache_get( 'wpcm_core_other_widget', 'widget' );
		remove_filter( 'wpclubmanager_cached_widget_id', $cb );
		$this->assertIsArray( $stored );
		$this->assertArrayHasKey( 'wpcm_core_test_widget-1', $stored );
	}

	public function test_real_widgets_extend_abstract() {
		foreach ( array( 'WPCM_Fixtures_Widget', 'WPCM_Results_Widget', 'WPCM_Players_Widget', 'WPCM_Standings_Widget', 'WPCM_Sponsors_Widget', 'WPCM_Birthdays_Widget' ) as $class ) {
			$this->assertTrue( class_exists( $class ), $class );
			$this->assertInstanceOf( 'WPCM_Widget', new $class() );
		}
	}
}

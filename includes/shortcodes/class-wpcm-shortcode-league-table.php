<?php
/**
 * League Table Shortcode
 *
 * @author      Clubpress
 * @category    Shortcodes
 * @package     WPClubManager/Shortcodes
 * @version     2.1.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * WPCM_Shortcode_League_Table
 */
class WPCM_Shortcode_League_Table {

	/**
	 * Output the standings shortcode.
	 *
	 * @param array $atts
	 */
	public static function output( $atts ) {

		extract( shortcode_atts( array(), $atts ) ); // phpcs:ignore

		$id        = ( isset( $atts['id'] ) ? $atts['id'] : null );
		$title     = ( isset( $atts['title'] ) ? $atts['title'] : '' );
		$limit     = ( isset( $atts['limit'] ) ? $atts['limit'] : '' );
		$focus     = ( isset( $atts['focus'] ) ? $atts['focus'] : '' );
		$abbr      = ( isset( $atts['abbr'] ) ? $atts['abbr'] : 0 );
		$thumb     = ( isset( $atts['thumb'] ) ? $atts['thumb'] : 1 );
		$link_club = ( isset( $atts['link_club'] ) ? $atts['link_club'] : 1 );
		$type = ( isset( $atts['type'] ) ? $atts['type'] : '' );
		// show_notes takes precedence; fall back to legacy notes attribute from widget/block.
		if ( isset( $atts['show_notes'] ) ) {
			$show_notes = $atts['show_notes'];
		} elseif ( isset( $atts['notes'] ) ) {
			$show_notes = ( '' !== (string) $atts['notes'] && '0' !== (string) $atts['notes'] ) ? 1 : 0;
		} else {
			$show_notes = 1;
		}
		$columns = ( isset( $atts['columns'] ) ? $atts['columns'] : get_option( 'wpcm_standings_columns_display' ) );
		$linktext  = ( isset( $atts['linktext'] ) ? $atts['linktext'] : '' );
		$linkpage  = ( isset( $atts['linkpage'] ) ? $atts['linkpage'] : '' );

		if ( '' === $linkpage ) {
			$linkpage = null;
		}
		if ( '' === $columns ) {
			$columns = get_option( 'wpcm_standings_columns_display' );
		}
		if ( '' === $abbr ) {
			$abbr = 0;
		}
		if ( '' === $thumb && 'widget' !== $type ) {
			$thumb = 1;
		}
		if ( '' === $link_club && 'widget' !== $type ) {
			$link_club = 1;
		}
		$disable_cache = get_option( 'wpcm_disable_cache' );
		if ( 'no' === $disable_cache && 'widget' !== $type ) {
			// Key the cache on names and values: thumb="0" and link_club="0" must not share an entry.
			$cache_atts = array();
			foreach ( (array) $atts as $att_key => $att_value ) {
				$cache_atts[] = $att_key . '=' . ( is_scalar( $att_value ) ? $att_value : wp_json_encode( $att_value ) );
			}
			$transient_name = WPCM_Cache_Helper::create_plugin_transient_name( $cache_atts, 'league_table' );
			$output         = get_transient( $transient_name );
		} else {
			$output = false;
		}

		if ( false === $output ) {
			$default_club = get_default_club();
			$team_label   = null;
			if ( is_club_mode() ) {
				$team_label = wpcm_get_team_name( $default_club, $id );
			}
			$comps          = get_the_terms( $id, 'wpcm_comp' );
			$comp           = is_array( $comps ) ? $comps[0]->term_id : null;
			$seasons        = get_the_terms( $id, 'wpcm_season' );
			$season         = is_array( $seasons ) ? $seasons[0]->term_id : null;
			$manual_stats   = (array) maybe_unserialize( get_post_meta( $id, '_wpcm_table_stats', true ) );
			$saved_clubs    = maybe_unserialize( get_post_meta( $id, '_wpcm_table_clubs', true ) );
			$selected_clubs = (array) $saved_clubs;

			$stats_labels = wpcm_get_preset_labels( 'standings', 'label' );

			// Trim hand typed lists ("p, w, pts") and drop columns the sport does not have.
			$columns = array_values( array_filter( array_map( 'trim', explode( ',', (string) $columns ) ), function ( $column ) use ( $stats_labels ) {
				return array_key_exists( $column, $stats_labels );
			} ) );
			$order   = get_option( 'wpcm_standings_order' );
			$notes   = get_post_meta( $id, '_wpcm_table_notes', true );

			$args = array(
				'post_type'      => 'wpcm_club',
				'tax_query'      => array(), // phpcs:ignore
				'numberposts'    => -1,
				'posts_per_page' => -1,
				'post__in'       => $selected_clubs,
			);

			// A table saved with no clubs stores an empty array. WP_Query ignores an
			// empty post__in and would list every club on the site, so list the
			// competition and season's clubs instead, as the admin screen does.
			if ( array() === $saved_clubs && is_array( $comps ) ) {
				unset( $args['post__in'] );
				$args['tax_query'][] = array(
					'taxonomy' => 'wpcm_comp',
					'field'    => 'term_id',
					'terms'    => $comp,
				);
				if ( $season ) {
					$args['tax_query'][] = array(
						'taxonomy' => 'wpcm_season',
						'field'    => 'term_id',
						'terms'    => $season,
					);
				}
			}

			$clubs = get_posts( $args );

			$size = count( $clubs );

			foreach ( $clubs as $club ) {

				// Every club goes through the totals so derived columns (PCT, AFL
				// percentage) are calculated even without a manual row.
				$club_manual             = array_key_exists( $club->ID, $manual_stats ) && is_array( $manual_stats[ $club->ID ] ) ? $manual_stats[ $club->ID ] : array();
				$auto_stats              = get_wpcm_club_auto_stats( $club->ID, $comp, $season );
				$club->wpcm_manual_stats = $club_manual;
				$club->wpcm_auto_stats   = $auto_stats;
				$club->wpcm_stats        = get_wpcm_table_total_stats( $club->ID, $comp, $season, $club_manual );
				if ( ! empty( $thumb ) ) {
					if ( has_post_thumbnail( $club->ID ) ) {
						$club->thumb = get_the_post_thumbnail( $club->ID, 'crest-small' );
					} else {
						$club->thumb = wpcm_crest_placeholder_img( 'crest-small' );
					}
				} else {
					$club->thumb = '';
				}
			}

			wpcm_set_h2h_context( $comp, $season );
			usort( $clubs, 'wpcm_sort_table_clubs' );
			wpcm_clear_h2h_context();

			if ( 'ASC' === $order ) {
				$clubs = array_reverse( $clubs );
			}

			foreach ( $clubs as $key => $value ) {
				$value->place = $key + 1;
			}

			if ( ! isset( $default_club ) ) {
				$default_club = $clubs[0]->ID;
			}

			// Options are strings: compare the default club as an integer so it is highlighted.
			if ( $default_club ) {
				$default_club = (int) $default_club;
			}

			$limit = (int) $limit;
			if ( $limit <= 0 ) {
				$limit = $size;
			}

			if ( $limit < $size ) {
				if ( 'top' === $focus ) {
					$start = 0;
				} elseif ( 'bottom' === $focus ) {
					$start = -$limit;
				} else {
					$middle = 0;
					foreach ( $clubs as $key => $value ) {
						if ( $value->ID === $default_club ) {
							$middle = $key;
						}
					}
					$before = floor( ( $limit - 1 ) / 2 );
					$start  = $middle - $before;
					$actual = $size - $start;
					if ( $actual < $limit ) {
						$start -= ( $limit - $actual );
					}
					if ( $start < 0 ) {
						$start = 0;
					}
				}
			} else {
				$start = 0;
				$limit = $size;
			}

			$clubs = array_slice( $clubs, $start, $limit );

			ob_start();
			wpclubmanager_get_template( 'shortcodes/league-table.php', array(
				'id'           => $id,
				'type'         => $type,
				'title'        => $title,
				'abbr'         => $abbr,
				'clubs'        => $clubs,
				'columns'      => $columns,
				'link_club'    => $link_club,
				'stats_labels' => $stats_labels,
				'team_label'   => $team_label,
				'default_club' => $default_club,
				'notes'        => $notes,
				'show_notes'   => $show_notes,
				'linkpage'     => $linkpage,
				'linktext'     => $linktext,
			) );
			$output = ob_get_clean();

			wp_reset_postdata();
			if ( 'no' === $disable_cache && 'widget' !== $type ) {
				set_transient( $transient_name, $output, 4 * WEEK_IN_SECONDS );
				do_action( 'update_plugin_transient_keys', $transient_name );
			}
		}

		echo $output; // phpcs:ignore
	}
}

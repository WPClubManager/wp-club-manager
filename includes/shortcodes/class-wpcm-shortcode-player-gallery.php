<?php
/**
 * Player Gallery Shortcode
 *
 * @author      Clubpress
 * @category    Shortcodes
 * @package     WPClubManager/Shortcodes
 * @version     2.2.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * WPCM_Shortcode_Player_Gallery
 */
class WPCM_Shortcode_Player_Gallery {

	/**
	 * Get the shortcode content.
	 *
	 * @param array $atts
	 *
	 * @return string
	 */
	public static function get( $atts ) {
		return WPCM_Shortcodes::shortcode_wrapper( array( __CLASS__, 'output' ), $atts );
	}

	/**
	 * Output the standings shortcode.
	 *
	 * @param array $atts
	 */
	public static function output( $atts ) {

		extract( shortcode_atts( array(), $atts ) ); // phpcs:ignore

		$id          = ( isset( $atts['id'] ) ? $atts['id'] : null );
		$title       = ( isset( $atts['title'] ) ? $atts['title'] : __( 'Players Gallery', 'wp-club-manager' ) );
		$limit       = ( isset( $atts['limit'] ) ? $atts['limit'] : -1 );
		$position    = ( isset( $atts['position'] ) ? $atts['position'] : null );
		$orderby     = ( isset( $atts['orderby'] ) ? $atts['orderby'] : 'number' );
		$order       = ( isset( $atts['order'] ) ? $atts['order'] : 'ASC' );
		$columns     = ( isset( $atts['columns'] ) ? $atts['columns'] : '3' );
		$linktext    = ( isset( $atts['linktext'] ) ? $atts['linktext'] : __( 'View all players', 'wp-club-manager' ) );
		$linkpage    = ( isset( $atts['linkpage'] ) ? $atts['linkpage'] : null );
		$name_format = ( isset( $atts['name_format'] ) ? $atts['name_format'] : 'full' );
		$linkimage   = ( isset( $atts['linkimage'] ) ? strtolower( trim( $atts['linkimage'] ) ) : 'yes' );
		$type        = ( isset( $atts['type'] ) ? $atts['type'] : '' );

		if ( '' === $limit ) {
			$limit = -1;
		}
		if ( '' === $position ) {
			$position = null;
		}
		if ( '' === $orderby ) {
			$orderby = 'number';
		}
		if ( '' === $order ) {
			$order = 'ASC';
		}
		if ( '' === $columns ) {
			$columns = '3';
		}
		if ( '' === $name_format ) {
			$name_format = 'full';
		}
		if ( '' === $linkimage ) {
			$linkimage = 'yes';
		}
		if ( '' === $linkpage ) {
			$linkpage = null;
		}

		$disable_cache = get_option( 'wpcm_disable_cache' );
		if ( 'no' === $disable_cache && 'widget' !== $type ) {
			$transient_name = WPCM_Cache_Helper::create_plugin_transient_name( $atts, 'player_gallery' );
			$output         = get_transient( $transient_name );
		} else {
			$output = false;
		}

		if ( false === $output ) {

			if ( is_club_mode() ) {
				$selected_players = wpcm_get_roster_post_ids( $id, '_wpcm_roster_players' );
				$seasons          = get_the_terms( $id, 'wpcm_season' );
				$season           = is_array( $seasons ) ? $seasons[0]->term_id : 0;
				$teams            = get_the_terms( $id, 'wpcm_team' );
				$team             = is_array( $teams ) ? $teams[0]->term_id : 0;
			} else {
				$season = 0;
				$team   = 0;
			}

			$player_stats_labels = wpcm_get_player_stats_labels();

			$orderby = strtolower( $orderby );
			$order   = strtoupper( $order );

			$query_args = array(
				'post_type'      => 'wpcm_player',
				'tax_query'      => array(), // phpcs:ignore
				'numposts'       => $limit,
				'posts_per_page' => -1,
				'order'          => $order,
			);

			if ( is_club_mode() ) {
				$query_args['post__in'] = $selected_players;
			} elseif ( '' !== (string) $id ) {
				// League mode: filter by club. Include players without a club
				// meta so unassigned players are not silently dropped.
				$query_args['meta_query'] = array( // phpcs:ignore
					'relation' => 'OR',
					array(
						'key'   => '_wpcm_player_club',
						'value' => $id,
					),
					array(
						'key'     => '_wpcm_player_club',
						'compare' => 'NOT EXISTS',
					),
				);
			}

			if ( 'name' === $orderby ) {
				// 'name' sorts alphabetically by displayed title, not URL slug.
				$query_args['orderby'] = 'title';
			} elseif ( 'menu_order' === $orderby ) {
				$query_args['orderby'] = 'menu_order';
			}

			if ( $position ) {
				$query_args['tax_query'][] = array(
					'taxonomy' => 'wpcm_position',
					'terms'    => $position,
					'field'    => 'term_id',
				);
			}

			$players = get_posts( $query_args );

			// When ordering by squad number, sort in PHP so players without a
			// number are included and appear after the numbered players (by name).
			if ( 'number' === $orderby && $players ) {
				$squad_numbers = array();
				foreach ( $players as $player ) {
					$squad_numbers[ $player->ID ] = get_post_meta( $player->ID, 'wpcm_number', true );
				}
				usort( $players, function( $a, $b ) use ( $squad_numbers, $order ) {
					$na = $squad_numbers[ $a->ID ];
					$nb = $squad_numbers[ $b->ID ];
					$ha = '' !== $na;
					$hb = '' !== $nb;
					if ( $ha !== $hb ) {
						return $ha ? -1 : 1;
					}
					if ( $ha ) {
						$diff = (int) $na - (int) $nb;
						return 'DESC' === $order ? -$diff : $diff;
					}
					return strcmp( $a->post_title, $b->post_title );
				} );
			}

			if ( $players ) {

				$player_details = array();

				foreach ( $players as $player ) {

					$player_details[ $player->ID ] = array();

					$player_details[ $player->ID ]['id'] = $player->ID;

					$player_stats = get_wpcm_player_stats( $player->ID );

					$thumb        = wpcm_get_player_thumbnail( $player->ID, 'player_full' );
					$url          = get_permalink( $player->ID );
					$player_title = get_player_title( $player->ID, $name_format );

					if ( 'no' === $linkimage ) {
						$image_html = $thumb;
						$title_html = wp_kses_post( $player_title );
					} else {
						$image_html = '<a href="' . esc_url( $url ) . '">' . $thumb . '</a>';
						$title_html = '<a href="' . esc_url( $url ) . '">' . wp_kses_post( $player_title ) . '</a>';
					}

					$player_details[ $player->ID ]['image'] = apply_filters( 'wpclubmanager_player_gallery_image', $image_html, $url, $thumb );

					$player_details[ $player->ID ]['title'] = apply_filters( 'wpclubmanager_player_gallery_title', $title_html, $url, $player_title );

					if ( array_key_exists( $orderby, $player_stats_labels ) ) {
						$player_details[ $player->ID ][ $orderby ] = $player_stats[ $team ][ $season ]['total'][ $orderby ] ?? 0;

						// The template shows the average rating, which needs appearances.
						if ( 'rating' === $orderby ) {
							$player_details[ $player->ID ]['appearances'] = $player_stats[ $team ][ $season ]['total']['appearances'] ?? 0;
						}
					}
				}

				if ( array_key_exists( $orderby, $player_stats_labels ) ) {

					$player_details = subval_sort( $player_details, $orderby );

					if ( is_array( $player_details ) ) {

						if ( 'DESC' === $order ) {
							$player_details = array_reverse( $player_details );
						}
					}
				}

				ob_start();

				wpclubmanager_get_template( 'shortcodes/players-gallery.php', array(
					'type'           => $type,
					'title'          => $title,
					'orderby'        => $orderby,
					'player_details' => $player_details,
					'limit'          => $limit,
					'name_format'    => $name_format,
					'linkpage'       => $linkpage,
					'linktext'       => $linktext,
					'columns'        => $columns,
				) );

				$output = ob_get_clean();
				wp_reset_postdata();

				if ( 'no' === $disable_cache && 'widget' !== $type ) {
					set_transient( $transient_name, $output, 4 * WEEK_IN_SECONDS );
					do_action( 'update_plugin_transient_keys', $transient_name );
				}
			}
		}

		echo $output; // phpcs:ignore
	}
}

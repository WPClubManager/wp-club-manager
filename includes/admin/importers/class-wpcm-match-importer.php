<?php
/**
 * Club importer - import matches into WP Club Manager.
 *
 * @author      ClubPress
 * @category    Admin
 * @package     WPClubManager/Admin/Importers
 * @version     2.2.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

if ( class_exists( 'WP_Importer' ) ) {

	/**
	 *  WPCM_Match_Importer
	 */
	class WPCM_Match_Importer extends WPCM_Importer {

		/**
		 * __construct function.
		 */
		public function __construct() {
			$this->import_page  = 'wpclubmanager_match_csv';
			$this->import_label = __( 'Import Matches', 'wp-club-manager' );
			$this->columns      = array(
				'post_date'       => __( 'Date', 'wp-club-manager' ),
				'post_time'       => __( 'Time', 'wp-club-manager' ),
				'wpcm_home_club'  => __( 'Home Club', 'wp-club-manager' ),
				'wpcm_away_club'  => __( 'Away Club', 'wp-club-manager' ),
				'wpcm_result'     => __( 'Result', 'wp-club-manager' ),
				'wpcm_comp'       => __( 'Competition', 'wp-club-manager' ),
				'wpcm_season'     => __( 'Season', 'wp-club-manager' ),
				'wpcm_team'       => __( 'Team', 'wp-club-manager' ),
				'wpcm_venue'      => __( 'Venue', 'wp-club-manager' ),
				'wpcm_attendance' => __( 'Attendance', 'wp-club-manager' ),
				'wpcm_referee'    => __( 'Referee', 'wp-club-manager' ),
				'wpcm_players'    => __( 'Lineup', 'wp-club-manager' ),
			);
		}

		/**
		 * import function.
		 *
		 * @param array $array
		 * @param array $columns
		 */
		public function import( $array = array(), $columns = array( 'post_title' ) ) {
			$this->imported = 0;
			$this->skipped  = 0;

			if ( ! is_array( $array ) || ! count( $array ) ) :
				$this->footer();
				die();
			endif;

			$rows = array_chunk( $array, count( $columns ) );

			$labels                   = array();
			$wpcm_player_stats_labels = wpcm_get_preset_labels();
			foreach ( $wpcm_player_stats_labels as $key => $val ) :
				if ( get_option( 'wpcm_show_stats_' . $key ) === 'yes' ) :
					$labels[] = $key;
				endif;
			endforeach;

			foreach ( $rows as $row ) :

				$row = array_filter( $row );

				if ( empty( $row ) ) {
					continue;
				}

				$meta = array();

				foreach ( $columns as $index => $key ) :
					$meta[ $key ] = wpcm_array_value( $row, $index );
				endforeach;

				// Format date and time
				$date       = wpcm_array_value( $meta, 'post_date' );
				$time       = wpcm_array_value( $meta, 'post_time' );
				$date       = str_replace( '/', '-', trim( (string) $date ) );
				$date_array = explode( '-', $date );
				$date       = substr( str_pad( wpcm_array_value( $date_array, 0, '0000' ), 4, '0', STR_PAD_LEFT ), 0, 4 ) . '-' .
						substr( str_pad( wpcm_array_value( $date_array, 1, '00' ), 2, '0', STR_PAD_LEFT ), 0, 2 ) . '-' .
						substr( str_pad( wpcm_array_value( $date_array, 2, '00' ), 2, '0', STR_PAD_LEFT ), 0, 2 );

				$home_club = trim( (string) wpcm_array_value( $meta, 'wpcm_home_club', '' ) );
				$away_club = trim( (string) wpcm_array_value( $meta, 'wpcm_away_club', '' ) );

				// A match needs a home club and a real date.
				if ( '' === $home_club || ! wp_checkdate( (int) substr( $date, 5, 2 ), (int) substr( $date, 8, 2 ), (int) substr( $date, 0, 4 ), $date ) ) {
					++$this->skipped;
					continue;
				}

				$date .= ' ' . trim( (string) $time );

				// Get home club ID
				$home_query  = new WP_Query(
					array(
						'post_type'      => 'wpcm_club',
						'title'          => $home_club,
						'posts_per_page' => 1,
						'fields'         => 'ids',
						'no_found_rows'  => true,
					)
				);
				$home_object = $home_query->have_posts() ? get_post( $home_query->posts[0] ) : null;
				if ( $home_object ) :
					$home_id = $home_object->ID;
				else :
					// Create club if doesn't exist
					$home_id = wp_insert_post( array(
						'post_type'   => 'wpcm_club',
						'post_status' => 'publish',
						'post_title'  => $home_club,
					) );
					// Flag as import
					update_post_meta( $home_id, '_wpcm_import', 1 );
				endif;

				// Get away club ID. Individual sports have no away club, and an empty
				// title would make WP_Query match any club.
				$away_object = null;
				if ( '' !== $away_club ) {
					$away_query  = new WP_Query(
						array(
							'post_type'      => 'wpcm_club',
							'title'          => $away_club,
							'posts_per_page' => 1,
							'fields'         => 'ids',
							'no_found_rows'  => true,
						)
					);
					$away_object = $away_query->have_posts() ? get_post( $away_query->posts[0] ) : null;
				}
				if ( '' === $away_club ) :
					$away_id = 0;
				elseif ( $away_object ) :
					$away_id = $away_object->ID;
				else :
					// Create club if doesn't exist
					$away_id = wp_insert_post( array(
						'post_type'   => 'wpcm_club',
						'post_status' => 'publish',
						'post_title'  => $away_club,
					) );
					// Flag as import
					update_post_meta( $away_id, '_wpcm_import', 1 );
				endif;

				// Insert match data
				$separator   = get_option( 'wpcm_match_clubs_separator' );
				$match_title = $away_id ? $home_club . ' ' . $separator . ' ' . $away_club : $home_club;

				$args = array(
					'post_type'   => 'wpcm_match',
					'post_status' => 'publish',
					'post_date'   => $date,
					'post_title'  => $match_title,
					'post_name'   => 'importing',
				);
				$id   = wp_insert_post( $args );

				if ( ! $id ) {
					++$this->skipped;
					continue;
				}

				$post_name = sanitize_title( $away_id ? $id . '-' . $home_club . '-' . $separator . '-' . $away_club : $id . '-' . $home_club );

				wp_update_post( array(
					'ID'         => $id,
					'post_name'  => $post_name,
					'post_title' => $match_title,
				) );

				// Flag as import
				update_post_meta( $id, '_wpcm_import', 1 );

				// Update home club
				update_post_meta( $id, 'wpcm_home_club', $home_id );

				// Update away club
				if ( $away_id ) {
					update_post_meta( $id, 'wpcm_away_club', $away_id );
				}

				// Update result
				$result = wpcm_array_value( $meta, 'wpcm_result' );
				if ( $result ) :
					$scores     = explode( '-', $result );
					$home_goals = trim( wpcm_array_value( $scores, 0, '' ) );
					$away_goals = trim( wpcm_array_value( $scores, 1, '' ) );
					$goals      = array(
						'total' => array(
							'home' => $home_goals,
							'away' => $away_goals,
						),
					);

					if ( is_numeric( $home_goals ) && is_numeric( $away_goals ) ) :
						update_post_meta( $id, 'wpcm_home_goals', $home_goals );
						update_post_meta( $id, 'wpcm_away_goals', $away_goals );
						update_post_meta( $id, 'wpcm_goals', maybe_serialize( $goals ) );
						if ( 'cricket' === get_option( 'wpcm_sport' ) ) :
							// Cricket results and league tables are worked out from the runs.
							update_post_meta( $id, '_wpcm_match_runs', maybe_serialize( $goals['total'] ) );
						endif;
						update_post_meta( $id, 'wpcm_played', 1 );
					endif;

				endif;

				// Update competitions
				$comp = wpcm_array_value( $meta, 'wpcm_comp' );
				wp_set_object_terms( $id, $comp, 'wpcm_comp', false );

				// Update seasons
				$season = wpcm_array_value( $meta, 'wpcm_season' );
				wp_set_object_terms( $id, $season, 'wpcm_season', false );

				// Update teams
				$team = wpcm_array_value( $meta, 'wpcm_team' );
				wp_set_object_terms( $id, $team, 'wpcm_team', false );

				// Update venues
				$venue = wpcm_array_value( $meta, 'wpcm_venue' );
				wp_set_object_terms( $id, $venue, 'wpcm_venue', false );

				// Update Attendance
				$attendance = wpcm_array_value( $meta, 'wpcm_attendance' );
				update_post_meta( $id, 'wpcm_attendance', $attendance );

				// Update Referee
				$referee = wpcm_array_value( $meta, 'wpcm_referee' );
				update_post_meta( $id, 'wpcm_referee', $referee );

				$players = wpcm_array_value( $meta, 'wpcm_players' );

				if ( $players ) :
					$lineup = explode( '|', $players );
					$players_array = array();
					$players       = array();
					foreach ( $lineup as $player ) {
						// "Name-1 0 2": the stats follow the last hyphen, names may contain hyphens.
						if ( preg_match( '/^(.*?)\s*-\s*([\d.\s]*)$/', trim( $player ), $parts ) ) {
							$player_name  = trim( $parts[1] );
							$player_stats = trim( $parts[2] );
						} else {
							$player_name  = trim( $player );
							$player_stats = '';
						}

						if ( '' === $player_name ) {
							continue;
						}

						$player_query = new WP_Query(
							array(
								'post_type'      => 'wpcm_player',
								'title'          => $player_name,
								'posts_per_page' => 1,
								'fields'         => 'ids',
								'no_found_rows'  => true,
							)
						);
						$player_title = $player_query->have_posts() ? get_post( $player_query->posts[0] ) : null;
						if ( $player_title ) :
							$player_id = $player_title->ID;
						else :
							$player_id = wp_insert_post(
								array(
									'post_type'   => 'wpcm_player',
									'post_status' => 'publish',
									'post_title'  => $player_name,
								)
							);
							update_post_meta( $player_id, '_wpcm_import', 1 );
							$parts     = explode( ' ', $player_name );
							$lastname  = array_pop( $parts );
							$firstname = implode( ' ', $parts );
							update_post_meta( $player_id, '_wpcm_firstname', $firstname );
							update_post_meta( $player_id, '_wpcm_lastname', $lastname );
						endif;
						// Add the season and team, keeping the player's existing ones.
						wp_set_object_terms( $player_id, $season, 'wpcm_season', true );
						if ( is_club_mode() ) :
							wp_set_object_terms( $player_id, $team, 'wpcm_team', true );
						endif;

						// Stats are in the order of the enabled stats; extra or missing values are ignored.
						$stats         = '' === $player_stats ? array() : preg_split( '/\s+/', $player_stats );
						$count         = min( count( $labels ), count( $stats ) );
						$stats_combine = $count ? array_combine( array_slice( $labels, 0, $count ), array_slice( $stats, 0, $count ) ) : array();

						$cards = wpcm_stats_cards();
						foreach ( $cards as $card ) {
							if ( array_key_exists( $card, $stats_combine ) && '0' === $stats_combine[ $card ] ) {
								unset( $stats_combine[ $card ] );
							}
						}

						$selected                    = array( 'checked' => '1' );
						$stats_array                 = array_merge( $selected, $stats_combine );
						$players_array[ $player_id ] = $stats_array;
					}
					$players = array(
						'lineup' => $players_array,
					);
					update_post_meta( $id, 'wpcm_players', maybe_serialize( $players ) );
				endif;

				++$this->imported;

			endforeach;

			// Show import result
			echo '<div class="updated settings-error below-h2"><p>';
			/* translators: 1: imported total 2: skipped total */
			echo wp_kses_post( sprintf( __( 'Import complete - imported <strong>%1$s</strong> matches and skipped <strong>%2$s</strong>.', 'wp-club-manager' ), $this->imported, $this->skipped ) );
			echo '</p></div>';

			$this->import_end();
		}

		/**
		 * Performs post-import cleanup of files and the cache
		 */
		public function import_end() {
			echo '<p>' . esc_html__( 'All done!', 'wp-club-manager' ) . ' <a href="' . esc_url( admin_url( 'edit.php?post_type=wpcm_match' ) ) . '">' . esc_html__( 'View Matches', 'wp-club-manager' ) . '</a></p>';

			do_action( 'import_end' );
		}

		/**
		 * header function.
		 */
		public function header() {
			echo '<h2>' . esc_html__( 'Import Matches', 'wp-club-manager' ) . '</h2>';
		}

		/**
		 * greet function.
		 */
		public function greet() {
			echo '<div class="narrow">';
			echo '<p>' . esc_html__( 'Choose a .csv file to upload, then click "Upload file and import".', 'wp-club-manager' ) . '</p>';
			/* translators: 1: match-sample.csv URL */
			echo '<p>' . wp_kses_post( sprintf( __( 'Matches need to be defined with columns in a specific order (12 columns). <a href="%s">Click here to download a sample</a>.', 'wp-club-manager' ), esc_url( plugin_dir_url( WPCM_PLUGIN_FILE ) . 'dummy-data/match-sample.csv' ) ) ) . '</p>';
			wp_import_upload_form( 'admin.php?import=wpclubmanager_match_csv&step=1' );
			echo '</div>';
		}
	}
}

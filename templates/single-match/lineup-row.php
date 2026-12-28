<?php
/**
 * Single Match - Lineup Row
 *
 * @author      ClubPress
 * @package     WPClubManager/Templates
 * @version     2.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

global $post; ?>

<tr>
	<?php if ( get_option( 'wpcm_lineup_show_shirt_numbers' ) === 'yes' ) { ?>
		<th class="shirt-number"><?php echo esc_html( $count ); ?></th>
	<?php } ?>

	<th class="name">
		<div>
			<?php
			if ( get_option( 'wpcm_player_profile_show_number' ) === 'yes' && get_post_meta( $key, 'wpcm_number', true ) ) {
				echo esc_html( get_post_meta( $key, 'wpcm_number', true ) );
			}
			if ( get_option( 'wpcm_results_show_image' ) === 'yes' ) {
				echo wp_kses_post( wpcm_get_player_thumbnail( $key, 'player_thumbnail', array( 'class' => 'lineup-thumb' ) ) );
			}
			?>
			<a href="<?php echo esc_url( get_permalink( $key ) ); ?>"><?php echo wp_kses_post( get_player_title( $key, get_option( 'wpcm_name_format' ) ) ); ?></a>
			<?php
			echo ( (int) get_post_meta( $post->ID, '_wpcm_match_captain', true ) === (int) $key ? ' (c) ' : '' );
			if ( isset( $value['mvp'] ) ) {
				?>
				<span class="mvp" title="<?php esc_html_e( 'Player of Match', 'wp-club-manager' ); ?>">&#9733;</span>
				<?php
			}

			if ( isset( $value['sub'] ) && $value['sub'] > 0 ) {
				?>
				<span class="sub">&larr; <?php echo wp_kses_post( get_player_title( $value['sub'], get_option( 'wpcm_name_format' ) ) ); ?></span>
			<?php } ?>
		</div>
	</th>

	<?php
	// Same statistics and order as the headings in lineup.php, whatever is stored for the player.
	foreach ( array_keys( wpcm_get_match_stats_labels() ) as $stat_key ) {
		$stat = isset( $value[ $stat_key ] ) ? $value[ $stat_key ] : '';

		if ( '0' === $stat || '' === $stat ) {
			$stat = '&mdash;';
		}
		?>

		<td class="stats <?php echo esc_attr( $stat_key ); ?>"><?php echo esc_html( $stat ); ?></td>

		<?php
	}

	$match_cards = wpcm_get_match_cards();
	if ( $match_cards ) {
		?>

		<td class="notes">

			<?php if ( isset( $value['greencards'] ) && in_array( 'greencards', $match_cards, true ) ) { ?>

				<span class="greencard" title="<?php esc_html_e( 'Green Card', 'wp-club-manager' ); ?>"><?php esc_html_e( 'Green Card', 'wp-club-manager' ); ?></span>

				<?php
			}

			if ( isset( $value['yellowcards'] ) && in_array( 'yellowcards', $match_cards, true ) ) {
				?>

				<span class="yellowcard" title="<?php esc_html_e( 'Yellow Card', 'wp-club-manager' ); ?>"><?php esc_html_e( 'Yellow Card', 'wp-club-manager' ); ?></span>

				<?php
			}

			if ( isset( $value['blackcards'] ) && in_array( 'blackcards', $match_cards, true ) ) {
				?>

				<span class="blackcard" title="<?php esc_html_e( 'Black Card', 'wp-club-manager' ); ?>"><?php esc_html_e( 'Black Card', 'wp-club-manager' ); ?></span>

				<?php
			}

			if ( isset( $value['redcards'] ) && in_array( 'redcards', $match_cards, true ) ) {
				?>

				<span class="redcard" title="<?php esc_html_e( 'Red Card', 'wp-club-manager' ); ?>"><?php esc_html_e( 'Red Card', 'wp-club-manager' ); ?></span>

			<?php } ?>

		</td>

	<?php } ?>

</tr>

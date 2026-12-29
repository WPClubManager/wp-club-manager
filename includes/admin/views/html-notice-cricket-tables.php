<?php
/**
 * Admin View: Notice - League tables to check after the cricket runs update
 *
 * @var array $links Edit links, keyed by league table ID.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

$hide_args = array(
	'wpcm-hide-notice' => 'cricket_tables',
	'wpcm-tables'      => implode( ',', array_keys( $links ) ),
); ?>

<div id="message" class="wpclubmanager-message updated">
	<p><strong><?php esc_html_e( 'Please check your league tables', 'wp-club-manager' ); ?></strong></p>
	<p><?php esc_html_e( 'Some older cricket matches were counted as 0-0 draws, and now count with their real score. These league tables include those matches and also have totals that were changed by hand, so their totals may now be wrong:', 'wp-club-manager' ); ?></p>
	<ul>
		<?php foreach ( $links as $table_id => $table_link ) { ?>
			<li><a href="<?php echo esc_url( $table_link ); ?>"><?php echo esc_html( _draft_or_post_title( $table_id ) ); ?></a></li>
		<?php } ?>
	</ul>
	<?php if ( current_user_can( 'manage_wpclubmanager' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown ?>
		<p class="submit">
			<a class="skip button-secondary" href="<?php echo esc_url( wp_nonce_url( add_query_arg( $hide_args ), 'wpclubmanager_hide_notices_nonce', '_wpcm_notice_nonce' ) ); ?>"><?php esc_html_e( 'Hide this notice', 'wp-club-manager' ); ?></a>
		</p>
	<?php } ?>
</div>
